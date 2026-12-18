<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <div>
    <h4 class="fw-bold mb-1">Newsroom — PMI Provinsi Jawa Tengah</h4>
    <p class="text-muted small mb-0">Alur Redaksi: Draft → Review → Revisi → Persetujuan Kepala Bagian → Publikasi</p>
  </div>
  <?php if (can('newsroom.manage')): ?>
  <div class="d-flex gap-2">
    <button class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#newPressModal"><i class="fa-solid fa-bullhorn me-1"></i>Siaran Pers</button>
    <button class="btn btn-pmi btn-sm" data-bs-toggle="modal" data-bs-target="#newNewsModal"><i class="fa-solid fa-plus me-1"></i>Tulis Berita Baru</button>
  </div>
  <?php endif; ?>
</div>

<ul class="nav nav-pills mb-3 gap-1">
  <?php foreach (['' => 'Semua', 'draft' => 'Draft', 'review' => 'Review', 'revision' => 'Revisi', 'approved' => 'Approved', 'published' => 'Published'] as $st => $lbl): ?>
    <li class="nav-item">
      <a class="nav-link btn-sm py-1 px-3 <?= $statusFilter === $st ? 'active bg-danger' : 'bg-white border text-dark' ?>" href="<?= e(url('/newsroom' . ($st ? '?status=' . $st : ''))) ?>"><?= $lbl ?></a>
    </li>
  <?php endforeach; ?>
</ul>

<div class="card-enterprise p-3 mb-4">
  <?php if (empty($newsList)): ?>
    <div class="empty-state"><i class="fa-regular fa-newspaper"></i><h6>Belum ada berita pada status ini</h6><p class="small mb-0">Klik "Tulis Berita Baru" untuk membuat naskah manual atau dibantu AI Journalist.</p></div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead><tr><th>Judul Berita</th><th>Kategori</th><th>Penulis</th><th>Tanggal Kegiatan</th><th>Status</th><th class="text-end">Aksi</th></tr></thead>
        <tbody>
          <?php foreach ($newsList as $n): ?>
          <tr>
            <td>
              <a href="<?= e(url('/newsroom/' . $n['id'])) ?>" class="fw-semibold text-decoration-none"><?= e($n['title']) ?></a>
              <?php if ($n['ai_assisted']): ?><span class="badge bg-primary-subtle text-primary ms-1">AI Assisted</span><?php endif; ?>
              <div class="text-muted small text-truncate" style="max-width:420px;"><?= e($n['lead_paragraph'] ?: '') ?></div>
            </td>
            <td class="small"><?= e($n['category_name'] ?: '-') ?></td>
            <td class="small"><?= e($n['author_name']) ?></td>
            <td class="small"><?= e(format_date_id($n['event_date'])) ?></td>
            <td><span class="badge bg-<?= match($n['status']) { 'published' => 'success', 'approved' => 'primary', 'review' => 'warning text-dark', 'revision' => 'danger', default => 'secondary' } ?> text-uppercase"><?= e($n['status']) ?></span></td>
            <td class="text-end text-nowrap">
              <a href="<?= e(url('/newsroom/' . $n['id'])) ?>" class="btn btn-outline-primary btn-sm">Buka</a>
              <a href="<?= e(url('/newsroom/' . $n['id'] . '/export')) ?>" class="btn btn-outline-secondary btn-sm" title="Download Word (.doc)"><i class="fa-solid fa-file-word"></i></a>
              <a href="<?= e(url('/newsroom/' . $n['id'] . '/export-pdf')) ?>" target="_blank" class="btn btn-outline-danger btn-sm" title="Cetak / Simpan PDF"><i class="fa-solid fa-file-pdf"></i></a>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<!-- Press Releases -->
