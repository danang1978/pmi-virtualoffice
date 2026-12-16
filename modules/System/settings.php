<?php
$allModuleDefs = [
    'virtual_office' => 'Virtual Office 2.5D (Live Map)',
    'ai_office' => 'AI Staff Office, Chat & Orchestrator',
    'newsroom' => 'Newsroom / Pusat Berita & Artikel',
    'social_media' => 'Social Media Center',
    'creative_studio' => 'Creative Studio',
    'media_library' => 'Media Library (Foto & Video)',
    'media_monitoring' => 'Media Monitoring (RSS & Sentimen)',
    'information_center' => 'Information Center (Data Operasional)',
    'wa_chatbot' => 'WhatsApp AI Chatbot',
    'tasks' => 'Task Management (Kanban & List)',
    'meetings' => 'Agenda & Meeting Management',
    'administration' => 'Administration (Persuratan & Arsip)',
    'knowledge_base' => 'Knowledge Base (RAG Internal)',
    'reports' => 'Analytics & Reports',
];
?>
<div class="d-flex justify-content-between align-items-center mb-4">
  <div>
    <h4 class="fw-bold mb-1">Pengaturan Virtual Office Dinamis, Unit Kerja &amp; Backup</h4>
    <p class="text-muted small mb-0">Ubah identitas kantor, warna tema, modul aktif, nama ruangan 2.5D, unit/divisi, integrasi, dan backup database</p>
  </div>
</div>

