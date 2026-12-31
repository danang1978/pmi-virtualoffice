<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

final class NewsSearchService
{
    /**
     * Search both internal PMI database (info_reports, news, media_monitoring)
     * and live public news via Google News Indonesia RSS + Bing News Indonesia RSS.
     */
    public static function search(string $query, int $limit = 6): array
    {
        $query = trim($query);
        if ($query === '') {
            return ['internal' => [], 'web_news' => []];
        }

        $googleNews = self::searchGoogleNewsRss($query, $limit);
        if (empty($googleNews)) {
            $broad = self::buildBroadFallbackQuery($query);
            if ($broad !== '' && mb_strtolower($broad) !== mb_strtolower($query)) {
                $googleNews = self::searchGoogleNewsRss($broad, $limit);
            }
        }

        $bingNews = self::searchBingNewsRss($query, $limit);
        if (empty($bingNews)) {
            $broad = self::buildBroadFallbackQuery($query);
            if ($broad !== '' && mb_strtolower($broad) !== mb_strtolower($query)) {
                $bingNews = self::searchBingNewsRss($broad, $limit);
            }
        }

        // Merge & deduplicate by normalized title, sorted newest first
        $merged = [];
        $seenTitles = [];
        foreach (array_merge($googleNews, $bingNews) as $item) {
            $tk = preg_replace('/[^a-z0-9]+/', '', mb_strtolower((string) ($item['title'] ?? ''))) ?? '';
            if ($tk === '' || isset($seenTitles[$tk])) {
                continue;
            }
            $seenTitles[$tk] = true;
            $merged[] = $item;
        }
        usort($merged, fn($a, $b) => ($b['timestamp'] ?? 0) <=> ($a['timestamp'] ?? 0));

        return [
            'internal' => self::searchInternal($query, 4),
            'web_news' => array_slice($merged, 0, $limit),
        ];
    }

    public static function isNewsOrIncidentQuery(string $text): bool
    {
        return (bool) preg_match(
            '/\b(cari\s+info|cari\s+informasi|cari\s+berita|carikan\s+info|carikan\s+informasi|carikan\s+berita|informasi\s+berita|info\s+berita|informasi\s+kejadian|berita\s+kejadian|cari(kan)?\s+(tahu|tau|kabar|kejadian|peristiwa|insiden)|ada\s+kejadian|kejadian\s+di|google\s+berita|cari\s+di\s+google|kumpulkan\s+link|kumpulkan\s+berita|link\s+berita|tautan\s+berita|daftar\s+link|daftar\s+berita|kliping|pemberitaan|berita\s+terkini|berita\s+hari\s+ini|berita\s+terbaru|berita\s+terkait|berita\s+tentang|berita\s+mengenai|artikel\s+terkait|info\s+kejadian|informasi\s+terkait|berita-?beritanya|beritanya|link\s+beritanya|tautan\s+beritanya|cari(kan)?\s+berita-?beritanya|ada\s+beritanya|mana\s+beritanya|artikelnya|kebakaran|banjir|longsor|gempa|kecelakaan|bencana|angin\s+kencang|puting\s+beliung|erupsi|kronologi|insiden|update\s+berita|kabar\s+terbaru)\b/iu',
            $text
        );
    }

    public static function isGenericNewsFollowup(string $text): bool
    {
        $clean = trim((string) preg_replace('/@\S+/u', ' ', $text));
        $clean = trim((string) preg_replace('/\s+/u', ' ', $clean), " \t\n\r\0\x0B?!.:;,");
        if ($clean === '') {
            return false;
        }
        return (bool) preg_match(
            '/^(tolong\s+|coba\s+)?(cari(kan)?|kasih|kirim(kan)?|mana|ada|lihat|cek|share)?\s*(link\s+|tautan\s+|daftar\s+)?(berita-?beritanya|beritanya|artikelnya|pemberitaannya|kabarnya|beritanya\s+(apa\s+saja|dong|ya|mana|tidak|gak))(\s+(dong|ya|pak|bu|min|bot|tidak|gak|nggak|apa\s+saja))?$/iu',
            $clean
        );
    }

    public static function isLinkCollectionQuery(string $text): bool
    {
        return (bool) preg_match('/\b(link\s+berita|tautan\s+berita|kumpulkan\s+link|kumpulkan\s+berita|daftar\s+link|daftar\s+berita|kliping|carikan\s+link|cari\s+link)\b/iu', $text);
    }

