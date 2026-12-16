<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <div>
    <h4 class="fw-bold mb-1">Reporting &amp; Analytics</h4>
    <p class="text-muted small mb-0">Laporan otomatis Bagian Humas &amp; Infokom dalam format PDF, Excel, CSV, dan AI Executive Summary</p>
  </div>
  <form method="GET" action="<?= e(url('/reports')) ?>" class="d-flex align-items-center gap-2">
    <input type="date" name="from" class="form-control form-control-sm" value="<?= e($from) ?>">
    <span class="small text-muted">s.d.</span>
    <input type="date" name="to" class="form-control form-control-sm" value="<?= e($to) ?>">
    <button type="submit" class="btn btn-pmi btn-sm">Terapkan</button>
  </form>
</div>

<!-- Metrics Summary -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-4 col-xl-2"><div class="card-enterprise p-3"><div class="kpi-label">Berita (Terbit)</div><div class="kpi-value"><?= (int) $summary['news_total'] ?> <span class="fs-6 text-success">(<?= (int) $summary['news_published'] ?>)</span></div></div></div>
  <div class="col-6 col-md-4 col-xl-2"><div class="card-enterprise p-3"><div class="kpi-label">Konten Medsos</div><div class="kpi-value"><?= (int) $summary['social_total'] ?></div></div></div>
  <div class="col-6 col-md-4 col-xl-2"><div class="card-enterprise p-3"><div class="kpi-label">Dokumentasi</div><div class="kpi-value"><?= (int) $summary['media_total'] ?></div></div></div>
  <div class="col-6 col-md-4 col-xl-2"><div class="card-enterprise p-3"><div class="kpi-label">Monitoring</div><div class="kpi-value"><?= (int) $summary['monitoring_total'] ?></div></div></div>
  <div class="col-6 col-md-4 col-xl-2"><div class="card-enterprise p-3"><div class="kpi-label">Tugas Selesai</div><div class="kpi-value text-success"><?= (int) $summary['tasks_completed'] ?>/<?= (int) $summary['tasks_total'] ?></div></div></div>
  <div class="col-6 col-md-4 col-xl-2"><div class="card-enterprise p-3"><div class="kpi-label">Aktivitas AI</div><div class="kpi-value text-primary"><?= (int) $summary['ai_calls'] ?></div></div></div>
</div>

<!-- AI Executive Summary -->
<div class="card-enterprise p-4 mb-4 border-primary border-opacity-25">
  <div class="d-flex justify-content-between align-items-center mb-2">
    <h6 class="fw-bold text-primary mb-0"><i class="fa-solid fa-sparkles me-2"></i>AI Executive Summary (Berbasis Data Periode Dipilih)</h6>
    <button type="button" class="btn btn-ai btn-sm" id="btnGenExecSummary">Generate Ringkasan Eksekutif</button>
  </div>
  <div id="execSummaryBox" class="p-3 bg-body-tertiary rounded border small mt-2 d-none" style="white-space:pre-wrap;line-height:1.6;"></div>
</div>

<!-- Export Center -->
<div class="card-enterprise p-4">
  <h6 class="fw-bold mb-3"><i class="fa-solid fa-file-export text-danger me-2"></i>Pusat Ekspor Laporan (PDF / Excel / CSV)</h6>
  <div class="table-responsive">
    <table class="table align-middle mb-0">
      <thead><tr><th>Jenis Laporan</th><th class="text-end">Format Unduhan</th></tr></thead>
      <tbody>
        <?php
        $reportTypes = [
          'publications' => 'Laporan Publikasi & Berita Newsroom',
          'social' => 'Laporan Konten Media Sosial',
          'monitoring' => 'Laporan Media Monitoring & Sentimen',
          'tasks' => 'Laporan Pekerjaan & Produktivitas Staf',
          'ai' => 'Laporan Aktivitas & Penggunaan Token AI',
        ];
        foreach ($reportTypes as $key => $label):
          $qs = "type={$key}&from=" . urlencode($from) . "&to=" . urlencode($to);
        ?>
        <tr>
          <td class="fw-semibold small"><?= e($label) ?></td>
          <td class="text-end">
            <a href="<?= e(url('/reports/export?' . $qs . '&format=pdf')) ?>" target="_blank" class="btn btn-outline-danger btn-sm"><i class="fa-solid fa-file-pdf me-1"></i>PDF</a>
            <a href="<?= e(url('/reports/export?' . $qs . '&format=excel')) ?>" class="btn btn-outline-success btn-sm"><i class="fa-solid fa-file-excel me-1"></i>Excel</a>
            <a href="<?= e(url('/reports/export?' . $qs . '&format=csv')) ?>" class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-file-csv me-1"></i>CSV</a>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
document.getElementById('btnGenExecSummary')?.addEventListener('click', async function () {
  this.disabled = true; this.textContent = 'Menyusun Ringkasan...';
  const res = await PMI.api('/api/reports/ai-summary', {
    method: 'POST',
    body: { from: '<?= e($from) ?>', to: '<?= e($to) ?>' }
  });
  this.disabled = false; this.textContent = 'Generate Ringkasan Eksekutif';
  const box = document.getElementById('execSummaryBox');
  box.classList.remove('d-none');
  box.textContent = res.content || res.message || 'Gagal menyusun ringkasan.';
});
</script>
