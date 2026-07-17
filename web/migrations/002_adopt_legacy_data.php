<?php
declare(strict_types=1);

return [
    'version' => 2,
    'name' => 'adopt_legacy_data',
    'up' => static function (PDO $pdo): void {
        foreach ([
            'target_worker' => 'TEXT',
            'user_id' => 'INTEGER',
            'username' => 'TEXT',
            'project_id' => 'INTEGER',
            'state_changed_at' => 'TEXT',
            'worker_instance' => 'TEXT',
            'diagnostic_workflow_path' => 'TEXT',
            'project_adapter_id' => 'TEXT',
            'project_definition_version' => 'TEXT',
        ] as $column => $definition) {
            DatabaseMigrationRunner::addColumnIfMissing($pdo, 'comfy_jobs', $column, $definition);
        }
        foreach ([
            'adapter_id' => 'TEXT',
            'definition_version' => 'TEXT',
        ] as $column => $definition) {
            DatabaseMigrationRunner::addColumnIfMissing($pdo, 'comfy_projects', $column, $definition);
        }
        $pdo->exec(
            "UPDATE comfy_jobs
             SET state_changed_at=COALESCE(state_changed_at, updated_at, created_at),
                 worker_instance=COALESCE(worker_instance, worker_id)"
        );
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_comfy_jobs_user ON comfy_jobs(user_id)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_comfy_jobs_user_status ON comfy_jobs(user_id, status)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_comfy_jobs_project ON comfy_jobs(project_id)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_comfy_jobs_worker_instance ON comfy_jobs(worker_instance)');
        $pdo->exec(
            "CREATE TRIGGER IF NOT EXISTS set_comfy_job_state_changed_at
             AFTER UPDATE OF status ON comfy_jobs
             FOR EACH ROW WHEN NEW.status IS NOT OLD.status
             BEGIN
                 UPDATE comfy_jobs SET state_changed_at=datetime('now') WHERE id=NEW.id;
             END"
        );
        $pdo->exec(
            "CREATE TRIGGER IF NOT EXISTS set_comfy_job_worker_instance
             AFTER UPDATE OF worker_id ON comfy_jobs
             FOR EACH ROW WHEN NEW.worker_id IS NOT OLD.worker_id
             BEGIN
                 UPDATE comfy_jobs SET worker_instance=NEW.worker_id WHERE id=NEW.id;
             END"
        );
        $pdo->exec(
            "CREATE TRIGGER IF NOT EXISTS initialize_comfy_job_migration_metadata
             AFTER INSERT ON comfy_jobs
             FOR EACH ROW
             BEGIN
                 UPDATE comfy_jobs
                 SET state_changed_at=COALESCE(NEW.state_changed_at, NEW.created_at),
                     worker_instance=COALESCE(NEW.worker_instance, NEW.worker_id)
                 WHERE id=NEW.id;
             END"
        );
    },
];
