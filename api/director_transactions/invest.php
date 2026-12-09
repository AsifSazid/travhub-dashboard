<?php
// POST /api/director_transactions/invest.php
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
$note            = trim($input['note'] ?? 'Investment');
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
    // 1. Verify director exists and get name
    $stmt = $db->prepare("SELECT sys_id, name FROM directors WHERE sys_id = ? AND status = 'active' LIMIT 1");
    $stmt->execute([$director_sys_id]);
    $director = $stmt->fetch();

    if (!$director) {
        sendError('Active director not found', 404);
    }

    $directorName = $director['name'];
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
            $db, 'credit', $transfer_method,
            $director_sys_id, $directorName,
            $bank_account_id, $bankName,
            $amount, $today,
            "Director Investment (pending {$transfer_method}): {$directorName} — {$note}",
            $meta, $instrument_no, $instrument_date ?: null
        );

        $chargeSysId = null;
        if ($charge_amount > 0) {
            $chargeSysId = recordBankCharge(
                $db, 'director_transactions', $instrumentSysId,
                $transfer_method, $charge_amount,
                $charge_borne_by,
                $charge_borne_by === 'director' ? $director_sys_id : null,
                $charge_borne_by === 'company'  ? $bank_account_id  : null,
                $today,
                "Investment charge — {$directorName} ({$note})",
                $meta
            );
        }

        $db->commit();

        sendSuccess([
            'instrument_sys_id' => $instrumentSysId,
            'charge_sys_id'     => $chargeSysId,
            'status'            => 'pending',
            'message'           => "Investment recorded as a pending {$transfer_method} instrument. Clear it from Director Instrument Clearing to finalize."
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
        VALUES (?, ?, ?, 'invest', ?, ?, ?)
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
    // Credit: equity_capital (owner brings money IN → equity increases)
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
        $director_sys_id, $directorName,
        $today,
        "Director Investment: {$directorName} — {$note}",
        $amount,
        $tranxIdData['sys_id'],
        json_encode($meta)
    ]);

    // Debit: bank (asset increases)
    // Company-borne charge means the bank only nets (amount - charge).
    $bankCredit = $amount - (($charge_amount > 0 && $charge_borne_by === 'company') ? $charge_amount : 0);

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
        $director_sys_id, $directorName,
        $today,
        "Director Investment (Bank Dr): {$directorName} — {$note}",
        $amount,
        $tranxIdData['sys_id'],
        json_encode($meta)
    ]);

    // 5. ac_banking_stmts deposit — bank account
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
    $newBalance = $prevBalance + $bankCredit;

    $stmtIds = generateV3IDs($db, 'ac_banking_stmts');
    $db->prepare("
        INSERT INTO ac_banking_stmts
            (uuid, sys_id, ledger_db_id, name, date, particular,
             withdraw, deposit, balance, transfer_method, related_type, meta_data, is_historical)
        VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, ?, 7, ?, 0)
    ")->execute([
        $stmtIds['uuid'], $stmtIds['sys_id'],
        $bank_account_id, $bankName,
        $today,
        "Director Investment: {$directorName}",
        $bankCredit,
        $newBalance,
        $transfer_method,
        json_encode($meta)
    ]);

    // 5a. Sync ac_banking.balance for the main bank account
    $db->prepare("UPDATE ac_banking SET balance = ? WHERE sys_id = ?")
       ->execute([$newBalance, $bank_account_id]);

    // 5b. ac_banking_stmts — Equity "Contribution by Owner" account deposit
    // Director invest → owner equity increases by the full gross amount
    // (ownership is earned on the gross contribution regardless of who
    // bore the transfer charge).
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
        $eqNewBal = $eqPrevBal + $amount;

        $eqStmtIds = generateV3IDs($db, 'ac_banking_stmts');
        $db->prepare("
            INSERT INTO ac_banking_stmts
                (uuid, sys_id, ledger_db_id, name, date, particular,
                 withdraw, deposit, balance, transfer_method, related_type, meta_data, is_historical)
            VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, 'transfer', 7, ?, 0)
        ")->execute([
            $eqStmtIds['uuid'], $eqStmtIds['sys_id'],
            $eqSysId, $eqName,
            $today,
            "Capital Contribution: {$directorName}",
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
            "Investment charge — {$directorName} ({$note})",
            $meta
        );
    }

    // 6. Calculate new total investment for this director
    $stmtBal = $db->prepare("
        SELECT SUM(CASE WHEN type = 'invest' THEN amount ELSE -amount END) as total
        FROM director_transactions
        WHERE director_sys_id = ?
    ");
    $stmtBal->execute([$director_sys_id]);
    $newTotalInvestment = (float) $stmtBal->fetchColumn();

    // Phase 1: ownership = 100 / count(active_directors) — equal for all
    // resyncAllOwnership() updates ALL active directors at once
    resyncAllOwnership();
    $newPercentage = calcOwnership();

    // Also update this director's total_investment in director_balances
    $updBalance = $db->prepare("
        UPDATE director_balances
        SET total_investment = ?,
            meta_data = ?
        WHERE director_sys_id = ?
    ");
    $updBalance->execute([
        $newTotalInvestment,
        json_encode($meta),
        $director_sys_id
    ]);

    $db->commit();

    // Check if amount exceeds director quota (excess → investor model)
    $quota       = getDirectorQuota();
    $overQuota   = ($amount > $quota && $quota > 0) ? round($amount - $quota, 2) : 0;

    sendSuccess([
        'transaction_sys_id' => $tranxIdData['sys_id'],
        'director_sys_id'    => $director_sys_id,
        'amount'             => $amount,
        'charge_amount'      => $charge_amount,
        'charge_borne_by'    => $charge_borne_by ?: null,
        'charge_sys_id'      => $chargeSysId,
        'total_investment'   => $newTotalInvestment,
        'ownership_percent'  => $newPercentage,
        'over_quota_amount'  => $overQuota,
        'over_quota_note'    => $overQuota > 0
            ? 'BDT ' . number_format($overQuota, 2) . ' exceeds director quota — route to investor model'
            : null,
        'message'            => 'Investment recorded successfully'
    ], 201);

} catch (Exception $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    sendError('Transaction failed: ' . $e->getMessage(), 500);
}
