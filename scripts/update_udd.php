<?php
declare(strict_types=1);

/**
 * Apply UDD PMI Jateng migration (005) and run initial sync from https://udd.pmi-jateng.or.id/
 * Usage: php scripts/update_udd.php
 */

require_once dirname(__DIR__) . '/app/Core/Bootstrap.php';

use App\Core\Database;
use App\Services\UddSyncService;

$pdo = Database::connect();
$sql = file_get_contents(BASE_PATH . '/database/migrations/005_udd_jateng.sql');
if ($sql !== false) {
    $pdo->exec($sql);
}

$res = UddSyncService::syncFromPortal();
if ($res['success']) {
    echo "[OK] Tabel UDD PMI Jateng siap. Sync berhasil: {$res['units_synced']} UDD, {$res['stocks_synced']} stok darah, {$res['mu_synced']} jadwal Mobile Unit.\n";
} else {
    echo "[WARN] Tabel UDD PMI Jateng siap, namun sync awal gagal: {$res['message']}\n";
}
