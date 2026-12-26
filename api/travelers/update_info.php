<?php
/**
 * Update Traveler Information (v2)  —  Information tab save endpoint
 * ==================================================================
 * Saves the new structured-info sections to their dedicated travelers columns.
 * Mirrors the contract of api/travelers/update.php:
 *   POST JSON: { traveler_id, category, data }
 *
 * Supported categories (each maps to one travelers column):
 *   personal_info | family_info | employment_info | educational_info
 *   work_info | others_info
 *
 * Passport / NID / Travel History sections are NOT handled here — the
 * Information tab edits those through the EXISTING update.php
 * (passport_info / nid_info) and the existing travel_history flow, so we
 * don't duplicate or fight that logic.
 *
 * Save model: SECTION SAVE. The form sends the whole section object for a
 * category; we merge it onto whatever is stored (so partial sends are safe),
 * then append an audit entry to meta_data.
 */

// (2026-12-22, Issue #5 fix) no login check existed on this endpoint before.
require_once '../../server/api_bootstrap.php';
requireApiLogin();

require '../../server/db_connection.php';
require '../../server/generate_meta_data.php';
// (2026-12-26, Issue #12 / Bug A / Feature F1) shared field-history +
// conflict-detection logic — see server/info_merge.php.
require '../../server/info_merge.php';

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
$category   = $data['category'] ?? null;
$updateData = $data['data'] ?? null;

if (!$travelerId || !$category || $updateData === null) {
    echo json_encode(['success' => false, 'message' => 'Missing required fields (traveler_id, category, data)']);
    exit;
}

// category -> column whitelist (prevents arbitrary column writes)
// (2026-12-26, bug fix) passport_info / nid_info were MISSING here even
// though st-informations.php's Step 0 (Passport) and Step 3 (NID) send
// exactly these category names — every save from those two steps was
// silently hitting the 'Invalid category' branch below and never reaching
// the database (frontend just showed "Save failed"). Added now, handled
// via the dedicated savePassportOrNidInfo() path (array-shaped columns,
// different merge semantics from the plain object columns below).
$columnMap = [
    'personal_info'    => 'personal_info',
    'family_info'      => 'family_info',
    'employment_info'  => 'employment_info',
    'educational_info' => 'educational_info',
    'work_info'        => 'work_info',
    'others_info'      => 'others_info',
    'passport_info'    => 'passport_info',
    'nid_info'         => 'nid_info',
];

if (!isset($columnMap[$category])) {
    echo json_encode(['success' => false, 'message' => 'Invalid category']);
    exit;
}

$column = $columnMap[$category];

