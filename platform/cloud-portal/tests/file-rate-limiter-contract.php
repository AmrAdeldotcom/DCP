<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/app/Infrastructure/Security/FileRateLimiter.php';

use DCP\Infrastructure\Security\FileRateLimiter;

$root = sys_get_temp_dir() . '/dcp-file-rate-limit-' . bin2hex(random_bytes(6));
$failures = 0;
$check = static function (bool $ok, string $label) use (&$failures): void {
    echo ($ok ? 'PASS: ' : 'FAIL: ') . $label . PHP_EOL;
    if (!$ok) $failures++;
};
$removeTree = static function (string $path) use (&$removeTree): void {
    if (!is_dir($path)) { @unlink($path); return; }
    foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $entry) {
        $child = $path . DIRECTORY_SEPARATOR . $entry;
        is_dir($child) ? $removeTree($child) : @unlink($child);
    }
    @rmdir($path);
};

try {
    $limiter = new FileRateLimiter($root);
    $now = 1_800_000_010;
    $check($limiter->hit('login', 'ip-hash-a', 2, 60, $now) === 0, 'First request is allowed');
    $check($limiter->hit('login', 'ip-hash-a', 2, 60, $now + 1) === 0, 'Request within configured limit is allowed');
    $retry = $limiter->hit('login', 'ip-hash-a', 2, 60, $now + 2);
    $check($retry > 0 && $retry <= 60, 'Request above limit is denied with bounded Retry-After');
    $check($limiter->hit('login', 'ip-hash-b', 2, 60, $now + 2) === 0, 'Rate-limit identities are isolated');
    $check($limiter->hit('login', 'ip-hash-a', 2, 60, $now + 60) === 0, 'A new fixed window resets the counter');

    $directory = $root . '/rate-limits';
    $files = glob($directory . '/*.json') ?: [];
    $locks = glob($directory . '/*.lock') ?: [];
    $private = is_dir($directory) && ((fileperms($directory) & 0777) === 0700);
    foreach (array_merge($files, $locks) as $file) $private = $private && ((fileperms($file) & 0777) === 0600);
    $check($private && count($files) === 2, 'Rate-limit state and locks use private file permissions');
    if (function_exists('pcntl_fork')) {
        $concurrentRoot = $root . '/concurrent';
        $children = [];
        for ($i = 0; $i < 12; $i++) {
            $pid = pcntl_fork();
            if ($pid === -1) throw new RuntimeException('Unable to fork rate-limit worker.');
            if ($pid === 0) {
                $worker = new FileRateLimiter($concurrentRoot);
                $result = $worker->hit('concurrent', 'shared-identity', 4, 60, 1_800_000_010);
                file_put_contents($concurrentRoot . '/worker-' . getmypid(), (string)$result);
                exit(0);
            }
            $children[] = $pid;
        }
        foreach ($children as $pid) pcntl_waitpid($pid, $status);
        $allowed = 0;
        foreach (glob($concurrentRoot . '/worker-*') ?: [] as $resultFile) {
            if ((int)file_get_contents($resultFile) === 0) $allowed++;
        }
        $check($allowed === 4, 'Concurrent workers cannot exceed the shared fixed-window quota');
    }

} catch (Throwable $error) {
    $check(false, 'File rate limiter operation: ' . $error::class . ' ' . $error->getMessage());
} finally {
    $removeTree($root);
}
echo $failures === 0 ? "FILE_RATE_LIMITER_PASS\n" : "{$failures} FILE_RATE_LIMITER_CHECK(S) FAILED\n";
exit($failures === 0 ? 0 : 1);
