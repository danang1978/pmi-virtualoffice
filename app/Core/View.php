<?php
declare(strict_types=1);

namespace App\Core;

use Throwable;

final class View
{
    public static function render(string $template, array $data = [], ?string $layout = 'System/layout'): void
    {
        $_viewFile = BASE_PATH . '/modules/' . ltrim($template, '/') . '.php';
        if (!is_file($_viewFile)) {
            Response::html(self::renderError(500, "View tidak ditemukan: {$template}"), 500);
        }

        $_appSettings = self::loadSettings();
        $_unreadNotifCount = 0;
        $_sidebarAgents = [];
        if (Auth::check()) {
            try {
                $_unreadNotifCount = (int) Database::fetchColumn(
                    'SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0',
                    [Auth::id()]
                );
                $_sidebarAgents = Database::fetchAll(
                    'SELECT id, slug, name, avatar_icon, accent_color FROM ai_agents WHERE is_active = 1 ORDER BY id ASC'
                );
            } catch (Throwable) {
                $_unreadNotifCount = 0;
            }
        }

        $data['appSettings'] = $_appSettings;
        $data['currentUser'] = Auth::user();
        $data['userRoles'] = Auth::roles();
        $data['unreadNotifCount'] = $_unreadNotifCount;
        $data['sidebarAgents'] = $_sidebarAgents;
        $data['enabledModules'] = self::enabledModules($_appSettings);

        extract($data, EXTR_SKIP);

        ob_start();
        require $_viewFile;
        $content = (string) ob_get_clean();

        if ($layout === null) {
            Response::html($content);
        }

        $_layoutFile = BASE_PATH . '/modules/' . ltrim($layout, '/') . '.php';
        ob_start();
        require $_layoutFile;
        $fullHtml = (string) ob_get_clean();
        Response::html($fullHtml);
    }

    public static function loadSettings(): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $defaults = [
            'app_name' => 'PMI VIRTUAL AI OFFICE',
            'app_subtitle' => 'Intelligent Digital Workplace Platform',
            'organization_name' => 'Palang Merah Indonesia Provinsi Jawa Tengah',
            'unit_name' => 'Bagian Humas & Infokom',
            'primary_color' => '#D71920',
            'accent_ai_color' => '#2563EB',
            'official_logo_path' => '',
            'vo_room_exec' => 'RUANG PIMPINAN',
            'vo_room_meeting' => 'RUANG RAPAT',
            'vo_room_work' => 'AREA AI STAFF',
            'vo_room_lounge' => 'LOUNGE',
            'enabled_modules' => '',
        ];
        try {
            $rows = Database::fetchAll('SELECT setting_key, setting_value FROM settings WHERE is_encrypted = 0');
            foreach ($rows as $row) {
                $defaults[$row['setting_key']] = $row['setting_value'];
            }
        } catch (Throwable) {
            // Fallback to defaults if DB not migrated yet
        }
        $cache = $defaults;
        return $cache;
    }

    public static function enabledModules(array $settings): array
    {
        $all = [
            'virtual_office', 'ai_office', 'newsroom', 'social_media', 'creative_studio',
            'media_library', 'media_monitoring', 'information_center', 'wa_chatbot',
            'tasks', 'meetings', 'administration', 'knowledge_base', 'reports',
        ];
        if (empty($settings['enabled_modules'])) {
            return $all;
        }
        $decoded = json_decode((string) $settings['enabled_modules'], true);
        return is_array($decoded) ? $decoded : $all;
    }

    public static function renderError(int $code, string $message): string
    {
        $escMsg = e($message);
        $home = e(url('/'));
        return <<<HTML
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Error {$code} - PMI HUMAS AI OFFICE</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light d-flex align-items-center justify-content-center min-vh-100">
  <div class="card border-0 shadow-sm p-4 text-center" style="max-width:460px;">
    <div class="display-4 fw-bold text-danger">{$code}</div>
    <h5 class="mt-2 mb-2">PMI HUMAS AI OFFICE</h5>
    <p class="text-muted mb-4">{$escMsg}</p>
    <a href="{$home}" class="btn btn-danger px-4">Kembali ke Command Center</a>
  </div>
</body>
</html>
HTML;
    }
}
