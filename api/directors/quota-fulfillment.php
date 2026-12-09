<?php
// PATH: /api/directors/quota-fulfillment.php
//
// GET ?director_id=DIR-xxx
//   -> For a single director: current quota, their total_investment
//      (from director_balances, kept in sync by invest.php/withdraw.php),
//      and how much (if any) they still owe to catch up to the current
//      quota. Call this from the director's own profile/dashboard.
//
// GET (no director_id)
//   -> Super-admin only. Same breakdown for every active director, so
//      the admin can see at a glance who has/hasn't caught up after a
//      quota raise.

session_start();

require_once '../../server/db_connection.php';
require_once '../../server/permissions.php';
require_once '../../server/director-calculation.php';

jsonHeaders();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') sendError('Method not allowed', 405);

$db    = $pdo;
$quota = getDirectorQuota();

try {
    $directorId = trim($_GET['director_id'] ?? '');

    if ($directorId) {
        $stmt = $db->prepare("
            SELECT d.sys_id, d.name, b.total_investment, b.total_percentage
            FROM directors d
            JOIN director_balances b ON b.director_sys_id = d.sys_id COLLATE utf8mb4_unicode_ci
            WHERE d.sys_id = ? AND d.status = 'active'
            LIMIT 1
        ");
        $stmt->execute([$directorId]);
        $dir = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$dir) sendError('Active director not found', 404);

        $invested = (float)$dir['total_investment'];
        $due      = ($quota > 0) ? max(0, round($quota - $invested, 2)) : 0;

        sendSuccess([
            'director_sys_id'   => $dir['sys_id'],
            'director_name'     => $dir['name'],
            'current_quota'     => $quota,
            'total_investment'  => $invested,
            'amount_due'        => $due,
            'is_fulfilled'      => $due <= 0,
            'ownership_percent' => (float)$dir['total_percentage'],
        ]);
        exit;
    }

    // No director_id => admin-wide view.
    if ((string)($_SESSION['role'] ?? '') !== '0') {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Only a super-admin can view the full fulfillment list.']);
        exit;
    }

    $rows = $db->query("
        SELECT d.sys_id, d.name, b.total_investment, b.total_percentage
        FROM directors d
        JOIN director_balances b ON b.director_sys_id = d.sys_id COLLATE utf8mb4_unicode_ci
        WHERE d.status = 'active'
        ORDER BY d.name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    $breakdown = [];
    foreach ($rows as $dir) {
        $invested = (float)$dir['total_investment'];
        $due      = ($quota > 0) ? max(0, round($quota - $invested, 2)) : 0;
        $breakdown[] = [
            'director_sys_id'   => $dir['sys_id'],
            'director_name'     => $dir['name'],
            'total_investment'  => $invested,
            'amount_due'        => $due,
            'is_fulfilled'      => $due <= 0,
            'ownership_percent' => (float)$dir['total_percentage'],
        ];
    }

    sendSuccess([
        'current_quota' => $quota,
        'directors'     => $breakdown,
    ]);

} catch (Exception $e) {
    sendError('Request failed: ' . $e->getMessage(), 500);
}
