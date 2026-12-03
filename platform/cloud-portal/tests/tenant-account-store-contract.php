<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/app/Infrastructure/Persistence/TenantAccountStore.php';
require_once dirname(__DIR__) . '/app/app/Infrastructure/Persistence/TenantSqliteCache.php';

use DCP\Infrastructure\Persistence\TenantAccountStore;
use DCP\Infrastructure\Persistence\TenantSqliteCache;

$root = sys_get_temp_dir() . '/dcp-account-store-' . bin2hex(random_bytes(6));
$failures = 0;
$check = static function (bool $ok, string $label) use (&$failures): void {
    echo ($ok ? 'PASS: ' : 'FAIL: ') . $label . PHP_EOL;
    if (!$ok) $failures++;
};
$removeTree = static function (string $path) use (&$removeTree): void {
    if (!is_dir($path)) { @unlink($path); return; }
    foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $entry) {
        $child = $path . DIRECTORY_SEPARATOR . $entry;
        is_dir($child) ? $removeTree($child) : @unlink($child);
    }
    @rmdir($path);
};
try {
    $a = new TenantAccountStore($root, 'account:101');
    $runtimeCache = new TenantSqliteCache($root, 'account:101');
    $check($runtimeCache->journalMode() === 'wal', 'Runtime snapshots share the account SQLite WAL database');
    $b = new TenantAccountStore($root, 'account:202');
    $deviceA = '11111111-1111-4111-8111-111111111111';
    $deviceB = '22222222-2222-4222-8222-222222222222';
    $a->upsertUsage($deviceA, '2026-12', 1000);
    $a->upsertUsage($deviceA, '2026-12', 800);
    $a->upsertUsage($deviceB, '2026-12', 250);
    $b->upsertUsage($deviceA, '2026-12', 99999);
    $summary = $a->usageSummary('2026-12', [$deviceA, $deviceB]);
    $check($summary['total'] === 1250 && $summary['devices'] === 2, 'Account monthly totals aggregate all linked devices and never decrease');
    $check($b->usageSummary('2026-12', [$deviceA])['total'] === 99999, 'Tenant SQLite databases are isolated by account');
    $check($a->usageSummary('2026-11', [$deviceA, $deviceB])['total'] === 0, 'Monthly usage remains partitioned by month');
    $a->recordOperation($deviceA, 'POST /api/v1/devices/snapshot', 'device_api', 200, 18, 'request-unique-1');
    $a->recordOperation($deviceA, 'POST /api/v1/devices/snapshot', 'device_api', 200, 18, 'request-unique-1');
    $a->recordOperation(null, 'POST /login', 'web', 200, 10, 'request-unique-2');
    $check(count($a->recentOperations(20)) === 2, 'Operation history is durable and request-id idempotent');
    $check($a->portalActionsThisMonth() === 1, 'Portal activity is counted from the tenant SQLite file');
    $dirs = glob($root . '/tenants/*', GLOB_ONLYDIR) ?: [];
    $modes = count($dirs) === 2;
    foreach ($dirs as $dir) {
        $modes = $modes && ((fileperms($dir) & 0777) === 0700);
        $db = $dir . '/account.sqlite';
        $modes = $modes && is_file($db) && ((fileperms($db) & 0777) === 0600);
    }
    $check($modes, 'Account directories and SQLite databases use private 0700/0600 permissions');
    $check(count(glob($dirs[0] . '/*.sqlite') ?: []) === 1, 'One SQLite database file is used per account for cache, usage and operations');
} catch (Throwable $error) {
    $check(false, 'Account store operations: ' . $error::class . ' ' . $error->getMessage());
} finally {
    $removeTree($root);
}
echo $failures === 0 ? "TENANT_ACCOUNT_STORE_PASS\n" : "{$failures} TENANT_ACCOUNT_STORE_CHECK(S) FAILED\n";
exit($failures === 0 ? 0 : 1);
