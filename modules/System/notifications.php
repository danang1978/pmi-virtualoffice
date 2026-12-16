<div class="d-flex justify-content-between align-items-center mb-4">
  <div>
    <h4 class="fw-bold mb-1">Notification Center</h4>
    <p class="text-muted small mb-0">Notifikasi internal dan preferensi pengiriman Telegram</p>
  </div>
  <form method="POST" action="<?= e(url('/notifications/read-all')) ?>">
    <?= csrf_field() ?>
    <button type="submit" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-check-double me-1"></i>Tandai Semua Dibaca</button>
  </form>
</div>

<div class="row g-4">
  <div class="col-lg-8">
    <div class="card-enterprise p-3">
      <?php if (empty($notifications)): ?>
        <div class="empty-state py-5"><i class="fa-regular fa-bell-slash"></i><h6>Belum ada notifikasi</h6></div>
      <?php else: ?>
        <div class="list-group list-group-flush">
          <?php foreach ($notifications as $n): ?>
            <a href="<?= e($n['link_url'] ?: '#') ?>" class="list-group-item list-group-item-action px-2 py-3 bg-transparent <?= !$n['is_read'] ? 'border-start border-4 border-danger' : '' ?>">
              <div class="d-flex justify-content-between">
                <span class="fw-semibold small"><?= e($n['title']) ?></span>
                <span class="text-muted" style="font-size:0.74rem;"><?= e(format_date_id($n['created_at'], true)) ?></span>
              </div>
              <div class="small text-muted mt-1"><?= e($n['message']) ?></div>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="col-lg-4">
    <form method="POST" action="<?= e(url('/notifications/preferences')) ?>" class="card-enterprise p-4">
      <?= csrf_field() ?>
      <h6 class="fw-bold mb-3">Preferensi Notifikasi</h6>
      <label class="form-check small mb-2"><input class="form-check-input" type="checkbox" name="pref_tasks" <?= !empty($prefs['tasks']) ? 'checked' : '' ?>> Penugasan &amp; Deadline Tugas</label>
      <label class="form-check small mb-2"><input class="form-check-input" type="checkbox" name="pref_approvals" <?= !empty($prefs['approvals']) ? 'checked' : '' ?>> Persetujuan &amp; Revisi Publikasi</label>
      <label class="form-check small mb-2"><input class="form-check-input" type="checkbox" name="pref_letters" <?= !empty($prefs['letters']) ? 'checked' : '' ?>> Surat Masuk &amp; Disposisi</label>
      <label class="form-check small mb-3"><input class="form-check-input" type="checkbox" name="pref_telegram" <?= !empty($prefs['telegram']) ? 'checked' : '' ?>> Kirim Salinan ke Telegram</label>
      <button type="submit" class="btn btn-pmi btn-sm w-100">Simpan Preferensi</button>
    </form>
  </div>
</div>
