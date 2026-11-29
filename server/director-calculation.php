<?php

// ================================================================
// director-calculation.php
// Shared helpers for all director & dividend APIs.
//
// CHANGE LOG (Phase 1):
//   - Removed base-price.txt file read
//   - Removed $cleanBasePrice global variable
//   - Removed investment-amount-based calcOwnership()
//   - Added getConfig()       — reads app_config table
//   - Added calcOwnership()   — 100 / count(active directors)
//   - Added getDirectorQuota() — reads director_fixed_quota from app_config
//   - Added resyncAllOwnership() — bulk-updates director_balances after headcount change
// ================================================================


// ----------------------------------------------------------------
// getConfig — read a value from app_config table
// ----------------------------------------------------------------
function getConfig(string $key, mixed $default = null): mixed {
    global $pdo;
    $stmt = $pdo->prepare("SELECT `value` FROM app_config WHERE `key` = ? LIMIT 1");
    $stmt->execute([$key]);
    $val = $stmt->fetchColumn();
    return ($val !== false) ? $val : $default;
}


// ----------------------------------------------------------------
// calcOwnership — equal share for every active director
// Formula: 100 / count(active directors)
// NOTE: investment amount is NOT a parameter anymore.
// ----------------------------------------------------------------
function calcOwnership(): float {
    global $pdo;
    $stmt = $pdo->query("SELECT COUNT(*) FROM directors WHERE status = 'active'");
    $count = (int) $stmt->fetchColumn();
    return ($count > 0) ? round(100 / $count, 4) : 0.0;
}


// ----------------------------------------------------------------
// getDirectorQuota — fixed investment amount per director (BDT)
// Source: app_config.director_fixed_quota
// Use this to decide if an invest amount exceeds the director quota
// (excess → investor model).
// ----------------------------------------------------------------
function getDirectorQuota(): float {
    return (float) getConfig('director_fixed_quota', 0);
}


// ----------------------------------------------------------------
// resyncAllOwnership — recalculate & update ALL active directors
// Call this whenever a director is added, activated, or deactivated.
// ----------------------------------------------------------------
function resyncAllOwnership(): void {
    global $pdo;
    $newPct = calcOwnership();
    $pdo->prepare("
        UPDATE director_balances db
        JOIN directors d ON d.sys_id = db.director_sys_id COLLATE utf8mb4_unicode_ci
        SET db.total_percentage = ?
        WHERE d.status = 'active'
    ")->execute([$newPct]);
}


// ----------------------------------------------------------------
// sendSuccess — standard JSON success response
// ----------------------------------------------------------------
function sendSuccess(mixed $data, int $code = 200): void {
    http_response_code($code);
    echo json_encode(['status' => 'success', 'data' => $data], JSON_UNESCAPED_UNICODE);
    exit;
}


// ----------------------------------------------------------------
// sendError — standard JSON error response
// ----------------------------------------------------------------
function sendError(string $message, int $code = 400): void {
    http_response_code($code);
    echo json_encode(['status' => 'error', 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}


// ----------------------------------------------------------------
// jsonHeaders — CORS + Content-Type headers
// ----------------------------------------------------------------
function jsonHeaders(): void {
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code(200);
        exit;
    }
}