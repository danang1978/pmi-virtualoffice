<?php
declare(strict_types=1);

/**
 * Cron Job: Automatic Daily WhatsApp Birthday Greetings (Group + Japri)
 * Recommended Schedule in aaPanel Cron: Every day at 07:30 WIB
 * Command: php /www/wwwroot/virtualoffice.pmi-jateng.or.id/cron/birthday_greeting.php
 */

require_once dirname(__DIR__) . '/app/Core/Bootstrap.php';

use App\Controllers\EmployeesController;

$res = EmployeesController::dispatchBirthdayGreetings(false);
echo '[' . date('Y-m-d H:i:s') . '] ' . $res['message'] . "\n";
