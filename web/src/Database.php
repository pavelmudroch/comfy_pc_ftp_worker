<?php
declare(strict_types=1);

final class DatabaseMigrationException extends RuntimeException
{
}

final class DatabaseNotReadyException extends RuntimeException
{
}

final class DatabaseMigrationHealth
{
    public function __construct(
        public readonly string $state,
        public readonly string $message,
        public readonly array $pendingVersions = [],
    ) {
    }

    public function isReady(): bool
    {
        return $this->state === 'ready';
    }
}

final class ApplicationDatabase
{
    public const BUSY_TIMEOUT_MILLISECONDS = 10000;

    public static function connect(string $databasePath): PDO
    {
        $pdo = new PDO('sqlite:' . $databasePath);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec('PRAGMA journal_mode=WAL');
        $pdo->exec('PRAGMA synchronous=NORMAL');
        $pdo->exec('PRAGMA foreign_keys=ON');
        $pdo->exec('PRAGMA busy_timeout=' . self::BUSY_TIMEOUT_MILLISECONDS);

        return $pdo;
    }
}

final class DatabaseMigrationRunner
{
    public function __construct(
        private readonly string $databasePath,
        private readonly string $migrationDirectory,
        private readonly string $backupDirectory,
    ) {
    }

    public function run(): PDO
    {
        $lock = $this->acquireLock();
        try {
            $pdo = ApplicationDatabase::connect($this->databasePath);
            $this->ensureMetadataTables($pdo);
            $migrations = $this->discoverMigrations();
            $appliedVersions = $this->appliedVersions($pdo);
            $this->assertAppliedVersionsAreKnown($appliedVersions, $migrations);

            foreach ($migrations as $migration) {
                if (in_array($migration['version'], $appliedVersions, true)) {
                    continue;
                }

                if ($migration['requiresBackup']) {
                    $this->backup($pdo);
                }

                $this->recordStatus($pdo, 'applying', $migration['version'], null);
                try {
                    $pdo->beginTransaction();
                    ($migration['up'])($pdo);
                    $statement = $pdo->prepare(
                        'INSERT INTO schema_migrations(version, name) VALUES(?, ?)'
                    );
                    $statement->execute([$migration['version'], $migration['name']]);
                    $pdo->commit();
                } catch (Throwable $exception) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $this->recordStatus($pdo, 'failed', $migration['version'], $exception->getMessage());
                    throw new DatabaseMigrationException(
                        'Database migration ' . $migration['version'] . ' failed.',
                        0,
                        $exception
                    );
                }
            }

            $this->recordStatus($pdo, 'ready', null, null);

            return $pdo;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function health(): DatabaseMigrationHealth
    {
        $migrations = $this->discoverMigrations();
        $pdo = ApplicationDatabase::connect($this->databasePath);
        if (!$this->tableExists($pdo, 'schema_migrations')) {
            return new DatabaseMigrationHealth('pending', 'Database migrations have not been applied.', array_column($migrations, 'version'));
        }

        $appliedVersions = $this->appliedVersions($pdo);
        try {
            $this->assertAppliedVersionsAreKnown($appliedVersions, $migrations);
        } catch (DatabaseMigrationException $exception) {
            return new DatabaseMigrationHealth('failed', $exception->getMessage());
        }

        $status = $this->migrationStatus($pdo);
        if ($status !== null && $status['state'] === 'failed') {
            return new DatabaseMigrationHealth('failed', 'Database migration failed: ' . $status['error_message']);
        }

        $pendingVersions = array_values(array_diff(array_column($migrations, 'version'), $appliedVersions));
        if ($pendingVersions !== []) {
            return new DatabaseMigrationHealth('pending', 'Database migrations are pending.', $pendingVersions);
        }

        return new DatabaseMigrationHealth('ready', 'Database migrations are current.');
    }

    public function backup(PDO $pdo): string
    {
        if (!is_dir($this->backupDirectory)
            && !mkdir($this->backupDirectory, 0750, true)
            && !is_dir($this->backupDirectory)) {
            throw new DatabaseMigrationException('Unable to create the database backup directory.');
        }
        if (!is_writable($this->backupDirectory)) {
            throw new DatabaseMigrationException('Database backup directory is not writable.');
        }

        $backupPath = $this->backupDirectory
            . '/db-'
            . gmdate('Ymd\THis\Z')
            . '-'
            . bin2hex(random_bytes(4))
            . '.sqlite';
        try {
            $pdo->query('PRAGMA wal_checkpoint(FULL)');
            $pdo->exec('VACUUM INTO ' . $pdo->quote($backupPath));
        } catch (Throwable $exception) {
            if (is_file($backupPath)) {
                unlink($backupPath);
            }
            throw new DatabaseMigrationException('Unable to create a database backup.', 0, $exception);
        }

        return $backupPath;
    }

    public function restore(string $backupPath): void
    {
        if (!is_file($backupPath)) {
            throw new DatabaseMigrationException('Database backup does not exist.');
        }
        if (!copy($backupPath, $this->databasePath)) {
            throw new DatabaseMigrationException('Unable to restore the database backup.');
        }
        foreach ([$this->databasePath . '-wal', $this->databasePath . '-shm'] as $sidecarPath) {
            if (is_file($sidecarPath) && !unlink($sidecarPath)) {
                throw new DatabaseMigrationException('Unable to remove a stale SQLite sidecar file.');
            }
        }
    }

    public static function addColumnIfMissing(PDO $pdo, string $table, string $column, string $definition): void
    {
        $columns = $pdo->query('PRAGMA table_info(' . $table . ')')->fetchAll();
        foreach ($columns as $existingColumn) {
            if ($existingColumn['name'] === $column) {
                return;
            }
        }

        $pdo->exec('ALTER TABLE ' . $table . ' ADD COLUMN ' . $column . ' ' . $definition);
    }

    private function acquireLock()
    {
        $lockPath = $this->databasePath . '.migration.lock';
        $lock = fopen($lockPath, 'c');
        if ($lock === false) {
            throw new DatabaseMigrationException('Unable to open the database migration lock.');
        }
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            throw new DatabaseMigrationException('Another database migration is already running.');
        }

        return $lock;
    }

