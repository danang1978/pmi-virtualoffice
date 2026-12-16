<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Env;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\AutomationService;

final class AutomationController
{
    public function index(Request $request): void
    {
        $workflows = Database::fetchAll('SELECT * FROM automation_workflows ORDER BY id DESC');
        $logs = Database::fetchAll(
            'SELECT l.*, w.name AS workflow_name FROM automation_logs l LEFT JOIN automation_workflows w ON w.id = l.workflow_id ORDER BY l.id DESC LIMIT 40'
        );

        View::render('System/automation', [
            'pageTitle' => 'Automation Center — Integrasi n8n & Webhook',
            'activeMenu' => 'system-automation',
            'breadcrumbs' => [
                ['label' => 'System', 'url' => url('/system/automation')],
                ['label' => 'Automation Center', 'url' => url('/system/automation')],
            ],
            'workflows' => $workflows,
            'logs' => $logs,
            'incomingWebhookUrl' => rtrim((string) Env::get('APP_URL', url('/')), '/') . '/api/webhooks/n8n',
        ]);
    }

    public function store(Request $request): void
    {
        $name = trim((string) $request->input('name', ''));
        $trigger = trim((string) $request->input('event_trigger', ''));
        $webhookUrl = trim((string) $request->input('webhook_url', ''));
        if ($name === '' || $trigger === '' || !filter_var($webhookUrl, FILTER_VALIDATE_URL)) {
            flash('error', 'Nama workflow, event trigger, dan URL webhook yang valid wajib diisi.');
            Response::redirect('/system/automation');
        }

        $token = trim((string) $request->input('api_token', ''));
        $id = Database::insert('automation_workflows', [
            'name' => $name,
            'event_trigger' => $trigger,
            'webhook_url' => $webhookUrl,
            'api_token_encrypted' => $token !== '' ? encrypt_secret($token) : null,
            'http_method' => (string) $request->input('http_method', 'POST'),
            'max_retries' => max(1, (int) $request->input('max_retries', 3)),
            'is_active' => 1,
            'created_by' => Auth::id(),
        ]);

        AuditLogger::log('automation_created', 'automation', 'workflow', (string) $id, "Menambahkan workflow n8n: {$name}");
        flash('success', 'Workflow otomasi berhasil ditambahkan.');
        Response::redirect('/system/automation');
    }

    public function test(Request $request): void
    {
        $id = (int) $request->param('id');
        $wf = Database::fetch('SELECT * FROM automation_workflows WHERE id = ?', [$id]);
        if (!$wf) {
            Response::json(['success' => false, 'message' => 'Workflow tidak ditemukan.'], 404);
        }
        $res = AutomationService::executeWorkflow($wf, $wf['event_trigger'], ['test' => true, 'triggered_by' => Auth::user()['name'] ?? 'Admin']);
        Response::json([
            'success' => $res['status'] === 'success',
            'message' => $res['status'] === 'success' ? "Webhook merespons HTTP {$res['http_code']}" : "Gagal: {$res['error']}",
        ]);
    }

    public function retryLog(Request $request): void
    {
        $logId = (int) $request->param('id');
        $log = Database::fetch('SELECT * FROM automation_logs WHERE id = ?', [$logId]);
        if (!$log || !$log['workflow_id']) {
            flash('error', 'Log eksekusi tidak ditemukan.');
            Response::redirect('/system/automation');
        }
        $wf = Database::fetch('SELECT * FROM automation_workflows WHERE id = ?', [(int) $log['workflow_id']]);
        if ($wf) {
            $payload = json_decode((string) $log['payload'], true);
            $res = AutomationService::executeWorkflow($wf, $log['event_trigger'], $payload['data'] ?? [], (int) $log['attempt'] + 1);
            flash($res['status'] === 'success' ? 'success' : 'error', 'Retry selesai: ' . strtoupper($res['status']));
        }
        Response::redirect('/system/automation');
    }

    public function toggle(Request $request): void
    {
        $id = (int) $request->param('id');
        $wf = Database::fetch('SELECT id, is_active FROM automation_workflows WHERE id = ?', [$id]);
        if ($wf) {
            Database::update('automation_workflows', ['is_active' => $wf['is_active'] ? 0 : 1], 'id = ?', [$id]);
            flash('success', 'Status workflow diperbarui.');
        }
        Response::redirect('/system/automation');
    }

    /**
     * Secure Incoming Webhook Receiver from n8n
     */
    public function receiveN8n(Request $request): void
    {
        $secret = (string) Env::get('N8N_WEBHOOK_SECRET', '');
        $provided = (string) ($_SERVER['HTTP_X_PMI_WEBHOOK_SECRET'] ?? $request->input('secret', ''));
        if ($secret === '' || !hash_equals($secret, $provided)) {
            Response::json(['success' => false, 'message' => 'Invalid webhook secret.'], 401);
        }

        $event = (string) $request->input('event', 'n8n.inbound');
        Database::insert('automation_logs', [
            'workflow_id' => null,
            'event_trigger' => $event,
            'payload' => json_encode($request->body, JSON_UNESCAPED_UNICODE),
            'response_code' => 200,
            'status' => 'success',
        ]);
        AuditLogger::system('info', 'n8n_inbound', "Menerima webhook inbound: {$event}");
        Response::json(['success' => true, 'received_event' => $event]);
    }
}
