<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$js=(string)file_get_contents($root.'/public/assets/app.js');
$css=(string)file_get_contents($root.'/public/assets/app.css');
$runner=(string)file_get_contents(__DIR__.'/run.php');
$version=json_decode((string)file_get_contents($root.'/version.json'),true);
$session=(string)file_get_contents(__DIR__.'/session006-regression-contract.php');
$checks=[
 'Desktop Commander account usage is queried on application launch and agent-list refresh' => str_contains($js,"api('/api/desktop-commander/usage')") && str_contains($js,'loadAgents();try{const cfg') && str_contains($js,'refreshDesktopCommanderUsage()'),
 'Desktop Commander usage no longer contains a hard-coded or dated remaining-call snapshot' => !str_contains($js,'8,800') && !str_contains($js,'Last known snapshot'),
 'Desktop Commander usage card shows percentage and clearly marks estimated calls' => str_contains($js,'d.remaining_calls_estimate') && str_contains($js,'d.monthly_limit') && str_contains($js,'remaining_percent') && str_contains($js,'<strong>~'),
 'Desktop Commander usage is a terminal query with no OAuth connect/disconnect UI' => str_contains($js,'Retry terminal query') && !str_contains($js,'data-dc-connect') && !str_contains($js,'data-dc-disconnect'),
 'All three adapters render the same nested usage panel component' => str_contains($js,'id="dc-usage-panel"') && str_contains($js,'id="dsh-usage-panel"') && str_contains($js,'id="dcp-local-usage"'),
 'Shared usage panel has consistent border, radius, surface and typography' => str_contains($css,'.agent-usage-panel{') && str_contains($css,'border:1px solid var(--border)') && str_contains($css,'border-radius:9px') && str_contains($css,'font-size:23px'),
 'DCP Local usage is inside its agent card and remains live per refresh' => str_contains($js,'api(\'/api/usage\')') && str_contains($js,'No monthly request cap in this release') && !str_contains($js,'agent-usage-inline'),
 'DSH usage reads its local projection and reports model calls plus token totals' => str_contains($js,'refreshDshUsage') && str_contains($js,'month_calls') && str_contains($js,'month_tokens'),
 'Agent usage layout regression is registered in the platform suite' => str_contains($runner,"require __DIR__ . '/agent-usage-layout-contract.php';"),
 'DSH usage metrics regression is registered in the platform suite' => str_contains($runner,"require __DIR__ . '/agent-usage-metrics-contract.php';"),
 'DCP package build metadata is incremented' => (int)($version['build']??0)===130 && str_contains($session,'===130'),
];
$failed=0;foreach($checks as $label=>$ok){echo ($ok?'PASS: ':'FAIL: ').$label.PHP_EOL;if(!$ok)$failed++;}
echo $failed===0?"ALL AGENT USAGE LAYOUT CONTRACT CHECKS PASSED\n":"$failed AGENT USAGE LAYOUT CONTRACT CHECK(S) FAILED\n";exit($failed===0?0:1);
