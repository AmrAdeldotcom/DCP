<?php
declare(strict_types=1);
namespace Dcp\Application\UseCases;
use Dcp\Application\Contracts\ChatSessionRepository;
final class ListChatSessions
{
    public function __construct(private ChatSessionRepository $sessions) {}
    public function execute(int $limit=100): array { return $this->sessions->list($limit); }
}
