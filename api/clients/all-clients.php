<?php

session_set_cookie_params([
    'httponly' => true,   // JS দিয়ে কুকি পড়া বন্ধ করবে
    'secure' => true,     // শুধু HTTPS এ কাজ করবে
    'samesite' => 'Strict' // অন্য সাইট থেকে রিকোয়েস্ট (CSRF) আটকাবে
]);
session_start();
header('Content-Type: application/json'); // Tell the client this is JSON
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

if (!isset($_SESSION['user_email'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit;
}

require '../../server/db_connection.php';

try {
    $stmt = $pdo->prepare("
        SELECT * FROM clients
        ORDER BY id ASC
    ");
    $stmt->execute();
    $clients = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['clients' => $clients, 'success' => true]); // Send JSON to the client
} catch (Exception $e) {
    // Return error as JSON too
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
    exit;
}
