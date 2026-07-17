<?php
declare(strict_types=1);

$repositoryRoot = dirname(__DIR__, 2);
$temporaryDirectory = sys_get_temp_dir() . '/comfy-entrypoint-' . bin2hex(random_bytes(6));
mkdir($temporaryDirectory);

function run_php(array $command, string $workingDirectory): string
{
    $process = proc_open(
        $command,
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        $workingDirectory
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Unable to start PHP.');
    }

    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    $exitCode = proc_close($process);
    if ($exitCode !== 0) {
        throw new RuntimeException('PHP entry point failed: ' . $stderr);
    }

    return $stdout;
}

try {
    $index = run_php(['php', $repositoryRoot . '/www/index.php'], $temporaryDirectory);
    if (!str_contains($index, 'ComfyW')) {
        throw new RuntimeException('The public index entry point did not boot.');
    }

    $apiCode = '$_SERVER["REQUEST_METHOD"] = "GET"; $_GET["action"] = "unknown"; require '
        . var_export($repositoryRoot . '/www/api.php', true) . ';';
    $api = run_php(['php', '-r', $apiCode], $temporaryDirectory);
    if (!str_contains($api, '"code":"database_not_ready"')) {
        throw new RuntimeException('The public API entry point did not return its migration readiness response.');
    }
} finally {
    rmdir($temporaryDirectory);
}

echo "PHP entry point tests passed\n";
