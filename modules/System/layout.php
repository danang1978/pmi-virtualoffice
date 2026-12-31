<?php
$pageTitle = $pageTitle ?? ($appSettings['app_name'] ?? 'PMI VIRTUAL AI OFFICE');
$activeMenu = $activeMenu ?? 'dashboard';
$breadcrumbs = $breadcrumbs ?? [['label' => 'Command Center', 'url' => url('/')]];
$theme = $currentUser['theme_preference'] ?? 'light';
$logoPath = $appSettings['official_logo_path'] ?? '';
$roleNames = implode(', ', array_column($userRoles ?? [], 'name'));
$primaryColor = $appSettings['primary_color'] ?? '#D71920';
$accentAiColor = $appSettings['accent_ai_color'] ?? '#2563EB';
$mods = $enabledModules ?? [];
$modOn = fn(string $key): bool => empty($mods) || in_array($key, $mods, true);
?>
<!doctype html>
<html lang="id" data-bs-theme="<?= e($theme) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <meta name="base-url" content="<?= e(base_path_url()) ?>">
  <title><?= e($pageTitle) ?> — <?= e($appSettings['app_name'] ?? 'PMI VIRTUAL AI OFFICE') ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
  <link href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css" rel="stylesheet">
  <link href="<?= e(asset('css/app.css')) ?>?v=20261222b" rel="stylesheet">
  <style>:root{--pmi-red:<?= e($primaryColor) ?>;--ai-blue:<?= e($accentAiColor) ?>;}</style>
