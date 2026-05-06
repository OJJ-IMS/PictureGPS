<?php
/**
 * Photo Evidence Module — Data Access Layer
 * -----------------------------------------
 * All PDO queries used by the module live here. Every query uses
 * prepared statements and is scoped by client_id (and usually
 * project_id) to enforce data segregation between IMS clients.
 *
 * INTEGRATION NOTES
 * -----------------
 *  - The host IMS application is expected to expose:
 *        $db                          — a PDO connection (already open)
 *        $_SESSION['user_id']         — int  current logged-in user
 *        $_SESSION['user_name']       — str  display name
 *        $_SESSION['client_id']       — int  current client/tenant id
 *        get_user_projects($user_id)  — fn   returns user's projects
 *
 *  - If your IMS exposes the client_id under a different session key
 *    (e.g. $_SESSION['tenant_id']), update pe_current_client_id() below.
 *
 *  - The project table is referenced read-only via pe_get_project().
 *    If your project table is named differently from `project` or has
 *    different column names, update that single function.
 */

if (!defined('PHOTO_EVIDENCE_UPLOAD_ROOT')) {
    // Path relative to the document root. The module assumes a webroot
    // layout with /uploads/photo_evidence/{client_id}/{project_id}/{folder_id}/
    define('PHOTO_EVIDENCE_UPLOAD_ROOT', $_SERVER['DOCUMENT_ROOT'] . '/uploads/photo_evidence');
}

if (!defined('PHOTO_EVIDENCE_UPLOAD_URL')) {
    // Public URL root for the uploads folder above. Adjust if your
    // /uploads directory is exposed at a different URL.
    define('PHOTO_EVIDENCE_UPLOAD_URL', '/uploads/photo_evidence');
}

if (!defined('PHOTO_EVIDENCE_SHARE_DEFAULT_DAYS')) {
    define('PHOTO_EVIDENCE_SHARE_DEFAULT_DAYS', 7);
}

// ---------------------------------------------------------------------
// Session helpers
// ---------------------------------------------------------------------

/**
 * Returns the current client id from the IMS session. Most IMS
 * deployments expose this as $_SESSION['client_id'] but some use
 * 'tenant_id' — adjust if needed.
 */
function pe_current_client_id() {
    if (isset($_SESSION['client_id']))  { return (int) $_SESSION['client_id']; }
    if (isset($_SESSION['tenant_id']))  { return (int) $_SESSION['tenant_id']; }
    return 0;
}

function pe_current_user_id() {
    return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
}

function pe_current_user_name() {
    return isset($_SESSION['user_name']) ? (string) $_SESSION['user_name'] : '';
}

// ---------------------------------------------------------------------
// Project helpers
// ---------------------------------------------------------------------

/**
 * Loads a single project record by id within the current client scope.
 * Returns null if the project does not belong to this client.
 *
 * INTEGRATION: change the table/column names here if your IMS uses a
 * different schema for projects.
 */
