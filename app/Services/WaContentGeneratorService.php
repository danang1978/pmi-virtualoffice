<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\AuditLogger;
use App\Core\Database;
use App\Core\View;

/**
 * Generates publication-ready PMI Humas content directly from WhatsApp chat:
 * 1. Caption Medsos (Instagram, Facebook, TikTok, X, YouTube) -> auto-saved to `social_posts`
 * 2. Laporan Kegiatan -> auto-saved to `info_reports` (sitrep draft)
 * 3. Rilis Berita / Siaran Pers -> auto-saved to `press_releases`
 */
final class WaContentGeneratorService
{
    public static function detectIntent(string $text): ?array
    {
        $clean = trim($text);
        if ($clean === '') {
            return null;
        }

        // 1. Caption Medsos
        if (preg_match('/^(?:tolong\s+|mohon\s+|bantu\s+)?(?:buat(?:kan)?|bikin(?:kan)?|tulis(?:kan)?|susun(?:kan)?|draft)\s+(?:kan\s+)?(?:konten\s+|teks\s+)?(?:caption|kapsen|postingan|status)(?:\s+(medsos|sosmed|media\s+sosial|ig|instagram|fb|facebook|tiktok|twitter|x|youtube|yt))?[\s:\-,.]*(.*)$/isu', $clean, $m)) {
            return [
                'type' => 'caption_medsos',
                'platform' => self::normalizePlatform((string) ($m[1] ?? '')),
                'brief' => trim((string) ($m[2] ?? '')),
            ];
        }
        if (preg_match('/^(?:caption|kapsen)\s+(medsos|sosmed|media\s+sosial|ig|instagram|fb|facebook|tiktok|twitter|x|youtube|yt)[\s:\-,.]*(.*)$/isu', $clean, $m)) {
            return [
                'type' => 'caption_medsos',
                'platform' => self::normalizePlatform((string) ($m[1] ?? '')),
                'brief' => trim((string) ($m[2] ?? '')),
            ];
        }

        // 2. Laporan Kegiatan
        if (preg_match('/^(?:tolong\s+|mohon\s+|bantu\s+)?(?:buat(?:kan)?|bikin(?:kan)?|tulis(?:kan)?|susun(?:kan)?|draft)\s+(?:kan\s+)?(?:laporan\s+kegiatan|laporan\s+pelaksanaan|laporan\s+acara|laporan\s+giat|lapgiat)[\s:\-,.]*(.*)$/isu', $clean, $m)) {
            return [
                'type' => 'activity_report',
                'platform' => null,
                'brief' => trim((string) ($m[1] ?? '')),
            ];
        }
        if (preg_match('/^(?:laporan\s+kegiatan|lapgiat)[\s:\-]+(.+)$/isu', $clean, $m)) {
            return [
                'type' => 'activity_report',
                'platform' => null,
                'brief' => trim((string) ($m[1] ?? '')),
            ];
        }

        // 3. Rilis Berita / Siaran Pers (includes typo "rilist", "rillis")
        if (preg_match('/^(?:tolong\s+|mohon\s+|bantu\s+)?(?:buat(?:kan)?|bikin(?:kan)?|tulis(?:kan)?|susun(?:kan)?|draft)\s+(?:kan\s+)?(?:rilis[t]?|rillis|press\s*release|siaran\s+pers|rilis\s+berita|berita\s+kegiatan|berita\s+humas|naskah\s+berita)[\s:\-,.]*(.*)$/isu', $clean, $m)) {
            return [
                'type' => 'press_release',
                'platform' => null,
                'brief' => trim((string) ($m[1] ?? '')),
            ];
        }
        if (preg_match('/^(?:rilis[t]?|rillis|siaran\s+pers|press\s*release)[\s:\-]+(.+)$/isu', $clean, $m)) {
            return [
                'type' => 'press_release',
                'platform' => null,
                'brief' => trim((string) ($m[1] ?? '')),
            ];
        }

        return null;
    }

