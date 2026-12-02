param([Parameter(Mandatory=$true)][string]$RawModelDirectory,[string]$OutputName,[ValidateSet('f16','bf16','f32')][string]$OutType='f16')
$ErrorActionPreference='Stop'
$PlatformRoot=(Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$ProjectRoot=Split-Path -Parent $PlatformRoot
$LlamaSource=Join-Path $ProjectRoot 'llama.cpp'
$ModelsRoot=if($env:DCP_MODELS_DIR){$env:DCP_MODELS_DIR}else{throw 'DCP_MODELS_DIR is missing. Open the integrated DCP terminal.'}
if(-not (Test-Path -LiteralPath $RawModelDirectory -PathType Container)){throw "Raw model directory not found: $RawModelDirectory"}
$Converter=Join-Path $LlamaSource 'convert_hf_to_gguf.py'
if(-not (Test-Path -LiteralPath $Converter)){throw 'llama.cpp conversion source is missing from this DCP package.'}
if(-not $OutputName){$OutputName=Split-Path $RawModelDirectory -Leaf}
if($OutputName -notlike '*.gguf'){$OutputName += '.gguf'}
$Out=Join-Path $ModelsRoot (Join-Path 'converted' $OutputName)
New-Item -ItemType Directory -Force -Path (Split-Path $Out) | Out-Null
$Python=if($env:DCP_LLAMA_PYTHON){$env:DCP_LLAMA_PYTHON}else{'python'}
& $Python $Converter $RawModelDirectory --outfile $Out --outtype $OutType
if($LASTEXITCODE -ne 0){throw "GGUF conversion failed with exit code $LASTEXITCODE"}
Write-Output "Converted GGUF: $Out"
