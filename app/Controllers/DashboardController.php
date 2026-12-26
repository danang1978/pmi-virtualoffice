<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\DailyAgendaBroadcastService;
use App\Services\EofficeOpsService;
use App\Services\MorningGreetingService;

final class DashboardController
{
    public function index(Request $request): void
    {
        $userId = Auth::id();
        $canAll = Auth::can('dashboard.all_stats');

        // Real KPI Metrics from Database
        $taskWhere = $canAll ? 'deleted_at IS NULL' : 'deleted_at IS NULL AND (assigned_lead_id = ? OR created_by = ? OR id IN (SELECT task_id FROM task_assignments WHERE user_id = ?))';
        $taskParams = $canAll ? [] : [$userId, $userId, $userId];

        $kpis = [
            'tasks_active' => (int) Database::fetchColumn("SELECT COUNT(*) FROM tasks WHERE {$taskWhere} AND status IN ('backlog','todo','in_progress','review')", $taskParams),
            'tasks_completed' => (int) Database::fetchColumn("SELECT COUNT(*) FROM tasks WHERE {$taskWhere} AND status = 'completed'", $taskParams),
            'tasks_overdue' => (int) Database::fetchColumn("SELECT COUNT(*) FROM tasks WHERE {$taskWhere} AND status NOT IN ('completed','cancelled') AND due_date IS NOT NULL AND due_date < NOW()", $taskParams),
            'incoming_letters' => (int) Database::fetchColumn('SELECT COUNT(*) FROM incoming_letters WHERE deleted_at IS NULL'),
            'outgoing_letters' => (int) Database::fetchColumn('SELECT COUNT(*) FROM outgoing_letters WHERE deleted_at IS NULL'),
            'news_published' => (int) Database::fetchColumn("SELECT COUNT(*) FROM news WHERE deleted_at IS NULL AND status = 'published'"),
            'news_pending' => (int) Database::fetchColumn("SELECT COUNT(*) FROM news WHERE deleted_at IS NULL AND status IN ('review','revision')"),
            'social_posts' => (int) Database::fetchColumn('SELECT COUNT(*) FROM social_posts WHERE deleted_at IS NULL'),
            'media_files' => (int) Database::fetchColumn('SELECT COUNT(*) FROM media_files WHERE deleted_at IS NULL'),
            'ai_requests' => (int) Database::fetchColumn('SELECT COUNT(*) FROM ai_usage_logs'),
            'ai_tokens' => (int) Database::fetchColumn('SELECT COALESCE(SUM(total_tokens), 0) FROM ai_usage_logs'),
        ];

        // Chart 1: Tasks by Status
        $taskStatusRows = Database::fetchAll("SELECT status, COUNT(*) AS total FROM tasks WHERE {$taskWhere} GROUP BY status", $taskParams);
        $taskStatusMap = ['backlog' => 0, 'todo' => 0, 'in_progress' => 0, 'review' => 0, 'completed' => 0, 'cancelled' => 0];
        foreach ($taskStatusRows as $r) {
            $taskStatusMap[$r['status']] = (int) $r['total'];
        }

        // Chart 2: Monthly Publications (Last 6 months)
        $months = [];
        $newsMonthly = [];
        $socialMonthly = [];
        for ($i = 5; $i >= 0; $i--) {
            $ym = date('Y-m', strtotime("-{$i} months"));
            $months[] = date('M Y', strtotime($ym . '-01'));
            $newsMonthly[] = (int) Database::fetchColumn("SELECT COUNT(*) FROM news WHERE deleted_at IS NULL AND DATE_FORMAT(created_at, '%Y-%m') = ?", [$ym]);
            $socialMonthly[] = (int) Database::fetchColumn("SELECT COUNT(*) FROM social_posts WHERE deleted_at IS NULL AND DATE_FORMAT(created_at, '%Y-%m') = ?", [$ym]);
        }

        // Chart 3: Staff Activity (Tasks Completed / Audit actions)
        $staffActivity = Database::fetchAll(
            "SELECT u.name, COUNT(a.id) AS total_actions
             FROM users u
             LEFT JOIN audit_logs a ON a.user_id = u.id AND a.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
             WHERE u.deleted_at IS NULL AND u.is_active = 1
             GROUP BY u.id, u.name
             ORDER BY total_actions DESC LIMIT 8"
        );

        // Upcoming Agendas
        $upcomingAgendas = Database::fetchAll(
            "SELECT a.*, u.name AS pic_name FROM agendas a
             LEFT JOIN users u ON u.id = a.pic_user_id
             WHERE a.start_datetime >= NOW() AND a.status != 'cancelled'
             ORDER BY a.start_datetime ASC LIMIT 6"
        );

        // Recent Staff Activity & AI Activity
        $recentAudits = Database::fetchAll('SELECT * FROM audit_logs ORDER BY created_at DESC LIMIT 8');
        $recentAiLogs = Database::fetchAll(
            'SELECT l.*, u.name AS user_name, ag.name AS agent_name
             FROM ai_usage_logs l
             LEFT JOIN users u ON u.id = l.user_id
             LEFT JOIN ai_agents ag ON ag.id = l.agent_id
             ORDER BY l.created_at DESC LIMIT 6'
        );

        $notifications = Database::fetchAll(
            'SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 5',
            [$userId]
        );

        // Manajemen Ucapan & Agenda Otomatis (Sapaan Pagi, Agenda Harian & Ulang Tahun)
        $morningConfig = MorningGreetingService::getConfig();
        $dailyAgendaConfig = DailyAgendaBroadcastService::getConfig();
        $waBot = Database::fetch('SELECT birthday_auto_enabled, birthday_group_jid FROM wa_bot_settings WHERE id = 1') ?: [];
        $birthdayConfig = [
            'enabled' => !empty($waBot['birthday_auto_enabled']),
            'send_time' => EmployeesController::getBirthdaySendTime(),
            'group_jids' => EmployeesController::parseGroupJids((string) ($waBot['birthday_group_jid'] ?? '')),
        ];
        $waGroups = WhatsAppBotController::getKnownGroups();

        // Ringkasan Operasional E-Office & Status Otomasi WA (ringan dari tabel lokal)
        $pendingApprovalsCount = 0;
        $activeVehiclesCount = 0;
        try {
            $pendingApprovalsCount = (int) Database::fetchColumn('SELECT COUNT(*) FROM eoffice_approval_alerts WHERE needs_approval = 1');
        } catch (\Throwable) {
        }
        try {
            $activeVehiclesCount = (int) Database::fetchColumn(
                "SELECT COUNT(*) FROM eoffice_vehicle_alerts
                 WHERE (end_datetime IS NULL OR end_datetime = '')
                   AND LOWER(COALESCE(loan_status, '')) NOT LIKE '%kembali%'
                   AND LOWER(COALESCE(loan_status, '')) NOT LIKE '%returned%'
                   AND LOWER(COALESCE(loan_status, '')) NOT LIKE '%selesai%'"
            );
        } catch (\Throwable) {
        }
        $eofficeOpsStatus = [
            'pending_approvals' => $pendingApprovalsCount,
            'active_vehicles' => $activeVehiclesCount,
            'vehicle_alert' => EofficeOpsService::getVehicleAlertConfig(),
            'approval_alert' => EofficeOpsService::getApprovalAlertConfig(),
            'attendance_recap' => EofficeOpsService::getAttendanceRecapConfig(),
        ];

        View::render('Dashboard/command_center', [
            'pageTitle' => 'Command Center',
            'activeMenu' => 'dashboard',
            'breadcrumbs' => [['label' => 'Command Center', 'url' => url('/')]],
            'kpis' => $kpis,
            'taskStatusMap' => $taskStatusMap,
            'months' => $months,
            'newsMonthly' => $newsMonthly,
            'socialMonthly' => $socialMonthly,
            'staffActivity' => $staffActivity,
            'upcomingAgendas' => $upcomingAgendas,
            'recentAudits' => $recentAudits,
            'recentAiLogs' => $recentAiLogs,
            'notifications' => $notifications,
            'morningConfig' => $morningConfig,
            'dailyAgendaConfig' => $dailyAgendaConfig,
            'birthdayConfig' => $birthdayConfig,
            'waGroups' => $waGroups,
            'eofficeOpsStatus' => $eofficeOpsStatus,
        ]);
    }

