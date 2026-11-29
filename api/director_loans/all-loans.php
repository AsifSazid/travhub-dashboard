<?php
// GET /api/director_loans/all-loans.php
//
// Returns all loans with lender + borrower names.
// Optional filters:
//   ?director_sys_id=DIR-...   → loans where director is lender OR borrower
//   ?status=active             → filter by status (active / settled / cancelled / all)

require_once '../../server/db_connection.php';
require_once '../../server/director-calculation.php';

jsonHeaders();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') sendError('Method not allowed', 405);

$dirFilter    = trim($_GET['director_sys_id'] ?? '');
$statusFilter = trim($_GET['status'] ?? 'active');

$where  = [];
$params = [];

if ($statusFilter !== 'all') {
    $allowed = ['active', 'settled', 'cancelled'];
    if (!in_array($statusFilter, $allowed)) sendError('Invalid status filter');
    $where[]  = 'dl.status = ?';
    $params[] = $statusFilter;
}

if (!empty($dirFilter)) {
    $where[]  = '(dl.lender_sys_id = ? OR dl.borrower_sys_id = ?)';
    $params[] = $dirFilter;
    $params[] = $dirFilter;
}

$whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$sql = "
    SELECT
        dl.sys_id,
        dl.lender_sys_id,
        dl.borrower_sys_id,
        dl.loan_amount,
        dl.paid_amount,
        ROUND(dl.loan_amount - dl.paid_amount, 2)   AS remaining_amount,
        dl.repayment_method,
        dl.repayment_pct,
        dl.status,
        dl.start_date,
        dl.settled_date,
        dl.note,

        ld.name   AS lender_name,
        bd.name   AS borrower_name
    FROM director_loans dl
    JOIN directors ld ON ld.sys_id = dl.lender_sys_id   COLLATE utf8mb4_unicode_ci
    JOIN directors bd ON bd.sys_id = dl.borrower_sys_id COLLATE utf8mb4_unicode_ci
    {$whereClause}
    ORDER BY dl.start_date DESC, dl.id DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$loans = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($loans as &$l) {
    $l['loan_amount']      = (float)$l['loan_amount'];
    $l['paid_amount']      = (float)$l['paid_amount'];
    $l['remaining_amount'] = (float)$l['remaining_amount'];
    $l['repayment_pct']    = (float)$l['repayment_pct'];
}
unset($l);

sendSuccess([
    'count' => count($loans),
    'loans' => $loans,
]);
