<?php
/**
 * GET /api/profit-loss/chart-data.php
 *
 * Paginated P&L chart data queried directly from financial_entries.
 * profit_loss table is NOT touched — that is the official monthly cron snapshot.
 *
 * Query params:
 *   period   = daily | weekly | monthly | quarterly | half_yearly | yearly
 *   page     = 0 (most recent block) | 1 (previous block) | 2 | …
 *   specific = exact unit key to jump to, e.g. '2026-07' (monthly), '2026-Q2'
 *              (quarterly), '2026-H1' (half_yearly), '2026' (yearly)
 *              When set, the server resolves the page automatically.
 *
 * P&L formula (three-tier):
 *   Revenue          = account_head='sales'                                type='credit'
 *   COGS             = account_head='purchase'                             type='debit'
 *   Gross Profit     = Revenue - COGS
 *   OpEx             = account_head IN ('expense','payroll_expense')       type='debit'
 *   Operating Profit = Gross Profit - OpEx
 *   Investor Returns = account_head='investor_return'                      type='debit'
 *   Directors' Net   = Operating Profit - Investor Returns
 */

require_once '../../server/db_connection.php';
jsonHeaders();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') sendError('Method not allowed', 405);

$period   = $_GET['period']   ?? 'monthly';
$page     = max(0, (int)($_GET['page'] ?? 0));
$specific = isset($_GET['specific']) ? trim($_GET['specific']) : null;

$allowed = ['daily','weekly','monthly','quarterly','half_yearly','yearly'];
if (!in_array($period, $allowed)) sendError('Invalid period');

$today = new DateTime('today');

// ─── Date range + expected labels ────────────────────────────────────────────
$rangeStart = null;
$rangeEnd   = null;
$labels     = [];      // ordered period_key list to fill chart (zeros for missing)
$rangeLabel = '';
$groupExpr  = '';
$maxPages   = 10;

