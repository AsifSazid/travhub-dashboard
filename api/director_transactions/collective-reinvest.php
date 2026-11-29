<?php
// POST /api/director_transactions/collective-reinvest.php
//
// Batch reinvestment for one or more directors.
// Two sources:
//
//   source = "dividend"
//     Director(s) forgo cash dividend — money stays in the company.
//     No bank movement. Double-entry: retained_earnings Dr + equity_capital Cr.
//     Optionally reference the dividend_sys_id that generated this reinvestment.
//
//   source = "manual"
//     Director(s) physically bring cash/transfer — standard invest flow.
//     Bank deposit + equity entry per invest.php pattern.
//     bank_account_id is REQUIRED for this source.
//
// Body:
//   {
//     "entries": [
//       { "director_sys_id": "THR-DI-26-00K001", "amount": 50000 },
//       { "director_sys_id": "THR-DI-26-00K002", "amount": 75000 }
//     ],
//     "source":          "dividend",          // "dividend" | "manual"
//     "dividend_sys_id": "THR-DD-26-00K001",  // optional — links to disbursement
//     "bank_account_id": 123,                 // required for source=manual
//     "bank_name":       "Standard Bank",     // required for source=manual
//     "note":            "Q4 2026 reinvestment",
//     "actor":           "admin_user"
//   }

require_once '../../server/db_connection.php';
require_once '../../server/uuid_with_system_id_generator.php';
require_once '../../server/generate_meta_data.php';
require_once '../../server/director-calculation.php';

jsonHeaders();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') sendError('Method not allowed', 405);

$input = json_decode(file_get_contents('php://input'), true);
if (!$input) sendError('Invalid JSON body');

$db = $pdo;

// ── Inputs ───────────────────────────────────────────────────
$entries        = $input['entries']        ?? [];
$source         = $input['source']         ?? 'dividend';
$dividend_sys_id = trim($input['dividend_sys_id'] ?? '');
$bank_account_id = (int)($input['bank_account_id'] ?? 0);
$bankName       = trim($input['bank_name'] ?? '');
$note           = trim($input['note'] ?? 'Dividend Reinvestment');
$actor          = $input['actor'] ?? 'system_admin';
$today          = date('Y-m-d');

// ── Validate source ──────────────────────────────────────────
if (!in_array($source, ['dividend', 'manual'])) {
    sendError("source must be 'dividend' or 'manual'");
}
if ($source === 'manual' && !$bank_account_id) {
    sendError('bank_account_id is required for manual reinvestment');
}
if ($source === 'manual' && !$bankName) {
    sendError('bank_name is required for manual reinvestment');
}

// ── Validate entries array ───────────────────────────────────
if (empty($entries) || !is_array($entries)) {
    sendError('entries array is required and must not be empty');
}
foreach ($entries as $i => $e) {
    if (empty($e['director_sys_id'])) sendError("entries[{$i}].director_sys_id is required");
    if ((float)($e['amount'] ?? 0) <= 0) sendError("entries[{$i}].amount must be > 0");
}

// ── Validate dividend_sys_id if provided ─────────────────────
if ($dividend_sys_id) {
    $divCheck = $db->prepare("SELECT 1 FROM director_dividends WHERE sys_id = ? LIMIT 1");
    $divCheck->execute([$dividend_sys_id]);
    if (!$divCheck->fetchColumn()) sendError("dividend_sys_id '{$dividend_sys_id}' not found");
}

