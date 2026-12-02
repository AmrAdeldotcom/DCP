param([Parameter(Mandatory=$true)][string]$Model,[Parameter(Mandatory=$true)][string]$Corpus,[string]$Output)
$ErrorActionPreference='Stop'
if(-not (Test-Path $Model -PathType Leaf) -or -not (Test-Path $Corpus -PathType Leaf)){throw 'Model GGUF or calibration corpus file not found.'}
$ModelsRoot=if($env:DCP_MODELS_DIR){$env:DCP_MODELS_DIR}else{throw 'DCP_MODELS_DIR is missing. Open the integrated DCP terminal.'}
if(-not $Output){$Output=Join-Path $ModelsRoot ('cache\imatrix\'+[IO.Path]::GetFileNameWithoutExtension($Model)+'.imatrix')}
New-Item -ItemType Directory -Force -Path (Split-Path $Output) | Out-Null
$Tool=Get-Command 'llama-imatrix.exe' -ErrorAction SilentlyContinue;if(-not $Tool){$Tool=Get-Command 'llama-imatrix' -ErrorAction SilentlyContinue};if(-not $Tool){throw 'llama-imatrix is missing from the bundled runtime.'}
& $Tool.Source -m $Model -f $Corpus -o $Output -t $(if($env:DCP_LLAMA_THREADS){$env:DCP_LLAMA_THREADS}else{'4'})
if($LASTEXITCODE -ne 0){throw "Importance-matrix calculation failed with exit code $LASTEXITCODE"}
Write-Output "Importance matrix: $Output"
