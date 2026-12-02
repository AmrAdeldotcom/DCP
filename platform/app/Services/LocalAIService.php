<?php
declare(strict_types=1);

require_once __DIR__ . '/CustomModelManager.php';

final class LocalAIService {
 use CustomModelManager;
 private string $root;
 private string $storage;
 private array $catalog=[
  ['id'=>'gemma3:1b','name'=>'Gemma 3 1B IT · GGUF Q8_0','ram'=>6,'min_ram_gb'=>4,'download'=>'~1.07 GB · 8-bit Q8_0','tier'=>'Recommended · First choice','note'=>'Owner-selected first-choice local chat model. Stores the Q8_0 GGUF in the root Models directory.'],
  ['id'=>'qwen3:0.6b','name'=>'Qwen3 0.6B · GGUF Q4_K_M','ram'=>4,'min_ram_gb'=>2,'download'=>'~484 MB','tier'=>'Alternative · Q4','note'=>'Small alternative model; keep it in the root Models directory'],
  ['id'=>'qwen3:1.7b','name'=>'Qwen3 1.7B','ram'=>8,'download'=>'~1.4 GB','tier'=>'Light','note'=>'Good balance for low-memory devices'],
  ['id'=>'qwen3:4b','name'=>'Qwen3 4B','ram'=>12,'download'=>'~2.5 GB','tier'=>'Balanced','note'=>'Recommended everyday assistant'],
  ['id'=>'qwen3:8b','name'=>'Qwen3 8B','ram'=>20,'download'=>'~5.2 GB','tier'=>'Powerful','note'=>'Better reasoning; needs more memory'],
  ['id'=>'gemma3:4b','name'=>'Gemma 3 4B','ram'=>12,'download'=>'~3.4 GB','tier'=>'Balanced','note'=>'Vision-capable model; check device memory'],
  ['id'=>'llama3.2:3b','name'=>'Llama 3.2 3B','ram'=>10,'download'=>'~2.0 GB','tier'=>'Light','note'=>'Compact general-purpose chat']
 ];

 public function __construct(array $config) {
  $this->root=dirname(__DIR__,2);
  $this->storage=(string)$config['storage'];
 }

