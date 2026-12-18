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
use App\Services\AutomationService;
use App\Services\ExportService;
use App\Services\NotificationService;

final class NewsroomController
{
    public function index(Request $request): void
    {
        self::ensurePressReleaseMediaColumn();
        $status = trim((string) $request->input('status', ''));
        $sql = 'SELECT n.*, c.name AS category_name FROM news n LEFT JOIN news_categories c ON c.id = n.category_id WHERE n.deleted_at IS NULL';
        $params = [];
        if ($status !== '') {
            $sql .= ' AND n.status = ?';
            $params[] = $status;
        }
        $sql .= ' ORDER BY n.updated_at DESC';

        $newsList = Database::fetchAll($sql, $params);
        $categories = Database::fetchAll('SELECT * FROM news_categories ORDER BY name ASC');
        $pressReleases = Database::fetchAll('SELECT * FROM press_releases WHERE deleted_at IS NULL ORDER BY updated_at DESC LIMIT 20');

        View::render('Newsroom/index', [
            'pageTitle' => 'Newsroom — Manajemen Berita & Siaran Pers',
            'activeMenu' => 'newsroom',
            'breadcrumbs' => [['label' => 'Newsroom', 'url' => url('/newsroom')]],
            'newsList' => $newsList,
            'categories' => $categories,
            'pressReleases' => $pressReleases,
            'statusFilter' => $status,
        ]);
    }

    public function show(Request $request): void
    {
        $id = (int) $request->param('id');
        $article = Database::fetch(
            'SELECT n.*, c.name AS category_name FROM news n LEFT JOIN news_categories c ON c.id = n.category_id WHERE n.id = ? AND n.deleted_at IS NULL',
            [$id]
        );
        if (!$article) {
            Response::html(View::renderError(404, 'Berita tidak ditemukan.'), 404);
        }

        $revisions = Database::fetchAll(
            'SELECT r.*, u.name AS reviser_name FROM news_revisions r LEFT JOIN users u ON u.id = r.revised_by WHERE r.news_id = ? ORDER BY r.version_no DESC',
            [$id]
        );
        $approvals = Database::fetchAll(
            'SELECT a.*, u.name AS approver_name FROM news_approvals a LEFT JOIN users u ON u.id = a.approver_id WHERE a.news_id = ? ORDER BY a.id DESC',
            [$id]
        );
        $categories = Database::fetchAll('SELECT * FROM news_categories ORDER BY name ASC');

        View::render('Newsroom/detail', [
            'pageTitle' => $article['title'],
            'activeMenu' => 'newsroom',
            'breadcrumbs' => [
                ['label' => 'Newsroom', 'url' => url('/newsroom')],
                ['label' => 'Detail Berita', 'url' => url('/newsroom/' . $id)],
            ],
            'article' => $article,
            'revisions' => $revisions,
            'approvals' => $approvals,
            'categories' => $categories,
        ]);
    }

    public function store(Request $request): void
    {
        $title = trim((string) $request->input('title', ''));
        $content = trim((string) $request->input('content', ''));
        if ($title === '' || $content === '') {
            flash('error', 'Judul dan isi berita wajib diisi.');
            Response::redirect('/newsroom');
        }

        $featuredPath = null;
        if (!empty($request->files['featured_image']['tmp_name'])) {
            try {
                $up = Uploader::upload($request->files['featured_image'], 'news', 'images', true);
                $featuredPath = $up['file_path'];
            } catch (\Throwable $e) {
                flash('error', 'Upload foto utama gagal: ' . $e->getMessage());
                Response::redirect('/newsroom');
            }
        }

        $slug = slugify($title) . '-' . substr((string) time(), -4);
        $id = Database::insert('news', [
            'category_id' => (int) $request->input('category_id', 0) ?: null,
            'title' => $title,
            'slug' => $slug,
            'lead_paragraph' => trim((string) $request->input('lead_paragraph', '')),
            'content' => $content,
            'featured_image' => $featuredPath,
            'tags_csv' => trim((string) $request->input('tags_csv', '')),
            'author_name' => trim((string) $request->input('author_name', Auth::user()['name'] ?? 'Humas PMI')),
            'author_id' => Auth::id(),
            'event_date' => $request->input('event_date') ?: null,
            'event_location' => trim((string) $request->input('event_location', '')),
            'status' => 'draft',
            'ai_assisted' => (int) $request->input('ai_assisted', 0),
        ]);

        Database::insert('news_revisions', [
            'news_id' => $id,
            'version_no' => 1,
            'title' => $title,
            'lead_paragraph' => trim((string) $request->input('lead_paragraph', '')),
            'content' => $content,
            'revision_note' => 'Versi awal dibuat',
            'revised_by' => Auth::id(),
        ]);

        AuditLogger::log('news_created', 'newsroom', 'news', (string) $id, "Membuat draft berita: {$title}");
        flash('success', 'Draft berita berhasil disimpan.');
        Response::redirect('/newsroom/' . $id);
    }

