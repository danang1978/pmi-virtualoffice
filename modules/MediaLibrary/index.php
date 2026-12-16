<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <div>
    <h4 class="fw-bold mb-1">Media Library — Pusat Dokumentasi Foto &amp; Video</h4>
    <p class="text-muted small mb-0">Kelola dokumentasi kegiatan berdasarkan folder, metadata, thumbnail otomatis, dan AI Image Analysis</p>
  </div>
  <?php if (can('media.manage')): ?>
  <div class="d-flex gap-2">
    <button class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#newFolderModal"><i class="fa-solid fa-folder-plus me-1"></i>Folder Baru</button>
    <button class="btn btn-pmi btn-sm" data-bs-toggle="modal" data-bs-target="#uploadMediaModal"><i class="fa-solid fa-cloud-arrow-up me-1"></i>Upload Media</button>
  </div>
  <?php endif; ?>
</div>

<div class="row g-3 mb-4">
  <div class="col-md-4">
    <form method="GET" action="<?= e(url('/media-library')) ?>" class="d-flex gap-2">
      <select name="folder_id" class="form-select form-select-sm" onchange="this.form.submit()">
        <option value="0">Semua Folder Kegiatan (<?= count($folders) ?>)</option>
        <?php foreach ($folders as $f): ?>
          <option value="<?= (int) $f['id'] ?>" <?= $folderId === (int) $f['id'] ? 'selected' : '' ?>><?= e($f['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </form>
  </div>
  <div class="col-md-8">
    <form method="GET" action="<?= e(url('/media-library')) ?>" class="d-flex gap-2">
      <input type="search" name="q" class="form-control form-control-sm" value="<?= e($q) ?>" placeholder="Cari berdasarkan judul, nama kegiatan, tag, atau deskripsi AI...">
      <button type="submit" class="btn btn-outline-danger btn-sm px-3">Cari</button>
    </form>
  </div>
</div>

<?php if (empty($files)): ?>
  <div class="card-enterprise empty-state"><i class="fa-solid fa-photo-film"></i><h6>Belum ada dokumentasi foto atau video</h6><p class="small mb-0">Unggah foto/video kegiatan PMI untuk membangun arsip visual terindeks.</p></div>
<?php else: ?>
  <div class="row g-3">
    <?php foreach ($files as $m): ?>
    <div class="col-sm-6 col-lg-4 col-xl-3">
      <div class="card-enterprise overflow-hidden h-100 d-flex flex-column">
        <div class="bg-dark-subtle d-flex align-items-center justify-content-center" style="height:170px;overflow:hidden;">
          <?php if ($m['file_type'] === 'photo'): ?>
            <img src="<?= e(url($m['thumbnail_path'] ?: $m['file_path'])) ?>" alt="<?= e($m['title']) ?>" style="width:100%;height:100%;object-fit:cover;">
          <?php else: ?>
            <video src="<?= e(url($m['file_path'])) ?>" controls style="width:100%;height:100%;object-fit:cover;"></video>
          <?php endif; ?>
        </div>
        <div class="p-3 d-flex flex-column flex-grow-1">
          <div class="fw-semibold small text-truncate" title="<?= e($m['title']) ?>"><?= e($m['title']) ?></div>
          <div class="text-muted mb-2" style="font-size:0.74rem;">
            <?= e($m['event_name'] ?: ($m['folder_name'] ?: 'Umum')) ?> &bull; <?= e(format_date_id($m['event_date'])) ?>
          </div>
          <?php if ($m['ai_description']): ?>
            <div class="small bg-body-tertiary p-2 rounded border mb-2" style="font-size:0.74rem;max-height:75px;overflow:auto;"><?= e($m['ai_description']) ?></div>
          <?php endif; ?>
          <div class="mt-auto d-flex justify-content-between align-items-center gap-1 pt-2 border-top">
            <a href="<?= e(url($m['file_path'])) ?>" download class="btn btn-outline-secondary btn-sm py-0 px-2" title="Download"><i class="fa-solid fa-download"></i></a>
            <?php if ($m['file_type'] === 'photo' && can('ai.use')): ?>
              <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2 btn-ai-analyze" data-id="<?= (int) $m['id'] ?>"><i class="fa-solid fa-sparkles me-1"></i>AI Analisis</button>
            <?php endif; ?>
            <?php if (can('media.manage')): ?>
              <form method="POST" action="<?= e(url('/media-library/' . $m['id'] . '/delete')) ?>" data-confirm-delete="Hapus file media ini?">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2"><i class="fa-solid fa-trash"></i></button>
              </form>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<!-- Modal New Folder -->
<div class="modal fade" id="newFolderModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" action="<?= e(url('/media-library/folder')) ?>" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header"><h6 class="modal-title fw-bold">Buat Folder Kegiatan</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="mb-2"><label class="form-label small fw-semibold">Nama Folder / Kegiatan *</label><input type="text" name="name" class="form-control" required></div>
        <div class="mb-2"><label class="form-label small fw-semibold">Tanggal Kegiatan</label><input type="date" name="event_date" class="form-control"></div>
        <div class="mb-2"><label class="form-label small fw-semibold">Lokasi</label><input type="text" name="location" class="form-control"></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-pmi">Buat Folder</button></div>
    </form>
  </div>
</div>

<!-- Modal Upload Media -->
<div class="modal fade" id="uploadMediaModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" action="<?= e(url('/media-library/upload')) ?>" enctype="multipart/form-data" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header"><h6 class="modal-title fw-bold">Upload Dokumentasi Foto / Video</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="mb-2"><label class="form-label small fw-semibold">File Foto / Video *</label><input type="file" name="media_file" class="form-control" accept="image/*,video/*" required></div>
        <div class="mb-2"><label class="form-label small fw-semibold">Judul Dokumentasi</label><input type="text" name="title" class="form-control" placeholder="Otomatis dari nama file jika kosong"></div>
        <div class="row g-2 mb-2">
          <div class="col-md-6"><label class="form-label small fw-semibold">Folder Kegiatan</label>
            <select name="folder_id" class="form-select form-select-sm">
              <option value="0">-- Tanpa Folder --</option>
              <?php foreach ($folders as $f): ?><option value="<?= (int) $f['id'] ?>"><?= e($f['name']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-6"><label class="form-label small fw-semibold">Tanggal</label><input type="date" name="event_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>"></div>
        </div>
        <div class="row g-2 mb-2">
          <div class="col-md-6"><label class="form-label small fw-semibold">Nama Kegiatan</label><input type="text" name="event_name" class="form-control form-control-sm"></div>
          <div class="col-md-6"><label class="form-label small fw-semibold">Lokasi</label><input type="text" name="location" class="form-control form-control-sm"></div>
        </div>
        <div class="row g-2 mb-2">
          <div class="col-md-6"><label class="form-label small fw-semibold">Fotografer</label><input type="text" name="photographer" class="form-control form-control-sm" value="<?= e($currentUser['name'] ?? '') ?>"></div>
          <div class="col-md-6"><label class="form-label small fw-semibold">Tag</label><input type="text" name="tags_csv" class="form-control form-control-sm" placeholder="donor, posko, relawan"></div>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-pmi">Upload</button></div>
    </form>
  </div>
</div>

<script>
document.querySelectorAll('.btn-ai-analyze').forEach(btn => {
  btn.addEventListener('click', async function () {
    this.disabled = true; this.textContent = 'Menganalisis...';
    const res = await PMI.api('/api/media-library/' + this.dataset.id + '/analyze', { method: 'POST' });
    this.disabled = false; this.innerHTML = '<i class="fa-solid fa-sparkles me-1"></i>AI Analisis';
    if (res.success) {
      PMI.toast('success', 'Analisis AI selesai! Memuat ulang...');
      setTimeout(() => location.reload(), 900);
    } else {
      PMI.toast('error', res.content || res.message);
    }
  });
});
</script>
