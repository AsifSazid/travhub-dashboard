-- ============================================================================
-- Migration: 2026-12-27 — Feature F4 (classify_jobs async/background queue)
-- ============================================================================
-- Context: classify-document.php PDF classification for documents over 4
-- pages now goes through an async, cron-driven, N-slot FIFO job queue
-- instead of the browser-driven synchronous per-page loop.
--
-- Run this manually on the dev/production DB before the F4 feature is used.
-- Safe to run on a fresh DB — uses CREATE TABLE IF NOT EXISTS / INSERT IGNORE.
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. classify_jobs — one row per async PDF classification job
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS classify_jobs (
    job_id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    traveler_sys_id   VARCHAR(64)  NOT NULL,
    employee_id       VARCHAR(64)  NULL,          -- $_SESSION['user_id'] of uploader, for visibility scoping
    employee_name     VARCHAR(191) NULL,          -- $_SESSION['user_name'], denormalized for dashboard display
    original_filename VARCHAR(255) NOT NULL,
    passport_status   VARCHAR(16)  NOT NULL DEFAULT 'auto',  -- 'auto'|'current'|'previous', same as classify-document.php
    batch_dir         VARCHAR(500) NOT NULL,       -- folder holding original.pdf + page_*.png (from handleSplit())
    total_pages       INT UNSIGNED NOT NULL,
    window_size       TINYINT UNSIGNED NOT NULL DEFAULT 4,
    overlap_size      TINYINT UNSIGNED NOT NULL DEFAULT 1,
    current_window    INT UNSIGNED NOT NULL DEFAULT 0,   -- how many windows have been processed so far
    total_windows      INT UNSIGNED NOT NULL DEFAULT 0,
    processed_pages   INT UNSIGNED NOT NULL DEFAULT 0,   -- for progress display (last page covered by current_window)
    status            ENUM('pending','processing','completed','failed') NOT NULL DEFAULT 'pending',
    slot_number       INT UNSIGNED NULL,            -- NULL while pending; assigned 1..N while processing
    window_results    LONGTEXT NULL,                -- JSON array, one merged doc_data snapshot per completed window
    result            LONGTEXT NULL,                -- JSON: final {doc_type, doc_number, summary, doc_data, pages[], ...} once completed
    error_message     TEXT NULL,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_status_created (status, created_at),
    INDEX idx_traveler (traveler_sys_id),
    INDEX idx_employee (employee_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. app_settings — generic key/value config table (super-admin configurable)
--    Used here for classify_jobs.max_concurrent_slots (dynamic N), but kept
--    generic so future settings can reuse the same table.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS app_settings (
    setting_key   VARCHAR(100) NOT NULL PRIMARY KEY,
    setting_value VARCHAR(500) NOT NULL,
    updated_by    VARCHAR(191) NULL,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Default N = 5 concurrent slots (user-confirmed default, 2026-12-27)
INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES
    ('classify_jobs.max_concurrent_slots', '5');
