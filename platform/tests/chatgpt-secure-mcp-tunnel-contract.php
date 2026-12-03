<?php
declare(strict_types=1);
$repoRoot=dirname(__DIR__,2);
$script=(string)file_get_contents($repoRoot.'/Installers/tunnels/setup-chatgpt-secure-mcp-tunnel.sh');
$doc=(string)file_get_contents($repoRoot.'/platform/docs/CHATGPT-SECURE-MCP-TUNNEL.md');
$checks=[
 'tunnel runtime API key and DCP MCP bearer token use separate protected files' => str_contains($script,'openai-tunnel-runtime.key') && str_contains($script,'openai-mcp-token') && str_contains($script,'chmod 600 "$RUNTIME_KEY_FILE"') && str_contains($script,'chmod 600 "$MCP_TOKEN_FILE" "$MCP_TOKEN_ID_FILE"'),
 'profile references the runtime key and MCP token through file references' => str_contains($script,'api_key: file:$RUNTIME_KEY_FILE') && str_contains($script,'Authorization: file:$MCP_TOKEN_FILE'),
 'DCP Local target remains loopback-only' => str_contains($script,'http://127.0.0.1:60776/mcp') && str_contains($script,'listen_addr: 127.0.0.1:60779'),
 'static bearer-token target disables tunnel OAuth discovery' => str_contains($script,'MCP_OAUTH_DISCOVERY=disabled tunnel-client doctor') && str_contains($doc,'MCP_OAUTH_DISCOVERY=disabled tunnel-client run'),
 'setup does not start the tunnel runtime automatically' => str_contains($script,'No tunnel runtime was started.') && !str_contains($script,"\nMCP_OAUTH_DISCOVERY=disabled tunnel-client run"),
 'existing DCP MCP token can be reused without reading an unset scope variable' => str_contains($script,'newly created with the selected scopes or reused unchanged.') && !str_contains($script,'scopes: $MCP_SCOPES'),
 'default scopes are read-first and exclude local mutation/execute' => str_contains($script,'platform.read,terminal.safe-read,filesystem.read,resource.discover,resource.invoke,memory.read,browser.read') && !str_contains($script,'filesystem.write') && !str_contains($script,'terminal.execute'),
 'tunnel docs require target ChatGPT workspace association and separate runtime/management permissions' => str_contains($doc,'target ChatGPT workspace') && str_contains($doc,'Tunnels Read + Use') && str_contains($doc,'Tunnels Read + Manage'),
 'current ChatGPT plan guidance does not claim Go eligibility' => str_contains($doc,'Go is not listed as eligible') && !str_contains($doc,'Pro can connect with read/fetch permissions only'),
];
$failed=0;foreach($checks as $label=>$ok){echo ($ok?'PASS: ':'FAIL: ').$label.PHP_EOL;if(!$ok)$failed++;}
echo 'CHATGPT_SECURE_MCP_TUNNEL_CONTRACT checks='.count($checks).' failed='.$failed.PHP_EOL;
exit($failed?1:0);
