param([Parameter(Mandatory=$true)][string]$FirstSplit,[string]$Output)
$ErrorActionPreference='Stop';if(-not (Test-Path $FirstSplit -PathType Leaf)){throw "First GGUF split not found: $FirstSplit"}
$ModelsRoot=if($env:DCP_MODELS_DIR){$env:DCP_MODELS_DIR}else{throw 'DCP_MODELS_DIR is missing.'}
if(-not $Output){$Output=Join-Path $ModelsRoot ('converted\'+[IO.Path]::GetFileNameWithoutExtension($FirstSplit)+'-merged.gguf')};New-Item -ItemType Directory -Force -Path (Split-Path $Output) | Out-Null
$Tool=Get-Command 'llama-gguf-split.exe' -ErrorAction SilentlyContinue;if(-not $Tool){$Tool=Get-Command 'llama-gguf-split' -ErrorAction SilentlyContinue};if(-not $Tool){throw 'llama-gguf-split is missing from the bundled runtime.'}
& $Tool.Source --merge $FirstSplit $Output;if($LASTEXITCODE -ne 0){throw "GGUF merge failed: $LASTEXITCODE"};Write-Output "Merged GGUF: $Output"
