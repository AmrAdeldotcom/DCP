<?php
declare(strict_types=1);
namespace Dcp\Application\UseCases;
use InvalidArgumentException;
use DcpResourceChatClient;
final class CompareAiModels
{
    public function __construct(private DcpResourceChatClient $chat){}
    public function execute(string $providerA,string $modelA,string $providerB,string $modelB,string $prompt):array
    {
        $providerA=trim($providerA);$providerB=trim($providerB);$modelA=trim($modelA);$modelB=trim($modelB);$prompt=trim($prompt);
        if($providerA===''||$providerB===''||$modelA===''||$modelB===''||$prompt==='')throw new InvalidArgumentException('Choose a provider and model for both sides and enter a comparison prompt.');
        if($providerA===$providerB&&$modelA===$modelB)throw new InvalidArgumentException('Choose two different provider/model combinations.');
        if(mb_strlen($prompt)>2000)throw new InvalidArgumentException('Comparison prompt must be 2,000 characters or fewer.');
        $run=function(string $provider,string $model,string $side)use($prompt):array{$start=hrtime(true);$answer=$this->chat->send($provider,$model,$prompt,[]);$elapsed=(int)round((hrtime(true)-$start)/1000000);return ['side'=>$side,'provider_id'=>$provider,'model'=>$model,'elapsed_ms'=>$elapsed,'answer'=>$answer,'characters'=>mb_strlen($answer)];};
        $a=$run($providerA,$modelA,'A');$b=$run($providerB,$modelB,'B');
        return ['provider_a'=>$providerA,'provider_b'=>$providerB,'prompt'=>$prompt,'execution_order'=>[$providerA.':'.$modelA,$providerB.':'.$modelB],'results'=>[$a,$b],'note'=>'Sequential comparison; each side uses its selected provider and model. Latency depends on warm-up, network, load and hardware; this is an observed run, not a benchmark guarantee.'];
    }
}