 private function run(string $cmd,int $timeout=6):string {
  // PHP's built-in desktop server can expose its listening socket to child
  // processes launched through proc_open(). Close every inherited non-stdio
  // descriptor before exec so llama-server and helper tools cannot retain the
  // DCP HTTP listener or prevent a clean application restart.
  if(PHP_OS_FAMILY!=='Windows')$cmd='i=3; while [ "$i" -lt 256 ]; do eval "exec ${i}>&-" 2>/dev/null || true; eval "exec ${i}<&-" 2>/dev/null || true; i=$((i+1)); done; '.$cmd;
  $spec=[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']];
  $proc=PHP_OS_FAMILY==='Windows'?@proc_open($cmd,$spec,$pipes,$this->root):@proc_open(['/bin/bash','-c',$cmd],$spec,$pipes,$this->root,null,['bypass_shell'=>true]);
  if(!is_resource($proc))return '';
  fclose($pipes[0]);stream_set_blocking($pipes[1],false);stream_set_blocking($pipes[2],false);
  $stdout='';$stderr='';$started=microtime(true);$exit=-1;
  do {
   $stdout.=stream_get_contents($pipes[1])?:'';$stderr.=stream_get_contents($pipes[2])?:'';
   $status=proc_get_status($proc);
   if(!$status['running']){$exit=(int)$status['exitcode'];break;}
   if(microtime(true)-$started>$timeout){proc_terminate($proc,9);$exit=124;break;}
   usleep(50000);
  } while(true);
  $stdout.=stream_get_contents($pipes[1])?:'';$stderr.=stream_get_contents($pipes[2])?:'';fclose($pipes[1]);fclose($pipes[2]);
  $closed=proc_close($proc);if($exit<0)$exit=$closed;
  if($exit!==0&&trim($stderr)!==''){ $log=$this->storage.'/logs/local-ai-install.log';if(!is_dir(dirname($log)))@mkdir(dirname($log),0700,true);@file_put_contents($log,'['.date(DATE_ATOM).'] helper command failed (exit '.$exit.'): '.trim($stderr).PHP_EOL,FILE_APPEND|LOCK_EX); } return $exit===0?trim($stdout):'';
 }

 private function enginePathFile():string{return $this->storage.'/runtime/engine-paths.json';}
 private function ollamaStateFile():string{return $this->storage.'/runtime/ollama-server.json';}
 private function modelsRoot():string {
  // Model weights live beside Platform at the DCP application root, never
  // inside the web/MVC tree or a system-wide model directory.
  $override=getenv('DCP_MODELS_DIR');
  if(is_string($override)&&trim($override)!==''&&!preg_match('/[\\x00-\\x1F\\x7F]/',$override)) {
   $absolute=PHP_OS_FAMILY==='Windows'?(preg_match('/^[A-Za-z]:[\\\\\/]/',$override)===1||str_starts_with($override,'\\\\\\\\')):str_starts_with($override,'/');
   if($absolute)return rtrim($override,"/\\");
  }
  // Invalid or relative environment overrides are ignored. This also protects
  // model storage from a corrupted native-wrapper environment string.
  $repoRoot=dirname(__DIR__,3);
  $os=match(PHP_OS_FAMILY){'Darwin'=>'macOS','Windows'=>'Windows',default=>'Linux'};
  return $repoRoot.DIRECTORY_SEPARATOR.'Models'.DIRECTORY_SEPARATOR.$os;
 }
 private function downloadsModelDirectory(string $engine):string {
  $folder=$engine==='llama.cpp'?'gguf':preg_replace('/[^A-Za-z0-9._-]/','',$engine);
  if($folder==='')throw new RuntimeException('Invalid model engine directory.');
  $path=$this->modelsRoot().DIRECTORY_SEPARATOR.$folder;
  if(!is_dir($path)&&!mkdir($path,0700,true)&&!is_dir($path))throw new RuntimeException('Cannot create the DCP model directory: '.$path);
  if(is_link($path)||!is_dir($path))throw new RuntimeException('The DCP model destination is not a safe directory.');
  return $path;
 }
 private function savedEnginePath(string $engine):string{
  $file=$this->enginePathFile();if(!is_file($file)||is_link($file))return '';
  $data=json_decode((string)file_get_contents($file),true);
  return is_array($data)?(string)($data[$engine]??''):'';
 }
 private function rememberEnginePath(string $engine,string $path):void{
  if($path===''||!is_file($path))return;
  if(PHP_OS_FAMILY!=='Windows'&&!is_executable($path))return;
  $file=$this->enginePathFile();$dir=dirname($file);
  if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))return;
  $data=[];if(is_file($file)&&!is_link($file)){$old=json_decode((string)file_get_contents($file),true);if(is_array($old))$data=$old;}
  $data[$engine]=$path;$tmp=$file.'.tmp-'.bin2hex(random_bytes(4));
  if(file_put_contents($tmp,json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),LOCK_EX)!==false){@chmod($tmp,0600);@rename($tmp,$file);@chmod($file,0600);}
 }
 private function bundledLlamaBinary():string {
  $repoRoot=dirname(__DIR__,3);$platformRoot=$repoRoot;$arch=strtolower(php_uname('m'));
  if(PHP_OS_FAMILY==='Darwin')$runtimeArch=in_array($arch,['arm64','aarch64'],true)?'macos-arm64':'macos-x64';
  elseif(PHP_OS_FAMILY==='Windows')$runtimeArch='windows-x64';
  else $runtimeArch=in_array($arch,['aarch64','arm64'],true)?'linux-arm64':'linux-x64';
  $binDir=$platformRoot.'/dcp-env/runtime/llama/'.$runtimeArch.'/bin';
  $names=PHP_OS_FAMILY==='Windows'?['llama-server.exe','llama.exe']:['llama-server','llama'];
  foreach($names as $binaryName){$candidate=$binDir.'/'.$binaryName;if(is_file($candidate)&&(PHP_OS_FAMILY==='Windows'||is_executable($candidate)))return $candidate;}
  return '';
 }
 private function binary(string $name):string {
  $engine=($name==='ollama'||$name==='ollama.exe')?'ollama':'llama.cpp';
  if($engine==='llama.cpp'){$bundled=$this->bundledLlamaBinary();if($bundled!=='')return $bundled;}
  $saved=$this->savedEnginePath($engine);
  if($saved!==''&&strcasecmp(basename($saved),basename($name))===0&&is_file($saved)&&(PHP_OS_FAMILY==='Windows'||is_executable($saved)))return $saved;
  if(PHP_OS_FAMILY==='Windows') {
   $home=getenv('USERPROFILE')?:'';
   $safe=preg_replace('/[^A-Za-z0-9._-]/','',$name)?:'';
   $found=$safe!==''?$this->run('where.exe '.$safe,3):'';
   if($found!==''){$path=strtok($found,"\n")?:'';if($path!==''){$this->rememberEnginePath($engine,$path);return $path;}}
   $local=getenv('LOCALAPPDATA')?:'';$programFiles=getenv('ProgramFiles')?:'C:\\Program Files';
   $candidates=$engine==='ollama'?[$local.'\\Programs\\Ollama\\ollama.exe',$local.'\\Ollama\\ollama.exe',$programFiles.'\\Ollama\\ollama.exe']:[$local.'\\Programs\\Llama\\llama.exe',$local.'\\Programs\\llama\\llama.exe',$programFiles.'\\Llama\\llama.exe',$home.'\\.llama-app\\llama.exe',$home.'\\.local\\bin\\llama.exe',$local.'\\Programs\\llama.cpp\\llama-server.exe',$local.'\\Programs\\llama.cpp\\bin\\llama-server.exe'];
   foreach($candidates as $candidate)if($candidate!==''&&is_file($candidate)){$this->rememberEnginePath($engine,$candidate);return $candidate;}
   return '';
  }
  $system=$this->run('command -v '.escapeshellarg($name),3);
  if($system!==''){$system=strtok($system,"\n")?:'';if($system!==''&&is_executable($system)){$this->rememberEnginePath($engine,$system);return $system;}}
  $home=getenv('HOME')?:'';
  $candidates=$engine==='ollama'?['/usr/local/bin/ollama','/opt/homebrew/bin/ollama','/usr/bin/ollama',$home.'/.local/bin/ollama','/Applications/Ollama.app/Contents/Resources/ollama',$home.'/Applications/Ollama.app/Contents/Resources/ollama']:[$home.'/.local/bin/llama',$home.'/.llama-app/llama','/usr/local/bin/llama','/opt/homebrew/bin/llama','/usr/bin/llama','/usr/local/bin/llama-server','/opt/homebrew/bin/llama-server','/usr/bin/llama-server',$home.'/.local/bin/llama-server'];
  foreach($candidates as $candidate)if($candidate!==''&&is_executable($candidate)){$this->rememberEnginePath($engine,$candidate);return $candidate;}
  return '';
 }

 private function isIntelMac():bool{return PHP_OS_FAMILY==='Darwin'&&in_array(strtolower(php_uname('m')),['x86_64','amd64'],true);}
 private function llamaBinary():string {
  // DCP is self-contained: never silently fall back to a system-wide engine.
  return $this->bundledLlamaBinary();
 }

 private function ollama():array {
  $ch=curl_init('http://127.0.0.1:11434/api/tags');
  curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>1,CURLOPT_TIMEOUT=>3]);
  $raw=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
  $data=$raw!==false&&$code===200?json_decode($raw,true):[];
  return ['online'=>is_array($data)&&isset($data['models']),'models'=>array_map(fn($m)=>['id'=>$m['name'],'size'=>$m['size']??0],$data['models']??[])];
 }

 private function recommendedModel(float $gb,bool $accelerated):string {
  if($gb>=22&&$accelerated)return 'qwen3:8b';
  if($gb>=14)return 'qwen3:4b';
  if($gb>=10)return 'qwen3:1.7b';
  return 'qwen3:0.6b';
 }

 private function hardware(bool $forceRefresh=false):array {
  $cacheFile=$this->storage.'/cache/hardware.json';
  if(!$forceRefresh&&is_file($cacheFile)&&filemtime($cacheFile)>=time()-21600) {
   $cached=json_decode((string)file_get_contents($cacheFile),true);
   if(is_array($cached)&&($cached['version']??0)===3&&is_array($cached['data']??null))return $cached['data'];
  }
  $os=PHP_OS_FAMILY;$arch=php_uname('m');$ram=0;$gpu='Not detected';$cpu=php_uname('v');
  if($os==='Darwin') {
   $ram=(int)$this->run('/usr/sbin/sysctl -n hw.memsize');
   $gpuRaw=$this->run('/usr/sbin/ioreg -l -w0 -r -c IOAccelerator | /usr/bin/grep -m1 \"IOClass\"',2);
   $gpu='GPU not detected';
   if(stripos($gpuRaw,'AMDRadeon')!==false)$gpu='AMD Radeon (IOAccelerator)';
   elseif(stripos($gpuRaw,'Intel')!==false)$gpu='Intel integrated graphics';
   elseif(stripos($gpuRaw,'Apple')!==false)$gpu='Apple integrated graphics';
   if($forceRefresh){$detail=$this->run('/usr/sbin/system_profiler SPDisplaysDataType | /usr/bin/grep -E \"Chipset Model|VRAM \\(Total\\)\" | /usr/bin/head -4',15);if($detail!=='')$gpu=$detail;}
   $cpu=$this->run('/usr/sbin/sysctl -n machdep.cpu.brand_string',2)?:$this->run('/usr/sbin/sysctl -n hw.model',2)?:php_uname('m').' · '.php_uname('s');
  } elseif($os==='Linux') {
   $memory=@file_get_contents('/proc/meminfo');
   if($memory&&preg_match('/^MemTotal:\\s+(\\d+)/m',$memory,$match))$ram=(int)$match[1]*1024;
   $gpu=$this->run('nvidia-smi --query-gpu=name,memory.total --format=csv,noheader')?:($this->run('lspci | grep -Ei "VGA|3D controller|Display controller" | head -3')?:'CPU inference / GPU not detected');
   $cpu=$this->run('lscpu | grep -m1 "Model name" | cut -d: -f2')?:php_uname('m');
  } elseif($os==='Windows') {
   $ps='[Console]::OutputEncoding=[System.Text.Encoding]::UTF8; $c=Get-CimInstance Win32_ComputerSystem; $p=Get-CimInstance Win32_Processor | Select-Object -First 1; $g=Get-CimInstance Win32_VideoController | Select-Object -First 3 Name,AdapterRAM; [pscustomobject]@{RamBytes=[int64]$c.TotalPhysicalMemory;Cpu=[string]$p.Name;Gpu=(@($g | ForEach-Object { if ($_.Name) { if ($_.AdapterRAM) { $_.Name + " (" + [math]::Round($_.AdapterRAM/1GB,1) + " GB)" } else { $_.Name } } }) -join "; ")} | ConvertTo-Json -Compress';
   $encoded=base64_encode(mb_convert_encoding($ps,'UTF-16LE','UTF-8'));
   $raw=$this->run('powershell.exe -NoLogo -NoProfile -NonInteractive -ExecutionPolicy Bypass -EncodedCommand '.escapeshellarg($encoded),8);
   $info=json_decode($raw,true);
   if(is_array($info)){$ram=(int)($info['RamBytes']??0);$cpu=(string)($info['Cpu']??'Unknown CPU');$gpu=(string)($info['Gpu']??'GPU not detected');}
  }
  $gb=$ram>0?round($ram/1073741824,1):0;$vram=0;
  if(preg_match('/([0-9]+(?:\\.[0-9]+)?)\\s*GB/i',$gpu,$match))$vram=(float)$match[1];
  $accelerated=$vram>=8||in_array(strtolower($arch),['arm64','aarch64'],true);
  $recommended=$this->recommendedModel($gb,$accelerated);
  $result=['os'=>$os,'architecture'=>$arch,'cpu'=>$cpu,'ram_bytes'=>$ram,'ram_gb'=>$gb,'gpu'=>$gpu,'recommended'=>$recommended,'models'=>array_values(array_filter($this->catalog,fn($model)=>$gb>0&&$model['ram']<=$gb-2))];
  $cacheDir=dirname($cacheFile);if(!is_dir($cacheDir))@mkdir($cacheDir,0700,true);
  @file_put_contents($cacheFile,json_encode(['version'=>2,'data'=>$result],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),LOCK_EX);
  return $result;
 }

 private function llamaStateFile():string{return $this->storage.'/runtime/llama-server.json';}
 private function llamaState():array {
  $file=$this->llamaStateFile();if(!is_file($file))return [];
  $state=json_decode((string)file_get_contents($file),true);
  if(!is_array($state)||!isset($state['port'])||!is_numeric($state['port']))return [];
  $port=(int)$state['port'];if($port<1024||$port>65535)return [];
  if(($state['managed']??false)&&!$this->managedProcessMatches($state)){@unlink($file);return [];}
  if(!($state['managed']??false)&&!$this->port($port)){@unlink($file);return [];}
  return $state;
 }
 private function llamaApiReady(int $port):bool {
  $ch=curl_init('http://127.0.0.1:'.$port.'/v1/models');
  curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>1,CURLOPT_TIMEOUT=>2]);
  $raw=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
  if($raw===false||$code!==200)return false;$data=json_decode($raw,true);
  return is_array($data)&&is_array($data['data']??null);
 }
 private function llamaModelId(int $port):string {
  $ch=curl_init('http://127.0.0.1:'.$port.'/v1/models');curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>1,CURLOPT_TIMEOUT=>2]);$raw=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);if($raw===false||$code!==200)return '';$data=json_decode($raw,true);return is_array($data)?trim((string)($data['data'][0]['id']??'')):'';
 }
 private function externalLlamaPorts():array {
  // Include DCP's established local llama.cpp port as well as common OpenAI-compatible defaults.
  return [8080,8081,8082,8000,8090,9000,19123];
 }
 private function discoverExternalLlama():array {
  foreach($this->externalLlamaPorts() as $port)if($this->port($port)&&$this->llamaApiReady($port))return ['port'=>$port,'managed'=>false,'model'=>'','pid'=>null,'ready'=>true];
  return [];
 }
 private function freePort():int {
  $socket=@stream_socket_server('tcp://127.0.0.1:0',$errno,$error);
  if(!$socket)throw new RuntimeException('Could not reserve a free loopback port: '.$error);
  $address=stream_socket_get_name($socket,false);fclose($socket);
  $port=(int)substr((string)$address,strrpos((string)$address,':')+1);
  if($port<1024)throw new RuntimeException('The operating system returned an invalid local port.');
  return $port;
 }
 private function windowsLlamaProcessId(int $port,string $binary,int $expectedPid=0):int {
  $script=$this->storage.'/verify-llama-server.ps1';
  $body=<<<'PS'
param([int]$Port,[string]$Executable,[int]$ExpectedPid=0)
$c=Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue | Select-Object -First 1
if($c -and ($ExpectedPid -le 0 -or $c.OwningProcess -eq $ExpectedPid)) {
 $p=Get-CimInstance Win32_Process -Filter ("ProcessId = " + $c.OwningProcess)
 if($p -and $p.ExecutablePath) {
 $actual=[System.IO.Path]::GetFullPath([string]$p.ExecutablePath).TrimEnd([char]92)
 $expected=[System.IO.Path]::GetFullPath($Executable).TrimEnd([char]92)
 if([string]::Equals($actual,$expected,[System.StringComparison]::OrdinalIgnoreCase)){Write-Output $p.ProcessId}
}
}
PS;
  if(file_put_contents($script,$body."\n")===false)return 0;
  $argv=['powershell.exe','-NoLogo','-NoProfile','-NonInteractive','-ExecutionPolicy','Bypass','-File',$script,'-Port',(string)(int)$port,'-Executable',$binary,'-ExpectedPid',(string)(int)$expectedPid];
  $spec=[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']];
  $proc=@proc_open($argv,$spec,$pipes,$this->root,null,['bypass_shell'=>true]);
  if(!is_resource($proc))return 0;
  fclose($pipes[0]);stream_set_blocking($pipes[1],false);stream_set_blocking($pipes[2],false);
  $stdout='';$started=microtime(true);$exit=-1;
  do {
   $stdout.=stream_get_contents($pipes[1])?:'';stream_get_contents($pipes[2]);
   $status=proc_get_status($proc);
   if(!$status['running']){$exit=(int)$status['exitcode'];break;}
   if(microtime(true)-$started>5){proc_terminate($proc);$exit=124;break;}
   usleep(50000);
  } while(true);
  $stdout.=stream_get_contents($pipes[1])?:'';fclose($pipes[1]);fclose($pipes[2]);
  $closed=proc_close($proc);if($exit<0)$exit=$closed;
  return $exit===0?(int)trim($stdout):0;
 }
 private function managedProcessMatches(array $state):bool {
  if(!($state['managed']??false))return false;
  $pid=(int)($state['pid']??0);$port=(int)($state['port']??0);$binary=(string)($state['binary']??'');
  if($pid<1||$port<1024||$port>65535||$binary==='')return false;
  if(PHP_OS_FAMILY==='Windows')return $this->windowsLlamaProcessId($port,$binary,$pid)===$pid;
  $line=$this->run('ps -p '.(int)$pid.' -o command=',3);
  if($line===''||!str_contains($line,$binary))return false;
  return preg_match('/(?:^|\\s)--port\\s+'.preg_quote((string)$port,'/').'(?:\\s|$)/',$line)===1;
 }
 private function processRunning(string $name):bool {
  if(PHP_OS_FAMILY==='Windows')return $this->run('powershell.exe -NoProfile -NonInteractive -Command "Get-Process -Name '.preg_replace('/[^A-Za-z0-9_-]/','',$name).' -ErrorAction SilentlyContinue | Select-Object -First 1 -ExpandProperty Id"',3)!=='';
  return $this->run('pgrep -x '.escapeshellarg($name),3)!=='';
 }
 private function processIdRunning(int $pid):bool {
  if($pid<1)return false;
  if(PHP_OS_FAMILY==='Windows')return $this->run('powershell.exe -NoLogo -NoProfile -NonInteractive -Command "Get-Process -Id '.(int)$pid.' -ErrorAction SilentlyContinue | Select-Object -ExpandProperty Id"',3)!=='';
  return $this->run('ps -p '.(int)$pid.' -o pid= 2>/dev/null',2)!=='';
 }
 private function port(int $port):bool {
  $socket=@fsockopen('127.0.0.1',$port,$error,$message,.3);
  if($socket){fclose($socket);return true;}return false;
 }
 private function runWindowsPowerShell(array $arguments,int $timeout=8):string {
  $command=array_merge(['powershell.exe','-NoLogo','-NoProfile','-NonInteractive','-ExecutionPolicy','Bypass'],$arguments);
  $spec=[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']];
  $proc=@proc_open($command,$spec,$pipes,$this->root,null,['bypass_shell'=>true]);
  if(!is_resource($proc))throw new RuntimeException('Could not launch Windows PowerShell without a shell-quoting layer.');
  fclose($pipes[0]);stream_set_blocking($pipes[1],false);stream_set_blocking($pipes[2],false);
  $stdout='';$stderr='';$started=microtime(true);$exit=-1;
  do {$stdout.=stream_get_contents($pipes[1])?:'';$stderr.=stream_get_contents($pipes[2])?:'';$state=proc_get_status($proc);if(!$state['running']){$exit=(int)$state['exitcode'];break;}if(microtime(true)-$started>$timeout){proc_terminate($proc,9);$exit=124;break;}usleep(50000);} while(true);
  $stdout.=stream_get_contents($pipes[1])?:'';$stderr.=stream_get_contents($pipes[2])?:'';fclose($pipes[1]);fclose($pipes[2]);proc_close($proc);
  if($exit!==0)throw new RuntimeException('Windows PowerShell operation failed'.($stderr!==''?': '.mb_substr(trim($stderr),0,500):'.'));
  return trim($stdout);
 }
 private function startWindowsPowerShellScript(string $script):int {
  $childArgs='-NoLogo -NoProfile -NonInteractive -ExecutionPolicy Bypass -File "'.$script.'"';
  $command='$p=Start-Process -FilePath "powershell.exe" -ArgumentList ' . "'" . str_replace("'","''",$childArgs) . "'" . ' -WindowStyle Hidden -PassThru; [Console]::Out.Write($p.Id)';
  $utf16=iconv('UTF-8','UTF-16LE',$command);
  if($utf16===false)throw new RuntimeException('Could not encode the Windows installer launch command.');
  return (int)$this->runWindowsPowerShell(['-EncodedCommand',base64_encode($utf16)],8);
 }
 private function tailLog():string {
  $out=[];
  foreach(['local-ai-install.log','local-ai-pull.log','local-ai-pull.stdout.log','local-ai-pull.stderr.log','ollama-server.log','ollama-server.stderr.log','llama-server.log','llama-server.stdout.log','llama-server.stderr.log'] as $name) {
   $file=$this->storage.'/logs/'.$name;
   if(is_file($file)){$all=file($file)?:[];$all=array_values(array_filter($all,static function($line){$v=trim($line);return $v!==''&&!preg_match('/^[#O=\-]+\s*\d+(?:\.\d+)?%?\s*$/',$v);}));$lines=array_slice($all,-5);if($lines){$out[]='--- '.$name.' ---\n';$out=array_merge($out,$lines);}}
  }
  return mb_substr(implode('',array_slice($out,-18)),-12000);
 }

 public function status(bool $refreshHardware=false):array {
  $llama=$this->llamaBinary();$state=$this->llamaState();
  $port=(int)($state['port']??0);$online=$port>0&&(($state['ready']??false)||$this->llamaApiReady($port));
  $url=$online?'http://127.0.0.1:'.$port.'/v1':'';$model=(string)($state['model']??'');if($online&&$model==='')$model=$this->llamaModelId($port);
  $llamaModelDir=$this->downloadsModelDirectory('llama.cpp');$qwenFile=$llamaModelDir.DIRECTORY_SEPARATOR.'Qwen3-0.6B-Q4_K_M.gguf';$gemmaInfo=$this->gemmaModelFileInfo();$gemmaFile=(string)($gemmaInfo['path']??'');
  $disabledEngine=['installed'=>false,'online'=>false,'models'=>[],'disabled'=>true,'message'=>'DCP uses its bundled llama.cpp engine. Existing OS-level Ollama installs are left untouched.'];
  return ['hardware'=>$this->hardware($refreshHardware),'engines'=>['ollama'=>$disabledEngine,'llama_cpp'=>['installed'=>$llama!=='','binary'=>$llama,'binary_mode'=>$llama!==''&&(preg_match('/llama(?:\.exe)?$/i',$llama)===1)?'unified-cli':'legacy-server','web_url'=>'','online'=>$online,'url'=>$url,'port'=>$port?:null,'pid'=>$state['pid']??null,'model'=>$model,'managed'=>(bool)($state['managed']??false)]],'default_engine'=>'llama.cpp','model_files'=>['qwen3:0.6b'=>['downloaded'=>is_file($qwenFile)&&!is_link($qwenFile),'path'=>is_file($qwenFile)?$qwenFile:''],'gemma3:1b'=>['downloaded'=>$gemmaFile!=='','path'=>$gemmaFile,'quantization'=>$gemmaInfo['quantization']??'','size'=>$gemmaInfo['size']??0,'external'=>false]],'catalog'=>$this->catalog,'install_log'=>$this->tailLog()];
 }

 public function importRawModelDirectory(string $sourcePath,string $displayName=''):array {
  @set_time_limit(0);
  if($sourcePath===''||is_link($sourcePath))throw new InvalidArgumentException('Choose a real model directory, not a symbolic link.');
  $source=realpath($sourcePath);if($source===false||!is_dir($source)||is_link($source))throw new InvalidArgumentException('Raw model directory was not found.');
  $sourcePrefix=rtrim($source,DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
  $tensorFiles=[];$files=[];$total=0;$count=0;
  $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::LEAVES_ONLY);
  foreach($iterator as $item){if($item->isLink())throw new RuntimeException('Raw model folders cannot contain symbolic links: '.$item->getPathname());if(!$item->isFile())continue;$path=$item->getPathname();$real=realpath($path);if($real===false||!str_starts_with($real,$sourcePrefix))throw new RuntimeException('Raw model folder contains an unsafe path.');$relative=substr($real,strlen($sourcePrefix));if($relative===''||str_contains($relative,'..'))throw new RuntimeException('Raw model folder contains an invalid relative path.');$size=$item->getSize();if($size<0)throw new RuntimeException('Could not read a raw model file size.');$total+=$size;$count++;if($count>100000||$total>107374182400)throw new RuntimeException('Raw model import is limited to 100,000 files and 100 GB.');$files[]=['source'=>$real,'relative'=>$relative,'size'=>$size];$ext=strtolower(pathinfo($relative,PATHINFO_EXTENSION));if(in_array($ext,['safetensors','bin','pt','pth'],true))$tensorFiles[]=$relative;}
  if(!$tensorFiles)throw new InvalidArgumentException('The selected folder does not contain supported raw tensor files (.safetensors, .bin, .pt or .pth).');
  $slug=$this->customModelSlug($displayName!==''?$displayName:basename($source));$fingerprint=hash('sha256',json_encode(array_map(static fn($f)=>[$f['relative'],$f['size']],$files),JSON_UNESCAPED_SLASHES));$id=$slug.'-'.substr($fingerprint,0,12);$rawRoot=$this->modelsRoot().DIRECTORY_SEPARATOR.'raw';
  if(!is_dir($rawRoot)&&!mkdir($rawRoot,0700,true)&&!is_dir($rawRoot))throw new RuntimeException('Could not create DCP raw model storage.');if(is_link($rawRoot))throw new RuntimeException('DCP raw model storage cannot be a symlink.');
  $target=$rawRoot.DIRECTORY_SEPARATOR.$id;if(file_exists($target)||is_link($target))throw new RuntimeException('A raw model with this identity already exists in DCP storage.');if(!mkdir($target,0700,true))throw new RuntimeException('Could not create the DCP raw model destination.');
  $copied=[];try{foreach($files as $file){$destination=$target.DIRECTORY_SEPARATOR.str_replace(['/',chr(92)],DIRECTORY_SEPARATOR,$file['relative']);$parent=dirname($destination);if(!is_dir($parent)&&!mkdir($parent,0700,true)&&!is_dir($parent))throw new RuntimeException('Could not create a raw model subdirectory.');if(is_link($parent)||is_link($destination))throw new RuntimeException('Raw model destination contains a symbolic link.');if(!copy($file['source'],$destination))throw new RuntimeException('Could not copy raw model file: '.$file['relative']);if(filesize($destination)!==$file['size'])throw new RuntimeException('Raw model copy size verification failed: '.$file['relative']);$sourceHash=hash_file('sha256',$file['source']);$targetHash=hash_file('sha256',$destination);if(!is_string($sourceHash)||!is_string($targetHash)||!hash_equals($sourceHash,$targetHash))throw new RuntimeException('Raw model SHA-256 verification failed: '.$file['relative']);@chmod($destination,0600);$copied[]=$file['relative'];}}
  catch(Throwable $e){foreach(array_reverse($copied) as $relative){$candidate=$target.DIRECTORY_SEPARATOR.str_replace(['/',chr(92)],DIRECTORY_SEPARATOR,$relative);if(is_file($candidate)&&!is_link($candidate))@unlink($candidate);}$this->removeRawDirectory($target);throw $e;}
  $manifest=['id'=>$id,'name'=>$displayName!==''?$displayName:basename($source),'path'=>$target,'files'=>count($files),'tensor_files'=>$tensorFiles,'size'=>$total,'fingerprint'=>$fingerprint,'created_at'=>date(DATE_ATOM),'status'=>'copied'];$manifestPath=$rawRoot.DIRECTORY_SEPARATOR.'index.json';$all=[];if(is_file($manifestPath)&&!is_link($manifestPath)){$decoded=json_decode((string)file_get_contents($manifestPath),true);if(is_array($decoded)&&array_is_list($decoded))$all=$decoded;}$all[]=$manifest;$tmp=$manifestPath.'.tmp-'.bin2hex(random_bytes(4));if(file_put_contents($tmp,json_encode($all,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),LOCK_EX)===false)throw new RuntimeException('Could not write the DCP raw model manifest.');@chmod($tmp,0600);if(!rename($tmp,$manifestPath)){@unlink($tmp);throw new RuntimeException('Could not finalize the DCP raw model manifest.');}@chmod($manifestPath,0600);
  return ['id'=>$id,'name'=>$manifest['name'],'path'=>$target,'files'=>count($files),'tensor_files'=>$tensorFiles,'size'=>$total,'fingerprint'=>$fingerprint,'message'=>'Raw model copied into DCP Models/raw and every file passed size and SHA-256 verification. Original files were left untouched.'];
 }
 private function removeRawDirectory(string $path):void {if(!is_dir($path)||is_link($path))return;$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($it as $item){if($item->isLink()||$item->isFile())@unlink($item->getPathname());elseif($item->isDir())@rmdir($item->getPathname());}@rmdir($path);}

 public function start(string $engine):array {
  if($engine!=='llama.cpp')throw new InvalidArgumentException('DCP uses llama.cpp as its only bundled local inference engine.');
  return $this->startLlama('gemma3:1b');
 }

 public function stop(string $engine):array {
  if($engine==='ollama'){
   $bin=$this->binary('ollama');if($bin==='')return ['ok'=>true,'stopped'=>false,'message'=>'Ollama is not installed.'];
   if(!$this->ollama()['online'])return ['ok'=>true,'stopped'=>false,'message'=>'Ollama is already stopped.'];
   if(PHP_OS_FAMILY==='Windows')$this->run('powershell.exe -NoProfile -NonInteractive -Command "Get-Process ollama -ErrorAction SilentlyContinue | Stop-Process -Force"',5);
   elseif(PHP_OS_FAMILY==='Darwin'){$this->run('/usr/bin/osascript -e '.escapeshellarg('tell application "Ollama" to quit').' 2>/dev/null || true',5);$this->run('pkill -TERM -x ollama 2>/dev/null || true',3);}
   else {$this->run('pkexec systemctl stop ollama.service 2>/dev/null || systemctl --user stop ollama.service 2>/dev/null || pkill -TERM -x ollama 2>/dev/null || true',30);}
   for($i=0;$i<30;$i++){if(!$this->ollama()['online'])return ['ok'=>true,'stopped'=>true,'message'=>'Ollama service stopped.'];usleep(200000);}
   throw new RuntimeException('Ollama did not stop. Check whether the operating system service requires administrator permission.');
  }
  if($engine!=='llama.cpp')throw new InvalidArgumentException('Unsupported local AI engine stop action.');
  if(is_file($this->llamaStateFile())){$saved=json_decode((string)file_get_contents($this->llamaStateFile()),true);if(is_array($saved)&&($saved['managed']??false)===true&&!$this->managedProcessMatches($saved)){@unlink($this->llamaStateFile());return ['ok'=>true,'stopped'=>false,'message'=>'The saved llama.cpp process identity is stale; no process was stopped.'];}}
  $state=$this->llamaState();
  if(!$state&&is_file($this->llamaStateFile()))return ['ok'=>true,'stopped'=>false,'message'=>'The saved llama.cpp process identity is stale; no process was stopped.'];
  if(!$state)$state=$this->discoverExternalLlama();
  if(!$state)return ['ok'=>true,'stopped'=>false,'message'=>'No llama.cpp server is running.'];
  if(!($state['managed']??false)){
   $port=(int)($state['port']??0);$bin=$this->llamaBinary();
   if($port<1024||$bin==='')throw new RuntimeException('Cannot safely identify the external llama.cpp process.');
   if(PHP_OS_FAMILY==='Windows'){
    $script='$c=Get-NetTCPConnection -LocalPort '.$port.' -State Listen -ErrorAction SilentlyContinue | Select-Object -First 1; if($c){$p=Get-CimInstance Win32_Process -Filter ("ProcessId = " + $c.OwningProcess); if($p -and [string]::Equals([IO.Path]::GetFullPath($p.ExecutablePath),[IO.Path]::GetFullPath('.json_encode($bin).'),[StringComparison]::OrdinalIgnoreCase)){Stop-Process -Id $c.OwningProcess -Force; "STOPPED"}}';
    $this->runWindowsPowerShell(['-Command',$script],5);
   }else{
    $pidText=$this->run('lsof -nP -t -iTCP:'.$port.' -sTCP:LISTEN 2>/dev/null',3);$pid=(int)trim(strtok($pidText,"\n")?:'0');
    if($pid<1)throw new RuntimeException('Could not identify the llama.cpp listener PID.');
    $command=$this->run('ps -p '.(int)$pid.' -o command=',3);
    if($command===''||!str_contains($command,$bin))throw new RuntimeException('The listener is not the detected llama.cpp executable; refusing to stop it.');
    $this->run('kill -TERM '.(int)$pid,3);
   }
   for($i=0;$i<30;$i++){if(!$this->port($port))return ['ok'=>true,'stopped'=>true,'message'=>'llama.cpp server stopped.'];usleep(200000);}
   throw new RuntimeException('llama.cpp server did not stop.');
  }
  if(!$this->managedProcessMatches($state)) {
   @unlink($this->llamaStateFile());
   return ['ok'=>true,'stopped'=>false,'message'=>'The saved process identity no longer matches this DCP-managed server; no process was stopped.'];
  }
  $pid=(int)($state['pid']??0);
  if($pid>0) {
   if(PHP_OS_FAMILY==='Windows')$this->run('powershell.exe -NoProfile -NonInteractive -Command "Stop-Process -Id '.$pid.' -Force -ErrorAction SilentlyContinue"',4);
   else $this->run('kill '.(int)$pid.' 2>/dev/null || true',3);
   $stopped=false;
   for($attempt=0;$attempt<30;$attempt++){if(!$this->processIdRunning($pid)){$stopped=true;break;}usleep(100000);}
   if(!$stopped)throw new RuntimeException('DCP could not confirm that its managed llama.cpp process stopped.');
  }
  if(PHP_OS_FAMILY==='Windows'&&($state['task_name']??'')!==''){$task=preg_replace('/[^A-Za-z0-9_-]/','',(string)$state['task_name']);$this->run('powershell.exe -NoLogo -NoProfile -NonInteractive -Command "Stop-ScheduledTask -TaskName '.$task.' -ErrorAction SilentlyContinue; Unregister-ScheduledTask -TaskName '.$task.' -Confirm:$false -ErrorAction SilentlyContinue"',4);}
  @unlink($this->llamaStateFile());
  return ['ok'=>true,'stopped'=>true,'message'=>'DCP-managed llama.cpp server stopped.'];
 }

 public function install(string $engine):array {
  if($engine!=='llama.cpp')throw new InvalidArgumentException('DCP bundles llama.cpp as its only local inference engine.');
  $bundled=$this->llamaBinary();
  if($bundled!==''&&is_file($bundled))return ['ok'=>true,'installed'=>true,'bundled'=>true,'binary'=>$bundled,'message'=>'The native llama.cpp runtime is bundled inside this DCP installation.'];
  throw new RuntimeException('The bundled llama.cpp runtime is missing for this platform. Reinstall the matching DCP package; DCP will not install an external engine outside its own folder.');
  if(!in_array($engine,['ollama','llama.cpp'],true))throw new InvalidArgumentException('Unsupported local AI engine.');
  throw new RuntimeException('Automatic installation is disabled. Open the Installation Assistant, copy the official installer command, and run it in the system terminal.');
  $logs=$this->storage.'/logs';if(!is_dir($logs)&&!mkdir($logs,0700,true)&&!is_dir($logs))throw new RuntimeException('Cannot create local AI log directory.');
  $log=$logs.'/local-ai-install.log';$os=PHP_OS_FAMILY;
  if($engine==='llama.cpp'&&$this->llamaBinary()!=='')return ['ok'=>true,'installed'=>true,'message'=>'llama.cpp is already installed: '.$this->llamaBinary()];
  if($engine==='ollama'&&$this->ollama()['online'])return ['ok'=>true,'installed'=>true,'reused_existing'=>true,'message'=>'A healthy Ollama service is already running; DCP will reuse it.'];
  if($engine==='ollama'&&$this->binary('ollama')!=='')return ['ok'=>true,'installed'=>true,'message'=>'Ollama is already installed.'];
  if($os==='Darwin') {
   $folder=$engine==='llama.cpp'?'llama.cpp':'ollama';
   $script=$this->root.'/installers/engines/'.$folder.'/install-macos.sh';
   if(!is_file($script))throw new RuntimeException('DCP managed installer is missing: '.$script);
   $pid=(int)$this->run('nohup /bin/bash '.escapeshellarg($script).' >> '.escapeshellarg($log).' 2>&1 < /dev/null & echo $!',5);
   if($pid<1)throw new RuntimeException('Could not start the DCP-managed runtime installer.');
  } elseif($os==='Windows') {
   $folder=$engine==='llama.cpp'?'llama.cpp':'ollama';
   $script=$this->root.'\\installers\\engines\\'.$folder.'\\install-windows.ps1';
   if(!is_file($script))throw new RuntimeException('DCP managed installer is missing: '.$script);
   $launcher=$this->storage.'/launch-local-ai-install.ps1';$scriptEsc=str_replace("'","''",$script);$logEsc=str_replace("'","''",$log);
   $body=<<<'PS'
$ErrorActionPreference = 'Stop'
Start-Transcript -Path '__LOG__' -Append
try { & '__SCRIPT__' } finally { Stop-Transcript }
PS;
   $body=str_replace(['__LOG__','__SCRIPT__'],[$logEsc,$scriptEsc],$body)."\n";
   if(file_put_contents($launcher,$body)===false)throw new RuntimeException('Could not write the Windows local AI installer launcher.');
   $pid=$this->startWindowsPowerShellScript($launcher);
   if($pid<1)throw new RuntimeException('Windows could not start the DCP-managed local AI installer.');
  } elseif($os==='Linux') {
   $folder=$engine==='llama.cpp'?'llama.cpp':'ollama';
   $script=$this->root.'/installers/engines/'.$folder.'/install-linux.sh';
   if(!is_file($script))throw new RuntimeException('DCP Linux runtime installer is missing: '.$script);
   // Engines are installed outside the DCP app into standard OS-level locations.
   $installerPrefix=$engine==='ollama'?'pkexec /bin/bash ':'/bin/bash ';$launch='nohup '.$installerPrefix.escapeshellarg($script).' >> '.escapeshellarg($log).' 2>&1 < /dev/null & echo $!';
   $pid=(int)$this->run($launch,5);
   if($pid<1)throw new RuntimeException('Could not launch the Linux runtime installer. Check Engine activity logs.');
  } else throw new RuntimeException('Unsupported operating system: '.$os);
  return ['ok'=>true,'started'=>true,'message'=>'Installer launched. Progress and any errors will appear in Engine activity.'];
 }

 private function llamaModelProfiles():array {
  return ['qwen3:0.6b'=>'tensorblock/Qwen_Qwen3-0.6B-GGUF:Q4_K_M','gemma3:1b'=>'lmstudio-community/gemma-3-1b-it-GGUF:Q4_K_M','qwen3:1.7b'=>'tensorblock/Qwen_Qwen3-1.7B-GGUF:Q4_K_M','qwen3:4b'=>'Qwen/Qwen3-4B-GGUF:Q4_K_M','llama3.2:3b'=>'bartowski/Llama-3.2-3B-Instruct-GGUF:Q4_K_M'];
 }
 private function llamaModelFileName(string $model):string {
  return ['qwen3:0.6b'=>'Qwen3-0.6B-Q4_K_M.gguf','gemma3:1b'=>'gemma-3-1b-it-Q4_K_M.gguf'][$model]??'';
 }
 private function internalGemmaModelFile():string {
  $modelsRoot=$this->modelsRoot();
  $directories=[$modelsRoot.DIRECTORY_SEPARATOR.'gguf'.DIRECTORY_SEPARATOR.'custom',$modelsRoot.DIRECTORY_SEPARATOR.'gguf'];
  $candidates=[];$validRoots=[];
  foreach($directories as $directory){if(!is_dir($directory)||is_link($directory))continue;$validRoots[]=rtrim(realpath($directory)?:$directory,DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;foreach(glob($directory.DIRECTORY_SEPARATOR.'*')?:[] as $candidate){if(!is_file($candidate)||is_link($candidate)||strtolower(pathinfo($candidate,PATHINFO_EXTENSION))!=='gguf')continue;$name=strtolower(basename($candidate));$looksGemma=str_contains($name,'gemma')&&preg_match('/(?:^|[-_.])1b(?:[-_.]|$)/',$name);$looksQ8=str_contains($name,'q8_0')||str_contains($name,'q8-0');if($looksGemma&&$looksQ8)$candidates[]=$candidate;}}
  $preferred=$directories[1].DIRECTORY_SEPARATOR.'gemma-3-1b-it-Q8_0.gguf';if(is_file($preferred)&&!is_link($preferred))$candidates[]=$preferred;
  foreach(array_unique($candidates) as $candidate){$real=realpath($candidate);$inside=false;foreach($validRoots as $prefix){if($real!==false&&str_starts_with($real,$prefix)){$inside=true;break;}}if(!$inside||$real===false||!is_file($real))continue;$size=filesize($real);if($size===false||$size<1024*1024)continue;$handle=@fopen($real,'rb');if($handle===false)continue;$header=fread($handle,24);fclose($handle);if(!is_string($header)||strlen($header)!==24||substr($header,0,4)!=='GGUF')continue;$fields=unpack('Vversion/Ptensor_count/Pmetadata_count',substr($header,4));if(!is_array($fields)||!in_array((int)$fields['version'],[2,3],true)||(int)$fields['tensor_count']<1||(int)$fields['tensor_count']>10000000||(int)$fields['metadata_count']>100000)continue;return $real;}
  return '';
 }

 private function gemmaModelFileInfo():array {
  $internal=$this->internalGemmaModelFile();
  if($internal!=='')return ['path'=>$internal,'quantization'=>'Q8_0','size'=>(int)filesize($internal),'external'=>false];
  $manual=$this->downloadsModelDirectory('llama.cpp').DIRECTORY_SEPARATOR.'gemma-3-1b-it-Q4_K_M.gguf';
  if(!is_link($manual)&&is_file($manual)&&filesize($manual)>1024*1024)return ['path'=>realpath($manual)?:$manual,'quantization'=>'Q4_K_M','size'=>(int)filesize($manual),'external'=>false];
  return ['path'=>'','quantization'=>'','size'=>0,'external'=>false];
 }
 private function llamaModelArguments(string $model):array {
  $profiles=$this->llamaModelProfiles();$profile=$profiles[$model]??'';
  if($profile==='')throw new InvalidArgumentException('This model is not enabled for llama.cpp yet.');
  $filename=$this->llamaModelFileName($model);
  if($model==='gemma3:1b'){$info=$this->gemmaModelFileInfo();if(($info['path']??'')!=='')return ['-m',(string)$info['path']];}
  if($filename!==''){$manual=$this->downloadsModelDirectory('llama.cpp').DIRECTORY_SEPARATOR.$filename;if(is_file($manual)&&!is_link($manual)&&filesize($manual)>1024*1024)return ['-m',$manual];throw new RuntimeException($model.' GGUF is not downloaded. Use Download GGUF in Local AI and save it into the root Models folder first.');}
  if($filename!=='') {
   [$repo]=explode(':',$profile,2);
   $repoPath=$this->llamaCacheDirectory().'/models--'.str_replace('/','--',$repo);
   $refFile=$repoPath.'/refs/main';
   $revision=is_file($refFile)?trim((string)file_get_contents($refFile)):'';
   if($revision!==''&&preg_match('/^[a-f0-9]{40,64}$/i',$revision)===1) {
    $modelFile=$repoPath.'/snapshots/'.$revision.'/'.$filename;
    if(is_file($modelFile)&&filesize($modelFile)>1024*1024)return ['-m',$modelFile];
   }
  }
  return ['-hf',$profile];
 }
 private function llamaPredictTokens(string $model):int {return in_array($model,['qwen3:0.6b','gemma3:1b','qwen3:1.7b'],true)?256:512;}
 private function llamaContextSize(string $model):int {
  return in_array($model,['qwen3:0.6b','gemma3:1b','qwen3:1.7b'],true)?4096:8192;
 }
 private function llamaCacheDirectory():string {
  // Hugging Face snapshots are private, device-local DCP assets too.
  $path=$this->modelsRoot().DIRECTORY_SEPARATOR.'cache'.DIRECTORY_SEPARATOR.'huggingface';
  if(!is_dir($path)&&!mkdir($path,0700,true)&&!is_dir($path))throw new RuntimeException('Could not create DCP Hugging Face model cache.');
  if(is_link($path)||!is_dir($path))throw new RuntimeException('DCP model cache is not a safe directory.');
  return $path;
 }
 private function isSameManagedLlamaModel(array $state,string $model):bool {
  return ($state['managed']??false)===true && hash_equals((string)($state['model']??''),$model);
 }
 public function startLlama(string $model):array {
  $profiles=$this->llamaModelProfiles();
  $customEntry=null;
  if(str_starts_with($model,'custom:')){$customId=substr($model,7);$customEntry=$this->customModelById($customId,$this->readCustomModels());}
  elseif(!isset($profiles[$model]))throw new InvalidArgumentException('This model is not enabled for llama.cpp yet.');
  $state=$this->llamaState();
  if($state&&($state['managed']??false)===true) {
   if($this->isSameManagedLlamaModel($state,$model)&&$this->managedProcessMatches($state)&&$this->llamaApiReady((int)$state['port']))return ['ok'=>true,'already_running'=>true,'message'=>'The requested DCP-managed llama.cpp model is already running.','model'=>$model,'base_url'=>'http://127.0.0.1:'.(int)$state['port'].'/v1','port'=>(int)$state['port']];
   $this->stop('llama.cpp');
  }
  // Do not bind a requested model name to an unrelated external llama.cpp service.
  // Leave external services untouched and start the requested model on a separate port.
  $bin=$this->llamaBinary();if($bin==='')throw new RuntimeException('The official llama CLI or legacy llama-server binary is not installed or could not be detected.');
  $unifiedLlama=preg_match('/(?:^|[\\\\\\/])llama(?:\\.exe)?$/i',$bin)===1;
  $port=$this->freePort();$os=PHP_OS_FAMILY;$log=$this->storage.'/logs/llama-server.log';if(!is_dir(dirname($log)))mkdir(dirname($log),0700,true);file_put_contents($log,'',LOCK_EX);$cache=$this->llamaCacheDirectory();if(!is_dir($cache)&&!mkdir($cache,0700,true)&&!is_dir($cache))throw new RuntimeException('Could not create the private llama.cpp model cache.');$runtime=dirname($this->llamaStateFile());if(!is_dir($runtime)&&!mkdir($runtime,0700,true)&&!is_dir($runtime))throw new RuntimeException('Could not create the managed runtime state directory.');
  $modelArgs=$customEntry?['-m',$this->customModelFilePath($customEntry)]:$this->llamaModelArguments($model);
  $chatTemplateArgs=[];
  $isQwen3=$model==='qwen3:0.6b'||($customEntry&&(stripos((string)($customEntry['name']??''),'qwen3')!==false||hash_equals('ac2d97712095a558e31573f62f466a3f9d93990898b0ec79d7c974c1780d524a',strtolower((string)($customEntry['sha256']??'')))));
  if($isQwen3){if($os==='Windows')$chatTemplateArgs=['--reasoning','off'];else $chatTemplateArgs=['--chat-template-kwargs','{"enable_thinking":false}'];}
  $args=array_merge($unifiedLlama?['serve']:[],$modelArgs,$chatTemplateArgs,['-c',(string)($customEntry?2048:$this->llamaContextSize($model)),'-n',(string)$this->llamaPredictTokens($model),'-ngl','0','--no-webui','--host','127.0.0.1','--port',(string)$port]);
  $taskName='';
  if($os==='Windows') {
   $taskName='DCP-Managed-Llama-'.$port;
   $wrapper=$this->storage.'/run-llama-server.ps1';
   $launcher=$this->storage.'/register-llama-server-task.ps1';
   $exe=str_replace("'","''",$bin);$cacheEsc=str_replace("'","''",$cache);$logEsc=str_replace("'","''",$log);
   $quoted=implode(' ',array_map(static fn($value)=>"'".str_replace("'","''",$value)."'", $args));
   $wrapperBody=<<<'PS'
$ErrorActionPreference = 'Continue'
$env:LLAMA_CACHE = '__CACHE__'
& '__EXE__' __ARGS__ *> '__LOG__'
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
PS;
   $wrapperBody=str_replace(['__CACHE__','__EXE__','__ARGS__','__LOG__'],[$cacheEsc,$exe,$quoted,$logEsc],$wrapperBody)."\n";
   if(file_put_contents($wrapper,$wrapperBody)===false)throw new RuntimeException('Could not write the managed llama.cpp runner.');
   $wrapperWin=str_replace('/','\\',$wrapper);$wrapperEsc=str_replace("'","''",$wrapperWin);$taskNameEsc=str_replace("'","''",$taskName);
   $launcherBody=<<<'PS'
$ErrorActionPreference = 'Stop'
$action = New-ScheduledTaskAction -Execute 'powershell.exe' -Argument ('-NoLogo -NoProfile -NonInteractive -ExecutionPolicy Bypass -File "' + '__WRAPPER__' + '"') -WorkingDirectory '__WORKDIR__'
$trigger = New-ScheduledTaskTrigger -Once -At (Get-Date).AddMinutes(2)
$principal = New-ScheduledTaskPrincipal -UserId ([Security.Principal.WindowsIdentity]::GetCurrent().Name) -LogonType Interactive -RunLevel Limited
Register-ScheduledTask -TaskName '__TASK__' -Action $action -Trigger $trigger -Principal $principal -Force | Out-Null
Start-ScheduledTask -TaskName '__TASK__'
Write-Output '__TASK__'
PS;
   $workDir=str_replace("'","''",dirname($bin));
   $launcherBody=str_replace(['__WRAPPER__','__WORKDIR__','__TASK__'],[$wrapperWin,$workDir,$taskNameEsc],$launcherBody)."\n";
   if(file_put_contents($launcher,$launcherBody)===false)throw new RuntimeException('Could not write the interactive llama.cpp task launcher.');
   $launched=$this->runWindowsPowerShell(['-File',$launcher],12);
   if($launched!==$taskName)throw new RuntimeException('Windows could not start the interactive DCP llama.cpp task.');
   $exePs=str_replace("'","''",$bin);
   $pid=0;for($attempt=0;$attempt<120;$attempt++){$pid=$this->windowsLlamaProcessId($port,$bin);if($pid>0)break;usleep(500000);}
   if($pid<1){try{$this->runWindowsPowerShell(['-Command',"Unregister-ScheduledTask -TaskName '".str_replace("'","''",$taskName)."' -Confirm:$false -ErrorAction SilentlyContinue"],4);}catch(Throwable $ignored){}throw new RuntimeException('Windows did not expose the interactive DCP llama-server process. Check the llama.cpp runtime log.');}
  } else {
   $command=escapeshellarg($bin);foreach($args as $arg)$command.=' '.escapeshellarg($arg);
   $dyldPaths=$os==='Darwin'?array_values(array_filter([dirname($bin),(string)(getenv('DYLD_LIBRARY_PATH')?:'')])):[];$dyldEnv=$dyldPaths?'DYLD_LIBRARY_PATH='.escapeshellarg(implode(PATH_SEPARATOR,$dyldPaths)).' ':'';
   $pid=(int)$this->run('nohup env '.$dyldEnv.'LLAMA_CACHE='.escapeshellarg($cache).' '.$command.' > '.escapeshellarg($log).' 2>&1 < /dev/null & echo $!',5);
   if($pid<1)throw new RuntimeException('Could not launch llama.cpp. Check the DCP Engine activity log.');
  }
  $state=['port'=>$port,'pid'=>$pid,'binary'=>$bin,'model'=>$model,'managed'=>true,'task_name'=>$taskName,'started_at'=>date(DATE_ATOM)];
  if(file_put_contents($this->llamaStateFile(),json_encode($state,JSON_UNESCAPED_SLASHES),LOCK_EX)===false)throw new RuntimeException('Could not persist the managed llama-server process identity.');
  if(!$this->managedProcessMatches($state)){@unlink($this->llamaStateFile());throw new RuntimeException('The launched llama.cpp process identity could not be verified.');}
  // Intel Macs can take longer to map a GGUF into memory; allow up to 60 seconds.
  $ready=false;for($attempt=0;$attempt<120;$attempt++){if($this->llamaApiReady($port)){$ready=true;break;}usleep(500000);}
  if(!$ready) {
   try{$this->stop('llama.cpp');}catch(Throwable $cleanupError){}
   throw new RuntimeException('The managed llama.cpp process started but its OpenAI-compatible API did not become ready within 60 seconds. Check the llama.cpp runtime log.');
  }
  return ['ok'=>true,'started'=>true,'message'=>'llama.cpp is ready on an available loopback port.','model'=>$model,'base_url'=>'http://127.0.0.1:'.$port.'/v1','port'=>$port,'pid'=>$pid];
 }

 public function pull(string $model):array {
  $allowed=array_column($this->catalog,'id');
  if(!in_array($model,$allowed,true))throw new InvalidArgumentException('Model is not in the approved DCP model catalogue.');
  $result=$this->startLlama($model);
  $result['downloaded_to']=$this->llamaCacheDirectory();
  $result['message']='The model is stored in the root Models folder and is ready through the local llama.cpp API.';
  return $result;
 }

}