    public function update(Request $request): void
    {
        $id = (int) $request->param('id');
        $article = Database::fetch('SELECT * FROM news WHERE id = ? AND deleted_at IS NULL', [$id]);
        if (!$article) {
            Response::redirect('/newsroom');
        }

        $title = trim((string) $request->input('title', $article['title']));
        $lead = trim((string) $request->input('lead_paragraph', (string) $article['lead_paragraph']));
        $content = trim((string) $request->input('content', $article['content']));

        $update = [
            'category_id' => (int) $request->input('category_id', 0) ?: null,
            'title' => $title,
            'lead_paragraph' => $lead,
            'content' => $content,
            'tags_csv' => trim((string) $request->input('tags_csv', (string) $article['tags_csv'])),
            'event_date' => $request->input('event_date') ?: $article['event_date'],
            'event_location' => trim((string) $request->input('event_location', (string) $article['event_location'])),
        ];

        if (!empty($request->files['featured_image']['tmp_name'])) {
            $up = Uploader::upload($request->files['featured_image'], 'news', 'images', true);
            $update['featured_image'] = $up['file_path'];
        }

        Database::update('news', $update, 'id = ?', [$id]);

        $lastVer = (int) Database::fetchColumn('SELECT COALESCE(MAX(version_no), 0) FROM news_revisions WHERE news_id = ?', [$id]);
        Database::insert('news_revisions', [
            'news_id' => $id,
            'version_no' => $lastVer + 1,
            'title' => $title,
            'lead_paragraph' => $lead,
            'content' => $content,
            'revision_note' => trim((string) $request->input('revision_note', 'Pembaruan naskah')),
            'revised_by' => Auth::id(),
        ]);

        AuditLogger::log('news_updated', 'newsroom', 'news', (string) $id, "Memperbarui berita #{$id}: {$title}");
        flash('success', 'Berita berhasil diperbarui (Revisi v' . ($lastVer + 1) . ').');
        Response::redirect('/newsroom/' . $id);
    }

    public function workflow(Request $request): void
    {
        $id = (int) $request->param('id');
        $action = (string) $request->input('action', '');
        $notes = trim((string) $request->input('notes', ''));
        $article = Database::fetch('SELECT * FROM news WHERE id = ? AND deleted_at IS NULL', [$id]);
        if (!$article) {
            Response::redirect('/newsroom');
        }

        $statusMap = [
            'submitted' => 'review',
            'revision_requested' => 'revision',
            'approved' => 'approved',
            'published' => 'published',
        ];
        if (!isset($statusMap[$action])) {
            flash('error', 'Aksi workflow tidak valid.');
            Response::redirect('/newsroom/' . $id);
        }

        if (in_array($action, ['approved', 'published', 'revision_requested'], true) && !Auth::can('newsroom.approve')) {
            flash('error', 'Hanya Kepala Bagian atau Administrator yang dapat menyetujui/mempublikasikan berita.');
            Response::redirect('/newsroom/' . $id);
        }

        $newStatus = $statusMap[$action];
        $upd = ['status' => $newStatus];
        if ($newStatus === 'published') {
            $upd['published_at'] = date('Y-m-d H:i:s');
        }
        Database::update('news', $upd, 'id = ?', [$id]);

        Database::insert('news_approvals', [
            'news_id' => $id,
            'approver_id' => Auth::id(),
            'action' => $action,
            'notes' => $notes,
        ]);

        if ($action === 'submitted') {
            NotificationService::notifyRole('kepala_bagian', 'approval', 'Persetujuan Berita Diperlukan', "Berita \"{$article['title']}\" menunggu review Anda.", url('/newsroom/' . $id), true);
        } elseif ($action === 'approved') {
            if ($article['author_id']) {
                NotificationService::send((int) $article['author_id'], 'approval', 'Berita Disetujui', "Berita \"{$article['title']}\" telah disetujui Kepala Bagian.", url('/newsroom/' . $id), true);
            }
            AutomationService::trigger('news.approved', ['news_id' => $id, 'title' => $article['title']]);
        } elseif ($action === 'revision_requested' && $article['author_id']) {
            NotificationService::send((int) $article['author_id'], 'revision', 'Revisi Berita Diminta', "Berita \"{$article['title']}\" perlu revisi: {$notes}", url('/newsroom/' . $id), true);
        }

        AuditLogger::log('news_workflow_' . $action, 'newsroom', 'news', (string) $id, "Status berita #{$id} diubah ke {$newStatus}");
        flash('success', "Status berita berhasil diperbarui ke: " . strtoupper($newStatus));
        Response::redirect('/newsroom/' . $id);
    }

