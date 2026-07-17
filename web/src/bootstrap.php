<?php

declare(strict_types=1);

require_once __DIR__ . '/Configuration.php';
require_once __DIR__ . '/Database.php';

$applicationConfig = ApplicationConfig::fromProcessEnvironment();
$applicationConfig->ensureStateDirectories();

define('APP_ROOT', dirname(__DIR__, 2));
define('APP_STATE_DIR', $applicationConfig->stateDirectory);
define('LOGIN_USERNAME', $applicationConfig->loginUsername);
define('LOGIN_PASSWORD_HASH', $applicationConfig->loginPasswordHash);
define('WORKER_TOKEN_PEPPER', $applicationConfig->workerTokenPepper);
define('AUTO_PURGE_FINISHED_AFTER_HOURS', $applicationConfig->autoPurgeFinishedAfterHours);
define('MAX_IMAGE_BYTES', $applicationConfig->maxImageBytes);
define('MAX_VIDEO_BYTES', $applicationConfig->maxVideoBytes);
define('DB_PATH', APP_STATE_DIR . '/db.sqlite');
define('DB_MIGRATIONS_DIR', APP_ROOT . '/web/migrations');
define('DB_BACKUP_DIR', APP_STATE_DIR . '/backups');
define('UPLOAD_DIR', APP_STATE_DIR . '/uploads');
define('OUTPUT_DIR', APP_STATE_DIR . '/outputs');
define('TMP_DIR', APP_STATE_DIR . '/tmp');
define('CACHE_DIR', APP_STATE_DIR . '/cache');
define('DOWNLOAD_DIR', APP_STATE_DIR . '/downloads');
define('PROJECT_RUNTIME_DIR', APP_STATE_DIR . '/projects');
define('PROJECTS_DIR', APP_ROOT . '/projects');
define('PROJECT_DEFINITION_DIR', PROJECTS_DIR . '/definitions');
define('WORKFLOW_DIR', PROJECTS_DIR . '/workflows');

// Fallback for hosts without mbstring.
if (!function_exists('mb_substr')) {
    function mb_substr($string, $start, $length = null, $encoding = null) {
        return $length === null ? substr((string)$string, (int)$start) : substr((string)$string, (int)$start, (int)$length);
    }
}
if (!function_exists('mb_strlen')) {
    function mb_strlen($string, $encoding = null) { return strlen((string)$string); }
}
if (!function_exists('mb_strtolower')) {
    function mb_strtolower($string, $encoding = null) { return strtolower((string)$string); }
}

define('DISABLE_LEGACY_MASTER_LOGIN', true);

define('WORKER_TOKEN_PREFIX', 'pzwrk_');
define('WORKER_TOKEN_DEFAULT_TTL_DAYS', 180);

function pz_base64url_random(int $bytes = 48): string {
    return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
}

function pz_database_migration_runner(): DatabaseMigrationRunner {
    return new DatabaseMigrationRunner(DB_PATH, DB_MIGRATIONS_DIR, DB_BACKUP_DIR);
}

function pz_database_migration_health(): DatabaseMigrationHealth {
    return pz_database_migration_runner()->health();
}

function pz_migrate_database(): PDO {
    return pz_database_migration_runner()->run();
}

function pz_database(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $health = pz_database_migration_health();
        } catch (DatabaseMigrationException | PDOException $exception) {
            throw new DatabaseNotReadyException('Database migration configuration is invalid.', 0, $exception);
        }
        if (!$health->isReady()) {
            throw new DatabaseNotReadyException($health->message);
        }
        $pdo = ApplicationDatabase::connect(DB_PATH);
    }

    return $pdo;
}

