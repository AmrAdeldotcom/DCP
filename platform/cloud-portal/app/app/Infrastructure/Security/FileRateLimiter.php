<?php
declare(strict_types=1);

namespace DCP\Infrastructure\Security;

use RuntimeException;

/**
 * File-backed fixed-window rate limiter for shared hosting.
 * It deliberately avoids a MySQL write/read pair on every API request.
 */
final class FileRateLimiter
{
    public function __construct(private readonly string $privateRoot)
    {
    }

    /** Returns zero when allowed, otherwise the number of seconds until reset. */
    public function hit(string $bucket, string $identity, int $limit, int $windowSeconds, ?int $now = null): int
    {
        if ($bucket === '' || $identity === '' || $limit < 1 || $windowSeconds < 1 || $windowSeconds > 86400) {
            throw new RuntimeException('Invalid rate-limit policy.');
        }

        $directory = rtrim($this->privateRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'rate-limits';
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Rate-limit storage is unavailable.');
        }
        @chmod($directory, 0700);

        $path = $directory . DIRECTORY_SEPARATOR . hash('sha256', $bucket . "\0" . $identity) . '.json';
        $lock = @fopen($path . '.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('Rate-limit lock is unavailable.');
        }
        @chmod($path . '.lock', 0600);

        $now ??= time();
        $slot = intdiv($now, $windowSeconds);
        $retryAfter = max(1, (($slot + 1) * $windowSeconds) - $now);

        try {
            if (!flock($lock, LOCK_EX)) {
                throw new RuntimeException('Rate-limit lock is unavailable.');
            }

            $hits = 0;
            $raw = @file_get_contents($path);
            if (is_string($raw) && $raw !== '') {
                $state = json_decode($raw, true);
                if (!is_array($state) || !isset($state['slot'], $state['hits'])) {
                    $hits = $limit; // Fail closed on a corrupt counter.
                } elseif ((int)$state['slot'] === $slot) {
                    $hits = max(0, (int)$state['hits']);
                }
            }

            if ($hits >= $limit) {
                return $retryAfter;
            }

            $payload = json_encode(['slot' => $slot, 'hits' => $hits + 1], JSON_UNESCAPED_SLASHES);
            if (!is_string($payload)) {
                throw new RuntimeException('Rate-limit state encoding failed.');
            }
            $temporary = @tempnam($directory, '.rate-');
            if ($temporary === false) {
                throw new RuntimeException('Rate-limit temporary file is unavailable.');
            }
            if (@file_put_contents($temporary, $payload, LOCK_EX) === false) {
                @unlink($temporary);
                throw new RuntimeException('Rate-limit state write failed.');
            }
            @chmod($temporary, 0600);
            if (!@rename($temporary, $path)) {
                @unlink($temporary);
                throw new RuntimeException('Rate-limit state replacement failed.');
            }
            @chmod($path, 0600);
            return 0;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
