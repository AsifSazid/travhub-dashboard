<?php
// POST /api/director_loans/repay.php
//
// Manual repayment — use when repayment_method = 'manual'
// or for one-off extra payments outside the dividend cycle.
//
// Body (JSON):
// {
//   "loan_sys_id":    "DL-...",
//   "amount":         10000,
//   "bank_account_id": "AC-...",
//   "note":           "Partial repayment"
// }

session_start();

require_once '../../server/db_connection.php';
require_once '../../server/director-calculation.php';
require       '../../server/uuid_with_system_id_generator.php';
require       '../../server/generate_meta_data.php';

jsonHeaders();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') sendError('Method not allowed', 405);

$input = json_decode(file_get_contents('php://input'), true);
if (!$input) sendError('Invalid JSON body');

$loan_sys_id     = trim($input['loan_sys_id']     ?? '');
$amount          = (float)($input['amount']        ?? 0);
$bank_account_id = trim($input['bank_account_id'] ?? '');
$note            = trim($input['note']             ?? 'Manual repayment');

if (empty($loan_sys_id))     sendError('loan_sys_id is required');
if ($amount <= 0)            sendError('amount must be greater than 0');
if (empty($bank_account_id)) sendError('bank_account_id is required');

$db    = $pdo;
$actor = $_SESSION['user_name'] ?? 'system';
$today = date('Y-m-d');

try {
    // 1. Fetch loan
    $loanStmt = $db->prepare("
        SELECT dl.*,
               ld.name AS lender_name,
               bd.name AS borrower_name
        FROM director_loans dl
        JOIN directors ld ON ld.sys_id = dl.lender_sys_id   COLLATE utf8mb4_unicode_ci
        JOIN directors bd ON bd.sys_id = dl.borrower_sys_id COLLATE utf8mb4_unicode_ci
        WHERE dl.sys_id = ? LIMIT 1
    ");
    $loanStmt->execute([$loan_sys_id]);
    $loan = $loanStmt->fetch();
    if (!$loan)                        sendError('Loan not found', 404);
    if ($loan['status'] !== 'active')  sendError("Loan is already {$loan['status']}");

    $remaining = (float)$loan['loan_amount'] - (float)$loan['paid_amount'];
    if ($amount > $remaining) {
        sendError("Repayment amount (BDT " . number_format($amount, 2)
                  . ") exceeds remaining balance (BDT " . number_format($remaining, 2) . ")");
    }

    $db->beginTransaction();

    $meta         = buildMetaData(null, $actor);
    $newPaid      = round((float)$loan['paid_amount'] + $amount, 2);
    $newRemaining = round((float)$loan['loan_amount'] - $newPaid, 2);
    $isSettled    = ($newRemaining <= 0);

    // 2. Update loan record
    $db->prepare("
        UPDATE director_loans
        SET paid_amount   = ?,
            status        = ?,
            settled_date  = ?,
            meta_data     = ?
        WHERE sys_id = ?
    ")->execute([
        $newPaid,
        $isSettled ? 'settled' : 'active',
        $isSettled ? $today : null,
        json_encode($meta),
        $loan_sys_id,
    ]);

    // 3. Record director_transactions
    // Borrower: withdraw (money going out toward repayment)
    $dtBorrowerIds = generateIDs('director_transactions');
    $db->prepare("
        INSERT INTO director_transactions
            (uuid, sys_id, director_sys_id, type, amount, note, meta_data)
        VALUES (?, ?, ?, 'withdraw', ?, ?, ?)
    ")->execute([
        $dtBorrowerIds['uuid'], $dtBorrowerIds['sys_id'],
        $loan['borrower_sys_id'],
        $amount,
        "Loan repayment to {$loan['lender_name']} [{$loan_sys_id}]: {$note}",
        json_encode($meta),
    ]);

    // Lender: invest (money coming back in)
    $dtLenderIds = generateIDs('director_transactions');
    $db->prepare("
        INSERT INTO director_transactions
            (uuid, sys_id, director_sys_id, type, amount, note, meta_data)
        VALUES (?, ?, ?, 'invest', ?, ?, ?)
    ")->execute([
        $dtLenderIds['uuid'], $dtLenderIds['sys_id'],
        $loan['lender_sys_id'],
        $amount,
        "Loan repayment from {$loan['borrower_name']} [{$loan_sys_id}]: {$note}",
        json_encode($meta),
    ]);

    // 4. ac_banking_stmts — bank account withdraw (borrower sends money)
    $bankStmt = $db->prepare("SELECT acc_name FROM ac_banking WHERE sys_id = ? LIMIT 1");
    $bankStmt->execute([$bank_account_id]);
    $bankName = $bankStmt->fetchColumn() ?: 'Bank Account';

    $balStmt = $db->prepare("
        SELECT balance FROM ac_banking_stmts
        WHERE ledger_db_id = ? AND is_historical = 0
        ORDER BY date DESC, id DESC LIMIT 1
    ");
    $balStmt->execute([$bank_account_id]);
    $prevBal = (float)$balStmt->fetchColumn();
    if (!$prevBal) {
        $obStmt = $db->prepare("SELECT balance FROM ac_banking_stmts WHERE ledger_db_id = ? AND particular = 'Opening Balance' LIMIT 1");
        $obStmt->execute([$bank_account_id]);
        $prevBal = (float)$obStmt->fetchColumn();
    }

    $stmtIds = generateIDs('ac_banking_stmts');
    $db->prepare("
        INSERT INTO ac_banking_stmts
            (uuid, sys_id, ledger_db_id, name, date, particular,
             withdraw, deposit, balance, transfer_method, related_type, meta_data, is_historical)
        VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?, 'transfer', 7, ?, 0)
    ")->execute([
        $stmtIds['uuid'], $stmtIds['sys_id'],
        $bank_account_id, $bankName,
        $today,
        "Loan Repayment: {$loan['borrower_name']} → {$loan['lender_name']} [{$loan_sys_id}]",
        $amount,
        round($prevBal - $amount, 2),
        json_encode($meta),
    ]);

    $db->commit();

    sendSuccess([
        'loan_sys_id'      => $loan_sys_id,
        'repaid_amount'    => $amount,
        'total_paid'       => $newPaid,
        'remaining'        => $newRemaining,
        'loan_status'      => $isSettled ? 'settled' : 'active',
        'message'          => $isSettled
            ? "Loan fully settled! {$loan['borrower_name']} has repaid all BDT " . number_format((float)$loan['loan_amount'], 2) . " to {$loan['lender_name']}."
            : "Repayment of BDT " . number_format($amount, 2) . " recorded. Remaining: BDT " . number_format($newRemaining, 2),
    ]);

} catch (Exception $e) {
    if ($db->inTransaction()) $db->rollBack();
    sendError('Repayment failed: ' . $e->getMessage(), 500);
}
