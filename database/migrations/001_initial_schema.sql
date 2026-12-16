-- ============================================================================
-- PMI HUMAS AI OFFICE - DATABASE SCHEMA (MySQL 8.0 / MariaDB 10.6+)
-- Palang Merah Indonesia Provinsi Jawa Tengah
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. DEPARTMENTS
CREATE TABLE IF NOT EXISTS departments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(32) NOT NULL UNIQUE,
    name VARCHAR(150) NOT NULL,
    description TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. USERS
CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    department_id INT UNSIGNED NULL,
    name VARCHAR(150) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    username VARCHAR(80) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    job_title VARCHAR(150) NULL,
    phone VARCHAR(30) NULL,
    telegram_chat_id VARCHAR(64) NULL,
    avatar_path VARCHAR(255) NULL,
    api_token VARCHAR(128) NULL UNIQUE,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_login_at TIMESTAMP NULL DEFAULT NULL,
    last_login_ip VARCHAR(45) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    INDEX idx_users_active (is_active),
    INDEX idx_users_dept (department_id),
    CONSTRAINT fk_users_department FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. USER PROFILES
CREATE TABLE IF NOT EXISTS user_profiles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL UNIQUE,
    nip_pmi VARCHAR(64) NULL,
    bio TEXT NULL,
    theme_preference ENUM('light', 'dark') NOT NULL DEFAULT 'light',
    dashboard_widgets JSON NULL,
    notification_prefs JSON NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_user_profiles_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. ROLES
CREATE TABLE IF NOT EXISTS roles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(64) NOT NULL UNIQUE,
    name VARCHAR(120) NOT NULL,
    description TEXT NULL,
    is_system TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. PERMISSIONS
CREATE TABLE IF NOT EXISTS permissions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(100) NOT NULL UNIQUE,
    name VARCHAR(150) NOT NULL,
    module VARCHAR(64) NOT NULL,
    description VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_permissions_module (module)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. ROLE_PERMISSIONS
