<?php
// POST /api/dividends/calculate.php
session_start();

require_once '../../server/db_connection.php';
require_once '../../server/director-calculation.php';

jsonHeaders();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    sendError('Invalid JSON body');
}

// ── Three-tier P&L inputs ────────────────────────────────────
// Caller may pass the full 3-tier breakdown OR just total_profit (legacy).
$revenue         = (float)($input['revenue']          ?? 0);
$cogs            = (float)($input['cogs']             ?? 0);
$opex            = (float)($input['opex']             ?? 0);
$totalProfit     = (float)($input['total_profit']     ?? 0); // legacy/shortcut

// Tier 1: Revenue − COGS = Gross Profit
$grossProfit     = ($revenue > 0) ? round($revenue - $cogs, 2)     : $totalProfit;
// Tier 2: Gross Profit − OpEx = Operating Profit
$operatingProfit = ($revenue > 0) ? round($grossProfit - $opex, 2) : $grossProfit;

if ($operatingProfit <= 0 && $totalProfit <= 0) {
    sendError('operating_profit (or total_profit) must be greater than 0');
}
if ($operatingProfit <= 0) $operatingProfit = $totalProfit;

$db = $pdo;

// ── Investor returns (Tier 3 deduction) ─────────────────────
$investorDeals = $db->query("
    SELECT
        id.sys_id           AS deal_sys_id,
        id.investor_sys_id,
        inv.name            AS investor_name,
        svc.return_type,
        svc.name            AS service_name,
        COALESCE(id.override_rate,  svc.return_rate) AS effective_rate,
        COALESCE(id.override_cycle, svc.cycle)        AS effective_cycle,
        id.principal_amount
    FROM investor_deals id
    JOIN investors inv
        ON inv.sys_id = id.investor_sys_id COLLATE utf8mb4_unicode_ci
    JOIN investment_services svc
        ON svc.sys_id = id.service_sys_id COLLATE utf8mb4_unicode_ci
    WHERE id.status = 'active'
    ORDER BY inv.name ASC
")->fetchAll();

$totalInvestorReturns = 0;
$investorBreakdown    = [];

foreach ($investorDeals as $deal) {
    $rate      = (float)$deal['effective_rate'];
    $cycle     = $deal['effective_cycle'];
    $principal = (float)$deal['principal_amount'];

    if ($deal['return_type'] === 'fixed_percent') {
        $cycleFactor = match($cycle) {
            'monthly'     => 1/12,
            'quarterly'   => 1/4,
            'half_yearly' => 1/2,
            default       => 1,
        };
        $returnAmt = round($principal * ($rate / 100) * $cycleFactor, 2);
    } else {
        $returnAmt = round($operatingProfit * ($rate / 100), 2);
    }

    $totalInvestorReturns += $returnAmt;
    $investorBreakdown[] = [
        'deal_sys_id'      => $deal['deal_sys_id'],
        'investor_sys_id'  => $deal['investor_sys_id'],
        'investor_name'    => $deal['investor_name'],
        'service_name'     => $deal['service_name'],
        'return_amount'    => $returnAmt,
    ];
}

// Tier 3: Operating Profit − Investor Returns = Directors' Net P&L
$directorsNetPL = max(0, round($operatingProfit - $totalInvestorReturns, 2));

// ── Director dividend breakdown ──────────────────────────────
$directors = $db->query("
    SELECT
        d.sys_id,
        d.name,
        b.total_investment,
        b.total_percentage
    FROM directors d
    JOIN director_balances b ON d.sys_id = b.director_sys_id COLLATE utf8mb4_unicode_ci
    WHERE d.status = 'active'
    ORDER BY d.name ASC
")->fetchAll();

$directorBreakdown       = [];
$totalCalculatedDividend = 0;

foreach ($directors as $dir) {
    $inv = (float)$dir['total_investment'];
    $own = (float)$dir['total_percentage'];
    $div = round(($own / 100) * $directorsNetPL, 2);
    $totalCalculatedDividend += $div;

    $directorBreakdown[] = [
        'director_sys_id'   => $dir['sys_id'],
        'director_name'     => $dir['name'],
        'investment'        => $inv,
        'ownership_percent' => $own,
        'dividend_amount'   => $div,
    ];
}

sendSuccess([
    // Three-tier P&L summary
    'pl_summary' => [
        'revenue'                => $revenue ?: null,
        'cogs'                   => $cogs    ?: null,
        'gross_profit'           => $grossProfit,
        'opex'                   => $opex    ?: null,
        'operating_profit'       => $operatingProfit,
        'total_investor_returns' => round($totalInvestorReturns, 2),
        'directors_net_pl'       => $directorsNetPL,
        'formula'                => 'Operating Profit − Investor Returns = Directors\' Net P&L',
    ],
    'investor_breakdown'        => $investorBreakdown,
    'total_calculated_dividend' => round($totalCalculatedDividend, 2),
    'director_breakdown'        => $directorBreakdown,
    // Legacy keys — backward compat
    'total_profit'              => $operatingProfit,
    'breakdown'                 => $directorBreakdown,
]);