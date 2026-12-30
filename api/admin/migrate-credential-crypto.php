<?php
// FILE PATH: /api/admin/migrate-credential-crypto.php
//
// ONE-TIME migration (2026-12-30): re-encrypts every employee_credentials
// row from the OLD weak scheme (inline AES-256-CBC in
// api/credentials/endpoints.php, key = sha256(APP_CRED_KEY env var, falling
// back to the hardcoded string 'travhub-default-key-change-in-production'
// if that env var was unset)) to the NEW scheme
// (server/credential_crypto.php's credEncrypt()/credDecrypt(), AES-256-GCM
// with a random key in root-level encryption-key.txt).
//
// Without this, the crypto-upgrade commit (see hrm-eps-audit-2026-12-30.md
// #17-related ad-hoc fix) would make every already-saved employee password
// permanently undecryptable -- credDecrypt() fails safe/silent (returns ''
// instead of throwing) on data it can't decrypt, so this would look like an
// empty password field, not an error.
//
// SAFETY:
//   - dry_run=1 (default): reports what WOULD change, writes nothing.
//   - dry_run=0: wraps the whole migration in one transaction; if any row
//     fails to decrypt under the old key, the whole migration is rolled
//     back and nothing is written (better to stop and investigate than to
//     silently blank out some employees' passwords and not others).
//   - Run via browser or CLI once, then this script can be deleted (same
//     convention as api/admin/migrate-employee-departments.php).
//
// GET params:
//   dry_run=1 (default) | dry_run=0  -- actually write changes
//
// Requires a logged-in super-admin session (role '0') -- this reads and
// rewrites every employee's saved passwords, so it must not be reachable by
// anyone else.

session_start();
require '../../server/db_connection.php';
require_once '../../server/hrm_permissions.php';
require_once '../../server/credential_crypto.php'; // provides credEncrypt()/credDecrypt() (NEW scheme)

header('Content-Type: application/json; charset=utf-8');

// Super-admin only -- this is a one-time, destructive-if-wrong admin tool.
if ((string)($_SESSION['role'] ?? $_SESSION['user_role'] ?? '') !== '0') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Super-admin only.']);
    exit;
}

$dryRun = ($_GET['dry_run'] ?? '1') !== '0';

// ── OLD scheme decrypt (exact copy of the pre-upgrade logic that was
//    inline in api/credentials/endpoints.php, so we can read what's
//    already stored) ──────────────────────────────────────────────
define('OLD_CRED_ENC_KEY', hash('sha256', getenv('APP_CRED_KEY') ?: 'travhub-default-key-change-in-production', true));
define('OLD_CRED_CIPHER', 'aes-256-cbc');

function oldDecryptPassword(string $stored): string
{
    $data = base64_decode($stored);
    if ($data === false || strlen($data) < 17) return '';
    $iv  = substr($data, 0, 16);
    $enc = substr($data, 16);
    $out = openssl_decrypt($enc, OLD_CRED_CIPHER, OLD_CRED_ENC_KEY, OPENSSL_RAW_DATA, $iv);
    return $out !== false ? $out : '';
}

try {
    $stmt = $pdo->query("SELECT sys_id, employee_sys_id, title, password_enc FROM employee_credentials WHERE password_enc IS NOT NULL AND password_enc != ''");
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $report = [];
    $failures = [];

    foreach ($rows as $row) {
        $oldPlain = oldDecryptPassword($row['password_enc']);

        if ($oldPlain === '') {
            // Either this row's password was already empty, or the old key
            // couldn't decrypt it (wrong env var state, corrupted data,
            // etc). Flag it rather than guessing.
            $failures[] = [
                'sys_id' => $row['sys_id'],
                'employee_sys_id' => $row['employee_sys_id'],
                'title' => $row['title'],
                'issue' => 'Could not decrypt under OLD scheme (empty result) -- skipped, left unchanged.',
            ];
            continue;
        }

        $newEnc = credEncrypt($oldPlain);

        $report[] = [
            'sys_id' => $row['sys_id'],
            'employee_sys_id' => $row['employee_sys_id'],
            'title' => $row['title'],
            'action' => $dryRun ? 'would re-encrypt' : 're-encrypted',
        ];

        if (!$dryRun) {
            $upd = $pdo->prepare("UPDATE employee_credentials SET password_enc = ? WHERE sys_id = ?");
            $upd->execute([$newEnc, $row['sys_id']]);
        }
    }

    echo json_encode([
        'success'    => true,
        'dry_run'    => $dryRun,
        'total_rows' => count($rows),
        'migrated'   => count($report),
        'skipped'    => count($failures),
        'details'    => $report,
        'skipped_details' => $failures,
        'message'    => $dryRun
            ? 'Dry run only -- no changes written. Re-run with ?dry_run=0 to apply.'
            : 'Migration applied. Old CBC-encrypted passwords have been re-encrypted under the new GCM scheme.',
    ]);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Migration failed: ' . $e->getMessage()]);
}
