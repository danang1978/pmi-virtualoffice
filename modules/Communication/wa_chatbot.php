<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <div>
    <h4 class="fw-bold mb-1"><i class="fa-brands fa-whatsapp text-success me-2"></i>WhatsApp AI Chatbot — Pengaturan Grup &amp; Personal</h4>
    <p class="text-muted small mb-0">Kelola aturan chatbot WhatsApp (Grup vs Personal), whitelist/blacklist, System Prompt, RAG Knowledge Base, dan log percakapan dari satu dashboard</p>
  </div>
  <div class="d-flex align-items-center gap-2">
    <button type="button" class="btn btn-outline-success btn-sm" id="btnSyncGroupsChat"><i class="fa-solid fa-rotate me-1"></i>Sync Grup WA Bot (<?= count($waGroups ?? []) ?>)</button>
    <span class="badge bg-<?= !empty($settings['is_enabled']) ? 'success' : 'secondary' ?> fs-6 px-3 py-2">
      <?= !empty($settings['is_enabled']) ? 'Chatbot AKTIF' : 'Chatbot NONAKTIF' ?>
    </span>
  </div>
</div>

<!-- Stats Row -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3"><div class="card-enterprise p-3"><div class="kpi-label">Total Pesan WA</div><div class="kpi-value"><?= (int) $stats['total'] ?></div></div></div>
  <div class="col-6 col-md-3"><div class="card-enterprise p-3"><div class="kpi-label">Terbalas AI</div><div class="kpi-value text-success"><?= (int) $stats['replied'] ?></div></div></div>
  <div class="col-6 col-md-3"><div class="card-enterprise p-3"><div class="kpi-label">Pesan Grup</div><div class="kpi-value text-primary"><?= (int) $stats['group_count'] ?></div></div></div>
  <div class="col-6 col-md-3"><div class="card-enterprise p-3"><div class="kpi-label">Pesan Personal</div><div class="kpi-value text-danger"><?= (int) $stats['private_count'] ?></div></div></div>
</div>

<ul class="nav nav-tabs mb-3" role="tablist">
  <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabWaConfig" type="button"><i class="fa-solid fa-sliders me-1"></i>Pengaturan Grup &amp; Personal</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabWaResponses" type="button"><i class="fa-solid fa-table-list me-1"></i>Tabel Jawaban &amp; Data DB (<?= count($responses ?? []) ?>)</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabWaRules" type="button"><i class="fa-solid fa-filter me-1"></i>Whitelist / Blacklist (<?= count($rules) ?>)</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabWaLogs" type="button"><i class="fa-solid fa-comments me-1"></i>Log Percakapan (<?= count($messages) ?>)</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabWaMorning" type="button"><i class="fa-solid fa-clock text-warning me-1"></i>Ucapan &amp; Agenda Otomatis</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabWaConnect" type="button"><i class="fa-solid fa-plug me-1"></i>Koneksi n8n &amp; WAGW</button></li>
</ul>

