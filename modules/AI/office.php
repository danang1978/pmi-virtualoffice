<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <div>
    <h4 class="fw-bold mb-1">AI Staff Office — PMI Provinsi Jawa Tengah</h4>
    <p class="text-muted small mb-0">7 Asisten AI terspesialisasi untuk mendukung operasional Humas, Infokom, Posko, dan Logistik</p>
  </div>
  <div class="d-flex gap-2">
    <a href="<?= e(url('/ai/chat')) ?>" class="btn btn-ai btn-sm"><i class="fa-solid fa-comments me-1"></i>AI Chat Workspace</a>
    <?php if (can('ai.orchestrator')): ?>
      <a href="<?= e(url('/ai/orchestrator')) ?>" class="btn btn-pmi btn-sm"><i class="fa-solid fa-diagram-project me-1"></i>Jalankan AI Orchestrator</a>
    <?php endif; ?>
  </div>
</div>

<div class="row g-3">
  <?php foreach ($agents as $ag): ?>
  <div class="col-md-6 col-xl-4">
    <div class="card-enterprise p-4 h-100 d-flex flex-column">
      <div class="d-flex align-items-start justify-content-between mb-3">
        <div class="d-flex align-items-center gap-3">
          <div class="kpi-icon text-white" style="background: <?= e($ag['accent_color']) ?>;">
            <i class="fa-solid <?= e($ag['avatar_icon']) ?>"></i>
          </div>
          <div>
            <h6 class="fw-bold mb-0"><?= e($ag['name']) ?></h6>
            <div class="text-muted small"><?= e($ag['role_title']) ?></div>
          </div>
        </div>
        <span class="badge bg-success-subtle text-success text-uppercase"><?= e($ag['status']) ?></span>
      </div>
      <p class="small text-muted flex-grow-1"><?= e($ag['description']) ?></p>
      <div class="d-flex justify-content-between align-items-center small text-muted border-top pt-2 mb-3">
        <span><i class="fa-solid fa-microchip me-1"></i><?= e($ag['model_name'] ?: 'Default Model') ?></span>
        <span><?= (int) $ag['total_runs'] ?> tugas &bull; <?= number_format((int) $ag['total_tokens']) ?> tok</span>
      </div>
      <div class="d-flex gap-2">
        <a href="<?= e(url('/ai/chat?agent=' . $ag['slug'])) ?>" class="btn btn-ai btn-sm flex-grow-1"><i class="fa-solid fa-comments me-1"></i>Mulai Chat</a>
        <a href="<?= e(url('/ai/agent/' . $ag['slug'])) ?>" class="btn btn-outline-secondary btn-sm">Profil &amp; Riwayat</a>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>
