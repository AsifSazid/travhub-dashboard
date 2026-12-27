<?php
/**
 * FILE PATH: api/travelers/job-status.php
 *
 * Feature F4 (2026-12-27) — polling endpoint for a single async classify job.
 * GET job-status.php?job_id=123
 *
 * Returns: { success, status, total_pages, processed_pages, total_windows,
 *            current_window, result (only when completed), error_message
 *            (only when failed) }
 *
 * Visibility: an employee may poll their own job. A super-admin (role '0')
 * may poll any job. Anyone else trying to poll someone else's job_id gets a
 * generic not-found (no detail leak about other employees' jobs).
 */

require_once '../../server/api_bootstrap.php';
requireApiLogin();
require_once '../../server/db_connection.php';

if (session_status() !== PHP_SESSION_ACTIVE) session_start();

$jobId = (int)($_GET['job_id'] ?? 0);
if (!$jobId) {
    echo json_encode(['success' => false, 'message' => 'job_id প্রয়োজন']);
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM classify_jobs WHERE job_id = ? LIMIT 1");
$stmt->execute([$jobId]);
$job = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$job) {
    echo json_encode(['success' => false, 'message' => 'Job পাওয়া যায়নি']);
    exit;
}

$isSuperAdmin = (string)($_SESSION['role'] ?? '') === '0';
$isOwner      = !empty($job['employee_id']) && (string)$job['employee_id'] === (string)($_SESSION['user_id'] ?? '');

if (!$isSuperAdmin && !$isOwner) {
    // Same response shape as "not found" — no detail leak about another employee's job.
    echo json_encode(['success' => false, 'message' => 'Job পাওয়া যায়নি']);
    exit;
}

$response = [
    'success'         => true,
    'job_id'          => (int)$job['job_id'],
    'status'          => $job['status'],
    'total_pages'     => (int)$job['total_pages'],
    'processed_pages' => (int)$job['processed_pages'],
    'total_windows'   => (int)$job['total_windows'],
    'current_window'  => (int)$job['current_window'],
    'traveler_sys_id' => $job['traveler_sys_id'],
    'original_filename' => $job['original_filename'],
    'created_at'      => $job['created_at'],
];

if ($job['status'] === 'completed') {
    $response['result'] = json_decode($job['result'] ?? '{}', true);
} elseif ($job['status'] === 'failed') {
    $response['error_message'] = $job['error_message'];
}

echo json_encode($response, JSON_UNESCAPED_UNICODE);
