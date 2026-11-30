/**
 * SmartCampus > Portal
 *
 * KPI tiles, attendance and discipline cards.
 * Moved from an inline <script> so the page passes the Content Security Policy.
 *
 * @requires Boot.js
 *
 * @package SmartCampus
 */

(function () {
  'use strict';

  var boot = smartCampusBoot;

  function ajax(modfunc, params) {
    const b = boot();
    const url = new URL((b.ajaxUrl || 'Modules.php?modname=SmartCampus/Ajax.php'), window.location.href);
    url.searchParams.set('modfunc', modfunc);
    if (b.token) url.searchParams.set('token', b.token);
    for (const k in params) url.searchParams.set(k, params[k]);
    return fetch(url.toString(), { credentials: 'same-origin' }).then(r => r.json());
  }

  function renderKpis() {
    ajax('kpi_refresh').then(function (data) {
      if (data && !data.error) {
        document.getElementById('enrolled').textContent = data.enrolled ?? '—';
        document.getElementById('attendance').textContent = data.attendance_today != null ? data.attendance_today + '%' : '—';
        document.getElementById('classes').textContent = data.teacher_classes != null ? data.teacher_classes : (data.student_attendance != null ? data.student_attendance + '%' : '—');
      }
    });
  }

  document.getElementById('refresh').addEventListener('click', renderKpis);

  document.getElementById('toggleAttendance').addEventListener('click', function () {
    const card = document.getElementById('attendanceCard');
    card.style.display = card.style.display === 'none' ? 'block' : 'none';
    if (card.style.display !== 'none') {
      document.getElementById('cp').textContent = boot().coursePeriodId || '—';
      ajax('attendance_codes').then(function (data) {
        const list = document.getElementById('attendanceCodes');
        list.innerHTML = '';
        if (data && Array.isArray(data.codes)) {
          data.codes.forEach(function (c) {
            const li = document.createElement('li');
            li.textContent = (c.title || c.code || c.id) + ' — ' + (c.state_code || '');
            list.appendChild(li);
          });
        } else {
          list.innerHTML = '<li>No codes returned.</li>';
        }
      });
      ajax('attendance_list', { course_period_id: boot().coursePeriodId || 0, period_id: boot().periodId || 0 }).then(function (data) {
        const list = document.getElementById('attendanceList');
        list.innerHTML = '';
        if (data && Array.isArray(data.learners)) {
          data.learners.forEach(function (ln) {
            const li = document.createElement('li');
            li.textContent = (ln.last_name || '') + ', ' + (ln.first_name || '') + ' — code: ' + (ln.attendance_code != null ? ln.attendance_code : 'none');
            list.appendChild(li);
          });
        } else {
          list.innerHTML = '<li>No learners returned.</li>';
        }
      });
    }
  });

  document.getElementById('toggleDiscipline').addEventListener('click', function () {
    const card = document.getElementById('disciplineCard');
    card.style.display = card.style.display === 'none' ? 'block' : 'none';
    if (card.style.display !== 'none') {
      ajax('discipline_list').then(function (data) {
        const list = document.getElementById('disciplineList');
        list.innerHTML = '';
        if (data && Array.isArray(data.referrals)) {
          data.referrals.forEach(function (r) {
            const li = document.createElement('li');
            li.textContent = (r.referral_date || '') + ' — ' + (r.last_name || '') + ', ' + (r.first_name || '') + ' — ' + (r.category_1 || '');
            list.appendChild(li);
          });
        } else {
          list.innerHTML = '<li>No referrals returned.</li>';
        }
      });
    }
  });

  document.getElementById('disciplineForm').addEventListener('submit', function (e) {
    e.preventDefault();
    ajax('discipline_save', {
      title: document.getElementById('discTitle').value,
      student_name: document.getElementById('discStudent').value,
      notes: document.getElementById('discNotes').value,
    }).then(function (data) {
      const status = document.getElementById('discStatus');
      if (data && !data.error) {
        status.textContent = 'Saved.';
        document.getElementById('disciplineForm').reset();
      } else {
        status.textContent = data.error || 'Save failed.';
      }
    });
  });

  renderKpis();
})();