</head>
<body>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>
<div class="app-wrapper">
  <!-- LEFT SIDEBAR (Section 10 - Role & Permission Driven) -->
  <aside class="app-sidebar" id="appSidebar">
    <div class="sidebar-brand">
      <div class="brand-logo-box <?= $logoPath ? 'has-img' : '' ?>">
        <?php if ($logoPath): ?>
          <img src="<?= e(url($logoPath)) ?>" alt="Logo Resmi PMI">
        <?php else: ?>
          <i class="fa-solid fa-plus"></i>
        <?php endif; ?>
      </div>
      <div class="overflow-hidden">
        <div class="fw-bold text-truncate" style="font-size:0.9rem; line-height:1.2;"><?= e($appSettings['app_name'] ?? 'PMI VIRTUAL AI OFFICE') ?></div>
        <div class="text-muted text-truncate" style="font-size:0.7rem;"><?= e($appSettings['unit_name'] ?? $appSettings['organization_name'] ?? '') ?></div>
      </div>
    </div>

    <nav class="sidebar-nav">
      <div class="nav-section-title">Dashboard</div>
      <a href="<?= e(url('/')) ?>" class="sidebar-link <?= $activeMenu === 'dashboard' ? 'active' : '' ?>">
        <i class="fa-solid fa-gauge-high"></i><span>Command Center</span>
      </a>
      <?php if ($modOn('virtual_office')): ?>
      <a href="<?= e(url('/virtual-office')) ?>" class="sidebar-link <?= $activeMenu === 'virtual-office' ? 'active' : '' ?>">
        <i class="fa-solid fa-building-user"></i><span>Virtual Office 2.5D</span>
      </a>
      <?php endif; ?>
      <a href="<?= e(url('/workspace')) ?>" class="sidebar-link <?= $activeMenu === 'workspace' ? 'active' : '' ?>">
        <i class="fa-solid fa-briefcase"></i><span>My Workspace</span>
      </a>

      <?php if ($modOn('ai_office') && can('ai.use')): ?>
      <div class="nav-section-title">AI Staff Office</div>
      <a href="<?= e(url('/ai/chat')) ?>" class="sidebar-link ai-link <?= $activeMenu === 'ai-chat' ? 'active' : '' ?>">
        <i class="fa-solid fa-comments"></i><span>AI Assistant</span>
      </a>
      <a href="<?= e(url('/ai/office')) ?>" class="sidebar-link ai-link <?= $activeMenu === 'ai-office' ? 'active' : '' ?>">
        <i class="fa-solid fa-users-gear"></i><span>AI Staff Directory</span>
      </a>
      <?php if (can('ai.orchestrator')): ?>
      <a href="<?= e(url('/ai/orchestrator')) ?>" class="sidebar-link ai-link <?= $activeMenu === 'ai-orchestrator' ? 'active' : '' ?>">
        <i class="fa-solid fa-diagram-project"></i><span>AI Orchestrator</span>
      </a>
      <?php endif; ?>
      <?php
        $permDefs = require BASE_PATH . '/config/permissions.php';
        foreach (($sidebarAgents ?? []) as $sAg):
          $pKey = 'ai.' . str_replace('-', '_', preg_replace('/^ai-/', '', (string) $sAg['slug']));
          if (isset($permDefs[$pKey]) && !can($pKey)) continue;
      ?>
      <a href="<?= e(url('/ai/agent/' . $sAg['slug'])) ?>" class="sidebar-link ai-link <?= $activeMenu === 'agent-' . $sAg['slug'] ? 'active' : '' ?>">
        <i class="fa-solid <?= e($sAg['avatar_icon'] ?: 'fa-robot') ?>"></i><span><?= e($sAg['name']) ?></span>
      </a>
      <?php endforeach; ?>
      <?php endif; ?>

      <?php if ($modOn('newsroom') || $modOn('social_media') || $modOn('creative_studio') || $modOn('media_library') || $modOn('media_monitoring') || $modOn('information_center') || $modOn('wa_chatbot')): ?>
      <div class="nav-section-title">Communication &amp; Media</div>
      <?php if ($modOn('newsroom') && can('newsroom.view')): ?>
      <a href="<?= e(url('/newsroom')) ?>" class="sidebar-link <?= $activeMenu === 'newsroom' ? 'active' : '' ?>">
        <i class="fa-regular fa-newspaper"></i><span>Newsroom</span>
      </a>
      <?php endif; ?>
      <?php if ($modOn('social_media') && can('social.view')): ?>
      <a href="<?= e(url('/social-media')) ?>" class="sidebar-link <?= $activeMenu === 'social-media' ? 'active' : '' ?>">
        <i class="fa-solid fa-share-nodes"></i><span>Social Media Center</span>
      </a>
      <?php endif; ?>
      <?php if ($modOn('creative_studio') && can('creative.view')): ?>
      <a href="<?= e(url('/creative-studio')) ?>" class="sidebar-link <?= $activeMenu === 'creative-studio' ? 'active' : '' ?>">
        <i class="fa-solid fa-wand-magic-sparkles"></i><span>Creative Studio</span>
      </a>
      <?php endif; ?>
      <?php if ($modOn('media_library') && can('media.view')): ?>
      <a href="<?= e(url('/media-library')) ?>" class="sidebar-link <?= $activeMenu === 'media-library' ? 'active' : '' ?>">
        <i class="fa-solid fa-photo-film"></i><span>Media Library</span>
      </a>
      <?php endif; ?>
      <?php if ($modOn('media_monitoring') && can('monitoring.view')): ?>
      <a href="<?= e(url('/media-monitoring')) ?>" class="sidebar-link <?= $activeMenu === 'media-monitoring' ? 'active' : '' ?>">
        <i class="fa-solid fa-radar"></i><span>Media Monitoring</span>
      </a>
      <?php endif; ?>
      <?php if ($modOn('information_center') && can('info.view')): ?>
      <a href="<?= e(url('/information-center')) ?>" class="sidebar-link <?= $activeMenu === 'information-center' ? 'active' : '' ?>">
        <i class="fa-solid fa-tower-broadcast"></i><span>Information Center</span>
      </a>
      <a href="<?= e(url('/udd-jateng')) ?>" class="sidebar-link <?= $activeMenu === 'udd-jateng' ? 'active' : '' ?>">
        <i class="fa-solid fa-droplet"></i><span>Data UDD Se-Jateng</span>
      </a>
      <a href="<?= e(url('/layanan-mj')) ?>" class="sidebar-link <?= $activeMenu === 'layanan-mj' ? 'active' : '' ?>">
        <i class="fa-solid fa-truck-medical"></i><span>Layanan Mobil Jenazah</span>
      </a>
      <a href="<?= e(url('/bmkg-alert')) ?>" class="sidebar-link <?= $activeMenu === 'bmkg-alert' ? 'active' : '' ?>">
        <i class="fa-solid fa-house-crack"></i><span>Alert BMKG (Gempa &amp; Cuaca)</span>
      </a>
      <a href="<?= e(url('/posko-nataru')) ?>" class="sidebar-link <?= $activeMenu === 'posko-nataru' ? 'active' : '' ?>">
        <i class="fa-solid fa-tent"></i><span>Posko Nataru</span>
      </a>
      <a href="<?= e(url('/group-ai-recap')) ?>" class="sidebar-link <?= $activeMenu === 'group-ai-recap' ? 'active' : '' ?>">
        <i class="fa-solid fa-file-lines"></i><span>Rekap Laporan Grup (AI)</span>
      </a>
      <?php endif; ?>
      <?php if ($modOn('wa_chatbot') && can('ai.configure')): ?>
      <a href="<?= e(url('/wa-chatbot')) ?>" class="sidebar-link <?= $activeMenu === 'wa-chatbot' ? 'active' : '' ?>">
        <i class="fa-brands fa-whatsapp"></i><span>WhatsApp AI Chatbot</span>
      </a>
      <a href="<?= e(url('/wa-services')) ?>" class="sidebar-link <?= $activeMenu === 'wa-services' ? 'active' : '' ?>">
        <i class="fa-solid fa-list-check"></i><span>Menu Layanan WA</span>
      </a>
      <?php endif; ?>
      <?php endif; ?>

      <div class="nav-section-title">Work Management</div>
      <?php if ($modOn('tasks') && can('tasks.view')): ?>
      <a href="<?= e(url('/tasks')) ?>" class="sidebar-link <?= $activeMenu === 'tasks' ? 'active' : '' ?>">
        <i class="fa-solid fa-list-check"></i><span>Task Management</span>
      </a>
      <?php endif; ?>
      <?php if ($modOn('meetings') && can('meetings.view')): ?>
      <a href="<?= e(url('/meetings')) ?>" class="sidebar-link <?= $activeMenu === 'meetings' ? 'active' : '' ?>">
        <i class="fa-solid fa-calendar-days"></i><span>Agenda &amp; Meetings</span>
      </a>
      <?php endif; ?>
      <?php if ($modOn('administration') && can('admin_office.view')): ?>
      <a href="<?= e(url('/administration')) ?>" class="sidebar-link <?= $activeMenu === 'administration' ? 'active' : '' ?>">
        <i class="fa-solid fa-envelope-open-text"></i><span>Administration</span>
      </a>
      <a href="<?= e(url('/employees')) ?>" class="sidebar-link <?= $activeMenu === 'employees' ? 'active' : '' ?>">
        <i class="fa-solid fa-id-card-clip"></i><span>Data Pegawai &amp; Ultah</span>
      </a>
      <a href="<?= e(url('/eoffice-ops')) ?>" class="sidebar-link <?= $activeMenu === 'eoffice-ops' ? 'active' : '' ?>">
        <i class="fa-solid fa-car-side"></i><span>Surat &amp; Kendaraan E-Office</span>
      </a>
      <a href="<?= e(url('/presensi-posko')) ?>" class="sidebar-link <?= $activeMenu === 'presensi-posko' ? 'active' : '' ?>">
        <i class="fa-solid fa-location-crosshairs"></i><span>Presensi Piket Posko</span>
      </a>
      <?php endif; ?>
      <?php if ($modOn('knowledge_base') && can('kb.view')): ?>
      <a href="<?= e(url('/knowledge-base')) ?>" class="sidebar-link <?= $activeMenu === 'knowledge-base' ? 'active' : '' ?>">
        <i class="fa-solid fa-book-open-reader"></i><span>Knowledge Base (RAG)</span>
      </a>
      <?php endif; ?>

      <?php if ($modOn('reports') && can('reports.view')): ?>
      <div class="nav-section-title">Reporting</div>
      <a href="<?= e(url('/reports')) ?>" class="sidebar-link <?= $activeMenu === 'reports' ? 'active' : '' ?>">
        <i class="fa-solid fa-chart-pie"></i><span>Analytics &amp; Reports</span>
      </a>
      <?php endif; ?>

      <?php if (can('system.users') || can('ai.configure') || can('system.automation') || can('system.settings') || can('system.audit')): ?>
      <div class="nav-section-title">System</div>
      <?php if (can('system.users')): ?>
      <a href="<?= e(url('/system/users')) ?>" class="sidebar-link <?= $activeMenu === 'system-users' ? 'active' : '' ?>">
        <i class="fa-solid fa-users"></i><span>Users &amp; Roles</span>
      </a>
      <?php endif; ?>
      <?php if (can('ai.configure')): ?>
      <a href="<?= e(url('/system/ai-config')) ?>" class="sidebar-link <?= $activeMenu === 'system-ai' ? 'active' : '' ?>">
        <i class="fa-solid fa-microchip"></i><span>AI Configuration</span>
      </a>
      <?php endif; ?>
      <?php if (can('system.automation')): ?>
      <a href="<?= e(url('/system/automation')) ?>" class="sidebar-link <?= $activeMenu === 'system-automation' ? 'active' : '' ?>">
        <i class="fa-solid fa-bolt"></i><span>Automation (n8n)</span>
      </a>
      <?php endif; ?>
      <?php if (can('system.settings')): ?>
      <a href="<?= e(url('/system/settings')) ?>" class="sidebar-link <?= $activeMenu === 'system-settings' ? 'active' : '' ?>">
        <i class="fa-solid fa-sliders"></i><span>Settings &amp; Backup</span>
      </a>
      <?php endif; ?>
      <?php if (can('system.audit')): ?>
      <a href="<?= e(url('/system/audit')) ?>" class="sidebar-link <?= $activeMenu === 'system-audit' ? 'active' : '' ?>">
        <i class="fa-solid fa-shield-halved"></i><span>Audit Log</span>
      </a>
      <?php endif; ?>
      <?php endif; ?>
      <div class="nav-section-title">Bantuan</div>
      <a href="<?= e(url('/guide')) ?>" class="sidebar-link <?= $activeMenu === 'guide' ? 'active' : '' ?>">
        <i class="fa-solid fa-circle-question"></i><span>Panduan Aplikasi</span>
      </a>
    </nav>
  </aside>

  <!-- MAIN CONTENT -->
  <div class="app-main">
    <header class="app-topbar">
      <div class="d-flex align-items-center gap-3 flex-grow-1">
        <button class="btn btn-outline-secondary btn-sm d-lg-none" id="sidebarToggleBtn" type="button" aria-label="Toggle Menu">
          <i class="fa-solid fa-bars"></i>
        </button>
        <form action="<?= e(url('/search')) ?>" method="GET" class="global-search-box d-none d-sm-block">
          <i class="fa-solid fa-magnifying-glass search-icon"></i>
          <input type="search" name="q" class="form-control form-control-sm" placeholder="Cari tugas, berita, surat, dokumen, atau media..." value="<?= e($_GET['q'] ?? '') ?>">
        </form>
      </div>

      <div class="d-flex align-items-center gap-2">
        <?php if (can('ai.use')): ?>
        <a href="<?= e(url('/ai/chat')) ?>" class="btn btn-ai btn-sm d-flex align-items-center gap-1" title="Buka AI Assistant">
          <i class="fa-solid fa-sparkles"></i><span class="d-none d-md-inline">AI Shortcut</span>
        </a>
        <?php endif; ?>

        <a href="<?= e(url('/guide')) ?>" class="btn btn-outline-secondary btn-sm" title="Panduan Penggunaan Aplikasi">
          <i class="fa-regular fa-circle-question"></i>
        </a>

        <button class="btn btn-outline-secondary btn-sm" id="themeToggleBtn" type="button" title="Ubah Tema Terang/Gelap">
          <i class="fa-solid fa-moon"></i>
        </button>

        <a href="<?= e(url('/notifications')) ?>" class="btn btn-outline-secondary btn-sm position-relative" title="Notifikasi">
          <i class="fa-regular fa-bell"></i>
          <?php if (($unreadNotifCount ?? 0) > 0): ?>
            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" style="font-size:0.65rem;">
              <?= (int) $unreadNotifCount ?>
            </span>
          <?php endif; ?>
        </a>

        <div class="dropdown">
          <button class="btn btn-light border btn-sm dropdown-toggle d-flex align-items-center gap-2" type="button" data-bs-toggle="dropdown">
            <span class="badge bg-danger rounded-circle d-inline-flex align-items-center justify-content-center" style="width:26px;height:26px;">
              <?= e(strtoupper(substr((string) ($currentUser['name'] ?? 'U'), 0, 1))) ?>
            </span>
            <span class="d-none d-md-inline fw-semibold"><?= e($currentUser['name'] ?? 'Pengguna') ?></span>
          </button>
          <ul class="dropdown-menu dropdown-menu-end shadow-sm">
            <li class="px-3 py-2 border-bottom">
              <div class="fw-semibold small"><?= e($currentUser['name'] ?? '') ?></div>
              <div class="text-muted" style="font-size:0.75rem;"><?= e($roleNames ?: ($currentUser['job_title'] ?? '')) ?></div>
            </li>
            <li><a class="dropdown-item" href="<?= e(url('/workspace')) ?>"><i class="fa-solid fa-briefcase me-2 text-muted"></i>My Workspace</a></li>
            <li><a class="dropdown-item" href="<?= e(url('/notifications')) ?>"><i class="fa-regular fa-bell me-2 text-muted"></i>Notifikasi</a></li>
            <li><hr class="dropdown-divider"></li>
            <li>
              <form method="POST" action="<?= e(url('/logout')) ?>">
                <?= csrf_field() ?>
                <button type="submit" class="dropdown-item text-danger"><i class="fa-solid fa-right-from-bracket me-2"></i>Keluar</button>
              </form>
            </li>
          </ul>
        </div>
      </div>
    </header>

    <main class="app-content">
      <!-- Breadcrumb -->
      <nav aria-label="breadcrumb" class="mb-3">
        <ol class="breadcrumb mb-0 small">
          <li class="breadcrumb-item"><a href="<?= e(url('/')) ?>" class="text-decoration-none">PMI Humas AI Office</a></li>
          <?php foreach ($breadcrumbs as $idx => $bc): ?>
            <?php if ($idx === count($breadcrumbs) - 1): ?>
              <li class="breadcrumb-item active"><?= e($bc['label']) ?></li>
            <?php else: ?>
              <li class="breadcrumb-item"><a href="<?= e($bc['url']) ?>" class="text-decoration-none"><?= e($bc['label']) ?></a></li>
            <?php endif; ?>
          <?php endforeach; ?>
        </ol>
      </nav>

      <!-- Flash Messages -->
      <?php if ($msg = flash('success')): ?>
        <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm" role="alert">
          <i class="fa-solid fa-circle-check me-2"></i><?= e($msg) ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
      <?php endif; ?>
      <?php if ($err = flash('error')): ?>
        <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm" role="alert">
          <i class="fa-solid fa-triangle-exclamation me-2"></i><?= e($err) ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
      <?php endif; ?>

      <?= $content ?>
    </main>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap5.min.js"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
