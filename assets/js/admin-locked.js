/* GSM Vortex - connect screen (not connected yet): the "Connect" popup closes with x, "Later" or Esc (moved from locked.php) */
(function () {
	var w = document.getElementById('gsm-vtx-wizard');
	if (!w) return;
	document.body.classList.add('gsm-vtx-wizard-is-open');
	var close = function () { w.hidden = true; document.body.classList.remove('gsm-vtx-wizard-is-open'); };
	w.querySelector('.gsm-vtx-wizard-close').addEventListener('click', close);
	w.querySelector('.gsm-vtx-wizard-later').addEventListener('click', close);
	document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
})();
