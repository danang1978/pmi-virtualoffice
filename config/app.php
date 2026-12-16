<?php
declare(strict_types=1);

return [
    'name' => env('APP_NAME', 'PMI HUMAS AI OFFICE'),
    'subtitle' => env('APP_SUBTITLE', 'Intelligent Digital Workplace for Public Relations & Information Technology'),
    'organization' => 'Palang Merah Indonesia Provinsi Jawa Tengah',
    'env' => env('APP_ENV', 'production'),
    'debug' => filter_var(env('APP_DEBUG', 'false'), FILTER_VALIDATE_BOOLEAN),
    'url' => rtrim((string) env('APP_URL', ''), '/'),
    'timezone' => env('APP_TIMEZONE', 'Asia/Jakarta'),
    'key' => env('APP_KEY', 'pmi-jateng-default-key-change-me'),
    'session_lifetime' => (int) env('SESSION_LIFETIME', 7200),
    'session_secure' => filter_var(env('SESSION_SECURE', 'false'), FILTER_VALIDATE_BOOLEAN),
    'max_upload_size' => (int) env('MAX_UPLOAD_SIZE', 20971520),
    'rate_limit_max' => (int) env('RATE_LIMIT_MAX_ATTEMPTS', 60),
    'rate_limit_decay' => (int) env('RATE_LIMIT_DECAY_SECONDS', 60),
    'allowed_mimes' => [
        'documents' => [
            'application/pdf',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'text/plain',
            'text/csv',
        ],
        'images' => [
            'image/jpeg',
            'image/png',
            'image/webp',
            'image/gif',
        ],
        'videos' => [
            'video/mp4',
            'video/webm',
            'video/quicktime',
        ],
        'audio' => [
            'audio/mpeg',
            'audio/wav',
            'audio/ogg',
            'audio/mp4',
            'audio/x-m4a',
        ],
    ],
];