function pz_database_not_ready_response(): never {
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => false,
        'error' => 'Database is not ready.',
        'code' => 'database_not_ready',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function pz_worker_command_queue(): DatabaseCommandQueue {
    return new DatabaseCommandQueue(pz_database());
}

function pz_worker_token_pdo(): PDO {
    return pz_database();
}

function pz_worker_token_hash(string $token): string {
    return hash_hmac('sha256', $token, WORKER_TOKEN_PEPPER);
}

function pz_issue_worker_token(string $label = 'worker', string $createdBy = ''): string {
    $label = trim(mb_substr($label, 0, 120));
    if ($label === '') $label = 'worker';
    $createdBy = trim(mb_substr($createdBy, 0, 120));
    $token = WORKER_TOKEN_PREFIX . pz_base64url_random(48);
    $hash = pz_worker_token_hash($token);
    $expires = date('Y-m-d H:i:s', time() + WORKER_TOKEN_DEFAULT_TTL_DAYS * 86400);
    $pdo = pz_worker_token_pdo();
    $st = $pdo->prepare("INSERT INTO comfy_worker_tokens(token_hash,label,created_by,expires_at) VALUES(?,?,?,?)");
    $st->execute([$hash, $label, $createdBy, $expires]);
    return $token;
}

function pz_verify_worker_token(string $token): bool {
    $token = trim($token);
    if ($token === '' || strlen($token) > 180 || !str_starts_with($token, WORKER_TOKEN_PREFIX)) return false;
    $hash = pz_worker_token_hash($token);
    try {
        $pdo = pz_worker_token_pdo();
        $st = $pdo->prepare("SELECT id, active, expires_at FROM comfy_worker_tokens WHERE token_hash=? LIMIT 1");
        $st->execute([$hash]);
        $row = $st->fetch();
        if (!$row || (int)$row['active'] !== 1) return false;
        if (!empty($row['expires_at']) && strtotime((string)$row['expires_at']) < time()) return false;
        $ip = pz_client_ip_simple();
        $ua = mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 240);
        $pdo->prepare("UPDATE comfy_worker_tokens SET last_seen=datetime('now'), last_ip=?, last_user_agent=? WHERE id=?")
            ->execute([$ip, $ua, (int)$row['id']]);
        return true;
    } catch (DatabaseNotReadyException $exception) {
        throw $exception;
    } catch (Throwable $e) {
        return false;
    }
}

function pz_list_worker_tokens(): array {
    try {
        $pdo = pz_worker_token_pdo();
        return $pdo->query("SELECT id,label,active,created_at,created_by,last_seen,last_ip,revoked_at,expires_at FROM comfy_worker_tokens ORDER BY id DESC LIMIT 200")->fetchAll();
    } catch (DatabaseNotReadyException $exception) {
        throw $exception;
    } catch (Throwable $e) {
        return [];
    }
}

function pz_revoke_worker_token(int $id): bool {
    if ($id <= 0) return false;
    try {
        $st = pz_worker_token_pdo()->prepare("UPDATE comfy_worker_tokens SET active=0, revoked_at=datetime('now') WHERE id=?");
        $st->execute([$id]);
        return $st->rowCount() > 0;
    } catch (DatabaseNotReadyException $exception) {
        throw $exception;
    } catch (Throwable $e) {
        return false;
    }
}

function pz_revoke_all_worker_tokens(): int {
    try {
        $st = pz_worker_token_pdo()->prepare("UPDATE comfy_worker_tokens SET active=0, revoked_at=datetime('now') WHERE active=1");
        $st->execute();
        return $st->rowCount();
    } catch (DatabaseNotReadyException $exception) {
        throw $exception;
    } catch (Throwable $e) {
        return 0;
    }
}



// Session cookie
define('SESSION_NAME', 'pz_comfy_secure_2026');

// Limity
define('RATE_LIMIT_PER_HOUR', 200);
define('LOGIN_RATE_LIMIT_PER_15_MIN', 12);

// Povolené typy vstupních obrázků
define('ALLOWED_IMAGE_MIME', serialize([
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
]));

// Povolené typy výsledných videí
define('ALLOWED_VIDEO_EXT', serialize(['mp4', 'webm', 'mov', 'mkv', 'gif']));

