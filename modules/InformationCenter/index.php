<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <div>
    <h4 class="fw-bold mb-1">Information Center — Data Operasional PMI Jateng</h4>
    <p class="text-muted small mb-0">Informasi kejadian, layanan MJ, ambulans, Pusdatin, logistik, dan Laporan Situasi (Sitrep) terverifikasi</p>
  </div>
  <?php if (can('info.posko') || can('info.logistik') || can('info.verify')): ?>
    <button class="btn btn-pmi btn-sm" data-bs-toggle="modal" data-bs-target="#newInfoModal"><i class="fa-solid fa-plus me-1"></i>Input Laporan Operasional</button>
  <?php endif; ?>
</div>

<div class="d-flex flex-wrap gap-1 mb-3">
  <?php foreach (['' => 'Semua', 'kejadian' => 'Kejadian', 'layanan' => 'Layanan', 'ambulans' => 'Ambulans', 'layanan_mj' => 'Layanan MJ', 'pusdatin' => 'Pusdatin', 'logistik' => 'Logistik', 'sitrep' => 'Sitrep'] as $k => $v): ?>
    <a href="<?= e(url('/information-center' . ($k ? '?type=' . $k : ''))) ?>" class="btn btn-sm <?= $typeFilter === $k ? 'btn-danger' : 'btn-outline-secondary' ?>"><?= $v ?></a>
  <?php endforeach; ?>
</div>

<div class="card-enterprise p-3">
  <?php if (empty($reports)): ?>
    <div class="empty-state"><i class="fa-solid fa-tower-broadcast"></i><h6>Belum ada laporan informasi operasional</h6><p class="small mb-0">Petugas Posko dan Pengelola Logistik dapat memasukkan laporan untuk diverifikasi sebelum dipublikasikan.</p></div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead><tr><th>Jenis</th><th>Judul &amp; Ringkasan Fakta</th><th>Lokasi / Waktu</th><th>Pelapor</th><th>Verifikasi</th><th class="text-end">Aksi</th></tr></thead>
        <tbody>
          <?php foreach ($reports as $r): ?>
          <?php $rPhotos = \App\Services\SocialPublisherService::decodeMediaPaths($r['media_paths'] ?? null); ?>
          <tr>
            <td><span class="badge bg-dark text-uppercase"><?= e(str_replace('_', ' ', $r['report_type'])) ?></span></td>
            <td style="max-width:360px;">
              <div class="fw-semibold small"><?= e($r['title']) ?></div>
              <div class="small text-muted"><?= e(mb_substr($r['summary'], 0, 140)) ?></div>
              <?php if (!empty($rPhotos)): ?>
                <div class="d-flex flex-wrap gap-1 mt-1">
                  <?php foreach (array_slice($rPhotos, 0, 4) as $ph): ?>
                    <a href="<?= e(\App\Services\SocialPublisherService::absoluteUploadUrl($ph)) ?>" target="_blank" rel="noopener">
                      <img src="<?= e(\App\Services\SocialPublisherService::absoluteUploadUrl($ph)) ?>" alt="Foto Laporan" style="width:42px;height:42px;object-fit:cover;border-radius:4px;border:1px solid #ddd;">
                    </a>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </td>
            <td class="small"><?= e($r['location'] ?: '-') ?><div class="text-muted"><?= e(format_date_id($r['incident_date'], true)) ?></div></td>
            <td class="small"><?= e($r['reporter_name'] ?: '-') ?></td>
            <td>
              <span class="badge bg-<?= match($r['verification_status']) { 'verified','published_ready' => 'success', 'rejected' => 'danger', default => 'warning text-dark' } ?> text-uppercase"><?= e(str_replace('_', ' ', $r['verification_status'])) ?></span>
            </td>
            <td class="text-end text-nowrap">
              <a href="<?= e(url('/information-center/' . $r['id'] . '/export-doc')) ?>" class="btn btn-outline-primary btn-sm" title="Download Word (.doc)"><i class="fa-solid fa-file-word"></i></a>
              <a href="<?= e(url('/information-center/' . $r['id'] . '/export-pdf')) ?>" target="_blank" class="btn btn-outline-danger btn-sm" title="Cetak / Simpan PDF"><i class="fa-solid fa-file-pdf"></i></a>
              <button type="button" class="btn btn-outline-dark btn-sm btn-edit-info"
                data-id="<?= (int) $r['id'] ?>"
                data-title="<?= e((string) $r['title']) ?>"
                data-location="<?= e((string) ($r['location'] ?? '')) ?>"
                data-summary="<?= e((string) ($r['summary'] ?? '')) ?>"
                data-details="<?= e((string) ($r['details'] ?? '')) ?>"
                title="Edit &amp; Lampirkan Foto"><i class="fa-solid fa-pen-to-square"></i></button>
              <?php if (can('info.verify') && in_array($r['verification_status'], ['draft', 'pending_verification'], true)): ?>
                <form method="POST" action="<?= e(url('/information-center/' . $r['id'] . '/verify')) ?>" class="d-inline">
                  <?= csrf_field() ?>
                  <input type="hidden" name="verification_status" value="verified">
                  <button type="submit" class="btn btn-outline-success btn-sm">Verifikasi</button>
                </form>
              <?php endif; ?>
              <?php if (in_array($r['verification_status'], ['verified', 'published_ready'], true) && can('ai.use')): ?>
                <button type="button" class="btn btn-outline-primary btn-sm btn-sitrep-ai" data-id="<?= (int) $r['id'] ?>"><i class="fa-solid fa-sparkles me-1"></i>Olahan AI</button>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<!-- Modal New Info Report -->
