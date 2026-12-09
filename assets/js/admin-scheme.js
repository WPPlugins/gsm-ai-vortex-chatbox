/*
 * GSM Vortex - loaded in <head> of the plugin screens (3.1.3, wp.org review: no inline scripts).
 * "Auto" theme mode follows the computer's light / dark setting before the page is painted: every themed wrap
 * ([data-vx-mode="auto"]) gets data-vx-scheme="light" the moment the browser reads it.
 * Reports screens (WordPress draws them itself): the theme wrap is put on #wpbody-content > .wrap the same way
 * (window.gsmVtxReportsTheme = {theme, mode}), so there is no flash of the plain admin look.
 * Also: data-vtx-confirm (ask before a delete / send) and data-vtx-close-details for the whole plugin admin.
 */
(function () {
	var light = window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches;
	var R = window.gsmVtxReportsTheme;
	function tagReports() {
		var wrap = document.querySelector('#wpbody-content > .wrap');
		if (!wrap || wrap.classList.contains('gsm-vtx-space')) return;
		wrap.classList.add('gsm-vtx-space', 'gsm-vtx-reports');
		wrap.setAttribute('data-vx-theme', R.theme);
		wrap.setAttribute('data-vx-mode', R.mode);
		wrap.setAttribute('data-vx-scheme', R.mode === 'auto' ? (light ? 'light' : 'dark') : R.mode);
	}
	function fix() {
		if (R) tagReports();
		if (!light) return;
		var list = document.querySelectorAll('[data-vx-mode="auto"]:not([data-vx-scheme="light"])');
		for (var i = 0; i < list.length; i++) list[i].setAttribute('data-vx-scheme', 'light');
	}
	var mo = new MutationObserver(fix);
	mo.observe(document.documentElement, { childList: true, subtree: true });
	document.addEventListener('DOMContentLoaded', function () { fix(); mo.disconnect(); });

	// links / buttons that ask first (data-vtx-confirm="question") and "Cancel" that closes its <details> (no inline handlers)
	document.addEventListener('click', function (e) {
		var c = e.target.closest('[data-vtx-confirm]');
		if (c && !window.confirm(c.getAttribute('data-vtx-confirm'))) { e.preventDefault(); e.stopImmediatePropagation(); return; }
		var d = e.target.closest('[data-vtx-close-details]');
		if (d && d.closest('details')) d.closest('details').open = false;
	}, true);

	// "select all" checkbox of a table (data-vtx-check-all): every row checkbox of the same table follows it
	document.addEventListener('change', function (e) {
		if (!e.target.matches('[data-vtx-check-all]')) return;
		var table = e.target.closest('table');
		if (table) table.querySelectorAll('tbody input[type="checkbox"]').forEach(function (b) { b.checked = e.target.checked; });
	});
})();
