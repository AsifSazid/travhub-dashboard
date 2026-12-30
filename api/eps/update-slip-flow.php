<?php
// PATH: /api/eps/update-slip-flow.php
//
// ============= WORKFLOW (per user's real-world process, 2026-12-30) =============
// prepared -> authorized -> paid (disburse) -> collected -> verified
//
//   prepared   generate-salary.php created the slip. No money has moved.
//              (HR: payroll_create)
//   authorized Accounts sends an Authorization Letter to the bank,
//              instructing it to credit the employee. Still no money moved
//              from OUR side -- this just means the bank has been asked to
//              act. (Accounts: payroll_disburse)
//   paid       DISBURSEMENT. Accounts actually debits the company's own
//              account now -- this is the only step that touches
//              ac_banking / ac_banking_stmts / financial_entries.
//              (Accounts: payroll_disburse)
//   collected  The EMPLOYEE confirms money landed in their account ("Received"
//              button) -- self-service, no money movement, just a status
//              update on their own slip. (Employee: self, or HR: payroll_view)
//   verified   HR gives the final sign-off that the employee's claim is
//              correct. (HR: payroll_create)
//
// Money moves exactly once, at 'disburse' (-> status 'paid'), gated to
// Accounts only. Everything else is workflow tracking.

session_start();

require '../../server/db_connection.php';
require '../../server/uuid_with_system_id_generator.php';
require_once '../../server/sys_id_generator_v2.php';
require '../../server/generate_meta_data.php';
require_once '../../server/finance_helpers.php'; // isInstrumentMethod(), postBankLegV2()
require_once '../../server/hrm_permissions.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);

$slipId = $data['slip_id'] ?? '';
$action = $data['action'] ?? '';
$paymentMethod = strtolower($data['payment_method'] ?? 'cash'); // only relevant for the disburse action
$instrumentNo  = $data['instrument_no'] ?? null;

if (empty($slipId) || empty($action)) {
    echo json_encode([
        'success' => false,
        'message' => 'Slip ID and action are required'
    ]);
    exit;
}

$allowedActions = ['authorize', 'disburse', 'collect', 'verify'];

if (!in_array($action, $allowedActions)) {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid action'
    ]);
    exit;
}

