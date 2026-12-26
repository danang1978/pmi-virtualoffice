<?php
$orgName = $appSettings['organization_name'] ?? 'PMI Provinsi Jawa Tengah';
$logoPath = $appSettings['official_logo_path'] ?? '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle ?? 'Formulir Permintaan Mobil Jenazah') ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
  <style>
    body { background: #f4f6f9; font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; }
    .mj-card { max-width: 680px; margin: 24px auto; border: none; border-radius: 14px; box-shadow: 0 8px 28px rgba(15,23,42,.08); overflow: hidden; }
    .mj-header { background: linear-gradient(135deg, #c8102e 0%, #991b1b 100%); color: #fff; padding: 22px 24px; }
    .section-badge { font-size: 0.78rem; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; color: #c8102e; border-bottom: 2px solid #fee2e2; padding-bottom: 6px; margin-bottom: 14px; }
    .btn-pmi { background: #c8102e; color: #fff; border: none; }
    .btn-pmi:hover { background: #a50d26; color: #fff; }
  </style>
</head>
<body>
<div class="container px-3 pb-5">
  <div class="card mj-card">
    <div class="mj-header d-flex align-items-center gap-3">
      <?php if ($logoPath !== '' && is_file(BASE_PATH . '/public/' . ltrim($logoPath, '/'))): ?>
        <img src="<?= e(url('/' . ltrim($logoPath, '/'))) ?>" alt="Logo PMI" style="height:46px;background:#fff;padding:4px;border-radius:8px;">
      <?php else: ?>
        <div class="d-flex align-items-center justify-content-center bg-white text-danger rounded-3" style="width:46px;height:46px;font-size:1.4rem;flex-shrink:0;">
          <i class="fa-solid fa-truck-medical"></i>
        </div>
      <?php endif; ?>
      <div>
        <h5 class="fw-bold mb-0">🚑 Formulir Permintaan Mobil Jenazah</h5>
        <div class="small opacity-75"><?= e($orgName) ?></div>
      </div>
    </div>

    <div class="card-body p-4">
      <?php if (!empty($submitted)): ?>
        <div class="alert alert-success border-0 shadow-sm">
          <h6 class="fw-bold mb-1"><i class="fa-solid fa-circle-check me-2"></i>Permintaan Berhasil Dikirim!</h6>
          <div class="small">
            Kode Permintaan: <strong class="fs-6"><?= e($submitted['request_code']) ?></strong><br>
            <?php if (!empty($submitted['wa_group_sent'])): ?>
              Data Anda telah <strong>otomatis diteruskan ke Grup WhatsApp Layanan Mobil Jenazah</strong> untuk segera ditindaklanjuti oleh petugas.
            <?php else: ?>
              Data Anda telah tersimpan di sistem Posko PMI. Petugas akan segera menghubungi Anda.
            <?php endif; ?>
          </div>
        </div>

        <label class="form-label small fw-semibold text-muted">Ringkasan Data yang Dikirim:</label>
        <pre id="mjSummaryText" class="bg-light border rounded p-3 small mb-3" style="white-space:pre-wrap;font-family:inherit;"><?= e($formattedMessage) ?></pre>

        <div class="d-flex flex-wrap gap-2">
          <button type="button" class="btn btn-outline-secondary btn-sm" onclick="navigator.clipboard.writeText(document.getElementById('mjSummaryText').textContent); this.innerHTML='<i class=\'fa-solid fa-check me-1\'></i>Tersalin';">
            <i class="fa-regular fa-copy me-1"></i>Salin Ringkasan
          </button>
          <a href="<?= e(url('/layanan/mobil-jenazah')) ?>" class="btn btn-pmi btn-sm">Buat Permintaan Baru</a>
        </div>
      <?php else: ?>
        <?php if (!empty($errorMsg)): ?>
          <div class="alert alert-danger small"><?= e($errorMsg) ?></div>
        <?php endif; ?>

        <p class="small text-muted mb-4">Silakan lengkapi formulir berikut dengan benar. Setelah dikirim, data akan langsung diteruskan secara otomatis ke <strong>Grup WhatsApp Layanan Mobil Jenazah <?= e($orgName) ?></strong>.</p>

        <form method="POST" action="<?= e(url('/layanan/mobil-jenazah')) ?>" enctype="multipart/form-data">
          <?= csrf_field() ?>

          <div class="section-badge"><i class="fa-solid fa-user me-1"></i>1. Data Pemohon</div>
          <div class="row g-3 mb-4">
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Nama Pemohon *</label>
              <input type="text" name="applicant_name" class="form-control" value="<?= e($old['applicant_name'] ?? '') ?>" placeholder="cth: Nurul Yahya" required>
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">No. Telepon / WhatsApp *</label>
              <input type="tel" name="applicant_phone" class="form-control" value="<?= e($old['applicant_phone'] ?? '') ?>" placeholder="cth: 081226225696" required>
            </div>
            <div class="col-md-7">
              <label class="form-label small fw-semibold">Alamat Pemohon *</label>
              <input type="text" name="applicant_address" class="form-control" value="<?= e($old['applicant_address'] ?? '') ?>" placeholder="cth: Klipang, Semarang" required>
            </div>
            <div class="col-md-5">
              <label class="form-label small fw-semibold">Hubungan dengan Jenazah *</label>
              <?php $curRel = $old['applicant_relation'] ?? ''; ?>
              <select name="applicant_relation" class="form-select" required>
                <option value="">-- Pilih Hubungan --</option>
                <?php foreach (['Keluarga', 'Suami / Istri', 'Anak', 'Orang Tua', 'Saudara Kandung', 'Kerabat', 'Tetangga', 'Petugas Rumah Sakit', 'Lainnya'] as $relOpt): ?>
                  <option value="<?= e($relOpt) ?>" <?= $curRel === $relOpt ? 'selected' : '' ?>><?= e($relOpt) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-12">
              <label class="form-label small fw-semibold"><i class="fa-regular fa-id-card text-danger me-1"></i>Upload Foto KTP Pemohon *</label>
              <input type="file" name="applicant_ktp" class="form-control" accept="image/jpeg,image/png,image/webp,application/pdf" required>
              <div class="form-text small">Unggah foto KTP asli pemohon (JPG/PNG/PDF, maks. 5 MB) untuk verifikasi petugas posko.</div>
            </div>
          </div>

          <div class="section-badge"><i class="fa-solid fa-truck-medical me-1"></i>2. Data Jenazah &amp; Pengantaran</div>
          <div class="row g-3 mb-4">
            <div class="col-12">
              <label class="form-label small fw-semibold">Nama Jenazah *</label>
              <input type="text" name="deceased_name" class="form-control" value="<?= e($old['deceased_name'] ?? '') ?>" placeholder="cth: Asrofah" required>
            </div>
            <div class="col-12">
              <label class="form-label small fw-semibold">Alamat Jenazah *</label>
              <textarea name="deceased_address" rows="2" class="form-control" placeholder="cth: Ploso, RT 1 RW 3, Jati, Kudus" required><?= e($old['deceased_address'] ?? '') ?></textarea>
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Lokasi Penjemputan *</label>
              <input type="text" name="pickup_location" class="form-control" value="<?= e($old['pickup_location'] ?? '') ?>" placeholder="cth: RS Primaya" required>
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Tujuan Pengantaran *</label>
              <input type="text" name="destination_location" class="form-control" value="<?= e($old['destination_location'] ?? '') ?>" placeholder="cth: Kudus" required>
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Tanggal Pengantaran *</label>
              <input type="date" name="delivery_date" class="form-control" value="<?= e($old['delivery_date'] ?? date('Y-m-d')) ?>" required>
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Jam Pengantaran <span class="text-muted fw-normal">(opsional)</span></label>
              <input type="time" name="delivery_time" class="form-control" value="<?= e($old['delivery_time'] ?? '') ?>">
            </div>
          </div>

          <div class="section-badge"><i class="fa-solid fa-calculator me-1"></i>3. Wilayah Layanan &amp; Estimasi Biaya</div>
          <?php $curArea = ($old['service_area'] ?? 'dalam_kota') === 'luar_kota' ? 'luar_kota' : 'dalam_kota'; ?>
          <div class="row g-3 mb-4">
            <div class="col-12">
              <div class="row g-2">
                <div class="col-6">
                  <label class="border rounded p-3 d-block h-100 bg-light" style="cursor:pointer;">
                    <input class="form-check-input me-2" type="radio" name="service_area" value="dalam_kota" id="areaDalamKota" <?= $curArea === 'dalam_kota' ? 'checked' : '' ?>>
                    <strong class="text-success">Dalam Kota</strong>
                    <div class="small text-muted mt-1">Layanan bersifat <strong>GRATIS (Rp 0)</strong></div>
                  </label>
                </div>
                <div class="col-6">
                  <label class="border rounded p-3 d-block h-100 bg-light" style="cursor:pointer;">
                    <input class="form-check-input me-2" type="radio" name="service_area" value="luar_kota" id="areaLuarKota" <?= $curArea === 'luar_kota' ? 'checked' : '' ?>>
                    <strong class="text-danger">Luar Kota</strong>
                    <div class="small text-muted mt-1">Berbayar: Rp 50.000 + Rp 7.500/km + tol/kapal</div>
                  </label>
                </div>
              </div>
            </div>

            <div class="col-12 <?= $curArea === 'luar_kota' ? 'd-none' : '' ?>" id="boxDalamKota">
              <div class="alert alert-success py-2 px-3 small mb-0">
                <i class="fa-solid fa-circle-check me-1"></i><strong>Layanan Dalam Kota: GRATIS (Rp 0)</strong> — tidak dikenakan biaya pengantaran.
              </div>
            </div>

            <div class="col-12 <?= $curArea === 'luar_kota' ? '' : 'd-none' ?>" id="boxLuarKota">
              <div class="border rounded p-3 bg-light">
                <div class="row g-2 mb-2">
                  <div class="col-md-6">
                    <label class="form-label small fw-semibold mb-1">Tarif Dasar Luar Kota</label>
                    <input type="text" class="form-control form-control-sm" value="Rp 50.000" readonly>
                  </div>
                  <div class="col-md-6">
                    <label class="form-label small fw-semibold mb-1">Estimasi Jarak Tempuh (km) *</label>
                    <div class="input-group input-group-sm">
                      <input type="number" step="0.5" min="0" name="distance_km" id="mjDistanceKm" class="form-control" value="<?= e((string) ($old['distance_km'] ?? '0')) ?>" placeholder="cth: 60">
                      <span class="input-group-text">km × Rp 7.500</span>
                    </div>
                  </div>
                </div>

                <div class="row g-2 mb-2">
                  <div class="col-md-6">
                    <label class="form-check small fw-semibold mb-1">
                      <input class="form-check-input" type="checkbox" name="use_toll" value="1" id="mjUseToll" <?= !empty($old['use_toll']) ? 'checked' : '' ?>>
                      Melewati Jalan Tol?
                    </label>
                    <div class="input-group input-group-sm <?= !empty($old['use_toll']) ? '' : 'd-none' ?>" id="mjTollWrap">
                      <span class="input-group-text">Rp</span>
                      <input type="number" min="0" step="1000" name="toll_fee" id="mjTollFee" class="form-control" value="<?= e((string) ($old['toll_fee'] ?? '0')) ?>" placeholder="Estimasi biaya tol">
                    </div>
                  </div>
                  <div class="col-md-6">
                    <label class="form-check small fw-semibold mb-1">
                      <input class="form-check-input" type="checkbox" name="use_ferry" value="1" id="mjUseFerry" <?= !empty($old['use_ferry']) ? 'checked' : '' ?>>
                      Naik Kapal Penyeberangan / Biaya Lainnya?
                    </label>
                    <div class="input-group input-group-sm <?= !empty($old['use_ferry']) ? '' : 'd-none' ?>" id="mjFerryWrap">
                      <span class="input-group-text">Rp</span>
                      <input type="number" min="0" step="1000" name="ferry_other_fee" id="mjFerryFee" class="form-control" value="<?= e((string) ($old['ferry_other_fee'] ?? '0')) ?>" placeholder="Biaya kapal / lainnya">
                    </div>
                  </div>
                </div>

                <div class="border-top pt-2 mt-2 d-flex justify-content-between align-items-center">
                  <span class="small fw-semibold">Estimasi Total Biaya:</span>
                  <span class="fs-5 fw-bold text-danger" id="mjTotalDisplay">Rp 50.000</span>
                </div>
                <div class="text-muted mt-1" style="font-size:0.72rem;">
                  * Rincian: Tarif Dasar Rp 50.000 + (<span id="mjKmCalc">0 km × Rp 7.500 = Rp 0</span>) + Tol + Kapal/Lainnya. Biaya aktual tol &amp; penyeberangan mengikuti bukti di lapangan.
                </div>
              </div>
            </div>

            <div class="col-12">
              <label class="form-label small fw-semibold">Catatan Tambahan <span class="text-muted fw-normal">(opsional)</span></label>
              <input type="text" name="notes" class="form-control" value="<?= e($old['notes'] ?? '') ?>" placeholder="cth: butuh peti jenazah / patokan rumah / info tambahan">
            </div>
          </div>

          <?= \App\Core\Captcha::renderBlock('mj_public') ?>

          <button type="submit" class="btn btn-pmi w-100 py-2 fw-bold">
            <i class="fa-brands fa-whatsapp me-2"></i>Kirim Permintaan Mobil Jenazah
          </button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</div>
<script>
(function () {
  const fmtRp = (n) => 'Rp ' + Math.round(n).toLocaleString('id-ID');
  const rDalam = document.getElementById('areaDalamKota');
  const rLuar = document.getElementById('areaLuarKota');
  const boxDalam = document.getElementById('boxDalamKota');
  const boxLuar = document.getElementById('boxLuarKota');
  const kmEl = document.getElementById('mjDistanceKm');
  const useToll = document.getElementById('mjUseToll');
  const tollWrap = document.getElementById('mjTollWrap');
  const tollEl = document.getElementById('mjTollFee');
  const useFerry = document.getElementById('mjUseFerry');
  const ferryWrap = document.getElementById('mjFerryWrap');
  const ferryEl = document.getElementById('mjFerryFee');
  const totalDisp = document.getElementById('mjTotalDisplay');
  const kmCalc = document.getElementById('mjKmCalc');

  if (!rDalam || !rLuar) return;

  function recalc() {
    const isLuar = rLuar.checked;
    boxDalam.classList.toggle('d-none', isLuar);
    boxLuar.classList.toggle('d-none', !isLuar);
    tollWrap.classList.toggle('d-none', !useToll.checked);
    ferryWrap.classList.toggle('d-none', !useFerry.checked);
    if (!isLuar) return;

    const km = Math.max(0, parseFloat(kmEl.value || '0') || 0);
    const distFee = Math.round(km * 7500);
    const toll = useToll.checked ? Math.max(0, parseInt(tollEl.value || '0', 10) || 0) : 0;
    const ferry = useFerry.checked ? Math.max(0, parseInt(ferryEl.value || '0', 10) || 0) : 0;
    const total = 50000 + distFee + toll + ferry;

    kmCalc.textContent = km + ' km × Rp 7.500 = ' + fmtRp(distFee);
    totalDisp.textContent = fmtRp(total);
  }

  [rDalam, rLuar, kmEl, useToll, tollEl, useFerry, ferryEl].forEach(el => {
    if (el) {
      el.addEventListener('change', recalc);
      el.addEventListener('input', recalc);
    }
  });
  recalc();
})();
</script>
</body>
</html>
