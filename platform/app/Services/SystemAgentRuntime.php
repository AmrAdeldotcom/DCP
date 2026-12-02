<?php
declare(strict_types=1);

/**
 * Discovers and controls independent system-wide external agent packages.
 * DCP owns only the provider adapter and integration metadata; upstream owns
 * the agent binaries, package lifecycle and account authentication.
 */
final class SystemAgentRuntime {
 private const PROVIDERS=[
  'desktop-commander'=>['name'=>'Desktop Commander Remote','package'=>'@wonderwhy-er/desktop-commander','bin'=>'desktop-commander','min_node'=>'22.12.0','args'=>['remote'],'health_url'=>null,'auth'=>'desktop-commander'],
  'deepseek-harness'=>['name'=>'DeepSeek Harness','package'=>'@deepseek-ai/dsh','bin'=>'dsh','min_node'=>'24.9.0','args'=>['web','--no-open'],'health_url'=>'http://127.0.0.1:3080','auth'=>null],
 ];
 private static function home():string{return PHP_OS_FAMILY==='Windows'?(getenv('USERPROFILE')?:sys_get_temp_dir()):(getenv('HOME')?:sys_get_temp_dir());}
 private static function programFiles():string{return getenv('ProgramFiles')?:'C:\\Program Files';}
 private static function nodeCandidates():array {
  if(PHP_OS_FAMILY==='Windows')return [self::programFiles().'\\nodejs\\node.exe',self::programFiles().'\\DiGiPL\\Node\\current\\bin\\node.exe','C:\\Program Files (x86)\\nodejs\\node.exe'];
  return ['/opt/DiGiPL/Node/current/bin/node','/usr/local/bin/node','/usr/bin/node','/opt/homebrew/bin/node','/opt/local/bin/node'];
 }
 private static function node():string {
  $candidates=self::nodeCandidates();$path=self::commandPath('node');if($path!=='')$candidates[]=$path;
  foreach(array_unique($candidates) as $candidate){if($candidate===''||!is_file($candidate)||(PHP_OS_FAMILY!=='Windows'&&!is_executable($candidate)))continue;$resolved=realpath($candidate)?:$candidate;$home=rtrim(self::home(),'/\\\\');if(PHP_OS_FAMILY!=='Windows'&&str_starts_with($resolved,$home.'/'))continue;$o=[];$code=1;exec(escapeshellarg($candidate).' --version 2>&1',$o,$code);if($code===0&&preg_match('/^v?(\d+\.\d+\.\d+)$/',trim((string)($o[0]??'')),$m))return $candidate;}
  return '';
 }
 private static function nodeVersion():string{$node=self::node();if($node==='')return ''; $o=[];$c=1;exec(escapeshellarg($node).' --version 2>&1',$o,$c);return $c===0?ltrim(trim(implode("\n",$o)),'v'):'';}
 private static function commandPath(string $name):string{$o=[];$c=1;if(PHP_OS_FAMILY==='Windows'){exec('where '.escapeshellarg($name).' 2>NUL',$o,$c);}else{exec('command -v '.escapeshellarg($name).' 2>/dev/null',$o,$c);}return $c===0?trim((string)($o[0]??'')):'';}
 private static function agentsRoot():string{return PHP_OS_FAMILY==='Windows'?self::programFiles().'\\DiGiPL\\Agents':'/opt/DiGiPL/Agents';}
 private static function globalNodeModules():string{return PHP_OS_FAMILY==='Windows'?self::agentsRoot().'\\node_modules':self::agentsRoot().'/lib/node_modules';}
 private static function packagePath(array $p):string{$path=self::globalNodeModules().DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$p['package']);$manifest=$path.DIRECTORY_SEPARATOR.'package.json';if(!is_file($manifest)||is_link($manifest))return ''; $m=json_decode((string)file_get_contents($manifest),true);return is_array($m)&&($m['name']??'')===$p['package']?$path:'';}
 private static function packageVersion(string $path):string{$m=json_decode((string)@file_get_contents($path.DIRECTORY_SEPARATOR.'package.json'),true);return is_array($m)?(string)($m['version']??''):'';}
 private static function executable(array $p):string{return self::agentsRoot().(PHP_OS_FAMILY==='Windows'?'\\'.$p['bin'].'.cmd':'/bin/'.$p['bin']);}
 private static function statePaths(string $id):array{$dir=PHP_OS_FAMILY==='Windows'?(getenv('LOCALAPPDATA')?:self::home()).'\\DCP\\agent-install':self::home().'/.cache/dcp/agent-install';return [$dir.DIRECTORY_SEPARATOR.$id.'.log',$dir.DIRECTORY_SEPARATOR.$id.'.state'];}
 private static function processMatches(string $id):array {
  $p=self::PROVIDERS[$id];$needles=[$p['package'],self::executable($p)];
  if($id==='deepseek-harness')$needles[]='/Applications/DeepSeek Harness.app/Contents/Resources/resources/dsh-runtime/';
  $found=[];
  if(PHP_OS_FAMILY==='Windows'){$ps='Get-CimInstance Win32_Process | Where-Object { $c=$_.CommandLine; '.implode(' -or ',array_map(static fn($n)=>'$c -like '.("'*".str_replace("'","''",$n)."*'"),$needles)).' } | Select-Object ProcessId,CommandLine | ConvertTo-Json -Compress';$o=[];exec('powershell.exe -NoLogo -NoProfile -NonInteractive -Command '.escapeshellarg($ps).' 2>NUL',$o);$decoded=json_decode(implode("\n",$o),true);foreach(is_array($decoded)?(array_is_list($decoded)?$decoded:[$decoded]):[] as $row)if(is_array($row)&&isset($row['ProcessId']))$found[]=['pid'=>(int)$row['ProcessId'],'command'=>(string)($row['CommandLine']??'')];return $found;}
  $o=[];exec('ps -axo pid=,stat=,args= 2>/dev/null',$o);foreach($o as $line){if(!preg_match('/^\s*(\d+)\s+([^\s]+)\s+(.*)$/',$line,$m))continue;$pid=(int)$m[1];$state=$m[2];$cmd=$m[3];if($pid===getmypid()||str_contains($cmd,'grep ')||preg_match('/^[TtZ]/',$state))continue;foreach($needles as $needle)if($needle!==''&&str_contains($cmd,$needle)){if($id==='deepseek-harness'&&!str_contains($cmd,'web')&&!str_contains($cmd,'dsh-runtime'))continue;$found[]=['pid'=>$pid,'command'=>$cmd];break;}}
  return $found;
 }
 private static function health(string $url):array{$ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>1,CURLOPT_TIMEOUT=>2,CURLOPT_FOLLOWLOCATION=>false]);curl_exec($ch);$err=curl_errno($ch);$code=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);return ['ok'=>$err===0&&$code>=200&&$code<400,'http_status'=>$code,'error'=>$err];}
 public static function nodeStatus():array{$node=self::node();$version=self::nodeVersion();$npm=PHP_OS_FAMILY==='Windows'?self::commandPath('npm.cmd'):self::commandPath('npm');if($npm===''&&$node!==''){$candidate=dirname($node).(PHP_OS_FAMILY==='Windows'?'\\npm.cmd':'/npm');if(is_file($candidate))$npm=$candidate;}return ['available'=>$node!==''&&$version!=='','path'=>$node,'version'=>$version,'npm_path'=>$npm,'npm_root'=>self::globalNodeModules()];}
 public static function status(string $id):array {
  if(!isset(self::PROVIDERS[$id]))throw new InvalidArgumentException('Unknown external agent provider.');
  $p=self::PROVIDERS[$id];$node=self::node();$nodeVersion=self::nodeVersion();$package=self::packagePath($p);$version=$package!==''?self::packageVersion($package):'';$bin=self::executable($p);$binExists=is_file($bin);$minNode=version_compare($nodeVersion,$p['min_node'],'>=');$installed=$package!==''&&$binExists&&$minNode;$processes=self::processMatches($id);$processRunning=count($processes)>0;$health=$p['health_url']?self::health($p['health_url']):['ok'=>false,'http_status'=>0,'error'=>0];$running=$processRunning;$authFile=self::home().'/.desktop-commander-device/device.json';$auth=$id==='desktop-commander'&&is_file($authFile)&&!is_link($authFile);[$log,$stateFile]=self::statePaths($id);$state=is_file($stateFile)?(json_decode((string)file_get_contents($stateFile),true)?:[]):[];$age=time()-(strtotime((string)($state['updated_at']??''))?:0);$installing=($state['status']??'')==='running'&&$age<1800;
  if($installing)$detail='Installing: '.(string)($state['stage']??'Preparing official package installation');
  elseif(!$minNode)$detail='System Node.js '.($nodeVersion?:'not found').' does not meet the official minimum '.$p['min_node'].'.';
  elseif(!$installed)$detail=$p['name'].' is not installed in the system-wide global npm prefix '.self::globalNodeModules().'.';
  elseif($id==='deepseek-harness'&&$running&&$health['ok'])$detail='DeepSeek Harness process and local Web UI are healthy (HTTP '.$health['http_status'].'). Authentication/provider setup remains owned by DSH.';
  elseif($id==='desktop-commander'&&$running)$detail='Desktop Commander Remote process is running. Device authorization and the external AI app OAuth connection are separate checks.';
  elseif($installed)$detail='Official package '.$p['package'].'@'.$version.' is installed system-wide. Start the agent as the logged-in user.';
  else $detail='Installed package detected; service is not running.';
  return ['id'=>$id,'name'=>$p['name'],'installed'=>$installed,'managed'=>$installed,'package'=>$p['package'],'package_version'=>$version,'package_path'=>$package,'global_npm_root'=>self::globalNodeModules(),'executable'=>$bin,'node'=>['path'=>$node,'version'=>$nodeVersion,'minimum'=>$p['min_node'],'compatible'=>$minNode],'running'=>$running,'process_running'=>$processRunning,'processes'=>$processes,'connected'=>$id==='deepseek-harness'?($processRunning&&$health['ok']):false,'authenticated'=>false,'device_authorized'=>$auth,'auth_session_present'=>$auth,'auth_state'=>$id==='desktop-commander'?($auth?'device_authorized':'device_authorization_required'):'managed_by_agent','health'=>$health,'listener_ready'=>$id==='deepseek-harness'?($processRunning&&$health['ok']):false,'http_status'=>(int)$health['http_status'],'url'=>$p['health_url'],'installing'=>$installing,'install_stage'=>(string)($state['stage']??''),'install_status'=>(string)($state['status']??''),'install_log'=>is_file($log)?mb_substr((string)file_get_contents($log),-4000):'','detail'=>$detail,'capabilities'=>$id==='desktop-commander'?['remote-files','remote-process']:['agent.tasks','web-ui'],'integration'=>$id==='desktop-commander'?'remote-device-connector':'agent-web-ui'];
 }
 public static function install(string $id):array {
  if(!isset(self::PROVIDERS[$id]))throw new InvalidArgumentException('Unknown external agent provider.');
  $s=self::status($id);if($s['installed'])return ['ok'=>true,'already_installed'=>true,'message'=>$s['name'].' '.$s['package_version'].' is already installed system-wide.'];
  if($s['installing'])return ['ok'=>true,'started'=>true,'message'=>'System-wide installation is already running: '.$s['install_stage']];
  [$log,$state]=self::statePaths($id);$dir=dirname($log);if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new RuntimeException('Cannot create agent installer log directory.');
  $platform=dirname(__DIR__,2);$home=self::home();$script=$platform.'/../Installers/agents/install-agent-system-unix.sh';
  if(PHP_OS_FAMILY==='Windows'){$script=$platform.'\\..\\Installers\\agents\\install-agent-system-windows.ps1';if(!is_file($script))throw new RuntimeException('System-wide Windows agent installer is missing.');$args='-NoLogo -NoProfile -ExecutionPolicy Bypass -File "'.$script.'" -Agent "'.$id.'" -Log "'.$log.'" -State "'.$state.'" -UserHome "'.$home.'"';$ps='$p=Start-Process -FilePath "powershell.exe" -ArgumentList '."'".str_replace("'","''",$args)."'".' -Verb RunAs -WindowStyle Hidden -PassThru; [Console]::Out.Write($p.Id)';$o=[];$c=1;exec('powershell.exe -NoLogo -NoProfile -NonInteractive -Command '.escapeshellarg($ps),$o,$c);$pid=(int)($o[0]??0);if($c!==0||$pid<1)throw new RuntimeException('Windows administrator approval was cancelled or installer failed to start.');return ['ok'=>true,'started'=>true,'pid'=>$pid,'message'=>'System-wide official '.$s['name'].' installer started after Windows administrator approval.'];}
  if(!is_file($script))throw new RuntimeException('System-wide Unix agent installer is missing.');
  $uid=function_exists('posix_getuid')?posix_getuid():(int)trim((string)shell_exec('id -u'));$gid=function_exists('posix_getgid')?posix_getgid():(int)trim((string)shell_exec('id -g'));$inner='nohup /bin/bash '.escapeshellarg($script).' '.escapeshellarg($id).' '.escapeshellarg($log).' '.escapeshellarg($state).' '.escapeshellarg($platform).' '.escapeshellarg($home).' '.(int)$uid.' '.(int)$gid.' > '.escapeshellarg($log.'.elevated').' 2>&1 < /dev/null & echo $!';
  if(PHP_OS_FAMILY==='Linux'){$pkexec=self::commandPath('pkexec');$o=[];$c=1;$pkexecError='';if($pkexec!==''){exec(escapeshellarg($pkexec).' /bin/bash -c '.escapeshellarg($inner).' 2>&1',$o,$c);$pkexecError=trim(implode(' ',$o));}if($pkexec!==''&&$c===0){$pid=(int)($o[0]??0);}else{if($pkexec!==''&&!str_contains(strtolower($pkexecError),'controlling terminal')&&!str_contains(strtolower($pkexecError),'no authentication agent')&&!str_contains(strtolower($pkexecError),'authentication agent'))throw new RuntimeException('System-wide installation was not authorized: '.$pkexecError);$askpass=self::commandPath('zenity');if($askpass==='')$askpass=self::commandPath('kdialog');if($askpass==='')throw new RuntimeException('No graphical administrator authentication agent is available. Install a Polkit authentication agent or run the copied sudo command from a terminal.');$askpassFile=tempnam(sys_get_temp_dir(),'dcp-askpass-');if($askpassFile===false)throw new RuntimeException('Could not create a temporary administrator prompt helper.');$askpassBody=str_contains($askpass,'kdialog')?"#!/bin/sh\\nexec ".escapeshellarg($askpass).' --password "DCP system-wide agent installation"':"#!/bin/sh\\nexec ".escapeshellarg($askpass).' --password --title="DCP system-wide agent installation" --text="Enter your Ubuntu password to install the official agent package system-wide."';file_put_contents($askpassFile,$askpassBody."\\n");chmod($askpassFile,0700);$o=[];$c=1;exec('SUDO_ASKPASS='.escapeshellarg($askpassFile).' sudo -A /bin/bash -c '.escapeshellarg($inner).' 2>&1',$o,$c);@unlink($askpassFile);if($c!==0)throw new RuntimeException('System-wide installation was not authorized: '.trim(implode(' ',$o)));$pid=(int)($o[0]??0);}}
  elseif(PHP_OS_FAMILY==='Darwin'){$quoted=str_replace(['\\','"'],['\\\\','\\"'],$inner);$o=[];$c=1;exec('osascript -e '.escapeshellarg('do shell script "'.$quoted.'" with administrator privileges').' 2>&1',$o,$c);if($c!==0)throw new RuntimeException('macOS administrator authorization was cancelled: '.trim(implode(' ',$o)));$pid=(int)trim((string)($o[0]??''));}
  else throw new RuntimeException('Unsupported operating system.');
  if($pid<1)throw new RuntimeException('Elevated installer did not return a process ID.');
  return ['ok'=>true,'started'=>true,'pid'=>$pid,'message'=>'System-wide official '.$s['name'].' installation started after OS administrator approval.'];
 }
 public static function start(string $id):array {
  if(!isset(self::PROVIDERS[$id]))throw new InvalidArgumentException('Unknown external agent provider.');
  $s=self::status($id);if(!$s['installed'])throw new RuntimeException('Install the official system-wide '.$s['name'].' package first.');if($s['running'])return ['ok'=>true,'already_running'=>true,'message'=>$s['name'].' is already running.'];
  [$log]=self::statePaths($id);$bin=$s['executable'];
  if(PHP_OS_FAMILY==='Windows'){$args=$id==='desktop-commander'?'remote':'web --no-open';$ps='$env:Path='."'".str_replace("'","''",dirname(self::node()).';'.self::agentsRoot().';'.(getenv('PATH')?:''))."'".'; $p=Start-Process -FilePath "cmd.exe" -ArgumentList '."'".'/c ""'.$bin.'" '.$args.' >> "'.$log.'.run" 2>&1'."'".' -WindowStyle Hidden -PassThru; [Console]::Out.Write($p.Id)';$o=[];$c=1;exec('powershell.exe -NoLogo -NoProfile -NonInteractive -Command '.escapeshellarg($ps),$o,$c);$pid=(int)($o[0]??0);}
  else{$args=$id==='desktop-commander'?'remote':'web --no-open';$run='export PATH='.escapeshellarg(dirname(self::node()).':'.self::agentsRoot().'/bin:/usr/local/bin:'.(getenv('PATH')?:'/usr/bin:/bin')).'; exec '.escapeshellarg($bin).' '.$args.' >> '.escapeshellarg($log.'.run').' 2>&1';$o=[];$c=1;exec('nohup /bin/bash -lc '.escapeshellarg($run).' >/dev/null 2>&1 < /dev/null & echo $!',$o,$c);$pid=(int)($o[0]??0);}
  if($pid<1)throw new RuntimeException('Could not start '.$s['name'].' as the current logged-in user.');
  return ['ok'=>true,'started'=>true,'pid'=>$pid,'message'=>'Started the official system-wide '.$s['name'].' package as the logged-in user.'];
 }
 public static function stop(string $id):array {
  if(!isset(self::PROVIDERS[$id]))throw new InvalidArgumentException('Unknown external agent provider.');
  $processes=self::processMatches($id);$stopped=0;foreach($processes as $p){$pid=(int)$p['pid'];if($pid<2||$pid===getmypid())continue;if(PHP_OS_FAMILY==='Windows'){exec('taskkill /PID '.$pid.' /T /F 2>NUL');}else{exec('kill -TERM '.$pid.' 2>/dev/null');}$stopped++;}
  return ['ok'=>true,'stopped'=>true,'count'=>$stopped,'message'=>'Stop signal sent to '.$stopped.' matching '.$id.' process(es).'];
 }
}
