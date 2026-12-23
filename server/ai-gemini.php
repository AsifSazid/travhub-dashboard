<?php
/**
 * server/ai-gemini.php — Gemini API wrapper
 * Uses Google Gemini 2.0 Flash via generateContent endpoint
 *
 * Functions:
 *   geminiCall(system, user, maxTokens, temperature) → ['success', 'text']
 *   geminiJSON(system, user, maxTokens)              → ['success', 'data']
 */

function _geminiApiKey(): string {
    static $key = null;
    if ($key !== null) return $key;
    foreach ([
        // '/../gemini-apikey.txt',
        // '/../../gemini-apikey.txt',
        __DIR__ . '/../gemini-apikey.txt',
        __DIR__ . '/../../gemini-apikey.txt',
    ] as $p) {
        if (file_exists($p)) { $key = trim(file_get_contents($p)); return $key; }
    }
    return '';
}

/**
 * _geminiModel — কোন Gemini model ব্যবহার হবে তা একটা কেন্দ্রীয় জায়গা থেকে
 * নির্ধারণ করে (gemini-model.txt), যাতে প্রতিটা caller আলাদাভাবে model
 * hardcode না করে। ফাইল না থাকলে/খালি থাকলে একটা নিরাপদ default-এ fallback করে।
 * (2026-12-23, Issue #40 — document_store_v2.php-এর Gemini কল centralize করার অংশ)
 */
function _geminiModel(): string {
    static $model = null;
    if ($model !== null) return $model;
    foreach ([
        __DIR__ . '/../gemini-model.txt',
        __DIR__ . '/../../gemini-model.txt',
    ] as $p) {
        if (file_exists($p)) {
            $m = trim(file_get_contents($p));
            if ($m !== '') { $model = $m; return $model; }
        }
    }
    $model = 'gemini-2.5-flash-lite';
    return $model;
}

/**
 * geminiCallWithFile — image বা PDF file পাঠিয়ে Gemini থেকে data extract করো
 * @param string $filePath  local file path (temp)
 * @param string $mimeType  image/jpeg, image/png, application/pdf etc
 * @param string $prompt    extraction prompt
 * @return array|null       parsed JSON array/object or null on failure
 */
function geminiCallWithFile(string $filePath, string $mimeType, string $prompt, int $maxTokens = 8192): ?array {
    $apiKey = _geminiApiKey();
    if (!$apiKey || !file_exists($filePath)) return null;

    $model = 'gemini-2.5-flash';
    $url   = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";

    $fileData = base64_encode(file_get_contents($filePath));
    $payload  = json_encode([
        'contents' => [[
            'role'  => 'user',
            'parts' => [
                ['inline_data' => ['mime_type' => $mimeType, 'data' => $fileData]],
                ['text' => $prompt],
            ]
        ]],
        'generationConfig' => [
            'maxOutputTokens'  => $maxTokens,               // Dynamically uses passed $maxTokens (8192)
            'temperature'      => 0.1,
            'responseMimeType' => 'application/json',        // Guarantees pure JSON without markdown backticks
            'thinkingConfig'   => [
                'thinkingBudget' => 1024                     // Minimal headroom for structural parsing
            ]
        ],
    ], JSON_UNESCAPED_UNICODE);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 90,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
    ]);
    $raw  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($code !== 200 || !$raw) {
        error_log('[geminiCallWithFile] HTTP ' . $code . ($raw ? ' body: ' . substr($raw, 0, 500) : ' (no response)'));
        return null;
    }

    $body = json_decode($raw, true);
    $text = $body['candidates'][0]['content']['parts'][0]['text'] ?? '';
    // finishReason "MAX_TOKENS" means the response was cut off mid-generation
    // (e.g. a long schema with many fields — segments/passengers/baggage/
    // fares — running out of maxOutputTokens before finishing). That
    // produces exactly the symptom of "some fields extracted, others
    // blank/empty array": whichever part the model wrote LAST (not
    // necessarily the schema's last key — Gemini doesn't always emit keys
    // in schema order) gets cut short and fails to decode as valid JSON,
    // while earlier parts the model already finished stay intact if the
    // cut happens to land after them. Log it so this is diagnosable
    // instead of silently returning null/partial data with no trace.
    $finishReason = $body['candidates'][0]['finishReason'] ?? null;
    if ($finishReason === 'MAX_TOKENS') {
        error_log('[geminiCallWithFile] TRUNCATED — finishReason=MAX_TOKENS, maxOutputTokens=' . $maxTokens . ', text length=' . strlen($text));
    }
    if (!$text) {
        error_log('[geminiCallWithFile] empty text. finishReason=' . ($finishReason ?? 'null') . ' raw body keys: ' . implode(',', array_keys($body ?? [])));
        return null;
    }

    // Decode pure JSON directly (no regex needed when responseMimeType is application/json)
    $decoded = json_decode(trim($text), true);
    if (!is_array($decoded)) {
        error_log('[geminiCallWithFile] json_decode failed (finishReason=' . ($finishReason ?? 'null') . '). text tail: ' . substr($text, -300));
        return null;
    }
    return $decoded;
}

