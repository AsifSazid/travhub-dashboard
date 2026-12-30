<?php
require 'db_connection.php'; // must return $pdo

function generateEmployeeId(int $department, string $joiningDate): string
{
    global $pdo;

    // Validate department
    if ($department < 1 || $department > 12) {
        throw new Exception('Invalid Department');
    }

    // Parse date
    $date  = new DateTime($joiningDate);
    $month = $date->format('m'); // MM
    $year  = $date->format('y'); // YY

    /*
        Prefix without CC
        Example: EMP-50226
    */
    $prefix = "EMP-{$department}{$month}{$year}";

    /*
        We ONLY care about department for CC
        So search: EMP-5%
    */
    $deptPrefix = "EMP-{$department}";

    // Row-lock the matching rows for the duration of the caller's transaction,
    // the same way sys_id_generator_v2.php does it for the traveler module --
    // without this, two concurrent employee-creation requests can both read
    // the same "last CC" and compute the same next sys_id, colliding on the
    // table's UNIQUE(sys_id) key (a correctness bug, not silent duplication,
    // but still worth closing). Caller MUST run this inside
    // $pdo->beginTransaction() / commit() for the lock to have any effect.
    $stmt = $pdo->prepare("
        SELECT sys_id
        FROM employees
        WHERE sys_id LIKE ?
        ORDER BY CAST(SUBSTRING(sys_id, -2) AS UNSIGNED) DESC
        LIMIT 1
        FOR UPDATE
    ");
    $stmt->execute([$deptPrefix . '%']);
    $lastEmployeeId = $stmt->fetchColumn();

    if ($lastEmployeeId) {
        $lastCode = (int) substr($lastEmployeeId, -2);
        $newCode = $lastCode + 1;
    } else {
        $newCode = 1;
    }

    // Always 2 digit CC
    $cc = str_pad($newCode, 2, '0', STR_PAD_LEFT);

    return "{$prefix}{$cc}";
}
