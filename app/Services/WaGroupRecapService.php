<?php
declare(strict_types=1);

namespace App\Services;

use App\Controllers\EmployeesController;
use App\Controllers\WhatsAppBotController;
use App\Core\AuditLogger;
use App\Core\Database;
use Throwable;

final class WaGroupRecapService
{
    public static function ensureTableExists(): void
    {
        static $checked = false;
        if ($checked) {
            return;
        }
        $checked = true;

        try {
            Database::fetchColumn('SELECT 1 FROM wa_group_ai_reports LIMIT 1');
            return;
        } catch (Throwable) {
        }

        Database::connect()->exec(
            "CREATE TABLE IF NOT EXISTS wa_group_ai_reports (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                source_group_jids TEXT NOT NULL,
                source_group_names VARCHAR(255) NOT NULL DEFAULT '',
                report_type ENUM('auto', 'bencana', 'posko') NOT NULL DEFAULT 'auto',
                date_from DATE NOT NULL,
                date_to DATE NOT NULL,
                message_count INT UNSIGNED NOT NULL DEFAULT 0,
                instagram_links_count INT UNSIGNED NOT NULL DEFAULT 0,
                links_json LONGTEXT NULL,
                title VARCHAR(255) NOT NULL,
                report_content LONGTEXT NOT NULL,
                model_used VARCHAR(120) NULL,
                sent_wa_count INT UNSIGNED NOT NULL DEFAULT 0,
                created_by INT UNSIGNED NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_wgar_dates (date_from, date_to),
                INDEX idx_wgar_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    public static function getConfig(): array
    {
        $getJson = static function (string $key): array {
            $raw = (string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = ? LIMIT 1", [$key]) ?: '[]');
            $arr = json_decode($raw, true);
            return is_array($arr) ? array_values(array_filter(array_map('strval', $arr))) : [];
        };

        return [
            'source_jids' => $getJson('wa_group_recap_source_jids'),
            'target_jids' => $getJson('wa_group_recap_target_jids'),
            'target_phones' => trim((string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'wa_group_recap_target_phones' LIMIT 1") ?: '')),
            'default_type' => trim((string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'wa_group_recap_default_type' LIMIT 1") ?: 'auto')),
            'auto_enabled' => (int) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'wa_group_recap_auto_enabled' LIMIT 1") ?: 0),
            'auto_time' => trim((string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'wa_group_recap_auto_time' LIMIT 1") ?: '18:00')),
            'last_auto_date' => trim((string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'wa_group_recap_last_auto_date' LIMIT 1") ?: '')),
        ];
    }

    public static function saveConfig(array $input, int $userId): void
    {
        $cleanJids = static function ($arr, string $manual = ''): array {
            $map = [];
            if (is_array($arr)) {
                foreach ($arr as $j) {
                    $j = trim((string) $j);
                    if ($j !== '') {
                        $map[$j] = true;
                    }
                }
            }
            foreach ((preg_split('/[\r\n,;]+/', $manual) ?: []) as $m) {
                $m = trim($m);
                if ($m !== '') {
                    if (!str_contains($m, '@')) {
                        $m .= '@g.us';
                    }
                    $map[$m] = true;
                }
            }
            return array_keys($map);
        };

        $upsert = static function (string $key, string $val) use ($userId): void {
            $exists = Database::fetchColumn('SELECT id FROM settings WHERE setting_key = ? LIMIT 1', [$key]);
            if ($exists) {
                Database::update('settings', ['setting_value' => $val, 'updated_by' => $userId], 'setting_key = ?', [$key]);
            } else {
                Database::insert('settings', [
                    'setting_key' => $key,
                    'setting_value' => $val,
                    'setting_group' => 'wa_group_recap',
                    'is_encrypted' => 0,
                    'updated_by' => $userId,
                ]);
            }
        };

        $sourceJids = $cleanJids($input['source_jids'] ?? [], (string) ($input['manual_source_jids'] ?? ''));
        $targetJids = $cleanJids($input['target_jids'] ?? [], (string) ($input['manual_target_jids'] ?? ''));
        $defType = in_array((string) ($input['default_type'] ?? 'auto'), ['auto', 'bencana', 'posko'], true)
            ? (string) $input['default_type']
            : 'auto';
        $autoTime = trim((string) ($input['auto_time'] ?? '18:00'));
        if (!preg_match('/^\d{2}:\d{2}$/', $autoTime)) {
            $autoTime = '18:00';
        }

        $upsert('wa_group_recap_source_jids', (string) json_encode($sourceJids));
        $upsert('wa_group_recap_target_jids', (string) json_encode($targetJids));
        $upsert('wa_group_recap_target_phones', trim((string) ($input['target_phones'] ?? '')));
        $upsert('wa_group_recap_default_type', $defType);
        $upsert('wa_group_recap_auto_enabled', !empty($input['auto_enabled']) ? '1' : '0');
        $upsert('wa_group_recap_auto_time', $autoTime);

        AuditLogger::log('wa_group_recap_config_updated', 'information_center', 'settings', 'wa_group_recap', 'Memperbarui pengaturan Rekap Laporan Grup WA (AI)');
    }

    /**
     * Extract all URLs (Instagram, social media, and news) from group messages.
     */
    public static function extractLinksFromMessages(array $messages): array
    {
        $seen = [];
        $links = [];

        foreach ($messages as $m) {
            $text = (string) ($m['incoming_text'] ?? '');
            if ($text === '' || !preg_match_all('#https?://[^\s<>"\'\)]+#iu', $text, $matches)) {
                continue;
            }
            $sender = trim((string) ($m['sender_name'] ?? 'Anggota Grup'));
            $time = trim((string) ($m['created_at'] ?? ''));

            foreach ($matches[0] as $rawUrl) {
                $url = rtrim($rawUrl, '.,;:!?');
                if (isset($seen[$url])) {
                    continue;
                }
                $seen[$url] = true;

                $low = strtolower($url);
                $platform = 'web';
                if (str_contains($low, 'instagram.com') || str_contains($low, 'instagr.am')) {
                    $platform = 'instagram';
                } elseif (str_contains($low, 'tiktok.com')) {
                    $platform = 'tiktok';
                } elseif (str_contains($low, 'youtube.com') || str_contains($low, 'youtu.be')) {
                    $platform = 'youtube';
                } elseif (str_contains($low, 'facebook.com') || str_contains($low, 'fb.watch')) {
                    $platform = 'facebook';
                }

                $links[] = [
                    'url' => $url,
                    'platform' => $platform,
                    'sender' => $sender,
                    'time' => $time,
                    'context' => mb_strimwidth(trim(preg_replace('/\s+/', ' ', str_replace($rawUrl, '', $text)) ?? ''), 0, 220, '...'),
                ];
            }
        }

        return $links;
    }

    /**
     * Best-effort OpenGraph metadata fetch (title/description) for shared links (max 2s timeout).
     */
    public static function fetchLinkPreviewMeta(string $url): ?string
    {
        if (!function_exists('curl_init') || !str_starts_with($url, 'http')) {
            return null;
        }
        try {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 3,
                CURLOPT_TIMEOUT => 2,
                CURLOPT_CONNECTTIMEOUT => 2,
                CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; PMI-Jateng-Office/1.0)',
                CURLOPT_SSL_VERIFYPEER => true,
            ]);
            $html = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if (!$html || $code < 200 || $code >= 400) {
                return null;
            }
            $snippet = mb_substr((string) $html, 0, 40000);
            $ogTitle = '';
            $ogDesc = '';
            if (preg_match('/<meta[^>]+property=["\']og:title["\'][^>]+content=["\']([^"\']+)["\']/i', $snippet, $m1)) {
                $ogTitle = html_entity_decode(trim($m1[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
            if (preg_match('/<meta[^>]+property=["\']og:description["\'][^>]+content=["\']([^"\']+)["\']/i', $snippet, $m2)) {
                $ogDesc = html_entity_decode(trim($m2[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
            $combined = trim($ogTitle . ($ogDesc !== '' ? ' — ' . $ogDesc : ''));
            return $combined !== '' ? mb_strimwidth($combined, 0, 260, '...') : null;
        } catch (Throwable) {
            return null;
        }
    }

    public static function generateReport(
        array $groupJids,
        string $dateFrom,
        string $dateTo,
        string $reportType = 'auto',
        ?int $userId = null
    ): array {
        self::ensureTableExists();
        $groupJids = array_values(array_unique(array_filter(array_map('trim', $groupJids))));
        if (empty($groupJids)) {
            return ['success' => false, 'message' => 'Pilih minimal satu grup WhatsApp sumber yang akan direkap.'];
        }

        $reportType = in_array($reportType, ['auto', 'bencana', 'posko'], true) ? $reportType : 'auto';
        $placeholders = implode(',', array_fill(0, count($groupJids), '?'));
        $params = array_merge($groupJids, [$dateFrom, $dateTo]);

        $rawMsgs = Database::fetchAll(
            "SELECT id, chat_jid, sender_name, sender_phone, incoming_text, created_at
             FROM wa_messages
             WHERE chat_type = 'group'
               AND chat_jid IN ({$placeholders})
               AND DATE(created_at) BETWEEN ? AND ?
               AND incoming_text NOT LIKE '[%'
             ORDER BY created_at ASC, id ASC
             LIMIT 250",
            $params
        );

        // Filter pure one-word filler unless it contains a link
        $messages = [];
        foreach ($rawMsgs as $rm) {
            $txt = trim((string) ($rm['incoming_text'] ?? ''));
            if ($txt === '') {
                continue;
            }
            $hasUrl = (bool) preg_match('#https?://#i', $txt);
            if (!$hasUrl && preg_match('/^(ok|oke|siap|sip|baik|terima\s*kasih|makasih|noted|amin|aamiin|🙏+|👍+)\.?$/iu', $txt)) {
                continue;
            }
            $messages[] = $rm;
        }

        if (empty($messages)) {
            return ['success' => false, 'message' => 'Belum ada pesan informasi/tautan di grup terpilih pada rentang tanggal tersebut.'];
        }

        $knownGroups = WhatsAppBotController::getKnownGroups();
        $groupLabelMap = [];
        foreach ($knownGroups as $kg) {
            $groupLabelMap[(string) $kg['jid']] = (string) $kg['name'];
        }
        $groupNames = array_map(fn($j) => $groupLabelMap[$j] ?? $j, $groupJids);
        $groupNamesStr = implode(', ', $groupNames);

        $links = self::extractLinksFromMessages($messages);
        $igCount = count(array_filter($links, fn($l) => $l['platform'] === 'instagram'));

        // Best-effort metadata fetch for up to 5 links
        $fetched = 0;
        foreach ($links as &$lnk) {
            if ($fetched >= 5) {
                break;
            }
            $meta = self::fetchLinkPreviewMeta($lnk['url']);
            if ($meta !== null) {
                $lnk['meta'] = $meta;
            }
            $fetched++;
        }
        unset($lnk);

        $chatLogText = "=== DAFTAR PESAN GRUP WA ({$groupNamesStr}) ===\n";
        foreach ($messages as $m) {
            $gName = $groupLabelMap[(string) $m['chat_jid']] ?? (string) $m['chat_jid'];
            $jam = date('d/m H:i', strtotime((string) $m['created_at']));
            $sender = trim((string) ($m['sender_name'] ?? $m['sender_phone'] ?? 'Anggota'));
            $chatLogText .= "[{$jam} | {$gName} | {$sender}]: {$m['incoming_text']}\n";
        }

        if (!empty($links)) {
            $chatLogText .= "\n=== TAUTAN INSTAGRAM / MEDIA YANG TERDETEKSI (" . count($links) . ") ===\n";
            foreach ($links as $idx => $l) {
                $metaTxt = !empty($l['meta']) ? " | Cuplikan: {$l['meta']}" : '';
                $ctxTxt = !empty($l['context']) ? " | Konteks: {$l['context']}" : '';
                $chatLogText .= ($idx + 1) . ". [{$l['platform']}] {$l['url']} (oleh {$l['sender']}{$ctxTxt}{$metaTxt})\n";
            }
        }

        $focusNote = match ($reportType) {
            'bencana' => 'Fokuskan laporan sebagai *LAPORAN KEJADIAN & BENCANA* (jenis bencana/kejadian, lokasi, waktu, dampak/korban jika disebut, tindakan PMI, serta tautan dokumentasi/Instagram).',
            'posko' => 'Fokuskan laporan sebagai *LAPORAN SITUASI POSKO PMI* (aktivitas posko, layanan yang dilakukan, koordinasi lapangan, kendala, serta tautan dokumentasi/Instagram).',
            default => 'Sesuaikan struktur laporan dengan isi pesan grup (gabungkan secara rapi jika memuat laporan kejadian/bencana maupun aktivitas posko).',
        };

        $sysPrompt = "Anda adalah Analis & Koordinator Pelaporan Posko PMI Provinsi Jawa Tengah.\n"
            . "Tugas Anda: menyusun laporan resmi yang rapi, faktual, dan mudah dibaca di WhatsApp maupun dokumen Word/PDF dari kumpulan pesan dan tautan Instagram/berita yang masuk di grup WhatsApp.\n\n"
            . "ATURAN WAJIB:\n"
            . "1. {$focusNote}\n"
            . "2. DILARANG KERAS mengarang data (lokasi, jumlah korban, waktu, atau kronologi) yang tidak tertulis di pesan grup.\n"
            . "3. Saring obrolan ringan yang tidak relevan; fokus pada kejadian, informasi posko, dan tautan Instagram/media.\n"
            . "4. Cantumkan *tautan URL asli secara utuh* (jangan dipotong atau diubah) di setiap kejadian terkait maupun pada daftar tautan.\n"
            . "5. Gunakan format WhatsApp yang rapi (judul *tebal*, poin • atau 1., tanpa tabel Markdown |---| dan tanpa tag HTML).\n\n"
            . "STRUKTUR LAPORAN:\n"
            . "• *Ringkasan Situasi Umum*\n"
            . "• *Rekap Kejadian / Informasi Penting*\n"
            . "• *Daftar Tautan Instagram & Media Dokumentasi*\n"
            . "• *Catatan / Tindak Lanjut*";

        $tglLabel = $dateFrom === $dateTo ? format_date_id($dateFrom) : (format_date_id($dateFrom) . ' s/d ' . format_date_id($dateTo));
        $userPrompt = "Susun laporan rekap informasi dari grup WhatsApp: {$groupNamesStr}\n"
            . "Periode: {$tglLabel}\n"
            . "Total pesan relevan: " . count($messages) . " | Tautan Instagram: {$igCount} | Total tautan: " . count($links) . "\n\n"
            . "Silakan rangkum seluruh informasi dan tautan di bawah ini menjadi laporan yang terstruktur.";

        $aiRes = AIGatewayService::chat($userPrompt, [
            'temperature' => 0.25,
            'max_tokens' => 1400,
            'system_prompt' => $sysPrompt,
        ], [], [
            'action_type' => 'wa_group_recap_' . $reportType,
            'use_rag' => false,
            'document_context' => $chatLogText,
        ]);

        if (empty($aiRes['success']) || empty($aiRes['content'])) {
            return ['success' => false, 'message' => 'AI gagal menyusun laporan: ' . ($aiRes['content'] ?? 'Kesalahan tidak diketahui')];
        }

        $typeTitle = match ($reportType) {
            'bencana' => 'Laporan Kejadian & Bencana',
            'posko' => 'Laporan Situasi Posko',
            default => 'Rekap Informasi & Kejadian Grup WA',
        };
        $title = "{$typeTitle} ({$groupNamesStr}) — {$tglLabel}";
        $reportId = Database::insert('wa_group_ai_reports', [
            'source_group_jids' => (string) json_encode($groupJids),
            'source_group_names' => mb_substr($groupNamesStr, 0, 255),
            'report_type' => $reportType,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'message_count' => count($messages),
            'instagram_links_count' => $igCount,
            'links_json' => (string) json_encode($links, JSON_UNESCAPED_UNICODE),
            'title' => mb_substr($title, 0, 255),
            'report_content' => trim((string) $aiRes['content']),
            'model_used' => (string) ($aiRes['model_used'] ?? ''),
            'created_by' => $userId,
        ]);

        AuditLogger::log('wa_group_recap_generated', 'information_center', 'wa_group_ai_reports', (string) $reportId, "Generate laporan AI grup WA: {$title}");

        return [
            'success' => true,
            'report_id' => $reportId,
            'report' => Database::fetch('SELECT * FROM wa_group_ai_reports WHERE id = ? LIMIT 1', [$reportId]),
        ];
    }

    public static function sendReportToWa(
        int $reportId,
        array $targetGroupJids,
        string $manualGroups,
        string $manualPhones,
        ?int $userId = null
    ): array {
        self::ensureTableExists();
        $report = Database::fetch('SELECT * FROM wa_group_ai_reports WHERE id = ? LIMIT 1', [$reportId]);
        if (!$report) {
            return ['success' => false, 'sent' => 0, 'message' => 'Laporan tidak ditemukan.'];
        }

        $targets = [];
        foreach ($targetGroupJids as $gj) {
            $gj = trim((string) $gj);
            if ($gj !== '') {
                $targets[$gj] = 'group';
            }
        }
        foreach ((preg_split('/[\r\n,;]+/', $manualGroups) ?: []) as $mg) {
            $mg = trim($mg);
            if ($mg !== '') {
                if (!str_contains($mg, '@')) {
                    $mg .= '@g.us';
                }
                $targets[$mg] = 'group';
            }
        }
        foreach ((preg_split('/[\r\n,;]+/', $manualPhones) ?: []) as $mp) {
            $norm = EmployeesController::normalizeWaPhone(trim($mp));
            if ($norm !== null) {
                $targets[$norm] = 'private';
            }
        }

        if (empty($targets)) {
            return ['success' => false, 'sent' => 0, 'message' => 'Pilih minimal satu grup WA atau masukkan nomor WA tujuan.'];
        }

        $msg = "📑 *" . strtoupper((string) $report['title']) . "*\n\n" . (string) $report['report_content'];
        $waSettings = Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: [];
        $sent = 0;
        $errors = [];

        foreach ($targets as $target => $type) {
            $res = WhatsAppBotController::sendWagwStatic($waSettings, (string) $target, $msg);
            if (!empty($res['success'])) {
                $sent++;
            } else {
                $errors[] = "{$target}: " . ($res['error'] ?? 'Gagal');
            }
            try {
                Database::insert('wa_messages', [
                    'chat_type' => $type,
                    'chat_jid' => (string) $target,
                    'sender_name' => 'Rekap Laporan Grup AI',
                    'incoming_text' => '[Kirim Laporan Grup AI #' . $reportId . ']',
                    'reply_text' => $msg,
                    'model_used' => 'WA Group AI Recap',
                    'status' => !empty($res['success']) ? 'outbound_manual' : 'error',
                    'reason' => !empty($res['success']) ? 'Laporan grup AI terkirim' : ($res['error'] ?? 'Gagal'),
                ]);
            } catch (Throwable) {
            }
        }

        if ($sent > 0) {
            Database::execute('UPDATE wa_group_ai_reports SET sent_wa_count = sent_wa_count + ? WHERE id = ?', [$sent, $reportId]);
            AuditLogger::log('wa_group_recap_sent', 'information_center', 'wa_group_ai_reports', (string) $reportId, "Mengirim laporan grup AI #{$reportId} ke {$sent} tujuan WA");
            return ['success' => true, 'sent' => $sent, 'message' => "Laporan berhasil dikirim ke {$sent} tujuan WhatsApp!"];
        }
        return ['success' => false, 'sent' => 0, 'message' => 'Gagal mengirim ke WhatsApp: ' . implode('; ', $errors)];
    }

    public static function runScheduledAutoRecap(): array
    {
        self::ensureTableExists();
        $cfg = self::getConfig();
        if (empty($cfg['auto_enabled']) || empty($cfg['source_jids'])) {
            return ['success' => false, 'sent' => 0];
        }

        $today = date('Y-m-d');
        $nowHm = date('H:i');
        if ($cfg['last_auto_date'] === $today || $nowHm < $cfg['auto_time']) {
            return ['success' => false, 'sent' => 0];
        }

        $gen = self::generateReport($cfg['source_jids'], $today, $today, (string) ($cfg['default_type'] ?: 'auto'), null);
        if (empty($gen['success']) || empty($gen['report_id'])) {
            return ['success' => false, 'sent' => 0];
        }

        $send = self::sendReportToWa((int) $gen['report_id'], $cfg['target_jids'], '', (string) $cfg['target_phones'], null);
        if (!empty($send['success'])) {
            $exists = Database::fetchColumn("SELECT id FROM settings WHERE setting_key = 'wa_group_recap_last_auto_date' LIMIT 1");
            if ($exists) {
                Database::update('settings', ['setting_value' => $today], "setting_key = 'wa_group_recap_last_auto_date'");
            } else {
                Database::insert('settings', [
                    'setting_key' => 'wa_group_recap_last_auto_date',
                    'setting_value' => $today,
                    'setting_group' => 'wa_group_recap',
                    'is_encrypted' => 0,
                ]);
            }
        }
        return $send;
    }

    public static function isGroupRecapQuery(string $text): bool
    {
        return (bool) preg_match(
            '/\b(rekap\s+(info|informasi|kejadian|laporan|berita|tautan|link)?\s*(di\s+)?(grup|group)|rangkum\s+(info|informasi|kejadian|pesan)?\s*(di\s+)?(grup|group)|buatkan\s+laporan\s+(grup|group))\b/iu',
            $text
        );
    }

    public static function answerWhatsAppRecapQuery(string $query, bool $isGroup, string $chatJid): string
    {
        self::ensureTableExists();
        $low = mb_strtolower($query);
        $date = str_contains($low, 'kemarin') ? date('Y-m-d', strtotime('-1 day')) : date('Y-m-d');
        $type = str_contains($low, 'bencana') ? 'bencana' : (str_contains($low, 'posko') ? 'posko' : 'auto');

        $cfg = self::getConfig();
        $sourceJids = $isGroup && $chatJid !== '' ? [$chatJid] : ($cfg['source_jids'] ?? []);
        if (empty($sourceJids)) {
            return "ℹ️ Belum ada grup WhatsApp yang dipilih untuk direkap.\nSilakan atur terlebih dahulu di Virtual Office menu *Information Center → Rekap Laporan Grup (AI)*.";
        }

        $res = self::generateReport($sourceJids, $date, $date, $type, null);
        if (empty($res['success']) || empty($res['report'])) {
            return 'ℹ️ ' . (string) ($res['message'] ?? 'Belum ada data pesan grup yang dapat direkap.');
        }

        $rep = $res['report'];
        return "📑 *" . strtoupper((string) $rep['title']) . "*\n\n" . (string) $rep['report_content'];
    }
}
