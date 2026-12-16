<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <div>
    <h4 class="fw-bold mb-1"><i class="fa-solid fa-truck-medical text-danger me-2"></i>Layanan Mobil Jenazah (MJ)</h4>
    <p class="text-muted small mb-0">Kelola permintaan Mobil Jenazah dari formulir publik &amp; auto-share otomatis ke Grup WhatsApp Layanan MJ</p>
  </div>
  <div class="d-flex gap-2">
    <a href="<?= e($publicFormUrl) ?>" target="_blank" rel="noopener" class="btn btn-pmi btn-sm"><i class="fa-solid fa-arrow-up-right-from-square me-1"></i>Buka Form Publik MJ</a>
  </div>
</div>

<!-- KPI Row -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3"><div class="card-enterprise p-3"><div class="kpi-label">Total Permintaan</div><div class="kpi-value"><?= (int) ($counts['total'] ?? 0) ?></div></div></div>
  <div class="col-6 col-md-3"><div class="card-enterprise p-3"><div class="kpi-label">Menunggu (Pending)</div><div class="kpi-value text-warning"><?= (int) ($counts['pending'] ?? 0) ?></div></div></div>
  <div class="col-6 col-md-3"><div class="card-enterprise p-3"><div class="kpi-label">Dalam Penanganan</div><div class="kpi-value text-primary"><?= (int) ($counts['dispatched'] ?? 0) ?></div></div></div>
  <div class="col-6 col-md-3"><div class="card-enterprise p-3"><div class="kpi-label">Selesai</div><div class="kpi-value text-success"><?= (int) ($counts['completed'] ?? 0) ?></div></div></div>
</div>

<!-- Config Card: Grup WA Tujuan & Link Form -->
<div class="row g-3 mb-4">
  <div class="col-lg-7">
    <form method="POST" action="<?= e(url('/layanan-mj/config')) ?>" class="card-enterprise p-3 h-100">
      <?= csrf_field() ?>
      <h6 class="fw-bold mb-2"><i class="fa-brands fa-whatsapp text-success me-2"></i>Grup WhatsApp Tujuan Layanan MJ (Auto-Share)</h6>
      <div class="row g-2 align-items-end">
        <div class="col-md-6">
          <label class="form-label small fw-semibold mb-1">Pilih dari Grup WA yang Diikuti Bot</label>
          <select name="mj_wa_group_jid" class="form-select form-select-sm">
            <option value="">-- Pilih Grup WA Layanan MJ --</option>
            <?php
              $foundCur = false;
              foreach (($waGroups ?? []) as $wg):
                if ($wg['jid'] === $targetGroupJid) $foundCur = true;
            ?>
              <option value="<?= e($wg['jid']) ?>" <?= $targetGroupJid === $wg['jid'] ? 'selected' : '' ?>><?= e($wg['name']) ?> (<?= e($wg['jid']) ?>)</option>
            <?php endforeach; ?>
            <?php if ($targetGroupJid !== '' && !$foundCur): ?>
              <option value="<?= e($targetGroupJid) ?>" selected><?= e($targetGroupJid) ?></option>
            <?php endif; ?>
          </select>
        </div>
        <div class="col-md-4">
          <label class="form-label small fw-semibold mb-1">Atau Isi JID Grup Manual</label>
          <input type="text" name="mj_wa_group_jid_custom" class="form-control form-control-sm" placeholder="120363xxxx@g.us">
        </div>
        <div class="col-md-2">
          <button type="submit" class="btn btn-pmi btn-sm w-100">Simpan</button>
        </div>
      </div>
      <div class="form-text small mt-1">
        Setiap kali pemohon mengirim formulir publik, data langsung di-share otomatis ke grup ini.
        Jika grup belum muncul di dropdown, klik <strong>Sync Grup WA Bot</strong> di menu WhatsApp AI Chatbot.
      </div>
    </form>
  </div>

  <div class="col-lg-5">
    <div class="card-enterprise p-3 h-100">
      <h6 class="fw-bold mb-2"><i class="fa-solid fa-link text-primary me-2"></i>Link Form Publik &amp; Chatbot WA</h6>
      <div class="input-group input-group-sm mb-2">
        <input type="text" id="mjPublicLinkInput" class="form-control" value="<?= e($publicFormUrl) ?>" readonly>
        <button type="button" class="btn btn-outline-secondary" onclick="navigator.clipboard.writeText(document.getElementById('mjPublicLinkInput').value); PMI.toast('success','Link form berhasil disalin!');">Salin</button>
      </div>
      <div class="small text-muted">
        Di WhatsApp, pengguna cukup mengetik <code>layanan mobil jenazah</code> atau <code>PMI layanan MJ</code> — bot akan otomatis membalas link formulir di atas.
      </div>
    </div>
  </div>
