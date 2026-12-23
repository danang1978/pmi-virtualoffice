<?php
$sourceLabels = [
    'static_text' => 'Teks Jawaban Statis',
    'db_agendas' => 'Live DB: Agenda Kegiatan',
    'db_news' => 'Live DB: Berita Terbaru',
    'db_employees' => 'Live DB: Pegawai / Pengurus / SDM',
    'db_info_verified' => 'Live DB: Info Operasional Terverifikasi',
    'db_tasks' => 'Live DB: Tugas Aktif',
];
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <div>
    <h4 class="fw-bold mb-1"><i class="fa-solid fa-list-check text-danger me-2"></i>Menu Layanan &amp; Kata Kunci WhatsApp</h4>
    <p class="text-muted small mb-0">Atur semua kata kunci pemicu, sumber data, dan teks jawaban otomatis bot WA di satu tempat agar tertib dan tidak kacau.</p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <button type="button" class="btn btn-outline-success btn-sm" data-bs-toggle="modal" data-bs-target="#previewMenuModal"><i class="fa-brands fa-whatsapp me-1"></i>Pratinjau Balasan "PMI menu"</button>
    <a href="<?= e(url('/wa-chatbot')) ?>" class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-sliders me-1"></i>Pengaturan Chatbot</a>
    <button type="button" class="btn btn-pmi btn-sm" data-bs-toggle="modal" data-bs-target="#addServiceModal"><i class="fa-solid fa-plus me-1"></i>Tambah Menu Layanan</button>
  </div>
</div>

<!-- KPI Summary -->
<?php
  $totalRules = count($responses ?? []);
  $activeCount = count(array_filter($responses ?? [], fn($x) => !empty($x['is_active'])));
  $staticCount = count(array_filter($responses ?? [], fn($x) => ($x['source_type'] ?? '') === 'static_text'));
  $liveCount = $totalRules - $staticCount;
?>
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3"><div class="card-enterprise p-3"><div class="kpi-label">Total Menu Layanan</div><div class="kpi-value text-primary"><?= $totalRules ?></div></div></div>
  <div class="col-6 col-md-3"><div class="card-enterprise p-3"><div class="kpi-label">Menu Aktif</div><div class="kpi-value text-success"><?= $activeCount ?></div></div></div>
  <div class="col-6 col-md-3"><div class="card-enterprise p-3"><div class="kpi-label">Jawaban Teks Statis</div><div class="kpi-value text-dark"><?= $staticCount ?></div></div></div>
  <div class="col-6 col-md-3"><div class="card-enterprise p-3"><div class="kpi-label">Terhubung Database Live</div><div class="kpi-value text-danger"><?= $liveCount ?></div></div></div>
</div>

