<?php
declare(strict_types=1);

function create_legacy_database(string $databasePath): array
{
    $stateDirectory = dirname($databasePath);
    foreach ([$stateDirectory . '/uploads', $stateDirectory . '/outputs'] as $directory) {
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Unable to create a legacy artifact fixture directory.');
        }
    }
    file_put_contents($stateDirectory . '/uploads/shared-input.png', 'legacy input');
    file_put_contents($stateDirectory . '/outputs/shared-output.mp4', 'legacy output');

    $pdo = new PDO('sqlite:' . $databasePath);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $pdo->exec("CREATE TABLE comfy_jobs (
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
        ip TEXT,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL,
        started_at TEXT,
        finished_at TEXT,
        duration_seconds REAL
    )");
    $pdo->exec("CREATE TABLE comfy_events (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        job_id INTEGER NOT NULL,
        type TEXT NOT NULL DEFAULT 'info',
        message TEXT,
        data_json TEXT,
        created_at TEXT NOT NULL
    )");
    $pdo->exec("CREATE TABLE comfy_projects (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        description TEXT,
        workflow_file TEXT,
        input_type TEXT NOT NULL DEFAULT 'image',
        settings_json TEXT,
        active INTEGER NOT NULL DEFAULT 1,
        sort_order INTEGER NOT NULL DEFAULT 0,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL
    )");
    $pdo->exec("CREATE TABLE comfy_users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        username TEXT NOT NULL UNIQUE,
        password_hash TEXT NOT NULL,
        role TEXT NOT NULL DEFAULT 'user',
        active INTEGER NOT NULL DEFAULT 1,
        created_at TEXT NOT NULL,
        last_login TEXT
    )");
    $pdo->exec("CREATE TABLE comfy_worker_tokens (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        token_hash TEXT NOT NULL UNIQUE,
        label TEXT,
        active INTEGER NOT NULL DEFAULT 1,
        created_at TEXT NOT NULL,
        created_by TEXT,
        last_seen TEXT,
        last_ip TEXT,
        last_user_agent TEXT,
        revoked_at TEXT,
        expires_at TEXT
    )");

    $statuses = ['pending', 'queued', 'processing', 'generating', 'uploading', 'downloading', 'done', 'error', 'cancelled'];
    $job = $pdo->prepare(
        'INSERT INTO comfy_jobs(
            id, prompt, input_image, output_video, output_files, settings_json, status,
            progress, worker_id, created_at, updated_at
        ) VALUES(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($statuses as $index => $status) {
        $job->execute([
            $index + 1,
            'legacy prompt ' . $status,
            'uploads/shared-input.png',
            'outputs/shared-output.mp4',
            '["outputs/shared-output.mp4"]',
            '{"quality":"high","seed":' . ($index + 1) . '}',
            $status,
            $index * 10,
            'legacy-worker',
            '2026-07-01 00:00:00',
            '2026-07-01 00:00:00',
        ]);
    }
    $pdo->exec(
        "INSERT INTO comfy_events(id, job_id, type, message, data_json, created_at)
         VALUES(11, 7, 'complete', 'legacy event', '{\"artifact\":\"outputs/shared-output.mp4\"}', '2026-07-01 00:00:01')"
    );
    $pdo->exec(
        "INSERT INTO comfy_projects(id, name, description, workflow_file, input_type, settings_json, active, sort_order, created_at, updated_at)
         VALUES(4, 'Legacy project', 'preserve me', 'workflows/legacy.json', 'image', '{\"preset\":\"legacy\"}', 1, 9, '2026-07-01 00:00:00', '2026-07-01 00:00:00')"
    );
    $pdo->exec(
        "INSERT INTO comfy_users(id, username, password_hash, role, active, created_at)
         VALUES(8, 'legacy-user', 'legacy-hash', 'admin', 1, '2026-07-01 00:00:00')"
    );
    $pdo->exec(
        "INSERT INTO comfy_worker_tokens(id, token_hash, label, active, created_at, created_by)
         VALUES(5, 'legacy-token-hash', 'legacy worker', 1, '2026-07-01 00:00:00', 'legacy-user')"
    );

    return [
        'jobs' => $pdo->query(
            'SELECT id, prompt, input_image, output_video, output_files, settings_json, status, progress, worker_id FROM comfy_jobs ORDER BY id'
        )->fetchAll(PDO::FETCH_ASSOC),
        'events' => $pdo->query('SELECT id, job_id, type, message, data_json FROM comfy_events')->fetchAll(PDO::FETCH_ASSOC),
        'projects' => $pdo->query('SELECT id, name, description, workflow_file, settings_json FROM comfy_projects')->fetchAll(PDO::FETCH_ASSOC),
        'tokens' => $pdo->query('SELECT id, token_hash, label, created_by FROM comfy_worker_tokens')->fetchAll(PDO::FETCH_ASSOC),
    ];
}
