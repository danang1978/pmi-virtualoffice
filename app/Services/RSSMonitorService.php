<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\AuditLogger;
use App\Core\Database;

final class RSSMonitorService
{
    public static function fetchSource(array $source): array
    {
        $url = trim((string) ($source['feed_url'] ?? ''));
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return ['inserted' => 0, 'error' => 'URL feed tidak valid.'];
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_USERAGENT => 'PMI-Jateng-Humas-MediaMonitor/1.0 (+https://pmijateng.or.id)',
        ]);
        $xmlRaw = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($err !== '' || $code >= 400 || !is_string($xmlRaw)) {
            return ['inserted' => 0, 'error' => $err ?: "HTTP {$code}"];
        }

        libxml_use_internal_errors(true);
        $xml = simplexml_load_string($xmlRaw);
        if (!$xml) {
            return ['inserted' => 0, 'error' => 'Feed bukan format RSS/Atom XML yang valid.'];
        }

        $keywords = array_values(array_filter(array_map('trim', explode(',', strtolower((string) ($source['keywords_csv'] ?? ''))))));
        $items = [];
        if (isset($xml->channel->item)) {
            foreach ($xml->channel->item as $item) {
                $items[] = [
                    'title' => trim((string) $item->title),
                    'link' => trim((string) $item->link),
                    'desc' => trim(strip_tags((string) $item->description)),
                    'pubDate' => (string) $item->pubDate,
                ];
            }
        } elseif (isset($xml->entry)) {
            foreach ($xml->entry as $entry) {
                $link = (string) ($entry->link['href'] ?? $entry->link);
                $items[] = [
                    'title' => trim((string) $entry->title),
                    'link' => trim($link),
                    'desc' => trim(strip_tags((string) ($entry->summary ?? $entry->content ?? ''))),
                    'pubDate' => (string) ($entry->updated ?? $entry->published ?? ''),
                ];
            }
        }

        $inserted = 0;
        foreach (array_slice($items, 0, 30) as $it) {
            if ($it['title'] === '' || $it['link'] === '') {
                continue;
            }
            $haystack = strtolower($it['title'] . ' ' . $it['desc']);
            $matched = [];
            if (!empty($keywords)) {
                foreach ($keywords as $kw) {
                    if ($kw !== '' && str_contains($haystack, $kw)) {
                        $matched[] = $kw;
                    }
                }
                if (empty($matched)) {
                    continue;
                }
            }

            $hash = hash('sha256', $it['link']);
            $exists = Database::fetch('SELECT id FROM media_monitoring WHERE url_hash = ?', [$hash]);
            if ($exists) {
                continue;
            }

            $pubDate = !empty($it['pubDate']) && strtotime($it['pubDate']) ? date('Y-m-d H:i:s', strtotime($it['pubDate'])) : date('Y-m-d H:i:s');
            Database::insert('media_monitoring', [
                'source_id' => (int) $source['id'],
                'title' => mb_substr($it['title'], 0, 295),
                'source_name' => $source['name'],
                'original_url' => mb_substr($it['link'], 0, 695),
                'url_hash' => $hash,
                'published_date' => $pubDate,
                'excerpt' => mb_substr($it['desc'], 0, 1500),
                'category' => 'Monitoring RSS',
                'keywords_matched' => implode(', ', $matched),
                'sentiment' => 'neutral',
                'verification_status' => 'unverified',
            ]);
            $inserted++;
        }

        Database::update('media_monitoring_sources', ['last_fetched_at' => date('Y-m-d H:i:s')], 'id = ?', [(int) $source['id']]);
        if ($inserted > 0) {
            AuditLogger::log('rss_fetch', 'monitoring', 'source', (string) $source['id'], "Menarik {$inserted} berita baru dari {$source['name']}");
            AutomationService::trigger('media_monitoring.new_items', ['source' => $source['name'], 'count' => $inserted]);
        }

        return ['inserted' => $inserted, 'error' => null];
    }
}
