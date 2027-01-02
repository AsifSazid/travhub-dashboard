<?php
/**
 * ═══════════════════════════════════════════════════════════
 * TravHub Global Limited — sys_id Generator v2
 * ═══════════════════════════════════════════════════════════
 * File: server/sys_id_generator_v2.php
 *
 * FORMAT:  THR-{BLOCK}{YY}-{SHORT}-{SERIAL}
 * EXAMPLE: THR-A26-LD-0000
 *
 * Parts:
 *   THR    → Company code (fixed)
 *   A      → Odometer block (A-Z), increments when serial maxes out
 *   26     → Year (2-digit, resets yearly)
 *   LD     → Table short code
 *   0000   → Base-36 serial (0000–ZZZZ = 0–1,679,615 per block per year)
 *
 * UUID format: {block}{yy}{serial}-xxxx-xxxx-xxxx-xxxxxxxxxxxx
 * Example:     a260000-xxxx-... (first 8 chars from sys_id data)
 *
 * PUBLIC API:
 *   generateV2IDs(PDO $pdo, string $tag): array  → ['uuid'=>..., 'sys_id'=>...]
 *   generateV2SysId(PDO $pdo, string $tag): string
 *   buildCustomUUID(string $block, string $yy, string $serial): string
 *
 * REGISTRY (add new tables here):
 *   'leads'    → LD
 *   'works'    → WK
 *   'services' → SV
 * ═══════════════════════════════════════════════════════════
 */

// ─── Registry ────────────────────────────────────────────────
/**
 * Add new entity tags here.
 * 'short'  → 2-char code used in sys_id
 * 'table'  → MySQL table name
 */
function _v2Registry(): array
{
    return [
        'leads'    => ['table' => 'leads',    'short' => 'LD'],
        'works'    => ['table' => 'works',    'short' => 'WK'],
        'services' => ['table' => 'services', 'short' => 'SV'],
        'departments'   => ['table' => 'departments',   'short' => 'DP'],
        'service_works' => ['table' => 'service_works', 'short' => 'SW'],
        'tasks'         => ['table' => 'tasks',         'short' => 'TK'],
        'notifications' => ['table' => 'notifications', 'short' => 'NT'],
        'task_notes'    => ['table' => 'task_notes',    'short' => 'TN'],
        'sm_posts'       => ['table' => 'sm_posts',       'short' => 'SM'],
        'air_tickets'         => ['table' => 'air_tickets',         'short' => 'AT'],
        'hotel_services'           => ['table' => 'hotel_services',           'short' => 'HS'],
        'transport_services_module'     => ['table' => 'transport_services',       'short' => 'TM'],
        'transport_work_services_module'=> ['table' => 'transport_work_services', 'short' => 'TW'],
        'traveler_documents'  => ['table' => 'traveler_documents',  'short' => 'DC'],
        'travelers'           => ['table' => 'travelers',           'short' => 'TR'],
        'batches'             => ['table' => 'batches',             'short' => 'BT'],
        'traveler_links'      => ['table' => 'traveler_links',      'short' => 'LK'],
        'traveler_groups'         => ['table' => 'traveler_groups',         'short' => 'GR'],
        'traveler_group_members'  => ['table' => 'traveler_group_members',  'short' => 'GM'],
        'portal_links'        => ['table' => 'portal_links',        'short' => 'PL'],
        'financial_entries'   => ['table' => 'financial_entries',   'short' => 'FE'],
        'ac_banking_stmts'    => ['table' => 'ac_banking_stmts',    'short' => 'AS'],
        'ac_instrument_tracking' => ['table' => 'ac_instrument_tracking', 'short' => 'IT'],
        'gateway_payments' => ['table' => 'gateway_payments', 'short' => 'GP'],
        'loans' => ['table' => 'loans', 'short' => 'LN'],
        'loan_installments' => ['table' => 'loan_installments', 'short' => 'LI'],
        'loan_repayments' => ['table' => 'loan_repayments', 'short' => 'LR'],
        'employee_permissions' => ['table' => 'employee_permissions', 'short' => 'PM'],
        'package_services'     => ['table' => 'package_services',     'short' => 'PK'],
        'visa_types'           => ['table' => 'visa_types',           'short' => 'VT'],
        'visa_categories'      => ['table' => 'visa_categories',      'short' => 'VC'],
        'master_visa_services' => ['table' => 'master_visa_services', 'short' => 'VS'],
        'visa_services'        => ['table' => 'visa_services',        'short' => 'VI'],
        'profit_loss'        => ['table' => 'profit_loss',        'short' => 'PL'],
        'director_loans'      => ['table' => 'director_loans',      'short' => 'DL'],
        'investment_services' => ['table' => 'investment_services', 'short' => 'IS'],
        'investor_deals'      => ['table' => 'investor_deals',      'short' => 'IV'],
        'investor_returns'    => ['table' => 'investor_returns',    'short' => 'IR'],
        'gateway_charge_rates' => ['table' => 'gateway_charge_rates', 'short' => 'GC'],
        'document_requests'           => ['table' => 'document_requests',           'short' => 'DR'],
        'document_request_templates'  => ['table' => 'document_request_templates',  'short' => 'DT'],
        'requisitions'                => ['table' => 'requisitions',                'short' => 'RQ'],
        'requisition_comments'        => ['table' => 'requisition_comments',        'short' => 'RC'],
        'requisition_threshold_audit' => ['table' => 'requisition_threshold_audit', 'short' => 'RA'],
        'requisition_delegations'     => ['table' => 'requisition_delegations',     'short' => 'RD'],
        'requisition_budgets'         => ['table' => 'requisition_budgets',         'short' => 'RB'],
        'purchases'                   => ['table' => 'purchases',                   'short' => 'PU'],
        'purchase_invoices'           => ['table' => 'purchase_invoices',           'short' => 'PI'],
        'vendor_types'                => ['table' => 'vendor_types',                'short' => 'VY'],
    ];
}

