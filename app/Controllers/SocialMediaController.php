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
use App\Services\ExportService;
use App\Services\SocialPublisherService;

final class SocialMediaController
{
    public function index(Request $request): void
    {
        $platform = trim((string) $request->input('platform', ''));
        $sql = 'SELECT sp.*, u.name AS creator_name FROM social_posts sp LEFT JOIN users u ON u.id = sp.created_by WHERE sp.deleted_at IS NULL';
        $params = [];
        if ($platform !== '') {
            $sql .= ' AND sp.platform = ?';
            $params[] = $platform;
        }
        $sql .= ' ORDER BY COALESCE(sp.scheduled_at, sp.created_at) DESC';

        $posts = Database::fetchAll($sql, $params);
        $accounts = Database::fetchAll('SELECT * FROM social_accounts ORDER BY platform ASC');
        $accByPlatform = [];
        foreach ($accounts as $a) {
            $accByPlatform[$a['platform']] = $a;
        }
        $analytics = Database::fetch(
            'SELECT COALESCE(SUM(impressions),0) AS impressions, COALESCE(SUM(reach),0) AS reach, COALESCE(SUM(likes),0) AS likes, COALESCE(SUM(comments),0) AS comments, COALESCE(SUM(shares),0) AS shares FROM social_analytics'
        );

        View::render('SocialMedia/index', [
            'pageTitle' => 'Social Media Center',
            'activeMenu' => 'social-media',
            'breadcrumbs' => [['label' => 'Social Media Center', 'url' => url('/social-media')]],
            'posts' => $posts,
            'accounts' => $accounts,
            'accByPlatform' => $accByPlatform,
            'autoPubConfig' => SocialPublisherService::getConfig(),
            'analytics' => $analytics,
            'platformFilter' => $platform,
        ]);
    }

    public function store(Request $request): void
    {
        $title = trim((string) $request->input('title', ''));
        $caption = trim((string) $request->input('caption', ''));
        $platform = (string) $request->input('platform', 'instagram');

        if ($title === '' || $caption === '') {
            flash('error', 'Judul konten dan caption wajib diisi.');
            Response::redirect('/social-media');
        }

        $mediaPaths = $this->uploadPhotos($request->files);

        $id = Database::insert('social_posts', [
            'platform' => $platform,
            'content_type' => trim((string) $request->input('content_type', 'feed')),
            'title' => $title,
            'caption' => $caption,
            'hashtags' => trim((string) $request->input('hashtags', '')),
            'media_paths' => !empty($mediaPaths) ? json_encode($mediaPaths) : null,
            'scheduled_at' => $request->input('scheduled_at') ?: null,
            'status' => (string) $request->input('status', 'draft'),
            'created_by' => Auth::id(),
        ]);

        AuditLogger::log('social_post_created', 'social', 'social_post', (string) $id, "Membuat draft konten {$platform}: {$title}");
        flash('success', 'Konten media sosial berhasil ditambahkan.');
        Response::redirect('/social-media');
    }

    public function update(Request $request): void
    {
        $id = (int) $request->param('id');
        $post = Database::fetch('SELECT * FROM social_posts WHERE id = ? AND deleted_at IS NULL', [$id]);
        if (!$post) {
            flash('error', 'Konten tidak ditemukan.');
            Response::redirect('/social-media');
        }

        $existingMedia = SocialPublisherService::decodeMediaPaths($post['media_paths'] ?? null);
        $newMedia = $this->uploadPhotos($request->files);
        $mergedMedia = array_values(array_unique(array_merge($existingMedia, $newMedia)));

        Database::update('social_posts', [
            'platform' => (string) $request->input('platform', $post['platform']),
            'content_type' => trim((string) $request->input('content_type', $post['content_type'])),
            'title' => trim((string) $request->input('title', $post['title'])),
            'caption' => trim((string) $request->input('caption', $post['caption'])),
            'hashtags' => trim((string) $request->input('hashtags', (string) $post['hashtags'])),
            'scheduled_at' => $request->input('scheduled_at') ?: $post['scheduled_at'],
            'media_paths' => !empty($mergedMedia) ? json_encode($mergedMedia) : null,
        ], 'id = ?', [$id]);

        AuditLogger::log('social_post_updated', 'social', 'social_post', (string) $id, "Memperbarui konten & lampiran foto #{$id}");
        flash('success', 'Konten & lampiran foto berhasil diperbarui.');
        Response::redirect('/social-media');
    }

