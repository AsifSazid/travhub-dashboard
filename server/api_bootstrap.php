<?php
/**
 * api_bootstrap.php  —  Shared API header & error setup (HARDENING)
 * =================================================================
 * Drop-in replacement for the repeated block found at the top of the API files:
 *
 *     header('Content-Type: application/json');
 *     header('Access-Control-Allow-Origin: *');
 *     error_reporting(E_ALL);
 *     ini_set('display_errors', 1);
 *
 * Instead, each API file should do:
 *
 *     require_once __DIR__ . '/../../server/api_bootstrap.php';
 *
 * What this does:
 *   - Sets Content-Type: application/json
 *   - Restricts CORS to ALLOWED_ORIGINS from .env (no more wildcard *)
 *   - In production (APP_ENV=production): logs errors, hides them from output
 *   - In development: shows errors on screen
 *
 * It is intentionally lightweight and safe to require from any api/ file.
 */

require_once __DIR__ . '/env.php';

// ---- JSON content type ----
header('Content-Type: application/json');

// ---- CORS: restrict to known origins ----
$allowed = array_filter(array_map('trim', explode(',', (string)env('ALLOWED_ORIGINS', ''))));
$origin  = $_SERVER['HTTP_ORIGIN'] ?? '';

if ($origin !== '' && in_array($origin, $allowed, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
    header('Access-Control-Allow-Credentials: true');
} elseif (!empty($allowed)) {
    // Same-origin / server-to-server calls have no Origin header; that's fine.
    // For disallowed cross-origin requests we simply omit the ACAO header.
    header('Access-Control-Allow-Origin: ' . $allowed[0]);
    header('Vary: Origin');
}

header('Access-Control-Allow-Methods: GET, POST, PATCH, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Short-circuit CORS preflight
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// ---- Error handling by environment ----
if (env('APP_ENV', 'production') === 'development') {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL);       // still log everything
    ini_set('display_errors', '0'); // but never show errors in the JSON response
    ini_set('log_errors', '1');
}

/**
 * requireApiLogin() — Issue #5 (Part 1) fix, 2026-12-22.
 * -------------------------------------------------------
 * Most traveler-module API endpoints had NO session/auth check at all —
 * only delete-document.php / restore-document.php checked $_SESSION['role'].
 * Everything else (store, batch_create, check-duplicate, update*, doc_store,
 * extract-document, classify-document, commit-documents, move-document,
 * rename-document, traveler-links) was reachable by anyone who could hit
 * the URL, logged in or not.
 *
 * This is intentionally a SESSION/LOGIN check only — not role-based. It
 * does not restrict by role (admin-only endpoints like delete-document.php
 * keep their own separate role==='0' check on top of this). The only
 * requirement here is: a valid logged-in session must exist.
 *
 * Call this once, right after require_once-ing this file, in any
 * api/travelers/*.php endpoint that doesn't already have its own
 * (stricter) auth check.
 *
 * On failure: emits { success: false, message } as JSON with a 401
 * status and exits — callers should NOT catch this, it's meant to stop
 * execution immediately, same as the existing admin-only checks do.
 */
function requireApiLogin(): void {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    if (empty($_SESSION['user_id'])) {
        http_response_code(401);
        echo json_encode([
            'success' => false,
            'message' => 'আপনি লগইন নেই — এই অ্যাকশনের জন্য লগইন করা আবশ্যক।',
        ]);
        exit;
    }
}
