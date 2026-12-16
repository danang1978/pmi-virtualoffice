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
use App\Services\NotificationService;

final class InformationCenterController
{
    public function index(Request $request): void
    {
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

        $id = Database::insert('info_reports', [
            'report_type' => $type,
            'title' => $title,
            'incident_date' => $request->input('incident_date') ?: date('Y-m-d H:i:s'),
            'location' => trim((string) $request->input('location', '')),
            'summary' => $summary,
            'details' => trim((string) $request->input('details', '')),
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
}