function geminiCall(string $system, string $user, int $maxTokens = 1000, float $temperature = 0.5): array {
    $apiKey = _geminiApiKey();
    if (!$apiKey) return ['success' => false, 'error' => 'Gemini API key not configured'];

    $model = 'gemini-2.5-flash';
    // $model = 'gemini-3.1-flash-lite';
    // $model = 'gemini-3.5-flash';
    $url   = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";

    $payload = json_encode([
        'system_instruction' => [
            'parts' => [['text' => $system]]
        ],
        'contents' => [
            ['role' => 'user', 'parts' => [['text' => $user]]]
        ],
        'generationConfig' => [
            'maxOutputTokens' => $maxTokens,
            'temperature'     => $temperature,
        ],
    ], JSON_UNESCAPED_UNICODE);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 60,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
    ]);

    $raw  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($err)      return ['success' => false, 'error' => 'cURL: ' . $err];
    if ($code !== 200) {
        $b = json_decode($raw, true);
        return ['success' => false, 'error' => $b['error']['message'] ?? "HTTP {$code}", 'raw' => $raw];
    }

    $body = json_decode($raw, true);
    $text = $body['candidates'][0]['content']['parts'][0]['text'] ?? '';

    if (trim($text) === '') {
        $reason = $body['candidates'][0]['finishReason'] ?? 'unknown';
        return ['success' => false, 'error' => "Empty response (finishReason: {$reason})"];
    }

    return ['success' => true, 'text' => trim($text)];
}

function geminiJSON(string $system, string $user, int $maxTokens = 1200): array {
    $apiKey = _geminiApiKey();
    if (!$apiKey) return ['success' => false, 'error' => 'Gemini API key not configured'];

    $model = 'gemini-2.5-flash';
    $url   = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";

    $payload = json_encode([
        'system_instruction' => [
            'parts' => [['text' => $system]]
        ],
        'contents' => [
            ['role' => 'user', 'parts' => [['text' => $user]]]
        ],
        'generationConfig' => [
            'maxOutputTokens'  => $maxTokens,
            'temperature'      => 0.2,
            'responseMimeType' => 'application/json',  // force clean JSON — no markdown, no truncation
        ],
    ], JSON_UNESCAPED_UNICODE);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 90,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
    ]);

    $raw  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($err) return ['success' => false, 'error' => 'cURL: ' . $err];
    if ($code !== 200) {
        $b = json_decode($raw, true);
        return ['success' => false, 'error' => $b['error']['message'] ?? "HTTP {$code}", 'raw' => $raw];
    }

    $body = json_decode($raw, true);
    $text = $body['candidates'][0]['content']['parts'][0]['text'] ?? '';

    if (trim($text) === '') {
        $reason = $body['candidates'][0]['finishReason'] ?? 'unknown';
        return ['success' => false, 'error' => "Empty response (finishReason: {$reason})"];
    }

    $data = json_decode(trim($text), true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        return [
            'success' => false,
            'error'   => 'JSON parse error: ' . json_last_error_msg(),
            'raw'     => $text,
        ];
    }

    return ['success' => true, 'data' => $data];
}

/**
 * geminiTextCallTracked — plain-text prompt পাঠিয়ে JSON response নেয়, সাথে
 * token-count + timing + model-name ট্র্যাক করে ('summary_info')। document_store_v2.php-এর
 * batch-summary-combine এবং traveler-summary-merge ধাপের জন্য (2026-12-23, Issue #40)।
 * model centrally _geminiModel() থেকে আসে — কোনো caller আলাদা করে hardcode করে না।
 * Returns: ['success','json'=>array|null,'raw'=>string,'summary_info'=>{taken_token,time,model}]
 */
