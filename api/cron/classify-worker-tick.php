<?php
/**
 * FILE PATH: api/cron/classify-worker-tick.php
 *
 * Feature F4 (2026-12-27) — async PDF classification cron tick.
 *
 * Moved here from server/classify_worker.php (2026-12-30) to match this
 * project's established cron convention (see api/cron/monthly_pl_snapshot.php):
 * one file, dual CLI/HTTP mode via CLI_MODE, HTTP calls gated by a token.
 *
 * Crontab entry (add via: crontab -e):
 *   * * * * * php /path/to/tmss/api/cron/classify-worker-tick.php >> /path/to/tmss/logs/classify_worker.log 2>&1
 *
 * HTTP trigger (token-protected, same convention as monthly_pl_snapshot.php):
 *   GET /api/cron/classify-worker-tick.php?token=trhb_cron_2026
 *
 * Each tick:
 *   1. assignFreeSlots() — N-slot FIFO: give the oldest pending job(s) any
 *      currently-free slot (row-locked, race-safe).
 *   2. For every job currently holding a slot ('processing'), advance it by
 *      exactly ONE sliding window (CLASSIFY_WINDOW_SIZE pages, with
 *      CLASSIFY_WINDOW_OVERLAP overlap from the previous window), carrying
 *      the previous window's raw doc_data forward as extra prompt context.
 *   3. When a job's last window finishes, merge all windows' doc_data into
 *      one final doc_data, generate ONE final narrative summary from the
 *      merged data (preserving the D/F2/F3 "concrete facts in summary" fix),
 *      store it in `result`, and free the slot.
 *   4. On a window failure, mark the job 'failed' (with error_message) and
 *      free the slot — does not retry indefinitely, to avoid clogging a slot
 *      forever on a bad PDF.
 *
 * This script does NOT delete classify_tokens — that's the sync-path token
 * system. Completed async-job results are read directly from
 * classify_jobs.result by job-status.php / jobs-list.php / smart-upload.php's
 * polling loop, and fed into the SAME commit flow as sync results once the
 * user reviews and commits them.
 */

define('CLI_MODE', php_sapi_name() === 'cli');

if (!CLI_MODE) {
    header('Content-Type: application/json; charset=utf-8');
    $token = $_GET['token'] ?? $_SERVER['HTTP_X_CRON_TOKEN'] ?? '';
    if ($token !== 'trhb_cron_2026') {
        http_response_code(403);
        exit(json_encode(['error' => 'Forbidden']));
    }
}

require_once __DIR__ . '/../../server/db_connection.php';
require_once __DIR__ . '/../../server/classify_job_queue.php';

// Reuse buildClassifyPrompt() / callGeminiMultiImage() / formatDateForDb() /
// sanitizeDocType() / sanitizeStem() from classify-document.php without
// duplicating them. Defining CLASSIFY_DOCUMENT_INCLUDED (and NOT
// CLASSIFY_DOCUMENT_HTTP_ENTRY) BEFORE the require tells that file this is a
// function-reuse include, not a real HTTP hit to it — this is the one signal
// that file trusts, since this tick script itself can run under either CLI
// or (token-protected) HTTP SAPI, so SAPI alone can't distinguish the two
// anymore (see the note in classify-document.php for the full story).
define('CLASSIFY_DOCUMENT_INCLUDED', true);
chdir(__DIR__ . '/../travelers'); // so classify-document.php's relative requires (../../server/...) resolve
require_once __DIR__ . '/../travelers/classify-document.php';

date_default_timezone_set('Asia/Dhaka');

$GEMINI_API_KEY = trim(@file_get_contents(__DIR__ . '/../../gemini-apikey.txt'));
$GEMINI_MODEL   = trim(@file_get_contents(__DIR__ . '/../../gemini-model.txt')) ?: 'gemini-2.5-flash';

if (!$GEMINI_API_KEY) {
    clog('[classify_worker] Gemini API key not configured — aborting tick');
    if (!CLI_MODE) echo json_encode(['status' => 'error', 'message' => 'Gemini API key not configured']);
    exit(1);
}