<div class="card-enterprise p-3">
  <h6 class="fw-bold mb-3"><i class="fa-solid fa-bullhorn text-danger me-2"></i>Siaran Pers Resmi (<?= count($pressReleases) ?>)</h6>
  <?php if (empty($pressReleases)): ?>
    <p class="text-muted small mb-0">Belum ada siaran pers tercatat.</p>
  <?php else: ?>
    <div class="list-group list-group-flush">
      <?php foreach ($pressReleases as $pr): ?>
        <?php $prPhotos = \App\Services\SocialPublisherService::decodeMediaPaths($pr['media_paths'] ?? null); ?>
        <div class="list-group-item px-0 bg-transparent d-flex flex-wrap justify-content-between align-items-start gap-2">
          <div style="max-width:640px;">
            <div class="fw-semibold small"><?= e($pr['title']) ?> <span class="text-muted fw-normal"><?= $pr['release_number'] ? '(' . e($pr['release_number']) . ')' : '' ?></span></div>
            <div class="small text-muted"><?= e(format_date_id($pr['release_date'])) ?> &bull; Kontak: <?= e($pr['contact_person']) ?></div>
            <?php if (!empty($prPhotos)): ?>
              <div class="d-flex flex-wrap gap-1 mt-1">
                <?php foreach (array_slice($prPhotos, 0, 4) as $ph): ?>
                  <a href="<?= e(\App\Services\SocialPublisherService::absoluteUploadUrl($ph)) ?>" target="_blank" rel="noopener">
                    <img src="<?= e(\App\Services\SocialPublisherService::absoluteUploadUrl($ph)) ?>" alt="Foto Rilis" style="width:42px;height:42px;object-fit:cover;border-radius:4px;border:1px solid #ddd;">
                  </a>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
          <div class="d-flex align-items-center gap-1">
            <span class="badge bg-<?= match($pr['status']) { 'published' => 'success', 'approved' => 'primary', 'review' => 'warning text-dark', default => 'secondary' } ?> text-uppercase me-1"><?= e($pr['status']) ?></span>
            <a href="<?= e(url('/newsroom/press-release/' . $pr['id'] . '/export-doc')) ?>" class="btn btn-outline-primary btn-sm" title="Download Word (.doc)"><i class="fa-solid fa-file-word"></i></a>
            <a href="<?= e(url('/newsroom/press-release/' . $pr['id'] . '/export-pdf')) ?>" target="_blank" class="btn btn-outline-danger btn-sm" title="Cetak / Simpan PDF"><i class="fa-solid fa-file-pdf"></i></a>
            <?php if (can('newsroom.manage')): ?>
              <button type="button" class="btn btn-outline-dark btn-sm btn-edit-press"
                data-id="<?= (int) $pr['id'] ?>"
                data-number="<?= e((string) ($pr['release_number'] ?? '')) ?>"
                data-date="<?= e((string) ($pr['release_date'] ?? date('Y-m-d'))) ?>"
                data-contact="<?= e((string) ($pr['contact_person'] ?? '')) ?>"
                data-title="<?= e((string) $pr['title']) ?>"
                data-content="<?= e((string) $pr['content']) ?>"
                data-status="<?= e((string) $pr['status']) ?>"
                title="Edit &amp; Lampirkan Foto"><i class="fa-solid fa-pen-to-square"></i></button>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<!-- Modal New News -->
<div class="modal fade" id="newNewsModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form method="POST" action="<?= e(url('/newsroom')) ?>" enctype="multipart/form-data" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="ai_assisted" id="newsAiAssisted" value="0">
      <div class="modal-header"><h6 class="modal-title fw-bold">Tulis Berita Baru</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="p-3 bg-primary-subtle rounded mb-3">
          <div class="small fw-bold text-primary mb-1"><i class="fa-solid fa-sparkles me-1"></i>Bantu Tulis dengan AI Journalist (5W+1H)</div>
          <div class="input-group input-group-sm">
            <input type="text" id="aiNewsBrief" class="form-control" placeholder="Masukkan fakta singkat kegiatan (apa, siapa, kapan, di mana, mengapa)...">
            <button type="button" class="btn btn-ai" id="btnGenNewsAi">Buat Draft AI</button>
          </div>
        </div>
        <div class="mb-2"><label class="form-label small fw-semibold">Judul Berita *</label><input type="text" name="title" id="newsTitle" class="form-control" required></div>
        <div class="row g-2 mb-2">
          <div class="col-md-4"><label class="form-label small fw-semibold">Kategori</label>
            <select name="category_id" class="form-select form-select-sm">
              <?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Tanggal Kegiatan</label><input type="date" name="event_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>"></div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Lokasi Kegiatan</label><input type="text" name="event_location" class="form-control form-control-sm" placeholder="Semarang, Jawa Tengah"></div>
        </div>
        <div class="mb-2"><label class="form-label small fw-semibold">Lead / Teras Berita</label><textarea name="lead_paragraph" id="newsLead" rows="2" class="form-control"></textarea></div>
        <div class="mb-2"><label class="form-label small fw-semibold">Isi Berita *</label><textarea name="content" id="newsContent" rows="7" class="form-control" required></textarea></div>
        <div class="row g-2">
          <div class="col-md-6"><label class="form-label small fw-semibold">Foto Utama</label><input type="file" name="featured_image" class="form-control form-control-sm" accept="image/*"></div>
          <div class="col-md-6"><label class="form-label small fw-semibold">Tag (pisahkan koma)</label><input type="text" name="tags_csv" class="form-control form-control-sm" placeholder="PMI Jateng, Donor Darah, Relawan"></div>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-pmi">Simpan Draft Berita</button></div>
    </form>
  </div>
</div>

