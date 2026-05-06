<?php
/**
 * Photo Evidence Module — Public shared view
 * -------------------------------------------
 * Renders a read-only gallery + map of a single folder for anyone
 * who has the share token. No IMS login is required.
 *
 * URL: share.php?token=<64-char-hex>
 *
 * Behaviour:
 *   - 404 if the token is missing or unknown.
 *   - 410 (Gone) if the token has expired.
 *   - Otherwise renders gallery + map of the folder. No upload,
 *     delete, or export controls are shown.
 *
 * INTEGRATION NOTES
 * -----------------
 *   - This is the only page in the module that does NOT require
 *     a logged-in IMS session. The host bootstrap should NOT enforce
 *     auth on this file. If your IMS routes everything through a
 *     central front-controller that always requires auth, expose
 *     this file at a separate URL (e.g. /share/photo_evidence.php)
 *     that bypasses the auth check.
 *   - The host app's $db PDO connection still needs to be available
 *     (for the token lookup). If your bootstrap couples auth + DB,
 *     split them so this file can require only the DB.
 */

// HOST BOOTSTRAP (DB only — no auth).
// require_once __DIR__ . '/../../includes/db.php';

require_once __DIR__ . '/includes/db_schema.php';

$token = isset($_GET['token']) ? trim((string) $_GET['token']) : '';

// Strict format check: 64 hex chars only.
if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
    http_response_code(404);
    echo 'Share link not found.';
    exit;
}

$share = pe_resolve_share_token($db, $token);
if (!$share) {
    // Could be expired or never existed. Distinguish if you'd like —
    // here we just say "expired or invalid" to avoid token-probing.
    http_response_code(410);
    echo 'This share link has expired or is no longer valid.';
    exit;
}

// Folder + project for header display.
$folder = pe_get_folder_unscoped($db, $share['folder_id']);
if (!$folder) {
    http_response_code(404);
    echo 'Folder not found.';
    exit;
}

$project = pe_get_project($db, $folder['project_id'], $folder['client_id']);

$photos = pe_list_photos(
    $db,
    $folder['client_id'],
    $folder['project_id'],
    array('folder_id' => $folder['id'])
);

// Build a JSON payload for the JS (gallery + map both populated
// from the same data, no further AJAX needed in shared mode).
$payload = array();
foreach ($photos as $p) {
    $payload[] = array(
        'id'          => (int) $p['id'],
        'folder_id'   => (int) $p['folder_id'],
        'user_name'   => (string) $p['user_name'],
        'notes'       => (string) ($p['notes'] ?? ''),
        'latitude'    => $p['latitude']  !== null ? (float) $p['latitude']  : null,
        'longitude'   => $p['longitude'] !== null ? (float) $p['longitude'] : null,
        'captured_at' => (string) ($p['captured_at'] ?: $p['created_at']),
        'is_verified' => (int) $p['is_verified'],
        'url'         => pe_storage_url(
                            $p['client_id'], $p['project_id'], $p['folder_id'],
                            $p['filename_watermarked']
                         ),
    );
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Shared Photo Evidence</title>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
      integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
<link rel="stylesheet" href="assets/photo_evidence.css">
</head>
<body class="pe-page pe-page--share">

<header class="pe-header pe-header--share">
    <h1>Photo Evidence (read-only)</h1>
    <p class="pe-share-meta">
        <?php if ($project): ?>
            <strong><?= htmlspecialchars($project['name'], ENT_QUOTES, 'UTF-8') ?></strong>
            <?php if (!empty($project['reference'])): ?>
                — Ref <?= htmlspecialchars($project['reference'], ENT_QUOTES, 'UTF-8') ?>
            <?php endif; ?>
            —
        <?php endif; ?>
        Folder: <?= htmlspecialchars($folder['label'], ENT_QUOTES, 'UTF-8') ?>
        <span class="pe-muted">(link expires <?= htmlspecialchars(substr($share['expires_at'], 0, 16), ENT_QUOTES, 'UTF-8') ?>)</span>
    </p>
    <nav class="pe-subnav">
        <button type="button" class="pe-tab pe-tab--active" data-share-view="gallery">Gallery</button>
        <button type="button" class="pe-tab" data-share-view="map">Map</button>
    </nav>
</header>

<main class="pe-main">

    <section id="pe-share-gallery-section">
        <div class="pe-gallery-grid" id="pe-gallery-grid"></div>
    </section>

    <section id="pe-share-map-section" hidden>
        <div id="pe-map" class="pe-map"></div>
    </section>

    <!-- Lightbox -->
    <div class="pe-lightbox" id="pe-lightbox" aria-hidden="true">
        <div class="pe-lightbox__inner">
            <button type="button" class="pe-lightbox__close" id="pe-lightbox-close" aria-label="Close">&times;</button>
            <img class="pe-lightbox__img" id="pe-lightbox-img" alt="">
            <div class="pe-lightbox__meta" id="pe-lightbox-meta"></div>
        </div>
    </div>
</main>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
        integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script>
    window.PE_CONFIG = {
        mode:      'share',
        sharePhotos: <?= json_encode($payload) ?>
    };
</script>
<script src="assets/photo_evidence.js"></script>
</body>
</html>
