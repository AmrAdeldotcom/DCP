<?php
declare(strict_types=1);
namespace DCP\Http\Controllers;

use DCP\Application\Services\OAuthService;
use DCP\Core\Database;
use DCP\Infrastructure\Security\FileRateLimiter;
use Throwable;

require_once dirname(__DIR__,3).'/resources/open-source-cloud-baseline/McpService.php';

final class McpController
{
    private \DcpCloudMcpService $service;
    private FileRateLimiter $limiter;
    private const PROTOCOLS=['2025-11-25','2026-07-28'];
    private const ORIGINS=['https://chatgpt.com','https://chat.openai.com','https://claude.ai','https://gemini.google.com','https://aistudio.google.com','https://www.perplexity.ai'];

    public function __construct(private Database $db, private OAuthService $oauth, string $dataRoot)
    {
        $this->service=new \DcpCloudMcpService($db->pdo());
        $this->limiter=new FileRateLimiter($dataRoot);
    }

    private function json(array $payload,int $status=200): never
    {
        http_response_code($status);header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
        echo json_encode($payload,JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE);exit;
    }

    private function cors(): void
    {
        $origin=trim((string)($_SERVER['HTTP_ORIGIN']??''));
        if($origin==='')return;
        $configured=trim((string)getenv('MCP_ALLOWED_ORIGINS'));
        $allowed=$configured!==''?array_map('trim',explode(',',$configured)):self::ORIGINS;
        if(!in_array($origin,$allowed,true))$this->json(['error'=>'origin_not_allowed'],403);
        header('Access-Control-Allow-Origin: '.$origin);header('Vary: Origin');
        header('Access-Control-Allow-Methods: POST, OPTIONS');
        header('Access-Control-Allow-Headers: Authorization, Content-Type, MCP-Protocol-Version, MCP-Method');
        header('Access-Control-Expose-Headers: WWW-Authenticate, MCP-Protocol-Version');
    }

    private function protocol(array $params): string
    {
        $requested=(string)($params['protocolVersion']??$_SERVER['HTTP_MCP_PROTOCOL_VERSION']??'2025-11-25');
        return in_array($requested,self::PROTOCOLS,true)?$requested:'2025-11-25';
    }

    private function rpcError(mixed $id,int $code,string $message): never
    {
        $this->json(['jsonrpc'=>'2.0','id'=>$id,'error'=>['code'=>$code,'message'=>$message]]);
    }

    private function bearer(): ?string
    {
        $header=(string)($_SERVER['HTTP_AUTHORIZATION']??$_SERVER['REDIRECT_HTTP_AUTHORIZATION']??'');
        if(!preg_match('/^Bearer\s+([A-Za-z0-9._~-]{20,300})$/i',trim($header),$m))return null;
        return $m[1];
    }

    private function authRequired(mixed $id,?string $requiredScope=null): never
    {
        $scope=$requiredScope??implode(' ',array_values(array_diff(OAuthService::SCOPES,['offline_access'])));
        $challenge='Bearer resource_metadata="'.OAuthService::ISSUER.'/.well-known/oauth-protected-resource/mcp", scope="'.$scope.'"';
        header('WWW-Authenticate: '.$challenge);
        $this->json(['jsonrpc'=>'2.0','id'=>$id,'result'=>[
            'content'=>[['type'=>'text','text'=>'Authentication is required to call DCP Cloud tools.']],
            'isError'=>true,
            '_meta'=>['mcp/www_authenticate'=>[$challenge]],
        ]],401);
    }

    private function toolResult(mixed $id,array $result): never
    {
        $text=json_encode($result,JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE);
        $this->json(['jsonrpc'=>'2.0','id'=>$id,'result'=>['content'=>[['type'=>'text','text'=>$text?:'{}']],'structuredContent'=>$result,'isError'=>false]]);
    }

    private function toolError(mixed $id,string $code,string $message): never
    {
        $payload=['error'=>$code,'message'=>$message];
        $this->json(['jsonrpc'=>'2.0','id'=>$id,'result'=>['content'=>[['type'=>'text','text'=>$message]],'structuredContent'=>$payload,'isError'=>true]]);
    }

