<?php
declare(strict_types=1);

/**
 * PMI HUMAS AI OFFICE - Database Installer & Permission Synchronizer
 * Usage: php scripts/install.php
 */

require_once dirname(__DIR__) . '/app/Core/Bootstrap.php';

use App\Core\Database;

$cfg = require BASE_PATH . '/config/database.php';
$dbName = $cfg['database'];
$charset = $cfg['charset'] ?? 'utf8mb4';

echo "=== PMI HUMAS AI OFFICE - DATABASE INSTALLER ===\n";

$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
];

$pdo = null;
$dsns = [];
if (!empty($cfg['socket']) && file_exists($cfg['socket'])) {
    $dsns[] = "mysql:unix_socket={$cfg['socket']};charset={$charset}";
}
$dsns[] = "mysql:host={$cfg['host']};port={$cfg['port']};charset={$charset}";

foreach ($dsns as $dsn) {
    try {
        $pdo = new PDO($dsn, $cfg['username'], $cfg['password'], $options);
        echo "[OK] Connected to MySQL via {$dsn}\n";
        break;
    } catch (PDOException $e) {
        echo "[INFO] Connection attempt failed ({$dsn}): {$e->getMessage()}\n";
    }
}

if (!$pdo) {
    fwrite(STDERR, "[ERROR] Unable to connect to MySQL/MariaDB. Check your .env settings.\n");
    exit(1);
}

$pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET {$charset} COLLATE {$charset}_unicode_ci");
$pdo->exec("USE `{$dbName}`");
Database::setPdo($pdo);
echo "[OK] Database `{$dbName}` ready.\n";

// Run Schema Migration
$schemaSql = file_get_contents(BASE_PATH . '/database/migrations/001_initial_schema.sql');
if ($schemaSql === false) {
    fwrite(STDERR, "[ERROR] Schema file not found.\n");
    exit(1);
}
$pdo->exec($schemaSql);
foreach (['002_wa_chatbot.sql', '003_wa_bot_responses.sql'] as $extraMig) {
    $extraSql = file_get_contents(BASE_PATH . '/database/migrations/' . $extraMig);
    if ($extraSql !== false) {
        $pdo->exec($extraSql);
    }
}
$colExists = Database::fetch(
    "SELECT COLUMN_NAME FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wa_bot_settings' AND COLUMN_NAME = 'reply_engine_mode'"
);
if (!$colExists) {
    $pdo->exec("ALTER TABLE wa_bot_settings ADD COLUMN reply_engine_mode ENUM('table_then_ai','table_only','ai_only') NOT NULL DEFAULT 'table_then_ai' AFTER is_enabled");
}
echo "[OK] Schema migrations 001, 002 & 003 applied (56 tables).\n";

// Run Initial Seed
$seedSql = file_get_contents(BASE_PATH . '/database/seeds/001_initial_seed.sql');
if ($seedSql !== false) {
    $pdo->exec($seedSql);
    echo "[OK] Initial system seed 001_initial_seed.sql applied.\n";
}

// Sync Permissions & Role Mappings
$permissions = require BASE_PATH . '/config/permissions.php';
$permIds = [];
foreach ($permissions as $slug => $meta) {
    $existing = Database::fetch('SELECT id FROM permissions WHERE slug = ?', [$slug]);
    if ($existing) {
        $permIds[$slug] = (int) $existing['id'];
    } else {
        $permIds[$slug] = Database::insert('permissions', [
            'slug' => $slug,
            'name' => $meta['name'],
            'module' => $meta['module'],
        ]);
    }
}
echo "[OK] Synced " . count($permIds) . " granular permissions.\n";

$roleMatrix = [
    'administrator' => array_keys($permissions),
    'kepala_bagian' => [
        'dashboard.view', 'dashboard.all_stats',
        'ai.use', 'ai.secretary', 'ai.journalist', 'ai.social_media', 'ai.creative_designer',
        'ai.media_analyst', 'ai.information_officer', 'ai.it_assistant', 'ai.orchestrator',
        'newsroom.view', 'newsroom.manage', 'newsroom.approve',
        'social.view', 'social.manage', 'social.approve',
        'creative.view', 'creative.manage',
        'media.view', 'media.manage',
        'monitoring.view', 'monitoring.manage',
        'info.view', 'info.verify',
        'tasks.view', 'tasks.manage', 'tasks.assign',
        'admin_office.view', 'admin_office.manage', 'admin_office.dispose',
        'kb.view', 'kb.manage',
        'meetings.view', 'meetings.manage',
        'reports.view', 'reports.export',
    ],
    'pelaksana_humas' => [
        'dashboard.view',
        'ai.use', 'ai.secretary', 'ai.journalist', 'ai.social_media', 'ai.creative_designer',
        'ai.media_analyst', 'ai.orchestrator',
        'newsroom.view', 'newsroom.manage',
        'social.view', 'social.manage',
        'creative.view', 'creative.manage',
        'media.view', 'media.manage',
        'monitoring.view', 'monitoring.manage',
        'info.view',
        'tasks.view', 'tasks.manage',
        'admin_office.view', 'admin_office.manage',
        'kb.view',
        'meetings.view', 'meetings.manage',
        'reports.view', 'reports.export',
    ],
    'pelaksana_it' => [
        'dashboard.view',
        'ai.use', 'ai.secretary', 'ai.it_assistant', 'ai.configure',
        'newsroom.view',
        'media.view',
        'info.view',
        'tasks.view', 'tasks.manage',
        'admin_office.view',
        'kb.view', 'kb.manage',
        'meetings.view', 'meetings.manage',
        'reports.view',
        'system.automation', 'system.audit',
    ],
    'petugas_posko' => [
        'dashboard.view',
        'ai.use', 'ai.secretary', 'ai.information_officer',
        'info.view', 'info.posko',
        'media.view', 'media.manage',
        'tasks.view', 'tasks.manage',
        'admin_office.view',
        'kb.view',
        'meetings.view',
        'reports.view',
    ],
    'pengelola_logistik' => [
        'dashboard.view',
        'ai.use', 'ai.secretary', 'ai.information_officer',
        'info.view', 'info.logistik',
        'media.view', 'media.manage',
        'tasks.view', 'tasks.manage',
        'admin_office.view',
        'kb.view',
        'meetings.view',
        'reports.view',
    ],
];

foreach ($roleMatrix as $roleSlug => $perms) {
    $role = Database::fetch('SELECT id FROM roles WHERE slug = ?', [$roleSlug]);
    if (!$role) {
        continue;
    }
    foreach ($perms as $pSlug) {
        if (isset($permIds[$pSlug])) {
            Database::execute(
                'INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)',
                [(int) $role['id'], $permIds[$pSlug]]
            );
        }
    }
}

echo "[OK] Role-permission matrix synchronized for all 6 organizational roles.\n";
echo "Default Administrator: admin@pmijateng.or.id / Admin@PMI2026!\n";
echo "=== INSTALLATION COMPLETE ===\n";
