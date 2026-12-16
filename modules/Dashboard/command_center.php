<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <div>
    <h4 class="fw-bold mb-1">Command Center — <?= e($appSettings['unit_name'] ?? 'Virtual Office') ?></h4>
    <p class="text-muted mb-0 small">Pusat kendali operasional, kolaborasi tim, dan aktivitas AI Staff — <?= e($appSettings['organization_name'] ?? '') ?></p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a href="<?= e(url('/virtual-office')) ?>" class="btn btn-outline-danger btn-sm"><i class="fa-solid fa-building-user me-1"></i>Buka Virtual Office 2.5D</a>
    <?php if (can('tasks.manage')): ?>
      <a href="<?= e(url('/tasks')) ?>" class="btn btn-pmi btn-sm"><i class="fa-solid fa-plus me-1"></i>Tugas Baru</a>
    <?php endif; ?>
    <?php if (can('ai.orchestrator')): ?>
      <a href="<?= e(url('/ai/orchestrator')) ?>" class="btn btn-ai btn-sm"><i class="fa-solid fa-diagram-project me-1"></i>AI Orchestrator</a>
    <?php endif; ?>
  </div>
</div>

<!-- KPI Row 1 -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-4 col-xl-2">
    <div class="card-enterprise kpi-card">
      <div>
        <div class="kpi-label">Tugas Aktif</div>
        <div class="kpi-value"><?= (int) $kpis['tasks_active'] ?></div>
      </div>
      <div class="kpi-icon bg-primary-subtle text-primary"><i class="fa-solid fa-list-check"></i></div>
    </div>
  </div>
  <div class="col-6 col-md-4 col-xl-2">
    <div class="card-enterprise kpi-card">
      <div>
        <div class="kpi-label">Tugas Selesai</div>
        <div class="kpi-value text-success"><?= (int) $kpis['tasks_completed'] ?></div>
      </div>
      <div class="kpi-icon bg-success-subtle text-success"><i class="fa-solid fa-circle-check"></i></div>
    </div>
  </div>
  <div class="col-6 col-md-4 col-xl-2">
    <div class="card-enterprise kpi-card">
      <div>
        <div class="kpi-label">Terlambat</div>
        <div class="kpi-value text-danger"><?= (int) $kpis['tasks_overdue'] ?></div>
      </div>
      <div class="kpi-icon bg-danger-subtle text-danger"><i class="fa-solid fa-clock"></i></div>
    </div>
  </div>
  <div class="col-6 col-md-4 col-xl-2">
    <div class="card-enterprise kpi-card">
      <div>
        <div class="kpi-label">Surat Masuk/Keluar</div>
        <div class="kpi-value"><?= (int) $kpis['incoming_letters'] ?> / <?= (int) $kpis['outgoing_letters'] ?></div>
      </div>
      <div class="kpi-icon bg-warning-subtle text-warning"><i class="fa-solid fa-envelope-open-text"></i></div>
    </div>
  </div>
  <div class="col-6 col-md-4 col-xl-2">
    <div class="card-enterprise kpi-card">
      <div>
        <div class="kpi-label">Berita &amp; Medsos</div>
        <div class="kpi-value"><?= (int) $kpis['news_published'] ?> / <?= (int) $kpis['social_posts'] ?></div>
      </div>
      <div class="kpi-icon bg-danger-subtle text-danger"><i class="fa-solid fa-newspaper"></i></div>
    </div>
  </div>
  <div class="col-6 col-md-4 col-xl-2">
    <div class="card-enterprise kpi-card">
      <div>
        <div class="kpi-label">Aktivitas AI</div>
        <div class="kpi-value text-primary"><?= (int) $kpis['ai_requests'] ?></div>
        <div class="text-muted" style="font-size:0.7rem;"><?= number_format((int) $kpis['ai_tokens']) ?> token</div>
      </div>
      <div class="kpi-icon bg-info-subtle text-info"><i class="fa-solid fa-microchip"></i></div>
    </div>
  </div>
</div>

<!-- Charts Row -->
<div class="row g-3 mb-4">
  <div class="col-lg-5">
    <div class="card-enterprise p-3 h-100">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0">Status Pekerjaan</h6>
        <span class="badge bg-light text-dark border">Real-time DB</span>
      </div>
      <div style="height:240px;"><canvas id="taskStatusChart"></canvas></div>
    </div>
  </div>
  <div class="col-lg-7">
    <div class="card-enterprise p-3 h-100">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0">Statistik Publikasi Bulanan (Berita &amp; Media Sosial)</h6>
        <span class="badge bg-danger-subtle text-danger">6 Bulan Terakhir</span>
      </div>
      <div style="height:240px;"><canvas id="pubMonthlyChart"></canvas></div>
    </div>
  </div>
</div>

<!-- Activity & Agendas Row -->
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

<script>
document.addEventListener('DOMContentLoaded', function () {
  if (!window.Chart) return;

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
});
</script>
