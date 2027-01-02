<?php
/**
 * FILE PATH: /api/requisitions/approval-endpoints.php
 * F2 Phase 1 — Asset/Requisition Request System (approval-facing side).
 *
 * GET  ?action=list                 -> requisitions the current approver
 *                                       may act on (filtered by the tiers
 *                                       their permissions cover), newest first
 * GET  ?action=all                  -> EVERY requisition regardless of tier
 *                                       (MD/Directors can always see every
 *                                       requisition per the project spec,
 *                                       not just their own tier's items --
 *                                       this action is for that full view)
 * POST action=approve               -> approve a pending/under_review requisition
 * POST action=reject                -> reject one (reason mandatory)
 * POST action=comment                -> add a comment to any requisition's thread
 *
 * Gated to "holds approval authority for at least one tier"
 * (requireAnyRequisitionApprovalAccess) -- the actual approve/reject
 * action is then re-checked against that specific requisition's own
 * tier, so a Tier-1-only (HR) holder can't approve a Tier-3 item just
 * because they can see the queue.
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

requireAnyRequisitionApprovalAccess($pdo, true);

$myId = $_SESSION['user_id'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

$body = [];
if ($method === 'POST') {
    $raw  = file_get_contents('php://input');
    $body = json_decode($raw, true) ?? [];
    if (empty($action)) $action = $body['action'] ?? '';
}

// Decorates a row set with SLA aging info + a simple "is_grouped" flag
// for the duplicate/similar-request clustering (Phase 2). Shared by
// both 'list' and 'all' so they stay in sync.
function decorateRequisitionRows(array $rows, array $slaSettings): array
{
    foreach ($rows as &$r) {
        $r['is_grouped'] = $r['cluster_sys_id'] && $r['cluster_sys_id'] !== $r['sys_id'];
        $aging = requisitionAgingInfo((int)$r['tier'], $r['created_at'], $slaSettings);
        $r['days_pending'] = $aging['days_pending'];
        $r['is_stale'] = in_array($r['status'], ['pending', 'under_review'], true) && $aging['is_stale'];
    }
    unset($r);
    return $rows;
}

try {
    switch ($action) {

        // ── LIST (approver's own tiers only) ──────────────────
        case 'list':
            $tiers = approvableRequisitionTiers($pdo);
            if (!$tiers) { ob_clean(); echo json_encode(['status' => 'success', 'data' => []]); break; }

            $placeholders = implode(',', array_fill(0, count($tiers), '?'));
            $statusFilter = $_GET['status'] ?? '';
            $sql = "
                SELECT r.sys_id, r.employee_sys_id, e.name AS employee_name,
                       r.item_name, r.reason, r.urgency, r.estimated_cost, r.quantity,
                       r.tier, r.cluster_sys_id, r.status, r.rejection_reason, r.approved_by, r.approved_at, r.created_at
                FROM requisitions r
                LEFT JOIN employees e ON e.sys_id = r.employee_sys_id
                WHERE r.tier IN ($placeholders)
            ";
            $params = $tiers;
            if (in_array($statusFilter, ['pending', 'under_review', 'approved', 'rejected'], true)) {
                $sql .= " AND r.status = ?";
                $params[] = $statusFilter;
            }
            $sql .= " ORDER BY r.created_at DESC";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $rows = decorateRequisitionRows($stmt->fetchAll(PDO::FETCH_ASSOC), getRequisitionSlaSettings($pdo));
            ob_clean();
            echo json_encode(['status' => 'success', 'data' => $rows]);
            break;

        // ── ALL (full transparency view, any tier) ────────────
        case 'all':
            $statusFilter = $_GET['status'] ?? '';
            $sql = "
                SELECT r.sys_id, r.employee_sys_id, e.name AS employee_name,
                       r.item_name, r.reason, r.urgency, r.estimated_cost, r.quantity,
                       r.tier, r.cluster_sys_id, r.status, r.rejection_reason, r.approved_by, r.approved_at, r.created_at
                FROM requisitions r
                LEFT JOIN employees e ON e.sys_id = r.employee_sys_id
            ";
            $params = [];
            if (in_array($statusFilter, ['pending', 'under_review', 'approved', 'rejected'], true)) {
                $sql .= " WHERE r.status = ?";
                $params[] = $statusFilter;
            }
            $sql .= " ORDER BY r.created_at DESC";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $rows = decorateRequisitionRows($stmt->fetchAll(PDO::FETCH_ASSOC), getRequisitionSlaSettings($pdo));
            ob_clean();
            echo json_encode(['status' => 'success', 'data' => $rows]);
            break;

        // ── APPROVE ────────────────────────────────────────────
        case 'approve':
            $sysId = trim($body['sys_id'] ?? '');
            if (!$sysId) throw new Exception('sys_id is required');

            $stmt = $pdo->prepare("SELECT * FROM requisitions WHERE sys_id = ? LIMIT 1");
            $stmt->execute([$sysId]);
            $req = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$req) throw new Exception('Requisition not found');
            if (!in_array($req['status'], ['pending', 'under_review'], true)) {
                throw new Exception('Only pending/under-review requisitions can be approved');
            }
            // Fine-grained check: this specific requisition's tier, not
            // just "holds some approval permission".
            if (!canApproveRequisitionTier($pdo, (int)$req['tier'])) {
                throw new Exception('You do not have approval authority for this requisition\'s tier');
            }

            $pdo->prepare("
                UPDATE requisitions
                SET status = 'approved', approved_by = ?, approved_at = NOW()
                WHERE sys_id = ?
            ")->execute([$myId, $sysId]);

            notifyEmployeeOfRequisitionDecision($pdo, $req['employee_sys_id'], $sysId, $req['item_name'], 'approved');

            ob_clean();
            echo json_encode(['status' => 'success', 'message' => 'Requisition approved']);
            break;

        // ── REJECT (reason mandatory) ──────────────────────────
        case 'reject':
            $sysId  = trim($body['sys_id'] ?? '');
            $reason = trim($body['rejection_reason'] ?? '');
            if (!$sysId) throw new Exception('sys_id is required');
            if (!$reason) throw new Exception('Rejection reason is required');

            $stmt = $pdo->prepare("SELECT * FROM requisitions WHERE sys_id = ? LIMIT 1");
            $stmt->execute([$sysId]);
            $req = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$req) throw new Exception('Requisition not found');
            if (!in_array($req['status'], ['pending', 'under_review'], true)) {
                throw new Exception('Only pending/under-review requisitions can be rejected');
            }
            if (!canApproveRequisitionTier($pdo, (int)$req['tier'])) {
                throw new Exception('You do not have approval authority for this requisition\'s tier');
            }

            $pdo->prepare("
                UPDATE requisitions
                SET status = 'rejected', rejection_reason = ?, approved_by = ?, approved_at = NOW()
                WHERE sys_id = ?
            ")->execute([$reason, $myId, $sysId]);

            notifyEmployeeOfRequisitionDecision($pdo, $req['employee_sys_id'], $sysId, $req['item_name'], 'rejected', $reason);

            ob_clean();
            echo json_encode(['status' => 'success', 'message' => 'Requisition rejected']);
            break;

        // ── COMMENT (approver posting on any requisition's thread) ──
        case 'comment':
            $sysId   = trim($body['sys_id'] ?? '');
            $comment = trim($body['comment'] ?? '');
            if (!$sysId) throw new Exception('sys_id is required');
            if (!$comment) throw new Exception('Comment cannot be empty');

            $exists = $pdo->prepare("SELECT 1 FROM requisitions WHERE sys_id = ? LIMIT 1");
            $exists->execute([$sysId]);
            if (!$exists->fetchColumn()) throw new Exception('Requisition not found');

            $ids  = generateV2IDs($pdo, 'requisition_comments');
            $meta = buildMetaData(null, $_SESSION['user_name'] ?? 'approver');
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
