<?php
declare(strict_types=1);

namespace App\Core;

final class RateLimiter
{
    public static function check(string $key, int $maxAttempts = 60, int $decaySeconds = 60): bool
    {
        $dir = BASE_PATH . '/storage/cache/ratelimit';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $file = $dir . '/' . hash('sha256', $key) . '.json';
        $now = time();
        $hits = [];

        if (is_file($file)) {
            $decoded = json_decode((string) @file_get_contents($file), true);
            if (is_array($decoded)) {
                $hits = array_values(array_filter($decoded, fn($ts) => ($now - (int) $ts) < $decaySeconds));
            }
        }

        if (count($hits) >= $maxAttempts) {
            return false;
        }

        $hits[] = $now;
        @file_put_contents($file, json_encode($hits), LOCK_EX);
        return true;
    }

    public static function clear(string $key): void
    {
        $file = BASE_PATH . '/storage/cache/ratelimit/' . hash('sha256', $key) . '.json';
        if (is_file($file)) {
            @unlink($file);
        }
    }
}
