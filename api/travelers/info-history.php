<?php
/**
 * FILE PATH: api/travelers/info-history.php
 *
 * GET /api/travelers/info-history.php?traveler_id=...&column=passport_info (optional)
 *
 * Returns the full field-change history for a traveler (or just one column),
 * newest first — powers the "history" view in st-informations.php.
 */

require_once '../../server/api_bootstrap.php';
requireApiLogin();
require_once '../../server/db_connection.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

$travelerId = trim($_GET['traveler_id'] ?? '');
$column     = trim($_GET['column'] ?? '');

if (!$travelerId) {
    echo json_encode(['success' => false, 'message' => 'traveler_id required']);
    exit;
}

try {
    $sql = "
        SELECT uuid, column_name, field_path, old_value, new_value,
               change_type, source_type, source_commit_batch, source_doc_type,
               is_current, status, changed_by, created_at, resolved_at
        FROM traveler_field_history
        WHERE traveler_sys_id = ?
    ";
    $params = [$travelerId];

    if ($column) {
        $sql .= " AND column_name = ?";
        $params[] = $column;
    }

    $sql .= " ORDER BY created_at DESC LIMIT 500";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['success' => true, 'history' => $rows], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('info-history error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
