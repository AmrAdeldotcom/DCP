<?php
declare(strict_types=1);
namespace Dcp\Application\Contracts;
interface AuditRepository { public function record(string $event,array $details):void; }
