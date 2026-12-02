<?php
declare(strict_types=1);
$service=(string)file_get_contents(__DIR__.'/../app/Services/ManualInstallAssistantService.php');
$api=(string)file_get_contents(__DIR__.'/../app/Controllers/ApiController.php');
$page=(string)file_get_contents(__DIR__.'/../app/Controllers/PageController.php');
$js=(string)file_get_contents(__DIR__.'/../public/assets/app.js');
$css=(string)file_get_contents(__DIR__.'/../public/assets/app.css');
$checks=[
 'Overview shows Open Browser beside Open AI Chat' => preg_match('/class="page-heading-actions"[^>]*>.*?id="open-browser".*?Open Browser.*?data-go="chat".*?Open AI Chat/s',$page)===1,
 'Open Browser uses the canonical local DCP URL on port 60776, not an arbitrary user-supplied URL' => str_contains($service,'http://127.0.0.1:60776/') && str_contains($service,"'dsh','dcp'"),
 'macOS launches the URL through the system open command' => str_contains($service,'/usr/bin/open') && str_contains($service,'escapeshellarg'),
 'Windows launches the URL through Start-Process default handler' => str_contains($service,'Start-Process -FilePath'),
 'Linux verifies the launched browser process instead of trusting detached shell exit status' => str_contains($service,'ps -p') && str_contains($service,'pgrep -x'),
 'Linux refuses to launch without a graphical desktop session' => str_contains($service,'No graphical desktop session is available.'),
 'Linux launches an installed browser executable directly, bypassing broken MIME associations' => str_contains($service,"'firefox','firefox-esr','chromium'") && !str_contains($service,'xdg-open'),
 'DCP exposes a dedicated POST endpoint protected by the standard CSRF middleware' => str_contains($api,"path==='/api/open-browser'") && str_contains($api,"openBrowser('dcp')") && str_contains($api,'if($method===\'POST\')$this->csrf();'),
 'Overview browser button calls the API and reports errors' => str_contains($js,"$('#open-browser')?.addEventListener") && str_contains($js,"api('/api/open-browser',{},'POST')") && str_contains($js,'Could not open the default browser'),
 'Overview action buttons remain aligned and responsive' => str_contains($css,'.page-heading-actions{') && str_contains($css,'@media(max-width:720px){.page-heading-actions'),
];
$failed=0;foreach($checks as $label=>$ok){echo ($ok?'PASS: ':'FAIL: ').$label.PHP_EOL;if(!$ok)$failed++;}
echo $failed===0?"ALL OPEN BROWSER CONTRACT CHECKS PASSED\n":"$failed OPEN BROWSER CONTRACT CHECK(S) FAILED\n";exit($failed===0?0:1);
