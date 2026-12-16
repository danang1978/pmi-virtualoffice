<?php
declare(strict_types=1);

namespace App\Core;

final class Response
{
    public static function json(array $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function html(string $content, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
        echo $content;
        exit;
    }

    public static function redirect(string $path): never
    {
        $target = str_starts_with($path, 'http') ? $path : url($path);
        header('Location: ' . $target, true, 302);
        exit;
    }

    public static function download(string $filePath, string $downloadName, string $mimeType = 'application/octet-stream'): never
    {
        if (!is_file($filePath)) {
            http_response_code(404);
            echo 'File tidak ditemukan.';
            exit;
        }
        header('Content-Description: File Transfer');
        header('Content-Type: ' . $mimeType);
        header('Content-Disposition: attachment; filename="' . basename($downloadName) . '"');
        header('Content-Length: ' . filesize($filePath));
        readfile($filePath);
        exit;
    }
}