    public static function extractSearchQuery(string $text): string
    {
        $q = trim($text);
        // Strip leading command phrases
        $q = preg_replace(
            '/^(tolong\s+)?(kumpulkan|cari(kan)?|cek|lihat|ringkas(kan)?|rangkum(kan)?|berikan|kasih|buatkan)\s+(daftar\s+)?(link|tautan|kliping|info(rmasi)?|berita|kabar|artikel|update|kejadian|peristiwa|insiden)(\s+(berita|artikel|info(rmasi)?|kejadian|peristiwa))?\s*(terkait|tentang|mengenai|soal|terbaru|hari\s+ini|di\s+google|dari\s+google)?\s*(kejadian|peristiwa|insiden)?\s*/iu',
            '',
            $q
        ) ?? $q;
        $q = preg_replace('/^(link|tautan|kliping|info(rmasi)?|berita|kabar|kejadian|peristiwa)\s+(terkait|tentang|mengenai|soal)\s+/iu', '', $q) ?? $q;
        $q = preg_replace('/\b(di\s+google|dari\s+google|atau\s+lainnya)\b/iu', ' ', $q) ?? $q;
        // Strip verbose Indonesian filler phrases that hurt news search recall
        $q = preg_replace('/\b(yang\s+diselenggarakan(\s+oleh)?|yang\s+digelar(\s+oleh)?|yang\s+diadakan(\s+oleh)?|peringatan)\b/iu', ' ', $q) ?? $q;
        $q = trim((string) preg_replace('/\s+/u', ' ', $q), " \t\n\r\0\x0B?!.:;");

        // Deduplicate repeated words (e.g. "Hari Relawan PMI PMI Jawa Tengah" -> "Hari Relawan PMI Jawa Tengah")
        $words = preg_split('/\s+/u', $q) ?: [];
        $seen = [];
        $cleanWords = [];
        foreach ($words as $w) {
            $low = mb_strtolower($w);
            if ($low === 'pmi' && isset($seen['pmi'])) {
                continue;
            }
            $seen[$low] = true;
            $cleanWords[] = $w;
        }
        $q = trim(implode(' ', $cleanWords));

        return $q !== '' ? $q : trim($text);
    }

    public static function formatLinksForWhatsApp(string $query, array $results): string
    {
        $lines = [];
        $num = 1;

        if (!empty($results['web_news'])) {
            foreach ($results['web_news'] as $item) {
                $lines[] = "{$num}. *{$item['title']}*\n   📰 {$item['source']} ({$item['date']})\n   🔗 {$item['url']}";
                $num++;
            }
        }

        if (!empty($results['internal'])) {
            foreach ($results['internal'] as $item) {
                $lines[] = "{$num}. *{$item['title']}*\n   🏢 {$item['source']} ({$item['date']})";
                $num++;
            }
        }

        if (empty($lines)) {
            return "Maaf, belum ditemukan link berita online maupun laporan internal untuk kata kunci *\"{$query}\"*.\nCoba gunakan kata kunci yang lebih singkat.";
        }

        $total = count($lines);
        return "📰 *Kumpulan Link Berita: {$query}* ({$total} hasil terbaru)\n\n" . implode("\n\n", $lines);
    }

