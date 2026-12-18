<?php
declare(strict_types=1);

namespace App\Services;

use App\Controllers\EmployeesController;
use App\Controllers\WhatsAppBotController;
use App\Core\AuditLogger;
use App\Core\Database;
use App\Core\Env;
use PDO;

final class EofficeOpsService
{
    public const EOFFICE_URL = 'https://office.pmi-jateng.or.id';

    public static function ensureTableExists(): void
    {
        try {
            Database::fetchColumn('SELECT 1 FROM eoffice_vehicle_alerts LIMIT 1');
            Database::fetchColumn('SELECT 1 FROM eoffice_letter_alerts LIMIT 1');
        } catch (\Throwable) {
            $pdo = Database::connect();
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS eoffice_vehicle_alerts (
                    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    loan_id BIGINT UNSIGNED NOT NULL UNIQUE,
                    vehicle_name VARCHAR(180) NOT NULL,
                    license_plate VARCHAR(40) NULL,
                    borrower_name VARCHAR(150) NOT NULL,
                    destination VARCHAR(255) NULL,
                    purpose TEXT NULL,
                    start_datetime VARCHAR(64) NULL,
                    end_datetime VARCHAR(64) NULL,
                    loan_status VARCHAR(50) NULL,
                    alert_sent TINYINT(1) NOT NULL DEFAULT 0,
                    sent_at TIMESTAMP NULL,
                    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_eva_created (created_at)
                ) ENGINE=InnoDB"
            );
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS eoffice_letter_alerts (
                    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    letter_type ENUM('incoming','outgoing') NOT NULL,
                    external_id BIGINT UNSIGNED NOT NULL,
                    letter_number VARCHAR(120) NULL,
                    party_name VARCHAR(200) NULL,
                    subject VARCHAR(255) NULL,
                    ref_date VARCHAR(64) NULL,
                    alert_sent TINYINT(1) NOT NULL DEFAULT 0,
                    sent_at TIMESTAMP NULL,
                    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY uq_ela_type_ext (letter_type, external_id),
                    INDEX idx_ela_created (created_at)
                ) ENGINE=InnoDB"
            );
        }
    }

    public static function getVehicleAlertConfig(): array
    {
        $rawEn = Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'vehicle_alert_enabled' LIMIT 1");
        $enabled = ($rawEn === false || $rawEn === null || $rawEn === '') ? 0 : (int) $rawEn;

        $rawLetEn = Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'letter_alert_enabled' LIMIT 1");
        $letterEnabled = ($rawLetEn === false || $rawLetEn === null || $rawLetEn === '') ? $enabled : (int) $rawLetEn;

        $groupsRaw = (string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'vehicle_alert_group_jids' LIMIT 1") ?: '[]');
        $groups = json_decode($groupsRaw, true);
        if (!is_array($groups)) {
            $groups = [];
        }

        $phones = trim((string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'vehicle_alert_phones' LIMIT 1") ?: ''));
        $lastPoll = (string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'vehicle_alert_last_poll' LIMIT 1") ?: '');

        return [
            'enabled' => $enabled === 1,
            'letter_enabled' => $letterEnabled === 1,
            'group_jids' => array_values(array_unique(array_filter(array_map('trim', $groups)))),
            'phones_raw' => $phones,
            'last_poll' => $lastPoll,
        ];
    }

    private static function connectEoffice(): ?PDO
    {
        $dbName = trim((string) Env::get('EOFFICE_DB_NAME', ''));
        if ($dbName === '') {
            return null;
        }
        $host = trim((string) Env::get('EOFFICE_DB_HOST', (string) Env::get('DB_HOST', '127.0.0.1')));
        $port = trim((string) Env::get('EOFFICE_DB_PORT', (string) Env::get('DB_PORT', '3306')));
        $user = trim((string) Env::get('EOFFICE_DB_USER', (string) Env::get('DB_USER', '')));
        $pass = (string) Env::get('EOFFICE_DB_PASS', (string) Env::get('DB_PASS', ''));

        try {
            return new PDO("mysql:host={$host};port={$port};dbname={$dbName};charset=utf8mb4", $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_TIMEOUT => 10,
            ]);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Poll ALL E-Office real-time alerts: Surat Masuk, Surat Keluar, and Penggunaan Kendaraan.
     */
    public static function pollAllAlerts(bool $sendAlerts = true): array
    {
        $vRes = self::pollVehicleUsage($sendAlerts);
        $lRes = self::pollNewLetters($sendAlerts);

        $totalSent = (int) ($vRes['alerts_sent'] ?? 0) + (int) ($lRes['alerts_sent'] ?? 0);
        return [
            'success' => !empty($vRes['success']) || !empty($lRes['success']),
            'message' => "Cek E-Office selesai — Kendaraan baru: " . (int) ($vRes['new_count'] ?? 0)
                . " (notif: " . (int) ($vRes['alerts_sent'] ?? 0) . "), "
                . "Surat baru: " . (int) ($lRes['new_count'] ?? 0)
                . " (notif: " . (int) ($lRes['alerts_sent'] ?? 0) . ").",
            'alerts_sent' => $totalSent,
            'vehicles' => $vRes,
            'letters' => $lRes,
        ];
    }

    /**
     * Poll new Surat Masuk & Surat Keluar in E-Office and broadcast WA alerts to configured targets.
     */
    public static function pollNewLetters(bool $sendAlerts = true): array
    {
        self::ensureTableExists();
        $ePdo = self::connectEoffice();
        if (!$ePdo) {
            return ['success' => false, 'message' => 'Database E-Office belum terhubung.', 'new_count' => 0, 'alerts_sent' => 0];
        }

        $tables = array_flip($ePdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN));
        $cfg = self::getVehicleAlertConfig();
        $waSettings = Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: [];

        $isFirstSeed = ((int) Database::fetchColumn('SELECT COUNT(*) FROM eoffice_letter_alerts')) === 0;
        $newCount = 0;
        $alertsSent = 0;

        $sources = [
            'incoming' => 'letters_incoming',
            'outgoing' => 'letters_outgoing',
        ];

        foreach ($sources as $type => $tableName) {
            if (!isset($tables[$tableName])) {
                continue;
            }
            $cols = array_flip($ePdo->query("SHOW COLUMNS FROM `{$tableName}`")->fetchAll(PDO::FETCH_COLUMN));
            $dateCol = $type === 'incoming'
                ? (isset($cols['received_date']) ? 'received_date' : (isset($cols['created_at']) ? 'created_at' : (isset($cols['letter_date']) ? 'letter_date' : 'id')))
                : (isset($cols['letter_date']) ? 'letter_date' : (isset($cols['created_at']) ? 'created_at' : 'id'));
            $numCol = isset($cols['letter_number']) ? 'letter_number' : (isset($cols['nomor_surat']) ? 'nomor_surat' : "'-'");
            $partyCol = $type === 'incoming'
                ? (isset($cols['sender']) ? 'sender' : (isset($cols['pengirim']) ? 'pengirim' : "'-'"))
                : (isset($cols['recipient']) ? 'recipient' : (isset($cols['tujuan']) ? 'tujuan' : (isset($cols['kepada']) ? 'kepada' : "'-'")));
            $subjCol = isset($cols['subject']) ? 'subject' : (isset($cols['perihal']) ? 'perihal' : "'-'");

            try {
                $rows = $ePdo->query(
                    "SELECT id, {$numCol} AS letter_number, {$partyCol} AS party_name, {$subjCol} AS subject, {$dateCol} AS ref_date
                     FROM `{$tableName}` ORDER BY id DESC LIMIT 20"
                )->fetchAll() ?: [];
            } catch (\Throwable) {
                continue;
            }

            foreach ($rows as $r) {
                $extId = (int) ($r['id'] ?? 0);
                if ($extId <= 0) {
                    continue;
                }
                $existing = Database::fetch(
                    'SELECT * FROM eoffice_letter_alerts WHERE letter_type = ? AND external_id = ? LIMIT 1',
                    [$type, $extId]
                );
                if ($existing) {
                    // Retry if previously saved with alert_sent = 0 within last 24h
                    if ($sendAlerts && $cfg['letter_enabled'] && empty($existing['alert_sent'])) {
                        $createdTs = strtotime((string) ($existing['created_at'] ?? '')) ?: 0;
                        if ($createdTs === 0 || (time() - $createdTs) <= 86400) {
                            $bRes = self::broadcastLetterAlert($existing, $cfg, $waSettings);
                            if ($bRes['sent'] > 0) {
                                $alertsSent++;
                            }
                        }
                    }
                    continue;
                }

                $id = Database::insert('eoffice_letter_alerts', [
                    'letter_type' => $type,
                    'external_id' => $extId,
                    'letter_number' => mb_substr((string) ($r['letter_number'] ?? '-'), 0, 120),
                    'party_name' => mb_substr((string) ($r['party_name'] ?? '-'), 0, 200),
                    'subject' => mb_substr((string) ($r['subject'] ?? '-'), 0, 250),
                    'ref_date' => mb_substr((string) ($r['ref_date'] ?? ''), 0, 64) ?: null,
                    'alert_sent' => $isFirstSeed ? 1 : 0,
                ]);
                $newCount++;

                if ($sendAlerts && $cfg['letter_enabled'] && !$isFirstSeed) {
                    $rec = Database::fetch('SELECT * FROM eoffice_letter_alerts WHERE id = ?', [$id]);
                    if ($rec) {
                        $bRes = self::broadcastLetterAlert($rec, $cfg, $waSettings);
                        if ($bRes['sent'] > 0) {
                            $alertsSent++;
                        }
                    }
                }
            }
        }

        return ['success' => true, 'new_count' => $newCount, 'alerts_sent' => $alertsSent];
    }

    public static function broadcastLetterAlert(array $rec, ?array $cfg = null, ?array $waSettings = null): array
    {
        $cfg = $cfg ?? self::getVehicleAlertConfig();
        $waSettings = $waSettings ?? (Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: []);
        $targets = self::resolveTargets($cfg);
        if (empty($targets)) {
            return ['sent' => 0, 'errors' => ['Belum ada grup atau nomor WA tujuan yang diatur.']];
        }

        $isIn = ($rec['letter_type'] ?? 'incoming') === 'incoming';
        $title = $isIn ? '📥 *SURAT MASUK BARU — E-OFFICE PMI JATENG*' : '📤 *SURAT KELUAR BARU — E-OFFICE PMI JATENG*';
        $partyLabel = $isIn ? 'Pengirim' : 'Tujuan';
        $msg = "{$title}\n\n"
            . "• *No. Surat:* " . ($rec['letter_number'] ?: '-') . "\n"
            . "• *{$partyLabel}:* " . ($rec['party_name'] ?: '-') . "\n"
            . "• *Perihal:* " . ($rec['subject'] ?: '-') . "\n"
            . "• *Tanggal:* " . ($rec['ref_date'] ?: date('d M Y')) . "\n"
            . "• *Lihat Detail E-Office:* " . self::EOFFICE_URL . "\n\n"
            . "_Notifikasi otomatis dari E-Office PMI Provinsi Jawa Tengah._";

        $sent = 0;
        $errors = [];
        foreach ($targets as $target => $type) {
            $res = WhatsAppBotController::sendWagwStatic($waSettings, $target, $msg);
            if ($res['success']) {
                $sent++;
            } else {
                $errors[] = "{$target}: " . ($res['error'] ?? 'Gagal');
            }
            Database::insert('wa_messages', [
                'chat_type' => $type,
                'chat_jid' => $target,
                'sender_name' => $isIn ? 'Notif Surat Masuk E-Office' : 'Notif Surat Keluar E-Office',
                'incoming_text' => '[' . ($isIn ? 'Surat Masuk' : 'Surat Keluar') . ' #' . $rec['external_id'] . ']',
                'reply_text' => $msg,
                'model_used' => 'E-Office Letter Alert',
                'status' => $res['success'] ? 'outbound_manual' : 'error',
                'reason' => $res['success'] ? 'Notifikasi surat terkirim' : ($res['error'] ?? 'Gagal'),
            ]);
        }

        if ($sent > 0) {
            Database::update('eoffice_letter_alerts', ['alert_sent' => 1, 'sent_at' => date('Y-m-d H:i:s')], 'id = ?', [(int) $rec['id']]);
            AuditLogger::log('letter_alert_sent', 'administration', 'eoffice_letter_alert', (string) $rec['id'], "Notifikasi {$rec['letter_type']} #{$rec['external_id']} dikirim ke {$sent} tujuan WA");
        }
        return ['sent' => $sent, 'errors' => $errors];
    }

    /**
     * Fetch Today's Surat Masuk & Surat Keluar directly from E-Office (read-only)
     */
    public static function getTodayLetters(): array
    {
        $ePdo = self::connectEoffice();
        if (!$ePdo) {
            return ['connected' => false, 'incoming' => [], 'outgoing' => []];
        }

        $tables = array_flip($ePdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN));
        $incoming = [];
        $outgoing = [];

        if (isset($tables['letters_incoming'])) {
            $cols = array_flip($ePdo->query('SHOW COLUMNS FROM letters_incoming')->fetchAll(PDO::FETCH_COLUMN));
            $dateCol = isset($cols['received_date']) ? 'received_date' : (isset($cols['created_at']) ? 'created_at' : (isset($cols['letter_date']) ? 'letter_date' : 'id'));
            $numCol = isset($cols['letter_number']) ? 'letter_number' : (isset($cols['nomor_surat']) ? 'nomor_surat' : "'-'");
            $senderCol = isset($cols['sender']) ? 'sender' : (isset($cols['pengirim']) ? 'pengirim' : "'-'");
            $subjCol = isset($cols['subject']) ? 'subject' : (isset($cols['perihal']) ? 'perihal' : "'-'");
            $dispCol = isset($cols['disposition']) ? 'disposition' : (isset($cols['status']) ? 'status' : "'-'");

            $sql = "SELECT id, {$numCol} AS letter_number, {$senderCol} AS sender, {$subjCol} AS subject, {$dispCol} AS status, {$dateCol} AS ref_date
                    FROM letters_incoming
                    WHERE DATE({$dateCol}) = CURDATE()
                    ORDER BY id DESC LIMIT 25";
            try {
                $incoming = $ePdo->query($sql)->fetchAll() ?: [];
            } catch (\Throwable) {
            }
        }

        if (isset($tables['letters_outgoing'])) {
            $cols = array_flip($ePdo->query('SHOW COLUMNS FROM letters_outgoing')->fetchAll(PDO::FETCH_COLUMN));
            $dateCol = isset($cols['letter_date']) ? 'letter_date' : (isset($cols['created_at']) ? 'created_at' : 'id');
            $numCol = isset($cols['letter_number']) ? 'letter_number' : (isset($cols['nomor_surat']) ? 'nomor_surat' : "'-'");
            $recCol = isset($cols['recipient']) ? 'recipient' : (isset($cols['tujuan']) ? 'tujuan' : (isset($cols['kepada']) ? 'kepada' : "'-'"));
            $subjCol = isset($cols['subject']) ? 'subject' : (isset($cols['perihal']) ? 'perihal' : "'-'");
            $statCol = isset($cols['status']) ? 'status' : "'-'";

            $sql = "SELECT id, {$numCol} AS letter_number, {$recCol} AS recipient, {$subjCol} AS subject, {$statCol} AS status, {$dateCol} AS ref_date
                    FROM letters_outgoing
                    WHERE DATE({$dateCol}) = CURDATE()
                    ORDER BY id DESC LIMIT 25";
            try {
                $outgoing = $ePdo->query($sql)->fetchAll() ?: [];
            } catch (\Throwable) {
            }
        }

        return ['connected' => true, 'incoming' => $incoming, 'outgoing' => $outgoing];
    }

    /**
     * Fetch Today's Attendance / Presensi from E-Office (auto-discovers attendance/presensi table)
     */
    public static function getTodayAttendance(?string $personName = null): array
    {
        $ePdo = self::connectEoffice();
        if (!$ePdo) {
            return ['connected' => false, 'rows' => []];
        }

        $allTables = $ePdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        $attTable = null;
        foreach (['attendances', 'attendance', 'presensi', 'absensi', 'employee_attendances'] as $cand) {
            if (in_array($cand, $allTables, true)) {
                $attTable = $cand;
                break;
            }
        }
        if ($attTable === null) {
            foreach ($allTables as $t) {
                if (preg_match('/attend|presen|absen/i', (string) $t)) {
                    $attTable = (string) $t;
                    break;
                }
            }
        }
        if ($attTable === null) {
            return ['connected' => true, 'table' => null, 'rows' => []];
        }

        $cols = array_flip($ePdo->query("SHOW COLUMNS FROM `{$attTable}`")->fetchAll(PDO::FETCH_COLUMN));
        $dateCol = isset($cols['date']) ? 'a.date' : (isset($cols['attendance_date']) ? 'a.attendance_date' : (isset($cols['tanggal']) ? 'a.tanggal' : 'DATE(a.created_at)'));
        $inCol = isset($cols['check_in']) ? 'a.check_in' : (isset($cols['clock_in']) ? 'a.clock_in' : (isset($cols['jam_masuk']) ? 'a.jam_masuk' : (isset($cols['time_in']) ? 'a.time_in' : 'NULL')));
        $outCol = isset($cols['check_out']) ? 'a.check_out' : (isset($cols['clock_out']) ? 'a.clock_out' : (isset($cols['jam_pulang']) ? 'a.jam_pulang' : (isset($cols['time_out']) ? 'a.time_out' : 'NULL')));
        $statCol = isset($cols['status']) ? 'a.status' : "'Hadir'";

        $joinSql = '';
        $nameCol = "'-'";
        if (isset($cols['user_id']) && in_array('users', $allTables, true)) {
            $joinSql = 'LEFT JOIN users u ON a.user_id = u.id';
            $nameCol = "COALESCE(NULLIF(u.fullname,''), u.username)";
        } elseif (isset($cols['employee_id']) && in_array('employees', $allTables, true)) {
            $joinSql = 'LEFT JOIN employees e ON a.employee_id = e.id LEFT JOIN users u ON e.user_id = u.id';
            $nameCol = "COALESCE(NULLIF(u.fullname,''), u.username)";
        }

        $where = "DATE({$dateCol}) = CURDATE()";
        $params = [];
        if ($personName !== null && trim($personName) !== '') {
            $where .= " AND {$nameCol} LIKE ?";
            $params[] = '%' . trim($personName) . '%';
        }

        try {
            $stmt = $ePdo->prepare(
                "SELECT {$nameCol} AS emp_name, {$inCol} AS check_in, {$outCol} AS check_out, {$statCol} AS status
                 FROM `{$attTable}` a {$joinSql}
                 WHERE {$where}
                 ORDER BY {$inCol} ASC LIMIT 60"
            );
            $stmt->execute($params);
            return ['connected' => true, 'table' => $attTable, 'rows' => $stmt->fetchAll() ?: []];
        } catch (\Throwable) {
            return ['connected' => true, 'table' => $attTable, 'rows' => []];
        }
    }

    /**
     * Poll E-Office vehicle_loans and send WhatsApp alerts to configured groups & numbers for new usage.
     */
    public static function pollVehicleUsage(bool $sendAlerts = true): array
    {
        self::ensureTableExists();
        $ePdo = self::connectEoffice();
        if (!$ePdo) {
            return ['success' => false, 'message' => 'Database E-Office (EOFFICE_DB_NAME) belum terhubung.', 'new_count' => 0, 'alerts_sent' => 0];
        }

        $tables = array_flip($ePdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN));
        if (!isset($tables['vehicle_loans'])) {
            return ['success' => false, 'message' => 'Tabel vehicle_loans tidak ditemukan di database E-Office.', 'new_count' => 0, 'alerts_sent' => 0];
        }

        $vlCols = array_flip($ePdo->query('SHOW COLUMNS FROM vehicle_loans')->fetchAll(PDO::FETCH_COLUMN));
        $vCols = isset($tables['vehicles']) ? array_flip($ePdo->query('SHOW COLUMNS FROM vehicles')->fetchAll(PDO::FETCH_COLUMN)) : [];
        $uCols = isset($tables['users']) ? array_flip($ePdo->query('SHOW COLUMNS FROM users')->fetchAll(PDO::FETCH_COLUMN)) : [];

        $selects = ['vl.*'];
        $joins = [];
        if (!empty($vCols) && isset($vlCols['vehicle_id'])) {
            $joins[] = 'LEFT JOIN vehicles v ON vl.vehicle_id = v.id';
            $selects[] = (isset($vCols['name']) ? 'v.name' : "'Kendaraan'") . ' AS v_name';
            $selects[] = (isset($vCols['license_plate']) ? 'v.license_plate' : "''") . ' AS v_plate';
        } else {
            $selects[] = "'Kendaraan' AS v_name, '' AS v_plate";
        }
        if (!empty($uCols) && isset($vlCols['user_id'])) {
            $joins[] = 'LEFT JOIN users u ON vl.user_id = u.id';
            $selects[] = (isset($uCols['fullname']) ? "COALESCE(NULLIF(u.fullname,''), u.username)" : 'u.username') . ' AS u_name';
        } else {
            $selects[] = "'' AS u_name";
        }

        $sql = 'SELECT ' . implode(', ', $selects) . ' FROM vehicle_loans vl ' . implode(' ', $joins) . ' ORDER BY vl.id DESC LIMIT 30';
        $rows = $ePdo->query($sql)->fetchAll() ?: [];

        $isFirstSeed = ((int) Database::fetchColumn('SELECT COUNT(*) FROM eoffice_vehicle_alerts')) === 0;
        $cfg = self::getVehicleAlertConfig();
        $waSettings = Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: [];

        $newCount = 0;
        $alertsSent = 0;

        foreach ($rows as $r) {
            $loanId = (int) ($r['id'] ?? 0);
            if ($loanId <= 0) {
                continue;
            }

            $vName = trim((string) ($r['v_name'] ?? $r['vehicle_name'] ?? 'Kendaraan PMI'));
            $vPlate = trim((string) ($r['v_plate'] ?? $r['license_plate'] ?? ''));
            $borrower = trim((string) ($r['driver_name'] ?? $r['borrower_name'] ?? $r['u_name'] ?? 'Staf PMI'));
            $dest = trim((string) ($r['destination'] ?? $r['tujuan'] ?? $r['location'] ?? '-'));
            $purpose = trim((string) ($r['purpose'] ?? $r['keperluan'] ?? $r['description'] ?? $r['notes'] ?? '-'));
            $startDt = trim((string) ($r['start_datetime'] ?? $r['start_date'] ?? $r['loan_date'] ?? $r['borrow_date'] ?? $r['created_at'] ?? ''));
            $endDt = trim((string) ($r['end_datetime'] ?? $r['end_date'] ?? $r['return_date'] ?? ''));
            $status = trim((string) ($r['status'] ?? 'digunakan'));

            $existing = Database::fetch('SELECT * FROM eoffice_vehicle_alerts WHERE loan_id = ? LIMIT 1', [$loanId]);
            if ($existing) {
                if ($existing['loan_status'] !== $status) {
                    Database::update('eoffice_vehicle_alerts', ['loan_status' => $status], 'id = ?', [(int) $existing['id']]);
                    $existing['loan_status'] = $status;
                }
                // Retry if previously saved with alert_sent = 0 within last 24h!
                if ($sendAlerts && $cfg['enabled'] && empty($existing['alert_sent'])) {
                    $createdTs = strtotime((string) ($existing['created_at'] ?? '')) ?: 0;
                    if ($createdTs === 0 || (time() - $createdTs) <= 86400) {
                        $bRes = self::broadcastVehicleAlert($existing, $cfg, $waSettings);
                        if ($bRes['sent'] > 0) {
                            $alertsSent++;
                        }
                    }
                }
                continue;
            }

            $id = Database::insert('eoffice_vehicle_alerts', [
                'loan_id' => $loanId,
                'vehicle_name' => mb_substr($vName, 0, 180),
                'license_plate' => mb_substr($vPlate, 0, 40) ?: null,
                'borrower_name' => mb_substr($borrower, 0, 150),
                'destination' => mb_substr($dest, 0, 250) ?: null,
                'purpose' => $purpose ?: null,
                'start_datetime' => mb_substr($startDt, 0, 64) ?: null,
                'end_datetime' => mb_substr($endDt, 0, 64) ?: null,
                'loan_status' => mb_substr($status, 0, 50) ?: null,
                'alert_sent' => $isFirstSeed ? 1 : 0,
            ]);
            $newCount++;

            if ($sendAlerts && $cfg['enabled'] && !$isFirstSeed) {
                $rec = Database::fetch('SELECT * FROM eoffice_vehicle_alerts WHERE id = ?', [$id]);
                if ($rec) {
                    $bRes = self::broadcastVehicleAlert($rec, $cfg, $waSettings);
                    if ($bRes['sent'] > 0) {
                        $alertsSent++;
                    }
                }
            }
        }

        self::upsertSetting('vehicle_alert_last_poll', date('Y-m-d H:i:s'));

        return [
            'success' => true,
            'message' => "Cek kendaraan E-Office selesai: {$newCount} penggunaan baru, {$alertsSent} notifikasi WA terkirim.",
            'new_count' => $newCount,
            'alerts_sent' => $alertsSent,
        ];
    }

    public static function broadcastVehicleAlert(array $rec, ?array $cfg = null, ?array $waSettings = null): array
    {
        $cfg = $cfg ?? self::getVehicleAlertConfig();
        $waSettings = $waSettings ?? (Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: []);
        $targets = self::resolveTargets($cfg);

        if (empty($targets)) {
            return ['sent' => 0, 'errors' => ['Belum ada grup atau nomor WA tujuan yang diatur.']];
        }

        $msg = self::formatVehicleWhatsApp($rec);
        $sent = 0;
        $errors = [];

        foreach ($targets as $target => $type) {
            $res = WhatsAppBotController::sendWagwStatic($waSettings, $target, $msg);
            if ($res['success']) {
                $sent++;
            } else {
                $errors[] = "{$target}: " . ($res['error'] ?? 'Gagal');
            }
            Database::insert('wa_messages', [
                'chat_type' => $type,
                'chat_jid' => $target,
                'sender_name' => 'Notifikasi Kendaraan E-Office',
                'incoming_text' => '[Kendaraan #' . $rec['loan_id'] . ': ' . $rec['vehicle_name'] . ']',
                'reply_text' => $msg,
                'model_used' => 'E-Office Vehicle Alert',
                'status' => $res['success'] ? 'outbound_manual' : 'error',
                'reason' => $res['success'] ? 'Notifikasi kendaraan terkirim' : ($res['error'] ?? 'Gagal'),
            ]);
        }

        if ($sent > 0) {
            Database::update('eoffice_vehicle_alerts', ['alert_sent' => 1, 'sent_at' => date('Y-m-d H:i:s')], 'id = ?', [(int) $rec['id']]);
            AuditLogger::log('vehicle_alert_sent', 'administration', 'eoffice_vehicle_alert', (string) $rec['id'], "Notifikasi kendaraan {$rec['vehicle_name']} ({$rec['license_plate']}) dikirim ke {$sent} tujuan WA");
        }

        return ['sent' => $sent, 'errors' => $errors];
    }

    public static function formatVehicleWhatsApp(array $r): string
    {
        $plate = !empty($r['license_plate']) ? " (*{$r['license_plate']}*)" : '';
        $waktu = trim((string) ($r['start_datetime'] ?? '')) . (!empty($r['end_datetime']) ? ' s/d ' . $r['end_datetime'] : '');
        return "🚗 *INFORMASI PENGGUNAAN KENDARAAN — PMI JATENG* 🚗\n\n"
            . "• *Kendaraan:* {$r['vehicle_name']}{$plate}\n"
            . "• *Pengguna / Peminjam:* {$r['borrower_name']}\n"
            . "• *Tujuan:* " . ($r['destination'] ?: '-') . "\n"
            . "• *Keperluan:* " . ($r['purpose'] ?: '-') . "\n"
            . "• *Waktu:* " . ($waktu ?: '-') . "\n"
            . "• *Status:* " . strtoupper((string) ($r['loan_status'] ?: 'DIGUNAKAN')) . "\n"
            . "• *Lihat Detail E-Office:* " . self::EOFFICE_URL . "\n\n"
            . "_Notifikasi otomatis dari E-Office PMI Provinsi Jawa Tengah._";
    }

    public static function isLettersOrVehicleQuery(string $text): bool
    {
        return (bool) preg_match(
            '/\b(surat\s+masuk|surat\s+keluar|surat\s+hari\s+ini|rekap\s+surat|penggunaan\s+kendaraan|kendaraan\s+dipakai|peminjaman\s+kendaraan|kendaraan\s+hari\s+ini|mobil\s+dinas|presensi|absensi|absen\s+hari\s+ini|yang\s+hadir\s+hari\s+ini|kehadiran)\b/iu',
            $text
        );
    }

    public static function answerWhatsAppQuery(string $query, ?array $senderEmployee = null): ?string
    {
        if (!self::isLettersOrVehicleQuery($query)) {
            return null;
        }
        $low = mb_strtolower($query);

        // A. Presensi / Absensi Hari Ini
        if (preg_match('/presensi|absensi|absen|kehadiran|yang\s+hadir/i', $low)) {
            $askSelf = (bool) preg_match('/\b(saya|aku|gue|pribadi)\b/i', $low);
            $filterName = ($askSelf && !empty($senderEmployee['name'])) ? (string) $senderEmployee['name'] : null;
            $att = self::getTodayAttendance($filterName);
            if (!$att['connected']) {
                return 'Maaf, koneksi ke database E-Office belum dikonfigurasi.';
            }
            $rows = $att['rows'];
            $tgl = date('d M Y');
            if (empty($rows)) {
                $who = $filterName ? " untuk *{$filterName}*" : '';
                return "🕒 *Informasi Presensi Hari Ini ({$tgl})*\n\nBelum ada catatan presensi{$who} hari ini di E-Office.\n🔗 " . self::EOFFICE_URL;
            }
            $lines = [];
            foreach (array_slice($rows, 0, 30) as $i => $r) {
                $in = !empty($r['check_in']) ? substr((string) $r['check_in'], -8, 5) : '-';
                $out = !empty($r['check_out']) ? substr((string) $r['check_out'], -8, 5) : '-';
                $lines[] = ($i + 1) . ". *{$r['emp_name']}* — Masuk: {$in}" . ($out !== '-' ? " | Pulang: {$out}" : '') . " ({$r['status']})";
            }
            $more = count($rows) > 30 ? "\n\n_(Menampilkan 30 dari " . count($rows) . " pegawai)_" : '';
            $hdr = $filterName ? "🕒 *Presensi Hari Ini — {$filterName} ({$tgl}):*\n\n" : "🕒 *Rekap Presensi Hari Ini ({$tgl} — " . count($rows) . " hadir):*\n\n";
            return $hdr . implode("\n", $lines) . $more . "\n\n🔗 Lihat detail di E-Office: " . self::EOFFICE_URL;
        }

        // B. Penggunaan Kendaraan
        if (preg_match('/kendaraan|mobil\s+dinas/i', $low)) {
            self::pollVehicleUsage(false);
            $rows = Database::fetchAll('SELECT * FROM eoffice_vehicle_alerts ORDER BY loan_id DESC LIMIT 8');
            if (empty($rows)) {
                return "🚗 *Informasi Penggunaan Kendaraan (E-Office)*\n\nBelum ada catatan penggunaan kendaraan terbaru.\n🔗 " . self::EOFFICE_URL;
            }
            $lines = [];
            foreach ($rows as $i => $r) {
                $plate = !empty($r['license_plate']) ? " ({$r['license_plate']})" : '';
                $lines[] = ($i + 1) . ". *{$r['vehicle_name']}*{$plate}\n"
                    . "   👤 {$r['borrower_name']} | 📍 " . ($r['destination'] ?: '-') . "\n"
                    . "   🕒 " . ($r['start_datetime'] ?: '-') . " | Status: *" . strtoupper((string) ($r['loan_status'] ?: '-')) . "*";
            }
            return "🚗 *Penggunaan Kendaraan Terbaru — E-Office PMI Jateng*\n\n" . implode("\n\n", $lines) . "\n\n🔗 Lihat detail di E-Office: " . self::EOFFICE_URL;
        }

        // C. Surat Masuk & Surat Keluar Hari Ini
        $data = self::getTodayLetters();
        if (!$data['connected']) {
            return 'Maaf, koneksi ke database E-Office belum dikonfigurasi.';
        }

        $askIn = str_contains($low, 'masuk');
        $askOut = str_contains($low, 'keluar');
        if (!$askIn && !$askOut) {
            $askIn = true;
            $askOut = true;
        }

        $tgl = date('d M Y');
        $parts = [];

        if ($askIn) {
            $cnt = count($data['incoming']);
            if ($cnt === 0) {
                $parts[] = "📥 *Surat Masuk Hari Ini ({$tgl}):* *0 surat*";
            } else {
                $lines = array_map(fn($s, $i) => ($i + 1) . ". *{$s['subject']}*\n   No: {$s['letter_number']} | Dari: {$s['sender']}", $data['incoming'], array_keys($data['incoming']));
                $parts[] = "📥 *Surat Masuk Hari Ini ({$tgl} — {$cnt} surat):*\n" . implode("\n", $lines);
            }
        }

        if ($askOut) {
            $cnt = count($data['outgoing']);
            if ($cnt === 0) {
                $parts[] = "📤 *Surat Keluar Hari Ini ({$tgl}):* *0 surat*";
            } else {
                $lines = array_map(fn($s, $i) => ($i + 1) . ". *{$s['subject']}*\n   No: {$s['letter_number']} | Tujuan: {$s['recipient']}", $data['outgoing'], array_keys($data['outgoing']));
                $parts[] = "📤 *Surat Keluar Hari Ini ({$tgl} — {$cnt} surat):*\n" . implode("\n", $lines);
            }
        }

        return implode("\n\n", $parts) . "\n\n🔗 Lihat detail di E-Office: " . self::EOFFICE_URL . "\n_Sumber: E-Office PMI Provinsi Jawa Tengah._";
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

    public static function upsertSetting(string $key, string $val, ?int $userId = null): void
    {
        $exists = Database::fetch('SELECT id FROM settings WHERE setting_key = ? LIMIT 1', [$key]);
        if ($exists) {
            Database::update('settings', ['setting_value' => $val, 'updated_by' => $userId], 'id = ?', [(int) $exists['id']]);
        } else {
            Database::insert('settings', [
                'setting_group' => 'eoffice_ops',
                'setting_key' => $key,
                'setting_value' => $val,
                'updated_by' => $userId,
            ]);
        }
    }
}