switch ($period) {

    // ── DAILY: 7-day sliding window per page, max ~3 months ──────────────────
    case 'daily':
        $block    = 7;
        $maxPages = 13;   // 13 × 7 = 91 days ≈ 3 months
        $page     = min($page, $maxPages - 1);

        $rangeEnd   = (clone $today)->modify('-' . ($page * $block) . ' days');
        $rangeStart = (clone $rangeEnd)->modify('-' . ($block - 1) . ' days');

        $cur = clone $rangeStart;
        while ($cur <= $rangeEnd) {
            $labels[] = $cur->format('Y-m-d');
            $cur->modify('+1 day');
        }

        $groupExpr  = "DATE(date)";
        $rangeLabel = $rangeStart->format('d M') . ' – ' . $rangeEnd->format('d M Y');
        break;

    // ── WEEKLY: 7-week sliding window per page, max ~1.3 years ───────────────
    case 'weekly':
        $block    = 7;    // weeks per page
        $maxPages = 10;   // 10 × 7 = 70 weeks ≈ 1.3 years
        $page     = min($page, $maxPages - 1);

        // End of current week = this coming Sunday (or today if Sunday)
        $dow             = (int)$today->format('N'); // 1=Mon…7=Sun
        $daysToSunday    = $dow === 7 ? 0 : (7 - $dow);
        $currentSunday   = (clone $today)->modify("+{$daysToSunday} days");

        $rangeEnd   = (clone $currentSunday)->modify('-' . ($page * $block * 7) . ' days');
        $rangeStart = (clone $rangeEnd)->modify('-' . ($block * 7 - 1) . ' days');

        // Week labels = Monday of each ISO week in range
        $cur = clone $rangeStart;
        $dow = (int)$cur->format('N');
        if ($dow !== 1) $cur->modify('-' . ($dow - 1) . ' days');
        while ($cur <= $rangeEnd) {
            $labels[] = $cur->format('Y-m-d');
            $cur->modify('+7 days');
        }

        $groupExpr  = "DATE(DATE_SUB(date, INTERVAL WEEKDAY(date) DAY))";
        $rangeLabel = $rangeStart->format('d M') . ' – ' . $rangeEnd->format('d M Y');
        break;

    // ── MONTHLY: 6-month block per page, max 2.5 years ───────────────────────
    case 'monthly':
        $block    = 6;
        $maxPages = 5;    // 5 × 6 = 30 months ≈ 2.5 years
        $page     = min($page, $maxPages - 1);

        // specific = 'YYYY-MM': find the page that contains this month
        if ($specific && preg_match('/^(\d{4})-(\d{2})$/', $specific, $m)) {
            $specY      = (int)$m[1]; $specM = (int)$m[2];
            $nowY       = (int)$today->format('Y');
            $nowM       = (int)$today->format('m');
            $monthsBack = ($nowY - $specY) * 12 + ($nowM - $specM);
            $page       = max(0, (int)floor($monthsBack / $block));
            $page       = min($page, $maxPages - 1);
        }

        $endYear  = (int)$today->format('Y');
        $endMonth = (int)$today->format('m') - $page * $block;
        while ($endMonth <= 0) { $endMonth += 12; $endYear--; }

        $startMonth = $endMonth - ($block - 1);
        $startYear  = $endYear;
        while ($startMonth <= 0) { $startMonth += 12; $startYear--; }

        $y = $startYear; $mo = $startMonth;
        for ($i = 0; $i < $block; $i++) {
            $labels[] = sprintf('%04d-%02d', $y, $mo);
            $mo++;
            if ($mo > 12) { $mo = 1; $y++; }
        }

        $rangeStart = new DateTime(sprintf('%04d-%02d-01', $startYear, $startMonth));
        $rangeEnd   = new DateTime(sprintf('%04d-%02d-01', $endYear, $endMonth));
        $rangeEnd->modify('last day of this month');

        $groupExpr  = "DATE_FORMAT(date, '%Y-%m')";
        $rangeLabel = $rangeStart->format('M Y') . ' – ' . $rangeEnd->format('M Y');
        break;

    // ── QUARTERLY: 4-quarter block per page, max 5 years ─────────────────────
    case 'quarterly':
        $block    = 4;
        $maxPages = 5;    // 5 × 4 = 20 quarters = 5 years
        $page     = min($page, $maxPages - 1);

        $nowQ    = (int)ceil((int)$today->format('m') / 3);
        $nowY    = (int)$today->format('Y');
        $nowQIdx = $nowY * 4 + ($nowQ - 1);

        // specific = 'YYYY-Q1'
        if ($specific && preg_match('/^(\d{4})-Q([1-4])$/', $specific, $m)) {
            $specQIdx = (int)$m[1] * 4 + ((int)$m[2] - 1);
            $page     = max(0, min($maxPages - 1, (int)floor(($nowQIdx - $specQIdx) / $block)));
        }

        $endQIdx   = $nowQIdx - $page * $block;
        $startQIdx = $endQIdx - $block + 1;

        for ($qi = $startQIdx; $qi <= $endQIdx; $qi++) {
            [$y, $q] = qIdxToYQ($qi);
            $labels[] = "{$y}-Q{$q}";
        }

        $rangeStart = qIdxToStart($startQIdx);
        $rangeEnd   = qIdxToEnd($endQIdx);
        $rangeLabel = reset($labels) . ' – ' . end($labels);
        $groupExpr  = "CONCAT(YEAR(date), '-Q', QUARTER(date))";
        break;

    // ── HALF-YEARLY: 4 half-years per page, max 8 years ──────────────────────
    case 'half_yearly':
        $block    = 4;
        $maxPages = 4;    // 4 × 4 = 16 half-years = 8 years
        $page     = min($page, $maxPages - 1);

        $nowH    = (int)$today->format('m') <= 6 ? 1 : 2;
        $nowY    = (int)$today->format('Y');
        $nowHIdx = $nowY * 2 + ($nowH - 1);

        // specific = 'YYYY-H1' or 'YYYY-H2'
        if ($specific && preg_match('/^(\d{4})-H([12])$/', $specific, $m)) {
            $specHIdx = (int)$m[1] * 2 + ((int)$m[2] - 1);
            $page     = max(0, min($maxPages - 1, (int)floor(($nowHIdx - $specHIdx) / $block)));
        }

        $endHIdx   = $nowHIdx - $page * $block;
        $startHIdx = $endHIdx - $block + 1;

        for ($hi = $startHIdx; $hi <= $endHIdx; $hi++) {
            [$y, $h] = hIdxToYH($hi);
            $labels[] = "{$y}-H{$h}";
        }

        $rangeStart = hIdxToStart($startHIdx);
        $rangeEnd   = hIdxToEnd($endHIdx);
        $rangeLabel = reset($labels) . ' – ' . end($labels);
        $groupExpr  = "CONCAT(YEAR(date), '-H', IF(MONTH(date)<=6,1,2))";
        break;

    // ── YEARLY: 5-year block per page, max 20 years ───────────────────────────
    case 'yearly':
        $block    = 5;
        $maxPages = 4;    // 4 × 5 = 20 years
        $page     = min($page, $maxPages - 1);

        $nowY = (int)$today->format('Y');

        // specific = 'YYYY'
        if ($specific && preg_match('/^(\d{4})$/', $specific, $m)) {
            $specY = (int)$m[1];
            $page  = max(0, min($maxPages - 1, (int)floor(($nowY - $specY) / $block)));
        }

        $endY   = $nowY - $page * $block;
        $startY = $endY - $block + 1;
        $labels = array_map('strval', range($startY, $endY));

        $rangeStart = new DateTime("{$startY}-01-01");
        $rangeEnd   = new DateTime("{$endY}-12-31");
        $rangeLabel = "{$startY} – {$endY}";
        $groupExpr  = "CAST(YEAR(date) AS CHAR)";
        break;
}

