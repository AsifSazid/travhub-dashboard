<?php
/**
 * Monthly P&L Snapshot Cron
 *
 * Runs on the 4th of each month at 2:00 AM.
 * Calculates previous month's P&L from financial_entries
 * and inserts a snapshot into profit_loss table.
 *
 * Crontab entry (add via: crontab -e):
 *   0 2 4 * * php /var/www/html/travhub-dashboard-dev/api/cron/monthly_pl_snapshot.php >> /var/log/travhub_pl_cron.log 2>&1
 *
 * Manual trigger for a specific month:
 *   php monthly_pl_snapshot.php --month=10 --year=2026
 *
 * HTTP trigger (localhost only):
 *   GET /api/cron/monthly_pl_snapshot.php?month=10&year=2026
 */

define('CLI_MODE', php_sapi_name() === 'cli');

if (!CLI_MODE) {
    header('Content-Type: application/json; charset=utf-8');
    // Security: require a secret token for HTTP calls
    $token = $_GET['token'] ?? $_SERVER['HTTP_X_CRON_TOKEN'] ?? '';
    if ($token !== 'trhb_cron_2026') {
        http_response_code(403);
        exit(json_encode(['error' => 'Forbidden']));
    }
}

require_once __DIR__ . '/../../server/db_connection.php';
require_once __DIR__ . '/../../server/sys_id_generator_v2.php';

// ─── Determine target month ───────────────────────────────────────────────────
if (CLI_MODE) {
    $opts = getopt('', ['month:', 'year:']);
    $overrideMonth = $opts['month'] ?? null;
    $overrideYear  = $opts['year']  ?? null;
} else {
    $overrideMonth = $_GET['month'] ?? null;
    $overrideYear  = $_GET['year']  ?? null;
}

if ($overrideMonth && $overrideYear) {
    $targetMonth = (int)$overrideMonth;
    $targetYear  = (int)$overrideYear;
} else {
    // Default: last month
    $lastMonth   = new DateTime('first day of last month');
    $targetMonth = (int)$lastMonth->format('n');
    $targetYear  = (int)$lastMonth->format('Y');
}

$startDate    = sprintf('%04d-%02d-01', $targetYear, $targetMonth);
$endDate      = date('Y-m-t', strtotime($startDate)); // last day of month
$snapshotDate = $endDate;
$monthLabel   = date('F Y', strtotime($startDate));

clog("=== Monthly P&L Snapshot: {$targetYear}-" . sprintf('%02d', $targetMonth) . " ===");
clog("Period: {$startDate} to {$endDate}");

