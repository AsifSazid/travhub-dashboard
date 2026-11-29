<?php
/**
 * GET /api/investors/all-deals.php
 * Query params:
 *   investor_sys_id  — filter by investor
 *   status           — active | closed | pending
 *   service_sys_id   — filter by service
 */

require_once '../../server/db_connection.php';

jsonHeaders();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') sendError('Method not allowed', 405);

$investorFilter = trim($_GET['investor_sys_id'] ?? '');
$statusFilter   = trim($_GET['status']          ?? '');
$serviceFilter  = trim($_GET['service_sys_id']  ?? '');

$where  = [];
$params = [];

if ($investorFilter !== '') {
    $where[]                    = 'd.investor_sys_id = :inv';
    $params[':inv']             = $investorFilter;
}
if ($statusFilter !== '') {
    $where[]                    = 'd.status = :status';
    $params[':status']          = $statusFilter;
}
if ($serviceFilter !== '') {
    $where[]                    = 'd.service_sys_id = :svc';
    $params[':svc']             = $serviceFilter;
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$sql = "
    SELECT
        d.sys_id, d.investor_sys_id, d.service_sys_id,
        d.principal_amount, d.custom_rate,
        d.start_date, d.end_date, d.status, d.note,
        d.created_at,
        i.name   AS investor_name,
        i.type   AS investor_type,
        s.name   AS service_name,
        s.return_type,
        s.rate   AS service_rate,
        s.tenure_days,
        COALESCE(r.total_disbursed, 0) AS total_disbursed,
        COALESCE(r.return_count, 0)    AS return_count
    FROM investor_deals d
    JOIN investors i         ON i.sys_id = d.investor_sys_id
    JOIN investment_services s ON s.sys_id = d.service_sys_id
    LEFT JOIN (
        SELECT deal_sys_id,
               SUM(amount)  AS total_disbursed,
               COUNT(*)     AS return_count
        FROM investor_returns
        GROUP BY deal_sys_id
    ) r ON r.deal_sys_id = d.sys_id
    $whereSql
    ORDER BY d.created_at DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$deals = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($deals as &$d) {
    $d['principal_amount']  = (float)$d['principal_amount'];
    $d['custom_rate']       = $d['custom_rate']       !== null ? (float)$d['custom_rate']   : null;
    $d['service_rate']      = (float)$d['service_rate'];
    $d['tenure_days']       = $d['tenure_days']       !== null ? (int)$d['tenure_days']     : null;
    $d['total_disbursed']   = (float)$d['total_disbursed'];
    $d['return_count']      = (int)$d['return_count'];
    // effective rate = custom_rate if set, else service rate
    $d['effective_rate']    = $d['custom_rate'] ?? $d['service_rate'];
}

// KPI summary
$kpis = [
    'total'    => count($deals),
    'active'   => 0,
    'closed'   => 0,
    'pending'  => 0,
    'total_principal' => 0.0,
    'total_disbursed' => 0.0,
];
foreach ($deals as $d) {
    $kpis[$d['status']] = ($kpis[$d['status']] ?? 0) + 1;
    $kpis['total_principal'] += $d['principal_amount'];
    $kpis['total_disbursed'] += $d['total_disbursed'];
}

sendSuccess(['deals' => $deals, 'count' => count($deals), 'kpis' => $kpis]);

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