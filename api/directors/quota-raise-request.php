<?php
// PATH: /api/directors/quota-raise-request.php
//
// POST { action: 'submit', director_id, requested_amount, note? }
//   -> Called from a director's own profile when they click "Extra
//      Contribution" -> "Request quota raise". Creates a pending request
//      row. Does NOT change the quota by itself — an admin must approve.
//
// GET  -> lists pending (and optionally all) requests, for the admin's
//         request inbox.
//
// POST { action: 'approve', request_sys_id }
//   -> Super-admin only. Raises app_config.director_fixed_quota to the
//      requested amount (via the same logic quota-config.php uses),
//      marks the request approved, and leaves per-director fulfillment
//      tracking to the normal invest.php flow (each director's
//      total_investment already accumulates there; the gap between that
//      and the new quota is what the dashboard should flag as "due").
//
// POST { action: 'reject', request_sys_id, reason? }
//   -> Super-admin only. Marks the request rejected.
//
// NOTE: this file assumes a `director_quota_raise_requests` table:
//   CREATE TABLE director_quota_raise_requests (
//     id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
//     uuid CHAR(36) NOT NULL,
//     sys_id VARCHAR(20) NOT NULL,
//     director_sys_id VARCHAR(16) NOT NULL,
//     director_name VARCHAR(255) DEFAULT NULL,
//     current_quota DECIMAL(18,2) NOT NULL,
//     requested_amount DECIMAL(18,2) NOT NULL,
//     note VARCHAR(500) DEFAULT NULL,
//     status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
//     decided_by VARCHAR(255) DEFAULT NULL,
//     decided_at DATETIME DEFAULT NULL,
//     reject_reason VARCHAR(500) DEFAULT NULL,
//     meta_data LONGTEXT DEFAULT NULL,
//     created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
//   ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
// This table does not exist yet on the server — run that DDL once before
// this endpoint is used.

session_start();

require_once '../../server/db_connection.php';
require_once '../../server/permissions.php';
require_once '../../server/director-calculation.php';
require '../../server/uuid_with_system_id_generator.php';
require '../../server/generate_meta_data.php';

jsonHeaders();

