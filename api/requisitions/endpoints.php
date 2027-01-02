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
require_once '../../server/requisition_notify.php';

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
                       tier, status, rejection_reason, approved_at, created_at, cluster_sys_id
                FROM requisitions
                WHERE employee_sys_id = ?
                ORDER BY created_at DESC
            ");
            $stmt->execute([$myId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $slaSettings = getRequisitionSlaSettings($pdo);
            foreach ($rows as &$r) {
                $r['is_grouped'] = $r['cluster_sys_id'] && $r['cluster_sys_id'] !== $r['sys_id'];
                $aging = requisitionAgingInfo((int)$r['tier'], $r['created_at'], $slaSettings);
                $r['days_pending'] = $aging['days_pending'];
                $r['is_stale'] = in_array($r['status'], ['pending', 'under_review'], true) && $aging['is_stale'];
            }
            unset($r);
            ob_clean();
            echo json_encode(['status' => 'success', 'data' => $rows]);
            break;

        // ── CURRENT THRESHOLDS (for the request form) ─────────
        case 'thresholds':
            ob_clean();
            echo json_encode(['status' => 'success', 'data' => getRequisitionThresholds($pdo)]);
            break;

        // ── MY BUDGET STATUS (for the request form / own list) ──
        case 'budget':
            $year = isset($_GET['year']) ? (int)$_GET['year'] : null;
            $status = getRequisitionBudgetStatus($pdo, $myId, $year);
            ob_clean();
            echo json_encode(['status' => 'success', 'data' => $status]); // null data = no allocation set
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
                SELECT rc.sys_id, rc.employee_sys_id, e.name AS employee_name,
                       e.company_related_info, rc.comment, rc.created_at
                FROM requisition_comments rc
                LEFT JOIN employees e ON e.sys_id = rc.employee_sys_id
                WHERE rc.requisition_sys_id = ?
                ORDER BY rc.created_at ASC
            ");
            $stmt->execute([$sysId]);
            $comments = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($comments as &$c) {
                // designation lives inside employees.company_related_info
                // (JSON blob), same convention used by pages/profile/_init.php.
                $companyInfo = json_decode($c['company_related_info'] ?? '{}', true) ?: [];
                $c['designation'] = $companyInfo['designation'] ?? '';
                unset($c['company_related_info']);
            }
            unset($c);
            ob_clean();
            echo json_encode(['status' => 'success', 'data' => $comments]);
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

            // ---- HR-configurable frequency cap (abuse control). No cap
            // set (max_per_period NULL) means this check is a no-op --
            // per user's decision, not every employee starts restricted.
            if (requisitionFrequencyCapHit($pdo, $myId)) {
                $freq = getRequisitionFrequencySettings($pdo);
                throw new Exception(
                    "You've reached the limit of {$freq['max_per_period']} requisition(s) per {$freq['period_days']} day(s). " .
                    "Please wait before submitting another."
                );
            }

            // ---- Accidental-double-click guard: if this exact employee
            // submitted the same item_name within the last 2 minutes and
            // it's still pending, treat this as the same request rather
            // than creating a second row (per user's explicit example:
            // multiple clicks on a submit button shouldn't become
            // multiple entries).
            $recentDupe = $pdo->prepare("
                SELECT sys_id, tier FROM requisitions
                WHERE employee_sys_id = ? AND item_name = ? AND status = 'pending'
                  AND created_at >= (NOW() - INTERVAL 2 MINUTE)
                ORDER BY created_at DESC LIMIT 1
            ");
            $recentDupe->execute([$myId, $itemName]);
            if ($dupe = $recentDupe->fetch(PDO::FETCH_ASSOC)) {
                ob_clean();
                echo json_encode([
                    'status'  => 'success',
                    'message' => 'This requisition was already submitted moments ago',
                    'sys_id'  => $dupe['sys_id'],
                    'tier'    => (int)$dupe['tier'],
                ]);
                break;
            }

            // Tier is computed once, at submit time, from whatever
            // thresholds are in effect right now -- a later threshold
            // change does not retroactively re-route an already-submitted
            // requisition.
            $thresholds = getRequisitionThresholds($pdo);
            $tier = computeRequisitionTier($estimatedCost, $thresholds);

            $ids  = generateV2IDs($pdo, 'requisitions');
            $meta = buildMetaData(null, $_SESSION['user_name'] ?? 'employee');

            // ---- Similar-request clustering: other employees' still-open
            // requisitions for the same item name within the last 14 days
            // get grouped together (cluster_sys_id = the earliest request's
            // own sys_id) so HR sees them as a batch -- e.g. for bulk-
            // purchase consolidation -- instead of unrelated one-offs.
            // This groups ACROSS employees; the same-employee double-click
            // case above is handled separately since that's "the same
            // request," not "a similar one."
            $similar = $pdo->prepare("
                SELECT sys_id, cluster_sys_id FROM requisitions
                WHERE item_name = ? AND status IN ('pending', 'under_review')
                  AND created_at >= (NOW() - INTERVAL 14 DAY)
                ORDER BY created_at ASC LIMIT 1
            ");
            $similar->execute([$itemName]);
            $clusterSysId = null;
            if ($match = $similar->fetch(PDO::FETCH_ASSOC)) {
                $clusterSysId = $match['cluster_sys_id'] ?? $match['sys_id'];
                // Backfill the first requisition's own cluster_sys_id if
                // this is the moment a second one joins the group.
                if (!$match['cluster_sys_id']) {
                    $pdo->prepare("UPDATE requisitions SET cluster_sys_id = ? WHERE sys_id = ?")
                        ->execute([$clusterSysId, $match['sys_id']]);
                }
            }

            $stmt = $pdo->prepare("
                INSERT INTO requisitions
                    (uuid, sys_id, employee_sys_id, item_name, reason, urgency, estimated_cost, quantity, tier, cluster_sys_id, status, meta_data)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?)
            ");
            $stmt->execute([
                $ids['uuid'], $ids['sys_id'], $myId, $itemName, $reason ?: null,
                $urgency, $estimatedCost, $quantity, $tier,
                $clusterSysId ?: $ids['sys_id'], // a requisition with no group is its own single-member "cluster"
                $meta,
            ]);
            // First request in a new group: clusterSysId was null above,
            // so its own sys_id is written as its cluster_sys_id too --
            // keeps "does this requisition belong to a group" a simple
            // cluster_sys_id != sys_id comparison for the UI later.

            notifyApproversOfNewRequisition($pdo, $ids['sys_id'], $_SESSION['user_name'] ?? $myId, $tier, $estimatedCost);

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

            notifyRequisitionCommentParticipants($pdo, $sysId, $myId, $_SESSION['user_name'] ?? $myId);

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
