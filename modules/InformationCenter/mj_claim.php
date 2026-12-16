<?php
$orgName = $appSettings['organization_name'] ?? 'PMI Provinsi Jawa Tengah';
$isTaken = !empty($record['assigned_officer_name']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle ?? 'Konfirmasi Petugas Posko') ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
  <style>
    body { background: #f4f6f9; font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; }
    .claim-card { max-width: 600px; margin: 24px auto; border: none; border-radius: 14px; box-shadow: 0 8px 28px rgba(15,23,42,.08); overflow: hidden; }
    .claim-header { background: linear-gradient(135deg, #c8102e 0%, #991b1b 100%); color: #fff; padding: 20px 24px; }
  </style>
</head>
<body>
<div class="container px-3 pb-5">
  <div class="card claim-card">
    <div class="claim-header">
      <div class="small opacity-75"><?= e($orgName) ?> — Posko Piket</div>
      <h5 class="fw-bold mb-0"><i class="fa-solid fa-truck-medical me-2"></i>Konfirmasi Petugas Mobil Jenazah</h5>
    </div>

    <div class="card-body p-4">
      <?php if (!empty($claimedNow)): ?>
        <div class="alert alert-success border-0 shadow-sm">
          <h6 class="fw-bold mb-1"><i class="fa-solid fa-circle-check me-2"></i>Terima Kasih! Kesediaan Anda Tercatat</h6>
          <div class="small">
            Anda (<strong><?= e($record['assigned_officer_name']) ?></strong>) telah tercatat sebagai petugas untuk permintaan <strong><?= e($record['request_code']) ?></strong> dan sudah diumumkan otomatis ke <strong>Grup WA Layanan MJ</strong>.
          </div>
        </div>
      <?php elseif ($isTaken): ?>
        <div class="alert alert-info border-0">
          <h6 class="fw-bold mb-1"><i class="fa-solid fa-user-check me-2"></i>Permintaan Sudah Diambil Petugas</h6>
          <div class="small">
            Permintaan <strong><?= e($record['request_code']) ?></strong> sudah ditangani oleh <strong><?= e($record['assigned_officer_name']) ?></strong>
            <?= !empty($record['assigned_officer_phone']) ? '(' . e($record['assigned_officer_phone']) . ')' : '' ?>
            pada <?= e(format_date_id($record['assigned_at'], true)) ?>.
          </div>
        </div>
      <?php elseif (!empty($errorMsg)): ?>
        <div class="alert alert-danger small"><?= e($errorMsg) ?></div>
      <?php endif; ?>

      <div class="border rounded p-3 bg-light mb-3 small">
        <div class="fw-bold text-danger mb-2">Kode: <?= e($record['request_code']) ?></div>
        <div><strong>Pemohon:</strong> <?= e($record['applicant_name']) ?> (<?= e($record['applicant_relation']) ?>) — <a href="tel:<?= e($record['applicant_phone']) ?>"><?= e($record['applicant_phone']) ?></a></div>
        <div><strong>Alamat Pemohon:</strong> <?= e($record['applicant_address']) ?></div>
        <hr class="my-2">
        <div><strong>Jenazah:</strong> <?= e($record['deceased_name']) ?></div>
        <div><strong>Alamat Jenazah:</strong> <?= e($record['deceased_address']) ?></div>
        <div><strong>Penjemputan:</strong> <?= e($record['pickup_location']) ?></div>
        <div><strong>Tujuan:</strong> <strong><?= e($record['destination_location']) ?></strong></div>
        <div><strong>Jadwal:</strong> <?= e(format_date_id($record['delivery_date'])) ?> <?= $record['delivery_time'] ? 'pukul ' . e($record['delivery_time']) : '' ?></div>
        <div><strong>Wilayah / Biaya:</strong>
          <?php if (($record['service_area'] ?? 'dalam_kota') === 'luar_kota'): ?>
            <span class="badge bg-danger-subtle text-danger">Luar Kota (Berbayar)</span> —
            Estimasi <strong>Rp <?= number_format((int) ($record['total_cost'] ?? 0), 0, ',', '.') ?></strong>
            (Dasar Rp 50.000 + <?= e((string) ($record['distance_km'] ?? 0)) ?> km<?= (int) ($record['toll_fee'] ?? 0) > 0 ? ' + Tol Rp ' . number_format((int) $record['toll_fee'], 0, ',', '.') : '' ?><?= (int) ($record['ferry_other_fee'] ?? 0) > 0 ? ' + Kapal/Lain Rp ' . number_format((int) $record['ferry_other_fee'], 0, ',', '.') : '' ?>)
          <?php else: ?>
            <span class="badge bg-success">Dalam Kota — GRATIS</span>
          <?php endif; ?>
        </div>
        <?php if (!empty($record['notes'])): ?>
          <div><strong>Catatan:</strong> <?= e($record['notes']) ?></div>
        <?php endif; ?>
        <?php if (!empty($record['applicant_ktp_path'])): ?>
          <div class="mt-2">
            <a href="<?= e(url('/' . ltrim((string) $record['applicant_ktp_path'], '/'))) ?>" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm">
              <i class="fa-regular fa-id-card me-1"></i>Lihat Foto KTP Pemohon
            </a>
          </div>
        <?php endif; ?>
      </div>

      <?php if (!$isTaken): ?>
        <form method="POST" action="<?= e(url('/layanan/mobil-jenazah/claim/' . $record['claim_token'])) ?>">
          <?= csrf_field() ?>
          <div class="mb-3">
            <label class="form-label small fw-semibold">Nama Petugas Posko *</label>
            <input type="text" name="officer_name" class="form-control" value="<?= e($prefillName ?? '') ?>" placeholder="Masukkan nama lengkap Anda" required>
          </div>
          <div class="mb-3">
            <label class="form-label small fw-semibold">No. WhatsApp Petugas</label>
            <input type="tel" name="officer_phone" class="form-control" value="<?= e($prefillPhone ?? '') ?>" placeholder="cth: 0812xxx">
          </div>
          <button type="submit" class="btn btn-success w-100 py-2 fw-bold">
            <i class="fa-solid fa-hand-holding-medical me-2"></i>Saya Bersedia Menjadi Petugas
          </button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</div>
</body>
</html>
