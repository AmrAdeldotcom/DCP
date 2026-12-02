<?php
declare(strict_types=1);

$source = file_get_contents(__DIR__ . '/../cloud/index.php');
$migration = file_get_contents(__DIR__ . '/../cloud/schema.migrate.sql');
$schema = file_get_contents(__DIR__ . '/../cloud/schema.mysql.sql');
$mcpService = file_get_contents(__DIR__ . '/../cloud/McpService.php');
if (!is_string($source) || !is_string($migration) || !is_string($schema) || !is_string($mcpService)) {
    fwrite(STDERR, "FAIL: could not read DCP Cloud router.\n");
    exit(1);
}
require_once __DIR__ . '/../cloud/token.php';
$rotationToken = str_repeat('t', 64);
$currentKey = str_repeat('C', 64);
$previousKey = 'REPLACE_WITH_AT_LEAST_64_RANDOM_HEX_CHARACTERS';
$rotationHashes = dcp_cloud_hash_token_candidates($rotationToken, $currentKey, $previousKey);
$deviceRevokeStart = strpos($source, "if(preg_match('#^/api/v1/devices/([a-f0-9-]{36})/revoke$#',\$path,\$m)");
$deviceRevokeEnd = $deviceRevokeStart === false ? false : strpos($source, "if(\$path==='/api/v1/devices/heartbeat", $deviceRevokeStart);
$deviceRevokeRoute = ($deviceRevokeStart !== false && $deviceRevokeEnd !== false)
    ? substr($source, $deviceRevokeStart, $deviceRevokeEnd - $deviceRevokeStart)
    : '';
$cloudMcpStart = strpos($source, "if(\$path==='/api/v1/mcp'&&\$method==='POST')");
$cloudMcpEnd = $cloudMcpStart === false ? false : strpos($source, "reply(404,['error'=>'not_found'])", $cloudMcpStart);
$cloudMcpRoute = ($cloudMcpStart !== false && $cloudMcpEnd !== false) ? substr($source, $cloudMcpStart, $cloudMcpEnd - $cloudMcpStart) : '';

