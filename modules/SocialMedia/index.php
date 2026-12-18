<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <div>
    <h4 class="fw-bold mb-1">Social Media Center</h4>
    <p class="text-muted small mb-0">Content planner, kalender konten Instagram, Facebook, X/Twitter, TikTok, dan YouTube PMI Jateng</p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a href="<?= e(url('/social-media/export')) ?>" class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-file-csv me-1"></i>Export CSV</a>
    <?php if (can('social.approve')): ?>
      <button class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#autoPubModal">
        <i class="fa-solid fa-plug me-1"></i>Koneksi Auto-Publish
        <span class="badge bg-<?= !empty($autoPubConfig['enabled']) ? 'success' : 'secondary' ?> ms-1"><?= !empty($autoPubConfig['enabled']) ? 'ON' : 'OFF' ?></span>
      </button>
    <?php endif; ?>
    <?php if (can('social.manage')): ?>
      <button class="btn btn-pmi btn-sm" data-bs-toggle="modal" data-bs-target="#newSocialModal"><i class="fa-solid fa-plus me-1"></i>Jadwalkan Konten</button>
    <?php endif; ?>
  </div>
</div>

<!-- Analytics Summary -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3"><div class="card-enterprise p-3"><div class="kpi-label">Impressions</div><div class="kpi-value"><?= number_format((int) ($analytics['impressions'] ?? 0)) ?></div></div></div>
  <div class="col-6 col-md-3"><div class="card-enterprise p-3"><div class="kpi-label">Reach</div><div class="kpi-value"><?= number_format((int) ($analytics['reach'] ?? 0)) ?></div></div></div>
  <div class="col-6 col-md-3"><div class="card-enterprise p-3"><div class="kpi-label">Likes</div><div class="kpi-value text-danger"><?= number_format((int) ($analytics['likes'] ?? 0)) ?></div></div></div>
  <div class="col-6 col-md-3"><div class="card-enterprise p-3"><div class="kpi-label">Shares &amp; Comments</div><div class="kpi-value text-primary"><?= number_format((int) (($analytics['shares'] ?? 0) + ($analytics['comments'] ?? 0))) ?></div></div></div>
</div>

<!-- Platform Filter -->
<div class="d-flex flex-wrap gap-1 mb-3">
  <?php foreach (['' => 'Semua Kanal', 'instagram' => 'Instagram', 'facebook' => 'Facebook', 'twitter' => 'X / Twitter', 'tiktok' => 'TikTok', 'youtube' => 'YouTube'] as $k => $v): ?>
    <a href="<?= e(url('/social-media' . ($k ? '?platform=' . $k : ''))) ?>" class="btn btn-sm <?= $platformFilter === $k ? 'btn-danger' : 'btn-outline-secondary' ?>"><?= $v ?></a>
  <?php endforeach; ?>
</div>

