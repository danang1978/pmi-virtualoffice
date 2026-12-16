<?php
declare(strict_types=1);

namespace App\Core;

use Throwable;

final class Router
{
    private array $routes = [];

    public function get(string $path, array|callable $handler, array $middleware = []): void
    {
        $this->add('GET', $path, $handler, $middleware);
    }

    public function post(string $path, array|callable $handler, array $middleware = []): void
    {
        $this->add('POST', $path, $handler, $middleware);
    }

    public function put(string $path, array|callable $handler, array $middleware = []): void
    {
        $this->add('PUT', $path, $handler, $middleware);
    }

    public function delete(string $path, array|callable $handler, array $middleware = []): void
    {
        $this->add('DELETE', $path, $handler, $middleware);
    }

    private function add(string $method, string $path, array|callable $handler, array $middleware): void
    {
        $normalized = '/' . trim($path, '/');
        $pattern = preg_replace('/\{([a-zA-Z0-9_]+)\}/', '(?P<$1>[^/]+)', $normalized);
        $this->routes[] = [
            'method' => $method,
            'path' => $normalized,
            'regex' => '#^' . $pattern . '$#',
            'handler' => $handler,
            'middleware' => $middleware,
        ];
    }

    public function dispatch(Request $request): void
    {
        foreach ($this->routes as $route) {
            if ($route['method'] !== $request->method) {
                continue;
            }
            if (preg_match($route['regex'], $request->path, $matches)) {
                foreach ($matches as $k => $v) {
                    if (!is_int($k)) {
                        $request->params[$k] = $v;
                    }
                }

                try {
                    foreach ($route['middleware'] as $mw) {
                        $this->runMiddleware($mw, $request);
                    }

                    $handler = $route['handler'];
                    if (is_array($handler)) {
                        [$class, $method] = $handler;
                        $controller = new $class();
                        $controller->$method($request);
                        return;
                    }

                    $handler($request);
                    return;
                } catch (Throwable $e) {
                    AuditLogger::system('error', 'router', $e->getMessage(), [
                        'path' => $request->path,
                        'file' => $e->getFile(),
                        'line' => $e->getLine(),
                    ]);
                    $debug = filter_var(Env::get('APP_DEBUG', 'false'), FILTER_VALIDATE_BOOLEAN);
                    if ($request->isAjax()) {
                        Response::json([
                            'success' => false,
                            'message' => $debug ? $e->getMessage() : 'Terjadi kesalahan internal server.',
                        ], 500);
                    }
                    Response::html(View::renderError(500, $debug ? $e->getMessage() : 'Terjadi kesalahan internal server.'), 500);
                }
            }
        }

        if ($request->isAjax()) {
            Response::json(['success' => false, 'message' => 'Endpoint tidak ditemukan.'], 404);
        }
        Response::html(View::renderError(404, 'Halaman yang Anda cari tidak ditemukan.'), 404);
    }

    private function runMiddleware(string $mw, Request $request): void
    {
        if ($mw === 'auth') {
            if (!Auth::check()) {
                if ($request->isAjax()) {
                    Response::json(['success' => false, 'message' => 'Sesi berakhir atau tidak terautentikasi.'], 401);
                }
                Response::redirect('/login');
            }
            return;
        }

        if ($mw === 'csrf') {
            if (!CSRF::verify()) {
                if ($request->isAjax()) {
                    Response::json(['success' => false, 'message' => 'Token CSRF tidak valid. Silakan muat ulang halaman.'], 419);
                }
                flash('error', 'Token keamanan (CSRF) tidak valid. Silakan coba lagi.');
                Response::redirect($_SERVER['HTTP_REFERER'] ?? '/');
            }
            return;
        }

        if (str_starts_with($mw, 'can:')) {
            $perm = substr($mw, 4);
            if (!Auth::can($perm)) {
                AuditLogger::log('access_denied', 'rbac', 'permission', $perm, "Akses ditolak ke {$request->path} (butuh: {$perm})");
                if ($request->isAjax()) {
                    Response::json(['success' => false, 'message' => 'Anda tidak memiliki izin untuk aksi ini.'], 403);
                }
                Response::html(View::renderError(403, 'Anda tidak memiliki hak akses untuk membuka halaman ini.'), 403);
            }
            return;
        }

        if (str_starts_with($mw, 'rate:')) {
            $limit = (int) substr($mw, 5);
            $key = client_ip() . ':' . $request->path;
            if (!RateLimiter::check($key, $limit > 0 ? $limit : 60, 60)) {
                if ($request->isAjax()) {
                    Response::json(['success' => false, 'message' => 'Terlalu banyak permintaan. Coba lagi beberapa saat.'], 429);
                }
                Response::html(View::renderError(429, 'Terlalu banyak permintaan. Silakan tunggu sebentar.'), 429);
            }
        }
    }
}
