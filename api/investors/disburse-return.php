<?php
/**
 * POST /api/investors/disburse-return.php
 * Record an investor return disbursement and book it to financial_entries
 * so it shows up in the P&L chart as a deduction from Directors' Net.
 *
 * body: {
 *   deal_sys_id, investor_sys_id,
 *   period_start, period_end,
 *   amount,
 *   bank_account_id?,
 *   note?
 * }
 */

require_once '../../server/db_connection.php';
require_once '../../server/uuid_with_system_id_generator.php';

jsonHeaders();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') sendError('Method not allowed', 405);

$input = json_decode(file_get_contents('php://input'), true);
if (!$input) sendError('Invalid JSON');

$dealId      = trim($input['deal_sys_id']     ?? '');
$investorId  = trim($input['investor_sys_id'] ?? '');
$periodStart = trim($input['period_start']    ?? '');
$periodEnd   = trim($input['period_end']      ?? '');
$amount      = (float)($input['amount']       ?? 0);
$bankAccId   = trim($input['bank_account_id'] ?? '');
$note        = trim($input['note']            ?? '');

// Validate
if (empty($dealId))      sendError('deal_sys_id is required');
if (empty($investorId))  sendError('investor_sys_id is required');
if (empty($periodStart)) sendError('period_start is required');
if (empty($periodEnd))   sendError('period_end is required');
if ($amount <= 0)        sendError('amount must be > 0');

// Verify deal exists and belongs to this investor
$stmt = $pdo->prepare("
    SELECT d.sys_id, d.status, i.name AS investor_name
    FROM investor_deals d
    JOIN investors i ON i.sys_id = d.investor_sys_id
    WHERE d.sys_id = :did AND d.investor_sys_id = :iid
    LIMIT 1
");
$stmt->execute([':did' => $dealId, ':iid' => $investorId]);
$deal = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$deal)                       sendError('Deal not found for this investor');
if ($deal['status'] === 'closed') sendError('Cannot disburse return on a closed deal');

$pdo->beginTransaction();

try {
    // 1. Insert into investor_returns
    $returnSysId = generateIDs('investor_returns');
    $stmt = $pdo->prepare("
        INSERT INTO investor_returns
            (sys_id, deal_sys_id, investor_sys_id, period_start, period_end,
             amount, bank_account_id, note)
        VALUES
            (:sys_id, :deal, :inv, :ps, :pe, :amount, :bank, :note)
    ");
    $stmt->execute([
        ':sys_id' => $returnSysId, ':deal'  => $dealId,
        ':inv'    => $investorId,  ':ps'    => $periodStart,
        ':pe'     => $periodEnd,   ':amount'=> $amount,
        ':bank'   => $bankAccId ?: null, ':note' => $note,
    ]);

    // 2. Book to financial_entries so chart-data.php picks it up
    //    account_head = 'investor_return', type = 'debit' (money going out)
    $feSysId = generateIDs('financial_entries');
    $feNote  = "Investor return: {$deal['investor_name']} | {$periodStart} – {$periodEnd}" .
               ($note ? " | {$note}" : '');
    $stmt = $pdo->prepare("
        INSERT INTO financial_entries
            (sys_id, date, account_head, type, amount, description, reference_id, reference_type)
        VALUES
            (:sys_id, :date, 'investor_return', 'debit', :amount, :desc, :ref_id, 'investor_return')
    ");
    $stmt->execute([
        ':sys_id' => $feSysId,
        ':date'   => $periodEnd,   // book on the period end date
        ':amount' => $amount,
        ':desc'   => $feNote,
        ':ref_id' => $returnSysId,
    ]);

    $pdo->commit();

    sendSuccess([
        'return_sys_id'   => $returnSysId,
        'entry_sys_id'    => $feSysId,
        'amount'          => $amount,
        'action'          => 'disbursed',
    ]);

} catch (Throwable $e) {
    $pdo->rollBack();
    sendError('Transaction failed: ' . $e->getMessage(), 500);
}

// ── Helpers ───────────────────────────────────────────────────────────────────
function jsonHeaders(): void {
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }
}
function sendSuccess(mixed $data, int $code = 200): void {
    http_response_code($code);
    echo json_encode(['status' => 'success', 'data' => $data], JSON_UNESCAPED_UNICODE);
    exit;
}
function sendError(string $msg, int $code = 400): void {
    http_response_code($code);
    echo json_encode(['status' => 'error', 'message' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}