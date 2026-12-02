<?php
declare(strict_types=1);
final class ManualInstallAssistantService {
 public static function context():array {
  $platformRoot=realpath(dirname(__DIR__,2))?:dirname(__DIR__,2);
  $root=dirname($platformRoot);
  $modelsRoot=$root.DIRECTORY_SEPARATOR.'Models'.DIRECTORY_SEPARATOR.(PHP_OS_FAMILY==='Darwin'?'macOS':(PHP_OS_FAMILY==='Windows'?'Windows':'Linux'));
  $windows=PHP_OS_FAMILY==='Windows';$windowsRoot=rtrim(getenv('ProgramFiles')?:'C:\\Program Files',"\\\\/");$windowsHome=rtrim(getenv('USERPROFILE')?:'',"\\\\/");$localAppData=rtrim(getenv('LOCALAPPDATA')?:($windowsHome.DIRECTORY_SEPARATOR.'AppData'.DIRECTORY_SEPARATOR.'Local'),"\\\\/");
  return ['os'=>PHP_OS_FAMILY,'architecture'=>php_uname('m'),'platform_root'=>$platformRoot,'model_store_root'=>$modelsRoot,'home'=>PHP_OS_FAMILY==='Windows'?(getenv('USERPROFILE')?:''):(getenv('HOME')?:''),'agent_install_root'=>$windows?$localAppData.DIRECTORY_SEPARATOR.'DCP'.DIRECTORY_SEPARATOR.'agent-install':(getenv('HOME')?:'').'/.cache/dcp/agent-install','system_agent_installer_unix'=>$root.'/Installers/agents/install-agent-system-unix.sh','legacy_agent_cleanup_unix'=>$root.'/Installers/agents/cleanup-legacy-unix.sh','system_agent_installer_windows'=>$root.DIRECTORY_SEPARATOR.'Installers'.DIRECTORY_SEPARATOR.'agents'.DIRECTORY_SEPARATOR.'install-agent-system-windows.ps1','ollama_installer_unix'=>$root.'/Installers/engines/ollama/install-linux.sh','ollama_installer_macos'=>$root.'/Installers/engines/ollama/install-macos.sh','ollama_installer_windows'=>$root.DIRECTORY_SEPARATOR.'Installers'.DIRECTORY_SEPARATOR.'engines'.DIRECTORY_SEPARATOR.'ollama'.DIRECTORY_SEPARATOR.'install-windows.ps1','llama_installer_unix'=>$root.'/Installers/engines/llama.cpp/install-linux.sh','llama_installer_macos'=>$root.'/Installers/engines/llama.cpp/install-macos.sh','llama_installer_windows'=>$root.DIRECTORY_SEPARATOR.'Installers'.DIRECTORY_SEPARATOR.'engines'.DIRECTORY_SEPARATOR.'llama.cpp'.DIRECTORY_SEPARATOR.'install-windows.ps1','system_node_installer_linux'=>$root.'/Installers/prerequisites/node/install-system-linux.sh','system_node_installer_macos'=>$root.'/Installers/prerequisites/node/install-macos.sh','system_node_installer_windows'=>$root.DIRECTORY_SEPARATOR.'Installers'.DIRECTORY_SEPARATOR.'prerequisites'.DIRECTORY_SEPARATOR.'node'.DIRECTORY_SEPARATOR.'install-windows.ps1','agent_global_root'=>$windows?$windowsRoot.DIRECTORY_SEPARATOR.'DiGiPL'.DIRECTORY_SEPARATOR.'Agents':'/opt/DiGiPL/Agents','agent_install_scope'=>'system-wide packages; user-session processes','agent_provider_catalog'=>[['id'=>'desktop-commander','package'=>'@wonderwhy-er/desktop-commander','channel'=>'latest','minimum_node'=>'22.12.0'],['id'=>'deepseek-harness','package'=>'@deepseek-ai/dsh','channel'=>'latest','minimum_node'=>'24.9.0','upstream_status'=>'developer-preview']]];
 }
 public static function openTerminal():array {
  $os=PHP_OS_FAMILY;$command='';
  if($os==='Windows') {
   $ps='$ErrorActionPreference="Stop"; if(Get-Command wt.exe -ErrorAction SilentlyContinue){Start-Process -FilePath "wt.exe" -Verb RunAs}else{Start-Process -FilePath "powershell.exe" -Verb RunAs -ArgumentList "-NoExit"}; Write-Output "Terminal opened with administrator approval."';
   $encoded=base64_encode(mb_convert_encoding($ps,'UTF-16LE','UTF-8'));
   exec('powershell.exe -NoLogo -NoProfile -NonInteractive -EncodedCommand '.escapeshellarg($encoded).' >NUL 2>&1',$out,$code);
   if($code!==0)throw new RuntimeException('Could not open an elevated Windows Terminal. Open Windows Terminal as Administrator and paste the copied command.');
   return ['ok'=>true,'message'=>'Administrator terminal opened. Paste the copied command there.'];
  }
  if($os==='Darwin')$command='/usr/bin/open -a Terminal';
  elseif($os==='Linux') {
   foreach(['x-terminal-emulator','gnome-terminal','konsole','xfce4-terminal','xterm'] as $candidate){$found=trim((string)shell_exec('command -v '.escapeshellarg($candidate).' 2>/dev/null'));if($found!==''){$command=escapeshellarg($found);break;}}
   if($command==='')throw new RuntimeException('No desktop terminal application was found. Open Terminal from the Ubuntu applications menu.');
  } else throw new RuntimeException('Native terminal launch is unsupported on this operating system.');
  exec('nohup '.$command.' >/dev/null 2>&1 < /dev/null &',$out,$code);
  if($code!==0)throw new RuntimeException('Could not open the native terminal.');
  return ['ok'=>true,'message'=>'Native terminal opened. Paste the copied command there.'];
 }
 public static function openBrowser(string $target):array {
  if(!in_array($target,['dsh','dcp'],true))throw new InvalidArgumentException('Unsupported browser destination.');
  $url=$target==='dcp'?'http://127.0.0.1:60776/':'http://127.0.0.1:3080';$os=PHP_OS_FAMILY;
  if($os==='Windows'){
   $ps='$ErrorActionPreference="Stop"; Start-Process -FilePath '."'".$url."'";$encoded=base64_encode(mb_convert_encoding($ps,'UTF-16LE','UTF-8'));$cmd='powershell.exe -NoLogo -NoProfile -NonInteractive -EncodedCommand '.escapeshellarg($encoded);exec($cmd.' >NUL 2>&1',$out,$code);
   if(($code??0)!==0)throw new RuntimeException('Windows could not open the browser URL.');
  }elseif($os==='Darwin'){
   exec('/usr/bin/open '.escapeshellarg($url).' >/dev/null 2>&1',$out,$code);
   if(($code??0)!==0)throw new RuntimeException('macOS could not hand the URL to the default browser.');
  }else{
   if(!getenv('DISPLAY')&&!getenv('WAYLAND_DISPLAY'))throw new RuntimeException('No graphical desktop session is available. Start DCP from the Ubuntu desktop session, not an SSH/headless shell.');
   $browser='';$browserNames=['firefox','firefox-esr','chromium','chromium-browser','google-chrome-stable','google-chrome','microsoft-edge','brave-browser','brave'];
   foreach($browserNames as $candidate){$found=trim((string)shell_exec('command -v '.escapeshellarg($candidate).' 2>/dev/null'));if($found!==''){$browser=$found;break;}}
   if($browser==='')throw new RuntimeException('No supported browser executable was found. Install Firefox, Chromium, Chrome, Edge or Brave, then retry.');
   $launch='nohup '.escapeshellarg($browser).' --new-window '.escapeshellarg($url).' >/dev/null 2>&1 < /dev/null & echo $!';
   exec($launch,$launchOutput,$code);$pid=(int)trim((string)($launchOutput[0]??''));
   if(($code??0)!==0||$pid<2)throw new RuntimeException('The browser launch command could not be started.');
   usleep(250000);
   $probe='ps -p '.(int)$pid.' -o comm= 2>/dev/null';$process=trim((string)shell_exec($probe));
   if($process===''){
    $name=basename($browser);$probe='pgrep -x '.escapeshellarg($name).' >/dev/null 2>&1';exec($probe,$unused,$probeCode);
    if(($probeCode??1)!==0)throw new RuntimeException('The browser process did not remain running after launch. Check the desktop session and browser installation.');
   }
  }
  return ['ok'=>true,'url'=>$url,'message'=>$target==='dcp'?'Opened DCP in the installed browser.':'Opened the DSH browser interface. Complete its own service sign-in if requested.'];
 }
}
