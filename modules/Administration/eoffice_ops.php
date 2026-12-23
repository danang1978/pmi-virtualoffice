<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <div>
    <h4 class="fw-bold mb-1"><i class="fa-solid fa-building-shield text-danger me-2"></i>Monitoring E-Office — Surat Hari Ini &amp; Notifikasi Kendaraan</h4>
    <p class="text-muted small mb-0">
      Data langsung dari <code>office.pmi-jateng.or.id</code> (Surat Masuk, Surat Keluar hari ini, dan alert WA otomatis setiap kendaraan digunakan)
    </p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a href="https://office.pmi-jateng.or.id" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-arrow-up-right-from-square me-1"></i>Buka E-Office PMI Jateng</a>
    <form method="POST" action="<?= e(url('/eoffice-ops/vehicles/poll')) ?>" class="d-inline">
      <?= csrf_field() ?>
      <button type="submit" class="btn btn-pmi btn-sm"><i class="fa-solid fa-rotate me-1"></i>Cek Kendaraan E-Office Sekarang</button>
    </form>
  </div>
</div>

<!-- KPI Summary -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3">
    <div class="card-enterprise p-3">
      <div class="kpi-label">Surat Masuk Hari Ini</div>
      <div class="kpi-value text-primary"><?= count($letters['incoming'] ?? []) ?></div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card-enterprise p-3">
      <div class="kpi-label">Surat Keluar Hari Ini</div>
      <div class="kpi-value text-danger"><?= count($letters['outgoing'] ?? []) ?></div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card-enterprise p-3">
      <div class="kpi-label">Presensi Hadir Hari Ini</div>
      <div class="kpi-value text-success"><?= count($attendance['rows'] ?? []) ?></div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card-enterprise p-3">
      <div class="kpi-label">Notifikasi WA Otomatis</div>
      <div class="kpi-value fs-6 mt-1">
        <span class="badge bg-<?= !empty($vehicleConfig['enabled']) ? 'success' : 'secondary' ?>">Kendaraan: <?= !empty($vehicleConfig['enabled']) ? 'ON' : 'OFF' ?></span>
        <span class="badge bg-<?= !empty($vehicleConfig['letter_enabled']) ? 'primary' : 'secondary' ?>">Surat: <?= !empty($vehicleConfig['letter_enabled']) ? 'ON' : 'OFF' ?></span>
      </div>
    </div>
  </div>
</div>

<!-- Surat Masuk & Keluar Hari Ini -->
<div class="row g-3 mb-4">
  <div class="col-lg-6">
    <div class="card-enterprise p-3 h-100">
      <h6 class="fw-bold mb-3"><i class="fa-solid fa-inbox text-primary me-2"></i>Surat Masuk Hari Ini (<?= date('d M Y') ?>)</h6>
      <?php if (empty($letters['incoming'])): ?>
        <div class="small text-muted py-3 text-center">Belum ada surat masuk tercatat hari ini di E-Office.</div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-sm table-hover align-middle mb-0">
            <thead><tr><th>No. Surat</th><th>Pengirim</th><th>Perihal</th><th class="text-end">Detail</th></tr></thead>
            <tbody>
              <?php foreach ($letters['incoming'] as $in): ?>
              <tr>
                <td class="small text-nowrap fw-semibold"><?= e((string) ($in['letter_number'] ?? '-')) ?></td>
                <td class="small"><?= e((string) ($in['sender'] ?? '-')) ?></td>
                <td class="small"><?= e((string) ($in['subject'] ?? '-')) ?></td>
                <td class="text-end text-nowrap"><a href="https://office.pmi-jateng.or.id" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm py-0 px-2" title="Buka detail di E-Office"><i class="fa-solid fa-arrow-up-right-from-square"></i></a></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card-enterprise p-3 h-100">
      <h6 class="fw-bold mb-3"><i class="fa-solid fa-paper-plane text-danger me-2"></i>Surat Keluar Hari Ini (<?= date('d M Y') ?>)</h6>
      <?php if (empty($letters['outgoing'])): ?>
        <div class="small text-muted py-3 text-center">Belum ada surat keluar tercatat hari ini di E-Office.</div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-sm table-hover align-middle mb-0">
            <thead><tr><th>No. Surat</th><th>Tujuan</th><th>Perihal</th><th class="text-end">Detail</th></tr></thead>
            <tbody>
              <?php foreach ($letters['outgoing'] as $out): ?>
              <tr>
                <td class="small text-nowrap fw-semibold"><?= e((string) ($out['letter_number'] ?? '-')) ?></td>
                <td class="small">
                  <?= e((string) ($out['recipient'] ?? '-')) ?>
                  <?php if (!empty($out['delivery_method']) && $out['delivery_method'] !== '-'): ?>
                    <div><span class="badge bg-info-subtle text-dark"><?= e((string) $out['delivery_method']) ?></span></div>
                  <?php endif; ?>
                </td>
                <td class="small"><?= e((string) ($out['subject'] ?? '-')) ?></td>
                <td class="text-end text-nowrap"><a href="https://office.pmi-jateng.or.id" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm py-0 px-2" title="Buka detail di E-Office"><i class="fa-solid fa-arrow-up-right-from-square"></i></a></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Presensi Hari Ini (Hadir di Kantor, Dinas Luar (DL), & Belum Presensi) -->
