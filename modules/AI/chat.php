<?php $prefillPrompt = (string) ($_GET['prompt'] ?? ''); ?>
<div class="chat-shell">
  <!-- Conversation Sidebar -->
  <div class="card-enterprise p-3 d-flex flex-column overflow-hidden">
    <a href="<?= e(url('/ai/chat' . ($selectedAgent ? '?agent=' . $selectedAgent['slug'] : ''))) ?>" class="btn btn-ai btn-sm w-100 mb-2">
      <i class="fa-solid fa-plus me-1"></i>Percakapan Baru
    </a>
    <form method="GET" action="<?= e(url('/ai/chat')) ?>" class="mb-2">
      <input type="search" name="q" class="form-control form-control-sm" placeholder="Cari percakapan..." value="<?= e($search) ?>">
    </form>
    <div class="overflow-auto flex-grow-1">
      <?php if (empty($conversations)): ?>
        <div class="text-center text-muted small py-4">Belum ada riwayat percakapan.</div>
      <?php else: ?>
        <div class="list-group list-group-flush">
          <?php foreach ($conversations as $c): ?>
            <a href="<?= e(url('/ai/chat?conversation_id=' . $c['id'])) ?>" class="list-group-item list-group-item-action px-2 py-2 rounded mb-1 border-0 <?= ($activeConv && (int) $activeConv['id'] === (int) $c['id']) ? 'bg-primary-subtle text-primary fw-semibold' : 'bg-transparent' ?>">
              <div class="small text-truncate"><?= e($c['title']) ?></div>
              <div class="text-muted" style="font-size:0.7rem;"><?= e($c['agent_name'] ?: 'General AI') ?> &bull; <?= e(format_date_id($c['updated_at'])) ?></div>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Main Chat Pane -->
  <div class="card-enterprise d-flex flex-column overflow-hidden">
    <div class="p-3 border-bottom d-flex flex-wrap align-items-center justify-content-between gap-2">
      <div class="d-flex align-items-center gap-2">
        <label class="small fw-semibold text-muted mb-0">AI Staff:</label>
        <select id="agentSelector" class="form-select form-select-sm" style="width:230px;">
          <option value="0">AI Assistant Umum (PMI Jateng)</option>
          <?php foreach ($agents as $ag): ?>
            <option value="<?= (int) $ag['id'] ?>" <?= ($selectedAgent && (int) $selectedAgent['id'] === (int) $ag['id']) ? 'selected' : '' ?>>
              <?= e($ag['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-check form-switch mb-0">
        <input class="form-check-input" type="checkbox" id="useRagToggle" checked>
        <label class="form-check-label small fw-semibold" for="useRagToggle">Referensi Knowledge Base (RAG)</label>
      </div>
    </div>

    <div class="chat-messages" id="chatMessages">
      <?php if (empty($messages)): ?>
        <div class="empty-state my-auto">
          <i class="fa-solid fa-robot text-primary"></i>
          <h6 class="fw-bold">Selamat datang di AI Chat Workspace</h6>
          <p class="small mb-0">Pilih AI Staff, unggah dokumen (PDF/DOCX/XLSX/TXT/JPG/PNG), atau aktifkan Knowledge Base (RAG).<br>Semua output AI adalah draft yang wajib diperiksa manusia sebelum dipublikasikan.</p>
        </div>
      <?php else: ?>
        <?php foreach ($messages as $m): ?>
          <div class="chat-bubble <?= e($m['sender_type']) ?>" data-msg-id="<?= (int) $m['id'] ?>">
            <?php if ($m['sender_type'] !== 'user'): ?>
              <div class="small fw-bold text-primary mb-1"><?= e($m['agent_name'] ?: 'PMI AI Assistant') ?></div>
            <?php endif; ?>
            <div class="msg-text"><?= e($m['content']) ?></div>
            <?php
              $sources = json_decode((string) ($m['rag_sources'] ?? '[]'), true);
              if (!empty($sources)):
            ?>
              <div class="mt-2 pt-2 border-top small text-muted">
                <strong>Sumber Internal (RAG):</strong>
                <?php foreach ($sources as $s): ?>
                  <span class="badge bg-light text-dark border me-1"><?= e($s['title']) ?> (<?= e($s['section_ref']) ?>)</span>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
            <?php if ($m['sender_type'] !== 'user'): ?>
              <div class="mt-2 pt-2 border-top d-flex flex-wrap gap-1">
                <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2 btn-copy-msg" title="Salin"><i class="fa-regular fa-copy"></i> Copy</button>
                <a href="<?= e(url('/ai/messages/' . $m['id'] . '/export?format=doc')) ?>" class="btn btn-outline-secondary btn-sm py-0 px-2">DOCX</a>
                <a href="<?= e(url('/ai/messages/' . $m['id'] . '/export?format=pdf')) ?>" target="_blank" class="btn btn-outline-secondary btn-sm py-0 px-2">PDF</a>
                <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2 btn-archive-msg" data-id="<?= (int) $m['id'] ?>">Simpan Arsip</button>
                <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2 btn-task-msg" data-id="<?= (int) $m['id'] ?>">Buat Tugas</button>
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>

    <form id="chatForm" class="p-3 border-top bg-body-tertiary" enctype="multipart/form-data">
      <input type="hidden" id="conversationIdInput" value="<?= (int) ($activeConv['id'] ?? 0) ?>">
      <div class="mb-2 d-flex align-items-center gap-2">
        <input type="file" id="chatAttachment" name="attachment" class="form-control form-control-sm" style="max-width:320px;" accept=".pdf,.docx,.xlsx,.txt,.csv,.jpg,.jpeg,.png,.webp">
        <span class="small text-muted">Lampiran opsional (PDF, DOCX, XLSX, TXT, JPG, PNG)</span>
      </div>
      <div class="input-group">
        <textarea id="chatInput" rows="2" class="form-control" placeholder="Tulis instruksi untuk AI Staff PMI Jawa Tengah..." required><?= e($prefillPrompt) ?></textarea>
        <button type="submit" class="btn btn-ai px-4" id="btnSendChat"><i class="fa-solid fa-paper-plane me-1"></i>Kirim</button>
      </div>
    </form>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const box = document.getElementById('chatMessages');
  const form = document.getElementById('chatForm');
  const input = document.getElementById('chatInput');
  const btn = document.getElementById('btnSendChat');
  box.scrollTop = box.scrollHeight;

  function bindMessageActions(container) {
    container.querySelectorAll('.btn-copy-msg').forEach(b => {
      b.onclick = () => PMI.copyText(b.closest('.chat-bubble').querySelector('.msg-text').innerText);
    });
    container.querySelectorAll('.btn-archive-msg').forEach(b => {
      b.onclick = async () => {
        const res = await PMI.api('/api/ai/messages/' + b.dataset.id + '/archive', { method: 'POST' });
        PMI.toast(res.success ? 'success' : 'error', res.message);
      };
    });
    container.querySelectorAll('.btn-task-msg').forEach(b => {
      b.onclick = async () => {
        const res = await PMI.api('/api/ai/messages/' + b.dataset.id + '/create-task', { method: 'POST' });
        PMI.toast(res.success ? 'success' : 'error', res.message);
      };
    });
  }
  bindMessageActions(box);

  form.addEventListener('submit', async function (e) {
    e.preventDefault();
    const text = input.value.trim();
    if (!text) return;

    const empty = box.querySelector('.empty-state');
    if (empty) empty.remove();

    const uDiv = document.createElement('div');
    uDiv.className = 'chat-bubble user';
    uDiv.textContent = text;
    box.appendChild(uDiv);

    const loadDiv = document.createElement('div');
    loadDiv.className = 'chat-bubble assistant text-muted';
    loadDiv.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-2"></i>AI Staff sedang memproses...';
    box.appendChild(loadDiv);
    box.scrollTop = box.scrollHeight;

    btn.disabled = true;
    input.value = '';

    const fd = new FormData();
    fd.append('message', text);
    fd.append('agent_id', document.getElementById('agentSelector').value);
    fd.append('conversation_id', document.getElementById('conversationIdInput').value);
    fd.append('use_rag', document.getElementById('useRagToggle').checked ? '1' : '0');
    const fileInput = document.getElementById('chatAttachment');
    if (fileInput.files.length > 0) {
      fd.append('attachment', fileInput.files[0]);
      fileInput.value = '';
    }

    const res = await PMI.api('/api/ai/chat/send', { method: 'POST', body: fd });
    btn.disabled = false;

    if (res.conversation_id) {
      document.getElementById('conversationIdInput').value = res.conversation_id;
    }

    loadDiv.className = 'chat-bubble assistant';
    loadDiv.innerHTML = `<div class="small fw-bold text-primary mb-1">AI Staff (${res.model_used || 'Gateway'})</div><div class="msg-text"></div>`;
    loadDiv.querySelector('.msg-text').textContent = res.content || res.message || 'Tidak ada respons.';

    if (res.rag_sources && res.rag_sources.length) {
      const srcHtml = res.rag_sources.map(s => `<span class="badge bg-light text-dark border me-1">${s.title} (${s.section_ref})</span>`).join('');
      loadDiv.insertAdjacentHTML('beforeend', `<div class="mt-2 pt-2 border-top small text-muted"><strong>Sumber Internal (RAG):</strong> ${srcHtml}</div>`);
    }

    if (res.message_id) {
      loadDiv.insertAdjacentHTML('beforeend', `
        <div class="mt-2 pt-2 border-top d-flex flex-wrap gap-1">
          <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2 btn-copy-msg"><i class="fa-regular fa-copy"></i> Copy</button>
          <a href="${PMI.url('/ai/messages/' + res.message_id + '/export?format=doc')}" class="btn btn-outline-secondary btn-sm py-0 px-2">DOCX</a>
          <a href="${PMI.url('/ai/messages/' + res.message_id + '/export?format=pdf')}" target="_blank" class="btn btn-outline-secondary btn-sm py-0 px-2">PDF</a>
          <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2 btn-archive-msg" data-id="${res.message_id}">Simpan Arsip</button>
          <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2 btn-task-msg" data-id="${res.message_id}">Buat Tugas</button>
        </div>`);
      bindMessageActions(loadDiv);
    }
    box.scrollTop = box.scrollHeight;
  });
});
</script>
