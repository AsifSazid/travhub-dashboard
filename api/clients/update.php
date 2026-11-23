<?php
require '../../server/db_connection.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

$data = json_decode(file_get_contents('php://input'), true);

if (!$data || empty($data['sys_id'])) {
    echo json_encode(['success' => false, 'message' => 'sys_id is required']);
    exit;
}

if (empty($data['full_name'])) {
    echo json_encode(['success' => false, 'message' => 'Full name is required']);
    exit;
}

try {
    $stmt = $pdo->prepare("
        UPDATE clients SET
            type                 = ?,
            name                 = ?,
            phone                = ?,
            email                = ?,
            address              = ?,
            rep_name             = ?,
            rep_phone            = ?,
            internal_control_info = ?
        WHERE sys_id = ?
    ");
    
    $internalControlInfo = json_encode([
        'reference' => $data['reference'] ?? []
    ]);
    
    $stmt->execute([
        $data['type']       ?? 'general',
        strtoupper($data['full_name']),
        json_encode($data['phone']),
        json_encode($data['email']),
        json_encode($data['address']),
        $data['rep_name']   ?? '',
        $data['rep_phone']  ?? '',
        $internalControlInfo,
        $data['sys_id']
    ]);

    echo json_encode(['success' => true, 'message' => 'Client updated successfully']);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}