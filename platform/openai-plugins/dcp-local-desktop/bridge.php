<?php
declare(strict_types=1);
require_once __DIR__ . '/common.php';

try {
    $platformRoot = dcpDesktopFindPlatformRoot();
    $config = dcpDesktopConfig($platformRoot);
    $tokenFile = rtrim((string)$config['storage'], '/\\\\') . '/mcp-tokens/chatgpt-desktop.token';
    if (!is_file($tokenFile)) throw new RuntimeException('DCP ChatGPT token is not configured. Run setup-token.php once from this package folder.');
    $token = trim((string)file_get_contents($tokenFile));
    if (!preg_match('/^[a-f0-9]{64}$/i', $token)) throw new RuntimeException('DCP ChatGPT token file is invalid. Run revoke-token.php and setup-token.php again.');
    $endpoint = 'http://127.0.0.1:' . (int)$config['port'] . '/mcp';
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(78);
}

while (($line = fgets(STDIN)) !== false) {
    $line = trim($line);
    if ($line === '') continue;
    $request = json_decode($line, true);
    if (!is_array($request)) {
        fwrite(STDOUT, json_encode(['jsonrpc'=>'2.0','id'=>null,'error'=>['code'=>-32700,'message'=>'Invalid JSON-RPC input.']], JSON_UNESCAPED_UNICODE) . "\n");
        fflush(STDOUT);
        continue;
    }
    $method = (string)($request['method'] ?? '');
    $id = $request['id'] ?? null;
    $headers = [
        'Content-Type: application/json',
        'Accept: application/json',
        'Authorization: Bearer ' . $token,
        'MCP-Protocol-Version: 2025-11-25',
    ];
    if ($method !== '') $headers[] = 'MCP-Method: ' . $method;
    $context = stream_context_create(['http'=>[
        'method'=>'POST',
        'header'=>implode("\r\n", $headers),
        'content'=>$line,
        'ignore_errors'=>true,
        'timeout'=>15,
    ]]);
    $response = @file_get_contents($endpoint, false, $context);
    $status = 0;
    foreach (($http_response_header ?? []) as $header) {
        if (preg_match('/^HTTP\/\S+\s+([0-9]{3})/', $header, $match)) { $status = (int)$match[1]; break; }
    }
    if ($status === 202 && ($response === false || trim($response) === '')) continue;
    if ($response === false || $status < 200 || $status >= 300) {
        $message = match ($status) {
            401 => 'DCP MCP token is invalid or revoked. Run revoke-token.php, then setup-token.php.',
            403 => 'DCP Local rejected this MCP request. Check the token scopes and loopback service.',
            404 => 'DCP Local MCP endpoint is unavailable. Start DCP Local and retry.',
            default => 'DCP Local MCP request failed with HTTP ' . $status . '.',
        };
        if ($id !== null) {
            fwrite(STDOUT, json_encode(['jsonrpc'=>'2.0','id'=>$id,'error'=>['code'=>-32000,'message'=>$message]], JSON_UNESCAPED_UNICODE) . "\n");
            fflush(STDOUT);
        } else fwrite(STDERR, $message . "\n");
        continue;
    }
    $decoded = json_decode((string)$response, true);
    if (!is_array($decoded)) {
        if ($id !== null) {
            fwrite(STDOUT, json_encode(['jsonrpc'=>'2.0','id'=>$id,'error'=>['code'=>-32000,'message'=>'DCP Local returned an invalid MCP response.']], JSON_UNESCAPED_UNICODE) . "\n");
            fflush(STDOUT);
        }
        continue;
    }
    fwrite(STDOUT, json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) . "\n");
    fflush(STDOUT);
}
