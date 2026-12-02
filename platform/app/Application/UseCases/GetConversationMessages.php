<?php
declare(strict_types=1);
namespace Dcp\Application\UseCases;
use Dcp\Services\ConversationMemoryService;
final class GetConversationMessages
{
    public function __construct(private ConversationMemoryService $memory){}
    public function execute(string $sessionId,int $after=0,int $limit=50):array{return $this->memory->messages($sessionId,$after,$limit);}
}
