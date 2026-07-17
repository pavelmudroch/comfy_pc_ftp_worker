<?php
declare(strict_types=1);

final class ConfigurationError extends RuntimeException
{
}

final class ApplicationConfig
{
    public const ENVIRONMENT_KEYS = [
        'APP_STATE_DIR',
        'APP_LOGIN_USERNAME',
        'APP_LOGIN_PASSWORD_HASH',
        'APP_WORKER_TOKEN_PEPPER',
        'APP_AUTO_PURGE_FINISHED_AFTER_HOURS',
        'APP_MAX_IMAGE_BYTES',
        'APP_MAX_VIDEO_BYTES',
    ];

    public function __construct(
        public readonly string $stateDirectory,
        public readonly string $loginUsername,
        public readonly string $loginPasswordHash,
        public readonly string $workerTokenPepper,
        public readonly int $autoPurgeFinishedAfterHours,
        public readonly int $maxImageBytes,
        public readonly int $maxVideoBytes,
    ) {
    }

    public static function fromProcessEnvironment(): self
    {
        $environment = [];
        foreach (self::ENVIRONMENT_KEYS as $key) {
            $value = getenv($key);
            if ($value !== false) {
                $environment[$key] = $value;
            }
        }

        return self::fromEnvironment($environment);
    }

    public static function fromEnvironment(array $environment): self
    {
        $stateDirectory = self::requiredPath($environment, 'APP_STATE_DIR');
        $loginUsername = self::requiredString($environment, 'APP_LOGIN_USERNAME');
        $loginPasswordHash = self::requiredString($environment, 'APP_LOGIN_PASSWORD_HASH');
        $workerTokenPepper = self::requiredString($environment, 'APP_WORKER_TOKEN_PEPPER');

        if (password_get_info($loginPasswordHash)['algo'] === null) {
            throw new ConfigurationError('APP_LOGIN_PASSWORD_HASH must be a valid password hash.');
        }
        if (strlen($workerTokenPepper) < 32) {
            throw new ConfigurationError('APP_WORKER_TOKEN_PEPPER must contain at least 32 characters.');
        }

        return new self(
            $stateDirectory,
            $loginUsername,
            $loginPasswordHash,
            $workerTokenPepper,
            self::requiredInteger($environment, 'APP_AUTO_PURGE_FINISHED_AFTER_HOURS', 0, 8760),
            self::requiredInteger($environment, 'APP_MAX_IMAGE_BYTES', 1, 1073741824),
            self::requiredInteger($environment, 'APP_MAX_VIDEO_BYTES', 1, 8589934592),
        );
    }

    public function ensureStateDirectories(): void
    {
        foreach ([
            $this->stateDirectory,
            $this->stateDirectory . '/cache',
            $this->stateDirectory . '/backups',
            $this->stateDirectory . '/downloads',
            $this->stateDirectory . '/outputs',
            $this->stateDirectory . '/projects',
            $this->stateDirectory . '/tmp',
            $this->stateDirectory . '/tmp_worker',
            $this->stateDirectory . '/uploads',
        ] as $directory) {
            if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
                throw new ConfigurationError('Unable to create application state directory: ' . $directory);
            }
            if (!is_writable($directory)) {
                throw new ConfigurationError('Application state directory is not writable: ' . $directory);
            }
        }
    }

    private static function requiredString(array $environment, string $key): string
    {
        $value = trim((string)($environment[$key] ?? ''));
        if ($value === '') {
            throw new ConfigurationError($key . ' is required.');
        }

        return $value;
    }

    private static function requiredPath(array $environment, string $key): string
    {
        $path = self::requiredString($environment, $key);
        if (!str_starts_with($path, '/') && !preg_match('/^[A-Za-z]:[\\\\\\/]/', $path)) {
            throw new ConfigurationError($key . ' must be an absolute path.');
        }

        return $path;
    }

    private static function requiredInteger(array $environment, string $key, int $minimum, int $maximum): int
    {
        $value = self::requiredString($environment, $key);
        if (!preg_match('/^-?\d+$/', $value)) {
            throw new ConfigurationError($key . ' must be an integer.');
        }

        $integer = (int)$value;
        if ($integer < $minimum || $integer > $maximum) {
            throw new ConfigurationError($key . ' must be between ' . $minimum . ' and ' . $maximum . '.');
        }

        return $integer;
    }
}
