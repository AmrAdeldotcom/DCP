<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$read=static fn(string $p):string=>(string)file_get_contents($root.'/'.$p);
$index=$read('index.php');
$oauth=$read('app/app/Http/Controllers/OAuthController.php');
$mcp=$read('app/app/Http/Controllers/McpController.php');
$service=$read('app/app/Application/Services/OAuthService.php');
$localTools=$read('app/resources/open-source-cloud-baseline/McpService.php');
$auth=$read('app/app/Http/Controllers/AuthController.php');
$consent=$read('app/views/oauth/consent.php');
$admin=$read('app/app/Http/Controllers/AdminController.php');
$adminView=$read('app/views/dashboard/admin.php');
$migration=$read('app/database/migrations/005_oauth21_remote_mcp.sql');
$htaccess=$read('.htaccess');
$oauthResourceRule=strpos($htaccess,'oauth-protected-resource');
$oauthServerRule=strpos($htaccess,'oauth-authorization-server');
$dotDenyRule=strpos($htaccess,'RewriteRule (^|/)[.] - [F,L]');
$oauthResourceRoute=str_contains($htaccess,'RewriteRule ^\\.well-known/oauth-protected-resource(?:/mcp)?$ index.php [QSA,L]');
$oauthServerRoute=str_contains($htaccess,'RewriteRule ^\\.well-known/oauth-authorization-server$ index.php [QSA,L]');
$checks=[
'Well-known OAuth metadata and MCP endpoints are routed' => str_contains($index,'/.well-known/oauth-protected-resource') && str_contains($index,'/.well-known/oauth-authorization-server') && str_contains($index,"'/oauth/register'") && str_contains($index,"'/oauth/authorize'") && str_contains($index,"'/oauth/token'") && str_contains($index,"'/oauth/revoke'") && str_contains($index,"'/mcp'"),
'Apache explicitly routes OAuth discovery metadata before the dot-path deny rule' => $oauthResourceRoute && $oauthServerRoute && $oauthResourceRule!==false && $oauthServerRule!==false && $dotDenyRule!==false && $oauthResourceRule<$dotDenyRule && $oauthServerRule<$dotDenyRule,
'Protected-resource metadata identifies the exact MCP resource and authorization server' => str_contains($oauth,"'resource'=>OAuthService::RESOURCE") && str_contains($oauth,"'authorization_servers'=>[OAuthService::ISSUER]"),
'Authorization server advertises code + PKCE S256, DCR and refresh-token rotation' => str_contains($oauth,"'grant_types_supported'=>['authorization_code','refresh_token']") && str_contains($oauth,"'code_challenge_methods_supported'=>['S256']") && str_contains($oauth,"'registration_endpoint'") && str_contains($oauth,"'token_endpoint_auth_methods_supported'=>['none']"),
'Authorization consent is CSRF-protected and bound to the signed-in account' => str_contains($oauth,'Session::verifyCsrf') && str_contains($oauth,'issueAuthorizationCode($request,(int)$userId'),
'Login resumes the stored OAuth authorization request' => str_contains($auth,"/oauth/authorize?resume=1") && str_contains($auth,'dcp_oauth_request'),
'MCP exposes per-tool OAuth security schemes and a protected tools/call method' => str_contains($mcp,"securitySchemes") && str_contains($mcp,"'type'=>'oauth2'") && str_contains($mcp,'verifyAccessToken') && str_contains($mcp,'mcp/www_authenticate'),
'MCP validates browser Origin and limits methods to POST/OPTIONS' => str_contains($mcp,'Access-Control-Allow-Origin') && str_contains($mcp,'origin_not_allowed') && str_contains($mcp,'POST, OPTIONS'),
'Current MCP tool surface is read-only Cloud account metadata' => str_contains($localTools,'dcp_cloud_list_devices') && str_contains($localTools,'dcp_cloud_pairing_overview') && str_contains($localTools,'dcp_cloud_resource_discover') && str_contains($localTools,'dcp_cloud_list_teams') && str_contains($localTools,'dcp_cloud_list_resource_grants'),
'No terminal execution tool is exposed while the legacy Cloud queue stores plaintext command_text' => !str_contains($localTools,'start_process') && !str_contains($localTools,'terminal.execute') && str_contains($read('app/docs/MCP-TOOLS-SPEC.md'),chr(96).'command_text'.chr(96).' in the Cloud database'),
'Consent screen explicitly states local file and command execution are not enabled' => str_contains($consent,'Local file access and command execution remain disabled') && str_contains($consent,'read-only Cloud metadata access'),
'OAuth migration creates clients, codes, consents, access and refresh token tables' => str_contains($migration,'CREATE TABLE oauth_clients') && str_contains($migration,'CREATE TABLE oauth_authorization_codes') && str_contains($migration,'CREATE TABLE oauth_consent_grants') && str_contains($migration,'CREATE TABLE oauth_access_tokens') && str_contains($migration,'CREATE TABLE oauth_refresh_tokens'),
'Unauthenticated metadata, token and MCP endpoints skip web sessions' => str_contains($index,"'/mcp','/oauth/token','/oauth/register','/oauth/revoke'") && str_contains($index,'DCP_SKIP_SESSION'),
'Owner admin can review and revoke OAuth consent from the dashboard' => str_contains($admin,'revokeIntegration') && str_contains($admin,'oauth_consent_grants') && str_contains($adminView,'AI Connections') && str_contains($adminView,'/admin/integrations/revoke'),
];
$failed=0;foreach($checks as $label=>$ok){echo ($ok?'PASS: ':'FAIL: ').$label.PHP_EOL;if(!$ok)$failed++;}
echo 'MCP_OAUTH_CONTRACT checks='.count($checks).' failed='.$failed.PHP_EOL;exit($failed?1:0);
