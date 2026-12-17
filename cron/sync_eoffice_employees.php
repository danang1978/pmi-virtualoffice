<?php
declare(strict_types=1);

/**
 * Cron job: Sinkronisasi Pegawai, Pengurus, Dewan Kehormatan & Relawan dari E-Office PMI Jateng
 * Usage:
 *   php /www/wwwroot/virtualoffice.pmi-jateng.or.id/cron/sync_eoffice_employees.php
 */

require_once dirname(__DIR__) . '/app/Core/Bootstrap.php';

use App\Services\EofficeEmployeesSyncService;

$res = EofficeEmployeesSyncService::sync();
echo '[' . date('Y-m-d H:i:s') . '] ' . ($res['success'] ? 'OK: ' : 'ERR: ') . $res['message'] . PHP_EOL;
