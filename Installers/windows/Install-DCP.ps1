[CmdletBinding()]
param([string]$InstallRoot = (Join-Path $env:LOCALAPPDATA 'DCP'))
$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
$Here = $PSScriptRoot
$Root = Split-Path -Parent $Here
Write-Host '[1/3] Detecting Windows environment...' -ForegroundColor Cyan
if ([Environment]::OSVersion.Platform -ne [PlatformID]::Win32NT) { throw 'This installer is for Windows only.' }
$Arch = [Runtime.InteropServices.RuntimeInformation]::OSArchitecture.ToString()
if ($Arch -ne 'X64') { throw "Unsupported Windows architecture: $Arch (x64 required)." }
$Drive = [IO.Path]::GetPathRoot($InstallRoot)
$Free = (Get-PSDrive -Name $Drive.TrimEnd(':\') -ErrorAction SilentlyContinue).Free
if ($Free -and $Free -lt 2GB) { throw 'At least 2 GB free disk space is required.' }
if (-not (Get-Command curl.exe -ErrorAction SilentlyContinue) -and -not (Get-Command Invoke-WebRequest -ErrorAction SilentlyContinue)) { throw 'A download-capable Windows environment is required.' }
Write-Host '[2/3] Checking and installing missing prerequisites...' -ForegroundColor Cyan
$Python = Get-Command python3.exe -ErrorAction SilentlyContinue
if (-not $Python) {
  $PyLauncher = Get-Command py.exe -ErrorAction SilentlyContinue
  if ($PyLauncher) { & $PyLauncher.Source -3 --version 2>$null; if ($LASTEXITCODE -eq 0) { $Python = $PyLauncher } }
}
if (-not $Python) {
  $Winget = Get-Command winget.exe -ErrorAction SilentlyContinue
  if (-not $Winget) { throw 'Python 3 is missing and winget is unavailable. Install Python 3, then rerun this installer.' }
  & $Winget.Source install --id Python.Python.3.12 --exact --scope user --silent --accept-package-agreements --accept-source-agreements
  if ($LASTEXITCODE -ne 0) { throw 'Python 3 installation failed.' }
  $env:Path = [Environment]::GetEnvironmentVariable('Path','User') + ';' + [Environment]::GetEnvironmentVariable('Path','Machine')
  $Python = Get-Command python3.exe,py.exe -ErrorAction SilentlyContinue | Select-Object -First 1
  if (-not $Python) { throw 'Python 3 installation completed but could not be verified in PATH. Sign out/in and rerun.' }
}
$Online = Join-Path $Root 'platform\Install-DCP-Online.ps1'
if (-not (Test-Path -LiteralPath $Online)) { throw "Windows package installer missing: $Online" }
Write-Host '[3/3] Downloading, verifying, installing and launching DCP...' -ForegroundColor Cyan
& $Online
if ($LASTEXITCODE -and $LASTEXITCODE -ne 0) { throw 'DCP installation failed.' }
