-- FILE PATH: db/f1-document-requests-schema.sql
-- F1: Employee Document Request System (NOC, Salary Certificate,
-- Appointment Letter, Experience Certificate).
-- Run manually against the dev DB before the F1 code goes live.

-- =====================================================================
-- document_request_templates — per-document-type config, editable by
-- HR/super-admin: default validity period + template content override.
-- One row seeded per document type below; app code falls back to a
-- hardcoded generic default if a row is ever missing.
-- =====================================================================
CREATE TABLE IF NOT EXISTS `document_request_templates` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uuid` varchar(36) NOT NULL,
  `sys_id` varchar(40) NOT NULL COMMENT 'e.g. DRT-NOC, DRT-SALCERT',
  `document_type` varchar(40) NOT NULL COMMENT 'noc | salary_certificate | appointment_letter | experience_certificate',
  `display_name` varchar(100) NOT NULL,
  -- NOC validity is request-driven (employee picks date range) so
  -- default_validity_days is NULL/unused for 'noc'; it's the enforced
  -- window for the other types (e.g. 90, 180).
  `default_validity_days` int(11) DEFAULT NULL,
  -- Free-form override text HR/super-admin can set; NULL = use the
  -- generic hardcoded body already in generate-noc.php etc. Kept as
  -- longtext so a full custom letter body can be pasted in later
  -- without a schema change.
  `custom_template_body` longtext DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `meta_data` longtext DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uuid` (`uuid`),
  UNIQUE KEY `sys_id` (`sys_id`),
  UNIQUE KEY `document_type` (`document_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `document_request_templates`
  (`uuid`, `sys_id`, `document_type`, `display_name`, `default_validity_days`, `is_active`)
VALUES
  (UUID(), 'DRT-NOC',     'noc',                    'No Objection Certificate', NULL, 1),
  (UUID(), 'DRT-SALCERT', 'salary_certificate',     'Salary Certificate',       90,   1),
  (UUID(), 'DRT-APPTLTR', 'appointment_letter',     'Appointment Letter',       180,  1),
  (UUID(), 'DRT-EXPCERT', 'experience_certificate', 'Experience Certificate',   180,  1)
ON DUPLICATE KEY UPDATE `document_type` = `document_type`; -- no-op if already seeded


-- =====================================================================
-- document_requests — one row per employee request.
-- =====================================================================
CREATE TABLE IF NOT EXISTS `document_requests` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uuid` varchar(36) NOT NULL,
  `sys_id` varchar(40) NOT NULL COMMENT 'e.g. DR-000123',
  `employee_sys_id` varchar(40) NOT NULL COMMENT 'FK-ish -> employees.sys_id',
  `document_type` varchar(40) NOT NULL COMMENT 'noc | salary_certificate | appointment_letter | experience_certificate',

  -- Per-type request fields, kept as one JSON blob rather than a column
  -- per possible field (NOC needs date_from/date_to/purpose/other_reason,
  -- salary cert needs an optional period, appointment letter needs
  -- letter_type, experience cert needs none extra) -- avoids a wide,
  -- mostly-NULL table and matches this project's existing JSON-blob
  -- convention (company_related_info, address, etc. on employees).
  `request_fields` longtext DEFAULT NULL COMMENT 'JSON: type-specific fields',

  -- 'system' = auto-generate PDF immediately on approval (no human
  -- print/sign step); 'manual' = system still generates the base PDF,
  -- but HR must print, physically sign+seal, then scan/upload it back
  -- (see scanned_file_path) before the employee can download it.
  `generation_mode` enum('system','manual') NOT NULL DEFAULT 'system',

  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',

  -- Set on approval. For generation_mode='system', the employee can
  -- download as soon as status='approved'. For 'manual', status can be
  -- 'approved' while scanned_file_path is still NULL (HR approved the
  -- *request*, but hasn't uploaded the signed scan yet) -- the download
  -- link in the UI should check scanned_file_path IS NOT NULL for
  -- manual-mode rows, not just status.
  `scanned_file_path` varchar(500) DEFAULT NULL,

  `rejection_reason` text DEFAULT NULL COMMENT 'mandatory when status=rejected, enforced in API not schema',

  -- Validity window of the ISSUED document (not the request itself).
  -- For non-NOC types this is set from document_request_templates on
  -- approval (today + default_validity_days). For NOC, the employee's
  -- own requested date_to (from request_fields) becomes validity_until.
  -- Used to hard-block a new request of the same type while a prior one
  -- is still within its validity window.
  `validity_until` date DEFAULT NULL,

  `approved_by` varchar(40) DEFAULT NULL COMMENT 'employees.sys_id or login id of approver',
  `approved_at` timestamp NULL DEFAULT NULL,

  `meta_data` longtext DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),

  PRIMARY KEY (`id`),
  UNIQUE KEY `uuid` (`uuid`),
  UNIQUE KEY `sys_id` (`sys_id`),
  KEY `employee_sys_id` (`employee_sys_id`),
  KEY `document_type` (`document_type`),
  KEY `status` (`status`),
  -- Supports the two lookups the API needs most: "does this employee
  -- have a currently-valid document of this type" (validity-window
  -- check) and "did this employee request this type in the last 15
  -- days" (cooldown check) -- both filter by employee+type+status+date.
  KEY `cooldown_lookup` (`employee_sys_id`, `document_type`, `status`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