// ─── Base-36 Helpers ─────────────────────────────────────────

/**
 * Convert integer to Base-36 string with fixed width (uppercase).
 * e.g. toB36(0, 4) → "0000", toB36(35, 4) → "000Z", toB36(1679615, 4) → "ZZZZ"
 */
function toB36(int $n, int $width = 4): string
{
    return str_pad(strtoupper(base_convert((string)$n, 10, 36)), $width, '0', STR_PAD_LEFT);
}

/**
 * Convert Base-36 string back to integer.
 */
function fromB36(string $b36): int
{
    return (int) base_convert(strtolower($b36), 36, 10);
}

/**
 * Max value for a 4-char Base-36 serial: ZZZZ = 1,679,615
 */
function _b36Max(): int
{
    return fromB36('ZZZZ'); // 1,679,615
}

// ─── Core Generator ──────────────────────────────────────────

/**
 * Generate next sys_id for a given tag.
 */
/**
 * ─── Concurrency note (added 2026-12-14) ─────────────────────
 * generateV2SysId() is called both standalone (own transaction, see
 * below) and from inside a caller's own transaction (e.g. store.php's
 * traveler-create chain — see Part 1 item #3). To support both, this
 * function itself does NOT start/commit a transaction. Instead it
 * takes a row lock via _v2LockTagYear() that is held until whichever
 * transaction is currently open (the caller's, or the implicit one
 * SQL throws you into on first write) commits or rolls back. A
 * caller that is not already inside a transaction MUST wrap its own
 * call in $pdo->beginTransaction() / commit() — generateV2IDs() alone
 * is not safe against races without that.
 *
 * The lock is taken on a tiny `sys_id_locks` table (one row per
 * tag+year), not on the data table itself — this avoids the
 * no-matching-row edge case where two concurrent "first ever row for
 * this tag/year" requests would have nothing to FOR UPDATE on the
 * data table and could both pick block A / serial 0.
 * ───────────────────────────────────────────────────────────── */

/**
 * (2026-12-29 fix) Previously this ran `CREATE TABLE IF NOT EXISTS
 * sys_id_locks (...)` on every single call, "for idempotency". In
 * MySQL/MariaDB, CREATE TABLE — even with IF NOT EXISTS, and even when
 * the table already exists and nothing changes — is always parsed as a
 * DDL statement, and DDL statements always trigger an implicit COMMIT
 * of whatever transaction is currently open. Since this function is
 * called from inside store.php's (and others') own already-open
 * transaction, that implicit commit silently closed the caller's
 * transaction mid-chain, causing a later statement to fail with
 * "There is no active transaction" (observed 2026-12-29, after
 * sys_id_locks had been dropped and recreated during a data cleanup —
 * but the bug exists on every single request, with or without that
 * trigger, because the CREATE TABLE runs unconditionally every time).
 *
 * Fix: the table is now created once via the migration
 * (migrations/ — see `sys_id_locks` manual-creation SQL), and this
 * function no longer issues any DDL at request time. If the table is
 * ever missing again, calls below will fail loudly with a clear
 * "table doesn't exist" SQL error instead of silently corrupting the
 * caller's transaction — which is the correct failure mode (ask the
 * table to be (re)created via migration, don't paper over it inside a
 * live transaction).
 */
function _v2EnsureLockTable(PDO $pdo): void
{
    // Intentionally a no-op now — see doc comment above.
}

/**
 * Take (and if needed create) the row lock for a given tag+year.
 * MUST be called inside an open transaction — the caller is
 * responsible for beginTransaction()/commit()/rollBack().
 * Returns the locked row (or null if it didn't exist and was just created).
 */
