<?php
declare(strict_types=1);
require_once __DIR__ . '/common.php';

try {
    $platformRoot = dcpDesktopFindPlatformRoot();
    $config = dcpDesktopConfig($platformRoot);
    $tokenDir = rtrim((string)$config['storage'], '/\\\\') . '/mcp-tokens';
    if (!is_dir($tokenDir) && !mkdir($tokenDir, 0700, true) && !is_dir($tokenDir)) throw new RuntimeException('Unable to create the private DCP MCP token directory.');
    chmod($tokenDir, 0700);
    $tokenFile = $tokenDir . '/chatgpt-desktop.token';
    $metaFile = $tokenDir . '/chatgpt-desktop.json';
    if (file_exists($tokenFile) || file_exists($metaFile)) throw new RuntimeException('A ChatGPT Desktop token already exists. Run revoke-token.php before creating a replacement.');

    $defaultScopes = 'platform.read,terminal.safe-read,filesystem.read,resource.discover,memory.read,browser.read,process.read,cloud.status.read';
    $scopes = $defaultScopes;
    foreach (array_slice($argv, 1) as $arg) if (str_starts_with($arg, '--scopes=')) $scopes = substr($arg, 9);
    $allowed = ['platform.read','terminal.safe-read','terminal.execute','browser.read','browser.interact','filesystem.read','filesystem.write','filesystem.delete','cloud.status.read','cloud.pairing.manage','cloud.connection.manage','cloud.connection.read','process.read','process.terminate','sensitive.read','task.create','memory.read','resource.discover','resource.invoke','resource.manage','resource.share'];
    $scopeList = array_values(array_unique(array_filter(array_map('trim', explode(',', $scopes)), static fn(string $scope): bool => in_array($scope, $allowed, true))));
    if ($scopeList === []) throw new RuntimeException('No valid DCP MCP scopes were selected.');

    $elevated = ['terminal.execute','browser.interact','filesystem.write','filesystem.delete','cloud.pairing.manage','cloud.connection.manage','process.terminate','sensitive.read','task.create','resource.invoke','resource.manage','resource.share'];
    $requestedElevated = array_values(array_intersect($scopeList, $elevated));
    if ($requestedElevated !== []) {
        fwrite(STDERR, "WARNING: this token grants elevated DCP capabilities: " . implode(', ', $requestedElevated) . "\n");
        fwrite(STDERR, "These are standing scopes, not per-call owner approvals. Type AUTHORIZE DCP SCOPES to continue: ");
        $confirmation = trim((string)fgets(STDIN));
        if ($confirmation !== 'AUTHORIZE DCP SCOPES') throw new RuntimeException('Elevated scopes were not authorized; no token was created.');
    }

    $status = @file_get_contents('http://127.0.0.1:' . (int)$config['port'] . '/api/status', false, stream_context_create(['http'=>['timeout'=>3,'ignore_errors'=>true]]));
    if ($status === false || !is_array(json_decode($status, true))) throw new RuntimeException('DCP Local is not responding. Start the DCP app before creating the ChatGPT token.');

    $environment = getenv();
    if (!is_array($environment)) $environment = [];
    $environment['DCP_USER_DATA_DIR'] = (string)$config['user_data'];
    $environment['DCP_PORT'] = (string)$config['port'];
    $environment['DCP_PLATFORM_ROOT'] = $platformRoot;
    $pipes = [];
    $process = proc_open([PHP_BINARY, $platformRoot . '/bin/mcp-token.php', 'ChatGPT Desktop', implode(',', $scopeList)], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes, $platformRoot, $environment);
    if (!is_resource($process)) throw new RuntimeException('Unable to invoke the DCP MCP token generator.');
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]) ?: '';
    $error = stream_get_contents($pipes[2]) ?: '';
    fclose($pipes[1]); fclose($pipes[2]);
    $exit = proc_close($process);
    if ($exit !== 0) throw new RuntimeException('DCP token generation failed: ' . trim($error));
    if (!preg_match('/^ID:\s*(mcp_[a-f0-9]+)$/m', $output, $idMatch) || !preg_match('/^Bearer token:\s*([a-f0-9]{64})$/mi', $output, $tokenMatch)) throw new RuntimeException('Token generator output could not be parsed; inspect the local DCP log.');
    $tokenId = $idMatch[1];
    $token = $tokenMatch[1];

    $handle = @fopen($tokenFile, 'xb');
    if ($handle === false) {
        $revoke = proc_open([PHP_BINARY, $platformRoot . '/bin/mcp-token-revoke.php', $tokenId], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $rp, $platformRoot, $environment);
        if (is_resource($revoke)) { fclose($rp[0]); stream_get_contents($rp[1]); stream_get_contents($rp[2]); fclose($rp[1]); fclose($rp[2]); proc_close($revoke); }
        throw new RuntimeException('Token file already exists; newly created token was revoked.');
    }
    fwrite($handle, $token . "\n"); fflush($handle); fclose($handle); chmod($tokenFile, 0600);
    $metadata = ['id'=>$tokenId,'name'=>'ChatGPT Desktop','scopes'=>$scopeList,'created_at'=>date(DATE_ATOM),'token_file'=>$tokenFile,'token_stored'=>true];
    if (file_put_contents($metaFile, json_encode($metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), LOCK_EX) === false) {
        @unlink($tokenFile);
        $revoke = proc_open([PHP_BINARY, $platformRoot . '/bin/mcp-token-revoke.php', $tokenId], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $rp, $platformRoot, $environment);
        if (is_resource($revoke)) { fclose($rp[0]); stream_get_contents($rp[1]); stream_get_contents($rp[2]); fclose($rp[1]); fclose($rp[2]); proc_close($revoke); }
        throw new RuntimeException('Unable to save token metadata; newly created token was revoked.');
    }
    chmod($metaFile, 0600);
    echo "DCP MCP token created and stored in the private local UserData directory.\n";
    echo "Token ID: {$tokenId}\nScopes: " . implode(', ', $scopeList) . "\nRaw bearer token was not displayed or written to this package.\n";
    echo "To revoke: php revoke-token.php\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
