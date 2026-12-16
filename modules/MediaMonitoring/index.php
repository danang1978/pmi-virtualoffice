<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <div>
    <h4 class="fw-bold mb-1">Media Monitoring &amp; Analisis Sentimen</h4>
    <p class="text-muted small mb-0">Pemantauan pemberitaan PMI Jawa Tengah &amp; kebencanaan dari sumber RSS/API resmi dan kliping digital</p>
  </div>
  <div class="d-flex gap-2">
    <a href="<?= e(url('/media-monitoring/export')) ?>" class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-file-csv me-1"></i>Export CSV</a>
    <?php if (can('monitoring.manage')): ?>
      <form method="POST" action="<?= e(url('/media-monitoring/fetch')) ?>" class="d-inline">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-ai btn-sm"><i class="fa-solid fa-rotate me-1"></i>Tarik RSS Sekarang</button>
      </form>
      <button class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addSourceModal"><i class="fa-solid fa-rss me-1"></i>Sumber RSS</button>
      <button class="btn btn-pmi btn-sm" data-bs-toggle="modal" data-bs-target="#addClipModal"><i class="fa-solid fa-plus me-1"></i>Kliping Manual</button>
    <?php endif; ?>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-6 col-md-3"><div class="card-enterprise p-3"><div class="kpi-label">Sentimen Positif</div><div class="kpi-value text-success"><?= (int) $stats['positive'] ?></div></div></div>
  <div class="col-6 col-md-3"><div class="card-enterprise p-3"><div class="kpi-label">Sentimen Netral</div><div class="kpi-value text-secondary"><?= (int) $stats['neutral'] ?></div></div></div>
  <div class="col-6 col-md-3"><div class="card-enterprise p-3"><div class="kpi-label">Sentimen Negatif</div><div class="kpi-value text-danger"><?= (int) $stats['negative'] ?></div></div></div>
  <div class="col-6 col-md-3"><div class="card-enterprise p-3"><div class="kpi-label">Peringatan Reputasi</div><div class="kpi-value text-warning"><?= (int) $stats['alerts'] ?></div></div></div>
</div>

<div class="card-enterprise p-3 mb-4">
  <?php if (empty($items)): ?>
    <div class="empty-state"><i class="fa-solid fa-radar"></i><h6>Belum ada data kliping monitoring</h6><p class="small mb-0">Tambahkan sumber RSS publik yang diizinkan atau input kliping manual.</p></div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead><tr><th>Berita &amp; Sumber</th><th>Tanggal</th><th>Sentimen</th><th>Ringkasan AI</th><th class="text-end">Aksi</th></tr></thead>
        <tbody>
          <?php foreach ($items as $it): ?>
          <tr>
            <td style="max-width:340px;">
              <a href="<?= e($it['original_url']) ?>" target="_blank" rel="noopener noreferrer" class="fw-semibold text-decoration-none"><?= e($it['title']) ?> <i class="fa-solid fa-arrow-up-right-from-square small"></i></a>
              <div class="small text-muted"><?= e($it['source_name']) ?> &bull; <?= e($it['category']) ?></div>
            </td>
            <td class="small"><?= e(format_date_id($it['published_date'])) ?></td>
            <td>
              <span class="badge bg-<?= match($it['sentiment']) { 'positive' => 'success', 'negative' => 'danger', default => 'secondary' } ?> text-uppercase"><?= e($it['sentiment']) ?></span>
              <?php if ($it['reputation_alert']): ?><div class="badge bg-warning text-dark mt-1">Alert Reputasi</div><?php endif; ?>
            </td>
            <td class="small" style="max-width:320px;"><?= e($it['ai_summary'] ?: 'Belum dianalisis AI') ?></td>
            <td class="text-end">
              <button type="button" class="btn btn-outline-primary btn-sm btn-analyze-clip" data-id="<?= (int) $it['id'] ?>"><i class="fa-solid fa-sparkles me-1"></i>Analisis AI</button>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<!-- Sources Modal -->
<div class="modal fade" id="addSourceModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" action="<?= e(url('/media-monitoring/source')) ?>" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header"><h6 class="modal-title fw-bold">Tambah Sumber RSS / Feed Publik</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="mb-2"><label class="form-label small fw-semibold">Nama Media / Feed *</label><input type="text" name="name" class="form-control" required></div>
        <div class="mb-2"><label class="form-label small fw-semibold">URL RSS Feed Publik *</label><input type="url" name="feed_url" class="form-control" placeholder="https://example.com/rss" required></div>
        <div class="mb-2"><label class="form-label small fw-semibold">Filter Kata Kunci (pisahkan koma)</label><input type="text" name="keywords_csv" class="form-control" value="PMI, Palang Merah, Jawa Tengah, banjir, longsor, donor darah"></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-pmi">Simpan Sumber</button></div>
    </form>
  </div>
</div>

<!-- Manual Clipping Modal -->
<div class="modal fade" id="addClipModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" action="<?= e(url('/media-monitoring/manual')) ?>" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header"><h6 class="modal-title fw-bold">Input Kliping Berita Manual</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="mb-2"><label class="form-label small fw-semibold">Judul Berita *</label><input type="text" name="title" class="form-control" required></div>
        <div class="row g-2 mb-2">
          <div class="col-md-6"><label class="form-label small fw-semibold">Nama Media *</label><input type="text" name="source_name" class="form-control" required></div>
          <div class="col-md-6"><label class="form-label small fw-semibold">Sentimen</label>
            <select name="sentiment" class="form-select"><option value="positive">Positif</option><option value="neutral" selected>Netral</option><option value="negative">Negatif</option></select>
          </div>
        </div>
        <div class="mb-2"><label class="form-label small fw-semibold">URL Asli Berita *</label><input type="url" name="original_url" class="form-control" required></div>
        <div class="mb-2"><label class="form-label small fw-semibold">Cuplikan / Isi Ringkas</label><textarea name="excerpt" rows="3" class="form-control"></textarea></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-pmi">Simpan Kliping</button></div>
    </form>
  </div>
</div>

<script>
document.querySelectorAll('.btn-analyze-clip').forEach(btn => {
  btn.addEventListener('click', async function () {
    this.disabled = true; this.textContent = 'Menganalisis...';
    const res = await PMI.api('/api/media-monitoring/' + this.dataset.id + '/analyze', { method: 'POST' });
    this.disabled = false;
    if (res.success) {
      PMI.toast('success', 'Analisis AI Media Analyst selesai!');
      setTimeout(() => location.reload(), 800);
    } else {
      PMI.toast('error', res.content || res.message);
      this.textContent = 'Analisis AI';
    }
  });
});
</script>
