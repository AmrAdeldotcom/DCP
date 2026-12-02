$ErrorActionPreference='Stop'
$PlatformRoot=(Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$ProjectRoot=Split-Path -Parent $PlatformRoot
$LlamaSource=Join-Path $ProjectRoot 'llama.cpp'
$ModelsRoot=if($env:DCP_MODELS_DIR){$env:DCP_MODELS_DIR}else{throw 'Open the integrated DCP Terminal first; DCP_MODELS_DIR is missing.'}
$Venv=Join-Path $env:DCP_ENV_DIR 'python\convert-venv'
$Requirements=Join-Path $LlamaSource 'requirements\requirements-convert_hf_to_gguf.txt'
if(-not (Test-Path $Requirements)){throw "Upstream conversion requirements file is missing: $Requirements"}
python -m venv $Venv
$Python=Join-Path $Venv 'Scripts\python.exe'
& $Python -m pip install --upgrade pip
if($LASTEXITCODE -ne 0){throw 'Could not upgrade pip in the DCP conversion environment.'}
& $Python -m pip install -r $Requirements
if($LASTEXITCODE -ne 0){throw 'Could not install upstream llama.cpp conversion requirements.'}
Write-Output "Conversion environment ready: $Python"
