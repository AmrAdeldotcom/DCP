<?php
declare(strict_types=1);

namespace Dcp\Application\UseCases;

use Dcp\Application\Contracts\HealthRepository;

final class CheckApplicationHealth
{
    public function __construct(private HealthRepository $health) {}

    /** @return array{ok:bool,readiness:array{php:string,database:string}} */
    public function execute(): array
    {
        $storage = $this->health->check();
        return [
            'ok' => true,
            'readiness' => [
                'php' => 'ok',
                'database' => $storage['database'],
            ],
        ];
    }
}
