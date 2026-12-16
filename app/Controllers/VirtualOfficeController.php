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
        $state = $this->buildOfficeState();
        View::render('Dashboard/virtual_office', [
            'pageTitle' => 'Virtual Office — Live Isometric Floor',
            'activeMenu' => 'virtual-office',
            'breadcrumbs' => [
                ['label' => 'Command Center', 'url' => url('/')],
                ['label' => 'Virtual Office 2.5D', 'url' => url('/virtual-office')],
            ],
            'initialState' => $state,
        ]);
    }

    public function state(Request $request): void
    {
        Response::json(['success' => true, 'data' => $this->buildOfficeState()]);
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

    private function buildOfficeState(): array
    {
        // 1. Load 7 AI Staff Agents + latest usage activity
        $agents = Database::fetchAll(
            'SELECT a.id, a.slug, a.name, a.role_title, a.avatar_icon, a.accent_color, a.status,
                    (SELECT l.action_type FROM ai_usage_logs l WHERE l.agent_id = a.id ORDER BY l.id DESC LIMIT 1) AS last_action,
                    (SELECT l.created_at FROM ai_usage_logs l WHERE l.agent_id = a.id ORDER BY l.id DESC LIMIT 1) AS last_active_at,
                    (SELECT COUNT(*) FROM ai_usage_logs l WHERE l.agent_id = a.id) AS total_runs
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
            'chat' => 'Sedang berdiskusi di Chat Workspace',
            'orchestrator' => 'Berkolaborasi di AI Orchestrator',
            'newsroom_draft' => 'Menyusun draft berita Newsroom',
            'social_caption' => 'Menulis caption media sosial',
            'creative_concept' => 'Membuat konsep desain visual',
            'media_sentiment' => 'Menganalisis sentimen pemberitaan',
            'info_sitrep' => 'Mengolah Laporan Situasi (Sitrep)',
            'admin_draft' => 'Menyusun draft surat dinas',
            'meeting_assistant' => 'Meringkas notulen rapat',
            'executive_summary' => 'Menyusun ringkasan eksekutif',
        ];

        $aiEntities = [];
        foreach ($agents as $ag) {
            $recentActive = !empty($ag['last_active_at']) && (time() - strtotime((string) $ag['last_active_at'])) < 900;
            $activityText = $recentActive && !empty($ag['last_action'])
                ? ($actionLabels[$ag['last_action']] ?? 'Sedang memproses tugas AI')
                : ($defaultAiActivities[$ag['slug']] ?? 'Siaga bertugas');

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
                'total_runs' => (int) $ag['total_runs'],
                'last_active' => $ag['last_active_at'] ? format_date_id($ag['last_active_at'], true) : 'Standby',
                'chat_url' => url('/ai/chat?agent=' . $ag['slug']),
                'profile_url' => url('/ai/agent/' . $ag['slug']),
            ];
        }

        // 2. Load Real Human Staff + latest audit activity / custom VO status
        $users = Database::fetchAll(
            'SELECT u.id, u.name, u.job_title, u.last_login_at,
                    GROUP_CONCAT(r.slug) AS role_slugs,
                    GROUP_CONCAT(r.name SEPARATOR ", ") AS role_names,
                    (SELECT a.description FROM audit_logs a WHERE a.user_id = u.id ORDER BY a.id DESC LIMIT 1) AS last_audit,
                    (SELECT a.created_at FROM audit_logs a WHERE a.user_id = u.id ORDER BY a.id DESC LIMIT 1) AS last_audit_at
             FROM users u
             LEFT JOIN user_roles ur ON ur.user_id = u.id
             LEFT JOIN roles r ON r.id = ur.role_id
             WHERE u.is_active = 1 AND u.deleted_at IS NULL
             GROUP BY u.id
             ORDER BY FIELD(SUBSTRING_INDEX(GROUP_CONCAT(r.slug), ",", 1), "kepala_bagian", "administrator", "pelaksana_humas", "pelaksana_it", "petugas_posko", "pengelola_logistik"), u.id ASC
             LIMIT 10'
        );

        $customStatuses = [];
        $stRows = Database::fetchAll("SELECT setting_key, setting_value FROM settings WHERE setting_group = 'virtual_office'");
        foreach ($stRows as $sr) {
            $customStatuses[$sr['setting_key']] = json_decode((string) $sr['setting_value'], true) ?: [];
        }

        $staffEntities = [];
        foreach ($users as $u) {
            $isHead = str_contains((string) $u['role_slugs'], 'kepala_bagian') || str_contains((string) $u['role_slugs'], 'administrator');
            $custom = $customStatuses['vo_status_user_' . $u['id']] ?? null;
            $isOnline = ((int) $u['id'] === Auth::id()) || (!empty($u['last_audit_at']) && (time() - strtotime((string) $u['last_audit_at'])) < 1800);

            $bubble = $custom['text']
                ?? ($isHead ? 'Memantau operasional & arahan' : ($u['last_audit'] ? mb_substr((string) $u['last_audit'], 0, 48) : 'Aktif di workspace'));

            $staffEntities[] = [
                'id' => 'user-' . $u['id'],
                'user_id' => (int) $u['id'],
                'type' => 'human',
                'is_head' => $isHead,
                'name' => $u['name'],
                'role' => $u['job_title'] ?: ($u['role_names'] ?: 'Staf Humas & Infokom'),
                'status' => $isOnline ? 'online' : 'away',
                'room' => $custom['room'] ?? ($isHead ? 'executive' : 'desk'),
                'bubble' => $bubble,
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
