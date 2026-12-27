<?php
/**
 * FILE PATH: api/travelers/jobs-list.php
 *
 * Feature F4 (2026-12-27) — backend for the Processing Jobs dashboard page.
 *
 * GET actions:
 *   ?action=list        — default employee view: own jobs (full detail) +
 *                          an aggregate count of other employees' active jobs
 *                          (no per-job detail for others).
 *   ?action=list_all     — super-admin only: every job, full detail,
 *                          optional ?employee_id=... filter.
 *   ?action=get_slots     — current max_concurrent_slots (N) value.
 *
 * POST actions (super-admin only):
 *   ?action=set_slots     — body: { n: <int> } — update N.
 */

require_once '../../server/api_bootstrap.php';
requireApiLogin();
require_once '../../server/db_connection.php';
require_once '../../server/classify_job_queue.php';

if (session_status() !== PHP_SESSION_ACTIVE) session_start();

$isSuperAdmin = (string)($_SESSION['role'] ?? '') === '0';
$employeeId   = $_SESSION['user_id'] ?? null;

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? $_POST['action'] ?? 'list';

if ($method === 'POST' && $action === 'set_slots') {
    if (!$isSuperAdmin) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'শুধু super-admin N পরিবর্তন করতে পারবেন']);
        exit;
    }
    $body = json_decode(file_get_contents('php://input'), true) ?: [];
    $n = (int)($body['n'] ?? 0);
    if ($n < 1 || $n > 100) {
        echo json_encode(['success' => false, 'message' => 'N অবশ্যই 1-100 এর মধ্যে হতে হবে']);
        exit;
    }
    $ok = setMaxConcurrentSlots($pdo, $n, $_SESSION['user_name'] ?? 'unknown');
    echo json_encode(['success' => $ok, 'n' => $n]);
    exit;
}

if ($action === 'get_slots') {
    echo json_encode(['success' => true, 'n' => getMaxConcurrentSlots($pdo), 'is_super_admin' => $isSuperAdmin]);
    exit;
}

if ($action === 'list_all') {
    if (!$isSuperAdmin) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'শুধু super-admin সব employee-র job দেখতে পারবেন']);
        exit;
    }
    $filterEmployee = trim($_GET['employee_id'] ?? '');
    if ($filterEmployee !== '') {
        $stmt = $pdo->prepare("SELECT * FROM classify_jobs WHERE employee_id = ? ORDER BY created_at DESC LIMIT 200");
        $stmt->execute([$filterEmployee]);
    } else {
        $stmt = $pdo->query("SELECT * FROM classify_jobs ORDER BY created_at DESC LIMIT 200");
    }
    $jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(['success' => true, 'jobs' => array_map('formatJobRow', $jobs)], JSON_UNESCAPED_UNICODE);
    exit;
}

// default: ?action=list — own jobs + aggregate of others
$ownStmt = $pdo->prepare("SELECT * FROM classify_jobs WHERE employee_id = ? ORDER BY created_at DESC LIMIT 100");
$ownStmt->execute([$employeeId]);
$ownJobs = $ownStmt->fetchAll(PDO::FETCH_ASSOC);

$othersStmt = $pdo->prepare("
    SELECT COUNT(*) AS cnt, COUNT(DISTINCT employee_id) AS employee_cnt
    FROM classify_jobs
    WHERE (employee_id IS NULL OR employee_id != ?)
      AND status IN ('pending','processing')
");
$othersStmt->execute([$employeeId]);
$othersAgg = $othersStmt->fetch(PDO::FETCH_ASSOC) ?: ['cnt' => 0, 'employee_cnt' => 0];

echo json_encode([
    'success'   => true,
    'jobs'      => array_map('formatJobRow', $ownJobs),
    'others'    => [
        'active_job_count'      => (int)$othersAgg['cnt'],
        'active_employee_count' => (int)$othersAgg['employee_cnt'],
    ],
    'is_super_admin' => $isSuperAdmin,
], JSON_UNESCAPED_UNICODE);

// ════════════════════════════════════════════════════════════════════════════
function formatJobRow(array $job): array
{
    return [
        'job_id'            => (int)$job['job_id'],
        'traveler_sys_id'   => $job['traveler_sys_id'],
        'employee_id'       => $job['employee_id'],
        'employee_name'     => $job['employee_name'],
        'original_filename' => $job['original_filename'],
        'total_pages'       => (int)$job['total_pages'],
        'processed_pages'   => (int)$job['processed_pages'],
        'total_windows'     => (int)$job['total_windows'],
        'current_window'    => (int)$job['current_window'],
        'status'            => $job['status'],
        'slot_number'       => $job['slot_number'] !== null ? (int)$job['slot_number'] : null,
        'error_message'     => $job['error_message'],
        'created_at'        => $job['created_at'],
        'updated_at'        => $job['updated_at'],
    ];
}
