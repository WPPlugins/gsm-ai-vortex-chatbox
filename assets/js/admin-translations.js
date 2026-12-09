/**
 * GSM Vortex - Translations card (3.1.57, includes/translate-ui.php). Visitor chat texts per site language
 * (WPML / Polylang) and the whole plugin in a chosen language, batch by batch with a progress bar. Data: window.gsmVtxTr.
 */
(function () {
	'use strict';
	const C = window.gsmVtxTr || {};
	const T = C.texts || {};
	const box = document.querySelector('[data-vtx-tr]');
	if (!box || !C.ajax) return;

	const fmt = (s, ...a) => { let i = 0; return String(s || '').replace(/%(\d+)\$[sd]|%[sd]/g, (m, n) => String(a[n ? n - 1 : i++] ?? '')); };
	const num = (n) => Number(n || 0).toLocaleString();
	const post = (data) => {
		const body = new URLSearchParams({ action: 'gsm_vtx_translations', nonce: C.nonce, ...data });
		return fetch(C.ajax, { method: 'POST', credentials: 'same-origin', body }).then((r) => r.json());
	};

	// ---------- A. chat texts for visitors ----------
	const visitor = box.querySelector('[data-vtx-tr-visitor]');
	function loadVisitor() {
		if (!visitor) return;
		post({ do: 'visitor_plan' }).then((r) => {
			if (!r || !r.success) { visitor.textContent = T.error; return; }
			visitor.innerHTML = '';
			Object.entries(r.data || {}).forEach(([code, l]) => {
				const row = document.createElement('p');
				const text = document.createElement('span');
				text.textContent = l.missing ? fmt(T.visitorRow, l.name, l.missing, l.total, num(l.tokens)) : fmt(T.visitorDone, l.name);
				row.appendChild(text);
				if (l.missing) {
					const btn = document.createElement('button');
					btn.type = 'button'; btn.className = 'button button-small'; btn.style.marginLeft = '10px';
					btn.textContent = T.translate;
					btn.addEventListener('click', () => {
						btn.disabled = true; text.textContent = T.checking;
						post({ do: 'visitor_run', lang: code }).then((res) => {
							if (!res || !res.success) { text.textContent = (res && res.data && res.data.error) || T.error; btn.disabled = false; return; }
							text.textContent = fmt(T.visitorResult, res.data.translated, res.data.failed);
							btn.remove();
						}).catch(() => { text.textContent = T.error; btn.disabled = false; });
					});
					row.appendChild(btn);
				}
				visitor.appendChild(row);
			});
		}).catch(() => { visitor.textContent = T.error; });
	}

	// ---------- B. the plugin in another language ----------
	const select = box.querySelector('[data-vtx-tr-locale]');
	const go = box.querySelector('[data-vtx-tr-plugin]');
	const status = box.querySelector('[data-vtx-tr-plugin-status]');
	const bar = box.querySelector('[data-vtx-tr-bar]');
	let total = 0, running = false;

	function plan() {
		if (!select || running) return;
		go.disabled = true; bar.hidden = true;
		status.textContent = T.checking;
		post({ do: 'plugin_plan', locale: select.value }).then((r) => {
			if (!r || !r.success) { status.textContent = (r && r.data && r.data.error) || T.error; return; }
			const d = r.data; total = d.total;
			status.textContent = d.missing ? fmt(T.missing, d.missing, d.total, num(d.tokens), d.model) : fmt(T.complete, d.total, d.total);
			go.disabled = !d.missing;
		}).catch(() => { status.textContent = T.error; });
	}

	function step(failed) {
		post({ do: 'plugin_step', locale: select.value }).then((r) => {
			if (!r || !r.success) {
				running = false; go.disabled = false; select.disabled = false;
				status.textContent = (r && r.data && r.data.error) || T.error;
				return;
			}
			const d = r.data;
			failed += d.failed || 0;
			bar.value = total ? Math.round(((total - d.left) / total) * 100) : 100;
			if (d.done) {
				running = false; select.disabled = false; bar.value = 100;
				status.textContent = failed ? fmt(T.done, failed) : T.doneAll;
				return;
			}
			status.textContent = fmt(T.progress, total - d.left, d.left);
			step(failed);
		}).catch(() => { running = false; go.disabled = false; select.disabled = false; status.textContent = T.error; });
	}

	if (select) {
		select.addEventListener('change', plan);
		go.addEventListener('click', () => {
			running = true; go.disabled = true; select.disabled = true; bar.hidden = false;
			step(0);
		});
		plan();
	}
	loadVisitor();
})();
