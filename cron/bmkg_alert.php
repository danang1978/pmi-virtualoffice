<?php
declare(strict_types=1);

/**
 * Cron job: Real-time BMKG Earthquake Alert (cek setiap 1 menit di aaPanel)
 * Command aaPanel Cron (Every 1 minute):
 *   php /www/wwwroot/virtualoffice.pmi-jateng.or.id/cron/bmkg_alert.php
 */

require_once dirname(__DIR__) . '/app/Core/Bootstrap.php';

use App\Services\BmkgAlertService;

$res = BmkgAlertService::pollAndAlert(true);
echo '[' . date('Y-m-d H:i:s') . '] ' . ($res['success'] ? 'OK: ' : 'ERR: ') . $res['message'] . PHP_EOL;
