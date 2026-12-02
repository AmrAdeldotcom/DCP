<?php
declare(strict_types=1);
namespace Dcp\Http\Controllers;
use Dcp\Application\UseCases\AskFloorplanQuestion;
use Dcp\Application\UseCases\RunDiagnostics;
use Dcp\Application\UseCases\CompareAiModels;
use Dcp\Http\Responses\JsonResponse;
final class DiagnosticsController
{
    public function __construct(private AskFloorplanQuestion $askFloorplan,private RunDiagnostics $runDiagnostics,private CompareAiModels $compareModels){}
    private function data():array{$d=json_decode((string)file_get_contents('php://input'),true);return is_array($d)?$d:[];}
    private function csrf():void{$expected=(string)($_SESSION['csrf']??'');$provided=(string)($_SERVER['HTTP_X_CSRF_TOKEN']??'');if($expected===''||$provided===''||!hash_equals($expected,$provided))throw new \RuntimeException('Invalid security token. Refresh DCP and retry.');}
    public function summary():never
    {
        try{(new JsonResponse($this->runDiagnostics->execute()))->send();}
        catch(\Throwable $e){(new JsonResponse(['error'=>$e->getMessage()],500))->send();}
    }
    public function floorplanMap():never
    {
        try{$path=dirname(__DIR__,3).'/public/assets/dcp-floorplan-mini.json';if(!is_file($path)||is_link($path))throw new \RuntimeException('The generated DCP floorplan asset is missing or unsafe.');$map=json_decode((string)file_get_contents($path),true,512,JSON_THROW_ON_ERROR);if(!is_array($map)||!is_array($map['nodes']??null))throw new \RuntimeException('The generated DCP floorplan asset is invalid.');(new JsonResponse($map))->send();}
        catch(\Throwable $e){(new JsonResponse(['error'=>$e->getMessage()],500))->send();}
    }
    public function compareModels():never
    {
        try{$this->csrf();$d=$this->data();$providerA=(string)($d['provider_a']??$d['provider_id']??'');$providerB=(string)($d['provider_b']??$providerA);$result=$this->compareModels->execute($providerA,(string)($d['model_a']??''),$providerB,(string)($d['model_b']??''),(string)($d['prompt']??''));(new JsonResponse(['ok'=>true]+$result))->send();}
        catch(\InvalidArgumentException $e){(new JsonResponse(['error'=>$e->getMessage()],400))->send();}
        catch(\Throwable $e){(new JsonResponse(['error'=>$e->getMessage()],409))->send();}
    }
    public function askFloorplan():never
    {
        try{$this->csrf();$d=$this->data();$result=$this->askFloorplan->execute((string)($d['provider_id']??''),(string)($d['model']??''),(string)($d['question']??''),(bool)($d['include_memory']??false));(new JsonResponse(['ok'=>true]+$result))->send();}
        catch(\InvalidArgumentException $e){(new JsonResponse(['error'=>$e->getMessage()],400))->send();}
        catch(\Throwable $e){(new JsonResponse(['error'=>$e->getMessage()],409))->send();}
    }
}
