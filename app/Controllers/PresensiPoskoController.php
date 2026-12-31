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
use App\Services\ExportService;
use App\Services\PresensiPoskoService;
use Throwable;

final class PresensiPoskoController
{
    private const COOKIE_NAME = 'pmi_presensi_session';

    private function setSessionCookie(string $token, int $expiryDays): void
    {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
            || str_starts_with((string) Env::get('APP_URL', ''), 'https://');

        setcookie(self::COOKIE_NAME, $token, [
            'expires' => $token === '' ? time() - 3600 : time() + (max(1, $expiryDays) * 86400),
            'path' => '/',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    private function resolveCurrentSession(): ?array
    {
        $raw = (string) ($_COOKIE[self::COOKIE_NAME] ?? '');
        if ($raw === '') {
            return null;
        }
        return PresensiPoskoService::resolveActiveSession($raw);
    }

    /**
     * Public shared link: GET /presensi
     */
    public function publicIndex(Request $request): void
    {
        PresensiPoskoService::ensureTablesExist();
        $settings = PresensiPoskoService::getSettings();
        $session = $this->resolveCurrentSession();

        $challenge = null;
        $todayLog = null;

        if ($session) {
            $todayLog = PresensiPoskoService::getTodayLog((int) $session['pegawai_id']);
        } else {
            if (!empty($_COOKIE[self::COOKIE_NAME])) {
                $this->setSessionCookie('', 0);
            }
            $challenge = PresensiPoskoService::createVerificationChallenge(
                client_ip(),
                (string) ($_SERVER['HTTP_USER_AGENT'] ?? '')
            );
        }

        View::render('PresensiPosko/public_presensi', [
            'pageTitle' => 'Presensi Petugas Piket Posko — PMI Jawa Tengah',
            'settings' => $settings,
            'session' => $session,
            'todayLog' => $todayLog,
            'challenge' => $challenge,
        ], null);
    }

    /**
     * Polling endpoint: GET /presensi/verify-status?poll_token=...
     */
    public function verifyStatus(Request $request): void
    {
        $pollToken = trim((string) $request->input('poll_token', ''));
        $res = PresensiPoskoService::pollAndClaimChallenge($pollToken);

        if (($res['status'] ?? '') === 'verified' && !empty($res['session_token'])) {
            $this->setSessionCookie((string) $res['session_token'], (int) ($res['expiry_days'] ?? 30));
            unset($res['session_token']);
        }

        Response::json($res, 200);
    }

    /**
     * 1-tap clickable link from WhatsApp reply: GET /presensi/claim/{token}
     */
    public function claimMagicLink(Request $request): void
    {
        $token = trim((string) ($request->params['token'] ?? ''));
        $res = PresensiPoskoService::claimByMagicToken(
            $token,
            client_ip(),
            (string) ($_SERVER['HTTP_USER_AGENT'] ?? '')
        );
        if (!empty($res['success']) && !empty($res['session_token'])) {
            $this->setSessionCookie((string) $res['session_token'], (int) ($res['expiry_days'] ?? 30));
        }
        Response::redirect('/presensi');
    }

    /**
     * Generate a fresh verification challenge: POST /presensi/verify-refresh
     */
    public function refreshChallenge(Request $request): void
    {
        $challenge = PresensiPoskoService::createVerificationChallenge(
            client_ip(),
            (string) ($_SERVER['HTTP_USER_AGENT'] ?? '')
        );
        Response::json(['success' => true, 'challenge' => $challenge], 200);
    }

    /**
     * Server-side geofence preview check: POST /presensi/check-location
     */
    public function checkLocation(Request $request): void
    {
        $session = $this->resolveCurrentSession();
        if (!$session) {
            Response::json(['success' => false, 'session_expired' => true, 'message' => 'Sesi verifikasi WhatsApp telah berakhir. Silakan verifikasi ulang.'], 401);
        }

        $lat = (float) $request->input('latitude', 0);
        $lng = (float) $request->input('longitude', 0);
        $acc = (float) $request->input('accuracy', -1);

        $settings = PresensiPoskoService::getSettings();
        $todayLog = PresensiPoskoService::getTodayLog((int) $session['pegawai_id']);
        $check = PresensiPoskoService::validateLocation($lat, $lng, $acc, $settings, $todayLog);

        Response::json([
            'success' => true,
            'location' => $check,
            'server_time' => date('Y-m-d H:i:s'),
        ], 200);
    }

    /**
     * Check-In endpoint: POST /presensi/checkin
     */
    public function checkIn(Request $request): void
    {
        $session = $this->resolveCurrentSession();
        if (!$session) {
            Response::json(['success' => false, 'session_expired' => true, 'message' => 'Sesi verifikasi WhatsApp tidak valid atau telah berakhir.'], 401);
        }

        $lat = (float) $request->input('latitude', 0);
        $lng = (float) $request->input('longitude', 0);
        $acc = (float) $request->input('accuracy', -1);

        $res = PresensiPoskoService::performCheckIn($session, $lat, $lng, $acc);
        Response::json($res, $res['success'] ? 200 : 422);
    }

    /**
     * Check-Out endpoint: POST /presensi/checkout
     */
    public function checkOut(Request $request): void
    {
        $session = $this->resolveCurrentSession();
        if (!$session) {
            Response::json(['success' => false, 'session_expired' => true, 'message' => 'Sesi verifikasi WhatsApp tidak valid atau telah berakhir.'], 401);
        }

        $lat = (float) $request->input('latitude', 0);
        $lng = (float) $request->input('longitude', 0);
        $acc = (float) $request->input('accuracy', -1);

        $res = PresensiPoskoService::performCheckOut($session, $lat, $lng, $acc);
        Response::json($res, $res['success'] ? 200 : 422);
    }

    /**
     * Clear current browser verification session: POST /presensi/logout-session
     */
    public function logoutSession(Request $request): void
    {
        $raw = (string) ($_COOKIE[self::COOKIE_NAME] ?? '');
        if ($raw !== '') {
            PresensiPoskoService::revokeSessionByRawToken($raw);
        }
        $this->setSessionCookie('', 0);
        Response::redirect('/presensi');
    }

    /**
     * Dedicated Webhook Endpoint for WAGW / n8n: POST /api/presensi/verify-webhook
     * Supports:
     *  - WAGW Direct HMAC (`X-WAGW-Signature: sha256=...`)
     *  - n8n Secret (`X-PMI-Webhook-Secret: ...`)
     */
    public function webhookVerify(Request $request): void
    {
        PresensiPoskoService::ensureTablesExist();
        $waSettings = Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: [];
        $hmacSecret = !empty($waSettings['wagw_hmac_secret_encrypted'])
            ? decrypt_secret((string) $waSettings['wagw_hmac_secret_encrypted'])
            : '';
        $n8nSecret = (string) Env::get('N8N_WEBHOOK_SECRET', '');

        $rawBody = (string) file_get_contents('php://input');
        $sigHeader = (string) ($_SERVER['HTTP_X_WAGW_SIGNATURE'] ?? '');
        $n8nHeader = (string) ($_SERVER['HTTP_X_PMI_WEBHOOK_SECRET'] ?? '');

        $authorized = false;
        $source = 'webhook';

        if ($n8nSecret !== '' && $n8nHeader !== '' && hash_equals($n8nSecret, $n8nHeader)) {
            $authorized = true;
            $source = 'n8n';
        } elseif ($hmacSecret !== '' && str_starts_with($sigHeader, 'sha256=')) {
            $expected = hash_hmac('sha256', $rawBody, $hmacSecret);
            if (hash_equals($expected, substr($sigHeader, 7))) {
                $authorized = true;
                $source = 'wagw';
            }
        } elseif ($hmacSecret === '' && $n8nSecret === '') {
            // Only reject if neither secret is configured? No, require at least one configured secret in production
            $authorized = false;
        }

        if (!$authorized) {
            try {
                Database::insert('presensi_verification_logs', [
                    'nomor_whatsapp' => 'unauthorized',
                    'status_verifikasi' => 'invalid_signature',
                    'sumber_verifikasi' => $source,
                    'waktu_verifikasi' => date('Y-m-d H:i:s'),
                    'keterangan' => 'Signature/Secret webhook tidak valid atau belum dikonfigurasi',
                    'ip_address' => client_ip(),
                ]);
            } catch (Throwable) {
            }
            Response::json(['success' => false, 'message' => 'Unauthorized webhook signature'], 401);
        }

        $payload = json_decode($rawBody, true);
        if (!is_array($payload)) {
            $payload = $request->body;
        }

        // Normalize both WAGW envelope (`event` + `data`) and flat n8n payload
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : $payload;
        if (!empty($data['is_group'])) {
            Response::json(['success' => true, 'ignored' => true, 'message' => 'Verifikasi hanya berlaku via chat pribadi.'], 200);
        }

        $content = trim((string) ($data['content'] ?? $data['question'] ?? $data['message'] ?? ''));
        $senderPhone = trim((string) ($data['sender'] ?? $data['sender_phone'] ?? $data['participant'] ?? ''));
        $extra = array_filter([
            (string) ($data['sender_phone'] ?? ''),
            (string) ($data['sender_pn'] ?? ''),
            (string) ($data['participant'] ?? ''),
            (string) ($data['author'] ?? ''),
        ]);

        $res = PresensiPoskoService::processWebhookVerification($senderPhone, $content, $source, $extra);

        $sendReply = filter_var($payload['send_wa_reply'] ?? true, FILTER_VALIDATE_BOOLEAN);
        if ($sendReply && !empty($res['reply_text']) && $senderPhone !== '' && $source === 'wagw') {
            WhatsAppBotController::sendWagwStatic($waSettings, $senderPhone, (string) $res['reply_text']);
        }

        Response::json($res, 200);
    }

    /**
     * Admin Dashboard: GET /posko-presensi -> GET /presensi-posko
     */
    public function adminIndex(Request $request): void
    {
        PresensiPoskoService::ensureTablesExist();
        $settings = PresensiPoskoService::getSettings();
        $today = date('Y-m-d');
        $summary = PresensiPoskoService::getDashboardSummary($today);

        $filters = [
            'q' => trim((string) $request->input('q', '')),
            'date_from' => trim((string) $request->input('date_from', $today)),
            'date_to' => trim((string) $request->input('date_to', $today)),
            'pegawai_id' => (int) $request->input('pegawai_id', 0),
            'unit' => trim((string) $request->input('unit', '')),
            'status' => trim((string) $request->input('status', '')),
            'shift_type' => trim((string) $request->input('shift_type', '')),
        ];
        $page = max(1, (int) $request->input('page', 1));
        $logsResult = PresensiPoskoService::queryLogs($filters, $page, 25);

        $employees = Database::fetchAll(
            "SELECT e.id, e.name, e.person_type, e.employment_status, e.position, e.unit_name, e.bagian_name, e.phone_wa, e.is_active,
                    COALESCE(pp.status_aktif, 0) AS petugas_aktif,
                    pp.id AS petugas_row_id
             FROM employees e
             LEFT JOIN presensi_petugas pp ON pp.pegawai_id = e.id
             WHERE e.deleted_at IS NULL AND (e.person_type IN ('pegawai', 'relawan') OR e.employment_status = 'relawan')
             ORDER BY petugas_aktif DESC, e.is_active DESC, e.person_type ASC, e.name ASC"
        );

        $activeSessions = Database::fetchAll(
            "SELECT s.*, e.name AS emp_name, e.phone_wa, e.position, e.bagian_name
             FROM presensi_sessions s
             INNER JOIN employees e ON e.id = s.pegawai_id
             WHERE s.status = 'active' AND s.revoked_at IS NULL AND s.expires_at > NOW()
             ORDER BY s.last_used_at DESC, s.id DESC LIMIT 100"
        );

        $verifLogs = Database::fetchAll(
            "SELECT vl.*, e.name AS emp_name
             FROM presensi_verification_logs vl
             LEFT JOIN employees e ON e.id = vl.pegawai_id
             ORDER BY vl.id DESC LIMIT 100"
        );

        $auditLogs = Database::fetchAll(
            "SELECT * FROM audit_logs
             WHERE module = 'presensi_posko'
             ORDER BY id DESC LIMIT 100"
        );

        $units = Database::fetchAll(
            "SELECT DISTINCT COALESCE(NULLIF(bagian_name,''), unit_name) AS unit_label
             FROM employees
             WHERE deleted_at IS NULL AND is_active = 1 AND COALESCE(NULLIF(bagian_name,''), unit_name) IS NOT NULL
             ORDER BY unit_label ASC"
        );

        $baseUrl = rtrim((string) Env::get('APP_URL', url('/')), '/');
        if ($baseUrl === '' || !str_starts_with($baseUrl, 'http')) {
            $baseUrl = 'https://virtualoffice.pmi-jateng.or.id';
        }

        View::render('PresensiPosko/admin_index', [
            'pageTitle' => 'Presensi Petugas Piket Posko — PMI Jawa Tengah',
            'activeMenu' => 'presensi-posko',
            'breadcrumbs' => [
                ['label' => 'Work Management', 'url' => url('/administration')],
                ['label' => 'Presensi Piket Posko', 'url' => url('/presensi-posko')],
            ],
            'settings' => $settings,
            'summary' => $summary,
            'filters' => $filters,
            'logsResult' => $logsResult,
            'employees' => $employees,
            'activeSessions' => $activeSessions,
            'verifLogs' => $verifLogs,
            'auditLogs' => $auditLogs,
            'units' => array_column($units, 'unit_label'),
            'publicPresensiUrl' => $baseUrl . '/presensi',
            'webhookVerifyUrl' => $baseUrl . '/api/presensi/verify-webhook',
            'waGroups' => WhatsAppBotController::getKnownGroups(),
            'shareTargets' => PresensiPoskoService::getShareTargetConfig(),
            'recapShiftConfig' => PresensiPoskoService::getRecapShiftConfig(),
            'defaultShareMessage' => PresensiPoskoService::composeShareGuideMessage($settings),
        ]);
    }

    /**
     * Save target groups or Share Presensi Link & Tata Cara to selected WA Groups/Numbers: POST /presensi-posko/share-wa
     */
    public function shareToWa(Request $request): void
    {
        $groupJids = is_array($request->body['group_jids'] ?? null) ? $request->body['group_jids'] : [];
        $manualGroups = (string) $request->input('manual_group_jids', '');
        $manualPhones = (string) $request->input('manual_phones', '');
        $message = (string) $request->input('share_message', '');
        $actionMode = (string) $request->input('action_mode', 'send');
        $adminId = (int) Auth::id();

        PresensiPoskoService::saveShareTargetConfig($groupJids, $manualGroups, $manualPhones, $adminId);
        if ($actionMode === 'save_only') {
            flash('success', 'Daftar Grup WA tujuan share link presensi berhasil disimpan.');
            Response::redirect('/presensi-posko');
        }

        $res = PresensiPoskoService::shareGuideToWa($groupJids, $manualGroups, $manualPhones, $message, $adminId);
        flash($res['success'] ? 'success' : 'error', (string) $res['message']);
        Response::redirect('/presensi-posko');
    }

    /**
     * Admin Detail & Interactive Map: GET /presensi-posko/detail/{id}
     */
    public function adminDetail(Request $request): void
    {
        PresensiPoskoService::ensureTablesExist();
        $id = (int) ($request->params['id'] ?? 0);
        $log = Database::fetch(
            "SELECT pl.*, u.name AS corrected_by_name
             FROM presensi_log pl
             LEFT JOIN users u ON u.id = pl.corrected_by
             WHERE pl.id = ? LIMIT 1",
            [$id]
        );
        if (!$log) {
            flash('error', 'Data presensi tidak ditemukan.');
            Response::redirect('/presensi-posko');
        }

        $settings = PresensiPoskoService::getSettings();
        $history = Database::fetchAll(
            "SELECT * FROM audit_logs
             WHERE module = 'presensi_posko' AND entity_type = 'presensi_log' AND entity_id = ?
             ORDER BY id DESC LIMIT 50",
            [(string) $id]
        );

        View::render('PresensiPosko/admin_detail', [
            'pageTitle' => 'Detail Presensi — ' . $log['snapshot_nama'],
            'activeMenu' => 'presensi-posko',
            'breadcrumbs' => [
                ['label' => 'Presensi Piket Posko', 'url' => url('/presensi-posko')],
                ['label' => 'Detail #' . $id, 'url' => url('/presensi-posko/detail/' . $id)],
            ],
            'log' => $log,
            'settings' => $settings,
            'history' => $history,
        ]);
    }

    /**
     * Admin Correction: POST /presensi-posko/{id}/correct
     */
    public function adminCorrect(Request $request): void
    {
        $id = (int) ($request->params['id'] ?? 0);
        $res = PresensiPoskoService::correctLog($id, $request->body, (int) Auth::id());
        flash($res['success'] ? 'success' : 'error', (string) $res['message']);
        Response::redirect('/presensi-posko/detail/' . $id);
    }

    /**
     * Save Posko & Schedule Settings: POST /presensi-posko/settings
     */
    public function saveSettings(Request $request): void
    {
        $adminId = (int) Auth::id();
        PresensiPoskoService::saveSettings($request->body, $adminId);
        $groupJids = is_array($request->body['share_group_jids'] ?? null) ? $request->body['share_group_jids'] : [];
        $manualGroups = (string) $request->input('share_manual_group_jids', '');
        $manualPhones = (string) $request->input('share_manual_phones', '');
        PresensiPoskoService::saveShareTargetConfig($groupJids, $manualGroups, $manualPhones, $adminId);
        flash('success', 'Pengaturan Posko, Geofencing, Jadwal & Grup Tujuan Share berhasil disimpan.');
        Response::redirect('/presensi-posko#tab-settings');
    }

    /**
     * Toggle employee active status in presensi_petugas: POST /presensi-posko/petugas/toggle
     */
    public function togglePetugas(Request $request): void
    {
        PresensiPoskoService::ensureTablesExist();
        $empId = (int) $request->input('pegawai_id', 0);
        $active = !empty($request->input('status_aktif')) ? 1 : 0;
        $emp = Database::fetch('SELECT id, name FROM employees WHERE id = ? AND deleted_at IS NULL LIMIT 1', [$empId]);
        if (!$emp) {
            flash('error', 'Pegawai tidak ditemukan.');
            Response::redirect('/presensi-posko#tab-petugas');
        }

        $existing = Database::fetch('SELECT id FROM presensi_petugas WHERE pegawai_id = ? LIMIT 1', [$empId]);
        if ($existing) {
            Database::update('presensi_petugas', ['status_aktif' => $active], 'id = ?', [(int) $existing['id']]);
        } else {
            Database::insert('presensi_petugas', ['pegawai_id' => $empId, 'status_aktif' => $active]);
        }

        AuditLogger::log('presensi_petugas_toggled', 'presensi_posko', 'presensi_petugas', (string) $empId, ($active ? 'Mengaktifkan' : 'Menonaktifkan') . " petugas piket {$emp['name']}");
        flash('success', "Status piket {$emp['name']} berhasil diperbarui.");
        Response::redirect('/presensi-posko#tab-petugas');
    }

    /**
     * Bulk save selected Posko picket roster: POST /presensi-posko/petugas/save-roster
     */
    public function savePetugasRoster(Request $request): void
    {
        $selectedIds = is_array($request->body['petugas_ids'] ?? null) ? $request->body['petugas_ids'] : [];
        $count = PresensiPoskoService::savePetugasRoster($selectedIds, (int) Auth::id());
        flash('success', "Daftar personil piket posko berhasil disimpan ({$count} personil aktif bertugas).");
        Response::redirect('/presensi-posko#tab-petugas');
    }

    /**
     * Quick-add Relawan into existing `employees` master table: POST /presensi-posko/petugas/add-relawan
     */
    public function storeRelawan(Request $request): void
    {
        PresensiPoskoService::ensureTablesExist();
        $name = trim((string) $request->input('name', ''));
        $position = trim((string) $request->input('position', 'Relawan Posko')) ?: 'Relawan Posko';
        $unitName = trim((string) $request->input('unit_name', 'Relawan / Posko')) ?: 'Relawan / Posko';
        $rawPhone = trim((string) $request->input('phone_wa', ''));
        $normPhone = $rawPhone !== '' ? (EmployeesController::normalizeWaPhone($rawPhone) ?? '') : '';

        if ($name === '' || $normPhone === '') {
            flash('error', 'Nama lengkap dan nomor WhatsApp Relawan wajib diisi dengan benar.');
            Response::redirect('/presensi-posko#tab-petugas');
        }

        // Prevent duplicate WhatsApp numbers across active employees/relawan
        $existingAll = Database::fetchAll('SELECT id, name, phone_wa FROM employees WHERE deleted_at IS NULL AND phone_wa IS NOT NULL AND phone_wa != ""');
        foreach ($existingAll as $ex) {
            if (EmployeesController::normalizeWaPhone((string) $ex['phone_wa']) === $normPhone) {
                flash('error', "Nomor WhatsApp {$normPhone} sudah terdaftar atas nama {$ex['name']}.");
                Response::redirect('/presensi-posko#tab-petugas');
            }
        }

        $empId = Database::insert('employees', [
            'person_type' => 'relawan',
            'unit_name' => $unitName,
            'name' => $name,
            'position' => $position,
            'employment_status' => 'relawan',
            'phone_wa' => $normPhone,
            'is_active' => 1,
            'created_by' => (int) Auth::id(),
        ]);

        Database::insert('presensi_petugas', [
            'pegawai_id' => $empId,
            'status_aktif' => 1,
            'catatan' => 'Ditambahkan dari modul Presensi Piket Posko',
        ]);

        AuditLogger::log('presensi_relawan_added', 'presensi_posko', 'employees', (string) $empId, "Menambahkan Relawan Posko: {$name} ({$normPhone})");
        flash('success', "Relawan {$name} ({$normPhone}) berhasil ditambahkan dan siap melakukan presensi.");
        Response::redirect('/presensi-posko#tab-petugas');
    }

    /**
     * Revoke browser verification session: POST /presensi-posko/sessions/{id}/revoke
     */
    public function revokeSession(Request $request): void
    {
        $sid = (int) ($request->params['id'] ?? 0);
        $ok = PresensiPoskoService::revokeSession($sid, (int) Auth::id());
        flash($ok ? 'success' : 'error', $ok ? 'Sesi verifikasi perangkat berhasil dicabut.' : 'Sesi tidak ditemukan atau sudah berakhir.');
        Response::redirect('/presensi-posko#tab-petugas');
    }

    /**
     * Export Laporan Presensi (Excel / CSV / PDF): GET /presensi-posko/export
     */
    public function exportReport(Request $request): void
    {
        $format = strtolower(trim((string) $request->input('format', 'excel')));
        $filters = [
            'q' => trim((string) $request->input('q', '')),
            'date_from' => trim((string) $request->input('date_from', date('Y-m-01'))),
            'date_to' => trim((string) $request->input('date_to', date('Y-m-d'))),
            'pegawai_id' => (int) $request->input('pegawai_id', 0),
            'unit' => trim((string) $request->input('unit', '')),
            'status' => trim((string) $request->input('status', '')),
            'shift_type' => trim((string) $request->input('shift_type', '')),
        ];

        $res = PresensiPoskoService::queryLogs($filters, 1, 500);
        $headers = ['No', 'Tanggal', 'Shift', 'Nama Petugas', 'Unit Kerja', 'No. WhatsApp', 'Check-In', 'Jarak In (m)', 'Check-Out', 'Jarak Out (m)', 'Durasi', 'Status', 'Alamat Check-In'];
        $rows = [];
        foreach ($res['rows'] as $i => $r) {
            $rows[] = [
                $i + 1,
                $r['tanggal_presensi'],
                ($r['shift_type'] ?? 'pagi') === 'malam' ? 'Shift Malam (19.00-07.00)' : 'Shift Pagi (07.00-19.00)',
                $r['snapshot_nama'],
                $r['snapshot_unit'] ?: '-',
                $r['snapshot_phone_wa'] ?: '-',
                $r['checkin_at'] ?: '-',
                $r['checkin_distance'] !== null ? number_format((float) $r['checkin_distance'], 1) : '-',
                $r['checkout_at'] ?: '-',
                $r['checkout_distance'] !== null ? number_format((float) $r['checkout_distance'], 1) : '-',
                PresensiPoskoService::formatDuration($r['duration_seconds'] !== null ? (int) $r['duration_seconds'] : null),
                $r['status'],
                $r['checkin_address'] ?: '-',
            ];
        }

        AuditLogger::log('presensi_exported', 'presensi_posko', 'presensi_log', null, "Export laporan presensi ({$format}, " . count($rows) . ' baris)');

        $fname = 'laporan_presensi_posko_' . date('Ymd_His');
        if ($format === 'csv') {
            ExportService::sendCsv($fname . '.csv', $headers, $rows);
        }
        if ($format === 'pdf') {
            $html = '<p>Periode: <strong>' . e($filters['date_from']) . '</strong> s/d <strong>' . e($filters['date_to']) . '</strong> (' . count($rows) . ' data)</p>';
            $html .= '<table><thead><tr>';
            foreach ($headers as $h) {
                $html .= '<th>' . e($h) . '</th>';
            }
            $html .= '</tr></thead><tbody>';
            foreach ($rows as $row) {
                $html .= '<tr>';
                foreach ($row as $cell) {
                    $html .= '<td>' . e((string) $cell) . '</td>';
                }
                $html .= '</tr>';
            }
            $html .= '</tbody></table>';
            ExportService::sendPrintablePdfView('Laporan Presensi Petugas Piket Posko', $html);
        }

        ExportService::sendExcel($fname . '.xls', 'Laporan Presensi Petugas Piket Posko', $headers, $rows);
    }

    /**
     * Save shift-based WA recap settings: POST /presensi-posko/recap/config
     */
    public function saveRecapShiftConfig(Request $request): void
    {
        PresensiPoskoService::saveRecapShiftConfig($request->body, (int) Auth::id());
        flash('success', 'Pengaturan Rekap Presensi per Shift ke WhatsApp berhasil disimpan.');
        Response::redirect('/presensi-posko#tab-laporan');
    }

    /**
     * Send shift-based WA recap immediately: POST /presensi-posko/recap/send
     */
    public function sendShiftRecapNow(Request $request): void
    {
        $shift = (string) $request->input('shift', 'all');
        $date = trim((string) $request->input('recap_date', date('Y-m-d'))) ?: date('Y-m-d');
        $res = PresensiPoskoService::sendShiftRecap($shift, $date, true);
        flash($res['success'] ? 'success' : 'error', (string) $res['message']);
        Response::redirect('/presensi-posko#tab-laporan');
    }
}
