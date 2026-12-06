<?php
// POST /api/dividends/disburse.php
session_start();

require_once '../../server/db_connection.php';
require_once '../../server/director-calculation.php';
require '../../server/uuid_with_system_id_generator.php';
require '../../server/generate_meta_data.php';

jsonHeaders();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') sendError('Method not allowed', 405);

$input = json_decode(file_get_contents('php://input'), true);
if (!$input) sendError('Invalid JSON body');

$totalProfit     = (float)($input['total_profit'] ?? 0);
$note            = trim($input['note'] ?? '');
$bank_account_id = trim($input['bank_account_id'] ?? '');

if ($totalProfit <= 0)        sendError('total_profit must be greater than 0');
if (empty($bank_account_id)) sendError('bank_account_id is required');

$db  = $pdo;
$today  = date('Y-m-d');
$actor  = $_SESSION['user_name'] ?? 'system';

// 1. Fetch active directors with balances
$query = "
    SELECT
        d.id, d.name, d.sys_id,
        b.total_investment,
        b.total_percentage
    FROM directors d
    JOIN director_balances b ON d.sys_id = b.director_sys_id COLLATE utf8mb4_unicode_ci
    WHERE d.status = 'active'
";
$directors = $db->query($query)->fetchAll();

if (!$directors) sendError('No active directors found', 404);

// 2. Get bank account info
$bankStmt = $db->prepare("SELECT acc_name FROM ac_banking WHERE sys_id = ? LIMIT 1");
$bankStmt->execute([$bank_account_id]);
$bankName = $bankStmt->fetchColumn() ?: 'Bank Account';

