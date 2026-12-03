<?php
declare(strict_types=1);
require_once __DIR__ . '/common.php';

try {
    $platformRoot = dcpDesktopFindPlatformRoot();
    $config = dcpDesktopConfig($platformRoot);
    $tokenDir = rtrim((string)$config['storage'], '/\\\\') . '/mcp-tokens';
    $tokenFile = $tokenDir . '/chatgpt-desktop.token';
    $metaFile = $tokenDir . '/chatgpt-desktop.json';
    if (!is_file($metaFile)) throw new RuntimeException('No ChatGPT Desktop token metadata exists.');
    $metadata = json_decode((string)file_get_contents($metaFile), true);
    $id = (string)($metadata['id'] ?? '');
    if (!preg_match('/^mcp_[a-f0-9]+$/', $id)) throw new RuntimeException('ChatGPT Desktop token metadata is invalid.');

    $environment = getenv();
    if (!is_array($environment)) $environment = [];
    $environment['DCP_USER_DATA_DIR'] = (string)$config['user_data'];
    $environment['DCP_PORT'] = (string)$config['port'];
    $environment['DCP_PLATFORM_ROOT'] = $platformRoot;
    $pipes = [];
    $process = proc_open([PHP_BINARY, $platformRoot . '/bin/mcp-token-revoke.php', $id], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes, $platformRoot, $environment);
    if (!is_resource($process)) throw new RuntimeException('Unable to invoke the DCP MCP token revoker.');
    fclose($pipes[0]);
    $error = stream_get_contents($pipes[2]) ?: '';
    stream_get_contents($pipes[1]);
    fclose($pipes[1]); fclose($pipes[2]);
    $exit = proc_close($process);
    if ($exit !== 0) throw new RuntimeException('DCP token revocation failed: ' . trim($error));
    @unlink($tokenFile); @unlink($metaFile);
    echo "DCP MCP token revoked: {$id}\nLocal token file and metadata removed.\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
