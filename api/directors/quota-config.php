<?php
// PATH: /api/directors/quota-config.php
//
// GET  -> returns the current director_fixed_quota (app_config), plus
//         active_directors count and the per-director quota.
// POST -> updates director_fixed_quota. Super-admin only (role '0').
//
// This is the missing piece: director-calculation.php already has
// getDirectorQuota() to READ this value, but there was no endpoint to
// SET it. Without this, 'director_fixed_quota' could only ever be
// changed by hand-editing the app_config row in the database.

session_start();

require_once '../../server/db_connection.php';
require_once '../../server/permissions.php';
require_once '../../server/director-calculation.php';
require_once '../../server/generate_meta_data.php';

jsonHeaders();

$db = $pdo;

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {

        // Anyone who can reach the directors area may READ the quota
        // (it's informational — e.g. to show "you've reached quota" UI).
        $quota = getDirectorQuota();

        $countStmt = $db->query("SELECT COUNT(*) FROM directors WHERE status = 'active'");
        $activeDirectors = (int) $countStmt->fetchColumn();

        sendSuccess([
            'director_fixed_quota' => $quota,
            'active_directors'     => $activeDirectors,
            'total_equity_target'  => round($quota * $activeDirectors, 2),
        ]);

    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {

        // Only a super-admin (login.role = '0') may CHANGE the base
        // fixed-contribution amount. This is deliberately not a granular
        // accounting permission — it's a company-wide constant that
        // affects every director's required contribution.
        if ((string)($_SESSION['role'] ?? '') !== '0') {
            http_response_code(403);
            echo json_encode([
                'success' => false,
                'message' => 'Only a super-admin can change the director fixed quota.'
            ]);
            exit;
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) sendError('Invalid JSON body');

        $newQuota = (float)($input['director_fixed_quota'] ?? -1);
        if ($newQuota <= 0) {
            sendError('director_fixed_quota must be a positive number');
        }

        $actor = $_SESSION['user_name'] ?? 'system';

        // Upsert — the row may or may not already exist.
        $existing = $db->prepare("SELECT 1 FROM app_config WHERE `key` = 'director_fixed_quota' LIMIT 1");
        $existing->execute();

        if ($existing->fetchColumn()) {
            $upd = $db->prepare("
                UPDATE app_config
                SET `value` = ?, updated_by = ?, updated_at = NOW()
                WHERE `key` = 'director_fixed_quota'
            ");
            $upd->execute([(string)$newQuota, $actor]);
        } else {
            $ins = $db->prepare("
                INSERT INTO app_config (`key`, `value`, label, updated_by, updated_at)
                VALUES ('director_fixed_quota', ?, 'Director Fixed Investment Quota (BDT)', ?, NOW())
            ");
            $ins->execute([(string)$newQuota, $actor]);
        }

        $countStmt = $db->query("SELECT COUNT(*) FROM directors WHERE status = 'active'");
        $activeDirectors = (int) $countStmt->fetchColumn();

        sendSuccess([
            'director_fixed_quota' => $newQuota,
            'active_directors'     => $activeDirectors,
            'message'              => 'Director fixed quota updated to BDT ' . number_format($newQuota, 2),
        ], 200);

    } else {
        sendError('Method not allowed', 405);
    }

} catch (Exception $e) {
    sendError('Request failed: ' . $e->getMessage(), 500);
}
