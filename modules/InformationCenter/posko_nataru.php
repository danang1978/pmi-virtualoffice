<?php
  $baseAppUrl = rtrim((string) \App\Core\Env::get('APP_URL', url('/')), '/');
  $publicUrl = $baseAppUrl . '/form/posko-nataru';
  $publicUpdateUrl = $baseAppUrl . '/form/posko-nataru/update';
  $publicInfoUrl = $baseAppUrl . '/infografis/posko-nataru';
  $waPmi = \App\Controllers\NataruPoskoController::getPmiWaContact();
  $shareWaText = "🎄 *PENDATAAN & UPDATE POSKO NATARU — PMI JAWA TENGAH*\n\n"
    . "1️⃣ *Input Data Posko Baru:*\n{$publicUrl}\n\n"
    . "2️⃣ *Update Layanan Harian + Foto Kegiatan:*\n{$publicUpdateUrl}\n\n"
    . "3️⃣ *Infografis Interaktif & Peta Posko:*\n{$publicInfoUrl}\n\n"
    . "💬 *Chat Langsung WA PMI Jateng (ketik: posko nataru):*\n{$waPmi['wa_nataru_link']} ({$waPmi['display']})";
?>

<style>
  .nat-nav-pills .nav-link {
    font-weight: 600; border-radius: 10px; padding: .55rem 1rem;
    color: var(--text-muted, #475569); border: 1px solid transparent;
  }
  .nat-nav-pills .nav-link.active { background: #D71920; color: #fff; }
  .nat-nav-pills .nav-link:not(.active):hover { background: rgba(215,25,32,.06); color: #D71920; }
  .nat-photo-thumb {
    width: 72px; height: 72px; object-fit: cover; border-radius: 8px;
    border: 1px solid #cbd5e1; transition: transform .15s ease;
  }
  .nat-photo-thumb:hover { transform: scale(1.06); }
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <div>
    <h4 class="fw-bold mb-1"><i class="fa-solid fa-tent text-danger me-2"></i>Pendataan &amp; Update Layanan Posko Nataru</h4>
    <p class="text-muted small mb-0">Pendataan posko se-Jawa Tengah, update layanan harian beserta foto kegiatan, dan kirim rekap ke Grup WhatsApp</p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a href="<?= e(url('/posko-nataru/infografis')) ?>" target="_blank" rel="noopener" class="btn btn-pmi btn-sm"><i class="fa-solid fa-chart-pie me-1"></i>Infografis &amp; Export PDF</a>
    <a href="<?= e(url('/form/posko-nataru')) ?>" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-tent me-1"></i>Form Posko</a>
    <a href="<?= e(url('/form/posko-nataru/update')) ?>" target="_blank" rel="noopener" class="btn btn-outline-danger btn-sm"><i class="fa-solid fa-camera me-1"></i>Form Update Harian</a>
    <a href="<?= e(url('/posko-nataru/export')) ?>" class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-file-csv me-1"></i>Export CSV</a>
    <form method="POST" action="<?= e(url('/posko-nataru/send-recap')) ?>" class="d-inline">
      <?= csrf_field() ?>
      <button type="submit" class="btn btn-success btn-sm"><i class="fa-brands fa-whatsapp me-1"></i>Kirim Rekap Posko</button>
    </form>
  </div>
</div>

<!-- Link Form Publik Siap Bagikan ke PMI Kab/Kota -->
<div class="card-enterprise p-2 px-3 mb-3 bg-body-tertiary">
  <div class="row g-2 align-items-center small">
    <div class="col-lg-4 d-flex flex-wrap align-items-center justify-content-between gap-1">
      <div>
        <i class="fa-solid fa-link text-primary me-1"></i><strong>Form Posko:</strong>
        <code id="nataruPublicLink"><?= e($publicUrl) ?></code>
      </div>
      <button type="button" class="btn btn-outline-dark btn-sm py-0 px-2" onclick="navigator.clipboard.writeText(document.getElementById('nataruPublicLink').textContent.trim()); this.textContent='Tersalin!'; setTimeout(()=>this.textContent='Salin', 1800);">Salin</button>
    </div>
    <div class="col-lg-4 d-flex flex-wrap align-items-center justify-content-between gap-1">
      <div>
        <i class="fa-solid fa-camera text-danger me-1"></i><strong>Update Harian:</strong>
        <code id="nataruUpdateLink"><?= e($publicUpdateUrl) ?></code>
      </div>
      <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2" onclick="navigator.clipboard.writeText(document.getElementById('nataruUpdateLink').textContent.trim()); this.textContent='Tersalin!'; setTimeout(()=>this.textContent='Salin', 1800);">Salin</button>
    </div>
    <div class="col-lg-4 d-flex flex-wrap align-items-center justify-content-between gap-1">
      <div>
        <i class="fa-brands fa-whatsapp text-success me-1"></i><strong>WA PMI Jateng:</strong>
        <a href="<?= e($waPmi['wa_nataru_link']) ?>" target="_blank" rel="noopener" class="fw-semibold text-success text-decoration-none"><?= e($waPmi['display']) ?></a>
      </div>
      <button type="button" class="btn btn-success btn-sm py-0 px-2" onclick="navigator.clipboard.writeText(<?= e(json_encode($shareWaText)) ?>); this.textContent='Teks Share Tersalin!'; setTimeout(()=>this.textContent='Salin Share WA', 2000);">Salin Share WA</button>
    </div>
  </div>
</div>

<!-- KPI Summary -->
<div class="row g-3 mb-3">
  <div class="col-6 col-md-3">
    <div class="card-enterprise p-3">
      <div class="kpi-label">Total Posko Terdata</div>
      <div class="kpi-value text-danger"><?= (int) $stats['total_posko'] ?></div>
      <div class="text-muted" style="font-size:0.74rem;">Mandiri: <strong><?= (int) $stats['mandiri'] ?></strong> | Gabung: <strong><?= (int) $stats['gabung'] ?></strong></div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card-enterprise p-3">
      <div class="kpi-label">Total SDM &amp; Ambulans</div>
      <div class="kpi-value text-primary"><?= (int) $stats['total_sdm'] ?> <span class="fs-6 text-muted fw-normal">SDM</span> &bull; <?= (int) $stats['total_ambulan'] ?> <span class="fs-6 text-muted fw-normal">Amb</span></div>
      <div class="text-muted" style="font-size:0.74rem;">Motor: <strong><?= (int) $stats['total_motor'] ?></strong> | Tenda: <strong><?= (int) $stats['total_tenda'] ?></strong></div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card-enterprise p-3">
      <div class="kpi-label">Penerima Manfaat</div>
      <div class="kpi-value text-success"><?= (int) ($updateStats['total_beneficiaries'] ?? 0) ?></div>
      <div class="text-muted" style="font-size:0.74rem;">Hari ini: <strong><?= (int) ($updateStats['today_beneficiaries'] ?? 0) ?></strong> (<?= (int) ($updateStats['today_updates'] ?? 0) ?> laporan)</div>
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

<!-- Navigasi Tab -->
<div class="card-enterprise p-2 mb-3">
  <ul class="nav nav-pills nat-nav-pills gap-1 flex-wrap" id="nataruTabs" role="tablist">
    <li class="nav-item" role="presentation">
      <button class="nav-link active" id="tab-posko-btn" data-bs-toggle="pill" data-bs-target="#tab-posko" type="button" role="tab">
        <i class="fa-solid fa-tent me-1"></i>Data Posko &amp; Pengaturan WA
        <span class="badge bg-light text-dark ms-1"><?= count($rows) ?> Posko</span>
      </button>
    </li>
    <li class="nav-item" role="presentation">
      <button class="nav-link" id="tab-harian-btn" data-bs-toggle="pill" data-bs-target="#tab-harian" type="button" role="tab">
        <i class="fa-solid fa-camera-retro me-1"></i>Update Layanan Harian &amp; Galeri Foto
        <span class="badge bg-warning text-dark ms-1"><?= (int) ($updateStats['today_updates'] ?? 0) ?> Hari Ini • <?= count($updates ?? []) ?> Total</span>
      </button>
    </li>
  </ul>
</div>

<div class="tab-content" id="nataruTabContent">
  <!-- TAB 1: DATA POSKO & PENGATURAN WA -->
  <div class="tab-pane fade show active" id="tab-posko" role="tabpanel">
    <div class="row g-3 mb-4">
      <!-- Form Tambah Posko Nataru -->
      <div class="col-lg-7">
        <form method="POST" action="<?= e(url('/posko-nataru')) ?>" enctype="multipart/form-data" class="card-enterprise p-3 h-100">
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
            <div class="col-md-6">
              <label class="form-label small fw-semibold mb-1">Lokasi Lengkap Posko *</label>
              <input type="text" name="lokasi" class="form-control form-control-sm" placeholder="Alamat / Titik lokasi posko" required>
            </div>
            <div class="col-md-3">
              <label class="form-label small fw-semibold mb-1">Jam Operasional</label>
              <input type="text" name="jam_operasional" class="form-control form-control-sm" value="24 Jam">
            </div>
            <div class="col-md-3">
              <label class="form-label small fw-semibold mb-1">Pola Shift</label>
              <select name="shift_info" class="form-select form-select-sm">
                <option value="2 Shift (Pagi & Malam)">2 Shift (Pagi &amp; Malam)</option>
                <option value="3 Shift (Pagi, Siang, Malam)">3 Shift (Pagi, Siang, Malam)</option>
                <option value="1 Shift (Harian / Penuh)">1 Shift (Harian / Penuh)</option>
              </select>
            </div>
          </div>

          <div class="mb-2">
            <label class="form-label small fw-semibold mb-1"><i class="fa-solid fa-location-crosshairs text-danger me-1"></i>Koordinat Lokasi / Link Google Maps</label>
            <div class="input-group input-group-sm">
              <input type="text" name="koordinat" id="admKoordinat" class="form-control" placeholder="cth: -7.030166, 110.455333 atau tempel link Google Maps">
              <button type="button" class="btn btn-outline-primary" onclick="ambilGpsKoordinat('admKoordinat', this)"><i class="fa-solid fa-location-dot me-1"></i>Ambil GPS</button>
            </div>
          </div>

          <div class="row g-2 mb-2">
            <div class="col-md-4">
              <label class="form-label small fw-semibold mb-1">Tanggal Mulai *</label>
              <input type="date" name="tanggal_mulai" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="col-md-4">
              <label class="form-label small fw-semibold mb-1">Tanggal Selesai *</label>
              <input type="date" name="tanggal_selesai" class="form-control form-control-sm" value="<?= date('Y-m-d', strtotime('+7 days')) ?>" required>
            </div>
            <div class="col-md-4">
              <label class="form-label small fw-semibold mb-1">Sifat Posko *</label>
              <select name="jenis_posko" class="form-select form-select-sm" onchange="document.getElementById('instansiGabungWrap').style.display = this.value === 'gabung' ? 'block' : 'none';">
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

          <div class="row g-2 mb-2">
            <div class="col-md-6">
              <label class="form-label small fw-semibold mb-1">Nama PIC / Koordinator Posko</label>
              <input type="text" name="pic_nama" class="form-control form-control-sm" placeholder="Nama koordinator">
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold mb-1">No. HP / WA PIC</label>
              <input type="text" name="pic_hp" class="form-control form-control-sm" placeholder="cth: 0812xxxx">
            </div>
          </div>

          <div class="mb-3">
            <label class="form-label small fw-semibold mb-1"><i class="fa-solid fa-camera text-danger me-1"></i>Foto Posko Tampak Depan (JPG/PNG/WEBP)</label>
            <input type="file" name="foto_depan" class="form-control form-control-sm" accept="image/*">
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
              <label class="form-check-label small fw-bold" for="natAutoNew">Auto-Notif Input &amp; Update Baru</label>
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

          <div class="border-top pt-2 mt-2 mb-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
              <span class="small fw-bold text-danger"><i class="fa-solid fa-bell me-1"></i>Pengingat Update Layanan ke PIC Posko</span>
              <div class="form-check form-switch mb-0">
                <input class="form-check-input" type="checkbox" name="nataru_pic_reminder_enabled" id="natPicRemEn" <?= !empty($waConfig['pic_reminder_enabled']) ? 'checked' : '' ?>>
                <label class="form-check-label small fw-semibold" for="natPicRemEn">Otomatis Harian</label>
              </div>
            </div>
            <div class="row g-2 align-items-center mb-2">
              <div class="col-5">
                <label class="form-label small mb-1">Jam Kirim (WIB)</label>
                <input type="time" name="nataru_pic_reminder_time" class="form-control form-control-sm" value="<?= e((string) ($waConfig['pic_reminder_time'] ?? '15:00')) ?>">
              </div>
              <div class="col-7 pt-3">
                <label class="form-check small mb-0" style="cursor:pointer;">
                  <input class="form-check-input" type="checkbox" name="nataru_pic_only_unreported" <?= !empty($waConfig['pic_only_unreported']) ? 'checked' : '' ?>>
                  Hanya PIC yang belum update hari ini
                </label>
              </div>
            </div>
            <div>
              <label class="form-label small fw-semibold mb-1">Nomor WA Tembusan / CC (pisahkan koma)</label>
              <input type="text" name="nataru_pic_cc_phones" class="form-control form-control-sm" value="<?= e((string) ($waConfig['pic_cc_phones'] ?? '0818296667')) ?>" placeholder="cth: 0818296667">
            </div>
            <?php if (!empty($waConfig['pic_last_sent_date'])): ?>
              <div class="text-muted mt-1" style="font-size:0.74rem;">Pengingat PIC terakhir: <strong><?= e(format_date_id($waConfig['pic_last_sent_date'])) ?></strong></div>
            <?php endif; ?>
          </div>

          <div class="d-grid gap-2">
            <button type="submit" class="btn btn-pmi btn-sm"><i class="fa-solid fa-floppy-disk me-1"></i>Simpan Pengaturan WA &amp; Pengingat PIC</button>
            <button type="submit" formaction="<?= e(url('/posko-nataru/remind-pics')) ?>" class="btn btn-warning btn-sm fw-semibold"><i class="fa-solid fa-paper-plane me-1"></i>Kirim Pengingat Update ke Semua PIC (+ Tembusan)</button>
            <button type="submit" formaction="<?= e(url('/posko-nataru/send-recap')) ?>" class="btn btn-success btn-sm"><i class="fa-brands fa-whatsapp me-1"></i>Kirim Rekap Data Posko ke WA</button>
            <button type="submit" formaction="<?= e(url('/posko-nataru/updates/send-recap')) ?>" class="btn btn-outline-success btn-sm"><i class="fa-solid fa-chart-simple me-1"></i>Kirim Rekap Layanan Harian Hari Ini ke WA</button>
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
              <?php $poskoUpdLink = $publicUpdateUrl . '?posko_id=' . (int) $r['id']; ?>
              <tr>
                <td>
                  <div class="d-flex align-items-center gap-2">
                    <?php if (!empty($r['foto_depan'])): ?>
                      <a href="<?= e(url('/' . ltrim((string) $r['foto_depan'], '/'))) ?>" target="_blank" rel="noopener" title="Lihat Foto Posko Tampak Depan">
                        <img src="<?= e(url('/' . ltrim((string) $r['foto_depan'], '/'))) ?>" alt="Foto Posko" class="nat-photo-thumb" style="width:52px;height:52px;">
                      </a>
                    <?php endif; ?>
                    <div>
                      <div class="fw-semibold"><?= e($r['nama_posko']) ?></div>
                      <div class="text-muted small"><?= e($r['pmi_cabang']) ?></div>
                    </div>
                  </div>
                </td>
                <td class="small">
                  <div><?= e($r['lokasi']) ?></div>
                  <?php $mUrl = \App\Controllers\NataruPoskoController::mapsUrl($r['koordinat'] ?? null); ?>
                  <?php if ($mUrl !== ''): ?>
                    <a href="<?= e($mUrl) ?>" target="_blank" rel="noopener" class="badge bg-primary-subtle text-primary text-decoration-none mt-1">
                      <i class="fa-solid fa-map-location-dot me-1"></i>Buka Google Maps
                    </a>
                  <?php endif; ?>
                </td>
                <td class="small text-nowrap">
                  <div><?= e(format_date_id((string) $r['tanggal_mulai'])) ?></div>
                  <div class="text-muted">s/d <?= e(format_date_id((string) $r['tanggal_selesai'])) ?></div>
                  <span class="badge bg-light text-dark border"><?= e($r['jam_operasional']) ?></span>
                  <?php if (!empty($r['shift_info'])): ?>
                    <div><span class="badge bg-info-subtle text-dark mt-1"><?= e($r['shift_info']) ?></span></div>
                  <?php endif; ?>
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
                  <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2 me-1" title="Salin Link Update Harian khusus posko ini" onclick="navigator.clipboard.writeText('<?= e($poskoUpdLink) ?>'); this.innerHTML='<i class=\'fa-solid fa-check\'></i>'; setTimeout(()=>this.innerHTML='<i class=\'fa-solid fa-link\'></i>', 1800);"><i class="fa-solid fa-link"></i></button>
                  <?php if (!empty($r['pic_hp'])): ?>
                    <form method="POST" action="<?= e(url('/posko-nataru/' . $r['id'] . '/remind-pic')) ?>" class="d-inline">
                      <?= csrf_field() ?>
                      <button type="submit" class="btn btn-outline-success btn-sm py-0 px-2 me-1" title="Kirim Pengingat WA Update Layanan ke PIC (+ Tembusan)"><i class="fa-brands fa-whatsapp"></i></button>
                    </form>
                  <?php endif; ?>
                  <button type="button" class="btn btn-outline-warning btn-sm py-0 px-2 me-1" title="Edit Data Posko" data-posko="<?= e(json_encode($r, JSON_UNESCAPED_UNICODE)) ?>" onclick="openEditPoskoModal(this)"><i class="fa-solid fa-pen-to-square"></i></button>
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
  </div>

  <!-- TAB 2: UPDATE LAYANAN HARIAN & GALERI FOTO KEGIATAN -->
  <div class="tab-pane fade" id="tab-harian" role="tabpanel">
    <div class="row g-3 mb-4">
      <!-- Form Input Update Harian + Foto -->
      <div class="col-lg-5">
        <form method="POST" action="<?= e(url('/posko-nataru/updates')) ?>" enctype="multipart/form-data" class="card-enterprise p-3 h-100">
          <?= csrf_field() ?>
          <h6 class="fw-bold mb-3 pb-2 border-bottom"><i class="fa-solid fa-camera text-danger me-2"></i>Input Update Layanan Harian + Foto</h6>
          <?php if (empty($rows)): ?>
            <div class="alert alert-warning small">Tambahkan minimal 1 Posko Nataru dulu di Tab 1 sebelum menginput update layanan harian.</div>
          <?php else: ?>
            <div class="mb-2">
              <label class="form-label small fw-semibold mb-1">Pilih Posko *</label>
              <select name="posko_id" class="form-select form-select-sm" required>
                <?php foreach ($rows as $p): ?>
                  <option value="<?= (int) $p['id'] ?>"><?= e($p['pmi_cabang']) ?> — <?= e($p['nama_posko']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="row g-2 mb-2">
              <div class="col-6">
                <label class="form-label small fw-semibold mb-1">Tanggal *</label>
                <input type="date" name="report_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required>
              </div>
              <div class="col-6">
                <label class="form-label small fw-semibold mb-1">Shift</label>
                <select name="shift_label" class="form-select form-select-sm">
                  <option value="Harian (24 Jam)">Harian (24 Jam)</option>
                  <option value="Pagi (08:00-14:00)">Pagi (08:00–14:00)</option>
                  <option value="Siang/Sore (14:00-20:00)">Siang/Sore (14:00–20:00)</option>
                  <option value="Malam (20:00-08:00)">Malam (20:00–08:00)</option>
                </select>
              </div>
            </div>
            <div class="row g-2 mb-2">
              <div class="col-6">
                <label class="form-label small fw-semibold mb-1">Petugas Pelapor</label>
                <input type="text" name="petugas_nama" class="form-control form-control-sm" placeholder="Nama pelapor">
              </div>
              <div class="col-6">
                <label class="form-label small fw-semibold mb-1">No. HP Pelapor</label>
                <input type="text" name="petugas_hp" class="form-control form-control-sm" placeholder="0812xxx">
              </div>
            </div>
            <div class="row g-2 mb-2">
              <div class="col-4">
                <label class="form-label small fw-semibold mb-1">PP / Medis</label>
                <input type="number" min="0" name="layanan_pp" class="form-control form-control-sm" value="0">
              </div>
              <div class="col-4">
                <label class="form-label small fw-semibold mb-1">Rujukan Amb</label>
                <input type="number" min="0" name="layanan_rujukan" class="form-control form-control-sm" value="0">
              </div>
              <div class="col-4">
                <label class="form-label small fw-semibold mb-1">Cek Tensi</label>
                <input type="number" min="0" name="layanan_tensi" class="form-control form-control-sm" value="0">
              </div>
              <div class="col-6">
                <label class="form-label small fw-semibold mb-1">Istirahat / Singgah</label>
                <input type="number" min="0" name="layanan_istirahat" class="form-control form-control-sm" value="0">
              </div>
              <div class="col-6">
                <label class="form-label small fw-semibold mb-1">Layanan Lainnya</label>
                <input type="number" min="0" name="layanan_lainnya" class="form-control form-control-sm" value="0">
              </div>
            </div>
            <div class="mb-2">
              <label class="form-label small fw-semibold mb-1">Ringkasan Kegiatan *</label>
              <textarea name="ringkasan_kegiatan" rows="2" class="form-control form-control-sm" placeholder="Uraian kegiatan & kejadian menonjol..." required></textarea>
            </div>
            <div class="mb-2">
              <label class="form-label small fw-semibold mb-1">Kendala (opsional)</label>
              <input type="text" name="kendala" class="form-control form-control-sm" placeholder="Kendala / kebutuhan mendesak">
            </div>
            <div class="mb-3">
              <label class="form-label small fw-semibold mb-1">Foto-Foto Kegiatan (Maks. 6 foto)</label>
              <input type="file" name="photos[]" class="form-control form-control-sm" accept="image/jpeg,image/png,image/webp" multiple>
            </div>
            <button type="submit" class="btn btn-pmi btn-sm w-100"><i class="fa-solid fa-floppy-disk me-1"></i>Simpan Update Harian</button>
          <?php endif; ?>
        </form>
      </div>

      <!-- Daftar Update Layanan Harian & Galeri Foto -->
      <div class="col-lg-7">
        <div class="card-enterprise p-3 h-100">
          <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
            <h6 class="fw-bold mb-0"><i class="fa-solid fa-images text-danger me-2"></i>Laporan Layanan Harian &amp; Foto Kegiatan (<?= count($updates ?? []) ?>)</h6>
            <form method="POST" action="<?= e(url('/posko-nataru/updates/send-recap')) ?>" class="d-flex align-items-center gap-1">
              <?= csrf_field() ?>
              <input type="date" name="report_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" style="width:140px;">
              <button type="submit" class="btn btn-success btn-sm text-nowrap"><i class="fa-brands fa-whatsapp me-1"></i>Kirim Rekap Harian</button>
            </form>
          </div>

          <?php if (empty($updates)): ?>
            <div class="empty-state py-4">
              <i class="fa-solid fa-camera-retro"></i>
              <div class="small">Belum ada update layanan harian. Bagikan link <code><?= e($publicUpdateUrl) ?></code> ke petugas posko di lapangan.</div>
            </div>
          <?php else: ?>
            <div style="max-height:560px;overflow:auto;" class="pe-1">
              <?php foreach ($updates as $u): ?>
              <?php $photos = json_decode((string) ($u['photos_json'] ?? '[]'), true); if (!is_array($photos)) $photos = []; ?>
              <div class="border rounded p-3 mb-2 bg-body-tertiary">
                <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                  <div>
                    <div class="fw-bold"><?= e($u['nama_posko']) ?> <span class="badge bg-danger-subtle text-danger ms-1"><?= e($u['pmi_cabang']) ?></span></div>
                    <div class="small text-muted">
                      <i class="fa-regular fa-calendar me-1"></i><?= e(format_date_id((string) $u['report_date'])) ?> &bull; <?= e($u['shift_label']) ?>
                      <?php if (!empty($u['petugas_nama'])): ?> &bull; Pelapor: <strong><?= e($u['petugas_nama']) ?></strong><?php endif; ?>
                    </div>
                  </div>
                  <form method="POST" action="<?= e(url('/posko-nataru/updates/' . $u['id'] . '/delete')) ?>" onsubmit="return confirm('Hapus laporan harian ini?');">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2"><i class="fa-solid fa-trash"></i></button>
                  </form>
                </div>

                <div class="d-flex flex-wrap gap-1 my-2">
                  <span class="badge bg-success">Total: <?= (int) $u['total_penerima_manfaat'] ?> orang</span>
                  <span class="badge bg-light text-dark border">PP: <?= (int) $u['layanan_pp'] ?></span>
                  <span class="badge bg-light text-dark border">Rujukan: <?= (int) $u['layanan_rujukan'] ?></span>
                  <span class="badge bg-light text-dark border">Tensi: <?= (int) $u['layanan_tensi'] ?></span>
                  <span class="badge bg-light text-dark border">Istirahat: <?= (int) $u['layanan_istirahat'] ?></span>
                  <?php if ((int) $u['layanan_lainnya'] > 0): ?><span class="badge bg-light text-dark border">Lainnya: <?= (int) $u['layanan_lainnya'] ?></span><?php endif; ?>
                </div>

                <div class="small mb-1"><?= nl2br(e((string) $u['ringkasan_kegiatan'])) ?></div>
                <?php if (!empty($u['kendala'])): ?>
                  <div class="small text-danger mb-1"><i class="fa-solid fa-triangle-exclamation me-1"></i><strong>Kendala:</strong> <?= e($u['kendala']) ?></div>
                <?php endif; ?>

                <?php if (!empty($photos)): ?>
                  <div class="d-flex flex-wrap gap-2 mt-2">
                    <?php foreach ($photos as $ph): ?>
                      <a href="<?= e(url('/' . ltrim((string) $ph, '/'))) ?>" target="_blank" rel="noopener" title="Klik untuk memperbesar foto">
                        <img src="<?= e(url('/' . ltrim((string) $ph, '/'))) ?>" alt="Foto Kegiatan Posko" class="nat-photo-thumb">
                      </a>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Modal Edit Data Posko Nataru -->
<div class="modal fade" id="modalEditPosko" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <form method="POST" action="" enctype="multipart/form-data" id="formEditPosko" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header">
        <h6 class="modal-title fw-bold"><i class="fa-solid fa-pen-to-square text-warning me-2"></i>Edit Data Posko Nataru</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="row g-2 mb-2">
          <div class="col-md-6">
            <label class="form-label small fw-semibold mb-1">PMI Cabang / Provinsi *</label>
            <select name="pmi_cabang" id="editPmiCabang" class="form-select form-select-sm" required>
              <?php foreach ($cabangList as $cab): ?>
                <option value="<?= e($cab) ?>"><?= e($cab) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold mb-1">Nama Posko *</label>
            <input type="text" name="nama_posko" id="editNamaPosko" class="form-control form-control-sm" required>
          </div>
        </div>

        <div class="row g-2 mb-2">
          <div class="col-md-6">
            <label class="form-label small fw-semibold mb-1">Lokasi Lengkap Posko *</label>
            <input type="text" name="lokasi" id="editLokasi" class="form-control form-control-sm" required>
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-semibold mb-1">Jam Operasional</label>
            <input type="text" name="jam_operasional" id="editJamOperasional" class="form-control form-control-sm">
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-semibold mb-1">Pola Shift</label>
            <select name="shift_info" id="editShiftInfo" class="form-select form-select-sm">
              <option value="2 Shift (Pagi & Malam)">2 Shift (Pagi &amp; Malam)</option>
              <option value="3 Shift (Pagi, Siang, Malam)">3 Shift (Pagi, Siang, Malam)</option>
              <option value="1 Shift (Harian / Penuh)">1 Shift (Harian / Penuh)</option>
            </select>
          </div>
        </div>

        <div class="mb-2">
          <label class="form-label small fw-semibold mb-1"><i class="fa-solid fa-location-crosshairs text-danger me-1"></i>Koordinat Lokasi / Link Google Maps</label>
          <div class="input-group input-group-sm">
            <input type="text" name="koordinat" id="editKoordinat" class="form-control" placeholder="cth: -7.030166, 110.455333">
            <button type="button" class="btn btn-outline-primary" onclick="ambilGpsKoordinat('editKoordinat', this)"><i class="fa-solid fa-location-dot me-1"></i>Ambil GPS</button>
          </div>
        </div>

        <div class="row g-2 mb-2">
          <div class="col-md-3">
            <label class="form-label small fw-semibold mb-1">Tanggal Mulai *</label>
            <input type="date" name="tanggal_mulai" id="editTanggalMulai" class="form-control form-control-sm" required>
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-semibold mb-1">Tanggal Selesai *</label>
            <input type="date" name="tanggal_selesai" id="editTanggalSelesai" class="form-control form-control-sm" required>
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-semibold mb-1">Sifat Posko *</label>
            <select name="jenis_posko" id="editJenisPosko" class="form-select form-select-sm" onchange="document.getElementById('editInstansiGabungWrap').style.display = this.value === 'gabung' ? 'block' : 'none';">
              <option value="mandiri">Mandiri (PMI)</option>
              <option value="gabung">Gabung (Lintas Instansi)</option>
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-semibold mb-1">Status Posko</label>
            <select name="status" id="editStatusPosko" class="form-select form-select-sm">
              <option value="aktif">Aktif</option>
              <option value="rencana">Rencana</option>
              <option value="selesai">Selesai</option>
            </select>
          </div>
        </div>

        <div class="mb-2" id="editInstansiGabungWrap" style="display:none;">
          <label class="form-label small fw-semibold mb-1">Gabung Dengan Instansi Apa Saja?</label>
          <input type="text" name="instansi_gabung" id="editInstansiGabung" class="form-control form-control-sm" placeholder="cth: Polri, TNI, Dishub, Dinkes, BPBD">
        </div>

        <div class="row g-2 mb-2">
          <div class="col-md-4">
            <label class="form-label small fw-semibold mb-1">Jumlah SDM Siaga *</label>
            <input type="number" min="0" name="sdm_total" id="editSdmTotal" class="form-control form-control-sm" required>
          </div>
          <div class="col-md-8">
            <label class="form-label small fw-semibold mb-1">Rincian SDM</label>
            <input type="text" name="sdm_rincian" id="editSdmRincian" class="form-control form-control-sm">
          </div>
        </div>

        <div class="row g-2 mb-2">
          <div class="col-4">
            <label class="form-label small fw-semibold mb-1">Unit Ambulans</label>
            <input type="number" min="0" name="sarpras_ambulan" id="editSarprasAmbulan" class="form-control form-control-sm">
          </div>
          <div class="col-4">
            <label class="form-label small fw-semibold mb-1">Motor Respon</label>
            <input type="number" min="0" name="sarpras_motor" id="editSarprasMotor" class="form-control form-control-sm">
          </div>
          <div class="col-4">
            <label class="form-label small fw-semibold mb-1">Tenda Posko</label>
            <input type="number" min="0" name="sarpras_tenda" id="editSarprasTenda" class="form-control form-control-sm">
          </div>
        </div>

        <div class="mb-2">
          <label class="form-label small fw-semibold mb-1">Sarpras Lainnya</label>
          <input type="text" name="sarpras_lainnya" id="editSarprasLainnya" class="form-control form-control-sm">
        </div>

        <div class="row g-2 mb-2">
          <div class="col-md-6">
            <label class="form-label small fw-semibold mb-1">Nama PIC / Koordinator</label>
            <input type="text" name="pic_nama" id="editPicNama" class="form-control form-control-sm">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold mb-1">No. HP / WA PIC</label>
            <input type="text" name="pic_hp" id="editPicHp" class="form-control form-control-sm">
          </div>
        </div>

        <div class="mb-2">
          <label class="form-label small fw-semibold mb-1">Keterangan (opsional)</label>
          <textarea name="keterangan" id="editKeterangan" rows="2" class="form-control form-control-sm"></textarea>
        </div>

        <div class="mb-1">
          <label class="form-label small fw-semibold mb-1"><i class="fa-solid fa-camera text-danger me-1"></i>Ganti Foto Posko Tampak Depan (opsional)</label>
          <input type="file" name="foto_depan" class="form-control form-control-sm" accept="image/*">
          <div id="editFotoPreview" class="mt-2"></div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-pmi btn-sm"><i class="fa-solid fa-floppy-disk me-1"></i>Simpan Perubahan</button>
      </div>
    </form>
  </div>
</div>

<script>
function openEditPoskoModal(btn) {
  var raw = btn.getAttribute('data-posko');
  if (!raw) return;
  var d = JSON.parse(raw);
  var form = document.getElementById('formEditPosko');
  form.action = '<?= e(url('/posko-nataru/')) ?>' + d.id + '/update';

  document.getElementById('editPmiCabang').value = d.pmi_cabang || 'PMI Provinsi Jawa Tengah';
  document.getElementById('editNamaPosko').value = d.nama_posko || '';
  document.getElementById('editLokasi').value = d.lokasi || '';
  document.getElementById('editKoordinat').value = d.koordinat || '';
  document.getElementById('editTanggalMulai').value = d.tanggal_mulai || '';
  document.getElementById('editTanggalSelesai').value = d.tanggal_selesai || '';
  document.getElementById('editJamOperasional').value = d.jam_operasional || '24 Jam';

  var shiftSel = document.getElementById('editShiftInfo');
  var shiftVal = d.shift_info || '2 Shift (Pagi & Malam)';
  var hasOpt = Array.prototype.some.call(shiftSel.options, function (o) { return o.value === shiftVal; });
  if (!hasOpt && shiftVal) {
    var opt = document.createElement('option');
    opt.value = shiftVal;
    opt.textContent = shiftVal;
    shiftSel.appendChild(opt);
  }
  shiftSel.value = shiftVal;

  var jenis = d.jenis_posko === 'gabung' ? 'gabung' : 'mandiri';
  document.getElementById('editJenisPosko').value = jenis;
  document.getElementById('editInstansiGabungWrap').style.display = jenis === 'gabung' ? 'block' : 'none';
  document.getElementById('editInstansiGabung').value = d.instansi_gabung || '';
  document.getElementById('editStatusPosko').value = d.status || 'aktif';

  document.getElementById('editSdmTotal').value = d.sdm_total ?? 0;
  document.getElementById('editSdmRincian').value = d.sdm_rincian || '';
  document.getElementById('editSarprasAmbulan').value = d.sarpras_ambulan ?? 0;
  document.getElementById('editSarprasMotor').value = d.sarpras_motor ?? 0;
  document.getElementById('editSarprasTenda').value = d.sarpras_tenda ?? 0;
  document.getElementById('editSarprasLainnya').value = d.sarpras_lainnya || '';
  document.getElementById('editPicNama').value = d.pic_nama || '';
  document.getElementById('editPicHp').value = d.pic_hp || '';
  document.getElementById('editKeterangan').value = d.keterangan || '';

  var prev = document.getElementById('editFotoPreview');
  if (d.foto_depan) {
    var imgUrl = '<?= e(url('/')) ?>' + String(d.foto_depan).replace(/^\/+/, '');
    prev.innerHTML = '<div class="small text-muted mb-1">Foto saat ini:</div><a href="' + imgUrl + '" target="_blank" rel="noopener"><img src="' + imgUrl + '" alt="Foto Posko" style="max-height:90px;border-radius:8px;border:1px solid #cbd5e1;"></a>';
  } else {
    prev.innerHTML = '';
  }

  if (window.bootstrap) {
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalEditPosko')).show();
  }
}

function ambilGpsKoordinat(inputId, btn) {
  if (!navigator.geolocation) {
    alert('Browser tidak mendukung GPS. Silakan ketik koordinat manual atau tempel link Google Maps.');
    return;
  }
  var oldHtml = btn.innerHTML;
  btn.disabled = true;
  btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i>Mencari...';
  navigator.geolocation.getCurrentPosition(function (pos) {
    var val = pos.coords.latitude.toFixed(6) + ', ' + pos.coords.longitude.toFixed(6);
    var inp = document.getElementById(inputId);
    if (inp) inp.value = val;
    btn.disabled = false;
    btn.innerHTML = oldHtml;
  }, function () {
    alert('Gagal mengambil lokasi GPS. Pastikan izin lokasi aktif atau ketik koordinat secara manual.');
    btn.disabled = false;
    btn.innerHTML = oldHtml;
  }, { enableHighAccuracy: true, timeout: 10000 });
}

document.addEventListener('DOMContentLoaded', function () {
  var savedTab = window.location.hash || sessionStorage.getItem('nataru_active_tab');
  if (savedTab) {
    var btn = document.querySelector('#nataruTabs button[data-bs-target="' + savedTab + '"]');
    if (btn && window.bootstrap) {
      new bootstrap.Tab(btn).show();
    }
  }
  document.querySelectorAll('#nataruTabs button[data-bs-toggle="pill"]').forEach(function (el) {
    el.addEventListener('shown.bs.tab', function (ev) {
      var target = ev.target.getAttribute('data-bs-target');
      if (target) {
        sessionStorage.setItem('nataru_active_tab', target);
      }
    });
  });
});
</script>