<div class="row g-3 mb-4">
  <div class="col-lg-5">
    <div class="card-enterprise p-3 h-100">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0"><i class="fa-solid fa-user-check text-success me-2"></i>Hadir di Kantor (<?= count($attendance['rows'] ?? []) ?>)</h6>
        <a href="https://office.pmi-jateng.or.id" target="_blank" rel="noopener" class="small text-decoration-none">Detail <i class="fa-solid fa-arrow-up-right-from-square ms-1"></i></a>
      </div>
      <?php if (empty($attendance['rows'])): ?>
        <div class="small text-muted py-3 text-center">Belum ada pegawai hadir di kantor hari ini.</div>
      <?php else: ?>
        <div class="table-responsive" style="max-height:260px;overflow:auto;">
          <table class="table table-sm table-hover align-middle mb-0">
            <thead><tr><th>Nama</th><th class="text-center">Masuk</th><th class="text-center">Pulang</th><th>Status</th></tr></thead>
            <tbody>
              <?php foreach ($attendance['rows'] as $ar): ?>
              <?php
                $jIn = preg_match('/(\d{2}:\d{2})/', (string) ($ar['check_in'] ?? ''), $m1) ? $m1[1] : '-';
                $jOut = preg_match('/(\d{2}:\d{2})/', (string) ($ar['check_out'] ?? ''), $m2) ? $m2[1] : '-';
              ?>
              <tr>
                <td class="small fw-semibold"><?= e((string) ($ar['emp_name'] ?? '-')) ?></td>
                <td class="small text-center"><span class="badge bg-success-subtle text-success"><?= e($jIn) ?></span></td>
                <td class="small text-center"><span class="badge bg-<?= $jOut !== '-' ? 'primary-subtle text-primary' : 'light text-muted border' ?>"><?= e($jOut) ?></span></td>
                <td class="small"><?= e((string) ($ar['status'] ?? 'Hadir')) ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="col-lg-3">
    <div class="card-enterprise p-3 h-100">
      <h6 class="fw-bold mb-3"><i class="fa-solid fa-briefcase text-info me-2"></i>Dinas Luar / DL (<?= count($attendance['dl'] ?? []) ?>)</h6>
      <?php if (empty($attendance['dl'])): ?>
        <div class="small text-muted py-3 text-center">Tidak ada Dinas Luar hari ini.</div>
      <?php else: ?>
        <div class="table-responsive" style="max-height:260px;overflow:auto;">
          <table class="table table-sm table-hover align-middle mb-0">
            <thead><tr><th>Nama &amp; Tujuan / Acara</th></tr></thead>
            <tbody>
              <?php foreach ($attendance['dl'] as $dl): ?>
              <tr>
                <td class="small">
                  <div class="fw-semibold"><?= e((string) ($dl['emp_name'] ?? '-')) ?></div>
                  <?php if (!empty($dl['destination'])): ?>
                    <div class="text-primary" style="font-size:0.75rem;"><i class="fa-solid fa-location-dot me-1"></i><?= e((string) $dl['destination']) ?></div>
                  <?php endif; ?>
                  <?php if (!empty($dl['event_name'])): ?>
                    <div class="text-muted" style="font-size:0.74rem;"><?= e(mb_strimwidth((string) $dl['event_name'], 0, 80, '...')) ?></div>
                  <?php endif; ?>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="card-enterprise p-3 h-100">
      <h6 class="fw-bold mb-3"><i class="fa-solid fa-user-xmark text-warning me-2"></i>Belum / Tidak Presensi (<?= count($attendance['absent'] ?? []) ?>)</h6>
      <?php if (empty($attendance['absent'])): ?>
        <div class="small text-success py-3 text-center"><i class="fa-solid fa-circle-check me-1"></i>Semua pegawai aktif sudah presensi / DL hari ini!</div>
      <?php else: ?>
        <div class="table-responsive" style="max-height:260px;overflow:auto;">
          <table class="table table-sm table-hover align-middle mb-0">
            <thead><tr><th>Nama Pegawai</th><th>Jabatan</th></tr></thead>
            <tbody>
              <?php foreach ($attendance['absent'] as $ab): ?>
              <tr>
                <td class="small fw-semibold"><?= e((string) ($ab['name'] ?? '-')) ?></td>
                <td class="small text-muted"><?= e((string) (($ab['position'] ?? '') ?: ($ab['bagian_name'] ?? '-'))) ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Data Dinas Luar (DL) — Tujuan & Acara (E-Office) -->
