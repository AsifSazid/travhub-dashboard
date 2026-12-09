<?php
// PATH: /api/clients/cl-ac-sale-store.php
// Changes:
//   - related_type=1 explicitly যোগ করা হয়েছে (আগে missing ছিল, default 1 ছিল coincidentally)
//   - amount field এখন sellingPrice থেকে নেওয়া হচ্ছে (dual amount support)
//   - vendorId/vendorName field remove করা হয়েছে — এই file শুধু client entry করে
//     vendor entry আলাদা ve-ac-purchase-store.php থেকে হয়
session_start();

require '../../server/db_connection.php';
require '../../server/uuid_with_system_id_generator.php';
require '../../server/sys_id_generator_v3.php';
require '../../server/generate_meta_data.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method Not Allowed']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
if (!$data) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid JSON']);
    exit;
}

$clientId        = $data['clientId']        ?? null;
$clientName      = $data['clientName']      ?? null;
// sellingPrice → backward compat: amount ও accept করে
$amount          = $data['sellingPrice']    ?? $data['amount'] ?? 0;
$particular      = $data['particular']      ?? '';
$transactionDate = $data['transactionDate'] ?? date('Y-m-d H:i:s');

if (!is_numeric($amount) || $amount <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid selling price / amount']);
    exit;
}
if (!$clientId) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Client is required']);
    exit;
}

try {
    $pdo->beginTransaction();

    $feUUIDs = generateV3IDs($pdo, 'financial_entries');
    $feMeta  = buildMetaData(null, $_SESSION['user_name'] ?? 'system');

    // related_type=1 (client + debit = sale)
    $pdo->prepare("
        INSERT INTO financial_entries
        (uuid, sys_id, user_sys_id, user_name, user_type,
         date, purpose, type, related_type, amount, ref, meta_data)
        VALUES
        (:uuid, :sys_id, :user_sys_id, :user_name, 'client',
         :date, :purpose, 'debit', 1, :amount, :ref, :meta)
    ")->execute([
        ':uuid'        => $feUUIDs['uuid'],
        ':sys_id'      => $feUUIDs['sys_id'],
        ':user_sys_id' => $clientId,
        ':user_name'   => $clientName,
        ':date'        => $transactionDate,
        ':purpose'     => $particular,
        ':amount'      => $amount,
        ':ref'         => '',
        ':meta'        => $feMeta
    ]);

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Sale recorded successfully',
        'data'    => ['financial_entry_id' => $feUUIDs['sys_id']]
    ]);

} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>