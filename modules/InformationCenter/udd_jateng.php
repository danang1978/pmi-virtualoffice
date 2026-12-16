<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <div>
    <h4 class="fw-bold mb-1"><i class="fa-solid fa-droplet text-danger me-2"></i>Data UDD PMI Se-Jawa Tengah</h4>
    <p class="text-muted small mb-0">
      Stok Darah, Jadwal Mobile Unit (MU), dan Alamat UDD tersinkron otomatis dari
      <a href="<?= e($portalUrl) ?>" target="_blank" rel="noopener"><?= e($portalUrl) ?></a>
      <?php if (!empty($totals['last_sync'])): ?>
        &bull; Sync terakhir: <strong><?= e(format_date_id($totals['last_sync'], true)) ?></strong>
      <?php endif; ?>
    </p>
  </div>
  <div class="d-flex gap-2">
    <form method="POST" action="<?= e(url('/udd-jateng/sync')) ?>" class="d-inline">
      <?= csrf_field() ?>
      <button type="submit" class="btn btn-pmi btn-sm"><i class="fa-solid fa-rotate me-1"></i>Sync dari udd.pmi-jateng.or.id</button>
    </form>
  </div>
</div>

<!-- KPI Summary -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-2">
    <div class="card-enterprise p-3">
      <div class="kpi-label">Total UDD Jateng</div>
      <div class="kpi-value text-dark"><?= (int) ($totals['total_udd'] ?? 0) ?></div>
    </div>
  </div>
  <div class="col-6 col-md-2">
    <div class="card-enterprise p-3">
      <div class="kpi-label">Golongan A</div>
      <div class="kpi-value text-danger"><?= number_format((int) ($totals['sum_a'] ?? 0)) ?></div>
    </div>
  </div>
  <div class="col-6 col-md-2">
    <div class="card-enterprise p-3">
      <div class="kpi-label">Golongan B</div>
      <div class="kpi-value text-primary"><?= number_format((int) ($totals['sum_b'] ?? 0)) ?></div>
    </div>
  </div>
  <div class="col-6 col-md-2">
    <div class="card-enterprise p-3">
      <div class="kpi-label">Golongan AB</div>
      <div class="kpi-value text-warning"><?= number_format((int) ($totals['sum_ab'] ?? 0)) ?></div>
    </div>
  </div>
  <div class="col-6 col-md-2">
    <div class="card-enterprise p-3">
      <div class="kpi-label">Golongan O</div>
      <div class="kpi-value text-success"><?= number_format((int) ($totals['sum_o'] ?? 0)) ?></div>
    </div>
  </div>
  <div class="col-6 col-md-2">
    <div class="card-enterprise p-3">
      <div class="kpi-label">Jadwal MU (<?= e(date('d/m', strtotime((string) $muDate))) ?>)</div>
      <div class="kpi-value text-info"><?= count($mobileUnits) ?></div>
    </div>
  </div>
</div>

<!-- Search Filter -->
<form method="GET" action="<?= e(url('/udd-jateng')) ?>" class="card-enterprise p-3 mb-3">
  <div class="row g-2 align-items-center">
    <div class="col-md-8">
      <input type="search" name="q" class="form-control form-control-sm" value="<?= e($q) ?>" placeholder="Cari Kabupaten/Kota, nama UDD, lokasi Mobile Unit, atau alamat...">
    </div>
    <div class="col-md-2">
      <button type="submit" class="btn btn-outline-danger btn-sm w-100"><i class="fa-solid fa-magnifying-glass me-1"></i>Cari</button>
    </div>
    <div class="col-md-2">
      <a href="<?= e(url('/udd-jateng')) ?>" class="btn btn-outline-secondary btn-sm w-100">Reset</a>
    </div>
  </div>
</form>

<!-- Tabs -->
<ul class="nav nav-tabs mb-3" role="tablist">
  <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabUddStock" type="button"><i class="fa-solid fa-droplet text-danger me-1"></i>Stok Darah (<?= count($units) ?>)</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabUddMu" type="button"><i class="fa-solid fa-truck-medical text-primary me-1"></i>Jadwal Mobile Unit (<?= count($mobileUnits) ?>)</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabUddAddr" type="button"><i class="fa-solid fa-location-dot text-success me-1"></i>Alamat &amp; Kontak UDD (<?= count($units) ?>)</button></li>
</ul>