    public function saveAutoGreetings(Request $request): void
    {
        $b = $request->body;
        $uid = Auth::id();

        // 1. Sapaan Pagi
        $mEnabled = isset($b['morning_greeting_enabled']) ? '1' : '0';
        $mTime = trim((string) ($b['morning_greeting_send_time'] ?? '06:00'));
        if (!preg_match('/^\d{2}:\d{2}$/', $mTime)) {
            $mTime = '06:00';
        }
        $mGroups = array_values(array_unique(array_filter(array_map('trim', (array) ($b['morning_greeting_group_jids'] ?? [])))));

        MorningGreetingService::upsertSetting('morning_greeting_enabled', $mEnabled, $uid);
        MorningGreetingService::upsertSetting('morning_greeting_send_time', $mTime, $uid);
        MorningGreetingService::upsertSetting('morning_greeting_group_jids', json_encode($mGroups), $uid);

        // 2. Agenda Harian E-Office
        $aEnabled = isset($b['daily_agenda_enabled']) ? '1' : '0';
        $aTime = trim((string) ($b['daily_agenda_send_time'] ?? '06:30'));
        if (!preg_match('/^\d{2}:\d{2}$/', $aTime)) {
            $aTime = '06:30';
        }
        $aGroups = array_values(array_unique(array_filter(array_map('trim', (array) ($b['daily_agenda_group_jids'] ?? [])))));

        MorningGreetingService::upsertSetting('daily_agenda_enabled', $aEnabled, $uid);
        MorningGreetingService::upsertSetting('daily_agenda_send_time', $aTime, $uid);
        MorningGreetingService::upsertSetting('daily_agenda_group_jids', json_encode($aGroups), $uid);

        // 3. Ucapan Ulang Tahun
        $bEnabled = isset($b['birthday_auto_enabled']) ? 1 : 0;
        $bTime = trim((string) ($b['birthday_send_time'] ?? '07:00'));
        if (!preg_match('/^\d{2}:\d{2}$/', $bTime)) {
            $bTime = '07:00';
        }
        $bGroups = array_values(array_unique(array_filter(array_map('trim', (array) ($b['birthday_group_jids'] ?? [])))));
        $bGroupsEncoded = EmployeesController::encodeGroupJids($bGroups);

        Database::update('wa_bot_settings', [
            'birthday_auto_enabled' => $bEnabled,
            'birthday_group_jid' => $bGroupsEncoded,
            'updated_by' => $uid,
        ], 'id = ?', [1]);
        MorningGreetingService::upsertSetting('birthday_send_time', $bTime, $uid);

        AuditLogger::log('auto_greetings_updated', 'dashboard', 'settings', 'auto_greetings', "Jadwal Otomatis diperbarui — Sapaan Pagi {$mTime}, Agenda {$aTime}, Ultah {$bTime}");
        flash('success', "Jadwal Otomatis tersimpan! Sapaan Pagi: {$mTime} WIB | Agenda Harian: {$aTime} WIB | Ucapan Ultah: {$bTime} WIB.");
        Response::redirect('/');
    }

