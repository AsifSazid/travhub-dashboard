<?php
/**
 * FILE PATH: api/travelers/move-document.php
 *
 * Traveler document move — ভুল folder-এ classify হয়ে যাওয়া document-কে
 * সঠিক smb_folder-এ সরায় (SMB তে actual file move + DB smb_folder sync)।
 * filename অপরিবর্তিত থাকে, শুধু folder বদলায়।
 *
 * NOTE: passport document move করা যাবে না — smb_folder সবসময়
 * passport_identity ফিক্সড থাকে renewal-chain এর জন্য।
 *
 * INPUT (JSON POST):
 *   sys_id         — traveler_documents.sys_id
 *   new_smb_folder — নতুন folder key (যেমন 'nid', 'passport_identity', ...)
 *
 * OUTPUT: { success, message }
 */

require_once '../../server/api_bootstrap.php';
// (2026-12-22, Issue #5 fix) no login check existed on this endpoint before
// (session_start() alone, with nothing checked). requireApiLogin() replaces
// the bare session_start() below — it starts the session itself too.
requireApiLogin();
require_once '../../server/db_connection.php';
require_once '../../server/live_storage.php';

header('Content-Type: application/json');
ini_set('display_errors', 0);

// doc_type_registry.sql এ যা আছে তার সাথে মেলানো — শুধু এই folder গুলোতেই
// move করা যাবে, arbitrary string দিয়ে SMB path injection এড়াতে
const VALID_SMB_FOLDERS = [
    'passport_identity', 'nid', 'countries_documents', 'travel_documents',
    'financial_documents', 'professional_documents', 'personal_documents',
    'photos_signature', 'travel_history', 'all_documents',
];

$raw  = file_get_contents('php://input');
$body = json_decode($raw, true) ?: [];

$sysId        = trim($body['sys_id'] ?? '');
$newSmbFolder = trim($body['new_smb_folder'] ?? '');

