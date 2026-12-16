<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Env;
use RuntimeException;

final class AIGatewayService
{
    public static function chat(
        string $userMessage,
        ?array $agent = null,
        array $history = [],
        array $options = []
    ): array {
        $startTime = microtime(true);
        $actionType = $options['action_type'] ?? 'chat';
        $useRag = (bool) ($options['use_rag'] ?? false);
        $documentContext = (string) ($options['document_context'] ?? '');
        $imageBase64 = $options['image_base64'] ?? null;
        $imageMime = $options['image_mime'] ?? 'image/jpeg';

        // Build system prompt
        $systemPrompt = $agent['system_prompt']
            ?? 'Anda adalah asisten AI resmi PMI HUMAS AI OFFICE (Bagian Humas dan Infokom PMI Provinsi Jawa Tengah). Jawab secara profesional, akurat, dan dalam Bahasa Indonesia yang baik.';

        // Optional RAG context with strict RBAC filtering
        $ragSources = [];
        if ($useRag) {
            $chunks = RAGService::search($userMessage, 4);
            if (!empty($chunks)) {
                $ragText = "\n\n=== REFERENSI KNOWLEDGE BASE INTERNAL PMI JATENG ===\n";
                foreach ($chunks as $c) {
                    $ragText .= "[Sumber: {$c['title']} ({$c['category']} v{$c['version']}, {$c['section_ref']})]\n{$c['content']}\n---\n";
                    $ragSources[] = [
                        'knowledge_id' => (int) $c['knowledge_id'],
                        'title' => $c['title'],
                        'category' => $c['category'],
                        'section_ref' => $c['section_ref'],
                    ];
                }
                $systemPrompt .= $ragText . "\nGunakan referensi di atas jika relevan dan selalu cantumkan nama sumber dokumen serta bagiannya.";
            }
        }

        if ($documentContext !== '') {
            $systemPrompt .= "\n\n=== DOKUMEN LAMPIRAN PENGGUNA ===\n" . mb_substr($documentContext, 0, 12000);
        }

        // Resolve provider + model candidates (primary + fallbacks)
        $candidates = self::resolveCandidates($agent);
        if (empty($candidates)) {
            return [
                'success' => false,
                'content' => 'Belum ada AI Provider aktif dengan API Key yang dikonfigurasi. Silakan konfigurasi API Key pada menu Sistem → Konfigurasi AI.',
                'rag_sources' => $ragSources,
                'model_used' => 'unconfigured',
                'prompt_tokens' => 0,
                'completion_tokens' => 0,
            ];
        }

        $lastError = 'Tidak ada provider AI yang berhasil merespons.';
        foreach ($candidates as $idx => $cand) {
            try {
                $res = self::callProvider($cand, $systemPrompt, $history, $userMessage, $agent, $imageBase64, $imageMime);
                $latencyMs = (int) round((microtime(true) - $startTime) * 1000);
                $promptTokens = (int) ($res['prompt_tokens'] ?? 0);
                $completionTokens = (int) ($res['completion_tokens'] ?? 0);
                $cost = (($promptTokens / 1000) * (float) $cand['cost_input_per_1k'])
                      + (($completionTokens / 1000) * (float) $cand['cost_output_per_1k']);

                Database::insert('ai_usage_logs', [
                    'user_id' => Auth::id(),
                    'agent_id' => !empty($agent['id']) ? (int) $agent['id'] : null,
                    'provider_id' => (int) $cand['provider_id'],
                    'model_name' => $cand['model_id'],
                    'action_type' => $actionType,
                    'prompt_tokens' => $promptTokens,
                    'completion_tokens' => $completionTokens,
                    'total_tokens' => $promptTokens + $completionTokens,
                    'estimated_cost' => round($cost, 6),
                    'latency_ms' => $latencyMs,
                    'status' => $idx === 0 ? 'success' : 'fallback',
                ]);

                return [
                    'success' => true,
                    'content' => $res['content'],
                    'model_used' => $cand['display_name'] . ' (' . $cand['model_id'] . ')',
                    'provider_name' => $cand['provider_name'],
                    'prompt_tokens' => $promptTokens,
                    'completion_tokens' => $completionTokens,
                    'latency_ms' => $latencyMs,
                    'rag_sources' => $ragSources,
                    'used_fallback' => $idx > 0,
                ];
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
                Database::insert('ai_usage_logs', [
                    'user_id' => Auth::id(),
                    'agent_id' => !empty($agent['id']) ? (int) $agent['id'] : null,
                    'provider_id' => (int) $cand['provider_id'],
                    'model_name' => $cand['model_id'],
                    'action_type' => $actionType,
                    'status' => 'error',
                    'error_message' => substr($lastError, 0, 500),
                ]);
                AuditLogger::system('warning', 'ai_gateway', "Provider {$cand['provider_name']} gagal, mencoba fallback: {$lastError}");
            }
        }

        return [
            'success' => false,
            'content' => "Gagal menghubungi layanan AI: {$lastError}. Pastikan API Key dan koneksi server ke endpoint AI aktif.",
            'rag_sources' => $ragSources,
            'model_used' => 'error',
            'prompt_tokens' => 0,
            'completion_tokens' => 0,
        ];
    }

