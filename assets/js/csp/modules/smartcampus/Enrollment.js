/**
 * SmartCampus > Enrollment List
 *
 * Loads the read-only enrollment list. Cells are filled with textContent:
 * names come from the public enrollment form and must never be parsed
 * as HTML.
 *
 * @requires Boot.js
 *
 * @package SmartCampus
 */

(function() {
	'use strict';

	var BOOT = smartCampusBoot();
	var COLUMNS = 6;

	function showError(msg) {
		var banner = document.getElementById('errorBanner');
		banner.textContent = msg;
		banner.style.display = 'block';
	}

	function callService(modfunc, params) {
		params = params || {};
		var url = (BOOT.ajaxUrl || 'Modules.php?modname=SmartCampus/Ajax.php') +
			'&modfunc=' + encodeURIComponent(modfunc);

		Object.keys(params).forEach(function(k) {
			url += '&' + k + '=' + encodeURIComponent(params[k]);
		});

		return fetch(url, { credentials: 'same-origin' }).then(function(res) {
			if (!res.ok) {
				throw new Error('Service returned ' + res.status);
			}
			return res.json();
		});
	}

	function headerRow() {
		var tr = document.createElement('tr');
		['Learner', 'Grade', 'Start', 'End', 'Enroll Code', 'Drop Code'].forEach(function(label) {
			var th = document.createElement('th');
			th.scope = 'col';
			th.textContent = label;
			tr.appendChild(th);
		});
		return tr;
	}

	function messageRow(text, className) {
		var tr = document.createElement('tr');
		var td = document.createElement('td');
		td.colSpan = COLUMNS;
		td.className = className;
		td.textContent = text;
		tr.appendChild(td);
		return tr;
	}

	function dataRow(cells) {
		var tr = document.createElement('tr');
		cells.forEach(function(value) {
			var td = document.createElement('td');
			td.textContent = value;
			tr.appendChild(td);
		});
		return tr;
	}

	// The service may return lower or upper case keys.
	function raw(e, key) {
		var value = e[key];
		if (value === null || value === undefined || value === '') {
			value = e[key.toUpperCase()];
		}
		return (value === null || value === undefined) ? '' : String(value);
	}

	function pick(e, key) {
		return raw(e, key) || '—';
	}

	var table = document.getElementById('enrTable');

	callService('enrollment_list').then(function(data) {
		var enrollments = data.enrollments || [];

		table.replaceChildren(headerRow());

		if (enrollments.length === 0) {
			table.appendChild(messageRow('No enrollment records found.', 'sc-muted'));
			return;
		}

		enrollments.forEach(function(e) {
			table.appendChild(dataRow([
				(raw(e, 'first_name') + ' ' + raw(e, 'last_name')).trim() || '—',
				pick(e, 'grade_id'),
				pick(e, 'start_date'),
				pick(e, 'end_date'),
				pick(e, 'enrollment_code'),
				pick(e, 'drop_code')
			]));
		});
	}).catch(function(err) {
		showError('Could not load enrollments: ' + err.message);
		table.replaceChildren(headerRow(), messageRow('Could not load enrollments.', 'sc-error'));
	});
})();
