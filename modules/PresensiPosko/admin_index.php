<?php
use App\Services\PresensiPoskoService;

$canManage = can('admin_office.manage');
$statusBadge = static function (string $st): string {
    return match ($st) {
        'SEDANG_BERTUGAS' => '<span class="badge bg-primary">SEDANG BERTUGAS</span>',
        'SELESAI' => '<span class="badge bg-success">SELESAI</span>',
        'TERLAMBAT' => '<span class="badge bg-warning text-dark">TERLAMBAT</span>',
        'PERLU_VERIFIKASI' => '<span class="badge bg-danger">PERLU VERIFIKASI</span>',
        default => '<span class="badge bg-secondary">' . e($st) . '</span>',
    };
};
?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <div>
    <h5 class="fw-bold mb-0"><i class="fa-solid fa-location-crosshairs text-danger me-2"></i>Presensi Petugas Piket Posko</h5>
    <div class="text-muted small">Monitoring presensi berbasis verifikasi WhatsApp otomatis &amp; geofencing GPS</div>
  </div>
  <div class="d-flex flex-wrap gap-2 align-items-center">
    <div class="input-group input-group-sm" style="width:auto;">
      <span class="input-group-text bg-light"><i class="fa-solid fa-link me-1"></i>Link Bersama</span>
      <input type="text" class="form-control font-monospace" id="sharedPresensiUrl" value="<?= e($publicPresensiUrl) ?>" readonly style="min-width:250px;">
      <button type="button" class="btn btn-outline-danger" onclick="navigator.clipboard.writeText(document.getElementById('sharedPresensiUrl').value);this.innerHTML='<i class=\'fa-solid fa-check\'></i>';">
        <i class="fa-regular fa-copy"></i>
      </button>
    </div>
    <?php if ($canManage): ?>
    <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#modalSharePresensiWa">
      <i class="fa-brands fa-whatsapp me-1"></i>Share ke Grup WA
    </button>
    <?php endif; ?>
    <a href="<?= e($publicPresensiUrl) ?>" target="_blank" rel="noopener" class="btn btn-pmi btn-sm">
      <i class="fa-solid fa-arrow-up-right-from-square me-1"></i>Buka Halaman Presensi
    </a>
  </div>
</div>

<!-- 6 KPI Summary Cards -->
<div class="row g-3 mb-3">
  <div class="col-6 col-md-4 col-xl-2">
    <div class="card-enterprise p-3 h-100">
      <div class="kpi-label">Personil Piket Posko</div>
      <div class="kpi-value text-dark"><?= (int) $summary['total_petugas'] ?></div>
      <div class="text-muted" style="font-size:0.74rem;">Pegawai: <strong><?= (int) ($summary['total_pegawai'] ?? 0) ?></strong> &bull; Relawan: <strong><?= (int) ($summary['total_relawan'] ?? 0) ?></strong></div>
    </div>
  </div>
  <div class="col-6 col-md-4 col-xl-2">
    <div class="card-enterprise p-3 h-100">
      <div class="kpi-label">Check-In Hari Ini</div>
      <div class="kpi-value text-success"><?= (int) $summary['checked_in'] ?></div>
      <div class="text-muted" style="font-size:0.74rem;"><?= e(format_date_id(date('Y-m-d'))) ?></div>
    </div>
  </div>
  <div class="col-6 col-md-4 col-xl-2">
    <div class="card-enterprise p-3 h-100">
      <div class="kpi-label">Sedang Bertugas</div>
      <div class="kpi-value text-primary"><?= (int) $summary['on_duty'] ?></div>
      <div class="text-muted" style="font-size:0.74rem;">Belum check-out</div>
    </div>
  </div>
  <div class="col-6 col-md-4 col-xl-2">
    <div class="card-enterprise p-3 h-100">
      <div class="kpi-label">Check-Out Hari Ini</div>
      <div class="kpi-value text-info"><?= (int) $summary['checked_out'] ?></div>
      <div class="text-muted" style="font-size:0.74rem;">Piket selesai</div>
    </div>
  </div>
  <div class="col-6 col-md-4 col-xl-2">
    <div class="card-enterprise p-3 h-100">
      <div class="kpi-label">Belum Presensi</div>
      <div class="kpi-value text-warning"><?= (int) $summary['not_checked_in'] ?></div>
      <div class="text-muted" style="font-size:0.74rem;">Belum check-in</div>
    </div>
  </div>
  <div class="col-6 col-md-4 col-xl-2">
    <div class="card-enterprise p-3 h-100">
      <div class="kpi-label">Total Durasi Piket</div>
      <div class="kpi-value text-danger" style="font-size:1.3rem;"><?= e($summary['total_duration_label']) ?></div>
      <div class="text-muted" style="font-size:0.74rem;">Akumulasi hari ini</div>
    </div>
  </div>
</div>

<!-- Navigation Tabs -->
<div class="card-enterprise p-2 mb-3">
  <ul class="nav nav-pills gap-1 flex-wrap" id="presensiTabs" role="tablist">
    <li class="nav-item"><button class="nav-link active" data-bs-toggle="pill" data-bs-target="#tab-data" type="button"><i class="fa-solid fa-table-list me-1"></i>Data Presensi</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tab-petugas" type="button"><i class="fa-solid fa-users-gear me-1"></i>Monitoring Petugas &amp; Sesi (<?= count($activeSessions) ?>)</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tab-laporan" type="button"><i class="fa-solid fa-file-export me-1"></i>Laporan Presensi</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tab-settings" type="button"><i class="fa-solid fa-sliders me-1"></i>Pengaturan Posko &amp; Jadwal</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tab-verif" type="button"><i class="fa-brands fa-whatsapp me-1"></i>Riwayat Verifikasi WA</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tab-audit" type="button"><i class="fa-solid fa-clock-rotate-left me-1"></i>Audit Log</button></li>
  </ul>
</div>

