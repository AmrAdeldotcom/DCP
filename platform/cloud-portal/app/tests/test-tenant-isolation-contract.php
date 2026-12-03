<?php
declare(strict_types=1);

$base = dirname(__DIR__);
$device = file_get_contents($base . '/app/Infrastructure/Persistence/DeviceRepository.php');
$operations = file_get_contents($base . '/app/Infrastructure/Persistence/OperationRepository.php');
$users = file_get_contents($base . '/app/Infrastructure/Persistence/UserRepository.php');
$session = file_get_contents($base . '/app/Core/Session.php');
$bootstrap = file_get_contents($base . '/config/bootstrap.php');
$admin = file_get_contents($base . '/app/Http/Controllers/AdminController.php');
$publicPage = file_get_contents($base . '/views/public/page.php');
$geo = file_get_contents($base . '/app/Application/Services/GeoLocationService.php');
$legacy = file_get_contents(dirname(__DIR__, 2) . '/legacy/index.php');
$schema = file_get_contents($base . '/database/migrations/001_official_portal.sql');
$htaccess = file_get_contents(dirname(__DIR__, 2) . '/.htaccess');

$checks = [
    'device inventory is scoped to the authenticated account' =>
        str_contains($device, 'WHERE d.user_id=? AND d.revoked_at IS NULL'),
    'device revocation includes both device ID and owning user ID' =>
        str_contains($device, 'UPDATE devices SET revoked_at=NOW() WHERE id=? AND user_id=?'),
    'map visibility can only be changed by the device owner' =>
        str_contains($device, 'SELECT id FROM devices WHERE id=? AND user_id=? AND revoked_at IS NULL'),
    'pairing revocation is limited to pairings touching the account owner device' =>
        str_contains($device, '(a.user_id=? OR b.user_id=?)'),
    'pending pairing and connection requests are limited to the account owner devices' =>
        str_contains($device, '(a.user_id=? OR b.user_id=?)'),
    'connection inventory is limited to pairings touching the account owner devices' =>
        str_contains($device, 'AND (a.user_id=? OR b.user_id=?)'),
    'operation totals are account-scoped' =>
        str_contains($operations, 'FROM cloud_operations WHERE user_id=?'),
    'recent operation rows are account-scoped' =>
        str_contains($operations, 'WHERE user_id=? ORDER BY id DESC'),
    'public map markers require global enablement and per-device opt-in' =>
        str_contains($device, "setting_key='map_public_enabled'") && str_contains($device, 'WHERE l.map_public=1'),
    'public map output is rounded and aggregated without exposing device identifiers' =>
        str_contains($device, 'ROUND(l.latitude,1)') && str_contains($device, 'ROUND(l.longitude,1)') && str_contains($device, 'COUNT(*) AS count') && !str_contains($device, 'SELECT l.device_id'),
    'geolocation lookup is skipped unless the device explicitly opted in' =>
        str_contains($geo, 'if (!$consent || (int)$consent[\'map_public\']!==1) return;'),
    'public CMS page content is HTML-escaped on output' =>
        str_contains($publicPage, '$safe($pageContent)'),
    'admin navigation URLs reject unsafe schemes and protocol-relative URLs' =>
        str_contains($admin, "!preg_match('~^(?:/(?!/)[^\\\\s]*|https://"),
    'CMS admin actions require an authenticated admin role' =>
        str_contains($admin, "['owner_admin','admin']"),
    'CMS mutations verify the session CSRF token' =>
        substr_count($admin, 'Session::verifyCsrf($_POST[\'csrf\']??null)') >= 3,
    'successful login rotates the session identifier' =>
        str_contains($session, 'session_regenerate_id(true)'),
    'session cookie is Secure, HttpOnly, SameSite Lax and strict-mode' =>
        str_contains($bootstrap, "'secure' => true") && str_contains($bootstrap, "'httponly' => true") && str_contains($bootstrap, "'samesite' => 'Lax'") && str_contains($bootstrap, "session.use_strict_mode"),
    'CSRF comparison uses constant-time hash_equals' =>
        str_contains($session, 'hash_equals($expected, $token)'),
    'new accounts default to the least-privileged user role' =>
        str_contains($users, 'return (string) ($row[\'role\'] ?? \'user\')') && str_contains($schema, "DEFAULT 'user'"),
    'device and account bearer tokens are stored as hashes rather than plaintext' =>
        str_contains($legacy, 'hash_token($t)') && str_contains($legacy, 'hash_token($token)'),
    'device API authorization binds a device token to the exact device record' =>
        str_contains($legacy, 'WHERE token_hash=?') && str_contains($legacy, 'AND revoked_at IS NULL'),
    'pairing requests require a six-digit target PIN and a live single-use invitation' =>
        str_contains($legacy, 'preg_match(\'/^[0-9]{6}$/\',$pin)') && str_contains($legacy, 'pc.used_at IS NULL') && str_contains($legacy, 'pc.expires_at>NOW()'),
    'remote terminal API checks the owner-granted terminal.full scope' =>
        str_contains($legacy, 'has_pair_scope($source[\'id\'],$target,\'terminal.full\')'),
    'private source and data directories are denied before the PHP front controller' =>
        str_contains($htaccess, 'RewriteRule ^(?:app|legacy|database|config|views|resources|var)(?:/|$) - [F,L,NC]'),
];

$failed = 0;
foreach ($checks as $label => $ok) {
    echo ($ok ? 'PASS' : 'FAIL') . ': ' . $label . PHP_EOL;
    if (!$ok) $failed++;
}
echo count($checks) . ' tenant/security contracts; ' . $failed . ' failed.' . PHP_EOL;
exit($failed ? 1 : 0);
