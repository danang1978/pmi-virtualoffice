<div class="d-flex justify-content-between align-items-center mb-4">
  <div>
    <h4 class="fw-bold mb-1">My Workspace</h4>
    <p class="text-muted small mb-0">Ruang kerja pribadi Anda — tugas, percakapan AI, dan draft publikasi</p>
  </div>
  <a href="<?= e(url('/ai/chat')) ?>" class="btn btn-ai btn-sm"><i class="fa-solid fa-comments me-1"></i>Mulai Chat AI</a>
</div>

<div class="row g-3">
  <div class="col-lg-6">
    <div class="card-enterprise p-3 h-100">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0">Tugas Saya</h6>
        <a href="<?= e(url('/tasks')) ?>" class="small text-decoration-none">Buka Task Board</a>
      </div>
      <?php if (empty($myTasks)): ?>
        <div class="empty-state py-4"><i class="fa-solid fa-check-double"></i><div class="small">Tidak ada tugas aktif untuk Anda saat ini.</div></div>
      <?php else: ?>
        <div class="list-group list-group-flush">
          <?php foreach ($myTasks as $t): ?>
            <a href="<?= e(url('/tasks/' . $t['id'])) ?>" class="list-group-item list-group-item-action px-0 bg-transparent d-flex justify-content-between align-items-center">
              <div>
                <div class="fw-semibold small"><?= e($t['title']) ?></div>
                <div class="text-muted" style="font-size:0.75rem;">Deadline: <?= e(format_date_id($t['due_date'], true)) ?></div>
              </div>
              <span class="badge bg-secondary-subtle text-dark text-uppercase"><?= e($t['status']) ?></span>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card-enterprise p-3 mb-3">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0">Riwayat Percakapan AI Terakhir</h6>
        <a href="<?= e(url('/ai/chat')) ?>" class="small text-decoration-none">Lihat semua</a>
      </div>
      <?php if (empty($myConversations)): ?>
        <div class="empty-state py-3"><i class="fa-solid fa-robot"></i><div class="small">Belum ada percakapan AI.</div></div>
      <?php else: ?>
        <div class="list-group list-group-flush">
          <?php foreach ($myConversations as $c): ?>
            <a href="<?= e(url('/ai/chat?conversation_id=' . $c['id'])) ?>" class="list-group-item list-group-item-action px-0 bg-transparent d-flex justify-content-between">
              <span class="small fw-semibold text-truncate"><?= e($c['title']) ?></span>
              <span class="badge bg-primary-subtle text-primary"><?= e($c['agent_name'] ?: 'General AI') ?></span>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <div class="card-enterprise p-3">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0">Draft Berita Saya</h6>
        <a href="<?= e(url('/newsroom')) ?>" class="small text-decoration-none">Buka Newsroom</a>
      </div>
      <?php if (empty($myNews)): ?>
        <div class="empty-state py-3"><i class="fa-regular fa-newspaper"></i><div class="small">Belum ada berita yang Anda tulis.</div></div>
      <?php else: ?>
        <div class="list-group list-group-flush">
          <?php foreach ($myNews as $n): ?>
            <a href="<?= e(url('/newsroom/' . $n['id'])) ?>" class="list-group-item list-group-item-action px-0 bg-transparent d-flex justify-content-between">
              <span class="small fw-semibold text-truncate"><?= e($n['title']) ?></span>
              <span class="badge bg-danger-subtle text-danger text-uppercase"><?= e($n['status']) ?></span>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>
