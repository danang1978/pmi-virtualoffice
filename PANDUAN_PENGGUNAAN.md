# BUKU PANDUAN PENGGUNAAN APLIKASI
## PMI HUMAS AI OFFICE
**Intelligent Digital Workplace for Public Relations & Information Technology**  
**Bagian Humas dan Infokom — Palang Merah Indonesia Provinsi Jawa Tengah**

---

## 1. Pengenalan & Akses Awal

**PMI HUMAS AI OFFICE** adalah kantor digital terpadu berbasis Artificial Intelligence yang menggabungkan manajemen pekerjaan, pusat komunikasi & publikasi, ruang kerja kolaborasi visual 2.5D, serta 7 asisten AI terspesialisasi untuk Bagian Humas dan Infokom PMI Provinsi Jawa Tengah.

### Akses Aplikasi
- **Lokal (MAMP)**: `http://localhost:8888/virtualoffice/public/` (atau `http://localhost:8888/virtualoffice/`)
- **Produksi (Server PMI)**: `https://humas-office.pmijateng.or.id` *(sesuai domain yang dikonfigurasi di aaPanel)*

### Akun Administrator Awal
- **Email / Username**: `admin@pmijateng.or.id` atau `admin`
- **Password Awal**: `Admin@PMI2026!`

> **Penting:** Segera ganti password Administrator setelah login pertama melalui menu **System → Users & Roles**, lalu buat akun individual untuk Kepala Bagian dan seluruh pelaksana.

### Navigasi Utama
- **Sidebar Kiri**: Menu otomatis menyesuaikan **Role & Hak Akses** Anda.
- **Topbar**:
  - **Pencarian Global**: Cari tugas, berita, surat, dokumen Knowledge Base, dan media sekaligus.
  - **AI Shortcut**: Tombol biru cepat menuju **AI Chat Workspace**.
  - **Tema Terang / Gelap**: Ikon bulan/matahari untuk beralih antara Light Mode dan Dark Mode (tersimpan per pengguna).
  - **Lonceng Notifikasi**: Menampilkan jumlah notifikasi belum dibaca.

---

## 2. Struktur Role & Hak Akses

| Role | Wewenang Utama |
| :--- | :--- |
| **Kepala Bagian Humas & Infokom** | Melihat seluruh statistik Command Center, membuat & membagi tugas, menyetujui/meminta revisi/mempublikasikan berita & konten medsos, verifikasi informasi Posko/Logistik, disposisi surat, mengakses semua AI Staff & laporan. |
| **Pelaksana Humas** | Mengelola Newsroom, Siaran Pers, Social Media Center, Creative Studio, Media Library, Media Monitoring, administrasi, dan menggunakan AI Journalist, AI Social Media, AI Creative Designer, AI Media Analyst, AI Orchestrator. |
| **Pelaksana IT & Infokom** | Mengelola AI IT Assistant, Konfigurasi AI Gateway, Automation Center (n8n), Knowledge Base, dan memantau Audit Log / System Log. |
| **Petugas Posko PMI** | Menginput informasi kejadian, layanan, ambulans, layanan MJ, Pusdatin, dan Sitrep pada Information Center, mengunggah dokumentasi, serta menggunakan AI Information Officer. |
| **Pengelola Gudang Logistik** | Menginput data logistik, dokumentasi barang, dan laporan distribusi pada Information Center untuk bahan publikasi Humas. |
| **Administrator Sistem** | Akses penuh manajemen pengguna, matriks role & permission, AI Gateway, pengaturan branding & logo resmi PMI, integrasi Telegram/n8n, backup database, dan audit log. |

---

## 3. Panduan Modul Utama

### 3.1. Command Center & My Workspace
- **Command Center** (`/`): KPI real-time dari database (tugas aktif, selesai, terlambat, surat masuk/keluar, berita terbit, konten medsos, aktivitas AI), grafik status pekerjaan, grafik publikasi 6 bulan terakhir, agenda mendatang, serta log aktivitas staf dan AI.
- **My Workspace** (`/workspace`): Ringkasan kerja pribadi Anda — daftar tugas Anda, riwayat chat AI terakhir, dan draft berita yang sedang Anda tulis.

### 3.2. Virtual Office 2.5D (`/virtual-office`)
- Menampilkan denah kantor isometrik interaktif berisi **Ruang Kepala Bagian**, **Ruang Rapat**, area kerja **7 AI Staff**, dan **Lounge PMI**.
- **Klik avatar/balon status** untuk melihat aktivitas terkini, membuka chat langsung dengan AI Staff, atau memanggil avatar berjalan ke **Ruang Kepala Bagian** / **Ruang Rapat** / **Kembali ke Meja**.
- Gunakan form **Status Live Saya di Kantor** untuk mengubah teks balon status dan lokasi ruangan Anda sendiri.
- Klik **Simulasi Kolaborasi AI** untuk melihat animasi kolaborasi *AI Journalist*, *AI Social Media*, dan *AI Creative Designer*.

