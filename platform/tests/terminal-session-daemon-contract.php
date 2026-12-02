<?php
declare(strict_types=1);
$client=(string)file_get_contents(__DIR__.'/../app/Services/DcpTerminalSessionClient.php');
$checks=[
 'Unix terminal daemon is launched through a descriptor-isolating Bash wrapper'=>str_contains($client,'for fd in {3..255}; do eval')&&str_contains($client,'nohup /bin/bash -c '),
 'daemon launcher explicitly documents the inherited PHP web listener regression'=>str_contains($client,"PHP web server's listening socket")&&str_contains($client,'dead listener that accepts no requests'),
 'daemon still starts with the private runtime path and detached stdio'=>str_contains($client,'escapeshellarg($script)')&&str_contains($client,'escapeshellarg($this->runtime)')&&str_contains($client,'>/dev/null 2>&1 < /dev/null'),
];
$failed=0;foreach($checks as $label=>$ok){echo ($ok?'PASS: ':'FAIL: ').$label.PHP_EOL;if(!$ok)$failed++;}
if($failed)throw new RuntimeException($failed.' terminal daemon contract(s) failed.');echo "ALL TERMINAL SESSION DAEMON CONTRACTS PASSED\n";
