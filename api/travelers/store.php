<?php
/**
 * Store Traveler - Creates traveler with file management and duplicate validation
 *
 * ── 2026-12-14 changes (Issue Tracker Part 1, items #1, #2, #3 + renewal flow) ──
 *
 * #1 Duplicate-check race condition:
 *    - travelers.passport_no / travelers.nid_no now have DB-level UNIQUE
 *      indexes (see migration SQL given separately — must be applied by
 *      hand before this code is deployed).
 *    - Empty passport_no/nid_no are now stored as NULL, not '' — MySQL's
 *      UNIQUE index treats multiple NULLs as distinct (so manual-entry
 *      travelers with no document number don't collide), but would treat
 *      multiple '' as a collision.
 *    - The INSERT is now wrapped so a 23000 (duplicate-key) SQLSTATE from
 *      a race that slipped past the earlier checkForDuplicates() call is
 *      caught and turned into the same friendly "duplicate" response,
 *      instead of a raw SQL error.
 *
 * #2 sys_id race condition:
 *    - Traveler sys_id generation now uses generateV2IDs() (sys_id_generator_v2.php),
 *      which takes a row lock (FOR UPDATE) held for the life of the
 *      transaction opened below — no longer the old v1 generateIDs().
 *
 * #3 Non-atomic create chain:
 *    - Directory creation → file move → DB insert is now wrapped in a
 *      single PDO transaction. If the DB insert fails, the transaction
 *      rolls back AND the local folder / SMB folder created earlier in
 *      this request are cleaned up, so no orphan folders are left behind
 *      without a traveler row. (SMB cleanup uses OMV_SMB_Manager's
 *      existing delete_directory() — unrelated to the separately-tracked,
 *      on-hold item #0 about that class's shell-escaping.)
 *
 * Renewal flow note (2026-12-14): the "same person, new passport number"
 * renewal case is NOT handled here. There is already a working mechanism
 * for it in commit-documents.php (updateTravelerColumn() + demoteOldPassport()),
 * reached from this page via the "এই মানুষটাই — নতুন Passport Upload করো"
 * button → goToRenewalUpload() → smart-upload.php. That path demotes the
 * old passport_info entry AND renames the underlying traveler_documents/SMB
 * files — a second, shallower renewal path here would only have updated
 * passport_info and would conflict with it. Do not add a parallel renewal
 * endpoint in this file; extend the existing Smart Upload path instead.
 */
// (2026-12-22, Issue #5 fix) this endpoint had no login/session check at
// all — anyone who could hit the URL could create travelers. requireApiLogin()
// starts the session itself and exits with a 401 JSON error if not logged in.
require_once '../../server/api_bootstrap.php';
requireApiLogin();

require '../../server/db_connection.php';
require '../../server/uuid_with_system_id_generator.php';
require '../../server/generate_meta_data.php';
require '../../server/make-dir.php';
require '../../server/make-smb-dir.php';
require_once '../../server/live_storage.php';
require_once '../../server/sys_id_generator_v2.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
error_reporting(E_ALL);
ini_set('display_errors', 1);

$data = json_decode(file_get_contents('php://input'), true);

if (!$data) {
    echo json_encode(['success' => false, 'message' => 'No data received']);
    exit;
}

if (empty($data['full_name'])) {
    echo json_encode(['success' => false, 'message' => 'Full name is required']);
    exit;
}

$forceCreate = $data['force_create'] ?? false;

// Track what this request creates on disk/SMB so it can be cleaned up
// on failure (#3 — atomic chain).
$createdServerPath = null;
$createdCloudPath = null;
$transactionStarted = false;

