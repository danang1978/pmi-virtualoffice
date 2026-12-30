<?php
  $pendingCount = count(array_filter($approvalAlerts ?? [], fn($x) => !empty($x['needs_approval'])));
  $selAppTypes = $approvalConfig['types'] ?? ['cuti', 'ijin', 'perjalanan_dinas', 'pengadaan', 'kasbon'];
  $approvalTypeMeta = [
    'cuti' => ['label' => 'Cuti', 'badge' => 'bg-primary'],
    'ijin' => ['label' => 'Ijin', 'badge' => 'bg-info text-dark'],
    'perjalanan_dinas' => ['label' => 'Perjalanan Dinas', 'badge' => 'bg-success'],
    'pengadaan' => ['label' => 'Pengadaan', 'badge' => 'bg-danger'],
    'kasbon' => ['label' => 'Kasbon', 'badge' => 'bg-warning text-dark'],
  ];
  $totalSuratHariIni = count($letters['incoming'] ?? []) + count($letters['outgoing'] ?? []);
  $taxOverdueCount = count($taxDueData['overdue'] ?? []);
  $taxDueSoonCount = count($taxDueData['due_soon'] ?? []);
  $taxUrgentCount = $taxOverdueCount + $taxDueSoonCount;
  $inspDoneCount = count($inspectionSummary['inspected'] ?? []);
  $inspServCount = count($inspectionSummary['serviced'] ?? []);
  $inspNotDoneCount = count($inspectionSummary['not_inspected'] ?? []);
?>

