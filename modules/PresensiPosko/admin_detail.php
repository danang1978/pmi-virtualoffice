<?php
use App\Services\PresensiPoskoService;

$canManage = can('admin_office.manage');
?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">

<div class="d-flex justify-content-between align-items-center mb-3">
  <div>
    <h5 class="fw-bold mb-0"><i class="fa-solid fa-map-location-dot text-danger me-2"></i>Detail Presensi #<?= (int) $log['id'] ?> — <?= e($log['snapshot_nama']) ?></h5>
    <div class="text-muted small"><?= e(format_date_id((string) $log['tanggal_presensi'])) ?> &bull; Status: <strong><?= e($log['status']) ?></strong></div>
  </div>
  <a href="<?= e(url('/presensi-posko')) ?>" class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-arrow-left me-1"></i>Kembali</a>
</div>

<div class="row g-3 mb-4">
  <div class="col-lg-5">
    <div class="card-enterprise p-3 mb-3">
      <h6 class="fw-bold mb-3"><i class="fa-solid fa-id-badge text-danger me-2"></i>Identitas &amp; Ringkasan Piket</h6>
      <table class="table table-sm mb-0" style="font-size:0.86rem;">
        <tr><th class="text-muted" style="width:140px;">Nama Petugas</th><td class="fw-semibold"><?= e($log['snapshot_nama']) ?></td></tr>
        <tr><th class="text-muted">Unit / Jabatan</th><td><?= e($log['snapshot_unit'] ?: '-') ?></td></tr>
        <tr><th class="text-muted">No. WhatsApp</th><td class="font-monospace"><?= e($log['snapshot_phone_wa'] ?: '-') ?></td></tr>
        <tr><th class="text-muted">Tanggal</th><td><?= e(format_date_id((string) $log['tanggal_presensi'])) ?></td></tr>
        <tr><th class="text-muted">Durasi Piket</th><td class="fw-bold text-primary"><?= e(PresensiPoskoService::formatDuration($log['duration_seconds'] !== null ? (int) $log['duration_seconds'] : null)) ?></td></tr>
        <tr><th class="text-muted">Status</th><td><span class="badge bg-dark"><?= e($log['status']) ?></span></td></tr>
        <?php if (!empty($log['anomaly_notes'])): ?>
          <tr><th class="text-danger">Anomali GPS</th><td class="text-danger small"><?= e($log['anomaly_notes']) ?></td></tr>
        <?php endif; ?>
        <?php if (!empty($log['corrected_at'])): ?>
          <tr>
            <th class="text-warning">Koreksi Terakhir</th>
            <td class="small">
              Oleh <strong><?= e($log['corrected_by_name'] ?: 'Admin') ?></strong> pada <?= e($log['corrected_at']) ?><br>
              Alasan: <em><?= e($log['correction_reason']) ?></em>
            </td>
          </tr>
        <?php endif; ?>
      </table>
    </div>

    <div class="card-enterprise p-3 mb-3">
      <h6 class="fw-bold mb-2 text-success"><i class="fa-solid fa-right-to-bracket me-2"></i>Data Check-In</h6>
      <div class="small">
        <div><strong>Waktu:</strong> <?= e($log['checkin_at'] ?: '-') ?> WIB</div>
        <div><strong>Koordinat:</strong> <span class="font-monospace"><?= e(($log['checkin_latitude'] ?? '-') . ', ' . ($log['checkin_longitude'] ?? '-')) ?></span></div>
        <div><strong>Akurasi GPS:</strong> <?= $log['checkin_accuracy'] !== null ? number_format((float) $log['checkin_accuracy'], 1) . ' m' : '-' ?> &bull; <strong>Jarak Posko:</strong> <?= $log['checkin_distance'] !== null ? number_format((float) $log['checkin_distance'], 1) . ' m' : '-' ?></div>
        <div><strong>Alamat:</strong> <?= e($log['checkin_address'] ?: '-') ?></div>
      </div>
      <hr class="my-2">
      <h6 class="fw-bold mb-2 text-primary"><i class="fa-solid fa-right-from-bracket me-2"></i>Data Check-Out</h6>
      <div class="small">
        <div><strong>Waktu:</strong> <?= e($log['checkout_at'] ? $log['checkout_at'] . ' WIB' : 'Belum Check-Out') ?></div>
        <div><strong>Koordinat:</strong> <span class="font-monospace"><?= e(($log['checkout_latitude'] ?? '-') . ', ' . ($log['checkout_longitude'] ?? '-')) ?></span></div>
        <div><strong>Akurasi GPS:</strong> <?= $log['checkout_accuracy'] !== null ? number_format((float) $log['checkout_accuracy'], 1) . ' m' : '-' ?> &bull; <strong>Jarak Posko:</strong> <?= $log['checkout_distance'] !== null ? number_format((float) $log['checkout_distance'], 1) . ' m' : '-' ?></div>
        <div><strong>Alamat:</strong> <?= e($log['checkout_address'] ?: '-') ?></div>
      </div>
    </div>

    <?php if ($canManage): ?>
    <form method="POST" action="<?= e(url('/presensi-posko/' . (int) $log['id'] . '/correct')) ?>" class="card-enterprise p-3">
      <?= csrf_field() ?>
      <h6 class="fw-bold mb-2 text-warning"><i class="fa-solid fa-pen-to-square me-2"></i>Koreksi Data Presensi (Administrator)</h6>
      <div class="row g-2 mb-2">
        <div class="col-6">
          <label class="form-label small fw-semibold">Jam Check-In (HH:MM)</label>
          <input type="text" name="checkin_at" class="form-control form-control-sm" value="<?= e($log['checkin_at'] ? substr((string) $log['checkin_at'], 11, 5) : '') ?>" placeholder="08:00">
        </div>
        <div class="col-6">
          <label class="form-label small fw-semibold">Jam Check-Out (HH:MM)</label>
          <input type="text" name="checkout_at" class="form-control form-control-sm" value="<?= e($log['checkout_at'] ? substr((string) $log['checkout_at'], 11, 5) : '') ?>" placeholder="16:00">
        </div>
      </div>
      <div class="mb-2">
        <label class="form-label small fw-semibold">Status Presensi</label>
        <select name="status" class="form-select form-select-sm">
          <?php foreach (['SEDANG_BERTUGAS', 'SELESAI', 'TERLAMBAT', 'PERLU_VERIFIKASI'] as $st): ?>
            <option value="<?= $st ?>" <?= $log['status'] === $st ? 'selected' : '' ?>><?= $st ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="mb-2">
        <label class="form-label small fw-semibold">Alasan Koreksi (Wajib)</label>
        <textarea name="correction_reason" rows="2" class="form-control form-control-sm" required placeholder="Contoh: Petugas lupa check-out saat pergantian shift malam"></textarea>
      </div>
      <button type="submit" class="btn btn-warning btn-sm fw-semibold w-100"><i class="fa-solid fa-floppy-disk me-1"></i>Simpan Koreksi &amp; Catat Audit Log</button>
    </form>
    <?php endif; ?>
  </div>

  <div class="col-lg-7">
    <div class="card-enterprise p-3 mb-3">
      <h6 class="fw-bold mb-2"><i class="fa-solid fa-map text-danger me-2"></i>Peta Lokasi Posko, Radius Geofencing, Check-In &amp; Check-Out</h6>
      <div id="detailPresensiMap" style="height:380px;border-radius:12px;border:1px solid #cbd5e1;"></div>
      <div class="small text-muted mt-2">
        <span class="badge bg-danger me-1">Merah</span> Titik Posko &amp; Radius (<?= (int) $settings['radius_meter'] ?>m) &bull;
        <span class="badge bg-success me-1">Hijau</span> Check-In &bull;
        <span class="badge bg-primary">Biru</span> Check-Out
      </div>
    </div>

    <div class="card-enterprise p-3">
      <h6 class="fw-bold mb-2"><i class="fa-solid fa-clock-rotate-left text-danger me-2"></i>Riwayat Perubahan / Koreksi Data</h6>
      <?php if (empty($history)): ?>
        <div class="small text-muted">Belum ada riwayat koreksi pada catatan presensi ini.</div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-sm table-striped mb-0" style="font-size:0.82rem;">
            <thead><tr><th>Waktu</th><th>Admin</th><th>Deskripsi</th></tr></thead>
            <tbody>
              <?php foreach ($history as $h): ?>
              <tr>
                <td class="text-nowrap"><?= e($h['created_at']) ?></td>
                <td class="fw-semibold"><?= e($h['user_name']) ?></td>
                <td><?= e($h['description']) ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  if (!window.L) return;
  var pLat = <?= (float) $settings['latitude'] ?>;
  var pLng = <?= (float) $settings['longitude'] ?>;
  var rad = <?= (int) $settings['radius_meter'] ?>;

  var map = L.map('detailPresensiMap').setView([pLat, pLng], 17);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '&copy; OpenStreetMap'
  }).addTo(map);

  var bounds = [[pLat, pLng]];
  L.circleMarker([pLat, pLng], { radius: 9, color: '#fff', weight: 2, fillColor: '#D71920', fillOpacity: 1 })
    .addTo(map).bindPopup('<strong><?= e((string) $settings['nama_posko']) ?></strong><br>Titik Pusat Posko');
  L.circle([pLat, pLng], { radius: rad, color: '#D71920', fillOpacity: 0.12 }).addTo(map);

  <?php if (!empty($log['checkin_latitude']) && !empty($log['checkin_longitude'])): ?>
  var inPt = [<?= (float) $log['checkin_latitude'] ?>, <?= (float) $log['checkin_longitude'] ?>];
  bounds.push(inPt);
  L.circleMarker(inPt, { radius: 8, color: '#fff', weight: 2, fillColor: '#16A34A', fillOpacity: 1 })
    .addTo(map).bindPopup('<strong>Check-In</strong><br><?= e((string) $log['checkin_at']) ?> WIB<br>Jarak: <?= number_format((float) $log['checkin_distance'], 1) ?> m');
  <?php endif; ?>

  <?php if (!empty($log['checkout_latitude']) && !empty($log['checkout_longitude'])): ?>
  var outPt = [<?= (float) $log['checkout_latitude'] ?>, <?= (float) $log['checkout_longitude'] ?>];
  bounds.push(outPt);
  L.circleMarker(outPt, { radius: 8, color: '#fff', weight: 2, fillColor: '#2563EB', fillOpacity: 1 })
    .addTo(map).bindPopup('<strong>Check-Out</strong><br><?= e((string) $log['checkout_at']) ?> WIB<br>Jarak: <?= number_format((float) $log['checkout_distance'], 1) ?> m');
  <?php endif; ?>

  if (bounds.length > 1) {
    map.fitBounds(bounds, { padding: [35, 35] });
  }
});
</script>
