/* =====================================================================
 * SmartCampus K-12 — stepper.js
 * Two steppers unified: the 7-state Status Timeline (which is a real
 * sequence per the spec, so number/order is justified), and the 5-step
 * enrollment wizard. Same visual language: dot-and-line.
 * ===================================================================== */
(function () {
    'use strict';

    // ---------- Status timeline draw-in (SVG path) ----------
    var timelineSvg = document.querySelector('.status-bar');
    if (timelineSvg) {
        // CSS handles the visual styling. JS only injects the active step class
        // based on the current admissions status (fetched from /enroll_api.php?action=config).
        fetch('enroll_api.php?action=config', { cache: 'no-store' })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (data) {
                if (!data || !data.period) return;
                var states = ['Submitted', 'Under Review', 'Documents Needed', 'Verified', 'Approved', 'Enrolled', 'Rejected'];
                var current = data.period.status === 'Open' ? 'Submitted' : 'Submitted';
                // Highlight Submitted as active when enrollment is Open
                var steps = timelineSvg.querySelectorAll('.status-step');
                steps.forEach(function (s) {
                    var label = (s.getAttribute('data-step') || '').trim();
                    if (label === current) s.classList.add('status-step--active');
                    else if (states.indexOf(label) < states.indexOf(current)) s.classList.add('status-step--done');
                });
            })
            .catch(function () { /* silent — status is decorative */ });
    }

    // ---------- Wizard (the enrollment form, one step at a time) ----------
    // Schema: data-step panels, .wizard__step indicators, .wizard__progress bar
    var wizard = document.querySelector('.wizard');
    if (!wizard) return;

    var steps = Array.prototype.slice.call(wizard.querySelectorAll('[data-wizard-step]'));
    var dots = Array.prototype.slice.call(wizard.querySelectorAll('.wizard__step'));
    var progress = wizard.querySelector('.wizard__progress');
    var current = 0;
    var total = steps.length;

    function show(n) {
        if (n < 0 || n >= total) return;
        current = n;
        steps.forEach(function (s, i) {
            s.hidden = (i !== n);
        });
        dots.forEach(function (d, i) {
            d.classList.toggle('wizard__step--active', i === n);
            d.classList.toggle('wizard__step--done', i < n);
        });
        if (progress) {
            var pct = total > 1 ? (n / (total - 1)) * 100 : 0;
            progress.style.setProperty('--progress', pct + '%');
        }
    }

    // ---------- Checking answers (GOV.UK pattern) ----------
    // Each step is checked when Next is pressed: an error summary at the top
    // links to each problem, and each field says what to fix. A field shown
    // with an error is checked again as soon as it changes. The server checks
    // everything again on submit.
    var form = wizard.querySelector('form');

    function label(field) {
        var l = field.id ? wizard.querySelector('label[for="' + field.id + '"]') : null;
        var text = field.name;
        if (l) {
            // Without hint text inside the label, such as "(we text updates to this person)".
            var copy = l.cloneNode(true);
            copy.querySelectorAll('.form-note').forEach(function (n) { n.remove(); });
            text = copy.textContent;
        }
        return text.replace(/\(optional\)/i, '').replace(/\s+/g, ' ').trim();
    }

    // Day, month and year boxes -> the hidden birth_date (Y-m-d), or '' if not a real date.
    function birthDate() {
        var d = document.getElementById('birth_day');
        var m = document.getElementById('birth_month');
        var y = document.getElementById('birth_year');
        var out = document.getElementById('birth_date');
        if (!d || !m || !y || !out) return '';
        var day = +d.value.trim(), month = +m.value.trim(), year = +y.value.trim();
        var date = new Date(year, month - 1, day);
        var ok = /^\d{4}$/.test(y.value.trim()) && date.getFullYear() === year && date.getMonth() === month - 1 && date.getDate() === day;
        out.value = ok ? year + '-' + ('0' + month).slice(-2) + '-' + ('0' + day).slice(-2) : '';
        return out.value;
    }

    // The message for a field, or '' when it is fine.
    function problem(field) {
        var value = (field.value || '').trim();
        var type = field.type;
        if (field.hasAttribute('data-date-part')) {
            var parts = ['birth_day', 'birth_month', 'birth_year'].map(function (id) { return document.getElementById(id).value.trim(); });
            if (parts.some(function (p) { return p === ''; })) return field.getAttribute('data-error');
            var ymd = birthDate();
            if (!ymd) return 'Date of birth must be a real date, for example 27 3 2012';
            var age = new Date().getFullYear() - +ymd.slice(0, 4);
            if (ymd > new Date().toISOString().slice(0, 10)) return 'Date of birth must be in the past';
            if (age < 4 || age > 30) return 'Check the year of birth: the learner would be ' + age + ' years old';
            return '';
        }
        if (field.required && (type === 'checkbox' ? !field.checked : value === '')) {
            return field.getAttribute('data-error') || ((field.tagName === 'SELECT' ? 'Select ' : 'Enter ') + label(field).toLowerCase());
        }
        if (value === '') {
            if (field.getAttribute('data-check') === 'prev-school') {
                var etype = document.getElementById('etype');
                if (etype && (etype.value === 'Transferee' || etype.value === 'Returning')) return field.getAttribute('data-error');
            }
            return '';
        }
        var digits = value.replace(/[\s\-()]/g, '');
        var ok = {
            lrn: /^\d{12}$/.test(digits),
            mobile: /^(\+?63|0)9\d{9}$/.test(digits),
            email: /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value),
            'school-year': /^(\d{4})-(\d{4})$/.test(value) && +value.slice(5) === +value.slice(0, 4) + 1,
            'school-id': /^\d{6}$/.test(digits)
        }[field.getAttribute('data-check')];
        return ok === false ? field.getAttribute('data-error') : '';
    }

    function setError(field, message) {
        var box = field.closest('.date-input') || field.closest('.form-field') || field.parentNode;
        var id = (field.hasAttribute('data-date-part') ? 'birth_date' : field.id) + '-error';
        var note = document.getElementById(id);
        var targets = field.hasAttribute('data-date-part') ? box.querySelectorAll('[data-date-part]') : [field];
        if (message) {
            if (!note) {
                note = document.createElement('p');
                note.className = 'field-message';
                note.id = id;
                var after = box.querySelector('legend, label');
                box.insertBefore(note, after ? after.nextSibling : box.firstChild);
            }
            note.textContent = message;
        } else if (note) {
            note.remove();
        }
        Array.prototype.forEach.call(targets, function (t) {
            t.classList.toggle('field-error', !!message);
            if (message) t.setAttribute('aria-invalid', 'true'); else t.removeAttribute('aria-invalid');
            var described = (t.getAttribute('aria-describedby') || '').split(' ').filter(function (x) { return x && x !== id; });
            if (message) described.unshift(id);
            if (described.length) t.setAttribute('aria-describedby', described.join(' ')); else t.removeAttribute('aria-describedby');
        });
    }

    function summary(panel, problems) {
        var old = panel.querySelector('.error-summary');
        if (old) old.remove();
        if (!problems.length) return;
        var box = document.createElement('div');
        box.className = 'error-summary';
        box.setAttribute('role', 'alert');
        box.tabIndex = -1;
        var h = document.createElement('h4');
        h.textContent = 'There is a problem';
        box.appendChild(h);
        var list = document.createElement('ul');
        problems.forEach(function (p) {
            var li = document.createElement('li');
            var a = document.createElement('a');
            a.href = '#' + p.field.id;
            a.textContent = p.message;
            a.addEventListener('click', function (e) { e.preventDefault(); p.field.focus(); p.field.scrollIntoView({ block: 'center' }); });
            li.appendChild(a);
            list.appendChild(li);
        });
        box.appendChild(list);
        var heading = panel.querySelector('h3');
        panel.insertBefore(box, heading ? heading.nextSibling : panel.firstChild);
        box.focus();
    }

    function check(panel) {
        var problems = [];
        var seenDate = false;
        panel.querySelectorAll('input, select, textarea').forEach(function (field) {
            // :disabled also covers fields inside a disabled fieldset (Senior High for Grades 7-10).
            if (field.matches(':disabled') || field.type === 'hidden' || field.type === 'radio' || (!field.required && !field.hasAttribute('data-check'))) return;
            if (field.hasAttribute('data-date-part')) {
                if (seenDate) return;
                seenDate = true;
            }
            var message = problem(field);
            setError(field, message);
            if (message) problems.push({ field: field, message: message });
        });
        summary(panel, problems);
        return problems.length === 0;
    }

    // Once shown, an error clears (or updates) as soon as the field changes.
    if (form) {
        ['input', 'change'].forEach(function (type) {
            form.addEventListener(type, function (e) {
                var field = e.target;
                if (field.hasAttribute && field.hasAttribute('data-date-part')) birthDate();
                if (!field.classList || !field.classList.contains('field-error')) return;
                setError(field, problem(field));
                var panel = steps[current];
                if (panel && !panel.querySelector('.field-error')) summary(panel, []);
            });
        });
        // Last check before the submit handler sends it.
        form.addEventListener('submit', function (e) {
            birthDate();
            if (!check(steps[current])) {
                e.preventDefault();
                e.stopImmediatePropagation();
            }
        }, true);
    }

    // ---------- Check your answers (last step) ----------
    var answers = document.getElementById('answers');

    function shown(field) {
        if (field.matches(':disabled')) return '';
        if (field.tagName === 'SELECT') return field.value ? field.options[field.selectedIndex].text : '';
        if (field.type === 'checkbox' || field.type === 'radio') {
            if (!field.checked) return '';
            var l = field.closest('label');
            return l ? l.textContent.replace(/\s+/g, ' ').trim() : 'Yes';
        }
        return (field.value || '').trim();
    }

    function buildAnswers() {
        if (!answers) return;
        answers.innerHTML = '';
        steps.slice(0, total - 1).forEach(function (panel, index) {
            var rows = [];
            var groups = {};
            panel.querySelectorAll('input, select, textarea').forEach(function (field) {
                if (field.hasAttribute('data-date-part')) {
                    // The three boxes read as one answer, where they sit in the form.
                    var ymd = document.getElementById('birth_date').value;
                    if (field.id === 'birth_day' && ymd) {
                        var d = ymd.split('-');
                        rows.push(['Date of birth', new Date(+d[0], +d[1] - 1, +d[2]).toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' })]);
                    }
                    return;
                }
                if (field.type === 'hidden' || field.matches(':disabled') || field.name === 'website_url') return;
                var value = shown(field);
                if (value === '') return;
                var key = field.type === 'checkbox' || field.type === 'radio'
                    ? ((field.closest('fieldset') && field.closest('fieldset').querySelector('legend')) ? field.closest('fieldset').querySelector('legend').textContent : 'Ticked')
                    : label(field);
                key = key.replace(/\(optional\)/i, '').replace(/\s+/g, ' ').trim();
                if (groups[key] !== undefined) { rows[groups[key]][1] += ', ' + value; return; }
                groups[key] = rows.length;
                rows.push([key, value]);
            });
            var section = document.createElement('section');
            section.className = 'answers__group';
            var head = document.createElement('div');
            head.className = 'answers__head';
            var h = document.createElement('h4');
            h.textContent = (panel.querySelector('h3') ? panel.querySelector('h3').textContent : '').replace(/^Step \d+ of \d+:\s*/, '');
            var change = document.createElement('button');
            change.type = 'button';
            change.className = 'btn btn--ghost answers__change';
            change.textContent = 'Change';
            change.setAttribute('aria-label', 'Change ' + h.textContent.toLowerCase());
            change.addEventListener('click', function () {
                show(index);
                var first = panel.querySelector('input:not([type=hidden]), select');
                if (first) first.focus();
            });
            head.appendChild(h);
            head.appendChild(change);
            section.appendChild(head);
            var dl = document.createElement('dl');
            if (!rows.length) {
                var none = document.createElement('p');
                none.className = 'form-note';
                none.textContent = 'Nothing entered.';
                section.appendChild(none);
            }
            rows.forEach(function (r) {
                var dt = document.createElement('dt');
                dt.textContent = r[0];
                var dd = document.createElement('dd');
                dd.textContent = r[1];
                dl.appendChild(dt);
                dl.appendChild(dd);
            });
            if (rows.length) section.appendChild(dl);
            answers.appendChild(section);
        });
    }

    var nextBtn = wizard.querySelector('[data-wizard-next]');
    var prevBtn = wizard.querySelector('[data-wizard-prev]');
    if (nextBtn) nextBtn.addEventListener('click', function () {
        if (!check(steps[current])) return;
        if (current + 1 === total - 1) buildAnswers();
        show(current + 1);
        var heading = steps[current].querySelector('h3');
        if (heading) { heading.tabIndex = -1; heading.focus(); }
    });
    if (prevBtn) prevBtn.addEventListener('click', function () { show(current - 1); });

    // Mark a step done once nothing in it has a problem.
    steps.forEach(function (panel, i) {
        var dot = dots[i];
        if (!dot) return;
        panel.addEventListener('change', function () {
            var fine = Array.prototype.every.call(panel.querySelectorAll('[required]'), function (r) {
                if (r.matches(':disabled')) return true;
                return r.type === 'checkbox' ? r.checked : (r.value && r.value.trim() !== '');
            });
            if (fine) dot.classList.add('wizard__step--done');
        });
    });

    show(0);
})();
