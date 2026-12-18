<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Uploader;
use App\Core\View;
use App\Services\AIGatewayService;
use App\Services\ExportService;
use App\Services\NotificationService;
use App\Services\SocialPublisherService;

final class InformationCenterController
{
    public static function ensureMediaColumn(): void
    {
        try {
            $col = Database::fetch("SHOW COLUMNS FROM info_reports LIKE 'media_paths'");
            if (!$col) {
                Database::execute('ALTER TABLE info_reports ADD COLUMN media_paths TEXT NULL AFTER details');
            }
        } catch (\Throwable) {
        }
    }

    public function index(Request $request): void
    {
        self::ensureMediaColumn();
        $type = trim((string) $request->input('type', ''));
        $sql = 'SELECT r.*, u.name AS reporter_name, v.name AS verifier_name
                FROM info_reports r
                LEFT JOIN users u ON u.id = r.reported_by
                LEFT JOIN users v ON v.id = r.verified_by
                WHERE r.deleted_at IS NULL';
        $params = [];
        if ($type !== '') {
            $sql .= ' AND r.report_type = ?';
            $params[] = $type;
        }
        $sql .= ' ORDER BY r.created_at DESC LIMIT 80';

        $reports = Database::fetchAll($sql, $params);

        View::render('InformationCenter/index', [
            'pageTitle' => 'Information Center — Posko, Ambulans, MJ, Pusdatin & Logistik',
            'activeMenu' => 'information-center',
            'breadcrumbs' => [['label' => 'Information Center', 'url' => url('/information-center')]],
            'reports' => $reports,
            'typeFilter' => $type,
        ]);
    }

    public function store(Request $request): void
    {
        $type = (string) $request->input('report_type', 'kejadian');
        $title = trim((string) $request->input('title', ''));
        $summary = trim((string) $request->input('summary', ''));

        // Enforce role-level write permissions
        if ($type === 'logistik' && !Auth::can('info.logistik') && !Auth::can('info.verify')) {
            flash('error', 'Anda tidak memiliki izin untuk menginput laporan logistik.');
            Response::redirect('/information-center');
        }
        if ($type !== 'logistik' && !Auth::can('info.posko') && !Auth::can('info.verify')) {
            flash('error', 'Anda tidak memiliki izin untuk menginput informasi operasional Posko.');
            Response::redirect('/information-center');
        }

        if ($title === '' || $summary === '') {
            flash('error', 'Judul dan ringkasan fakta wajib diisi.');
            Response::redirect('/information-center');
        }

        self::ensureMediaColumn();
        $photos = $this->uploadPhotos($request->files);
        $id = Database::insert('info_reports', [
            'report_type' => $type,
            'title' => $title,
            'incident_date' => $request->input('incident_date') ?: date('Y-m-d H:i:s'),
            'location' => trim((string) $request->input('location', '')),
            'summary' => $summary,
            'details' => trim((string) $request->input('details', '')),
            'media_paths' => !empty($photos) ? json_encode($photos) : null,
            'verification_status' => 'pending_verification',
            'reported_by' => Auth::id(),
        ]);

        NotificationService::notifyRole('kepala_bagian', 'info_report', 'Informasi Operasional Baru', "[{$type}] {$title} menunggu verifikasi.", url('/information-center'), true);
        AuditLogger::log('info_report_created', 'info_center', 'info_report', (string) $id, "Input informasi [{$type}]: {$title}");
        flash('success', 'Laporan informasi operasional berhasil dikirim untuk verifikasi.');
        Response::redirect('/information-center');
    }

    public function verify(Request $request): void
    {
        $id = (int) $request->param('id');
        $status = (string) $request->input('verification_status', 'verified');
        $notes = trim((string) $request->input('verification_notes', ''));

        Database::update('info_reports', [
            'verification_status' => $status,
            'verified_by' => Auth::id(),
            'verified_at' => date('Y-m-d H:i:s'),
            'verification_notes' => $notes,
        ], 'id = ?', [$id]);

        AuditLogger::log('info_report_verified', 'info_center', 'info_report', (string) $id, "Status verifikasi laporan #{$id}: {$status}");
        flash('success', 'Status verifikasi informasi diperbarui.');
        Response::redirect('/information-center');
    }

