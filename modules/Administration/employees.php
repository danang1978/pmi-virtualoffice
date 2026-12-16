<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <div>
    <h4 class="fw-bold mb-1"><i class="fa-solid fa-id-card-clip text-danger me-2"></i>Data Pegawai &amp; Otomasi Ucapan Ulang Tahun</h4>
    <p class="text-muted small mb-0">Kelola database pegawai untuk pencarian otomatis Chatbot WhatsApp serta kirim ucapan ulang tahun otomatis (Grup + Japri)</p>
  </div>
  <div class="d-flex gap-2">
    <a href="<?= e(url('/employees/export')) ?>" class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-file-csv me-1"></i>Export CSV</a>
    <button class="btn btn-pmi btn-sm" data-bs-toggle="modal" data-bs-target="#addEmpModal"><i class="fa-solid fa-user-plus me-1"></i>Tambah Pegawai</button>
  </div>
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
        <p class="small text-muted mb-2">Tidak ada pegawai yang berulang tahun hari ini (<?= date('d M') ?>).</p>
      <?php else: ?>
        <ul class="list-group list-group-flush mb-2">
          <?php foreach ($todayBirthdays as $tb): ?>
            <li class="list-group-item px-0 py-1 bg-transparent small d-flex justify-content-between">
              <span><strong><?= e($tb['name']) ?></strong> (<?= e($tb['position'] ?: '-') ?>)</span>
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
          <div class="d-flex flex-wrap gap-1">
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
          <label class="form-label small fw-semibold mb-1">Target Group JID WA (untuk ucapan di Grup)</label>
          <input type="text" name="birthday_group_jid" class="form-control form-control-sm" value="<?= e($waSettings['birthday_group_jid'] ?? '') ?>" placeholder="cth: 120363xxxxxxxx@g.us">
        </div>
        <div class="col-md-6 d-flex align-items-end">
          <div class="small text-muted">Variabel: <code>{nama}</code> <code>{jabatan}</code> <code>{unit}</code> <code>{usia}</code> <code>{organisasi}</code></div>
        </div>
      </div>
      <div class="row g-2 mb-2">
        <div class="col-md-6">
          <label class="form-label small fw-semibold mb-1">Template Ucapan di Grup</label>
          <textarea name="birthday_group_template" rows="2" class="form-control form-control-sm"><?= e($waSettings['birthday_group_template'] ?? '') ?></textarea>
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold mb-1">Template Ucapan Japri (ke WA Pegawai)</label>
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
    <div class="col-md-4">
      <select name="department_id" class="form-select form-select-sm" onchange="this.form.submit()">
        <option value="0">Semua Unit Kerja (<?= count($employees) ?> pegawai)</option>
        <?php foreach ($departments as $d): ?>
          <option value="<?= (int) $d['id'] ?>" <?= $deptId === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-6"><input type="search" name="q" class="form-control form-control-sm" value="<?= e($q) ?>" placeholder="Cari nama, NIP, jabatan, atau nomor WA..."></div>
    <div class="col-md-2"><button type="submit" class="btn btn-outline-danger btn-sm w-100">Cari</button></div>
  </form>

  <?php if (empty($employees)): ?>
    <div class="empty-state py-4"><i class="fa-solid fa-users"></i><h6>Belum ada data pegawai</h6><p class="small mb-0">Klik "Tambah Pegawai" untuk mengisi tabel pegawai agar bisa diakses Chatbot WA &amp; ucapan ulang tahun otomatis.</p></div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead><tr><th>Nama &amp; NIP</th><th>Jabatan &amp; Unit</th><th>No. WhatsApp</th><th>Tanggal Lahir</th><th>Status</th><th class="text-end">Aksi</th></tr></thead>
        <tbody>
          <?php foreach ($employees as $emp): ?>
          <tr>
            <td>
              <div class="fw-semibold small"><?= e($emp['name']) ?></div>
              <div class="text-muted" style="font-size:0.74rem;"><?= e($emp['nip'] ?: '-') ?></div>
            </td>
            <td class="small">
              <div><?= e($emp['position'] ?: '-') ?></div>
              <div class="text-muted" style="font-size:0.74rem;"><?= e($emp['department_name'] ?: '-') ?></div>
            </td>
            <td class="small"><code><?= e($emp['phone_wa'] ?: '-') ?></code></td>
            <td class="small"><?= e(format_date_id($emp['birth_date'])) ?></td>
            <td><span class="badge bg-<?= $emp['is_active'] ? 'success' : 'secondary' ?>-subtle text-<?= $emp['is_active'] ? 'success' : 'secondary' ?> text-uppercase"><?= e($emp['employment_status']) ?></span></td>
            <td class="text-end text-nowrap">
              <button class="btn btn-outline-primary btn-sm py-0 px-2" data-bs-toggle="modal" data-bs-target="#editEmpModal<?= (int) $emp['id'] ?>">Edit</button>
              <form method="POST" action="<?= e(url('/employees/' . $emp['id'] . '/delete')) ?>" class="d-inline" data-confirm-delete="Hapus data pegawai ini?">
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
                <div class="modal-header"><h6 class="modal-title fw-bold">Edit Pegawai: <?= e($emp['name']) ?></h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                  <div class="row g-2 mb-2">
                    <div class="col-md-4"><label class="form-label small fw-semibold">NIP</label><input type="text" name="nip" class="form-control form-control-sm" value="<?= e($emp['nip']) ?>"></div>
                    <div class="col-md-8"><label class="form-label small fw-semibold">Nama Lengkap *</label><input type="text" name="name" class="form-control form-control-sm" value="<?= e($emp['name']) ?>" required></div>
                  </div>
                  <div class="row g-2 mb-2">
                    <div class="col-md-6"><label class="form-label small fw-semibold">Jabatan</label><input type="text" name="position" class="form-control form-control-sm" value="<?= e($emp['position']) ?>"></div>
                    <div class="col-md-6"><label class="form-label small fw-semibold">Unit Kerja</label>
                      <select name="department_id" class="form-select form-select-sm">
                        <?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>" <?= (int) $emp['department_id'] === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?>
                      </select>
                    </div>
                  </div>
                  <div class="row g-2 mb-2">
                    <div class="col-md-6"><label class="form-label small fw-semibold">No. WhatsApp (628...)</label><input type="text" name="phone_wa" class="form-control form-control-sm" value="<?= e($emp['phone_wa']) ?>"></div>
                    <div class="col-md-6"><label class="form-label small fw-semibold">Tanggal Lahir</label><input type="date" name="birth_date" class="form-control form-control-sm" value="<?= e($emp['birth_date']) ?>"></div>
                  </div>
                  <div class="row g-2 align-items-center">
                    <div class="col-md-6"><label class="form-label small fw-semibold">Status</label>
                      <select name="employment_status" class="form-select form-select-sm">
                        <?php foreach (['tetap' => 'Tetap', 'kontrak' => 'Kontrak', 'relawan' => 'Relawan', 'pengurus' => 'Pengurus', 'magang' => 'Magang'] as $k => $v): ?>
                          <option value="<?= $k ?>" <?= $emp['employment_status'] === $k ? 'selected' : '' ?>><?= $v ?></option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                    <div class="col-md-6 pt-3"><label class="form-check small"><input class="form-check-input" type="checkbox" name="is_active" <?= $emp['is_active'] ? 'checked' : '' ?>> Pegawai Aktif</label></div>
                  </div>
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

