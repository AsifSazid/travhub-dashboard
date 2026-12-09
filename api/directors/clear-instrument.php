<?php
// POST /api/directors/clear-instrument.php
// Clears a pending director instrument (RTGS/EFT/Cheque/Gateway) created
// by invest.php / withdraw.php / collective-reinvest.php, and finalizes
// the director_transactions + financial_entries + equity ledger +
// ownership % + bank balance movement that was deferred until clearance.
//
// This is a SEPARATE endpoint from api/acc-instrument-tracking/process-cleared.php
// (the existing generic a2a/a2p/client/vendor/payment clearing engine),
// because that file has no 'director' branch and touching it risked
// breaking the working vendor/client/payment clearing flows. Director
// instruments are tagged payment_to='director' so the two never collide.
//
// Body: { "sys_id": "<ac_instrument_tracking.sys_id>" }

session_start();

require_once '../../server/db_connection.php';
require_once '../../server/uuid_with_system_id_generator.php';
require_once '../../server/sys_id_generator_v3.php';
require_once '../../server/generate_meta_data.php';
require_once '../../server/director-calculation.php';

jsonHeaders();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$input  = json_decode(file_get_contents('php://input'), true);
$sys_id = trim($input['sys_id'] ?? '');

if (empty($sys_id)) sendError('sys_id is required');

$db     = $pdo;
$actor  = $_SESSION['user_name'] ?? 'system';
$today  = date('Y-m-d');