function _v2LockTagYear(PDO $pdo, string $lockKey): ?array
{
    // Try to insert a fresh lock row; ignore if it already exists.
    // This makes the very first call for a tag+year also go through
    // the same FOR UPDATE path below instead of a separate branch.
    $pdo->prepare("INSERT IGNORE INTO sys_id_locks (lock_key) VALUES (?)")
        ->execute([$lockKey]);

    $stmt = $pdo->prepare("SELECT last_block, last_serial FROM sys_id_locks WHERE lock_key = ? FOR UPDATE");
    $stmt->execute([$lockKey]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return ($row && $row['last_block'] !== null) ? $row : null;
}

function generateV2SysId(PDO $pdo, string $tag): string
{
    $registry = _v2Registry();

    if (!isset($registry[$tag])) {
        throw new Exception("sys_id_generator_v2: unknown tag '{$tag}'");
    }

    $table = $registry[$tag]['table'];
    $short = $registry[$tag]['short'];
    $yy    = date('y'); // e.g. "26"

    $lockKey = "{$tag}:{$yy}";
    $lockedRow = _v2LockTagYear($pdo, $lockKey); // blocks here until any other request for the same tag+year commits/rolls back

    if ($lockedRow) {
        // Fast path: lock row already has the last-issued block/serial — no need to re-scan the data table.
        $block     = $lockedRow['last_block'];
        $serialInt = fromB36($lockedRow['last_serial']);

        if ($serialInt >= _b36Max()) {
            $nextBlock = chr(ord(strtoupper($block)) + 1);
            if ($nextBlock > 'Z') {
                throw new Exception("sys_id_generator_v2: odometer overflow for tag '{$tag}' in year {$yy}");
            }
            $block     = $nextBlock;
            $serialInt = 0;
        } else {
            $serialInt++;
        }
    } else {
        // First call for this tag+year (lock row just created empty) —
        // fall back to scanning the data table once, in case rows
        // already exist from before this lock table was introduced.
        $stmt = $pdo->prepare("
            SELECT sys_id
            FROM `{$table}`
            WHERE sys_id LIKE :pattern
            ORDER BY id DESC
            LIMIT 1
        ");
        $stmt->execute([':pattern' => "THR-_{$yy}-{$short}-%"]);
        $last = $stmt->fetchColumn();

        if ($last) {
            $parts   = explode('-', $last);
            $blockYY = $parts[1];
            $block   = $blockYY[0];
            $serial  = $parts[3];

            $serialInt = fromB36($serial);

            if ($serialInt >= _b36Max()) {
                $nextBlock = chr(ord(strtoupper($block)) + 1);
                if ($nextBlock > 'Z') {
                    throw new Exception("sys_id_generator_v2: odometer overflow for tag '{$tag}' in year {$yy}");
                }
                $block     = $nextBlock;
                $serialInt = 0;
            } else {
                $serialInt++;
            }
        } else {
            $block     = 'A';
            $serialInt = 0;
        }
    }

    $serial = toB36($serialInt, 4);

    // Persist the new last-issued block/serial onto the locked row —
    // still inside the same lock/transaction, so no one else can read
    // a stale value until this commits.
    $pdo->prepare("UPDATE sys_id_locks SET last_block = ?, last_serial = ? WHERE lock_key = ?")
        ->execute([$block, $serial, $lockKey]);

    return "THR-{$block}{$yy}-{$short}-{$serial}";
}

// ─── Custom UUID Builder ─────────────────────────────────────

function buildCustomUUID(string $block, string $yy, string $serial): string
{
    $seg1 = strtolower($block) . $yy . strtolower($serial);
    $seg1 = str_pad($seg1, 8, '0', STR_PAD_RIGHT);

    $rand = random_bytes(10);
    $hex  = bin2hex($rand);

    $s2 = substr($hex, 0, 4);
    $s3 = '4' . substr($hex, 4, 3);
    $s4 = dechex(0x80 | (hexdec(substr($hex, 7, 2)) & 0x3f)) . substr($hex, 9, 2);
    $s5 = substr($hex, 11, 12);

    return "{$seg1}-{$s2}-{$s3}-{$s4}-{$s5}";
}

// ─── Public API ──────────────────────────────────────────────

/**
 * Generate a sys_id + uuid for $tag, safely under concurrent calls.
 *
 * If the caller is NOT already inside a transaction, this starts and
 * commits its own transaction around the lock+generate step. If the
 * caller IS already inside a transaction (e.g. store.php's atomic
 * traveler-create chain, see Part 1 item #3), this detects that via
 * $pdo->inTransaction() and does NOT start a nested one — the lock
 * row stays held until the caller's own transaction commits/rolls
 * back, which is what we want (the ID must not be reused even if the
 * rest of the caller's work fails and rolls back after this point —
 * see note below on "burned" IDs).
 *
 * Note on rollback: if the caller's transaction rolls back AFTER this
 * returns a sys_id, that sys_id is "burned" (skipped, never reused) —
 * this is intentional and standard practice (same as a DB AUTO_INCREMENT
 * column after a rolled-back insert). It avoids reintroducing a race
 * where two callers could receive the same ID after a rollback.
 */
function generateV2IDs(PDO $pdo, string $tag): array
{
    $ownTransaction = !$pdo->inTransaction();

    if ($ownTransaction) {
        $pdo->beginTransaction();
    }

    try {
        $sysId = generateV2SysId($pdo, $tag);

        if ($ownTransaction) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($ownTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $parts  = explode('-', $sysId);
    $blockYY = $parts[1];
    $block   = $blockYY[0];
    $yy      = substr($blockYY, 1);
    $serial  = $parts[3];

    $uuid = buildCustomUUID($block, $yy, $serial);

    return [
        'uuid'   => $uuid,
        'sys_id' => $sysId,
    ];
}