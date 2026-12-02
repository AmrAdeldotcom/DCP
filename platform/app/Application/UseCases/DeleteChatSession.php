<?php
declare(strict_types=1);
namespace Dcp\Application\UseCases;
use Dcp\Application\Contracts\ChatSessionRepository;
final class DeleteChatSession
{
    public function __construct(private ChatSessionRepository $sessions) {}
    public function execute(string $id): bool { return $this->sessions->delete($id); }
}
