<?php
declare(strict_types=1);
final class AgentService {
 public function __construct(private PluginManager $plugins){}
 private function adapter(string $id):object {
  if(!preg_match('/^[a-z0-9][a-z0-9._-]{0,79}$/',$id))throw new InvalidArgumentException('Invalid agent provider id.');
  $plugin=$this->plugins->get($id);
  if(!$plugin||($plugin['type']??'')!=='agent')throw new InvalidArgumentException('Agent provider is not registered.');
  $root=realpath(dirname((string)$plugin['_manifest']));
  $file=realpath($this->plugins->driver($plugin));
  if(!$root||!$file||!str_starts_with($file,$root.DIRECTORY_SEPARATOR)||!is_file($file))throw new RuntimeException('Agent provider driver is missing or outside its registered plugin directory.');
  $adapter=require $file;
  if(!$adapter instanceof AgentAdapter)throw new RuntimeException('Agent driver does not implement AgentAdapter.');
  return $adapter;
 }
 public function all():array {
  $out=[];
  foreach($this->plugins->byType('agent') as $plugin){
   try{$adapter=$this->adapter((string)$plugin['id']);$out[]=$adapter->status();}
   catch(Throwable $e){$out[]=['id'=>(string)($plugin['id']??''),'name'=>(string)($plugin['name']??'External Agent'),'installed'=>false,'running'=>false,'connected'=>false,'detail'=>'Provider unavailable: '.$e->getMessage()];}
  }
  return $out;
 }
 public function action(string $id,string $action):array {
  if(!in_array($action,['install','start','stop'],true))throw new InvalidArgumentException('Unsupported agent action.');
  $adapter=$this->adapter($id);
  if(!is_callable([$adapter,$action]))throw new RuntimeException('This action is not available for the selected provider.');
  $result=$adapter->$action();
  if(!is_array($result))throw new RuntimeException('Agent provider returned an invalid action result.');
  return $result;
 }
}
