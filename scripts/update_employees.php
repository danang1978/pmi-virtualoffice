<?php
declare(strict_types=1);

/**
 * Apply Employees/Pengurus & Birthday Greeting migration (004) safely (idempotent)
 * Usage: php scripts/update_employees.php
 */

require_once dirname(__DIR__) . '/app/Core/Bootstrap.php';

use App\Core\Database;

$pdo = Database::connect();

foreach (['002_wa_chatbot.sql', '003_wa_bot_responses.sql', '004_employees_birthday.sql'] as $file) {
    $sql = file_get_contents(BASE_PATH . '/database/migrations/' . $file);
    if ($sql !== false) {
        $pdo->exec($sql);
    }
}

$pdo->exec("ALTER TABLE wa_bot_responses MODIFY COLUMN source_type ENUM('static_text','db_agendas','db_news','db_info_verified','db_tasks','db_employees') NOT NULL DEFAULT 'static_text'");

// Add person_type, unit_name, bagian_name, seksi_name & wa_group_jid to employees if missing
$empCols = [
    'person_type' => "ENUM('pegawai','pengurus','dewan_kehormatan','relawan') NOT NULL DEFAULT 'pegawai' AFTER department_id",
    'unit_name' => "VARCHAR(150) NULL AFTER person_type",
    'bagian_name' => "VARCHAR(150) NULL AFTER unit_name",
    'seksi_name' => "VARCHAR(150) NULL AFTER bagian_name",
    'wa_group_jid' => "VARCHAR(160) NULL AFTER phone_wa",
];
foreach ($empCols as $col => $def) {
    $exists = Database::fetch(
        "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND COLUMN_NAME = ?",
        [$col]
    );
    if (!$exists) {
        $pdo->exec("ALTER TABLE employees ADD COLUMN `{$col}` {$def}");
    }
}
$pdo->exec("ALTER TABLE employees MODIFY COLUMN person_type ENUM('pegawai','pengurus','dewan_kehormatan','relawan') NOT NULL DEFAULT 'pegawai'");

// Add birthday config columns to wa_bot_settings if missing
$cols = [
    'reply_engine_mode' => "ENUM('table_then_ai','table_only','ai_only') NOT NULL DEFAULT 'table_then_ai'",
    'birthday_auto_enabled' => "TINYINT(1) NOT NULL DEFAULT 1",
    'birthday_group_jid' => "VARCHAR(160) NULL",
    'birthday_group_template' => "TEXT NULL",
    'birthday_private_template' => "TEXT NULL",
];
foreach ($cols as $col => $def) {
    $exists = Database::fetch(
        "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wa_bot_settings' AND COLUMN_NAME = ?",
        [$col]
    );
    if (!$exists) {
        $pdo->exec("ALTER TABLE wa_bot_settings ADD COLUMN `{$col}` {$def}");
    }
}

Database::execute(
    "UPDATE wa_bot_settings SET
        birthday_group_template = COALESCE(NULLIF(birthday_group_template, ''), '🎉 *Selamat Ulang Tahun, {nama}!* 🎂\n\nSegenap keluarga besar {organisasi} mengucapkan selamat ulang tahun untuk *{nama}*. Semoga selalu diberikan kesehatan, keberkahan, dan kesuksesan dalam pengabdian kemanusiaan. 🎈✨'),
        birthday_private_template = COALESCE(NULLIF(birthday_private_template, ''), '🎂 *Selamat Ulang Tahun, {nama}!* 🎉\n\nKami dari {organisasi} mengucapkan selamat bertambah usia yang ke-{usia} tahun. Semoga panjang umur, sehat selalu, dan semakin sukses dalam berkarya. 🙏✨')
     WHERE id = 1"
);

// Ensure chatbot rule covers Pegawai, Pengurus, Dewan Kehormatan & Total SDM
$empRule = Database::fetch("SELECT id FROM wa_bot_responses WHERE source_type = 'db_employees' LIMIT 1");
$defaultKeywords = 'jumlah pegawai, total pegawai, berapa pegawai, data pegawai, daftar pegawai, tampilkan pegawai, jumlah pengurus, total pengurus, berapa pengurus, data pengurus, daftar pengurus, tampilkan pengurus, jumlah dewan kehormatan, data dewan kehormatan, daftar dewan kehormatan, dewan kehormatan, total sdm, jumlah sdm, data sdm, rekap sdm, berapa sdm, ulang tahun, ultah';
if ($empRule) {
    Database::update('wa_bot_responses', [
        'title' => 'Data & Jumlah Staf / Pengurus / Dewan Kehormatan (Otomatis dari DB)',
        'keywords' => $defaultKeywords,
    ], 'id = ?', [(int) $empRule['id']]);
} else {
    Database::insert('wa_bot_responses', [
        'title' => 'Data & Jumlah Staf / Pengurus / Dewan Kehormatan (Otomatis dari DB)',
        'chat_scope' => 'both',
        'match_type' => 'contains',
        'keywords' => $defaultKeywords,
        'source_type' => 'db_employees',
        'response_text' => '',
        'priority' => 5,
        'is_active' => 1,
    ]);
}

echo "[OK] Struktur tabel Pegawai & Pengurus (person_type, wa_group_jid, is_active) siap digunakan.\n";
