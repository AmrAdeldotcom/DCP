<?php
declare(strict_types=1);

namespace DCP\Infrastructure\Persistence;

use PDO;
use RuntimeException;
use Throwable;

/**
 * Durable per-account operational store.
 * MySQL remains the identity/credential/pairing control plane; account usage
 * snapshots and portal operation history live in this account's private SQLite file.
 */
final class TenantAccountStore
{
    private PDO $pdo;

    public function __construct(string $privateRoot, string $tenantKey)
    {
        if ($tenantKey === '' || strlen($tenantKey) > 256) {
            throw new RuntimeException('Invalid tenant key.');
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
            $this->pdo->exec('CREATE TABLE IF NOT EXISTS usage_monthly (
                device_id TEXT NOT NULL,
                month TEXT NOT NULL,
                request_count INTEGER NOT NULL DEFAULT 0,
                updated_at TEXT NOT NULL,
                PRIMARY KEY(device_id, month)
            )');
            $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_usage_month ON usage_monthly(month)');
            $this->pdo->exec('CREATE TABLE IF NOT EXISTS operations (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                device_id TEXT NULL,
                operation_code TEXT NOT NULL,
                source TEXT NOT NULL,
                status INTEGER NOT NULL DEFAULT 0,
                duration_ms INTEGER NOT NULL DEFAULT 0,
                request_id TEXT NOT NULL UNIQUE,
                created_at TEXT NOT NULL
            )');
            $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_operations_created ON operations(created_at)');
            $this->pdo->exec('CREATE TABLE IF NOT EXISTS store_meta (
                meta_key TEXT PRIMARY KEY,
                meta_value TEXT NOT NULL
            )');
        } finally {
            umask($oldMask);
        }
        @chmod($path, 0600);
        @chmod($path . '-wal', 0600);
        @chmod($path . '-shm', 0600);
    }

    /** Import one anonymous trial snapshot exactly once into this account tenant. */
    public function importTrialSnapshot(array $snapshot): void
    {
        $trialHash = (string)($snapshot['trial_hash'] ?? '');
        if (!preg_match('/^[a-f0-9]{64}$/', $trialHash)) {
            throw new RuntimeException('Invalid trial snapshot identity.');
        }
        $this->pdo->exec('BEGIN IMMEDIATE');
        try {
            $marker = $this->pdo->prepare('SELECT meta_value FROM store_meta WHERE meta_key=?');
            $marker->execute(['trial_import:' . $trialHash]);
            if ($marker->fetchColumn()) {
                $this->pdo->exec('COMMIT');
                return;
            }
            foreach (($snapshot['usage'] ?? []) as $row) {
                if (!is_array($row)) continue;
                $device = (string)($row['device_id'] ?? '');
                $month = (string)($row['month'] ?? '');
                if (!preg_match('/^[a-f0-9-]{36}$/i', $device) || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) continue;
                $statement = $this->pdo->prepare(
                    'INSERT INTO usage_monthly(device_id,month,request_count,updated_at) VALUES(?,?,?,?)
                     ON CONFLICT(device_id,month) DO UPDATE SET
                     request_count=MAX(usage_monthly.request_count,excluded.request_count),
                     updated_at=MAX(usage_monthly.updated_at,excluded.updated_at)'
                );
                $statement->execute([$device, $month, max(0, min(2000000000, (int)($row['request_count'] ?? 0))), (string)($row['updated_at'] ?? gmdate('Y-m-d\TH:i:s\Z'))]);
            }
            foreach (($snapshot['operations'] ?? []) as $row) {
                if (!is_array($row)) continue;
                $requestId = (string)($row['request_id'] ?? '');
                if ($requestId === '' || strlen($requestId) > 100) continue;
                $statement = $this->pdo->prepare('INSERT OR IGNORE INTO operations(device_id,operation_code,source,status,duration_ms,request_id,created_at) VALUES(?,?,?,?,?,?,?)');
                $statement->execute([$row['device_id'] ?? null, substr((string)($row['operation_code'] ?? ''), 0, 120), (string)($row['source'] ?? 'system'), max(0, (int)($row['status'] ?? 0)), max(0, min(120000, (int)($row['duration_ms'] ?? 0))), $requestId, (string)($row['created_at'] ?? gmdate('Y-m-d\TH:i:s\Z'))]);
            }
            $this->pdo->prepare('INSERT INTO store_meta(meta_key,meta_value) VALUES(?,?)')->execute(['trial_import:' . $trialHash, gmdate('c')]);
            $this->pdo->exec('COMMIT');
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }

    public function upsertUsage(string $deviceId, string $month, int $requests): void
    {
        if (!preg_match('/^[a-f0-9-]{36}$/i', $deviceId) ||
            !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) ||
            $requests < 0 || $requests > 2000000000) {
            throw new RuntimeException('Invalid usage snapshot.');
        }
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $statement = $this->pdo->prepare(
            'INSERT INTO usage_monthly(device_id,month,request_count,updated_at) VALUES(?,?,?,?)
             ON CONFLICT(device_id,month) DO UPDATE SET
             updated_at=CASE WHEN excluded.request_count>usage_monthly.request_count THEN excluded.updated_at ELSE usage_monthly.updated_at END,
             request_count=MAX(usage_monthly.request_count,excluded.request_count)'
        );
        $statement->execute([$deviceId, $month, $requests, $now]);
    }

