-- ============================================================================
-- PMI VIRTUAL AI OFFICE - UDD PMI JAWA TENGAH (STOK DARAH, MOBILE UNIT, ALAMAT)
-- Sinkronisasi dari https://udd.pmi-jateng.or.id/
-- ============================================================================

CREATE TABLE IF NOT EXISTS udd_units (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(180) NOT NULL,
  normalized_key VARCHAR(160) NOT NULL UNIQUE,
  kab_kota VARCHAR(120) NULL,
  address TEXT NULL,
  maps_url VARCHAR(500) NULL,
  phone VARCHAR(80) NULL,
  email VARCHAR(160) NULL,
  stock_a INT UNSIGNED NOT NULL DEFAULT 0,
  stock_b INT UNSIGNED NOT NULL DEFAULT 0,
  stock_ab INT UNSIGNED NOT NULL DEFAULT 0,
  stock_o INT UNSIGNED NOT NULL DEFAULT 0,
  stock_updated_at VARCHAR(64) NULL,
  synced_at TIMESTAMP NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_udd_kab (kab_kota)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS udd_mobile_units (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  udd_name VARCHAR(180) NOT NULL,
  kab_kota VARCHAR(120) NULL,
  place_name VARCHAR(255) NOT NULL,
  address TEXT NULL,
  maps_url VARCHAR(500) NULL,
  start_time VARCHAR(32) NULL,
  end_time VARCHAR(32) NULL,
  audience VARCHAR(50) NOT NULL DEFAULT 'Umum',
  schedule_date DATE NOT NULL,
  synced_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_udd_mu_date (schedule_date),
  INDEX idx_udd_mu_udd (udd_name)
) ENGINE=InnoDB;
