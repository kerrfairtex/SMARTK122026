/**
 * SmartCampus > Take Attendance
 *
 * Lists the attendance codes.
 * Moved from an inline <script> so the page passes the Content Security Policy.
 *
 * @package SmartCampus
 */

(function () {
  'use strict';
  const url = new URL('Modules.php?modname=SmartCampus/Ajax.php', window.location.href);
  url.searchParams.set('modfunc', 'attendance_codes');
  fetch(url.toString(), { credentials: 'same-origin' })
    .then(r => r.json())
    .then(data => {
      const list = document.getElementById('codes');
      list.innerHTML = '';
      if (data && Array.isArray(data.codes)) {
        data.codes.forEach(function(c) {
          const li = document.createElement('li');
          li.textContent = (c.title || c.code || c.id) + ' — ' + (c.state_code || '');
          list.appendChild(li);
        });
      } else {
        list.innerHTML = '<li>No codes returned.</li>';
      }
    });
})();
