<?php
/**
 * FILE PATH: /api/works/travelers.php
 *
 * works.traveler_sys_ids stores a JSON array of OBJECTS (not plain strings):
 *   [{"traveler_sys_id": "THR-TR-001", "name": "Rahim Ahmed"}, ...]
 * This avoids re-querying the travelers table just to show names in lists.
 *
 * GET  ?action=list&work_sys_id=                          → full traveler records (joined live from travelers table)
 * POST action=link    { work_sys_id, traveler_sys_id }    → add one traveler (name auto-fetched + stored)
 * POST action=unlink  { work_sys_id, traveler_sys_id }    → remove one traveler
 */
ob_start();
session_start();
date_default_timezone_set('Asia/Dhaka');
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { ob_clean(); http_response_code(200); exit; }

require_once '../../server/db_connection.php';
require_once '../../server/generate_meta_data.php';
require_once '../../server/smb_upload_handler.php';
require_once '../../server/traveler_group_sync.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';
$body   = [];
if ($method === 'POST') {
    $body   = json_decode(file_get_contents('php://input'), true) ?? [];
    $action = $body['action'] ?? $action;
}
$userName = $_SESSION['user_name'] ?? 'system';

/**
 * Normalize whatever is stored in traveler_sys_ids into a clean array
 * of ref objects. Handles legacy data where it might still be plain
 * strings.
 *
 * BUGFIX: this used to keep ONLY {traveler_sys_id, name} and silently
 * drop every other field (passport_no, given_name, surname, dob,
 * passport_expiry, passport_smb_path) that the 'link' action's passport
 * snapshot actually writes. Since 'link' re-normalizes the EXISTING refs
 * array before appending the new traveler (to check for duplicates),
 * every already-linked traveler's passport snapshot was getting wiped
 * out on the next unrelated link/unlink call to the same work — this
 * was the real cause of a linked traveler's passport number silently
 * disappearing after it had briefly shown correctly. Now every field a
 * ref object may carry is preserved through normalization; only the
 * legacy "plain string" shape has no snapshot data to carry forward.
 */
function _normalizeTravelerRefs(array $raw): array
{
    $out = [];
    foreach ($raw as $item) {
        if (is_array($item) && isset($item['traveler_sys_id'])) {
            $out[] = [
                'traveler_sys_id'   => $item['traveler_sys_id'],
                'name'              => $item['name'] ?? '',
                'given_name'        => $item['given_name'] ?? '',
                'surname'           => $item['surname'] ?? '',
                'passport_no'       => $item['passport_no'] ?? '',
                'passport_expiry'   => $item['passport_expiry'] ?? '',
                'dob'               => $item['dob'] ?? '',
                'passport_smb_path' => $item['passport_smb_path'] ?? '',
            ];
        } elseif (is_string($item)) {
            // legacy plain sys_id string — nothing to carry forward
            $out[] = ['traveler_sys_id' => $item, 'name' => ''];
        }
    }
    return $out;
}

