<?php
/**
 * POST /api/investors/store-deal.php
 * Create or update an investor deal.
 * body: { sys_id?, investor_sys_id, service_sys_id, principal_amount,
 *         custom_rate?, start_date, end_date?, status?, note? }
 */

require_once '../../server/db_connection.php';
require_once '../../server/uuid_with_system_id_generator.php';

jsonHeaders();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') sendError('Method not allowed', 405);

$input = json_decode(file_get_contents('php://input'), true);
if (!$input) sendError('Invalid JSON');

$sysId       = trim($input['sys_id']          ?? '');
$investorId  = trim($input['investor_sys_id'] ?? '');
$serviceId   = trim($input['service_sys_id']  ?? '');
$principal   = (float)($input['principal_amount'] ?? 0);
$customRate  = isset($input['custom_rate']) && $input['custom_rate'] !== '' ? (float)$input['custom_rate'] : null;
$startDate   = trim($input['start_date'] ?? '');
$endDate     = !empty($input['end_date']) ? trim($input['end_date']) : null;
$status      = in_array($input['status'] ?? '', ['active','closed','pending']) ? $input['status'] : 'active';
$note        = trim($input['note'] ?? '');

// Validate
if (empty($investorId))  sendError('investor_sys_id is required');
if (empty($serviceId))   sendError('service_sys_id is required');
if ($principal <= 0)     sendError('principal_amount must be > 0');
if (empty($startDate))   sendError('start_date is required');

// Verify investor exists
$inv = $pdo->prepare("SELECT sys_id FROM investors WHERE sys_id = :id LIMIT 1");
$inv->execute([':id' => $investorId]);
if (!$inv->fetch()) sendError('Investor not found');

// Verify service exists
$svc = $pdo->prepare("SELECT sys_id FROM investment_services WHERE sys_id = :id AND status='active' LIMIT 1");
$svc->execute([':id' => $serviceId]);
if (!$svc->fetch()) sendError('Investment service not found or inactive');

// UPDATE
if (!empty($sysId)) {
    $stmt = $pdo->prepare("
        UPDATE investor_deals
        SET investor_sys_id=:inv, service_sys_id=:svc, principal_amount=:principal,
            custom_rate=:rate, start_date=:start, end_date=:end,
            status=:status, note=:note
        WHERE sys_id=:sys_id
    ");
    $stmt->execute([
        ':inv'     => $investorId, ':svc'     => $serviceId,
        ':principal'=> $principal, ':rate'    => $customRate,
        ':start'   => $startDate,  ':end'     => $endDate,
        ':status'  => $status,     ':note'    => $note,
        ':sys_id'  => $sysId,
    ]);
    sendSuccess(['sys_id' => $sysId, 'action' => 'updated']);
}

// CREATE
$newSysId = generateIDs('investor_deals');
$stmt = $pdo->prepare("
    INSERT INTO investor_deals
        (sys_id, investor_sys_id, service_sys_id, principal_amount, custom_rate,
         start_date, end_date, status, note)
    VALUES
        (:sys_id, :inv, :svc, :principal, :rate, :start, :end, :status, :note)
");
$stmt->execute([
    ':sys_id'   => $newSysId,  ':inv'      => $investorId,
    ':svc'      => $serviceId, ':principal'=> $principal,
    ':rate'     => $customRate,':start'    => $startDate,
    ':end'      => $endDate,   ':status'   => $status,
    ':note'     => $note,
]);
sendSuccess(['sys_id' => $newSysId, 'action' => 'created']);

// ── Helpers ───────────────────────────────────────────────────────────────────
function jsonHeaders(): void {
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }
}
function sendSuccess(mixed $data, int $code = 200): void {
    http_response_code($code);
    echo json_encode(['status' => 'success', 'data' => $data], JSON_UNESCAPED_UNICODE);
    exit;
}
function sendError(string $msg, int $code = 400): void {
    http_response_code($code);
    echo json_encode(['status' => 'error', 'message' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}