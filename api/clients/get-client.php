<?php

require '../../server/db_connection.php';

header('Content-Type: application/json'); // Tell the client this is JSON

$cid = $_GET['cid'];

try {
    $stmt = $pdo->prepare("
        SELECT * FROM clients
        WHERE sys_id =?
        ORDER BY id ASC
    ");
    $stmt->execute([$cid]);
    $client = $stmt->fetch(PDO::FETCH_ASSOC);

    echo json_encode(['client' => $client, 'success' => true]); // Send JSON to the client
} catch (Exception $e) {
    // Return error as JSON too
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
    exit;
}
