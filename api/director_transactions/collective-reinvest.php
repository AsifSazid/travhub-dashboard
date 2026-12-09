<?php
// POST /api/director_transactions/collective-reinvest.php
//
// Batch reinvestment for one or more directors.
// Two sources:
//
//   source = "dividend"
//     Director(s) forgo cash dividend — money stays in the company.
//     No bank movement, no transfer method/charge applies.
//     Double-entry: retained_earnings Dr + equity_capital Cr.
//     Optionally reference the dividend_sys_id that generated this reinvestment.
//
//   source = "manual"
//     Director(s) physically bring cash/transfer — standard invest flow.
//     Each entry carries its OWN transfer_method + optional charge, because
//     in practice directors don't all pay the same way in one batch (one
//     NPSB, one RTGS, one cheque, etc). Instant-method entries (cash/npsb/
//     bftn) settle immediately. Instrument-method entries (rtgs/eft/cheque/
//     gateway) are queued as pending ac_instrument_tracking rows — same as
//     invest.php — and wait for Director Instrument Clearing.
//
// Body:
//   {
//     "entries": [
//       { "director_sys_id": "THR-DI-26-00K001", "amount": 50000,
//         "transfer_method": "npsb", "bank_account_id": 123,
//         "charge_amount": 10, "charge_borne_by": "director" },
//       { "director_sys_id": "THR-DI-26-00K002", "amount": 75000,
//         "transfer_method": "cheque", "bank_account_id": 123,
//         "instrument_no": "123456", "instrument_date": "2026-12-10" }
//     ],
//     "source":          "manual",          // "dividend" | "manual"
//     "dividend_sys_id": "THR-DD-26-00K001",  // optional — links to disbursement
//     "note":            "Q4 2026 reinvestment",
//     "actor":           "admin_user"
//   }
//
// IMPORTANT: everything is validated BEFORE any database write begins.
// This keeps a bad entry from partially landing — either the whole batch
// is written in one transaction, or nothing is (and the error names which
// entry caused the rejection).

require_once '../../server/db_connection.php';
require_once '../../server/uuid_with_system_id_generator.php';
require_once '../../server/sys_id_generator_v3.php';
require_once '../../server/generate_meta_data.php';
require_once '../../server/director-calculation.php';

jsonHeaders();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') sendError('Method not allowed', 405);

$input = json_decode(file_get_contents('php://input'), true);
if (!$input) sendError('Invalid JSON body');

$db = $pdo;

// ── Inputs ───────────────────────────────────────────────────
$entries         = $input['entries']         ?? [];
$source          = $input['source']          ?? 'dividend';
$dividend_sys_id = trim($input['dividend_sys_id'] ?? '');
$note            = trim($input['note'] ?? 'Dividend Reinvestment');
$actor           = $input['actor'] ?? 'system_admin';
$today           = date('Y-m-d');

// ── Validate source ──────────────────────────────────────────
if (!in_array($source, ['dividend', 'manual'])) {
    sendError("source must be 'dividend' or 'manual'");
}

// ── Validate entries array ───────────────────────────────────
if (empty($entries) || !is_array($entries)) {
    sendError('entries array is required and must not be empty');
}

// ── Full upfront validation (nothing touches the DB until this
//    whole pass succeeds — a bad entry anywhere rejects the whole
//    batch before any write happens) ─────────────────────────
$directorCache = [];
$bankNameCache = [];

foreach ($entries as $i => $e) {
    $director_sys_id = trim($e['director_sys_id'] ?? '');
    $amount          = (float)($e['amount'] ?? 0);

    if (empty($director_sys_id)) sendError("entries[{$i}].director_sys_id is required");
    if ($amount <= 0)             sendError("entries[{$i}].amount must be > 0");

    // Director must exist & be active
    if (!isset($directorCache[$director_sys_id])) {
        $dirStmt = $db->prepare("SELECT sys_id, name FROM directors WHERE sys_id = ? AND status = 'active' LIMIT 1");
        $dirStmt->execute([$director_sys_id]);
        $dir = $dirStmt->fetch();
        if (!$dir) sendError("entries[{$i}]: active director not found ({$director_sys_id})");
        $directorCache[$director_sys_id] = $dir['name'];
    }

    if ($source === 'manual') {
        $bank_account_id = trim($e['bank_account_id'] ?? '');
        $transfer_method = strtolower(trim($e['transfer_method'] ?? 'cash'));
        $charge_amount   = (float)($e['charge_amount'] ?? 0);
        $charge_borne_by = trim($e['charge_borne_by'] ?? '');

        if (empty($bank_account_id)) sendError("entries[{$i}].bank_account_id is required for manual reinvestment");

        dirValidateTransferMethod($transfer_method);

        if ($charge_amount > 0 && !dirMethodHasCharge($transfer_method)) {
            sendError("entries[{$i}]: transfer_method '{$transfer_method}' does not support a bank charge");
        }
        if ($charge_amount > 0 && !in_array($charge_borne_by, ['director', 'company'], true)) {
            sendError("entries[{$i}].charge_borne_by must be 'director' or 'company' when a charge amount is given");
        }

        if (!isset($bankNameCache[$bank_account_id])) {
            $bankStmt = $db->prepare("SELECT acc_name FROM ac_banking WHERE sys_id = ? LIMIT 1");
            $bankStmt->execute([$bank_account_id]);
            $bn = $bankStmt->fetchColumn();
            if (!$bn) sendError("entries[{$i}]: bank_account_id not found ({$bank_account_id})");
            $bankNameCache[$bank_account_id] = $bn;
        }
    }
}

