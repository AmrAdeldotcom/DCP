<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$index=(string)file_get_contents($root.'/workspace/index.php');
$bootstrap=(string)file_get_contents($root.'/config/bootstrap.php');
$map=(string)file_get_contents($root.'/public/assets/js/world-map.js');
$css=(string)file_get_contents($root.'/public/assets/css/cloud.css');
$device=(string)file_get_contents($root.'/app/Infrastructure/Persistence/DeviceRepository.php');
$ops=(string)file_get_contents($root.'/app/Infrastructure/Persistence/OperationRepository.php');
$legacy=(string)file_get_contents($root.'/workspace/legacy/index.php');
$migration=(string)file_get_contents($root.'/database/migrations/003_device_usage_rollup.sql');
$localCloud=(string)file_get_contents('/Volumes/Data/DiGiPL/DCP/DCP-Source/platform/app/Services/CloudService.php');
$localApi=(string)file_get_contents('/Volumes/Data/DiGiPL/DCP/DCP-Source/platform/app/Controllers/ApiController.php');
$localJs=(string)file_get_contents('/Volumes/Data/DiGiPL/DCP/DCP-Source/platform/public/assets/app.js');
$devicesView=(string)file_get_contents($root.'/views/dashboard/devices.php');
$helpers=(string)file_get_contents($root.'/app/Core/Helpers.php');
$locales=(string)file_get_contents($root.'/app/locales/cloud.php');
$authLocales=(string)file_get_contents($root.'/app/locales/auth.php');
$publicController=(string)file_get_contents($root.'/app/Http/Controllers/PublicController.php');
$docsView=(string)file_get_contents($root.'/views/public/docs.php');
$mainLayout=(string)file_get_contents($root.'/views/layouts/main.php');
$authLayout=(string)file_get_contents($root.'/views/layouts/auth.php');
$networkFx=(string)file_get_contents($root.'/public/assets/js/network-fx.js');
$checks=[
 'Anonymous public HTML and device map use a private file cache before PDO bootstrap'=>strpos($index,'/cache/http')!==false && strpos($index,'$cacheRead($key)')<strpos($index,'require $privateRoot . ' . "'/app/config/bootstrap.php'") && str_contains($index,'DCP_SKIP_SESSION') && str_contains($index,"DCP_SHARED_PDO"),
 'Cache uses bounded TTL, atomic file replacement and no-store is bypassed only for anonymous cache routes'=>str_contains($index,'time()+max(1,$ttl)') && str_contains($index,'rename($tmp, $file)') && str_contains($bootstrap,'!defined(\'DCP_SKIP_SESSION\')'),
 'Public device-map JSON is cached for a short bounded interval'=>str_contains($index,'json:v1:public-device-map') && str_contains($index,'$cacheWrite($key, $body, 60)'),
 'World map is permanent and contains no Hostinger city/server-coordinate animation'=>str_contains($map,'DCP DC17') && str_contains($map,'const renderMap') && str_contains($map,'setInterval(refreshDeviceMarkers,900000)') && !str_contains($map,'CITIES') && !str_contains($map,'W_SPREAD'),
 'Official project SVG drives the dotted hero logo and theme-aware blue/red dots'=>str_contains($map,"assets/brand/digipl-icon.svg") && str_contains($map,'brandSvgReady') && str_contains($map,'brandPixel') && str_contains($map,'--dcp-logo-blue') && str_contains($map,'--dcp-logo-red'),
 'Map/logo blue dots adapt to a light color in dark theme while red stays official'=>str_contains($css,'[data-theme="dark"]{--dot:#EAF4F7;--dcp-map-dot:#EAF4F7') && str_contains($css,'--dcp-logo-red:#C22528'),
 'Mobile device management renders card-like rows with responsive layout'=>str_contains($devicesView,'dcp-device-table') && str_contains($css,'@media(max-width:640px)') && str_contains($css,'td[data-label]::before'),
 'Nine languages include translated landing and help-center content'=>str_contains($helpers,"'ar','de','en','es','fr','ja','nl','pt','zh'") && str_contains($locales,"'zh'=>[") && str_contains($locales,"'docs.section.start'") && str_contains($locales,"'home.identity'") && str_contains($mainLayout,'dcp-language-select') && str_contains($docsView,"Helpers::t('docs."),
 'Authentication network FX stays behind the login form and keeps a blue dark palette'=>str_contains($authLayout,'data-digipl-fx-auto') && str_contains($authLayout,'network-fx.js') && str_contains($css,'.dcp-auth-card{position:relative;z-index:2}') && str_contains($networkFx,'rgba(88,166,206,.92)'),
 'Login and register have translated labels across the nine locale set'=>str_contains($authLocales,"'zh'=>[") && str_contains($authLocales,"'auth.sign_in'") && str_contains($authLayout,'data-digipl-fx-auto'),
 'Public help center and OpenAPI reference are routed and staged'=>str_contains($publicController,"\$slug==='docs'") && str_contains($docsView,'DCP Help Center') && is_file($root.'/workspace/assets/openapi.yaml'),
 'Map privacy copy discloses coarse IPWho.is lookup and rounded-coordinate storage'=>str_contains($locales,'IPwho.is') && str_contains($docsView,'IPwho.is') && str_contains($docsView,'عناوين IP الخام'),
 'Existing 30-second heartbeat and 90-second presence contract is preserved'=>str_contains($device,'INTERVAL 90 SECOND') && str_contains($legacy,'DATE_SUB(NOW(),INTERVAL 90 SECOND)') && str_contains($legacy,'DATE_ADD(NOW(),INTERVAL 360 SECOND)'),
 'Device usage migration is per device/month and keeps account identity via devices FK'=>str_contains($migration,'PRIMARY KEY (device_id, month)') && str_contains($migration,'REFERENCES devices(id)'),
 'Cloud API accepts only authenticated, account-linked device snapshots'=>str_contains($legacy,"/api/v1/devices/usage") && str_contains($legacy,'device_account_link_required') && str_contains($legacy,'GREATEST(request_count,VALUES(request_count))'),
 'Local DCP sends only a bounded monthly count and throttles syncs to ten minutes'=>str_contains($localCloud,'syncUsageSnapshot') && str_contains($localCloud,'time()-$lastAt<600') && str_contains($localCloud,"'/devices/usage'"),
 'Connections usage endpoint attempts the account-level snapshot sync'=>str_contains($localApi,'syncUsageSnapshot($month,$requests)'),
 'Cloud Operations sums monthly counters across every account-linked device'=>str_contains($ops,'SUM(u.request_count)') && str_contains($ops,'d.user_id=?') && str_contains($ops,'COUNT(DISTINCT u.device_id)'),
 'DCP Local status heartbeat is throttled and cumulative usage snapshots sync on startup and every ten visible minutes'=>str_contains($localJs,'refreshDcpLocalUsage().catch(()=>{})') && str_contains($localJs,'refreshDcpLocalUsage().catch(()=>{})},600000') && str_contains($localApi,"\\$path!=='/api/usage'") && str_contains($localCloud,'time()-$lastAt<600'),
 'DCP Local status heartbeat is throttled to four minutes and background refresh to five minutes'=>str_contains($localJs,'now-lastAt<240000') && str_contains($localJs,'loadCloudStatus()},300000)'),
 'Pairing PIN is generated locally on demand and remains visible without Cloud'=>!str_contains($localJs,'refreshPairingPin()},1000)') && str_contains($localJs,'refreshPairingPin()') && str_contains($localJs,"data.cloud_registered===true?'ready':'local-only'") && !str_contains($localJs,'if(window.dcpCloudConnected)refreshPairingPin()'),
 'Cloud stores only a short-lived hash for a PIN published by the target'=>str_contains($legacy,"/api/v1/pairing-pin'&&$method==='POST'") && str_contains($legacy,'pairing_pin_cache_store') && str_contains($legacy,'pairing_pin_cache_valid') && !str_contains($legacy,'DCP_PAIRING_PIN_SECRET'),
 'Cloud never generates the device PIN and external-agent PIN uses target-published cache'=>str_contains($localCloud,"deriveKey('device-pairing-pin-v1')") && str_contains($localCloud,"'/pairing-pin'") && str_contains($legacy,'pairing_pin_cache_valid((string)$gateway[\'device_id\'],$pin)') && !str_contains($legacy,'dcp_external_agent_pin'),
];
$failed=0;foreach($checks as $label=>$ok){echo ($ok?'PASS: ':'FAIL: ').$label.PHP_EOL;if(!$ok)$failed++;}
echo $failed===0?"ALL DC16 PERFORMANCE/USAGE CONTRACTS PASSED\n":"$failed DC16 CONTRACT(S) FAILED\n";
exit($failed===0?0:1);
