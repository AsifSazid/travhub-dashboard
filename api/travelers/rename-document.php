<?php
/**
 * FILE PATH: api/travelers/rename-document.php
 *
 * Traveler document rename — SMB তে actual filename বদলায়, DB এর
 * suggested_filename_stem + pages কলাম sync রাখে (mismatch এড়াতে সবসময়
 * দুটোই একসাথে আপডেট করা হয়)।
 *
 * NOTE: doc_type='passport' rename করা যাবে না — এর filename systematic
 * pattern (current_passport_bio_page / previous_passport_bio_page_p{n})
 * মেনে চলে renewal-chain এর জন্য, ম্যানুয়াল rename সেই chain ভেঙে দেবে।
 *
 * INPUT (JSON POST):
 *   sys_id      — traveler_documents.sys_id
 *   new_stem    — নতুন filename stem (extension ছাড়া, page suffix ছাড়া)
 *
 * OUTPUT: { success, message, new_filenames? }
 */

require_once '../../server/api_bootstrap.php';
// (2026-12-22, Issue #5 fix) no login check existed on this endpoint before.
requireApiLogin();
require_once '../../server/db_connection.php';
require_once '../../server/live_storage.php';

header('Content-Type: application/json');
ini_set('display_errors', 0);

$raw  = file_get_contents('php://input');
$body = json_decode($raw, true) ?: [];

$sysId   = trim($body['sys_id'] ?? '');
$newStem = trim($body['new_stem'] ?? '');

if (!$sysId || !$newStem) {
    jsonOut(['success' => false, 'message' => 'sys_id ও new_stem প্রয়োজন']);
}

// শুধু নিরাপদ characters (a-z, 0-9, underscore) — SMB path এ সমস্যা এড়াতে
$newStem = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', $newStem));
$newStem = trim($newStem, '_');
if ($newStem === '' || mb_strlen($newStem) > 80) {
    jsonOut(['success' => false, 'message' => 'নাম অবৈধ বা খুব বড়/ছোট']);
}

