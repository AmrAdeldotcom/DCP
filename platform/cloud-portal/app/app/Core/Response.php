<?php
declare(strict_types=1);
namespace DCP\Core;

final class Response
{
    public static function redirect(string $path, int $status = 303): never
    {
        header('Location: ' . $path, true, $status); exit;
    }
    public static function json(array $data, int $status = 200): never
    {
        http_response_code($status); header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); exit;
    }
    public static function notFound(): never
    {
        http_response_code(404); echo 'Not found'; exit;
    }
}
