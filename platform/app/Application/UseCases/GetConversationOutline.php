<?php
declare(strict_types=1);
namespace Dcp\Application\UseCases;
use Dcp\Services\ConversationMemoryService;
final class GetConversationOutline
{
    public function __construct(private ConversationMemoryService $memory){}
    public function execute(string $sessionId):array{return $this->memory->outline($sessionId);}
}
