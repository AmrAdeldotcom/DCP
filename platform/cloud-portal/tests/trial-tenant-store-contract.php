<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/app/Infrastructure/Persistence/TenantAccountStore.php';
require_once dirname(__DIR__) . '/app/app/Infrastructure/Persistence/TrialTenantStore.php';

use DCP\Infrastructure\Persistence\TenantAccountStore;
use DCP\Infrastructure\Persistence\TrialTenantStore;

$root = sys_get_temp_dir() . '/dcp-trial-store-' . bin2hex(random_bytes(6));
$failures = 0;
$check = static function(bool $ok,string $label) use (&$failures): void { echo ($ok?'PASS: ':'FAIL: ').$label.PHP_EOL; if(!$ok)$failures++; };
$remove = static function(string $path) use (&$remove): void { if(!is_dir($path)){@unlink($path);return;} foreach(array_diff(scandir($path)?:[],['.','..']) as $name){$p=$path.'/'.$name;is_dir($p)?$remove($p):@unlink($p);} @rmdir($path); };
try {
    $trial = new TrialTenantStore($root, bin2hex(random_bytes(32)), 2);
    $a='aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'; $b='bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'; $c='cccccccc-cccc-4ccc-8ccc-cccccccccccc';
    $check($trial->registerDevice($a), 'First trial device is registered');
    $check($trial->registerDevice($a), 'Duplicate registration is idempotent and does not consume a slot');
    $check($trial->registerDevice($b), 'Second trial device respects configured cap');
    $check(!$trial->registerDevice($c) && $trial->deviceCount()===2, 'Trial device cap is enforced atomically');
    $trial->upsertUsage($a,'2026-12',500); $trial->upsertUsage($a,'2026-12',400);
    $trial->recordOperation($a,'device.snapshot','device_api',200,10,'trial-request-1');
    $trial->recordOperation($a,'device.snapshot','device_api',200,10,'trial-request-1');
    $snapshot=$trial->exportForPromotion();
    $account=new TenantAccountStore($root,'account:501');
    $account->importTrialSnapshot($snapshot); $account->importTrialSnapshot($snapshot);
    $summary=$account->usageSummary('2026-12',[$a,$b]);
    $check($summary['total']===500 && $summary['devices']===1, 'Promotion preserves monotonic usage without double-counting');
    $check(count($account->recentOperations(10))===1, 'Promotion imports operations once by unique request ID');
    $trial->markPromoted(501);
    $promoted=$trial->exportForPromotion();
    $check($promoted['promoted_to_account']===501 && $promoted['device_ids']===[], 'Promoted trial tenant becomes read-only for further export');
    $afterPromotion=new TrialTenantStore($root, bin2hex(random_bytes(32)), 2);
    $afterPromotion->registerDevice($c);
    $afterPromotion->markPromoted(502);
    $check($afterPromotion->registerDevice('dddddddd-dddd-4ddd-8ddd-dddddddddddd')===false, 'Promoted trial tenant rejects new device registration');
    $writeBlocked=false; try { $afterPromotion->upsertUsage($c,'2026-12',1); } catch (RuntimeException $e) { $writeBlocked=true; }
    $check($writeBlocked, 'Promoted trial tenant rejects new usage writes');
    $trialDir=glob($root.'/trials/*',GLOB_ONLYDIR)?:[];
    $accountDir=glob($root.'/tenants/*',GLOB_ONLYDIR)?:[];
    $modes=count($trialDir)===2 && count($accountDir)===1;
    foreach($trialDir as $dir) $modes=$modes && ((fileperms($dir)&0777)===0700) && ((fileperms($dir.'/trial.sqlite')&0777)===0600);
    $check($modes,'Trial tenant database is isolated with private 0700/0600 permissions');
} catch(Throwable $e) { $check(false,'Trial SQLite flow: '.$e::class.' '.$e->getMessage()); }
finally { $remove($root); }
echo $failures===0?"TRIAL_TENANT_STORE_PASS\n":"{$failures} TRIAL_TENANT_STORE_FAILURES\n";
exit($failures===0?0:1);
