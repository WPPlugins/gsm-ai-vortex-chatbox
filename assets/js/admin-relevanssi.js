/**
 * GSM Vortex 3.1.55 - builds the Relevanssi index from the notice on the plugin screens, in batches of 100,
 * with a progress bar (window.gsmVtxRelevanssi from includes/admin-relevanssi.php).
 */
(function () {
	'use strict';
	var C = window.gsmVtxRelevanssi || {};
	var box = document.getElementById('gsm-vtx-rlv-index');
	if (!box || !C.ajax) return;
	var button = box.querySelector('[data-vtx-rlv-start]');
	var bar = box.querySelector('[data-vtx-rlv-bar]');
	var status = box.querySelector('[data-vtx-rlv-status]');
	var indexed = 0;

	function format(text, a, b) { return String(text).replace('%1$d', a).replace('%2$d', b).replace('%d', a); }

	function step(offset) {
		var body = new URLSearchParams({ action: 'gsm_vtx_relevanssi_index', nonce: C.nonce, offset: String(offset) });
		fetch(C.ajax, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (r) { return r.json(); })
			.then(function (res) {
				if (!res || !res.success) throw new Error('index');
				var d = res.data;
				indexed += d.indexed;
				var total = Math.max(d.total, indexed, 1);
				if (d.done) {
					bar.value = 100;
					status.textContent = format(C.texts.done, indexed);
					box.classList.remove('notice-warning');
					box.classList.add('notice-success');
					return;
				}
				bar.value = Math.min(99, Math.round(Math.min(d.offset, total) / total * 100));
				status.textContent = format(C.texts.progress, Math.min(d.offset, total), total);
				step(d.offset);
			})
			.catch(function () {
				status.textContent = C.texts.error;
				button.disabled = false;
				button.hidden = false;
			});
	}

	function start() {
		button.disabled = true;
		button.hidden = true;
		bar.hidden = false;
		indexed = 0;
		status.textContent = C.texts.running;
		step(0);
	}

	button.addEventListener('click', start);
	if (C.auto) start();
})();
