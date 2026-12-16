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
use App\Services\AIGatewayService;
use App\Services\EofficeAgendaSyncService;

final class MeetingsController
{
    public function index(Request $request): void
    {
        EofficeAgendaSyncService::ensureFresh(30);

        $agendas = Database::fetchAll(
            'SELECT a.*, u.name AS pic_name FROM agendas a LEFT JOIN users u ON u.id = a.pic_user_id ORDER BY a.start_datetime DESC LIMIT 60'
        );
        $meetings = Database::fetchAll(
            'SELECT m.*, u.name AS organizer_name,
                    (SELECT COUNT(*) FROM meeting_actions ma WHERE ma.meeting_id = m.id) AS actions_count
             FROM meetings m LEFT JOIN users u ON u.id = m.organizer_id
             ORDER BY m.meeting_date DESC LIMIT 40'
        );
        $users = Database::fetchAll('SELECT id, name FROM users WHERE is_active = 1 AND deleted_at IS NULL ORDER BY name ASC');
        $eofficeLastSync = Database::fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'eoffice_agenda_last_sync' LIMIT 1");

        View::render('Meetings/index', [
            'pageTitle' => 'Agenda & Meeting Management',
            'activeMenu' => 'meetings',
            'breadcrumbs' => [['label' => 'Agenda & Meetings', 'url' => url('/meetings')]],
            'agendas' => $agendas,
            'meetings' => $meetings,
            'users' => $users,
            'eofficeConfigured' => EofficeAgendaSyncService::isConfigured(),
            'eofficeLastSync' => $eofficeLastSync,
        ]);
    }

    public function syncEoffice(Request $request): void
    {
        $res = EofficeAgendaSyncService::sync();
        flash($res['success'] ? 'success' : 'error', $res['message']);
        Response::redirect('/meetings');
    }

    public function show(Request $request): void
    {
        $id = (int) $request->param('id');
        $meeting = Database::fetch('SELECT m.*, u.name AS organizer_name FROM meetings m LEFT JOIN users u ON u.id = m.organizer_id WHERE m.id = ?', [$id]);
        if (!$meeting) {
            Response::html(View::renderError(404, 'Rapat tidak ditemukan.'), 404);
        }
        $minutes = Database::fetch('SELECT * FROM meeting_minutes WHERE meeting_id = ? ORDER BY id DESC LIMIT 1', [$id]);
        $actions = Database::fetchAll('SELECT ma.*, u.name AS pic_name FROM meeting_actions ma LEFT JOIN users u ON u.id = ma.pic_user_id WHERE ma.meeting_id = ? ORDER BY ma.id ASC', [$id]);
        $users = Database::fetchAll('SELECT id, name FROM users WHERE is_active = 1 AND deleted_at IS NULL ORDER BY name ASC');

        View::render('Meetings/detail', [
            'pageTitle' => $meeting['title'],
            'activeMenu' => 'meetings',
            'breadcrumbs' => [
                ['label' => 'Agenda & Meetings', 'url' => url('/meetings')],
                ['label' => 'Detail Rapat', 'url' => url('/meetings/' . $id)],
            ],
            'meeting' => $meeting,
            'minutes' => $minutes,
            'actions' => $actions,
            'users' => $users,
        ]);
    }

    public function storeAgenda(Request $request): void
    {
        $title = trim((string) $request->input('title', ''));
        $start = (string) $request->input('start_datetime', '');
        if ($title === '' || $start === '') {
            flash('error', 'Judul dan waktu mulai agenda wajib diisi.');
            Response::redirect('/meetings');
        }
        $id = Database::insert('agendas', [
            'title' => $title,
            'category' => trim((string) $request->input('category', 'Kegiatan')),
            'description' => trim((string) $request->input('description', '')),
            'start_datetime' => $start,
            'end_datetime' => $request->input('end_datetime') ?: null,
            'location' => trim((string) $request->input('location', '')),
            'pic_user_id' => (int) $request->input('pic_user_id', Auth::id()) ?: null,
            'created_by' => Auth::id(),
        ]);
        AuditLogger::log('agenda_created', 'meetings', 'agenda', (string) $id, "Menambahkan agenda: {$title}");
        flash('success', 'Agenda kegiatan berhasil ditambahkan.');
        Response::redirect('/meetings');
    }

