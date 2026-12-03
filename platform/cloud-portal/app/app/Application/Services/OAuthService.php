<?php
declare(strict_types=1);
namespace DCP\Application\Services;

use PDO;
use Throwable;
use DateTimeImmutable;
use DateTimeZone;

final class OAuthError extends \RuntimeException
{
    public function __construct(public string $oauthError, string $message)
    {
        parent::__construct($message);
    }
}

final class OAuthService
{
    public const ISSUER = 'https://dcp.digipl.com';
    public const RESOURCE = 'https://dcp.digipl.com/mcp';
    public const SCOPES = [
        'cloud.devices.read',
        'cloud.resources.read',
        'cloud.teams.read',
        'cloud.grants.read',
        'offline_access',
    ];
    private string $key;

    public function __construct(private PDO $db)
    {
        $appKey=(string)getenv('APP_KEY');
        if(strlen($appKey)<32)throw new \RuntimeException('DCP OAuth signing key is unavailable.');
        $this->key=hash_hmac('sha256','dcp-cloud-oauth-v1',$appKey,true);
        $this->db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
        if($this->db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql')$this->db->exec("SET time_zone = '+00:00'");
    }

    private function uuid(): string
    {
        $b=random_bytes(16);$b[6]=chr((ord($b[6])&0x0f)|0x40);$b[8]=chr((ord($b[8])&0x3f)|0x80);
        $h=bin2hex($b);return substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20,12);
    }
    private function b64url(string $value): string { return rtrim(strtr(base64_encode($value),'+/','-_'),'='); }
    private function randomToken(int $bytes=32): string { return $this->b64url(random_bytes($bytes)); }
    private function tokenHash(string $token): string { return hash_hmac('sha256',$token,$this->key); }
    private function json(array $value): string { return json_encode(array_values($value),JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR); }
    private function decodeList(mixed $value): array { $v=is_string($value)?json_decode($value,true):$value;return is_array($v)?array_values($v):[]; }
    private function isExpired(mixed $value): bool { if(!is_string($value)||$value==='')return false;return new DateTimeImmutable($value,new DateTimeZone('UTC'))<=new DateTimeImmutable('now',new DateTimeZone('UTC')); }
    private function lockSuffix(): string { return $this->db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':''; }
    private function begin(): void { if(!$this->db->inTransaction())$this->db->beginTransaction(); }
    private function commit(): void { if($this->db->inTransaction())$this->db->commit(); }
    private function rollback(): void { if($this->db->inTransaction())$this->db->rollBack(); }

    private function defaultScopes(): array { return ['cloud.devices.read','cloud.resources.read','cloud.teams.read','cloud.grants.read','offline_access']; }
    private function validScopes(array $scopes): array
    {
        $scopes=array_values(array_unique(array_filter(array_map('strval',$scopes),static fn($v)=>$v!=='')));
        foreach($scopes as $scope)if(!in_array($scope,self::SCOPES,true))throw new OAuthError('invalid_scope','One or more requested scopes are not supported.');
        return $scopes;
    }
    private function validateRedirect(string $uri): bool
    {
        if(strlen($uri)<12||strlen($uri)>2048||filter_var($uri,FILTER_VALIDATE_URL)===false)return false;
        $parts=parse_url($uri);
        if(!is_array($parts)||strtolower((string)($parts['scheme']??''))!=='https'||empty($parts['host']))return false;
        if(isset($parts['user'])||isset($parts['pass'])||isset($parts['fragment']))return false;
        if(isset($parts['port'])&&(int)$parts['port']!==443)return false;
        $host=strtolower((string)$parts['host']);
        foreach(['chatgpt.com','chat.openai.com','openai.com','claude.ai','gemini.google.com','aistudio.google.com','perplexity.ai'] as $allowed){if($host===$allowed||str_ends_with($host,'.'.$allowed))return true;}
        return false;
    }
    private function client(string $clientId): ?array
    {
        $q=$this->db->prepare('SELECT * FROM oauth_clients WHERE client_id=? AND disabled_at IS NULL LIMIT 1');
        $q->execute([$clientId]);$row=$q->fetch(PDO::FETCH_ASSOC);return is_array($row)?$row:null;
    }

    public function registerClient(array $payload): array
    {
        $name=trim((string)($payload['client_name']??''));
        if($name===''||strlen($name)>160)throw new OAuthError('invalid_client_metadata','client_name must be between 1 and 160 characters.');
        $redirects=$payload['redirect_uris']??null;
        if(!is_array($redirects)||count($redirects)<1||count($redirects)>10)throw new OAuthError('invalid_redirect_uri','At least one redirect URI is required.');
        $redirects=array_values(array_unique(array_map('strval',$redirects)));
        foreach($redirects as $uri)if(!$this->validateRedirect($uri))throw new OAuthError('invalid_redirect_uri','Redirect URIs must be absolute HTTPS URLs without fragments or user information.');
        $grantTypes=$payload['grant_types']??['authorization_code','refresh_token'];
        $responseTypes=$payload['response_types']??['code'];
        if(!is_array($grantTypes)||!in_array('authorization_code',$grantTypes,true)||array_diff($grantTypes,['authorization_code','refresh_token']))throw new OAuthError('invalid_client_metadata','Only authorization_code and refresh_token grants are supported.');
        if(!is_array($responseTypes)||!in_array('code',$responseTypes,true)||count(array_diff($responseTypes,['code']))>0)throw new OAuthError('invalid_client_metadata','Only the code response type is supported.');
        $authMethod=(string)($payload['token_endpoint_auth_method']??'none');
        if($authMethod!=='none')throw new OAuthError('invalid_client_metadata','DCP supports public clients with PKCE and no client secret.');
        $requested=isset($payload['scope'])?preg_split('/\s+/',trim((string)$payload['scope'])):$this->defaultScopes();
        if(strlen((string)($payload['scope']??''))>2048)throw new OAuthError('invalid_client_metadata','The requested scope string is too long.');
        $scopes=$this->validScopes(is_array($requested)?$requested:[]);
        if(!$scopes)$scopes=$this->defaultScopes();
        if(in_array('offline_access',$scopes,true)&&!in_array('refresh_token',$grantTypes,true))throw new OAuthError('invalid_client_metadata','offline_access requires the refresh_token grant.');
        $clientId=$this->randomToken(32);
        $clientUri=isset($payload['client_uri'])?(string)$payload['client_uri']:null;
        $logoUri=isset($payload['logo_uri'])?(string)$payload['logo_uri']:null;
        $contacts=$payload['contacts']??null;
        $q=$this->db->prepare('INSERT INTO oauth_clients(client_id,client_name,client_uri,logo_uri,redirect_uris_json,grant_types_json,response_types_json,token_endpoint_auth_method,contacts_json,scope,is_dynamic) VALUES(?,?,?,?,?,?,?,?,?,?,1)');
        $q->execute([$clientId,$name,$clientUri,$logoUri,json_encode($redirects,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),$this->json($grantTypes),$this->json($responseTypes),'none',is_array($contacts)?json_encode(array_values($contacts),JSON_UNESCAPED_SLASHES):null,implode(' ',$scopes)]);
        return ['client_id'=>$clientId,'client_name'=>$name,'client_uri'=>$clientUri,'logo_uri'=>$logoUri,'redirect_uris'=>$redirects,'grant_types'=>$grantTypes,'response_types'=>$responseTypes,'token_endpoint_auth_method'=>'none','scope'=>implode(' ',$scopes),'client_id_issued_at'=>time(),'client_secret_expires_at'=>0];
    }

    public function authorizationRequest(array $query): array
    {
        $clientId=trim((string)($query['client_id']??''));$client=$this->client($clientId);
        if(!$client)throw new OAuthError('invalid_client','The OAuth client is unknown or disabled.');
        $redirect=(string)($query['redirect_uri']??'');
        $registered=$this->decodeList($client['redirect_uris_json']??null);
        if(!in_array($redirect,$registered,true))throw new OAuthError('invalid_redirect_uri','The redirect URI is not registered for this client.');
        if(($query['response_type']??'')!=='code')throw new OAuthError('unsupported_response_type','DCP supports the authorization code flow only.');
        $state=(string)($query['state']??'');$nonce=(string)($query['nonce']??'');
        if($state===''||strlen($state)>512||strlen($nonce)>256)throw new OAuthError('invalid_request','A valid state value is required.');
        $challenge=(string)($query['code_challenge']??'');
        if(!preg_match('/^[A-Za-z0-9_-]{43}$/',$challenge)||($query['code_challenge_method']??'')!=='S256')throw new OAuthError('invalid_request','PKCE with S256 is required.');
        $resource=(string)($query['resource']??'');
        if($resource!==self::RESOURCE)throw new OAuthError('invalid_target','The resource parameter must identify the DCP MCP endpoint.');
        $scopeText=trim((string)($query['scope']??''));if(strlen($scopeText)>2048)throw new OAuthError('invalid_scope','The requested scope string is too long.');
        $raw=$scopeText!==''?preg_split('/\s+/',$scopeText):$this->defaultScopes();
        $scopes=$this->validScopes(is_array($raw)?$raw:[]);
        $clientScopes=preg_split('/\s+/',trim((string)($client['scope']??'')))?:[];
        if($clientScopes&&array_diff($scopes,$clientScopes))throw new OAuthError('invalid_scope','The client did not register one or more requested scopes.');
        $grantTypes=$this->decodeList($client['grant_types_json']??null);
        if(in_array('offline_access',$scopes,true)&&!in_array('refresh_token',$grantTypes,true))throw new OAuthError('invalid_scope','This client is not registered for refresh tokens.');
        return ['client_id'=>$clientId,'client_name'=>(string)$client['client_name'],'redirect_uri'=>$redirect,'state'=>$state,'code_challenge'=>$challenge,'code_challenge_method'=>'S256','resource'=>$resource,'scopes'=>$scopes,'nonce'=>(string)($query['nonce']??'')];
    }

    public function issueAuthorizationCode(array $request,int $userId,array $scopes,array $deviceIds): string
    {
        if($userId<1)throw new OAuthError('access_denied','A signed-in DCP account is required.');
        $scopes=$this->validScopes($scopes);
        if(!$scopes)throw new OAuthError('invalid_scope','At least one permission must be approved.');
        $client=$this->client((string)($request['client_id']??''));
        if(!$client||!in_array((string)($request['redirect_uri']??''),$this->decodeList($client['redirect_uris_json']??null),true))throw new OAuthError('invalid_client','The OAuth client is no longer active.');
        if(array_diff($scopes,$request['scopes']))throw new OAuthError('invalid_scope','Approved scopes must be a subset of the requested scopes.');
        $user=$this->db->prepare('SELECT email_verified_at FROM users WHERE id=? LIMIT 1');$user->execute([$userId]);$u=$user->fetch(PDO::FETCH_ASSOC);
        if(!$u||empty($u['email_verified_at']))throw new OAuthError('access_denied','Verify the DCP account email before authorizing an integration.');
        $deviceIds=array_values(array_unique(array_filter(array_map('strval',$deviceIds),static fn($v)=>$v!=='')));
        if(count($deviceIds)>100)throw new OAuthError('invalid_request','Too many device selections.');
        if($deviceIds){
            $marks=implode(',',array_fill(0,count($deviceIds),'?'));
            $q=$this->db->prepare('SELECT id FROM devices WHERE user_id=? AND revoked_at IS NULL AND id IN ('.$marks.')');
            $q->execute(array_merge([$userId],$deviceIds));$found=$q->fetchAll(PDO::FETCH_COLUMN);
            if(count($found)!==count($deviceIds))throw new OAuthError('invalid_request','One or more selected devices are not active on this account.');
        }
        $code=$this->randomToken(32);$id=$this->uuid();$expires=gmdate('Y-m-d H:i:s',time()+300);
        $q=$this->db->prepare('INSERT INTO oauth_authorization_codes(id,code_hash,client_id,user_id,redirect_uri,code_challenge,code_challenge_method,scopes_json,device_ids_json,resource_audience,nonce_hash,expires_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)');
        $q->execute([$id,$this->tokenHash($code),$request['client_id'],$userId,$request['redirect_uri'],$request['code_challenge'],'S256',$this->json($scopes),$this->json($deviceIds),self::RESOURCE,$request['nonce']!==''?$this->tokenHash((string)$request['nonce']):null,$expires]);
        return $code;
    }

    private function createTokenPair(int $userId,string $clientId,string $consentId,array $scopes,array $deviceIds,string $resource,?string $familyId,?string $parentRefreshId=null): array
    {
        $access=$this->randomToken(32);$accessId=$this->uuid();$jti=$this->uuid();$accessExpires=gmdate('Y-m-d H:i:s',time()+900);
        $refresh=null;$refreshId=null;$refreshExpires=null;
        $wantsRefresh=in_array('offline_access',$scopes,true);
        if($wantsRefresh){$familyId=$familyId??$this->uuid();$refresh=$this->randomToken(48);$refreshId=$this->uuid();$refreshExpires=gmdate('Y-m-d H:i:s',time()+2592000);}
        $q=$this->db->prepare('INSERT INTO oauth_access_tokens(id,token_hash,token_jti,user_id,client_id,consent_id,scopes_json,device_ids_json,resource_audience,expires_at,refresh_family_id) VALUES(?,?,?,?,?,?,?,?,?,?,?)');
        $q->execute([$accessId,$this->tokenHash($access),$jti,$userId,$clientId,$consentId,$this->json($scopes),$this->json($deviceIds),$resource,$accessExpires,$wantsRefresh?$familyId:null]);
        if($wantsRefresh){
            $q=$this->db->prepare('INSERT INTO oauth_refresh_tokens(id,token_hash,family_id,parent_token_id,user_id,client_id,consent_id,scopes_json,device_ids_json,resource_audience,expires_at) VALUES(?,?,?,?,?,?,?,?,?,?,?)');
            $q->execute([$refreshId,$this->tokenHash((string)$refresh),$familyId,$parentRefreshId,$userId,$clientId,$consentId,$this->json($scopes),$this->json($deviceIds),$resource,$refreshExpires]);
        }
        return ['access_token'=>$access,'token_type'=>'Bearer','expires_in'=>900,'refresh_token'=>$refresh,'refresh_token_expires_in'=>$wantsRefresh?2592000:null,'scope'=>implode(' ',$scopes),'resource'=>$resource,'_access_id'=>$accessId,'_refresh_id'=>$refreshId,'_family_id'=>$wantsRefresh?$familyId:null];
    }

    public function exchangeCode(array $input): array
    {
        $clientId=(string)($input['client_id']??'');$code=(string)($input['code']??'');$redirect=(string)($input['redirect_uri']??'');$verifier=(string)($input['code_verifier']??'');$resource=(string)($input['resource']??'');
        if($clientId===''||$code===''||$redirect===''||$resource!==self::RESOURCE||!preg_match('/^[A-Za-z0-9._~-]{43,128}$/',$verifier))throw new OAuthError('invalid_request','The token request is incomplete or invalid.');
        $this->begin();
        try{
            $q=$this->db->prepare('SELECT * FROM oauth_authorization_codes WHERE code_hash=? AND client_id=? AND expires_at>CURRENT_TIMESTAMP AND consumed_at IS NULL LIMIT 1'.$this->lockSuffix());
            $q->execute([$this->tokenHash($code),$clientId]);$row=$q->fetch(PDO::FETCH_ASSOC);
            if(!$row||!hash_equals((string)$row['redirect_uri'],$redirect)||!hash_equals((string)$row['resource_audience'],$resource))throw new OAuthError('invalid_grant','The authorization code is invalid or expired.');
            $challenge=$this->b64url(hash('sha256',$verifier,true));
            if(!hash_equals((string)$row['code_challenge'],$challenge))throw new OAuthError('invalid_grant','The PKCE verifier did not match.');
            $client=$this->client($clientId);if(!$client)throw new OAuthError('invalid_client','The OAuth client is disabled.');
            $q=$this->db->prepare('SELECT email_verified_at FROM users WHERE id=? LIMIT 1');$q->execute([(int)$row['user_id']]);$user=$q->fetch(PDO::FETCH_ASSOC);
            if(!$user||empty($user['email_verified_at']))throw new OAuthError('invalid_grant','The DCP account is no longer eligible.');
            $q=$this->db->prepare('UPDATE oauth_authorization_codes SET consumed_at=CURRENT_TIMESTAMP WHERE id=? AND consumed_at IS NULL');$q->execute([$row['id']]);
            if($q->rowCount()!==1)throw new OAuthError('invalid_grant','The authorization code has already been used.');
            $scopes=$this->decodeList($row['scopes_json']);$deviceIds=$this->decodeList($row['device_ids_json']);$consentId=$this->uuid();
            $q=$this->db->prepare('INSERT INTO oauth_consent_grants(id,user_id,client_id,scopes_json,device_ids_json) VALUES(?,?,?,?,?)');
            $q->execute([$consentId,(int)$row['user_id'],$clientId,$this->json($scopes),$this->json($deviceIds)]);
            $tokens=$this->createTokenPair((int)$row['user_id'],$clientId,$consentId,$scopes,$deviceIds,$resource,null);
            $this->commit();
            unset($tokens['_access_id'],$tokens['_refresh_id'],$tokens['_family_id']);
            return $tokens;
        }catch(Throwable $e){$this->rollback();throw $e;}
    }

    public function refresh(string $clientId,string $refreshToken,string $resource): array
    {
        if($clientId===''||$refreshToken===''||$resource!==self::RESOURCE)throw new OAuthError('invalid_request','The refresh request is incomplete or invalid.');
        $this->begin();
        try{
            $q=$this->db->prepare('SELECT * FROM oauth_refresh_tokens WHERE token_hash=? AND client_id=? LIMIT 1'.$this->lockSuffix());
            $q->execute([$this->tokenHash($refreshToken),$clientId]);$row=$q->fetch(PDO::FETCH_ASSOC);
            if(!$row)throw new OAuthError('invalid_grant','The refresh token is invalid.');
            if(!empty($row['used_at'])){
                $q=$this->db->prepare('UPDATE oauth_refresh_tokens SET reuse_detected_at=CURRENT_TIMESTAMP,revoked_at=CURRENT_TIMESTAMP WHERE family_id=? AND revoked_at IS NULL');$q->execute([$row['family_id']]);
                $q=$this->db->prepare('UPDATE oauth_access_tokens SET revoked_at=CURRENT_TIMESTAMP WHERE refresh_family_id=? AND revoked_at IS NULL');$q->execute([$row['family_id']]);
                $this->commit();throw new OAuthError('invalid_grant','Refresh-token reuse was detected; the token family has been revoked.');
            }
            if(!empty($row['revoked_at'])||$this->isExpired($row['expires_at']))throw new OAuthError('invalid_grant','The refresh token has expired or been revoked.');
            $q=$this->db->prepare('SELECT g.revoked_at,g.expires_at,c.disabled_at,c.grant_types_json,u.email_verified_at FROM oauth_consent_grants g JOIN oauth_clients c ON c.client_id=g.client_id JOIN users u ON u.id=g.user_id WHERE g.id=? LIMIT 1');
            $q->execute([$row['consent_id']]);$state=$q->fetch(PDO::FETCH_ASSOC);
            if(!$state||!empty($state['revoked_at'])||!empty($state['disabled_at'])||empty($state['email_verified_at'])||!in_array('refresh_token',$this->decodeList($state['grant_types_json']??null),true)||(!empty($state['expires_at'])&&$this->isExpired($state['expires_at'])))throw new OAuthError('invalid_grant','The authorization grant is no longer active.');
            $q=$this->db->prepare('UPDATE oauth_refresh_tokens SET used_at=CURRENT_TIMESTAMP WHERE id=? AND used_at IS NULL AND revoked_at IS NULL');$q->execute([$row['id']]);
            if($q->rowCount()!==1)throw new OAuthError('invalid_grant','The refresh token has already been used.');
            $scopes=$this->decodeList($row['scopes_json']);$deviceIds=$this->decodeList($row['device_ids_json']);
            $tokens=$this->createTokenPair((int)$row['user_id'],$clientId,(string)$row['consent_id'],$scopes,$deviceIds,$resource,(string)$row['family_id'],(string)$row['id']);
            $q=$this->db->prepare('UPDATE oauth_refresh_tokens SET replaced_by_token_id=? WHERE id=?');$q->execute([$tokens['_refresh_id'],$row['id']]);
            $this->commit();unset($tokens['_access_id'],$tokens['_refresh_id'],$tokens['_family_id']);return $tokens;
        }catch(Throwable $e){$this->rollback();throw $e;}
    }

    public function revoke(string $clientId,string $token): void
    {
        if($clientId===''||$token==='')return;
        $hash=$this->tokenHash($token);$this->begin();
        try{
            $q=$this->db->prepare('SELECT family_id FROM oauth_refresh_tokens WHERE token_hash=? AND client_id=? LIMIT 1'.$this->lockSuffix());$q->execute([$hash,$clientId]);$refresh=$q->fetch(PDO::FETCH_ASSOC);
            if($refresh){
                $q=$this->db->prepare('UPDATE oauth_refresh_tokens SET revoked_at=CURRENT_TIMESTAMP WHERE family_id=? AND revoked_at IS NULL');$q->execute([$refresh['family_id']]);
                $q=$this->db->prepare('UPDATE oauth_access_tokens SET revoked_at=CURRENT_TIMESTAMP WHERE refresh_family_id=? AND revoked_at IS NULL');$q->execute([$refresh['family_id']]);
            }else{$q=$this->db->prepare('UPDATE oauth_access_tokens SET revoked_at=CURRENT_TIMESTAMP WHERE token_hash=? AND client_id=? AND revoked_at IS NULL');$q->execute([$hash,$clientId]);}
            $this->commit();
        }catch(Throwable $e){$this->rollback();throw $e;}
    }

    public function verifyAccessToken(string $token,string $resource=self::RESOURCE): ?array
    {
        if($token===''||strlen($token)>300||$resource!==self::RESOURCE)return null;
        $sql='SELECT t.user_id,t.client_id,t.consent_id,t.scopes_json,t.device_ids_json,t.resource_audience FROM oauth_access_tokens t JOIN oauth_clients c ON c.client_id=t.client_id JOIN oauth_consent_grants g ON g.id=t.consent_id JOIN users u ON u.id=t.user_id WHERE t.token_hash=? AND t.resource_audience=? AND t.expires_at>CURRENT_TIMESTAMP AND t.revoked_at IS NULL AND c.disabled_at IS NULL AND g.revoked_at IS NULL AND (g.expires_at IS NULL OR g.expires_at>CURRENT_TIMESTAMP) AND u.email_verified_at IS NOT NULL LIMIT 1';
        $q=$this->db->prepare($sql);$q->execute([$this->tokenHash($token),$resource]);$row=$q->fetch(PDO::FETCH_ASSOC);
        if(!$row)return null;
        return ['user_id'=>(int)$row['user_id'],'client_id'=>(string)$row['client_id'],'consent_id'=>(string)$row['consent_id'],'scopes'=>$this->decodeList($row['scopes_json']),'device_ids'=>$this->decodeList($row['device_ids_json']),'resource'=>(string)$row['resource_audience']];
    }
}