<!-- Pengaturan Menu Utama (Sapaan Pembuka & Daftar Layanan saat ketik "menu") -->
<?php $mm = $mainMenu ?? []; ?>
<div class="row g-3 mb-4">
  <div class="col-lg-7">
    <form method="POST" action="<?= e(url('/wa-services/main-menu')) ?>" class="card-enterprise p-3 h-100 border-success border-opacity-25">
      <?= csrf_field() ?>
      <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
        <h6 class="fw-bold mb-0"><i class="fa-brands fa-whatsapp text-success me-2"></i>1. Menu Utama (Sapaan &amp; Daftar Layanan saat Ketik "menu")</h6>
        <label class="form-check form-switch mb-0 small fw-semibold">
          <input class="form-check-input" type="checkbox" name="wa_main_menu_enabled" <?= !empty($mm['enabled']) ? 'checked' : '' ?>> Aktif
        </label>
      </div>
      <div class="mb-2">
        <label class="form-label small fw-semibold mb-1">Kata Kunci Pemicu Menu Utama (pisahkan koma)</label>
        <input type="text" name="wa_main_menu_keywords" class="form-control form-control-sm" value="<?= e((string) ($mm['keywords'] ?? 'menu, layanan, bantuan')) ?>" required>
      </div>
      <div class="mb-2">
        <label class="form-label small fw-semibold mb-1">Teks Sapaan Pembuka (muncul paling atas sebelum daftar layanan)</label>
        <textarea name="wa_main_menu_greeting" rows="3" class="form-control form-control-sm" required><?= e((string) ($mm['greeting'] ?? '')) ?></textarea>
      </div>
      <div class="mb-2">
        <label class="form-label small fw-semibold mb-1">Teks Penutup / Petunjuk Bawah</label>
        <input type="text" name="wa_main_menu_footer" class="form-control form-control-sm" value="<?= e((string) ($mm['footer'] ?? '')) ?>">
      </div>
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2">
        <label class="form-check form-switch mb-0 small fw-semibold">
          <input class="form-check-input" type="checkbox" name="wa_main_menu_show_builtin" <?= !empty($mm['show_builtin']) ? 'checked' : '' ?>> Ikut tampilkan Layanan Real-Time (UDD, MJ, BMKG, E-Office, Humas)
        </label>
        <button type="submit" class="btn btn-pmi btn-sm"><i class="fa-solid fa-floppy-disk me-1"></i>Simpan Menu Utama</button>
      </div>
    </form>
  </div>
  <div class="col-lg-5">
    <div class="card-enterprise p-3 h-100">
      <h6 class="fw-bold mb-2"><i class="fa-solid fa-eye text-primary me-2"></i>Pratinjau Tampilan di WhatsApp</h6>
      <pre class="p-2 rounded bg-body-tertiary border mb-0" style="white-space:pre-wrap;font-family:inherit;font-size:0.84rem;max-height:260px;overflow:auto;"><?= e($menuPreview ?? '') ?></pre>
    </div>
  </div>
</div>

<!-- Daftar Menu Layanan & Kata Kunci -->
<div class="card-enterprise p-3">
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <h6 class="fw-bold mb-0"><i class="fa-solid fa-table-list text-primary me-2"></i>Daftar Kata Kunci &amp; Jawaban Otomatis (Urut Prioritas Tertinggi)</h6>
    <span class="small text-muted">Prioritas angka lebih besar dicek lebih dulu sebelum AI. Ketik <code>menu</code> / <code>PMI menu</code> di WA untuk melihat semua layanan.</span>
  </div>

  <?php if (empty($responses)): ?>
    <div class="empty-state py-4">
      <i class="fa-solid fa-list-check"></i>
      <h6>Belum ada menu layanan / kata kunci terdaftar</h6>
      <p class="small mb-0">Klik <strong>Tambah Menu Layanan</strong> untuk menambahkan kata kunci dan jawaban otomatis bot WA.</p>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead>
          <tr>
            <th class="text-center">Prioritas</th>
            <th>Nama Layanan &amp; Sumber</th>
            <th>Kata Kunci Pemicu</th>
            <th>Cuplikan Jawaban</th>
            <th>Lingkup</th>
            <th>Status</th>
            <th class="text-end">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($responses as $r): ?>
          <?php
            $kws = array_values(array_filter(array_map('trim', explode(',', (string) ($r['keywords'] ?? '')))));
            $srcLbl = $sourceLabels[$r['source_type'] ?? 'static_text'] ?? $r['source_type'];
          ?>
          <tr class="<?= empty($r['is_active']) ? 'opacity-50' : '' ?>">
            <td class="text-center fw-bold"><span class="badge bg-dark"><?= (int) ($r['priority'] ?? 10) ?></span></td>
            <td>
              <div class="fw-semibold"><?= e($r['title']) ?></div>
              <div><span class="badge bg-<?= ($r['source_type'] ?? 'static_text') === 'static_text' ? 'secondary-subtle text-dark' : 'primary-subtle text-primary' ?>"><?= e($srcLbl) ?></span></div>
            </td>
            <td style="max-width:240px;">
              <div class="d-flex flex-wrap gap-1">
                <?php foreach ($kws as $kw): ?>
                  <span class="badge bg-light text-dark border"><?= e($kw) ?></span>
                <?php endforeach; ?>
              </div>
              <div class="text-muted" style="font-size:0.78rem;">Cocok: <?= e($r['match_type'] ?? 'contains') ?></div>
            </td>
            <td style="max-width:300px;">
              <div class="text-muted" style="white-space:pre-line;max-height:70px;overflow:hidden;"><?= e(mb_strimwidth((string) ($r['response_text'] ?: '(Otomatis dari Database)'), 0, 140, '...')) ?></div>
            </td>
            <td class="text-nowrap">
              <span class="badge bg-info-subtle text-dark text-uppercase"><?= e($r['chat_scope'] === 'both' ? 'Grup & Japri' : ($r['chat_scope'] === 'group' ? 'Hanya Grup' : 'Hanya Japri')) ?></span>
            </td>
            <td>
              <span class="badge bg-<?= !empty($r['is_active']) ? 'success' : 'secondary' ?>"><?= !empty($r['is_active']) ? 'Aktif' : 'Nonaktif' ?></span>
            </td>
            <td class="text-end text-nowrap">
              <form method="POST" action="<?= e(url('/wa-chatbot/responses/' . $r['id'] . '/toggle')) ?>" class="d-inline">
                <?= csrf_field() ?>
                <input type="hidden" name="redirect_to" value="/wa-services">
                <button type="submit" class="btn btn-outline-<?= !empty($r['is_active']) ? 'warning' : 'success' ?> btn-sm py-0 px-2" title="<?= !empty($r['is_active']) ? 'Nonaktifkan' : 'Aktifkan' ?>">
                  <?= !empty($r['is_active']) ? 'Off' : 'On' ?>
                </button>
              </form>
              <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2 btn-edit-srv"
                data-action="<?= e(url('/wa-chatbot/responses/' . $r['id'] . '/update')) ?>"
                data-title="<?= e((string) $r['title']) ?>"
                data-keywords="<?= e((string) $r['keywords']) ?>"
                data-match-type="<?= e((string) ($r['match_type'] ?? 'contains')) ?>"
                data-chat-scope="<?= e((string) ($r['chat_scope'] ?? 'both')) ?>"
                data-source-type="<?= e((string) ($r['source_type'] ?? 'static_text')) ?>"
                data-response-text="<?= e((string) ($r['response_text'] ?? '')) ?>"
                data-priority="<?= (int) ($r['priority'] ?? 10) ?>"
                data-is-active="<?= !empty($r['is_active']) ? '1' : '0' ?>">Edit</button>
              <form method="POST" action="<?= e(url('/wa-chatbot/responses/' . $r['id'] . '/delete')) ?>" class="d-inline" data-confirm-delete="Hapus menu layanan ini?">
                <?= csrf_field() ?>
                <input type="hidden" name="redirect_to" value="/wa-services">
                <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2"><i class="fa-solid fa-trash"></i></button>
              </form>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<!-- Modal Tambah Menu Layanan -->
