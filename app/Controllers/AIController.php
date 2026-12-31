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
use App\Services\AIOrchestratorService;
use App\Services\DocumentParserService;
use App\Services\ExportService;
use App\Services\NewsSearchService;

final class AIController
{
    public function office(Request $request): void
    {
        $agents = Database::fetchAll(
            'SELECT a.*, m.display_name AS model_name,
                    (SELECT COUNT(*) FROM ai_usage_logs l WHERE l.agent_id = a.id) AS total_runs,
                    (SELECT COALESCE(SUM(total_tokens), 0) FROM ai_usage_logs l WHERE l.agent_id = a.id) AS total_tokens
             FROM ai_agents a
             LEFT JOIN ai_models m ON m.id = a.model_id
             WHERE a.is_active = 1
             ORDER BY a.id ASC'
        );

        View::render('AI/office', [
            'pageTitle' => 'AI Staff Office',
            'activeMenu' => 'ai-office',
            'breadcrumbs' => [['label' => 'AI Staff Office', 'url' => url('/ai/office')]],
            'agents' => $agents,
        ]);
    }

    public function agentProfile(Request $request): void
    {
        $slug = (string) $request->param('slug');
        $agent = Database::fetch(
            'SELECT a.*, m.display_name AS model_name
             FROM ai_agents a
             LEFT JOIN ai_models m ON m.id = a.model_id
             WHERE a.slug = ? AND a.is_active = 1',
            [$slug]
        );
        if (!$agent) {
            Response::html(View::renderError(404, 'AI Agent tidak ditemukan.'), 404);
        }

        // Enforce agent permission for built-in agents; custom agents require ai.use
        $permConfig = require BASE_PATH . '/config/permissions.php';
        $permSlug = 'ai.' . str_replace('-', '_', preg_replace('/^ai-/', '', $slug));
        if (isset($permConfig[$permSlug]) && !Auth::can($permSlug) && !Auth::hasRole('administrator')) {
            Response::html(View::renderError(403, 'Role Anda tidak memiliki izin untuk mengakses ' . $agent['name']), 403);
        }

        $recentConvs = Database::fetchAll(
            "SELECT c.*,
                    (SELECT m.id FROM ai_messages m WHERE m.conversation_id = c.id AND m.sender_type = 'assistant' ORDER BY m.id DESC LIMIT 1) AS last_msg_id
             FROM ai_conversations c
             WHERE c.agent_id = ? AND c.user_id = ? AND c.deleted_at IS NULL
             ORDER BY c.updated_at DESC LIMIT 10",
            [(int) $agent['id'], Auth::id()]
        );

        $usageStats = Database::fetch(
            'SELECT COUNT(*) AS runs, COALESCE(SUM(total_tokens), 0) AS tokens, COALESCE(AVG(latency_ms), 0) AS avg_ms
             FROM ai_usage_logs WHERE agent_id = ?',
            [(int) $agent['id']]
        );

        View::render('AI/agent_profile', [
            'pageTitle' => $agent['name'],
            'activeMenu' => 'agent-' . $slug,
            'breadcrumbs' => [
                ['label' => 'AI Staff Office', 'url' => url('/ai/office')],
                ['label' => $agent['name'], 'url' => url('/ai/agent/' . $slug)],
            ],
            'agent' => $agent,
            'templates' => json_decode((string) ($agent['prompt_templates'] ?? '[]'), true) ?: [],
            'recentConvs' => $recentConvs,
            'usageStats' => $usageStats,
        ]);
    }