    public function sendDailyAgendaNow(Request $request): void
    {
        $res = DailyAgendaBroadcastService::dispatch(true);
        flash($res['success'] ? 'success' : 'error', $res['message']);
        Response::redirect('/');
    }

    public function workspace(Request $request): void
    {
        $userId = Auth::id();
        $myTasks = Database::fetchAll(
            "SELECT * FROM tasks WHERE deleted_at IS NULL
             AND (assigned_lead_id = ? OR created_by = ? OR id IN (SELECT task_id FROM task_assignments WHERE user_id = ?))
             ORDER BY FIELD(status,'in_progress','review','todo','backlog','completed','cancelled'), due_date ASC LIMIT 15",
            [$userId, $userId, $userId]
        );
        $myConversations = Database::fetchAll(
            'SELECT c.*, a.name AS agent_name FROM ai_conversations c
             LEFT JOIN ai_agents a ON a.id = c.agent_id
             WHERE c.user_id = ? AND c.deleted_at IS NULL
             ORDER BY c.updated_at DESC LIMIT 8',
            [$userId]
        );
        $myNews = Database::fetchAll(
            'SELECT * FROM news WHERE author_id = ? AND deleted_at IS NULL ORDER BY updated_at DESC LIMIT 8',
            [$userId]
        );

        View::render('Dashboard/workspace', [
            'pageTitle' => 'My Workspace',
            'activeMenu' => 'workspace',
            'breadcrumbs' => [['label' => 'My Workspace', 'url' => url('/workspace')]],
            'myTasks' => $myTasks,
            'myConversations' => $myConversations,
            'myNews' => $myNews,
        ]);
    }