</div>

<!-- Requests Table -->
<div class="card-enterprise p-3">
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <h6 class="fw-bold mb-0">Daftar Permintaan Mobil Jenazah</h6>
    <form method="GET" action="<?= e(url('/layanan-mj')) ?>" class="d-flex gap-2">
      <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
        <option value="">Semua Status</option>
        <?php foreach (['pending'=>'Pending','confirmed'=>'Dikonfirmasi','dispatched'=>'Unit Berangkat','completed'=>'Selesai','cancelled'=>'Dibatalkan'] as $sk=>$sl): ?>
          <option value="<?= $sk ?>" <?= $statusFilter === $sk ? 'selected' : '' ?>><?= $sl ?></option>
        <?php endforeach; ?>
      </select>
    </form>
  </div>

  <?php if (empty($requests)): ?>
    <div class="empty-state py-4"><i class="fa-solid fa-truck-medical"></i><div class="small">Belum ada permintaan Mobil Jenazah masuk.</div></div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-sm table-hover align-middle mb-0">
        <thead>
          <tr>
            <th>Kode &amp; Waktu</th>
            <th>Pemohon</th>
            <th>Jenazah &amp; Rute</th>
            <th>Jadwal</th>
            <th>Share Grup WA</th>
            <th>Status</th>
            <th class="text-end">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($requests as $r): ?>
          <tr>
            <td class="small text-nowrap">
              <div class="fw-bold text-danger"><?= e($r['request_code']) ?></div>
              <div class="text-muted" style="font-size:0.72rem;"><?= e(format_date_id($r['created_at'], true)) ?></div>
            </td>
            <td class="small">
              <div class="fw-semibold"><?= e($r['applicant_name']) ?> <span class="text-muted">(<?= e($r['applicant_relation']) ?>)</span></div>
              <div class="text-muted" style="font-size:0.74rem;"><?= e($r['applicant_phone']) ?> &bull; <?= e($r['applicant_address']) ?></div>
            </td>
            <td class="small">
              <div class="fw-semibold"><?= e($r['deceased_name']) ?></div>
              <div class="text-muted" style="font-size:0.74rem;">
                <i class="fa-solid fa-location-dot text-danger"></i> <?= e($r['pickup_location']) ?> &rarr; <strong><?= e($r['destination_location']) ?></strong>
              </div>
            </td>
            <td class="small text-nowrap">
              <?= e(format_date_id($r['delivery_date'])) ?>
              <?= $r['delivery_time'] ? '<div class="text-muted">' . e($r['delivery_time']) . '</div>' : '' ?>
            </td>
            <td class="small">
              <?php if (!empty($r['wa_group_sent'])): ?>
                <span class="badge bg-success-subtle text-success"><i class="fa-brands fa-whatsapp me-1"></i>Terkirim</span>
              <?php else: ?>
                <span class="badge bg-warning-subtle text-dark" title="<?= e($r['wa_send_error'] ?? '') ?>">Belum Terkirim</span>
              <?php endif; ?>
            </td>
            <td>
              <form method="POST" action="<?= e(url('/layanan-mj/' . $r['id'] . '/status')) ?>" class="d-inline">
                <?= csrf_field() ?>
                <select name="status" class="form-select form-select-sm" style="width:130px;" onchange="this.form.submit()">
                  <?php foreach (['pending'=>'Pending','confirmed'=>'Dikonfirmasi','dispatched'=>'Berangkat','completed'=>'Selesai','cancelled'=>'Batal'] as $sk=>$sl): ?>
                    <option value="<?= $sk ?>" <?= $r['status'] === $sk ? 'selected' : '' ?>><?= $sl ?></option>
                  <?php endforeach; ?>
                </select>
              </form>
            </td>
            <td class="text-end text-nowrap">
              <form method="POST" action="<?= e(url('/layanan-mj/' . $r['id'] . '/resend')) ?>" class="d-inline">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-outline-success btn-sm py-0 px-2" title="Kirim / Kirim Ulang ke Grup WA Layanan MJ"><i class="fa-brands fa-whatsapp"></i></button>
              </form>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
