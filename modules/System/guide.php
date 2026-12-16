<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <div>
    <h4 class="fw-bold mb-1"><i class="fa-solid fa-book-open text-danger me-2"></i>Panduan Penggunaan PMI HUMAS AI OFFICE</h4>
    <p class="text-muted small mb-0">Panduan lengkap operasional seluruh modul, Virtual Office 2.5D, 7 AI Staff, RAG, dan Administrasi Sistem</p>
  </div>
  <div class="d-flex gap-2">
    <input type="search" id="guideSearchInput" class="form-control form-control-sm" style="width:240px;" placeholder="Cari topik panduan...">
    <button type="button" class="btn btn-outline-danger btn-sm" onclick="window.print()">
      <i class="fa-solid fa-print me-1"></i>Cetak / PDF
    </button>
  </div>
</div>

<!-- Quick Role Guide -->
<div class="card-enterprise p-4 mb-4 guide-section">
  <h6 class="fw-bold mb-3"><i class="fa-solid fa-user-shield text-primary me-2"></i>1. Hak Akses &amp; Tugas Berdasarkan Role</h6>
  <div class="table-responsive">
    <table class="table table-sm table-hover align-middle mb-0">
      <thead><tr><th style="width:220px;">Jabatan / Role</th><th>Wewenang &amp; Alur Kerja Utama</th></tr></thead>
      <tbody>
        <tr><td class="fw-semibold">Kepala Bagian Humas &amp; Infokom</td><td class="small">Memantau seluruh statistik Command Center &amp; Virtual Office 2.5D, membuat penugasan staf, menyetujui/meminta revisi berita &amp; konten medsos, memverifikasi laporan Posko/Logistik, disposisi surat, dan melihat laporan analitik.</td></tr>
        <tr><td class="fw-semibold">Pelaksana Humas</td><td class="small">Mengelola Newsroom, Siaran Pers, Social Media Center, Creative Studio, Media Library, Media Monitoring, administrasi, serta menggunakan AI Journalist, AI Social Media, AI Creative Designer, AI Media Analyst, dan AI Orchestrator.</td></tr>
        <tr><td class="fw-semibold">Pelaksana IT &amp; Infokom</td><td class="small">Mengelola AI IT Assistant, Konfigurasi AI Gateway, Automation Center (n8n), Knowledge Base (RAG), serta memantau Audit Log dan System Log.</td></tr>
        <tr><td class="fw-semibold">Petugas Posko PMI</td><td class="small">Menginput informasi kejadian, layanan, ambulans, layanan MJ, Pusdatin, dan Laporan Situasi (Sitrep) di Information Center, mengunggah dokumentasi, serta menggunakan AI Information Officer.</td></tr>
        <tr><td class="fw-semibold">Pengelola Gudang Logistik</td><td class="small">Menginput data logistik, dokumentasi barang, dan laporan distribusi bantuan di Information Center sebagai bahan publikasi Humas.</td></tr>
        <tr><td class="fw-semibold">Administrator Sistem</td><td class="small">Mengelola akun pengguna, matriks role &amp; permission, API Key AI Gateway, upload Logo Resmi PMI, Telegram Bot, Automation n8n, Backup SQL, dan Audit Log.</td></tr>
      </tbody>
    </table>
  </div>
</div>

