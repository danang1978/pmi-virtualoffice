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
        $pdo = Database::connect();
        try {
            Database::fetchColumn('SELECT 1 FROM eoffice_vehicle_alerts LIMIT 1');
            Database::fetchColumn('SELECT 1 FROM eoffice_letter_alerts LIMIT 1');
            Database::fetchColumn('SELECT 1 FROM eoffice_finance_alerts LIMIT 1');
            Database::fetchColumn('SELECT 1 FROM eoffice_approval_alerts LIMIT 1');
            Database::fetchColumn('SELECT 1 FROM eoffice_maintenance_alerts LIMIT 1');
        } catch (\Throwable) {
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
                    return_alert_sent TINYINT(1) NOT NULL DEFAULT 0,
                    return_sent_at TIMESTAMP NULL,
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
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS eoffice_finance_alerts (
                    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    req_type ENUM('pengadaan','kasbon') NOT NULL,
                    external_id BIGINT UNSIGNED NOT NULL,
                    ref_number VARCHAR(120) NULL,
                    requester_name VARCHAR(180) NULL,
                    title VARCHAR(255) NULL,
                    amount DECIMAL(15,2) NOT NULL DEFAULT 0,
                    details_summary TEXT NULL,
                    ref_date VARCHAR(64) NULL,
                    req_status VARCHAR(60) NULL,
                    alert_sent TINYINT(1) NOT NULL DEFAULT 0,
                    sent_at TIMESTAMP NULL,
                    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY uq_efa_type_ext (req_type, external_id),
                    INDEX idx_efa_created (created_at)
                ) ENGINE=InnoDB"
            );
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS eoffice_approval_alerts (
                    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    req_type ENUM('cuti','ijin','perjalanan_dinas','pengadaan','kasbon') NOT NULL,
                    external_id BIGINT UNSIGNED NOT NULL,
                    ref_number VARCHAR(120) NULL,
                    requester_name VARCHAR(180) NULL,
                    title VARCHAR(255) NULL,
                    subtitle VARCHAR(255) NULL,
                    date_range VARCHAR(120) NULL,
                    amount DECIMAL(15,2) NOT NULL DEFAULT 0,
                    details_summary TEXT NULL,
                    approval_stage VARCHAR(120) NULL,
                    req_status VARCHAR(60) NULL,
                    needs_approval TINYINT(1) NOT NULL DEFAULT 1,
                    alert_sent TINYINT(1) NOT NULL DEFAULT 0,
                    sent_at TIMESTAMP NULL,
                    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY uq_eaa_type_ext (req_type, external_id),
                    INDEX idx_eaa_created (created_at),
                    INDEX idx_eaa_needs (needs_approval)
                ) ENGINE=InnoDB"
            );
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS eoffice_maintenance_alerts (
                    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    log_type ENUM('inspection','service') NOT NULL,
                    external_id BIGINT UNSIGNED NOT NULL,
                    vehicle_name VARCHAR(180) NOT NULL,
                    license_plate VARCHAR(40) NULL,
                    actor_name VARCHAR(150) NULL,
                    log_date VARCHAR(32) NULL,
                    log_time VARCHAR(32) NULL,
                    odometer_km INT NULL,
                    condition_or_type VARCHAR(120) NULL,
                    workshop_name VARCHAR(180) NULL,
                    total_cost DECIMAL(15,2) NOT NULL DEFAULT 0,
                    notes TEXT NULL,
                    alert_sent TINYINT(1) NOT NULL DEFAULT 0,
                    sent_at TIMESTAMP NULL,
                    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY uq_ema_type_ext (log_type, external_id),
                    INDEX idx_ema_created (created_at)
                ) ENGINE=InnoDB"
            );
        }

        // Ensure return_alert_sent columns exist on older eoffice_vehicle_alerts tables
        try {
            $col = Database::fetch("SHOW COLUMNS FROM eoffice_vehicle_alerts LIKE 'return_alert_sent'");
            if (!$col) {
                $pdo->exec('ALTER TABLE eoffice_vehicle_alerts ADD COLUMN return_alert_sent TINYINT(1) NOT NULL DEFAULT 0 AFTER sent_at, ADD COLUMN return_sent_at TIMESTAMP NULL AFTER return_alert_sent');
            }
            $dmCol = Database::fetch("SHOW COLUMNS FROM eoffice_letter_alerts LIKE 'delivery_method'");
            if (!$dmCol) {
                $pdo->exec('ALTER TABLE eoffice_letter_alerts ADD COLUMN delivery_method VARCHAR(120) NULL AFTER ref_date');
            }
        } catch (\Throwable) {
        }
    }

    public static function getVehicleAlertConfig(): array
    {
        $rawEn = Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'vehicle_alert_enabled' LIMIT 1");
        $enabled = ($rawEn === false || $rawEn === null || $rawEn === '') ? 0 : (int) $rawEn;

        $rawLetEn = Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'letter_alert_enabled' LIMIT 1");
        $letterEnabled = ($rawLetEn === false || $rawLetEn === null || $rawLetEn === '') ? $enabled : (int) $rawLetEn;

        $rawRetEn = Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'vehicle_return_alert_enabled' LIMIT 1");
        $returnEnabled = ($rawRetEn === false || $rawRetEn === null || $rawRetEn === '') ? $enabled : (int) $rawRetEn;

        $rawRecapEn = Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'vehicle_recap_enabled' LIMIT 1");
        $recapEnabled = ($rawRecapEn === false || $rawRecapEn === null || $rawRecapEn === '') ? 0 : (int) $rawRecapEn;

        $recapTime = trim((string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'vehicle_recap_time' LIMIT 1") ?: '17:00'));
        if (!preg_match('/^\d{2}:\d{2}$/', $recapTime)) {
            $recapTime = '17:00';
        }
        $recapLastSent = (string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'vehicle_recap_last_sent_date' LIMIT 1") ?: '');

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
            'return_enabled' => $returnEnabled === 1,
            'recap_enabled' => $recapEnabled === 1,
            'recap_time' => $recapTime,
            'recap_last_sent' => $recapLastSent,
            'group_jids' => array_values(array_unique(array_filter(array_map('trim', $groups)))),
            'phones_raw' => $phones,
            'last_poll' => $lastPoll,
        ];
    }

    public static function getFinanceAlertConfig(): array
    {
        $rawEn = Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'finance_alert_enabled' LIMIT 1");
        $enabled = ($rawEn === false || $rawEn === null || $rawEn === '') ? 0 : (int) $rawEn;

        $groupsRaw = (string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'finance_alert_group_jids' LIMIT 1") ?: '[]');
        $groups = json_decode($groupsRaw, true);
        if (!is_array($groups)) {
            $groups = [];
        }

        $phones = trim((string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'finance_alert_phones' LIMIT 1") ?: ''));

        return [
            'enabled' => $enabled === 1,
            'group_jids' => array_values(array_unique(array_filter(array_map('trim', $groups)))),
            'phones_raw' => $phones,
        ];
    }

    public static function getApprovalAlertConfig(): array
    {
        $allTypes = ['cuti', 'ijin', 'perjalanan_dinas', 'pengadaan', 'kasbon'];

        $rawEn = Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'approval_alert_enabled' LIMIT 1");
        if ($rawEn === false || $rawEn === null || $rawEn === '') {
            // Inherit from previous finance_alert_enabled if not configured yet
            $finCfg = self::getFinanceAlertConfig();
            return [
                'enabled' => $finCfg['enabled'],
                'types' => $allTypes,
                'group_jids' => $finCfg['group_jids'],
                'phones_raw' => $finCfg['phones_raw'],
            ];
        }

        $typesRaw = (string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'approval_alert_types' LIMIT 1") ?: '');
        $types = json_decode($typesRaw, true);
        if (!is_array($types)) {
            $types = $allTypes;
        }
        $types = array_values(array_intersect($allTypes, $types));

        $groupsRaw = (string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'approval_alert_group_jids' LIMIT 1") ?: '[]');
        $groups = json_decode($groupsRaw, true);
        if (!is_array($groups)) {
            $groups = [];
        }

        $phones = trim((string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'approval_alert_phones' LIMIT 1") ?: ''));

        return [
            'enabled' => ((int) $rawEn) === 1,
            'types' => $types,
            'group_jids' => array_values(array_unique(array_filter(array_map('trim', $groups)))),
            'phones_raw' => $phones,
        ];
    }

    public static function getAttendanceRecapConfig(): array
    {
        $rawEn = Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'attendance_recap_enabled' LIMIT 1");
        $enabled = ($rawEn === false || $rawEn === null || $rawEn === '') ? 0 : (int) $rawEn;

        $time1 = trim((string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'attendance_recap_time' LIMIT 1") ?: '09:00'));
        if (!preg_match('/^\d{2}:\d{2}$/', $time1)) {
            $time1 = '09:00';
        }

        $rawTime2 = Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'attendance_recap_time_2' LIMIT 1");
        $time2 = ($rawTime2 === false || $rawTime2 === null) ? '16:30' : trim((string) $rawTime2);
        if ($time2 !== '' && !preg_match('/^\d{2}:\d{2}$/', $time2)) {
            $time2 = '';
        }

        $rawWeekdays = Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'attendance_recap_weekdays_only' LIMIT 1");
        $weekdaysOnly = ($rawWeekdays === false || $rawWeekdays === null || $rawWeekdays === '') ? 1 : (int) $rawWeekdays;

        $lastSent1 = (string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'attendance_recap_last_sent_1' LIMIT 1") ?: '');
        $lastSent2 = (string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'attendance_recap_last_sent_2' LIMIT 1") ?: '');

        $groupsRaw = (string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'attendance_recap_group_jids' LIMIT 1") ?: '[]');
        $groups = json_decode($groupsRaw, true);
        if (!is_array($groups)) {
            $groups = [];
        }

        $phones = trim((string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'attendance_recap_phones' LIMIT 1") ?: ''));

        return [
            'enabled' => $enabled === 1,
            'time_1' => $time1,
            'time_2' => $time2,
            'weekdays_only' => $weekdaysOnly === 1,
            'last_sent_1' => $lastSent1,
            'last_sent_2' => $lastSent2,
            'group_jids' => array_values(array_unique(array_filter(array_map('trim', $groups)))),
            'phones_raw' => $phones,
        ];
    }

    public static function getTaxAlertConfig(): array
    {
        $rawEn = Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'tax_alert_enabled' LIMIT 1");
        if ($rawEn === false || $rawEn === null || $rawEn === '') {
            $vehCfg = self::getVehicleAlertConfig();
            return [
                'enabled' => false,
                'days_before' => 30,
                'send_time' => '08:00',
                'last_sent_date' => '',
                'group_jids' => $vehCfg['group_jids'],
                'phones_raw' => $vehCfg['phones_raw'],
            ];
        }

        $daysBefore = (int) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'tax_alert_days_before' LIMIT 1") ?: 30);
        if ($daysBefore < 1 || $daysBefore > 180) {
            $daysBefore = 30;
        }
        $sendTime = trim((string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'tax_alert_send_time' LIMIT 1") ?: '08:00'));
        if (!preg_match('/^\d{2}:\d{2}$/', $sendTime)) {
            $sendTime = '08:00';
        }
        $lastSent = (string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'tax_alert_last_sent_date' LIMIT 1") ?: '');

        $groupsRaw = (string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'tax_alert_group_jids' LIMIT 1") ?: '[]');
        $groups = json_decode($groupsRaw, true);
        if (!is_array($groups)) {
            $groups = [];
        }
        $phones = trim((string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'tax_alert_phones' LIMIT 1") ?: ''));

        return [
            'enabled' => ((int) $rawEn) === 1,
            'days_before' => $daysBefore,
            'send_time' => $sendTime,
            'last_sent_date' => $lastSent,
            'group_jids' => array_values(array_unique(array_filter(array_map('trim', $groups)))),
            'phones_raw' => $phones,
        ];
    }

    public static function getInspectionAlertConfig(): array
    {
        $rawEn = Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'inspection_alert_enabled' LIMIT 1");
        if ($rawEn === false || $rawEn === null || $rawEn === '') {
            $vehCfg = self::getVehicleAlertConfig();
            return [
                'enabled' => false,
                'recap_enabled' => false,
                'recap_time' => '11:00',
                'weekdays_only' => true,
                'last_sent_date' => '',
                'group_jids' => $vehCfg['group_jids'],
                'phones_raw' => $vehCfg['phones_raw'],
            ];
        }

        $recapEn = (int) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'inspection_recap_enabled' LIMIT 1") ?: 0);
        $recapTime = trim((string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'inspection_recap_time' LIMIT 1") ?: '11:00'));
        if (!preg_match('/^\d{2}:\d{2}$/', $recapTime)) {
            $recapTime = '11:00';
        }
        $rawWd = Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'inspection_recap_weekdays_only' LIMIT 1");
        $weekdaysOnly = ($rawWd === false || $rawWd === null || $rawWd === '') ? 1 : (int) $rawWd;
        $lastSent = (string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'inspection_recap_last_sent_date' LIMIT 1") ?: '');

        $groupsRaw = (string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'inspection_alert_group_jids' LIMIT 1") ?: '[]');
        $groups = json_decode($groupsRaw, true);
        if (!is_array($groups)) {
            $groups = [];
        }
        $phones = trim((string) (Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'inspection_alert_phones' LIMIT 1") ?: ''));

        return [
            'enabled' => ((int) $rawEn) === 1,
            'recap_enabled' => $recapEn === 1,
            'recap_time' => $recapTime,
            'weekdays_only' => $weekdaysOnly === 1,
            'last_sent_date' => $lastSent,
            'group_jids' => array_values(array_unique(array_filter(array_map('trim', $groups)))),
            'phones_raw' => $phones,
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
            $pdo = new PDO("mysql:host={$host};port={$port};dbname={$dbName};charset=utf8mb4", $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_TIMEOUT => 10,
            ]);
            $pdo->exec("SET time_zone = '+07:00'");
            return $pdo;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Poll ALL E-Office real-time alerts: Surat Masuk/Keluar, Penggunaan & Pengembalian Kendaraan,
     * Pengajuan Perlu Approval (Cuti, Ijin, Perjalanan Dinas, Pengadaan, Kasbon),
     * Scheduled Vehicle Recap, and Scheduled Attendance Recap.
     */
    public static function pollAllAlerts(bool $sendAlerts = true): array
    {
        $vRes = self::pollVehicleUsage($sendAlerts);
        $lRes = self::pollNewLetters($sendAlerts);
        $aRes = self::pollApprovalRequests($sendAlerts);
        $mRes = self::pollInspectionAndService($sendAlerts);
        $fRes = self::pollFinanceRequests(false); // keep legacy table synced without double-sending WA
        $recapSent = 0;
        $attRecapSent = 0;
        $taxSent = 0;
        $inspRecapSent = 0;
        if ($sendAlerts) {
            $rRes = self::sendVehicleRecap(false);
            $recapSent = (int) ($rRes['sent'] ?? 0);
            $attRes = self::sendAttendanceRecap(false);
            $attRecapSent = (int) ($attRes['sent'] ?? 0);
            $taxRes = self::sendVehicleTaxAlert(false);
            $taxSent = (int) ($taxRes['sent'] ?? 0);
            $inspRes = self::sendInspectionRecap(false);
            $inspRecapSent = (int) ($inspRes['sent'] ?? 0);
            try {
                \App\Controllers\NataruPoskoController::sendScheduledPicReminders(false, null);
            } catch (\Throwable) {
            }
            try {
                \App\Services\PresensiPoskoService::sendScheduledShiftRecaps(false);
            } catch (\Throwable) {
            }
            try {
                \App\Services\WaGroupRecapService::runScheduledAutoRecap();
            } catch (\Throwable) {
            }
        }

        $totalSent = (int) ($vRes['alerts_sent'] ?? 0)
            + (int) ($lRes['alerts_sent'] ?? 0)
            + (int) ($aRes['alerts_sent'] ?? 0)
            + (int) ($mRes['alerts_sent'] ?? 0)
            + $recapSent
            + $attRecapSent
            + $taxSent
            + $inspRecapSent;
        return [
            'success' => !empty($vRes['success']) || !empty($lRes['success']) || !empty($aRes['success']) || !empty($mRes['success']),
            'message' => "Cek E-Office selesai — Kendaraan: " . (int) ($vRes['new_count'] ?? 0) . " baru (notif: " . (int) ($vRes['alerts_sent'] ?? 0) . "), "
                . "Surat: " . (int) ($lRes['new_count'] ?? 0) . " baru (notif: " . (int) ($lRes['alerts_sent'] ?? 0) . "), "
                . "Approval: " . (int) ($aRes['new_count'] ?? 0) . " baru (notif: " . (int) ($aRes['alerts_sent'] ?? 0) . "), "
                . "Inspeksi/Servis: " . (int) ($mRes['new_count'] ?? 0) . " baru (notif: " . (int) ($mRes['alerts_sent'] ?? 0) . ")"
                . ($attRecapSent > 0 ? ", Rekap Presensi: terkirim" : '')
                . ($taxSent > 0 ? ", Pengingat Pajak: terkirim" : '')
                . ($inspRecapSent > 0 ? ", Rekap Inspeksi: terkirim" : '') . ".",
            'alerts_sent' => $totalSent,
            'vehicles' => $vRes,
            'letters' => $lRes,
            'approvals' => $aRes,
            'finance' => $fRes,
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
            $delivCol = self::buildCoalesceCol($cols, ['delivery_method', 'metode_pengiriman', 'pengiriman', 'via']);

            try {
                $rows = $ePdo->query(
                    "SELECT id, {$numCol} AS letter_number, {$partyCol} AS party_name, {$subjCol} AS subject, {$dateCol} AS ref_date, {$delivCol} AS delivery_method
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

                $delivRaw = trim((string) ($r['delivery_method'] ?? ''));
                $id = Database::insert('eoffice_letter_alerts', [
                    'letter_type' => $type,
                    'external_id' => $extId,
                    'letter_number' => mb_substr((string) ($r['letter_number'] ?? '-'), 0, 120),
                    'party_name' => mb_substr((string) ($r['party_name'] ?? '-'), 0, 200),
                    'subject' => mb_substr((string) ($r['subject'] ?? '-'), 0, 250),
                    'ref_date' => mb_substr((string) ($r['ref_date'] ?? ''), 0, 64) ?: null,
                    'delivery_method' => ($delivRaw !== '' && $delivRaw !== '-') ? mb_substr($delivRaw, 0, 120) : null,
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
        $delivLine = (!$isIn && !empty($rec['delivery_method']) && $rec['delivery_method'] !== '-')
            ? "• *Pengiriman Melalui:* {$rec['delivery_method']}\n"
            : '';
        $msg = "{$title}\n\n"
            . "• *No. Surat:* " . ($rec['letter_number'] ?: '-') . "\n"
            . "• *{$partyLabel}:* " . ($rec['party_name'] ?: '-') . "\n"
            . "• *Perihal:* " . ($rec['subject'] ?: '-') . "\n"
            . $delivLine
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
            $delivCol = self::buildCoalesceCol($cols, ['delivery_method', 'metode_pengiriman', 'pengiriman', 'via']);
            $statCol = isset($cols['status']) ? 'status' : "'-'";

            $sql = "SELECT id, {$numCol} AS letter_number, {$recCol} AS recipient, {$subjCol} AS subject, {$delivCol} AS delivery_method, {$statCol} AS status, {$dateCol} AS ref_date
                    FROM letters_outgoing
                    WHERE DATE({$dateCol}) = CURDATE() OR DATE(created_at) = CURDATE()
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
        $emptyResult = static fn(bool $connected, ?string $table = null): array => [
            'connected' => $connected,
            'table' => $table,
            'rows' => [],
            'dl' => [],
            'cuti' => [],
            'izin' => [],
            'sakit' => [],
            'other' => [],
            'leaves' => [],
            'absent' => [],
        ];

        $ePdo = self::connectEoffice();
        if (!$ePdo) {
            return $emptyResult(false);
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
            return $emptyResult(true, null);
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
            $uidCol = isset($cols['user_id']) ? 'a.user_id' : '0';
            $where = "DATE({$dateCol}) = CURDATE()";
            $params = [];
            if ($personName !== null && trim($personName) !== '') {
                $where .= " AND {$nameCol} LIKE ?";
                $params[] = '%' . trim($personName) . '%';
            }
            $sql = "SELECT {$uidCol} AS user_id, {$nameCol} AS emp_name, {$inCol} AS check_in, {$outCol} AS check_out, {$statCol} AS status
                    FROM `{$attTable}` a {$joinSql}
                    WHERE {$where}
                    ORDER BY {$inCol} ASC LIMIT 100";
        }

        try {
            $stmt = $ePdo->prepare($sql);
            $stmt->execute($params);
            $rawPresent = $stmt->fetchAll() ?: [];

            $normName = static fn(string $s): string => preg_replace('/\s+/', ' ', mb_strtolower(trim($s))) ?? '';
            $humanizeLabel = static fn(string $s, string $fallback): string => trim($s) !== ''
                ? ucwords(str_replace(['_', '-'], ' ', strtolower(trim($s))))
                : $fallback;

            // Fetch today's Dinas Luar details (destination & event_name) from business_trips
            $todayTrips = self::getBusinessTrips('today', 50);
            $tripByUid = [];
            $tripByName = [];
            foreach (($todayTrips['today'] ?? []) as $tr) {
                foreach (($tr['members'] ?? []) as $mem) {
                    $mUid = (int) ($mem['user_id'] ?? 0);
                    $mName = $normName((string) ($mem['name'] ?? ''));
                    if ($mUid > 0 && !isset($tripByUid[$mUid])) {
                        $tripByUid[$mUid] = $tr;
                    }
                    if ($mName !== '' && !isset($tripByName[$mName])) {
                        $tripByName[$mName] = $tr;
                    }
                }
            }

            // Separate Dinas Luar (DL), Cuti, Izin, Sakit, and Lainnya from regular Hadir
            $presentRows = [];
            $dlRows = [];
            $cutiRows = [];
            $izinRows = [];
            $sakitRows = [];
            $otherRows = [];
            $allAccountedNames = [];
            $allAccountedUids = [];
            $dlSeenNames = [];

            foreach ($rawPresent as $pr) {
                $k = $normName((string) ($pr['emp_name'] ?? ''));
                $uid = (int) ($pr['user_id'] ?? 0);
                if ($k !== '') {
                    $allAccountedNames[$k] = true;
                }
                if ($uid > 0) {
                    $allAccountedUids[$uid] = true;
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
                } elseif (preg_match('/\b(sakit|sick)\b/i', $combinedFlags)) {
                    $sakitRows[] = array_merge($pr, [
                        'category' => 'sakit',
                        'label' => 'Sakit',
                        'reason' => '',
                        'status' => 'Sakit',
                    ]);
                } elseif (preg_match('/\b(cuti|leave)\b/i', $combinedFlags)) {
                    $cutiRows[] = array_merge($pr, [
                        'category' => 'cuti',
                        'label' => 'Cuti',
                        'reason' => '',
                        'status' => 'Cuti',
                    ]);
                } elseif (preg_match('/\b(izin|ijin|permit)\b/i', $combinedFlags)) {
                    $izinRows[] = array_merge($pr, [
                        'category' => 'izin',
                        'label' => 'Izin',
                        'reason' => '',
                        'status' => 'Izin',
                    ]);
                } elseif (preg_match('/\b(wfh|wfa|libur|off|diklat|pelatihan|tugas)\b/i', $combinedFlags)) {
                    $lbl = $stStr !== '' ? $stStr : 'Lainnya';
                    $otherRows[] = array_merge($pr, [
                        'category' => 'other',
                        'label' => $lbl,
                        'reason' => '',
                        'status' => $lbl,
                    ]);
                } else {
                    $presentRows[] = $pr;
                }
            }

            // Include approved business_trips members for today who haven't been logged in attendances yet
            foreach (($todayTrips['today'] ?? []) as $tr) {
                foreach (($tr['members'] ?? []) as $mem) {
                    $mUid = (int) ($mem['user_id'] ?? 0);
                    $mNameRaw = trim((string) ($mem['name'] ?? ''));
                    $mKey = $normName($mNameRaw);
                    if ($mKey === '' || isset($allAccountedNames[$mKey]) || isset($dlSeenNames[$mKey]) || ($mUid > 0 && isset($allAccountedUids[$mUid]))) {
                        continue;
                    }
                    if ($personName !== null && trim($personName) !== '' && !str_contains($mKey, $normName($personName))) {
                        continue;
                    }
                    $allAccountedNames[$mKey] = true;
                    if ($mUid > 0) {
                        $allAccountedUids[$mUid] = true;
                    }
                    $dlSeenNames[$mKey] = true;
                    $dlRows[] = [
                        'user_id' => $mUid,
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

            // Query E-Office `leaves` table for today (Cuti, Izin, Sakit, dll)
            if (in_array('leaves', $allTables, true)) {
                $leaveCols = array_flip($ePdo->query('SHOW COLUMNS FROM `leaves`')->fetchAll(PDO::FETCH_COLUMN));
                $lTypeExpr = isset($leaveCols['leave_type']) ? 'l.leave_type' : "''";
                $lCutiExpr = isset($leaveCols['cuti_type']) ? 'l.cuti_type' : "''";
                $lPermitExpr = isset($leaveCols['permit_category']) ? 'l.permit_category' : "''";
                $lReasonExpr = isset($leaveCols['reason']) ? 'l.reason' : "''";
                $lStartExpr = isset($leaveCols['start_date']) ? 'l.start_date' : 'CURDATE()';
                $lEndExpr = isset($leaveCols['end_date']) ? 'COALESCE(l.end_date, l.start_date)' : $lStartExpr;
                $lStatusExpr = isset($leaveCols['status']) ? 'l.status' : "'approved'";

                $lJoin = in_array('users', $allTables, true) ? 'LEFT JOIN users u ON l.user_id = u.id' : '';
                $lNameCol = in_array('users', $allTables, true) ? "COALESCE(NULLIF(u.fullname,''), u.username)" : "''";
                $lWhere = "CURDATE() BETWEEN {$lStartExpr} AND {$lEndExpr}
                           AND COALESCE(LOWER({$lStatusExpr}), '') NOT IN ('rejected', 'cancelled', 'ditolak', 'dibatalkan', 'draft')";
                $lParams = [];
                if ($personName !== null && trim($personName) !== '') {
                    $lWhere .= " AND {$lNameCol} LIKE ?";
                    $lParams[] = '%' . trim($personName) . '%';
                }

                $lSql = "SELECT l.user_id, {$lNameCol} AS emp_name,
                                {$lTypeExpr} AS leave_type, {$lCutiExpr} AS cuti_type,
                                {$lPermitExpr} AS permit_category, {$lReasonExpr} AS reason,
                                {$lStartExpr} AS start_date, {$lEndExpr} AS end_date,
                                {$lStatusExpr} AS approval_status
                         FROM `leaves` l {$lJoin}
                         WHERE {$lWhere}
                         ORDER BY l.id DESC";
                $lStmt = $ePdo->prepare($lSql);
                $lStmt->execute($lParams);
                $leaveRowsRaw = $lStmt->fetchAll() ?: [];

                foreach ($leaveRowsRaw as $lr) {
                    $lUid = (int) ($lr['user_id'] ?? 0);
                    $lNameRaw = trim((string) ($lr['emp_name'] ?? ''));
                    $lKey = $normName($lNameRaw);
                    if ($lKey === '' || isset($allAccountedNames[$lKey]) || ($lUid > 0 && isset($allAccountedUids[$lUid]))) {
                        continue;
                    }

                    $leaveType = strtolower(trim((string) ($lr['leave_type'] ?? '')));
                    $cutiType = strtolower(trim((string) ($lr['cuti_type'] ?? '')));
                    $permitCat = strtolower(trim((string) ($lr['permit_category'] ?? '')));
                    $reason = trim((string) ($lr['reason'] ?? ''));
                    $combinedLeave = trim($leaveType . ' ' . $permitCat . ' ' . $cutiType);

                    $allAccountedNames[$lKey] = true;
                    if ($lUid > 0) {
                        $allAccountedUids[$lUid] = true;
                    }

                    if (preg_match('/\b(dl|dinas[\s_\-]*luar)\b/i', $leaveType)) {
                        $dlRows[] = [
                            'user_id' => $lUid,
                            'emp_name' => $lNameRaw,
                            'check_in' => null,
                            'check_out' => null,
                            'status' => 'Dinas Luar (DL)',
                            'destination' => '',
                            'event_name' => $reason,
                            'nomor_st' => '',
                            'start_date' => (string) ($lr['start_date'] ?? ''),
                            'end_date' => (string) ($lr['end_date'] ?? ''),
                        ];
                        continue;
                    }

                    $baseLeave = [
                        'user_id' => $lUid,
                        'emp_name' => $lNameRaw,
                        'check_in' => null,
                        'check_out' => null,
                        'reason' => $reason,
                        'start_date' => (string) ($lr['start_date'] ?? ''),
                        'end_date' => (string) ($lr['end_date'] ?? ''),
                        'approval_status' => (string) ($lr['approval_status'] ?? ''),
                    ];

                    if (preg_match('/sakit|sick/i', $combinedLeave)) {
                        $sakitRows[] = array_merge($baseLeave, [
                            'category' => 'sakit',
                            'label' => 'Sakit',
                            'status' => 'Sakit',
                        ]);
                    } elseif (preg_match('/cuti/i', $leaveType) || ($cutiType !== '' && !preg_match('/izin|ijin/i', $leaveType))) {
                        $lbl = $humanizeLabel($cutiType, 'Cuti');
                        $cutiRows[] = array_merge($baseLeave, [
                            'category' => 'cuti',
                            'label' => $lbl,
                            'status' => $lbl,
                        ]);
                    } elseif (preg_match('/izin|ijin|permit/i', $leaveType . ' ' . $permitCat)) {
                        $lbl = $humanizeLabel($permitCat, 'Izin');
                        $izinRows[] = array_merge($baseLeave, [
                            'category' => 'izin',
                            'label' => $lbl,
                            'status' => $lbl,
                        ]);
                    } else {
                        $lbl = $humanizeLabel($leaveType, 'Lainnya');
                        $otherRows[] = array_merge($baseLeave, [
                            'category' => 'other',
                            'label' => $lbl,
                            'status' => $lbl,
                        ]);
                    }
                }
            }

            // Compute active Staf/Pegawai who have NOT checked in today (excluding Hadir, DL, Cuti, Izin, Sakit, Lainnya)
            $absentRows = [];
            if ($personName === null) {
                $activeStaff = Database::fetchAll(
                    "SELECT name, position, unit_name, bagian_name
                     FROM employees
                     WHERE deleted_at IS NULL AND is_active = 1 AND person_type = 'pegawai'
                     ORDER BY name ASC"
                );
                foreach ($activeStaff as $st) {
                    $k = $normName((string) $st['name']);
                    if (!isset($allAccountedNames[$k])) {
                        $absentRows[] = $st;
                    }
                }
            }

            return [
                'connected' => true,
                'table' => $attTable,
                'rows' => $presentRows,
                'dl' => $dlRows,
                'cuti' => $cutiRows,
                'izin' => $izinRows,
                'sakit' => $sakitRows,
                'other' => $otherRows,
                'leaves' => array_merge($cutiRows, $izinRows, $sakitRows, $otherRows),
                'absent' => $absentRows,
            ];
        } catch (\Throwable) {
            return $emptyResult(true, $attTable);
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
     * Fetch Cuti, Izin, Sakit & Lainnya from E-Office `leaves` table.
     */
    public static function getLeaves(string $scope = 'all', int $limit = 30): array
    {
        $ePdo = self::connectEoffice();
        if (!$ePdo) {
            return ['connected' => false, 'today' => [], 'upcoming' => [], 'recent' => [], 'all' => []];
        }

        try {
            $tables = array_flip($ePdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN));
            if (!isset($tables['leaves'])) {
                return ['connected' => true, 'today' => [], 'upcoming' => [], 'recent' => [], 'all' => []];
            }

            $leaveCols = array_flip($ePdo->query('SHOW COLUMNS FROM `leaves`')->fetchAll(PDO::FETCH_COLUMN));
            $lTypeExpr = isset($leaveCols['leave_type']) ? 'l.leave_type' : "''";
            $lCutiExpr = isset($leaveCols['cuti_type']) ? 'l.cuti_type' : "''";
            $lPermitExpr = isset($leaveCols['permit_category']) ? 'l.permit_category' : "''";
            $lReasonExpr = isset($leaveCols['reason']) ? 'l.reason' : "''";
            $lStartExpr = isset($leaveCols['start_date']) ? 'l.start_date' : 'CURDATE()';
            $lEndExpr = isset($leaveCols['end_date']) ? 'COALESCE(l.end_date, l.start_date)' : $lStartExpr;
            $lStatusExpr = isset($leaveCols['status']) ? 'l.status' : "'approved'";

            $lJoin = isset($tables['users']) ? 'LEFT JOIN users u ON l.user_id = u.id' : '';
            $lNameCol = isset($tables['users']) ? "COALESCE(NULLIF(u.fullname,''), u.username)" : "''";

            $where = "COALESCE(LOWER({$lStatusExpr}), '') NOT IN ('rejected', 'cancelled', 'ditolak', 'dibatalkan', 'draft')";
            if ($scope === 'today') {
                $where .= " AND CURDATE() BETWEEN {$lStartExpr} AND {$lEndExpr}";
            } else {
                $where .= " AND {$lEndExpr} >= DATE_SUB(CURDATE(), INTERVAL 14 DAY)";
            }

            $lim = max(1, min(100, $limit));
            $sql = "SELECT l.id, l.user_id, {$lNameCol} AS emp_name,
                           {$lTypeExpr} AS leave_type, {$lCutiExpr} AS cuti_type,
                           {$lPermitExpr} AS permit_category, {$lReasonExpr} AS reason,
                           {$lStartExpr} AS start_date, {$lEndExpr} AS end_date,
                           {$lStatusExpr} AS status
                    FROM `leaves` l {$lJoin}
                    WHERE {$where}
                    ORDER BY
                        CASE
                            WHEN CURDATE() BETWEEN {$lStartExpr} AND {$lEndExpr} THEN 0
                            WHEN {$lStartExpr} > CURDATE() THEN 1
                            ELSE 2
                        END ASC,
                        {$lStartExpr} DESC, l.id DESC
                    LIMIT {$lim}";
            $rows = $ePdo->query($sql)->fetchAll() ?: [];

            $humanizeLabel = static fn(string $s, string $fallback): string => trim($s) !== ''
                ? ucwords(str_replace(['_', '-'], ' ', strtolower(trim($s))))
                : $fallback;

            $todayStr = date('Y-m-d');
            $today = [];
            $upcoming = [];
            $recent = [];
            $all = [];

            foreach ($rows as $r) {
                $leaveType = strtolower(trim((string) ($r['leave_type'] ?? '')));
                $cutiType = strtolower(trim((string) ($r['cuti_type'] ?? '')));
                $permitCat = strtolower(trim((string) ($r['permit_category'] ?? '')));
                $combined = trim($leaveType . ' ' . $permitCat . ' ' . $cutiType);

                if (preg_match('/sakit|sick/i', $combined)) {
                    $category = 'sakit';
                    $label = 'Sakit';
                } elseif (preg_match('/cuti/i', $leaveType) || ($cutiType !== '' && !preg_match('/izin|ijin/i', $leaveType))) {
                    $category = 'cuti';
                    $label = $humanizeLabel($cutiType, 'Cuti');
                } elseif (preg_match('/izin|ijin|permit/i', $leaveType . ' ' . $permitCat)) {
                    $category = 'izin';
                    $label = $humanizeLabel($permitCat, 'Izin');
                } else {
                    $category = 'other';
                    $label = $humanizeLabel($leaveType, 'Lainnya');
                }

                $startDate = (string) ($r['start_date'] ?? '');
                $endDate = (string) (($r['end_date'] ?? '') ?: $startDate);
                $phase = 'past';
                if ($startDate <= $todayStr && $endDate >= $todayStr) {
                    $phase = 'today';
                } elseif ($startDate > $todayStr) {
                    $phase = 'upcoming';
                }

                $item = [
                    'id' => (int) ($r['id'] ?? 0),
                    'user_id' => (int) ($r['user_id'] ?? 0),
                    'emp_name' => trim((string) ($r['emp_name'] ?? '-')),
                    'category' => $category,
                    'label' => $label,
                    'reason' => trim((string) ($r['reason'] ?? '')),
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'status' => trim((string) ($r['status'] ?? 'approved')),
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

        $sql = 'SELECT id, vehicle_name, license_plate, driver_name, destination, purpose, description, log_date, date_end, time_start, time_end, total_km, toll_fee, vehicle_condition, status, created_at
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
                $wasNotReturned = empty($existing['end_datetime']);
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
                // Send return alert when vehicle just transitioned to returned (time_end filled)
                if ($sendAlerts && $cfg['return_enabled'] && $hasReturned && empty($existing['return_alert_sent'])) {
                    $logDateTs = strtotime((string) ($r['log_date'] ?? '')) ?: 0;
                    if ($wasNotReturned || ($logDateTs > 0 && (time() - $logDateTs) <= 172800)) {
                        $retRes = self::broadcastVehicleReturnAlert($existing, $r, $cfg, $waSettings);
                        if ($retRes['sent'] > 0) {
                            $alertsSent++;
                        }
                    } else {
                        Database::update('eoffice_vehicle_alerts', ['return_alert_sent' => 1], 'id = ?', [(int) $existing['id']]);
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
                'return_alert_sent' => ($isFirstSeed || $hasReturned) ? 1 : 0,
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

    public static function broadcastVehicleReturnAlert(array $rec, array $rawLog = [], ?array $cfg = null, ?array $waSettings = null): array
    {
        $cfg = $cfg ?? self::getVehicleAlertConfig();
        $waSettings = $waSettings ?? (Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: []);
        $targets = self::resolveTargets($cfg);
        if (empty($targets)) {
            return ['sent' => 0, 'errors' => ['Belum ada grup atau nomor WA tujuan yang diatur.']];
        }

        $plate = !empty($rec['license_plate']) ? " (*{$rec['license_plate']}*)" : '';
        $startStr = !empty($rec['start_datetime']) ? format_date_id((string) $rec['start_datetime'], true) : '-';
        $endStr = !empty($rec['end_datetime']) ? format_date_id((string) $rec['end_datetime'], true) : format_date_id(date('Y-m-d H:i'), true);
        $totalKm = (int) ($rawLog['total_km'] ?? 0);
        $tollFee = (float) ($rawLog['toll_fee'] ?? 0);
        $cond = trim((string) ($rawLog['vehicle_condition'] ?? ''));

        $msg = "✅ *KENDARAAN SUDAH DIKEMBALIKAN — PMI JATENG* 🚗\n\n"
            . "• *Kendaraan:* {$rec['vehicle_name']}{$plate}\n"
            . "• *Pengguna:* {$rec['borrower_name']}\n"
            . "• *Acara / Keperluan:* " . ($rec['purpose'] ?: '-') . "\n"
            . "• *Tujuan:* " . ($rec['destination'] ?: '-') . "\n"
            . "• *Berangkat:* {$startStr} WIB\n"
            . "• *Kembali:* *{$endStr} WIB*\n"
            . ($totalKm > 0 ? "• *Jarak Tempuh:* *{$totalKm} km*\n" : '')
            . ($tollFee > 0 ? "• *Biaya Tol:* Rp " . number_format($tollFee, 0, ',', '.') . "\n" : '')
            . ($cond !== '' ? "• *Kondisi Kendaraan:* {$cond}\n" : '')
            . "• *Lihat Detail E-Office:* " . self::EOFFICE_URL . "\n\n"
            . "_Notifikasi pengembalian otomatis dari E-Office PMI Provinsi Jawa Tengah._";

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
                'sender_name' => 'Notif Pengembalian Kendaraan',
                'incoming_text' => '[Kendaraan Kembali #' . $rec['loan_id'] . ']',
                'reply_text' => $msg,
                'model_used' => 'E-Office Vehicle Return',
                'status' => $res['success'] ? 'outbound_manual' : 'error',
                'reason' => $res['success'] ? 'Notifikasi pengembalian terkirim' : ($res['error'] ?? 'Gagal'),
            ]);
        }

        if ($sent > 0) {
            Database::update('eoffice_vehicle_alerts', ['return_alert_sent' => 1, 'return_sent_at' => date('Y-m-d H:i:s')], 'id = ?', [(int) $rec['id']]);
            AuditLogger::log('vehicle_return_alert_sent', 'administration', 'eoffice_vehicle_alert', (string) $rec['id'], "Notifikasi pengembalian {$rec['vehicle_name']} dikirim ke {$sent} tujuan WA");
        }
        return ['sent' => $sent, 'errors' => $errors];
    }

    public static function composeVehicleRecapMessage(): string
    {
        $ePdo = self::connectEoffice();
        $todayId = format_date_id(date('Y-m-d'));
        $rows = [];
        if ($ePdo) {
            try {
                $rows = $ePdo->query(
                    "SELECT vehicle_name, license_plate, driver_name, destination, purpose, description, log_date, time_start, time_end, total_km, status
                     FROM logbooks
                     WHERE log_date = CURDATE() OR (time_end IS NULL OR time_end = '' OR time_end = '00:00:00')
                     ORDER BY log_date DESC, id DESC LIMIT 30"
                )->fetchAll() ?: [];
            } catch (\Throwable) {
            }
        }

        if (empty($rows)) {
            return "📊 *LAPORAN REKAP PENGGUNAAN KENDARAAN — PMI JATENG*\n"
                . "📅 _{$todayId}_\n\n"
                . "Belum ada catatan penggunaan kendaraan hari ini (seluruh kendaraan berada di markas).\n\n"
                . "🔗 E-Office: " . self::EOFFICE_URL;
        }

        $totalTrips = count($rows);
        $stillOut = 0;
        $returnedCnt = 0;
        $totalKmAll = 0;
        $lines = [];
        foreach ($rows as $i => $r) {
            $rawEnd = trim((string) ($r['time_end'] ?? ''));
            $isRet = ($rawEnd !== '' && $rawEnd !== '00:00:00' && $rawEnd !== '00:00');
            if ($isRet) {
                $returnedCnt++;
            } else {
                $stillOut++;
            }
            $km = (int) ($r['total_km'] ?? 0);
            $totalKmAll += $km;
            $plate = !empty($r['license_plate']) ? " ({$r['license_plate']})" : '';
            $jamStart = substr((string) ($r['time_start'] ?? '-'), 0, 5);
            $jamEnd = $isRet ? substr($rawEnd, 0, 5) : 'Belum kembali';
            $purpose = trim((string) (($r['purpose'] ?? '') ?: ($r['description'] ?? '-')));
            $stIcon = $isRet ? '✅ Kembali' : '🚗 Masih Digunakan';
            $lines[] = ($i + 1) . ". *{$r['vehicle_name']}*{$plate} — {$stIcon}\n"
                . "   👤 {$r['driver_name']} | 📍 " . ($r['destination'] ?: '-') . "\n"
                . "   🎯 {$purpose}\n"
                . "   🕒 {$jamStart} s/d {$jamEnd}" . ($km > 0 ? " | 🛣️ {$km} km" : '');
        }

        return "📊 *LAPORAN REKAP PENGGUNAAN KENDARAAN — PMI JATENG*\n"
            . "📅 _{$todayId}_\n"
            . "📌 Total: *{$totalTrips} perjalanan* | ✅ Kembali: *{$returnedCnt}* | 🚗 Belum Kembali: *{$stillOut}*"
            . ($totalKmAll > 0 ? " | 🛣️ Total: *{$totalKmAll} km*" : '') . "\n\n"
            . implode("\n\n", $lines)
            . "\n\n🔗 Lihat detail di E-Office: " . self::EOFFICE_URL;
    }

    public static function sendVehicleRecap(bool $force = false): array
    {
        $cfg = self::getVehicleAlertConfig();
        if (!$force && !$cfg['recap_enabled']) {
            return ['success' => false, 'sent' => 0, 'message' => 'Laporan rekap kendaraan otomatis sedang nonaktif.'];
        }
        $today = date('Y-m-d');
        if (!$force && $cfg['recap_last_sent'] === $today) {
            return ['success' => true, 'sent' => 0, 'message' => 'Rekap kendaraan hari ini sudah terkirim.'];
        }
        if (!$force && date('H:i') < $cfg['recap_time']) {
            return ['success' => true, 'sent' => 0, 'message' => "Menunggu jadwal rekap kendaraan ({$cfg['recap_time']} WIB)."];
        }

        $targets = self::resolveTargets($cfg);
        if (empty($targets)) {
            return ['success' => false, 'sent' => 0, 'message' => 'Belum ada grup atau nomor WA tujuan untuk rekap kendaraan.'];
        }

        $msg = self::composeVehicleRecapMessage();
        $waSettings = Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: [];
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
                'sender_name' => 'Laporan Rekap Kendaraan',
                'incoming_text' => '[Rekap Kendaraan ' . $today . ']',
                'reply_text' => $msg,
                'model_used' => 'E-Office Vehicle Recap',
                'status' => $res['success'] ? 'outbound_manual' : 'error',
                'reason' => $res['success'] ? 'Rekap kendaraan terkirim' : ($res['error'] ?? 'Gagal'),
            ]);
        }

        if ($sent > 0) {
            if (!$force) {
                self::upsertSetting('vehicle_recap_last_sent_date', $today);
            }
            AuditLogger::log('vehicle_recap_sent', 'administration', 'eoffice_vehicle_alerts', $today, "Laporan rekap kendaraan dikirim ke {$sent} tujuan WA");
            return ['success' => true, 'sent' => $sent, 'message' => "Laporan rekap kendaraan berhasil dikirim ke {$sent} tujuan WA!"];
        }
        return ['success' => false, 'sent' => 0, 'message' => 'Gagal mengirim rekap kendaraan: ' . implode('; ', $errors)];
    }

    /**
     * Poll Pengajuan Pengadaan (`pengadaan`) & Kasbon (`finance_requests`) in E-Office and broadcast WA alerts.
     */
    public static function pollFinanceRequests(bool $sendAlerts = true): array
    {
        self::ensureTableExists();
        $ePdo = self::connectEoffice();
        if (!$ePdo) {
            return ['success' => false, 'message' => 'Database E-Office belum terhubung.', 'new_count' => 0, 'alerts_sent' => 0];
        }

        $tables = array_flip($ePdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN));
        $cfg = self::getFinanceAlertConfig();
        $waSettings = Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: [];
        $isFirstSeed = ((int) Database::fetchColumn('SELECT COUNT(*) FROM eoffice_finance_alerts')) === 0;

        $newCount = 0;
        $alertsSent = 0;
        $items = [];

        // 1. Pengajuan Pengadaan (`pengadaan` + `pengadaan_items`)
        if (isset($tables['pengadaan'])) {
            try {
                $pRows = $ePdo->query(
                    "SELECT p.id, p.nomor_pengajuan, p.tanggal_pengajuan, p.tanggal_digunakan, p.perihal, p.rincian,
                            p.estimasi_biaya, p.kategori, p.status, p.created_at,
                            COALESCE(NULLIF(u.fullname,''), u.username, 'Pemohon') AS requester_name
                     FROM pengadaan p
                     LEFT JOIN users u ON p.user_id = u.id
                     ORDER BY p.id DESC LIMIT 20"
                )->fetchAll() ?: [];

                $itemsByPid = [];
                if (!empty($pRows) && isset($tables['pengadaan_items'])) {
                    $pIds = implode(',', array_map(fn($x) => (int) $x['id'], $pRows));
                    foreach (($ePdo->query("SELECT pengadaan_id, uraian, jumlah, satuan, jumlah_harga FROM pengadaan_items WHERE pengadaan_id IN ({$pIds})")->fetchAll() ?: []) as $pi) {
                        $itemsByPid[(int) $pi['pengadaan_id']][] = $pi;
                    }
                }

                foreach ($pRows as $pr) {
                    $pid = (int) $pr['id'];
                    $detLines = [];
                    foreach (array_slice($itemsByPid[$pid] ?? [], 0, 6) as $it) {
                        $detLines[] = trim((string) $it['uraian']) . ' (' . $it['jumlah'] . ' ' . ($it['satuan'] ?: 'unit') . ' — Rp ' . number_format((float) $it['jumlah_harga'], 0, ',', '.') . ')';
                    }
                    $items[] = [
                        'req_type' => 'pengadaan',
                        'external_id' => $pid,
                        'ref_number' => (string) ($pr['nomor_pengajuan'] ?: ('PGD-' . $pid)),
                        'requester_name' => (string) ($pr['requester_name'] ?: '-'),
                        'title' => (string) ($pr['perihal'] ?: 'Pengajuan Pengadaan'),
                        'amount' => (float) ($pr['estimasi_biaya'] ?? 0),
                        'details_summary' => !empty($detLines) ? implode("\n", $detLines) : trim((string) ($pr['rincian'] ?? '')),
                        'ref_date' => (string) ($pr['tanggal_pengajuan'] ?: $pr['created_at']),
                        'req_status' => (string) ($pr['status'] ?: 'pending'),
                    ];
                }
            } catch (\Throwable) {
            }
        }

        // 2. Pengajuan Kasbon / Keuangan (`finance_requests`)
        if (isset($tables['finance_requests'])) {
            try {
                $fRows = $ePdo->query(
                    "SELECT f.id, f.type, f.amount, f.description, f.details, f.status, f.created_at,
                            COALESCE(NULLIF(u.fullname,''), u.username, 'Pemohon') AS requester_name
                     FROM finance_requests f
                     LEFT JOIN users u ON f.user_id = u.id
                     ORDER BY f.id DESC LIMIT 20"
                )->fetchAll() ?: [];

                foreach ($fRows as $fr) {
                    $fid = (int) $fr['id'];
                    $detLines = [];
                    $dec = json_decode((string) ($fr['details'] ?? ''), true);
                    if (is_array($dec)) {
                        foreach (array_slice($dec, 0, 6) as $d) {
                            $nm = trim((string) ($d['name'] ?? $d['uraian'] ?? 'Item'));
                            $am = (float) ($d['amount'] ?? $d['jumlah'] ?? 0);
                            $detLines[] = $nm . ($am > 0 ? ' (Rp ' . number_format($am, 0, ',', '.') . ')' : '');
                        }
                    }
                    $typeLbl = strtoupper((string) ($fr['type'] ?: 'KASBON'));
                    $items[] = [
                        'req_type' => 'kasbon',
                        'external_id' => $fid,
                        'ref_number' => $typeLbl . '-' . $fid,
                        'requester_name' => (string) ($fr['requester_name'] ?: '-'),
                        'title' => (string) ($fr['description'] ?: ('Pengajuan ' . $typeLbl)),
                        'amount' => (float) ($fr['amount'] ?? 0),
                        'details_summary' => implode("\n", $detLines),
                        'ref_date' => (string) ($fr['created_at'] ?: date('Y-m-d')),
                        'req_status' => (string) ($fr['status'] ?: 'pending'),
                    ];
                }
            } catch (\Throwable) {
            }
        }

        foreach ($items as $it) {
            $existing = Database::fetch(
                'SELECT * FROM eoffice_finance_alerts WHERE req_type = ? AND external_id = ? LIMIT 1',
                [$it['req_type'], $it['external_id']]
            );
            if ($existing) {
                if ($existing['req_status'] !== $it['req_status']) {
                    Database::update('eoffice_finance_alerts', ['req_status' => mb_substr($it['req_status'], 0, 60)], 'id = ?', [(int) $existing['id']]);
                }
                if ($sendAlerts && $cfg['enabled'] && empty($existing['alert_sent'])) {
                    $createdTs = strtotime((string) ($existing['created_at'] ?? '')) ?: 0;
                    if ($createdTs === 0 || (time() - $createdTs) <= 86400) {
                        $bRes = self::broadcastFinanceAlert($existing, $cfg, $waSettings);
                        if ($bRes['sent'] > 0) {
                            $alertsSent++;
                        }
                    }
                }
                continue;
            }

            $id = Database::insert('eoffice_finance_alerts', [
                'req_type' => $it['req_type'],
                'external_id' => $it['external_id'],
                'ref_number' => mb_substr($it['ref_number'], 0, 120),
                'requester_name' => mb_substr($it['requester_name'], 0, 180),
                'title' => mb_substr($it['title'], 0, 250),
                'amount' => $it['amount'],
                'details_summary' => $it['details_summary'] ?: null,
                'ref_date' => mb_substr($it['ref_date'], 0, 64) ?: null,
                'req_status' => mb_substr($it['req_status'], 0, 60),
                'alert_sent' => $isFirstSeed ? 1 : 0,
            ]);
            $newCount++;

            if ($sendAlerts && $cfg['enabled'] && !$isFirstSeed) {
                $rec = Database::fetch('SELECT * FROM eoffice_finance_alerts WHERE id = ?', [$id]);
                if ($rec) {
                    $bRes = self::broadcastFinanceAlert($rec, $cfg, $waSettings);
                    if ($bRes['sent'] > 0) {
                        $alertsSent++;
                    }
                }
            }
        }

        return ['success' => true, 'new_count' => $newCount, 'alerts_sent' => $alertsSent];
    }

    public static function broadcastFinanceAlert(array $rec, ?array $cfg = null, ?array $waSettings = null): array
    {
        $cfg = $cfg ?? self::getFinanceAlertConfig();
        $waSettings = $waSettings ?? (Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: []);
        $targets = self::resolveTargets($cfg);
        if (empty($targets)) {
            return ['sent' => 0, 'errors' => ['Belum ada grup atau nomor WA tujuan untuk Pengadaan & Kasbon.']];
        }

        $isPengadaan = ($rec['req_type'] ?? '') === 'pengadaan';
        $header = $isPengadaan ? '🛒 *PENGAJUAN PENGADAAN BARU — E-OFFICE PMI JATENG*' : '💰 *PENGAJUAN KASBON BARU — E-OFFICE PMI JATENG*';
        $tglStr = format_date_id((string) ($rec['ref_date'] ?: date('Y-m-d')));
        $amtStr = 'Rp ' . number_format((float) ($rec['amount'] ?? 0), 0, ',', '.');
        $detText = trim((string) ($rec['details_summary'] ?? ''));

        $msg = "{$header}\n\n"
            . "• *No. Pengajuan:* " . ($rec['ref_number'] ?: '-') . "\n"
            . "• *Pemohon:* *{$rec['requester_name']}*\n"
            . "• *Perihal / Keperluan:* *{$rec['title']}*\n"
            . "• *Estimasi / Nominal:* *{$amtStr}*\n"
            . "• *Tanggal:* {$tglStr}\n"
            . "• *Status:* " . strtoupper(str_replace('_', ' ', (string) ($rec['req_status'] ?: 'PENDING'))) . "\n";
        if ($detText !== '') {
            $bullets = implode("\n", array_map(fn($l) => '   - ' . $l, preg_split('/\r?\n/', $detText) ?: []));
            $msg .= "• *Rincian:*\n{$bullets}\n";
        }
        $msg .= "• *Proses / Approval di E-Office:* " . self::EOFFICE_URL . "\n\n"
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
                'sender_name' => $isPengadaan ? 'Notif Pengadaan E-Office' : 'Notif Kasbon E-Office',
                'incoming_text' => '[' . ($isPengadaan ? 'Pengadaan' : 'Kasbon') . ' #' . $rec['external_id'] . ']',
                'reply_text' => $msg,
                'model_used' => 'E-Office Finance Alert',
                'status' => $res['success'] ? 'outbound_manual' : 'error',
                'reason' => $res['success'] ? 'Notifikasi pengadaan/kasbon terkirim' : ($res['error'] ?? 'Gagal'),
            ]);
        }

        if ($sent > 0) {
            Database::update('eoffice_finance_alerts', ['alert_sent' => 1, 'sent_at' => date('Y-m-d H:i:s')], 'id = ?', [(int) $rec['id']]);
            AuditLogger::log('finance_alert_sent', 'administration', 'eoffice_finance_alert', (string) $rec['id'], "Notifikasi {$rec['req_type']} #{$rec['external_id']} dikirim ke {$sent} tujuan WA");
        }
        return ['sent' => $sent, 'errors' => $errors];
    }

    /**
     * Determine whether an E-Office request status still requires approval.
     */
    private static function isStatusPendingApproval(string $status): bool
    {
        $st = strtolower(trim($status));
        if ($st === '') {
            return true;
        }
        foreach (['approved', 'disetujui', 'rejected', 'ditolak', 'cancelled', 'canceled', 'dibatalkan', 'selesai', 'completed', 'draft', 'paid', 'lunas', 'done', 'closed'] as $final) {
            if ($st === $final) {
                return false;
            }
        }
        return true;
    }

    /**
     * Format human-readable approval stage label from status & stage columns.
     */
    private static function formatApprovalStage(string $rawStatus, array $row = []): string
    {
        $st = strtolower(trim($rawStatus));
        if (in_array($st, ['approved', 'disetujui', 'completed', 'selesai', 'paid', 'lunas'], true)) {
            return 'Disetujui';
        }
        if (in_array($st, ['rejected', 'ditolak'], true)) {
            return 'Ditolak';
        }
        if (in_array($st, ['cancelled', 'canceled', 'dibatalkan'], true)) {
            return 'Dibatalkan';
        }
        if (str_contains($st, 'kamarkas') || str_contains($st, 'markas')) {
            return 'Menunggu Approval Kepala Markas';
        }
        if (str_contains($st, 'kabag')) {
            return 'Menunggu Approval Kepala Bagian';
        }
        if (str_contains($st, 'sekretaris')) {
            return 'Menunggu Approval Sekretaris';
        }
        if (str_contains($st, 'bendahara')) {
            return 'Menunggu Approval Bendahara';
        }
        if (str_contains($st, 'keuangan')) {
            return 'Menunggu Approval Keuangan';
        }
        if (str_contains($st, 'spi')) {
            return 'Menunggu Approval SPI';
        }
        if (str_contains($st, 'pimpinan') || str_contains($st, 'ketua')) {
            return 'Menunggu Approval Pimpinan';
        }
        // Inspect granular approval columns if available
        if (isset($row['kabag_status']) && strtolower((string) $row['kabag_status']) === 'pending') {
            return 'Menunggu Approval Kepala Bagian';
        }
        if (isset($row['kamarkas_status']) && strtolower((string) $row['kamarkas_status']) === 'pending') {
            return 'Menunggu Approval Kepala Markas';
        }
        if (isset($row['sekretaris_status']) && strtolower((string) $row['sekretaris_status']) === 'pending') {
            return 'Menunggu Approval Sekretaris';
        }
        if (isset($row['pimpinan_status']) && strtolower((string) $row['pimpinan_status']) === 'pending') {
            return 'Menunggu Approval Pimpinan';
        }
        return 'Menunggu Approval';
    }

    /**
     * Poll E-Office requests needing approval: Cuti, Ijin, Perjalanan Dinas, Pengadaan, Kasbon.
     */
    public static function pollApprovalRequests(bool $sendAlerts = true): array
    {
        self::ensureTableExists();
        $ePdo = self::connectEoffice();
        if (!$ePdo) {
            return ['success' => false, 'message' => 'Database E-Office belum terhubung.', 'new_count' => 0, 'alerts_sent' => 0];
        }

        $tables = array_flip($ePdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN));
        $cfg = self::getApprovalAlertConfig();
        $waSettings = Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: [];
        $isFirstSeed = ((int) Database::fetchColumn('SELECT COUNT(*) FROM eoffice_approval_alerts')) === 0;

        $items = [];

        // 1. Cuti & Ijin (`leaves`)
        if (isset($tables['leaves'])) {
            try {
                $lRows = $ePdo->query(
                    "SELECT l.*, COALESCE(NULLIF(u.fullname,''), u.username, 'Pegawai') AS requester_name
                     FROM leaves l
                     LEFT JOIN users u ON l.user_id = u.id
                     ORDER BY l.id DESC LIMIT 30"
                )->fetchAll() ?: [];

                foreach ($lRows as $lr) {
                    $lid = (int) ($lr['id'] ?? 0);
                    if ($lid <= 0) {
                        continue;
                    }
                    $ltRaw = strtolower(trim((string) ($lr['leave_type'] ?? '')));
                    $isCuti = str_contains($ltRaw, 'cuti');
                    $reqType = $isCuti ? 'cuti' : 'ijin';

                    $startD = trim((string) ($lr['start_date'] ?? ''));
                    $endD = trim((string) (($lr['end_date'] ?? '') ?: $startD));
                    $dateRange = $startD !== ''
                        ? (($endD !== '' && $endD !== $startD) ? format_date_id($startD) . ' s/d ' . format_date_id($endD) : format_date_id($startD))
                        : '-';

                    $subParts = [];
                    if ($isCuti && !empty($lr['cuti_type'])) {
                        $subParts[] = ucwords(str_replace('_', ' ', (string) $lr['cuti_type']));
                    } elseif (!$isCuti && !empty($lr['permit_category'])) {
                        $subParts[] = ucwords(str_replace('_', ' ', (string) $lr['permit_category']));
                    } elseif ($ltRaw !== '') {
                        $subParts[] = ucwords(str_replace('_', ' ', $ltRaw));
                    }
                    if (!empty($lr['start_time']) && !empty($lr['end_time'])) {
                        $subParts[] = substr((string) $lr['start_time'], 0, 5) . '–' . substr((string) $lr['end_time'], 0, 5) . ' WIB';
                    } elseif (!empty($lr['permit_duration_type'])) {
                        $subParts[] = ucwords(str_replace('_', ' ', (string) $lr['permit_duration_type']));
                    }

                    $detLines = [];
                    if (!empty($lr['address_during_leave'])) {
                        $detLines[] = 'Alamat: ' . trim((string) $lr['address_during_leave']);
                    }
                    if (!empty($lr['contact_number'])) {
                        $detLines[] = 'Kontak: ' . trim((string) $lr['contact_number']);
                    }

                    $rawSt = (string) ($lr['status'] ?? 'pending');
                    $needsApp = self::isStatusPendingApproval($rawSt);
                    $items[] = [
                        'req_type' => $reqType,
                        'external_id' => $lid,
                        'ref_number' => ($isCuti ? 'CUTI-' : 'IJIN-') . $lid,
                        'requester_name' => trim((string) ($lr['requester_name'] ?? '-')),
                        'title' => trim((string) (($lr['reason'] ?? '') ?: ($isCuti ? 'Pengajuan Cuti' : 'Pengajuan Ijin'))),
                        'subtitle' => implode(' • ', $subParts),
                        'date_range' => $dateRange,
                        'amount' => 0.0,
                        'details_summary' => implode("\n", $detLines),
                        'approval_stage' => self::formatApprovalStage($rawSt, $lr),
                        'req_status' => $rawSt ?: 'pending',
                        'needs_approval' => $needsApp ? 1 : 0,
                    ];
                }
            } catch (\Throwable) {
            }
        }

        // 2. Perjalanan Dinas (`business_trips`)
        if (isset($tables['business_trips'])) {
            try {
                $bRows = $ePdo->query(
                    "SELECT bt.id, bt.user_id, bt.start_date, bt.end_date, bt.destination, bt.tujuan_1, bt.tujuan_2, bt.tujuan_3,
                            bt.event_name, bt.reason, bt.nomor_st, bt.nomor_surat, bt.alat_transportasi, bt.trip_type,
                            bt.status, bt.kabag_status, bt.kamarkas_status, bt.sekretaris_status, bt.pimpinan_status,
                            COALESCE(NULLIF(u.fullname,''), u.username, 'Pemohon') AS requester_name
                     FROM business_trips bt
                     LEFT JOIN users u ON bt.user_id = u.id
                     WHERE COALESCE(LOWER(bt.trip_type), '') != 'berita'
                     ORDER BY bt.id DESC LIMIT 25"
                )->fetchAll() ?: [];

                $membersByBt = [];
                if (!empty($bRows) && isset($tables['business_trip_members'])) {
                    $bIds = implode(',', array_map(fn($x) => (int) $x['id'], $bRows));
                    foreach (($ePdo->query(
                        "SELECT m.business_trip_id, COALESCE(NULLIF(u.fullname,''), u.username) AS member_name
                         FROM business_trip_members m
                         LEFT JOIN users u ON m.user_id = u.id
                         WHERE m.business_trip_id IN ({$bIds})
                           AND COALESCE(LOWER(m.status), 'active') NOT IN ('cancelled', 'inactive', 'dibatalkan')"
                    )->fetchAll() ?: []) as $mr) {
                        $nm = trim((string) ($mr['member_name'] ?? ''));
                        if ($nm !== '') {
                            $membersByBt[(int) $mr['business_trip_id']][] = $nm;
                        }
                    }
                }

                foreach ($bRows as $br) {
                    $bid = (int) ($br['id'] ?? 0);
                    if ($bid <= 0) {
                        continue;
                    }
                    $destParts = [];
                    foreach (['destination', 'tujuan_1', 'tujuan_2', 'tujuan_3'] as $dk) {
                        $dv = trim(str_replace('*', '', (string) ($br[$dk] ?? '')));
                        if ($dv !== '' && !in_array($dv, $destParts, true)) {
                            $destParts[] = $dv;
                        }
                    }
                    $destStr = !empty($destParts) ? implode(' → ', array_slice($destParts, 0, 3)) : '-';
                    $startD = trim((string) ($br['start_date'] ?? ''));
                    $endD = trim((string) (($br['end_date'] ?? '') ?: $startD));
                    $dateRange = $startD !== ''
                        ? (($endD !== '' && $endD !== $startD) ? format_date_id($startD) . ' s/d ' . format_date_id($endD) : format_date_id($startD))
                        : '-';

                    $mNames = array_values(array_unique(array_filter(array_merge([trim((string) ($br['requester_name'] ?? ''))], $membersByBt[$bid] ?? []))));
                    $detLines = [];
                    if (!empty($mNames)) {
                        $detLines[] = 'Personil: ' . implode(', ', array_slice($mNames, 0, 8));
                    }
                    if (!empty($br['alat_transportasi'])) {
                        $detLines[] = 'Transportasi: ' . trim((string) $br['alat_transportasi']);
                    }

                    $rawSt = (string) ($br['status'] ?? 'pending');
                    $needsApp = self::isStatusPendingApproval($rawSt);
                    $items[] = [
                        'req_type' => 'perjalanan_dinas',
                        'external_id' => $bid,
                        'ref_number' => trim((string) (($br['nomor_st'] ?? '') ?: (($br['nomor_surat'] ?? '') ?: ('DL-' . $bid)))),
                        'requester_name' => trim((string) ($br['requester_name'] ?? '-')),
                        'title' => trim(str_replace('*', '', (string) (($br['event_name'] ?? '') ?: (($br['reason'] ?? '') ?: 'Pengajuan Perjalanan Dinas')))),
                        'subtitle' => $destStr,
                        'date_range' => $dateRange,
                        'amount' => 0.0,
                        'details_summary' => implode("\n", $detLines),
                        'approval_stage' => self::formatApprovalStage($rawSt, $br),
                        'req_status' => $rawSt ?: 'pending',
                        'needs_approval' => $needsApp ? 1 : 0,
                    ];
                }
            } catch (\Throwable) {
            }
        }

        // 3. Pengajuan Pengadaan (`pengadaan`)
        if (isset($tables['pengadaan'])) {
            try {
                $pRows = $ePdo->query(
                    "SELECT p.id, p.nomor_pengajuan, p.tanggal_pengajuan, p.perihal, p.rincian,
                            p.estimasi_biaya, p.kategori, p.status, p.created_at,
                            COALESCE(NULLIF(u.fullname,''), u.username, 'Pemohon') AS requester_name
                     FROM pengadaan p
                     LEFT JOIN users u ON p.user_id = u.id
                     ORDER BY p.id DESC LIMIT 20"
                )->fetchAll() ?: [];

                $itemsByPid = [];
                if (!empty($pRows) && isset($tables['pengadaan_items'])) {
                    $pIds = implode(',', array_map(fn($x) => (int) $x['id'], $pRows));
                    foreach (($ePdo->query("SELECT pengadaan_id, uraian, jumlah, satuan, jumlah_harga FROM pengadaan_items WHERE pengadaan_id IN ({$pIds})")->fetchAll() ?: []) as $pi) {
                        $itemsByPid[(int) $pi['pengadaan_id']][] = $pi;
                    }
                }

                foreach ($pRows as $pr) {
                    $pid = (int) $pr['id'];
                    $detLines = [];
                    foreach (array_slice($itemsByPid[$pid] ?? [], 0, 6) as $it) {
                        $detLines[] = trim((string) $it['uraian']) . ' (' . $it['jumlah'] . ' ' . ($it['satuan'] ?: 'unit') . ' — Rp ' . number_format((float) $it['jumlah_harga'], 0, ',', '.') . ')';
                    }
                    $rawSt = (string) ($pr['status'] ?: 'pending');
                    $needsApp = self::isStatusPendingApproval($rawSt);
                    $items[] = [
                        'req_type' => 'pengadaan',
                        'external_id' => $pid,
                        'ref_number' => (string) ($pr['nomor_pengajuan'] ?: ('PGD-' . $pid)),
                        'requester_name' => (string) ($pr['requester_name'] ?: '-'),
                        'title' => (string) ($pr['perihal'] ?: 'Pengajuan Pengadaan'),
                        'subtitle' => trim((string) ($pr['kategori'] ?? '')),
                        'date_range' => format_date_id((string) ($pr['tanggal_pengajuan'] ?: $pr['created_at'] ?: date('Y-m-d'))),
                        'amount' => (float) ($pr['estimasi_biaya'] ?? 0),
                        'details_summary' => !empty($detLines) ? implode("\n", $detLines) : trim((string) ($pr['rincian'] ?? '')),
                        'approval_stage' => self::formatApprovalStage($rawSt, $pr),
                        'req_status' => $rawSt,
                        'needs_approval' => $needsApp ? 1 : 0,
                    ];
                }
            } catch (\Throwable) {
            }
        }

        // 4. Pengajuan Kasbon (`finance_requests`)
        if (isset($tables['finance_requests'])) {
            try {
                $fRows = $ePdo->query(
                    "SELECT f.id, f.type, f.amount, f.description, f.details, f.status, f.created_at,
                            COALESCE(NULLIF(u.fullname,''), u.username, 'Pemohon') AS requester_name
                     FROM finance_requests f
                     LEFT JOIN users u ON f.user_id = u.id
                     ORDER BY f.id DESC LIMIT 20"
                )->fetchAll() ?: [];

                foreach ($fRows as $fr) {
                    $fid = (int) $fr['id'];
                    $detLines = [];
                    $dec = json_decode((string) ($fr['details'] ?? ''), true);
                    if (is_array($dec)) {
                        foreach (array_slice($dec, 0, 6) as $d) {
                            $nm = trim((string) ($d['name'] ?? $d['uraian'] ?? 'Item'));
                            $am = (float) ($d['amount'] ?? $d['jumlah'] ?? 0);
                            $detLines[] = $nm . ($am > 0 ? ' (Rp ' . number_format($am, 0, ',', '.') . ')' : '');
                        }
                    }
                    $typeLbl = strtoupper((string) ($fr['type'] ?: 'KASBON'));
                    $rawSt = (string) ($fr['status'] ?: 'pending');
                    $needsApp = self::isStatusPendingApproval($rawSt);
                    $items[] = [
                        'req_type' => 'kasbon',
                        'external_id' => $fid,
                        'ref_number' => $typeLbl . '-' . $fid,
                        'requester_name' => (string) ($fr['requester_name'] ?: '-'),
                        'title' => (string) ($fr['description'] ?: ('Pengajuan ' . $typeLbl)),
                        'subtitle' => $typeLbl,
                        'date_range' => format_date_id((string) ($fr['created_at'] ?: date('Y-m-d'))),
                        'amount' => (float) ($fr['amount'] ?? 0),
                        'details_summary' => implode("\n", $detLines),
                        'approval_stage' => self::formatApprovalStage($rawSt, $fr),
                        'req_status' => $rawSt,
                        'needs_approval' => $needsApp ? 1 : 0,
                    ];
                }
            } catch (\Throwable) {
            }
        }

        $newCount = 0;
        $alertsSent = 0;

        foreach ($items as $it) {
            $existing = Database::fetch(
                'SELECT * FROM eoffice_approval_alerts WHERE req_type = ? AND external_id = ? LIMIT 1',
                [$it['req_type'], $it['external_id']]
            );
            if ($existing) {
                if (
                    $existing['req_status'] !== $it['req_status']
                    || $existing['approval_stage'] !== $it['approval_stage']
                    || (int) $existing['needs_approval'] !== (int) $it['needs_approval']
                ) {
                    Database::update('eoffice_approval_alerts', [
                        'req_status' => mb_substr($it['req_status'], 0, 60),
                        'approval_stage' => mb_substr($it['approval_stage'], 0, 120),
                        'needs_approval' => (int) $it['needs_approval'],
                    ], 'id = ?', [(int) $existing['id']]);
                    $existing['req_status'] = $it['req_status'];
                    $existing['approval_stage'] = $it['approval_stage'];
                    $existing['needs_approval'] = (int) $it['needs_approval'];
                }

                if (
                    $sendAlerts
                    && $cfg['enabled']
                    && in_array($it['req_type'], $cfg['types'], true)
                    && !empty($existing['needs_approval'])
                    && empty($existing['alert_sent'])
                ) {
                    $createdTs = strtotime((string) ($existing['created_at'] ?? '')) ?: 0;
                    if ($createdTs === 0 || (time() - $createdTs) <= 86400) {
                        $bRes = self::broadcastApprovalAlert($existing, $cfg, $waSettings);
                        if ($bRes['sent'] > 0) {
                            $alertsSent++;
                        }
                    }
                }
                continue;
            }

            $shouldSkipAlert = $isFirstSeed || empty($it['needs_approval']);
            $id = Database::insert('eoffice_approval_alerts', [
                'req_type' => $it['req_type'],
                'external_id' => $it['external_id'],
                'ref_number' => mb_substr($it['ref_number'], 0, 120),
                'requester_name' => mb_substr($it['requester_name'], 0, 180),
                'title' => mb_substr($it['title'], 0, 250),
                'subtitle' => mb_substr($it['subtitle'], 0, 250) ?: null,
                'date_range' => mb_substr($it['date_range'], 0, 120) ?: null,
                'amount' => $it['amount'],
                'details_summary' => $it['details_summary'] ?: null,
                'approval_stage' => mb_substr($it['approval_stage'], 0, 120),
                'req_status' => mb_substr($it['req_status'], 0, 60),
                'needs_approval' => (int) $it['needs_approval'],
                'alert_sent' => $shouldSkipAlert ? 1 : 0,
            ]);
            $newCount++;

            if (
                $sendAlerts
                && $cfg['enabled']
                && !$shouldSkipAlert
                && in_array($it['req_type'], $cfg['types'], true)
            ) {
                $rec = Database::fetch('SELECT * FROM eoffice_approval_alerts WHERE id = ?', [$id]);
                if ($rec) {
                    $bRes = self::broadcastApprovalAlert($rec, $cfg, $waSettings);
                    if ($bRes['sent'] > 0) {
                        $alertsSent++;
                    }
                }
            }
        }

        return ['success' => true, 'new_count' => $newCount, 'alerts_sent' => $alertsSent];
    }

    public static function broadcastApprovalAlert(array $rec, ?array $cfg = null, ?array $waSettings = null): array
    {
        $cfg = $cfg ?? self::getApprovalAlertConfig();
        $waSettings = $waSettings ?? (Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: []);
        $targets = self::resolveTargets($cfg);
        if (empty($targets)) {
            return ['sent' => 0, 'errors' => ['Belum ada grup atau nomor WA tujuan untuk Notif Pengajuan Approval.']];
        }

        $type = (string) ($rec['req_type'] ?? 'cuti');
        $meta = match ($type) {
            'cuti' => ['header' => '🏖️ *PENGAJUAN CUTI PERLU APPROVAL — PMI JATENG*', 'sub_label' => 'Jenis Cuti', 'title_label' => 'Alasan / Keperluan'],
            'ijin' => ['header' => '📝 *PENGAJUAN IJIN PERLU APPROVAL — PMI JATENG*', 'sub_label' => 'Kategori Ijin', 'title_label' => 'Alasan / Keperluan'],
            'perjalanan_dinas' => ['header' => '🧳 *PENGAJUAN PERJALANAN DINAS PERLU APPROVAL — PMI JATENG*', 'sub_label' => 'Tujuan', 'title_label' => 'Acara / Kegiatan'],
            'pengadaan' => ['header' => '🛒 *PENGAJUAN PENGADAAN PERLU APPROVAL — PMI JATENG*', 'sub_label' => 'Kategori', 'title_label' => 'Perihal / Keperluan'],
            'kasbon' => ['header' => '💰 *PENGAJUAN KASBON PERLU APPROVAL — PMI JATENG*', 'sub_label' => 'Tipe', 'title_label' => 'Keperluan'],
            default => ['header' => '📋 *PENGAJUAN PERLU APPROVAL — PMI JATENG*', 'sub_label' => 'Keterangan', 'title_label' => 'Perihal'],
        };

        $msg = "{$meta['header']}\n\n"
            . "• *No. Referensi:* " . ($rec['ref_number'] ?: '-') . "\n"
            . "• *Pemohon:* *{$rec['requester_name']}*\n"
            . "• *{$meta['title_label']}:* *{$rec['title']}*\n";
        if (!empty($rec['subtitle']) && $rec['subtitle'] !== '-') {
            $msg .= "• *{$meta['sub_label']}:* {$rec['subtitle']}\n";
        }
        if ((float) ($rec['amount'] ?? 0) > 0) {
            $msg .= "• *Nominal / Estimasi:* *Rp " . number_format((float) $rec['amount'], 0, ',', '.') . "*\n";
        }
        $msg .= "• *Tanggal:* " . ($rec['date_range'] ?: '-') . "\n"
            . "• *Status Approval:* *" . ($rec['approval_stage'] ?: 'Menunggu Approval') . "*\n";

        $detText = trim((string) ($rec['details_summary'] ?? ''));
        if ($detText !== '') {
            $bullets = implode("\n", array_map(fn($l) => '   - ' . $l, preg_split('/\r?\n/', $detText) ?: []));
            $msg .= "• *Rincian:*\n{$bullets}\n";
        }
        $msg .= "• *Proses Approval di E-Office:* " . self::EOFFICE_URL . "\n\n"
            . "_Mohon berkenan untuk meninjau & memproses approval di E-Office PMI Provinsi Jawa Tengah._";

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
                'sender_name' => 'Notif Approval E-Office',
                'incoming_text' => '[Approval ' . strtoupper($type) . ' #' . $rec['external_id'] . ']',
                'reply_text' => $msg,
                'model_used' => 'E-Office Approval Alert',
                'status' => $res['success'] ? 'outbound_manual' : 'error',
                'reason' => $res['success'] ? 'Notifikasi approval terkirim' : ($res['error'] ?? 'Gagal'),
            ]);
        }

        if ($sent > 0) {
            Database::update('eoffice_approval_alerts', ['alert_sent' => 1, 'sent_at' => date('Y-m-d H:i:s')], 'id = ?', [(int) $rec['id']]);
            AuditLogger::log('approval_alert_sent', 'administration', 'eoffice_approval_alert', (string) $rec['id'], "Notifikasi approval {$type} #{$rec['external_id']} dikirim ke {$sent} tujuan WA");
        }
        return ['sent' => $sent, 'errors' => $errors];
    }

    /**
     * Compose formatted WhatsApp message for Daily Attendance Recap (Hadir, DL, Belum Presensi).
     */
    public static function composeAttendanceRecapMessage(): string
    {
        $tgl = format_date_id(date('Y-m-d'));
        $jamNow = date('H:i');
        $att = self::getTodayAttendance(null);
        if (!$att['connected']) {
            return "🕒 *REKAP PRESENSI PEGAWAI — PMI JATENG*\n📅 _{$tgl} ({$jamNow} WIB)_\n\nDatabase E-Office belum terhubung.\n🔗 " . self::EOFFICE_URL;
        }

        $rows = $att['rows'] ?? [];
        $dlRows = $att['dl'] ?? [];
        $cutiRows = $att['cuti'] ?? [];
        $izinRows = $att['izin'] ?? [];
        $sakitRows = $att['sakit'] ?? [];
        $otherRows = $att['other'] ?? [];
        $absent = $att['absent'] ?? [];

        $fmtTime = static function ($raw): string {
            $s = trim((string) ($raw ?? ''));
            if ($s === '' || $s === '00:00:00') {
                return '-';
            }
            return preg_match('/(\d{2}:\d{2})/', $s, $m) ? $m[1] : $s;
        };

        $summaryParts = [
            "✅ Hadir: *" . count($rows) . "*",
            "🧳 DL: *" . count($dlRows) . "*",
            "🏖️ Cuti: *" . count($cutiRows) . "*",
            "📝 Izin: *" . count($izinRows) . "*",
            "🤒 Sakit: *" . count($sakitRows) . "*",
        ];
        if (!empty($otherRows)) {
            $summaryParts[] = "📌 Lainnya: *" . count($otherRows) . "*";
        }
        $summaryParts[] = "⚠️ Belum Presensi: *" . count($absent) . "*";

        $out = "🕒 *REKAP PRESENSI PEGAWAI — PMI JATENG*\n"
            . "📅 _{$tgl} • Pukul {$jamNow} WIB_\n"
            . implode(' | ', $summaryParts) . "\n\n";

        if (!empty($rows)) {
            $pLines = [];
            foreach (array_slice($rows, 0, 35) as $i => $r) {
                $in = $fmtTime($r['check_in']);
                $pu = $fmtTime($r['check_out']);
                $pLines[] = ($i + 1) . ". *{$r['emp_name']}* — Masuk: *{$in}* | Pulang: *{$pu}*";
            }
            $out .= "*✅ Hadir di Kantor:*\n" . implode("\n", $pLines);
            if (count($rows) > 35) {
                $out .= "\n_(Menampilkan 35 dari " . count($rows) . " hadir)_";
            }
        } else {
            $out .= "_Belum ada pegawai yang tercatat hadir di kantor hari ini._";
        }

        if (!empty($dlRows)) {
            $dLines = [];
            foreach ($dlRows as $i => $d) {
                $line = ($i + 1) . ". *{$d['emp_name']}*";
                if (!empty($d['destination'])) {
                    $line .= " — 📍 {$d['destination']}";
                }
                if (!empty($d['event_name'])) {
                    $line .= " ({$d['event_name']})";
                }
                $dLines[] = $line;
            }
            $out .= "\n\n*🧳 Dinas Luar / DL (" . count($dlRows) . " orang):*\n" . implode("\n", $dLines);
        }

        $formatLeaveSection = static function (string $title, array $items): string {
            if (empty($items)) {
                return '';
            }
            $lines = [];
            foreach ($items as $i => $item) {
                $line = ($i + 1) . ". *{$item['emp_name']}*";
                $lbl = trim((string) ($item['label'] ?? ''));
                $rsn = trim((string) ($item['reason'] ?? ''));
                if ($lbl !== '') {
                    $line .= " — {$lbl}";
                }
                if ($rsn !== '') {
                    $line .= " ({$rsn})";
                }
                $lines[] = $line;
            }
            return "\n\n*{$title} (" . count($items) . " orang):*\n" . implode("\n", $lines);
        };

        $out .= $formatLeaveSection('🏖️ Cuti', $cutiRows);
        $out .= $formatLeaveSection('📝 Izin', $izinRows);
        $out .= $formatLeaveSection('🤒 Sakit', $sakitRows);
        $out .= $formatLeaveSection('📌 Keterangan Lainnya', $otherRows);

        if (!empty($absent)) {
            $aLines = array_map(
                fn($a, $i) => ($i + 1) . ". {$a['name']}" . (!empty($a['position']) ? " ({$a['position']})" : ''),
                array_slice($absent, 0, 25),
                array_keys(array_slice($absent, 0, 25))
            );
            $out .= "\n\n*⚠️ Belum / Tidak Presensi (" . count($absent) . " orang):*\n" . implode("\n", $aLines);
            if (count($absent) > 25) {
                $out .= "\n_(+ " . (count($absent) - 25) . " lainnya — cek di E-Office)_";
            }
        }

        return $out . "\n\n🔗 Lihat detail lengkap di E-Office: " . self::EOFFICE_URL;
    }

    /**
     * Send Scheduled or Manual Daily Attendance Recap to configured WA groups & numbers.
     * Supports up to 2 daily schedules (e.g., 09:00 pagi & 16:30 sore).
     */
    public static function sendAttendanceRecap(bool $force = false): array
    {
        $cfg = self::getAttendanceRecapConfig();
        if (!$force && !$cfg['enabled']) {
            return ['success' => false, 'sent' => 0, 'message' => 'Rekap presensi otomatis sedang nonaktif.'];
        }

        $today = date('Y-m-d');
        $nowHm = date('H:i');
        $slotToMark = null;

        if (!$force) {
            if ($cfg['weekdays_only'] && (int) date('N') > 5) {
                return ['success' => true, 'sent' => 0, 'message' => 'Hari libur akhir pekan (rekap presensi diatur Senin–Jumat).'];
            }
            // Check Slot 1 (Pagi)
            if ($cfg['time_1'] !== '' && $cfg['last_sent_1'] !== $today && $nowHm >= $cfg['time_1']) {
                $slotToMark = 1;
            } elseif ($cfg['time_2'] !== '' && $cfg['last_sent_2'] !== $today && $nowHm >= $cfg['time_2']) {
                $slotToMark = 2;
            } else {
                return ['success' => true, 'sent' => 0, 'message' => 'Menunggu jadwal rekap presensi berikutnya.'];
            }
        }

        $targets = self::resolveTargets($cfg);
        if (empty($targets)) {
            return ['success' => false, 'sent' => 0, 'message' => 'Belum ada grup atau nomor WA tujuan untuk Rekap Presensi Otomatis.'];
        }

        $msg = self::composeAttendanceRecapMessage();
        $waSettings = Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: [];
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
                'sender_name' => 'Rekap Presensi Otomatis',
                'incoming_text' => '[Rekap Presensi ' . $today . ($slotToMark ? ' #' . $slotToMark : ' Manual') . ']',
                'reply_text' => $msg,
                'model_used' => 'E-Office Attendance Recap',
                'status' => $res['success'] ? 'outbound_manual' : 'error',
                'reason' => $res['success'] ? 'Rekap presensi terkirim' : ($res['error'] ?? 'Gagal'),
            ]);
        }

        if ($sent > 0) {
            if ($slotToMark === 1) {
                self::upsertSetting('attendance_recap_last_sent_1', $today);
            } elseif ($slotToMark === 2) {
                self::upsertSetting('attendance_recap_last_sent_2', $today);
            }
            AuditLogger::log('attendance_recap_sent', 'administration', 'eoffice_attendance_recap', $today, "Rekap presensi otomatis dikirim ke {$sent} tujuan WA");
            return ['success' => true, 'sent' => $sent, 'message' => "Rekap presensi hari ini berhasil dikirim ke {$sent} tujuan WA!"];
        }
        return ['success' => false, 'sent' => 0, 'message' => 'Gagal mengirim rekap presensi: ' . implode('; ', $errors)];
    }

    /**
     * Fetch Vehicle Tax (Pajak Tahunan, Pajak 5 Tahunan, Uji KIR) due list from E-Office `vehicles` table.
     */
    public static function getVehicleTaxDueList(int $withinDays = 30): array
    {
        $ePdo = self::connectEoffice();
        if (!$ePdo) {
            return ['connected' => false, 'overdue' => [], 'due_soon' => [], 'upcoming' => [], 'all' => []];
        }

        try {
            $tables = array_flip($ePdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN));
            if (!isset($tables['vehicles'])) {
                return ['connected' => true, 'overdue' => [], 'due_soon' => [], 'upcoming' => [], 'all' => []];
            }

            $rows = $ePdo->query(
                "SELECT id, name, license_plate, vehicle_category, location, tax_annual_date, tax_5year_date, kir_date, is_has_kir, tax_notes
                 FROM vehicles
                 WHERE is_active = 1 OR is_active IS NULL
                 ORDER BY name ASC"
            )->fetchAll() ?: [];

            $todayTs = strtotime(date('Y-m-d'));
            $overdue = [];
            $dueSoon = [];
            $upcoming = [];
            $all = [];

            foreach ($rows as $v) {
                $checks = [
                    ['type' => 'Pajak Tahunan (STNK)', 'date' => trim((string) ($v['tax_annual_date'] ?? ''))],
                    ['type' => 'Pajak 5 Tahunan (Ganti Plat)', 'date' => trim((string) ($v['tax_5year_date'] ?? ''))],
                ];
                $kirDate = trim((string) ($v['kir_date'] ?? ''));
                if ($kirDate !== '' && $kirDate !== '0000-00-00') {
                    $checks[] = ['type' => 'Uji KIR', 'date' => $kirDate];
                }

                foreach ($checks as $chk) {
                    $dStr = $chk['date'];
                    if ($dStr === '' || $dStr === '0000-00-00') {
                        continue;
                    }
                    $dueTs = strtotime($dStr);
                    if (!$dueTs) {
                        continue;
                    }
                    $daysLeft = (int) floor(($dueTs - $todayTs) / 86400);
                    $urgency = $daysLeft < 0 ? 'overdue' : ($daysLeft <= $withinDays ? 'due_soon' : 'upcoming');

                    $item = [
                        'vehicle_id' => (int) $v['id'],
                        'vehicle_name' => trim((string) ($v['name'] ?: 'Kendaraan PMI')),
                        'license_plate' => trim((string) ($v['license_plate'] ?: '-')),
                        'category' => trim((string) ($v['vehicle_category'] ?: '-')),
                        'location' => trim((string) ($v['location'] ?: '-')),
                        'tax_type' => $chk['type'],
                        'due_date' => $dStr,
                        'due_date_id' => format_date_id($dStr),
                        'days_left' => $daysLeft,
                        'urgency' => $urgency,
                        'tax_notes' => trim((string) ($v['tax_notes'] ?? '')),
                    ];
                    $all[] = $item;
                    if ($urgency === 'overdue') {
                        $overdue[] = $item;
                    } elseif ($urgency === 'due_soon') {
                        $dueSoon[] = $item;
                    } else {
                        $upcoming[] = $item;
                    }
                }
            }

            $sorter = static fn($a, $b) => $a['days_left'] <=> $b['days_left'];
            usort($overdue, $sorter);
            usort($dueSoon, $sorter);
            usort($upcoming, $sorter);
            usort($all, $sorter);

            return [
                'connected' => true,
                'overdue' => $overdue,
                'due_soon' => $dueSoon,
                'upcoming' => $upcoming,
                'all' => $all,
            ];
        } catch (\Throwable) {
            return ['connected' => true, 'overdue' => [], 'due_soon' => [], 'upcoming' => [], 'all' => []];
        }
    }

    public static function composeVehicleTaxAlertMessage(int $withinDays = 30): ?string
    {
        $data = self::getVehicleTaxDueList($withinDays);
        if (!$data['connected']) {
            return null;
        }
        $overdue = $data['overdue'] ?? [];
        $dueSoon = $data['due_soon'] ?? [];
        if (empty($overdue) && empty($dueSoon)) {
            return null;
        }

        $todayId = format_date_id(date('Y-m-d'));
        $parts = [
            "🚨 *PENGINGAT PERPANJANGAN PAJAK & KIR KENDARAAN — PMI JATENG*\n📅 _{$todayId}_",
        ];

        if (!empty($overdue)) {
            $lines = [];
            foreach ($overdue as $i => $it) {
                $late = abs((int) $it['days_left']);
                $lines[] = ($i + 1) . ". *{$it['vehicle_name']}* (`{$it['license_plate']}`)\n"
                    . "   📄 *{$it['tax_type']}* — Jatuh tempo: *{$it['due_date_id']}* (⚠️ Terlambat {$late} hari)";
            }
            $parts[] = "🔴 *SUDAH JATUH TEMPO / TERLAMBAT (" . count($overdue) . "):*\n" . implode("\n", $lines);
        }

        if (!empty($dueSoon)) {
            $lines = [];
            foreach ($dueSoon as $i => $it) {
                $dl = (int) $it['days_left'];
                $sisa = $dl === 0 ? 'HARI INI!' : "H-{$dl} ({$dl} hari lagi)";
                $lines[] = ($i + 1) . ". *{$it['vehicle_name']}* (`{$it['license_plate']}`)\n"
                    . "   📄 *{$it['tax_type']}* — Jatuh tempo: *{$it['due_date_id']}* (⏳ {$sisa})";
            }
            $parts[] = "🟡 *WAKTUNYA PERPANJANGAN (≤ {$withinDays} Hari — " . count($dueSoon) . "):*\n" . implode("\n", $lines);
        }

        $parts[] = "🔗 Segera proses & perbarui data pajak di E-Office: " . self::EOFFICE_URL
            . "\n_Pengingat otomatis dari E-Office PMI Provinsi Jawa Tengah._";

        return implode("\n\n", $parts);
    }

    public static function sendVehicleTaxAlert(bool $force = false): array
    {
        $cfg = self::getTaxAlertConfig();
        if (!$force && !$cfg['enabled']) {
            return ['success' => false, 'sent' => 0, 'message' => 'Pengingat pajak kendaraan otomatis sedang nonaktif.'];
        }
        $today = date('Y-m-d');
        if (!$force && $cfg['last_sent_date'] === $today) {
            return ['success' => true, 'sent' => 0, 'message' => 'Pengingat pajak kendaraan hari ini sudah terkirim.'];
        }
        if (!$force && date('H:i') < $cfg['send_time']) {
            return ['success' => true, 'sent' => 0, 'message' => "Menunggu jadwal pengingat pajak ({$cfg['send_time']} WIB)."];
        }

        $msg = self::composeVehicleTaxAlertMessage($cfg['days_before']);
        if ($msg === null) {
            if ($force) {
                return ['success' => true, 'sent' => 0, 'message' => "Semua pajak & KIR kendaraan masih aman (tidak ada yang jatuh tempo dalam {$cfg['days_before']} hari ke depan)."];
            }
            return ['success' => true, 'sent' => 0, 'message' => 'Tidak ada pajak kendaraan yang jatuh tempo.'];
        }

        $targets = self::resolveTargets($cfg);
        if (empty($targets)) {
            return ['success' => false, 'sent' => 0, 'message' => 'Belum ada grup atau nomor WA tujuan untuk Pengingat Pajak Kendaraan.'];
        }

        $waSettings = Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: [];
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
                'sender_name' => 'Pengingat Pajak Kendaraan',
                'incoming_text' => '[Pajak Kendaraan ' . $today . ']',
                'reply_text' => $msg,
                'model_used' => 'E-Office Vehicle Tax Alert',
                'status' => $res['success'] ? 'outbound_manual' : 'error',
                'reason' => $res['success'] ? 'Pengingat pajak kendaraan terkirim' : ($res['error'] ?? 'Gagal'),
            ]);
        }

        if ($sent > 0) {
            if (!$force) {
                self::upsertSetting('tax_alert_last_sent_date', $today);
            }
            AuditLogger::log('vehicle_tax_alert_sent', 'administration', 'eoffice_vehicle_tax', $today, "Pengingat perpanjangan pajak kendaraan dikirim ke {$sent} tujuan WA");
            return ['success' => true, 'sent' => $sent, 'message' => "Pengingat perpanjangan pajak & KIR kendaraan berhasil dikirim ke {$sent} tujuan WA!"];
        }
        return ['success' => false, 'sent' => 0, 'message' => 'Gagal mengirim pengingat pajak kendaraan: ' . implode('; ', $errors)];
    }

    private static function normalizePlateKey(string $plate): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $plate));
    }

    /**
     * Extract non-OK findings from daily_inspections.checklist_json if any.
     */
    private static function extractInspectionIssues(?string $json): array
    {
        if (!$json) {
            return [];
        }
        $dec = json_decode($json, true);
        if (!is_array($dec)) {
            return [];
        }
        $issues = [];
        foreach ($dec as $group => $items) {
            if (!is_array($items)) {
                continue;
            }
            foreach ($items as $k => $v) {
                $val = strtoupper(trim((string) $v));
                if ($val !== '' && !in_array($val, ['OK', 'BAIK', 'NORMAL', 'GOOD', 'YA', 'YES'], true)) {
                    $issues[] = ucwords(str_replace('_', ' ', (string) $k)) . ': ' . trim((string) $v);
                }
            }
        }
        return $issues;
    }

    /**
     * Fetch Today's Vehicle Daily Inspection (P2H) & Service summary + list of vehicles NOT YET inspected today.
     */
    public static function getTodayInspectionSummary(): array
    {
        $ePdo = self::connectEoffice();
        if (!$ePdo) {
            return ['connected' => false, 'inspected' => [], 'serviced' => [], 'not_inspected' => [], 'recent_services' => [], 'total_vehicles' => 0];
        }

        try {
            $tables = array_flip($ePdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN));
            $vehicles = isset($tables['vehicles'])
                ? ($ePdo->query('SELECT id, name, license_plate, vehicle_category, location, status FROM vehicles WHERE is_active = 1 OR is_active IS NULL ORDER BY name ASC')->fetchAll() ?: [])
                : [];

            $inspected = [];
            $inspectedPlates = [];
            $inspectedNames = [];
            if (isset($tables['daily_inspections'])) {
                $iRows = $ePdo->query(
                    'SELECT id, vehicle_id, vehicle_name, license_plate, inspector_name, inspection_date, inspection_time, odometer_km, overall_condition, checklist_json, notes
                     FROM daily_inspections
                     WHERE inspection_date = CURDATE()
                     ORDER BY id DESC LIMIT 100'
                )->fetchAll() ?: [];
                foreach ($iRows as $ir) {
                    $pk = self::normalizePlateKey((string) ($ir['license_plate'] ?? ''));
                    $nk = mb_strtolower(trim((string) ($ir['vehicle_name'] ?? '')));
                    if ($pk !== '') {
                        $inspectedPlates[$pk] = true;
                    }
                    if ($nk !== '') {
                        $inspectedNames[$nk] = true;
                    }
                    $ir['issues'] = self::extractInspectionIssues((string) ($ir['checklist_json'] ?? ''));
                    $inspected[] = $ir;
                }
            }

            $serviced = [];
            $recentServices = [];
            if (isset($tables['service_logs'])) {
                $serviced = $ePdo->query(
                    'SELECT id, vehicle_id, vehicle_name, license_plate, driver_name, service_date, next_service_date, odometer_km, next_service_km, service_type, workshop_name, total_cost, description, status
                     FROM service_logs
                     WHERE service_date = CURDATE()
                     ORDER BY id DESC LIMIT 50'
                )->fetchAll() ?: [];
                foreach ($serviced as $sr) {
                    $pk = self::normalizePlateKey((string) ($sr['license_plate'] ?? ''));
                    $nk = mb_strtolower(trim((string) ($sr['vehicle_name'] ?? '')));
                    if ($pk !== '') {
                        $inspectedPlates[$pk] = true;
                    }
                    if ($nk !== '') {
                        $inspectedNames[$nk] = true;
                    }
                }
                $recentServices = $ePdo->query(
                    'SELECT id, vehicle_name, license_plate, driver_name, service_date, next_service_date, odometer_km, service_type, workshop_name, total_cost, description, status
                     FROM service_logs
                     ORDER BY service_date DESC, id DESC LIMIT 15'
                )->fetchAll() ?: [];
            }

            $notInspected = [];
            foreach ($vehicles as $v) {
                $pk = self::normalizePlateKey((string) ($v['license_plate'] ?? ''));
                $nk = mb_strtolower(trim((string) ($v['name'] ?? '')));
                if (($pk !== '' && isset($inspectedPlates[$pk])) || ($nk !== '' && isset($inspectedNames[$nk]))) {
                    continue;
                }
                $notInspected[] = $v;
            }

            return [
                'connected' => true,
                'inspected' => $inspected,
                'serviced' => $serviced,
                'not_inspected' => $notInspected,
                'recent_services' => $recentServices,
                'total_vehicles' => count($vehicles),
            ];
        } catch (\Throwable) {
            return ['connected' => true, 'inspected' => [], 'serviced' => [], 'not_inspected' => [], 'recent_services' => [], 'total_vehicles' => 0];
        }
    }

    /**
     * Poll new daily_inspections & service_logs from E-Office and send real-time WA alerts when enabled.
     */
    public static function pollInspectionAndService(bool $sendAlerts = true): array
    {
        self::ensureTableExists();
        $ePdo = self::connectEoffice();
        if (!$ePdo) {
            return ['success' => false, 'message' => 'Database E-Office belum terhubung.', 'new_count' => 0, 'alerts_sent' => 0];
        }

        $tables = array_flip($ePdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN));
        $cfg = self::getInspectionAlertConfig();
        $waSettings = Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: [];
        $isFirstSeed = ((int) Database::fetchColumn('SELECT COUNT(*) FROM eoffice_maintenance_alerts')) === 0;

        $items = [];

        if (isset($tables['daily_inspections'])) {
            try {
                $iRows = $ePdo->query(
                    'SELECT id, vehicle_name, license_plate, inspector_name, inspection_date, inspection_time, odometer_km, overall_condition, checklist_json, notes
                     FROM daily_inspections ORDER BY id DESC LIMIT 25'
                )->fetchAll() ?: [];
                foreach ($iRows as $ir) {
                    $issues = self::extractInspectionIssues((string) ($ir['checklist_json'] ?? ''));
                    $noteStr = trim((string) ($ir['notes'] ?? ''));
                    if (!empty($issues)) {
                        $noteStr = 'Temuan: ' . implode(', ', $issues) . ($noteStr !== '' ? ' | ' . $noteStr : '');
                    }
                    $items[] = [
                        'log_type' => 'inspection',
                        'external_id' => (int) $ir['id'],
                        'vehicle_name' => trim((string) ($ir['vehicle_name'] ?: 'Kendaraan PMI')),
                        'license_plate' => trim((string) ($ir['license_plate'] ?? '')),
                        'actor_name' => trim((string) ($ir['inspector_name'] ?: 'Petugas')),
                        'log_date' => trim((string) ($ir['inspection_date'] ?? '')),
                        'log_time' => substr(trim((string) ($ir['inspection_time'] ?? '')), 0, 5),
                        'odometer_km' => (int) ($ir['odometer_km'] ?? 0),
                        'condition_or_type' => trim((string) ($ir['overall_condition'] ?: 'good')),
                        'workshop_name' => null,
                        'total_cost' => 0.0,
                        'notes' => $noteStr ?: null,
                    ];
                }
            } catch (\Throwable) {
            }
        }

        if (isset($tables['service_logs'])) {
            try {
                $sRows = $ePdo->query(
                    'SELECT id, vehicle_name, license_plate, driver_name, service_date, next_service_date, odometer_km, service_type, workshop_name, total_cost, description
                     FROM service_logs ORDER BY id DESC LIMIT 20'
                )->fetchAll() ?: [];
                foreach ($sRows as $sr) {
                    $noteParts = [];
                    if (!empty($sr['description'])) {
                        $noteParts[] = trim((string) $sr['description']);
                    }
                    if (!empty($sr['next_service_date'])) {
                        $noteParts[] = 'Servis berikutnya: ' . format_date_id((string) $sr['next_service_date']);
                    }
                    $items[] = [
                        'log_type' => 'service',
                        'external_id' => (int) $sr['id'],
                        'vehicle_name' => trim((string) ($sr['vehicle_name'] ?: 'Kendaraan PMI')),
                        'license_plate' => trim((string) ($sr['license_plate'] ?? '')),
                        'actor_name' => trim((string) ($sr['driver_name'] ?: 'Petugas')),
                        'log_date' => trim((string) ($sr['service_date'] ?? '')),
                        'log_time' => null,
                        'odometer_km' => (int) ($sr['odometer_km'] ?? 0),
                        'condition_or_type' => trim((string) ($sr['service_type'] ?: 'Perawatan / Servis')),
                        'workshop_name' => trim((string) ($sr['workshop_name'] ?? '')) ?: null,
                        'total_cost' => (float) ($sr['total_cost'] ?? 0),
                        'notes' => implode(' | ', $noteParts) ?: null,
                    ];
                }
            } catch (\Throwable) {
            }
        }

        $newCount = 0;
        $alertsSent = 0;

        foreach ($items as $it) {
            $existing = Database::fetch(
                'SELECT * FROM eoffice_maintenance_alerts WHERE log_type = ? AND external_id = ? LIMIT 1',
                [$it['log_type'], $it['external_id']]
            );
            if ($existing) {
                if ($sendAlerts && $cfg['enabled'] && empty($existing['alert_sent'])) {
                    $createdTs = strtotime((string) ($existing['created_at'] ?? '')) ?: 0;
                    if ($createdTs === 0 || (time() - $createdTs) <= 86400) {
                        $bRes = self::broadcastMaintenanceAlert($existing, $cfg, $waSettings);
                        if ($bRes['sent'] > 0) {
                            $alertsSent++;
                        }
                    }
                }
                continue;
            }

            $id = Database::insert('eoffice_maintenance_alerts', [
                'log_type' => $it['log_type'],
                'external_id' => $it['external_id'],
                'vehicle_name' => mb_substr($it['vehicle_name'], 0, 180),
                'license_plate' => mb_substr($it['license_plate'], 0, 40) ?: null,
                'actor_name' => mb_substr($it['actor_name'], 0, 150) ?: null,
                'log_date' => mb_substr($it['log_date'], 0, 32) ?: null,
                'log_time' => $it['log_time'] ? mb_substr($it['log_time'], 0, 32) : null,
                'odometer_km' => $it['odometer_km'] > 0 ? $it['odometer_km'] : null,
                'condition_or_type' => mb_substr($it['condition_or_type'], 0, 120) ?: null,
                'workshop_name' => $it['workshop_name'] ? mb_substr($it['workshop_name'], 0, 180) : null,
                'total_cost' => $it['total_cost'],
                'notes' => $it['notes'],
                'alert_sent' => $isFirstSeed ? 1 : 0,
            ]);
            $newCount++;

            if ($sendAlerts && $cfg['enabled'] && !$isFirstSeed) {
                $rec = Database::fetch('SELECT * FROM eoffice_maintenance_alerts WHERE id = ?', [$id]);
                if ($rec) {
                    $bRes = self::broadcastMaintenanceAlert($rec, $cfg, $waSettings);
                    if ($bRes['sent'] > 0) {
                        $alertsSent++;
                    }
                }
            }
        }

        return ['success' => true, 'new_count' => $newCount, 'alerts_sent' => $alertsSent];
    }

    public static function broadcastMaintenanceAlert(array $rec, ?array $cfg = null, ?array $waSettings = null): array
    {
        $cfg = $cfg ?? self::getInspectionAlertConfig();
        $waSettings = $waSettings ?? (Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: []);
        $targets = self::resolveTargets($cfg);
        if (empty($targets)) {
            return ['sent' => 0, 'errors' => ['Belum ada grup atau nomor WA tujuan untuk Notif Inspeksi & Perawatan.']];
        }

        $isInsp = ($rec['log_type'] ?? 'inspection') === 'inspection';
        $plate = !empty($rec['license_plate']) ? " (`{$rec['license_plate']}`)" : '';
        $tglStr = !empty($rec['log_date']) ? format_date_id((string) $rec['log_date']) : format_date_id(date('Y-m-d'));
        $kmStr = !empty($rec['odometer_km']) ? number_format((int) $rec['odometer_km'], 0, ',', '.') . ' km' : '-';

        if ($isInsp) {
            $condRaw = strtolower((string) ($rec['condition_or_type'] ?? 'good'));
            $condLabel = match ($condRaw) {
                'good', 'baik' => '✅ BAIK / SIAP OPERASIONAL',
                'fair', 'cukup', 'warning' => '⚠️ PERLU PERHATIAN',
                'poor', 'rusak', 'bad' => '🔴 RUSAK / PERLU PERBAIKAN',
                default => strtoupper($condRaw),
            };
            $msg = "🔧 *INSPEKSI HARIAN (P2H) KENDARAAN — PMI JATENG*\n\n"
                . "• *Kendaraan:* *{$rec['vehicle_name']}*{$plate}\n"
                . "• *Petugas Inspeksi:* {$rec['actor_name']}\n"
                . "• *Waktu:* {$tglStr}" . (!empty($rec['log_time']) ? " ({$rec['log_time']} WIB)" : '') . "\n"
                . "• *Odometer:* {$kmStr}\n"
                . "• *Kondisi:* *{$condLabel}*\n"
                . (!empty($rec['notes']) ? "• *Catatan / Temuan:* {$rec['notes']}\n" : '')
                . "• *Detail E-Office:* " . self::EOFFICE_URL;
        } else {
            $costStr = ((float) ($rec['total_cost'] ?? 0)) > 0 ? 'Rp ' . number_format((float) $rec['total_cost'], 0, ',', '.') : '-';
            $msg = "🛠️ *PERAWATAN / SERVIS KENDARAAN — PMI JATENG*\n\n"
                . "• *Kendaraan:* *{$rec['vehicle_name']}*{$plate}\n"
                . "• *Driver / Penanggung Jawab:* {$rec['actor_name']}\n"
                . "• *Jenis Perawatan:* *{$rec['condition_or_type']}*\n"
                . (!empty($rec['workshop_name']) ? "• *Bengkel:* {$rec['workshop_name']}\n" : '')
                . "• *Tanggal:* {$tglStr} | *Odometer:* {$kmStr}\n"
                . "• *Biaya:* *{$costStr}*\n"
                . (!empty($rec['notes']) ? "• *Keterangan:* {$rec['notes']}\n" : '')
                . "• *Detail E-Office:* " . self::EOFFICE_URL;
        }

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
                'sender_name' => $isInsp ? 'Notif Inspeksi Harian Kendaraan' : 'Notif Perawatan Kendaraan',
                'incoming_text' => '[' . ($isInsp ? 'Inspeksi' : 'Servis') . ' #' . $rec['external_id'] . ']',
                'reply_text' => $msg,
                'model_used' => 'E-Office Maintenance Alert',
                'status' => $res['success'] ? 'outbound_manual' : 'error',
                'reason' => $res['success'] ? 'Notif inspeksi/perawatan terkirim' : ($res['error'] ?? 'Gagal'),
            ]);
        }

        if ($sent > 0) {
            Database::update('eoffice_maintenance_alerts', ['alert_sent' => 1, 'sent_at' => date('Y-m-d H:i:s')], 'id = ?', [(int) $rec['id']]);
            AuditLogger::log('maintenance_alert_sent', 'administration', 'eoffice_maintenance_alert', (string) $rec['id'], "Notifikasi {$rec['log_type']} {$rec['vehicle_name']} dikirim ke {$sent} tujuan WA");
        }
        return ['sent' => $sent, 'errors' => $errors];
    }

    public static function composeInspectionRecapMessage(): string
    {
        $todayId = format_date_id(date('Y-m-d'));
        $jamNow = date('H:i');
        $sum = self::getTodayInspectionSummary();
        if (!$sum['connected']) {
            return "🔧 *REKAP INSPEKSI HARIAN & PERAWATAN KENDARAAN*\n📅 _{$todayId}_\n\nDatabase E-Office belum terhubung.";
        }

        $insp = $sum['inspected'] ?? [];
        $serv = $sum['serviced'] ?? [];
        $notInsp = $sum['not_inspected'] ?? [];

        $out = "🔧 *REKAP INSPEKSI HARIAN (P2H) & PERAWATAN KENDARAAN — PMI JATENG*\n"
            . "📅 _{$todayId} • Pukul {$jamNow} WIB_\n"
            . "✅ Sudah Inspeksi: *" . count($insp) . "* | 🛠️ Dirawat/Servis: *" . count($serv) . "* | ⚠️ Belum Inspeksi: *" . count($notInsp) . "*\n\n";

        if (!empty($insp)) {
            $lines = [];
            foreach ($insp as $i => $r) {
                $jam = substr((string) ($r['inspection_time'] ?? '-'), 0, 5);
                $cond = strtolower((string) ($r['overall_condition'] ?? 'good')) === 'good' ? '✅ Baik' : '⚠️ ' . strtoupper((string) $r['overall_condition']);
                $iss = !empty($r['issues']) ? ' — Temuan: ' . implode(', ', $r['issues']) : '';
                $lines[] = ($i + 1) . ". *{$r['vehicle_name']}* (`{$r['license_plate']}`) — {$cond}\n   👤 {$r['inspector_name']} | 🕒 {$jam} WIB{$iss}";
            }
            $out .= "*✅ Kendaraan Sudah Diinspeksi Hari Ini:*\n" . implode("\n", $lines);
        } else {
            $out .= "_Belum ada kendaraan yang dilakukan inspeksi harian (P2H) hari ini._";
        }

        if (!empty($serv)) {
            $sLines = [];
            foreach ($serv as $i => $s) {
                $sLines[] = ($i + 1) . ". *{$s['vehicle_name']}* (`{$s['license_plate']}`) — {$s['service_type']}" . (!empty($s['workshop_name']) ? " @ {$s['workshop_name']}" : '');
            }
            $out .= "\n\n*🛠️ Kendaraan Dirawat / Servis Hari Ini:*\n" . implode("\n", $sLines);
        }

        if (!empty($notInsp)) {
            $nLines = [];
            foreach ($notInsp as $i => $n) {
                $nLines[] = ($i + 1) . ". *{$n['name']}* (`" . ($n['license_plate'] ?: '-') . "`)" . (!empty($n['location']) ? " — {$n['location']}" : '');
            }
            $out .= "\n\n*⚠️ Kendaraan BELUM Diinspeksi Hari Ini (" . count($notInsp) . " unit):*\n" . implode("\n", $nLines);
        } else {
            $out .= "\n\n🎉 *Seluruh kendaraan aktif sudah diinspeksi hari ini!*";
        }

        return $out . "\n\n🔗 Lihat detail di E-Office: " . self::EOFFICE_URL;
    }

    public static function sendInspectionRecap(bool $force = false): array
    {
        $cfg = self::getInspectionAlertConfig();
        if (!$force && !$cfg['recap_enabled']) {
            return ['success' => false, 'sent' => 0, 'message' => 'Rekap inspeksi harian otomatis sedang nonaktif.'];
        }
        $today = date('Y-m-d');
        if (!$force) {
            if ($cfg['weekdays_only'] && (int) date('N') > 5) {
                return ['success' => true, 'sent' => 0, 'message' => 'Akhir pekan (rekap inspeksi diatur Senin–Jumat).'];
            }
            if ($cfg['last_sent_date'] === $today) {
                return ['success' => true, 'sent' => 0, 'message' => 'Rekap inspeksi hari ini sudah terkirim.'];
            }
            if (date('H:i') < $cfg['recap_time']) {
                return ['success' => true, 'sent' => 0, 'message' => "Menunggu jadwal rekap inspeksi ({$cfg['recap_time']} WIB)."];
            }
        }

        $targets = self::resolveTargets($cfg);
        if (empty($targets)) {
            return ['success' => false, 'sent' => 0, 'message' => 'Belum ada grup atau nomor WA tujuan untuk Rekap Inspeksi & Perawatan Kendaraan.'];
        }

        $msg = self::composeInspectionRecapMessage();
        $waSettings = Database::fetch('SELECT * FROM wa_bot_settings WHERE id = 1') ?: [];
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
                'sender_name' => 'Rekap Inspeksi Kendaraan',
                'incoming_text' => '[Rekap Inspeksi ' . $today . ']',
                'reply_text' => $msg,
                'model_used' => 'E-Office Inspection Recap',
                'status' => $res['success'] ? 'outbound_manual' : 'error',
                'reason' => $res['success'] ? 'Rekap inspeksi terkirim' : ($res['error'] ?? 'Gagal'),
            ]);
        }

        if ($sent > 0) {
            if (!$force) {
                self::upsertSetting('inspection_recap_last_sent_date', $today);
            }
            AuditLogger::log('inspection_recap_sent', 'administration', 'eoffice_inspection_recap', $today, "Rekap inspeksi harian kendaraan dikirim ke {$sent} tujuan WA");
            return ['success' => true, 'sent' => $sent, 'message' => "Rekap inspeksi harian & perawatan kendaraan berhasil dikirim ke {$sent} tujuan WA!"];
        }
        return ['success' => false, 'sent' => 0, 'message' => 'Gagal mengirim rekap inspeksi: ' . implode('; ', $errors)];
    }

    public static function isLettersOrVehicleQuery(string $text): bool
    {
        return (bool) preg_match(
            '/\b(surat\s+masuk|surat\s+keluar|surat\s+hari\s+ini|rekap\s+surat|penggunaan\s+kendaraan|kendaraan\s+(yang\s+)?(dipakai|digunakan|dirawat)|data\s+kendaraan|rekap\s+kendaraan|laporan\s+kendaraan|logbook\s+kendaraan|peminjaman\s+kendaraan|kendaraan\s+hari\s+ini|mobil\s+(dinas|dipakai|digunakan)|pajak\s+kendaraan|cek\s+pajak|perpanjangan\s+pajak|stnk|uji\s+kir|inspeksi(\s+harian|\s+kendaraan)?|p2h|belum\s+inspeksi|perawatan\s+kendaraan|servis\s+kendaraan|pengadaan|kasbon|approval|perlu\s+approv|pengajuan\s+(cuti|ijin|izin|dl|dinas)|presensi|absensi|absen\s+hari\s+ini|yang\s+hadir\s+hari\s+ini|tidak\s+hadir|belum\s+hadir|kehadiran|dinas\s+luar|perjalanan\s+dinas|sppd|surat\s+tugas|yang\s+dl|data\s+dl|jadwal\s+dl|daftar\s+dl|dl\s+hari\s+ini|daftar\s+(yang\s+)?(cuti|izin|ijin|sakit|dinas\s+luar|dl)|data\s+(cuti|izin|ijin|sakit)|(yang|siapa\s+yang)\s+(cuti|izin|ijin|sakit|dinas\s+luar)|(cuti|izin|ijin|sakit)\s+hari\s+ini|jadwal\s+(cuti|dinas\s+luar)|info\s+(cuti|dinas\s+luar))\b/iu',
            $text
        );
    }

    public static function answerWhatsAppQuery(string $query, ?array $senderEmployee = null, ?array $mentionedEmployee = null): ?string
    {
        $hasMentionAttendance = $mentionedEmployee !== null && (bool) preg_match('/\b(presensi|absen|absensi|hadir|masuk|pulang|cuti|izin|ijin|sakit|dinas\s+luar|\bdl\b)\b/iu', $query);
        if (!self::isLettersOrVehicleQuery($query) && !$hasMentionAttendance) {
            return null;
        }
        $low = mb_strtolower($query);

        // A000. Inspeksi Harian (P2H) & Perawatan / Servis Kendaraan
        if (preg_match('/\b(inspeksi|p2h|belum\s+inspeksi|perawatan\s+kendaraan|servis\s+kendaraan|kendaraan\s+(yang\s+)?dirawat)\b/i', $low)) {
            return self::composeInspectionRecapMessage();
        }

        // A00. Cek Pajak & KIR Kendaraan
        if (preg_match('/\b(pajak\s+kendaraan|cek\s+pajak|perpanjangan\s+pajak|stnk|uji\s+kir)\b/i', $low)) {
            $cfgTax = self::getTaxAlertConfig();
            $msgTax = self::composeVehicleTaxAlertMessage($cfgTax['days_before']);
            if ($msgTax !== null) {
                return $msgTax;
            }
            return "✅ *Status Pajak & KIR Kendaraan — PMI Jateng*\n\nSeluruh kendaraan aktif dalam kondisi aman (tidak ada pajak atau KIR yang jatuh tempo dalam {$cfgTax['days_before']} hari ke depan).\n🔗 " . self::EOFFICE_URL;
        }

        // A0. Pengajuan Perlu Approval (Cuti, Ijin, Perjalanan Dinas, Pengadaan, Kasbon)
        if (preg_match('/\b(approval|perlu\s+approv|pengajuan\s+(cuti|ijin|izin))\b/i', $low)) {
            self::pollApprovalRequests(false);
            $rows = Database::fetchAll('SELECT * FROM eoffice_approval_alerts WHERE needs_approval = 1 ORDER BY id DESC LIMIT 15');
            if (empty($rows)) {
                return "✅ *Pengajuan Perlu Approval — E-Office PMI Jateng*\n\nSaat ini *tidak ada* pengajuan (Cuti, Ijin, Perjalanan Dinas, Pengadaan, Kasbon) yang menunggu approval.\n🔗 " . self::EOFFICE_URL;
            }
            $typeLabel = [
                'cuti' => '🏖️ Cuti',
                'ijin' => '📝 Ijin',
                'perjalanan_dinas' => '🧳 Perjalanan Dinas',
                'pengadaan' => '🛒 Pengadaan',
                'kasbon' => '💰 Kasbon',
            ];
            $lines = [];
            foreach ($rows as $i => $r) {
                $tl = $typeLabel[$r['req_type']] ?? strtoupper((string) $r['req_type']);
                $amtStr = (float) ($r['amount'] ?? 0) > 0 ? ' | 💵 Rp ' . number_format((float) $r['amount'], 0, ',', '.') : '';
                $lines[] = ($i + 1) . ". [{$tl}] *{$r['title']}* ({$r['ref_number']})\n"
                    . "   👤 {$r['requester_name']} | 📅 {$r['date_range']}{$amtStr}\n"
                    . "   ⏳ *{$r['approval_stage']}*";
            }
            return "⏳ *Pengajuan Menunggu Approval — E-Office (" . count($rows) . " item)*\n\n" . implode("\n\n", $lines) . "\n\n🔗 Proses Approval: " . self::EOFFICE_URL;
        }

        // A. Presensi / Absensi Hari Ini, Data Dinas Luar (DL), & Daftar Cuti / Izin / Sakit
        if (preg_match('/presensi|absensi|absen|kehadiran|yang\s+hadir|tidak\s+hadir|belum\s+hadir|dinas\s+luar|perjalanan\s+dinas|sppd|surat\s+tugas|\bdl\b|cuti|izin|ijin|sakit/i', $low)) {
            $askSelf = (bool) preg_match('/\b(saya|aku|gue|pribadi)\b/i', $low);
            $askAbsentOnly = (bool) preg_match('/\b(tidak\s+presensi|belum\s+presensi|tidak\s+absen|belum\s+absen|tidak\s+hadir|belum\s+hadir|bolos|alpha)\b/i', $low);
            $hasPresensiWord = (bool) preg_match('/presensi|absensi|absen/i', $low);
            $askDlOnly = (bool) preg_match('/\b(dinas\s+luar|perjalanan\s+dinas|sppd|surat\s+tugas|yang\s+dl|data\s+dl|jadwal\s+dl|daftar\s+dl|dl\s+hari\s+ini)\b/i', $low)
                && !$hasPresensiWord;
            $askLeaveOnly = (bool) preg_match('/\b(cuti|izin|ijin|sakit)\b/i', $low)
                && !$hasPresensiWord
                && !preg_match('/\bpengajuan\s+(cuti|ijin|izin)\b/i', $low);
            $filterName = ($askSelf && !empty($senderEmployee['name'])) ? (string) $senderEmployee['name'] : null;
            if ($mentionedEmployee !== null && !$askSelf && !empty($mentionedEmployee['name'])) {
                $filterName = (string) $mentionedEmployee['name'];
            }
            $tgl = format_date_id(date('Y-m-d'));

            // 1. Khusus Daftar Cuti / Izin / Sakit dan/atau Daftar Dinas Luar (DL)
            if (($askDlOnly || $askLeaveOnly) && !$askSelf && $mentionedEmployee === null) {
                $combinedParts = [];

                if ($askLeaveOnly) {
                    $leaves = self::getLeaves('all', 30);
                    if (!$leaves['connected']) {
                        return 'Maaf, koneksi ke database E-Office belum dikonfigurasi.';
                    }
                    $onlyCuti = (bool) preg_match('/\bcuti\b/i', $low) && !preg_match('/\b(izin|ijin|sakit)\b/i', $low);
                    $onlyIzin = (bool) preg_match('/\b(izin|ijin)\b/i', $low) && !preg_match('/\b(cuti|sakit)\b/i', $low);
                    $onlySakit = (bool) preg_match('/\bsakit\b/i', $low) && !preg_match('/\b(cuti|izin|ijin)\b/i', $low);

                    $filterLeaves = static function (array $items) use ($onlyCuti, $onlyIzin, $onlySakit): array {
                        if (!$onlyCuti && !$onlyIzin && !$onlySakit) {
                            return $items;
                        }
                        return array_values(array_filter($items, static function (array $it) use ($onlyCuti, $onlyIzin, $onlySakit): bool {
                            $cat = $it['category'] ?? 'other';
                            if ($onlyCuti) {
                                return $cat === 'cuti';
                            }
                            if ($onlyIzin) {
                                return $cat === 'izin';
                            }
                            return $cat === 'sakit';
                        }));
                    };

                    $todayLeaves = $filterLeaves($leaves['today'] ?? []);
                    $upcomingLeaves = $filterLeaves($leaves['upcoming'] ?? []);
                    $recentLeaves = $filterLeaves($leaves['recent'] ?? []);

                    $titleLabel = $onlyCuti ? 'Cuti' : ($onlyIzin ? 'Izin' : ($onlySakit ? 'Sakit' : 'Cuti, Izin & Sakit'));
                    $fmtLeave = static function (array $l, int $idx): string {
                        $tglRange = ($l['start_date'] === $l['end_date'] || empty($l['end_date']))
                            ? format_date_id($l['start_date'])
                            : format_date_id($l['start_date']) . ' s/d ' . format_date_id($l['end_date']);
                        $rsn = $l['reason'] !== '' ? "\n   📝 *Keterangan:* {$l['reason']}" : '';
                        return ($idx + 1) . ". *{$l['emp_name']}* — {$l['label']}\n"
                            . "   📅 *Tanggal:* {$tglRange} | Status: *" . strtoupper($l['status']) . "*{$rsn}";
                    };

                    if (!empty($todayLeaves)) {
                        $lLines = array_map($fmtLeave, $todayLeaves, array_keys($todayLeaves));
                        $combinedParts[] = "🏖️ *Daftar {$titleLabel} Hari Ini ({$tgl} — " . count($todayLeaves) . " orang):*\n\n" . implode("\n\n", $lLines);
                    } else {
                        $combinedParts[] = "🏖️ *Daftar {$titleLabel} Hari Ini ({$tgl}):*\nTidak ada pegawai yang tercatat {$titleLabel} hari ini.";
                    }

                    if (!empty($upcomingLeaves)) {
                        $upSlice = array_slice($upcomingLeaves, 0, 8);
                        $upLines = array_map($fmtLeave, $upSlice, array_keys($upSlice));
                        $combinedParts[] = "🗓️ *Jadwal {$titleLabel} Akan Datang (" . count($upcomingLeaves) . " orang):*\n\n" . implode("\n\n", $upLines);
                    } elseif (empty($todayLeaves) && !empty($recentLeaves)) {
                        $recSlice = array_slice($recentLeaves, 0, 5);
                        $recLines = array_map($fmtLeave, $recSlice, array_keys($recSlice));
                        $combinedParts[] = "🕘 *Riwayat {$titleLabel} Terbaru (14 Hari Terakhir):*\n\n" . implode("\n\n", $recLines);
                    }
                }

                if ($askDlOnly) {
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

                    if (!empty($todayTrips)) {
                        $lines = array_map($fmtTrip, $todayTrips, array_keys($todayTrips));
                        $combinedParts[] = "🧳 *Dinas Luar (DL) Sedang Berlangsung Hari Ini ({$tgl} — " . count($todayTrips) . " kegiatan):*\n\n" . implode("\n\n", $lines);
                    } else {
                        $combinedParts[] = "🧳 *Dinas Luar (DL) Hari Ini ({$tgl}):*\nTidak ada jadwal Dinas Luar yang berlangsung hari ini.";
                    }

                    if (!empty($upcomingTrips)) {
                        $upSlice = array_slice($upcomingTrips, 0, 8);
                        $upLines = array_map($fmtTrip, $upSlice, array_keys($upSlice));
                        $combinedParts[] = "🗓️ *Dinas Luar Akan Datang (" . count($upcomingTrips) . " kegiatan):*\n\n" . implode("\n\n", $upLines);
                    } elseif (empty($todayTrips) && !empty($recentTrips)) {
                        $recSlice = array_slice($recentTrips, 0, 5);
                        $recLines = array_map($fmtTrip, $recSlice, array_keys($recSlice));
                        $combinedParts[] = "🕘 *Dinas Luar Terbaru (14 Hari Terakhir):*\n\n" . implode("\n\n", $recLines);
                    }
                }

                return implode("\n\n", $combinedParts) . "\n\n🔗 Lihat detail di E-Office: " . self::EOFFICE_URL;
            }

            $att = self::getTodayAttendance($filterName);
            if (!$att['connected']) {
                return 'Maaf, koneksi ke database E-Office belum dikonfigurasi.';
            }
            $rows = $att['rows'] ?? [];
            $dlRows = $att['dl'] ?? [];
            $cutiRows = $att['cuti'] ?? [];
            $izinRows = $att['izin'] ?? [];
            $sakitRows = $att['sakit'] ?? [];
            $otherRows = $att['other'] ?? [];
            $leaveRows = $att['leaves'] ?? [];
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
            if ($askAbsentOnly && !$askSelf && $mentionedEmployee === null) {
                if (empty($absent)) {
                    return "✅ *Semua Pegawai Aktif Sudah Presensi / DL / Cuti / Izin Hari Ini ({$tgl})!*";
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

            // 3. Presensi pribadi ("presensi saya") atau pegawai yang di-mention ("@NamaOrang cuti tidak")
            if ($filterName !== null) {
                $selfRow = $rows[0] ?? ($dlRows[0] ?? ($leaveRows[0] ?? null));
                if (!$selfRow) {
                    if ($mentionedEmployee !== null && !$askSelf) {
                        return "🕒 *Status Presensi & Cuti — {$filterName} ({$tgl})*\n\nTidak tercatat cuti/izin/sakit/DL dan belum tercatat presensi masuk hari ini.\n🔗 " . self::EOFFICE_URL;
                    }
                    return "🕒 *Presensi Hari Ini — {$filterName} ({$tgl})*\n\nBelum tercatat presensi masuk hari ini.\n🔗 " . self::EOFFICE_URL;
                }
                if (!empty($selfRow['category'])) {
                    $periode = !empty($selfRow['start_date'])
                        ? format_date_id((string) $selfRow['start_date']) . (!empty($selfRow['end_date']) && $selfRow['end_date'] !== $selfRow['start_date'] ? ' s/d ' . format_date_id((string) $selfRow['end_date']) : '')
                        : $tgl;
                    return "🕒 *Presensi Hari Ini — {$filterName} ({$tgl})*\n\n"
                        . "• *Status:* " . ($selfRow['label'] ?? $selfRow['status'] ?? '-') . "\n"
                        . "• *Tanggal:* {$periode}\n"
                        . (!empty($selfRow['reason']) ? "• *Keterangan:* {$selfRow['reason']}\n" : '')
                        . "\n🔗 Lihat detail di E-Office: " . self::EOFFICE_URL;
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

            // 4. Rekap Presensi Hari Ini (Hadir + DL + Cuti + Izin + Sakit + Lainnya + Tidak Presensi)
            $summaryParts = [
                "✅ Hadir: *" . count($rows) . "*",
                "🧳 DL: *" . count($dlRows) . "*",
                "🏖️ Cuti: *" . count($cutiRows) . "*",
                "📝 Izin: *" . count($izinRows) . "*",
                "🤒 Sakit: *" . count($sakitRows) . "*",
            ];
            if (!empty($otherRows)) {
                $summaryParts[] = "📌 Lainnya: *" . count($otherRows) . "*";
            }
            $summaryParts[] = "⚠️ Tidak Presensi: *" . count($absent) . "*";

            $out = "🕒 *Rekap Presensi Pegawai Hari Ini ({$tgl})*\n"
                . implode(' | ', $summaryParts) . "\n\n";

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

            $formatBotLeaveSection = static function (string $title, array $items): string {
                if (empty($items)) {
                    return '';
                }
                $lines = [];
                foreach ($items as $i => $item) {
                    $line = ($i + 1) . ". *{$item['emp_name']}*";
                    $lbl = trim((string) ($item['label'] ?? ''));
                    $rsn = trim((string) ($item['reason'] ?? ''));
                    if ($lbl !== '') {
                        $line .= " — {$lbl}";
                    }
                    if ($rsn !== '') {
                        $line .= " ({$rsn})";
                    }
                    $lines[] = $line;
                }
                return "\n\n{$title} (" . count($items) . " orang):\n" . implode("\n", $lines);
            };

            $out .= $formatBotLeaveSection('🏖️ *Cuti*', $cutiRows);
            $out .= $formatBotLeaveSection('📝 *Izin*', $izinRows);
            $out .= $formatBotLeaveSection('🤒 *Sakit*', $sakitRows);
            $out .= $formatBotLeaveSection('📌 *Keterangan Lainnya*', $otherRows);

            if (!empty($absent)) {
                $aNames = array_map(fn($a, $i) => ($i + 1) . ". {$a['name']}", array_slice($absent, 0, 15), array_keys(array_slice($absent, 0, 15)));
                $out .= "\n\n⚠️ *Belum / Tidak Presensi (" . count($absent) . " orang):*\n" . implode("\n", $aNames);
                if (count($absent) > 15) {
                    $out .= "\n_(Ketik *PMI tidak presensi* untuk melihat daftar lengkap)_";
                }
            }

            return $out . "\n\n🔗 Lihat detail di E-Office: " . self::EOFFICE_URL;
        }

        // B0. Pengajuan Pengadaan & Kasbon Terbaru
        if (preg_match('/\b(pengadaan|kasbon)\b/i', $low)) {
            self::pollFinanceRequests(false);
            $onlyPeng = str_contains($low, 'pengadaan') && !str_contains($low, 'kasbon');
            $onlyKas = str_contains($low, 'kasbon') && !str_contains($low, 'pengadaan');
            $where = $onlyPeng ? "WHERE req_type = 'pengadaan'" : ($onlyKas ? "WHERE req_type = 'kasbon'" : '');
            $rows = Database::fetchAll("SELECT * FROM eoffice_finance_alerts {$where} ORDER BY id DESC LIMIT 10");
            if (empty($rows)) {
                return "📋 *Pengajuan Pengadaan & Kasbon (E-Office)*\n\nBelum ada catatan pengajuan terbaru.\n🔗 " . self::EOFFICE_URL;
            }
            $lines = [];
            foreach ($rows as $i => $r) {
                $ico = $r['req_type'] === 'pengadaan' ? '🛒 Pengadaan' : '💰 Kasbon';
                $amt = 'Rp ' . number_format((float) $r['amount'], 0, ',', '.');
                $tglF = format_date_id((string) ($r['ref_date'] ?: date('Y-m-d')));
                $lines[] = ($i + 1) . ". [{$ico}] *{$r['title']}* ({$r['ref_number']})\n"
                    . "   👤 {$r['requester_name']} | 💵 *{$amt}*\n"
                    . "   📅 {$tglF} | Status: *" . strtoupper(str_replace('_', ' ', (string) $r['req_status'])) . "*";
            }
            return "📋 *Pengajuan Pengadaan & Kasbon Terbaru — E-Office*\n\n" . implode("\n\n", $lines) . "\n\n🔗 Lihat detail di E-Office: " . self::EOFFICE_URL;
        }

        // B. Penggunaan Kendaraan (Rekap Harian, Riwayat, atau Hanya Kendaraan yang Belum Kembali)
        if (preg_match('/kendaraan|mobil\s+(dinas|dipakai|digunakan)/i', $low)) {
            self::pollVehicleUsage(false);
            if (preg_match('/\b(rekap|laporan)\b/i', $low)) {
                return self::composeVehicleRecapMessage();
            }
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
                $lines = array_map(
                    fn($s, $i) => ($i + 1) . ". *{$s['subject']}*\n   No: {$s['letter_number']} | Tujuan: {$s['recipient']}"
                        . (!empty($s['delivery_method']) && $s['delivery_method'] !== '-' ? " | Via: {$s['delivery_method']}" : ''),
                    $data['outgoing'],
                    array_keys($data['outgoing'])
                );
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
