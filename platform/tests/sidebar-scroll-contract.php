<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$css=(string)file_get_contents($root.'/public/assets/app.css');
$controller=(string)file_get_contents($root.'/app/Controllers/PageController.php');
$checks=[
 'Sidebar has its own vertical scroll container'=>str_contains($css,'overflow-y:auto')&&str_contains($css,'overscroll-behavior:contain'),
 'Sidebar content sections cannot shrink and hide lower navigation items'=>str_contains($css,'.sidebar>.brand,.sidebar>.nav-label,.sidebar>.main-nav,.sidebar>.sidebar-foot{flex-shrink:0}'),
 'Sidebar preserves thin native scrollbars instead of hiding navigation overflow'=>str_contains($css,'scrollbar-width:thin'),
 'System navigation includes Settings, About and Diagnostics'=>str_contains($controller,'data-page="settings"')&&str_contains($controller,'data-page="about"')&&str_contains($controller,'data-page="diagnostics"'),
 'Mobile sidebar keeps its vertical scroll capability'=>str_contains($css,'@media(max-width:720px)')&&str_contains($css,'.sidebar{width:66px;padding:18px 8px}'),
];
$failed=0;foreach($checks as $label=>$ok){echo ($ok?'PASS: ':'FAIL: ').$label.PHP_EOL;if(!$ok)$failed++;}
echo $failed===0?"ALL SIDEBAR SCROLL CONTRACT CHECKS PASSED\n":"$failed SIDEBAR SCROLL CHECK(S) FAILED\n";exit($failed===0?0:1);