    private function discoverMigrations(): array
    {
        $paths = glob($this->migrationDirectory . '/*.php') ?: [];
        if ($paths === []) {
            throw new DatabaseMigrationException('No database migrations were found.');
        }
        $migrations = [];
        foreach ($paths as $path) {
            if (!preg_match('/^(\d+)_([a-z0-9_]+)\.php$/', basename($path), $matches)) {
                throw new DatabaseMigrationException('Invalid migration filename: ' . basename($path));
            }

            $migration = require $path;
            if (!is_array($migration)
                || !isset($migration['version'], $migration['name'], $migration['up'])
                || !is_int($migration['version'])
                || !is_string($migration['name'])
                || !is_callable($migration['up'])) {
                throw new DatabaseMigrationException('Invalid migration definition: ' . basename($path));
            }

            $version = (int)$matches[1];
            if ($migration['version'] !== $version || isset($migrations[$version])) {
                throw new DatabaseMigrationException('Duplicate or mismatched migration version: ' . basename($path));
            }
            $migration['requiresBackup'] = (bool)($migration['requiresBackup'] ?? false);
            $migrations[$version] = $migration;
        }

        ksort($migrations, SORT_NUMERIC);

        return array_values($migrations);
    }

    private function ensureMetadataTables(PDO $pdo): void
    {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS schema_migrations (
                version INTEGER PRIMARY KEY,
                name TEXT NOT NULL,
                applied_at TEXT NOT NULL DEFAULT (datetime('now'))
            )"
        );
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS schema_migration_status (
                id INTEGER PRIMARY KEY CHECK(id = 1),
                state TEXT NOT NULL,
                version INTEGER,
                error_message TEXT,
                updated_at TEXT NOT NULL DEFAULT (datetime('now'))
            )"
        );
    }

    private function appliedVersions(PDO $pdo): array
    {
        return array_map(
            static fn(array $row): int => (int)$row['version'],
            $pdo->query('SELECT version FROM schema_migrations ORDER BY version')->fetchAll()
        );
    }

    private function assertAppliedVersionsAreKnown(array $appliedVersions, array $migrations): void
    {
        $knownVersions = array_column($migrations, 'version');
        foreach ($appliedVersions as $version) {
            if (!in_array($version, $knownVersions, true)) {
                throw new DatabaseMigrationException('Database contains an unknown migration version: ' . $version);
            }
        }

        foreach ($appliedVersions as $index => $version) {
            $expectedVersion = $knownVersions[$index] ?? null;
            if ($version !== $expectedVersion) {
                throw new DatabaseMigrationException('Database migration history is out of order.');
            }
        }
    }

    private function recordStatus(PDO $pdo, string $state, ?int $version, ?string $errorMessage): void
    {
        $statement = $pdo->prepare(
            "INSERT INTO schema_migration_status(id, state, version, error_message, updated_at)
             VALUES(1, ?, ?, ?, datetime('now'))
             ON CONFLICT(id) DO UPDATE SET
                state=excluded.state,
                version=excluded.version,
                error_message=excluded.error_message,
                updated_at=excluded.updated_at"
        );
        $statement->execute([$state, $version, $errorMessage]);
    }

    private function migrationStatus(PDO $pdo): ?array
    {
        if (!$this->tableExists($pdo, 'schema_migration_status')) {
            return null;
        }

        $status = $pdo->query('SELECT state, version, error_message FROM schema_migration_status WHERE id=1')->fetch();

        return $status === false ? null : $status;
    }

    private function tableExists(PDO $pdo, string $table): bool
    {
        $statement = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type='table' AND name=?");
        $statement->execute([$table]);

        return $statement->fetchColumn() !== false;
    }
}

