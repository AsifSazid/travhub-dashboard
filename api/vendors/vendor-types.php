<?php
/**
 * FILE PATH: /api/vendors/vendor-types.php
 * F3 follow-up (2027-01-02) — super-admin-managed master data for vendor
 * types (Local Agent, Company Agent, General Purchasing Vendor, etc).
 * Built directly in v2 sys_id scheme (see migrations/hrm-eps-f2/
 * f3-vendor-purchase-schema.sql + f3-vendor-types-seed.php). Replaces
 * the earlier draft that reused vendors.type as a bare free-text field.
 *
 * GET  ?action=list        -> every vendor type (any employee may read --
 *                              needed to populate the type dropdown on
 *                              create-vendor.php for everyone, not just
 *                              super-admin)
 * POST action=create       -> add a new vendor type (super-admin only)
 * POST action=update       -> rename / toggle active status (super-admin only)
 */

ob_start();
session_start();
date_default_timezone_set('Asia/Dhaka');

require_once '../../server/api_bootstrap.php';
require_once '../../server/db_connection.php';
require_once '../../server/sys_id_generator_v2.php';

header('Content-Type: application/json; charset=utf-8');

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

$body = [];
if ($method === 'POST') {
    $raw  = file_get_contents('php://input');
    $body = json_decode($raw, true) ?? [];
    if (empty($action)) $action = $body['action'] ?? '';
}

function requireSuperAdmin(): void
{
    if ((string)($_SESSION['role'] ?? '') !== '0') {
        ob_clean();
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Super-admin access only']);
        exit;
    }
}

try {
    switch ($action) {

        case 'list':
            $activeOnly = ($_GET['active_only'] ?? '1') !== '0';
            $sql = "SELECT sys_id, name, status FROM vendor_types";
            if ($activeOnly) $sql .= " WHERE status = 1";
            $sql .= " ORDER BY name ASC";
            $stmt = $pdo->query($sql);
            ob_clean();
            echo json_encode(['status' => 'success', 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;

        case 'create':
            requireSuperAdmin();
            $name = trim($body['name'] ?? '');
            if (!$name) throw new Exception('Vendor type name is required');

            $exists = $pdo->prepare("SELECT 1 FROM vendor_types WHERE name = ? LIMIT 1");
            $exists->execute([$name]);
            if ($exists->fetchColumn()) throw new Exception('A vendor type with this name already exists');

            $ids = generateV2IDs($pdo, 'vendor_types');
            $pdo->prepare("
                INSERT INTO vendor_types (uuid, sys_id, name, status)
                VALUES (?, ?, ?, 1)
            ")->execute([$ids['uuid'], $ids['sys_id'], $name]);

            ob_clean();
            echo json_encode(['status' => 'success', 'message' => 'Vendor type added', 'sys_id' => $ids['sys_id']]);
            break;

        case 'update':
            requireSuperAdmin();
            $sysId = trim($body['sys_id'] ?? '');
            if (!$sysId) throw new Exception('sys_id is required');

            $fields = [];
            $params = [];
            if (isset($body['name']) && trim($body['name']) !== '') {
                $fields[] = 'name = ?';
                $params[] = trim($body['name']);
            }
            if (isset($body['status'])) {
                $fields[] = 'status = ?';
                $params[] = (int)$body['status'] ? 1 : 0;
            }
            if (!$fields) throw new Exception('Nothing to update');

            $params[] = $sysId;
            $pdo->prepare("UPDATE vendor_types SET " . implode(', ', $fields) . " WHERE sys_id = ?")
                ->execute($params);

            ob_clean();
            echo json_encode(['status' => 'success', 'message' => 'Vendor type updated']);
            break;

        default:
            throw new Exception("Unknown action: '{$action}'");
    }

} catch (Exception $e) {
    ob_clean();
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
