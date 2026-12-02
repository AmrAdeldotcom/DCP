param([Parameter(Mandatory=$true)][string]$InputGguf,[string]$MaxSize='4G')
$ErrorActionPreference='Stop';if(-not (Test-Path $InputGguf -PathType Leaf)){throw "Input GGUF not found: $InputGguf"}
$ModelsRoot=if($env:DCP_MODELS_DIR){$env:DCP_MODELS_DIR}else{throw 'DCP_MODELS_DIR is missing.'}
$Out=Join-Path $ModelsRoot ('staging\'+[IO.Path]::GetFileNameWithoutExtension($InputGguf)+'-split.gguf');New-Item -ItemType Directory -Force -Path (Split-Path $Out) | Out-Null
$Tool=Get-Command 'llama-gguf-split.exe' -ErrorAction SilentlyContinue;if(-not $Tool){$Tool=Get-Command 'llama-gguf-split' -ErrorAction SilentlyContinue};if(-not $Tool){throw 'llama-gguf-split is missing from the bundled runtime.'}
& $Tool.Source --split --split-max-size $MaxSize $InputGguf $Out;if($LASTEXITCODE -ne 0){throw "GGUF split failed: $LASTEXITCODE"};Write-Output "Split GGUF prefix: $Out"
