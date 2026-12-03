<?php
declare(strict_types=1);
namespace DCP\Infrastructure\Persistence;

use DCP\Core\Database;

final class DeviceRepository
{
    public function __construct(private Database $db) {}
    public function listForUser(int $userId): array
    {
        return $this->db->all("SELECT d.id,d.label,d.platform,d.created_at,d.last_seen_at,
          IF(d.last_seen_at>DATE_SUB(NOW(),INTERVAL 90 SECOND),1,0) AS online,
          (SELECT COUNT(*) FROM device_pairings p WHERE p.revoked_at IS NULL AND (p.owner_device=d.id OR p.peer_device=d.id)) AS connections,
          COALESCE(l.map_public,0) AS map_public,l.city_label,l.country_code
          FROM devices d LEFT JOIN cloud_device_locations l ON l.device_id=d.id
          WHERE d.user_id=? AND d.revoked_at IS NULL ORDER BY online DESC,d.label ASC", [$userId]);
    }
    public function revoke(int $userId, string $deviceId): bool
    {
        return $this->db->execute('UPDATE devices SET revoked_at=NOW() WHERE id=? AND user_id=? AND revoked_at IS NULL', [$deviceId,$userId]) === 1;
    }
    public function setMapVisibility(int $userId, string $deviceId, bool $enabled): bool
    {
        $owned = $this->db->one('SELECT id FROM devices WHERE id=? AND user_id=? AND revoked_at IS NULL', [$deviceId,$userId]);
        if (!$owned) return false;
        $this->db->execute('INSERT INTO cloud_device_locations(device_id,map_public,consent_at) VALUES(?,?,IF(?,NOW(),NULL)) ON DUPLICATE KEY UPDATE map_public=VALUES(map_public),consent_at=IF(VALUES(map_public)=1,COALESCE(consent_at,NOW()),NULL)', [$deviceId,(int)$enabled,(int)$enabled]);
        return true;
    }
    public function publicMapMarkers(): array
    {
        $setting=$this->db->one("SELECT setting_value FROM cloud_site_settings WHERE setting_key='map_public_enabled'");
        if (($setting['setting_value'] ?? '1') !== '1') return [];
        return $this->db->all("SELECT ROUND(l.latitude,1) AS lat,ROUND(l.longitude,1) AS lon,COUNT(*) AS count
          FROM cloud_device_locations l JOIN devices d ON d.id=l.device_id
          WHERE l.map_public=1 AND l.latitude IS NOT NULL AND l.longitude IS NOT NULL
            AND d.revoked_at IS NULL AND d.last_seen_at>DATE_SUB(NOW(),INTERVAL 90 SECOND)
          GROUP BY ROUND(l.latitude,1),ROUND(l.longitude,1) LIMIT 120");
    }
    public function revokePairing(int $userId, int $pairingId): bool
    {
        return $this->db->execute('UPDATE device_pairings p JOIN devices a ON a.id=p.owner_device JOIN devices b ON b.id=p.peer_device SET p.revoked_at=NOW() WHERE p.id=? AND p.revoked_at IS NULL AND (a.user_id=? OR b.user_id=?)',[$pairingId,$userId,$userId])===1;
    }
    public function pendingRequests(int $userId): array
    {
        $connections=$this->db->all("SELECT r.id,'connection' AS request_type,r.status,r.created_at,r.expires_at,a.label AS source_label,b.label AS target_label FROM connection_requests r JOIN devices a ON a.id=r.source_device JOIN devices b ON b.id=r.target_device WHERE r.status='pending' AND r.expires_at>NOW() AND (a.user_id=? OR b.user_id=?) ORDER BY r.created_at DESC LIMIT 50",[$userId,$userId]);
        $pairings=$this->db->all("SELECT r.id,'pairing' AS request_type,r.status,r.created_at,r.expires_at,a.label AS source_label,b.label AS target_label FROM pairing_requests r JOIN devices a ON a.id=r.requester_device JOIN devices b ON b.id=r.owner_device WHERE r.status='pending' AND r.expires_at>NOW() AND (a.user_id=? OR b.user_id=?) ORDER BY r.created_at DESC LIMIT 50",[$userId,$userId]);
        return array_merge($connections,$pairings);
    }
    public function connectionSummary(int $userId): array
    {
        return $this->db->all("SELECT p.id,p.owner_device,p.peer_device,p.scopes,p.created_at,
          a.label AS owner_label,b.label AS peer_label
          FROM device_pairings p JOIN devices a ON a.id=p.owner_device JOIN devices b ON b.id=p.peer_device
          WHERE p.revoked_at IS NULL AND a.revoked_at IS NULL AND b.revoked_at IS NULL
            AND (a.user_id=? OR b.user_id=?) ORDER BY p.created_at DESC LIMIT 100", [$userId,$userId]);
    }
}