// ── Validate dividend_sys_id if provided ─────────────────────
if ($dividend_sys_id) {
    $divCheck = $db->prepare("SELECT 1 FROM director_dividends WHERE sys_id = ? LIMIT 1");
    $divCheck->execute([$dividend_sys_id]);
    if (!$divCheck->fetchColumn()) sendError("dividend_sys_id '{$dividend_sys_id}' not found");
}

// ── Equity account (for bank stmt mirror, manual source only) ──
$eqRow = $db->prepare("SELECT sys_id, acc_name FROM ac_banking WHERE category = 'Equity' LIMIT 1");
$eqRow->execute();
$equityAccount = $eqRow->fetch();

$meta            = buildMetaData(null, $actor);
$breakdown       = [];
$pendingBreakdown = [];
$totalReinvested = 0;

// Per-bank-account running balance, so multiple entries against the
// same account inside one batch don't read a stale prior balance.
$runningBalances = [];

$db->beginTransaction();

try {
    foreach ($entries as $entry) {
        $director_sys_id = trim($entry['director_sys_id']);
        $amount          = round((float)$entry['amount'], 2);
        $directorName    = $directorCache[$director_sys_id];

        if ($source === 'dividend') {
            // ── Dividend reinvest: no transfer method applies (no cash moves) ──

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

            $db->prepare("
                UPDATE director_balances
                SET total_investment = total_investment + ?,
                    meta_data = ?
                WHERE director_sys_id = ?
            ")->execute([$amount, json_encode($meta), $director_sys_id]);

            // Debit: retained_earnings
            $feRetIds = generateV3IDs($db, 'financial_entries');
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
            $feEqIds = generateV3IDs($db, 'financial_entries');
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

            $invStmt = $db->prepare("
                SELECT SUM(CASE WHEN type IN ('invest', 'reinvest') THEN amount ELSE -amount END) AS total
                FROM director_transactions WHERE director_sys_id = ?
            ");
            $invStmt->execute([$director_sys_id]);
            $newTotalInvestment = round((float)$invStmt->fetchColumn(), 2);

            $totalReinvested += $amount;
            $breakdown[] = [
                'transaction_sys_id'    => $txIds['sys_id'],
                'director_sys_id'       => $director_sys_id,
                'director_name'         => $directorName,
                'reinvest_amount'       => $amount,
                'new_total_investment'  => $newTotalInvestment,
            ];

            continue;
        }

        // ── source === 'manual' ──────────────────────────────
        $bank_account_id = trim($entry['bank_account_id']);
        $bankName        = $bankNameCache[$bank_account_id];
        $transfer_method = strtolower(trim($entry['transfer_method'] ?? 'cash'));
        $charge_amount   = (float)($entry['charge_amount'] ?? 0);
        $charge_borne_by = trim($entry['charge_borne_by'] ?? '');
        $instrument_no   = trim($entry['instrument_no'] ?? '');
        $instrument_date = trim($entry['instrument_date'] ?? '');

        if (dirIsInstrumentMethod($transfer_method)) {
            // Pending — nothing settles until cleared.
            $instrumentSysId = recordDirectorInstrument(
                $db, 'credit', $transfer_method,
                $director_sys_id, $directorName,
                $bank_account_id, $bankName,
                $amount, $today,
                "Director Reinvestment (pending {$transfer_method}): {$directorName} — {$note}",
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
                    "Reinvestment charge — {$directorName} ({$note})",
                    $meta
                );
            }

            $pendingBreakdown[] = [
                'director_sys_id'   => $director_sys_id,
                'director_name'     => $directorName,
                'amount'            => $amount,
                'transfer_method'   => $transfer_method,
                'instrument_sys_id' => $instrumentSysId,
                'charge_sys_id'     => $chargeSysId,
                'status'            => 'pending',
            ];

            continue;
        }

        // Instant method — settles now.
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

        $db->prepare("
            UPDATE director_balances
            SET total_investment = total_investment + ?,
                meta_data = ?
            WHERE director_sys_id = ?
        ")->execute([$amount, json_encode($meta), $director_sys_id]);

        // Credit: equity_capital (owner brings money in — gross amount)
        $feEqIds = generateV3IDs($db, 'financial_entries');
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

        // Debit: bank (asset increases) — net of a company-borne charge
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
            "Director Reinvestment (Bank Dr): {$directorName}",
            $amount,
            $txIds['sys_id'],
            json_encode($meta),
        ]);

        // ac_banking_stmts — bank deposit (per-account running balance)
        if (!isset($runningBalances[$bank_account_id])) {
            $balStmt = $db->prepare("
                SELECT balance FROM ac_banking_stmts
                WHERE ledger_db_id = ? AND is_historical = 0
                ORDER BY date DESC, id DESC LIMIT 1
            ");
            $balStmt->execute([$bank_account_id]);
            $prevBalance = (float)($balStmt->fetchColumn() ?: 0);
            if (!$prevBalance) {
                $obStmt = $db->prepare("SELECT balance FROM ac_banking_stmts WHERE ledger_db_id = ? AND particular = 'Opening Balance' LIMIT 1");
                $obStmt->execute([$bank_account_id]);
                $prevBalance = (float)($obStmt->fetchColumn() ?: 0);
            }
            $runningBalances[$bank_account_id] = $prevBalance;
        }
        $runningBalances[$bank_account_id] += $bankCredit;
        $newBalance = $runningBalances[$bank_account_id];

        $bkIds = generateV3IDs($db, 'ac_banking_stmts');
        $db->prepare("
            INSERT INTO ac_banking_stmts
                (uuid, sys_id, ledger_db_id, name, date, particular,
                 withdraw, deposit, balance, transfer_method, related_type, meta_data, is_historical)
            VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, ?, 7, ?, 0)
        ")->execute([
            $bkIds['uuid'], $bkIds['sys_id'],
            $bank_account_id, $bankName,
            $today,
            "Director Reinvestment: {$directorName}",
            $bankCredit,
            $newBalance,
            $transfer_method,
            json_encode($meta),
        ]);

        $db->prepare("UPDATE ac_banking SET balance = ? WHERE sys_id = ?")
           ->execute([$newBalance, $bank_account_id]);

        // Mirror in equity account (gross amount — ownership earned on gross)
        if ($equityAccount) {
            $eqSysId = $equityAccount['sys_id'];
            $eqName  = $equityAccount['acc_name'];

            if (!isset($runningBalances[$eqSysId])) {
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
                $runningBalances[$eqSysId] = $eqPrevBal;
            }
            $runningBalances[$eqSysId] += $amount;
            $eqNewBal = $runningBalances[$eqSysId];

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
                "Capital Reinvestment: {$directorName}",
                $amount,
                $eqNewBal,
                json_encode($meta),
            ]);

            $db->prepare("UPDATE ac_banking SET balance = ? WHERE sys_id = ?")
               ->execute([$eqNewBal, $eqSysId]);
        }

        // Bank charge logging (if any)
        $chargeSysId = null;
        if ($charge_amount > 0) {
            $chargeSysId = recordBankCharge(
                $db, 'director_transactions', $txIds['sys_id'],
                $transfer_method, $charge_amount,
                $charge_borne_by,
                $charge_borne_by === 'director' ? $director_sys_id : null,
                $charge_borne_by === 'company'  ? $bank_account_id  : null,
                $today,
                "Reinvestment charge — {$directorName} ({$note})",
                $meta
            );
        }

        $invStmt = $db->prepare("
            SELECT SUM(CASE WHEN type IN ('invest', 'reinvest') THEN amount ELSE -amount END) AS total
            FROM director_transactions WHERE director_sys_id = ?
        ");
        $invStmt->execute([$director_sys_id]);
        $newTotalInvestment = round((float)$invStmt->fetchColumn(), 2);

        $totalReinvested += $amount;
        $breakdown[] = [
            'transaction_sys_id'   => $txIds['sys_id'],
            'director_sys_id'      => $director_sys_id,
            'director_name'        => $directorName,
            'reinvest_amount'      => $amount,
            'transfer_method'      => $transfer_method,
            'charge_amount'        => $charge_amount,
            'charge_borne_by'      => $charge_borne_by ?: null,
            'charge_sys_id'        => $chargeSysId,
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
        'pending_instruments'=> $pendingBreakdown,
        'ownership_note'     => 'Ownership % unchanged — equal model (100 / active directors)',
    ], 201);

} catch (Exception $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    sendError('Transaction failed: ' . $e->getMessage(), 500);
}
