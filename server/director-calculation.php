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


// ================================================================
// Director Transfer Method + Bank Charge helpers
// (used by invest.php / withdraw.php / collective-reinvest.php)
// ================================================================

// ----------------------------------------------------------------
// dirIsInstantMethod — settles immediately against the bank balance
// Cash: no charge. NPSB/BFTN: instant but a bank charge applies.
// ----------------------------------------------------------------
function dirIsInstantMethod(string $method): bool {
    return in_array(strtolower($method), ['cash', 'npsb', 'bftn'], true);
}

// ----------------------------------------------------------------
// dirIsInstrumentMethod — goes to ac_instrument_tracking as pending;
// balance only moves once/if it is cleared (no clearing endpoint
// exists yet anywhere in this system — vendor/client instruments
// have the same gap, so director instruments are left pending the
// same way, consistent with the rest of the app).
// ----------------------------------------------------------------
function dirIsInstrumentMethod(string $method): bool {
    return in_array(strtolower($method), ['rtgs', 'eft', 'cheque', 'gateway'], true);
}

// ----------------------------------------------------------------
// dirMethodHasCharge — NPSB/BFTN/RTGS/EFT/Gateway incur a bank charge.
// Cash and Cheque do not.
// ----------------------------------------------------------------
function dirMethodHasCharge(string $method): bool {
    return in_array(strtolower($method), ['npsb', 'bftn', 'rtgs', 'eft', 'gateway'], true);
}

// ----------------------------------------------------------------
// dirValidateTransferMethod — throws via sendError() if invalid
// ----------------------------------------------------------------
function dirValidateTransferMethod(string $method): void {
    $valid = ['cash', 'npsb', 'bftn', 'rtgs', 'eft', 'cheque', 'gateway'];
    if (!in_array(strtolower($method), $valid, true)) {
        sendError('Invalid transfer method. Allowed: ' . implode(', ', $valid));
    }
}

// ----------------------------------------------------------------
// recordBankCharge — logs a bank charge row for reporting.
// Does NOT move any money itself — callers are responsible for
// adjusting the director's net payout or the company bank balance
// depending on $borneBy; this only creates the audit/report record.
// ----------------------------------------------------------------
function recordBankCharge(
    PDO $db,
    string $sourceModule,
    ?string $sourceRef,
    string $transferMethod,
    float $chargeAmount,
    ?string $borneBy,       // 'director' | 'company' | null
    ?string $borneByRef,    // director_sys_id when borne_by = director
    ?string $bankAccountId, // ac_banking.sys_id when borne_by = company
    string $date,
    string $remarks,
    array $meta
): ?string {
    if ($chargeAmount <= 0.009) return null;

    $ids = generateV3IDs($db, 'bank_charges');
    $db->prepare("
        INSERT INTO bank_charges
            (uuid, sys_id, source_module, source_ref, transfer_method,
             charge_amount, borne_by, borne_by_ref, bank_account_id,
             date, remarks, meta_data)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ")->execute([
        $ids['uuid'], $ids['sys_id'], $sourceModule, $sourceRef, strtolower($transferMethod),
        $chargeAmount, $borneBy, $borneByRef, $bankAccountId,
        $date, $remarks, json_encode($meta)
    ]);

    return $ids['sys_id'];
}

// ----------------------------------------------------------------
// recordDirectorInstrument — writes a pending row into
// ac_instrument_tracking for RTGS/EFT/Cheque/Gateway director
// transactions, consistent with the vendor/client payment flow.
// $direction: 'debit' (money leaving company, e.g. withdraw) or
//             'credit' (money coming in, e.g. invest)
// ----------------------------------------------------------------
function recordDirectorInstrument(
    PDO $db,
    string $direction,
    string $transferMethod,
    string $directorSysId,
    string $directorName,
    string $bankAccountId,
    string $bankAccountName,
    float $amount,
    string $date,
    string $remarks,
    array $meta,
    string $instrumentNo = '',
    ?string $instrumentDate = null
): string {
    $ids = generateV3IDs($db, 'ac_instrument_tracking');
    $db->prepare("
        INSERT INTO ac_instrument_tracking
            (uuid, sys_id, instrument_type, trnx_type, instrument_no,
             account_name, bank_name, instrument_date, payment_to,
             amount, related_type, related_from, related_to,
             status, date, remarks, meta_data)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'director', ?, 'a2p', ?, ?, 'pending', ?, ?, ?)
    ")->execute([
        $ids['uuid'], $ids['sys_id'],
        strtoupper($transferMethod), $direction, $instrumentNo,
        $directorName, $bankAccountName, $instrumentDate ?: $date,
        $amount,
        $bankAccountId . ' || ' . $bankAccountName,
        $directorSysId . ' || ' . $directorName,
        $date, $remarks, json_encode($meta)
    ]);
    return $ids['sys_id'];
}