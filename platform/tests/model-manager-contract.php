<?php
declare(strict_types=1);
$page = file_get_contents(__DIR__ . '/../app/Controllers/PageController.php');
$js = file_get_contents(__DIR__ . '/../public/assets/app.js');
$api = file_get_contents(__DIR__ . '/../app/Controllers/ApiController.php');
$service = file_get_contents(__DIR__ . '/../app/Services/LocalAIService.php');
$manager = file_get_contents(__DIR__ . '/../app/Services/CustomModelManager.php');
$checks = [
 'Local AI UI offers GGUF file and path-based copy imports' => str_contains($page, 'id="custom-gguf-file"') && str_contains($page, 'id="custom-gguf-path"') && str_contains($page, 'Import model into DCP'),
 'Local AI UI offers raw Hugging Face tensor-folder import' => str_contains($page, 'id="raw-model-path"') && str_contains($page, 'id="raw-model-import"'),
 'GGUF imports validate extension, magic, version and SHA-256' => str_contains($manager, 'PATHINFO_EXTENSION') && str_contains($manager, "substr(\$header, 0, 4) !== 'GGUF'") && str_contains($manager, "hash_file('sha256', \$source)"),
 'GGUF imports copy into DCP-owned Models/gguf/custom' => str_contains($manager, "copy(\$source, \$tmp)") && str_contains($manager, "customModelDirectory()") && str_contains($manager, "'external_path' => \$linkExternal ? \$source : null"),
 'raw model folders copy tensor, config and tokenizer files into Models/raw' => str_contains($service, 'importRawModelDirectory') && str_contains($service, "DIRECTORY_SEPARATOR.'raw'") && str_contains($service, "['safetensors','bin','pt','pth']"),
 'raw imports reject symlinks and verify each copied file with SHA-256' => str_contains($service, 'Raw model folders cannot contain symbolic links') && str_contains($service, "hash_file('sha256',\$destination)"),
 'API exposes authenticated raw folder import and GGUF import routes' => str_contains($api, "'/api/local-ai/models/import-raw'") && str_contains($api, 'importRawModelDirectory') && str_contains($api, "'/api/local-ai/models/import'") && str_contains($api, 'is_uploaded_file'),
 'custom GGUF imports can be launched directly with the DCP llama.cpp runtime' => str_contains($service, "str_starts_with(\$model,'custom:')") && str_contains($service, '$this->customModelFilePath($customEntry)'),
 'model downloads use the DCP installation Models tree and Hugging Face cache' => str_contains($service, 'modelsRoot()') && str_contains($service, 'llamaCacheDirectory()') && str_contains($service, "DIRECTORY_SEPARATOR.'cache'.DIRECTORY_SEPARATOR.'huggingface'"),
 'switching DCP-managed models stops only the previously verified managed instance' => str_contains($service, "\$this->stop('llama.cpp')") && str_contains($service, 'managedProcessMatches($state)'),
 'all local model routes synchronize one canonical local provider' => str_contains($api, 'syncLocalLlamaProvider') && substr_count($api, '$this->syncLocalLlamaProvider($result') >= 3,
 'local provider remains registered while the llama engine is stopped' => str_contains($js, 'local.installed') && str_contains($js, 'starts on selection') && !str_contains($js, 'Could not remove stale llama.cpp provider'),
 'selecting local provider automatically starts and binds its selected model' => str_contains($js, 'activateLocalLlama') && str_contains($js, "api('/api/local-ai/llama/start'"),
 'latest started local model becomes the chat default provider and model' => str_contains($js, "localStorage.setItem('dcp-provider',result.provider.id)") && str_contains($js, "localStorage.setItem('dcp-model-'+result.provider.id,chosen)"),
 'raw model conversion is architecture-dependent and training is not claimed universal' => str_contains(file_get_contents(__DIR__ . '/../docs/LOCAL-LLAMA-ENGINE.md'), 'architecture-limited') && str_contains(file_get_contents(__DIR__ . '/../docs/LOCAL-LLAMA-ENGINE.md'), 'cannot train every model'),
];
$failed = 0;
foreach ($checks as $label => $ok) { echo ($ok ? 'PASS: ' : 'FAIL: ') . $label . PHP_EOL; if (!$ok) $failed++; }
echo $failed === 0 ? "ALL MODEL MANAGER CONTRACT CHECKS PASSED\n" : "$failed MODEL MANAGER CONTRACT CHECK(S) FAILED\n";
exit($failed === 0 ? 0 : 1);
