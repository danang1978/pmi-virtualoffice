<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <div>
    <h4 class="fw-bold mb-1">Automation Center — Integrasi n8n &amp; Webhook</h4>
    <p class="text-muted small mb-0">Otomasi alur kerja (surat masuk, tugas baru, deadline, upload foto, berita disetujui, media monitoring)</p>
  </div>
  <button class="btn btn-pmi btn-sm" data-bs-toggle="modal" data-bs-target="#newWfModal"><i class="fa-solid fa-plus me-1"></i>Tambah Workflow</button>
</div>

<div class="alert alert-light border small mb-4">
  <strong>Inbound Webhook Endpoint untuk n8n:</strong> <code><?= e($incomingWebhookUrl) ?></code>
  (Kirim header <code>X-PMI-Webhook-Secret</code> sesuai <code>N8N_WEBHOOK_SECRET</code> di <code>.env</code>).
</div>

<div class="card-enterprise p-3 mb-4">
  <h6 class="fw-bold mb-3">Daftar Outbound Workflows (<?= count($workflows) ?>)</h6>
  <?php if (empty($workflows)): ?>
    <div class="empty-state py-4"><i class="fa-solid fa-bolt"></i><h6>Belum ada workflow otomasi</h6><p class="small mb-0">Tambahkan Webhook URL n8n untuk menghubungkan event aplikasi ke alur kerja otomatis.</p></div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead><tr><th>Nama Workflow</th><th>Event Trigger</th><th>Webhook URL</th><th>Terakhir Jalan</th><th>Status</th><th class="text-end">Aksi</th></tr></thead>
        <tbody>
          <?php foreach ($workflows as $w): ?>
          <tr>
            <td class="fw-semibold small"><?= e($w['name']) ?></td>
            <td><code><?= e($w['event_trigger']) ?></code></td>
            <td class="small text-muted text-truncate" style="max-width:260px;"><?= e($w['webhook_url']) ?></td>
            <td class="small"><?= e(format_date_id($w['last_triggered_at'], true)) ?> <span class="badge bg-<?= $w['last_status'] === 'failed' ? 'danger' : 'secondary' ?>"><?= e($w['last_status'] ?: '-') ?></span></td>
            <td><span class="badge bg-<?= $w['is_active'] ? 'success' : 'secondary' ?>"><?= $w['is_active'] ? 'Aktif' : 'Nonaktif' ?></span></td>
            <td class="text-end">
              <button type="button" class="btn btn-outline-primary btn-sm btn-test-wf" data-id="<?= (int) $w['id'] ?>">Uji Trigger</button>
              <form method="POST" action="<?= e(url('/system/automation/' . $w['id'] . '/toggle')) ?>" class="d-inline">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-outline-secondary btn-sm"><?= $w['is_active'] ? 'Matikan' : 'Aktifkan' ?></button>
              </form>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<div class="card-enterprise p-3">
  <h6 class="fw-bold mb-3">Log Eksekusi &amp; Retry Mechanism (40 Terakhir)</h6>
  <?php if (empty($logs)): ?>
    <p class="small text-muted mb-0">Belum ada log eksekusi workflow.</p>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-sm align-middle mb-0">
        <thead><tr><th>Waktu</th><th>Workflow</th><th>Event</th><th>HTTP</th><th>Status</th><th>Error</th><th class="text-end">Retry</th></tr></thead>
        <tbody>
          <?php foreach ($logs as $l): ?>
          <tr>
            <td class="small text-muted"><?= e($l['created_at']) ?></td>
            <td class="small"><?= e($l['workflow_name'] ?: 'Inbound n8n') ?></td>
            <td><code><?= e($l['event_trigger']) ?></code></td>
            <td class="small"><?= e($l['response_code'] ?: '-') ?></td>
            <td><span class="badge bg-<?= $l['status'] === 'success' ? 'success' : 'danger' ?>"><?= e($l['status']) ?></span></td>
            <td class="small text-danger"><?= e($l['error_message'] ?: '-') ?></td>
            <td class="text-end">
              <?php if ($l['status'] === 'failed' && $l['workflow_id']): ?>
                <form method="POST" action="<?= e(url('/system/automation/retry/' . $l['id'])) ?>">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-outline-warning btn-sm py-0 px-2">Retry</button>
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

<!-- Modal New Workflow -->
<div class="modal fade" id="newWfModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" action="<?= e(url('/system/automation')) ?>" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header"><h6 class="modal-title fw-bold">Tambah Workflow n8n / Webhook</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="mb-2"><label class="form-label small fw-semibold">Nama Workflow *</label><input type="text" name="name" class="form-control" placeholder="cth: Surat Masuk ke Telegram" required></div>
        <div class="mb-2"><label class="form-label small fw-semibold">Event Trigger *</label>
          <select name="event_trigger" class="form-select">
            <option value="letter.incoming">letter.incoming (Ada Surat Masuk)</option>
            <option value="task.created">task.created (Tugas Baru Dibuat)</option>
            <option value="task.deadline_soon">task.deadline_soon (Deadline Mendekat)</option>
            <option value="media.uploaded">media.uploaded (Foto/Video Diunggah)</option>
            <option value="news.approved">news.approved (Berita Disetujui)</option>
            <option value="media_monitoring.new_items">media_monitoring.new_items (Berita Monitoring Baru)</option>
          </select>
        </div>
        <div class="mb-2"><label class="form-label small fw-semibold">n8n Webhook URL *</label><input type="url" name="webhook_url" class="form-control" placeholder="https://agent.pmi-jateng.or.id/webhook/pmi-humas-events" required></div>
        <div class="mb-2"><label class="form-label small fw-semibold">Bearer API Token (Opsional, Terenkripsi)</label><input type="password" name="api_token" class="form-control"></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-pmi">Simpan Workflow</button></div>
    </form>
  </div>
</div>

<script>
document.querySelectorAll('.btn-test-wf').forEach(b => {
  b.addEventListener('click', async function () {
    this.disabled = true; this.textContent = 'Menguji...';
    const res = await PMI.api('/api/system/automation/' + this.dataset.id + '/test', { method: 'POST' });
    PMI.toast(res.success ? 'success' : 'error', res.message || 'Selesai');
    this.disabled = false; this.textContent = 'Uji Trigger';
  });
});
</script>
