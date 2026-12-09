<?php
// POST /api/director_transactions/withdraw.php
session_start();

require_once '../../server/db_connection.php';
require '../../server/uuid_with_system_id_generator.php';
require '../../server/sys_id_generator_v3.php';
require '../../server/generate_meta_data.php';
require_once '../../server/director-calculation.php';

jsonHeaders();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$input = json_decode(file_get_contents('php://input'), true);

if (!$input) {
    sendError('Invalid JSON body');
}

// Validation
$director_sys_id = trim($input['director_id'] ?? '');
$amount          = (float)($input['amount'] ?? 0);
$note            = trim($input['note'] ?? 'Withdrawal');
$bank_account_id = trim($input['bank_account_id'] ?? '');
$transfer_method = strtolower(trim($input['transfer_method'] ?? 'cash'));
$charge_amount   = (float)($input['charge_amount'] ?? 0);
$charge_borne_by = trim($input['charge_borne_by'] ?? ''); // 'director' | 'company'
$instrument_no   = trim($input['instrument_no'] ?? '');
$instrument_date = trim($input['instrument_date'] ?? '');

if (empty($director_sys_id)) sendError('director_sys_id is required');
if ($amount <= 0)             sendError('Amount must be greater than 0');
if (empty($bank_account_id)) sendError('bank_account_id is required');

dirValidateTransferMethod($transfer_method);

if ($charge_amount > 0 && !dirMethodHasCharge($transfer_method)) {
    sendError('This transfer method does not support a bank charge');
}
if ($charge_amount > 0 && !in_array($charge_borne_by, ['director', 'company'], true)) {
    sendError('charge_borne_by must be "director" or "company" when a charge amount is given');
}

$db = $pdo;

