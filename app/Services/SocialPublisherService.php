<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\AuditLogger;
use App\Core\Database;

/**
 * Auto-publishes approved social_posts to connected Social Media channels:
 * 1. Direct Meta Graph API (Facebook Page & Instagram Business Account)
 * 2. Universal Auto-Publish Webhook (e.g. n8n / Make / Buffer) for all platforms (IG, FB, TikTok, X, YouTube)
 */
final class SocialPublisherService
{
    public static function getConfig(): array
    {
        $rows = Database::fetchAll("SELECT setting_key, setting_value FROM settings WHERE setting_key LIKE 'social_autopub_%'");
        $map = [];
        foreach ($rows as $r) {
            $map[$r['setting_key']] = $r['setting_value'];
        }
        return [
            'enabled' => ($map['social_autopub_enabled'] ?? '0') === '1',
            'webhook_url' => trim((string) ($map['social_autopub_webhook_url'] ?? '')),
            'webhook_secret' => trim((string) ($map['social_autopub_webhook_secret'] ?? '')),
        ];
    }

    public static function saveSetting(string $key, string $val, ?int $userId = null): void
    {
        $exists = Database::fetch('SELECT id FROM settings WHERE setting_key = ? LIMIT 1', [$key]);
        if ($exists) {
            Database::update('settings', ['setting_value' => $val, 'updated_by' => $userId], 'id = ?', [(int) $exists['id']]);
        } else {
            Database::insert('settings', [
                'setting_group' => 'social_media',
                'setting_key' => $key,
                'setting_value' => $val,
                'setting_type' => 'string',
                'updated_by' => $userId,
            ]);
        }
    }

    /**
     * Publish an approved social post via Direct Meta Graph API (if configured) and/or Auto-Publish Webhook.
     *
     * @return array{published:bool, channel:string, external_url:?string, message:string}
     */
    public static function publish(array $post): array
    {
        $platform = strtolower(trim((string) ($post['platform'] ?? 'instagram')));
        $caption = trim((string) ($post['caption'] ?? ''));
        $hashtags = trim((string) ($post['hashtags'] ?? ''));
        $fullText = $caption;
        if ($hashtags !== '' && !str_contains($caption, $hashtags)) {
            $fullText .= "\n\n" . $hashtags;
        }

        $mediaPaths = self::decodeMediaPaths($post['media_paths'] ?? null);
        $mediaUrls = array_map(fn(string $p) => self::absoluteUploadUrl($p), $mediaPaths);

        // 1. Try Direct Meta Graph API if an active account with token is configured for this platform
        if (in_array($platform, ['facebook', 'instagram'], true)) {
            $acc = Database::fetch(
                'SELECT * FROM social_accounts WHERE platform = ? AND is_active = 1 AND api_configured = 1 AND access_token_encrypted IS NOT NULL LIMIT 1',
                [$platform]
            );
            if ($acc) {
                $token = decrypt_secret((string) $acc['access_token_encrypted']);
                $accountId = trim((string) ($acc['account_handle'] ?? ''));
                if ($token !== '' && $accountId !== '') {
                    $metaRes = $platform === 'facebook'
                        ? self::publishFacebook($accountId, $token, $fullText, $mediaUrls)
                        : self::publishInstagram($accountId, $token, $fullText, $mediaUrls);
                    if ($metaRes['published']) {
                        AuditLogger::log('social_autopub_meta', 'social', 'social_post', (string) $post['id'], "Auto-publish {$platform} berhasil via Meta Graph API");
                        return $metaRes;
                    }
                    // If Meta failed, still try webhook fallback if configured; otherwise return Meta error
                    $cfg = self::getConfig();
                    if ($cfg['webhook_url'] === '') {
                        return $metaRes;
                    }
                }
            }
        }

        // 2. Try Universal Auto-Publish Webhook (n8n / Make / Buffer / custom)
        $cfg = self::getConfig();
        if ($cfg['webhook_url'] !== '') {
            return self::publishViaWebhook($cfg, $post, $fullText, $mediaUrls);
        }

        return [
            'published' => false,
            'channel' => 'none',
            'external_url' => null,
            'message' => 'Konten disetujui (Approved). Untuk auto-publish otomatis ke medsos, lengkapi Token Facebook/Instagram atau Webhook n8n di tombol "Koneksi Auto-Publish".',
        ];
    }

    private static function publishFacebook(string $pageId, string $token, string $message, array $mediaUrls): array
    {
        if (!empty($mediaUrls)) {
            $endpoint = "https://graph.facebook.com/v20.0/{$pageId}/photos";
            $payload = ['url' => $mediaUrls[0], 'caption' => $message, 'access_token' => $token];
        } else {
            $endpoint = "https://graph.facebook.com/v20.0/{$pageId}/feed";
            $payload = ['message' => $message, 'access_token' => $token];
        }

        $res = self::httpPostForm($endpoint, $payload);
        if ($res['code'] >= 200 && $res['code'] < 300 && !empty($res['json']['id'])) {
            $postId = (string) ($res['json']['post_id'] ?? $res['json']['id']);
            return [
                'published' => true,
                'channel' => 'facebook_api',
                'external_url' => 'https://www.facebook.com/' . $postId,
                'message' => 'Berhasil auto-publish ke Facebook Page!',
            ];
        }
        $err = (string) ($res['json']['error']['message'] ?? $res['error'] ?? ('HTTP ' . $res['code']));
        return [
            'published' => false,
            'channel' => 'facebook_api',
            'external_url' => null,
            'message' => 'Gagal auto-publish Facebook: ' . $err,
        ];
    }

