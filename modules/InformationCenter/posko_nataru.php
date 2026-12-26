<?php
  $publicUrl = rtrim((string) \App\Core\Env::get('APP_URL', url('/')), '/') . '/form/posko-nataru';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <div>
    <h4 class="fw-bold mb-1"><i class="fa-solid fa-tent text-danger me-2"></i>Pendataan Posko Natal &amp; Tahun Baru (Nataru)</h4>
    <p class="text-muted small mb-0">Form pendataan posko se-Jawa Tengah, rekap kapasitas SDM &amp; Sarpras, dan kirim rekap otomatis ke Grup WhatsApp</p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a href="<?= e(url('/form/posko-nataru')) ?>" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-arrow-up-right-from-square me-1"></i>Buka Form Publik</a>
    <a href="<?= e(url('/posko-nataru/export')) ?>" class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-file-csv me-1"></i>Export CSV</a>
    <form method="POST" action="<?= e(url('/posko-nataru/send-recap')) ?>" class="d-inline">
      <?= csrf_field() ?>
      <button type="submit" class="btn btn-success btn-sm"><i class="fa-brands fa-whatsapp me-1"></i>Kirim Rekap ke Grup WA</button>
    </form>
  </div>
</div>

<!-- Link Form Publik Siap Bagikan -->
<div class="card-enterprise p-2 px-3 mb-3 bg-body-tertiary">
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div class="small">
      <i class="fa-solid fa-link text-danger me-1"></i><strong>Link Form Pendataan Publik (tanpa login, bisa dibagikan ke PMI Kab/Kota):</strong>
      <code class="ms-1" id="nataruPublicLink"><?= e($publicUrl) ?></code>
    </div>
    <button type="button" class="btn btn-outline-dark btn-sm py-0 px-2" onclick="navigator.clipboard.writeText(document.getElementById('nataruPublicLink').textContent.trim()); this.innerHTML='<i class=\'fa-solid fa-check me-1\'></i>Tersalin!'; setTimeout(()=>this.innerHTML='<i class=\'fa-regular fa-copy me-1\'></i>Salin Link', 2000);">
      <i class="fa-regular fa-copy me-1"></i>Salin Link
    </button>
  </div>
</div>

<!-- KPI Summary -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3">
    <div class="card-enterprise p-3">
      <div class="kpi-label">Total Posko Terdata</div>
      <div class="kpi-value text-danger"><?= (int) $stats['total_posko'] ?></div>
      <div class="text-muted" style="font-size:0.74rem;">Mandiri: <strong><?= (int) $stats['mandiri'] ?></strong> | Gabung: <strong><?= (int) $stats['gabung'] ?></strong></div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card-enterprise p-3">
      <div class="kpi-label">Total SDM Siaga</div>
      <div class="kpi-value text-primary"><?= (int) $stats['total_sdm'] ?></div>
      <div class="text-muted" style="font-size:0.74rem;">Personil / Relawan / Medis</div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card-enterprise p-3">
      <div class="kpi-label">Total Unit Ambulans</div>
      <div class="kpi-value text-success"><?= (int) $stats['total_ambulan'] ?></div>
      <div class="text-muted" style="font-size:0.74rem;">Motor: <strong><?= (int) $stats['total_motor'] ?></strong> | Tenda: <strong><?= (int) $stats['total_tenda'] ?></strong></div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card-enterprise p-3">
      <div class="kpi-label">Tujuan Rekap WA</div>
      <div class="kpi-value fs-6 mt-1">
        <span class="badge bg-success"><?= count($waConfig['group_jids'] ?? []) ?> Grup WA</span>
        <span class="badge bg-<?= !empty($waConfig['auto_notif_new']) ? 'primary' : 'secondary' ?>">Auto-Notif: <?= !empty($waConfig['auto_notif_new']) ? 'ON' : 'OFF' ?></span>
      </div>
    </div>
  </div>
</div>

