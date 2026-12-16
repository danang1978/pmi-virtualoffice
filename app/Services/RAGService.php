<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;

final class RAGService
{
    public static function indexKnowledgeItem(int $knowledgeId, string $content): int
    {
        Database::execute('DELETE FROM knowledge_chunks WHERE knowledge_id = ?', [$knowledgeId]);
        $clean = trim(preg_replace('/\r\n|\r/', "\n", $content) ?? '');
        if ($clean === '') {
            Database::update('knowledge_base', ['is_indexed' => 0], 'id = ?', [$knowledgeId]);
            return 0;
        }

        $paragraphs = preg_split('/\n{2,}/', $clean) ?: [$clean];
        $chunks = [];
        $buffer = '';
        $chunkSize = 1200;

        foreach ($paragraphs as $para) {
            $para = trim($para);
            if ($para === '') {
                continue;
            }
            if (mb_strlen($buffer . "\n\n" . $para) > $chunkSize && $buffer !== '') {
                $chunks[] = trim($buffer);
                $buffer = $para;
            } else {
                $buffer = $buffer === '' ? $para : $buffer . "\n\n" . $para;
            }
        }
        if ($buffer !== '') {
            $chunks[] = trim($buffer);
        }

        $count = 0;
        foreach ($chunks as $idx => $chunkText) {
            $words = array_unique(array_filter(
                preg_split('/[^a-zA-Z0-9]+/', strtolower($chunkText)) ?: [],
                fn($w) => strlen($w) >= 4
            ));
            $keywords = implode(' ', array_slice($words, 0, 30));

            Database::insert('knowledge_chunks', [
                'knowledge_id' => $knowledgeId,
                'chunk_index' => $idx + 1,
                'section_ref' => 'Bagian ' . ($idx + 1),
                'content' => $chunkText,
                'keywords' => $keywords,
                'token_estimate' => (int) ceil(mb_strlen($chunkText) / 4),
            ]);
            $count++;
        }

        Database::update('knowledge_base', ['is_indexed' => 1], 'id = ?', [$knowledgeId]);
        return $count;
    }

    /**
     * Retrieve top relevant chunks ONLY from Knowledge Base documents the current user is allowed to access.
     */
    public static function search(string $query, int $limit = 4): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }

        $userRoles = Auth::roleSlugs();
        $isAdmin = in_array('administrator', $userRoles, true);

        $terms = array_values(array_filter(
            preg_split('/\s+/', strtolower(preg_replace('/[^a-zA-Z0-9\s]/', ' ', $query) ?? '')) ?: [],
            fn($t) => strlen($t) >= 3
        ));

        if (empty($terms)) {
            return [];
        }

        $likeParts = [];
        $params = [];
        foreach (array_slice($terms, 0, 6) as $t) {
            $likeParts[] = '(kc.content LIKE ? OR kc.keywords LIKE ? OR kb.title LIKE ?)';
            $params[] = "%{$t}%";
            $params[] = "%{$t}%";
            $params[] = "%{$t}%";
        }

        $sql = 'SELECT kc.id, kc.knowledge_id, kc.section_ref, kc.content, kb.title, kb.category, kb.version, kb.access_roles
                FROM knowledge_chunks kc
                INNER JOIN knowledge_base kb ON kb.id = kc.knowledge_id
                WHERE kb.deleted_at IS NULL AND (' . implode(' OR ', $likeParts) . ')
                LIMIT 30';

        $rows = Database::fetchAll($sql, $params);
        $scored = [];

        foreach ($rows as $row) {
            // Enforce RBAC document access strictly
            if (!$isAdmin && !empty($row['access_roles'])) {
                $allowed = json_decode((string) $row['access_roles'], true);
                if (is_array($allowed) && !empty($allowed) && empty(array_intersect($userRoles, $allowed))) {
                    continue;
                }
            }

            $haystack = strtolower($row['title'] . ' ' . $row['content']);
            $score = 0;
            foreach ($terms as $t) {
                $score += substr_count($haystack, $t);
            }
            if ($score > 0) {
                $row['score'] = $score;
                $scored[] = $row;
            }
        }

        usort($scored, fn($a, $b) => $b['score'] <=> $a['score']);
        return array_slice($scored, 0, $limit);
    }
}
