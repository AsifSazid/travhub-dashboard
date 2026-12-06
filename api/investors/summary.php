<?php
/**
 * GET /api/investors/summary.php
 * Returns KPI summary for the Investor's Dashboard:
 *   total_investment  — sum of all active investors' investment amount
 *   total_ownership   — sum of ownership percentages
 *   total_directors   — count of active investors
 *   base_unit         — from app_config (base unit value)
 *   base_unit_pct     — base unit ownership percentage
 */

require_once '../../server/db_connection.php';

jsonHeaders();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') sendError('Method not allowed', 405);

// Count & ownership from investors table (no investment_amount column — computed from transactions)
$stmt = $pdo->query("
    SELECT
        COUNT(*)                     AS total_directors,
        COALESCE(SUM(percentage), 0) AS total_ownership
    FROM investors
    WHERE status = 'active'
");
$row = $stmt->fetch(PDO::FETCH_ASSOC);

// Total investment = net capital from investor_transactions (invest − withdraw)
$totalInvestment = 0.0;
try {
    $txStmt = $pdo->query("
        SELECT COALESCE(SUM(
            CASE WHEN type = 'invest'   THEN amount
                 WHEN type = 'withdraw' THEN -amount
                 ELSE 0 END
        ), 0) AS net_investment
        FROM investor_transactions
    ");
    $txRow = $txStmt->fetch(PDO::FETCH_ASSOC);
    if ($txRow) $totalInvestment = (float)$txRow['net_investment'];
} catch (Throwable $e) {
    // investor_transactions may not exist yet — default 0
}

// Base unit from app_config
$baseUnit    = 0;
$baseUnitPct = 0;
try {
    $cfg = $pdo->query("SELECT config_value FROM app_config WHERE config_key = 'base_unit' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    if ($cfg) {
        $baseUnit    = (float)$cfg['config_value'];
        $baseUnitPct = $totalInvestment > 0 ? round(($baseUnit / $totalInvestment) * 100, 2) : 0;
    }
} catch (Throwable $e) {
    // app_config not set up yet — ignore
}

sendSuccess([
    'total_investment' => $totalInvestment,
    'total_ownership'  => (float)$row['total_ownership'],
    'total_directors'  => (int)$row['total_directors'],
    'base_unit'        => $baseUnit,
    'base_unit_pct'    => $baseUnitPct,
]);

// ── Helpers ───────────────────────────────────────────────────────────────────
function jsonHeaders(): void {
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }
}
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