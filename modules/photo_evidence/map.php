<?php
/**
 * Photo Evidence Module — Map view
 * ---------------------------------
 * Plots all photos for the selected project on a Leaflet map.
 * Markers open a popup with the watermarked thumbnail, timestamp
 * and notes.
 *
 * Markers are loaded via AJAX from ajax/get_photos.php (same
 * endpoint as gallery.php) and clustered client-side.
 *
 * INTEGRATION NOTES
 * -----------------
 *   - Leaflet is loaded from a CDN (no API key required). If your
 *     IMS deployment forbids CDN loads, vendor leaflet.js + leaflet.css
 *     locally and update the asset URLs below.
 */

// IMS BOOTSTRAP (provided by host app, not this module).
// require_once __DIR__ . '/../../includes/auth.php';
// require_once __DIR__ . '/../../includes/db.php';

require_once __DIR__ . '/includes/db_schema.php';

if (session_status() === PHP_SESSION_NONE) { session_start(); }

if (!pe_current_user_id()) {
    http_response_code(401);
    echo 'Not authenticated. Please log in.';
    exit;
}

$client_id = pe_current_client_id();
$user_id   = pe_current_user_id();

$projects            = function_exists('get_user_projects') ? get_user_projects($user_id) : array();
$selected_project_id = isset($_GET['project_id']) ? (int) $_GET['project_id'] : 0;
$folders = array();
if ($selected_project_id && pe_user_can_access_project($user_id, $selected_project_id)) {
    $folders = pe_list_folders($db, $client_id, $selected_project_id);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Photo Evidence — Map</title>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
      integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
<link rel="stylesheet" href="assets/photo_evidence.css">
</head>
<body class="pe-page pe-page--map">

<header class="pe-header">
    <h1>Photo Evidence</h1>
    <nav class="pe-subnav">
        <a class="pe-tab" href="upload.php<?= $selected_project_id ? '?project_id=' . (int) $selected_project_id : '' ?>">Capture</a>
        <a class="pe-tab" href="gallery.php<?= $selected_project_id ? '?project_id=' . (int) $selected_project_id : '' ?>">Gallery</a>
        <a class="pe-tab pe-tab--active" href="map.php<?= $selected_project_id ? '?project_id=' . (int) $selected_project_id : '' ?>">Map</a>
    </nav>
</header>

<main class="pe-main pe-main--map">

    <form class="pe-filter-bar pe-filter-bar--map" id="pe-filters" method="get" action="map.php" autocomplete="off">
        <label class="pe-field">
            <span class="pe-label">Project</span>
            <select name="project_id" id="pe-filter-project" onchange="this.form.submit()">
                <option value="">— Select project —</option>
                <?php foreach ($projects as $p):
                    $pid   = is_array($p) ? $p['id']   : (is_object($p) ? $p->id   : null);
                    $pname = is_array($p) ? $p['name'] : (is_object($p) ? $p->name : '');
                ?>
                    <option value="<?= (int) $pid ?>" <?= (int) $pid === $selected_project_id ? 'selected' : '' ?>>
                        <?= htmlspecialchars($pname, ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <?php if ($selected_project_id): ?>
        <label class="pe-field">
            <span class="pe-label">Folder</span>
            <select name="folder_id" id="pe-filter-folder">
                <option value="">All folders</option>
                <?php foreach ($folders as $f): ?>
                    <option value="<?= (int) $f['id'] ?>"><?= htmlspecialchars($f['label'], ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="pe-field">
            <span class="pe-label">From</span>
            <input type="date" name="date_from" id="pe-filter-from">
        </label>
        <label class="pe-field">
            <span class="pe-label">To</span>
            <input type="date" name="date_to" id="pe-filter-to">
        </label>
        <button type="button" class="pe-btn pe-btn--secondary" id="pe-apply-filters">Apply</button>
        <?php endif; ?>
    </form>

    <div id="pe-map"
         class="pe-map"
         data-project-id="<?= (int) $selected_project_id ?>"></div>

    <?php if (!$selected_project_id): ?>
        <p class="pe-empty">Select a project to view its map.</p>
    <?php endif; ?>

</main>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
        integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script>
    window.PE_CONFIG = {
        csrf:           <?= json_encode(pe_csrf_token()) ?>,
        ajaxBase:       'ajax/',
        currentProject: <?= (int) $selected_project_id ?>,
        mode:           'map'
    };
</script>
<script src="assets/photo_evidence.js"></script>

</body>
</html>
<?php
function pe_csrf_token() {
    if (empty($_SESSION['pe_csrf'])) {
        $_SESSION['pe_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['pe_csrf'];
}
