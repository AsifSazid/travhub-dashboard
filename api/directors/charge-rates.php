<?php
// GET  /api/directors/charge-rates.php         — read all configured rates (any logged-in user)
// POST /api/directors/charge-rates.php         — update one rate (super-admin only)
//      Body: { "transfer_method": "npsb", "charge_amount": 10, "is_variable": 0 }
session_start();

require_once '../../server/db_connection.php';
require_once '../../server/director-calculation.php';

jsonHeaders();

$db = $pdo;

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $stmt = $db->query("SELECT transfer_method, charge_amount, is_variable FROM bank_charge_rates");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $rates = [];
        foreach ($rows as $r) {
            $rates[$r['transfer_method']] = [
                'charge_amount' => (float)$r['charge_amount'],
                'is_variable'   => (bool)$r['is_variable'],
            ];
        }
        sendSuccess(['rates' => $rates]);
    } catch (Exception $e) {
        sendError('Failed to load charge rates: ' . $e->getMessage(), 500);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ((string)($_SESSION['role'] ?? '') !== '0') {
        sendError('Only a super-admin can update bank charge rates', 403);
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input) sendError('Invalid JSON body');

    $method      = strtolower(trim($input['transfer_method'] ?? ''));
    $amount      = (float)($input['charge_amount'] ?? 0);
    $isVariable  = !empty($input['is_variable']) ? 1 : 0;
    $actor       = $_SESSION['user_name'] ?? 'system';

    $valid = ['npsb', 'bftn', 'rtgs', 'eft', 'gateway'];
    if (!in_array($method, $valid, true)) {
        sendError('transfer_method must be one of: ' . implode(', ', $valid));
    }
    if ($amount < 0) sendError('charge_amount cannot be negative');

    try {
        $stmt = $db->prepare("
            INSERT INTO bank_charge_rates (transfer_method, charge_amount, is_variable, updated_by)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE charge_amount = VALUES(charge_amount),
                                     is_variable   = VALUES(is_variable),
                                     updated_by    = VALUES(updated_by)
        ");
        $stmt->execute([$method, $amount, $isVariable, $actor]);

        sendSuccess(['message' => 'Charge rate updated', 'transfer_method' => $method, 'charge_amount' => $amount, 'is_variable' => (bool)$isVariable]);
    } catch (Exception $e) {
        sendError('Failed to update charge rate: ' . $e->getMessage(), 500);
    }
    exit;
}

sendError('Method not allowed', 405);