final class DatabaseCommandQueue
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function enqueue(
        string $kind,
        string $command,
        string $targetWorker,
        string $reason,
        ?int $jobId,
        string $requestedBy,
        int $ttlSeconds,
    ): array {
        $statement = $this->pdo->prepare(
            "INSERT INTO comfy_worker_commands(
                kind, command, target_worker, reason, job_id, requested_by, expires_at
            ) VALUES(?, ?, ?, ?, ?, ?, datetime('now', ?))"
        );
        $statement->execute([
            $kind,
            $command,
            $targetWorker,
            $reason,
            $jobId,
            $requestedBy,
            '+' . $ttlSeconds . ' seconds',
        ]);

        return $this->commandById((int)$this->pdo->lastInsertId());
    }

    public function claim(string $workerId, string $kind): ?array
    {
        $this->pdo->exec('BEGIN IMMEDIATE');
        $transactionStarted = true;
        try {
            $statement = $this->pdo->prepare(
                "SELECT command.*
                 FROM comfy_worker_commands AS command
                 WHERE command.kind=?
                   AND command.expires_at > datetime('now')
                   AND (
                       command.target_worker='any'
                       OR command.target_worker=?
                       OR substr(?, 1, length(command.target_worker) + 1)=command.target_worker || '-'
                   )
                   AND NOT EXISTS (
                       SELECT 1
                       FROM comfy_worker_command_deliveries AS delivery
                       WHERE delivery.command_id=command.id AND delivery.worker_id=?
                   )
                 ORDER BY command.id
                 LIMIT 1"
            );
            $statement->execute([$kind, $workerId, $workerId, $workerId]);
            $command = $statement->fetch();
            if ($command === false) {
                $this->pdo->exec('COMMIT');
                $transactionStarted = false;

                return null;
            }

            $delivery = $this->pdo->prepare(
                "INSERT INTO comfy_worker_command_deliveries(command_id, worker_id)
                 VALUES(?, ?)"
            );
            $delivery->execute([(int)$command['id'], $workerId]);
            $this->pdo->exec('COMMIT');
            $transactionStarted = false;

            return $this->publicCommand($command);
        } catch (Throwable $exception) {
            if ($transactionStarted) {
                $this->pdo->exec('ROLLBACK');
            }
            throw $exception;
        }
    }

    private function commandById(int $id): array
    {
        $statement = $this->pdo->prepare('SELECT * FROM comfy_worker_commands WHERE id=?');
        $statement->execute([$id]);
        $command = $statement->fetch();
        if ($command === false) {
            throw new RuntimeException('Unable to load the queued worker command.');
        }

        return $this->publicCommand($command);
    }

    private function publicCommand(array $command): array
    {
        return [
            'id' => (string)$command['id'],
            'command' => $command['command'],
            'target' => $command['target_worker'],
            'reason' => $command['reason'],
            'job_id' => $command['job_id'] === null ? null : (int)$command['job_id'],
            'created_ts' => strtotime((string)$command['created_at']),
            'created_at' => gmdate('Y-m-d\TH:i:s\Z', strtotime((string)$command['created_at'])),
            'requested_by' => $command['requested_by'],
        ];
    }
}