<!-- Modal Press Release -->
<div class="modal fade" id="newPressModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form method="POST" action="<?= e(url('/newsroom/press-release')) ?>" enctype="multipart/form-data" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header"><h6 class="modal-title fw-bold">Buat Siaran Pers Resmi</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="row g-2 mb-2">
          <div class="col-md-4"><label class="form-label small fw-semibold">Nomor Siaran Pers</label><input type="text" name="release_number" class="form-control form-control-sm" placeholder="SP/HUMAS-PMI-JT/..."></div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Tanggal Rilis</label><input type="date" name="release_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>"></div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Narahubung</label><input type="text" name="contact_person" class="form-control form-control-sm" value="Humas PMI Provinsi Jawa Tengah"></div>
        </div>
        <div class="mb-2"><label class="form-label small fw-semibold">Judul Siaran Pers *</label><input type="text" name="title" class="form-control" required></div>
        <div class="mb-2"><label class="form-label small fw-semibold">Isi Siaran Pers *</label><textarea name="content" rows="7" class="form-control" required></textarea></div>
        <div class="mb-2"><label class="form-label small fw-semibold">Lampiran Foto Dokumentasi (bisa pilih lebih dari 1)</label><input type="file" name="media_files[]" class="form-control form-control-sm" accept="image/*" multiple></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-pmi">Simpan Siaran Pers</button></div>
    </form>
  </div>
</div>

<!-- Modal Edit & Lampirkan Foto Siaran Pers -->
<div class="modal fade" id="editPressModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form method="POST" id="editPressForm" action="" enctype="multipart/form-data" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header"><h6 class="modal-title fw-bold">Edit Siaran Pers &amp; Lampirkan Foto</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="row g-2 mb-2">
          <div class="col-md-3"><label class="form-label small fw-semibold">Nomor</label><input type="text" name="release_number" id="editPrNumber" class="form-control form-control-sm"></div>
          <div class="col-md-3"><label class="form-label small fw-semibold">Tanggal</label><input type="date" name="release_date" id="editPrDate" class="form-control form-control-sm"></div>
          <div class="col-md-3"><label class="form-label small fw-semibold">Narahubung</label><input type="text" name="contact_person" id="editPrContact" class="form-control form-control-sm"></div>
          <div class="col-md-3"><label class="form-label small fw-semibold">Status</label>
            <select name="status" id="editPrStatus" class="form-select form-select-sm">
              <option value="draft">Draft</option><option value="review">Review</option><option value="approved">Approved</option><option value="published">Published</option>
            </select>
          </div>
        </div>
        <div class="mb-2"><label class="form-label small fw-semibold">Judul Siaran Pers *</label><input type="text" name="title" id="editPrTitle" class="form-control" required></div>
        <div class="mb-2"><label class="form-label small fw-semibold">Isi Siaran Pers *</label><textarea name="content" id="editPrContent" rows="7" class="form-control" required></textarea></div>
        <div class="mb-2"><label class="form-label small fw-semibold">Tambah Lampiran Foto Dokumentasi (bisa banyak)</label><input type="file" name="media_files[]" class="form-control form-control-sm" accept="image/*" multiple></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-pmi">Simpan Perubahan</button></div>
    </form>
  </div>
</div>

<script>
document.querySelectorAll('.btn-edit-press').forEach(btn => {
  btn.addEventListener('click', function () {
    document.getElementById('editPressForm').action = '<?= e(url('/newsroom/press-release')) ?>/' + this.dataset.id + '/update';
    document.getElementById('editPrNumber').value = this.dataset.number || '';
    document.getElementById('editPrDate').value = this.dataset.date || '';
    document.getElementById('editPrContact').value = this.dataset.contact || '';
    document.getElementById('editPrTitle').value = this.dataset.title || '';
    document.getElementById('editPrContent').value = this.dataset.content || '';
    document.getElementById('editPrStatus').value = this.dataset.status || 'draft';
    new bootstrap.Modal(document.getElementById('editPressModal')).show();
  });
});
document.getElementById('btnGenNewsAi')?.addEventListener('click', async function () {
  const brief = document.getElementById('aiNewsBrief').value.trim();
  if (!brief) return PMI.toast('warning', 'Isi fakta kegiatan terlebih dahulu.');
  this.disabled = true; this.textContent = 'Menyusun...';
  const res = await PMI.api('/api/newsroom/generate-ai', { method: 'POST', body: { brief } });
  this.disabled = false; this.textContent = 'Buat Draft AI';
  if (res.success) {
    document.getElementById('newsContent').value = res.content;
    document.getElementById('newsAiAssisted').value = '1';
    PMI.toast('success', 'Draft AI Journalist berhasil dimasukkan. Silakan periksa & edit sebelum disimpan.');
  } else {
    PMI.toast('error', res.content || res.message || 'Gagal menghubungi AI');
  }
});
</script>
