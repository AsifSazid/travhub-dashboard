<?php
session_start();
require '../../server/db_connection.php';
require '../../server/uuid_with_system_id_generator.php';
require '../../server/generate_meta_data.php';
require '../../server/make-dir.php';
require '../../server/make-smb-dir.php';


header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

error_reporting(E_ALL);
ini_set('display_errors', 1);

// Get POST data
$data = json_decode(file_get_contents('php://input'), true);

if (!$data) {
    echo json_encode(['success' => false, 'message' => 'No data received']);
    exit;
}

// Validate required fields
if (empty($data['full_name'])) {
    echo json_encode(['success' => false, 'message' => 'Full name is required']);
    exit;
}

if (empty($data['phone'])) {
    echo json_encode(['success' => false, 'message' => 'At least one phone number is required']);
    exit;
}

try {
    // Generate UUID
    $uuid = generateIDs('clients');
    
    // full_name uppercase
    $fullName = strtoupper($data['full_name']);
    
    // internal_control_info
    $internalControlInfo = json_encode([
        'reference' => $data['reference'] ?? []
    ]);
    
    $metaDataJson = buildMetaData(
        null,
        $_SESSION['user_name'] ?? 'system'
    );
    
    // make directory
    // Clean folder name parts
    $cleanSysId = preg_replace('/\s+/u', '', $uuid['sys_id']);
    $cleanFullName = preg_replace('/\s+/u', '', $data['full_name']);
    
    // Make folder name
    $clientFolderName = $cleanSysId . '_' . $cleanFullName;
    
    $SERVER_CUS_PATH = trim(file_get_contents('../../server-name.txt')); // Server Naming 
    $server_client_path = makeDir('clients', $clientFolderName);
    $cloud_client_path = makeSMBDir("{$SERVER_CUS_PATH}_clients", $clientFolderName);
    
    // Prepare SQL
    $stmt = $pdo->prepare("
        INSERT INTO clients (
            uuid,
            sys_id, 
            type, 
            name, 
            phone, 
            email, 
            address, 
            rep_name,
            rep_phone,
            status, 
            internal_control_info,
            meta_data
        ) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    // Execute
    $stmt->execute([
        $uuid['uuid'],
        $uuid['sys_id'],
        $data['type'] ?? 'individual',
        $fullName,
        json_encode($data['phone']),
        json_encode($data['email']),
        json_encode($data['address']),
        $data['rep_name'] ?? '',
        $data['rep_phone'] ?? '',
        $data['status'] ?? 'active',
        $internalControlInfo,
        $metaDataJson
    ]);

    $clientId = $pdo->lastInsertId();

    echo json_encode([
        'success' => true,
        'message' => 'Client added successfully',
        'client_id' => $clientId,
        'client_uuid' => $uuid
    ]);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
