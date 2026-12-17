<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <div>
    <h4 class="fw-bold mb-1"><i class="fa-solid fa-house-crack text-danger me-2"></i>Alert Gempa Bumi Real-Time BMKG</h4>
    <p class="text-muted small mb-0">
      Pemantauan real-time resmi dari <code>data.bmkg.go.id</code> &amp; auto-broadcast peringatan dini ke Grup WhatsApp pilihan
      <?php if (!empty($lastPoll)): ?>
        &bull; Cek terakhir: <strong><?= e(format_date_id($lastPoll, true)) ?></strong>
      <?php endif; ?>
    </p>
  </div>
  <div class="d-flex align-items-center gap-2">
    <span class="badge bg-<?= !empty($config['enabled']) ? 'success' : 'secondary' ?> px-3 py-2">
      <?= !empty($config['enabled']) ? 'Auto-Alert AKTIF' : 'Auto-Alert NONAKTIF' ?>
    </span>
    <form method="POST" action="<?= e(url('/bmkg-alert/poll')) ?>" class="d-inline">
      <?= csrf_field() ?>
      <button type="submit" class="btn btn-pmi btn-sm"><i class="fa-solid fa-rotate me-1"></i>Cek BMKG Sekarang</button>
    </form>
  </div>
</div>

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

  <!-- Config Form -->
  <div class="col-lg-7">
    <form method="POST" action="<?= e(url('/bmkg-alert/config')) ?>" class="card-enterprise p-3 h-100">
      <?= csrf_field() ?>
      <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
        <h6 class="fw-bold mb-0"><i class="fa-solid fa-sliders text-primary me-2"></i>Pengaturan Auto-Alert Grup WhatsApp</h6>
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
        <label class="form-label small fw-semibold mb-1"><i class="fa-brands fa-whatsapp text-success me-1"></i>Pilih Grup WhatsApp Tujuan Alert (bisa lebih dari 1)</label>
        <div class="border rounded p-2 bg-body-tertiary" style="max-height:130px;overflow:auto;">
          <?php $selJids = $config['group_jids'] ?? []; ?>
          <?php foreach (($waGroups ?? []) as $wg): ?>
            <label class="form-check small mb-1">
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
        <strong>Cron Real-Time (aaPanel — Every 1 Minute):</strong><br>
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
