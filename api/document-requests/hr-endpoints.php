<?php
/**
 * FILE PATH: /api/document-requests/hr-endpoints.php
 * F1 — Employee Document Request System (HR-facing side).
 *
 * GET  ?action=list                 -> all requests (HR queue), newest first
 * POST action=approve               -> approve a pending request
 * POST action=reject                -> reject a pending request (reason mandatory)
 * POST action=upload-scan           -> (multipart) attach the signed/sealed
 *                                       scan for a manual-mode request that's
 *                                       already been approved
 *
 * Gated to hr_docs_generate (same permission key the existing
 * generate-noc.php/generate-appointment-letter.php/generate-salary-
 * certificate.php already use) -- consistent with "whoever can generate HR
 * documents today can approve requests for them."
 */

ob_start();
session_start();
date_default_timezone_set('Asia/Dhaka');

require_once '../../server/api_bootstrap.php';
require_once '../../server/db_connection.php';
require_once '../../server/hrm_permissions.php';
require_once '../../server/upload_safety.php';
require_once '../../server/document_request_notify.php';

header('Content-Type: application/json; charset=utf-8');

requireHrm($pdo, 'hr_docs_generate', true);

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

$body = [];
if ($method === 'POST' && $action !== 'upload-scan') {
    $raw  = file_get_contents('php://input');
    $body = json_decode($raw, true) ?? [];
    if (empty($action)) $action = $body['action'] ?? '';
} elseif ($method === 'POST') {
    // upload-scan is multipart/form-data (file upload), action comes via $_POST
    if (empty($action)) $action = $_POST['action'] ?? '';
    $body = $_POST;
}

