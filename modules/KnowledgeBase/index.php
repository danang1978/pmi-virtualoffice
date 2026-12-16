<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <div>
    <h4 class="fw-bold mb-1">Knowledge Base &amp; Pencarian Pengetahuan (RAG)</h4>
    <p class="text-muted small mb-0">Pusat SOP, SK, Pedoman PMI, Panduan Komunikasi &amp; Template Resmi dengan pembatasan akses berbasis Role</p>
  </div>
  <?php if (can('kb.manage')): ?>
    <button class="btn btn-pmi btn-sm" data-bs-toggle="modal" data-bs-target="#newKbModal"><i class="fa-solid fa-plus me-1"></i>Tambah Dokumen KB</button>
  <?php endif; ?>
</div>

<!-- Live RAG Q&A Box -->
<div class="card-enterprise p-4 mb-4 border-primary border-opacity-25">
  <h6 class="fw-bold text-primary mb-2"><i class="fa-solid fa-magnifying-glass-chart me-2"></i>Tanya Knowledge Base Internal (RAG Berbasis Izin Akses)</h6>
  <form id="ragAskForm" class="d-flex gap-2">
    <input type="text" id="ragQuestion" class="form-control" placeholder="Tanyakan SOP, pedoman logo PMI, format surat, atau aturan internal..." required>
    <button type="submit" class="btn btn-ai px-4" id="btnAskRag">Tanya AI</button>
  </form>
  <div id="ragAnswerBox" class="mt-3 d-none">
    <div class="p-3 bg-body-tertiary rounded border small" id="ragAnswerText" style="white-space:pre-wrap;line-height:1.6;"></div>
    <div class="mt-2 small" id="ragSourcesBox"></div>
  </div>
</div>

<!-- Documents List -->
<div class="card-enterprise p-3">
  <?php if (empty($docs)): ?>
    <div class="empty-state"><i class="fa-solid fa-book-open-reader"></i><h6>Belum ada dokumen di Knowledge Base</h6><p class="small mb-0">Unggah SOP, SK, atau Pedoman PMI (PDF/DOCX/TXT) agar AI Staff dapat menjadikannya referensi terverifikasi.</p></div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead><tr><th>Judul Dokumen</th><th>Kategori</th><th>Versi</th><th>Indeks RAG</th><th>Akses Role</th><th class="text-end">Aksi</th></tr></thead>
        <tbody>
          <?php foreach ($docs as $d): ?>
          <tr>
            <td>
              <div class="fw-semibold small"><?= e($d['title']) ?></div>
              <div class="text-muted" style="font-size:0.75rem;"><?= e($d['summary'] ?: ($d['file_name'] ?: '-')) ?></div>
            </td>
            <td><span class="badge bg-light text-dark border"><?= e($d['category']) ?></span></td>
            <td class="small">v<?= e($d['version']) ?></td>
            <td><span class="badge bg-<?= $d['is_indexed'] ? 'success' : 'secondary' ?>-subtle text-<?= $d['is_indexed'] ? 'success' : 'secondary' ?>"><?= (int) $d['chunk_count'] ?> chunks</span></td>
            <td class="small text-muted"><?= empty($d['access_roles']) ? 'Semua Staf Humas' : e(implode(', ', json_decode((string)$d['access_roles'], true) ?: [])) ?></td>
            <td class="text-end">
              <?php if (can('kb.manage')): ?>
                <form method="POST" action="<?= e(url('/knowledge-base/' . $d['id'] . '/delete')) ?>" data-confirm-delete="Hapus dokumen ini dari Knowledge Base & indeks RAG?">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-outline-danger btn-sm"><i class="fa-solid fa-trash"></i></button>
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

<!-- Modal Add KB -->
<div class="modal fade" id="newKbModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form method="POST" action="<?= e(url('/knowledge-base')) ?>" enctype="multipart/form-data" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header"><h6 class="modal-title fw-bold">Tambah Dokumen Knowledge Base (Auto-Index RAG)</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="row g-2 mb-2">
          <div class="col-md-6"><label class="form-label small fw-semibold">Judul Dokumen *</label><input type="text" name="title" class="form-control" required></div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Kategori</label>
            <select name="category" class="form-select form-select-sm">
              <option>SOP</option><option>SK</option><option>Peraturan</option><option>Pedoman PMI</option><option>Template Surat</option><option>Panduan Komunikasi</option><option>Identitas Visual</option><option>Struktur Organisasi</option>
            </select>
          </div>
          <div class="col-md-2"><label class="form-label small fw-semibold">Versi</label><input type="text" name="version" class="form-control form-control-sm" value="1.0"></div>
        </div>
        <div class="mb-2"><label class="form-label small fw-semibold">Upload File (PDF / DOCX / XLSX / TXT — diekstrak otomatis ke RAG)</label><input type="file" name="kb_file" class="form-control form-control-sm" accept=".pdf,.docx,.xlsx,.txt,.csv"></div>
        <div class="mb-2"><label class="form-label small fw-semibold">Isi Teks Dokumen (opsional jika sudah upload file)</label><textarea name="content" rows="5" class="form-control" placeholder="Tempel teks SOP/Pedoman di sini agar dapat dicari oleh RAG..."></textarea></div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Pembatasan Akses Role (kosongkan jika boleh diakses semua staf)</label>
          <div class="d-flex flex-wrap gap-3">
            <?php foreach ($roles as $r): ?>
              <label class="form-check small"><input class="form-check-input" type="checkbox" name="access_roles[]" value="<?= e($r['slug']) ?>"> <?= e($r['name']) ?></label>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-pmi">Simpan &amp; Indeks RAG</button></div>
    </form>
  </div>
</div>

<script>
document.getElementById('ragAskForm')?.addEventListener('submit', async function (e) {
  e.preventDefault();
  const btn = document.getElementById('btnAskRag');
  const box = document.getElementById('ragAnswerBox');
  const ans = document.getElementById('ragAnswerText');
  const src = document.getElementById('ragSourcesBox');
  btn.disabled = true; btn.textContent = 'Mencari...';
  const res = await PMI.api('/api/knowledge-base/ask', { method: 'POST', body: { question: document.getElementById('ragQuestion').value } });
  btn.disabled = false; btn.textContent = 'Tanya AI';
  box.classList.remove('d-none');
  ans.textContent = res.content || res.message || 'Tidak ada jawaban.';
  if (res.rag_sources && res.rag_sources.length) {
    src.innerHTML = '<strong>Sumber Dokumen:</strong> ' + res.rag_sources.map(s => `<span class="badge bg-primary-subtle text-primary me-1">${s.title} (${s.section_ref})</span>`).join('');
  } else {
    src.innerHTML = '<span class="text-muted">Tidak ditemukan potongan dokumen internal yang cocok dengan pertanyaan Anda.</span>';
  }
});
</script>
