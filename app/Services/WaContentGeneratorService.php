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

        // 4. Pengumuman Resmi (termasuk perintah "template pengumuman")
        if (preg_match('/^(?:template|format|contoh)\s+(?:pengumuman|pemberitahuan)$/isu', $clean)) {
            return ['type' => 'announcement', 'platform' => null, 'brief' => ''];
        }
        if (preg_match('/^(?:tolong\s+|mohon\s+|bantu\s+)?(?:buat(?:kan)?|bikin(?:kan)?|tulis(?:kan)?|susun(?:kan)?|draft)\s+(?:kan\s+)?(?:pengumuman|pemberitahuan|edaran)[\s:\-,.]*(.*)$/isu', $clean, $m)) {
            return [
                'type' => 'announcement',
                'platform' => null,
                'brief' => trim((string) ($m[1] ?? '')),
            ];
        }
        if (preg_match('/^(?:pengumuman|pemberitahuan)[\s:\-]+(.+)$/isu', $clean, $m)) {
            return [
                'type' => 'announcement',
                'platform' => null,
                'brief' => trim((string) ($m[1] ?? '')),
            ];
        }

        // 5. Undangan Kegiatan / Rapat (termasuk perintah "template undangan")
        if (preg_match('/^(?:template|format|contoh)\s+undangan(?:\s+(?:rapat|kegiatan|acara))?$/isu', $clean)) {
            return ['type' => 'invitation', 'platform' => null, 'brief' => ''];
        }
        if (preg_match('/^(?:tolong\s+|mohon\s+|bantu\s+)?(?:buat(?:kan)?|bikin(?:kan)?|tulis(?:kan)?|susun(?:kan)?|draft)\s+(?:kan\s+)?(?:undangan(?:\s+(?:rapat|kegiatan|acara|koordinasi|pertemuan))?)[\s:\-,.]*(.*)$/isu', $clean, $m)) {
            return [
                'type' => 'invitation',
                'platform' => null,
                'brief' => trim((string) ($m[1] ?? '')),
            ];
        }
        if (preg_match('/^(?:undangan(?:\s+(?:rapat|kegiatan|acara|koordinasi|pertemuan))?)[\s:\-]+(.+)$/isu', $clean, $m)) {
            return [
                'type' => 'invitation',
                'platform' => null,
                'brief' => trim((string) ($m[1] ?? '')),
            ];
        }

        return null;
    }

    public static function detectRevisionIntent(string $text): ?string
    {
        $clean = trim($text);
        if ($clean === '') {
            return null;
        }
        if (preg_match('/^(?:tolong\s+|mohon\s+|bantu\s+)?(?:revisi(?:\s+draft)?|perbaiki\s+draft|ubah\s+draft|edit\s+draft|ganti\s+draft)[\s:\-]+(.+)$/isu', $clean, $m)) {
            $inst = trim((string) ($m[1] ?? ''));
            return mb_strlen($inst) >= 3 ? $inst : null;
        }
        return null;
    }

    public static function reviseLastDraft(
        string $instruction,
        string $chatJid,
        array $settings,
        ?array $agent,
        ?array $senderEmployee,
        string $senderName
    ): array {
        $last = Database::fetch(
            "SELECT reply_text, reason, created_at
             FROM wa_messages
             WHERE chat_jid = ? AND reason LIKE 'Humas WA Generator:%'
             ORDER BY id DESC LIMIT 1",
            [$chatJid]
        );
        if (!$last) {
            return [
                'success' => true,
                'content' => "⚠️ Belum ada draft konten Humas (Caption Medsos / Rilis / Laporan Kegiatan) terbaru di chat ini yang bisa direvisi.\n\nSilakan buat draft terlebih dahulu, misalnya:\n• _buatkan caption medsos ..._\n• _buatkan rilis ..._\n• _buatkan laporan kegiatan ..._",
                'model_used' => 'Humas Content Assistant',
                'label' => 'Revisi Draft',
                'saved_id' => null,
            ];
        }

        $reason = (string) ($last['reason'] ?? '');
        $draftId = preg_match('/Draft #(\d+)/', $reason, $dm) ? (int) $dm[1] : 0;
        $type = 'activity_report';
        if (stripos($reason, 'Caption Medsos') !== false) {
            $type = 'caption_medsos';
        } elseif (stripos($reason, 'Rilis') !== false) {
            $type = 'press_release';
        } elseif (stripos($reason, 'Pengumuman') !== false) {
            $type = 'announcement';
        } elseif (stripos($reason, 'Undangan') !== false) {
            $type = 'invitation';
        }

        // Load latest saved content from DB if available, otherwise from wa_messages
        $currentText = (string) ($last['reply_text'] ?? '');
        if ($draftId > 0) {
            if ($type === 'caption_medsos') {
                $row = Database::fetch('SELECT caption FROM social_posts WHERE id = ? AND deleted_at IS NULL', [$draftId]);
                if (!empty($row['caption'])) {
                    $currentText = (string) $row['caption'];
                }
            } elseif ($type === 'press_release') {
                $row = Database::fetch('SELECT content FROM press_releases WHERE id = ? AND deleted_at IS NULL', [$draftId]);
                if (!empty($row['content'])) {
                    $currentText = (string) $row['content'];
                }
            } elseif (in_array($type, ['announcement', 'invitation'], true)) {
                $row = Database::fetch('SELECT content FROM office_memos WHERE id = ?', [$draftId]);
                if (!empty($row['content'])) {
                    $currentText = (string) $row['content'];
                }
            } else {
                $row = Database::fetch('SELECT details FROM info_reports WHERE id = ? AND deleted_at IS NULL', [$draftId]);
                if (!empty($row['details'])) {
                    $currentText = (string) $row['details'];
                }
            }
        }

        $orgName = (string) (View::loadSettings()['organization_name'] ?? 'Palang Merah Indonesia Provinsi Jawa Tengah');
        $editorName = !empty($senderEmployee['name']) ? (string) $senderEmployee['name'] : ($senderName ?: 'Tim Humas');
        $sysPrompt = "Anda adalah Editor Humas Resmi {$orgName}. "
            . "Tugas Anda adalah merevisi naskah berikut PERSIS sesuai permintaan perubahan pengguna, tanpa menghapus fakta penting lain yang tidak diminta diubah. "
            . "Gunakan format WhatsApp rapi (*tebal*, poin •/1., tanpa tabel Markdown/HTML). Langsung tulis hasil revisi lengkapnya.";

        $prompt = "=== NASKAH SEBELUMNYA ===\n{$currentText}\n\n=== PERMINTAAN PERUBAHAN / REVISI DARI {$editorName} ===\n{$instruction}\n\nTulis ulang naskah lengkap yang sudah diperbaiki:";

        $virtualAgent = [
            'id' => $agent['id'] ?? null,
            'model_id' => $agent['model_id'] ?? null,
            'temperature' => 0.3,
            'max_tokens' => max(1100, (int) ($settings['max_tokens'] ?? 900)),
            'system_prompt' => $sysPrompt,
        ];

        $aiRes = AIGatewayService::chat($prompt, $virtualAgent, [], ['action_type' => 'wa_content_revision']);
        if (empty($aiRes['success']) || empty($aiRes['content'])) {
            return [
                'success' => false,
                'content' => 'Maaf, layanan AI sedang mengalami gangguan saat merevisi draft. Silakan coba lagi.',
                'model_used' => $aiRes['model_used'] ?? 'AI Gateway',
                'label' => 'Revisi Draft',
                'saved_id' => $draftId ?: null,
            ];
        }

        $revised = trim((string) $aiRes['content']);
        $docPath = '';
        $pdfPath = '';
        $menuPath = '';
        $menuLabel = self::typeLabel($type);

        if ($draftId > 0) {
            try {
                if ($type === 'caption_medsos') {
                    Database::update('social_posts', ['caption' => $revised], 'id = ?', [$draftId]);
                    $menuPath = '/social-media';
                    $docPath = '/social-media/' . $draftId . '/export-doc';
                    $pdfPath = '/social-media/' . $draftId . '/export-pdf';
                } elseif ($type === 'press_release') {
                    Database::update('press_releases', ['content' => $revised], 'id = ?', [$draftId]);
                    $menuPath = '/newsroom';
                    $docPath = '/newsroom/press-release/' . $draftId . '/export-doc';
                    $pdfPath = '/newsroom/press-release/' . $draftId . '/export-pdf';
                } elseif (in_array($type, ['announcement', 'invitation'], true)) {
                    Database::update('office_memos', ['content' => $revised], 'id = ?', [$draftId]);
                    $menuPath = '/administration';
                } else {
                    Database::update('info_reports', ['details' => $revised], 'id = ?', [$draftId]);
                    $menuPath = '/information-center';
                    $docPath = '/information-center/' . $draftId . '/export-doc';
                    $pdfPath = '/information-center/' . $draftId . '/export-pdf';
                }
                AuditLogger::log('wa_draft_revised', 'wa_chatbot', $type, (string) $draftId, "Revisi {$menuLabel} #{$draftId} via WA oleh {$editorName}");
            } catch (\Throwable) {
            }
        }

        $footer = "\n\n---\n✅ _Revisi diterapkan & draft #{$draftId} diperbarui otomatis._";
        if ($menuPath !== '') {
            $footer .= "\n🔗 Kelola di Virtual Office: " . url($menuPath);
            if ($docPath !== '') {
                $footer .= "\n📄 Download Word: " . url($docPath) . "\n🖨️ Download PDF: " . url($pdfPath);
            }
        }

        return [
            'success' => true,
            'content' => $revised . $footer,
            'model_used' => (string) ($aiRes['model_used'] ?? 'AI Gateway'),
            'label' => $menuLabel,
            'saved_id' => $draftId ?: null,
        ];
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

        // Deterministic template rendering (0% hallucination) when user fills structured template fields for Undangan / Pengumuman
        if (in_array($type, ['invitation', 'announcement'], true)) {
            $fields = self::parseStructuredFields($brief);
            if (count($fields) >= 2) {
                $generated = $type === 'invitation'
                    ? self::renderStructuredInvitation($fields, $orgName)
                    : self::renderStructuredAnnouncement($fields, $orgName);
                $attachedPhotos = self::captureIncomingPhoto($incomingData, $type);
                $savedInfo = self::saveDraftToDatabase($type, $brief, $generated, $platform, $reporterName, $attachedPhotos);
                $footer = "\n\n---\n";
                if ($savedInfo['saved']) {
                    $footer .= "✅ _Draft tersimpan otomatis di *PMI Virtual Office* ({$savedInfo['menu_label']} #{$savedInfo['id']})_\n"
                        . "🔗 Kelola: " . url($savedInfo['path'])
                        . "\n💡 _Tip: Balas *revisi: ...* untuk mengubah, atau *share ini ke grup <nama grup>* untuk langsung meneruskan._";
                }
                return [
                    'success' => true,
                    'content' => $generated . $footer,
                    'model_used' => 'Template Resmi PMI (Akurat 100%)',
                    'label' => self::typeLabel($type),
                    'saved_id' => $savedInfo['id'],
                ];
            }
        }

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
                . "🔗 Kelola: " . url($savedInfo['path']);
            if (!empty($savedInfo['doc_path'])) {
                $footer .= "\n📄 Download Word: " . url($savedInfo['doc_path'])
                    . "\n🖨️ Download PDF: " . url($savedInfo['pdf_path']);
            }
            $footer .= "\n💡 _Tip: Balas *revisi: ...* untuk mengubah, atau *share ini ke grup <nama grup>* untuk langsung meneruskan._";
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

            'announcement' => $common
                . "TUGAS: Susun *Pengumuman Resmi* yang jelas, sopan, tegas, dan siap disebarkan ke grup WhatsApp.\n"
                . "STRUKTUR WAJIB:\n"
                . "1. Header:\n"
                . "   📢 *PENGUMUMAN*\n"
                . "   *PALANG MERAH INDONESIA PROVINSI JAWA TENGAH*\n"
                . "2. Salam pembuka: _Assalamu'alaikum Wr. Wb. / Salam Kemanusiaan,_\n"
                . "3. Isi pengumuman yang padat, mudah dibaca, disertai poin-poin penting (Tanggal/Waktu/Ketentuan jika ada).\n"
                . "4. Penutup hormat & ucapan terima kasih.\n"
                . "5. Pengirim: *{$orgName}* (atau bagian terkait jika disebutkan).\n",

            'invitation' => $common
                . "TUGAS: Susun *Undangan Rapat / Kegiatan* resmi PMI yang rapi, sopan, dan siap dikirim ke grup WhatsApp.\n"
                . "STRUKTUR WAJIB:\n"
                . "1. Header:\n"
                . "   ✉️ *UNDANGAN*\n"
                . "   *PALANG MERAH INDONESIA PROVINSI JAWA TENGAH*\n"
                . "2. Kepada Yth. Bapak/Ibu [Penerima sesuai bahan]\n"
                . "3. Salam pembuka: _Assalamu'alaikum Wr. Wb. / Salam Kemanusiaan,_\n"
                . "4. Kalimat pengantar singkat mengharap kehadiran pada:\n"
                . "   • 📅 *Hari / Tanggal:* ...\n"
                . "   • 🕒 *Waktu:* ... WIB\n"
                . "   • 📍 *Tempat:* ...\n"
                . "   • 📋 *Acara / Agenda:* ...\n"
                . "   • 👔 *Catatan / Pakaian:* (cantumkan bila disebutkan)\n"
                . "5. Kalimat penutup hormat (mengingat pentingnya acara, mohon hadir tepat waktu) & Salam Kemanusiaan.\n"
                . "6. Hormat kami, *{$orgName}*.\n",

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

            if (in_array($type, ['announcement', 'invitation'], true)) {
                $prefixNo = $type === 'invitation' ? 'UND/WA/' : 'PGM/WA/';
                $memoNo = $prefixNo . date('Ymd') . '/' . str_pad((string) random_int(1, 999), 3, '0', STR_PAD_LEFT);
                $id = Database::insert('office_memos', [
                    'memo_type' => 'nota_dinas',
                    'memo_number' => $memoNo,
                    'title' => mb_substr($title, 0, 240),
                    'content' => $generated,
                    'recipient' => 'Seluruh Unit / Grup WA PMI Jateng',
                    'status' => 'draft',
                ]);
                AuditLogger::log('wa_' . $type . '_generated', 'administration', 'office_memo', (string) $id, "Draft " . self::typeLabel($type) . " dibuat via WA oleh {$reporterName}");
                return [
                    'saved' => true,
                    'id' => $id,
                    'menu_label' => 'Administrasi / ' . self::typeLabel($type),
                    'path' => '/administration',
                    'doc_path' => '',
                    'pdf_path' => '',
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
            'announcement' => 'Pengumuman: ',
            'invitation' => 'Undangan: ',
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
            'announcement' => 'Pengumuman Resmi',
            'invitation' => 'Undangan Kegiatan / Rapat',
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
                . "_Draft Siaran Pers otomatis tersimpan di menu Newsroom PMI Virtual Office._",

            'announcement' => "📢 *Template Pengumuman Resmi PMI Jateng*\n"
                . "Salin, isi, lalu kirim kembali ke chat ini agar tersusun rapi & akurat (tidak ngawur):\n\n"
                . "buatkan pengumuman\n"
                . "Perihal: \n"
                . "Kepada: Seluruh Pengurus & Staf PMI Provinsi Jawa Tengah\n"
                . "Tanggal/Berlaku: \n"
                . "Tempat/Unit: \n"
                . "Isi: \n"
                . "Catatan: \n"
                . "Pengirim: Markas PMI Provinsi Jawa Tengah\n\n"
                . "_Setelah jadi, Anda bisa langsung ketik *revisi: ...* atau *share pengumuman ini ke grup <nama grup>*._",

            'invitation' => "✉️ *Template Undangan Rapat / Kegiatan PMI Jateng*\n"
                . "Salin, isi, lalu kirim kembali ke chat ini agar tersusun rapi & akurat (tidak ngawur):\n\n"
                . "buatkan undangan\n"
                . "Kepada: \n"
                . "Hari/Tanggal: \n"
                . "Pukul:  WIB\n"
                . "Tempat: \n"
                . "Agenda: \n"
                . "Pakaian/Catatan: \n"
                . "Pengundang: Pengurus PMI Provinsi Jawa Tengah\n\n"
                . "_Setelah jadi, Anda bisa langsung ketik *revisi: ...* atau *share undangan ini ke grup <nama grup>*._",

            default => "📋 *Cara Membuat Laporan Kegiatan via WhatsApp*\n\n"
                . "Ketik perintah diikuti poin pelaksanaan kegiatannya:\n"
                . "• _buatkan laporan kegiatan Latihan Gabungan Relawan PMI di Pendopo Kebumian Kab. Kebumen tanggal 19-20 Desember 2026, peserta 150 relawan, berjalan lancar_\n\n"
                . "_Draft Laporan otomatis tersimpan di menu Pusat Informasi PMI Virtual Office._",
        };
    }

    private static function parseStructuredFields(string $brief): array
    {
        $map = [
            'kepada' => 'kepada', 'yth' => 'kepada', 'peserta' => 'kepada', 'tujuan' => 'kepada',
            'hari/tanggal' => 'tanggal', 'hari / tanggal' => 'tanggal', 'tanggal' => 'tanggal', 'hari' => 'tanggal',
            'tanggal/berlaku' => 'tanggal', 'berlaku' => 'tanggal',
            'pukul' => 'pukul', 'waktu' => 'pukul', 'jam' => 'pukul',
            'tempat' => 'tempat', 'lokasi' => 'tempat', 'tempat/unit' => 'tempat',
            'agenda' => 'agenda', 'acara' => 'agenda', 'acara/agenda' => 'agenda', 'kegiatan' => 'agenda',
            'pakaian/catatan' => 'catatan', 'pakaian' => 'catatan', 'catatan' => 'catatan', 'keterangan' => 'catatan',
            'pengundang' => 'pengirim', 'pengirim' => 'pengirim', 'penyelenggara' => 'pengirim',
            'perihal' => 'perihal', 'judul' => 'perihal', 'hal' => 'perihal',
            'isi' => 'isi', 'uraian' => 'isi', 'pengumuman' => 'isi',
        ];
        $fields = [];
        $currentKey = null;
        foreach (preg_split('/\r?\n/', trim($brief)) ?: [] as $line) {
            if (preg_match('/^([A-Za-z\/\s]{2,24})\s*:\s*(.*)$/u', trim($line), $m)) {
                $rawK = mb_strtolower(trim(preg_replace('/\s+/', ' ', $m[1]) ?? $m[1]));
                if (isset($map[$rawK])) {
                    $currentKey = $map[$rawK];
                    $val = trim($m[2]);
                    if ($val !== '') {
                        $fields[$currentKey] = $val;
                    }
                    continue;
                }
            }
            if ($currentKey !== null && trim($line) !== '') {
                $fields[$currentKey] = trim(($fields[$currentKey] ?? '') . "\n" . trim($line));
            }
        }
        return $fields;
    }

    private static function renderStructuredInvitation(array $f, string $orgName): string
    {
        $kepada = $f['kepada'] ?? 'Bapak/Ibu Pengurus & Staf PMI Provinsi Jawa Tengah';
        $tanggal = $f['tanggal'] ?? '[Hari, Tanggal]';
        $pukul = $f['pukul'] ?? '[Jam] WIB';
        if ($pukul !== '[Jam] WIB' && stripos($pukul, 'wib') === false) {
            $pukul .= ' WIB';
        }
        $tempat = $f['tempat'] ?? '[Tempat / Lokasi]';
        $agenda = $f['agenda'] ?? '[Agenda Kegiatan / Rapat]';
        $catatan = trim((string) ($f['catatan'] ?? ''));
        $pengirim = $f['pengirim'] ?? $orgName;

        $out = "✉️ *UNDANGAN*\n"
            . "*PALANG MERAH INDONESIA PROVINSI JAWA TENGAH*\n\n"
            . "Kepada Yth.\n*{$kepada}*\ndi Tempat\n\n"
            . "_Assalamu'alaikum Wr. Wb. / Salam Kemanusiaan,_\n\n"
            . "Dengan hormat, mengharap kehadiran Bapak/Ibu/Saudara pada:\n\n"
            . "• 📅 *Hari / Tanggal:* {$tanggal}\n"
            . "• 🕒 *Pukul:* {$pukul}\n"
            . "• 📍 *Tempat:* {$tempat}\n"
            . "• 📋 *Agenda:* {$agenda}\n";
        if ($catatan !== '') {
            $out .= "• 👔 *Pakaian / Catatan:* {$catatan}\n";
        }
        $out .= "\nMengingat pentingnya acara tersebut, dimohon kehadiran Bapak/Ibu/Saudara tepat pada waktunya. Atas perhatian dan kehadirannya, kami ucapkan terima kasih.\n\n"
            . "_Wassalamu'alaikum Wr. Wb._\n"
            . "*Salam Kemanusiaan!*\n\n"
            . "Hormat kami,\n*{$pengirim}*";
        return $out;
    }

    private static function renderStructuredAnnouncement(array $f, string $orgName): string
    {
        $perihal = $f['perihal'] ?? ($f['agenda'] ?? 'Informasi Penting');
        $kepada = $f['kepada'] ?? 'Seluruh Pengurus, Staf & Relawan PMI Provinsi Jawa Tengah';
        $tanggal = trim((string) ($f['tanggal'] ?? ''));
        $tempat = trim((string) ($f['tempat'] ?? ''));
        $isi = $f['isi'] ?? ($f['agenda'] ?? '[Isi Pengumuman]');
        $catatan = trim((string) ($f['catatan'] ?? ''));
        $pengirim = $f['pengirim'] ?? $orgName;

        $out = "📢 *PENGUMUMAN*\n"
            . "*PALANG MERAH INDONESIA PROVINSI JAWA TENGAH*\n\n"
            . "*Perihal:* {$perihal}\n"
            . "*Kepada:* {$kepada}\n\n"
            . "_Assalamu'alaikum Wr. Wb. / Salam Kemanusiaan,_\n\n"
            . "Diberitahukan dengan hormat kepada {$kepada} hal-hal sebagai berikut:\n\n"
            . "{$isi}\n";
        if ($tanggal !== '' || $tempat !== '' || $catatan !== '') {
            $out .= "\n";
            if ($tanggal !== '') {
                $out .= "• 📅 *Tanggal / Berlaku:* {$tanggal}\n";
            }
            if ($tempat !== '') {
                $out .= "• 📍 *Tempat / Unit:* {$tempat}\n";
            }
            if ($catatan !== '') {
                $out .= "• 📌 *Catatan:* {$catatan}\n";
            }
        }
        $out .= "\nDemikian pengumuman ini kami sampaikan untuk menjadi perhatian dan dilaksanakan sebagaimana mestinya. Atas perhatian dan kerja samanya, kami ucapkan terima kasih.\n\n"
            . "_Wassalamu'alaikum Wr. Wb._\n"
            . "*Salam Kemanusiaan!*\n\n"
            . "*{$pengirim}*";
        return $out;
    }
}
