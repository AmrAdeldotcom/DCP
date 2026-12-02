<?php
declare(strict_types=1);
namespace Dcp\Application\Contracts;
interface ProviderRepository
{
    public function all(): array;
    public function find(string $id): ?array;
    public function findEnabled(string $id): ?array;
    public function findLocalLlama(string $baseUrl,string $model): ?array;
    public function insert(array $data): void;
    public function update(string $id,array $data): void;
    public function delete(string $id): void;
}
