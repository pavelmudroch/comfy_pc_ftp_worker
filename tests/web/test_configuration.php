<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/web/src/Configuration.php';

function assert_same(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message);
    }
}

function assert_configuration_error(callable $callback, string $message): void
{
    try {
        $callback();
    } catch (ConfigurationError) {
        return;
    }

    throw new RuntimeException($message);
}

$valid = [
    'APP_STATE_DIR' => sys_get_temp_dir() . '/comfy-render-config',
    'APP_LOGIN_USERNAME' => 'test-user',
    'APP_LOGIN_PASSWORD_HASH' => password_hash('test-password', PASSWORD_DEFAULT),
    'APP_WORKER_TOKEN_PEPPER' => str_repeat('p', 32),
    'APP_AUTO_PURGE_FINISHED_AFTER_HOURS' => '48',
    'APP_MAX_IMAGE_BYTES' => '62914560',
    'APP_MAX_VIDEO_BYTES' => '2147483648',
];

$configuration = ApplicationConfig::fromEnvironment($valid);
assert_same($valid['APP_STATE_DIR'], $configuration->stateDirectory, 'State directory was not preserved.');
assert_same(48, $configuration->autoPurgeFinishedAfterHours, 'Integer configuration was not parsed.');

$missing = $valid;
unset($missing['APP_WORKER_TOKEN_PEPPER']);
assert_configuration_error(
    static fn() => ApplicationConfig::fromEnvironment($missing),
    'Missing required settings must fail.'
);

$malformed = $valid;
$malformed['APP_MAX_IMAGE_BYTES'] = '64mb';
assert_configuration_error(
    static fn() => ApplicationConfig::fromEnvironment($malformed),
    'Malformed integer settings must fail.'
);

$boundary = $valid;
$boundary['APP_AUTO_PURGE_FINISHED_AFTER_HOURS'] = '8761';
assert_configuration_error(
    static fn() => ApplicationConfig::fromEnvironment($boundary),
    'Out-of-range settings must fail.'
);

echo "PHP configuration tests passed\n";
