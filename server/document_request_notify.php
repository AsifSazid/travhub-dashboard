<?php
/**
 * FILE PATH: /server/document_request_notify.php
 * F1 — shared notification helper for the Employee Document Request System.
 *
 * Uses the existing, already-working `notifications` table/pattern (same
 * one api/leads/assign.php uses) -- no new notification system, no new
 * bell/UI. These just insert rows; display/read-side is already handled by
 * api/notifications/endpoints.php + the profile notifications panel.
 */

require_once __DIR__ . '/sys_id_generator_v2.php';
require_once __DIR__ . '/generate_meta_data.php';

/**
 * Notify every employee holding 'hr_docs_generate' (plus super-admins are
 * reached separately -- see note below) that a new document request needs
 * review. One row per HR holder, all recipient_type='user' (there's no
 * single "HR department" sys_id to target as recipient_type='department'
 * in this schema the way leads/works notifications use department rows,
 * so we fan out to individual HR-permission holders instead).
 */
function notifyHrOfNewDocumentRequest(PDO $pdo, string $requestSysId, string $employeeName, string $documentType): void
{
    $hrHolders = $pdo->prepare("
        SELECT DISTINCT employee_sys_id FROM employee_permissions
        WHERE permission_key = 'hr_docs_generate' AND revoked_at IS NULL
    ");
    $hrHolders->execute();
    $recipients = $hrHolders->fetchAll(PDO::FETCH_COLUMN);

    // Super-admins (role='0') always have implicit access per canAccess(),
    // but they aren't rows in employee_permissions, so they wouldn't show
    // up in the query above. We don't have a clean "all super-admins"
    // lookup here without touching the login table's role column directly,
    // and notifying every super-admin for every document request would be
    // noisy anyway -- so this intentionally only notifies explicit
    // hr_docs_generate holders. If no one holds that permission yet, the
    // request simply won't notify anyone (same blind spot the existing
    // approval gate already has -- not a new gap introduced here).
    if (!$recipients) return;

    $docLabel = str_replace('_', ' ', ucwords($documentType, '_'));
    $title = "New document request: {$docLabel}";
    $body  = "{$employeeName} requested a {$docLabel} ({$requestSysId}). Review it in the document requests queue.";
    $link  = '/pages/hr-document-requests.php?sys_id=' . urlencode($requestSysId);

    foreach ($recipients as $empSysId) {
        $ids  = generateV2IDs($pdo, 'notifications');
        $meta = buildMetaData(null, 'system');
        $pdo->prepare("
            INSERT INTO notifications
                (uuid, sys_id, recipient_type, department_sys_id, user_sys_id, type, title, body, work_sys_id, task_sys_id, service_work_sys_id, link, is_read, meta_data)
            VALUES (?, ?, 'user', NULL, ?, 'doc_request_submitted', ?, ?, NULL, NULL, NULL, ?, 0, ?)
        ")->execute([$ids['uuid'], $ids['sys_id'], $empSysId, $title, $body, $link, $meta]);
    }
}

/**
 * Notify the requesting employee that their request was approved or
 * rejected.
 */
function notifyEmployeeOfDocumentRequestDecision(PDO $pdo, string $employeeSysId, string $requestSysId, string $documentType, string $status, ?string $rejectionReason = null): void
{
    $docLabel = str_replace('_', ' ', ucwords($documentType, '_'));

    if ($status === 'approved') {
        $title = "Your {$docLabel} request was approved";
        $body  = "Your request for {$docLabel} ({$requestSysId}) has been approved. You can download it from your document requests page.";
    } else {
        $title = "Your {$docLabel} request was rejected";
        $body  = "Your request for {$docLabel} ({$requestSysId}) was rejected" .
                 ($rejectionReason ? ": {$rejectionReason}" : '.');
    }
    $link = '/pages/document-requests.php?sys_id=' . urlencode($requestSysId);

    $ids  = generateV2IDs($pdo, 'notifications');
    $meta = buildMetaData(null, 'system');
    $type = $status === 'approved' ? 'doc_request_approved' : 'doc_request_rejected';

    $pdo->prepare("
        INSERT INTO notifications
            (uuid, sys_id, recipient_type, department_sys_id, user_sys_id, type, title, body, work_sys_id, task_sys_id, service_work_sys_id, link, is_read, meta_data)
        VALUES (?, ?, 'user', NULL, ?, ?, ?, ?, NULL, NULL, NULL, ?, 0, ?)
    ")->execute([$ids['uuid'], $ids['sys_id'], $employeeSysId, $type, $title, $body, $link, $meta]);
}