try {
    $stmt = $pdo->prepare("
        SELECT td.*, t.sys_id as traveler_sys_id, t.name as traveler_name
        FROM traveler_documents td
        JOIN travelers t ON t.sys_id = td.traveler_id
        WHERE td.sys_id = ? LIMIT 1
    ");
    $stmt->execute([$sysId]);
    $doc = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$doc) {
        jsonOut(['success' => false, 'message' => 'Document পাওয়া যায়নি']);
    }
    if ($doc['status'] === 'deleted') {
        jsonOut(['success' => false, 'message' => 'Deleted document rename করা যাবে না']);
    }
    if ($doc['doc_type'] === 'passport') {
        jsonOut(['success' => false, 'message' => 'Passport ফাইলের নাম systematic — ম্যানুয়ালি rename করা যাবে না (renewal chain এর জন্য প্রয়োজন)']);
    }

    $pages = json_decode($doc['pages'] ?? '[]', true) ?: [];
    if (!$pages) {
        jsonOut(['success' => false, 'message' => 'এই document-এর কোনো page তথ্য নেই, rename করা সম্ভব না']);
    }

    if (!class_exists('OMV_SMB_Manager')) {
        jsonOut(['success' => false, 'message' => 'SMB সংযোগ উপলব্ধ নেই']);
    }

    // (2026-12-23, Issue #13 fix) path pattern consistency — #7/#9/#40-এর সাথে মিলিয়ে
    $SERVER_CUS_PATH = trim(@file_get_contents(__DIR__ . '/../../server-name.txt') ?? 'dev');
    $cleanSysId = preg_replace('/\s+/u', '', $doc['traveler_sys_id']);
    $cleanName  = preg_replace('/\s+/u', '', $doc['traveler_name']);
    $smbBase    = "{$SERVER_CUS_PATH}_travhub/travelers/{$cleanSysId}_{$cleanName}/{$doc['smb_folder']}";

    $omv = new OMV_SMB_Manager();
    $multiPage = count($pages) > 1;

    // (2026-12-23, Issue #13 fix) আগে পুরো loop শেষে একসাথে DB আপডেট হতো —
    // মাঝপথে কোনো page rename fail করলে আগের page(গুলো) SMB-তে rename হয়ে
    // যেত কিন্তু DB-তে কখনো reflect হতো না (DB/SMB mismatch, broken link)।
    // এখন প্রতিটা page SMB-তে rename হওয়ার সাথে সাথেই DB row আপডেট হয়, তাই
    // মাঝপথে থেমে গেলেও DB ঠিক ততটুকুই দেখায় যতটুকু আসলে SMB-তে হয়েছে।
    $updatedPages = $pages; // শুরুতে original pages, প্রতি সফল page-এ overwrite হবে
    $succeededCount = 0;
    $failedPage = null;

    foreach ($pages as $i => $page) {
        $oldFilename = $page['filename'] ?? '';
        if (!$oldFilename) {
            jsonOut(['success' => false, 'message' => 'একটা page-এর filename তথ্য নেই, rename বাতিল']);
        }
        $ext = strtolower(pathinfo($oldFilename, PATHINFO_EXTENSION)) ?: 'jpg';
        $pageNo = $page['page_no'] ?? 1;
        $newFilename = $newStem . ($multiPage ? "_p{$pageNo}" : '') . ".{$ext}";
        // (2026-12-23, Issue #14 fix) collision check — একই নতুন filename অন্য
        // কোনো document-এর existing file-কে overwrite করে ফেলতে পারতো আগে
        $newFilename = ensureUniqueSmbTargetName($omv, $smbBase, $newFilename, $oldFilename);

        $oldPath = "{$smbBase}/{$oldFilename}";
        $newPath = "{$smbBase}/{$newFilename}";

        if (!$omv->rename_item($oldPath, $newPath)) {
            error_log("[rename-document] Partial rename failure for {$sysId} at page {$pageNo}");
            $failedPage = ['page_no' => $pageNo, 'filename' => $oldFilename];
            break; // এই page-এর পর আর এগোচ্ছি না; যা পর্যন্ত হয়েছে তা DB-তে sync করে রিপোর্ট করবো
        }

        $page['filename'] = $newFilename;
        $updatedPages[$i] = $page;
        $succeededCount++;

        // প্রতিটা সফল page-এর পরপরই DB sync — partial failure হলেও DB কখনো
        // SMB-এর চেয়ে এগিয়ে/পিছিয়ে থাকবে না
        $pdo->prepare("UPDATE traveler_documents SET pages = ? WHERE sys_id = ?")
            ->execute([json_encode($updatedPages, JSON_UNESCAPED_UNICODE), $sysId]);
    }

    if ($failedPage !== null) {
        jsonOut([
            'success'          => false,
            'message'          => "SMB rename ব্যর্থ হয়েছে ({$failedPage['filename']}) — {$succeededCount}/" . count($pages) . " page rename হয়েছে এবং DB-তে sync করা আছে, বাকিগুলো পুরনো নামেই আছে। suggested_filename_stem এখনো আপডেট হয়নি যতক্ষণ না সব page সফল হয়।",
            'succeeded_count'  => $succeededCount,
            'total_pages'      => count($pages),
            'new_filenames'    => array_column($updatedPages, 'filename'),
        ]);
    }

    // সব page সফল হলেই suggested_filename_stem আপডেট হয় (pages তো প্রতি ধাপেই sync হয়ে গেছে)
    $pdo->prepare("UPDATE traveler_documents SET suggested_filename_stem = ? WHERE sys_id = ?")
        ->execute([$newStem, $sysId]);

    jsonOut(['success' => true, 'message' => 'Rename সফল হয়েছে', 'new_filenames' => array_column($updatedPages, 'filename')]);

} catch (Throwable $e) {
    error_log('[rename-document] Error: ' . $e->getMessage());
    jsonOut(['success' => false, 'message' => 'Server error: ' . $e->getMessage()]);
}

function jsonOut(array $data): never
{
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}