<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle ?? 'Update Layanan Harian Posko Nataru — PMI Jawa Tengah') ?></title>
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
            <i class="fa-solid fa-kit-medical fa-lg"></i>
          </div>
          <div>
            <h5 class="fw-bold mb-1">Update Layanan Harian &amp; Foto Kegiatan Posko Nataru</h5>
            <div class="small opacity-75">Palang Merah Indonesia Provinsi Jawa Tengah</div>
          </div>
        </div>
      </div>

      <div class="card-body p-4">
        <?php if (!empty($submitted)): ?>
          <div class="alert alert-success text-center py-4">
            <i class="fa-solid fa-circle-check fa-3x text-success mb-2"></i>
            <h5 class="fw-bold">Update Layanan Harian Berhasil Dikirim!</h5>
            <p class="mb-3">Terima kasih. Laporan harian &amp; foto dokumentasi <strong><?= e($poskoName ?: 'Posko Nataru') ?></strong> telah tersimpan di database PMI Provinsi Jawa Tengah.</p>
            <a href="<?= e(url('/form/posko-nataru/update')) ?>" class="btn btn-danger btn-sm"><i class="fa-solid fa-plus me-1"></i>Kirim Update Lainnya</a>
          </div>
        <?php elseif (empty($poskoList)): ?>
          <div class="alert alert-warning text-center py-4">
            <i class="fa-solid fa-triangle-exclamation fa-2x mb-2"></i>
            <div class="fw-bold mb-1">Belum Ada Posko Nataru yang Terdaftar</div>
            <p class="small mb-3">Silakan daftarkan data posko terlebih dahulu sebelum mengisi update layanan harian.</p>
            <a href="<?= e(url('/form/posko-nataru')) ?>" class="btn btn-danger btn-sm"><i class="fa-solid fa-tent me-1"></i>Daftarkan Posko Sekarang</a>
          </div>
        <?php else: ?>
          <?php $old = is_array($old ?? null) ? $old : []; ?>
          <?php if (!empty($flashError)): ?>
            <div class="alert alert-danger small"><i class="fa-solid fa-circle-exclamation me-1"></i><?= e((string) $flashError) ?></div>
          <?php endif; ?>
          <?php if (($_GET['captcha_err'] ?? '') === '1'): ?>
            <div class="alert alert-danger small"><i class="fa-solid fa-shield-halved me-1"></i><strong>Verifikasi Captcha gagal!</strong> Jawaban hitungan keamanan salah atau kadaluarsa. Silakan ulangi kembali.</div>
          <?php elseif (!empty($_GET['err'])): ?>
            <div class="alert alert-danger small"><?= e((string) $_GET['err']) ?></div>
          <?php endif; ?>
          <form method="POST" action="<?= e(url('/form/posko-nataru/update')) ?>" enctype="multipart/form-data" id="formPoskoUpdate">
            <?= csrf_field() ?>

            <div class="mb-3">
              <label class="form-label fw-semibold small">Pilih Posko Nataru (PMI Kab/Kota) *</label>
              <?php $curPoskoId = isset($old['posko_id']) ? (int) $old['posko_id'] : (int) $selectedPoskoId; ?>
              <select name="posko_id" class="form-select" required>
                <option value="">-- Pilih Posko Anda --</option>
                <?php foreach ($poskoList as $p): ?>
                  <option value="<?= (int) $p['id'] ?>" <?= ($curPoskoId === (int) $p['id']) ? 'selected' : '' ?>>
                    <?= e($p['pmi_cabang']) ?> — <?= e($p['nama_posko']) ?> (<?= e(mb_strimwidth((string) $p['lokasi'], 0, 45, '...')) ?>)
                  </option>
                <?php endforeach; ?>
              </select>
              <div class="form-text">Posko belum ada di daftar? <a href="<?= e(url('/form/posko-nataru')) ?>">Daftarkan posko baru di sini</a>.</div>
            </div>

            <div class="row g-3 mb-3">
              <div class="col-md-4">
                <label class="form-label fw-semibold small">Tanggal Laporan *</label>
                <input type="date" name="report_date" class="form-control" value="<?= e((string) ($old['report_date'] ?? date('Y-m-d'))) ?>" required>
              </div>
              <div class="col-md-4">
                <label class="form-label fw-semibold small">Shift / Periode</label>
                <?php $oldShiftLbl = (string) ($old['shift_label'] ?? 'Harian (24 Jam)'); ?>
                <select name="shift_label" class="form-select">
                  <option value="Harian (24 Jam)" <?= $oldShiftLbl === 'Harian (24 Jam)' ? 'selected' : '' ?>>Harian (24 Jam)</option>
                  <option value="Pagi (08:00-14:00)" <?= $oldShiftLbl === 'Pagi (08:00-14:00)' ? 'selected' : '' ?>>Pagi (08:00–14:00)</option>
                  <option value="Siang/Sore (14:00-20:00)" <?= $oldShiftLbl === 'Siang/Sore (14:00-20:00)' ? 'selected' : '' ?>>Siang/Sore (14:00–20:00)</option>
                  <option value="Malam (20:00-08:00)" <?= $oldShiftLbl === 'Malam (20:00-08:00)' ? 'selected' : '' ?>>Malam (20:00–08:00)</option>
                </select>
              </div>
              <div class="col-md-4">
                <label class="form-label fw-semibold small">Nama Petugas Pelapor *</label>
                <input type="text" name="petugas_nama" class="form-control" value="<?= e((string) ($old['petugas_nama'] ?? '')) ?>" placeholder="Nama pelapor" required>
              </div>
            </div>

            <div class="mb-3">
              <label class="form-label fw-semibold small">No. HP / WhatsApp Pelapor</label>
              <input type="text" name="petugas_hp" class="form-control" value="<?= e((string) ($old['petugas_hp'] ?? '')) ?>" placeholder="cth: 0812xxxxxxxx">
            </div>

            <hr class="my-3">
            <h6 class="fw-bold text-danger mb-2"><i class="fa-solid fa-heart-pulse me-1"></i>Jumlah Layanan Harian (Penerima Manfaat)</h6>

            <div class="row g-2 mb-3">
              <div class="col-6 col-md-4">
                <label class="form-label small fw-semibold mb-1">Pertolongan Pertama (PP)</label>
                <input type="number" min="0" name="layanan_pp" class="form-control" value="<?= e((string) ($old['layanan_pp'] ?? '0')) ?>">
              </div>
              <div class="col-6 col-md-4">
                <label class="form-label small fw-semibold mb-1">Rujukan / Evakuasi Ambulans</label>
                <input type="number" min="0" name="layanan_rujukan" class="form-control" value="<?= e((string) ($old['layanan_rujukan'] ?? '0')) ?>">
              </div>
              <div class="col-6 col-md-4">
                <label class="form-label small fw-semibold mb-1">Cek Tensi / Kesehatan</label>
                <input type="number" min="0" name="layanan_tensi" class="form-control" value="<?= e((string) ($old['layanan_tensi'] ?? '0')) ?>">
              </div>
              <div class="col-6 col-md-6">
                <label class="form-label small fw-semibold mb-1">Pemudik Istirahat / Singgah</label>
                <input type="number" min="0" name="layanan_istirahat" class="form-control" value="<?= e((string) ($old['layanan_istirahat'] ?? '0')) ?>">
              </div>
              <div class="col-12 col-md-6">
                <label class="form-label small fw-semibold mb-1">Layanan Lainnya</label>
                <input type="number" min="0" name="layanan_lainnya" class="form-control" value="<?= e((string) ($old['layanan_lainnya'] ?? '0')) ?>">
              </div>
            </div>

            <div class="mb-3">
              <label class="form-label fw-semibold small">Ringkasan Kegiatan &amp; Kejadian Menonjol Hari Ini *</label>
              <textarea name="ringkasan_kegiatan" rows="3" class="form-control" placeholder="Tuliskan situasi arus lalu lintas, pelayanan yang diberikan, atau kejadian menonjol..." required><?= e((string) ($old['ringkasan_kegiatan'] ?? '')) ?></textarea>
            </div>

            <div class="mb-3">
              <label class="form-label fw-semibold small">Kendala / Kebutuhan Mendesak (opsional)</label>
              <input type="text" name="kendala" class="form-control" value="<?= e((string) ($old['kendala'] ?? '')) ?>" placeholder="Kosongkan jika aman / terkendali">
            </div>

            <div class="mb-4">
              <label class="form-label fw-semibold small"><i class="fa-solid fa-camera text-danger me-1"></i>Upload Foto-Foto Kegiatan Posko (Maks. 6 foto, JPG/PNG/WEBP)</label>
              <input type="file" name="photos[]" id="pubUpdatePhotos" class="form-control" accept="image/*" multiple>
              <div id="pubUpdatePhotosInfo" class="small text-muted mt-1"></div>
              <div class="form-text">Bisa langsung pilih beberapa foto kegiatan sekaligus. Foto dikompres otomatis agar cepat dikirim.</div>
            </div>

            <?= \App\Core\Captcha::renderBlock('nataru_update') ?>

            <button type="submit" id="btnSubmitUpdate" class="btn btn-danger w-100 py-2 fw-bold"><i class="fa-solid fa-paper-plane me-1"></i>Kirim Update Layanan Harian</button>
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
  (function () {
    var input = document.getElementById('pubUpdatePhotos');
    var info = document.getElementById('pubUpdatePhotosInfo');
    var form = document.getElementById('formPoskoUpdate');
    var submitBtn = document.getElementById('btnSubmitUpdate');
    var isCompressing = false;

    function fmtSize(bytes) {
      if (bytes >= 1048576) return (bytes / 1048576).toFixed(1) + ' MB';
      return Math.max(1, Math.round(bytes / 1024)) + ' KB';
    }

    function compressImage(file, maxDim, quality) {
      return new Promise(function (resolve) {
        if (!file || !file.type || !file.type.startsWith('image/')) {
          resolve(file);
          return;
        }
        var reader = new FileReader();
        reader.onload = function (ev) {
          var img = new Image();
          img.onload = function () {
            var w = img.width;
            var h = img.height;
            if (w > maxDim || h > maxDim) {
              if (w >= h) {
                h = Math.round((h * maxDim) / w);
                w = maxDim;
              } else {
                w = Math.round((w * maxDim) / h);
                h = maxDim;
              }
            }
            var canvas = document.createElement('canvas');
            canvas.width = w;
            canvas.height = h;
            var ctx = canvas.getContext('2d');
            if (!ctx) {
              resolve(file);
              return;
            }
            ctx.drawImage(img, 0, 0, w, h);
            if (!canvas.toBlob) {
              resolve(file);
              return;
            }
            canvas.toBlob(function (blob) {
              if (!blob) {
                resolve(file);
                return;
              }
              var baseName = (file.name || 'foto_kegiatan').replace(/\.[^.]+$/, '');
              try {
                var compressed = new File([blob], baseName + '.jpg', { type: 'image/jpeg', lastModified: Date.now() });
                resolve(compressed.size < file.size ? compressed : file);
              } catch (e) {
                resolve(file);
              }
            }, 'image/jpeg', quality);
          };
          img.onerror = function () { resolve(file); };
          img.src = ev.target.result;
        };
        reader.onerror = function () { resolve(file); };
        reader.readAsDataURL(file);
      });
    }

    if (input) {
      input.addEventListener('change', async function () {
        if (!input.files || input.files.length === 0) {
          if (info) info.textContent = '';
          return;
        }
        var files = Array.prototype.slice.call(input.files, 0, 6);
        var origTotal = 0;
        files.forEach(function (f) { origTotal += f.size; });

        isCompressing = true;
        if (submitBtn) submitBtn.disabled = true;
        if (info) info.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i>Mengompres ' + files.length + ' foto agar ringan saat dikirim...';
        try {
          var newFiles = [];
          var newTotal = 0;
          var anyChanged = false;
          for (var i = 0; i < files.length; i++) {
            var res = await compressImage(files[i], 1280, 0.78);
            newFiles.push(res);
            newTotal += res.size;
            if (res !== files[i]) anyChanged = true;
          }
          if (typeof DataTransfer !== 'undefined' && (anyChanged || input.files.length > 6)) {
            var dt = new DataTransfer();
            newFiles.forEach(function (nf) { dt.items.add(nf); });
            input.files = dt.files;
          }
          if (info) {
            if (newTotal < origTotal) {
              info.innerHTML = '<span class="text-success"><i class="fa-solid fa-circle-check me-1"></i>' + newFiles.length + ' foto dikompres otomatis: ' + fmtSize(origTotal) + ' → ' + fmtSize(newTotal) + ' (siap kirim cepat)</span>';
            } else {
              info.innerHTML = '<span class="text-success"><i class="fa-solid fa-circle-check me-1"></i>' + newFiles.length + ' foto siap dikirim (' + fmtSize(newTotal) + ')</span>';
            }
          }
        } catch (e) {
          if (info) info.textContent = files.length + ' foto siap dikirim (' + fmtSize(origTotal) + ')';
        } finally {
          isCompressing = false;
          if (submitBtn) submitBtn.disabled = false;
        }
      });
    }

    if (form) {
      form.addEventListener('submit', function (ev) {
        if (isCompressing) {
          ev.preventDefault();
          alert('Tunggu sebentar, foto masih dikompres otomatis...');
          return;
        }
        if (submitBtn) {
          submitBtn.disabled = true;
          submitBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i>Mengirim data...';
        }
      });
    }
  })();
  </script>
</body>
</html>