<div class="card-enterprise p-3 mb-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <h6 class="fw-bold mb-0">
      <i class="fa-solid fa-suitcase-rolling text-info me-2"></i>Data Dinas Luar (DL) — Tujuan &amp; Acara (E-Office)
      <span class="badge bg-info-subtle text-dark ms-1"><?= count($businessTrips['today'] ?? []) ?> Hari Ini</span>
      <span class="badge bg-primary-subtle text-primary ms-1"><?= count($businessTrips['upcoming'] ?? []) ?> Akan Datang</span>
    </h6>
    <a href="https://office.pmi-jateng.or.id" target="_blank" rel="noopener" class="small text-decoration-none">Buka di E-Office <i class="fa-solid fa-arrow-up-right-from-square ms-1"></i></a>
  </div>
  <?php if (empty($businessTrips['all'])): ?>
    <div class="small text-muted py-3 text-center">Belum ada data Dinas Luar tercatat dalam 14 hari terakhir di E-Office.</div>
  <?php else: ?>
    <div class="table-responsive" style="max-height:360px;overflow:auto;">
      <table class="table table-sm table-hover align-middle mb-0">
        <thead>
          <tr>
            <th>Tanggal</th>
            <th>Personil / Peserta</th>
            <th>Tujuan</th>
            <th>Acara / Kegiatan</th>
            <th>Status</th>
            <th class="text-end">Detail</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($businessTrips['all'] as $bt): ?>
          <?php
            $tglStr = ($bt['start_date'] === $bt['end_date'] || empty($bt['end_date']))
              ? format_date_id($bt['start_date'])
              : format_date_id($bt['start_date']) . ' – ' . format_date_id($bt['end_date']);
            $phase = $bt['phase'] ?? 'past';
            $phaseBadge = $phase === 'today' ? 'bg-success' : ($phase === 'upcoming' ? 'bg-primary' : 'bg-secondary');
            $phaseLabel = $phase === 'today' ? 'Berlangsung' : ($phase === 'upcoming' ? 'Akan Datang' : 'Selesai');
          ?>
          <tr>
            <td class="small text-nowrap"><?= e($tglStr) ?></td>
            <td class="small">
              <?php if (!empty($bt['member_names'])): ?>
                <?php foreach ($bt['member_names'] as $mn): ?>
                  <span class="badge bg-light text-dark border mb-1"><?= e($mn) ?></span>
                <?php endforeach; ?>
              <?php else: ?>
                <span class="text-muted">-</span>
              <?php endif; ?>
            </td>
            <td class="small fw-semibold text-primary">
              <i class="fa-solid fa-location-dot me-1"></i><?= e((string) ($bt['destination'] ?? '-')) ?>
            </td>
            <td class="small">
              <div class="fw-semibold"><?= e((string) ($bt['event_name'] ?? '-')) ?></div>
              <?php if (!empty($bt['nomor_st'])): ?>
                <div class="text-muted" style="font-size:0.74rem;">No. ST: <?= e((string) $bt['nomor_st']) ?></div>
              <?php endif; ?>
            </td>
            <td><span class="badge <?= $phaseBadge ?>"><?= $phaseLabel ?></span></td>
            <td class="text-end text-nowrap">
              <a href="https://office.pmi-jateng.or.id" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm py-0 px-2" title="Buka detail di E-Office"><i class="fa-solid fa-arrow-up-right-from-square"></i></a>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<!-- Pengaturan Notifikasi WA Penggunaan Kendaraan -->
