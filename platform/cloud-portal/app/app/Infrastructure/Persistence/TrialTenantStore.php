<?php
declare(strict_types=1);

namespace DCP\Infrastructure\Persistence;

use PDO;
use RuntimeException;

/**
 * Isolated anonymous-trial tenant store.
 * Trial identity is a high-entropy opaque key; only its SHA-256 digest is used on disk.
 * The device cap is supplied by deployment configuration and is never guessed here.
 */
final class TrialTenantStore
{
    private PDO $pdo;
    private string $trialHash;

    public function __construct(string $privateRoot, string $trialIdentity, private int $maxDevices)
    {
        if ($trialIdentity === '' || strlen($trialIdentity) < 32 || strlen($trialIdentity) > 512) {
            throw new RuntimeException('Invalid trial identity.');
        }
        if ($maxDevices < 1 || $maxDevices > 1000) {
            throw new RuntimeException('Trial device limit is not configured safely.');
        }
        $this->trialHash = hash('sha256', $trialIdentity);
        $root = rtrim($privateRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'trials';
        if (!is_dir($root) && !@mkdir($root, 0700, true) && !is_dir($root)) {
            throw new RuntimeException('Trial storage is unavailable.');
        }
        @chmod($root, 0700);
        $directory = $root . DIRECTORY_SEPARATOR . $this->trialHash;
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Trial storage is unavailable.');
        }
        @chmod($directory, 0700);
        $path = $directory . DIRECTORY_SEPARATOR . 'trial.sqlite';
        $mask = umask(0077);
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
            $this->pdo->exec('CREATE TABLE IF NOT EXISTS trial_devices (
                device_id TEXT PRIMARY KEY,
                created_at TEXT NOT NULL
            )');
            $this->pdo->exec('CREATE TABLE IF NOT EXISTS usage_monthly (
                device_id TEXT NOT NULL,
                month TEXT NOT NULL,
                request_count INTEGER NOT NULL DEFAULT 0,
                updated_at TEXT NOT NULL,
                PRIMARY KEY(device_id,month),
                FOREIGN KEY(device_id) REFERENCES trial_devices(device_id) ON DELETE CASCADE
            )');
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
            $this->pdo->exec('CREATE TABLE IF NOT EXISTS store_meta (
                meta_key TEXT PRIMARY KEY,
                meta_value TEXT NOT NULL
            )');
            $this->pdo->prepare('INSERT OR IGNORE INTO store_meta(meta_key,meta_value) VALUES(?,?)')
                ->execute(['trial_hash', $this->trialHash]);
        } finally {
            umask($mask);
        }
        @chmod($path, 0600);
        @chmod($path . '-wal', 0600);
        @chmod($path . '-shm', 0600);
    }

    public function registerDevice(string $deviceId): bool
    {
        if (!preg_match('/^[a-f0-9-]{36}$/i', $deviceId)) {
            throw new RuntimeException('Invalid trial device ID.');
        }
        $this->pdo->exec('BEGIN IMMEDIATE');
        try {
            if ($this->isPromoted()) { $this->pdo->exec('ROLLBACK'); return false; }
            $exists = $this->pdo->prepare('SELECT 1 FROM trial_devices WHERE device_id=?');
            $exists->execute([$deviceId]);
            if ($exists->fetchColumn()) {
                $this->pdo->exec('COMMIT');
                return true;
            }
            $count = (int)$this->pdo->query('SELECT COUNT(*) FROM trial_devices')->fetchColumn();
            if ($count >= $this->maxDevices) {
                $this->pdo->exec('ROLLBACK');
                return false;
            }
            $this->pdo->prepare('INSERT INTO trial_devices(device_id,created_at) VALUES(?,?)')
                ->execute([$deviceId, gmdate('Y-m-d\TH:i:s\Z')]);
            $this->pdo->exec('COMMIT');
            return true;
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }

    public function upsertUsage(string $deviceId, string $month, int $requests): void
    {
        if ($this->isPromoted()) throw new RuntimeException('Trial tenant has been promoted.');
        if (!preg_match('/^[a-f0-9-]{36}$/i', $deviceId) ||
            !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) || $requests < 0 || $requests > 2000000000) {
            throw new RuntimeException('Invalid trial usage snapshot.');
        }
        $this->assertDevice($deviceId);
        $this->pdo->prepare('INSERT INTO usage_monthly(device_id,month,request_count,updated_at) VALUES(?,?,?,?)
            ON CONFLICT(device_id,month) DO UPDATE SET
            request_count=MAX(usage_monthly.request_count,excluded.request_count),
            updated_at=CASE WHEN excluded.request_count>usage_monthly.request_count THEN excluded.updated_at ELSE usage_monthly.updated_at END')
            ->execute([$deviceId, $month, $requests, gmdate('Y-m-d\TH:i:s\Z')]);
    }

    public function recordOperation(?string $deviceId, string $code, string $source, int $status, int $duration, string $requestId): void
    {
        if ($this->isPromoted()) throw new RuntimeException('Trial tenant has been promoted.');
        if ($deviceId !== null) $this->assertDevice($deviceId);
        if ($requestId === '' || strlen($requestId) > 100) return;
        $allowed = ['web','device_api','mcp','agent_portal','system'];
        if (!in_array($source, $allowed, true)) $source = 'system';
        $this->pdo->prepare('INSERT OR IGNORE INTO operations(device_id,operation_code,source,status,duration_ms,request_id,created_at) VALUES(?,?,?,?,?,?,?)')
            ->execute([$deviceId, substr($code,0,120), $source, max(0,$status), max(0,min(120000,$duration)), $requestId, gmdate('Y-m-d\TH:i:s\Z')]);
    }

    public function exportForPromotion(): array
    {
        $promoted = $this->pdo->query("SELECT meta_value FROM store_meta WHERE meta_key='promoted_to_account'")->fetchColumn();
        if (is_string($promoted) && $promoted !== '') {
            return ['trial_hash'=>$this->trialHash,'promoted_to_account'=>(int)$promoted,'device_ids'=>[],'usage'=>[],'operations'=>[]];
        }
        return [
            'trial_hash' => $this->trialHash,
            'promoted_to_account' => null,
            'device_ids' => array_column($this->pdo->query('SELECT device_id FROM trial_devices ORDER BY created_at,device_id')->fetchAll(), 'device_id'),
            'usage' => $this->pdo->query('SELECT device_id,month,request_count,updated_at FROM usage_monthly')->fetchAll(),
            'operations' => $this->pdo->query('SELECT device_id,operation_code,source,status,duration_ms,request_id,created_at FROM operations ORDER BY id')->fetchAll(),
        ];
    }

    public function markPromoted(int $accountUserId): void
    {
        if ($accountUserId < 1) throw new RuntimeException('Invalid account owner.');
        $this->pdo->prepare('INSERT INTO store_meta(meta_key,meta_value) VALUES(?,?) ON CONFLICT(meta_key) DO UPDATE SET meta_value=excluded.meta_value')
            ->execute(['promoted_to_account', (string)$accountUserId]);
    }

    public function deviceCount(): int
    {
        return (int)$this->pdo->query('SELECT COUNT(*) FROM trial_devices')->fetchColumn();
    }

    private function isPromoted(): bool
    {
        $value = $this->pdo->query("SELECT meta_value FROM store_meta WHERE meta_key='promoted_to_account'")->fetchColumn();
        return is_string($value) && $value !== '';
    }

    private function assertDevice(string $deviceId): void
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM trial_devices WHERE device_id=?');
        $statement->execute([$deviceId]);
        if (!$statement->fetchColumn()) throw new RuntimeException('Device does not belong to this trial tenant.');
    }
}