$balStmt = $db->prepare("
    SELECT balance FROM ac_banking_stmts
    WHERE ledger_db_id = ? AND is_historical = 0
    ORDER BY date DESC, id DESC LIMIT 1
");
$balStmt->execute([$bank_account_id]);
$prevBalance = (float)$balStmt->fetchColumn();
if (!$prevBalance) {
    $obStmt = $db->prepare("SELECT balance FROM ac_banking_stmts WHERE ledger_db_id = ? AND particular = 'Opening Balance' LIMIT 1");
    $obStmt->execute([$bank_account_id]);
    $prevBalance = (float)$obStmt->fetchColumn();
}

$db->beginTransaction();

try {
    $dividendIds = generateIDs('director_dividends');
    $meta        = buildMetaData(null, $actor);

    // 3. Insert main dividend record
    $stmtMain = $db->prepare("
        INSERT INTO director_dividends (uuid, sys_id, total_profit, note, meta_data)
        VALUES (?, ?, ?, ?, ?)
    ");
    $stmtMain->execute([
        $dividendIds['uuid'],
        $dividendIds['sys_id'],
        $totalProfit,
        $note,
        json_encode($meta)
    ]);

    $detailStmt = $db->prepare("
        INSERT INTO dividend_details
            (uuid, sys_id, dividend_sys_id, director_sys_id, director_name, investment, ownership_percent, amount, meta_data)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $runningBalance = $prevBalance;
    $breakdown      = [];

    // Pre-fetch active loan query (reused per director)
    $loanFetchStmt = $db->prepare("
        SELECT dl.*, ld.name AS lender_name
        FROM director_loans dl
        JOIN directors ld ON ld.sys_id = dl.lender_sys_id COLLATE utf8mb4_unicode_ci
        WHERE dl.borrower_sys_id = ? AND dl.status = 'active'
        ORDER BY dl.start_date ASC
        LIMIT 1
    ");

    foreach ($directors as $dir) {
        $detailIds = generateIDs('director_dividend_details');

        $inv  = (float)$dir['total_investment'];
        $own  = (float)$dir['total_percentage'];
        $amt  = round(($own / 100) * $totalProfit, 2);

        // 4. Insert dividend_details (gross amount — before loan redirect)
        $detailStmt->execute([
            $detailIds['uuid'],
            $detailIds['sys_id'],
            $dividendIds['sys_id'],
            $dir['sys_id'],
            $dir['name'],
            $inv,
            $own,
            $amt,
            json_encode($meta)
        ]);

        // 4b. Record gross dividend in director_transactions
        $dtIds = generateIDs('director_transactions');
        $db->prepare("
            INSERT INTO director_transactions (uuid, sys_id, director_sys_id, type, amount, note, meta_data)
            VALUES (?, ?, ?, 'dividend', ?, ?, ?)
        ")->execute([
            $dtIds['uuid'],
            $dtIds['sys_id'],
            $dir['sys_id'],
            $amt,
            "Dividend ({$own}% of " . number_format($totalProfit, 2) . ")" . ($note ? " — {$note}" : ''),
            json_encode($meta)
        ]);

        // 5. Double-entry: retained_earnings Dr + bank Cr (full gross amount)
        $feRetIds = generateIDs('financial_entries');
        $db->prepare("
            INSERT INTO financial_entries
                (uuid, sys_id, user_sys_id, user_name, user_type,
                 date, purpose, type, account_head,
                 is_paid, is_partial, is_discounted, amount, ref, meta_data)
            VALUES (?, ?, ?, ?, 'director', ?, ?, 'debit', 'retained_earnings',
                    1, 0, 0, ?, ?, ?)
        ")->execute([
            $feRetIds['uuid'], $feRetIds['sys_id'],
            $dir['sys_id'], $dir['name'],
            $today,
            "Dividend to {$dir['name']} ({$own}%) — {$note}",
            $amt,
            $dividendIds['sys_id'],
            json_encode($meta)
        ]);

        $feBankIds = generateIDs('financial_entries');
        $db->prepare("
            INSERT INTO financial_entries
                (uuid, sys_id, user_sys_id, user_name, user_type,
                 date, purpose, type, account_head,
                 is_paid, is_partial, is_discounted, amount, ref, meta_data)
            VALUES (?, ?, ?, ?, 'director', ?, ?, 'credit', 'bank',
                    1, 0, 0, ?, ?, ?)
        ")->execute([
            $feBankIds['uuid'], $feBankIds['sys_id'],
            $dir['sys_id'], $dir['name'],
            $today,
            "Dividend Payment (Bank Cr): {$dir['name']}",
            $amt,
            $dividendIds['sys_id'],
            json_encode($meta)
        ]);

        // ── Phase 4: Loan redirect check ─────────────────────────────
        // Does this director (borrower) have an active loan?
        $loanFetchStmt->execute([$dir['sys_id']]);
        $activeLoan = $loanFetchStmt->fetch();

        $loanRedirectAmt = 0;
        $loanNote        = null;

        if ($activeLoan) {
            $remaining  = round((float)$activeLoan['loan_amount'] - (float)$activeLoan['paid_amount'], 2);
            $redirectPct = (float)$activeLoan['repayment_pct'];

            // Amount to redirect = repayment_pct% of gross dividend
            $proposed = round($amt * ($redirectPct / 100), 2);

            // Cannot redirect more than what's remaining on the loan
            $loanRedirectAmt = min($proposed, $remaining);

            if ($loanRedirectAmt > 0) {
                $loanNote = "Loan redirect {$redirectPct}% of dividend to {$activeLoan['lender_name']} [{$activeLoan['sys_id']}]";

                // Update loan paid_amount
                $newLoanPaid      = round((float)$activeLoan['paid_amount'] + $loanRedirectAmt, 2);
                $newLoanRemaining = round((float)$activeLoan['loan_amount'] - $newLoanPaid, 2);
                $loanNowSettled   = ($newLoanRemaining <= 0);

                $db->prepare("
                    UPDATE director_loans
                    SET paid_amount  = ?,
                        status       = ?,
                        settled_date = ?,
                        meta_data    = ?
                    WHERE sys_id = ?
                ")->execute([
                    $newLoanPaid,
                    $loanNowSettled ? 'settled' : 'active',
                    $loanNowSettled ? $today : null,
                    json_encode($meta),
                    $activeLoan['sys_id'],
                ]);

                // director_transactions — borrower: loan_repay deduct
                $dtRepayIds = generateIDs('director_transactions');
                $db->prepare("
                    INSERT INTO director_transactions (uuid, sys_id, director_sys_id, type, amount, note, meta_data)
                    VALUES (?, ?, ?, 'withdraw', ?, ?, ?)
                ")->execute([
                    $dtRepayIds['uuid'], $dtRepayIds['sys_id'],
                    $dir['sys_id'],
                    $loanRedirectAmt,
                    "Loan repayment (from dividend) to {$activeLoan['lender_name']} [{$activeLoan['sys_id']}]",
                    json_encode($meta),
                ]);

                // director_transactions — lender: receive redirect
                $dtLenderIds = generateIDs('director_transactions');
                $db->prepare("
                    INSERT INTO director_transactions (uuid, sys_id, director_sys_id, type, amount, note, meta_data)
                    VALUES (?, ?, ?, 'invest', ?, ?, ?)
                ")->execute([
                    $dtLenderIds['uuid'], $dtLenderIds['sys_id'],
                    $activeLoan['lender_sys_id'],
                    $loanRedirectAmt,
                    "Loan repayment received from {$dir['name']} (via dividend) [{$activeLoan['sys_id']}]",
                    json_encode($meta),
                ]);
            }
        }
        // ── End loan redirect ─────────────────────────────────────────

        // Actual cash to director = gross dividend − loan redirect
        $dirActualAmt = round($amt - $loanRedirectAmt, 2);

        // 6. ac_banking_stmts — borrower gets dirActualAmt
        $runningBalance -= $dirActualAmt;
        $stmtIds = generateIDs('ac_banking_stmts');
        $db->prepare("
            INSERT INTO ac_banking_stmts
                (uuid, sys_id, ledger_db_id, name, date, particular,
                 withdraw, deposit, balance, transfer_method, related_type, meta_data, is_historical)
            VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?, 'cash', 7, ?, 0)
        ")->execute([
            $stmtIds['uuid'], $stmtIds['sys_id'],
            $bank_account_id, $bankName,
            $today,
            "Dividend: {$dir['name']} ({$own}%)" . ($loanRedirectAmt > 0 ? " [net after loan redirect]" : ''),
            $dirActualAmt,
            $runningBalance,
            json_encode($meta)
        ]);

        // 6b. If loan redirect happened — separate banking entry for lender
        if ($loanRedirectAmt > 0) {
            $runningBalance -= $loanRedirectAmt;
            $lenderStmtIds = generateIDs('ac_banking_stmts');
            $db->prepare("
                INSERT INTO ac_banking_stmts
                    (uuid, sys_id, ledger_db_id, name, date, particular,
                     withdraw, deposit, balance, transfer_method, related_type, meta_data, is_historical)
                VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?, 'transfer', 7, ?, 0)
            ")->execute([
                $lenderStmtIds['uuid'], $lenderStmtIds['sys_id'],
                $bank_account_id, $bankName,
                $today,
                "Loan redirect: {$dir['name']} → {$activeLoan['lender_name']} [{$activeLoan['sys_id']}]",
                $loanRedirectAmt,
                $runningBalance,
                json_encode($meta)
            ]);
        }

        $breakdown[] = [
            'director_sys_id'    => $dir['sys_id'],
            'director_name'      => $dir['name'],
            'investment'         => $inv,
            'ownership_percent'  => $own,
            'dividend_amount'    => $amt,
            'loan_redirect'      => $loanRedirectAmt,
            'actual_received'    => $dirActualAmt,
            'loan_note'          => $loanNote,
        ];
    }

    $db->commit();

    sendSuccess([
        'dividend_sys_id' => $dividendIds['sys_id'],
        'total_profit'    => $totalProfit,
        'breakdown'       => $breakdown,
    ], 201);

} catch (Exception $e) {
    if ($db->inTransaction()) $db->rollBack();
    sendError('Disburse failed: ' . $e->getMessage(), 500);
}