function geminiTextCallTracked(string $prompt, int $maxTokens = 2048, float $temperature = 0.2): array {
    $apiKey = _geminiApiKey();
    if (!$apiKey) {
        return ['success' => false, 'error' => 'Gemini API key not configured'];
    }
    $model = _geminiModel();
    $url   = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";

    $payload = json_encode([
        'contents' => [['parts' => [['text' => $prompt]]]],
        'generationConfig' => [
            'responseMimeType' => 'application/json',
            'temperature'      => $temperature,
            'maxOutputTokens'  => $maxTokens,
        ],
    ], JSON_UNESCAPED_UNICODE);

    $start = microtime(true);
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 90,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
    ]);
    $raw  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);
    $elapsed = round(microtime(true) - $start, 2);

    if ($err)      return ['success' => false, 'error' => 'cURL: ' . $err];
    if ($code !== 200) {
        $b = json_decode($raw, true);
        return ['success' => false, 'error' => $b['error']['message'] ?? "HTTP {$code}", 'raw' => $raw];
    }

    $body = json_decode($raw, true);
    $text = $body['candidates'][0]['content']['parts'][0]['text'] ?? '';
    $takenToken = (int)($body['usageMetadata']['totalTokenCount'] ?? 0);

    if (trim($text) === '') {
        $reason = $body['candidates'][0]['finishReason'] ?? 'unknown';
        return ['success' => false, 'error' => "Empty response (finishReason: {$reason})"];
    }

    $clean  = trim(preg_replace('/^```json\s*|\s*```$/m', '', $text));
    $parsed = json_decode($clean, true);
    if (json_last_error() !== JSON_ERROR_NONE) $parsed = null;

    return [
        'success'      => true,
        'json'         => $parsed,
        'raw'          => trim($text),
        'summary_info' => ['taken_token' => $takenToken, 'time' => $elapsed, 'model' => $model],
    ];
}

/**
 * geminiVisionCallTracked — একাধিক "parts" (text + inline_data image/PDF-page)
 * পাঠিয়ে vision-classification JSON নেয়, সাথে token-count + timing + model-name
 * ট্র্যাক করে। document_store_v2.php-এর per-file extraction ধাপের জন্য
 * (2026-12-23, Issue #40)। $parts ক্যালারই বানায় (buildGeminiPartsForFile), কারণ
 * prompt + part সংখ্যা/গঠন file type (txt/image/pdf) ভেদে ভিন্ন।
 * Returns: ['success','json'=>array|null,'raw'=>string,'summary_info'=>{taken_token,time,model}]
 */
function geminiVisionCallTracked(array $parts, int $maxTokens = 2048, float $temperature = 0.1): array {
    $apiKey = _geminiApiKey();
    if (!$apiKey) {
        return ['success' => false, 'error' => 'Gemini API key not configured'];
    }
    $model = _geminiModel();
    $url   = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";

    $payload = json_encode([
        'contents' => [['parts' => $parts]],
        'generationConfig' => [
            'responseMimeType' => 'application/json',
            'temperature'      => $temperature,
            'maxOutputTokens'  => $maxTokens,
        ],
    ], JSON_UNESCAPED_UNICODE);

    $start = microtime(true);
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 120,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
    ]);
    $raw  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);
    $elapsed = round(microtime(true) - $start, 2);

    if ($err)      return ['success' => false, 'error' => 'cURL: ' . $err];
    if ($code !== 200) {
        $b = json_decode($raw, true);
        return ['success' => false, 'error' => $b['error']['message'] ?? "HTTP {$code}", 'raw' => $raw];
    }

    $body = json_decode($raw, true);
    $text = $body['candidates'][0]['content']['parts'][0]['text'] ?? '';
    $takenToken = (int)($body['usageMetadata']['totalTokenCount'] ?? 0);

    if (trim($text) === '') {
        $reason = $body['candidates'][0]['finishReason'] ?? 'unknown';
        return ['success' => false, 'error' => "Empty response (finishReason: {$reason})"];
    }

    $clean  = trim(preg_replace('/^```json\s*|\s*```$/m', '', $text));
    $parsed = json_decode($clean, true);
    if (json_last_error() !== JSON_ERROR_NONE) $parsed = null;

    return [
        'success'      => true,
        'json'         => $parsed,
        'raw'          => trim($text),
        'summary_info' => ['taken_token' => $takenToken, 'time' => $elapsed, 'model' => $model],
    ];
}