    public function generateAi(Request $request): void
    {
        $brief = trim((string) $request->input('brief', ''));
        if ($brief === '') {
            Response::json(['success' => false, 'message' => 'Masukkan fakta kegiatan terlebih dahulu.'], 422);
        }
        $agent = Database::fetch("SELECT * FROM ai_agents WHERE slug = 'ai-journalist' LIMIT 1");
        $prompt = "Susun berita siap edit untuk website PMI Provinsi Jawa Tengah berdasarkan fakta berikut:\n{$brief}\n\nFormat:\nJUDUL: ...\nLEAD: ...\nISI BERITA (5W+1H): ...";
        $res = AIGatewayService::chat($prompt, $agent, [], ['action_type' => 'newsroom_draft', 'use_rag' => true]);
        Response::json($res);
    }

    public function exportArticle(Request $request): void
    {
        $id = (int) $request->param('id');
        $article = Database::fetch('SELECT * FROM news WHERE id = ? AND deleted_at IS NULL', [$id]);
        if (!$article) {
            Response::redirect('/newsroom');
        }
        $html = $this->buildArticleExportHtml($article, true);
        ExportService::sendDoc('berita-' . $article['slug'] . '.doc', $article['title'], $html);
    }

    public function exportArticlePdf(Request $request): void
    {
        $id = (int) $request->param('id');
        $article = Database::fetch('SELECT * FROM news WHERE id = ? AND deleted_at IS NULL', [$id]);
        if (!$article) {
            Response::redirect('/newsroom');
        }
        $html = $this->buildArticleExportHtml($article, false);
        ExportService::sendPrintablePdfView($article['title'], $html);
    }

    private function buildArticleExportHtml(array $article, bool $embedBase64): string
    {
        $html = '<p><strong>Penulis:</strong> ' . e((string) $article['author_name'])
            . ' | <strong>Lokasi:</strong> ' . e((string) ($article['event_location'] ?: '-'))
            . ' | <strong>Tanggal:</strong> ' . e(format_date_id($article['event_date'])) . '</p>';
        if (!empty($article['lead_paragraph'])) {
            $html .= '<p><em>' . e((string) $article['lead_paragraph']) . '</em></p>';
        }
        $html .= ExportService::formatTextToHtml((string) $article['content']);
        if (!empty($article['featured_image'])) {
            $html .= ExportService::renderPhotosHtml([(string) $article['featured_image']], $embedBase64);
        }
        return $html;
    }

    public static function ensurePressReleaseMediaColumn(): void
    {
        try {
            $col = Database::fetch("SHOW COLUMNS FROM press_releases LIKE 'media_paths'");
            if (!$col) {
                Database::execute('ALTER TABLE press_releases ADD COLUMN media_paths TEXT NULL AFTER content');
            }
        } catch (\Throwable) {
        }
    }

    public function storePressRelease(Request $request): void
    {
        self::ensurePressReleaseMediaColumn();
        $title = trim((string) $request->input('title', ''));
        $content = trim((string) $request->input('content', ''));
        if ($title === '' || $content === '') {
            flash('error', 'Judul dan isi siaran pers wajib diisi.');
            Response::redirect('/newsroom');
        }
        $photos = $this->uploadPressPhotos($request->files);
        $id = Database::insert('press_releases', [
            'release_number' => trim((string) $request->input('release_number', '')),
            'title' => $title,
            'content' => $content,
            'media_paths' => !empty($photos) ? json_encode($photos) : null,
            'contact_person' => trim((string) $request->input('contact_person', 'Humas PMI Provinsi Jawa Tengah')),
            'release_date' => $request->input('release_date') ?: date('Y-m-d'),
            'status' => 'draft',
            'created_by' => Auth::id(),
        ]);
        AuditLogger::log('press_release_created', 'newsroom', 'press_release', (string) $id, "Membuat Siaran Pers: {$title}");
        flash('success', 'Siaran pers berhasil disimpan.');
        Response::redirect('/newsroom');
    }

