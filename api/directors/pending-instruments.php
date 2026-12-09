<?php
// GET /api/directors/pending-instruments.php
// Lists pending director instrument transactions (RTGS/EFT/Cheque/Gateway
// from invest/withdraw/collective-reinvest) awaiting clearance.
session_start();

require_once '../../server/db_connection.php';
require_once '../../server/director-calculation.php';

jsonHeaders();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$db = $pdo;

try {
    $stmt = $db->prepare("
        SELECT sys_id, instrument_type, trnx_type, instrument_no,
               account_name, bank_name, instrument_date, amount,
               related_from, related_to, status, date, remarks,
               created_at, cleared_at, cleared_by
        FROM ac_instrument_tracking
        WHERE payment_to = 'director'
        ORDER BY FIELD(status, 'pending') DESC, date DESC, id DESC
    ");
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $out = [];
    foreach ($rows as $r) {
        $from = explode('||', $r['related_from'] ?? '');
        $to   = explode('||', $r['related_to'] ?? '');
        $out[] = [
            'sys_id'           => $r['sys_id'],
            'transfer_method'  => strtolower($r['instrument_type']),
            'direction'        => $r['trnx_type'], // 'debit' = withdraw, 'credit' = invest/reinvest
            'instrument_no'    => $r['instrument_no'],
            'bank_account_id'  => trim($from[0] ?? ''),
            'bank_account_name'=> trim($from[1] ?? ($r['bank_name'] ?? '')),
            'director_sys_id'  => trim($to[0] ?? ''),
            'director_name'    => trim($to[1] ?? ($r['account_name'] ?? '')),
            'amount'           => (float)$r['amount'],
            'instrument_date'  => $r['instrument_date'],
            'status'           => $r['status'],
            'remarks'          => $r['remarks'],
            'date'             => $r['date'],
            'created_at'       => $r['created_at'],
            'cleared_at'       => $r['cleared_at'],
            'cleared_by'       => $r['cleared_by'],
        ];
    }

    sendSuccess(['instruments' => $out]);

} catch (Exception $e) {
    sendError('Failed to load pending instruments: ' . $e->getMessage(), 500);
}
