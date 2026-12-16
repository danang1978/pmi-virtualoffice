<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <div>
    <h4 class="fw-bold mb-1">Creative Studio — Ruang Kerja Visual PMI</h4>
    <p class="text-muted small mb-0">Konsep poster, banner, infografis, carousel, materi edukasi kebencanaan, dan prompt gambar sesuai identitas PMI</p>
  </div>
  <?php if (can('creative.manage')): ?>
    <button class="btn btn-pmi btn-sm" data-bs-toggle="modal" data-bs-target="#newCreativeModal"><i class="fa-solid fa-wand-magic-sparkles me-1"></i>Proyek Desain Baru</button>
  <?php endif; ?>
</div>

<div class="alert alert-light border d-flex align-items-center gap-3 mb-4 small">
  <span class="badge bg-danger p-2"><i class="fa-solid fa-palette"></i></span>
  <div><strong>Panduan Identitas Visual PMI:</strong> Dominan Putih, Merah PMI (<code>#D71920</code>), Abu-abu Modern. Logo resmi PMI wajib ditempatkan tanpa mengubah bentuk, proporsi, atau warna. Output AI berupa konsep teks &amp; prompt gambar raster (bukan file editable).</div>
</div>

<?php if (empty($assets)): ?>
  <div class="card-enterprise empty-state"><i class="fa-solid fa-palette"></i><h6>Belum ada proyek desain di Creative Studio</h6><p class="small mb-0">Klik "Proyek Desain Baru" untuk menyusun konsep bersama AI Creative Designer.</p></div>
<?php else: ?>
  <div class="row g-3">
    <?php foreach ($assets as $a): ?>
    <div class="col-md-6 col-xl-4">
      <div class="card-enterprise p-3 h-100 d-flex flex-column">
        <?php if ($a['file_path']): ?>
          <img src="<?= e(url($a['file_path'])) ?>" class="img-fluid rounded mb-2" style="max-height:180px;object-fit:cover;width:100%;" alt="Preview Aset">
        <?php endif; ?>
        <div class="d-flex justify-content-between align-items-start mb-1">
          <h6 class="fw-bold mb-0"><?= e($a['title']) ?></h6>
          <span class="badge bg-danger-subtle text-danger text-uppercase"><?= e($a['asset_type']) ?></span>
        </div>
        <div class="small text-muted mb-2"><?= e($outputSizes[$a['output_size']]['label'] ?? $a['output_size']) ?> (<?= e($a['dimensions']) ?>)</div>
        <?php if ($a['ai_concept']): ?>
          <div class="small bg-body-tertiary p-2 rounded border mb-2 flex-grow-1" style="max-height:130px;overflow:auto;white-space:pre-wrap;"><?= e($a['ai_concept']) ?></div>
        <?php endif; ?>
        <div class="d-flex justify-content-between align-items-center pt-2 border-top small">
          <span class="text-muted"><?= $a['brand_compliance_checked'] ? '<i class="fa-solid fa-check-circle text-success me-1"></i>Brand PMI OK' : 'Perlu cek logo PMI' ?></span>
          <?php if (can('creative.manage')): ?>
            <form method="POST" action="<?= e(url('/creative-studio/' . $a['id'] . '/delete')) ?>" data-confirm-delete="Hapus aset desain ini?">
              <?= csrf_field() ?>
              <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2"><i class="fa-solid fa-trash"></i></button>
            </form>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<!-- Modal New Creative Asset -->
<div class="modal fade" id="newCreativeModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form method="POST" action="<?= e(url('/creative-studio')) ?>" enctype="multipart/form-data" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header"><h6 class="modal-title fw-bold">Proyek Desain Creative Studio</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="row g-2 mb-2">
          <div class="col-md-6"><label class="form-label small fw-semibold">Judul Desain *</label><input type="text" name="title" class="form-control" required></div>
          <div class="col-md-3"><label class="form-label small fw-semibold">Jenis Materi</label>
            <select name="asset_type" id="crType" class="form-select form-select-sm">
              <option value="poster">Poster</option><option value="banner">Banner</option><option value="infografis">Infografis</option><option value="carousel">Carousel</option><option value="edukasi">Materi Edukasi</option><option value="kampanye">Kampanye</option><option value="thumbnail">Thumbnail YouTube</option>
            </select>
          </div>
          <div class="col-md-3"><label class="form-label small fw-semibold">Ukuran Output</label>
            <select name="output_size" id="crSize" class="form-select form-select-sm">
              <?php foreach ($outputSizes as $k => $sz): ?><option value="<?= e($k) ?>"><?= e($sz['label']) ?></option><?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Brief Desain</label>
          <div class="input-group">
            <textarea name="design_brief" id="crBrief" rows="2" class="form-control" placeholder="Jelaskan kegiatan, pesan utama, target audiens..."></textarea>
            <button type="button" class="btn btn-ai" id="btnGenCreativeAi">Generate Konsep AI</button>
          </div>
        </div>
        <div class="mb-2"><label class="form-label small fw-semibold">Konsep Visual &amp; Prompt Gambar (AI)</label><textarea name="ai_concept" id="crConcept" rows="6" class="form-control"></textarea></div>
        <div class="row g-2 align-items-center">
          <div class="col-md-7"><label class="form-label small fw-semibold">Upload Hasil Desain / Referensi Gambar</label><input type="file" name="asset_file" class="form-control form-control-sm" accept="image/*"></div>
          <div class="col-md-5 pt-3">
            <label class="form-check small"><input class="form-check-input" type="checkbox" name="brand_compliance_checked" value="1"> Logo resmi &amp; warna PMI telah diverifikasi</label>
          </div>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-pmi">Simpan Proyek</button></div>
    </form>
  </div>
</div>

<script>
document.getElementById('btnGenCreativeAi')?.addEventListener('click', async function () {
  const brief = document.getElementById('crBrief').value.trim();
  if (!brief) return PMI.toast('warning', 'Isi brief desain terlebih dahulu.');
  this.disabled = true; this.textContent = 'Memproses...';
  const res = await PMI.api('/api/creative-studio/generate-concept', {
    method: 'POST',
    body: { brief, asset_type: document.getElementById('crType').value, output_size: document.getElementById('crSize').value }
  });
  this.disabled = false; this.textContent = 'Generate Konsep AI';
  if (res.success) {
    document.getElementById('crConcept').value = res.content;
    PMI.toast('success', 'Konsep desain & prompt gambar berhasil disusun!');
  } else {
    PMI.toast('error', res.content || res.message);
  }
});
</script>
