-- ============================================================================
-- TMSS Migration: 2026-12-26 — Field History + Conflict Resolution
-- ----------------------------------------------------------------------------
-- Covers Issue #12 (inconsistent audit across update.php/update-basic.php/
-- update_info.php), Part 2 Bug A (data loss on passport/NID/employment merge),
-- and Part 3 Feature F1 (conflict detection when a new document's extracted
-- value disagrees with the traveler's current manually-entered value).
--
-- Design (confirmed with user 2026-12-26):
--   - ONE table serves both as a full audit/history ledger (every field
--     change, is_current flag marking the latest applied value) AND as the
--     conflict queue (status='pending' rows awaiting Accept/Reject).
--   - Passport/NID renewal vs. conflict: if the CURRENT passport's expiry is
--     within 6 months (or already expired), a differing new doc_number is
--     auto-applied as a 'renewal' (non-blocking, still logged). If the
--     current passport is still clearly valid (>6 months to expiry) and the
--     number differs, it's a genuine 'conflict' (strict block — the document
--     commit is blocked for that field until the user Accepts/Rejects).
--     NID has no renewal concept — any NID number change is always a conflict.
--   - Strict-block is per-item, not per-batch: other non-conflicting items in
--     the same commit batch still proceed.
--   - A newer pending conflict on the same field_path supersedes (auto-
--     rejects) an older pending one for that field_path.
--
-- Run this manually against travhub_main before deploying the related PHP
-- changes (server/info_merge.php and its callers assume this table exists).
-- ============================================================================

CREATE TABLE IF NOT EXISTS `traveler_field_history` (
    `id`                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `uuid`                VARCHAR(36)     NOT NULL,

    `traveler_sys_id`     VARCHAR(64)     NOT NULL,

    -- Which physical travelers.* column this change applies to
    -- (e.g. 'passport_info', 'nid_info', 'employment_info', 'personal_info')
    `column_name`         VARCHAR(64)     NOT NULL,

    -- Dotted path identifying the specific field inside that column's JSON,
    -- e.g. 'bio_info.date_of_birth', 'doc_number', 'jobTitle'
    `field_path`          VARCHAR(191)    NOT NULL,

    `old_value`           TEXT            NULL,
    `new_value`           TEXT            NULL,

    `change_type` ENUM(
        'update',               -- ordinary change, applied immediately
        'renewal',               -- passport/NID renewal, auto-applied + logged
        'conflict_pending',      -- blocked, awaiting user Accept/Reject
        'conflict_accepted',     -- user accepted the new value
        'conflict_rejected'      -- user rejected the new value (old kept)
    ) NOT NULL DEFAULT 'update',

    -- Where the new value came from
    `source_type` ENUM(
        'manual_form',           -- st-informations.php wizard edit
        'document_commit',       -- smart-upload.php -> commit-documents.php
        'system'                 -- automated/background process
    ) NOT NULL DEFAULT 'manual_form',

    -- When source_type = 'document_commit', which commit batch + doc type
    -- triggered this (helps the UI show "from your Passport upload on ...")
    `source_commit_batch` VARCHAR(64)    NULL,
    `source_doc_type`     VARCHAR(64)    NULL,

    -- Marks the latest APPLIED value for this (traveler, column, field_path)
    -- tuple — used to quickly render "current" without scanning full history
    `is_current`          TINYINT(1)      NOT NULL DEFAULT 0,

    -- applied   = value is live in travelers.{column}
    -- pending   = awaiting resolution, NOT yet applied
    -- rejected  = user rejected this value, never applied
    `status` ENUM('applied', 'pending', 'rejected') NOT NULL DEFAULT 'applied',

    `changed_by`          VARCHAR(128)    NULL,
    `created_at`          DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `resolved_at`         DATETIME        NULL,

    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_uuid` (`uuid`),
    KEY `idx_traveler_column_field` (`traveler_sys_id`, `column_name`, `field_path`),
    KEY `idx_traveler_status` (`traveler_sys_id`, `status`),
    KEY `idx_pending_lookup` (`status`, `traveler_sys_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
