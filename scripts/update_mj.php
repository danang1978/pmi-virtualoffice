<?php
declare(strict_types=1);

/**
 * Apply Layanan Mobil Jenazah migration (006) + new KTP & Posko Piket columns safely (idempotent)
 * Usage: php scripts/update_mj.php
 */

require_once dirname(__DIR__) . '/app/Core/Bootstrap.php';

use App\Core\Database;

$pdo = Database::connect();
$sql = file_get_contents(BASE_PATH . '/database/migrations/006_mj_requests.sql');
if ($sql !== false) {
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

echo "[OK] Tabel Layanan Mobil Jenazah (mj_requests + KTP + Posko Piket) siap digunakan.\n";
