<?php
declare(strict_types=1);
namespace Dcp\Services;
use Dcp\Application\Contracts\ConversationMemoryRepository;
use Dcp\Infrastructure\Persistence\Filesystem\JsonlConversationMemoryRepository;
use PDO;
final class ConversationMemoryService
{
    private ConversationMemoryRepository $memory;
    public function __construct(private PDO $db,array $config){$userData=(string)($config['user_data']??dirname((string)$config['database']));$this->memory=new JsonlConversationMemoryRepository($db,$userData);}
    public function append(string $sessionId,string $messageId,string $role,string $content,string $createdAt):array{return $this->memory->append($sessionId,$messageId,$role,$content,$createdAt);}
    public function listConversations(int $limit=50):array{$limit=max(1,min(100,$limit));$q=$this->db->prepare('SELECT id,title,provider_id,created_at,updated_at FROM chat_sessions ORDER BY updated_at DESC,id LIMIT ?');$q->bindValue(1,$limit,PDO::PARAM_INT);$q->execute();return $q->fetchAll(PDO::FETCH_ASSOC);}
    public function synchronize(string $sessionId):array
    {
        if(!preg_match('/^chat_[a-f0-9]{16,64}$/',$sessionId))throw new \InvalidArgumentException('Conversation ID is invalid.');
        $exists=$this->db->prepare('SELECT 1 FROM chat_sessions WHERE id=?');$exists->execute([$sessionId]);if(!$exists->fetchColumn())throw new \RuntimeException('Conversation does not exist.');
        $q=$this->db->prepare('SELECT m.id,m.role,m.content,m.created_at FROM chat_messages m LEFT JOIN chat_memory_events e ON e.session_id=m.session_id AND e.message_id=(\'sqlite_\'||m.id) WHERE m.session_id=? AND e.message_id IS NULL ORDER BY m.id');$q->execute([$sessionId]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);foreach(array_chunk($rows,100) as $chunk){$batch=array_map(static fn($row)=>['message_id'=>'sqlite_'.(int)$row['id'],'role'=>(string)$row['role'],'content'=>(string)$row['content'],'created_at'=>(string)$row['created_at']],$chunk);$this->memory->appendBatch($sessionId,$batch);}
        return $this->memory->synchronizeDerived($sessionId);
    }
    public function messages(string $sessionId,int $after=0,int $limit=50):array{$this->synchronize($sessionId);return $this->memory->messages($sessionId,$after,$limit);}
    public function outline(string $sessionId):array{$this->synchronize($sessionId);return $this->memory->outline($sessionId);}
    public function chapter(string $sessionId,string $chapterId):array{$this->synchronize($sessionId);return $this->memory->chapter($sessionId,$chapterId);}
    public function verifyReadBack(string $sessionId):array
    {
        if(!preg_match('/^chat_[a-f0-9]{16,64}$/',$sessionId))throw new \InvalidArgumentException('Conversation ID is invalid.');
        $exists=$this->db->prepare('SELECT 1 FROM chat_sessions WHERE id=?');$exists->execute([$sessionId]);if(!$exists->fetchColumn())throw new \RuntimeException('Conversation does not exist.');
        return $this->memory->verifyReadBack($sessionId);
    }
    public function search(string $query,int $limit=20):array
    {
        $query=trim($query);if($query===''||mb_strlen($query)>2000)throw new \InvalidArgumentException('Search query must contain 1–2,000 characters.');
        $tokens=preg_split('/[^\\p{L}\\p{N}_-]+/u',mb_strtolower($query),-1,PREG_SPLIT_NO_EMPTY)?:[];$tokens=array_values(array_unique(array_filter(array_slice($tokens,0,8),static fn($t)=>mb_strlen($t)>=2)));
        if(!$tokens)throw new \InvalidArgumentException('Search query must contain at least one searchable word.');
        $exists=$this->db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='chat_messages_fts'")->fetchColumn();if(!$exists)throw new \RuntimeException('Full-text search is unavailable in this SQLite build.');
        $match=implode(' AND ',array_map(static fn($t)=>'"'.str_replace('"','""',$t).'"',$tokens));$limit=max(1,min(50,$limit));
        $q=$this->db->prepare('SELECT m.id,m.session_id,m.role,m.content,m.created_at,s.title,bm25(chat_messages_fts) AS score FROM chat_messages_fts JOIN chat_messages m ON m.id=chat_messages_fts.rowid JOIN chat_sessions s ON s.id=m.session_id WHERE chat_messages_fts MATCH ? ORDER BY score LIMIT ?');$q->bindValue(1,$match);$q->bindValue(2,$limit,PDO::PARAM_INT);$q->execute();$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        $sessions=array_values(array_unique(array_map(static fn($r)=>(string)$r['session_id'],$rows)));foreach($sessions as $sessionId){try{$this->synchronize($sessionId);}catch(\Throwable $e){error_log('DCP chat memory search sync deferred: '.$e->getMessage());}}
        $ids=array_map(static fn($r)=>'sqlite_'.(int)$r['id'],$rows);$sequences=[];
        if($ids){$in=implode(',',array_fill(0,count($ids),'?'));$q=$this->db->prepare("SELECT message_id,sequence_no FROM chat_memory_events WHERE message_id IN ($in)");$q->execute($ids);foreach($q->fetchAll(PDO::FETCH_ASSOC) as $event)$sequences[$event['message_id']]=(int)$event['sequence_no'];}
        $results=[];foreach($rows as $row){$sessionId=(string)$row['session_id'];$messageId='sqlite_'.(int)$row['id'];$sequence=$sequences[$messageId]??null;$results[]=['conversation_id'=>$sessionId,'title'=>$row['title'],'message_id'=>$messageId,'sequence'=>$sequence,'chapter_id'=>$sequence!==null?'chapter_'.str_pad((string)((int)floor(($sequence-1)/20)+1),4,'0',STR_PAD_LEFT):null,'role'=>$row['role'],'content'=>$row['content'],'created_at'=>$row['created_at'],'source'=>'sqlite_fts_index','retrieval_endpoint'=>$sequence!==null?'/api/v1/chats/'.$sessionId.'/messages?after='.($sequence-1).'&limit=1':null,'score'=>(float)$row['score']];}
        return ['query'=>$query,'results'=>$results,'count'=>count($results),'limit'=>$limit];
    }
    public function delete(string $sessionId):bool{return $this->memory->delete($sessionId);}
}
