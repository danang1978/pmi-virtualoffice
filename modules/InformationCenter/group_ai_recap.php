<?php
$sourceJids = $config['source_jids'] ?? [];
$targetJids = $config['target_jids'] ?? [];
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <div>
    <h5 class="fw-bold mb-0"><i class="fa-solid fa-file-lines text-danger me-2"></i>Rekap Laporan Grup WA (AI)</h5>
    <div class="text-muted small">Merangkum informasi kejadian, tautan Instagram, dan laporan posko dari grup WhatsApp pilihan menjadi laporan terstruktur</div>
  </div>
  <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="collapse" data-bs-target="#configPanel">
    <i class="fa-solid fa-sliders me-1"></i>Atur Grup Terpantau &amp; Auto-Rekap
  </button>
</div>

<!-- Pengaturan Grup Terpantau & Auto-Rekap -->
<div class="collapse <?= empty($sourceJids) ? 'show' : '' ?> mb-3" id="configPanel">
  <form method="POST" action="<?= e(url('/group-ai-recap/config')) ?>" class="card-enterprise p-3">
    <?= csrf_field() ?>
    <h6 class="fw-bold mb-3"><i class="fa-brands fa-whatsapp text-success me-2"></i>Pengaturan Grup Sumber &amp; Tujuan Kirim Laporan</h6>
    <div class="row g-3">
      <div class="col-lg-4">
        <label class="form-label small fw-semibold mb-1">Grup WA Sumber Informasi (Bencana / Posko / Infokom)</label>
        <div class="border rounded p-2 bg-body-tertiary" style="max-height:150px;overflow:auto;">
          <?php if (empty($waGroups)): ?>
            <div class="small text-muted py-2 text-center">Belum ada grup WA tersinkron.</div>
          <?php else: ?>
            <?php foreach ($waGroups as $wg): ?>
            <label class="form-check small mb-1" style="cursor:pointer;">
              <input class="form-check-input" type="checkbox" name="source_jids[]" value="<?= e($wg['jid']) ?>" <?= in_array($wg['jid'], $sourceJids, true) ? 'checked' : '' ?>>
              <span class="fw-semibold"><?= e($wg['name']) ?></span>
            </label>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>

      <div class="col-lg-4">
        <label class="form-label small fw-semibold mb-1">Grup WA Tujuan Kirim Laporan</label>
        <div class="border rounded p-2 bg-body-tertiary mb-2" style="max-height:110px;overflow:auto;">
          <?php foreach ($waGroups as $wg): ?>
          <label class="form-check small mb-1" style="cursor:pointer;">
            <input class="form-check-input" type="checkbox" name="target_jids[]" value="<?= e($wg['jid']) ?>" <?= in_array($wg['jid'], $targetJids, true) ? 'checked' : '' ?>>
            <span class="fw-semibold"><?= e($wg['name']) ?></span>
          </label>
          <?php endforeach; ?>
        </div>
        <input type="text" name="target_phones" class="form-control form-control-sm" value="<?= e((string) ($config['target_phones'] ?? '')) ?>" placeholder="Nomor WA Pimpinan (opsional, pisahkan koma)">
      </div>

      <div class="col-lg-4">
        <label class="form-label small fw-semibold mb-1">Jenis Laporan Default</label>
        <select name="default_type" class="form-select form-select-sm mb-2">
          <option value="auto" <?= ($config['default_type'] ?? 'auto') === 'auto' ? 'selected' : '' ?>>Otomatis (Bencana &amp; Posko)</option>
          <option value="bencana" <?= ($config['default_type'] ?? '') === 'bencana' ? 'selected' : '' ?>>Laporan Kejadian &amp; Bencana</option>
          <option value="posko" <?= ($config['default_type'] ?? '') === 'posko' ? 'selected' : '' ?>>Laporan Situasi Posko</option>
        </select>
        <div class="row g-2 align-items-center mb-2">
          <div class="col-7">
            <div class="form-check form-switch mb-0">
              <input class="form-check-input" type="checkbox" name="auto_enabled" id="chkAutoRecapGrp" <?= !empty($config['auto_enabled']) ? 'checked' : '' ?>>
              <label class="form-check-label small fw-semibold" for="chkAutoRecapGrp">Auto-Rekap Harian</label>
            </div>
          </div>
          <div class="col-5">
            <input type="time" name="auto_time" class="form-control form-control-sm" value="<?= e((string) ($config['auto_time'] ?? '18:00')) ?>">
          </div>
        </div>
        <button type="submit" class="btn btn-pmi btn-sm w-100"><i class="fa-solid fa-floppy-disk me-1"></i>Simpan Pengaturan</button>
      </div>
    </div>
  </form>
