# PMI HUMAS AI OFFICE
**Intelligent Digital Workplace for Public Relations & Information Technology**  
**Bagian Humas dan Infokom — Palang Merah Indonesia Provinsi Jawa Tengah**

Aplikasi web Virtual Office berbasis Artificial Intelligence menggunakan **PHP Native 8.2+**, **MySQL/MariaDB (PDO Prepared Statements)**, **Bootstrap 5**, **Chart.js**, **DataTables Server-side**, **SweetAlert2**, serta integrasi **AI Gateway (Gemini, OpenAI, OpenAI-Compatible, Local Ollama)**, **RAG**, **n8n Automation**, dan **Telegram Bot**.

---

## Fitur Utama (14 Modul Lengkap)

1. **Command Center & My Workspace**: Dashboard real-time berbasis database (KPI tugas, surat, berita, medsos, aktivitas AI), grafik Chart.js, agenda mendatang, dan global search lintas modul.
2. **AI Staff Office (7 Agen Terspesialisasi + AI Orchestrator)**:
   - AI Secretary, AI Journalist, AI Social Media Specialist, AI Creative Designer, AI Media Analyst, AI Information Officer, AI IT Assistant.
   - AI Orchestrator untuk kolaborasi multi-agent dengan mekanisme **Human-in-the-Loop** (AI tidak pernah menerbitkan atau mengirim surat tanpa persetujuan manusia).
3. **AI Chat Workspace**: Multi-agent chat, upload dokumen (PDF, DOCX, XLSX, TXT, JPG, PNG), referensi RAG internal, export DOCX/PDF, simpan ke arsip, dan konversi ke Task.
4. **Newsroom**: Editor berita, bantuan AI Journalist 5W+1H, riwayat revisi, alur persetujuan (`Draft → Review → Revisi → Approved → Published`), Siaran Pers, dan export siap website.
5. **Social Media Center**: Kalender konten Instagram/Facebook/X/TikTok/YouTube, generator caption AI, approval workflow, analitik, dan export CSV.
6. **Creative Studio**: Manajemen konsep poster/banner/infografis/carousel/videotron, prompt generator AI, dan checklist kepatuhan logo resmi PMI.
7. **Media Library**: Folder per kegiatan, upload foto/video dengan thumbnail otomatis (GD), metadata, dan **AI Image Analysis** (Vision).
8. **Media Monitoring**: Manajemen sumber RSS publik yang diizinkan, penarikan feed, kliping manual, analisis sentimen & peringatan reputasi dengan AI Media Analyst.
9. **Information Center**: Pengelolaan data Posko, Ambulans, Layanan MJ, Pusdatin, dan Logistik dengan workflow verifikasi sebelum diolah AI Information Officer.
10. **Task Management**: Kanban Board & List View, penugasan PIC & tim, checklist progres AJAX, komentar, dan lampiran.
11. **Administration**: Surat masuk + disposisi + notifikasi Telegram/n8n, surat keluar + draft AI Secretary, nota dinas, dan arsip digital.
12. **Knowledge Base (RAG)**: Upload SOP/SK/Pedoman, ekstraksi teks & chunking otomatis, pembatasan akses dokumen per Role, dan pencarian Q&A dengan sitasi sumber.
13. **Agenda & Meeting Management**: Kalender kegiatan, jadwal rapat, persetujuan rekaman, notulen, **AI Meeting Assistant**, dan tindak lanjut terhubung ke Task Management.
14. **Reporting & Analytics**: Laporan periode dengan export **PDF, Excel, CSV**, serta **AI Executive Summary**.

---

## Instalasi Lokal (MAMP / macOS)

1. Salin konfigurasi environment:
   ```bash
   cp .env.example .env
   ```
2. Sesuaikan koneksi database MAMP di `.env` (`DB_PORT=8889`, `DB_SOCKET=/Applications/MAMP/tmp/mysql/mysql.sock`, `DB_USERNAME=root`, `DB_PASSWORD=root`).
3. Jalankan installer database (membuat database, 52 tabel, 6 role, 42 permission, akun admin awal, dan 7 AI Staff):
   ```bash
   php scripts/install.php
   ```
4. Buka di browser:
   - `http://localhost:8888/virtualoffice/public/` (atau `http://localhost:8888/virtualoffice/`)
5. Login Administrator Awal:
   - **Email / Username**: `admin@pmijateng.or.id` / `admin`
   - **Password**: `Admin@PMI2026!` *(segera ganti setelah login pertama)*

---

## Deployment Produksi (Ubuntu Server 24.04 + aaPanel)

1. **Prasyarat Server (aaPanel)**:
   - PHP 8.2 / 8.3 / 8.4 (ekstensi aktif: `pdo_mysql`, `curl`, `gd`, `mbstring`, `fileinfo`, `openssl`, `zip`, `xml`).
   - MariaDB 10.6+ / MySQL 8.0+.
   - Opsional untuk ekstraksi PDF/OCR optimal:
     ```bash
     sudo apt update && sudo apt install -y poppler-utils tesseract-ocr tesseract-ocr-ind
     ```
2. **Konfigurasi Website di aaPanel**:
   - Arahkan **Running Directory / Document Root** ke `/www/wwwroot/virtualoffice.pmi-jateng.or.id/public`.
   - Aktifkan **SSL HTTPS** (Let's Encrypt) dan set `SESSION_SECURE=true`, `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://virtualoffice.pmi-jateng.or.id` di `.env`.
   - **Nginx URL Rewrite**:
     ```nginx
     location / {
         try_files $uri $uri/ /index.php?$query_string;
     }
     location ~ /\.(env|git|htaccess) {
         deny all;
     }
     ```
3. **Permission Direktori**:
   ```bash
   chown -R www:www storage public/uploads
   chmod -R 755 storage public/uploads
   ```
4. **Cron Jobs (aaPanel → Cron)**:
   - Pengingat deadline tugas (setiap jam):
     `php /www/wwwroot/virtualoffice.pmi-jateng.or.id/cron/deadline_reminder.php`
   - Penarikan RSS Media Monitoring (setiap 2 jam):
     `php /www/wwwroot/virtualoffice.pmi-jateng.or.id/cron/media_monitor_fetch.php`
5. **Konfigurasi AI & Integrasi**:
   - Masuk sebagai Administrator → **Sistem → AI Configuration** untuk mengisi API Key Gemini / OpenAI / OpenAI-Compatible / Local Ollama (tersimpan terenkripsi AES-256, tidak pernah dikirim ke browser).
   - Masuk ke **Sistem → Settings & Backup** untuk mengunggah **Logo Resmi PMI Provinsi Jawa Tengah** dan mengisi Bot Token Telegram.
   - Masuk ke **Sistem → Automation (n8n)** untuk mendaftarkan URL Webhook n8n.

---

## Pengujian Otomatis

```bash
php tests/run_tests.php
```
