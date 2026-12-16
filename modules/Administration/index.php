<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <div>
    <h4 class="fw-bold mb-1">Administration — Persuratan, Nota Dinas &amp; Arsip Digital</h4>
    <p class="text-muted small mb-0">Pengelolaan surat masuk, disposisi, surat keluar, nota dinas, dan arsip digital Bagian Humas &amp; Infokom</p>
  </div>
  <?php if (can('admin_office.manage')): ?>
  <div class="d-flex flex-wrap gap-2">
    <button class="btn btn-pmi btn-sm" data-bs-toggle="modal" data-bs-target="#incomingModal"><i class="fa-solid fa-inbox me-1"></i>Surat Masuk</button>
    <button class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#outgoingModal"><i class="fa-solid fa-paper-plane me-1"></i>Surat Keluar</button>
    <button class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#memoModal"><i class="fa-solid fa-file-lines me-1"></i>Nota Dinas</button>
    <button class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#docModal"><i class="fa-solid fa-box-archive me-1"></i>Arsip Digital</button>
  </div>
  <?php endif; ?>
</div>

<ul class="nav nav-tabs mb-3" role="tablist">
  <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabIncoming" type="button">Surat Masuk (<?= count($incoming) ?>)</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabOutgoing" type="button">Surat Keluar (<?= count($outgoing) ?>)</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabMemo" type="button">Nota Dinas &amp; Pengajuan (<?= count($memos) ?>)</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabArchive" type="button">Arsip Digital (<?= count($documents) ?>)</button></li>
</ul>

<div class="tab-content">
  <div class="tab-pane fade show active" id="tabIncoming">
    <div class="card-enterprise p-3">
      <?php if (empty($incoming)): ?>
        <div class="empty-state py-4"><i class="fa-solid fa-inbox"></i><div class="small">Belum ada surat masuk tercatat.</div></div>
      <?php else: ?>
        <div class="table-responsive"><table class="table table-hover align-middle mb-0">
          <thead><tr><th>No. Surat</th><th>Tgl Terima</th><th>Pengirim</th><th>Perihal</th><th>Disposisi</th><th>Status</th></tr></thead>
          <tbody>
            <?php foreach ($incoming as $l): ?>
            <tr>
              <td class="fw-semibold small"><?= e($l['letter_number']) ?></td>
              <td class="small"><?= e(format_date_id($l['received_date'])) ?></td>
              <td class="small"><?= e($l['sender']) ?></td>
              <td class="small"><?= e($l['subject']) ?></td>
              <td class="small"><?= e($l['disposed_to_name'] ?: '-') ?><div class="text-muted" style="font-size:0.74rem;"><?= e($l['disposition_notes']) ?></div></td>
              <td><span class="badge bg-primary-subtle text-primary text-uppercase"><?= e($l['status']) ?></span></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table></div>
      <?php endif; ?>
    </div>
  </div>

  <div class="tab-pane fade" id="tabOutgoing">
    <div class="card-enterprise p-3">
      <?php if (empty($outgoing)): ?>
        <div class="empty-state py-4"><i class="fa-solid fa-paper-plane"></i><div class="small">Belum ada surat keluar tercatat.</div></div>
      <?php else: ?>
        <div class="table-responsive"><table class="table table-hover align-middle mb-0">
          <thead><tr><th>No. Surat</th><th>Tanggal</th><th>Tujuan</th><th>Perihal</th><th>Status</th></tr></thead>
          <tbody>
            <?php foreach ($outgoing as $l): ?>
            <tr>
              <td class="fw-semibold small"><?= e($l['letter_number']) ?></td>
              <td class="small"><?= e(format_date_id($l['letter_date'])) ?></td>
              <td class="small"><?= e($l['recipient']) ?></td>
              <td class="small"><?= e($l['subject']) ?></td>
              <td><span class="badge bg-secondary text-uppercase"><?= e($l['status']) ?></span></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table></div>
      <?php endif; ?>
    </div>
  </div>

  <div class="tab-pane fade" id="tabMemo">
    <div class="card-enterprise p-3">
      <?php if (empty($memos)): ?>
        <div class="empty-state py-4"><i class="fa-solid fa-file-lines"></i><div class="small">Belum ada nota dinas atau pengajuan kebutuhan.</div></div>
      <?php else: ?>
        <div class="list-group list-group-flush">
          <?php foreach ($memos as $m): ?>
            <div class="list-group-item px-0 bg-transparent">
              <div class="d-flex justify-content-between"><strong class="small"><?= e($m['title']) ?></strong><span class="badge bg-light text-dark border text-uppercase"><?= e(str_replace('_', ' ', $m['memo_type'])) ?></span></div>
              <div class="small text-muted"><?= e(mb_substr($m['content'], 0, 180)) ?>...</div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="tab-pane fade" id="tabArchive">
    <div class="card-enterprise p-3">
      <?php if (empty($documents)): ?>
        <div class="empty-state py-4"><i class="fa-solid fa-box-archive"></i><div class="small">Belum ada dokumen arsip digital.</div></div>
      <?php else: ?>
        <div class="table-responsive"><table class="table table-hover align-middle mb-0">
          <thead><tr><th>Judul Dokumen</th><th>Kategori</th><th>File</th><th>Tanggal Upload</th></tr></thead>
          <tbody>
            <?php foreach ($documents as $d): ?>
            <tr>
              <td class="fw-semibold small"><?= e($d['title']) ?></td>
              <td class="small"><?= e($d['category_name'] ?: 'Umum') ?></td>
              <td class="small text-muted"><?= e($d['file_name']) ?> (<?= round((int)$d['file_size']/1024, 1) ?> KB)</td>
              <td class="small"><?= e(format_date_id($d['created_at'], true)) ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table></div>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Modal Incoming Letter -->