    public function chat(Request $request): void
    {
        $userId = Auth::id();
        $agentSlug = trim((string) $request->input('agent', ''));
        $convId = (int) $request->input('conversation_id', 0);
        $search = trim((string) $request->input('q', ''));

        $agents = Database::fetchAll('SELECT * FROM ai_agents WHERE is_active = 1 ORDER BY id ASC');
        $selectedAgent = null;
        if ($agentSlug !== '') {
            foreach ($agents as $ag) {
                if ($ag['slug'] === $agentSlug) {
                    $selectedAgent = $ag;
                    break;
                }
            }
        }

        $convSql = 'SELECT c.*, a.name AS agent_name, a.slug AS agent_slug FROM ai_conversations c
                    LEFT JOIN ai_agents a ON a.id = c.agent_id
                    WHERE c.user_id = ? AND c.deleted_at IS NULL';
        $convParams = [$userId];
        if ($search !== '') {
            $convSql .= ' AND c.title LIKE ?';
            $convParams[] = "%{$search}%";
        }
        $convSql .= ' ORDER BY c.updated_at DESC LIMIT 30';
        $conversations = Database::fetchAll($convSql, $convParams);

        $activeConv = null;
        $messages = [];
        if ($convId > 0) {
            $activeConv = Database::fetch('SELECT * FROM ai_conversations WHERE id = ? AND user_id = ? AND deleted_at IS NULL', [$convId, $userId]);
            if ($activeConv) {
                $messages = Database::fetchAll(
                    'SELECT m.*, a.name AS agent_name FROM ai_messages m LEFT JOIN ai_agents a ON a.id = m.agent_id WHERE m.conversation_id = ? ORDER BY m.id ASC',
                    [$convId]
                );
                if (!$selectedAgent && !empty($activeConv['agent_id'])) {
                    foreach ($agents as $ag) {
                        if ((int) $ag['id'] === (int) $activeConv['agent_id']) {
                            $selectedAgent = $ag;
                            break;
                        }
                    }
                }
            }
        }

        View::render('AI/chat', [
            'pageTitle' => 'AI Chat Workspace',
            'activeMenu' => 'ai-chat',
            'breadcrumbs' => [
                ['label' => 'AI Staff Office', 'url' => url('/ai/office')],
                ['label' => 'AI Chat Workspace', 'url' => url('/ai/chat')],
            ],
            'agents' => $agents,
            'selectedAgent' => $selectedAgent,
            'conversations' => $conversations,
            'activeConv' => $activeConv,
            'messages' => $messages,
            'search' => $search,
        ]);
    }

