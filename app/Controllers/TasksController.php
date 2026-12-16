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
use App\Services\AutomationService;
use App\Services\NotificationService;

final class TasksController
{
    public function index(Request $request): void
    {
        $viewMode = (string) $request->input('view', 'kanban');
        $tasks = Database::fetchAll(
            'SELECT t.*, u.name AS lead_name FROM tasks t LEFT JOIN users u ON u.id = t.assigned_lead_id WHERE t.deleted_at IS NULL ORDER BY FIELD(t.priority,"urgent","high","medium","low"), t.due_date ASC'
        );
        $users = Database::fetchAll('SELECT id, name, job_title FROM users WHERE is_active = 1 AND deleted_at IS NULL ORDER BY name ASC');

        $grouped = ['backlog' => [], 'todo' => [], 'in_progress' => [], 'review' => [], 'completed' => []];
        foreach ($tasks as $t) {
            if (isset($grouped[$t['status']])) {
                $grouped[$t['status']][] = $t;
            }
        }

        View::render('Tasks/index', [
            'pageTitle' => 'Task Management',
            'activeMenu' => 'tasks',
            'breadcrumbs' => [['label' => 'Task Management', 'url' => url('/tasks')]],
            'tasks' => $tasks,
            'grouped' => $grouped,
            'users' => $users,
            'viewMode' => $viewMode,
        ]);
    }

    public function show(Request $request): void
    {
        $id = (int) $request->param('id');
        $task = Database::fetch(
            'SELECT t.*, u.name AS lead_name, c.name AS creator_name FROM tasks t LEFT JOIN users u ON u.id = t.assigned_lead_id LEFT JOIN users c ON c.id = t.created_by WHERE t.id = ? AND t.deleted_at IS NULL',
            [$id]
        );
        if (!$task) {
            Response::html(View::renderError(404, 'Tugas tidak ditemukan.'), 404);
        }

        $checklists = Database::fetchAll('SELECT * FROM task_checklists WHERE task_id = ? ORDER BY sort_order ASC, id ASC', [$id]);
        $comments = Database::fetchAll('SELECT tc.*, u.name AS user_name FROM task_comments tc INNER JOIN users u ON u.id = tc.user_id WHERE tc.task_id = ? ORDER BY tc.id DESC', [$id]);
        $attachments = Database::fetchAll('SELECT * FROM task_attachments WHERE task_id = ? ORDER BY id DESC', [$id]);
        $members = Database::fetchAll('SELECT u.id, u.name FROM task_assignments ta INNER JOIN users u ON u.id = ta.user_id WHERE ta.task_id = ?', [$id]);

        View::render('Tasks/detail', [
            'pageTitle' => $task['title'],
            'activeMenu' => 'tasks',
            'breadcrumbs' => [
                ['label' => 'Task Management', 'url' => url('/tasks')],
                ['label' => 'Detail Tugas', 'url' => url('/tasks/' . $id)],
            ],
            'task' => $task,
            'checklists' => $checklists,
            'comments' => $comments,
            'attachments' => $attachments,
            'members' => $members,
        ]);
    }

    public function store(Request $request): void
    {
        $title = trim((string) $request->input('title', ''));
        if ($title === '') {
            flash('error', 'Judul tugas wajib diisi.');
            Response::redirect('/tasks');
        }

        $leadId = (int) $request->input('assigned_lead_id', Auth::id());
        $id = Database::insert('tasks', [
            'title' => $title,
            'description' => trim((string) $request->input('description', '')),
            'priority' => (string) $request->input('priority', 'medium'),
            'status' => (string) $request->input('status', 'todo'),
            'start_date' => $request->input('start_date') ?: date('Y-m-d'),
            'due_date' => $request->input('due_date') ?: null,
            'created_by' => Auth::id(),
            'assigned_lead_id' => $leadId ?: Auth::id(),
        ]);

        $teamIds = $request->body['team_ids'] ?? [];
        if (is_array($teamIds)) {
            foreach ($teamIds as $uid) {
                Database::execute('INSERT IGNORE INTO task_assignments (task_id, user_id) VALUES (?, ?)', [$id, (int) $uid]);
            }
        }

        if ($leadId > 0) {
            NotificationService::send($leadId, 'task_assigned', 'Tugas Baru Ditugaskan', "Anda ditugaskan sebagai penanggung jawab: {$title}", url('/tasks/' . $id), true);
        }
        AutomationService::trigger('task.created', ['task_id' => $id, 'title' => $title, 'lead_id' => $leadId]);
        AuditLogger::log('task_created', 'tasks', 'task', (string) $id, "Membuat tugas: {$title}");

        flash('success', 'Tugas baru berhasil dibuat.');
        Response::redirect('/tasks/' . $id);
    }

