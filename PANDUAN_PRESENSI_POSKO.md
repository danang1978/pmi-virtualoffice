# Panduan Modul Presensi Petugas Piket Posko
**Virtual Office PMI Provinsi Jawa Tengah (`https://virtualoffice.pmi-jateng.or.id`)**

---

## 1. Gambaran Umum & Arsitektur Sistem

Modul **Presensi Petugas Piket Posko** terintegrasi secara native ke dalam Virtual Office PMI Jawa Tengah tanpa memisahkan aplikasi atau menduplikasi tabel master pegawai (`employees`).

```mermaid
flowchart LR
    U[Browser Petugas / HP] -->|1. Buka /presensi| VO[Virtual Office PHP]
    VO -->|2. Generate VERIF-XXXX + link wa.me| U
    U -->|3. Kirim WA via tombol| WA[WhatsApp Petugas]
    WA --> WAGW[WAGW Engine]
    WAGW -->|4a. Direct Webhook HMAC| WH[/api/webhooks/wagw atau /api/presensi/verify-webhook]
    WAGW -->|4b. Optional n8n| N8N[n8n Workflow]
    N8N -->|X-PMI-Webhook-Secret| WH
    WH -->|5. Cocokkan nomor WA di tabel employees| DB[(MySQL/MariaDB)]
    VO -->|6. Polling /presensi/verify-status -> Set Cookie HttpOnly| U
    U -->|7. GPS + Haversine Geofence Check-In / Check-Out| VO
```

### Prinsip Keamanan & Identitas
- **Satu tautan untuk semua petugas**: `https://virtualoffice.pmi-jateng.or.id/presensi`.
- **Tanpa input nama / nomor WA / PIN / login Virtual Office**.
- **Nomor WhatsApp hanya dipercaya dari payload inbound WAGW** (terverifikasi HMAC `X-WAGW-Signature` atau `X-PMI-Webhook-Secret` dari n8n).
- **Cookie sesi `pmi_presensi_session`** bersifat `HttpOnly`, `Secure` (saat HTTPS), `SameSite=Lax`, menyimpan token acak 256-bit yang hanya disimpan hash SHA-256-nya di tabel `presensi_sessions`.

---

## 2. Alur Kerja

### A. Alur Verifikasi WhatsApp (Hanya 1x Per Perangkat/Sesi)
1. Petugas membuka `https://virtualoffice.pmi-jateng.or.id/presensi`.
2. Jika belum memiliki cookie sesi aktif, sistem membuat tantangan satu kali (`VERIF-XXXXXXXX`) dan menampilkan tombol **VERIFIKASI MELALUI WHATSAPP**.
3. Petugas menekan tombol tersebut → WhatsApp terbuka menuju nomor bot PMI dengan pesan kode verifikasi otomatis.
4. Petugas menekan **Kirim**.
5. WAGW meneruskan pesan ke Virtual Office (`/api/webhooks/wagw` atau `/api/presensi/verify-webhook`).
6. Sistem menormalisasi nomor pengirim asli ke format `628xxxxxxxxxx` dan mencocokkannya dengan kolom `phone_wa` pada tabel `employees`:
   - Tidak ditemukan → ditolak (`not_found`), diminta menghubungi admin.
   - Terdaftar > 1 pegawai → ditolak (`duplicate`), tidak memilih otomatis.
   - Pegawai nonaktif → ditolak (`inactive`).
   - Ditemukan & aktif → sesi dibuat (`presensi_sessions`), browser melakukan klaim token via `/presensi/verify-status`, dan halaman presensi langsung terbuka.

### B. Alur Presensi Harian (Check-In & Check-Out)
1. Browser meminta izin GPS (`Geolocation API`).
2. Koordinat (`latitude`, `longitude`, `accuracy`) dikirim ke `/presensi/check-location`.
3. Server menghitung jarak menggunakan rumus **Haversine** terhadap koordinat posko dan memeriksa batas akurasi GPS.
4. Jika valid dan di dalam radius, tombol **CHECK-IN PIKET POSKO** aktif (atau **CHECK-OUT PIKET POSKO** jika sudah check-in).
5. Saat Check-Out, server otomatis menghitung `duration_seconds = checkout_at - checkin_at` menggunakan jam server (`Asia/Jakarta`).

---

## 3. Struktur Database (`database/migrations/008_presensi_posko.sql`)

