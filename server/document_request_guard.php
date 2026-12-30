<?php
/**
 * FILE PATH: /server/document_request_guard.php
 * F1 — shared render-guard for pages/generate-noc.php,
 * generate-appointment-letter.php, generate-salary-certificate.php and
 * generate-experience-certificate.php.
 *
 * These files used to be directly callable by self/HR via
 * requireHrmOrSelf() alone, with no approval step. Per user's explicit
 * decision (2026-12-30), direct generation is now closed off: they only
 * render when called with a valid, approved document_requests row whose
 * employee_sys_id matches $employeeId and document_type matches
 * $expectedDocType. HR/self access is still checked too (defense in
 * depth), but a request_sys_id is now mandatory.
 *
 * For generation_mode='manual' requests, this also requires the signed
 * scan to already be uploaded -- if it isn't yet, the page shows a plain
 * "not ready yet" message instead of silently falling back to the system-
 * rendered (unsigned) version, since that would defeat the point of
 * manual mode (the employee would get an unsigned copy before HR ever
 * printed/signed it).
 *
 * Usage (top of each generate-*.php, after requireHrmOrSelf()):
 *   require_once __DIR__ . '/../server/document_request_guard.php';
 *   $docRequest = requireApprovedDocumentRequest($pdo, $employeeId, 'noc');
 *   // $docRequest['request_fields'] (decoded array) is available to use
 *   // instead of reading $_GET directly, so the rendered document always
 *   // matches what was actually approved, not whatever's in the URL.
 */

function requireApprovedDocumentRequest(PDO $pdo, string $employeeId, string $expectedDocType): array
{
    $requestSysId = $_GET['request_sys_id'] ?? '';
    if (!$requestSysId) {
        http_response_code(400);
        die('<div style="font-family:Arial,sans-serif;padding:60px;text-align:center;color:#666;">
                <h2 style="color:#dc2626;">No request specified</h2>
                <p>This document can only be generated against an approved request. Please use the
                document requests page to submit or download your document.</p>
             </div>');
    }

    $stmt = $pdo->prepare("SELECT * FROM document_requests WHERE sys_id = ? LIMIT 1");
    $stmt->execute([$requestSysId]);
    $req = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$req || $req['employee_sys_id'] !== $employeeId || $req['document_type'] !== $expectedDocType) {
        http_response_code(404);
        die('<div style="font-family:Arial,sans-serif;padding:60px;text-align:center;color:#666;">
                <h2 style="color:#dc2626;">Request not found</h2>
                <p>No matching document request was found for this employee.</p>
             </div>');
    }

    if ($req['status'] !== 'approved') {
        http_response_code(403);
        die('<div style="font-family:Arial,sans-serif;padding:60px;text-align:center;color:#666;">
                <h2 style="color:#dc2626;">Not yet approved</h2>
                <p>This request is still ' . htmlspecialchars($req['status'], ENT_QUOTES, 'UTF-8') . '. ' .
                ($req['status'] === 'rejected' && $req['rejection_reason']
                    ? 'Reason: ' . htmlspecialchars($req['rejection_reason'], ENT_QUOTES, 'UTF-8')
                    : 'Please wait for HR to approve it.') . '</p>
             </div>');
    }

    if ($req['generation_mode'] === 'manual' && empty($req['scanned_file_path'])) {
        http_response_code(409);
        die('<div style="font-family:Arial,sans-serif;padding:60px;text-align:center;color:#666;">
                <h2 style="color:#dc2626;">Signed copy not uploaded yet</h2>
                <p>This request was approved for manual signing. HR needs to print, sign/seal, and
                upload the scanned copy before it can be downloaded here.</p>
             </div>');
    }

    $req['request_fields'] = $req['request_fields'] ? json_decode($req['request_fields'], true) : [];
    return $req;
}
