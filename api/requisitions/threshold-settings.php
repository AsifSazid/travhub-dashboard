<?php
/**
 * FILE PATH: /api/requisitions/threshold-settings.php
 * F2 Phase 1 — Asset/Requisition Request System: tier-threshold settings.
 *
 * GET  ?action=get                  -> current tier1_max/tier2_max
 * GET  ?action=audit                -> change history (newest first)
 * POST action=update                -> change the thresholds (super-admin only)
 *
 * Super-admin-only (role '0' direct check), same convention as
 * api/document-requests/template-settings.php -- this is a structural
 * setting, not a granular permission most HR staff should hold.
 */

ob_start();
session_start();
date_default_timezone_set('Asia/Dhaka');

require_once '../../server/api_bootstrap.php';
require_once '../../server/db_connection.php';
require_once '../../server/sys_id_generator_v2.php';
require_once '../../server/generate_meta_data.php';
require_once '../../server/requisition_permissions.php';

header('Content-Type: application/json; charset=utf-8');

if ((string)($_SESSION['role'] ?? '') !== '0') {
    ob_clean();
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Super-admin access only']);
    exit;
}

$myId = $_SESSION['user_id'] ?? 'super-admin';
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

        // ── GET CURRENT THRESHOLDS ─────────────────────────────
        case 'get':
            ob_clean();
            echo json_encode(['status' => 'success', 'data' => getRequisitionThresholds($pdo)]);
            break;

        // ── CHANGE AUDIT HISTORY ───────────────────────────────
        case 'audit':
            $stmt = $pdo->query("
                SELECT sys_id, changed_by, old_tier1_max, new_tier1_max,
                       old_tier2_max, new_tier2_max, requested_by_note, created_at
                FROM requisition_threshold_audit
                ORDER BY created_at DESC
            ");
            ob_clean();
            echo json_encode(['status' => 'success', 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;

        // ── UPDATE THRESHOLDS ──────────────────────────────────
        case 'update':
            $newTier1 = (float)($body['tier1_max'] ?? 0);
            $newTier2 = (float)($body['tier2_max'] ?? 0);
            $note     = trim($body['requested_by_note'] ?? '');

            if ($newTier1 <= 0 || $newTier2 <= 0) {
                throw new Exception('Both thresholds must be greater than zero');
            }
            if ($newTier1 >= $newTier2) {
                throw new Exception('Tier 1 threshold must be less than the Tier 2 threshold');
            }

            $old = getRequisitionThresholds($pdo);

            $pdo->beginTransaction();
            try {
                $pdo->prepare("
                    UPDATE requisition_settings SET tier1_max = ?, tier2_max = ? WHERE id = 1
                ")->execute([$newTier1, $newTier2]);

                $ids  = generateV2IDs($pdo, 'requisition_threshold_audit');
                $meta = buildMetaData(null, $_SESSION['user_name'] ?? 'super-admin');
                $pdo->prepare("
                    INSERT INTO requisition_threshold_audit
                        (uuid, sys_id, changed_by, old_tier1_max, new_tier1_max, old_tier2_max, new_tier2_max, requested_by_note, meta_data)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ")->execute([
                    $ids['uuid'], $ids['sys_id'], $myId,
                    $old['tier1_max'], $newTier1, $old['tier2_max'], $newTier2,
                    $note ?: null, $meta,
                ]);

                $pdo->commit();
            } catch (Exception $e) {
                $pdo->rollBack();
                throw $e;
            }

            ob_clean();
            echo json_encode(['status' => 'success', 'message' => 'Thresholds updated']);
            break;

        default:
            throw new Exception("Unknown action: '{$action}'");
    }

} catch (Exception $e) {
    ob_clean();
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
