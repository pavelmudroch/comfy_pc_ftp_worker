<?php
declare(strict_types=1);

return [
    'version' => 3,
    'name' => 'worker_commands',
    'up' => static function (PDO $pdo): void {
        $pdo->exec("CREATE TABLE IF NOT EXISTS comfy_worker_commands (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            kind TEXT NOT NULL,
            command TEXT NOT NULL,
            target_worker TEXT NOT NULL,
            reason TEXT NOT NULL,
            job_id INTEGER,
            requested_by TEXT NOT NULL,
            created_at TEXT NOT NULL DEFAULT (datetime('now')),
            expires_at TEXT NOT NULL
        )");
        $pdo->exec("CREATE TABLE IF NOT EXISTS comfy_worker_command_deliveries (
            command_id INTEGER NOT NULL,
            worker_id TEXT NOT NULL,
            delivered_at TEXT NOT NULL DEFAULT (datetime('now')),
            PRIMARY KEY(command_id, worker_id),
            FOREIGN KEY(command_id) REFERENCES comfy_worker_commands(id) ON DELETE CASCADE
        )");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_worker_commands_claim ON comfy_worker_commands(kind, expires_at, id)');
    },
];
