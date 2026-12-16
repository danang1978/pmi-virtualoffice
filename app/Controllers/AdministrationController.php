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
use App\Services\AutomationService;
use App\Services\DocumentParserService;
use App\Services\NotificationService;

final class AdministrationController
{
    public function index(Request $request): void
    {
        $incoming = Database::fetchAll(
            'SELECT l.*, u.name AS disposed_to_name FROM incoming_letters l LEFT JOIN users u ON u.id = l.disposition_to WHERE l.deleted_at IS NULL ORDER BY l.received_date DESC, l.id DESC LIMIT 50'
        );
        $outgoing = Database::fetchAll(
            'SELECT l.*, u.name AS creator_name FROM outgoing_letters l LEFT JOIN users u ON u.id = l.created_by WHERE l.deleted_at IS NULL ORDER BY l.letter_date DESC, l.id DESC LIMIT 50'
        );
        $memos = Database::fetchAll(
            'SELECT m.*, u.name AS creator_name FROM office_memos m LEFT JOIN users u ON u.id = m.created_by ORDER BY m.id DESC LIMIT 40'
        );
        $documents = Database::fetchAll(
            'SELECT d.*, c.name AS category_name FROM documents d LEFT JOIN document_categories c ON c.id = d.category_id WHERE d.deleted_at IS NULL ORDER BY d.created_at DESC LIMIT 40'
        );
        $users = Database::fetchAll('SELECT id, name FROM users WHERE is_active = 1 AND deleted_at IS NULL ORDER BY name ASC');
        $docCats = Database::fetchAll('SELECT * FROM document_categories ORDER BY name ASC');

        View::render('Administration/index', [
            'pageTitle' => 'Administrasi Perkantoran & Arsip Digital',
            'activeMenu' => 'administration',
            'breadcrumbs' => [['label' => 'Administration', 'url' => url('/administration')]],
            'incoming' => $incoming,
            'outgoing' => $outgoing,
            'memos' => $memos,
            'documents' => $documents,
            'users' => $users,
            'docCats' => $docCats,
        ]);
    }

    public function storeIncoming(Request $request): void
    {
        $num = trim((string) $request->input('letter_number', ''));
        $sender = trim((string) $request->input('sender', ''));
        $subject = trim((string) $request->input('subject', ''));
        if ($num === '' || $sender === '' || $subject === '') {
            flash('error', 'Nomor surat, pengirim, dan perihal wajib diisi.');
            Response::redirect('/administration');
        }

        $filePath = null;
        if (!empty($request->files['letter_file']['tmp_name'])) {
            $up = Uploader::upload($request->files['letter_file'], 'documents/letters', 'all', false);
            $filePath = $up['file_path'];
        }

        $dispTo = (int) $request->input('disposition_to', 0) ?: null;
        $id = Database::insert('incoming_letters', [
            'letter_number' => $num,
            'received_date' => $request->input('received_date') ?: date('Y-m-d'),
            'letter_date' => $request->input('letter_date') ?: null,
            'sender' => $sender,
            'subject' => $subject,
            'priority' => (string) $request->input('priority', 'biasa'),
            'disposition_notes' => trim((string) $request->input('disposition_notes', '')),
            'disposition_to' => $dispTo,
            'status' => $dispTo ? 'disposed' : 'received',
            'file_path' => $filePath,
            'created_by' => Auth::id(),
        ]);

        NotificationService::notifyRole('kepala_bagian', 'incoming_letter', 'Surat Masuk Baru', "Dari {$sender}: {$subject} ({$num})", url('/administration'), true);
        if ($dispTo) {
            NotificationService::send($dispTo, 'disposition', 'Disposisi Surat Masuk', "Anda menerima disposisi surat {$num}: {$subject}", url('/administration'), true);
        }
        AutomationService::trigger('letter.incoming', ['letter_id' => $id, 'number' => $num, 'sender' => $sender, 'subject' => $subject]);
        AuditLogger::log('incoming_letter_created', 'administration', 'incoming_letter', (string) $id, "Mencatat surat masuk {$num}");

        flash('success', 'Surat masuk berhasil dicatat.');
        Response::redirect('/administration');
    }

