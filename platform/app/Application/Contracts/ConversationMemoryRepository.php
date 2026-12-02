<?php
declare(strict_types=1);
namespace Dcp\Application\Contracts;
interface ConversationMemoryRepository
{
    public function append(string $sessionId,string $messageId,string $role,string $content,string $createdAt): array;
    public function appendBatch(string $sessionId,array $messages): array;
    public function messages(string $sessionId,int $afterSequence=0,int $limit=50): array;
    public function outline(string $sessionId): array;
    public function chapter(string $sessionId,string $chapterId): array;
    public function delete(string $sessionId): bool;
    public function synchronizeDerived(string $sessionId): array;
    public function verifyReadBack(string $sessionId): array;
}
