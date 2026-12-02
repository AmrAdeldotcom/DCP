<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/Services/LocalAIService.php';
$base = sys_get_temp_dir() . '/dcp-local-ai-contract-' . bin2hex(random_bytes(5));
$models = $base . '/Models/macOS';
$source = $base . '/source-raw-model';
mkdir($source, 0700, true);
mkdir($base . '/userdata', 0700, true);
putenv('DCP_MODELS_DIR=' . $models);
$checks = [];
try {
    file_put_contents($source . '/config.json', '{"model_type":"test"}');
    file_put_contents($source . '/tokenizer.json', '{"version":"1.0"}');
    file_put_contents($source . '/model.safetensors', "tensor-payload-" . random_bytes(64));
    $service = new LocalAIService(['storage' => $base . '/userdata']);
    $raw = $service->importRawModelDirectory($source, 'Contract Raw Model');
    $checks['raw Hugging Face folder is copied into DCP Models/raw'] = str_starts_with($raw['path'], $models . '/raw/') && is_file($raw['path'] . '/model.safetensors');
    $checks['raw import preserves config and tokenizer files'] = is_file($raw['path'] . '/config.json') && is_file($raw['path'] . '/tokenizer.json');
    $checks['raw import leaves source files untouched'] = is_file($source . '/model.safetensors');
    $checks['raw import verifies and records tensor inventory'] = in_array('model.safetensors', $raw['tensor_files'], true) && $raw['files'] === 3 && $raw['size'] > 0;

    $gguf = $base . '/source.gguf';
    $header = 'GGUF' . pack('V', 3) . pack('P', 1) . pack('P', 1);
    file_put_contents($gguf, $header . str_repeat('x', 64));
    $imported = $service->importGguf($gguf, 'Contract GGUF', 'source.gguf');
    $copied = $models . '/gguf/custom/' . $imported['file'];
    $checks['GGUF is copied into the DCP-owned custom model directory'] = is_file($copied) && empty($imported['external_path']);
    $checks['GGUF import leaves original source untouched'] = is_file($gguf);
    $checks['GGUF copy matches the source SHA-256'] = hash_file('sha256', $gguf) === hash_file('sha256', $copied);
    $service->deleteCustomModel($imported['id']);
    $checks['deleting a DCP GGUF copy does not delete its original source'] = is_file($gguf) && !is_file($copied);
} finally {
    putenv('DCP_MODELS_DIR');
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $item) { if ($item->isDir() && !$item->isLink()) @rmdir($item->getPathname()); else @unlink($item->getPathname()); }
    @rmdir($base);
}
$failed = 0;
foreach ($checks as $label => $ok) { echo ($ok ? 'PASS: ' : 'FAIL: ') . $label . PHP_EOL; if (!$ok) $failed++; }
echo $failed === 0 ? "ALL LOCAL AI STORAGE CONTRACT CHECKS PASSED\n" : "$failed LOCAL AI STORAGE CONTRACT CHECK(S) FAILED\n";
exit($failed === 0 ? 0 : 1);
