<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle ?? 'Infografis Posko Nataru PMI Jawa Tengah') ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
  <style>
    :root {
      --pmi-red: #D71920;
      --pmi-dark: #991B1B;
    }
    body {
      background: #eef2f6;
      font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
      color: #0f172a;
      -webkit-print-color-adjust: exact !important;
      print-color-adjust: exact !important;
      margin: 0;
    }
    .toolbar-wrap {
      background: #fff;
      border-bottom: 1px solid #e2e8f0;
      position: sticky;
      top: 0;
      z-index: 1030;
    }
    .infographic-canvas {
      width: 100%;
      max-width: 100%;
      margin: 0;
      background: #fff;
      border-radius: 0;
      box-shadow: none;
      overflow: hidden;
    }
    .hero-banner {
      background: linear-gradient(135deg, #991B1B 0%, #D71920 60%, #EF4444 100%);
      color: #fff;
      padding: 10px 20px;
      position: relative;
      flex-shrink: 0;
    }
    .hero-badge {
      background: rgba(255,255,255,.18);
      border: 1px solid rgba(255,255,255,.32);
      border-radius: 999px;
      padding: 2px 10px;
      font-size: 0.72rem;
      font-weight: 600;
      display: inline-block;
    }
    .infographic-body {
      padding: 10px 16px;
      display: flex;
      flex-direction: column;
      gap: 10px;
    }
    .kpi-grid {
      display: grid;
      grid-template-columns: repeat(6, 1fr);
      gap: 10px;
      flex-shrink: 0;
    }
    .stat-box {
      border-radius: 12px;
      padding: 8px 12px;
      border: 1px solid #e2e8f0;
      background: #f8fafc;
      height: 100%;
    }
    .stat-box .stat-num {
      font-size: 1.45rem;
      font-weight: 800;
      line-height: 1.1;
    }
    .stat-box .stat-lbl {
      font-size: 0.7rem;
      font-weight: 600;
      color: #475569;
      text-transform: uppercase;
      letter-spacing: .03em;
    }
    .stat-box .stat-sub {
      font-size: 0.72rem;
      color: #64748b;
    }
    .panel-box {
      border: 1px solid #e2e8f0;
      border-radius: 12px;
      padding: 10px 12px;
      background: #fff;
    }
    .panel-title {
      font-weight: 700;
      font-size: 0.86rem;
      margin-bottom: 8px;
      display: flex;
      align-items: center;
      gap: 6px;
      flex-shrink: 0;
    }
    .main-screen-grid {
      display: grid;
      grid-template-columns: 3.4fr 4.6fr 4fr;
      gap: 10px;
    }
    .col-charts, .col-side {
      display: flex;
      flex-direction: column;
      gap: 10px;
      min-height: 0;
    }
    .col-map {
      display: flex;
      flex-direction: column;
      min-height: 0;
    }
    .chart-holder {
      position: relative;
      width: 100%;
    }
    #nataruMapWrap {
      position: relative;
      background: #fff;
      border-radius: 10px;
    }
    #nataruMapWrap.map-fs-fallback {
      position: fixed !important;
      inset: 0 !important;
      z-index: 9999 !important;
      width: 100vw !important;
      height: 100vh !important;
      border-radius: 0 !important;
      padding: 0 !important;
    }
    #nataruMapWrap.map-fs-fallback #nataruMap,
    #nataruMapWrap:fullscreen #nataruMap {
      height: 100vh !important;
      border-radius: 0 !important;
      border: none !important;
    }
    #nataruMap {
      width: 100%;
      height: 100%;
      min-height: 280px;
      border-radius: 10px;
      border: 1px solid #cbd5e1;
      z-index: 1;
    }
    .map-fs-btn {
      position: absolute;
      top: 10px;
      right: 10px;
      z-index: 1000;
      box-shadow: 0 2px 8px rgba(15,23,42,.2);
    }
    .posko-table-scroll thead th {
      position: sticky;
      top: 0;
      z-index: 2;
      background: #f8fafc;
    }
    .gallery-img {
      width: 100%;
      height: 76px;
      object-fit: cover;
      border-radius: 8px;
      border: 1px solid #e2e8f0;
    }
    .infographic-footer {
      background: #0f172a;
      color: #e2e8f0;
      padding: 6px 20px;
      font-size: 0.78rem;
      flex-shrink: 0;
    }
    .btn-exit-page-fs {
      display: none;
      position: fixed;
      top: 10px;
      right: 12px;
      z-index: 1055;
      box-shadow: 0 4px 12px rgba(15, 23, 42, .28);
    }
    body.page-fs-active .toolbar-wrap {
      display: none !important;
    }
    body.page-fs-active .btn-exit-page-fs {
      display: inline-flex;
      align-items: center;
    }
    @media (min-width: 992px) {
      html, body {
        height: 100%;
        overflow: hidden;
      }
      .infographic-canvas {
        display: flex;
        flex-direction: column;
        height: calc(100vh - 44px);
        overflow: hidden;
      }
      body.page-fs-active .infographic-canvas {
        height: 100vh;
      }
      .infographic-body {
        flex: 1 1 auto;
        min-height: 0;
        overflow: hidden;
      }
      .main-screen-grid {
        flex: 1 1 auto;
        min-height: 0;
      }
      .col-charts .panel-box {
        flex: 1 1 0;
        min-height: 0;
        display: flex;
        flex-direction: column;
      }
      .col-charts .chart-holder {
        flex: 1 1 0;
        min-height: 0;
      }
      .col-map .panel-box {
        flex: 1 1 auto;
        min-height: 0;
        display: flex;
        flex-direction: column;
      }
      #nataruMapWrap {
        flex: 1 1 auto;
        min-height: 0;
      }
      .col-side .panel-posko {
        flex: 1.5 1 0;
        min-height: 0;
        display: flex;
        flex-direction: column;
      }
      .col-side .panel-gallery {
        flex: 1 1 0;
        min-height: 0;
        display: flex;
        flex-direction: column;
      }
      .posko-table-scroll,
      .gallery-scroll {
        flex: 1 1 auto;
        min-height: 0;
        overflow-y: auto;
      }
    }
    @media (max-width: 991.98px) {
      html, body {
        height: auto;
        overflow: visible;
      }
      .infographic-canvas {
        height: auto;
        overflow: visible;
      }
      .kpi-grid {
        grid-template-columns: repeat(2, 1fr);
      }
      .main-screen-grid {
        display: flex;
        flex-direction: column;
      }
      .chart-holder {
        height: 210px;
      }
      #nataruMap {
        height: 320px;
      }
    }
    @media print {
      @page { size: A4 landscape; margin: 6mm; }
      html, body {
        background: #fff !important;
        height: auto !important;
        overflow: visible !important;
      }
      .no-print { display: none !important; }
      .infographic-canvas {
        height: auto !important;
        overflow: visible !important;
        max-width: 100% !important;
        margin: 0 !important;
        box-shadow: none !important;
        border-radius: 0 !important;
      }
      .infographic-body,
      .main-screen-grid,
      .posko-table-scroll,
      .gallery-scroll {
        height: auto !important;
        overflow: visible !important;
      }
      .panel-box, .stat-box { break-inside: avoid; page-break-inside: avoid; }
    }
  </style>
