<?php
declare(strict_types=1);
namespace Dcp\Application\Contracts;
interface ChatSessionRepository
{
    public function list(int $limit = 100): array;
    public function delete(string $id): bool;
    public function deleteAll(): int;
}
