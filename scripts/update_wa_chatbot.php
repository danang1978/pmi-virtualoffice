<?php
declare(strict_types=1);

/**
 * Apply WhatsApp AI Chatbot tables (002_wa_chatbot.sql)
 * Usage: php scripts/update_wa_chatbot.php
 */

require_once dirname(__DIR__) . '/app/Core/Bootstrap.php';

use App\Core\Database;

$sql = file_get_contents(BASE_PATH . '/database/migrations/002_wa_chatbot.sql');
if ($sql === false) {
    fwrite(STDERR, "[ERROR] File 002_wa_chatbot.sql tidak ditemukan.\n");
    exit(1);
}

Database::connect()->exec($sql);
echo "[OK] Tabel WhatsApp AI Chatbot (wa_bot_settings, wa_bot_rules, wa_messages) berhasil dipasang.\n";