<div class="tab-content">
  <!-- TAB 1: DATA PRESENSI -->
  <div class="tab-pane fade show active" id="tab-data">
    <form method="GET" action="<?= e(url('/presensi-posko')) ?>" class="card-enterprise p-3 mb-3">
      <div class="row g-2 align-items-end">
        <div class="col-md-3">
          <label class="form-label small fw-semibold mb-1">Cari Nama / WA</label>
          <input type="text" name="q" class="form-control form-control-sm" value="<?= e($filters['q']) ?>" placeholder="Nama petugas atau WA...">
        </div>
        <div class="col-md-2">
          <label class="form-label small fw-semibold mb-1">Dari Tanggal</label>
          <input type="date" name="date_from" class="form-control form-control-sm" value="<?= e($filters['date_from']) ?>">
        </div>
        <div class="col-md-2">
          <label class="form-label small fw-semibold mb-1">Sampai Tanggal</label>
          <input type="date" name="date_to" class="form-control form-control-sm" value="<?= e($filters['date_to']) ?>">
        </div>
        <div class="col-md-2">
          <label class="form-label small fw-semibold mb-1">Shift</label>
          <select name="shift_type" class="form-select form-select-sm">
            <option value="">Semua Shift</option>
            <option value="pagi" <?= ($filters['shift_type'] ?? '') === 'pagi' ? 'selected' : '' ?>>☀️ Pagi (07–19)</option>
            <option value="malam" <?= ($filters['shift_type'] ?? '') === 'malam' ? 'selected' : '' ?>>🌙 Malam (19–07)</option>
          </select>
        </div>
        <div class="col-md-2">
          <label class="form-label small fw-semibold mb-1">Status</label>
          <select name="status" class="form-select form-select-sm">
            <option value="">Semua Status</option>
            <?php foreach (['SEDANG_BERTUGAS', 'SELESAI', 'TERLAMBAT', 'PERLU_VERIFIKASI'] as $st): ?>
              <option value="<?= $st ?>" <?= $filters['status'] === $st ? 'selected' : '' ?>><?= $st ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-12 col-lg-1 d-grid">
          <button type="submit" class="btn btn-pmi btn-sm"><i class="fa-solid fa-magnifying-glass"></i></button>
        </div>
      </div>
    </form>

    <div class="card-enterprise p-3">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="fw-bold mb-0">Data Presensi Petugas (<?= (int) $logsResult['total'] ?> catatan)</h6>
        <div class="small text-muted">Halaman <?= (int) $logsResult['page'] ?> / <?= (int) $logsResult['total_pages'] ?></div>
      </div>
      <?php if (empty($logsResult['rows'])): ?>
        <div class="text-center text-muted py-4 small">Belum ada data presensi pada rentang filter ini.</div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-sm table-striped table-hover align-middle mb-0" style="font-size:0.84rem;">
            <thead>
              <tr>
                <th>No</th>
                <th>Nama Petugas</th>
                <th>Unit Kerja</th>
                <th>No. WA</th>
                <th>Tanggal</th>
                <th>Shift</th>
                <th class="text-center">Check-In</th>
                <th class="text-center">Check-Out</th>
                <th>Durasi</th>
                <th>Status</th>
                <th>Lokasi In / Out</th>
                <th class="text-end">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($logsResult['rows'] as $i => $r): ?>
              <?php $no = (($logsResult['page'] - 1) * $logsResult['per_page']) + $i + 1; ?>
              <tr>
                <td><?= $no ?></td>
                <td class="fw-semibold">
                  <?= e($r['snapshot_nama']) ?>
                  <?php if (!empty($r['corrected_at'])): ?>
                    <span class="badge bg-warning-subtle text-dark border" title="Dikoreksi admin">Koreksi</span>
                  <?php endif; ?>
                </td>
                <td><?= e($r['snapshot_unit'] ?: '-') ?></td>
                <td class="font-monospace small"><?= e(PresensiPoskoService::maskPhone($r['snapshot_phone_wa'] ?? '')) ?></td>
                <td class="text-nowrap"><?= e(format_date_id((string) $r['tanggal_presensi'])) ?></td>
                <td class="text-nowrap">
                  <?php if (($r['shift_type'] ?? 'pagi') === 'malam'): ?>
                    <span class="badge bg-dark">🌙 Malam</span>
                  <?php else: ?>
                    <span class="badge bg-warning-subtle text-dark border">☀️ Pagi</span>
                  <?php endif; ?>
                </td>
                <td class="text-center">
                  <?= $r['checkin_at'] ? '<span class="badge bg-success-subtle text-success">' . e(substr((string) $r['checkin_at'], 11, 5)) . ' WIB</span>' : '-' ?>
                </td>
                <td class="text-center">
                  <?= $r['checkout_at'] ? '<span class="badge bg-primary-subtle text-primary">' . e(substr((string) $r['checkout_at'], 11, 5)) . ' WIB</span>' : '-' ?>
                </td>
                <td class="text-nowrap"><?= e(PresensiPoskoService::formatDuration($r['duration_seconds'] !== null ? (int) $r['duration_seconds'] : null)) ?></td>
                <td><?= $statusBadge((string) $r['status']) ?></td>
                <td class="small">
                  <?php if ($r['checkin_distance'] !== null): ?>
                    In: <strong><?= number_format((float) $r['checkin_distance'], 0) ?>m</strong>
                  <?php endif; ?>
                  <?php if ($r['checkout_distance'] !== null): ?>
                    <br>Out: <strong><?= number_format((float) $r['checkout_distance'], 0) ?>m</strong>
                  <?php endif; ?>
                </td>
                <td class="text-end text-nowrap">
                  <a href="<?= e(url('/presensi-posko/detail/' . (int) $r['id'])) ?>" class="btn btn-outline-primary btn-sm py-0 px-2" title="Detail, Peta &amp; Koreksi">
                    <i class="fa-solid fa-map-location-dot me-1"></i>Detail
                  </a>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <?php if ($logsResult['total_pages'] > 1): ?>
        <nav class="mt-3">
          <ul class="pagination pagination-sm mb-0 justify-content-end">
            <?php for ($p = 1; $p <= $logsResult['total_pages']; $p++): ?>
              <?php
                $qs = http_build_query(array_merge($filters, ['page' => $p]));
              ?>
              <li class="page-item <?= $p === $logsResult['page'] ? 'active' : '' ?>">
                <a class="page-link" href="<?= e(url('/presensi-posko?' . $qs)) ?>"><?= $p ?></a>
              </li>
            <?php endfor; ?>
          </ul>
        </nav>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>

  <!-- TAB 2: MONITORING PETUGAS & SESI WA -->
  <div class="tab-pane fade" id="tab-petugas">
    <div class="row g-3">
      <div class="col-lg-6">
        <div class="card-enterprise p-3 h-100">
          <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <div>
              <h6 class="fw-bold mb-0"><i class="fa-solid fa-user-check text-danger me-2"></i>Daftar Personil Piket Posko (Pegawai &amp; Relawan)</h6>
              <div class="text-muted small">
                Mode: <strong><?= !empty($settings['restrict_to_petugas_list']) ? 'Hanya Personil Terpilih (Checklist)' : 'Semua Pegawai &amp; Relawan Aktif' ?></strong>
              </div>
            </div>
            <?php if ($canManage): ?>
              <button type="button" class="btn btn-outline-success btn-sm" data-bs-toggle="modal" data-bs-target="#modalAddRelawan">
                <i class="fa-solid fa-user-plus me-1"></i>Tambah Relawan
              </button>
            <?php endif; ?>
          </div>
          <div class="row g-2 mb-2">
            <div class="col-7">
              <input type="text" id="filterPersonilSearch" class="form-control form-control-sm" placeholder="Cari nama atau nomor WA...">
            </div>
            <div class="col-5">
              <select id="filterPersonilType" class="form-select form-select-sm">
                <option value="">Semua Personil</option>
                <option value="active_piket">Hanya Piket Aktif</option>
                <option value="pegawai">Hanya Pegawai</option>
                <option value="relawan">Hanya Relawan</option>
              </select>
            </div>
          </div>
          <form method="POST" action="<?= e(url('/presensi-posko/petugas/save-roster')) ?>">
            <?= csrf_field() ?>
            <div class="table-responsive" style="max-height:380px;overflow:auto;">
              <table class="table table-sm table-striped align-middle mb-0" id="tblPersonilPosko" style="font-size:0.84rem;">
                <thead>
                  <tr>
                    <?php if ($canManage): ?><th style="width:32px;" class="text-center">Piket</th><?php endif; ?>
                    <th>Nama Personil</th>
                    <th>Unit / Jabatan</th>
                    <th>No. WA</th>
                    <th class="text-end">Status</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($employees as $emp): ?>
                  <?php
                    $isRelawan = (($emp['person_type'] ?? 'pegawai') === 'relawan') || (($emp['employment_status'] ?? '') === 'relawan');
                    $isPiketAktif = !empty($emp['petugas_aktif']);
                  ?>
                  <tr data-ptype="<?= $isRelawan ? 'relawan' : 'pegawai' ?>" data-piket="<?= $isPiketAktif ? '1' : '0' ?>" data-search="<?= e(mb_strtolower($emp['name'] . ' ' . ($emp['phone_wa'] ?? '') . ' ' . ($emp['position'] ?? ''))) ?>">
                    <?php if ($canManage): ?>
                    <td class="text-center">
                      <input type="checkbox" class="form-check-input personil-piket-chk" name="petugas_ids[]" value="<?= (int) $emp['id'] ?>" <?= $isPiketAktif ? 'checked' : '' ?>>
                    </td>
                    <?php endif; ?>
                    <td class="fw-semibold">
                      <?= e($emp['name']) ?>
                      <?php if ($isRelawan): ?>
                        <span class="badge bg-success-subtle text-success ms-1">Relawan</span>
                      <?php else: ?>
                        <span class="badge bg-primary-subtle text-primary ms-1">Pegawai</span>
                      <?php endif; ?>
                      <?= empty($emp['is_active']) ? '<span class="badge bg-secondary ms-1">Nonaktif</span>' : '' ?>
                    </td>
                    <td class="small"><?= e(($emp['position'] ?: '-') . ($emp['bagian_name'] ? ' — ' . $emp['bagian_name'] : '')) ?></td>
                    <td class="font-monospace small"><?= e($emp['phone_wa'] ?: '-') ?></td>
                    <td class="text-end">
                      <span class="badge bg-<?= $isPiketAktif ? 'success' : 'secondary' ?>"><?= $isPiketAktif ? 'Piket Aktif' : 'Bukan Piket' ?></span>
                    </td>
                  </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <?php if ($canManage): ?>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2 pt-2 border-top">
              <span class="small text-muted"><strong id="piketSelectedCount">0</strong> personil piket dipilih</span>
              <button type="submit" class="btn btn-pmi btn-sm"><i class="fa-solid fa-floppy-disk me-1"></i>Simpan Daftar Personil Piket</button>
            </div>
            <?php endif; ?>
          </form>
        </div>
      </div>

      <div class="col-lg-6">
        <div class="card-enterprise p-3 h-100">
          <h6 class="fw-bold mb-2"><i class="fa-solid fa-mobile-screen-button text-success me-2"></i>Sesi Perangkat Terverifikasi Aktif (<?= count($activeSessions) ?>)</h6>
          <div class="text-muted small mb-3">Cabut sesi jika petugas berganti perangkat atau kehilangan HP agar wajib verifikasi WA ulang.</div>
          <?php if (empty($activeSessions)): ?>
            <div class="text-muted small text-center py-4">Belum ada sesi perangkat aktif.</div>
          <?php else: ?>
            <div class="table-responsive" style="max-height:420px;overflow:auto;">
              <table class="table table-sm table-striped align-middle mb-0" style="font-size:0.82rem;">
                <thead><tr><th>Petugas</th><th>Terakhir Dipakai</th><th>Berlaku s/d</th><th class="text-end">Aksi</th></tr></thead>
                <tbody>
                  <?php foreach ($activeSessions as $s): ?>
                  <tr>
                    <td>
                      <div class="fw-semibold"><?= e($s['emp_name']) ?></div>
                      <div class="text-muted" style="font-size:0.72rem;">IP: <?= e($s['ip_address'] ?: '-') ?></div>
                    </td>
                    <td><?= e($s['last_used_at'] ? date('d/m H:i', strtotime((string) $s['last_used_at'])) : '-') ?></td>
                    <td><?= e(date('d/m/Y H:i', strtotime((string) $s['expires_at']))) ?></td>
                    <td class="text-end">
                      <?php if ($canManage): ?>
                      <form method="POST" action="<?= e(url('/presensi-posko/sessions/' . (int) $s['id'] . '/revoke')) ?>" onsubmit="return confirm('Cabut sesi verifikasi milik <?= e($s['emp_name']) ?>?');">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2">Cabut Sesi</button>
                      </form>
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
    </div>
  </div>

  <!-- TAB 3: LAPORAN & REKAP WA PER SHIFT -->
  <div class="tab-pane fade" id="tab-laporan">
    <div class="card-enterprise p-4 mb-3">
      <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 pb-2 border-bottom gap-2">
        <div>
          <h6 class="fw-bold mb-0"><i class="fa-brands fa-whatsapp text-success me-2"></i>Kirim Rekap Presensi Piket per Shift ke Grup / Perorangan WA</h6>
          <div class="text-muted small">Shift Pagi: <strong>07.00 – 19.00 WIB</strong> &bull; Shift Malam: <strong>19.00 – 07.00 WIB</strong></div>
        </div>
      </div>

      <form method="POST" action="<?= e(url('/presensi-posko/recap/config')) ?>" class="row g-3 mb-4">
        <?= csrf_field() ?>
        <div class="col-lg-5">
          <label class="form-label small fw-semibold mb-1">Grup WA Tujuan Rekap Shift (bisa lebih dari 1)</label>
          <div class="border rounded p-2 bg-body-tertiary mb-2" style="max-height:150px;overflow:auto;">
            <?php $recapJids = $recapShiftConfig['group_jids'] ?? []; ?>
            <?php if (empty($waGroups)): ?>
              <div class="text-muted small py-2 text-center">Belum ada grup WA tersinkron.</div>
            <?php else: ?>
              <?php foreach ($waGroups as $wg): ?>
              <label class="form-check small mb-1" style="cursor:pointer;">
                <input class="form-check-input" type="checkbox" name="recap_group_jids[]" value="<?= e($wg['jid']) ?>" <?= in_array($wg['jid'], $recapJids, true) ? 'checked' : '' ?>>
                <span class="fw-semibold"><?= e($wg['name']) ?></span>
              </label>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
          <input type="text" name="recap_manual_group_jids" class="form-control form-control-sm" placeholder="JID Grup tambahan (opsional): 120363xxxx@g.us">
        </div>

        <div class="col-lg-4">
          <label class="form-label small fw-semibold mb-1">Nomor WA Perorangan Tujuan (opsional)</label>
          <textarea name="recap_phones" rows="3" class="form-control form-control-sm mb-2" placeholder="0812xxxx, 0818xxxx (pisahkan koma/baris)"><?= e((string) ($recapShiftConfig['phones_raw'] ?? '')) ?></textarea>
          <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" name="recap_enabled" id="chkRecapShiftEn" <?= !empty($recapShiftConfig['enabled']) ? 'checked' : '' ?>>
            <label class="form-check-label small fw-semibold" for="chkRecapShiftEn">Aktifkan Kirim Rekap Otomatis Harian</label>
          </div>
        </div>

        <div class="col-lg-3">
          <label class="form-label small fw-semibold mb-1">Jam Kirim Rekap Shift Pagi (WIB)</label>
          <input type="time" name="recap_time_pagi" class="form-control form-control-sm mb-2" value="<?= e((string) ($recapShiftConfig['time_pagi'] ?? '08:30')) ?>">
          <label class="form-label small fw-semibold mb-1">Jam Kirim Rekap Shift Malam (WIB)</label>
          <input type="time" name="recap_time_malam" class="form-control form-control-sm mb-2" value="<?= e((string) ($recapShiftConfig['time_malam'] ?? '20:30')) ?>">
          <?php if ($canManage): ?>
          <button type="submit" class="btn btn-pmi btn-sm w-100"><i class="fa-solid fa-floppy-disk me-1"></i>Simpan Tujuan &amp; Jadwal</button>
          <?php endif; ?>
        </div>
      </form>

      <?php if ($canManage): ?>
      <form method="POST" action="<?= e(url('/presensi-posko/recap/send')) ?>" class="p-3 rounded bg-body-tertiary border d-flex flex-wrap align-items-center justify-content-between gap-2">
        <?= csrf_field() ?>
        <div class="d-flex align-items-center gap-2">
          <label class="small fw-semibold mb-0">Tanggal Rekap:</label>
          <input type="date" name="recap_date" class="form-control form-control-sm" style="width:auto;" value="<?= e(date('Y-m-d')) ?>">
        </div>
        <div class="d-flex flex-wrap gap-2">
          <button type="submit" name="shift" value="pagi" class="btn btn-warning btn-sm fw-semibold">☀️ Kirim Rekap Shift Pagi (07–19)</button>
          <button type="submit" name="shift" value="malam" class="btn btn-dark btn-sm fw-semibold">🌙 Kirim Rekap Shift Malam (19–07)</button>
          <button type="submit" name="shift" value="all" class="btn btn-success btn-sm fw-semibold"><i class="fa-brands fa-whatsapp me-1"></i>Kirim Rekap 2 Shift</button>
        </div>
      </form>
      <?php endif; ?>
    </div>

    <div class="card-enterprise p-4">
      <h6 class="fw-bold mb-3"><i class="fa-solid fa-file-arrow-down text-danger me-2"></i>Export Laporan Presensi Petugas Piket Posko</h6>
      <form method="GET" action="<?= e(url('/presensi-posko/export')) ?>" target="_blank" class="row g-3">
        <div class="col-md-2">
          <label class="form-label small fw-semibold">Dari Tanggal</label>
          <input type="date" name="date_from" class="form-control form-control-sm" value="<?= e(date('Y-m-01')) ?>">
        </div>
        <div class="col-md-2">
          <label class="form-label small fw-semibold">Sampai Tanggal</label>
          <input type="date" name="date_to" class="form-control form-control-sm" value="<?= e(date('Y-m-d')) ?>">
        </div>
        <div class="col-md-2">
          <label class="form-label small fw-semibold">Shift</label>
          <select name="shift_type" class="form-select form-select-sm">
            <option value="">Semua Shift</option>
            <option value="pagi">Shift Pagi (07–19)</option>
            <option value="malam">Shift Malam (19–07)</option>
          </select>
        </div>
        <div class="col-md-3">
          <label class="form-label small fw-semibold">Petugas (Opsional)</label>
          <select name="pegawai_id" class="form-select form-select-sm">
            <option value="">Semua Petugas</option>
            <?php foreach ($employees as $emp): ?>
              <option value="<?= (int) $emp['id'] ?>"><?= e($emp['name']) ?><?= ($emp['person_type'] ?? 'pegawai') === 'relawan' ? ' [Relawan]' : '' ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-3">
          <label class="form-label small fw-semibold">Status Presensi</label>
          <select name="status" class="form-select form-select-sm">
            <option value="">Semua Status</option>
            <?php foreach (['SEDANG_BERTUGAS', 'SELESAI', 'TERLAMBAT', 'PERLU_VERIFIKASI'] as $st): ?>
              <option value="<?= $st ?>"><?= $st ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-12 d-flex flex-wrap gap-2 pt-2">
          <button type="submit" name="format" value="excel" class="btn btn-success btn-sm"><i class="fa-solid fa-file-excel me-1"></i>Export Excel (.xls)</button>
          <button type="submit" name="format" value="csv" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-file-csv me-1"></i>Export CSV</button>
          <button type="submit" name="format" value="pdf" class="btn btn-danger btn-sm"><i class="fa-solid fa-file-pdf me-1"></i>Export PDF / Cetak</button>
        </div>
      </form>
    </div>
  </div>

  <!-- TAB 4: PENGATURAN POSKO, GEOFENCING, JADWAL & INTEGRASI -->
  <div class="tab-pane fade" id="tab-settings">
    <form method="POST" action="<?= e(url('/presensi-posko/settings')) ?>" class="card-enterprise p-4">
      <?= csrf_field() ?>
      <div class="row g-4">
        <div class="col-lg-6">
          <h6 class="fw-bold mb-3"><i class="fa-solid fa-map-pin text-danger me-2"></i>Pengaturan Lokasi Posko &amp; Geofencing</h6>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Nama Lokasi Posko</label>
            <input type="text" name="nama_posko" class="form-control form-control-sm" value="<?= e((string) $settings['nama_posko']) ?>" required>
          </div>
          <div class="row g-2 mb-2">
            <div class="col-6">
              <label class="form-label small fw-semibold">Latitude</label>
              <input type="number" step="0.0000001" name="latitude" id="setLat" class="form-control form-control-sm" value="<?= e((string) $settings['latitude']) ?>" required>
            </div>
            <div class="col-6">
              <label class="form-label small fw-semibold">Longitude</label>
              <input type="number" step="0.0000001" name="longitude" id="setLng" class="form-control form-control-sm" value="<?= e((string) $settings['longitude']) ?>" required>
            </div>
          </div>
          <div class="row g-2 mb-3">
            <div class="col-4">
              <label class="form-label small fw-semibold">Radius (meter)</label>
              <input type="number" min="10" max="50000" name="radius_meter" id="setRadius" class="form-control form-control-sm" value="<?= (int) $settings['radius_meter'] ?>">
            </div>
            <div class="col-4">
              <label class="form-label small fw-semibold">Maks. Akurasi GPS (m)</label>
              <input type="number" min="10" max="5000" name="max_gps_accuracy" class="form-control form-control-sm" value="<?= (int) $settings['max_gps_accuracy'] ?>">
            </div>
            <div class="col-4">
              <label class="form-label small fw-semibold">Masa Sesi WA (hari)</label>
              <input type="number" min="1" max="365" name="session_expiry_days" class="form-control form-control-sm" value="<?= (int) $settings['session_expiry_days'] ?>">
            </div>
          </div>

          <div class="form-check form-switch mb-2">
            <input class="form-check-input" type="checkbox" name="geofence_enabled" id="chkGeofence" <?= !empty($settings['geofence_enabled']) ? 'checked' : '' ?>>
            <label class="form-check-label small fw-semibold" for="chkGeofence">Aktifkan Validasi Radius Geofencing</label>
          </div>
          <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" name="restrict_to_petugas_list" id="chkRestrict" <?= !empty($settings['restrict_to_petugas_list']) ? 'checked' : '' ?>>
            <label class="form-check-label small fw-semibold" for="chkRestrict">Batasi Hanya Pegawai/Relawan yang Aktif di Tab Monitoring Petugas</label>
          </div>

          <h6 class="fw-bold mb-2 pt-2 border-top"><i class="fa-regular fa-clock text-primary me-2"></i>Pengaturan Jadwal Piket &amp; Keterlambatan</h6>
          <div class="form-check form-switch mb-2">
            <input class="form-check-input" type="checkbox" name="jadwal_enabled" id="chkJadwal" <?= !empty($settings['jadwal_enabled']) ? 'checked' : '' ?>>
            <label class="form-check-label small fw-semibold" for="chkJadwal">Aktifkan Deteksi Status TERLAMBAT Sesuai Jadwal</label>
          </div>
          <div class="row g-2">
            <div class="col-4">
              <label class="form-label small fw-semibold">Jam Mulai Piket</label>
              <input type="time" name="jadwal_mulai" class="form-control form-control-sm" value="<?= e(substr((string) $settings['jadwal_mulai'], 0, 5)) ?>">
            </div>
            <div class="col-4">
              <label class="form-label small fw-semibold">Jam Selesai Piket</label>
              <input type="time" name="jadwal_selesai" class="form-control form-control-sm" value="<?= e(substr((string) $settings['jadwal_selesai'], 0, 5)) ?>">
            </div>
            <div class="col-4">
              <label class="form-label small fw-semibold">Toleransi (menit)</label>
              <input type="number" min="0" max="240" name="toleransi_terlambat_menit" class="form-control form-control-sm" value="<?= (int) $settings['toleransi_terlambat_menit'] ?>">
            </div>
          </div>
        </div>

        <div class="col-lg-6">
          <label class="form-label small fw-semibold">Klik Peta untuk Mengubah Titik Posko &amp; Pratinjau Radius</label>
          <div id="poskoConfigMap" style="height:260px;border-radius:12px;border:1px solid #cbd5e1;" class="mb-3"></div>

          <h6 class="fw-bold mb-2"><i class="fa-brands fa-whatsapp text-success me-2"></i>Template WhatsApp &amp; Integrasi WAGW / n8n</h6>
          <div class="row g-2 mb-2">
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Nomor WhatsApp Bot WAGW</label>
              <input type="text" name="bot_wa_number" class="form-control form-control-sm" value="<?= e((string) $settings['bot_wa_number']) ?>" placeholder="628xxxxxxxxxx (kosong = default)">
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Reverse Geocoder</label>
              <select name="geocoder_provider" class="form-select form-select-sm">
                <option value="nominatim" <?= ($settings['geocoder_provider'] ?? 'nominatim') === 'nominatim' ? 'selected' : '' ?>>OpenStreetMap Nominatim</option>
                <option value="disabled" <?= ($settings['geocoder_provider'] ?? '') === 'disabled' ? 'selected' : '' ?>>Nonaktif (Hanya Koordinat)</option>
              </select>
            </div>
          </div>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Template Pesan Verifikasi Petugas (<code>{KODE}</code>)</label>
            <textarea name="wa_verify_template" rows="2" class="form-control form-control-sm"><?= e((string) $settings['wa_verify_template']) ?></textarea>
          </div>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Template Balasan Sukses Bot WA (<code>{NAMA}</code>, <code>{UNIT}</code>, <code>{EXPIRY}</code>, <code>{LINK}</code>)</label>
            <textarea name="wa_reply_success_template" rows="3" class="form-control form-control-sm"><?= e((string) $settings['wa_reply_success_template']) ?></textarea>
          </div>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Endpoint Webhook Verifikasi WAGW / n8n</label>
            <input type="text" class="form-control form-control-sm font-monospace bg-light" value="<?= e($webhookVerifyUrl) ?>" readonly>
            <div class="form-text" style="font-size:0.74rem;">Gunakan header <code>X-WAGW-Signature</code> (HMAC SHA-256) atau <code>X-PMI-Webhook-Secret</code>. Pesan ke chatbot WAGW yang ada juga otomatis diproses.</div>
          </div>
          <input type="hidden" name="geocoder_url" value="<?= e((string) $settings['geocoder_url']) ?>">
          <input type="hidden" name="n8n_webhook_url" value="<?= e((string) $settings['n8n_webhook_url']) ?>">

          <div class="mt-3 pt-2 border-top">
            <label class="form-label small fw-semibold mb-1"><i class="fa-brands fa-whatsapp text-success me-1"></i>Grup WA Tujuan Share Link Presensi (ditentukan di awal)</label>
            <div class="border rounded p-2 bg-body-tertiary mb-2" style="max-height:130px;overflow:auto;">
              <?php $savedShareJids = $shareTargets['group_jids'] ?? []; ?>
              <?php if (empty($waGroups)): ?>
                <div class="text-muted small py-1 text-center">Belum ada grup WA tersinkron.</div>
              <?php else: ?>
                <?php foreach ($waGroups as $wg): ?>
                <label class="form-check small mb-1" style="cursor:pointer;">
                  <input class="form-check-input" type="checkbox" name="share_group_jids[]" value="<?= e($wg['jid']) ?>" <?= in_array($wg['jid'], $savedShareJids, true) ? 'checked' : '' ?>>
                  <span class="fw-semibold"><?= e($wg['name']) ?></span>
                </label>
                <?php endforeach; ?>
              <?php endif; ?>
            </div>
            <input type="text" name="share_manual_phones" class="form-control form-control-sm" value="<?= e((string) ($shareTargets['phones_raw'] ?? '')) ?>" placeholder="Nomor WA pribadi tujuan share (opsional, pisahkan koma)">
          </div>
        </div>
      </div>

      <?php if ($canManage): ?>
      <div class="mt-3 pt-3 border-top text-end">
        <button type="submit" class="btn btn-pmi"><i class="fa-solid fa-floppy-disk me-1"></i>Simpan Pengaturan Posko &amp; Jadwal</button>
      </div>
      <?php endif; ?>
    </form>
  </div>

  <!-- TAB 5: RIWAYAT VERIFIKASI WA -->
  <div class="tab-pane fade" id="tab-verif">
    <div class="card-enterprise p-3">
      <h6 class="fw-bold mb-3"><i class="fa-brands fa-whatsapp text-success me-2"></i>Riwayat Verifikasi WhatsApp (100 Terbaru)</h6>
      <div class="table-responsive">
        <table class="table table-sm table-striped align-middle mb-0" style="font-size:0.83rem;">
          <thead><tr><th>Waktu</th><th>No. WhatsApp</th><th>Pegawai</th><th>Kode</th><th>Status</th><th>Sumber</th><th>Keterangan</th></tr></thead>
          <tbody>
            <?php foreach ($verifLogs as $vl): ?>
            <tr>
              <td class="text-nowrap"><?= e(date('d/m/Y H:i:s', strtotime((string) $vl['waktu_verifikasi']))) ?></td>
              <td class="font-monospace"><?= e($vl['nomor_whatsapp']) ?></td>
              <td><?= e($vl['emp_name'] ?: '-') ?></td>
              <td class="font-monospace small"><?= e($vl['challenge_code'] ?: '-') ?></td>
              <td><span class="badge bg-<?= $vl['status_verifikasi'] === 'verified' ? 'success' : 'danger' ?>"><?= e($vl['status_verifikasi']) ?></span></td>
              <td><?= e($vl['sumber_verifikasi']) ?></td>
              <td class="small text-muted"><?= e($vl['keterangan'] ?: '-') ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- TAB 6: AUDIT LOG -->
  <div class="tab-pane fade" id="tab-audit">
    <div class="card-enterprise p-3">
      <h6 class="fw-bold mb-3"><i class="fa-solid fa-shield-halved text-danger me-2"></i>Audit Log Aktivitas Modul Presensi Posko</h6>
      <div class="table-responsive">
        <table class="table table-sm table-striped align-middle mb-0" style="font-size:0.83rem;">
          <thead><tr><th>Waktu</th><th>Administrator</th><th>Aksi</th><th>Deskripsi</th><th>IP</th></tr></thead>
          <tbody>
            <?php foreach ($auditLogs as $al): ?>
            <tr>
              <td class="text-nowrap"><?= e(date('d/m/Y H:i:s', strtotime((string) $al['created_at']))) ?></td>
              <td class="fw-semibold"><?= e($al['user_name']) ?></td>
              <td><code><?= e($al['action']) ?></code></td>
              <td><?= e($al['description'] ?: '-') ?></td>
              <td class="font-monospace small"><?= e($al['ip_address'] ?: '-') ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<?php if ($canManage): ?>
