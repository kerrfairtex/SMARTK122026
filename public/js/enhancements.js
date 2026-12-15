/* =====================================================================
 * SmartCampus K-12 — enhancements.js
 * Page-level enhancements: count-up, floating contact, search, clock,
 * wizard submit. Spec Part 3 §3 (count-up), PR-2 (search), PR-3
 * (floating contact), hero clock.
 * ===================================================================== */
(function () {
    'use strict';

    // ---------- Count-up (Part 3 §3 + §2) ----------
    if ('IntersectionObserver' in window) {
        var counterIo = new IntersectionObserver(function (entries) {
            entries.forEach(function (e) {
                if (e.isIntersecting) {
                    animateCount(e.target);
                    counterIo.unobserve(e.target);
                }
            });
        }, { threshold: 0.4 });
        document.querySelectorAll('.counter__number[data-target]').forEach(function (el) { counterIo.observe(el); });
    } else {
        document.querySelectorAll('.counter__number[data-target]').forEach(animateCount);
    }
    function animateCount(el) {
        var target = parseInt(el.getAttribute('data-target'), 10);
        if (!target) return;
        var dur = Math.min(1200, 700 + Math.log10(Math.max(10, target)) * 200);
        var t0 = performance.now();
        function step(now) {
            var t = Math.min(1, (now - t0) / dur);
            var eased = 1 - Math.pow(1 - t, 3);
            el.textContent = Math.floor(eased * target).toLocaleString('en-PH');
            if (t < 1) requestAnimationFrame(step);
            else el.textContent = target.toLocaleString('en-PH');
        }
        requestAnimationFrame(step);
    }

    // ---------- Floating contact (PR-3, removed in v1.7 - the personal
    // phone number was here, and the design now uses the contact section
    // routing table for all enquiries) ----------
    // The block below is a no-op; the elements no longer exist in the
    // DOM but the JS stays safe in case of cached pages.
    var fcLaunch = document.getElementById('fcLaunch');
    var fcContact = document.getElementById('floatContact');
    if (fcLaunch && fcContact) {
        function openFc() { fcContact.classList.add('open'); fcLaunch.setAttribute('aria-expanded', 'true'); }
        function closeFc() { fcContact.classList.remove('open'); fcLaunch.setAttribute('aria-expanded', 'false'); }
        function toggleFc() { fcContact.classList.contains('open') ? closeFc() : openFc(); }
        fcLaunch.addEventListener('click', function (e) { e.stopPropagation(); toggleFc(); });
        document.addEventListener('click', function (e) {
            if (fcContact.classList.contains('open') && !fcContact.contains(e.target)) closeFc();
        });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeFc(); });
    }

    // ---------- Search (PR-2, preserved) ----------
    var searchDialog = document.getElementById('searchDialog');
    var searchInput = document.getElementById('searchInput');
    var searchResults = document.getElementById('searchResults');
    var searchLaunch = document.getElementById('searchLaunch');
    if (searchDialog && searchInput && searchResults) {
        var index = buildIndex();
        var activeIdx = 0;
        function buildIndex() {
            var items = [];
            document.querySelectorAll('section[id]').forEach(function (s) {
                var h2 = s.querySelector('h2');
                if (!h2) return;
                items.push({ id: s.id, type: 'section', label: h2.textContent.trim(), desc: 'Jump to section' });
            });
            // FAQ-like from history timeline
            document.querySelectorAll('.history-timeline__item').forEach(function (li, i) {
                var t = (li.querySelector('.history-timeline__year') || {}).textContent || '';
                var x = (li.querySelector('.history-timeline__text') || {}).textContent || '';
                items.push({ id: 'about', type: 'history', label: t + ' ' + x.slice(0, 60), desc: 'School history' });
            });
            return items;
        }
        function render(q) {
            searchResults.innerHTML = '';
            activeIdx = 0;
            if (!q || q.length < 1) { searchResults.innerHTML = '<li class="empty">Start typing&hellip;</li>'; return; }
            var ql = q.toLowerCase();
            var matches = index.filter(function (it) {
                return it.label.toLowerCase().indexOf(ql) !== -1 || it.desc.toLowerCase().indexOf(ql) !== -1;
            });
            if (!matches.length) { searchResults.innerHTML = '<li class="empty">No matches</li>'; return; }
            matches.forEach(function (m, i) {
                var li = document.createElement('li');
                li.setAttribute('role', 'option');
                if (i === 0) li.setAttribute('aria-selected', 'true');
                li.innerHTML = '<span class="type">' + m.type + '</span><span>' + m.label + '</span>';
                li.addEventListener('click', function () { go(m); });
                searchResults.appendChild(li);
            });
        }
        function go(m) {
            searchDialog.close();
            var t = document.getElementById(m.id);
            if (t) t.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
        function open() {
            if (searchDialog.open) return;
            searchDialog.showModal();
            setTimeout(function () { searchInput.focus(); searchInput.select(); }, 50);
            render('');
        }
        if (searchLaunch) searchLaunch.addEventListener('click', open);
        searchInput.addEventListener('input', function () { render(searchInput.value); });
        searchInput.addEventListener('keydown', function (e) {
            var items = Array.prototype.slice.call(searchResults.querySelectorAll('li[role="option"]'));
            if (!items.length) return;
            if (e.key === 'ArrowDown') { e.preventDefault(); activeIdx = (activeIdx + 1) % items.length; highlight(items, activeIdx); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); activeIdx = (activeIdx - 1 + items.length) % items.length; highlight(items, activeIdx); }
            else if (e.key === 'Enter') { e.preventDefault(); var m = index.filter(function (it) { return it.label === items[activeIdx].querySelector('span:nth-child(2)').textContent; })[0]; if (m) go(m); }
            else if (e.key === 'Escape') { searchDialog.close(); }
        });
        function highlight(items, i) { items.forEach(function (l, j) { l.setAttribute('aria-selected', j === i ? 'true' : 'false'); }); }
        // Global shortcut
        document.addEventListener('keydown', function (e) {
            if (e.key === '/' && document.activeElement && document.activeElement.tagName !== 'INPUT' && document.activeElement.tagName !== 'TEXTAREA') {
                e.preventDefault(); open();
            }
        });
    }

    // ---------- Hero clock (Asia/Manila) ----------
    var clockEl = document.getElementById('clockTime');
    var heroClock = document.getElementById('heroClock');
    if (clockEl) {
        function tick() {
            var d = new Date();
            var manila = d.toLocaleTimeString('en-GB', { timeZone: 'Asia/Manila', hour12: false });
            clockEl.textContent = manila;
            if (heroClock) heroClock.setAttribute('datetime', d.toISOString());
        }
        tick();
        setInterval(tick, 1000);
    }

    // ---------- Wizard submit (Part 3 §6) ----------

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) node.className = className;
        if (text) node.textContent = text;
        return node;
    }

    // The family's own copy of what they sent: the reference number and the
    // answers from the last step, printed alone so it can be saved as a PDF.
    function printCopy(j) {
        var old = document.getElementById('printCopy');
        if (old) old.remove();
        var copy = el('div', 'print-copy');
        copy.id = 'printCopy';
        copy.appendChild(el('p', 'print-copy__school', 'Batu-Batu National High School'));
        copy.appendChild(el('h1', 'print-copy__title', 'Enrollment application'));
        var submitted = new Date().toLocaleDateString('en-GB', { day: 'numeric', month: 'long', year: 'numeric' });
        copy.appendChild(el('p', 'print-copy__meta', 'Reference number: ' + j.ref
            + (j.school_year ? '  \u00B7  SY ' + j.school_year.replace('-', '\u2013') : '')
            + '  \u00B7  Submitted ' + submitted));
        var answers = document.getElementById('answers');
        if (answers) {
            var list = answers.cloneNode(true);
            list.removeAttribute('id');
            list.querySelectorAll('button, .answers__change').forEach(function (n) { n.remove(); });
            copy.appendChild(list);
        }
        copy.appendChild(el('p', 'print-copy__note', 'Keep this copy. Bring the PSA birth certificate and the latest report card (SF9) to the school.'));
        document.body.appendChild(copy);
        document.documentElement.classList.add('printing-copy');
        window.print();
    }
    window.addEventListener('afterprint', function () {
        document.documentElement.classList.remove('printing-copy');
    });

    // GOV.UK-style confirmation: the reference number large, then what
    // happens next with dates. Built with textContent: values come from the server.
    function confirmation(j) {
        function day(ymd) {
            var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(ymd || '');
            if (!m) return '';
            return new Date(+m[1], +m[2] - 1, +m[3]).toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' });
        }
        var box = el('div', 'submission-success');
        box.setAttribute('role', 'status');
        var title = el('h3', 'submission-success__title', 'Application submitted');
        title.tabIndex = -1;
        box.appendChild(title);
        box.appendChild(el('p', 'submission-success__label', 'Your reference number'));
        box.appendChild(el('p', 'submission-success__ref', j.ref));
        box.appendChild(el('p', 'submission-success__help', 'Write it down or take a screenshot of this page: you need it to check the status.'));
        var download = el('button', 'btn btn--secondary submission-success__copy', 'Download a copy');
        download.type = 'button';
        download.addEventListener('click', function () { printCopy(j); });
        box.appendChild(download);
        box.appendChild(el('h4', 'submission-success__next', 'What happens next'));
        var steps = el('ol', 'submission-success__steps');
        steps.appendChild(el('li', '', 'The school checks the application. Check the status page with your reference number to see if it is approved, or why it is not.'));
        var by = day(j.documents_by);
        steps.appendChild(el('li', '', 'Bring the PSA birth certificate and the latest report card (SF9) to the school' + (by ? ' by ' + by : '') + '. Transferees also bring transfer credentials.'));
        steps.appendChild(el('li', '', 'When the learner is enrolled' + (j.school_year ? ' for SY ' + j.school_year.replace('-', '\u2013') : '') + ', the status page shows it.'));
        box.appendChild(steps);
        var link = el('a', 'btn btn--primary submission-success__link', 'Check application status');
        link.href = 'enroll_status.php?ref=' + encodeURIComponent(j.ref);
        box.appendChild(link);
        box.appendChild(el('p', 'submission-success__help', j.school_phone
            ? 'Questions? Call ' + j.school_phone + ' or visit the school office.'
            : 'Questions? Visit the school office.'));
        return box;
    }

    var wizardForm = document.getElementById('wizardForm');
    if (wizardForm) {
        wizardForm.addEventListener('submit', function (e) {
            e.preventDefault();
            var result = document.getElementById('wizardResult');
            var submitBtn = document.getElementById('wizardSubmit');
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.classList.add('btn--loading');
                submitBtn.textContent = 'Submitting...';
            }
            if (result) result.innerHTML = '<p class="form-note" role="status">Submitting your application&hellip;</p>';
            var data = {};
            new FormData(wizardForm).forEach(function (v, k) { data[k] = v; });
            function resetSubmit() {
                if (!submitBtn) return;
                submitBtn.disabled = false;
                submitBtn.classList.remove('btn--loading');
                submitBtn.textContent = 'Submit Application';
            }
            // The API requires the session's CSRF token, handed out by action=config.
            fetch('enroll_api.php?action=config', { cache: 'no-store', credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (config) {
                data.csrf_token = config.csrf_token || '';
                return fetch('enroll_api.php?action=submit', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(data)
                });
            })
            .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
            .then(function (res) {
                if (!result) return;
                if (res.ok && res.j.success && res.j.ref) {
                    // Sent: lock the answers so the same application can't be
                    // changed or sent twice, and say so on the step and button.
                    wizardForm.querySelectorAll('input, select, textarea, button').forEach(function (f) { f.disabled = true; });
                    var back = wizardForm.querySelector('[data-wizard-prev]');
                    if (back) back.hidden = true;
                    if (submitBtn) {
                        submitBtn.classList.remove('btn--loading');
                        submitBtn.textContent = 'Application submitted';
                    }
                    var stepHeading = wizardForm.querySelector('[data-wizard-step]:not([hidden]) > h3');
                    if (stepHeading) stepHeading.textContent = 'Step 6 of 6: Application submitted';
                    result.innerHTML = '';
                    result.appendChild(confirmation(res.j));
                    // Move focus to the confirmation so screen readers announce it.
                    var heading = result.querySelector('h3');
                    if (heading) heading.focus();
                } else {
                    resetSubmit();
                    // Build error state with actionable message
                    var errorMsg = res.j.error || res.j.message || 'Submission failed. Please try again.';
                    var errorDetail = '';
                    if (res.j.error && res.j.error.indexOf('Please fill in') === 0) {
                        errorDetail = '<p class="submission-error__detail">Go back to that step, fill it in, and submit again.</p>';
                    } else if (res.j.error && (res.j.error.includes('not currently open') || res.j.error.includes('closed'))) {
                        errorDetail = '<p class="submission-error__detail">Enrollment is currently closed. Please contact the school for assistance.</p>';
                    } else if (res.j.error && res.j.error.toLowerCase().includes('rate limit')) {
                        errorDetail = '<p class="submission-error__detail">Too many attempts. Please wait a moment and try again.</p>';
                    }
                    result.innerHTML = '<div class="submission-error" role="alert">' +
                        '<div class="submission-error__icon" aria-hidden="true">&#10007;</div>' +
                        '<h3 class="submission-error__title">We could not submit your application</h3>' +
                        '<p class="submission-error__message"></p>' +
                        errorDetail +
                        '<p class="submission-error__help">Your answers are still here. Fix the problem above and submit again.</p>' +
                        '</div>';
                    // Plain text: the message comes from the server.
                    result.querySelector('.submission-error__message').textContent = errorMsg;
                }
            })
            .catch(function () {
                if (result) result.innerHTML = '<div class="submission-error" role="alert">' +
                    '<div class="submission-error__icon" aria-hidden="true">&#10007;</div>' +
                    '<h3 class="submission-error__title">Service Temporarily Unavailable</h3>' +
                    '<p class="submission-error__message">Your application could not be submitted because the service is temporarily unavailable.</p>' +
                    '<p class="submission-error__help">Please try again. If the problem persists, you may submit physically at the school.</p>' +
                    '</div>';
                // Re-enable submit button on network error so user can retry
                resetSubmit();
            });
        });

        // Senior High semester and track: only for Grades 11-12. A disabled
        // fieldset is skipped by the step check and left out of the submission.
        var grade = document.getElementById('grade_level');
        var shs = document.getElementById('shs-fields');
        if (grade && shs) {
            var toggleShs = function () {
                var isShs = grade.value === 'Grade 11' || grade.value === 'Grade 12';
                shs.hidden = !isShs;
                shs.disabled = !isShs;
            };
            grade.addEventListener('change', toggleShs);
            toggleShs();
        }
    }
})();
