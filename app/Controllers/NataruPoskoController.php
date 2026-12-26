<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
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
        return [
            'auto_notif_new' => $autoNew === 1,
            'group_jids' => array_values(array_unique(array_filter(array_map('trim', $groups)))),
            'phones_raw' => $phones,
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

        View::render('InformationCenter/posko_nataru', [
            'pageTitle' => 'Pendataan Posko Natal & Tahun Baru (Nataru)',
            'activeMenu' => 'posko-nataru',
            'breadcrumbs' => [
                ['label' => 'Communication & Media', 'url' => url('/information-center')],
                ['label' => 'Posko Nataru', 'url' => url('/posko-nataru')],
            ],
            'rows' => $rows,
            'stats' => $stats,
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
        $id = Database::insert('nataru_posko', $data);

        AuditLogger::log('nataru_posko_created', 'information_center', 'nataru_posko', (string) $id, "Pendataan Posko Nataru: {$data['nama_posko']} ({$data['pmi_cabang']})");
        $this->maybeNotifyNewPosko($id);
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

        AuditLogger::log('nataru_wa_config_updated', 'information_center', 'settings', 'nataru_posko', 'Pengaturan WA Rekap Posko Nataru diperbarui');
        flash('success', 'Pengaturan Grup/Nomor WA untuk Rekap Posko Nataru berhasil disimpan.');
        Response::redirect('/posko-nataru');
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
            'No', 'PMI Cabang', 'Nama Posko', 'Lokasi', 'Tanggal Mulai', 'Tanggal Selesai',
            'Jam Operasional', 'Jenis Posko', 'Instansi Gabung', 'Total SDM', 'Rincian SDM',
            'Ambulan', 'Motor Respon', 'Tenda', 'Sarpras Lainnya', 'PIC / Koordinator', 'No HP PIC', 'Status', 'Keterangan',
        ]);
        foreach ($rows as $i => $r) {
            fputcsv($out, [
                $i + 1, $r['pmi_cabang'], $r['nama_posko'], $r['lokasi'], $r['tanggal_mulai'], $r['tanggal_selesai'],
                $r['jam_operasional'], strtoupper((string) $r['jenis_posko']), $r['instansi_gabung'],
                $r['sdm_total'], $r['sdm_rincian'], $r['sarpras_ambulan'], $r['sarpras_motor'],
                $r['sarpras_tenda'], $r['sarpras_lainnya'], $r['pic_nama'], $r['pic_hp'], $r['status'], $r['keterangan'],
            ]);
        }
        fclose($out);
        exit;
    }

    /**
     * Public Form (No Login Required) for PMI Kab/Kota se-Jawa Tengah
     */
    public function publicForm(Request $request): void
    {
        self::ensureTableExists();
        $submitted = (string) $request->input('submitted', '') === '1';
        $poskoName = trim((string) $request->input('posko', ''));
        View::render('InformationCenter/posko_nataru_public', [
            'pageTitle' => 'Form Pendataan Posko Natal & Tahun Baru — PMI Jawa Tengah',
            'cabangList' => self::getPmiCabangList(),
            'submitted' => $submitted,
            'poskoName' => $poskoName,
        ], null);
    }

    public function submitPublicForm(Request $request): void
    {
        self::ensureTableExists();
        $data = $this->extractPayload($request->body);
        if ($data['nama_posko'] === '' || $data['lokasi'] === '') {
            flash('error', 'Nama Posko dan Lokasi wajib diisi.');
            Response::redirect('/form/posko-nataru');
        }
        $data['created_by'] = null;
        $id = Database::insert('nataru_posko', $data);
        $this->maybeNotifyNewPosko($id);
        Response::redirect('/form/posko-nataru?submitted=1&posko=' . urlencode($data['nama_posko']));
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

            $lines[] = ($i + 1) . ". *{$r['nama_posko']}* — _{$r['pmi_cabang']}_\n"
                . "   📍 *Lokasi:* {$r['lokasi']}\n"
                . "   📅 *Operasional:* {$tglRange} ({$r['jam_operasional']})\n"
                . "   🏕️ *Sifat Posko:* *{$jenisTxt}*\n"
                . "   👥 *SDM:* {$sdmTxt}\n"
                . "   🚑 *Sarpras:* {$sarprasTxt}{$picTxt}";
        }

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
            . "📝 Form Pendataan Online: " . url('/form/posko-nataru');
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

        $msg = "🎄 *DATA POSKO NATARU BARU MASUK — PMI JATENG*\n\n"
            . "• *PMI Cabang:* *{$r['pmi_cabang']}*\n"
            . "• *Nama Posko:* *{$r['nama_posko']}*\n"
            . "• *Lokasi:* {$r['lokasi']}\n"
            . "• *Operasional:* {$tglRange} ({$r['jam_operasional']})\n"
            . "• *Sifat Posko:* *{$jenisTxt}*\n"
            . "• *Kapasitas SDM:* {$r['sdm_total']} personil" . (!empty($r['sdm_rincian']) ? " ({$r['sdm_rincian']})" : '') . "\n"
            . "• *Sarpras:* {$r['sarpras_ambulan']} Ambulan, {$r['sarpras_motor']} Motor, {$r['sarpras_tenda']} Tenda"
            . (!empty($r['sarpras_lainnya']) ? ", {$r['sarpras_lainnya']}" : '') . "\n"
            . (!empty($r['pic_nama']) ? "• *PIC:* {$r['pic_nama']}" . (!empty($r['pic_hp']) ? " ({$r['pic_hp']})" : '') . "\n" : '')
            . "\n_Tercatat otomatis di Virtual Office PMI Provinsi Jawa Tengah._";

        $waSettings = Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: [];
        foreach ($targets as $target => $cType) {
            WhatsAppBotController::sendWagwStatic($waSettings, $target, $msg);
        }
    }

    private function extractPayload(array $b): array
    {
        $jenis = (($b['jenis_posko'] ?? 'mandiri') === 'gabung') ? 'gabung' : 'mandiri';
        $status = in_array(($b['status'] ?? 'aktif'), ['aktif', 'rencana', 'selesai'], true) ? (string) $b['status'] : 'aktif';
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
