<?php
declare(strict_types=1);

namespace App\Core;

use Throwable;

final class AuditLogger
{
    public static function log(
        string $action,
        string $module,
        ?string $entityType = null,
        ?string $entityId = null,
        ?string $description = null,
        ?array $oldValues = null,
        ?array $newValues = null
    ): void {
        try {
            $user = Auth::user();
            Database::insert('audit_logs', [
                'user_id' => $user ? (int) $user['id'] : null,
                'user_name' => $user['name'] ?? 'System/Guest',
                'action' => $action,
                'module' => $module,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'description' => $description,
                'old_values' => $oldValues ? json_encode($oldValues, JSON_UNESCAPED_UNICODE) : null,
                'new_values' => $newValues ? json_encode($newValues, JSON_UNESCAPED_UNICODE) : null,
                'ip_address' => client_ip(),
                'user_agent' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            ]);
        } catch (Throwable $e) {
            self::system('error', 'audit', 'Failed writing audit log: ' . $e->getMessage());
        }
    }

    public static function system(string $level, string $channel, string $message, array $context = []): void
    {
        $logLine = sprintf(
            "[%s] [%s] [%s] %s %s\n",
            date('Y-m-d H:i:s'),
            strtoupper($level),
            $channel,
            $message,
            $context ? json_encode($context, JSON_UNESCAPED_UNICODE) : ''
        );
        $logDir = BASE_PATH . '/storage/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }
        @file_put_contents($logDir . '/app-' . date('Y-m-d') . '.log', $logLine, FILE_APPEND | LOCK_EX);

        try {
            Database::insert('system_logs', [
                'level' => in_array($level, ['debug', 'info', 'warning', 'error', 'critical'], true) ? $level : 'info',
                'channel' => substr($channel, 0, 64),
                'message' => $message,
                'context' => $context ? json_encode($context, JSON_UNESCAPED_UNICODE) : null,
            ]);
        } catch (Throwable) {
            // Silently fallback to file log if DB is unavailable
        }
    }
}
