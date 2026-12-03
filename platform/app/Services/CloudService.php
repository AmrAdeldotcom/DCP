<?php
declare(strict_types=1);
require_once __DIR__.'/RemotePermissionPolicy.php';

interface CloudTerminalCloudClient {
    public function deviceIdentity():array;
    public function registerTerminalDeviceSigningKey(string $publicKey):array;
    public function dispatchRemoteTerminalRequest(string $requestId):array;
    public function verifyTerminalDispatch(array $envelope,string $signature):bool;
    public function submitRemoteTerminalResult(string $requestId,array $signedResult,string $signature):array;
}

final class CloudService implements CloudTerminalCloudClient {
    private const BASE_URL = 'https://dcp.digipl.com/api/v1';
    private string $baseUrl;
    public function __construct(private PDO $db, private Crypto $crypto, ?string $baseUrl = null) {
        $configured = trim($baseUrl ?? (getenv('DCP_CLOUD_BASE_URL') ?: 'https://dcp.digipl.com'));
        $configured = rtrim($configured, '/');
        $configuredPath = rtrim((string)(parse_url($configured, PHP_URL_PATH) ?: ''), '/');
        $hasApiVersion = str_ends_with($configuredPath, '/api/v1') || str_ends_with($configuredPath, '/v1');
        $this->baseUrl = $configuredPath === '' || !$hasApiVersion ? $configured . '/api/v1' : $configured;
        $scheme = strtolower((string)parse_url($this->baseUrl, PHP_URL_SCHEME));
        $host = strtolower(trim((string)parse_url($this->baseUrl, PHP_URL_HOST), '[]'));
        $loopback = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
        if ($scheme !== 'https' && !($scheme === 'http' && $loopback)) {
            throw new InvalidArgumentException('DCP Cloud must use HTTPS; plain HTTP is allowed only for loopback tests.');
        }
    }