    public function updateStatus(Request $request): void
    {
        $id = (int) $request->param('id');
        $status = (string) $request->input('status', 'draft');
        if (in_array($status, ['approved', 'published'], true) && !Auth::can('social.approve')) {
            flash('error', 'Persetujuan publikasi konten media sosial memerlukan izin Kepala Bagian.');
            Response::redirect('/social-media');
        }

        $post = Database::fetch('SELECT * FROM social_posts WHERE id = ? AND deleted_at IS NULL', [$id]);
        if (!$post) {
            Response::redirect('/social-media');
        }

        $upd = ['status' => $status];
        $flashMsg = 'Status konten media sosial diperbarui.';
        $flashType = 'success';

        if ($status === 'approved') {
            $upd['approved_by'] = Auth::id();
            $autoCfg = SocialPublisherService::getConfig();
            if ($autoCfg['enabled']) {
                $pubRes = SocialPublisherService::publish($post);
                if ($pubRes['published']) {
                    $upd['status'] = 'published';
                    $upd['published_at'] = date('Y-m-d H:i:s');
                    if (!empty($pubRes['external_url'])) {
                        $upd['external_post_url'] = mb_substr((string) $pubRes['external_url'], 0, 490);
                    }
                    $flashMsg = 'Disetujui & ' . $pubRes['message'];
                } else {
                    $flashMsg = $pubRes['message'];
                    $flashType = $pubRes['channel'] === 'none' ? 'success' : 'error';
                }
            }
        } elseif ($status === 'published') {
            $upd['approved_by'] = $post['approved_by'] ?: Auth::id();
            $upd['published_at'] = date('Y-m-d H:i:s');
            if ($request->input('auto_publish', '0') === '1') {
                $pubRes = SocialPublisherService::publish($post);
                if ($pubRes['published']) {
                    if (!empty($pubRes['external_url'])) {
                        $upd['external_post_url'] = mb_substr((string) $pubRes['external_url'], 0, 490);
                    }
                    $flashMsg = $pubRes['message'];
                } else {
                    $flashMsg = 'Ditandai Terbit secara manual. Info auto-publish: ' . $pubRes['message'];
                }
            }
        }

        Database::update('social_posts', $upd, 'id = ?', [$id]);
        AuditLogger::log('social_post_status', 'social', 'social_post', (string) $id, "Status konten #{$id} diubah ke {$upd['status']}");
        flash($flashType, $flashMsg);
        Response::redirect('/social-media');
    }

    public function saveAutoPublishConfig(Request $request): void
    {
        $uid = Auth::id();
        $enabled = isset($request->body['social_autopub_enabled']) ? '1' : '0';
        $webhookUrl = trim((string) $request->input('social_autopub_webhook_url', ''));
        $webhookSecret = trim((string) $request->input('social_autopub_webhook_secret', ''));

        SocialPublisherService::saveSetting('social_autopub_enabled', $enabled, $uid);
        SocialPublisherService::saveSetting('social_autopub_webhook_url', $webhookUrl, $uid);
        SocialPublisherService::saveSetting('social_autopub_webhook_secret', $webhookSecret, $uid);

        // Upsert Facebook & Instagram Graph API credentials in social_accounts
        foreach (['facebook' => 'fb', 'instagram' => 'ig'] as $plat => $pref) {
            $handle = trim((string) $request->input($pref . '_account_id', ''));
            $token = trim((string) $request->input($pref . '_access_token', ''));
            $accName = trim((string) $request->input($pref . '_account_name', 'PMI Provinsi Jawa Tengah'));
            if ($handle !== '' || $token !== '') {
                $existing = Database::fetch('SELECT * FROM social_accounts WHERE platform = ? LIMIT 1', [$plat]);
                $data = [
                    'account_name' => $accName ?: 'PMI Provinsi Jawa Tengah',
                    'account_handle' => $handle ?: ($existing['account_handle'] ?? ''),
                    'is_active' => 1,
                ];
                if ($token !== '') {
                    $data['access_token_encrypted'] = encrypt_secret($token);
                    $data['api_configured'] = 1;
                } elseif ($existing && !empty($existing['access_token_encrypted'])) {
                    $data['api_configured'] = 1;
                }
                if ($existing) {
                    Database::update('social_accounts', $data, 'id = ?', [(int) $existing['id']]);
                } else {
                    $data['platform'] = $plat;
                    Database::insert('social_accounts', $data);
                }
            }
        }

        AuditLogger::log('social_autopub_config', 'social', 'settings', 'social_autopub', 'Memperbarui koneksi Auto-Publish Medsos');
        flash('success', 'Pengaturan Koneksi Auto-Publish Media Sosial berhasil disimpan.');
        Response::redirect('/social-media');
    }

