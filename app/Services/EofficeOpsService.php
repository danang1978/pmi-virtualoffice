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
                ? self::buildCoalesceCol($cols, ['sender', 'pengirim', 'sender_name', 'asal_surat', 'from_whom', 'dari'])
                : self::buildCoalesceCol($cols, ['recipient', 'destination', 'tujuan', 'kepada', 'penerima', 'recipient_name', 'to_whom', 'target', 'addressed_to', 'instansi_tujuan', 'send_to', 'sent_to', 'receiver']);
            $subjCol = self::buildCoalesceCol($cols, ['subject', 'perihal', 'title', 'judul']);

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
        $rawDate = trim((string) ($rec['ref_date'] ?? ''));
        $tglFormatted = format_date_id($rawDate !== '' ? $rawDate : date('Y-m-d'));
        $msg = "{$title}\n\n"
            . "• *No. Surat:* " . ($rec['letter_number'] ?: '-') . "\n"
            . "• *{$partyLabel}:* " . ($rec['party_name'] ?: '-') . "\n"
            . "• *Perihal:* " . ($rec['subject'] ?: '-') . "\n"
            . "• *Tanggal:* {$tglFormatted}\n"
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
            $recCol = self::buildCoalesceCol($cols, ['recipient', 'destination', 'tujuan', 'kepada', 'penerima', 'recipient_name', 'to_whom', 'target', 'addressed_to', 'instansi_tujuan', 'send_to', 'sent_to', 'receiver']);
            $subjCol = self::buildCoalesceCol($cols, ['subject', 'perihal', 'title', 'judul']);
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
        $joinSql = '';
        $nameCol = "'-'";
        if (isset($cols['user_id']) && in_array('users', $allTables, true)) {
            $joinSql = 'LEFT JOIN users u ON a.user_id = u.id';
            $nameCol = "COALESCE(NULLIF(u.fullname,''), u.username)";
        } elseif (isset($cols['employee_id']) && in_array('employees', $allTables, true)) {
            $joinSql = 'LEFT JOIN employees e ON a.employee_id = e.id LEFT JOIN users u ON e.user_id = u.id';
            $nameCol = "COALESCE(NULLIF(u.fullname,''), u.username)";
        }

        // Schema A (E-Office PMI Jateng): event rows with `type` ('masuk'/'pulang') & `log_time`
        if (isset($cols['type']) && isset($cols['log_time'])) {
            $where = 'DATE(a.log_time) = CURDATE()';
            $params = [];
            if ($personName !== null && trim($personName) !== '') {
                $where .= " AND {$nameCol} LIKE ?";
                $params[] = '%' . trim($personName) . '%';
            }
            $sql = "SELECT a.user_id, {$nameCol} AS emp_name,
                           COALESCE(
                               MIN(CASE WHEN LOWER(a.type) IN ('masuk','in','check_in','datang') THEN a.log_time END),
                               MIN(CASE WHEN LOWER(a.type) NOT IN ('pulang','out','check_out','keluar') THEN a.log_time END)
                           ) AS check_in,
                           MAX(CASE WHEN LOWER(a.type) IN ('pulang','out','check_out','keluar') THEN a.log_time END) AS check_out,
                           GROUP_CONCAT(DISTINCT a.type SEPARATOR ',') AS types_raw,
                           GROUP_CONCAT(DISTINCT a.status SEPARATOR ',') AS statuses_raw,
                           COALESCE(
                               MAX(CASE WHEN LOWER(a.type) IN ('masuk','in','check_in','datang') THEN NULLIF(a.status,'') END),
                               MAX(NULLIF(a.status,'')),
                               'Hadir'
                           ) AS status
                    FROM `{$attTable}` a {$joinSql}
                    WHERE {$where}
                    GROUP BY a.user_id, emp_name
                    ORDER BY check_in ASC, emp_name ASC LIMIT 120";
        } else {
            // Schema B fallback: single row with check_in / check_out columns
            $dateCol = isset($cols['date']) ? 'a.date' : (isset($cols['attendance_date']) ? 'a.attendance_date' : (isset($cols['tanggal']) ? 'a.tanggal' : 'DATE(a.created_at)'));
            $inCol = isset($cols['check_in']) ? 'a.check_in' : (isset($cols['clock_in']) ? 'a.clock_in' : (isset($cols['jam_masuk']) ? 'a.jam_masuk' : (isset($cols['time_in']) ? 'a.time_in' : 'NULL')));
            $outCol = isset($cols['check_out']) ? 'a.check_out' : (isset($cols['clock_out']) ? 'a.clock_out' : (isset($cols['jam_pulang']) ? 'a.jam_pulang' : (isset($cols['time_out']) ? 'a.time_out' : 'NULL')));
            $statCol = isset($cols['status']) ? 'a.status' : "'Hadir'";
            $where = "DATE({$dateCol}) = CURDATE()";
            $params = [];
            if ($personName !== null && trim($personName) !== '') {
                $where .= " AND {$nameCol} LIKE ?";
                $params[] = '%' . trim($personName) . '%';
            }
            $sql = "SELECT {$nameCol} AS emp_name, {$inCol} AS check_in, {$outCol} AS check_out, {$statCol} AS status
                    FROM `{$attTable}` a {$joinSql}
                    WHERE {$where}
                    ORDER BY {$inCol} ASC LIMIT 100";
        }

        try {
            $stmt = $ePdo->prepare($sql);
            $stmt->execute($params);
            $rawPresent = $stmt->fetchAll() ?: [];

            // Fetch today's Dinas Luar details (destination & event_name) from business_trips
            $todayTrips = self::getBusinessTrips('today', 50);
            $tripByUid = [];
            $tripByName = [];
            foreach (($todayTrips['today'] ?? []) as $tr) {
                foreach (($tr['members'] ?? []) as $mem) {
                    $mUid = (int) ($mem['user_id'] ?? 0);
                    $mName = mb_strtolower(trim((string) ($mem['name'] ?? '')));
                    if ($mUid > 0 && !isset($tripByUid[$mUid])) {
                        $tripByUid[$mUid] = $tr;
                    }
                    if ($mName !== '' && !isset($tripByName[$mName])) {
                        $tripByName[$mName] = $tr;
                    }
                }
            }

            // Separate Dinas Luar (DL) from regular Hadir
            $presentRows = [];
            $dlRows = [];
            $allAccountedNames = [];
            $dlSeenNames = [];
            foreach ($rawPresent as $pr) {
                $k = mb_strtolower(trim((string) ($pr['emp_name'] ?? '')));
                $uid = (int) ($pr['user_id'] ?? 0);
                if ($k !== '') {
                    $allAccountedNames[$k] = true;
                }
                $stStr = trim((string) ($pr['status'] ?? ''));
                $combinedFlags = trim($stStr . ' ' . (string) ($pr['types_raw'] ?? '') . ' ' . (string) ($pr['statuses_raw'] ?? ''));
                if (preg_match('/\b(dl|dinas[\s_\-]*luar)\b/i', $combinedFlags)) {
                    $pr['status'] = 'Dinas Luar (DL)';
                    $tr = ($uid > 0 && isset($tripByUid[$uid])) ? $tripByUid[$uid] : ($tripByName[$k] ?? null);
                    $pr['destination'] = $tr['destination'] ?? '';
                    $pr['event_name'] = $tr['event_name'] ?? '';
                    $pr['nomor_st'] = $tr['nomor_st'] ?? '';
                    $pr['start_date'] = $tr['start_date'] ?? '';
                    $pr['end_date'] = $tr['end_date'] ?? '';
                    $dlRows[] = $pr;
                    if ($k !== '') {
                        $dlSeenNames[$k] = true;
                    }
                } else {
                    $presentRows[] = $pr;
                }
            }

            // Also include approved business_trips members for today who haven't been logged in attendances yet
            foreach (($todayTrips['today'] ?? []) as $tr) {
                foreach (($tr['members'] ?? []) as $mem) {
                    $mNameRaw = trim((string) ($mem['name'] ?? ''));
                    $mKey = mb_strtolower($mNameRaw);
                    if ($mKey === '' || isset($allAccountedNames[$mKey]) || isset($dlSeenNames[$mKey])) {
                        continue;
                    }
                    if ($personName !== null && trim($personName) !== '' && !str_contains($mKey, mb_strtolower(trim($personName)))) {
                        continue;
                    }
                    $allAccountedNames[$mKey] = true;
                    $dlSeenNames[$mKey] = true;
                    $dlRows[] = [
                        'user_id' => (int) ($mem['user_id'] ?? 0),
                        'emp_name' => $mNameRaw,
                        'check_in' => null,
                        'check_out' => null,
                        'status' => 'Dinas Luar (DL)',
                        'destination' => $tr['destination'] ?? '',
                        'event_name' => $tr['event_name'] ?? '',
                        'nomor_st' => $tr['nomor_st'] ?? '',
                        'start_date' => $tr['start_date'] ?? '',
                        'end_date' => $tr['end_date'] ?? '',
                    ];
                }
            }

            // Compute active Staf/Pegawai who have NOT checked in today (excluding both Hadir and DL)
            $absentRows = [];
            if ($personName === null) {
                $activeStaff = Database::fetchAll(
                    "SELECT name, position, unit_name, bagian_name
                     FROM employees
                     WHERE deleted_at IS NULL AND is_active = 1 AND person_type = 'pegawai'
                     ORDER BY name ASC"
                );
                foreach ($activeStaff as $st) {
                    $k = mb_strtolower(trim((string) $st['name']));
                    if (!isset($allAccountedNames[$k])) {
                        $absentRows[] = $st;
                    }
                }
            }

            return ['connected' => true, 'table' => $attTable, 'rows' => $presentRows, 'dl' => $dlRows, 'absent' => $absentRows];
        } catch (\Throwable) {
            return ['connected' => true, 'table' => $attTable, 'rows' => [], 'dl' => [], 'absent' => []];
        }
    }

    /**
     * Fetch Dinas Luar (business_trips + business_trip_members) from E-Office with Tujuan & Acara.
     */
    public static function getBusinessTrips(string $scope = 'all', int $limit = 30): array
    {
        $ePdo = self::connectEoffice();
        if (!$ePdo) {
            return ['connected' => false, 'today' => [], 'upcoming' => [], 'recent' => [], 'all' => []];
        }

        try {
            $tables = array_flip($ePdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN));
            if (!isset($tables['business_trips'])) {
                return ['connected' => true, 'today' => [], 'upcoming' => [], 'recent' => [], 'all' => []];
            }

            $where = "COALESCE(LOWER(bt.status), '') NOT IN ('rejected', 'cancelled', 'ditolak', 'dibatalkan', 'draft')
                      AND COALESCE(LOWER(bt.trip_type), '') != 'berita'";
            if ($scope === 'today') {
                $where .= ' AND CURDATE() BETWEEN bt.start_date AND COALESCE(bt.end_date, bt.start_date)';
            } else {
                $where .= ' AND COALESCE(bt.end_date, bt.start_date) >= DATE_SUB(CURDATE(), INTERVAL 14 DAY)';
            }

            $lim = max(1, min(100, $limit));
            $sql = "SELECT bt.id, bt.user_id, bt.start_date, bt.end_date, bt.destination, bt.event_name,
                           bt.reason, bt.status, bt.trip_type, bt.nomor_surat, bt.nomor_st, bt.nomor_sppd,
                           bt.tujuan_1, bt.tujuan_2, bt.tujuan_3, bt.alat_transportasi, bt.applicant_status,
                           bt.dasar_penugasan,
                           COALESCE(NULLIF(u.fullname,''), u.username) AS applicant_name
                    FROM business_trips bt
                    LEFT JOIN users u ON bt.user_id = u.id
                    WHERE {$where}
                    ORDER BY
                        CASE
                            WHEN CURDATE() BETWEEN bt.start_date AND COALESCE(bt.end_date, bt.start_date) THEN 0
                            WHEN bt.start_date > CURDATE() THEN 1
                            ELSE 2
                        END ASC,
                        bt.start_date DESC, bt.id DESC
                    LIMIT {$lim}";
            $trips = $ePdo->query($sql)->fetchAll() ?: [];

            // Fetch members for all returned trips in one query
            $membersByTrip = [];
            if (!empty($trips) && isset($tables['business_trip_members'])) {
                $ids = array_values(array_filter(array_map(fn($t) => (int) ($t['id'] ?? 0), $trips)));
                if (!empty($ids)) {
                    $inClause = implode(',', $ids);
                    $mSql = "SELECT m.business_trip_id, m.user_id, m.role_type, m.status,
                                    COALESCE(NULLIF(u.fullname,''), u.username) AS member_name
                             FROM business_trip_members m
                             LEFT JOIN users u ON m.user_id = u.id
                             WHERE m.business_trip_id IN ({$inClause})
                               AND COALESCE(LOWER(m.status), 'active') NOT IN ('cancelled', 'inactive', 'dibatalkan')
                             ORDER BY m.id ASC";
                    foreach (($ePdo->query($mSql)->fetchAll() ?: []) as $mr) {
                        $tid = (int) $mr['business_trip_id'];
                        $membersByTrip[$tid][] = $mr;
                    }
                }
            }

            $todayStr = date('Y-m-d');
            $today = [];
            $upcoming = [];
            $recent = [];
            $all = [];

            foreach ($trips as $t) {
                $tid = (int) $t['id'];
                // Clean destination (combine destination or tujuan_1..3)
                $destParts = [];
                foreach (['destination', 'tujuan_1', 'tujuan_2', 'tujuan_3'] as $dk) {
                    $dv = trim(str_replace('*', '', (string) ($t[$dk] ?? '')));
                    if ($dv !== '' && !in_array($dv, $destParts, true)) {
                        $destParts[] = $dv;
                    }
                }
                $destText = !empty($destParts) ? implode(' → ', array_slice($destParts, 0, 3)) : '-';
                $eventText = trim(str_replace('*', '', (string) (($t['event_name'] ?? '') ?: ($t['reason'] ?? '-'))));

                // Combine & deduplicate applicant + members
                $memMap = [];
                $appStatus = strtolower(trim((string) ($t['applicant_status'] ?? 'active')));
                $appUid = (int) ($t['user_id'] ?? 0);
                $appName = trim((string) ($t['applicant_name'] ?? ''));
                if ($appName !== '' && !in_array($appStatus, ['cancelled', 'dibatalkan', 'inactive'], true)) {
                    $memMap[$appUid > 0 ? 'u' . $appUid : 'n' . mb_strtolower($appName)] = [
                        'user_id' => $appUid,
                        'name' => $appName,
                        'role' => 'pemohon',
                    ];
                }
                foreach (($membersByTrip[$tid] ?? []) as $mr) {
                    $mUid = (int) ($mr['user_id'] ?? 0);
                    $mName = trim((string) ($mr['member_name'] ?? ''));
                    if ($mName === '') {
                        continue;
                    }
                    $mKey = $mUid > 0 ? 'u' . $mUid : 'n' . mb_strtolower($mName);
                    if (!isset($memMap[$mKey])) {
                        $memMap[$mKey] = [
                            'user_id' => $mUid,
                            'name' => $mName,
                            'role' => (string) ($mr['role_type'] ?? 'anggota'),
                        ];
                    }
                }
                $members = array_values($memMap);
                $memberNames = array_map(fn($m) => $m['name'], $members);

                $startDate = (string) ($t['start_date'] ?? '');
                $endDate = (string) (($t['end_date'] ?? '') ?: $startDate);
                $phase = 'past';
                if ($startDate <= $todayStr && $endDate >= $todayStr) {
                    $phase = 'today';
                } elseif ($startDate > $todayStr) {
                    $phase = 'upcoming';
                }

                $item = [
                    'id' => $tid,
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'destination' => $destText,
                    'event_name' => $eventText,
                    'nomor_st' => trim((string) (($t['nomor_st'] ?? '') ?: ($t['nomor_surat'] ?? ''))),
                    'nomor_sppd' => trim((string) ($t['nomor_sppd'] ?? '')),
                    'dasar_penugasan' => trim((string) ($t['dasar_penugasan'] ?? '')),
                    'transport' => trim((string) ($t['alat_transportasi'] ?? '')),
                    'status' => trim((string) ($t['status'] ?? 'approved')),
                    'members' => $members,
                    'member_names' => $memberNames,
                    'phase' => $phase,
                ];

                $all[] = $item;
                if ($phase === 'today') {
                    $today[] = $item;
                } elseif ($phase === 'upcoming') {
                    $upcoming[] = $item;
                } else {
                    $recent[] = $item;
                }
            }

            return ['connected' => true, 'today' => $today, 'upcoming' => $upcoming, 'recent' => $recent, 'all' => $all];
        } catch (\Throwable) {
            return ['connected' => true, 'today' => [], 'upcoming' => [], 'recent' => [], 'all' => []];
        }
    }

    /**
     * Poll E-Office logbooks (pemakaian harian kendaraan) and send WhatsApp alerts to configured groups & numbers for new usage.
     */
    public static function pollVehicleUsage(bool $sendAlerts = true): array
    {
        self::ensureTableExists();
        $ePdo = self::connectEoffice();
        if (!$ePdo) {
            return ['success' => false, 'message' => 'Database E-Office (EOFFICE_DB_NAME) belum terhubung.', 'new_count' => 0, 'alerts_sent' => 0];
        }

        $tables = array_flip($ePdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN));
        if (!isset($tables['logbooks'])) {
            return ['success' => false, 'message' => 'Tabel logbooks tidak ditemukan di database E-Office.', 'new_count' => 0, 'alerts_sent' => 0];
        }

        $sql = 'SELECT id, vehicle_name, license_plate, driver_name, destination, purpose, description, log_date, date_end, time_start, time_end, total_km, status, created_at
                FROM logbooks
                ORDER BY id DESC LIMIT 30';
        $rows = $ePdo->query($sql)->fetchAll() ?: [];

        // If previously seeded from old vehicle_loans (e.g. loan_id <= 20 while logbooks are > 100), clear stale rows once
        $maxExistingId = (int) (Database::fetchColumn('SELECT COALESCE(MAX(loan_id), 0) FROM eoffice_vehicle_alerts') ?: 0);
        $minFetchedId = !empty($rows) ? (int) min(array_column($rows, 'id')) : 0;
        if ($maxExistingId > 0 && $minFetchedId > $maxExistingId) {
            Database::execute('DELETE FROM eoffice_vehicle_alerts');
        }

        $isFirstSeed = ((int) Database::fetchColumn('SELECT COUNT(*) FROM eoffice_vehicle_alerts')) === 0;
        $cfg = self::getVehicleAlertConfig();
        $waSettings = Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: [];

        $newCount = 0;
        $alertsSent = 0;

        foreach ($rows as $r) {
            $logId = (int) ($r['id'] ?? 0);
            if ($logId <= 0) {
                continue;
            }

            $vName = trim((string) ($r['vehicle_name'] ?? 'Kendaraan PMI'));
            $vPlate = trim((string) ($r['license_plate'] ?? ''));
            $driver = trim((string) ($r['driver_name'] ?? 'Staf PMI'));
            $dest = trim((string) ($r['destination'] ?? '-'));
            $purpose = trim((string) (($r['purpose'] ?? '') ?: ($r['description'] ?? '-')));
            $startDt = trim((string) ($r['log_date'] ?? '') . ' ' . substr((string) ($r['time_start'] ?? ''), 0, 5));
            $rawTimeEnd = trim((string) ($r['time_end'] ?? ''));
            $hasReturned = ($rawTimeEnd !== '' && $rawTimeEnd !== '00:00:00' && $rawTimeEnd !== '00:00');
            $endDt = $hasReturned
                ? trim((string) (($r['date_end'] ?? '') ?: ($r['log_date'] ?? '')) . ' ' . substr($rawTimeEnd, 0, 5))
                : '';
            $kmInfo = ((int) ($r['total_km'] ?? 0)) > 0 ? ' (' . (int) $r['total_km'] . ' km)' : '';
            $rawStatus = strtolower(trim((string) ($r['status'] ?? '')));
            if ($hasReturned || in_array($rawStatus, ['returned', 'completed', 'selesai', 'kembali'], true)) {
                $status = 'Kembali' . $kmInfo;
            } else {
                $status = 'Sedang Digunakan';
            }

            $existing = Database::fetch('SELECT * FROM eoffice_vehicle_alerts WHERE loan_id = ? LIMIT 1', [$logId]);
            if ($existing) {
                if ($existing['loan_status'] !== $status || $existing['end_datetime'] !== ($endDt ?: null)) {
                    Database::update('eoffice_vehicle_alerts', [
                        'loan_status' => mb_substr($status, 0, 50),
                        'end_datetime' => mb_substr($endDt, 0, 64) ?: null,
                    ], 'id = ?', [(int) $existing['id']]);
                    $existing['loan_status'] = $status;
                    $existing['end_datetime'] = $endDt;
                }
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
                'loan_id' => $logId,
                'vehicle_name' => mb_substr($vName, 0, 180),
                'license_plate' => mb_substr($vPlate, 0, 40) ?: null,
                'borrower_name' => mb_substr($driver, 0, 150),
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
            'message' => "Cek logbook kendaraan E-Office selesai: {$newCount} pemakaian baru, {$alertsSent} notifikasi WA terkirim.",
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
        $startStr = !empty($r['start_datetime']) ? format_date_id((string) $r['start_datetime'], true) : '-';
        $endStr = !empty($r['end_datetime']) ? format_date_id((string) $r['end_datetime'], true) : '';
        $waktu = $startStr . ($endStr !== '' ? ' s/d ' . $endStr : '');
        return "🚗 *INFORMASI PENGGUNAAN KENDARAAN — PMI JATENG* 🚗\n\n"
            . "• *Kendaraan:* {$r['vehicle_name']}{$plate}\n"
            . "• *Digunakan oleh:* {$r['borrower_name']}\n"
            . "• *Acara / Keperluan:* " . ($r['purpose'] ?: '-') . "\n"
            . "• *Tujuan:* " . ($r['destination'] ?: '-') . "\n"
            . "• *Waktu:* " . ($waktu ?: '-') . "\n"
            . "• *Status:* " . strtoupper((string) ($r['loan_status'] ?: 'DIGUNAKAN')) . "\n"
            . "• *Lihat Detail E-Office:* " . self::EOFFICE_URL . "\n\n"
            . "_Notifikasi otomatis dari E-Office PMI Provinsi Jawa Tengah._";
    }

    public static function isLettersOrVehicleQuery(string $text): bool
    {
        return (bool) preg_match(
            '/\b(surat\s+masuk|surat\s+keluar|surat\s+hari\s+ini|rekap\s+surat|penggunaan\s+kendaraan|kendaraan\s+(yang\s+)?(dipakai|digunakan)|data\s+kendaraan|logbook\s+kendaraan|peminjaman\s+kendaraan|kendaraan\s+hari\s+ini|mobil\s+(dinas|dipakai|digunakan)|presensi|absensi|absen\s+hari\s+ini|yang\s+hadir\s+hari\s+ini|tidak\s+hadir|belum\s+hadir|kehadiran|dinas\s+luar|perjalanan\s+dinas|sppd|surat\s+tugas|yang\s+dl|data\s+dl|jadwal\s+dl|daftar\s+dl|dl\s+hari\s+ini)\b/iu',
            $text
        );
    }

    public static function answerWhatsAppQuery(string $query, ?array $senderEmployee = null): ?string
    {
        if (!self::isLettersOrVehicleQuery($query)) {
            return null;
        }
        $low = mb_strtolower($query);

        // A. Presensi / Absensi Hari Ini & Data Dinas Luar (DL)
        if (preg_match('/presensi|absensi|absen|kehadiran|yang\s+hadir|tidak\s+hadir|belum\s+hadir|dinas\s+luar|perjalanan\s+dinas|sppd|surat\s+tugas|\bdl\b/i', $low)) {
            $askSelf = (bool) preg_match('/\b(saya|aku|gue|pribadi)\b/i', $low);
            $askAbsentOnly = (bool) preg_match('/\b(tidak\s+presensi|belum\s+presensi|tidak\s+absen|belum\s+absen|tidak\s+hadir|belum\s+hadir|bolos|alpha)\b/i', $low);
            $askDlOnly = (bool) preg_match('/\b(dinas\s+luar|perjalanan\s+dinas|sppd|surat\s+tugas|yang\s+dl|data\s+dl|jadwal\s+dl|daftar\s+dl|dl\s+hari\s+ini)\b/i', $low)
                && !preg_match('/presensi|absensi|absen/i', $low);
            $filterName = ($askSelf && !empty($senderEmployee['name'])) ? (string) $senderEmployee['name'] : null;
            $tgl = format_date_id(date('Y-m-d'));

            // 1. Khusus Data Dinas Luar (DL) — lengkap dengan Tujuan, Acara & Personil
            if ($askDlOnly && !$askSelf) {
                $trips = self::getBusinessTrips('all', 25);
                if (!$trips['connected']) {
                    return 'Maaf, koneksi ke database E-Office belum dikonfigurasi.';
                }
                $todayTrips = $trips['today'] ?? [];
                $upcomingTrips = $trips['upcoming'] ?? [];
                $recentTrips = $trips['recent'] ?? [];

                $fmtTrip = function (array $t, int $idx): string {
                    $tglRange = ($t['start_date'] === $t['end_date'] || empty($t['end_date']))
                        ? format_date_id($t['start_date'])
                        : format_date_id($t['start_date']) . ' s/d ' . format_date_id($t['end_date']);
                    $personil = !empty($t['member_names']) ? implode(', ', $t['member_names']) : '-';
                    $stLine = !empty($t['nomor_st']) ? "\n   📄 No. ST: {$t['nomor_st']}" : '';
                    return ($idx + 1) . ". *{$t['event_name']}*\n"
                        . "   📍 *Tujuan:* {$t['destination']}\n"
                        . "   📅 *Tanggal:* {$tglRange}\n"
                        . "   👥 *Personil:* {$personil}{$stLine}";
                };

                $parts = [];
                if (!empty($todayTrips)) {
                    $lines = array_map($fmtTrip, $todayTrips, array_keys($todayTrips));
                    $parts[] = "🧳 *Dinas Luar (DL) Sedang Berlangsung Hari Ini ({$tgl} — " . count($todayTrips) . " kegiatan):*\n\n" . implode("\n\n", $lines);
                } else {
                    $parts[] = "🧳 *Dinas Luar (DL) Hari Ini ({$tgl}):*\nTidak ada jadwal Dinas Luar yang berlangsung hari ini.";
                }

                if (!empty($upcomingTrips)) {
                    $upSlice = array_slice($upcomingTrips, 0, 8);
                    $upLines = array_map($fmtTrip, $upSlice, array_keys($upSlice));
                    $parts[] = "🗓️ *Dinas Luar Akan Datang (" . count($upcomingTrips) . " kegiatan):*\n\n" . implode("\n\n", $upLines);
                } elseif (empty($todayTrips) && !empty($recentTrips)) {
                    $recSlice = array_slice($recentTrips, 0, 5);
                    $recLines = array_map($fmtTrip, $recSlice, array_keys($recSlice));
                    $parts[] = "🕘 *Dinas Luar Terbaru (14 Hari Terakhir):*\n\n" . implode("\n\n", $recLines);
                }

                return implode("\n\n", $parts) . "\n\n🔗 Lihat detail di E-Office: " . self::EOFFICE_URL;
            }

            $att = self::getTodayAttendance($filterName);
            if (!$att['connected']) {
                return 'Maaf, koneksi ke database E-Office belum dikonfigurasi.';
            }
            $rows = $att['rows'] ?? [];
            $dlRows = $att['dl'] ?? [];
            $absent = $att['absent'] ?? [];

            $fmtTime = function ($raw): string {
                $s = trim((string) ($raw ?? ''));
                if ($s === '' || $s === '00:00:00') {
                    return '-';
                }
                if (preg_match('/(\d{2}:\d{2})/', $s, $m)) {
                    return $m[1];
                }
                return $s;
            };

            // 2. Khusus daftar Tidak / Belum Presensi
            if ($askAbsentOnly && !$askSelf) {
                if (empty($absent)) {
                    return "✅ *Semua Pegawai Aktif Sudah Presensi / DL Hari Ini ({$tgl})!*";
                }
                $aLines = array_map(
                    fn($a, $i) => ($i + 1) . ". *{$a['name']}*" . (!empty($a['position']) ? " ({$a['position']})" : ''),
                    array_slice($absent, 0, 45),
                    array_keys(array_slice($absent, 0, 45))
                );
                return "⚠️ *Pegawai Belum / Tidak Presensi Hari Ini ({$tgl} — " . count($absent) . " orang):*\n\n"
                    . implode("\n", $aLines)
                    . "\n\n🔗 Lihat detail di E-Office: " . self::EOFFICE_URL;
            }

            // 3. Presensi pribadi ("presensi saya")
            if ($filterName !== null) {
                $selfRow = $rows[0] ?? ($dlRows[0] ?? null);
                if (!$selfRow) {
                    return "🕒 *Presensi Hari Ini — {$filterName} ({$tgl})*\n\nBelum tercatat presensi masuk hari ini.\n🔗 " . self::EOFFICE_URL;
                }
                $extraDl = '';
                if (!empty($selfRow['destination']) || !empty($selfRow['event_name'])) {
                    $extraDl = "\n• *Tujuan DL:* " . ($selfRow['destination'] ?: '-')
                        . "\n• *Acara:* " . ($selfRow['event_name'] ?: '-');
                }
                return "🕒 *Presensi Hari Ini — {$filterName} ({$tgl})*\n\n"
                    . "• *Jam Masuk:* " . $fmtTime($selfRow['check_in']) . " WIB\n"
                    . "• *Jam Pulang:* " . ($fmtTime($selfRow['check_out']) !== '-' ? $fmtTime($selfRow['check_out']) . ' WIB' : 'Belum pulang') . "\n"
                    . "• *Status:* " . ($selfRow['status'] ?: 'Hadir') . $extraDl . "\n\n"
                    . "🔗 Lihat detail di E-Office: " . self::EOFFICE_URL;
            }

            // 4. Rekap Presensi Hari Ini (Hadir + Dinas Luar (DL) + Tidak Presensi)
            $out = "🕒 *Rekap Presensi Pegawai Hari Ini ({$tgl})*\n"
                . "✅ Hadir: *" . count($rows) . "* | 🧳 Dinas Luar (DL): *" . count($dlRows) . "* | ⚠️ Tidak Presensi: *" . count($absent) . "*\n\n";

            if (!empty($rows)) {
                $pLines = [];
                foreach (array_slice($rows, 0, 30) as $i => $r) {
                    $in = $fmtTime($r['check_in']);
                    $pu = $fmtTime($r['check_out']);
                    $pLines[] = ($i + 1) . ". *{$r['emp_name']}*\n   Masuk: *{$in}* | Pulang: *{$pu}* (" . ($r['status'] ?: 'Hadir') . ")";
                }
                $out .= "*Daftar Hadir di Kantor:*\n" . implode("\n", $pLines);
                if (count($rows) > 30) {
                    $out .= "\n_(Menampilkan 30 dari " . count($rows) . " hadir)_";
                }
            } else {
                $out .= "_Belum ada pegawai yang tercatat hadir di kantor hari ini._";
            }

            if (!empty($dlRows)) {
                $dLines = [];
                foreach ($dlRows as $i => $d) {
                    $line = ($i + 1) . ". *{$d['emp_name']}*";
                    if (!empty($d['destination'])) {
                        $line .= "\n   📍 Tujuan: {$d['destination']}";
                    }
                    if (!empty($d['event_name'])) {
                        $line .= "\n   🎯 Acara: {$d['event_name']}";
                    }
                    $dLines[] = $line;
                }
                $out .= "\n\n🧳 *Dinas Luar (DL) (" . count($dlRows) . " orang):*\n" . implode("\n", $dLines);
            }

            if (!empty($absent)) {
                $aNames = array_map(fn($a, $i) => ($i + 1) . ". {$a['name']}", array_slice($absent, 0, 15), array_keys(array_slice($absent, 0, 15)));
                $out .= "\n\n⚠️ *Belum / Tidak Presensi (" . count($absent) . " orang):*\n" . implode("\n", $aNames);
                if (count($absent) > 15) {
                    $out .= "\n_(Ketik *PMI tidak presensi* untuk melihat daftar lengkap)_";
                }
            }

            return $out . "\n\n🔗 Lihat detail di E-Office: " . self::EOFFICE_URL;
        }

        // B. Penggunaan Kendaraan (Hanya kendaraan yang sedang digunakan / belum kembali, kecuali diminta "riwayat")
        if (preg_match('/kendaraan|mobil\s+(dinas|dipakai|digunakan)/i', $low)) {
            self::pollVehicleUsage(false);
            $askHistory = (bool) preg_match('/\b(riwayat|histori|history|semua\s+kendaraan)\b/i', $low);

            if ($askHistory) {
                $rows = Database::fetchAll('SELECT * FROM eoffice_vehicle_alerts ORDER BY loan_id DESC LIMIT 10');
                $title = '🚗 *Riwayat Penggunaan Kendaraan Terbaru — E-Office PMI Jateng*';
            } else {
                $rows = Database::fetchAll(
                    "SELECT * FROM eoffice_vehicle_alerts
                     WHERE (end_datetime IS NULL OR end_datetime = '')
                       AND LOWER(COALESCE(loan_status, '')) NOT LIKE '%kembali%'
                       AND LOWER(COALESCE(loan_status, '')) NOT LIKE '%returned%'
                       AND LOWER(COALESCE(loan_status, '')) NOT LIKE '%selesai%'
                     ORDER BY loan_id DESC LIMIT 15"
                );
                $title = '🚗 *Kendaraan Sedang Digunakan / Belum Kembali (' . count($rows) . ' unit)*';
            }

            if (empty($rows)) {
                return "✅ *Status Kendaraan Dinas — E-Office PMI Jateng*\n\nSaat ini *tidak ada* kendaraan yang sedang digunakan / belum kembali (seluruh kendaraan berada di markas).\n\n🔗 Lihat detail di E-Office: " . self::EOFFICE_URL;
            }
            $lines = [];
            foreach ($rows as $i => $r) {
                $plate = !empty($r['license_plate']) ? " (*{$r['license_plate']}*)" : '';
                $waktu = trim((string) ($r['start_datetime'] ?? '-'));
                if (!empty($r['end_datetime'])) {
                    $waktu .= ' s/d ' . $r['end_datetime'];
                }
                $statusLabel = empty($r['end_datetime']) ? 'SEDANG DIGUNAKAN (BELUM KEMBALI)' : strtoupper((string) ($r['loan_status'] ?: 'KEMBALI'));
                $lines[] = ($i + 1) . ". *{$r['vehicle_name']}*{$plate}\n"
                    . "   👤 *Digunakan oleh:* " . ($r['borrower_name'] ?: '-') . "\n"
                    . "   🎯 *Acara / Keperluan:* " . ($r['purpose'] ?: '-') . "\n"
                    . "   📍 *Tujuan:* " . ($r['destination'] ?: '-') . "\n"
                    . "   🕒 *Berangkat:* {$waktu}\n"
                    . "   📌 *Status:* *{$statusLabel}*";
            }
            return "{$title}\n\n" . implode("\n\n", $lines) . "\n\n🔗 Lihat detail di E-Office: " . self::EOFFICE_URL;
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

        $tgl = format_date_id(date('Y-m-d'));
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

    private static function buildCoalesceCol(array $cols, array $candidates): string
    {
        $found = [];
        foreach ($candidates as $c) {
            if (isset($cols[$c])) {
                $found[] = "NULLIF(TRIM(`{$c}`), '')";
            }
        }
        if (empty($found)) {
            return "'-'";
        }
        return 'COALESCE(' . implode(', ', $found) . ", '-')";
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
