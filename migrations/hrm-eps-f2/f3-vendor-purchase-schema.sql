-- FILE PATH: migrations/hrm-eps-f2/f3-vendor-purchase-schema.sql
-- F3 — General Purchasing Vendors: vendor category, purchase records
-- linking an approved requisition to the vendor it was bought from, and
-- invoice file upload against that purchase.
--
-- NOTE: this project's MySQL/MariaDB version rejects "ADD COLUMN/INDEX
-- IF NOT EXISTS" (see f2-phase2-schema.sql's note) -- every statement
-- below uses plain CREATE TABLE IF NOT EXISTS (supported) or plain ALTER
-- TABLE (no IF NOT EXISTS) and must not be re-run blindly if it already
-- succeeded once.

-- =====================================================================
-- vendor_types — master-data list of vendor categories (per user's
-- explicit decision, 2027-01-02, superseding an earlier draft of this
-- migration that just reused vendors.type as a free-text column). Lets
-- super-admin add/edit vendor types (Local Agent, Company Agent,
-- General Purchasing Vendor, etc.) without a code change. Built
-- directly in the v2 sys_id scheme ('VY' short code) since this is a
-- brand-new table -- it is NOT part of the separate, larger pre-launch
-- v1->v2 migration of the *existing* vendors table itself (that's
-- tracked separately; vendors.sys_id stays in its current v1 format
-- for now).
-- =====================================================================
CREATE TABLE IF NOT EXISTS `vendor_types` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uuid` varchar(36) NOT NULL,
  `sys_id` varchar(40) NOT NULL COMMENT 'e.g. THR-A27-VY-0000',
  `name` varchar(100) NOT NULL COMMENT 'e.g. Local Agent, Company Agent, General Purchasing Vendor',
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uuid` (`uuid`),
  UNIQUE KEY `sys_id` (`sys_id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed the type that already exists in every current vendor row, so the
-- migration doesn't leave existing data pointing at nothing. Exact
-- sys_id is generated/inserted by the accompanying seed step (see
-- migrations/hrm-eps-f2/f3-vendor-types-seed.php) -- not hardcoded here,
-- since sys_id generation must go through generateV2IDs().

-- =====================================================================
-- vendors: two columns together, per user's explicit instruction -- a
-- denormalized type label (kept in sync, fast to read/filter without a
-- join) AND a vendor_type_sys_id FK reference to vendor_types (the
-- actual source of truth). `type` stays as the existing column (already
-- holds "local agent" for every current row); only vendor_type_sys_id
-- and purchasing_category are new.
-- =====================================================================
ALTER TABLE `vendors`
  ADD COLUMN `vendor_type_sys_id` varchar(40) DEFAULT NULL
    COMMENT 'FK -> vendor_types.sys_id. Source of truth for vendor type; `type` column is kept as a denormalized label in sync with this.'
    AFTER `type`,
  ADD COLUMN `purchasing_category` varchar(100) DEFAULT NULL
    COMMENT 'Only meaningful for general-purchasing-type vendors: a short free-text label like Electronics, Office Supplies, Furniture.'
    AFTER `vendor_type_sys_id`,
  ADD INDEX `vendor_type_lookup` (`vendor_type_sys_id`);


-- =====================================================================
-- purchases — the previously-missing link between an approved
-- requisition and what was actually bought, from which vendor, for how
-- much. Created once HR/the approver marks a requisition as purchased
-- (a requisition can be approved without immediately being purchased,
-- e.g. waiting on vendor availability, so this is a deliberate separate
-- step, not automatic on approval).
-- =====================================================================
CREATE TABLE IF NOT EXISTS `purchases` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uuid` varchar(36) NOT NULL,
  `sys_id` varchar(40) NOT NULL COMMENT 'e.g. THR-A27-PU-0000',
  `requisition_sys_id` varchar(40) NOT NULL,
  `vendor_sys_id` varchar(40) NOT NULL,
  `purchased_amount` decimal(12,2) NOT NULL COMMENT 'actual amount paid -- may differ from the requisition''s own estimated_cost',
  `purchase_date` date NOT NULL,
  `notes` text DEFAULT NULL,
  `recorded_by` varchar(40) NOT NULL COMMENT 'employee_sys_id who recorded this purchase',
  `meta_data` longtext DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uuid` (`uuid`),
  UNIQUE KEY `sys_id` (`sys_id`),
  -- One purchase record per requisition -- a requisition represents one
  -- need, bought once; re-purchasing the same requisition isn't a
  -- modeled scenario here.
  UNIQUE KEY `requisition_sys_id` (`requisition_sys_id`),
  KEY `vendor_sys_id` (`vendor_sys_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =====================================================================
-- purchase_invoices — uploaded invoice file(s) against a purchase.
-- Kept as its own table (not just columns on `purchases`) since a
-- purchase may reasonably have more than one invoice/receipt attached
-- (e.g. a corrected invoice re-issued by the vendor).
-- =====================================================================
CREATE TABLE IF NOT EXISTS `purchase_invoices` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uuid` varchar(36) NOT NULL,
  `sys_id` varchar(40) NOT NULL COMMENT 'e.g. THR-A27-PI-0000',
  `purchase_sys_id` varchar(40) NOT NULL,
  `file_path` varchar(500) NOT NULL COMMENT 'relative path under uploads/purchase-invoices/{purchase_sys_id}/',
  `file_name` varchar(255) NOT NULL,
  `file_type` varchar(100) DEFAULT NULL,
  `file_size` int(11) DEFAULT NULL,
  `uploaded_by` varchar(40) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uuid` (`uuid`),
  UNIQUE KEY `sys_id` (`sys_id`),
  KEY `purchase_sys_id` (`purchase_sys_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =====================================================================
-- requisitions -- SLA proactive-notification support (separate feature,
-- bundled into this migration file since it's small and was requested
-- alongside F3). Tracks when the requisition's approver(s) were last
-- sent an SLA-aging notification, so the scheduled check (see
-- server/requisition_sla_check.php) can re-notify every 7 days while
-- still stale, without re-notifying more often than that.
-- =====================================================================
ALTER TABLE `requisitions`
  ADD COLUMN `sla_last_notified_at` timestamp NULL DEFAULT NULL
    COMMENT 'When an SLA-aging notification was last sent for this requisition. NULL = never notified.'
    AFTER `cluster_sys_id`;
