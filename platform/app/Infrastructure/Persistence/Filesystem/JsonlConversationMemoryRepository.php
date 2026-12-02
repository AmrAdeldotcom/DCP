<?php
declare(strict_types=1);
namespace Dcp\Infrastructure\Persistence\Filesystem;

use Dcp\Application\Contracts\ConversationMemoryRepository;
use PDO;
use RuntimeException;
use InvalidArgumentException;

final class JsonlConversationMemoryRepository implements ConversationMemoryRepository
{
    private string $root;
    private string $userDataRoot;
    private const CHAPTER_SIZE=20;

    public function __construct(private PDO $db,string $userDataRoot)
    {
        if(is_link($userDataRoot)||!is_dir($userDataRoot))throw new RuntimeException('Conversation memory requires an existing, non-symlink UserData root.');
        $base=realpath($userDataRoot);if(!$base)throw new RuntimeException('Conversation memory UserData root cannot be resolved.');
        $this->userDataRoot=rtrim($base,DIRECTORY_SEPARATOR);$this->root=$this->userDataRoot.DIRECTORY_SEPARATOR.'chat-memory'.DIRECTORY_SEPARATOR.'users'.DIRECTORY_SEPARATOR.'local'.DIRECTORY_SEPARATOR.'conversations';
        $this->directoryRoot($this->root);
    }
    private function directoryRoot(string $path):void
    {
        $path=rtrim($path,DIRECTORY_SEPARATOR);$prefix=$this->userDataRoot.DIRECTORY_SEPARATOR;
        if(!str_starts_with($path,$prefix))throw new RuntimeException('Memory directory is outside the UserData root.');
        $relative=substr($path,strlen($prefix));$current=$this->userDataRoot;
        foreach(explode(DIRECTORY_SEPARATOR,$relative) as $segment){if($segment===''||$segment==='.'||$segment==='..')throw new RuntimeException('Memory directory contains an unsafe path segment.');$current.=DIRECTORY_SEPARATOR.$segment;if(is_link($current))throw new RuntimeException('Memory storage refuses symlink directories.');if(!is_dir($current)&&!mkdir($current,0700)&&!is_dir($current))throw new RuntimeException('Cannot create conversation memory directory.');$real=realpath($current);if(!$real||$real!==$current)throw new RuntimeException('Memory directory traverses a symlink or escaped UserData.');@chmod($current,0700);}
    }
    private function dir(string $id):string
    {
        if(!preg_match('/^chat_[a-f0-9]{16,64}$/',$id))throw new InvalidArgumentException('Conversation ID is invalid.');
        $path=$this->root.DIRECTORY_SEPARATOR.$id;if(is_link($path))throw new RuntimeException('Conversation directory cannot be a symlink.');
        $this->directoryRoot($path);$root=realpath($this->root);$real=realpath($path);
        if(!$root||!$real||!str_starts_with($real,$root.DIRECTORY_SEPARATOR))throw new RuntimeException('Conversation path escaped memory root.');
        return $real;
    }
    private function atomic(string $path,string $data):void
    {
        $tmp=$path.'.'.bin2hex(random_bytes(5)).'.tmp';$h=fopen($tmp,'xb');if(!$h)throw new RuntimeException('Cannot create memory temp file.');
        try{$n=0;$len=strlen($data);while($n<$len){$w=fwrite($h,substr($data,$n));if(!$w)throw new RuntimeException('Memory write failed.');$n+=$w;}if(!fflush($h))throw new RuntimeException('Memory flush failed.');if(function_exists('fsync')&&!fsync($h))throw new RuntimeException('Memory fsync failed.');}finally{fclose($h);}
        @chmod($tmp,0600);if(!rename($tmp,$path)){@unlink($tmp);throw new RuntimeException('Atomic memory replacement failed.');}@chmod($path,0600);
    }
    private function withLock(string $dir,callable $fn):mixed
    {
        $p=$dir.'/.lock';$h=fopen($p,'c');if(!$h)throw new RuntimeException('Cannot open memory lock.');@chmod($p,0600);
        try{if(!flock($h,LOCK_EX))throw new RuntimeException('Cannot lock memory.');return $fn();}finally{flock($h,LOCK_UN);fclose($h);}
    }
    private function transcript(string $dir):string{return $dir.'/conversation.jsonl';}
    private function meta(string $id):array
    {
        $q=$this->db->prepare('SELECT message_count,last_sequence,byte_offset,transcript_hash FROM chat_memory_conversations WHERE session_id=?');$q->execute([$id]);
        return $q->fetch(PDO::FETCH_ASSOC)?:['message_count'=>0,'last_sequence'=>0,'byte_offset'=>0,'transcript_hash'=>hash('sha256','')];
    }
    private function hashRecord(array $r):string{unset($r['sha256']);return hash('sha256',json_encode($r,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR));}
    private function recover(string $id,string $dir,array $m):array
    {
        $p=$this->transcript($dir);if(!is_file($p))return $m;$size=filesize($p);$off=(int)$m['byte_offset'];if($size<$off)throw new RuntimeException('Transcript is shorter than committed metadata.');if($size===$off)return $m;
        $h=fopen($p,'rb');if(!$h)throw new RuntimeException('Cannot read transcript tail.');
        try{fseek($h,$off);$seq=(int)$m['last_sequence'];$count=(int)$m['message_count'];$chain=(string)$m['transcript_hash'];$this->db->beginTransaction();
            while(($line=fgets($h))!==false){$pos=ftell($h)-strlen($line);if(!str_ends_with($line,"\n"))throw new RuntimeException('Incomplete JSONL recovery tail; transcript preserved for manual recovery.');$r=json_decode($line,true);if(!is_array($r)||!isset($r['message_id'],$r['sequence'],$r['sha256'],$r['role'],$r['created_at'],$r['content'])||!preg_match('/^[A-Za-z0-9_-]{1,100}$/',(string)$r['message_id'])||!in_array($r['role'],['system','user','assistant','tool'],true)||!is_string($r['content'])||strlen($r['content'])>2000000||!hash_equals((string)$r['sha256'],$this->hashRecord($r)))throw new RuntimeException('Invalid or corrupt JSONL recovery tail.');$seq++;if((int)$r['sequence']!==$seq)throw new RuntimeException('JSONL recovery sequence mismatch.');$hash=(string)$r['sha256'];$this->db->prepare('INSERT INTO chat_memory_events(session_id,message_id,sequence_no,byte_offset,byte_length,content_hash,created_at) VALUES(?,?,?,?,?,?,?)')->execute([$id,$r['message_id'],$seq,$pos,strlen($line),$hash,$r['created_at']]);$count++;$chain=hash('sha256',$chain.$hash);}
            $end=ftell($h);$this->db->prepare('INSERT INTO chat_memory_conversations(session_id,message_count,last_sequence,byte_offset,transcript_hash,updated_at) VALUES(?,?,?,?,?,?) ON CONFLICT(session_id) DO UPDATE SET message_count=excluded.message_count,last_sequence=excluded.last_sequence,byte_offset=excluded.byte_offset,transcript_hash=excluded.transcript_hash,updated_at=excluded.updated_at')->execute([$id,$count,$seq,$end,$chain,date(DATE_ATOM)]);$this->db->commit();return ['message_count'=>$count,'last_sequence'=>$seq,'byte_offset'=>$end,'transcript_hash'=>$chain];
        }catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}finally{fclose($h);}
    }
    public function append(string $sessionId,string $messageId,string $role,string $content,string $createdAt):array
    {
        if(!preg_match('/^[A-Za-z0-9_-]{1,100}$/',$messageId)||!in_array($role,['system','user','assistant','tool'],true)||strlen($content)>2000000)throw new InvalidArgumentException('Invalid conversation message.');
        $dir=$this->dir($sessionId);
        return $this->withLock($dir,function()use($sessionId,$messageId,$role,$content,$createdAt,$dir){
            $p=$this->transcript($dir);if(!is_file($p)){$h=fopen($p,'xb');if(!$h)throw new RuntimeException('Cannot create JSONL transcript.');fclose($h);@chmod($p,0600);}
            $m=$this->recover($sessionId,$dir,$this->meta($sessionId));$q=$this->db->prepare('SELECT sequence_no,content_hash FROM chat_memory_events WHERE session_id=? AND message_id=?');$q->execute([$sessionId,$messageId]);$old=$q->fetch(PDO::FETCH_ASSOC);if($old){$expected=$this->hashRecord(['schema_version'=>1,'sequence'=>(int)$old['sequence_no'],'message_id'=>$messageId,'role'=>$role,'created_at'=>$createdAt,'content'=>$content]);if(!hash_equals((string)$old['content_hash'],$expected))throw new RuntimeException('Message ID already exists with different content.');return ['message_id'=>$messageId,'sequence'=>(int)$old['sequence_no'],'duplicate'=>true,'content_hash'=>$old['content_hash']];}
            $seq=(int)$m['last_sequence']+1;$r=['schema_version'=>1,'sequence'=>$seq,'message_id'=>$messageId,'role'=>$role,'created_at'=>$createdAt,'content'=>$content];$hash=$this->hashRecord($r);$r['sha256']=$hash;$line=json_encode($r,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR)."\n";$offset=(int)$m['byte_offset'];
            $h=fopen($p,'ab');if(!$h)throw new RuntimeException('Cannot append transcript.');try{$written=0;$length=strlen($line);while($written<$length){$n=fwrite($h,substr($line,$written));if($n===false||$n===0)throw new RuntimeException('Transcript append was incomplete.');$written+=$n;}if(!fflush($h))throw new RuntimeException('Transcript flush failed.');if(function_exists('fsync')&&!fsync($h))throw new RuntimeException('Transcript fsync failed.');}finally{fclose($h);}
            $chain=hash('sha256',(string)$m['transcript_hash'].$hash);$now=date(DATE_ATOM);$this->db->beginTransaction();
            try{$this->db->prepare('INSERT INTO chat_memory_events(session_id,message_id,sequence_no,byte_offset,byte_length,content_hash,created_at) VALUES(?,?,?,?,?,?,?)')->execute([$sessionId,$messageId,$seq,$offset,strlen($line),$hash,$createdAt]);$this->db->prepare('INSERT INTO chat_memory_conversations(session_id,message_count,last_sequence,byte_offset,transcript_hash,updated_at) VALUES(?,?,?,?,?,?) ON CONFLICT(session_id) DO UPDATE SET message_count=excluded.message_count,last_sequence=excluded.last_sequence,byte_offset=excluded.byte_offset,transcript_hash=excluded.transcript_hash,updated_at=excluded.updated_at')->execute([$sessionId,(int)$m['message_count']+1,$seq,$offset+strlen($line),$chain,$now]);$this->db->commit();}catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
            $this->updateFiles($sessionId,$dir,$r,(int)$m['message_count']+1,$offset+strlen($line),$chain);
            return ['message_id'=>$messageId,'sequence'=>$seq,'duplicate'=>false,'content_hash'=>$hash];
        });
    }
    public function appendBatch(string $sessionId,array $messages):array
    {
        if(!array_is_list($messages)||count($messages)>100)throw new InvalidArgumentException('Memory batch must contain at most 100 messages.');
        if(!$messages)return [];$dir=$this->dir($sessionId);
        return $this->withLock($dir,function()use($sessionId,$messages,$dir){
            $path=$this->transcript($dir);if(!is_file($path)){$h=fopen($path,'xb');if(!$h)throw new RuntimeException('Cannot create JSONL transcript.');fclose($h);@chmod($path,0600);}
            $meta=$this->recover($sessionId,$dir,$this->meta($sessionId));$seq=(int)$meta['last_sequence'];$count=(int)$meta['message_count'];$offset=(int)$meta['byte_offset'];$chain=(string)$meta['transcript_hash'];$batch='';$events=[];$results=[];$seen=[];
            $lookup=$this->db->prepare('SELECT sequence_no,content_hash FROM chat_memory_events WHERE session_id=? AND message_id=?');
            foreach($messages as $message){if(!is_array($message))throw new InvalidArgumentException('Memory batch entries must be objects.');$messageId=(string)($message['message_id']??'');$role=(string)($message['role']??'');$content=(string)($message['content']??'');$createdAt=(string)($message['created_at']??date(DATE_ATOM));if(!preg_match('/^[A-Za-z0-9_-]{1,100}$/',$messageId)||!in_array($role,['system','user','assistant','tool'],true)||strlen($content)>2000000)throw new InvalidArgumentException('Invalid conversation message in batch.');$fingerprint=hash('sha256',json_encode(['role'=>$role,'created_at'=>$createdAt,'content'=>$content],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR));if(isset($seen[$messageId])){if(!hash_equals($seen[$messageId],$fingerprint))throw new InvalidArgumentException('Duplicate message ID in batch has conflicting content.');continue;}$seen[$messageId]=$fingerprint;$lookup->execute([$sessionId,$messageId]);$existing=$lookup->fetch(PDO::FETCH_ASSOC);if($existing){$expected=$this->hashRecord(['schema_version'=>1,'sequence'=>(int)$existing['sequence_no'],'message_id'=>$messageId,'role'=>$role,'created_at'=>$createdAt,'content'=>$content]);if(!hash_equals((string)$existing['content_hash'],$expected))throw new RuntimeException('Message ID already exists with different content.');$results[]=['message_id'=>$messageId,'sequence'=>(int)$existing['sequence_no'],'duplicate'=>true,'content_hash'=>$existing['content_hash']];continue;}
                $seq++;$record=['schema_version'=>1,'sequence'=>$seq,'message_id'=>$messageId,'role'=>$role,'created_at'=>$createdAt,'content'=>$content];$hash=$this->hashRecord($record);$record['sha256']=$hash;$line=json_encode($record,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR)."\n";if(strlen($batch)+strlen($line)>12000000)throw new InvalidArgumentException('Memory import batch exceeds the 12 MB safety limit; reduce the batch size.');$batch.=$line;$events[]=['message_id'=>$messageId,'sequence_no'=>$seq,'byte_offset'=>$offset,'byte_length'=>strlen($line),'content_hash'=>$hash,'created_at'=>$createdAt];$offset+=strlen($line);$chain=hash('sha256',$chain.$hash);$results[]=['message_id'=>$messageId,'sequence'=>$seq,'duplicate'=>false,'content_hash'=>$hash];
            }
            if(!$events)return $results;
            $h=fopen($path,'ab');if(!$h)throw new RuntimeException('Cannot append conversation transcript.');try{$written=0;$length=strlen($batch);while($written<$length){$n=fwrite($h,substr($batch,$written));if($n===false||$n===0)throw new RuntimeException('Conversation transcript batch append was incomplete.');$written+=$n;}if(!fflush($h))throw new RuntimeException('Conversation transcript batch flush failed.');if(function_exists('fsync')&&!fsync($h))throw new RuntimeException('Conversation transcript batch fsync failed.');}finally{fclose($h);}
            $this->db->beginTransaction();try{$insert=$this->db->prepare('INSERT INTO chat_memory_events(session_id,message_id,sequence_no,byte_offset,byte_length,content_hash,created_at) VALUES(?,?,?,?,?,?,?)');foreach($events as $event)$insert->execute([$sessionId,$event['message_id'],$event['sequence_no'],$event['byte_offset'],$event['byte_length'],$event['content_hash'],$event['created_at']]);$this->db->prepare('INSERT INTO chat_memory_conversations(session_id,message_count,last_sequence,byte_offset,transcript_hash,updated_at) VALUES(?,?,?,?,?,?) ON CONFLICT(session_id) DO UPDATE SET message_count=excluded.message_count,last_sequence=excluded.last_sequence,byte_offset=excluded.byte_offset,transcript_hash=excluded.transcript_hash,updated_at=excluded.updated_at')->execute([$sessionId,$count+count($events),$seq,$offset,$chain,date(DATE_ATOM)]);$this->db->commit();}catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
            $this->rebuildDerivedFiles($sessionId,$dir,['message_count'=>$count+count($events),'last_sequence'=>$seq,'byte_offset'=>$offset,'transcript_hash'=>$chain]);return $results;
        });
    }
    private function updateFiles(string $id,string $dir,array $r,int $count,int $offset,string $chain):void
    {
        $p=$dir.'/outline.json';$o=is_file($p)?json_decode((string)file_get_contents($p),true):null;if(!is_array($o))$o=['schema_version'=>1,'conversation_id'=>$id,'chapters'=>[]];$no=(int)floor(((int)$r['sequence']-1)/self::CHAPTER_SIZE)+1;$cid='chapter_'.str_pad((string)$no,4,'0',STR_PAD_LEFT);
        if(!isset($o['chapters'][$no-1]))$o['chapters'][$no-1]=['id'=>$cid,'title'=>'Conversation segment '.$no,'summary'=>'Extractive preview; AI summary pending.','first_sequence'=>$r['sequence'],'last_sequence'=>$r['sequence'],'first_message_id'=>$r['message_id'],'last_message_id'=>$r['message_id'],'message_count'=>0];
        $c=&$o['chapters'][$no-1];$c['last_sequence']=$r['sequence'];$c['last_message_id']=$r['message_id'];$c['message_count']++;if($r['role']==='user'&&$c['message_count']<=2){$s=trim(preg_replace('/\\s+/u',' ',$r['content'])??$r['content']);$c['summary']=mb_substr($s,0,360);$c['title']=mb_substr($s,0,72)?:$c['title'];}
        $o['updated_at']=date(DATE_ATOM);$o['last_sequence']=$r['sequence'];$this->atomic($p,json_encode($o,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n");
        $this->atomic($dir.'/index.json',json_encode(['schema_version'=>1,'conversation_id'=>$id,'message_count'=>$count,'last_sequence'=>$r['sequence'],'byte_offset'=>$offset,'transcript_hash'=>$chain,'updated_at'=>date(DATE_ATOM),'storage'=>'jsonl','summary_source'=>'extractive'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n");
        $this->atomic($dir.'/summary.md',"---\nschema_version: 1\nconversation_id: {$id}\nsummary_source: extractive\nupdated_at: ".date(DATE_ATOM)."\n---\n\n# Conversation overview\n\n".(string)($o['chapters'][0]['summary']??'No user message yet.')."\n\nMessages: {$count}\n");
        $chapters=$dir.'/chapters';$this->directoryRoot($chapters);$this->atomic($chapters.'/'.$cid.'.md',"---\nid: {$cid}\nconversation_id: {$id}\nfirst_sequence: ".$c['first_sequence']."\nlast_sequence: ".$r['sequence']."\nsummary_source: extractive\n---\n\n# ".$c['title']."\n\n".$c['summary']."\n");
    }
    private function readAt(string $path,array $e):array
    {
        $h=fopen($path,'rb');if(!$h)throw new RuntimeException('Cannot read transcript.');try{if(fseek($h,(int)$e['byte_offset'])!==0)throw new RuntimeException('Transcript seek failed.');$line=fread($h,(int)$e['byte_length']);}finally{fclose($h);}$r=json_decode((string)$line,true);if(!is_array($r)||!isset($r['sha256'])||!hash_equals((string)$r['sha256'],$this->hashRecord($r))||(isset($e['message_id'])&&!hash_equals((string)$e['message_id'],(string)($r['message_id']??'')))||(isset($e['sequence_no'])&&(int)$e['sequence_no']!==(int)($r['sequence']??0))||(isset($e['content_hash'])&&!hash_equals((string)$e['content_hash'],(string)$r['sha256'])))throw new RuntimeException('Transcript message integrity check failed.');return $r;
    }
    public function messages(string $sessionId,int $afterSequence=0,int $limit=50):array
    {
        $dir=$this->dir($sessionId);$this->synchronizeDerived($sessionId);$limit=max(1,min(100,$limit));$q=$this->db->prepare('SELECT message_id,sequence_no,byte_offset,byte_length,content_hash FROM chat_memory_events WHERE session_id=? AND sequence_no>? ORDER BY sequence_no LIMIT ?');$q->bindValue(1,$sessionId);$q->bindValue(2,max(0,$afterSequence),PDO::PARAM_INT);$q->bindValue(3,$limit,PDO::PARAM_INT);$q->execute();$rows=[];$p=$this->transcript($dir);foreach($q->fetchAll(PDO::FETCH_ASSOC) as $e){$r=$this->readAt($p,$e);$rows[]=['message_id'=>$r['message_id'],'sequence'=>(int)$r['sequence'],'role'=>$r['role'],'content'=>$r['content'],'created_at'=>$r['created_at'],'sha256'=>$r['sha256']];}return ['messages'=>$rows,'next_after'=>$rows?(int)end($rows)['sequence']:max(0,$afterSequence),'has_more'=>count($rows)===$limit];
    }
    public function outline(string $sessionId):array
    {
        $this->synchronizeDerived($sessionId);$p=$this->dir($sessionId).'/outline.json';$o=is_file($p)?json_decode((string)file_get_contents($p),true):null;return is_array($o)?$o:['schema_version'=>1,'conversation_id'=>$sessionId,'chapters'=>[]];
    }
    public function chapter(string $sessionId,string $chapterId):array
    {
        if(!preg_match('/^chapter_[0-9]{4,8}$/',$chapterId))throw new InvalidArgumentException('Chapter ID is invalid.');$o=$this->outline($sessionId);foreach($o['chapters']??[] as $c)if(($c['id']??'')===$chapterId){$q=$this->db->prepare('SELECT message_id,sequence_no,byte_offset,byte_length,content_hash FROM chat_memory_events WHERE session_id=? AND sequence_no BETWEEN ? AND ? ORDER BY sequence_no');$q->execute([$sessionId,(int)$c['first_sequence'],(int)$c['last_sequence']]);$p=$this->transcript($this->dir($sessionId));$rows=[];foreach($q->fetchAll(PDO::FETCH_ASSOC) as $e){$r=$this->readAt($p,$e);$rows[]=['message_id'=>$r['message_id'],'sequence'=>(int)$r['sequence'],'role'=>$r['role'],'content'=>$r['content'],'created_at'=>$r['created_at']];}return ['chapter'=>$c,'messages'=>$rows];}throw new RuntimeException('Conversation chapter not found.');
    }
    public function delete(string $sessionId):bool
    {
        if(!preg_match('/^chat_[a-f0-9]{16,64}$/',$sessionId))throw new InvalidArgumentException('Conversation ID is invalid.');
        $path=$this->root.DIRECTORY_SEPARATOR.$sessionId;if(!file_exists($path)&&!is_link($path))return false;
        if(is_link($path)){if(!unlink($path))throw new RuntimeException('Cannot remove conversation memory symlink.');return true;}
        $root=realpath($this->root);$real=realpath($path);if(!$root||!$real||!str_starts_with($real,$root.DIRECTORY_SEPARATOR))throw new RuntimeException('Refusing to delete memory outside its root.');
        $remove=function(string $dir)use(&$remove):void{foreach(scandir($dir)?:[] as $name){if($name==='.'||$name==='..')continue;$child=$dir.DIRECTORY_SEPARATOR.$name;if(is_link($child)||is_file($child)){if(!unlink($child))throw new RuntimeException('Cannot remove conversation memory file.');}elseif(is_dir($child)){$remove($child);if(!rmdir($child))throw new RuntimeException('Cannot remove conversation memory directory.');}}};
        $remove($real);if(!rmdir($real))throw new RuntimeException('Cannot remove conversation memory root.');return true;
    }
    private function rebuildDerivedFiles(string $sessionId,string $dir,array $meta):void
    {
        $q=$this->db->prepare('SELECT message_id,sequence_no,byte_offset,byte_length FROM chat_memory_events WHERE session_id=? ORDER BY sequence_no');$q->execute([$sessionId]);$chapters=[];$transcript=$this->transcript($dir);
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $event){$r=$this->readAt($transcript,$event);$no=(int)floor(((int)$r['sequence']-1)/self::CHAPTER_SIZE)+1;$cid='chapter_'.str_pad((string)$no,4,'0',STR_PAD_LEFT);if(!isset($chapters[$no-1]))$chapters[$no-1]=['id'=>$cid,'title'=>'Conversation segment '.$no,'summary'=>'Extractive preview; AI summary pending.','first_sequence'=>(int)$r['sequence'],'last_sequence'=>(int)$r['sequence'],'first_message_id'=>$r['message_id'],'last_message_id'=>$r['message_id'],'message_count'=>0];$c=&$chapters[$no-1];$c['last_sequence']=(int)$r['sequence'];$c['last_message_id']=$r['message_id'];$c['message_count']++;if($r['role']==='user'&&$c['message_count']<=2){$s=trim(preg_replace('/\\s+/u',' ',$r['content'])??$r['content']);$c['summary']=mb_substr($s,0,360);$c['title']=mb_substr($s,0,72)?:$c['title'];}unset($c);}
        $outline=['schema_version'=>1,'conversation_id'=>$sessionId,'updated_at'=>date(DATE_ATOM),'last_sequence'=>(int)$meta['last_sequence'],'chapters'=>array_values($chapters)];$this->atomic($dir.'/outline.json',json_encode($outline,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n");
        $this->atomic($dir.'/index.json',json_encode(['schema_version'=>1,'conversation_id'=>$sessionId,'message_count'=>(int)$meta['message_count'],'last_sequence'=>(int)$meta['last_sequence'],'byte_offset'=>(int)$meta['byte_offset'],'transcript_hash'=>$meta['transcript_hash'],'updated_at'=>date(DATE_ATOM),'storage'=>'jsonl','summary_source'=>'extractive'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n");
        $this->atomic($dir.'/summary.md',"---\nschema_version: 1\nconversation_id: {$sessionId}\nsummary_source: extractive\nupdated_at: ".date(DATE_ATOM)."\n---\n\n# Conversation overview\n\n".(string)($chapters[0]['summary']??'No user message yet.')."\n\nMessages: ".(int)$meta['message_count']."\n");
        $chaptersDir=$dir.'/chapters';$this->directoryRoot($chaptersDir);foreach($chapters as $chapter)$this->atomic($chaptersDir.'/'.$chapter['id'].'.md',"---\nid: ".$chapter['id']."\nconversation_id: {$sessionId}\nfirst_sequence: ".$chapter['first_sequence']."\nlast_sequence: ".$chapter['last_sequence']."\nsummary_source: extractive\n---\n\n# ".$chapter['title']."\n\n".$chapter['summary']."\n");
    }
    public function synchronizeDerived(string $sessionId):array
    {
        $dir=$this->dir($sessionId);return $this->withLock($dir,function()use($sessionId,$dir){$m=$this->recover($sessionId,$dir,$this->meta($sessionId));$p=$dir.'/index.json';$i=is_file($p)?json_decode((string)file_get_contents($p),true):null;$oPath=$dir.'/outline.json';$o=is_file($oPath)?json_decode((string)file_get_contents($oPath),true):null;$stale=!is_array($i)||(int)($i['last_sequence']??-1)!==(int)$m['last_sequence']||!is_array($o)||(int)($o['last_sequence']??-1)!==(int)$m['last_sequence'];if($stale)$this->rebuildDerivedFiles($sessionId,$dir,$m);return $m;});
    }
    public function verifyReadBack(string $sessionId):array
    {
        $dir=$this->dir($sessionId);$issues=[];$path=$this->transcript($dir);$meta=$this->meta($sessionId);
        $q=$this->db->prepare('SELECT message_id,sequence_no,byte_offset,byte_length,content_hash,created_at FROM chat_memory_events WHERE session_id=? ORDER BY sequence_no');$q->execute([$sessionId]);$events=$q->fetchAll(PDO::FETCH_ASSOC);
        $count=count($events);$expectedOffset=0;$expectedSequence=0;$chain=hash('sha256','');
        if($count>0&&!is_file($path))$issues[]='transcript_missing';
        if(is_file($path)){
            foreach($events as $event){
                $expectedSequence++;
                if((int)$event['sequence_no']!==$expectedSequence)$issues[]='sqlite_sequence_gap';
                if((int)$event['byte_offset']!==$expectedOffset)$issues[]='sqlite_byte_offset_mismatch';
                try{$record=$this->readAt($path,$event);}catch(\Throwable $e){$issues[]='transcript_record_integrity_failed';break;}
                if((int)($record['sequence']??0)!==$expectedSequence)$issues[]='transcript_sequence_mismatch';
                $hash=(string)($record['sha256']??'');$chain=hash('sha256',$chain.$hash);$expectedOffset+=(int)$event['byte_length'];
            }
            $actualSize=filesize($path);if($actualSize!==false&&(int)$actualSize!==$expectedOffset)$issues[]='transcript_size_mismatch';
        }else{$actualSize=0;}
        if((int)$meta['message_count']!==$count)$issues[]='sqlite_metadata_count_mismatch';
        if((int)$meta['last_sequence']!==$expectedSequence)$issues[]='sqlite_metadata_sequence_mismatch';
        if((int)$meta['byte_offset']!==$expectedOffset)$issues[]='sqlite_metadata_offset_mismatch';
        if(!hash_equals((string)$meta['transcript_hash'],$chain))$issues[]='sqlite_transcript_chain_mismatch';
        $indexPath=$dir.'/index.json';$index=is_file($indexPath)?json_decode((string)file_get_contents($indexPath),true):null;
        if($count>0&&!is_array($index))$issues[]='index_missing_or_invalid';
        if(is_array($index)){
            if((int)($index['message_count']??-1)!==$count||(int)($index['last_sequence']??-1)!==$expectedSequence||(int)($index['byte_offset']??-1)!==$expectedOffset||!hash_equals((string)($index['transcript_hash']??''),$chain))$issues[]='index_metadata_mismatch';
        }
        $outlinePath=$dir.'/outline.json';$outline=is_file($outlinePath)?json_decode((string)file_get_contents($outlinePath),true):null;
        $expectedChapters=(int)ceil($count/self::CHAPTER_SIZE);
        if($count>0&&!is_array($outline))$issues[]='outline_missing_or_invalid';
        if(is_array($outline)){
            $chapters=$outline['chapters']??[];
            if(!is_array($chapters)||count($chapters)!==$expectedChapters||(int)($outline['last_sequence']??-1)!==$expectedSequence)$issues[]='outline_metadata_mismatch';
            else foreach($chapters as $i=>$chapter){$first=$i*self::CHAPTER_SIZE+1;$last=min(($i+1)*self::CHAPTER_SIZE,$count);if((int)($chapter['first_sequence']??0)!==$first||(int)($chapter['last_sequence']??0)!==$last||(int)($chapter['message_count']??0)!==$last-$first+1)$issues[]='outline_chapter_range_mismatch';}
        }
        $issues=array_values(array_unique($issues));
        return ['ok'=>$issues===[],'status'=>$issues===[]?($count?'verified':'empty'):'mismatch','conversation_id'=>$sessionId,'messages_checked'=>$count,'last_sequence'=>$expectedSequence,'transcript_bytes'=>(int)$actualSize,'sqlite_event_count'=>$count,'issues'=>$issues,'checked_at'=>date(DATE_ATOM)];
    }
}
