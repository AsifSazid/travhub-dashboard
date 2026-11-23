<?php
require '../../server/db_connection.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

$data = json_decode(file_get_contents('php://input'), true);
if (!$data || empty($data['sys_id'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid data']);
    exit;
}

try {
    $stmt = $pdo->prepare("
        UPDATE vendors SET
            name                  = ?,
            phone                 = ?,
            email                 = ?,
            address               = ?,
            internal_control_info = ?
        WHERE sys_id = ?
    ");

    $stmt->execute([
        strtoupper($data['full_name'] ?? ''),
        json_encode($data['phone']   ?? []),
        json_encode($data['email']   ?? []),
        json_encode($data['address'] ?? []),
        json_encode(['reference' => $data['reference'] ?? []]),
        $data['sys_id']
    ]);

    echo json_encode(['success' => true, 'message' => 'Vendor updated successfully']);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}