    public function exportDoc(Request $request): void
    {
        $post = $this->findPostOrRedirect((int) $request->param('id'));
        $html = $this->buildExportHtml($post, true);
        ExportService::sendDoc('caption-medsos-' . $post['id'] . '.doc', $post['title'], $html);
    }

    public function exportPdf(Request $request): void
    {
        $post = $this->findPostOrRedirect((int) $request->param('id'));
        $html = $this->buildExportHtml($post, false);
        ExportService::sendPrintablePdfView($post['title'], $html);
    }

    private function findPostOrRedirect(int $id): array
    {
        $post = Database::fetch('SELECT * FROM social_posts WHERE id = ? AND deleted_at IS NULL', [$id]);
        if (!$post) {
            flash('error', 'Konten media sosial tidak ditemukan.');
            Response::redirect('/social-media');
        }
        return $post;
    }

    private function buildExportHtml(array $post, bool $embedBase64): string
    {
        $photos = SocialPublisherService::decodeMediaPaths($post['media_paths'] ?? null);
        $html = '<p><strong>Platform:</strong> ' . e(strtoupper((string) $post['platform']))
            . ' | <strong>Tipe:</strong> ' . e((string) $post['content_type'])
            . ' | <strong>Status:</strong> ' . e(strtoupper((string) $post['status']))
            . ' | <strong>Jadwal:</strong> ' . e(format_date_id($post['scheduled_at'] ?: $post['created_at'], true)) . '</p>';
        $html .= ExportService::formatTextToHtml((string) $post['caption']);
        if (!empty($post['hashtags'])) {
            $html .= '<p style="color:#0d6efd;margin-top:12px;">' . e((string) $post['hashtags']) . '</p>';
        }
        $html .= ExportService::renderPhotosHtml($photos, $embedBase64);
        return $html;
    }

    private function uploadPhotos(array $files): array
    {
        $paths = [];
        // Single file field: media_file
        if (!empty($files['media_file']['tmp_name'])) {
            try {
                $up = Uploader::upload($files['media_file'], 'social', 'all', true);
                $paths[] = $up['file_path'];
            } catch (\Throwable) {
            }
        }
        // Multiple files field: media_files[]
        if (!empty($files['media_files']['name']) && is_array($files['media_files']['name'])) {
            $cnt = count($files['media_files']['name']);
            for ($i = 0; $i < $cnt; $i++) {
                if (empty($files['media_files']['tmp_name'][$i])) {
                    continue;
                }
                $one = [
                    'name' => $files['media_files']['name'][$i],
                    'type' => $files['media_files']['type'][$i] ?? '',
                    'tmp_name' => $files['media_files']['tmp_name'][$i],
                    'error' => $files['media_files']['error'][$i] ?? UPLOAD_ERR_OK,
                    'size' => $files['media_files']['size'][$i] ?? 0,
                ];
                try {
                    $up = Uploader::upload($one, 'social', 'all', true);
                    $paths[] = $up['file_path'];
                } catch (\Throwable) {
                }
            }
        }
        return $paths;
    }

    public function generateCaption(Request $request): void
    {
        $platform = (string) $request->input('platform', 'instagram');
        $topic = trim((string) $request->input('topic', ''));
        if ($topic === '') {
            Response::json(['success' => false, 'message' => 'Topik konten wajib diisi.'], 422);
        }
        $agent = Database::fetch("SELECT * FROM ai_agents WHERE slug = 'ai-social-media' LIMIT 1");
        $res = AIGatewayService::chat("Buatkan caption {$platform} yang menarik, humanis, dan relevan untuk PMI Provinsi Jawa Tengah beserta hashtag untuk topik: {$topic}", $agent, [], ['action_type' => 'social_caption']);
        Response::json($res);
    }

    public function exportCsv(Request $request): void
    {
        $rows = Database::fetchAll('SELECT platform, content_type, title, caption, hashtags, scheduled_at, status FROM social_posts WHERE deleted_at IS NULL ORDER BY created_at DESC');
        ExportService::sendCsv(
            'social-media-calendar-' . date('Ymd') . '.csv',
            ['Platform', 'Tipe', 'Judul', 'Caption', 'Hashtags', 'Jadwal', 'Status'],
            array_map('array_values', $rows)
        );
    }

    public function delete(Request $request): void
    {
        $id = (int) $request->param('id');
        Database::update('social_posts', ['deleted_at' => date('Y-m-d H:i:s')], 'id = ?', [$id]);
        AuditLogger::log('social_post_deleted', 'social', 'social_post', (string) $id, "Menghapus konten medsos #{$id}");
        flash('success', 'Konten media sosial dihapus.');
        Response::redirect('/social-media');
    }
}
