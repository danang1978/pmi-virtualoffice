<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <div>
    <h4 class="fw-bold mb-1">Audit Log &amp; System Log</h4>
    <p class="text-muted small mb-0">Rekam jejak seluruh aktivitas pengguna, perubahan data, dan keamanan sistem</p>
  </div>
  <div class="d-flex gap-2">
    <select id="auditModuleFilter" class="form-select form-select-sm" style="width:180px;">
      <option value="">Semua Modul</option>
      <?php foreach ($modules as $m): ?>
        <option value="<?= e($m) ?>"><?= e(strtoupper($m)) ?></option>
      <?php endforeach; ?>
    </select>
    <a href="<?= e(url('/system/audit/export')) ?>" class="btn btn-outline-danger btn-sm"><i class="fa-solid fa-file-csv me-1"></i>Export CSV</a>
  </div>
</div>

<div class="card-enterprise p-3 mb-4">
  <div class="table-responsive">
    <table id="auditTable" class="table table-hover table-sm align-middle w-100">
      <thead>
        <tr>
          <th>Waktu</th>
          <th>Pengguna</th>
          <th>Modul</th>
          <th>Aksi</th>
          <th>Keterangan</th>
          <th>IP Address</th>
        </tr>
      </thead>
      <tbody></tbody>
    </table>
  </div>
</div>

<div class="card-enterprise p-3">
  <h6 class="fw-bold mb-3">System Logs (50 Terakhir)</h6>
  <?php if (empty($systemLogs)): ?>
    <p class="text-muted small mb-0">Tidak ada catatan error sistem.</p>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-sm mb-0">
        <thead><tr><th>Waktu</th><th>Level</th><th>Channel</th><th>Pesan</th></tr></thead>
        <tbody>
          <?php foreach ($systemLogs as $sl): ?>
            <tr>
              <td class="small text-muted"><?= e($sl['created_at']) ?></td>
              <td><span class="badge bg-<?= $sl['level'] === 'error' || $sl['level'] === 'critical' ? 'danger' : 'secondary' ?>"><?= e($sl['level']) ?></span></td>
              <td class="small"><?= e($sl['channel']) ?></td>
              <td class="small"><?= e($sl['message']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const table = $('#auditTable').DataTable({
    processing: true,
    serverSide: true,
    ordering: false,
    pageLength: 25,
    ajax: {
      url: PMI.url('/api/system/audit/datatable'),
      data: function (d) {
        d.module = document.getElementById('auditModuleFilter').value;
      }
    },
    columns: [
      { data: 'created_at' },
      { data: 'user_name' },
      { data: 'module', render: (v) => `<span class="badge bg-light text-dark border text-uppercase">${v}</span>` },
      { data: 'action', render: (v) => `<code>${v}</code>` },
      { data: 'description' },
      { data: 'ip_address' }
    ]
  });
  document.getElementById('auditModuleFilter').addEventListener('change', () => table.ajax.reload());
});
</script>
