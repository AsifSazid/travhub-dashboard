<?php
/**
 * server/duplicate_check.php
 *
 * (2026-12-23, Issue #11 fix) পূর্বে store.php আর check-duplicate.php-এর নিজস্ব
 * দুইটা আলাদা, out-of-sync duplicate-matching implementation ছিল:
 *   - check-duplicate.php: 4 match type (confirmed_renewal via previous_passport_no,
 *     exact name+doc, exact name+doc+dob, partial name+dob) + detailed metadata
 *   - store.php::checkForDuplicates(): শুধু 3 match type, previous_passport_no
 *     ignore করতো, আর সরাসরি কল হলে (যেমন API দিয়ে সরাসরি) renewal-matching
 *     বাদ পড়ে যেত।
 * এখন দুটো caller-ই এই একটা shared function ব্যবহার করে, যাতে ভবিষ্যতে logic
 * আবার আলাদা হয়ে out-of-sync হয়ে যেতে না পারে।
 *
 * Returns: ['has_duplicates', 'duplicates' => [...], 'count']
 * duplicates[] প্রতিটা item: sys_id, name, document_number, date_of_birth, status,
 * created_at, created_by, column, match_type, match_reason
 */

function findDuplicateTravelers(PDO $pdo, array $data): array
{
    $fullName           = trim($data['full_name'] ?? '');
    $documentNumber     = trim($data['document_number'] ?? '');
    $documentType       = $data['document_type'] ?? 'passport';
    $dateOfBirth        = trim($data['date_of_birth'] ?? '');
    $previousPassportNo = trim($data['previous_passport_no'] ?? '');

    $duplicates = [];

    // Match Type 0: Previous Passport No. matches an existing traveler's current
    // passport_no — document-verified renewal প্রমাণ, নাম/DOB heuristic না।
    if (!empty($previousPassportNo)) {
        $stmt = $pdo->prepare("
            SELECT sys_id, name, passport_no, nid_no, date_of_birth, status, meta_data,
                   'passport_no' as column_name
            FROM travelers
            WHERE passport_no = ?
        ");
        $stmt->execute([$previousPassportNo]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $match) {
            $metaData = _parseDupMetaData($match['meta_data']);
            $duplicates[] = [
                'sys_id'           => $match['sys_id'],
                'name'             => $match['name'],
                'document_number'  => $match['passport_no'],
                'date_of_birth'    => $match['date_of_birth'],
                'status'           => $match['status'],
                'created_at'       => $metaData['created_at'],
                'created_by'       => $metaData['created_by'],
                'column'           => 'passport_no',
                'match_type'       => 'confirmed_renewal',
                'match_reason'     => 'Previous Passport No. আগের এই traveler-এর current passport-এর সাথে মিলেছে — নিশ্চিত renewal',
            ];
        }
    }

    // Match Type 1: Name + Document Number (exact — BLOCK)
    if (!empty($fullName) && !empty($documentNumber)) {
        $column = ($documentType === 'passport') ? 'passport_no' : 'nid_no';
        $stmt = $pdo->prepare("
            SELECT sys_id, name, passport_no, nid_no, date_of_birth, status, meta_data,
                   '{$column}' as column_name
            FROM travelers WHERE name = ? AND {$column} = ?
        ");
        $stmt->execute([$fullName, $documentNumber]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $match) {
            _addDupIfNew($duplicates, $match, 'exact', 'Name and document number match');
        }
    }

    // Match Type 2: Name + Document Number + DOB (exact — BLOCK)
    if (!empty($fullName) && !empty($documentNumber) && !empty($dateOfBirth)) {
        $column = ($documentType === 'passport') ? 'passport_no' : 'nid_no';
        $stmt = $pdo->prepare("
            SELECT sys_id, name, passport_no, nid_no, date_of_birth, status, meta_data,
                   '{$column}' as column_name
            FROM travelers WHERE name = ? AND {$column} = ? AND date_of_birth = ?
        ");
        $stmt->execute([$fullName, $documentNumber, $dateOfBirth]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $match) {
            _addDupIfNew($duplicates, $match, 'exact', 'Name, document number and date of birth match');
        }
    }

    // Match Type 3: Name + DOB (partial — WARNING, possible renewal)
    if (!empty($fullName) && !empty($dateOfBirth)) {
        $stmt = $pdo->prepare("
            SELECT sys_id, name, passport_no, nid_no, date_of_birth, status, meta_data
            FROM travelers WHERE name = ? AND date_of_birth = ?
        ");
        $stmt->execute([$fullName, $dateOfBirth]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $match) {
            $match['column_name'] = $match['passport_no'] ? 'passport_no' : 'nid_no';
            _addDupIfNew($duplicates, $match, 'partial', 'Name and date of birth match, different document — সম্ভবত একই traveler-এর passport renewal');
        }
    }

    return [
        'has_duplicates' => !empty($duplicates),
        'duplicates'     => $duplicates,
        'count'          => count($duplicates),
    ];
}

function _addDupIfNew(array &$duplicates, array $match, string $matchType, string $matchReason): void
{
    foreach ($duplicates as $d) {
        if ($d['sys_id'] === $match['sys_id']) return; // already present
    }
    $metaData = _parseDupMetaData($match['meta_data']);
    $duplicates[] = [
        'sys_id'          => $match['sys_id'],
        'name'            => $match['name'],
        'document_number' => $match['passport_no'] ?? $match['nid_no'],
        'date_of_birth'   => $match['date_of_birth'],
        'status'          => $match['status'],
        'created_at'      => $metaData['created_at'],
        'created_by'      => $metaData['created_by'],
        'column'          => $match['column_name'],
        'match_type'      => $matchType,
        'match_reason'    => $matchReason,
    ];
}

function _parseDupMetaData(?string $metaDataJson): array
{
    $createdBy = 'system';
    $createdAt = 'N/A';
    if (empty($metaDataJson)) {
        return ['created_by' => $createdBy, 'created_at' => $createdAt];
    }
    $metaData = json_decode($metaDataJson, true);
    if (!is_array($metaData)) {
        return ['created_by' => $createdBy, 'created_at' => $createdAt];
    }
    if (isset($metaData['created_by_date'])) {
        $createdBy = $metaData['created_by_date']['user'] ?? $createdBy;
        $createdAt = $metaData['created_by_date']['date'] ?? $createdAt;
    }
    if (isset($metaData['created_by']) && $createdBy === 'system') {
        $createdBy = $metaData['created_by'];
    }
    if (isset($metaData['created_at']) && $createdAt === 'N/A') {
        $createdAt = $metaData['created_at'];
    }
    return ['created_by' => $createdBy, 'created_at' => $createdAt];
}
