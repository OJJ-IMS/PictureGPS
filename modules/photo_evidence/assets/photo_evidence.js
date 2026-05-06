/* =====================================================================
 * Photo Evidence Module — Frontend JavaScript
 * =====================================================================
 * Handles three modes determined by window.PE_CONFIG.mode (or page
 * structure when mode is absent):
 *   - upload:  capture flow, GPS read, verified vs gallery uploads
 *   - gallery: AJAX-loaded grid + lightbox + share dialog
 *   - map:     Leaflet map with markers + popups
 *   - share:   public read-only gallery + map (no AJAX needed; data
 *              is injected as window.PE_CONFIG.sharePhotos)
 *
 * Vanilla JS only — no framework dependency. Tested in evergreen
 * mobile browsers (Chrome Android, Safari iOS).
 * ===================================================================== */

(function () {
    'use strict';

    var CFG = window.PE_CONFIG || {};
    var $ = function (sel, root) { return (root || document).querySelector(sel); };
    var $$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };

    // ----------------------------------------------------------------
    // GPS utilities
    // ----------------------------------------------------------------

    var lastFix = { latitude: null, longitude: null, accuracy: null, ts: 0 };

    function watchGps(onUpdate, onError) {
        if (!('geolocation' in navigator)) {
            if (onError) { onError({ code: 0, message: 'Geolocation not supported.' }); }
            return null;
        }
        var opts = { enableHighAccuracy: true, maximumAge: 5000, timeout: 15000 };
        return navigator.geolocation.watchPosition(function (pos) {
            lastFix = {
                latitude:  pos.coords.latitude,
                longitude: pos.coords.longitude,
                accuracy:  pos.coords.accuracy,
                ts:        Date.now()
            };
            if (onUpdate) { onUpdate(lastFix); }
        }, function (err) {
            if (onError) { onError(err); }
        }, opts);
    }

    function getOneShotGps() {
        return new Promise(function (resolve, reject) {
            if (!('geolocation' in navigator)) {
                return reject(new Error('Geolocation not supported.'));
            }
            navigator.geolocation.getCurrentPosition(function (pos) {
                resolve({
                    latitude:  pos.coords.latitude,
                    longitude: pos.coords.longitude,
                    accuracy:  pos.coords.accuracy
                });
            }, function (err) {
                reject(err);
            }, { enableHighAccuracy: true, maximumAge: 0, timeout: 20000 });
        });
    }

    function fmtCoord(v) { return (v == null) ? '—' : v.toFixed(6); }

    // ----------------------------------------------------------------
    // Helpers
    // ----------------------------------------------------------------

    function escapeHtml(s) {
        if (s == null) { return ''; }
        return String(s)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function utcStamp() {
        var d = new Date();
        function pad(n) { return n < 10 ? '0' + n : '' + n; }
        return d.getUTCFullYear() + '-' + pad(d.getUTCMonth() + 1) + '-' + pad(d.getUTCDate())
             + ' ' + pad(d.getUTCHours()) + ':' + pad(d.getUTCMinutes()) + ':' + pad(d.getUTCSeconds());
    }

    function setFeedback(el, kind, msg) {
        if (!el) { return; }
        el.className = 'pe-feedback is-' + kind;
        el.textContent = msg;
    }

    // ----------------------------------------------------------------
    // Mode: upload
    // ----------------------------------------------------------------

    function initUpload() {
        var form          = $('#pe-upload-form');
        if (!form) { return; }

        var projectSel    = $('#pe-project');
        var folderSel     = $('#pe-folder');
        var newFolderRow  = $('#pe-new-folder-row');
        var newFolderName = $('#pe-new-folder-label');
        var createFolder  = $('#pe-create-folder');
        var camInput      = $('#pe-camera-input');
        var galInput      = $('#pe-gallery-input');
        var notes         = $('#pe-notes');
        var latIn         = $('#pe-lat');
        var lngIn         = $('#pe-lng');
        var capIn         = $('#pe-captured-at');
        var verIn         = $('#pe-is-verified');
        var submit        = $('#pe-submit');
        var feedback      = $('#pe-feedback');
        var gpsReadout    = $('#pe-gps-readout');

        var pendingSource = 'camera'; // 'camera' or 'gallery'

        // --- Reload folders on project change ------------------------
        projectSel.addEventListener('change', function () {
            var pid = projectSel.value;
            if (!pid) { return; }
            window.location.search = '?project_id=' + encodeURIComponent(pid);
        });

        // --- New folder UI -------------------------------------------
        folderSel.addEventListener('change', function () {
            if (folderSel.value === '__new__') {
                newFolderRow.classList.remove('pe-field--hidden');
                newFolderName.focus();
            } else {
                newFolderRow.classList.add('pe-field--hidden');
            }
            updateSubmitState();
        });

        createFolder.addEventListener('click', function () {
            var label = (newFolderName.value || '').trim();
            if (!label) { return; }
            var pid = projectSel.value;
            if (!pid) { setFeedback(feedback, 'error', 'Pick a project first.'); return; }

            var fd = new FormData();
            fd.append('csrf_token', CFG.csrf || '');
            fd.append('project_id', pid);
            fd.append('label', label);

            fetch(CFG.ajaxBase + 'create_folder.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (j) {
                    if (!j.ok) { setFeedback(feedback, 'error', j.error || 'Could not create folder.'); return; }
                    var opt = document.createElement('option');
                    opt.value = j.folder.id;
                    opt.textContent = j.folder.label;
                    folderSel.insertBefore(opt, folderSel.querySelector('option[value="__new__"]'));
                    folderSel.value = j.folder.id;
                    newFolderRow.classList.add('pe-field--hidden');
                    newFolderName.value = '';
                    setFeedback(feedback, 'success', 'Folder created.');
                    updateSubmitState();
                })
                .catch(function () { setFeedback(feedback, 'error', 'Network error creating folder.'); });
        });

        // --- GPS watch (continuous) ----------------------------------
        watchGps(function (fix) {
            gpsReadout.classList.remove('is-error');
            gpsReadout.textContent = fmtCoord(fix.latitude) + ', ' + fmtCoord(fix.longitude)
                                   + '  (±' + Math.round(fix.accuracy) + 'm)';
        }, function (err) {
            gpsReadout.classList.add('is-error');
            gpsReadout.textContent = 'GPS error: ' + (err.message || err.code);
        });

        // --- Pick source: camera vs gallery --------------------------
        camInput.addEventListener('change', function () {
            if (!camInput.files || !camInput.files[0]) { return; }
            galInput.value = '';
            pendingSource = 'camera';
            verIn.value = '1';
            updateSubmitState();
        });
        galInput.addEventListener('change', function () {
            if (!galInput.files || !galInput.files[0]) { return; }
            camInput.value = '';
            pendingSource = 'gallery';
            verIn.value = '0';
            setFeedback(feedback, 'info', 'This photo will be flagged as Unverified.');
            updateSubmitState();
        });

        function currentFile() {
            if (pendingSource === 'camera' && camInput.files && camInput.files[0]) {
                return camInput.files[0];
            }
            if (pendingSource === 'gallery' && galInput.files && galInput.files[0]) {
                return galInput.files[0];
            }
            return null;
        }

        function updateSubmitState() {
            var ok = !!projectSel.value
                  && !!folderSel.value && folderSel.value !== '__new__'
                  && !!currentFile();
            submit.disabled = !ok;
        }

        projectSel.addEventListener('change', updateSubmitState);

        // --- Submit --------------------------------------------------
        form.addEventListener('submit', function (ev) {
            ev.preventDefault();
            var file = currentFile();
            if (!file) { return; }

            submit.disabled = true;
            setFeedback(feedback, 'info', 'Uploading…');

            // For verified flow, capture a fresh GPS fix at submit time.
            var gpsPromise;
            if (pendingSource === 'camera') {
                gpsPromise = getOneShotGps()
                    .then(function (g) {
                        latIn.value = g.latitude.toFixed(7);
                        lngIn.value = g.longitude.toFixed(7);
                        capIn.value = utcStamp();
                    })
                    .catch(function () {
                        // Fall back to last watch fix if available.
                        if (lastFix.latitude != null) {
                            latIn.value = lastFix.latitude.toFixed(7);
                            lngIn.value = lastFix.longitude.toFixed(7);
                        } else {
                            latIn.value = '';
                            lngIn.value = '';
                        }
                        capIn.value = utcStamp();
                    });
            } else {
                latIn.value = '';
                lngIn.value = '';
                capIn.value = ''; // server will pull from EXIF or default
                gpsPromise = Promise.resolve();
            }

            gpsPromise.then(function () {
                var fd = new FormData();
                fd.append('csrf_token',  CFG.csrf || '');
                fd.append('project_id',  projectSel.value);
                fd.append('folder_id',   folderSel.value);
                fd.append('notes',       notes.value || '');
                fd.append('latitude',    latIn.value || '');
                fd.append('longitude',   lngIn.value || '');
                fd.append('captured_at', capIn.value || '');
                fd.append('is_verified', verIn.value);
                fd.append('photo',       file);

                return fetch(CFG.ajaxBase + 'handle_upload.php', {
                    method: 'POST', body: fd, credentials: 'same-origin'
                });
            })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (!j.ok) {
                    setFeedback(feedback, 'error', j.error || 'Upload failed.');
                    submit.disabled = false;
                    return;
                }
                setFeedback(feedback, 'success',
                    j.is_verified ? 'Photo uploaded.' : 'Photo uploaded (Unverified).');
                // Reset the file inputs and notes so the next capture is clean.
                camInput.value = '';
                galInput.value = '';
                notes.value = '';
                pendingSource = 'camera';
                verIn.value = '1';
                updateSubmitState();
            })
            .catch(function () {
                setFeedback(feedback, 'error', 'Network error during upload.');
                submit.disabled = false;
            });
        });

        updateSubmitState();
    }

    // ----------------------------------------------------------------
    // Mode: gallery
    // ----------------------------------------------------------------

    function initGallery() {
        var grid = $('#pe-gallery-grid');
        if (!grid) { return; }

        var pid = parseInt(grid.getAttribute('data-project-id'), 10) || 0;
        if (!pid && CFG.mode !== 'share') { return; }

        var folderSel = $('#pe-filter-folder');
        var userSel   = $('#pe-filter-user');
        var fromIn    = $('#pe-filter-from');
        var toIn      = $('#pe-filter-to');
        var apply     = $('#pe-apply-filters');

        if (apply) { apply.addEventListener('click', function () { loadAndRender(); }); }

        // Share mode: photos already provided in CFG.sharePhotos.
        if (CFG.mode === 'share') {
            renderTiles(CFG.sharePhotos || []);
            initShareViewToggle();
            initShareMap();
            initLightbox();
            return;
        }

        function loadAndRender() {
            var qs = new URLSearchParams();
            qs.set('project_id', pid);
            if (folderSel && folderSel.value) { qs.set('folder_id', folderSel.value); }
            if (userSel   && userSel.value)   { qs.set('user_id',   userSel.value); }
            if (fromIn    && fromIn.value)    { qs.set('date_from', fromIn.value); }
            if (toIn      && toIn.value)      { qs.set('date_to',   toIn.value); }

            grid.innerHTML = '<p class="pe-empty">Loading…</p>';

            fetch(CFG.ajaxBase + 'get_photos.php?' + qs.toString(), { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (j) {
                    if (!j.ok) { grid.innerHTML = '<p class="pe-empty">' + escapeHtml(j.error || 'Error.') + '</p>'; return; }
                    renderTiles(j.photos || []);
                    // Update PDF/share buttons with current filter set.
                    var pdf = $('#pe-export-pdf');
                    if (pdf) {
                        var purl = 'export_pdf.php?' + qs.toString();
                        pdf.setAttribute('href', purl);
                    }
                })
                .catch(function () {
                    grid.innerHTML = '<p class="pe-empty">Could not load photos.</p>';
                });
        }

        loadAndRender();

        initLightbox();
        initShareDialog(pid);
    }

    function renderTiles(photos) {
        var grid = $('#pe-gallery-grid');
        if (!grid) { return; }
        if (!photos.length) {
            grid.innerHTML = '<p class="pe-empty">No photos match the current filters.</p>';
            return;
        }
        var html = photos.map(function (p) {
            var badge = p.is_verified
                ? '<span class="pe-badge pe-badge--verified">Verified</span>'
                : '<span class="pe-badge pe-badge--unverified">Unverified</span>';
            var snippet = (p.notes || '').slice(0, 120);
            return ''
                + '<div class="pe-tile" data-id="' + p.id + '">'
                +   '<img class="pe-tile__thumb" src="' + escapeHtml(p.url) + '" alt="" loading="lazy">'
                +   '<div class="pe-tile__body">'
                +     '<div class="pe-tile__time">' + escapeHtml(p.captured_at) + ' UTC</div>'
                +     '<div class="pe-tile__op">'   + escapeHtml(p.user_name)   + '</div>'
                +     (snippet ? '<div class="pe-tile__notes">' + escapeHtml(snippet) + '</div>' : '')
                +     badge
                +   '</div>'
                + '</div>';
        }).join('');
        grid.innerHTML = html;

        // Cache photo data on the grid for the lightbox.
        grid._photos = photos;

        $$('.pe-tile', grid).forEach(function (tile) {
            tile.addEventListener('click', function () {
                var id = parseInt(tile.getAttribute('data-id'), 10);
                openLightboxById(id);
            });
        });
    }

    // ----------------------------------------------------------------
    // Lightbox
    // ----------------------------------------------------------------

    function initLightbox() {
        var lb    = $('#pe-lightbox');
        var close = $('#pe-lightbox-close');
        if (!lb || !close) { return; }
        close.addEventListener('click', function () { lb.classList.remove('is-open'); });
        lb.addEventListener('click', function (ev) {
            if (ev.target === lb) { lb.classList.remove('is-open'); }
        });
    }

    function openLightboxById(id) {
        var grid = $('#pe-gallery-grid');
        if (!grid || !grid._photos) { return; }
        var photo = grid._photos.find(function (p) { return p.id === id; });
        if (!photo) { return; }
        var lb   = $('#pe-lightbox');
        var img  = $('#pe-lightbox-img');
        var meta = $('#pe-lightbox-meta');
        img.src = photo.url;
        var bits = [
            photo.captured_at + ' UTC',
            photo.user_name,
            (photo.latitude != null && photo.longitude != null)
                ? 'GPS: ' + photo.latitude.toFixed(6) + ', ' + photo.longitude.toFixed(6)
                : 'GPS: not available',
            photo.is_verified ? 'Verified' : 'Unverified'
        ];
        if (photo.notes) { bits.push('Notes: ' + photo.notes); }
        meta.innerHTML = bits.map(escapeHtml).join(' &middot; ');
        lb.classList.add('is-open');
    }

    // ----------------------------------------------------------------
    // Share dialog (gallery view only, IMS-side)
    // ----------------------------------------------------------------

    function initShareDialog(projectId) {
        var openBtn  = $('#pe-share-link');
        var modal    = $('#pe-share-modal');
        var closeBtn = $('#pe-share-close');
        var createBtn= $('#pe-share-create');
        var folderSel= $('#pe-share-folder');
        var resultEl = $('#pe-share-result');
        if (!openBtn || !modal) { return; }

        openBtn.addEventListener('click', function () {
            resultEl.textContent = '';
            modal.classList.add('is-open');
        });
        closeBtn.addEventListener('click', function () { modal.classList.remove('is-open'); });
        modal.addEventListener('click', function (ev) {
            if (ev.target === modal) { modal.classList.remove('is-open'); }
        });

        createBtn.addEventListener('click', function () {
            var fid = folderSel.value;
            if (!fid) { resultEl.textContent = 'Pick a folder first.'; return; }

            var fd = new FormData();
            fd.append('csrf_token', CFG.csrf || '');
            fd.append('project_id', projectId);
            fd.append('folder_id',  fid);

            resultEl.textContent = 'Generating…';
            fetch(CFG.ajaxBase + 'generate_share.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (j) {
                    if (!j.ok) { resultEl.textContent = j.error || 'Could not generate link.'; return; }
                    resultEl.innerHTML = '<a href="' + escapeHtml(j.url) + '" target="_blank" rel="noopener">'
                                       + escapeHtml(j.url) + '</a>'
                                       + '<br><span class="pe-muted">Expires ' + escapeHtml(j.expires_at) + ' UTC</span>';
                })
                .catch(function () { resultEl.textContent = 'Network error.'; });
        });
    }

    // ----------------------------------------------------------------
    // Share view toggle (public share page)
    // ----------------------------------------------------------------

    function initShareViewToggle() {
        var galSec = $('#pe-share-gallery-section');
        var mapSec = $('#pe-share-map-section');
        if (!galSec || !mapSec) { return; }
        $$('[data-share-view]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                $$('[data-share-view]').forEach(function (b) { b.classList.remove('pe-tab--active'); });
                btn.classList.add('pe-tab--active');
                var v = btn.getAttribute('data-share-view');
                galSec.hidden = (v !== 'gallery');
                mapSec.hidden = (v !== 'map');
                if (v === 'map' && !mapSec._initialised) {
                    initLeafletMap(CFG.sharePhotos || []);
                    mapSec._initialised = true;
                }
            });
        });
    }

    function initShareMap() {
        // Map is created lazily on first toggle to map view.
    }

    // ----------------------------------------------------------------
    // Mode: map (logged-in)
    // ----------------------------------------------------------------

    function initMap() {
        var mapEl = $('#pe-map');
        if (!mapEl || CFG.mode !== 'map') { return; }
        var pid = parseInt(mapEl.getAttribute('data-project-id'), 10) || 0;
        if (!pid) { return; }

        var folderSel = $('#pe-filter-folder');
        var fromIn    = $('#pe-filter-from');
        var toIn      = $('#pe-filter-to');
        var apply     = $('#pe-apply-filters');

        function load() {
            var qs = new URLSearchParams();
            qs.set('project_id', pid);
            if (folderSel && folderSel.value) { qs.set('folder_id', folderSel.value); }
            if (fromIn && fromIn.value)       { qs.set('date_from', fromIn.value); }
            if (toIn   && toIn.value)         { qs.set('date_to',   toIn.value); }

            fetch(CFG.ajaxBase + 'get_photos.php?' + qs.toString(), { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (j) {
                    if (!j.ok) { return; }
                    initLeafletMap(j.photos || []);
                });
        }

        if (apply) { apply.addEventListener('click', load); }
        load();
    }

    var _peMap = null;
    var _peMarkers = [];

    function initLeafletMap(photos) {
        if (typeof L === 'undefined') { return; }
        var mapEl = $('#pe-map');
        if (!mapEl) { return; }

        if (!_peMap) {
            _peMap = L.map(mapEl).setView([0, 0], 2);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; OpenStreetMap contributors'
            }).addTo(_peMap);
        }

        // Clear existing markers
        _peMarkers.forEach(function (m) { _peMap.removeLayer(m); });
        _peMarkers = [];

        var bounds = [];
        photos.forEach(function (p) {
            if (p.latitude == null || p.longitude == null) { return; }
            var marker = L.marker([p.latitude, p.longitude]).addTo(_peMap);
            var popup = ''
                + '<img class="pe-popup-thumb" src="' + escapeHtml(p.url) + '" alt="">'
                + '<div class="pe-popup-meta">'
                +   '<strong>' + escapeHtml(p.captured_at) + ' UTC</strong><br>'
                +   escapeHtml(p.user_name) + '<br>'
                +   (p.is_verified ? 'Verified' : 'Unverified')
                +   (p.notes ? '<br>' + escapeHtml(p.notes) : '')
                + '</div>';
            marker.bindPopup(popup, { maxWidth: 200 });
            _peMarkers.push(marker);
            bounds.push([p.latitude, p.longitude]);
        });

        if (bounds.length) {
            _peMap.fitBounds(bounds, { padding: [40, 40], maxZoom: 17 });
        }
        // Leaflet sometimes needs a redraw after being injected in a hidden section.
        setTimeout(function () { _peMap.invalidateSize(); }, 50);
    }

    // ----------------------------------------------------------------
    // Bootstrap
    // ----------------------------------------------------------------

    function boot() {
        var mode = CFG.mode || (document.body.classList.contains('pe-page--upload')   ? 'upload'  :
                                document.body.classList.contains('pe-page--gallery')  ? 'gallery' :
                                document.body.classList.contains('pe-page--map')      ? 'map'     :
                                document.body.classList.contains('pe-page--share')    ? 'share'   : '');

        if (mode === 'upload') { initUpload(); }
        if (mode === 'gallery'){ initGallery(); }
        if (mode === 'map')    { initMap(); }
        if (mode === 'share')  { initGallery(); /* renders tiles + lightbox + map toggle */ }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }

})();
