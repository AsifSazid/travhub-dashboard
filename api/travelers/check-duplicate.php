<?php
/**
 * Check for duplicate travelers before creation
 *
 * (2026-12-23, Issue #11 fix) matching logic এখন server/duplicate_check.php-এর
 * shared findDuplicateTravelers()-এ সরানো হয়েছে, যাতে store.php-ও (সরাসরি কল হলে)
 * একই 4-match-type logic ব্যবহার করে — আগে store.php-এর নিজস্ব সরলীকৃত version
 * previous_passport_no (confirmed_renewal match) ignore করতো।
 */
// (2026-12-22, Issue #5 fix) no login check existed on this endpoint before.
require_once '../../server/api_bootstrap.php';
requireApiLogin();

require '../../server/db_connection.php';
require_once '../../server/duplicate_check.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

$data = json_decode(file_get_contents('php://input'), true);

if (!$data) {
    echo json_encode(['has_duplicates' => false, 'message' => 'No data received']);
    exit;
}

$result = findDuplicateTravelers($pdo, $data);

echo json_encode([
    'has_duplicates'   => $result['has_duplicates'],
    'duplicates'       => $result['duplicates'],
    'count'            => $result['count'],
    'matched_criteria' => [
        'full_name'        => trim($data['full_name'] ?? ''),
        'document_number'  => trim($data['document_number'] ?? ''),
        'document_type'    => $data['document_type'] ?? 'passport',
        'date_of_birth'    => trim($data['date_of_birth'] ?? ''),
    ],
]);