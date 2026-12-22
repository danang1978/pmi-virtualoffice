<?php
declare(strict_types=1);

namespace App\Services;

use App\Controllers\WhatsAppBotController;
use App\Core\AuditLogger;
use App\Core\Database;
use App\Core\View;

/**
 * Broadcasts Today's Agenda Kegiatan (synced from E-Office) to configured WhatsApp Groups
 * automatically at the configured HH:MM WIB time from Dashboard.
 */
final class DailyAgendaBroadcastService
{
    public static function getConfig(): array
    {
        $rawEn = Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'daily_agenda_enabled' LIMIT 1");
        $enabled = ($rawEn === false || $rawEn === null || $rawEn === '') ? 0 : (int) $rawEn;

        $groupsRaw = (string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'daily_agenda_group_jids' LIMIT 1") ?: '[]');
        $groups = json_decode($groupsRaw, true);
        if (!is_array($groups)) {
            $groups = [];
        }

        $sendTime = trim((string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'daily_agenda_send_time' LIMIT 1") ?: '06:30'));
        if (!preg_match('/^\d{2}:\d{2}$/', $sendTime)) {
            $sendTime = '06:30';
        }

        $lastSent = (string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'daily_agenda_last_sent_date' LIMIT 1") ?: '');

        return [
            'enabled' => $enabled === 1,
            'group_jids' => array_values(array_unique(array_filter(array_map('trim', $groups)))),
            'send_time' => $sendTime,
            'last_sent_date' => $lastSent,
        ];
    }

    public static function dispatch(bool $force = false): array
    {
        $cfg = self::getConfig();
        if (!$force && !$cfg['enabled']) {
            return ['success' => false, 'sent' => 0, 'message' => 'Broadcast agenda harian otomatis sedang dinonaktifkan.'];
        }
        if (empty($cfg['group_jids'])) {
            return ['success' => false, 'sent' => 0, 'message' => 'Belum ada Grup WA tujuan yang dipilih untuk Agenda Harian.'];
        }

        $today = date('Y-m-d');
        if (!$force && $cfg['last_sent_date'] === $today) {
            return ['success' => true, 'sent' => 0, 'message' => "Agenda harian untuk hari ini ({$today}) sudah terkirim sebelumnya."];
        }
        if (!$force && date('H:i') < $cfg['send_time']) {
            return ['success' => true, 'sent' => 0, 'message' => "Belum masuk jadwal kirim agenda harian ({$cfg['send_time']} WIB, sekarang " . date('H:i') . ' WIB).'];
        }

        // Refresh agendas from E-Office before composing
        try {
            EofficeAgendaSyncService::sync();
        } catch (\Throwable) {
        }

        $message = self::composeMessage();
        $waSettings = Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: [];

        $sent = 0;
        $errors = [];
        foreach ($cfg['group_jids'] as $jid) {
            $res = WhatsAppBotController::sendWagwStatic($waSettings, $jid, $message);
            if ($res['success']) {
                $sent++;
            } else {
                $errors[] = "{$jid}: " . ($res['error'] ?? 'Gagal');
            }
            Database::insert('wa_messages', [
                'chat_type' => str_contains($jid, '@g.us') ? 'group' : 'private',
                'chat_jid' => $jid,
                'sender_name' => 'Agenda Harian Otomatis',
                'incoming_text' => '[Agenda Harian ' . $today . ']',
                'reply_text' => $message,
                'model_used' => 'Daily Agenda Broadcast',
                'status' => $res['success'] ? 'outbound_manual' : 'error',
                'reason' => $res['success'] ? 'Agenda harian terkirim' : ($res['error'] ?? 'Gagal'),
            ]);
        }

        if ($sent > 0) {
            if (!$force) {
                MorningGreetingService::upsertSetting('daily_agenda_last_sent_date', $today);
            }
            AuditLogger::log('daily_agenda_sent', 'dashboard', 'wa_messages', $today, "Agenda harian terkirim ke {$sent} grup WA" . ($force ? ' (tes manual)' : ' (otomatis)'));
            return ['success' => true, 'sent' => $sent, 'message' => "Agenda kegiatan hari ini berhasil dikirim ke {$sent} grup WA!"];
        }

        return ['success' => false, 'sent' => 0, 'message' => 'Gagal mengirim agenda harian: ' . implode('; ', $errors)];
    }

    public static function composeMessage(): string
    {
        $orgName = (string) (View::loadSettings()['organization_name'] ?? 'PMI Provinsi Jawa Tengah');
        $hariId = [
            'Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa',
            'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu',
        ][date('l')] ?? date('l');
        $tglStr = $hariId . ', ' . format_date_id(date('Y-m-d'));

        $agendas = Database::fetchAll(
            "SELECT title, location, start_datetime, end_datetime, description
             FROM agendas
             WHERE status != 'cancelled'
               AND DATE(start_datetime) <= CURDATE()
               AND DATE(COALESCE(end_datetime, start_datetime)) >= CURDATE()
             ORDER BY start_datetime ASC LIMIT 20"
        );

        $msg = "📅 *AGENDA KEGIATAN HARI INI — {$orgName}*\n"
            . "🗓️ _{$tglStr}_\n\n";

        if (empty($agendas)) {
            $msg .= "_Hari ini belum ada agenda kegiatan yang terjadwal di E-Office._";
        } else {
            $lines = [];
            foreach ($agendas as $i => $ag) {
                $jam = preg_match('/(\d{2}:\d{2})/', (string) ($ag['start_datetime'] ?? ''), $m) ? $m[1] . ' WIB' : '-';
                $item = ($i + 1) . ". *{$ag['title']}*\n"
                    . "   🕒 Waktu: {$jam}"
                    . (!empty($ag['location']) ? "\n   📍 Lokasi: {$ag['location']}" : '');

                $desc = trim((string) ($ag['description'] ?? ''));
                if ($desc !== '') {
                    // Extract assigned Pengurus & Pegawai lines if synced from E-Office
                    foreach (preg_split('/\r?\n/', $desc) ?: [] as $dl) {
                        $dl = trim($dl);
                        if (preg_match('/^(Pengurus|Staf|Pegawai|Pendamping|Bidang)/i', $dl)) {
                            $item .= "\n   👥 " . $dl;
                        }
                    }
                }
                $lines[] = $item;
            }
            $msg .= implode("\n\n", $lines);
        }

        return $msg . "\n\n🔗 Lihat detail di E-Office: https://office.pmi-jateng.or.id";
    }
}
