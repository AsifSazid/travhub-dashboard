<?php
session_start();

require '../../server/db_connection.php';
require '../../server/uuid_with_system_id_generator.php';
require '../../server/generate_meta_data.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit;

error_reporting(E_ALL);
ini_set('display_errors', 1);

$data = json_decode(file_get_contents('php://input'), true);

if (!$data) {
    echo json_encode(['success' => false, 'message' => 'No data received']);
    exit;
}

$epsId = trim($data['eps_id'] ?? '');
$fromAccountId = trim($data['from_account'] ?? '');
$monthOfSalary = trim($data['month_of_salary'] ?? '');
$note = trim($data['note'] ?? '');
$paymentDate = !empty($data['date']) ? $data['date'] : date('Y-m-d H:i:s');

$paymentType = $data['payment_type'] ?? 'salary';
$includeBaseSalary = !empty($data['include_base_salary']);

$bonus = (float)($data['bonus'] ?? 0);
$overtime = (float)($data['overtime'] ?? 0);
$otherAllowances = (float)($data['other_allowances'] ?? 0);
$pf = (float)($data['pf'] ?? 0);
$loan = (float)($data['loan'] ?? 0);
$tax = (float)($data['tax'] ?? 0);

if ($epsId === '') {
    echo json_encode(['success' => false, 'message' => 'EPS ID is required']);
    exit;
}

if ($fromAccountId === '') {
    echo json_encode(['success' => false, 'message' => 'Payment account is required']);
    exit;
}

if ($monthOfSalary === '') {
    echo json_encode(['success' => false, 'message' => 'Payment month/reference month is required']);
    exit;
}