    public function sendMessage(Request $request): void
    {
        $userId = Auth::id();
        $message = trim((string) $request->input('message', ''));
        $agentId = (int) $request->input('agent_id', 0);
        $convId = (int) $request->input('conversation_id', 0);
        $useRag = filter_var($request->input('use_rag', false), FILTER_VALIDATE_BOOLEAN);

        if ($message === '') {
            Response::json(['success' => false, 'message' => 'Pesan tidak boleh kosong.'], 422);
        }

        $agent = null;
        if ($agentId > 0) {
            $agent = Database::fetch('SELECT * FROM ai_agents WHERE id = ? AND is_active = 1', [$agentId]);
        }

        if ($convId > 0) {
            $conv = Database::fetch('SELECT * FROM ai_conversations WHERE id = ? AND user_id = ? AND deleted_at IS NULL', [$convId, $userId]);
            if (!$conv) {
                $convId = 0;
            }
        }

        if ($convId === 0) {
            $convId = Database::insert('ai_conversations', [
                'user_id' => $userId,
                'agent_id' => $agent ? (int) $agent['id'] : null,
                'title' => mb_substr($message, 0, 100),
            ]);
        }

        // Optional file upload (PDF, DOCX, XLSX, TXT, JPG, PNG)
        $attachmentsMeta = [];
        $docContext = '';
        $imageBase64 = null;
        $imageMime = 'image/jpeg';

        if (!empty($request->files['attachment']['tmp_name'])) {
            try {
                $up = Uploader::upload($request->files['attachment'], 'documents/ai_uploads', 'all', false);
                $attachmentsMeta[] = [
                    'name' => $up['original_name'],
                    'path' => $up['file_path'],
                    'mime' => $up['mime_type'],
                ];
                if (str_starts_with($up['mime_type'], 'image/')) {
                    $imageBase64 = base64_encode((string) file_get_contents($up['full_path']));
                    $imageMime = $up['mime_type'];
                }
                $extracted = DocumentParserService::extractText($up['full_path'], $up['mime_type']);
                if ($extracted !== '') {
                    $docContext = "File: {$up['original_name']}\n" . $extracted;
                }
            } catch (\Throwable $e) {
                Response::json(['success' => false, 'message' => 'Upload lampiran gagal: ' . $e->getMessage()], 422);
            }
        }

        $history = Database::fetchAll(
            'SELECT sender_type, content FROM ai_messages WHERE conversation_id = ? ORDER BY id ASC LIMIT 12',
            [$convId]
        );

        Database::insert('ai_messages', [
            'conversation_id' => $convId,
            'sender_type' => 'user',
            'content' => $message,
            'attachments' => !empty($attachmentsMeta) ? json_encode($attachmentsMeta) : null,
        ]);

        if (NewsSearchService::isNewsOrIncidentQuery($message)) {
            $sq = NewsSearchService::extractSearchQuery($message);
            $newsResults = NewsSearchService::search($sq, 8);
            $docContext .= NewsSearchService::formatContextForAI($sq, $newsResults);
        }

        $aiRes = AIGatewayService::chat($message, $agent, $history, [
            'action_type' => 'chat',
            'use_rag' => $useRag,
            'document_context' => $docContext,
            'image_base64' => $imageBase64,
            'image_mime' => $imageMime,
        ]);

        $assistantMsgId = Database::insert('ai_messages', [
            'conversation_id' => $convId,
            'sender_type' => 'assistant',
            'agent_id' => $agent ? (int) $agent['id'] : null,
            'content' => $aiRes['content'],
            'rag_sources' => !empty($aiRes['rag_sources']) ? json_encode($aiRes['rag_sources']) : null,
            'tokens_prompt' => $aiRes['prompt_tokens'] ?? 0,
            'tokens_completion' => $aiRes['completion_tokens'] ?? 0,
            'model_used' => $aiRes['model_used'] ?? null,
        ]);

        Database::update('ai_conversations', ['updated_at' => date('Y-m-d H:i:s')], 'id = ?', [$convId]);

        Response::json([
            'success' => $aiRes['success'],
            'conversation_id' => $convId,
            'message_id' => $assistantMsgId,
            'content' => $aiRes['content'],
            'model_used' => $aiRes['model_used'] ?? '',
            'rag_sources' => $aiRes['rag_sources'] ?? [],
            'tokens' => ($aiRes['prompt_tokens'] ?? 0) + ($aiRes['completion_tokens'] ?? 0),
        ]);
    }

    public function exportMessage(Request $request): void
    {
        $msgId = (int) $request->param('id');
        $format = (string) $request->input('format', 'doc');

        $msg = Database::fetch(
            'SELECT m.*, c.user_id, c.title FROM ai_messages m INNER JOIN ai_conversations c ON c.id = m.conversation_id WHERE m.id = ?',
            [$msgId]
        );
        if (!$msg || ((int) $msg['user_id'] !== Auth::id() && !Auth::hasRole('administrator'))) {
            Response::html(View::renderError(403, 'Akses ditolak.'), 403);
        }

        $htmlBody = ExportService::formatMarkdownToHtml((string) $msg['content']);
        if ($format === 'pdf') {
            ExportService::sendPrintablePdfView((string) $msg['title'], $htmlBody);
        }
        $slugTitle = trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', (string) $msg['title']), '-');
        $slugTitle = $slugTitle !== '' ? mb_substr($slugTitle, 0, 60) : 'ai-output';
        ExportService::sendDoc($slugTitle . '-' . $msgId . '.doc', (string) $msg['title'], $htmlBody);
    }

