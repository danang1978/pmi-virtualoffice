<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <div>
    <h4 class="fw-bold mb-1">Agenda &amp; Meeting Management</h4>
    <p class="text-muted small mb-0">Kalender kegiatan, jadwal rapat, reservasi ruangan, notulen, tindak lanjut, dan AI Meeting Assistant</p>
  </div>
  <?php if (can('meetings.manage')): ?>
  <div class="d-flex flex-wrap gap-2">
    <form method="POST" action="<?= e(url('/meetings/sync-eoffice')) ?>" class="d-inline">
      <?= csrf_field() ?>
      <button type="submit" class="btn btn-outline-primary btn-sm" title="Tarik data agenda kegiatan dari E-Office PMI Jateng">
        <i class="fa-solid fa-rotate me-1"></i>Sync Agenda E-Office
      </button>
    </form>
    <button class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#newAgendaModal"><i class="fa-solid fa-calendar-plus me-1"></i>Agenda Baru</button>
    <button class="btn btn-pmi btn-sm" data-bs-toggle="modal" data-bs-target="#newMeetingModal"><i class="fa-solid fa-video me-1"></i>Jadwalkan Rapat</button>
  </div>
  <?php endif; ?>
</div>

<div class="row g-4">
  <div class="col-lg-6">
    <div class="card-enterprise p-3 h-100">
      <h6 class="fw-bold mb-3"><i class="fa-solid fa-handshake text-danger me-2"></i>Jadwal Rapat (<?= count($meetings) ?>)</h6>
      <?php if (empty($meetings)): ?>
        <div class="empty-state py-4"><i class="fa-solid fa-users-rectangle"></i><div class="small">Belum ada rapat terjadwal.</div></div>
      <?php else: ?>
        <div class="list-group list-group-flush">
          <?php foreach ($meetings as $m): ?>
            <a href="<?= e(url('/meetings/' . $m['id'])) ?>" class="list-group-item list-group-item-action px-0 bg-transparent">
              <div class="d-flex justify-content-between">
                <span class="fw-semibold small"><?= e($m['title']) ?></span>
                <span class="badge bg-primary-subtle text-primary"><?= (int) $m['actions_count'] ?> tindak lanjut</span>
              </div>
              <div class="small text-muted"><?= e(format_date_id($m['meeting_date'], true)) ?> &bull; <?= e($m['room_or_link'] ?: 'Ruang Rapat PMI') ?></div>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card-enterprise p-3 h-100">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0"><i class="fa-solid fa-calendar-days text-primary me-2"></i>Kalender Agenda Kegiatan (<?= count($agendas) ?>)</h6>
        <?php if (!empty($eofficeLastSync)): ?>
          <span class="text-muted" style="font-size:0.72rem;">Sync E-Office: <?= e(format_date_id($eofficeLastSync, true)) ?></span>
        <?php endif; ?>
      </div>
      <?php if (empty($agendas)): ?>
        <div class="empty-state py-4"><i class="fa-regular fa-calendar"></i><div class="small">Belum ada agenda kegiatan.</div></div>
      <?php else: ?>
        <div class="list-group list-group-flush">
          <?php foreach ($agendas as $a): ?>
            <div class="list-group-item px-0 bg-transparent">
              <div class="d-flex justify-content-between align-items-start gap-2">
                <strong class="small"><?= e($a['title']) ?></strong>
                <div class="d-flex gap-1 flex-shrink-0">
                  <?php if (($a['external_source'] ?? '') === 'eoffice'): ?>
                    <a href="https://office.pmi-jateng.or.id" target="_blank" rel="noopener" class="badge bg-primary-subtle text-primary text-decoration-none" title="Buka detail di E-Office">E-Office <i class="fa-solid fa-arrow-up-right-from-square ms-1"></i></a>
                  <?php endif; ?>
                  <span class="badge bg-light text-dark border"><?= e($a['category']) ?></span>
                </div>
              </div>
              <div class="small text-muted"><?= e(format_date_id($a['start_datetime'], true)) ?> &bull; <?= e($a['location'] ?: '-') ?><?= !empty($a['pic_name']) ? ' &bull; PIC: ' . e($a['pic_name']) : '' ?></div>
              <?php if (!empty($a['pengurus_hadir'])): ?>
                <div class="small mt-1"><span class="badge bg-danger-subtle text-danger me-1">Pengurus</span><?= e($a['pengurus_hadir']) ?></div>
              <?php endif; ?>
              <?php if (!empty($a['staf_mendampingi'])): ?>
                <div class="small mt-1"><span class="badge bg-primary-subtle text-primary me-1">Pegawai / Staf</span><?= e($a['staf_mendampingi']) ?></div>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Modal New Agenda -->
<div class="modal fade" id="newAgendaModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" action="<?= e(url('/meetings/agenda')) ?>" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header"><h6 class="modal-title fw-bold">Tambah Agenda Kegiatan</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="mb-2"><label class="form-label small fw-semibold">Judul Agenda *</label><input type="text" name="title" class="form-control" required></div>
        <div class="row g-2 mb-2">
          <div class="col-md-6"><label class="form-label small fw-semibold">Waktu Mulai *</label><input type="datetime-local" name="start_datetime" class="form-control form-control-sm" required></div>
          <div class="col-md-6"><label class="form-label small fw-semibold">Kategori</label><input type="text" name="category" class="form-control form-control-sm" value="Kegiatan Humas"></div>
        </div>
        <div class="mb-2"><label class="form-label small fw-semibold">Lokasi</label><input type="text" name="location" class="form-control"></div>
        <div class="mb-2"><label class="form-label small fw-semibold">PIC</label><select name="pic_user_id" class="form-select form-select-sm"><?php foreach ($users as $u): ?><option value="<?= (int) $u['id'] ?>"><?= e($u['name']) ?></option><?php endforeach; ?></select></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-pmi">Simpan Agenda</button></div>
    </form>
  </div>
</div>

<!-- Modal New Meeting -->
<div class="modal fade" id="newMeetingModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" action="<?= e(url('/meetings')) ?>" enctype="multipart/form-data" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header"><h6 class="modal-title fw-bold">Jadwalkan Rapat</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="mb-2"><label class="form-label small fw-semibold">Judul Rapat *</label><input type="text" name="title" class="form-control" required></div>
        <div class="mb-2"><label class="form-label small fw-semibold">Tanggal &amp; Jam Rapat *</label><input type="datetime-local" name="meeting_date" class="form-control" required></div>
        <div class="mb-2"><label class="form-label small fw-semibold">Ruangan / Link Online</label><input type="text" name="room_or_link" class="form-control" placeholder="Ruang Rapat Lt. 2 / Zoom"></div>
        <div class="mb-2"><label class="form-label small fw-semibold">Agenda Rapat</label><textarea name="agenda_notes" rows="3" class="form-control"></textarea></div>
        <div class="mb-2"><label class="form-label small fw-semibold">Upload Materi Rapat</label><input type="file" name="material_file" class="form-control form-control-sm"></div>
        <label class="form-check small"><input class="form-check-input" type="checkbox" name="recording_consent" value="1"> Seluruh peserta menyetujui pencatatan/rekaman untuk notulen AI</label>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-pmi">Buat Jadwal Rapat</button></div>
    </form>
  </div>
</div>