    public static function testProvider(int $providerId): array
    {
        $row = Database::fetch(
            'SELECT m.*, p.id AS provider_id, p.name AS provider_name, p.driver, p.api_endpoint, p.api_key_encrypted
             FROM ai_providers p
             LEFT JOIN ai_models m ON m.provider_id = p.id AND m.is_active = 1
             WHERE p.id = ?
             ORDER BY m.is_default DESC, m.id ASC LIMIT 1',
            [$providerId]
        );
        if (!$row) {
            return ['success' => false, 'message' => 'Provider tidak ditemukan.'];
        }
        $row['model_id'] = $row['model_id'] ?: ($row['driver'] === 'gemini' ? 'gemini-3.5-flash-lite' : 'gpt-4o-mini');
        $row['api_key'] = self::resolveApiKey($row);

        if ($row['driver'] !== 'local' && $row['api_key'] === '') {
            return ['success' => false, 'message' => 'API Key belum diisi untuk provider ini.'];
        }

        try {
            $res = self::callProvider($row, 'Respond with exactly: OK', [], 'Test connection', null);
            Database::update('ai_providers', [
                'last_tested_at' => date('Y-m-d H:i:s'),
                'last_test_status' => 'connected',
            ], 'id = ?', [$providerId]);
            return ['success' => true, 'message' => 'Koneksi berhasil! Respons model: ' . mb_substr($res['content'], 0, 80)];
        } catch (\Throwable $e) {
            Database::update('ai_providers', [
                'last_tested_at' => date('Y-m-d H:i:s'),
                'last_test_status' => 'failed',
            ], 'id = ?', [$providerId]);
            return ['success' => false, 'message' => 'Koneksi gagal: ' . $e->getMessage()];
        }
    }

    private static function resolveCandidates(?array $agent): array
    {
        $rows = Database::fetchAll(
            'SELECT m.id, m.model_id, m.display_name, m.max_tokens, m.cost_input_per_1k, m.cost_output_per_1k, m.is_default AS model_default,
                    p.id AS provider_id, p.name AS provider_name, p.driver, p.api_endpoint, p.api_key_encrypted, p.priority, p.is_default AS provider_default
             FROM ai_models m
             INNER JOIN ai_providers p ON p.id = m.provider_id
             WHERE m.is_active = 1 AND p.is_active = 1
             ORDER BY p.is_default DESC, p.priority ASC, m.is_default DESC, m.id ASC'
        );

        $agentModelId = $agent['model_id'] ?? null;
        $valid = [];
        foreach ($rows as $r) {
            $key = self::resolveApiKey($r);
            if ($r['driver'] !== 'local' && $key === '') {
                continue;
            }
            $r['api_key'] = $key;
            $valid[] = $r;
        }

        if ($agentModelId) {
            usort($valid, function ($a, $b) use ($agentModelId) {
                $aMatch = ((int) $a['id'] === (int) $agentModelId) ? 0 : 1;
                $bMatch = ((int) $b['id'] === (int) $agentModelId) ? 0 : 1;
                return $aMatch <=> $bMatch;
            });
        }

        return $valid;
    }

    private static function resolveApiKey(array $providerRow): string
    {
        if (!empty($providerRow['api_key_encrypted'])) {
            $dec = decrypt_secret((string) $providerRow['api_key_encrypted']);
            if ($dec !== '') {
                return $dec;
            }
        }
        return match ($providerRow['driver'] ?? '') {
            'gemini' => (string) Env::get('GEMINI_API_KEY', ''),
            'openai' => (string) Env::get('OPENAI_API_KEY', ''),
            'openai_compatible' => (string) Env::get('OPENAI_COMPAT_API_KEY', ''),
            'local' => (string) Env::get('LOCAL_AI_API_KEY', 'ollama'),
            default => '',
        };
    }

