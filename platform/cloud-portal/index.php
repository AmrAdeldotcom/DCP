<?php
declare(strict_types=1);

$dcpProjectRoot = __DIR__;
$dataRoot = $dcpProjectRoot . '/.dcp-data';
if (!is_dir($dataRoot) && !@mkdir($dataRoot, 0700, true) && !is_dir($dataRoot)) {
    http_response_code(503); exit('DCP Cloud storage is unavailable.');
}
@chmod($dataRoot, 0700);
$GLOBALS['DCP_CLOUD_DATA_ROOT'] = $dataRoot;
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
if ($path === '/.well-known/mcp-server-card' && in_array($method, ['GET','HEAD','OPTIONS'], true)) {
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, HEAD, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, If-None-Match');
    header('Access-Control-Expose-Headers: ETag');
    header('Cache-Control: public, max-age=3600');
    if ($method === 'OPTIONS') { http_response_code(204); exit; }
    $cardFile = __DIR__ . '/.well-known/mcp-server-card';
    if (!is_file($cardFile)) { http_response_code(404); exit; }
    $cardBody = (string)file_get_contents($cardFile);
    $etag = '"' . hash('sha256', $cardBody) . '"';
    header('Content-Type: application/mcp-server-card+json; charset=utf-8');
    header('ETag: ' . $etag);
    if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) { http_response_code(304); exit; }
    echo $cardBody;
    exit;
}
if ($method === 'HEAD') {
    $method = 'GET';
    ob_start();
    register_shutdown_function(static function (): void { while (ob_get_level() > 0) ob_end_clean(); });
}
if ($method === 'GET' && !headers_sent()) {
    header('Link: <https://dcp.digipl.com/llms.txt>; rel="describedby"; type="text/plain", <https://dcp.digipl.com/llms.md>; rel="alternate"; type="text/markdown", <https://dcp.digipl.com/assets/openapi.yaml>; rel="service-desc"; type="application/vnd.oai.openapi+yaml"');
    $accept = strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? ''));
    if (str_contains($accept, 'text/markdown') && in_array($path, ['/', '/docs'], true)) {
        $markdown = $dcpProjectRoot . ($path === '/docs' ? '/docs.md' : '/llms.md');
        if (is_file($markdown)) {
            header('Content-Type: text/markdown; charset=utf-8');
            header('Vary: Accept');
            header('Cache-Control: public, max-age=300');
            readfile($markdown);
            exit;
        }
    }
}
/*
 * Shared-hosting file cache: cache only public, anonymous GET responses.
 * The cache lives under the protected .dcp-data directory inside the canonical project root and avoids opening PDO on a hit.
 * Private/authenticated routes and every mutation always bypass this layer.
 */
