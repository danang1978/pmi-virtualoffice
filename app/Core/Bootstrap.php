<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__, 2));

spl_autoload_register(function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
    $file = BASE_PATH . '/app/' . $relative . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

require_once BASE_PATH . '/app/Helpers/functions.php';

\App\Core\Env::load(BASE_PATH . '/.env');
date_default_timezone_set((string) \App\Core\Env::get('APP_TIMEZONE', 'Asia/Jakarta'));
\App\Core\Session::start();
