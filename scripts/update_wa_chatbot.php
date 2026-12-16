<?php
declare(strict_types=1);

/**
 * Apply WhatsApp AI Chatbot tables (002 & 003) safely (idempotent)
 * Usage: php scripts/update_wa_chatbot.php
 */

require_once dirname(__DIR__) . '/app/Core/Bootstrap.php';

use App\Core\Database;

$pdo = Database::connect();

foreach (['002_wa_chatbot.sql', '003_wa_bot_responses.sql'] as $file) {
    $sql = file_get_contents(BASE_PATH . '/database/migrations/' . $file);
    if ($sql !== false) {
        $pdo->exec($sql);
    }
}

// Safely add reply_engine_mode column to wa_bot_settings if not yet present
$colExists = Database::fetch(
    "SELECT COLUMN_NAME FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wa_bot_settings' AND COLUMN_NAME = 'reply_engine_mode'"
);
if (!$colExists) {
    $pdo->exec("ALTER TABLE wa_bot_settings ADD COLUMN reply_engine_mode ENUM('table_then_ai','table_only','ai_only') NOT NULL DEFAULT 'table_then_ai' AFTER is_enabled");
}

echo "[OK] Tabel & kolom WhatsApp AI Chatbot (wa_bot_settings, wa_bot_rules, wa_bot_responses, wa_messages) siap digunakan.\n";
