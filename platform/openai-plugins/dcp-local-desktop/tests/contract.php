<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$checks = 0;
$failures = [];
$check = static function (bool $condition, string $label) use (&$checks, &$failures): void {
    $checks++;
    if ($condition) {
        echo "PASS {$label}\n";
    } else {
        $failures[] = $label;
        echo "FAIL {$label}\n";
    }
};

$plugin = json_decode((string)file_get_contents($root . '/plugin.json'), true);
$mcp = json_decode((string)file_get_contents($root . '/mcp.json'), true);
$compat = json_decode((string)file_get_contents($root . '/.mcp.json'), true);
$check(is_array($plugin), 'plugin manifest is valid JSON');
$check(is_array($mcp), 'root MCP manifest is valid JSON');
$check(is_array($compat), 'compatibility MCP manifest is valid JSON');
$check(($plugin['name'] ?? '') === 'dcp-local-desktop', 'package identity is stable');
$check(($plugin['mcpServers'] ?? '') === './.mcp.json', 'plugin manifest references compatibility MCP manifest');
$server = $mcp['mcpServers']['dcp-local'] ?? [];
$check(($server['type'] ?? '') === 'stdio', 'local MCP transport is STDIO');
$check(($server['command'] ?? '') === 'php', 'launcher uses PHP CLI');
$check(($server['args'][0] ?? '') === '${PLUGIN_ROOT}/launch.php', 'MCP launches the package-local shim');
$check(($server['env']['DCP_MCP_READ_ONLY'] ?? '') === '1', 'MCP environment requests read-only mode');
$check($mcp === $compat, 'root and compatibility manifests match');

$launcher = (string)file_get_contents($root . '/launch.php');
$check(str_contains($launcher, "putenv('DCP_MCP_READ_ONLY=1')"), 'launcher forcibly enables read-only mode');
$check(str_contains($launcher, 'DCP_PLATFORM_ROOT'), 'launcher supports an explicit DCP platform root');
$check(str_contains($launcher, 'mcp-host') && str_contains($launcher, 'server.php'), 'launcher delegates to the first-party DCP MCP host');
$check(!str_contains($launcher, 'DCP_MCP_READ_ONLY=0'), 'launcher contains no read-write override');
$manifest = (string)file_get_contents($root . '/plugin.json') . (string)file_get_contents($root . '/mcp.json');
$check(!str_contains($manifest, 'Bearer ') && !str_contains($manifest, 'api_key') && !str_contains($manifest, 'client_secret'), 'package manifests contain no credential literals');

$platform = dirname($root, 2);
$check(is_file($platform . '/plugins/tools/mcp-host/server.php'), 'first-party DCP MCP host exists in this source tree');

echo "DCP_OPENAI_DESKTOP_MCP_PACKAGE checks={$checks} failed=" . count($failures) . "\n";
exit($failures === [] ? 0 : 1);
