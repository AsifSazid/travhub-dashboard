<?php

session_start();
require '../../server/db_connection.php';
require_once '../../server/permissions.php';

header('Content-Type: application/json'); // Tell the client this is JSON

// Same rule as get-all.php — this lists every director, so it's the full
// dashboard view and needs director_dashboard_view (or super-admin).
if (!canViewFullDirectorsDashboard($pdo)) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'You do not have permission to view the full Directors Dashboard. Contact a super-admin if you need this.'
    ]);
    exit;
}

try {
    $stmt = $pdo->prepare("
        SELECT * FROM directors
        ORDER BY id ASC
    ");
    $stmt->execute();
    $directors = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['directors' => $directors, 'success' => true]); // Send JSON to the client
} catch (Exception $e) {
    // Return error as JSON too
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
    exit;
}
