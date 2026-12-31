<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;

final class VirtualOfficeController
{
    public function index(Request $request): void
    {
        $deptId = (int) $request->input('department_id', 0);
        $state = $this->buildOfficeState($deptId);
        $departments = Database::fetchAll('SELECT id, code, name FROM departments WHERE deleted_at IS NULL AND is_active = 1 ORDER BY id ASC');
        View::render('Dashboard/virtual_office', [
            'pageTitle' => 'Virtual Office — Live Isometric Floor',
            'activeMenu' => 'virtual-office',
            'breadcrumbs' => [
                ['label' => 'Command Center', 'url' => url('/')],
                ['label' => 'Virtual Office 2.5D', 'url' => url('/virtual-office')],
            ],
            'initialState' => $state,
            'departments' => $departments,
            'selectedDeptId' => $deptId,
        ]);
    }

    public function state(Request $request): void
    {
        $deptId = (int) $request->input('department_id', 0);
        Response::json(['success' => true, 'data' => $this->buildOfficeState($deptId)]);
    }

    public function updateStatus(Request $request): void
    {
        $statusText = trim((string) $request->input('status_text', ''));
        $room = (string) $request->input('room', 'desk');
        if ($statusText === '') {
            Response::json(['success' => false, 'message' => 'Status tidak boleh kosong.'], 422);
        }

        $userId = Auth::id();
        $key = 'vo_status_user_' . $userId;
        $val = json_encode([
            'text' => mb_substr($statusText, 0, 80),
            'room' => $room,
            'updated_at' => date('Y-m-d H:i:s'),
        ], JSON_UNESCAPED_UNICODE);

        $exists = Database::fetch('SELECT id FROM settings WHERE setting_key = ?', [$key]);
        if ($exists) {
            Database::update('settings', ['setting_value' => $val, 'updated_by' => $userId], 'id = ?', [(int) $exists['id']]);
        } else {
            Database::insert('settings', [
                'setting_group' => 'virtual_office',
                'setting_key' => $key,
                'setting_value' => $val,
                'updated_by' => $userId,
            ]);
        }

        AuditLogger::log('vo_status_updated', 'virtual_office', 'user', (string) $userId, "Update status Virtual Office: {$statusText}");
        Response::json(['success' => true, 'message' => 'Status Virtual Office diperbarui.']);
    }

