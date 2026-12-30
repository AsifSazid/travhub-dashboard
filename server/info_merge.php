<?php
/**
 * FILE PATH: server/info_merge.php
 *
 * Shared field-history + conflict-detection logic for Information-tab data
 * (passport_info, nid_info, employment_info, personal_info, family_info, ...).
 *
 * Used by:
 *   - api/travelers/commit-documents.php  (document-extracted values)
 *   - api/travelers/update_info.php       (manual st-informations.php edits)
 *   - api/travelers/update.php            (legacy passport/nid manual edits)
 *   - api/travelers/update-basic.php      (legacy basic-info manual edits)
 *   - api/travelers/info-history.php, info-conflicts.php, resolve-info-conflict.php
 *
 * Covers:
 *   - Issue #12: one consistent audit trail for every info-column writer
 *   - Part 2 Bug A: no more silent overwrite of passport/NID/employment data
 *   - Part 3 F1: conflict detection — a document-extracted value that
 *     disagrees with the current value blocks that field (strict) until the
 *     user Accepts/Rejects, UNLESS it's a passport/NID renewal (see below).
 *
 * Renewal-vs-conflict rule (confirmed with user, 2026-12-26):
 *   - PASSPORT: if the CURRENT passport's expiry_date is within 6 months
 *     (NEAR_EXPIRY_MONTHS) of today, or already past, a differing doc_number
 *     is a 'renewal' — auto-applied, logged, no block.
 *     If the current passport is still clearly valid (> 6 months left) and
 *     doc_number differs, it's a genuine 'conflict' — strict block.
 *   - NID: no renewal concept. Any differing doc_number is always a conflict.
 *   - Fields OTHER than doc_number (e.g. date_of_birth, address) always use
 *     plain conflict detection (no expiry exception) — a renewal only
 *     explains a changed document number, not a changed birthdate.
 */

const NEAR_EXPIRY_MONTHS = 6;

/**
 * classifyFieldChange — decide what kind of change this is.
 *
 * @param string      $columnName   'passport_info' | 'nid_info' | other
 * @param string      $fieldPath    e.g. 'doc_number', 'bio_info.date_of_birth'
 * @param mixed       $oldValue
 * @param mixed       $newValue
 * @param string      $sourceType   'manual_form' | 'document_commit' | 'system'
 * @param string|null $currentExpiryDate  current passport's expiry_date (Y-m-d), if known
 * @return string one of: 'update' | 'renewal' | 'conflict_pending'
 */
function classifyFieldChange(
    string $columnName,
    string $fieldPath,
    $oldValue,
    $newValue,
    string $sourceType,
    ?string $currentExpiryDate = null
): string {
    // No real change -> not even logged as 'update' by caller (callers should
    // skip calling this when values are identical), but guard anyway.
    if (normalizeForCompare($oldValue) === normalizeForCompare($newValue)) {
        return 'update';
    }

    // Manual-form edits (the user typing directly into st-informations.php)
    // are never "conflicts" against themselves — conflict detection exists
    // to catch a NEW DOCUMENT disagreeing with an EXISTING value, not to
    // block the user from editing their own data.
    if ($sourceType !== 'document_commit') {
        return 'update';
    }

    // Only passport/NID doc_number carries the renewal exception.
    $isDocNumberField = ($fieldPath === 'doc_number');

    if ($oldValue === null || $oldValue === '') {
        // Nothing existed before — nothing to conflict with.
        return 'update';
    }

    if ($columnName === 'passport_info' && $isDocNumberField) {
        if (isNearOrPastExpiry($currentExpiryDate)) {
            return 'renewal';
        }
        return 'conflict_pending';
    }

    if ($columnName === 'nid_info' && $isDocNumberField) {
        // NID: no renewal concept at all.
        return 'conflict_pending';
    }

    // Any other differing field coming from a document, when a manually
    // entered value already exists, is a conflict too (e.g. document OCR
    // disagrees with what the user typed for date_of_birth).
    return 'conflict_pending';
}