// ── Bank balance lookup (manual only) ───────────────────────
$prevBalance    = 0;
$runningBalance = 0;
if ($source === 'manual') {
    $balStmt = $db->prepare("
        SELECT balance FROM ac_banking_stmts
        WHERE ledger_db_id = ? AND is_historical = 0
        ORDER BY date DESC, id DESC LIMIT 1
    ");
    $balStmt->execute([$bank_account_id]);
    $prevBalance = (float)($balStmt->fetchColumn() ?: 0);
    if (!$prevBalance) {
        $obStmt = $db->prepare("
            SELECT balance FROM ac_banking_stmts
            WHERE ledger_db_id = ? AND particular = 'Opening Balance' LIMIT 1
        ");
        $obStmt->execute([$bank_account_id]);
        $prevBalance = (float)($obStmt->fetchColumn() ?: 0);
    }
    $runningBalance = $prevBalance;
}

// ── Equity account (for bank stmt mirror) ────────────────────
$eqRow = $db->prepare("SELECT sys_id, acc_name FROM ac_banking WHERE category = 'Equity' LIMIT 1");
$eqRow->execute();
$equityAccount = $eqRow->fetch();

$meta      = buildMetaData(null, $actor);
$breakdown = [];
$totalReinvested = 0;

$db->beginTransaction();

try {
    foreach ($entries as $entry) {
        $director_sys_id = trim($entry['director_sys_id']);
        $amount          = round((float)$entry['amount'], 2);

        // ── Verify director is active ────────────────────────
        $dirStmt = $db->prepare("
            SELECT sys_id, name FROM directors
            WHERE sys_id = ? AND status = 'active' LIMIT 1
        ");
        $dirStmt->execute([$director_sys_id]);
        $director = $dirStmt->fetch();

        if (!$director) {
            $db->rollBack();
            sendError("Active director not found: {$director_sys_id}");
        }

        $directorName = $director['name'];

        // ── 1. director_transactions — type: reinvest ────────
        $txIds = generateIDs('director_transactions');
        $db->prepare("
            INSERT INTO director_transactions
                (uuid, sys_id, director_sys_id, type, amount, note, meta_data)
            VALUES (?, ?, ?, 'reinvest', ?, ?, ?)
        ")->execute([
            $txIds['uuid'], $txIds['sys_id'],
            $director_sys_id,
            $amount,
            $note . ($dividend_sys_id ? " [ref: {$dividend_sys_id}]" : ''),
            json_encode($meta),
        ]);

        // ── 2. Update director_balances.total_investment ─────
        $db->prepare("
            UPDATE director_balances
            SET total_investment = total_investment + ?,
                meta_data = ?
            WHERE director_sys_id = ?
        ")->execute([$amount, json_encode($meta), $director_sys_id]);

        // ── 3. Double-entry financial_entries ────────────────
        if ($source === 'dividend') {
            // Dividend reinvest: retained_earnings Dr + equity_capital Cr
            // (Profit that was owed as dividend is now folded into equity)

            // Debit: retained_earnings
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
                $director_sys_id, $directorName,
                $today,
                "Dividend Reinvest (retained_earnings Dr): {$directorName} — {$note}",
                $amount,
                $txIds['sys_id'],
                json_encode($meta),
            ]);

            // Credit: equity_capital
            $feEqIds = generateIDs('financial_entries');
            $db->prepare("
                INSERT INTO financial_entries
                    (uuid, sys_id, user_sys_id, user_name, user_type,
                     date, purpose, type, account_head,
                     is_paid, is_partial, is_discounted, amount, ref, meta_data)
                VALUES (?, ?, ?, ?, 'director', ?, ?, 'credit', 'equity_capital',
                        1, 0, 0, ?, ?, ?)
            ")->execute([
                $feEqIds['uuid'], $feEqIds['sys_id'],
                $director_sys_id, $directorName,
                $today,
                "Dividend Reinvest (equity_capital Cr): {$directorName}",
                $amount,
                $txIds['sys_id'],
                json_encode($meta),
            ]);

            // No ac_banking_stmts — cash never moved

        } else {
            // Manual reinvest: same as invest.php — bank deposit + equity credit

            // Credit: equity_capital (owner brings money in)
            $feEqIds = generateIDs('financial_entries');
            $db->prepare("
                INSERT INTO financial_entries
                    (uuid, sys_id, user_sys_id, user_name, user_type,
                     date, purpose, type, account_head,
                     is_paid, is_partial, is_discounted, amount, ref, meta_data)
                VALUES (?, ?, ?, ?, 'director', ?, ?, 'credit', 'equity_capital',
                        1, 0, 0, ?, ?, ?)
            ")->execute([
                $feEqIds['uuid'], $feEqIds['sys_id'],
                $director_sys_id, $directorName,
                $today,
                "Director Reinvestment: {$directorName} — {$note}",
                $amount,
                $txIds['sys_id'],
                json_encode($meta),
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
                "Director Reinvestment (Bank Dr): {$directorName}",
                $amount,
                $txIds['sys_id'],
                json_encode($meta),
            ]);

            // ac_banking_stmts — bank deposit
            $runningBalance += $amount;
            $bkIds = generateIDs('ac_banking_stmts');
            $db->prepare("
                INSERT INTO ac_banking_stmts
                    (uuid, sys_id, ledger_db_id, name, date, particular,
                     withdraw, deposit, balance, transfer_method, related_type, meta_data, is_historical)
                VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, 'cash', 7, ?, 0)
            ")->execute([
                $bkIds['uuid'], $bkIds['sys_id'],
                $bank_account_id, $bankName,
                $today,
                "Director Reinvestment: {$directorName}",
                $amount,
                $runningBalance,
                json_encode($meta),
            ]);

            // Mirror in equity account (if exists)
            if ($equityAccount) {
                $eqSysId = $equityAccount['sys_id'];
                $eqName  = $equityAccount['acc_name'];

                $eqBalStmt = $db->prepare("
                    SELECT balance FROM ac_banking_stmts
                    WHERE ledger_db_id = ? AND is_historical = 0
                    ORDER BY date DESC, id DESC LIMIT 1
                ");
                $eqBalStmt->execute([$eqSysId]);
                $eqPrevBal = (float)($eqBalStmt->fetchColumn() ?: 0);
                if (!$eqPrevBal) {
                    $eqObStmt = $db->prepare("SELECT balance FROM ac_banking_stmts WHERE ledger_db_id = ? AND particular = 'Opening Balance' LIMIT 1");
                    $eqObStmt->execute([$eqSysId]);
                    $eqPrevBal = (float)($eqObStmt->fetchColumn() ?: 0);
                }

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
                    "Capital Reinvestment: {$directorName}",
                    $amount,
                    $eqPrevBal + $amount,
                    json_encode($meta),
                ]);
            }
        }

        // ── Recalc this director's new total_investment (for response) ──
        $invStmt = $db->prepare("
            SELECT SUM(CASE
                WHEN type IN ('invest', 'reinvest') THEN amount
                ELSE -amount
            END) AS total
            FROM director_transactions
            WHERE director_sys_id = ?
        ");
        $invStmt->execute([$director_sys_id]);
        $newTotalInvestment = round((float)$invStmt->fetchColumn(), 2);

        $totalReinvested += $amount;

        $breakdown[] = [
            'transaction_sys_id' => $txIds['sys_id'],
            'director_sys_id'    => $director_sys_id,
            'director_name'      => $directorName,
            'reinvest_amount'    => $amount,
            'new_total_investment' => $newTotalInvestment,
        ];
    }

    // ── Ownership % does NOT change (equal model, 100/n) ─────
    // resyncAllOwnership() not needed here — headcount didn't change.
    // total_investment updates are already done per-director above.

    $db->commit();

    sendSuccess([
        'source'             => $source,
        'dividend_ref'       => $dividend_sys_id ?: null,
        'total_reinvested'   => round($totalReinvested, 2),
        'directors_count'    => count($breakdown),
        'breakdown'          => $breakdown,
        'ownership_note'     => 'Ownership % unchanged — equal model (100 / active directors)',
    ], 201);

} catch (Exception $e) {
    $db->rollBack();
    sendError('Transaction failed: ' . $e->getMessage(), 500);
}
