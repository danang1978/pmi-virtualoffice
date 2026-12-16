<?php
declare(strict_types=1);

namespace App\Services;

use ZipArchive;

final class DocumentParserService
{
    public static function extractText(string $filePath, string $mimeType = ''): string
    {
        if (!is_file($filePath)) {
            return '';
        }

        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

        if (in_array($ext, ['txt', 'csv', 'md', 'json', 'log'], true) || str_starts_with($mimeType, 'text/')) {
            return trim((string) @file_get_contents($filePath));
        }

        if ($ext === 'docx') {
            return self::extractDocx($filePath);
        }

        if ($ext === 'xlsx') {
            return self::extractXlsx($filePath);
        }

        if ($ext === 'pdf') {
            return self::extractPdf($filePath);
        }

        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            return self::extractImageOcr($filePath);
        }

        return '';
    }

    private static function extractDocx(string $path): string
    {
        if (!class_exists(ZipArchive::class)) {
            return '';
        }
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            return '';
        }
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        if ($xml === false) {
            return '';
        }
        $xml = str_replace(['</w:p>', '</w:tr>', '</w:tc>'], ["\n", "\n", "\t"], $xml);
        $text = strip_tags($xml);
        return trim(preg_replace('/\n{3,}/', "\n\n", html_entity_decode($text, ENT_QUOTES | ENT_XML1, 'UTF-8')) ?? '');
    }

    private static function extractXlsx(string $path): string
    {
        if (!class_exists(ZipArchive::class)) {
            return '';
        }
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            return '';
        }
        $shared = [];
        $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedXml !== false) {
            $sxe = @simplexml_load_string($sharedXml);
            if ($sxe) {
                foreach ($sxe->si as $si) {
                    $shared[] = trim((string) $si->t);
                }
            }
        }
        $lines = [];
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        if ($sheetXml !== false) {
            $sxe = @simplexml_load_string($sheetXml);
            if ($sxe && isset($sxe->sheetData->row)) {
                foreach ($sxe->sheetData->row as $row) {
                    $cells = [];
                    foreach ($row->c as $c) {
                        $val = (string) $c->v;
                        if ((string) $c['t'] === 's' && isset($shared[(int) $val])) {
                            $val = $shared[(int) $val];
                        }
                        $cells[] = $val;
                    }
                    $lines[] = implode(' | ', $cells);
                }
            }
        }
        return trim(implode("\n", $lines));
    }

    private static function extractPdf(string $path): string
    {
        // Use pdftotext if installed and shell_exec is enabled on server
        if (function_exists('shell_exec')) {
            $bin = trim((string) @shell_exec('which pdftotext 2>/dev/null'));
            if ($bin !== '' && is_executable($bin)) {
                $out = @shell_exec(escapeshellcmd($bin) . ' ' . escapeshellarg($path) . ' - 2>/dev/null');
                if (is_string($out) && trim($out) !== '') {
                    return trim($out);
                }
            }
        }

        // Pure-PHP fallback text extractor for uncompressed PDF text streams
        $raw = (string) @file_get_contents($path);
        $texts = [];
        if (preg_match_all('/\(([^()]{2,500})\)\s*Tj/s', $raw, $m)) {
            foreach ($m[1] as $snippet) {
                $clean = preg_replace('/[^\P{C}\n\t]/u', '', stripslashes($snippet));
                if ($clean !== null && trim($clean) !== '') {
                    $texts[] = trim($clean);
                }
            }
        }
        return trim(implode(' ', $texts));
    }

    private static function extractImageOcr(string $path): string
    {
        if (!function_exists('shell_exec')) {
            return '';
        }
        $bin = trim((string) @shell_exec('which tesseract 2>/dev/null'));
        if ($bin !== '' && is_executable($bin)) {
            $out = @shell_exec(escapeshellcmd($bin) . ' ' . escapeshellarg($path) . ' stdout -l ind+eng 2>/dev/null');
            if (is_string($out) && trim($out) !== '') {
                return trim($out);
            }
        }
        return '';
    }
}
