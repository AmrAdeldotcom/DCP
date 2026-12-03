<?php
declare(strict_types=1);
namespace DCP\Http\Controllers;

use DCP\Application\Services\OAuthError;
use DCP\Application\Services\OAuthService;
use DCP\Core\Database;
use DCP\Core\Helpers;
use DCP\Core\Response;
use DCP\Core\Session;
use DCP\Core\View;
use DCP\Infrastructure\Security\FileRateLimiter;
use Throwable;

final class OAuthController
{
    public function __construct(private Database $db, private OAuthService $oauth, private string $dataRoot) {}

    private function json(array $payload,int $status=200): never
    {
        http_response_code($status);header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');header('Pragma: no-cache');
        echo json_encode($payload,JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE);exit;
    }

    public function protectedResourceMetadata(): never
    {
        $this->json([
            'resource'=>OAuthService::RESOURCE,
            'authorization_servers'=>[OAuthService::ISSUER],
            'scopes_supported'=>OAuthService::SCOPES,
            'bearer_methods_supported'=>['header'],
            'resource_documentation'=>'https://dcp.digipl.com/docs',
            'resource_policy_uri'=>'https://dcp.digipl.com/security',
            'resource_name'=>'DCP Cloud MCP',
        ]);
    }

    public function authorizationServerMetadata(): never
    {
        $base=OAuthService::ISSUER;
        $this->json([
            'issuer'=>$base,
            'authorization_endpoint'=>$base.'/oauth/authorize',
            'token_endpoint'=>$base.'/oauth/token',
            'revocation_endpoint'=>$base.'/oauth/revoke',
            'registration_endpoint'=>$base.'/oauth/register',
            'grant_types_supported'=>['authorization_code','refresh_token'],
            'response_types_supported'=>['code'],
            'code_challenge_methods_supported'=>['S256'],
            'token_endpoint_auth_methods_supported'=>['none'],
            'revocation_endpoint_auth_methods_supported'=>['none'],
            'scopes_supported'=>OAuthService::SCOPES,
            'client_id_metadata_document_supported'=>false,
            'authorization_response_iss_parameter_supported'=>false,
        ]);
    }

    public function registerClient(): never
    {
        $ip=(string)($_SERVER['REMOTE_ADDR']??'unknown');
        $key=hash_hmac('sha256',$ip,(string)getenv('APP_KEY'));
        if((new FileRateLimiter($this->dataRoot))->hit('oauth-dcr',$key,12,3600)>0)$this->json(['error'=>'rate_limited','error_description'=>'Client registration rate limit reached.'],429);
        $raw=(string)file_get_contents('php://input');$payload=json_decode($raw,true);
        if(!is_array($payload))$this->json(['error'=>'invalid_client_metadata','error_description'=>'A JSON client registration object is required.'],400);
        try{$this->json($this->oauth->registerClient($payload),201);}
        catch(OAuthError $e){$this->json(['error'=>$e->oauthError,'error_description'=>$e->getMessage()],400);}
        catch(Throwable $e){error_log('[DCP OAuth] DCR failed: '.$e::class.' request='.Helpers::requestId());$this->json(['error'=>'server_error'],500);}
    }

    public function authorize(): never
    {
        try{
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
                $request=$_SESSION['dcp_oauth_request']??null;
                if(!is_array($request))$this->renderError('The authorization request expired. Start the connection again.');
                if(!Session::verifyCsrf($_POST['csrf']??null))$this->renderError('The session expired. Start the connection again.');
                $userId=Session::userId();if(!$userId)Response::redirect('/login?oauth=1');
                if(($_POST['decision']??'')!=='approve'){
                    unset($_SESSION['dcp_oauth_request']);
                    $this->redirectClient((string)$request['redirect_uri'],['error'=>'access_denied','state'=>(string)$request['state']]);
                }
                $scopes=$_POST['scopes']??[];$scopes=is_array($scopes)?array_values(array_map('strval',$scopes)):[];
                $deviceIds=[];
                $code=$this->oauth->issueAuthorizationCode($request,(int)$userId,$scopes,$deviceIds);
                unset($_SESSION['dcp_oauth_request']);
                $this->redirectClient((string)$request['redirect_uri'],['code'=>$code,'state'=>(string)$request['state']]);
            }
            if(($_GET['resume']??'')==='1'){
                $request=$_SESSION['dcp_oauth_request']??null;
                if(!is_array($request))$this->renderError('The authorization request expired. Start the connection again.');
            }else{
                $request=$this->oauth->authorizationRequest($_GET);
                $_SESSION['dcp_oauth_request']=$request;
            }
            if(!Session::userId())Response::redirect('/login?oauth=1');
            View::render('oauth/consent',['locale'=>Helpers::locale(),'title'=>'Connect '.$request['client_name'].' — DCP','request'=>$request,'csrf'=>Session::csrf()],'layouts/auth');
        }catch(OAuthError $e){$this->renderError($e->getMessage());}
        catch(Throwable $e){error_log('[DCP OAuth] Authorization page failed: '.$e::class.' request='.Helpers::requestId());$this->renderError('DCP could not complete this authorization request.');}
    }

    private function redirectClient(string $uri,array $params): never
    {
        $separator=str_contains($uri,'?')?'&':'?';
        header('Cache-Control: no-store');header('Referrer-Policy: no-referrer');
        header('Location: '.$uri.$separator.http_build_query($params,'','&',PHP_QUERY_RFC3986),true,302);exit;
    }

    private function renderError(string $message): never
    {
        View::render('oauth/error',['locale'=>Helpers::locale(),'title'=>'Connection authorization — DCP','message'=>$message],'layouts/auth');
    }

    public function token(): never
    {
        $input=$_POST;
        if(!$input){parse_str((string)file_get_contents('php://input'),$input);}
        $grant=(string)($input['grant_type']??'');
        $ip=(string)($_SERVER['REMOTE_ADDR']??'unknown');$key=hash_hmac('sha256',$ip,(string)getenv('APP_KEY'));
        if((new FileRateLimiter($this->dataRoot))->hit('oauth-token',$key,90,3600)>0)$this->json(['error'=>'rate_limited'],429);
        try{
            if($grant==='authorization_code')$result=$this->oauth->exchangeCode($input);
            elseif($grant==='refresh_token')$result=$this->oauth->refresh((string)($input['client_id']??''),(string)($input['refresh_token']??''),(string)($input['resource']??''));
            else throw new OAuthError('unsupported_grant_type','Only authorization_code and refresh_token are supported.');
            $this->json($result);
        }catch(OAuthError $e){$status=$e->oauthError==='invalid_client'?401:400;$this->json(['error'=>$e->oauthError,'error_description'=>$e->getMessage()],$status);}
        catch(Throwable $e){error_log('[DCP OAuth] Token exchange failed: '.$e::class.' request='.Helpers::requestId());$this->json(['error'=>'server_error'],500);}
    }

    public function revoke(): never
    {
        $input=$_POST;if(!$input)parse_str((string)file_get_contents('php://input'),$input);
        try{$this->oauth->revoke((string)($input['client_id']??''),(string)($input['token']??''));}
        catch(Throwable $e){error_log('[DCP OAuth] Token revocation failed: '.$e::class.' request='.Helpers::requestId());}
        http_response_code(200);header('Cache-Control: no-store');exit;
    }
}
