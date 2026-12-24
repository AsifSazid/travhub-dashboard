<?php
/**
 * server/upload_safety.php
 *
 * (2026-12-23) Shared helpers for Issues #21, #23, #24 — কোনো একটা নির্দিষ্ট
 * endpoint-এর না, পুরো traveler-document pipeline জুড়ে ব্যবহারযোগ্য।
 */

/**
 * verifyFileContentMatchesExtension — (Issue #21 fix) File extension শুধু
 * filename দেখে trust করা হতো আগে, content/MIME verify করা হতো না আপলোড
 * accept করার আগে। এটা magic-byte signature দিয়ে actual file type ধরে, এবং
 * claimed extension-এর সাথে মেলে কিনা বলে দেয়।
 *
 * NOTE: এটা pure validation gate, কোনো file লেখে/মোছে না — caller সিদ্ধান্ত
 * নেয় mismatch হলে reject করবে কিনা।
 *
 * Returns: ['ok' => bool, 'detected_mime' => string, 'detected_ext' => string|null, 'reason' => string|null]
 */
function verifyFileContentMatchesExtension(string $filePath, string $claimedExt): array
{
    $claimedExt = strtolower(ltrim($claimedExt, '.'));

    if (!is_readable($filePath)) {
        return ['ok' => false, 'detected_mime' => '', 'detected_ext' => null, 'reason' => 'File পড়া যাচ্ছে না'];
    }

    $handle = fopen($filePath, 'rb');
    $bytes  = $handle ? fread($handle, 16) : '';
    if ($handle) fclose($handle);
    $hex = strtoupper(bin2hex($bytes));

    // magic-byte signature → [mime, acceptable extensions]
    $signatures = [
        '89504E47' => ['image/png',  ['png']],
        'FFD8FF'   => ['image/jpeg', ['jpg', 'jpeg']],
        '47494638' => ['image/gif',  ['gif']],
        '25504446' => ['application/pdf', ['pdf']],
    ];
    // WEBP: "RIFF....WEBP" — RIFF প্রথম ৪ বাইটে, WEBP অফসেট ৮-এ
    if (strpos($hex, '52494646') === 0 && substr($hex, 16, 8) === '57454250') {
        $signatures['52494646WEBP'] = ['image/webp', ['webp']];
    }

    foreach ($signatures as $sig => [$mime, $exts]) {
        if ($sig === '52494646WEBP') continue; // already checked above
        if (strpos($hex, $sig) === 0) {
            return [
                'ok'             => in_array($claimedExt, $exts, true),
                'detected_mime'  => $mime,
                'detected_ext'   => $exts[0],
                'reason'         => in_array($claimedExt, $exts, true) ? null : "File-এর আসল content {$mime} মনে হচ্ছে, কিন্তু extension '.{$claimedExt}' দাবি করা হয়েছে",
            ];
        }
    }
    if (isset($signatures['52494646WEBP'])) {
        [$mime, $exts] = $signatures['52494646WEBP'];
        return [
            'ok'            => in_array($claimedExt, $exts, true),
            'detected_mime' => $mime,
            'detected_ext'  => $exts[0],
            'reason'        => in_array($claimedExt, $exts, true) ? null : "File-এর আসল content {$mime} মনে হচ্ছে, কিন্তু extension '.{$claimedExt}' দাবি করা হয়েছে",
        ];
    }

    // .txt-এর কোনো fixed magic byte নেই — শুধু extension claim 'txt' হলে allow
    // (ASCII/UTF-8 ধরে নেওয়া হয়, কোনো binary-signature match না হলে plain text ধরা হয়)
    if ($claimedExt === 'txt') {
        return ['ok' => true, 'detected_mime' => 'text/plain', 'detected_ext' => 'txt', 'reason' => null];
    }

    return [
        'ok'            => false,
        'detected_mime' => 'application/octet-stream',
        'detected_ext'  => null,
        'reason'        => 'File-এর content চেনা যাচ্ছে না (কোনো পরিচিত magic byte signature মেলেনি)',
    ];
}

/**
 * sanitizeForPath — (Issue #24 fix) traveler folder name (full_name থেকে) আগে
 * শুধু whitespace strip হতো, shell metacharacter বা path-traversal character
 * (../, /, ;, |, &, $, `, \, ", ', <, >) কিছুই sanitize হতো না। এটা পুরোপুরি
 * #0 (shell injection, HOLD) সমাধান করে না — কিন্তু #24-এর নির্দিষ্ট gap
 * (unsanitized input filesystem path-এ ব্যবহার হওয়া) এখনই বন্ধ করে।
 *
 * English+Bangla letters, digits, আর underscore ছাড়া বাকি সব বাদ দেয়।
 */
function sanitizeForPath(string $raw): string
{
    // \x{0980}-\x{09FF} = Bengali Unicode block
    $clean = preg_replace('/[^a-zA-Z0-9_\x{0980}-\x{09FF}]+/u', '', $raw);
    return trim($clean, '_');
}

/**
 * isSmbPathError — (Issue #23 fix) makeSMBDir() fail হলে থ্রো না করে
 * "❌ ..." error string return করে — সেই string কোনো validation ছাড়াই সরাসরি
 * smb_path-জাতীয় DB column-এ লেখা হয়ে যেতে পারতো। এই helper দিয়ে প্রতিটা
 * makeSMBDir()/makeDir() call-এর result DB-তে লেখার আগে validate করা উচিত।
 */
function isSmbPathError(?string $path): bool
{
    return !is_string($path) || str_starts_with(trim($path), '❌');
}