    public static function formatContextForAI(string $query, array $results): string
    {
        $ctx = "\n\n=== HASIL PENCARIAN BERITA & DATA AKTUAL UNTUK: \"{$query}\" ===\n";
        $hasData = false;

        if (!empty($results['internal'])) {
            $hasData = true;
            $ctx .= "\n[SUMBER INTERNAL PMI JATENG]\n";
            foreach ($results['internal'] as $i => $item) {
                $ctx .= ($i + 1) . ". [{$item['source']}] {$item['title']} ({$item['date']})\n   {$item['summary']}\n";
            }
        }

        if (!empty($results['web_news'])) {
            $hasData = true;
            $ctx .= "\n[BERITA MEDIA ONLINE TERKINI (GOOGLE NEWS & BING NEWS INDONESIA)]\n";
            foreach ($results['web_news'] as $i => $item) {
                $ctx .= ($i + 1) . ". Judul: {$item['title']}\n"
                    . "   Media: {$item['source']} | Tanggal: {$item['date']}\n"
                    . ($item['snippet'] !== '' ? "   Ringkasan: {$item['snippet']}\n" : '')
                    . "   Link: {$item['url']}\n";
            }
        }

        if (!$hasData) {
            $ctx .= "(TIDAK DITEMUKAN berita maupun laporan internal yang cocok untuk kata kunci ini.)\n";
        }

        $ctx .= "\nATURAN KERAS MERINGKAS BERITA:\n"
            . "1. Buat ringkasan berita HANYA berdasarkan fakta yang tertulis di sumber di atas.\n"
            . "2. DILARANG KERAS mengarang detail (korban, penyebab, jam, lokasi spesifik) yang tidak ada di sumber di atas.\n"
            . "3. Jika tidak ditemukan berita di atas, katakan dengan jujur bahwa belum ditemukan berita terbaru terkait topik tersebut di media online maupun Posko PMI.\n"
            . "4. Selalu cantumkan nama media sumber, tanggal berita, dan tautan link asli berita yang diringkas.\n"
            . "5. Gunakan format poin WhatsApp yang rapi (*tebal* dan • poin). DILARANG pakai tabel Markdown (|---|) atau tag HTML (<br>).\n";

        return $ctx;
    }

    private static function searchInternal(string $query, int $limit): array
    {
        $words = array_values(array_filter(
            preg_split('/[\s,\.\-]+/u', mb_strtolower($query)) ?: [],
            fn($w) => mb_strlen($w) >= 3 && !in_array($w, ['yang', 'dan', 'di', 'ke', 'dari', 'untuk', 'terkait', 'tentang', 'kab', 'kota', 'hari', 'ini'], true)
        ));
        if (empty($words)) {
            return [];
        }
        $keywords = array_slice($words, 0, 4);
        $items = [];

        // 1. Verified Information Center reports
        try {
            $conds = [];
            $params = [];
            foreach ($keywords as $kw) {
                $conds[] = '(title LIKE ? OR location LIKE ? OR summary LIKE ?)';
                $like = "%{$kw}%";
                array_push($params, $like, $like, $like);
            }
            $rows = Database::fetchAll(
                "SELECT report_type, title, location, summary, incident_date
                 FROM info_reports
                 WHERE deleted_at IS NULL AND verification_status IN ('verified','published_ready')
                   AND (" . implode(' OR ', $conds) . ")
                 ORDER BY incident_date DESC LIMIT {$limit}",
                $params
            );
            foreach ($rows as $r) {
                $items[] = [
                    'source' => 'Posko/Info PMI (' . strtoupper((string) $r['report_type']) . ')',
                    'title' => (string) $r['title'] . ($r['location'] ? " ({$r['location']})" : ''),
                    'date' => (string) ($r['incident_date'] ?? '-'),
                    'summary' => mb_substr((string) ($r['summary'] ?? ''), 0, 260),
                ];
            }
        } catch (\Throwable) {
        }

        // 2. Media Monitoring clippings
        try {
            $conds = [];
            $params = [];
            foreach ($keywords as $kw) {
                $conds[] = '(title LIKE ? OR ai_summary LIKE ? OR keyword_matched LIKE ?)';
                $like = "%{$kw}%";
                array_push($params, $like, $like, $like);
            }
            $rows = Database::fetchAll(
                "SELECT title, source_name, published_at, ai_summary
                 FROM media_monitoring
                 WHERE (" . implode(' OR ', $conds) . ")
                 ORDER BY published_at DESC LIMIT {$limit}",
                $params
            );
            foreach ($rows as $r) {
                $items[] = [
                    'source' => 'Monitoring: ' . ($r['source_name'] ?: 'Media'),
                    'title' => (string) $r['title'],
                    'date' => (string) ($r['published_at'] ?? '-'),
                    'summary' => mb_substr((string) ($r['ai_summary'] ?? ''), 0, 260),
                ];
            }
        } catch (\Throwable) {
        }

        return array_slice($items, 0, $limit);
    }