try {
    // 1. Verify director exists and get balance
    $stmt = $db->prepare("
        SELECT d.sys_id, d.name, d.status, b.total_investment
        FROM directors d
        JOIN director_balances b ON d.sys_id = b.director_sys_id COLLATE utf8mb4_unicode_ci
        WHERE d.sys_id = ? LIMIT 1
    ");
    $stmt->execute([$director_sys_id]);
    $directorData = $stmt->fetch();

    if (!$directorData) {
        sendError('Director not found or no balance record exists', 404);
    }

    if ($directorData['status'] !== 'active') {
        sendError('Director account is not active');
    }

    if ($amount > (float)$directorData['total_investment']) {
        sendError('Insufficient balance. Max withdrawal: ' . $directorData['total_investment']);
    }

    $directorName = $directorData['name'];
    $today        = date('Y-m-d');
    $actor        = $_SESSION['user_name'] ?? 'system';

    $bankStmt = $db->prepare("SELECT acc_name FROM ac_banking WHERE sys_id = ? LIMIT 1");
    $bankStmt->execute([$bank_account_id]);
    $bankName = $bankStmt->fetchColumn() ?: 'Bank Account';

    $db->beginTransaction();
    $meta = buildMetaData(null, $actor);

    // ================================================================
    // INSTRUMENT METHOD (RTGS / EFT / Cheque / Gateway)
    // Nothing settles now — only a pending instrument row is created.
    // director_transactions / financial_entries / equity ledger /
    // ownership % all wait until this instrument is cleared via the
    // Director Instrument Clearing screen.
    // ================================================================
    if (dirIsInstrumentMethod($transfer_method)) {
        $instrumentSysId = recordDirectorInstrument(
            $db, 'debit', $transfer_method,
            $director_sys_id, $directorName,
            $bank_account_id, $bankName,
            $amount, $today,
            "Director Withdrawal (pending {$transfer_method}): {$directorName} — {$note}",
            $meta, $instrument_no, $instrument_date ?: null
        );

        // Charge is recorded now for reporting; it is actually applied
        // (deducted from director payout, or from company bank) when
        // the instrument is cleared.
        $chargeSysId = null;
        if ($charge_amount > 0) {
            $chargeSysId = recordBankCharge(
                $db, 'director_transactions', $instrumentSysId,
                $transfer_method, $charge_amount,
                $charge_borne_by,
                $charge_borne_by === 'director' ? $director_sys_id : null,
                $charge_borne_by === 'company'  ? $bank_account_id  : null,
                $today,
                "Withdrawal charge — {$directorName} ({$note})",
                $meta
            );
        }

        $db->commit();

        sendSuccess([
            'instrument_sys_id' => $instrumentSysId,
            'charge_sys_id'     => $chargeSysId,
            'status'            => 'pending',
            'message'           => "Withdrawal recorded as a pending {$transfer_method} instrument. Clear it from Director Instrument Clearing to finalize."
        ], 201);
        exit;
    }

    // ================================================================
    // INSTANT METHOD (Cash / NPSB / BFTN) — settles immediately
    // ================================================================

    // 2. Generate Metadata and IDs
    $tranxIdData = generateIDs('director_transactions');

    // 3. Insert into director_transactions
    $insTranx = $db->prepare("
        INSERT INTO director_transactions (uuid, sys_id, director_sys_id, type, amount, note, meta_data)
        VALUES (?, ?, ?, 'withdraw', ?, ?, ?)
    ");
    $insTranx->execute([
        $tranxIdData['uuid'],
        $tranxIdData['sys_id'],
        $director_sys_id,
        $amount,
        $note,
        json_encode($meta)
    ]);

    // 4. Double-entry in financial_entries
    // Debit: equity_drawing (owner draws money OUT → equity decreases)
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
        $director_sys_id, $directorName,
        $today,
        "Director Withdrawal: {$directorName} — {$note}",
        $amount,
        $tranxIdData['sys_id'],
        json_encode($meta)
    ]);

    // Credit: bank (asset decreases)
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
        $director_sys_id, $directorName,
        $today,
        "Director Withdrawal (Bank Cr): {$directorName} — {$note}",
        $amount,
        $tranxIdData['sys_id'],
        json_encode($meta)
    ]);

    // 5. ac_banking_stmts withdrawal — bank account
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

    // Company-borne charge reduces the bank balance by the extra amount too.
    $bankDebit = $amount + (($charge_amount > 0 && $charge_borne_by === 'company') ? $charge_amount : 0);
    $newBalance = $prevBalance - $bankDebit;

    $stmtIds = generateV3IDs($db, 'ac_banking_stmts');
    $db->prepare("
        INSERT INTO ac_banking_stmts
            (uuid, sys_id, ledger_db_id, name, date, particular,
             withdraw, deposit, balance, transfer_method, related_type, meta_data, is_historical)
        VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?, ?, 7, ?, 0)
    ")->execute([
        $stmtIds['uuid'], $stmtIds['sys_id'],
        $bank_account_id, $bankName,
        $today,
        "Director Withdrawal: {$directorName}",
        $bankDebit,
        $newBalance,
        $transfer_method,
        json_encode($meta)
    ]);

    // 5a. Sync ac_banking.balance for the main bank account
    $db->prepare("UPDATE ac_banking SET balance = ? WHERE sys_id = ?")
       ->execute([$newBalance, $bank_account_id]);

    // 5b. ac_banking_stmts — Equity "Contribution by Owner" account withdrawal
    // Director withdraws own capital → owner equity decreases (withdraw side)
    // Director-borne charge reduces the net equity drawn down by that much
    // less bank cash, but the equity side still reflects the gross amount
    // the director is relinquishing ownership for.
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
        $eqNewBal = $eqPrevBal - $amount;

        $eqStmtIds = generateV3IDs($db, 'ac_banking_stmts');
        $db->prepare("
            INSERT INTO ac_banking_stmts
                (uuid, sys_id, ledger_db_id, name, date, particular,
                 withdraw, deposit, balance, transfer_method, related_type, meta_data, is_historical)
            VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?, 'transfer', 7, ?, 0)
        ")->execute([
            $eqStmtIds['uuid'], $eqStmtIds['sys_id'],
            $eqSysId, $eqName,
            $today,
            "Capital Drawing: {$directorName}",
            $amount,
            $eqNewBal,
            json_encode($meta)
        ]);

        // Sync ac_banking.balance for the equity account
        $db->prepare("UPDATE ac_banking SET balance = ? WHERE sys_id = ?")
           ->execute([$eqNewBal, $eqSysId]);
    }

    // 5c. Bank charge logging (if any)
    $chargeSysId = null;
    if ($charge_amount > 0) {
        $chargeSysId = recordBankCharge(
            $db, 'director_transactions', $tranxIdData['sys_id'],
            $transfer_method, $charge_amount,
            $charge_borne_by,
            $charge_borne_by === 'director' ? $director_sys_id : null,
            $charge_borne_by === 'company'  ? $bank_account_id  : null,
            $today,
            "Withdrawal charge — {$directorName} ({$note})",
            $meta
        );
    }

    // 6. Calculate New Total Investment
    $stmtBal = $db->prepare("
        SELECT SUM(CASE WHEN type = 'invest' THEN amount ELSE -amount END) as total
        FROM director_transactions
        WHERE director_sys_id = ?
    ");
    $stmtBal->execute([$director_sys_id]);
    $newTotalInvestment = (float) $stmtBal->fetchColumn();

    $newPercentage = calcOwnership();

    // 7. Update director_balances
    $updBalance = $db->prepare("
        UPDATE director_balances
        SET total_investment = ?,
            total_percentage = ?,
            meta_data = ?
        WHERE director_sys_id = ?
    ");
    $updBalance->execute([
        $newTotalInvestment,
        $newPercentage,
        json_encode($meta),
        $director_sys_id
    ]);

    $db->commit();

    // Net amount the director actually receives (after a director-borne charge)
    $netToDirector = $amount - (($charge_amount > 0 && $charge_borne_by === 'director') ? $charge_amount : 0);

    sendSuccess([
        'transaction_sys_id' => $tranxIdData['sys_id'],
        'director_sys_id'    => $director_sys_id,
        'amount'             => $amount,
        'charge_amount'      => $charge_amount,
        'charge_borne_by'    => $charge_borne_by ?: null,
        'charge_sys_id'      => $chargeSysId,
        'net_to_director'    => $netToDirector,
        'total_investment'   => $newTotalInvestment,
        'ownership_percent'  => $newPercentage,
        'message'            => 'Withdrawal recorded successfully'
    ], 201);

} catch (Exception $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    sendError('Transaction failed: ' . $e->getMessage(), 500);
}
