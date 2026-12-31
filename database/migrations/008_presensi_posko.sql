-- ============================================================================
-- PMI VIRTUAL AI OFFICE - PRESENSI PETUGAS PIKET POSKO MIGRATION
-- Menggunakan master pegawai yang sudah ada: `employees`
-- ============================================================================

CREATE TABLE IF NOT EXISTS presensi_settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nama_posko VARCHAR(190) NOT NULL DEFAULT 'Posko PMI Provinsi Jawa Tengah',
    latitude DECIMAL(10,7) NOT NULL DEFAULT -7.0301750,
    longitude DECIMAL(10,7) NOT NULL DEFAULT 110.4553370,
    radius_meter INT UNSIGNED NOT NULL DEFAULT 100,
    max_gps_accuracy INT UNSIGNED NOT NULL DEFAULT 150,
    session_expiry_days INT UNSIGNED NOT NULL DEFAULT 30,
    geofence_enabled TINYINT(1) NOT NULL DEFAULT 1,
    jadwal_enabled TINYINT(1) NOT NULL DEFAULT 0,
    jadwal_mulai TIME NOT NULL DEFAULT '08:00:00',
    jadwal_selesai TIME NOT NULL DEFAULT '16:00:00',
    toleransi_terlambat_menit INT UNSIGNED NOT NULL DEFAULT 15,
    restrict_to_petugas_list TINYINT(1) NOT NULL DEFAULT 0,
    bot_wa_number VARCHAR(32) NOT NULL DEFAULT '',
    wa_verify_template TEXT NULL,
    wa_reply_success_template TEXT NULL,
    geocoder_provider VARCHAR(40) NOT NULL DEFAULT 'nominatim',
    geocoder_url VARCHAR(255) NOT NULL DEFAULT 'https://nominatim.openstreetmap.org/reverse',
    n8n_webhook_url VARCHAR(255) NOT NULL DEFAULT '',
    updated_by INT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO presensi_settings (
    id, nama_posko, latitude, longitude, radius_meter, max_gps_accuracy,
    session_expiry_days, geofence_enabled, jadwal_enabled, jadwal_mulai, jadwal_selesai,
    toleransi_terlambat_menit, restrict_to_petugas_list, wa_verify_template, wa_reply_success_template
) VALUES (
    1,
    'Posko PMI Provinsi Jawa Tengah',
    -7.0301750,
    110.4553370,
    100,
    150,
    30,
    1,
    0,
    '08:00:00',
    '16:00:00',
    15,
    0,
    'Halo PMI Jateng, saya ingin verifikasi presensi piket posko dengan kode: {KODE}',
    '✅ Verifikasi Presensi Berhasil!\n\nNama: *{NAMA}*\nUnit/Jabatan: {UNIT}\nMasa aktif sesi: {EXPIRY} hari.\n\nSilakan kembali ke browser/halaman presensi Anda untuk melakukan Check-In atau Check-Out.'
);

CREATE TABLE IF NOT EXISTS presensi_petugas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    pegawai_id INT UNSIGNED NOT NULL,
    status_aktif TINYINT(1) NOT NULL DEFAULT 1,
    catatan VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_presensi_petugas_emp (pegawai_id),
    CONSTRAINT fk_presensi_petugas_emp FOREIGN KEY (pegawai_id) REFERENCES employees(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS presensi_sessions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    pegawai_id INT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    device_identifier VARCHAR(255) NULL,
    ip_address VARCHAR(45) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME NOT NULL,
    last_used_at DATETIME NULL,
    revoked_at DATETIME NULL,
    revoked_by INT UNSIGNED NULL,
    status ENUM('active', 'expired', 'revoked') NOT NULL DEFAULT 'active',
    UNIQUE KEY uq_presensi_sess_token (token_hash),
    INDEX idx_presensi_sess_emp_status (pegawai_id, status),
    INDEX idx_presensi_sess_expires (expires_at),
    CONSTRAINT fk_presensi_sess_emp FOREIGN KEY (pegawai_id) REFERENCES employees(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS presensi_verif_challenges (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    challenge_code VARCHAR(32) NOT NULL,
    poll_token_hash CHAR(64) NOT NULL,
    pegawai_id INT UNSIGNED NULL,
    session_id BIGINT UNSIGNED NULL,
    claim_token_encrypted TEXT NULL,
    status ENUM('pending', 'verified', 'failed', 'claimed', 'expired') NOT NULL DEFAULT 'pending',
    status_message VARCHAR(255) NULL,
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_presensi_chal_code (challenge_code),
    UNIQUE KEY uq_presensi_chal_poll (poll_token_hash),
    INDEX idx_presensi_chal_status (status, expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS presensi_log (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    pegawai_id INT UNSIGNED NOT NULL,
    snapshot_nama VARCHAR(150) NOT NULL,
    snapshot_unit VARCHAR(190) NULL,
    snapshot_jabatan VARCHAR(150) NULL,
    snapshot_phone_wa VARCHAR(32) NULL,
    tanggal_presensi DATE NOT NULL,
    checkin_at DATETIME NULL,
    checkin_latitude DECIMAL(10,7) NULL,
    checkin_longitude DECIMAL(10,7) NULL,
    checkin_accuracy DECIMAL(8,2) NULL,
    checkin_address TEXT NULL,
    checkin_distance DECIMAL(10,2) NULL,
    checkout_at DATETIME NULL,
    checkout_latitude DECIMAL(10,7) NULL,
    checkout_longitude DECIMAL(10,7) NULL,
    checkout_accuracy DECIMAL(8,2) NULL,
    checkout_address TEXT NULL,
    checkout_distance DECIMAL(10,2) NULL,
    duration_seconds INT UNSIGNED NULL,
    status ENUM('SEDANG_BERTUGAS', 'SELESAI', 'TERLAMBAT', 'PERLU_VERIFIKASI') NOT NULL DEFAULT 'SEDANG_BERTUGAS',
    anomaly_notes VARCHAR(255) NULL,
    corrected_by INT UNSIGNED NULL,
    corrected_at DATETIME NULL,
    correction_reason TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_presensi_pegawai_tgl (pegawai_id, tanggal_presensi),
    INDEX idx_presensi_log_tgl (tanggal_presensi),
    INDEX idx_presensi_log_status (status),
    CONSTRAINT fk_presensi_log_emp FOREIGN KEY (pegawai_id) REFERENCES employees(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS presensi_verification_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nomor_whatsapp VARCHAR(40) NOT NULL,
    pegawai_id INT UNSIGNED NULL,
    challenge_code VARCHAR(32) NULL,
    status_verifikasi ENUM('verified', 'not_found', 'duplicate', 'inactive', 'not_petugas', 'rate_limited', 'invalid_code', 'invalid_signature') NOT NULL,
    sumber_verifikasi VARCHAR(40) NOT NULL DEFAULT 'wagw',
    waktu_verifikasi DATETIME NOT NULL,
    keterangan VARCHAR(255) NULL,
    ip_address VARCHAR(45) NULL,
    INDEX idx_presensi_vlog_waktu (waktu_verifikasi),
    INDEX idx_presensi_vlog_phone (nomor_whatsapp),
    INDEX idx_presensi_vlog_status (status_verifikasi)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