<!-- Modal Share Link & Tata Cara Presensi ke Grup WA -->
<?php $savedShareJids = $shareTargets['group_jids'] ?? []; ?>
<div class="modal fade" id="modalSharePresensiWa" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <form method="POST" action="<?= e(url('/presensi-posko/share-wa')) ?>" id="formSharePresensiWa" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header">
        <h6 class="modal-title fw-bold"><i class="fa-brands fa-whatsapp text-success me-2"></i>Tentukan Grup WA &amp; Share Link Presensi</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-warning py-2 px-3 small mb-3" id="shareTargetNotice">
          <i class="fa-solid fa-circle-info me-1"></i>Tentukan dan centang terlebih dahulu Grup WA yang akan dituju sebelum mengirim pesan. Anda juga bisa klik <strong>Simpan Grup Tujuan</strong> terlebih dahulu tanpa langsung mengirim.
        </div>
        <div class="row g-3">
          <div class="col-md-5">
            <label class="form-label small fw-semibold mb-1">Pilih Grup WA Tujuan (bisa lebih dari 1)</label>
            <div class="border rounded p-2 bg-body-tertiary mb-2" style="max-height:200px;overflow:auto;">
              <?php if (empty($waGroups)): ?>
                <div class="text-muted small py-2 text-center">Belum ada grup WA tersinkron. Gunakan JID manual di bawah atau sinkronkan grup di menu WhatsApp AI Chatbot.</div>
              <?php else: ?>
                <?php foreach ($waGroups as $wg): ?>
                <label class="form-check small mb-1" style="cursor:pointer;">
                  <input class="form-check-input share-group-chk" type="checkbox" name="group_jids[]" value="<?= e($wg['jid']) ?>" <?= in_array($wg['jid'], $savedShareJids, true) ? 'checked' : '' ?>>
                  <span class="fw-semibold"><?= e($wg['name']) ?></span>
                </label>
                <?php endforeach; ?>
              <?php endif; ?>
            </div>
            <label class="form-label small fw-semibold mb-1">JID Grup Tambahan (opsional)</label>
            <input type="text" name="manual_group_jids" id="shareManualGroups" class="form-control form-control-sm mb-2" placeholder="120363xxxx@g.us (pisahkan koma)">
            <label class="form-label small fw-semibold mb-1">Nomor WA Pribadi Tujuan (opsional)</label>
            <input type="text" name="manual_phones" id="shareManualPhones" class="form-control form-control-sm" value="<?= e((string) ($shareTargets['phones_raw'] ?? '')) ?>" placeholder="0812xxxx, 0818xxxx">
          </div>
          <div class="col-md-7">
            <div class="d-flex justify-content-between align-items-center mb-1">
              <label class="form-label small fw-semibold mb-0">Isi Pesan (Link &amp; Tata Cara Presensi)</label>
              <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" onclick="navigator.clipboard.writeText(document.getElementById('sharePresensiMessage').value);this.innerHTML='<i class=\'fa-solid fa-check me-1\'></i>Tersalin';">
                <i class="fa-regular fa-copy me-1"></i>Salin Pesan
              </button>
            </div>
            <textarea name="share_message" id="sharePresensiMessage" rows="15" class="form-control form-control-sm font-monospace" style="font-size:0.78rem;"><?= e((string) ($defaultShareMessage ?? '')) ?></textarea>
          </div>
        </div>
      </div>
      <div class="modal-footer justify-content-between">
        <button type="submit" name="action_mode" value="save_only" class="btn btn-outline-primary btn-sm">
          <i class="fa-solid fa-floppy-disk me-1"></i>Simpan Grup Tujuan Saja
        </button>
        <div class="d-flex gap-2">
          <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
          <button type="submit" name="action_mode" value="send" id="btnSendShareWa" class="btn btn-success btn-sm fw-semibold" onclick="return confirmSharePresensiWa();">
            <i class="fa-brands fa-whatsapp me-1"></i>Kirim ke Grup Terpilih Sekarang
          </button>
        </div>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php if ($canManage): ?>
