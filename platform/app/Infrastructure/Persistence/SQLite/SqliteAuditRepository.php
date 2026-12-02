<?php
declare(strict_types=1);
namespace Dcp\Infrastructure\Persistence\SQLite;
use Dcp\Application\Contracts\AuditRepository;
use PDO;
final class SqliteAuditRepository implements AuditRepository
{
    public function __construct(private PDO $db){}
    public function record(string $event,array $details):void{$q=$this->db->prepare('INSERT INTO audit_log(event,details,created_at) VALUES(?,?,?)');$q->execute([$event,json_encode($details,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE),date(DATE_ATOM)]);}
}
