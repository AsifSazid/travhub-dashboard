<?php
/**
 * FILE PATH: api/travelers/update-basic.php
 * Update basic traveler info fields (address, phone, email, personal_info, family_info, employment_info)
 * Called from ww-visa Applicant Info "Save Info" — with audit note.
 *
 * POST JSON:
 *   sys_id, address, phone, email,
 *   personal_info, family_info, employment_info,
 *   audit_note (string — recorded in meta_data.audit_log)
 */

require_once '../../server/api_bootstrap.php';
// (2026-12-22, Issue #5 fix) no login check existed on this endpoint before.
requireApiLogin();
require_once '../../server/db_connection.php';
require_once '../../server/generate_meta_data.php';
// (2026-12-26, Issue #12) unify audit logging with update.php/update_info.php
// via buildMetaData() instead of the ad-hoc meta_data.audit_log[] format,
// and route personal/family/employment merges through the shared
// field-history logger — see server/info_merge.php.
require_once '../../server/info_merge.php';
header('Content-Type: application/json');

function ubErr(string $msg): never {
    echo json_encode(['status' => 'error', 'message' => $msg]);
    exit;
}

try {
    $body   = json_decode(file_get_contents('php://input'), true) ?? [];
    $action = $body['action'] ?? '';

    if ($action !== 'update_basic') ubErr('Invalid action');

    $sysId = trim($body['sys_id'] ?? '');
    if (!$sysId) ubErr('sys_id required');

    // Fetch existing
    $stmt = $pdo->prepare("SELECT sys_id, meta_data FROM travelers WHERE sys_id = ? LIMIT 1");
    $stmt->execute([$sysId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) ubErr('Traveler not found');

    // (2026-12-26, Issue #12) replaced the ad-hoc meta_data.audit_log[]
    // free-text array with the same buildMetaData() helper that
    // update.php/update_info.php use, so every writer of travelers.meta_data
    // produces the same {created_by_date, updated_by_date[]} shape instead
    // of three mutually-inconsistent formats. The audit_note (if given) is
    // still recorded — as a field-history row on a synthetic 'note' path —
    // so it isn't lost.
    $auditNote = trim($body['audit_note'] ?? '');
    if ($auditNote) {
        recordFieldHistory(
            $pdo, $sysId, 'meta_data', 'audit_note',
            null, $auditNote, 'update', 'manual_form',
            null, null, $_SESSION['user_name'] ?? 'system'
        );
    }

    $metaDataJson = buildMetaData($row['meta_data'] ?? null, $_SESSION['user_name'] ?? 'system');

    // Build update fields
    $updates = ['meta_data = ?'];
    $params  = [$metaDataJson];

    if (!empty($body['address'])) {
        $updates[] = 'address = ?';
        $params[]  = $body['address'];
    }
    if (!empty($body['phone'])) {
        $updates[] = 'phone = ?';
        $params[]  = $body['phone'];
    }
    if (!empty($body['email'])) {
        $updates[] = 'email = ?';
        $params[]  = $body['email'];
    }
    // (2026-12-23, Issue #22 fix) আগে এই ৩ জায়গায় $pdo->query(... $pdo->quote($sysId) ...)
    // ব্যবহার হতো — technically safe (quote() দিয়ে escape করা হতো বলে), কিন্তু
    // placeholder-ভিত্তিক prepared statement-এর style থেকে inconsistent এবং
    // ঝুঁকিপূর্ণ pattern (ভবিষ্যতে কেউ quote() বাদ দিয়ে দিলে SQL injection হয়ে
    // যাবে)। এখন বাকি ফাইলের মতোই placeholder দিয়ে prepared statement।
    if (!empty($body['personal_info'])) {
        $stmt = $pdo->prepare("SELECT personal_info FROM travelers WHERE sys_id = ?");
        $stmt->execute([$sysId]);
        $existing = json_decode($stmt->fetchColumn() ?: '{}', true) ?: [];
        $incoming = json_decode($body['personal_info'], true) ?: [];
        diffAndClassifyBatch(
            $pdo, $sysId, 'personal_info', flattenAssoc($existing), flattenAssoc($incoming),
            'manual_form', null, null, null, $_SESSION['user_name'] ?? 'system'
        );
        $merged = array_merge($existing, $incoming);
        $updates[] = 'personal_info = ?';
        $params[]  = json_encode($merged, JSON_UNESCAPED_UNICODE);
    }
    if (!empty($body['family_info'])) {
        $stmt = $pdo->prepare("SELECT family_info FROM travelers WHERE sys_id = ?");
        $stmt->execute([$sysId]);
        $existing = json_decode($stmt->fetchColumn() ?: '{}', true) ?: [];
        $incoming = json_decode($body['family_info'], true) ?: [];
        diffAndClassifyBatch(
            $pdo, $sysId, 'family_info', flattenAssoc($existing), flattenAssoc($incoming),
            'manual_form', null, null, null, $_SESSION['user_name'] ?? 'system'
        );
        $merged = array_merge($existing, $incoming);
        $updates[] = 'family_info = ?';
        $params[]  = json_encode($merged, JSON_UNESCAPED_UNICODE);
    }
    if (!empty($body['employment_info'])) {
        $stmt = $pdo->prepare("SELECT employment_info FROM travelers WHERE sys_id = ?");
        $stmt->execute([$sysId]);
        $existing = json_decode($stmt->fetchColumn() ?: '{}', true) ?: [];
        $incoming = json_decode($body['employment_info'], true) ?: [];
        diffAndClassifyBatch(
            $pdo, $sysId, 'employment_info', flattenAssoc($existing), flattenAssoc($incoming),
            'manual_form', null, null, null, $_SESSION['user_name'] ?? 'system'
        );
        $merged = array_merge($existing, $incoming);
        $updates[] = 'employment_info = ?';
        $params[]  = json_encode($merged, JSON_UNESCAPED_UNICODE);
    }

    $params[] = $sysId;
    $sql = "UPDATE travelers SET " . implode(', ', $updates) . " WHERE sys_id = ?";
    $pdo->prepare($sql)->execute($params);

    echo json_encode(['status' => 'success', 'message' => 'Traveler profile updated']);

} catch (Throwable $e) {
    ubErr($e->getMessage());
}