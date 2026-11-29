<?php
/**
 * path: api/cron/monthly_pl_snapshot.php
 * Monthly P&L Dual Snapshot Cron
 *
 * Runs on the 4th of each month at 2:00 AM.
 * Creates TWO snapshots per month from financial_entries:
 *
 *   user_type = 'investor'
 *     net = revenue − cogs − opex
 *     (used for investor dividend calculations)
 *
 *   user_type = 'director'
 *     net = revenue − cogs − opex − investor_dividends_paid
 *     (used for director dividend calculations)
 *
 * Crontab entry (add via: crontab -e):
 *   0 2 4 * * php /var/www/html/travhub-dashboard-dev/api/cron/monthly_pl_snapshot.php >> /var/log/travhub_pl_cron.log 2>&1
 *
 * Manual trigger for a specific month:
 *   php monthly_pl_snapshot.php --month=10 --year=2026
 *
 * HTTP trigger (localhost only):
 *   GET /api/cron/monthly_pl_snapshot.php?month=10&year=2026&token=trhb_cron_2026
 */

define('CLI_MODE', php_sapi_name() === 'cli');

if (!CLI_MODE) {
    header('Content-Type: application/json; charset=utf-8');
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
    $opts          = getopt('', ['month:', 'year:']);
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
    $lastMonth   = new DateTime('first day of last month');
    $targetMonth = (int)$lastMonth->format('n');
    $targetYear  = (int)$lastMonth->format('Y');
}

$startDate    = sprintf('%04d-%02d-01', $targetYear, $targetMonth);
$endDate      = date('Y-m-t', strtotime($startDate));
$snapshotDate = $endDate;
$monthLabel   = date('F Y', strtotime($startDate));

clog("=== Monthly P&L Dual Snapshot: {$targetYear}-" . sprintf('%02d', $targetMonth) . " ===");
clog("Period: {$startDate} to {$endDate}");

// ─── Duplicate guard — check which user_types already exist ──────────────────
$checkStmt = $pdo->prepare("
    SELECT user_type FROM profit_loss
    WHERE period_month = ? AND period_year = ? AND source = 'auto'
");
$checkStmt->execute([$targetMonth, $targetYear]);
$existingTypes = $checkStmt->fetchAll(PDO::FETCH_COLUMN);

$typesToInsert = array_values(array_diff(['investor', 'director'], $existingTypes));

if (empty($typesToInsert)) {
    $msg = "SKIP: Both snapshots for {$monthLabel} already exist.";
    clog($msg);
    if (!CLI_MODE) echo json_encode(['status' => 'skipped', 'message' => $msg]);
    exit(0);
}

clog("Will insert: " . implode(', ', $typesToInsert));

// ─── Calculate base P&L from financial_entries ───────────────────────────────
/*
 * Account head convention:
 *   Revenue : account_head = 'sales'                        (credit side)
 *   COGS    : account_head = 'purchase'                     (debit side)
 *   OpEx    : account_head IN ('expense','payroll_expense') (debit side)
 *
 * investor net = Revenue − COGS − OpEx
 * director net = Revenue − COGS − OpEx − investor_dividends_paid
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
$netBase     = round($grossProfit - $opex, 2);  // investor view

clog("Revenue     : {$revenue}");
clog("COGS        : {$cogs}");
clog("Gross Profit: {$grossProfit}");
clog("OpEx        : {$opex}");
clog("Net (base)  : {$netBase}");

// ─── Investor dividends paid this month (director snapshot only) ──────────────
// Queries investor_transactions where type = 'dividend' for the period.
// If investor_transactions table doesn't exist yet, $investorDividendsPaid = 0.
$investorDividendsPaid = 0.0;

try {
    $invDivStmt = $pdo->prepare("
        SELECT COALESCE(SUM(amount), 0) AS total
        FROM investor_transactions
        WHERE type = 'dividend'
          AND DATE(created_at) >= :start
          AND DATE(created_at) <= :end
    ");
    $invDivStmt->execute([':start' => $startDate, ':end' => $endDate]);
    $invDivRow             = $invDivStmt->fetch(PDO::FETCH_ASSOC);
    $investorDividendsPaid = round((float)($invDivRow['total'] ?? 0), 2);
} catch (\PDOException $e) {
    clog("WARN: Could not query investor_transactions — defaulting to 0. ({$e->getMessage()})");
}

$netDirector = round($netBase - $investorDividendsPaid, 2);

clog("Investor Dividends Paid: {$investorDividendsPaid}");
clog("Net (director)         : {$netDirector}");

// ─── Insert snapshots ─────────────────────────────────────────────────────────
$results = [];

foreach ($typesToInsert as $userType) {
    $net       = ($userType === 'director') ? $netDirector : $netBase;
    $type      = $net >= 0 ? 'profit' : 'loss';
    $absAmount = abs($net);

    $ids   = generateV2IDs($pdo, 'profit_loss');
    $uuid  = $ids['uuid'];
    $sysId = $ids['sys_id'];

    $extraNote = ($userType === 'director' && $investorDividendsPaid > 0)
        ? ", InvestorDiv={$investorDividendsPaid}"
        : '';

    $note = "Auto-snapshot [{$userType}]: {$monthLabel}."
          . " Revenue={$revenue}, COGS={$cogs}, Gross={$grossProfit}, OpEx={$opex}{$extraNote}";

    $metaData = json_encode([
        'created_by_date'         => date('d-m-Y H:i'),
        'user'                    => 'cron',
        'user_type'               => $userType,
        'revenue'                 => $revenue,
        'cogs'                    => $cogs,
        'gross_profit'            => $grossProfit,
        'opex'                    => $opex,
        'investor_dividends_paid' => $userType === 'director' ? $investorDividendsPaid : null,
        'net'                     => $net,
        'period_start'            => $startDate,
        'period_end'              => $endDate,
    ]);

    $insertStmt = $pdo->prepare("
        INSERT INTO profit_loss
            (uuid, sys_id, type, amount, revenue, cogs, gross_profit, opex,
             note, date, period_month, period_year, source, user_type, meta_data)
        VALUES
            (:uuid, :sys_id, :type, :amount, :revenue, :cogs, :gp, :opex,
             :note, :date, :month, :year, 'auto', :user_type, :meta)
    ");
    $insertStmt->execute([
        ':uuid'      => $uuid,
        ':sys_id'    => $sysId,
        ':type'      => $type,
        ':amount'    => $absAmount,
        ':revenue'   => $revenue,
        ':cogs'      => $cogs,
        ':gp'        => $grossProfit,
        ':opex'      => $opex,
        ':note'      => $note,
        ':date'      => $snapshotDate,
        ':month'     => $targetMonth,
        ':year'      => $targetYear,
        ':user_type' => $userType,
        ':meta'      => $metaData,
    ]);

    clog("DONE [{$userType}]: sys_id={$sysId}, {$type}={$absAmount}");

    $results[] = [
        'user_type'    => $userType,
        'sys_id'       => $sysId,
        'type'         => $type,
        'amount'       => $absAmount,
        'revenue'      => $revenue,
        'cogs'         => $cogs,
        'gross_profit' => $grossProfit,
        'opex'         => $opex,
        'net'          => $net,
    ];
}

$output = [
    'status'    => 'success',
    'period'    => "{$targetYear}-" . sprintf('%02d', $targetMonth),
    'snapshots' => $results,
];

if (!CLI_MODE) {
    echo json_encode($output, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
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