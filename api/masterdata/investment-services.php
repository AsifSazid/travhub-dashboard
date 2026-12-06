<?php
/**
 * GET  /api/masterdata/investment-services.php          → list all services
 * POST /api/masterdata/investment-services.php          → create or update a service
 *   body: { sys_id?, name, return_type, rate, tenure_days?, description?, status? }
 */

require_once '../../server/db_connection.php';
require_once '../../server/uuid_with_system_id_generator.php';

jsonHeaders();

// ── GET ──────────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $rows = $pdo->query("
        SELECT sys_id, name, return_type, rate, tenure_days, description, status, created_at
        FROM investment_services
        ORDER BY status ASC, name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as &$r) {
        $r['rate']        = (float)$r['rate'];
        $r['tenure_days'] = $r['tenure_days'] !== null ? (int)$r['tenure_days'] : null;
    }
    sendSuccess(['services' => $rows, 'count' => count($rows)]);
}

// ── POST ─────────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input) sendError('Invalid JSON');

    $sysId      = trim($input['sys_id']      ?? '');
    $name       = trim($input['name']        ?? '');
    $returnType = trim($input['return_type'] ?? '');
    $rate       = (float)($input['rate']     ?? 0);
    $tenure     = isset($input['tenure_days']) && $input['tenure_days'] !== '' ? (int)$input['tenure_days'] : null;
    $desc       = trim($input['description'] ?? '');
    $status     = in_array($input['status'] ?? '', ['active','inactive']) ? $input['status'] : 'active';

    if (empty($name))       sendError('name is required');
    if (empty($returnType)) sendError('return_type is required');
    if (!in_array($returnType, ['fixed','percentage_monthly','percentage_yearly']))
        sendError('Invalid return_type');
    if ($rate < 0)          sendError('rate must be >= 0');

    // UPDATE
    if (!empty($sysId)) {
        $stmt = $pdo->prepare("
            UPDATE investment_services
            SET name=:name, return_type=:rt, rate=:rate, tenure_days=:tenure,
                description=:desc, status=:status
            WHERE sys_id=:sys_id
        ");
        $stmt->execute([
            ':name'   => $name,   ':rt'     => $returnType,
            ':rate'   => $rate,   ':tenure' => $tenure,
            ':desc'   => $desc,   ':status' => $status,
            ':sys_id' => $sysId,
        ]);
        sendSuccess(['sys_id' => $sysId, 'action' => 'updated']);
    }

    // CREATE
    $newSysId = generateIDs('investment_services');
    $stmt = $pdo->prepare("
        INSERT INTO investment_services (sys_id, name, return_type, rate, tenure_days, description, status)
        VALUES (:sys_id, :name, :rt, :rate, :tenure, :desc, :status)
    ");
    $stmt->execute([
        ':sys_id'  => $newSysId, ':name'   => $name,
        ':rt'      => $returnType, ':rate' => $rate,
        ':tenure'  => $tenure,   ':desc'   => $desc,
        ':status'  => $status,
    ]);
    sendSuccess(['sys_id' => $newSysId, 'action' => 'created']);
}

sendError('Method not allowed', 405);

// ── Helpers ───────────────────────────────────────────────────────────────────
function jsonHeaders(): void {
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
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