// ── Permission gate, per-action ──
// authorize/disburse: Accounts only (money-adjacent actions).
// verify: HR only (final sign-off).
// collect: the employee themself (self-service "Received" confirmation), or
// HR/Accounts on their behalf -- looked up by the slip's own employee_id
// below, after the row is fetched (FOR UPDATE), so this check happens
// right before each branch instead of up-front.
if (in_array($action, ['authorize', 'disburse'], true)) {
    requireHrm($pdo, 'payroll_disburse');
} elseif ($action === 'verify') {
    requireHrm($pdo, 'payroll_create');
}
// 'collect' is gated further down, once we know the slip's employee_id.

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT *
        FROM payroll_finals
        WHERE sys_id = ?
        LIMIT 1
        FOR UPDATE
    ");
    $stmt->execute([$slipId]);
    $salary = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$salary) {
        throw new Exception('Salary slip not found');
    }

    $currentStatus = $salary['status'] ?? 'prepared';

    $userInfo = json_encode([
        'user_name' => $_SESSION['user_name'] ?? 'system',
        'designation' => $_SESSION['designation'] ?? '',
        'user_id' => $_SESSION['user_id'] ?? '',
        'date' => date('Y-m-d H:i:s')
    ], JSON_UNESCAPED_UNICODE);

    if ($action === 'authorize') {
        if ($currentStatus !== 'prepared') {
            throw new Exception('Only a prepared salary can be authorized');
        }

        // NOTE: authorized_info column already exists from before. No money
        // moves here -- this only records that an Authorization Letter was
        // sent to the bank.
        $update = $pdo->prepare("
            UPDATE payroll_finals
            SET 
                status = 'authorized',
                authorized_info = ?
            WHERE sys_id = ?
        ");
        $update->execute([$userInfo, $slipId]);
    }

    if ($action === 'disburse') {
        if ($currentStatus !== 'authorized') {
            throw new Exception('Salary must be authorized before disbursement');
        }

        // ================= DISBURSEMENT — the only step that moves money =================
        $fromAccountId     = $salary['from_account'];
        $netPayableSalary  = (float)$salary['net_payable_salary'];
        $empName           = $salary['employee_name'];
        $empId             = $salary['employee_id'];
        $monthOfSalary     = $salary['month'];
        $paymentType       = $salary['payment_type'] ?? 'salary';
        $paymentDate       = date('Y-m-d H:i:s'); // disbursement happens now, not the originally-planned payment_date
        $userName          = $_SESSION['user_name'] ?? 'system';
        $particularType    = ucfirst(str_replace('_', ' ', $paymentType));

        $accStmt = $pdo->prepare("SELECT acc_name, balance FROM ac_banking WHERE sys_id = ? FOR UPDATE");
        $accStmt->execute([$fromAccountId]);
        $accountInfo = $accStmt->fetch(PDO::FETCH_ASSOC);
        if (!$accountInfo) throw new Exception('Payment account not found');

        $fromAccountName = $accountInfo['acc_name'];
        $currentBalance  = (float)$accountInfo['balance'];

        postBankLegV2($pdo, $fromAccountId, $fromAccountName, $currentBalance, $netPayableSalary, 'out', $paymentDate,
            $particularType . ' payment of ' . $empName . ' for ' . $monthOfSalary, $slipId, $userName,
            $paymentMethod, $empId, $empName, 'account', $instrumentNo);

        // ── financial_entries double-entry mirror (Phase 4 integration) ──
        function _insertPayrollFinancialEntry(PDO $pdo, array $f): string
        {
            $ids2 = generateV2IDs($pdo, 'financial_entries');
            $meta2 = buildMetaData(null, $f['user_name_actor']);
            $pdo->prepare("
                INSERT INTO financial_entries (
                    uuid, sys_id, transaction_group_id,
                    user_sys_id, user_name, user_type, account_head, vendor_type,
                    date, purpose, type, related_type,
                    is_paid, is_partial, is_discounted,
                    amount, qty_rate, ref, meta_data
                ) VALUES (
                    :uuid, :sys_id, :group_id,
                    :user_sys_id, :user_name, :user_type, :account_head, :vendor_type,
                    :date, :purpose, :type, :related_type,
                    1, 0, 0,
                    :amount, NULL, :ref, :meta_data
                )
            ")->execute([
                ':uuid' => $ids2['uuid'], ':sys_id' => $ids2['sys_id'], ':group_id' => $f['group_id'],
                ':user_sys_id' => $f['user_sys_id'], ':user_name' => $f['user_name'], ':user_type' => $f['user_type'],
                ':account_head' => $f['account_head'], ':vendor_type' => $f['vendor_type'],
                ':date' => $f['date'], ':purpose' => $f['purpose'], ':type' => $f['type'], ':related_type' => $f['related_type'],
                ':amount' => $f['amount'], ':ref' => $f['ref'], ':meta_data' => $meta2,
            ]);
            return $ids2['sys_id'];
        }

        $payrollGroupId = generateV2SysId($pdo, 'financial_entries');
        $payrollPurpose = $particularType . ' — ' . $empName . ' (' . $monthOfSalary . ')';
        $payrollBaseRow = ['date' => $paymentDate, 'purpose' => $payrollPurpose, 'ref' => $slipId, 'user_name_actor' => $userName, 'group_id' => $payrollGroupId];

        _insertPayrollFinancialEntry($pdo, array_merge($payrollBaseRow, [
            'user_sys_id' => $empId, 'user_name' => $empName, 'user_type' => 'account',
            'account_head' => 'payroll_expense', 'vendor_type' => null,
            'type' => 'debit', 'related_type' => 2, 'amount' => $netPayableSalary,
        ]));
        _insertPayrollFinancialEntry($pdo, array_merge($payrollBaseRow, [
            'user_sys_id' => $fromAccountId, 'user_name' => $fromAccountName, 'user_type' => 'account',
            'account_head' => 'bank_account', 'vendor_type' => 1,
            'type' => 'credit', 'related_type' => 2, 'amount' => $netPayableSalary,
        ]));

        // NOTE: disbursed_info is a new column -- verify payroll_finals has
        // it before deploying this (ALTER TABLE payroll_finals ADD COLUMN
        // disbursed_info TEXT NULL if it doesn't exist yet).
        $update = $pdo->prepare("
            UPDATE payroll_finals
            SET 
                status = 'paid',
                disbursed_info = ?
            WHERE sys_id = ?
        ");
        $update->execute([$userInfo, $slipId]);
    }

    if ($action === 'collect') {
        if ($currentStatus !== 'paid') {
            throw new Exception('Salary must be disbursed before it can be marked as received');
        }

        // Self-service gate: the employee confirming receipt of their OWN
        // slip, or HR/Accounts acting on their behalf. Checked here (not
        // up-front, and not via requireHrmOrSelf()) because we need the
        // slip's own employee_id -- which we only have once the row is
        // fetched inside this already-open transaction -- and because
        // requireHrmOrSelf() calls exit() directly on denial, which would
        // leave this transaction open/uncommitted instead of rolling back.
        $isSuperAdmin = (string)($_SESSION['role'] ?? '') === '0';
        $isHrOrAccounts = canAccess($pdo, 'payroll_view');
        $isOwnSlip = !empty($_SESSION['user_id']) && $_SESSION['user_id'] === $salary['employee_id'];
        if (!$isSuperAdmin && !$isHrOrAccounts && !$isOwnSlip) {
            throw new Exception('You do not have permission to mark this slip as received');
        }

        // The EMPLOYEE is confirming money landed in their account. No
        // further movement on the company's own books -- that already
        // happened at 'disburse'.
        $update = $pdo->prepare("
            UPDATE payroll_finals
            SET
                status = 'collected',
                collected_info = ?
            WHERE sys_id = ?
        ");
        $update->execute([$userInfo, $slipId]);
    }

    if ($action === 'verify') {
        if ($currentStatus !== 'collected') {
            throw new Exception('Salary must be marked as received before it can be verified');
        }

        // NOTE: verified_info is a new column -- verify payroll_finals has
        // it before deploying this (ALTER TABLE payroll_finals ADD COLUMN
        // verified_info TEXT NULL if it doesn't exist yet).
        $update = $pdo->prepare("
            UPDATE payroll_finals
            SET
                status = 'verified',
                verified_info = ?
            WHERE sys_id = ?
        ");
        $update->execute([$userInfo, $slipId]);
    }

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Salary flow updated successfully'
    ]);

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}