</div>

<!-- Form Generate Laporan AI -->
<form method="POST" action="<?= e(url('/group-ai-recap/generate')) ?>" class="card-enterprise p-3 mb-3">
  <?= csrf_field() ?>
  <div class="row g-3 align-items-end">
    <div class="col-lg-5">
      <label class="form-label small fw-semibold mb-1">Pilih Grup WA yang Akan Direkap</label>
      <div class="border rounded p-2 bg-body-tertiary" style="max-height:110px;overflow:auto;">
        <?php foreach ($waGroups as $wg): ?>
        <label class="form-check form-check-inline small mb-1" style="cursor:pointer;">
          <input class="form-check-input" type="checkbox" name="source_jids[]" value="<?= e($wg['jid']) ?>" <?= in_array($wg['jid'], $sourceJids, true) ? 'checked' : '' ?>>
          <span><?= e($wg['name']) ?></span>
        </label>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="col-md-2">
      <label class="form-label small fw-semibold mb-1">Dari Tanggal</label>
      <input type="date" name="date_from" class="form-control form-control-sm" value="<?= e(date('Y-m-d')) ?>">
    </div>
    <div class="col-md-2">
      <label class="form-label small fw-semibold mb-1">Sampai Tanggal</label>
      <input type="date" name="date_to" class="form-control form-control-sm" value="<?= e(date('Y-m-d')) ?>">
    </div>
    <div class="col-md-3">
      <label class="form-label small fw-semibold mb-1">Format Laporan</label>
      <div class="input-group input-group-sm">
        <select name="report_type" class="form-select">
          <option value="auto" <?= ($config['default_type'] ?? 'auto') === 'auto' ? 'selected' : '' ?>>Otomatis (Bencana/Posko)</option>
          <option value="bencana" <?= ($config['default_type'] ?? '') === 'bencana' ? 'selected' : '' ?>>Kejadian &amp; Bencana</option>
          <option value="posko" <?= ($config['default_type'] ?? '') === 'posko' ? 'selected' : '' ?>>Laporan Posko</option>
        </select>
        <button type="submit" class="btn btn-pmi fw-semibold"><i class="fa-solid fa-wand-magic-sparkles me-1"></i>Buat Laporan AI</button>
      </div>
    </div>
  </div>
</form>

