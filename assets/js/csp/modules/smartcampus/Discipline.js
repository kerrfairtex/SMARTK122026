/**
 * SmartCampus > Discipline Log
 *
 * Saves a discipline referral.
 * Moved from an inline <script> so the page passes the Content Security Policy.
 *
 * @package SmartCampus
 */

(function () {
  'use strict';
  document.getElementById('form').addEventListener('submit', function (e) {
    e.preventDefault();
    const url = new URL('Modules.php?modname=SmartCampus/Ajax.php', window.location.href);
    url.searchParams.set('modfunc', 'discipline_save');
    fetch(url.toString(), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        title: document.getElementById('title').value,
        student_name: document.getElementById('student_name').value,
        notes: document.getElementById('notes').value,
      }),
      credentials: 'same-origin',
    })
    .then(r => r.json())
    .then(data => {
      const status = document.getElementById('status');
      if (data && !data.error) {
        status.textContent = 'Saved.';
        document.getElementById('form').reset();
      } else {
        status.textContent = data.error || 'Save failed.';
      }
    });
  });
})();
