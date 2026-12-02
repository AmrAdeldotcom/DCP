param(
 [ValidateSet('desktop-commander','deepseek-harness')][string]$Agent,
 [string]$Log,
 [string]$State,
 [string]$UserHome
)
$ErrorActionPreference='Stop'
$ProgressPreference='SilentlyContinue'
$principal=[Security.Principal.WindowsPrincipal]::new([Security.Principal.WindowsIdentity]::GetCurrent())
if(-not $principal.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)){throw 'This installer must be launched through the Windows administrator approval prompt.'}
$Root=Join-Path $env:ProgramFiles 'DiGiPL'
$NodeInstaller=Join-Path $PSScriptRoot '..\prerequisites\node\install-windows.ps1'
$NodeHome=Join-Path $env:ProgramFiles 'nodejs'
$Node=Join-Path $NodeHome 'node.exe'
$Npm=Join-Path $NodeHome 'npm.cmd'
$AgentsRoot=Join-Path $Root 'Agents'
New-Item -ItemType Directory -Force -Path $Root,(Split-Path $Log),(Split-Path $State),$AgentsRoot | Out-Null
Start-Transcript -Path $Log -Append | Out-Null
function Set-State([string]$Status,[string]$Stage){@{agent=$Agent;status=$Status;stage=$Stage;pid=$PID;updated_at=(Get-Date).ToUniversalTime().ToString('o')}|ConvertTo-Json -Compress|Set-Content -LiteralPath $State -Encoding UTF8}
try {
 if(-not(Test-Path $Node) -or -not(Test-Path $Npm)){
  Set-State 'running' 'Installing official system-wide Node.js 24 prerequisite'
  & $NodeInstaller
  if($LASTEXITCODE -ne 0){throw "Node.js prerequisite installer exited with code $LASTEXITCODE"}
 }
 if(-not(Test-Path $Node) -or -not(Test-Path $Npm)){throw 'System-wide Node.js/npm are unavailable.'}
 $NodeVersion=(& $Node --version).Trim().TrimStart('v')
 if($Agent -eq 'desktop-commander'){$Package='@wonderwhy-er/desktop-commander@latest';$PackageName='@wonderwhy-er/desktop-commander';$BinName='desktop-commander';$Minimum=[version]'22.12.0'}
 else{$Package='@deepseek-ai/dsh@latest';$PackageName='@deepseek-ai/dsh';$BinName='dsh';$Minimum=[version]'24.9.0'}
 if([version]$NodeVersion -lt $Minimum){throw "$Agent requires Node.js >=$Minimum; found $NodeVersion"}
 $env:Path="$NodeHome;$AgentsRoot;$env:Path"
 Set-State 'running' "Installing official npm package $Package system-wide"
 if($Agent -eq 'desktop-commander'){& $Npm install --global --prefix $AgentsRoot --allow-scripts=@wonderwhy-er/desktop-commander,puppeteer --no-audit --no-fund $Package}else{& $Npm install --global --prefix $AgentsRoot --no-audit --no-fund $Package}
 if($LASTEXITCODE -ne 0){throw "npm install failed with exit code $LASTEXITCODE"}
 $PackageDir=Join-Path $AgentsRoot ("node_modules\"+$PackageName.Replace('/','\'))
 $Manifest=Join-Path $PackageDir 'package.json'
 $Binary=Join-Path $AgentsRoot ($BinName+'.cmd')
 if(-not(Test-Path $Manifest)){throw "npm completed but package manifest is missing: $Manifest"}
 if(-not(Test-Path $Binary)){throw "npm completed but global command is missing: $Binary"}
 $Meta=Get-Content $Manifest -Raw | ConvertFrom-Json
 if($Meta.name -ne $PackageName -or -not $Meta.version){throw 'Installed package identity/version verification failed.'}
 Set-State 'complete' "Installed $PackageName@$($Meta.version) globally at $PackageDir"
 Write-Output "SUCCESS: agent=$Agent package=$PackageName version=$($Meta.version)"
 Write-Output "SYSTEM_NODE=$Node ($NodeVersion)"
 Write-Output "GLOBAL_NPM_ROOT=$(Join-Path $AgentsRoot 'node_modules')"
 Write-Output "GLOBAL_COMMAND=$Binary"
 Write-Output 'AGENT_PROCESS_MUST_RUN_AS_LOGGED_IN_USER=true'
} catch {Set-State 'failed' $_.Exception.Message;Write-Error $_;exit 1} finally {try{Stop-Transcript|Out-Null}catch{}}
