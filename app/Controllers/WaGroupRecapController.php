<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\ExportService;
use App\Services\WaGroupRecapService;

final class WaGroupRecapController
{
    public function index(Request $request): void
    {
        WaGroupRecapService::ensureTableExists();
        $config = WaGroupRecapService::getConfig();
        $waGroups = WhatsAppBotController::getKnownGroups();
        $reports = Database::fetchAll('SELECT * FROM wa_group_ai_reports ORDER BY id DESC LIMIT 40');

        $viewId = (int) $request->input('view', 0);
        $selectedReport = null;
        if ($viewId > 0) {
            $selectedReport = Database::fetch('SELECT * FROM wa_group_ai_reports WHERE id = ? LIMIT 1', [$viewId]);
        }
        if (!$selectedReport && !empty($reports)) {
            $selectedReport = $reports[0];
        }

        View::render('InformationCenter/group_ai_recap', [
            'pageTitle' => 'Rekap Laporan Grup WA (AI) — PMI Jawa Tengah',
            'activeMenu' => 'group-ai-recap',
            'breadcrumbs' => [
                ['label' => 'Information Center', 'url' => url('/information-center')],
                ['label' => 'Rekap Laporan Grup (AI)', 'url' => url('/group-ai-recap')],
            ],
            'config' => $config,
            'waGroups' => $waGroups,
            'reports' => $reports,
            'selectedReport' => $selectedReport,
        ]);
    }

    public function generate(Request $request): void
    {
        $groupJids = is_array($request->body['source_jids'] ?? null) ? $request->body['source_jids'] : [];
        $dateFrom = trim((string) $request->input('date_from', date('Y-m-d'))) ?: date('Y-m-d');
        $dateTo = trim((string) $request->input('date_to', date('Y-m-d'))) ?: date('Y-m-d');
        $reportType = trim((string) $request->input('report_type', 'auto'));

        $res = WaGroupRecapService::generateReport($groupJids, $dateFrom, $dateTo, $reportType, (int) Auth::id());
        if (!empty($res['success']) && !empty($res['report_id'])) {
            flash('success', 'Laporan AI berhasil disusun dari pesan dan tautan grup WhatsApp.');
            Response::redirect('/group-ai-recap?view=' . (int) $res['report_id']);
        }
        flash('error', (string) ($res['message'] ?? 'Gagal membuat laporan AI.'));
        Response::redirect('/group-ai-recap');
    }

    public function saveConfig(Request $request): void
    {
        WaGroupRecapService::saveConfig($request->body, (int) Auth::id());
        flash('success', 'Pengaturan Grup Terpantau & Auto-Rekap AI berhasil disimpan.');
        Response::redirect('/group-ai-recap#configPanel');
    }

    public function updateReport(Request $request): void
    {
        $id = (int) ($request->params['id'] ?? 0);
        $title = trim((string) $request->input('title', ''));
        $content = trim((string) $request->input('report_content', ''));
        if ($id <= 0 || $title === '' || $content === '') {
            flash('error', 'Judul dan isi laporan tidak boleh kosong.');
            Response::redirect('/group-ai-recap?view=' . $id);
        }

        Database::update('wa_group_ai_reports', [
            'title' => mb_substr($title, 0, 255),
            'report_content' => $content,
        ], 'id = ?', [$id]);
        AuditLogger::log('wa_group_recap_updated', 'information_center', 'wa_group_ai_reports', (string) $id, "Menyunting laporan grup AI #{$id}");
        flash('success', 'Perubahan laporan berhasil disimpan.');
        Response::redirect('/group-ai-recap?view=' . $id);
    }

    public function sendWa(Request $request): void
    {
        $id = (int) ($request->params['id'] ?? 0);
        $targetJids = is_array($request->body['target_jids'] ?? null) ? $request->body['target_jids'] : [];
        $manualGroups = (string) $request->input('manual_target_jids', '');
        $manualPhones = (string) $request->input('manual_target_phones', '');

        $res = WaGroupRecapService::sendReportToWa($id, $targetJids, $manualGroups, $manualPhones, (int) Auth::id());
        flash($res['success'] ? 'success' : 'error', (string) $res['message']);
        Response::redirect('/group-ai-recap?view=' . $id);
    }

    public function delete(Request $request): void
    {
        $id = (int) ($request->params['id'] ?? 0);
        Database::execute('DELETE FROM wa_group_ai_reports WHERE id = ?', [$id]);
        AuditLogger::log('wa_group_recap_deleted', 'information_center', 'wa_group_ai_reports', (string) $id, "Menghapus laporan grup AI #{$id}");
        flash('success', 'Laporan berhasil dihapus dari arsip.');
        Response::redirect('/group-ai-recap');
    }

    public function exportDoc(Request $request): void
    {
        $id = (int) ($request->params['id'] ?? 0);
        $rep = Database::fetch('SELECT * FROM wa_group_ai_reports WHERE id = ? LIMIT 1', [$id]);
        if (!$rep) {
            flash('error', 'Laporan tidak ditemukan.');
            Response::redirect('/group-ai-recap');
        }
        $html = '<p><strong>Sumber Grup:</strong> ' . e((string) $rep['source_group_names']) . '<br>'
            . '<strong>Periode:</strong> ' . e(format_date_id((string) $rep['date_from'])) . ' s/d ' . e(format_date_id((string) $rep['date_to'])) . '</p>'
            . ExportService::formatTextToHtml((string) $rep['report_content']);
        ExportService::sendDoc('rekap_grup_ai_' . $id . '.doc', (string) $rep['title'], $html);
    }

    public function exportPdf(Request $request): void
    {
        $id = (int) ($request->params['id'] ?? 0);
        $rep = Database::fetch('SELECT * FROM wa_group_ai_reports WHERE id = ? LIMIT 1', [$id]);
        if (!$rep) {
            flash('error', 'Laporan tidak ditemukan.');
            Response::redirect('/group-ai-recap');
        }
        $html = '<p><strong>Sumber Grup:</strong> ' . e((string) $rep['source_group_names']) . '<br>'
            . '<strong>Periode:</strong> ' . e(format_date_id((string) $rep['date_from'])) . ' s/d ' . e(format_date_id((string) $rep['date_to'])) . '</p>'
            . ExportService::formatTextToHtml((string) $rep['report_content']);
        ExportService::sendPrintablePdfView((string) $rep['title'], $html);
    }
}
