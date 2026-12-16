<div class="d-flex justify-content-between align-items-center mb-4">
  <div>
    <h4 class="fw-bold mb-1">Pengaturan Sistem, Branding &amp; Backup</h4>
    <p class="text-muted small mb-0">Konfigurasi identitas resmi PMI, integrasi eksternal, dan backup database</p>
  </div>
</div>

<div class="row g-4">
  <div class="col-lg-7">
    <form method="POST" action="<?= e(url('/system/settings')) ?>" enctype="multipart/form-data" class="card-enterprise p-4">
      <?= csrf_field() ?>
      <h6 class="fw-bold mb-3"><i class="fa-solid fa-palette text-danger me-2"></i>Identitas &amp; Branding Resmi PMI</h6>
      <div class="mb-3">
        <label class="form-label small fw-semibold">Nama Aplikasi</label>
        <input type="text" name="app_name" class="form-control" value="<?= e($settings['app_name'] ?? 'PMI HUMAS AI OFFICE') ?>">
      </div>
      <div class="mb-3">
        <label class="form-label small fw-semibold">Subjudul</label>
        <input type="text" name="app_subtitle" class="form-control" value="<?= e($settings['app_subtitle'] ?? '') ?>">
      </div>
      <div class="mb-3">
        <label class="form-label small fw-semibold">Nama Organisasi</label>
        <input type="text" name="organization_name" class="form-control" value="<?= e($settings['organization_name'] ?? 'Palang Merah Indonesia Provinsi Jawa Tengah') ?>">
      </div>
      <div class="mb-3">
        <label class="form-label small fw-semibold">Upload Logo Resmi PMI (PNG/JPG — proporsi &amp; warna resmi dipertahankan)</label>
        <input type="file" name="official_logo" class="form-control" accept="image/png,image/jpeg,image/webp">
        <?php if (!empty($settings['official_logo_path'])): ?>
          <div class="mt-2"><img src="<?= e(url($settings['official_logo_path'])) ?>" alt="Logo Resmi PMI" style="max-height:56px;" class="border rounded p-1 bg-white"></div>
        <?php endif; ?>
      </div>

      <hr class="my-4">
      <h6 class="fw-bold mb-3"><i class="fa-solid fa-plug text-primary me-2"></i>Integrasi Website PMI, n8n &amp; Telegram Bot</h6>
      <div class="mb-3">
        <label class="form-label small fw-semibold">URL API Website PMI (Opsional untuk publikasi berita)</label>
        <input type="url" name="pmi_website_api_url" class="form-control" value="<?= e($settings['pmi_website_api_url'] ?? '') ?>" placeholder="https://pmijateng.or.id/wp-json/wp/v2/posts">
      </div>
      <div class="mb-3">
        <label class="form-label small fw-semibold">API Token Website PMI (Terenkripsi di server)</label>
        <input type="password" name="pmi_website_api_token" class="form-control" value="<?= e($settings['pmi_website_api_token'] ?? '') ?>" placeholder="Masukkan token baru jika ingin mengubah">
      </div>
      <div class="row g-2 mb-3">
        <div class="col-md-6">
          <label class="form-label small fw-semibold">Telegram Bot Token (Terenkripsi)</label>
          <input type="password" name="telegram_bot_token" class="form-control" value="<?= e($settings['telegram_bot_token'] ?? '') ?>">
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold">Telegram Default Chat ID</label>
          <input type="text" name="telegram_default_chat_id" class="form-control" value="<?= e($settings['telegram_default_chat_id'] ?? '') ?>">
        </div>
      </div>

      <div class="d-flex gap-2">
        <button type="submit" class="btn btn-pmi"><i class="fa-solid fa-floppy-disk me-1"></i>Simpan Pengaturan</button>
        <button type="button" class="btn btn-outline-primary" id="btnTestTelegram"><i class="fa-brands fa-telegram me-1"></i>Uji Koneksi Telegram</button>
      </div>
    </form>
  </div>

  <div class="col-lg-5">
    <div class="card-enterprise p-4">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0"><i class="fa-solid fa-database text-danger me-2"></i>Backup Database</h6>
        <form method="POST" action="<?= e(url('/system/backup/create')) ?>">
          <?= csrf_field() ?>
          <button type="submit" class="btn btn-pmi btn-sm"><i class="fa-solid fa-download me-1"></i>Buat Backup SQL</button>
        </form>
      </div>
      <p class="small text-muted">Backup disimpan aman pada <code>storage/backups/</code> (tidak dapat diakses langsung dari browser).</p>
      <?php if (empty($backups)): ?>
        <div class="empty-state py-4"><i class="fa-solid fa-box-archive"></i><div class="small">Belum ada file backup database.</div></div>
      <?php else: ?>
        <div class="list-group list-group-flush">
          <?php foreach ($backups as $b): ?>
            <div class="list-group-item px-0 bg-transparent d-flex justify-content-between align-items-center">
              <div>
                <div class="small fw-semibold"><?= e($b['filename']) ?></div>
                <div class="text-muted" style="font-size:0.74rem;"><?= round($b['size'] / 1024, 1) ?> KB &bull; <?= e($b['created_at']) ?></div>
              </div>
              <a href="<?= e(url('/system/backup/download/' . $b['filename'])) ?>" class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-download"></i></a>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<script>
document.getElementById('btnTestTelegram')?.addEventListener('click', async function() {
  this.disabled = true;
  const res = await PMI.api('/api/system/test-telegram', { method: 'POST' });
  PMI.toast(res.success ? 'success' : 'error', res.message || 'Selesai');
  this.disabled = false;
});
</script>
