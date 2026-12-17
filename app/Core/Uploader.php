<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class Uploader
{
    public static function upload(array $file, string $subDir = 'documents', string $category = 'documents', bool $public = false): array
    {
        if (empty($file['tmp_name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('File gagal diunggah atau tidak ada file yang dipilih.');
        }

        $cfg = require BASE_PATH . '/config/app.php';
        $maxSize = (int) ($cfg['max_upload_size'] ?? 20971520);
        if ((int) $file['size'] > $maxSize) {
            throw new RuntimeException('Ukuran file melebihi batas maksimum (' . round($maxSize / 1048576, 1) . ' MB).');
        }

        $mime = self::detectMime((string) $file['tmp_name'], (string) ($file['name'] ?? ''));

        $allowedGroups = $category === 'all'
            ? array_merge(...array_values($cfg['allowed_mimes']))
            : ($cfg['allowed_mimes'][$category] ?? []);

        if (!in_array($mime, $allowedGroups, true)) {
            throw new RuntimeException("Tipe file tidak diizinkan ({$mime}).");
        }

        $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        $ext = preg_replace('/[^a-z0-9]/', '', $ext) ?: 'bin';
        $safeName = date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;

        $baseDir = $public ? BASE_PATH . '/public/uploads/' . trim($subDir, '/') : BASE_PATH . '/storage/' . trim($subDir, '/');
        if (!is_dir($baseDir)) {
            mkdir($baseDir, 0755, true);
        }

        $destPath = $baseDir . '/' . $safeName;
        if (!move_uploaded_file($file['tmp_name'], $destPath)) {
            if (!rename($file['tmp_name'], $destPath)) {
                throw new RuntimeException('Gagal menyimpan file ke penyimpanan server.');
            }
        }

        $relativePath = ($public ? 'uploads/' : 'storage/') . trim($subDir, '/') . '/' . $safeName;
        $thumbnailPath = null;

        if (str_starts_with($mime, 'image/') && extension_loaded('gd')) {
            $thumbnailPath = self::createThumbnail($destPath, $baseDir . '/thumb_' . $safeName, $mime, 400);
            if ($thumbnailPath) {
                $thumbnailPath = ($public ? 'uploads/' : 'storage/') . trim($subDir, '/') . '/thumb_' . $safeName;
            }
        }

        return [
            'original_name' => basename((string) $file['name']),
            'stored_name' => $safeName,
            'file_path' => $relativePath,
            'full_path' => $destPath,
            'thumbnail_path' => $thumbnailPath,
            'mime_type' => $mime,
            'file_size' => (int) $file['size'],
        ];
    }

    private static function detectMime(string $tmpPath, string $originalName): string
    {
        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $m = (string) @finfo_file($finfo, $tmpPath);
                @finfo_close($finfo);
                if ($m !== '') {
                    return $m;
                }
            }
        }
        if (function_exists('mime_content_type')) {
            $m = @mime_content_type($tmpPath);
            if (is_string($m) && $m !== '') {
                return $m;
            }
        }
        if (function_exists('getimagesize')) {
            $info = @getimagesize($tmpPath);
            if (is_array($info) && !empty($info['mime'])) {
                return (string) $info['mime'];
            }
        }
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        return match ($ext) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            'pdf' => 'application/pdf',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'doc' => 'application/msword',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'xls' => 'application/vnd.ms-excel',
            'csv' => 'text/csv',
            'txt' => 'text/plain',
            'mp4' => 'video/mp4',
            'webm' => 'video/webm',
            'mp3' => 'audio/mpeg',
            'wav' => 'audio/wav',
            default => 'application/octet-stream',
        };
    }

    private static function createThumbnail(string $src, string $dest, string $mime, int $maxWidth): ?string
    {
        $img = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($src),
            'image/png' => @imagecreatefrompng($src),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($src) : false,
            default => false,
        };
        if (!$img) {
            return null;
        }
        $w = imagesx($img);
        $h = imagesy($img);
        if ($w <= 0 || $h <= 0) {
            imagedestroy($img);
            return null;
        }
        $ratio = min(1.0, $maxWidth / $w);
        $nw = max(1, (int) round($w * $ratio));
        $nh = max(1, (int) round($h * $ratio));
        $thumb = imagecreatetruecolor($nw, $nh);
        imagealphablending($thumb, false);
        imagesavealpha($thumb, true);
        imagecopyresampled($thumb, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagejpeg($thumb, $dest, 82);
        imagedestroy($img);
        imagedestroy($thumb);
        return $dest;
    }
}