    private static function searchGoogleNewsRss(string $query, int $limit): array
    {
        $url = 'https://news.google.com/rss/search?q=' . urlencode($query) . '&hl=id&gl=ID&ceid=ID:id';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; PMIVirtualOfficeBot/1.0)',
        ]);
        $xmlStr = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (!is_string($xmlStr) || $xmlStr === '' || $httpCode >= 400) {
            return [];
        }

        $prev = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($xmlStr);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        if ($xml === false || !isset($xml->channel->item)) {
            return [];
        }

        $articles = [];
        foreach ($xml->channel->item as $item) {
            $rawTitle = html_entity_decode(trim((string) $item->title), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $source = trim((string) ($item->source ?? ''));
            if ($source === '' && str_contains($rawTitle, ' - ')) {
                $parts = explode(' - ', $rawTitle);
                $source = trim((string) array_pop($parts));
                $rawTitle = trim(implode(' - ', $parts));
            } elseif ($source !== '' && str_ends_with(mb_strtolower($rawTitle), ' - ' . mb_strtolower($source))) {
                $rawTitle = trim(mb_substr($rawTitle, 0, mb_strlen($rawTitle) - mb_strlen($source) - 3));
            }
            $pubRaw = trim((string) $item->pubDate);
            $ts = $pubRaw !== '' ? strtotime($pubRaw) : false;
            $dateStr = $ts ? date('d M Y H:i', $ts) : $pubRaw;

            $desc = html_entity_decode(strip_tags((string) $item->description), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $desc = trim((string) preg_replace('/\s+/u', ' ', $desc));
            if (mb_strtolower($desc) === mb_strtolower($rawTitle)) {
                $desc = '';
            }

            $articles[] = [
                'title' => $rawTitle,
                'source' => $source ?: 'Media Online',
                'date' => $dateStr,
                'snippet' => mb_substr($desc, 0, 240),
                'url' => trim((string) $item->link),
                'timestamp' => $ts ?: 0,
            ];
            if (count($articles) >= $limit * 2) {
                break;
            }
        }

        // Sort newest first so latest breaking news is prioritized
        usort($articles, fn($a, $b) => $b['timestamp'] <=> $a['timestamp']);
        return array_slice($articles, 0, $limit);
    }

    private static function buildBroadFallbackQuery(string $query): string
    {
        $words = array_values(array_filter(
            preg_split('/[\s,\.\-]+/u', mb_strtolower($query)) ?: [],
            fn($w) => mb_strlen($w) >= 3 && !in_array($w, ['yang', 'dan', 'di', 'ke', 'dari', 'untuk', 'terkait', 'tentang', 'mengenai', 'kejadian', 'peristiwa', 'berita', 'info', 'informasi', 'hari', 'ini', 'terbaru'], true)
        ));
        return implode(' ', array_slice($words, 0, 4));
    }

    private static function searchBingNewsRss(string $query, int $limit): array
    {
        if (!function_exists('curl_init')) {
            return [];
        }
        $url = 'https://www.bing.com/news/search?q=' . urlencode($query) . '&format=rss&mkt=id-ID';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 7,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; PMIVirtualOfficeBot/1.0)',
        ]);
        $xmlStr = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (!is_string($xmlStr) || $xmlStr === '' || $httpCode >= 400) {
            return [];
        }

        $prev = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($xmlStr);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        if ($xml === false || !isset($xml->channel->item)) {
            return [];
        }

        $articles = [];
        foreach ($xml->channel->item as $item) {
            $rawTitle = html_entity_decode(trim((string) $item->title), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $pubRaw = trim((string) $item->pubDate);
            $ts = $pubRaw !== '' ? strtotime($pubRaw) : false;
            $dateStr = $ts ? date('d M Y H:i', $ts) : $pubRaw;
            $desc = html_entity_decode(strip_tags((string) $item->description), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $desc = trim((string) preg_replace('/\s+/u', ' ', $desc));

            $link = trim((string) $item->link);
            if (preg_match('/url=([^&]+)/i', $link, $um)) {
                $link = urldecode($um[1]);
            }

            $nsNews = $item->children('http://www.bing.com/schema/news');
            $source = trim((string) ($nsNews->Source ?? 'Bing News'));

            if ($rawTitle === '' || $link === '') {
                continue;
            }
            $articles[] = [
                'title' => $rawTitle,
                'source' => $source ?: 'Media Online',
                'date' => $dateStr,
                'snippet' => mb_substr($desc, 0, 240),
                'url' => $link,
                'timestamp' => $ts ?: 0,
            ];
            if (count($articles) >= $limit * 2) {
                break;
            }
        }

        usort($articles, fn($a, $b) => $b['timestamp'] <=> $a['timestamp']);
        return array_slice($articles, 0, $limit);
    }
}
