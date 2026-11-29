<?php
/**
 * POST /api/investors/calculate-returns.php
 * Preview the return amount for a deal over a given period (dry-run, no DB write).
 * body: { deal_sys_id, period_start, period_end }
 * Returns: { amount, days, rate, return_type, principal_amount }
 */

require_once '../../server/db_connection.php';

jsonHeaders();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') sendError('Method not allowed', 405);

$input = json_decode(file_get_contents('php://input'), true);
if (!$input) sendError('Invalid JSON');

$dealId      = trim($input['deal_sys_id']   ?? '');
$periodStart = trim($input['period_start']  ?? '');
$periodEnd   = trim($input['period_end']    ?? '');

if (empty($dealId))      sendError('deal_sys_id is required');
if (empty($periodStart)) sendError('period_start is required');
if (empty($periodEnd))   sendError('period_end is required');

// Fetch deal + service info
$stmt = $pdo->prepare("
    SELECT d.sys_id, d.principal_amount, d.custom_rate, d.start_date, d.end_date,
           s.return_type, s.rate AS service_rate, s.tenure_days
    FROM investor_deals d
    JOIN investment_services s ON s.sys_id = d.service_sys_id
    WHERE d.sys_id = :id
    LIMIT 1
");
$stmt->execute([':id' => $dealId]);
$deal = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$deal) sendError('Deal not found');

$principal   = (float)$deal['principal_amount'];
$effectiveRate = $deal['custom_rate'] !== null ? (float)$deal['custom_rate'] : (float)$deal['service_rate'];
$returnType  = $deal['return_type'];

// Calculate days in period
$start = new DateTime($periodStart);
$end   = new DateTime($periodEnd);
if ($end < $start) sendError('period_end must be >= period_start');
$days = (int)$start->diff($end)->days + 1; // inclusive

// Calculate amount based on return_type
switch ($returnType) {
    case 'fixed':
        // Fixed amount per period (rate is the flat amount, not a percentage)
        $amount = $effectiveRate;
        break;

    case 'percentage_monthly':
        // Monthly rate → daily rate → × days
        $dailyRate = $effectiveRate / 100 / 30;
        $amount    = $principal * $dailyRate * $days;
        break;

    case 'percentage_yearly':
    default:
        // Yearly rate → daily rate → × days
        $dailyRate = $effectiveRate / 100 / 365;
        $amount    = $principal * $dailyRate * $days;
        break;
}

$amount = round($amount, 2);

sendSuccess([
    'deal_sys_id'      => $dealId,
    'period_start'     => $periodStart,
    'period_end'       => $periodEnd,
    'days'             => $days,
    'principal_amount' => $principal,
    'effective_rate'   => $effectiveRate,
    'return_type'      => $returnType,
    'calculated_amount'=> $amount,
]);

// ── Helpers ───────────────────────────────────────────────────────────────────
function jsonHeaders(): void {
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: POST, OPTIONS');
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