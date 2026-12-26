<?php
  $pendingAppCount = (int) ($eofficeOpsStatus['pending_approvals'] ?? 0);
  $activeVehCount = (int) ($eofficeOpsStatus['active_vehicles'] ?? 0);
  $vehCfg = $eofficeOpsStatus['vehicle_alert'] ?? [];
  $appCfg = $eofficeOpsStatus['approval_alert'] ?? [];
  $attCfg = $eofficeOpsStatus['attendance_recap'] ?? [];

  $activeAutoCount = 0;
  if (!empty($morningConfig['enabled'])) $activeAutoCount++;
  if (!empty($dailyAgendaConfig['enabled'])) $activeAutoCount++;
  if (!empty($birthdayConfig['enabled'])) $activeAutoCount++;
  if (!empty($attCfg['enabled'])) $activeAutoCount++;
  if (!empty($appCfg['enabled'])) $activeAutoCount++;
  if (!empty($vehCfg['enabled'])) $activeAutoCount++;
?>

<style>
  .dash-kpi-link { text-decoration: none; color: inherit; display: block; height: 100%; }
  .dash-kpi-link .card-enterprise { transition: transform .15s ease, box-shadow .15s ease, border-color .15s ease; height: 100%; }
  .dash-kpi-link:hover .card-enterprise { transform: translateY(-2px); box-shadow: 0 6px 18px rgba(15,23,42,.08); border-color: rgba(215,25,32,.35); }
  .quick-tile {
    display: flex; align-items: center; gap: .85rem;
    padding: .9rem 1rem; border-radius: 12px;
    border: 1px solid var(--border-color, #e2e8f0);
    background: var(--card-bg, #fff);
    text-decoration: none; color: inherit;
    transition: all .15s ease; height: 100%;
  }
  .quick-tile:hover {
    border-color: #D71920; transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(15,23,42,.07); color: inherit;
  }
  .quick-tile-icon {
    width: 44px; height: 44px; border-radius: 10px;
    display: flex; align-items: center; justify-content: center;
    font-size: 1.15rem; flex-shrink: 0;
  }
  .dash-nav-pills .nav-link {
    font-weight: 600; border-radius: 10px; padding: .55rem 1rem;
    color: var(--text-muted, #475569); border: 1px solid transparent;
  }
  .dash-nav-pills .nav-link.active {
    background: #D71920; color: #fff;
  }
  .dash-nav-pills .nav-link:not(.active):hover {
    background: rgba(215,25,32,.06); color: #D71920;
  }
</style>

<!-- Header Operasional -->
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <div>
    <h4 class="fw-bold mb-1">Command Center — <?= e($appSettings['unit_name'] ?? 'Virtual Office') ?></h4>
    <p class="text-muted mb-0 small">
      <i class="fa-regular fa-calendar me-1 text-danger"></i><?= e(format_date_id(date('Y-m-d'))) ?>
      &bull; Pusat kendali operasional harian <?= e($appSettings['organization_name'] ?? 'PMI Provinsi Jawa Tengah') ?>
    </p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a href="<?= e(url('/eoffice-ops')) ?>" class="btn btn-pmi btn-sm">
      <i class="fa-solid fa-building-shield me-1"></i>Monitoring E-Office
      <?php if ($pendingAppCount > 0): ?>
        <span class="badge bg-warning text-dark ms-1"><?= $pendingAppCount ?></span>
      <?php endif; ?>
    </a>
    <a href="<?= e(url('/wa-chatbot')) ?>" class="btn btn-outline-success btn-sm">
      <i class="fa-brands fa-whatsapp me-1"></i>WA Chatbot
    </a>
    <?php if (can('tasks.manage')): ?>
      <a href="<?= e(url('/tasks')) ?>" class="btn btn-outline-primary btn-sm">
        <i class="fa-solid fa-plus me-1"></i>Tugas Baru
      </a>
    <?php endif; ?>
    <a href="<?= e(url('/virtual-office')) ?>" class="btn btn-outline-secondary btn-sm">
      <i class="fa-solid fa-building-user me-1"></i>Virtual Office 2.5D
    </a>
  </div>
</div>

<!-- KPI Operasional Clickable -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-4 col-xl-2">
    <a href="<?= e(url('/eoffice-ops')) ?>" class="dash-kpi-link">
      <div class="card-enterprise kpi-card">
        <div>
          <div class="kpi-label">Perlu Approval</div>
          <div class="kpi-value <?= $pendingAppCount > 0 ? 'text-danger' : 'text-success' ?>"><?= $pendingAppCount ?></div>
          <div class="text-muted" style="font-size:0.72rem;">Cuti, Ijin, DL, Kasbon</div>
        </div>
        <div class="kpi-icon bg-danger-subtle text-danger"><i class="fa-solid fa-clipboard-check"></i></div>
      </div>
    </a>
  </div>
  <div class="col-6 col-md-4 col-xl-2">
    <a href="<?= e(url('/eoffice-ops#tab-kendaraan')) ?>" class="dash-kpi-link">
      <div class="card-enterprise kpi-card">
        <div>
          <div class="kpi-label">Kendaraan Keluar</div>
          <div class="kpi-value text-primary"><?= $activeVehCount ?></div>
          <div class="text-muted" style="font-size:0.72rem;">Belum kembali</div>
        </div>
        <div class="kpi-icon bg-primary-subtle text-primary"><i class="fa-solid fa-car-side"></i></div>
      </div>
    </a>
  </div>
  <div class="col-6 col-md-4 col-xl-2">
    <a href="<?= e(url('/tasks')) ?>" class="dash-kpi-link">
      <div class="card-enterprise kpi-card">
        <div>
          <div class="kpi-label">Tugas Aktif</div>
          <div class="kpi-value"><?= (int) $kpis['tasks_active'] ?></div>
          <div class="text-muted" style="font-size:0.72rem;">Selesai: <?= (int) $kpis['tasks_completed'] ?><?= (int) $kpis['tasks_overdue'] > 0 ? ' • <span class="text-danger">' . (int) $kpis['tasks_overdue'] . ' telat</span>' : '' ?></div>
        </div>
        <div class="kpi-icon bg-warning-subtle text-warning"><i class="fa-solid fa-list-check"></i></div>
      </div>
    </a>
  </div>
  <div class="col-6 col-md-4 col-xl-2">
    <a href="<?= e(url('/meetings')) ?>" class="dash-kpi-link">
      <div class="card-enterprise kpi-card">
        <div>
          <div class="kpi-label">Agenda Mendatang</div>
          <div class="kpi-value text-info"><?= count($upcomingAgendas ?? []) ?></div>
          <div class="text-muted" style="font-size:0.72rem;">Jadwal terdata</div>
        </div>
        <div class="kpi-icon bg-info-subtle text-info"><i class="fa-solid fa-calendar-days"></i></div>
      </div>
    </a>
  </div>
  <div class="col-6 col-md-4 col-xl-2">
    <a href="<?= e(url('/newsroom')) ?>" class="dash-kpi-link">
      <div class="card-enterprise kpi-card">
        <div>
          <div class="kpi-label">Berita &amp; Medsos</div>
          <div class="kpi-value"><?= (int) $kpis['news_published'] ?> / <?= (int) $kpis['social_posts'] ?></div>
          <div class="text-muted" style="font-size:0.72rem;">Publikasi Humas</div>
        </div>
        <div class="kpi-icon bg-success-subtle text-success"><i class="fa-solid fa-newspaper"></i></div>
      </div>
    </a>
  </div>
  <div class="col-6 col-md-4 col-xl-2">
    <a href="<?= e(url('/ai/chat')) ?>" class="dash-kpi-link">
      <div class="card-enterprise kpi-card">
        <div>
          <div class="kpi-label">Aktivitas AI</div>
          <div class="kpi-value text-primary"><?= (int) $kpis['ai_requests'] ?></div>
          <div class="text-muted" style="font-size:0.72rem;"><?= number_format((int) $kpis['ai_tokens']) ?> token</div>
        </div>
        <div class="kpi-icon bg-primary-subtle text-primary"><i class="fa-solid fa-microchip"></i></div>
      </div>
    </a>
  </div>
</div>

<!-- Navigasi Tab Dashboard Operasional -->
<div class="card-enterprise p-2 mb-3">
  <ul class="nav nav-pills dash-nav-pills gap-1 flex-wrap" id="dashMainTabs" role="tablist">
    <li class="nav-item" role="presentation">
      <button class="nav-link active" id="tab-ops-btn" data-bs-toggle="pill" data-bs-target="#tab-ops" type="button" role="tab">
        <i class="fa-solid fa-compass me-1"></i>Akses Cepat &amp; Ringkasan
      </button>
    </li>
    <?php if (can('admin_office.manage')): ?>
    <li class="nav-item" role="presentation">
      <button class="nav-link" id="tab-auto-btn" data-bs-toggle="pill" data-bs-target="#tab-auto" type="button" role="tab">
        <i class="fa-brands fa-whatsapp me-1"></i>Jadwal Otomatis WA
        <span class="badge bg-success-subtle text-success ms-1"><?= $activeAutoCount ?>/6 Aktif</span>
      </button>
    </li>
    <?php endif; ?>
    <li class="nav-item" role="presentation">
      <button class="nav-link" id="tab-charts-btn" data-bs-toggle="pill" data-bs-target="#tab-charts" type="button" role="tab">
        <i class="fa-solid fa-chart-pie me-1"></i>Analitik &amp; Grafik
      </button>
    </li>
  </ul>
</div>

<div class="tab-content" id="dashMainTabContent">
  <!-- TAB 1: AKSES CEPAT & RINGKASAN HARIAN -->
  <div class="tab-pane fade show active" id="tab-ops" role="tabpanel">
    <!-- Panel Akses Cepat Operasional -->
    <div class="card-enterprise p-3 mb-4">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0"><i class="fa-solid fa-bolt text-danger me-2"></i>Akses Cepat Operasional Harian</h6>
        <span class="text-muted small">Pilih menu yang ingin dioperasionalkan</span>
      </div>
      <div class="row g-3">
        <div class="col-sm-6 col-lg-3">
          <a href="<?= e(url('/eoffice-ops')) ?>" class="quick-tile">
            <div class="quick-tile-icon bg-danger-subtle text-danger"><i class="fa-solid fa-building-shield"></i></div>
            <div>
              <div class="fw-bold small">Monitoring E-Office</div>
              <div class="text-muted" style="font-size:0.75rem;">Approval, Presensi, DL, Kendaraan &amp; Surat</div>
            </div>
          </a>
        </div>
        <div class="col-sm-6 col-lg-3">
          <a href="<?= e(url('/wa-chatbot')) ?>" class="quick-tile">
            <div class="quick-tile-icon bg-success-subtle text-success"><i class="fa-brands fa-whatsapp"></i></div>
            <div>
              <div class="fw-bold small">WhatsApp AI Chatbot</div>
              <div class="text-muted" style="font-size:0.75rem;">Grup, Whitelist, Log &amp; Koneksi WAGW</div>
            </div>
          </a>
        </div>
        <div class="col-sm-6 col-lg-3">
          <a href="<?= e(url('/wa-services')) ?>" class="quick-tile">
            <div class="quick-tile-icon bg-primary-subtle text-primary"><i class="fa-solid fa-list-ol"></i></div>
            <div>
              <div class="fw-bold small">Menu Layanan WA</div>
              <div class="text-muted" style="font-size:0.75rem;">Atur Menu Utama, Kata Kunci &amp; Jawaban</div>
            </div>
          </a>
        </div>
        <div class="col-sm-6 col-lg-3">
          <a href="<?= e(url('/employees')) ?>" class="quick-tile">
            <div class="quick-tile-icon bg-warning-subtle text-warning"><i class="fa-solid fa-users-gear"></i></div>
            <div>
              <div class="fw-bold small">Data Pegawai &amp; Ultah</div>
              <div class="text-muted" style="font-size:0.75rem;">Sync SDM E-Office &amp; Ucapan Ulang Tahun</div>
            </div>
          </a>
        </div>
        <div class="col-sm-6 col-lg-3">
          <a href="<?= e(url('/meetings')) ?>" class="quick-tile">
            <div class="quick-tile-icon bg-info-subtle text-info"><i class="fa-solid fa-calendar-check"></i></div>
            <div>
              <div class="fw-bold small">Agenda &amp; Rapat</div>
              <div class="text-muted" style="font-size:0.75rem;">Jadwal Kegiatan &amp; Notulen Rapat</div>
            </div>
          </a>
        </div>
        <div class="col-sm-6 col-lg-3">
          <a href="<?= e(url('/newsroom')) ?>" class="quick-tile">
            <div class="quick-tile-icon bg-danger-subtle text-danger"><i class="fa-solid fa-pen-nib"></i></div>
            <div>
              <div class="fw-bold small">Newsroom &amp; Rilis</div>
              <div class="text-muted" style="font-size:0.75rem;">Berita, Siaran Pers &amp; Export Word/PDF</div>
            </div>
          </a>
        </div>
        <div class="col-sm-6 col-lg-3">
          <a href="<?= e(url('/social-media')) ?>" class="quick-tile">
            <div class="quick-tile-icon bg-primary-subtle text-primary"><i class="fa-solid fa-hashtag"></i></div>
            <div>
              <div class="fw-bold small">Media Sosial</div>
              <div class="text-muted" style="font-size:0.75rem;">Draft Caption &amp; Auto-Publish FB/IG</div>
            </div>
          </a>
        </div>
        <div class="col-sm-6 col-lg-3">
          <a href="<?= e(url('/earthquakes')) ?>" class="quick-tile">
            <div class="quick-tile-icon bg-warning-subtle text-danger"><i class="fa-solid fa-house-crack"></i></div>
            <div>
              <div class="fw-bold small">Alert Gempa BMKG</div>
              <div class="text-muted" style="font-size:0.75rem;">Pemantauan Gempa &amp; Broadcast WA</div>
            </div>
          </a>
        </div>
      </div>
    </div>

    <!-- 3 Kolom Ringkasan: Agenda, Aktivitas AI, Aktivitas Staf -->
    <div class="row g-3">
      <div class="col-lg-4">
        <div class="card-enterprise p-3 h-100">
          <div class="d-flex justify-content-between align-items-center mb-3">
            <h6 class="fw-bold mb-0"><i class="fa-solid fa-calendar-days text-danger me-2"></i>Agenda Mendatang</h6>
            <a href="<?= e(url('/meetings')) ?>" class="small text-decoration-none">Lihat semua</a>
          </div>
          <?php if (empty($upcomingAgendas)): ?>
            <div class="empty-state py-4"><i class="fa-regular fa-calendar"></i><div class="small">Belum ada agenda mendatang.</div></div>
          <?php else: ?>
            <div class="list-group list-group-flush">
              <?php foreach ($upcomingAgendas as $ag): ?>
                <div class="list-group-item px-0 bg-transparent">
                  <div class="fw-semibold small"><?= e($ag['title']) ?></div>
                  <div class="text-muted" style="font-size:0.76rem;">
                    <i class="fa-regular fa-clock me-1"></i><?= e(format_date_id($ag['start_datetime'], true)) ?>
                    <?php if ($ag['location']): ?> &bull; <?= e($ag['location']) ?><?php endif; ?>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <div class="col-lg-4">
        <div class="card-enterprise p-3 h-100">
          <div class="d-flex justify-content-between align-items-center mb-3">
            <h6 class="fw-bold mb-0"><i class="fa-solid fa-robot text-primary me-2"></i>Aktivitas AI Staff</h6>
            <a href="<?= e(url('/ai/chat')) ?>" class="small text-decoration-none">Buka AI</a>
          </div>
          <?php if (empty($recentAiLogs)): ?>
            <div class="empty-state py-4"><i class="fa-solid fa-microchip"></i><div class="small">Belum ada aktivitas AI tercatat.</div></div>
          <?php else: ?>
            <div class="list-group list-group-flush">
              <?php foreach ($recentAiLogs as $log): ?>
                <div class="list-group-item px-0 bg-transparent">
                  <div class="d-flex justify-content-between">
                    <span class="fw-semibold small"><?= e($log['agent_name'] ?: 'AI Assistant') ?></span>
                    <span class="badge bg-<?= $log['status'] === 'error' ? 'danger' : 'primary' ?>-subtle text-<?= $log['status'] === 'error' ? 'danger' : 'primary' ?>"><?= e($log['status']) ?></span>
                  </div>
                  <div class="text-muted" style="font-size:0.75rem;">
                    <?= e($log['user_name'] ?: 'System') ?> &bull; <?= (int) $log['total_tokens'] ?> token &bull; <?= e(format_date_id($log['created_at'], true)) ?>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <div class="col-lg-4">
        <div class="card-enterprise p-3 h-100">
          <div class="d-flex justify-content-between align-items-center mb-3">
            <h6 class="fw-bold mb-0"><i class="fa-solid fa-clock-rotate-left text-secondary me-2"></i>Aktivitas Staf Terkini</h6>
            <?php if (can('system.audit')): ?><a href="<?= e(url('/system/audit')) ?>" class="small text-decoration-none">Audit Log</a><?php endif; ?>
          </div>
          <?php if (empty($recentAudits)): ?>
            <div class="empty-state py-4"><i class="fa-solid fa-shield-halved"></i><div class="small">Belum ada aktivitas tercatat.</div></div>
          <?php else: ?>
            <div class="list-group list-group-flush">
              <?php foreach ($recentAudits as $au): ?>
                <div class="list-group-item px-0 bg-transparent">
                  <div class="small fw-semibold"><?= e($au['description'] ?: $au['action']) ?></div>
                  <div class="text-muted" style="font-size:0.74rem;">
                    <?= e($au['user_name']) ?> &bull; <span class="text-uppercase"><?= e($au['module']) ?></span> &bull; <?= e(format_date_id($au['created_at'], true)) ?>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

  <!-- TAB 2: JADWAL OTOMATIS WHATSAPP -->
  <?php if (can('admin_office.manage')): ?>
  <div class="tab-pane fade" id="tab-auto" role="tabpanel">
    <!-- Ringkasan Status Otomasi E-Office -->
    <div class="card-enterprise p-3 mb-3">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex flex-wrap align-items-center gap-2">
          <span class="fw-bold small me-1"><i class="fa-solid fa-satellite-dish text-danger me-1"></i>Status Notif E-Office:</span>
          <span class="badge bg-<?= !empty($appCfg['enabled']) ? 'success' : 'secondary' ?>">Approval (Cuti/Ijin/DL/Pengadaan/Kasbon): <?= !empty($appCfg['enabled']) ? 'ON' : 'OFF' ?></span>
          <span class="badge bg-<?= !empty($attCfg['enabled']) ? 'success' : 'secondary' ?>">Rekap Presensi: <?= !empty($attCfg['enabled']) ? 'ON (' . e($attCfg['time_1'] ?? '09:00') . ')' : 'OFF' ?></span>
          <span class="badge bg-<?= !empty($vehCfg['enabled']) ? 'success' : 'secondary' ?>">Kendaraan: <?= !empty($vehCfg['enabled']) ? 'ON' : 'OFF' ?></span>
          <span class="badge bg-<?= !empty($vehCfg['letter_enabled']) ? 'success' : 'secondary' ?>">Surat: <?= !empty($vehCfg['letter_enabled']) ? 'ON' : 'OFF' ?></span>
        </div>
        <a href="<?= e(url('/eoffice-ops')) ?>" class="btn btn-outline-danger btn-sm"><i class="fa-solid fa-sliders me-1"></i>Atur Notif E-Office</a>
      </div>
    </div>

    <div class="card-enterprise p-3 border-success border-opacity-25">
      <form method="POST" action="<?= e(url('/dashboard/auto-greetings')) ?>">
        <?= csrf_field() ?>
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
          <div>
            <h6 class="fw-bold mb-0"><i class="fa-brands fa-whatsapp text-success me-2"></i>Manajemen Ucapan &amp; Agenda Otomatis WhatsApp</h6>
            <div class="small text-muted">Atur jam kirim (WIB) dan grup WA tujuan untuk Sapaan Pagi, Agenda Harian, dan Ucapan Ulang Tahun</div>
          </div>
          <div class="d-flex flex-wrap gap-2">
            <a href="<?= e(url('/employees')) ?>" class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-cake-candles me-1"></i>Template Ultah</a>
            <a href="<?= e(url('/wa-chatbot')) ?>" class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-sun me-1"></i>Template Sapaan</a>
            <button type="submit" formaction="<?= e(url('/dashboard/daily-agenda/send')) ?>" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-paper-plane me-1"></i>Tes Kirim Agenda</button>
            <button type="submit" class="btn btn-pmi btn-sm"><i class="fa-solid fa-floppy-disk me-1"></i>Simpan Semua</button>
          </div>
        </div>

        <div class="row g-3">
          <!-- 1. Salam Sapaan Pagi -->
          <div class="col-lg-4">
            <div class="border rounded p-3 h-100 bg-body-tertiary">
              <div class="d-flex justify-content-between align-items-center mb-2">
                <div class="fw-bold"><i class="fa-solid fa-sun text-warning me-2"></i>Salam Sapaan Pagi</div>
                <label class="form-check form-switch mb-0 small fw-semibold">
                  <input class="form-check-input" type="checkbox" name="morning_greeting_enabled" <?= !empty($morningConfig['enabled']) ? 'checked' : '' ?>> Aktif
                </label>
              </div>
              <div class="row g-2 align-items-center mb-2">
                <div class="col-6">
                  <label class="form-label small fw-semibold mb-1">Jam Kirim (WIB)</label>
                  <input type="time" name="morning_greeting_send_time" class="form-control form-control-sm" value="<?= e((string) ($morningConfig['send_time'] ?? '06:00')) ?>" required>
                </div>
                <div class="col-6">
                  <label class="form-label small fw-semibold mb-1">Terakhir</label>
                  <div class="small text-muted"><?= !empty($morningConfig['last_sent_date']) ? e(format_date_id($morningConfig['last_sent_date'])) : 'Belum' ?></div>
                </div>
              </div>
              <label class="form-label small fw-semibold mb-1">Grup WA Tujuan (&gt;1):</label>
              <div class="border rounded p-2 bg-white" style="max-height:160px;overflow:auto;">
                <?php $selM = $morningConfig['group_jids'] ?? []; ?>
                <?php if (empty($waGroups)): ?>
                  <div class="small text-muted">Klik Sync Grup WA dulu.</div>
                <?php else: ?>
                  <?php foreach ($waGroups as $wg): ?>
                    <label class="form-check mb-1" style="cursor:pointer;">
                      <input class="form-check-input" type="checkbox" name="morning_greeting_group_jids[]" value="<?= e($wg['jid']) ?>" <?= in_array($wg['jid'], $selM, true) ? 'checked' : '' ?>>
                      <span class="fw-semibold"><?= e($wg['name']) ?></span>
                    </label>
                  <?php endforeach; ?>
                <?php endif; ?>
              </div>
            </div>
          </div>

          <!-- 2. Agenda Harian E-Office -->
          <div class="col-lg-4">
            <div class="border rounded p-3 h-100 bg-body-tertiary">
              <div class="d-flex justify-content-between align-items-center mb-2">
                <div class="fw-bold"><i class="fa-solid fa-calendar-day text-primary me-2"></i>Agenda Kegiatan Harian</div>
                <label class="form-check form-switch mb-0 small fw-semibold">
                  <input class="form-check-input" type="checkbox" name="daily_agenda_enabled" <?= !empty($dailyAgendaConfig['enabled']) ? 'checked' : '' ?>> Aktif
                </label>
              </div>
              <div class="row g-2 align-items-center mb-2">
                <div class="col-6">
                  <label class="form-label small fw-semibold mb-1">Jam Kirim (WIB)</label>
                  <input type="time" name="daily_agenda_send_time" class="form-control form-control-sm" value="<?= e((string) ($dailyAgendaConfig['send_time'] ?? '06:30')) ?>" required>
                </div>
                <div class="col-6">
                  <label class="form-label small fw-semibold mb-1">Terakhir</label>
                  <div class="small text-muted"><?= !empty($dailyAgendaConfig['last_sent_date']) ? e(format_date_id($dailyAgendaConfig['last_sent_date'])) : 'Belum' ?></div>
                </div>
              </div>
              <label class="form-label small fw-semibold mb-1">Grup WA Tujuan (&gt;1):</label>
              <div class="border rounded p-2 bg-white" style="max-height:160px;overflow:auto;">
                <?php $selA = $dailyAgendaConfig['group_jids'] ?? []; ?>
                <?php if (empty($waGroups)): ?>
                  <div class="small text-muted">Klik Sync Grup WA dulu.</div>
                <?php else: ?>
                  <?php foreach ($waGroups as $wg): ?>
                    <label class="form-check mb-1" style="cursor:pointer;">
                      <input class="form-check-input" type="checkbox" name="daily_agenda_group_jids[]" value="<?= e($wg['jid']) ?>" <?= in_array($wg['jid'], $selA, true) ? 'checked' : '' ?>>
                      <span class="fw-semibold"><?= e($wg['name']) ?></span>
                    </label>
                  <?php endforeach; ?>
                <?php endif; ?>
              </div>
            </div>
          </div>

          <!-- 3. Ucapan Ulang Tahun -->
          <div class="col-lg-4">
            <div class="border rounded p-3 h-100 bg-body-tertiary">
              <div class="d-flex justify-content-between align-items-center mb-2">
                <div class="fw-bold"><i class="fa-solid fa-cake-candles text-danger me-2"></i>Ucapan Ulang Tahun</div>
                <label class="form-check form-switch mb-0 small fw-semibold">
                  <input class="form-check-input" type="checkbox" name="birthday_auto_enabled" <?= !empty($birthdayConfig['enabled']) ? 'checked' : '' ?>> Aktif
                </label>
              </div>
              <div class="row g-2 align-items-center mb-2">
                <div class="col-6">
                  <label class="form-label small fw-semibold mb-1">Jam Kirim (WIB)</label>
                  <input type="time" name="birthday_send_time" class="form-control form-control-sm" value="<?= e((string) ($birthdayConfig['send_time'] ?? '07:00')) ?>" required>
                </div>
                <div class="col-6">
                  <label class="form-label small fw-semibold mb-1">Per Orang</label>
                  <div class="small text-muted"><a href="<?= e(url('/employees')) ?>">Checklist Tabel</a></div>
                </div>
              </div>
              <label class="form-label small fw-semibold mb-1">Grup WA Cadangan (&gt;1):</label>
              <div class="border rounded p-2 bg-white" style="max-height:160px;overflow:auto;">
                <?php $selB = $birthdayConfig['group_jids'] ?? []; ?>
                <?php if (empty($waGroups)): ?>
                  <div class="small text-muted">Klik Sync Grup WA dulu.</div>
                <?php else: ?>
                  <?php foreach ($waGroups as $wg): ?>
                    <label class="form-check mb-1" style="cursor:pointer;">
                      <input class="form-check-input" type="checkbox" name="birthday_group_jids[]" value="<?= e($wg['jid']) ?>" <?= in_array($wg['jid'], $selB, true) ? 'checked' : '' ?>>
                      <span class="fw-semibold"><?= e($wg['name']) ?></span>
                    </label>
                  <?php endforeach; ?>
                <?php endif; ?>
              </div>
            </div>
          </div>
        </div>
      </form>
    </div>
  </div>
  <?php endif; ?>

  <!-- TAB 3: ANALITIK & GRAFIK -->
  <div class="tab-pane fade" id="tab-charts" role="tabpanel">
    <div class="row g-3">
      <div class="col-lg-5">
        <div class="card-enterprise p-3 h-100">
          <div class="d-flex justify-content-between align-items-center mb-3">
            <h6 class="fw-bold mb-0">Status Pekerjaan</h6>
            <span class="badge bg-light text-dark border">Real-time DB</span>
          </div>
          <div style="height:260px;"><canvas id="taskStatusChart"></canvas></div>
        </div>
      </div>
      <div class="col-lg-7">
        <div class="card-enterprise p-3 h-100">
          <div class="d-flex justify-content-between align-items-center mb-3">
            <h6 class="fw-bold mb-0">Statistik Publikasi Bulanan (Berita &amp; Media Sosial)</h6>
            <span class="badge bg-danger-subtle text-danger">6 Bulan Terakhir</span>
          </div>
          <div style="height:260px;"><canvas id="pubMonthlyChart"></canvas></div>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  // Restore active tab from URL hash if present
  if (window.location.hash) {
    var targetBtn = document.querySelector('#dashMainTabs button[data-bs-target="' + window.location.hash + '"]');
    if (targetBtn && window.bootstrap) {
      new bootstrap.Tab(targetBtn).show();
    }
  }

  var chartsInitialized = false;
  function initDashCharts() {
    if (chartsInitialized || !window.Chart) return;
    chartsInitialized = true;

    new Chart(document.getElementById('taskStatusChart'), {
      type: 'doughnut',
      data: {
        labels: ['Backlog', 'To Do', 'In Progress', 'Review', 'Completed', 'Cancelled'],
        datasets: [{
          data: [
            <?= (int) $taskStatusMap['backlog'] ?>,
            <?= (int) $taskStatusMap['todo'] ?>,
            <?= (int) $taskStatusMap['in_progress'] ?>,
            <?= (int) $taskStatusMap['review'] ?>,
            <?= (int) $taskStatusMap['completed'] ?>,
            <?= (int) $taskStatusMap['cancelled'] ?>
          ],
          backgroundColor: ['#94A3B8', '#3B82F6', '#F59E0B', '#8B5CF6', '#10B981', '#EF4444'],
          borderWidth: 0
        }]
      },
      options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
    });

    new Chart(document.getElementById('pubMonthlyChart'), {
      type: 'bar',
      data: {
        labels: <?= json_encode($months) ?>,
        datasets: [
          { label: 'Berita Newsroom', data: <?= json_encode($newsMonthly) ?>, backgroundColor: '#D71920', borderRadius: 6 },
          { label: 'Konten Medsos', data: <?= json_encode($socialMonthly) ?>, backgroundColor: '#2563EB', borderRadius: 6 }
        ]
      },
      options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
    });
  }

  var chartsTabBtn = document.getElementById('tab-charts-btn');
  if (chartsTabBtn) {
    chartsTabBtn.addEventListener('shown.bs.tab', initDashCharts);
  }
  if (window.location.hash === '#tab-charts') {
    initDashCharts();
  }
});
</script>
