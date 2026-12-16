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
        echo "<!DOCTYPE html><html><head><meta charset=\"UTF-8\"><title>" . e($title) . "</title>";
        echo "<style>body{font-family:Calibri,Arial,sans-serif;font-size:11pt;line-height:1.5;color:#111;}h1,h2{color:#D71920;}.meta{color:#555;font-size:9pt;border-bottom:2px solid #D71920;padding-bottom:8px;margin-bottom:16px;}</style></head><body>";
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
        echo "<style>body{font-family:'Inter',Arial,sans-serif;max-width:900px;margin:24px auto;color:#111;line-height:1.6;}@media print{.no-print{display:none!important;}}table{width:100%;border-collapse:collapse;margin:16px 0;font-size:13px;}th{background:#D71920;color:#fff;text-align:left;padding:8px;border:1px solid #ddd;}td{padding:8px;border:1px solid #ddd;}.header{border-bottom:3px solid #D71920;padding-bottom:12px;margin-bottom:20px;display:flex;justify-content:space-between;align-items:center;}.btn{background:#D71920;color:#fff;border:none;padding:8px 16px;border-radius:6px;cursor:pointer;font-weight:600;}</style></head><body>";
        echo '<div class="header"><div><strong style="font-size:16px;color:#D71920;">PMI PROVINSI JAWA TENGAH</strong><div style="font-size:12px;color:#555;">Bagian Humas dan Infokom — PMI HUMAS AI OFFICE</div></div><button class="btn no-print" onclick="window.print()">Cetak / Simpan PDF</button></div>';
        echo '<h2>' . e($title) . '</h2>';
        echo $htmlBody;
        echo '</body></html>';
        exit;
    }
}
