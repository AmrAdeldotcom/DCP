<?php
declare(strict_types=1);
namespace Dcp\Application\UseCases;
use Dcp\Application\Contracts\ChatSessionRepository;
final class DeleteAllChatSessions
{
    public function __construct(private ChatSessionRepository $sessions) {}
    public function execute(): int { return $this->sessions->deleteAll(); }
}
