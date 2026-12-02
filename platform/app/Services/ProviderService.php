<?php
declare(strict_types=1);
use Dcp\Infrastructure\Persistence\SQLite\SqliteProviderRepository;
final class ProviderService
{
    private SqliteProviderRepository $repository;
    public function __construct(PDO $db,private Crypto $crypto,private PluginManager $plugins)
    {
        $this->repository=new SqliteProviderRepository($db);
    }
    private function present(array $row):array
    {
        $row['api_key_masked']=$this->crypto->mask($this->crypto->decrypt((string)$row['api_key_enc']));
        unset($row['api_key_enc']);$row['enabled']=(bool)$row['enabled'];return $row;
    }
    public function list():array{return array_map(fn(array $row):array=>$this->present($row),$this->repository->all());}
    public function save(array $d):array
    {
        $id=trim((string)($d['id']??''));$name=trim((string)($d['name']??''));$pluginId=trim((string)($d['plugin_id']??$d['driver']??'openai-compatible'));$url=rtrim(trim((string)($d['base_url']??'')),'/');$model=trim((string)($d['model']??''));$key=(string)($d['api_key']??'');
        if($name===''||$url==='')throw new InvalidArgumentException('Provider name and endpoint are required. Select a model after live model discovery.');
        if(!filter_var($url,FILTER_VALIDATE_URL)||!in_array(parse_url($url,PHP_URL_SCHEME),['http','https'],true))throw new InvalidArgumentException('Provider URL must be a valid HTTP(S) URL.');
        if(parse_url($url,PHP_URL_SCHEME)==='http'&&!in_array(parse_url($url,PHP_URL_HOST),['127.0.0.1','localhost','::1'],true))throw new InvalidArgumentException('Remote providers must use HTTPS.');
        $plugin=$this->plugins->get($pluginId);if(!$plugin||($plugin['type']??'')!=='provider')throw new InvalidArgumentException('Unknown provider adapter.');$driver=(string)($plugin['driver']??$pluginId);
        $existing=$id!==''?$this->repository->find($id):null;
        if(str_starts_with(strtolower($name),'llama.cpp')&&$driver==='openai-compatible'){$canonical=$this->repository->findLocalLlama($url,$model);if($canonical&&(!$existing||$canonical['id']!==$existing['id'])){$existing=$canonical;$id=(string)$canonical['id'];}}
        $now=date(DATE_ATOM);$enabled=(int)($d['enabled']??true);$encryptedKey=$key!==''?$this->crypto->encrypt($key):(string)($existing['api_key_enc']??$this->crypto->encrypt(''));
        $record=['id'=>$id,'name'=>$name,'driver'=>$driver,'plugin_id'=>$pluginId,'base_url'=>$url,'model'=>$model,'api_key_enc'=>$encryptedKey,'enabled'=>$enabled,'created_at'=>(string)($existing['created_at']??$now),'updated_at'=>$now];
        if($existing){$this->repository->update((string)$existing['id'],$record);$id=(string)$existing['id'];}
        else{$id='prv_'.bin2hex(random_bytes(8));$record['id']=$id;$this->repository->insert($record);}
        return $this->get($id)??throw new RuntimeException('Provider save completed but the provider could not be reloaded.');
    }
    public function get(string $id):?array{$row=$this->repository->find($id);return $row?$this->present($row):null;}
    public function secret(string $id):array{$row=$this->repository->findEnabled($id);if(!$row)throw new RuntimeException('Provider not found or disabled.');$row['api_key']=$this->crypto->decrypt((string)$row['api_key_enc']);return $row;}
    public function delete(string $id):void{$this->repository->delete($id);}
}
