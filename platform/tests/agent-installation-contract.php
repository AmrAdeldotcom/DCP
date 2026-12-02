<?php
declare(strict_types=1);
$root=dirname(__DIR__,2);
$unix=(string)file_get_contents($root.'/Installers/agents/install-agent-system-unix.sh');
$win=(string)file_get_contents($root.'/Installers/agents/install-agent-system-windows.ps1');
$nodeUnix=(string)file_get_contents($root.'/Installers/prerequisites/node/install-unix.sh');
$nodeLinux=(string)file_get_contents($root.'/Installers/prerequisites/node/install-system-linux.sh');
$nodeMac=(string)file_get_contents($root.'/Installers/prerequisites/node/install-macos.sh');
$nodeWin=(string)file_get_contents($root.'/Installers/prerequisites/node/install-windows.ps1');
$runtime=(string)file_get_contents($root.'/platform/app/Services/SystemAgentRuntime.php');
$service=(string)file_get_contents($root.'/platform/app/Services/AgentService.php');
$ui=(string)file_get_contents($root.'/platform/public/assets/app.js');
$manual=(string)file_get_contents($root.'/platform/app/Services/ManualInstallAssistantService.php');
$dc=json_decode((string)file_get_contents($root.'/platform/plugins/agents/desktop-commander/plugin.json'),true);
$dsh=json_decode((string)file_get_contents($root.'/platform/plugins/agents/deepseek-harness/plugin.json'),true);
$checks=[
 'Unix installer installs official DC package from latest upstream npm channel'=>str_contains($unix,"@wonderwhy-er/desktop-commander@latest"),
 'Unix installer installs official DSH package from latest upstream npm channel'=>str_contains($unix,"@deepseek-ai/dsh@latest"),
 'Both agent packages are installed in a system-wide npm prefix'=>str_contains($unix,"ROOT='/opt/DiGiPL'")&&str_contains($unix,'AGENT_ROOT="$ROOT/Agents"')&&str_contains($unix,'--global --prefix "$AGENT_ROOT"'),
 'Unix installer verifies package identity, version and global executable'=>str_contains($unix,'INSTALLED_NAME=')&&str_contains($unix,'INSTALLED_VERSION=')&&str_contains($unix,'[ -x "$BIN" ]'),
 'Unix installer checks each official Node engine minimum without pinning agent versions'=>str_contains($unix,"MIN_NODE='22.12.0'")&&str_contains($unix,"MIN_NODE='24.9.0'")&&str_contains($unix,'process.argv[2]'),
 'Unix installer uses the shared system-wide Node runtime and does not create a DCP-private runtime'=>str_contains($unix,'NODE_ROOT="$ROOT/Node"')&&str_contains($unix,'current/bin/node')&&!str_contains($unix,'DCP/runtimes'),
 'Node Unix installer uses official checksum manifest and system-wide install path'=>str_contains($nodeUnix,'SHASUMS256.txt')&&str_contains($nodeUnix,'sha256sum')&&str_contains($nodeUnix,'/opt/DiGiPL/Node'),
 'Node Unix installer reuses a complete matching runtime and preserves incomplete directories'=>str_contains($nodeUnix,'Reusing existing verified Node runtime directory')&&str_contains($nodeUnix,'Preserved incomplete Node runtime at')&&str_contains($nodeUnix,'/usr/local/bin/$name'),
 'Linux and macOS Node wrappers call the shared native Unix installer'=>str_contains($nodeLinux,'install-unix.sh')&&str_contains($nodeMac,'install-unix.sh'),
 'Node Unix installer supports Linux and macOS with architecture and glibc checks'=>str_contains($nodeUnix,'Linux)')&&str_contains($nodeUnix,'Darwin)')&&str_contains($nodeUnix,'glibc 2.28+'),
 'Windows agent installer installs both official npm packages globally'=>str_contains($win,"@wonderwhy-er/desktop-commander@latest")&&str_contains($win,"@deepseek-ai/dsh@latest")&&str_contains($win,'--global --prefix $AgentsRoot'),
 'Windows installer checks official Node minimum and package executable'=>str_contains($win,"[version]'22.12.0'")&&str_contains($win,"[version]'24.9.0'")&&str_contains($win,'$Binary=Join-Path $AgentsRoot'),
 'Linux installer falls back to a temporary graphical sudo askpass when no Polkit agent is available'=>str_contains($runtime,'SUDO_ASKPASS=')&&str_contains($runtime,'sudo -A')&&str_contains($runtime,'zenity')&&str_contains($runtime,'@unlink($askpassFile)'),
 'Windows Node installer verifies official SHA-256 and avoids nested elevation'=>str_contains($nodeWin,'Get-FileHash -LiteralPath $Msi -Algorithm SHA256')&&str_contains($nodeWin,'if($isAdmin)'),
 'SystemAgentRuntime uses the system-wide npm prefix and supports both upstream agents'=>str_contains($runtime,"'/opt/DiGiPL/Agents'")&&str_contains($runtime,'@wonderwhy-er/desktop-commander')&&str_contains($runtime,'@deepseek-ai/dsh'),
 'SystemAgentRuntime checks official minimum Node versions instead of a hard-coded Node patch'=>str_contains($runtime,"'22.12.0'")&&str_contains($runtime,"'24.9.0'")&&str_contains($runtime,'version_compare'),
 'DSH connected status requires a recognized process and a healthy local Web UI'=>str_contains($runtime,'$processRunning&&$health[\'ok\']')&&str_contains($runtime,'127.0.0.1:3080'),
 'Desktop Commander authentication remains separate from process-running state'=>str_contains($runtime,'device_authorization_required')&&str_contains($runtime,'remote-device-connector'),
 'AgentService discovers all agent plugins without a hard-coded DC/DSH allow-list'=>!str_contains($service,'in_array($id,')&&str_contains($service,"byType('agent')"),
 'Installer modal provides DC install/start/device verification steps'=>str_contains($ui,'Install Desktop Commander Remote system-wide')&&str_contains($ui,'Start Desktop Commander Remote')&&str_contains($ui,'Verify device authorization'),
 'Installer modal exposes official global npm install commands and shared Node prerequisite before both agents'=>str_contains($ui,'agentOfficialInstallCommand')&&str_contains($ui,'install --global --prefix')&&str_contains($ui,'system_node_installer_linux')&&str_contains($ui,'system_node_installer_macos'),
 'Agent status UI does not recursively poll installer state or fetch unrelated usage panels'=>!str_contains($ui,'setTimeout(loadAgents,1800)')&&!str_contains($ui,'refreshDesktopCommanderUsage();refreshDshUsage()')&&!str_contains($ui,'Checking account…')&&!str_contains($ui,'Reading local usage…'),
 'External agent launch uses official DSH web command without custom flags'=>str_contains($runtime,"'args'=>['web']")&&!str_contains($runtime,'web --no-open'),
 'DCP Python prerequisite is documented only for isolated DCP runtime'=>str_contains((string)file_get_contents($root.'/Installers/prerequisites/python/install-venv-linux.sh'),'isolated DCP runtime only')&&!str_contains((string)file_get_contents($root.'/Installers/prerequisites/python/install-venv-linux.sh'),'DSH SDK'),
 'Installer modal provides DSH install/start/health/browser steps'=>str_contains($ui,'Install DeepSeek Harness system-wide')&&str_contains($ui,'Start DeepSeek Harness Web agent')&&str_contains($ui,'Open DeepSeek Harness')&&str_contains($ui,'verifyDshInstalled'),
 'Installer modal uses the native Windows and Unix system installers'=>str_contains($ui,'system_agent_installer_windows')&&str_contains($ui,'system_agent_installer_unix'),
 'Installer context exposes all OS-specific system Node installers and the global agent prefix'=>str_contains($manual,'system_node_installer_linux')&&str_contains($manual,'system_node_installer_macos')&&str_contains($manual,'system_node_installer_windows')&&str_contains($manual,'agent_global_root'),
 'DC plugin declares an upstream package provider contract'=>$dc['provider_type']==='external_system_agent'&&$dc['package']==='@wonderwhy-er/desktop-commander'&&$dc['global_bin']==='desktop-commander',
 'DSH plugin declares upstream package, Node engine and health URL'=>$dsh['provider_type']==='external_system_agent'&&$dsh['package']==='@deepseek-ai/dsh'&&$dsh['minimum_node']==='24.9.0'&&$dsh['health_url']==='http://127.0.0.1:3080',
 'Legacy Unix installer forwards to the system-wide official installer'=>str_contains((string)file_get_contents($root.'/Installers/agents/install-agent-unix.sh'),'install-agent-system-unix.sh'),
 'Legacy Windows installer forwards to the system-wide official installer'=>str_contains((string)file_get_contents($root.'/Installers/agents/install-agent-windows.ps1'),'install-agent-system-windows.ps1'),
];
$failed=[];foreach($checks as $label=>$ok){echo ($ok?'PASS: ':'FAIL: ').$label."\n";if(!$ok)$failed[]=$label;}
if($failed){fwrite(STDERR,count($failed)." AGENT PROVIDER CONTRACT(S) FAILED\n");exit(1);}
require_once $root.'/platform/app/Core/AgentAdapter.php';
require_once $root.'/platform/app/Core/PluginManager.php';
require_once $root.'/platform/app/Services/AgentService.php';
$plugins=new PluginManager($root.'/platform/plugins');
$agents=(new AgentService($plugins))->all();
$ids=array_column($agents,'id');
foreach(['dcp-node','desktop-commander','deepseek-harness'] as $id){$ok=in_array($id,$ids,true);echo ($ok?'PASS: ':'FAIL: ')."Plugin discovery includes $id\n";if(!$ok)$failed[]="Plugin discovery includes $id";}
foreach(['desktop-commander','deepseek-harness'] as $id){$s=SystemAgentRuntime::status($id);$ok=isset($s['installed'],$s['running'],$s['connected'],$s['node']['compatible'],$s['package'],$s['global_npm_root']);echo ($ok?'PASS: ':'FAIL: ')."Runtime status contract for $id\n";if(!$ok)$failed[]="Runtime status contract for $id";}
if($failed){fwrite(STDERR,count($failed)." AGENT PROVIDER CONTRACT(S) FAILED\n");exit(1);}
echo "ALL OFFICIAL AGENT PROVIDER CONTRACTS PASSED\n";
