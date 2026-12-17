<?php
declare(strict_types=1);

/**
 * Cron job: Salam Sapaan & Penyemangat Pagi Otomatis (Setiap jam 06:00 WIB)
 * Jadwal aaPanel Cron (Every Day at 06:00):
 *   php /www/wwwroot/virtualoffice.pmi-jateng.or.id/cron/morning_greeting.php
 */

require_once dirname(__DIR__) . '/app/Core/Bootstrap.php';

use App\Services\MorningGreetingService;

$res = MorningGreetingService::dispatch(false);
echo '[' . date('Y-m-d H:i:s') . '] ' . ($res['success'] ? 'OK: ' : 'INFO: ') . $res['message'] . PHP_EOL;