<div class="card-enterprise p-3">
  <?php if (empty($posts)): ?>
    <div class="empty-state"><i class="fa-solid fa-share-nodes"></i><h6>Belum ada jadwal konten media sosial</h6><p class="small mb-0">Gunakan tombol "Jadwalkan Konten" untuk merencanakan postingan bersama AI Social Media Specialist.</p></div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead><tr><th>Platform &amp; Tipe</th><th>Judul, Caption &amp; Foto</th><th>Jadwal</th><th>Status</th><th class="text-end">Aksi</th></tr></thead>
        <tbody>
          <?php foreach ($posts as $p): ?>
          <?php
            $photos = \App\Services\SocialPublisherService::decodeMediaPaths($p['media_paths'] ?? null);
          ?>
          <tr>
            <td>
              <span class="badge bg-dark text-uppercase"><?= e($p['platform']) ?></span>
              <div class="small text-muted"><?= e($p['content_type']) ?></div>
            </td>
            <td style="max-width:420px;">
              <div class="fw-semibold small"><?= e($p['title']) ?></div>
              <div class="small text-muted text-truncate"><?= e($p['caption']) ?></div>
              <?php if ($p['hashtags']): ?><div class="text-primary" style="font-size:0.74rem;"><?= e($p['hashtags']) ?></div><?php endif; ?>
              <?php if (!empty($photos)): ?>
                <div class="d-flex flex-wrap gap-1 mt-1">
                  <?php foreach (array_slice($photos, 0, 4) as $ph): ?>
                    <a href="<?= e(\App\Services\SocialPublisherService::absoluteUploadUrl($ph)) ?>" target="_blank" rel="noopener">
                      <img src="<?= e(\App\Services\SocialPublisherService::absoluteUploadUrl($ph)) ?>" alt="Foto" style="width:42px;height:42px;object-fit:cover;border-radius:4px;border:1px solid #ddd;">
                    </a>
                  <?php endforeach; ?>
                  <?php if (count($photos) > 4): ?><span class="badge bg-light text-dark border align-self-center">+<?= count($photos) - 4 ?></span><?php endif; ?>
                </div>
              <?php endif; ?>
            </td>
            <td class="small"><?= e(format_date_id($p['scheduled_at'] ?: $p['created_at'], true)) ?></td>
            <td>
              <span class="badge bg-<?= match($p['status']) { 'published' => 'success', 'approved','scheduled' => 'primary', 'review' => 'warning text-dark', default => 'secondary' } ?> text-uppercase"><?= e($p['status']) ?></span>
              <?php if (!empty($p['external_post_url'])): ?>
                <div><a href="<?= e($p['external_post_url']) ?>" target="_blank" rel="noopener" style="font-size:0.72rem;">Lihat Post <i class="fa-solid fa-arrow-up-right-from-square"></i></a></div>
              <?php endif; ?>
            </td>
            <td class="text-end text-nowrap">
              <a href="<?= e(url('/social-media/' . $p['id'] . '/export-doc')) ?>" class="btn btn-outline-primary btn-sm" title="Download Word (.doc)"><i class="fa-solid fa-file-word"></i></a>
              <a href="<?= e(url('/social-media/' . $p['id'] . '/export-pdf')) ?>" target="_blank" class="btn btn-outline-danger btn-sm" title="Cetak / Simpan PDF"><i class="fa-solid fa-file-pdf"></i></a>
              <button type="button" class="btn btn-outline-secondary btn-sm" onclick="PMI.copyText(<?= e(json_encode($p['caption'] . "\n\n" . $p['hashtags'])) ?>)" title="Copy Caption"><i class="fa-regular fa-copy"></i></button>
              <?php if (can('social.manage')): ?>
                <button type="button" class="btn btn-outline-dark btn-sm btn-edit-social"
                  data-id="<?= (int) $p['id'] ?>"
                  data-platform="<?= e($p['platform']) ?>"
                  data-content-type="<?= e($p['content_type']) ?>"
                  data-title="<?= e($p['title']) ?>"
                  data-caption="<?= e($p['caption']) ?>"
                  data-hashtags="<?= e((string) ($p['hashtags'] ?? '')) ?>"
                  data-scheduled="<?= !empty($p['scheduled_at']) ? e(date('Y-m-d\TH:i', strtotime((string) $p['scheduled_at']))) : '' ?>"
                  title="Edit &amp; Lampirkan Foto"><i class="fa-solid fa-pen-to-square"></i></button>
              <?php endif; ?>
              <?php if (can('social.approve') && $p['status'] !== 'published'): ?>
                <form method="POST" action="<?= e(url('/social-media/' . $p['id'] . '/status')) ?>" class="d-inline">
                  <?= csrf_field() ?>
                  <input type="hidden" name="status" value="<?= $p['status'] === 'approved' ? 'published' : 'approved' ?>">
                  <input type="hidden" name="auto_publish" value="1">
                  <button type="submit" class="btn btn-outline-success btn-sm">
                    <?= $p['status'] === 'approved' ? 'Publish' : (!empty($autoPubConfig['enabled']) ? 'Approve &amp; Publish' : 'Approve') ?>
                  </button>
                </form>
              <?php endif; ?>
              <?php if (can('social.manage')): ?>
                <form method="POST" action="<?= e(url('/social-media/' . $p['id'] . '/delete')) ?>" class="d-inline" data-confirm-delete="Hapus konten ini?">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-outline-danger btn-sm"><i class="fa-solid fa-trash"></i></button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<!-- Modal New Social Post -->
