<?php
/**
 * FILE PATH: /server/confirmation_file_upload.php
 *
 * Shared helper for uploading a file to a service's Confirmation OR Booking
 * stage, BEFORE a task exists.
 *
 * ── WHY THIS EXISTS (read before copy-pasting into a new service module) ──
 * A Confirmation/Booking is always created and edited while its parent Work
 * is still in the "pending" stage — a task (in the `tasks` table) is only
 * created afterward, when the user explicitly clicks "Confirm & Create
 * Task". This means these uploads NEVER have a task_sys_id to rely on yet.
 *
 * The original air_ticket implementation of this (upload_conf_file in
 * api/air-tickets/endpoints.php) originally required a `tasks` JOIN to
 * resolve client info — which always failed with "Task/Work/Client not
 * found", because the task simply doesn't exist at that point. Fixed by
 * looking up client info directly from `works` via work_sys_id instead.
 *
 * When adding a Confirmation/Booking stage to a NEW service module (hotel,
 * visa, umrah, transport, ...), reuse this helper rather than re-deriving
 * client info from `tasks` — that mistake is exactly what caused the
 * original bug.
 *
 * ── FOLDER STRUCTURE ──
 * Each confirmation/booking gets its own sub-folder, so browsing the SMB
 * share immediately shows which files belong to which record:
 *   _clients/{client}/{work}/{service_slug}/confirmations/{confSysId}/f01.ext
 *   _clients/{client}/{work}/{service_slug}/bookings/{bookingSysId}/{kind}/f01.ext
 *
 * ── USAGE (confirmation — unchanged, back-compat wrapper) ──
 *   require_once __DIR__ . '/../../server/confirmation_file_upload.php';
 *   $saved = uploadConfirmationFile($pdo, [
 *       'work_sys_id'   => $confWorkSysId,
 *       'service_slug'  => 'hotel',              // 'air_ticket' | 'hotel' | 'visa' | ...
 *       'conf_sys_id'   => $confSysId,
 *       'existing_count'=> count($existingFiles), // for the f01/f02/... index
 *       'uploaded_by'   => $userName,
 *       'php_file'      => $_FILES['file'],       // the raw $_FILES['file'] entry
 *   ]);
 *
 * ── USAGE (booking) ──
 *   $saved = uploadBookingFile($pdo, [
 *       'work_sys_id'    => $bookingWorkSysId,
 *       'service_slug'   => 'air_ticket',
 *       'booking_sys_id' => $bookingSysId,
 *       'kind'           => 'booking_copy',       // 'booking_copy' | 'client_conversation'
 *       'existing_count' => count($existingFiles),
 *       'uploaded_by'    => $userName,
 *       'php_file'       => $_FILES['file'],
 *   ]);
 *
 *   // Both return ['name','file_name','smb_token','mime_type','uploaded_at','uploaded_by','_temp_local']
 *   // AI extraction (if any) is service-specific — run it yourself against
 *   // $saved['file_name'] / the temp path returned in $saved['_temp_local']
 *   // (delete that temp file yourself once you're done with it) and merge
 *   // an 'extracted_data' key into the entry before saving it into your
 *   // service's own confirmation/booking row.
 */

require_once __DIR__ . '/smb_upload_handler.php';
require_once __DIR__ . '/safe_folder_name.php';
require_once __DIR__ . '/live_storage.php';

/**
 * Stage-agnostic uploader shared by Confirmation and Booking. Both stages
 * happen before a task exists, so client info always comes from `works`
 * directly (see file header).
 *
 * @param string $stage      'confirmation' | 'booking'
 * @param string $recordId   conf_sys_id or booking_sys_id
 * @param string $subKind    only meaningful for booking: 'booking_copy' | 'client_conversation'
 * @throws Exception on any validation/upload failure — catch and convert to
 *         your endpoint's normal error-response shape.
 */
