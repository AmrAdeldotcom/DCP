<?php
declare(strict_types=1);
namespace Dcp\Infrastructure\Persistence\SQLite;
use Dcp\Application\Contracts\ChatSessionRepository;
use Dcp\Application\Contracts\ConversationMemoryRepository;
use PDO;
final class SqliteChatSessionRepository implements ChatSessionRepository
{
    public function __construct(private PDO $db,private ?ConversationMemoryRepository $memory=null) {}
    private function cleanupMemory(string $id):void{try{$this->memory?->delete($id);}catch(\Throwable $e){error_log('DCP conversation memory cleanup deferred: '.$e->getMessage());}}
    public function list(int $limit = 100): array
    {
        $limit=max(1,min(250,$limit));
        $q=$this->db->prepare('SELECT id,title,provider_id,created_at,updated_at FROM chat_sessions ORDER BY updated_at DESC,id LIMIT ?');
        $q->bindValue(1,$limit,PDO::PARAM_INT);$q->execute();return $q->fetchAll(PDO::FETCH_ASSOC);
    }
    public function delete(string $id): bool
    {
        if(!preg_match('/^chat_[a-f0-9]{16,64}$/',$id))throw new \InvalidArgumentException('Chat session ID is invalid.');
        $this->db->beginTransaction();
        try{
            $q=$this->db->prepare("SELECT COUNT(*) FROM chat_jobs WHERE session_id=? AND status IN ('queued','running','checkpoint_requested')");
            $q->execute([$id]);if((int)$q->fetchColumn()>0)throw new \RuntimeException('This conversation has an active response. Wait for it to finish before deleting.');
            $q=$this->db->prepare('DELETE FROM chat_sessions WHERE id=?');$q->execute([$id]);$deleted=$q->rowCount()===1;
            $this->db->commit();if($deleted)$this->cleanupMemory($id);return $deleted;
        }catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    public function deleteAll(): int
    {
        $this->db->beginTransaction();
        try{
            $active=(int)$this->db->query("SELECT COUNT(*) FROM chat_jobs WHERE status IN ('queued','running','checkpoint_requested')")->fetchColumn();
            if($active>0)throw new \RuntimeException('At least one conversation has an active response. Wait for all responses to finish before clearing history.');
            $ids=$this->db->query('SELECT id FROM chat_sessions')->fetchAll(PDO::FETCH_COLUMN);$count=count($ids);
            $this->db->exec('DELETE FROM chat_sessions');$this->db->commit();foreach($ids as $id)$this->cleanupMemory((string)$id);return $count;
        }catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
}
