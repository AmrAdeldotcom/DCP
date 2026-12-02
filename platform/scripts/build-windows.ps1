param([string]$DCPVersion = $env:GITHUB_REF_NAME)

$ErrorActionPreference = 'Stop'
$Platform = Split-Path -Parent $PSScriptRoot
$ProjectRoot = Split-Path -Parent $Platform
$RootGuide = Join-Path $ProjectRoot 'AI-AGENT-GUIDE.md'
if (!(Test-Path -LiteralPath $RootGuide -PathType Leaf)) { throw 'Root AI-AGENT-GUIDE.md is required.' }
Copy-Item -LiteralPath $RootGuide -Destination (Join-Path $Platform 'AI-AGENT-GUIDE.md') -Force
$Project = Join-Path $ProjectRoot 'launchers\wrappers\windows\DCP.WebView.csproj'
$Out = Join-Path $ProjectRoot 'dist\windows'

$ReleaseTag = $null
$VersionFile = Join-Path $Platform 'version.json'
if (-not (Test-Path -LiteralPath $VersionFile)) { throw 'platform/version.json is required.' }
$CanonicalVersionManifest = Get-Content -LiteralPath $VersionFile -Raw | ConvertFrom-Json
$PackageRevision = [int]$CanonicalVersionManifest.packageRevision
if (-not $PackageRevision -or $PackageRevision -lt 1) { throw 'packageRevision must be a positive integer.' }
if (-not [string]::IsNullOrWhiteSpace($DCPVersion) -and $DCPVersion -match '^v?\d+\.\d+\.\d+') {
    $ReleaseTag = $DCPVersion
    $DCPVersion = $DCPVersion -replace '^v', ''
} else {
    $DCPVersion = [string]$CanonicalVersionManifest.version
    $ReleaseTag = [string]$CanonicalVersionManifest.releaseTag
}
if ([string]::IsNullOrWhiteSpace($DCPVersion) -or $DCPVersion -notmatch '^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?$') {
    throw "Invalid DCP version in platform/version.json or Git tag: $DCPVersion"
}

if (Test-Path -LiteralPath $Out) { Remove-Item -LiteralPath $Out -Recurse -Force }
New-Item -ItemType Directory -Force -Path $Out | Out-Null

dotnet publish $Project -c Release -r win-x64 --self-contained true -p:EnableWindowsTargeting=true -p:DCPVersion="$DCPVersion" -p:DCPPackageRevision="$PackageRevision" -o $Out
if ($LASTEXITCODE -ne 0) { throw 'The DCP Windows application build failed.' }
$IsWindowsHost = [System.Runtime.InteropServices.RuntimeInformation]::IsOSPlatform([System.Runtime.InteropServices.OSPlatform]::Windows)
if ($IsWindowsHost) {
    $BuiltProductVersion = (Get-Item -LiteralPath (Join-Path $Out 'DCP.exe')).VersionInfo.ProductVersion
    if ($BuiltProductVersion -ne $DCPVersion) { throw "Windows executable version $BuiltProductVersion does not match package version $DCPVersion." }
} else {
    if (-not (Test-Path -LiteralPath (Join-Path $Out 'DCP.dll') -PathType Leaf)) { throw 'Cross-built Windows assembly DCP.dll is missing.' }
    Write-Host 'Cross-build detected: PE ProductVersion metadata will be verified on the Windows target during install smoke tests.'
}

$Payload = Join-Path $Out 'platform'
New-Item -ItemType Directory -Force -Path $Payload | Out-Null
Copy-Item -LiteralPath (Join-Path $ProjectRoot 'Installers') -Destination (Join-Path $Out 'Installers') -Recurse -Force
Copy-Item -LiteralPath (Join-Path $ProjectRoot 'llama.cpp') -Destination (Join-Path $Out 'llama.cpp') -Recurse -Force
$Exclude = @('tests','.git','data','storage','UserData')
Get-ChildItem $Platform -Force | Where-Object { $_.Name -notin $Exclude } | ForEach-Object {
  Copy-Item -LiteralPath $_.FullName -Destination $Payload -Recurse -Force
}

