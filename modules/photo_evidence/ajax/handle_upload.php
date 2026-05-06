<?php
/**
 * Photo Evidence Module — Upload handler
 * ---------------------------------------
 * Receives a multipart POST from upload.php containing:
 *   project_id    int
 *   folder_id     int
 *   notes         string (optional)
 *   latitude      float  (optional, blank for unverified path)
 *   longitude     float  (optional)
 *   captured_at   string YYYY-MM-DD HH:MM:SS UTC (optional)
 *   is_verified   '1' or '0'
 *   csrf_token    string
 *   photo         file
 *
 * Behaviour:
 *   1. Validate session, CSRF, project membership and folder.
 *   2. Save the original file under
 *        /uploads/photo_evidence/{client}/{project}/{folder}/orig_{rand}.{ext}
 *   3. If unverified, attempt to read EXIF GPS + timestamp.
 *   4. Burn watermark and save as wm_{rand}.{ext} in the same folder.
 *   5. Insert DB row.
 *   6. Return JSON describing the new photo (or an error).
 */

// HOST BOOTSTRAP (provided by host app).
// require_once __DIR__ . '/../../../includes/auth.php';
// require_once __DIR__ . '/../../../includes/db.php';

require_once __DIR__ . '/../includes/db_schema.php';
require_once __DIR__ . '/../includes/watermark.php';

if (session_status() === PHP_SESSION_NONE) { session_start(); }

header('Content-Type: application/json; charset=utf-8');

function pe_fail($msg, $code = 400) {
    http_response_code($code);
    echo json_encode(array('ok' => false, 'error' => $msg));
    exit;
}

// ---- Auth + CSRF ----------------------------------------------------
if (!pe_current_user_id())                    { pe_fail('Not authenticated.', 401); }
if ($_SERVER['REQUEST_METHOD'] !== 'POST')    { pe_fail('Method not allowed.', 405); }

$csrf       = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '';
$expected   = isset($_SESSION['pe_csrf'])  ? (string) $_SESSION['pe_csrf'] : '';
if ($expected === '' || !hash_equals($expected, $csrf)) {
    pe_fail('Invalid CSRF token.', 403);
}

// ---- Inputs ---------------------------------------------------------
$client_id  = pe_current_client_id();
$user_id    = pe_current_user_id();
$user_name  = pe_current_user_name();

$project_id = isset($_POST['project_id']) ? (int) $_POST['project_id'] : 0;
$folder_id  = isset($_POST['folder_id'])  ? (int) $_POST['folder_id']  : 0;
$notes      = isset($_POST['notes'])      ? trim((string) $_POST['notes']) : '';
$latitude   = isset($_POST['latitude'])    && $_POST['latitude']    !== '' ? (float) $_POST['latitude']  : null;
$longitude  = isset($_POST['longitude'])   && $_POST['longitude']   !== '' ? (float) $_POST['longitude'] : null;
$capturedAt = isset($_POST['captured_at']) ? trim((string) $_POST['captured_at']) : '';
$verified   = !empty($_POST['is_verified']) && $_POST['is_verified'] === '1';

if (!$project_id || !pe_user_can_access_project($user_id, $project_id)) {
    pe_fail('Not authorised for this project.', 403);
}
if (!pe_get_project($db, $project_id, $client_id)) {
    pe_fail('Project not found.', 404);
}
if (!$folder_id) {
    pe_fail('Folder is required.');
}
$folder = pe_get_folder($db, $folder_id, $client_id);
if (!$folder || (int) $folder['project_id'] !== $project_id) {
    pe_fail('Folder not found in this project.', 404);
}

// ---- File checks ----------------------------------------------------
if (empty($_FILES['photo']) || !is_uploaded_file($_FILES['photo']['tmp_name'])) {
    pe_fail('No photo uploaded.');
}
$file = $_FILES['photo'];
if ($file['error'] !== UPLOAD_ERR_OK) {
    pe_fail('Upload failed (error ' . $file['error'] . ').');
}