try {
    if ($column === 'passport_info' || $column === 'nid_info') {
        $result = savePassportOrNidInfo($pdo, $travelerId, $column, $updateData);
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Confirm traveler + read current value of this column AND meta_data
    $stmt = $pdo->prepare("SELECT `{$column}` AS col, meta_data FROM travelers WHERE sys_id = ?");
    $stmt->execute([$travelerId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        echo json_encode(['success' => false, 'message' => 'Traveler not found']);
        exit;
    }

    // Merge incoming section data over existing (section-save, partial-safe)
    $existing = json_decode($row['col'] ?? '{}', true);
    if (!is_array($existing)) {
        $existing = [];
    }

    // If the client sends a list (e.g. work_info / educational_info as arrays),
    // replace wholesale; if it sends an object, merge key-by-key.
    if (array_is_list($updateData)) {
        $merged = $updateData;
    } else {
        // (2026-12-26, Issue #12) log every changed field to the shared
        // history table for audit purposes (manual_form edits are never
        // blocked as conflicts — see classifyFieldChange — but they're
        // still logged so the full change history is visible later).
        $currentFlat  = flattenAssoc($existing);
        $incomingFlat = flattenAssoc($updateData);
        diffAndClassifyBatch(
            $pdo, $travelerId, $column, $currentFlat, $incomingFlat,
            'manual_form', null, null, null, $_SESSION['user_name'] ?? 'system'
        );
        $merged = array_merge($existing, $updateData);
    }

    // Append audit entry
    $metaDataJson = buildMetaData($row['meta_data'] ?? null, $_SESSION['user_name'] ?? 'system');

    $stmt = $pdo->prepare("UPDATE travelers SET `{$column}` = :val, meta_data = :meta WHERE sys_id = :sid");
    $stmt->execute([
        ':val'  => json_encode($merged, JSON_UNESCAPED_UNICODE),
        ':meta' => $metaDataJson,
        ':sid'  => $travelerId,
    ]);

    echo json_encode([
        'success'  => true,
        'message'  => ucfirst(str_replace('_', ' ', $category)) . ' saved',
        'category' => $category,
        'data'     => $merged,
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    error_log('update_info error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}

/**
 * savePassportOrNidInfo — handles the array-shaped passport_info/nid_info
 * columns sent from st-informations.php Step 0 / Step 3. These columns are
 * arrays of entries (current/previous), unlike the plain-object columns
 * above, so they need their own merge logic — reusing the same
 * updateTravelerColumn()-style "current" entry concept used by
 * commit-documents.php, but WITHOUT the renewal/demote machinery (a manual
 * edit from the wizard never introduces a new passport/NID number on its
 * own — that only happens via document commit).
 *
 * (2026-12-26, bug fix) this function is what makes Step 0/Step 3 saves
 * actually reach the database — previously these categories were rejected
 * outright by the column whitelist.
 */
function savePassportOrNidInfo(PDO $pdo, string $travelerId, string $column, $updateData): array
{
    $stmt = $pdo->prepare("SELECT `{$column}` AS col, meta_data FROM travelers WHERE sys_id = ?");
    $stmt->execute([$travelerId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return ['success' => false, 'message' => 'Traveler not found'];
    }

    $existing = json_decode($row['col'] ?? '[]', true);
    if (!is_array($existing)) {
        $existing = [];
    }

    // The wizard sends a flat bio object (passportInfo / nidInfo), not the
    // array-of-entries shape stored in the column. Find/create the
    // "current" entry (passport_info) or the sole entry (nid_info) and
    // merge the incoming flat fields into its bio_info.
    if ($column === 'passport_info') {
        $idx = null;
        foreach ($existing as $i => $e) {
            if (($e['page_type'] ?? '') === 'current') { $idx = $i; break; }
        }
        if ($idx === null) {
            $existing[] = [
                'page_type' => 'current',
                'doc_number' => '',
                'bio_info'  => [],
                '_metadata' => ['created_by' => 'manual_edit', 'saved_at' => date('Y-m-d H:i:s')],
            ];
            $idx = count($existing) - 1;
        }
        $currentBio = $existing[$idx]['bio_info'] ?? [];
    } else { // nid_info
        if (empty($existing)) {
            $existing[] = [
                'page_type' => 'primary',
                'doc_number' => '',
                'nid_info'  => [],
                '_metadata' => ['created_by' => 'manual_edit', 'saved_at' => date('Y-m-d H:i:s')],
            ];
        }
        $idx = 0;
        $currentBio = $existing[0]['nid_info'] ?? ($existing[0]['bio_info'] ?? []);
    }

    $currentFlat  = flattenAssoc($currentBio);
    $incomingFlat = flattenAssoc(is_array($updateData) ? $updateData : []);

    // Manual-form edits are never blocked as conflicts (see
    // classifyFieldChange: sourceType !== 'document_commit' -> always
    // 'update'), but are still logged for the audit trail.
    $diff = diffAndClassifyBatch(
        $pdo, $travelerId, $column, $currentFlat, $incomingFlat,
        'manual_form', null, null, $currentBio['expiry_date'] ?? null,
        $_SESSION['user_name'] ?? 'system'
    );

    $mergedBio = applyFlatToNested($currentBio, $diff['applied']);

    if ($column === 'passport_info') {
        $existing[$idx]['bio_info'] = $mergedBio;
        if (isset($mergedBio['passport_number'])) {
            $existing[$idx]['doc_number'] = $mergedBio['passport_number'];
        }
    } else {
        $existing[0]['nid_info'] = $mergedBio;
        $existing[0]['bio_info'] = $mergedBio;
        if (isset($mergedBio['nid_number'])) {
            $existing[0]['doc_number'] = $mergedBio['nid_number'];
        }
    }

    $metaDataJson = buildMetaData($row['meta_data'] ?? null, $_SESSION['user_name'] ?? 'system');

    $pdo->prepare("UPDATE travelers SET `{$column}` = :val, meta_data = :meta WHERE sys_id = :sid")
        ->execute([
            ':val'  => json_encode($existing, JSON_UNESCAPED_UNICODE),
            ':meta' => $metaDataJson,
            ':sid'  => $travelerId,
        ]);

    return [
        'success'  => true,
        'message'  => ($column === 'passport_info' ? 'Passport info' : 'NID info') . ' saved',
        'category' => $column,
        'data'     => $mergedBio,
    ];
}