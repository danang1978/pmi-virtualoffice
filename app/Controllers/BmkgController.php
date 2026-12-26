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
        $weatherWarnings = Database::fetchAll('SELECT * FROM bmkg_weather_warnings ORDER BY id DESC LIMIT 25');
        $latestWeather = $weatherWarnings[0] ?? null;

        View::render('InformationCenter/bmkg_alert', [
            'pageTitle' => 'Alert BMKG — Gempa Bumi & Peringatan Dini Cuaca Jawa Tengah',
            'activeMenu' => 'bmkg-alert',
            'breadcrumbs' => [
                ['label' => 'Communication & Media', 'url' => url('/information-center')],
                ['label' => 'Alert BMKG (Gempa & Cuaca)', 'url' => url('/bmkg-alert')],
            ],
            'config' => BmkgAlertService::getConfig(),
            'weatherConfig' => BmkgAlertService::getWeatherAlertConfig(),
            'earthquakes' => $earthquakes,
            'latest' => $latest,
            'weatherWarnings' => $weatherWarnings,
            'latestWeather' => $latestWeather,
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

    public function saveWeatherConfig(Request $request): void
    {
        $b = $request->body;
        $enabled = isset($b['bmkg_weather_alert_enabled']) ? '1' : '0';
        $phones = trim((string) ($b['bmkg_weather_phones'] ?? ''));
        $formatMode = trim((string) ($b['bmkg_weather_format_mode'] ?? 'grouped'));
        if (!in_array($formatMode, ['grouped', 'full', 'summary'], true)) {
            $formatMode = 'grouped';
        }
        $filterRegencies = trim((string) ($b['bmkg_weather_filter_regencies'] ?? ''));

        $selectedJids = array_values(array_filter(array_map('trim', (array) ($b['bmkg_weather_group_jids'] ?? []))));
        $manualJids = preg_split('/[\r\n,;]+/', trim((string) ($b['bmkg_weather_group_jids_manual'] ?? ''))) ?: [];
        foreach ($manualJids as $mj) {
            $mj = trim($mj);
            if ($mj !== '') {
                $selectedJids[] = $mj;
            }
        }
        $selectedJids = array_values(array_unique($selectedJids));

        self::upsert('bmkg_weather_alert_enabled', $enabled);
        self::upsert('bmkg_weather_group_jids', json_encode($selectedJids));
        self::upsert('bmkg_weather_phones', $phones);
        self::upsert('bmkg_weather_format_mode', $formatMode);
        self::upsert('bmkg_weather_filter_regencies', $filterRegencies);

        AuditLogger::log('bmkg_weather_config_updated', 'information_center', 'settings', 'bmkg_weather', 'Memperbarui konfigurasi Alert Peringatan Dini Cuaca Jateng BMKG (' . count($selectedJids) . ' grup WA)');
        flash('success', 'Pengaturan Alert UPDATE Peringatan Dini Cuaca Jawa Tengah berhasil disimpan.');
        Response::redirect('/bmkg-alert#tab-cuaca');
    }

    public function pollWeatherNow(Request $request): void
    {
        $res = BmkgAlertService::pollWeatherWarnings(true);
        flash($res['success'] ? 'success' : 'error', $res['message']);
        Response::redirect('/bmkg-alert#tab-cuaca');
    }

    public function sendWeatherAlert(Request $request): void
    {
        $id = (int) $request->param('id');
        $w = Database::fetch('SELECT * FROM bmkg_weather_warnings WHERE id = ?', [$id]);
        if (!$w) {
            flash('error', 'Data peringatan dini cuaca tidak ditemukan.');
            Response::redirect('/bmkg-alert#tab-cuaca');
        }
        $res = BmkgAlertService::broadcastWeatherWarning($w);
        if ($res['sent'] > 0) {
            flash('success', "Alert Peringatan Dini Cuaca ({$w['headline']}) berhasil dikirim ke {$res['sent']} tujuan WA!");
        } else {
            flash('error', 'Gagal mengirim alert WA: ' . implode('; ', $res['errors']));
        }
        Response::redirect('/bmkg-alert#tab-cuaca');
    }

    /**
     * Same-origin cached proxy for BMKG Shakemap image (avoids CSP & BMKG hotlink/Referer blocking)
     */
    public function shakemap(Request $request): void
    {
        $id = (int) $request->param('id');
        $eq = Database::fetch('SELECT shakemap_url FROM bmkg_earthquakes WHERE id = ? LIMIT 1', [$id]);
        $url = trim((string) ($eq['shakemap_url'] ?? ''));
        if ($url === '' || !str_starts_with($url, 'https://data.bmkg.go.id/')) {
            http_response_code(404);
            exit;
        }

        $cacheDir = BASE_PATH . '/storage/cache';
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0755, true);
        }
        $cacheFile = $cacheDir . '/bmkg_shakemap_' . $id . '.jpg';

        if (!is_file($cacheFile) || filesize($cacheFile) < 500) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT => 12,
                CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; PMIVirtualOfficeBMKG/1.0)',
            ]);
            $bin = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if (!is_string($bin) || $code >= 400 || strlen($bin) < 500) {
                http_response_code(404);
                exit;
            }
            @file_put_contents($cacheFile, $bin);
        }

        header('Content-Type: image/jpeg');
        header('Cache-Control: public, max-age=3600');
        readfile($cacheFile);
        exit;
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