$cacheDir = $dataRoot . '/cache/http';
$cacheRead = static function (string $key) use ($cacheDir): ?string {
    $file = $cacheDir . '/' . hash('sha256', $key) . '.json';
    if (!is_file($file)) return null;
    $raw = @file_get_contents($file);
    if (!is_string($raw) || $raw === '') return null;
    $entry = json_decode($raw, true);
    if (!is_array($entry) || !isset($entry['expires'], $entry['body']) || (int)$entry['expires'] < time() || !is_string($entry['body'])) {
        @unlink($file);
        return null;
    }
    return $entry['body'];
};
$cacheWrite = static function (string $key, string $body, int $ttl) use ($cacheDir): void {
    if (!is_dir($cacheDir) && !@mkdir($cacheDir, 0700, true) && !is_dir($cacheDir)) return;
    $file = $cacheDir . '/' . hash('sha256', $key) . '.json';
    $tmp = @tempnam($cacheDir, '.dcp-cache-');
    if ($tmp === false) return;
    $payload = json_encode(['expires'=>time()+max(1,$ttl),'body'=>$body], JSON_UNESCAPED_SLASHES);
    if (!is_string($payload) || @file_put_contents($tmp, $payload, LOCK_EX) === false || !@rename($tmp, $file)) @unlink($tmp);
};
$anonymousGet = $method === 'GET' && !isset($_COOKIE['DCPSESSID']);
$allowedLocales = ['ar','de','en','es','fr','ja','nl','pt','zh'];
if (isset($_GET['lang']) && in_array(strtolower((string)$_GET['lang']), $allowedLocales, true) && !headers_sent()) setcookie('DCP_LANG', strtolower((string)$_GET['lang']), ['expires'=>time()+31536000,'path'=>'/','secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off','httponly'=>true,'samesite'=>'Lax']);
if ($anonymousGet && (in_array($path, ['/', '/about', '/overview', '/security', '/developers', '/docs', '/privacy', '/terms'], true) || $path === '/api/v1/public/device-map')) define('DCP_SKIP_SESSION', true);
if (in_array($path, ['/mcp','/oauth/token','/oauth/register','/oauth/revoke','/.well-known/oauth-protected-resource','/.well-known/oauth-protected-resource/mcp','/.well-known/oauth-authorization-server'], true) && !defined('DCP_SKIP_SESSION')) define('DCP_SKIP_SESSION', true);
$publicHtml = $anonymousGet && in_array($path, ['/', '/about', '/overview', '/security', '/developers', '/docs', '/privacy', '/terms'], true);
if ($publicHtml) {
    $allowedLocales = ['ar','de','en','es','fr','ja','nl','pt','zh'];
    $requestedLocale = strtolower((string)($_GET['lang'] ?? $_COOKIE['DCP_LANG'] ?? 'en'));
    $locale = in_array($requestedLocale, $allowedLocales, true) ? $requestedLocale : 'en';
    $key = 'html:v2:' . $path . ':' . $locale;
    $cached = $cacheRead($key);
    if ($cached !== null) {
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: public, max-age=60, stale-while-revalidate=240');
        header('X-DCP-Cache: HIT');
        echo $cached;
        exit;
    }
    header('Cache-Control: public, max-age=60, stale-while-revalidate=240');
    header('X-DCP-Cache: MISS');
    ob_start();
    register_shutdown_function(static function () use ($cacheWrite, $key): void {
        $lastError = error_get_last();
        $fatal = is_array($lastError) && in_array((int)($lastError['type'] ?? 0), [E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR], true);
        if ($fatal && http_response_code() === 200) http_response_code(500);
        $body = ob_get_contents();
        if (!$fatal && http_response_code() === 200 && is_string($body) && $body !== '') $cacheWrite($key, $body, 300);
        if (ob_get_level() > 0) ob_end_flush();
    });
}

if ($anonymousGet && $path === '/api/v1/public/device-map') {
    $key = 'json:v1:public-device-map';
    $cached = $cacheRead($key);
    if ($cached !== null) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: public, max-age=45, stale-while-revalidate=30');
        header('X-DCP-Cache: HIT');
        echo $cached;
        exit;
    }
    header('Cache-Control: public, max-age=45, stale-while-revalidate=30');
    header('X-DCP-Cache: MISS');
    ob_start();
    register_shutdown_function(static function () use ($cacheWrite, $key): void {
        $lastError = error_get_last();
        $fatal = is_array($lastError) && in_array((int)($lastError['type'] ?? 0), [E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR], true);
        if ($fatal && http_response_code() === 200) http_response_code(500);
        $body = ob_get_contents();
        if (!$fatal && http_response_code() === 200 && is_string($body) && $body !== '') $cacheWrite($key, $body, 60);
        if (ob_get_level() > 0) ob_end_flush();
    });
}

if (($path === '/instinct' || $path === '/instinct/') && $method === 'GET') {
    require $dcpProjectRoot . '/legacy/external-agent-portal.php';
    dcp_external_agent_portal();
}