    public function saveToArchive(Request $request): void
    {
        $msgId = (int) $request->param('id');
        $msg = Database::fetch(
            'SELECT m.*, c.user_id, c.title FROM ai_messages m INNER JOIN ai_conversations c ON c.id = m.conversation_id WHERE m.id = ?',
            [$msgId]
        );
        if (!$msg || (int) $msg['user_id'] !== Auth::id()) {
            Response::json(['success' => false, 'message' => 'Pesan tidak ditemukan.'], 404);
        }

        $dir = BASE_PATH . '/storage/documents/ai_archive';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $fname = 'ai_archive_' . $msgId . '_' . date('Ymd_His') . '.txt';
        file_put_contents($dir . '/' . $fname, $msg['content']);

        $docId = Database::insert('documents', [
            'title' => '[Arsip AI] ' . $msg['title'],
            'description' => 'Disimpan dari AI Chat Workspace',
            'file_path' => 'storage/documents/ai_archive/' . $fname,
            'file_name' => $fname,
            'mime_type' => 'text/plain',
            'file_size' => strlen((string) $msg['content']),
            'extracted_text' => $msg['content'],
            'uploaded_by' => Auth::id(),
        ]);

        AuditLogger::log('ai_saved_archive', 'ai', 'document', (string) $docId, "Menyimpan output AI #{$msgId} ke arsip digital");
        Response::json(['success' => true, 'message' => 'Berhasil disimpan ke Arsip Digital.', 'document_id' => $docId]);
    }

    public function createTaskFromAi(Request $request): void
    {
        $msgId = (int) $request->param('id');
        $msg = Database::fetch(
            'SELECT m.*, c.user_id, c.title FROM ai_messages m INNER JOIN ai_conversations c ON c.id = m.conversation_id WHERE m.id = ?',
            [$msgId]
        );
        if (!$msg || (int) $msg['user_id'] !== Auth::id()) {
            Response::json(['success' => false, 'message' => 'Pesan tidak ditemukan.'], 404);
        }

        $taskId = Database::insert('tasks', [
            'title' => '[Tindak Lanjut AI] ' . mb_substr($msg['title'], 0, 180),
            'description' => $msg['content'],
            'priority' => 'medium',
            'status' => 'todo',
            'source_module' => 'ai_chat',
            'source_id' => $msgId,
            'created_by' => Auth::id(),
            'assigned_lead_id' => Auth::id(),
        ]);

        AuditLogger::log('task_created_from_ai', 'tasks', 'task', (string) $taskId, "Membuat tugas dari hasil percakapan AI #{$msgId}");
        Response::json(['success' => true, 'message' => 'Tugas berhasil dibuat dari hasil AI!', 'task_id' => $taskId]);
    }

    public function orchestrator(Request $request): void
    {
        $history = Database::fetchAll(
            "SELECT * FROM ai_conversations WHERE user_id = ? AND context_type LIKE 'orchestrator:%' AND deleted_at IS NULL ORDER BY id DESC LIMIT 10",
            [Auth::id()]
        );

        View::render('AI/orchestrator', [
            'pageTitle' => 'AI Orchestrator — Multi-Agent Workspace',
            'activeMenu' => 'ai-orchestrator',
            'breadcrumbs' => [
                ['label' => 'AI Staff Office', 'url' => url('/ai/office')],
                ['label' => 'AI Orchestrator', 'url' => url('/ai/orchestrator')],
            ],
            'history' => $history,
        ]);
    }

    public function runOrchestrator(Request $request): void
    {
        $workflow = (string) $request->input('workflow_type', 'publication_package');
        $brief = trim((string) $request->input('brief', ''));
        $useRag = filter_var($request->input('use_rag', true), FILTER_VALIDATE_BOOLEAN);

        if ($brief === '') {
            Response::json(['success' => false, 'message' => 'Brief kegiatan/informasi wajib diisi.'], 422);
        }

        $result = AIOrchestratorService::runWorkflow($workflow, $brief, $useRag);
        Response::json(['success' => true, 'data' => $result]);
    }