try {
    $pdo->beginTransaction();

    $epsStmt = $pdo->prepare("
        SELECT * 
        FROM eps_structures 
        WHERE sys_id = ?
        LIMIT 1
        FOR UPDATE
    ");
    $epsStmt->execute([$epsId]);
    $epsData = $epsStmt->fetch(PDO::FETCH_ASSOC);

    if (!$epsData) {
        throw new Exception('EPS - Employee Payroll Structure not found!');
    }

    $empId = $epsData['employee_id'];
    $empName = $epsData['employee_name'];

    $epsGrossSalary = (float)$epsData['gross_salary'];
    $epsBasicSalary = (float)$epsData['basic_salary'];
    $epsHouseRent = (float)$epsData['house_rent'];
    $epsMedicalAllowance = (float)$epsData['medical_allowance'];
    $epsConveyance = (float)$epsData['conveyance'];
    $epsAllowance = (float)$epsData['allowance'];
    $epsPfDeduct = (float)$epsData['pf_deduction'];
    $epsTaxDeduct = (float)$epsData['tax_deduction'];
    $epsOtherDeduct = (float)$epsData['other_deduction'];
    $epsTotalDeduct = (float)$epsData['total_deductions'];
    $epsNetSalary = (float)$epsData['net_salary'];

    // ── Duplicate-salary guard (row-locked, inside this same transaction) ──
    // A non-cancelled payroll_finals row already existing for this
    // employee+month means a salary was already prepared for that month —
    // block re-generation to avoid duplicate/double-payment rows. A
    // previously 'cancelled' row for the same employee+month is fine and
    // does not block a new one.
    $dupStmt = $pdo->prepare("
        SELECT sys_id
        FROM payroll_finals
        WHERE employee_id = ?
          AND month = ?
          AND status != 'cancelled'
        LIMIT 1
        FOR UPDATE
    ");
    $dupStmt->execute([$empId, $monthOfSalary]);
    if ($dupStmt->fetch(PDO::FETCH_ASSOC)) {
        throw new Exception('A salary slip for this employee and month already exists. Cancel it first if you need to regenerate.');
    }

    $baseSalaryPayable = $includeBaseSalary ? $epsNetSalary : 0;

    $grossSalary = $baseSalaryPayable + $bonus + $overtime + $otherAllowances;
    $totalDeduction = $pf + $loan + $tax;
    $netPayableSalary = $grossSalary - $totalDeduction;

    if ($netPayableSalary <= 0) {
        throw new Exception('Net payable amount must be greater than 0');
    }

    $fromAccStmt = $pdo->prepare("
        SELECT sys_id, balance, acc_name
        FROM ac_banking 
        WHERE sys_id = ?
        LIMIT 1
        FOR UPDATE
    ");
    $fromAccStmt->execute([$fromAccountId]);
    $fromAccount = $fromAccStmt->fetch(PDO::FETCH_ASSOC);

    if (!$fromAccount) {
        throw new Exception('Payment account not found');
    }

    $currentBalance = (float)$fromAccount['balance'];

    if ($currentBalance < $netPayableSalary) {
        throw new Exception('Insufficient balance');
    }

    $fromAccountName = $fromAccount['acc_name'];
    $newFromBalance = $currentBalance - $netPayableSalary;

    $epsSalary = json_encode([
        'gross_salary' => $epsGrossSalary,
        'basic_salary' => $epsBasicSalary,
        'house_rent' => $epsHouseRent,
        'medical_allowance' => $epsMedicalAllowance,
        'conveyance' => $epsConveyance,
        'allowance' => $epsAllowance,
        'pf_deduction' => $epsPfDeduct,
        'tax_deduction' => $epsTaxDeduct,
        'other_deduction' => $epsOtherDeduct,
        'total_deductions' => $epsTotalDeduct,
        'net_salary' => $epsNetSalary
    ], JSON_UNESCAPED_UNICODE);

    $paymentComponents = json_encode([
        'payment_type' => $paymentType,
        'include_base_salary' => $includeBaseSalary ? 1 : 0,
        'base_salary' => $baseSalaryPayable,
        'bonus' => $bonus,
        'overtime' => $overtime,
        'other_allowances' => $otherAllowances,
        'pf' => $pf,
        'loan' => $loan,
        'tax' => $tax,
        'gross_amount' => $grossSalary,
        'total_deduction' => $totalDeduction,
        'net_payable' => $netPayableSalary
    ], JSON_UNESCAPED_UNICODE);

    $deductions = json_encode([
        'provident' => $pf,
        'office_loan' => $loan,
        'tax' => $tax,
        'total' => $totalDeduction
    ], JSON_UNESCAPED_UNICODE);

    $userName = $_SESSION['user_name'] ?? 'system';
    $designation = $_SESSION['designation'] ?? '';
    $userId = $_SESSION['user_id'] ?? '';

    $preparedInfo = json_encode([
        'user_name' => $userName,
        'designation' => $designation,
        'user_id' => $userId,
        'date' => date('Y-m-d H:i:s')
    ], JSON_UNESCAPED_UNICODE);

    $ids = generateIDs('payroll_finals');
    $metaDataJson = buildMetaData(null, $userName);

    $payrollStmt = $pdo->prepare("
        INSERT INTO payroll_finals (
            uuid,
            sys_id,
            eps_id,
            employee_id,
            employee_name,
            eps_salary,
            bonus,
            overtime,
            allowances,
            deduction,
            net_payable_salary,
            note,
            payment_date,
            month,
            payment_type,
            payment_components,
            status,
            prepared_info,
            from_account,
            meta_data
        ) VALUES (
            :uuid,
            :sys_id,
            :eps_id,
            :employee_id,
            :employee_name,
            :eps_salary,
            :bonus,
            :overtime,
            :allowances,
            :deduction,
            :net_payable_salary,
            :note,
            :payment_date,
            :month,
            :payment_type,
            :payment_components,
            :status,
            :prepared_info,
            :from_account,
            :meta_data
        )
    ");

    $payrollStmt->execute([
        ':uuid' => $ids['uuid'],
        ':sys_id' => $ids['sys_id'],
        ':eps_id' => $epsId,
        ':employee_id' => $empId,
        ':employee_name' => $empName,
        ':eps_salary' => $epsSalary,
        ':bonus' => $bonus,
        ':overtime' => $overtime,
        ':allowances' => $otherAllowances,
        ':deduction' => $deductions,
        ':net_payable_salary' => $netPayableSalary,
        ':note' => $note,
        ':payment_date' => $paymentDate,
        ':month' => $monthOfSalary,
        ':payment_type' => $paymentType,
        ':payment_components' => $paymentComponents,
        ':status' => 'prepared',
        ':prepared_info' => $preparedInfo,
        ':from_account' => $fromAccountId,
        ':meta_data' => $metaDataJson
    ]);

    $salaryId = $pdo->lastInsertId(); // kept for backward-compat with any caller reading it

    // ── Money movement moved to the Disbursement step ──────────────
    // Previously this Prepare step immediately debited ac_banking, wrote an
    // ac_banking_stmts row, and posted financial_entries. That's wrong for
    // the real-world flow: Prepare -> Authorization (letter sent to bank)
    // -> Collection (employee confirms funds landed) -> Verify (company
    // confirms the claim) -> Disbursement (company's account is ACTUALLY
    // debited here). No account balance or accounting entry should exist
    // until Disbursement -- see update-slip-flow.php's 'disburse' action,
    // which now does everything this block used to do.
    // $fromAccountId / $fromAccountName / $netPayableSalary are already
    // stored on the payroll_finals row (from_account, net_payable_salary)
    // for the Disbursement step to read later.

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Payment generated successfully',
        'sys_id' => $ids['sys_id'],   // primary identifier — use this, not salary_id
        'salary_id' => $salaryId,     // legacy numeric id, kept for backward-compat only
        'slip_id' => $ids['sys_id'],
        'data' => [
            'employee_name' => $empName,
            'employee_id' => $empId,
            'payment_type' => $paymentType,
            'include_base_salary' => $includeBaseSalary,
            'month' => $monthOfSalary,
            'payment_date' => $paymentDate,
            'base_salary' => $baseSalaryPayable,
            'gross_amount' => $grossSalary,
            'total_deduction' => $totalDeduction,
            'net_payable_salary' => $netPayableSalary,
            'payment_account' => $fromAccountName . ' (' . $fromAccountId . ')',
            'current_balance' => $currentBalance, // unchanged -- no money has moved yet
            'projected_balance_after_disbursement' => $newFromBalance, // informational only
            'status' => 'prepared'
        ]
    ]);

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ]);
}