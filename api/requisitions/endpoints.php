<?php
/**
 * FILE PATH: /api/requisitions/endpoints.php
 * F2 Phase 1 — Asset/Requisition Request System (employee-facing side).
 *
 * GET  ?action=my_requisitions      -> list the logged-in employee's own requisitions
 * GET  ?action=thresholds           -> current tier thresholds (so the form can
 *                                       show "this will route to Tier X" live)
 * GET  ?action=comments&sys_id=..   -> comment thread for one requisition
 *                                       (requester can read their own; approval
 *                                       queue has its own gated fetch too -- see
 *                                       approval-endpoints.php)
 * POST action=submit                -> create a new pending requisition
 * POST action=comment                -> add a comment to the requester's own
 *                                       requisition thread
 *
 * Approval-side actions (list-for-approval/approve/reject) live in
 * api/requisitions/approval-endpoints.php, not here -- this file's only
 * guard is "must be logged in", since every employee must be able to
 * submit their own requisitions and follow their own thread.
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

$myId = $_SESSION['user_id'] ?? '';
if (!$myId) {
    ob_clean();
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Login required']);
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

        // ── MY REQUISITIONS ───────────────────────────────────
        case 'my_requisitions':
            $stmt = $pdo->prepare("
                SELECT sys_id, item_name, reason, urgency, estimated_cost, quantity,
                       tier, status, rejection_reason, approved_at, created_at
                FROM requisitions
                WHERE employee_sys_id = ?
                ORDER BY created_at DESC
            ");
            $stmt->execute([$myId]);
            ob_clean();
            echo json_encode(['status' => 'success', 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;

        // ── CURRENT THRESHOLDS (for the request form) ─────────
        case 'thresholds':
            ob_clean();
            echo json_encode(['status' => 'success', 'data' => getRequisitionThresholds($pdo)]);
            break;

        // ── COMMENT THREAD (own requisition only) ─────────────
        case 'comments':
            $sysId = trim($_GET['sys_id'] ?? '');
            if (!$sysId) throw new Exception('sys_id is required');

            $own = $pdo->prepare("SELECT 1 FROM requisitions WHERE sys_id = ? AND employee_sys_id = ? LIMIT 1");
            $own->execute([$sysId, $myId]);
            // Also allow anyone with approval access on any tier to read the
            // thread (they need context to comment meaningfully), matching
            // the "MD/Directors can always see every requisition" rule.
            if (!$own->fetchColumn() && !approvableRequisitionTiers($pdo)) {
                throw new Exception('Requisition not found');
            }

            $stmt = $pdo->prepare("
                SELECT rc.sys_id, rc.employee_sys_id, e.name AS employee_name, rc.comment, rc.created_at
                FROM requisition_comments rc
                LEFT JOIN employees e ON e.sys_id = rc.employee_sys_id
                WHERE rc.requisition_sys_id = ?
                ORDER BY rc.created_at ASC
            ");
            $stmt->execute([$sysId]);
            ob_clean();
            echo json_encode(['status' => 'success', 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;

        // ── SUBMIT ─────────────────────────────────────────────
        case 'submit':
            $itemName = trim($body['item_name'] ?? '');
            if (!$itemName) throw new Exception('Item name is required');

            $estimatedCost = (float)($body['estimated_cost'] ?? 0);
            if ($estimatedCost <= 0) throw new Exception('Estimated cost must be greater than zero');

            $quantity = (int)($body['quantity'] ?? 1);
            if ($quantity < 1) $quantity = 1;

            $urgency = ($body['urgency'] ?? 'can_wait') === 'instant' ? 'instant' : 'can_wait';
            $reason  = trim($body['reason'] ?? '');

            // Tier is computed once, at submit time, from whatever
            // thresholds are in effect right now -- a later threshold
            // change does not retroactively re-route an already-submitted
            // requisition.
            $thresholds = getRequisitionThresholds($pdo);
            $tier = computeRequisitionTier($estimatedCost, $thresholds);

            $ids  = generateV2IDs($pdo, 'requisitions');
            $meta = buildMetaData(null, $_SESSION['user_name'] ?? 'employee');

            $stmt = $pdo->prepare("
                INSERT INTO requisitions
                    (uuid, sys_id, employee_sys_id, item_name, reason, urgency, estimated_cost, quantity, tier, status, meta_data)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?)
            ");
            $stmt->execute([
                $ids['uuid'], $ids['sys_id'], $myId, $itemName, $reason ?: null,
                $urgency, $estimatedCost, $quantity, $tier, $meta,
            ]);

            ob_clean();
            echo json_encode([
                'status'  => 'success',
                'message' => 'Requisition submitted successfully',
                'sys_id'  => $ids['sys_id'],
                'tier'    => $tier,
            ]);
            break;

        // ── COMMENT (requester posting on their own thread) ────
        case 'comment':
            $sysId   = trim($body['sys_id'] ?? '');
            $comment = trim($body['comment'] ?? '');
            if (!$sysId) throw new Exception('sys_id is required');
            if (!$comment) throw new Exception('Comment cannot be empty');

            $own = $pdo->prepare("SELECT 1 FROM requisitions WHERE sys_id = ? AND employee_sys_id = ? LIMIT 1");
            $own->execute([$sysId, $myId]);
            if (!$own->fetchColumn()) throw new Exception('Requisition not found');

            $ids  = generateV2IDs($pdo, 'requisition_comments');
            $meta = buildMetaData(null, $_SESSION['user_name'] ?? 'employee');
            $pdo->prepare("
                INSERT INTO requisition_comments (uuid, sys_id, requisition_sys_id, employee_sys_id, comment, meta_data)
                VALUES (?, ?, ?, ?, ?, ?)
            ")->execute([$ids['uuid'], $ids['sys_id'], $sysId, $myId, $comment, $meta]);

            ob_clean();
            echo json_encode(['status' => 'success', 'message' => 'Comment added']);
            break;

        default:
            throw new Exception("Unknown action: '{$action}'");
    }

} catch (Exception $e) {
    ob_clean();
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
