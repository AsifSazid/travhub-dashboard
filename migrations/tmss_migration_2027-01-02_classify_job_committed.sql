-- ============================================================================
-- Migration: 2027-01-02 — processing-jobs.php: separate "Active" vs "Committed"
-- ============================================================================
-- Context: once an async classify_jobs job reaches status='completed', the
-- user reviews + commits its documents via smart-upload.php (review_job=...).
-- commit-documents.php only ever deleted the classify_tokens row it used —
-- it never touched classify_jobs.status, so a job stayed visible forever on
-- processing-jobs.php with a "Review & Commit" link even after it had
-- already been committed. This migration adds a 'committed' status value and
-- a job_id link on classify_tokens so commit-documents.php can mark the
-- originating job committed once its documents are actually saved.
--
-- Run this manually on the dev/production DB. Safe to re-run (checks
-- INFORMATION_SCHEMA before altering).
-- ============================================================================

-- 1. classify_jobs.status — add 'committed' to the ENUM (MySQL/MariaDB has no
--    IF NOT EXISTS for ENUM value changes, so just run the ALTER; it's a no-op
--    risk-wise if 'committed' is already present — MySQL will error "Duplicate"
--    only if you literally re-add the exact same definition with no change,
--    which this ALTER already accounts for by listing the full target set).
ALTER TABLE classify_jobs
    MODIFY COLUMN status ENUM('pending','processing','completed','failed','committed')
    NOT NULL DEFAULT 'pending';

-- 2. classify_tokens.job_id — links a commit-token row back to the
--    classify_jobs row it was generated from (NULL for ordinary sync-path
--    tokens, which were never created from an async job).
SET @col_exists = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'classify_tokens'
      AND COLUMN_NAME = 'job_id'
);
SET @sql = IF(@col_exists = 0,
    'ALTER TABLE classify_tokens ADD COLUMN job_id BIGINT UNSIGNED NULL AFTER traveler_id, ADD INDEX idx_job_id (job_id)',
    'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
