<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <div>
    <h4 class="fw-bold mb-1"><i class="fa-solid fa-id-card-clip text-danger me-2"></i>Data Pegawai &amp; Pengurus — Otomasi Ulang Tahun</h4>
    <p class="text-muted small mb-0">Bedakan Pegawai &amp; Pengurus, atur status Aktif/Nonaktif (nonaktif tidak ikut chatbot &amp; ucapan ulang tahun), dan kelola grup WA per orang</p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <button type="button" class="btn btn-outline-success btn-sm" id="btnSyncWaGroups"><i class="fa-brands fa-whatsapp me-1"></i>Sync Grup WA Bot</button>
    <button class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#importCsvModal"><i class="fa-solid fa-file-import me-1"></i>Import CSV</button>
    <a href="<?= e(url('/employees/export')) ?>" class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-file-csv me-1"></i>Export CSV</a>
    <button class="btn btn-pmi btn-sm" data-bs-toggle="modal" data-bs-target="#addEmpModal"><i class="fa-solid fa-user-plus me-1"></i>Tambah Data</button>
  </div>
</div>

<!-- Summary KPIs -->
<div class="row g-3 mb-4">
  <div class="col-4"><div class="card-enterprise p-3"><div class="kpi-label">Pegawai Aktif</div><div class="kpi-value text-primary"><?= (int) ($counts['pegawai_active'] ?? 0) ?></div></div></div>
  <div class="col-4"><div class="card-enterprise p-3"><div class="kpi-label">Pengurus Aktif</div><div class="kpi-value text-danger"><?= (int) ($counts['pengurus_active'] ?? 0) ?></div></div></div>
  <div class="col-4"><div class="card-enterprise p-3"><div class="kpi-label">Nonaktif (Tidak Berfungsi)</div><div class="kpi-value text-secondary"><?= (int) ($counts['inactive'] ?? 0) ?></div></div></div>
</div>

