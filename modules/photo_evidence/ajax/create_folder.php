<?php
/**
 * Photo Evidence Module — Create sub-folder (AJAX)
 * -------------------------------------------------
 * POST parameters:
 *   project_id  int    required
 *   label       str    required, 1-255 chars
 *   csrf_token  str    required
 *
 * Returns:
 *   { ok: true, folder: { id, label } }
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
$label      = isset($_POST['label']) ? trim((string) $_POST['label']) : '';

if ($project_id <= 0 || !pe_user_can_access_project($user_id, $project_id)) {
    pe_fail('Not authorised for this project.', 403);
}
if (!pe_get_project($db, $project_id, $client_id)) {
    pe_fail('Project not found.', 404);
}
if ($label === '' || mb_strlen($label) > 255) {
    pe_fail('Folder name is required (max 255 characters).');
}

$id = pe_create_folder($db, $client_id, $project_id, $label);
if (!$id) { pe_fail('Could not create folder.', 500); }

echo json_encode(array(
    'ok'     => true,
    'folder' => array('id' => $id, 'label' => $label),
));