// 25MB hard cap to keep memory under control during GD work.
$maxBytes = 25 * 1024 * 1024;
if ($file['size'] > $maxBytes) { pe_fail('File too large (max 25 MB).'); }

$tmp  = $file['tmp_name'];
$info = @getimagesize($tmp);
if (!$info) { pe_fail('Uploaded file is not a recognised image.'); }

$mime = $info['mime'];
$allowed = array('image/jpeg', 'image/png', 'image/webp');
if (!in_array($mime, $allowed, true)) {
    pe_fail('Unsupported image format.');
}

$extMap  = array('image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp');
$ext     = $extMap[$mime];

// ---- Save original --------------------------------------------------
$dir = pe_storage_path($client_id, $project_id, $folder_id, true);
if (!is_dir($dir) || !is_writable($dir)) {
    pe_fail('Storage location is not writable.', 500);
}

$rand     = bin2hex(random_bytes(8));
$origName = 'orig_' . $rand . '.' . $ext;
$wmName   = 'wm_'   . $rand . '.' . $ext;
$origPath = $dir . '/' . $origName;
$wmPath   = $dir . '/' . $wmName;

if (!move_uploaded_file($tmp, $origPath)) {
    pe_fail('Could not store the uploaded file.', 500);
}

// ---- Unverified path: pull GPS + timestamp from EXIF ---------------
if (!$verified) {
    $exif = pe_extract_exif_metadata($origPath);
    if ($latitude  === null && $exif['latitude']  !== null) { $latitude  = (float) $exif['latitude'];  }
    if ($longitude === null && $exif['longitude'] !== null) { $longitude = (float) $exif['longitude']; }
    if ($capturedAt === '' && !empty($exif['captured_at']))  { $capturedAt = $exif['captured_at']; }
}

// Default captured_at to "now UTC" when unknown.
if ($capturedAt === '') {
    $capturedAt = gmdate('Y-m-d H:i:s');
}

// ---- Compose watermark text ----------------------------------------
$projectRow = pe_get_project($db, $project_id, $client_id);
$projectLabel = (string) $projectRow['name'];
if (!empty($projectRow['reference'])) {
    $projectLabel .= ' (' . $projectRow['reference'] . ')';
}

$gpsLine = ($latitude !== null && $longitude !== null)
    ? 'GPS: ' . number_format($latitude, 6, '.', '') . ', ' . number_format($longitude, 6, '.', '')
    : 'GPS: not available';

$lines = array(
    $capturedAt . ' UTC',
    $gpsLine,
    'Project: ' . $projectLabel,
    'Operative: ' . $user_name,
);
if (!$verified) {
    $lines[] = 'UNVERIFIED — gallery upload';
}

// ---- Burn watermark -------------------------------------------------
if (!pe_burn_watermark($origPath, $wmPath, $lines)) {
    // Don't leave a stray original behind if we can't process it.
    @unlink($origPath);
    pe_fail('Could not generate watermarked image.', 500);
}

// ---- Insert DB row --------------------------------------------------
try {
    $newId = pe_insert_photo($db, array(
        'folder_id'            => $folder_id,
        'project_id'           => $project_id,
        'client_id'            => $client_id,
        'user_id'              => $user_id,
        'user_name'            => $user_name,
        'filename_original'    => $origName,
        'filename_watermarked' => $wmName,
        'notes'                => $notes !== '' ? $notes : null,
        'latitude'             => $latitude,
        'longitude'            => $longitude,
        'captured_at'          => $capturedAt,
        'is_verified'          => $verified ? 1 : 0,
    ));
} catch (Exception $e) {
    @unlink($origPath);
    @unlink($wmPath);
    pe_fail('Database error: ' . $e->getMessage(), 500);
}

echo json_encode(array(
    'ok'   => true,
    'id'   => (int) $newId,
    'url'  => pe_storage_url($client_id, $project_id, $folder_id, $wmName),
    'is_verified' => $verified ? 1 : 0,
));