<div class="row g-4">
  <div class="col-lg-7">
    <form method="POST" action="<?= e(url('/system/settings')) ?>" enctype="multipart/form-data" class="card-enterprise p-4 mb-4">
      <?= csrf_field() ?>
      <input type="hidden" name="modules_form_present" value="1">

      <h6 class="fw-bold mb-3"><i class="fa-solid fa-palette text-danger me-2"></i>Identitas Kantor &amp; Warna Tema Dinamis</h6>
      <div class="row g-2 mb-2">
        <div class="col-md-6">
          <label class="form-label small fw-semibold">Nama Aplikasi / Virtual Office</label>
          <input type="text" name="app_name" class="form-control form-control-sm" value="<?= e($settings['app_name'] ?? 'PMI VIRTUAL AI OFFICE') ?>">
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold">Nama Unit / Divisi Utama</label>
          <input type="text" name="unit_name" class="form-control form-control-sm" value="<?= e($settings['unit_name'] ?? 'Bagian Humas & Infokom') ?>" placeholder="cth: Bagian Markas / Keuangan / Pelayanan / Humas">
        </div>
      </div>
      <div class="mb-2">
        <label class="form-label small fw-semibold">Nama Organisasi / Instansi</label>
        <input type="text" name="organization_name" class="form-control form-control-sm" value="<?= e($settings['organization_name'] ?? 'Palang Merah Indonesia Provinsi Jawa Tengah') ?>">
      </div>
      <div class="mb-2">
        <label class="form-label small fw-semibold">Subjudul</label>
        <input type="text" name="app_subtitle" class="form-control form-control-sm" value="<?= e($settings['app_subtitle'] ?? '') ?>">
      </div>
      <div class="row g-2 mb-3">
        <div class="col-md-4">
          <label class="form-label small fw-semibold">Warna Utama</label>
          <input type="color" name="primary_color" class="form-control form-control-color form-control-sm w-100" value="<?= e($settings['primary_color'] ?? '#D71920') ?>">
        </div>
        <div class="col-md-4">
          <label class="form-label small fw-semibold">Warna Aksen AI</label>
          <input type="color" name="accent_ai_color" class="form-control form-control-color form-control-sm w-100" value="<?= e($settings['accent_ai_color'] ?? '#2563EB') ?>">
        </div>
        <div class="col-md-4">
          <label class="form-label small fw-semibold">Upload Logo Resmi</label>
          <input type="file" name="official_logo" class="form-control form-control-sm" accept="image/png,image/jpeg,image/webp">
        </div>
      </div>
      <?php if (!empty($settings['official_logo_path'])): ?>
        <div class="mb-3"><img src="<?= e(url($settings['official_logo_path'])) ?>" alt="Logo Resmi" style="max-height:52px;" class="border rounded p-1 bg-white"></div>
      <?php endif; ?>

      <hr class="my-3">
      <h6 class="fw-bold mb-2"><i class="fa-solid fa-cubes text-primary me-2"></i>Aktivasi Modul Dinamis (Sesuai Kebutuhan Kantor)</h6>
      <p class="small text-muted mb-2">Nonaktifkan modul yang tidak dibutuhkan oleh kantor/divisi Anda agar sidebar lebih fokus dan ringkas.</p>
      <div class="row g-1 mb-3">
        <?php foreach ($allModuleDefs as $mKey => $mLabel): ?>
          <div class="col-md-6">
            <label class="form-check small">
              <input class="form-check-input" type="checkbox" name="enabled_modules[]" value="<?= e($mKey) ?>" <?= in_array($mKey, $enabledModulesList, true) ? 'checked' : '' ?>>
              <span class="form-check-label"><?= e($mLabel) ?></span>
            </label>
          </div>
        <?php endforeach; ?>
      </div>

      <hr class="my-3">
      <h6 class="fw-bold mb-2"><i class="fa-solid fa-building-user text-danger me-2"></i>Label Ruangan Virtual Office 2.5D</h6>
      <div class="row g-2 mb-3">
        <div class="col-md-3"><label class="form-label small fw-semibold">Ruang Pimpinan</label><input type="text" name="vo_room_exec" class="form-control form-control-sm" value="<?= e($settings['vo_room_exec'] ?? 'RUANG PIMPINAN') ?>"></div>
        <div class="col-md-3"><label class="form-label small fw-semibold">Ruang Rapat</label><input type="text" name="vo_room_meeting" class="form-control form-control-sm" value="<?= e($settings['vo_room_meeting'] ?? 'RUANG RAPAT') ?>"></div>
        <div class="col-md-3"><label class="form-label small fw-semibold">Area Kerja AI</label><input type="text" name="vo_room_work" class="form-control form-control-sm" value="<?= e($settings['vo_room_work'] ?? 'AREA AI STAFF') ?>"></div>
        <div class="col-md-3"><label class="form-label small fw-semibold">Area Lounge</label><input type="text" name="vo_room_lounge" class="form-control form-control-sm" value="<?= e($settings['vo_room_lounge'] ?? 'LOUNGE') ?>"></div>
      </div>

      <hr class="my-3">
      <h6 class="fw-bold mb-3"><i class="fa-solid fa-plug text-primary me-2"></i>Integrasi Website, n8n &amp; Telegram Bot</h6>
      <div class="row g-2 mb-2">
        <div class="col-md-6"><label class="form-label small fw-semibold">URL API Website (Opsional)</label><input type="url" name="pmi_website_api_url" class="form-control form-control-sm" value="<?= e($settings['pmi_website_api_url'] ?? '') ?>"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">API Token Website (Terenkripsi)</label><input type="password" name="pmi_website_api_token" class="form-control form-control-sm" value="<?= e($settings['pmi_website_api_token'] ?? '') ?>"></div>
      </div>
      <div class="row g-2 mb-3">
        <div class="col-md-6"><label class="form-label small fw-semibold">Telegram Bot Token (Terenkripsi)</label><input type="password" name="telegram_bot_token" class="form-control form-control-sm" value="<?= e($settings['telegram_bot_token'] ?? '') ?>"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Telegram Default Chat ID</label><input type="text" name="telegram_default_chat_id" class="form-control form-control-sm" value="<?= e($settings['telegram_default_chat_id'] ?? '') ?>"></div>
      </div>

      <div class="d-flex gap-2">
        <button type="submit" class="btn btn-pmi"><i class="fa-solid fa-floppy-disk me-1"></i>Simpan Semua Pengaturan</button>
        <button type="button" class="btn btn-outline-primary" id="btnTestTelegram"><i class="fa-brands fa-telegram me-1"></i>Uji Koneksi Telegram</button>
      </div>
    </form>
  </div>

  <div class="col-lg-5 d-flex flex-column gap-4">
    <!-- Multi-Unit / Departments Management -->
    <div class="card-enterprise p-4">
      <h6 class="fw-bold mb-2"><i class="fa-solid fa-sitemap text-danger me-2"></i>Manajemen Unit Kerja / Divisi (Multi-Office)</h6>
      <p class="small text-muted mb-3">Tambahkan unit/bagian lain (mis. Markas, Keuangan, SDM, Pelayanan, UDD, dll.) agar satu aplikasi dapat melayani banyak divisi sekaligus.</p>
      <form method="POST" action="<?= e(url('/system/departments')) ?>" class="row g-2 mb-3">
        <?= csrf_field() ?>
        <div class="col-4"><input type="text" name="code" class="form-control form-control-sm" placeholder="Kode (cth: SDM)" required></div>
        <div class="col-8"><input type="text" name="name" class="form-control form-control-sm" placeholder="Nama Unit / Bagian *" required></div>
        <div class="col-9"><input type="text" name="description" class="form-control form-control-sm" placeholder="Keterangan singkat (opsional)"></div>
        <div class="col-3"><button type="submit" class="btn btn-pmi btn-sm w-100">Simpan</button></div>
      </form>
      <div class="list-group list-group-flush">
        <?php foreach ($departments as $d): ?>
          <div class="list-group-item px-0 bg-transparent d-flex justify-content-between align-items-center small">
            <div>
              <strong><?= e($d['name']) ?></strong> <span class="badge bg-light text-dark border"><?= e($d['code']) ?></span>
              <div class="text-muted" style="font-size:0.74rem;"><?= (int) $d['member_count'] ?> anggota</div>
            </div>
            <?php if ((int) $d['id'] !== 1): ?>
              <form method="POST" action="<?= e(url('/system/departments/' . $d['id'] . '/delete')) ?>" data-confirm-delete="Hapus unit kerja ini?">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2"><i class="fa-solid fa-trash"></i></button>
              </form>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Database Backup -->
    <div class="card-enterprise p-4">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0"><i class="fa-solid fa-database text-danger me-2"></i>Backup Database</h6>
        <form method="POST" action="<?= e(url('/system/backup/create')) ?>">
          <?= csrf_field() ?>
          <button type="submit" class="btn btn-pmi btn-sm"><i class="fa-solid fa-download me-1"></i>Buat Backup SQL</button>
        </form>
      </div>
      <?php if (empty($backups)): ?>
        <div class="empty-state py-3"><i class="fa-solid fa-box-archive"></i><div class="small">Belum ada file backup database.</div></div>
      <?php else: ?>
        <div class="list-group list-group-flush">
          <?php foreach ($backups as $b): ?>
            <div class="list-group-item px-0 bg-transparent d-flex justify-content-between align-items-center">
              <div>
                <div class="small fw-semibold"><?= e($b['filename']) ?></div>
                <div class="text-muted" style="font-size:0.74rem;"><?= round($b['size'] / 1024, 1) ?> KB &bull; <?= e($b['created_at']) ?></div>
              </div>
              <a href="<?= e(url('/system/backup/download/' . $b['filename'])) ?>" class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-download"></i></a>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<script>
document.getElementById('btnTestTelegram')?.addEventListener('click', async function() {
  this.disabled = true;
  const res = await PMI.api('/api/system/test-telegram', { method: 'POST' });
  PMI.toast(res.success ? 'success' : 'error', res.message || 'Selesai');
  this.disabled = false;
});
</script>
