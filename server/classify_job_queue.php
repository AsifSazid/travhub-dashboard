<?php
/**
 * FILE PATH: server/classify_job_queue.php
 *
 * Feature F4 (2026-12-27) — shared helpers for the async PDF-classification
 * job queue. Used by:
 *   - api/travelers/classify-document.php  (job creation, when PDF > 4 pages)
 *   - server/classify_worker.php           (CLI cron worker — slot assignment
 *                                            + sliding-window Gemini calls)
 *   - api/travelers/job-status.php         (polling endpoint)
 *   - api/travelers/jobs-list.php          (dashboard listing)
 *
 * Design recap (see claude/traveler-creation-issues.md F4 for full discussion):
 *   - Sync/async threshold: PDFs with > CLASSIFY_ASYNC_THRESHOLD (4) pages go
 *     into this job queue instead of the old browser-driven per-page loop.
 *   - N-slot FIFO queue: at most N jobs are 'processing' at once (N is
 *     dynamic, from app_settings.classify_jobs.max_concurrent_slots). The
 *     oldest 'pending' job always gets the next freed slot — pure FIFO,
 *     no priority, no employee/traveler favoritism.
 *   - Sliding-window Gemini calls: each job's PDF is processed in windows of
 *     WINDOW_SIZE (4) pages with OVERLAP_SIZE (1) page overlap between
 *     consecutive windows, carrying the PREVIOUS window's raw extracted
 *     doc_data (JSON, not prose) forward as extra prompt context, so
 *     multi-page sequential documents (bank statements, CVs) keep context
 *     across page boundaries without combining too many pages into one
 *     Gemini call (which was the real cause of timeouts/accuracy problems in
 *     document_store_v2.php's old flat min($n,3) combine).
 *   - One window is processed per cron tick (classify_worker.php run) — a
 *     job's current_window/processed_pages advance by one window per tick.
 */

require_once __DIR__ . '/db_connection.php';

const CLASSIFY_ASYNC_THRESHOLD = 4;  // pages; > this goes to the job queue (both the sync/async split AND the Gemini combine-window size use this same number, confirmed 2026-12-27)
const CLASSIFY_WINDOW_SIZE      = 4;  // pages per Gemini call
const CLASSIFY_WINDOW_OVERLAP   = 1;  // pages repeated between consecutive windows

// ════════════════════════════════════════════════════════════════════════════
// getMaxConcurrentSlots() — dynamic N, super-admin configurable via app_settings
// ════════════════════════════════════════════════════════════════════════════
function getMaxConcurrentSlots(PDO $pdo): int
{
    try {
        $stmt = $pdo->prepare("SELECT setting_value FROM app_settings WHERE setting_key = 'classify_jobs.max_concurrent_slots' LIMIT 1");
        $stmt->execute();
        $val = $stmt->fetchColumn();
        if ($val !== false && (int)$val > 0) return (int)$val;
    } catch (Throwable $e) {
        error_log('[classify_job_queue] getMaxConcurrentSlots failed: ' . $e->getMessage());
    }
    return 5; // fallback default, matches migration default
}

function setMaxConcurrentSlots(PDO $pdo, int $n, string $updatedBy): bool
{
    if ($n < 1 || $n > 100) return false; // sanity guard
    try {
        $stmt = $pdo->prepare("
            INSERT INTO app_settings (setting_key, setting_value, updated_by)
            VALUES ('classify_jobs.max_concurrent_slots', ?, ?)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)
        ");
        return $stmt->execute([(string)$n, $updatedBy]);
    } catch (Throwable $e) {
        error_log('[classify_job_queue] setMaxConcurrentSlots failed: ' . $e->getMessage());
        return false;
    }
}

// ════════════════════════════════════════════════════════════════════════════
// computeWindows() — given total page count, return [[startPage,endPage], ...]
// (1-indexed, inclusive), with CLASSIFY_WINDOW_OVERLAP pages shared between
// consecutive windows.
// ════════════════════════════════════════════════════════════════════════════
function computeWindows(int $totalPages, int $windowSize = CLASSIFY_WINDOW_SIZE, int $overlap = CLASSIFY_WINDOW_OVERLAP): array
{
    if ($totalPages <= 0) return [];
    $step = max(1, $windowSize - $overlap);
    $windows = [];
    $start = 1;
    while ($start <= $totalPages) {
        $end = min($totalPages, $start + $windowSize - 1);
        $windows[] = [$start, $end];
        if ($end >= $totalPages) break;
        $start += $step;
    }
    return $windows;
}

