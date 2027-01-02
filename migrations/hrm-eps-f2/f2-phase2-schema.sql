-- FILE PATH: migrations/hrm-eps-f2/f2-phase2-schema.sql
-- F2 Phase 2: Asset / Requisition Request System — delegation, SLA
-- aging thresholds, per-employee annual budget tracking, and
-- notification/duplicate-detection support columns.
-- Run manually against the dev DB before the F2 Phase 2 code goes live.
-- Requires f2-requisitions-schema.sql (Phase 1) to already be in place.

-- =====================================================================
-- requisition_delegations — self-initiated approval delegation. The
-- person going on leave (from_employee_sys_id) requests someone else
-- (to_employee_sys_id) to act as their delegate for a given tier over a
-- date range. Per user's explicit decision (2027-01-02): this is
-- self-requested, NOT assigned top-down by super-admin, but it only
-- becomes active once the requester's "senior authority" approves it:
--   - Tier 1 delegation -> approved by any Tier 2 holder (MD)
--   - Tier 2 delegation -> approved by any Tier 3 holder (a Director)
--   - Tier 3 delegation -> approved by another Tier 3 holder, or super-admin
-- =====================================================================
CREATE TABLE IF NOT EXISTS `requisition_delegations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uuid` varchar(36) NOT NULL,
  `sys_id` varchar(40) NOT NULL COMMENT 'e.g. RD-000123',
  `from_employee_sys_id` varchar(40) NOT NULL COMMENT 'the approver going on leave, delegating their authority',
  `to_employee_sys_id` varchar(40) NOT NULL COMMENT 'the delegate who will act in their place',
  `tier` tinyint(1) NOT NULL COMMENT 'which approval tier (1/2/3) is being delegated',
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `reason` text DEFAULT NULL,
  `status` enum('pending','approved','rejected','revoked') NOT NULL DEFAULT 'pending',
  `approved_by` varchar(40) DEFAULT NULL COMMENT 'the senior authority who approved/rejected this',
  `approved_at` timestamp NULL DEFAULT NULL,
  `rejection_reason` text DEFAULT NULL,
  `meta_data` longtext DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uuid` (`uuid`),
  UNIQUE KEY `sys_id` (`sys_id`),
  KEY `from_employee_sys_id` (`from_employee_sys_id`),
  KEY `to_employee_sys_id` (`to_employee_sys_id`),
  -- Supports "is there an active, approved delegation covering this tier
  -- and today's date" -- the lookup the approval-tier check needs on
  -- every request.
  KEY `active_lookup` (`tier`, `status`, `start_date`, `end_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =====================================================================
-- requisition_sla_settings — single-row config for per-tier SLA aging
-- thresholds (in days). Editable by super-admin only, same pattern as
-- requisition_settings (Phase 1 tier thresholds).
-- =====================================================================
CREATE TABLE IF NOT EXISTS `requisition_sla_settings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tier1_days` int(11) NOT NULL DEFAULT 2,
  `tier2_days` int(11) NOT NULL DEFAULT 5,
  `tier3_days` int(11) NOT NULL DEFAULT 15,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `requisition_sla_settings` (`id`, `tier1_days`, `tier2_days`, `tier3_days`)
VALUES (1, 2, 5, 15)
ON DUPLICATE KEY UPDATE `id` = `id`; -- no-op if already seeded


-- =====================================================================
-- requisition_budgets — per-employee annual budget allocation, set
-- manually by super-admin/HR (per user's explicit decision: not an
-- auto-computed default, a real figure HR chooses per person). "Spent"
-- is NOT a stored column here -- it's computed on read as the sum of
-- that employee's approved requisitions' estimated_cost within the
-- budget year, so it never goes stale if a requisition's cost or status
-- changes after the fact.
-- =====================================================================
CREATE TABLE IF NOT EXISTS `requisition_budgets` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uuid` varchar(36) NOT NULL,
  `sys_id` varchar(40) NOT NULL COMMENT 'e.g. RB-000123',
  `employee_sys_id` varchar(40) NOT NULL,
  `budget_year` int(11) NOT NULL COMMENT 'calendar year this allocation applies to',
  `annual_allocation` decimal(12,2) NOT NULL,
  `set_by` varchar(40) NOT NULL COMMENT 'super-admin/HR employee sys_id who set this figure',
  `meta_data` longtext DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uuid` (`uuid`),
  UNIQUE KEY `sys_id` (`sys_id`),
  UNIQUE KEY `employee_year` (`employee_sys_id`, `budget_year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =====================================================================
-- requisition_frequency_settings — HR-configurable abuse-control cap
-- on how many requisitions one employee may submit in a rolling period.
-- NULL max_per_period means no cap (the default -- opt-in, not a
-- blanket restriction every employee starts under).
-- =====================================================================
CREATE TABLE IF NOT EXISTS `requisition_frequency_settings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `max_per_period` int(11) DEFAULT NULL COMMENT 'NULL = no cap',
  `period_days` int(11) NOT NULL DEFAULT 1 COMMENT 'rolling window length in days (e.g. 1 = per day)',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `requisition_frequency_settings` (`id`, `max_per_period`, `period_days`)
VALUES (1, NULL, 1)
ON DUPLICATE KEY UPDATE `id` = `id`; -- no-op if already seeded


-- =====================================================================
-- requisitions — add columns to support duplicate/similar-request
-- clustering (group several requisitions together for HR instead of
-- showing them as unrelated) without needing a separate join table for
-- the common case.
-- =====================================================================
-- NOTE: plain ADD COLUMN/ADD INDEX (no IF NOT EXISTS) -- this server's
-- MySQL/MariaDB version rejected the IF NOT EXISTS form with a syntax
-- error (#1064), which silently aborted this whole migration the first
-- time it was run. If this block is re-run after it already succeeded
-- once, drop/skip it manually rather than re-running as-is.
ALTER TABLE `requisitions`
  ADD COLUMN `cluster_sys_id` varchar(40) DEFAULT NULL
    COMMENT 'Set to the sys_id of the first requisition in a detected duplicate/similar group; NULL if ungrouped. The first requisition in a group has cluster_sys_id = its own sys_id.'
    AFTER `tier`,
  ADD INDEX `cluster_lookup` (`cluster_sys_id`);
