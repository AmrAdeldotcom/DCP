<?php
declare(strict_types=1);
namespace DCP\Core;

use PDO;

final class Database
{
    public function __construct(private PDO $pdo) {}
    public function pdo(): PDO { return $this->pdo; }
    public function one(string $sql, array $params = []): ?array
    {
        $q = $this->pdo->prepare($sql); $q->execute($params); $row = $q->fetch();
        return is_array($row) ? $row : null;
    }
    public function all(string $sql, array $params = []): array
    {
        $q = $this->pdo->prepare($sql); $q->execute($params); return $q->fetchAll();
    }
    public function execute(string $sql, array $params = []): int
    {
        $q = $this->pdo->prepare($sql); $q->execute($params); return $q->rowCount();
    }
}
