<?php
declare(strict_types=1);

/**
 * PMI HUMAS AI OFFICE - Integration & Readiness Health Check
 * Usage: php scripts/check_integrations.php
 */

require_once dirname(__DIR__) . '/app/Core/Bootstrap.php';

use App\Core\Database;
use App\Core\Env;

echo "=== PMI HUMAS AI OFFICE — DIAGNOSTIK KESIAPAN SISTEM ===\n\n";

// 1. Database check
try {
    $ver = Database::fetchColumn('SELECT VERSION()');
    $tables = (int) Database::fetchColumn("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()");
    $users = (int) Database::fetchColumn('SELECT COUNT(*) FROM users WHERE deleted_at IS NULL');
    $agents = (int) Database::fetchColumn('SELECT COUNT(*) FROM ai_agents WHERE is_active = 1');
    echo "[OK] Database MySQL/MariaDB v{$ver} | {$tables} tabel | {$users} pengguna | {$agents} AI Staff aktif\n";
} catch (Throwable $e) {
    echo "[ERROR] Database gagal terhubung: {$e->getMessage()}\n";
    exit(1);
}

// 2. AI Providers check
$providers = Database::fetchAll('SELECT id, name, driver, is_active, is_default, api_key_encrypted, last_test_status FROM ai_providers ORDER BY priority ASC');
echo "\n--- AI Gateway Providers ---\n";
$anyConfigured = false;
foreach ($providers as $p) {
    $hasDbKey = !empty($p['api_key_encrypted']);
    $envKey = match ($p['driver']) {
        'gemini' => (string) Env::get('GEMINI_API_KEY', ''),
        'openai' => (string) Env::get('OPENAI_API_KEY', ''),
        'openai_compatible' => (string) Env::get('OPENAI_COMPAT_API_KEY', ''),
        'local' => (string) Env::get('LOCAL_AI_API_KEY', 'ollama'),
        default => '',
    };
    $configured = $p['driver'] === 'local' ? (bool) $p['is_active'] : ($hasDbKey || $envKey !== '');
    if ($configured && $p['is_active']) {
        $anyConfigured = true;
    }
    $state = $configured ? 'SIAP (Key ada)' : 'BELUM DIISI API KEY';
    echo sprintf("  [%s] %s (%s) — %s | Uji terakhir: %s\n",
        $p['is_active'] ? 'AKTIF' : 'OFF',
        $p['name'],
        $p['driver'],
        $state,
        $p['last_test_status'] ?: 'Belum diuji'
    );
}
if (!$anyConfigured) {
    echo "  -> Tindakan: Buka /system/ai-config untuk memasukkan API Key Gemini / OpenAI atau aktifkan Ollama lokal.\n";
}

// 3. Telegram & Branding check
$settings = [];
foreach (Database::fetchAll('SELECT setting_key, setting_value, is_encrypted FROM settings') as $r) {
    $settings[$r['setting_key']] = $r;
}
echo "\n--- Branding & Integrasi ---\n";
$hasLogo = !empty($settings['official_logo_path']['setting_value']);
echo ($hasLogo ? '[OK]' : '[PENDING]') . " Logo Resmi PMI: " . ($hasLogo ? $settings['official_logo_path']['setting_value'] : 'Belum diunggah (upload di /system/settings)') . "\n";

$hasTg = !empty($settings['telegram_bot_token']['setting_value']) || (string) Env::get('TELEGRAM_BOT_TOKEN', '') !== '';
echo ($hasTg ? '[OK]' : '[PENDING]') . " Telegram Bot: " . ($hasTg ? 'Token terkonfigurasi' : 'Belum dikonfigurasi (atur di /system/settings)') . "\n";

$wfCount = (int) Database::fetchColumn('SELECT COUNT(*) FROM automation_workflows WHERE is_active = 1');
echo ($wfCount > 0 ? '[OK]' : '[PENDING]') . " Automation n8n: {$wfCount} workflow aktif (kelola di /system/automation)\n";

$kbCount = (int) Database::fetchColumn('SELECT COUNT(*) FROM knowledge_base WHERE deleted_at IS NULL');
echo ($kbCount > 0 ? '[OK]' : '[PENDING]') . " Knowledge Base (RAG): {$kbCount} dokumen terindeks (kelola di /knowledge-base)\n";

echo "\n=== DIAGNOSTIK SELESAI ===\n";
