<?php
/**
 * FILE PATH: api/travelers/info-conflicts.php
 *
 * GET /api/travelers/info-conflicts.php?traveler_id=...
 *
 * Returns pending (unresolved) field conflicts for a traveler — powers the
 * badge + "resolve" compare-UI in st-informations.php, and the synchronous
 * conflict modal in smart-upload.php right after a blocked commit.
 */

require_once '../../server/api_bootstrap.php';
requireApiLogin();
require_once '../../server/db_connection.php';
require_once '../../server/info_merge.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

$travelerId = trim($_GET['traveler_id'] ?? '');

if (!$travelerId) {
    echo json_encode(['success' => false, 'message' => 'traveler_id required']);
    exit;
}

try {
    $conflicts = getPendingConflicts($pdo, $travelerId);
    echo json_encode([
        'success'   => true,
        'count'     => count($conflicts),
        'conflicts' => $conflicts,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('info-conflicts error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
