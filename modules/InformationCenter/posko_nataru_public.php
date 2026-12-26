<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle ?? 'Pendataan Posko Nataru PMI Jawa Tengah') ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
  <style>
    body { background: #f4f6f9; font-family: system-ui, -apple-system, sans-serif; }
    .pmi-header { background: linear-gradient(135deg, #b91c1c, #dc2626); color: #fff; border-radius: 14px 14px 0 0; }
    .form-card { max-width: 760px; margin: 24px auto; border: none; border-radius: 14px; box-shadow: 0 8px 28px rgba(15,23,42,.08); }
  </style>
</head>
<body>
  <div class="container px-3">
    <div class="card form-card">
      <div class="pmi-header p-4">
        <div class="d-flex align-items-center gap-3">
          <div class="bg-white text-danger rounded-circle d-flex align-items-center justify-content-center" style="width:52px;height:52px;flex-shrink:0;">
            <i class="fa-solid fa-tent fa-lg"></i>
          </div>
          <div>
            <h5 class="fw-bold mb-1">Pendataan Posko Natal &amp; Tahun Baru (Nataru)</h5>
            <div class="small opacity-75">Palang Merah Indonesia Provinsi Jawa Tengah</div>
          </div>
        </div>
      </div>

      <div class="card-body p-4">
        <?php if (!empty($submitted)): ?>
          <div class="alert alert-success text-center py-4">
            <i class="fa-solid fa-circle-check fa-3x text-success mb-2"></i>
            <h5 class="fw-bold">Data Posko Berhasil Disimpan!</h5>
            <p class="mb-3">Terima kasih. Data <strong><?= e($poskoName ?: 'Posko Nataru') ?></strong> telah tercatat di database Posko PMI Provinsi Jawa Tengah.</p>
            <a href="<?= e(url('/form/posko-nataru')) ?>" class="btn btn-danger btn-sm"><i class="fa-solid fa-plus me-1"></i>Input Posko Lainnya</a>
          </div>
        <?php else: ?>
          <?php if (($_GET['captcha_err'] ?? '') === '1'): ?>
            <div class="alert alert-danger small"><i class="fa-solid fa-shield-halved me-1"></i><strong>Verifikasi Captcha gagal!</strong> Jawaban hitungan keamanan salah atau kadaluarsa. Silakan ulangi kembali.</div>
          <?php elseif (($_GET['err'] ?? '') === '1'): ?>
            <div class="alert alert-danger small">Nama Posko dan Lokasi wajib diisi.</div>
          <?php endif; ?>
          <form method="POST" action="<?= e(url('/form/posko-nataru')) ?>" enctype="multipart/form-data">
            <?= csrf_field() ?>

            <div class="row g-3 mb-3">
              <div class="col-md-6">
                <label class="form-label fw-semibold small">PMI Kabupaten / Kota *</label>
                <select name="pmi_cabang" class="form-select" required>
                  <?php foreach ($cabangList as $cab): ?>
                    <option value="<?= e($cab) ?>"><?= e($cab) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="col-md-6">
                <label class="form-label fw-semibold small">Nama Posko *</label>
                <input type="text" name="nama_posko" class="form-control" placeholder="cth: Posko Nataru Rest Area KM 429" required>
              </div>
            </div>

            <div class="mb-3">
              <label class="form-label fw-semibold small">Lokasi Lengkap Posko *</label>
              <textarea name="lokasi" rows="2" class="form-control" placeholder="Alamat / nama jalan / rest area / alun-alun / titik posko" required></textarea>
            </div>

            <div class="mb-3">
              <label class="form-label fw-semibold small"><i class="fa-solid fa-location-crosshairs text-danger me-1"></i>Koordinat Lokasi (Latitude, Longitude) / Link Google Maps</label>
              <div class="input-group">
                <input type="text" name="koordinat" id="pubKoordinat" class="form-control" placeholder="cth: -7.030166, 110.455333 atau tempel link Maps">
                <button type="button" class="btn btn-outline-primary" onclick="ambilGpsPub(this)"><i class="fa-solid fa-location-dot me-1"></i>Ambil GPS Saya</button>
              </div>
              <div class="form-text">Klik <strong>Ambil GPS Saya</strong> jika sedang berada di lokasi posko, atau tempel koordinat / link Google Maps agar lokasi bisa diklik langsung.</div>
            </div>

            <div class="row g-3 mb-3">
              <div class="col-md-3">
                <label class="form-label fw-semibold small">Tanggal Mulai *</label>
                <input type="date" name="tanggal_mulai" class="form-control" value="<?= date('Y-m-d') ?>" required>
              </div>
              <div class="col-md-3">
                <label class="form-label fw-semibold small">Tanggal Selesai *</label>
                <input type="date" name="tanggal_selesai" class="form-control" value="<?= date('Y-m-d', strtotime('+7 days')) ?>" required>
              </div>
              <div class="col-md-3">
                <label class="form-label fw-semibold small">Jam Operasional</label>
                <input type="text" name="jam_operasional" class="form-control" value="24 Jam">
              </div>
              <div class="col-md-3">
                <label class="form-label fw-semibold small">Pola Shift *</label>
                <select name="shift_info" class="form-select">
                  <option value="2 Shift (Pagi & Malam)">2 Shift (Pagi &amp; Malam)</option>
                  <option value="3 Shift (Pagi, Siang, Malam)">3 Shift (Pagi, Siang, Malam)</option>
                  <option value="1 Shift (Harian / Penuh)">1 Shift (Harian / Penuh)</option>
                </select>
              </div>
            </div>

            <div class="row g-3 mb-3">
              <div class="col-md-5">
                <label class="form-label fw-semibold small">Sifat Posko *</label>
                <select name="jenis_posko" class="form-select" onchange="document.getElementById('pubInstansiWrap').style.display = this.value === 'gabung' ? 'block' : 'none';">
                  <option value="mandiri">Mandiri (PMI)</option>
                  <option value="gabung">Gabung (Lintas Instansi)</option>
                </select>
              </div>
              <div class="col-md-7" id="pubInstansiWrap" style="display:none;">
                <label class="form-label fw-semibold small">Gabung dengan Instansi Apa Saja?</label>
                <input type="text" name="instansi_gabung" class="form-control" placeholder="cth: Polri, TNI, Dishub, Dinkes, BPBD">
              </div>
            </div>

            <hr class="my-3">
            <h6 class="fw-bold text-danger mb-2"><i class="fa-solid fa-users me-1"></i>Kapasitas SDM &amp; Sarpras</h6>

            <div class="row g-3 mb-3">
              <div class="col-md-4">
                <label class="form-label fw-semibold small">Jumlah Total SDM *</label>
                <input type="number" min="0" name="sdm_total" class="form-control" value="6" required>
              </div>
              <div class="col-md-8">
                <label class="form-label fw-semibold small">Rincian SDM</label>
                <input type="text" name="sdm_rincian" class="form-control" placeholder="cth: 1 Dokter, 2 Perawat, 4 Relawan/KSR, 1 Driver">
              </div>
            </div>

            <div class="row g-3 mb-3">
              <div class="col-4">
                <label class="form-label fw-semibold small">Unit Ambulans</label>
                <input type="number" min="0" name="sarpras_ambulan" class="form-control" value="1">
              </div>
              <div class="col-4">
                <label class="form-label fw-semibold small">Motor Respon</label>
                <input type="number" min="0" name="sarpras_motor" class="form-control" value="0">
              </div>
              <div class="col-4">
                <label class="form-label fw-semibold small">Tenda Posko</label>
                <input type="number" min="0" name="sarpras_tenda" class="form-control" value="1">
              </div>
            </div>

            <div class="mb-3">
              <label class="form-label fw-semibold small">Sarpras Lainnya</label>
              <input type="text" name="sarpras_lainnya" class="form-control" placeholder="cth: Tandu, Tabung Oksigen, Tas Pertolongan Pertama, HT/Radio, Obat-obatan">
            </div>

            <div class="row g-3 mb-3">
              <div class="col-md-6">
                <label class="form-label fw-semibold small">Nama Koordinator / PIC Posko</label>
                <input type="text" name="pic_nama" class="form-control" placeholder="Nama lengkap PIC">
              </div>
              <div class="col-md-6">
                <label class="form-label fw-semibold small">No. HP / WhatsApp PIC</label>
                <input type="text" name="pic_hp" class="form-control" placeholder="cth: 0812xxxxxxxx">
              </div>
            </div>

            <div class="mb-4">
              <label class="form-label fw-semibold small"><i class="fa-solid fa-camera text-danger me-1"></i>Foto Posko Tampak Depan (JPG/PNG/WEBP)</label>
              <input type="file" name="foto_depan" class="form-control" accept="image/jpeg,image/png,image/webp" capture="environment">
              <div class="form-text">Ambil langsung foto posko dari bagian depan menggunakan kamera HP atau pilih dari galeri (maks. 8 MB).</div>
            </div>

            <?= \App\Core\Captcha::renderBlock('nataru_posko') ?>

            <button type="submit" class="btn btn-danger w-100 py-2 fw-bold"><i class="fa-solid fa-paper-plane me-1"></i>Kirim Data Posko Nataru</button>
          </form>
        <?php endif; ?>
        <?php $waPmiPub = \App\Controllers\NataruPoskoController::getPmiWaContact(); ?>
        <div class="text-center mt-3 pt-3 border-top small">
          Butuh bantuan atau ingin chat langsung dengan Posko PMI Provinsi Jawa Tengah?<br>
          <a href="<?= e($waPmiPub['wa_nataru_link']) ?>" target="_blank" rel="noopener" class="btn btn-outline-success btn-sm mt-2">
            <i class="fa-brands fa-whatsapp me-1"></i>Chat WhatsApp PMI Jateng (<?= e($waPmiPub['display']) ?>)
          </a>
        </div>
      </div>
    </div>
  </div>
  <script>
  function ambilGpsPub(btn) {
    if (!navigator.geolocation) {
      alert('Browser tidak mendukung GPS. Silakan tempel koordinat atau link Google Maps.');
      return;
    }
    var oldHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i>Mencari...';
    navigator.geolocation.getCurrentPosition(function (pos) {
      document.getElementById('pubKoordinat').value = pos.coords.latitude.toFixed(6) + ', ' + pos.coords.longitude.toFixed(6);
      btn.disabled = false;
      btn.innerHTML = oldHtml;
    }, function () {
      alert('Gagal mengambil GPS. Pastikan izin lokasi browser aktif atau ketik koordinat manual.');
      btn.disabled = false;
      btn.innerHTML = oldHtml;
    }, { enableHighAccuracy: true, timeout: 10000 });
  }
  </script>
</body>
</html>
