<?php
/**
 * Photo Evidence Module — Capture & Upload screen
 * ------------------------------------------------
 * Mobile-first capture page. Renders a project picker, folder picker
 * (with inline "new folder" UI), the HTML5 camera input and the
 * gallery-upload alternative, plus the notes field.
 *
 * Client-side JavaScript:
 *   1. Reads device GPS via the Geolocation API on page load + on
 *      each capture.
 *   2. POSTs the photo + GPS + notes to ajax/handle_upload.php.
 *   3. Routes gallery uploads through a separate flow that flags
 *      the photo as unverified server-side.
 *
 * INTEGRATION NOTES
 * -----------------
 *   - The host application must include its session bootstrap and
 *     define $db (PDO) before this file runs. The require_once below
 *     pulls in only the module's data layer; the IMS bootstrap is
 *     left to the integrating dev team.
 *   - Drop a "Photo Evidence" link into your IMS top navigation that
 *     points at this file with ?project_id=NNN preselected, or load
 *     it standalone and let the user pick a project.
 *   - Wrap the markup below with your existing IMS header/footer
 *     includes if you want a consistent chrome.
 */

// IMS BOOTSTRAP (provided by host app, not this module).
// require_once __DIR__ . '/../../includes/auth.php';
// require_once __DIR__ . '/../../includes/db.php';

require_once __DIR__ . '/includes/db_schema.php';

if (session_status() === PHP_SESSION_NONE) { session_start(); }

// --- Auth gate (host IMS is expected to have already validated the
//     session — we only sanity-check we have a user). ---
if (!pe_current_user_id()) {
    http_response_code(401);
    echo 'Not authenticated. Please log in.';
    exit;
}

$client_id = pe_current_client_id();
$user_id   = pe_current_user_id();
$user_name = pe_current_user_name();

// --- Resolve user's projects for the dropdown. ---
$projects = function_exists('get_user_projects') ? get_user_projects($user_id) : array();

// --- Optional preselected project from query string. ---
$selected_project_id = isset($_GET['project_id']) ? (int) $_GET['project_id'] : 0;
$selected_project    = null;
if ($selected_project_id) {
    if (pe_user_can_access_project($user_id, $selected_project_id)) {
        $selected_project = pe_get_project($db, $selected_project_id, $client_id);
    }
}

$folders = $selected_project_id
    ? pe_list_folders($db, $client_id, $selected_project_id)
    : array();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Photo Evidence — Capture</title>
<link rel="stylesheet" href="assets/photo_evidence.css">
</head>
<body class="pe-page pe-page--upload">

<header class="pe-header">
    <h1>Photo Evidence</h1>
    <nav class="pe-subnav">
        <a class="pe-tab pe-tab--active" href="upload.php<?= $selected_project_id ? '?project_id=' . (int) $selected_project_id : '' ?>">Capture</a>
        <a class="pe-tab" href="gallery.php<?= $selected_project_id ? '?project_id=' . (int) $selected_project_id : '' ?>">Gallery</a>
        <a class="pe-tab" href="map.php<?= $selected_project_id ? '?project_id=' . (int) $selected_project_id : '' ?>">Map</a>
    </nav>
</header>

<main class="pe-main">

    <form id="pe-upload-form"
          class="pe-form"
          method="post"
          enctype="multipart/form-data"
          action="ajax/handle_upload.php">

        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(pe_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">

        <!-- Project -->
        <label class="pe-field">
            <span class="pe-label">Project</span>
            <select name="project_id" id="pe-project" required>
                <option value="">— Select project —</option>
                <?php foreach ($projects as $p):
                    $pid   = is_array($p) ? $p['id']         : (is_object($p) ? $p->id : null);
                    $pname = is_array($p) ? $p['name']       : (is_object($p) ? $p->name : '');
                    $pref  = is_array($p) ? (isset($p['reference']) ? $p['reference'] : '')
                                          : (is_object($p) ? (isset($p->reference) ? $p->reference : '') : '');
                ?>
                    <option value="<?= (int) $pid ?>" <?= (int) $pid === $selected_project_id ? 'selected' : '' ?>>
                        <?= htmlspecialchars($pname, ENT_QUOTES, 'UTF-8') ?><?= $pref ? ' (' . htmlspecialchars($pref, ENT_QUOTES, 'UTF-8') . ')' : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <!-- Folder picker -->
        <label class="pe-field">
            <span class="pe-label">Sub-folder</span>
            <select name="folder_id" id="pe-folder">
                <option value="">— Select folder —</option>
                <?php foreach ($folders as $f): ?>
                    <option value="<?= (int) $f['id'] ?>"><?= htmlspecialchars($f['label'], ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
                <option value="__new__">+ Create new folder…</option>
            </select>
        </label>

        <div id="pe-new-folder-row" class="pe-field pe-field--hidden">
            <span class="pe-label">New folder name</span>
            <div class="pe-inline">
                <input type="text" id="pe-new-folder-label" placeholder="e.g. Phase 1" maxlength="255">
                <button type="button" id="pe-create-folder" class="pe-btn pe-btn--secondary">Create</button>
            </div>
        </div>

        <!-- Capture (live camera) -->
        <label class="pe-field pe-field--capture">
            <span class="pe-label">Take photo (live camera)</span>
            <input type="file"
                   id="pe-camera-input"
                   name="photo"
                   accept="image/*"
                   capture="environment">
            <span class="pe-hint">Uses your device camera. GPS coordinates are recorded automatically.</span>
        </label>

        <!-- Gallery upload (unverified) -->
        <label class="pe-field pe-field--gallery">
            <span class="pe-label">Or upload existing photo</span>
            <input type="file" id="pe-gallery-input" accept="image/*">
            <span class="pe-hint pe-hint--warn">Photos uploaded from your gallery will be flagged <strong>Unverified</strong>.</span>
        </label>

        <!-- Notes -->
        <label class="pe-field">
            <span class="pe-label">Notes</span>
            <textarea name="notes" id="pe-notes" rows="4" placeholder="Optional notes about this photo"></textarea>
        </label>

        <!-- GPS / status display -->
        <div class="pe-field pe-gps-status" id="pe-gps-status">
            <span class="pe-label">GPS</span>
            <span class="pe-gps-readout" id="pe-gps-readout">Locating…</span>
        </div>

        <!-- Hidden GPS + verification fields populated by JS -->
        <input type="hidden" name="latitude"    id="pe-lat">
        <input type="hidden" name="longitude"   id="pe-lng">
        <input type="hidden" name="captured_at" id="pe-captured-at">
        <input type="hidden" name="is_verified" id="pe-is-verified" value="1">

        <button type="submit" class="pe-btn pe-btn--primary" id="pe-submit" disabled>Upload</button>

        <div id="pe-feedback" class="pe-feedback" role="status" aria-live="polite"></div>

    </form>

</main>

<script>
    // Pull a fresh CSRF token + module config into JS without inline interpolation traps.
    window.PE_CONFIG = {
        csrf:           <?= json_encode(pe_csrf_token()) ?>,
        ajaxBase:       'ajax/',
        currentProject: <?= (int) $selected_project_id ?>
    };
</script>
<script src="assets/photo_evidence.js"></script>

</body>
</html>
<?php

/**
 * CSRF helper. Stored in the existing IMS session.
 * Defined here (not in db_schema.php) so the include is purely
 * optional; ajax handlers redefine it locally if needed.
 */
function pe_csrf_token() {
    if (empty($_SESSION['pe_csrf'])) {
        $_SESSION['pe_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['pe_csrf'];
}
