<?php
declare(strict_types=1);
$source=file_get_contents(__DIR__.'/../resources/official-gateway/external-agent-api.php');
$pairing=file_get_contents(__DIR__.'/../../legacy/index.php');
$checks=[
  'request activity extends 24-hour retention'=>str_contains($source,"expires_at=DATE_ADD(NOW(),INTERVAL 24 HOUR),idle_expires_at=DATE_ADD(NOW(),INTERVAL 1 HOUR) WHERE id=? AND status='approved'"),
  'owner approval starts fresh retention'=>str_contains($source,"expires_at=DATE_ADD(NOW(),INTERVAL 24 HOUR),idle_expires_at=DATE_ADD(NOW(),INTERVAL 1 HOUR) WHERE id=? AND owner_device=?"),
  'local result activity extends retention'=>str_contains($source,"UPDATE external_agent_sessions SET last_activity_at=NOW(),expires_at=DATE_ADD(NOW(),INTERVAL 24 HOUR),idle_expires_at=DATE_ADD(NOW(),INTERVAL 1 HOUR) WHERE id=? AND owner_device=? AND status='approved'"),
  'session remains PIN-gated and owner-approved'=>str_contains($source,'Awaiting owner approval in DCP.'),
  'unused device invitation lasts 24 hours'=>str_contains($pairing,"pairing_codes(id,owner_device,code_hash,expires_at) VALUES(?,?,?,DATE_ADD(NOW(),INTERVAL 24 HOUR))") && str_contains($pairing,"expires_in'=>86400"),
  'pairing approval request remains separately bounded'=>str_contains($pairing,"pairing_requests(id,pairing_code_id,owner_device,requester_device,status,expires_at) VALUES(?,?,?,?,'pending',DATE_ADD(NOW(),INTERVAL 10 MINUTE))"),
];
$failed=0;foreach($checks as $label=>$ok){echo ($ok?'PASS':'FAIL').': '.$label.PHP_EOL;if(!$ok)$failed++;}exit($failed?1:0);
