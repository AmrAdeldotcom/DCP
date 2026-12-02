<?php
declare(strict_types=1);
namespace Dcp\Infrastructure\Persistence\SQLite;
use Dcp\Application\Contracts\SettingsRepository;
use PDO;
final class SqliteSettingsRepository implements SettingsRepository
{
    public function __construct(private PDO $db){}
    public function get(string $key,string $default=''):string{$q=$this->db->prepare('SELECT value FROM settings WHERE key=?');$q->execute([$key]);$v=$q->fetchColumn();return $v===false?$default:(string)$v;}
    public function putMany(array $values):void
    {
        $this->db->beginTransaction();
        try{$q=$this->db->prepare('INSERT INTO settings(key,value,updated_at) VALUES(?,?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value,updated_at=excluded.updated_at');foreach($values as $key=>$value)$q->execute([(string)$key,(string)$value,date(DATE_ATOM)]);$this->db->commit();}
        catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
}
