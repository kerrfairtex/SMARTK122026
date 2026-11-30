/**
 * SmartCampus page settings (school, year, AJAX URL, token)
 *
 * PHP prints them as JSON in the data-boot attribute of
 * <div id="smartcampus-boot"> instead of an inline <script>, so the
 * pages pass the Content Security Policy (no 'unsafe-inline').
 *
 * @package SmartCampus
 */

var smartCampusBoot = function() {
	var el = document.getElementById('smartcampus-boot');

	if (!el || !el.dataset.boot) {
		return {};
	}

	try {
		return JSON.parse(el.dataset.boot);
	} catch (e) {
		return {};
	}
};
