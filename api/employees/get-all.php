<?php
// api/employees/get-all.php
// Returns active (or filtered) employees — sys_id, name, designation, department
// Used by HR pages (attendance, leave) to populate dropdowns.
// Requires hrm_employee_view permission.

session_start();
header('Content-Type: application/json');
require '../../server/db_connection.php';
require_once '../../server/permissions.php';

if (empty($_SESSION['user_email'])) {
    http_response_code(401);
    echo json_encode(['success'=>false,'message'=>'Unauthenticated']);
    exit;
}

// Checks both session keys -- canAccess() itself already checks 'role'
// internally, but this file's own manual super-admin check only checked
// 'user_role'. The login app currently sets both keys, so this was not an
// active bug, but any login path that someday sets only one would silently
// break access -- checking both here is defensive, matches the pattern in
// pages/profile/_init.php.
$isHR  = canAccess($pdo, 'hrm_employee_view') || (($_SESSION['user_role'] ?? $_SESSION['role'] ?? '') === '0');
if (!$isHR) {
    http_response_code(403);
    echo json_encode(['success'=>false,'message'=>'Permission denied.']);
    exit;
}

$status = trim($_GET['status'] ?? 'active');
$allowed = ['active','inactive','all'];
if (!in_array($status, $allowed)) $status = 'active';

try {
    // Parameterized (2026-12-30) instead of interpolating $status directly
    // into the SQL string. The 3-value allow-list above already made this
    // safe in practice, but a prepared statement is the correct pattern
    // regardless of what currently constrains the input.
    if ($status === 'all') {
        $stmt = $pdo->query(
            "SELECT e.sys_id,
                    e.name,
                    e.department_name,
                    JSON_UNQUOTE(JSON_EXTRACT(e.company_related_info,'$.designation')) AS designation,
                    e.status,
                    e.profile_photo
             FROM employees e
             ORDER BY e.name"
        );
    } else {
        $stmt = $pdo->prepare(
            "SELECT e.sys_id,
                    e.name,
                    e.department_name,
                    JSON_UNQUOTE(JSON_EXTRACT(e.company_related_info,'$.designation')) AS designation,
                    e.status,
                    e.profile_photo
             FROM employees e
             WHERE e.status = ?
             ORDER BY e.name"
        );
        $stmt->execute([$status]);
    }
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(['success'=>true, 'employees'=>$rows]);
} catch (Throwable $ex) {
    http_response_code(500);
    echo json_encode(['success'=>false,'message'=>$ex->getMessage()]);
}