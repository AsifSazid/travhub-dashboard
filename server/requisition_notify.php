<?php
/**
 * FILE PATH: /server/requisition_notify.php
 * F2 Phase 2 — proactive notification helper for the Asset/Requisition
 * Request System, following the exact same existing `notifications`
 * table/pattern F1 already uses (see server/document_request_notify.php)
 * -- no new notification system, no new bell/UI.
 */

require_once __DIR__ . '/sys_id_generator_v2.php';
require_once __DIR__ . '/generate_meta_data.php';
require_once __DIR__ . '/requisition_permissions.php';

/**
 * Every employee who may currently act on approvals for the given tier:
 * explicit permission holders + anyone covering it via an active,
 * approved delegation (Phase 2). Shared by every "notify the approver(s)
 * of this tier" notification below.
 */
function requisitionTierRecipients(PDO $pdo, int $tier): array
{
    $permKey = REQUISITION_TIER_PERMISSIONS[$tier] ?? null;
    if (!$permKey) return [];

    $holders = $pdo->prepare("
        SELECT DISTINCT employee_sys_id FROM employee_permissions
        WHERE permission_key = ? AND revoked_at IS NULL
    ");
    $holders->execute([$permKey]);
    $recipients = $holders->fetchAll(PDO::FETCH_COLUMN);

    $delegates = $pdo->prepare("
        SELECT DISTINCT to_employee_sys_id FROM requisition_delegations
        WHERE tier = ? AND status = 'approved' AND CURDATE() BETWEEN start_date AND end_date
    ");
    $delegates->execute([$tier]);
    return array_values(array_unique(array_merge($recipients, $delegates->fetchAll(PDO::FETCH_COLUMN))));
}

/**
 * Notify every employee holding approval authority for the requisition's
 * tier (explicit permission holders -- delegates are notified too, since
 * hasActiveRequisitionDelegation() checks are per-employee the same way).
 */
function notifyApproversOfNewRequisition(PDO $pdo, string $requisitionSysId, string $employeeName, int $tier, float $estimatedCost): void
{
    $recipients = requisitionTierRecipients($pdo, $tier);
    if (!$recipients) return;

    $tierLabel = ['', 'Tier 1 (HR)', 'Tier 2 (MD)', 'Tier 3 (Directors)'][$tier] ?? "Tier {$tier}";
    $title = "New requisition pending: {$tierLabel}";
    $body  = "{$employeeName} requested an item (৳" . number_format($estimatedCost, 2) . ", {$requisitionSysId}). Review it in the requisition approval queue.";
    $link  = 'requisition-approvals.php?sys_id=' . urlencode($requisitionSysId);

    foreach ($recipients as $empSysId) {
        $ids  = generateV2IDs($pdo, 'notifications');
        $meta = buildMetaData(null, 'system');
        $pdo->prepare("
            INSERT INTO notifications
                (uuid, sys_id, recipient_type, department_sys_id, user_sys_id, type, title, body, work_sys_id, task_sys_id, service_work_sys_id, link, is_read, meta_data)
            VALUES (?, ?, 'user', NULL, ?, 'requisition_submitted', ?, ?, NULL, NULL, NULL, ?, 0, ?)
        ")->execute([$ids['uuid'], $ids['sys_id'], $empSysId, $title, $body, $link, $meta]);
    }
}

/**
 * SLA-aging proactive notification (F2 follow-up, 2027-01-02): notify
 * the tier's approver(s) that a requisition has crossed its SLA
 * threshold. Called from the requisition-sla-tick.php cron job, never
 * directly from a request-handling endpoint. Cadence (first notify on
 * crossing, re-notify every 7 days while still stale) is enforced by
 * the caller via requisitions.sla_last_notified_at -- this function
 * just sends one notification each time it's called.
 */
function notifyApproversOfStaleRequisition(PDO $pdo, string $requisitionSysId, string $itemName, int $tier, int $daysPending): void
{
    $recipients = requisitionTierRecipients($pdo, $tier);
    if (!$recipients) return;

    $tierLabel = ['', 'Tier 1 (HR)', 'Tier 2 (MD)', 'Tier 3 (Directors)'][$tier] ?? "Tier {$tier}";
    $title = "Requisition overdue for review: {$tierLabel}";
    $body  = "{$itemName} ({$requisitionSysId}) has been pending {$daysPending} day(s), past its SLA. Please review it.";
    $link  = 'requisition-approvals.php?sys_id=' . urlencode($requisitionSysId);

    foreach ($recipients as $empSysId) {
        $ids  = generateV2IDs($pdo, 'notifications');
        $meta = buildMetaData(null, 'system');
        $pdo->prepare("
            INSERT INTO notifications
                (uuid, sys_id, recipient_type, department_sys_id, user_sys_id, type, title, body, work_sys_id, task_sys_id, service_work_sys_id, link, is_read, meta_data)
            VALUES (?, ?, 'user', NULL, ?, 'requisition_sla_overdue', ?, ?, NULL, NULL, NULL, ?, 0, ?)
        ")->execute([$ids['uuid'], $ids['sys_id'], $empSysId, $title, $body, $link, $meta]);
    }
}

/**
 * Notify the requester that their requisition was approved or rejected.
 */
function notifyEmployeeOfRequisitionDecision(PDO $pdo, string $employeeSysId, string $requisitionSysId, string $itemName, string $status, ?string $rejectionReason = null): void
{
    if ($status === 'approved') {
        $title = "Your requisition was approved";
        $body  = "Your requisition for {$itemName} ({$requisitionSysId}) has been approved.";
    } else {
        $title = "Your requisition was rejected";
        $body  = "Your requisition for {$itemName} ({$requisitionSysId}) was rejected" .
                 ($rejectionReason ? ": {$rejectionReason}" : '.');
    }
    $link = 'requisitions.php?sys_id=' . urlencode($requisitionSysId);

    $ids  = generateV2IDs($pdo, 'notifications');
    $meta = buildMetaData(null, 'system');
    $type = $status === 'approved' ? 'requisition_approved' : 'requisition_rejected';

    $pdo->prepare("
        INSERT INTO notifications
            (uuid, sys_id, recipient_type, department_sys_id, user_sys_id, type, title, body, work_sys_id, task_sys_id, service_work_sys_id, link, is_read, meta_data)
        VALUES (?, ?, 'user', NULL, ?, ?, ?, ?, NULL, NULL, NULL, ?, 0, ?)
    ")->execute([$ids['uuid'], $ids['sys_id'], $employeeSysId, $type, $title, $body, $link, $meta]);
}

/**
 * Notify a new comment was posted on a requisition's thread -- every
 * other participant (the requester + anyone who has already commented)
 * except the commenter themselves, so the discussion stays visible
 * without needing everyone to keep refreshing the page.
 */
function notifyRequisitionCommentParticipants(PDO $pdo, string $requisitionSysId, string $commenterSysId, string $commenterName): void
{
    $stmt = $pdo->prepare("
        SELECT employee_sys_id FROM requisitions WHERE sys_id = ? LIMIT 1
    ");
    $stmt->execute([$requisitionSysId]);
    $requesterSysId = $stmt->fetchColumn();

    $participants = $pdo->prepare("
        SELECT DISTINCT employee_sys_id FROM requisition_comments WHERE requisition_sys_id = ?
    ");
    $participants->execute([$requisitionSysId]);
    $recipients = $participants->fetchAll(PDO::FETCH_COLUMN);
    if ($requesterSysId) $recipients[] = $requesterSysId;

    $recipients = array_unique(array_diff($recipients, [$commenterSysId]));
    if (!$recipients) return;

    $title = "New comment on a requisition";
    $body  = "{$commenterName} commented on requisition {$requisitionSysId}.";
    $link  = 'requisitions.php?sys_id=' . urlencode($requisitionSysId);

    foreach ($recipients as $empSysId) {
        $ids  = generateV2IDs($pdo, 'notifications');
        $meta = buildMetaData(null, 'system');
        $pdo->prepare("
            INSERT INTO notifications
                (uuid, sys_id, recipient_type, department_sys_id, user_sys_id, type, title, body, work_sys_id, task_sys_id, service_work_sys_id, link, is_read, meta_data)
            VALUES (?, ?, 'user', NULL, ?, 'requisition_comment', ?, ?, NULL, NULL, NULL, ?, 0, ?)
        ")->execute([$ids['uuid'], $ids['sys_id'], $empSysId, $title, $body, $link, $meta]);
    }
}

/**
 * Notify the senior authority holders (per
 * requisitionDelegationApproverTier()) that a delegation request needs
 * their approval.
 */
function notifyDelegationApprovers(PDO $pdo, string $delegationSysId, string $fromName, string $toName, int $tier): void
{
    $approverTier = requisitionDelegationApproverTier($tier);
    $permKey = REQUISITION_TIER_PERMISSIONS[$approverTier] ?? null;
    if (!$permKey) return;

    $holders = $pdo->prepare("
        SELECT DISTINCT employee_sys_id FROM employee_permissions
        WHERE permission_key = ? AND revoked_at IS NULL
    ");
    $holders->execute([$permKey]);
    $recipients = $holders->fetchAll(PDO::FETCH_COLUMN);
    if (!$recipients) return;

    $title = "Delegation request needs your approval";
    $body  = "{$fromName} requested {$toName} cover their Tier {$tier} approvals ({$delegationSysId}).";
    $link  = 'requisition-delegations.php?sys_id=' . urlencode($delegationSysId);

    foreach ($recipients as $empSysId) {
        $ids  = generateV2IDs($pdo, 'notifications');
        $meta = buildMetaData(null, 'system');
        $pdo->prepare("
            INSERT INTO notifications
                (uuid, sys_id, recipient_type, department_sys_id, user_sys_id, type, title, body, work_sys_id, task_sys_id, service_work_sys_id, link, is_read, meta_data)
            VALUES (?, ?, 'user', NULL, ?, 'requisition_delegation_requested', ?, ?, NULL, NULL, NULL, ?, 0, ?)
        ")->execute([$ids['uuid'], $ids['sys_id'], $empSysId, $title, $body, $link, $meta]);
    }
}

/**
 * Notify the requester of a delegation that it was approved or rejected.
 */
function notifyDelegationDecision(PDO $pdo, string $fromEmployeeSysId, string $delegationSysId, string $status, ?string $rejectionReason = null): void
{
    if ($status === 'approved') {
        $title = "Your delegation request was approved";
        $body  = "Your delegation request ({$delegationSysId}) has been approved.";
    } else {
        $title = "Your delegation request was rejected";
        $body  = "Your delegation request ({$delegationSysId}) was rejected" .
                 ($rejectionReason ? ": {$rejectionReason}" : '.');
    }
    $link = 'requisition-delegations.php?sys_id=' . urlencode($delegationSysId);

    $ids  = generateV2IDs($pdo, 'notifications');
    $meta = buildMetaData(null, 'system');
    $type = $status === 'approved' ? 'requisition_delegation_approved' : 'requisition_delegation_rejected';

    $pdo->prepare("
        INSERT INTO notifications
            (uuid, sys_id, recipient_type, department_sys_id, user_sys_id, type, title, body, work_sys_id, task_sys_id, service_work_sys_id, link, is_read, meta_data)
        VALUES (?, ?, 'user', NULL, ?, ?, ?, ?, NULL, NULL, NULL, ?, 0, ?)
    ")->execute([$ids['uuid'], $ids['sys_id'], $fromEmployeeSysId, $type, $title, $body, $link, $meta]);
}