<!-- Add Employee Modal -->
<div class="modal fade" id="addEmpModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" action="<?= e(url('/employees')) ?>" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header"><h6 class="modal-title fw-bold">Tambah Data Pegawai</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="row g-2 mb-2">
          <div class="col-md-4"><label class="form-label small fw-semibold">NIP / ID</label><input type="text" name="nip" class="form-control form-control-sm"></div>
          <div class="col-md-8"><label class="form-label small fw-semibold">Nama Lengkap *</label><input type="text" name="name" class="form-control form-control-sm" required></div>
        </div>
        <div class="row g-2 mb-2">
          <div class="col-md-6"><label class="form-label small fw-semibold">Jabatan</label><input type="text" name="position" class="form-control form-control-sm" placeholder="cth: Staf Humas"></div>
          <div class="col-md-6"><label class="form-label small fw-semibold">Unit Kerja</label>
            <select name="department_id" class="form-select form-select-sm">
              <?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>"><?= e($d['name']) ?></option><?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="row g-2 mb-2">
          <div class="col-md-6"><label class="form-label small fw-semibold">No. WhatsApp (untuk Japri Ultah)</label><input type="text" name="phone_wa" class="form-control form-control-sm" placeholder="0812xxx / 62812xxx"></div>
          <div class="col-md-6"><label class="form-label small fw-semibold">Tanggal Lahir *</label><input type="date" name="birth_date" class="form-control form-control-sm" required></div>
        </div>
        <div class="row g-2">
          <div class="col-md-6"><label class="form-label small fw-semibold">Status Kepegawaian</label>
            <select name="employment_status" class="form-select form-select-sm"><option value="tetap">Tetap</option><option value="kontrak">Kontrak</option><option value="relawan">Relawan</option><option value="pengurus">Pengurus</option><option value="magang">Magang</option></select>
          </div>
          <div class="col-md-6"><label class="form-label small fw-semibold">Email</label><input type="email" name="email" class="form-control form-control-sm"></div>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-pmi">Simpan Pegawai</button></div>
    </form>
  </div>
</div>
