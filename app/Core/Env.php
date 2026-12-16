<?php
declare(strict_types=1);

namespace App\Core;

final class Env
{
    private static bool $loaded = false;
    private static array $vars = [];

    public static function load(string $filePath): void
    {
        if (self::$loaded || !is_file($filePath)) {
            return;
        }
        $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            $pos = strpos($trimmed, '=');
            if ($pos === false) {
                continue;
            }
            $key = trim(substr($trimmed, 0, $pos));
            $val = trim(substr($trimmed, $pos + 1));
            if (
                (str_starts_with($val, '"') && str_ends_with($val, '"')) ||
                (str_starts_with($val, "'") && str_ends_with($val, "'"))
            ) {
                $val = substr($val, 1, -1);
            }
            self::$vars[$key] = $val;
            $_ENV[$key] = $val;
            if (function_exists('putenv') && (!function_exists('getenv') || getenv($key) === false)) {
                @putenv("{$key}={$val}");
            }
        }
        self::$loaded = true;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, self::$vars)) {
            return self::$vars[$key];
        }
        if (array_key_exists($key, $_ENV)) {
            return $_ENV[$key];
        }
        $val = function_exists('getenv') ? getenv($key) : false;
        return $val !== false ? $val : $default;
    }
}