    public function search(Request $request): void
    {
        $q = trim((string) $request->input('q', ''));
        $results = [
            'tasks' => [],
            'news' => [],
            'letters' => [],
            'knowledge' => [],
            'media' => [],
        ];

        if ($q !== '') {
            $like = "%{$q}%";
            if (Auth::can('tasks.view')) {
                $results['tasks'] = Database::fetchAll('SELECT id, title, status, priority, due_date FROM tasks WHERE deleted_at IS NULL AND (title LIKE ? OR description LIKE ?) LIMIT 15', [$like, $like]);
            }
            if (Auth::can('newsroom.view')) {
                $results['news'] = Database::fetchAll('SELECT id, title, status, event_date FROM news WHERE deleted_at IS NULL AND (title LIKE ? OR content LIKE ?) LIMIT 15', [$like, $like]);
            }
            if (Auth::can('admin_office.view')) {
                $results['letters'] = Database::fetchAll('SELECT id, letter_number, subject, sender, received_date FROM incoming_letters WHERE deleted_at IS NULL AND (letter_number LIKE ? OR subject LIKE ? OR sender LIKE ?) LIMIT 15', [$like, $like, $like]);
            }
            if (Auth::can('kb.view')) {
                $results['knowledge'] = Database::fetchAll('SELECT id, title, category, version FROM knowledge_base WHERE deleted_at IS NULL AND (title LIKE ? OR summary LIKE ? OR content LIKE ?) LIMIT 15', [$like, $like, $like]);
            }
            if (Auth::can('media.view')) {
                $results['media'] = Database::fetchAll('SELECT id, title, file_type, event_name, event_date FROM media_files WHERE deleted_at IS NULL AND (title LIKE ? OR event_name LIKE ? OR ai_description LIKE ?) LIMIT 15', [$like, $like, $like]);
            }
        }

        if ($request->isAjax()) {
            Response::json(['success' => true, 'query' => $q, 'results' => $results]);
        }

        View::render('Dashboard/search', [
            'pageTitle' => 'Pencarian Global',
            'activeMenu' => 'dashboard',
            'breadcrumbs' => [['label' => 'Pencarian Global', 'url' => url('/search')]],
            'q' => $q,
            'results' => $results,
        ]);
    }

    public function guide(Request $request): void
    {
        View::render('System/guide', [
            'pageTitle' => 'Panduan Penggunaan Aplikasi',
            'activeMenu' => 'guide',
            'breadcrumbs' => [['label' => 'Panduan Penggunaan', 'url' => url('/guide')]],
        ]);
    }
}
