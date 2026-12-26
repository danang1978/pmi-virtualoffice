<style>
  .bmkg-nav-pills .nav-link {
    font-weight: 600; border-radius: 10px; padding: .55rem 1rem;
    color: var(--text-muted, #475569); border: 1px solid transparent;
  }
  .bmkg-nav-pills .nav-link.active { background: #D71920; color: #fff; }
  .bmkg-nav-pills .nav-link:not(.active):hover { background: rgba(215,25,32,.06); color: #D71920; }
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <div>
    <h4 class="fw-bold mb-1"><i class="fa-solid fa-triangle-exclamation text-danger me-2"></i>Alert BMKG Real-Time — Gempa Bumi &amp; Peringatan Dini Cuaca Jateng</h4>
    <p class="text-muted small mb-0">
      Pemantauan real-time resmi dari <code>data.bmkg.go.id</code> &amp; <code>bmkg.go.id/alerts/nowcast/id</code> (auto-broadcast ke Grup &amp; Nomor WA)
      <?php if (!empty($lastPoll)): ?>
        &bull; Cek terakhir: <strong><?= e(format_date_id($lastPoll, true)) ?></strong>
      <?php endif; ?>
    </p>
  </div>
  <div class="d-flex flex-wrap align-items-center gap-2">
    <span class="badge bg-<?= !empty($config['enabled']) ? 'success' : 'secondary' ?> px-2 py-2">
      Gempa: <?= !empty($config['enabled']) ? 'ON' : 'OFF' ?>
    </span>
    <span class="badge bg-<?= !empty($weatherConfig['enabled']) ? 'primary' : 'secondary' ?> px-2 py-2">
      Cuaca Jateng: <?= !empty($weatherConfig['enabled']) ? 'ON' : 'OFF' ?>
    </span>
    <form method="POST" action="<?= e(url('/bmkg-alert/poll')) ?>" class="d-inline">
      <?= csrf_field() ?>
      <button type="submit" class="btn btn-pmi btn-sm"><i class="fa-solid fa-rotate me-1"></i>Cek BMKG Sekarang</button>
    </form>
  </div>
</div>

<!-- Navigasi Tab BMKG -->
<div class="card-enterprise p-2 mb-3">
  <ul class="nav nav-pills bmkg-nav-pills gap-1 flex-wrap" id="bmkgMainTabs" role="tablist">
    <li class="nav-item" role="presentation">
      <button class="nav-link active" id="tab-gempa-btn" data-bs-toggle="pill" data-bs-target="#tab-gempa" type="button" role="tab">
        <i class="fa-solid fa-house-crack me-1"></i>Alert Gempa Bumi
        <span class="badge bg-light text-dark ms-1"><?= count($earthquakes ?? []) ?></span>
      </button>
    </li>
    <li class="nav-item" role="presentation">
      <button class="nav-link" id="tab-cuaca-btn" data-bs-toggle="pill" data-bs-target="#tab-cuaca" type="button" role="tab">
        <i class="fa-solid fa-cloud-bolt me-1"></i>Peringatan Dini Cuaca Jawa Tengah
        <span class="badge bg-<?= !empty($weatherWarnings) ? 'warning text-dark' : 'light text-dark' ?> ms-1"><?= count($weatherWarnings ?? []) ?> Update</span>
      </button>
    </li>
  </ul>
</div>

<div class="tab-content" id="bmkgMainTabContent">
  <!-- TAB 1: ALERT GEMPA BUMI -->
  <div class="tab-pane fade show active" id="tab-gempa" role="tabpanel">
    <div class="row g-3 mb-4">
      <!-- Latest Earthquake Highlight -->
      <div class="col-lg-5">
        <div class="card-enterprise p-3 h-100 border-danger border-opacity-25">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <h6 class="fw-bold mb-0"><i class="fa-solid fa-bell text-danger me-2"></i>Gempa Terkini BMKG</h6>
            <?php if ($latest): ?>
              <span class="badge bg-danger fs-6">M <?= e((string) $latest['magnitude']) ?></span>
            <?php endif; ?>
          </div>
          <?php if (!$latest): ?>
            <div class="small text-muted">Belum ada data gempa. Klik <strong>Cek BMKG Sekarang</strong>.</div>
          <?php else: ?>
            <div class="small mb-2">
              <div class="fw-bold text-dark mb-1"><?= e($latest['wilayah']) ?></div>
              <div><i class="fa-regular fa-clock me-1 text-muted"></i><?= e($latest['tanggal']) ?>, <?= e($latest['jam']) ?></div>
              <div><i class="fa-solid fa-arrows-down-to-line me-1 text-muted"></i>Kedalaman: <strong><?= e($latest['kedalaman']) ?></strong> &bull; <?= e($latest['lintang']) ?>, <?= e($latest['bujur']) ?></div>
              <?php if (!empty($latest['potensi'])): ?>
                <div class="mt-1"><span class="badge bg-warning-subtle text-dark"><?= e($latest['potensi']) ?></span></div>
              <?php endif; ?>
              <?php if (!empty($latest['dirasakan'])): ?>
                <div class="mt-1 text-muted"><strong>Dirasakan:</strong> <?= e($latest['dirasakan']) ?></div>
              <?php endif; ?>
            </div>
            <?php if (!empty($latest['shakemap_url'])): ?>
              <div class="mb-2 text-center" id="bmkgShakemapWrap">
                <a href="<?= e($latest['shakemap_url']) ?>" target="_blank" rel="noopener">
                  <img src="<?= e(url('/bmkg-alert/shakemap/' . $latest['id'])) ?>" alt="Shakemap BMKG" class="img-fluid rounded border" style="max-height:210px;" onerror="document.getElementById('bmkgShakemapWrap').style.display='none';">
                </a>
              </div>
            <?php endif; ?>
            <div class="d-flex flex-wrap gap-2 mt-2">
              <form method="POST" action="<?= e(url('/bmkg-alert/' . $latest['id'] . '/send')) ?>" class="d-inline">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-success btn-sm"><i class="fa-brands fa-whatsapp me-1"></i>Kirim Alert Gempa Ini ke Grup WA</button>
              </form>
              <?php if (!empty($latest['coordinates'])): ?>
                <a href="https://maps.google.com/?q=<?= e(urlencode((string) $latest['coordinates'])) ?>" target="_blank" rel="noopener" class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-map-location-dot me-1"></i>Maps</a>
              <?php endif; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- Config Form Gempa -->
      <div class="col-lg-7">
        <form method="POST" action="<?= e(url('/bmkg-alert/config')) ?>" class="card-enterprise p-3 h-100">
          <?= csrf_field() ?>
          <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
            <h6 class="fw-bold mb-0"><i class="fa-solid fa-sliders text-primary me-2"></i>Pengaturan Auto-Alert Gempa Bumi</h6>
            <div class="form-check form-switch mb-0">
              <input class="form-check-input" type="checkbox" name="bmkg_alert_enabled" id="bmkgEnabled" <?= !empty($config['enabled']) ? 'checked' : '' ?>>
              <label class="form-check-label small fw-bold" for="bmkgEnabled">Aktifkan</label>
            </div>
          </div>

          <div class="row g-2 mb-3">
            <div class="col-md-5">
              <label class="form-label small fw-semibold mb-1">Magnitudo Minimal Alert</label>
              <select name="bmkg_min_magnitude" class="form-select form-select-sm">
                <?php $curMag = (float) ($config['min_magnitude'] ?? 4.0); ?>
                <option value="0" <?= $curMag <= 0 ? 'selected' : '' ?>>Semua Gempa Dirasakan (M &ge; 0)</option>
                <option value="3.0" <?= abs($curMag - 3.0) < 0.05 ? 'selected' : '' ?>>M &ge; 3.0</option>
                <option value="4.0" <?= abs($curMag - 4.0) < 0.05 ? 'selected' : '' ?>>M &ge; 4.0 (Disarankan)</option>
                <option value="5.0" <?= abs($curMag - 5.0) < 0.05 ? 'selected' : '' ?>>M &ge; 5.0 (Gempa Signifikan)</option>
                <option value="6.0" <?= abs($curMag - 6.0) < 0.05 ? 'selected' : '' ?>>M &ge; 6.0 (Gempa Kuat)</option>
              </select>
            </div>
            <div class="col-md-7 d-flex align-items-end">
              <label class="form-check small mb-1">
                <input class="form-check-input" type="checkbox" name="bmkg_jateng_only" <?= !empty($config['jateng_only']) ? 'checked' : '' ?>>
                <strong>Filter Khusus Jawa Tengah &amp; Sekitarnya</strong> (jika tidak dicentang = seluruh Indonesia)
              </label>
            </div>
          </div>

          <div class="mb-2">
            <label class="form-label small fw-semibold mb-1"><i class="fa-brands fa-whatsapp text-success me-1"></i>Pilih Grup WhatsApp Tujuan Alert Gempa (bisa lebih dari 1)</label>
            <div class="border rounded p-2 bg-body-tertiary" style="max-height:130px;overflow:auto;">
              <?php $selJids = $config['group_jids'] ?? []; ?>
              <?php foreach (($waGroups ?? []) as $wg): ?>
                <label class="form-check small mb-1" style="cursor:pointer;">
                  <input class="form-check-input" type="checkbox" name="bmkg_wa_group_jids[]" value="<?= e($wg['jid']) ?>" <?= in_array($wg['jid'], $selJids, true) ? 'checked' : '' ?>>
                  <span class="fw-semibold"><?= e($wg['name']) ?></span> <code style="font-size:0.72rem;"><?= e($wg['jid']) ?></code>
                </label>
              <?php endforeach; ?>
            </div>
          </div>

          <div class="row g-2 align-items-end mb-2">
            <div class="col-md-9">
              <label class="form-label small fw-semibold mb-1">JID Grup Tambahan Manual (opsional, pisahkan koma)</label>
              <input type="text" name="bmkg_wa_group_jids_manual" class="form-control form-control-sm" placeholder="cth: 120363xxxx@g.us">
            </div>
            <div class="col-md-3">
              <button type="submit" class="btn btn-pmi btn-sm w-100"><i class="fa-solid fa-floppy-disk me-1"></i>Simpan</button>
            </div>
          </div>

          <div class="alert alert-light border py-2 px-3 mb-0" style="font-size:0.74rem;">
            <strong>Cron Real-Time (aaPanel — Every 1 Minute, otomatis cek Gempa &amp; Cuaca Jateng):</strong><br>
            <code>php /www/wwwroot/virtualoffice.pmi-jateng.or.id/cron/bmkg_alert.php</code>
          </div>
        </form>
      </div>
    </div>

    <!-- Earthquake History Table -->
    <div class="card-enterprise p-3">
      <h6 class="fw-bold mb-3">Riwayat Gempa Terkini &amp; Dirasakan BMKG (<?= count($earthquakes) ?>)</h6>
      <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
          <thead>
            <tr>
              <th>Waktu</th>
              <th class="text-center">Mag</th>
              <th>Kedalaman</th>
              <th>Wilayah &amp; Dirasakan</th>
              <th>Status Alert WA</th>
              <th class="text-end">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($earthquakes as $eq): ?>
            <tr>
              <td class="small text-nowrap">
                <div class="fw-semibold"><?= e($eq['tanggal']) ?></div>
                <div class="text-muted" style="font-size:0.74rem;"><?= e($eq['jam']) ?></div>
              </td>
              <td class="text-center">
                <span class="badge bg-<?= (float) $eq['magnitude'] >= 5.0 ? 'danger' : ((float) $eq['magnitude'] >= 4.0 ? 'warning text-dark' : 'secondary') ?>">
                  M <?= e((string) $eq['magnitude']) ?>
                </span>
              </td>
              <td class="small text-nowrap"><?= e($eq['kedalaman']) ?></td>
              <td class="small">
                <div class="fw-semibold"><?= e($eq['wilayah']) ?></div>
                <?php if (!empty($eq['dirasakan'])): ?>
                  <div class="text-muted" style="font-size:0.74rem;">Dirasakan: <?= e($eq['dirasakan']) ?></div>
                <?php endif; ?>
              </td>
              <td class="small">
                <?php if (!empty($eq['alert_sent']) && !empty($eq['sent_at'])): ?>
                  <span class="badge bg-success-subtle text-success"><i class="fa-brands fa-whatsapp me-1"></i>Terkirim</span>
                <?php else: ?>
                  <span class="badge bg-light text-muted border">Belum Dikirim</span>
                <?php endif; ?>
              </td>
              <td class="text-end text-nowrap">
                <form method="POST" action="<?= e(url('/bmkg-alert/' . $eq['id'] . '/send')) ?>" class="d-inline">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-outline-success btn-sm py-0 px-2" title="Kirim Alert Gempa Ini ke Grup WA"><i class="fa-brands fa-whatsapp"></i></button>
                </form>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- TAB 2: UPDATE PERINGATAN DINI CUACA JAWA TENGAH (BMKG NOWCASTING) -->
  <div class="tab-pane fade" id="tab-cuaca" role="tabpanel">
    <div class="row g-3 mb-4">
      <!-- Latest Weather Warning Highlight -->
      <div class="col-lg-6">
        <div class="card-enterprise p-3 h-100 border-primary border-opacity-25">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <h6 class="fw-bold mb-0"><i class="fa-solid fa-cloud-bolt text-primary me-2"></i>UPDATE Peringatan Dini Cuaca Jateng Terbaru</h6>
            <form method="POST" action="<?= e(url('/bmkg-alert/weather/poll')) ?>" class="d-inline">
              <?= csrf_field() ?>
              <button type="submit" class="btn btn-outline-primary btn-sm py-0 px-2"><i class="fa-solid fa-rotate me-1"></i>Cek Sekarang</button>
            </form>
          </div>
          <?php if (!$latestWeather): ?>
            <div class="empty-state py-4">
              <i class="fa-solid fa-cloud-sun text-info"></i>
              <div class="small">Saat ini belum ada peringatan dini cuaca ekstrem aktif untuk wilayah Jawa Tengah dari BMKG.</div>
              <div class="mt-2"><a href="https://nowcasting.bmkg.go.id" target="_blank" rel="noopener" class="small">Buka Portal Nowcasting BMKG <i class="fa-solid fa-arrow-up-right-from-square ms-1"></i></a></div>
            </div>
          <?php else: ?>
            <div class="mb-2">
              <div class="fw-bold text-danger mb-1"><?= e($latestWeather['headline']) ?></div>
              <?php if (!empty($latestWeather['effective_at']) || !empty($latestWeather['expires_at'])): ?>
                <div class="small text-muted mb-1">
                  <i class="fa-regular fa-clock me-1"></i>Berlaku:
                  <strong><?= e($latestWeather['effective_at'] ? format_date_id($latestWeather['effective_at'], true) : '-') ?></strong>
                  s/d <strong><?= e($latestWeather['expires_at'] ? format_date_id($latestWeather['expires_at'], true) : '-') ?></strong> WIB
                </div>
              <?php elseif (!empty($latestWeather['pub_date'])): ?>
                <div class="small text-muted mb-1"><i class="fa-regular fa-clock me-1"></i>Rilis: <?= e(format_date_id($latestWeather['pub_date'], true)) ?> WIB</div>
              <?php endif; ?>
              <?php if (!empty($latestWeather['severity'])): ?>
                <span class="badge bg-warning text-dark mb-2">Tingkat: <?= e($latestWeather['severity']) ?></span>
              <?php endif; ?>
              <div class="border rounded p-2 bg-body-tertiary small" style="max-height:220px;overflow:auto;white-space:pre-line;"><?= e(App\Services\BmkgAlertService::formatNowcastDescription((string) ($latestWeather['description'] ?? '-'), (string) ($weatherConfig['format_mode'] ?? 'grouped'))) ?></div>
            </div>
            <div class="d-flex flex-wrap gap-2 mt-2">
              <form method="POST" action="<?= e(url('/bmkg-alert/weather/' . $latestWeather['id'] . '/send')) ?>" class="d-inline">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-success btn-sm"><i class="fa-brands fa-whatsapp me-1"></i>Kirim Update Cuaca Ini ke WA</button>
              </form>
              <a href="<?= e(!empty($latestWeather['infographic_url']) ? $latestWeather['infographic_url'] : 'https://nowcasting.bmkg.go.id') ?>" target="_blank" rel="noopener" class="btn btn-outline-secondary btn-sm">
                <i class="fa-solid fa-map me-1"></i>Peta Nowcasting BMKG
              </a>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- Config Form Peringatan Dini Cuaca Jateng -->
      <div class="col-lg-6">
        <form method="POST" action="<?= e(url('/bmkg-alert/weather/config')) ?>" class="card-enterprise p-3 h-100">
          <?= csrf_field() ?>
          <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
            <h6 class="fw-bold mb-0"><i class="fa-solid fa-sliders text-primary me-2"></i>Pengaturan Auto-Alert Cuaca Jawa Tengah</h6>
            <div class="form-check form-switch mb-0">
              <input class="form-check-input" type="checkbox" name="bmkg_weather_alert_enabled" id="bmkgWeatherEn" <?= !empty($weatherConfig['enabled']) ? 'checked' : '' ?>>
              <label class="form-check-label small fw-bold" for="bmkgWeatherEn">Aktifkan</label>
            </div>
          </div>

          <div class="row g-2 mb-2">
            <div class="col-md-6">
              <label class="form-label small fw-semibold mb-1">Format Pesan WhatsApp</label>
              <?php $wMode = (string) ($weatherConfig['format_mode'] ?? 'grouped'); ?>
              <select name="bmkg_weather_format_mode" class="form-select form-select-sm">
                <option value="grouped" <?= $wMode === 'grouped' ? 'selected' : '' ?>>Dikelompokkan per Kab/Kota (Terdampak &amp; Meluas digabung rapi)</option>
                <option value="full" <?= $wMode === 'full' ? 'selected' : '' ?>>Format Resmi BMKG (2 Seksi: Terdampak &amp; Meluas)</option>
                <option value="summary" <?= $wMode === 'summary' ? 'selected' : '' ?>>Ringkas (Daftar Kabupaten/Kota + Link BMKG)</option>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold mb-1">Filter Kab/Kota (opsional)</label>
              <input type="text" name="bmkg_weather_filter_regencies" class="form-control form-control-sm" value="<?= e((string) ($weatherConfig['filter_regencies'] ?? '')) ?>" placeholder="Kosong = Semua 35 Kab/Kota Jateng">
            </div>
          </div>

          <div class="mb-2">
            <label class="form-label small fw-semibold mb-1"><i class="fa-brands fa-whatsapp text-success me-1"></i>Pilih Grup WhatsApp Tujuan Alert Cuaca Jateng (bisa lebih dari 1)</label>
            <div class="border rounded p-2 bg-body-tertiary" style="max-height:140px;overflow:auto;">
              <?php $selWJids = $weatherConfig['group_jids'] ?? []; ?>
              <?php foreach (($waGroups ?? []) as $wg): ?>
                <label class="form-check small mb-1" style="cursor:pointer;">
                  <input class="form-check-input" type="checkbox" name="bmkg_weather_group_jids[]" value="<?= e($wg['jid']) ?>" <?= in_array($wg['jid'], $selWJids, true) ? 'checked' : '' ?>>
                  <span class="fw-semibold"><?= e($wg['name']) ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          </div>

          <div class="mb-2">
            <label class="form-label small fw-semibold mb-1">JID Grup Tambahan Manual (opsional)</label>
            <input type="text" name="bmkg_weather_group_jids_manual" class="form-control form-control-sm" placeholder="cth: 120363xxxx@g.us">
          </div>

          <div class="mb-3">
            <label class="form-label small fw-semibold mb-1"><i class="fa-solid fa-phone text-primary me-1"></i>Nomor-Nomor WA Tujuan Tambahan (opsional, pisahkan koma/baris)</label>
            <textarea name="bmkg_weather_phones" rows="2" class="form-control form-control-sm" placeholder="cth: 08123456789, 62818296667"><?= e($weatherConfig['phones_raw'] ?? '') ?></textarea>
          </div>

          <button type="submit" class="btn btn-pmi btn-sm w-100"><i class="fa-solid fa-floppy-disk me-1"></i>Simpan Pengaturan Alert Cuaca Jateng</button>
          <div class="form-text mt-2" style="font-size:0.74rem;">
            Sumber resmi: <code>https://www.bmkg.go.id/alerts/nowcast/id</code> (khusus wilayah Provinsi Jawa Tengah). Otomatis dipantau setiap 1 menit oleh cron <code>bmkg_alert.php</code>.
          </div>
        </form>
      </div>
    </div>

    <!-- Riwayat UPDATE Peringatan Dini Cuaca Jawa Tengah -->
    <div class="card-enterprise p-3">
      <h6 class="fw-bold mb-3">Riwayat UPDATE Peringatan Dini Cuaca Jawa Tengah (<?= count($weatherWarnings ?? []) ?>)</h6>
      <?php if (empty($weatherWarnings)): ?>
        <div class="small text-muted py-3 text-center">Belum ada riwayat peringatan dini cuaca Jawa Tengah yang tercatat.</div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-sm table-hover align-middle mb-0">
            <thead>
              <tr>
                <th>Waktu / Masa Berlaku</th>
                <th>Judul &amp; Ringkasan Wilayah Terdampak</th>
                <th>Status WA</th>
                <th class="text-end">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($weatherWarnings as $ww): ?>
              <tr>
                <td class="small text-nowrap">
                  <div class="fw-semibold"><?= e($ww['effective_at'] ? format_date_id($ww['effective_at'], true) : format_date_id($ww['created_at'], true)) ?></div>
                  <?php if (!empty($ww['expires_at'])): ?>
                    <div class="text-muted" style="font-size:0.74rem;">s/d <?= e(format_date_id($ww['expires_at'], true)) ?></div>
                  <?php endif; ?>
                </td>
                <td class="small">
                  <div class="fw-semibold text-danger"><?= e($ww['headline']) ?></div>
                  <div class="text-muted" style="font-size:0.78rem;"><?= e(mb_strimwidth((string) ($ww['description'] ?? ''), 0, 220, '...')) ?></div>
                </td>
                <td class="small text-nowrap">
                  <?php if (!empty($ww['alert_sent']) && !empty($ww['sent_at'])): ?>
                    <span class="badge bg-success-subtle text-success"><i class="fa-brands fa-whatsapp me-1"></i>Terkirim</span>
                  <?php else: ?>
                    <span class="badge bg-light text-muted border">Belum Dikirim</span>
                  <?php endif; ?>
                </td>
                <td class="text-end text-nowrap">
                  <form method="POST" action="<?= e(url('/bmkg-alert/weather/' . $ww['id'] . '/send')) ?>" class="d-inline">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-outline-success btn-sm py-0 px-2" title="Kirim Alert Cuaca Ini ke WA"><i class="fa-brands fa-whatsapp"></i></button>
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
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  var savedTab = window.location.hash || sessionStorage.getItem('bmkg_active_tab');
  if (savedTab) {
    var btn = document.querySelector('#bmkgMainTabs button[data-bs-target="' + savedTab + '"]');
    if (btn && window.bootstrap) {
      new bootstrap.Tab(btn).show();
    }
  }
  document.querySelectorAll('#bmkgMainTabs button[data-bs-toggle="pill"]').forEach(function (el) {
    el.addEventListener('shown.bs.tab', function (ev) {
      var target = ev.target.getAttribute('data-bs-target');
      if (target) {
        sessionStorage.setItem('bmkg_active_tab', target);
      }
    });
  });
});
</script>
