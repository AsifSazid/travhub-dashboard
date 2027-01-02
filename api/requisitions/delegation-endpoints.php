<?php
/**
 * FILE PATH: /api/requisitions/delegation-endpoints.php
 * F2 Phase 2 — Approval delegation (self-requested, senior-authority
 * approved). Any logged-in employee who holds (or can otherwise act on)
 * an approval tier can request someone else cover that tier while
 * they're away; it only becomes active once approved by their senior
 * authority (see requisitionDelegationApproverTier() in
 * server/requisition_permissions.php).
 *
 * GET  ?action=my_delegations        -> delegations I've requested (as from_employee)
 * GET  ?action=covering_for_me       -> delegations requested naming me as the delegate
 * GET  ?action=pending_my_approval   -> delegation requests waiting on MY senior-authority sign-off
 * POST action=request                -> create a new delegation request
 * POST action=approve                -> approve one (senior-authority only)
 * POST action=reject                 -> reject one (reason mandatory)
 * POST action=revoke                 -> the original requester cancels their own delegation early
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

        // ── BASIC EMPLOYEE LIST (name + sys_id only, for the delegate picker) ──
        // Active employees only -- an inactive employee (resigned/terminated)
        // should never be offered as a delegate or a budget-allocation target.
        case 'employees_basic':
            $stmt = $pdo->prepare("
                SELECT sys_id, name FROM employees
                WHERE sys_id != ? AND status = 'active'
                ORDER BY name ASC
            ");
            $stmt->execute([$myId]);
            ob_clean();
            echo json_encode(['status' => 'success', 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;

        // ── MY DELEGATIONS (ones I requested) ──────────────────
        case 'my_delegations':
            $stmt = $pdo->prepare("
                SELECT d.sys_id, d.to_employee_sys_id, e.name AS to_employee_name,
                       d.tier, d.start_date, d.end_date, d.reason, d.status,
                       d.rejection_reason, d.created_at
                FROM requisition_delegations d
                LEFT JOIN employees e ON e.sys_id = d.to_employee_sys_id
                WHERE d.from_employee_sys_id = ?
                ORDER BY d.created_at DESC
            ");
            $stmt->execute([$myId]);
            ob_clean();
            echo json_encode(['status' => 'success', 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;

        // ── DELEGATIONS NAMING ME AS THE DELEGATE ──────────────
        case 'covering_for_me':
            $stmt = $pdo->prepare("
                SELECT d.sys_id, d.from_employee_sys_id, e.name AS from_employee_name,
                       d.tier, d.start_date, d.end_date, d.status, d.created_at
                FROM requisition_delegations d
                LEFT JOIN employees e ON e.sys_id = d.from_employee_sys_id
                WHERE d.to_employee_sys_id = ?
                ORDER BY d.created_at DESC
            ");
            $stmt->execute([$myId]);
            ob_clean();
            echo json_encode(['status' => 'success', 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;

        // ── DELEGATION REQUESTS WAITING ON MY SIGN-OFF ─────────
        case 'pending_my_approval':
            $stmt = $pdo->prepare("
                SELECT d.sys_id, d.from_employee_sys_id, fe.name AS from_employee_name,
                       d.to_employee_sys_id, te.name AS to_employee_name,
                       d.tier, d.start_date, d.end_date, d.reason, d.status, d.created_at
                FROM requisition_delegations d
                LEFT JOIN employees fe ON fe.sys_id = d.from_employee_sys_id
                LEFT JOIN employees te ON te.sys_id = d.to_employee_sys_id
                WHERE d.status = 'pending'
                ORDER BY d.created_at ASC
            ");
            $stmt->execute();
            $all = $stmt->fetchAll(PDO::FETCH_ASSOC);
            // Filter in PHP (not SQL) since "may I approve this tier's
            // delegation" depends on canApproveRequisitionDelegation(),
            // which itself may check an active delegation of its own.
            $mine = array_values(array_filter($all, function ($d) use ($pdo) {
                return canApproveRequisitionDelegation($pdo, (int)$d['tier']);
            }));
            ob_clean();
            echo json_encode(['status' => 'success', 'data' => $mine]);
            break;

        // ── REQUEST A NEW DELEGATION ────────────────────────────
        case 'request':
            $toEmployee = trim($body['to_employee_sys_id'] ?? '');
            $tier       = (int)($body['tier'] ?? 0);
            $startDate  = trim($body['start_date'] ?? '');
            $endDate    = trim($body['end_date'] ?? '');
            $reason     = trim($body['reason'] ?? '');

            if (!$toEmployee) throw new Exception('Delegate (to_employee_sys_id) is required');
            if ($toEmployee === $myId) throw new Exception('You cannot delegate to yourself');
            if (!in_array($tier, [1, 2, 3], true)) throw new Exception('Invalid tier');
            if (!$startDate || !$endDate) throw new Exception('start_date and end_date are required');
            if ($startDate > $endDate) throw new Exception('start_date cannot be after end_date');

            // Only someone who can currently act on this tier may delegate
            // it away (can't delegate authority you don't have).
            if (!canApproveRequisitionTier($pdo, $tier)) {
                throw new Exception('You do not have approval authority for this tier, so you cannot delegate it');
            }

            $toExists = $pdo->prepare("SELECT 1 FROM employees WHERE sys_id = ? AND status = 'active' LIMIT 1");
            $toExists->execute([$toEmployee]);
            if (!$toExists->fetchColumn()) throw new Exception('Delegate employee not found or is inactive');

            $ids  = generateV2IDs($pdo, 'requisition_delegations');
            $meta = buildMetaData(null, $_SESSION['user_name'] ?? 'employee');
            $pdo->prepare("
                INSERT INTO requisition_delegations
                    (uuid, sys_id, from_employee_sys_id, to_employee_sys_id, tier, start_date, end_date, reason, status, meta_data)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?)
            ")->execute([$ids['uuid'], $ids['sys_id'], $myId, $toEmployee, $tier, $startDate, $endDate, $reason ?: null, $meta]);

            $fromName = $_SESSION['user_name'] ?? $myId;
            $toNameStmt = $pdo->prepare("SELECT name FROM employees WHERE sys_id = ? LIMIT 1");
            $toNameStmt->execute([$toEmployee]);
            $toName = $toNameStmt->fetchColumn() ?: $toEmployee;
            notifyDelegationApprovers($pdo, $ids['sys_id'], $fromName, $toName, $tier);

            ob_clean();
            echo json_encode(['status' => 'success', 'message' => 'Delegation request submitted', 'sys_id' => $ids['sys_id']]);
            break;

        // ── APPROVE (senior authority only) ────────────────────
        case 'approve':
            $sysId = trim($body['sys_id'] ?? '');
            if (!$sysId) throw new Exception('sys_id is required');

            $stmt = $pdo->prepare("SELECT * FROM requisition_delegations WHERE sys_id = ? LIMIT 1");
            $stmt->execute([$sysId]);
            $deleg = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$deleg) throw new Exception('Delegation request not found');
            if ($deleg['status'] !== 'pending') throw new Exception('Only pending delegation requests can be approved');
            if (!canApproveRequisitionDelegation($pdo, (int)$deleg['tier'])) {
                throw new Exception('You do not have senior authority over this tier\'s delegations');
            }

            $pdo->prepare("
                UPDATE requisition_delegations
                SET status = 'approved', approved_by = ?, approved_at = NOW()
                WHERE sys_id = ?
            ")->execute([$myId, $sysId]);

            notifyDelegationDecision($pdo, $deleg['from_employee_sys_id'], $sysId, 'approved');

            ob_clean();
            echo json_encode(['status' => 'success', 'message' => 'Delegation approved']);
            break;

        // ── REJECT (reason mandatory) ───────────────────────────
        case 'reject':
            $sysId  = trim($body['sys_id'] ?? '');
            $reason = trim($body['rejection_reason'] ?? '');
            if (!$sysId) throw new Exception('sys_id is required');
            if (!$reason) throw new Exception('Rejection reason is required');

            $stmt = $pdo->prepare("SELECT * FROM requisition_delegations WHERE sys_id = ? LIMIT 1");
            $stmt->execute([$sysId]);
            $deleg = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$deleg) throw new Exception('Delegation request not found');
            if ($deleg['status'] !== 'pending') throw new Exception('Only pending delegation requests can be rejected');
            if (!canApproveRequisitionDelegation($pdo, (int)$deleg['tier'])) {
                throw new Exception('You do not have senior authority over this tier\'s delegations');
            }

            $pdo->prepare("
                UPDATE requisition_delegations
                SET status = 'rejected', rejection_reason = ?, approved_by = ?, approved_at = NOW()
                WHERE sys_id = ?
            ")->execute([$reason, $myId, $sysId]);

            notifyDelegationDecision($pdo, $deleg['from_employee_sys_id'], $sysId, 'rejected', $reason);

            ob_clean();
            echo json_encode(['status' => 'success', 'message' => 'Delegation rejected']);
            break;

        // ── REVOKE (original requester cancels early) ──────────
        case 'revoke':
            $sysId = trim($body['sys_id'] ?? '');
            if (!$sysId) throw new Exception('sys_id is required');

            $stmt = $pdo->prepare("SELECT * FROM requisition_delegations WHERE sys_id = ? AND from_employee_sys_id = ? LIMIT 1");
            $stmt->execute([$sysId, $myId]);
            $deleg = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$deleg) throw new Exception('Delegation not found');
            if (!in_array($deleg['status'], ['pending', 'approved'], true)) {
                throw new Exception('This delegation cannot be revoked');
            }

            $pdo->prepare("UPDATE requisition_delegations SET status = 'revoked' WHERE sys_id = ?")->execute([$sysId]);

            ob_clean();
            echo json_encode(['status' => 'success', 'message' => 'Delegation revoked']);
            break;

        default:
            throw new Exception("Unknown action: '{$action}'");
    }

} catch (Exception $e) {
    ob_clean();
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
