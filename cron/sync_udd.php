<?php
declare(strict_types=1);

/**
 * Cron job: Sinkronisasi data UDD se-Jawa Tengah (Stok Darah, Mobile Unit, Alamat)
 * dari https://udd.pmi-jateng.or.id/
 *
 * Jadwal aaPanel (misal setiap 30 menit):
 *   php /www/wwwroot/virtualoffice.pmi-jateng.or.id/cron/sync_udd.php
 */

require_once dirname(__DIR__) . '/app/Core/Bootstrap.php';

use App\Services\UddSyncService;

$res = UddSyncService::syncFromPortal();
echo '[' . date('Y-m-d H:i:s') . '] ' . ($res['success'] ? 'OK: ' : 'ERR: ') . $res['message'] . PHP_EOL;