<div class="modal fade" id="incomingModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" action="<?= e(url('/administration/incoming')) ?>" enctype="multipart/form-data" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header"><h6 class="modal-title fw-bold">Catat Surat Masuk</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="row g-2 mb-2">
          <div class="col-md-6"><label class="form-label small fw-semibold">Nomor Surat *</label><input type="text" name="letter_number" class="form-control form-control-sm" required></div>
          <div class="col-md-6"><label class="form-label small fw-semibold">Tanggal Terima</label><input type="date" name="received_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>"></div>
        </div>
        <div class="mb-2"><label class="form-label small fw-semibold">Pengirim / Instansi *</label><input type="text" name="sender" class="form-control" required></div>
        <div class="mb-2"><label class="form-label small fw-semibold">Perihal *</label><input type="text" name="subject" class="form-control" required></div>
        <div class="row g-2 mb-2">
          <div class="col-md-6"><label class="form-label small fw-semibold">Sifat Surat</label><select name="priority" class="form-select form-select-sm"><option value="biasa">Biasa</option><option value="penting">Penting</option><option value="segera">Segera</option><option value="rahasia">Rahasia</option></select></div>
          <div class="col-md-6"><label class="form-label small fw-semibold">Disposisi Kepada</label>
            <select name="disposition_to" class="form-select form-select-sm"><option value="0">-- Belum Disposisi --</option><?php foreach ($users as $u): ?><option value="<?= (int) $u['id'] ?>"><?= e($u['name']) ?></option><?php endforeach; ?></select>
          </div>
        </div>
        <div class="mb-2"><label class="form-label small fw-semibold">Catatan Disposisi</label><textarea name="disposition_notes" rows="2" class="form-control form-control-sm"></textarea></div>
        <div class="mb-2"><label class="form-label small fw-semibold">Scan Surat (PDF/JPG/PNG)</label><input type="file" name="letter_file" class="form-control form-control-sm"></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-pmi">Simpan Surat Masuk</button></div>
    </form>
  </div>
</div>

