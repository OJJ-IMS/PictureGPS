<?php
/**
 * Photo Evidence Module — Gallery view
 * -------------------------------------
 * Grid of photos for a selected project, with filter controls for
 * folder, date range and operative. Each tile shows the watermarked
 * thumbnail, timestamp, operative name, notes snippet and a
 * verified/unverified badge. Tap a tile to open the full-size
 * lightbox.
 *
 * The page renders an empty grid + filter UI; photos are loaded
 * via AJAX from ajax/get_photos.php so filter changes don't reload
 * the page.
 *
 * INTEGRATION NOTES
 * -----------------
 *   - Wrap with your IMS header/footer if desired.
 *   - The "Generate PDF" and "Share link" buttons link straight to
 *     export_pdf.php and a small dialog that calls
 *     ajax/generate_share.php.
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

$projects = function_exists('get_user_projects') ? get_user_projects($user_id) : array();

$selected_project_id = isset($_GET['project_id']) ? (int) $_GET['project_id'] : 0;
$selected_project    = null;
$folders             = array();
$operatives          = array();
if ($selected_project_id && pe_user_can_access_project($user_id, $selected_project_id)) {
    $selected_project = pe_get_project($db, $selected_project_id, $client_id);
    $folders          = pe_list_folders($db, $client_id, $selected_project_id);
    $operatives       = pe_distinct_operatives($db, $client_id, $selected_project_id);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Photo Evidence — Gallery</title>
<link rel="stylesheet" href="assets/photo_evidence.css">
</head>
<body class="pe-page pe-page--gallery">

<header class="pe-header">
    <h1>Photo Evidence</h1>
    <nav class="pe-subnav">
        <a class="pe-tab" href="upload.php<?= $selected_project_id ? '?project_id=' . (int) $selected_project_id : '' ?>">Capture</a>
        <a class="pe-tab pe-tab--active" href="gallery.php<?= $selected_project_id ? '?project_id=' . (int) $selected_project_id : '' ?>">Gallery</a>
        <a class="pe-tab" href="map.php<?= $selected_project_id ? '?project_id=' . (int) $selected_project_id : '' ?>">Map</a>
    </nav>
</header>

<main class="pe-main">

    <form class="pe-filter-bar" id="pe-filters" method="get" action="gallery.php" autocomplete="off">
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
            <span class="pe-label">Operative</span>
            <select name="user_id" id="pe-filter-user">
                <option value="">All operatives</option>
                <?php foreach ($operatives as $op): ?>
                    <option value="<?= (int) $op['user_id'] ?>"><?= htmlspecialchars($op['user_name'], ENT_QUOTES, 'UTF-8') ?></option>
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

        <div class="pe-toolbar-actions">
            <a class="pe-btn pe-btn--ghost"
               id="pe-export-pdf"
               href="export_pdf.php?project_id=<?= (int) $selected_project_id ?>">Generate PDF</a>
            <button type="button" class="pe-btn pe-btn--ghost" id="pe-share-link">Share link…</button>
        </div>

        <?php endif; ?>
    </form>

    <?php if ($selected_project): ?>
        <div class="pe-project-meta">
            <strong><?= htmlspecialchars($selected_project['name'], ENT_QUOTES, 'UTF-8') ?></strong>
            <?php if (!empty($selected_project['reference'])): ?>
                <span class="pe-muted">Ref: <?= htmlspecialchars($selected_project['reference'], ENT_QUOTES, 'UTF-8') ?></span>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="pe-gallery-grid" id="pe-gallery-grid"
         data-project-id="<?= (int) $selected_project_id ?>">
        <?php if (!$selected_project_id): ?>
            <p class="pe-empty">Select a project to view photos.</p>
        <?php else: ?>
            <p class="pe-empty" id="pe-gallery-loading">Loading photos…</p>
        <?php endif; ?>
    </div>

    <!-- Lightbox -->
    <div class="pe-lightbox" id="pe-lightbox" aria-hidden="true">
        <div class="pe-lightbox__inner">
            <button type="button" class="pe-lightbox__close" id="pe-lightbox-close" aria-label="Close">&times;</button>
            <img class="pe-lightbox__img" id="pe-lightbox-img" alt="">
            <div class="pe-lightbox__meta" id="pe-lightbox-meta"></div>
        </div>
    </div>

    <!-- Share dialog -->
    <div class="pe-modal" id="pe-share-modal" aria-hidden="true">
        <div class="pe-modal__inner">
            <h2>Share read-only link</h2>
            <p>Generate a link valid for 7 days that gives anyone with the link
               read-only access to this folder's gallery and map.</p>
            <label class="pe-field">
                <span class="pe-label">Folder to share</span>
                <select id="pe-share-folder">
                    <?php foreach ($folders as $f): ?>
                        <option value="<?= (int) $f['id'] ?>"><?= htmlspecialchars($f['label'], ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button type="button" class="pe-btn pe-btn--primary" id="pe-share-create">Generate link</button>
            <div class="pe-share-result" id="pe-share-result"></div>
            <button type="button" class="pe-btn pe-btn--ghost" id="pe-share-close">Close</button>
        </div>
    </div>

</main>

<script>
    window.PE_CONFIG = {
        csrf:           <?= json_encode(pe_csrf_token()) ?>,
        ajaxBase:       'ajax/',
        currentProject: <?= (int) $selected_project_id ?>,
        mode:           'gallery'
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