// Automatický překlad promptu do angličtiny
define('TRANSLATE_PROMPT_DEFAULT', true);
define('TRANSLATE_PROVIDER', 'google_gtx');
define('TRANSLATE_SOURCE_LANG', 'cs');
define('TRANSLATE_TARGET_LANG', 'en');
define('TRANSLATE_TIMEOUT_SECONDS', 12);

// Název webu
define('APP_TITLE', 'PZ COMFY VIDEO REMOTE');

function pz_is_https(): bool {
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
        return strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https';
    }
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
}

function pz_security_headers(bool $noStore = true): void {
    if (!headers_sent()) {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: same-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
        if ($noStore) header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        if (pz_is_https()) header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

function pz_start_secure_session(): void {
    if (session_status() !== PHP_SESSION_NONE) return;
    session_name(SESSION_NAME);
    $secure = pz_is_https();
    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    } else {
        session_set_cookie_params(0, '/; samesite=Lax', '', $secure, true);
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');
    session_start();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}

function pz_csrf_token(): string {
    pz_start_secure_session();
    return (string)($_SESSION['csrf_token'] ?? '');
}

function pz_verify_csrf(): bool {
    pz_start_secure_session();
    $sent = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if ($sent === '' && isset($_POST['csrf_token'])) $sent = (string)$_POST['csrf_token'];
    $real = (string)($_SESSION['csrf_token'] ?? '');
    return $sent !== '' && $real !== '' && hash_equals($real, $sent);
}

function pz_verify_config_login(string $username, string $password): bool {
    $username = trim($username);
    if ($username === '' || !hash_equals(LOGIN_USERNAME, $username)) return false;
    return password_verify($password, LOGIN_PASSWORD_HASH);
}

function pz_login_session(array $user): void {
    pz_start_secure_session();
    session_regenerate_id(true);
    $_SESSION['authenticated'] = true;
    $_SESSION['role'] = (string)($user['role'] ?? 'admin');
    $_SESSION['is_admin'] = (($_SESSION['role'] ?? '') === 'admin');
    $_SESSION['username'] = (string)($user['username'] ?? LOGIN_USERNAME);
    if (!empty($user['id'])) $_SESSION['user_id'] = (int)$user['id'];
    else unset($_SESSION['user_id']);
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function pz_logout_session(): void {
    pz_start_secure_session();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], (bool)$p['secure'], (bool)$p['httponly']);
    }
    session_destroy();
}

function pz_client_ip_simple(): string {
    foreach (['HTTP_CF_CONNECTING_IP','HTTP_X_FORWARDED_FOR','REMOTE_ADDR'] as $k) {
        if (!empty($_SERVER[$k])) {
            $v = trim(explode(',', (string)$_SERVER[$k])[0]);
            if (filter_var($v, FILTER_VALIDATE_IP)) return $v;
        }
    }
    return 'unknown';
}

function pz_login_throttle_check(PDO $pdo): ?string {
    $pdo->prepare("DELETE FROM comfy_login_failures WHERE created_at < datetime('now','-15 minutes')")->execute();
    $ip = pz_client_ip_simple();
    $st = $pdo->prepare("SELECT COUNT(*) FROM comfy_login_failures WHERE ip=?");
    $st->execute([$ip]);
    if ((int)$st->fetchColumn() >= LOGIN_RATE_LIMIT_PER_15_MIN) {
        return 'Moc špatných pokusů. Zkus to za pár minut.';
    }
    return null;
}

function pz_login_throttle_record(PDO $pdo, string $username, bool $success): void {
    try {
        $ip = pz_client_ip_simple();
        if ($success) {
            $pdo->prepare("DELETE FROM comfy_login_failures WHERE ip=?")->execute([$ip]);
        } else {
            $pdo->prepare("INSERT INTO comfy_login_failures(ip,username) VALUES(?,?)")->execute([$ip, mb_substr($username, 0, 80)]);
        }
    } catch (Throwable $e) {}
}
