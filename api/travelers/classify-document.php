<?php
/**
 * FILE PATH: api/travelers/classify-document.php
 *
 * (2026-12-27, Feature F4; moved to api/cron/classify-worker-tick.php
 * 2026-12-30) This file is also `require`-d by the cron tick
 * (api/cron/classify-worker-tick.php, dual CLI/HTTP mode, same convention as
 * api/cron/monthly_pl_snapshot.php) to reuse buildClassifyPrompt()/
 * callGeminiMultiImage()/formatDateForDb()/etc without duplicating them. The
 * CLASSIFY_DOCUMENT_HTTP_ENTRY guard below makes sure the HTTP-dispatch block
 * (handleSplit()/handleClassify(), which read $_POST/$_FILES and echo+exit)
 * only runs for an actual HTTP request to THIS file — not when the cron tick
 * includes it for its function definitions (which it can now do under either
 * SAPI, since the tick itself supports a token-protected HTTP mode).
 */

// (2026-12-30) This file is `require`-d both as a real HTTP endpoint AND by
// the cron tick (api/cron/classify-worker-tick.php), which — since it moved
// out of server/ to follow this project's CLI/HTTP-dual-mode cron convention
// (see api/cron/monthly_pl_snapshot.php) — can itself be invoked over HTTP
// (token-protected). So `php_sapi_name() !== 'cli'` is no longer a reliable
// "am I a real HTTP request to THIS file" check: a token-triggered cron tick
// also runs under the 'fpm'/'cgi' SAPI. classify-worker-tick.php instead
// defines CLASSIFY_DOCUMENT_INCLUDED itself BEFORE requiring this file, so
// that's the one flag we trust here, regardless of SAPI.
if (!defined('CLASSIFY_DOCUMENT_INCLUDED')) {
    define('CLASSIFY_DOCUMENT_INCLUDED', true);
    define('CLASSIFY_DOCUMENT_HTTP_ENTRY', true); // real HTTP hit to this file itself
}

require_once '../../server/api_bootstrap.php';
// (2026-12-22, Issue #5 fix) no login check existed on this endpoint before.
// (2026-12-27, Feature F4 / 2026-12-30 fix) skip when the cron tick requires
// this file just to reuse its functions — there is no HTTP session in a cron
// job, whether that tick runs as CLI or as a token-protected HTTP hit.
if (defined('CLASSIFY_DOCUMENT_HTTP_ENTRY')) {
    requireApiLogin();
}
require_once '../../server/db_connection.php';
require_once '../../server/upload_safety.php';
require_once '../../server/classify_job_queue.php';
date_default_timezone_set('Asia/Dhaka');

ini_set('memory_limit', '512M');
set_time_limit(120);

$GEMINI_API_KEY = trim(@file_get_contents('../../gemini-apikey.txt'));
$GEMINI_MODEL   = trim(@file_get_contents('../../gemini-model.txt')) ?: 'gemini-2.5-flash';

const ALLOWED_EXTS = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
const MAX_BYTES    = 100 * 1024 * 1024;
// (2026-12-24, Issue #27 fix) আগে PDF split-এ কোনো page-count cap ছিল না —
// store.php/extract-document.php-এর (min($n,3)) মতো কোনো limit ছাড়াই একটা
// বড়/malicious PDF 120s time-limit আর 512M memory-limit দুটোই exhaust করতে
// পারতো। classify আসলে document বাছাই/organize করার জন্য তাই extract-এর চেয়ে
// বেশি page লাগতে পারে, কিন্তু unlimited না।
const MAX_PDF_PAGES = 50;

// (2026-12-24, Issue #26 fix) আগে cleanupExpiredTokens() প্রতিটা classify
// request-এ (handleSplit() x2 + handleClassify()) চলতো — এতে ২টা DB query
// (SELECT + DELETE) আর একটা filesystem glob/scan প্রতি request-এ যোগ হতো,
// latency বাড়তো এবং concurrent request-এ একই file নিয়ে বৃথা race হতো। প্রকৃত
// cron বসানো ছাড়াই এটা কমাতে একটা lightweight rate-limit: শেষ সফল cleanup-এর
// পর কমপক্ষে ৫ মিনিট (CLEANUP_MIN_INTERVAL) না পেরোলে আবার চালানো হয় না।
// (2026-12-29 fix) এই const আগে ফাইলের অনেক নিচে (cleanupExpiredTokens()
// ফাংশনের ঠিক উপরে) define করা ছিল। top-level const লাইন-বাই-লাইন রানটাইমে
// define হয় (function-এর মতো hoist হয় না), আর handleClassify() এই ফাইলেরই
// উপরের দিকে (৬০-৭২ লাইনে) সরাসরি কল হয় — ফলে execution ঐ const-এর লাইনে
// পৌঁছানোর অনেক আগেই cleanupExpiredTokens() ভেতরে CLEANUP_MIN_INTERVAL ব্যবহার
// করতে গিয়ে "Undefined constant" fatal error দিত। তাই const-টা এখানে,
// অন্য সব const-এর পাশে, উপরের দিকে নিয়ে আসা হলো।
const CLEANUP_MIN_INTERVAL = 300; // seconds

