<?php
declare(strict_types=1);
namespace DCP\Infrastructure\Persistence;
use DCP\Core\Database;
final class UserRepository
{
    public function __construct(private Database $db) {}
    public function byEmail(string $email): ?array { return $this->db->one('SELECT id,email,password_hash,display_name,created_at,email_verified_at FROM users WHERE email=? LIMIT 1', [$email]); }
    public function byId(int $id): ?array { return $this->db->one('SELECT id,email,display_name,created_at FROM users WHERE id=? LIMIT 1', [$id]); }
    public function create(string $email, string $password, string $displayName): int
    {
        $this->db->execute('INSERT INTO users(email,password_hash,display_name) VALUES(?,?,?)', [$email, password_hash($password, PASSWORD_DEFAULT), $displayName]);
        return (int) $this->db->pdo()->lastInsertId();
    }
    public function updatePasswordHash(int $id, string $hash): void { $this->db->execute('UPDATE users SET password_hash=? WHERE id=?', [$hash,$id]); }
    public function role(int $userId): string
    {
        $row = $this->db->one('SELECT role FROM cloud_user_roles WHERE user_id=?', [$userId]);
        return (string) ($row['role'] ?? 'user');
    }
}