</head>
<body>
  <!-- Floating Exit Fullscreen Button -->
  <button type="button" id="btnExitPageFs" class="btn btn-dark btn-sm btn-exit-page-fs no-print" onclick="togglePageFullscreen()">
    <i class="fa-solid fa-compress me-1"></i>Keluar Layar Penuh
  </button>

  <!-- Sticky Action Toolbar (Hidden when printing PDF) -->
  <div class="toolbar-wrap py-1 px-3 no-print">
    <div class="container-fluid px-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
      <div class="d-flex align-items-center gap-2">
        <?php if (\App\Core\Auth::check()): ?>
          <a href="<?= e(url('/posko-nataru')) ?>" class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-arrow-left me-1"></i>Kembali</a>
        <?php endif; ?>
        <form method="GET" action="<?= e(url(\App\Core\Auth::check() ? '/posko-nataru/infografis' : '/infografis/posko-nataru')) ?>" class="d-flex align-items-center gap-2">
          <select name="cabang" class="form-select form-select-sm" style="min-width:210px;" onchange="this.form.submit()">
            <option value="">Semua PMI Se-Jawa Tengah</option>
            <?php foreach (($allCabang ?? []) as $c): ?>
              <option value="<?= e($c['pmi_cabang']) ?>" <?= ($cabangFilter === $c['pmi_cabang']) ? 'selected' : '' ?>><?= e($c['pmi_cabang']) ?></option>
            <?php endforeach; ?>
          </select>
        </form>
      </div>
      <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-outline-dark btn-sm" id="btnPageFullscreen" onclick="togglePageFullscreen()">
          <i class="fa-solid fa-expand me-1"></i>Layar Penuh
        </button>
        <button type="button" class="btn btn-outline-primary btn-sm" id="btnExportPng" onclick="downloadInfographicPng()">
          <i class="fa-solid fa-image me-1"></i>Download Gambar (PNG)
        </button>
        <button type="button" class="btn btn-danger btn-sm fw-semibold" onclick="window.print()">
          <i class="fa-solid fa-file-pdf me-1"></i>Export PDF / Cetak
        </button>
      </div>
    </div>
  </div>

  <!-- Main Infographic Canvas -->
  <div class="infographic-canvas" id="infographicArea">
    <!-- Hero Header -->
    <div class="hero-banner">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex flex-wrap align-items-center gap-2">
          <span class="hero-badge"><i class="fa-solid fa-kit-medical me-1"></i>INFOGRAFIS POSKO SIAGA</span>
          <div>
            <h2 class="fw-bold mb-0" style="font-size:1.2rem;line-height:1.2;">POSKO NATAL &amp; TAHUN BARU (NATARU) — PMI JAWA TENGAH</h2>
            <div class="opacity-90" style="font-size:0.8rem;">
              Palang Merah Indonesia Provinsi Jawa Tengah
              <?= $cabangFilter !== '' ? ' &bull; <strong>' . e($cabangFilter) . '</strong>' : ' &bull; Rekapitulasi Se-Jawa Tengah' ?>
            </div>
          </div>
        </div>
        <div class="text-md-end" style="line-height:1.25;">
          <div class="opacity-75" style="font-size:0.72rem;">Update Data Terakhir</div>
          <div class="fw-bold" style="font-size:0.95rem;"><?= e(format_date_id(date('Y-m-d'))) ?> &bull; <?= date('H:i') ?> WIB</div>
        </div>
      </div>
    </div>

    <div class="infographic-body">
      <!-- 6 KPI Cards -->
      <div class="kpi-grid">
        <div class="stat-box">
          <div class="stat-lbl">Total Posko</div>
          <div class="stat-num text-danger mt-1"><?= (int) $stats['total_posko'] ?></div>
          <div class="stat-sub mt-1">Mandiri: <strong><?= (int) $stats['mandiri'] ?></strong> • Gabung: <strong><?= (int) $stats['gabung'] ?></strong></div>
        </div>
        <div class="stat-box">
          <div class="stat-lbl">PMI Kab/Kota</div>
          <div class="stat-num text-dark mt-1"><?= (int) $stats['total_cabang'] ?></div>
          <div class="stat-sub mt-1">Wilayah terlibat</div>
        </div>
        <div class="stat-box">
          <div class="stat-lbl">SDM Siaga</div>
          <div class="stat-num text-primary mt-1"><?= (int) $stats['total_sdm'] ?></div>
          <div class="stat-sub mt-1">Dokter, Medis, KSR</div>
        </div>
        <div class="stat-box">
          <div class="stat-lbl">Unit Ambulans</div>
          <div class="stat-num text-success mt-1"><?= (int) $stats['total_ambulan'] ?></div>
          <div class="stat-sub mt-1">Motor: <strong><?= (int) $stats['total_motor'] ?></strong> • Tenda: <strong><?= (int) $stats['total_tenda'] ?></strong></div>
        </div>
        <div class="stat-box">
          <div class="stat-lbl">Penerima Manfaat</div>
          <div class="stat-num text-danger mt-1"><?= (int) $stats['total_beneficiaries'] ?></div>
          <div class="stat-sub mt-1">Total layanan harian</div>
        </div>
        <div class="stat-box">
          <div class="stat-lbl">Laporan &amp; Foto</div>
          <div class="stat-num text-info mt-1"><?= (int) $stats['total_updates'] ?></div>
          <div class="stat-sub mt-1"><?= (int) $stats['total_photos'] ?> foto dokumentasi</div>
        </div>
      </div>

      <!-- Main 3-Column Full-Screen Grid -->
      <div class="main-screen-grid">
        <!-- Kolom Kiri: 3 Grafik -->
        <div class="col-charts">
          <div class="panel-box">
            <div class="panel-title"><i class="fa-solid fa-tent text-danger"></i>Sifat Posko (Mandiri vs Gabung)</div>
            <div class="chart-holder"><canvas id="chartJenisPosko"></canvas></div>
          </div>
          <div class="panel-box">
            <div class="panel-title"><i class="fa-solid fa-heart-pulse text-danger"></i>Penerima Manfaat per Jenis Layanan</div>
            <div class="chart-holder"><canvas id="chartLayanan"></canvas></div>
          </div>
          <div class="panel-box">
            <div class="panel-title"><i class="fa-solid fa-chart-column text-primary"></i>Sebaran Posko &amp; SDM per PMI Cabang</div>
            <div class="chart-holder"><canvas id="chartCabang"></canvas></div>
          </div>
        </div>

        <!-- Kolom Tengah: Peta Interaktif -->
        <div class="col-map">
          <div class="panel-box">
            <div class="panel-title justify-content-between">
              <span><i class="fa-solid fa-map-location-dot text-danger me-1"></i>Peta Jawa Tengah — Titik Posko Nataru (<?= count($mapPoints) ?> titik GPS)</span>
              <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2 no-print" onclick="toggleNataruMapFullscreen()">
                <i class="fa-solid fa-expand me-1"></i>Fullscreen Peta
              </button>
            </div>
            <div id="nataruMapWrap">
              <button type="button" id="btnMapFsOverlay" class="btn btn-light btn-sm map-fs-btn no-print" onclick="toggleNataruMapFullscreen()" title="Perbesar / Tutup Fullscreen Peta">
                <i class="fa-solid fa-expand"></i>
              </button>
              <div id="nataruMap"></div>
            </div>
            <?php if (empty($mapPoints)): ?>
              <div class="text-muted mt-1" style="font-size:0.72rem;flex-shrink:0;">
                <i class="fa-solid fa-circle-info me-1"></i>Menampilkan peta wilayah Jawa Tengah. Pin merah otomatis muncul setelah posko mengisi koordinat GPS di form pendataan.
              </div>
            <?php endif; ?>
          </div>
        </div>

        <!-- Kolom Kanan: Daftar Posko + Galeri Foto -->
        <div class="col-side">
          <div class="panel-box panel-posko">
            <div class="panel-title"><i class="fa-solid fa-list-check text-danger"></i>Daftar Posko Siaga (<?= count($rows) ?> Posko)</div>
            <?php if (empty($rows)): ?>
              <div class="small text-muted text-center py-3">Belum ada data posko tercatat.</div>
            <?php else: ?>
              <div class="posko-table-scroll">
                <table class="table table-sm table-striped align-middle mb-0" style="font-size:0.78rem;">
                  <thead class="table-light">
                    <tr>
                      <th>No</th>
                      <th>PMI &amp; Nama Posko</th>
                      <th>Lokasi</th>
                      <th>Sifat</th>
                      <th class="text-center">SDM</th>
                      <th class="text-center">Amb</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($rows as $i => $r): ?>
                    <tr>
                      <td><?= $i + 1 ?></td>
                      <td>
                        <div class="fw-semibold"><?= e($r['nama_posko']) ?></div>
                        <div class="text-muted" style="font-size:0.7rem;"><?= e($r['pmi_cabang']) ?> &bull; <?= e(format_date_id((string) $r['tanggal_mulai'])) ?>–<?= e(format_date_id((string) $r['tanggal_selesai'])) ?></div>
                      </td>
                      <td>
                        <?= e($r['lokasi']) ?>
                        <?php $mUrl = \App\Controllers\NataruPoskoController::mapsUrl($r['koordinat'] ?? null); ?>
                        <?php if ($mUrl !== ''): ?>
                          <a href="<?= e($mUrl) ?>" target="_blank" rel="noopener" class="ms-1 text-primary no-print"><i class="fa-solid fa-map-pin"></i></a>
                        <?php endif; ?>
                      </td>
                      <td>
                        <?php if ($r['jenis_posko'] === 'gabung'): ?>
                          <span class="badge bg-info text-dark">Gabung</span>
                        <?php else: ?>
                          <span class="badge bg-danger">Mandiri</span>
                        <?php endif; ?>
                      </td>
                      <td class="text-center fw-bold"><?= (int) $r['sdm_total'] ?></td>
                      <td class="text-center fw-bold text-success"><?= (int) $r['sarpras_ambulan'] ?></td>
                    </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php endif; ?>
          </div>

          <?php if (!empty($gallery)): ?>
          <div class="panel-box panel-gallery">
            <div class="panel-title"><i class="fa-solid fa-images text-danger"></i>Dokumentasi Foto Kegiatan (<?= count($gallery) ?>)</div>
            <div class="gallery-scroll">
              <div class="row g-2">
                <?php foreach ($gallery as $g): ?>
                <div class="col-4">
                  <a href="<?= e($g['url']) ?>" target="_blank" rel="noopener" class="text-decoration-none text-dark">
                    <img src="<?= e($g['url']) ?>" alt="<?= e($g['caption']) ?>" class="gallery-img mb-1">
                    <div class="text-muted text-truncate" style="font-size:0.68rem;" title="<?= e($g['caption']) ?>"><?= e($g['caption']) ?></div>
                  </a>
                </div>
                <?php endforeach; ?>
              </div>
            </div>
          </div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Footer Resmi -->
    <div class="infographic-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
      <div><strong>Palang Merah Indonesia Provinsi Jawa Tengah</strong> &bull; Posko Siaga Natal &amp; Tahun Baru</div>
      <div><i class="fa-brands fa-whatsapp text-success me-1"></i>WhatsApp Posko PMI Jateng: <strong><?= e($waPmi['display'] ?? '0851-8185-7175') ?></strong></div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
  <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/html2canvas@1.4.1/dist/html2canvas.min.js"></script>
  <script>
  document.addEventListener('DOMContentLoaded', function () {
    // 1. Chart Sifat Posko
    new Chart(document.getElementById('chartJenisPosko'), {
      type: 'doughnut',
      data: {
        labels: ['Mandiri PMI', 'Gabung Instansi'],
        datasets: [{
          data: [<?= (int) $stats['mandiri'] ?>, <?= (int) $stats['gabung'] ?>],
          backgroundColor: ['#D71920', '#0EA5E9'],
          borderWidth: 0
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: {
            position: 'right',
            labels: { boxWidth: 10, font: { size: 10 } }
          }
        }
      }
    });

    // 2. Chart Penerima Manfaat per Jenis Layanan
    new Chart(document.getElementById('chartLayanan'), {
      type: 'bar',
      data: {
        labels: ['Pertolongan Pertama', 'Rujukan Ambulans', 'Cek Tensi / Kes', 'Istirahat / Singgah', 'Layanan Lainnya'],
        datasets: [{
          label: 'Jumlah Penerima Manfaat',
          data: [
            <?= (int) $stats['layanan_pp'] ?>,
            <?= (int) $stats['layanan_rujukan'] ?>,
            <?= (int) $stats['layanan_tensi'] ?>,
            <?= (int) $stats['layanan_istirahat'] ?>,
            <?= (int) $stats['layanan_lainnya'] ?>
          ],
          backgroundColor: ['#D71920', '#EF4444', '#2563EB', '#10B981', '#F59E0B'],
          borderRadius: 6
        }]
      },
      options: {
        indexAxis: 'y',
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
          x: { beginAtZero: true, ticks: { precision: 0, font: { size: 10 } } },
          y: { ticks: { font: { size: 10 } } }
        }
      }
    });

    // 3. Chart Sebaran per PMI Cabang
    var cabLabels = <?= json_encode(array_keys($byCabang)) ?>;
    var cabPosko = <?= json_encode(array_values(array_map(fn($x) => $x['posko'], $byCabang))) ?>;
    var cabSdm = <?= json_encode(array_values(array_map(fn($x) => $x['sdm'], $byCabang))) ?>;
    new Chart(document.getElementById('chartCabang'), {
      type: 'bar',
      data: {
        labels: cabLabels.map(function (l) { return l.replace('PMI ', ''); }),
        datasets: [
          { label: 'Jumlah Posko', data: cabPosko, backgroundColor: '#D71920', borderRadius: 5 },
          { label: 'Total SDM', data: cabSdm, backgroundColor: '#2563EB', borderRadius: 5 }
        ]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { labels: { boxWidth: 10, font: { size: 10 } } }
        },
        scales: {
          x: { ticks: { font: { size: 9 } } },
          y: { beginAtZero: true, ticks: { precision: 0, font: { size: 10 } } }
        }
      }
    });

    // 4. Leaflet Interactive Map (Selalu tampilkan Peta Jawa Tengah + dukungan Fullscreen)
    var points = <?= json_encode($mapPoints) ?>;
    window._nataruMap = null;
    if (document.getElementById('nataruMap') && window.L) {
      var map = L.map('nataruMap', { scrollWheelZoom: true }).setView([-7.150975, 110.140259], 8);
      window._nataruMap = map;
      L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; OpenStreetMap | PMI Provinsi Jawa Tengah'
      }).addTo(map);

      var bounds = [];
      points.forEach(function (pt) {
        var marker = L.circleMarker([pt.lat, pt.lng], {
          radius: 9, fillColor: '#D71920', color: '#fff', weight: 2.5, opacity: 1, fillOpacity: 0.95
        }).addTo(map);
        marker.bindPopup(
          '<strong>' + pt.name + '</strong><br>' +
          '<small>' + pt.cabang + ' (' + pt.jenis + ')</small><br>' +
          '<small>' + pt.lokasi + '</small><br>' +
          '<small>SDM: <b>' + pt.sdm + '</b> | Ambulan: <b>' + pt.ambulan + '</b></small><br>' +
          '<a href="' + pt.maps_url + '" target="_blank" rel="noopener">Buka Google Maps</a>'
        );
        bounds.push([pt.lat, pt.lng]);
      });
      if (bounds.length === 1) {
        map.setView(bounds[0], 13);
      } else if (bounds.length > 1) {
        map.fitBounds(bounds, { padding: [30, 30] });
      }
    }

    document.addEventListener('fullscreenchange', function () {
      var fsEl = document.fullscreenElement;
      var wrap = document.getElementById('nataruMapWrap');
      var isMapFs = (fsEl === wrap);
      var btnMap = document.getElementById('btnMapFsOverlay');
      if (btnMap) btnMap.innerHTML = isMapFs ? '<i class="fa-solid fa-compress me-1"></i>Keluar Fullscreen' : '<i class="fa-solid fa-expand"></i>';

      var isPageFs = (fsEl === document.documentElement);
      if (isPageFs) {
        document.body.classList.add('page-fs-active');
      } else if (!fsEl) {
        document.body.classList.remove('page-fs-active');
      }
      updatePageFsButtonState();

      if (window._nataruMap) {
        setTimeout(function () { window._nataruMap.invalidateSize(); }, 200);
      }
    });

    window.addEventListener('resize', function () {
      if (window._nataruMap) {
        setTimeout(function () { window._nataruMap.invalidateSize(); }, 150);
      }
    });
  });

  function updatePageFsButtonState() {
    var active = document.body.classList.contains('page-fs-active') || document.fullscreenElement === document.documentElement;
    var btn = document.getElementById('btnPageFullscreen');
    if (btn) {
      btn.innerHTML = active
        ? '<i class="fa-solid fa-compress me-1"></i>Keluar Layar Penuh'
        : '<i class="fa-solid fa-expand me-1"></i>Layar Penuh';
    }
  }

  function togglePageFullscreen() {
    if (document.fullscreenElement === document.documentElement) {
      document.exitFullscreen();
      return;
    }
    if (document.body.classList.contains('page-fs-active')) {
      document.body.classList.remove('page-fs-active');
      updatePageFsButtonState();
      if (window._nataruMap) setTimeout(function () { window._nataruMap.invalidateSize(); }, 150);
      return;
    }

    if (document.documentElement.requestFullscreen) {
      document.documentElement.requestFullscreen().then(function () {
        document.body.classList.add('page-fs-active');
        updatePageFsButtonState();
        if (window._nataruMap) setTimeout(function () { window._nataruMap.invalidateSize(); }, 200);
      }).catch(function () {
        document.body.classList.add('page-fs-active');
        updatePageFsButtonState();
        if (window._nataruMap) setTimeout(function () { window._nataruMap.invalidateSize(); }, 150);
      });
    } else {
      document.body.classList.add('page-fs-active');
      updatePageFsButtonState();
      if (window._nataruMap) setTimeout(function () { window._nataruMap.invalidateSize(); }, 150);
    }
  }

  function toggleNataruMapFullscreen() {
    var wrap = document.getElementById('nataruMapWrap');
    var btn = document.getElementById('btnMapFsOverlay');
    if (!wrap) return;

    if (document.fullscreenElement) {
      document.exitFullscreen();
      return;
    }
    if (wrap.classList.contains('map-fs-fallback')) {
      wrap.classList.remove('map-fs-fallback');
      if (btn) btn.innerHTML = '<i class="fa-solid fa-expand"></i>';
      if (window._nataruMap) setTimeout(function () { window._nataruMap.invalidateSize(); }, 150);
      return;
    }

    if (wrap.requestFullscreen) {
      wrap.requestFullscreen().catch(function () {
        wrap.classList.add('map-fs-fallback');
        if (btn) btn.innerHTML = '<i class="fa-solid fa-compress me-1"></i>Keluar Fullscreen';
        if (window._nataruMap) setTimeout(function () { window._nataruMap.invalidateSize(); }, 150);
      });
    } else {
      wrap.classList.add('map-fs-fallback');
      if (btn) btn.innerHTML = '<i class="fa-solid fa-compress me-1"></i>Keluar Fullscreen';
      if (window._nataruMap) setTimeout(function () { window._nataruMap.invalidateSize(); }, 150);
    }
  }

  function downloadInfographicPng() {
    var btn = document.getElementById('btnExportPng');
    if (!window.html2canvas) {
      alert('Library export gambar belum termuat. Silakan gunakan tombol Export PDF / Cetak.');
      return;
    }
    var oldHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i>Membuat PNG...';
    html2canvas(document.getElementById('infographicArea'), { scale: 2, useCORS: true }).then(function (canvas) {
      var a = document.createElement('a');
      a.download = 'infografis_posko_nataru_pmi_jateng_<?= date('Ymd') ?>.png';
      a.href = canvas.toDataURL('image/png');
      a.click();
      btn.disabled = false;
      btn.innerHTML = oldHtml;
    }).catch(function () {
      alert('Gagal membuat PNG. Silakan gunakan tombol Export PDF / Cetak.');
      btn.disabled = false;
      btn.innerHTML = oldHtml;
    });
  }
  </script>
</body>
</html>