    public static function generate(
        array $intent,
        array $settings,
        ?array $agent,
        ?array $senderEmployee,
        string $senderName,
        string $chatType,
        array $incomingData = []
    ): array {
        $type = (string) ($intent['type'] ?? 'caption_medsos');
        $brief = trim((string) ($intent['brief'] ?? ''));
        $platform = (string) ($intent['platform'] ?? 'instagram');

        // If user didn't provide any topic/materials, send a quick guide template
        if (mb_strlen($brief) < 6) {
            return [
                'success' => true,
                'content' => self::buildUsageGuide($type),
                'model_used' => 'Humas Content Assistant',
                'label' => self::typeLabel($type),
                'saved_id' => null,
            ];
        }

        $appSettings = View::loadSettings();
        $orgName = (string) ($appSettings['organization_name'] ?? 'Palang Merah Indonesia Provinsi Jawa Tengah');
        $reporterName = !empty($senderEmployee['name']) ? (string) $senderEmployee['name'] : ($senderName ?: 'Tim Humas PMI Jateng');
        $reporterPos = !empty($senderEmployee['position']) ? (string) $senderEmployee['position'] : 'Humas & Infokom';

        // Pull optional matching context from Agenda & Dinas Luar so dates/places/people stay accurate
        $contextBlock = self::gatherMatchingContext($brief);
        $todayId = format_date_id(date('Y-m-d'));

        $systemPrompt = self::buildSystemPrompt($type, $orgName, $platform, $todayId, $reporterName, $reporterPos);
        $userPrompt = "Bahan / instruksi dari {$reporterName}:\n{$brief}\n\n"
            . "Silakan susun " . self::typeLabel($type) . " yang lengkap, rapi, siap pakai untuk WhatsApp, dan akurat berdasarkan bahan di atas.";

        $virtualAgent = [
            'id' => $agent['id'] ?? null,
            'model_id' => $agent['model_id'] ?? null,
            'temperature' => $type === 'caption_medsos' ? 0.55 : 0.35,
            'max_tokens' => max(1100, (int) ($settings['max_tokens'] ?? 900)),
            'system_prompt' => $systemPrompt,
        ];

        $aiRes = AIGatewayService::chat($userPrompt, $virtualAgent, [], [
            'action_type' => 'wa_content_' . $type,
            'use_rag' => !empty($settings['use_rag']),
            'document_context' => $contextBlock,
        ]);

        if (empty($aiRes['success']) || empty($aiRes['content'])) {
            return [
                'success' => false,
                'content' => 'Maaf, layanan AI sedang mengalami gangguan saat menyusun ' . self::typeLabel($type) . '. Silakan coba beberapa saat lagi.',
                'model_used' => $aiRes['model_used'] ?? 'AI Gateway',
                'label' => self::typeLabel($type),
                'saved_id' => null,
            ];
        }

        $generated = trim((string) $aiRes['content']);
        $attachedPhotos = self::captureIncomingPhoto($incomingData, $type);
        $savedInfo = self::saveDraftToDatabase($type, $brief, $generated, $platform, $reporterName, $attachedPhotos);

        $footer = "\n\n---\n";
        if ($savedInfo['saved']) {
            $footer .= "✅ _Draft tersimpan otomatis di *PMI Virtual Office* ({$savedInfo['menu_label']} #{$savedInfo['id']})_\n"
                . "🔗 Kelola / Lampirkan Foto: " . url($savedInfo['path']) . "\n"
                . "📄 Download Word: " . url($savedInfo['doc_path']) . "\n"
                . "🖨️ Download PDF: " . url($savedInfo['pdf_path']);
        } else {
            $footer .= "_Disusun otomatis oleh Asisten Humas {$orgName}._";
        }

        return [
            'success' => true,
            'content' => $generated . $footer,
            'model_used' => (string) ($aiRes['model_used'] ?? 'AI Gateway'),
            'label' => self::typeLabel($type),
            'saved_id' => $savedInfo['id'],
        ];
    }

