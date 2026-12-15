/* =====================================================================
 * SmartCampus K-12 — main.js
 * Tier detection · nav · connection badge
 * PR-2 search and PR-3 floating button are loaded as separate modules.
 * ===================================================================== */
(function () {
    'use strict';

    var root = document.documentElement;

    // ---------- Tier detection (Part 2) ----------
    function detectTier() {
        var conn = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
        if (conn && (conn.saveData || /^(slow-2g|2g)$/.test(conn.effectiveType || ''))) {
            return 'static';
        }
        try {
            var c = document.createElement('canvas');
            var gl = c.getContext('webgl') || c.getContext('experimental-webgl');
            if (!gl) return 'css-only';
        } catch (e) { return 'css-only'; }
        return 'webgl';
    }
    function applyTier(tier) {
        if (tier === 'static' || tier === 'css-only') {
            root.classList.add('tier-static');
        }
    }
    applyTier(detectTier());

    // The reading-help toggles were removed: clear what earlier visits saved.
    try {
        ['a11y_hc', 'a11y_dys', 'a11y_large'].forEach(function (key) { localStorage.removeItem(key); });
    } catch (e) {}

    // ---------- Connection badge ----------
    var connBadge = document.getElementById('connBadge');
    function updateConn() {
        if (!connBadge) return;
        if (navigator.onLine) {
            connBadge.setAttribute('data-state', 'online');
            connBadge.innerHTML = '<span class="dot"></span>Online';
        } else {
            connBadge.setAttribute('data-state', 'offline');
            connBadge.innerHTML = '<span class="dot"></span>Offline — saved locally';
        }
    }
    if (connBadge) {
        updateConn();
        window.addEventListener('online', updateConn);
        window.addEventListener('offline', updateConn);
    }

    // ---------- Enrollment form: hidden until a link asks for it ----------
    var FORM_IDS = ['admissions', 'enroll-form'];
    function showForm(id) {
        if (FORM_IDS.indexOf(id) === -1 || !root.classList.contains('form-hidden')) return;
        root.classList.remove('form-hidden');
        // Move keyboard and screen-reader focus to the form's heading.
        var heading = document.querySelector('#admissions h2');
        if (heading) heading.focus({ preventScroll: true });
    }
    window.addEventListener('hashchange', function () {
        var id = location.hash.slice(1);
        showForm(id);
        var t = document.getElementById(id);
        if (t && FORM_IDS.indexOf(id) !== -1) t.scrollIntoView({ block: 'start' });
    });

    // ---------- Smooth scroll for nav links ----------
    document.querySelectorAll('a[href^="#"]').forEach(function (a) {
        a.addEventListener('click', function (e) {
            var id = a.getAttribute('href').slice(1);
            var t = document.getElementById(id);
            showForm(id);
            if (t) {
                e.preventDefault();
                t.scrollIntoView({ behavior: 'smooth', block: 'start' });
                if (history.replaceState) history.replaceState(null, '', '#' + id);
            }
        });
    });

    // ---------- Active nav link via IntersectionObserver ----------
    var navLinks = document.querySelectorAll('.top-nav__link');
    var map = {};
    navLinks.forEach(function (a) {
        var id = a.getAttribute('href').slice(1);
        var t = document.getElementById(id);
        if (t) map[id] = a;
    });
    if (Object.keys(map).length && 'IntersectionObserver' in window) {
        var navIo = new IntersectionObserver(function (entries) {
            entries.forEach(function (e) {
                var a = map[e.target.id];
                if (!a) return;
                if (e.isIntersecting) {
                    navLinks.forEach(function (l) { l.classList.remove('is-active'); });
                    a.classList.add('is-active');
                }
            });
        }, { rootMargin: '-40% 0px -55% 0px' });
        Object.keys(map).forEach(function (id) { navIo.observe(document.getElementById(id)); });
    }
})();

// --- PWA service worker (offline copy of the homepage) ---
if ('serviceWorker' in navigator) {
  window.addEventListener('load', function () {
    navigator.serviceWorker.register('/pwabuilder-sw.js').catch(function () {
      // Offline support is optional; the site works without it.
    });
  });
}