<div class="row g-3 mb-4">
  <!-- Form Tambah Posko Nataru -->
  <div class="col-lg-7">
    <form method="POST" action="<?= e(url('/posko-nataru')) ?>" class="card-enterprise p-3 h-100">
      <?= csrf_field() ?>
      <h6 class="fw-bold mb-3 pb-2 border-bottom"><i class="fa-solid fa-plus-circle text-danger me-2"></i>Input Data Posko Natal &amp; Tahun Baru</h6>

      <div class="row g-2 mb-2">
        <div class="col-md-6">
          <label class="form-label small fw-semibold mb-1">PMI Cabang / Provinsi *</label>
          <select name="pmi_cabang" class="form-select form-select-sm" required>
            <?php foreach ($cabangList as $cab): ?>
              <option value="<?= e($cab) ?>"><?= e($cab) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold mb-1">Nama Posko *</label>
          <input type="text" name="nama_posko" class="form-control form-control-sm" placeholder="cth: Posko Nataru Rest Area KM 429" required>
        </div>
      </div>

      <div class="row g-2 mb-2">
        <div class="col-md-8">
          <label class="form-label small fw-semibold mb-1">Lokasi Lengkap Posko *</label>
          <input type="text" name="lokasi" class="form-control form-control-sm" placeholder="Alamat / Titik lokasi posko" required>
        </div>
        <div class="col-md-4">
          <label class="form-label small fw-semibold mb-1">Jam Operasional</label>
          <input type="text" name="jam_operasional" class="form-control form-control-sm" value="24 Jam" placeholder="cth: 24 Jam / 08.00-20.00">
        </div>
      </div>

      <div class="row g-2 mb-2">
        <div class="col-md-4">
          <label class="form-label small fw-semibold mb-1">Tanggal Mulai Beroperasi *</label>
          <input type="date" name="tanggal_mulai" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required>
        </div>
        <div class="col-md-4">
          <label class="form-label small fw-semibold mb-1">Tanggal Selesai Beroperasi *</label>
          <input type="date" name="tanggal_selesai" class="form-control form-control-sm" value="<?= date('Y-m-d', strtotime('+7 days')) ?>" required>
        </div>
        <div class="col-md-4">
          <label class="form-label small fw-semibold mb-1">Sifat Posko *</label>
          <select name="jenis_posko" id="jenisPoskoAdd" class="form-select form-select-sm" onchange="document.getElementById('instansiGabungWrap').style.display = this.value === 'gabung' ? 'block' : 'none';">
            <option value="mandiri">Mandiri (PMI)</option>
            <option value="gabung">Gabung (Lintas Instansi)</option>
          </select>
        </div>
      </div>

      <div class="mb-2" id="instansiGabungWrap" style="display:none;">
        <label class="form-label small fw-semibold mb-1">Gabung Dengan Instansi Apa Saja?</label>
        <input type="text" name="instansi_gabung" class="form-control form-control-sm" placeholder="cth: Polri, TNI, Dishub, Dinkes, BPBD">
      </div>

      <div class="row g-2 mb-2">
        <div class="col-md-4">
          <label class="form-label small fw-semibold mb-1">Jumlah SDM Siaga *</label>
          <input type="number" min="0" name="sdm_total" class="form-control form-control-sm" value="6" required>
        </div>
        <div class="col-md-8">
          <label class="form-label small fw-semibold mb-1">Rincian SDM (opsional)</label>
          <input type="text" name="sdm_rincian" class="form-control form-control-sm" placeholder="cth: 1 Dokter, 2 Perawat, 4 KSR/Relawan, 1 Driver">
        </div>
      </div>

      <div class="row g-2 mb-2">
        <div class="col-4">
          <label class="form-label small fw-semibold mb-1">Unit Ambulans</label>
          <input type="number" min="0" name="sarpras_ambulan" class="form-control form-control-sm" value="1">
        </div>
        <div class="col-4">
          <label class="form-label small fw-semibold mb-1">Motor Respon</label>
          <input type="number" min="0" name="sarpras_motor" class="form-control form-control-sm" value="0">
        </div>
        <div class="col-4">
          <label class="form-label small fw-semibold mb-1">Tenda Posko</label>
          <input type="number" min="0" name="sarpras_tenda" class="form-control form-control-sm" value="1">
        </div>
      </div>

      <div class="mb-2">
        <label class="form-label small fw-semibold mb-1">Sarpras Lainnya (Tandu, Oksigen, P3K, HT, dll.)</label>
        <input type="text" name="sarpras_lainnya" class="form-control form-control-sm" placeholder="cth: 2 Tandu, 2 Tabung O2, Tas PP, HT, Obat-obatan">
      </div>

      <div class="row g-2 mb-3">
        <div class="col-md-6">
          <label class="form-label small fw-semibold mb-1">Nama PIC / Koordinator Posko</label>
          <input type="text" name="pic_nama" class="form-control form-control-sm" placeholder="Nama koordinator">
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold mb-1">No. HP / WA PIC</label>
          <input type="text" name="pic_hp" class="form-control form-control-sm" placeholder="cth: 0812xxxx">
        </div>
      </div>

      <button type="submit" class="btn btn-pmi btn-sm w-100"><i class="fa-solid fa-floppy-disk me-1"></i>Simpan Data Posko Nataru</button>
    </form>
  </div>

  <!-- Pengaturan Kirim Rekap WA ke Grup -->
  <div class="col-lg-5">
    <form method="POST" action="<?= e(url('/posko-nataru/config')) ?>" class="card-enterprise p-3 h-100">
      <?= csrf_field() ?>
      <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
        <h6 class="fw-bold mb-0"><i class="fa-brands fa-whatsapp text-success me-2"></i>Pengaturan Kirim Rekap ke Grup WA</h6>
        <div class="form-check form-switch mb-0">
          <input class="form-check-input" type="checkbox" name="nataru_auto_notif_new" id="natAutoNew" <?= !empty($waConfig['auto_notif_new']) ? 'checked' : '' ?>>
          <label class="form-check-label small fw-bold" for="natAutoNew">Auto-Notif Input Baru</label>
        </div>
      </div>

      <div class="mb-2">
        <label class="form-label small fw-semibold mb-1">Pilih Grup WA Tujuan Rekap (bisa lebih dari 1)</label>
        <div class="border rounded p-2 bg-body-tertiary" style="max-height:175px;overflow:auto;">
          <?php $selJids = $waConfig['group_jids'] ?? []; ?>
          <?php foreach (($waGroups ?? []) as $wg): ?>
            <label class="form-check small mb-1" style="cursor:pointer;">
              <input class="form-check-input" type="checkbox" name="nataru_wa_group_jids[]" value="<?= e($wg['jid']) ?>" <?= in_array($wg['jid'], $selJids, true) ? 'checked' : '' ?>>
              <span class="fw-semibold"><?= e($wg['name']) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="mb-2">
        <label class="form-label small fw-semibold mb-1">JID Grup Tambahan Manual (opsional)</label>
        <input type="text" name="nataru_wa_group_jids_manual" class="form-control form-control-sm" placeholder="cth: 120363xxxx@g.us">
      </div>

      <div class="mb-3">
        <label class="form-label small fw-semibold mb-1">Nomor WA Tujuan Tambahan (opsional, pisahkan koma)</label>
        <textarea name="nataru_wa_phones" rows="2" class="form-control form-control-sm" placeholder="cth: 08123456789, 62818296667"><?= e($waConfig['phones_raw'] ?? '') ?></textarea>
      </div>

      <div class="d-grid gap-2">
        <button type="submit" class="btn btn-pmi btn-sm"><i class="fa-solid fa-floppy-disk me-1"></i>Simpan Tujuan Grup WA</button>
        <button type="submit" formaction="<?= e(url('/posko-nataru/send-recap')) ?>" class="btn btn-success btn-sm"><i class="fa-brands fa-whatsapp me-1"></i>Kirim Rekap Lengkap Posko Nataru ke WA Sekarang</button>
      </div>
    </form>
  </div>
