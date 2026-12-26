<?php
declare(strict_types=1);

namespace App\Services;

use App\Controllers\WhatsAppBotController;
use App\Core\AuditLogger;
use App\Core\Database;

final class BmkgAlertService
{
    public const AUTOGEMPA_URL = 'https://data.bmkg.go.id/DataMKG/TEWS/autogempa.json';
    public const DIRASAKAN_URL = 'https://data.bmkg.go.id/DataMKG/TEWS/gempadirasakan.json';
    public const TERKINI_URL = 'https://data.bmkg.go.id/DataMKG/TEWS/gempaterkini.json';
    public const SHAKEMAP_BASE = 'https://data.bmkg.go.id/DataMKG/TEWS/';
    public const NOWCAST_RSS_URL = 'https://www.bmkg.go.id/alerts/nowcast/id';

    public static function ensureTableExists(): void
    {
        try {
            Database::fetchColumn('SELECT 1 FROM bmkg_earthquakes LIMIT 1');
        } catch (\Throwable) {
            $sql = @file_get_contents(BASE_PATH . '/database/migrations/007_bmkg_alerts.sql');
            if ($sql) {
                Database::connect()->exec($sql);
            }
        }
        try {
            Database::fetchColumn('SELECT 1 FROM bmkg_weather_warnings LIMIT 1');
        } catch (\Throwable) {
            Database::connect()->exec(
                "CREATE TABLE IF NOT EXISTS bmkg_weather_warnings (
                    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    alert_key VARCHAR(160) NOT NULL UNIQUE,
                    headline VARCHAR(255) NOT NULL,
                    province VARCHAR(100) NOT NULL DEFAULT 'Jawa Tengah',
                    severity VARCHAR(60) NULL,
                    effective_at VARCHAR(80) NULL,
                    expires_at VARCHAR(80) NULL,
                    pub_date VARCHAR(80) NULL,
                    description TEXT NULL,
                    area_desc TEXT NULL,
                    source_url VARCHAR(255) NULL,
                    infographic_url VARCHAR(255) NULL,
                    alert_sent TINYINT(1) NOT NULL DEFAULT 0,
                    sent_to_groups TEXT NULL,
                    sent_at TIMESTAMP NULL,
                    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_bww_created (created_at)
                ) ENGINE=InnoDB"
            );
        }
    }

    public static function getWeatherAlertConfig(): array
    {
        $rawEn = Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'bmkg_weather_alert_enabled' LIMIT 1");
        $formatMode = trim((string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'bmkg_weather_format_mode' LIMIT 1") ?: 'grouped'));
        if (!in_array($formatMode, ['grouped', 'full', 'summary'], true)) {
            $formatMode = 'grouped';
        }
        $filterRegencies = trim((string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'bmkg_weather_filter_regencies' LIMIT 1") ?: ''));
        $lastPoll = (string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'bmkg_weather_last_poll' LIMIT 1") ?: '');

        if ($rawEn === false || $rawEn === null || $rawEn === '') {
            $eqCfg = self::getConfig();
            return [
                'enabled' => $eqCfg['enabled'],
                'group_jids' => $eqCfg['group_jids'],
                'phones_raw' => '',
                'format_mode' => $formatMode,
                'filter_regencies' => $filterRegencies,
                'last_poll' => $lastPoll,
            ];
        }

        $groupsRaw = (string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'bmkg_weather_group_jids' LIMIT 1") ?: '[]');
        $groups = json_decode($groupsRaw, true);
        if (!is_array($groups)) {
            $groups = [];
        }
        $phones = trim((string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'bmkg_weather_phones' LIMIT 1") ?: ''));

        return [
            'enabled' => ((int) $rawEn) === 1,
            'group_jids' => array_values(array_unique(array_filter(array_map('trim', $groups)))),
            'phones_raw' => $phones,
            'format_mode' => $formatMode,
            'filter_regencies' => $filterRegencies,
            'last_poll' => $lastPoll,
        ];
    }

    public static function getConfig(): array
    {
        $rawEnabled = Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'bmkg_alert_enabled' LIMIT 1");
        $enabled = ($rawEnabled === false || $rawEnabled === null || $rawEnabled === '') ? 1 : (int) $rawEnabled;

        $groupsRaw = (string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'bmkg_wa_group_jids' LIMIT 1") ?: '[]');
        $groups = json_decode($groupsRaw, true);
        if (!is_array($groups)) {
            $groups = [];
        }

        $rawMinMag = Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'bmkg_min_magnitude' LIMIT 1");
        $minMag = ($rawMinMag === false || $rawMinMag === null || $rawMinMag === '') ? 4.0 : (float) $rawMinMag;

        $rawJateng = Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'bmkg_jateng_only' LIMIT 1");
        $jatengOnly = ($rawJateng === false || $rawJateng === null || $rawJateng === '') ? 0 : (int) $rawJateng;

        return [
            'enabled' => $enabled === 1,
            'group_jids' => array_values(array_unique(array_filter(array_map('trim', $groups)))),
            'min_magnitude' => $minMag,
            'jateng_only' => $jatengOnly === 1,
        ];
    }

    /**
     * Poll BMKG TEWS real-time feeds, store new events, and send WA alerts to configured groups.
     */
    public static function pollAndAlert(bool $sendAlerts = true): array
    {
        self::ensureTableExists();
        $cfg = self::getConfig();

        $auto = self::fetchJson(self::AUTOGEMPA_URL);
        $felt = self::fetchJson(self::DIRASAKAN_URL);
        $terkini = self::fetchJson(self::TERKINI_URL);

        $events = [];
        if (!empty($auto['Infogempa']['gempa']) && is_array($auto['Infogempa']['gempa'])) {
            $g = $auto['Infogempa']['gempa'];
            $g['_source_feed'] = 'autogempa';
            $events[] = $g;
        }
        if (!empty($felt['Infogempa']['gempa']) && is_array($felt['Infogempa']['gempa'])) {
            foreach ($felt['Infogempa']['gempa'] as $g) {
                if (is_array($g)) {
                    $g['_source_feed'] = 'dirasakan';
                    $events[] = $g;
                }
            }
        }
        if (!empty($terkini['Infogempa']['gempa']) && is_array($terkini['Infogempa']['gempa'])) {
            foreach (array_slice($terkini['Infogempa']['gempa'], 0, 5) as $g) {
                if (is_array($g)) {
                    $g['_source_feed'] = 'autogempa';
                    $events[] = $g;
                }
            }
        }

        if (empty($events)) {
            return ['success' => false, 'message' => 'Gagal mengambil data dari BMKG (data.bmkg.go.id).', 'new_count' => 0, 'alerts_sent' => 0];
        }

        // Check if this is the very first seed (if table is empty, seed historical felt list without spamming old quakes)
        $isFirstSeed = ((int) Database::fetchColumn('SELECT COUNT(*) FROM bmkg_earthquakes')) === 0;

        $newCount = 0;
        $alertsSent = 0;
        $waSettings = Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: [];

        foreach ($events as $idx => $g) {
            $dt = trim((string) ($g['DateTime'] ?? ''));
            $coords = trim((string) ($g['Coordinates'] ?? ''));
            $wilayah = trim((string) ($g['Wilayah'] ?? ''));
            if ($dt === '' || $wilayah === '') {
                continue;
            }
            $eventKey = substr($dt . '|' . $coords, 0, 120);
            $exists = Database::fetch('SELECT * FROM bmkg_earthquakes WHERE event_key = ? LIMIT 1', [$eventKey]);
            if ($exists) {
                // Retry/deliver if previously recorded with alert_sent = 0 (e.g. saved during manual page view or before filter changed) and still within 24h
                if ($sendAlerts && $cfg['enabled'] && !empty($cfg['group_jids']) && empty($exists['alert_sent'])) {
                    $eventTs = strtotime((string) ($exists['event_datetime'] ?? '')) ?: 0;
                    if ($eventTs === 0 || (time() - $eventTs) <= 86400) {
                        if (self::matchesAlertFilter($exists, $cfg)) {
                            $sentRes = self::broadcastToGroups($exists, $cfg['group_jids'], $waSettings);
                            if ($sentRes['sent'] > 0) {
                                $alertsSent++;
                            }
                        }
                    }
                }
                continue;
            }

            $mag = (float) str_replace(',', '.', (string) ($g['Magnitude'] ?? '0'));
            $shakemap = !empty($g['Shakemap']) ? self::SHAKEMAP_BASE . ltrim((string) $g['Shakemap'], '/') : null;

            $id = Database::insert('bmkg_earthquakes', [
                'event_key' => $eventKey,
                'event_datetime' => $dt,
                'tanggal' => trim((string) ($g['Tanggal'] ?? '')),
                'jam' => trim((string) ($g['Jam'] ?? '')),
                'magnitude' => $mag,
                'kedalaman' => trim((string) ($g['Kedalaman'] ?? '')),
                'lintang' => trim((string) ($g['Lintang'] ?? '')),
                'bujur' => trim((string) ($g['Bujur'] ?? '')),
                'coordinates' => $coords,
                'wilayah' => mb_substr($wilayah, 0, 250),
                'potensi' => mb_substr(trim((string) ($g['Potensi'] ?? '')), 0, 250) ?: null,
                'dirasakan' => trim((string) ($g['Dirasakan'] ?? '')) ?: null,
                'shakemap_url' => $shakemap,
                'source_feed' => $g['_source_feed'] === 'autogempa' ? 'autogempa' : 'dirasakan',
                // On initial seed, mark historical quakes (index > 0) as already processed so we don't spam 15 old quakes
                'alert_sent' => ($isFirstSeed && $idx > 0) ? 1 : 0,
            ]);
            $newCount++;

            // Broadcast real-time alert if enabled, not a historical seed, and passes filters
            if ($sendAlerts && $cfg['enabled'] && !empty($cfg['group_jids']) && !($isFirstSeed && $idx > 0)) {
                $row = Database::fetch('SELECT * FROM bmkg_earthquakes WHERE id = ?', [$id]);
                if ($row && self::matchesAlertFilter($row, $cfg)) {
                    $sentRes = self::broadcastToGroups($row, $cfg['group_jids'], $waSettings);
                    if ($sentRes['sent'] > 0) {
                        $alertsSent++;
                    }
                }
            }
        }

        // Save last poll time
        $now = date('Y-m-d H:i:s');
        $setRow = Database::fetch("SELECT id FROM settings WHERE setting_key = 'bmkg_last_poll' LIMIT 1");
        if ($setRow) {
            Database::update('settings', ['setting_value' => $now], 'id = ?', [(int) $setRow['id']]);
        } else {
            Database::insert('settings', ['setting_group' => 'bmkg', 'setting_key' => 'bmkg_last_poll', 'setting_value' => $now]);
        }

        // Also poll BMKG Jawa Tengah Nowcasting Weather Warnings
        $wRes = self::pollWeatherWarnings($sendAlerts);
        $wNew = (int) ($wRes['new_count'] ?? 0);
        $wSent = (int) ($wRes['alerts_sent'] ?? 0);

        return [
            'success' => true,
            'message' => "Cek BMKG selesai — Gempa: {$newCount} baru ({$alertsSent} alert WA), Cuaca Jateng: {$wNew} update ({$wSent} alert WA).",
            'new_count' => $newCount,
            'alerts_sent' => $alertsSent + $wSent,
            'weather' => $wRes,
        ];
    }

    public static function broadcastToGroups(array $eq, array $groupJids, ?array $waSettings = null): array
    {
        if (empty($groupJids)) {
            return ['sent' => 0, 'errors' => ['Belum ada Grup WA tujuan yang dipilih.']];
        }
        $waSettings = $waSettings ?? (Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: []);
        $msg = self::formatWhatsAppAlert($eq);

        $sentGroups = [];
        $errors = [];
        foreach ($groupJids as $jid) {
            $jid = trim((string) $jid);
            if ($jid === '') {
                continue;
            }
            $res = WhatsAppBotController::sendWagwStatic($waSettings, $jid, $msg);
            if ($res['success']) {
                $sentGroups[] = $jid;
            } else {
                $errors[] = "{$jid}: " . ($res['error'] ?? 'Gagal');
            }
            Database::insert('wa_messages', [
                'chat_type' => str_contains($jid, '@g.us') ? 'group' : 'private',
                'chat_jid' => $jid,
                'sender_name' => 'BMKG Earthquake Alert',
                'incoming_text' => '[BMKG Alert M ' . $eq['magnitude'] . ' — ' . $eq['wilayah'] . ']',
                'reply_text' => $msg,
                'model_used' => 'BMKG TEWS Alert',
                'status' => $res['success'] ? 'outbound_manual' : 'error',
                'reason' => $res['success'] ? 'Alert Gempa BMKG terkirim' : ($res['error'] ?? 'Gagal'),
            ]);
        }

        if (!empty($sentGroups)) {
            Database::update('bmkg_earthquakes', [
                'alert_sent' => 1,
                'sent_to_groups' => implode(', ', $sentGroups),
                'sent_at' => date('Y-m-d H:i:s'),
            ], 'id = ?', [(int) $eq['id']]);
            AuditLogger::log('bmkg_alert_sent', 'information_center', 'bmkg_earthquake', (string) $eq['id'], "Alert Gempa BMKG M {$eq['magnitude']} ({$eq['wilayah']}) dikirim ke " . count($sentGroups) . " grup WA");
        }

        return ['sent' => count($sentGroups), 'errors' => $errors];
    }

    public static function formatWhatsAppAlert(array $eq): string
    {
        $mapsLink = !empty($eq['coordinates']) ? 'https://maps.google.com/?q=' . urlencode((string) $eq['coordinates']) : '';
        $msg = "🚨 *INFO GEMPA BUMI TERKINI — BMKG* 🚨\n\n"
            . "• *Magnitudo:* *M {$eq['magnitude']}*\n"
            . "• *Waktu:* {$eq['tanggal']}, {$eq['jam']}\n"
            . "• *Kedalaman:* {$eq['kedalaman']}\n"
            . "• *Koordinat:* {$eq['lintang']}, {$eq['bujur']}\n"
            . "• *Wilayah:* {$eq['wilayah']}";

        if (!empty($eq['potensi'])) {
            $msg .= "\n• *Potensi:* {$eq['potensi']}";
        }
        if (!empty($eq['dirasakan'])) {
            $msg .= "\n• *Dirasakan (MMI):* {$eq['dirasakan']}";
        }
        if (!empty($eq['shakemap_url'])) {
            $msg .= "\n• *Peta Guncangan:* {$eq['shakemap_url']}";
        }
        if ($mapsLink !== '') {
            $msg .= "\n• *Lokasi Peta:* {$mapsLink}";
        }
        $msg .= "\n\n_Sumber resmi: BMKG (data.bmkg.go.id) — Diteruskan otomatis oleh Posko PMI Provinsi Jawa Tengah._";
        return $msg;
    }

    public static function isEarthquakeQuery(string $text): bool
    {
        return (bool) preg_match('/\b(info\s+gempa|gempa\s+terkini|gempa\s+terbaru|gempa\s+hari\s+ini|gempa\s+bmkg|alert\s+gempa|cek\s+gempa)\b/iu', $text);
    }

    public static function answerWhatsAppQuery(): string
    {
        self::pollAndAlert(false);
        $latest = Database::fetch('SELECT * FROM bmkg_earthquakes ORDER BY event_datetime DESC, id DESC LIMIT 1');
        if (!$latest) {
            return 'Maaf, data gempa terkini dari BMKG belum dapat diambil saat ini.';
        }
        return self::formatWhatsAppAlert($latest);
    }

    public static function isWeatherWarningQuery(string $text): bool
    {
        return (bool) preg_match('/\b(peringatan\s+dini(\s+cuaca)?|cuaca\s+ekstr[ei]m|nowcast(ing)?|alert\s+cuaca|update\s+cuaca\s+jateng|peringatan\s+cuaca)\b/iu', $text);
    }

    public static function answerWeatherWarningWhatsApp(): string
    {
        self::pollWeatherWarnings(false);
        $latest = Database::fetch('SELECT * FROM bmkg_weather_warnings ORDER BY id DESC LIMIT 1');
        if (!$latest) {
            return "🌤️ *Peringatan Dini Cuaca Jawa Tengah — BMKG*\n\nSaat ini *tidak ada* peringatan dini cuaca ekstrem aktif untuk wilayah Jawa Tengah dari BMKG.\n🔗 Portal Nowcasting: https://nowcasting.bmkg.go.id";
        }
        return self::formatWeatherWarningWhatsApp($latest);
    }

    /**
     * Poll BMKG Nowcasting RSS (https://www.bmkg.go.id/alerts/nowcast/id) specifically for Jawa Tengah
     * and auto-broadcast UPDATE Peringatan Dini Cuaca Jawa Tengah to configured WA groups & numbers.
     */
    public static function pollWeatherWarnings(bool $sendAlerts = true): array
    {
        self::ensureTableExists();
        $cfg = self::getWeatherAlertConfig();
        $rawRss = self::fetchRaw(self::NOWCAST_RSS_URL);

        // Save last poll timestamp regardless
        $now = date('Y-m-d H:i:s');
        $setRow = Database::fetch("SELECT id FROM settings WHERE setting_key = 'bmkg_weather_last_poll' LIMIT 1");
        if ($setRow) {
            Database::update('settings', ['setting_value' => $now], 'id = ?', [(int) $setRow['id']]);
        } else {
            Database::insert('settings', ['setting_group' => 'bmkg', 'setting_key' => 'bmkg_weather_last_poll', 'setting_value' => $now]);
        }

        if ($rawRss === null || trim($rawRss) === '') {
            return ['success' => false, 'message' => 'Gagal mengakses feed Peringatan Dini Cuaca BMKG (bmkg.go.id/alerts/nowcast/id).', 'new_count' => 0, 'alerts_sent' => 0];
        }

        $prevErr = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($rawRss, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prevErr);

        if (!$xml || empty($xml->channel->item)) {
            return ['success' => true, 'message' => 'Tidak ada peringatan dini cuaca aktif saat ini dari BMKG.', 'new_count' => 0, 'alerts_sent' => 0];
        }

        $waSettings = Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: [];
        $newCount = 0;
        $alertsSent = 0;

        foreach ($xml->channel->item as $item) {
            $title = trim((string) ($item->title ?? ''));
            $link = trim((string) ($item->link ?? ''));
            $desc = trim((string) ($item->description ?? ''));
            $pubDate = trim((string) ($item->pubDate ?? ''));

            $hay = mb_strtolower($title . ' ' . $desc);
            if (!str_contains($hay, 'jawa tengah') && !str_contains($hay, 'jateng')) {
                continue;
            }

            $identifier = '';
            $headline = $title !== '' ? $title : 'UPDATE Peringatan Dini Cuaca Jawa Tengah';
            $severity = '';
            $effective = '';
            $expires = '';
            $fullDesc = $desc;
            $areaDesc = '';
            $infographicUrl = '';

            // Fetch CAP XML detail for complete kabupaten/kecamatan breakdown & validity times
            if ($link !== '' && str_contains($link, 'bmkg.go.id')) {
                $capRaw = self::fetchRaw($link);
                if ($capRaw !== null && trim($capRaw) !== '') {
                    $prevCap = libxml_use_internal_errors(true);
                    $capXml = simplexml_load_string($capRaw, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET);
                    libxml_clear_errors();
                    libxml_use_internal_errors($prevCap);

                    if ($capXml) {
                        $identifier = trim((string) ($capXml->identifier ?? ''));
                        $info = $capXml->info ?? null;
                        if ($info) {
                            $h = trim((string) ($info->headline ?? ''));
                            if ($h !== '') {
                                $headline = $h;
                            }
                            $severity = trim((string) ($info->severity ?? ''));
                            $effective = trim((string) ($info->effective ?? ''));
                            $expires = trim((string) ($info->expires ?? ''));
                            $d = trim((string) ($info->description ?? ''));
                            if ($d !== '') {
                                $fullDesc = $d;
                            }
                            $w = trim((string) ($info->web ?? ''));
                            if ($w !== '') {
                                $infographicUrl = $w;
                            }
                            if (!empty($info->area->areaDesc)) {
                                $areaDesc = trim((string) $info->area->areaDesc);
                            }
                        }
                    }
                }
            }

            $alertKey = $identifier !== ''
                ? substr('cap:' . $identifier, 0, 160)
                : 'rss:' . sha1($link . '|' . $pubDate . '|' . $headline . '|' . $fullDesc);

            $existing = Database::fetch('SELECT * FROM bmkg_weather_warnings WHERE alert_key = ? LIMIT 1', [$alertKey]);
            if ($existing) {
                if ($sendAlerts && $cfg['enabled'] && empty($existing['alert_sent'])) {
                    $createdTs = strtotime((string) ($existing['created_at'] ?? '')) ?: 0;
                    if (($createdTs === 0 || (time() - $createdTs) <= 10800) && self::matchesWeatherRegencyFilter($existing, (string) ($cfg['filter_regencies'] ?? ''))) {
                        $bRes = self::broadcastWeatherWarning($existing, $cfg, $waSettings);
                        if ($bRes['sent'] > 0) {
                            $alertsSent++;
                        }
                    }
                }
                continue;
            }

            $id = Database::insert('bmkg_weather_warnings', [
                'alert_key' => $alertKey,
                'headline' => mb_substr($headline, 0, 250),
                'province' => 'Jawa Tengah',
                'severity' => mb_substr($severity, 0, 60) ?: null,
                'effective_at' => mb_substr($effective, 0, 80) ?: null,
                'expires_at' => mb_substr($expires, 0, 80) ?: null,
                'pub_date' => mb_substr($pubDate, 0, 80) ?: null,
                'description' => $fullDesc ?: null,
                'area_desc' => $areaDesc ?: null,
                'source_url' => mb_substr($link, 0, 250) ?: null,
                'infographic_url' => mb_substr($infographicUrl, 0, 250) ?: null,
                'alert_sent' => 0,
            ]);
            $newCount++;

            if ($sendAlerts && $cfg['enabled']) {
                $rec = Database::fetch('SELECT * FROM bmkg_weather_warnings WHERE id = ?', [$id]);
                if ($rec && self::matchesWeatherRegencyFilter($rec, (string) ($cfg['filter_regencies'] ?? ''))) {
                    $bRes = self::broadcastWeatherWarning($rec, $cfg, $waSettings);
                    if ($bRes['sent'] > 0) {
                        $alertsSent++;
                    }
                }
            }
        }

        return [
            'success' => true,
            'message' => $newCount > 0
                ? "Cek Peringatan Dini Cuaca Jateng selesai: {$newCount} update baru, {$alertsSent} alert WA terkirim."
                : 'Cek Peringatan Dini Cuaca Jateng selesai: belum ada update baru dari BMKG.',
            'new_count' => $newCount,
            'alerts_sent' => $alertsSent,
        ];
    }

    private static function matchesWeatherRegencyFilter(array $w, string $filterStr): bool
    {
        $filterStr = trim($filterStr);
        if ($filterStr === '') {
            return true;
        }
        $formatted = self::formatNowcastDescription((string) ($w['description'] ?? ''), 'grouped');
        $hay = mb_strtolower(($w['headline'] ?? '') . ' ' . ($w['description'] ?? '') . ' ' . ($w['area_desc'] ?? '') . ' ' . $formatted);
        $terms = array_filter(array_map('trim', preg_split('/[\r\n,;]+/', $filterStr) ?: []));
        if (empty($terms)) {
            return true;
        }
        foreach ($terms as $t) {
            if (str_contains($hay, mb_strtolower($t))) {
                return true;
            }
        }
        return false;
    }

    /**
     * Format BMKG Nowcast description cleanly for WhatsApp:
     * - mode 'grouped': merges Terdampak & Meluas under each unique Kabupaten/Kota (cleanest for PMI Kab/Kota)
     * - mode 'full': official 2-section BMKG style with clean bolded Kabupaten/Kota lines
     * - mode 'summary': lists impacted & expanding Kabupaten/Kota names concisely
     */
    public static function formatNowcastDescription(string $desc, string $mode = 'grouped'): string
    {
        $desc = trim(str_replace(["\r\n", "\r", '*'], ["\n", "\n", ''], $desc));
        if ($desc === '') {
            return '-';
        }

        // Remove trailing signature/URL if already embedded in raw text (we append our clean footer)
        $descClean = preg_replace('/\n*\s*Prakirawan\s+BMKG[^\n]*(\n\s*https?:\/\/\S+)?\s*$/i', '', $desc) ?? $desc;

        // Extract closing sentence ("Kondisi ini diperkirakan masih akan berlangsung ...")
        $closing = '';
        if (preg_match('/(Kondisi\s+ini\s+diperkirakan[^\n]+)/i', $descClean, $mc)) {
            $closing = trim($mc[1]);
            $descClean = trim(str_replace($mc[0], '', $descClean));
        }

        // Split primary area vs expansion ("Dan dapat meluas ke wilayah ...")
        $parts = preg_split('/\n*\s*(Dan\s+dapat\s+meluas\s+ke\s+wilayah[^\n]*)/i', $descClean, 2, PREG_SPLIT_DELIM_CAPTURE);
        $mainPart = trim((string) ($parts[0] ?? $descClean));
        $expandBody = trim((string) ($parts[2] ?? ''));

        // Extract opening sentence before first Kabupaten/Kota/Perairan
        $opening = '';
        $mainRegionsText = $mainPart;
        if (preg_match('/^(.*?\bdi\b\s*:?\s*)(?=(?:(?:Kabupaten|Kota)\s+[^:\n]+|Perairan[^:\n]*):)/is', $mainPart, $m)) {
            $opening = trim($m[1]);
            // Bold leading "UPDATE Peringatan Dini Cuaca Jawa Tengah" if present
            $opening = preg_replace('/^(UPDATE\s+Peringatan\s+Dini\s+Cuaca\s+Jawa\s+Tengah)/i', '*$1*', $opening) ?? $opening;
            $mainRegionsText = trim(substr($mainPart, strlen($m[0])));
        }

        $parseRegions = static function (string $text): array {
            $regions = [];
            if (preg_match_all('/((?:(?:Kabupaten|Kota)\s+[^:\n]+|Perairan[^:\n]*)):\s*([^;\n]+(?:\n(?!(?:(?:Kabupaten|Kota)\s+[^:\n]+|Perairan[^:\n]*):|Kondisi\s+ini)[^\n]+)*)/iu', $text, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $mm) {
                    $name = trim($mm[1]);
                    $subs = trim(preg_replace('/\s+/', ' ', (string) $mm[2]));
                    $subs = preg_replace('/,?\s*dan\s+sekitarnya\.?\s*$/i', '', $subs) ?? $subs;
                    $subs = rtrim($subs, ", .");
                    if ($name !== '' && $subs !== '') {
                        $regions[] = ['name' => $name, 'sub' => $subs];
                    }
                }
            }
            return $regions;
        };

        $mainRegions = $parseRegions($mainRegionsText);
        $expandRegions = $expandBody !== '' ? $parseRegions($expandBody) : [];

        // Fallback for BMKG CAP XML flat district list ("khususnya di AJIBARANG, ALIAN, AMPEL, ...")
        if (empty($mainRegions) && empty($expandRegions)) {
            $monthEn = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
            $monthId = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
            $monthPatterns = array_map(static fn(string $m): string => '/\b' . $m . '\b/i', $monthEn);
            $descId = (string) (preg_replace($monthPatterns, $monthId, $descClean) ?? $descClean);
            if (preg_match('/^(.*?\bkhususnya\s+di\s+)([^\n.]+)\.(.*)$/is', $descId, $mf)) {
                $openFlat = trim($mf[1]);
                $distCsv = trim($mf[2]);
                $tailText = trim($mf[3]);
                $rawDists = array_filter(array_map('trim', explode(',', $distCsv)));
                $groupedMap = JatengDistrictMap::groupDistrictsByRegency($rawDists);

                if (!empty($groupedMap)) {
                    $outFlat = [rtrim($openFlat, ' :') . ':'];
                    if ($mode === 'summary') {
                        $regNames = array_map(fn($r) => str_replace('Kabupaten ', 'Kab. ', $r), array_keys($groupedMap));
                        $outFlat[] = "📍 *Wilayah Terdampak (" . count($regNames) . " Kab/Kota):*\n" . implode(', ', $regNames) . '.';
                    } else {
                        $regLines = [];
                        foreach ($groupedMap as $regName => $dList) {
                            $regLines[] = "*{$regName}:* " . implode(', ', $dList);
                        }
                        $outFlat[] = "📍 *Wilayah Terdampak (" . count($groupedMap) . " Kab/Kota):*\n" . implode("\n", $regLines);
                    }
                    if ($tailText !== '') {
                        $outFlat[] = trim((string) preg_replace('/\n\s+/', "\n", $tailText));
                    }
                    if ($closing !== '') {
                        $closingId = (string) (preg_replace($monthPatterns, $monthId, $closing) ?? $closing);
                        $outFlat[] = "⏳ *{$closingId}*";
                    }
                    return implode("\n\n", $outFlat);
                }
            }
            return $descId;
        }

        $out = [];
        if ($opening !== '') {
            $out[] = $opening;
        }

        if ($mode === 'summary') {
            if (!empty($mainRegions)) {
                $names = array_map(fn($r) => str_replace(['Kabupaten ', 'Kota '], ['Kab. ', 'Kota '], $r['name']), $mainRegions);
                $out[] = "📍 *Wilayah Terdampak (" . count($names) . " Wilayah):*\n" . implode(', ', $names) . '.';
            }
            if (!empty($expandRegions)) {
                $eNames = array_map(fn($r) => str_replace(['Kabupaten ', 'Kota '], ['Kab. ', 'Kota '], $r['name']), $expandRegions);
                $out[] = "🔄 *Berpotensi Meluas ke (" . count($eNames) . " Wilayah):*\n" . implode(', ', $eNames) . '.';
            }
        } elseif ($mode === 'grouped') {
            // Group & merge by Kabupaten/Kota so each Kab/Kota appears cleanly once with Terdampak & Meluas
            $grouped = [];
            foreach ($mainRegions as $r) {
                $k = mb_strtolower($r['name']);
                if (!isset($grouped[$k])) {
                    $grouped[$k] = ['name' => $r['name'], 'main' => [], 'expand' => []];
                }
                $grouped[$k]['main'][] = $r['sub'];
            }
            foreach ($expandRegions as $r) {
                $k = mb_strtolower($r['name']);
                if (!isset($grouped[$k])) {
                    $grouped[$k] = ['name' => $r['name'], 'main' => [], 'expand' => []];
                }
                $grouped[$k]['expand'][] = $r['sub'];
            }

            $blocks = [];
            foreach ($grouped as $g) {
                $b = "*{$g['name']}:*";
                if (!empty($g['main'])) {
                    $b .= "\n  • _Terdampak:_ " . implode(', ', $g['main']);
                }
                if (!empty($g['expand'])) {
                    $b .= "\n  • _Meluas:_ " . implode(', ', $g['expand']);
                }
                $blocks[] = $b;
            }
            $out[] = "📍 *Daftar Wilayah Terdampak & Potensi Meluas (" . count($grouped) . " Kab/Kota):*\n\n" . implode("\n\n", $blocks);
        } else {
            // Mode 'full': official 2-section BMKG style, neatly bolded per Kab/Kota
            if (!empty($mainRegions)) {
                $lines = array_map(fn($r) => "*{$r['name']}:* {$r['sub']}", $mainRegions);
                $out[] = implode("\n", $lines) . ", dan sekitarnya.";
            }
            if (!empty($expandRegions)) {
                $eLines = array_map(fn($r) => "*{$r['name']}:* {$r['sub']}", $expandRegions);
                $out[] = "*Dan dapat meluas ke* wilayah\n" . implode("\n", $eLines) . ", dan sekitarnya.";
            }
        }

        if ($closing !== '') {
            $closingFmt = preg_replace('/^(Kondisi\s+ini\s+diperkirakan\s+masih\s+akan\s+berlangsung)/i', '*$1*', $closing) ?? $closing;
            $out[] = "⏳ {$closingFmt}";
        }

        return implode("\n\n", $out);
    }

    public static function formatWeatherWarningWhatsApp(array $w, ?string $mode = null): string
    {
        $cfg = self::getWeatherAlertConfig();
        $mode = $mode ?? ($cfg['format_mode'] ?? 'full');
        $headline = trim((string) ($w['headline'] ?: 'UPDATE Peringatan Dini Cuaca Jawa Tengah'));
        $rawDesc = trim((string) ($w['description'] ?? ''));
        $desc = self::formatNowcastDescription($rawDesc, $mode);
        $eff = trim((string) ($w['effective_at'] ?? ''));
        $exp = trim((string) ($w['expires_at'] ?? ''));
        $pub = trim((string) ($w['pub_date'] ?? ''));

        $timeLine = '';
        if ($eff !== '' && $exp !== '') {
            $timeLine = '🕒 *Berlaku:* ' . format_date_id($eff, true) . ' s/d ' . format_date_id($exp, true) . " WIB\n";
        } elseif ($pub !== '') {
            $timeLine = '🕒 *Waktu Rilis:* ' . format_date_id($pub, true) . " WIB\n";
        }

        $sevLine = !empty($w['severity']) ? '⚠️ *Tingkat:* ' . $w['severity'] . "\n" : '';
        $mapUrl = !empty($w['infographic_url']) ? $w['infographic_url'] : 'https://nowcasting.bmkg.go.id';

        $msg = "⛈️ *UPDATE PERINGATAN DINI CUACA JAWA TENGAH — BMKG* ⛈️\n\n"
            . "*{$headline}*\n"
            . $timeLine
            . $sevLine
            . "\n{$desc}\n\n"
            . "🔗 *Detail & Peta Nowcasting BMKG:* {$mapUrl}\n\n"
            . "_Sumber resmi: BMKG (bmkg.go.id/alerts/nowcast/id) — Diteruskan otomatis oleh Posko PMI Provinsi Jawa Tengah._";
        return $msg;
    }

    public static function broadcastWeatherWarning(array $w, ?array $cfg = null, ?array $waSettings = null): array
    {
        $cfg = $cfg ?? self::getWeatherAlertConfig();
        $targets = [];
        foreach (($cfg['group_jids'] ?? []) as $g) {
            $g = trim((string) $g);
            if ($g !== '') {
                $targets[$g] = 'group';
            }
        }
        $rawPhones = preg_split('/[\r\n,;]+/', (string) ($cfg['phones_raw'] ?? '')) ?: [];
        foreach ($rawPhones as $p) {
            $norm = \App\Controllers\EmployeesController::normalizeWaPhone(trim($p));
            if ($norm) {
                $targets[$norm] = 'private';
            }
        }

        if (empty($targets)) {
            return ['sent' => 0, 'errors' => ['Belum ada Grup atau Nomor WA tujuan untuk Peringatan Dini Cuaca.']];
        }

        $waSettings = $waSettings ?? (Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: []);
        $msg = self::formatWeatherWarningWhatsApp($w);

        $sentTargets = [];
        $errors = [];
        foreach ($targets as $target => $cType) {
            $res = WhatsAppBotController::sendWagwStatic($waSettings, $target, $msg);
            if ($res['success']) {
                $sentTargets[] = $target;
            } else {
                $errors[] = "{$target}: " . ($res['error'] ?? 'Gagal');
            }
            Database::insert('wa_messages', [
                'chat_type' => $cType,
                'chat_jid' => $target,
                'sender_name' => 'BMKG Peringatan Dini Cuaca',
                'incoming_text' => '[BMKG Cuaca Jateng #' . $w['id'] . ']',
                'reply_text' => $msg,
                'model_used' => 'BMKG Nowcast Alert',
                'status' => $res['success'] ? 'outbound_manual' : 'error',
                'reason' => $res['success'] ? 'Alert Peringatan Dini Cuaca Jateng terkirim' : ($res['error'] ?? 'Gagal'),
            ]);
        }

        if (!empty($sentTargets)) {
            Database::update('bmkg_weather_warnings', [
                'alert_sent' => 1,
                'sent_to_groups' => implode(', ', $sentTargets),
                'sent_at' => date('Y-m-d H:i:s'),
            ], 'id = ?', [(int) $w['id']]);
            AuditLogger::log('bmkg_weather_alert_sent', 'information_center', 'bmkg_weather_warning', (string) $w['id'], "Alert Peringatan Dini Cuaca Jateng ({$w['headline']}) dikirim ke " . count($sentTargets) . " tujuan WA");
        }

        return ['sent' => count($sentTargets), 'errors' => $errors];
    }

    private static function fetchRaw(string $url): ?string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; PMIVirtualOfficeBMKG/1.0)',
        ]);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (!is_string($raw) || $raw === '' || $code >= 400) {
            return null;
        }
        return $raw;
    }

    private static function matchesAlertFilter(array $eq, array $cfg): bool
    {
        if ((float) ($eq['magnitude'] ?? 0) < (float) ($cfg['min_magnitude'] ?? 0)) {
            return false;
        }
        if (!empty($cfg['jateng_only'])) {
            $haystack = mb_strtolower(($eq['wilayah'] ?? '') . ' ' . ($eq['dirasakan'] ?? ''));
            $jatengKeywords = [
                'jawa tengah', 'jateng', 'semarang', 'ungaran', 'salatiga', 'kendal', 'demak', 'grobogan',
                'kudus', 'jepara', 'pati', 'rembang', 'blora', 'solo', 'surakarta', 'boyolali', 'klaten',
                'sukoharjo', 'wonogiri', 'karanganyar', 'sragen', 'magelang', 'temanggung', 'wonosobo',
                'purworejo', 'kebumen', 'banjarnegara', 'purbalingga', 'banyumas', 'purwokerto', 'cilacap',
                'brebes', 'tegal', 'pemalang', 'pekalongan', 'batang', 'yogyakarta', 'jogja', 'bantul', 'sleman', 'gunungkidul', 'kulon progo',
            ];
            $hit = false;
            foreach ($jatengKeywords as $kw) {
                if (str_contains($haystack, $kw)) {
                    $hit = true;
                    break;
                }
            }
            if (!$hit) {
                return false;
            }
        }
        return true;
    }

    private static function fetchJson(string $url): ?array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_USERAGENT => 'PMIVirtualOfficeBMKG/1.0',
        ]);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (!is_string($raw) || $raw === '' || $code >= 400) {
            return null;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }
}
