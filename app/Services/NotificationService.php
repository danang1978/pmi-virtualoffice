<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\AuditLogger;
use App\Core\Database;
use App\Core\Env;
use Throwable;

final class NotificationService
{
    public static function send(int $userId, string $type, string $title, string $message, ?string $linkUrl = null, bool $alsoTelegram = false): int
    {
        $notifId = Database::insert('notifications', [
            'user_id' => $userId,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'link_url' => $linkUrl,
            'is_read' => 0,
            'sent_telegram' => 0,
        ]);

        if ($alsoTelegram) {
            $user = Database::fetch('SELECT telegram_chat_id FROM users WHERE id = ?', [$userId]);
            $chatId = $user['telegram_chat_id'] ?? '';
            if ($chatId !== '') {
                $sent = self::sendTelegram("<b>[PMI HUMAS AI OFFICE]</b>\n<b>{$title}</b>\n{$message}", $chatId);
                if ($sent) {
                    Database::update('notifications', ['sent_telegram' => 1], 'id = ?', [$notifId]);
                }
            }
        }

        return $notifId;
    }

    public static function notifyRole(string $roleSlug, string $type, string $title, string $message, ?string $linkUrl = null, bool $alsoTelegram = false): void
    {
        $users = Database::fetchAll(
            'SELECT u.id FROM users u
             INNER JOIN user_roles ur ON ur.user_id = u.id
             INNER JOIN roles r ON r.id = ur.role_id
             WHERE r.slug = ? AND u.is_active = 1 AND u.deleted_at IS NULL',
            [$roleSlug]
        );
        foreach ($users as $u) {
            self::send((int) $u['id'], $type, $title, $message, $linkUrl, $alsoTelegram);
        }
    }

    public static function sendTelegram(string $text, ?string $chatId = null): bool
    {
        $token = (string) Env::get('TELEGRAM_BOT_TOKEN', '');
        if ($token === '') {
            $setting = Database::fetch("SELECT setting_value, is_encrypted FROM settings WHERE setting_key = 'telegram_bot_token'");
            if ($setting && !empty($setting['setting_value'])) {
                $token = $setting['is_encrypted'] ? decrypt_secret($setting['setting_value']) : (string) $setting['setting_value'];
            }
        }
        $targetChat = $chatId ?: (string) Env::get('TELEGRAM_DEFAULT_CHAT_ID', '');
        if ($targetChat === '') {
            $settingChat = Database::fetch("SELECT setting_value FROM settings WHERE setting_key = 'telegram_default_chat_id'");
            $targetChat = (string) ($settingChat['setting_value'] ?? '');
        }

        if ($token === '' || $targetChat === '') {
            return false;
        }

        try {
            $ch = curl_init("https://api.telegram.org/bot{$token}/sendMessage");
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 10,
                CURLOPT_POSTFIELDS => http_build_query([
                    'chat_id' => $targetChat,
                    'text' => $text,
                    'parse_mode' => 'HTML',
                ]),
            ]);
            $res = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            return $code >= 200 && $code < 300 && $res !== false;
        } catch (Throwable $e) {
            AuditLogger::system('warning', 'telegram', 'Telegram delivery error: ' . $e->getMessage());
            return false;
        }
    }
}