<style>
  .eops-nav-pills .nav-link {
    font-weight: 600; border-radius: 10px; padding: .55rem 1rem;
    color: var(--text-muted, #475569); border: 1px solid transparent;
  }
  .eops-nav-pills .nav-link.active { background: #D71920; color: #fff; }
  .eops-nav-pills .nav-link:not(.active):hover { background: rgba(215,25,32,.06); color: #D71920; }
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <div>
    <h4 class="fw-bold mb-1"><i class="fa-solid fa-building-shield text-danger me-2"></i>Monitoring E-Office — Approval, Presensi, Kendaraan &amp; Surat</h4>
    <p class="text-muted small mb-0">
      Data langsung dari <code>office.pmi-jateng.or.id</code> &bull; Notifikasi WA otomatis tiap 2 menit via cron server
    </p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a href="https://office.pmi-jateng.or.id" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-arrow-up-right-from-square me-1"></i>Buka E-Office</a>
    <form method="POST" action="<?= e(url('/eoffice-ops/vehicles/poll')) ?>" class="d-inline">
      <?= csrf_field() ?>
      <button type="submit" class="btn btn-pmi btn-sm"><i class="fa-solid fa-rotate me-1"></i>Sinkronkan E-Office Sekarang</button>
    </form>
  </div>
</div>

<!-- KPI Summary Ringkas -->
<div class="row g-3 mb-3">
  <div class="col-6 col-md-3">
    <div class="card-enterprise p-3">
      <div class="kpi-label">Menunggu Approval</div>
      <div class="kpi-value <?= $pendingCount > 0 ? 'text-danger' : 'text-success' ?>"><?= $pendingCount ?></div>
      <div class="text-muted" style="font-size:0.74rem;">Cuti, Ijin, DL, Pengadaan, Kasbon</div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card-enterprise p-3">
      <div class="kpi-label">Presensi Hari Ini</div>
      <div class="kpi-value text-success"><?= count($attendance['rows'] ?? []) ?> <span class="fs-6 text-info fw-normal">/ <?= count($attendance['dl'] ?? []) ?> DL / <?= count($attendance['leaves'] ?? []) ?> Cuti-Izin</span></div>
      <div class="text-muted" style="font-size:0.74rem;">Belum presensi: <?= count($attendance['absent'] ?? []) ?> orang</div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card-enterprise p-3">
      <div class="kpi-label">Surat &amp; Kendaraan</div>
      <div class="kpi-value text-primary"><?= $totalSuratHariIni ?> <span class="fs-6 text-muted fw-normal">surat</span> &bull; <?= count($vehicles ?? []) ?> <span class="fs-6 text-muted fw-normal">mobil</span></div>
      <div class="text-muted" style="font-size:0.74rem;">Masuk: <?= count($letters['incoming'] ?? []) ?> | Keluar: <?= count($letters['outgoing'] ?? []) ?></div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card-enterprise p-3">
      <div class="kpi-label">Status Notifikasi WA</div>
      <div class="d-flex flex-wrap gap-1 mt-1">
        <span class="badge bg-<?= !empty($approvalConfig['enabled']) ? 'danger' : 'secondary' ?>">Approval: <?= !empty($approvalConfig['enabled']) ? 'ON' : 'OFF' ?></span>
        <span class="badge bg-<?= !empty($attendanceRecapConfig['enabled']) ? 'info text-dark' : 'secondary' ?>">Presensi: <?= !empty($attendanceRecapConfig['enabled']) ? 'ON' : 'OFF' ?></span>
        <span class="badge bg-<?= !empty($vehicleConfig['enabled']) ? 'success' : 'secondary' ?>">Kendaraan: <?= !empty($vehicleConfig['enabled']) ? 'ON' : 'OFF' ?></span>
        <span class="badge bg-<?= !empty($vehicleConfig['letter_enabled']) ? 'primary' : 'secondary' ?>">Surat: <?= !empty($vehicleConfig['letter_enabled']) ? 'ON' : 'OFF' ?></span>
        <span class="badge bg-<?= !empty($taxConfig['enabled']) ? 'warning text-dark' : 'secondary' ?>">Pajak: <?= !empty($taxConfig['enabled']) ? 'ON' : 'OFF' ?></span>
        <span class="badge bg-<?= (!empty($inspectionConfig['enabled']) || !empty($inspectionConfig['recap_enabled'])) ? 'success' : 'secondary' ?>">Inspeksi: <?= (!empty($inspectionConfig['enabled']) || !empty($inspectionConfig['recap_enabled'])) ? 'ON' : 'OFF' ?></span>
      </div>
    </div>
  </div>
</div>

<!-- Navigasi Tab Monitoring E-Office -->
<div class="card-enterprise p-2 mb-3">
  <ul class="nav nav-pills eops-nav-pills gap-1 flex-wrap" id="eopsMainTabs" role="tablist">
    <li class="nav-item" role="presentation">
      <button class="nav-link active" id="tab-approval-btn" data-bs-toggle="pill" data-bs-target="#tab-approval" type="button" role="tab">
        <i class="fa-solid fa-clipboard-check me-1"></i>Pengajuan Approval
        <span class="badge bg-<?= $pendingCount > 0 ? 'warning text-dark' : 'light text-dark' ?> ms-1"><?= $pendingCount ?></span>
      </button>
    </li>
    <li class="nav-item" role="presentation">
      <button class="nav-link" id="tab-presensi-btn" data-bs-toggle="pill" data-bs-target="#tab-presensi" type="button" role="tab">
        <i class="fa-solid fa-user-check me-1"></i>Presensi &amp; Dinas Luar
        <span class="badge bg-light text-dark ms-1"><?= count($attendance['rows'] ?? []) ?> Hadir / <?= count($attendance['dl'] ?? []) ?> DL</span>
      </button>
    </li>
    <li class="nav-item" role="presentation">
      <button class="nav-link" id="tab-kendaraan-btn" data-bs-toggle="pill" data-bs-target="#tab-kendaraan" type="button" role="tab">
        <i class="fa-solid fa-car-side me-1"></i>Kendaraan &amp; Surat Hari Ini
        <span class="badge bg-light text-dark ms-1"><?= count($vehicles ?? []) ?> Mobil • <?= $totalSuratHariIni ?> Surat</span>
      </button>
    </li>
    <li class="nav-item" role="presentation">
      <button class="nav-link" id="tab-pajak-btn" data-bs-toggle="pill" data-bs-target="#tab-pajak" type="button" role="tab">
        <i class="fa-solid fa-file-invoice-dollar me-1"></i>Pajak &amp; KIR Kendaraan
        <span class="badge bg-<?= $taxUrgentCount > 0 ? 'danger' : 'light text-dark' ?> ms-1"><?= $taxUrgentCount ?> Perlu Perpanjangan</span>
      </button>
    </li>
    <li class="nav-item" role="presentation">
      <button class="nav-link" id="tab-inspeksi-btn" data-bs-toggle="pill" data-bs-target="#tab-inspeksi" type="button" role="tab">
        <i class="fa-solid fa-screwdriver-wrench me-1"></i>Inspeksi &amp; Perawatan
        <span class="badge bg-<?= $inspNotDoneCount > 0 ? 'warning text-dark' : 'success' ?> ms-1"><?= $inspDoneCount ?> Sudah • <?= $inspNotDoneCount ?> Belum</span>
      </button>
    </li>
  </ul>
</div>

<div class="tab-content" id="eopsMainTabContent">
  <!-- TAB 1: PENGAJUAN PERLU APPROVAL (CUTI, IJIN, DL, PENGADAAN, KASBON) -->
  <div class="tab-pane fade show active" id="tab-approval" role="tabpanel">
    <div class="row g-3 mb-4">
      <div class="col-lg-5">
        <form method="POST" action="<?= e(url('/eoffice-ops/approvals/config')) ?>" class="card-enterprise p-3 h-100">
          <?= csrf_field() ?>
          <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
            <h6 class="fw-bold mb-0"><i class="fa-solid fa-clipboard-check text-danger me-2"></i>Notif WA Pengajuan Perlu Approval</h6>
            <div class="form-check form-switch mb-0">
              <input class="form-check-input" type="checkbox" name="approval_alert_enabled" id="appAlertEn" <?= !empty($approvalConfig['enabled']) ? 'checked' : '' ?>>
              <label class="form-check-label small fw-bold" for="appAlertEn">Aktifkan</label>
            </div>
          </div>

          <div class="mb-2">
            <label class="form-label small fw-semibold mb-1"><i class="fa-solid fa-list-check text-danger me-1"></i>Jenis Pengajuan yang Dikirim Notif WA:</label>
            <div class="d-flex flex-wrap gap-2 border rounded p-2 bg-body-tertiary">
              <?php foreach ($approvalTypeMeta as $tk => $tm): ?>
                <label class="form-check form-check-inline small mb-0" style="cursor:pointer;">
                  <input class="form-check-input" type="checkbox" name="approval_alert_types[]" value="<?= e($tk) ?>" <?= in_array($tk, $selAppTypes, true) ? 'checked' : '' ?>>
                  <span class="fw-semibold"><?= e($tm['label']) ?></span>
                </label>
              <?php endforeach; ?>
            </div>
            <div class="form-text" style="font-size:0.74rem;">Otomatis mengirim notif WA saat ada pengajuan baru berstatus <strong>Menunggu Approval</strong>.</div>
          </div>

          <div class="mb-2">
            <label class="form-label small fw-semibold mb-1"><i class="fa-brands fa-whatsapp text-success me-1"></i>Kirim ke Grup WA Tertentu (bisa lebih dari 1)</label>
            <div class="border rounded p-2 bg-body-tertiary" style="max-height:140px;overflow:auto;">
              <?php $selAppJids = $approvalConfig['group_jids'] ?? []; ?>
              <?php foreach (($waGroups ?? []) as $wg): ?>
                <label class="form-check small mb-1" style="cursor:pointer;">
                  <input class="form-check-input" type="checkbox" name="approval_alert_group_jids[]" value="<?= e($wg['jid']) ?>" <?= in_array($wg['jid'], $selAppJids, true) ? 'checked' : '' ?>>
                  <span class="fw-semibold"><?= e($wg['name']) ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          </div>

          <div class="mb-2">
            <label class="form-label small fw-semibold mb-1">JID Grup Tambahan Manual (opsional)</label>
            <input type="text" name="approval_alert_group_jids_manual" class="form-control form-control-sm" placeholder="120363xxxx@g.us">
          </div>

          <div class="mb-3">
            <label class="form-label small fw-semibold mb-1"><i class="fa-solid fa-phone text-primary me-1"></i>Kirim ke Nomor-Nomor WA Tujuan (Kabag / Kamarkas / Pimpinan / Keuangan)</label>
            <textarea name="approval_alert_phones" rows="2" class="form-control form-control-sm" placeholder="cth: 08123456789, 62818296667"><?= e($approvalConfig['phones_raw'] ?? '') ?></textarea>
          </div>

          <button type="submit" class="btn btn-pmi btn-sm w-100"><i class="fa-solid fa-floppy-disk me-1"></i>Simpan Pengaturan Notif Approval</button>
        </form>
      </div>

      <div class="col-lg-7">
        <div class="card-enterprise p-3 h-100">
          <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
            <h6 class="fw-bold mb-0">
              <i class="fa-solid fa-file-signature text-danger me-2"></i>Pengajuan Cuti, Ijin, DL, Pengadaan &amp; Kasbon
              <span class="badge bg-<?= $pendingCount > 0 ? 'warning text-dark' : 'success' ?> ms-1"><?= $pendingCount ?> Menunggu Approval</span>
            </h6>
            <a href="https://office.pmi-jateng.or.id" target="_blank" rel="noopener" class="small text-decoration-none">Proses di E-Office <i class="fa-solid fa-arrow-up-right-from-square ms-1"></i></a>
          </div>
          <?php if (empty($approvalAlerts)): ?>
            <div class="empty-state py-4"><i class="fa-solid fa-clipboard-check"></i><div class="small">Belum ada catatan pengajuan Cuti, Ijin, Perjalanan Dinas, Pengadaan, atau Kasbon dari E-Office.</div></div>
          <?php else: ?>
            <div class="table-responsive" style="max-height:460px;overflow:auto;">
              <table class="table table-sm table-hover align-middle mb-0">
                <thead><tr><th>Jenis &amp; Ref</th><th>Pemohon &amp; Perihal</th><th>Tanggal / Nominal</th><th>Status Approval</th><th>WA</th><th class="text-end">Aksi</th></tr></thead>
                <tbody>
                  <?php foreach ($approvalAlerts as $aa): ?>
                  <?php
                    $tm = $approvalTypeMeta[$aa['req_type']] ?? ['label' => strtoupper((string) $aa['req_type']), 'badge' => 'bg-secondary'];
                    $isPending = !empty($aa['needs_approval']);
                  ?>
                  <tr>
                    <td class="text-nowrap">
                      <span class="badge <?= $tm['badge'] ?>"><?= e($tm['label']) ?></span>
                      <div class="text-muted" style="font-size:0.78rem;"><?= e($aa['ref_number'] ?: '-') ?></div>
                    </td>
                    <td>
                      <div class="fw-semibold"><?= e($aa['requester_name'] ?: '-') ?></div>
                      <div><?= e(mb_strimwidth((string) ($aa['title'] ?: '-'), 0, 70, '...')) ?></div>
                      <?php if (!empty($aa['subtitle'])): ?>
                        <div class="text-primary" style="font-size:0.78rem;"><?= e(mb_strimwidth((string) $aa['subtitle'], 0, 65, '...')) ?></div>
                      <?php endif; ?>
                    </td>
                    <td class="text-nowrap">
                      <div><?= e($aa['date_range'] ?: '-') ?></div>
                      <?php if ((float) ($aa['amount'] ?? 0) > 0): ?>
                        <div class="fw-semibold text-danger">Rp <?= number_format((float) $aa['amount'], 0, ',', '.') ?></div>
                      <?php endif; ?>
                    </td>
                    <td>
                      <span class="badge bg-<?= $isPending ? 'warning text-dark' : 'success-subtle text-success' ?>">
                        <?= e((string) ($aa['approval_stage'] ?: $aa['req_status'] ?: '-')) ?>
                      </span>
                    </td>
                    <td>
                      <?php if (!empty($aa['alert_sent']) && !empty($aa['sent_at'])): ?>
                        <span class="badge bg-success-subtle text-success">Terkirim</span>
                      <?php else: ?>
                        <span class="badge bg-light text-muted border">-</span>
                      <?php endif; ?>
                    </td>
                    <td class="text-end text-nowrap">
                      <a href="https://office.pmi-jateng.or.id" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm py-0 px-2 me-1" title="Proses di E-Office"><i class="fa-solid fa-arrow-up-right-from-square"></i></a>
                      <form method="POST" action="<?= e(url('/eoffice-ops/approvals/' . $aa['id'] . '/send')) ?>" class="d-inline">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-outline-success btn-sm py-0 px-2" title="Kirim Notifikasi WA Approval Ini"><i class="fa-brands fa-whatsapp"></i></button>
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
  </div>

  <!-- TAB 2: PRESENSI HARI INI, REKAP PRESENSI OTOMATIS & DINAS LUAR -->
  <div class="tab-pane fade" id="tab-presensi" role="tabpanel">
    <!-- Pengaturan Rekap Presensi Otomatis WA -->
    <form method="POST" action="<?= e(url('/eoffice-ops/attendance/recap/config')) ?>" class="card-enterprise p-3 mb-4">
      <?= csrf_field() ?>
      <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 pb-2 border-bottom gap-2">
        <div>
          <h6 class="fw-bold mb-0"><i class="fa-solid fa-clock-rotate-left text-success me-2"></i>Rekap Presensi Harian Otomatis (Kirim ke WA)</h6>
          <div class="text-muted small">Mengirim ringkasan Hadir di Kantor, Dinas Luar (DL), Cuti, Izin, Sakit, dan Belum/Tidak Presensi secara otomatis ke Grup/Nomor WA sesuai jadwal WIB</div>
        </div>
        <div class="d-flex align-items-center gap-3">
          <div class="form-check form-switch mb-0">
            <input class="form-check-input" type="checkbox" name="attendance_recap_enabled" id="attRecapEn" <?= !empty($attendanceRecapConfig['enabled']) ? 'checked' : '' ?>>
            <label class="form-check-label small fw-bold" for="attRecapEn">Aktifkan Otomatis</label>
          </div>
          <div class="form-check mb-0">
            <input class="form-check-input" type="checkbox" name="attendance_recap_weekdays_only" id="attRecapWd" <?= !empty($attendanceRecapConfig['weekdays_only']) ? 'checked' : '' ?>>
            <label class="form-check-label small" for="attRecapWd">Senin–Jumat saja</label>
          </div>
        </div>
      </div>

      <div class="row g-3 align-items-start">
        <div class="col-lg-3">
          <label class="form-label small fw-semibold mb-1"><i class="fa-regular fa-clock me-1"></i>Jadwal Kirim 1 (Pagi — WIB)</label>
          <input type="time" name="attendance_recap_time" class="form-control form-control-sm mb-2" value="<?= e((string) ($attendanceRecapConfig['time_1'] ?? '09:00')) ?>">
          <label class="form-label small fw-semibold mb-1"><i class="fa-regular fa-clock me-1"></i>Jadwal Kirim 2 (Sore — Opsional)</label>
          <input type="time" name="attendance_recap_time_2" class="form-control form-control-sm" value="<?= e((string) ($attendanceRecapConfig['time_2'] ?? '')) ?>" placeholder="Kosongkan jika 1x sehari">
          <div class="form-text" style="font-size:0.74rem;">Kosongkan Jadwal 2 jika hanya ingin 1x kirim per hari.</div>
        </div>

        <div class="col-lg-4">
          <label class="form-label small fw-semibold mb-1"><i class="fa-brands fa-whatsapp text-success me-1"></i>Grup WA Tujuan Rekap Presensi (bisa lebih dari 1)</label>
          <div class="border rounded p-2 bg-body-tertiary" style="max-height:125px;overflow:auto;">
            <?php $selAttJids = $attendanceRecapConfig['group_jids'] ?? []; ?>
            <?php foreach (($waGroups ?? []) as $wg): ?>
              <label class="form-check small mb-1" style="cursor:pointer;">
                <input class="form-check-input" type="checkbox" name="attendance_recap_group_jids[]" value="<?= e($wg['jid']) ?>" <?= in_array($wg['jid'], $selAttJids, true) ? 'checked' : '' ?>>
                <span class="fw-semibold"><?= e($wg['name']) ?></span>
              </label>
            <?php endforeach; ?>
          </div>
          <input type="text" name="attendance_recap_group_jids_manual" class="form-control form-control-sm mt-2" placeholder="JID Grup tambahan (opsional): 120363xxxx@g.us">
        </div>

        <div class="col-lg-5">
          <label class="form-label small fw-semibold mb-1"><i class="fa-solid fa-phone text-primary me-1"></i>Nomor-Nomor WA Tujuan (opsional, pisahkan koma/baris)</label>
          <textarea name="attendance_recap_phones" rows="3" class="form-control form-control-sm mb-2" placeholder="cth: 08123456789, 62818296667"><?= e((string) ($attendanceRecapConfig['phones_raw'] ?? '')) ?></textarea>
          <div class="d-flex flex-wrap gap-2">
            <button type="submit" class="btn btn-pmi btn-sm"><i class="fa-solid fa-floppy-disk me-1"></i>Simpan Pengaturan Presensi</button>
            <button type="submit" formaction="<?= e(url('/eoffice-ops/attendance/recap/send')) ?>" class="btn btn-outline-success btn-sm"><i class="fa-brands fa-whatsapp me-1"></i>Kirim Rekap Presensi Sekarang</button>
          </div>
          <?php if (!empty($attendanceRecapConfig['last_sent_1']) || !empty($attendanceRecapConfig['last_sent_2'])): ?>
            <div class="text-muted mt-1" style="font-size:0.74rem;">
              Terkirim terakhir — Jadwal 1: <strong><?= e($attendanceRecapConfig['last_sent_1'] ?: '-') ?></strong> | Jadwal 2: <strong><?= e($attendanceRecapConfig['last_sent_2'] ?: '-') ?></strong>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </form>

    <!-- Presensi Hari Ini (Hadir di Kantor, Dinas Luar, Cuti/Izin/Sakit, & Belum Presensi) -->
    <div class="row g-3 mb-4">
      <div class="col-lg-6">
        <div class="card-enterprise p-3 h-100">
          <div class="d-flex justify-content-between align-items-center mb-3">
            <h6 class="fw-bold mb-0"><i class="fa-solid fa-user-check text-success me-2"></i>Hadir di Kantor (<?= count($attendance['rows'] ?? []) ?>)</h6>
            <a href="https://office.pmi-jateng.or.id" target="_blank" rel="noopener" class="small text-decoration-none">Detail <i class="fa-solid fa-arrow-up-right-from-square ms-1"></i></a>
          </div>
          <?php if (empty($attendance['rows'])): ?>
            <div class="small text-muted py-3 text-center">Belum ada pegawai hadir di kantor hari ini.</div>
          <?php else: ?>
            <div class="table-responsive" style="max-height:280px;overflow:auto;">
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

      <div class="col-lg-6">
        <div class="card-enterprise p-3 h-100">
          <h6 class="fw-bold mb-3"><i class="fa-solid fa-briefcase text-info me-2"></i>Dinas Luar / DL (<?= count($attendance['dl'] ?? []) ?>)</h6>
          <?php if (empty($attendance['dl'])): ?>
            <div class="small text-muted py-3 text-center">Tidak ada Dinas Luar hari ini.</div>
          <?php else: ?>
            <div class="table-responsive" style="max-height:280px;overflow:auto;">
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

      <div class="col-lg-6">
        <div class="card-enterprise p-3 h-100">
          <h6 class="fw-bold mb-3">
            <i class="fa-solid fa-calendar-minus text-primary me-2"></i>Cuti, Izin, Sakit &amp; Lainnya (<?= count($attendance['leaves'] ?? []) ?>)
          </h6>
          <?php if (empty($attendance['leaves'])): ?>
            <div class="small text-muted py-3 text-center">Tidak ada pegawai Cuti / Izin / Sakit hari ini.</div>
          <?php else: ?>
            <div class="table-responsive" style="max-height:280px;overflow:auto;">
              <table class="table table-sm table-hover align-middle mb-0">
                <thead><tr><th>Nama</th><th>Kategori</th><th>Keterangan</th></tr></thead>
                <tbody>
                  <?php foreach ($attendance['leaves'] as $lv): ?>
                  <?php
                    $cat = (string) ($lv['category'] ?? 'other');
                    $badgeCls = match ($cat) {
                        'cuti' => 'bg-primary-subtle text-primary',
                        'izin' => 'bg-info-subtle text-dark',
                        'sakit' => 'bg-danger-subtle text-danger',
                        default => 'bg-secondary-subtle text-dark',
                    };
                    $catText = match ($cat) {
                        'cuti' => 'Cuti',
                        'izin' => 'Izin',
                        'sakit' => 'Sakit',
                        default => 'Lainnya',
                    };
                  ?>
                  <tr>
                    <td class="small fw-semibold"><?= e((string) ($lv['emp_name'] ?? '-')) ?></td>
                    <td class="small">
                      <span class="badge <?= $badgeCls ?>"><?= e($catText) ?></span>
                      <div class="text-muted" style="font-size:0.72rem;"><?= e((string) ($lv['label'] ?? '')) ?></div>
                    </td>
                    <td class="small text-muted">
                      <?= e(mb_strimwidth((string) (($lv['reason'] ?? '') ?: '-'), 0, 70, '...')) ?>
                      <?php if (!empty($lv['start_date'])): ?>
                        <div style="font-size:0.71rem;"><?= e(format_date_id((string) $lv['start_date'])) ?><?= !empty($lv['end_date']) && $lv['end_date'] !== $lv['start_date'] ? ' s/d ' . e(format_date_id((string) $lv['end_date'])) : '' ?></div>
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

      <div class="col-lg-6">
        <div class="card-enterprise p-3 h-100">
          <h6 class="fw-bold mb-3"><i class="fa-solid fa-user-xmark text-warning me-2"></i>Belum / Tidak Presensi (<?= count($attendance['absent'] ?? []) ?>)</h6>
          <?php if (empty($attendance['absent'])): ?>
            <div class="small text-success py-3 text-center"><i class="fa-solid fa-circle-check me-1"></i>Semua pegawai aktif sudah presensi / DL / cuti / izin hari ini!</div>
          <?php else: ?>
            <div class="table-responsive" style="max-height:280px;overflow:auto;">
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

    <!-- Data Dinas Luar (DL) — Tujuan & Acara -->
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

    <!-- Data Cuti, Izin & Sakit — Pegawai (E-Office) -->
    <div class="card-enterprise p-3">
      <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <h6 class="fw-bold mb-0">
          <i class="fa-solid fa-calendar-minus text-primary me-2"></i>Data Cuti, Izin &amp; Sakit — Pegawai (E-Office)
          <span class="badge bg-primary-subtle text-primary ms-1"><?= count($leavesList['today'] ?? []) ?> Hari Ini</span>
          <span class="badge bg-info-subtle text-dark ms-1"><?= count($leavesList['upcoming'] ?? []) ?> Akan Datang</span>
        </h6>
        <a href="https://office.pmi-jateng.or.id" target="_blank" rel="noopener" class="small text-decoration-none">Buka di E-Office <i class="fa-solid fa-arrow-up-right-from-square ms-1"></i></a>
      </div>
      <?php if (empty($leavesList['all'])): ?>
        <div class="small text-muted py-3 text-center">Belum ada data Cuti, Izin, atau Sakit tercatat dalam 14 hari terakhir di E-Office.</div>
      <?php else: ?>
        <div class="table-responsive" style="max-height:360px;overflow:auto;">
          <table class="table table-sm table-hover align-middle mb-0">
            <thead>
              <tr>
                <th>Tanggal</th>
                <th>Nama Pegawai</th>
                <th>Kategori &amp; Jenis</th>
                <th>Alasan / Keterangan</th>
                <th>Status</th>
                <th class="text-end">Detail</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($leavesList['all'] as $lv): ?>
              <?php
                $tglStr = ($lv['start_date'] === $lv['end_date'] || empty($lv['end_date']))
                  ? format_date_id($lv['start_date'])
                  : format_date_id($lv['start_date']) . ' – ' . format_date_id($lv['end_date']);
                $phase = $lv['phase'] ?? 'past';
                $phaseBadge = $phase === 'today' ? 'bg-success' : ($phase === 'upcoming' ? 'bg-primary' : 'bg-secondary');
                $phaseLabel = $phase === 'today' ? 'Berlangsung' : ($phase === 'upcoming' ? 'Akan Datang' : 'Selesai');
                $cat = (string) ($lv['category'] ?? 'other');
                $catBadge = match ($cat) {
                  'cuti' => 'bg-primary-subtle text-primary',
                  'izin' => 'bg-info-subtle text-dark',
                  'sakit' => 'bg-danger-subtle text-danger',
                  default => 'bg-secondary-subtle text-dark',
                };
                $catText = match ($cat) {
                  'cuti' => 'Cuti',
                  'izin' => 'Izin',
                  'sakit' => 'Sakit',
                  default => 'Lainnya',
                };
              ?>
              <tr>
                <td class="small text-nowrap"><?= e($tglStr) ?></td>
                <td class="small fw-semibold"><?= e((string) ($lv['emp_name'] ?? '-')) ?></td>
                <td class="small">
                  <span class="badge <?= $catBadge ?>"><?= e($catText) ?></span>
                  <div class="text-muted" style="font-size:0.74rem;"><?= e((string) ($lv['label'] ?? '-')) ?></div>
                </td>
                <td class="small"><?= e((string) (($lv['reason'] ?? '') ?: '-')) ?></td>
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
  </div>

  <!-- TAB 3: KENDARAAN & SURAT HARI INI -->
  <div class="tab-pane fade" id="tab-kendaraan" role="tabpanel">
    <!-- Pengaturan Notifikasi WA Kendaraan & Surat + Tabel Kendaraan Aktif -->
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
                <label class="form-check small mb-1" style="cursor:pointer;">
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

    <!-- Surat Masuk & Surat Keluar Hari Ini -->
    <div class="row g-3">
      <div class="col-lg-6">
        <div class="card-enterprise p-3 h-100">
          <h6 class="fw-bold mb-3"><i class="fa-solid fa-inbox text-primary me-2"></i>Surat Masuk Hari Ini (<?= e(format_date_id(date('Y-m-d'))) ?>)</h6>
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
          <h6 class="fw-bold mb-3"><i class="fa-solid fa-paper-plane text-danger me-2"></i>Surat Keluar Hari Ini (<?= e(format_date_id(date('Y-m-d'))) ?>)</h6>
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
  </div>

  <!-- TAB 4: PAJAK & KIR KENDARAAN (PENGINGAT PERPANJANGAN) -->
  <div class="tab-pane fade" id="tab-pajak" role="tabpanel">
    <div class="row g-3">
      <div class="col-lg-5">
        <form method="POST" action="<?= e(url('/eoffice-ops/tax/config')) ?>" class="card-enterprise p-3 h-100">
          <?= csrf_field() ?>
          <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
            <h6 class="fw-bold mb-0"><i class="fa-solid fa-bell text-danger me-2"></i>Notif WA Pengingat Pajak &amp; KIR</h6>
            <div class="form-check form-switch mb-0">
              <input class="form-check-input" type="checkbox" name="tax_alert_enabled" id="taxAlertEn" <?= !empty($taxConfig['enabled']) ? 'checked' : '' ?>>
              <label class="form-check-label small fw-bold" for="taxAlertEn">Aktifkan</label>
            </div>
          </div>

          <div class="row g-2 mb-2">
            <div class="col-6">
              <label class="form-label small fw-semibold mb-1">Ingatkan Mulai (H-Hari)</label>
              <input type="number" min="1" max="180" name="tax_alert_days_before" class="form-control form-control-sm" value="<?= (int) ($taxConfig['days_before'] ?? 30) ?>">
              <div class="form-text" style="font-size:0.72rem;">Default: 30 hari sebelum jatuh tempo</div>
            </div>
            <div class="col-6">
              <label class="form-label small fw-semibold mb-1">Jam Kirim Harian (WIB)</label>
              <input type="time" name="tax_alert_send_time" class="form-control form-control-sm" value="<?= e((string) ($taxConfig['send_time'] ?? '08:00')) ?>">
              <div class="form-text" style="font-size:0.72rem;">Kirim 1x/hari jika ada jatuh tempo</div>
            </div>
          </div>

          <div class="mb-2">
            <label class="form-label small fw-semibold mb-1"><i class="fa-brands fa-whatsapp text-success me-1"></i>Kirim ke Grup WA Tertentu (bisa lebih dari 1)</label>
            <div class="border rounded p-2 bg-body-tertiary" style="max-height:135px;overflow:auto;">
              <?php $selTaxJids = $taxConfig['group_jids'] ?? []; ?>
              <?php foreach (($waGroups ?? []) as $wg): ?>
                <label class="form-check small mb-1" style="cursor:pointer;">
                  <input class="form-check-input" type="checkbox" name="tax_alert_group_jids[]" value="<?= e($wg['jid']) ?>" <?= in_array($wg['jid'], $selTaxJids, true) ? 'checked' : '' ?>>
                  <span class="fw-semibold"><?= e($wg['name']) ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          </div>

          <div class="mb-2">
            <label class="form-label small fw-semibold mb-1">JID Grup Tambahan Manual (opsional)</label>
            <input type="text" name="tax_alert_group_jids_manual" class="form-control form-control-sm" placeholder="120363xxxx@g.us">
          </div>

          <div class="mb-3">
            <label class="form-label small fw-semibold mb-1"><i class="fa-solid fa-phone text-primary me-1"></i>Kirim ke Nomor-Nomor WA Tujuan (Umum / Kendaraan / Keuangan)</label>
            <textarea name="tax_alert_phones" rows="2" class="form-control form-control-sm" placeholder="cth: 08123456789, 62818296667"><?= e($taxConfig['phones_raw'] ?? '') ?></textarea>
          </div>

          <div class="d-flex gap-2 mb-2">
            <button type="submit" class="btn btn-pmi btn-sm flex-grow-1"><i class="fa-solid fa-floppy-disk me-1"></i>Simpan Pengaturan</button>
            <button type="submit" formaction="<?= e(url('/eoffice-ops/tax/send')) ?>" class="btn btn-outline-success btn-sm" title="Kirim Pengingat Pajak Kendaraan Sekarang"><i class="fa-brands fa-whatsapp me-1"></i>Kirim Sekarang</button>
          </div>
          <?php if (!empty($taxConfig['last_sent_date'])): ?>
            <div class="text-muted" style="font-size:0.74rem;">Pengingat terakhir terkirim: <strong><?= e(format_date_id($taxConfig['last_sent_date'])) ?></strong></div>
          <?php endif; ?>
        </form>
      </div>

      <div class="col-lg-7">
        <div class="card-enterprise p-3 h-100">
          <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
            <h6 class="fw-bold mb-0">
              <i class="fa-solid fa-car-burst text-danger me-2"></i>Jadwal Perpanjangan Pajak &amp; KIR Kendaraan
              <span class="badge bg-danger ms-1"><?= $taxOverdueCount ?> Terlambat</span>
              <span class="badge bg-warning text-dark ms-1"><?= $taxDueSoonCount ?> Segera (≤ <?= (int) ($taxConfig['days_before'] ?? 30) ?> Hari)</span>
            </h6>
            <a href="https://office.pmi-jateng.or.id" target="_blank" rel="noopener" class="small text-decoration-none">Kelola di E-Office <i class="fa-solid fa-arrow-up-right-from-square ms-1"></i></a>
          </div>

          <?php $allTaxRows = $taxDueData['all'] ?? []; ?>
          <?php if (empty($allTaxRows)): ?>
            <div class="empty-state py-4"><i class="fa-solid fa-file-invoice-dollar"></i><div class="small">Belum ada tanggal jatuh tempo pajak/KIR yang tercatat di data kendaraan E-Office.</div></div>
          <?php else: ?>
            <div class="table-responsive" style="max-height:460px;overflow:auto;">
              <table class="table table-sm table-hover align-middle mb-0">
                <thead><tr><th>Kendaraan &amp; Plat</th><th>Jenis Pajak / KIR</th><th>Jatuh Tempo</th><th>Status / Sisa Hari</th></tr></thead>
                <tbody>
                  <?php foreach ($allTaxRows as $tr): ?>
                  <?php
                    $dl = (int) $tr['days_left'];
                    if ($dl < 0) {
                      $stBadge = 'bg-danger';
                      $stLabel = 'Terlambat ' . abs($dl) . ' hari';
                    } elseif ($dl === 0) {
                      $stBadge = 'bg-danger';
                      $stLabel = 'Jatuh Tempo HARI INI';
                    } elseif ($dl <= (int) ($taxConfig['days_before'] ?? 30)) {
                      $stBadge = 'bg-warning text-dark';
                      $stLabel = 'H-' . $dl . ' (' . $dl . ' hari lagi)';
                    } else {
                      $stBadge = 'bg-success-subtle text-success';
                      $stLabel = 'Aman (' . $dl . ' hari lagi)';
                    }
                  ?>
                  <tr>
                    <td>
                      <div class="fw-semibold"><?= e($tr['vehicle_name']) ?></div>
                      <code style="font-size:0.78rem;"><?= e($tr['license_plate']) ?></code>
                    </td>
                    <td><?= e($tr['tax_type']) ?></td>
                    <td class="text-nowrap fw-semibold"><?= e($tr['due_date_id']) ?></td>
                    <td class="text-nowrap"><span class="badge <?= $stBadge ?>"><?= e($stLabel) ?></span></td>
                  </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

  <!-- TAB 5: INSPEKSI HARIAN (P2H) & PERAWATAN / SERVIS KENDARAAN -->
  <div class="tab-pane fade" id="tab-inspeksi" role="tabpanel">
    <!-- Pengaturan Notif WA Inspeksi & Perawatan -->
    <form method="POST" action="<?= e(url('/eoffice-ops/inspection/config')) ?>" class="card-enterprise p-3 mb-4">
      <?= csrf_field() ?>
      <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 pb-2 border-bottom gap-2">
        <div>
          <h6 class="fw-bold mb-0"><i class="fa-solid fa-screwdriver-wrench text-danger me-2"></i>Notif WA Inspeksi Harian (P2H) &amp; Perawatan Kendaraan</h6>
          <div class="text-muted small">Notifikasi real-time saat kendaraan selesai diinspeksi/diservis + rekap otomatis harian kendaraan yang sudah &amp; belum diinspeksi</div>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-3">
          <div class="form-check form-switch mb-0">
            <input class="form-check-input" type="checkbox" name="inspection_alert_enabled" id="inspAlertEn" <?= !empty($inspectionConfig['enabled']) ? 'checked' : '' ?>>
            <label class="form-check-label small fw-bold" for="inspAlertEn">Notif Real-time P2H &amp; Servis</label>
          </div>
          <div class="form-check form-switch mb-0">
            <input class="form-check-input" type="checkbox" name="inspection_recap_enabled" id="inspRecapEn" <?= !empty($inspectionConfig['recap_enabled']) ? 'checked' : '' ?>>
            <label class="form-check-label small fw-bold" for="inspRecapEn">Rekap Harian Otomatis</label>
          </div>
          <div class="form-check mb-0">
            <input class="form-check-input" type="checkbox" name="inspection_recap_weekdays_only" id="inspWdEn" <?= !empty($inspectionConfig['weekdays_only']) ? 'checked' : '' ?>>
            <label class="form-check-label small" for="inspWdEn">Senin–Jumat</label>
          </div>
        </div>
      </div>

      <div class="row g-3 align-items-start">
        <div class="col-lg-3">
          <label class="form-label small fw-semibold mb-1"><i class="fa-regular fa-clock me-1"></i>Jam Kirim Rekap Harian (WIB)</label>
          <input type="time" name="inspection_recap_time" class="form-control form-control-sm mb-2" value="<?= e((string) ($inspectionConfig['recap_time'] ?? '11:00')) ?>">
          <div class="form-text" style="font-size:0.74rem;">Berisi daftar kendaraan yang sudah inspeksi/servis dan yang belum diinspeksi hari ini.</div>
          <?php if (!empty($inspectionConfig['last_sent_date'])): ?>
            <div class="text-muted mt-1" style="font-size:0.74rem;">Rekap terakhir: <strong><?= e(format_date_id($inspectionConfig['last_sent_date'])) ?></strong></div>
          <?php endif; ?>
        </div>

        <div class="col-lg-4">
          <label class="form-label small fw-semibold mb-1"><i class="fa-brands fa-whatsapp text-success me-1"></i>Grup WA Tujuan (bisa lebih dari 1)</label>
          <div class="border rounded p-2 bg-body-tertiary" style="max-height:125px;overflow:auto;">
            <?php $selInspJids = $inspectionConfig['group_jids'] ?? []; ?>
            <?php foreach (($waGroups ?? []) as $wg): ?>
              <label class="form-check small mb-1" style="cursor:pointer;">
                <input class="form-check-input" type="checkbox" name="inspection_alert_group_jids[]" value="<?= e($wg['jid']) ?>" <?= in_array($wg['jid'], $selInspJids, true) ? 'checked' : '' ?>>
                <span class="fw-semibold"><?= e($wg['name']) ?></span>
              </label>
            <?php endforeach; ?>
          </div>
          <input type="text" name="inspection_alert_group_jids_manual" class="form-control form-control-sm mt-2" placeholder="JID Grup tambahan (opsional): 120363xxxx@g.us">
        </div>

        <div class="col-lg-5">
          <label class="form-label small fw-semibold mb-1"><i class="fa-solid fa-phone text-primary me-1"></i>Nomor-Nomor WA Tujuan (opsional, pisahkan koma/baris)</label>
          <textarea name="inspection_alert_phones" rows="3" class="form-control form-control-sm mb-2" placeholder="cth: 08123456789, 62818296667"><?= e((string) ($inspectionConfig['phones_raw'] ?? '')) ?></textarea>
          <div class="d-flex flex-wrap gap-2">
            <button type="submit" class="btn btn-pmi btn-sm"><i class="fa-solid fa-floppy-disk me-1"></i>Simpan Pengaturan</button>
            <button type="submit" formaction="<?= e(url('/eoffice-ops/inspection/recap/send')) ?>" class="btn btn-outline-success btn-sm"><i class="fa-brands fa-whatsapp me-1"></i>Kirim Rekap Inspeksi Sekarang</button>
          </div>
        </div>
      </div>
    </form>

    <!-- 2 Kolom: Sudah Inspeksi/Dirawat Hari Ini vs Belum Diinspeksi Hari Ini -->
    <div class="row g-3 mb-4">
      <div class="col-lg-6">
        <div class="card-enterprise p-3 h-100">
          <h6 class="fw-bold mb-3">
            <i class="fa-solid fa-circle-check text-success me-2"></i>Sudah Inspeksi / Dirawat Hari Ini (<?= $inspDoneCount + $inspServCount ?>)
          </h6>
          <?php if (empty($inspectionSummary['inspected']) && empty($inspectionSummary['serviced'])): ?>
            <div class="small text-muted py-3 text-center">Belum ada kendaraan yang tercatat inspeksi harian (P2H) atau perawatan hari ini.</div>
          <?php else: ?>
            <div class="table-responsive" style="max-height:320px;overflow:auto;">
              <table class="table table-sm table-hover align-middle mb-0">
                <thead><tr><th>Kendaraan &amp; Plat</th><th>Jenis &amp; Petugas</th><th>Waktu / Kondisi</th></tr></thead>
                <tbody>
                  <?php foreach (($inspectionSummary['inspected'] ?? []) as $ir): ?>
                  <tr>
                    <td>
                      <div class="fw-semibold"><?= e((string) ($ir['vehicle_name'] ?: '-')) ?></div>
                      <code style="font-size:0.78rem;"><?= e((string) ($ir['license_plate'] ?: '-')) ?></code>
                    </td>
                    <td>
                      <span class="badge bg-success-subtle text-success">Inspeksi P2H</span>
                      <div class="small text-muted"><?= e((string) ($ir['inspector_name'] ?: '-')) ?></div>
                    </td>
                    <td class="text-nowrap">
                      <div class="small fw-semibold"><?= e(substr((string) ($ir['inspection_time'] ?? '-'), 0, 5)) ?> WIB</div>
                      <span class="badge bg-<?= strtolower((string) ($ir['overall_condition'] ?? '')) === 'good' ? 'success' : 'warning text-dark' ?>"><?= e(strtoupper((string) ($ir['overall_condition'] ?: 'GOOD'))) ?></span>
                      <?php if (!empty($ir['issues'])): ?>
                        <div class="text-danger" style="font-size:0.74rem;"><?= e(implode(', ', $ir['issues'])) ?></div>
                      <?php endif; ?>
                    </td>
                  </tr>
                  <?php endforeach; ?>
                  <?php foreach (($inspectionSummary['serviced'] ?? []) as $sr): ?>
                  <tr>
                    <td>
                      <div class="fw-semibold"><?= e((string) ($sr['vehicle_name'] ?: '-')) ?></div>
                      <code style="font-size:0.78rem;"><?= e((string) ($sr['license_plate'] ?: '-')) ?></code>
                    </td>
                    <td>
                      <span class="badge bg-primary-subtle text-primary">Perawatan / Servis</span>
                      <div class="small text-muted"><?= e((string) ($sr['service_type'] ?: '-')) ?> <?= !empty($sr['workshop_name']) ? '@ ' . e((string) $sr['workshop_name']) : '' ?></div>
                    </td>
                    <td class="text-nowrap">
                      <div class="small fw-semibold">Rp <?= number_format((float) ($sr['total_cost'] ?? 0), 0, ',', '.') ?></div>
                      <div class="small text-muted"><?= e((string) ($sr['driver_name'] ?: '-')) ?></div>
                    </td>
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
          <h6 class="fw-bold mb-3">
            <i class="fa-solid fa-triangle-exclamation text-warning me-2"></i>Belum Diinspeksi Hari Ini (<?= $inspNotDoneCount ?> unit)
          </h6>
          <?php if (empty($inspectionSummary['not_inspected'])): ?>
            <div class="small text-success py-3 text-center"><i class="fa-solid fa-circle-check me-1"></i>Seluruh kendaraan aktif sudah diinspeksi hari ini!</div>
          <?php else: ?>
            <div class="table-responsive" style="max-height:320px;overflow:auto;">
              <table class="table table-sm table-hover align-middle mb-0">
                <thead><tr><th>Kendaraan</th><th>Plat Nomor</th><th>Lokasi / Kategori</th></tr></thead>
                <tbody>
                  <?php foreach (($inspectionSummary['not_inspected'] ?? []) as $ni): ?>
                  <tr>
                    <td class="fw-semibold"><?= e((string) ($ni['name'] ?: '-')) ?></td>
                    <td><code style="font-size:0.78rem;"><?= e((string) ($ni['license_plate'] ?: '-')) ?></code></td>
                    <td class="small text-muted"><?= e((string) ($ni['location'] ?: '-')) ?> (<?= e((string) ($ni['vehicle_category'] ?: '-')) ?>)</td>
                  </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Riwayat Perawatan / Servis Kendaraan Terbaru -->
    <div class="card-enterprise p-3">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0"><i class="fa-solid fa-wrench text-primary me-2"></i>Riwayat Perawatan / Servis Kendaraan Terbaru (E-Office)</h6>
        <a href="https://office.pmi-jateng.or.id" target="_blank" rel="noopener" class="small text-decoration-none">Kelola di E-Office <i class="fa-solid fa-arrow-up-right-from-square ms-1"></i></a>
      </div>
      <?php if (empty($inspectionSummary['recent_services'])): ?>
        <div class="small text-muted py-3 text-center">Belum ada catatan perawatan / servis kendaraan di E-Office.</div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-sm table-hover align-middle mb-0">
            <thead><tr><th>Tanggal</th><th>Kendaraan &amp; Plat</th><th>Jenis Perawatan &amp; Bengkel</th><th>Odometer</th><th>Biaya</th></tr></thead>
            <tbody>
              <?php foreach ($inspectionSummary['recent_services'] as $rs): ?>
              <tr>
                <td class="text-nowrap"><?= e(format_date_id((string) ($rs['service_date'] ?: '-'))) ?></td>
                <td>
                  <div class="fw-semibold"><?= e((string) ($rs['vehicle_name'] ?: '-')) ?></div>
                  <code style="font-size:0.78rem;"><?= e((string) ($rs['license_plate'] ?: '-')) ?></code>
                </td>
                <td>
                  <div class="fw-semibold"><?= e((string) ($rs['service_type'] ?: '-')) ?></div>
                  <div class="small text-muted"><?= e((string) ($rs['workshop_name'] ?: '-')) ?> &bull; <?= e((string) ($rs['driver_name'] ?: '-')) ?></div>
                </td>
                <td class="text-nowrap"><?= !empty($rs['odometer_km']) ? number_format((int) $rs['odometer_km'], 0, ',', '.') . ' km' : '-' ?></td>
                <td class="text-nowrap fw-semibold">Rp <?= number_format((float) ($rs['total_cost'] ?? 0), 0, ',', '.') ?></td>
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
  var savedTab = window.location.hash || sessionStorage.getItem('eops_active_tab');
  if (savedTab) {
    var btn = document.querySelector('#eopsMainTabs button[data-bs-target="' + savedTab + '"]');
    if (btn && window.bootstrap) {
      new bootstrap.Tab(btn).show();
    }
  }
  document.querySelectorAll('#eopsMainTabs button[data-bs-toggle="pill"]').forEach(function (el) {
    el.addEventListener('shown.bs.tab', function (ev) {
      var target = ev.target.getAttribute('data-bs-target');
      if (target) {
        sessionStorage.setItem('eops_active_tab', target);
      }
    });
  });
});
</script>
