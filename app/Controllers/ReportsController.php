<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\AIGatewayService;
use App\Services\ExportService;

final class ReportsController
{
    public function index(Request $request): void
    {
        $from = (string) $request->input('from', date('Y-m-01'));
        $to = (string) $request->input('to', date('Y-m-d'));

        $summary = $this->gatherMetrics($from, $to);

        View::render('Reports/index', [
            'pageTitle' => 'Analytics & Automated Reports',
            'activeMenu' => 'reports',
            'breadcrumbs' => [['label' => 'Analytics & Reports', 'url' => url('/reports')]],
            'from' => $from,
            'to' => $to,
            'summary' => $summary,
        ]);
    }

    public function export(Request $request): void
    {
        $type = (string) $request->input('type', 'publications');
        $format = (string) $request->input('format', 'csv');
        $from = (string) $request->input('from', date('Y-m-01'));
        $to = (string) $request->input('to', date('Y-m-d'));

        $toEnd = $to . ' 23:59:59';
        [$title, $headers, $rows] = match ($type) {
            'tasks' => [
                "Laporan Pekerjaan Staf ({$from} s.d. {$to})",
                ['Judul Tugas', 'Prioritas', 'Status', 'Deadline', 'Progres (%)'],
                array_map('array_values', Database::fetchAll('SELECT title, priority, status, due_date, progress FROM tasks WHERE deleted_at IS NULL AND created_at BETWEEN ? AND ? ORDER BY created_at DESC', [$from, $toEnd])),
            ],
            'social' => [
                "Laporan Media Sosial ({$from} s.d. {$to})",
                ['Platform', 'Tipe', 'Judul', 'Jadwal', 'Status'],
                array_map('array_values', Database::fetchAll('SELECT platform, content_type, title, scheduled_at, status FROM social_posts WHERE deleted_at IS NULL AND created_at BETWEEN ? AND ? ORDER BY created_at DESC', [$from, $toEnd])),
            ],
            'monitoring' => [
                "Laporan Media Monitoring ({$from} s.d. {$to})",
                ['Tanggal', 'Judul', 'Sumber', 'Sentimen', 'Verifikasi'],
                array_map('array_values', Database::fetchAll('SELECT published_date, title, source_name, sentiment, verification_status FROM media_monitoring WHERE created_at BETWEEN ? AND ? ORDER BY published_date DESC', [$from, $toEnd])),
            ],
            'ai' => [
                "Laporan Aktivitas AI ({$from} s.d. {$to})",
                ['Waktu', 'Model', 'Aksi', 'Total Token', 'Status'],
                array_map('array_values', Database::fetchAll('SELECT created_at, model_name, action_type, total_tokens, status FROM ai_usage_logs WHERE created_at BETWEEN ? AND ? ORDER BY id DESC', [$from, $toEnd])),
            ],
            default => [
                "Laporan Publikasi Newsroom ({$from} s.d. {$to})",
                ['Tanggal Kegiatan', 'Judul Berita', 'Penulis', 'Lokasi', 'Status'],
                array_map('array_values', Database::fetchAll('SELECT event_date, title, author_name, event_location, status FROM news WHERE deleted_at IS NULL AND created_at BETWEEN ? AND ? ORDER BY created_at DESC', [$from, $toEnd])),
            ],
        };

        if ($format === 'excel') {
            ExportService::sendExcel("laporan-{$type}-{$from}.xls", $title, $headers, $rows);
        }
        if ($format === 'pdf') {
            $table = '<table><thead><tr>' . implode('', array_map(fn($h) => '<th>' . e($h) . '</th>', $headers)) . '</tr></thead><tbody>';
            foreach ($rows as $r) {
                $table .= '<tr>' . implode('', array_map(fn($c) => '<td>' . e((string) $c) . '</td>', $r)) . '</tr>';
            }
            $table .= '</tbody></table>';
            ExportService::sendPrintablePdfView($title, $table);
        }
        ExportService::sendCsv("laporan-{$type}-{$from}.csv", $headers, $rows);
    }

