<?php
declare(strict_types=1);

namespace Dcp\Http\Controllers;

use Dcp\Application\UseCases\CheckApplicationHealth;
use Dcp\Http\Responses\JsonResponse;

final class HealthController
{
    public function __construct(
        private CheckApplicationHealth $checkHealth,
        private array $config
    ) {}

    public function ready(): never
    {
        $result = $this->checkHealth->execute();
        $result['service'] = 'DCP Local API';
        $result['version'] = (string)($this->config['version'] ?? 'unknown');
        (new JsonResponse($result))->send();
    }
}
