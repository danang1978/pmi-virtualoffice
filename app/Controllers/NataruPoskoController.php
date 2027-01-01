<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\Captcha;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;

final class NataruPoskoController
{
    public static function ensureTableExists(): void
    {
        try {
            Database::fetchColumn('SELECT 1 FROM nataru_posko LIMIT 1');
        } catch (\Throwable) {
            Database::connect()->exec(
                "CREATE TABLE IF NOT EXISTS nataru_posko (
                    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    pmi_cabang VARCHAR(150) NOT NULL,
                    nama_posko VARCHAR(200) NOT NULL,
                    lokasi TEXT NOT NULL,
                    koordinat VARCHAR(120) NULL,
                    tanggal_mulai DATE NOT NULL,
                    tanggal_selesai DATE NOT NULL,
                    jam_operasional VARCHAR(80) NOT NULL DEFAULT '24 Jam',
                    jenis_posko ENUM('mandiri','gabung') NOT NULL DEFAULT 'mandiri',
                    instansi_gabung VARCHAR(255) NULL,
                    sdm_total INT NOT NULL DEFAULT 0,
                    sdm_rincian VARCHAR(255) NULL,
                    sarpras_ambulan INT NOT NULL DEFAULT 0,
                    sarpras_motor INT NOT NULL DEFAULT 0,
                    sarpras_tenda INT NOT NULL DEFAULT 0,
                    sarpras_lainnya TEXT NULL,
                    pic_nama VARCHAR(150) NULL,
                    pic_hp VARCHAR(40) NULL,
                    keterangan TEXT NULL,
                    status ENUM('aktif','rencana','selesai') NOT NULL DEFAULT 'aktif',
                    created_by BIGINT UNSIGNED NULL,
                    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    INDEX idx_np_cabang (pmi_cabang),
                    INDEX idx_np_dates (tanggal_mulai, tanggal_selesai)
                ) ENGINE=InnoDB"
            );
        }
        try {
            $col = Database::fetch("SHOW COLUMNS FROM nataru_posko LIKE 'foto_depan'");
            if (!$col) {
                Database::connect()->exec('ALTER TABLE nataru_posko ADD COLUMN foto_depan VARCHAR(255) NULL AFTER keterangan');
            }
            $colShift = Database::fetch("SHOW COLUMNS FROM nataru_posko LIKE 'shift_info'");
            if (!$colShift) {
                Database::connect()->exec('ALTER TABLE nataru_posko ADD COLUMN shift_info VARCHAR(150) NULL AFTER jam_operasional');
            }
        } catch (\Throwable) {
        }
        try {
            Database::fetchColumn('SELECT 1 FROM nataru_posko_updates LIMIT 1');
        } catch (\Throwable) {
            Database::connect()->exec(
                "CREATE TABLE IF NOT EXISTS nataru_posko_updates (
                    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    posko_id BIGINT UNSIGNED NOT NULL,
                    report_date DATE NOT NULL,
                    shift_label VARCHAR(60) NOT NULL DEFAULT 'Harian (24 Jam)',
                    petugas_nama VARCHAR(150) NULL,
                    petugas_hp VARCHAR(40) NULL,
                    layanan_pp INT NOT NULL DEFAULT 0,
                    layanan_rujukan INT NOT NULL DEFAULT 0,
                    layanan_tensi INT NOT NULL DEFAULT 0,
                    layanan_istirahat INT NOT NULL DEFAULT 0,
                    layanan_lainnya INT NOT NULL DEFAULT 0,
                    total_penerima_manfaat INT NOT NULL DEFAULT 0,
                    ringkasan_kegiatan TEXT NOT NULL,
                    kendala TEXT NULL,
                    photos_json TEXT NULL,
                    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_npu_posko_date (posko_id, report_date),
                    INDEX idx_npu_date (report_date)
                ) ENGINE=InnoDB"
            );
        }
    }

    /** @return string[] */
    public static function getPmiCabangList(): array
    {
        return [
            'PMI Provinsi Jawa Tengah',
            'PMI Kab. Banjarnegara', 'PMI Kab. Banyumas', 'PMI Kab. Batang', 'PMI Kab. Blora',
            'PMI Kab. Boyolali', 'PMI Kab. Brebes', 'PMI Kab. Cilacap', 'PMI Kab. Demak',
            'PMI Kab. Grobogan', 'PMI Kab. Jepara', 'PMI Kab. Karanganyar', 'PMI Kab. Kebumen',
            'PMI Kab. Kendal', 'PMI Kab. Klaten', 'PMI Kab. Kudus', 'PMI Kab. Magelang',
            'PMI Kab. Pati', 'PMI Kab. Pekalongan', 'PMI Kab. Pemalang', 'PMI Kab. Purbalingga',
            'PMI Kab. Purworejo', 'PMI Kab. Rembang', 'PMI Kab. Semarang', 'PMI Kab. Sragen',
            'PMI Kab. Sukoharjo', 'PMI Kab. Tegal', 'PMI Kab. Temanggung', 'PMI Kab. Wonogiri',
            'PMI Kab. Wonosobo',
            'PMI Kota Magelang', 'PMI Kota Pekalongan', 'PMI Kota Salatiga',
            'PMI Kota Semarang', 'PMI Kota Surakarta', 'PMI Kota Tegal',
        ];
    }

    public static function getWaConfig(): array
    {
        $autoNew = (int) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'nataru_auto_notif_new' LIMIT 1") ?: 0);
        $groupsRaw = (string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'nataru_wa_group_jids' LIMIT 1") ?: '[]');
        $groups = json_decode($groupsRaw, true);
        if (!is_array($groups)) {
            $groups = [];
        }
        $phones = trim((string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'nataru_wa_phones' LIMIT 1") ?: ''));

        $picEnabled = (int) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'nataru_pic_reminder_enabled' LIMIT 1") ?: 0);
        $picTime = trim((string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'nataru_pic_reminder_time' LIMIT 1") ?: '15:00'));
        if (!preg_match('/^\d{2}:\d{2}$/', $picTime)) {
            $picTime = '15:00';
        }
        $rawOnlyUnrep = Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'nataru_pic_only_unreported' LIMIT 1");
        $picOnlyUnreported = ($rawOnlyUnrep === false || $rawOnlyUnrep === null || $rawOnlyUnrep === '') ? 1 : (int) $rawOnlyUnrep;

        $rawCc = Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'nataru_pic_cc_phones' LIMIT 1");
        $picCcPhones = ($rawCc === false || $rawCc === null) ? '0818296667' : trim((string) $rawCc);
        $picLastSent = (string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'nataru_pic_reminder_last_sent' LIMIT 1") ?: '');

        return [
            'auto_notif_new' => $autoNew === 1,
            'group_jids' => array_values(array_unique(array_filter(array_map('trim', $groups)))),
            'phones_raw' => $phones,
            'pic_reminder_enabled' => $picEnabled === 1,
            'pic_reminder_time' => $picTime,
            'pic_only_unreported' => $picOnlyUnreported === 1,
            'pic_cc_phones' => $picCcPhones,
            'pic_last_sent_date' => $picLastSent,
        ];
    }

    public function index(Request $request): void
    {
        self::ensureTableExists();
        $rows = Database::fetchAll('SELECT * FROM nataru_posko ORDER BY pmi_cabang ASC, id DESC');

        $stats = [
            'total_posko' => count($rows),
            'mandiri' => 0,
            'gabung' => 0,
            'total_sdm' => 0,
            'total_ambulan' => 0,
            'total_motor' => 0,
            'total_tenda' => 0,
        ];
        foreach ($rows as $r) {
            if (($r['jenis_posko'] ?? 'mandiri') === 'gabung') {
                $stats['gabung']++;
            } else {
                $stats['mandiri']++;
            }
            $stats['total_sdm'] += (int) ($r['sdm_total'] ?? 0);
            $stats['total_ambulan'] += (int) ($r['sarpras_ambulan'] ?? 0);
            $stats['total_motor'] += (int) ($r['sarpras_motor'] ?? 0);
            $stats['total_tenda'] += (int) ($r['sarpras_tenda'] ?? 0);
        }

        $updates = Database::fetchAll(
            'SELECT u.*, p.pmi_cabang, p.nama_posko, p.lokasi
             FROM nataru_posko_updates u
             JOIN nataru_posko p ON p.id = u.posko_id
             ORDER BY u.report_date DESC, u.id DESC LIMIT 60'
        );

        $todayStr = date('Y-m-d');
        $updateStats = [
            'total_updates' => count($updates),
            'today_updates' => 0,
            'total_beneficiaries' => 0,
            'today_beneficiaries' => 0,
            'total_pp' => 0,
            'total_rujukan' => 0,
        ];
        foreach ($updates as $u) {
            $ben = (int) ($u['total_penerima_manfaat'] ?? 0);
            $updateStats['total_beneficiaries'] += $ben;
            $updateStats['total_pp'] += (int) ($u['layanan_pp'] ?? 0);
            $updateStats['total_rujukan'] += (int) ($u['layanan_rujukan'] ?? 0);
            if (($u['report_date'] ?? '') === $todayStr) {
                $updateStats['today_updates']++;
                $updateStats['today_beneficiaries'] += $ben;
            }
        }

        View::render('InformationCenter/posko_nataru', [
            'pageTitle' => 'Pendataan Posko Natal & Tahun Baru (Nataru)',
            'activeMenu' => 'posko-nataru',
            'breadcrumbs' => [
                ['label' => 'Communication & Media', 'url' => url('/information-center')],
                ['label' => 'Posko Nataru', 'url' => url('/posko-nataru')],
            ],
            'rows' => $rows,
            'stats' => $stats,
            'updates' => $updates,
            'updateStats' => $updateStats,
            'cabangList' => self::getPmiCabangList(),
            'waConfig' => self::getWaConfig(),
            'waGroups' => WhatsAppBotController::getKnownGroups(),
        ]);
    }

    public function store(Request $request): void
    {
        self::ensureTableExists();
        $data = $this->extractPayload($request->body);
        if ($data['nama_posko'] === '' || $data['lokasi'] === '') {
            flash('error', 'Nama Posko dan Lokasi wajib diisi.');
            Response::redirect('/posko-nataru');
        }
        $data['created_by'] = Auth::id();
        $frontPhoto = $this->uploadSingleFrontPhoto($request->files);
        if ($frontPhoto !== null) {
            $data['foto_depan'] = $frontPhoto;
        }
        $id = Database::insert('nataru_posko', $data);

        AuditLogger::log('nataru_posko_created', 'information_center', 'nataru_posko', (string) $id, "Pendataan Posko Nataru: {$data['nama_posko']} ({$data['pmi_cabang']})");
        try {
            $this->maybeNotifyNewPosko($id);
        } catch (\Throwable) {
        }
        flash('success', "Data Posko Nataru \"{$data['nama_posko']}\" berhasil disimpan.");
        Response::redirect('/posko-nataru');
    }

    public function update(Request $request): void
    {
        self::ensureTableExists();
        $id = (int) $request->param('id');
        $exists = Database::fetch('SELECT id FROM nataru_posko WHERE id = ?', [$id]);
        if (!$exists) {
            flash('error', 'Data posko tidak ditemukan.');
            Response::redirect('/posko-nataru');
        }
        $data = $this->extractPayload($request->body);
        if ($data['nama_posko'] === '' || $data['lokasi'] === '') {
            flash('error', 'Nama Posko dan Lokasi wajib diisi.');
            Response::redirect('/posko-nataru');
        }
        $frontPhoto = $this->uploadSingleFrontPhoto($request->files);
        if ($frontPhoto !== null) {
            $data['foto_depan'] = $frontPhoto;
        }
        Database::update('nataru_posko', $data, 'id = ?', [$id]);
        AuditLogger::log('nataru_posko_updated', 'information_center', 'nataru_posko', (string) $id, "Update Posko Nataru: {$data['nama_posko']}");
        flash('success', "Data Posko \"{$data['nama_posko']}\" berhasil diperbarui.");
        Response::redirect('/posko-nataru');
    }

    public function delete(Request $request): void
    {
        self::ensureTableExists();
        $id = (int) $request->param('id');
        Database::execute('DELETE FROM nataru_posko WHERE id = ?', [$id]);
        AuditLogger::log('nataru_posko_deleted', 'information_center', 'nataru_posko', (string) $id, "Hapus data Posko Nataru #{$id}");
        flash('success', 'Data posko berhasil dihapus.');
        Response::redirect('/posko-nataru');
    }

    public function saveWaConfig(Request $request): void
    {
        $b = $request->body;
        $autoNew = isset($b['nataru_auto_notif_new']) ? '1' : '0';
        $phones = trim((string) ($b['nataru_wa_phones'] ?? ''));

        $selectedJids = array_values(array_filter(array_map('trim', (array) ($b['nataru_wa_group_jids'] ?? []))));
        $manualJids = preg_split('/[\r\n,;]+/', trim((string) ($b['nataru_wa_group_jids_manual'] ?? ''))) ?: [];
        foreach ($manualJids as $mj) {
            $mj = trim($mj);
            if ($mj !== '') {
                $selectedJids[] = $mj;
            }
        }
        $selectedJids = array_values(array_unique($selectedJids));

        self::upsertSetting('nataru_auto_notif_new', $autoNew);
        self::upsertSetting('nataru_wa_group_jids', json_encode($selectedJids));
        self::upsertSetting('nataru_wa_phones', $phones);

        $picEnabled = isset($b['nataru_pic_reminder_enabled']) ? '1' : '0';
        $picTime = trim((string) ($b['nataru_pic_reminder_time'] ?? '15:00'));
        if (!preg_match('/^\d{2}:\d{2}$/', $picTime)) {
            $picTime = '15:00';
        }
        $picOnlyUnrep = isset($b['nataru_pic_only_unreported']) ? '1' : '0';
        $picCcPhones = trim((string) ($b['nataru_pic_cc_phones'] ?? '0818296667'));
        if ($picCcPhones === '') {
            $picCcPhones = '0818296667';
        }

        self::upsertSetting('nataru_pic_reminder_enabled', $picEnabled);
        self::upsertSetting('nataru_pic_reminder_time', $picTime);
        self::upsertSetting('nataru_pic_only_unreported', $picOnlyUnrep);
        self::upsertSetting('nataru_pic_cc_phones', $picCcPhones);

        AuditLogger::log('nataru_wa_config_updated', 'information_center', 'settings', 'nataru_posko', 'Pengaturan WA Rekap & Pengingat PIC Posko Nataru diperbarui');
        flash('success', 'Pengaturan WA Rekap & Pengingat PIC Posko Nataru berhasil disimpan.');
        Response::redirect('/posko-nataru');
    }

    public function remindAllPics(Request $request): void
    {
        $res = self::sendScheduledPicReminders(true, null);
        flash($res['success'] ? 'success' : 'error', $res['message']);
        Response::redirect('/posko-nataru');
    }

    public function remindSinglePic(Request $request): void
    {
        $id = (int) $request->param('id');
        $res = self::sendScheduledPicReminders(true, $id);
        flash($res['success'] ? 'success' : 'error', $res['message']);
        Response::redirect('/posko-nataru');
    }

    public static function composePicReminderMessage(string $picName, string $cabang, array $picPoskos, int $cabangTotalPosko, array $reportedTodayMap): string
    {
        $baseUrl = rtrim((string) \App\Core\Env::get('APP_URL', ''), '/');
        if ($baseUrl === '' || !str_starts_with($baseUrl, 'http')) {
            $baseUrl = 'https://virtualoffice.pmi-jateng.or.id';
        }
        $todayId = format_date_id(date('Y-m-d'));
        $waPmi = self::getPmiWaContact();
        $picLabel = $picName !== '' ? $picName : 'PIC Posko';
        $generalUpdateLink = $baseUrl . '/form/posko-nataru/update';

        $lines = [];
        foreach ($picPoskos as $i => $r) {
            $pid = (int) $r['id'];
            $tglRange = format_date_id((string) $r['tanggal_mulai']) . ' s/d ' . format_date_id((string) $r['tanggal_selesai']);
            $shiftTxt = !empty($r['shift_info']) ? " | Shift: {$r['shift_info']}" : '';
            $jenisTxt = ($r['jenis_posko'] ?? 'mandiri') === 'gabung'
                ? 'Gabung' . (!empty($r['instansi_gabung']) ? " ({$r['instansi_gabung']})" : '')
                : 'Mandiri PMI';
            $sarpras = "{$r['sarpras_ambulan']} Ambulan, {$r['sarpras_motor']} Motor, {$r['sarpras_tenda']} Tenda";
            $statusHariIni = isset($reportedTodayMap[$pid]) ? '✅ Sudah update hari ini' : '⚠️ *Belum update layanan hari ini*';
            $updLink = $baseUrl . '/form/posko-nataru/update?posko_id=' . $pid;

            $lines[] = ($i + 1) . ". *{$r['nama_posko']}*\n"
                . "   📍 *Lokasi:* {$r['lokasi']}\n"
                . "   📅 *Operasional:* {$tglRange} ({$r['jam_operasional']}{$shiftTxt})\n"
                . "   🏕️ *Sifat:* {$jenisTxt} | 👥 *SDM:* {$r['sdm_total']} personil\n"
                . "   🚑 *Sarpras:* {$sarpras}\n"
                . "   📋 *Status Laporan ({$todayId}):* {$statusHariIni}\n"
                . "   🔗 *Link Form Update Layanan:* {$updLink}";
        }

        return "📢 *PENGINGAT UPDATE LAYANAN POSKO NATARU — PMI JATENG*\n\n"
            . "Yth. Bapak/Ibu *{$picLabel}* ({$cabang}),\n"
            . "Mohon untuk melakukan *update laporan harian layanan posko* (Pertolongan Pertama, Rujukan Ambulan, Cek Tensi, Istirahat, dan Foto Kegiatan) untuk hari ini (*{$todayId}*).\n\n"
            . "Saat ini *{$cabang}* tercatat memiliki *{$cabangTotalPosko} Posko Nataru* aktif (Anda menjadi PIC untuk *" . count($picPoskos) . " posko*):\n\n"
            . implode("\n\n", $lines) . "\n\n"
            . "📝 *Link Form Update Layanan Harian:* {$generalUpdateLink}\n"
            . "💡 _Silakan klik link per posko di atas agar posko langsung terpilih otomatis pada form update._\n\n"
            . "💬 *Chat Posko PMI Jateng:* {$waPmi['wa_nataru_link']} ({$waPmi['display']})";
    }

    public static function sendScheduledPicReminders(bool $force = false, ?int $onlyPoskoId = null): array
    {
        self::ensureTableExists();
        $cfg = self::getWaConfig();

        if (!$force && $onlyPoskoId === null) {
            if (!$cfg['pic_reminder_enabled']) {
                return ['success' => false, 'sent' => 0, 'cc_sent' => 0, 'message' => 'Pengingat otomatis PIC Posko Nataru sedang nonaktif.'];
            }
            $today = date('Y-m-d');
            if ($cfg['pic_last_sent_date'] === $today) {
                return ['success' => true, 'sent' => 0, 'cc_sent' => 0, 'message' => 'Pengingat PIC Posko Nataru hari ini sudah terkirim.'];
            }
            if (date('H:i') < $cfg['pic_reminder_time']) {
                return ['success' => true, 'sent' => 0, 'cc_sent' => 0, 'message' => "Menunggu jadwal pengingat PIC ({$cfg['pic_reminder_time']} WIB)."];
            }
        }

        $allActive = Database::fetchAll("SELECT * FROM nataru_posko WHERE status != 'selesai' ORDER BY pmi_cabang ASC, id ASC");
        if (empty($allActive)) {
            return ['success' => false, 'sent' => 0, 'cc_sent' => 0, 'message' => 'Belum ada data Posko Nataru yang aktif.'];
        }

        $cabangCounts = [];
        $targetRows = [];
        foreach ($allActive as $r) {
            $cab = (string) ($r['pmi_cabang'] ?: 'PMI Provinsi Jawa Tengah');
            $cabangCounts[$cab] = ($cabangCounts[$cab] ?? 0) + 1;
            if ($onlyPoskoId === null || (int) $r['id'] === $onlyPoskoId) {
                $targetRows[] = $r;
            }
        }

        if ($onlyPoskoId !== null && empty($targetRows)) {
            return ['success' => false, 'sent' => 0, 'cc_sent' => 0, 'message' => 'Data posko tidak ditemukan atau sudah berstatus selesai.'];
        }

        $reportedTodayMap = [];
        $repRows = Database::fetchAll('SELECT DISTINCT posko_id FROM nataru_posko_updates WHERE report_date = CURDATE()');
        foreach ($repRows as $rr) {
            $reportedTodayMap[(int) $rr['posko_id']] = true;
        }

        // Group target poskos by normalized PIC phone
        $byPhone = [];
        foreach ($targetRows as $r) {
            $norm = EmployeesController::normalizeWaPhone(trim((string) ($r['pic_hp'] ?? '')));
            if (!$norm) {
                continue;
            }
            if (!isset($byPhone[$norm])) {
                $byPhone[$norm] = [
                    'pic_name' => trim((string) ($r['pic_nama'] ?? '')),
                    'cabang' => (string) ($r['pmi_cabang'] ?: 'PMI Provinsi Jawa Tengah'),
                    'poskos' => [],
                ];
            }
            $byPhone[$norm]['poskos'][] = $r;
        }

        if (empty($byPhone)) {
            return [
                'success' => false,
                'sent' => 0,
                'cc_sent' => 0,
                'message' => $onlyPoskoId !== null
                    ? 'Nomor HP PIC posko ini belum diisi atau tidak valid.'
                    : 'Belum ada posko yang memiliki Nomor HP PIC yang valid.',
            ];
        }

        $waSettings = Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: [];
        $sent = 0;
        $skippedReported = 0;
        $sentPicPhones = [];
        $ccSummaryLines = [];
        $lastSingleMsg = '';
        $lastSinglePic = '';

        foreach ($byPhone as $normPhone => $grp) {
            $normPhone = (string) $normPhone;
            $picPoskos = $grp['poskos'];
            if ($onlyPoskoId === null && (!$force || $cfg['pic_only_unreported'])) {
                $allDone = true;
                foreach ($picPoskos as $pp) {
                    if (!isset($reportedTodayMap[(int) $pp['id']])) {
                        $allDone = false;
                        break;
                    }
                }
                if ($allDone) {
                    $skippedReported++;
                    continue;
                }
            }

            $cab = $grp['cabang'];
            $cabTotal = (int) ($cabangCounts[$cab] ?? count($picPoskos));
            $msg = self::composePicReminderMessage($grp['pic_name'], $cab, $picPoskos, $cabTotal, $reportedTodayMap);

            $res = WhatsAppBotController::sendWagwStatic($waSettings, $normPhone, $msg);
            if ($res['success']) {
                $sent++;
                $sentPicPhones[$normPhone] = true;
            }

            Database::insert('wa_messages', [
                'chat_type' => 'private',
                'chat_jid' => $normPhone,
                'sender_name' => 'Pengingat PIC Posko Nataru',
                'incoming_text' => '[Reminder PIC ' . $cab . ' (' . count($picPoskos) . ' posko)]',
                'reply_text' => $msg,
                'model_used' => 'Posko Nataru PIC Reminder',
                'status' => $res['success'] ? 'outbound_manual' : 'error',
                'reason' => $res['success'] ? 'Pengingat update layanan PIC terkirim' : ($res['error'] ?? 'Gagal'),
            ]);

            $lastSingleMsg = $msg;
            $lastSinglePic = ($grp['pic_name'] ?: 'PIC') . " ({$normPhone})";

            $baseUrl = rtrim((string) \App\Core\Env::get('APP_URL', ''), '/');
            if ($baseUrl === '' || !str_starts_with($baseUrl, 'http')) {
                $baseUrl = 'https://virtualoffice.pmi-jateng.or.id';
            }
            $poskoDetailLines = array_map(
                fn($x) => "   - {$x['nama_posko']}: {$baseUrl}/form/posko-nataru/update?posko_id=" . (int) $x['id'],
                $picPoskos
            );
            $stIcon = $res['success'] ? '✅ Terkirim' : '❌ Gagal';
            $ccSummaryLines[] = "• *{$grp['pic_name']}* ({$normPhone}) — {$cab} (Total {$cabTotal} posko cabang)\n"
                . "  Posko PIC (" . count($picPoskos) . ") | Status: {$stIcon}\n"
                . implode("\n", $poskoDetailLines);
        }

        if ($sent === 0 && $skippedReported > 0 && empty($ccSummaryLines)) {
            return ['success' => true, 'sent' => 0, 'cc_sent' => 0, 'message' => 'Seluruh PIC Posko sudah mengirim update laporan layanan hari ini.'];
        }

        // Send Tembusan (CC) to configured CC phones (default 0818296667)
        $ccSent = 0;
        $rawCcList = preg_split('/[\r\n,;]+/', (string) ($cfg['pic_cc_phones'] ?? '')) ?: [];
        $ccTargets = [];
        foreach ($rawCcList as $cp) {
            $cn = EmployeesController::normalizeWaPhone(trim($cp));
            if ($cn && ($onlyPoskoId === null || !isset($sentPicPhones[$cn]))) {
                $ccTargets[$cn] = true;
            }
        }

        if (!empty($ccTargets) && !empty($ccSummaryLines)) {
            $todayId = format_date_id(date('Y-m-d'));
            $baseUrl = rtrim((string) \App\Core\Env::get('APP_URL', ''), '/');
            if ($baseUrl === '' || !str_starts_with($baseUrl, 'http')) {
                $baseUrl = 'https://virtualoffice.pmi-jateng.or.id';
            }
            if ($onlyPoskoId !== null && $lastSingleMsg !== '') {
                $ccMsg = "📋 *[TEMBUSAN PENGINGAT UPDATE LAYANAN PIC POSKO NATARU]*\n"
                    . "👤 *Tujuan PIC:* {$lastSinglePic}\n\n"
                    . $lastSingleMsg;
            } else {
                $ccMsg = "📋 *TEMBUSAN (CC) — PENGINGAT UPDATE LAYANAN PIC POSKO NATARU*\n"
                    . "📅 _{$todayId} • Pukul " . date('H:i') . " WIB_\n"
                    . "📤 Terkirim ke *{$sent} PIC* untuk melakukan update layanan harian posko:\n\n"
                    . implode("\n\n", $ccSummaryLines) . "\n\n"
                    . "📝 *Form Update Layanan Harian:* {$baseUrl}/form/posko-nataru/update";
            }

            foreach (array_keys($ccTargets) as $ccPhone) {
                $ccPhone = (string) $ccPhone;
                $ccRes = WhatsAppBotController::sendWagwStatic($waSettings, $ccPhone, $ccMsg);
                if ($ccRes['success']) {
                    $ccSent++;
                }
                Database::insert('wa_messages', [
                    'chat_type' => 'private',
                    'chat_jid' => $ccPhone,
                    'sender_name' => 'Tembusan Pengingat PIC Nataru',
                    'incoming_text' => '[Tembusan Reminder PIC ' . date('Y-m-d') . ']',
                    'reply_text' => $ccMsg,
                    'model_used' => 'Posko Nataru PIC CC',
                    'status' => $ccRes['success'] ? 'outbound_manual' : 'error',
                    'reason' => $ccRes['success'] ? 'Tembusan pengingat PIC terkirim' : ($ccRes['error'] ?? 'Gagal'),
                ]);
            }
        }

        if (!$force && $onlyPoskoId === null && $sent > 0) {
            self::upsertSetting('nataru_pic_reminder_last_sent', date('Y-m-d'));
        }

        if ($sent > 0) {
            AuditLogger::log('nataru_pic_reminder_sent', 'information_center', 'nataru_posko', date('Y-m-d'), "Pengingat update PIC Posko Nataru dikirim ke {$sent} PIC (Tembusan: {$ccSent})");
            return ['success' => true, 'sent' => $sent, 'cc_sent' => $ccSent, 'message' => "Pengingat update layanan berhasil dikirim ke {$sent} PIC (Tembusan CC: {$ccSent} nomor)!"];
        }

        return ['success' => false, 'sent' => 0, 'cc_sent' => $ccSent, 'message' => 'Gagal mengirim pengingat ke PIC Posko. Cek koneksi WAGW.'];
    }

    public function sendRecapWa(Request $request): void
    {
        self::ensureTableExists();
        $cfg = self::getWaConfig();
        $targets = self::resolveTargets($cfg);
        if (empty($targets)) {
            flash('error', 'Pilih minimal 1 Grup WA atau Nomor WA tujuan terlebih dahulu lalu klik Simpan.');
            Response::redirect('/posko-nataru');
        }

        $msg = self::composeRecapMessage();
        $waSettings = Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: [];
        $sent = 0;
        $errors = [];
        foreach ($targets as $target => $cType) {
            $target = (string) $target;
            $res = WhatsAppBotController::sendWagwStatic($waSettings, $target, $msg);
            if ($res['success']) {
                $sent++;
            } else {
                $errors[] = "{$target}: " . ($res['error'] ?? 'Gagal');
            }
            Database::insert('wa_messages', [
                'chat_type' => $cType,
                'chat_jid' => $target,
                'sender_name' => 'Rekap Posko Nataru PMI Jateng',
                'incoming_text' => '[Rekap Posko Nataru ' . date('Y-m-d') . ']',
                'reply_text' => $msg,
                'model_used' => 'Posko Nataru Recap',
                'status' => $res['success'] ? 'outbound_manual' : 'error',
                'reason' => $res['success'] ? 'Rekap Posko Nataru terkirim' : ($res['error'] ?? 'Gagal'),
            ]);
        }

        if ($sent > 0) {
            AuditLogger::log('nataru_recap_sent', 'information_center', 'nataru_posko', date('Y-m-d'), "Rekap Posko Nataru dikirim ke {$sent} tujuan WA");
            flash('success', "Rekap Data Posko Natal & Tahun Baru berhasil dikirim ke {$sent} tujuan WA!");
        } else {
            flash('error', 'Gagal mengirim rekap ke WA: ' . implode('; ', $errors));
        }
        Response::redirect('/posko-nataru');
    }

    public function exportCsv(Request $request): void
    {
        self::ensureTableExists();
        $rows = Database::fetchAll('SELECT * FROM nataru_posko ORDER BY pmi_cabang ASC, id DESC');
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="rekap_posko_nataru_' . date('Ymd_His') . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, [
            'No', 'PMI Cabang', 'Nama Posko', 'Lokasi', 'Koordinat', 'Link Google Maps', 'Tanggal Mulai', 'Tanggal Selesai',
            'Jam Operasional', 'Shift', 'Jenis Posko', 'Instansi Gabung', 'Total SDM', 'Rincian SDM',
            'Ambulan', 'Motor Respon', 'Tenda', 'Sarpras Lainnya', 'PIC / Koordinator', 'No HP PIC', 'Status', 'Keterangan',
        ]);
        foreach ($rows as $i => $r) {
            fputcsv($out, [
                $i + 1, $r['pmi_cabang'], $r['nama_posko'], $r['lokasi'], $r['koordinat'], self::mapsUrl($r['koordinat'] ?? null),
                $r['tanggal_mulai'], $r['tanggal_selesai'],
                $r['jam_operasional'], $r['shift_info'] ?? '', strtoupper((string) $r['jenis_posko']), $r['instansi_gabung'],
                $r['sdm_total'], $r['sdm_rincian'], $r['sarpras_ambulan'], $r['sarpras_motor'],
                $r['sarpras_tenda'], $r['sarpras_lainnya'], $r['pic_nama'], $r['pic_hp'], $r['status'], $r['keterangan'],
            ]);
        }
        fclose($out);
        exit;
    }

    /**
     * Interactive Infographic & Print-Ready PDF / PNG Export — GET /posko-nataru/infografis
     */
    public function infografis(Request $request): void
    {
        self::ensureTableExists();
        $cabangFilter = trim((string) $request->input('cabang', ''));

        $poskoSql = 'SELECT * FROM nataru_posko';
        $poskoParams = [];
        if ($cabangFilter !== '') {
            $poskoSql .= ' WHERE pmi_cabang = ?';
            $poskoParams[] = $cabangFilter;
        }
        $poskoSql .= ' ORDER BY pmi_cabang ASC, id ASC';
        $rows = Database::fetchAll($poskoSql, $poskoParams);

        $updSql = 'SELECT u.*, p.pmi_cabang, p.nama_posko
                   FROM nataru_posko_updates u
                   JOIN nataru_posko p ON p.id = u.posko_id';
        $updParams = [];
        if ($cabangFilter !== '') {
            $updSql .= ' WHERE p.pmi_cabang = ?';
            $updParams[] = $cabangFilter;
        }
        $updSql .= ' ORDER BY u.report_date DESC, u.id DESC';
        $updates = Database::fetchAll($updSql, $updParams);

        $stats = [
            'total_posko' => count($rows),
            'mandiri' => 0,
            'gabung' => 0,
            'total_sdm' => 0,
            'total_ambulan' => 0,
            'total_motor' => 0,
            'total_tenda' => 0,
            'total_beneficiaries' => 0,
            'layanan_pp' => 0,
            'layanan_rujukan' => 0,
            'layanan_tensi' => 0,
            'layanan_istirahat' => 0,
            'layanan_lainnya' => 0,
            'total_updates' => count($updates),
            'total_photos' => 0,
        ];

        $byCabang = [];
        $mapPoints = [];
        $gallery = [];

        foreach ($rows as $r) {
            if (($r['jenis_posko'] ?? 'mandiri') === 'gabung') {
                $stats['gabung']++;
            } else {
                $stats['mandiri']++;
            }
            $sdm = (int) ($r['sdm_total'] ?? 0);
            $amb = (int) ($r['sarpras_ambulan'] ?? 0);
            $stats['total_sdm'] += $sdm;
            $stats['total_ambulan'] += $amb;
            $stats['total_motor'] += (int) ($r['sarpras_motor'] ?? 0);
            $stats['total_tenda'] += (int) ($r['sarpras_tenda'] ?? 0);

            $cab = (string) ($r['pmi_cabang'] ?: 'Lainnya');
            if (!isset($byCabang[$cab])) {
                $byCabang[$cab] = ['posko' => 0, 'sdm' => 0, 'ambulan' => 0];
            }
            $byCabang[$cab]['posko']++;
            $byCabang[$cab]['sdm'] += $sdm;
            $byCabang[$cab]['ambulan'] += $amb;

            // Extract lat, lng if present for Leaflet map
            $k = trim((string) ($r['koordinat'] ?? ''));
            if (preg_match('/(-?\d{1,2}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)/', $k, $m)) {
                $mapPoints[] = [
                    'lat' => (float) $m[1],
                    'lng' => (float) $m[2],
                    'name' => (string) $r['nama_posko'],
                    'cabang' => $cab,
                    'lokasi' => (string) $r['lokasi'],
                    'jenis' => ($r['jenis_posko'] === 'gabung') ? 'Gabung' : 'Mandiri PMI',
                    'sdm' => $sdm,
                    'ambulan' => $amb,
                    'maps_url' => self::mapsUrl($k),
                ];
            }

            if (!empty($r['foto_depan'])) {
                $stats['total_photos']++;
                $gallery[] = [
                    'url' => url('/' . ltrim((string) $r['foto_depan'], '/')),
                    'caption' => $r['nama_posko'] . ' (' . $cab . ') — Tampak Depan',
                ];
            }
        }

        foreach ($updates as $u) {
            $stats['total_beneficiaries'] += (int) ($u['total_penerima_manfaat'] ?? 0);
            $stats['layanan_pp'] += (int) ($u['layanan_pp'] ?? 0);
            $stats['layanan_rujukan'] += (int) ($u['layanan_rujukan'] ?? 0);
            $stats['layanan_tensi'] += (int) ($u['layanan_tensi'] ?? 0);
            $stats['layanan_istirahat'] += (int) ($u['layanan_istirahat'] ?? 0);
            $stats['layanan_lainnya'] += (int) ($u['layanan_lainnya'] ?? 0);

            $photos = json_decode((string) ($u['photos_json'] ?? '[]'), true);
            if (is_array($photos)) {
                foreach ($photos as $ph) {
                    $stats['total_photos']++;
                    if (count($gallery) < 12) {
                        $gallery[] = [
                            'url' => url('/' . ltrim((string) $ph, '/')),
                            'caption' => $u['nama_posko'] . ' — ' . format_date_id((string) $u['report_date']),
                        ];
                    }
                }
            }
        }

        $stats['total_cabang'] = count($byCabang);

        View::render('InformationCenter/posko_nataru_infografis', [
            'pageTitle' => 'Infografis Operasional Posko Nataru — PMI Jawa Tengah',
            'rows' => $rows,
            'updates' => $updates,
            'stats' => $stats,
            'byCabang' => $byCabang,
            'mapPoints' => $mapPoints,
            'gallery' => array_slice($gallery, 0, 12),
            'cabangFilter' => $cabangFilter,
            'allCabang' => Database::fetchAll('SELECT DISTINCT pmi_cabang FROM nataru_posko ORDER BY pmi_cabang ASC'),
            'waPmi' => self::getPmiWaContact(),
        ], null);
    }

    /**
     * Public Form (No Login Required) for PMI Kab/Kota se-Jawa Tengah
     */
    public function publicForm(Request $request): void
    {
        self::ensureTableExists();
        $submitted = (string) $request->input('submitted', '') === '1';
        $poskoName = trim((string) $request->input('posko', ''));
        $flashError = (string) (Session::flash('error') ?? '');
        $old = Session::flash('_old_nataru_posko');
        if (!is_array($old)) {
            $old = [];
        }
        View::render('InformationCenter/posko_nataru_public', [
            'pageTitle' => 'Form Pendataan Posko Natal & Tahun Baru — PMI Jawa Tengah',
            'cabangList' => self::getPmiCabangList(),
            'submitted' => $submitted,
            'poskoName' => $poskoName,
            'flashError' => $flashError,
            'old' => $old,
        ], null);
    }

    public function submitPublicForm(Request $request): void
    {
        self::ensureTableExists();
        if (!Captcha::verify('nataru_posko', $request->body)) {
            Session::flash('_old_nataru_posko', $request->body);
            Response::redirect('/form/posko-nataru?captcha_err=1');
        }
        $data = $this->extractPayload($request->body);
        if ($data['nama_posko'] === '' || $data['lokasi'] === '') {
            Session::flash('_old_nataru_posko', $request->body);
            Response::redirect('/form/posko-nataru?err=1');
        }
        $data['created_by'] = null;
        $frontPhoto = $this->uploadSingleFrontPhoto($request->files);
        if ($frontPhoto !== null) {
            $data['foto_depan'] = $frontPhoto;
        }
        $id = Database::insert('nataru_posko', $data);
        try {
            $this->maybeNotifyNewPosko($id);
        } catch (\Throwable) {
        }
        Response::redirect('/form/posko-nataru?submitted=1&posko=' . urlencode($data['nama_posko']));
    }

    /**
     * Public Form for Daily Service Update + Activity Photos (No Login Required)
     */
    public function publicUpdateForm(Request $request): void
    {
        self::ensureTableExists();
        $poskoList = Database::fetchAll('SELECT id, pmi_cabang, nama_posko, lokasi FROM nataru_posko ORDER BY pmi_cabang ASC, nama_posko ASC');
        $selectedPoskoId = (int) $request->input('posko_id', 0);
        $submitted = (string) $request->input('submitted', '') === '1';
        $poskoName = trim((string) $request->input('posko', ''));
        $flashError = (string) (Session::flash('error') ?? '');
        $old = Session::flash('_old_nataru_update');
        if (!is_array($old)) {
            $old = [];
        }

        View::render('InformationCenter/posko_nataru_update_public', [
            'pageTitle' => 'Update Layanan Harian Posko Nataru — PMI Jawa Tengah',
            'poskoList' => $poskoList,
            'selectedPoskoId' => $selectedPoskoId,
            'submitted' => $submitted,
            'poskoName' => $poskoName,
            'flashError' => $flashError,
            'old' => $old,
        ], null);
    }

    public function submitPublicUpdate(Request $request): void
    {
        self::ensureTableExists();
        if (!Captcha::verify('nataru_update', $request->body)) {
            Session::flash('_old_nataru_update', $request->body);
            Response::redirect('/form/posko-nataru/update?captcha_err=1');
        }
        $res = $this->saveDailyUpdate($request->body, $request->files);
        if (!$res['success']) {
            Session::flash('_old_nataru_update', $request->body);
            Response::redirect('/form/posko-nataru/update?err=' . urlencode($res['message']));
        }
        Response::redirect('/form/posko-nataru/update?submitted=1&posko=' . urlencode($res['posko_name']));
    }

    public function storeUpdate(Request $request): void
    {
        self::ensureTableExists();
        $res = $this->saveDailyUpdate($request->body, $request->files);
        flash($res['success'] ? 'success' : 'error', $res['message']);
        Response::redirect('/posko-nataru#tab-harian');
    }

    public function deleteUpdate(Request $request): void
    {
        self::ensureTableExists();
        $id = (int) $request->param('id');
        Database::execute('DELETE FROM nataru_posko_updates WHERE id = ?', [$id]);
        AuditLogger::log('nataru_update_deleted', 'information_center', 'nataru_posko_updates', (string) $id, "Hapus update layanan harian Posko Nataru #{$id}");
        flash('success', 'Laporan update harian berhasil dihapus.');
        Response::redirect('/posko-nataru#tab-harian');
    }

    public function sendDailyUpdatesRecapWa(Request $request): void
    {
        self::ensureTableExists();
        $cfg = self::getWaConfig();
        $targets = self::resolveTargets($cfg);
        if (empty($targets)) {
            flash('error', 'Pilih minimal 1 Grup WA atau Nomor WA tujuan terlebih dahulu lalu klik Simpan.');
            Response::redirect('/posko-nataru#tab-harian');
        }

        $dateFilter = trim((string) ($request->body['report_date'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFilter)) {
            $dateFilter = date('Y-m-d');
        }

        $msg = self::composeDailyUpdatesRecapMessage($dateFilter);
        $waSettings = Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: [];
        $sent = 0;
        $errors = [];
        foreach ($targets as $target => $cType) {
            $target = (string) $target;
            $res = WhatsAppBotController::sendWagwStatic($waSettings, $target, $msg);
            if ($res['success']) {
                $sent++;
            } else {
                $errors[] = "{$target}: " . ($res['error'] ?? 'Gagal');
            }
            Database::insert('wa_messages', [
                'chat_type' => $cType,
                'chat_jid' => $target,
                'sender_name' => 'Rekap Layanan Harian Posko Nataru',
                'incoming_text' => '[Rekap Layanan Nataru ' . $dateFilter . ']',
                'reply_text' => $msg,
                'model_used' => 'Posko Nataru Daily Recap',
                'status' => $res['success'] ? 'outbound_manual' : 'error',
                'reason' => $res['success'] ? 'Rekap layanan harian Nataru terkirim' : ($res['error'] ?? 'Gagal'),
            ]);
        }

        if ($sent > 0) {
            AuditLogger::log('nataru_daily_recap_sent', 'information_center', 'nataru_posko_updates', $dateFilter, "Rekap layanan harian Nataru ({$dateFilter}) dikirim ke {$sent} tujuan WA");
            flash('success', "Rekap Layanan Harian Posko Nataru berhasil dikirim ke {$sent} tujuan WA!");
        } else {
            flash('error', 'Gagal mengirim rekap ke WA: ' . implode('; ', $errors));
        }
        Response::redirect('/posko-nataru#tab-harian');
    }

    public static function composeDailyUpdatesRecapMessage(?string $date = null): string
    {
        self::ensureTableExists();
        $date = $date && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : date('Y-m-d');
        $dateId = format_date_id($date);

        $updates = Database::fetchAll(
            'SELECT u.*, p.pmi_cabang, p.nama_posko, p.lokasi
             FROM nataru_posko_updates u
             JOIN nataru_posko p ON p.id = u.posko_id
             WHERE u.report_date = ?
             ORDER BY p.pmi_cabang ASC, u.id ASC',
            [$date]
        );
        $allPosko = Database::fetchAll('SELECT id, pmi_cabang, nama_posko FROM nataru_posko ORDER BY pmi_cabang ASC');

        $totPp = 0;
        $totRujuk = 0;
        $totTensi = 0;
        $totIst = 0;
        $totLain = 0;
        $totBen = 0;
        $reportedIds = [];

        $lines = [];
        foreach ($updates as $i => $u) {
            $reportedIds[(int) $u['posko_id']] = true;
            $pp = (int) $u['layanan_pp'];
            $ru = (int) $u['layanan_rujukan'];
            $tn = (int) $u['layanan_tensi'];
            $is = (int) $u['layanan_istirahat'];
            $la = (int) $u['layanan_lainnya'];
            $bn = (int) $u['total_penerima_manfaat'];
            $totPp += $pp;
            $totRujuk += $ru;
            $totTensi += $tn;
            $totIst += $is;
            $totLain += $la;
            $totBen += $bn;

            $photos = json_decode((string) ($u['photos_json'] ?? '[]'), true);
            $photoCnt = is_array($photos) ? count($photos) : 0;

            $lines[] = ($i + 1) . ". *{$u['nama_posko']}* — _{$u['pmi_cabang']}_ ({$u['shift_label']})\n"
                . "   📊 *Layanan:* *{$bn} penerima manfaat* (PP: {$pp}, Rujukan: {$ru}, Tensi: {$tn}, Istirahat: {$is}" . ($la > 0 ? ", Lainnya: {$la}" : '') . ")\n"
                . "   📝 *Kegiatan:* " . mb_strimwidth(trim((string) $u['ringkasan_kegiatan']), 0, 180, '...')
                . (!empty($u['kendala']) ? "\n   ⚠️ *Kendala:* " . trim((string) $u['kendala']) : '')
                . ($photoCnt > 0 ? "\n   📸 *Dokumentasi:* {$photoCnt} foto terlampir di dashboard" : '');
        }

        $notReported = [];
        foreach ($allPosko as $p) {
            if (!isset($reportedIds[(int) $p['id']])) {
                $notReported[] = "{$p['nama_posko']} ({$p['pmi_cabang']})";
            }
        }

        $out = "📊 *REKAP LAYANAN HARIAN POSKO NATARU — PMI JAWA TENGAH*\n"
            . "📅 _{$dateId} • Update " . date('H:i') . " WIB_\n\n"
            . "📌 *TOTAL LAYANAN HARI INI:*\n"
            . "• Posko Melapor: *" . count($reportedIds) . " / " . count($allPosko) . " Posko*\n"
            . "• Total Penerima Manfaat: *{$totBen} orang*\n"
            . "  - Pertolongan Pertama (PP): *{$totPp}*\n"
            . "  - Rujukan / Evakuasi Ambulans: *{$totRujuk}*\n"
            . "  - Cek Kesehatan / Tensi: *{$totTensi}*\n"
            . "  - Istirahat / Singgah: *{$totIst}*"
            . ($totLain > 0 ? "\n  - Layanan Lainnya: *{$totLain}*" : '') . "\n\n";

        if (!empty($lines)) {
            $out .= "📋 *RINCIAN UPDATE PER POSKO:*\n\n" . implode("\n\n", $lines);
        } else {
            $out .= "_Belum ada posko yang mengirimkan update layanan untuk tanggal {$dateId}._";
        }

        if (!empty($notReported)) {
            $out .= "\n\n⚠️ *Belum Kirim Update Hari Ini (" . count($notReported) . " posko):*\n- " . implode("\n- ", array_slice($notReported, 0, 15));
            if (count($notReported) > 15) {
                $out .= "\n_(+ " . (count($notReported) - 15) . " posko lainnya)_";
            }
        }

        $pubUpdateUrl = rtrim((string) \App\Core\Env::get('APP_URL', url('/')), '/') . '/form/posko-nataru/update';
        $waPmi = self::getPmiWaContact();
        return $out
            . "\n\n📝 Form Update Harian + Foto: {$pubUpdateUrl}"
            . "\n💬 *Chat Langsung PMI Jateng:* {$waPmi['wa_nataru_link']} ({$waPmi['display']})";
    }

    private function saveDailyUpdate(array $b, array $files): array
    {
        $poskoId = (int) ($b['posko_id'] ?? 0);
        $posko = Database::fetch('SELECT * FROM nataru_posko WHERE id = ?', [$poskoId]);
        if (!$posko) {
            return ['success' => false, 'message' => 'Pilih Posko Nataru yang valid terlebih dahulu.', 'posko_name' => ''];
        }

        $ringkasan = trim((string) ($b['ringkasan_kegiatan'] ?? ''));
        if ($ringkasan === '') {
            return ['success' => false, 'message' => 'Ringkasan kegiatan / layanan wajib diisi.', 'posko_name' => $posko['nama_posko']];
        }

        $reportDate = trim((string) ($b['report_date'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $reportDate)) {
            $reportDate = date('Y-m-d');
        }

        $pp = max(0, (int) ($b['layanan_pp'] ?? 0));
        $rujukan = max(0, (int) ($b['layanan_rujukan'] ?? 0));
        $tensi = max(0, (int) ($b['layanan_tensi'] ?? 0));
        $istirahat = max(0, (int) ($b['layanan_istirahat'] ?? 0));
        $lainnya = max(0, (int) ($b['layanan_lainnya'] ?? 0));
        $totalBen = $pp + $rujukan + $tensi + $istirahat + $lainnya;

        $photos = $this->uploadActivityPhotos($files);

        $id = Database::insert('nataru_posko_updates', [
            'posko_id' => $poskoId,
            'report_date' => $reportDate,
            'shift_label' => mb_substr(trim((string) ($b['shift_label'] ?? 'Harian (24 Jam)')) ?: 'Harian (24 Jam)', 0, 60),
            'petugas_nama' => mb_substr(trim((string) ($b['petugas_nama'] ?? '')), 0, 150) ?: null,
            'petugas_hp' => mb_substr(trim((string) ($b['petugas_hp'] ?? '')), 0, 40) ?: null,
            'layanan_pp' => $pp,
            'layanan_rujukan' => $rujukan,
            'layanan_tensi' => $tensi,
            'layanan_istirahat' => $istirahat,
            'layanan_lainnya' => $lainnya,
            'total_penerima_manfaat' => $totalBen,
            'ringkasan_kegiatan' => $ringkasan,
            'kendala' => trim((string) ($b['kendala'] ?? '')) ?: null,
            'photos_json' => !empty($photos) ? json_encode($photos) : null,
        ]);

        if (Auth::check()) {
            AuditLogger::log('nataru_update_created', 'information_center', 'nataru_posko_updates', (string) $id, "Update layanan harian {$posko['nama_posko']} ({$reportDate})");
        }
        try {
            $this->maybeNotifyDailyUpdate($id, $posko, $photos);
        } catch (\Throwable) {
        }

        return [
            'success' => true,
            'message' => "Update layanan harian \"{$posko['nama_posko']}\" (" . count($photos) . " foto) berhasil disimpan!",
            'posko_name' => (string) $posko['nama_posko'],
        ];
    }

    /**
     * Safe multi-photo upload without relying on finfo_open() (uses extension + getimagesize validation).
     * @return string[] Relative web paths under /uploads/nataru/
     */
    private function uploadSingleFrontPhoto(array $files): ?string
    {
        if (empty($files['foto_depan']) || !is_array($files['foto_depan'])) {
            return null;
        }
        $f = $files['foto_depan'];
        if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return null;
        }
        $tmp = (string) ($f['tmp_name'] ?? '');
        $size = (int) ($f['size'] ?? 0);
        if ($tmp === '' || !is_uploaded_file($tmp) || $size <= 0 || $size > 8 * 1024 * 1024) {
            return null;
        }
        $ext = strtolower(pathinfo((string) ($f['name'] ?? ''), PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            return null;
        }
        if (@getimagesize($tmp) === false) {
            return null;
        }
        $uploadDir = BASE_PATH . '/public/uploads/nataru';
        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0755, true);
        }
        $newName = 'posko_depan_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        if (@move_uploaded_file($tmp, $uploadDir . '/' . $newName)) {
            return 'uploads/nataru/' . $newName;
        }
        return null;
    }

    private function uploadActivityPhotos(array $files): array
    {
        if (empty($files['photos']) || !is_array($files['photos'])) {
            return [];
        }
        $f = $files['photos'];
        $names = is_array($f['name'] ?? null) ? $f['name'] : [($f['name'] ?? '')];
        $tmps = is_array($f['tmp_name'] ?? null) ? $f['tmp_name'] : [($f['tmp_name'] ?? '')];
        $errs = is_array($f['error'] ?? null) ? $f['error'] : [($f['error'] ?? UPLOAD_ERR_NO_FILE)];
        $sizes = is_array($f['size'] ?? null) ? $f['size'] : [($f['size'] ?? 0)];

        $uploadDir = BASE_PATH . '/public/uploads/nataru';
        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0755, true);
        }

        $allowedExt = ['jpg', 'jpeg', 'png', 'webp'];
        $saved = [];
        $maxFiles = min(count($names), 6);

        for ($i = 0; $i < $maxFiles; $i++) {
            if (($errs[$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                continue;
            }
            $tmp = (string) ($tmps[$i] ?? '');
            $size = (int) ($sizes[$i] ?? 0);
            if ($tmp === '' || !is_uploaded_file($tmp) || $size <= 0 || $size > 8 * 1024 * 1024) {
                continue;
            }
            $ext = strtolower(pathinfo((string) ($names[$i] ?? ''), PATHINFO_EXTENSION));
            if (!in_array($ext, $allowedExt, true)) {
                continue;
            }
            if (@getimagesize($tmp) === false) {
                continue;
            }
            $newName = 'nataru_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            if (@move_uploaded_file($tmp, $uploadDir . '/' . $newName)) {
                $saved[] = 'uploads/nataru/' . $newName;
            }
        }
        return $saved;
    }

    private function maybeNotifyDailyUpdate(int $updateId, array $posko, array $photos): void
    {
        $cfg = self::getWaConfig();
        if (!$cfg['auto_notif_new']) {
            return;
        }
        $targets = self::resolveTargets($cfg);
        if (empty($targets)) {
            return;
        }
        $u = Database::fetch('SELECT * FROM nataru_posko_updates WHERE id = ?', [$updateId]);
        if (!$u) {
            return;
        }

        $tglId = format_date_id((string) $u['report_date']);
        $photoCount = count($photos);
        $infografisUrl = rtrim((string) \App\Core\Env::get('APP_URL', url('/')), '/') . '/infografis/posko-nataru';
        $pelaporLabel = !empty($u['petugas_nama']) ? trim((string) $u['petugas_nama']) : ('Tim ' . ($posko['pmi_cabang'] ?: 'Posko'));
        $msg = "📋 *UPDATE LAYANAN HARIAN POSKO NATARU — PMI JATENG*\n\n"
            . "• *Posko:* *{$posko['nama_posko']}* ({$posko['pmi_cabang']})\n"
            . "• *Tanggal / Shift:* {$tglId} ({$u['shift_label']})\n"
            . "• *Total Penerima Manfaat:* *{$u['total_penerima_manfaat']} orang*\n"
            . "  - PP: {$u['layanan_pp']} | Rujukan Ambulan: {$u['layanan_rujukan']} | Tensi: {$u['layanan_tensi']} | Istirahat: {$u['layanan_istirahat']}" . ((int) $u['layanan_lainnya'] > 0 ? " | Lainnya: {$u['layanan_lainnya']}" : '') . "\n"
            . "• *Ringkasan Kegiatan:* {$u['ringkasan_kegiatan']}\n"
            . (!empty($u['kendala']) ? "• *Kendala:* {$u['kendala']}\n" : '')
            . (!empty($u['petugas_nama']) ? "• *Pelapor:* {$u['petugas_nama']}" . (!empty($u['petugas_hp']) ? " ({$u['petugas_hp']})" : '') . "\n" : '')
            . ($photoCount > 0 ? "• *Foto Kegiatan:* 📸 {$photoCount} foto tersimpan di dashboard\n" : '')
            . "\n🙏 Terima kasih *{$pelaporLabel}* ({$posko['pmi_cabang']}) atas laporan update layanan hariannya. Semoga selalu sehat dan lancar dalam bertugas!"
            . "\n📊 Infografis & Galeri Foto dapat dilihat di:\n🔗 {$infografisUrl}";

        $waSettings = Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: [];
        foreach ($targets as $target => $cType) {
            $target = (string) $target;
            WhatsAppBotController::sendWagwStatic($waSettings, $target, $msg);
        }
    }

    public static function getPmiWaContact(): array
    {
        $raw = trim((string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key IN ('pmi_wa_number', 'contact_wa', 'wa_bot_phone') LIMIT 1") ?: ''));
        $norm = $raw !== '' ? (EmployeesController::normalizeWaPhone($raw) ?: '6285181857175') : '6285181857175';
        $display = str_starts_with($norm, '62') ? '0' . substr($norm, 2) : $norm;
        if (strlen($display) >= 11) {
            $display = substr($display, 0, 4) . '-' . substr($display, 4, 4) . '-' . substr($display, 8);
        }
        return [
            'number' => $norm,
            'display' => $display,
            'wa_link' => 'https://wa.me/' . $norm,
            'wa_nataru_link' => 'https://wa.me/' . $norm . '?text=' . rawurlencode('posko nataru'),
        ];
    }

    public static function mapsUrl(?string $koordinat): string
    {
        $k = trim((string) ($koordinat ?? ''));
        if ($k === '') {
            return '';
        }
        if (preg_match('/^https?:\/\//i', $k)) {
            return $k;
        }
        $clean = preg_replace('/\s+/', '', $k) ?? $k;
        return 'https://www.google.com/maps?q=' . rawurlencode($clean);
    }

    public static function composeMenuMessage(): string
    {
        $base = rtrim((string) \App\Core\Env::get('APP_URL', url('/')), '/');
        $formInput = $base . '/form/posko-nataru';
        $formUpdate = $base . '/form/posko-nataru/update';
        $infografisUrl = $base . '/infografis/posko-nataru';

        return "🎄 *MENU POSKO NATAL & TAHUN BARU (NATARU) — PMI JAWA TENGAH*\n\n"
            . "Silakan pilih layanan yang Anda butuhkan:\n\n"
            . "1️⃣ *Input Data Posko Nataru Baru*\n"
            . "   (Pendaftaran Nama Posko, Lokasi/GPS, Foto Depan, Tanggal, Mandiri/Gabung, SDM & Sarpras)\n"
            . "   🔗 {$formInput}\n"
            . "   _(atau ketik: *input data nataru*)_\n\n"
            . "2️⃣ *Update Layanan Harian & Foto Kegiatan*\n"
            . "   (Laporan PP, Rujukan Ambulan, Tensi, Istirahat & Upload Foto Kegiatan)\n"
            . "   🔗 {$formUpdate}\n"
            . "   _(atau ketik: *update kegiatan nataru*)_\n\n"
            . "3️⃣ *Lihat Rekap Data Posko se-Jateng*\n"
            . "   _(ketik: *rekap posko nataru*)_\n\n"
            . "4️⃣ *Lihat Rekap Layanan Harian Hari Ini*\n"
            . "   _(ketik: *rekap layanan nataru*)_\n\n"
            . "5️⃣ *Infografis Interaktif, Peta Sebaran & Export PDF/PNG*\n"
            . "   🔗 {$infografisUrl}\n"
            . "   _(atau ketik: *infografis nataru*)_\n\n"
            . "💬 *Chat Langsung PMI Jateng:* " . self::getPmiWaContact()['wa_link'] . " (" . self::getPmiWaContact()['display'] . ")";
    }

    public static function composeInfografisLinkMessage(): string
    {
        $base = rtrim((string) \App\Core\Env::get('APP_URL', url('/')), '/');
        return "📊 *INFOGRAFIS INTERAKTIF POSKO NATAL & TAHUN BARU — PMI JATENG*\n\n"
            . "Buka infografis live (grafik SDM, Ambulans, Layanan Harian, Peta Sebaran GPS, Galeri Foto & Export PDF/PNG):\n"
            . "🔗 {$base}/infografis/posko-nataru";
    }

    public static function composeInputFormMessage(): string
    {
        $base = rtrim((string) \App\Core\Env::get('APP_URL', url('/')), '/');
        return "🏕️ *FORM INPUT DATA POSKO NATAL & TAHUN BARU (NATARU)*\n\n"
            . "Silakan isi pendataan posko melalui link berikut (tanpa perlu login):\n"
            . "🔗 {$base}/form/posko-nataru\n\n"
            . "Data yang diinput:\n"
            . "• PMI Kabupaten/Kota & Nama Posko\n"
            . "• Lokasi & Tanggal Beroperasi (Mulai s/d Selesai)\n"
            . "• Sifat Posko (Mandiri PMI / Gabung Instansi)\n"
            . "• Kapasitas SDM & Sarpras (Ambulan, Motor, Tenda, dll.)\n"
            . "• Nama & No. HP PIC Posko";
    }

    public static function composeUpdateFormMessage(): string
    {
        $base = rtrim((string) \App\Core\Env::get('APP_URL', url('/')), '/');
        return "📸 *FORM UPDATE LAYANAN HARIAN & FOTO KEGIATAN POSKO NATARU*\n\n"
            . "Silakan kirim laporan layanan harian beserta foto-foto kegiatan melalui link berikut (tanpa perlu login):\n"
            . "🔗 {$base}/form/posko-nataru/update\n\n"
            . "Data yang dilaporkan:\n"
            . "• Pilih Posko, Tanggal & Shift\n"
            . "• Jumlah Layanan (PP, Rujukan Ambulan, Cek Tensi, Istirahat, Lainnya)\n"
            . "• Ringkasan Kegiatan & Kendala\n"
            . "• Upload Foto-Foto Kegiatan (maks. 6 foto sekaligus)";
    }

    public static function composeRecapMessage(): string
    {
        self::ensureTableExists();
        $rows = Database::fetchAll('SELECT * FROM nataru_posko ORDER BY pmi_cabang ASC, id ASC');
        $todayId = format_date_id(date('Y-m-d'));

        if (empty($rows)) {
            return "🎄 *REKAP POSKO NATAL & TAHUN BARU (NATARU) — PMI JAWA TENGAH*\n📅 _{$todayId}_\n\nBelum ada data posko yang tercatat.";
        }

        $totalPosko = count($rows);
        $mandiri = 0;
        $gabung = 0;
        $totSdm = 0;
        $totAmb = 0;
        $totMotor = 0;
        $totTenda = 0;

        $lines = [];
        foreach ($rows as $i => $r) {
            $isGabung = ($r['jenis_posko'] ?? 'mandiri') === 'gabung';
            if ($isGabung) {
                $gabung++;
            } else {
                $mandiri++;
            }
            $sdm = (int) ($r['sdm_total'] ?? 0);
            $amb = (int) ($r['sarpras_ambulan'] ?? 0);
            $mot = (int) ($r['sarpras_motor'] ?? 0);
            $tnd = (int) ($r['sarpras_tenda'] ?? 0);
            $totSdm += $sdm;
            $totAmb += $amb;
            $totMotor += $mot;
            $totTenda += $tnd;

            $tglRange = format_date_id((string) $r['tanggal_mulai']) . ' s/d ' . format_date_id((string) $r['tanggal_selesai']);
            $jenisTxt = $isGabung
                ? 'Gabung' . (!empty($r['instansi_gabung']) ? " ({$r['instansi_gabung']})" : '')
                : 'Mandiri PMI';

            $sarprasParts = [];
            if ($amb > 0) $sarprasParts[] = "{$amb} Ambulan";
            if ($mot > 0) $sarprasParts[] = "{$mot} Motor";
            if ($tnd > 0) $sarprasParts[] = "{$tnd} Tenda";
            if (!empty($r['sarpras_lainnya'])) $sarprasParts[] = trim((string) $r['sarpras_lainnya']);
            $sarprasTxt = !empty($sarprasParts) ? implode(', ', $sarprasParts) : '-';

            $sdmTxt = "{$sdm} personil" . (!empty($r['sdm_rincian']) ? " ({$r['sdm_rincian']})" : '');
            $picTxt = !empty($r['pic_nama']) ? "\n   📞 PIC: {$r['pic_nama']}" . (!empty($r['pic_hp']) ? " ({$r['pic_hp']})" : '') : '';
            $mapsLink = self::mapsUrl($r['koordinat'] ?? null);
            $mapsTxt = $mapsLink !== '' ? "\n   🗺️ *Maps:* {$mapsLink}" : '';

            $shiftTxt = !empty($r['shift_info']) ? " | Shift: {$r['shift_info']}" : '';
            $lines[] = ($i + 1) . ". *{$r['nama_posko']}* — _{$r['pmi_cabang']}_\n"
                . "   📍 *Lokasi:* {$r['lokasi']}{$mapsTxt}\n"
                . "   📅 *Operasional:* {$tglRange} ({$r['jam_operasional']}{$shiftTxt})\n"
                . "   🏕️ *Sifat Posko:* *{$jenisTxt}*\n"
                . "   👥 *SDM:* {$sdmTxt}\n"
                . "   🚑 *Sarpras:* {$sarprasTxt}{$picTxt}";
        }

        $waPmi = self::getPmiWaContact();
        return "🎄 *REKAP POSKO NATAL & TAHUN BARU (NATARU) — PMI JAWA TENGAH*\n"
            . "📅 _Update: {$todayId} • " . date('H:i') . " WIB_\n\n"
            . "📊 *RINGKASAN TOTAL:*\n"
            . "• Total Posko: *{$totalPosko} Posko* (Mandiri: *{$mandiri}* | Gabung: *{$gabung}*)\n"
            . "• Total SDM Siaga: *{$totSdm} Personil*\n"
            . "• Total Sarpras: *{$totAmb} Ambulan*"
            . ($totMotor > 0 ? " | *{$totMotor} Motor*" : '')
            . ($totTenda > 0 ? " | *{$totTenda} Tenda*" : '') . "\n\n"
            . "📋 *RINCIAN POSKO:*\n\n"
            . implode("\n\n", $lines) . "\n\n"
            . "📝 Form Pendataan Online: " . rtrim((string) \App\Core\Env::get('APP_URL', url('/')), '/') . "/form/posko-nataru\n"
            . "💬 *Chat Langsung PMI Jateng:* {$waPmi['wa_nataru_link']} ({$waPmi['display']})";
    }

    private function maybeNotifyNewPosko(int $id): void
    {
        $cfg = self::getWaConfig();
        if (!$cfg['auto_notif_new']) {
            return;
        }
        $targets = self::resolveTargets($cfg);
        if (empty($targets)) {
            return;
        }
        $r = Database::fetch('SELECT * FROM nataru_posko WHERE id = ?', [$id]);
        if (!$r) {
            return;
        }

        $tglRange = format_date_id((string) $r['tanggal_mulai']) . ' s/d ' . format_date_id((string) $r['tanggal_selesai']);
        $jenisTxt = ($r['jenis_posko'] === 'gabung')
            ? 'Gabung' . (!empty($r['instansi_gabung']) ? " ({$r['instansi_gabung']})" : '')
            : 'Mandiri PMI';

        $mapsLink = self::mapsUrl($r['koordinat'] ?? null);
        $waPmi = self::getPmiWaContact();
        $baseUrl = rtrim((string) \App\Core\Env::get('APP_URL', url('/')), '/');
        $fotoLine = !empty($r['foto_depan']) ? "• *Foto Posko Depan:* {$baseUrl}/" . ltrim((string) $r['foto_depan'], '/') . "\n" : '';
        $msg = "🎄 *DATA POSKO NATARU BARU MASUK — PMI JATENG*\n\n"
            . "• *PMI Cabang:* *{$r['pmi_cabang']}*\n"
            . "• *Nama Posko:* *{$r['nama_posko']}*\n"
            . "• *Lokasi:* {$r['lokasi']}\n"
            . ($mapsLink !== '' ? "• *Link Lokasi (Maps):* {$mapsLink}\n" : '')
            . "• *Operasional:* {$tglRange} ({$r['jam_operasional']}" . (!empty($r['shift_info']) ? " | Shift: {$r['shift_info']}" : '') . ")\n"
            . "• *Sifat Posko:* *{$jenisTxt}*\n"
            . "• *Kapasitas SDM:* {$r['sdm_total']} personil" . (!empty($r['sdm_rincian']) ? " ({$r['sdm_rincian']})" : '') . "\n"
            . "• *Sarpras:* {$r['sarpras_ambulan']} Ambulan, {$r['sarpras_motor']} Motor, {$r['sarpras_tenda']} Tenda"
            . (!empty($r['sarpras_lainnya']) ? ", {$r['sarpras_lainnya']}" : '') . "\n"
            . (!empty($r['pic_nama']) ? "• *PIC:* {$r['pic_nama']}" . (!empty($r['pic_hp']) ? " ({$r['pic_hp']})" : '') . "\n" : '')
            . $fotoLine
            . "\n💬 *Chat Langsung PMI Jateng:* {$waPmi['wa_nataru_link']} ({$waPmi['display']})"
            . "\n_Tercatat otomatis di Virtual Office PMI Provinsi Jawa Tengah._";

        $waSettings = Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: [];
        foreach ($targets as $target => $cType) {
            $target = (string) $target;
            WhatsAppBotController::sendWagwStatic($waSettings, $target, $msg);
        }
    }

    private function extractPayload(array $b): array
    {
        $jenis = (($b['jenis_posko'] ?? 'mandiri') === 'gabung') ? 'gabung' : 'mandiri';
        $rawStatus = trim((string) ($b['status'] ?? 'aktif'));
        $status = in_array($rawStatus, ['aktif', 'rencana', 'selesai'], true) ? $rawStatus : 'aktif';
        $tglMulai = trim((string) ($b['tanggal_mulai'] ?? date('Y-m-d')));
        $tglSelesai = trim((string) ($b['tanggal_selesai'] ?? $tglMulai));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglMulai)) {
            $tglMulai = date('Y-m-d');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglSelesai)) {
            $tglSelesai = $tglMulai;
        }
        return [
            'pmi_cabang' => mb_substr(trim((string) ($b['pmi_cabang'] ?? 'PMI Provinsi Jawa Tengah')), 0, 150),
            'nama_posko' => mb_substr(trim((string) ($b['nama_posko'] ?? '')), 0, 200),
            'lokasi' => trim((string) ($b['lokasi'] ?? '')),
            'koordinat' => mb_substr(trim((string) ($b['koordinat'] ?? '')), 0, 120) ?: null,
            'tanggal_mulai' => $tglMulai,
            'tanggal_selesai' => $tglSelesai,
            'jam_operasional' => mb_substr(trim((string) ($b['jam_operasional'] ?? '24 Jam')) ?: '24 Jam', 0, 80),
            'shift_info' => mb_substr(trim((string) ($b['shift_info'] ?? '')), 0, 150) ?: null,
            'jenis_posko' => $jenis,
            'instansi_gabung' => $jenis === 'gabung' ? (mb_substr(trim((string) ($b['instansi_gabung'] ?? '')), 0, 255) ?: null) : null,
            'sdm_total' => max(0, (int) ($b['sdm_total'] ?? 0)),
            'sdm_rincian' => mb_substr(trim((string) ($b['sdm_rincian'] ?? '')), 0, 255) ?: null,
            'sarpras_ambulan' => max(0, (int) ($b['sarpras_ambulan'] ?? 0)),
            'sarpras_motor' => max(0, (int) ($b['sarpras_motor'] ?? 0)),
            'sarpras_tenda' => max(0, (int) ($b['sarpras_tenda'] ?? 0)),
            'sarpras_lainnya' => trim((string) ($b['sarpras_lainnya'] ?? '')) ?: null,
            'pic_nama' => mb_substr(trim((string) ($b['pic_nama'] ?? '')), 0, 150) ?: null,
            'pic_hp' => mb_substr(trim((string) ($b['pic_hp'] ?? '')), 0, 40) ?: null,
            'keterangan' => trim((string) ($b['keterangan'] ?? '')) ?: null,
            'status' => $status,
        ];
    }

    private static function resolveTargets(array $cfg): array
    {
        $targets = [];
        foreach (($cfg['group_jids'] ?? []) as $g) {
            $g = trim((string) $g);
            if ($g !== '') {
                $targets[$g] = 'group';
            }
        }
        $rawPhones = preg_split('/[\r\n,;]+/', (string) ($cfg['phones_raw'] ?? '')) ?: [];
        foreach ($rawPhones as $p) {
            $norm = EmployeesController::normalizeWaPhone(trim($p));
            if ($norm) {
                $targets[$norm] = 'private';
            }
        }
        return $targets;
    }

    private static function upsertSetting(string $key, string $val): void
    {
        $exists = Database::fetch('SELECT id FROM settings WHERE setting_key = ? LIMIT 1', [$key]);
        if ($exists) {
            Database::update('settings', ['setting_value' => $val, 'updated_by' => Auth::id()], 'id = ?', [(int) $exists['id']]);
        } else {
            Database::insert('settings', [
                'setting_group' => 'nataru',
                'setting_key' => $key,
                'setting_value' => $val,
                'updated_by' => Auth::id(),
            ]);
        }
    }
}
