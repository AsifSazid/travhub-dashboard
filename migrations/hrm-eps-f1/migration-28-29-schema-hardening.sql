-- FILE PATH: db/migration-28-29-schema-hardening.sql
-- One-time, manual migration for hrm-eps-audit-2026-12-30.md items #28 and #29.
-- Run by hand (phpMyAdmin / mysql CLI) against the dev DB first, then prod.
-- NOT auto-run by any script -- user reviews and runs each statement.

-- =====================================================================
-- #29: payroll_finals -- no unique index on (employee_id, month)
-- =====================================================================
-- Context: #3 already added an APP-LEVEL guard (FOR UPDATE row-lock +
-- existence check inside generate-salary.php's transaction) that blocks
-- creating a second non-cancelled payroll row for the same employee+month.
-- That guard is already sufficient day-to-day. A DB-level UNIQUE constraint
-- cannot be a plain UNIQUE(employee_id, month), because a 'cancelled' row
-- legitimately coexists with a new row for the same employee+month (the
-- whole point of allowing regeneration after cancellation).
--
-- MySQL/MariaDB supports a *partial* unique index via a generated column,
-- which gives true DB-level protection without blocking the cancelled-then-
-- regenerate case. This is optional (the app-level guard already covers the
-- risk) -- a defense-in-depth addition, not a required fix.
--
-- Verify your MariaDB/MySQL version supports functional/generated-column
-- indexes (MariaDB 10.2+, MySQL 5.7+) before running this.

ALTER TABLE `payroll_finals`
  ADD COLUMN `active_slip_key` VARCHAR(80)
    GENERATED ALWAYS AS (
      CASE WHEN `status` <> 'cancelled' THEN CONCAT(`employee_id`, '|', `month`) ELSE NULL END
    ) STORED;

ALTER TABLE `payroll_finals`
  ADD UNIQUE KEY `uniq_active_employee_month` (`active_slip_key`);

-- To roll back if this causes problems:
--   ALTER TABLE `payroll_finals` DROP KEY `uniq_active_employee_month`;
--   ALTER TABLE `payroll_finals` DROP COLUMN `active_slip_key`;


-- =====================================================================
-- #28: employees.email / employees.phone are JSON blobs (longtext) --
-- no DB-level email uniqueness is possible as the schema stands.
-- =====================================================================
-- This one is NOT a simple ALTER -- email is stored as JSON
-- (e.g. '{"primary":"x@y.com","secondary":"..."}'), and app code reads/
-- writes it as a JSON blob throughout (store.php, update.php, etc). Pulling
-- a real "primary_email" column out of that JSON would mean:
--   1. Adding a new generated column that extracts the JSON path, e.g.:
--        ALTER TABLE `employees`
--          ADD COLUMN `primary_email` VARCHAR(255)
--            GENERATED ALWAYS AS (JSON_UNQUOTE(JSON_EXTRACT(`email`, '$.primary'))) STORED;
--      (same idea for phone if ever needed)
--   2. Then adding a UNIQUE index on that generated column:
--        ALTER TABLE `employees` ADD UNIQUE KEY `uniq_primary_email` (`primary_email`);
--   3. BUT: this will FAIL at step 2 if any existing rows already have
--      duplicate or NULL-vs-NULL primary emails (MySQL/MariaDB UNIQUE allows
--      multiple NULLs, but exact duplicate non-null values will reject the
--      ALTER). You must check for existing duplicates first:
--        SELECT JSON_UNQUOTE(JSON_EXTRACT(email, '$.primary')) AS primary_email, COUNT(*)
--        FROM employees
--        GROUP BY primary_email
--        HAVING COUNT(*) > 1;
--      If that query returns any rows, resolve those duplicates manually
--      before running the ALTER below -- otherwise it will error out and
--      change nothing (ALTER TABLE ADD UNIQUE KEY is atomic/all-or-nothing).
--
-- This is left as a two-step manual process (check first, then apply)
-- rather than a single blind ALTER, specifically so existing duplicate
-- emails in the live data don't cause a failed/confusing migration run.

-- Step 1 -- run this first and review the output:
SELECT JSON_UNQUOTE(JSON_EXTRACT(email, '$.primary')) AS primary_email, COUNT(*) AS cnt
FROM employees
WHERE email IS NOT NULL
GROUP BY primary_email
HAVING COUNT(*) > 1;

-- Step 2 -- only run this if Step 1 returned ZERO rows:
-- ALTER TABLE `employees`
--   ADD COLUMN `primary_email` VARCHAR(255)
--     GENERATED ALWAYS AS (JSON_UNQUOTE(JSON_EXTRACT(`email`, '$.primary'))) STORED;
-- ALTER TABLE `employees` ADD UNIQUE KEY `uniq_primary_email` (`primary_email`);

-- To roll back if this causes problems:
--   ALTER TABLE `employees` DROP KEY `uniq_primary_email`;
--   ALTER TABLE `employees` DROP COLUMN `primary_email`;
