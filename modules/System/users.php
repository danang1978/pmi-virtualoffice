<div class="d-flex justify-content-between align-items-center mb-4">
  <div>
    <h4 class="fw-bold mb-1">Manajemen Pengguna &amp; Role (RBAC)</h4>
    <p class="text-muted small mb-0">Kelola akun staf Bagian Humas &amp; Infokom serta matriks hak akses per jabatan</p>
  </div>
  <button class="btn btn-pmi btn-sm" data-bs-toggle="modal" data-bs-target="#addUserModal">
    <i class="fa-solid fa-user-plus me-1"></i>Tambah Pengguna
  </button>
</div>

<ul class="nav nav-tabs mb-3" role="tablist">
  <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#users-tab" type="button">Daftar Pengguna (<?= count($users) ?>)</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#roles-tab" type="button">Matriks Hak Akses Role (<?= count($roles) ?>)</button></li>
</ul>

<div class="tab-content">
  <div class="tab-pane fade show active" id="users-tab">
    <div class="card-enterprise p-3">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead>
            <tr>
              <th>Nama &amp; Jabatan</th>
              <th>Unit Kerja</th>
              <th>Username / Email</th>
              <th>Role</th>
              <th>Status</th>
              <th>Login Terakhir</th>
              <th class="text-end">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($users as $u): ?>
            <tr>
              <td>
                <div class="fw-semibold"><?= e($u['name']) ?></div>
                <div class="text-muted small"><?= e($u['job_title'] ?: '-') ?></div>
              </td>
              <td class="small"><?= e($u['department_name'] ?: '-') ?></td>
              <td>
                <div class="small fw-semibold"><?= e($u['username']) ?></div>
                <div class="text-muted small"><?= e($u['email']) ?></div>
              </td>
              <td><span class="badge bg-primary-subtle text-primary"><?= e($u['role_names'] ?: '-') ?></span></td>
              <td>
                <?php if ($u['is_active']): ?>
                  <span class="badge bg-success-subtle text-success">Aktif</span>
                <?php else: ?>
                  <span class="badge bg-secondary-subtle text-secondary">Nonaktif</span>
                <?php endif; ?>
              </td>
              <td class="small text-muted"><?= e(format_date_id($u['last_login_at'], true)) ?></td>
              <td class="text-end">
                <button class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#editUserModal<?= (int) $u['id'] ?>">Edit</button>
                <form method="POST" action="<?= e(url('/system/users/' . $u['id'] . '/toggle')) ?>" class="d-inline">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-outline-<?= $u['is_active'] ? 'warning' : 'success' ?> btn-sm">
                    <?= $u['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?>
                  </button>
                </form>
              </td>
            </tr>

            <!-- Edit Modal -->
            <div class="modal fade" id="editUserModal<?= (int) $u['id'] ?>" tabindex="-1">
              <div class="modal-dialog">
                <form method="POST" action="<?= e(url('/system/users/' . $u['id'] . '/update')) ?>" class="modal-content">
                  <?= csrf_field() ?>
                  <div class="modal-header"><h6 class="modal-title fw-bold">Edit Pengguna: <?= e($u['name']) ?></h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                  <div class="modal-body">
                    <div class="mb-2"><label class="form-label small fw-semibold">Nama Lengkap</label><input type="text" name="name" class="form-control" value="<?= e($u['name']) ?>" required></div>
                    <div class="mb-2"><label class="form-label small fw-semibold">Jabatan</label><input type="text" name="job_title" class="form-control" value="<?= e($u['job_title']) ?>"></div>
                    <div class="mb-2"><label class="form-label small fw-semibold">Unit Kerja / Divisi</label>
                      <select name="department_id" class="form-select">
                        <?php foreach ($departments as $d): ?>
                          <option value="<?= (int) $d['id'] ?>" <?= (int) $u['department_id'] === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                    <div class="mb-2"><label class="form-label small fw-semibold">Role</label>
                      <select name="role_id" class="form-select">
                        <?php foreach ($roles as $r): ?>
                          <option value="<?= (int) $r['id'] ?>" <?= str_contains((string) $u['role_ids'], (string) $r['id']) ? 'selected' : '' ?>><?= e($r['name']) ?></option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                    <div class="mb-2"><label class="form-label small fw-semibold">No. HP / WhatsApp</label><input type="text" name="phone" class="form-control" value="<?= e($u['phone']) ?>"></div>
                    <div class="mb-2"><label class="form-label small fw-semibold">Telegram Chat ID</label><input type="text" name="telegram_chat_id" class="form-control" value="<?= e($u['telegram_chat_id']) ?>"></div>
                    <div class="mb-2"><label class="form-label small fw-semibold">Kata Sandi Baru (kosongkan jika tidak diubah)</label><input type="password" name="password" class="form-control" minlength="8"></div>
                  </div>
                  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-pmi">Simpan Perubahan</button></div>
                </form>
              </div>
            </div>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="tab-pane fade" id="roles-tab">
    <div class="row g-3">
      <?php foreach ($roles as $role): ?>
      <div class="col-lg-6">
        <form method="POST" action="<?= e(url('/system/roles/' . $role['id'] . '/permissions')) ?>" class="card-enterprise p-3 h-100">
          <?= csrf_field() ?>
          <div class="d-flex justify-content-between align-items-center mb-2">
            <div>
              <h6 class="fw-bold mb-0"><?= e($role['name']) ?></h6>
              <div class="text-muted small"><?= e($role['description']) ?></div>
            </div>
            <button type="submit" class="btn btn-pmi btn-sm">Simpan Izin</button>
          </div>
          <hr class="my-2">
          <div class="row g-1" style="max-height:280px; overflow-y:auto;">
            <?php $assigned = $rolePermMap[(int) $role['id']] ?? []; ?>
            <?php foreach ($permissions as $perm): ?>
              <div class="col-md-6">
                <label class="form-check small">
                  <input class="form-check-input" type="checkbox" name="permissions[]" value="<?= (int) $perm['id'] ?>" <?= in_array((int) $perm['id'], $assigned, true) ? 'checked' : '' ?>>
                  <span class="form-check-label"><?= e($perm['name']) ?></span>
                </label>
              </div>
            <?php endforeach; ?>
          </div>
        </form>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<!-- Add User Modal -->
<div class="modal fade" id="addUserModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" action="<?= e(url('/system/users')) ?>" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header"><h6 class="modal-title fw-bold">Tambah Pengguna Baru</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="mb-2"><label class="form-label small fw-semibold">Nama Lengkap *</label><input type="text" name="name" class="form-control" required></div>
        <div class="row g-2 mb-2">
          <div class="col-md-6"><label class="form-label small fw-semibold">Username *</label><input type="text" name="username" class="form-control" required></div>
          <div class="col-md-6"><label class="form-label small fw-semibold">Email *</label><input type="email" name="email" class="form-control" required></div>
        </div>
        <div class="mb-2"><label class="form-label small fw-semibold">Jabatan</label><input type="text" name="job_title" class="form-control" placeholder="cth: Pelaksana Humas"></div>
        <div class="mb-2"><label class="form-label small fw-semibold">Unit Kerja / Divisi *</label>
          <select name="department_id" class="form-select" required>
            <?php foreach ($departments as $d): ?>
              <option value="<?= (int) $d['id'] ?>"><?= e($d['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="mb-2"><label class="form-label small fw-semibold">Role Hak Akses *</label>
          <select name="role_id" class="form-select" required>
            <?php foreach ($roles as $r): ?>
              <option value="<?= (int) $r['id'] ?>"><?= e($r['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="row g-2 mb-2">
          <div class="col-md-6"><label class="form-label small fw-semibold">No. HP</label><input type="text" name="phone" class="form-control"></div>
          <div class="col-md-6"><label class="form-label small fw-semibold">Telegram Chat ID</label><input type="text" name="telegram_chat_id" class="form-control"></div>
        </div>
        <div class="mb-2"><label class="form-label small fw-semibold">Kata Sandi Awal (min. 8 karakter) *</label><input type="password" name="password" class="form-control" minlength="8" required></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-pmi">Simpan Pengguna</button></div>
    </form>
  </div>
</div>