try {
    switch ($action) {

        // ── LIST (HR QUEUE) ───────────────────────────────────
        case 'list':
            $statusFilter = $_GET['status'] ?? '';
            $sql = "
                SELECT dr.sys_id, dr.employee_sys_id, e.name AS employee_name,
                       dr.document_type, dr.request_fields, dr.generation_mode,
                       dr.status, dr.scanned_file_path, dr.rejection_reason,
                       dr.validity_until, dr.approved_by, dr.approved_at, dr.created_at
                FROM document_requests dr
                LEFT JOIN employees e ON e.sys_id = dr.employee_sys_id
            ";
            $params = [];
            if (in_array($statusFilter, ['pending', 'approved', 'rejected'], true)) {
                $sql .= " WHERE dr.status = ?";
                $params[] = $statusFilter;
            }
            $sql .= " ORDER BY dr.created_at DESC";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as &$r) {
                $r['request_fields'] = $r['request_fields'] ? json_decode($r['request_fields'], true) : [];
            }
            ob_clean();
            echo json_encode(['status' => 'success', 'data' => $rows]);
            break;

        // ── APPROVE ───────────────────────────────────────────
        case 'approve':
            $sysId = trim($body['sys_id'] ?? '');
            if (!$sysId) throw new Exception('sys_id is required');

            $stmt = $pdo->prepare("SELECT * FROM document_requests WHERE sys_id = ? LIMIT 1");
            $stmt->execute([$sysId]);
            $req = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$req) throw new Exception('Request not found');
            if ($req['status'] !== 'pending') throw new Exception('Only pending requests can be approved');

            $fields = $req['request_fields'] ? json_decode($req['request_fields'], true) : [];

            // Compute validity_until:
            // - NOC: employee's own requested date_to (open-ended if purpose
            //   was 'resigned' or no date range was given -- nothing to
            //   enforce a window against in that case).
            // - Everything else: today + the type's default_validity_days
            //   from document_request_templates (NULL if not configured,
            //   meaning no enforced window for that type either).
            $validityUntil = null;
            if ($req['document_type'] === 'noc') {
                $validityUntil = $fields['date_to'] ?? null;
            } else {
                $tplStmt = $pdo->prepare("SELECT default_validity_days FROM document_request_templates WHERE document_type = ? LIMIT 1");
                $tplStmt->execute([$req['document_type']]);
                $days = $tplStmt->fetchColumn();
                if ($days !== false && $days !== null) {
                    $validityUntil = date('Y-m-d', strtotime("+{$days} days"));
                }
            }

            $approverId = $_SESSION['user_id'] ?? $_SESSION['user_name'] ?? 'hr';

            $pdo->prepare("
                UPDATE document_requests
                SET status = 'approved', approved_by = ?, approved_at = NOW(), validity_until = ?
                WHERE sys_id = ?
            ")->execute([$approverId, $validityUntil, $sysId]);

            notifyEmployeeOfDocumentRequestDecision($pdo, $req['employee_sys_id'], $sysId, $req['document_type'], 'approved');

            ob_clean();
            echo json_encode([
                'status' => 'success',
                'message' => $req['generation_mode'] === 'manual'
                    ? 'Approved. Please print, sign/seal, then upload the scanned copy for the employee to download.'
                    : 'Approved. Employee can now download the document.',
            ]);
            break;

        // ── REJECT ────────────────────────────────────────────
        case 'reject':
            $sysId  = trim($body['sys_id'] ?? '');
            $reason = trim($body['rejection_reason'] ?? '');
            if (!$sysId) throw new Exception('sys_id is required');
            // Mandatory rejection reason, per user's explicit decision --
            // not optional free text that can be skipped.
            if ($reason === '') throw new Exception('A rejection reason is required');

            $stmt = $pdo->prepare("SELECT * FROM document_requests WHERE sys_id = ? LIMIT 1");
            $stmt->execute([$sysId]);
            $req = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$req) throw new Exception('Request not found');
            if ($req['status'] !== 'pending') throw new Exception('Only pending requests can be rejected');

            $pdo->prepare("
                UPDATE document_requests SET status = 'rejected', rejection_reason = ? WHERE sys_id = ?
            ")->execute([$reason, $sysId]);

            notifyEmployeeOfDocumentRequestDecision($pdo, $req['employee_sys_id'], $sysId, $req['document_type'], 'rejected', $reason);

            ob_clean();
            echo json_encode(['status' => 'success', 'message' => 'Request rejected']);
            break;

        // ── UPLOAD SIGNED SCAN (manual mode only) ─────────────
        case 'upload-scan':
            $sysId = trim($_POST['sys_id'] ?? '');
            if (!$sysId) throw new Exception('sys_id is required');

            $stmt = $pdo->prepare("SELECT * FROM document_requests WHERE sys_id = ? LIMIT 1");
            $stmt->execute([$sysId]);
            $req = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$req) throw new Exception('Request not found');
            if ($req['generation_mode'] !== 'manual') throw new Exception('This request is not in manual mode');
            if ($req['status'] !== 'approved') throw new Exception('Approve the request before uploading the signed scan');

            if (empty($_FILES['scan']) || $_FILES['scan']['error'] !== UPLOAD_ERR_OK) {
                throw new Exception('No file uploaded or upload failed');
            }

            $ext = strtolower(pathinfo($_FILES['scan']['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true)) {
                throw new Exception('Only PDF, JPG or PNG scans are accepted');
            }

            $check = verifyFileContentMatchesExtension($_FILES['scan']['tmp_name'], $ext);
            if (!$check['ok']) {
                throw new Exception('File content does not match its extension: ' . ($check['reason'] ?? 'unrecognized content'));
            }

            if ($_FILES['scan']['size'] > 10 * 1024 * 1024) {
                throw new Exception('File too large (max 10MB)');
            }

            $destDir = __DIR__ . '/../../uploads/document-requests';
            if (!file_exists($destDir)) mkdir($destDir, 0777, true);

            $destName = $sysId . '_signed.' . $ext;
            $destPath = $destDir . '/' . $destName;
            if (!move_uploaded_file($_FILES['scan']['tmp_name'], $destPath)) {
                throw new Exception('Failed to save uploaded file');
            }

            $relativePath = 'uploads/document-requests/' . $destName;
            $pdo->prepare("UPDATE document_requests SET scanned_file_path = ? WHERE sys_id = ?")
                ->execute([$relativePath, $sysId]);

            ob_clean();
            echo json_encode(['status' => 'success', 'message' => 'Signed scan uploaded. Employee can now download it.']);
            break;

        default:
            throw new Exception("Unknown action: '{$action}'");
    }

} catch (Exception $e) {
    ob_clean();
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
