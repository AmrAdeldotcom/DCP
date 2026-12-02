<?php
declare(strict_types=1);

namespace Dcp\Application\Contracts;

interface HealthRepository
{
    /** @return array{database:string} */
    public function check(): array;
}
