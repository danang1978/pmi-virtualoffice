<div class="card-enterprise p-4 mb-4">
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
    <div class="d-flex align-items-center gap-3">
      <div class="kpi-icon text-white" style="width:58px;height:58px;font-size:1.5rem;background: <?= e($agent['accent_color']) ?>;">
        <i class="fa-solid <?= e($agent['avatar_icon']) ?>"></i>
      </div>
      <div>
        <h4 class="fw-bold mb-1"><?= e($agent['name']) ?></h4>
        <div class="text-muted small"><?= e($agent['role_title']) ?> &bull; Model: <strong><?= e($agent['model_name'] ?: 'Default') ?></strong></div>
      </div>
    </div>
    <a href="<?= e(url('/ai/chat?agent=' . $agent['slug'])) ?>" class="btn btn-ai"><i class="fa-solid fa-comments me-2"></i>Buka Ruang Percakapan</a>
  </div>
  <p class="mt-3 mb-0 text-muted"><?= e($agent['description']) ?></p>
</div>

<div class="row g-3">
  <div class="col-lg-7">
    <div class="card-enterprise p-3 mb-3">
      <h6 class="fw-bold mb-3"><i class="fa-solid fa-wand-magic-sparkles text-primary me-2"></i>Template Prompt Cepat</h6>
      <?php if (empty($templates)): ?>
        <p class="small text-muted mb-0">Belum ada template prompt untuk agen ini.</p>
      <?php else: ?>
        <div class="d-flex flex-column gap-2">
          <?php foreach ($templates as $tpl): ?>
            <div class="border rounded p-3">
              <div class="fw-semibold small mb-1"><?= e($tpl['title'] ?? 'Template') ?></div>
              <div class="text-muted small mb-2"><?= e($tpl['prompt'] ?? '') ?></div>
              <a href="<?= e(url('/ai/chat?agent=' . $agent['slug'] . '&prompt=' . urlencode((string) ($tpl['prompt'] ?? '')))) ?>" class="btn btn-outline-primary btn-sm">Gunakan Template</a>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="card-enterprise p-3 mb-3">
      <h6 class="fw-bold mb-3">Statistik Aktivitas Agen</h6>
      <div class="row text-center g-2">
        <div class="col-4"><div class="p-2 border rounded"><div class="fw-bold fs-5"><?= (int) ($usageStats['runs'] ?? 0) ?></div><div class="small text-muted">Eksekusi</div></div></div>
        <div class="col-4"><div class="p-2 border rounded"><div class="fw-bold fs-5"><?= number_format((int) ($usageStats['tokens'] ?? 0)) ?></div><div class="small text-muted">Total Token</div></div></div>
        <div class="col-4"><div class="p-2 border rounded"><div class="fw-bold fs-5"><?= round((float) ($usageStats['avg_ms'] ?? 0)) ?>ms</div><div class="small text-muted">Latensi</div></div></div>
      </div>
    </div>

    <div class="card-enterprise p-3">
      <h6 class="fw-bold mb-3">Riwayat Percakapan Anda</h6>
      <?php if (empty($recentConvs)): ?>
        <p class="small text-muted mb-0">Belum ada riwayat percakapan dengan <?= e($agent['name']) ?>.</p>
      <?php else: ?>
        <div class="list-group list-group-flush">
          <?php foreach ($recentConvs as $c): ?>
            <div class="list-group-item px-0 bg-transparent small d-flex align-items-center justify-content-between gap-2">
              <a href="<?= e(url('/ai/chat?conversation_id=' . $c['id'])) ?>" class="text-decoration-none text-body min-w-0 flex-grow-1">
                <div class="fw-semibold text-truncate"><?= e($c['title']) ?></div>
                <div class="text-muted" style="font-size:0.74rem;"><?= e(format_date_id($c['updated_at'], true)) ?></div>
              </a>
              <?php if (!empty($c['last_msg_id'])): ?>
                <div class="d-flex gap-1 flex-shrink-0">
                  <a href="<?= e(url('/ai/messages/' . (int) $c['last_msg_id'] . '/export?format=doc')) ?>" class="btn btn-outline-primary btn-sm py-0 px-2" title="Unduh Word (.doc)">Word</a>
                  <a href="<?= e(url('/ai/messages/' . (int) $c['last_msg_id'] . '/export?format=pdf')) ?>" target="_blank" class="btn btn-outline-danger btn-sm py-0 px-2" title="Cetak / Simpan PDF">PDF</a>
                </div>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>
