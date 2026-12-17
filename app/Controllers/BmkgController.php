<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\BmkgAlertService;

final class BmkgController
{
    public function index(Request $request): void
    {
        BmkgAlertService::ensureTableExists();
        $lastPoll = Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'bmkg_last_poll' LIMIT 1");
        $count = (int) Database::fetchColumn('SELECT COUNT(*) FROM bmkg_earthquakes');
        if ($count === 0 || !$lastPoll || (time() - strtotime((string) $lastPoll)) > 180) {
            BmkgAlertService::pollAndAlert(true);
            $lastPoll = Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'bmkg_last_poll' LIMIT 1");
        }

        $earthquakes = Database::fetchAll('SELECT * FROM bmkg_earthquakes ORDER BY event_datetime DESC, id DESC LIMIT 25');
        $latest = $earthquakes[0] ?? null;

        View::render('InformationCenter/bmkg_alert', [
            'pageTitle' => 'Alert Gempa Real-Time BMKG — Auto-Broadcast Grup WA',
            'activeMenu' => 'bmkg-alert',
            'breadcrumbs' => [
                ['label' => 'Communication & Media', 'url' => url('/information-center')],
                ['label' => 'Alert Gempa BMKG', 'url' => url('/bmkg-alert')],
            ],
            'config' => BmkgAlertService::getConfig(),
            'earthquakes' => $earthquakes,
            'latest' => $latest,
            'lastPoll' => $lastPoll,
            'waGroups' => WhatsAppBotController::getKnownGroups(),
        ]);
    }

    public function saveConfig(Request $request): void
    {
        $b = $request->body;
        $enabled = isset($b['bmkg_alert_enabled']) ? '1' : '0';
        $minMag = (string) max(0.0, min(9.9, (float) str_replace(',', '.', (string) ($b['bmkg_min_magnitude'] ?? '4.0'))));
        $jatengOnly = isset($b['bmkg_jateng_only']) ? '1' : '0';

        $selectedJids = array_values(array_filter(array_map('trim', (array) ($b['bmkg_wa_group_jids'] ?? []))));
        $manualJids = preg_split('/[\r\n,;]+/', trim((string) ($b['bmkg_wa_group_jids_manual'] ?? ''))) ?: [];
        foreach ($manualJids as $mj) {
            $mj = trim($mj);
            if ($mj !== '') {
                $selectedJids[] = $mj;
            }
        }
        $selectedJids = array_values(array_unique($selectedJids));

        self::upsert('bmkg_alert_enabled', $enabled);
        self::upsert('bmkg_min_magnitude', $minMag);
        self::upsert('bmkg_jateng_only', $jatengOnly);
        self::upsert('bmkg_wa_group_jids', json_encode($selectedJids));

        AuditLogger::log('bmkg_config_updated', 'information_center', 'settings', 'bmkg_alert', 'Memperbarui konfigurasi Alert Gempa BMKG (' . count($selectedJids) . ' grup WA)');
        flash('success', 'Pengaturan Alert Gempa BMKG berhasil disimpan (' . count($selectedJids) . ' grup tujuan).');
        Response::redirect('/bmkg-alert');
    }

    public function pollNow(Request $request): void
    {
        $res = BmkgAlertService::pollAndAlert(true);
        flash($res['success'] ? 'success' : 'error', $res['message']);
        Response::redirect('/bmkg-alert');
    }

    public function sendAlert(Request $request): void
    {
        $id = (int) $request->param('id');
        $eq = Database::fetch('SELECT * FROM bmkg_earthquakes WHERE id = ?', [$id]);
        if (!$eq) {
            flash('error', 'Data gempa tidak ditemukan.');
            Response::redirect('/bmkg-alert');
        }
        $cfg = BmkgAlertService::getConfig();
        if (empty($cfg['group_jids'])) {
            flash('error', 'Pilih minimal 1 Grup WA Tujuan terlebih dahulu lalu klik Simpan.');
            Response::redirect('/bmkg-alert');
        }

        $res = BmkgAlertService::broadcastToGroups($eq, $cfg['group_jids']);
        if ($res['sent'] > 0) {
            flash('success', "Alert Gempa M {$eq['magnitude']} ({$eq['wilayah']}) berhasil dikirim ke {$res['sent']} grup WA!");
        } else {
            flash('error', 'Gagal mengirim alert WA: ' . implode('; ', $res['errors']));
        }
        Response::redirect('/bmkg-alert');
    }

    private static function upsert(string $key, string $val): void
    {
        $exists = Database::fetch('SELECT id FROM settings WHERE setting_key = ? LIMIT 1', [$key]);
        if ($exists) {
            Database::update('settings', ['setting_value' => $val, 'updated_by' => Auth::id()], 'id = ?', [(int) $exists['id']]);
        } else {
            Database::insert('settings', [
                'setting_group' => 'bmkg',
                'setting_key' => $key,
                'setting_value' => $val,
                'updated_by' => Auth::id(),
            ]);
        }
    }
}
