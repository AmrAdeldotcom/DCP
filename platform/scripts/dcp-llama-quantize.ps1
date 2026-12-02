param([Parameter(Mandatory=$true)][string]$InputGguf,[Parameter(Mandatory=$true)][string]$Type,[string]$OutputName,[switch]$AllowRequantize)
$ErrorActionPreference='Stop'
if(-not (Test-Path -LiteralPath $InputGguf -PathType Leaf)){throw "Input GGUF not found: $InputGguf"}
$ModelsRoot=if($env:DCP_MODELS_DIR){$env:DCP_MODELS_DIR}else{throw 'DCP_MODELS_DIR is missing. Open the integrated DCP terminal.'}
if(-not $OutputName){$OutputName=([IO.Path]::GetFileNameWithoutExtension($InputGguf))+'-'+$Type+'.gguf'}
if($OutputName -notlike '*.gguf'){$OutputName += '.gguf'}
$Out=Join-Path $ModelsRoot (Join-Path 'quantized' $OutputName)
New-Item -ItemType Directory -Force -Path (Split-Path $Out) | Out-Null
$Quant=Get-Command 'llama-quantize.exe' -ErrorAction SilentlyContinue
if(-not $Quant){$Quant=Get-Command 'llama-quantize' -ErrorAction SilentlyContinue}
if(-not $Quant){throw 'Bundled llama-quantize is not on PATH. Restart the DCP terminal or reinstall the package.'}
$extra=@();if($AllowRequantize){$extra+='--allow-requantize'}
& $Quant.Source @extra $InputGguf $Out $Type $(if($env:DCP_LLAMA_THREADS){$env:DCP_LLAMA_THREADS}else{'4'})
if($LASTEXITCODE -ne 0){throw "Quantization failed with exit code $LASTEXITCODE"}
Write-Output "Quantized GGUF: $Out"