try {
    if (!$forceCreate) {
        $duplicateCheck = checkForDuplicates($pdo, $data);
        if ($duplicateCheck['has_duplicates']) {
            echo json_encode([
                'success' => false,
                'message' => 'Duplicate traveler found. Please review or force create.',
                'duplicates' => $duplicateCheck['duplicates']
            ]);
            exit;
        }
    }

    // ── Everything from here on (ID generation, folder creation, DB insert)
    // happens inside one transaction so a mid-chain failure can be rolled
    // back cleanly (#3). generateV2IDs() below detects $pdo->inTransaction()
    // and will NOT open a nested transaction — it reuses this one, so the
    // sys_id lock is held until this transaction commits/rolls back too.
    $pdo->beginTransaction();
    $transactionStarted = true;

    // Generate IDs — now via v2 generator (#2), race-safe under this transaction
    $uuid = generateV2IDs($pdo, 'travelers');
    $metaDataJson = buildMetaData(null, $_SESSION['user_name'] ?? 'system');

    // Clean sys_id and name - remove ALL spaces
    $cleanSysId = preg_replace('/\s+/u', '', $uuid['sys_id']);
    $cleanFullName = preg_replace('/\s+/u', '', $data['full_name']);
    $travelerFolderName = $cleanSysId . '_' . $cleanFullName;

    $SERVER_CUS_PATH = trim(file_get_contents('../../server-name.txt'));

    // Create directories
    $server_traveler_path = makeDir('travelers', $travelerFolderName);
    $createdServerPath = $server_traveler_path; // remember for cleanup on failure
    // (2026-12-23, SMB path restructure) new structure: {server}_travhub/travelers/{folder}
    // instead of the old flat {server}_travelers/{folder}. create_folder() now
    // creates missing parent segments on its own, so no manual pre-creation needed.
    $cloud_traveler_path = makeSMBDir("{$SERVER_CUS_PATH}_travhub/travelers", $travelerFolderName);
    if (!is_string($cloud_traveler_path) || strpos($cloud_traveler_path, '❌') === 0) {
        // (2026-12-23, Issue #7 fix) SMB folder creation failing used to be
        // silently tolerated — traveler creation would continue without
        // cloud storage, still reporting success:true. Now this throws, so
        // the outer catch (already set up for #3) rolls back the whole
        // transaction and cleans up anything created so far — atomic,
        // same model as the DB-insert-failure case.
        throw new RuntimeException('SMB folder creation failed: ' . (is_string($cloud_traveler_path) ? $cloud_traveler_path : 'unknown error'));
    }
    $createdCloudPath = $cloud_traveler_path;

    // Create subdirectories
    $subDirectories = [
        'all_documents', 'passport_identity', 'personal_documents',
        'professional_documents', 'financial_documents', 'travel_history', 'travel_documents',
        'photos_signature', 'countries_documents', 'nid'
    ];

    foreach ($subDirectories as $subDir) {
        $subDirPath = $server_traveler_path . '/' . $subDir;
        makeDir("travelers/{$travelerFolderName}", $subDir);

        // Fallback if makeDir fails
        if (!is_dir($subDirPath)) {
            $fullSubPath = '../../travelers/' . $travelerFolderName . '/' . $subDir;
            if (!is_dir($fullSubPath)) {
                mkdir($fullSubPath, 0777, true);
            }
        }

        makeSMBDir($cloud_traveler_path, $subDir);
    }
    
    // Handle file movement from tmp
    $documentType = $data['document_type'] ?? null;
    $filePath = $data['file_path'] ?? null;
    $movedFilePath = null;
    $movedCloudPath = null;
    
    if ($filePath && file_exists($filePath) && $documentType) {
        $targetSubDir = ($documentType === 'passport') ? 'passport_identity' : 'nid';
        
        // Systematic filename — Smart Upload (commit-documents.php)-এর একই convention:
        // {stem}_p1.{ext}, যেমন current_passport_bio_page_p1.jpg / nid_p1.jpg
        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION)) ?: 'jpg';
        $stem = ($documentType === 'passport') ? 'current_passport_bio_page' : 'nid';
        $cleanFileName = "{$stem}_p1.{$ext}";
        
        // Build target path
        $targetDir = $server_traveler_path . '/' . $targetSubDir;

        // ⚠️ একই traveler-এর জন্য এই endpoint দুবার call হলে (double-submit,
        // network retry, ইত্যাদি) fixed filename ($cleanFileName) এর কারণে
        // দ্বিতীয় upload প্রথমটাকে silently overwrite করে দিতে পারে —
        // commit-documents.php তে ঠিক এই কারণেই একবার আসল passport ফাইল
        // হারিয়ে গিয়েছিল। তাই লোকাল ও SMB দুই জায়গাতেই আগে থেকে ফাইল
        // থাকলে timestamp suffix যোগ করে unique নাম বানানো হচ্ছে।
        if (file_exists($targetDir . '/' . $cleanFileName)) {
            error_log("[store.php] Filename collision detected for {$cleanFileName} in {$targetDir} — adding suffix to prevent overwrite");
            $cleanFileName = "{$stem}_p1_" . date('His') . ".{$ext}";
        }

        $localTargetPath = $targetDir . '/' . $cleanFileName;
        
        // Ensure target directory exists
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0777, true);
        }
        
        // Copy file from tmp to traveler folder
        if (file_exists($filePath) && is_readable($filePath)) {
            if (copy($filePath, $localTargetPath)) {
                $movedFilePath = $localTargetPath;
                
                // Delete the original tmp file
                unlink($filePath);
                
                // Copy to SMB/cloud storage
                if (class_exists('OMV_SMB_Manager')) {
                    try {
                        $omv = new OMV_SMB_Manager();
                        $cloudTargetPath = rtrim($cloud_traveler_path, '/') . "/{$targetSubDir}/{$cleanFileName}";

                        // SMB-তেও একই নামে ফাইল আগে থেকে থাকলে (local-এ না
                        // থাকলেও, যেমন কেউ সরাসরি SMB থেকে ফাইল ডিলিট করে
                        // থাকলে) suffix যোগ করে unique করো
                        try {
                            $smbBaseDir = rtrim($cloud_traveler_path, '/') . "/{$targetSubDir}";
                            $existing = $omv->list_directory($smbBaseDir);
                            $existingNames = array_map(
                                fn($f) => is_array($f) ? ($f['name'] ?? '') : (string)$f,
                                $existing ?: []
                            );
                            if (in_array($cleanFileName, $existingNames, true)) {
                                error_log("[store.php] SMB filename collision for {$cleanFileName} — adding suffix");
                                $cleanFileName = "{$stem}_p1_" . date('His') . "_smb.{$ext}";
                                $cloudTargetPath = rtrim($cloud_traveler_path, '/') . "/{$targetSubDir}/{$cleanFileName}";
                            }
                        } catch (Throwable $e) {
                            // list_directory ব্যর্থ হলে original নামেই এগোও (fail-open)
                        }

                        $pasteStatus = $omv->paste_file($localTargetPath, $cloudTargetPath);

                        // paste_file may return true, 1, a path string, or other truthy value on success
                        if ($pasteStatus !== false && $pasteStatus !== null && $pasteStatus !== 0) {
                            $movedCloudPath = $cloudTargetPath;
                        } else {
                            // (2026-12-23, Issue #7 fix) used to just error_log and
                            // continue with success:true — now throws so the whole
                            // creation is rolled back instead of silently missing
                            // its cloud copy.
                            throw new RuntimeException("SMB file copy failed: " . var_export($pasteStatus, true) . " for {$cloudTargetPath}");
                        }
                    } catch (RuntimeException $e) {
                        // (2026-12-23, Issue #7 fix) re-throw our own failure above
                        // so the outer catch handles rollback/cleanup.
                        throw $e;
                    } catch (Exception $e) {
                        // (2026-12-23, Issue #7 fix) any other unexpected SMB
                        // exception also now fails the whole creation, instead
                        // of being silently swallowed.
                        throw new RuntimeException('SMB copy threw: ' . $e->getMessage());
                    }
                }
            }
        }
    }

    // Prepare document info for DB
    $passportInfo = null;
    $nidInfo = null;
    $passportNo = null;
    $nidNo = null;
    
    if (isset($data['extracted_data']) && $data['extracted_data'] && $documentType) {
        $extractedData = $data['extracted_data'];
        
        // Add metadata
        $extractedData['_metadata'] = [
            'saved_at' => date('d-m-Y H:i:s'),
            'page_type' => $extractedData['page_type'] ?? $documentType,
            'source_file' => $movedFilePath ?? $filePath ?? 'unknown',
            'created_by' => $_SESSION['user_name'] ?? 'system'
        ];
        
        $docArray = [$extractedData];
        
        if ($documentType === 'passport') {
            $passportInfo = json_encode($docArray);
            $passportNo = $data['document_number'] ?? ($extractedData['bio_info']['passport_number'] ?? null);
        } else {
            $nidInfo = json_encode($docArray);
            $nidNo = $data['document_number'] ?? ($extractedData['nid_info']['nid_number'] ?? null);
        }
    } else {
        // Manual entry
        if ($documentType === 'passport' && !empty($data['document_number'])) {
            $passportNo = $data['document_number'];
        } elseif ($documentType === 'nid' && !empty($data['document_number'])) {
            $nidNo = $data['document_number'];
        }
    }

    // ── traveler_documents row (initial passport/NID scan) ──────────────────
    // SMB cloud path থাকলেই row বসাবো (SMB is the source of truth)
    $initialDocSysId = null;
    if ($movedCloudPath && $documentType) {
        $docNumberForInsert = ($documentType === 'passport') ? $passportNo : $nidNo;
        $initialDocSysId = insertInitialTravelerDocument(
            $pdo,
            $cleanSysId,
            $documentType,
            $targetSubDir,
            $docNumberForInsert,
            $extractedData ?? [],
            $cleanFileName ?? null,
            $movedFilePath,
            $_SESSION['user_name'] ?? 'system'
        );
    }

    // Extra fields from create form
    $phoneVal = $data['phone']
        ? json_encode(['primary_no' => $data['phone'], 'secondary_no' => []])
        : json_encode(['primary_no' => '', 'secondary_no' => []]);

    $emailVal = $data['email']
        ? json_encode(['primary' => $data['email'], 'secondary' => []])
        : json_encode(['primary' => '', 'secondary' => []]);

    // passport bio_info থেকে auto-populate
    $bio = [];
    if (!empty($extractedData)) {
        $bio = $extractedData['bio_info'] ?? $extractedData ?? [];
    }
    if (empty($bio) && !empty($docArray)) {
        $bio = $docArray[0]['bio_info'] ?? [];
    }

    $presentAddr   = $data['address']['present']   ?? '';
    $permanentAddr = $data['address']['permanent']  ?? ($bio['permanent_address'] ?? '');
    $addressVal    = json_encode(['present' => $presentAddr, 'permanent' => $permanentAddr]);

    $personalData = $data['personal_info'] ?? [];
    if (empty($personalData['gender']) && !empty($bio['sex'])) {
        $sex = strtolower($bio['sex']);
        $personalData['gender'] = $sex === 'm' ? 'male' : ($sex === 'f' ? 'female' : $sex);
    }
    if (empty($personalData['place_of_birth']) && !empty($bio['place_of_birth'])) {
        $personalData['place_of_birth'] = $bio['place_of_birth'];
    }
    $personalInfo = !empty($personalData) ? json_encode($personalData) : null;

    $familyData = $data['family_info'] ?? [];
    if (empty($familyData['father_name']) && !empty($bio['father_name'])) {
        $familyData['father_name'] = $bio['father_name'];
    }
    if (empty($familyData['mother_name']) && !empty($bio['mother_name'])) {
        $familyData['mother_name'] = $bio['mother_name'];
    }
    if (empty($familyData['spouse_name']) && !empty($bio['spouse_name'])) {
        $familyData['spouse_name'] = $bio['spouse_name'];
    }
    if (empty($familyData['emergency_contact']) && !empty($bio['emergency_contact'])) {
        $ec = $bio['emergency_contact'];
        $familyData['emergency_contact'] = is_array($ec)
            ? ($ec['name'] ?? '') . ' — ' . ($ec['telephone'] ?? '')
            : (string)$ec;
    }
    $familyInfo = !empty($familyData) ? json_encode($familyData) : null;

    // Insert into database
    // (#1) passport_no/nid_no must be NULL, never '', so the UNIQUE index
    // doesn't treat two manual-entry travelers with no document number as
    // duplicates of each other.
    $passportNoForInsert = ($passportNo !== null && $passportNo !== '') ? $passportNo : null;
    $nidNoForInsert       = ($nidNo !== null && $nidNo !== '') ? $nidNo : null;

    $stmt = $pdo->prepare("
        INSERT INTO travelers (
            uuid, sys_id, name, date_of_birth,
            phone, email, address, status,
            smb_path, server_path, meta_data,
            passport_no, nid_no, passport_info, nid_info,
            personal_info, family_info
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $stmt->execute([
        $uuid['uuid'],
        $cleanSysId,
        strtoupper($data['full_name']),
        $data['date_of_birth'] ?? null,
        $phoneVal,
        $emailVal,
        $addressVal,
        $data['status'] ?? 'active',
        $cloud_traveler_path,
        $server_traveler_path,
        $metaDataJson,
        $passportNoForInsert,
        $nidNoForInsert,
        $passportInfo,
        $nidInfo,
        $personalInfo,
        $familyInfo,
    ]);

    $travelerId = $pdo->lastInsertId();

    // work_sys_id দেওয়া থাকলে automatically link করো
    if (!empty($data['work_sys_id'])) {
        $workSysId = $data['work_sys_id'];
        $wStmt = $pdo->prepare("SELECT traveler_sys_ids FROM works WHERE sys_id = ? LIMIT 1");
        $wStmt->execute([$workSysId]);
        $work = $wStmt->fetch(PDO::FETCH_ASSOC);
        if ($work) {
            $refs = json_decode($work['traveler_sys_ids'] ?? '[]', true) ?? [];
            // Already linked না থাকলে add করো
            $alreadyLinked = array_filter($refs, fn($r) => ($r['traveler_sys_id'] ?? '') === $cleanSysId);
            if (empty($alreadyLinked)) {
                $refs[] = ['traveler_sys_id' => $cleanSysId, 'name' => $data['full_name']];
                $pdo->prepare("UPDATE works SET traveler_sys_ids = ? WHERE sys_id = ?")
                    ->execute([json_encode($refs), $workSysId]);
            }
        }
    }

    // (#3) Everything succeeded — commit the transaction now. Only after
    // a successful commit do we consider the created folders "real";
    // before this point, any thrown exception below triggers cleanup.
    $pdo->commit();
    $transactionStarted = false;

    echo json_encode([
        'success' => true,
        'message' => 'Traveler created successfully',
        'traveler_id' => $cleanSysId,
        'sys_id' => $cleanSysId,
        'folder' => $travelerFolderName,
        'initial_document_sys_id' => $initialDocSysId
    ]);

} catch (Throwable $e) {
    // (#3) Roll back the DB transaction first, before touching the filesystem/SMB.
    if ($transactionStarted && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    // (#3) Clean up any folders this request created, so a failed create
    // doesn't leave orphan directories with no traveler row behind.
    if ($createdServerPath && is_dir($createdServerPath)) {
        _storePhpRecursiveRmdir($createdServerPath);
    }
    if ($createdCloudPath && class_exists('OMV_SMB_Manager')) {
        try {
            $omv = new OMV_SMB_Manager();
            $omv->delete_directory($createdCloudPath);
        } catch (Throwable $cleanupErr) {
            error_log('[store.php] SMB cleanup after failed create threw: ' . $cleanupErr->getMessage());
        }
    }

    // (#1) A duplicate-key violation here means another request won the
    // race between our earlier checkForDuplicates() call and this INSERT.
    // Surface it as the same friendly "duplicate" response instead of a
    // raw SQL error.
    $isDuplicateKeyError = ($e instanceof PDOException) && (string)$e->getCode() === '23000';

    if ($isDuplicateKeyError) {
        echo json_encode([
            'success' => false,
            'message' => 'এই Passport/NID নম্বর দিয়ে এর মধ্যেই একজন traveler তৈরি হয়ে গেছে (সম্ভবত আরেকটা request একইসময়ে create করেছে) — পেজ রিফ্রেশ করে আবার duplicate-check করুন।',
            'duplicate_key_conflict' => true,
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
    }
}

/**
 * Recursively delete a local directory (used for #3 rollback cleanup only).
 */
function _storePhpRecursiveRmdir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = scandir($dir);
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . '/' . $item;
        if (is_dir($path)) {
            _storePhpRecursiveRmdir($path);
        } else {
            @unlink($path);
        }
    }
    @rmdir($dir);
}

/**
 * insertInitialTravelerDocument — traveler create সময় passport/NID scan এর জন্য
 * traveler_documents এ একটা row বসায়, ঠিক যেভাবে commit-documents.php Smart Upload
 * এর সময় করে (একই টেবিল, একই smb_folder convention)।
 */
function insertInitialTravelerDocument(
    PDO $pdo,
    string $travelerSysId,
    string $documentType,      // 'passport' | 'nid'
    string $smbFolder,         // 'passport_identity' | 'nid'
    ?string $docNumber,
    array  $extractedData,
    ?string $filename,
    ?string $serverFilePath,
    string $createdBy
): ?string {
    try {
        $v2    = generateV2IDs($pdo, 'traveler_documents');
        $uuid  = $v2['uuid'];
        $sysId = $v2['sys_id'];

        $now = date('Y-m-d H:i:s');
        $metaData = json_encode([
            'created_by_date' => ['by' => $createdBy, 'date' => $now],
            'updated_by_date' => [],
        ]);

        $summary = $extractedData['summary'] ?? null;
        $docData = $extractedData ? json_encode($extractedData, JSON_UNESCAPED_UNICODE) : null;

        $filenameStem = $filename
            ? preg_replace('/\.[^.]+$/', '', $filename)
            : null;

        $stmt = $pdo->prepare("
            INSERT INTO traveler_documents (
                uuid, sys_id, traveler_id, batch_id,
                doc_type, doc_number,
                passport_status, summary, doc_data,
                confidence, needs_review, classification_mode,
                original_filename, suggested_filename_stem,
                smb_folder, server_path,
                page_count, pages,
                is_primary, status, meta_data
            ) VALUES (
                ?, ?, ?, NULL,
                ?, ?,
                ?, ?, ?,
                ?, 0, 'manual',
                ?, ?,
                ?, ?,
                ?, ?,
                1, 'active', ?
            )
        ");

        $stmt->execute([
            $uuid, $sysId, $travelerSysId,
            $documentType, $docNumber ?: null,
            $documentType === 'passport' ? 'current' : null,
            $summary, $docData,
            1.0,
            $filename, $filenameStem,
            $smbFolder, $serverFilePath,
            1, json_encode([[ 'page_no' => 1, 'filename' => $filename, 'page_type' => $documentType ]], JSON_UNESCAPED_UNICODE),
            $metaData,
        ]);

        return $sysId;
    } catch (Throwable $e) {
        // (2026-12-23, Issue #8 fix) used to swallow this and return null —
        // traveler creation would still report success:true even though the
        // initial passport/NID scan document row was never created. Now
        // re-thrown so the outer catch (same atomic rollback used for #3/#7)
        // fails the whole creation instead.
        error_log('[store.php] insertInitialTravelerDocument failed: ' . $e->getMessage());
        throw new RuntimeException('insertInitialTravelerDocument failed: ' . $e->getMessage());
    }
}

function checkForDuplicates($pdo, $data) {
    $fullName = trim($data['full_name'] ?? '');
    $documentNumber = trim($data['document_number'] ?? '');
    $documentType = $data['document_type'] ?? '';
    $dateOfBirth = trim($data['date_of_birth'] ?? '');
    
    $duplicates = [];
    
    if (empty($fullName) && empty($documentNumber)) {
        return ['has_duplicates' => false, 'duplicates' => []];
    }
    
    if (!empty($fullName) && !empty($documentNumber)) {
        $column = ($documentType === 'passport') ? 'passport_no' : 'nid_no';
        $stmt = $pdo->prepare("SELECT sys_id, name FROM travelers WHERE name = ? AND {$column} = ?");
        $stmt->execute([$fullName, $documentNumber]);
        if ($stmt->fetch()) {
            $duplicates[] = ['type' => 'name_document_match'];
        }
    }
    
    if (!empty($fullName) && !empty($documentNumber) && !empty($dateOfBirth)) {
        $column = ($documentType === 'passport') ? 'passport_no' : 'nid_no';
        $stmt = $pdo->prepare("SELECT sys_id, name FROM travelers WHERE name = ? AND {$column} = ? AND date_of_birth = ?");
        $stmt->execute([$fullName, $documentNumber, $dateOfBirth]);
        if ($stmt->fetch()) {
            $duplicates[] = ['type' => 'full_match'];
        }
    }
    
    if (!empty($fullName) && !empty($dateOfBirth)) {
        $stmt = $pdo->prepare("SELECT sys_id, name FROM travelers WHERE name = ? AND date_of_birth = ?");
        $stmt->execute([$fullName, $dateOfBirth]);
        if ($stmt->fetch()) {
            $duplicates[] = ['type' => 'name_dob_match'];
        }
    }
    
    return [
        'has_duplicates' => !empty($duplicates),
        'duplicates' => $duplicates
    ];
}
?>