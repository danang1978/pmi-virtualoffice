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

final class CreativeStudioController
{
    private const OUTPUT_SIZES = [
        'instagram_feed' => ['label' => 'Instagram Feed (1:1)', 'dim' => '1080x1080'],
        'instagram_story' => ['label' => 'Instagram Story / Reels (9:16)', 'dim' => '1080x1920'],
        'instagram_carousel' => ['label' => 'Instagram Carousel (4:5)', 'dim' => '1080x1350'],
        'banner_horizontal' => ['label' => 'Banner Horizontal (16:9)', 'dim' => '1920x1080'],
        'poster_a3' => ['label' => 'Poster Cetak A3/A4', 'dim' => '3508x4961'],
        'videotron' => ['label' => 'Videotron Outdoor', 'dim' => '1920x1080'],
        'youtube_thumbnail' => ['label' => 'Thumbnail YouTube', 'dim' => '1280x720'],
    ];

    public function index(Request $request): void
    {
        $assets = Database::fetchAll(
            'SELECT ca.*, u.name AS creator_name FROM creative_assets ca LEFT JOIN users u ON u.id = ca.created_by WHERE ca.deleted_at IS NULL ORDER BY ca.created_at DESC'
        );

        View::render('CreativeStudio/index', [
            'pageTitle' => 'Creative Studio',
            'activeMenu' => 'creative-studio',
            'breadcrumbs' => [['label' => 'Creative Studio', 'url' => url('/creative-studio')]],
            'assets' => $assets,
            'outputSizes' => self::OUTPUT_SIZES,
        ]);
    }

    public function store(Request $request): void
    {
        $title = trim((string) $request->input('title', ''));
        $sizeKey = (string) $request->input('output_size', 'instagram_feed');
        if ($title === '') {
            flash('error', 'Judul proyek desain wajib diisi.');
            Response::redirect('/creative-studio');
        }

        $filePath = null;
        if (!empty($request->files['asset_file']['tmp_name'])) {
            try {
                $up = Uploader::upload($request->files['asset_file'], 'creative', 'images', true);
                $filePath = $up['file_path'];
            } catch (\Throwable $e) {
                flash('error', 'Upload aset gagal: ' . $e->getMessage());
                Response::redirect('/creative-studio');
            }
        }

        $id = Database::insert('creative_assets', [
            'title' => $title,
            'asset_type' => (string) $request->input('asset_type', 'poster'),
            'output_size' => $sizeKey,
            'dimensions' => self::OUTPUT_SIZES[$sizeKey]['dim'] ?? '1080x1080',
            'design_brief' => trim((string) $request->input('design_brief', '')),
            'ai_concept' => trim((string) $request->input('ai_concept', '')),
            'image_prompt' => trim((string) $request->input('image_prompt', '')),
            'file_path' => $filePath,
            'brand_compliance_checked' => isset($request->body['brand_compliance_checked']) ? 1 : 0,
            'created_by' => Auth::id(),
        ]);

        AuditLogger::log('creative_asset_created', 'creative', 'creative_asset', (string) $id, "Membuat aset desain: {$title}");
        flash('success', 'Proyek Creative Studio berhasil disimpan.');
        Response::redirect('/creative-studio');
    }

    public function generateConcept(Request $request): void
    {
        $brief = trim((string) $request->input('brief', ''));
        $assetType = (string) $request->input('asset_type', 'poster');
        $size = (string) $request->input('output_size', 'instagram_feed');
        if ($brief === '') {
            Response::json(['success' => false, 'message' => 'Brief desain wajib diisi.'], 422);
        }

        $agent = Database::fetch("SELECT * FROM ai_agents WHERE slug = 'ai-creative-designer' LIMIT 1");
        $prompt = "Buatkan konsep visual {$assetType} ukuran {$size} untuk PMI Provinsi Jawa Tengah berdasarkan brief: {$brief}.\nSertakan:\n1. Layout & Hirarki Teks\n2. Panduan Penempatan Logo Resmi PMI (tanpa modifikasi logo)\n3. Prompt Image Generation (Bahasa Inggris, untuk background raster bersih tanpa teks dan tanpa logo PMI).";
        $res = AIGatewayService::chat($prompt, $agent, [], ['action_type' => 'creative_concept']);
        Response::json($res);
    }

    public function delete(Request $request): void
    {
        $id = (int) $request->param('id');
        Database::update('creative_assets', ['deleted_at' => date('Y-m-d H:i:s')], 'id = ?', [$id]);
        AuditLogger::log('creative_asset_deleted', 'creative', 'creative_asset', (string) $id, "Menghapus aset desain #{$id}");
        flash('success', 'Aset Creative Studio dihapus.');
        Response::redirect('/creative-studio');
    }
}