if (!$sysId || !$newSmbFolder) {
    jsonOut(['success' => false, 'message' => 'sys_id ও new_smb_folder প্রয়োজন']);
}
if (!in_array($newSmbFolder, VALID_SMB_FOLDERS, true)) {
    jsonOut(['success' => false, 'message' => 'অবৈধ folder']);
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
        jsonOut(['success' => false, 'message' => 'Deleted document move করা যাবে না']);
    }
    if ($doc['doc_type'] === 'passport') {
        jsonOut(['success' => false, 'message' => 'Passport document move করা যাবে না — folder সবসময় passport_identity']);
    }
    if ($doc['smb_folder'] === $newSmbFolder) {
        jsonOut(['success' => false, 'message' => 'এই document ইতিমধ্যে এই folder-এই আছে']);
    }

    $pages = json_decode($doc['pages'] ?? '[]', true) ?: [];
    if (!$pages) {
        jsonOut(['success' => false, 'message' => 'এই document-এর কোনো page তথ্য নেই, move করা সম্ভব না']);
    }

    if (!class_exists('OMV_SMB_Manager')) {
        jsonOut(['success' => false, 'message' => 'SMB সংযোগ উপলব্ধ নেই']);
    }

    // (2026-12-23, Issue #13 fix) path pattern consistency — #7/#9/#40-এর সাথে মিলিয়ে
    $SERVER_CUS_PATH = trim(@file_get_contents(__DIR__ . '/../../server-name.txt') ?? 'dev');
    $cleanSysId = preg_replace('/\s+/u', '', $doc['traveler_sys_id']);
    $cleanName  = preg_replace('/\s+/u', '', $doc['traveler_name']);
    $oldBase    = "{$SERVER_CUS_PATH}_travhub/travelers/{$cleanSysId}_{$cleanName}/{$doc['smb_folder']}";
    $newBase    = "{$SERVER_CUS_PATH}_travhub/travelers/{$cleanSysId}_{$cleanName}/{$newSmbFolder}";

    $omv = new OMV_SMB_Manager();

    // নতুন folder না থাকলে বানাও
    try { $omv->create_folder($newBase); } catch (Throwable $e) {}

    // (2026-12-23, Issue #13 fix) আগে পুরো loop শেষে একবারে DB আপডেট হতো —
    // মাঝপথে একটা page move fail করলে আগের page(গুলো) SMB-তে move হয়ে যেত
    // কিন্তু DB-র smb_folder তখনও পুরনো folder-ই দেখাতো (mismatch, broken link)।
    // এখন প্রতিটা page move হওয়ার সাথে সাথে pages[] এ নতুন path track করা হয়,
    // এবং শেষে DB-তে smb_folder + pages (actual moved filenames সহ) একসাথে
    // sync হয় — partial move হলেও response-এ কতটা হয়েছে স্পষ্ট জানানো হয়।
    $updatedPages = $pages;
    $movedCount = 0;
    $failedFile = null;

    foreach ($pages as $i => $page) {
        $filename = $page['filename'] ?? '';
        if (!$filename) {
            jsonOut(['success' => false, 'message' => 'একটা page-এর filename তথ্য নেই, move বাতিল']);
        }
        // (2026-12-23, Issue #15 fix) collision check — নতুন folder-এ একই নামের
        // file আগে থেকেই থাকলে overwrite হয়ে যেতে পারতো আগে
        $targetFilename = ensureUniqueSmbTargetName($omv, $newBase, $filename);
        $oldPath = "{$oldBase}/{$filename}";
        $newPath = "{$newBase}/{$targetFilename}";

        if (!$omv->move_item($oldPath, $newPath)) {
            error_log("[move-document] Partial move failure for {$sysId} at file {$filename}");
            $failedFile = $filename;
            break; // এর বেশি এগোচ্ছি না; যা পর্যন্ত হয়েছে DB-তে sync করে রিপোর্ট করবো
        }

        $page['filename'] = $targetFilename;
        $updatedPages[$i] = $page;
        $movedCount++;
    }

    if ($movedCount > 0) {
        // যতটুকু আসলে move হয়েছে, সেই pages[] DB-তে লিখে রাখি — partial হলেও
        // smb_folder আপডেট করবো না (নিচে দেখো) যতক্ষণ না সব file সফল হয়, কারণ
        // smb_folder একটাই কলাম, আংশিক move অবস্থায় সেটা বদলালে বাকি না-সরা
        // file-গুলোর filename DB-তে ভুল folder-এর সাথে যুক্ত হয়ে যাবে।
        $pdo->prepare("UPDATE traveler_documents SET pages = ? WHERE sys_id = ?")
            ->execute([json_encode($updatedPages, JSON_UNESCAPED_UNICODE), $sysId]);
    }

    if ($failedFile !== null) {
        jsonOut([
            'success'      => false,
            'message'      => "SMB move ব্যর্থ হয়েছে ({$failedFile}) — {$movedCount}/" . count($pages) . " file move হয়েছে এবং DB-তে sync করা আছে (filename বদলেছে যদি collision ছিল), বাকিগুলো পুরনো folder-এই আছে। সম্পূর্ণ move না হওয়া পর্যন্ত smb_folder বদলানো হয়নি — Documents tab রিফ্রেশ করে চেক করুন",
            'moved_count'  => $movedCount,
            'total_pages'  => count($pages),
        ]);
    }

    $pdo->prepare("UPDATE traveler_documents SET smb_folder = ? WHERE sys_id = ?")
        ->execute([$newSmbFolder, $sysId]);

    jsonOut(['success' => true, 'message' => 'Move সফল হয়েছে']);

} catch (Throwable $e) {
    error_log('[move-document] Error: ' . $e->getMessage());
    jsonOut(['success' => false, 'message' => 'Server error: ' . $e->getMessage()]);
}

function jsonOut(array $data): never
{
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}