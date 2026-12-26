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
    // (2026-12-26, Bug B fix) also read `name` — see sync block below.
    // (2026-12-26, Details<->Information sync project) also read
    // `passport_info` — needed when $column is 'family_info', to merge
    // father/mother/spouse name changes into the Details tab's passport
    // card fields (see passportFamilySync block below). $column here is
    // never literally 'passport_info' (that's routed to
    // savePassportOrNidInfo() above), so this never double-selects a column.
    $stmt = $pdo->prepare("SELECT `{$column}` AS col, meta_data, name, passport_info FROM travelers WHERE sys_id = ?");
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

    // (2026-12-26, Bug B fix) personal_info.full_name is a JSON field inside
    // this column, separate from the travelers.name column that st-details.php's
    // header, show-travelers.php's list, and every other "traveler name" display
    // actually reads. Previously saving Full Name here only ever touched this
    // JSON blob, so the header/list never reflected the edit. When this save is
    // for personal_info and includes a non-empty full_name that differs from
    // the current travelers.name, sync that column too (logged to history so
    // it's visible in the audit trail, same as any other field).
    $nameSyncSql = '';
    $nameSyncVal = null;
    if ($column === 'personal_info' && array_key_exists('full_name', $updateData)) {
        $newName = trim((string)($updateData['full_name'] ?? ''));
        $oldName = (string)($row['name'] ?? '');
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

    // (2026-12-26, Details<->Information sync project) family_info's
    // familyMembers[] (split given/family name per relation) is a different
    // SHAPE from the Details-tab passport card's flat father_name/mother_name
    // /spouse_name strings, not just a different key — so this needs a
    // join, not a plain copy. Propagate into passport_info.bio_info so the
    // Details tab reflects the same family names without a reload.
    $passportFamilySyncSql = '';
    $passportFamilySyncVal = null;
    if ($column === 'family_info') {
        $flatNames = familyInfoToFlatNames($merged);
        if (!empty($flatNames)) {
            $passportInfoExisting = json_decode($row['passport_info'] ?? '[]', true);
            if (!is_array($passportInfoExisting)) {
                $passportInfoExisting = [];
            }
            if (empty($passportInfoExisting)) {
                $passportInfoExisting = [[
                    'page_type' => 'bio_page',
                    'bio_info'  => [],
                    '_metadata' => ['saved_at' => date('d-m-Y H:i:s'), 'created_by' => 'manual_edit'],
                ]];
            }
            foreach ($flatNames as $fieldKey => $value) {
                $passportInfoExisting[0]['bio_info'][$fieldKey] = $value;
            }
            $passportFamilySyncSql = ', passport_info = :passport_info';
            $passportFamilySyncVal = json_encode($passportInfoExisting, JSON_UNESCAPED_UNICODE);
        }
    }

    $stmt = $pdo->prepare("UPDATE travelers SET `{$column}` = :val, meta_data = :meta{$nameSyncSql}{$passportFamilySyncSql} WHERE sys_id = :sid");
    $params = [
        ':val'  => json_encode($merged, JSON_UNESCAPED_UNICODE),
        ':meta' => $metaDataJson,
        ':sid'  => $travelerId,
    ];
    if ($nameSyncSql !== '') {
        $params[':name'] = $nameSyncVal;
    }
    if ($passportFamilySyncSql !== '') {
        $params[':passport_info'] = $passportFamilySyncVal;
    }
    $stmt->execute($params);

    echo json_encode([
        'success'  => true,
        'message'  => ucfirst(str_replace('_', ' ', $category)) . ' saved',
        'category' => $category,
        'data'     => $merged,
        'details_tab_sync' => ($column === 'family_info') ? familyInfoToFlatNames($merged) : null,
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
    $stmt = $pdo->prepare("SELECT `{$column}` AS col, meta_data, name, passport_no, nid_no, date_of_birth FROM travelers WHERE sys_id = ?");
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

    // (2026-12-26, Details<->Information sync project) the wizard sends its
    // OWN key names (pp_number, pp_given_name, pp_gender, nid_number, ...).
    // Previously these were stored under those wizard-specific keys, side by
    // side with (and never touching) the Details tab's differently-named
    // keys for the exact same logical fields in this same bio_info object —
    // silently divergent data. Translate to the canonical (Details-tab) key
    // names BEFORE diffing/storing, so there's only ever one key per field
    // and both tabs now genuinely share the same value.
    $rawUpdateData = is_array($updateData) ? $updateData : [];
    $canonicalIncoming = ($column === 'passport_info')
        ? syncWizardKeysToPassportFields($rawUpdateData)
        : syncWizardKeysToNidFields($rawUpdateData);
    // Any incoming field the map doesn't recognize (e.g. future wizard-only
    // fields) still passes through under its own name, same as before.
    foreach ($rawUpdateData as $k => $v) {
        $recognized = ($column === 'passport_info')
            ? in_array($k, PASSPORT_CANONICAL_MAP, true) || $k === 'pp_gender'
            : in_array($k, NID_CANONICAL_MAP, true);
        if (!$recognized && !array_key_exists($k, $canonicalIncoming)) {
            $canonicalIncoming[$k] = $v;
        }
    }

    $currentFlat  = flattenAssoc($currentBio);
    $incomingFlat = flattenAssoc($canonicalIncoming);

    // Manual-form edits are never blocked as conflicts (see
    // classifyFieldChange: sourceType !== 'document_commit' -> always
    // 'update'), but are still logged for the audit trail.
    $diff = diffAndClassifyBatch(
        $pdo, $travelerId, $column, $currentFlat, $incomingFlat,
        'manual_form', null, null, $currentBio['expiry_date'] ?? null,
        $_SESSION['user_name'] ?? 'system'
    );

    $mergedBio = applyFlatToNested($currentBio, $diff['applied']);

    // (2026-12-26, Details<->Information sync project) header-badge columns:
    // same fix as update.php — keep travelers.passport_no / nid_no / name /
    // date_of_birth in sync regardless of which tab the edit came from.
    $headerSyncSql = '';
    $headerSyncParams = [];

    if ($column === 'passport_info') {
        $existing[$idx]['bio_info'] = $mergedBio;
        if (isset($mergedBio['passport_number'])) {
            $existing[$idx]['doc_number'] = $mergedBio['passport_number'];
            if ($mergedBio['passport_number'] !== ($row['passport_no'] ?? null)) {
                $headerSyncSql .= ', passport_no = :passport_no';
                $headerSyncParams[':passport_no'] = $mergedBio['passport_number'];
            }
        }
        if (isset($diff['applied']['date_of_birth']) && $diff['applied']['date_of_birth'] !== ($row['date_of_birth'] ?? null)) {
            $headerSyncSql .= ', date_of_birth = :dob';
            $headerSyncParams[':dob'] = $diff['applied']['date_of_birth'];
        }
        if (isset($diff['applied']['full_name'])) {
            $newName = trim((string)$diff['applied']['full_name']);
            $oldName = (string)($row['name'] ?? '');
            if ($newName !== '' && $newName !== $oldName) {
                recordFieldHistory(
                    $pdo, $travelerId, 'name', 'name',
                    $oldName, $newName, 'update', 'manual_form',
                    null, null, $_SESSION['user_name'] ?? 'system'
                );
                $headerSyncSql .= ', name = :name';
                $headerSyncParams[':name'] = $newName;
            }
        }
    } else {
        $existing[0]['nid_info'] = $mergedBio;
        $existing[0]['bio_info'] = $mergedBio;
        if (isset($mergedBio['national_id'])) {
            $existing[0]['doc_number'] = $mergedBio['national_id'];
            if ($mergedBio['national_id'] !== ($row['nid_no'] ?? null)) {
                $headerSyncSql .= ', nid_no = :nid_no';
                $headerSyncParams[':nid_no'] = $mergedBio['national_id'];
            }
        }
    }

    // (2026-12-26, Details<->Information sync project) translate the applied
    // canonical changes back into Details-tab field names for the live-DOM-
    // update response (Details tab uses the same key names as storage, so
    // this is close to a pass-through, but keeps the response shape explicit
    // and future-proof if Details-tab keys ever diverge from canonical).
    $detailsTabFieldsForClient = $diff['applied'];

    $metaDataJson = buildMetaData($row['meta_data'] ?? null, $_SESSION['user_name'] ?? 'system');

    $stmt = $pdo->prepare("UPDATE travelers SET `{$column}` = :val, meta_data = :meta{$headerSyncSql} WHERE sys_id = :sid");
    $params = array_merge([
        ':val'  => json_encode($existing, JSON_UNESCAPED_UNICODE),
        ':meta' => $metaDataJson,
        ':sid'  => $travelerId,
    ], $headerSyncParams);
    $stmt->execute($params);

    return [
        'success'  => true,
        'message'  => ($column === 'passport_info' ? 'Passport info' : 'NID info') . ' saved',
        'category' => $column,
        'data'     => $mergedBio,
        'details_tab_sync' => $detailsTabFieldsForClient,
    ];
}