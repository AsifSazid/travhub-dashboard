<?php

session_start();
require '../../server/db_connection.php';
require_once '../../server/permissions.php';

header('Content-Type: application/json'); // Tell the client this is JSON

$directorId = $_GET['director_id'] ?? '';

// A director may always view their own profile. Viewing someone else's
// single profile requires the same full-dashboard grant as the list
// endpoints (otherwise a director could page through DIR-xxx ids one at
// a time and rebuild the full dashboard view this gate is meant to stop).
$ownId = $_SESSION['user_id'] ?? '';
if ($directorId !== $ownId && !canViewFullDirectorsDashboard($pdo)) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'You can only view your own director profile. Contact a super-admin if you need to see others.'
    ]);
    exit;
}

try {
    $stmt = $pdo->prepare("
        SELECT * FROM directors
        WHERE sys_id =?
        ORDER BY id ASC
    ");
    $stmt->execute([$directorId]);
    $director = $stmt->fetch(PDO::FETCH_ASSOC);
    echo json_encode(['director' => $director,  'success' => true]); // Send JSON to the client
} catch (Exception $e) {
    // Return error as JSON too
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
    exit;
}
