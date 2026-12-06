<?php
/**
 * GET /api/investors/get-all.php
 * Returns all investors in the standard {status:'success', data:[...]} format
 * expected by the api() JS helper.
 *
 * Also computes per-investor total_investment (net from investor_transactions)
 * and ownership_percent (alias of percentage) so the dashboard JS can use them.
 */

require_once '../../server/db_connection.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }

try {
    // Fetch all investors
    $stmt = $pdo->query("SELECT * FROM investors ORDER BY id ASC");
    $investors = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Net investment per investor from investor_transactions (graceful if table missing)
    $txMap = [];
    try {
        $txStmt = $pdo->query("
            SELECT investor_id,
                   SUM(CASE WHEN type='invest'   THEN amount
                            WHEN type='withdraw' THEN -amount
                            ELSE 0 END) AS net
            FROM investor_transactions
            GROUP BY investor_id
        ");
        foreach ($txStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $txMap[$r['investor_id']] = (float)$r['net'];
        }
    } catch (Throwable $e) {
        // investor_transactions not set up yet — all zeros
    }

    foreach ($investors as &$inv) {
        $inv['percentage']        = (float)($inv['percentage'] ?? 0);
        $inv['ownership_percent'] = $inv['percentage'];  // alias for JS
        $inv['total_investment']  = $txMap[$inv['sys_id']] ?? ($txMap[$inv['id']] ?? 0.0);
    }
    unset($inv);

    echo json_encode(['status' => 'success', 'data' => $investors], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}