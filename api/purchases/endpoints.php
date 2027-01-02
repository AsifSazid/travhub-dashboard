<?php
/**
 * FILE PATH: /api/purchases/endpoints.php
 * F3 — General Purchasing Vendors: purchase records linking an approved
 * requisition to the vendor it was bought from, plus invoice upload.
 *
 * Gated the same way requisition approval is gated: whoever holds
 * approval authority for that SPECIFIC requisition's tier (permission
 * key or an active delegation) may record its purchase and upload its
 * invoice -- recording a purchase is a continuation of the approval
 * workflow, not a separate permission to grant.
 *
 * GET  ?action=vendors                    -> list vendors (optionally ?category=general_purchasing)
 * GET  ?action=purchasable_requisitions    -> approved requisitions with no purchase record yet,
 *                                             that the current session may act on
 * GET  ?action=list                       -> all purchase records (with vendor + requisition info)
 * GET  ?action=invoices&purchase_sys_id=.. -> invoice files for one purchase
 * POST action=vendor_create                -> create a new general-purchasing vendor
 * POST action=record                       -> record a purchase against an approved requisition
 * POST action=invoice_upload (multipart)   -> upload an invoice file against a purchase
 */

ob_start();
session_start();
date_default_timezone_set('Asia/Dhaka');

require_once '../../server/api_bootstrap.php';
require_once '../../server/db_connection.php';
require_once '../../server/sys_id_generator_v2.php';
require_once '../../server/generate_meta_data.php';
require_once '../../server/requisition_permissions.php';
require_once '../../server/upload_safety.php';

header('Content-Type: application/json; charset=utf-8');