    public function config(Request $request): void
    {
        $providers = Database::fetchAll('SELECT * FROM ai_providers ORDER BY priority ASC, id ASC');
        foreach ($providers as &$p) {
            $p['has_key'] = !empty($p['api_key_encrypted']);
            unset($p['api_key_encrypted']); // NEVER send API key to browser
        }
        unset($p);

        $models = Database::fetchAll(
            'SELECT m.*, p.name AS provider_name FROM ai_models m INNER JOIN ai_providers p ON p.id = m.provider_id ORDER BY p.priority ASC, m.id ASC'
        );
        $agents = Database::fetchAll('SELECT * FROM ai_agents ORDER BY id ASC');
        $usageSummary = Database::fetchAll(
            'SELECT ag.name AS agent_name, COUNT(l.id) AS total_calls, COALESCE(SUM(l.total_tokens), 0) AS tokens, COALESCE(SUM(l.estimated_cost), 0) AS cost
             FROM ai_usage_logs l LEFT JOIN ai_agents ag ON ag.id = l.agent_id
             GROUP BY ag.name ORDER BY tokens DESC'
        );

        View::render('AI/config', [
            'pageTitle' => 'Konfigurasi AI Gateway & Model',
            'activeMenu' => 'system-ai',
            'breadcrumbs' => [
                ['label' => 'System', 'url' => url('/system/ai-config')],
                ['label' => 'AI Configuration', 'url' => url('/system/ai-config')],
            ],
            'providers' => $providers,
            'models' => $models,
            'agents' => $agents,
            'usageSummary' => $usageSummary,
        ]);
    }

    public function saveProvider(Request $request): void
    {
        $id = (int) $request->input('id', 0);
        $name = trim((string) $request->input('name', ''));
        $driver = (string) $request->input('driver', 'gemini');
        $endpoint = trim((string) $request->input('api_endpoint', ''));
        $apiKey = trim((string) $request->input('api_key', ''));
        $priority = (int) $request->input('priority', 10);
        $isActive = isset($request->body['is_active']) ? 1 : 0;
        $isDefault = isset($request->body['is_default']) ? 1 : 0;

        if ($name === '' || $endpoint === '') {
            flash('error', 'Nama provider dan endpoint wajib diisi.');
            Response::redirect('/system/ai-config');
        }

        if ($isDefault) {
            Database::execute('UPDATE ai_providers SET is_default = 0');
        }

        $payload = [
            'name' => $name,
            'driver' => $driver,
            'api_endpoint' => $endpoint,
            'priority' => $priority,
            'is_active' => $isActive,
            'is_default' => $isDefault,
        ];
        if ($apiKey !== '' && $apiKey !== '********') {
            $payload['api_key_encrypted'] = encrypt_secret($apiKey);
        }

        if ($id > 0) {
            Database::update('ai_providers', $payload, 'id = ?', [$id]);
            AuditLogger::log('ai_provider_updated', 'ai', 'ai_provider', (string) $id, "Memperbarui AI Provider: {$name}");
        } else {
            $id = Database::insert('ai_providers', $payload);
            AuditLogger::log('ai_provider_created', 'ai', 'ai_provider', (string) $id, "Menambahkan AI Provider: {$name}");
        }

        flash('success', 'Konfigurasi AI Provider berhasil disimpan.');
        Response::redirect('/system/ai-config');
    }

    public function testProvider(Request $request): void
    {
        $id = (int) $request->param('id');
        Response::json(AIGatewayService::testProvider($id));
    }

