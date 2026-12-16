<div class="d-flex justify-content-between align-items-center mb-4">
  <div>
    <h4 class="fw-bold mb-1">AI Orchestrator — Kolaborasi Multi-Agent</h4>
    <p class="text-muted small mb-0">Mengkoordinasikan beberapa AI Staff secara berurutan dalam satu ruang kerja untuk pemeriksaan manusia</p>
  </div>
</div>

<div class="card-enterprise p-4 mb-4">
  <form id="orchestratorForm">
    <div class="row g-3 mb-3">
      <div class="col-md-5">
        <label class="form-label small fw-semibold">Pilih Alur Kerja Multi-Agent</label>
        <select id="wfType" class="form-select">
          <option value="publication_package">Paket Publikasi Kegiatan (AI Journalist → AI Social Media → AI Creative Designer)</option>
          <option value="disaster_comms">Komunikasi Tanggap Darurat (AI Information Officer → AI Journalist → AI Social Media)</option>
          <option value="executive_briefing">Briefing Pimpinan (AI Secretary → AI Media Analyst)</option>
        </select>
      </div>
      <div class="col-md-7 d-flex align-items-end">
        <div class="alert alert-info py-2 px-3 mb-0 small w-100">
          <i class="fa-solid fa-shield-check me-1"></i><strong>Human-in-the-Loop:</strong> Seluruh hasil AI Orchestrator dikumpulkan sebagai draft untuk diverifikasi manusia. AI tidak pernah menerbitkan konten otomatis.
        </div>
      </div>
    </div>
    <div class="mb-3">
      <label class="form-label small fw-semibold">Brief Fakta Kegiatan / Informasi Terverifikasi</label>
      <textarea id="wfBrief" rows="4" class="form-control" placeholder="Masukkan fakta 5W+1H kegiatan PMI (nama kegiatan, tanggal, lokasi, narasumber, angka terverifikasi, tujuan)..." required></textarea>
    </div>
    <div class="d-flex justify-content-between align-items-center">
      <div class="form-check form-switch">
        <input class="form-check-input" type="checkbox" id="wfRag" checked>
        <label class="form-check-label small" for="wfRag">Gunakan Knowledge Base PMI (RAG)</label>
      </div>
      <button type="submit" class="btn btn-ai px-4" id="btnRunOrch"><i class="fa-solid fa-play me-2"></i>Jalankan AI Orchestrator</button>
    </div>
  </form>
</div>

<div id="orchResults" class="row g-3 mb-4"></div>

<?php if (!empty($history)): ?>
<div class="card-enterprise p-3">
  <h6 class="fw-bold mb-3">Riwayat Eksekusi Orchestrator</h6>
  <div class="list-group list-group-flush">
    <?php foreach ($history as $h): ?>
      <a href="<?= e(url('/ai/chat?conversation_id=' . $h['id'])) ?>" class="list-group-item list-group-item-action px-0 bg-transparent d-flex justify-content-between small">
        <span class="fw-semibold"><?= e($h['title']) ?></span>
        <span class="text-muted"><?= e(format_date_id($h['created_at'], true)) ?></span>
      </a>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<script>
document.getElementById('orchestratorForm').addEventListener('submit', async function (e) {
  e.preventDefault();
  const btn = document.getElementById('btnRunOrch');
  const container = document.getElementById('orchResults');
  btn.disabled = true;
  container.innerHTML = '<div class="col-12"><div class="card-enterprise p-4 text-center text-muted"><i class="fa-solid fa-spinner fa-spin fa-2x mb-2 text-primary"></i><div>AI Orchestrator sedang membagi pekerjaan ke beberapa AI Staff...</div></div></div>';

  const res = await PMI.api('/api/ai/orchestrator/run', {
    method: 'POST',
    body: {
      workflow_type: document.getElementById('wfType').value,
      brief: document.getElementById('wfBrief').value,
      use_rag: document.getElementById('wfRag').checked
    }
  });
  btn.disabled = false;

  if (!res.success || !res.data) {
    container.innerHTML = `<div class="col-12"><div class="alert alert-danger">${res.message || 'Gagal menjalankan orchestrator'}</div></div>`;
    return;
  }

  container.innerHTML = '';
  res.data.outputs.forEach((out) => {
    const col = document.createElement('div');
    col.className = 'col-lg-12';
    col.innerHTML = `
      <div class="card-enterprise p-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <div class="d-flex align-items-center gap-2">
            <span class="badge text-white p-2" style="background:${out.accent_color}"><i class="fa-solid ${out.avatar_icon}"></i></span>
            <div>
              <div class="fw-bold">${out.agent_name}</div>
              <div class="text-muted small">${out.role_title} &bull; ${out.model_used}</div>
            </div>
          </div>
          <button type="button" class="btn btn-outline-secondary btn-sm btn-copy-orch"><i class="fa-regular fa-copy me-1"></i>Copy Hasil</button>
        </div>
        <div class="p-3 bg-body-tertiary rounded border orch-text" style="white-space:pre-wrap;line-height:1.6;"></div>
      </div>`;
    col.querySelector('.orch-text').textContent = out.content;
    col.querySelector('.btn-copy-orch').onclick = () => PMI.copyText(out.content);
    container.appendChild(col);
  });
});
</script>
