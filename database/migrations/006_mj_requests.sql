-- ============================================================================
-- PMI VIRTUAL AI OFFICE - LAYANAN MOBIL JENAZAH (MJ)
-- Form Publik + Auto-Share ke Grup WhatsApp Layanan MJ
-- ============================================================================

CREATE TABLE IF NOT EXISTS mj_requests (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  request_code VARCHAR(32) NOT NULL UNIQUE,
  applicant_name VARCHAR(150) NOT NULL,
  applicant_address TEXT NOT NULL,
  applicant_phone VARCHAR(40) NOT NULL,
  applicant_relation VARCHAR(80) NOT NULL,
  deceased_name VARCHAR(150) NOT NULL,
  deceased_address TEXT NOT NULL,
  pickup_location VARCHAR(255) NOT NULL,
  destination_location VARCHAR(255) NOT NULL,
  delivery_date DATE NOT NULL,
  delivery_time VARCHAR(32) NULL,
  notes TEXT NULL,
  status ENUM('pending','confirmed','dispatched','completed','cancelled') NOT NULL DEFAULT 'pending',
  wa_group_sent TINYINT(1) NOT NULL DEFAULT 0,
  wa_group_jid VARCHAR(160) NULL,
  wa_send_error VARCHAR(255) NULL,
  handled_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at TIMESTAMP NULL,
  INDEX idx_mj_status_date (status, delivery_date)
) ENGINE=InnoDB;
