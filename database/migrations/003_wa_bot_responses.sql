-- ============================================================================
-- PMI VIRTUAL AI OFFICE - WHATSAPP CHATBOT TABLE-BASED RESPONSES (LAYER 1)
-- ============================================================================

CREATE TABLE IF NOT EXISTS wa_bot_responses (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(150) NOT NULL,
    chat_scope ENUM('both', 'group', 'private') NOT NULL DEFAULT 'both',
    match_type ENUM('contains', 'exact', 'starts_with') NOT NULL DEFAULT 'contains',
    keywords VARCHAR(500) NOT NULL,
    source_type ENUM('static_text', 'db_agendas', 'db_news', 'db_info_verified', 'db_tasks') NOT NULL DEFAULT 'static_text',
    response_text LONGTEXT NULL,
    priority INT NOT NULL DEFAULT 10,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    hit_count INT UNSIGNED NOT NULL DEFAULT 0,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_wa_resp_active (is_active, priority)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
