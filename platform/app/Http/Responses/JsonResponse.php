<?php
declare(strict_types=1);

namespace Dcp\Http\Responses;

final class JsonResponse
{
    public function __construct(private array $payload, private int $status = 200) {}

    public function send(): never
    {
        http_response_code($this->status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($this->payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        exit;
    }
}
