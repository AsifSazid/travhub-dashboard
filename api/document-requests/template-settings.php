<?php
/**
 * FILE PATH: /api/document-requests/template-settings.php
 * F1 — super-admin-only settings for document_request_templates
 * (default validity days + optional custom template body override, per
 * document type).
 *
 * Gated to role='0' (super-admin) directly -- same convention used by
 * api/admin/migrate-credential-crypto.php earlier this session -- not the
 * granular employee_permissions system, since this is explicitly meant to
 * be super-admin-only regardless of what HR permissions anyone holds.
 *
 * GET  ?action=list    -> all templates
 * POST action=update   -> update one template's default_validity_days
 *                         and/or custom_template_body
 */

ob_start();
session_start();
date_default_timezone_set('Asia/Dhaka');

require_once '../../server/api_bootstrap.php';
require_once '../../server/db_connection.php';

header('Content-Type: application/json; charset=utf-8');

if ((string)($_SESSION['role'] ?? '') !== '0') {
    ob_clean();
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Super-admin access only']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

$body = [];
if ($method === 'POST') {
    $raw  = file_get_contents('php://input');
    $body = json_decode($raw, true) ?? [];
    if (empty($action)) $action = $body['action'] ?? '';
}

try {
    switch ($action) {

        case 'list':
            $stmt = $pdo->query("
                SELECT sys_id, document_type, display_name, default_validity_days,
                       custom_template_body, is_active, updated_at
                FROM document_request_templates
                ORDER BY display_name ASC
            ");
            ob_clean();
            echo json_encode(['status' => 'success', 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;

        case 'update':
            $sysId = trim($body['sys_id'] ?? '');
            if (!$sysId) throw new Exception('sys_id is required');

            $validityDays = $body['default_validity_days'] ?? null;
            if ($validityDays !== null && $validityDays !== '') {
                $validityDays = (int)$validityDays;
                if ($validityDays < 0) throw new Exception('default_validity_days cannot be negative');
            } else {
                $validityDays = null; // explicit "no enforced window" for this type
            }

            $customBody = $body['custom_template_body'] ?? null;
            $customBody = ($customBody !== null && trim($customBody) !== '') ? $customBody : null;

            $stmt = $pdo->prepare("
                UPDATE document_request_templates
                SET default_validity_days = ?, custom_template_body = ?
                WHERE sys_id = ?
            ");
            $stmt->execute([$validityDays, $customBody, $sysId]);

            ob_clean();
            echo json_encode(['status' => 'success', 'message' => 'Template updated']);
            break;

        default:
            throw new Exception("Unknown action: '{$action}'");
    }

} catch (Exception $e) {
    ob_clean();
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
