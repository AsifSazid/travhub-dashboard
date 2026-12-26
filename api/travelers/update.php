<?php
/**
 * Update Traveler Information API
 * Handles updating basic info, passport info, and NID info
 */

// (2026-12-22, Issue #5 fix) no login check existed on this endpoint before.
require_once '../../server/api_bootstrap.php';
requireApiLogin();

require '../../server/db_connection.php';
require_once '../../server/generate_meta_data.php';
// (2026-12-26, Issue #12) unify audit logging with update_info.php via
// buildMetaData(), and route passport/nid writes through the shared
// field-history logger — see server/info_merge.php.
require_once '../../server/info_merge.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
error_reporting(E_ALL);
ini_set('display_errors', 1);

$data = json_decode(file_get_contents('php://input'), true);

if (!$data) {
    echo json_encode(['success' => false, 'message' => 'No data received']);
    exit;
}

$travelerId = $data['traveler_id'] ?? null;
$category = $data['category'] ?? null;
$updateData = $data['data'] ?? null;

if (!$travelerId || !$category || !$updateData) {
    echo json_encode(['success' => false, 'message' => 'Missing required fields']);
    exit;
}

try {
    // (2026-12-26, Details<->Information sync project) when the category is
    // passport_info/nid_info, the update*Info() functions now return the
    // same field changes translated into the Information-tab wizard's own
    // key names, so the frontend can live-update that tab's DOM (if visible)
    // without a reload — mirrors how Bug B's header live-update works.
    $infoTabSync = null;

    switch ($category) {
        case 'phone':
            updatePhone($pdo, $travelerId, $updateData);
            break;

        case 'email':
            updateEmail($pdo, $travelerId, $updateData);
            break;

        case 'address':
            updateAddress($pdo, $travelerId, $updateData);
            break;

        case 'passport_info':
            $infoTabSync = updatePassportInfo($pdo, $travelerId, $updateData);
            break;

        case 'nid_info':
            $infoTabSync = updateNidInfo($pdo, $travelerId, $updateData);
            break;

        default:
            echo json_encode(['success' => false, 'message' => 'Invalid category']);
            exit;
    }

    echo json_encode([
        'success' => true,
        'message' => 'Updated successfully',
        'info_tab_sync' => $infoTabSync ?: null,
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}

/**
 * Update phone information
 */
function updatePhone($pdo, $travelerId, $data) {
    $stmt = $pdo->prepare("SELECT phone FROM travelers WHERE sys_id = ?");
    $stmt->execute([$travelerId]);
    $current = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$current) {
        throw new Exception('Traveler not found');
    }
    
    $phoneData = json_decode($current['phone'] ?? '{}', true) ?: [];
    
    if (isset($data['primary_no'])) {
        $phoneData['primary_no'] = $data['primary_no'];
    }
    
    if (isset($data['secondary_no'])) {
        $phoneData['secondary_no'] = $data['secondary_no'];
    }
    
    $stmt = $pdo->prepare("UPDATE travelers SET phone = ? WHERE sys_id = ?");
    $stmt->execute([json_encode($phoneData), $travelerId]);
}

/**
 * Update email information
 */
function updateEmail($pdo, $travelerId, $data) {
    $stmt = $pdo->prepare("SELECT email FROM travelers WHERE sys_id = ?");
    $stmt->execute([$travelerId]);
    $current = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$current) {
        throw new Exception('Traveler not found');
    }
    
    $emailData = json_decode($current['email'] ?? '{}', true) ?: [];
    
    if (isset($data['primary'])) {
        $emailData['primary'] = $data['primary'];
    }
    
    if (isset($data['secondary'])) {
        $emailData['secondary'] = $data['secondary'];
    }
    
    $stmt = $pdo->prepare("UPDATE travelers SET email = ? WHERE sys_id = ?");
    $stmt->execute([json_encode($emailData), $travelerId]);
}

/**
 * Update address information
 */
function updateAddress($pdo, $travelerId, $data) {
    $stmt = $pdo->prepare("SELECT address FROM travelers WHERE sys_id = ?");
    $stmt->execute([$travelerId]);
    $current = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$current) {
        throw new Exception('Traveler not found');
    }
    
    $addressData = json_decode($current['address'] ?? '{}', true) ?: [];
    
    $addressData = array_merge($addressData, $data);
    
    $stmt = $pdo->prepare("UPDATE travelers SET address = ? WHERE sys_id = ?");
    $stmt->execute([json_encode($addressData), $travelerId]);
}

/**
 * Update passport information
 */