### 3.3. AI Staff Office, AI Chat Workspace & AI Orchestrator
- **7 AI Staff** (`/ai/office`): AI Secretary, AI Journalist, AI Social Media Specialist, AI Creative Designer, AI Media Analyst, AI Information Officer, dan AI IT Assistant.
- **AI Chat Workspace** (`/ai/chat`): Pilih AI Staff, aktifkan **Referensi Knowledge Base (RAG)**, unggah lampiran (PDF/DOCX/XLSX/TXT/JPG/PNG), dan gunakan tombol **Copy**, **DOCX**, **PDF**, **Simpan Arsip**, atau **Buat Tugas** pada setiap jawaban AI.
- **AI Orchestrator** (`/ai/orchestrator`): Menjalankan alur kolaborasi multi-agent (*Paket Publikasi Kegiatan*, *Komunikasi Tanggap Darurat*, *Briefing Pimpinan*).
- **Aturan Human-in-the-Loop**: Semua output AI adalah draft dan wajib diperiksa manusia sebelum dipublikasikan atau dikirim.

### 3.4. Modul Communication
- **Newsroom** (`/newsroom`): Tulis berita manual/AI Journalist, riwayat revisi otomatis, alur `Draft → Review → Revisi → Approved → Published`, Siaran Pers, dan Export `.doc` siap website.
- **Social Media Center** (`/social-media`): Content planner IG/FB/X/TikTok/YouTube, AI Caption Generator, persetujuan Kepala Bagian, dan Export CSV.
- **Creative Studio** (`/creative-studio`): Konsep poster/banner/infografis/carousel/videotron, AI Concept & Prompt Generator, serta checklist kepatuhan logo resmi PMI.
- **Media Library** (`/media-library`): Folder kegiatan, upload foto/video dengan thumbnail otomatis, dan **AI Analisis** (Vision) untuk deskripsi foto.
- **Media Monitoring** (`/media-monitoring`): Sumber RSS publik, kliping manual, dan **Analisis AI** untuk sentimen & deteksi isu reputasi.
- **Information Center** (`/information-center`): Input data Posko, Ambulans, Layanan MJ, Pusdatin, Logistik, dan Sitrep → **Verifikasi Kepala Bagian** → **Olahan AI Information Officer**.

### 3.5. Modul Work Management
- **Task Management** (`/tasks`): Kanban Board & List View, checklist progres AJAX, komentar, dan lampiran.
- **Agenda & Meetings** (`/meetings`): Kalender kegiatan, jadwal rapat, notulen, **AI Meeting Assistant**, dan tindak lanjut terhubung ke Task Management.
- **Administration** (`/administration`): Surat Masuk + Disposisi, Surat Keluar + Draft AI Secretary, Nota Dinas, dan Arsip Digital.
- **Knowledge Base (RAG)** (`/knowledge-base`): Upload SOP/SK/Pedoman dengan pembatasan akses per Role dan Q&A RAG lengkap dengan sitasi dokumen sumber.

### 3.6. Reporting & Analytics (`/reports`)
- Pilih rentang tanggal, klik **Generate Ringkasan Eksekutif** (*AI Executive Summary*), dan ekspor laporan ke **PDF**, **Excel (.xls)**, atau **CSV**.

---

## 4. Panduan Administrator Sistem
- **Users & Roles** (`/system/users`): Kelola akun staf & matriks permission per role.
- **AI Configuration** (`/system/ai-config`): Tambah/edit API Key Gemini, OpenAI, OpenAI-Compatible, atau Local Ollama (terenkripsi AES-256), uji koneksi, dan atur model/system prompt per agen.
- **Settings & Backup** (`/system/settings`): Upload Logo Resmi PMI, konfigurasi Telegram Bot + Uji Koneksi, serta Backup & Download SQL database.
- **Automation (n8n)** (`/system/automation`): Kelola webhook outbound, uji trigger, retry log gagal, serta endpoint inbound `/api/webhooks/n8n`.
- **Audit Log** (`/system/audit`): Pantau seluruh aktivitas sistem dan ekspor ke CSV.

---

## 5. Deployment Produksi (Ubuntu 24.04 + aaPanel)
1. Arahkan **Document Root** ke `/public`, aktifkan **SSL HTTPS**, dan atur `.env` (`APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE=true`).
2. Pasang Cron Jobs:
   - `php /www/wwwroot/pmi-humas-ai-office/cron/deadline_reminder.php` (tiap jam)
   - `php /www/wwwroot/pmi-humas-ai-office/cron/media_monitor_fetch.php` (tiap 2 jam)
3. *(Opsional)* Pasang `poppler-utils` dan `tesseract-ocr-ind` untuk ekstraksi PDF & OCR optimal.
