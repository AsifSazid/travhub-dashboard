<?php
/**
 * FILE PATH: api/travelers/resolve-info-conflict.php
 *
 * POST JSON: { uuid, accept: bool }
 *
 * Accept/Reject one pending conflict row (from traveler_field_history).
 * On accept, writes the new value into the live travelers.{column}
 * (passport_info / nid_info array-shaped columns get the same "current
 * entry" merge treatment as commit-documents.php / update_info.php; other
 * columns get a flat merge). On reject, nothing else happens — the old
 * value stands, and the row is marked 'rejected' for the audit trail.
 */

require_once '../../server/api_bootstrap.php';
requireApiLogin();
require_once '../../server/db_connection.php';
require_once '../../server/info_merge.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

$body   = json_decode(file_get_contents('php://input'), true) ?? [];
$uuid   = trim($body['uuid'] ?? '');
$accept = !empty($body['accept']);

if (!$uuid) {
    echo json_encode(['success' => false, 'message' => 'uuid required']);
    exit;
}

try {
    // Need traveler_sys_id up front for the subsequent travelers UPDATE —
    // resolveConflict() only returns column/field/value.
    $lookupStmt = $pdo->prepare("SELECT traveler_sys_id FROM traveler_field_history WHERE uuid = ? AND status = 'pending' LIMIT 1");
    $lookupStmt->execute([$uuid]);
    $travelerSysId = $lookupStmt->fetchColumn();

    if (!$travelerSysId) {
        echo json_encode(['success' => false, 'message' => 'Conflict not found or already resolved']);
        exit;
    }

    $resolved = resolveConflict($pdo, $uuid, $accept, $_SESSION['user_name'] ?? 'system');

    if (!$accept) {
        echo json_encode(['success' => true, 'message' => 'Conflict rejected — existing value kept']);
        exit;
    }

    if (!$resolved) {
        echo json_encode(['success' => false, 'message' => 'Could not resolve conflict']);
        exit;
    }

    $column    = $resolved['column_name'];
    $fieldPath = $resolved['field_path'];
    $newValue  = $resolved['new_value'];

    // Apply the accepted value into the live column.
    if ($column === 'passport_info' || $column === 'nid_info') {
        $stmt = $pdo->prepare("SELECT `{$column}` FROM travelers WHERE sys_id = ?");
        $stmt->execute([$travelerSysId]);
        $existing = json_decode($stmt->fetchColumn() ?: '[]', true) ?: [];

        if ($column === 'passport_info') {
            $idx = null;
            foreach ($existing as $i => $e) {
                if (($e['page_type'] ?? '') === 'current') { $idx = $i; break; }
            }
            if ($idx === null) {
                $existing[] = ['page_type' => 'current', 'doc_number' => '', 'bio_info' => []];
                $idx = count($existing) - 1;
            }
            if ($fieldPath === 'doc_number') {
                $existing[$idx]['doc_number'] = $newValue;
            } else {
                $existing[$idx]['bio_info'] = applyFlatToNested(
                    $existing[$idx]['bio_info'] ?? [], [$fieldPath => $newValue]
                );
            }
        } else { // nid_info
            if (empty($existing)) {
                $existing[] = ['page_type' => 'primary', 'doc_number' => '', 'nid_info' => []];
            }
            if ($fieldPath === 'doc_number') {
                $existing[0]['doc_number'] = $newValue;
            } else {
                $merged = applyFlatToNested(
                    $existing[0]['nid_info'] ?? ($existing[0]['bio_info'] ?? []),
                    [$fieldPath => $newValue]
                );
                $existing[0]['nid_info'] = $merged;
                $existing[0]['bio_info'] = $merged;
            }
        }

        $pdo->prepare("UPDATE travelers SET `{$column}` = ? WHERE sys_id = ?")
            ->execute([json_encode($existing, JSON_UNESCAPED_UNICODE), $travelerSysId]);
    } else {
        // Flat-object columns (personal_info, employment_info, ...)
        $stmt = $pdo->prepare("SELECT `{$column}` FROM travelers WHERE sys_id = ?");
        $stmt->execute([$travelerSysId]);
        $existing = json_decode($stmt->fetchColumn() ?: '{}', true) ?: [];
        $merged = applyFlatToNested($existing, [$fieldPath => $newValue]);

        $pdo->prepare("UPDATE travelers SET `{$column}` = ? WHERE sys_id = ?")
            ->execute([json_encode($merged, JSON_UNESCAPED_UNICODE), $travelerSysId]);
    }

    echo json_encode(['success' => true, 'message' => 'Conflict accepted and applied']);

} catch (Throwable $e) {
    error_log('resolve-info-conflict error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
