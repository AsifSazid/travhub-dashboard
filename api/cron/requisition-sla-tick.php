<?php
/**
 * FILE PATH: api/cron/requisition-sla-tick.php
 *
 * F2 Phase 2 follow-up (2027-01-02) — SLA-aging PROACTIVE notification for
 * requisitions. The in-app "Pending Xd — past SLA" badge (built earlier)
 * is visible on the lists/queue already, but nothing pushes a
 * notification when a requisition actually crosses its tier's SLA
 * threshold. This cron tick adds that.
 *
 * Matches this project's established cron convention (see
 * api/cron/classify-worker-tick.php): one file, dual CLI/HTTP mode via
 * CLI_MODE, HTTP calls gated by a token.
 *
 * Crontab entry (add via: crontab -e) -- runs once daily is enough,
 * since the notify cadence itself is every 7 days, not daily:
 *   0 9 * * * php /path/to/tmss/api/cron/requisition-sla-tick.php >> /path/to/tmss/logs/requisition_sla.log 2>&1
 *
 * HTTP trigger (token-protected, same convention as classify-worker-tick.php):
 *   GET /api/cron/requisition-sla-tick.php?token=trhb_cron_2026
 *
 * Notification cadence (per user's explicit decision, 2027-01-02):
 *   - A requisition that just crossed its tier's SLA threshold gets
 *     notified immediately the first time this tick runs after that.
 *   - If it is STILL pending/under_review and STILL stale 7 days after
 *     the last SLA notification, it gets notified again -- not daily.
 *   - EVERY stale requisition gets notified every cycle it's still
 *     stale (no "only the newest" suppression) -- user was explicit:
 *     "রিকুইজিশন যতগুলো আসলো সবগুলো সবসময় নোটিফিকেশন আসবে" (however many
 *     stale requisitions there are, all of them always get a notification).
 *   - Once approved/rejected, a requisition naturally drops out of the
 *     "pending/under_review" scan and stops getting SLA notifications.
 */

define('CLI_MODE', php_sapi_name() === 'cli');

if (!CLI_MODE) {
    header('Content-Type: application/json; charset=utf-8');
    $token = $_GET['token'] ?? $_SERVER['HTTP_X_CRON_TOKEN'] ?? '';
    if ($token !== 'trhb_cron_2026') {
        http_response_code(403);
        exit(json_encode(['error' => 'Forbidden']));
    }
}

require_once __DIR__ . '/../../server/db_connection.php';
require_once __DIR__ . '/../../server/requisition_permissions.php';
require_once __DIR__ . '/../../server/requisition_notify.php';

$slaSettings = getRequisitionSlaSettings($pdo);

$stmt = $pdo->query("
    SELECT sys_id, employee_sys_id, item_name, tier, estimated_cost, created_at, sla_last_notified_at
    FROM requisitions
    WHERE status IN ('pending', 'under_review')
");
$candidates = $stmt->fetchAll(PDO::FETCH_ASSOC);

$notifiedCount = 0;
$checkedCount = count($candidates);

foreach ($candidates as $req) {
    $aging = requisitionAgingInfo((int)$req['tier'], $req['created_at'], $slaSettings);
    if (!$aging['is_stale']) continue;

    // Cadence gate: never notified yet -> notify now. Notified before ->
    // only re-notify once 7 full days have passed since the last one.
    $lastNotified = $req['sla_last_notified_at'];
    if ($lastNotified !== null) {
        $daysSinceLastNotify = (time() - strtotime($lastNotified)) / 86400;
        if ($daysSinceLastNotify < 7) continue;
    }

    notifyApproversOfStaleRequisition($pdo, $req['sys_id'], $req['item_name'], (int)$req['tier'], $aging['days_pending']);

    $pdo->prepare("UPDATE requisitions SET sla_last_notified_at = NOW() WHERE sys_id = ?")
        ->execute([$req['sys_id']]);
    $notifiedCount++;
}

$result = ['checked' => $checkedCount, 'notified' => $notifiedCount, 'ran_at' => date('c')];

if (CLI_MODE) {
    echo json_encode($result) . PHP_EOL;
} else {
    echo json_encode($result);
}
