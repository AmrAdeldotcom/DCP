<?php
declare(strict_types=1);

$projectRoot = dirname(__DIR__, 2);
$privateRoot = $projectRoot . '/.dcp-data';
$envPath = $privateRoot . '/.env';
if (is_file($envPath)) {
    foreach (file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        if (strlen($value) >= 2 && (($value[0] === '"' && substr($value, -1) === '"') || ($value[0] === "'" && substr($value, -1) === "'"))) $value = substr($value, 1, -1);
        if ($key !== '') putenv($key . '=' . $value);
    }
}

$appKey = (string) getenv('APP_KEY');
if (strlen($appKey) < 32 || preg_match('/[^\\x21-\\x7E]/', $appKey)) {
    throw new RuntimeException('DCP Cloud APP_KEY is missing or invalid.');
}

date_default_timezone_set((string) (getenv('APP_TIMEZONE') ?: 'UTC'));
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

$appRoot = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($appRoot): void {
    $prefix = 'DCP\\';
    if (!str_starts_with($class, $prefix)) return;
    $relative = substr($class, strlen($prefix));
    $file = $appRoot . '/app/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($file)) require $file;
});

$dsn = 'mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';port=' . (getenv('DB_PORT') ?: '3306') . ';dbname=' . getenv('DB_NAME') . ';charset=utf8mb4';
$pdo = new PDO($dsn, (string) getenv('DB_USER'), (string) getenv('DB_PASSWORD'), [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);

if (PHP_SAPI !== 'cli' && !headers_sent() && !defined('DCP_SKIP_SESSION')) {
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('X-Frame-Options: DENY');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header('Cache-Control: no-store');
}

if (PHP_SAPI !== 'cli' && !defined('DCP_SKIP_SESSION') && session_status() !== PHP_SESSION_ACTIVE) {
    session_name('DCPSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_start();
}

return ['pdo' => $pdo, 'app_root' => $appRoot, 'private_root' => $privateRoot, 'env_path' => $envPath];
