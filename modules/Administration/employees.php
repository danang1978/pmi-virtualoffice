<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <div>
    <h4 class="fw-bold mb-1"><i class="fa-solid fa-id-card-clip text-danger me-2"></i>Data Staf / Pegawai &amp; Pengurus — Otomasi Ulang Tahun</h4>
    <p class="text-muted small mb-0">Aktif = masuk hitungan data &amp; dapat ucapan ultah &bull; Nonaktif = tidak masuk hitungan data, tetapi <strong>tetap menerima ucapan ultah</strong> &bull; Keluar/Hapus = berhenti total</p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <form method="POST" action="<?= e(url('/employees/sync-eoffice')) ?>" class="d-inline">
      <?= csrf_field() ?>
      <button type="submit" class="btn btn-outline-danger btn-sm" title="Tarik data Pegawai, Pengurus, Dewan Kehormatan &amp; Relawan dari E-Office"><i class="fa-solid fa-rotate me-1"></i>Sync dari E-Office</button>
    </form>
    <button type="button" class="btn btn-outline-success btn-sm" id="btnSyncWaGroups"><i class="fa-brands fa-whatsapp me-1"></i>Sync Grup WA Bot</button>
    <button class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#importCsvModal"><i class="fa-solid fa-file-import me-1"></i>Import CSV</button>
    <a href="<?= e(url('/employees/export')) ?>" class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-file-csv me-1"></i>Export CSV</a>
    <button class="btn btn-pmi btn-sm" data-bs-toggle="modal" data-bs-target="#addEmpModal"><i class="fa-solid fa-user-plus me-1"></i>Tambah Data</button>
  </div>
</div>

