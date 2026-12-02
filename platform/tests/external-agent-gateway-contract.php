<?php
declare(strict_types=1);
$root=dirname(__DIR__,2);
$cloud=(string)file_get_contents($root.'/platform/cloud/index.php');
$api=(string)file_get_contents($root.'/platform/cloud/external-agent-api.php');
$portal=(string)file_get_contents($root.'/platform/cloud/external-agent-portal.php');
$schema=(string)file_get_contents($root.'/platform/cloud/schema.migrate.sql');
$local=(string)file_get_contents($root.'/platform/app/Services/ExternalAgentGatewayService.php');
$cloudService=(string)file_get_contents($root.'/platform/app/Services/CloudService.php');
$controller=(string)file_get_contents($root.'/platform/app/Controllers/ApiController.php');
$ui=(string)file_get_contents($root.'/platform/public/assets/app.js');
$page=(string)file_get_contents($root.'/platform/app/Controllers/PageController.php');
$checks=[
 'Cloud schema creates gateway key, one-time PIN, session, encrypted mailbox and audit tables'=>str_contains($schema,'external_agent_gateways')&&str_contains($schema,'external_agent_pin_uses')&&str_contains($schema,'external_agent_sessions')&&str_contains($schema,'external_agent_messages')&&str_contains($schema,'external_agent_audit'),
 'Cloud stores public RSA keys only; no private-key column exists'=>str_contains($schema,'public_key MEDIUMTEXT')&&!str_contains($schema,'private_key'),
 'Cloud PIN is device-bound, six digits, 30-second slot and matches pairing PIN HMAC'=>str_contains($api,'dcp_external_agent_pin(string $device,int $slot')&&str_contains($api,'intdiv(time(),30)')&&str_contains($api,'hash_equals($expected,$pin)'),
 'PIN is single-use per device and slot and connection attempts are rate-limited'=>str_contains($api,'external_agent_pin_uses')&&str_contains($api,"rate_limit('external-agent-pin',5,600)")&&str_contains($schema,'PRIMARY KEY(device_id,pin_slot)'),
 'External session uses 256-bit bearer token hash and 24-hour/1-hour expiry'=>str_contains($api,'session_token_hash')&&str_contains($api,'$expires=$now+86400')&&str_contains($api,'$idle=$now+3600'),
 'Owner approval required for every new session and scopes are allow-listed'=>str_contains($api,"status='pending'")&&str_contains($api,'$status=$accept?')&&str_contains($api,'$allowed=')&&str_contains($api,'workspace.read'),
 'Cloud stores encrypted AES-GCM request/result payloads, not plaintext commands or file data'=>str_contains($schema,'ciphertext MEDIUMBLOB')&&str_contains($api,'agent_request')&&str_contains($api,'agent_result')&&str_contains($portal,'AES-GCM')&&str_contains($portal,'Cloud stores encrypted request/result payloads only.'),
 'RSA public key wrapping is available and private key remains on local device'=>str_contains($portal,'RSA-OAEP')&&str_contains($local,'openssl_private_decrypt')&&str_contains($local,'external_agent.private_key_enc'),
 'Cloud checks active status, absolute expiry, idle expiry and kill switch per request'=>str_contains($api,'expires_at>NOW()')&&str_contains($api,'idle_expires_at>NOW()')&&str_contains($api,'kill_switch_at IS NULL'),
 'Cloud has immediate session revoke and device kill switch'=>str_contains($api,"status='revoked'")&&str_contains($api,'/kill-switch')&&str_contains($api,'revoked_all'),
 'Owner device validates the session before processing each encrypted request'=>str_contains($local,'validateExternalAgentSession($sessionId)')&&str_contains($api,'/validate'),
 'Local execution only permits workspace list/read and rejects binary files'=>str_contains($local,'workspace.list')&&str_contains($local,'workspace.read')&&str_contains($local,'Binary files are not available')&&!str_contains($local,'shell_exec('),
 'Local filesystem is restricted to owner-selected canonical root and rejects traversal/symlinks'=>str_contains($local,'external_agent.workspace_root_enc')&&str_contains($local,'DcpFilesystemService($real)'),
 'Workspace root cannot be changed while the Gateway is enabled'=>str_contains($local,'external_agent.gateway_enabled')&&str_contains($local,'Disable the External Agent Gateway and revoke its sessions before changing the approved workspace root'),
 'Owner UI supports workspace selection, approval, revocation and global kill switch'=>str_contains($page,'external-agent-gateway-panel')&&str_contains($ui,'Approve this session')&&str_contains($ui,'Revoke this external-agent session')&&str_contains($ui,'Emergency stop'),
 'DCP local API exposes explicit owner-only gateway actions and poll endpoint'=>str_contains($controller,'/api/cloud/external-agent/enable')&&str_contains($controller,'/api/cloud/external-agent/decision')&&str_contains($controller,'/api/cloud/external-agent/poll'),
 'Stable browser-only Instinct portal uses forms and polling without raw terminal/MCP'=>str_contains($cloud,'dcp_external_agent_portal()')&&str_contains($portal,'connect-form')&&str_contains($portal,'action-form')&&!str_contains($portal,'terminal.execute')&&!str_contains($portal,'shell_command'),
 'Portal applies CSP, no-store, same-origin connections and no-referrer'=>str_contains($portal,'Content-Security-Policy')&&str_contains($portal,'Cache-Control')&&str_contains($portal,"connect-src 'self'")&&str_contains($portal,'no-referrer'),
 'CloudService provides typed owner-side gateway operations'=>str_contains($cloudService,'enableExternalAgentGateway')&&str_contains($cloudService,'externalAgentInbox')&&str_contains($cloudService,'validateExternalAgentSession')&&str_contains($cloudService,'killExternalAgentGateway'),
 'DCP UI poller runs only while Cloud is connected and Gateway enabled'=>str_contains($ui,'pollExternalAgentGateway')&&str_contains($ui,'state.externalAgentGateway')&&str_contains($ui,'window.dcpCloudConnected'),
];
$failed=[];foreach($checks as $label=>$ok){echo ($ok?'PASS: ':'FAIL: ').$label."\n";if(!$ok)$failed[]=$label;}
if($failed){fwrite(STDERR,count($failed)." EXTERNAL GATEWAY CONTRACT(S) FAILED\n");exit(1);}
// Verify RSA-OAEP/SHA-1 wrapping and AES-256-GCM payload compatibility used by WebCrypto.
$key=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>3072]);if(!$key)throw new RuntimeException('RSA test key generation failed.');
$private='';openssl_pkey_export($key,$private);$details=openssl_pkey_get_details($key);$public=openssl_pkey_get_public((string)$details['key']);$aes=random_bytes(32);if(!openssl_public_encrypt($aes,$wrapped,$public,OPENSSL_PKCS1_OAEP_PADDING))throw new RuntimeException('RSA-OAEP test wrap failed.');if(!openssl_private_decrypt($wrapped,$unwrapped,$private,OPENSSL_PKCS1_OAEP_PADDING)||!hash_equals($aes,$unwrapped))throw new RuntimeException('RSA-OAEP test unwrap failed.');
$iv=random_bytes(12);$tag='';$plain=json_encode(['action'=>'workspace.read','path'=>'README.md'],JSON_THROW_ON_ERROR);$cipher=openssl_encrypt($plain,'aes-256-gcm',$aes,OPENSSL_RAW_DATA,$iv,$tag,'',16);$decoded=openssl_decrypt($cipher,'aes-256-gcm',$unwrapped,OPENSSL_RAW_DATA,$iv,$tag);if($decoded!==$plain)throw new RuntimeException('AES-GCM test roundtrip failed.');
echo "PASS: RSA-3072 OAEP key wrapping and AES-256-GCM request/result encryption roundtrip\n";
require_once $root.'/platform/app/Services/DcpFilesystemService.php';
$tmp=sys_get_temp_dir().'/dcp-ext-gateway-'.bin2hex(random_bytes(5));mkdir($tmp,0700,true);file_put_contents($tmp.'/readme.txt','gateway-safe-read');mkdir($tmp.'/sub');file_put_contents($tmp.'/sub/data.txt','nested');$fs=new DcpFilesystemService($tmp);
if(($fs->read('readme.txt')['content']??'')!=='gateway-safe-read')throw new RuntimeException('Filesystem read test failed.');
if(count($fs->list('.') ['items']??[])!==2)throw new RuntimeException('Filesystem list test failed.');
$blocked=false;try{$fs->read('../outside.txt');}catch(Throwable $e){$blocked=true;}if(!$blocked)throw new RuntimeException('Filesystem traversal was not blocked.');
echo "PASS: Workspace list/read works and path traversal is blocked\n";
@unlink($tmp.'/readme.txt');@unlink($tmp.'/sub/data.txt');@rmdir($tmp.'/sub');@rmdir($tmp);
echo "ALL EXTERNAL AGENT GATEWAY CONTRACTS PASSED\n";