try {
    switch ($action) {

        // ── LIST travelers linked to a work (full live records) ──
        case 'list':
            $workSysId = $_GET['work_sys_id'] ?? '';
            if (!$workSysId) throw new Exception('work_sys_id required');

            $wStmt = $pdo->prepare("SELECT traveler_sys_ids FROM works WHERE sys_id = ? LIMIT 1");
            $wStmt->execute([$workSysId]);
            $row = $wStmt->fetch(PDO::FETCH_ASSOC);
            if ($row === false) throw new Exception('Work not found');

            $refs = _normalizeTravelerRefs(json_decode($row['traveler_sys_ids'] ?? '[]', true) ?: []);
            if (!$refs) {
                ob_clean();
                echo json_encode(['status' => 'success', 'data' => []]);
                exit;
            }

            $sysIds = array_column($refs, 'traveler_sys_id');
            $placeholders = implode(',', array_fill(0, count($sysIds), '?'));
            $tStmt = $pdo->prepare("SELECT * FROM travelers WHERE sys_id IN ({$placeholders})");
            $tStmt->execute($sysIds);
            $travelers = $tStmt->fetchAll(PDO::FETCH_ASSOC);

            // Preserve link order + generate passport_token from passport_info source_file
            $ordered = [];
            foreach ($refs as $ref) {
                foreach ($travelers as $t) {
                    if ($t['sys_id'] === $ref['traveler_sys_id']) {
                        // passport_token: passport_info এ source_file থেকে SMB path বের করো
                        $t['passport_token'] = null;
                        if (!empty($t['passport_info'])) {
                            $pInfo = json_decode($t['passport_info'], true) ?? [];
                            // Array format: [{page_type, bio_info, _metadata}]
                            if (is_array($pInfo)) {
                                foreach ($pInfo as $page) {
                                    $srcFile = $page['_metadata']['source_file'] ?? '';
                                    if ($srcFile && $t['smb_path']) {
                                        // source_file থেকে filename নিয়ে SMB path বানাও
                                        $fileName = basename($srcFile);
                                        $smbFilePath = rtrim($t['smb_path'], '/') . '/passport_identity/' . $fileName;
                                        $t['passport_token'] = smbFileUrl($smbFilePath);
                                        break;
                                    }
                                }
                            }
                        }
                        $ordered[] = $t;
                        break;
                    }
                }
            }

            ob_clean();
            echo json_encode(['status' => 'success', 'data' => $ordered, 'refs' => $refs]);
            break;

        // ── LINK a traveler to a work ─────────────────────────
        case 'link':
            $workSysId     = $body['work_sys_id']     ?? '';
            $travelerSysId = $body['traveler_sys_id'] ?? '';
            if (!$workSysId || !$travelerSysId) throw new Exception('work_sys_id and traveler_sys_id required');

            // Fetch traveler full record (passport_info included)
            $tCheck = $pdo->prepare("SELECT sys_id, name, passport_info, smb_path FROM travelers WHERE sys_id = ? LIMIT 1");
            $tCheck->execute([$travelerSysId]);
            $traveler = $tCheck->fetch(PDO::FETCH_ASSOC);
            if (!$traveler) throw new Exception('Traveler not found');

            // Parse passport_info JSON
            $passport = [];
            if (!empty($traveler['passport_info'])) {
                $passport = json_decode($traveler['passport_info'], true) ?? [];
            }

            // Build traveler ref object with passport snapshot
            $travelerRef = [
                'traveler_sys_id'   => $traveler['sys_id'],
                'name'              => $traveler['name'],
                'given_name'        => $passport['given_name']    ?? $passport['first_name']  ?? '',
                'surname'           => $passport['surname']       ?? $passport['last_name']   ?? '',
                'passport_no'       => $passport['passport_no']   ?? $passport['passport_number'] ?? '',
                'passport_expiry'   => $passport['expiry_date']   ?? $passport['date_of_expiry']  ?? '',
                'dob'               => $passport['date_of_birth'] ?? $passport['dob']              ?? '',
                'passport_smb_path' => $traveler['smb_path']      ?? '',
            ];

            $wStmt = $pdo->prepare("SELECT traveler_sys_ids, meta_data FROM works WHERE sys_id = ? LIMIT 1");
            $wStmt->execute([$workSysId]);
            $work = $wStmt->fetch(PDO::FETCH_ASSOC);
            if (!$work) throw new Exception('Work not found');

            $refs = _normalizeTravelerRefs(json_decode($work['traveler_sys_ids'] ?? '[]', true) ?: []);

            // Check duplicate
            foreach ($refs as $r) {
                if ($r['traveler_sys_id'] === $travelerSysId) {
                    ob_clean();
                    echo json_encode(['status' => 'success', 'message' => 'Already linked', 'traveler_sys_ids' => $refs]);
                    exit;
                }
            }
            $refs[] = $travelerRef;

            $meta = buildMetaData($work['meta_data'], $userName);
            $pdo->prepare("UPDATE works SET traveler_sys_ids = ?, meta_data = ? WHERE sys_id = ?")
                ->execute([json_encode($refs, JSON_UNESCAPED_UNICODE), $meta, $workSysId]);

            // এই work-এর সাথে bind করা Travel Group-এও sync করো (group না
            // থাকলে চুপচাপ কিছু হবে না — পুরনো work এর ক্ষেত্রে)
            syncWorkTravelGroupMember($pdo, $workSysId, $travelerSysId, 'link', $userName);

            ob_clean();
            echo json_encode(['status' => 'success', 'message' => 'Traveler linked', 'traveler' => $travelerRef, 'traveler_sys_ids' => $refs]);
            break;

        // ── UNLINK a traveler from a work ─────────────────────
        case 'unlink':
            $workSysId     = $body['work_sys_id']     ?? '';
            $travelerSysId = $body['traveler_sys_id'] ?? '';
            if (!$workSysId || !$travelerSysId) throw new Exception('work_sys_id and traveler_sys_id required');

            $wStmt = $pdo->prepare("SELECT traveler_sys_ids, meta_data FROM works WHERE sys_id = ? LIMIT 1");
            $wStmt->execute([$workSysId]);
            $work = $wStmt->fetch(PDO::FETCH_ASSOC);
            if (!$work) throw new Exception('Work not found');

            $refs = _normalizeTravelerRefs(json_decode($work['traveler_sys_ids'] ?? '[]', true) ?: []);
            $refs = array_values(array_filter($refs, fn($r) => $r['traveler_sys_id'] !== $travelerSysId));

            $meta = buildMetaData($work['meta_data'], $userName);
            $pdo->prepare("UPDATE works SET traveler_sys_ids = ?, meta_data = ? WHERE sys_id = ?")
                ->execute([json_encode($refs, JSON_UNESCAPED_UNICODE), $meta, $workSysId]);

            // এই work-এর সাথে bind করা Travel Group থেকেও সরিয়ে দাও
            syncWorkTravelGroupMember($pdo, $workSysId, $travelerSysId, 'unlink', $userName);

            ob_clean();
            echo json_encode(['status' => 'success', 'message' => 'Traveler removed', 'traveler_sys_ids' => $refs]);
            break;

        default:
            throw new Exception("Unknown action: '{$action}'");
    }

} catch (Exception $e) {
    ob_clean();
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}