<div class="modal fade" id="newInfoModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form method="POST" action="<?= e(url('/information-center')) ?>" enctype="multipart/form-data" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header"><h6 class="modal-title fw-bold">Input Laporan Informasi Operasional</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="row g-2 mb-2">
          <div class="col-md-4"><label class="form-label small fw-semibold">Jenis Informasi *</label>
            <select name="report_type" class="form-select form-select-sm">
              <?php if (can('info.posko') || can('info.verify')): ?>
                <option value="kejadian">Informasi Kejadian</option>
                <option value="layanan">Informasi Layanan</option>
                <option value="ambulans">Layanan Ambulans</option>
                <option value="layanan_mj">Layanan MJ</option>
                <option value="pusdatin">Data Pusdatin</option>
                <option value="sitrep">Laporan Situasi (Sitrep)</option>
              <?php endif; ?>
              <?php if (can('info.logistik') || can('info.verify')): ?>
                <option value="logistik">Informasi Gudang &amp; Distribusi Logistik</option>
              <?php endif; ?>
            </select>
          </div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Waktu Kejadian/Laporan</label><input type="datetime-local" name="incident_date" class="form-control form-control-sm"></div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Lokasi</label><input type="text" name="location" class="form-control form-control-sm" placeholder="Kab/Kota, Kecamatan"></div>
        </div>
        <div class="mb-2"><label class="form-label small fw-semibold">Judul Laporan *</label><input type="text" name="title" class="form-control" required></div>
        <div class="mb-2"><label class="form-label small fw-semibold">Ringkasan Fakta Terverifikasi *</label><textarea name="summary" rows="3" class="form-control" required></textarea></div>
        <div class="mb-2"><label class="form-label small fw-semibold">Rincian Operasional (Jumlah Personel, Armada, Bantuan, dll.)</label><textarea name="details" rows="4" class="form-control"></textarea></div>
        <div class="mb-2"><label class="form-label small fw-semibold">Lampiran Foto Dokumentasi (bisa pilih lebih dari 1)</label><input type="file" name="media_files[]" class="form-control form-control-sm" accept="image/*" multiple></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-pmi">Kirim untuk Verifikasi</button></div>
    </form>
  </div>
</div>

<!-- Modal Edit & Lampirkan Foto Laporan Kegiatan -->
<div class="modal fade" id="editInfoModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form method="POST" id="editInfoForm" action="" enctype="multipart/form-data" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header"><h6 class="modal-title fw-bold">Edit Laporan &amp; Lampirkan Foto</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="row g-2 mb-2">
          <div class="col-md-8"><label class="form-label small fw-semibold">Judul Laporan *</label><input type="text" name="title" id="editInfoTitle" class="form-control" required></div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Lokasi</label><input type="text" name="location" id="editInfoLocation" class="form-control"></div>
        </div>
        <div class="mb-2"><label class="form-label small fw-semibold">Ringkasan *</label><textarea name="summary" id="editInfoSummary" rows="2" class="form-control" required></textarea></div>
        <div class="mb-2"><label class="form-label small fw-semibold">Isi / Rincian Laporan</label><textarea name="details" id="editInfoDetails" rows="7" class="form-control"></textarea></div>
        <div class="mb-2"><label class="form-label small fw-semibold">Tambah Lampiran Foto Dokumentasi (bisa banyak)</label><input type="file" name="media_files[]" class="form-control form-control-sm" accept="image/*" multiple></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-pmi">Simpan Perubahan</button></div>
    </form>
  </div>
</div>

<script>
document.querySelectorAll('.btn-edit-info').forEach(btn => {
  btn.addEventListener('click', function () {
    document.getElementById('editInfoForm').action = '<?= e(url('/information-center')) ?>/' + this.dataset.id + '/update';
    document.getElementById('editInfoTitle').value = this.dataset.title || '';
    document.getElementById('editInfoLocation').value = this.dataset.location || '';
    document.getElementById('editInfoSummary').value = this.dataset.summary || '';
    document.getElementById('editInfoDetails').value = this.dataset.details || '';
    new bootstrap.Modal(document.getElementById('editInfoModal')).show();
  });
});
document.querySelectorAll('.btn-sitrep-ai').forEach(btn => {
  btn.addEventListener('click', async function () {
    this.disabled = true; this.textContent = 'Mengolah...';
    const res = await PMI.api('/api/information-center/' + this.dataset.id + '/ai-sitrep', { method: 'POST' });
    this.disabled = false; this.innerHTML = '<i class="fa-solid fa-sparkles me-1"></i>Olahan AI';
    if (res.success && window.Swal) {
      Swal.fire({ title: 'Olahan AI Information Officer', html: `<pre class="text-start small p-2 bg-light border rounded" style="white-space:pre-wrap;max-height:400px;overflow:auto;">${res.content.replace(/</g,'&lt;')}</pre>`, width: 720, confirmButtonText: 'Copy & Tutup' }).then(() => PMI.copyText(res.content));
    } else {
      PMI.toast('error', res.content || res.message);
    }
  });
});
</script>
