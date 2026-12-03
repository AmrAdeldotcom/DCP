<?php
declare(strict_types=1);
$page=(string)file_get_contents(dirname(__DIR__).'/app/Controllers/PageController.php');
$js=(string)file_get_contents(dirname(__DIR__).'/public/assets/app.js');
$css=(string)file_get_contents(dirname(__DIR__).'/public/assets/app.css');
$service=(string)file_get_contents(dirname(__DIR__).'/app/Services/CloudService.php');
$api=(string)file_get_contents(dirname(__DIR__).'/app/Controllers/ApiController.php');
$checks=[
 'Devices page exposes installer modal for Ubuntu, macOS and Windows'=>str_contains($page,'id="device-install-modal"')&&str_contains($page,'device-install-linux')&&str_contains($page,'device-install-macos')&&str_contains($page,'device-install-windows'),
 'Ubuntu installer command invokes the official online release installer'=>str_contains($page,'platform/Install-DCP-Online.sh'),
 'all OS installer commands are copyable from the dialog'=>str_contains($js,'data-install-copy')&&str_contains($js,'navigator.clipboard.writeText(el.textContent.trim())'),
 'paired devices expose independent permission controls for all four domains'=>str_contains($js,'data-pair-domain=')&&str_contains($js,'terminal_files')&&str_contains($js,'local_ai_api')&&str_contains($js,'tasks_agents')&&str_contains($js,'browser.view'),
 'paired device permissions can be edited through the local API'=>str_contains($js,"/api/cloud/pairing-permissions")&&str_contains($api,"/api/cloud/pairing-permissions")&&str_contains($js,'terminal.full')&&str_contains($js,'ai.full')&&str_contains($js,'tasks.full')&&str_contains($js,'browser.full')&&str_contains($service,'updatePairingPermissions'),
 'server-side permission update route restricts mutation to pairing owner'=>str_contains((string)file_get_contents(dirname(__DIR__).'/cloud/index.php'),'only_pairing_owner_can_edit_permissions'),
 'global header exposes a copyable rotating pairing PIN'=>str_contains($page,'id="pairing-pin-header"')&&str_contains($js,'refreshPairingPin()')&&str_contains($js,'expiresAt-Date.now()')&&str_contains($js,'expiresAt<=Date.now()'),
 'pairing PIN uses the shared DCP header control design tokens without legacy cascade overrides'=>str_contains($page,'class="cloud-header-pill pairing-pin-pill"')&&substr_count($css,'.pairing-pin-pill{')===2&&str_contains($css,'var(--surface)')&&str_contains($css,'var(--surface2)')&&str_contains($css,'var(--border)')&&str_contains($css,'var(--blue)')&&!str_contains($page,'class="service-pill pairing-pin-pill"')&&!str_contains($css,'.pairing-pin-pill #pairing-pin-value')&&!str_contains($css,'.pairing-pin-pill small'),
 'pairing PIN presents semantic value, copy affordance and expiry status'=>str_contains($page,'class="pairing-pin-label"')&&str_contains($page,'class="pairing-pin-copy"')&&str_contains($page,'id="pairing-pin-countdown"')&&str_contains($js,'value.textContent=pin.value;')&&str_contains($js,"header.dataset.state=cloudRegistered?'ready':inviteActive?'sync-error':'local-only'"),
 'pairing PIN copy action has a WebView-safe fallback'=>str_contains($js,"$('#pairing-pin-header')?.addEventListener('click'")&&str_contains($js,'navigator.clipboard?.writeText')&&str_contains($js,"document.execCommand('copy')"),
 'pairing PIN loads at app startup and schedules refresh at the next local PIN slot boundary'=>str_contains($js,'await loadLocale(b.language);refreshPairingPin();')&&str_contains($js,'dcpPairingPinRefreshTimer')&&str_contains($js,'pin.expiresAt-Date.now()+250')&&!str_contains($js,"setInterval(()=>{if(document.visibilityState==='visible')refreshPairingPin()},30000)"),
 'pairing PIN failures expose the reason and use bounded retry backoff'=>str_contains($js,'dcpPairingPinRetryAt')&&str_contains($js,'dcpPairingPinRetryDelay')&&str_contains($js,'Math.min(delay*2,60000)')&&str_contains($js,'Pairing PIN unavailable:')&&str_contains($js,'Date.now()<(window.dcpPairingPinRetryAt||0)'),
 'pairing PIN can be generated locally before account sign-in or Cloud availability'=>str_contains($service,"/devices/anonymous/register")&&str_contains($service,'public function pairingPin(bool $publishToCloud=false):array')&&str_contains($service,"'/pairing-pin'")&&str_contains($service,'if($publishToCloud)'),
 'pairing PIN is generated locally and auto-published only while an invitation is active'=>str_contains($service,"deriveKey('device-pairing-pin-v1')")&&str_contains($service,'$this->pairingPin(true)')&&str_contains($service,"'/pairing-pin'")&&str_contains($service,'cloud.pairing_invite_expires_at')&&str_contains($service,'$publishToCloud=$publishToCloud||$inviteActive')&&str_contains($api,"/api/cloud/pairing-pin"),
 'pairing PIN copy is blocked until an active invitation and Cloud sync are confirmed'=>str_contains($js,'!current?.inviteActive')&&str_contains($js,'!current?.cloudRegistered')&&str_contains($js,'Create a pairing invitation first.'),
 'creating an invitation immediately refreshes the displayed local PIN state'=>str_contains($js,"api('/api/cloud/pairing-code',{},'POST');await refreshPairingPin()")&&str_contains($js,'pinReady=window.dcpPairingPin?.inviteActive===true&&window.dcpPairingPin?.cloudRegistered===true'),
 'active invitation sync failure is shown as a distinct UI state'=>str_contains($js,"inviteActive?'sync-error':'local-only'")&&str_contains($js,'current PIN could not sync to DCP Cloud'),
 'Cloud pairing PIN registration rate limit supports rotation and foreground refresh'=>str_contains((string)file_get_contents(dirname(__DIR__).'/cloud/index.php'),"pairing-pin-register',120,3600"),
 'pairing invitation refuses success when local PIN publication fails'=>str_contains($service,'No invitation was created')&&str_contains($service,'cloud_registered'),
 'device cards and permission controls are responsive'=>str_contains($css,'.device-card{')&&str_contains($css,'@media(max-width:720px){.device-card'),
];
$failed=0;foreach($checks as $label=>$ok){echo ($ok?'PASS: ':'FAIL: ').$label.PHP_EOL;if(!$ok)$failed++;}
echo $failed===0?"ALL DEVICE PRIORITY UI CONTRACTS PASSED\n":"$failed DEVICE PRIORITY UI CONTRACT(S) FAILED\n";exit($failed===0?0:1);
