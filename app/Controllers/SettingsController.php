<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Uploader;
use App\Core\View;
use App\Services\BackupService;
use App\Services\NotificationService;

final class SettingsController
{
    public function index(Request $request): void
    {
        $rows = Database::fetchAll('SELECT * FROM settings');
        $settings = [];
        foreach ($rows as $r) {
            $settings[$r['setting_key']] = $r['is_encrypted'] ? (!empty($r['setting_value']) ? '********' : '') : $r['setting_value'];
        }

        View::render('System/settings', [
            'pageTitle' => 'Pengaturan Sistem & Backup',
            'activeMenu' => 'system-settings',
            'breadcrumbs' => [
                ['label' => 'System', 'url' => url('/system/settings')],
                ['label' => 'Settings & Backup', 'url' => url('/system/settings')],
            ],
            'settings' => $settings,
            'backups' => BackupService::listBackups(),
        ]);
    }

    public function save(Request $request): void
    {
        $fields = [
            'app_name' => 'branding',
            'app_subtitle' => 'branding',
            'organization_name' => 'branding',
            'primary_color' => 'branding',
            'accent_ai_color' => 'branding',
            'brand_fonts' => 'branding',
            'pmi_website_api_url' => 'integration',
            'n8n_base_url' => 'integration',
            'telegram_default_chat_id' => 'integration',
            'telegram_enabled' => 'integration',
        ];

        foreach ($fields as $key => $group) {
            if (array_key_exists($key, $request->body)) {
                $this->upsertSetting($group, $key, trim((string) $request->body[$key]), false);
            }
        }

        // Encrypted secrets (only update if user enters a new non-masked value)
        $secrets = [
            'pmi_website_api_token' => 'integration',
            'telegram_bot_token' => 'integration',
        ];
        foreach ($secrets as $key => $group) {
            $val = trim((string) ($request->body[$key] ?? ''));
            if ($val !== '' && $val !== '********') {
                $this->upsertSetting($group, $key, encrypt_secret($val), true);
            }
        }

        // Official PMI Logo Upload (preserve aspect ratio & official colors)
        if (!empty($request->files['official_logo']['tmp_name'])) {
            try {
                $uploaded = Uploader::upload($request->files['official_logo'], 'branding', 'images', true);
                $this->upsertSetting('branding', 'official_logo_path', $uploaded['file_path'], false);
            } catch (\Throwable $e) {
                flash('error', 'Upload logo gagal: ' . $e->getMessage());
                Response::redirect('/system/settings');
            }
        }

        AuditLogger::log('settings_updated', 'system', 'settings', null, 'Memperbarui pengaturan sistem & branding');
        flash('success', 'Pengaturan sistem berhasil disimpan.');
        Response::redirect('/system/settings');
    }

    public function testTelegram(Request $request): void
    {
        $ok = NotificationService::sendTelegram("<b>[TEST]</b> Koneksi Bot Telegram PMI HUMAS AI OFFICE berhasil pada " . date('d/m/Y H:i') . " WIB.");
        Response::json([
            'success' => $ok,
            'message' => $ok ? 'Pesan uji Telegram berhasil dikirim!' : 'Gagal mengirim pesan Telegram. Periksa Bot Token dan Chat ID.',
        ]);
    }

    public function createBackup(Request $request): void
    {
        $info = BackupService::createSqlBackup();
        flash('success', "Backup database berhasil dibuat: {$info['filename']}");
        Response::redirect('/system/settings');
    }

    public function downloadBackup(Request $request): void
    {
        $file = basename((string) $request->param('file'));
        if (!str_ends_with($file, '.sql')) {
            Response::html('Invalid backup file.', 400);
        }
        $path = BASE_PATH . '/storage/backups/' . $file;
        AuditLogger::log('database_backup_downloaded', 'system', 'backup', $file, "Mengunduh backup {$file}");
        Response::download($path, $file, 'application/sql');
    }

    private function upsertSetting(string $group, string $key, string $value, bool $encrypted): void
    {
        $exists = Database::fetch('SELECT id FROM settings WHERE setting_key = ?', [$key]);
        if ($exists) {
            Database::update('settings', [
                'setting_value' => $value,
                'is_encrypted' => $encrypted ? 1 : 0,
                'updated_by' => Auth::id(),
            ], 'id = ?', [(int) $exists['id']]);
        } else {
            Database::insert('settings', [
                'setting_group' => $group,
                'setting_key' => $key,
                'setting_value' => $value,
                'is_encrypted' => $encrypted ? 1 : 0,
                'updated_by' => Auth::id(),
            ]);
        }
    }
}
