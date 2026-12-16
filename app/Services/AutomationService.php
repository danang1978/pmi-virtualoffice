<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\AuditLogger;
use App\Core\Database;
use App\Core\Env;

final class AutomationService
{
    public static function trigger(string $eventTrigger, array $payload): array
    {
        $workflows = Database::fetchAll(
            'SELECT * FROM automation_workflows WHERE event_trigger = ? AND is_active = 1',
            [$eventTrigger]
        );

        $results = [];
        foreach ($workflows as $wf) {
            $results[] = self::executeWorkflow($wf, $eventTrigger, $payload);
        }
        return $results;
    }

    public static function executeWorkflow(array $workflow, string $eventTrigger, array $payload, int $attempt = 1): array
    {
        $url = (string) $workflow['webhook_url'];
        $token = !empty($workflow['api_token_encrypted']) ? decrypt_secret($workflow['api_token_encrypted']) : '';
        $secret = (string) Env::get('N8N_WEBHOOK_SECRET', '');
        $body = json_encode([
            'event' => $eventTrigger,
            'timestamp' => date('c'),
            'source' => 'PMI_HUMAS_AI_OFFICE',
            'data' => $payload,
        ], JSON_UNESCAPED_UNICODE);

        $headers = [
            'Content-Type: application/json',
            'X-PMI-Event: ' . $eventTrigger,
        ];
        if ($token !== '') {
            $headers[] = 'Authorization: Bearer ' . $token;
        }
        if ($secret !== '' && $body !== false) {
            $headers[] = 'X-PMI-Signature: ' . hash_hmac('sha256', $body, $secret);
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $workflow['http_method'] ?? 'POST',
            CURLOPT_POSTFIELDS => $body ?: '{}',
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
        ]);

        $responseBody = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $ok = $curlError === '' && $httpCode >= 200 && $httpCode < 300;
        $status = $ok ? 'success' : 'failed';

        Database::insert('automation_logs', [
            'workflow_id' => (int) $workflow['id'],
            'event_trigger' => $eventTrigger,
            'payload' => $body ?: '{}',
            'response_code' => $httpCode ?: null,
            'response_body' => is_string($responseBody) ? substr($responseBody, 0, 4000) : null,
            'attempt' => $attempt,
            'status' => $status,
            'error_message' => $ok ? null : ($curlError ?: "HTTP {$httpCode}"),
        ]);

        Database::update('automation_workflows', [
            'last_triggered_at' => date('Y-m-d H:i:s'),
            'last_status' => $status,
        ], 'id = ?', [(int) $workflow['id']]);

        if (!$ok) {
            AuditLogger::system('warning', 'automation', "Workflow #{$workflow['id']} gagal: " . ($curlError ?: "HTTP {$httpCode}"));
        }

        return [
            'workflow_id' => (int) $workflow['id'],
            'status' => $status,
            'http_code' => $httpCode,
            'error' => $ok ? null : ($curlError ?: "HTTP {$httpCode}"),
        ];
    }
}