$startStr = $rangeStart->format('Y-m-d');
$endStr   = $rangeEnd->format('Y-m-d');

// ─── Grouped chart data (zeros filled server-side for missing labels) ─────────
$chartStmt = $pdo->prepare("
    SELECT
        {$groupExpr} AS period_key,
        SUM(CASE WHEN account_head = 'sales'                                       AND type = 'credit' THEN amount ELSE 0 END) AS revenue,
        SUM(CASE WHEN account_head = 'purchase'                                    AND type = 'debit'  THEN amount ELSE 0 END) AS cogs,
        SUM(CASE WHEN account_head IN ('expense','payroll_expense')                AND type = 'debit'  THEN amount ELSE 0 END) AS opex,
        SUM(CASE WHEN account_head = 'investor_return'                             AND type = 'debit'  THEN amount ELSE 0 END) AS investor_returns,
        -- Gross Profit = Revenue - COGS
        SUM(CASE WHEN account_head = 'sales'    AND type = 'credit' THEN amount ELSE 0 END)
        - SUM(CASE WHEN account_head = 'purchase' AND type = 'debit'  THEN amount ELSE 0 END) AS gross_profit,
        -- Operating Profit = Gross Profit - OpEx
        SUM(CASE WHEN account_head = 'sales'    AND type = 'credit' THEN amount ELSE 0 END)
        - SUM(CASE WHEN account_head IN ('purchase','expense','payroll_expense')   AND type = 'debit'  THEN amount ELSE 0 END) AS operating_profit,
        -- Directors' Net = Operating Profit - Investor Returns
        SUM(CASE WHEN account_head = 'sales'    AND type = 'credit' THEN amount ELSE 0 END)
        - SUM(CASE WHEN account_head IN ('purchase','expense','payroll_expense','investor_return') AND type = 'debit' THEN amount ELSE 0 END) AS net
    FROM financial_entries
    WHERE date BETWEEN :start AND :end
    GROUP BY period_key
    ORDER BY period_key ASC
");
$chartStmt->execute([':start' => $startStr, ':end' => $endStr]);
$rawGrouped = $chartStmt->fetchAll(PDO::FETCH_ASSOC);

// Key by period_key for O(1) lookup
$byKey = [];
foreach ($rawGrouped as $r) {
    $byKey[$r['period_key']] = [
        'revenue'           => (float)$r['revenue'],
        'cogs'              => (float)$r['cogs'],
        'gross_profit'      => (float)$r['gross_profit'],
        'opex'              => (float)$r['opex'],
        'operating_profit'  => (float)$r['operating_profit'],
        'investor_returns'  => (float)$r['investor_returns'],
        'net'               => (float)$r['net'],    // Directors' Net
    ];
}

$zero = ['revenue' => 0, 'cogs' => 0, 'gross_profit' => 0, 'opex' => 0,
         'operating_profit' => 0, 'investor_returns' => 0, 'net' => 0];

// Fill zeros for every expected label
$grouped = [];
foreach ($labels as $lbl) {
    $lbl       = (string)$lbl;
    $grouped[] = array_merge(['period_key' => $lbl], $byKey[$lbl] ?? $zero);
}

// ─── Period summary (totals within the current range) ────────────────────────
$summaryStmt = $pdo->prepare("
    SELECT
        SUM(CASE WHEN account_head = 'sales'                                       AND type = 'credit' THEN amount ELSE 0 END) AS total_revenue,
        SUM(CASE WHEN account_head = 'purchase'                                    AND type = 'debit'  THEN amount ELSE 0 END) AS total_cogs,
        SUM(CASE WHEN account_head = 'sales'    AND type = 'credit' THEN amount ELSE 0 END)
        - SUM(CASE WHEN account_head = 'purchase' AND type = 'debit'  THEN amount ELSE 0 END) AS total_gross_profit,
        SUM(CASE WHEN account_head IN ('expense','payroll_expense')                AND type = 'debit'  THEN amount ELSE 0 END) AS total_opex,
        SUM(CASE WHEN account_head = 'sales'    AND type = 'credit' THEN amount ELSE 0 END)
        - SUM(CASE WHEN account_head IN ('purchase','expense','payroll_expense')   AND type = 'debit'  THEN amount ELSE 0 END) AS total_operating_profit,
        SUM(CASE WHEN account_head = 'investor_return'                             AND type = 'debit'  THEN amount ELSE 0 END) AS total_investor_returns,
        SUM(CASE WHEN account_head = 'sales'    AND type = 'credit' THEN amount ELSE 0 END)
        - SUM(CASE WHEN account_head IN ('purchase','expense','payroll_expense','investor_return') AND type = 'debit' THEN amount ELSE 0 END) AS period_net,
        COUNT(DISTINCT DATE(date)) AS active_days
    FROM financial_entries
    WHERE date BETWEEN :start AND :end
");
$summaryStmt->execute([':start' => $startStr, ':end' => $endStr]);
$summary = $summaryStmt->fetch(PDO::FETCH_ASSOC);
foreach ($summary as &$v) $v = (float)$v;
unset($v);

// ─── Recent transactions within range ────────────────────────────────────────
$recentStmt = $pdo->prepare("
    SELECT date, account_head, type, amount, purpose AS note
    FROM financial_entries
    WHERE account_head IN ('sales','purchase','expense','payroll_expense','investor_return')
      AND date BETWEEN :start AND :end
    ORDER BY date DESC
    LIMIT 50
");
$recentStmt->execute([':start' => $startStr, ':end' => $endStr]);
$recent = $recentStmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($recent as &$r) $r['amount'] = (float)$r['amount'];
unset($r);

sendSuccess([
    'grouped'     => $grouped,
    'summary'     => $summary,
    'recent'      => $recent,
    'period'      => $period,
    'page'        => $page,
    'max_pages'   => $maxPages,
    'range_label' => $rangeLabel,
    'range_start' => $startStr,
    'range_end'   => $endStr,
    'can_prev'    => $page < $maxPages - 1,
    'can_next'    => $page > 0,
]);

// ─── Helper functions ─────────────────────────────────────────────────────────
function qIdxToYQ(int $qi): array {
    $y = (int)floor($qi / 4);
    $q = (($qi % 4) + 4) % 4 + 1;
    return [$y, $q];
}
function qIdxToStart(int $qi): DateTime {
    [$y, $q] = qIdxToYQ($qi);
    return new DateTime(sprintf('%04d-%02d-01', $y, ($q - 1) * 3 + 1));
}
function qIdxToEnd(int $qi): DateTime {
    [$y, $q] = qIdxToYQ($qi);
    $d = new DateTime(sprintf('%04d-%02d-01', $y, $q * 3));
    return $d->modify('last day of this month');
}

function hIdxToYH(int $hi): array {
    $y = (int)floor($hi / 2);
    $h = (($hi % 2) + 2) % 2 + 1;
    return [$y, $h];
}
function hIdxToStart(int $hi): DateTime {
    [$y, $h] = hIdxToYH($hi);
    return new DateTime(sprintf('%04d-%02d-01', $y, $h === 1 ? 1 : 7));
}
function hIdxToEnd(int $hi): DateTime {
    [$y, $h] = hIdxToYH($hi);
    $d = new DateTime(sprintf('%04d-%02d-01', $y, $h === 1 ? 6 : 12));
    return $d->modify('last day of this month');
}

// ─── Response helpers ─────────────────────────────────────────────────────────
function sendSuccess(mixed $data, int $code = 200): void {
    http_response_code($code);
    echo json_encode(['status' => 'success', 'data' => $data], JSON_UNESCAPED_UNICODE);
    exit;
}
function sendError(string $msg, int $code = 400): void {
    http_response_code($code);
    echo json_encode(['status' => 'error', 'message' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}
function jsonHeaders(): void {
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }
}