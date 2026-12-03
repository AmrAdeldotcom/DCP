<?php
declare(strict_types=1);
namespace DCP\Infrastructure\Persistence;

use DCP\Core\Database;

final class OperationRepository
{
    public function __construct(private Database $db, private string $privateRoot) {}
    public function summary(int $userId): array
    {
        $linked = $this->db->all('SELECT id FROM devices WHERE user_id=? AND revoked_at IS NULL', [$userId]);
        $deviceIds = array_values(array_filter(array_map(static fn($row) => (string)($row['id'] ?? ''), $linked)));
        $store = new TenantAccountStore($this->privateRoot, 'account:' . $userId);
        if (!$store->legacyUsageImported()) {
            try {
                $legacy = $this->db->all("SELECT u.device_id,u.month,u.request_count,u.updated_at
                    FROM cloud_device_usage_monthly u JOIN devices d ON d.id=u.device_id
                    WHERE d.user_id=? AND d.revoked_at IS NULL", [$userId]);
                $store->importLegacyUsage($legacy);
            } catch (\Throwable $error) {
                error_log('[DCP legacy usage import] ' . $error::class);
            }
        }
        $usage = $store->usageSummary(gmdate('Y-m'), $deviceIds);
        return [
            'total' => (int)$usage['total'] + $store->portalActionsThisMonth(),
            'devices' => (int)$usage['devices'],
            'last_sync' => $usage['last_sync'],
            'portal_actions_today' => $store->portalActionsToday(),
        ];
    }
    public function recent(int $userId, int $limit = 50): array
    {
        $limit = max(1,min(100,$limit));
        return (new TenantAccountStore($this->privateRoot, 'account:' . $userId))->recentOperations($limit);
    }
    public function record(?int $userId, ?string $deviceId, string $code, string $source, int $status, int $duration, string $requestId): void
    {
        if ($userId === null) return;
        (new TenantAccountStore($this->privateRoot, 'account:' . $userId))->recordOperation($deviceId,$code,$source,$status,$duration,$requestId);
    }
}