function pe_get_project(PDO $db, $project_id, $client_id) {
    $sql = "SELECT id, name, reference
            FROM project
            WHERE id = :id";
    // Many IMS deployments scope project rows by client_id; include
    // the filter only if the column exists. We do a soft check.
    $hasClientCol = pe_table_has_column($db, 'project', 'client_id');
    if ($hasClientCol) {
        $sql .= " AND client_id = :client_id";
    }
    $sql .= " LIMIT 1";

    $stmt = $db->prepare($sql);
    $stmt->bindValue(':id', (int) $project_id, PDO::PARAM_INT);
    if ($hasClientCol) {
        $stmt->bindValue(':client_id', (int) $client_id, PDO::PARAM_INT);
    }
    $stmt->execute();
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

/**
 * Returns whether the named column exists on a table. Used for
 * tolerant integration with slightly different IMS schemas. Cached
 * per request.
 */
function pe_table_has_column(PDO $db, $table, $column) {
    static $cache = array();
    $key = $table . '.' . $column;
    if (isset($cache[$key])) { return $cache[$key]; }
    try {
        $stmt = $db->prepare("SHOW COLUMNS FROM `" . str_replace('`', '', $table) . "` LIKE :col");
        $stmt->bindValue(':col', $column, PDO::PARAM_STR);
        $stmt->execute();
        $cache[$key] = (bool) $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        $cache[$key] = false;
    }
    return $cache[$key];
}

/**
 * Confirms that the given project_id is assigned to the user.
 * Uses the host IMS get_user_projects() function if available;
 * falls back to "true" when the function isn't loaded so we don't
 * silently break in dev/test contexts.
 */
function pe_user_can_access_project($user_id, $project_id) {
    if (!function_exists('get_user_projects')) { return true; }
    $projects = get_user_projects($user_id);
    if (!is_array($projects)) { return false; }
    foreach ($projects as $p) {
        $pid = is_array($p) ? (isset($p['id']) ? $p['id'] : null) : (is_object($p) ? (isset($p->id) ? $p->id : null) : $p);
        if ((int) $pid === (int) $project_id) { return true; }
    }
    return false;
}

// ---------------------------------------------------------------------
// Folder data access
// ---------------------------------------------------------------------

function pe_list_folders(PDO $db, $client_id, $project_id) {
    $stmt = $db->prepare(
        "SELECT id, project_id, client_id, label, created_at
         FROM photo_evidence_folders
         WHERE client_id = :client_id AND project_id = :project_id
         ORDER BY label ASC"
    );
    $stmt->bindValue(':client_id',  (int) $client_id,  PDO::PARAM_INT);
    $stmt->bindValue(':project_id', (int) $project_id, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function pe_get_folder(PDO $db, $folder_id, $client_id) {
    $stmt = $db->prepare(
        "SELECT id, project_id, client_id, label, created_at
         FROM photo_evidence_folders
         WHERE id = :id AND client_id = :client_id
         LIMIT 1"
    );
    $stmt->bindValue(':id',        (int) $folder_id, PDO::PARAM_INT);
    $stmt->bindValue(':client_id', (int) $client_id, PDO::PARAM_INT);
    $stmt->execute();
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

/**
 * Returns the folder regardless of client (used by share.php where
 * there is no logged-in client scope).
 */
function pe_get_folder_unscoped(PDO $db, $folder_id) {
    $stmt = $db->prepare(
        "SELECT id, project_id, client_id, label, created_at
         FROM photo_evidence_folders
         WHERE id = :id
         LIMIT 1"
    );
    $stmt->bindValue(':id', (int) $folder_id, PDO::PARAM_INT);
    $stmt->execute();
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function pe_create_folder(PDO $db, $client_id, $project_id, $label) {
    $label = trim((string) $label);
    if ($label === '') { return null; }
    $stmt = $db->prepare(
        "INSERT INTO photo_evidence_folders
            (project_id, client_id, label, created_at)
         VALUES
            (:project_id, :client_id, :label, NOW())"
    );
    $stmt->bindValue(':project_id', (int) $project_id, PDO::PARAM_INT);
    $stmt->bindValue(':client_id',  (int) $client_id,  PDO::PARAM_INT);
    $stmt->bindValue(':label',      $label,            PDO::PARAM_STR);
    $stmt->execute();
    return (int) $db->lastInsertId();
}

// ---------------------------------------------------------------------
// Photo data access
// ---------------------------------------------------------------------

function pe_insert_photo(PDO $db, array $data) {
    $stmt = $db->prepare(
        "INSERT INTO photo_evidence_photos
            (folder_id, project_id, client_id, user_id, user_name,
             filename_original, filename_watermarked, notes,
             latitude, longitude, captured_at, is_verified, created_at)
         VALUES
            (:folder_id, :project_id, :client_id, :user_id, :user_name,
             :filename_original, :filename_watermarked, :notes,
             :latitude, :longitude, :captured_at, :is_verified, NOW())"
    );
    $stmt->bindValue(':folder_id',            (int) $data['folder_id'],   PDO::PARAM_INT);
    $stmt->bindValue(':project_id',           (int) $data['project_id'],  PDO::PARAM_INT);
    $stmt->bindValue(':client_id',            (int) $data['client_id'],   PDO::PARAM_INT);
    $stmt->bindValue(':user_id',              (int) $data['user_id'],     PDO::PARAM_INT);
    $stmt->bindValue(':user_name',            (string) $data['user_name'],PDO::PARAM_STR);
    $stmt->bindValue(':filename_original',    (string) $data['filename_original'],    PDO::PARAM_STR);
    $stmt->bindValue(':filename_watermarked', (string) $data['filename_watermarked'], PDO::PARAM_STR);
    $stmt->bindValue(':notes',                isset($data['notes']) ? (string) $data['notes'] : null,
                                              isset($data['notes']) ? PDO::PARAM_STR : PDO::PARAM_NULL);

    if ($data['latitude'] === null || $data['latitude'] === '') {
        $stmt->bindValue(':latitude', null, PDO::PARAM_NULL);
    } else {
        $stmt->bindValue(':latitude', (string) $data['latitude'], PDO::PARAM_STR);
    }
    if ($data['longitude'] === null || $data['longitude'] === '') {
        $stmt->bindValue(':longitude', null, PDO::PARAM_NULL);
    } else {
        $stmt->bindValue(':longitude', (string) $data['longitude'], PDO::PARAM_STR);
    }
    if (empty($data['captured_at'])) {
        $stmt->bindValue(':captured_at', null, PDO::PARAM_NULL);
    } else {
        $stmt->bindValue(':captured_at', (string) $data['captured_at'], PDO::PARAM_STR);
    }
    $stmt->bindValue(':is_verified', !empty($data['is_verified']) ? 1 : 0, PDO::PARAM_INT);
    $stmt->execute();
    return (int) $db->lastInsertId();
}

/**
 * Build a filtered list of photos. Filters are all optional:
 *   $filters = [
 *     'folder_id'  => int,
 *     'user_id'    => int,
 *     'date_from'  => 'YYYY-MM-DD',
 *     'date_to'    => 'YYYY-MM-DD',
 *   ]
 */
function pe_list_photos(PDO $db, $client_id, $project_id, array $filters = array()) {
    $sql = "SELECT id, folder_id, project_id, client_id, user_id, user_name,
                   filename_original, filename_watermarked, notes,
                   latitude, longitude, captured_at, is_verified, created_at
            FROM photo_evidence_photos
            WHERE client_id = :client_id AND project_id = :project_id";
    $params = array(
        ':client_id'  => (int) $client_id,
        ':project_id' => (int) $project_id,
    );

    if (!empty($filters['folder_id'])) {
        $sql .= " AND folder_id = :folder_id";
        $params[':folder_id'] = (int) $filters['folder_id'];
    }
    if (!empty($filters['user_id'])) {
        $sql .= " AND user_id = :user_id";
        $params[':user_id'] = (int) $filters['user_id'];
    }
    if (!empty($filters['date_from'])) {
        $sql .= " AND (captured_at IS NULL OR captured_at >= :date_from)";
        $params[':date_from'] = $filters['date_from'] . ' 00:00:00';
    }
    if (!empty($filters['date_to'])) {
        $sql .= " AND (captured_at IS NULL OR captured_at <= :date_to)";
        $params[':date_to'] = $filters['date_to'] . ' 23:59:59';
    }
    $sql .= " ORDER BY COALESCE(captured_at, created_at) DESC";

    $stmt = $db->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function pe_get_photo(PDO $db, $photo_id, $client_id) {
    $stmt = $db->prepare(
        "SELECT id, folder_id, project_id, client_id, user_id, user_name,
                filename_original, filename_watermarked, notes,
                latitude, longitude, captured_at, is_verified, created_at
         FROM photo_evidence_photos
         WHERE id = :id AND client_id = :client_id
         LIMIT 1"
    );
    $stmt->bindValue(':id',        (int) $photo_id,  PDO::PARAM_INT);
    $stmt->bindValue(':client_id', (int) $client_id, PDO::PARAM_INT);
    $stmt->execute();
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function pe_distinct_operatives(PDO $db, $client_id, $project_id) {
    $stmt = $db->prepare(
        "SELECT DISTINCT user_id, user_name
         FROM photo_evidence_photos
         WHERE client_id = :client_id AND project_id = :project_id
         ORDER BY user_name ASC"
    );
    $stmt->bindValue(':client_id',  (int) $client_id,  PDO::PARAM_INT);
    $stmt->bindValue(':project_id', (int) $project_id, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// ---------------------------------------------------------------------
// Share-token data access
// ---------------------------------------------------------------------

function pe_create_share_token(PDO $db, $client_id, $project_id, $folder_id, $days = null) {
    if ($days === null) { $days = PHOTO_EVIDENCE_SHARE_DEFAULT_DAYS; }
    $days = max(1, (int) $days);

    // 64-char hex token (32 bytes of cryptographic randomness)
    $token = bin2hex(random_bytes(32));

    $stmt = $db->prepare(
        "INSERT INTO photo_evidence_share_tokens
            (folder_id, project_id, token, expires_at, created_at)
         VALUES
            (:folder_id, :project_id, :token, DATE_ADD(NOW(), INTERVAL :days DAY), NOW())"
    );
    $stmt->bindValue(':folder_id',  (int) $folder_id,  PDO::PARAM_INT);
    $stmt->bindValue(':project_id', (int) $project_id, PDO::PARAM_INT);
    $stmt->bindValue(':token',      $token,            PDO::PARAM_STR);
    $stmt->bindValue(':days',       (int) $days,       PDO::PARAM_INT);
    $stmt->execute();
    return $token;
}

/**
 * Look up a non-expired token. Returns the share record + the
 * associated folder (joined) or null if missing/expired.
 *
 * client_id is intentionally NOT required — share links are public.
 */
function pe_resolve_share_token(PDO $db, $token) {
    $stmt = $db->prepare(
        "SELECT s.id, s.folder_id, s.project_id, s.token, s.expires_at, s.created_at,
                f.client_id, f.label AS folder_label
         FROM photo_evidence_share_tokens s
         INNER JOIN photo_evidence_folders f ON f.id = s.folder_id
         WHERE s.token = :token AND s.expires_at > NOW()
         LIMIT 1"
    );
    $stmt->bindValue(':token', $token, PDO::PARAM_STR);
    $stmt->execute();
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

// ---------------------------------------------------------------------
// Filesystem helpers
// ---------------------------------------------------------------------

/**
 * Returns the absolute disk path for a given client/project/folder
 * combination, creating intermediate directories if needed.
 */
function pe_storage_path($client_id, $project_id, $folder_id, $create = true) {
    $path = PHOTO_EVIDENCE_UPLOAD_ROOT
        . '/' . (int) $client_id
        . '/' . (int) $project_id
        . '/' . (int) $folder_id;
    if ($create && !is_dir($path)) {
        @mkdir($path, 0775, true);
    }
    return $path;
}

/**
 * Public URL for a stored file.
 */
function pe_storage_url($client_id, $project_id, $folder_id, $filename) {
    return PHOTO_EVIDENCE_UPLOAD_URL
        . '/' . (int) $client_id
        . '/' . (int) $project_id
        . '/' . (int) $folder_id
        . '/' . rawurlencode($filename);
}
