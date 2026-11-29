<?php
// GET /api/director_transactions/reinvest-history.php
// Query reinvestment history.
// Optional filters:
//   ?director_sys_id=THR-DI-26-00K001
//   ?source=dividend|manual|all        (default: all)
//   ?from=2026-01-01
//   ?to=2026-12-31

require_once '../../server/db_connection.php';
require_once '../../server/director-calculation.php';

jsonHeaders();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') sendError('Method not allowed', 405);

$db = $pdo;

$director_sys_id = trim($_GET['director_sys_id'] ?? '');
$source          = trim($_GET['source'] ?? 'all');
$from            = trim($_GET['from'] ?? '');
$to              = trim($_GET['to'] ?? '');

$where  = ["dt.type = 'reinvest'"];
$params = [];

if ($director_sys_id) {
    $where[]  = 'dt.director_sys_id = ?';
    $params[] = $director_sys_id;
}
if ($from) {
    // director_transactions has no date column — use meta_data created_at or join on id sequence
    // Use created_at from meta_data is fragile; safer: no date filter at this level
    // (If your table has a `created_at` column, uncomment below)
    // $where[]  = 'DATE(dt.created_at) >= ?';
    // $params[] = $from;
}
if ($to) {
    // $where[]  = 'DATE(dt.created_at) <= ?';
    // $params[] = $to;
}

$whereSql = 'WHERE ' . implode(' AND ', $where);

// source filter: check note field for "[ref: ..." → dividend, else manual
// Since we store type='reinvest' for all, filter via note heuristic if needed
$sourceFilter = '';
if ($source === 'dividend') {
    $sourceFilter = "AND dt.note LIKE '%[ref:%'";
} elseif ($source === 'manual') {
    $sourceFilter = "AND dt.note NOT LIKE '%[ref:%'";
}

$stmt = $db->prepare("
    SELECT
        dt.sys_id           AS transaction_sys_id,
        dt.director_sys_id,
        d.name              AS director_name,
        dt.amount,
        dt.note,
        db.total_investment AS current_total_investment,
        db.total_percentage AS current_ownership_percent
    FROM director_transactions dt
    JOIN directors d
        ON d.sys_id = dt.director_sys_id COLLATE utf8mb4_unicode_ci
    JOIN director_balances db
        ON db.director_sys_id = dt.director_sys_id COLLATE utf8mb4_unicode_ci
    {$whereSql}
    {$sourceFilter}
    ORDER BY dt.id DESC
");
$stmt->execute($params);
$rows = $stmt->fetchAll();

$totalReinvested = array_sum(array_column($rows, 'amount'));

sendSuccess([
    'reinvestments'   => $rows,
    'count'           => count($rows),
    'total_amount'    => round($totalReinvested, 2),
]);
