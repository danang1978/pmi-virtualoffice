<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\EofficeOpsService;

final class EofficeOpsController
{
    public function index(Request $request): void
    {
        EofficeOpsService::ensureTableExists();
        $cfg = EofficeOpsService::getVehicleAlertConfig();
        $count = (int) Database::fetchColumn('SELECT COUNT(*) FROM eoffice_vehicle_alerts');
        if ($count === 0 || !$cfg['last_poll'] || (time() - strtotime($cfg['last_poll'])) > 180) {
            EofficeOpsService::pollAllAlerts(true);
            $cfg = EofficeOpsService::getVehicleAlertConfig();
        }

        $letters = EofficeOpsService::getTodayLetters();
        $attendance = EofficeOpsService::getTodayAttendance();
        $businessTrips = EofficeOpsService::getBusinessTrips('all', 30);
        $leavesList = EofficeOpsService::getLeaves('all', 30);
        $approvalAlerts = Database::fetchAll('SELECT * FROM eoffice_approval_alerts ORDER BY needs_approval DESC, id DESC LIMIT 40');
        $approvalConfig = EofficeOpsService::getApprovalAlertConfig();
        $attendanceRecapConfig = EofficeOpsService::getAttendanceRecapConfig();
        $taxConfig = EofficeOpsService::getTaxAlertConfig();
        $taxDueData = EofficeOpsService::getVehicleTaxDueList((int) ($taxConfig['days_before'] ?? 30));
        $inspectionConfig = EofficeOpsService::getInspectionAlertConfig();
        $inspectionSummary = EofficeOpsService::getTodayInspectionSummary();
        $financeAlerts = Database::fetchAll('SELECT * FROM eoffice_finance_alerts ORDER BY id DESC LIMIT 25');
        $financeConfig = EofficeOpsService::getFinanceAlertConfig();
        $vehicles = Database::fetchAll(
            "SELECT * FROM eoffice_vehicle_alerts
             WHERE (end_datetime IS NULL OR end_datetime = '')
               AND LOWER(COALESCE(loan_status, '')) NOT LIKE '%kembali%'
               AND LOWER(COALESCE(loan_status, '')) NOT LIKE '%returned%'
               AND LOWER(COALESCE(loan_status, '')) NOT LIKE '%selesai%'
             ORDER BY loan_id DESC LIMIT 30"
        );

        View::render('Administration/eoffice_ops', [
            'pageTitle' => 'Monitoring E-Office — Surat, Presensi, Dinas Luar, Approval & Kendaraan',
            'activeMenu' => 'eoffice-ops',
            'breadcrumbs' => [
                ['label' => 'Work Management', 'url' => url('/administration')],
                ['label' => 'Monitoring E-Office', 'url' => url('/eoffice-ops')],
            ],
            'letters' => $letters,
            'attendance' => $attendance,
            'attendanceRecapConfig' => $attendanceRecapConfig,
            'businessTrips' => $businessTrips,
            'leavesList' => $leavesList,
            'vehicles' => $vehicles,
            'vehicleConfig' => $cfg,
            'approvalAlerts' => $approvalAlerts,
            'approvalConfig' => $approvalConfig,
            'taxConfig' => $taxConfig,
            'taxDueData' => $taxDueData,
            'inspectionConfig' => $inspectionConfig,
            'inspectionSummary' => $inspectionSummary,
            'financeAlerts' => $financeAlerts,
            'financeConfig' => $financeConfig,
            'waGroups' => WhatsAppBotController::getKnownGroups(),
        ]);
    }

