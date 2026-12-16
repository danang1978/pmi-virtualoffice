<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\Database;

final class AIOrchestratorService
{
    /**
     * Coordinates multiple AI Staff agents for a unified human-reviewed deliverable.
     * Example workflow: 'publication_package' -> AI Journalist -> AI Social Media -> AI Creative Designer
     */
    public static function runWorkflow(string $workflowType, string $brief, bool $useRag = true): array
    {
        $pipelines = [
            'publication_package' => [
                ['slug' => 'ai-journalist', 'instruction' => "Susun berita lengkap 5W+1H (Judul, Lead, Isi Berita) untuk website PMI Provinsi Jawa Tengah berdasarkan bahan berikut:\n\n{$brief}"],
                ['slug' => 'ai-social-media', 'instruction' => "Buat paket caption Instagram, Facebook, dan X/Twitter lengkap hashtag serta ide Reels singkat dari informasi kegiatan berikut:\n\n{$brief}"],
                ['slug' => 'ai-creative-designer', 'instruction' => "Rancang konsep desain visual (Poster/IG Feed & Carousel, hirarki teks, palet warna resmi PMI, ruang logo resmi PMI) serta prompt gambar latar tanpa logo PMI untuk:\n\n{$brief}"],
            ],
            'disaster_comms' => [
                ['slug' => 'ai-information-officer', 'instruction' => "Susun Laporan Situasi (Sitrep) resmi PMI Jateng HANYA berdasarkan data terverifikasi berikut (dilarang menambah angka/fakta di luar input):\n\n{$brief}"],
                ['slug' => 'ai-journalist', 'instruction' => "Susun draft Siaran Pers tanggap darurat PMI Jateng yang faktual dan humanis dari data berikut:\n\n{$brief}"],
                ['slug' => 'ai-social-media', 'instruction' => "Buat pesan edukasi dan update publik media sosial yang tenang, jelas, dan faktual dari data berikut:\n\n{$brief}"],
            ],
            'executive_briefing' => [
                ['slug' => 'ai-secretary', 'instruction' => "Susun draft Nota Dinas dan poin arahan pimpinan berdasarkan topik berikut:\n\n{$brief}"],
                ['slug' => 'ai-media-analyst', 'instruction' => "Identifikasi potensi isu komunikasi publik dan rekomendasi mitigasi reputasi dari topik berikut:\n\n{$brief}"],
            ],
        ];

        $steps = $pipelines[$workflowType] ?? $pipelines['publication_package'];

        // Create a dedicated orchestration conversation for audit & history
        $convId = Database::insert('ai_conversations', [
            'user_id' => Auth::id(),
            'agent_id' => null,
            'title' => '[Orchestrator] ' . mb_substr($brief, 0, 80),
            'context_type' => 'orchestrator:' . $workflowType,
        ]);

        Database::insert('ai_messages', [
            'conversation_id' => $convId,
            'sender_type' => 'user',
            'content' => $brief,
        ]);

        $outputs = [];
        foreach ($steps as $step) {
            $agent = Database::fetch('SELECT * FROM ai_agents WHERE slug = ? AND is_active = 1', [$step['slug']]);
            if (!$agent) {
                continue;
            }
            $res = AIGatewayService::chat($step['instruction'], $agent, [], [
                'action_type' => 'orchestrator',
                'use_rag' => $useRag,
            ]);

            Database::insert('ai_messages', [
                'conversation_id' => $convId,
                'sender_type' => 'orchestrator',
                'agent_id' => (int) $agent['id'],
                'content' => $res['content'],
                'rag_sources' => !empty($res['rag_sources']) ? json_encode($res['rag_sources']) : null,
                'tokens_prompt' => $res['prompt_tokens'] ?? 0,
                'tokens_completion' => $res['completion_tokens'] ?? 0,
                'model_used' => $res['model_used'] ?? null,
            ]);

            $outputs[] = [
                'agent_id' => (int) $agent['id'],
                'agent_slug' => $agent['slug'],
                'agent_name' => $agent['name'],
                'role_title' => $agent['role_title'],
                'accent_color' => $agent['accent_color'],
                'avatar_icon' => $agent['avatar_icon'],
                'success' => $res['success'],
                'content' => $res['content'],
                'model_used' => $res['model_used'] ?? '',
                'rag_sources' => $res['rag_sources'] ?? [],
            ];
        }

        AuditLogger::log('ai_orchestrator_run', 'ai', 'conversation', (string) $convId, "AI Orchestrator menjalankan workflow {$workflowType}");

        return [
            'conversation_id' => $convId,
            'workflow_type' => $workflowType,
            'human_review_required' => true,
            'outputs' => $outputs,
        ];
    }
}