<div class="row g-3 mb-4">
  <div class="col-lg-5">
    <form method="POST" action="<?= e(url('/eoffice-ops/vehicles/config')) ?>" class="card-enterprise p-3 h-100">
      <?= csrf_field() ?>
      <div class="mb-3 pb-2 border-bottom">
        <h6 class="fw-bold mb-2"><i class="fa-solid fa-bell text-success me-2"></i>Notifikasi WA Otomatis (Kendaraan &amp; Surat E-Office)</h6>
        <div class="d-flex flex-wrap gap-3 mb-2">
          <div class="form-check form-switch mb-0">
            <input class="form-check-input" type="checkbox" name="vehicle_alert_enabled" id="vehEnabled" <?= !empty($vehicleConfig['enabled']) ? 'checked' : '' ?>>
            <label class="form-check-label small fw-bold" for="vehEnabled">Pemakaian Kendaraan</label>
          </div>
          <div class="form-check form-switch mb-0">
            <input class="form-check-input" type="checkbox" name="vehicle_return_alert_enabled" id="vehRetEnabled" <?= !empty($vehicleConfig['return_enabled']) ? 'checked' : '' ?>>
            <label class="form-check-label small fw-bold" for="vehRetEnabled">Pengembalian Kendaraan</label>
          </div>
          <div class="form-check form-switch mb-0">
            <input class="form-check-input" type="checkbox" name="letter_alert_enabled" id="letEnabled" <?= !empty($vehicleConfig['letter_enabled']) ? 'checked' : '' ?>>
            <label class="form-check-label small fw-bold" for="letEnabled">Surat Masuk &amp; Keluar Baru</label>
          </div>
        </div>
        <div class="row g-2 align-items-center bg-body-tertiary rounded p-2 border">
          <div class="col-7">
            <div class="form-check form-switch mb-0">
              <input class="form-check-input" type="checkbox" name="vehicle_recap_enabled" id="vehRecapEn" <?= !empty($vehicleConfig['recap_enabled']) ? 'checked' : '' ?>>
              <label class="form-check-label small fw-bold" for="vehRecapEn">Rekap Kendaraan Harian Otomatis</label>
            </div>
          </div>
          <div class="col-5">
            <input type="time" name="vehicle_recap_time" class="form-control form-control-sm" value="<?= e((string) ($vehicleConfig['recap_time'] ?? '17:00')) ?>" title="Jam kirim rekap kendaraan harian (WIB)">
          </div>
        </div>
      </div>

      <div class="mb-2">
        <label class="form-label small fw-semibold mb-1"><i class="fa-brands fa-whatsapp text-success me-1"></i>Kirim ke Grup WA Tertentu (bisa lebih dari 1)</label>
        <div class="border rounded p-2 bg-body-tertiary" style="max-height:130px;overflow:auto;">
          <?php $selJids = $vehicleConfig['group_jids'] ?? []; ?>
          <?php foreach (($waGroups ?? []) as $wg): ?>
            <label class="form-check small mb-1">
              <input class="form-check-input" type="checkbox" name="vehicle_alert_group_jids[]" value="<?= e($wg['jid']) ?>" <?= in_array($wg['jid'], $selJids, true) ? 'checked' : '' ?>>
              <span class="fw-semibold"><?= e($wg['name']) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="mb-2">
        <label class="form-label small fw-semibold mb-1">JID Grup Tambahan Manual (opsional)</label>
        <input type="text" name="vehicle_alert_group_jids_manual" class="form-control form-control-sm" placeholder="120363xxxx@g.us">
      </div>

      <div class="mb-3">
        <label class="form-label small fw-semibold mb-1"><i class="fa-solid fa-phone text-primary me-1"></i>Kirim ke Nomor-Nomor WA Tertentu (pisahkan koma/baris)</label>
        <textarea name="vehicle_alert_phones" rows="2" class="form-control form-control-sm" placeholder="cth: 08123456789, 62818296667"><?= e($vehicleConfig['phones_raw'] ?? '') ?></textarea>
      </div>

      <div class="d-flex gap-2 mb-2">
        <button type="submit" class="btn btn-pmi btn-sm flex-grow-1"><i class="fa-solid fa-floppy-disk me-1"></i>Simpan Pengaturan</button>
        <button type="submit" formaction="<?= e(url('/eoffice-ops/vehicles/recap/send')) ?>" class="btn btn-outline-success btn-sm" title="Kirim Laporan Rekap Kendaraan Hari Ini ke WA Sekarang"><i class="fa-solid fa-chart-column me-1"></i>Kirim Rekap Sekarang</button>
      </div>

      <div class="alert alert-light border py-2 px-2 mb-0" style="font-size:0.72rem;">
        <strong>Cron aaPanel (Every 2 Minutes):</strong><br>
        <code>php /www/wwwroot/virtualoffice.pmi-jateng.or.id/cron/sync_eoffice_vehicles.php</code>
      </div>
    </form>
  </div>

  <!-- Kendaraan Sedang Digunakan / Belum Kembali -->
  <div class="col-lg-7">
    <div class="card-enterprise p-3 h-100">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0"><i class="fa-solid fa-car-side text-primary me-2"></i>Kendaraan Sedang Digunakan / Belum Kembali (<?= count($vehicles ?? []) ?>)</h6>
        <?php if (!empty($vehicleConfig['last_poll'])): ?>
          <span class="text-muted" style="font-size:0.72rem;">Cek terakhir: <?= e(format_date_id($vehicleConfig['last_poll'], true)) ?></span>
        <?php endif; ?>
      </div>
      <?php if (empty($vehicles)): ?>
        <div class="empty-state py-4 text-success"><i class="fa-solid fa-circle-check"></i><div class="small">Saat ini tidak ada kendaraan yang sedang digunakan / belum kembali (semua kendaraan di markas).</div></div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-sm table-hover align-middle mb-0">
            <thead><tr><th>Kendaraan</th><th>Digunakan Oleh</th><th>Acara / Keperluan &amp; Tujuan</th><th>Waktu</th><th>WA</th><th class="text-end">Aksi</th></tr></thead>
            <tbody>
              <?php foreach ($vehicles as $v): ?>
              <tr>
                <td class="small">
                  <div class="fw-semibold"><?= e($v['vehicle_name']) ?></div>
                  <code style="font-size:0.72rem;"><?= e($v['license_plate'] ?: '-') ?></code>
                </td>
                <td class="small fw-semibold"><?= e($v['borrower_name'] ?: '-') ?></td>
                <td class="small">
                  <div class="fw-semibold"><?= e((string) ($v['purpose'] ?: '-')) ?></div>
                  <div class="text-primary" style="font-size:0.74rem;"><i class="fa-solid fa-location-dot me-1"></i><?= e($v['destination'] ?: '-') ?></div>
                </td>
                <td class="small text-nowrap">
                  <?= e($v['start_datetime'] ?: '-') ?>
                  <div><span class="badge bg-info-subtle text-dark"><?= e($v['loan_status'] ?: '-') ?></span></div>
                </td>
                <td class="small">
                  <?php if (!empty($v['alert_sent']) && !empty($v['sent_at'])): ?>
                    <span class="badge bg-success-subtle text-success">Terkirim</span>
                  <?php else: ?>
                    <span class="badge bg-light text-muted border">-</span>
                  <?php endif; ?>
                </td>
                <td class="text-end text-nowrap">
                  <a href="https://office.pmi-jateng.or.id" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm py-0 px-2 me-1" title="Lihat Detail di E-Office"><i class="fa-solid fa-arrow-up-right-from-square"></i></a>
                  <form method="POST" action="<?= e(url('/eoffice-ops/vehicles/' . $v['id'] . '/send')) ?>" class="d-inline">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-outline-success btn-sm py-0 px-2" title="Kirim Notifikasi WA Penggunaan Kendaraan Ini"><i class="fa-brands fa-whatsapp"></i></button>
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