<div class="modal fade" id="newSocialModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form method="POST" action="<?= e(url('/social-media')) ?>" enctype="multipart/form-data" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header"><h6 class="modal-title fw-bold">Buat Konten Media Sosial</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="p-3 bg-primary-subtle rounded mb-3">
          <div class="small fw-bold text-primary mb-1"><i class="fa-solid fa-sparkles me-1"></i>Generate Caption dengan AI Social Media Specialist</div>
          <div class="input-group input-group-sm">
            <input type="text" id="aiSocialTopic" class="form-control" placeholder="Masukkan topik kegiatan atau pesan kampanye...">
            <button type="button" class="btn btn-ai" id="btnGenSocialAi">Buat Caption</button>
          </div>
        </div>
        <div class="row g-2 mb-2">
          <div class="col-md-4"><label class="form-label small fw-semibold">Platform</label>
            <select name="platform" id="socialPlatform" class="form-select form-select-sm">
              <option value="instagram">Instagram</option><option value="facebook">Facebook</option><option value="twitter">X / Twitter</option><option value="tiktok">TikTok</option><option value="youtube">YouTube</option>
            </select>
          </div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Tipe Konten</label>
            <select name="content_type" class="form-select form-select-sm">
              <option value="feed">Feed / Post</option><option value="carousel">Carousel</option><option value="reels">Reels / Short Video</option><option value="story">Story</option><option value="video">Video Panjang</option>
            </select>
          </div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Jadwal Publikasi</label><input type="datetime-local" name="scheduled_at" class="form-control form-control-sm"></div>
        </div>
        <div class="mb-2"><label class="form-label small fw-semibold">Judul Konten *</label><input type="text" name="title" class="form-control" required></div>
        <div class="mb-2"><label class="form-label small fw-semibold">Caption *</label><textarea name="caption" id="socialCaption" rows="5" class="form-control" required></textarea></div>
        <div class="row g-2">
          <div class="col-md-6"><label class="form-label small fw-semibold">Hashtags</label><input type="text" name="hashtags" class="form-control form-control-sm" placeholder="#PMIJateng #PalangMerahIndonesia"></div>
          <div class="col-md-6"><label class="form-label small fw-semibold">Upload Foto / Media (bisa pilih lebih dari 1)</label><input type="file" name="media_files[]" class="form-control form-control-sm" accept="image/*,video/*" multiple></div>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-pmi">Simpan Konten</button></div>
    </form>
  </div>
</div>

<!-- Modal Edit & Lampirkan Foto Social Post -->
<div class="modal fade" id="editSocialModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form method="POST" id="editSocialForm" action="" enctype="multipart/form-data" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header"><h6 class="modal-title fw-bold">Edit Konten &amp; Lampirkan Foto</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="row g-2 mb-2">
          <div class="col-md-4"><label class="form-label small fw-semibold">Platform</label>
            <select name="platform" id="editSocialPlatform" class="form-select form-select-sm">
              <option value="instagram">Instagram</option><option value="facebook">Facebook</option><option value="twitter">X / Twitter</option><option value="tiktok">TikTok</option><option value="youtube">YouTube</option>
            </select>
          </div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Tipe Konten</label>
            <select name="content_type" id="editSocialType" class="form-select form-select-sm">
              <option value="feed">Feed / Post</option><option value="carousel">Carousel</option><option value="reels">Reels / Short Video</option><option value="story">Story</option><option value="video">Video Panjang</option>
            </select>
          </div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Jadwal Publikasi</label><input type="datetime-local" name="scheduled_at" id="editSocialScheduled" class="form-control form-control-sm"></div>
        </div>
        <div class="mb-2"><label class="form-label small fw-semibold">Judul Konten *</label><input type="text" name="title" id="editSocialTitle" class="form-control" required></div>
        <div class="mb-2"><label class="form-label small fw-semibold">Caption *</label><textarea name="caption" id="editSocialCaption" rows="6" class="form-control" required></textarea></div>
        <div class="row g-2">
          <div class="col-md-6"><label class="form-label small fw-semibold">Hashtags</label><input type="text" name="hashtags" id="editSocialHashtags" class="form-control form-control-sm"></div>
          <div class="col-md-6"><label class="form-label small fw-semibold">Tambah Lampiran Foto (bisa banyak)</label><input type="file" name="media_files[]" class="form-control form-control-sm" accept="image/*,video/*" multiple></div>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-pmi">Simpan Perubahan</button></div>
    </form>
  </div>
</div>

