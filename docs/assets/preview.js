/* Photo Evidence Module — Preview-only JavaScript
 * Drives the static mockups: fakes GPS readout on the upload page,
 * renders gallery tiles + lightbox from PE_MOCK, and initialises a
 * Leaflet map with mock markers. None of this code runs against real
 * endpoints — it exists purely to give a visual feel for the module.
 */
(function () {
    'use strict';

    var $  = function (s, r) { return (r || document).querySelector(s); };
    var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

    function escapeHtml(s) {
        if (s == null) { return ''; }
        return String(s)
            .replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
            .replace(/"/g,'&quot;').replace(/'/g,'&#39;');
    }

    function watermarkLines(p) {
        var gps = (p.latitude != null && p.longitude != null)
            ? 'GPS: ' + p.latitude.toFixed(6) + ', ' + p.longitude.toFixed(6)
            : 'GPS: not available';
        var lines = [
            p.captured_at + ' UTC',
            gps,
            'Project: ' + window.PE_MOCK.project.name + ' (' + window.PE_MOCK.project.reference + ')',
            'Operative: ' + p.user_name
        ];
        if (!p.is_verified) { lines.push('UNVERIFIED — gallery upload'); }
        return lines.join('\n');
    }

    // ---- Upload page ------------------------------------------------
    function initUploadMock() {
        if (!document.body.classList.contains('pe-page--upload')) { return; }

        var readout = $('#pe-gps-readout');
        var submit  = $('#pe-submit');
        var feedback= $('#pe-feedback');
        var folder  = $('#pe-folder');
        var newRow  = $('#pe-new-folder-row');

        // Fake a GPS lock after a short pause.
        if (readout) {
            readout.textContent = 'Locating…';
            setTimeout(function () {
                readout.textContent = '51.508200, -0.105700  (±6m)';
            }, 700);
        }

        if (folder) {
            folder.addEventListener('change', function () {
                if (folder.value === '__new__') {
                    newRow && newRow.classList.remove('pe-field--hidden');
                } else {
                    newRow && newRow.classList.add('pe-field--hidden');
                }
            });
        }

        // Disabled state mimics the real app: only enables once a project,
        // a folder and a file are present. In the mockup, just enable
        // when a folder is chosen so users can click "Upload" to see
        // the success feedback.
        if (submit) {
            submit.disabled = false;
            $('#pe-upload-form').addEventListener('submit', function (ev) {
                ev.preventDefault();
                feedback.className = 'pe-feedback is-success';
                feedback.textContent = 'Photo uploaded. (mock — no file actually sent)';
            });
        }

        var camIn = $('#pe-camera-input');
        var galIn = $('#pe-gallery-input');
        var verIn = $('#pe-is-verified');
        if (camIn) { camIn.addEventListener('change', function () { verIn && (verIn.value = '1'); feedback.className='pe-feedback is-info'; feedback.textContent = 'Live capture selected — will upload as Verified.'; }); }
        if (galIn) { galIn.addEventListener('change', function () { verIn && (verIn.value = '0'); feedback.className='pe-feedback is-info'; feedback.textContent = 'Gallery upload selected — will be flagged as Unverified.'; }); }
    }

    // ---- Gallery / share grid --------------------------------------
    function renderTiles(target, photos) {
        if (!photos.length) {
            target.innerHTML = '<p class="pe-empty">No photos match the current filters.</p>';
            return;
        }
        target.innerHTML = photos.map(function (p) {
            var badge = p.is_verified
                ? '<span class="pe-badge pe-badge--verified">Verified</span>'
                : '<span class="pe-badge pe-badge--unverified">Unverified</span>';
            var snippet = (p.notes || '').slice(0, 120);
            var wm = escapeHtml(watermarkLines(p));
            return ''
                + '<div class="pe-tile" data-id="' + p.id + '">'
                +   '<div class="pe-tile__thumbwrap">'
                +     '<img class="pe-tile__thumb" src="' + escapeHtml(p.url) + '" alt="">'
                +     '<div class="pe-tile__wm">' + wm + '</div>'
                +   '</div>'
                +   '<div class="pe-tile__body">'
                +     '<div class="pe-tile__time">' + escapeHtml(p.captured_at) + ' UTC</div>'
                +     '<div class="pe-tile__op">'   + escapeHtml(p.user_name)   + '</div>'
                +     (snippet ? '<div class="pe-tile__notes">' + escapeHtml(snippet) + '</div>' : '')
                +     badge
                +   '</div>'
                + '</div>';
        }).join('');
        target._photos = photos;

        $$('.pe-tile', target).forEach(function (tile) {
            tile.addEventListener('click', function () {
                var id = parseInt(tile.getAttribute('data-id'), 10);
                openLightbox(target._photos.find(function (p) { return p.id === id; }));
            });
        });
    }

    function applyFilters(photos) {
        var folderSel = $('#pe-filter-folder');
        var userSel   = $('#pe-filter-user');
        var fromIn    = $('#pe-filter-from');
        var toIn      = $('#pe-filter-to');

        return photos.filter(function (p) {
            if (folderSel && folderSel.value && parseInt(folderSel.value, 10) !== p.folder_id) { return false; }
            if (userSel   && userSel.value   && p.user_name && window.PE_MOCK.operatives) {
                var op = window.PE_MOCK.operatives.find(function (o) { return o.id === parseInt(userSel.value, 10); });
                if (op && op.name !== p.user_name) { return false; }
            }
            if (fromIn && fromIn.value && p.captured_at < fromIn.value + ' 00:00:00') { return false; }
            if (toIn   && toIn.value   && p.captured_at > toIn.value   + ' 23:59:59') { return false; }
            return true;
        });
    }

    function initGalleryMock() {
        var grid = $('#pe-gallery-grid');
        if (!grid) { return; }
        if (!document.body.classList.contains('pe-page--gallery') &&
            !document.body.classList.contains('pe-page--share')) { return; }

        var photos = (window.PE_MOCK && window.PE_MOCK.photos) || [];

        function refresh() { renderTiles(grid, applyFilters(photos)); }
        refresh();

        var apply = $('#pe-apply-filters');
        if (apply) { apply.addEventListener('click', refresh); }

        initLightbox();
        initShareDialog();
    }

    // ---- Lightbox ---------------------------------------------------
    function initLightbox() {
        var lb = $('#pe-lightbox');
        var close = $('#pe-lightbox-close');
        if (!lb || !close) { return; }
        close.addEventListener('click', function () { lb.classList.remove('is-open'); });
        lb.addEventListener('click', function (ev) { if (ev.target === lb) { lb.classList.remove('is-open'); } });
    }
    function openLightbox(photo) {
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

    // ---- Share dialog (gallery only) -------------------------------
    function initShareDialog() {
        var openBtn = $('#pe-share-link');
        var modal = $('#pe-share-modal');
        if (!openBtn || !modal) { return; }
        var closeBtn = $('#pe-share-close');
        var createBtn= $('#pe-share-create');
        var resultEl = $('#pe-share-result');
        var folderSel= $('#pe-share-folder');

        openBtn.addEventListener('click', function () { resultEl.textContent=''; modal.classList.add('is-open'); });
        closeBtn.addEventListener('click', function () { modal.classList.remove('is-open'); });
        modal.addEventListener('click', function (ev) { if (ev.target === modal) { modal.classList.remove('is-open'); } });
        createBtn.addEventListener('click', function () {
            var f = folderSel.options[folderSel.selectedIndex].text;
            var fakeToken = 'a1b2c3d4e5f60718293a4b5c6d7e8f900a1b2c3d4e5f60718293a4b5c6d7e8f9';
            resultEl.innerHTML = '<a href="share.html" target="_blank" rel="noopener">share.html?token=' + fakeToken + '</a>'
                               + '<br><span class="pe-muted">Folder: ' + escapeHtml(f) + ' — expires in 7 days</span>';
        });
    }

    // ---- Map --------------------------------------------------------
    var _map = null, _markers = [];
    function initMapMock() {
        if (typeof L === 'undefined') { return; }
        var mapEl = $('#pe-map');
        if (!mapEl) { return; }
        if (!document.body.classList.contains('pe-page--map') &&
            !document.body.classList.contains('pe-page--share')) { return; }

        function build() {
            if (!_map) {
                _map = L.map(mapEl).setView([51.5082, -0.1057], 17);
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    maxZoom: 19,
                    attribution: '&copy; OpenStreetMap contributors'
                }).addTo(_map);
            }
            _markers.forEach(function (m) { _map.removeLayer(m); });
            _markers = [];

            var photos  = applyFilters((window.PE_MOCK && window.PE_MOCK.photos) || []);
            var bounds = [];
            photos.forEach(function (p) {
                if (p.latitude == null || p.longitude == null) { return; }
                var marker = L.marker([p.latitude, p.longitude]).addTo(_map);
                marker.bindPopup(
                    '<img class="pe-popup-thumb" src="' + escapeHtml(p.url) + '" alt="">'
                  + '<div class="pe-popup-meta">'
                  +   '<strong>' + escapeHtml(p.captured_at) + ' UTC</strong><br>'
                  +   escapeHtml(p.user_name) + '<br>'
                  +   (p.is_verified ? 'Verified' : 'Unverified')
                  +   (p.notes ? '<br>' + escapeHtml(p.notes) : '')
                  + '</div>',
                  { maxWidth: 200 }
                );
                _markers.push(marker);
                bounds.push([p.latitude, p.longitude]);
            });
            if (bounds.length) { _map.fitBounds(bounds, { padding: [40, 40], maxZoom: 18 }); }
            setTimeout(function () { _map.invalidateSize(); }, 50);
        }
        build();
        var apply = $('#pe-apply-filters');
        if (apply) { apply.addEventListener('click', build); }
    }

    // ---- Share view toggle -----------------------------------------
    function initShareToggleMock() {
        if (!document.body.classList.contains('pe-page--share')) { return; }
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
                if (v === 'map') { initMapMock(); }
            });
        });
    }

    function boot() {
        initUploadMock();
        initGalleryMock();
        initMapMock();
        initShareToggleMock();
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