CREATE TABLE IF NOT EXISTS role_permissions (
    role_id INT UNSIGNED NOT NULL,
    permission_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (role_id, permission_id),
    CONSTRAINT fk_rp_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
    CONSTRAINT fk_rp_permission FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. USER_ROLES
CREATE TABLE IF NOT EXISTS user_roles (
    user_id INT UNSIGNED NOT NULL,
    role_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (user_id, role_id),
    CONSTRAINT fk_ur_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_ur_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. SETTINGS
CREATE TABLE IF NOT EXISTS settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    setting_group VARCHAR(64) NOT NULL DEFAULT 'general',
    setting_key VARCHAR(120) NOT NULL UNIQUE,
    setting_value LONGTEXT NULL,
    is_encrypted TINYINT(1) NOT NULL DEFAULT 0,
    updated_by INT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_settings_group (setting_group),
    CONSTRAINT fk_settings_user FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. AI PROVIDERS
CREATE TABLE IF NOT EXISTS ai_providers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    driver ENUM('gemini', 'openai', 'openai_compatible', 'local') NOT NULL,
    api_endpoint VARCHAR(255) NOT NULL,
    api_key_encrypted TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    priority INT NOT NULL DEFAULT 10,
    monthly_token_limit BIGINT UNSIGNED NOT NULL DEFAULT 0,
    last_tested_at TIMESTAMP NULL DEFAULT NULL,
    last_test_status VARCHAR(50) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_ai_providers_active (is_active, priority)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. AI MODELS
CREATE TABLE IF NOT EXISTS ai_models (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider_id INT UNSIGNED NOT NULL,
    model_id VARCHAR(120) NOT NULL,
    display_name VARCHAR(150) NOT NULL,
    capabilities JSON NULL,
    max_tokens INT UNSIGNED NOT NULL DEFAULT 4096,
    cost_input_per_1k DECIMAL(10, 6) NOT NULL DEFAULT 0.000000,
    cost_output_per_1k DECIMAL(10, 6) NOT NULL DEFAULT 0.000000,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_provider_model (provider_id, model_id),
    CONSTRAINT fk_ai_models_provider FOREIGN KEY (provider_id) REFERENCES ai_providers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. AI AGENTS (AI STAFF OFFICE)
CREATE TABLE IF NOT EXISTS ai_agents (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(64) NOT NULL UNIQUE,
    name VARCHAR(120) NOT NULL,
    role_title VARCHAR(150) NOT NULL,
    description TEXT NULL,
    avatar_icon VARCHAR(64) NOT NULL DEFAULT 'fa-robot',
    accent_color VARCHAR(20) NOT NULL DEFAULT '#2563EB',
    system_prompt LONGTEXT NOT NULL,
    model_id INT UNSIGNED NULL,
    temperature DECIMAL(3, 2) NOT NULL DEFAULT 0.50,
    max_tokens INT UNSIGNED NOT NULL DEFAULT 2048,
    allowed_roles JSON NULL,
    prompt_templates JSON NULL,
    status ENUM('online', 'busy', 'maintenance', 'disabled') NOT NULL DEFAULT 'online',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_ai_agents_model FOREIGN KEY (model_id) REFERENCES ai_models(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. AI AGENT TOOLS
CREATE TABLE IF NOT EXISTS ai_agent_tools (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    agent_id INT UNSIGNED NOT NULL,
    tool_key VARCHAR(80) NOT NULL,
    tool_name VARCHAR(120) NOT NULL,
    description VARCHAR(255) NULL,
    config JSON NULL,
    is_enabled TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_agent_tool (agent_id, tool_key),
    CONSTRAINT fk_agent_tools_agent FOREIGN KEY (agent_id) REFERENCES ai_agents(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. AI CONVERSATIONS
CREATE TABLE IF NOT EXISTS ai_conversations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    agent_id INT UNSIGNED NULL,
    title VARCHAR(255) NOT NULL DEFAULT 'Percakapan Baru',
    context_type VARCHAR(50) NULL,
    context_id BIGINT UNSIGNED NULL,
    is_archived TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    INDEX idx_ai_conv_user (user_id, updated_at),
    INDEX idx_ai_conv_agent (agent_id),
    CONSTRAINT fk_ai_conv_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_ai_conv_agent FOREIGN KEY (agent_id) REFERENCES ai_agents(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. AI MESSAGES
CREATE TABLE IF NOT EXISTS ai_messages (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    conversation_id BIGINT UNSIGNED NOT NULL,
    sender_type ENUM('user', 'assistant', 'system', 'orchestrator') NOT NULL,
    agent_id INT UNSIGNED NULL,
    content LONGTEXT NOT NULL,
    attachments JSON NULL,
    rag_sources JSON NULL,
    tokens_prompt INT UNSIGNED NOT NULL DEFAULT 0,
    tokens_completion INT UNSIGNED NOT NULL DEFAULT 0,
    model_used VARCHAR(120) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ai_msg_conv (conversation_id, created_at),
    CONSTRAINT fk_ai_msg_conv FOREIGN KEY (conversation_id) REFERENCES ai_conversations(id) ON DELETE CASCADE,
    CONSTRAINT fk_ai_msg_agent FOREIGN KEY (agent_id) REFERENCES ai_agents(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 15. AI USAGE LOGS
CREATE TABLE IF NOT EXISTS ai_usage_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NULL,
    agent_id INT UNSIGNED NULL,
    provider_id INT UNSIGNED NULL,
    model_name VARCHAR(120) NOT NULL,
    action_type VARCHAR(80) NOT NULL DEFAULT 'chat',
    prompt_tokens INT UNSIGNED NOT NULL DEFAULT 0,
    completion_tokens INT UNSIGNED NOT NULL DEFAULT 0,
    total_tokens INT UNSIGNED NOT NULL DEFAULT 0,
    estimated_cost DECIMAL(12, 6) NOT NULL DEFAULT 0.000000,
    latency_ms INT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('success', 'error', 'fallback') NOT NULL DEFAULT 'success',
    error_message TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ai_usage_date (created_at),
    INDEX idx_ai_usage_user (user_id),
    CONSTRAINT fk_ai_usage_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_ai_usage_agent FOREIGN KEY (agent_id) REFERENCES ai_agents(id) ON DELETE SET NULL,
    CONSTRAINT fk_ai_usage_provider FOREIGN KEY (provider_id) REFERENCES ai_providers(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 16. DOCUMENT CATEGORIES
CREATE TABLE IF NOT EXISTS document_categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(80) NOT NULL UNIQUE,
    name VARCHAR(120) NOT NULL,
    description VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 17. DOCUMENTS (Arsip Digital)
CREATE TABLE IF NOT EXISTS documents (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id INT UNSIGNED NULL,
    title VARCHAR(255) NOT NULL,
    document_number VARCHAR(100) NULL,
    description TEXT NULL,
    file_path VARCHAR(500) NOT NULL,
    file_name VARCHAR(255) NOT NULL,
    mime_type VARCHAR(120) NOT NULL,
    file_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
    extracted_text LONGTEXT NULL,
    access_level ENUM('public_internal', 'humas_only', 'leadership', 'restricted') NOT NULL DEFAULT 'public_internal',
    allowed_roles JSON NULL,
    uploaded_by INT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    INDEX idx_docs_cat (category_id),
    INDEX idx_docs_access (access_level),
    CONSTRAINT fk_docs_category FOREIGN KEY (category_id) REFERENCES document_categories(id) ON DELETE SET NULL,
    CONSTRAINT fk_docs_uploader FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 18. KNOWLEDGE BASE
CREATE TABLE IF NOT EXISTS knowledge_base (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category VARCHAR(80) NOT NULL DEFAULT 'SOP',
    title VARCHAR(255) NOT NULL,
    summary TEXT NULL,
    content LONGTEXT NULL,
    file_path VARCHAR(500) NULL,
    file_name VARCHAR(255) NULL,
    version VARCHAR(32) NOT NULL DEFAULT '1.0',
    access_roles JSON NULL,
    is_indexed TINYINT(1) NOT NULL DEFAULT 0,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    INDEX idx_kb_cat (category),
    CONSTRAINT fk_kb_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 19. KNOWLEDGE CHUNKS (RAG)
CREATE TABLE IF NOT EXISTS knowledge_chunks (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    knowledge_id BIGINT UNSIGNED NOT NULL,
    chunk_index INT UNSIGNED NOT NULL DEFAULT 0,
    section_ref VARCHAR(120) NULL,
    content TEXT NOT NULL,
    keywords TEXT NULL,
    token_estimate INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_kc_kb (knowledge_id),
    FULLTEXT INDEX ft_kc_content (content, keywords),
    CONSTRAINT fk_kc_kb FOREIGN KEY (knowledge_id) REFERENCES knowledge_base(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 20. TASKS
CREATE TABLE IF NOT EXISTS tasks (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    description LONGTEXT NULL,
    priority ENUM('low', 'medium', 'high', 'urgent') NOT NULL DEFAULT 'medium',
    status ENUM('backlog', 'todo', 'in_progress', 'review', 'completed', 'cancelled') NOT NULL DEFAULT 'todo',
    start_date DATE NULL,
    due_date DATETIME NULL,
    completed_at DATETIME NULL,
    progress TINYINT UNSIGNED NOT NULL DEFAULT 0,
    source_module VARCHAR(64) NULL,
    source_id BIGINT UNSIGNED NULL,
    created_by INT UNSIGNED NULL,
    assigned_lead_id INT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    INDEX idx_tasks_status (status),
    INDEX idx_tasks_due (due_date),
    INDEX idx_tasks_lead (assigned_lead_id),
    CONSTRAINT fk_tasks_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_tasks_lead FOREIGN KEY (assigned_lead_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 21. TASK ASSIGNMENTS
CREATE TABLE IF NOT EXISTS task_assignments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    task_id BIGINT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    role_in_task VARCHAR(64) NOT NULL DEFAULT 'member',
    assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_task_user (task_id, user_id),
    CONSTRAINT fk_ta_task FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,
    CONSTRAINT fk_ta_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 22. TASK COMMENTS
CREATE TABLE IF NOT EXISTS task_comments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    task_id BIGINT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    comment TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_tc_task FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,
    CONSTRAINT fk_tc_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 23. TASK ATTACHMENTS
CREATE TABLE IF NOT EXISTS task_attachments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    task_id BIGINT UNSIGNED NOT NULL,
    file_name VARCHAR(255) NOT NULL,
    file_path VARCHAR(500) NOT NULL,
    mime_type VARCHAR(120) NOT NULL,
    file_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
    uploaded_by INT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_tatt_task FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,
    CONSTRAINT fk_tatt_user FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 24. TASK CHECKLISTS
CREATE TABLE IF NOT EXISTS task_checklists (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    task_id BIGINT UNSIGNED NOT NULL,
    item_text VARCHAR(255) NOT NULL,
    is_done TINYINT(1) NOT NULL DEFAULT 0,
    sort_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_tchk_task FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 25. NEWS CATEGORIES
CREATE TABLE IF NOT EXISTS news_categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(80) NOT NULL UNIQUE,
    name VARCHAR(120) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 26. NEWS TAGS
CREATE TABLE IF NOT EXISTS news_tags (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(80) NOT NULL UNIQUE,
    name VARCHAR(80) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 27. NEWS
CREATE TABLE IF NOT EXISTS news (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id INT UNSIGNED NULL,
    title VARCHAR(255) NOT NULL,
    slug VARCHAR(255) NOT NULL UNIQUE,
    lead_paragraph TEXT NULL,
    content LONGTEXT NOT NULL,
    featured_image VARCHAR(500) NULL,
    gallery JSON NULL,
    tags_csv VARCHAR(255) NULL,
    author_name VARCHAR(150) NOT NULL,
    author_id INT UNSIGNED NULL,
    event_date DATE NULL,
    event_location VARCHAR(255) NULL,
    status ENUM('draft', 'review', 'revision', 'approved', 'published', 'archived') NOT NULL DEFAULT 'draft',
    ai_assisted TINYINT(1) NOT NULL DEFAULT 0,
    published_at DATETIME NULL,
    external_post_id VARCHAR(120) NULL,
    external_url VARCHAR(500) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    INDEX idx_news_status (status),
    INDEX idx_news_event_date (event_date),
    CONSTRAINT fk_news_cat FOREIGN KEY (category_id) REFERENCES news_categories(id) ON DELETE SET NULL,
    CONSTRAINT fk_news_author FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 28. NEWS REVISIONS
CREATE TABLE IF NOT EXISTS news_revisions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    news_id BIGINT UNSIGNED NOT NULL,
    version_no INT UNSIGNED NOT NULL DEFAULT 1,
    title VARCHAR(255) NOT NULL,
    lead_paragraph TEXT NULL,
    content LONGTEXT NOT NULL,
    revision_note TEXT NULL,
    revised_by INT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_nr_news FOREIGN KEY (news_id) REFERENCES news(id) ON DELETE CASCADE,
    CONSTRAINT fk_nr_user FOREIGN KEY (revised_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 29. NEWS APPROVALS
CREATE TABLE IF NOT EXISTS news_approvals (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    news_id BIGINT UNSIGNED NOT NULL,
    approver_id INT UNSIGNED NULL,
    action ENUM('submitted', 'revision_requested', 'approved', 'rejected', 'published') NOT NULL,
    notes TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_na_news FOREIGN KEY (news_id) REFERENCES news(id) ON DELETE CASCADE,
    CONSTRAINT fk_na_user FOREIGN KEY (approver_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 30. PRESS RELEASES
CREATE TABLE IF NOT EXISTS press_releases (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    release_number VARCHAR(80) NULL,
    title VARCHAR(255) NOT NULL,
    content LONGTEXT NOT NULL,
    contact_person VARCHAR(150) NULL,
    release_date DATE NULL,
    status ENUM('draft', 'review', 'approved', 'published') NOT NULL DEFAULT 'draft',
    created_by INT UNSIGNED NULL,
    approved_by INT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    CONSTRAINT fk_pr_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_pr_approver FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 31. SOCIAL ACCOUNTS
CREATE TABLE IF NOT EXISTS social_accounts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    platform ENUM('instagram', 'facebook', 'twitter', 'tiktok', 'youtube') NOT NULL,
    account_name VARCHAR(150) NOT NULL,
    account_handle VARCHAR(120) NOT NULL,
    profile_url VARCHAR(255) NULL,
    api_configured TINYINT(1) NOT NULL DEFAULT 0,
    access_token_encrypted TEXT NULL,
    followers_count INT UNSIGNED NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 32. SOCIAL POSTS
CREATE TABLE IF NOT EXISTS social_posts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    account_id INT UNSIGNED NULL,
    platform ENUM('instagram', 'facebook', 'twitter', 'tiktok', 'youtube') NOT NULL,
    content_type VARCHAR(50) NOT NULL DEFAULT 'feed',
    title VARCHAR(255) NOT NULL,
    caption LONGTEXT NOT NULL,
    hashtags TEXT NULL,
    media_paths JSON NULL,
    scheduled_at DATETIME NULL,
    published_at DATETIME NULL,
    status ENUM('draft', 'review', 'approved', 'scheduled', 'published', 'cancelled') NOT NULL DEFAULT 'draft',
    external_post_url VARCHAR(500) NULL,
    created_by INT UNSIGNED NULL,
    approved_by INT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    INDEX idx_sp_platform (platform, status),
    INDEX idx_sp_sched (scheduled_at),
    CONSTRAINT fk_sp_account FOREIGN KEY (account_id) REFERENCES social_accounts(id) ON DELETE SET NULL,
    CONSTRAINT fk_sp_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_sp_approver FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 33. SOCIAL ANALYTICS
CREATE TABLE IF NOT EXISTS social_analytics (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    post_id BIGINT UNSIGNED NULL,
    account_id INT UNSIGNED NULL,
    metric_date DATE NOT NULL,
    impressions INT UNSIGNED NOT NULL DEFAULT 0,
    reach INT UNSIGNED NOT NULL DEFAULT 0,
    likes INT UNSIGNED NOT NULL DEFAULT 0,
    comments INT UNSIGNED NOT NULL DEFAULT 0,
    shares INT UNSIGNED NOT NULL DEFAULT 0,
    saves INT UNSIGNED NOT NULL DEFAULT 0,
    clicks INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_sa_date (metric_date),
    CONSTRAINT fk_sa_post FOREIGN KEY (post_id) REFERENCES social_posts(id) ON DELETE CASCADE,
    CONSTRAINT fk_sa_account FOREIGN KEY (account_id) REFERENCES social_accounts(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 34. CREATIVE ASSETS (Creative Studio)
CREATE TABLE IF NOT EXISTS creative_assets (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    asset_type ENUM('poster', 'banner', 'infografis', 'carousel', 'edukasi', 'kampanye', 'template', 'thumbnail') NOT NULL DEFAULT 'poster',
    output_size VARCHAR(64) NOT NULL DEFAULT 'instagram_feed',
    dimensions VARCHAR(40) NOT NULL DEFAULT '1080x1080',
    design_brief TEXT NULL,
    ai_concept LONGTEXT NULL,
    image_prompt TEXT NULL,
    file_path VARCHAR(500) NULL,
    status ENUM('draft', 'review', 'approved', 'published') NOT NULL DEFAULT 'draft',
    brand_compliance_checked TINYINT(1) NOT NULL DEFAULT 0,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    CONSTRAINT fk_ca_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 35. MEDIA FOLDERS
CREATE TABLE IF NOT EXISTS media_folders (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    parent_id INT UNSIGNED NULL,
    name VARCHAR(150) NOT NULL,
    event_date DATE NULL,
    location VARCHAR(200) NULL,
    description TEXT NULL,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_mf_parent FOREIGN KEY (parent_id) REFERENCES media_folders(id) ON DELETE SET NULL,
    CONSTRAINT fk_mf_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 36. MEDIA TAGS
CREATE TABLE IF NOT EXISTS media_tags (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL UNIQUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 37. MEDIA FILES
CREATE TABLE IF NOT EXISTS media_files (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    folder_id INT UNSIGNED NULL,
    title VARCHAR(255) NOT NULL,
    file_type ENUM('photo', 'video') NOT NULL DEFAULT 'photo',
    category VARCHAR(80) NOT NULL DEFAULT 'Kegiatan',
    file_path VARCHAR(500) NOT NULL,
    thumbnail_path VARCHAR(500) NULL,
    mime_type VARCHAR(120) NOT NULL,
    file_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
    event_name VARCHAR(255) NULL,
    event_date DATE NULL,
    location VARCHAR(255) NULL,
    photographer VARCHAR(150) NULL,
    usage_rights VARCHAR(150) NOT NULL DEFAULT 'Internal & Publikasi PMI',
    tags_csv VARCHAR(255) NULL,
    ai_description TEXT NULL,
    ai_tags JSON NULL,
    uploaded_by INT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    INDEX idx_media_folder (folder_id),
    INDEX idx_media_type (file_type),
    CONSTRAINT fk_media_folder FOREIGN KEY (folder_id) REFERENCES media_folders(id) ON DELETE SET NULL,
    CONSTRAINT fk_media_uploader FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 38. MEDIA MONITORING SOURCES
CREATE TABLE IF NOT EXISTS media_monitoring_sources (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    source_type ENUM('rss', 'api', 'manual') NOT NULL DEFAULT 'rss',
    feed_url VARCHAR(500) NOT NULL,
    keywords_csv VARCHAR(255) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_fetched_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 39. MEDIA MONITORING
CREATE TABLE IF NOT EXISTS media_monitoring (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source_id INT UNSIGNED NULL,
    title VARCHAR(300) NOT NULL,
    source_name VARCHAR(150) NOT NULL,
    original_url VARCHAR(700) NOT NULL,
    url_hash CHAR(64) NOT NULL UNIQUE,
    published_date DATETIME NULL,
    excerpt TEXT NULL,
    ai_summary TEXT NULL,
    category VARCHAR(80) NOT NULL DEFAULT 'PMI Jawa Tengah',
    keywords_matched VARCHAR(255) NULL,
    sentiment ENUM('positive', 'neutral', 'negative') NOT NULL DEFAULT 'neutral',
    reputation_alert TINYINT(1) NOT NULL DEFAULT 0,
    verification_status ENUM('unverified', 'verified', 'irrelevant') NOT NULL DEFAULT 'unverified',
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_mm_sentiment (sentiment),
    INDEX idx_mm_pub (published_date),
    CONSTRAINT fk_mm_source FOREIGN KEY (source_id) REFERENCES media_monitoring_sources(id) ON DELETE SET NULL,
    CONSTRAINT fk_mm_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 40. INFORMATION CENTER REPORTS (Posko, Ambulans, MJ, Pusdatin, Logistik, Sitrep)
CREATE TABLE IF NOT EXISTS info_reports (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    report_type ENUM('kejadian', 'layanan', 'ambulans', 'layanan_mj', 'pusdatin', 'logistik', 'sitrep') NOT NULL,
    title VARCHAR(255) NOT NULL,
    incident_date DATETIME NULL,
    location VARCHAR(255) NULL,
    summary TEXT NOT NULL,
    details LONGTEXT NULL,
    structured_data JSON NULL,
    verification_status ENUM('draft', 'pending_verification', 'verified', 'published_ready', 'rejected') NOT NULL DEFAULT 'pending_verification',
    verified_by INT UNSIGNED NULL,
    verified_at DATETIME NULL,
    verification_notes TEXT NULL,
    reported_by INT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    INDEX idx_ir_type (report_type, verification_status),
    CONSTRAINT fk_ir_reporter FOREIGN KEY (reported_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_ir_verifier FOREIGN KEY (verified_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 41. AGENDAS
CREATE TABLE IF NOT EXISTS agendas (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    category VARCHAR(80) NOT NULL DEFAULT 'Kegiatan',
    description TEXT NULL,
    start_datetime DATETIME NOT NULL,
    end_datetime DATETIME NULL,
    location VARCHAR(255) NULL,
    pic_user_id INT UNSIGNED NULL,
    status ENUM('scheduled', 'ongoing', 'completed', 'cancelled') NOT NULL DEFAULT 'scheduled',
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_agendas_start (start_datetime),
    CONSTRAINT fk_agendas_pic FOREIGN KEY (pic_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_agendas_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 42. MEETINGS
CREATE TABLE IF NOT EXISTS meetings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    meeting_date DATETIME NOT NULL,
    end_time DATETIME NULL,
    room_or_link VARCHAR(255) NULL,
    agenda_notes TEXT NULL,
    participants JSON NULL,
    material_path VARCHAR(500) NULL,
    recording_consent TINYINT(1) NOT NULL DEFAULT 0,
    status ENUM('scheduled', 'ongoing', 'completed', 'cancelled') NOT NULL DEFAULT 'scheduled',
    organizer_id INT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_meetings_date (meeting_date),
    CONSTRAINT fk_meetings_org FOREIGN KEY (organizer_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 43. MEETING MINUTES
CREATE TABLE IF NOT EXISTS meeting_minutes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    meeting_id BIGINT UNSIGNED NOT NULL,
    transcript LONGTEXT NULL,
    summary LONGTEXT NULL,
    decisions LONGTEXT NULL,
    ai_generated TINYINT(1) NOT NULL DEFAULT 0,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_mmin_meeting FOREIGN KEY (meeting_id) REFERENCES meetings(id) ON DELETE CASCADE,
    CONSTRAINT fk_mmin_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 44. MEETING ACTIONS (Tindak Lanjut)
CREATE TABLE IF NOT EXISTS meeting_actions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    meeting_id BIGINT UNSIGNED NOT NULL,
    action_item VARCHAR(255) NOT NULL,
    pic_user_id INT UNSIGNED NULL,
    due_date DATE NULL,
    status ENUM('open', 'in_progress', 'done') NOT NULL DEFAULT 'open',
    linked_task_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_mact_meeting FOREIGN KEY (meeting_id) REFERENCES meetings(id) ON DELETE CASCADE,
    CONSTRAINT fk_mact_pic FOREIGN KEY (pic_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_mact_task FOREIGN KEY (linked_task_id) REFERENCES tasks(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 45. INCOMING LETTERS (Surat Masuk)
CREATE TABLE IF NOT EXISTS incoming_letters (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    letter_number VARCHAR(120) NOT NULL,
    received_date DATE NOT NULL,
    letter_date DATE NULL,
    sender VARCHAR(200) NOT NULL,
    subject VARCHAR(300) NOT NULL,
    priority ENUM('biasa', 'penting', 'segera', 'rahasia') NOT NULL DEFAULT 'biasa',
    disposition_notes TEXT NULL,
    disposition_to INT UNSIGNED NULL,
    status ENUM('received', 'disposed', 'in_progress', 'archived') NOT NULL DEFAULT 'received',
    file_path VARCHAR(500) NULL,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    INDEX idx_il_date (received_date),
    CONSTRAINT fk_il_disp FOREIGN KEY (disposition_to) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_il_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 46. OUTGOING LETTERS (Surat Keluar)
CREATE TABLE IF NOT EXISTS outgoing_letters (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    letter_number VARCHAR(120) NOT NULL,
    letter_date DATE NOT NULL,
    recipient VARCHAR(200) NOT NULL,
    subject VARCHAR(300) NOT NULL,
    body_draft LONGTEXT NULL,
    status ENUM('draft', 'review', 'approved', 'sent', 'archived') NOT NULL DEFAULT 'draft',
    file_path VARCHAR(500) NULL,
    created_by INT UNSIGNED NULL,
    approved_by INT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    INDEX idx_ol_date (letter_date),
    CONSTRAINT fk_ol_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_ol_approver FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 47. OFFICE MEMOS (Nota Dinas & Pengajuan Kebutuhan)
CREATE TABLE IF NOT EXISTS office_memos (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    memo_type ENUM('nota_dinas', 'laporan_kegiatan', 'pengajuan_kebutuhan') NOT NULL DEFAULT 'nota_dinas',
    memo_number VARCHAR(120) NULL,
    title VARCHAR(255) NOT NULL,
    content LONGTEXT NOT NULL,
    recipient VARCHAR(200) NULL,
    status ENUM('draft', 'review', 'approved', 'rejected') NOT NULL DEFAULT 'draft',
    created_by INT UNSIGNED NULL,
    approved_by INT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_om_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_om_approver FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 48. NOTIFICATIONS
CREATE TABLE IF NOT EXISTS notifications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    type VARCHAR(64) NOT NULL DEFAULT 'system',
    title VARCHAR(200) NOT NULL,
    message TEXT NOT NULL,
    link_url VARCHAR(500) NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    sent_telegram TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_notif_user_read (user_id, is_read, created_at),
    CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 49. AUTOMATION WORKFLOWS (n8n / Webhooks)
CREATE TABLE IF NOT EXISTS automation_workflows (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    event_trigger VARCHAR(80) NOT NULL,
    webhook_url VARCHAR(500) NOT NULL,
    api_token_encrypted TEXT NULL,
    http_method ENUM('POST', 'PUT') NOT NULL DEFAULT 'POST',
    max_retries TINYINT UNSIGNED NOT NULL DEFAULT 3,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_triggered_at TIMESTAMP NULL DEFAULT NULL,
    last_status VARCHAR(40) NULL,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_aw_trigger (event_trigger, is_active),
    CONSTRAINT fk_aw_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 50. AUTOMATION LOGS
CREATE TABLE IF NOT EXISTS automation_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    workflow_id INT UNSIGNED NULL,
    event_trigger VARCHAR(80) NOT NULL,
    payload JSON NULL,
    response_code INT NULL,
    response_body TEXT NULL,
    attempt INT UNSIGNED NOT NULL DEFAULT 1,
    status ENUM('success', 'failed', 'retrying') NOT NULL DEFAULT 'success',
    error_message TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_al_wf (workflow_id, created_at),
    CONSTRAINT fk_al_wf FOREIGN KEY (workflow_id) REFERENCES automation_workflows(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 51. AUDIT LOGS
CREATE TABLE IF NOT EXISTS audit_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NULL,
    user_name VARCHAR(150) NULL,
    action VARCHAR(100) NOT NULL,
    module VARCHAR(64) NOT NULL,
    entity_type VARCHAR(64) NULL,
    entity_id VARCHAR(64) NULL,
    description TEXT NULL,
    old_values JSON NULL,
    new_values JSON NULL,
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_audit_module (module, created_at),
    INDEX idx_audit_user (user_id, created_at),
    CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 52. SYSTEM LOGS
CREATE TABLE IF NOT EXISTS system_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    level ENUM('debug', 'info', 'warning', 'error', 'critical') NOT NULL DEFAULT 'info',
    channel VARCHAR(64) NOT NULL DEFAULT 'app',
    message TEXT NOT NULL,
    context JSON NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_syslog_level (level, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
