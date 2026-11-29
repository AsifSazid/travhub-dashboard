<?php
// POST /api/directors/recalculate-ownership.php
//
// Admin-only one-shot endpoint.
// Recalculates ownership % for ALL active directors
// using the headcount formula: 100 / count(active_directors).
//
// Run this ONCE after deploying Phase 1 to fix historical data.
// Also safe to run any time (idempotent).

require_once '../../server/db_connection.php';
require_once '../../server/director-calculation.php';

jsonHeaders();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

try {
    // Count active directors before update
    $before = $pdo->query("
        SELECT COUNT(*) FROM directors WHERE status = 'active'
    ")->fetchColumn();

    // Recalculate and update all active director_balances
    resyncAllOwnership();

    $newPct = calcOwnership();

    // Fetch updated records for confirmation
    $rows = $pdo->query("
        SELECT d.sys_id, d.name, b.total_investment, b.total_percentage
        FROM directors d
        JOIN director_balances b ON b.director_sys_id = d.sys_id COLLATE utf8mb4_unicode_ci
        WHERE d.status = 'active'
        ORDER BY d.name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as &$r) {
        $r['total_investment'] = (float)$r['total_investment'];
        $r['total_percentage'] = (float)$r['total_percentage'];
    }
    unset($r);

    sendSuccess([
        'active_directors'       => (int)$before,
        'new_ownership_per_dir'  => $newPct,
        'message'                => "All {$before} active directors updated to {$newPct}% each",
        'directors'              => $rows,
    ]);

} catch (Exception $e) {
    sendError('Recalculation failed: ' . $e->getMessage(), 500);
}