clog('[classify_worker] tick start ' . date('Y-m-d H:i:s'));

// Step 1 — N-slot FIFO assignment (race-safe, row-locked)
assignFreeSlots($pdo);

// Step 2 — advance every active job by one window
$activeJobs = getActiveProcessingJobs($pdo);
clog('[classify_worker] ' . count($activeJobs) . ' active job(s) this tick');

foreach ($activeJobs as $job) {
    processOneWindow($pdo, $job, $GEMINI_API_KEY, $GEMINI_MODEL, $VALID_DOC_TYPES);
}

clog('[classify_worker] tick end ' . date('Y-m-d H:i:s'));

if (!CLI_MODE) {
    echo json_encode(['status' => 'success', 'active_jobs' => count($activeJobs)]);
}

// ════════════════════════════════════════════════════════════════════════════
// clog — same convention as monthly_pl_snapshot.php: echo under CLI, always
// append to logs/classify_worker.log (project-relative, no hardcoded /var/log).
// ════════════════════════════════════════════════════════════════════════════
function clog(string $msg): void
{
    $line = '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL;
    if (CLI_MODE) echo $line;
    $logDir = __DIR__ . '/../../logs';
    if (!is_dir($logDir)) @mkdir($logDir, 0755, true);
    @file_put_contents("{$logDir}/classify_worker.log", $line, FILE_APPEND);
}