/* Preserve the deployed DCP Core API contract while the official portal is migrated. */
if (str_starts_with($path, '/api/v1/') && $path !== '/api/v1/public/device-map') {
    $boot = require $dcpProjectRoot . '/app/config/bootstrap.php';
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    $pdo = $boot['pdo'];
    $GLOBALS['DCP_SHARED_PDO'] = $pdo;
    $requestPath = preg_replace('/[a-f0-9-]{36}/i', '{id}', $path) ?: $path;
    $skip = str_contains($path, '/heartbeat') || str_ends_with($path, '/signals') || str_ends_with($path, '/health');
    if (!$skip) {
        register_shutdown_function(static function () use ($pdo, $requestPath, $method, $dataRoot): void {
            try {
                $header = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
                if (!preg_match('/^Bearer\s+(.+)$/i', $header, $match)) return;
                $token = trim($match[1]); if (strlen($token) < 40) return;
                $key = (string) getenv('APP_KEY'); $hash = hash_hmac('sha256', $token, $key);
                $userId = isset($GLOBALS['DCP_AUTH_USER_ID']) ? (int)$GLOBALS['DCP_AUTH_USER_ID'] : null;
                $deviceId = isset($GLOBALS['DCP_AUTH_DEVICE_ID']) ? (string)$GLOBALS['DCP_AUTH_DEVICE_ID'] : null;
                if ($userId === null && $deviceId === null) {
                    $q = $pdo->prepare('SELECT user_id FROM api_tokens WHERE token_hash=? AND expires_at>NOW() LIMIT 1'); $q->execute([$hash]);
                    $uid = $q->fetchColumn(); if ($uid !== false) $userId = (int) $uid;
                    if ($userId === null) {
                        $q = $pdo->prepare('SELECT id,user_id FROM devices WHERE token_hash=? AND revoked_at IS NULL LIMIT 1'); $q->execute([$hash]); $device = $q->fetch(PDO::FETCH_ASSOC);
                        if ($device) { $deviceId = (string) $device['id']; $userId = $device['user_id'] !== null ? (int) $device['user_id'] : null; }
                    }
                }
                if (!$userId) return;
                $bytes=random_bytes(16);$bytes[6]=chr((ord($bytes[6])&15)|64);$bytes[8]=chr((ord($bytes[8])&63)|128);$hex=bin2hex($bytes);$requestId=substr($hex,0,8).'-'.substr($hex,8,4).'-'.substr($hex,12,4).'-'.substr($hex,16,4).'-'.substr($hex,20); $duration = max(0, min(120000, (int) ((microtime(true) - (float) ($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true))) * 1000)));
                $route = substr($method . ' ' . $requestPath, 0, 120);
                if ($userId !== null) {
                    $store = new DCP\Infrastructure\Persistence\TenantAccountStore($dataRoot, 'account:' . $userId);
                    $store->recordOperation($deviceId, $route, 'device_api', http_response_code() ?: 200, $duration, $requestId);
                }
            } catch (Throwable $e) { error_log('[DCP usage] ' . $e::class); }
        });
    }
    require $dcpProjectRoot . '/legacy/index.php';
    exit;
}

$boot = require $dcpProjectRoot . '/app/config/bootstrap.php';
if ($path === '/api/v1/public/device-map' && $method === 'GET') {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    $db = new DCP\Core\Database($boot['pdo']);
    $devices = new DCP\Infrastructure\Persistence\DeviceRepository($db);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: public, max-age=45, stale-while-revalidate=30');
    echo json_encode(['ok'=>true,'markers'=>$devices->publicMapMarkers()],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE); exit;
}

$db = new DCP\Core\Database($boot['pdo']);
$users = new DCP\Infrastructure\Persistence\UserRepository($db);
$devices = new DCP\Infrastructure\Persistence\DeviceRepository($db);
$operations = new DCP\Infrastructure\Persistence\OperationRepository($db, $boot['private_root']);
$cms = new DCP\Infrastructure\Persistence\CmsRepository($db);
$auth = new DCP\Application\Services\AuthService($db,$users);
$emailVerification = new DCP\Application\Services\EmailVerificationService($db,$users,$dataRoot);
$oauthService = new DCP\Application\Services\OAuthService($db->pdo());
$oauthController = new DCP\Http\Controllers\OAuthController($db,$oauthService,$dataRoot);
$mcpController = new DCP\Http\Controllers\McpController($db,$oauthService,$dataRoot);
$public = new DCP\Http\Controllers\PublicController($cms,$devices);
$contact = new DCP\Http\Controllers\ContactController($cms,$dataRoot);
$authController = new DCP\Http\Controllers\AuthController($auth,$users,$operations,$emailVerification);
$dashboard = new DCP\Http\Controllers\DashboardController($users,$devices,$operations);
$admin = new DCP\Http\Controllers\AdminController($db,$users,$cms,$dataRoot);

