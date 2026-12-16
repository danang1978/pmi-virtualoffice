<?php
declare(strict_types=1);

/**
 * Cron Job: Automatic Task Deadline Reminders (Run hourly via aaPanel Cron)
 * Command: php /www/wwwroot/pmi-humas-ai-office/cron/deadline_reminder.php
 */

require_once dirname(__DIR__) . '/app/Core/Bootstrap.php';

use App\Core\Database;
use App\Services\AutomationService;
use App\Services\NotificationService;

$tasks = Database::fetchAll(
    "SELECT id, title, due_date, assigned_lead_id FROM tasks
     WHERE deleted_at IS NULL
       AND status NOT IN ('completed','cancelled')
       AND due_date IS NOT NULL
       AND due_date BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 24 HOUR)"
);

foreach ($tasks as $t) {
    if (!empty($t['assigned_lead_id'])) {
        NotificationService::send(
            (int) $t['assigned_lead_id'],
            'task_deadline',
            'Pengingat Deadline Tugas (< 24 Jam)',
            "Tugas \"{$t['title']}\" jatuh tempo pada {$t['due_date']}.",
            '/tasks/' . $t['id'],
            true
        );
    }
    AutomationService::trigger('task.deadline_soon', [
        'task_id' => (int) $t['id'],
        'title' => $t['title'],
        'due_date' => $t['due_date'],
    ]);
}

echo "[" . date('Y-m-d H:i:s') . "] Processed " . count($tasks) . " upcoming deadlines.\n";