| Tabel | Fungsi |
| :--- | :--- |
| `presensi_settings` | Pengaturan nama posko, koordinat, radius meter, batas akurasi GPS, masa berlaku sesi, geofencing ON/OFF, jadwal piket, toleransi terlambat, template WA, geocoder, n8n URL. |
| `presensi_petugas` | Daftar opsional petugas piket aktif yang berelasi ke `employees.id` (aktif bila `restrict_to_petugas_list = 1`). |
| `presensi_sessions` | Menyimpan `token_hash` (SHA-256), `pegawai_id`, `expires_at`, `last_used_at`, dan status pencabutan (`revoked_at`). |
| `presensi_verif_challenges` | Menyimpan kode `VERIF-XXXXXXXX` sementara (berlaku 10 menit) dan token klaim terenkripsi satu kali pakai. |
| `presensi_log` | Catatan check-in/check-out, koordinat, akurasi, jarak, alamat hasil reverse geocoding, durasi, status (`SEDANG_BERTUGAS`, `SELESAI`, `TERLAMBAT`, `PERLU_VERIFIKASI`), serta metadata koreksi admin. Memiliki unique key `(pegawai_id, tanggal_presensi)`. |
| `presensi_verification_logs` | Log setiap percobaan verifikasi WA (`verified`, `not_found`, `duplicate`, `inactive`, `not_petugas`, `rate_limited`, `invalid_code`, `invalid_signature`). |

---

## 4. Daftar Endpoint

### Publik (Tanpa Login Virtual Office)
- `GET /presensi` — Halaman utama presensi & verifikasi WA.
- `GET /presensi/verify-status?poll_token=...` — Polling status verifikasi & set cookie `HttpOnly`.
- `POST /presensi/verify-refresh` — Membuat kode verifikasi baru (CSRF + rate limit).
- `POST /presensi/check-location` — Validasi jarak Haversine & akurasi GPS di server.
- `POST /presensi/checkin` — Transaksi Check-In server-time.
- `POST /presensi/checkout` — Transaksi Check-Out server-time & hitung durasi.
- `POST /presensi/logout-session` — Mencabut sesi perangkat saat ini.

### Webhook Integrasi WAGW / n8n
- `POST /api/webhooks/wagw` — Endpoint inbound WAGW yang sudah ada (otomatis mendeteksi pesan `VERIF-XXXXXXXX` pada chat pribadi).
- `POST /api/presensi/verify-webhook` — Endpoint khusus verifikasi presensi (mendukung `X-WAGW-Signature` HMAC SHA-256 maupun `X-PMI-Webhook-Secret` dari n8n).

### Administrator Virtual Office (`auth` + permission `admin_office.view` / `admin_office.manage`)
- `GET /presensi-posko` — Dashboard monitoring, filter, sesi aktif, petugas, pengaturan, riwayat verifikasi, & audit log.
- `GET /presensi-posko/detail/{id}` — Detail presensi, peta Leaflet (posko, radius, check-in, check-out), & form koreksi.
- `POST /presensi-posko/{id}/correct` — Koreksi jam/status dengan alasan wajib + pencatatan `audit_logs`.
- `POST /presensi-posko/settings` — Simpan pengaturan posko, geofencing, jadwal, dan template WA.
- `POST /presensi-posko/petugas/toggle` — Aktif/nonaktifkan petugas pada `presensi_petugas`.
- `POST /presensi-posko/sessions/{id}/revoke` — Cabut sesi perangkat petugas.
- `GET /presensi-posko/export?format=excel|csv|pdf` — Export laporan presensi.

---

## 5. Cara Mengatur Koordinat, Radius, WAGW, dan n8n

1. **Koordinat & Radius Posko**:
   - Buka menu **Work Management → Presensi Piket Posko → Pengaturan Posko & Jadwal**.
   - Klik langsung titik lokasi posko pada peta interaktif (atau isi `Latitude` dan `Longitude`), atur `Radius (meter)` (default `100` meter) dan `Maks. Akurasi GPS` (default `150` meter), lalu klik **Simpan**.
2. **Integrasi WAGW**:
   - Jika WAGW sudah mengarah ke `https://virtualoffice.pmi-jateng.or.id/api/webhooks/wagw`, **tidak perlu mengubah konfigurasi WAGW**; pesan `VERIF-XXXXXXXX` otomatis diproses.
   - Pastikan nomor WhatsApp bot diisi pada kolom **Nomor WhatsApp Bot WAGW** di tab Pengaturan jika berbeda dari nomor default sistem.
3. **Integrasi n8n (Opsional)**:
   - Tambahkan HTTP Request node ke `POST https://virtualoffice.pmi-jateng.or.id/api/presensi/verify-webhook` dengan header `X-PMI-Webhook-Secret: <N8N_WEBHOOK_SECRET>` apabila webhook WAGW Anda melewati n8n terlebih dahulu.

---

## 6. Koreksi Data & Troubleshooting

- **Koreksi Presensi**: Buka **Data Presensi → Detail**, isi jam Check-In/Check-Out, pilih status, dan isi **Alasan Koreksi**. Data lama dan baru tersimpan otomatis di `audit_logs`.
- **Nomor WA Tidak Terdaftar**: Pastikan nomor WA petugas sudah diisi pada menu **Data Pegawai & Ultah** (`employees.phone_wa`) dengan status pegawai **Aktif**.
- **Lokasi di Luar Radius**: Pastikan GPS HP dalam mode Akurasi Tinggi (*High Accuracy*) dan berada di dalam radius yang ditetapkan admin.
- **Reverse Geocoding Gagal**: Koordinat GPS tetap tersimpan normal; kolom alamat akan berisi `-` bila layanan Nominatim sedang sibuk/tidak terjangkau.
