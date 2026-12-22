<?php
declare(strict_types=1);

/**
 * Cron job: Broadcast Agenda Kegiatan Harian Otomatis ke Grup WA
 * Dijalankan setiap 5 menit; mengirim tepat 1x per hari begitu waktu WIB >= jam jadwal di Dashboard.
 */

require_once dirname(__DIR__) . '/app/Core/Bootstrap.php';

use App\Services\DailyAgendaBroadcastService;

$res = DailyAgendaBroadcastService::dispatch(false);
echo '[' . date('Y-m-d H:i:s') . '] ' . ($res['success'] ? 'OK: ' : 'SKIP/ERR: ') . $res['message'] . PHP_EOL;
