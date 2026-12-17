<?php
declare(strict_types=1);

/**
 * Cron job: Pantau Penggunaan Kendaraan di E-Office (vehicle_loans) & kirim notifikasi WA otomatis
 * Jadwal aaPanel Cron (Every 2-5 minutes):
 *   php /www/wwwroot/virtualoffice.pmi-jateng.or.id/cron/sync_eoffice_vehicles.php
 */

require_once dirname(__DIR__) . '/app/Core/Bootstrap.php';

use App\Services\EofficeOpsService;

$res = EofficeOpsService::pollVehicleUsage(true);
echo '[' . date('Y-m-d H:i:s') . '] ' . ($res['success'] ? 'OK: ' : 'ERR: ') . $res['message'] . PHP_EOL;
