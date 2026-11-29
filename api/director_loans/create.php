<?php
// POST /api/director_loans/create.php
//
// Creates an internal loan record: lender (X8) → borrower (X1).
// Ownership % is never touched here.
//
// Body (JSON):
// {
//   "lender_sys_id":   "DIR-...",
//   "borrower_sys_id": "DIR-...",
//   "loan_amount":     50000,
//   "repayment_pct":   50,          // % of borrower's dividend redirected each cycle (default 100)
//   "repayment_method": "dividend_redirect",  // or "manual"
//   "start_date":      "2026-11-23",
//   "note":            "X8 paid initial investment for X1"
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

// ── Validate ──────────────────────────────────────────────
$lender_sys_id    = trim($input['lender_sys_id']   ?? '');
$borrower_sys_id  = trim($input['borrower_sys_id'] ?? '');
$loan_amount      = (float)($input['loan_amount']  ?? 0);
$repayment_pct    = (float)($input['repayment_pct'] ?? 100);
$repayment_method = in_array($input['repayment_method'] ?? 'dividend_redirect',
                        ['dividend_redirect', 'manual'])
                    ? $input['repayment_method'] : 'dividend_redirect';
$start_date       = trim($input['start_date'] ?? date('Y-m-d'));
$note             = trim($input['note'] ?? '');

if (empty($lender_sys_id))   sendError('lender_sys_id is required');
if (empty($borrower_sys_id)) sendError('borrower_sys_id is required');
if ($lender_sys_id === $borrower_sys_id) sendError('Lender and borrower cannot be the same director');
if ($loan_amount <= 0)       sendError('loan_amount must be greater than 0');
if ($repayment_pct <= 0 || $repayment_pct > 100) sendError('repayment_pct must be between 1 and 100');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date)) sendError('Invalid start_date format (YYYY-MM-DD)');

$db    = $pdo;
$actor = $_SESSION['user_name'] ?? 'system';

try {
    // 1. Verify both directors exist and are active
    $stmtChk = $db->prepare("SELECT sys_id, name FROM directors WHERE sys_id = ? AND status = 'active' LIMIT 1");

    $stmtChk->execute([$lender_sys_id]);
    $lender = $stmtChk->fetch();
    if (!$lender) sendError('Lender director not found or not active', 404);

    $stmtChk->execute([$borrower_sys_id]);
    $borrower = $stmtChk->fetch();
    if (!$borrower) sendError('Borrower director not found or not active', 404);

    // 2. Check no existing active loan between same pair
    $dupChk = $db->prepare("
        SELECT id FROM director_loans
        WHERE lender_sys_id = ? AND borrower_sys_id = ? AND status = 'active'
        LIMIT 1
    ");
    $dupChk->execute([$lender_sys_id, $borrower_sys_id]);
    if ($dupChk->fetch()) {
        sendError('An active loan already exists between these two directors. Settle it before creating a new one.');
    }

    // 3. Generate IDs
    $ids  = generateIDs('director_loans');
    $meta = buildMetaData(null, $actor);

    // 4. Insert loan record
    $db->prepare("
        INSERT INTO director_loans
            (uuid, sys_id, lender_sys_id, borrower_sys_id,
             loan_amount, paid_amount,
             repayment_method, repayment_pct,
             status, start_date, note, meta_data)
        VALUES (?, ?, ?, ?, ?, 0, ?, ?, 'active', ?, ?, ?)
    ")->execute([
        $ids['uuid'],
        $ids['sys_id'],
        $lender_sys_id,
        $borrower_sys_id,
        $loan_amount,
        $repayment_method,
        $repayment_pct,
        $start_date,
        $note ?: null,
        json_encode($meta),
    ]);

    sendSuccess([
        'loan_sys_id'      => $ids['sys_id'],
        'lender_sys_id'    => $lender_sys_id,
        'lender_name'      => $lender['name'],
        'borrower_sys_id'  => $borrower_sys_id,
        'borrower_name'    => $borrower['name'],
        'loan_amount'      => $loan_amount,
        'repayment_method' => $repayment_method,
        'repayment_pct'    => $repayment_pct,
        'start_date'       => $start_date,
        'status'           => 'active',
        'message'          => "Loan of BDT " . number_format($loan_amount, 2)
                              . " from {$lender['name']} to {$borrower['name']} recorded."
                              . ($repayment_method === 'dividend_redirect'
                                 ? " {$repayment_pct}% of {$borrower['name']}'s dividend will be redirected each cycle."
                                 : ' Manual repayment mode.'),
    ], 201);

} catch (Exception $e) {
    sendError('Loan creation failed: ' . $e->getMessage(), 500);
}
