<?php
require '../../server/db_connection.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

$vendorId = $_GET['vid'] ?? null;
if (!$vendorId) {
    echo json_encode(['success' => false, 'message' => 'Vendor ID required']);
    exit;
}

try {
    $stmt = $pdo->prepare("SELECT internal_control_info FROM vendors WHERE sys_id = ? LIMIT 1");
    $stmt->execute([$vendorId]);
    $vendor = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$vendor) {
        echo json_encode(['success' => false, 'message' => 'Vendor not found']);
        exit;
    }

    $info   = json_decode($vendor['internal_control_info'] ?? '{}', true);
    $stored = $info['reference'] ?? [];

    $employee = [];
    if (!empty($stored['employee_sys_id'])) {
        $empStmt = $pdo->prepare("SELECT sys_id, name FROM employees WHERE sys_id = ? LIMIT 1");
        $empStmt->execute([$stored['employee_sys_id']]);
        $emp = $empStmt->fetch(PDO::FETCH_ASSOC);

        if ($emp) {
            $nameRaw = $emp['name'];
            if (is_string($nameRaw) && str_starts_with($nameRaw, '{')) {
                $nameObj    = json_decode($nameRaw, true);
                $emp['name'] = $nameObj['primary'] ?? $nameRaw;
            }
            $employee = ['sys_id' => $emp['sys_id'], 'name' => $emp['name']];
        }
    }

    echo json_encode([
        'success'   => true,
        'reference' => [
            'stored'   => $stored,
            'employee' => $employee
        ]
    ]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}