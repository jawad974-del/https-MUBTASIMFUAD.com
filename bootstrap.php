<?php
declare(strict_types=1);

$environmentFile = __DIR__ . DIRECTORY_SEPARATOR . '.env';
if (is_file($environmentFile) && is_readable($environmentFile)) {
    foreach (file($environmentFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$name, $value] = explode('=', $line, 2);
        $name = trim($name);
        $value = trim(trim($value), "\"'");
        if (preg_match('/^[A-Z][A-Z0-9_]*$/', $name) && getenv($name) === false) {
            putenv($name . '=' . $value);
            $_ENV[$name] = $value;
        }
    }
}

const OWNER_NAME = 'MUBTASIM FUAD';
const OWNER_USERNAME = 'mubtasim';
const MAX_UPLOAD_BYTES = 20 * 1024 * 1024;
const MAX_CV_BYTES = 20 * 1024 * 1024;

function config(string $name, ?string $default = null): ?string
{
    $value = getenv($name);
    return $value === false ? $default : $value;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = config('DB_HOST');
    $database = config('DB_NAME');
    $username = config('DB_USER');
    $password = config('DB_PASSWORD');
    if (!$host || !$database || !$username || $password === null) {
        throw new RuntimeException('Database environment is not configured.');
    }

    $port = config('DB_PORT', '3306');
    $pdo = new PDO(
        "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
    return $pdo;
}

function storage_directory(): string
{
    $directory = config('PRIVATE_STORAGE_DIR', dirname(__DIR__) . DIRECTORY_SEPARATOR . 'mubtasim-private');
    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Private storage directory could not be created.');
    }
    $resolved = realpath($directory);
    $webRoot = realpath(__DIR__);
    if ($resolved === false || $webRoot === false) {
        throw new RuntimeException('Private storage location could not be resolved.');
    }
    $resolvedPath = strtolower(rtrim($resolved, DIRECTORY_SEPARATOR));
    $webRootPath = strtolower(rtrim($webRoot, DIRECTORY_SEPARATOR));
    if ($resolvedPath === $webRootPath || str_starts_with($resolvedPath, $webRootPath . DIRECTORY_SEPARATOR)) {
        throw new RuntimeException('Private storage must be outside the public web root.');
    }
    return $resolved;
}

function json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function read_json_body(): array
{
    $length = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($length > 1024 * 1024) {
        json_response(['error' => 'The request body is too large.'], 413);
    }
    $raw = file_get_contents('php://input');
    try {
        $data = json_decode($raw === false ? '' : $raw, true, 32, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        json_response(['error' => 'The request body must be valid JSON.'], 400);
    }
    if (!is_array($data)) {
        json_response(['error' => 'The request body must be a JSON object.'], 400);
    }
    return $data;
}

function setting(string $key, mixed $fallback = null): mixed
{
    $query = db()->prepare('SELECT setting_value FROM site_settings WHERE setting_key = ?');
    $query->execute([$key]);
    $value = $query->fetchColumn();
    return $value === false ? $fallback : json_decode((string)$value, true, 32, JSON_THROW_ON_ERROR);
}

function save_setting(string $key, mixed $value, bool $ownerUpdated = true): void
{
    $encoded = json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    $query = db()->prepare(
        'INSERT INTO site_settings (setting_key, setting_value, owner_updated) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), owner_updated = VALUES(owner_updated)'
    );
    $query->execute([$key, $encoded, $ownerUpdated ? 1 : 0]);
}

function client_ip(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 0, 45);
}

function new_uuid(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    $hex = bin2hex($bytes);
    return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20, 12);
}

function log_activity(string $action, array $detail = []): void
{
    if (empty($_SESSION['owner_id'])) {
        return;
    }
    $statement = db()->prepare(
        'INSERT INTO admin_activity (owner_id, action, detail, ip_address) VALUES (?, ?, ?, ?)'
    );
    $statement->execute([
        (int)$_SESSION['owner_id'],
        substr($action, 0, 80),
        json_encode($detail, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
        client_ip(),
    ]);
}

function same_origin(): bool
{
    global $isHttps;
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if ($origin === '' || $host === '') {
        return false;
    }
    $parsed = parse_url($origin);
    $scheme = $isHttps ? 'https' : 'http';
    return isset($parsed['scheme'], $parsed['host'])
        && strtolower($parsed['host']) === strtolower(preg_replace('/:\d+$/', '', $host))
        && strtolower($parsed['scheme']) === $scheme
        && (!isset($parsed['port']) || (int)$parsed['port'] === (int)($_SERVER['SERVER_PORT'] ?? ($scheme === 'https' ? 443 : 80)));
}

function require_same_origin(): void
{
    if (!same_origin()) {
        json_response(['error' => 'A same-origin request is required.'], 403);
    }
}

function require_csrf(): void
{
    $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $expected = $_SESSION['csrf_token'] ?? '';
    if (!is_string($provided) || !is_string($expected) || $expected === '' || !hash_equals($expected, $provided)) {
        json_response(['error' => 'The security token is missing, invalid, or expired. Refresh and try again.'], 403);
    }
}

function require_owner(): void
{
    if (empty($_SESSION['owner_id']) || empty($_SESSION['session_hash'])) {
        json_response(['error' => 'Owner sign-in required.'], 401);
    }
    $query = db()->prepare(
        'SELECT owner_id, expires_at, revoked_at FROM owner_sessions WHERE session_hash = ?'
    );
    $query->execute([$_SESSION['session_hash']]);
    $session = $query->fetch();
    if (
        !$session
        || (int)$session['owner_id'] !== 1
        || $session['revoked_at'] !== null
        || strtotime($session['expires_at'] . ' UTC') <= time()
    ) {
        session_destroy();
        json_response(['error' => 'Owner session expired. Sign in again.'], 401);
    }
    db()->prepare('UPDATE owner_sessions SET last_seen_at = CURRENT_TIMESTAMP WHERE session_hash = ?')
        ->execute([$_SESSION['session_hash']]);
}

function valid_url_or_empty(mixed $value, int $maxLength = 500): bool
{
    return is_string($value)
        && strlen($value) <= $maxLength
        && ($value === '' || (filter_var($value, FILTER_VALIDATE_URL) !== false && in_array(strtolower((string)parse_url($value, PHP_URL_SCHEME)), ['https', 'http'], true)));
}

function safe_string(mixed $value, int $maximum, bool $allowEmpty = true): bool
{
    return is_string($value) && strlen($value) <= $maximum && ($allowEmpty || trim($value) !== '');
}

$trustedProxyIp = config('TRUST_PROXY_IP');
$trustedProxy = $trustedProxyIp !== null && hash_equals($trustedProxyIp, (string)($_SERVER['REMOTE_ADDR'] ?? ''));
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || ($trustedProxy && config('APP_ENV') === 'production' && config('TRUST_PROXY_HTTPS') === '1' && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
if (config('APP_ENV') === 'production' && !$isHttps) {
    http_response_code(400);
    exit('HTTPS is required.');
}

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.cookie_httponly', '1');
session_name('mubtasim_owner');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Strict',
]);
session_start();
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
if ($isHttps) {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}