    private function value(string $key): string {
        $q=$this->db->prepare('SELECT value FROM settings WHERE key=?');$q->execute([$key]);return (string)($q->fetchColumn()?:'');
    }
    private function save(string $key,string $value):void {
        $q=$this->db->prepare('INSERT INTO settings(key,value,updated_at) VALUES(?,?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value,updated_at=excluded.updated_at');
        $q->execute([$key,$value,date(DATE_ATOM)]);
    }
    private function saveIfMissing(string $key,string $value):void {
        // Device identity and its credential must be stable across concurrent
        // startup/API requests. The first writer wins; later readers use that value.
        $q=$this->db->prepare('INSERT INTO settings(key,value,updated_at) VALUES(?,?,?) ON CONFLICT(key) DO NOTHING');
        $q->execute([$key,$value,date(DATE_ATOM)]);
    }
    private function secret(string $key):string {$v=$this->value($key);return $v===''?'':$this->crypto->decrypt($v);}
    private function saveSecret(string $key,string $value):void {$this->save($key,$value===''?'':$this->crypto->encrypt($value));}
    private function request(string $method,string $path,?array $body=null,string $token='',int $connectTimeout=8,int $timeout=15,bool $retryGet=true):array {
        $headers=['Accept: application/json'];if($token!=='')$headers[]='Authorization: Bearer '.$token;if($body!==null)$headers[]='Content-Type: application/json';
        $opts=[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>max(1,$connectTimeout),CURLOPT_TIMEOUT=>max(1,$timeout),CURLOPT_HTTPHEADER=>$headers,CURLOPT_CUSTOMREQUEST=>strtoupper($method),CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2];
        if(PHP_OS_FAMILY==='Windows'){$caBundle=dirname(__DIR__,2).DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'certs'.DIRECTORY_SEPARATOR.'cacert.pem';if(is_file($caBundle))$opts[CURLOPT_CAINFO]=$caBundle;}
        if($body!==null)$opts[CURLOPT_POSTFIELDS]=json_encode($body,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        $retryable=strtoupper($method)==='GET'&&$retryGet;
        $attempts=$retryable?2:1;$raw=false;$status=0;$err='';
        for($attempt=0;$attempt<$attempts;$attempt++){
            $ch=curl_init($this->baseUrl.$path);if($ch===false)throw new RuntimeException('Could not initialize the DCP Cloud connection.');
            $attemptOpts=$opts;
            curl_setopt_array($ch,$attemptOpts);$raw=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$err=curl_error($ch);curl_close($ch);
            if($raw!==false)break;
            if($attempt+1<$attempts)usleep((int)(300000*(2**$attempt)));
        }
        if($raw===false)throw new RuntimeException('DCP Cloud request timed out or is unreachable: '.($err?:'network error'));
        $data=json_decode((string)$raw,true);if(!is_array($data))throw new RuntimeException('DCP Cloud returned an invalid response (HTTP '.$status.').');
        if($status===401){$code=(string)($data['error']??'unauthorized');if($path==='/login')throw new RuntimeException('DCP Cloud did not accept this email/password combination. Check the exact email used when the account was created. If the account does not exist yet, use Create account.');if($code==='invalid_account_token'||$path==='/devices/link-account')throw new RuntimeException('DCP Cloud authenticated the request but rejected the account token while linking this device. Sign in again; the local device identity is still intact.');if(in_array($path,['/devices/heartbeat','/devices/snapshot'],true))throw new RuntimeException('The saved DCP Cloud device token was revoked or expired. Sign in again to restore this device.');throw new RuntimeException('DCP Cloud authorization failed for '.strtoupper($method).' '.$path.' ('.$code.').');}
        if($status===409&&($data['error']??'')==='email_already_registered')throw new RuntimeException('This email already has a DCP Cloud account. Use Sign in instead of Create account.');
        if($status===422&&($data['error']??'')==='valid_email_and_password_12_chars_required')throw new RuntimeException('Create account requires a valid email and a password of at least 12 characters.');
        if($status===429)throw new RuntimeException('DCP Cloud rate limit reached. Wait 15 minutes before trying again.');
        if($status===404)throw new RuntimeException('DCP Cloud API route is missing on the hosted server: '.strtoupper($method).' '.$path.'.');if($status<200||$status>=300)throw new RuntimeException('DCP Cloud: '.(string)($data['error']??$data['message']??('HTTP '.$status)));
        return $data;
    }
    private function newLocalDeviceId():string {
        $bytes=random_bytes(16);
        $bytes[6]=chr((ord($bytes[6])&15)|64);
        $bytes[8]=chr((ord($bytes[8])&63)|128);
        $hex=bin2hex($bytes);
        return substr($hex,0,8).'-'.substr($hex,8,4).'-'.substr($hex,12,4).'-'.substr($hex,16,4).'-'.substr($hex,20);
    }
    private function localDeviceId():string {
        $id=strtolower(trim($this->value('cloud.device_id')));
        if($id==='') {
            $this->saveIfMissing('cloud.device_id',$this->newLocalDeviceId());
            $id=strtolower(trim($this->value('cloud.device_id')));
        }
        if(!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/',$id)) {
            throw new RuntimeException('The saved local DCP device identity is invalid. It was not replaced automatically.');
        }
        return $id;
    }
    private function localDeviceToken():string {
        $token=$this->secret('cloud.device_token_enc');
        if($token==='') {
            $candidate=bin2hex(random_bytes(32));
            $this->saveIfMissing('cloud.device_token_enc',$this->crypto->encrypt($candidate));
            $token=$this->secret('cloud.device_token_enc');
        }
        if(!preg_match('/^[a-f0-9]{64}$/',$token))throw new RuntimeException('The saved local DCP device credential is invalid; automatic identity replacement is blocked.');
        return $token;
    }
    private function ensureDevice():array {
        $id=$this->localDeviceId();
        $token=$this->localDeviceToken();
        if($this->value('cloud.device_registered')!=='1') {
            $result=$this->request('POST','/devices/anonymous/register',[
                'device_id'=>$id,
                'device_token'=>$token,
                'label'=>mb_substr(gethostname()?:'DCP Device',0,120),
                'platform'=>mb_substr(PHP_OS_FAMILY.' '.php_uname('m'),0,40)
            ]);
            if(!hash_equals($id,(string)($result['device_id']??''))||($result['registered']??false)!==true) {
                throw new RuntimeException('DCP Cloud did not confirm the locally generated device identity.');
            }
            $this->save('cloud.device_registered','1');
        }
        return ['device_id'=>$id,'device_token'=>$token];
    }
    private function linkAccount(string $userToken,string $deviceToken):void {
        if($userToken==='')return;
        $this->request('POST','/devices/link-account',['account_token'=>$userToken],$deviceToken);
    }
    private function attachAccount(string $email,string $userToken,string $deviceToken):void {
        $current=strtolower($this->value('cloud.account_email'));
        if($current!==''&&$current!==strtolower($email))$this->request('POST','/devices/unlink-account',[],$deviceToken);
        $this->linkAccount($userToken,$deviceToken);
        $this->save('cloud.account_email',$email);
        $this->saveSecret('cloud.user_token_enc',$userToken);
    }
    public function register(string $email,string $password,string $displayName):array {
        $email=strtolower(trim($email));if(!filter_var($email,FILTER_VALIDATE_EMAIL))throw new InvalidArgumentException('Enter a valid DCP Cloud email address.');
        if(strlen($password)<12)throw new InvalidArgumentException('DCP Cloud passwords must contain at least 12 characters.');
        $result=$this->request('POST','/register',['email'=>$email,'password'=>$password,'display_name'=>trim($displayName)!==''?trim($displayName):'DCP User']);
        $token=(string)($result['access_token']??'');if(strlen($token)<40)throw new RuntimeException('DCP Cloud did not issue a valid account token.');
        $device=$this->ensureDevice();$this->attachAccount($email,$token,$device['device_token']);
        return $this->status();
    }
    public function login(string $email,string $password):array {
        $email=strtolower(trim($email));if(!filter_var($email,FILTER_VALIDATE_EMAIL)||$password==='')throw new InvalidArgumentException('Enter your DCP Cloud email and password.');
        $result=$this->request('POST','/login',['email'=>$email,'password'=>$password]);$token=(string)($result['access_token']??'');
        if(strlen($token)<40)throw new RuntimeException('DCP Cloud did not issue a valid account token.');
        $device=$this->ensureDevice();$this->attachAccount($email,$token,$device['device_token']);
        return $this->status();
    }
    public function heartbeat():array {
        $device=$this->ensureDevice();
        return $this->request('POST','/devices/heartbeat',[],$device['device_token'],2,4,false);
    }
    public function status():array {
        try {
            $device=$this->ensureDevice();
            $snapshot=$this->request('POST','/devices/snapshot',[],$device['device_token'],2,4,false);
            // Heartbeat includes paired-device and pending-request snapshots. One
            // HTTP request means one MySQL connection per poll, not three.
            $paired=array_values($snapshot['devices']??[]);$requests=array_values($snapshot['pairing_requests']??[]);$warnings=[];
            if(!array_key_exists('devices',$snapshot)||!array_key_exists('pairing_requests',$snapshot))$warnings[]='Cloud server needs the consolidated device snapshot update to provide pairing details.';
            $userToken=$this->secret('cloud.user_token_enc');
            return ['configured'=>true,'connected'=>true,'account_linked'=>$userToken!=='','account'=>$this->value('cloud.account_email'),'device_id'=>$device['device_id'],'devices'=>$paired,'pairing_requests'=>$requests,'details_warning'=>$warnings,'message'=>$warnings?'DCP Cloud control-plane reachable. Some device details are temporarily unavailable.':'DCP Cloud device identity and control-plane snapshot verified.','server_time'=>(string)($snapshot['server_time']??'')];
        } catch(Throwable $e) {
            return ['configured'=>$this->value('cloud.device_id')!=='','connected'=>false,'account_linked'=>$this->secret('cloud.user_token_enc')!=='','account'=>$this->value('cloud.account_email'),'device_id'=>$this->value('cloud.device_id'),'devices'=>[],'pairing_requests'=>[],'details_warning'=>[],'message'=>$e->getMessage()];
        }
    }
    public function syncUsageSnapshot(string $month, int $requests): array {
        if (!preg_match('/^\\d{4}-\\d{2}$/', $month) || $requests < 0 || $requests > 2000000000) throw new InvalidArgumentException('Invalid local usage snapshot.');
        $deviceId=$this->value('cloud.device_id');$deviceToken=$this->secret('cloud.device_token_enc');$userToken=$this->secret('cloud.user_token_enc');
        if ($deviceId==='' || strlen($deviceToken)<40 || $userToken==='') return ['synced'=>false,'reason'=>'account_not_linked'];
        $lastMonth=$this->value('cloud.usage_sync_month');$lastCount=(int)$this->value('cloud.usage_sync_count');$lastAt=(int)$this->value('cloud.usage_sync_at');
        if ($lastMonth===$month && $requests<=$lastCount) return ['synced'=>false,'reason'=>'unchanged'];
        if ($lastMonth===$month && $lastAt>0 && time()-$lastAt<600) return ['synced'=>false,'reason'=>'throttled'];
        $result=$this->request('POST','/devices/usage',['month'=>$month,'requests'=>$requests],$deviceToken,2,3,false);
        $this->save('cloud.usage_sync_month',$month);$this->save('cloud.usage_sync_count',(string)$requests);$this->save('cloud.usage_sync_at',(string)time());
        return ['synced'=>true,'device_id'=>$deviceId,'month'=>$month,'requests'=>$requests,'server'=>$result];
    }

    public function logout():array {
        $deviceToken=$this->secret('cloud.device_token_enc');
        if($deviceToken!=='')$this->request('POST','/devices/unlink-account',[],$deviceToken);
        $this->save('cloud.account_email','');$this->saveSecret('cloud.user_token_enc','');
        return ['ok'=>true,'configured'=>true,'message'=>'DCP Cloud account signed out. This device identity and its approved pairings remain registered.'];
    }
    public function createPairingCode():array {
        $device=$this->ensureDevice();
        $pin=$this->pairingPin(true);
        if(($pin['cloud_registered']??false)!==true) {
            $detail=trim((string)($pin['message']??''));
            throw new RuntimeException('The PIN was generated locally, but DCP Cloud could not register it. No invitation was created.'.($detail!==''?' '.$detail:''));
        }
        $result=$this->request('POST','/pairing-codes',[],$device['device_token']);
        $expiresAt=strtotime((string)($result['expires_at']??''));
        if($expiresAt===false)$expiresAt=time()+max(60,(int)($result['expires_in']??86400));
        $this->save('cloud.pairing_invite_expires_at',gmdate('c',$expiresAt));
        $result['expires_at']=gmdate('c',$expiresAt);
        return $result;
    }
    public function pairingPin(bool $publishToCloud=false):array {
        // The device always derives the PIN locally from its stable identity.
        // Once an invitation is active, publish each new 30-second PIN slot so
        // the value displayed by this device is the value Cloud can verify.
        $inviteExpiryRaw=$this->value('cloud.pairing_invite_expires_at');
        $inviteExpiry=$inviteExpiryRaw!==''?strtotime($inviteExpiryRaw):false;
        $inviteActive=$inviteExpiry!==false&&$inviteExpiry>time();
        if(!$inviteActive&&$inviteExpiryRaw!=='')$this->save('cloud.pairing_invite_expires_at','');
        $publishToCloud=$publishToCloud||$inviteActive;

        $deviceId=$this->localDeviceId();
        $this->localDeviceToken();
        $slot=intdiv(time(),30);
        $key=$this->crypto->deriveKey('device-pairing-pin-v1');
        $raw=hash_hmac('sha256',$deviceId.'|'.$slot,$key,true);
        $pin=str_pad((string)((int)hexdec(bin2hex(substr($raw,0,4)))%1000000),6,'0',STR_PAD_LEFT);
        $expiresAt=gmdate('c',($slot+1)*30);
        $registered=false;$publishError='';
        if($publishToCloud) {
            $lastPublishedSlot=(int)$this->value('cloud.pairing_pin_last_slot');
            if($lastPublishedSlot===$slot) {
                $registered=true;
            } else try {
                $device=$this->ensureDevice();
                $published=$this->request('POST','/pairing-pin',['pin'=>$pin,'expires_at'=>$expiresAt],$device['device_token'],2,4,false);
                if(($published['registered']??false)!==true)throw new RuntimeException('Cloud did not acknowledge the locally generated PIN.');
                $this->save('cloud.pairing_pin_last_slot',(string)$slot);
                $registered=true;
            } catch(Throwable $e) {
                $publishError=$inviteActive
                    ?'An active invitation exists, but the current local PIN could not be synchronized with DCP Cloud.'
                    :'The locally generated PIN could not be registered with DCP Cloud.';
            }
        }
        $message=$registered
            ?'Current device-generated PIN synchronized with DCP Cloud.'
            :($publishError!==''?$publishError:'PIN is generated locally; create an invitation before using it for pairing.');
        return ['pin'=>$pin,'expires_in'=>max(1,(($slot+1)*30)-time()),'expires_at'=>$expiresAt,'device_id'=>$deviceId,'generated_by'=>'dcp-local','cloud_registered'=>$registered,'invite_active'=>$inviteActive,'message'=>$message];
    }
    public function requestPairing(string $code,string $pin,string $ownerDeviceId):array {
        $device=$this->ensureDevice();$code=strtoupper(preg_replace('/[^A-Z0-9-]/','',trim($code))??'');
        if($code===''||!preg_match('/^[0-9]{6}$/',$pin)||!preg_match('/^[a-f0-9-]{36}$/i',$ownerDeviceId))throw new InvalidArgumentException('Enter the invitation code, the current 6-digit PIN and the inviting device ID.');
        return $this->request('POST','/pairing-requests',['code'=>$code,'pin'=>$pin,'owner_device_id'=>$ownerDeviceId],$device['device_token']);
    }
    public function decidePairing(string $requestId,bool $accept,array $scopes):array {
        $device=$this->ensureDevice();if(!preg_match('/^[a-f0-9-]{36}$/i',$requestId))throw new InvalidArgumentException('Invalid pairing request.');
        $allowed=(new RemotePermissionPolicy())->supportedScopes();$scopes=array_values(array_unique(array_filter($scopes,fn($s)=>in_array($s,$allowed,true))));
        if($accept&&$scopes===[])throw new InvalidArgumentException('Select at least one permission before approving.');
        return $this->request('POST','/pairing-requests/'.$requestId.'/decision',['accept'=>$accept,'scopes'=>$scopes],$device['device_token']);
    }
    public function requestRemoteTerminal(string $targetDevice,string $command,string $cwd,string $shell,int $timeoutSeconds):array {
        $device=$this->ensureDevice();if(!preg_match('/^[a-f0-9-]{36}$/i',$targetDevice)||$targetDevice===$device['device_id'])throw new InvalidArgumentException('Choose a different paired target device.');
        if(trim($command)===''||strlen($command)>12000||strlen($cwd)>2048)throw new InvalidArgumentException('Command or working directory is outside the supported bounds.');
        if(!in_array($shell,['default','bash','zsh','sh','cmd','powershell'],true))throw new InvalidArgumentException('Unsupported target shell.');
        $timeoutSeconds=max(1,min(120,$timeoutSeconds));
        return $this->request('POST','/remote-terminal-requests',['target_device'=>$targetDevice,'command'=>$command,'cwd'=>$cwd,'shell'=>$shell,'timeout_seconds'=>$timeoutSeconds],$device['device_token']);
    }
    public function remoteTerminalInbox():array {
        $device=$this->ensureDevice();return $this->request('GET','/remote-terminal-requests/inbox',null,$device['device_token']);
    }
    public function decideRemoteTerminalRequest(string $requestId,bool $accept):array {
        $device=$this->ensureDevice();if(!preg_match('/^[a-f0-9-]{36}$/i',$requestId))throw new InvalidArgumentException('Invalid remote terminal request.');
        return $this->request('POST','/remote-terminal-requests/'.$requestId.'/decision',['accept'=>$accept],$device['device_token']);
    }
    public function deviceIdentity():array { return $this->ensureDevice(); }
    public function registerTerminalDeviceSigningKey(string $publicKey):array {
        $device=$this->ensureDevice();$raw=base64_decode($publicKey,true);if($raw===false||strlen($raw)!==SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES)throw new InvalidArgumentException('Local terminal signing public key is invalid.');
        return $this->request('POST','/device/signing-key',['public_key'=>$publicKey],$device['device_token']);
    }
    public function terminalCloudSigningPublicKey():string {
        $remote=$this->request('GET','/signing-key');$public=base64_decode((string)($remote['public_key']??''),true);$keyId=(string)($remote['key_id']??'');
        if($public===false||strlen($public)!==SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES||!hash_equals(hash('sha256',$public),$keyId))throw new RuntimeException('DCP Cloud terminal signing identity is invalid.');
        $pinnedId=$this->value('cloud.terminal_signing_key_id');$pinnedKey=$this->value('cloud.terminal_signing_public_key');
        if($pinnedId!==''&&(!hash_equals($pinnedId,$keyId)||!hash_equals($pinnedKey,(string)$remote['public_key'])))throw new RuntimeException('DCP Cloud signing key changed. Explicit trust rotation is required; remote execution is blocked.');
        if($pinnedId===''){$this->save('cloud.terminal_signing_key_id',$keyId);$this->save('cloud.terminal_signing_public_key',(string)$remote['public_key']);}
        return $public;
    }
    public function verifyTerminalDispatch(array $envelope,string $signature):bool {
        $required=['schema_version','envelope_id','request_id','source_device','issuer','issuer_key_id','target_device_id','action','command','working_directory','shell','timeout_seconds','command_sha256','approval_hash','issued_at','expires_at','nonce'];$keys=array_keys($envelope);sort($keys);sort($required);if($keys!==$required)return false;
        if(($envelope['schema_version']??null)!==1||($envelope['issuer']??'')!=='dcp-cloud'||($envelope['action']??'')!=='terminal.execute'||!is_string($envelope['command']??null)||trim($envelope['command'])===''||strlen($envelope['command'])>12000||!is_string($envelope['working_directory']??null)||strlen($envelope['working_directory'])>2048||!in_array($envelope['shell']??'', ['default','bash','zsh','sh','cmd','powershell'],true)||!is_int($envelope['timeout_seconds']??null)||$envelope['timeout_seconds']<1||$envelope['timeout_seconds']>120)return false;
        $device=$this->ensureDevice();if(!hash_equals($device['device_id'],(string)$envelope['target_device_id'])||!hash_equals((string)$envelope['command_sha256'],(string)$envelope['approval_hash']))return false;
        $hashInput=['request_id'=>(string)$envelope['request_id'],'source_device'=>(string)$envelope['source_device'],'target_device'=>(string)$envelope['target_device_id'],'command'=>(string)$envelope['command'],'cwd'=>(string)$envelope['working_directory'],'shell'=>(string)$envelope['shell'],'timeout_seconds'=>(int)$envelope['timeout_seconds']];$expected=hash('sha256',json_encode($hashInput,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));if(!hash_equals($expected,(string)$envelope['command_sha256']))return false;
        if(!preg_match('/^[a-f0-9-]{36}$/',(string)$envelope['request_id'])||!preg_match('/^[a-f0-9-]{36}$/',(string)$envelope['envelope_id'])||!preg_match('/^[a-f0-9]{48}$/',(string)$envelope['nonce']))return false;$issued=strtotime((string)$envelope['issued_at']);$expires=strtotime((string)$envelope['expires_at']);$now=time();if($issued===false||$expires===false||$issued>$now+60||$expires<=$now||$expires<=$issued||$expires-$issued>120)return false;
        $public=$this->terminalCloudSigningPublicKey();if(!hash_equals(hash('sha256',$public),(string)$envelope['issuer_key_id']))return false;$sig=base64_decode($signature,true);return $sig!==false&&strlen($sig)===SODIUM_CRYPTO_SIGN_BYTES&&sodium_crypto_sign_verify_detached($sig,$this->canonicalJson($envelope),$public);
    }
    private function canonicalJson(array $value):string {
        $normalize=static function($item)use(&$normalize){if(!is_array($item))return $item;if(array_is_list($item))return array_map($normalize,$item);ksort($item,SORT_STRING);foreach($item as $key=>$child)$item[$key]=$normalize($child);return $item;};return json_encode($normalize($value),JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    }
    public function dispatchRemoteTerminalRequest(string $requestId):array {
        $device=$this->ensureDevice();if(!preg_match('/^[a-f0-9-]{36}$/i',$requestId))throw new InvalidArgumentException('Invalid remote terminal request.');return $this->request('POST','/remote-terminal-requests/'.$requestId.'/dispatch',[],$device['device_token']);
    }
    public function submitRemoteTerminalResult(string $requestId,array $signedResult,string $signature):array {
        $device=$this->ensureDevice();if(!preg_match('/^[a-f0-9-]{36}$/i',$requestId))throw new InvalidArgumentException('Invalid remote terminal request.');return $this->request('POST','/remote-terminal-requests/'.$requestId.'/result',['signed_result'=>$signedResult,'signature'=>$signature],$device['device_token']);
    }
    public function remoteTerminalRequestStatus(string $requestId):array {
        $device=$this->ensureDevice();if(!preg_match('/^[a-f0-9-]{36}$/i',$requestId))throw new InvalidArgumentException('Invalid remote terminal request.');return $this->request('GET','/remote-terminal-requests/'.$requestId,null,$device['device_token']);
    }
    public function updatePairingPermissions(string $deviceId,array $scopes):array {
        $device=$this->ensureDevice();if(!preg_match('/^[a-f0-9-]{36}$/i',$deviceId))throw new InvalidArgumentException('Invalid paired device.');
        $allowed=(new RemotePermissionPolicy())->supportedScopes();$scopes=array_values(array_unique(array_filter($scopes,static fn($scope)=>is_string($scope)&&in_array($scope,$allowed,true))));
        if($scopes===[])throw new InvalidArgumentException('At least one permission must remain enabled. Revoke the device to remove all access.');
        return $this->request('PUT','/paired-devices/'.$deviceId.'/permissions',['scopes'=>$scopes],$device['device_token']);
    }
    public function revokePairing(string $deviceId):array {
        $device=$this->ensureDevice();if(!preg_match('/^[a-f0-9-]{36}$/i',$deviceId))throw new InvalidArgumentException('Invalid paired device.');
        return $this->request('POST','/paired-devices/'.$deviceId.'/revoke',[],$device['device_token']);
    }
    public function setPairingPresence(string $deviceId,bool $paused):array {
        $device=$this->ensureDevice();
        if(!preg_match('/^[a-f0-9-]{36}$/i',$deviceId))throw new InvalidArgumentException('Invalid paired device.');
        return $this->request('POST','/paired-devices/'.$deviceId.'/presence',['paused'=>$paused],$device['device_token']);
    }
    public function requestTerminalConnection(string $targetDevice):array {
        $device=$this->secret('cloud.device_token_enc');if($device==='')throw new RuntimeException('DCP Cloud device is not registered yet.');
        if(!preg_match('/^[a-f0-9-]{36}$/i',$targetDevice)||$targetDevice===$this->value('cloud.device_id'))throw new InvalidArgumentException('Choose another paired terminal target.');
        return $this->request('POST','/terminal-connections/request',['target_device'=>$targetDevice],$device);
    }
    public function terminalConnectionInbox():array {$device=$this->secret('cloud.device_token_enc');if($device==='')throw new RuntimeException('DCP Cloud device is not registered yet.');return $this->request('GET','/terminal-connections/inbox',null,$device,1,2,false);}
    public function sendTerminalSignal(string $requestId,string $envelope):array {
        $device=$this->secret('cloud.device_token_enc');if($device==='')throw new RuntimeException('DCP Cloud device is not registered yet.');
        if(!preg_match('/^[a-f0-9-]{36}$/i',$requestId)||$envelope===''||strlen($envelope)>32768)throw new InvalidArgumentException('Invalid terminal signaling envelope.');
        return $this->request('POST','/terminal-connections/'.$requestId.'/signal',['envelope'=>$envelope],$device);
    }
    public function terminalSignals(string $requestId,int $after=0):array {
        $device=$this->secret('cloud.device_token_enc');if($device==='')throw new RuntimeException('DCP Cloud device is not registered yet.');
        if(!preg_match('/^[a-f0-9-]{36}$/i',$requestId))throw new InvalidArgumentException('Invalid terminal connection ID.');
        return $this->request('GET','/terminal-connections/'.$requestId.'/signals?after='.max(0,$after),null,$device,1,2,false);
    }
    public function authorizeTerminalConnection(string $requestId):array {
        $device=$this->secret('cloud.device_token_enc');if($device==='')throw new RuntimeException('DCP Cloud device is not registered yet.');
        if(!preg_match('/^[a-f0-9-]{36}$/i',$requestId))throw new InvalidArgumentException('Invalid terminal connection ID.');
        return $this->request('GET','/terminal-connections/'.$requestId.'/authorize',null,$device);
    }
    public function requestConnection(string $targetDevice):array {
        $device=$this->secret('cloud.device_token_enc');if($device==='')throw new RuntimeException('DCP Cloud device is not registered yet.');
        if($targetDevice===''||$targetDevice===$this->value('cloud.device_id'))throw new InvalidArgumentException('Choose another paired device.');
        return $this->request('POST','/connections/request',['target_device'=>$targetDevice],$device);
    }
    public function sendSignal(string $requestId,string $envelope):array {
        $device=$this->secret('cloud.device_token_enc');if($device==='')throw new RuntimeException('DCP Cloud device is not registered yet.');
        if(!preg_match('/^[a-f0-9-]{36}$/i',$requestId))throw new InvalidArgumentException('Invalid connection request ID.');
        if($envelope===''||strlen($envelope)>32768)throw new InvalidArgumentException('Invalid signaling envelope.');
        return $this->request('POST','/connections/'.$requestId.'/signal',['envelope'=>$envelope],$device);
    }
    public function signals(string $requestId,int $after=0):array {
        $device=$this->secret('cloud.device_token_enc');if($device==='')throw new RuntimeException('DCP Cloud device is not registered yet.');
        if(!preg_match('/^[a-f0-9-]{36}$/i',$requestId))throw new InvalidArgumentException('Invalid connection request ID.');
        return $this->request('GET','/connections/'.$requestId.'/signals?after='.max(0,$after),null,$device);
    }
    public function enableExternalAgentGateway(string $publicKey):array {
        $key=@openssl_pkey_get_public($publicKey);$details=$key?openssl_pkey_get_details($key):false;
        if(!$details||($details['type']??-1)!==OPENSSL_KEYTYPE_RSA||(int)($details['bits']??0)<3072)throw new InvalidArgumentException('External Agent Gateway requires a valid RSA-3072 public key.');
        $device=$this->ensureDevice();return $this->request('POST','/external-agent/gateway',['public_key'=>$publicKey],$device['device_token']);
    }
    public function externalAgentStatus():array {$device=$this->ensureDevice();return $this->request('GET','/external-agent/status',null,$device['device_token']);}
    public function externalAgentRequests():array {$device=$this->ensureDevice();return $this->request('GET','/external-agent/requests',null,$device['device_token']);}
    public function decideExternalAgentSession(string $sessionId,bool $accept,array $scopes=[]):array {
        $device=$this->ensureDevice();if(!preg_match('/^[a-f0-9-]{36}$/i',$sessionId))throw new InvalidArgumentException('Invalid external agent session.');
        $scopes=array_values(array_unique(array_filter($scopes,static fn($s)=>is_string($s)&&in_array($s,['workspace.read'],true))));
        if($accept&&$scopes===[])throw new InvalidArgumentException('Select the read-only workspace permission before approving.');
        return $this->request('POST','/external-agent/sessions/'.$sessionId.'/decision',['accept'=>$accept,'scopes'=>$scopes],$device['device_token']);
    }
    public function externalAgentInbox():array {$device=$this->ensureDevice();return $this->request('GET','/external-agent/inbox',null,$device['device_token']);}
    public function validateExternalAgentSession(string $sessionId):array {
        $device=$this->ensureDevice();if(!preg_match('/^[a-f0-9-]{36}$/i',$sessionId))throw new InvalidArgumentException('Invalid external agent session.');
        return $this->request('POST','/external-agent/sessions/'.$sessionId.'/validate',[],$device['device_token']);
    }
    public function submitExternalAgentResult(string $sessionId,string $requestId,string $ciphertext,string $iv,string $status='completed',int $durationMs=0):array {
        $device=$this->ensureDevice();if(!preg_match('/^[a-f0-9-]{36}$/i',$sessionId)||!preg_match('/^[a-f0-9-]{36}$/i',$requestId))throw new InvalidArgumentException('Invalid external agent request.');
        if($ciphertext===''||strlen($ciphertext)>350000||$iv==='')throw new InvalidArgumentException('Invalid encrypted external agent result.');
        return $this->request('POST','/external-agent/sessions/'.$sessionId.'/results',['request_id'=>$requestId,'ciphertext'=>$ciphertext,'iv'=>$iv,'status'=>$status,'duration_ms'=>max(0,min(120000,$durationMs))],$device['device_token']);
    }
    public function revokeExternalAgentSession(string $sessionId):array {
        $device=$this->ensureDevice();if(!preg_match('/^[a-f0-9-]{36}$/i',$sessionId))throw new InvalidArgumentException('Invalid external agent session.');
        return $this->request('POST','/external-agent/sessions/'.$sessionId.'/revoke',[],$device['device_token']);
    }
    public function killExternalAgentGateway():array {$device=$this->ensureDevice();return $this->request('POST','/external-agent/kill-switch',[],$device['device_token']);}
    public function externalAgentAudit():array {$device=$this->ensureDevice();return $this->request('GET','/external-agent/audit',null,$device['device_token']);}
}
