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
        $vehicles = Database::fetchAll(
            "SELECT * FROM eoffice_vehicle_alerts
             WHERE (end_datetime IS NULL OR end_datetime = '')
               AND LOWER(COALESCE(loan_status, '')) NOT LIKE '%kembali%'
               AND LOWER(COALESCE(loan_status, '')) NOT LIKE '%returned%'
               AND LOWER(COALESCE(loan_status, '')) NOT LIKE '%selesai%'
             ORDER BY loan_id DESC LIMIT 30"
        );

        View::render('Administration/eoffice_ops', [
            'pageTitle' => 'Monitoring E-Office — Surat, Presensi, Dinas Luar & Kendaraan',
            'activeMenu' => 'eoffice-ops',
            'breadcrumbs' => [
                ['label' => 'Work Management', 'url' => url('/administration')],
                ['label' => 'Monitoring E-Office', 'url' => url('/eoffice-ops')],
            ],
            'letters' => $letters,
            'attendance' => $attendance,
            'businessTrips' => $businessTrips,
            'vehicles' => $vehicles,
            'vehicleConfig' => $cfg,
            'waGroups' => WhatsAppBotController::getKnownGroups(),
        ]);
    }

    public function saveVehicleConfig(Request $request): void
    {
        $b = $request->body;
        $uid = Auth::id();
        $enabled = isset($b['vehicle_alert_enabled']) ? '1' : '0';
        $letterEnabled = isset($b['letter_alert_enabled']) ? '1' : '0';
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
        EofficeOpsService::upsertSetting('letter_alert_enabled', $letterEnabled, $uid);
        EofficeOpsService::upsertSetting('vehicle_alert_group_jids', json_encode($selectedJids), $uid);
        EofficeOpsService::upsertSetting('vehicle_alert_phones', $phones, $uid);

        AuditLogger::log('vehicle_alert_config_updated', 'administration', 'settings', 'vehicle_alert', 'Memperbarui konfigurasi notifikasi WA Surat & Kendaraan E-Office');
        flash('success', 'Pengaturan notifikasi WA Surat Masuk/Keluar & Penggunaan Kendaraan berhasil disimpan.');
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
}