function _uploadStageFile(PDO $pdo, string $stage, string $recordId, ?string $subKind, array $args): array
{
    $workSysId  = $args['work_sys_id']  ?? '';
    $serviceSlug= $args['service_slug'] ?? '';
    $existingCt = (int)($args['existing_count'] ?? 0);
    $uploadedBy = $args['uploaded_by']  ?? 'system';
    $file       = $args['php_file']     ?? null;

    if (!$workSysId)   throw new Exception('work_sys_id required');
    if (!$serviceSlug) throw new Exception('service_slug required');
    if (!$recordId)    throw new Exception(($stage === 'booking' ? 'booking_sys_id' : 'conf_sys_id') . ' required');
    if (!$file)        throw new Exception('No file uploaded');
    if ($file['error'] !== UPLOAD_ERR_OK) throw new Exception('Upload error: ' . $file['error']);

    // ── Client info — from `works` directly, NEVER from `tasks` ───────
    // (see file header — this is the exact bug this helper prevents)
    $wStmt = $pdo->prepare("
        SELECT JSON_UNQUOTE(JSON_EXTRACT(client_info, '$.sys_id')) AS client_sys_id,
               JSON_UNQUOTE(JSON_EXTRACT(client_info, '$.name'))   AS client_name
        FROM works WHERE sys_id = ? LIMIT 1
    ");
    $wStmt->execute([$workSysId]);
    $wRow = $wStmt->fetch(PDO::FETCH_ASSOC);
    if (!$wRow || empty($wRow['client_sys_id'])) throw new Exception('Work/Client not found');

    $subFolder = $stage === 'booking'
        ? 'bookings/' . $recordId . ($subKind ? '/' . $subKind : '')
        : 'confirmations/' . $recordId;

    $ctx = [
        'client_sys_id' => $wRow['client_sys_id'],
        'client_name'   => $wRow['client_name'],
        'work_sys_id'   => $workSysId,
        'service_slug'  => $serviceSlug,
        'sub_folder'    => $subFolder, // per-record (and per-kind, for bookings) folder
    ];

    // ── File info ───────────────────────────────────────────────────
    $origName = $file['name'];
    $tmpPath  = $file['tmp_name'];
    $mimeType = $file['type'] ?: 'application/octet-stream';
    if (function_exists('finfo_file')) {
        $finfo    = finfo_open(FILEINFO_MIME_TYPE);
        $detected = finfo_file($finfo, $tmpPath);
        finfo_close($finfo);
        if ($detected) $mimeType = $detected;
    } elseif (function_exists('mime_content_type')) {
        $detected = mime_content_type($tmpPath);
        if ($detected) $mimeType = $detected;
    }
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

    // f01, f02, ... — recordId (+kind) is already the folder name, no need to repeat it
    $fileIdx  = str_pad($existingCt + 1, 2, '0', STR_PAD_LEFT);
    $fileName = 'f' . $fileIdx . ($ext ? ".{$ext}" : '');

    // ── SMB upload ──────────────────────────────────────────────────
    smbEnsureDir($ctx);
    $smbBase = smbBuildPath($ctx);
    $omv     = new OMV_SMB_Manager();

    $tempLocal = sys_get_temp_dir() . '/' . ($stage === 'booking' ? 'booking_up_' : 'conf_up_') . uniqid() . ($ext ? ".{$ext}" : '');
    if (!move_uploaded_file($tmpPath, $tempLocal)) throw new Exception('Failed to move file');
    $omv->paste_file($tempLocal, "{$smbBase}/{$fileName}");
    $smbToken = smbFileUrl("{$smbBase}/{$fileName}");

    return [
        'name'        => $origName,
        'file_name'   => $fileName,
        'smb_token'   => $smbToken,
        'mime_type'   => $mimeType,
        'uploaded_at' => date('d-m-Y H:i'),
        'uploaded_by' => $uploadedBy,
        // Caller owns this temp file: run AI extraction against it if needed,
        // then unlink() it. Not deleted here since some callers extract async.
        '_temp_local' => $tempLocal,
    ];
}

function uploadConfirmationFile(PDO $pdo, array $args): array
{
    return _uploadStageFile($pdo, 'confirmation', $args['conf_sys_id'] ?? '', null, $args);
}

/**
 * ── PREVIEW upload — for a Booking that doesn't exist yet ──────────────
 * Used by the Booking tab's "New" (unsaved) form: the user hasn't clicked
 * Save Booking yet, so there's no booking_sys_id to build an SMB folder
 * from. We stash the raw upload in the local temp dir (NOT SMB) under a
 * random token, and return that token to the client. The caller (endpoints.php)
 * runs AI extraction against the temp file and returns the result for the
 * form to auto-populate — nothing is written to SMB or the DB yet.
 *
 * Once the user actually clicks Save Booking, call
 * attachPendingBookingFile() for each pending token to move the temp file
 * into its real SMB folder (now that a booking_sys_id finally exists) and
 * get back a normal file-entry array to push into files_json/
 * conversation_files_json.
 *
 * Temp files are plain OS temp files — if the user never saves the
 * booking, they're simply cleaned up by the OS's normal temp-dir purging
 * (no separate GC needed here).
 */
function previewBookingFile(array $args): array
{
    $file = $args['php_file'] ?? null;
    if (!$file)       throw new Exception('No file uploaded');
    if ($file['error'] !== UPLOAD_ERR_OK) throw new Exception('Upload error: ' . $file['error']);

    $origName = $file['name'];
    $tmpPath  = $file['tmp_name'];
    $mimeType = $file['type'] ?: 'application/octet-stream';
    if (function_exists('finfo_file')) {
        $finfo    = finfo_open(FILEINFO_MIME_TYPE);
        $detected = finfo_file($finfo, $tmpPath);
        finfo_close($finfo);
        if ($detected) $mimeType = $detected;
    } elseif (function_exists('mime_content_type')) {
        $detected = mime_content_type($tmpPath);
        if ($detected) $mimeType = $detected;
    }
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

    $token     = 'bpend_' . bin2hex(random_bytes(12));
    $tempLocal = sys_get_temp_dir() . '/' . $token . ($ext ? ".{$ext}" : '');
    if (!move_uploaded_file($tmpPath, $tempLocal)) throw new Exception('Failed to move file');

    return [
        'temp_token'  => $token,
        'name'        => $origName,
        'mime_type'   => $mimeType,
        // Caller runs AI extraction against this path, then is done with it
        // (the file itself stays on disk until attachPendingBookingFile()
        // or the OS temp cleanup removes it).
        '_temp_local' => $tempLocal,
    ];
}

/**
 * Moves a previously-previewed temp file (see previewBookingFile) into its
 * real SMB folder now that a booking_sys_id exists, and returns a normal
 * file-entry array — same shape uploadBookingFile() returns, minus
 * '_temp_local' (nothing left to clean up by the caller; this function
 * deletes the temp file itself once the SMB copy succeeds).
 *
 * @param array $args  'work_sys_id', 'service_slug', 'booking_sys_id', 'kind',
 *                      'existing_count', 'uploaded_by', 'temp_token',
 *                      'temp_local' (the path previewBookingFile returned),
 *                      'original_name', 'mime_type'
 */
function attachPendingBookingFile(PDO $pdo, array $args): array
{
    $workSysId  = $args['work_sys_id']     ?? '';
    $serviceSlug= $args['service_slug']    ?? '';
    $bookingId  = $args['booking_sys_id']  ?? '';
    $kind       = $args['kind']            ?? 'booking_copy';
    $existingCt = (int)($args['existing_count'] ?? 0);
    $uploadedBy = $args['uploaded_by']     ?? 'system';
    $tempLocal  = $args['temp_local']      ?? '';
    $origName   = $args['original_name']   ?? basename($tempLocal);
    $mimeType   = $args['mime_type']       ?? 'application/octet-stream';

    if (!$workSysId)   throw new Exception('work_sys_id required');
    if (!$serviceSlug) throw new Exception('service_slug required');
    if (!$bookingId)   throw new Exception('booking_sys_id required');
    if (!$tempLocal || !file_exists($tempLocal)) throw new Exception('Pending file no longer available — please re-upload');

    $wStmt = $pdo->prepare("
        SELECT JSON_UNQUOTE(JSON_EXTRACT(client_info, '$.sys_id')) AS client_sys_id,
               JSON_UNQUOTE(JSON_EXTRACT(client_info, '$.name'))   AS client_name
        FROM works WHERE sys_id = ? LIMIT 1
    ");
    $wStmt->execute([$workSysId]);
    $wRow = $wStmt->fetch(PDO::FETCH_ASSOC);
    if (!$wRow || empty($wRow['client_sys_id'])) throw new Exception('Work/Client not found');

    $ctx = [
        'client_sys_id' => $wRow['client_sys_id'],
        'client_name'   => $wRow['client_name'],
        'work_sys_id'   => $workSysId,
        'service_slug'  => $serviceSlug,
        'sub_folder'    => 'bookings/' . $bookingId . '/' . $kind,
    ];

    $ext      = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    $fileIdx  = str_pad($existingCt + 1, 2, '0', STR_PAD_LEFT);
    $fileName = 'f' . $fileIdx . ($ext ? ".{$ext}" : '');

    smbEnsureDir($ctx);
    $smbBase = smbBuildPath($ctx);
    $omv     = new OMV_SMB_Manager();
    $omv->paste_file($tempLocal, "{$smbBase}/{$fileName}");
    $smbToken = smbFileUrl("{$smbBase}/{$fileName}");

    if (file_exists($tempLocal)) unlink($tempLocal);

    return [
        'name'        => $origName,
        'file_name'   => $fileName,
        'smb_token'   => $smbToken,
        'mime_type'   => $mimeType,
        'uploaded_at' => date('d-m-Y H:i'),
        'uploaded_by' => $uploadedBy,
    ];
}

/**
 * @param array $args  same shape as uploadConfirmationFile, plus:
 *                      'booking_sys_id' (required), 'kind' => 'booking_copy'|'client_conversation'
 */
function uploadBookingFile(PDO $pdo, array $args): array
{
    $kind = $args['kind'] ?? 'booking_copy';
    return _uploadStageFile($pdo, 'booking', $args['booking_sys_id'] ?? '', $kind, $args);
}

/**
 * Finds the temp file previewBookingFile() created for a given temp_token
 * (the extension wasn't known to the caller when it only had the token, so
 * this globs for it). Returns the full path, or null if it's gone (the
 * user waited too long and the OS reclaimed it, or they already saved once
 * and the token was already consumed — the client should tell the user to
 * re-upload in that case).
 */
function findPendingBookingTempFile(string $token): ?string
{
    if ($token === '' || !str_starts_with($token, 'bpend_')) return null;
    $matches = glob(sys_get_temp_dir() . '/' . $token . '.*');
    return $matches[0] ?? null;
}