    public function importLegacyUsage(array $rows): void
    {
        $this->pdo->exec('BEGIN IMMEDIATE');
        try {
            foreach ($rows as $row) {
                if (!is_array($row)) continue;
                $device = (string)($row['device_id'] ?? '');
                $month = (string)($row['month'] ?? '');
                $count = (int)($row['request_count'] ?? 0);
                if (!preg_match('/^[a-f0-9-]{36}$/i', $device) || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) continue;
                $statement = $this->pdo->prepare(
                    'INSERT INTO usage_monthly(device_id,month,request_count,updated_at) VALUES(?,?,?,?)
                     ON CONFLICT(device_id,month) DO UPDATE SET
                     request_count=MAX(usage_monthly.request_count,excluded.request_count),
                     updated_at=MAX(usage_monthly.updated_at,excluded.updated_at)'
                );
                $statement->execute([$device, $month, max(0, min(2000000000, $count)), (string)($row['updated_at'] ?? gmdate('Y-m-d\TH:i:s\Z'))]);
            }
            $this->pdo->prepare('INSERT INTO store_meta(meta_key,meta_value) VALUES(?,?) ON CONFLICT(meta_key) DO UPDATE SET meta_value=excluded.meta_value')
                ->execute(['legacy_usage_imported', gmdate('c')]);
            $this->pdo->exec('COMMIT');
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }

    public function legacyUsageImported(): bool
    {
        $value = $this->pdo->query("SELECT meta_value FROM store_meta WHERE meta_key='legacy_usage_imported'")->fetchColumn();
        return is_string($value) && $value !== '';
    }

    public function usageSummary(string $month, array $linkedDeviceIds): array
    {
        $ids = array_values(array_unique(array_filter($linkedDeviceIds, static fn($id) => is_string($id) && preg_match('/^[a-f0-9-]{36}$/i', $id))));
        if (!$ids) return ['total'=>0,'devices'=>0,'last_sync'=>null];
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $statement = $this->pdo->prepare("SELECT COALESCE(SUM(request_count),0) total,COUNT(DISTINCT device_id) devices,MAX(updated_at) last_sync FROM usage_monthly WHERE month=? AND device_id IN ($placeholders)");
        $statement->execute(array_merge([$month], $ids));
        $row = $statement->fetch() ?: [];
        return ['total'=>(int)($row['total']??0),'devices'=>(int)($row['devices']??0),'last_sync'=>$row['last_sync']??null];
    }

    public function recordOperation(?string $deviceId, string $code, string $source, int $status, int $duration, string $requestId): void
    {
        $allowed = ['web','device_api','mcp','agent_portal','system'];
        if (!in_array($source, $allowed, true)) $source = 'system';
        if ($requestId === '' || strlen($requestId) > 100) return;
        $statement = $this->pdo->prepare('INSERT OR IGNORE INTO operations(device_id,operation_code,source,status,duration_ms,request_id,created_at) VALUES(?,?,?,?,?,?,?)');
        $statement->execute([$deviceId,substr($code,0,120),$source,max(0,$status),max(0,min(120000,$duration)),$requestId,gmdate('Y-m-d\TH:i:s\Z')]);
    }

    public function portalActionsToday(): int
    {
        return (int)$this->pdo->query("SELECT COUNT(*) FROM operations WHERE source='web' AND substr(created_at,1,10)='" . gmdate('Y-m-d') . "'")->fetchColumn();
    }

    public function portalActionsThisMonth(): int
    {
        return (int)$this->pdo->query("SELECT COUNT(*) FROM operations WHERE source='web' AND substr(created_at,1,7)='" . gmdate('Y-m') . "'")->fetchColumn();
    }

    public function recentOperations(int $limit = 50): array
    {
        $limit = max(1, min(100, $limit));
        return $this->pdo->query('SELECT operation_code,source,status,duration_ms,created_at FROM operations ORDER BY id DESC LIMIT ' . $limit)->fetchAll();
    }
}
