<?php
/**
 * GET /api/investor_transactions/get.php?investor_id={sys_id}
 * Returns all transactions for a specific investor.
 * Response: { status:'success', data: [ ...transactions ] }
 */

require_once '../../server/db_connection.php';
require_once '../../server/director-calculation.php';

jsonHeaders();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$investor_id = trim($_GET['investor_id'] ?? '');

if (empty($investor_id)) {
    sendError('investor_id is required');
}

try {
    $check = $pdo->prepare("SELECT sys_id, name FROM investors WHERE sys_id = ? LIMIT 1");
    $check->execute([$investor_id]);
    $investor = $check->fetch(PDO::FETCH_ASSOC);

    if (!$investor) {
        sendError('Investor not found', 404);
    }
} catch (Exception $e) {
    sendError('DB error: ' . $e->getMessage(), 500);
}

// investor_transactions table may not exist yet — return empty gracefully
try {
    $stmt = $pdo->prepare("
        SELECT id, uuid, sys_id, investor_id, type, amount, note, created_at, meta_data
        FROM investor_transactions
        WHERE investor_id = ?
        ORDER BY created_at DESC, id DESC
    ");
    $stmt->execute([$investor_id]);
    $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($transactions as &$tx) {
        $tx['amount'] = (float)$tx['amount'];
    }
    unset($tx);

    sendSuccess($transactions);

} catch (Exception $e) {
    // Table doesn't exist yet — return empty array, not an error
    sendSuccess([]);
}