    public function storeMeeting(Request $request): void
    {
        $title = trim((string) $request->input('title', ''));
        $date = (string) $request->input('meeting_date', '');
        if ($title === '' || $date === '') {
            flash('error', 'Judul dan jadwal rapat wajib diisi.');
            Response::redirect('/meetings');
        }

        $materialPath = null;
        if (!empty($request->files['material_file']['tmp_name'])) {
            $up = Uploader::upload($request->files['material_file'], 'documents/meetings', 'all', false);
            $materialPath = $up['file_path'];
        }

        $id = Database::insert('meetings', [
            'title' => $title,
            'meeting_date' => $date,
            'room_or_link' => trim((string) $request->input('room_or_link', '')),
            'agenda_notes' => trim((string) $request->input('agenda_notes', '')),
            'participants' => json_encode($request->body['participants'] ?? []),
            'material_path' => $materialPath,
            'recording_consent' => isset($request->body['recording_consent']) ? 1 : 0,
            'organizer_id' => Auth::id(),
        ]);

        AuditLogger::log('meeting_created', 'meetings', 'meeting', (string) $id, "Menjadwalkan rapat: {$title}");
        flash('success', 'Jadwal rapat berhasil dibuat.');
        Response::redirect('/meetings/' . $id);
    }

    public function saveMinutes(Request $request): void
    {
        $id = (int) $request->param('id');
        $exists = Database::fetch('SELECT id FROM meeting_minutes WHERE meeting_id = ?', [$id]);
        $data = [
            'meeting_id' => $id,
            'transcript' => trim((string) $request->input('transcript', '')),
            'summary' => trim((string) $request->input('summary', '')),
            'decisions' => trim((string) $request->input('decisions', '')),
            'ai_generated' => (int) $request->input('ai_generated', 0),
            'created_by' => Auth::id(),
        ];
        if ($exists) {
            Database::update('meeting_minutes', $data, 'id = ?', [(int) $exists['id']]);
        } else {
            Database::insert('meeting_minutes', $data);
        }
        AuditLogger::log('meeting_minutes_saved', 'meetings', 'meeting', (string) $id, "Menyimpan notulen rapat #{$id}");
        flash('success', 'Notulen dan keputusan rapat berhasil disimpan.');
        Response::redirect('/meetings/' . $id);
    }

    public function addAction(Request $request): void
    {
        $id = (int) $request->param('id');
        $item = trim((string) $request->input('action_item', ''));
        $pic = (int) $request->input('pic_user_id', 0) ?: null;
        $due = $request->input('due_date') ?: null;
        if ($item !== '') {
            $linkedTaskId = null;
            if (!empty($request->body['create_task'])) {
                $linkedTaskId = Database::insert('tasks', [
                    'title' => '[Tindak Lanjut Rapat] ' . $item,
                    'priority' => 'medium',
                    'status' => 'todo',
                    'due_date' => $due ? $due . ' 17:00:00' : null,
                    'source_module' => 'meetings',
                    'source_id' => $id,
                    'created_by' => Auth::id(),
                    'assigned_lead_id' => $pic ?: Auth::id(),
                ]);
            }
            Database::insert('meeting_actions', [
                'meeting_id' => $id,
                'action_item' => $item,
                'pic_user_id' => $pic,
                'due_date' => $due,
                'linked_task_id' => $linkedTaskId,
            ]);
            flash('success', 'Tindak lanjut rapat berhasil ditambahkan.');
        }
        Response::redirect('/meetings/' . $id);
    }

    public function summarizeAi(Request $request): void
    {
        $id = (int) $request->param('id');
        $transcript = trim((string) $request->input('transcript', ''));
        if ($transcript === '') {
            Response::json(['success' => false, 'message' => 'Masukkan catatan atau transkrip rapat terlebih dahulu.'], 422);
        }
        $agent = Database::fetch("SELECT * FROM ai_agents WHERE slug = 'ai-secretary' LIMIT 1");
        $prompt = "Sebagai AI Meeting Assistant PMI Provinsi Jawa Tengah, olah catatan/transkrip rapat berikut menjadi:\n1. RINGKASAN RAPAT\n2. KEPUTUSAN RAPAT\n3. DAFTAR TINDAK LANJUT (Action Items + usulan PIC & tenggat)\n\nTranskrip/Catatan:\n{$transcript}";
        $res = AIGatewayService::chat($prompt, $agent, [], ['action_type' => 'meeting_assistant']);
        Response::json($res);
    }
}
