<?php
declare(strict_types=1);

namespace Dcp\Infrastructure\Persistence\SQLite;

use Dcp\Application\Contracts\HealthRepository;
use PDO;

final class SqliteHealthRepository implements HealthRepository
{
    public function __construct(private PDO $db) {}

    public function check(): array
    {
        $value = $this->db->query('SELECT 1')->fetchColumn();
        if ((int)$value !== 1) throw new \RuntimeException('SQLite readiness query returned an unexpected result.');
        return ['database' => 'ok'];
    }
}