    private static function buildSystemPrompt(
        string $type,
        string $orgName,
        string $platform,
        string $todayId,
        string $reporterName,
        string $reporterPos
    ): string {
        $common = "Anda adalah Asisten Humas & Infokom Resmi {$orgName}.\n"
            . "Tanggal hari ini: {$todayId}.\n"
            . "ATURAN WAJIB:\n"
            . "- Gunakan Bahasa Indonesia yang baik, profesional, humanis, dan sesuai nilai 7 Prinsip Dasar Gerakan Palang Merah.\n"
            . "- DILARANG mengarang fakta (nama pejabat, jumlah peserta, nominal anggaran, atau kutipan langsung) yang tidak ada di bahan atau referensi. Jika ada data penting yang belum disebutkan pengguna, tuliskan placeholder rapi seperti [Nama Pejabat] atau [Jumlah Peserta] agar mudah dilengkapi.\n"
            . "- FORMAT WHATSAPP: Gunakan *tebal* dengan bintang tunggal (*teks*), poin (• atau 1.), paragraf rapi. DILARANG menggunakan tabel Markdown (|---|), heading ###, atau tag HTML (<br>, <b>).\n\n";

        return match ($type) {
            'caption_medsos' => $common
                . "TUGAS: Buat *Caption Media Sosial* siap posting untuk platform *" . strtoupper($platform) . "*.\n"
                . "STRUKTUR WAJIB:\n"
                . "1. Header singkat: 📱 *DRAFT CAPTION MEDSOS (" . strtoupper($platform) . ")*\n"
                . "2. *Hook / Kalimat Pembuka* yang menarik perhatian & hangat (boleh pakai emoji secukupnya, tidak berlebihan).\n"
                . "3. *Isi Utama* (2–3 paragraf pendek / poin informatif yang mudah dibaca di layar HP).\n"
                . "4. *Call to Action (CTA)* (ajakan dukungan, doa, donor darah, atau berbagi informasi).\n"
                . "5. *Hashtag Resmi & Relevan* (wajib sertakan #PMIJateng #PMISelaluBantu #HumasPMIJateng #PalangMerahIndonesia + 4–6 hashtag sesuai topik).\n",

            'press_release' => $common
                . "TUGAS: Susun *Siaran Pers / Rilis Berita* resmi gaya jurnalistik 5W+1H.\n"
                . "STRUKTUR WAJIB:\n"
                . "1. Header:\n"
                . "   *SIARAN PERS*\n"
                . "   *PALANG MERAH INDONESIA PROVINSI JAWA TENGAH*\n"
                . "2. *Judul Berita* yang kuat, informatif, dan lugas (format *Judul*).\n"
                . "3. *Dateline & Teras Berita (Lead)*: contoh `*Semarang, {$todayId}* – ...` merangkum 5W+1H secara padat.\n"
                . "4. *Tubuh Berita (Body)*: 2–3 paragraf pengembangan fakta, rangkaian kegiatan, dan dampak bagi masyarakat.\n"
                . "5. *Penutup / Harapan*: pernyataan resmi organisasi.\n"
                . "6. *Narahubung Humas*: Bagian Humas & Infokom PMI Provinsi Jawa Tengah.\n",

            default => $common
                . "TUGAS: Susun *Laporan Pelaksanaan Kegiatan* yang sistematis, ringkas, dan siap diteruskan ke pimpinan atau diarsipkan.\n"
                . "STRUKTUR WAJIB:\n"
                . "1. Header: 📋 *LAPORAN KEGIATAN — PMI PROVINSI JAWA TENGAH*\n"
                . "2. *Nama Kegiatan:* ...\n"
                . "3. *Hari / Tanggal:* ... (gunakan {$todayId} jika disebut hari ini)\n"
                . "4. *Tempat / Lokasi:* ...\n"
                . "5. *Unsur / Peserta Terlibat:* ...\n"
                . "6. *Tujuan Kegiatan:* (1–3 poin ringkas)\n"
                . "7. *Ringkasan Pelaksanaan:* (uraian kronologis singkat dan jelas)\n"
                . "8. *Hasil / Output & Tindak Lanjut:* (poin konkret)\n"
                . "9. *Pelapor:* {$reporterName} ({$reporterPos})\n",
        };
    }

    private static function gatherMatchingContext(string $brief): string
    {
        $parts = [];
        try {
            // Pull recent/upcoming agendas from Virtual Office DB (synced from E-Office)
            $agendas = Database::fetchAll(
                "SELECT title, location, start_datetime, description
                 FROM agendas
                 WHERE deleted_at IS NULL
                   AND start_datetime >= DATE_SUB(CURDATE(), INTERVAL 3 DAY)
                   AND start_datetime <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)
                 ORDER BY start_datetime ASC LIMIT 8"
            );
            if (!empty($agendas)) {
                $lines = [];
                foreach ($agendas as $ag) {
                    $lines[] = "- {$ag['title']} | {$ag['start_datetime']} | Lokasi: " . ($ag['location'] ?: '-');
                }
                $parts[] = "=== AGENDA PMI JATENG TERDEKAT (REFERENSI FAKTUAL) ===\n" . implode("\n", $lines);
            }
        } catch (\Throwable) {
        }

        try {
            $trips = EofficeOpsService::getBusinessTrips('all', 8);
            $allTrips = array_merge($trips['today'] ?? [], array_slice($trips['upcoming'] ?? [], 0, 3));
            if (!empty($allTrips)) {
                $lines = [];
                foreach ($allTrips as $t) {
                    $p = !empty($t['member_names']) ? implode(', ', $t['member_names']) : '-';
                    $lines[] = "- {$t['event_name']} | Tujuan: {$t['destination']} | Tanggal: {$t['start_date']} s/d {$t['end_date']} | Personil: {$p}";
                }
                $parts[] = "=== DATA DINAS LUAR E-OFFICE TERKINI (REFERENSI FAKTUAL) ===\n" . implode("\n", $lines);
            }
        } catch (\Throwable) {
        }