<!-- Module Guides Grid -->
<div class="row g-3 mb-4">
  <div class="col-lg-6 guide-section">
    <div class="card-enterprise p-4 h-100">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="fw-bold mb-0"><i class="fa-solid fa-building-user text-danger me-2"></i>2. Command Center &amp; Virtual Office 2.5D</h6>
        <a href="<?= e(url('/virtual-office')) ?>" class="btn btn-outline-danger btn-sm py-0 px-2">Buka 2.5D</a>
      </div>
      <ul class="small mb-0 ps-3">
        <li class="mb-1"><strong>Command Center</strong>: Menampilkan KPI real-time dari database (tugas, surat, berita, medsos, aktivitas AI) serta grafik status dan publikasi bulanan.</li>
        <li class="mb-1"><strong>Virtual Office 2.5D</strong>: Denah kantor isometrik interaktif berisi Ruang Kepala Bagian, Ruang Rapat, 7 meja AI Staff, dan Lounge PMI.</li>
        <li class="mb-1"><strong>Interaksi Avatar</strong>: Klik avatar/balon status untuk membuka chat AI atau memanggil avatar berjalan ke Ruang Kepala Bagian / Ruang Rapat.</li>
        <li><strong>Status Live Saya</strong>: Isi form di panel kanan untuk memperbarui teks balon status dan lokasi ruangan Anda secara real-time.</li>
      </ul>
    </div>
  </div>

  <div class="col-lg-6 guide-section">
    <div class="card-enterprise p-4 h-100">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="fw-bold mb-0"><i class="fa-solid fa-robot text-primary me-2"></i>3. AI Staff Office, Chat &amp; AI Orchestrator</h6>
        <a href="<?= e(url('/ai/chat')) ?>" class="btn btn-outline-primary btn-sm py-0 px-2">Buka AI Chat</a>
      </div>
      <ul class="small mb-0 ps-3">
        <li class="mb-1"><strong>7 AI Staff</strong>: AI Secretary, AI Journalist, AI Social Media, AI Creative Designer, AI Media Analyst, AI Information Officer, dan AI IT Assistant.</li>
        <li class="mb-1"><strong>AI Chat Workspace</strong>: Pilih agen, aktifkan sakelar <em>Referensi Knowledge Base (RAG)</em>, atau unggah lampiran (PDF, DOCX, XLSX, TXT, JPG, PNG).</li>
        <li class="mb-1"><strong>Aksi Output AI</strong>: Setiap jawaban AI bisa langsung di-<em>Copy</em>, diekspor ke <em>DOCX/PDF</em>, disimpan ke <em>Arsip Digital</em>, atau dijadikan <em>Tugas</em>.</li>
        <li><strong>AI Orchestrator</strong>: Mengkoordinasikan beberapa AI Staff sekaligus (mis. Paket Publikasi: Journalist → Social Media → Creative Designer). <strong>Semua hasil wajib diperiksa manusia</strong> sebelum diterbitkan.</li>
      </ul>
    </div>
  </div>

  <div class="col-lg-6 guide-section">
    <div class="card-enterprise p-4 h-100">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="fw-bold mb-0"><i class="fa-regular fa-newspaper text-danger me-2"></i>4. Newsroom, Social Media &amp; Creative Studio</h6>
        <a href="<?= e(url('/newsroom')) ?>" class="btn btn-outline-secondary btn-sm py-0 px-2">Buka Newsroom</a>
      </div>
      <ul class="small mb-0 ps-3">
        <li class="mb-1"><strong>Newsroom</strong>: Tulis berita manual atau dengan <em>AI Journalist</em>. Alur redaksi: <code>Draft → Review → Revisi → Approved → Published</code>, lengkap dengan riwayat revisi &amp; export <code>.doc</code> siap website.</li>
        <li class="mb-1"><strong>Social Media Center</strong>: Jadwalkan konten IG, FB, X, TikTok, dan YouTube dengan bantuan generator caption AI, approval Kepala Bagian, dan export CSV.</li>
        <li><strong>Creative Studio</strong>: Susun konsep poster, banner, infografis, carousel, atau videotron dengan AI. Logo resmi PMI wajib ditempatkan manual tanpa mengubah proporsi atau warna.</li>
      </ul>
    </div>
  </div>

  <div class="col-lg-6 guide-section">
    <div class="card-enterprise p-4 h-100">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="fw-bold mb-0"><i class="fa-solid fa-tower-broadcast text-danger me-2"></i>5. Media Library, Monitoring &amp; Information Center</h6>
        <a href="<?= e(url('/information-center')) ?>" class="btn btn-outline-secondary btn-sm py-0 px-2">Buka Info Center</a>
      </div>
      <ul class="small mb-0 ps-3">
        <li class="mb-1"><strong>Media Library</strong>: Kelola folder foto/video kegiatan dengan thumbnail otomatis, lalu klik <em>AI Analisis</em> pada foto untuk membuat deskripsi dan kata kunci otomatis.</li>
        <li class="mb-1"><strong>Media Monitoring</strong>: Daftarkan sumber RSS publik, klik <em>Tarik RSS Sekarang</em> atau input kliping manual, lalu gunakan <em>Analisis AI</em> untuk sentimen dan deteksi isu reputasi.</li>
        <li><strong>Information Center</strong>: Petugas Posko &amp; Logistik menginput laporan operasional. Kepala Bagian klik <em>Verifikasi</em>; hanya data <strong>Verified</strong> yang boleh diolah menjadi Sitrep oleh AI Information Officer.</li>
      </ul>
    </div>
  </div>

  <div class="col-lg-6 guide-section">
    <div class="card-enterprise p-4 h-100">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="fw-bold mb-0"><i class="fa-solid fa-list-check text-primary me-2"></i>6. Tasks, Meetings, Administration &amp; Knowledge Base</h6>
        <a href="<?= e(url('/tasks')) ?>" class="btn btn-outline-secondary btn-sm py-0 px-2">Buka Tasks</a>
      </div>
      <ul class="small mb-0 ps-3">
        <li class="mb-1"><strong>Task Management</strong>: Kelola pekerjaan dalam tampilan Kanban atau List, lengkapi checklist progres (persentase terhitung otomatis), komentar, dan lampiran.</li>
        <li class="mb-1"><strong>Agenda &amp; Meetings</strong>: Kelola jadwal rapat, gunakan <em>Ringkas dengan AI</em> untuk notulen, dan ubah tindak lanjut rapat menjadi kartu tugas secara otomatis.</li>
        <li class="mb-1"><strong>Administration</strong>: Catat surat masuk + disposisi (otomatis kirim notifikasi), buat draft surat keluar dengan AI Secretary, nota dinas, dan arsip digital.</li>
        <li><strong>Knowledge Base (RAG)</strong>: Unggah SOP/SK/Pedoman dengan pembatasan role. Gunakan kotak <em>Tanya Knowledge Base Internal</em> untuk jawaban bersumber dokumen resmi.</li>
      </ul>
    </div>
  </div>

  <div class="col-lg-6 guide-section">
    <div class="card-enterprise p-4 h-100">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="fw-bold mb-0"><i class="fa-solid fa-sliders text-danger me-2"></i>7. Reporting, Automation (n8n) &amp; Pengaturan Admin</h6>
        <a href="<?= e(url('/reports')) ?>" class="btn btn-outline-secondary btn-sm py-0 px-2">Buka Reports</a>
      </div>
      <ul class="small mb-0 ps-3">
        <li class="mb-1"><strong>Reporting &amp; Analytics</strong>: Filter periode tanggal, buat <em>AI Executive Summary</em>, dan ekspor ke format <strong>PDF, Excel, atau CSV</strong>.</li>
        <li class="mb-1"><strong>AI Configuration</strong>: Admin dapat mengatur API Key Gemini, OpenAI, OpenAI-Compatible, atau Ollama lokal (terenkripsi AES-256) dengan fallback otomatis dan tombol <em>Uji Koneksi</em>.</li>
        <li class="mb-1"><strong>Settings &amp; Backup</strong>: Unggah Logo Resmi PMI, atur Telegram Bot + uji kirim, serta buat/unduh backup SQL database.</li>
        <li><strong>Automation (n8n)</strong>: Hubungkan event aplikasi ke Webhook URL n8n (lengkap dengan log eksekusi &amp; tombol <em>Retry</em>) serta Audit Log untuk seluruh aktivitas.</li>
      </ul>
    </div>
  </div>
