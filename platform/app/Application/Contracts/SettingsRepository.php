<?php
declare(strict_types=1);
namespace Dcp\Application\Contracts;
interface SettingsRepository
{
    public function get(string $key,string $default=''):string;
    public function putMany(array $values):void;
}