    public function handle(): never
    {
        $this->cors();
        $method=strtoupper((string)($_SERVER['REQUEST_METHOD']??'GET'));
        if($method==='OPTIONS'){http_response_code(204);exit;}
        if($method!=='POST'){header('Allow: POST, OPTIONS');$this->json(['error'=>'method_not_allowed'],405);}
        $raw=(string)file_get_contents('php://input');
        if(strlen($raw)>1048576)$this->json(['error'=>'request_too_large'],413);
        $body=json_decode($raw,true);
        if(!is_array($body)||($body['jsonrpc']??'')!=='2.0'||!array_key_exists('method',$body))$this->json(['jsonrpc'=>'2.0','id'=>null,'error'=>['code'=>-32700,'message'=>'Invalid JSON-RPC request.']],400);
        $id=$body['id']??null;$rpcMethod=(string)$body['method'];$params=is_array($body['params']??null)?$body['params']:[];
        $headerMethod=(string)($_SERVER['HTTP_MCP_METHOD']??'');
        if($headerMethod!==''&&$headerMethod!==$rpcMethod)$this->rpcError($id,-32600,'MCP-Method header does not match the JSON-RPC method.');
        if($rpcMethod==='tools/call'){
            $ip=(string)($_SERVER['REMOTE_ADDR']??'unknown');$key=hash_hmac('sha256',$ip,(string)getenv('APP_KEY'));
            if($this->limiter->hit('mcp-tool-calls',$key,180,3600)>0)$this->json(['error'=>'rate_limited'],429);
        }
        $protocol=$this->protocol($params);header('MCP-Protocol-Version: '.$protocol);
        if(str_starts_with($rpcMethod,'notifications/')){http_response_code(202);exit;}
        if($rpcMethod==='ping')$this->json(['jsonrpc'=>'2.0','id'=>$id,'result'=>(object)[]]);
        if($rpcMethod==='initialize')$this->json(['jsonrpc'=>'2.0','id'=>$id,'result'=>['protocolVersion'=>$protocol,'capabilities'=>['tools'=>['listChanged'=>false]],'serverInfo'=>['name'=>'DCP Cloud MCP','version'=>'1.0.0']]]);
        if($rpcMethod==='tools/list'){
            $tools=$this->service->tools(['*']);
            foreach($tools as &$tool){
                $tool['title']=ucwords(str_replace('_',' ',$tool['name']));
                $scope=$this->service->requiredScope($tool['name']);
                $tool['_meta']=['securitySchemes'=>[['type'=>'oauth2','scopes'=>$scope?[$scope]:[]]]];
            }unset($tool);
            $this->json(['jsonrpc'=>'2.0','id'=>$id,'result'=>['tools'=>$tools]]);
        }
        if($rpcMethod!=='tools/call')$this->rpcError($id,-32601,'Method not found.');
        $name=(string)($params['name']??'');$args=is_array($params['arguments']??null)?$params['arguments']:[];
        $required=$this->service->requiredScope($name);
        if($required===null)$this->toolError($id,'unknown_tool','The requested DCP tool does not exist.');
        $token=$this->bearer();if(!$token)$this->authRequired($id,$required);
        $identity=$this->oauth->verifyAccessToken($token,OAuthService::RESOURCE);
        if(!$identity)$this->authRequired($id,$required);
        if(!\DcpCloudMcpService::hasScope($identity['scopes'],$required))$this->toolError($id,'insufficient_scope','The token does not grant the required scope: '.$required);
        try{$result=$this->service->call($name,$args,(int)$identity['user_id']);$this->toolResult($id,$result);}
        catch(\InvalidArgumentException $e){$this->toolError($id,'invalid_arguments',$e->getMessage());}
        catch(Throwable $e){error_log('[DCP MCP] Tool failed: '.$e::class.' client='.$identity['client_id']);$this->toolError($id,'tool_failed','The DCP tool could not complete this request.');}
    }
}
