<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\AIGatewayService;
use App\Services\ExportService;
use App\Services\RSSMonitorService;

final class MediaMonitoringController
{
    public function index(Request $request): void
    {
        $sentiment = trim((string) $request->input('sentiment', ''));
        $sql = 'SELECT * FROM media_monitoring WHERE 1=1';
        $params = [];
        if ($sentiment !== '') {
            $sql .= ' AND sentiment = ?';
            $params[] = $sentiment;
        }
        $sql .= ' ORDER BY published_date DESC, id DESC LIMIT 100';

        $items = Database::fetchAll($sql, $params);
        $sources = Database::fetchAll('SELECT * FROM media_monitoring_sources ORDER BY id DESC');
        $stats = [
            'positive' => (int) Database::fetchColumn("SELECT COUNT(*) FROM media_monitoring WHERE sentiment = 'positive'"),
            'neutral' => (int) Database::fetchColumn("SELECT COUNT(*) FROM media_monitoring WHERE sentiment = 'neutral'"),
            'negative' => (int) Database::fetchColumn("SELECT COUNT(*) FROM media_monitoring WHERE sentiment = 'negative'"),
            'alerts' => (int) Database::fetchColumn('SELECT COUNT(*) FROM media_monitoring WHERE reputation_alert = 1'),
        ];

        View::render('MediaMonitoring/index', [
            'pageTitle' => 'Media Monitoring & Kliping Digital',
            'activeMenu' => 'media-monitoring',
            'breadcrumbs' => [['label' => 'Media Monitoring', 'url' => url('/media-monitoring')]],
            'items' => $items,
            'sources' => $sources,
            'stats' => $stats,
            'sentimentFilter' => $sentiment,
        ]);
    }

    public function storeSource(Request $request): void
    {
        $name = trim((string) $request->input('name', ''));
        $url = trim((string) $request->input('feed_url', ''));
        if ($name === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            flash('error', 'Nama sumber dan URL RSS/API publik yang valid wajib diisi.');
            Response::redirect('/media-monitoring');
        }
        $id = Database::insert('media_monitoring_sources', [
            'name' => $name,
            'source_type' => (string) $request->input('source_type', 'rss'),
            'feed_url' => $url,
            'keywords_csv' => trim((string) $request->input('keywords_csv', 'PMI, Palang Merah, Jawa Tengah, bencana')),
            'is_active' => 1,
        ]);
        AuditLogger::log('monitoring_source_added', 'monitoring', 'source', (string) $id, "Menambahkan sumber monitoring: {$name}");
        flash('success', 'Sumber media monitoring berhasil ditambahkan.');
        Response::redirect('/media-monitoring');
    }

    public function fetchSources(Request $request): void
    {
        $sources = Database::fetchAll("SELECT * FROM media_monitoring_sources WHERE is_active = 1 AND source_type = 'rss'");
        $totalInserted = 0;
        $errors = [];
        foreach ($sources as $s) {
            $res = RSSMonitorService::fetchSource($s);
            $totalInserted += (int) $res['inserted'];
            if (!empty($res['error'])) {
                $errors[] = "{$s['name']}: {$res['error']}";
            }
        }
        if (!empty($errors)) {
            flash('error', "Tarik RSS selesai ({$totalInserted} berita baru), kendala: " . implode('; ', $errors));
        } else {
            flash('success', "Berhasil menarik {$totalInserted} berita baru dari sumber RSS aktif.");
        }
        Response::redirect('/media-monitoring');
    }

    public function storeManual(Request $request): void
    {
        $title = trim((string) $request->input('title', ''));
        $url = trim((string) $request->input('original_url', ''));
        $sourceName = trim((string) $request->input('source_name', ''));
        if ($title === '' || $url === '' || $sourceName === '') {
            flash('error', 'Judul, nama media, dan URL asli wajib diisi.');
            Response::redirect('/media-monitoring');
        }
        $hash = hash('sha256', $url);
        $exists = Database::fetch('SELECT id FROM media_monitoring WHERE url_hash = ?', [$hash]);
        if ($exists) {
            flash('error', 'URL berita tersebut sudah tercatat di kliping monitoring.');
            Response::redirect('/media-monitoring');
        }
        $id = Database::insert('media_monitoring', [
            'title' => $title,
            'source_name' => $sourceName,
            'original_url' => $url,
            'url_hash' => $hash,
            'published_date' => $request->input('published_date') ?: date('Y-m-d H:i:s'),
            'excerpt' => trim((string) $request->input('excerpt', '')),
            'category' => trim((string) $request->input('category', 'PMI Jawa Tengah')),
            'sentiment' => (string) $request->input('sentiment', 'neutral'),
            'reputation_alert' => isset($request->body['reputation_alert']) ? 1 : 0,
            'verification_status' => 'verified',
            'created_by' => Auth::id(),
        ]);
        AuditLogger::log('monitoring_clipping_added', 'monitoring', 'media_monitoring', (string) $id, "Menambahkan kliping: {$title}");
        flash('success', 'Kliping berita berhasil ditambahkan.');
        Response::redirect('/media-monitoring');
    }

    public function analyzeAi(Request $request): void
    {
        $id = (int) $request->param('id');
        $item = Database::fetch('SELECT * FROM media_monitoring WHERE id = ?', [$id]);
        if (!$item) {
            Response::json(['success' => false, 'message' => 'Item monitoring tidak ditemukan.'], 404);
        }

        $agent = Database::fetch("SELECT * FROM ai_agents WHERE slug = 'ai-media-analyst' LIMIT 1");
        $prompt = "Analisis pemberitaan berikut:\nJudul: {$item['title']}\nSumber: {$item['source_name']}\nRingkasan/Cuplikan: {$item['excerpt']}\n\nBerikan:\n1. Sentimen: [POSITIF / NETRAL / NEGATIF]\n2. Ringkasan singkat 2 kalimat\n3. Apakah ada potensi isu reputasi bagi PMI Jateng? (Ya/Tidak + alasan singkat).";
        $res = AIGatewayService::chat($prompt, $agent, [], ['action_type' => 'media_sentiment']);

        if ($res['success']) {
            $upper = strtoupper($res['content']);
            $sent = str_contains($upper, 'NEGATIF') ? 'negative' : (str_contains($upper, 'POSITIF') ? 'positive' : 'neutral');
            $alert = ($sent === 'negative') ? 1 : 0;
            Database::update('media_monitoring', [
                'ai_summary' => $res['content'],
                'sentiment' => $sent,
                'reputation_alert' => $alert,
            ], 'id = ?', [$id]);
        }
        Response::json($res);
    }

    public function exportCsv(Request $request): void
    {
        $rows = Database::fetchAll('SELECT published_date, title, source_name, original_url, category, sentiment, verification_status, ai_summary FROM media_monitoring ORDER BY published_date DESC');
        ExportService::sendCsv(
            'media-monitoring-pmi-' . date('Ymd') . '.csv',
            ['Tanggal', 'Judul', 'Sumber', 'URL Asli', 'Kategori', 'Sentimen', 'Verifikasi', 'Ringkasan AI'],
            array_map('array_values', $rows)
        );
    }
}
