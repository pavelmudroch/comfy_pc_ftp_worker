<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/web/src/Database.php';
require dirname(__DIR__) . '/fixtures/legacy_database.php';

function migration_assert_same(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message);
    }
}

function migration_assert_throws(callable $callback, string $message): void
{
    try {
        $callback();
    } catch (DatabaseMigrationException) {
        return;
    }

    throw new RuntimeException($message);
}

function migration_temp_directory(): string
{
    $directory = sys_get_temp_dir() . '/comfy-migration-' . bin2hex(random_bytes(6));
    if (!mkdir($directory, 0700)) {
        throw new RuntimeException('Unable to create a temporary migration directory.');
    }

    return $directory;
}

function migration_remove_directory(string $directory): void
{
    $entries = scandir($directory);
    if ($entries === false) {
        return;
    }
    foreach ($entries as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $path = $directory . '/' . $entry;
        if (is_dir($path)) {
            migration_remove_directory($path);
        } else {
            unlink($path);
        }
    }
    rmdir($directory);
}

function migration_runner(string $databasePath, string $backupDirectory): DatabaseMigrationRunner
{
    return new DatabaseMigrationRunner(
        $databasePath,
        dirname(__DIR__, 2) . '/web/migrations',
        $backupDirectory,
    );
}

function migration_copy_directory(string $source, string $destination): void
{
    if (!mkdir($destination, 0700)) {
        throw new RuntimeException('Unable to create a temporary migration directory.');
    }
    foreach (glob($source . '/*.php') ?: [] as $migrationPath) {
        if (!copy($migrationPath, $destination . '/' . basename($migrationPath))) {
            throw new RuntimeException('Unable to copy a migration fixture.');
        }
    }
}

function migration_versions(PDO $pdo): array
{
    return array_map(
        static fn(mixed $version): int => (int)$version,
        $pdo->query('SELECT version FROM schema_migrations ORDER BY version')->fetchAll(PDO::FETCH_COLUMN)
    );
}

function migration_environment(string $stateDirectory): array
{
    return [
        'APP_STATE_DIR' => $stateDirectory,
        'APP_LOGIN_USERNAME' => 'migration-test',
        'APP_LOGIN_PASSWORD_HASH' => password_hash('migration-test', PASSWORD_DEFAULT),
        'APP_WORKER_TOKEN_PEPPER' => str_repeat('p', 32),
        'APP_AUTO_PURGE_FINISHED_AFTER_HOURS' => '48',
        'APP_MAX_IMAGE_BYTES' => '62914560',
        'APP_MAX_VIDEO_BYTES' => '2147483648',
    ];
}

function migration_run_entrypoint(string $code, string $stateDirectory): string
{
    $process = proc_open(
        [PHP_BINARY, '-r', $code],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        null,
        migration_environment($stateDirectory),
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Unable to start the database readiness fixture.');
    }

    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    migration_assert_same(0, proc_close($process), 'Database readiness fixture failed: ' . $errors);

    return $output;
}

function migration_create_failed_state(string $stateDirectory): void
{
    if (!mkdir($stateDirectory, 0700)) {
        throw new RuntimeException('Unable to create a failed migration state directory.');
    }
    $pdo = ApplicationDatabase::connect($stateDirectory . '/db.sqlite');
    $pdo->exec('CREATE TABLE schema_migrations (version INTEGER PRIMARY KEY, name TEXT NOT NULL)');
    $pdo->exec(
        'CREATE TABLE schema_migration_status (
            id INTEGER PRIMARY KEY CHECK(id = 1),
            state TEXT NOT NULL,
            version INTEGER,
            error_message TEXT,
            updated_at TEXT NOT NULL
        )'
    );
    $pdo->exec(
        "INSERT INTO schema_migration_status(id, state, version, error_message, updated_at)
         VALUES(1, 'failed', 3, 'interrupted migration', datetime('now'))"
    );
}

$sourceFiles = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/web/src', FilesystemIterator::SKIP_DOTS)
);
foreach ($sourceFiles as $sourceFile) {
    if ($sourceFile->getExtension() !== 'php' || $sourceFile->getFilename() === 'Database.php') {
        continue;
    }
    $source = file_get_contents($sourceFile->getPathname());
    if ($source !== false && preg_match('/\b(?:CREATE|ALTER|DROP)\s+(?:TABLE|INDEX|TRIGGER)\b/i', $source)) {
        throw new RuntimeException('Only the migration subsystem may contain schema-changing SQL: ' . $sourceFile->getPathname());
    }
}

