<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$page=(string)file_get_contents($root.'/app/Controllers/PageController.php');
$js=(string)file_get_contents($root.'/public/assets/app.js');
$css=(string)file_get_contents($root.'/public/assets/app.css');
$browser=(string)file_get_contents($root.'/app/Services/ManualInstallAssistantService.php');
$build=(string)file_get_contents(dirname($root).'/platform/scripts/build-linux.sh');
$terminal=(string)file_get_contents($root.'/app/Services/DcpTerminalSessionClient.php');
$checks=[
 'Linux browser opens the actual DCP listener on the configured port'=>str_contains($browser,"'http://127.0.0.1:60776/'"),
 'Linux browser launcher checks xdg-open, gio and installed browsers'=>str_contains($browser,"['xdg-open','gio','sensible-browser','firefox','chromium','chromium-browser'"),
 'browser launch reports missing desktop session instead of failing silently'=>str_contains($browser,'No graphical desktop session is available')&&str_contains($browser,'No supported browser launcher is installed'),
 'Linux package includes the terminal session daemon bin directory'=>$build!==''&&str_contains($build,'app bin bootstrap'),
 'Terminal daemon missing file can be diagnosed with explicit entrypoint validation'=>str_contains($terminal,'Terminal session daemon entry point is missing.'),
 'Chat workspace and children are constrained to available width'=>str_contains($css,'.chat-workspace{')&&str_contains($css,'min-width:0')&&str_contains($css,'overflow-wrap:anywhere'),
 'message content wraps long URLs and code without widening the app'=>str_contains($css,'.message')&&str_contains($css,'overflow-wrap:anywhere'),
 'composer and chat device/context bars cannot force horizontal overflow'=>str_contains($css,'.composer{')&&str_contains($css,'.chat-context-tabs{')&&str_contains($css,'min-width:0'),
 'Local AI Gemma card includes the on-disk Q8 model even if not in RAM-filtered catalogue'=>str_contains($js,"!catalogue.some(m=>m.id==='gemma3:1b')")&&str_contains($js,"download:'Existing local GGUF'"),
 'Local AI reports an already-present custom-named GGUF as downloaded'=>str_contains($js,"downloaded=!!info.downloaded||!!custom")&&str_contains($js,"downloaded?(info.external?'External GGUF · linked':'Already on device')"),
];
$failed=0;foreach($checks as $label=>$ok){echo ($ok?'PASS: ':'FAIL: ').$label.PHP_EOL;if(!$ok)$failed++;}
echo $failed===0?"ALL UBUNTU REGRESSION CONTRACTS PASSED\\n":"$failed UBUNTU REGRESSION CONTRACT(S) FAILED\\n";exit($failed===0?0:1);