// Dynamic from doc_type_registry — always in sync with UI
function loadValidDocTypes(PDO $pdo): array {
    try {
        $stmt = $pdo->query("SELECT doc_type FROM doc_type_registry WHERE is_active = 1 ORDER BY display_order ASC");
        $types = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if ($types) return $types;
    } catch (Throwable $e) {}
    // Fallback if DB fails
    return ['passport','nid','visa','visa_stamp','air_ticket','hotel_voucher',
            'invitation_letter','bank_statement','bank_solvency','sponsor_letter',
            'employment_letter','office_id','visiting_card','noc',
            'education_certificate','medical_report','vaccination_card',
            'marriage_certificate','birth_certificate','photo','signature','other'];
}

$VALID_DOC_TYPES = loadValidDocTypes($pdo);

// Only dispatch as an HTTP endpoint when actually invoked over HTTP as THIS
// file (i.e. not when classify-worker-tick.php `require`s this file to reuse
// its functions — see the CLASSIFY_DOCUMENT_HTTP_ENTRY note above).
if (defined('CLASSIFY_DOCUMENT_HTTP_ENTRY')) {
    if (!$GEMINI_API_KEY) jsonError('Gemini API key not configured');

    $action = $_POST['action'] ?? $_GET['action'] ?? 'classify';

    if ($action === 'split') {
        handleSplit();
    } else {
        handleClassify();
    }
}

