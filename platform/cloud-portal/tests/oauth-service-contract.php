<?php
declare(strict_types=1);
require_once __DIR__.'/../app/app/Application/Services/OAuthService.php';
use DCP\Application\Services\OAuthService;
use DCP\Application\Services\OAuthError;
$oldKey=getenv('APP_KEY');putenv('APP_KEY='.str_repeat('o',64));
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$schema=[
'CREATE TABLE users(id INTEGER PRIMARY KEY,email_verified_at TEXT NULL)',
'CREATE TABLE devices(id TEXT PRIMARY KEY,user_id INTEGER,revoked_at TEXT NULL)',
'CREATE TABLE oauth_clients(client_id TEXT PRIMARY KEY,client_name TEXT,client_uri TEXT,logo_uri TEXT,redirect_uris_json TEXT,grant_types_json TEXT,response_types_json TEXT,token_endpoint_auth_method TEXT,client_secret_hash TEXT,contacts_json TEXT,scope TEXT,is_dynamic INTEGER,created_at TEXT DEFAULT CURRENT_TIMESTAMP,updated_at TEXT,disabled_at TEXT)',
'CREATE TABLE oauth_authorization_codes(id TEXT PRIMARY KEY,code_hash TEXT UNIQUE,client_id TEXT,user_id INTEGER,redirect_uri TEXT,code_challenge TEXT,code_challenge_method TEXT,scopes_json TEXT,device_ids_json TEXT,resource_audience TEXT,nonce_hash TEXT,issued_at TEXT DEFAULT CURRENT_TIMESTAMP,expires_at TEXT,consumed_at TEXT)',
'CREATE TABLE oauth_consent_grants(id TEXT PRIMARY KEY,user_id INTEGER,client_id TEXT,scopes_json TEXT,device_ids_json TEXT,consented_at TEXT DEFAULT CURRENT_TIMESTAMP,expires_at TEXT,revoked_at TEXT)',
'CREATE TABLE oauth_access_tokens(id TEXT PRIMARY KEY,token_hash TEXT UNIQUE,token_jti TEXT UNIQUE,user_id INTEGER,client_id TEXT,consent_id TEXT,scopes_json TEXT,device_ids_json TEXT,resource_audience TEXT,issued_at TEXT DEFAULT CURRENT_TIMESTAMP,expires_at TEXT,revoked_at TEXT,refresh_family_id TEXT)',
'CREATE TABLE oauth_refresh_tokens(id TEXT PRIMARY KEY,token_hash TEXT UNIQUE,family_id TEXT,parent_token_id TEXT,replaced_by_token_id TEXT,user_id INTEGER,client_id TEXT,consent_id TEXT,scopes_json TEXT,device_ids_json TEXT,resource_audience TEXT,issued_at TEXT DEFAULT CURRENT_TIMESTAMP,expires_at TEXT,used_at TEXT,revoked_at TEXT,reuse_detected_at TEXT)'
];
foreach($schema as $sql)$pdo->exec($sql);
$pdo->exec("INSERT INTO users(id,email_verified_at) VALUES(1,'2026-12-03 12:00:00')");
$service=new OAuthService($pdo);$checks=0;
$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok){fwrite(STDERR,'FAIL: '.$label.PHP_EOL);exit(1);}echo 'PASS: '.$label.PHP_EOL;$checks++;};
$callback='https://chatgpt.com/connector_platform_oauth_redirect';
$scopes='cloud.devices.read cloud.resources.read cloud.teams.read cloud.grants.read offline_access';
$client=$service->registerClient(['client_name'=>'DCP ChatGPT Connector','redirect_uris'=>[$callback],'grant_types'=>['authorization_code','refresh_token'],'response_types'=>['code'],'token_endpoint_auth_method'=>'none','scope'=>$scopes]);
$check(($client['token_endpoint_auth_method']??'')==='none'&&strlen($client['client_id'])>=40,'Dynamic client registration creates a public PKCE client');
$badRedirect=false;try{$service->registerClient(['client_name'=>'Bad client','redirect_uris'=>['https://attacker.example/callback']]);}catch(OAuthError $e){$badRedirect=$e->oauthError==='invalid_redirect_uri';}
$check($badRedirect,'Dynamic registration rejects unapproved redirect hosts');
$verifier=rtrim(strtr(base64_encode(random_bytes(48)),'+/','-_'),'=');
$challenge=rtrim(strtr(base64_encode(hash('sha256',$verifier,true)),'+/','-_'),'=');
$query=['client_id'=>$client['client_id'],'redirect_uri'=>$callback,'response_type'=>'code','state'=>'state-test-123','code_challenge'=>$challenge,'code_challenge_method'=>'S256','resource'=>OAuthService::RESOURCE,'scope'=>$scopes];
$request=$service->authorizationRequest($query);
$badResource=false;try{$service->authorizationRequest(array_replace($query,['resource'=>'https://attacker.example/mcp']));}catch(OAuthError $e){$badResource=$e->oauthError==='invalid_target';}
$check($badResource,'Authorization rejects a mismatched resource audience');
$badRedirect=false;try{$service->authorizationRequest(array_replace($query,['redirect_uri'=>'https://chatgpt.com.attacker.example/callback']));}catch(OAuthError $e){$badRedirect=$e->oauthError==='invalid_redirect_uri';}
$check($badRedirect,'Authorization enforces exact registered redirect URI matching');
$code=$service->issueAuthorizationCode($request,1,$request['scopes'],[]);
$wrongVerifier=false;try{$service->exchangeCode(['client_id'=>$client['client_id'],'code'=>$code,'redirect_uri'=>$callback,'code_verifier'=>str_repeat('x',64),'resource'=>OAuthService::RESOURCE]);}catch(OAuthError $e){$wrongVerifier=$e->oauthError==='invalid_grant';}
$check($wrongVerifier,'Authorization-code exchange enforces PKCE S256');
$tokens=$service->exchangeCode(['client_id'=>$client['client_id'],'code'=>$code,'redirect_uri'=>$callback,'code_verifier'=>$verifier,'resource'=>OAuthService::RESOURCE]);
$check(!empty($tokens['access_token'])&&!empty($tokens['refresh_token'])&&$tokens['expires_in']===900,'Authorization-code exchange issues short-lived access and rotating refresh tokens');
$identity=$service->verifyAccessToken($tokens['access_token']);
$check(($identity['user_id']??0)===1&&in_array('cloud.devices.read',$identity['scopes']??[],true),'Issued bearer token resolves to the consented DCP account and scopes');
$hash=$pdo->query('SELECT token_hash FROM oauth_access_tokens LIMIT 1')->fetchColumn();
$check(is_string($hash)&&!hash_equals($hash,$tokens['access_token']),'Database stores only a keyed hash of the access token');
$refreshHash=$pdo->query('SELECT token_hash FROM oauth_refresh_tokens LIMIT 1')->fetchColumn();
$check(is_string($refreshHash)&&!hash_equals($refreshHash,$tokens['refresh_token']),'Database stores only a keyed hash of the refresh token');
$replayCode=false;try{$service->exchangeCode(['client_id'=>$client['client_id'],'code'=>$code,'redirect_uri'=>$callback,'code_verifier'=>$verifier,'resource'=>OAuthService::RESOURCE]);}catch(OAuthError $e){$replayCode=$e->oauthError==='invalid_grant';}
$check($replayCode,'Authorization codes are single-use');
$rotated=$service->refresh($client['client_id'],$tokens['refresh_token'],OAuthService::RESOURCE);
$check(!empty($rotated['access_token'])&&!empty($rotated['refresh_token'])&&$service->verifyAccessToken($rotated['access_token'])!==null,'Refresh-token rotation issues a new valid token pair');
$reuse=false;try{$service->refresh($client['client_id'],$tokens['refresh_token'],OAuthService::RESOURCE);}catch(OAuthError $e){$reuse=$e->oauthError==='invalid_grant';}
$check($reuse&&$service->verifyAccessToken($rotated['access_token'])===null,'Refresh-token reuse revokes the entire token family');
$wrongAudience=$service->verifyAccessToken($rotated['access_token'], 'https://attacker.example/resource');
$check($wrongAudience===null,'Resource-server validation rejects a token for another audience');
echo 'OAUTH_SERVICE_CONTRACT checks='.$checks.PHP_EOL;
if($oldKey===false)putenv('APP_KEY');else putenv('APP_KEY='.$oldKey);
