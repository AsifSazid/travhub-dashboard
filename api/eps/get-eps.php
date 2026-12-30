<?php

session_start();
require '../../server/db_connection.php';
require_once '../../server/hrm_permissions.php';
requireHrm($pdo, 'eps_view');

header('Content-Type: application/json'); // Tell the client this is JSON

$epsId = $_GET['eps_id'] ?? '';

if ($epsId === '') {
    echo json_encode(['success' => false, 'message' => 'eps_id is required']);
    exit;
}

try {
    $stmt = $pdo->prepare("
        SELECT * FROM eps_structures
        WHERE sys_id =?
        ORDER BY id ASC
    ");
    $stmt->execute([$epsId]);
    $eps = $stmt->fetch(PDO::FETCH_ASSOC);

    echo json_encode(['epsDetails' => $eps, 'success' => true]); // Send JSON to the client
} catch (Exception $e) {
    // Return error as JSON too
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
    exit;
}