<?php
declare(strict_types=1);
namespace Dcp\Http\Controllers;
use Dcp\Http\Responses\JsonResponse;
use TerminalService;
final class TerminalExecutionController
{
    public function __construct(private TerminalService $terminal){}
    public function execute():never
    {
        try{$expected=(string)($_SESSION['csrf']??'');$provided=(string)($_SERVER['HTTP_X_CSRF_TOKEN']??'');if($expected===''||$provided===''||!hash_equals($expected,$provided))throw new \RuntimeException('Invalid security token.');
            $d=json_decode((string)file_get_contents('php://input'),true);if(!is_array($d))throw new \InvalidArgumentException('Invalid terminal request.');
            $command=trim((string)($d['command']??''));if($command===''||strlen($command)>12000)throw new \InvalidArgumentException('Command must contain 1–12,000 bytes.');
            $result=$this->terminal->execute($command,isset($d['cwd'])?(string)$d['cwd']:null,(int)($d['timeout_seconds']??120),(string)($d['shell']??'default'));
            (new JsonResponse(['ok'=>($result['exit_code']??1)===0]+$result))->send();
        }catch(\InvalidArgumentException $e){(new JsonResponse(['error'=>$e->getMessage()],400))->send();}
        catch(\Throwable $e){(new JsonResponse(['error'=>$e->getMessage()],409))->send();}
    }
}
