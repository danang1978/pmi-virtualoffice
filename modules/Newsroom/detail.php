<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <div>
    <h4 class="fw-bold mb-1"><?= e($article['title']) ?></h4>
    <div class="small text-muted">
      Status: <span class="badge bg-danger text-uppercase"><?= e($article['status']) ?></span>
      &bull; Penulis: <?= e($article['author_name']) ?>
      &bull; Lokasi: <?= e($article['event_location'] ?: '-') ?>
    </div>
  </div>
  <div class="d-flex gap-2">
    <a href="<?= e(url('/newsroom/' . $article['id'] . '/export')) ?>" class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-file-word me-1"></i>Export Siap Website (.doc)</a>
    <?php if (can('newsroom.manage')): ?>
      <form method="POST" action="<?= e(url('/newsroom/' . $article['id'] . '/delete')) ?>" data-confirm-delete="Hapus berita ini?">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-outline-danger btn-sm"><i class="fa-solid fa-trash"></i></button>
      </form>
    <?php endif; ?>
  </div>
</div>

<div class="row g-4">
  <div class="col-lg-8">
    <form method="POST" action="<?= e(url('/newsroom/' . $article['id'] . '/update')) ?>" enctype="multipart/form-data" class="card-enterprise p-4">
      <?= csrf_field() ?>
      <?php if ($article['featured_image']): ?>
        <img src="<?= e(url($article['featured_image'])) ?>" class="img-fluid rounded mb-3" style="max-height:280px;object-fit:cover;width:100%;" alt="Foto Utama">
      <?php endif; ?>
      <div class="mb-3"><label class="form-label small fw-semibold">Judul Berita</label><input type="text" name="title" class="form-control" value="<?= e($article['title']) ?>" required></div>
      <div class="row g-2 mb-3">
        <div class="col-md-4"><label class="form-label small fw-semibold">Kategori</label>
          <select name="category_id" class="form-select form-select-sm">
            <?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>" <?= (int) $article['category_id'] === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Tanggal Kegiatan</label><input type="date" name="event_date" class="form-control form-control-sm" value="<?= e($article['event_date']) ?>"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Lokasi</label><input type="text" name="event_location" class="form-control form-control-sm" value="<?= e($article['event_location']) ?>"></div>
      </div>
      <div class="mb-3"><label class="form-label small fw-semibold">Lead Berita</label><textarea name="lead_paragraph" rows="2" class="form-control"><?= e($article['lead_paragraph']) ?></textarea></div>
      <div class="mb-3"><label class="form-label small fw-semibold">Isi Berita</label><textarea name="content" rows="10" class="form-control" required><?= e($article['content']) ?></textarea></div>
      <div class="row g-2 mb-3">
        <div class="col-md-6"><label class="form-label small fw-semibold">Ganti Foto Utama</label><input type="file" name="featured_image" class="form-control form-control-sm" accept="image/*"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Catatan Revisi</label><input type="text" name="revision_note" class="form-control form-control-sm" placeholder="cth: Perbaikan lead & kutipan"></div>
      </div>
      <?php if (can('newsroom.manage')): ?>
        <button type="submit" class="btn btn-pmi"><i class="fa-solid fa-floppy-disk me-1"></i>Simpan Perubahan</button>
      <?php endif; ?>
    </form>
  </div>

  <div class="col-lg-4">
    <!-- Approval Workflow -->
    <div class="card-enterprise p-3 mb-3">
      <h6 class="fw-bold mb-3"><i class="fa-solid fa-check-double text-danger me-2"></i>Alur Persetujuan Redaksi</h6>
      <form method="POST" action="<?= e(url('/newsroom/' . $article['id'] . '/workflow')) ?>">
        <?= csrf_field() ?>
        <div class="mb-2">
          <textarea name="notes" rows="2" class="form-control form-control-sm" placeholder="Catatan review / persetujuan..."></textarea>
        </div>
        <div class="d-grid gap-2">
          <?php if (can('newsroom.manage')): ?>
            <button type="submit" name="action" value="submitted" class="btn btn-warning btn-sm">Ajukan ke Review Kepala Bagian</button>
          <?php endif; ?>
          <?php if (can('newsroom.approve')): ?>
            <button type="submit" name="action" value="revision_requested" class="btn btn-outline-danger btn-sm">Minta Revisi Penulis</button>
            <button type="submit" name="action" value="approved" class="btn btn-primary btn-sm">Setujui (Approve)</button>
            <button type="submit" name="action" value="published" class="btn btn-success btn-sm">Tandai Terbit (Published)</button>
          <?php endif; ?>
        </div>
      </form>
    </div>

    <!-- Approval History -->
    <div class="card-enterprise p-3 mb-3">
      <h6 class="fw-bold mb-2">Riwayat Persetujuan</h6>
      <?php if (empty($approvals)): ?>
        <p class="small text-muted mb-0">Belum ada catatan persetujuan.</p>
      <?php else: ?>
        <?php foreach ($approvals as $ap): ?>
          <div class="border-bottom py-2 small">
            <span class="badge bg-secondary text-uppercase"><?= e($ap['action']) ?></span>
            <strong><?= e($ap['approver_name']) ?></strong>
            <div class="text-muted"><?= e($ap['notes'] ?: '-') ?> &bull; <?= e(format_date_id($ap['created_at'], true)) ?></div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>

    <!-- Revision History -->
    <div class="card-enterprise p-3">
      <h6 class="fw-bold mb-2">Riwayat Revisi (<?= count($revisions) ?>)</h6>
      <?php foreach ($revisions as $rev): ?>
        <div class="border-bottom py-2 small">
          <strong>v<?= (int) $rev['version_no'] ?></strong> — <?= e($rev['revision_note']) ?>
          <div class="text-muted"><?= e($rev['reviser_name']) ?> &bull; <?= e(format_date_id($rev['created_at'], true)) ?></div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>
