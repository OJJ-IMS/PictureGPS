<?php
/**
 * Photo Evidence Module — Generate a share token (AJAX)
 * ------------------------------------------------------
 * POST parameters:
 *   project_id  int    required
 *   folder_id   int    required
 *   days        int    optional, 1..90, default 7
 *   csrf_token  str    required
 *
 * Returns:
 *   { ok: true, token: '<hex>', url: '/.../share.php?token=...', expires_at: '...' }
 */

// HOST BOOTSTRAP (provided by host app).
// require_once __DIR__ . '/../../../includes/auth.php';
// require_once __DIR__ . '/../../../includes/db.php';

require_once __DIR__ . '/../includes/db_schema.php';

if (session_status() === PHP_SESSION_NONE) { session_start(); }

header('Content-Type: application/json; charset=utf-8');

function pe_fail($msg, $code = 400) {
    http_response_code($code);
    echo json_encode(array('ok' => false, 'error' => $msg));
    exit;
}

if (!pe_current_user_id())                 { pe_fail('Not authenticated.', 401); }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { pe_fail('Method not allowed.', 405); }

$csrf     = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '';
$expected = isset($_SESSION['pe_csrf'])  ? (string) $_SESSION['pe_csrf'] : '';
if ($expected === '' || !hash_equals($expected, $csrf)) {
    pe_fail('Invalid CSRF token.', 403);
}

$client_id  = pe_current_client_id();
$user_id    = pe_current_user_id();

$project_id = isset($_POST['project_id']) ? (int) $_POST['project_id'] : 0;
$folder_id  = isset($_POST['folder_id'])  ? (int) $_POST['folder_id']  : 0;
$days       = isset($_POST['days'])       ? (int) $_POST['days']       : PHOTO_EVIDENCE_SHARE_DEFAULT_DAYS;
if ($days < 1)  { $days = 1;  }
if ($days > 90) { $days = 90; }

if (!pe_user_can_access_project($user_id, $project_id)) {
    pe_fail('Not authorised for this project.', 403);
}

$folder = pe_get_folder($db, $folder_id, $client_id);
if (!$folder || (int) $folder['project_id'] !== $project_id) {
    pe_fail('Folder not found in this project.', 404);
}

$token = pe_create_share_token($db, $client_id, $project_id, $folder_id, $days);

// Build the absolute URL for the public share page. Fall back to a
// relative one if the host can't be inferred.
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host   = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '';
// share.php sits next to this script's parent: ../share.php
$reqUri = isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '';
$base   = rtrim(dirname(dirname($reqUri)), '/'); // /modules/photo_evidence
$shareUrl = ($host !== '' ? $scheme . '://' . $host : '')
          . $base . '/share.php?token=' . $token;

echo json_encode(array(
    'ok'         => true,
    'token'      => $token,
    'url'        => $shareUrl,
    'expires_at' => gmdate('Y-m-d H:i:s', time() + ($days * 86400)),
));
