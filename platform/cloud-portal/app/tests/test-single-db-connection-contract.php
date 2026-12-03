<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$front = file_get_contents($root . '/index.php');
$legacy = file_get_contents($root . '/legacy/index.php');
$portal = file_get_contents($root . '/legacy/external-agent-portal.php');

$assert = static function (bool $ok, string $message): void {
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
};

$assignment = is_string($front) ? strpos($front, '$GLOBALS[\'DCP_SHARED_PDO\'] = $pdo;') : false;
$include = is_string($front) ? strpos($front, "require \$dcpProjectRoot . '/legacy/index.php';") : false;
$assert($assignment !== false && $include !== false && $assignment < $include,
    'front controller shares its bootstrap PDO before loading the legacy API');
$assert(is_string($legacy) && str_contains($legacy, '$shared=$GLOBALS[\'DCP_SHARED_PDO\']??null;') && str_contains($legacy, 'if($shared instanceof PDO)return $pdo=$shared;'),
    'legacy db() reuses the shared request PDO and retains a standalone fallback');
$assert(is_string($portal) && str_contains($portal, 'setInterval(()=>{if(document.visibilityState===\'visible\')refresh()},120000)') && !str_contains($portal, 'setInterval(refresh,4000)'),
    'browser gateway polling is reduced to 120 seconds and pauses in hidden tabs');

echo "All shared-database connection assertions passed.\n";