<!-- Modal Koneksi Auto-Publish Medsos -->
<div class="modal fade" id="autoPubModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form method="POST" action="<?= e(url('/social-media/auto-publish/config')) ?>" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header"><h6 class="modal-title fw-bold"><i class="fa-solid fa-plug text-primary me-2"></i>Koneksi Auto-Publish Media Sosial</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="form-check form-switch mb-3 p-2 bg-light rounded border">
          <input class="form-check-input ms-0 me-2" type="checkbox" name="social_autopub_enabled" id="autoPubEnabled" <?= !empty($autoPubConfig['enabled']) ? 'checked' : '' ?>>
          <label class="form-check-label fw-bold small" for="autoPubEnabled">Otomatis Publish ke Medsos saat Konten Disetujui (Approve)</label>
        </div>

        <h6 class="small fw-bold text-primary mb-2">1. Meta Graph API Langsung (Facebook Page &amp; Instagram Business)</h6>
        <div class="row g-2 mb-3">
          <div class="col-md-6">
            <label class="form-label small fw-semibold mb-1">Facebook Page ID</label>
            <input type="text" name="fb_account_id" class="form-control form-control-sm" value="<?= e((string) ($accByPlatform['facebook']['account_handle'] ?? '')) ?>" placeholder="cth: 109283746501234">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold mb-1">Facebook Page Access Token <?= !empty($accByPlatform['facebook']['api_configured']) ? '<span class="badge bg-success">Tersimpan</span>' : '' ?></label>
            <input type="password" name="fb_access_token" class="form-control form-control-sm" placeholder="Kosongkan jika tidak mengubah token">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold mb-1">Instagram Business Account ID</label>
            <input type="text" name="ig_account_id" class="form-control form-control-sm" value="<?= e((string) ($accByPlatform['instagram']['account_handle'] ?? '')) ?>" placeholder="cth: 17841401234567890">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold mb-1">Instagram Graph Access Token <?= !empty($accByPlatform['instagram']['api_configured']) ? '<span class="badge bg-success">Tersimpan</span>' : '' ?></label>
            <input type="password" name="ig_access_token" class="form-control form-control-sm" placeholder="Kosongkan jika tidak mengubah token">
          </div>
        </div>

        <h6 class="small fw-bold text-danger mb-2">2. Webhook Auto-Publish (n8n / Make / Buffer — IG, FB, TikTok, X, YouTube)</h6>
        <div class="row g-2">
          <div class="col-md-8">
            <label class="form-label small fw-semibold mb-1">URL Webhook Auto-Publish</label>
            <input type="url" name="social_autopub_webhook_url" class="form-control form-control-sm" value="<?= e((string) ($autoPubConfig['webhook_url'] ?? '')) ?>" placeholder="https://n8n.pmi-jateng.or.id/webhook/social-publish">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold mb-1">Header Secret (Opsional)</label>
            <input type="text" name="social_autopub_webhook_secret" class="form-control form-control-sm" value="<?= e((string) ($autoPubConfig['webhook_secret'] ?? '')) ?>" placeholder="secret-key">
          </div>
        </div>
        <div class="small text-muted mt-2">Saat konten disetujui, sistem mengirim JSON berisi <code>platform, title, caption, hashtags, full_text, media_urls</code> ke Meta Graph API dan/atau Webhook ini.</div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-pmi">Simpan Koneksi</button></div>
    </form>
  </div>
</div>

<script>
document.querySelectorAll('.btn-edit-social').forEach(btn => {
  btn.addEventListener('click', function () {
    document.getElementById('editSocialForm').action = '<?= e(url('/social-media')) ?>/' + this.dataset.id + '/update';
    document.getElementById('editSocialPlatform').value = this.dataset.platform || 'instagram';
    document.getElementById('editSocialType').value = this.dataset.contentType || 'feed';
    document.getElementById('editSocialTitle').value = this.dataset.title || '';
    document.getElementById('editSocialCaption').value = this.dataset.caption || '';
    document.getElementById('editSocialHashtags').value = this.dataset.hashtags || '';
    document.getElementById('editSocialScheduled').value = this.dataset.scheduled || '';
    new bootstrap.Modal(document.getElementById('editSocialModal')).show();
  });
});
document.getElementById('btnGenSocialAi')?.addEventListener('click', async function () {
  const topic = document.getElementById('aiSocialTopic').value.trim();
  if (!topic) return PMI.toast('warning', 'Masukkan topik konten.');
  this.disabled = true; this.textContent = 'Menyusun...';
  const res = await PMI.api('/api/social-media/generate-caption', {
    method: 'POST',
    body: { platform: document.getElementById('socialPlatform').value, topic }
  });
  this.disabled = false; this.textContent = 'Buat Caption';
  if (res.success) {
    document.getElementById('socialCaption').value = res.content;
    PMI.toast('success', 'Draft caption berhasil dibuat!');
  } else {
    PMI.toast('error', res.content || res.message);
  }
});
</script>