$checks = [
    'pairing codes and signaling connection requests remain valid for 24 hours' => str_contains($source, 'INTERVAL 24 HOUR') && str_contains($source, "'expires_in'=>86400"),
    'DCP Cloud landing page supports all nine approved DCP locales and Core-first positioning' => count(array_filter(['ar','en','nl','es','pt','fr','de','zh','ja'], static fn($locale) => str_contains($source, "'".$locale."'=>['dir'"))) === 9 && str_contains($source, 'DCP Core executes locally under your policies') && str_contains($source, 'radial-gradient'),
    'production APP_KEY must be at least 32 printable non-placeholder characters' => str_contains($source, 'strlen($appKey)<32') && str_contains($source, 'replace[-_ ]?with'),
    'Cloud client allows slower but realistic network handshakes before timing out' => str_contains((string)file_get_contents(__DIR__ . '/../app/Services/CloudService.php'), 'CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>15'),
    'current and previous APP_KEY hashes are supported during rotation' => count($rotationHashes) === 2 && hash_equals($rotationHashes[0], dcp_cloud_hash_token($rotationToken, $currentKey)) && hash_equals($rotationHashes[1], dcp_cloud_hash_token($rotationToken, $previousKey)),
    'auth, account linking and pairing-code lookup accept previous-key tokens' => substr_count($source, 'hash_token_candidates(') >= 5,
    'token helper is denied to direct HTTP requests' => str_contains((string)file_get_contents(__DIR__ . '/../cloud/.htaccess'), 'RewriteRule ^token[.]php$ - [F,L,NC]'),
    'account device listings are rate limited' => str_contains($source, "rate_limit('device-list',240,60)"),
    'pairing decisions are rate limited' => str_contains($source, "rate_limit('pairing-decision',60,3600)"),
    'paired-device listings are rate limited' => str_contains($source, "rate_limit('paired-device-list',240,60)"),
    'device revocation revokes all related pairings transactionally' => str_contains($deviceRevokeRoute, "UPDATE device_pairings SET revoked_at=NOW()"),
    'device revocation expires pending pairing requests' => str_contains($deviceRevokeRoute, "UPDATE pairing_requests SET status='expired'"),
    'device revocation expires pending connection requests' => str_contains($deviceRevokeRoute, "UPDATE connection_requests SET status='expired'"),
    'pair-scope checks reject revoked owner devices' => str_contains($source, 'JOIN devices a ON a.id=p.owner_device AND a.revoked_at IS NULL'),
    'pair-scope checks reject revoked peer devices' => str_contains($source, 'JOIN devices b ON b.id=p.peer_device AND b.revoked_at IS NULL'),
    'pairing request codes cannot target revoked owners' => str_contains($source, 'JOIN devices owner ON owner.id=pc.owner_device AND owner.revoked_at IS NULL'),
    'pairing request lists hide revoked requesters' => str_contains($source, "AND x.revoked_at IS NULL ORDER BY r.created_at"),
    'paired-device lists hide revoked peers' => str_contains($source, "AND p.revoked_at IS NULL AND x.revoked_at IS NULL ORDER BY x.label"),
    'signal polling rejects revoked endpoints and expired requests' => str_contains($source, "JOIN devices a ON a.id=r.source_device AND a.revoked_at IS NULL JOIN devices z ON z.id=r.target_device AND z.revoked_at IS NULL WHERE r.id=? AND r.expires_at>NOW() AND r.status='pending'"),
    'new cloud schema stores pairing presence pause state' => str_contains($schema, 'presence_paused_at DATETIME NULL'),
    'existing cloud schema migration adds presence pause state idempotently' => str_contains($migration, 'information_schema.COLUMNS') && str_contains($migration, 'ADD COLUMN presence_paused_at DATETIME NULL'),
    'cloud health verifies the presence pause column before reporting healthy schema' => str_contains($source, 'SELECT presence_paused_at FROM device_pairings LIMIT 0'),
    'paired-device listing reports granted, paused and effective presence separately' => str_contains($source, "\$row['presence_granted']") && str_contains($source, "\$row['presence_paused']") && str_contains($source, "\$row['presence_enabled']"),
    'paused or unapproved presence hides online state and last-seen time' => str_contains($source, "if(!\$row['presence_enabled']){\$row['last_seen_at']=null;\$row['online']=null;}"),
    'pause/resume endpoint validates a boolean and requires an active paired presence grant' => str_contains($source, 'paused_boolean_required') && str_contains($source, 'presence_permission_not_granted') && str_contains($source, 'AND revoked_at IS NULL LIMIT 1'),
    'pause/resume updates only presence_paused_at and preserves signaling scopes' => str_contains($source, 'UPDATE device_pairings SET presence_paused_at=? WHERE id=? AND revoked_at IS NULL'),
    'presence scope authorization rejects a paused pairing while other scopes remain intact' => str_contains($source, "return \$scope!=='presence'||\$row['presence_paused_at']===null;"),
    'pair presence pause endpoint is rate limited' => str_contains($source, "rate_limit('pair-presence',120,3600)"),
    'Cloud MCP endpoint requires authenticated account bearer token' => str_contains($source, "if(\$path==='/api/v1/mcp'&&\$method==='POST')") && str_contains($source, '$u=auth_user();'),
    'Cloud MCP endpoint exposes scoped read-only device, pairing, resource, team and grant tools' => str_contains($mcpService, 'dcp_cloud_list_devices') && str_contains($mcpService, 'dcp_cloud_pairing_overview') && str_contains($mcpService, 'dcp_cloud_resource_discover') && str_contains($mcpService, 'dcp_cloud_list_teams') && str_contains($mcpService, 'dcp_cloud_list_resource_grants') && str_contains($mcpService, "'readOnlyHint'=>true"),
    'Cloud MCP endpoint does not expose arbitrary shell execution or raw terminal dispatch' => !str_contains($mcpService, 'dcp_terminal_execute') && !str_contains($mcpService, 'task.dispatch'),
    'Cloud MCP token creation issues a scoped-lifetime API token and supports owner-only revocation' => str_contains($source, "/api/v1/mcp-tokens") && str_contains($source, 'DELETE FROM api_tokens WHERE user_id=? AND id=?') && str_contains($source, "INTERVAL 30 DAY") && str_contains($source, 'scopes_json'),
    'Cloud API tokens persist explicit scopes and legacy account tokens retain wildcard compatibility' => str_contains($source, 'a.scopes_json AS api_token_scopes_json') && str_contains($source, "json_encode(['*'])") && str_contains($schema, 'scopes_json TEXT NOT NULL') && str_contains($migration, 'dcp_api_token_scopes_ddl'),
    'scoped Cloud MCP tokens are rejected by every ordinary Cloud REST route' => str_contains($source, 'function auth_user(bool $allowScopedMcpToken=false)') && str_contains($source, 'scoped_mcp_token_cannot_access_cloud_rest_api') && str_contains($source, '$u=auth_user(true);$scopes=') ,
    'Cloud readiness verifies the API token scopes migration before serving the upgraded MCP route' => str_contains($source, 'SELECT scopes_json FROM api_tokens LIMIT 0'),
    'Cloud MCP validates 2026 protocol metadata and method/name headers' => str_contains($source, 'mcp_request_metadata_header_mismatch') && str_contains($source, 'mcp_name_header_mismatch'),
];
$failed = 0;
foreach ($checks as $label => $ok) {
    echo ($ok ? 'PASS: ' : 'FAIL: ') . $label . PHP_EOL;
    if (!$ok) $failed++;
}
$probeKey = static function(string $key): string {
    $envFile = tempnam(sys_get_temp_dir(), 'dcp-cloud-env-');
    if ($envFile === false) return '';
    file_put_contents($envFile, 'APP_KEY=' . $key . PHP_EOL);
    $process = proc_open(
        [PHP_BINARY, __DIR__ . '/../cloud/index.php'],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        null,
        ['DCP_CLOUD_ENV' => $envFile, 'REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/']
    );
    if (!is_resource($process)) { @unlink($envFile); return ''; }
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]) ?: '';
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);
    @unlink($envFile);
    return $output;
};
$validKeyOutput = $probeKey(str_repeat('A', 40) . '!@#$%^');
$shortKeyOutput = $probeKey('short');
$placeholderKeyOutput = $probeKey('REPLACE_WITH_AT_LEAST_64_RANDOM_HEX_CHARACTERS');
$runtimeChecks = [
    '46-character printable production-style APP_KEY is accepted' => str_contains($validKeyOutput, 'DCP Cloud') && !str_contains($validKeyOutput, 'security key is not configured'),
    'short APP_KEY is rejected before database access' => str_contains($shortKeyOutput, 'DCP Cloud security key is not configured.'),
    'example placeholder APP_KEY is rejected before database access' => str_contains($placeholderKeyOutput, 'DCP Cloud security key is not configured.'),
];
foreach ($runtimeChecks as $label => $ok) {
    echo ($ok ? 'PASS: ' : 'FAIL: ') . $label . PHP_EOL;
    if (!$ok) $failed++;
}
echo $failed === 0 ? "ALL CLOUD CONTRACT CHECKS PASSED\n" : "$failed CLOUD CONTRACT CHECK(S) FAILED\n";
exit($failed === 0 ? 0 : 1);
