<?php
declare(strict_types=1);
namespace DCP\Core;

final class Helpers
{
    public static function e(mixed $value): string { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
    public static function locale(): string
    {
        $allowed = ['ar','de','en','es','fr','ja','nl','pt','zh'];
        $candidate = strtolower((string) ($_GET['lang'] ?? $_COOKIE['DCP_LANG'] ?? ($_SESSION['locale'] ?? 'en')));
        $locale = in_array($candidate, $allowed, true) ? $candidate : 'en';
        if (session_status() === PHP_SESSION_ACTIVE) $_SESSION['locale'] = $locale;
        return $locale;
    }
    public static function t(string $key): string
    {
        static $translations = null;
        if ($translations === null) { $localePath = dirname(__DIR__, 2) . '/locales/cloud.php'; if (!is_file($localePath)) $localePath = dirname(__DIR__) . '/locales/cloud.php'; $translations = require $localePath; $authPath = dirname(__DIR__, 2) . '/locales/auth.php'; if (!is_file($authPath)) $authPath = dirname(__DIR__) . '/locales/auth.php'; if (is_file($authPath)) $translations = array_replace_recursive($translations, require $authPath); }
        $locale = self::locale();
        return (string) ($translations[$locale][$key] ?? $translations['en'][$key] ?? $key);
    }
    public static function url(string $path = ''): string { return rtrim((string) getenv('APP_URL'), '/') . '/' . ltrim($path, '/'); }
    public static function requestId(): string
    {
        $b = random_bytes(16); $b[6] = chr((ord($b[6]) & 15) | 64); $b[8] = chr((ord($b[8]) & 63) | 128); $h = bin2hex($b);
        return substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20);
    }
}