    public function storeOutgoing(Request $request): void
    {
        $num = trim((string) $request->input('letter_number', ''));
        $recipient = trim((string) $request->input('recipient', ''));
        $subject = trim((string) $request->input('subject', ''));
        if ($num === '' || $recipient === '' || $subject === '') {
            flash('error', 'Nomor surat, tujuan, dan perihal wajib diisi.');
            Response::redirect('/administration');
        }

        $id = Database::insert('outgoing_letters', [
            'letter_number' => $num,
            'letter_date' => $request->input('letter_date') ?: date('Y-m-d'),
            'recipient' => $recipient,
            'subject' => $subject,
            'body_draft' => trim((string) $request->input('body_draft', '')),
            'status' => 'draft',
            'created_by' => Auth::id(),
        ]);

        AuditLogger::log('outgoing_letter_created', 'administration', 'outgoing_letter', (string) $id, "Membuat draft surat keluar {$num}");
        flash('success', 'Draft surat keluar berhasil disimpan.');
        Response::redirect('/administration');
    }

    public function storeMemo(Request $request): void
    {
        $title = trim((string) $request->input('title', ''));
        $content = trim((string) $request->input('content', ''));
        if ($title === '' || $content === '') {
            flash('error', 'Judul dan isi nota dinas/pengajuan wajib diisi.');
            Response::redirect('/administration');
        }
        $id = Database::insert('office_memos', [
            'memo_type' => (string) $request->input('memo_type', 'nota_dinas'),
            'memo_number' => trim((string) $request->input('memo_number', '')),
            'title' => $title,
            'recipient' => trim((string) $request->input('recipient', '')),
            'content' => $content,
            'created_by' => Auth::id(),
        ]);
        AuditLogger::log('office_memo_created', 'administration', 'office_memo', (string) $id, "Membuat dokumen administrasi: {$title}");
        flash('success', 'Nota dinas / dokumen administrasi berhasil disimpan.');
        Response::redirect('/administration');
    }

    public function storeDocument(Request $request): void
    {
        $title = trim((string) $request->input('title', ''));
        if ($title === '' || empty($request->files['doc_file']['tmp_name'])) {
            flash('error', 'Judul dan file arsip wajib diisi.');
            Response::redirect('/administration');
        }
        try {
            $up = Uploader::upload($request->files['doc_file'], 'documents/archive', 'all', false);
            $text = DocumentParserService::extractText($up['full_path'], $up['mime_type']);
            $id = Database::insert('documents', [
                'category_id' => (int) $request->input('category_id', 0) ?: null,
                'title' => $title,
                'document_number' => trim((string) $request->input('document_number', '')),
                'description' => trim((string) $request->input('description', '')),
                'file_path' => $up['file_path'],
                'file_name' => $up['original_name'],
                'mime_type' => $up['mime_type'],
                'file_size' => $up['file_size'],
                'extracted_text' => $text ?: null,
                'uploaded_by' => Auth::id(),
            ]);
            AuditLogger::log('document_archived', 'administration', 'document', (string) $id, "Mengunggah arsip digital: {$title}");
            flash('success', 'Dokumen berhasil diarsipkan.');
        } catch (\Throwable $e) {
            flash('error', 'Upload arsip gagal: ' . $e->getMessage());
        }
        Response::redirect('/administration');
    }

    public function draftWithAi(Request $request): void
    {
        $docType = (string) $request->input('doc_type', 'surat_keluar');
        $instruction = trim((string) $request->input('instruction', ''));
        if ($instruction === '') {
            Response::json(['success' => false, 'message' => 'Instruksi draft wajib diisi.'], 422);
        }
        $agent = Database::fetch("SELECT * FROM ai_agents WHERE slug = 'ai-secretary' LIMIT 1");
        $res = AIGatewayService::chat("Susun draft {$docType} resmi Bagian Humas dan Infokom PMI Provinsi Jawa Tengah berdasarkan instruksi: {$instruction}", $agent, [], ['action_type' => 'admin_draft', 'use_rag' => true]);
        Response::json($res);
    }
}
