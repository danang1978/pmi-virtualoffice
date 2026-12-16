-- ============================================================================
-- PMI VIRTUAL AI OFFICE - EMPLOYEES, PENGURUS & WA BIRTHDAY GREETING MIGRATION
-- ============================================================================

CREATE TABLE IF NOT EXISTS employees (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    department_id INT UNSIGNED NULL,
    person_type ENUM('pegawai', 'pengurus') NOT NULL DEFAULT 'pegawai',
    unit_name VARCHAR(150) NULL,
    bagian_name VARCHAR(150) NULL,
    seksi_name VARCHAR(150) NULL,
    nip VARCHAR(64) NULL,
    name VARCHAR(150) NOT NULL,
    position VARCHAR(150) NULL,
    employment_status ENUM('tetap', 'kontrak', 'relawan', 'pengurus', 'magang') NOT NULL DEFAULT 'tetap',
    phone_wa VARCHAR(32) NULL,
    wa_group_jid VARCHAR(160) NULL,
    email VARCHAR(190) NULL,
    birth_date DATE NULL,
    join_date DATE NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    INDEX idx_emp_birth (birth_date),
    INDEX idx_emp_dept (department_id),
    INDEX idx_emp_type_active (person_type, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS employee_birthday_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employee_id INT UNSIGNED NOT NULL,
    birthday_year SMALLINT UNSIGNED NOT NULL,
    sent_group TINYINT(1) NOT NULL DEFAULT 0,
    sent_private TINYINT(1) NOT NULL DEFAULT 0,
    notes VARCHAR(255) NULL,
    sent_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_emp_bday_year (employee_id, birthday_year),
    CONSTRAINT fk_bday_emp FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
