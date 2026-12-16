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

final class MediaLibraryController
{
    public function index(Request $request): void
    {
        $folderId = (int) $request->input('folder_id', 0);
        $q = trim((string) $request->input('q', ''));

        $folders = Database::fetchAll('SELECT * FROM media_folders ORDER BY event_date DESC, id DESC');

        $sql = 'SELECT m.*, f.name AS folder_name FROM media_files m LEFT JOIN media_folders f ON f.id = m.folder_id WHERE m.deleted_at IS NULL';
        $params = [];
        if ($folderId > 0) {
            $sql .= ' AND m.folder_id = ?';
            $params[] = $folderId;
        }
        if ($q !== '') {
            $sql .= ' AND (m.title LIKE ? OR m.event_name LIKE ? OR m.tags_csv LIKE ? OR m.ai_description LIKE ?)';
            $like = "%{$q}%";
            array_push($params, $like, $like, $like, $like);
        }
        $sql .= ' ORDER BY m.created_at DESC LIMIT 60';
        $files = Database::fetchAll($sql, $params);

        View::render('MediaLibrary/index', [
            'pageTitle' => 'Media Library — Dokumentasi Foto & Video',
            'activeMenu' => 'media-library',
            'breadcrumbs' => [['label' => 'Media Library', 'url' => url('/media-library')]],
            'folders' => $folders,
            'files' => $files,
            'folderId' => $folderId,
            'q' => $q,
        ]);
    }

    public function createFolder(Request $request): void
    {
        $name = trim((string) $request->input('name', ''));
        if ($name === '') {
            flash('error', 'Nama folder kegiatan wajib diisi.');
            Response::redirect('/media-library');
        }
        $id = Database::insert('media_folders', [
            'name' => $name,
            'event_date' => $request->input('event_date') ?: null,
            'location' => trim((string) $request->input('location', '')),
            'created_by' => Auth::id(),
        ]);
        AuditLogger::log('media_folder_created', 'media', 'media_folder', (string) $id, "Membuat folder dokumentasi: {$name}");
        flash('success', 'Folder kegiatan berhasil dibuat.');
        Response::redirect('/media-library');
    }

    public function upload(Request $request): void
    {
        $title = trim((string) $request->input('title', ''));
        if (empty($request->files['media_file']['tmp_name'])) {
            flash('error', 'Pilih file foto atau video terlebih dahulu.');
            Response::redirect('/media-library');
        }

        try {
            $up = Uploader::upload($request->files['media_file'], 'media', 'all', true);
            $isVideo = str_starts_with($up['mime_type'], 'video/');
            $id = Database::insert('media_files', [
                'folder_id' => (int) $request->input('folder_id', 0) ?: null,
                'title' => $title ?: $up['original_name'],
                'file_type' => $isVideo ? 'video' : 'photo',
                'category' => trim((string) $request->input('category', 'Kegiatan')),
                'file_path' => $up['file_path'],
                'thumbnail_path' => $up['thumbnail_path'],
                'mime_type' => $up['mime_type'],
                'file_size' => $up['file_size'],
                'event_name' => trim((string) $request->input('event_name', '')),
                'event_date' => $request->input('event_date') ?: null,
                'location' => trim((string) $request->input('location', '')),
                'photographer' => trim((string) $request->input('photographer', Auth::user()['name'] ?? '')),
                'usage_rights' => trim((string) $request->input('usage_rights', 'Internal & Publikasi PMI')),
                'tags_csv' => trim((string) $request->input('tags_csv', '')),
                'uploaded_by' => Auth::id(),
            ]);

            AuditLogger::log('media_uploaded', 'media', 'media_file', (string) $id, "Mengunggah dokumentasi: {$up['original_name']}");
            AutomationService::trigger('media.uploaded', ['media_id' => $id, 'title' => $title ?: $up['original_name'], 'file_type' => $isVideo ? 'video' : 'photo']);
            flash('success', 'Dokumentasi berhasil diunggah.');
        } catch (\Throwable $e) {
            flash('error', 'Upload gagal: ' . $e->getMessage());
        }
        Response::redirect('/media-library');
    }

    public function analyzeImage(Request $request): void
    {
        $id = (int) $request->param('id');
        $media = Database::fetch('SELECT * FROM media_files WHERE id = ? AND deleted_at IS NULL', [$id]);
        if (!$media || $media['file_type'] !== 'photo') {
            Response::json(['success' => false, 'message' => 'Foto tidak ditemukan.'], 404);
        }

        $fullPath = BASE_PATH . '/public/' . ltrim($media['file_path'], '/');
        if (!is_file($fullPath)) {
            Response::json(['success' => false, 'message' => 'File fisik foto tidak ditemukan di server.'], 404);
        }

        $b64 = base64_encode((string) file_get_contents($fullPath));
        $prompt = "Analisis foto dokumentasi kegiatan PMI Provinsi Jawa Tengah ini secara objektif. Buat:\n1. Deskripsi foto 2-3 kalimat siap untuk caption/alt-text berita.\n2. Rekomendasi 5 kata kunci (tags) dipisahkan koma.\n3. Kesesuaian untuk berita utama.";
        $res = AIGatewayService::chat($prompt, null, [], [
            'action_type' => 'image_analysis',
            'image_base64' => $b64,
            'image_mime' => $media['mime_type'],
        ]);

        if ($res['success']) {
            Database::update('media_files', ['ai_description' => $res['content']], 'id = ?', [$id]);
            AuditLogger::log('media_ai_analyzed', 'media', 'media_file', (string) $id, "AI Image Analysis pada foto #{$id}");
        }
        Response::json($res);
    }

    public function delete(Request $request): void
    {
        $id = (int) $request->param('id');
        Database::update('media_files', ['deleted_at' => date('Y-m-d H:i:s')], 'id = ?', [$id]);
        AuditLogger::log('media_deleted', 'media', 'media_file', (string) $id, "Menghapus media #{$id}");
        flash('success', 'Dokumentasi berhasil dihapus.');
        Response::redirect('/media-library');
    }
}
