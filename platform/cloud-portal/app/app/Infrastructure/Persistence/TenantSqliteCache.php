<?php
declare(strict_types=1);

namespace DCP\Infrastructure\Persistence;

use PDO;
use RuntimeException;
use Throwable;

/**
 * Per-account SQLite runtime cache sharing the account database with durable usage and operations.
 * Canonical account/device identity remains in MySQL.
 */
final class TenantSqliteCache
{
    private PDO $pdo;

    public function __construct(string $privateRoot, string $tenantKey)
    {
        if ($tenantKey === '' || strlen($tenantKey) > 256) {
            throw new RuntimeException('Invalid tenant cache key.');
        }

        $root = rtrim($privateRoot, DIRECTORY_SEPARATOR);
        $tenants = $root . DIRECTORY_SEPARATOR . 'tenants';
        if (!is_dir($tenants) && !@mkdir($tenants, 0700, true) && !is_dir($tenants)) {
            throw new RuntimeException('Tenant storage is unavailable.');
        }
        @chmod($tenants, 0700);

        $directory = $tenants . DIRECTORY_SEPARATOR . hash('sha256', $tenantKey);
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Tenant storage is unavailable.');
        }
        @chmod($directory, 0700);

        $path = $directory . DIRECTORY_SEPARATOR . 'account.sqlite';
        $oldMask = umask(0077);
        try {
            $this->pdo = new PDO('sqlite:' . $path, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_TIMEOUT => 5,
            ]);
            $this->pdo->exec('PRAGMA busy_timeout=5000');
            $this->pdo->exec('PRAGMA journal_mode=WAL');
            $this->pdo->exec('PRAGMA synchronous=NORMAL');
            $this->pdo->exec('PRAGMA foreign_keys=ON');
            $this->pdo->exec('CREATE TABLE IF NOT EXISTS runtime_cache (
                cache_key TEXT PRIMARY KEY,
                value_json TEXT NOT NULL,
                expires_at INTEGER NOT NULL,
                updated_at INTEGER NOT NULL
            )');
            $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_runtime_cache_expiry ON runtime_cache(expires_at)');
        } finally {
            umask($oldMask);
        }

        @chmod($path, 0600);
        @chmod($path . '-wal', 0600);
        @chmod($path . '-shm', 0600);
    }

    public function get(string $key): ?array
    {
        $statement = $this->pdo->prepare('SELECT value_json FROM runtime_cache WHERE cache_key=? AND expires_at>?');
        $statement->execute([$key, time()]);
        $raw = $statement->fetchColumn();
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $value = json_decode($raw, true);
        return is_array($value) ? $value : null;
    }

    public function put(string $key, array $value, int $ttlSeconds): void
    {
        if ($key === '' || strlen($key) > 256 || $ttlSeconds < 1 || $ttlSeconds > 3600) {
            throw new RuntimeException('Invalid tenant cache entry.');
        }
        $json = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($json)) {
            throw new RuntimeException('Tenant cache value is not JSON encodable.');
        }

        $this->pdo->exec('BEGIN IMMEDIATE');
        try {
            $statement = $this->pdo->prepare(
                'INSERT INTO runtime_cache(cache_key,value_json,expires_at,updated_at) VALUES(?,?,?,?)
                 ON CONFLICT(cache_key) DO UPDATE SET value_json=excluded.value_json,expires_at=excluded.expires_at,updated_at=excluded.updated_at'
            );
            $statement->execute([$key, $json, time() + $ttlSeconds, time()]);
            $this->pdo->exec('DELETE FROM runtime_cache WHERE expires_at<= ' . time());
            $this->pdo->exec('COMMIT');
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    public function delete(string $key): void
    {
        $statement = $this->pdo->prepare('DELETE FROM runtime_cache WHERE cache_key=?');
        $statement->execute([$key]);
    }

    public function journalMode(): string
    {
        return (string) $this->pdo->query('PRAGMA journal_mode')->fetchColumn();
    }
}
