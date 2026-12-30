<?php
/**
 * FILE PATH: /api/document-requests/endpoints.php
 * F1 — Employee Document Request System (employee-facing side).
 *
 * GET  ?action=my_requests              -> list the logged-in employee's own requests
 * GET  ?action=templates                -> list active document types + their validity info
 *                                           (so the request form can show "valid until X" etc)
 * POST action=submit                    -> create a new pending request
 *
 * HR/approval actions (approve/reject/upload-scan) live in
 * api/document-requests/hr-endpoints.php, not here -- kept separate so this
 * file's only guard is "must be logged in", no HR permission needed, since
 * every employee must be able to request their own documents.
 */

ob_start();
session_start();
date_default_timezone_set('Asia/Dhaka');

require_once '../../server/api_bootstrap.php';
require_once '../../server/db_connection.php';
require_once '../../server/sys_id_generator_v2.php';
require_once '../../server/generate_meta_data.php';
require_once '../../server/document_request_notify.php';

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

// Every document type this feature currently supports. Kept here (not just
// in the DB) so submit-validation doesn't depend on the templates table
// having been seeded correctly.
const VALID_DOC_TYPES = ['noc', 'salary_certificate', 'appointment_letter', 'experience_certificate'];

try {
    switch ($action) {

        // ── MY REQUESTS ───────────────────────────────────────
        case 'my_requests':
            $stmt = $pdo->prepare("
                SELECT sys_id, document_type, request_fields, generation_mode, status,
                       scanned_file_path, rejection_reason, validity_until, approved_at, created_at
                FROM document_requests
                WHERE employee_sys_id = ?
                ORDER BY created_at DESC
            ");
            $stmt->execute([$myId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as &$r) {
                $r['request_fields'] = $r['request_fields'] ? json_decode($r['request_fields'], true) : [];
                // Download is only meaningful once approved, and for
                // generation_mode='manual' only once the signed scan has
                // actually been uploaded -- status alone isn't enough there.
                $r['can_download'] = $r['status'] === 'approved'
                    && ($r['generation_mode'] === 'system' || !empty($r['scanned_file_path']));
            }
            ob_clean();
            echo json_encode(['status' => 'success', 'data' => $rows]);
            break;

        // ── ACTIVE TEMPLATES (for building the request form) ──
        case 'templates':
            $stmt = $pdo->query("
                SELECT document_type, display_name, default_validity_days
                FROM document_request_templates
                WHERE is_active = 1
            ");
            ob_clean();
            echo json_encode(['status' => 'success', 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;

        // ── SUBMIT ────────────────────────────────────────────
        case 'submit':
            $docType = trim($body['document_type'] ?? '');
            if (!in_array($docType, VALID_DOC_TYPES, true)) {
                throw new Exception('Invalid document type');
            }

            $fields = is_array($body['fields'] ?? null) ? $body['fields'] : [];
            $mode   = ($body['generation_mode'] ?? 'system') === 'manual' ? 'manual' : 'system';

            // Per-type required-field validation. Deliberately minimal here
            // (not a full form-schema engine) -- just enough that a
            // malformed/empty NOC request can't silently create a blank
            // document later.
            if ($docType === 'noc') {
                $purpose = trim($fields['purpose'] ?? '');
                if (!$purpose) throw new Exception('NOC requires a purpose');
                if ($purpose !== 'resigned') {
                    if (empty($fields['date_from']) || empty($fields['date_to'])) {
                        throw new Exception('NOC requires a date range (date_from/date_to) unless purpose is "resigned"');
                    }
                    if ($fields['date_from'] > $fields['date_to']) {
                        throw new Exception('date_from cannot be after date_to');
                    }
                }
            }
            if ($docType === 'appointment_letter') {
                $letterType = $fields['letter_type'] ?? 'permanent';
                if (!in_array($letterType, ['permanent', 'probationary', 'intern'], true)) {
                    throw new Exception('Invalid letter_type');
                }
            }

            // ---- Validity-window block: does the employee already have a
            // currently-valid, previously-approved document of this exact
            // type? If so, hard-block the new request (not just a warning).
            $validityCheck = $pdo->prepare("
                SELECT sys_id, validity_until FROM document_requests
                WHERE employee_sys_id = ? AND document_type = ? AND status = 'approved'
                  AND validity_until IS NOT NULL AND validity_until >= CURDATE()
                ORDER BY validity_until DESC LIMIT 1
            ");
            $validityCheck->execute([$myId, $docType]);
            $stillValid = $validityCheck->fetch(PDO::FETCH_ASSOC);
            if ($stillValid) {
                throw new Exception(
                    "You already have a valid {$docType} (sys_id {$stillValid['sys_id']}) " .
                    "until {$stillValid['validity_until']}. You cannot request another until it expires."
                );
            }

            // ---- 15-day cooldown: only counts from the employee's own
            // *approved* requests of this type (per user's explicit
            // decision -- a rejected request doesn't start the clock, so
            // the employee can immediately try again after a rejection).
            $cooldownCheck = $pdo->prepare("
                SELECT sys_id, created_at FROM document_requests
                WHERE employee_sys_id = ? AND document_type = ? AND status = 'approved'
                  AND created_at >= (NOW() - INTERVAL 15 DAY)
                ORDER BY created_at DESC LIMIT 1
            ");
            $cooldownCheck->execute([$myId, $docType]);
            $onCooldown = $cooldownCheck->fetch(PDO::FETCH_ASSOC);
            if ($onCooldown) {
                throw new Exception(
                    "You requested this document type recently (approved on {$onCooldown['created_at']}). " .
                    "Please wait 15 days between requests of the same type."
                );
            }

            $ids = generateV2IDs($pdo, 'document_requests');
            $meta = buildMetaData(null, $_SESSION['user_name'] ?? 'employee');

            $stmt = $pdo->prepare("
                INSERT INTO document_requests
                    (uuid, sys_id, employee_sys_id, document_type, request_fields, generation_mode, status, meta_data)
                VALUES (?, ?, ?, ?, ?, ?, 'pending', ?)
            ");
            $stmt->execute([
                $ids['uuid'], $ids['sys_id'], $myId, $docType,
                json_encode($fields, JSON_UNESCAPED_UNICODE), $mode, $meta
            ]);

            // Notify every HR holder (hr_docs_generate permission) that a
            // new request needs review. Uses the existing notifications
            // table/pattern (same one api/leads/assign.php uses) -- see
            // server/document_request_notify.php.
            $empNameStmt = $pdo->prepare("SELECT name FROM employees WHERE sys_id = ? LIMIT 1");
            $empNameStmt->execute([$myId]);
            $employeeName = $empNameStmt->fetchColumn() ?: $myId;
            notifyHrOfNewDocumentRequest($pdo, $ids['sys_id'], $employeeName, $docType);

            ob_clean();
            echo json_encode([
                'status'  => 'success',
                'message' => 'Request submitted successfully',
                'sys_id'  => $ids['sys_id'],
            ]);
            break;

        default:
            throw new Exception("Unknown action: '{$action}'");
    }

} catch (Exception $e) {
    ob_clean();
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
