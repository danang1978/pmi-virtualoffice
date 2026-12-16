<?php $logoPath = $appSettings['official_logo_path'] ?? ''; ?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Login — <?= e($appSettings['app_name'] ?? 'PMI HUMAS AI OFFICE') ?></title>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
  <style>
    body {
      font-family: 'Plus Jakarta Sans', sans-serif;
      background: linear-gradient(135deg, #F8FAFC 0%, #EEF2FF 50%, #FEF2F2 100%);
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 1.5rem;
    }
    .login-card {
      max-width: 440px;
      width: 100%;
      background: #fff;
      border: 1px solid #E2E8F0;
      border-radius: 16px;
      box-shadow: 0 20px 50px rgba(15, 23, 42, 0.08);
      overflow: hidden;
    }
    .login-top-bar { height: 6px; background: linear-gradient(90deg, #D71920 0%, #D71920 70%, #2563EB 100%); }
    .pmi-badge {
      width: 56px; height: 56px; border-radius: 14px; background: #D71920; color: #fff;
      display: inline-flex; align-items: center; justify-content: center; font-size: 1.6rem;
    }
    .pmi-badge.has-img { background: #fff; border: 1px solid #E2E8F0; padding: 6px; }
    .pmi-badge img { max-width: 100%; max-height: 100%; object-fit: contain; }
  </style>
</head>
<body>
  <div class="login-card">
    <div class="login-top-bar"></div>
    <div class="p-4 p-md-5">
      <div class="text-center mb-4">
        <div class="pmi-badge <?= $logoPath ? 'has-img' : '' ?> mb-3">
          <?php if ($logoPath): ?>
            <img src="<?= e(url($logoPath)) ?>" alt="Logo Resmi PMI">
          <?php else: ?>
            <i class="fa-solid fa-plus"></i>
          <?php endif; ?>
        </div>
        <h4 class="fw-bold mb-1"><?= e($appSettings['app_name'] ?? 'PMI VIRTUAL AI OFFICE') ?></h4>
        <p class="text-muted small mb-0"><?= e($appSettings['organization_name'] ?? 'Palang Merah Indonesia Provinsi Jawa Tengah') ?></p>
        <div class="badge bg-primary-subtle text-primary mt-2 fw-semibold"><?= e($appSettings['unit_name'] ?? 'Intelligent Digital Workplace') ?></div>
      </div>

      <?php if ($err = flash('error')): ?>
        <div class="alert alert-danger py-2 small"><i class="fa-solid fa-circle-exclamation me-1"></i><?= e($err) ?></div>
      <?php endif; ?>
      <?php if ($msg = flash('success')): ?>
        <div class="alert alert-success py-2 small"><i class="fa-solid fa-circle-check me-1"></i><?= e($msg) ?></div>
      <?php endif; ?>

      <form method="POST" action="<?= e(url('/login')) ?>">
        <?= csrf_field() ?>
        <div class="mb-3">
          <label class="form-label fw-semibold small">Email atau Username</label>
          <input type="text" name="identifier" class="form-control" placeholder="admin@pmijateng.or.id" required autofocus>
        </div>
        <div class="mb-4">
          <label class="form-label fw-semibold small">Kata Sandi</label>
          <input type="password" name="password" class="form-control" placeholder="Masukkan kata sandi" required>
        </div>
        <button type="submit" class="btn btn-danger w-100 py-2 fw-semibold">
          <i class="fa-solid fa-right-to-bracket me-2"></i>Masuk ke Virtual Office
        </button>
      </form>

      <div class="text-center mt-4 pt-3 border-top text-muted" style="font-size:0.75rem;">
        &copy; <?= date('Y') ?> PMI Provinsi Jawa Tengah &bull; Intelligent Digital Workplace
      </div>
    </div>
  </div>
</body>
</html>
