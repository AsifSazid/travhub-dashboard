-- FILE PATH: migrations/hrm-eps-f2/f2-requisitions-schema.sql
-- F2 Phase 1: Asset / Requisition Request System — core schema.
-- Covers: amount-tiered request→approval flow, configurable tier
-- thresholds (with change-audit), and a threaded comment trail.
-- Deferred to a later phase (NOT in this migration): delegation/backup
-- approver, SLA aging alerts, per-employee budget tracking, duplicate/
-- similar-request detection, notifications wiring.
-- Run manually against the dev DB before the F2 Phase 1 code goes live.

-- =====================================================================
-- requisition_settings — single-row key/value config for the tier
-- boundaries. Kept as one row (id=1) rather than a generic key/value
-- table since there are only ever two boundaries; editable by
-- super-admin only via api/requisitions/threshold-settings.php.
-- =====================================================================
CREATE TABLE IF NOT EXISTS `requisition_settings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  -- Tier 1 (HR can approve + purchase directly): estimated_cost <= tier1_max.
  -- Tier 2 (Managing Director approval): tier1_max < estimated_cost <= tier2_max.
  -- Tier 3 (Director collective decision): estimated_cost > tier2_max.
  `tier1_max` decimal(12,2) NOT NULL DEFAULT 2000.00,
  `tier2_max` decimal(12,2) NOT NULL DEFAULT 100000.00,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `requisition_settings` (`id`, `tier1_max`, `tier2_max`)
VALUES (1, 2000.00, 100000.00)
ON DUPLICATE KEY UPDATE `id` = `id`; -- no-op if already seeded


-- =====================================================================
-- requisition_threshold_audit — append-only change log for
-- requisition_settings. Every threshold edit records old → new values,
-- who changed it, when, and who/why requested the change (free text,
-- e.g. "at the Chairman's request" / "decided in 2027 Q1 meeting") so a
-- disputed threshold change can be traced back.
-- =====================================================================
CREATE TABLE IF NOT EXISTS `requisition_threshold_audit` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uuid` varchar(36) NOT NULL,
  `sys_id` varchar(40) NOT NULL COMMENT 'e.g. RTA-000001',
  `changed_by` varchar(40) NOT NULL COMMENT 'employees.sys_id / login id of the super-admin who made the change',
  `old_tier1_max` decimal(12,2) NOT NULL,
  `new_tier1_max` decimal(12,2) NOT NULL,
  `old_tier2_max` decimal(12,2) NOT NULL,
  `new_tier2_max` decimal(12,2) NOT NULL,
  `requested_by_note` text DEFAULT NULL COMMENT 'free text: who/what asked for this change and why',
  `meta_data` longtext DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uuid` (`uuid`),
  UNIQUE KEY `sys_id` (`sys_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =====================================================================
-- requisitions — one row per employee asset/requisition request.
-- =====================================================================
CREATE TABLE IF NOT EXISTS `requisitions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uuid` varchar(36) NOT NULL,
  `sys_id` varchar(40) NOT NULL COMMENT 'e.g. RQ-000123',
  `employee_sys_id` varchar(40) NOT NULL COMMENT 'FK-ish -> employees.sys_id, the requester',

  `item_name` varchar(255) NOT NULL,
  `reason` text DEFAULT NULL,
  `urgency` enum('instant','can_wait') NOT NULL DEFAULT 'can_wait',
  `estimated_cost` decimal(12,2) NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,

  -- Computed at submit time from requisition_settings (the thresholds in
  -- effect at that moment), not recalculated later if thresholds change
  -- afterwards -- a request already routed to a tier stays on that tier.
  `tier` tinyint(1) NOT NULL COMMENT '1 = HR direct, 2 = MD approval, 3 = Director collective',

  `status` enum('pending','under_review','approved','rejected') NOT NULL DEFAULT 'pending',
  `rejection_reason` text DEFAULT NULL COMMENT 'mandatory when status=rejected, enforced in API not schema',

  `approved_by` varchar(40) DEFAULT NULL COMMENT 'employees.sys_id of the approver who resolved this',
  `approved_at` timestamp NULL DEFAULT NULL,

  `meta_data` longtext DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),

  PRIMARY KEY (`id`),
  UNIQUE KEY `uuid` (`uuid`),
  UNIQUE KEY `sys_id` (`sys_id`),
  KEY `employee_sys_id` (`employee_sys_id`),
  KEY `tier` (`tier`),
  KEY `status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =====================================================================
-- requisition_comments — append-only threaded discussion on a
-- requisition (HR / MD / Directors / the requester can all post).
-- No edit/delete by design -- meant to stay a referenceable record of
-- who said what, at what stage (e.g. for the monthly general meeting).
-- =====================================================================
CREATE TABLE IF NOT EXISTS `requisition_comments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uuid` varchar(36) NOT NULL,
  `sys_id` varchar(40) NOT NULL COMMENT 'e.g. RC-000123',
  `requisition_sys_id` varchar(40) NOT NULL COMMENT 'FK-ish -> requisitions.sys_id',
  `employee_sys_id` varchar(40) NOT NULL COMMENT 'FK-ish -> employees.sys_id, the commenter',
  `comment` text NOT NULL,
  `meta_data` longtext DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uuid` (`uuid`),
  UNIQUE KEY `sys_id` (`sys_id`),
  KEY `requisition_sys_id` (`requisition_sys_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