// ════════════════════════════════════════════════════════════════════════════
// processOneWindow — advance a single job by exactly one sliding window.
// ════════════════════════════════════════════════════════════════════════════
function processOneWindow(PDO $pdo, array $job, string $apiKey, string $model, array $validDocTypes): void
{
    $jobId      = (int)$job['job_id'];
    $batchDir   = rtrim($job['batch_dir'], '/') . '/';
    $totalPages = (int)$job['total_pages'];
    $windowSize = (int)$job['window_size'];
    $overlap    = (int)$job['overlap_size'];
    $currentWindow = (int)$job['current_window'];

    $windows = computeWindows($totalPages, $windowSize, $overlap);
    $windowIndex = $currentWindow; // 0-based: next window to process
    if ($windowIndex >= count($windows)) {
        // Defensive: shouldn't happen, but avoid infinite loop / out-of-range read
        clog("[classify_worker] job {$jobId}: current_window ({$currentWindow}) >= total_windows (" . count($windows) . "), marking failed");
        freeSlot($pdo, $jobId, 'failed', null, 'Internal error: window index out of range');
        return;
    }

    [$startPage, $endPage] = $windows[$windowIndex];

    // Fetch traveler (needed for buildClassifyPrompt's traveler-name context)
    $stmt = $pdo->prepare("SELECT sys_id, name, passport_no, passport_info FROM travelers WHERE sys_id = ? LIMIT 1");
    $stmt->execute([$job['traveler_sys_id']]);
    $traveler = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$traveler) {
        freeSlot($pdo, $jobId, 'failed', null, 'Traveler not found (sys_id: ' . $job['traveler_sys_id'] . ')');
        return;
    }

    // Load page images for this window
    $pageB64s = [];
    for ($p = $startPage; $p <= $endPage; $p++) {
        $path = $batchDir . 'page_' . $p . '.png';
        if (!file_exists($path)) {
            clog("[classify_worker] job {$jobId}: missing page file {$path}");
            freeSlot($pdo, $jobId, 'failed', null, "Page {$p} file missing — may have been cleaned up before processing finished");
            return;
        }
        $pageB64s[] = ['b64' => base64_encode(file_get_contents($path)), 'mime' => 'image/png'];
    }

    // Carry-forward: raw doc_data from the previous window (null for window 0)
    $carryForward = null;
    $priorWindowResults = json_decode($job['window_results'] ?? '[]', true) ?: [];
    if ($windowIndex > 0 && !empty($priorWindowResults)) {
        $carryForward = end($priorWindowResults)['doc_data'] ?? null;
    }

    // (2026-12-30 fix) pass the actual PDF page numbers in this window so the
    // prompt can ask for a per-page "pages" breakdown instead of one top-level
    // page_type for the whole window (previously there was no way to tell
    // Gemini this call covers multiple distinct pages at all).
    $windowPageNumbers = range($startPage, $endPage);
    $prompt = buildClassifyPrompt($traveler, $job['passport_status'] ?: 'auto', $carryForward, $windowPageNumbers);
    $result = callGeminiMultiImage($apiKey, $model, $pageB64s, $prompt);

    if (!$result['success']) {
        clog("[classify_worker] job {$jobId} window {$windowIndex} failed: " . $result['error']);
        freeSlot($pdo, $jobId, 'failed', null, 'Gemini call failed on window ' . ($windowIndex + 1) . '/' . count($windows) . ': ' . $result['error']);
        return;
    }

    $data = $result['data'];
    $docData = is_array($data['doc_data'] ?? null) ? $data['doc_data'] : [];

    // (2026-12-30 fix) Gemini now returns a per-page "pages" array for this
    // window (when the prompt asked for one) — collect it so the final
    // merged result can build real per-page page_type/country instead of
    // hardcoding every page as "unknown".
    $windowPages = [];
    if (is_array($data['pages'] ?? null)) {
        foreach ($data['pages'] as $pg) {
            $pn = (int)($pg['page_no'] ?? 0);
            if ($pn > 0) {
                $windowPages[$pn] = [
                    'page_no'   => $pn,
                    'page_type' => $pg['page_type'] ?? 'unknown',
                    'country'   => $pg['country'] ?? null,
                ];
            }
        }
    }

    // Merge this window's doc_data on top of the running merge (not just the
    // single previous window) so a field dropped in one window but present
    // earlier isn't lost.
    $runningMerge = [];
    foreach ($priorWindowResults as $w) {
        $runningMerge = mergeDocData($runningMerge, $w['doc_data'] ?? []);
    }
    $runningMerge = mergeDocData($runningMerge, $docData);

    $priorWindowResults[] = [
        'window_index'            => $windowIndex,
        'start_page'               => $startPage,
        'end_page'                 => $endPage,
        'doc_type'                 => $data['doc_type'] ?? 'other',
        'doc_data'                 => $docData,
        'pages'                    => $windowPages, // (2026-12-30 fix) keyed by page_no
        // (2026-12-30 fix) Gemini's per-window response already includes
        // issue_date/expiry_date/suggested_filename_stem (same schema as the
        // sync path), but the worker was discarding them and always writing
        // '' into $finalResult — the "falls back to traveler-name-based stem
        // in commit-documents.php" comment there was aspirational, no such
        // fallback actually exists in commit-documents.php. Carry these
        // forward per window so the last/best non-empty value can be used.
        'issue_date'               => formatDateForDb($data['issue_date'] ?? ''),
        'expiry_date'              => formatDateForDb($data['expiry_date'] ?? ''),
        'suggested_filename_stem'  => trim((string)($data['suggested_filename_stem'] ?? '')),
    ];

    $isLastWindow = ($windowIndex + 1) >= count($windows);

    if (!$isLastWindow) {
        $upd = $pdo->prepare("
            UPDATE classify_jobs
            SET current_window = current_window + 1,
                processed_pages = ?,
                window_results = ?
            WHERE job_id = ?
        ");
        $upd->execute([$endPage, json_encode($priorWindowResults, JSON_UNESCAPED_UNICODE), $jobId]);
        clog("[classify_worker] job {$jobId}: window {$windowIndex} done ({$startPage}-{$endPage}), " . (count($windows) - $windowIndex - 1) . " window(s) left");
        return;
    }

    // Last window — merge everything + generate ONE final narrative summary.
    $finalDocType = sanitizeDocTypeForWorker($priorWindowResults, $validDocTypes);
    $finalSummary = generateFinalWindowSummary($apiKey, $model, $traveler['name'], $finalDocType, $runningMerge);

    // Per-page entries (commit-documents.php's storeFilesToNas() expects one
    // entry per actual PDF page, indexed 0-based by page_no-1).
    // (2026-12-30 fix) buildClassifyPrompt() now asks Gemini for a real
    // per-page "pages" breakdown on every window call (see $windowPageNumbers
    // above), and each window's answer was collected into
    // $priorWindowResults[*]['pages'] keyed by page_no. Build the real,
    // classified-per-page array from that here, instead of hardcoding every
    // page as "unknown" — "unknown" is now only a fallback for a page Gemini
    // genuinely didn't return a breakdown for (e.g. an older/failed window).
    $collectedPages = [];
    foreach ($priorWindowResults as $w) {
        foreach (($w['pages'] ?? []) as $pn => $pg) {
            $collectedPages[$pn] = $pg;
        }
    }
    $perPagePages = [];
    for ($p = 1; $p <= $totalPages; $p++) {
        $perPagePages[] = $collectedPages[$p] ?? ['page_no' => $p, 'page_type' => 'unknown', 'country' => null];
    }

    // (2026-12-30 fix) pick the last non-empty value across all windows for
    // each of these — a multi-window bank statement, for instance, usually
    // only shows its issue/statement date on one particular page/window, not
    // every window, so "last non-empty wins" (closer to the final/most
    // complete window) is a reasonable choice over "first window only".
    $issueDate    = '';
    $expiryDate   = '';
    $filenameStem = '';
    foreach ($priorWindowResults as $w) {
        if (!empty($w['issue_date']))              $issueDate    = $w['issue_date'];
        if (!empty($w['expiry_date']))              $expiryDate   = $w['expiry_date'];
        if (!empty($w['suggested_filename_stem']))  $filenameStem = $w['suggested_filename_stem'];
    }
    if ($filenameStem === '') {
        // Same fallback shape handleClassify() uses in the sync path
        // (classify-document.php line ~315): traveler-name + doc-type.
        $filenameStem = sanitizeStem($traveler['name'] . '_' . $finalDocType);
    }

    $finalResult = [
        'doc_type'           => $finalDocType,
        'doc_number'         => $runningMerge['doc_number'] ?? ($runningMerge['passport_number'] ?? ''),
        'suggested_filename_stem' => sanitizeStem($filenameStem),
        'issue_date'         => $issueDate,
        'expiry_date'        => $expiryDate,
        'doc_data'           => $runningMerge,
        'summary'            => $finalSummary,
        'confidence'         => 0.7,
        'needs_review'       => false,
        'language'           => 'English',
        'pages'              => $perPagePages,
        'total_pages'        => $totalPages,
        'windows_processed'  => count($priorWindowResults),
        // (2026-12-30 fix) renderCard() (pages/smart-upload.php, shared by both
        // the sync per-page path and this async-completed path) reads
        // `data.original_filename` and `data.page_count` — this $finalResult
        // never had them (only `total_pages`, and `original_filename` was only
        // ever put at job-status.php's top level, never copied in here), so the
        // review card showed "undefined" for the filename and page count.
        'original_filename'  => $job['original_filename'],
        'page_count'         => $totalPages,
    ];

    $upd = $pdo->prepare("
        UPDATE classify_jobs
        SET current_window = current_window + 1,
            processed_pages = ?,
            window_results = ?
        WHERE job_id = ?
    ");
    $upd->execute([$endPage, json_encode($priorWindowResults, JSON_UNESCAPED_UNICODE), $jobId]);

    // Create a classify_tokens row pointing at the ORIGINAL multi-page PDF —
    // this lets the existing commit-documents.php flow (storeFilesToNas(),
    // which already re-rasterizes a whole PDF and uploads every page under
    // one commit) handle the async result exactly like a sync multi-page
    // upload, with no changes needed to the commit endpoint itself.
    $originalPdfPath = rtrim($job['batch_dir'], '/') . '/original.pdf';
    $commitToken = null;
    if (file_exists($originalPdfPath)) {
        $commitToken = bin2hex(random_bytes(24));
        $expiresAt   = date('Y-m-d H:i:s', strtotime('+2 hours'));
        // (2027-01-02 fix) job_id is stored on the token row so
        // commit-documents.php can mark classify_jobs.status='committed'
        // once this token is actually committed — see that file's
        // processItem() and the 2027-01-02 migration that added this column.
        $tokenIns = $pdo->prepare("
            INSERT INTO classify_tokens
                (token, traveler_id, job_id, tmp_path, original_filename, file_size, mime_type,
                 page_count, classify_result, passport_analysis, expires_at)
            VALUES (?, ?, ?, ?, ?, ?, 'application/pdf', ?, ?, NULL, ?)
        ");
        $tokenIns->execute([
            $commitToken, $job['traveler_sys_id'], $jobId, $originalPdfPath, $job['original_filename'],
            filesize($originalPdfPath), $totalPages,
            json_encode($finalResult, JSON_UNESCAPED_UNICODE), $expiresAt,
        ]);
    } else {
        clog("[classify_worker] job {$jobId}: original.pdf missing at {$originalPdfPath}, cannot create commit token");
    }

    $finalResult['token'] = $commitToken; // surfaced to job-status.php / smart-upload.php
    freeSlot($pdo, $jobId, 'completed', json_encode($finalResult, JSON_UNESCAPED_UNICODE), null);
    clog("[classify_worker] job {$jobId}: COMPLETED ({$totalPages} pages, " . count($windows) . " windows)");
}

// ════════════════════════════════════════════════════════════════════════════
// sanitizeDocTypeForWorker — majority-vote doc_type across windows (most
// windows of a multi-page document should agree on doc_type; falls back to
// the first window's type).
// ════════════════════════════════════════════════════════════════════════════
function sanitizeDocTypeForWorker(array $windowResults, array $validDocTypes): string
{
    $counts = [];
    foreach ($windowResults as $w) {
        $t = $w['doc_type'] ?? 'other';
        if (!in_array($t, $validDocTypes, true)) $t = 'other';
        $counts[$t] = ($counts[$t] ?? 0) + 1;
    }
    if (empty($counts)) return 'other';
    arsort($counts);
    return array_key_first($counts);
}

// ════════════════════════════════════════════════════════════════════════════
// generateFinalWindowSummary — ONE Gemini text-only call, after all windows
// are merged, to produce the final narrative (preserves the D/F2 "concrete
// details in prose" fix at the merged-document level too).
// ════════════════════════════════════════════════════════════════════════════
function generateFinalWindowSummary(string $apiKey, string $model, string $travelerName, string $docType, array $mergedDocData): string
{
    $docDataJson = json_encode($mergedDocData, JSON_UNESCAPED_UNICODE);
    $prompt = <<<PROMPT
A multi-page "{$docType}" document for traveler {$travelerName} was processed in overlapping windows and all extracted structured data has been merged into one JSON object below. Write a single 2-5 sentence narrative summary of this document.

Requirements:
- Explicitly include every concrete identifying/contact/financial detail present in the data (document numbers, dates, amounts, names, designations, addresses, etc.) as concrete values — not generic descriptions.
- Do not invent facts not present in the data.
- Neutral third-person prose.

Merged doc_data:
{$docDataJson}

Return ONLY the summary text, no JSON, no quotes, no markdown.
PROMPT;

    $payload = json_encode([
        'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
        'generationConfig' => ['temperature' => 0.2, 'maxOutputTokens' => 1024],
    ], JSON_UNESCAPED_UNICODE);

    $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent");
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'x-goog-api-key: ' . $apiKey],
    ]);
    $raw  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($code === 200) {
        $body = json_decode($raw, true);
        $text = trim($body['candidates'][0]['content']['parts'][0]['text'] ?? '');
        if ($text !== '') return $text;
    }

    clog('[classify_worker] generateFinalWindowSummary failed, falling back to generic summary');
    return "A {$docType} document for {$travelerName}, processed across multiple pages.";
}
