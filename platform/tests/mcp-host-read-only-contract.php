<?php
declare(strict_types=1);
$root=dirname(__DIR__,2);
$server=(string)file_get_contents($root.'/platform/plugins/tools/mcp-host/server.php');
$registry=(string)file_get_contents($root.'/platform/app/Services/DcpToolRegistry.php');
$checks=[
 'MCP host supports an explicit read-only profile'=>str_contains($server,"getenv('DCP_MCP_READ_ONLY') === '1'"),
 'Read-only profile exposes only tools explicitly marked readOnlyHint'=>str_contains($server,'readOnlyHint')&&str_contains($server,'array_filter($tools'),
 'Read-only profile builds an exact allowed-tool name set'=>str_contains($server,'$allowedToolNames = array_fill_keys('),
 'Every tools/call request is checked against the read-only allowlist'=>str_contains($server,'$readOnlyMode && !isset($allowedToolNames[$name])'),
 'Memory MCP tools exposed to read-only agents are read-only only'=>str_contains($server,'array_slice($memoryTools, 0, 3)')&&str_contains($server,'dcp_memory_read'),
 'DCP tool registry marks destructive operations as non-read-only'=>str_contains($registry,"'readOnlyHint'=>false"),
];
$failed=0;
foreach($checks as $name=>$ok){echo ($ok?'PASS':'FAIL').': '.$name.PHP_EOL;if(!$ok)$failed++;}
echo 'DCP_MCP_READ_ONLY_CONTRACT='.count($checks).' checks, '.$failed.' failed'.PHP_EOL;
if($failed>0)exit(1);

require __DIR__.'/chatgpt-secure-mcp-tunnel-contract.php';