    private static function callProvider(
        array $cand,
        string $systemPrompt,
        array $history,
        string $userMessage,
        ?array $agent,
        ?string $imageBase64 = null,
        string $imageMime = 'image/jpeg'
    ): array {
        $temp = (float) ($agent['temperature'] ?? 0.4);
        $maxTokens = (int) ($agent['max_tokens'] ?? $cand['max_tokens'] ?? 2048);

        if ($cand['driver'] === 'gemini') {
            return self::callGemini($cand, $systemPrompt, $history, $userMessage, $temp, $maxTokens, $imageBase64, $imageMime);
        }
        return self::callOpenAICompatible($cand, $systemPrompt, $history, $userMessage, $temp, $maxTokens, $imageBase64, $imageMime);
    }

    private static function callGemini(
        array $cand,
        string $systemPrompt,
        array $history,
        string $userMessage,
        float $temp,
        int $maxTokens,
        ?string $imageBase64,
        string $imageMime
    ): array {
        $endpoint = rtrim($cand['api_endpoint'], '/') . '/models/' . urlencode($cand['model_id']) . ':generateContent?key=' . urlencode($cand['api_key']);
        $contents = [];
        foreach (array_slice($history, -10) as $msg) {
            $role = ($msg['sender_type'] ?? 'user') === 'user' ? 'user' : 'model';
            $contents[] = ['role' => $role, 'parts' => [['text' => (string) $msg['content']]]];
        }
        $userParts = [['text' => $userMessage]];
        if ($imageBase64) {
            $userParts[] = ['inline_data' => ['mime_type' => $imageMime, 'data' => $imageBase64]];
        }
        $contents[] = ['role' => 'user', 'parts' => $userParts];

        $payload = [
            'system_instruction' => ['parts' => [['text' => $systemPrompt]]],
            'contents' => $contents,
            'generationConfig' => [
                'temperature' => $temp,
                'maxOutputTokens' => $maxTokens,
            ],
        ];

        $resp = self::httpPostJson($endpoint, $payload, []);
        $text = $resp['candidates'][0]['content']['parts'][0]['text'] ?? null;
        if (!is_string($text)) {
            $err = $resp['error']['message'] ?? 'Format respons Gemini tidak valid.';
            throw new RuntimeException($err);
        }

        return [
            'content' => $text,
            'prompt_tokens' => (int) ($resp['usageMetadata']['promptTokenCount'] ?? 0),
            'completion_tokens' => (int) ($resp['usageMetadata']['candidatesTokenCount'] ?? 0),
        ];
    }

    private static function callOpenAICompatible(
        array $cand,
        string $systemPrompt,
        array $history,
        string $userMessage,
        float $temp,
        int $maxTokens,
        ?string $imageBase64,
        string $imageMime
    ): array {
        $endpoint = rtrim($cand['api_endpoint'], '/') . '/chat/completions';
        $messages = [['role' => 'system', 'content' => $systemPrompt]];
        foreach (array_slice($history, -10) as $msg) {
            $role = ($msg['sender_type'] ?? 'user') === 'user' ? 'user' : 'assistant';
            $messages[] = ['role' => $role, 'content' => (string) $msg['content']];
        }
        if ($imageBase64) {
            $messages[] = [
                'role' => 'user',
                'content' => [
                    ['type' => 'text', 'text' => $userMessage],
                    ['type' => 'image_url', 'image_url' => ['url' => "data:{$imageMime};base64,{$imageBase64}"]],
                ],
            ];
        } else {
            $messages[] = ['role' => 'user', 'content' => $userMessage];
        }

        $headers = [];
        if ($cand['api_key'] !== '') {
            $headers[] = 'Authorization: Bearer ' . $cand['api_key'];
        }

        $payload = [
            'model' => $cand['model_id'],
            'messages' => $messages,
            'temperature' => $temp,
            'max_tokens' => $maxTokens,
        ];

        $resp = self::httpPostJson($endpoint, $payload, $headers);
        $text = $resp['choices'][0]['message']['content'] ?? null;
        if (!is_string($text)) {
            $err = $resp['error']['message'] ?? 'Format respons OpenAI-compatible tidak valid.';
            throw new RuntimeException($err);
        }

        return [
            'content' => $text,
            'prompt_tokens' => (int) ($resp['usage']['prompt_tokens'] ?? 0),
            'completion_tokens' => (int) ($resp['usage']['completion_tokens'] ?? 0),
        ];
    }

    private static function httpPostJson(string $url, array $payload, array $extraHeaders): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 90,
            CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $extraHeaders),
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ]);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($err !== '') {
            throw new RuntimeException("Network error: {$err}");
        }
        $decoded = json_decode((string) $raw, true);
        if (!is_array($decoded)) {
            throw new RuntimeException("HTTP {$code}: respons bukan JSON valid.");
        }
        if ($code >= 400) {
            $msg = $decoded['error']['message'] ?? "HTTP {$code}";
            throw new RuntimeException($msg);
        }
        return $decoded;
    }
}