<div class="tab-content">
  <!-- TAB 1: SETTINGS -->
  <div class="tab-pane fade show active" id="tabWaConfig">
    <form method="POST" action="<?= e(url('/wa-chatbot/settings')) ?>" class="card-enterprise p-4">
      <?= csrf_field() ?>
      <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 pb-3 border-bottom gap-2">
        <div class="d-flex flex-wrap align-items-center gap-3">
          <div class="form-check form-switch fs-6 mb-0">
            <input class="form-check-input" type="checkbox" name="is_enabled" id="waEnabled" <?= !empty($settings['is_enabled']) ? 'checked' : '' ?>>
            <label class="form-check-label fw-bold" for="waEnabled">Aktifkan Chatbot</label>
          </div>
          <div class="d-flex align-items-center gap-2">
            <label class="small fw-semibold text-muted mb-0">Mode Jawaban:</label>
            <select name="reply_engine_mode" class="form-select form-select-sm" style="width:255px;">
              <option value="table_then_ai" <?= ($settings['reply_engine_mode'] ?? 'table_then_ai') === 'table_then_ai' ? 'selected' : '' ?>>Tabel Database dulu → Fallback AI (Disarankan)</option>
              <option value="table_only" <?= ($settings['reply_engine_mode'] ?? '') === 'table_only' ? 'selected' : '' ?>>Hanya dari Tabel Database (0 Token AI)</option>
              <option value="ai_only" <?= ($settings['reply_engine_mode'] ?? '') === 'ai_only' ? 'selected' : '' ?>>Langsung Dijawab AI + RAG</option>
            </select>
          </div>
        </div>
        <button type="submit" class="btn btn-pmi"><i class="fa-solid fa-floppy-disk me-1"></i>Simpan Pengaturan</button>
      </div>

      <div class="row g-4">
        <!-- Personal Chat Settings -->
        <div class="col-lg-6">
          <div class="border rounded p-3 h-100 bg-body-tertiary">
            <h6 class="fw-bold text-danger mb-3"><i class="fa-solid fa-user me-2"></i>Pengaturan Chat Personal (Japri / DM)</h6>
            <div class="form-check form-switch mb-3">
              <input class="form-check-input" type="checkbox" name="allow_private_chat" id="allowPriv" <?= !empty($settings['allow_private_chat']) ? 'checked' : '' ?>>
              <label class="form-check-label fw-semibold small" for="allowPriv">Izinkan Bot Membalas Pesan Personal (Pribadi)</label>
            </div>
            <div class="mb-3">
              <label class="form-label small fw-semibold">Mode Filter Chat Personal</label>
              <select name="private_mode" class="form-select form-select-sm">
                <option value="all" <?= ($settings['private_mode'] ?? '') === 'all' ? 'selected' : '' ?>>Semua Nomor (kecuali yang di-Blacklist)</option>
                <option value="whitelist_only" <?= ($settings['private_mode'] ?? '') === 'whitelist_only' ? 'selected' : '' ?>>Hanya Nomor di Whitelist</option>
                <option value="blacklist" <?= ($settings['private_mode'] ?? '') === 'blacklist' ? 'selected' : '' ?>>Blokir Nomor di Blacklist</option>
              </select>
            </div>
            <div class="mb-0">
              <label class="form-label small fw-semibold">System Prompt Khusus Chat Personal</label>
              <textarea name="private_system_prompt" rows="4" class="form-control form-control-sm"><?= e($settings['private_system_prompt'] ?? '') ?></textarea>
            </div>
          </div>
        </div>

        <!-- Group Chat Settings -->
        <div class="col-lg-6">
          <div class="border rounded p-3 h-100 bg-body-tertiary">
            <h6 class="fw-bold text-primary mb-3"><i class="fa-solid fa-users me-2"></i>Pengaturan Chat Grup WhatsApp</h6>
            <div class="form-check form-switch mb-2">
              <input class="form-check-input" type="checkbox" name="allow_group_chat" id="allowGrp" <?= !empty($settings['allow_group_chat']) ? 'checked' : '' ?>>
              <label class="form-check-label fw-semibold small" for="allowGrp">Izinkan Bot Membalas di Grup WhatsApp</label>
            </div>
            <div class="row g-2 mb-2">
              <div class="col-md-6">
                <label class="form-label small fw-semibold">Mode Filter Grup</label>
                <select name="group_mode" class="form-select form-select-sm">
                  <option value="all_groups" <?= ($settings['group_mode'] ?? '') === 'all_groups' ? 'selected' : '' ?>>Semua Grup (kecuali Blacklist)</option>
                  <option value="whitelist_only" <?= ($settings['group_mode'] ?? '') === 'whitelist_only' ? 'selected' : '' ?>>Hanya Grup di Whitelist</option>
                  <option value="blacklist" <?= ($settings['group_mode'] ?? '') === 'blacklist' ? 'selected' : '' ?>>Blokir Grup di Blacklist</option>
                </select>
              </div>
              <div class="col-md-6">
                <label class="form-label small fw-semibold">Pemicu Balasan di Grup</label>
                <select name="group_trigger_mode" class="form-select form-select-sm">
                  <option value="keyword_or_mention" <?= ($settings['group_trigger_mode'] ?? '') === 'keyword_or_mention' ? 'selected' : '' ?>>Kata Kunci ATAU Mention @Bot</option>
                  <option value="keyword_only" <?= ($settings['group_trigger_mode'] ?? '') === 'keyword_only' ? 'selected' : '' ?>>Hanya Kata Kunci Awalan</option>
                  <option value="mention_only" <?= ($settings['group_trigger_mode'] ?? '') === 'mention_only' ? 'selected' : '' ?>>Hanya Mention @Bot</option>
                  <option value="always" <?= ($settings['group_trigger_mode'] ?? '') === 'always' ? 'selected' : '' ?>>Selalu Balas Semua Pesan Grup</option>
                </select>
              </div>
            </div>
            <div class="row g-2 mb-2">
              <div class="col-md-7">
                <label class="form-label small fw-semibold">Kata Kunci Awalan Grup (pisahkan koma)</label>
                <input type="text" name="group_trigger_keywords" class="form-control form-control-sm" value="<?= e($settings['group_trigger_keywords'] ?? 'PMI') ?>">
              </div>
              <div class="col-md-5">
                <label class="form-label small fw-semibold">Bot Mention ID (JID angka)</label>
                <input type="text" name="bot_mention_id" class="form-control form-control-sm" value="<?= e($settings['bot_mention_id'] ?? '') ?>" placeholder="cth: 245191965446360">
              </div>
            </div>
            <div class="form-check form-switch mb-2">
              <input class="form-check-input" type="checkbox" name="group_reply_to_bot" id="replyBot" <?= !empty($settings['group_reply_to_bot']) ? 'checked' : '' ?>>
              <label class="form-check-label small" for="replyBot">Balas otomatis jika anggota me-reply (quote) pesan milik bot</label>
            </div>
            <div class="mb-0">
              <label class="form-label small fw-semibold">System Prompt Khusus Grup</label>
              <textarea name="group_system_prompt" rows="3" class="form-control form-control-sm"><?= e($settings['group_system_prompt'] ?? '') ?></textarea>
            </div>
          </div>
        </div>

        <!-- AI & Knowledge Base Controls -->
        <div class="col-lg-6">
          <div class="border rounded p-3 h-100">
            <h6 class="fw-bold mb-3"><i class="fa-solid fa-microchip text-primary me-2"></i>Otak AI &amp; Sumber Pengetahuan</h6>
            <div class="row g-2 mb-2">
              <div class="col-md-8">
                <label class="form-label small fw-semibold">AI Staff / Model Gateway</label>
                <select name="ai_agent_id" class="form-select form-select-sm">
                  <option value="0">Gunakan Default AI Gateway (Gemini/OpenAI/Hermes)</option>
                  <?php foreach ($agents as $ag): ?>
                    <option value="<?= (int) $ag['id'] ?>" <?= (int) ($settings['ai_agent_id'] ?? 0) === (int) $ag['id'] ? 'selected' : '' ?>><?= e($ag['name']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="col-md-4">
                <label class="form-label small fw-semibold">Max Tokens</label>
                <input type="number" name="max_tokens" class="form-control form-control-sm" value="<?= (int) ($settings['max_tokens'] ?? 350) ?>" min="100" max="2048">
              </div>
            </div>
            <div class="form-check form-switch mb-2">
              <input class="form-check-input" type="checkbox" name="use_rag" id="waRag" <?= !empty($settings['use_rag']) ? 'checked' : '' ?>>
              <label class="form-check-label small fw-semibold" for="waRag">Gunakan Knowledge Base (RAG) PMI sebagai sumber jawaban</label>
            </div>
            <div class="form-check form-switch mb-3">
              <input class="form-check-input" type="checkbox" name="use_verified_info" id="waInfo" <?= !empty($settings['use_verified_info']) ? 'checked' : '' ?>>
              <label class="form-check-label small fw-semibold" for="waInfo">Sertakan data Information Center (Posko/Logistik) terverifikasi terbaru</label>
            </div>
            <div class="border-top pt-2">
              <label class="form-label small fw-semibold text-danger mb-1"><i class="fa-solid fa-shield-halved me-1"></i>Nomor WA Admin (Izin Hapus/Koreksi/Share ke Grup)</label>
              <input type="text" name="admin_wa_phones" class="form-control form-control-sm mb-1" value="<?= e($adminWaPhones ?? '') ?>" placeholder="cth: 62818296667, 6281234567890">
              <div class="form-text mb-2" style="font-size:0.74rem;">
                Pisahkan dengan koma. Hanya nomor ini (dan nomor HP akun Administrator/Kepala Bagian) yang boleh menjalankan perintah WA:
                <code>hapus data</code>, <code>koreksi:</code>, <code>ubah jabatan/bidang</code>, <code>sinkronkan data</code>, <code>share ke grup</code>.
              </div>
              <label class="form-label small fw-semibold text-primary mb-1"><i class="fa-solid fa-user-lock me-1"></i>Nomor WA Akses Internal Tambahan (Opsional)</label>
              <input type="text" name="internal_wa_phones" class="form-control form-control-sm" value="<?= e($internalWaPhones ?? '') ?>" placeholder="cth: 62811xxx, 62812xxx">
              <div class="form-text" style="font-size:0.74rem;">Data internal (Presensi, Dinas Luar, Kendaraan, Surat, Pengadaan/Kasbon, Pegawai) otomatis hanya dijawab untuk <strong>Grup WA</strong>, <strong>nomor di Data Pegawai/Pengurus</strong>, <strong>Admin WA</strong>, dan nomor tambahan di atas. Masyarakat umum hanya melihat layanan publik.</div>
            </div>
          </div>
        </div>

        <!-- WAGW Connection Credentials -->
        <div class="col-lg-6">
          <div class="border rounded p-3 h-100">
            <h6 class="fw-bold mb-3"><i class="fa-solid fa-key text-danger me-2"></i>Kredensial WA Gateway (Terenkripsi AES-256)</h6>
            <div class="row g-2 mb-2">
              <div class="col-md-7"><label class="form-label small fw-semibold">WAGW Base URL</label><input type="url" name="wagw_base_url" class="form-control form-control-sm" value="<?= e($settings['wagw_base_url'] ?? 'https://wagw.pmi-jateng.or.id') ?>"></div>
              <div class="col-md-5"><label class="form-label small fw-semibold">Device Key</label><input type="text" name="wagw_device_key" class="form-control form-control-sm" value="<?= e($settings['wagw_device_key'] ?? '') ?>" placeholder="device_6441f59f"></div>
            </div>
            <div class="row g-2">
              <div class="col-md-6">
                <label class="form-label small fw-semibold">WAGW Bearer Token <?= $hasToken ? '<span class="badge bg-success-subtle text-success">Tersimpan</span>' : '' ?></label>
                <input type="password" name="wagw_token" class="form-control form-control-sm" placeholder="Kosongkan jika tidak mengubah">
              </div>
              <div class="col-md-6">
                <label class="form-label small fw-semibold">WAGW HMAC Secret <?= $hasHmac ? '<span class="badge bg-success-subtle text-success">Tersimpan</span>' : '' ?></label>
                <input type="password" name="wagw_hmac_secret" class="form-control form-control-sm" placeholder="Kosongkan jika tidak mengubah">
              </div>
            </div>
            <div class="mt-3 text-end">
              <button type="submit" class="btn btn-pmi btn-sm"><i class="fa-solid fa-floppy-disk me-1"></i>Simpan Pengaturan &amp; Kredensial WAGW</button>
            </div>
          </div>
        </div>
      </div>
    </form>
  </div>

  <!-- TAB 2: DATABASE TABLE RESPONSES (LAYER 1) -->
  <div class="tab-pane fade" id="tabWaResponses">
    <div class="row g-3">
      <div class="col-lg-5">
        <form method="POST" action="<?= e(url('/wa-chatbot/responses')) ?>" class="card-enterprise p-4">
          <?= csrf_field() ?>
          <h6 class="fw-bold mb-2"><i class="fa-solid fa-database text-primary me-2"></i>Tambah Jawaban dari Tabel Database</h6>
          <p class="small text-muted mb-3">Jika pesan cocok dengan kata kunci di sini, bot langsung menjawab instan dari database (0 token AI, 100% akurat). Jika tidak cocok, otomatis dilanjutkan ke AI.</p>
          <div class="mb-2"><label class="form-label small fw-semibold">Judul Aturan *</label><input type="text" name="title" class="form-control form-control-sm" placeholder="cth: Nomor Darurat Ambulans / Agenda Terbaru" required></div>
          <div class="mb-2"><label class="form-label small fw-semibold">Kata Kunci Pemicu (pisahkan koma) *</label><input type="text" name="keywords" class="form-control form-control-sm" placeholder="cth: ambulans, nomor darurat, call center" required></div>
          <div class="row g-2 mb-2">
            <div class="col-md-4"><label class="form-label small fw-semibold">Berlaku Di</label>
              <select name="chat_scope" class="form-select form-select-sm"><option value="both">Grup &amp; Personal</option><option value="group">Hanya Grup</option><option value="private">Hanya Personal</option></select>
            </div>
            <div class="col-md-5"><label class="form-label small fw-semibold">Pencocokan</label>
              <select name="match_type" class="form-select form-select-sm"><option value="contains">Mengandung Kata</option><option value="exact">Sama Persis</option><option value="starts_with">Diawali Kata</option></select>
            </div>
            <div class="col-md-3"><label class="form-label small fw-semibold">Prioritas</label><input type="number" name="priority" class="form-control form-control-sm" value="10" min="1"></div>
          </div>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Sumber Data Jawaban *</label>
            <select name="source_type" class="form-select form-select-sm">
              <option value="static_text">Teks Jawaban Statis (FAQ / Nomor / Alamat)</option>
              <option value="db_employees">Otomatis dari Tabel Data Pegawai &amp; Ulang Tahun (employees)</option>
              <option value="db_agendas">Otomatis dari Tabel Agenda Mendatang (agendas)</option>
              <option value="db_news">Otomatis dari Tabel Berita Terbit (news)</option>
              <option value="db_info_verified">Otomatis dari Tabel Info Posko/Logistik Terverifikasi (info_reports)</option>
              <option value="db_tasks">Otomatis dari Tabel Tugas Aktif (tasks)</option>
            </select>
          </div>
          <div class="mb-3"><label class="form-label small fw-semibold">Isi Teks Jawaban / Judul Pembuka</label><textarea name="response_text" rows="4" class="form-control form-control-sm" placeholder="Wajib diisi untuk Teks Statis; opsional sebagai kalimat pembuka untuk sumber tabel dinamis..."></textarea></div>
          <button type="submit" class="btn btn-pmi btn-sm w-100">Simpan ke Tabel Jawaban Bot</button>
        </form>
      </div>
      <div class="col-lg-7">
        <div class="card-enterprise p-3">
          <h6 class="fw-bold mb-3">Daftar Jawaban Berbasis Tabel (<?= count($responses ?? []) ?>)</h6>
          <?php if (empty($responses)): ?>
            <div class="empty-state py-4"><i class="fa-solid fa-table-list"></i><div class="small">Belum ada aturan jawaban tabel. Tambahkan FAQ tetap atau hubungkan langsung ke tabel Agenda/Berita/Info Terverifikasi.</div></div>
          <?php else: ?>
            <div class="table-responsive">
              <table class="table table-sm table-hover align-middle mb-0">
                <thead><tr><th>Judul &amp; Kata Kunci</th><th>Sumber</th><th>Ruang</th><th>Hits</th><th class="text-end">Hapus</th></tr></thead>
                <tbody>
                  <?php foreach ($responses as $resp): ?>
                  <tr>
                    <td>
                      <div class="fw-semibold small"><?= e($resp['title']) ?></div>
                      <div class="text-muted" style="font-size:0.74rem;"><code><?= e($resp['keywords']) ?></code> (<?= e($resp['match_type']) ?>)</div>
                    </td>
                    <td><span class="badge bg-primary-subtle text-primary"><?= e($resp['source_type']) ?></span></td>
                    <td class="small text-uppercase"><?= e($resp['chat_scope']) ?></td>
                    <td class="small fw-semibold"><?= (int) $resp['hit_count'] ?>x</td>
                    <td class="text-end text-nowrap">
                      <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2 me-1" data-bs-toggle="modal" data-bs-target="#editRespModal<?= (int) $resp['id'] ?>">Edit</button>
                      <form method="POST" action="<?= e(url('/wa-chatbot/responses/' . $resp['id'] . '/delete')) ?>" class="d-inline" data-confirm-delete="Hapus aturan jawaban tabel ini?">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2"><i class="fa-solid fa-trash"></i></button>
                      </form>
                    </td>
                  </tr>
                  <div class="modal fade" id="editRespModal<?= (int) $resp['id'] ?>" tabindex="-1">
                    <div class="modal-dialog">
                      <form method="POST" action="<?= e(url('/wa-chatbot/responses/' . $resp['id'] . '/update')) ?>" class="modal-content">
                        <?= csrf_field() ?>
                        <div class="modal-header"><h6 class="modal-title fw-bold">Edit Jawaban Tabel</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                        <div class="modal-body">
                          <div class="mb-2"><label class="form-label small fw-semibold">Judul *</label><input type="text" name="title" class="form-control form-control-sm" value="<?= e($resp['title']) ?>" required></div>
                          <div class="mb-2"><label class="form-label small fw-semibold">Kata Kunci *</label><input type="text" name="keywords" class="form-control form-control-sm" value="<?= e($resp['keywords']) ?>" required></div>
                          <div class="row g-2 mb-2">
                            <div class="col-4"><label class="form-label small fw-semibold">Ruang</label><select name="chat_scope" class="form-select form-select-sm"><option value="both" <?= $resp['chat_scope']==='both'?'selected':'' ?>>Grup &amp; Personal</option><option value="group" <?= $resp['chat_scope']==='group'?'selected':'' ?>>Grup</option><option value="private" <?= $resp['chat_scope']==='private'?'selected':'' ?>>Personal</option></select></div>
                            <div class="col-5"><label class="form-label small fw-semibold">Pencocokan</label><select name="match_type" class="form-select form-select-sm"><option value="contains" <?= $resp['match_type']==='contains'?'selected':'' ?>>Mengandung</option><option value="exact" <?= $resp['match_type']==='exact'?'selected':'' ?>>Persis</option><option value="starts_with" <?= $resp['match_type']==='starts_with'?'selected':'' ?>>Diawali</option></select></div>
                            <div class="col-3"><label class="form-label small fw-semibold">Prioritas</label><input type="number" name="priority" class="form-control form-control-sm" value="<?= (int) $resp['priority'] ?>"></div>
                          </div>
                          <div class="mb-2"><label class="form-label small fw-semibold">Sumber Data</label>
                            <select name="source_type" class="form-select form-select-sm">
                              <?php foreach (['static_text'=>'Teks Statis','db_employees'=>'Tabel Pegawai & Ultah','db_agendas'=>'Tabel Agenda','db_news'=>'Tabel Berita','db_info_verified'=>'Tabel Info Terverifikasi','db_tasks'=>'Tabel Tugas'] as $sk=>$sl): ?>
                                <option value="<?= $sk ?>" <?= $resp['source_type']===$sk?'selected':'' ?>><?= $sl ?></option>
                              <?php endforeach; ?>
                            </select>
                          </div>
                          <div class="mb-2"><label class="form-label small fw-semibold">Teks Jawaban / Pembuka</label><textarea name="response_text" rows="4" class="form-control form-control-sm"><?= e($resp['response_text']) ?></textarea></div>
                          <label class="form-check small"><input class="form-check-input" type="checkbox" name="is_active" <?= $resp['is_active']?'checked':'' ?>> Aktif</label>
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
      </div>
    </div>
  </div>

  <!-- TAB 3: WHITELIST / BLACKLIST / CUSTOM PROMPT RULES -->
  <div class="tab-pane fade" id="tabWaRules">
    <div class="row g-3">
      <div class="col-lg-5">
        <form method="POST" action="<?= e(url('/wa-chatbot/rules')) ?>" class="card-enterprise p-4">
          <?= csrf_field() ?>
          <h6 class="fw-bold mb-3">Tambah Aturan Grup / Kontak Personal</h6>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Jenis Chat</label>
            <select name="chat_type" class="form-select form-select-sm">
              <option value="group">Grup WhatsApp</option>
              <option value="private">Kontak Personal (Nomor HP)</option>
            </select>
          </div>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Group JID atau Nomor HP *</label>
            <input type="text" name="jid_or_phone" list="waGroupsDatalist" class="form-control form-control-sm" placeholder="Pilih grup WA atau ketik 628123456789" required>
            <datalist id="waGroupsDatalist">
              <?php foreach (($waGroups ?? []) as $wg): ?>
                <option value="<?= e($wg['jid']) ?>"><?= e($wg['name']) ?></option>
              <?php endforeach; ?>
            </datalist>
          </div>
          <div class="mb-2"><label class="form-label small fw-semibold">Nama Grup / Label Kontak *</label><input type="text" name="label" class="form-control form-control-sm" placeholder="cth: Grup Posko PMI Jateng" required></div>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Aksi Aturan</label>
            <select name="access_action" class="form-select form-select-sm">
              <option value="allow">Izinkan (Whitelist)</option>
              <option value="block">Blokir / Abaikan (Blacklist)</option>
              <option value="custom_prompt">Izinkan + Gunakan Prompt Khusus</option>
            </select>
          </div>
          <div class="mb-3"><label class="form-label small fw-semibold">Custom System Prompt (jika pilih Prompt Khusus)</label><textarea name="custom_prompt" rows="3" class="form-control form-control-sm" placeholder="Instruksi khusus hanya untuk grup/kontak ini..."></textarea></div>
          <button type="submit" class="btn btn-pmi btn-sm w-100">Simpan Aturan</button>
        </form>
      </div>
      <div class="col-lg-7">
        <div class="card-enterprise p-3">
          <h6 class="fw-bold mb-3">Daftar Aturan Aktif</h6>
          <?php if (empty($rules)): ?>
            <div class="empty-state py-4"><i class="fa-solid fa-filter"></i><div class="small">Belum ada aturan khusus grup/kontak.</div></div>
          <?php else: ?>
            <div class="table-responsive">
              <table class="table table-sm table-hover align-middle mb-0">
                <thead><tr><th>Tipe</th><th>Label &amp; JID/Nomor</th><th>Aksi</th><th class="text-end">Hapus</th></tr></thead>
                <tbody>
                  <?php foreach ($rules as $r): ?>
                  <tr>
                    <td><span class="badge bg-<?= $r['chat_type'] === 'group' ? 'primary' : 'danger' ?>-subtle text-<?= $r['chat_type'] === 'group' ? 'primary' : 'danger' ?> text-uppercase"><?= e($r['chat_type']) ?></span></td>
                    <td><div class="fw-semibold small"><?= e($r['label']) ?></div><code class="small"><?= e($r['jid_or_phone']) ?></code></td>
                    <td><span class="badge bg-<?= match($r['access_action']) { 'block' => 'danger', 'custom_prompt' => 'info text-dark', default => 'success' } ?>"><?= e($r['access_action']) ?></span></td>
                    <td class="text-end text-nowrap">
                      <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2 me-1" data-bs-toggle="modal" data-bs-target="#editRuleModal<?= (int) $r['id'] ?>">Edit</button>
                      <form method="POST" action="<?= e(url('/wa-chatbot/rules/' . $r['id'] . '/delete')) ?>" class="d-inline" data-confirm-delete="Hapus aturan ini?">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2"><i class="fa-solid fa-trash"></i></button>
                      </form>
                    </td>
                  </tr>
                  <div class="modal fade" id="editRuleModal<?= (int) $r['id'] ?>" tabindex="-1">
                    <div class="modal-dialog">
                      <form method="POST" action="<?= e(url('/wa-chatbot/rules/' . $r['id'] . '/update')) ?>" class="modal-content">
                        <?= csrf_field() ?>
                        <div class="modal-header"><h6 class="modal-title fw-bold">Edit Aturan Grup/Kontak</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                        <div class="modal-body">
                          <div class="mb-2"><label class="form-label small fw-semibold">Jenis Chat</label><select name="chat_type" class="form-select form-select-sm"><option value="group" <?= $r['chat_type']==='group'?'selected':'' ?>>Grup WA</option><option value="private" <?= $r['chat_type']==='private'?'selected':'' ?>>Personal</option></select></div>
                          <div class="mb-2"><label class="form-label small fw-semibold">JID / Nomor HP *</label><input type="text" name="jid_or_phone" class="form-control form-control-sm" value="<?= e($r['jid_or_phone']) ?>" required></div>
                          <div class="mb-2"><label class="form-label small fw-semibold">Label *</label><input type="text" name="label" class="form-control form-control-sm" value="<?= e($r['label']) ?>" required></div>
                          <div class="mb-2"><label class="form-label small fw-semibold">Aksi</label><select name="access_action" class="form-select form-select-sm"><option value="allow" <?= $r['access_action']==='allow'?'selected':'' ?>>Whitelist (Izinkan)</option><option value="block" <?= $r['access_action']==='block'?'selected':'' ?>>Blacklist (Blokir)</option><option value="custom_prompt" <?= $r['access_action']==='custom_prompt'?'selected':'' ?>>Custom Prompt</option></select></div>
                          <div class="mb-2"><label class="form-label small fw-semibold">Custom Prompt</label><textarea name="custom_prompt" rows="3" class="form-control form-control-sm"><?= e($r['custom_prompt']) ?></textarea></div>
                          <label class="form-check small"><input class="form-check-input" type="checkbox" name="is_active" <?= $r['is_active']?'checked':'' ?>> Aktif</label>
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
      </div>
    </div>
  </div>

  <!-- TAB 3: LOGS & MANUAL SEND -->
  <div class="tab-pane fade" id="tabWaLogs">
    <div class="card-enterprise p-3 mb-3">
      <form method="POST" action="<?= e(url('/wa-chatbot/send')) ?>" class="row g-2 align-items-end">
        <?= csrf_field() ?>
        <div class="col-md-3"><label class="form-label small fw-semibold">Kirim WA Manual — Target (HP / Grup WA)</label><input type="text" name="target" list="waGroupsDatalist" class="form-control form-control-sm" placeholder="Pilih grup WA atau ketik 62812xxxx" required></div>
        <div class="col-md-7"><label class="form-label small fw-semibold">Isi Pesan</label><input type="text" name="message" class="form-control form-control-sm" placeholder="Tulis pesan WhatsApp..." required></div>
        <div class="col-md-2"><button type="submit" class="btn btn-success btn-sm w-100"><i class="fa-brands fa-whatsapp me-1"></i>Kirim WA</button></div>
      </form>
    </div>

    <div class="card-enterprise p-3">
      <?php if (empty($messages)): ?>
        <div class="empty-state py-4"><i class="fa-brands fa-whatsapp"></i><div class="small">Belum ada riwayat pesan WhatsApp tercatat.</div></div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-sm table-hover align-middle mb-0">
            <thead><tr><th>Waktu</th><th>Tipe</th><th>Pengirim / JID</th><th>Pesan Masuk</th><th>Balasan AI</th><th>Status</th></tr></thead>
            <tbody>
              <?php foreach ($messages as $m): ?>
              <tr>
                <td class="small text-muted text-nowrap"><?= e(format_date_id($m['created_at'], true)) ?></td>
                <td><span class="badge bg-<?= $m['chat_type'] === 'group' ? 'primary' : 'dark' ?> text-uppercase"><?= e($m['chat_type']) ?></span></td>
                <td class="small"><div class="fw-semibold"><?= e($m['sender_name'] ?: '-') ?></div><code style="font-size:0.7rem;"><?= e($m['chat_jid'] ?: $m['sender_phone']) ?></code></td>
                <td class="small" style="max-width:220px;"><?= e(mb_substr($m['incoming_text'], 0, 120)) ?></td>
                <td class="small" style="max-width:260px;"><?= e(mb_substr((string) ($m['reply_text'] ?: '-'), 0, 140)) ?></td>
                <td>
                  <span class="badge bg-<?= match($m['status']) { 'replied','outbound_manual' => 'success', 'blocked','error' => 'danger', default => 'secondary' } ?>"><?= e($m['status']) ?></span>
                  <?php if ($m['reason'] && $m['reason'] !== 'OK'): ?><div class="text-muted" style="font-size:0.7rem;"><?= e($m['reason']) ?></div><?php endif; ?>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- TAB 4: SAPAAN PAGI OTOMATIS (06:00 WIB) -->
  <div class="tab-pane fade" id="tabWaMorning">
    <?php
      $mc = $morningConfig ?? [];
      $ac = $dailyAgendaConfig ?? [];
      $bc = $birthdayConfig ?? [];
    ?>
    <div class="row g-3 mb-3">
      <!-- 1. Salam Sapaan Pagi -->
      <div class="col-lg-6">
        <form method="POST" action="<?= e(url('/wa-chatbot/morning/config')) ?>" class="card-enterprise p-4 h-100">
          <?= csrf_field() ?>
          <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
            <h6 class="fw-bold mb-0"><i class="fa-solid fa-sun text-warning me-2"></i>1. Salam Sapaan &amp; Penyemangat Pagi</h6>
            <div class="form-check form-switch mb-0">
              <input class="form-check-input" type="checkbox" name="morning_greeting_enabled" id="morningEnabled" <?= !empty($mc['enabled']) ? 'checked' : '' ?>>
              <label class="form-check-label small fw-bold" for="morningEnabled">Aktif</label>
            </div>
          </div>

          <div class="row g-2 mb-3">
            <div class="col-sm-5">
              <label class="form-label small fw-semibold mb-1">Jam Kirim (WIB)</label>
              <input type="time" name="morning_greeting_send_time" class="form-control form-control-sm" value="<?= e((string) ($mc['send_time'] ?? '06:00')) ?>" required>
            </div>
            <div class="col-sm-7 d-flex align-items-end">
              <span class="small text-muted">Terkirim terakhir: <strong><?= e(!empty($mc['last_sent_date']) ? $mc['last_sent_date'] : 'Belum pernah') ?></strong></span>
            </div>
          </div>

          <div class="mb-3">
            <label class="form-label small fw-semibold mb-1"><i class="fa-brands fa-whatsapp text-success me-1"></i>Pilih Grup WA Khusus Sapaan Pagi (bisa &gt;1)</label>
            <div class="border rounded p-2 bg-body-tertiary" style="max-height:150px;overflow:auto;">
              <?php $selMorn = $mc['group_jids'] ?? []; ?>
              <?php foreach (($waGroups ?? []) as $wg): ?>
                <label class="form-check small mb-1" style="cursor:pointer;">
                  <input class="form-check-input" type="checkbox" name="morning_greeting_group_jids[]" value="<?= e($wg['jid']) ?>" <?= in_array($wg['jid'], $selMorn, true) ? 'checked' : '' ?>>
                  <span class="fw-semibold"><?= e($wg['name']) ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          </div>

          <div class="mb-2">
            <label class="form-label small fw-semibold mb-1">JID Grup Tambahan Manual (opsional)</label>
            <input type="text" name="morning_greeting_group_jids_manual" class="form-control form-control-sm" placeholder="cth: 120363xxxx@g.us">
          </div>

          <div class="form-check form-switch mb-2">
            <input class="form-check-input" type="checkbox" name="morning_greeting_use_ai" id="morningUseAi" <?= !empty($mc['use_ai']) ? 'checked' : '' ?>>
            <label class="form-check-label small fw-semibold" for="morningUseAi">Buat kalimat penyemangat segar tiap hari dengan AI</label>
          </div>

          <div class="form-check form-switch mb-2">
            <input class="form-check-input" type="checkbox" name="morning_greeting_include_summary" id="morningSummary" <?= !empty($mc['include_summary']) ? 'checked' : '' ?>>
            <label class="form-check-label small fw-semibold" for="morningSummary">Sertakan ringkasan Agenda &amp; Ultah di dalam Sapaan Pagi</label>
          </div>

          <div class="mb-3">
            <label class="form-label small fw-semibold mb-1">Slogan / Penutup Pesan</label>
            <input type="text" name="morning_greeting_custom_note" class="form-control form-control-sm" value="<?= e($mc['custom_note'] ?? 'Siamo Tutti Fratelli — Bersama Bantu Sesama!') ?>">
          </div>

          <div class="d-flex flex-wrap gap-2">
            <button type="submit" class="btn btn-pmi btn-sm"><i class="fa-solid fa-floppy-disk me-1"></i>Simpan Sapaan Pagi</button>
            <button type="submit" formaction="<?= e(url('/wa-chatbot/morning/send-now')) ?>" class="btn btn-outline-success btn-sm"><i class="fa-brands fa-whatsapp me-1"></i>Tes Kirim Sapaan</button>
          </div>
        </form>
      </div>

      <!-- 2 & 3. Agenda Kegiatan Harian & Ucapan Ulang Tahun (Grup & Jam terpisah) -->
      <div class="col-lg-6">
        <form method="POST" action="<?= e(url('/dashboard/auto-greetings')) ?>" class="card-enterprise p-4 h-100">
          <?= csrf_field() ?>
          <!-- Keep Sapaan Pagi settings intact when saving this right-side form -->
          <?php if (!empty($mc['enabled'])): ?><input type="hidden" name="morning_greeting_enabled" value="1"><?php endif; ?>
          <input type="hidden" name="morning_greeting_send_time" value="<?= e((string) ($mc['send_time'] ?? '06:00')) ?>">
          <?php foreach (($mc['group_jids'] ?? []) as $mg): ?>
            <input type="hidden" name="morning_greeting_group_jids[]" value="<?= e($mg) ?>">
          <?php endforeach; ?>

          <!-- Agenda Kegiatan Harian -->
          <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
            <h6 class="fw-bold mb-0"><i class="fa-solid fa-calendar-day text-primary me-2"></i>2. Agenda Kegiatan Harian (E-Office)</h6>
            <div class="form-check form-switch mb-0">
              <input class="form-check-input" type="checkbox" name="daily_agenda_enabled" id="agendaAutoEn" <?= !empty($ac['enabled']) ? 'checked' : '' ?>>
              <label class="form-check-label small fw-bold" for="agendaAutoEn">Aktif</label>
            </div>
          </div>
          <div class="row g-2 mb-2">
            <div class="col-sm-5">
              <label class="form-label small fw-semibold mb-1">Jam Kirim (WIB)</label>
              <input type="time" name="daily_agenda_send_time" class="form-control form-control-sm" value="<?= e((string) ($ac['send_time'] ?? '06:30')) ?>" required>
            </div>
            <div class="col-sm-7 d-flex align-items-end">
              <span class="small text-muted">Terakhir: <strong><?= e(!empty($ac['last_sent_date']) ? $ac['last_sent_date'] : 'Belum pernah') ?></strong></span>
            </div>
          </div>
          <div class="mb-3">
            <label class="form-label small fw-semibold mb-1">Pilih Grup WA Khusus Agenda Harian (bisa beda dari Sapaan Pagi):</label>
            <div class="border rounded p-2 bg-body-tertiary" style="max-height:115px;overflow:auto;">
              <?php $selAg = $ac['group_jids'] ?? []; ?>
              <?php foreach (($waGroups ?? []) as $wg): ?>
                <label class="form-check small mb-1" style="cursor:pointer;">
                  <input class="form-check-input" type="checkbox" name="daily_agenda_group_jids[]" value="<?= e($wg['jid']) ?>" <?= in_array($wg['jid'], $selAg, true) ? 'checked' : '' ?>>
                  <span class="fw-semibold"><?= e($wg['name']) ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          </div>

          <!-- Ucapan Ulang Tahun -->
          <div class="d-flex justify-content-between align-items-center mb-2 pt-2 border-top">
            <h6 class="fw-bold mb-0"><i class="fa-solid fa-cake-candles text-danger me-2"></i>3. Ucapan Ulang Tahun Otomatis</h6>
            <div class="form-check form-switch mb-0">
              <input class="form-check-input" type="checkbox" name="birthday_auto_enabled" id="bdayAutoEn" <?= !empty($bc['enabled']) ? 'checked' : '' ?>>
              <label class="form-check-label small fw-bold" for="bdayAutoEn">Aktif</label>
            </div>
          </div>
          <div class="row g-2 mb-2">
            <div class="col-sm-5">
              <label class="form-label small fw-semibold mb-1">Jam Kirim (WIB)</label>
              <input type="time" name="birthday_send_time" class="form-control form-control-sm" value="<?= e((string) ($bc['send_time'] ?? '07:00')) ?>" required>
            </div>
            <div class="col-sm-7 d-flex align-items-end">
              <span class="small text-muted">Grup per orang diatur di <a href="<?= e(url('/employees')) ?>">Data Pegawai</a>.</span>
            </div>
          </div>
          <div class="mb-3">
            <label class="form-label small fw-semibold mb-1">Grup WA Cadangan Ultah (jika grup per orang kosong):</label>
            <div class="border rounded p-2 bg-body-tertiary" style="max-height:115px;overflow:auto;">
              <?php $selBd = $bc['group_jids'] ?? []; ?>
              <?php foreach (($waGroups ?? []) as $wg): ?>
                <label class="form-check small mb-1" style="cursor:pointer;">
                  <input class="form-check-input" type="checkbox" name="birthday_group_jids[]" value="<?= e($wg['jid']) ?>" <?= in_array($wg['jid'], $selBd, true) ? 'checked' : '' ?>>
                  <span class="fw-semibold"><?= e($wg['name']) ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          </div>

          <div class="d-flex flex-wrap gap-2">
            <button type="submit" class="btn btn-pmi btn-sm"><i class="fa-solid fa-floppy-disk me-1"></i>Simpan Agenda &amp; Ultah</button>
            <button type="submit" formaction="<?= e(url('/dashboard/daily-agenda/send')) ?>" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-paper-plane me-1"></i>Tes Kirim Agenda</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- TAB 5: CONNECTION GUIDE -->
  <div class="tab-pane fade" id="tabWaConnect">
    <div class="row g-3">
      <div class="col-lg-6">
        <div class="card-enterprise p-4 h-100">
          <h6 class="fw-bold text-primary mb-2">Opsi A — Hubungkan dari Workflow n8n Anda (Hybrid, Disarankan)</h6>
          <p class="small text-muted">Di workflow n8n <strong>WA Gateway – AI Assistant Hermes PMI Jateng</strong>, arahkan node HTTP Request AI ke endpoint Virtual Office berikut:</p>
          <div class="p-2 bg-body-tertiary border rounded small mb-2">
            <strong>Method:</strong> <code>POST</code><br>
            <strong>URL:</strong> <code><?= e($n8nReplyEndpoint) ?></code><br>
            <strong>Header:</strong> <code>X-PMI-Webhook-Secret: &lt;N8N_WEBHOOK_SECRET di .env&gt;</code>
          </div>
          <p class="small text-muted mb-1"><strong>Body JSON dari n8n:</strong></p>
          <pre class="p-2 bg-dark text-light rounded small mb-0">{
  "is_group": {{ $json.is_group }},
  "sender": "{{ $json.sender }}",
  "sender_jid": "{{ $json.sender_jid }}",
  "push_name": "{{ $json.push_name }}",
  "content": "{{ $json.content }}",
  "is_reply": {{ $json.payload?.data?.is_reply || false }},
  "quoted_participant": "{{ $json.payload?.data?.quoted_participant || '' }}",
  "raw_message_id": "{{ $json.raw_message_id }}"
}</pre>
          <p class="small text-muted mt-2 mb-0">Respons mengembalikan <code>choices[0].message.content</code> dan <code>should_reply: true/false</code> (tambahkan IF <code>should_reply == true</code> sebelum node kirim WAGW).</p>
        </div>
      </div>
      <div class="col-lg-6">
        <div class="card-enterprise p-4 h-100">
          <h6 class="fw-bold text-danger mb-2">Opsi B — Webhook Langsung dari WAGW (Tanpa n8n)</h6>
          <p class="small text-muted">Jika ingin WAGW langsung mengirim webhook ke aplikasi tanpa melalui n8n, atur Webhook URL di WAGW ke:</p>
          <div class="p-2 bg-body-tertiary border rounded small mb-3">
            <strong>Method:</strong> <code>POST</code><br>
            <strong>URL:</strong> <code><?= e($directWebhookEndpoint) ?></code>
          </div>
          <p class="small text-muted mb-0">Pastikan <strong>WAGW Base URL</strong>, <strong>Device Key</strong>, <strong>Bearer Token</strong>, dan <strong>HMAC Secret</strong> sudah diisi pada tab <em>Pengaturan Grup &amp; Personal</em> agar aplikasi dapat memvalidasi signature <code>X-WAGW-Signature</code> dan mengirim balasan langsung ke WAGW.</p>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
document.getElementById('btnSyncGroupsChat')?.addEventListener('click', async function () {
  this.disabled = true;
  this.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i>Menyinkronkan...';
  const res = await PMI.api('/api/wa-chatbot/sync-groups', { method: 'POST' });
  this.disabled = false;
  this.innerHTML = '<i class="fa-solid fa-rotate me-1"></i>Sync Grup WA Bot';
  PMI.toast(res.success ? 'success' : 'warning', res.message || 'Selesai');
  if (res.success) setTimeout(() => location.reload(), 900);
});
</script>