<div class="row g-3">
  <!-- Editor & Export Laporan Terpilih -->
  <div class="col-lg-7">
    <div class="card-enterprise p-3 h-100">
      <?php if (!$selectedReport): ?>
        <div class="text-center text-muted py-5 small">
          Pilih grup WA sumber dan tanggal di atas, lalu klik <strong>Buat Laporan AI</strong> untuk menyusun laporan kejadian/posko dan tautan Instagram secara otomatis.
        </div>
      <?php else: ?>
        <?php $links = json_decode((string) ($selectedReport['links_json'] ?? '[]'), true) ?: []; ?>
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-2 gap-2">
          <div class="small text-muted">
            Sumber: <strong><?= e($selectedReport['source_group_names']) ?></strong> &bull;
            <?= (int) $selectedReport['message_count'] ?> pesan &bull;
            <span class="badge bg-danger-subtle text-danger"><?= (int) $selectedReport['instagram_links_count'] ?> Link Instagram</span>
          </div>
          <div class="d-flex gap-1">
            <a href="<?= e(url('/group-ai-recap/' . (int) $selectedReport['id'] . '/export-pdf')) ?>" target="_blank" class="btn btn-outline-danger btn-sm py-0 px-2"><i class="fa-solid fa-file-pdf me-1"></i>PDF</a>
            <a href="<?= e(url('/group-ai-recap/' . (int) $selectedReport['id'] . '/export-doc')) ?>" class="btn btn-outline-primary btn-sm py-0 px-2"><i class="fa-solid fa-file-word me-1"></i>Word</a>
          </div>
        </div>

        <form method="POST" action="<?= e(url('/group-ai-recap/' . (int) $selectedReport['id'] . '/update')) ?>">
          <?= csrf_field() ?>
          <input type="text" name="title" class="form-control form-control-sm fw-bold mb-2" value="<?= e($selectedReport['title']) ?>" required>
          <textarea name="report_content" rows="13" class="form-control form-control-sm mb-2" style="line-height:1.55;"><?= e($selectedReport['report_content']) ?></textarea>
          <div class="d-flex justify-content-between align-items-center mb-3">
            <span class="small text-muted">Model: <?= e($selectedReport['model_used'] ?: 'AI Gateway') ?></span>
            <button type="submit" class="btn btn-outline-dark btn-sm"><i class="fa-solid fa-floppy-disk me-1"></i>Simpan Edit</button>
          </div>
        </form>

        <?php if (!empty($links)): ?>
        <div class="p-2 rounded bg-body-tertiary border mb-3">
          <div class="small fw-bold mb-1"><i class="fa-brands fa-instagram text-danger me-1"></i>Tautan Terdeteksi dari Chat Grup (<?= count($links) ?>):</div>
          <div class="d-flex flex-column gap-1" style="max-height:120px;overflow:auto;">
            <?php foreach ($links as $lk): ?>
            <div class="small text-truncate">
              <span class="badge bg-<?= ($lk['platform'] ?? '') === 'instagram' ? 'danger' : 'secondary' ?>"><?= e(strtoupper((string) ($lk['platform'] ?? 'web'))) ?></span>
              <a href="<?= e($lk['url']) ?>" target="_blank" rel="noopener"><?= e($lk['url']) ?></a>
              <span class="text-muted">(<?= e($lk['sender']) ?>)</span>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endif; ?>

        <form method="POST" action="<?= e(url('/group-ai-recap/' . (int) $selectedReport['id'] . '/send-wa')) ?>" class="border-top pt-2">
          <?= csrf_field() ?>
          <div class="small fw-bold mb-1"><i class="fa-brands fa-whatsapp text-success me-1"></i>Kirim Laporan Ini ke Grup / Nomor WA:</div>
          <div class="row g-2 align-items-center">
            <div class="col-md-6">
              <select name="target_jids[]" class="form-select form-select-sm" multiple size="2">
                <?php foreach ($waGroups as $wg): ?>
                  <option value="<?= e($wg['jid']) ?>" <?= in_array($wg['jid'], $targetJids, true) ? 'selected' : '' ?>><?= e($wg['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-4">
              <input type="text" name="manual_target_phones" class="form-control form-control-sm" value="<?= e((string) ($config['target_phones'] ?? '')) ?>" placeholder="No. WA tujuan (opsional)">
            </div>
            <div class="col-md-2 d-grid">
              <button type="submit" class="btn btn-success btn-sm fw-semibold"><i class="fa-brands fa-whatsapp me-1"></i>Kirim</button>
            </div>
          </div>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <!-- Arsip Laporan -->
  <div class="col-lg-5">
    <div class="card-enterprise p-3 h-100">
      <h6 class="fw-bold mb-2"><i class="fa-solid fa-box-archive text-danger me-2"></i>Arsip Laporan Grup AI (<?= count($reports) ?>)</h6>
      <?php if (empty($reports)): ?>
        <div class="small text-muted text-center py-4">Belum ada arsip laporan.</div>
      <?php else: ?>
        <div class="table-responsive" style="max-height:520px;overflow:auto;">
          <table class="table table-sm table-hover align-middle mb-0" style="font-size:0.82rem;">
            <thead><tr><th>Laporan</th><th>IG</th><th class="text-end">Aksi</th></tr></thead>
            <tbody>
              <?php foreach ($reports as $rep): ?>
              <tr class="<?= ($selectedReport && (int) $selectedReport['id'] === (int) $rep['id']) ? 'table-active' : '' ?>">
                <td>
                  <a href="<?= e(url('/group-ai-recap?view=' . (int) $rep['id'])) ?>" class="fw-semibold text-decoration-none text-dark d-block">
                    <?= e(mb_strimwidth((string) $rep['title'], 0, 58, '...')) ?>
                  </a>
                  <div class="text-muted" style="font-size:0.72rem;"><?= e(date('d/m H:i', strtotime((string) $rep['created_at']))) ?> &bull; <?= (int) $rep['message_count'] ?> pesan</div>
                </td>
                <td><span class="badge bg-danger-subtle text-danger"><?= (int) $rep['instagram_links_count'] ?></span></td>
                <td class="text-end text-nowrap">
                  <form method="POST" action="<?= e(url('/group-ai-recap/' . (int) $rep['id'] . '/delete')) ?>" class="d-inline" onsubmit="return confirm('Hapus laporan ini?');">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-1"><i class="fa-solid fa-trash"></i></button>
                  </form>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>