    private static function publishInstagram(string $igUserId, string $token, string $caption, array $mediaUrls): array
    {
        if (empty($mediaUrls)) {
            return [
                'published' => false,
                'channel' => 'instagram_api',
                'external_url' => null,
                'message' => 'Instagram Graph API memerlukan minimal 1 foto lampiran agar bisa dipublikasikan otomatis. Lampirkan foto terlebih dahulu.',
            ];
        }

        // Step 1: Create media container
        $cRes = self::httpPostForm("https://graph.facebook.com/v20.0/{$igUserId}/media", [
            'image_url' => $mediaUrls[0],
            'caption' => $caption,
            'access_token' => $token,
        ]);
        $creationId = (string) ($cRes['json']['id'] ?? '');
        if ($cRes['code'] < 200 || $cRes['code'] >= 300 || $creationId === '') {
            $err = (string) ($cRes['json']['error']['message'] ?? $cRes['error'] ?? ('HTTP ' . $cRes['code']));
            return [
                'published' => false,
                'channel' => 'instagram_api',
                'external_url' => null,
                'message' => 'Gagal membuat media container Instagram: ' . $err,
            ];
        }

        // Step 2: Publish container
        $pRes = self::httpPostForm("https://graph.facebook.com/v20.0/{$igUserId}/media_publish", [
            'creation_id' => $creationId,
            'access_token' => $token,
        ]);
        if ($pRes['code'] >= 200 && $pRes['code'] < 300 && !empty($pRes['json']['id'])) {
            return [
                'published' => true,
                'channel' => 'instagram_api',
                'external_url' => 'https://www.instagram.com/',
                'message' => 'Berhasil auto-publish ke Instagram Business (Media ID: ' . $pRes['json']['id'] . ')!',
            ];
        }
        $err = (string) ($pRes['json']['error']['message'] ?? $pRes['error'] ?? ('HTTP ' . $pRes['code']));
        return [
            'published' => false,
            'channel' => 'instagram_api',
            'external_url' => null,
            'message' => 'Gagal publish Instagram: ' . $err,
        ];
    }

    private static function publishViaWebhook(array $cfg, array $post, string $fullText, array $mediaUrls): array
    {
        $payload = [
            'event' => 'social_post.approved',
            'post_id' => (int) ($post['id'] ?? 0),
            'platform' => (string) ($post['platform'] ?? 'instagram'),
            'content_type' => (string) ($post['content_type'] ?? 'feed'),
            'title' => (string) ($post['title'] ?? ''),
            'caption' => (string) ($post['caption'] ?? ''),
            'hashtags' => (string) ($post['hashtags'] ?? ''),
            'full_text' => $fullText,
            'media_urls' => $mediaUrls,
            'scheduled_at' => $post['scheduled_at'] ?? null,
            'timestamp' => date('c'),
        ];

        $headers = ['Content-Type: application/json', 'Accept: application/json'];
        if ($cfg['webhook_secret'] !== '') {
            $headers[] = 'X-PMI-Webhook-Secret: ' . $cfg['webhook_secret'];
        }

        $ch = curl_init($cfg['webhook_url']);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 18,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($err === '' && $code >= 200 && $code < 300) {
            $json = is_string($raw) ? json_decode($raw, true) : null;
            $extUrl = is_array($json) ? (string) ($json['post_url'] ?? $json['url'] ?? '') : '';
            AuditLogger::log('social_autopub_webhook', 'social', 'social_post', (string) ($post['id'] ?? 0), 'Auto-publish diteruskan ke Webhook Medsos');
            return [
                'published' => true,
                'channel' => 'webhook',
                'external_url' => $extUrl ?: null,
                'message' => 'Berhasil dikirim ke Webhook Auto-Publish Medsos (HTTP ' . $code . ')!',
            ];
        }

        return [
            'published' => false,
            'channel' => 'webhook',
            'external_url' => null,
            'message' => 'Gagal menghubungi Webhook Auto-Publish: ' . ($err ?: ('HTTP ' . $code)),
        ];
    }

    public static function decodeMediaPaths(mixed $raw): array
    {
        if (is_array($raw)) {
            return array_values(array_filter(array_map('strval', $raw)));
        }
        $str = trim((string) ($raw ?? ''));
        if ($str === '') {
            return [];
        }
        $decoded = json_decode($str, true);
        if (is_array($decoded)) {
            return array_values(array_filter(array_map('strval', $decoded)));
        }
        return [$str];
    }

    public static function absoluteUploadUrl(string $path): string
    {
        $path = trim($path);
        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }
        return url('/uploads/' . ltrim($path, '/'));
    }

    private static function httpPostForm(string $url, array $fields): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_POSTFIELDS => http_build_query($fields),
        ]);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        return [
            'code' => $code,
            'error' => $err,
            'json' => is_string($raw) ? (json_decode($raw, true) ?: []) : [],
        ];
    }
}
