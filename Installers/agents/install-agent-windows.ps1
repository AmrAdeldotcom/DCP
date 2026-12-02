param(
 [ValidateSet('desktop-commander','deepseek-harness')][string]$Agent,
 [string]$Log,
 [string]$State,
 [string]$UserHome
)
$ErrorActionPreference='Stop'
$Here=$PSScriptRoot
$SourceRoot=(Resolve-Path (Join-Path $Here '..\..')).Path
$Dir=Join-Path $env:LOCALAPPDATA 'DCP\agent-install'
New-Item -ItemType Directory -Force -Path $Dir | Out-Null
if(-not $Log){$Log=Join-Path $Dir ($Agent+'.log')}
if(-not $State){$State=Join-Path $Dir ($Agent+'.state')}
if(-not $UserHome){$UserHome=$env:USERPROFILE}
& (Join-Path $Here 'install-agent-system-windows.ps1') -Agent $Agent -Log $Log -State $State -UserHome $UserHome
exit $LASTEXITCODE
