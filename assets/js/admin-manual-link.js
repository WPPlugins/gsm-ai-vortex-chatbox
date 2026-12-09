/* GSM Vortex - the "Manuals & help" menu link opens the manual (GSM Vortex site) in a new tab (moved from manual.php) */
(function (D) {
	if (!D.docs) return;
	document.querySelectorAll('#toplevel_page_gsm-vertex-ai-settings a').forEach(function (a) {
		if (a.getAttribute('href').indexOf(D.docs) === 0) { a.target = '_blank'; a.rel = 'noopener'; }
	});
})(window.gsmVtxManualLink || {});
