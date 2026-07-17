<?php
declare(strict_types=1);

return [
    'version' => 1,
    'name' => 'initial_schema',
    'up' => static function (PDO $pdo): void {
        $pdo->exec("CREATE TABLE IF NOT EXISTS comfy_jobs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            prompt TEXT NOT NULL,
            negative_prompt TEXT,
            preset TEXT,
            input_image TEXT NOT NULL,
            input_original_name TEXT,
            output_video TEXT,
            output_files TEXT,
            settings_json TEXT,
            comfy_prompt_id TEXT,
            status TEXT NOT NULL DEFAULT 'pending',
            progress INTEGER NOT NULL DEFAULT 0,
            current_node TEXT,
            error TEXT,
            worker_id TEXT,
            target_worker TEXT,
            user_id INTEGER,
            username TEXT,
            ip TEXT,
            created_at TEXT NOT NULL DEFAULT (datetime('now')),
            updated_at TEXT NOT NULL DEFAULT (datetime('now')),
            started_at TEXT,
            finished_at TEXT,
            duration_seconds REAL,
            project_id INTEGER
        )");
        $pdo->exec("CREATE TABLE IF NOT EXISTS comfy_events (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            job_id INTEGER NOT NULL,
            type TEXT NOT NULL DEFAULT 'info',
            message TEXT,
            data_json TEXT,
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        )");
        $pdo->exec("CREATE TABLE IF NOT EXISTS rate_limits (
            ip TEXT NOT NULL,
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        )");
        $pdo->exec("CREATE TABLE IF NOT EXISTS comfy_projects (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            description TEXT,
            workflow_file TEXT,
            input_type TEXT NOT NULL DEFAULT 'image',
            settings_json TEXT,
            active INTEGER NOT NULL DEFAULT 1,
            sort_order INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL DEFAULT (datetime('now')),
            updated_at TEXT NOT NULL DEFAULT (datetime('now'))
        )");
        $pdo->exec("CREATE TABLE IF NOT EXISTS comfy_users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL UNIQUE,
            password_hash TEXT NOT NULL,
            role TEXT NOT NULL DEFAULT 'user',
            active INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL DEFAULT (datetime('now')),
            last_login TEXT
        )");
        $pdo->exec("CREATE TABLE IF NOT EXISTS comfy_worker_tokens (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            token_hash TEXT NOT NULL UNIQUE,
            label TEXT,
            active INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL DEFAULT (datetime('now')),
            created_by TEXT,
            last_seen TEXT,
            last_ip TEXT,
            last_user_agent TEXT,
            revoked_at TEXT,
            expires_at TEXT
        )");
        $pdo->exec("CREATE TABLE IF NOT EXISTS comfy_login_failures (
            ip TEXT NOT NULL,
            username TEXT,
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        )");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_comfy_jobs_status ON comfy_jobs(status)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_comfy_jobs_created ON comfy_jobs(created_at)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_comfy_events_job ON comfy_events(job_id)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_rate_ip ON rate_limits(ip)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_projects_active ON comfy_projects(active)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_users_username ON comfy_users(username)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_worker_tokens_active ON comfy_worker_tokens(active, expires_at)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_login_failures_ip ON comfy_login_failures(ip, created_at)');
    },
];
