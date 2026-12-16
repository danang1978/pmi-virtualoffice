<?php
declare(strict_types=1);

/**
 * Cron job: Sinkronisasi Agenda Kegiatan dari E-Office PMI Jateng (sql_office_pmi_jateng_or_id)
 * Jadwal aaPanel (misal setiap 15 atau 30 menit):
 *   php /www/wwwroot/virtualoffice.pmi-jateng.or.id/cron/sync_eoffice_agenda.php
 */

require_once dirname(__DIR__) . '/app/Core/Bootstrap.php';

use App\Services\EofficeAgendaSyncService;

$res = EofficeAgendaSyncService::sync();
echo '[' . date('Y-m-d H:i:s') . '] ' . ($res['success'] ? 'OK: ' : 'ERR: ') . $res['message'] . PHP_EOL;