<!-- Modal Tambah Relawan Posko -->
<div class="modal fade" id="modalAddRelawan" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" action="<?= e(url('/presensi-posko/petugas/add-relawan')) ?>" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header">
        <h6 class="modal-title fw-bold"><i class="fa-solid fa-user-plus text-success me-2"></i>Tambah Relawan Piket Posko</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="mb-2">
          <label class="form-label small fw-semibold">Nama Lengkap Relawan</label>
          <input type="text" name="name" class="form-control form-control-sm" required placeholder="cth: Ahmad Fajar">
        </div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Nomor WhatsApp (Wajib)</label>
          <input type="text" name="phone_wa" class="form-control form-control-sm" required placeholder="0812xxxxxxxx / 62812xxxxxxxx">
          <div class="form-text" style="font-size:0.74rem;">Digunakan untuk verifikasi otomatis saat relawan membuka link presensi.</div>
        </div>
        <div class="row g-2">
          <div class="col-6">
            <label class="form-label small fw-semibold">Peran / Jabatan</label>
            <input type="text" name="position" class="form-control form-control-sm" value="Relawan Posko" placeholder="KSR / TSR / Driver MJ">
          </div>
          <div class="col-6">
            <label class="form-label small fw-semibold">Unit / Posko</label>
            <input type="text" name="unit_name" class="form-control form-control-sm" value="Relawan / Posko">
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-success btn-sm fw-semibold"><i class="fa-solid fa-floppy-disk me-1"></i>Simpan Relawan</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  if (window.location.hash) {
    var btn = document.querySelector('#presensiTabs button[data-bs-target="' + window.location.hash + '"]');
    if (btn && window.bootstrap) {
      new bootstrap.Tab(btn).show();
    }
  }

  var mapEl = document.getElementById('poskoConfigMap');
  var configMap = null;
  var marker = null;
  var circle = null;

  function initConfigMap() {
    if (!mapEl || !window.L) return;
    if (configMap) {
      setTimeout(function () { configMap.invalidateSize(); }, 180);
      return;
    }
    var lat = parseFloat(document.getElementById('setLat').value) || -7.030175;
    var lng = parseFloat(document.getElementById('setLng').value) || 110.455337;
    var rad = parseInt(document.getElementById('setRadius').value, 10) || 100;

    configMap = L.map(mapEl).setView([lat, lng], 16);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      attribution: '&copy; OpenStreetMap'
    }).addTo(configMap);

    marker = L.marker([lat, lng]).addTo(configMap);
    circle = L.circle([lat, lng], { radius: rad, color: '#D71920', fillOpacity: 0.15 }).addTo(configMap);

    configMap.on('click', function (e) {
      document.getElementById('setLat').value = e.latlng.lat.toFixed(7);
      document.getElementById('setLng').value = e.latlng.lng.toFixed(7);
      marker.setLatLng(e.latlng);
      circle.setLatLng(e.latlng);
    });

    document.getElementById('setRadius').addEventListener('input', function () {
      var r = parseInt(this.value, 10) || 100;
      if (circle) circle.setRadius(r);
    });
  }

  var tabSettingsBtn = document.querySelector('#presensiTabs button[data-bs-target="#tab-settings"]');
  if (tabSettingsBtn) {
    tabSettingsBtn.addEventListener('shown.bs.tab', initConfigMap);
    if (tabSettingsBtn.classList.contains('active')) {
      initConfigMap();
    }
  }

  var searchInp = document.getElementById('filterPersonilSearch');
  var typeSel = document.getElementById('filterPersonilType');
  function applyPersonilFilter() {
    var q = (searchInp ? searchInp.value : '').toLowerCase().trim();
    var t = typeSel ? typeSel.value : '';
    document.querySelectorAll('#tblPersonilPosko tbody tr').forEach(function (tr) {
      var matchQ = q === '' || (tr.getAttribute('data-search') || '').indexOf(q) !== -1;
      var matchT = true;
      if (t === 'active_piket') {
        matchT = tr.getAttribute('data-piket') === '1';
      } else if (t !== '') {
        matchT = tr.getAttribute('data-ptype') === t;
      }
      tr.style.display = (matchQ && matchT) ? '' : 'none';
    });
  }
  if (searchInp) searchInp.addEventListener('input', applyPersonilFilter);
  if (typeSel) typeSel.addEventListener('change', applyPersonilFilter);

  function updatePiketSelectedCount() {
    var el = document.getElementById('piketSelectedCount');
    if (el) el.textContent = document.querySelectorAll('.personil-piket-chk:checked').length;
  }
  document.querySelectorAll('.personil-piket-chk').forEach(function (chk) {
    chk.addEventListener('change', updatePiketSelectedCount);
  });
  updatePiketSelectedCount();

  function countSelectedShareTargets() {
    var chks = document.querySelectorAll('.share-group-chk:checked').length;
    var mg = (document.getElementById('shareManualGroups')?.value || '').trim();
    var mp = (document.getElementById('shareManualPhones')?.value || '').trim();
    var extra = (mg ? mg.split(/[\r\n,;]+/).filter(Boolean).length : 0) + (mp ? mp.split(/[\r\n,;]+/).filter(Boolean).length : 0);
    return chks + extra;
  }
  function updateShareSendBtnState() {
    var btn = document.getElementById('btnSendShareWa');
    var notice = document.getElementById('shareTargetNotice');
    if (!btn) return;
    var cnt = countSelectedShareTargets();
    btn.disabled = cnt === 0;
    if (notice) {
      if (cnt === 0) {
        notice.className = 'alert alert-warning py-2 px-3 small mb-3';
        notice.innerHTML = '<i class="fa-solid fa-circle-info me-1"></i>Belum ada grup/nomor WA yang dipilih. Centang grup WA yang dituju terlebih dahulu.';
      } else {
        notice.className = 'alert alert-success py-2 px-3 small mb-3';
        notice.innerHTML = '<i class="fa-solid fa-circle-check me-1"></i><strong>' + cnt + ' tujuan WA</strong> siap menerima pesan link &amp; tata cara presensi.';
      }
    }
  }
  document.querySelectorAll('.share-group-chk').forEach(function (el) { el.addEventListener('change', updateShareSendBtnState); });
  var smg = document.getElementById('shareManualGroups');
  var smp = document.getElementById('shareManualPhones');
  if (smg) smg.addEventListener('input', updateShareSendBtnState);
  if (smp) smp.addEventListener('input', updateShareSendBtnState);
  updateShareSendBtnState();

  window.confirmSharePresensiWa = function () {
    var cnt = countSelectedShareTargets();
    if (cnt === 0) {
      alert('Pilih minimal satu grup WhatsApp atau masukkan nomor WA tujuan terlebih dahulu.');
      return false;
    }
    return confirm('Kirim informasi link & tata cara presensi ke ' + cnt + ' grup/nomor WhatsApp yang dipilih?');
  };
});
</script>