    public function saveVehicleConfig(Request $request): void
    {
        $b = $request->body;
        $uid = Auth::id();
        $enabled = isset($b['vehicle_alert_enabled']) ? '1' : '0';
        $returnEnabled = isset($b['vehicle_return_alert_enabled']) ? '1' : '0';
        $letterEnabled = isset($b['letter_alert_enabled']) ? '1' : '0';
        $recapEnabled = isset($b['vehicle_recap_enabled']) ? '1' : '0';
        $recapTime = trim((string) ($b['vehicle_recap_time'] ?? '17:00'));
        if (!preg_match('/^\d{2}:\d{2}$/', $recapTime)) {
            $recapTime = '17:00';
        }
        $phones = trim((string) ($b['vehicle_alert_phones'] ?? ''));

        $selectedJids = array_values(array_filter(array_map('trim', (array) ($b['vehicle_alert_group_jids'] ?? []))));
        $manualJids = preg_split('/[\r\n,;]+/', trim((string) ($b['vehicle_alert_group_jids_manual'] ?? ''))) ?: [];
        foreach ($manualJids as $mj) {
            $mj = trim($mj);
            if ($mj !== '') {
                $selectedJids[] = $mj;
            }
        }
        $selectedJids = array_values(array_unique($selectedJids));

        EofficeOpsService::upsertSetting('vehicle_alert_enabled', $enabled, $uid);
        EofficeOpsService::upsertSetting('vehicle_return_alert_enabled', $returnEnabled, $uid);
        EofficeOpsService::upsertSetting('letter_alert_enabled', $letterEnabled, $uid);
        EofficeOpsService::upsertSetting('vehicle_recap_enabled', $recapEnabled, $uid);
        EofficeOpsService::upsertSetting('vehicle_recap_time', $recapTime, $uid);
        EofficeOpsService::upsertSetting('vehicle_alert_group_jids', json_encode($selectedJids), $uid);
        EofficeOpsService::upsertSetting('vehicle_alert_phones', $phones, $uid);

        AuditLogger::log('vehicle_alert_config_updated', 'administration', 'settings', 'vehicle_alert', 'Memperbarui konfigurasi notifikasi WA Surat, Kendaraan & Rekap Harian E-Office');
        flash('success', 'Pengaturan notifikasi WA Surat, Pemakaian/Pengembalian & Rekap Kendaraan berhasil disimpan.');
        Response::redirect('/eoffice-ops');
    }

    public function sendVehicleRecapNow(Request $request): void
    {
        $res = EofficeOpsService::sendVehicleRecap(true);
        flash($res['success'] ? 'success' : 'error', $res['message']);
        Response::redirect('/eoffice-ops');
    }

    public function saveFinanceConfig(Request $request): void
    {
        $b = $request->body;
        $uid = Auth::id();
        $enabled = isset($b['finance_alert_enabled']) ? '1' : '0';
        $phones = trim((string) ($b['finance_alert_phones'] ?? ''));

        $selectedJids = array_values(array_filter(array_map('trim', (array) ($b['finance_alert_group_jids'] ?? []))));
        $manualJids = preg_split('/[\r\n,;]+/', trim((string) ($b['finance_alert_group_jids_manual'] ?? ''))) ?: [];
        foreach ($manualJids as $mj) {
            $mj = trim($mj);
            if ($mj !== '') {
                $selectedJids[] = $mj;
            }
        }
        $selectedJids = array_values(array_unique($selectedJids));

        EofficeOpsService::upsertSetting('finance_alert_enabled', $enabled, $uid);
        EofficeOpsService::upsertSetting('finance_alert_group_jids', json_encode($selectedJids), $uid);
        EofficeOpsService::upsertSetting('finance_alert_phones', $phones, $uid);

        AuditLogger::log('finance_alert_config_updated', 'administration', 'settings', 'finance_alert', 'Memperbarui konfigurasi notifikasi WA Pengadaan & Kasbon E-Office');
        flash('success', 'Pengaturan notifikasi WA Pengajuan Pengadaan & Kasbon berhasil disimpan.');
        Response::redirect('/eoffice-ops');
    }