# Runtime/environment is a root-level sibling of Platform in the installed app.
$EnvRoot = Join-Path $ProjectRoot 'dcp-env'
$EnvTarget = Join-Path $Out 'dcp-env'
New-Item -ItemType Directory -Force -Path $EnvTarget | Out-Null
Get-ChildItem -LiteralPath $EnvRoot -Force | Where-Object { $_.Name -notin @('build','runtime','engines') } | ForEach-Object {
  Copy-Item -LiteralPath $_.FullName -Destination $EnvTarget -Recurse -Force
}
$LlamaSource = Join-Path $EnvRoot 'runtime\llama\windows-x64'
if (Test-Path -LiteralPath $LlamaSource -PathType Container) {
  $LlamaTarget = Join-Path $EnvTarget 'runtime\llama\windows-x64'
  New-Item -ItemType Directory -Force -Path $LlamaTarget | Out-Null
  Copy-Item -Path (Join-Path $LlamaSource '*') -Destination $LlamaTarget -Recurse -Force
}

# Native launcher source is build-only and is not copied into Platform.

# Keep all package metadata on the same semantic version as the release tag.
$Channel = if ($DCPVersion -match '-alpha') { 'alpha' } elseif ($DCPVersion -match '-beta') { 'beta' } else { 'stable' }
$Build = [int]$CanonicalVersionManifest.build
if ($Build -lt 1) {
  $Build = if ($DCPVersion -match '-(?:alpha|beta)\.(\d+)$') { [int]$Matches[1] } else { 1 }
}
$VersionJson = [pscustomobject]@{ version = $DCPVersion; releaseTag = $ReleaseTag; channel = $Channel; build = $Build; packageRevision = $PackageRevision }
[IO.File]::WriteAllText((Join-Path $Payload 'version.json'), ($VersionJson | ConvertTo-Json -Depth 3), [Text.UTF8Encoding]::new($false))

# Never ship the developer's SQLite database, encryption keys, logs or local settings.
$UserData = Join-Path $Payload 'UserData'
$WindowsUserData = Join-Path $UserData 'Windows'
$ModelsRoot = Join-Path $Out 'Models\Windows'
$ModelDirs = @('gguf','raw','converted','quantized','adapters','datasets','checkpoints','exports','cache\huggingface','cache\imatrix','staging') | ForEach-Object { Join-Path $ModelsRoot $_ }
$UserDataDirs = @($WindowsUserData, (Join-Path $WindowsUserData 'data'), (Join-Path $WindowsUserData 'storage'), $ModelsRoot) + $ModelDirs
New-Item -ItemType Directory -Force -Path $UserDataDirs | Out-Null
Set-Content -LiteralPath (Join-Path $WindowsUserData 'data/.keep') -Value '' -NoNewline
Set-Content -LiteralPath (Join-Path $WindowsUserData 'storage/.keep') -Value '' -NoNewline
'DCP creates per-device databases, keys, logs, chat memory, user files and workspaces here on first run. Model weights live separately under the root Models folder. Never upload this folder.' | Set-Content (Join-Path $UserData 'README.txt')
'DCP-managed models stay inside this installation under Models\Windows. GGUF, raw, converted, quantized, adapters, datasets, checkpoints, exports, cache and staging are separated.' | Set-Content (Join-Path $ModelsRoot 'README.txt')
# Bundle the private PHP runtime and verify it before creating the release archive.
if ($IsWindowsHost) {
    $env:DCP_ROOT = $Out
    & (Join-Path $PSScriptRoot 'install-runtime-windows.ps1') -ForceManaged
    if ($LASTEXITCODE -ne 0) { throw 'The private PHP runtime setup failed.' }
} else {
    Write-Host 'Cross-building Windows payload on a non-Windows host; the target Windows installer will provision and verify managed PHP on first install.'
}

@(
  '$ErrorActionPreference = ''Stop''',
  '$env:DCP_ROOT = $PSScriptRoot',
  '$Installer = Join-Path $PSScriptRoot ''platform\scripts\install-runtime-windows.ps1''',
  'if (-not (Test-Path $Installer)) { throw ''DCP prerequisite installer is missing from this package.'' }',
  '& $Installer'
) | Set-Content (Join-Path $Out 'Install-DCP.ps1')

Write-Host "Windows portable package ready: $Out (version $DCPVersion)"


