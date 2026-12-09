/**
 * GSM Vortex - Export / Import settings card (3.1.61, includes/settings-transfer.php). The chosen file is read in the
 * browser and sent as text: first a preview (what changes), then the import. Data: window.gsmVtxTransfer.
 */
(function () {
	'use strict';
	const C = window.gsmVtxTransfer || {};
	const T = C.texts || {};
	const box = document.querySelector('[data-vtx-transfer]');
	if (!box || !C.ajax) return;

	const fmt = (s, ...a) => { let i = 0; return String(s || '').replace(/%(\d+)\$[sd]|%[sd]/g, (m, n) => String(a[n ? n - 1 : i++] ?? '')); };
	const post = (data) => {
		const body = new URLSearchParams({ action: 'gsm_vtx_import_settings', nonce: C.nonce, ...data });
		return fetch(C.ajax, { method: 'POST', credentials: 'same-origin', body }).then((r) => r.json());
	};
	const input = box.querySelector('[data-vtx-transfer-file]');
	const preview = box.querySelector('[data-vtx-transfer-preview]');
	const go = box.querySelector('[data-vtx-transfer-import]');
	const restore = box.querySelector('[data-vtx-transfer-restore]');
	let file = '';

	// text lines only (textContent) - nothing from the file is ever put in as HTML
	function lines(list) {
		preview.textContent = '';
		list.filter(Boolean).forEach((t) => { const p = document.createElement('p'); p.textContent = t; preview.appendChild(p); });
	}
	function fail(r) { go.hidden = true; lines([(r && r.data && r.data.error) || T.error]); }

	input.addEventListener('change', () => {
		go.hidden = true; file = '';
		const f = input.files && input.files[0];
		if (!f) { lines([]); return; }
		if (!f.size || f.size > C.max) { lines([T.tooBig]); return; }
		lines([T.checking]);
		f.text().then((text) => {
			file = text;
			return post({ do: 'preview', file });
		}).then((r) => {
			if (!r || !r.success) { fail(r); return; }
			const d = r.data;
			lines([
				fmt(T.from, d.site || '?', d.version || '?', (d.created || '').slice(0, 10)),
				fmt(T.options, d.changed, d.options),
				d.visitor ? fmt(T.visitor, d.visitor) : '',
				d.visitorSkipped && d.visitorSkipped.length ? fmt(T.skipped, d.visitorSkipped.join(', ')) : '',
				d.plugin && d.plugin.length ? fmt(T.plugin, d.plugin.join(', ')) : '',
			]);
			go.hidden = false;
		}).catch(() => fail(null));
	});

	go.addEventListener('click', () => {
		if (!file) return;
		go.disabled = true; input.disabled = true;
		lines([T.importing]);
		post({ do: 'import', file }).then((r) => {
			if (!r || !r.success) { go.disabled = false; input.disabled = false; fail(r); return; }
			lines([fmt(T.done, r.data.options, r.data.visitor, r.data.plugin)]);
			go.hidden = true;
			setTimeout(() => window.location.reload(), 1800);
		}).catch(() => { go.disabled = false; input.disabled = false; fail(null); });
	});

	if (restore) {
		restore.addEventListener('click', () => {
			if (!window.confirm(T.restoreAsk)) return;
			restore.disabled = true;
			post({ do: 'restore' }).then((r) => {
				if (!r || !r.success) { restore.disabled = false; fail(r); return; }
				lines([T.restored]);
				setTimeout(() => window.location.reload(), 1500);
			}).catch(() => { restore.disabled = false; fail(null); });
		});
	}
})();
