<?php
// POST /api/director_transactions/invest.php
session_start();

require_once '../../server/db_connection.php';
require '../../server/uuid_with_system_id_generator.php';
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

if (empty($director_sys_id)) sendError('director_sys_id is required');
if ($amount <= 0)             sendError('Amount must be greater than 0');
if (empty($bank_account_id)) sendError('bank_account_id is required');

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

    $db->beginTransaction();

    // 2. Generate Metadata and IDs
    $meta        = buildMetaData(null, $actor);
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
    $feEquityIds = generateIDs('financial_entries');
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
    $feBankIds = generateIDs('financial_entries');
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
    // Get bank account name
    $bankStmt = $db->prepare("SELECT acc_name FROM ac_banking WHERE sys_id = ? LIMIT 1");
    $bankStmt->execute([$bank_account_id]);
    $bankName = $bankStmt->fetchColumn() ?: 'Bank Account';

    // Get latest balance for this account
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
    $newBalance = $prevBalance + $amount;

    $stmtIds = generateIDs('ac_banking_stmts');
    $db->prepare("
        INSERT INTO ac_banking_stmts
            (uuid, sys_id, ledger_db_id, name, date, particular,
             withdraw, deposit, balance, transfer_method, related_type, meta_data, is_historical)
        VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, 'cash', 7, ?, 0)
    ")->execute([
        $stmtIds['uuid'], $stmtIds['sys_id'],
        $bank_account_id, $bankName,
        $today,
        "Director Investment: {$directorName}",
        $amount,
        $newBalance,
        json_encode($meta)
    ]);

    // 5b. ac_banking_stmts — Equity "Contribution by Owner" account deposit
    // Director invest → owner equity increases (deposit/credit side)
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

        $eqStmtIds = generateIDs('ac_banking_stmts');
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