    public function aiExecutiveSummary(Request $request): void
    {
        $from = (string) $request->input('from', date('Y-m-01'));
        $to = (string) $request->input('to', date('Y-m-d'));
        $m = $this->gatherMetrics($from, $to);

        $agent = Database::fetch("SELECT * FROM ai_agents WHERE slug = 'ai-secretary' LIMIT 1");
        $prompt = "Susun Ringkasan Eksekutif (Executive Summary) resmi untuk Kepala Bagian Humas dan Infokom PMI Provinsi Jawa Tengah periode {$from} s.d. {$to} HANYA berdasarkan data aktual database berikut:\n"
            . "- Berita dibuat: {$m['news_total']} (Terbit: {$m['news_published']})\n"
            . "- Konten Media Sosial: {$m['social_total']}\n"
            . "- Dokumentasi Media Library: {$m['media_total']}\n"
            . "- Kliping Media Monitoring: {$m['monitoring_total']} (Negatif: {$m['monitoring_negative']})\n"
            . "- Tugas Staf: {$m['tasks_total']} (Selesai: {$m['tasks_completed']})\n"
            . "- Surat Masuk: {$m['letters_in']} | Surat Keluar: {$m['letters_out']}\n"
            . "- Aktivitas AI: {$m['ai_calls']} eksekusi ({$m['ai_tokens']} token)\n\n"
            . "Berikan poin capaian utama, perhatian/tindak lanjut, dan rekomendasi peningkatan kinerja.";

        $res = AIGatewayService::chat($prompt, $agent, [], ['action_type' => 'executive_summary']);
        Response::json($res);
    }

    private function gatherMetrics(string $from, string $to): array
    {
        $toEnd = $to . ' 23:59:59';
        return [
            'news_total' => (int) Database::fetchColumn('SELECT COUNT(*) FROM news WHERE deleted_at IS NULL AND created_at BETWEEN ? AND ?', [$from, $toEnd]),
            'news_published' => (int) Database::fetchColumn("SELECT COUNT(*) FROM news WHERE deleted_at IS NULL AND status = 'published' AND created_at BETWEEN ? AND ?", [$from, $toEnd]),
            'social_total' => (int) Database::fetchColumn('SELECT COUNT(*) FROM social_posts WHERE deleted_at IS NULL AND created_at BETWEEN ? AND ?', [$from, $toEnd]),
            'media_total' => (int) Database::fetchColumn('SELECT COUNT(*) FROM media_files WHERE deleted_at IS NULL AND created_at BETWEEN ? AND ?', [$from, $toEnd]),
            'monitoring_total' => (int) Database::fetchColumn('SELECT COUNT(*) FROM media_monitoring WHERE created_at BETWEEN ? AND ?', [$from, $toEnd]),
            'monitoring_negative' => (int) Database::fetchColumn("SELECT COUNT(*) FROM media_monitoring WHERE sentiment = 'negative' AND created_at BETWEEN ? AND ?", [$from, $toEnd]),
            'tasks_total' => (int) Database::fetchColumn('SELECT COUNT(*) FROM tasks WHERE deleted_at IS NULL AND created_at BETWEEN ? AND ?', [$from, $toEnd]),
            'tasks_completed' => (int) Database::fetchColumn("SELECT COUNT(*) FROM tasks WHERE deleted_at IS NULL AND status = 'completed' AND created_at BETWEEN ? AND ?", [$from, $toEnd]),
            'letters_in' => (int) Database::fetchColumn('SELECT COUNT(*) FROM incoming_letters WHERE deleted_at IS NULL AND created_at BETWEEN ? AND ?', [$from, $toEnd]),
            'letters_out' => (int) Database::fetchColumn('SELECT COUNT(*) FROM outgoing_letters WHERE deleted_at IS NULL AND created_at BETWEEN ? AND ?', [$from, $toEnd]),
            'ai_calls' => (int) Database::fetchColumn('SELECT COUNT(*) FROM ai_usage_logs WHERE created_at BETWEEN ? AND ?', [$from, $toEnd]),
            'ai_tokens' => (int) Database::fetchColumn('SELECT COALESCE(SUM(total_tokens), 0) FROM ai_usage_logs WHERE created_at BETWEEN ? AND ?', [$from, $toEnd]),
        ];
    }
}
