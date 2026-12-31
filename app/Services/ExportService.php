<?php
declare(strict_types=1);

namespace App\Services;

final class ExportService
{
    public static function sendCsv(string $filename, array $headers, array $rows): never
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . basename($filename) . '"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel compatibility
        fputcsv($out, $headers, ',', '"', '\\');
        foreach ($rows as $row) {
            fputcsv($out, $row, ',', '"', '\\');
        }
        fclose($out);
        exit;
    }

    public static function sendExcel(string $filename, string $title, array $headers, array $rows): never
    {
        header('Content-Type: application/vnd.ms-excel; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . basename($filename) . '"');
        echo "<html><head><meta charset=\"UTF-8\"><style>table{border-collapse:collapse;font-family:Arial,sans-serif;font-size:12px;}th{background:#D71920;color:#fff;padding:6px 10px;border:1px solid #ccc;}td{padding:6px 10px;border:1px solid #ccc;}</style></head><body>";
        echo '<h3>' . e($title) . ' — PMI Provinsi Jawa Tengah</h3>';
        echo '<p>Diekspor pada: ' . date('d/m/Y H:i') . ' WIB</p>';
        echo '<table><thead><tr>';
        foreach ($headers as $h) {
            echo '<th>' . e($h) . '</th>';
        }
        echo '</tr></thead><tbody>';
        foreach ($rows as $r) {
            echo '<tr>';
            foreach ($r as $cell) {
                echo '<td>' . e((string) $cell) . '</td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table></body></html>';
        exit;
    }

    public static function sendDoc(string $filename, string $title, string $htmlBody): never
    {
        header('Content-Type: application/msword; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . basename($filename) . '"');
        echo "<html xmlns:o='urn:schemas-microsoft-com:office:office' xmlns:w='urn:schemas-microsoft-com:office:word' xmlns='http://www.w3.org/TR/REC-html40'><head><meta charset=\"UTF-8\"><title>" . e($title) . "</title>";
        echo "<style>body{font-family:Calibri,Arial,sans-serif;font-size:11pt;line-height:1.55;color:#111;}h1,h2{color:#D71920;}.meta{color:#555;font-size:9pt;border-bottom:2px solid #D71920;padding-bottom:8px;margin-bottom:16px;}img{max-width:540px;height:auto;margin:8px 0;border:1px solid #ddd;}</style></head><body>";
        echo '<div class="meta"><strong>PALANG MERAH INDONESIA PROVINSI JAWA TENGAH</strong><br>Bagian Humas dan Infokom — PMI HUMAS AI OFFICE</div>';
        echo '<h2>' . e($title) . '</h2>';
        echo $htmlBody;
        echo '</body></html>';
        exit;
    }

    public static function sendPrintablePdfView(string $title, string $htmlBody): never
    {
        header('Content-Type: text/html; charset=utf-8');
        echo "<!DOCTYPE html><html lang=\"id\"><head><meta charset=\"UTF-8\"><title>" . e($title) . "</title>";
        echo "<style>body{font-family:'Inter',Arial,sans-serif;max-width:860px;margin:24px auto;padding:0 16px;color:#111;line-height:1.65;}@media print{.no-print{display:none!important;}body{margin:0;padding:0;}}table{width:100%;border-collapse:collapse;margin:16px 0;font-size:13px;}th{background:#D71920;color:#fff;text-align:left;padding:8px;border:1px solid #ddd;}td{padding:8px;border:1px solid #ddd;}.header{border-bottom:3px solid #D71920;padding-bottom:12px;margin-bottom:20px;display:flex;justify-content:space-between;align-items:center;}.btn{background:#D71920;color:#fff;border:none;padding:8px 16px;border-radius:6px;cursor:pointer;font-weight:600;}.photo-grid{display:flex;flex-wrap:wrap;gap:12px;margin:16px 0;}.photo-grid img{max-width:100%;max-height:360px;border-radius:6px;border:1px solid #ddd;object-fit:contain;}</style></head><body>";
        echo '<div class="header"><div><strong style="font-size:16px;color:#D71920;">PALANG MERAH INDONESIA PROVINSI JAWA TENGAH</strong><div style="font-size:12px;color:#555;">Bagian Humas dan Infokom — PMI HUMAS AI OFFICE</div></div><button class="btn no-print" onclick="window.print()">Cetak / Simpan PDF</button></div>';
        echo '<h2>' . e($title) . '</h2>';
        echo $htmlBody;
        echo '<script>window.addEventListener("load",function(){setTimeout(function(){window.print();},350);});</script>';
        echo '</body></html>';
        exit;
    }

    /**
     * Format plain text / WhatsApp markdown (*bold*, _italic_) into safe HTML paragraphs.
     */
    public static function formatTextToHtml(string $text): string
    {
        $escaped = e(trim($text));
        $escaped = preg_replace('/\*([^*\n]+)\*/u', '<strong>$1</strong>', $escaped) ?? $escaped;
        $escaped = preg_replace('/_([^_\n]+)_/u', '<em>$1</em>', $escaped) ?? $escaped;
        return '<div style="white-space:pre-wrap;">' . $escaped . '</div>';
    }

    /**
     * Format standard Markdown (# headings, **bold**, *italic*, `code`, bullet/numbered lists) into clean HTML for Word/PDF.
     */
    public static function formatMarkdownToHtml(string $markdown): string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", trim($markdown));
        $lines = explode("\n", $normalized);
        $html = [];
        $listType = '';

        $closeList = static function () use (&$html, &$listType): void {
            if ($listType !== '') {
                $html[] = "</{$listType}>";
                $listType = '';
            }
        };

        $inline = static function (string $escaped): string {
            $escaped = preg_replace('/\*\*([^*\n]+)\*\*/u', '<strong>$1</strong>', $escaped) ?? $escaped;
            $escaped = preg_replace('/\*([^*\n]+)\*/u', '<em>$1</em>', $escaped) ?? $escaped;
            $escaped = preg_replace('/`([^`\n]+)`/u', '<code style="background:#f3f4f6;padding:1px 4px;border-radius:3px;">$1</code>', $escaped) ?? $escaped;
            return $escaped;
        };

        foreach ($lines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '') {
                $closeList();
                continue;
            }
            if (preg_match('/^(---|\*\*\*)$/', $line)) {
                $closeList();
                $html[] = '<hr style="border:none;border-top:1px solid #ddd;margin:12px 0;">';
                continue;
            }
            if (preg_match('/^###\s+(.+)$/u', $line, $m)) {
                $closeList();
                $html[] = '<h4 style="margin:12px 0 4px;color:#1f2937;">' . $inline(e($m[1])) . '</h4>';
                continue;
            }
            if (preg_match('/^##\s+(.+)$/u', $line, $m)) {
                $closeList();
                $html[] = '<h3 style="margin:14px 0 6px;color:#111827;">' . $inline(e($m[1])) . '</h3>';
                continue;
            }
            if (preg_match('/^#\s+(.+)$/u', $line, $m)) {
                $closeList();
                $html[] = '<h2 style="margin:16px 0 8px;color:#D71920;">' . $inline(e($m[1])) . '</h2>';
                continue;
            }
            if (preg_match('/^[-*•]\s+(.+)$/u', $line, $m)) {
                if ($listType !== 'ul') {
                    $closeList();
                    $html[] = '<ul style="margin:6px 0 10px 20px;padding:0;">';
                    $listType = 'ul';
                }
                $html[] = '<li style="margin:3px 0;">' . $inline(e($m[1])) . '</li>';
                continue;
            }
            if (preg_match('/^\d+\.\s+(.+)$/u', $line, $m)) {
                if ($listType !== 'ol') {
                    $closeList();
                    $html[] = '<ol style="margin:6px 0 10px 20px;padding:0;">';
                    $listType = 'ol';
                }
                $html[] = '<li style="margin:3px 0;">' . $inline(e($m[1])) . '</li>';
                continue;
            }

            $closeList();
            $html[] = '<p style="margin:6px 0;">' . $inline(e($line)) . '</p>';
        }
        $closeList();

        return implode("\n", $html);
    }

    /**
     * Render attached upload photos as HTML (base64-embedded for Word .doc, public URL for PDF print).
     */
    public static function renderPhotosHtml(array $paths, bool $embedBase64 = false): string
    {
        $imgs = [];
        $baseDir = dirname(__DIR__, 2) . '/public/uploads/';
        foreach ($paths as $p) {
            $rel = ltrim(trim((string) $p), '/');
            if ($rel === '') {
                continue;
            }
            if ($embedBase64 && !preg_match('#^https?://#i', $rel)) {
                $full = $baseDir . $rel;
                if (is_file($full) && is_readable($full) && filesize($full) <= 4 * 1024 * 1024) {
                    $ext = strtolower(pathinfo($full, PATHINFO_EXTENSION));
                    $mime = match ($ext) {
                        'png' => 'image/png',
                        'gif' => 'image/gif',
                        'webp' => 'image/webp',
                        default => 'image/jpeg',
                    };
                    $b64 = base64_encode((string) file_get_contents($full));
                    $imgs[] = '<p><img src="data:' . $mime . ';base64,' . $b64 . '" style="max-width:520px;height:auto;" alt="Dokumentasi"></p>';
                    continue;
                }
            }
            $src = preg_match('#^https?://#i', $rel) ? $rel : url('/uploads/' . $rel);
            $imgs[] = '<img src="' . e($src) . '" alt="Dokumentasi">';
        }
        if (empty($imgs)) {
            return '';
        }
        return '<h4 style="margin-top:18px;color:#333;">Lampiran Dokumentasi Foto</h4><div class="photo-grid">' . implode("\n", $imgs) . '</div>';
    }
}