    public function formatSitrepAi(Request $request): void
    {
        $id = (int) $request->param('id');
        $report = Database::fetch('SELECT * FROM info_reports WHERE id = ? AND deleted_at IS NULL', [$id]);
        if (!$report) {
            Response::json(['success' => false, 'message' => 'Laporan tidak ditemukan.'], 404);
        }
        if (!in_array($report['verification_status'], ['verified', 'published_ready'], true)) {
            Response::json(['success' => false, 'message' => 'Keamanan Data: AI hanya diperbolehkan mengolah informasi yang SUDAH TERVERIFIKASI.'], 422);
        }

        $agent = Database::fetch("SELECT * FROM ai_agents WHERE slug = 'ai-information-officer' LIMIT 1");
        $prompt = "Susun Laporan Situasi (Sitrep) & ringkasan komunikasi publik PMI Provinsi Jawa Tengah HANYA dari data terverifikasi berikut (dilarang keras menambah angka/fakta di luar teks):\n\nJenis: {$report['report_type']}\nJudul: {$report['title']}\nWaktu: {$report['incident_date']}\nLokasi: {$report['location']}\nRingkasan: {$report['summary']}\nRincian: {$report['details']}";
        $res = AIGatewayService::chat($prompt, $agent, [], ['action_type' => 'info_sitrep']);
        Response::json($res);
    }

    public function update(Request $request): void
    {
        self::ensureMediaColumn();
        $id = (int) $request->param('id');
        $report = Database::fetch('SELECT * FROM info_reports WHERE id = ? AND deleted_at IS NULL', [$id]);
        if (!$report) {
            flash('error', 'Laporan tidak ditemukan.');
            Response::redirect('/information-center');
        }
        $existing = SocialPublisherService::decodeMediaPaths($report['media_paths'] ?? null);
        $added = $this->uploadPhotos($request->files);
        $merged = array_values(array_unique(array_merge($existing, $added)));

        Database::update('info_reports', [
            'title' => trim((string) $request->input('title', (string) $report['title'])),
            'location' => trim((string) $request->input('location', (string) $report['location'])),
            'summary' => trim((string) $request->input('summary', (string) $report['summary'])),
            'details' => trim((string) $request->input('details', (string) $report['details'])),
            'media_paths' => !empty($merged) ? json_encode($merged) : null,
        ], 'id = ?', [$id]);

        AuditLogger::log('info_report_updated', 'info_center', 'info_report', (string) $id, "Memperbarui laporan & lampiran foto #{$id}");
        flash('success', 'Laporan & lampiran foto berhasil diperbarui.');
        Response::redirect('/information-center');
    }

    public function exportDoc(Request $request): void
    {
        $report = $this->findReportOrRedirect((int) $request->param('id'));
        $html = $this->buildReportExportHtml($report, true);
        ExportService::sendDoc('laporan-kegiatan-' . $report['id'] . '.doc', $report['title'], $html);
    }

    public function exportPdf(Request $request): void
    {
        $report = $this->findReportOrRedirect((int) $request->param('id'));
        $html = $this->buildReportExportHtml($report, false);
        ExportService::sendPrintablePdfView($report['title'], $html);
    }

    private function findReportOrRedirect(int $id): array
    {
        $report = Database::fetch('SELECT * FROM info_reports WHERE id = ? AND deleted_at IS NULL', [$id]);
        if (!$report) {
            flash('error', 'Laporan tidak ditemukan.');
            Response::redirect('/information-center');
        }
        return $report;
    }

    private function buildReportExportHtml(array $report, bool $embedBase64): string
    {
        $photos = SocialPublisherService::decodeMediaPaths($report['media_paths'] ?? null);
        $html = '<p><strong>Jenis:</strong> ' . e(strtoupper(str_replace('_', ' ', (string) $report['report_type'])))
            . ' | <strong>Lokasi:</strong> ' . e((string) ($report['location'] ?: '-'))
            . ' | <strong>Waktu:</strong> ' . e(format_date_id($report['incident_date'], true))
            . ' | <strong>Status:</strong> ' . e(strtoupper(str_replace('_', ' ', (string) $report['verification_status']))) . '</p>';
        if (!empty($report['summary'])) {
            $html .= '<p><strong>Ringkasan:</strong> ' . e((string) $report['summary']) . '</p>';
        }
        if (!empty($report['details'])) {
            $html .= ExportService::formatTextToHtml((string) $report['details']);
        }
        $html .= ExportService::renderPhotosHtml($photos, $embedBase64);
        return $html;
    }

    private function uploadPhotos(array $files): array
    {
        $paths = [];
        if (!empty($files['media_files']['name']) && is_array($files['media_files']['name'])) {
            $cnt = count($files['media_files']['name']);
            for ($i = 0; $i < $cnt; $i++) {
                if (empty($files['media_files']['tmp_name'][$i])) {
                    continue;
                }
                $one = [
                    'name' => $files['media_files']['name'][$i],
                    'type' => $files['media_files']['type'][$i] ?? '',
                    'tmp_name' => $files['media_files']['tmp_name'][$i],
                    'error' => $files['media_files']['error'][$i] ?? UPLOAD_ERR_OK,
                    'size' => $files['media_files']['size'][$i] ?? 0,
                ];
                try {
                    $up = Uploader::upload($one, 'info_reports', 'images', true);
                    $paths[] = $up['file_path'];
                } catch (\Throwable) {
                }
            }
        }
        return $paths;
    }
}