// ─── Duplicate guard ──────────────────────────────────────────────────────────
$checkStmt = $pdo->prepare("
    SELECT id FROM profit_loss
    WHERE period_month = ? AND period_year = ? AND source = 'auto'
    LIMIT 1
");
$checkStmt->execute([$targetMonth, $targetYear]);
if ($checkStmt->fetch()) {
    $msg = "SKIP: Auto snapshot for {$monthLabel} already exists.";
    clog($msg);
    if (!CLI_MODE) echo json_encode(['status' => 'skipped', 'message' => $msg]);
    exit(0);
}

// ─── Calculate P&L from financial_entries ────────────────────────────────────
/*
 * Account head convention (matches balance_sheet/endpoints.php):
 *   Revenue  : account_head = 'sales'                        (credit side)
 *   COGS     : account_head = 'purchase'                     (debit side)
 *   OpEx     : account_head IN ('expense', 'payroll_expense') (debit side)
 *
 * Formula:
 *   Gross Profit = Revenue - COGS
 *   Net          = Gross Profit - OpEx
 */
$plStmt = $pdo->prepare("
    SELECT
        COALESCE(SUM(CASE
            WHEN fe.account_head = 'sales' AND fe.type = 'credit' THEN  fe.amount
            WHEN fe.account_head = 'sales' AND fe.type = 'debit'  THEN -fe.amount
            ELSE 0
        END), 0) AS revenue,

        COALESCE(SUM(CASE
            WHEN fe.account_head = 'purchase' AND fe.type = 'debit'  THEN  fe.amount
            WHEN fe.account_head = 'purchase' AND fe.type = 'credit' THEN -fe.amount
            ELSE 0
        END), 0) AS cogs,

        COALESCE(SUM(CASE
            WHEN fe.account_head IN ('expense','payroll_expense') AND fe.type = 'debit'  THEN  fe.amount
            WHEN fe.account_head IN ('expense','payroll_expense') AND fe.type = 'credit' THEN -fe.amount
            ELSE 0
        END), 0) AS opex

    FROM financial_entries fe
    WHERE fe.date >= :start
      AND fe.date <= :end
      AND fe.account_head IN ('sales','purchase','expense','payroll_expense')
");
$plStmt->execute([':start' => $startDate, ':end' => $endDate]);
$calc = $plStmt->fetch(PDO::FETCH_ASSOC);

$revenue     = round((float)$calc['revenue'], 2);
$cogs        = round((float)$calc['cogs'],    2);
$opex        = round((float)$calc['opex'],    2);
$grossProfit = round($revenue - $cogs, 2);
$net         = round($grossProfit - $opex, 2);
$type        = $net >= 0 ? 'profit' : 'loss';
$absAmount   = abs($net);

clog("Revenue     : {$revenue}");
clog("COGS        : {$cogs}");
clog("Gross Profit: {$grossProfit}");
clog("OpEx        : {$opex}");
clog("Net ({$type}): {$absAmount}");

// ─── Generate IDs ─────────────────────────────────────────────────────────────
$ids   = generateV2IDs($pdo, 'profit_loss');
$uuid  = $ids['uuid'];
$sysId = $ids['sys_id'];

$note = "Auto-snapshot: {$monthLabel}. Revenue={$revenue}, COGS={$cogs}, Gross={$grossProfit}, OpEx={$opex}";

$metaData = json_encode([
    'created_by_date' => date('d-m-Y H:i'),
    'user'            => 'cron',
    'revenue'         => $revenue,
    'cogs'            => $cogs,
    'gross_profit'    => $grossProfit,
    'opex'            => $opex,
    'net'             => $net,
    'period_start'    => $startDate,
    'period_end'      => $endDate,
]);

// ─── Insert ───────────────────────────────────────────────────────────────────
$insertStmt = $pdo->prepare("
    INSERT INTO profit_loss
        (uuid, sys_id, type, amount, revenue, cogs, gross_profit, opex,
         note, date, period_month, period_year, source, meta_data)
    VALUES
        (:uuid, :sys_id, :type, :amount, :revenue, :cogs, :gp, :opex,
         :note, :date, :month, :year, 'auto', :meta)
");
$insertStmt->execute([
    ':uuid'   => $uuid,
    ':sys_id' => $sysId,
    ':type'   => $type,
    ':amount' => $absAmount,
    ':revenue'=> $revenue,
    ':cogs'   => $cogs,
    ':gp'     => $grossProfit,
    ':opex'   => $opex,
    ':note'   => $note,
    ':date'   => $snapshotDate,
    ':month'  => $targetMonth,
    ':year'   => $targetYear,
    ':meta'   => $metaData,
]);

$result = [
    'status'       => 'success',
    'period'       => "{$targetYear}-" . sprintf('%02d', $targetMonth),
    'type'         => $type,
    'amount'       => $absAmount,
    'revenue'      => $revenue,
    'cogs'         => $cogs,
    'gross_profit' => $grossProfit,
    'opex'         => $opex,
    'sys_id'       => $sysId,
];

clog("DONE: snapshot inserted — sys_id={$sysId}, {$type}={$absAmount}");

if (!CLI_MODE) {
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
}

// ─── Logger ───────────────────────────────────────────────────────────────────
function clog(string $msg): void
{
    $line = '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL;
    if (CLI_MODE) echo $line;
    $logDir = __DIR__ . '/../../logs';
    if (!is_dir($logDir)) @mkdir($logDir, 0755, true);
    @file_put_contents("{$logDir}/pl_snapshot.log", $line, FILE_APPEND);
}