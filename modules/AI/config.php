<div class="d-flex justify-content-between align-items-center mb-4">
  <div>
    <h4 class="fw-bold mb-1">AI Gateway &amp; Model Configuration</h4>
    <p class="text-muted small mb-0">Kelola provider AI (Gemini, OpenAI, OpenAI-Compatible, Local Ollama), fallback otomatis, dan pengaturan tiap AI Staff</p>
  </div>
</div>

<!-- Providers -->
<div class="card-enterprise p-4 mb-4">
  <h6 class="fw-bold mb-3"><i class="fa-solid fa-plug-circle-bolt text-primary me-2"></i>AI Providers (API Key Terenkripsi AES-256 — Tidak Pernah Dikirim ke Browser)</h6>
  <div class="table-responsive mb-3">
    <table class="table table-hover align-middle">
      <thead><tr><th>Provider</th><th>Driver</th><th>Endpoint</th><th>API Key</th><th>Prioritas</th><th>Status Uji</th><th class="text-end">Aksi</th></tr></thead>
      <tbody>
        <?php foreach ($providers as $p): ?>
        <tr>
          <td class="fw-semibold"><?= e($p['name']) ?> <?= $p['is_default'] ? '<span class="badge bg-primary">Default</span>' : '' ?></td>
          <td><code><?= e($p['driver']) ?></code></td>
          <td class="small text-muted"><?= e($p['api_endpoint']) ?></td>
          <td><?= $p['has_key'] ? '<span class="badge bg-success-subtle text-success">Tersimpan</span>' : '<span class="badge bg-warning-subtle text-warning">Belum diisi / via .env</span>' ?></td>
          <td>#<?= (int) $p['priority'] ?></td>
          <td class="small"><?= e($p['last_test_status'] ?: 'Belum diuji') ?></td>
          <td class="text-end text-nowrap">
            <button type="button" class="btn btn-outline-danger btn-sm btn-edit-provider me-1"
              data-id="<?= (int) $p['id'] ?>"
              data-name="<?= e($p['name']) ?>"
              data-driver="<?= e($p['driver']) ?>"
              data-endpoint="<?= e($p['api_endpoint']) ?>"
              data-priority="<?= (int) $p['priority'] ?>"
              data-active="<?= (int) $p['is_active'] ?>"
              data-default="<?= (int) $p['is_default'] ?>">Isi API Key</button>
            <button type="button" class="btn btn-outline-primary btn-sm btn-test-provider" data-id="<?= (int) $p['id'] ?>">Uji Koneksi</button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <form method="POST" action="<?= e(url('/system/ai-config/provider')) ?>" id="providerForm" class="border rounded p-3 bg-body-tertiary">
    <?= csrf_field() ?>
    <div class="fw-semibold small mb-2">Tambah / Perbarui AI Provider &amp; API Key</div>
    <div class="row g-2">
      <div class="col-md-3">
        <select name="id" id="provId" class="form-select form-select-sm">
          <option value="0">+ Provider Baru</option>
          <?php foreach ($providers as $p): ?>
            <option value="<?= (int) $p['id'] ?>"
              data-name="<?= e($p['name']) ?>"
              data-driver="<?= e($p['driver']) ?>"
              data-endpoint="<?= e($p['api_endpoint']) ?>"
              data-priority="<?= (int) $p['priority'] ?>"
              data-active="<?= (int) $p['is_active'] ?>"
              data-default="<?= (int) $p['is_default'] ?>">Edit: <?= e($p['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-3"><input type="text" name="name" id="provName" class="form-control form-control-sm" placeholder="Nama Provider" required></div>
      <div class="col-md-2">
        <select name="driver" id="provDriver" class="form-select form-select-sm">
          <option value="gemini">Gemini API</option>
          <option value="openai">OpenAI API</option>
          <option value="openai_compatible">OpenAI-Compatible</option>
          <option value="local">Local AI (Ollama)</option>
        </select>
      </div>
      <div class="col-md-4"><input type="url" name="api_endpoint" id="provEndpoint" class="form-control form-control-sm" placeholder="https://generativelanguage.googleapis.com/v1beta" required></div>
      <div class="col-md-4"><input type="password" name="api_key" id="provApiKey" class="form-control form-control-sm" placeholder="Tempel API Key di sini (kosongkan jika tidak diubah)"></div>
      <div class="col-md-2"><input type="number" name="priority" id="provPriority" class="form-control form-control-sm" value="1" placeholder="Prioritas"></div>
      <div class="col-md-3 d-flex align-items-center gap-3">
        <label class="form-check small mb-0"><input class="form-check-input" type="checkbox" name="is_active" id="provActive" checked> Aktif</label>
        <label class="form-check small mb-0"><input class="form-check-input" type="checkbox" name="is_default" id="provDefault"> Default</label>
      </div>
      <div class="col-md-3 text-end"><button type="submit" class="btn btn-ai btn-sm w-100">Simpan Provider</button></div>
    </div>
  </form>
</div>

<!-- Models & Agent Assignment -->
<div class="row g-4 mb-4">
  <div class="col-lg-5">
    <div class="card-enterprise p-4 h-100">
      <h6 class="fw-bold mb-3">Tambah Model AI</h6>
      <form method="POST" action="<?= e(url('/system/ai-config/model')) ?>">
        <?= csrf_field() ?>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Provider</label>
          <select name="provider_id" class="form-select form-select-sm" required>
            <?php foreach ($providers as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e($p['name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="mb-2"><label class="form-label small fw-semibold">Model ID</label><input type="text" name="model_id" class="form-control form-control-sm" placeholder="cth: gemini-3.5-flash-lite" required></div>
        <div class="mb-2"><label class="form-label small fw-semibold">Display Name</label><input type="text" name="display_name" class="form-control form-control-sm" placeholder="cth: Gemini 3.5 Flash Lite" required></div>
        <div class="mb-3"><label class="form-label small fw-semibold">Max Tokens</label><input type="number" name="max_tokens" class="form-control form-control-sm" value="4096"></div>
        <button type="submit" class="btn btn-pmi btn-sm">Tambah Model</button>
      </form>
    </div>
  </div>
  <div class="col-lg-7">
    <div class="card-enterprise p-4 h-100">
      <h6 class="fw-bold mb-3">Ringkasan Penggunaan Token &amp; Estimasi Biaya</h6>
      <?php if (empty($usageSummary)): ?>
        <p class="small text-muted mb-0">Belum ada catatan penggunaan AI.</p>
      <?php else: ?>
        <table class="table table-sm mb-0">
          <thead><tr><th>AI Staff</th><th>Total Panggilan</th><th>Total Token</th><th>Est. Biaya (USD)</th></tr></thead>
          <tbody>
            <?php foreach ($usageSummary as $u): ?>
              <tr>
                <td><?= e($u['agent_name'] ?: 'General AI') ?></td>
                <td><?= (int) $u['total_calls'] ?></td>
                <td><?= number_format((int) $u['tokens']) ?></td>
                <td>$<?= number_format((float) $u['cost'], 4) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- AI Agents System Prompt & Model Config -->
<div class="card-enterprise p-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <h6 class="fw-bold mb-0">Pengaturan &amp; Kustomisasi AI Staff Dinamis (<?= count($agents) ?> Agen)</h6>
    <button type="button" class="btn btn-pmi btn-sm" data-bs-toggle="modal" data-bs-target="#addAgentModal"><i class="fa-solid fa-plus me-1"></i>Tambah AI Staff Baru</button>
  </div>
  <div class="accordion" id="agentsAccordion">
    <?php foreach ($agents as $ag): if (empty($ag['is_active'])) continue; ?>
      <div class="accordion-item">
        <h2 class="accordion-header">
          <button class="accordion-button collapsed py-2" type="button" data-bs-toggle="collapse" data-bs-target="#agCol<?= (int) $ag['id'] ?>">
            <i class="fa-solid <?= e($ag['avatar_icon']) ?> me-2" style="color:<?= e($ag['accent_color']) ?>"></i>
            <strong><?= e($ag['name']) ?></strong> <span class="text-muted small ms-2">— <?= e($ag['role_title']) ?></span>
          </button>
        </h2>
        <div id="agCol<?= (int) $ag['id'] ?>" class="accordion-collapse collapse" data-bs-parent="#agentsAccordion">
          <form method="POST" action="<?= e(url('/system/ai-config/agent/' . $ag['id'])) ?>" class="accordion-body">
            <?= csrf_field() ?>
            <div class="row g-2 mb-2">
              <div class="col-md-6"><label class="form-label small fw-semibold">Nama AI Staff</label><input type="text" name="name" class="form-control form-control-sm" value="<?= e($ag['name']) ?>" required></div>
              <div class="col-md-6"><label class="form-label small fw-semibold">Jabatan / Spesialisasi</label><input type="text" name="role_title" class="form-control form-control-sm" value="<?= e($ag['role_title']) ?>" required></div>
            </div>
            <div class="row g-2 mb-2">
              <div class="col-md-5">
                <label class="form-label small fw-semibold">Model AI</label>
                <select name="model_id" class="form-select form-select-sm">
                  <option value="0">Gunakan Default Gateway</option>
                  <?php foreach ($models as $m): ?>
                    <option value="<?= (int) $m['id'] ?>" <?= (int) $ag['model_id'] === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['display_name']) ?> (<?= e($m['provider_name']) ?>)</option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="col-md-2"><label class="form-label small fw-semibold">Temperature</label><input type="number" step="0.05" min="0" max="1.5" name="temperature" class="form-control form-control-sm" value="<?= e($ag['temperature']) ?>"></div>
              <div class="col-md-2"><label class="form-label small fw-semibold">Max Tokens</label><input type="number" name="max_tokens" class="form-control form-control-sm" value="<?= (int) $ag['max_tokens'] ?>"></div>
              <div class="col-md-3">
                <label class="form-label small fw-semibold">Status</label>
                <select name="status" class="form-select form-select-sm">
                  <?php foreach (['online', 'busy', 'maintenance', 'disabled'] as $st): ?>
                    <option value="<?= $st ?>" <?= $ag['status'] === $st ? 'selected' : '' ?>><?= strtoupper($st) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>
            <div class="mb-2">
              <label class="form-label small fw-semibold">System Prompt</label>
              <textarea name="system_prompt" rows="4" class="form-control form-control-sm"><?= e($ag['system_prompt']) ?></textarea>
            </div>
            <div class="d-flex justify-content-between">
              <button type="submit" class="btn btn-ai btn-sm">Simpan Konfigurasi <?= e($ag['name']) ?></button>
              <button type="submit" formaction="<?= e(url('/system/ai-config/agent/' . $ag['id'] . '/delete')) ?>" class="btn btn-outline-danger btn-sm" onclick="return confirm('Nonaktifkan AI Staff ini?')">Nonaktifkan</button>
            </div>
          </form>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<!-- Modal Add Custom AI Staff -->
<div class="modal fade" id="addAgentModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form method="POST" action="<?= e(url('/system/ai-config/agent')) ?>" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header"><h6 class="modal-title fw-bold">Tambah AI Staff Baru (Kustom untuk Divisi/Kantor Mana Saja)</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="row g-2 mb-2">
          <div class="col-md-6"><label class="form-label small fw-semibold">Nama AI Staff *</label><input type="text" name="name" class="form-control" placeholder="cth: AI Finance Analyst / AI HR Assistant" required></div>
          <div class="col-md-6"><label class="form-label small fw-semibold">Jabatan / Spesialisasi *</label><input type="text" name="role_title" class="form-control" placeholder="cth: Analis Keuangan & Anggaran" required></div>
        </div>
        <div class="mb-2"><label class="form-label small fw-semibold">Deskripsi Singkat</label><input type="text" name="description" class="form-control form-control-sm" placeholder="Tugas utama AI Staff ini..."></div>
        <div class="row g-2 mb-2">
          <div class="col-md-4"><label class="form-label small fw-semibold">Ikon FontAwesome</label>
            <select name="avatar_icon" class="form-select form-select-sm">
              <option value="fa-robot">Robot (fa-robot)</option>
              <option value="fa-coins">Keuangan (fa-coins)</option>
              <option value="fa-scale-balanced">Hukum / Legal (fa-scale-balanced)</option>
              <option value="fa-users-gear">SDM / HR (fa-users-gear)</option>
              <option value="fa-headset">Layanan / CS (fa-headset)</option>
              <option value="fa-briefcase-medical">Medis / UDD (fa-briefcase-medical)</option>
              <option value="fa-truck-fast">Logistik (fa-truck-fast)</option>
              <option value="fa-chart-column">Data / Analis (fa-chart-column)</option>
            </select>
          </div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Warna Aksen</label><input type="color" name="accent_color" class="form-control form-control-color form-control-sm w-100" value="#2563EB"></div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Model AI</label>
            <select name="model_id" class="form-select form-select-sm">
              <option value="0">Default Gateway</option>
              <?php foreach ($models as $m): ?><option value="<?= (int) $m['id'] ?>"><?= e($m['display_name']) ?></option><?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="mb-2"><label class="form-label small fw-semibold">System Prompt (Instruksi Kerja AI) *</label><textarea name="system_prompt" rows="4" class="form-control" placeholder="Anda adalah asisten AI profesional untuk bagian... Tugas Anda adalah..." required></textarea></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-pmi">Buat AI Staff</button></div>
    </form>
  </div>
</div>

<script>
function fillProviderForm(d) {
  document.getElementById('provId').value = d.id || '0';
  document.getElementById('provName').value = d.name || '';
  document.getElementById('provDriver').value = d.driver || 'gemini';
  document.getElementById('provEndpoint').value = d.endpoint || '';
  document.getElementById('provPriority').value = d.priority || '1';
  document.getElementById('provActive').checked = String(d.active) !== '0';
  document.getElementById('provDefault').checked = String(d.default) === '1';
  const keyInput = document.getElementById('provApiKey');
  keyInput.value = '';
  document.getElementById('providerForm').scrollIntoView({ behavior: 'smooth', block: 'center' });
  keyInput.focus();
}

document.querySelectorAll('.btn-edit-provider').forEach(btn => {
  btn.addEventListener('click', function () {
    fillProviderForm(this.dataset);
  });
});

document.getElementById('provId')?.addEventListener('change', function () {
  const opt = this.options[this.selectedIndex];
  if (this.value === '0') {
    fillProviderForm({ id: '0', name: '', driver: 'gemini', endpoint: '', priority: '1', active: '1', default: '0' });
  } else {
    fillProviderForm({
      id: this.value,
      name: opt.dataset.name,
      driver: opt.dataset.driver,
      endpoint: opt.dataset.endpoint,
      priority: opt.dataset.priority,
      active: opt.dataset.active,
      default: opt.dataset.default
    });
  }
});

document.querySelectorAll('.btn-test-provider').forEach(btn => {
  btn.addEventListener('click', async function () {
    this.disabled = true;
    this.textContent = 'Menguji...';
    const res = await PMI.api('/api/system/ai-config/provider/' + this.dataset.id + '/test', { method: 'POST' });
    PMI.toast(res.success ? 'success' : 'error', res.message || 'Selesai');
    this.disabled = false;
    this.textContent = 'Uji Koneksi';
  });
});
</script>