$db    = $pdo;
$actor = $_SESSION['user_name'] ?? 'system';

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        // Admin inbox: list requests. role='0' (super-admin) only.
        if ((string)($_SESSION['role'] ?? '') !== '0') {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Only a super-admin can view quota raise requests.']);
            exit;
        }

        $status = trim($_GET['status'] ?? 'pending'); // 'pending' | 'all'
        if ($status === 'all') {
            $rows = $db->query("
                SELECT * FROM director_quota_raise_requests ORDER BY created_at DESC
            ")->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $stmt = $db->prepare("
                SELECT * FROM director_quota_raise_requests WHERE status = 'pending' ORDER BY created_at ASC
            ");
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        sendSuccess(['requests' => $rows]);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') sendError('Method not allowed', 405);

    $input  = json_decode(file_get_contents('php://input'), true);
    if (!$input) sendError('Invalid JSON body');

    $action = trim($input['action'] ?? '');

    if ($action === 'submit') {
        $directorId = trim($input['director_id'] ?? '');
        $requested  = (float)($input['requested_amount'] ?? 0);
        $note       = trim($input['note'] ?? '');

        if (!$directorId) sendError('director_id is required');
        if ($requested <= 0) sendError('requested_amount must be greater than 0');

        $dirStmt = $db->prepare("SELECT sys_id, name FROM directors WHERE sys_id = ? AND status = 'active' LIMIT 1");
        $dirStmt->execute([$directorId]);
        $director = $dirStmt->fetch(PDO::FETCH_ASSOC);
        if (!$director) sendError('Active director not found', 404);

        $currentQuota = getDirectorQuota();
        if ($requested <= $currentQuota) {
            sendError("Requested amount must exceed the current quota (BDT " . number_format($currentQuota, 2) . ")");
        }

        $ids  = generateIDs('director_quota_raise_requests');
        $meta = buildMetaData(null, $actor);

        $db->prepare("
            INSERT INTO director_quota_raise_requests
                (uuid, sys_id, director_sys_id, director_name, current_quota, requested_amount, note, status, meta_data)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'pending', ?)
        ")->execute([
            $ids['uuid'], $ids['sys_id'],
            $director['sys_id'], $director['name'],
            $currentQuota, $requested, $note,
            json_encode($meta),
        ]);

        sendSuccess([
            'request_sys_id' => $ids['sys_id'],
            'message'        => 'Your request to raise the director quota has been sent to the admin for review.',
        ], 201);

    } elseif ($action === 'approve') {
        if ((string)($_SESSION['role'] ?? '') !== '0') {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Only a super-admin can approve this.']);
            exit;
        }

        $reqSysId = trim($input['request_sys_id'] ?? '');
        if (!$reqSysId) sendError('request_sys_id is required');

        $reqStmt = $db->prepare("SELECT * FROM director_quota_raise_requests WHERE sys_id = ? AND status = 'pending' LIMIT 1");
        $reqStmt->execute([$reqSysId]);
        $req = $reqStmt->fetch(PDO::FETCH_ASSOC);
        if (!$req) sendError('Pending request not found', 404);

        $newQuota = (float)$req['requested_amount'];

        $db->beginTransaction();

        // Raise the quota (same upsert logic as quota-config.php).
        $existing = $db->prepare("SELECT 1 FROM app_config WHERE `key` = 'director_fixed_quota' LIMIT 1");
        $existing->execute();
        if ($existing->fetchColumn()) {
            $db->prepare("UPDATE app_config SET `value` = ?, updated_by = ?, updated_at = NOW() WHERE `key` = 'director_fixed_quota'")
               ->execute([(string)$newQuota, $actor]);
        } else {
            $db->prepare("INSERT INTO app_config (`key`, `value`, label, updated_by, updated_at) VALUES ('director_fixed_quota', ?, 'Director Fixed Investment Quota (BDT)', ?, NOW())")
               ->execute([(string)$newQuota, $actor]);
        }

        $db->prepare("
            UPDATE director_quota_raise_requests
            SET status = 'approved', decided_by = ?, decided_at = NOW()
            WHERE sys_id = ?
        ")->execute([$actor, $reqSysId]);

        $db->commit();

        // NOTE: ownership_percent is unaffected (still headcount-based,
        // see calcOwnership()). What changes is simply the target each
        // director's total_investment is now expected to reach — the
        // per-director dashboard should compare total_investment against
        // the new quota and flag the shortfall as "payment due", using
        // the normal invest.php flow for them to catch up.
        sendSuccess([
            'new_quota' => $newQuota,
            'message'   => 'Quota raised to BDT ' . number_format($newQuota, 2) . '. Directors below this amount will show as having a pending contribution.',
        ]);

    } elseif ($action === 'reject') {
        if ((string)($_SESSION['role'] ?? '') !== '0') {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Only a super-admin can reject this.']);
            exit;
        }

        $reqSysId = trim($input['request_sys_id'] ?? '');
        $reason   = trim($input['reason'] ?? '');
        if (!$reqSysId) sendError('request_sys_id is required');

        $db->prepare("
            UPDATE director_quota_raise_requests
            SET status = 'rejected', decided_by = ?, decided_at = NOW(), reject_reason = ?
            WHERE sys_id = ? AND status = 'pending'
        ")->execute([$actor, $reason, $reqSysId]);

        sendSuccess(['message' => 'Request rejected.']);

    } else {
        sendError("action must be 'submit', 'approve', or 'reject'");
    }

} catch (Exception $e) {
    if ($db->inTransaction()) $db->rollBack();
    sendError('Request failed: ' . $e->getMessage(), 500);
}
