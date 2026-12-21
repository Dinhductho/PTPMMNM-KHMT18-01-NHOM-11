-- ============================================================================
-- LUOC DO CO SO DU LIEU QUAN HE — SUBTITLE STUDIO AI (NHOM 11)
-- He quan tri CSDL: SQLite 3 (tuong thich chuan SQL-92 / MySQL / PostgreSQL)
-- ============================================================================

PRAGMA foreign_keys = ON;

-- 1. Bang quan ly du an video da tai len va xu ly AI
CREATE TABLE IF NOT EXISTS videos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    video_code VARCHAR(64) NOT NULL UNIQUE,
    original_filename VARCHAR(255) NOT NULL,
    file_ext VARCHAR(16) NOT NULL,
    file_size_bytes INTEGER NOT NULL DEFAULT 0,
    detected_languages VARCHAR(64) NOT NULL DEFAULT 'auto',
    processing_time_sec REAL NOT NULL DEFAULT 0.0,
    cue_count INTEGER NOT NULL DEFAULT 0,
    music_event_count INTEGER NOT NULL DEFAULT 0,
    animal_event_count INTEGER NOT NULL DEFAULT 0,
    duration_sec REAL NOT NULL DEFAULT 0.0,
    user_id VARCHAR(64) NULL,
    status VARCHAR(32) NOT NULL DEFAULT 'completed',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- 2. Bang luu chi tiet tung dong phu de & nhan am thanh (Am nhac / Tieng dong vat)
CREATE TABLE IF NOT EXISTS subtitle_cues (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    video_code VARCHAR(64) NOT NULL,
    cue_index INTEGER NOT NULL,
    start_time VARCHAR(16) NOT NULL,
    end_time VARCHAR(16) NOT NULL,
    source_lang VARCHAR(16) NOT NULL DEFAULT 'auto',
    event_type VARCHAR(32) NOT NULL DEFAULT 'speech',
    content_vi TEXT NOT NULL,
    FOREIGN KEY (video_code) REFERENCES videos(video_code) ON DELETE CASCADE
);

-- 3. Bang nhat ky thao tac (tao phu de AI, chinh sua luu SRT/VTT, xuat video Hardsub)
CREATE TABLE IF NOT EXISTS export_history (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    video_code VARCHAR(64) NOT NULL,
    action_type VARCHAR(32) NOT NULL,
    output_file VARCHAR(255) NOT NULL DEFAULT '',
    notes VARCHAR(255) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (video_code) REFERENCES videos(video_code) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_videos_created_at ON videos(created_at DESC);
CREATE INDEX IF NOT EXISTS idx_cues_video_code ON subtitle_cues(video_code, cue_index);
CREATE INDEX IF NOT EXISTS idx_history_video_code ON export_history(video_code, created_at DESC);

-- 4. Bang tai khoan nguoi dung & phan quyen goi (Free / Plus / Pro)
CREATE TABLE IF NOT EXISTS users (
    user_id VARCHAR(64) PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    tier VARCHAR(16) NOT NULL DEFAULT 'free',
    role VARCHAR(16) NOT NULL DEFAULT 'user',
    login_count INTEGER NOT NULL DEFAULT 0,
    last_login_at VARCHAR(64) NULL,
    billing_cycle VARCHAR(16) NULL,
    plan_expires_at VARCHAR(64) NULL,
    usage_month VARCHAR(16) NOT NULL DEFAULT '',
    videos_processed INTEGER NOT NULL DEFAULT 0,
    created_at VARCHAR(64) NOT NULL,
    updated_at VARCHAR(64) NOT NULL
);

-- 5. Bang lich su mua goi theo thang / nam bang tien Viet Nam (VND)
CREATE TABLE IF NOT EXISTS billing_orders (
    order_id VARCHAR(64) PRIMARY KEY,
    user_id VARCHAR(64) NOT NULL,
    tier VARCHAR(16) NOT NULL,
    cycle VARCHAR(16) NOT NULL,
    amount_vnd INTEGER NOT NULL DEFAULT 0,
    payment_method VARCHAR(32) NOT NULL DEFAULT 'vietqr',
    created_at VARCHAR(64) NOT NULL,
    expires_at VARCHAR(64) NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_users_email ON users(email);
CREATE INDEX IF NOT EXISTS idx_orders_user_id ON billing_orders(user_id, created_at DESC);

-- 6. Bang ghi nhan luot truy cap website (phuc vu thong ke Admin)
CREATE TABLE IF NOT EXISTS site_visits (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    visitor_id VARCHAR(64) NOT NULL,
    ip_hash VARCHAR(64) NOT NULL DEFAULT '',
    user_agent VARCHAR(255) NOT NULL DEFAULT '',
    page VARCHAR(64) NOT NULL DEFAULT 'index.php',
    user_id VARCHAR(64) NULL,
    visited_at VARCHAR(64) NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_visits_visited_at ON site_visits(visited_at DESC);
CREATE INDEX IF NOT EXISTS idx_visits_visitor_id ON site_visits(visitor_id);
