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

<!-- Config Card: Grup WA Tujuan, Personil Posko Piket & Link Form -->
<form method="POST" action="<?= e(url('/layanan-mj/config')) ?>" class="row g-3 mb-4">
  <?= csrf_field() ?>
  <input type="hidden" name="piket_form_submitted" value="1">
  <div class="col-lg-7">
    <div class="card-enterprise p-3 h-100">
      <h6 class="fw-bold mb-2"><i class="fa-brands fa-whatsapp text-success me-2"></i>Grup WA Layanan MJ &amp; Personil Posko Piket</h6>
      <div class="row g-2 mb-3">
        <div class="col-md-7">
          <label class="form-label small fw-semibold mb-1">Grup WA Tujuan Layanan MJ (Auto-Share)</label>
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
        <div class="col-md-5">
          <label class="form-label small fw-semibold mb-1">Atau JID Grup Manual</label>
          <input type="text" name="mj_wa_group_jid_custom" class="form-control form-control-sm" placeholder="120363xxxx@g.us">
        </div>
      </div>

      <div class="border-top pt-2 mb-2">
        <label class="form-label small fw-semibold text-danger mb-1"><i class="fa-solid fa-user-shield me-1"></i>Personil Posko yang Piket (Otomatis Dikirimi WA Konfirmasi Kesediaan)</label>
        <div class="border rounded p-2 bg-body-tertiary" style="max-height:145px;overflow:auto;">
          <div class="row g-1">
            <?php
              $selIds = $piketConfig['employee_ids'] ?? [];
              foreach (($staffList ?? []) as $st):
            ?>
              <div class="col-md-6">
                <label class="form-check small mb-0">
                  <input class="form-check-input" type="checkbox" name="piket_employee_ids[]" value="<?= (int) $st['id'] ?>" <?= in_array((int) $st['id'], $selIds, true) ? 'checked' : '' ?>>
                  <span class="fw-semibold"><?= e($st['name']) ?></span>
                  <?php if (($st['person_type'] ?? '') === 'relawan'): ?>
                    <span class="badge bg-success-subtle text-success" style="font-size:0.65rem;">Relawan</span>
                  <?php endif; ?>
                  <span class="text-muted" style="font-size:0.72rem;">(<?= e($st['phone_wa']) ?>)</span>
                </label>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>

      <div class="row g-2 align-items-end">
        <div class="col-md-9">
          <label class="form-label small fw-semibold mb-1">Nomor WA Personil Piket Tambahan (opsional, pisahkan koma/baris)</label>
          <input type="text" name="piket_extra_phones" class="form-control form-control-sm" value="<?= e($piketConfig['extra_phones'] ?? '') ?>" placeholder="cth: Budi: 08123456789, Andi: 08567891234">
        </div>
        <div class="col-md-3">
          <button type="submit" class="btn btn-pmi btn-sm w-100"><i class="fa-solid fa-floppy-disk me-1"></i>Simpan</button>
        </div>
      </div>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="card-enterprise p-3 h-100">
      <h6 class="fw-bold mb-2"><i class="fa-solid fa-link text-primary me-2"></i>Link Form Publik &amp; Alur Otomatis</h6>
      <div class="input-group input-group-sm mb-2">
        <input type="text" id="mjPublicLinkInput" class="form-control" value="<?= e($publicFormUrl) ?>" readonly>
        <button type="button" class="btn btn-outline-secondary" onclick="navigator.clipboard.writeText(document.getElementById('mjPublicLinkInput').value); PMI.toast('success','Link form berhasil disalin!');">Salin</button>
      </div>
      <ol class="small text-muted ps-3 mb-0">
        <li>Warga chat <code>layanan mobil jenazah</code> di WA → Bot balas link form ini.</li>
        <li>Warga mengisi data + <strong>upload foto KTP Pemohon</strong>.</li>
        <li>Sistem otomatis share ke <strong>Grup WA Layanan MJ</strong> + japri <strong>Personil Posko yang Piket</strong>.</li>
        <li>Personil piket klik tombol <strong>Saya Bersedia Menjadi Petugas</strong> → otomatis diumumkan di Grup WA MJ!</li>
      </ol>
    </div>
  </div>
</form>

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
            <th>Pemohon &amp; KTP</th>
            <th>Jenazah &amp; Rute</th>
            <th>Jadwal</th>
            <th>Petugas Posko</th>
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
              <?php if (!empty($r['applicant_ktp_path'])): ?>
                <a href="<?= e(url('/' . ltrim((string) $r['applicant_ktp_path'], '/'))) ?>" target="_blank" rel="noopener" class="badge bg-info-subtle text-dark text-decoration-none mt-1"><i class="fa-regular fa-id-card me-1"></i>Lihat KTP</a>
              <?php endif; ?>
            </td>
            <td class="small">
              <div class="fw-semibold"><?= e($r['deceased_name']) ?></div>
              <div class="text-muted" style="font-size:0.74rem;">
                <i class="fa-solid fa-location-dot text-danger"></i> <?= e($r['pickup_location']) ?> &rarr; <strong><?= e($r['destination_location']) ?></strong>
              </div>
              <div class="mt-1">
                <?php if (($r['service_area'] ?? 'dalam_kota') === 'luar_kota'): ?>
                  <span class="badge bg-danger-subtle text-danger" style="font-size:0.7rem;">Luar Kota: Rp <?= number_format((int) ($r['total_cost'] ?? 0), 0, ',', '.') ?></span>
                <?php else: ?>
                  <span class="badge bg-success-subtle text-success" style="font-size:0.7rem;">Dalam Kota: GRATIS</span>
                <?php endif; ?>
              </div>
            </td>
            <td class="small text-nowrap">
              <?= e(format_date_id($r['delivery_date'])) ?>
              <?= $r['delivery_time'] ? '<div class="text-muted">' . e($r['delivery_time']) . '</div>' : '' ?>
            </td>
            <td class="small">
              <?php if (!empty($r['assigned_officer_name'])): ?>
                <div class="fw-semibold text-success"><i class="fa-solid fa-user-check me-1"></i><?= e($r['assigned_officer_name']) ?></div>
                <div class="text-muted" style="font-size:0.72rem;"><?= e($r['assigned_officer_phone'] ?? '') ?></div>
              <?php else: ?>
                <span class="badge bg-warning-subtle text-dark">Menunggu Petugas</span>
                <div class="text-muted" style="font-size:0.7rem;">
                  Grup: <?= !empty($r['wa_group_sent']) ? 'OK' : 'Belum' ?> &bull; Piket: <?= (int) ($r['piket_notified_count'] ?? 0) ?> org
                </div>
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
                <button type="submit" class="btn btn-outline-success btn-sm py-0 px-2" title="Kirim / Kirim Ulang ke Grup WA Layanan MJ &amp; Piket"><i class="fa-brands fa-whatsapp"></i></button>
              </form>
              <form method="POST" action="<?= e(url('/layanan-mj/' . $r['id'] . '/delete')) ?>" class="d-inline" data-confirm-delete="Hapus permintaan Mobil Jenazah <?= e($r['request_code']) ?> ini?">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2" title="Hapus Permintaan"><i class="fa-solid fa-trash"></i></button>
              </form>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