    public function updatePressRelease(Request $request): void
    {
        self::ensurePressReleaseMediaColumn();
        $id = (int) $request->param('id');
        $pr = Database::fetch('SELECT * FROM press_releases WHERE id = ? AND deleted_at IS NULL', [$id]);
        if (!$pr) {
            flash('error', 'Siaran pers tidak ditemukan.');
            Response::redirect('/newsroom');
        }
        $existing = \App\Services\SocialPublisherService::decodeMediaPaths($pr['media_paths'] ?? null);
        $added = $this->uploadPressPhotos($request->files);
        $merged = array_values(array_unique(array_merge($existing, $added)));

        Database::update('press_releases', [
            'release_number' => trim((string) $request->input('release_number', (string) $pr['release_number'])),
            'title' => trim((string) $request->input('title', (string) $pr['title'])),
            'content' => trim((string) $request->input('content', (string) $pr['content'])),
            'contact_person' => trim((string) $request->input('contact_person', (string) $pr['contact_person'])),
            'release_date' => $request->input('release_date') ?: $pr['release_date'],
            'status' => (string) $request->input('status', (string) $pr['status']),
            'media_paths' => !empty($merged) ? json_encode($merged) : null,
        ], 'id = ?', [$id]);

        AuditLogger::log('press_release_updated', 'newsroom', 'press_release', (string) $id, "Memperbarui Siaran Pers #{$id}");
        flash('success', 'Siaran pers & lampiran foto berhasil diperbarui.');
        Response::redirect('/newsroom');
    }

    public function exportPressReleaseDoc(Request $request): void
    {
        $pr = $this->findPressReleaseOrRedirect((int) $request->param('id'));
        $html = $this->buildPressReleaseExportHtml($pr, true);
        ExportService::sendDoc('siaran-pers-' . $pr['id'] . '.doc', $pr['title'], $html);
    }

    public function exportPressReleasePdf(Request $request): void
    {
        $pr = $this->findPressReleaseOrRedirect((int) $request->param('id'));
        $html = $this->buildPressReleaseExportHtml($pr, false);
        ExportService::sendPrintablePdfView($pr['title'], $html);
    }

    private function findPressReleaseOrRedirect(int $id): array
    {
        $pr = Database::fetch('SELECT * FROM press_releases WHERE id = ? AND deleted_at IS NULL', [$id]);
        if (!$pr) {
            flash('error', 'Siaran pers tidak ditemukan.');
            Response::redirect('/newsroom');
        }
        return $pr;
    }

    private function buildPressReleaseExportHtml(array $pr, bool $embedBase64): string
    {
        $photos = \App\Services\SocialPublisherService::decodeMediaPaths($pr['media_paths'] ?? null);
        $html = '<p><strong>Nomor:</strong> ' . e((string) ($pr['release_number'] ?: '-'))
            . ' | <strong>Tanggal:</strong> ' . e(format_date_id($pr['release_date']))
            . ' | <strong>Narahubung:</strong> ' . e((string) ($pr['contact_person'] ?: 'Humas PMI Jateng')) . '</p>';
        $html .= ExportService::formatTextToHtml((string) $pr['content']);
        $html .= ExportService::renderPhotosHtml($photos, $embedBase64);
        return $html;
    }

    private function uploadPressPhotos(array $files): array
    {
        $paths = [];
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
                    $up = Uploader::upload($one, 'news', 'images', true);
                    $paths[] = $up['file_path'];
                } catch (\Throwable) {
                }
            }
        }
        return $paths;
    }

    public function delete(Request $request): void
    {
        $id = (int) $request->param('id');
        Database::update('news', ['deleted_at' => date('Y-m-d H:i:s')], 'id = ?', [$id]);
        AuditLogger::log('news_deleted', 'newsroom', 'news', (string) $id, "Menghapus berita #{$id}");
        flash('success', 'Berita berhasil dihapus.');
        Response::redirect('/newsroom');
    }
}
