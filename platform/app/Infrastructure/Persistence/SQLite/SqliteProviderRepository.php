<?php
declare(strict_types=1);
namespace Dcp\Infrastructure\Persistence\SQLite;
use Dcp\Application\Contracts\ProviderRepository;
use PDO;
final class SqliteProviderRepository implements ProviderRepository
{
    public function __construct(private PDO $db)
    {
        $cols=$db->query('PRAGMA table_info(providers)')->fetchAll(PDO::FETCH_ASSOC);
        if(!in_array('plugin_id',array_column($cols,'name'),true))$db->exec("ALTER TABLE providers ADD COLUMN plugin_id TEXT NOT NULL DEFAULT 'openai-compatible'");
        $db->exec("UPDATE providers SET plugin_id=CASE WHEN lower(base_url) LIKE '%deepseek.com%' THEN 'deepseek' WHEN lower(base_url) LIKE '%api.openai.com%' THEN 'openai' ELSE COALESCE(NULLIF(plugin_id,''),driver) END WHERE plugin_id='openai-compatible'");
        $this->deduplicateLocalLlama();
        $db->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_providers_local_llama_identity ON providers(lower(rtrim(base_url,'/')),model) WHERE lower(name) LIKE 'llama.cpp%' AND lower(driver)='openai-compatible'");
    }
    private function deduplicateLocalLlama():void
    {
        $rows=$this->db->query("SELECT id,base_url,model,created_at FROM providers WHERE lower(name) LIKE 'llama.cpp%' AND lower(driver)='openai-compatible' ORDER BY created_at,id")->fetchAll(PDO::FETCH_ASSOC);
        $groups=[];foreach($rows as $row){$key=strtolower(rtrim((string)$row['base_url'],'/'))."\0".(string)$row['model'];$groups[$key][]=$row;}
        if(!$groups)return;
        $this->db->beginTransaction();
        try{
            foreach($groups as $items){if(count($items)<2)continue;$keep=(string)$items[0]['id'];foreach(array_slice($items,1) as $duplicate){$old=(string)$duplicate['id'];$this->db->prepare('UPDATE chat_sessions SET provider_id=? WHERE provider_id=?')->execute([$keep,$old]);$this->db->prepare('UPDATE chat_jobs SET provider_id=? WHERE provider_id=?')->execute([$keep,$old]);$this->db->prepare('DELETE FROM providers WHERE id=?')->execute([$old]);}}
            $this->db->commit();
        }catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    public function all():array{return $this->db->query('SELECT * FROM providers ORDER BY created_at')->fetchAll(PDO::FETCH_ASSOC);}
    public function find(string $id):?array{$q=$this->db->prepare('SELECT * FROM providers WHERE id=?');$q->execute([$id]);$row=$q->fetch(PDO::FETCH_ASSOC);return $row?:null;}
    public function findEnabled(string $id):?array{$q=$this->db->prepare('SELECT * FROM providers WHERE id=? AND enabled=1');$q->execute([$id]);$row=$q->fetch(PDO::FETCH_ASSOC);return $row?:null;}
    public function findLocalLlama(string $baseUrl,string $model):?array{$q=$this->db->prepare("SELECT * FROM providers WHERE lower(name) LIKE 'llama.cpp%' AND lower(driver)='openai-compatible' AND lower(rtrim(base_url,'/'))=lower(rtrim(?,'/')) AND model=? ORDER BY created_at,id LIMIT 1");$q->execute([$baseUrl,$model]);$row=$q->fetch(PDO::FETCH_ASSOC);return $row?:null;}
    public function insert(array $d):void{$q=$this->db->prepare('INSERT INTO providers(id,name,driver,plugin_id,base_url,model,api_key_enc,enabled,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?)');$q->execute([$d['id'],$d['name'],$d['driver'],$d['plugin_id'],$d['base_url'],$d['model'],$d['api_key_enc'],$d['enabled'],$d['created_at'],$d['updated_at']]);}
    public function update(string $id,array $d):void{$q=$this->db->prepare('UPDATE providers SET name=?,driver=?,plugin_id=?,base_url=?,model=?,api_key_enc=?,enabled=?,updated_at=? WHERE id=?');$q->execute([$d['name'],$d['driver'],$d['plugin_id'],$d['base_url'],$d['model'],$d['api_key_enc'],$d['enabled'],$d['updated_at'],$id]);}
    public function delete(string $id):void{$q=$this->db->prepare('DELETE FROM providers WHERE id=?');$q->execute([$id]);}
}
