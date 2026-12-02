<?php
declare(strict_types=1);

use Dcp\Http\Controllers\HealthController;
use Dcp\Http\Routing\Router;

return static function (Router $router, HealthController $health): void {
    $router->get('/api/v1/health/ready', [$health, 'ready']);
    $router->get('/api/health/ready', [$health, 'ready']);
};