    public function updateStatus(Request $request): void
    {
        $id = (int) $request->param('id');
        $status = (string) $request->input('status', 'todo');
        $upd = ['status' => $status];
        if ($status === 'completed') {
            $upd['completed_at'] = date('Y-m-d H:i:s');
            $upd['progress'] = 100;
        }
        Database::update('tasks', $upd, 'id = ?', [$id]);
        AuditLogger::log('task_status_changed', 'tasks', 'task', (string) $id, "Status tugas #{$id} diubah menjadi {$status}");

        if ($request->isAjax()) {
            Response::json(['success' => true, 'status' => $status]);
        }
        flash('success', 'Status tugas diperbarui.');
        Response::redirect('/tasks/' . $id);
    }

    public function addChecklist(Request $request): void
    {
        $id = (int) $request->param('id');
        $text = trim((string) $request->input('item_text', ''));
        if ($text !== '') {
            Database::insert('task_checklists', ['task_id' => $id, 'item_text' => $text]);
        }
        Response::redirect('/tasks/' . $id);
    }

    public function toggleChecklist(Request $request): void
    {
        $chkId = (int) $request->param('chkId');
        $row = Database::fetch('SELECT * FROM task_checklists WHERE id = ?', [$chkId]);
        if ($row) {
            $next = $row['is_done'] ? 0 : 1;
            Database::update('task_checklists', ['is_done' => $next], 'id = ?', [$chkId]);
            $total = (int) Database::fetchColumn('SELECT COUNT(*) FROM task_checklists WHERE task_id = ?', [(int) $row['task_id']]);
            $done = (int) Database::fetchColumn('SELECT COUNT(*) FROM task_checklists WHERE task_id = ? AND is_done = 1', [(int) $row['task_id']]);
            $progress = $total > 0 ? (int) round(($done / $total) * 100) : 0;
            Database::update('tasks', ['progress' => $progress], 'id = ?', [(int) $row['task_id']]);
            Response::json(['success' => true, 'is_done' => $next, 'progress' => $progress]);
        }
        Response::json(['success' => false], 404);
    }

    public function addComment(Request $request): void
    {
        $id = (int) $request->param('id');
        $comment = trim((string) $request->input('comment', ''));
        if ($comment !== '') {
            Database::insert('task_comments', ['task_id' => $id, 'user_id' => Auth::id(), 'comment' => $comment]);
            AuditLogger::log('task_commented', 'tasks', 'task', (string) $id, "Menambahkan komentar pada tugas #{$id}");
        }
        Response::redirect('/tasks/' . $id);
    }

    public function uploadAttachment(Request $request): void
    {
        $id = (int) $request->param('id');
        if (!empty($request->files['attachment']['tmp_name'])) {
            try {
                $up = Uploader::upload($request->files['attachment'], 'documents/tasks', 'all', false);
                Database::insert('task_attachments', [
                    'task_id' => $id,
                    'file_name' => $up['original_name'],
                    'file_path' => $up['file_path'],
                    'mime_type' => $up['mime_type'],
                    'file_size' => $up['file_size'],
                    'uploaded_by' => Auth::id(),
                ]);
                flash('success', 'Lampiran tugas berhasil diunggah.');
            } catch (\Throwable $e) {
                flash('error', 'Upload lampiran gagal: ' . $e->getMessage());
            }
        }
        Response::redirect('/tasks/' . $id);
    }

    public function delete(Request $request): void
    {
        $id = (int) $request->param('id');
        Database::update('tasks', ['deleted_at' => date('Y-m-d H:i:s')], 'id = ?', [$id]);
        AuditLogger::log('task_deleted', 'tasks', 'task', (string) $id, "Menghapus tugas #{$id}");
        flash('success', 'Tugas berhasil dihapus.');
        Response::redirect('/tasks');
    }
}