    public function sendFinanceAlert(Request $request): void
    {
        $id = (int) $request->param('id');
        $rec = Database::fetch('SELECT * FROM eoffice_finance_alerts WHERE id = ?', [$id]);
        if (!$rec) {
            flash('error', 'Data pengajuan pengadaan/kasbon tidak ditemukan.');
            Response::redirect('/eoffice-ops');
        }
        $res = EofficeOpsService::broadcastFinanceAlert($rec);
        if ($res['sent'] > 0) {
            flash('success', "Notifikasi {$rec['req_type']} ({$rec['ref_number']}) berhasil dikirim ke {$res['sent']} tujuan WA!");
        } else {
            flash('error', 'Gagal mengirim notifikasi WA: ' . implode('; ', $res['errors']));
        }
        Response::redirect('/eoffice-ops');
    }

    public function pollVehicles(Request $request): void
    {
        $res = EofficeOpsService::pollAllAlerts(true);
        flash($res['success'] ? 'success' : 'error', $res['message']);
        Response::redirect('/eoffice-ops');
    }

    public function sendVehicleAlert(Request $request): void
    {
        $id = (int) $request->param('id');
        $rec = Database::fetch('SELECT * FROM eoffice_vehicle_alerts WHERE id = ?', [$id]);
        if (!$rec) {
            flash('error', 'Data penggunaan kendaraan tidak ditemukan.');
            Response::redirect('/eoffice-ops');
        }
        $res = EofficeOpsService::broadcastVehicleAlert($rec);
        if ($res['sent'] > 0) {
            flash('success', "Notifikasi penggunaan {$rec['vehicle_name']} berhasil dikirim ke {$res['sent']} tujuan WA!");
        } else {
            flash('error', 'Gagal mengirim notifikasi WA: ' . implode('; ', $res['errors']));
        }
        Response::redirect('/eoffice-ops');
    }

    public function saveApprovalConfig(Request $request): void
    {
        $b = $request->body;
        $uid = Auth::id();
        $enabled = isset($b['approval_alert_enabled']) ? '1' : '0';
        $allowedTypes = ['cuti', 'ijin', 'perjalanan_dinas', 'pengadaan', 'kasbon'];
        $types = array_values(array_intersect($allowedTypes, array_map('trim', (array) ($b['approval_alert_types'] ?? []))));
        $phones = trim((string) ($b['approval_alert_phones'] ?? ''));

        $selectedJids = array_values(array_filter(array_map('trim', (array) ($b['approval_alert_group_jids'] ?? []))));
        $manualJids = preg_split('/[\r\n,;]+/', trim((string) ($b['approval_alert_group_jids_manual'] ?? ''))) ?: [];
        foreach ($manualJids as $mj) {
            $mj = trim($mj);
            if ($mj !== '') {
                $selectedJids[] = $mj;
            }
        }
        $selectedJids = array_values(array_unique($selectedJids));

        EofficeOpsService::upsertSetting('approval_alert_enabled', $enabled, $uid);
        EofficeOpsService::upsertSetting('approval_alert_types', json_encode($types), $uid);
        EofficeOpsService::upsertSetting('approval_alert_group_jids', json_encode($selectedJids), $uid);
        EofficeOpsService::upsertSetting('approval_alert_phones', $phones, $uid);

        AuditLogger::log('approval_alert_config_updated', 'administration', 'settings', 'approval_alert', 'Memperbarui konfigurasi notifikasi WA Pengajuan Approval (Cuti/Ijin/DL/Pengadaan/Kasbon)');
        flash('success', 'Pengaturan notifikasi WA Pengajuan Perlu Approval (Cuti, Ijin, Perjalanan Dinas, Pengadaan, Kasbon) berhasil disimpan.');
        Response::redirect('/eoffice-ops');
    }

