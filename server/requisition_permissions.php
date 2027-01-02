<?php
/**
 * FILE PATH: /server/requisition_permissions.php
 * F2 — Asset/Requisition Request System: tier-approval permission helpers.
 *
 * Per this project's existing convention (see server/permissions.php),
 * approval authority is a real per-employee on/off switch, never
 * inferred from role/department/designation:
 *   - 'requisition_tier1_approve' — HR-level, can approve + instantly
 *     purchase Tier 1 (small-amount) requisitions.
 *   - 'requisition_tier2_approve' — Managing Director-level, Tier 2.
 *   - 'requisition_tier3_approve' — Director-level, Tier 3. Phase 1:
 *     ANY one holder approving is sufficient to pass the requisition
 *     (not a collective/all-directors vote) — see project backlog doc
 *     for the collective-decision idea, deferred to a later phase.
 *
 * Super-admin (role '0') always passes every tier, same convention as
 * canAccess() elsewhere in this codebase.
 */

require_once __DIR__ . '/permissions.php';

const REQUISITION_TIER_PERMISSIONS = [
    1 => 'requisition_tier1_approve',
    2 => 'requisition_tier2_approve',
    3 => 'requisition_tier3_approve',
];

/**
 * Does $employeeSysId currently hold an ACTIVE, approved delegation for
 * the given tier (today's date within [start_date, end_date])? Phase 2:
 * delegation is self-requested by the person going on leave and only
 * becomes active once their senior authority approves it -- see
 * requisition_delegations in migrations/hrm-eps-f2/f2-phase2-schema.sql.
 */
function hasActiveRequisitionDelegation(PDO $pdo, int $tier, string $employeeSysId): bool
{
    $stmt = $pdo->prepare("
        SELECT 1 FROM requisition_delegations
        WHERE to_employee_sys_id = ? AND tier = ? AND status = 'approved'
          AND CURDATE() BETWEEN start_date AND end_date
        LIMIT 1
    ");
    $stmt->execute([$employeeSysId, $tier]);
    return (bool)$stmt->fetchColumn();
}

/**
 * Does the current session hold approval authority for the given tier
 * (1, 2, or 3)? Thin wrapper around canAccess() so tier-gating stays in
 * one place. Also passes if the session holds an active delegation for
 * that tier (Phase 2), so a delegate can act without being granted the
 * permanent permission key.
 */
function canApproveRequisitionTier(PDO $pdo, int $tier, ?string $employeeSysId = null): bool
{
    $key = REQUISITION_TIER_PERMISSIONS[$tier] ?? null;
    if (!$key) return false;
    if (canAccess($pdo, $key, $employeeSysId)) return true;

    $empId = $employeeSysId ?? ($_SESSION['user_id'] ?? '');
    return $empId && hasActiveRequisitionDelegation($pdo, $tier, $empId);
}

/**
 * Which tiers (1/2/3) can the current session approve? Used by the
 * approval-queue UI/API to decide which pending requisitions to show
 * (an approver should see every tier they're allowed to act on, not
 * just one). Includes tiers held only via an active delegation.
 */
function approvableRequisitionTiers(PDO $pdo, ?string $employeeSysId = null): array
{
    if ((string)($_SESSION['role'] ?? '') === '0') {
        return [1, 2, 3];
    }
    $tiers = [];
    foreach (REQUISITION_TIER_PERMISSIONS as $tier => $key) {
        if (canApproveRequisitionTier($pdo, $tier, $employeeSysId)) {
            $tiers[] = $tier;
        }
    }
    return $tiers;
}

/**
 * Whose "senior authority" must approve a delegation of the given tier:
 *   - Tier 1 delegation -> any Tier 2 holder (MD)
 *   - Tier 2 delegation -> any Tier 3 holder (a Director)
 *   - Tier 3 delegation -> another Tier 3 holder, or super-admin
 * Returns the tier number whose holders may approve, or 0 to mean
 * "super-admin only" (used for Tier 3, alongside any other Tier 3 holder).
 */
function requisitionDelegationApproverTier(int $delegatedTier): int
{
    if ($delegatedTier === 1) return 2;
    if ($delegatedTier === 2) return 3;
    return 3; // Tier 3 delegations: any other Tier 3 holder (or super-admin, checked separately)
}

/**
 * May the current session approve/reject a delegation request for the
 * given tier? Mirrors requisitionDelegationApproverTier()'s rule.
 */
function canApproveRequisitionDelegation(PDO $pdo, int $delegatedTier): bool
{
    if ((string)($_SESSION['role'] ?? '') === '0') return true;
    $approverTier = requisitionDelegationApproverTier($delegatedTier);
    return canApproveRequisitionTier($pdo, $approverTier);
}

/**
 * Guard an approval-side page/API: must hold approval authority for AT
 * LEAST ONE tier to view the approval queue at all (fine-grained
 * per-requisition tier checks happen separately at approve/reject time).
 */
function requireAnyRequisitionApprovalAccess(PDO $pdo, bool $isApi = true): void
{
    if (approvableRequisitionTiers($pdo)) return;

    http_response_code(403);
    if ($isApi) {
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'message' => 'You do not have requisition approval permission.',
        ]);
        exit;
    }
    echo '<div style="font-family:Arial,sans-serif;padding:60px;text-align:center;color:#666;">
            <h2 style="color:#dc2626;">Access Restricted</h2>
            <p>You do not have permission to review requisitions.</p>
          </div>';
    exit;
}

