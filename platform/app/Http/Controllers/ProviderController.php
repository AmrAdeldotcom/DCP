<?php
declare(strict_types=1);
namespace Dcp\Http\Controllers;
use Dcp\Http\Responses\JsonResponse;
use Dcp\Services\AuditService;
final class ProviderController
{
    public function __construct(private \ProviderService $providers,private \ChatService $chat,private \PluginManager $plugins,private AuditService $audit){}
    private function data():array{$raw=file_get_contents('php://input');$d=json_decode((string)$raw,true);return is_array($d)?$d:[];}
    private function csrf():void{$expected=(string)($_SESSION['csrf']??'');$provided=(string)($_SERVER['HTTP_X_CSRF_TOKEN']??'');if($expected===''||$provided===''||!hash_equals($expected,$provided))throw new \RuntimeException('Invalid security token. Refresh DCP and retry.');}
    private function error(\Throwable $e):never{(new JsonResponse(['error'=>$e->getMessage()],$e instanceof \InvalidArgumentException?400:409))->send();}
    public function index():never{(new JsonResponse(['providers'=>$this->providers->list()]))->send();}
    public function catalog():never{$items=[];foreach($this->plugins->byType('provider') as $p)$items[]=['id'=>$p['id'],'name'=>$p['name'],'default_base_url'=>$p['default_base_url']??'','default_model'=>$p['default_model']??'','requires_api_key'=>(bool)($p['requires_api_key']??true),'model_discovery'=>$p['model_discovery']??'live'];(new JsonResponse(['providers'=>$items]))->send();}
    public function save():never{try{$this->csrf();$p=$this->providers->save($this->data());$this->audit->record('provider.saved',['id'=>$p['id'],'name'=>$p['name']]);(new JsonResponse(['ok'=>true,'provider'=>$p]))->send();}catch(\Throwable $e){$this->error($e);}}
    public function delete(string $id):never{try{$this->csrf();$this->providers->delete($id);$this->audit->record('provider.deleted',['id'=>$id]);(new JsonResponse(['ok'=>true]))->send();}catch(\Throwable $e){$this->error($e);}}
    public function models():never{try{$this->csrf();$d=$this->data();$id=(string)($d['id']??'');$provider=$this->providers->get($id);$models=$this->chat->models($id);(new JsonResponse(['models'=>$models]))->send();}catch(\Throwable $e){$this->error($e);}}
    public function test():never{try{$this->csrf();$id=(string)($this->data()['id']??'');$models=$this->chat->models($id);(new JsonResponse(['ok'=>true,'models'=>$models]))->send();}catch(\Throwable $e){$this->error($e);}}
}
