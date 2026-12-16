<?php
declare(strict_types=1);

return [
    'connection' => env('DB_CONNECTION', 'mysql'),
    'host' => env('DB_HOST', '127.0.0.1'),
    'port' => env('DB_PORT', '3306'),
    'socket' => env('DB_SOCKET', ''),
    'database' => env('DB_DATABASE', 'pmi_humas_ai_office'),
    'username' => env('DB_USERNAME', 'root'),
    'password' => env('DB_PASSWORD', ''),
    'charset' => env('DB_CHARSET', 'utf8mb4'),
];