/**
 * Read the current tier thresholds (creates the default row if somehow
 * missing, matching the schema's seeded default of 2000 / 100000).
 */
function getRequisitionThresholds(PDO $pdo): array
{
    $stmt = $pdo->query("SELECT tier1_max, tier2_max FROM requisition_settings WHERE id = 1 LIMIT 1");
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        $pdo->exec("INSERT INTO requisition_settings (id, tier1_max, tier2_max) VALUES (1, 2000.00, 100000.00)
                    ON DUPLICATE KEY UPDATE id = id");
        return ['tier1_max' => 2000.00, 'tier2_max' => 100000.00];
    }
    return $row;
}

/**
 * Work out which tier (1, 2, or 3) a given estimated cost routes to,
 * against the thresholds currently in effect.
 */
function computeRequisitionTier(float $estimatedCost, array $thresholds): int
{
    if ($estimatedCost <= (float)$thresholds['tier1_max']) return 1;
    if ($estimatedCost <= (float)$thresholds['tier2_max']) return 2;
    return 3;
}

/**
 * Read the current per-tier SLA aging thresholds, in days (creates the
 * default row if missing, matching the schema's seeded defaults).
 */
function getRequisitionSlaSettings(PDO $pdo): array
{
    $stmt = $pdo->query("SELECT tier1_days, tier2_days, tier3_days FROM requisition_sla_settings WHERE id = 1 LIMIT 1");
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        $pdo->exec("INSERT INTO requisition_sla_settings (id, tier1_days, tier2_days, tier3_days) VALUES (1, 2, 5, 15)
                    ON DUPLICATE KEY UPDATE id = id");
        return ['tier1_days' => 2, 'tier2_days' => 5, 'tier3_days' => 15];
    }
    return $row;
}

/**
 * How many days has a requisition been sitting since created_at, and is
 * that past its tier's SLA threshold ("stale")? Used by the approval
 * queue to highlight aging requests.
 */
function requisitionAgingInfo(int $tier, string $createdAt, array $slaSettings): array
{
    $days = (int)floor((time() - strtotime($createdAt)) / 86400);
    $thresholdKey = "tier{$tier}_days";
    $threshold = (int)($slaSettings[$thresholdKey] ?? 5);
    return ['days_pending' => $days, 'sla_days' => $threshold, 'is_stale' => $days >= $threshold];
}

/**
 * Read the current re-request frequency cap (NULL max_per_period means
 * no cap -- the default, opt-in control per user's explicit decision).
 */
function getRequisitionFrequencySettings(PDO $pdo): array
{
    $stmt = $pdo->query("SELECT max_per_period, period_days FROM requisition_frequency_settings WHERE id = 1 LIMIT 1");
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        $pdo->exec("INSERT INTO requisition_frequency_settings (id, max_per_period, period_days) VALUES (1, NULL, 1)
                    ON DUPLICATE KEY UPDATE id = id");
        return ['max_per_period' => null, 'period_days' => 1];
    }
    return $row;
}

/**
 * Has $employeeSysId already hit the configured submission cap within
 * the rolling window? Returns false immediately if no cap is set.
 */
function requisitionFrequencyCapHit(PDO $pdo, string $employeeSysId): bool
{
    $settings = getRequisitionFrequencySettings($pdo);
    if ($settings['max_per_period'] === null) return false;

    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM requisitions
        WHERE employee_sys_id = ? AND created_at >= (NOW() - INTERVAL ? DAY)
    ");
    $stmt->execute([$employeeSysId, (int)$settings['period_days']]);
    return (int)$stmt->fetchColumn() >= (int)$settings['max_per_period'];
}

/**
 * This employee's budget allocation + spent-to-date for the given year
 * (defaults to the current year). "Spent" is computed live as the sum
 * of their APPROVED requisitions' estimated_cost within that calendar
 * year -- never a stored running total, so it can't drift if a
 * requisition's status or cost changes later.
 */
function getRequisitionBudgetStatus(PDO $pdo, string $employeeSysId, ?int $year = null): ?array
{
    $year = $year ?? (int)date('Y');

    $budgetStmt = $pdo->prepare("
        SELECT sys_id, annual_allocation FROM requisition_budgets
        WHERE employee_sys_id = ? AND budget_year = ? LIMIT 1
    ");
    $budgetStmt->execute([$employeeSysId, $year]);
    $budget = $budgetStmt->fetch(PDO::FETCH_ASSOC);
    if (!$budget) return null; // no allocation set for this employee/year

    $spentStmt = $pdo->prepare("
        SELECT COALESCE(SUM(estimated_cost), 0) FROM requisitions
        WHERE employee_sys_id = ? AND status = 'approved' AND YEAR(created_at) = ?
    ");
    $spentStmt->execute([$employeeSysId, $year]);
    $spent = (float)$spentStmt->fetchColumn();

    return [
        'budget_year'       => $year,
        'annual_allocation' => (float)$budget['annual_allocation'],
        'spent'             => $spent,
        'remaining'         => (float)$budget['annual_allocation'] - $spent,
    ];
}
