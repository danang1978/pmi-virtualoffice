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
        $analytics = Database::fetch(
            'SELECT COALESCE(SUM(impressions),0) AS impressions, COALESCE(SUM(reach),0) AS reach, COALESCE(SUM(likes),0) AS likes, COALESCE(SUM(comments),0) AS comments, COALESCE(SUM(shares),0) AS shares FROM social_analytics'
        );

        View::render('SocialMedia/index', [
            'pageTitle' => 'Social Media Center',
            'activeMenu' => 'social-media',
            'breadcrumbs' => [['label' => 'Social Media Center', 'url' => url('/social-media')]],
            'posts' => $posts,
            'accounts' => $accounts,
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

        $mediaPaths = [];
        if (!empty($request->files['media_file']['tmp_name'])) {
            try {
                $up = Uploader::upload($request->files['media_file'], 'social', 'all', true);
                $mediaPaths[] = $up['file_path'];
            } catch (\Throwable $e) {
                flash('error', 'Upload media gagal: ' . $e->getMessage());
                Response::redirect('/social-media');
            }
        }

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

    public function updateStatus(Request $request): void
    {
        $id = (int) $request->param('id');
        $status = (string) $request->input('status', 'draft');
        if (in_array($status, ['approved', 'published'], true) && !Auth::can('social.approve')) {
            flash('error', 'Persetujuan publikasi konten media sosial memerlukan izin Kepala Bagian.');
            Response::redirect('/social-media');
        }
        $upd = ['status' => $status];
        if ($status === 'approved') {
            $upd['approved_by'] = Auth::id();
        }
        if ($status === 'published') {
            $upd['published_at'] = date('Y-m-d H:i:s');
        }
        Database::update('social_posts', $upd, 'id = ?', [$id]);
        AuditLogger::log('social_post_status', 'social', 'social_post', (string) $id, "Status konten #{$id} diubah ke {$status}");
        flash('success', 'Status konten media sosial diperbarui.');
        Response::redirect('/social-media');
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
