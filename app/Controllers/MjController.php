<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Env;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;

final class MjController
{
    public static function ensureTableExists(): void
    {
        try {
            Database::fetchColumn('SELECT 1 FROM mj_requests LIMIT 1');
        } catch (\Throwable) {
            $sql = @file_get_contents(BASE_PATH . '/database/migrations/006_mj_requests.sql');
            if ($sql) {
                Database::connect()->exec($sql);
            }
        }
    }

    public static function publicFormUrl(): string
    {
        $base = rtrim((string) Env::get('APP_URL', url('/')), '/');
        return $base . '/layanan/mobil-jenazah';
    }

    public static function getTargetGroupJid(): string
    {
        return trim((string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'mj_wa_group_jid' LIMIT 1") ?: ''));
    }

    /**
     * Public Form (No Login Required) — GET /layanan/mobil-jenazah
     */
    public function publicForm(Request $request): void
    {
        self::ensureTableExists();
        $appSettings = View::loadSettings();
        View::render('InformationCenter/mj_public_form', [
            'pageTitle' => 'Formulir Permintaan Mobil Jenazah — ' . ($appSettings['organization_name'] ?? 'PMI Provinsi Jawa Tengah'),
            'submitted' => null,
            'formattedMessage' => null,
            'errorMsg' => null,
            'old' => [],
        ], null);
    }

    /**
     * Public Form Submission — POST /layanan/mobil-jenazah
     */
    public function submitPublicForm(Request $request): void
    {
        self::ensureTableExists();
        $b = $request->body;

        $old = [
            'applicant_name' => trim((string) ($b['applicant_name'] ?? '')),
            'applicant_address' => trim((string) ($b['applicant_address'] ?? '')),
            'applicant_phone' => trim((string) ($b['applicant_phone'] ?? '')),
            'applicant_relation' => trim((string) ($b['applicant_relation'] ?? '')),
            'deceased_name' => trim((string) ($b['deceased_name'] ?? '')),
            'deceased_address' => trim((string) ($b['deceased_address'] ?? '')),
            'pickup_location' => trim((string) ($b['pickup_location'] ?? '')),
            'destination_location' => trim((string) ($b['destination_location'] ?? '')),
            'delivery_date' => trim((string) ($b['delivery_date'] ?? '')),
            'delivery_time' => trim((string) ($b['delivery_time'] ?? '')),
            'notes' => trim((string) ($b['notes'] ?? '')),
        ];

        $required = [
            'applicant_name' => 'Nama Pemohon',
            'applicant_address' => 'Alamat Pemohon',
            'applicant_phone' => 'Telepon Pemohon',
            'applicant_relation' => 'Hubungan dengan Jenazah',
            'deceased_name' => 'Nama Jenazah',
            'deceased_address' => 'Alamat Jenazah',
            'pickup_location' => 'Lokasi Penjemputan',
            'destination_location' => 'Tujuan Pengantaran',
            'delivery_date' => 'Tanggal Pengantaran',
        ];
        $missing = [];
        foreach ($required as $k => $label) {
            if ($old[$k] === '') {
                $missing[] = $label;
            }
        }

        if (!empty($missing)) {
            View::render('InformationCenter/mj_public_form', [
                'pageTitle' => 'Formulir Permintaan Mobil Jenazah',
                'submitted' => null,
                'formattedMessage' => null,
                'errorMsg' => 'Mohon lengkapi kolom wajib berikut: ' . implode(', ', $missing) . '.',
                'old' => $old,
            ], null);
            return;
        }

        $seq = (int) Database::fetchColumn('SELECT COUNT(*) FROM mj_requests WHERE DATE(created_at) = CURDATE()') + 1;
        $code = 'MJ-' . date('Ymd') . '-' . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
        $groupJid = self::getTargetGroupJid();

        $id = Database::insert('mj_requests', [
            'request_code' => $code,
            'applicant_name' => $old['applicant_name'],
            'applicant_address' => $old['applicant_address'],
            'applicant_phone' => $old['applicant_phone'],
            'applicant_relation' => $old['applicant_relation'],
            'deceased_name' => $old['deceased_name'],
            'deceased_address' => $old['deceased_address'],
            'pickup_location' => $old['pickup_location'],
            'destination_location' => $old['destination_location'],
            'delivery_date' => $old['delivery_date'],
            'delivery_time' => $old['delivery_time'] ?: null,
            'notes' => $old['notes'] ?: null,
            'status' => 'pending',
            'wa_group_jid' => $groupJid ?: null,
        ]);

        $record = Database::fetch('SELECT * FROM mj_requests WHERE id = ?', [$id]);
        $formattedMessage = self::formatWhatsAppMessage($record);

        // Auto-share to configured WhatsApp Group Layanan MJ
        $waSent = 0;
        $waErr = null;
        if ($groupJid !== '') {
            $waSettings = Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: [];
            $sendRes = WhatsAppBotController::sendWagwStatic($waSettings, $groupJid, $formattedMessage);
            if ($sendRes['success']) {
                $waSent = 1;
            } else {
                $waErr = (string) ($sendRes['error'] ?? 'Gagal mengirim ke Grup WA');
            }
            Database::update('mj_requests', [
                'wa_group_sent' => $waSent,
                'wa_send_error' => $waErr ? substr($waErr, 0, 250) : null,
            ], 'id = ?', [$id]);

            Database::insert('wa_messages', [
                'chat_type' => 'group',
                'chat_jid' => $groupJid,
                'sender_name' => 'Form Layanan MJ (' . $old['applicant_name'] . ')',
                'incoming_text' => '[Form Publik Layanan Mobil Jenazah #' . $code . ']',
                'reply_text' => $formattedMessage,
                'model_used' => 'Form Layanan MJ',
                'status' => $waSent ? 'outbound_manual' : 'error',
                'reason' => $waSent ? 'Terkirim otomatis ke Grup Layanan MJ' : $waErr,
            ]);
        } else {
            $waErr = 'Grup WA Layanan MJ belum dikonfigurasi di dashboard.';
            Database::update('mj_requests', ['wa_send_error' => $waErr], 'id = ?', [$id]);
        }

        $record['wa_group_sent'] = $waSent;
        $record['wa_send_error'] = $waErr;

        AuditLogger::log('mj_request_created', 'information_center', 'mj_request', (string) $id, "Permintaan Mobil Jenazah {$code} oleh {$old['applicant_name']} ({$old['pickup_location']} -> {$old['destination_location']})");

        View::render('InformationCenter/mj_public_form', [
            'pageTitle' => 'Permintaan Mobil Jenazah Terkirim — ' . $code,
            'submitted' => $record,
            'formattedMessage' => $formattedMessage,
            'errorMsg' => null,
            'old' => [],
        ], null);
    }

    /**
     * Internal Dashboard — GET /layanan-mj
     */
    public function index(Request $request): void
    {
        self::ensureTableExists();
        $statusFilter = trim((string) $request->input('status', ''));
        $sql = 'SELECT * FROM mj_requests WHERE deleted_at IS NULL';
        $params = [];
        if (in_array($statusFilter, ['pending', 'confirmed', 'dispatched', 'completed', 'cancelled'], true)) {
            $sql .= ' AND status = ?';
            $params[] = $statusFilter;
        }
        $sql .= ' ORDER BY id DESC LIMIT 100';
        $requests = Database::fetchAll($sql, $params);

        $counts = [
            'total' => (int) Database::fetchColumn('SELECT COUNT(*) FROM mj_requests WHERE deleted_at IS NULL'),
            'pending' => (int) Database::fetchColumn("SELECT COUNT(*) FROM mj_requests WHERE deleted_at IS NULL AND status = 'pending'"),
            'dispatched' => (int) Database::fetchColumn("SELECT COUNT(*) FROM mj_requests WHERE deleted_at IS NULL AND status IN ('confirmed','dispatched')"),
            'completed' => (int) Database::fetchColumn("SELECT COUNT(*) FROM mj_requests WHERE deleted_at IS NULL AND status = 'completed'"),
        ];

        View::render('InformationCenter/mj_dashboard', [
            'pageTitle' => 'Layanan Mobil Jenazah (MJ) — Form & Auto-Share Grup WA',
            'activeMenu' => 'layanan-mj',
            'breadcrumbs' => [
                ['label' => 'Communication & Media', 'url' => url('/information-center')],
                ['label' => 'Layanan Mobil Jenazah', 'url' => url('/layanan-mj')],
            ],
            'requests' => $requests,
            'counts' => $counts,
            'statusFilter' => $statusFilter,
            'targetGroupJid' => self::getTargetGroupJid(),
            'waGroups' => WhatsAppBotController::getKnownGroups(),
            'publicFormUrl' => self::publicFormUrl(),
        ]);
    }

    public function saveConfig(Request $request): void
    {
        $jid = trim((string) $request->input('mj_wa_group_jid', ''));
        $custom = trim((string) $request->input('mj_wa_group_jid_custom', ''));
        if ($custom !== '') {
            $jid = $custom;
        }

        $exists = Database::fetch("SELECT id FROM settings WHERE setting_key = 'mj_wa_group_jid' LIMIT 1");
        if ($exists) {
            Database::update('settings', ['setting_value' => $jid, 'updated_by' => Auth::id()], 'id = ?', [(int) $exists['id']]);
        } else {
            Database::insert('settings', [
                'setting_group' => 'layanan_mj',
                'setting_key' => 'mj_wa_group_jid',
                'setting_value' => $jid,
                'updated_by' => Auth::id(),
            ]);
        }

        AuditLogger::log('mj_config_updated', 'information_center', 'settings', 'mj_wa_group_jid', "Mengatur Grup WA Layanan MJ: {$jid}");
        flash('success', 'Pengaturan Grup WhatsApp Layanan Mobil Jenazah berhasil disimpan.');
        Response::redirect('/layanan-mj');
    }

    public function updateStatus(Request $request): void
    {
        $id = (int) $request->param('id');
        $status = (string) $request->input('status', 'pending');
        if (!in_array($status, ['pending', 'confirmed', 'dispatched', 'completed', 'cancelled'], true)) {
            $status = 'pending';
        }
        Database::update('mj_requests', ['status' => $status, 'handled_by' => Auth::id()], 'id = ?', [$id]);
        AuditLogger::log('mj_status_updated', 'information_center', 'mj_request', (string) $id, "Status permintaan MJ #{$id} diubah menjadi {$status}");
        flash('success', "Status permintaan berhasil diperbarui menjadi {$status}.");
        Response::redirect('/layanan-mj');
    }

    public function resendWa(Request $request): void
    {
        $id = (int) $request->param('id');
        $row = Database::fetch('SELECT * FROM mj_requests WHERE id = ? AND deleted_at IS NULL', [$id]);
        if (!$row) {
            flash('error', 'Data permintaan tidak ditemukan.');
            Response::redirect('/layanan-mj');
        }
        $groupJid = self::getTargetGroupJid();
        if ($groupJid === '') {
            flash('error', 'Pilih dan simpan Grup WA Layanan MJ terlebih dahulu.');
            Response::redirect('/layanan-mj');
        }

        $waSettings = Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: [];
        $msg = self::formatWhatsAppMessage($row);
        $res = WhatsAppBotController::sendWagwStatic($waSettings, $groupJid, $msg);

        Database::update('mj_requests', [
            'wa_group_jid' => $groupJid,
            'wa_group_sent' => $res['success'] ? 1 : 0,
            'wa_send_error' => $res['success'] ? null : substr((string) ($res['error'] ?? ''), 0, 250),
        ], 'id = ?', [$id]);

        flash($res['success'] ? 'success' : 'error', $res['success'] ? 'Permintaan Mobil Jenazah berhasil dikirim ke Grup WA Layanan MJ!' : 'Gagal mengirim WA: ' . ($res['error'] ?? 'Unknown error'));
        Response::redirect('/layanan-mj');
    }

    public static function formatWhatsAppMessage(array $r): string
    {
        $tgl = !empty($r['delivery_date']) ? format_date_id((string) $r['delivery_date']) : '-';
        $jam = trim((string) ($r['delivery_time'] ?? ''));

        $msg = "🚑 *Permintaan Mobil Jenazah* 🚑\n"
            . (!empty($r['request_code']) ? "Kode : *{$r['request_code']}*\n\n" : "\n")
            . "*Data Pemohon :*\n"
            . "Nama : {$r['applicant_name']}\n"
            . "Alamat : {$r['applicant_address']}\n"
            . "Telepon : {$r['applicant_phone']}\n"
            . "Hubungan : {$r['applicant_relation']}\n\n"
            . "*Data Jenazah :*\n"
            . "Nama : {$r['deceased_name']}\n"
            . "Alamat : {$r['deceased_address']}\n"
            . "Penjemputan : {$r['pickup_location']}\n"
            . "Tujuan : {$r['destination_location']}\n"
            . "Tanggal Pengantaran : {$tgl}\n"
            . "Jam Pengantaran : {$jam}";

        if (!empty($r['notes'])) {
            $msg .= "\nCatatan : {$r['notes']}";
        }
        return $msg;
    }
}