if ($path === '/.well-known/oauth-protected-resource' && $method === 'GET') $oauthController->protectedResourceMetadata();
if ($path === '/.well-known/oauth-protected-resource/mcp' && $method === 'GET') $oauthController->protectedResourceMetadata();
if ($path === '/.well-known/oauth-authorization-server' && $method === 'GET') $oauthController->authorizationServerMetadata();
if ($path === '/oauth/register' && $method === 'POST') $oauthController->registerClient();
if ($path === '/oauth/authorize' && in_array($method,['GET','POST'],true)) $oauthController->authorize();
if ($path === '/oauth/token' && $method === 'POST') $oauthController->token();
if ($path === '/oauth/revoke' && $method === 'POST') $oauthController->revoke();
if ($path === '/mcp' && in_array($method,['POST','OPTIONS'],true)) $mcpController->handle();

if ($path === '/' && $method === 'GET') $public->home();
if ($path === '/about' && $method === 'GET') $public->about();
if ($path === '/overview' && $method === 'GET') $public->overview();
if ($path === '/contact' && $method === 'GET') $contact->form();
if ($path === '/contact' && $method === 'POST') $contact->submit();
if ($path === '/login' && $method === 'GET') $authController->loginForm();
if ($path === '/login' && $method === 'POST') $authController->login();
if ($path === '/register' && $method === 'GET') $authController->registerForm();
if ($path === '/register' && $method === 'POST') $authController->register();
if ($path === '/verify-email' && $method === 'GET') $authController->verifyEmail();
if ($path === '/resend-verification' && $method === 'POST') $authController->resendVerification();
if ($path === '/logout' && $method === 'POST') $authController->logout();
if ($path === '/dashboard' && $method === 'GET') $dashboard->index();
if ($path === '/dashboard/devices' && $method === 'GET') $dashboard->devices();
if ($path === '/dashboard/operations' && $method === 'GET') $dashboard->operations();
if (preg_match('#^/dashboard/devices/([a-f0-9-]{36})/revoke$#i',$path,$m) && $method === 'POST') $dashboard->revokeDevice($m[1]);
if (preg_match('#^/dashboard/connections/(\d+)/revoke$#',$path,$m) && $method === 'POST') $dashboard->revokeConnection((int)$m[1]);
if (preg_match('#^/dashboard/devices/([a-f0-9-]{36})/map$#i',$path,$m) && $method === 'POST') $dashboard->mapVisibility($m[1]);
if ($path === '/admin' && $method === 'GET') $admin->index();
if ($path === '/admin/mail' && $method === 'POST') $admin->saveMailSettings();
if ($path === '/admin/integrations/revoke' && $method === 'POST') $admin->revokeIntegration();
if ($path === '/admin/mail/test' && $method === 'POST') $admin->testMailConnection();
if (preg_match('#^/admin/pages/(\d+)$#',$path,$m) && $method === 'POST') $admin->savePage((int)$m[1]);
if (preg_match('#^/admin/navigation/(\d+)$#',$path,$m) && $method === 'POST') $admin->saveNavigation((int)$m[1]);
if (preg_match('#^/admin/settings/([a-z0-9_-]+)$#',$path,$m) && $method === 'POST') $admin->saveSetting($m[1]);
if (in_array($path,['/security','/developers','/docs','/privacy','/terms'],true) && $method === 'GET') $public->page(ltrim($path,'/'));
http_response_code(404);
DCP\Core\View::render('public/not-found',['locale'=>DCP\Core\Helpers::locale(),'title'=>'Page not found'],'layouts/public');