<div class="modal fade" id="addServiceModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <form method="POST" action="<?= e(url('/wa-chatbot/responses')) ?>" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="redirect_to" value="/wa-services">
      <div class="modal-header"><h6 class="modal-title fw-bold">Tambah Menu Layanan &amp; Kata Kunci WA</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="row g-2 mb-2">
          <div class="col-md-8"><label class="form-label small fw-semibold">Nama Menu / Judul Layanan *</label><input type="text" name="title" class="form-control form-control-sm" placeholder="cth: Informasi Alamat &amp; Jam Layanan PMI Jateng" required></div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Prioritas (Angka lebih besar dicek dulu)</label><input type="number" name="priority" class="form-control form-control-sm" value="20" min="1" max="999"></div>
        </div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Kata Kunci Pemicu * (pisahkan dengan koma)</label>
          <input type="text" name="keywords" class="form-control form-control-sm" placeholder="cth: alamat kantor, lokasi pmi, jam buka, kontak humas" required>
        </div>
        <div class="row g-2 mb-2">
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Cara Pencocokan</label>
            <select name="match_type" class="form-select form-select-sm">
              <option value="contains">Mengandung Kata Kunci (Disarankan)</option>
              <option value="exact">Sama Persis (Exact)</option>
              <option value="starts_with">Diawali Kata Kunci</option>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Berlaku Di</label>
            <select name="chat_scope" class="form-select form-select-sm">
              <option value="both">Grup WA &amp; Japri</option>
              <option value="group">Hanya Grup WA</option>
              <option value="private">Hanya Japri (Personal)</option>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Sumber Jawaban</label>
            <select name="source_type" class="form-select form-select-sm">
              <?php foreach ($sourceLabels as $sk => $sl): ?>
                <option value="<?= e($sk) ?>"><?= e($sl) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Isi Jawaban WhatsApp (atau Header opsional jika Sumber = Live DB)</label>
          <textarea name="response_text" rows="6" class="form-control form-control-sm" placeholder="Tulis jawaban lengkap di sini... Mendukung format *tebal*, _miring_, dan baris baru."></textarea>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-pmi">Simpan Menu Layanan</button></div>
    </form>
  </div>
