<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;

final class NotificationsController
{
    public function index(Request $request): void
    {
        $userId = Auth::id();
        $notifications = Database::fetchAll(
            'SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 80',
            [$userId]
        );
        $profile = Database::fetch('SELECT notification_prefs FROM user_profiles WHERE user_id = ?', [$userId]);
        $prefs = json_decode((string) ($profile['notification_prefs'] ?? '{}'), true) ?: [
            'tasks' => true,
            'approvals' => true,
            'letters' => true,
            'telegram' => true,
        ];

        View::render('System/notifications', [
            'pageTitle' => 'Notification Center',
            'activeMenu' => 'dashboard',
            'breadcrumbs' => [['label' => 'Notification Center', 'url' => url('/notifications')]],
            'notifications' => $notifications,
            'prefs' => $prefs,
        ]);
    }

    public function markAllRead(Request $request): void
    {
        Database::update('notifications', ['is_read' => 1], 'user_id = ?', [Auth::id()]);
        flash('success', 'Semua notifikasi ditandai telah dibaca.');
        Response::redirect('/notifications');
    }

    public function savePreferences(Request $request): void
    {
        $prefs = [
            'tasks' => isset($request->body['pref_tasks']),
            'approvals' => isset($request->body['pref_approvals']),
            'letters' => isset($request->body['pref_letters']),
            'telegram' => isset($request->body['pref_telegram']),
        ];
        $userId = Auth::id();
        $exists = Database::fetch('SELECT id FROM user_profiles WHERE user_id = ?', [$userId]);
        if ($exists) {
            Database::update('user_profiles', ['notification_prefs' => json_encode($prefs)], 'user_id = ?', [$userId]);
        } else {
            Database::insert('user_profiles', ['user_id' => $userId, 'notification_prefs' => json_encode($prefs)]);
        }
        flash('success', 'Preferensi notifikasi berhasil disimpan.');
        Response::redirect('/notifications');
    }
}
