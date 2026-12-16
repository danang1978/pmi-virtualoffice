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
use App\Services\DocumentParserService;
use App\Services\RAGService;

final class KnowledgeBaseController
{
    public function index(Request $request): void
    {
        $userRoles = Auth::roleSlugs();
        $isAdmin = in_array('administrator', $userRoles, true);

        $allDocs = Database::fetchAll(
            'SELECT kb.*, u.name AS creator_name, (SELECT COUNT(*) FROM knowledge_chunks kc WHERE kc.knowledge_id = kb.id) AS chunk_count
             FROM knowledge_base kb
             LEFT JOIN users u ON u.id = kb.created_by
             WHERE kb.deleted_at IS NULL
             ORDER BY kb.updated_at DESC'
        );

        // Filter Knowledge Base visibility strictly by role
        $docs = [];
        foreach ($allDocs as $d) {
            if (!$isAdmin && !empty($d['access_roles'])) {
                $allowed = json_decode((string) $d['access_roles'], true);
                if (is_array($allowed) && !empty($allowed) && empty(array_intersect($userRoles, $allowed))) {
                    continue;
                }
            }
            $docs[] = $d;
        }

        $roles = Database::fetchAll('SELECT slug, name FROM roles ORDER BY id ASC');

        View::render('KnowledgeBase/index', [
            'pageTitle' => 'Knowledge Base & RAG Internal PMI',
            'activeMenu' => 'knowledge-base',
            'breadcrumbs' => [['label' => 'Knowledge Base (RAG)', 'url' => url('/knowledge-base')]],
            'docs' => $docs,
            'roles' => $roles,
        ]);
    }

    public function store(Request $request): void
    {
        $title = trim((string) $request->input('title', ''));
        $content = trim((string) $request->input('content', ''));
        if ($title === '') {
            flash('error', 'Judul dokumen Knowledge Base wajib diisi.');
            Response::redirect('/knowledge-base');
        }

        $filePath = null;
        $fileName = null;
        if (!empty($request->files['kb_file']['tmp_name'])) {
            try {
                $up = Uploader::upload($request->files['kb_file'], 'documents/kb', 'documents', false);
                $filePath = $up['file_path'];
                $fileName = $up['original_name'];
                $extracted = DocumentParserService::extractText($up['full_path'], $up['mime_type']);
                if ($extracted !== '') {
                    $content = $content === '' ? $extracted : $content . "\n\n" . $extracted;
                }
            } catch (\Throwable $e) {
                flash('error', 'Upload file Knowledge Base gagal: ' . $e->getMessage());
                Response::redirect('/knowledge-base');
            }
        }

        $accessRoles = $request->body['access_roles'] ?? [];
        $id = Database::insert('knowledge_base', [
            'category' => trim((string) $request->input('category', 'SOP')),
            'title' => $title,
            'summary' => trim((string) $request->input('summary', '')),
            'content' => $content,
            'file_path' => $filePath,
            'file_name' => $fileName,
            'version' => trim((string) $request->input('version', '1.0')),
            'access_roles' => !empty($accessRoles) ? json_encode(array_values($accessRoles)) : null,
            'created_by' => Auth::id(),
        ]);

        $chunks = RAGService::indexKnowledgeItem($id, $content);
        AuditLogger::log('kb_created', 'knowledge_base', 'knowledge_base', (string) $id, "Menambahkan dokumen KB '{$title}' ({$chunks} RAG chunks)");
        flash('success', "Dokumen Knowledge Base berhasil disimpan & diindeks ke RAG ({$chunks} bagian).");
        Response::redirect('/knowledge-base');
    }

    public function askRag(Request $request): void
    {
        $question = trim((string) $request->input('question', ''));
        if ($question === '') {
            Response::json(['success' => false, 'message' => 'Pertanyaan wajib diisi.'], 422);
        }
        $res = AIGatewayService::chat($question, null, [], ['action_type' => 'kb_rag_qa', 'use_rag' => true]);
        Response::json($res);
    }

    public function delete(Request $request): void
    {
        $id = (int) $request->param('id');
        Database::update('knowledge_base', ['deleted_at' => date('Y-m-d H:i:s')], 'id = ?', [$id]);
        Database::execute('DELETE FROM knowledge_chunks WHERE knowledge_id = ?', [$id]);
        AuditLogger::log('kb_deleted', 'knowledge_base', 'knowledge_base', (string) $id, "Menghapus dokumen KB #{$id}");
        flash('success', 'Dokumen Knowledge Base dihapus.');
        Response::redirect('/knowledge-base');
    }
}
