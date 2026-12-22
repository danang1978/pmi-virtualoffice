<?php
declare(strict_types=1);

namespace App\Services;

use App\Controllers\WhatsAppBotController;
use App\Core\AuditLogger;
use App\Core\Database;
use App\Core\View;

final class MorningGreetingService
{
    public static function getConfig(): array
    {
        $rawEn = Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'morning_greeting_enabled' LIMIT 1");
        $enabled = ($rawEn === false || $rawEn === null || $rawEn === '') ? 0 : (int) $rawEn;

        $groupsRaw = (string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'morning_greeting_group_jids' LIMIT 1") ?: '[]');
        $groups = json_decode($groupsRaw, true);
        if (!is_array($groups)) {
            $groups = [];
        }

        $rawAi = Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'morning_greeting_use_ai' LIMIT 1");
        $useAi = ($rawAi === false || $rawAi === null || $rawAi === '') ? 1 : (int) $rawAi;

        $rawSum = Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'morning_greeting_include_summary' LIMIT 1");
        $includeSummary = ($rawSum === false || $rawSum === null || $rawSum === '') ? 1 : (int) $rawSum;

        $customNote = trim((string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'morning_greeting_custom_note' LIMIT 1") ?: 'Siamo Tutti Fratelli — Bersama Bantu Sesama!'));
        $lastSent = (string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'morning_greeting_last_sent_date' LIMIT 1") ?: '');
        $sendTime = trim((string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'morning_greeting_send_time' LIMIT 1") ?: '06:00'));
        if (!preg_match('/^\d{2}:\d{2}$/', $sendTime)) {
            $sendTime = '06:00';
        }

        return [
            'enabled' => $enabled === 1,
            'group_jids' => array_values(array_unique(array_filter(array_map('trim', $groups)))),
            'use_ai' => $useAi === 1,
            'include_summary' => $includeSummary === 1,
            'custom_note' => $customNote,
            'send_time' => $sendTime,
            'last_sent_date' => $lastSent,
        ];
    }

    public static function dispatch(bool $force = false): array
    {
        $cfg = self::getConfig();
        if (!$force && !$cfg['enabled']) {
            return ['success' => false, 'sent' => 0, 'message' => 'Sapaan pagi otomatis sedang dinonaktifkan.'];
        }
        if (empty($cfg['group_jids'])) {
            return ['success' => false, 'sent' => 0, 'message' => 'Belum ada Grup WA tujuan yang dipilih untuk Sapaan Pagi.'];
        }

        $today = date('Y-m-d');
        if (!$force && $cfg['last_sent_date'] === $today) {
            return ['success' => true, 'sent' => 0, 'message' => "Sapaan pagi untuk hari ini ({$today}) sudah terkirim sebelumnya."];
        }
        if (!$force && date('H:i') < $cfg['send_time']) {
            return ['success' => true, 'sent' => 0, 'message' => "Belum masuk jadwal sapaan pagi ({$cfg['send_time']} WIB, sekarang " . date('H:i') . ' WIB).'];
        }

        $message = self::composeMessage($cfg);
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
                'sender_name' => 'Sapaan Pagi Otomatis (06:00)',
                'incoming_text' => '[Salam Sapaan Pagi ' . $today . ']',
                'reply_text' => $message,
                'model_used' => $cfg['use_ai'] ? 'Morning Greeting AI' : 'Morning Greeting Template',
                'status' => $res['success'] ? 'outbound_manual' : 'error',
                'reason' => $res['success'] ? 'Sapaan pagi terkirim' : ($res['error'] ?? 'Gagal'),
            ]);
        }

        if ($sent > 0) {
            // Only mark daily sent date on scheduled automatic run so manual testing never blocks the 06:00 cron
            if (!$force) {
                self::upsertSetting('morning_greeting_last_sent_date', $today);
            }
            AuditLogger::log('morning_greeting_sent', 'wa_chatbot', 'wa_messages', $today, "Sapaan pagi terkirim ke {$sent} grup WA" . ($force ? ' (tes manual)' : ' (otomatis)'));
            return ['success' => true, 'sent' => $sent, 'message' => "Salam sapaan pagi berhasil dikirim ke {$sent} grup WA!"];
        }

        return ['success' => false, 'sent' => 0, 'message' => 'Gagal mengirim sapaan pagi: ' . implode('; ', $errors)];
    }

    public static function composeMessage(array $cfg): string
    {
        $orgName = (string) (View::loadSettings()['organization_name'] ?? 'PMI Provinsi Jawa Tengah');
        $hariId = [
            'Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa',
            'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu',
        ][date('l')] ?? date('l');
        $tglStr = $hariId . ', ' . format_date_id(date('Y-m-d'));

        $body = '';
        if (!empty($cfg['use_ai'])) {
            try {
                $prompt = "Buatkan 1 paragraf singkat (3–4 kalimat saja) salam sapaan pagi dan kata-kata penyemangat yang hangat, tulus, humanis, dan profesional untuk seluruh keluarga besar {$orgName} pada hari {$tglStr}. "
                    . "Gunakan Bahasa Indonesia yang segar, sopan, cocok untuk grup WhatsApp, boleh pakai 1-2 emoji secukupnya. Jangan pakai tabel atau hashtag berlebihan, langsung isi pesan saja.";
                $ai = AIGatewayService::chat($prompt, [
                    'id' => null,
                    'model_id' => null,
                    'temperature' => 0.7,
                    'max_tokens' => 260,
                    'system_prompt' => "Anda adalah Asisten Virtual Resmi {$orgName}. Tulis sapaan pagi yang hangat dan menyemangati pengabdian kemanusiaan.",
                ], [], ['action_type' => 'morning_greeting']);
                if (!empty($ai['success']) && !empty($ai['content'])) {
                    $body = trim((string) $ai['content']);
                }
            } catch (\Throwable) {
            }
        }

        if ($body === '') {
            $body = self::pickFallbackQuote((int) date('z'));
        }

        $msg = "☀️ *Selamat Pagi Keluarga Besar {$orgName}!* 🌅\n"
            . "📅 _{$tglStr}_\n\n"
            . $body;

        // Optional: append Today's Agenda & Today's Birthdays
        if (!empty($cfg['include_summary'])) {
            try {
                EofficeAgendaSyncService::ensureFresh(60);
                $agendas = Database::fetchAll(
                    "SELECT title, start_datetime, location FROM agendas WHERE DATE(start_datetime) = CURDATE() AND status != 'cancelled' ORDER BY start_datetime ASC LIMIT 5"
                );
                if (!empty($agendas)) {
                    $aLines = array_map(fn($a, $i) => ($i + 1) . ". {$a['title']} (" . date('H:i', strtotime((string) $a['start_datetime'])) . ($a['location'] ? ", {$a['location']}" : '') . ')', $agendas, array_keys($agendas));
                    $msg .= "\n\n📋 *Agenda Hari Ini:*\n" . implode("\n", $aLines);
                }
            } catch (\Throwable) {
            }

            try {
                $bdays = Database::fetchAll(
                    "SELECT name, person_type FROM employees WHERE deleted_at IS NULL AND birth_date IS NOT NULL AND MONTH(birth_date) = MONTH(CURDATE()) AND DAY(birth_date) = DAY(CURDATE()) ORDER BY name ASC LIMIT 8"
                );
                if (!empty($bdays)) {
                    $bNames = array_map(fn($b) => "• *{$b['name']}*", $bdays);
                    $msg .= "\n\n🎂 *Selamat Ulang Tahun Hari Ini:*\n" . implode("\n", $bNames);
                }
            } catch (\Throwable) {
            }
        }

        if (!empty($cfg['custom_note'])) {
            $msg .= "\n\n❤️ _{$cfg['custom_note']}_";
        }

        return $msg;
    }

    private static function pickFallbackQuote(int $dayOfYear): string
    {
        $quotes = [
            "Awali hari ini dengan niat tulus dan senyuman. Setiap langkah kecil dalam pelayanan kemanusiaan yang kita lakukan hari ini adalah harapan besar bagi sesama. Tetap sehat, kompak, dan semangat berkarya! 🙏✨",
            "Pagi yang cerah adalah kesempatan baru untuk menebar kebaikan. Mari jaga solidaritas, keikhlasan, dan profesionalisme dalam setiap tugas kemanusiaan hari ini. Semangat mengabdi! 💪❤️",
            "Semoga hari ini dipenuhi kelancaran, kesehatan, dan keberkahan bagi kita semua. Terima kasih atas dedikasi tanpa lelah dalam melayani masyarakat Jawa Tengah. Mari terus saling menguatkan! 🌟",
            "Semangat pagi! Pekerjaan yang dilakukan dengan hati yang tulus akan selalu membawa manfaat luas. Jaga kesehatan, perhatikan keselamatan kerja, dan mari berikan pelayanan terbaik hari ini. 🚑✨",
            "Hari baru, energi baru! Mari sambut tugas hari ini dengan pikiran jernih dan hati yang ikhlas. Kebersamaan dan kepedulian kita adalah kekuatan utama dalam misi kemanusiaan. 🙏",
            "Selamat beraktivitas! Ingatlah bahwa setiap kepedulian yang kita berikan—sekecil apa pun—sangat berarti bagi mereka yang membutuhkan. Semoga segala urusan hari ini dimudahkan! ☀️❤️",
            "Tetap semangat dan jaga kesehatan di sela kesibukan hari ini. Mari terus bersinergi menghadirkan pelayanan kemanusiaan yang cepat, tepat, dan humanis bagi masyarakat. 🌿✨",
        ];
        return $quotes[$dayOfYear % count($quotes)];
    }

    public static function upsertSetting(string $key, string $val, ?int $userId = null): void
    {
        $exists = Database::fetch('SELECT id FROM settings WHERE setting_key = ? LIMIT 1', [$key]);
        if ($exists) {
            Database::update('settings', ['setting_value' => $val, 'updated_by' => $userId], 'id = ?', [(int) $exists['id']]);
        } else {
            Database::insert('settings', [
                'setting_group' => 'wa_chatbot',
                'setting_key' => $key,
                'setting_value' => $val,
                'updated_by' => $userId,
            ]);
        }
    }
}