    public function sendApprovalAlert(Request $request): void
    {
        $id = (int) $request->param('id');
        $rec = Database::fetch('SELECT * FROM eoffice_approval_alerts WHERE id = ?', [$id]);
        if (!$rec) {
            flash('error', 'Data pengajuan approval tidak ditemukan.');
            Response::redirect('/eoffice-ops');
        }
        $res = EofficeOpsService::broadcastApprovalAlert($rec);
        if ($res['sent'] > 0) {
            flash('success', "Notifikasi approval {$rec['req_type']} ({$rec['ref_number']}) berhasil dikirim ke {$res['sent']} tujuan WA!");
        } else {
            flash('error', 'Gagal mengirim notifikasi WA: ' . implode('; ', $res['errors']));
        }
        Response::redirect('/eoffice-ops');
    }

    public function saveAttendanceRecapConfig(Request $request): void
    {
        $b = $request->body;
        $uid = Auth::id();
        $enabled = isset($b['attendance_recap_enabled']) ? '1' : '0';
        $weekdaysOnly = isset($b['attendance_recap_weekdays_only']) ? '1' : '0';

        $time1 = trim((string) ($b['attendance_recap_time'] ?? '09:00'));
        if (!preg_match('/^\d{2}:\d{2}$/', $time1)) {
            $time1 = '09:00';
        }
        $time2 = trim((string) ($b['attendance_recap_time_2'] ?? ''));
        if ($time2 !== '' && !preg_match('/^\d{2}:\d{2}$/', $time2)) {
            $time2 = '';
        }

        $phones = trim((string) ($b['attendance_recap_phones'] ?? ''));
        $selectedJids = array_values(array_filter(array_map('trim', (array) ($b['attendance_recap_group_jids'] ?? []))));
        $manualJids = preg_split('/[\r\n,;]+/', trim((string) ($b['attendance_recap_group_jids_manual'] ?? ''))) ?: [];
        foreach ($manualJids as $mj) {
            $mj = trim($mj);
            if ($mj !== '') {
                $selectedJids[] = $mj;
            }
        }
        $selectedJids = array_values(array_unique($selectedJids));

        EofficeOpsService::upsertSetting('attendance_recap_enabled', $enabled, $uid);
        EofficeOpsService::upsertSetting('attendance_recap_time', $time1, $uid);
        EofficeOpsService::upsertSetting('attendance_recap_time_2', $time2, $uid);
        EofficeOpsService::upsertSetting('attendance_recap_weekdays_only', $weekdaysOnly, $uid);
        EofficeOpsService::upsertSetting('attendance_recap_group_jids', json_encode($selectedJids), $uid);
        EofficeOpsService::upsertSetting('attendance_recap_phones', $phones, $uid);

        AuditLogger::log('attendance_recap_config_updated', 'administration', 'settings', 'attendance_recap', 'Memperbarui konfigurasi Rekap Presensi Otomatis WA');
        flash('success', 'Pengaturan Rekap Presensi Otomatis WA berhasil disimpan.');
        Response::redirect('/eoffice-ops');
    }

    public function sendAttendanceRecapNow(Request $request): void
    {
        $res = EofficeOpsService::sendAttendanceRecap(true);
        flash($res['success'] ? 'success' : 'error', $res['message']);
        Response::redirect('/eoffice-ops');
    }