try {
    $db->beginTransaction();

    // Lock the instrument row
    $instStmt = $db->prepare("
        SELECT sys_id, instrument_type, trnx_type, instrument_no,
               related_from, related_to, payment_to, amount, status, meta_data
        FROM ac_instrument_tracking
        WHERE sys_id = ? AND payment_to = 'director'
        FOR UPDATE
    ");
    $instStmt->execute([$sys_id]);
    $inst = $instStmt->fetch(PDO::FETCH_ASSOC);

    if (!$inst) {
        sendError('Director instrument not found', 404);
    }
    if ($inst['status'] === 'cleared') {
        sendError('Instrument already cleared');
    }

    $transferMethod = strtolower($inst['instrument_type']);
    $direction      = $inst['trnx_type']; // 'debit' = withdraw, 'credit' = invest/reinvest
    $amount         = (float)$inst['amount'];

    [$bank_account_id, $bankName]      = array_pad(explode('||', $inst['related_from'] ?? ''), 2, '');
    [$director_sys_id, $directorName]  = array_pad(explode('||', $inst['related_to'] ?? ''), 2, '');
    $bank_account_id  = trim($bank_account_id);
    $bankName         = trim($bankName) ?: 'Bank Account';
    $director_sys_id  = trim($director_sys_id);
    $directorName     = trim($directorName);

    if (empty($director_sys_id) || empty($bank_account_id)) {
        sendError('Instrument is missing director or bank account reference — cannot clear');
    }

    // Does this instrument have an associated bank charge logged against it?
    $chgStmt = $db->prepare("
        SELECT sys_id, charge_amount, borne_by, borne_by_ref, bank_account_id
        FROM bank_charges
        WHERE source_module = 'director_transactions' AND source_ref = ?
        LIMIT 1
    ");
    $chgStmt->execute([$sys_id]);
    $charge = $chgStmt->fetch(PDO::FETCH_ASSOC);
    $chargeAmount  = $charge ? (float)$charge['charge_amount'] : 0;
    $chargeBorneBy = $charge ? $charge['borne_by'] : null;

    $meta = buildMetaData($inst['meta_data'] ?? null, $actor);

    // 1. director_transactions
    $tranxType = ($direction === 'debit') ? 'withdraw' : ($direction === 'credit' ? 'invest' : null);
    if (!$tranxType) sendError('Unrecognized instrument direction');

    $tranxIdData = generateIDs('director_transactions');
    $db->prepare("
        INSERT INTO director_transactions (uuid, sys_id, director_sys_id, type, amount, note, meta_data)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ")->execute([
        $tranxIdData['uuid'], $tranxIdData['sys_id'],
        $director_sys_id, $tranxType, $amount,
        "Cleared {$transferMethod} instrument {$sys_id}",
        json_encode($meta)
    ]);

    // 2. Bank account balance + statement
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

    if ($direction === 'debit') {
        // Withdraw clearing: money leaves the bank. Company-borne charge
        // adds to the debit; director-borne charge doesn't touch the bank.
        $bankMove   = $amount + (($chargeAmount > 0 && $chargeBorneBy === 'company') ? $chargeAmount : 0);
        $newBalance = $prevBalance - $bankMove;
        $withdrawCol = $bankMove; $depositCol = 0;
    } else {
        // Invest/reinvest clearing: money enters the bank, net of a
        // company-borne charge.
        $bankMove   = $amount - (($chargeAmount > 0 && $chargeBorneBy === 'company') ? $chargeAmount : 0);
        $newBalance = $prevBalance + $bankMove;
        $withdrawCol = 0; $depositCol = $bankMove;
    }

    $stmtIds = generateV3IDs($db, 'ac_banking_stmts');
    $db->prepare("
        INSERT INTO ac_banking_stmts
            (uuid, sys_id, ledger_db_id, name, date, particular,
             withdraw, deposit, balance, transfer_method, related_type, meta_data, is_historical)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 7, ?, 0)
    ")->execute([
        $stmtIds['uuid'], $stmtIds['sys_id'],
        $bank_account_id, $bankName, $today,
        "Director " . ($direction === 'debit' ? 'Withdrawal' : 'Investment') . " Cleared ({$transferMethod}): {$directorName}",
        $withdrawCol, $depositCol, $newBalance, $transferMethod,
        json_encode($meta)
    ]);
    $db->prepare("UPDATE ac_banking SET balance = ? WHERE sys_id = ?")
       ->execute([$newBalance, $bank_account_id]);

    // 3. financial_entries double-entry + equity ledger
    if ($direction === 'debit') {
        // Withdraw: equity_drawing Dr, bank Cr
        $feDrawIds = generateV3IDs($db, 'financial_entries');
        $db->prepare("
            INSERT INTO financial_entries
                (uuid, sys_id, user_sys_id, user_name, user_type,
                 date, purpose, type, account_head,
                 is_paid, is_partial, is_discounted, amount, ref, meta_data)
            VALUES (?, ?, ?, ?, 'director', ?, ?, 'debit', 'equity_drawing',
                    1, 0, 0, ?, ?, ?)
        ")->execute([
            $feDrawIds['uuid'], $feDrawIds['sys_id'],
            $director_sys_id, $directorName, $today,
            "Director Withdrawal Cleared: {$directorName}",
            $amount, $tranxIdData['sys_id'], json_encode($meta)
        ]);

        $feBankIds = generateV3IDs($db, 'financial_entries');
        $db->prepare("
            INSERT INTO financial_entries
                (uuid, sys_id, user_sys_id, user_name, user_type,
                 date, purpose, type, account_head,
                 is_paid, is_partial, is_discounted, amount, ref, meta_data)
            VALUES (?, ?, ?, ?, 'director', ?, ?, 'credit', 'bank',
                    1, 0, 0, ?, ?, ?)
        ")->execute([
            $feBankIds['uuid'], $feBankIds['sys_id'],
            $director_sys_id, $directorName, $today,
            "Director Withdrawal Cleared (Bank Cr): {$directorName}",
            $amount, $tranxIdData['sys_id'], json_encode($meta)
        ]);
    } else {
        // Invest/reinvest: equity_capital Cr, bank Dr
        $feEquityIds = generateV3IDs($db, 'financial_entries');
        $db->prepare("
            INSERT INTO financial_entries
                (uuid, sys_id, user_sys_id, user_name, user_type,
                 date, purpose, type, account_head,
                 is_paid, is_partial, is_discounted, amount, ref, meta_data)
            VALUES (?, ?, ?, ?, 'director', ?, ?, 'credit', 'equity_capital',
                    1, 0, 0, ?, ?, ?)
        ")->execute([
            $feEquityIds['uuid'], $feEquityIds['sys_id'],
            $director_sys_id, $directorName, $today,
            "Director Investment Cleared: {$directorName}",
            $amount, $tranxIdData['sys_id'], json_encode($meta)
        ]);

        $feBankIds = generateV3IDs($db, 'financial_entries');
        $db->prepare("
            INSERT INTO financial_entries
                (uuid, sys_id, user_sys_id, user_name, user_type,
                 date, purpose, type, account_head,
                 is_paid, is_partial, is_discounted, amount, ref, meta_data)
            VALUES (?, ?, ?, ?, 'director', ?, ?, 'debit', 'bank',
                    1, 0, 0, ?, ?, ?)
        ")->execute([
            $feBankIds['uuid'], $feBankIds['sys_id'],
            $director_sys_id, $directorName, $today,
            "Director Investment Cleared (Bank Dr): {$directorName}",
            $amount, $tranxIdData['sys_id'], json_encode($meta)
        ]);
    }

    // 4. Equity "Contribution by Owner" ledger mirror (gross amount)
    $eqRow = $db->prepare("SELECT sys_id, acc_name FROM ac_banking WHERE category = 'Equity' LIMIT 1");
    $eqRow->execute();
    $equityAccount = $eqRow->fetch();

    if ($equityAccount) {
        $eqSysId = $equityAccount['sys_id'];
        $eqName  = $equityAccount['acc_name'];

        $eqBalStmt = $db->prepare("
            SELECT balance FROM ac_banking_stmts
            WHERE ledger_db_id = ? AND is_historical = 0
            ORDER BY date DESC, id DESC LIMIT 1
        ");
        $eqBalStmt->execute([$eqSysId]);
        $eqPrevBal = (float)$eqBalStmt->fetchColumn();
        if (!$eqPrevBal) {
            $eqObStmt = $db->prepare("SELECT balance FROM ac_banking_stmts WHERE ledger_db_id = ? AND particular = 'Opening Balance' LIMIT 1");
            $eqObStmt->execute([$eqSysId]);
            $eqPrevBal = (float)$eqObStmt->fetchColumn();
        }
        $eqNewBal = ($direction === 'debit') ? ($eqPrevBal - $amount) : ($eqPrevBal + $amount);

        $eqStmtIds = generateV3IDs($db, 'ac_banking_stmts');
        $db->prepare("
            INSERT INTO ac_banking_stmts
                (uuid, sys_id, ledger_db_id, name, date, particular,
                 withdraw, deposit, balance, transfer_method, related_type, meta_data, is_historical)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'transfer', 7, ?, 0)
        ")->execute([
            $eqStmtIds['uuid'], $eqStmtIds['sys_id'],
            $eqSysId, $eqName, $today,
            ($direction === 'debit' ? "Capital Drawing (Cleared): " : "Capital Contribution (Cleared): ") . $directorName,
            $direction === 'debit' ? $amount : 0,
            $direction === 'debit' ? 0 : $amount,
            $eqNewBal,
            json_encode($meta)
        ]);

        $db->prepare("UPDATE ac_banking SET balance = ? WHERE sys_id = ?")
           ->execute([$eqNewBal, $eqSysId]);
    }

    // 5. director_balances.total_investment + ownership %
    $stmtBal = $db->prepare("
        SELECT SUM(CASE WHEN type IN ('invest', 'reinvest') THEN amount ELSE -amount END) as total
        FROM director_transactions WHERE director_sys_id = ?
    ");
    $stmtBal->execute([$director_sys_id]);
    $newTotalInvestment = (float)$stmtBal->fetchColumn();

    if ($direction === 'credit') {
        // Investment clearing can change headcount's active status implicitly
        // only if this is the director's first investment — resync defensively.
        resyncAllOwnership();
    }
    $newPercentage = calcOwnership();

    $db->prepare("
        UPDATE director_balances
        SET total_investment = ?, total_percentage = ?, meta_data = ?
        WHERE director_sys_id = ?
    ")->execute([$newTotalInvestment, $newPercentage, json_encode($meta), $director_sys_id]);

    // 6. Mark instrument cleared
    $db->prepare("
        UPDATE ac_instrument_tracking
        SET status = 'cleared', cleared_at = NOW(), cleared_by = ?,
            cleared_transaction_id = ?, meta_data = ?, updated_at = NOW()
        WHERE sys_id = ?
    ")->execute([$actor, $tranxIdData['sys_id'], json_encode($meta), $sys_id]);

    $db->commit();

    sendSuccess([
        'transaction_sys_id' => $tranxIdData['sys_id'],
        'director_sys_id'    => $director_sys_id,
        'type'               => $tranxType,
        'amount'             => $amount,
        'charge_amount'      => $chargeAmount,
        'charge_borne_by'    => $chargeBorneBy,
        'total_investment'   => $newTotalInvestment,
        'ownership_percent'  => $newPercentage,
        'message'            => 'Instrument cleared and director accounts updated'
    ], 200);

} catch (Exception $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    sendError('Clearing failed: ' . $e->getMessage(), 500);
}
