<?php
/**
 * FILE PATH: /api/requisitions/threshold-settings.php
 * F2 Phase 1 — Asset/Requisition Request System: tier-threshold settings.
 *
 * GET  ?action=get                  -> current tier1_max/tier2_max
 * GET  ?action=audit                -> change history (newest first)
 * POST action=update                -> change the thresholds (super-admin only)
 *
 * Super-admin-only (role '0' direct check), same convention as
 * api/document-requests/template-settings.php -- this is a structural
 * setting, not a granular permission most HR staff should hold.
 */

ob_start();
session_start();
date_default_timezone_set('Asia/Dhaka');

require_once '../../server/api_bootstrap.php';
require_once '../../server/db_connection.php';
require_once '../../server/sys_id_generator_v2.php';
require_once '../../server/generate_meta_data.php';
require_once '../../server/requisition_permissions.php';

header('Content-Type: application/json; charset=utf-8');

if ((string)($_SESSION['role'] ?? '') !== '0') {
    ob_clean();
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Super-admin access only']);
    exit;
}

$myId = $_SESSION['user_id'] ?? 'super-admin';
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

$body = [];
if ($method === 'POST') {
    $raw  = file_get_contents('php://input');
    $body = json_decode($raw, true) ?? [];
    if (empty($action)) $action = $body['action'] ?? '';
}