// ════════════════════════════════════════════════════════════════════════════
// handleSplit
// ════════════════════════════════════════════════════════════════════════════
function handleSplit(): never
{
    if (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        jsonError('File upload failed');
    }

    $file    = $_FILES['file'];
    $origName= $file['name'];
    $fileSize= $file['size'];
    $tmpSrc  = $file['tmp_name'];
    $ext     = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

    if (!in_array($ext, ALLOWED_EXTS, true)) jsonError('Unsupported file type');
    if ($fileSize > MAX_BYTES) jsonError('File too large');
    // (2026-12-23, Issue #21 fix) আগে শুধু extension দেখেই accept হতো — এখন
    // magic-byte দিয়ে content verify, mismatch হলে reject।
    $contentCheck = verifyFileContentMatchesExtension($tmpSrc, $ext);
    if (!$contentCheck['ok']) jsonError('File verification failed: ' . ($contentCheck['reason'] ?? 'content/extension mismatch'));

    if ($ext !== 'pdf') {
        $pageToken = stageSingleImage($tmpSrc, $ext, $origName, $fileSize);
        // (2026-12-23, Issue #19 fix) এই early-return path-এও cleanup দরকার
        global $pdo;
        cleanupExpiredTokens($pdo);
        echo json_encode([
            'success'    => true,
            'type'       => 'image',
            'page_tokens'=> [[$pageToken, $origName, 1]],
            'total_pages'=> 1,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (!extension_loaded('imagick')) jsonError('Imagick not available');

    $batchDir = rtrim(sys_get_temp_dir(), '/') . '/travhub_classify/' . bin2hex(random_bytes(8)) . '/';
    mkdir($batchDir, 0775, true);

    $pdfPath = $batchDir . 'original.pdf';
    move_uploaded_file($tmpSrc, $pdfPath);

    $imagick = new Imagick();
    $imagick->setResolution(150, 150);
    $imagick->readImage($pdfPath);
    $totalPages = $imagick->getNumberImages();

    if ($totalPages > MAX_PDF_PAGES) {
        $imagick->clear();
        $imagick->destroy();
        @unlink($pdfPath);
        @rmdir($batchDir);
        jsonError("PDF-এ {$totalPages}টা page আছে, সর্বোচ্চ " . MAX_PDF_PAGES . "টা page সাপোর্ট করা হয়");
    }

    for ($i = 0; $i < $totalPages; $i++) {
        $imagick->setIteratorIndex($i);
        $imagick->setImageFormat('png');
        $w = $imagick->getImageWidth();
        if ($w > 1200) $imagick->resizeImage(1200, 0, Imagick::FILTER_LANCZOS, 1);

        $pagePath = $batchDir . 'page_' . ($i + 1) . '.png';
        file_put_contents($pagePath, $imagick->getImageBlob());
    }
    $imagick->clear();
    $imagick->destroy();

    global $pdo;

    // (2026-12-27, Feature F4) ৪ page-এর বেশি হলে browser-driven sync loop না
    // চালিয়ে async job queue-তে পাঠানো হয় — page-image file গুলো আগের মতোই
    // batchDir-এ staged থাকে (classify_worker.php cron দিয়ে পরে প্রসেস করবে)।
    if ($totalPages > CLASSIFY_ASYNC_THRESHOLD) {
        if (session_status() !== PHP_SESSION_ACTIVE) session_start();
        $travelerSysId = trim($_POST['traveler_sys_id'] ?? '');
        $passportStatus = trim($_POST['passport_status'] ?? 'auto');
        if (!$travelerSysId) {
            jsonError('traveler_sys_id প্রয়োজন (async job তৈরির জন্য)');
        }
        $jobId = createClassifyJob(
            $pdo,
            $travelerSysId,
            $_SESSION['user_id'] ?? null,
            $_SESSION['user_name'] ?? null,
            $origName,
            $passportStatus,
            $batchDir,
            $totalPages
        );

        cleanupExpiredTokens($pdo);

        echo json_encode([
            'success'    => true,
            'type'       => 'pdf_async',
            'job_id'     => $jobId,
            'total_pages'=> $totalPages,
            'message'    => "{$totalPages} page-এর PDF — ব্যাকগ্রাউন্ডে প্রসেস হচ্ছে, Processing Jobs page থেকে progress দেখা যাবে।",
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // ৪ page বা তার কম — এখনকার মতোই sync, browser-driven per-page flow।
    $pageTokens = [];
    for ($i = 0; $i < $totalPages; $i++) {
        $pagePath = $batchDir . 'page_' . ($i + 1) . '.png';
        $pageToken    = bin2hex(random_bytes(16));
        $pageTokens[] = [$pageToken, $pagePath, $i + 1];
    }

    // (2026-12-23, Issue #19 fix) split-only call-এও cleanup চালানো হচ্ছে, কারণ
    // orphan batch-folder শুধু classify হলেই cleanup হতো আগে — split করে কখনো
    // classify না করা user-দের folder আগে কখনো touch হতো না।
    cleanupExpiredTokens($pdo);

    echo json_encode([
        'success'    => true,
        'type'       => 'pdf',
        'page_tokens'=> $pageTokens,
        'total_pages'=> $totalPages,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// ════════════════════════════════════════════════════════════════════════════
// handleClassify
// ════════════════════════════════════════════════════════════════════════════
function handleClassify(): never
{
    global $pdo, $GEMINI_API_KEY, $GEMINI_MODEL;

    $travelerSysId  = trim($_POST['traveler_sys_id'] ?? '');
    $passportStatus = trim($_POST['passport_status']  ?? 'auto');

    if (!$travelerSysId) jsonError('traveler_sys_id is required');

    $stmt = $pdo->prepare("SELECT sys_id, name, passport_no, passport_info FROM travelers WHERE sys_id = ? LIMIT 1");
    $stmt->execute([$travelerSysId]);
    $traveler = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$traveler) jsonError('Traveler not found');

    $stagedPath = trim($_POST['page_path'] ?? '');
    $origName   = trim($_POST['original_filename'] ?? 'document');
    $fileSize   = (int)($_POST['file_size'] ?? 0);
    $pageNo     = (int)($_POST['page_no'] ?? 1);
    $mime       = 'image/png';

    if ($stagedPath && file_exists($stagedPath)) {
        $b64 = base64_encode(file_get_contents($stagedPath));
    } elseif (!empty($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
        $file     = $_FILES['file'];
        $origName = $file['name'];
        $fileSize = $file['size'];
        $ext      = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (!in_array($ext, ALLOWED_EXTS, true)) jsonError('Unsupported file type');
        if ($fileSize > MAX_BYTES) jsonError('File too large');
        // (2026-12-23, Issue #21 fix) content verify, extension-only trust না
        $contentCheck = verifyFileContentMatchesExtension($file['tmp_name'], $ext);
        if (!$contentCheck['ok']) jsonError('File verification failed: ' . ($contentCheck['reason'] ?? 'content/extension mismatch'));

        $mimeMap = ['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp'];
        $mime    = $mimeMap[$ext] ?? 'image/jpeg';
        $b64     = base64_encode(file_get_contents($file['tmp_name']));

        $persistDir = rtrim(sys_get_temp_dir(), '/') . '/travhub_classify/' . bin2hex(random_bytes(8)) . '/';
        if (!is_dir($persistDir)) mkdir($persistDir, 0775, true);
        $persistPath = $persistDir . 'page_' . $pageNo . '.' . $ext;
        if (!copy($file['tmp_name'], $persistPath)) {
            jsonError('Failed to stage uploaded file');
        }
        $stagedPath = $persistPath;
    } else {
        jsonError('No image provided');
    }

    $prompt = buildClassifyPrompt($traveler, $passportStatus, null);
    $result = callGemini($GEMINI_API_KEY, $GEMINI_MODEL, $b64, $mime, $prompt);

    if (!$result['success']) {
        jsonError('Gemini classification failed: ' . $result['error']);
    }

    $data    = $result['data'];
    $docType = sanitizeDocType($data['doc_type'] ?? 'other');

    $token     = bin2hex(random_bytes(24));
    $expiresAt = date('Y-m-d H:i:s', strtotime('+2 hours'));

    $passportAnalysis = null;
    if ($docType === 'passport') {
        $docNumber      = $data['doc_number'] ?? $data['doc_data']['passport_number'] ?? '';
        $expiry         = formatDateForDb($data['expiry_date'] ?? '');
        $prevPassportNo = trim($data['previous_passport_no'] ?? '');
        $passportAnalysis = analyzePassport($pdo, $travelerSysId, $traveler, $docNumber, $expiry, $passportStatus, $data['doc_data'] ?? [], $prevPassportNo);
    }

    $pdo->prepare("
        INSERT INTO classify_tokens
            (token, traveler_id, tmp_path, original_filename, file_size, mime_type,
             page_count, classify_result, passport_analysis, expires_at)
        VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?, ?)
    ")->execute([
        $token, $travelerSysId, $stagedPath, $origName, $fileSize, $mime,
        json_encode([
            'doc_type'               => $docType,
            'doc_number'             => $data['doc_number'] ?? '',
            'previous_passport_no'   => $data['previous_passport_no'] ?? '',
            'suggested_filename_stem'=> sanitizeStem($data['suggested_filename_stem'] ?? $traveler['name'] . '_' . $docType),
            'issue_date'             => formatDateForDb($data['issue_date'] ?? ''),
            'expiry_date'            => formatDateForDb($data['expiry_date'] ?? ''),
            'summary'                => $data['summary'] ?? '',
            'confidence'             => (float)($data['confidence'] ?? 0.7),
            'needs_review'           => ($data['confidence'] ?? 0.7) < 0.6,
            'language'               => $data['language'] ?? 'English',
            'pages'                  => [['page_no' => $pageNo, 'page_type' => $data['page_type'] ?? 'unknown', 'country' => $data['country'] ?? null]],
            'doc_data'               => $data['doc_data'] ?? [],
        ], JSON_UNESCAPED_UNICODE),
        $passportAnalysis ? json_encode($passportAnalysis, JSON_UNESCAPED_UNICODE) : null,
        $expiresAt,
    ]);

    cleanupExpiredTokens($pdo);

    echo json_encode([
        'success'                 => true,
        'token'                   => $token,
        'doc_type'                => $docType,
        'doc_number'              => $data['doc_number'] ?? '',
        'suggested_filename_stem' => sanitizeStem($data['suggested_filename_stem'] ?? ''),
        'issue_date'              => formatDateForDb($data['issue_date'] ?? ''),
        'expiry_date'             => formatDateForDb($data['expiry_date'] ?? ''),
        'summary'                 => $data['summary'] ?? '',
        'confidence'              => (float)($data['confidence'] ?? 0.7),
        'needs_review'            => ($data['confidence'] ?? 0.7) < 0.6,
        'language'                => $data['language'] ?? 'English',
        'original_filename'       => $origName,
        'file_size'               => $fileSize,
        'mime_type'               => $mime,
        'page_count'              => 1,
        'pages'                   => [['page_no' => $pageNo, 'page_type' => $data['page_type'] ?? 'unknown', 'country' => $data['country'] ?? null]],
        'passport_analysis'       => $passportAnalysis,
        'merge_analysis'          => null,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// ════════════════════════════════════════════════════════════════════════════
// stageSingleImage
// ════════════════════════════════════════════════════════════════════════════
function stageSingleImage(string $tmpSrc, string $ext, string $origName, int $fileSize): array
{
    $dir  = rtrim(sys_get_temp_dir(), '/') . '/travhub_classify/' . bin2hex(random_bytes(8)) . '/';
    mkdir($dir, 0775, true);
    $dest = $dir . 'original.' . $ext;
    move_uploaded_file($tmpSrc, $dest);
    return [$dest, $origName, 1];
}

// ════════════════════════════════════════════════════════════════════════════
// callGemini
// ════════════════════════════════════════════════════════════════════════════
function callGemini(string $apiKey, string $model, string $b64, string $mime, string $prompt): array
{
    $payload = json_encode([
        'contents' => [['role' => 'user', 'parts' => [
            ['text' => $prompt],
            ['inline_data' => ['mime_type' => $mime, 'data' => $b64]],
        ]]],
        'generationConfig' => [
            'temperature'      => 0.1,
            'maxOutputTokens'  => 8192,
            'responseMimeType' => 'application/json',
        ],
    ], JSON_UNESCAPED_UNICODE);

    $maxAttempts = 3;
    $lastError   = '';

    for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
        // (2026-12-23, Issue #20 fix) API key আগে URL query param-এ পাঠানো হতো,
        // access/error log-এ leak হওয়ার ঝুঁকি ছিল — এখন header-based auth।
        $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent");
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'x-goog-api-key: ' . $apiKey],
        ]);
        $raw  = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if (!$err && $code === 200) {
            $body         = json_decode($raw, true);
            $text         = $body['candidates'][0]['content']['parts'][0]['text'] ?? '';
            $finishReason = $body['candidates'][0]['finishReason'] ?? '';
            $data         = parseGeminiJson($text);

            if ($data && !empty($data['doc_type'])) {
                return ['success' => true, 'data' => $data];
            }

            $lastError = ($finishReason === 'MAX_TOKENS')
                ? 'Gemini output truncated (MAX_TOKENS)'
                : 'JSON parse failed: ' . substr($text, 0, 120);
            error_log("[classify-document] attempt {$attempt}: {$lastError}");

            if ($attempt === $maxAttempts) {
                return ['success' => false, 'error' => $lastError . ' — ' . $attempt . ' বার চেষ্টার পরও পড়া যায়নি'];
            }
            continue;
        }

        $b = json_decode($raw, true);
        $lastError = $err ?: ($b['error']['message'] ?? "HTTP {$code}");

        $isRetryable = $err || $code >= 500 || $code === 0;
        if (!$isRetryable || $attempt === $maxAttempts) {
            $errMsg = $lastError;
            if (str_contains(strtolower($errMsg), 'timed out') || str_contains(strtolower($errMsg), 'timeout')) {
                $errMsg = 'Gemini API সময়মতো সাড়া দেয়নি (' . $attempt . ' বার চেষ্টা করা হয়েছে) — আবার চেষ্টা করুন';
            }
            return ['success' => false, 'error' => $errMsg];
        }

        error_log("[classify-document] Gemini attempt {$attempt} failed ({$lastError}), retrying...");
    }

    return ['success' => false, 'error' => $lastError ?: 'Unknown Gemini error'];
}

// ════════════════════════════════════════════════════════════════════════════
// callGeminiMultiImage — Feature F4 (2026-12-27): sends a WINDOW of pages
// (<= CLASSIFY_WINDOW_SIZE images) in one Gemini call, used by
// classify_worker.php for async jobs. Mirrors callGemini()'s retry/parsing
// logic but with multiple inline_data parts.
// $pageB64s: ordered list of ['b64' => ..., 'mime' => ...] for this window.
// ════════════════════════════════════════════════════════════════════════════
function callGeminiMultiImage(string $apiKey, string $model, array $pageB64s, string $prompt): array
{
    $parts = [['text' => $prompt]];
    foreach ($pageB64s as $p) {
        $parts[] = ['inline_data' => ['mime_type' => $p['mime'], 'data' => $p['b64']]];
    }

    $payload = json_encode([
        'contents' => [['role' => 'user', 'parts' => $parts]],
        'generationConfig' => [
            'temperature'      => 0.1,
            'maxOutputTokens'  => 8192,
            'responseMimeType' => 'application/json',
        ],
    ], JSON_UNESCAPED_UNICODE);

    $maxAttempts = 3;
    $lastError   = '';

    for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
        $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent");
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT        => 60, // window has multiple images — more generous than single-page callGemini()'s 20s
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'x-goog-api-key: ' . $apiKey],
        ]);
        $raw  = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if (!$err && $code === 200) {
            $body         = json_decode($raw, true);
            $text         = $body['candidates'][0]['content']['parts'][0]['text'] ?? '';
            $finishReason = $body['candidates'][0]['finishReason'] ?? '';
            $data         = parseGeminiJson($text);

            if ($data && !empty($data['doc_type'])) {
                return ['success' => true, 'data' => $data];
            }

            $lastError = ($finishReason === 'MAX_TOKENS')
                ? 'Gemini output truncated (MAX_TOKENS)'
                : 'JSON parse failed: ' . substr($text, 0, 120);
            error_log("[classify_worker] window attempt {$attempt}: {$lastError}");

            if ($attempt === $maxAttempts) {
                return ['success' => false, 'error' => $lastError];
            }
            continue;
        }

        $b = json_decode($raw, true);
        $lastError = $err ?: ($b['error']['message'] ?? "HTTP {$code}");

        $isRetryable = $err || $code >= 500 || $code === 0;
        if (!$isRetryable || $attempt === $maxAttempts) {
            return ['success' => false, 'error' => $lastError];
        }
        error_log("[classify_worker] window Gemini attempt {$attempt} failed ({$lastError}), retrying...");
    }

    return ['success' => false, 'error' => $lastError ?: 'Unknown Gemini error'];
}

// ════════════════════════════════════════════════════════════════════════════
// parseGeminiJson
// ════════════════════════════════════════════════════════════════════════════
function parseGeminiJson(string $text): ?array
{
    $clean = trim(preg_replace('/^```(?:json)?[\r\n\s]*|[\r\n\s]*```$/m', '', $text));
    $clean = preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f]/', '', $clean);
    $first = strpos($clean, '{');
    $last  = strrpos($clean, '}');
    if ($first !== false && $last !== false && $last > $first) {
        $clean = substr($clean, $first, $last - $first + 1);
    }
    $data = json_decode($clean, true);
    if (json_last_error() === JSON_ERROR_NONE) return $data;
    $clean = iconv('UTF-8', 'UTF-8//IGNORE', $clean);
    $data  = json_decode($clean, true);
    return json_last_error() === JSON_ERROR_NONE ? $data : null;
}

// ════════════════════════════════════════════════════════════════════════════
// buildClassifyPrompt — dynamic enum from DB
// $carryForwardDocData: raw doc_data (assoc array) extracted from the
// PREVIOUS sliding window, when this page is part of a multi-window async
// job (Feature F4, 2026-12-27). Passed as JSON, not prose, so structured
// fields (numbers, dates, names) don't get lossy-summarized away across
// window boundaries. Null for the normal single-page sync path.
// ════════════════════════════════════════════════════════════════════════════
function buildClassifyPrompt(array $traveler, string $passportStatusHint, ?array $carryForwardDocData, ?array $windowPageNumbers = null): string
{
    global $VALID_DOC_TYPES;

    $hint = $passportStatusHint === 'current'  ? 'User says this is CURRENT passport.'  :
           ($passportStatusHint === 'previous' ? 'User says this is PREVIOUS passport.' : '');

    $name     = $traveler['name'];
    $typeEnum = implode('|', $VALID_DOC_TYPES);

    $carryForwardBlock = '';
    if ($carryForwardDocData !== null && $carryForwardDocData !== []) {
        $carryJson = json_encode($carryForwardDocData, JSON_UNESCAPED_UNICODE);
        $carryForwardBlock = <<<CARRY

This document spans multiple pages, processed in overlapping windows. Here is the raw structured data (doc_data) already extracted from the PREVIOUS window (earlier pages of the SAME document):
{$carryJson}

The pages below CONTINUE this same document (one page is a repeated overlap page from the previous window, for continuity). Merge/extend the above data with what you see on these pages — do not restart from scratch, and keep values consistent across the page boundary (e.g. a running balance, a continuing narrative). Return the FULL merged doc_data (previous fields + anything new/updated from these pages), not just the new pages' fields.

CARRY;
    }

    // (2026-12-30 fix) Multi-page-per-call (async window) path: ask for a
    // per-page "pages" array instead of one top-level page_type/country, since
    // a window can contain several distinct PDF pages that may differ (e.g. a
    // bio page followed by a visa stamp page). Without this, every page in a
    // window was indistinguishable to the worker and got hardcoded "unknown".
    $pagesSchemaBlock = '';
    if ($windowPageNumbers !== null && count($windowPageNumbers) > 0) {
        $pageList = implode(', ', $windowPageNumbers);
        $pageCountInWindow = count($windowPageNumbers);
        $pagesSchemaBlock = <<<PAGES

This call includes {$pageCountInWindow} separate PDF page(s), attached in this exact order,
corresponding to actual PDF page numbers: {$pageList}. For EACH attached page, in the SAME order, classify that
single page individually (a window can span a page-type change, e.g. a passport bio page followed by a visa
stamp page — do not assume every page in this call is the same type).
PAGES;
        $pageOutputKey = <<<SCHEMA
  "pages": [
    {"page_no": <the actual PDF page number from the list above, in order>, "page_type": "<bio_page|visa_page|visa_stamp|entry_stamp|exit_stamp|nid_front|nid_back|other>", "country": "<country name or null>"}
    /* one object per attached page above, same order */
  ],
SCHEMA;
    } else {
        $pageOutputKey = <<<SCHEMA
  "page_type": "<bio_page|visa_page|visa_stamp|entry_stamp|exit_stamp|nid_front|nid_back|other>",
  "country": "<country name or null>",
SCHEMA;
    }

    return <<<PROMPT
Analyze this document for traveler: {$name}. {$hint}{$carryForwardBlock}{$pagesSchemaBlock}

Document type guidance:
- "passport" — travel passport (bio page, photo page)
- "nid" — national identity card
- "employment_letter" — formal employment letter or appointment letter ONLY
- "office_id" — company or employee ID card (front or back)
- "visiting_card" — business card showing name, title, company
- "noc" — No Objection Certificate letter from employer or institution
- "bank_statement" — bank account transaction statement
- "bank_solvency" — bank solvency/solvency certificate confirming account balance
- "education_certificate" — degree, diploma, transcript, school/university certificate
- "photo" — standalone photograph

For office_id and visiting_card, doc_data MUST include "designation" and "employer_name" when visible.

For "passport" (and "visa"/"visa_stamp" pages where a bio-data block is visible), doc_data MUST use EXACTLY
these key names when the corresponding field is visible (do not invent alternate names like "given_name",
"first_name" or "family_name" — use these exact keys): "given_names" (the holder's given/first name(s), NOT
the surname), "surname" (family name), "passport_number", "date_of_birth" (DD-MM-YYYY), "date_of_issue"
(DD-MM-YYYY), "date_of_expiry" (DD-MM-YYYY), "place_of_birth", "issuing_authority", "nationality", "sex"
("M" or "F"), "permanent_address" (the holder's home/permanent address). Other fields visible but not in
this list (e.g. "spouse_name", "father_name", "mother_name") still go in doc_data under whatever descriptive
key name fits.

Bangladeshi passport scans often include the booklet's 3rd page (scanned together with the bio-data page),
which lists an emergency contact. When that page/section is visible, ALSO extract these exact keys when
present: "emergency_contact_name" (name of the person to contact in an emergency),
"emergency_contact_relationship" (their relationship to the passport holder, e.g. "Father", "Spouse"),
"emergency_contact_telephone" (their phone number). Do not confuse this with the passport holder's own
spouse/father/mother names already captured above — only use these keys for the page's distinct
"Emergency Contact" section.

"summary" requirements — this is NOT a generic document-type description. It MUST explicitly spell out every concrete, identifying or contact detail that is visible on the document and already present in doc_data — e.g. phone number(s), email, designation/job title, employer/company name, document number, address — written directly into the prose (not just "this is a visiting card for X, an employee of Y"). If a field is visible on the document, it must appear as a concrete value in the summary sentence, not be alluded to abstractly. Only omit a detail if it is genuinely not visible/extractable.

Return ONLY a JSON object:
{
  "doc_type": "<{$typeEnum}>",
  "doc_number": "<document number or null>",
  "previous_passport_no": "<if passport shows Previous Passport No. field, extract it, else null>",
  "suggested_filename_stem": "<short_snake_case_name>",
  "issue_date": "<DD-MM-YYYY or null>",
  "expiry_date": "<DD-MM-YYYY or null>",
  "language": "<English|Bengali|Arabic|etc>",
  "confidence": <0.0 to 1.0>,
  "needs_review": <true|false>,
  "summary": "<2-4 sentence narrative that explicitly includes every concrete identifying/contact detail visible on the document — phone, email, designation, employer, document number, address, etc. — not just the document type>",
{$pageOutputKey}
  "doc_data": { "<all structured fields>" }
}
Dates in DD-MM-YYYY. Return ONLY JSON.
PROMPT;
}

// ════════════════════════════════════════════════════════════════════════════
// analyzePassport
// ════════════════════════════════════════════════════════════════════════════
function analyzePassport(PDO $pdo, string $travelerSysId, array $traveler, string $newPassportNo, string $newExpiry, string $userHint, array $docData, string $prevPassportNo = ''): array
{
    $existingNo     = $traveler['passport_no'] ?? '';
    $existingInfo   = json_decode($traveler['passport_info'] ?? '[]', true) ?: [];
    $existingExpiry = '';

    if (!empty($existingInfo[0]['bio_info']['expiry_date'])) {
        $existingExpiry = formatDateForDb($existingInfo[0]['bio_info']['expiry_date']);
    }

    $confirmedRenewal = $prevPassportNo && $existingNo && ($prevPassportNo === $existingNo);

    if (!$existingNo)                        $scenario = 'first_time';
    elseif ($existingNo === $newPassportNo)  $scenario = 'matches_existing_current';
    elseif ($confirmedRenewal)               $scenario = 'renewal_demote_old';
    elseif ($userHint === 'previous')        $scenario = 'historical_upload';
    else {
        $scenario = 'renewal_demote_old';
        if ($userHint === 'auto' && $newExpiry) {
            $newTs   = strtotime(str_replace(['.','/'], '-', $newExpiry));
            $todayTs = strtotime(date('Y-m-d'));
            if ($newTs && $todayTs && $newTs < $todayTs) {
                $scenario = 'historical_upload';
            } elseif ($newTs && $existingExpiry) {
                $oldTs = strtotime(str_replace(['.','/'], '-', $existingExpiry));
                if ($oldTs && $newTs < $oldTs) $scenario = 'historical_upload';
            }
        }
    }

    $resolvedStatus = in_array($scenario, ['first_time', 'matches_existing_current', 'renewal_demote_old']) ? 'current' : 'previous';

    return [
        'scenario'             => $scenario,
        'resolved_status'      => $resolvedStatus,
        'new_passport_no'      => $newPassportNo,
        'existing_passport_no' => $existingNo,
        'previous_passport_no' => $prevPassportNo,
        'confirmed_renewal'    => $confirmedRenewal,
        'bio_diff'             => [],
    ];
}

// ════════════════════════════════════════════════════════════════════════════
// HELPERS
// ════════════════════════════════════════════════════════════════════════════
function sanitizeDocType(string $t): string
{
    global $VALID_DOC_TYPES;
    return in_array($t, $VALID_DOC_TYPES, true) ? $t : 'other';
}

// (2026-12-24, Issue #28 fix) আগে অচেনা format পেলে নিঃশব্দে '' return করতো —
// caller-এর কাছে এটা "তারিখ ছিল না" আর "তারিখ ছিল কিন্তু format বোঝা যায়নি"
// দুটোকেই একই রকম দেখাতো, যেটা passport renewal/historical-upload detection-কে
// নিঃশব্দে ভুল পথে নিয়ে যেতে পারতো। এখন parse-ব্যর্থ হলে caller জানতে পারে।
function formatDateForDb(string $raw, ?array &$parseFailed = null): string
{
    $parseFailed = false;
    $raw = trim($raw);
    if (!$raw) return '';
    if (preg_match('/^(\d{2})-(\d{2})-(\d{4})$/', $raw, $m)) return "{$m[3]}-{$m[2]}-{$m[1]}";
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) return $raw;
    // অচেনা format — '' return করার আগে log করে দেওয়া হচ্ছে, যাতে silent না থাকে
    error_log("classify-document.php: formatDateForDb() unrecognized date format: '{$raw}'");
    $parseFailed = true;
    return '';
}

function sanitizeStem(string $name): string
{
    return substr(trim(preg_replace('/[^a-zA-Z0-9]+/', '_', strtolower($name)), '_'), 0, 80);
}

// (CLEANUP_MIN_INTERVAL const আগে এখানে ছিল — উপরের দিকে, অন্য const-এর
// পাশে সরানো হয়েছে, কারণ handleClassify() এই ফাইলেরই উপরের দিকে কল হয়।)
function cleanupExpiredTokens(PDO $pdo): void
{
    $markerFile = rtrim(sys_get_temp_dir(), '/') . '/travhub_classify_cleanup.marker';
    $lastRun = @filemtime($markerFile) ?: 0;
    if ((time() - $lastRun) < CLEANUP_MIN_INTERVAL) {
        return; // সম্প্রতি cleanup হয়েছে, এখন skip
    }
    // marker আগে touch করা হচ্ছে যাতে একই মুহূর্তে আসা concurrent request দুটোই
    // cleanup না চালায় (perfect lock না, কিন্তু race window অনেক ছোট করে দেয়)।
    @touch($markerFile);

    try {
        $stmt = $pdo->query("SELECT tmp_path FROM classify_tokens WHERE expires_at < NOW()");
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $path) {
            foreach (explode('|', $path) as $p) {
                if ($p && file_exists($p)) @unlink($p);
            }
        }
        $pdo->exec("DELETE FROM classify_tokens WHERE expires_at < NOW()");
    } catch (Throwable $e) {}

    // (2026-12-23, Issue #19 fix) handleSplit()/stageSingleImage() এ staged হওয়া
    // file গুলো classify_tokens row-এ তখনই track হয় যখন ওই page আসলে classify
    // (handleClassify()) হয়। user যদি একটা PDF split করে কিছু/সব page classify
    // না করেই ছেড়ে দেয় (ব্রাউজ করে বাদ দেয়), সেই batch-folder কোনো DB row-এ
    // কখনো রেকর্ডই হয় না — উপরের query সেগুলোকে ছুঁতে পারে না। এখন এখানে
    // travhub_classify/ এর নিচে ২ ঘণ্টার বেশি পুরনো যেকোনো batch-folder (mtime
    // ভিত্তিক) সরাসরি scan করে delete করা হচ্ছে, DB row-নির্ভর না হয়ে।
    $batchRoot = rtrim(sys_get_temp_dir(), '/') . '/travhub_classify';
    $dirs = @glob($batchRoot . '/*', GLOB_ONLYDIR);
    if (!$dirs) return;
    $now = time();
    $maxAgeSeconds = 7200;

    // (2026-12-27, Feature F4) একটা batch-dir এখনো কোনো pending/processing
    // classify_jobs row-এর batch_dir হতে পারে — large PDF, বেশি N-slot queue
    // backlog, বা slow Gemini call-এ ২ ঘণ্টার বেশি সময়ও লাগতে পারে। সেই
    // dir-গুলোকে mtime-ভিত্তিক age cleanup থেকে বাদ দেওয়া হচ্ছে, নাহলে
    // classify_worker.php চলতে চলতে নিজের page-image file হারিয়ে ফেলতে পারতো।
    $activeDirs = [];
    try {
        $stmt = $pdo->query("SELECT batch_dir FROM classify_jobs WHERE status IN ('pending','processing')");
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $d) {
            $activeDirs[rtrim($d, '/')] = true;
        }
    } catch (Throwable $e) {
        // classify_jobs টেবিল না থাকলে (migration এখনো run হয়নি) চুপচাপ এগিয়ে যাও —
        // পুরনো আচরণ (সব old dir cleanup) বজায় থাকবে।
    }

    foreach ($dirs as $dir) {
        if (isset($activeDirs[rtrim($dir, '/')])) continue; // এখনো active job ব্যবহার করছে, skip

        // dir এর নিজের mtime না, ভিতরের সবচেয়ে নতুন file-এর mtime দেখা ভালো —
        // কিন্তু simplicity এর জন্য dir mtime-ই যথেষ্ট, কারণ এই dir এ write হওয়ার
        // পর আর কিছু touch হয় না (write-once staging folder)।
        if (($now - @filemtime($dir)) > $maxAgeSeconds) {
            foreach (glob($dir . '/*') ?: [] as $f) {
                if (is_file($f)) @unlink($f);
            }
            @rmdir($dir);
        }
    }
}

function jsonError(string $msg): never
{
    echo json_encode(['success' => false, 'message' => $msg, 'duplicate' => false, 'layer' => null]);
    exit;
}