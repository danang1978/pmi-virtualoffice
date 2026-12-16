-- ============================================================================
-- PMI HUMAS AI OFFICE - WHATSAPP AI CHATBOT MODULE MIGRATION
-- ============================================================================

CREATE TABLE IF NOT EXISTS wa_bot_settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    is_enabled TINYINT(1) NOT NULL DEFAULT 1,
    wagw_base_url VARCHAR(255) NOT NULL DEFAULT 'https://wagw.pmi-jateng.or.id',
    wagw_device_key VARCHAR(120) NOT NULL DEFAULT '',
    wagw_token_encrypted TEXT NULL,
    wagw_hmac_secret_encrypted TEXT NULL,
    bot_mention_id VARCHAR(80) NOT NULL DEFAULT '',

    -- Personal (Private DM) Controls
    allow_private_chat TINYINT(1) NOT NULL DEFAULT 1,
    private_mode ENUM('all', 'whitelist_only', 'blacklist') NOT NULL DEFAULT 'all',
    private_system_prompt TEXT NULL,

    -- Group Chat Controls
    allow_group_chat TINYINT(1) NOT NULL DEFAULT 1,
    group_mode ENUM('all_groups', 'whitelist_only', 'blacklist') NOT NULL DEFAULT 'all_groups',
    group_trigger_mode ENUM('keyword_or_mention', 'keyword_only', 'mention_only', 'always') NOT NULL DEFAULT 'keyword_or_mention',
    group_trigger_keywords VARCHAR(255) NOT NULL DEFAULT 'PMI, Halo PMI, Tanya PMI',
    group_reply_to_bot TINYINT(1) NOT NULL DEFAULT 1,
    group_system_prompt TEXT NULL,

    -- AI & Knowledge Base Controls
    ai_agent_id INT UNSIGNED NULL,
    use_rag TINYINT(1) NOT NULL DEFAULT 1,
    use_verified_info TINYINT(1) NOT NULL DEFAULT 1,
    max_tokens INT UNSIGNED NOT NULL DEFAULT 350,

    updated_by INT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wa_bot_rules (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    chat_type ENUM('group', 'private') NOT NULL DEFAULT 'group',
    jid_or_phone VARCHAR(160) NOT NULL,
    label VARCHAR(150) NOT NULL,
    access_action ENUM('allow', 'block', 'custom_prompt') NOT NULL DEFAULT 'allow',
    custom_prompt TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_wa_rule_jid (chat_type, jid_or_phone)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wa_messages (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    external_message_id VARCHAR(120) NULL,
    chat_type ENUM('private', 'group') NOT NULL DEFAULT 'private',
    sender_phone VARCHAR(80) NULL,
    sender_name VARCHAR(150) NULL,
    chat_jid VARCHAR(160) NULL,
    incoming_text TEXT NOT NULL,
    reply_text LONGTEXT NULL,
    rag_used TINYINT(1) NOT NULL DEFAULT 0,
    model_used VARCHAR(120) NULL,
    status ENUM('replied', 'ignored', 'blocked', 'error', 'outbound_manual') NOT NULL DEFAULT 'replied',
    reason VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_wa_msg_created (created_at),
    INDEX idx_wa_msg_type (chat_type, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO wa_bot_settings (
    id, is_enabled, wagw_base_url, allow_private_chat, private_mode, private_system_prompt,
    allow_group_chat, group_mode, group_trigger_mode, group_trigger_keywords, group_reply_to_bot, group_system_prompt,
    use_rag, use_verified_info, max_tokens
) VALUES (
    1, 1, 'https://wagw.pmi-jateng.or.id', 1, 'all',
    'Anda adalah Asisten Virtual WhatsApp PMI Provinsi Jawa Tengah untuk layanan pesan pribadi. Jawab dalam Bahasa Indonesia yang ramah, profesional, ringkas, dan faktual. Jangan mengarang jadwal, nomor telepon, stok darah, atau data operasional yang tidak ada di referensi.',
    1, 'all_groups', 'keyword_or_mention', 'PMI, Halo PMI, Tanya PMI', 1,
    'Anda adalah Asisten Virtual PMI Provinsi Jawa Tengah di grup WhatsApp. Jawab singkat, jelas, sopan, langsung ke inti pertanyaan tanpa pembukaan bertele-tele. Jangan mengarang data kejadian atau identitas.',
    1, 1, 350
);