$myId = $_SESSION['user_id'] ?? '';
if (!$myId) {
    ob_clean();
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Login required']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

$body = [];
if ($method === 'POST') {
    // invoice_upload is multipart/form-data (file upload) -- every other
    // POST action is JSON, same split as employee-documents/endpoints.php.
    if (($_POST['action'] ?? '') === 'invoice_upload' || ($_GET['action'] ?? '') === 'invoice_upload') {
        $action = 'invoice_upload';
        $body = $_POST;
    } else {
        $raw  = file_get_contents('php://input');
        $body = json_decode($raw, true) ?? [];
        if (empty($action)) $action = $body['action'] ?? '';
    }
}

define('INVOICE_BASE', __DIR__ . '/../../uploads/purchase-invoices/');

/**
 * May the current session record a purchase / upload an invoice for
 * this requisition? Same rule as approve/reject: must hold approval
 * authority for that specific requisition's tier (or be super-admin).
 */
function canActOnRequisitionPurchase(PDO $pdo, array $requisition): bool
{
    return canApproveRequisitionTier($pdo, (int)$requisition['tier']);
}

try {
    switch ($action) {

        // ── VENDORS ─────────────────────────────────────────────
        case 'vendors':
            $category = trim($_GET['category'] ?? '');
            if ($category) {
                $stmt = $pdo->prepare("
                    SELECT sys_id, name, type, purchasing_category, status
                    FROM vendors WHERE type = ? ORDER BY name ASC
                ");
                $stmt->execute([$category]);
            } else {
                $stmt = $pdo->query("
                    SELECT sys_id, name, type, purchasing_category, status
                    FROM vendors ORDER BY name ASC
                ");
            }
            ob_clean();
            echo json_encode(['status' => 'success', 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;

        // ── CREATE A GENERAL-PURCHASING VENDOR ──────────────────
        case 'vendor_create':
            $name = trim($body['name'] ?? '');
            $purchasingCategory = trim($body['purchasing_category'] ?? '');
            $phone = trim($body['phone'] ?? '');
            $email = trim($body['email'] ?? '');
            $address = trim($body['address'] ?? '');
            if (!$name) throw new Exception('Vendor name is required');

            // NOTE: vendors predate server/sys_id_generator_v2.php and are
            // not in its registry (confirmed: existing vendor sys_ids like
            // THR-VR-26-00K001 were generated some other, older way). Avoid
            // inventing a new vendor-id scheme here -- follow that existing
            // legacy convention instead of the v2 generator for this table.
            $legacySysId = 'THR-VR-' . date('y') . '-' . strtoupper(substr(uniqid(), -6));
            $uuid = sprintf(
                '%08x-%04x-%04x-%04x-%012x',
                mt_rand(0, 0xffffffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff),
                mt_rand(0, 0xffff), mt_rand(0, 0xffffffffffff)
            );
            $meta = buildMetaData(null, $_SESSION['user_name'] ?? 'employee');

            $pdo->prepare("
                INSERT INTO vendors (uuid, sys_id, type, purchasing_category, name, email, phone, address, status, meta_data)
                VALUES (?, ?, 'general_purchasing', ?, ?, ?, ?, ?, 'active', ?)
            ")->execute([
                $uuid, $legacySysId, $purchasingCategory ?: null, $name,
                $email ? json_encode(['primary' => $email]) : null,
                $phone ? json_encode(['primary_no' => $phone]) : null,
                $address ?: null, $meta,
            ]);

            ob_clean();
            echo json_encode(['status' => 'success', 'message' => 'Vendor created', 'sys_id' => $legacySysId]);
            break;

        // ── APPROVED REQUISITIONS AWAITING A PURCHASE RECORD ────
        case 'purchasable_requisitions':
            $myTiers = approvableRequisitionTiers($pdo);
            if (!$myTiers) { ob_clean(); echo json_encode(['status' => 'success', 'data' => []]); break; }
            $placeholders = implode(',', array_fill(0, count($myTiers), '?'));

            $stmt = $pdo->prepare("
                SELECT r.sys_id, r.item_name, r.estimated_cost, r.quantity, r.tier, r.employee_sys_id, e.name AS employee_name
                FROM requisitions r
                LEFT JOIN employees e ON e.sys_id = r.employee_sys_id
                LEFT JOIN purchases p ON p.requisition_sys_id = r.sys_id
                WHERE r.status = 'approved' AND p.sys_id IS NULL AND r.tier IN ($placeholders)
                ORDER BY r.approved_at DESC
            ");
            $stmt->execute($myTiers);
            ob_clean();
            echo json_encode(['status' => 'success', 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;

        // ── LIST PURCHASE RECORDS ────────────────────────────────
        case 'list':
            $stmt = $pdo->query("
                SELECT p.sys_id, p.requisition_sys_id, r.item_name, r.employee_sys_id,
                       e.name AS employee_name, p.vendor_sys_id, v.name AS vendor_name,
                       p.purchased_amount, p.purchase_date, p.notes, p.recorded_by, p.created_at,
                       (SELECT COUNT(*) FROM purchase_invoices pi WHERE pi.purchase_sys_id = p.sys_id) AS invoice_count
                FROM purchases p
                LEFT JOIN requisitions r ON r.sys_id = p.requisition_sys_id
                LEFT JOIN employees e ON e.sys_id = r.employee_sys_id
                LEFT JOIN vendors v ON v.sys_id = p.vendor_sys_id
                ORDER BY p.created_at DESC
            ");
            ob_clean();
            echo json_encode(['status' => 'success', 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;

        // ── RECORD A PURCHASE ────────────────────────────────────
        case 'record':
            $reqSysId = trim($body['requisition_sys_id'] ?? '');
            $vendorSysId = trim($body['vendor_sys_id'] ?? '');
            $amount = (float)($body['purchased_amount'] ?? 0);
            $purchaseDate = trim($body['purchase_date'] ?? '');
            $notes = trim($body['notes'] ?? '');

            if (!$reqSysId) throw new Exception('requisition_sys_id is required');
            if (!$vendorSysId) throw new Exception('vendor_sys_id is required');
            if ($amount <= 0) throw new Exception('purchased_amount must be greater than zero');
            if (!$purchaseDate) $purchaseDate = date('Y-m-d');

            $reqStmt = $pdo->prepare("SELECT * FROM requisitions WHERE sys_id = ? LIMIT 1");
            $reqStmt->execute([$reqSysId]);
            $requisition = $reqStmt->fetch(PDO::FETCH_ASSOC);
            if (!$requisition) throw new Exception('Requisition not found');
            if ($requisition['status'] !== 'approved') throw new Exception('Only approved requisitions can be recorded as purchased');
            if (!canActOnRequisitionPurchase($pdo, $requisition)) {
                throw new Exception('You do not have approval authority for this requisition\'s tier');
            }

            $vendorExists = $pdo->prepare("SELECT 1 FROM vendors WHERE sys_id = ? LIMIT 1");
            $vendorExists->execute([$vendorSysId]);
            if (!$vendorExists->fetchColumn()) throw new Exception('Vendor not found');

            $existing = $pdo->prepare("SELECT 1 FROM purchases WHERE requisition_sys_id = ? LIMIT 1");
            $existing->execute([$reqSysId]);
            if ($existing->fetchColumn()) throw new Exception('This requisition already has a purchase record');

            $ids = generateV2IDs($pdo, 'purchases');
            $meta = buildMetaData(null, $_SESSION['user_name'] ?? 'employee');
            $pdo->prepare("
                INSERT INTO purchases (uuid, sys_id, requisition_sys_id, vendor_sys_id, purchased_amount, purchase_date, notes, recorded_by, meta_data)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ")->execute([
                $ids['uuid'], $ids['sys_id'], $reqSysId, $vendorSysId,
                $amount, $purchaseDate, $notes ?: null, $myId, $meta,
            ]);

            ob_clean();
            echo json_encode(['status' => 'success', 'message' => 'Purchase recorded', 'sys_id' => $ids['sys_id']]);
            break;

        // ── INVOICE FILES FOR A PURCHASE ────────────────────────
        case 'invoices':
            $purchaseSysId = trim($_GET['purchase_sys_id'] ?? '');
            if (!$purchaseSysId) throw new Exception('purchase_sys_id is required');

            $stmt = $pdo->prepare("
                SELECT sys_id, file_path, file_name, file_type, file_size, uploaded_by, created_at
                FROM purchase_invoices WHERE purchase_sys_id = ? ORDER BY created_at DESC
            ");
            $stmt->execute([$purchaseSysId]);
            ob_clean();
            echo json_encode(['status' => 'success', 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;

        // ── UPLOAD AN INVOICE ────────────────────────────────────
        case 'invoice_upload':
            $purchaseSysId = trim($_POST['purchase_sys_id'] ?? '');
            if (!$purchaseSysId) throw new Exception('purchase_sys_id is required');

            $purchaseStmt = $pdo->prepare("
                SELECT p.*, r.tier FROM purchases p
                LEFT JOIN requisitions r ON r.sys_id = p.requisition_sys_id
                WHERE p.sys_id = ? LIMIT 1
            ");
            $purchaseStmt->execute([$purchaseSysId]);
            $purchase = $purchaseStmt->fetch(PDO::FETCH_ASSOC);
            if (!$purchase) throw new Exception('Purchase record not found');
            if (!canApproveRequisitionTier($pdo, (int)$purchase['tier'])) {
                throw new Exception('You do not have approval authority for this purchase\'s requisition tier');
            }

            if (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
                throw new Exception('No file uploaded or upload error');
            }

            $file = $_FILES['file'];
            $origName = basename($file['name']);
            $size = (int)$file['size'];
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

            // Allowed invoice formats: pdf + common image scans.
            $allowedMimes = [
                'pdf'  => ['application/pdf'],
                'jpg'  => ['image/jpeg'],
                'jpeg' => ['image/jpeg'],
                'png'  => ['image/png'],
            ];
            if (!isset($allowedMimes[$ext])) throw new Exception('File type not allowed (pdf, jpg, png only)');
            if ($size > 10 * 1024 * 1024) throw new Exception('File too large (max 10 MB)');

            // Magic-byte verification (newer/more robust than a bare
            // mime_content_type() check -- see server/upload_safety.php).
            $check = verifyFileContentMatchesExtension($file['tmp_name'], $ext);
            if (!$check['ok']) throw new Exception($check['reason'] ?? 'File content does not match its extension');

            $purchaseDir = INVOICE_BASE . $purchaseSysId . '/';
            if (!is_dir($purchaseDir)) mkdir($purchaseDir, 0755, true);

            $stored = uniqid() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $origName);
            $dest = $purchaseDir . $stored;
            if (!move_uploaded_file($file['tmp_name'], $dest)) throw new Exception('Failed to save file');

            $relPath = $purchaseSysId . '/' . $stored;
            $ids = generateV2IDs($pdo, 'purchase_invoices');
            $pdo->prepare("
                INSERT INTO purchase_invoices (uuid, sys_id, purchase_sys_id, file_path, file_name, file_type, file_size, uploaded_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ")->execute([$ids['uuid'], $ids['sys_id'], $purchaseSysId, $relPath, $origName, $check['detected_mime'], $size, $myId]);

            ob_clean();
            echo json_encode(['status' => 'success', 'message' => 'Invoice uploaded', 'sys_id' => $ids['sys_id']]);
            break;

        default:
            throw new Exception("Unknown action: '{$action}'");
    }

} catch (Exception $e) {
    ob_clean();
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
