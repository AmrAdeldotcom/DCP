<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$platform = $root . '/platform';
$read = static function (string $path): string {
    $value = file_get_contents($path);
    if (!is_string($value)) throw new RuntimeException('Cannot read contract source: ' . $path);
    return $value;
};
$service = $read($platform . '/app/Services/LocalAIService.php');
$page = $read($platform . '/app/Controllers/PageController.php');
$api = $read($platform . '/app/Controllers/ApiController.php');
$ui = $read($platform . '/public/assets/app.js');
$manual = $read($platform . '/app/Services/ManualInstallAssistantService.php');
$mac = $read($root . '/launchers/wrappers/macos/main.m');
$windows = $read($root . '/launchers/wrappers/windows/Program.cs');
$linux = $read($root . '/launchers/wrappers/linux/dcp-webview.c');
$checks = [
    'Local AI UI remains inside the PHP Platform application' => str_contains($page, 'id="page-local-ai"') && str_contains($page, 'id="local-ai-models"'),
    'DCP model store resolves to root Models/<OS>, not Platform/UserData' => str_contains($service, "'Models'.DIRECTORY_SEPARATOR") && str_contains($service, "getenv('DCP_MODELS_DIR')"),
    'invalid or relative DCP_MODELS_DIR overrides cannot redirect model storage into Platform or arbitrary relative paths' => str_contains($service, 'Invalid or relative environment overrides are ignored') && str_contains($service, "str_starts_with(\$override,'/')"),
    'GGUF and raw model workflows share the root model store' => str_contains($service, 'downloadsModelDirectory') && str_contains($service, 'Models directory'),
    'Gemma Q8 is detected as an internal DCP model without a duplicate copy' => str_contains($service, 'internalGemmaModelFile') && str_contains($service, 'gemma-3-1b-it-Q8_0.gguf') && str_contains($service, "'external'=>false"),
    'llama.cpp native runtime is resolved from root dcp-env' => str_contains($service, "'/dcp-env/runtime/llama/'"),
    'DCP chat continues using its own local AI start API' => str_contains($ui, "runLocalAIAction('/api/local-ai/llama/start'") && str_contains($api, '$this->localAI->startLlama($model)'),
    'chat composer has an explicit @ Device control that opens the existing live device/agent mention picker' => str_contains($page, 'chat-mention-trigger') && str_contains($ui, "chat-mention-trigger')?.addEventListener('click'") && str_contains($ui, 'updateChatMentionMenu()'),
    'Manual GGUF download command targets DCP root Models, not Downloads' => str_contains($ui, 'c.model_store_root') && str_contains($ui, "'gguf'") && str_contains($manual, "'model_store_root'"),
    'Manual installer context resolves prerequisites from root Installers' => str_contains($manual, 'Installers/engines/llama.cpp/install-macos.sh') && str_contains($manual, "'llama_installer_macos'"),
    'macOS wrapper passes Models, dcp-env and Platform user-data paths independently' => str_contains($mac, 'DCP_MODELS_DIR') && str_contains($mac, 'DCP_ENV_DIR') && str_contains($mac, 'DCP_USER_DATA_DIR'),
    'Windows wrapper passes Models, dcp-env and Platform user-data paths independently' => str_contains($windows, 'DCP_MODELS_DIR') && str_contains($windows, 'DCP_ENV_DIR') && str_contains($windows, 'DCP_USER_DATA_DIR'),
    'Linux wrapper passes Models, dcp-env and Platform user-data paths independently' => str_contains($linux, 'DCP_MODELS_DIR') && str_contains($linux, 'DCP_ENV_DIR') && str_contains($linux, 'DCP_USER_DATA_DIR'),
    'llama conversion scripts use root llama.cpp source and root Models outputs' => str_contains($read($platform . '/scripts/dcp-llama-convert.sh'), '$PROJECT_ROOT/llama.cpp') && str_contains($read($platform . '/scripts/dcp-llama-quantize.sh'), 'DCP_MODELS_DIR'),
    'Conversion Python environment is kept under root dcp-env, not in Models or Platform' => str_contains($read($platform . '/scripts/dcp-llama-setup-conversion.sh'), 'DCP_ENV_DIR') && str_contains($read($platform . '/scripts/dcp-llama-setup-conversion.ps1'), 'DCP_ENV_DIR'),
    'Native launcher sources live outside Platform' => is_file($root . '/launchers/wrappers/macos/main.m') && is_file($root . '/launchers/wrappers/windows/DCP.WebView.csproj') && is_file($root . '/launchers/wrappers/linux/dcp-webview.c') && !is_dir($platform . '/wrappers'),
    'Upstream llama.cpp source is rooted beside Platform' => is_file($root . '/llama.cpp/convert_hf_to_gguf.py') && is_file($root . '/llama.cpp/requirements/requirements-convert_hf_to_gguf.txt'),
];
$failed = 0;
foreach ($checks as $label => $passed) {
    echo ($passed ? 'PASS: ' : 'FAIL: ') . $label . PHP_EOL;
    if (!$passed) $failed++;
}
echo $failed === 0 ? "ALL LOCAL AI LAYOUT CONTRACT CHECKS PASSED\n" : "$failed LOCAL AI LAYOUT CONTRACT CHECK(S) FAILED\n";
exit($failed === 0 ? 0 : 1);
