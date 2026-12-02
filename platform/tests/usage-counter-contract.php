<?php
declare(strict_types=1);
$db = (string)file_get_contents(__DIR__ . '/../app/Core/Database.php');
$api = (string)file_get_contents(__DIR__ . '/../app/Controllers/ApiController.php');
$ui = (string)file_get_contents(__DIR__ . '/../public/assets/app.js');
$checks = [
 'DCP Local monthly usage is persisted per month and service' => str_contains($db, 'CREATE TABLE IF NOT EXISTS api_usage_monthly') && str_contains($db, 'PRIMARY KEY(month,service)'),
 'DCP Local counts API and MCP requests without imposing a quota' => str_contains($api, "str_starts_with(\$path,'/api/')||\$path==='/mcp'") && str_contains($api, "'limit'=>null,'unlimited'=>true"),
 'DCP Local usage endpoint exposes the current monthly count' => str_contains($api, "path==='/api/usage'") && str_contains($api, "'requests'=>(int)\$row['request_count']"),
 'Connections UI shows DCP Local monthly request count' => str_contains($ui, "api('/api/usage')") && str_contains($ui, 'No monthly request cap in this release'),
 'Desktop Commander usage uses the existing saved device session and who_am_i terminal query' => str_contains($api, "path==='/api/desktop-commander/usage'") && str_contains((string)file_get_contents(__DIR__.'/../app/Services/DesktopCommanderUsageService.php'),'who_am_i') && str_contains((string)file_get_contents(__DIR__.'/../app/Services/DesktopCommanderUsageService.php'),'.desktop-commander-device') && str_contains($ui, "api('/api/desktop-commander/usage')"),
 'Desktop Commander usage does not create a second OAuth flow or persist duplicate credentials' => !str_contains((string)file_get_contents(__DIR__.'/../app/Services/DesktopCommanderUsageService.php'),'/authorize') && !str_contains((string)file_get_contents(__DIR__.'/../app/Services/DesktopCommanderUsageService.php'),'oauth_client_id') && !str_contains($api,"path==='/api/desktop-commander/connect'"),
 'DSH exposes local monthly model-call and token usage from session projections' => str_contains($api, "path==='/api/agents/deepseek-harness/usage'") && str_contains((string)file_get_contents(__DIR__.'/../app/Services/DeepSeekHarnessUsageService.php'),'harnessDesktopInsights') && str_contains($ui,'refreshDshUsage'),
 'All three usage panels share one visual component' => str_contains($ui,'agent-usage-panel') && str_contains($ui,'dcp-local-usage') && str_contains($ui,'dc-usage-panel') && str_contains($ui,'dsh-usage-panel'),
];
$failed=0;foreach($checks as $label=>$ok){echo ($ok?'PASS: ':'FAIL: ').$label.PHP_EOL;if(!$ok)$failed++;}
echo $failed===0?"ALL USAGE COUNTER CONTRACT CHECKS PASSED\n":"$failed USAGE COUNTER CONTRACT CHECK(S) FAILED\n";
exit($failed===0?0:1);
