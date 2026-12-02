<?php
declare(strict_types=1);
namespace Dcp\Application\UseCases;
use Dcp\Services\ConversationMemoryService;
final class GetConversationChapter
{
    public function __construct(private ConversationMemoryService $memory){}
    public function execute(string $sessionId,string $chapterId):array{return $this->memory->chapter($sessionId,$chapterId);}
}