function isNearOrPastExpiry(?string $expiryDate): bool
{
    if (!$expiryDate) {
        // Unknown expiry — treat conservatively as NOT near-expiry, so an
        // ambiguous case still blocks for human review rather than silently
        // auto-applying.
        return false;
    }
    $expiry = strtotime($expiryDate);
    if ($expiry === false) {
        return false;
    }
    $threshold = strtotime('+' . NEAR_EXPIRY_MONTHS . ' months');
    return $expiry <= $threshold;
}

function normalizeForCompare($value): string
{
    if (is_array($value)) {
        return json_encode($value, JSON_UNESCAPED_UNICODE);
    }
    return trim((string)($value ?? ''));
}

/**
 * recordFieldHistory — insert one history row. Does NOT apply the value to
 * travelers.{column} itself — callers do that (for 'update'/'renewal'/
 * 'conflict_accepted') or skip it (for 'conflict_pending'/'conflict_rejected').
 *
 * For 'update'/'renewal' rows this also flips any prior is_current row for
 * the same (traveler, column, field_path) to is_current=0.
 */
function recordFieldHistory(
    PDO $pdo,
    string $travelerSysId,
    string $columnName,
    string $fieldPath,
    $oldValue,
    $newValue,
    string $changeType,
    string $sourceType,
    ?string $sourceCommitBatch = null,
    ?string $sourceDocType = null,
    ?string $changedBy = null
): string {
    $uuid = generateHistoryUuid();
    $status = ($changeType === 'conflict_pending') ? 'pending' : 'applied';
    $isCurrent = in_array($changeType, ['update', 'renewal', 'conflict_accepted'], true) ? 1 : 0;

    if ($isCurrent) {
        // Demote any previous "current" row for this exact field.
        $pdo->prepare("
            UPDATE traveler_field_history
            SET is_current = 0
            WHERE traveler_sys_id = ? AND column_name = ? AND field_path = ? AND is_current = 1
        ")->execute([$travelerSysId, $columnName, $fieldPath]);
    }

    if ($changeType === 'conflict_pending') {
        // A newer pending conflict on the same field supersedes (rejects)
        // an older still-pending one — only the latest extracted value is
        // actionable.
        $pdo->prepare("
            UPDATE traveler_field_history
            SET status = 'rejected', change_type = 'conflict_rejected', resolved_at = NOW()
            WHERE traveler_sys_id = ? AND column_name = ? AND field_path = ?
              AND status = 'pending'
        ")->execute([$travelerSysId, $columnName, $fieldPath]);
    }

    $stmt = $pdo->prepare("
        INSERT INTO traveler_field_history (
            uuid, traveler_sys_id, column_name, field_path,
            old_value, new_value, change_type, source_type,
            source_commit_batch, source_doc_type,
            is_current, status, changed_by, created_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    $stmt->execute([
        $uuid, $travelerSysId, $columnName, $fieldPath,
        valueToStorageString($oldValue), valueToStorageString($newValue),
        $changeType, $sourceType,
        $sourceCommitBatch, $sourceDocType,
        $isCurrent, $status, $changedBy,
    ]);

    return $uuid;
}

function valueToStorageString($value): ?string
{
    if ($value === null) return null;
    if (is_array($value)) return json_encode($value, JSON_UNESCAPED_UNICODE);
    return (string)$value;
}

function generateHistoryUuid(): string
{
    return sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
        mt_rand(0, 0xffff), mt_rand(0, 0xffff),
        mt_rand(0, 0xffff),
        mt_rand(0, 0x0fff) | 0x4000,
        mt_rand(0, 0x3fff) | 0x8000,
        mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
    );
}

/**
 * diffAndClassifyBatch — compare an incoming flat field=>value map against
 * current values (also flat field=>value) for one travelers.{column}, and
 * return a per-field decision list. Does not touch the DB except via
 * recordFieldHistory for non-conflict fields (callers still must persist
 * the merged column value themselves for 'update'/'renewal' fields).
 *
 * @param array $currentFlat  ['doc_number' => '...', 'bio_info.name' => '...', ...]
 * @param array $incomingFlat same shape, only the fields being changed
 * @return array{
 *   applied: array<string,mixed>,     // field_path => new value, safe to write now
 *   conflicts: array<string,mixed>,   // field_path => new value, BLOCKED
 *   history_uuids: array<string,string>
 * }
 */
function diffAndClassifyBatch(
    PDO $pdo,
    string $travelerSysId,
    string $columnName,
    array $currentFlat,
    array $incomingFlat,
    string $sourceType,
    ?string $sourceCommitBatch = null,
    ?string $sourceDocType = null,
    ?string $currentExpiryDate = null,
    ?string $changedBy = null
): array {
    $applied = [];
    $conflicts = [];
    $historyUuids = [];

    foreach ($incomingFlat as $fieldPath => $newValue) {
        $oldValue = $currentFlat[$fieldPath] ?? null;

        if (normalizeForCompare($oldValue) === normalizeForCompare($newValue)) {
            continue; // no real change, skip entirely (no history noise)
        }

        $changeType = classifyFieldChange(
            $columnName, $fieldPath, $oldValue, $newValue, $sourceType, $currentExpiryDate
        );

        $uuid = recordFieldHistory(
            $pdo, $travelerSysId, $columnName, $fieldPath,
            $oldValue, $newValue, $changeType, $sourceType,
            $sourceCommitBatch, $sourceDocType, $changedBy
        );
        $historyUuids[$fieldPath] = $uuid;

        if ($changeType === 'conflict_pending') {
            $conflicts[$fieldPath] = $newValue;
        } else {
            $applied[$fieldPath] = $newValue;
        }
    }

    return ['applied' => $applied, 'conflicts' => $conflicts, 'history_uuids' => $historyUuids];
}

/**
 * getPendingConflicts — list all unresolved conflicts for a traveler
 * (used by the st-informations.php badge + info-conflicts.php endpoint).
 */
function getPendingConflicts(PDO $pdo, string $travelerSysId): array
{
    $stmt = $pdo->prepare("
        SELECT uuid, column_name, field_path, old_value, new_value,
               source_type, source_commit_batch, source_doc_type, created_at
        FROM traveler_field_history
        WHERE traveler_sys_id = ? AND status = 'pending'
        ORDER BY created_at DESC
    ");
    $stmt->execute([$travelerSysId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * resolveConflict — Accept or Reject one pending conflict row.
 * On accept: marks it conflict_accepted/applied/is_current=1 and returns the
 * field_path + new_value so the caller can write it into travelers.{column}.
 * On reject: marks it conflict_rejected/rejected, nothing to apply.
 *
 * @return array{column_name:string, field_path:string, new_value:?string}|null
 *   null if accepted is false, or if uuid not found/not pending.
 */
function resolveConflict(PDO $pdo, string $uuid, bool $accept, ?string $resolvedBy = null): ?array
{
    $stmt = $pdo->prepare("SELECT * FROM traveler_field_history WHERE uuid = ? AND status = 'pending' LIMIT 1");
    $stmt->execute([$uuid]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return null;
    }

    if ($accept) {
        // Demote any other current row for this field, mark this one current+applied.
        $pdo->prepare("
            UPDATE traveler_field_history
            SET is_current = 0
            WHERE traveler_sys_id = ? AND column_name = ? AND field_path = ? AND is_current = 1
        ")->execute([$row['traveler_sys_id'], $row['column_name'], $row['field_path']]);

        $pdo->prepare("
            UPDATE traveler_field_history
            SET change_type = 'conflict_accepted', status = 'applied',
                is_current = 1, resolved_at = NOW()
            WHERE uuid = ?
        ")->execute([$uuid]);

        return [
            'column_name' => $row['column_name'],
            'field_path'  => $row['field_path'],
            'new_value'   => $row['new_value'],
        ];
    }

    $pdo->prepare("
        UPDATE traveler_field_history
        SET change_type = 'conflict_rejected', status = 'rejected', resolved_at = NOW()
        WHERE uuid = ?
    ")->execute([$uuid]);

    return null;
}

/**
 * flattenAssoc — turn a nested assoc array into dotted field_path => value
 * pairs (one level of nesting only, which covers bio_info.*, nid_info.*).
 * Non-array leaf values pass through as-is.
 */
function flattenAssoc(array $data, string $prefix = ''): array
{
    $out = [];
    foreach ($data as $key => $value) {
        $path = $prefix ? "{$prefix}.{$key}" : (string)$key;
        if (is_array($value) && !array_is_list($value)) {
            $out += flattenAssoc($value, $path);
        } else {
            $out[$path] = is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : $value;
        }
    }
    return $out;
}

/**
 * applyFlatToNested — write flat dotted field_path => value pairs back into
 * a nested assoc array (inverse of flattenAssoc), merging onto $base.
 */
function applyFlatToNested(array $base, array $flat): array
{
    foreach ($flat as $path => $value) {
        $parts = explode('.', $path);
        $ref = &$base;
        foreach ($parts as $i => $part) {
            if ($i === count($parts) - 1) {
                $ref[$part] = $value;
            } else {
                if (!isset($ref[$part]) || !is_array($ref[$part])) {
                    $ref[$part] = [];
                }
                $ref = &$ref[$part];
            }
        }
        unset($ref);
    }
    return $base;
}

// ============================================================================
// (2026-12-26) Details-tab <-> Information-tab field sync
// ============================================================================
/**
 * The Details tab (st-details.php / api/travelers/update.php) and the
 * Information tab (st-informations.php / api/travelers/update_info.php) both
 * read/write the SAME travelers.passport_info / travelers.nid_info JSON
 * columns, but historically used DIFFERENT key names for the same logical
 * field inside bio_info/nid_info (e.g. Details' "passport_number" vs
 * Information's "pp_number"). Neither tab ever overwrote the other's key, so
 * both sets of keys silently coexisted, out of sync, in the same object.
 *
 * CANONICAL_KEY is the single key name now used in storage going forward.
 * It matches the Details-tab's existing, human-readable naming (already the
 * convention `update.php` and the DB have used since before this fix).
 * $infoWizardKey is the Information-tab wizard's own key name (its UI/JS is
 * left unchanged — only the save path now translates to/from the canonical
 * key so both tabs end up reading/writing the exact same storage slot).
 */
const PASSPORT_CANONICAL_MAP = [
    // canonical_key => info-tab wizard key
    'passport_number'   => 'pp_number',
    'given_names'       => 'pp_given_name',
    'surname'           => 'pp_family_name',
    'date_of_birth'     => 'pp_dob',
    'date_of_issue'     => 'pp_issue_date',
    'date_of_expiry'    => 'pp_expiry_date',
    'place_of_birth'    => 'pp_pob',
    'issuing_authority' => 'pp_issuing_authority',
    // 'sex' is handled separately (see syncGenderAcrossTabs) because its
    // VALUE format also differs ("M"/"F" vs "male"/"female"), not just the key.
];

const NID_CANONICAL_MAP = [
    'national_id' => 'nid_number',
    'issue_date'  => 'nid_isue_date', // (sic) Information-tab's own typo'd field name, left as-is
];

/**
 * GEMINI_PASSPORT_KEY_ALIASES — (2026-12-29 fix) Gemini-এর passport extraction
 * prompt (classify-document.php এর buildClassifyPrompt()) কোনো নির্দিষ্ট key
 * নাম enforce করে না — doc_data পুরোটাই freeform, Gemini নিজের মতো key বানায়।
 * এর ফলে "given name"-এর জন্য কখনো `given_names`, কখনো `given_name`, কখনো
 * `first_name` আসতে পারে — আর commit-documents.php আগে raw $docData সরাসরি
 * bio_info-তে বসিয়ে দিত (normalize ছাড়াই), তাই st-informations.php-এর
 * hardcoded `bio.given_names` lookup silently fail করতো surname ঠিক থাকলেও।
 *
 * এই map প্রতিটা canonical key-র সম্ভাব্য alias variant গুলো দেয়, যেগুলো
 * normalizePassportDocData() দিয়ে canonical key-তে fold করা হয়।
 */
const GEMINI_PASSPORT_KEY_ALIASES = [
    'given_names'       => ['given_names', 'given_name', 'first_name', 'forename', 'forenames'],
    'surname'           => ['surname', 'family_name', 'last_name'],
    'passport_number'   => ['passport_number', 'doc_number', 'document_number'],
    'date_of_birth'     => ['date_of_birth', 'dob', 'birth_date'],
    'date_of_issue'     => ['date_of_issue', 'issue_date'],
    'date_of_expiry'    => ['date_of_expiry', 'expiry_date', 'expiration_date'],
    'place_of_birth'    => ['place_of_birth', 'pob', 'birth_place'],
    'issuing_authority' => ['issuing_authority', 'authority'],
    'nationality'       => ['nationality'],
    'sex'               => ['sex', 'gender'],
    // (2026-12-30 fix) st-details.php-এর Details-tab hard-reads এই exact
    // key গুলো ($bio['permanent_address'], $bio['full_name']) কোনো
    // fallback ছাড়াই — কিন্তু Gemini prompt এই key নাম enforce করতো না,
    // তাই address কখনো 'address'/'home_address' নামে আসতো, আর full_name
    // কখনোই আসতো না (prompt শুধু given_names+surname আলাদা চায়)।
    'permanent_address' => ['permanent_address', 'address', 'home_address', 'present_address'],
    'emergency_contact_name'         => ['emergency_contact_name', 'emergency_contact'],
    'emergency_contact_relationship' => ['emergency_contact_relationship', 'relationship'],
    'emergency_contact_telephone'    => ['emergency_contact_telephone', 'emergency_telephone', 'telephone', 'phone'],
];

/**
 * normalizePassportDocData — Gemini থেকে আসা raw passport doc_data কে
 * canonical key নামে normalize করে, যাতে extraction output সবসময় একই
 * key-shape-এ bio_info-তে জমা হয় (manual-edit path/update_info.php যেভাবে
 * ইতিমধ্যে canonical key ব্যবহার করে, সেই একই convention)। অচেনা/অতিরিক্ত
 * key (যেগুলোর কোনো canonical mapping নেই, যেমন address, spouse_name) যেমন
 * ছিল তেমনই রাখা হয় — শুধু পরিচিত alias-গুলোই fold করা হয়।
 */
function normalizePassportDocData(array $docData): array
{
    $out = $docData;
    foreach (GEMINI_PASSPORT_KEY_ALIASES as $canonical => $aliases) {
        if (array_key_exists($canonical, $out) && trim((string)$out[$canonical]) !== '') {
            continue; // canonical key already present with a real value
        }
        foreach ($aliases as $alias) {
            if ($alias === $canonical) continue;
            if (array_key_exists($alias, $docData) && trim((string)$docData[$alias]) !== '') {
                $out[$canonical] = $docData[$alias];
                break;
            }
        }
    }

    // (2026-12-30 fix) st-details.php-এর Full Name field কখনো আলাদা করে
    // populate হতো না, কারণ Gemini prompt শুধু given_names/surname আলাদা
    // key হিসেবে চায় — কোনো combined full_name key কখনো আসে না। উপরের
    // alias-map দিয়ে given_names/surname ইতিমধ্যে normalize হয়ে গেছে,
    // তাই এখানে সেগুলো জোড়া লাগিয়ে full_name বানানো হলো।
    if (empty(trim((string)($out['full_name'] ?? '')))) {
        $computedFullName = trim(($out['given_names'] ?? '') . ' ' . ($out['surname'] ?? ''));
        if ($computedFullName !== '') {
            $out['full_name'] = $computedFullName;
        }
    }

    // (2026-12-30 fix) st-informations.php-এর Emergency Contact ব্লক নেস্টেড
    // bio.emergency_contact.{name,relationship,telephone} অবজেক্ট পড়ে, কিন্তু
    // Gemini flat key emit করে (উপরের alias-map দিয়ে এখন normalize হয়)।
    // এখানে flat key গুলো থেকে সেই নেস্টেড অবজেক্ট বানানো হলো, যাতে passport-এর
    // ৩য় পাতা (bio page-এর সাথে স্ক্যান হওয়া) থেকে Gemini এগুলো তুলতে পারলে
    // UI-তে দেখা যায়।
    $ecName  = trim((string)($out['emergency_contact_name'] ?? ''));
    $ecRel   = trim((string)($out['emergency_contact_relationship'] ?? ''));
    $ecPhone = trim((string)($out['emergency_contact_telephone'] ?? ''));
    if ($ecName !== '' || $ecRel !== '' || $ecPhone !== '') {
        $existing = is_array($out['emergency_contact'] ?? null) ? $out['emergency_contact'] : [];
        $out['emergency_contact'] = array_filter([
            'name'         => $existing['name'] ?? ($ecName !== '' ? $ecName : null),
            'relationship' => $existing['relationship'] ?? ($ecRel !== '' ? $ecRel : null),
            'telephone'    => $existing['telephone'] ?? ($ecPhone !== '' ? $ecPhone : null),
        ], fn($v) => $v !== null);
    }

    return $out;
}

/**
 * canonicalSexToWizardGender — "M"/"F" (Details-tab/passport convention) ->
 * "male"/"female" (Information-tab wizard dropdown convention).
 */
function canonicalSexToWizardGender(?string $sex): ?string
{
    if ($sex === null) return null;
    $s = strtoupper(trim($sex));
    if ($s === 'M' || $s === 'MALE') return 'male';
    if ($s === 'F' || $s === 'FEMALE') return 'female';
    return null; // unrecognized — don't guess, leave wizard field untouched
}

/**
 * wizardGenderToCanonicalSex — inverse of the above, for when the user
 * changes the Information-tab's gender dropdown.
 */
function wizardGenderToCanonicalSex(?string $gender): ?string
{
    if ($gender === null) return null;
    $g = strtolower(trim($gender));
    if ($g === 'male' || $g === 'm') return 'M';
    if ($g === 'female' || $g === 'f') return 'F';
    return null;
}

/**
 * splitFullName — "Asif Mostofa Sazid" -> givenName="Asif Mostofa",
 * familyName="Sazid". Mirrors st-informations.php's own JS splitName()
 * (last whitespace-separated word = family name) so both sides agree on
 * the same split convention.
 */
function splitFullName(?string $full): array
{
    $full = trim((string)$full);
    if ($full === '') {
        return ['given' => '', 'family' => ''];
    }
    $parts = preg_split('/\s+/', $full);
    if (count($parts) > 1) {
        $family = array_pop($parts);
        $given  = implode(' ', $parts);
    } else {
        $given  = $parts[0];
        $family = '';
    }
    return ['given' => $given, 'family' => $family];
}

/**
 * joinGivenFamily — inverse of splitFullName, for building the Details-tab's
 * single flat "full_name"-style string out of the Information-tab's split
 * given/family fields (used for family members: father/mother/spouse).
 */
function joinGivenFamily(?string $given, ?string $family): string
{
    $given = trim((string)$given);
    $family = trim((string)$family);
    return trim($given . ' ' . $family);
}

/**
 * syncPassportFieldsToWizardKeys — given a flat array of CANONICAL passport
 * field changes (Details-tab key names) that were just saved, return the
 * equivalent flat array using the Information-tab wizard's own key names,
 * ready to be merged into passport_info[*].bio_info by the Information-tab
 * save path (or pushed live into its DOM). Handles the gender value-format
 * conversion automatically.
 *
 * @param array $canonicalChanged  e.g. ['passport_number' => 'A1234567', 'sex' => 'M']
 * @return array e.g. ['pp_number' => 'A1234567', 'pp_gender' => 'male']
 */
function syncPassportFieldsToWizardKeys(array $canonicalChanged): array
{
    $out = [];
    foreach (PASSPORT_CANONICAL_MAP as $canonical => $wizardKey) {
        if (array_key_exists($canonical, $canonicalChanged)) {
            $out[$wizardKey] = $canonicalChanged[$canonical];
        }
    }
    if (array_key_exists('sex', $canonicalChanged)) {
        $mapped = canonicalSexToWizardGender($canonicalChanged['sex']);
        if ($mapped !== null) {
            $out['pp_gender'] = $mapped;
        }
    }
    return $out;
}

/**
 * syncWizardKeysToPassportFields — inverse: Information-tab wizard key names
 * -> Details-tab canonical key names, for propagating an Information-tab
 * save back into the Details-tab's storage/DOM.
 *
 * @param array $wizardChanged  e.g. ['pp_number' => 'A1234567', 'pp_gender' => 'male']
 * @return array e.g. ['passport_number' => 'A1234567', 'sex' => 'M']
 */
function syncWizardKeysToPassportFields(array $wizardChanged): array
{
    $wizardToCanonical = array_flip(PASSPORT_CANONICAL_MAP);
    $out = [];
    foreach ($wizardToCanonical as $wizardKey => $canonical) {
        if (array_key_exists($wizardKey, $wizardChanged)) {
            $out[$canonical] = $wizardChanged[$wizardKey];
        }
    }
    if (array_key_exists('pp_gender', $wizardChanged)) {
        $mapped = wizardGenderToCanonicalSex($wizardChanged['pp_gender']);
        if ($mapped !== null) {
            $out['sex'] = $mapped;
        }
    }
    return $out;
}

/** Same idea as the two functions above, but for nid_info. */
function syncNidFieldsToWizardKeys(array $canonicalChanged): array
{
    $out = [];
    foreach (NID_CANONICAL_MAP as $canonical => $wizardKey) {
        if (array_key_exists($canonical, $canonicalChanged)) {
            $out[$wizardKey] = $canonicalChanged[$canonical];
        }
    }
    return $out;
}

function syncWizardKeysToNidFields(array $wizardChanged): array
{
    $wizardToCanonical = array_flip(NID_CANONICAL_MAP);
    $out = [];
    foreach ($wizardToCanonical as $wizardKey => $canonical) {
        if (array_key_exists($wizardKey, $wizardChanged)) {
            $out[$canonical] = $wizardChanged[$wizardKey];
        }
    }
    return $out;
}

/**
 * syncFamilyNameToFamilyInfo — Details tab saved a flat father/mother/spouse
 * name string. Split it and upsert the matching relation entry inside
 * family_info.familyMembers[] (creating the member if it doesn't exist yet,
 * updating givenName/familyName in place if it does — dob/nationality on an
 * existing member are left untouched).
 *
 * @param array  $familyInfo   current decoded family_info column (may be [])
 * @param string $relation     'father' | 'mother' | 'spouse'
 * @param string $fullName     flat name string from the Details-tab field
 * @return array updated family_info, ready to json_encode and persist
 */
function syncFamilyNameToFamilyInfo(array $familyInfo, string $relation, string $fullName): array
{
    $split = splitFullName($fullName);
    $members = $familyInfo['familyMembers'] ?? [];
    if (!is_array($members)) {
        $members = [];
    }

    $found = false;
    foreach ($members as &$m) {
        if (($m['relation'] ?? '') === $relation) {
            $m['givenName'] = $split['given'];
            $m['familyName'] = $split['family'];
            $found = true;
            break;
        }
    }
    unset($m);

    if (!$found) {
        $members[] = [
            'relation'    => $relation,
            'givenName'   => $split['given'],
            'familyName'  => $split['family'],
            'dob'         => '',
            'nationality' => 'Bangladeshi',
        ];
    }

    $familyInfo['familyMembers'] = $members;
    return $familyInfo;
}

/**
 * familyInfoToFlatNames — inverse: given the family_info column, extract
 * father/mother/spouse as flat "Given Family" strings for the Details-tab
 * passport card's father_name/mother_name/spouse_name fields.
 *
 * @return array e.g. ['father_name' => 'Abdul Karim', 'mother_name' => '...']
 *   (only keys for relations actually present in familyMembers are returned)
 */
function familyInfoToFlatNames(array $familyInfo): array
{
    $relationToField = ['father' => 'father_name', 'mother' => 'mother_name', 'spouse' => 'spouse_name'];
    $out = [];
    $members = $familyInfo['familyMembers'] ?? [];
    if (!is_array($members)) {
        return $out;
    }
    foreach ($members as $m) {
        $relation = $m['relation'] ?? '';
        if (isset($relationToField[$relation])) {
            $joined = joinGivenFamily($m['givenName'] ?? '', $m['familyName'] ?? '');
            if ($joined !== '') {
                $out[$relationToField[$relation]] = $joined;
            }
        }
    }
    return $out;
}