<!-- Pengajuan Pengadaan & Kasbon (E-Office) + Notifikasi WA Terpisah -->
<div class="row g-3 mb-4">
  <div class="col-lg-5">
    <form method="POST" action="<?= e(url('/eoffice-ops/finance/config')) ?>" class="card-enterprise p-3 h-100">
      <?= csrf_field() ?>
      <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
        <h6 class="fw-bold mb-0"><i class="fa-solid fa-money-check-dollar text-danger me-2"></i>Notif WA Pengadaan &amp; Kasbon</h6>
        <div class="form-check form-switch mb-0">
          <input class="form-check-input" type="checkbox" name="finance_alert_enabled" id="finAlertEn" <?= !empty($financeConfig['enabled']) ? 'checked' : '' ?>>
          <label class="form-check-label small fw-bold" for="finAlertEn">Aktifkan</label>
        </div>
      </div>

      <div class="mb-2">
        <label class="form-label small fw-semibold mb-1"><i class="fa-brands fa-whatsapp text-success me-1"></i>Kirim ke Grup WA Tertentu (bisa lebih dari 1)</label>
        <div class="border rounded p-2 bg-body-tertiary" style="max-height:130px;overflow:auto;">
          <?php $selFinJids = $financeConfig['group_jids'] ?? []; ?>
          <?php foreach (($waGroups ?? []) as $wg): ?>
            <label class="form-check small mb-1" style="cursor:pointer;">
              <input class="form-check-input" type="checkbox" name="finance_alert_group_jids[]" value="<?= e($wg['jid']) ?>" <?= in_array($wg['jid'], $selFinJids, true) ? 'checked' : '' ?>>
              <span class="fw-semibold"><?= e($wg['name']) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="mb-2">
        <label class="form-label small fw-semibold mb-1">JID Grup Tambahan Manual (opsional)</label>
        <input type="text" name="finance_alert_group_jids_manual" class="form-control form-control-sm" placeholder="120363xxxx@g.us">
      </div>

      <div class="mb-3">
        <label class="form-label small fw-semibold mb-1"><i class="fa-solid fa-phone text-primary me-1"></i>Kirim ke Nomor-Nomor WA Tertentu (misal Kabag / Keuangan / Bendahara)</label>
        <textarea name="finance_alert_phones" rows="2" class="form-control form-control-sm" placeholder="cth: 08123456789, 62818296667"><?= e($financeConfig['phones_raw'] ?? '') ?></textarea>
      </div>

      <button type="submit" class="btn btn-pmi btn-sm w-100"><i class="fa-solid fa-floppy-disk me-1"></i>Simpan Pengaturan Notif Pengadaan &amp; Kasbon</button>
    </form>
  </div>

  <div class="col-lg-7">
    <div class="card-enterprise p-3 h-100">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0"><i class="fa-solid fa-cart-shopping text-danger me-2"></i>Pengajuan Pengadaan &amp; Kasbon Terbaru (E-Office)</h6>
        <a href="https://office.pmi-jateng.or.id" target="_blank" rel="noopener" class="small text-decoration-none">Buka E-Office <i class="fa-solid fa-arrow-up-right-from-square ms-1"></i></a>
      </div>
      <?php if (empty($financeAlerts)): ?>
        <div class="empty-state py-4"><i class="fa-solid fa-file-invoice-dollar"></i><div class="small">Belum ada catatan pengajuan pengadaan atau kasbon dari E-Office.</div></div>
      <?php else: ?>
        <div class="table-responsive" style="max-height:360px;overflow:auto;">
          <table class="table table-sm table-hover align-middle mb-0">
            <thead><tr><th>Jenis &amp; Nomor</th><th>Pemohon &amp; Perihal</th><th>Nominal</th><th>Status</th><th>WA</th><th class="text-end">Aksi</th></tr></thead>
            <tbody>
              <?php foreach ($financeAlerts as $fa): ?>
              <tr>
                <td class="text-nowrap">
                  <span class="badge bg-<?= $fa['req_type'] === 'pengadaan' ? 'danger' : 'warning text-dark' ?> text-uppercase"><?= e($fa['req_type']) ?></span>
                  <div class="text-muted" style="font-size:0.78rem;"><?= e($fa['ref_number'] ?: '-') ?></div>
                </td>
                <td>
                  <div class="fw-semibold"><?= e($fa['requester_name'] ?: '-') ?></div>
                  <div class="text-muted"><?= e($fa['title'] ?: '-') ?></div>
                </td>
                <td class="fw-semibold text-nowrap">Rp <?= number_format((float) $fa['amount'], 0, ',', '.') ?></td>
                <td><span class="badge bg-info-subtle text-dark text-uppercase"><?= e(str_replace('_', ' ', (string) ($fa['req_status'] ?: '-'))) ?></span></td>
                <td>
                  <?php if (!empty($fa['alert_sent']) && !empty($fa['sent_at'])): ?>
                    <span class="badge bg-success-subtle text-success">Terkirim</span>
                  <?php else: ?>
                    <span class="badge bg-light text-muted border">-</span>
                  <?php endif; ?>
                </td>
                <td class="text-end text-nowrap">
                  <form method="POST" action="<?= e(url('/eoffice-ops/finance/' . $fa['id'] . '/send')) ?>" class="d-inline">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-outline-success btn-sm py-0 px-2" title="Kirim Notifikasi WA Pengajuan Ini"><i class="fa-brands fa-whatsapp"></i></button>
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
