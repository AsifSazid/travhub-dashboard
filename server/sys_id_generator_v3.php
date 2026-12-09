<?php
/**
 * ═══════════════════════════════════════════════════════════
 * TravHub Global Limited — sys_id Generator v3
 * ═══════════════════════════════════════════════════════════
 * File: server/sys_id_generator_v3.php
 *
 * WHY v3: financial_entries writes 4 rows (legs) per transaction in
 * the common case (sale+purchase, or payment/receive + matching
 * bank leg), sometimes more (refund declare = up to 4 rows by
 * itself). v2's capacity (26 blocks × 4-char base-36 serial =
 * 26 × 1,679,616 ≈ 4.37 crore/year) was judged too tight against
 * an expected need of ~16 crore/year. v3 widens the serial to
 * 5 base-36 characters while keeping v2's exact block-odometer
 * structure, for a ~157 crore/year ceiling — comfortable headroom
 * above the 16 crore target.
 *
 * FORMAT:  THR-{BLOCK}{YY}-{SHORT}-{SERIAL}
 * EXAMPLE: THR-A26-FE-00000   (first id of block A, year 26)
 *          THR-A26-FE-ZZZZZ   (last id of block A — 60,466,175th)
 *          THR-B26-FE-00000   (block rolls over to B)
 *
 * Parts:
 *   THR    → Company code (fixed)
 *   A      → Odometer block (A–Z), increments when serial maxes out
 *   26     → Year (2-digit, resets yearly)
 *   FE     → Table short code
 *   00000  → Base-36 serial, 5 chars (00000–ZZZZZ = 0–60,466,175 per block per year)
 *
 * CAPACITY:
 *   Per block : 36^5         = 60,466,176
 *   Per year  : 26 × 60,466,176 = 1,572,120,576  (~157 crore)
 *   v2 had    : 26 × 1,679,616  =    43,669,616  (~4.37 crore)
 *   → ~36x more headroom than v2, well above the ~16 crore/year target.
 *
 * UUID format: {block}{yy}{serial}-xxxx-xxxx-xxxx-xxxxxxxxxxxx
 * Example:     a26000 00-xxxx-...  (first chars built from sys_id data,
 *              padded/truncated the same way v2's buildCustomUUID does)
 *
 * PUBLIC API:
 *   generateV3IDs(PDO $pdo, string $tag): array  → ['uuid'=>..., 'sys_id'=>...]
 *   generateV3SysId(PDO $pdo, string $tag): string
 *   buildCustomUUIDv3(string $block, string $yy, string $serial): string
 *
 * SCOPE (per user's instruction, 2026-12-07): v3 is for the financial
 * stack only for now — financial_entries, ac_banking_stmts,
 * ac_instrument_tracking. Every other v2 tag (leads, works, tasks,
 * etc.) stays on sys_id_generator_v2.php; do not migrate them here
 * without being asked.
 * ═══════════════════════════════════════════════════════════
 */

// ─── Registry (financial stack only — see SCOPE note above) ──
function _v3Registry(): array
{
    return [
        'financial_entries'      => ['table' => 'financial_entries',      'short' => 'FE'],
        'ac_banking_stmts'       => ['table' => 'ac_banking_stmts',       'short' => 'AS'],
        'ac_instrument_tracking' => ['table' => 'ac_instrument_tracking', 'short' => 'IT'],
    ];
}

// ─── Base-36 Helpers (5-char width, vs v2's 4-char) ──────────

/**
 * Convert integer to Base-36 string with fixed width (uppercase).
 * e.g. toB36v3(0) → "00000", toB36v3(60466175) → "ZZZZZ"
 */
function toB36v3(int $n, int $width = 5): string
{
    return str_pad(strtoupper(base_convert((string)$n, 10, 36)), $width, '0', STR_PAD_LEFT);
}

function fromB36v3(string $b36): int
{
    return (int) base_convert(strtolower($b36), 36, 10);
}

/**
 * Max value for a 5-char Base-36 serial: ZZZZZ = 60,466,175
 */
function _b36Maxv3(): int
{
    return fromB36v3('ZZZZZ'); // 60,466,175
}

// ─── Core Generator ──────────────────────────────────────────

function generateV3SysId(PDO $pdo, string $tag): string
{
    $registry = _v3Registry();

    if (!isset($registry[$tag])) {
        throw new Exception("sys_id_generator_v3: unknown tag '{$tag}' — v3 is scoped to the financial stack only (financial_entries, ac_banking_stmts, ac_instrument_tracking). Use sys_id_generator_v2.php for other tags.");
    }

    $table = $registry[$tag]['table'];
    $short = $registry[$tag]['short'];
    $yy    = date('y'); // e.g. "26"

    // 5-char serial means sys_id is one character longer than v2's
    // (THR-A26-FE-00000 vs THR-A26-FE-0000) — the LIKE pattern below
    // matches on the fixed prefix only, so it still finds the latest
    // row of either width; only rows already in v3's 5-char format
    // are then re-parsed below.
    $stmt = $pdo->prepare("
        SELECT sys_id
        FROM `{$table}`
        WHERE sys_id LIKE :pattern
          AND CHAR_LENGTH(SUBSTRING_INDEX(sys_id, '-', -1)) = 5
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

        $serialInt = fromB36v3($serial);

        if ($serialInt >= _b36Maxv3()) {
            $nextBlock = chr(ord(strtoupper($block)) + 1);
            if ($nextBlock > 'Z') {
                throw new Exception("sys_id_generator_v3: odometer overflow for tag '{$tag}' in year {$yy}");
            }
            $block     = $nextBlock;
            $serialInt = 0;
        } else {
            $serialInt++;
        }
    } else {
        // No existing v3 (5-char serial) row this year yet.
        // Start fresh at block A — v2 rows (4-char serial) for the
        // same tag/year are a different format and are left alone;
        // they are not renumbered or continued by v3.
        $block     = 'A';
        $serialInt = 0;
    }

    $serial = toB36v3($serialInt, 5);

    return "THR-{$block}{$yy}-{$short}-{$serial}";
}

// ─── Custom UUID Builder (same shape as v2's, 5-char serial) ──

function buildCustomUUIDv3(string $block, string $yy, string $serial): string
{
    $seg1 = strtolower($block) . $yy . strtolower($serial);
    $seg1 = substr(str_pad($seg1, 8, '0', STR_PAD_RIGHT), 0, 8); // keep 8 chars, same as v2

    $rand = random_bytes(10);
    $hex  = bin2hex($rand);

    $s2 = substr($hex, 0, 4);
    $s3 = '4' . substr($hex, 4, 3);
    $s4 = dechex(0x80 | (hexdec(substr($hex, 7, 2)) & 0x3f)) . substr($hex, 9, 2);
    $s5 = substr($hex, 11, 12);

    return "{$seg1}-{$s2}-{$s3}-{$s4}-{$s5}";
}

// ─── Public API ──────────────────────────────────────────────

function generateV3IDs(PDO $pdo, string $tag): array
{
    $sysId = generateV3SysId($pdo, $tag);

    $parts   = explode('-', $sysId);
    $blockYY = $parts[1];
    $block   = $blockYY[0];
    $yy      = substr($blockYY, 1);
    $serial  = $parts[3];

    $uuid = buildCustomUUIDv3($block, $yy, $serial);

    return [
        'uuid'   => $uuid,
        'sys_id' => $sysId,
    ];
}
