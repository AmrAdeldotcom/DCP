<?php
declare(strict_types=1);

/**
 * Owner-device half of the browser-only External Agent Gateway.
 * Cloud carries only RSA-wrapped AES keys and AES-GCM ciphertext. Filesystem
 * access and decryption happen locally, under the selected workspace root.
 */
final class ExternalAgentGatewayService {
 private CloudService $cloud;
 private DcpFilesystemService $filesystem;
 public function __construct(private PDO $db,private array $config,private Crypto $crypto,CloudService $cloud){$this->cloud=$cloud;$this->filesystem=new DcpFilesystemService($this->workspaceRoot());}
 private function value(string $key):string{$q=$this->db->prepare('SELECT value FROM settings WHERE key=?');$q->execute([$key]);return (string)($q->fetchColumn()?:'');}
 private function save(string $key,string $value):void{$this->db->prepare('INSERT INTO settings(key,value,updated_at) VALUES(?,?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value,updated_at=excluded.updated_at')->execute([$key,$value,date(DATE_ATOM)]);}
 private function privateKey():string{$stored=$this->value('external_agent.private_key_enc');return $stored!==''?$this->crypto->decrypt($stored):'';}
 private function publicKey():string{return $this->value('external_agent.public_key');}
 private function ensureKeyPair():array {
  $private=$this->privateKey();$public=$this->publicKey();
  if($private!==''&&$public!=='')return [$private,$public];
  $key=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>3072]);if($key===false)throw new RuntimeException('Could not create the local External Agent Gateway RSA key.');
  if(!openssl_pkey_export($key,$private))throw new RuntimeException('Could not export the local External Agent Gateway private key.');
  $details=openssl_pkey_get_details($key);$public=(string)($details['key']??'');if($public==='')throw new RuntimeException('Could not export the local External Agent Gateway public key.');
  $this->save('external_agent.private_key_enc',$this->crypto->encrypt($private));$this->save('external_agent.public_key',$public);
  return [$private,$public];
 }
 public function workspaceRoot():string {
  $stored=$this->value('external_agent.workspace_root_enc');$configured=$stored!==''?$this->crypto->decrypt($stored):'';
  if($configured==='')return '';
  $real=realpath($configured);return $real!==false&&is_dir($real)?$real:'';
 }
 public function setWorkspaceRoot(string $path):array {
  if($this->value('external_agent.gateway_enabled')==='1')throw new RuntimeException('Disable the External Agent Gateway and revoke its sessions before changing the approved workspace root.');
  $path=trim($path);if($path===''||strlen($path)>2048||str_contains($path,"\0"))throw new InvalidArgumentException('Choose an existing local folder for external-agent read access.');
  $real=realpath($path);if($real===false||!is_dir($real)||is_link($path))throw new InvalidArgumentException('Workspace root must be an existing real directory, not a symlink.');
  $this->save('external_agent.workspace_root_enc',$this->crypto->encrypt($real));$this->filesystem=new DcpFilesystemService($real);
  return ['ok'=>true,'workspace_root'=>$real,'message'=>'External agent read scope is restricted to this folder.'];
 }
 public function enable():array {
  if($this->workspaceRoot()==='')throw new RuntimeException('Select the owner-approved workspace folder before enabling the external-agent Gateway.');
  [, $public]=$this->ensureKeyPair();$result=$this->cloud->enableExternalAgentGateway($public);$this->save('external_agent.gateway_enabled','1');
  return $result+['workspace_root'=>$this->workspaceRoot()];
 }
 public function status():array {
  $status=$this->cloud->externalAgentStatus();$this->save('external_agent.gateway_enabled',!empty($status['enabled'])?'1':'0');$status['workspace_root']=$this->workspaceRoot();$status['workspace_configured']=$status['workspace_root']!=='';$status['url']='https://dcp.amradel.com/instinct';return $status;
 }
 public function requests():array{return $this->cloud->externalAgentRequests();}
 public function audit():array{return $this->cloud->externalAgentAudit();}
 public function decide(string $sessionId,bool $accept,array $scopes=[]):array{return $this->cloud->decideExternalAgentSession($sessionId,$accept,$scopes);}
 public function revoke(string $sessionId):array{return $this->cloud->revokeExternalAgentSession($sessionId);}
 public function kill():array{$result=$this->cloud->killExternalAgentGateway();$this->save('external_agent.gateway_enabled','0');return $result;}
 private function decryptSessionKey(string $privatePem,string $wrapped):string {
  $cipher=base64_decode($wrapped,true);if($cipher===false||strlen($cipher)<128||strlen($cipher)>1024)throw new RuntimeException('Invalid encrypted session key.');
  $key=openssl_pkey_get_private($privatePem);if($key===false)throw new RuntimeException('Local Gateway private key is unavailable.');
  $ok=openssl_private_decrypt($cipher,$raw,$key,OPENSSL_PKCS1_OAEP_PADDING);openssl_pkey_free($key);
  if(!$ok||strlen($raw)!==32)throw new RuntimeException('Could not decrypt the browser session key.');
  return $raw;
 }
 private function decryptPayload(string $key,string $ciphertext,string $iv):array {
  $cipher=base64_decode($ciphertext,true);$nonce=base64_decode($iv,true);if($cipher===false||strlen($cipher)<17||strlen($cipher)>65536||$nonce===false||strlen($nonce)!==12)throw new RuntimeException('Invalid encrypted agent request.');
  $tag=substr($cipher,-16);$body=substr($cipher,0,-16);$plain=openssl_decrypt($body,'aes-256-gcm',$key,OPENSSL_RAW_DATA,$nonce,$tag);
  if($plain===false)throw new RuntimeException('Agent request authentication failed.');
  $data=json_decode($plain,true);if(!is_array($data))throw new RuntimeException('Encrypted agent request is not a valid action object.');
  return $data;
 }
 private function encryptResult(string $key,array $data):array {
  $nonce=random_bytes(12);$tag='';$plain=json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
  $cipher=openssl_encrypt($plain,'aes-256-gcm',$key,OPENSSL_RAW_DATA,$nonce,$tag,'',16);if($cipher===false||strlen($tag)!==16)throw new RuntimeException('Could not encrypt the local agent result.');
  return ['ciphertext'=>base64_encode($cipher.$tag),'iv'=>base64_encode($nonce)];
 }
 private function executeRead(array $action):array {
  $type=(string)($action['action']??'');$path=(string)($action['path']??'.');
  if($type==='workspace.list')return ['ok'=>true,'action'=>$type,'result'=>$this->filesystem->list($path)];
  if($type==='workspace.read'){if($path==='.'||$path==='')throw new InvalidArgumentException('Choose a file path relative to the approved workspace.');$file=$this->filesystem->read($path,196608);if(!mb_check_encoding((string)$file['content'],'UTF-8'))throw new RuntimeException('Binary files are not available through the read-only browser gateway.');return ['ok'=>true,'action'=>$type,'result'=>$file];}
  throw new RuntimeException('The requested capability is not implemented or granted. Only workspace.list and workspace.read are available.');
 }
 public function poll():array {
  $inbox=$this->cloud->externalAgentInbox();$requests=is_array($inbox['requests']??null)?$inbox['requests']:[];$processed=0;$failed=0;$items=[];
  if(!$requests)return ['ok'=>true,'received'=>0,'processed'=>0,'failed'=>0,'items'=>[]];
  $private=$this->privateKey();if($private==='')throw new RuntimeException('Local External Agent Gateway key is missing. Re-enable the Gateway to create a device key.');
  foreach($requests as $row){
   $sessionId=(string)($row['session_id']??'');$requestId=(string)($row['request_id']??'');$started=microtime(true);
   try{
    if(!preg_match('/^[a-f0-9-]{36}$/i',$sessionId)||!preg_match('/^[a-f0-9-]{36}$/i',$requestId))throw new RuntimeException('Invalid session or request identity.');
    $validated=$this->cloud->validateExternalAgentSession($sessionId);$scopes=$validated['scopes']??[];if(!in_array('workspace.read',$scopes,true))throw new RuntimeException('The owner revoked workspace.read permission.');
    $sessionKey=$this->decryptSessionKey($private,(string)($validated['wrapped_session_key']??$row['wrapped_session_key']??''));$payload=$this->decryptPayload($sessionKey,(string)($row['ciphertext']??''),(string)($row['iv']??''));
    $result=$this->executeRead($payload);$encrypted=$this->encryptResult($sessionKey,$result);$duration=(int)round((microtime(true)-$started)*1000);
    $this->cloud->submitExternalAgentResult($sessionId,$requestId,$encrypted['ciphertext'],$encrypted['iv'],'completed',$duration);
    $processed++;$items[]=['request_id'=>$requestId,'session_id'=>$sessionId,'status'=>'completed','duration_ms'=>$duration];
    sodium_memzero($sessionKey);
   }catch(Throwable $e){
    $failed++;$message=mb_substr($e->getMessage(),0,240);
    try{$validated=$this->cloud->validateExternalAgentSession($sessionId);$key=$this->decryptSessionKey($private,(string)($validated['wrapped_session_key']??''));$encrypted=$this->encryptResult($key,['ok'=>false,'error'=>$message]);$this->cloud->submitExternalAgentResult($sessionId,$requestId,$encrypted['ciphertext'],$encrypted['iv'],'failed',(int)round((microtime(true)-$started)*1000));sodium_memzero($key);}catch(Throwable $ignored){}
    $items[]=['request_id'=>$requestId,'session_id'=>$sessionId,'status'=>'failed','error'=>$message];
   }
  }
  return ['ok'=>true,'received'=>count($requests),'processed'=>$processed,'failed'=>$failed,'items'=>$items];
 }
}
