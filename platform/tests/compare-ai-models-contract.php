<?php
declare(strict_types=1);
require_once __DIR__.'/../bootstrap/autoload.php';
require_once __DIR__.'/../app/Services/DcpResourceChatClient.php';
use Dcp\Application\UseCases\CompareAiModels;
$fake=new class implements DcpResourceChatClient {
    public array $calls=[];
    public function send(string $providerId,string $model,string $message,array $history=[]):string{$this->calls[]=[$providerId,$model,$message];return 'reply-'.$providerId.'-'.$model;}
};
$compare=new CompareAiModels($fake);
$result=$compare->execute('llama-local','gemma3:1b','ollama','DiGEMA-7B','Answer in Arabic');
if(count($fake->calls)!==2||$fake->calls[0][0]!=='llama-local'||$fake->calls[1][0]!=='ollama')throw new RuntimeException('FAIL: comparison must call each selected provider independently');
if(($result['results'][0]['model']??'')!=='gemma3:1b'||($result['results'][1]['model']??'')!=='DiGEMA-7B')throw new RuntimeException('FAIL: comparison result must preserve both model selections');
$blocked=false;try{$compare->execute('ollama','same','ollama','same','prompt');}catch(InvalidArgumentException){$blocked=true;}
if(!$blocked)throw new RuntimeException('FAIL: comparison refuses the same provider/model twice');
echo "PASS: model comparison independently calls Provider A and Provider B with their selected models".PHP_EOL;
