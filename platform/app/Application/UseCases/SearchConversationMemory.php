<?php
declare(strict_types=1);
namespace Dcp\Application\UseCases;
use Dcp\Services\ConversationMemoryService;
final class SearchConversationMemory
{
    public function __construct(private ConversationMemoryService $memory){}
    public function execute(string $query,int $limit=20):array{return $this->memory->search($query,$limit);}
}
