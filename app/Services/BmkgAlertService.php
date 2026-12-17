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

        return [
            'success' => true,
            'message' => "Cek BMKG selesai: {$newCount} gempa baru tercatat, {$alertsSent} alert terkirim ke Grup WA.",
            'new_count' => $newCount,
            'alerts_sent' => $alertsSent,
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
