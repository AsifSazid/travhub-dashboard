<?php
require '../../server/db_connection.php';

header('Content-Type: application/json');

$cid = $_GET['cid'];

if (empty($cid)) {
    echo json_encode(['success' => false, 'message' => 'Client ID required']);
    exit;
}

try {
    // internal_control_info থেকে reference আনো
    $stmt = $pdo->prepare("SELECT internal_control_info FROM clients WHERE sys_id = ?");
    $stmt->execute([$cid]);
    $client = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$client) {
        echo json_encode(['success' => false, 'message' => 'Client not found']);
        exit;
    }

    $reference = [];
    if (!empty($client['internal_control_info'])) {
        $internal  = json_decode($client['internal_control_info'], true);
        $reference = $internal['reference'] ?? [];
    }

    // employee_sys_id দিয়ে employee আনো
    $employeeData = null;
    if (!empty($reference['employee_sys_id'])) {
        $empStmt = $pdo->prepare("SELECT sys_id, name FROM employees WHERE sys_id = ?");
        $empStmt->execute([$reference['employee_sys_id']]);
        $emp = $empStmt->fetch(PDO::FETCH_ASSOC);

        if ($emp) {
            $empName = $emp['name'];
            $decoded = json_decode($emp['name'], true);
            if (json_last_error() === JSON_ERROR_NONE && isset($decoded['primary'])) {
                $empName = $decoded['primary'];
            }
            $employeeData = [
                'sys_id' => $emp['sys_id'],
                'name'   => $empName
            ];
        }
    }

    echo json_encode([
        'success'   => true,
        'reference' => [
            'stored'   => $reference,
            'employee' => $employeeData
        ]
    ]);

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}