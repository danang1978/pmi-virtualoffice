<div class="card-enterprise p-4 mb-4">
  <h5 class="fw-bold mb-3">Pencarian Global</h5>
  <form method="GET" action="<?= e(url('/search')) ?>" class="d-flex gap-2">
    <input type="search" name="q" class="form-control" value="<?= e($q) ?>" placeholder="Ketik kata kunci tugas, berita, surat, dokumen knowledge base, atau media...">
    <button type="submit" class="btn btn-pmi px-4"><i class="fa-solid fa-magnifying-glass me-1"></i>Cari</button>
  </form>
</div>

<?php if ($q === ''): ?>
  <div class="card-enterprise empty-state">
    <i class="fa-solid fa-magnifying-glass"></i>
    <h6>Masukkan kata kunci untuk mencari lintas modul</h6>
    <p class="small mb-0">Hasil otomatis disesuaikan dengan hak akses role Anda.</p>
  </div>
<?php else: ?>
  <div class="row g-3">
    <?php
    $sections = [
      'tasks' => ['title' => 'Task Management', 'icon' => 'fa-list-check', 'base' => '/tasks/'],
      'news' => ['title' => 'Newsroom', 'icon' => 'fa-newspaper', 'base' => '/newsroom/'],
      'letters' => ['title' => 'Surat Masuk', 'icon' => 'fa-envelope', 'base' => '/administration'],
      'knowledge' => ['title' => 'Knowledge Base', 'icon' => 'fa-book-open', 'base' => '/knowledge-base'],
      'media' => ['title' => 'Media Library', 'icon' => 'fa-photo-film', 'base' => '/media-library'],
    ];
    foreach ($sections as $key => $meta):
      $items = $results[$key] ?? [];
    ?>
    <div class="col-md-6">
      <div class="card-enterprise p-3 h-100">
        <h6 class="fw-bold mb-3"><i class="fa-solid <?= $meta['icon'] ?> text-danger me-2"></i><?= $meta['title'] ?> (<?= count($items) ?>)</h6>
        <?php if (empty($items)): ?>
          <p class="text-muted small mb-0">Tidak ditemukan hasil pada modul ini.</p>
        <?php else: ?>
          <ul class="list-group list-group-flush">
            <?php foreach ($items as $it): ?>
              <li class="list-group-item px-0 bg-transparent small">
                <a href="<?= e(url(str_ends_with($meta['base'], '/') ? $meta['base'] . $it['id'] : $meta['base'])) ?>" class="fw-semibold text-decoration-none">
                  <?= e($it['title'] ?? $it['subject'] ?? '-') ?>
                </a>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
