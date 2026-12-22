-- ════════════════════════════════════════════════════════════
-- TMSS — Issue Tracker Part 1, Item #1 migration
-- Date: 2026-12-14
-- Purpose: Add DB-level UNIQUE constraints on travelers.passport_no
--          and travelers.nid_no to close the duplicate-check race
--          condition (store.php's checkForDuplicates() alone is not
--          enough under concurrent requests).
-- ════════════════════════════════════════════════════════════

-- STEP 1 — Read-only check: run this FIRST. If either query returns
-- any rows, you have existing duplicate passport_no/nid_no values
-- that must be resolved by hand (merge, clear one, etc.) before the
-- ALTER TABLE statements below will succeed.

SELECT passport_no, COUNT(*) AS cnt
FROM travelers
WHERE passport_no IS NOT NULL AND passport_no <> ''
GROUP BY passport_no
HAVING cnt > 1;

SELECT nid_no, COUNT(*) AS cnt
FROM travelers
WHERE nid_no IS NOT NULL AND nid_no <> ''
GROUP BY nid_no
HAVING cnt > 1;

-- STEP 2 — Only run this if both queries above returned ZERO rows.
-- MySQL/MariaDB UNIQUE indexes treat multiple NULLs as distinct (not
-- a collision), so travelers with no passport/NID on file are fine.
-- The application code (store.php) has already been updated to store
-- NULL instead of '' for a missing document number, which is required
-- for this to behave correctly — do not run this against old code.

ALTER TABLE travelers ADD UNIQUE INDEX uniq_passport_no (passport_no);
ALTER TABLE travelers ADD UNIQUE INDEX uniq_nid_no (nid_no);

-- STEP 3 — Supporting table used by the new sys_id row-locking fix
-- (Issue Tracker Part 1, Item #2). Created automatically by the PHP
-- code on first use (CREATE TABLE IF NOT EXISTS), but listed here
-- too for visibility / so it shows up in a schema review:

-- CREATE TABLE IF NOT EXISTS sys_id_locks (
--     lock_key VARCHAR(64) PRIMARY KEY,
--     last_block VARCHAR(2) NULL,
--     last_serial VARCHAR(8) NULL
-- ) ENGINE=InnoDB;
