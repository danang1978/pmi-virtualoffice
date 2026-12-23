<?php
declare(strict_types=1);

use App\Core\Auth;
use App\Core\CSRF;
use App\Core\Env;
use App\Core\Session;

if (!function_exists('env')) {
    function env(string $key, mixed $default = null): mixed
    {
        return Env::get($key, $default);
    }
}

if (!function_exists('e')) {
    function e(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('base_path_url')) {
    function base_path_url(): string
    {
        $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
        $dir = rtrim(dirname($scriptName), '/');
        return $dir === '' ? '' : $dir;
    }
}

if (!function_exists('url')) {
    function url(string $path = ''): string
    {
        $base = base_path_url();
        $clean = '/' . ltrim($path, '/');
        return $base . ($path === '' ? '/' : $clean);
    }
}

if (!function_exists('asset')) {
    function asset(string $path): string
    {
        return url('assets/' . ltrim($path, '/'));
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        return CSRF::token();
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return '<input type="hidden" name="_csrf_token" value="' . e(CSRF::token()) . '">';
    }
}

if (!function_exists('auth_user')) {
    function auth_user(): ?array
    {
        return Auth::user();
    }
}

if (!function_exists('can')) {
    function can(string $permission): bool
    {
        return Auth::can($permission);
    }
}

if (!function_exists('has_role')) {
    function has_role(string $roleSlug): bool
    {
        return Auth::hasRole($roleSlug);
    }
}

if (!function_exists('flash')) {
    function flash(string $key, mixed $value = null): mixed
    {
        return Session::flash($key, $value);
    }
}

if (!function_exists('slugify')) {
    function slugify(string $text): string
    {
        $text = strtolower(trim($text));
        $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
        $text = trim($text, '-');
        return $text !== '' ? $text : 'item-' . time();
    }
}

if (!function_exists('encrypt_secret')) {
    function encrypt_secret(string $plaintext): string
    {
        if ($plaintext === '') {
            return '';
        }
        $key = hash('sha256', (string) env('AI_ENCRYPTION_KEY', env('APP_KEY', 'pmi-default-key')), true);
        $iv = random_bytes(16);
        $cipher = openssl_encrypt($plaintext, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
        return base64_encode($iv . ($cipher ?: ''));
    }
}

if (!function_exists('decrypt_secret')) {
    function decrypt_secret(?string $encoded): string
    {
        if (empty($encoded)) {
            return '';
        }
        $raw = base64_decode($encoded, true);
        if ($raw === false || strlen($raw) < 17) {
            return '';
        }
        $key = hash('sha256', (string) env('AI_ENCRYPTION_KEY', env('APP_KEY', 'pmi-default-key')), true);
        $iv = substr($raw, 0, 16);
        $cipher = substr($raw, 16);
        $plain = openssl_decrypt($cipher, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
        return $plain === false ? '' : $plain;
    }
}

if (!function_exists('format_date_id')) {
    function format_date_id(?string $datetime, bool $withTime = false): string
    {
        if (empty($datetime)) {
            return '-';
        }
        $ts = strtotime($datetime);
        if ($ts === false) {
            return $datetime;
        }
        $months = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        $formatted = date('d', $ts) . ' ' . $months[(int) date('n', $ts)] . ' ' . date('Y', $ts);
        return $withTime ? $formatted . ' ' . date('H:i', $ts) : $formatted;
    }
}

if (!function_exists('client_ip')) {
    function client_ip(): string
    {
        return $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    }
}
