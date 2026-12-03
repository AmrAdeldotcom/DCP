<?php
declare(strict_types=1);
require_once __DIR__.'/../app/app/Core/Database.php';
require_once __DIR__.'/../app/app/Application/Services/OAuthService.php';
require_once __DIR__.'/../app/app/Infrastructure/Security/FileRateLimiter.php';
require_once __DIR__.'/../app/app/Http/Controllers/OAuthController.php';
require_once __DIR__.'/../app/app/Http/Controllers/McpController.php';
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE oauth_clients(client_id TEXT PRIMARY KEY,client_name TEXT,client_uri TEXT,logo_uri TEXT,redirect_uris_json TEXT,grant_types_json TEXT,response_types_json TEXT,token_endpoint_auth_method TEXT,client_secret_hash TEXT,contacts_json TEXT,scope TEXT,is_dynamic INTEGER,created_at TEXT DEFAULT CURRENT_TIMESTAMP,updated_at TEXT,disabled_at TEXT)");
$db=new DCP\Core\Database($pdo);
$oauth=new DCP\Application\Services\OAuthService($pdo);
$dataRoot=(string)(getenv('DCP_MCP_TEST_DATA')?:sys_get_temp_dir().'/dcp-mcp-http-test');
$oauthController=new DCP\Http\Controllers\OAuthController($db,$oauth,$dataRoot);
$path=parse_url((string)($_SERVER['REQUEST_URI']??'/'),PHP_URL_PATH)?:'/';
if($path==='/.well-known/oauth-protected-resource'||$path==='/.well-known/oauth-protected-resource/mcp')$oauthController->protectedResourceMetadata();
if($path==='/.well-known/oauth-authorization-server')$oauthController->authorizationServerMetadata();
if($path==='/oauth/register'&&($_SERVER['REQUEST_METHOD']??'')==='POST')$oauthController->registerClient();
if($path==='/mcp') (new DCP\Http\Controllers\McpController($db,$oauth,$dataRoot))->handle();
http_response_code(404);echo 'not found';