    public function saveTaxConfig(Request $request): void
    {
        $b = $request->body;
        $uid = Auth::id();
        $enabled = isset($b['tax_alert_enabled']) ? '1' : '0';
        $daysBefore = (int) ($b['tax_alert_days_before'] ?? 30);
        if ($daysBefore < 1 || $daysBefore > 180) {
            $daysBefore = 30;
        }
        $sendTime = trim((string) ($b['tax_alert_send_time'] ?? '08:00'));
        if (!preg_match('/^\d{2}:\d{2}$/', $sendTime)) {
            $sendTime = '08:00';
        }
        $phones = trim((string) ($b['tax_alert_phones'] ?? ''));

        $selectedJids = array_values(array_filter(array_map('trim', (array) ($b['tax_alert_group_jids'] ?? []))));
        $manualJids = preg_split('/[\r\n,;]+/', trim((string) ($b['tax_alert_group_jids_manual'] ?? ''))) ?: [];
        foreach ($manualJids as $mj) {
            $mj = trim($mj);
            if ($mj !== '') {
                $selectedJids[] = $mj;
            }
        }
        $selectedJids = array_values(array_unique($selectedJids));

        EofficeOpsService::upsertSetting('tax_alert_enabled', $enabled, $uid);
        EofficeOpsService::upsertSetting('tax_alert_days_before', (string) $daysBefore, $uid);
        EofficeOpsService::upsertSetting('tax_alert_send_time', $sendTime, $uid);
        EofficeOpsService::upsertSetting('tax_alert_group_jids', json_encode($selectedJids), $uid);
        EofficeOpsService::upsertSetting('tax_alert_phones', $phones, $uid);

        AuditLogger::log('vehicle_tax_config_updated', 'administration', 'settings', 'tax_alert', "Pengaturan Pengingat Pajak Kendaraan diperbarui (H-{$daysBefore}, {$sendTime} WIB)");
        flash('success', "Pengaturan Notif WA Pengingat Pajak & KIR Kendaraan berhasil disimpan (H-{$daysBefore} hari, jam {$sendTime} WIB).");
        Response::redirect('/eoffice-ops');
    }

    public function sendTaxAlertNow(Request $request): void
    {
        $res = EofficeOpsService::sendVehicleTaxAlert(true);
        flash($res['success'] ? 'success' : 'error', $res['message']);
        Response::redirect('/eoffice-ops');
    }

    public function saveInspectionConfig(Request $request): void
    {
        $b = $request->body;
        $uid = Auth::id();
        $enabled = isset($b['inspection_alert_enabled']) ? '1' : '0';
        $recapEnabled = isset($b['inspection_recap_enabled']) ? '1' : '0';
        $weekdaysOnly = isset($b['inspection_recap_weekdays_only']) ? '1' : '0';
        $recapTime = trim((string) ($b['inspection_recap_time'] ?? '11:00'));
        if (!preg_match('/^\d{2}:\d{2}$/', $recapTime)) {
            $recapTime = '11:00';
        }
        $phones = trim((string) ($b['inspection_alert_phones'] ?? ''));

        $selectedJids = array_values(array_filter(array_map('trim', (array) ($b['inspection_alert_group_jids'] ?? []))));
        $manualJids = preg_split('/[\r\n,;]+/', trim((string) ($b['inspection_alert_group_jids_manual'] ?? ''))) ?: [];
        foreach ($manualJids as $mj) {
            $mj = trim($mj);
            if ($mj !== '') {
                $selectedJids[] = $mj;
            }
        }
        $selectedJids = array_values(array_unique($selectedJids));

        EofficeOpsService::upsertSetting('inspection_alert_enabled', $enabled, $uid);
        EofficeOpsService::upsertSetting('inspection_recap_enabled', $recapEnabled, $uid);
        EofficeOpsService::upsertSetting('inspection_recap_time', $recapTime, $uid);
        EofficeOpsService::upsertSetting('inspection_recap_weekdays_only', $weekdaysOnly, $uid);
        EofficeOpsService::upsertSetting('inspection_alert_group_jids', json_encode($selectedJids), $uid);
        EofficeOpsService::upsertSetting('inspection_alert_phones', $phones, $uid);

        AuditLogger::log('vehicle_inspection_config_updated', 'administration', 'settings', 'inspection_alert', "Pengaturan Notif Inspeksi & Perawatan Kendaraan diperbarui (rekap {$recapTime} WIB)");
        flash('success', "Pengaturan Notif WA Inspeksi Harian (P2H) & Perawatan Kendaraan berhasil disimpan.");
        Response::redirect('/eoffice-ops');
    }

    public function sendInspectionRecapNow(Request $request): void
    {
        $res = EofficeOpsService::sendInspectionRecap(true);
        flash($res['success'] ? 'success' : 'error', $res['message']);
        Response::redirect('/eoffice-ops');
    }
}