</div>

<!-- FAQ Accordion -->
<div class="card-enterprise p-4 guide-section">
  <h6 class="fw-bold mb-3"><i class="fa-solid fa-circle-question text-primary me-2"></i>8. Pertanyaan Umum (FAQ &amp; Troubleshooting)</h6>
  <div class="accordion" id="guideFaq">
    <div class="accordion-item">
      <h2 class="accordion-header"><button class="accordion-button collapsed py-2 small fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#faq1">AI menampilkan pesan "Belum ada AI Provider aktif dengan API Key"</button></h2>
      <div id="faq1" class="accordion-collapse collapse" data-bs-parent="#guideFaq"><div class="accordion-body small">Masuk sebagai Administrator → buka menu <strong>System → AI Configuration</strong>, pilih provider (misalnya Google Gemini API atau OpenAI API), masukkan API Key Anda, klik <strong>Simpan Provider</strong>, lalu klik <strong>Uji Koneksi</strong>.</div></div>
    </div>
    <div class="accordion-item">
      <h2 class="accordion-header"><button class="accordion-button collapsed py-2 small fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#faq2">Mengapa beberapa menu tidak tampil di Sidebar saya?</button></h2>
      <div id="faq2" class="accordion-collapse collapse" data-bs-parent="#guideFaq"><div class="accordion-body small">Menu dan API mengikuti Role Based Access Control (RBAC). Jika Anda membutuhkan akses modul tertentu, hubungi Administrator untuk menyesuaikan centang izin di <strong>System → Users &amp; Roles → Matriks Hak Akses Role</strong>.</div></div>
    </div>
    <div class="accordion-item">
      <h2 class="accordion-header"><button class="accordion-button collapsed py-2 small fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#faq3">Muncul pesan "Token CSRF tidak valid" saat menyimpan form</button></h2>
      <div id="faq3" class="accordion-collapse collapse" data-bs-parent="#guideFaq"><div class="accordion-body small">Hal ini terjadi jika halaman dibiarkan terbuka terlalu lama hingga sesi berakhir. Cukup muat ulang (refresh) halaman, lalu simpan kembali data Anda.</div></div>
    </div>
    <div class="accordion-item">
      <h2 class="accordion-header"><button class="accordion-button collapsed py-2 small fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#faq4">Bagaimana mengaktifkan notifikasi Telegram?</button></h2>
      <div id="faq4" class="accordion-collapse collapse" data-bs-parent="#guideFaq"><div class="accordion-body small">Administrator mengisi <strong>Telegram Bot Token</strong> dan <strong>Default Chat ID</strong> di <strong>System → Settings &amp; Backup</strong> lalu klik <strong>Uji Koneksi Telegram</strong>. Tiap staf juga dapat diisikan Telegram Chat ID masing-masing pada menu <strong>Users &amp; Roles</strong>.</div></div>
    </div>
  </div>
</div>

<script>
document.getElementById('guideSearchInput')?.addEventListener('input', function () {
  const q = this.value.trim().toLowerCase();
  document.querySelectorAll('.guide-section').forEach(sec => {
    const match = q === '' || sec.textContent.toLowerCase().includes(q);
    sec.style.display = match ? '' : 'none';
  });
});
</script>
