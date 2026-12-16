-- ============================================================================
-- PMI VIRTUAL AI OFFICE - REAL-TIME BMKG EARTHQUAKE ALERT
-- Sumber resmi: https://data.bmkg.go.id/DataMKG/TEWS/
-- ============================================================================

CREATE TABLE IF NOT EXISTS bmkg_earthquakes (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  event_key VARCHAR(120) NOT NULL UNIQUE,
  event_datetime VARCHAR(64) NULL,
  tanggal VARCHAR(40) NULL,
  jam VARCHAR(40) NULL,
  magnitude DECIMAL(4,1) NOT NULL DEFAULT 0.0,
  kedalaman VARCHAR(40) NULL,
  lintang VARCHAR(40) NULL,
  bujur VARCHAR(40) NULL,
  coordinates VARCHAR(64) NULL,
  wilayah VARCHAR(255) NOT NULL,
  potensi VARCHAR(255) NULL,
  dirasakan TEXT NULL,
  shakemap_url VARCHAR(255) NULL,
  source_feed ENUM('autogempa','dirasakan') NOT NULL DEFAULT 'autogempa',
  alert_sent TINYINT(1) NOT NULL DEFAULT 0,
  sent_to_groups TEXT NULL,
  sent_at TIMESTAMP NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_bmkg_created (created_at),
  INDEX idx_bmkg_mag (magnitude)
) ENGINE=InnoDB;