<!-- Birthday Highlights & Config -->
<div class="row g-3 mb-4">
  <div class="col-lg-5">
    <div class="card-enterprise p-3 h-100 border-danger border-opacity-25">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="fw-bold mb-0"><i class="fa-solid fa-cake-candles text-danger me-2"></i>Ulang Tahun Hari Ini (<?= count($todayBirthdays) ?>)</h6>
        <?php if (!empty($todayBirthdays)): ?>
          <form method="POST" action="<?= e(url('/employees/birthday/send')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="force" value="1">
            <button type="submit" class="btn btn-success btn-sm py-0 px-2"><i class="fa-brands fa-whatsapp me-1"></i>Kirim Ucapan Sekarang</button>
          </form>
        <?php endif; ?>
      </div>
      <?php if (empty($todayBirthdays)): ?>
        <p class="small text-muted mb-2">Tidak ada pegawai/pengurus aktif yang berulang tahun hari ini (<?= date('d M') ?>).</p>
      <?php else: ?>
        <ul class="list-group list-group-flush mb-2">
          <?php foreach ($todayBirthdays as $tb): ?>
            <li class="list-group-item px-0 py-1 bg-transparent small d-flex justify-content-between">
              <span><strong><?= e($tb['name']) ?></strong> <span class="badge bg-light text-dark border text-uppercase"><?= e($tb['person_type']) ?></span></span>
              <span class="badge bg-<?= $tb['greeted_at'] ? 'success' : 'warning text-dark' ?>"><?= $tb['greeted_at'] ? 'Sudah Dikirim' : 'Belum Dikirim' ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <div class="border-top pt-2">
        <div class="small fw-semibold text-muted mb-1">Ulang Tahun Bulan Ini (<?= count($monthBirthdays) ?>):</div>
        <?php if (empty($monthBirthdays)): ?>
          <span class="small text-muted">Belum ada data.</span>
        <?php else: ?>
          <div class="d-flex flex-wrap gap-1" style="max-height:95px;overflow:auto;">
            <?php foreach ($monthBirthdays as $mb): ?>
              <span class="badge bg-light text-dark border"><?= date('d M', strtotime((string) $mb['birth_date'])) ?>: <?= e($mb['name']) ?></span>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="col-lg-7">
    <form method="POST" action="<?= e(url('/employees/birthday/config')) ?>" class="card-enterprise p-3 h-100">
      <?= csrf_field() ?>
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="fw-bold mb-0"><i class="fa-brands fa-whatsapp text-success me-2"></i>Pengaturan Ucapan Ulang Tahun Otomatis (Grup + Japri)</h6>
        <label class="form-check form-switch mb-0 small fw-semibold">
          <input class="form-check-input" type="checkbox" name="birthday_auto_enabled" <?= !empty($waSettings['birthday_auto_enabled']) ? 'checked' : '' ?>> Aktif
        </label>
      </div>
      <div class="row g-2 mb-2">
        <div class="col-md-6">
          <label class="form-label small fw-semibold mb-1">Grup WA Cadangan (jika Grup per orang kosong)</label>
          <select name="birthday_group_jid" class="form-select form-select-sm">
            <option value="">-- Tidak pakai grup cadangan --</option>
            <?php foreach (($waGroups ?? []) as $wg): ?>
              <option value="<?= e($wg['jid']) ?>" <?= ($waSettings['birthday_group_jid'] ?? '') === $wg['jid'] ? 'selected' : '' ?>><?= e($wg['name']) ?> (<?= e($wg['jid']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-6 d-flex align-items-end">
          <div class="small text-muted">Variabel: <code>{nama}</code> <code>{jabatan}</code> <code>{unit}</code> <code>{bagian}</code> <code>{seksi}</code> <code>{usia}</code> <code>{organisasi}</code></div>
        </div>
      </div>
      <div class="row g-2 mb-2">
        <div class="col-md-6">
          <label class="form-label small fw-semibold mb-1">Template Ucapan di Grup</label>
          <textarea name="birthday_group_template" rows="2" class="form-control form-control-sm"><?= e($waSettings['birthday_group_template'] ?? '') ?></textarea>
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold mb-1">Template Ucapan Japri (ke WA Pegawai/Pengurus)</label>
          <textarea name="birthday_private_template" rows="2" class="form-control form-control-sm"><?= e($waSettings['birthday_private_template'] ?? '') ?></textarea>
        </div>
      </div>
      <div class="d-flex justify-content-between align-items-center">
        <span class="text-muted" style="font-size:0.72rem;">Cron harian aaPanel: <code>php /www/wwwroot/virtualoffice.pmi-jateng.or.id/cron/birthday_greeting.php</code></span>
        <button type="submit" class="btn btn-pmi btn-sm">Simpan Template</button>
      </div>
    </form>
  </div>
</div>

<!-- Filter & Table -->
<div class="card-enterprise p-3">
  <form method="GET" action="<?= e(url('/employees')) ?>" class="row g-2 mb-3">
    <div class="col-md-3">
      <select name="type" class="form-select form-select-sm" onchange="this.form.submit()">
        <option value="">Semua Kategori (Pegawai &amp; Pengurus)</option>
        <option value="pegawai" <?= $typeFilter === 'pegawai' ? 'selected' : '' ?>>Hanya Pegawai</option>
        <option value="pengurus" <?= $typeFilter === 'pengurus' ? 'selected' : '' ?>>Hanya Pengurus</option>
      </select>
    </div>
    <div class="col-md-2">
      <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
        <option value="">Semua Status</option>
        <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Aktif</option>
        <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Nonaktif</option>
      </select>
    </div>
    <div class="col-md-5"><input type="search" name="q" class="form-control form-control-sm" value="<?= e($q) ?>" placeholder="Cari nama, NIP, jabatan, atau nomor WA..."></div>
    <div class="col-md-2"><button type="submit" class="btn btn-outline-danger btn-sm w-100">Cari</button></div>
  </form>

  <?php if (empty($employees)): ?>
    <div class="empty-state py-4"><i class="fa-solid fa-users"></i><h6>Belum ada data Pegawai / Pengurus</h6><p class="small mb-0">Klik <strong>Import CSV</strong> atau <strong>Tambah Data</strong> untuk mengisi database.</p></div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-hover table-sm align-middle mb-0">
        <thead><tr><th>Nama</th><th>Kategori</th><th>Unit / Bagian / Seksi</th><th>No. WhatsApp</th><th>Tgl Lahir</th><th>Status</th><th class="text-end">Aksi</th></tr></thead>
        <tbody>
          <?php foreach ($employees as $emp): ?>
          <tr class="<?= !$emp['is_active'] ? 'opacity-50' : '' ?>">
            <td>
              <div class="fw-semibold small"><?= e($emp['name']) ?></div>
              <div class="text-muted" style="font-size:0.72rem;"><?= e($emp['position'] ?: '-') ?></div>
            </td>
            <td>
              <span class="badge bg-<?= $emp['person_type'] === 'pengurus' ? 'danger' : 'primary' ?>-subtle text-<?= $emp['person_type'] === 'pengurus' ? 'danger' : 'primary' ?> text-uppercase">
                <?= e($emp['person_type']) ?>
              </span>
            </td>
            <td class="small">
              <?php
                if ($emp['person_type'] === 'pengurus') {
                    echo '<span class="fw-semibold">' . e($emp['position'] ?: 'Pengurus') . '</span>';
                } else {
                    $ubs = array_filter([$emp['unit_name'] ?? '', $emp['bagian_name'] ?? '', $emp['seksi_name'] ?? '']);
                    echo !empty($ubs) ? e(implode(' / ', $ubs)) : '<span class="text-muted">-</span>';
                }
              ?>
            </td>
            <td class="small"><code><?= e($emp['phone_wa'] ?: '-') ?></code></td>
            <td class="small text-nowrap"><?= e(format_date_id($emp['birth_date'])) ?></td>
            <td>
              <?php if ($emp['is_active']): ?>
                <span class="badge bg-success">Aktif</span>
              <?php else: ?>
                <span class="badge bg-secondary">Nonaktif</span>
              <?php endif; ?>
            </td>
            <td class="text-end text-nowrap">
              <form method="POST" action="<?= e(url('/employees/' . $emp['id'] . '/toggle')) ?>" class="d-inline">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-outline-<?= $emp['is_active'] ? 'warning' : 'success' ?> btn-sm py-0 px-2" title="<?= $emp['is_active'] ? 'Nonaktifkan (tidak ikut bot & ultah)' : 'Aktifkan kembali' ?>">
                  <?= $emp['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?>
                </button>
              </form>
              <button class="btn btn-outline-primary btn-sm py-0 px-2" data-bs-toggle="modal" data-bs-target="#editEmpModal<?= (int) $emp['id'] ?>">Edit</button>
              <form method="POST" action="<?= e(url('/employees/' . $emp['id'] . '/delete')) ?>" class="d-inline" data-confirm-delete="Hapus data ini?">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2"><i class="fa-solid fa-trash"></i></button>
              </form>
            </td>
          </tr>

          <!-- Edit Modal -->
          <div class="modal fade" id="editEmpModal<?= (int) $emp['id'] ?>" tabindex="-1">
            <div class="modal-dialog">
              <form method="POST" action="<?= e(url('/employees/' . $emp['id'] . '/update')) ?>" class="modal-content">
                <?= csrf_field() ?>
                <div class="modal-header"><h6 class="modal-title fw-bold">Edit: <?= e($emp['name']) ?></h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                  <div class="row g-2 mb-2">
                    <div class="col-md-4"><label class="form-label small fw-semibold">Kategori *</label>
                      <select name="person_type" class="form-select form-select-sm emp-type-select">
                        <option value="pegawai" <?= $emp['person_type'] === 'pegawai' ? 'selected' : '' ?>>Pegawai</option>
                        <option value="pengurus" <?= $emp['person_type'] === 'pengurus' ? 'selected' : '' ?>>Pengurus</option>
                      </select>
                    </div>
                    <div class="col-md-8"><label class="form-label small fw-semibold">Nama Lengkap *</label><input type="text" name="name" class="form-control form-control-sm" value="<?= e($emp['name']) ?>" required></div>
                  </div>
                  <div class="row g-2 mb-2 emp-pegawai-only <?= $emp['person_type'] === 'pengurus' ? 'd-none' : '' ?>">
                    <div class="col-md-4"><label class="form-label small fw-semibold">Unit</label><input type="text" name="unit_name" class="form-control form-control-sm" value="<?= e($emp['unit_name'] ?? '') ?>" placeholder="cth: Markas / UDD"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Bagian</label><input type="text" name="bagian_name" class="form-control form-control-sm" value="<?= e($emp['bagian_name'] ?? '') ?>" placeholder="cth: Humas & Infokom"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Seksi</label><input type="text" name="seksi_name" class="form-control form-control-sm" value="<?= e($emp['seksi_name'] ?? '') ?>" placeholder="cth: IT / Posko"></div>
                  </div>
                  <div class="row g-2 mb-2">
                    <div class="col-md-6"><label class="form-label small fw-semibold">Jabatan</label><input type="text" name="position" list="jabatanPengurusList" class="form-control form-control-sm" value="<?= e($emp['position']) ?>" placeholder="Ketua / Wakil Ketua / Bendahara / Staf"></div>
                    <div class="col-md-6"><label class="form-label small fw-semibold">Departemen Sistem</label>
                      <select name="department_id" class="form-select form-select-sm">
                        <?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>" <?= (int) $emp['department_id'] === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?>
                      </select>
                    </div>
                  </div>
                  <div class="row g-2 mb-2">
                    <div class="col-md-6"><label class="form-label small fw-semibold">No. WhatsApp (628...)</label><input type="text" name="phone_wa" class="form-control form-control-sm" value="<?= e($emp['phone_wa']) ?>"></div>
                    <div class="col-md-6"><label class="form-label small fw-semibold">Tanggal Lahir</label><input type="date" name="birth_date" class="form-control form-control-sm" value="<?= e($emp['birth_date']) ?>"></div>
                  </div>
                  <div class="mb-2">
                    <label class="form-label small fw-semibold">Grup WhatsApp Tujuan (diikuti bot)</label>
                    <select name="wa_group_jid" class="form-select form-select-sm">
                      <option value="">-- Tanpa Grup WA (Hanya Japri) --</option>
                      <?php
                        $curJid = (string) ($emp['wa_group_jid'] ?? '');
                        $foundCur = false;
                        foreach (($waGroups ?? []) as $wg):
                          if ($wg['jid'] === $curJid) $foundCur = true;
                      ?>
                        <option value="<?= e($wg['jid']) ?>" <?= $curJid === $wg['jid'] ? 'selected' : '' ?>><?= e($wg['name']) ?> (<?= e($wg['jid']) ?>)</option>
                      <?php endforeach; ?>
                      <?php if ($curJid !== '' && !$foundCur): ?>
                        <option value="<?= e($curJid) ?>" selected><?= e($curJid) ?></option>
                      <?php endif; ?>
                    </select>
                  </div>
                  <label class="form-check small"><input class="form-check-input" type="checkbox" name="is_active" <?= $emp['is_active'] ? 'checked' : '' ?>> Status Aktif (centang agar aktif di chatbot &amp; ucapan ulang tahun)</label>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-pmi">Simpan</button></div>
              </form>
            </div>
          </div>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<!-- Add Modal -->
<div class="modal fade" id="addEmpModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" action="<?= e(url('/employees')) ?>" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header"><h6 class="modal-title fw-bold">Tambah Data Pegawai / Pengurus</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="row g-2 mb-2">
          <div class="col-md-4"><label class="form-label small fw-semibold">Kategori *</label>
            <select name="person_type" class="form-select form-select-sm emp-type-select"><option value="pegawai">Pegawai</option><option value="pengurus">Pengurus</option></select>
          </div>
          <div class="col-md-8"><label class="form-label small fw-semibold">Nama Lengkap *</label><input type="text" name="name" class="form-control form-control-sm" required></div>
        </div>
        <div class="row g-2 mb-2 emp-pegawai-only">
          <div class="col-md-4"><label class="form-label small fw-semibold">Unit</label><input type="text" name="unit_name" class="form-control form-control-sm" placeholder="cth: Markas / UDD"></div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Bagian</label><input type="text" name="bagian_name" class="form-control form-control-sm" placeholder="cth: Humas & Infokom"></div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Seksi</label><input type="text" name="seksi_name" class="form-control form-control-sm" placeholder="cth: IT / Posko"></div>
        </div>
        <div class="row g-2 mb-2">
          <div class="col-md-6"><label class="form-label small fw-semibold">Jabatan</label><input type="text" name="position" list="jabatanPengurusList" class="form-control form-control-sm" placeholder="Ketua / Wakil Ketua / Bendahara / Staf"></div>
          <div class="col-md-6"><label class="form-label small fw-semibold">Departemen Sistem</label>
            <select name="department_id" class="form-select form-select-sm"><?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>"><?= e($d['name']) ?></option><?php endforeach; ?></select>
          </div>
        </div>
        <div class="row g-2 mb-2">
          <div class="col-md-6"><label class="form-label small fw-semibold">No. WhatsApp</label><input type="text" name="phone_wa" class="form-control form-control-sm" placeholder="0812xxx / 62812xxx"></div>
          <div class="col-md-6"><label class="form-label small fw-semibold">Tanggal Lahir *</label><input type="date" name="birth_date" class="form-control form-control-sm" required></div>
        </div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Grup WhatsApp Tujuan (diikuti bot)</label>
          <select name="wa_group_jid" class="form-select form-select-sm">
            <option value="">-- Tanpa Grup WA (Hanya Japri) --</option>
            <?php foreach (($waGroups ?? []) as $wg): ?>
              <option value="<?= e($wg['jid']) ?>"><?= e($wg['name']) ?> (<?= e($wg['jid']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-pmi">Simpan</button></div>
    </form>
  </div>
</div>

<!-- Import CSV Modal -->
<div class="modal fade" id="importCsvModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" action="<?= e(url('/employees/import')) ?>" enctype="multipart/form-data" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header"><h6 class="modal-title fw-bold">Import CSV Data Pegawai &amp; Pengurus</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <p class="small text-muted">Format kolom CSV: <code>Nama, Nomor WhatsApp, Tanggal Ulang Tahun (DD/MM/YYYY), Nomor Grup WhatsApp, Kategori (pegawai/pengurus)</code>.</p>
        <input type="file" name="csv_file" class="form-control" accept=".csv,text/csv" required>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-pmi">Import Sekarang</button></div>
    </form>
  </div>
</div>

<datalist id="jabatanPengurusList">
  <option value="Ketua">
  <option value="Wakil Ketua">
  <option value="Sekretaris">
  <option value="Wakil Sekretaris">
  <option value="Bendahara">
  <option value="Ketua Bidang">
  <option value="Anggota Pengurus">
  <option value="Dewan Kehormatan">
</datalist>

<script>
document.querySelectorAll('.emp-type-select').forEach(sel => {
  sel.addEventListener('change', function () {
    const form = this.closest('form');
    const row = form?.querySelector('.emp-pegawai-only');
    if (row) row.classList.toggle('d-none', this.value === 'pengurus');
  });
});

document.getElementById('btnSyncWaGroups')?.addEventListener('click', async function () {
  this.disabled = true;
  this.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i>Menyinkronkan...';
  const res = await PMI.api('/api/wa-chatbot/sync-groups', { method: 'POST' });
  this.disabled = false;
  this.innerHTML = '<i class="fa-brands fa-whatsapp me-1"></i>Sync Grup WA Bot';
  PMI.toast(res.success ? 'success' : 'warning', res.message || 'Selesai');
  if (res.success) setTimeout(() => location.reload(), 900);
});
</script>
