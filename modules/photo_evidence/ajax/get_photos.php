<?php
/**
 * Photo Evidence Module — Photo list (JSON)
 * ------------------------------------------
 * Returns photos for the gallery + map views as JSON.
 *
 * GET parameters:
 *   project_id  int    required
 *   folder_id   int    optional
 *   user_id     int    optional
 *   date_from   date   optional, YYYY-MM-DD
 *   date_to     date   optional, YYYY-MM-DD
 *
 * Output:
 *   { ok: true, photos: [ {id, url, ... }, ... ] }
 */

// HOST BOOTSTRAP (provided by host app).
// require_once __DIR__ . '/../../../includes/auth.php';
// require_once __DIR__ . '/../../../includes/db.php';

require_once __DIR__ . '/../includes/db_schema.php';

if (session_status() === PHP_SESSION_NONE) { session_start(); }

header('Content-Type: application/json; charset=utf-8');

if (!pe_current_user_id()) {
    http_response_code(401);
    echo json_encode(array('ok' => false, 'error' => 'Not authenticated.'));
    exit;
}

$client_id  = pe_current_client_id();
$user_id    = pe_current_user_id();
$project_id = isset($_GET['project_id']) ? (int) $_GET['project_id'] : 0;

if (!$project_id || !pe_user_can_access_project($user_id, $project_id)) {
    http_response_code(403);
    echo json_encode(array('ok' => false, 'error' => 'Not authorised for this project.'));
    exit;
}

$filters = array();
if (!empty($_GET['folder_id'])) { $filters['folder_id'] = (int) $_GET['folder_id']; }
if (!empty($_GET['user_id']))   { $filters['user_id']   = (int) $_GET['user_id']; }

if (!empty($_GET['date_from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date_from'])) {
    $filters['date_from'] = $_GET['date_from'];
}
if (!empty($_GET['date_to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date_to'])) {
    $filters['date_to'] = $_GET['date_to'];
}

$rows = pe_list_photos($db, $client_id, $project_id, $filters);

$out = array();
foreach ($rows as $r) {
    $out[] = array(
        'id'          => (int) $r['id'],
        'folder_id'   => (int) $r['folder_id'],
        'project_id'  => (int) $r['project_id'],
        'user_id'     => (int) $r['user_id'],
        'user_name'   => (string) $r['user_name'],
        'notes'       => (string) ($r['notes'] ?? ''),
        'latitude'    => $r['latitude']  !== null ? (float) $r['latitude']  : null,
        'longitude'   => $r['longitude'] !== null ? (float) $r['longitude'] : null,
        'captured_at' => (string) ($r['captured_at'] ?: $r['created_at']),
        'is_verified' => (int) $r['is_verified'],
        'url'         => pe_storage_url(
                            $r['client_id'], $r['project_id'], $r['folder_id'],
                            $r['filename_watermarked']
                         ),
    );
}

echo json_encode(array('ok' => true, 'photos' => $out));