</div>

<!-- Tabel Rekap Data Posko Nataru -->
<div class="card-enterprise p-3">
  <h6 class="fw-bold mb-3"><i class="fa-solid fa-table-list text-danger me-2"></i>Rekap Data Posko Natal &amp; Tahun Baru (<?= count($rows) ?> Posko)</h6>
  <?php if (empty($rows)): ?>
    <div class="empty-state py-4">
      <i class="fa-solid fa-tent"></i>
      <div class="small">Belum ada data Posko Nataru. Silakan input melalui form di atas atau bagikan link form publik ke PMI Kab/Kota.</div>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-sm table-hover align-middle mb-0">
        <thead>
          <tr>
            <th>PMI &amp; Nama Posko</th>
            <th>Lokasi</th>
            <th>Tanggal Beroperasi</th>
            <th>Sifat Posko</th>
            <th>Kapasitas SDM</th>
            <th>Sarpras (Ambulan dll)</th>
            <th>PIC</th>
            <th class="text-end">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
          <tr>
            <td>
              <div class="fw-semibold"><?= e($r['nama_posko']) ?></div>
              <div class="text-muted small"><?= e($r['pmi_cabang']) ?></div>
            </td>
            <td class="small"><?= e($r['lokasi']) ?></td>
            <td class="small text-nowrap">
              <div><?= e(format_date_id((string) $r['tanggal_mulai'])) ?></div>
              <div class="text-muted">s/d <?= e(format_date_id((string) $r['tanggal_selesai'])) ?></div>
              <span class="badge bg-light text-dark border"><?= e($r['jam_operasional']) ?></span>
            </td>
            <td class="small">
              <?php if ($r['jenis_posko'] === 'gabung'): ?>
                <span class="badge bg-info text-dark">Gabung</span>
                <?php if (!empty($r['instansi_gabung'])): ?>
                  <div class="text-muted" style="font-size:0.78rem;"><?= e($r['instansi_gabung']) ?></div>
                <?php endif; ?>
              <?php else: ?>
                <span class="badge bg-danger">Mandiri PMI</span>
              <?php endif; ?>
            </td>
            <td class="small">
              <div class="fw-semibold"><?= (int) $r['sdm_total'] ?> Personil</div>
              <?php if (!empty($r['sdm_rincian'])): ?>
                <div class="text-muted" style="font-size:0.78rem;"><?= e($r['sdm_rincian']) ?></div>
              <?php endif; ?>
            </td>
            <td class="small">
              <div>
                <span class="badge bg-success-subtle text-success"><?= (int) $r['sarpras_ambulan'] ?> Ambulan</span>
                <?php if ((int) $r['sarpras_motor'] > 0): ?><span class="badge bg-primary-subtle text-primary"><?= (int) $r['sarpras_motor'] ?> Motor</span><?php endif; ?>
                <?php if ((int) $r['sarpras_tenda'] > 0): ?><span class="badge bg-warning-subtle text-dark"><?= (int) $r['sarpras_tenda'] ?> Tenda</span><?php endif; ?>
              </div>
              <?php if (!empty($r['sarpras_lainnya'])): ?>
                <div class="text-muted" style="font-size:0.78rem;"><?= e($r['sarpras_lainnya']) ?></div>
              <?php endif; ?>
            </td>
            <td class="small text-nowrap">
              <div class="fw-semibold"><?= e($r['pic_nama'] ?: '-') ?></div>
              <div class="text-muted" style="font-size:0.78rem;"><?= e($r['pic_hp'] ?: '') ?></div>
            </td>
            <td class="text-end text-nowrap">
              <form method="POST" action="<?= e(url('/posko-nataru/' . $r['id'] . '/delete')) ?>" class="d-inline" onsubmit="return confirm('Hapus data posko ini?');">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2" title="Hapus"><i class="fa-solid fa-trash"></i></button>
              </form>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