<!-- Modal Outgoing Letter -->
<div class="modal fade" id="outgoingModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form method="POST" action="<?= e(url('/administration/outgoing')) ?>" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header"><h6 class="modal-title fw-bold">Buat Draft Surat Keluar</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="p-2 bg-primary-subtle rounded mb-2">
          <div class="input-group input-group-sm">
            <input type="text" id="aiLetterInst" class="form-control" placeholder="Minta AI Secretary menyusun draft surat (cth: surat undangan liputan donor darah)...">
            <button type="button" class="btn btn-ai" id="btnGenLetterAi">Draft AI Secretary</button>
          </div>
        </div>
        <div class="row g-2 mb-2">
          <div class="col-md-6"><label class="form-label small fw-semibold">Nomor Surat *</label><input type="text" name="letter_number" class="form-control form-control-sm" required></div>
          <div class="col-md-6"><label class="form-label small fw-semibold">Tanggal Surat</label><input type="date" name="letter_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>"></div>
        </div>
        <div class="mb-2"><label class="form-label small fw-semibold">Tujuan / Penerima *</label><input type="text" name="recipient" class="form-control" required></div>
        <div class="mb-2"><label class="form-label small fw-semibold">Perihal *</label><input type="text" name="subject" class="form-control" required></div>
        <div class="mb-2"><label class="form-label small fw-semibold">Draft Isi Surat</label><textarea name="body_draft" id="outLetterBody" rows="6" class="form-control"></textarea></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-pmi">Simpan Draft</button></div>
    </form>
  </div>
</div>

<!-- Modal Memo -->
<div class="modal fade" id="memoModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" action="<?= e(url('/administration/memo')) ?>" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header"><h6 class="modal-title fw-bold">Nota Dinas / Pengajuan Kebutuhan</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="mb-2"><label class="form-label small fw-semibold">Jenis Dokumen</label><select name="memo_type" class="form-select form-select-sm"><option value="nota_dinas">Nota Dinas</option><option value="laporan_kegiatan">Laporan Kegiatan</option><option value="pengajuan_kebutuhan">Pengajuan Kebutuhan</option></select></div>
        <div class="mb-2"><label class="form-label small fw-semibold">Judul *</label><input type="text" name="title" class="form-control" required></div>
        <div class="mb-2"><label class="form-label small fw-semibold">Ditujukan Kepada</label><input type="text" name="recipient" class="form-control"></div>
        <div class="mb-2"><label class="form-label small fw-semibold">Isi Dokumen *</label><textarea name="content" rows="5" class="form-control" required></textarea></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-pmi">Simpan</button></div>
    </form>
  </div>
</div>

<!-- Modal Archive Doc -->
<div class="modal fade" id="docModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" action="<?= e(url('/administration/document')) ?>" enctype="multipart/form-data" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header"><h6 class="modal-title fw-bold">Upload Arsip Digital</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="mb-2"><label class="form-label small fw-semibold">Judul Dokumen *</label><input type="text" name="title" class="form-control" required></div>
        <div class="mb-2"><label class="form-label small fw-semibold">Kategori</label><select name="category_id" class="form-select form-select-sm"><?php foreach ($docCats as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
        <div class="mb-2"><label class="form-label small fw-semibold">File Dokumen *</label><input type="file" name="doc_file" class="form-control" required></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-pmi">Arsipkan</button></div>
    </form>
  </div>
</div>

<script>
document.getElementById('btnGenLetterAi')?.addEventListener('click', async function () {
  const inst = document.getElementById('aiLetterInst').value.trim();
  if (!inst) return PMI.toast('warning', 'Isi instruksi surat terlebih dahulu.');
  this.disabled = true; this.textContent = 'Menyusun...';
  const res = await PMI.api('/api/administration/ai-draft', { method: 'POST', body: { doc_type: 'surat_keluar', instruction: inst } });
  this.disabled = false; this.textContent = 'Draft AI Secretary';
  if (res.success) {
    document.getElementById('outLetterBody').value = res.content;
    PMI.toast('success', 'Draft AI Secretary berhasil dibuat.');
  } else {
    PMI.toast('error', res.content || res.message);
  }
});
</script>