function updatePassportInfo($pdo, $travelerId, $data) {
    $stmt = $pdo->prepare("SELECT passport_info, meta_data, name, family_info FROM travelers WHERE sys_id = ?");
    $stmt->execute([$travelerId]);
    $current = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$current) {
        throw new Exception('Traveler not found');
    }

    $passportInfo = json_decode($current['passport_info'] ?? '[]', true) ?: [];

    if (empty($passportInfo)) {
        $passportInfo = [
            [
                'page_type' => 'bio_page',
                'bio_info' => [],
                '_metadata' => [
                    'saved_at' => date('d-m-Y H:i:s'),
                    'created_by' => 'manual_edit'
                ]
            ]
        ];
    }

    // Handle emergency contact separately as nested object
    if (isset($data['emergency_contact'])) {
        if (!isset($passportInfo[0]['bio_info']['emergency_contact'])) {
            $passportInfo[0]['bio_info']['emergency_contact'] = [
                'name' => '',
                'relationship' => '',
                'address' => '',
                'telephone' => ''
            ];
        }
        $passportInfo[0]['bio_info']['emergency_contact'] = array_merge(
            $passportInfo[0]['bio_info']['emergency_contact'],
            $data['emergency_contact']
        );
        unset($data['emergency_contact']);
    }

    // (2026-12-26, Issue #12) log every changed field to the shared history
    // table — this endpoint previously had ZERO audit logging at all.
    $currentFlat  = flattenAssoc($passportInfo[0]['bio_info'] ?? []);
    $incomingFlat = flattenAssoc($data);
    diffAndClassifyBatch(
        $pdo, $travelerId, 'passport_info', $currentFlat, $incomingFlat,
        'manual_form', null, null,
        $passportInfo[0]['bio_info']['expiry_date'] ?? null,
        $_SESSION['user_name'] ?? 'system'
    );

    // Update other passport fields
    foreach ($data as $key => $value) {
        $passportInfo[0]['bio_info'][$key] = $value;
    }

    // Update _metadata
    $passportInfo[0]['_metadata']['updated_at'] = date('d-m-Y H:i:s');

    // Also update passport_no in travelers table if passport_number changed
    // (2026-12-26, Details<->Information sync project) this header-badge
    // column previously only reflected the Details tab's own save — now it's
    // the single canonical source regardless of which tab wrote it.
    if (isset($data['passport_number'])) {
        $stmt2 = $pdo->prepare("UPDATE travelers SET passport_no = ? WHERE sys_id = ?");
        $stmt2->execute([$data['passport_number'], $travelerId]);
    }

    // (2026-12-26, Details<->Information sync project) the header also shows
    // travelers.date_of_birth as a flat top-level column, separate from
    // passport_info.bio_info.date_of_birth — previously NOTHING ever wrote to
    // it from either tab (orphan column). Keep it in sync too.
    if (isset($data['date_of_birth'])) {
        $stmt3 = $pdo->prepare("UPDATE travelers SET date_of_birth = ? WHERE sys_id = ?");
        $stmt3->execute([$data['date_of_birth'], $travelerId]);
    }

    // (2026-12-26, Bug B-family fix) same root cause as the Information-tab
    // Full Name fix: this passport-card "Full Name" field lives in
    // passport_info.bio_info.full_name, a totally separate value from the
    // travelers.name column that the Details-tab header/list everywhere else
    // reads. Previously saving this field never touched travelers.name, so
    // editing it here had no effect on the header. Sync it the same way.
    $nameSyncSql = '';
    $nameSyncVal = null;
    if (isset($data['full_name'])) {
        $newName = trim((string)$data['full_name']);
        $oldName = (string)($current['name'] ?? '');
        if ($newName !== '' && $newName !== $oldName) {
            recordFieldHistory(
                $pdo, $travelerId, 'name', 'name',
                $oldName, $newName, 'update', 'manual_form',
                null, null, $_SESSION['user_name'] ?? 'system'
            );
            $nameSyncSql = ', name = :name';
            $nameSyncVal = $newName;
        }
    }

    // (2026-12-26, Details<->Information sync project) father/mother/spouse
    // name, saved here as flat strings, mirror into family_info.familyMembers
    // (split given/family name) so the Information-tab's Family step reflects
    // the same data without the user re-typing it there.
    $familySyncSql = '';
    $familySyncVal = null;
    $familyInfo = json_decode($current['family_info'] ?? '{}', true) ?: [];
    $familyRelationFields = ['father_name' => 'father', 'mother_name' => 'mother', 'spouse_name' => 'spouse'];
    $familyChanged = false;
    foreach ($familyRelationFields as $fieldKey => $relation) {
        if (isset($data[$fieldKey]) && trim((string)$data[$fieldKey]) !== '') {
            $familyInfo = syncFamilyNameToFamilyInfo($familyInfo, $relation, (string)$data[$fieldKey]);
            $familyChanged = true;
        }
    }
    if ($familyChanged) {
        $familySyncSql = ', family_info = :family';
        $familySyncVal = json_encode($familyInfo, JSON_UNESCAPED_UNICODE);
    }

    // (2026-12-26, Details<->Information sync project) translate the
    // canonical fields just saved into the Information-tab wizard's own key
    // names, so the caller (api response) can hand them straight to the
    // frontend for a live DOM update of the Information tab, without a reload.
    $infoTabFieldsForClient = syncPassportFieldsToWizardKeys($data);

    // (2026-12-26, Issue #12) write meta_data via the same buildMetaData()
    // helper that update_info.php uses, so every endpoint's audit trail has
    // the same shape.
    $metaDataJson = buildMetaData($current['meta_data'] ?? null, $_SESSION['user_name'] ?? 'system');

    $stmt = $pdo->prepare("UPDATE travelers SET passport_info = :pi, meta_data = :meta{$nameSyncSql}{$familySyncSql} WHERE sys_id = :sid");
    $params = [
        ':pi'   => json_encode($passportInfo),
        ':meta' => $metaDataJson,
        ':sid'  => $travelerId,
    ];
    if ($nameSyncSql !== '') {
        $params[':name'] = $nameSyncVal;
    }
    if ($familySyncSql !== '') {
        $params[':family'] = $familySyncVal;
    }
    $stmt->execute($params);

    return $infoTabFieldsForClient;
}