<!-- Summary KPIs -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3"><div class="card-enterprise p-3"><div class="kpi-label">Staf / Pegawai Aktif</div><div class="kpi-value text-primary"><?= (int) ($counts['pegawai_active'] ?? 0) ?></div></div></div>
  <div class="col-6 col-md-3"><div class="card-enterprise p-3"><div class="kpi-label">Pengurus Aktif</div><div class="kpi-value text-danger"><?= (int) ($counts['pengurus_active'] ?? 0) ?></div></div></div>
  <div class="col-6 col-md-3"><div class="card-enterprise p-3"><div class="kpi-label">Dewan Kehormatan Aktif</div><div class="kpi-value text-warning"><?= (int) ($counts['dewan_kehormatan_active'] ?? 0) ?></div></div></div>
  <div class="col-6 col-md-3"><div class="card-enterprise p-3"><div class="kpi-label">Nonaktif (Tetap Dapat Ultah)</div><div class="kpi-value text-secondary"><?= (int) ($counts['inactive'] ?? 0) ?></div></div></div>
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
        <p class="small text-muted mb-2">Tidak ada staf/pengurus yang berulang tahun hari ini (<?= date('d M') ?>).</p>
      <?php else: ?>
        <ul class="list-group list-group-flush mb-2">
          <?php foreach ($todayBirthdays as $tb): ?>
            <li class="list-group-item px-0 py-1 bg-transparent small d-flex justify-content-between">
              <span>
                <strong><?= e($tb['name']) ?></strong>
                <span class="badge bg-light text-dark border text-uppercase"><?= $tb['person_type'] === 'pengurus' ? 'Pengurus' : ($tb['person_type'] === 'dewan_kehormatan' ? 'Dewan Kehormatan' : 'Staf') ?></span>
                <?php if (empty($tb['is_active'])): ?><span class="badge bg-secondary">Nonaktif</span><?php endif; ?>
              </span>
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
          <div class="small text-muted">Variabel: <code>{nama}</code> <code>{jabatan}</code> <code>{bidang}</code> <code>{unit}</code> <code>{bagian}</code> <code>{seksi}</code> <code>{usia}</code> <code>{organisasi}</code></div>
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
        <option value="">Semua Kategori</option>
        <option value="pegawai" <?= $typeFilter === 'pegawai' ? 'selected' : '' ?>>Hanya Staf / Pegawai</option>
        <option value="pengurus" <?= $typeFilter === 'pengurus' ? 'selected' : '' ?>>Hanya Pengurus</option>
        <option value="dewan_kehormatan" <?= $typeFilter === 'dewan_kehormatan' ? 'selected' : '' ?>>Hanya Dewan Kehormatan</option>
        <option value="relawan" <?= $typeFilter === 'relawan' ? 'selected' : '' ?>>Hanya Relawan (Posko)</option>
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
    <?php
      $groupNameByJid = [];
      foreach (($waGroups ?? []) as $wg) {
          $groupNameByJid[(string) ($wg['jid'] ?? '')] = (string) ($wg['name'] ?? $wg['jid'] ?? '');
      }
      $fallbackGroupJid = trim((string) ($waSettings['birthday_group_jid'] ?? ''));
      $fallbackGroupName = $fallbackGroupJid !== '' ? ($groupNameByJid[$fallbackGroupJid] ?? $fallbackGroupJid) : '';
    ?>
    <div class="table-responsive">
      <table class="table table-hover table-sm align-middle mb-0">
        <thead><tr><th>Nama</th><th>JK</th><th>Kategori</th><th>Jabatan</th><th>Unit / Bagian / Bidang</th><th>No. WhatsApp</th><th>Grup WA Ultah</th><th>Tgl Lahir</th><th>Status</th><th class="text-end">Aksi</th></tr></thead>
        <tbody>
          <?php foreach ($employees as $emp): ?>
          <tr class="<?= !$emp['is_active'] ? 'opacity-50' : '' ?>">
            <td>
              <div class="fw-semibold small"><?= e($emp['name']) ?></div>
            </td>
            <td class="text-nowrap">
              <?php if (($emp['gender'] ?? '') === 'L'): ?>
                <span class="badge bg-info-subtle text-primary">L (Bapak)</span>
              <?php elseif (($emp['gender'] ?? '') === 'P'): ?>
                <span class="badge bg-danger-subtle text-danger">P (Ibu)</span>
              <?php else: ?>
                <span class="badge bg-warning-subtle text-dark">Belum Diisi</span>
              <?php endif; ?>
            </td>
            <td>
              <?php
                $badgeCls = match ($emp['person_type']) {
                    'pengurus' => 'bg-danger-subtle text-danger',
                    'dewan_kehormatan' => 'bg-warning-subtle text-dark',
                    'relawan' => 'bg-success-subtle text-success',
                    default => 'bg-primary-subtle text-primary',
                };
                $badgeLbl = match ($emp['person_type']) {
                    'pengurus' => 'Pengurus',
                    'dewan_kehormatan' => 'Dewan Kehormatan',
                    'relawan' => 'Relawan',
                    default => 'Staf / Pegawai',
                };
              ?>
              <span class="badge <?= $badgeCls ?>"><?= $badgeLbl ?></span>
            </td>
            <td class="small fw-semibold"><?= e($emp['position'] ?: '-') ?></td>
            <td class="small">
              <?php
                if ($emp['person_type'] === 'pengurus') {
                    echo !empty($emp['bagian_name']) ? '<span class="badge bg-danger-subtle text-danger">' . e((string) $emp['bagian_name']) . '</span>' : '<span class="text-muted">-</span>';
                } elseif (in_array($emp['person_type'], ['dewan_kehormatan', 'relawan'], true)) {
                    echo '<span class="text-muted">-</span>';
                } else {
                    $ubs = array_filter([$emp['unit_name'] ?? '', $emp['bagian_name'] ?? '', $emp['seksi_name'] ?? '']);
                    echo !empty($ubs) ? e(implode(' / ', $ubs)) : '<span class="text-muted">-</span>';
                }
              ?>
            </td>
            <td class="small"><code><?= e($emp['phone_wa'] ?: '-') ?></code></td>
            <td style="min-width:210px;">
              <?php
                $empGrpJids = \App\Controllers\EmployeesController::parseGroupJids((string) ($emp['wa_group_jid'] ?? ''));
              ?>
              <div class="dropdown emp-group-dropdown" data-emp-id="<?= (int) $emp['id'] ?>" data-fallback-name="<?= e($fallbackGroupName) ?>">
                <button type="button" class="btn btn-light btn-sm border text-start w-100 d-flex justify-content-between align-items-center gap-1 dropdown-toggle" data-bs-toggle="dropdown" data-bs-auto-close="outside" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false">
                  <span class="emp-group-badges d-flex flex-wrap gap-1">
                    <?php if (!empty($empGrpJids)): ?>
                      <?php foreach ($empGrpJids as $gj): ?>
                        <span class="badge bg-success-subtle text-success"><i class="fa-brands fa-whatsapp me-1"></i><?= e($groupNameByJid[$gj] ?? $gj) ?></span>
                      <?php endforeach; ?>
                    <?php elseif ($fallbackGroupName !== ''): ?>
                      <span class="badge bg-light text-dark border">Cadangan: <?= e($fallbackGroupName) ?></span>
                    <?php else: ?>
                      <span class="badge bg-secondary-subtle text-secondary">Hanya Japri</span>
                    <?php endif; ?>
                  </span>
                </button>
                <div class="dropdown-menu p-2 shadow-sm" style="min-width:260px;max-height:240px;overflow:auto;">
                  <div class="small fw-bold text-muted mb-1 px-1">Pilih Grup WA Ultah (bisa &gt;1):</div>
                  <?php if (empty($waGroups)): ?>
                    <div class="small text-muted px-1">Klik "Sync Grup WA Bot" dulu.</div>
                  <?php else: ?>
                    <?php foreach ($waGroups as $wg): ?>
                      <?php $isChecked = in_array((string) $wg['jid'], $empGrpJids, true); ?>
                      <label class="form-check dropdown-item rounded py-1 px-2 mb-0 d-flex align-items-center gap-2" style="cursor:pointer;">
                        <input class="form-check-input m-0 emp-group-chk" type="checkbox" value="<?= e($wg['jid']) ?>" data-name="<?= e($wg['name']) ?>" <?= $isChecked ? 'checked' : '' ?>>
                        <span class="text-wrap"><?= e($wg['name']) ?></span>
                      </label>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </div>
              </div>
            </td>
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
                <button type="submit" class="btn btn-outline-<?= $emp['is_active'] ? 'warning' : 'success' ?> btn-sm py-0 px-2" title="<?= $emp['is_active'] ? 'Nonaktifkan (tidak masuk hitungan data, tetap dapat ucapan ultah)' : 'Aktifkan kembali ke hitungan data' ?>">
                  <?= $emp['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?>
                </button>
              </form>
              <button type="button"
                class="btn btn-outline-primary btn-sm py-0 px-2 btn-edit-emp"
                data-action="<?= e(url('/employees/' . $emp['id'] . '/update')) ?>"
                data-person-type="<?= e($emp['person_type'] ?? 'pegawai') ?>"
                data-name="<?= e($emp['name'] ?? '') ?>"
                data-gender="<?= e($emp['gender'] ?? '') ?>"
                data-unit="<?= e($emp['unit_name'] ?? '') ?>"
                data-bagian="<?= e($emp['bagian_name'] ?? '') ?>"
                data-seksi="<?= e($emp['seksi_name'] ?? '') ?>"
                data-position="<?= e($emp['position'] ?? '') ?>"
                data-department-id="<?= (int) ($emp['department_id'] ?? 1) ?>"
                data-phone="<?= e($emp['phone_wa'] ?? '') ?>"
                data-birth-date="<?= e($emp['birth_date'] ?? '') ?>"
                data-wa-group="<?= e($emp['wa_group_jid'] ?? '') ?>"
                data-is-active="<?= !empty($emp['is_active']) ? '1' : '0' ?>">Edit</button>
              <form method="POST" action="<?= e(url('/employees/' . $emp['id'] . '/delete')) ?>" class="d-inline" data-confirm-delete="Tandai keluar / hapus data ini? (Tidak lagi dihitung dan tidak menerima ucapan ulang tahun)">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2" title="Keluar / Hapus (berhenti menerima ucapan ultah)"><i class="fa-solid fa-trash"></i></button>
              </form>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<!-- Reusable Edit Modal (di luar tabel agar layout tidak rusak) -->
<div class="modal fade" id="editEmpModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="POST" action="" id="editEmpForm" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header">
        <h6 class="modal-title fw-bold" id="editEmpModalTitle">Edit Data</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="row g-2 mb-2">
          <div class="col-md-5">
            <label class="form-label small fw-semibold">Kategori *</label>
            <select name="person_type" id="editPersonType" class="form-select form-select-sm emp-type-select" required>
              <option value="pegawai">Staf / Pegawai</option>
              <option value="pengurus">Pengurus</option>
              <option value="dewan_kehormatan">Dewan Kehormatan</option>
              <option value="relawan">Relawan (Posko — tidak dihitung sbg pegawai)</option>
            </select>
          </div>
          <div class="col-md-7">
            <label class="form-label small fw-semibold">Nama Lengkap *</label>
            <input type="text" name="name" id="editName" class="form-control form-control-sm" required>
          </div>
        </div>
        <div class="row g-2 mb-2 emp-pegawai-only" id="editPegawaiOnlyRow">
          <div class="col-md-4"><label class="form-label small fw-semibold">Unit</label><input type="text" name="unit_name" id="editUnit" class="form-control form-control-sm" placeholder="cth: Markas / UDD"></div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Bagian</label><input type="text" name="bagian_name" id="editBagian" class="form-control form-control-sm" placeholder="cth: Humas & Infokom"></div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Seksi</label><input type="text" name="seksi_name" id="editSeksi" class="form-control form-control-sm" placeholder="cth: IT / Posko"></div>
        </div>
        <div class="row g-2 mb-2">
          <div class="col-md-6"><label class="form-label small fw-semibold">Jabatan</label><input type="text" name="position" id="editPosition" list="jabatanPengurusList" class="form-control form-control-sm" placeholder="Ketua / Wakil Ketua / Bendahara / Staf"></div>
          <div class="col-md-6 emp-pengurus-only d-none">
            <label class="form-label small fw-semibold">Bidang (Pengurus)</label>
            <input type="text" name="bidang_name" id="editBidang" list="bidangPengurusList" class="form-control form-control-sm" placeholder="cth: Bidang Organisasi / Bidang Diklat">
          </div>
          <div class="col-md-6 emp-pegawai-dept">
            <label class="form-label small fw-semibold">Departemen Sistem</label>
            <select name="department_id" id="editDepartmentId" class="form-select form-select-sm">
              <?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>"><?= e($d['name']) ?></option><?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="row g-2 mb-2">
          <div class="col-md-4"><label class="form-label small fw-semibold">Jenis Kelamin</label>
            <select name="gender" id="editGender" class="form-select form-select-sm">
              <option value="">-- Pilih --</option>
              <option value="L">Laki-laki (Bapak)</option>
              <option value="P">Perempuan (Ibu)</option>
            </select>
          </div>
          <div class="col-md-4"><label class="form-label small fw-semibold">No. WhatsApp (628...)</label><input type="text" name="phone_wa" id="editPhone" class="form-control form-control-sm"></div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Tanggal Lahir</label><input type="date" name="birth_date" id="editBirthDate" class="form-control form-control-sm"></div>
        </div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Grup WhatsApp Tujuan Ultah (bisa pilih lebih dari 1)</label>
          <div class="border rounded p-2 bg-body-tertiary" id="editWaGroupList" style="max-height:130px;overflow:auto;">
            <?php foreach (($waGroups ?? []) as $wg): ?>
              <label class="form-check small mb-1">
                <input class="form-check-input edit-wa-grp-chk" type="checkbox" name="wa_group_jids[]" value="<?= e($wg['jid']) ?>">
                <span><?= e($wg['name']) ?></span>
              </label>
            <?php endforeach; ?>
          </div>
          <input type="hidden" name="wa_group_jids[]" value="">
        </div>
        <label class="form-check small mt-2">
          <input class="form-check-input" type="checkbox" name="is_active" id="editIsActive">
          Status Aktif (jika tidak dicentang = Nonaktif: tidak masuk hitungan data Staf/Pengurus, tetapi <strong>tetap menerima ucapan ulang tahun</strong>)
        </label>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-pmi">Simpan Perubahan</button>
      </div>
    </form>
  </div>
</div>

<!-- Add Modal -->
<div class="modal fade" id="addEmpModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="POST" action="<?= e(url('/employees')) ?>" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header"><h6 class="modal-title fw-bold">Tambah Data Staf / Pegawai atau Pengurus</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="row g-2 mb-2">
          <div class="col-md-5"><label class="form-label small fw-semibold">Kategori *</label>
            <select name="person_type" class="form-select form-select-sm emp-type-select" required>
              <option value="pegawai">Staf / Pegawai</option>
              <option value="pengurus">Pengurus</option>
              <option value="dewan_kehormatan">Dewan Kehormatan</option>
              <option value="relawan">Relawan (Posko — tidak dihitung sbg pegawai)</option>
            </select>
          </div>
          <div class="col-md-7"><label class="form-label small fw-semibold">Nama Lengkap *</label><input type="text" name="name" class="form-control form-control-sm" required></div>
        </div>
        <div class="row g-2 mb-2 emp-pegawai-only">
          <div class="col-md-4"><label class="form-label small fw-semibold">Unit</label><input type="text" name="unit_name" class="form-control form-control-sm" placeholder="cth: Markas / UDD"></div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Bagian</label><input type="text" name="bagian_name" class="form-control form-control-sm" placeholder="cth: Humas & Infokom"></div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Seksi</label><input type="text" name="seksi_name" class="form-control form-control-sm" placeholder="cth: IT / Posko"></div>
        </div>
        <div class="row g-2 mb-2">
          <div class="col-md-6"><label class="form-label small fw-semibold">Jabatan</label><input type="text" name="position" list="jabatanPengurusList" class="form-control form-control-sm" placeholder="Ketua / Wakil Ketua / Bendahara / Staf"></div>
          <div class="col-md-6 emp-pengurus-only d-none">
            <label class="form-label small fw-semibold">Bidang (Pengurus)</label>
            <input type="text" name="bidang_name" list="bidangPengurusList" class="form-control form-control-sm" placeholder="cth: Bidang Organisasi / Bidang Diklat">
          </div>
          <div class="col-md-6 emp-pegawai-dept"><label class="form-label small fw-semibold">Departemen Sistem</label>
            <select name="department_id" class="form-select form-select-sm"><?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>"><?= e($d['name']) ?></option><?php endforeach; ?></select>
          </div>
        </div>
        <div class="row g-2 mb-2">
          <div class="col-md-4"><label class="form-label small fw-semibold">Jenis Kelamin</label>
            <select name="gender" class="form-select form-select-sm">
              <option value="">-- Pilih --</option>
              <option value="L">Laki-laki (Bapak)</option>
              <option value="P">Perempuan (Ibu)</option>
            </select>
          </div>
          <div class="col-md-4"><label class="form-label small fw-semibold">No. WhatsApp</label><input type="text" name="phone_wa" class="form-control form-control-sm" placeholder="0812xxx / 62812xxx"></div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Tanggal Lahir *</label><input type="date" name="birth_date" class="form-control form-control-sm" required></div>
        </div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Grup WhatsApp Tujuan Ultah (bisa pilih lebih dari 1)</label>
          <div class="border rounded p-2 bg-body-tertiary" style="max-height:130px;overflow:auto;">
            <?php foreach (($waGroups ?? []) as $wg): ?>
              <label class="form-check small mb-1">
                <input class="form-check-input" type="checkbox" name="wa_group_jids[]" value="<?= e($wg['jid']) ?>">
                <span><?= e($wg['name']) ?></span>
              </label>
            <?php endforeach; ?>
          </div>
        </div>
        <label class="form-check small mt-2"><input class="form-check-input" type="checkbox" name="is_active" checked> Status Aktif (masuk hitungan data Staf/Pengurus)</label>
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

<datalist id="bidangPengurusList">
  <option value="Bidang Organisasi">
  <option value="Bidang Penanggulangan Bencana">
  <option value="Bidang Pelayanan Kesehatan dan Sosial">
  <option value="Bidang Unit Donor Darah (UDD)">
  <option value="Bidang PMR dan Relawan">
  <option value="Bidang Pendidikan dan Pelatihan (Diklat)">
  <option value="Bidang Informasi dan Komunikasi (Infokom)">
  <option value="Bidang Pengembangan Sumber Daya (PSD)">
  <option value="Bidang Kerja Sama dan Kemitraan">
</datalist>

<script>
function togglePegawaiFields(selectEl) {
  const form = selectEl.closest('form');
  const row = form?.querySelector('.emp-pegawai-only');
  const deptCol = form?.querySelector('.emp-pegawai-dept');
  const bidangCol = form?.querySelector('.emp-pengurus-only');
  const val = selectEl.value;
  const isPegawai = val === 'pegawai';
  const isPengurus = val === 'pengurus';
  if (row) row.classList.toggle('d-none', !isPegawai);
  if (deptCol) deptCol.classList.toggle('d-none', !isPegawai);
  if (bidangCol) bidangCol.classList.toggle('d-none', !isPengurus);
  const posInput = form?.querySelector('input[name="position"]');
  if (posInput) {
    if (isPengurus) {
      posInput.placeholder = 'Ketua / Wakil Ketua / Sekretaris / Bendahara / Ketua Bidang';
    } else if (val === 'dewan_kehormatan') {
      posInput.placeholder = 'Ketua / Anggota Dewan Kehormatan';
    } else if (val === 'relawan') {
      posInput.placeholder = 'Relawan Posko / KSR / TSR / Driver MJ';
    } else {
      posInput.placeholder = 'Staf / Pelaksana / Kepala Bagian';
    }
  }
}

document.querySelectorAll('.emp-type-select').forEach(sel => {
  sel.addEventListener('change', function () { togglePegawaiFields(this); });
});

document.querySelectorAll('.btn-edit-emp').forEach(btn => {
  btn.addEventListener('click', function () {
    const d = this.dataset;
    document.getElementById('editEmpForm').action = d.action || '';
    document.getElementById('editEmpModalTitle').textContent = 'Edit: ' + (d.name || '');
    const typeSel = document.getElementById('editPersonType');
    typeSel.value = ['pegawai', 'pengurus', 'dewan_kehormatan', 'relawan'].includes(d.personType) ? d.personType : 'pegawai';
    togglePegawaiFields(typeSel);

    document.getElementById('editName').value = d.name || '';
    document.getElementById('editGender').value = d.gender || '';
    document.getElementById('editUnit').value = d.unit || '';
    document.getElementById('editBagian').value = d.bagian || '';
    document.getElementById('editBidang').value = d.bagian || '';
    document.getElementById('editSeksi').value = d.seksi || '';
    document.getElementById('editPosition').value = d.position || '';
    document.getElementById('editDepartmentId').value = d.departmentId || '1';
    document.getElementById('editPhone').value = d.phone || '';
    document.getElementById('editBirthDate').value = d.birthDate || '';
    document.getElementById('editIsActive').checked = d.isActive === '1';

    const selectedJids = (d.waGroup || '').split(',').map(s => s.trim()).filter(Boolean);
    document.querySelectorAll('#editWaGroupList .edit-wa-grp-chk').forEach(chk => {
      chk.checked = selectedJids.includes(chk.value);
    });

    bootstrap.Modal.getOrCreateInstance(document.getElementById('editEmpModal')).show();
  });
});

// Inline checklist Grup WA Ultah langsung di tabel (auto-save AJAX, mendukung >1 grup)
document.querySelectorAll('.emp-group-dropdown').forEach(dd => {
  const empId = dd.dataset.empId;
  const fallbackName = dd.dataset.fallbackName || '';
  const badgesBox = dd.querySelector('.emp-group-badges');
  dd.querySelectorAll('.emp-group-chk').forEach(chk => {
    chk.addEventListener('change', async function () {
      const checked = Array.from(dd.querySelectorAll('.emp-group-chk:checked'));
      const jids = checked.map(c => c.value);
      const res = await PMI.api('/api/employees/' + empId + '/groups', {
        method: 'POST',
        body: { group_jids: jids }
      });
      if (res.success) {
        if (checked.length > 0) {
          badgesBox.innerHTML = checked.map(c =>
            '<span class="badge bg-success-subtle text-success"><i class="fa-brands fa-whatsapp me-1"></i>' +
            c.dataset.name.replace(/</g, '&lt;') + '</span>'
          ).join(' ');
        } else if (fallbackName) {
          badgesBox.innerHTML = '<span class="badge bg-light text-dark border">Cadangan: ' + fallbackName.replace(/</g, '&lt;') + '</span>';
        } else {
          badgesBox.innerHTML = '<span class="badge bg-secondary-subtle text-secondary">Hanya Japri</span>';
        }
        // Keep Edit button data-wa-group in sync too
        const editBtn = dd.closest('tr')?.querySelector('.btn-edit-emp');
        if (editBtn) editBtn.dataset.waGroup = jids.join(',');
        PMI.toast('success', res.message || 'Grup WA tersimpan.');
      } else {
        chk.checked = !chk.checked;
        PMI.toast('error', res.message || 'Gagal menyimpan grup WA.');
      }
    });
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