# Generate a deterministic SHA-256 delta manifest against the previous published tag.
$RepoRoot = $ProjectRoot
$Manifest = Join-Path $Out 'DCP-Windows-update.json'
$PreviousManifestUrl = $null
$PayloadRoot = Join-Path $Out 'payload'
New-Item -ItemType Directory -Force -Path $PayloadRoot | Out-Null
$PreviousTag = (& git -C $RepoRoot tag --sort=-version:refname | Where-Object { $_ -ne $ReleaseTag } | Select-Object -First 1)
if (-not [string]::IsNullOrWhiteSpace($PreviousTag)) { $PreviousManifestUrl = "https://github.com/AmrAdeldotcom/DCP/releases/download/$PreviousTag/DCP-Windows-update.json" }
$Changed = @()
if (-not [string]::IsNullOrWhiteSpace($PreviousTag)) {
  $Changed = @(& git -C $RepoRoot diff --name-only --diff-filter=ACMRT "$PreviousTag" HEAD -- platform)
  $Changed += @(& git -C $RepoRoot diff --name-only --diff-filter=ACMRT -- platform)
  $Changed = @($Changed | Select-Object -Unique)
  if ($LASTEXITCODE -ne 0) { throw 'Could not calculate the delta against the previous release tag.' }
} else {
  $Changed = @(& git -C $RepoRoot ls-files platform)
}
$Files = @()
foreach ($Relative in $Changed) {
  $Relative = $Relative -replace '\\','/'
  if (-not $Relative.StartsWith('platform/')) { continue }
  if ($Relative -match '^platform/(UserData|data|storage)(/|$)' -or $Relative -match '^platform/(dist|wrappers|tests)(/|$)') { continue }
  if ($Relative -match '^platform/\.git') { continue }
  # Dotfiles such as .htaccess are server-hosting metadata, not part of the Windows desktop payload/delta.
  $RelativeNormalized = $Relative.Replace([char]92, '/')
  if ($RelativeNormalized -match '(^|/)\.[^/]+') { continue }
  if ($Relative -match '\.(md|map)$' -and $Relative -ne 'platform/AI-AGENT-GUIDE.md') { continue }
  $Source = Join-Path $RepoRoot ($Relative -replace '/', [IO.Path]::DirectorySeparatorChar)
  if (-not (Test-Path -LiteralPath $Source -PathType Leaf)) { continue }
  $Target = Join-Path $PayloadRoot ($Relative -replace '/', [IO.Path]::DirectorySeparatorChar)
  New-Item -ItemType Directory -Force -Path (Split-Path -Parent $Target) | Out-Null
  Copy-Item -LiteralPath $Source -Destination $Target -Force
  $Info = Get-Item -LiteralPath $Target
  $Hash = (Get-FileHash -LiteralPath $Target -Algorithm SHA256).Hash.ToLowerInvariant()
  $Files += [pscustomobject]@{ path = $Relative; size = [int64]$Info.Length; sha256 = $Hash }
}
if ($Files.Count -eq 0) {
  # A release may change metadata only; still update the version marker file.
  $FallbackSource = Join-Path $Platform 'config\app.php'
  $InfoPath = Join-Path $PayloadRoot 'platform\config\app.php'
  if (Test-Path -LiteralPath $FallbackSource) {
    New-Item -ItemType Directory -Force -Path (Split-Path -Parent $InfoPath) | Out-Null
    Copy-Item -LiteralPath $FallbackSource -Destination $InfoPath -Force
    $Info = Get-Item -LiteralPath $InfoPath
    $Files += [pscustomobject]@{ path = 'platform/config/app.php'; size = [int64]$Info.Length; sha256 = (Get-FileHash -LiteralPath $InfoPath -Algorithm SHA256).Hash.ToLowerInvariant() }
  }
}
[pscustomobject]@{ schema = 2; version = $DCPVersion; package_revision = $PackageRevision; release_tag = $ReleaseTag; previous_manifest_url = $PreviousManifestUrl; files = @($Files) } |
  ConvertTo-Json -Depth 5 | Set-Content -LiteralPath $Manifest -Encoding utf8
Write-Host ("Generated delta manifest with {0} changed files." -f $Files.Count)