if (!extension_loaded('pdo_sqlite')) {
    echo "Migration integration tests skipped: pdo_sqlite is unavailable\n";
    exit(0);
}

$temporaryDirectory = migration_temp_directory();
try {
    $notReadyStateDirectory = $temporaryDirectory . '/not-ready-state';
    $repositoryRoot = dirname(__DIR__, 2);
    $entrypoints = [
        'API' => '$_SERVER["REQUEST_METHOD"] = "GET"; $_GET["action"] = "me"; require '
            . var_export($repositoryRoot . '/www/api.php', true) . ';',
        'worker control' => '$_SERVER["REQUEST_METHOD"] = "POST"; '
            . '$_SERVER["HTTP_X_API_TOKEN"] = "pzwrk_not-ready"; '
            . '$_GET["action"] = "worker_control"; require '
            . var_export($repositoryRoot . '/www/api.php', true) . ';',
        'worker download' => 'session_start(); $_SESSION["authenticated"] = true; require '
            . var_export($repositoryRoot . '/www/download_worker.php', true) . ';',
        'security tokens' => 'session_start(); $_SESSION["authenticated"] = true; $_SESSION["is_admin"] = true; require '
            . var_export($repositoryRoot . '/www/security.php', true) . ';',
        'application login' => '$_SERVER["REQUEST_METHOD"] = "POST"; '
            . '$_POST = ["username" => "migration-test", "password" => "migration-test"]; require '
            . var_export($repositoryRoot . '/www/app.php', true) . ';',
        'admin login' => '$_SERVER["REQUEST_METHOD"] = "POST"; '
            . '$_POST = ["username" => "migration-test", "password" => "migration-test"]; require '
            . var_export($repositoryRoot . '/www/admin.php', true) . ';',
    ];
    $expectedNotReadyResponse = '{"success":false,"error":"Database is not ready.","code":"database_not_ready"}';
    foreach ([
        'pending' => $notReadyStateDirectory,
        'failed' => $temporaryDirectory . '/failed-not-ready-state',
    ] as $state => $stateDirectory) {
        if ($state === 'failed') {
            migration_create_failed_state($stateDirectory);
        }
        foreach ($entrypoints as $endpoint => $code) {
            migration_assert_same(
                $expectedNotReadyResponse,
                migration_run_entrypoint($code, $stateDirectory),
                ucfirst($state) . ' migrations must return the stable not-ready response from ' . $endpoint . '.'
            );
        }
    }

    $freshDatabase = $temporaryDirectory . '/fresh.sqlite';
    $freshRunner = migration_runner($freshDatabase, $temporaryDirectory . '/fresh-backups');
    $freshPdo = $freshRunner->run();
    migration_assert_same(
        [1, 2, 3],
        migration_versions($freshPdo),
        'Fresh installations must apply every migration in numeric order.'
    );
    migration_assert_same('ready', $freshRunner->health()->state, 'Fresh database must report ready.');
    $freshRunner->run();
    migration_assert_same(
        3,
        (int)$freshPdo->query('SELECT COUNT(*) FROM schema_migrations')->fetchColumn(),
        'Repeated migration runs must not duplicate version records.'
    );

    $legacyDatabase = $temporaryDirectory . '/legacy.sqlite';
    $legacyRecords = create_legacy_database($legacyDatabase);
    $legacyPdo = migration_runner($legacyDatabase, $temporaryDirectory . '/legacy-backups')->run();
    migration_assert_same(
        $legacyRecords['jobs'],
        $legacyPdo->query(
            'SELECT id, prompt, input_image, output_video, output_files, settings_json, status, progress, worker_id FROM comfy_jobs ORDER BY id'
        )->fetchAll(PDO::FETCH_ASSOC),
        'Migration must preserve every legacy job and artifact reference.'
    );
    migration_assert_same(
        $legacyRecords['events'],
        $legacyPdo->query('SELECT id, job_id, type, message, data_json FROM comfy_events')->fetchAll(PDO::FETCH_ASSOC),
        'Migration must preserve legacy events.'
    );
    migration_assert_same(
        $legacyRecords['projects'],
        $legacyPdo->query('SELECT id, name, description, workflow_file, settings_json FROM comfy_projects')->fetchAll(PDO::FETCH_ASSOC),
        'Migration must preserve legacy projects and settings.'
    );
    migration_assert_same(
        $legacyRecords['tokens'],
        $legacyPdo->query('SELECT id, token_hash, label, created_by FROM comfy_worker_tokens')->fetchAll(PDO::FETCH_ASSOC),
        'Migration must preserve legacy worker tokens.'
    );
    migration_assert_same(
        true,
        is_file($temporaryDirectory . '/uploads/shared-input.png')
            && is_file($temporaryDirectory . '/outputs/shared-output.mp4'),
        'Migration must preserve referenced artifacts.'
    );
    migration_assert_same(
        1,
        (int)$legacyPdo->query("SELECT COUNT(*) FROM pragma_table_info('comfy_jobs') WHERE name='project_id'")->fetchColumn(),
        'Legacy job tables must receive migrated columns.'
    );

    $queue = new DatabaseCommandQueue($legacyPdo);
    $queuedCommand = $queue->enqueue('command', 'start_comfy', 'isolated', 'test command', null, 'test', 60);
    migration_assert_same(
        $queuedCommand['id'],
        $queue->claim('isolated', 'command')['id'],
        'A worker must receive its queued command.'
    );
    migration_assert_same(
        null,
        $queue->claim('isolated', 'command'),
        'A worker must not receive the same command twice.'
    );

    $failureMigrationDirectory = $temporaryDirectory . '/failure-migrations';
    if (!mkdir($failureMigrationDirectory, 0700)) {
        throw new RuntimeException('Unable to create failure migration directory.');
    }
    file_put_contents(
        $failureMigrationDirectory . '/001_interrupted.php',
        "<?php return ['version' => 1, 'name' => 'interrupted', 'up' => static function (PDO \$pdo): void { \$pdo->exec('CREATE TABLE interrupted(value TEXT)'); throw new RuntimeException('interrupted'); }];"
    );
    $failureDatabase = $temporaryDirectory . '/failure.sqlite';
    $failureRunner = new DatabaseMigrationRunner($failureDatabase, $failureMigrationDirectory, $temporaryDirectory . '/failure-backups');
    migration_assert_throws(static fn() => $failureRunner->run(), 'Interrupted migrations must fail.');
    $failurePdo = ApplicationDatabase::connect($failureDatabase);
    migration_assert_same(0, (int)$failurePdo->query('SELECT COUNT(*) FROM schema_migrations')->fetchColumn(), 'Failed migrations must not record an applied version.');
    migration_assert_same(
        0,
        (int)$failurePdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='interrupted'")->fetchColumn(),
        'Failed migrations must roll back their schema changes.'
    );
    migration_assert_same('failed', $failureRunner->health()->state, 'Interrupted migrations must fail readiness.');

    $backupMigrationDirectory = $temporaryDirectory . '/backup-migrations';
    migration_copy_directory(dirname(__DIR__, 2) . '/web/migrations', $backupMigrationDirectory);
    file_put_contents(
        $backupMigrationDirectory . '/004_backup_required.php',
        "<?php return ['version' => 4, 'name' => 'backup_required', 'requiresBackup' => true, 'up' => static function (PDO \$pdo): void { \$pdo->exec('CREATE TABLE backup_test(value TEXT)'); }];"
    );
    $legacyPdo = null;
    $backupDatabase = $legacyDatabase;
    $backupDirectory = $temporaryDirectory . '/backups';
    $backupRunner = new DatabaseMigrationRunner($backupDatabase, $backupMigrationDirectory, $backupDirectory);
    $backupPdo = $backupRunner->run();
    $backups = glob($backupDirectory . '/*.sqlite') ?: [];
    migration_assert_same(1, count($backups), 'Non-additive migrations must create a backup.');
    $backupPdo = null;
    $backupRunner->restore($backups[0]);
    $restoredPdo = ApplicationDatabase::connect($backupDatabase);
    migration_assert_same(
        [1, 2, 3],
        migration_versions($restoredPdo),
        'Restoring a backup must return the original schema state.'
    );
    migration_assert_same(
        0,
        (int)$restoredPdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='backup_test'")->fetchColumn(),
        'Restored databases must not contain the non-additive migration schema.'
    );
    migration_assert_same(
        'uploads/shared-input.png',
        $restoredPdo->query('SELECT input_image FROM comfy_jobs WHERE id=1')->fetchColumn(),
        'Restored fixtures must retain artifact references.'
    );
    migration_assert_same(
        true,
        is_file($temporaryDirectory . '/uploads/shared-input.png')
            && is_file($temporaryDirectory . '/outputs/shared-output.mp4'),
        'Restoring a database must not remove referenced artifacts.'
    );

    $freshPdo->exec("INSERT INTO schema_migrations(version, name) VALUES(999, 'unknown')");
    migration_assert_same('failed', $freshRunner->health()->state, 'Unknown versions must fail readiness.');
    migration_assert_throws(
        static fn() => $freshRunner->run(),
        'Unknown versions must prevent migration runs.'
    );

    $backupFailureDirectory = $temporaryDirectory . '/backup-failure-migrations';
    migration_copy_directory($backupMigrationDirectory, $backupFailureDirectory);
    $backupFailurePath = $temporaryDirectory . '/not-a-directory';
    file_put_contents($backupFailurePath, 'not a directory');
    migration_assert_throws(
        static fn() => (new DatabaseMigrationRunner(
            $temporaryDirectory . '/backup-failure.sqlite',
            $backupFailureDirectory,
            $backupFailurePath,
        ))->run(),
        'Backup creation failures must prevent non-additive migrations.'
    );

    $orderingMigrationDirectory = $temporaryDirectory . '/ordering-migrations';
    if (!mkdir($orderingMigrationDirectory, 0700)) {
        throw new RuntimeException('Unable to create ordering migration directory.');
    }
    file_put_contents(
        $orderingMigrationDirectory . '/002_second.php',
        "<?php return ['version' => 2, 'name' => 'second', 'up' => static function (PDO \$pdo): void { \$pdo->exec(\"INSERT INTO migration_order(value) VALUES('second')\"); }];"
    );
    file_put_contents(
        $orderingMigrationDirectory . '/001_first.php',
        "<?php return ['version' => 1, 'name' => 'first', 'up' => static function (PDO \$pdo): void { \$pdo->exec('CREATE TABLE migration_order(value TEXT)'); }];"
    );
    $orderingPdo = (new DatabaseMigrationRunner(
        $temporaryDirectory . '/ordering.sqlite',
        $orderingMigrationDirectory,
        $temporaryDirectory . '/ordering-backups',
    ))->run();
    migration_assert_same(
        ['second'],
        $orderingPdo->query('SELECT value FROM migration_order')->fetchAll(PDO::FETCH_COLUMN),
        'Migration discovery must execute out-of-order files by numeric version.'
    );

    $concurrentMigrationDirectory = $temporaryDirectory . '/concurrent-migrations';
    if (!mkdir($concurrentMigrationDirectory, 0700)) {
        throw new RuntimeException('Unable to create concurrent migration directory.');
    }
    $migrationSignal = $temporaryDirectory . '/migration-lock-acquired';
    file_put_contents(
        $concurrentMigrationDirectory . '/001_slow.php',
        "<?php return ['version' => 1, 'name' => 'slow', 'up' => static function (PDO \$pdo): void { file_put_contents("
        . var_export($migrationSignal, true)
        . ", 'locked'); usleep(500000); \$pdo->exec('CREATE TABLE concurrent_migration(value TEXT)'); }];"
    );
    $concurrentDatabase = $temporaryDirectory . '/concurrent.sqlite';
    $concurrentCode = 'require ' . var_export(dirname(__DIR__, 2) . '/web/src/Database.php', true) . '; '
        . '(new DatabaseMigrationRunner('
        . var_export($concurrentDatabase, true) . ', '
        . var_export($concurrentMigrationDirectory, true) . ', '
        . var_export($temporaryDirectory . '/concurrent-backups', true)
        . '))->run();';
    $process = proc_open(
        [PHP_BINARY, '-r', $concurrentCode],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Unable to start a concurrent migration process.');
    }
    for ($attempt = 0; $attempt < 20 && !is_file($migrationSignal); $attempt++) {
        usleep(50000);
    }
    migration_assert_same(true, is_file($migrationSignal), 'Concurrent migration fixture did not acquire its lock.');
    migration_assert_throws(
        static fn() => (new DatabaseMigrationRunner(
            $concurrentDatabase,
            $concurrentMigrationDirectory,
            $temporaryDirectory . '/concurrent-backups',
        ))->run(),
        'Concurrent migration runs must be rejected by the installation lock.'
    );
    stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    migration_assert_same(0, proc_close($process), 'The locked migration process failed.');
    $concurrentPdo = ApplicationDatabase::connect($concurrentDatabase);
    migration_assert_same([1], migration_versions($concurrentPdo), 'Only one concurrent migration run may record a version.');
} finally {
    migration_remove_directory($temporaryDirectory);
}

echo "PHP migration tests passed\n";
