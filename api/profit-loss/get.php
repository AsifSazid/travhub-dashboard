<?php
/**
 * GET /api/profit-loss/get.php
 *
 * Query params:
 *   period  = monthly|yearly          (default: monthly)
 *   source  = all|manual|auto         (default: all)
 *   year    = 2026                    (optional filter)
 *
 * Returns:
 *   grouped  — P&L grouped by period
 *   records  — raw rows (latest 100)
 *   summary  — lifetime totals
 */

require_once '../../server/db_connection.php';
jsonHeaders();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') sendError('Method not allowed', 405);

$period  = $_GET['period']  ?? 'monthly';
$source  = $_GET['source']  ?? 'all';
$yearFilter = isset($_GET['year']) ? (int)$_GET['year'] : null;

$allowedPeriods  = ['monthly', 'yearly'];
$allowedSources  = ['all', 'manual', 'auto'];

if (!in_array($period, $allowedPeriods))  sendError('Invalid period');
if (!in_array($source, $allowedSources)) sendError('Invalid source');

// ─── Grouping expression ──────────────────────────────────────────────────────
$groupExpr = match($period) {
    'monthly' => "DATE_FORMAT(date, '%Y-%m')",
    'yearly'  => "YEAR(date)",
};

// ─── WHERE clauses ────────────────────────────────────────────────────────────
$whereParts = [];
$params     = [];

if ($source !== 'all') {
    $whereParts[] = "source = :source";
    $params[':source'] = $source;
}
if ($yearFilter) {
    $whereParts[] = "YEAR(date) = :year";
    $params[':year'] = $yearFilter;
}

$whereSQL = $whereParts ? ('WHERE ' . implode(' AND ', $whereParts)) : '';

// ─── Grouped query ────────────────────────────────────────────────────────────
$groupedStmt = $pdo->prepare("
    SELECT
        {$groupExpr}                                                        AS period_key,
        SUM(CASE WHEN type='profit' THEN amount ELSE 0 END)                AS total_profit,
        SUM(CASE WHEN type='loss'   THEN amount ELSE 0 END)                AS total_loss,
        SUM(CASE WHEN type='profit' THEN amount ELSE -amount END)          AS net,
        SUM(revenue)                                                        AS revenue,
        SUM(cogs)                                                           AS cogs,
        SUM(gross_profit)                                                   AS gross_profit,
        SUM(opex)                                                           AS opex,
        MAX(source)                                                         AS source
    FROM profit_loss
    {$whereSQL}
    GROUP BY period_key
    ORDER BY period_key ASC
");
$groupedStmt->execute($params);
$grouped = $groupedStmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($grouped as &$r) {
    $r['total_profit'] = (float)$r['total_profit'];
    $r['total_loss']   = (float)$r['total_loss'];
    $r['net']          = (float)$r['net'];
    $r['revenue']      = (float)$r['revenue'];
    $r['cogs']         = (float)$r['cogs'];
    $r['gross_profit'] = (float)$r['gross_profit'];
    $r['opex']         = (float)$r['opex'];
}
unset($r);

// ─── Raw records ──────────────────────────────────────────────────────────────
$rawStmt = $pdo->prepare("
    SELECT id, uuid, sys_id, type, amount, revenue, cogs, gross_profit, opex,
           note, date, period_month, period_year, source, created_at
    FROM profit_loss
    {$whereSQL}
    ORDER BY date DESC
    LIMIT 100
");
$rawStmt->execute($params);
$records = $rawStmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($records as &$r) {
    $r['amount']       = (float)$r['amount'];
    $r['revenue']      = (float)$r['revenue'];
    $r['cogs']         = (float)$r['cogs'];
    $r['gross_profit'] = (float)$r['gross_profit'];
    $r['opex']         = (float)$r['opex'];
    $r['period_month'] = $r['period_month'] !== null ? (int)$r['period_month'] : null;
    $r['period_year']  = $r['period_year']  !== null ? (int)$r['period_year']  : null;
}
unset($r);

// ─── Summary ──────────────────────────────────────────────────────────────────
$summaryStmt = $pdo->prepare("
    SELECT
        SUM(CASE WHEN type='profit' THEN amount ELSE -amount END) AS lifetime_net,
        SUM(CASE WHEN type='profit' THEN amount ELSE 0 END)       AS lifetime_profit,
        SUM(CASE WHEN type='loss'   THEN amount ELSE 0 END)       AS lifetime_loss,
        COUNT(*)                                                   AS total_records,
        MIN(date)                                                  AS from_date,
        MAX(date)                                                  AS to_date
    FROM profit_loss
    {$whereSQL}
");
$summaryStmt->execute($params);
$summary = $summaryStmt->fetch(PDO::FETCH_ASSOC);
$summary['lifetime_net']    = (float)$summary['lifetime_net'];
$summary['lifetime_profit'] = (float)$summary['lifetime_profit'];
$summary['lifetime_loss']   = (float)$summary['lifetime_loss'];
$summary['total_records']   = (int)$summary['total_records'];

sendSuccess([
    'grouped' => $grouped,
    'records' => $records,
    'summary' => $summary,
]);

// ─── Helpers ──────────────────────────────────────────────────────────────────
function sendSuccess(mixed $data, int $code = 200): void {
    http_response_code($code);
    echo json_encode(['status' => 'success', 'data' => $data], JSON_UNESCAPED_UNICODE);
    exit;
}
function sendError(string $message, int $code = 400): void {
    http_response_code($code);
    echo json_encode(['status' => 'error', 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}
function jsonHeaders(): void {
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }
}