try {
    switch ($action) {

        // ── GET CURRENT THRESHOLDS ─────────────────────────────
        case 'get':
            ob_clean();
            echo json_encode(['status' => 'success', 'data' => getRequisitionThresholds($pdo)]);
            break;

        // ── CHANGE AUDIT HISTORY ───────────────────────────────
        case 'audit':
            $stmt = $pdo->query("
                SELECT sys_id, changed_by, old_tier1_max, new_tier1_max,
                       old_tier2_max, new_tier2_max, requested_by_note, created_at
                FROM requisition_threshold_audit
                ORDER BY created_at DESC
            ");
            ob_clean();
            echo json_encode(['status' => 'success', 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;

        // ── UPDATE THRESHOLDS ──────────────────────────────────
        case 'update':
            $newTier1 = (float)($body['tier1_max'] ?? 0);
            $newTier2 = (float)($body['tier2_max'] ?? 0);
            $note     = trim($body['requested_by_note'] ?? '');

            if ($newTier1 <= 0 || $newTier2 <= 0) {
                throw new Exception('Both thresholds must be greater than zero');
            }
            if ($newTier1 >= $newTier2) {
                throw new Exception('Tier 1 threshold must be less than the Tier 2 threshold');
            }

            $old = getRequisitionThresholds($pdo);

            $pdo->beginTransaction();
            try {
                $pdo->prepare("
                    UPDATE requisition_settings SET tier1_max = ?, tier2_max = ? WHERE id = 1
                ")->execute([$newTier1, $newTier2]);

                $ids  = generateV2IDs($pdo, 'requisition_threshold_audit');
                $meta = buildMetaData(null, $_SESSION['user_name'] ?? 'super-admin');
                $pdo->prepare("
                    INSERT INTO requisition_threshold_audit
                        (uuid, sys_id, changed_by, old_tier1_max, new_tier1_max, old_tier2_max, new_tier2_max, requested_by_note, meta_data)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ")->execute([
                    $ids['uuid'], $ids['sys_id'], $myId,
                    $old['tier1_max'], $newTier1, $old['tier2_max'], $newTier2,
                    $note ?: null, $meta,
                ]);

                $pdo->commit();
            } catch (Exception $e) {
                $pdo->rollBack();
                throw $e;
            }

            ob_clean();
            echo json_encode(['status' => 'success', 'message' => 'Thresholds updated']);
            break;

        // ── SLA AGING THRESHOLDS (per-tier, configurable) ──────
        case 'sla_get':
            ob_clean();
            echo json_encode(['status' => 'success', 'data' => getRequisitionSlaSettings($pdo)]);
            break;

        case 'sla_update':
            $t1 = (int)($body['tier1_days'] ?? 0);
            $t2 = (int)($body['tier2_days'] ?? 0);
            $t3 = (int)($body['tier3_days'] ?? 0);
            if ($t1 < 1 || $t2 < 1 || $t3 < 1) {
                throw new Exception('All SLA day thresholds must be at least 1');
            }
            $pdo->prepare("
                UPDATE requisition_sla_settings SET tier1_days = ?, tier2_days = ?, tier3_days = ? WHERE id = 1
            ")->execute([$t1, $t2, $t3]);
            ob_clean();
            echo json_encode(['status' => 'success', 'message' => 'SLA thresholds updated']);
            break;

        // ── RE-REQUEST FREQUENCY CAP ────────────────────────────
        case 'frequency_get':
            ob_clean();
            echo json_encode(['status' => 'success', 'data' => getRequisitionFrequencySettings($pdo)]);
            break;

        case 'frequency_update':
            $max  = $body['max_per_period'] ?? null;
            $days = (int)($body['period_days'] ?? 1);
            $max  = ($max === null || $max === '') ? null : (int)$max;
            if ($max !== null && $max < 1) throw new Exception('max_per_period must be at least 1, or left empty for no cap');
            if ($days < 1) throw new Exception('period_days must be at least 1');

            $pdo->prepare("
                UPDATE requisition_frequency_settings SET max_per_period = ?, period_days = ? WHERE id = 1
            ")->execute([$max, $days]);
            ob_clean();
            echo json_encode(['status' => 'success', 'message' => 'Frequency cap updated']);
            break;

        // ── PER-EMPLOYEE ANNUAL BUDGET ALLOCATIONS ─────────────
        case 'budgets_list':
            $year = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');
            $stmt = $pdo->prepare("
                SELECT b.sys_id, b.employee_sys_id, e.name AS employee_name, b.budget_year,
                       b.annual_allocation, b.set_by, b.updated_at
                FROM requisition_budgets b
                LEFT JOIN employees e ON e.sys_id = b.employee_sys_id
                WHERE b.budget_year = ?
                ORDER BY e.name ASC
            ");
            $stmt->execute([$year]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as &$r) {
                $status = getRequisitionBudgetStatus($pdo, $r['employee_sys_id'], $year);
                $r['spent'] = $status['spent'] ?? 0;
                $r['remaining'] = $status['remaining'] ?? (float)$r['annual_allocation'];
            }
            unset($r);
            ob_clean();
            echo json_encode(['status' => 'success', 'data' => $rows]);
            break;

        case 'budget_set':
            $empSysId = trim($body['employee_sys_id'] ?? '');
            $year     = (int)($body['budget_year'] ?? date('Y'));
            $alloc    = (float)($body['annual_allocation'] ?? -1);
            if (!$empSysId) throw new Exception('employee_sys_id is required');
            if ($alloc < 0) throw new Exception('annual_allocation must be zero or greater');

            $empExists = $pdo->prepare("SELECT 1 FROM employees WHERE sys_id = ? LIMIT 1");
            $empExists->execute([$empSysId]);
            if (!$empExists->fetchColumn()) throw new Exception('Employee not found');

            $existing = $pdo->prepare("SELECT sys_id FROM requisition_budgets WHERE employee_sys_id = ? AND budget_year = ? LIMIT 1");
            $existing->execute([$empSysId, $year]);
            $existingSysId = $existing->fetchColumn();

            if ($existingSysId) {
                $pdo->prepare("
                    UPDATE requisition_budgets SET annual_allocation = ?, set_by = ? WHERE sys_id = ?
                ")->execute([$alloc, $myId, $existingSysId]);
            } else {
                $ids  = generateV2IDs($pdo, 'requisition_budgets');
                $meta = buildMetaData(null, $_SESSION['user_name'] ?? 'super-admin');
                $pdo->prepare("
                    INSERT INTO requisition_budgets (uuid, sys_id, employee_sys_id, budget_year, annual_allocation, set_by, meta_data)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ")->execute([$ids['uuid'], $ids['sys_id'], $empSysId, $year, $alloc, $myId, $meta]);
            }

            ob_clean();
            echo json_encode(['status' => 'success', 'message' => 'Budget allocation saved']);
            break;

        default:
            throw new Exception("Unknown action: '{$action}'");
    }

} catch (Exception $e) {
    ob_clean();
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
