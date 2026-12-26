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
    public const BASE_FEE_LUAR_KOTA = 50000;
    public const RATE_PER_KM = 7500;

    public static function ensureTableExists(): void
    {
        try {
            Database::fetchColumn('SELECT applicant_ktp_path, claim_token, service_area, total_cost FROM mj_requests LIMIT 1');
            return;
        } catch (\Throwable) {
            $pdo = Database::connect();
            $sql = @file_get_contents(BASE_PATH . '/database/migrations/006_mj_requests.sql');
            if ($sql) {
                $pdo->exec($sql);
            }
            $extraCols = [
                'claim_token' => 'VARCHAR(64) NULL UNIQUE AFTER request_code',
                'applicant_ktp_path' => 'VARCHAR(255) NULL AFTER applicant_relation',
                'service_area' => "ENUM('dalam_kota','luar_kota') NOT NULL DEFAULT 'dalam_kota' AFTER delivery_time",
                'distance_km' => 'DECIMAL(8,1) NOT NULL DEFAULT 0.0 AFTER service_area',
                'base_fee' => 'INT UNSIGNED NOT NULL DEFAULT 0 AFTER distance_km',
                'distance_fee' => 'INT UNSIGNED NOT NULL DEFAULT 0 AFTER base_fee',
                'toll_fee' => 'INT UNSIGNED NOT NULL DEFAULT 0 AFTER distance_fee',
                'ferry_other_fee' => 'INT UNSIGNED NOT NULL DEFAULT 0 AFTER toll_fee',
                'total_cost' => 'INT UNSIGNED NOT NULL DEFAULT 0 AFTER ferry_other_fee',
                'piket_notified_count' => 'INT UNSIGNED NOT NULL DEFAULT 0 AFTER wa_send_error',
                'assigned_officer_name' => 'VARCHAR(150) NULL AFTER piket_notified_count',
                'assigned_officer_phone' => 'VARCHAR(40) NULL AFTER assigned_officer_name',
                'assigned_at' => 'TIMESTAMP NULL AFTER assigned_officer_phone',
            ];
            foreach ($extraCols as $col => $def) {
                $exists = Database::fetch(
                    "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mj_requests' AND COLUMN_NAME = ?",
                    [$col]
                );
                if (!$exists) {
                    $pdo->exec("ALTER TABLE mj_requests ADD COLUMN `{$col}` {$def}");
                }
            }
        }
    }

    public static function publicFormUrl(): string
    {
        $base = rtrim((string) Env::get('APP_URL', url('/')), '/');
        return $base . '/layanan/mobil-jenazah';
    }

    public static function claimUrl(string $token, string $name = '', string $phone = ''): string
    {
        $base = rtrim((string) Env::get('APP_URL', url('/')), '/');
        $u = $base . '/layanan/mobil-jenazah/claim/' . urlencode($token);
        $qs = [];
        if ($name !== '') {
            $qs['name'] = $name;
        }
        if ($phone !== '') {
            $qs['phone'] = $phone;
        }
        return !empty($qs) ? $u . '?' . http_build_query($qs) : $u;
    }

    public static function getTargetGroupJid(): string
    {
        return trim((string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'mj_wa_group_jid' LIMIT 1") ?: ''));
    }

    public static function getPiketConfig(): array
    {
        $idsRaw = (string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'mj_piket_employee_ids' LIMIT 1") ?: '[]');
        $ids = json_decode($idsRaw, true);
        if (!is_array($ids)) {
            $ids = [];
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        $extra = trim((string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'mj_piket_extra_phones' LIMIT 1") ?: ''));
        return ['employee_ids' => $ids, 'extra_phones' => $extra];
    }

    /**
     * Resolve all active on-duty Posko officers (name + normalized phone)
     */
    public static function getPiketRecipients(): array
    {
        $cfg = self::getPiketConfig();
        $recipients = [];

        if (!empty($cfg['employee_ids'])) {
            $placeholders = implode(',', array_fill(0, count($cfg['employee_ids']), '?'));
            $emps = Database::fetchAll(
                "SELECT id, name, phone_wa FROM employees WHERE id IN ({$placeholders}) AND deleted_at IS NULL AND phone_wa IS NOT NULL AND phone_wa != ''",
                $cfg['employee_ids']
            );
            foreach ($emps as $e) {
                $norm = EmployeesController::normalizeWaPhone((string) $e['phone_wa']);
                if ($norm) {
                    $recipients[$norm] = ['name' => (string) $e['name'], 'phone' => $norm];
                }
            }
        }

        if ($cfg['extra_phones'] !== '') {
            $lines = preg_split('/[\r\n,;]+/', $cfg['extra_phones']) ?: [];
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                // Support "Nama: 0812xxx" or just "0812xxx"
                $name = 'Personil Posko';
                $rawPhone = $line;
                if (str_contains($line, ':')) {
                    [$n, $p] = explode(':', $line, 2);
                    $name = trim($n) ?: $name;
                    $rawPhone = trim($p);
                }
                $norm = EmployeesController::normalizeWaPhone($rawPhone);
                if ($norm && !isset($recipients[$norm])) {
                    $recipients[$norm] = ['name' => $name, 'phone' => $norm];
                }
            }
        }

        return array_values($recipients);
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
            'service_area' => (($b['service_area'] ?? 'dalam_kota') === 'luar_kota') ? 'luar_kota' : 'dalam_kota',
            'distance_km' => max(0.0, (float) str_replace(',', '.', (string) ($b['distance_km'] ?? '0'))),
            'use_toll' => !empty($b['use_toll']) ? 1 : 0,
            'toll_fee' => max(0, (int) preg_replace('/[^0-9]/', '', (string) ($b['toll_fee'] ?? '0'))),
            'use_ferry' => !empty($b['use_ferry']) ? 1 : 0,
            'ferry_other_fee' => max(0, (int) preg_replace('/[^0-9]/', '', (string) ($b['ferry_other_fee'] ?? '0'))),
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

        // Verify Anti-Bot Captcha
        if (!\App\Core\Captcha::verify('mj_public', $b)) {
            View::render('InformationCenter/mj_public_form', [
                'pageTitle' => 'Formulir Permintaan Mobil Jenazah',
                'submitted' => null,
                'error' => 'Verifikasi keamanan (Captcha) salah atau kadaluarsa. Silakan hitung ulang dan kirim kembali.',
                'old' => $old,
            ], null);
            return;
        }

        // Validate & upload KTP Pemohon (required)
        $ktpPath = null;
        $ktpFile = $request->files['applicant_ktp'] ?? null;
        if (!$ktpFile || ($ktpFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            $missing[] = 'Foto KTP Pemohon';
        } elseif (($ktpFile['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            View::render('InformationCenter/mj_public_form', [
                'pageTitle' => 'Formulir Permintaan Mobil Jenazah',
                'submitted' => null,
                'formattedMessage' => null,
                'errorMsg' => 'Gagal mengunggah file KTP Pemohon. Silakan coba lagi.',
                'old' => $old,
            ], null);
            return;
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

        // Save KTP file securely
        if ($ktpFile && !empty($ktpFile['tmp_name'])) {
            if ((int) ($ktpFile['size'] ?? 0) > 5 * 1024 * 1024) {
                View::render('InformationCenter/mj_public_form', [
                    'pageTitle' => 'Formulir Permintaan Mobil Jenazah',
                    'submitted' => null,
                    'formattedMessage' => null,
                    'errorMsg' => 'Ukuran file KTP maksimal 5 MB.',
                    'old' => $old,
                ], null);
                return;
            }
            $mime = '';
            if (function_exists('finfo_open')) {
                $finfo = @finfo_open(FILEINFO_MIME_TYPE);
                if ($finfo) {
                    $mime = (string) @finfo_file($finfo, $ktpFile['tmp_name']);
                    @finfo_close($finfo);
                }
            } elseif (function_exists('mime_content_type')) {
                $mime = (string) @mime_content_type($ktpFile['tmp_name']);
            }
            $allowedMimes = [
                'image/jpeg' => 'jpg',
                'image/jpg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
                'application/pdf' => 'pdf',
            ];
            $ext = $allowedMimes[$mime] ?? '';
            if ($ext === '') {
                $rawExt = strtolower(pathinfo((string) ($ktpFile['name'] ?? ''), PATHINFO_EXTENSION));
                if (in_array($rawExt, ['jpg', 'jpeg', 'png', 'webp', 'pdf'], true)) {
                    $ext = $rawExt === 'jpeg' ? 'jpg' : $rawExt;
                }
            }
            if ($ext === '') {
                View::render('InformationCenter/mj_public_form', [
                    'pageTitle' => 'Formulir Permintaan Mobil Jenazah',
                    'submitted' => null,
                    'formattedMessage' => null,
                    'errorMsg' => 'Format KTP harus berupa foto (JPG, PNG, WEBP) atau PDF.',
                    'old' => $old,
                ], null);
                return;
            }

            $uploadDir = BASE_PATH . '/public/uploads/mj_ktp';
            if (!is_dir($uploadDir)) {
                @mkdir($uploadDir, 0755, true);
            }
            $fileName = 'ktp_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
            if (move_uploaded_file($ktpFile['tmp_name'], $uploadDir . '/' . $fileName)) {
                $ktpPath = 'uploads/mj_ktp/' . $fileName;
            }
        }

        $seq = (int) Database::fetchColumn('SELECT COUNT(*) FROM mj_requests WHERE DATE(created_at) = CURDATE()') + 1;
        $code = 'MJ-' . date('Ymd') . '-' . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
        $claimToken = bin2hex(random_bytes(16));
        $groupJid = self::getTargetGroupJid();

        // Server-side tariff calculation (Dalam Kota = Gratis; Luar Kota = 50.000 + km*7.500 + tol + kapal/lainnya)
        $serviceArea = $old['service_area'];
        $distanceKm = 0.0;
        $baseFee = 0;
        $distanceFee = 0;
        $tollFee = 0;
        $ferryOtherFee = 0;
        $totalCost = 0;
        if ($serviceArea === 'luar_kota') {
            $distanceKm = round((float) $old['distance_km'], 1);
            $baseFee = self::BASE_FEE_LUAR_KOTA;
            $distanceFee = (int) round($distanceKm * self::RATE_PER_KM);
            $tollFee = !empty($old['use_toll']) ? (int) $old['toll_fee'] : 0;
            $ferryOtherFee = !empty($old['use_ferry']) ? (int) $old['ferry_other_fee'] : 0;
            $totalCost = $baseFee + $distanceFee + $tollFee + $ferryOtherFee;
        }

        $id = Database::insert('mj_requests', [
            'request_code' => $code,
            'claim_token' => $claimToken,
            'applicant_name' => $old['applicant_name'],
            'applicant_address' => $old['applicant_address'],
            'applicant_phone' => $old['applicant_phone'],
            'applicant_relation' => $old['applicant_relation'],
            'applicant_ktp_path' => $ktpPath,
            'deceased_name' => $old['deceased_name'],
            'deceased_address' => $old['deceased_address'],
            'pickup_location' => $old['pickup_location'],
            'destination_location' => $old['destination_location'],
            'delivery_date' => $old['delivery_date'],
            'delivery_time' => $old['delivery_time'] ?: null,
            'service_area' => $serviceArea,
            'distance_km' => $distanceKm,
            'base_fee' => $baseFee,
            'distance_fee' => $distanceFee,
            'toll_fee' => $tollFee,
            'ferry_other_fee' => $ferryOtherFee,
            'total_cost' => $totalCost,
            'notes' => $old['notes'] ?: null,
            'status' => 'pending',
            'wa_group_jid' => $groupJid ?: null,
        ]);

        $record = Database::fetch('SELECT * FROM mj_requests WHERE id = ?', [$id]);
        $formattedMessage = self::formatWhatsAppMessage($record);
        $waSettings = Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: [];

        // 1. Auto-share to configured WhatsApp Group Layanan MJ
        $waSent = 0;
        $waErr = null;
        if ($groupJid !== '') {
            $groupMsg = $formattedMessage . "\n\n👨‍🚒 *Konfirmasi Kesediaan Petugas Posko:*\n" . self::claimUrl($claimToken);
            $sendRes = WhatsAppBotController::sendWagwStatic($waSettings, $groupJid, $groupMsg);
            if ($sendRes['success']) {
                $waSent = 1;
            } else {
                $waErr = (string) ($sendRes['error'] ?? 'Gagal mengirim ke Grup WA');
            }

            Database::insert('wa_messages', [
                'chat_type' => 'group',
                'chat_jid' => $groupJid,
                'sender_name' => 'Form Layanan MJ (' . $old['applicant_name'] . ')',
                'incoming_text' => '[Form Publik Layanan Mobil Jenazah #' . $code . ']',
                'reply_text' => $groupMsg,
                'model_used' => 'Form Layanan MJ',
                'status' => $waSent ? 'outbound_manual' : 'error',
                'reason' => $waSent ? 'Terkirim otomatis ke Grup Layanan MJ' : $waErr,
            ]);
        } else {
            $waErr = 'Grup WA Layanan MJ belum dikonfigurasi di dashboard.';
        }

        // 2. Auto-share Japri to all on-duty Posko Piket officers to ask who is ready to serve
        $piketNotified = self::notifyPiketOfficers($record, $waSettings);

        Database::update('mj_requests', [
            'wa_group_sent' => $waSent,
            'wa_send_error' => $waErr ? substr($waErr, 0, 250) : null,
            'piket_notified_count' => $piketNotified,
        ], 'id = ?', [$id]);

        $record['wa_group_sent'] = $waSent;
        $record['wa_send_error'] = $waErr;
        $record['piket_notified_count'] = $piketNotified;

        AuditLogger::log('mj_request_created', 'information_center', 'mj_request', (string) $id, "Permintaan Mobil Jenazah {$code} oleh {$old['applicant_name']} (notifikasi piket: {$piketNotified} personil)");

        View::render('InformationCenter/mj_public_form', [
            'pageTitle' => 'Permintaan Mobil Jenazah Terkirim — ' . $code,
            'submitted' => $record,
            'formattedMessage' => $formattedMessage,
            'errorMsg' => null,
            'old' => [],
        ], null);
    }

    /**
     * Public 1-Click Posko Piket Acceptance Page — GET /layanan/mobil-jenazah/claim/{token}
     */
    public function claimForm(Request $request): void
    {
        self::ensureTableExists();
        $token = trim((string) $request->param('token', ''));
        $record = $token !== '' ? Database::fetch('SELECT * FROM mj_requests WHERE claim_token = ? AND deleted_at IS NULL LIMIT 1', [$token]) : null;
        if (!$record) {
            Response::html('<div style="font-family:sans-serif;padding:40px;text-align:center;"><h3>Link Permintaan Tidak Ditemukan</h3><p>Pastikan link yang Anda buka benar.</p></div>', 404);
        }

        View::render('InformationCenter/mj_claim', [
            'pageTitle' => 'Konfirmasi Petugas Posko — ' . $record['request_code'],
            'record' => $record,
            'prefillName' => trim((string) $request->input('name', '')),
            'prefillPhone' => trim((string) $request->input('phone', '')),
            'claimedNow' => false,
            'errorMsg' => null,
        ], null);
    }

    /**
     * Submit Officer Readiness — POST /layanan/mobil-jenazah/claim/{token}
     */
    public function submitClaim(Request $request): void
    {
        self::ensureTableExists();
        $token = trim((string) $request->param('token', ''));
        $record = $token !== '' ? Database::fetch('SELECT * FROM mj_requests WHERE claim_token = ? AND deleted_at IS NULL LIMIT 1', [$token]) : null;
        if (!$record) {
            Response::html('<div style="font-family:sans-serif;padding:40px;text-align:center;"><h3>Link Permintaan Tidak Ditemukan</h3></div>', 404);
        }

        $officerName = trim((string) $request->input('officer_name', ''));
        $officerPhone = trim((string) $request->input('officer_phone', ''));
        if ($officerName === '') {
            View::render('InformationCenter/mj_claim', [
                'pageTitle' => 'Konfirmasi Petugas Posko — ' . $record['request_code'],
                'record' => $record,
                'prefillName' => $officerName,
                'prefillPhone' => $officerPhone,
                'claimedNow' => false,
                'errorMsg' => 'Nama petugas wajib diisi.',
            ], null);
            return;
        }

        // Prevent duplicate claim if already claimed
        if (!empty($record['assigned_officer_name'])) {
            View::render('InformationCenter/mj_claim', [
                'pageTitle' => 'Sudah Diambil Petugas — ' . $record['request_code'],
                'record' => $record,
                'prefillName' => $officerName,
                'prefillPhone' => $officerPhone,
                'claimedNow' => false,
                'errorMsg' => "Permintaan ini sudah diambil oleh {$record['assigned_officer_name']}.",
            ], null);
            return;
        }

        $now = date('Y-m-d H:i:s');
        Database::update('mj_requests', [
            'assigned_officer_name' => $officerName,
            'assigned_officer_phone' => $officerPhone ?: null,
            'assigned_at' => $now,
            'status' => 'confirmed',
        ], 'id = ?', [(int) $record['id']]);

        $record['assigned_officer_name'] = $officerName;
        $record['assigned_officer_phone'] = $officerPhone;
        $record['assigned_at'] = $now;
        $record['status'] = 'confirmed';

        // Announce to Grup WA Layanan MJ that a Posko officer has accepted the duty!
        $groupJid = self::getTargetGroupJid();
        if ($groupJid !== '') {
            $waSettings = Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: [];
            $announce = "✅ *PETUGAS POSKO SIAP BERTUGAS* 🚑\n\n"
                . "Kode : *{$record['request_code']}*\n"
                . "Jenazah : *{$record['deceased_name']}*\n"
                . "Rute : {$record['pickup_location']} → *{$record['destination_location']}*\n\n"
                . "👨‍🚒 *Petugas Bertugas:* *{$officerName}*" . ($officerPhone ? " ({$officerPhone})" : '') . "\n"
                . "🕒 Dikonfirmasi: " . date('d M Y, H:i') . " WIB";
            WhatsAppBotController::sendWagwStatic($waSettings, $groupJid, $announce);
        }

        AuditLogger::log('mj_officer_claimed', 'information_center', 'mj_request', (string) $record['id'], "Petugas Posko {$officerName} menyatakan bersedia untuk {$record['request_code']}");

        View::render('InformationCenter/mj_claim', [
            'pageTitle' => 'Konfirmasi Berhasil — ' . $record['request_code'],
            'record' => $record,
            'prefillName' => $officerName,
            'prefillPhone' => $officerPhone,
            'claimedNow' => true,
            'errorMsg' => null,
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

        $staffList = Database::fetchAll(
            "SELECT id, name, person_type, phone_wa, unit_name, bagian_name, seksi_name
             FROM employees
             WHERE deleted_at IS NULL AND is_active = 1 AND person_type IN ('pegawai', 'relawan') AND phone_wa IS NOT NULL AND phone_wa != ''
             ORDER BY FIELD(person_type, 'relawan', 'pegawai'), name ASC"
        );

        View::render('InformationCenter/mj_dashboard', [
            'pageTitle' => 'Layanan Mobil Jenazah (MJ) — Form, KTP & Posko Piket',
            'activeMenu' => 'layanan-mj',
            'breadcrumbs' => [
                ['label' => 'Communication & Media', 'url' => url('/information-center')],
                ['label' => 'Layanan Mobil Jenazah', 'url' => url('/layanan-mj')],
            ],
            'requests' => $requests,
            'counts' => $counts,
            'statusFilter' => $statusFilter,
            'targetGroupJid' => self::getTargetGroupJid(),
            'piketConfig' => self::getPiketConfig(),
            'staffList' => $staffList,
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

        self::upsertSetting('mj_wa_group_jid', $jid);

        // Save on-duty Posko Piket personnel if submitted
        if (array_key_exists('piket_form_submitted', $request->body)) {
            $empIds = array_values(array_unique(array_filter(array_map('intval', (array) ($request->body['piket_employee_ids'] ?? [])))));
            $extraPhones = trim((string) ($request->body['piket_extra_phones'] ?? ''));
            self::upsertSetting('mj_piket_employee_ids', json_encode($empIds));
            self::upsertSetting('mj_piket_extra_phones', $extraPhones);
        }

        AuditLogger::log('mj_config_updated', 'information_center', 'settings', 'mj_wa_group_jid', "Memperbarui konfigurasi Grup WA & Personil Posko Piket MJ");
        flash('success', 'Pengaturan Grup WA & Personil Posko Piket Layanan Mobil Jenazah berhasil disimpan.');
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

    public function delete(Request $request): void
    {
        $id = (int) $request->param('id');
        $row = Database::fetch('SELECT request_code, deceased_name FROM mj_requests WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($row) {
            Database::update('mj_requests', ['deleted_at' => date('Y-m-d H:i:s')], 'id = ?', [$id]);
            AuditLogger::log('mj_request_deleted', 'information_center', 'mj_request', (string) $id, "Menghapus permintaan MJ {$row['request_code']} ({$row['deceased_name']})");
            flash('success', "Permintaan {$row['request_code']} berhasil dihapus.");
        } else {
            flash('error', 'Data permintaan tidak ditemukan.');
        }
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
        if (empty($row['claim_token'])) {
            $row['claim_token'] = bin2hex(random_bytes(16));
            Database::update('mj_requests', ['claim_token' => $row['claim_token']], 'id = ?', [$id]);
        }

        $groupJid = self::getTargetGroupJid();
        $waSettings = Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: [];
        $msg = self::formatWhatsAppMessage($row) . "\n\n👨‍🚒 *Konfirmasi Kesediaan Petugas Posko:*\n" . self::claimUrl((string) $row['claim_token']);

        $okGroup = false;
        $errMsg = '';
        if ($groupJid !== '') {
            $res = WhatsAppBotController::sendWagwStatic($waSettings, $groupJid, $msg);
            $okGroup = (bool) $res['success'];
            $errMsg = (string) ($res['error'] ?? '');
            Database::update('mj_requests', [
                'wa_group_jid' => $groupJid,
                'wa_group_sent' => $okGroup ? 1 : 0,
                'wa_send_error' => $okGroup ? null : substr($errMsg, 0, 250),
            ], 'id = ?', [$id]);
        }

        $piketCount = self::notifyPiketOfficers($row, $waSettings);
        if ($piketCount > 0) {
            Database::update('mj_requests', ['piket_notified_count' => $piketCount], 'id = ?', [$id]);
        }

        if ($okGroup || $piketCount > 0) {
            flash('success', "Terkirim! Grup WA MJ: " . ($okGroup ? 'OK' : 'Belum diatur') . " | Notifikasi Personil Piket: {$piketCount} orang.");
        } else {
            flash('error', 'Gagal mengirim WA: ' . ($errMsg ?: 'Grup WA MJ & Personil Piket belum diatur.'));
        }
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

        if (($r['service_area'] ?? 'dalam_kota') === 'luar_kota') {
            $rp = fn(int $n): string => 'Rp ' . number_format($n, 0, ',', '.');
            $km = rtrim(rtrim(number_format((float) ($r['distance_km'] ?? 0), 1, ',', '.'), '0'), ',');
            $msg .= "\n\n*Rincian Biaya (Luar Kota - Berbayar) :*\n"
                . "Tarif Dasar : " . $rp((int) ($r['base_fee'] ?? self::BASE_FEE_LUAR_KOTA)) . "\n"
                . "Jarak Tempuh : {$km} km × Rp 7.500 = " . $rp((int) ($r['distance_fee'] ?? 0)) . "\n"
                . "Biaya Tol : " . ((int) ($r['toll_fee'] ?? 0) > 0 ? $rp((int) $r['toll_fee']) : 'Tidak / Rp 0') . "\n"
                . "Biaya Kapal / Lainnya : " . ((int) ($r['ferry_other_fee'] ?? 0) > 0 ? $rp((int) $r['ferry_other_fee']) : 'Tidak / Rp 0') . "\n"
                . "*Estimasi Total Biaya : " . $rp((int) ($r['total_cost'] ?? 0)) . "*";
        } else {
            $msg .= "\n\n*Jenis Layanan :* Dalam Kota (*GRATIS / Rp 0*)";
        }

        if (!empty($r['notes'])) {
            $msg .= "\nCatatan : {$r['notes']}";
        }
        if (!empty($r['applicant_ktp_path'])) {
            $base = rtrim((string) Env::get('APP_URL', url('/')), '/');
            $msg .= "\n🪪 KTP Pemohon : {$base}/" . ltrim((string) $r['applicant_ktp_path'], '/');
        }
        return $msg;
    }

    private static function notifyPiketOfficers(array $record, array $waSettings): int
    {
        $recipients = self::getPiketRecipients();
        if (empty($recipients) || empty($record['claim_token'])) {
            return 0;
        }

        $baseMsg = self::formatWhatsAppMessage($record);
        $sent = 0;
        foreach ($recipients as $rcp) {
            $claimLink = self::claimUrl((string) $record['claim_token'], $rcp['name'], $rcp['phone']);
            $piketMsg = "🔔 *PANGGILAN TUGAS POSKO PIKET — LAYANAN MJ*\n"
                . "Halo *{$rcp['name']}*, ada permintaan Mobil Jenazah baru:\n\n"
                . $baseMsg . "\n\n"
                . "Apakah Anda bersedia menjadi petugas pengantaran ini?\n"
                . "✅ *Klik untuk menyatakan BERSEDIA:*\n{$claimLink}";

            $res = WhatsAppBotController::sendWagwStatic($waSettings, $rcp['phone'], $piketMsg);
            if ($res['success']) {
                $sent++;
            }
            Database::insert('wa_messages', [
                'chat_type' => 'private',
                'sender_phone' => $rcp['phone'],
                'sender_name' => 'Piket Posko: ' . $rcp['name'],
                'chat_jid' => $rcp['phone'],
                'incoming_text' => '[Notifikasi Piket Posko #' . ($record['request_code'] ?? '') . ']',
                'reply_text' => $piketMsg,
                'model_used' => 'Notifikasi Piket MJ',
                'status' => $res['success'] ? 'outbound_manual' : 'error',
                'reason' => $res['success'] ? 'Terkirim ke personil piket' : ($res['error'] ?? 'Gagal'),
            ]);
        }
        return $sent;
    }

    private static function upsertSetting(string $key, string $val): void
    {
        $exists = Database::fetch('SELECT id FROM settings WHERE setting_key = ? LIMIT 1', [$key]);
        if ($exists) {
            Database::update('settings', ['setting_value' => $val, 'updated_by' => Auth::id()], 'id = ?', [(int) $exists['id']]);
        } else {
            Database::insert('settings', [
                'setting_group' => 'layanan_mj',
                'setting_key' => $key,
                'setting_value' => $val,
                'updated_by' => Auth::id(),
            ]);
        }
    }
}
