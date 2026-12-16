<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <div>
    <h4 class="fw-bold mb-1"><?= e($task['title']) ?></h4>
    <div class="small text-muted">PIC: <strong><?= e($task['lead_name'] ?: '-') ?></strong> &bull; Prioritas: <span class="text-uppercase fw-semibold"><?= e($task['priority']) ?></span> &bull; Deadline: <?= e(format_date_id($task['due_date'], true)) ?></div>
  </div>
  <div class="d-flex gap-2">
    <form method="POST" action="<?= e(url('/tasks/' . $task['id'] . '/status')) ?>" class="d-flex gap-1">
      <?= csrf_field() ?>
      <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
        <?php foreach (['backlog' => 'Backlog', 'todo' => 'To Do', 'in_progress' => 'In Progress', 'review' => 'Review', 'completed' => 'Completed', 'cancelled' => 'Cancelled'] as $st => $lbl): ?>
          <option value="<?= $st ?>" <?= $task['status'] === $st ? 'selected' : '' ?>><?= $lbl ?></option>
        <?php endforeach; ?>
      </select>
    </form>
    <form method="POST" action="<?= e(url('/tasks/' . $task['id'] . '/delete')) ?>" data-confirm-delete="Hapus tugas ini?">
      <?= csrf_field() ?>
      <button type="submit" class="btn btn-outline-danger btn-sm"><i class="fa-solid fa-trash"></i></button>
    </form>
  </div>
</div>

<div class="row g-4">
  <div class="col-lg-8">
    <div class="card-enterprise p-4 mb-3">
      <h6 class="fw-bold mb-2">Deskripsi Tugas</h6>
      <div class="small" style="white-space:pre-wrap;"><?= e($task['description'] ?: 'Tidak ada deskripsi tambahan.') ?></div>
    </div>

    <!-- Checklist -->
    <div class="card-enterprise p-4 mb-3">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="fw-bold mb-0">Checklist Progres</h6>
        <span class="badge bg-danger" id="taskProgressBadge"><?= (int) $task['progress'] ?>%</span>
      </div>
      <div class="progress mb-3" style="height:8px;"><div class="progress-bar bg-danger" id="taskProgressBar" style="width:<?= (int) $task['progress'] ?>%"></div></div>
      <ul class="list-group list-group-flush mb-3">
        <?php foreach ($checklists as $chk): ?>
          <li class="list-group-item px-0 bg-transparent d-flex align-items-center gap-2">
            <input type="checkbox" class="form-check-input chk-toggle" data-id="<?= (int) $chk['id'] ?>" <?= $chk['is_done'] ? 'checked' : '' ?>>
            <span class="small <?= $chk['is_done'] ? 'text-decoration-line-through text-muted' : '' ?>"><?= e($chk['item_text']) ?></span>
          </li>
        <?php endforeach; ?>
      </ul>
      <form method="POST" action="<?= e(url('/tasks/' . $task['id'] . '/checklist')) ?>" class="input-group input-group-sm">
        <?= csrf_field() ?>
        <input type="text" name="item_text" class="form-control" placeholder="Tambah item checklist..." required>
        <button type="submit" class="btn btn-outline-danger">Tambah</button>
      </form>
    </div>

    <!-- Comments -->
    <div class="card-enterprise p-4">
      <h6 class="fw-bold mb-3">Diskusi &amp; Komentar (<?= count($comments) ?>)</h6>
      <form method="POST" action="<?= e(url('/tasks/' . $task['id'] . '/comment')) ?>" class="mb-3">
        <?= csrf_field() ?>
        <textarea name="comment" rows="2" class="form-control form-control-sm mb-2" placeholder="Tulis pembaruan atau komentar..." required></textarea>
        <button type="submit" class="btn btn-pmi btn-sm">Kirim Komentar</button>
      </form>
      <?php foreach ($comments as $cm): ?>
        <div class="border-top py-2 small">
          <div class="fw-semibold"><?= e($cm['user_name']) ?> <span class="text-muted fw-normal ms-1"><?= e(format_date_id($cm['created_at'], true)) ?></span></div>
          <div><?= e($cm['comment']) ?></div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="card-enterprise p-3 mb-3">
      <h6 class="fw-bold mb-2">Tim Tugas</h6>
      <div class="small mb-1"><strong>PIC:</strong> <?= e($task['lead_name'] ?: '-') ?></div>
      <div class="small text-muted">Anggota: <?= !empty($members) ? e(implode(', ', array_column($members, 'name'))) : 'Belum ada anggota tambahan' ?></div>
    </div>

    <div class="card-enterprise p-3">
      <h6 class="fw-bold mb-2">Lampiran (<?= count($attachments) ?>)</h6>
      <form method="POST" action="<?= e(url('/tasks/' . $task['id'] . '/attachment')) ?>" enctype="multipart/form-data" class="mb-3">
        <?= csrf_field() ?>
        <div class="input-group input-group-sm">
          <input type="file" name="attachment" class="form-control" required>
          <button type="submit" class="btn btn-outline-primary">Upload</button>
        </div>
      </form>
      <?php foreach ($attachments as $att): ?>
        <div class="small border-top py-1 text-truncate"><i class="fa-solid fa-paperclip me-1 text-muted"></i><?= e($att['file_name']) ?></div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<script>
document.querySelectorAll('.chk-toggle').forEach(el => {
  el.addEventListener('change', async function () {
    const res = await PMI.api('/api/tasks/checklist/' + this.dataset.id + '/toggle', { method: 'POST' });
    if (res.success) {
      document.getElementById('taskProgressBadge').textContent = res.progress + '%';
      document.getElementById('taskProgressBar').style.width = res.progress + '%';
      this.nextElementSibling.classList.toggle('text-decoration-line-through', !!res.is_done);
      this.nextElementSibling.classList.toggle('text-muted', !!res.is_done);
    }
  });
});
</script>
