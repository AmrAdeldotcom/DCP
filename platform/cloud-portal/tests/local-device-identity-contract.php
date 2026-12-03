<?php
declare(strict_types=1);
require_once __DIR__.'/../app/resources/open-source-cloud-baseline/LocalDeviceIdentity.php';

$oldKey = getenv('APP_KEY');
$currentKey = str_repeat('c', 64);
$previousKey = str_repeat('p', 64);
putenv('APP_KEY='.$currentKey);

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE devices (
 id TEXT PRIMARY KEY,
 user_id INTEGER NULL,
 label TEXT NOT NULL,
 platform TEXT NOT NULL,
 token_hash TEXT NOT NULL UNIQUE,
 last_seen_at TEXT NULL,
 revoked_at TEXT NULL
)');

$hashCurrent = static fn(string $token): string => hash_hmac('sha256', $token, $currentKey);
$hashCandidates = static fn(string $token): array => [
    hash_hmac('sha256', $token, $currentKey),
    hash_hmac('sha256', $token, $previousKey),
];
$checks = 0;
$check = static function(bool $ok, string $label) use (&$checks): void {
    if (!$ok) { fwrite(STDERR, 'FAIL: '.$label.PHP_EOL); exit(1); }
    echo 'PASS: '.$label.PHP_EOL;
    $checks++;
};
$register = static fn(array $body): array => dcp_cloud_register_local_device_identity($pdo, $body, $hashCurrent, $hashCandidates);
$id = '03b1e6c3-5b84-40d5-a721-4f6a075e91a9';
$token = bin2hex(random_bytes(32));
$body = ['device_id'=>$id,'device_token'=>$token,'label'=>'Amrs-Mac-Pro','platform'=>'Darwin x86_64'];

$created = $register($body);
$row = $pdo->query('SELECT id,user_id,label,platform,token_hash,revoked_at FROM devices WHERE id='.$pdo->quote($id))->fetch(PDO::FETCH_ASSOC);
$check(($created['status']??0)===201 && ($created['body']['registered']??false)===true && ($created['body']['device_id']??'')===$id, 'Locally generated UUID/token are accepted without Cloud replacing the identity');
$check(is_array($row) && $row['user_id']===null && hash_equals($hashCurrent($token),(string)$row['token_hash']) && !hash_equals($token,(string)$row['token_hash']), 'Only a keyed token hash is stored; no account is linked implicitly');
$check(!array_key_exists('device_token',$created['body']), 'Registration response never returns the device bearer token');

$retry = $register(array_replace($body,['label'=>'Amrs-Mac-Pro Renamed']));
$row = $pdo->query('SELECT COUNT(*) FROM devices WHERE id='.$pdo->quote($id))->fetchColumn();
$label = $pdo->query('SELECT label FROM devices WHERE id='.$pdo->quote($id))->fetchColumn();
$check(($retry['status']??0)===200 && ($retry['body']['idempotent']??false)===true && (int)$row===1, 'Same ID/token retry is idempotent and does not create a duplicate');
$check($label==='Amrs-Mac-Pro Renamed', 'Idempotent retry refreshes safe device metadata');

$conflict = $register(array_replace($body,['device_token'=>bin2hex(random_bytes(32))]));
$check(($conflict['status']??0)===409 && ($conflict['body']['error']??'')==='device_identity_conflict', 'Existing device ID rejects a different bearer token');

$tokenReuseId = '13b1e6c3-5b84-40d5-a721-4f6a075e91a9';
$tokenReuse = $register(['device_id'=>$tokenReuseId,'device_token'=>$token,'label'=>'Other device','platform'=>'Darwin']);
$check(($tokenReuse['status']??0)===409 && ($tokenReuse['body']['error']??'')==='device_token_already_registered', 'A token already bound to another device ID cannot be reused');

$pdo->prepare('UPDATE devices SET user_id=7 WHERE id=?')->execute([$id]);
$linkedRetry = $register($body);
$userId = $pdo->query('SELECT user_id FROM devices WHERE id='.$pdo->quote($id))->fetchColumn();
$check(($linkedRetry['status']??0)===200 && (int)$userId===7, 'Idempotent registration preserves an existing account link');

$pdo->prepare('UPDATE devices SET revoked_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$id]);
$revoked = $register($body);
$check(($revoked['status']??0)===409 && ($revoked['body']['error']??'')==='device_identity_revoked', 'Revoked identity cannot be silently re-registered');

$badId = $register(['device_id'=>'not-a-uuid','device_token'=>$token]);
$badToken = $register(['device_id'=>'23b1e6c3-5b84-40d5-a721-4f6a075e91a9','device_token'=>'short']);
$check(($badId['status']??0)===422 && ($badToken['status']??0)===422, 'Malformed UUID and token are rejected before database writes');

$rotationId = '43b1e6c3-5b84-40d5-a721-4f6a075e91a9';
$rotationToken = bin2hex(random_bytes(32));
$previousHash = hash_hmac('sha256',$rotationToken,$previousKey);
$pdo->prepare('INSERT INTO devices(id,user_id,label,platform,token_hash,last_seen_at) VALUES(?,NULL,?,?,?,CURRENT_TIMESTAMP)')
    ->execute([$rotationId,'Old label','Darwin',$previousHash]);
$rotated = $register(['device_id'=>$rotationId,'device_token'=>$rotationToken,'label'=>'Rotated key','platform'=>'Darwin x86_64']);
$rotatedHash = $pdo->query('SELECT token_hash FROM devices WHERE id='.$pdo->quote($rotationId))->fetchColumn();
$check(($rotated['status']??0)===200 && hash_equals($hashCurrent($rotationToken),(string)$rotatedHash), 'Previous APP_KEY hash is accepted once and upgraded to the current keyed hash');

$routeSource = file_get_contents(__DIR__.'/../legacy/index.php');
$check(is_string($routeSource) && str_contains($routeSource,'LocalDeviceIdentity.php') && str_contains($routeSource,'dcp_cloud_register_local_device_identity') && str_contains($routeSource,"identity'=>'anonymous'"), 'Active production API route uses local-owned registration when supplied and retains legacy-client compatibility');

echo 'LOCAL_DEVICE_IDENTITY_CONTRACT checks='.$checks.PHP_EOL;
if ($oldKey === false) putenv('APP_KEY'); else putenv('APP_KEY='.$oldKey);
