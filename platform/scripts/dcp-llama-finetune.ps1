$ErrorActionPreference='Stop'
$Tool=Get-Command 'llama-finetune.exe' -ErrorAction SilentlyContinue;if(-not $Tool){$Tool=Get-Command 'llama-finetune' -ErrorAction SilentlyContinue}
if(-not $Tool){throw 'llama-finetune is not included in this platform runtime. Inspect vendor\llama.cpp\examples\training for the supported training path.'}
Write-Warning 'Upstream llama.cpp fine-tuning is experimental and architecture/dataset dependent. Review llama-finetune --help before training.'
& $Tool.Source @args
exit $LASTEXITCODE
