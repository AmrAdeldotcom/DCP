<?php
declare(strict_types=1);
namespace Dcp\Application\Contracts;
interface MailRepository
{
    public function settings():array;
    public function saveSettings(array $values):void;
    public function cacheMessages(array $messages):void;
    public function notify(string $title,string $body,string $kind='info',string $entity=''):void;
}