</div>

<!-- Reusable Edit Modal (di luar tabel) -->
<div class="modal fade" id="editServiceModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <form method="POST" id="editServiceForm" action="" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="redirect_to" value="/wa-services">
      <div class="modal-header"><h6 class="modal-title fw-bold">Edit Menu Layanan &amp; Kata Kunci</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="row g-2 mb-2">
          <div class="col-md-8"><label class="form-label small fw-semibold">Nama Menu / Judul Layanan *</label><input type="text" name="title" id="editSrvTitle" class="form-control form-control-sm" required></div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Prioritas</label><input type="number" name="priority" id="editSrvPriority" class="form-control form-control-sm" min="1" max="999"></div>
        </div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Kata Kunci Pemicu * (pisahkan koma)</label>
          <input type="text" name="keywords" id="editSrvKeywords" class="form-control form-control-sm" required>
        </div>
        <div class="row g-2 mb-2">
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Cara Pencocokan</label>
            <select name="match_type" id="editSrvMatchType" class="form-select form-select-sm">
              <option value="contains">Mengandung Kata Kunci</option>
              <option value="exact">Sama Persis (Exact)</option>
              <option value="starts_with">Diawali Kata Kunci</option>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Berlaku Di</label>
            <select name="chat_scope" id="editSrvScope" class="form-select form-select-sm">
              <option value="both">Grup WA &amp; Japri</option>
              <option value="group">Hanya Grup WA</option>
              <option value="private">Hanya Japri (Personal)</option>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Sumber Jawaban</label>
            <select name="source_type" id="editSrvSource" class="form-select form-select-sm">
              <?php foreach ($sourceLabels as $sk => $sl): ?>
                <option value="<?= e($sk) ?>"><?= e($sl) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Isi Jawaban WhatsApp</label>
          <textarea name="response_text" id="editSrvText" rows="6" class="form-control form-control-sm"></textarea>
        </div>
        <label class="form-check small mt-2">
          <input class="form-check-input" type="checkbox" name="is_active" id="editSrvActive"> Aktifkan Menu Layanan ini
        </label>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-pmi">Simpan Perubahan</button></div>
    </form>
  </div>
</div>

<!-- Modal Pratinjau Balasan Menu WA -->
<div class="modal fade" id="previewMenuModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header"><h6 class="modal-title fw-bold"><i class="fa-brands fa-whatsapp text-success me-2"></i>Pratinjau Balasan Otomatis saat Ketik "menu" / "PMI menu"</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <pre class="p-3 rounded bg-body-tertiary border mb-0" style="white-space:pre-wrap;font-family:inherit;font-size:0.9rem;"><?= e($menuPreview ?? '') ?></pre>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Tutup</button></div>
    </div>
  </div>
</div>

<script>
document.querySelectorAll('.btn-edit-srv').forEach(btn => {
  btn.addEventListener('click', function () {
    const d = this.dataset;
    document.getElementById('editServiceForm').action = d.action || '';
    document.getElementById('editSrvTitle').value = d.title || '';
    document.getElementById('editSrvKeywords').value = d.keywords || '';
    document.getElementById('editSrvMatchType').value = d.matchType || 'contains';
    document.getElementById('editSrvScope').value = d.chatScope || 'both';
    document.getElementById('editSrvSource').value = d.sourceType || 'static_text';
    document.getElementById('editSrvText').value = d.responseText || '';
    document.getElementById('editSrvPriority').value = d.priority || '10';
    document.getElementById('editSrvActive').checked = d.isActive === '1';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('editServiceModal')).show();
  });
});
</script>