    private function buildOfficeState(int $deptId = 0): array
    {
        // 1. Load 7 AI Staff Agents + latest usage & recent jobs
        $agents = Database::fetchAll(
            'SELECT a.id, a.slug, a.name, a.role_title, a.avatar_icon, a.accent_color, a.status,
                    (SELECT l.action_type FROM ai_usage_logs l WHERE l.agent_id = a.id ORDER BY l.id DESC LIMIT 1) AS last_action,
                    (SELECT l.status FROM ai_usage_logs l WHERE l.agent_id = a.id ORDER BY l.id DESC LIMIT 1) AS last_run_status,
                    (SELECT l.created_at FROM ai_usage_logs l WHERE l.agent_id = a.id ORDER BY l.id DESC LIMIT 1) AS last_active_at,
                    (SELECT COUNT(*) FROM ai_usage_logs l WHERE l.agent_id = a.id) AS total_runs,
                    (SELECT COUNT(*) FROM ai_usage_logs l WHERE l.agent_id = a.id AND DATE(l.created_at) = CURDATE()) AS runs_today,
                    (SELECT COUNT(*) FROM ai_usage_logs l WHERE l.agent_id = a.id AND l.status != "error") AS runs_success
             FROM ai_agents a
             WHERE a.is_active = 1
             ORDER BY a.id ASC'
        );

        $defaultAiActivities = [
            'ai-secretary' => 'Menyiapkan administrasi & agenda',
            'ai-journalist' => 'Siap menyusun berita 5W+1H',
            'ai-social-media' => 'Merancang konten media sosial',
            'ai-creative-designer' => 'Menyiapkan konsep visual PMI',
            'ai-media-analyst' => 'Memantau pemberitaan & sentimen',
            'ai-information-officer' => 'Siaga pengolahan data Posko',
            'ai-it-assistant' => 'Monitoring sistem & server',
        ];

        $actionLabels = [
            'chat' => 'Berdiskusi di Chat Workspace',
            'orchestrator' => 'Kolaborasi di AI Orchestrator',
            'newsroom_draft' => 'Menyusun draft berita Newsroom',
            'social_caption' => 'Menulis caption media sosial',
            'creative_concept' => 'Membuat konsep desain visual',
            'media_sentiment' => 'Menganalisis sentimen media',
            'info_sitrep' => 'Mengolah Laporan Situasi (Sitrep)',
            'admin_draft' => 'Menyusun draft surat dinas',
            'meeting_assistant' => 'Meringkas notulen rapat',
            'executive_summary' => 'Menyusun ringkasan eksekutif',
        ];

        $aiEntities = [];
        foreach ($agents as $ag) {
            $recentActive = !empty($ag['last_active_at']) && (time() - strtotime((string) $ag['last_active_at'])) < 900;
            $activityText = $recentActive && !empty($ag['last_action'])
                ? ($actionLabels[$ag['last_action']] ?? 'Memproses tugas AI')
                : ($defaultAiActivities[$ag['slug']] ?? 'Siaga bertugas');

            // Recent conversations for this agent
            $recentConvs = Database::fetchAll(
                "SELECT c.id, c.title, c.updated_at,
                        (SELECT m.id FROM ai_messages m WHERE m.conversation_id = c.id AND m.sender_type = 'assistant' ORDER BY m.id DESC LIMIT 1) AS last_msg_id
                 FROM ai_conversations c
                 WHERE c.agent_id = ? AND c.deleted_at IS NULL
                 ORDER BY c.updated_at DESC LIMIT 5",
                [(int) $ag['id']]
            );
            $workItems = [];
            foreach ($recentConvs as $rc) {
                $workItems[] = [
                    'title' => mb_substr((string) $rc['title'], 0, 52),
                    'status' => 'selesai',
                    'progress' => 100,
                    'url' => url('/ai/chat?conversation_id=' . $rc['id']),
                    'download_doc_url' => !empty($rc['last_msg_id']) ? url('/ai/messages/' . (int) $rc['last_msg_id'] . '/export?format=doc') : '',
                    'download_pdf_url' => !empty($rc['last_msg_id']) ? url('/ai/messages/' . (int) $rc['last_msg_id'] . '/export?format=pdf') : '',
                ];
            }

            $totalRuns = (int) $ag['total_runs'];
            $runsToday = (int) $ag['runs_today'];
            $runsSuccess = (int) $ag['runs_success'];
            $progress = $totalRuns > 0 ? (int) round(($runsSuccess / $totalRuns) * 100) : 0;
            $progressLabel = $totalRuns > 0
                ? "{$runsToday} tugas hari ini • {$runsSuccess}/{$totalRuns} sukses"
                : 'Standby • Siap ditugaskan';

            $aiEntities[] = [
                'id' => 'ai-' . $ag['id'],
                'type' => 'ai',
                'slug' => $ag['slug'],
                'name' => $ag['name'],
                'role' => $ag['role_title'],
                'color' => $ag['accent_color'],
                'icon' => $ag['avatar_icon'],
                'status' => $recentActive ? 'working' : ($ag['status'] ?: 'online'),
                'bubble' => $activityText,
                'progress' => $progress,
                'progress_label' => $progressLabel,
                'work_items' => $workItems,
                'total_runs' => $totalRuns,
                'runs_today' => $runsToday,
                'last_active' => $ag['last_active_at'] ? format_date_id($ag['last_active_at'], true) : 'Standby',
                'chat_url' => url('/ai/chat?agent=' . $ag['slug']),
                'profile_url' => url('/ai/agent/' . $ag['slug']),
            ];
        }

        // 2. Load Real Human Staff + real task progress & audit activity
        $deptWhere = $deptId > 0 ? ' AND u.department_id = ?' : '';
        $deptParams = $deptId > 0 ? [$deptId] : [];
        $users = Database::fetchAll(
            'SELECT u.id, u.name, u.job_title, u.last_login_at,
                    GROUP_CONCAT(r.slug) AS role_slugs,
                    GROUP_CONCAT(r.name SEPARATOR ", ") AS role_names,
                    (SELECT a.description FROM audit_logs a WHERE a.user_id = u.id ORDER BY a.id DESC LIMIT 1) AS last_audit,
                    (SELECT a.created_at FROM audit_logs a WHERE a.user_id = u.id ORDER BY a.id DESC LIMIT 1) AS last_audit_at
             FROM users u
             LEFT JOIN user_roles ur ON ur.user_id = u.id
             LEFT JOIN roles r ON r.id = ur.role_id
             WHERE u.is_active = 1 AND u.deleted_at IS NULL' . $deptWhere . '
             GROUP BY u.id
             ORDER BY FIELD(SUBSTRING_INDEX(GROUP_CONCAT(r.slug), ",", 1), "kepala_bagian", "administrator", "pelaksana_humas", "pelaksana_it", "petugas_posko", "pengelola_logistik"), u.id ASC
             LIMIT 10',
            $deptParams
        );

        $customStatuses = [];
        $stRows = Database::fetchAll("SELECT setting_key, setting_value FROM settings WHERE setting_group = 'virtual_office'");
        foreach ($stRows as $sr) {
            $customStatuses[$sr['setting_key']] = json_decode((string) $sr['setting_value'], true) ?: [];
        }

        $staffEntities = [];
        foreach ($users as $u) {
            $uid = (int) $u['id'];
            $isHead = str_contains((string) $u['role_slugs'], 'kepala_bagian') || str_contains((string) $u['role_slugs'], 'administrator');
            $custom = $customStatuses['vo_status_user_' . $uid] ?? null;
            $isOnline = ($uid === Auth::id()) || (!empty($u['last_audit_at']) && (time() - strtotime((string) $u['last_audit_at'])) < 1800);

            // Real tasks for this user
            $userTasks = Database::fetchAll(
                "SELECT id, title, status, progress, priority FROM tasks
                 WHERE deleted_at IS NULL
                   AND (assigned_lead_id = ? OR id IN (SELECT task_id FROM task_assignments WHERE user_id = ?))
                 ORDER BY FIELD(status,'in_progress','review','todo','backlog','completed','cancelled'), updated_at DESC
                 LIMIT 10",
                [$uid, $uid]
            );

            $activeCount = 0;
            $doneCount = 0;
            $progressSum = 0;
            $workItems = [];
            $topActiveTitle = '';

            foreach ($userTasks as $tk) {
                $st = (string) $tk['status'];
                $prog = (int) $tk['progress'];
                if ($st === 'completed') {
                    $doneCount++;
                    $prog = 100;
                } elseif ($st !== 'cancelled') {
                    $activeCount++;
                    if ($topActiveTitle === '') {
                        $topActiveTitle = (string) $tk['title'];
                    }
                    if ($prog === 0) {
                        $prog = match ($st) {
                            'review' => 85,
                            'in_progress' => 50,
                            'todo' => 15,
                            default => 5,
                        };
                    }
                }
                if ($st !== 'cancelled') {
                    $progressSum += $prog;
                }
                if (count($workItems) < 3 && $st !== 'cancelled') {
                    $workItems[] = [
                        'title' => mb_substr((string) $tk['title'], 0, 52),
                        'status' => str_replace('_', ' ', $st),
                        'progress' => $prog,
                        'url' => url('/tasks/' . $tk['id']),
                    ];
                }
            }

            $totalValidTasks = $activeCount + $doneCount;
            $avgProgress = $totalValidTasks > 0 ? (int) round($progressSum / $totalValidTasks) : 0;
            $progressLabel = $totalValidTasks > 0
                ? "{$doneCount}/{$totalValidTasks} tugas selesai ({$activeCount} aktif)"
                : 'Belum ada tugas aktif';

            $bubble = $custom['text']
                ?? ($topActiveTitle !== '' ? mb_substr($topActiveTitle, 0, 44) : ($isHead ? 'Memantau operasional & arahan' : ($u['last_audit'] ? mb_substr((string) $u['last_audit'], 0, 44) : 'Aktif di workspace')));

            $staffEntities[] = [
                'id' => 'user-' . $uid,
                'user_id' => $uid,
                'type' => 'human',
                'is_head' => $isHead,
                'name' => $u['name'],
                'role' => $u['job_title'] ?: ($u['role_names'] ?: 'Staf Humas & Infokom'),
                'status' => $isOnline ? 'online' : 'away',
                'room' => $custom['room'] ?? ($isHead ? 'executive' : 'desk'),
                'bubble' => $bubble,
                'progress' => $avgProgress,
                'progress_label' => $progressLabel,
                'work_items' => $workItems,
                'last_active' => $u['last_audit_at'] ? format_date_id($u['last_audit_at'], true) : format_date_id($u['last_login_at'], true),
            ];
        }

        // 3. Live operational stats for HUD
        $hud = [
            'active_tasks' => (int) Database::fetchColumn("SELECT COUNT(*) FROM tasks WHERE deleted_at IS NULL AND status IN ('todo','in_progress','review')"),
            'pending_news' => (int) Database::fetchColumn("SELECT COUNT(*) FROM news WHERE deleted_at IS NULL AND status IN ('draft','review','revision')"),
            'upcoming_meetings' => (int) Database::fetchColumn("SELECT COUNT(*) FROM meetings WHERE meeting_date >= NOW() AND status != 'cancelled'"),
            'online_agents' => count($aiEntities),
        ];

        return [
            'ai_agents' => $aiEntities,
            'staff' => $staffEntities,
            'hud' => $hud,
            'server_time' => date('H:i:s') . ' WIB',
        ];
    }
}