// ════════════════════════════════════════════════════════════════════════════
// createClassifyJob() — called from classify-document.php's handleSplit()
// when total_pages > CLASSIFY_ASYNC_THRESHOLD. Pages are already rasterized
// to batchDir/page_N.png by the caller (same staging as the sync path).
// ════════════════════════════════════════════════════════════════════════════
function createClassifyJob(
    PDO $pdo,
    string $travelerSysId,
    ?string $employeeId,
    ?string $employeeName,
    string $originalFilename,
    string $passportStatus,
    string $batchDir,
    int $totalPages
): int {
    $windows = computeWindows($totalPages);
    $stmt = $pdo->prepare("
        INSERT INTO classify_jobs
            (traveler_sys_id, employee_id, employee_name, original_filename,
             passport_status, batch_dir, total_pages, window_size, overlap_size,
             total_windows, status)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')
    ");
    $stmt->execute([
        $travelerSysId, $employeeId, $employeeName, $originalFilename,
        $passportStatus, rtrim($batchDir, '/'), $totalPages,
        CLASSIFY_WINDOW_SIZE, CLASSIFY_WINDOW_OVERLAP, count($windows),
    ]);
    return (int)$pdo->lastInsertId();
}

// ════════════════════════════════════════════════════════════════════════════
// assignFreeSlots() — the heart of the N-slot FIFO queue.
// Called once per classify_worker.php tick, BEFORE any window processing.
//
// Row-locking (FOR UPDATE), same pattern as sys_id_generator_v2.php's
// sys_id_locks table — prevents two concurrent worker runs from both seeing
// a free slot and assigning two different jobs to it (data-corruption risk
// the user explicitly flagged as non-negotiable, 2026-12-27).
// ════════════════════════════════════════════════════════════════════════════
function assignFreeSlots(PDO $pdo): void
{
    $pdo->beginTransaction();
    try {
        // Lock all processing/pending rows for this tick's decision-making.
        $stmt = $pdo->prepare("
            SELECT job_id, slot_number FROM classify_jobs
            WHERE status IN ('processing','pending')
            ORDER BY created_at ASC
            FOR UPDATE
        ");
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $maxSlots = getMaxConcurrentSlots($pdo);

        $usedSlots = [];
        foreach ($rows as $r) {
            if ($r['slot_number'] !== null) $usedSlots[(int)$r['slot_number']] = true;
        }

        $pending = array_values(array_filter($rows, fn($r) => $r['slot_number'] === null));

        foreach ($pending as $job) {
            if (count($usedSlots) >= $maxSlots) break; // no free slot this tick — graceful drain / full queue
            // find the lowest free slot number 1..maxSlots
            $freeSlot = null;
            for ($s = 1; $s <= $maxSlots; $s++) {
                if (!isset($usedSlots[$s])) { $freeSlot = $s; break; }
            }
            if ($freeSlot === null) break; // shouldn't happen given the count() check above, but be safe

            $upd = $pdo->prepare("UPDATE classify_jobs SET status = 'processing', slot_number = ? WHERE job_id = ?");
            $upd->execute([$freeSlot, $job['job_id']]);
            $usedSlots[$freeSlot] = true;
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('[classify_job_queue] assignFreeSlots failed: ' . $e->getMessage());
    }
}

// ════════════════════════════════════════════════════════════════════════════
// getActiveProcessingJobs() — jobs currently holding a slot, to advance one
// window each this tick.
// ════════════════════════════════════════════════════════════════════════════
function getActiveProcessingJobs(PDO $pdo): array
{
    $stmt = $pdo->prepare("SELECT * FROM classify_jobs WHERE status = 'processing' ORDER BY slot_number ASC");
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// ════════════════════════════════════════════════════════════════════════════
// freeSlot() — called when a job completes or fails, so assignFreeSlots()
// can hand that slot to the next pending job on the NEXT tick. (Graceful
// drain for dynamic-N reduction: if N was lowered, assignFreeSlots() simply
// won't refill slots above the new N — no forced pause of in-flight jobs.)
// ════════════════════════════════════════════════════════════════════════════
function freeSlot(PDO $pdo, int $jobId, string $finalStatus, ?string $resultJson = null, ?string $errorMessage = null): void
{
    $stmt = $pdo->prepare("
        UPDATE classify_jobs
        SET status = ?, slot_number = NULL, result = ?, error_message = ?
        WHERE job_id = ?
    ");
    $stmt->execute([$finalStatus, $resultJson, $errorMessage, $jobId]);
}

// ════════════════════════════════════════════════════════════════════════════
// mergeDocData() — shallow merge of structured doc_data across windows.
// Later windows win on conflicting scalar keys (most up-to-date read of a
// repeated field); array values are concatenated and de-duplicated.
// ════════════════════════════════════════════════════════════════════════════
function mergeDocData(array $base, array $incoming): array
{
    foreach ($incoming as $key => $value) {
        if (!array_key_exists($key, $base)) {
            $base[$key] = $value;
            continue;
        }
        if (is_array($value) && is_array($base[$key])) {
            // list-like merge with de-dup for simple scalar lists; associative arrays get key-wise overwrite
            $isList = array_is_list($value) && array_is_list($base[$key]);
            $base[$key] = $isList
                ? array_values(array_unique(array_merge($base[$key], $value), SORT_REGULAR))
                : array_merge($base[$key], $value);
            continue;
        }
        // scalar: prefer the newer (incoming) value if non-empty, else keep existing
        if ($value !== null && $value !== '') {
            $base[$key] = $value;
        }
    }
    return $base;
}
