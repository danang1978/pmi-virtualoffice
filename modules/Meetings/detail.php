<div class="mb-3">
  <h4 class="fw-bold mb-1"><?= e($meeting['title']) ?></h4>
  <div class="small text-muted">
    <i class="fa-regular fa-clock me-1"></i><?= e(format_date_id($meeting['meeting_date'], true)) ?>
    &bull; <i class="fa-solid fa-location-dot me-1"></i><?= e($meeting['room_or_link'] ?: '-') ?>
    &bull; Persetujuan Rekaman: <?= $meeting['recording_consent'] ? '<span class="text-success fw-semibold">Disetujui</span>' : '<span class="text-warning">Belum dicentang</span>' ?>
  </div>
</div>

<div class="row g-4">
  <div class="col-lg-7">
    <form method="POST" action="<?= e(url('/meetings/' . $meeting['id'] . '/minutes')) ?>" class="card-enterprise p-4">
      <?= csrf_field() ?>
      <input type="hidden" name="ai_generated" id="minAiGen" value="<?= (int) ($minutes['ai_generated'] ?? 0) ?>">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0"><i class="fa-solid fa-robot text-primary me-2"></i>Notulen &amp; AI Meeting Assistant</h6>
        <button type="button" class="btn btn-ai btn-sm" id="btnSummarizeMeeting"><i class="fa-solid fa-sparkles me-1"></i>Ringkas dengan AI</button>
      </div>
      <div class="mb-3">
        <label class="form-label small fw-semibold">Transkrip / Catatan Mentah Rapat</label>
        <textarea name="transcript" id="meetingTranscript" rows="5" class="form-control form-control-sm" placeholder="Tempel transkrip atau catatan jalannya rapat..."><?= e($minutes['transcript'] ?? '') ?></textarea>
      </div>
      <div class="mb-3">
        <label class="form-label small fw-semibold">Ringkasan Rapat</label>
        <textarea name="summary" id="meetingSummary" rows="5" class="form-control"><?= e($minutes['summary'] ?? '') ?></textarea>
      </div>
      <div class="mb-3">
        <label class="form-label small fw-semibold">Keputusan Rapat</label>
        <textarea name="decisions" rows="3" class="form-control"><?= e($minutes['decisions'] ?? '') ?></textarea>
      </div>
      <button type="submit" class="btn btn-pmi"><i class="fa-solid fa-floppy-disk me-1"></i>Simpan Notulen</button>
    </form>
  </div>

  <div class="col-lg-5">
    <div class="card-enterprise p-4">
      <h6 class="fw-bold mb-3">Daftar Tindak Lanjut (Action Items)</h6>
      <form method="POST" action="<?= e(url('/meetings/' . $meeting['id'] . '/action')) ?>" class="mb-3 border-bottom pb-3">
        <?= csrf_field() ?>
        <div class="mb-2"><input type="text" name="action_item" class="form-control form-control-sm" placeholder="Uraian tindak lanjut..." required></div>
        <div class="row g-2 mb-2">
          <div class="col-6"><select name="pic_user_id" class="form-select form-select-sm"><?php foreach ($users as $u): ?><option value="<?= (int) $u['id'] ?>"><?= e($u['name']) ?></option><?php endforeach; ?></select></div>
          <div class="col-6"><input type="date" name="due_date" class="form-control form-control-sm"></div>
        </div>
        <label class="form-check small mb-2"><input class="form-check-input" type="checkbox" name="create_task" value="1" checked> Otomatis buat kartu di Task Management</label>
        <button type="submit" class="btn btn-outline-danger btn-sm w-100">Tambah Tindak Lanjut</button>
      </form>

      <?php if (empty($actions)): ?>
        <p class="small text-muted mb-0">Belum ada tindak lanjut tercatat.</p>
      <?php else: ?>
        <ul class="list-group list-group-flush">
          <?php foreach ($actions as $act): ?>
            <li class="list-group-item px-0 bg-transparent small">
              <div class="fw-semibold"><?= e($act['action_item']) ?></div>
              <div class="text-muted">PIC: <?= e($act['pic_name'] ?: '-') ?> &bull; Target: <?= e(format_date_id($act['due_date'])) ?>
                <?php if ($act['linked_task_id']): ?> &bull; <a href="<?= e(url('/tasks/' . $act['linked_task_id'])) ?>">Lihat Tugas</a><?php endif; ?>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  </div>
</div>

<script>
document.getElementById('btnSummarizeMeeting')?.addEventListener('click', async function () {
  const transcript = document.getElementById('meetingTranscript').value.trim();
  if (!transcript) return PMI.toast('warning', 'Masukkan catatan/transkrip rapat terlebih dahulu.');
  this.disabled = true; this.textContent = 'Meringkas...';
  const res = await PMI.api('/api/meetings/<?= (int) $meeting['id'] ?>/summarize-ai', { method: 'POST', body: { transcript } });
  this.disabled = false; this.innerHTML = '<i class="fa-solid fa-sparkles me-1"></i>Ringkas dengan AI';
  if (res.success) {
    document.getElementById('meetingSummary').value = res.content;
    document.getElementById('minAiGen').value = '1';
    PMI.toast('success', 'Ringkasan & rekomendasi tindak lanjut berhasil dibuat AI!');
  } else {
    PMI.toast('error', res.content || res.message);
  }
});
</script>
