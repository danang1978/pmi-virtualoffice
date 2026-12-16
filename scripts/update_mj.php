<?php
declare(strict_types=1);

/**
 * Apply Layanan Mobil Jenazah migration (006) safely (idempotent)
 * Usage: php scripts/update_mj.php
 */

require_once dirname(__DIR__) . '/app/Core/Bootstrap.php';

use App\Core\Database;

$pdo = Database::connect();
$sql = file_get_contents(BASE_PATH . '/database/migrations/006_mj_requests.sql');
if ($sql !== false) {
    $pdo->exec($sql);
}

echo "[OK] Tabel Layanan Mobil Jenazah (mj_requests) siap digunakan.\n";
