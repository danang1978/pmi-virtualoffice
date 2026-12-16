<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <div>
    <h4 class="fw-bold mb-1">Task Management — Bagian Humas &amp; Infokom</h4>
    <p class="text-muted small mb-0">Kelola penugasan, checklist, tenggat waktu, dan kolaborasi tim</p>
  </div>
  <div class="d-flex gap-2">
    <div class="btn-group btn-group-sm">
      <a href="<?= e(url('/tasks?view=kanban')) ?>" class="btn btn-<?= $viewMode === 'kanban' ? 'danger' : 'outline-secondary' ?>"><i class="fa-solid fa-table-columns me-1"></i>Kanban</a>
      <a href="<?= e(url('/tasks?view=list')) ?>" class="btn btn-<?= $viewMode === 'list' ? 'danger' : 'outline-secondary' ?>"><i class="fa-solid fa-list me-1"></i>List</a>
    </div>
    <?php if (can('tasks.manage') || can('tasks.assign')): ?>
      <button class="btn btn-pmi btn-sm" data-bs-toggle="modal" data-bs-target="#newTaskModal"><i class="fa-solid fa-plus me-1"></i>Tugas Baru</button>
    <?php endif; ?>
  </div>
</div>

<?php if ($viewMode === 'list'): ?>
  <div class="card-enterprise p-3">
    <?php if (empty($tasks)): ?>
      <div class="empty-state"><i class="fa-solid fa-list-check"></i><h6>Belum ada tugas terdaftar</h6></div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead><tr><th>Tugas</th><th>Penanggung Jawab</th><th>Prioritas</th><th>Deadline</th><th>Progres</th><th>Status</th></tr></thead>
          <tbody>
            <?php foreach ($tasks as $t): ?>
            <tr>
              <td><a href="<?= e(url('/tasks/' . $t['id'])) ?>" class="fw-semibold text-decoration-none"><?= e($t['title']) ?></a></td>
              <td class="small"><?= e($t['lead_name'] ?: '-') ?></td>
              <td><span class="badge bg-<?= match($t['priority']) { 'urgent' => 'danger', 'high' => 'warning text-dark', 'medium' => 'primary', default => 'secondary' } ?> text-uppercase"><?= e($t['priority']) ?></span></td>
              <td class="small"><?= e(format_date_id($t['due_date'], true)) ?></td>
              <td style="width:120px;"><div class="progress" style="height:6px;"><div class="progress-bar bg-danger" style="width:<?= (int) $t['progress'] ?>%"></div></div></td>
              <td><span class="badge bg-secondary-subtle text-dark text-uppercase"><?= e(str_replace('_', ' ', $t['status'])) ?></span></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
<?php else: ?>
  <div class="kanban-board">
    <?php
    $cols = [
      'backlog' => ['label' => 'Backlog', 'color' => '#64748B'],
      'todo' => ['label' => 'To Do', 'color' => '#2563EB'],
      'in_progress' => ['label' => 'In Progress', 'color' => '#D97706'],
      'review' => ['label' => 'Review', 'color' => '#7C3AED'],
      'completed' => ['label' => 'Completed', 'color' => '#059669'],
    ];
    foreach ($cols as $st => $meta):
      $items = $grouped[$st] ?? [];
    ?>
    <div class="kanban-col">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <span class="fw-bold small text-uppercase" style="color:<?= $meta['color'] ?>"><?= $meta['label'] ?></span>
        <span class="badge bg-white text-dark border"><?= count($items) ?></span>
      </div>
      <?php if (empty($items)): ?>
        <div class="text-center text-muted small py-4">Kosong</div>
      <?php else: ?>
        <?php foreach ($items as $t): ?>
          <div class="kanban-card">
            <div class="d-flex justify-content-between align-items-start mb-1">
              <span class="badge bg-<?= match($t['priority']) { 'urgent' => 'danger', 'high' => 'warning text-dark', 'medium' => 'primary', default => 'secondary' } ?>" style="font-size:0.68rem;"><?= strtoupper(e($t['priority'])) ?></span>
              <span class="text-muted" style="font-size:0.72rem;"><?= e(format_date_id($t['due_date'])) ?></span>
            </div>
            <a href="<?= e(url('/tasks/' . $t['id'])) ?>" class="fw-semibold small text-decoration-none d-block mb-2"><?= e($t['title']) ?></a>
            <div class="d-flex justify-content-between align-items-center small text-muted">
              <span><i class="fa-regular fa-user me-1"></i><?= e($t['lead_name'] ?: '-') ?></span>
              <span><?= (int) $t['progress'] ?>%</span>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<!-- Modal New Task -->
<div class="modal fade" id="newTaskModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form method="POST" action="<?= e(url('/tasks')) ?>" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header"><h6 class="modal-title fw-bold">Buat Tugas Baru</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="mb-2"><label class="form-label small fw-semibold">Judul Tugas *</label><input type="text" name="title" class="form-control" required></div>
        <div class="mb-2"><label class="form-label small fw-semibold">Deskripsi &amp; Target Output</label><textarea name="description" rows="3" class="form-control"></textarea></div>
        <div class="row g-2 mb-2">
          <div class="col-md-4"><label class="form-label small fw-semibold">Penanggung Jawab (PIC)</label>
            <select name="assigned_lead_id" class="form-select form-select-sm">
              <?php foreach ($users as $u): ?><option value="<?= (int) $u['id'] ?>"><?= e($u['name']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Prioritas</label>
            <select name="priority" class="form-select form-select-sm"><option value="low">Low</option><option value="medium" selected>Medium</option><option value="high">High</option><option value="urgent">Urgent</option></select>
          </div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Deadline</label><input type="datetime-local" name="due_date" class="form-control form-control-sm"></div>
        </div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Anggota Tim Pendukung (Ctrl+Click untuk pilih banyak)</label>
          <select name="team_ids[]" class="form-select form-select-sm" multiple size="4">
            <?php foreach ($users as $u): ?><option value="<?= (int) $u['id'] ?>"><?= e($u['name']) ?> (<?= e($u['job_title'] ?: 'Staf') ?>)</option><?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-pmi">Simpan Tugas</button></div>
    </form>
  </div>
</div>
