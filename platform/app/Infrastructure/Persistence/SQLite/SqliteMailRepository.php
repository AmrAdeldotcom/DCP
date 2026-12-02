<?php
declare(strict_types=1);
namespace Dcp\Infrastructure\Persistence\SQLite;
use Dcp\Application\Contracts\MailRepository;
use PDO;
final class SqliteMailRepository implements MailRepository
{
    public function __construct(private PDO $db){}
    public function settings():array{$out=[];foreach($this->db->query("SELECT key,value FROM settings WHERE key LIKE 'mail.%'") as $row)$out[substr((string)$row['key'],5)]=(string)$row['value'];return $out;}
    public function saveSettings(array $values):void
    {
        $this->db->beginTransaction();
        try{$q=$this->db->prepare('INSERT INTO settings(key,value,updated_at) VALUES(?,?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value,updated_at=excluded.updated_at');foreach($values as $key=>$value)$q->execute(['mail.'.(string)$key,(string)$value,date(DATE_ATOM)]);$this->db->commit();}
        catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    public function cacheMessages(array $messages):void
    {
        $q=$this->db->prepare('INSERT INTO mail_messages(id,uid,from_email,subject,message_date,preview,category,received_at) VALUES(?,?,?,?,?,?,?,?) ON CONFLICT(id) DO UPDATE SET from_email=excluded.from_email,subject=excluded.subject,message_date=excluded.message_date,preview=excluded.preview,category=excluded.category');
        foreach($messages as $m)$q->execute(['imap_'.(string)$m['id'],(string)$m['id'],(string)$m['from'],(string)$m['subject'],(string)$m['date'],(string)$m['preview'],(string)$m['category'],date(DATE_ATOM)]);
    }
    public function notify(string $title,string $body,string $kind='info',string $entity=''):void{$q=$this->db->prepare('INSERT INTO notifications(id,title,body,kind,entity_id,created_at) VALUES(?,?,?,?,?,?)');$q->execute(['ntf_'.bin2hex(random_bytes(8)),$title,$body,$kind,$entity,date(DATE_ATOM)]);}
}