<div class="tab-content">
  <!-- TAB 1: STOK DARAH -->
  <div class="tab-pane fade show active" id="tabUddStock">
    <div class="card-enterprise p-3">
      <?php if (empty($units)): ?>
        <div class="empty-state py-4"><i class="fa-solid fa-droplet"></i><div class="small">Belum ada data stok darah. Klik tombol <strong>Sync dari udd.pmi-jateng.or.id</strong> di atas.</div></div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-sm table-hover align-middle mb-0">
            <thead>
              <tr>
                <th>#</th>
                <th>UDD PMI Kab/Kota</th>
                <th class="text-center">Gol. A</th>
                <th class="text-center">Gol. B</th>
                <th class="text-center">Gol. AB</th>
                <th class="text-center">Gol. O</th>
                <th class="text-center">Total</th>
                <th>Update Portal UDD</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($units as $i => $u): $tot = (int) $u['stock_a'] + (int) $u['stock_b'] + (int) $u['stock_ab'] + (int) $u['stock_o']; ?>
              <tr>
                <td class="small text-muted"><?= $i + 1 ?></td>
                <td class="fw-semibold small"><?= e($u['name']) ?></td>
                <td class="text-center"><span class="badge bg-danger-subtle text-danger px-2"><?= (int) $u['stock_a'] ?></span></td>
                <td class="text-center"><span class="badge bg-primary-subtle text-primary px-2"><?= (int) $u['stock_b'] ?></span></td>
                <td class="text-center"><span class="badge bg-warning-subtle text-dark px-2"><?= (int) $u['stock_ab'] ?></span></td>
                <td class="text-center"><span class="badge bg-success-subtle text-success px-2"><?= (int) $u['stock_o'] ?></span></td>
                <td class="text-center fw-bold small"><?= number_format($tot) ?></td>
                <td class="small text-muted text-nowrap"><?= e($u['stock_updated_at'] ?: '-') ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- TAB 2: JADWAL MOBILE UNIT -->
  <div class="tab-pane fade" id="tabUddMu">
    <div class="card-enterprise p-3">
      <?php if (empty($mobileUnits)): ?>
        <div class="empty-state py-4"><i class="fa-solid fa-truck-medical"></i><div class="small">Belum ada jadwal Mobile Unit untuk tanggal <?= e(format_date_id($muDate)) ?>.</div></div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-sm table-hover align-middle mb-0">
            <thead>
              <tr>
                <th>#</th>
                <th>UDD PMI</th>
                <th>Tempat Kegiatan</th>
                <th>Alamat</th>
                <th class="text-center">Jam</th>
                <th class="text-center">Peruntukan</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($mobileUnits as $i => $mu): ?>
              <tr>
                <td class="small text-muted"><?= $i + 1 ?></td>
                <td class="small fw-semibold"><?= e($mu['udd_name']) ?></td>
                <td class="small">
                  <div class="fw-semibold"><?= e($mu['place_name']) ?></div>
                  <?php if (!empty($mu['maps_url'])): ?>
                    <a href="<?= e($mu['maps_url']) ?>" target="_blank" rel="noopener" class="text-decoration-none" style="font-size:0.74rem;"><i class="fa-solid fa-map-location-dot text-danger me-1"></i>Buka Google Maps</a>
                  <?php endif; ?>
                </td>
                <td class="small text-muted"><?= e($mu['address'] ?: '-') ?></td>
                <td class="small text-center text-nowrap"><?= e(trim(($mu['start_time'] ?: '') . ' - ' . ($mu['end_time'] ?: ''), ' -')) ?></td>
                <td class="text-center">
                  <span class="badge bg-<?= strtolower((string) $mu['audience']) === 'umum' ? 'success' : 'secondary' ?>"><?= e($mu['audience']) ?></span>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- TAB 3: ALAMAT & KONTAK UDD -->
  <div class="tab-pane fade" id="tabUddAddr">
    <div class="card-enterprise p-3">
      <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
          <thead>
            <tr>
              <th>#</th>
              <th>Nama UDD PMI</th>
              <th>Alamat</th>
              <th>No. Telepon</th>
              <th>Email</th>
              <th class="text-end">Peta</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($units as $i => $u): ?>
            <tr>
              <td class="small text-muted"><?= $i + 1 ?></td>
              <td class="small fw-semibold"><?= e($u['name']) ?></td>
              <td class="small"><?= e($u['address'] ?: '-') ?></td>
              <td class="small text-nowrap"><code><?= e($u['phone'] ?: '-') ?></code></td>
              <td class="small"><?= e($u['email'] ?: '-') ?></td>
              <td class="text-end">
                <?php if (!empty($u['maps_url'])): ?>
                  <a href="<?= e($u['maps_url']) ?>" target="_blank" rel="noopener" class="btn btn-outline-danger btn-sm py-0 px-2"><i class="fa-solid fa-location-dot me-1"></i>Maps</a>
                <?php else: ?>
                  <span class="text-muted small">-</span>
                <?php endif; ?>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<div class="alert alert-light border mt-3 small mb-0">
  <strong><i class="fa-brands fa-whatsapp text-success me-1"></i>Terintegrasi Otomatis dengan WhatsApp Chatbot:</strong>
  Ketik di WA: <code>PMI stok darah</code>, <code>PMI stok darah Semarang</code>, <code>PMI jadwal mobile unit</code>, <code>PMI jadwal donor Banyumas</code>, atau <code>PMI alamat udd Kudus</code>.
  <br>
  <strong>Cron Sinkronisasi Otomatis (aaPanel):</strong> <code>php /www/wwwroot/virtualoffice.pmi-jateng.or.id/cron/sync_udd.php</code> (setiap 30 menit).
</div>