        return implode("\n\n", $parts);
    }

    private static function captureIncomingPhoto(array $data, string $type): array
    {
        $mediaUrl = trim((string) ($data['media_url'] ?? $data['image_url'] ?? ($data['media']['url'] ?? '')));
        if ($mediaUrl === '' || !preg_match('#^https?://#i', $mediaUrl)) {
            return [];
        }
        $sub = match ($type) {
            'caption_medsos' => 'social',
            'press_release' => 'news',
            default => 'info_reports',
        };
        try {
            $ch = curl_init($mediaUrl);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT => 12,
                CURLOPT_USERAGENT => 'PMI-VirtualOffice/1.0',
            ]);
            $bin = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $ct = strtolower((string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE));
            curl_close($ch);
            if ($code >= 200 && $code < 300 && is_string($bin) && strlen($bin) > 100 && strlen($bin) <= 8 * 1024 * 1024) {
                $ext = str_contains($ct, 'png') ? 'png' : (str_contains($ct, 'webp') ? 'webp' : 'jpg');
                $dir = dirname(__DIR__, 2) . '/public/uploads/' . $sub;
                if (!is_dir($dir)) {
                    @mkdir($dir, 0775, true);
                }
                $fname = 'wa_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                if (@file_put_contents($dir . '/' . $fname, $bin) !== false) {
                    return [$sub . '/' . $fname];
                }
            }
        } catch (\Throwable) {
        }
        return [];
    }

    private static function saveDraftToDatabase(
        string $type,
        string $brief,
        string $generated,
        string $platform,
        string $reporterName,
        array $attachedPhotos = []
    ): array {
        $title = self::extractTitle($brief, $generated, $type);
        $mediaJson = !empty($attachedPhotos) ? json_encode($attachedPhotos) : null;
        try {
            if ($type === 'caption_medsos') {
                preg_match_all('/#[\p{L}\p{N}_]+/u', $generated, $hm);
                $hashtags = !empty($hm[0]) ? implode(' ', array_unique($hm[0])) : '#PMIJateng #PMISelaluBantu';
                $id = Database::insert('social_posts', [
                    'platform' => $platform,
                    'content_type' => 'feed',
                    'title' => mb_substr($title, 0, 240),
                    'caption' => $generated,
                    'hashtags' => mb_substr($hashtags, 0, 500),
                    'media_paths' => $mediaJson,
                    'status' => 'draft',
                ]);
                AuditLogger::log('wa_caption_generated', 'social_media', 'social_post', (string) $id, "Draft caption medsos dibuat via WA oleh {$reporterName}");
                return [
                    'saved' => true,
                    'id' => $id,
                    'menu_label' => 'Media Sosial',
                    'path' => '/social-media',
                    'doc_path' => '/social-media/' . $id . '/export-doc',
                    'pdf_path' => '/social-media/' . $id . '/export-pdf',
                ];
            }

            if ($type === 'press_release') {
                \App\Controllers\NewsroomController::ensurePressReleaseMediaColumn();
                $relNo = 'PR/WA/' . date('Ymd') . '/' . str_pad((string) random_int(1, 999), 3, '0', STR_PAD_LEFT);
                $id = Database::insert('press_releases', [
                    'release_number' => $relNo,
                    'title' => mb_substr($title, 0, 240),
                    'content' => $generated,
                    'media_paths' => $mediaJson,
                    'contact_person' => mb_substr($reporterName, 0, 140),
                    'release_date' => date('Y-m-d'),
                    'status' => 'draft',
                ]);
                AuditLogger::log('wa_press_release_generated', 'news', 'press_release', (string) $id, "Draft siaran pers dibuat via WA oleh {$reporterName}");
                return [
                    'saved' => true,
                    'id' => $id,
                    'menu_label' => 'Newsroom / Siaran Pers',
                    'path' => '/newsroom',
                    'doc_path' => '/newsroom/press-release/' . $id . '/export-doc',
                    'pdf_path' => '/newsroom/press-release/' . $id . '/export-pdf',
                ];
            }

            // activity_report -> info_reports (sitrep draft)
            \App\Controllers\InformationCenterController::ensureMediaColumn();
            $id = Database::insert('info_reports', [
                'report_type' => 'sitrep',
                'title' => mb_substr($title, 0, 240),
                'incident_date' => date('Y-m-d H:i:s'),
                'location' => 'PMI Provinsi Jawa Tengah',
                'summary' => mb_substr(strip_tags(str_replace('*', '', $brief)), 0, 480),
                'details' => $generated,
                'media_paths' => $mediaJson,
                'verification_status' => 'draft',
            ]);
            AuditLogger::log('wa_activity_report_generated', 'information_center', 'info_report', (string) $id, "Draft laporan kegiatan dibuat via WA oleh {$reporterName}");
            return [
                'saved' => true,
                'id' => $id,
                'menu_label' => 'Pusat Informasi',
                'path' => '/information-center',
                'doc_path' => '/information-center/' . $id . '/export-doc',
                'pdf_path' => '/information-center/' . $id . '/export-pdf',
            ];
        } catch (\Throwable) {
            return ['saved' => false, 'id' => null, 'menu_label' => '', 'path' => '', 'doc_path' => '', 'pdf_path' => ''];
        }
    }

    private static function extractTitle(string $brief, string $generated, string $type): string
    {
        // Try to pick a bold headline from generated output
        if (preg_match('/^\*([^*\n]{12,160})\*$/mu', $generated, $m)) {
            $cand = trim($m[1]);
            if (!preg_match('/^(SIARAN PERS|PALANG MERAH INDONESIA|DRAFT CAPTION|LAPORAN KEGIATAN)/i', $cand)) {
                return $cand;
            }
        }
        $cleanBrief = trim(preg_replace('/\s+/', ' ', $brief) ?? $brief);
        $prefix = match ($type) {
            'caption_medsos' => 'Caption Medsos: ',
            'press_release' => 'Rilis Berita: ',
            default => 'Laporan Kegiatan: ',
        };
        return $prefix . mb_strimwidth($cleanBrief, 0, 120, '...');
    }

    private static function normalizePlatform(string $raw): string
    {
        $low = mb_strtolower(trim($raw));
        return match (true) {
            in_array($low, ['fb', 'facebook'], true) => 'facebook',
            in_array($low, ['tiktok'], true) => 'tiktok',
            in_array($low, ['twitter', 'x'], true) => 'twitter',
            in_array($low, ['youtube', 'yt'], true) => 'youtube',
            default => 'instagram',
        };
    }

    private static function typeLabel(string $type): string
    {
        return match ($type) {
            'caption_medsos' => 'Caption Medsos',
            'press_release' => 'Rilis Berita / Siaran Pers',
            default => 'Laporan Kegiatan',
        };
    }

    private static function buildUsageGuide(string $type): string
    {
        return match ($type) {
            'caption_medsos' => "📱 *Cara Membuat Caption Medsos via WhatsApp*\n\n"
                . "Ketik perintah diikuti bahan singkat kegiatannya:\n"
                . "• _buatkan caption medsos kegiatan donor darah di Kantor Gubernur hari ini, terkumpul 120 kantong darah_\n"
                . "• _buatkan caption tiktok pembukaan Jumbara PMR Kab. Pemalang diikuti 1.300 peserta_\n\n"
                . "_Platform yang didukung: Instagram (default), Facebook, TikTok, X/Twitter, YouTube. Draft otomatis tersimpan di menu Media Sosial._",

            'press_release' => "📰 *Cara Membuat Rilis Berita / Siaran Pers via WhatsApp*\n\n"
                . "Ketik perintah diikuti data 5W+1H singkatnya:\n"
                . "• _buatkan rilis Wakil Ketua PMI Jateng Bpk. Edy Soesanto menghadiri pembukaan Jumbara PMR Kab. Pemalang di PTPN Moga, diikuti 1.300 peserta Wira & Madya_\n\n"
                . "_Draft Siaran Pers otomatis tersimpan di menu Berita & Siaran Pers PMI Virtual Office._",

            default => "📋 *Cara Membuat Laporan Kegiatan via WhatsApp*\n\n"
                . "Ketik perintah diikuti poin pelaksanaan kegiatannya:\n"
                . "• _buatkan laporan kegiatan Latihan Gabungan Relawan PMI di Pendopo Kebumian Kab. Kebumen tanggal 19-20 Desember 2026, peserta 150 relawan, berjalan lancar_\n\n"
                . "_Draft Laporan otomatis tersimpan di menu Pusat Informasi PMI Virtual Office._",
        };
    }
}
