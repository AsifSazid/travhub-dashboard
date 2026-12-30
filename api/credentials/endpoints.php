<?php
// ============================================================
// TravHub Gen-3 — Employee Credentials API
// POST /api/credentials/endpoints.php
// Body: { action, ...params }
//
// PRIVACY: Only the logged-in employee can see/edit their own
// credentials. HR and Super Admin have ZERO access here.
// Passwords are AES-256 encrypted before storage.
// ============================================================

session_start();
header('Content-Type: application/json');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { exit; }

require '../../server/db_connection.php';
require_once '../../server/credential_crypto.php';

// ── Auth ──────────────────────────────────────────────────
if (empty($_SESSION['user_email'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthenticated']);
    exit;
}
$myId = $_SESSION['user_id'] ?? '';

// ── Encryption ────────────────────────────────────────────
// Upgraded (2026-12-30) to use the same crypto as the traveler credentials
// feature (server/credential_crypto.php): AES-256-GCM with a random 256-bit
// key auto-generated into root-level encryption-key.txt (0600, gitignored),
// and a random 96-bit IV per encryption. This replaces the previous inline
// AES-256-CBC implementation that was here, whose key was
// hash('sha256', getenv('APP_CRED_KEY') ?: 'travhub-default-key-change-in-production')
// -- i.e. it silently fell back to a hardcoded, publicly-known key string if
// the APP_CRED_KEY env var was ever unset, which would have made every
// stored password trivially decryptable by anyone with the source code.
// credEncrypt()/credDecrypt() have no such fallback -- a missing/corrupt key
// file throws instead of silently using a known key.
//
// NOTE: any rows already encrypted under the OLD cbc scheme will no longer
// decrypt correctly with credDecrypt() (credDecrypt() catches the failure
// and returns '' rather than erroring, so this fails safe/silent, but those
// old passwords are effectively lost and need to be re-entered). Check
// whether `employee_credentials` has any existing rows before relying on
// this -- if it does, those users will need to re-save their passwords.
function encryptPassword(string $plain): string {
    return credEncrypt($plain);
}

function decryptPassword(string $stored): string {
    return credDecrypt($stored);
}

// ── Input ─────────────────────────────────────────────────
$raw    = file_get_contents('php://input');
$body   = json_decode($raw, true) ?? [];
$action = trim($body['action'] ?? $_GET['action'] ?? '');

// ── Helpers ───────────────────────────────────────────────
function jsonOk(array $data): void { echo json_encode(['success'=>true] + $data); exit; }
function jsonErr(string $msg, int $code=400): void {
    http_response_code($code);
    echo json_encode(['success'=>false,'message'=>$msg]);
    exit;
}

// ── Router ────────────────────────────────────────────────
switch ($action) {

    // ── LIST (no passwords returned) ──────────────────────
    case 'list': {
        $stmt = $pdo->prepare(
            "SELECT sys_id, title, url, username, notes, created_at, updated_at
             FROM employee_credentials
             WHERE employee_sys_id = ?
             ORDER BY title"
        );
        $stmt->execute([$myId]);
        jsonOk(['data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
    }

    // ── GET ONE (with decrypted password) ─────────────────
    case 'get': {
        $sysId = trim($body['sys_id'] ?? '');
        if (!$sysId) jsonErr('sys_id is required.');

        $stmt = $pdo->prepare(
            "SELECT * FROM employee_credentials WHERE sys_id=? AND employee_sys_id=?"
        );
        $stmt->execute([$sysId, $myId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) jsonErr('Not found.', 404);

        $row['password'] = $row['password_enc'] ? decryptPassword($row['password_enc']) : '';
        unset($row['password_enc']);
        jsonOk(['data' => $row]);
    }

    // ── ADD ────────────────────────────────────────────────
    case 'add': {
        $title    = trim($body['title']    ?? '');
        $url      = trim($body['url']      ?? '') ?: null;
        $username = trim($body['username'] ?? '') ?: null;
        $password = $body['password'] ?? '';
        $notes    = trim($body['notes']    ?? '') ?: null;

        if (!$title) jsonErr('title is required.');

        $enc   = $password !== '' ? encryptPassword($password) : null;
        $sysId = 'CRED-' . strtoupper(uniqid());

        $pdo->prepare(
            "INSERT INTO employee_credentials
                (sys_id, employee_sys_id, title, url, username, password_enc, notes)
             VALUES (?,?,?,?,?,?,?)"
        )->execute([$sysId, $myId, $title, $url, $username, $enc, $notes]);

        jsonOk(['message' => 'Credential saved.', 'sys_id' => $sysId]);
    }

    // ── UPDATE ────────────────────────────────────────────
    case 'update': {
        $sysId    = trim($body['sys_id']   ?? '');
        $title    = trim($body['title']    ?? '');
        $url      = trim($body['url']      ?? '') ?: null;
        $username = trim($body['username'] ?? '') ?: null;
        $notes    = trim($body['notes']    ?? '') ?: null;

        if (!$sysId) jsonErr('sys_id is required.');
        if (!$title) jsonErr('title is required.');

        // Verify ownership
        $stmt = $pdo->prepare("SELECT sys_id, password_enc FROM employee_credentials WHERE sys_id=? AND employee_sys_id=?");
        $stmt->execute([$sysId, $myId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) jsonErr('Not found.', 404);

        // Only update password if provided
        $enc = $row['password_enc'];
        if (isset($body['password']) && $body['password'] !== '') {
            $enc = encryptPassword($body['password']);
        }

        $pdo->prepare(
            "UPDATE employee_credentials
             SET title=?, url=?, username=?, password_enc=?, notes=?
             WHERE sys_id=? AND employee_sys_id=?"
        )->execute([$title, $url, $username, $enc, $notes, $sysId, $myId]);

        jsonOk(['message' => 'Credential updated.']);
    }

    // ── DELETE ────────────────────────────────────────────
    case 'delete': {
        $sysId = trim($body['sys_id'] ?? '');
        if (!$sysId) jsonErr('sys_id is required.');

        $stmt = $pdo->prepare(
            "DELETE FROM employee_credentials WHERE sys_id=? AND employee_sys_id=?"
        );
        $stmt->execute([$sysId, $myId]);
        if ($stmt->rowCount() === 0) jsonErr('Not found.', 404);

        jsonOk(['message' => 'Credential deleted.']);
    }

    default:
        jsonErr("Unknown action: $action");
}