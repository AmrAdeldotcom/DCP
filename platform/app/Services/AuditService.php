<?php
declare(strict_types=1);
namespace Dcp\Services;
use Dcp\Application\Contracts\AuditRepository;
final class AuditService
{
    public function __construct(private AuditRepository $audit){}
    public function record(string $event,array $details=[]):void{$this->audit->record($event,$details);}
}