    public function saveModel(Request $request): void
    {
        $providerId = (int) $request->input('provider_id', 0);
        $modelId = trim((string) $request->input('model_id', ''));
        $displayName = trim((string) $request->input('display_name', ''));
        $maxTokens = max(512, (int) $request->input('max_tokens', 4096));

        if ($providerId <= 0 || $modelId === '' || $displayName === '') {
            flash('error', 'Provider, Model ID, dan Nama Model wajib diisi.');
            Response::redirect('/system/ai-config');
        }

        Database::insert('ai_models', [
            'provider_id' => $providerId,
            'model_id' => $modelId,
            'display_name' => $displayName,
            'max_tokens' => $maxTokens,
            'is_active' => 1,
        ]);

        AuditLogger::log('ai_model_added', 'ai', 'ai_model', $modelId, "Menambahkan model AI {$displayName}");
        flash('success', 'Model AI berhasil ditambahkan.');
        Response::redirect('/system/ai-config');
    }

    public function storeAgent(Request $request): void
    {
        $name = trim((string) $request->input('name', ''));
        $roleTitle = trim((string) $request->input('role_title', ''));
        $prompt = trim((string) $request->input('system_prompt', ''));
        if ($name === '' || $roleTitle === '' || $prompt === '') {
            flash('error', 'Nama AI Staff, Jabatan/Peran, dan System Prompt wajib diisi.');
            Response::redirect('/system/ai-config');
        }

        $slug = 'ai-' . slugify(preg_replace('/^ai\s+/i', '', $name));
        $exists = Database::fetch('SELECT id FROM ai_agents WHERE slug = ?', [$slug]);
        if ($exists) {
            $slug .= '-' . substr((string) time(), -4);
        }

        $id = Database::insert('ai_agents', [
            'slug' => $slug,
            'name' => $name,
            'role_title' => $roleTitle,
            'description' => trim((string) $request->input('description', '')),
            'avatar_icon' => trim((string) $request->input('avatar_icon', 'fa-robot')),
            'accent_color' => trim((string) $request->input('accent_color', '#2563EB')),
            'system_prompt' => $prompt,
            'model_id' => (int) $request->input('model_id', 0) ?: null,
            'temperature' => (float) $request->input('temperature', 0.4),
            'max_tokens' => max(256, (int) $request->input('max_tokens', 2048)),
            'status' => 'online',
            'is_active' => 1,
        ]);

        AuditLogger::log('ai_agent_created', 'ai', 'ai_agent', (string) $id, "Menambahkan AI Staff baru: {$name}");
        flash('success', "AI Staff \"{$name}\" berhasil ditambahkan dan aktif di Sidebar & Virtual Office 2.5D.");
        Response::redirect('/system/ai-config');
    }

    public function updateAgent(Request $request): void
    {
        $id = (int) $request->param('id');
        $upd = [
            'model_id' => (int) $request->input('model_id', 0) ?: null,
            'temperature' => (float) $request->input('temperature', 0.4),
            'max_tokens' => max(256, (int) $request->input('max_tokens', 2048)),
            'system_prompt' => trim((string) $request->input('system_prompt', '')),
            'status' => (string) $request->input('status', 'online'),
        ];
        if (trim((string) $request->input('name', '')) !== '') {
            $upd['name'] = trim((string) $request->input('name'));
        }
        if (trim((string) $request->input('role_title', '')) !== '') {
            $upd['role_title'] = trim((string) $request->input('role_title'));
        }
        Database::update('ai_agents', $upd, 'id = ?', [$id]);

        AuditLogger::log('ai_agent_updated', 'ai', 'ai_agent', (string) $id, "Memperbarui konfigurasi AI Agent #{$id}");
        flash('success', 'Konfigurasi AI Agent berhasil diperbarui.');
        Response::redirect('/system/ai-config');
    }

    public function deleteAgent(Request $request): void
    {
        $id = (int) $request->param('id');
        Database::update('ai_agents', ['is_active' => 0, 'status' => 'disabled'], 'id = ?', [$id]);
        AuditLogger::log('ai_agent_disabled', 'ai', 'ai_agent', (string) $id, "Menonaktifkan AI Agent #{$id}");
        flash('success', 'AI Staff berhasil dinonaktifkan.');
        Response::redirect('/system/ai-config');
    }
}
