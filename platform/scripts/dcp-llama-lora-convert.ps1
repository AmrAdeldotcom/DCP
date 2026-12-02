$ErrorActionPreference='Stop'
$PlatformRoot=(Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$ProjectRoot=Split-Path -Parent $PlatformRoot
$LlamaSource=Join-Path $ProjectRoot 'llama.cpp'
$ModelsRoot=if($env:DCP_MODELS_DIR){$env:DCP_MODELS_DIR}else{throw 'Open the integrated DCP Terminal first; DCP_MODELS_DIR is missing.'}
$Converter=Join-Path $LlamaSource 'convert_lora_to_gguf.py'
if(-not (Test-Path $Converter)){throw 'Upstream LoRA converter is missing from this DCP package.'}
New-Item -ItemType Directory -Force -Path (Join-Path $ModelsRoot 'adapters') | Out-Null
$Python=if($env:DCP_LLAMA_PYTHON){$env:DCP_LLAMA_PYTHON}else{'python'}
Write-Warning 'Pass the converter arguments supported by convert_lora_to_gguf.py --help.'
& $Python $Converter @args
exit $LASTEXITCODE
