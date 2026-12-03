<?php
declare(strict_types=1);
namespace DCP\Core;

final class Session
{
    public static function userId(): ?int
    {
        $id = $_SESSION['user_id'] ?? null;
        return is_numeric($id) && (int) $id > 0 ? (int) $id : null;
    }
    public static function login(int $userId): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) return;
        session_regenerate_id(true);
        $_SESSION['user_id'] = $userId;
        $_SESSION['authenticated_at'] = time();
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    public static function logout(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) return;
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', ['expires' => time() - 42000, 'path' => $p['path'] ?: '/', 'domain' => $p['domain'], 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
        }
        session_destroy();
    }
    public static function csrf(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) return '';
        if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
        return (string) $_SESSION['csrf'];
    }
    public static function verifyCsrf(?string $token): bool
    {
        $expected = $_SESSION['csrf'] ?? '';
        return is_string($token) && is_string($expected) && $expected !== '' && hash_equals($expected, $token);
    }
}