/**
 * Update NID information
 */
function updateNidInfo($pdo, $travelerId, $data) {
    $stmt = $pdo->prepare("SELECT nid_info, meta_data FROM travelers WHERE sys_id = ?");
    $stmt->execute([$travelerId]);
    $current = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$current) {
        throw new Exception('Traveler not found');
    }

    $nidInfo = json_decode($current['nid_info'] ?? '[]', true) ?: [];

    if (empty($nidInfo)) {
        $nidInfo = [
            [
                'page_type' => 'nid_front',
                'nid_info' => [],
                '_metadata' => [
                    'saved_at' => date('d-m-Y H:i:s'),
                    'created_by' => 'manual_edit'
                ]
            ]
        ];
    }

    // (2026-12-26, Issue #12) log every changed field to the shared history
    // table — this endpoint previously had ZERO audit logging at all.
    $currentFlat  = flattenAssoc($nidInfo[0]['nid_info'] ?? []);
    $incomingFlat = flattenAssoc($data);
    diffAndClassifyBatch(
        $pdo, $travelerId, 'nid_info', $currentFlat, $incomingFlat,
        'manual_form', null, null, null, $_SESSION['user_name'] ?? 'system'
    );

    foreach ($data as $key => $value) {
        $nidInfo[0]['nid_info'][$key] = $value;
    }

    $nidInfo[0]['_metadata']['updated_at'] = date('d-m-Y H:i:s');

    // Also update nid_no in travelers table if the NID number changed.
    // (2026-12-26, Details<->Information sync project bug fix) this used to
    // check isset($data['nid_number']), but the Details tab's actual field
    // key for this is "national_id" — "nid_number" is only what the
    // Information-tab wizard sends (to the OTHER endpoint, update_info.php,
    // which has no such sync at all). Net effect before this fix: this
    // column was unreachable from either tab's UI. Fixed to check the
    // Details-tab's real key.
    if (isset($data['national_id'])) {
        $stmt2 = $pdo->prepare("UPDATE travelers SET nid_no = ? WHERE sys_id = ?");
        $stmt2->execute([$data['national_id'], $travelerId]);
    }

    // (2026-12-26, Details<->Information sync project) translate to the
    // Information-tab wizard's key names for the live-DOM-update response.
    $infoTabFieldsForClient = syncNidFieldsToWizardKeys($data);

    $metaDataJson = buildMetaData($current['meta_data'] ?? null, $_SESSION['user_name'] ?? 'system');

    $stmt = $pdo->prepare("UPDATE travelers SET nid_info = ?, meta_data = ? WHERE sys_id = ?");
    $stmt->execute([json_encode($nidInfo), $metaDataJson, $travelerId]);

    return $infoTabFieldsForClient;
}
?>