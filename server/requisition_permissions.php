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
 * Does the current session hold approval authority for the given tier
 * (1, 2, or 3)? Thin wrapper around canAccess() so tier-gating stays in
 * one place.
 */
function canApproveRequisitionTier(PDO $pdo, int $tier, ?string $employeeSysId = null): bool
{
    $key = REQUISITION_TIER_PERMISSIONS[$tier] ?? null;
    if (!$key) return false;
    return canAccess($pdo, $key, $employeeSysId);
}

/**
 * Which tiers (1/2/3) can the current session approve? Used by the
 * approval-queue UI/API to decide which pending requisitions to show
 * (an approver should see every tier they're allowed to act on, not
 * just one).
 */
function approvableRequisitionTiers(PDO $pdo, ?string $employeeSysId = null): array
{
    if ((string)($_SESSION['role'] ?? '') === '0') {
        return [1, 2, 3];
    }
    $tiers = [];
    foreach (REQUISITION_TIER_PERMISSIONS as $tier => $key) {
        if (canAccess($pdo, $key, $employeeSysId)) {
            $tiers[] = $tier;
        }
    }
    return $tiers;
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
