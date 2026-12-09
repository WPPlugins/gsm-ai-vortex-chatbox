/**
 * GSM Vortex - View Chat translation (3.1.36, includes/translate.php). 3.1.40 (author 2026-11-17): the conversation is
 * shown as written; "Translate into ..." translates it (AJAX gsm_vtx_chat_translate, saved in the log) and shows the
 * translation; a saved translation is switched on / off without a call ("Show original"). Statistics modal and the
 * single conversation page.
 */
(function () {
	'use strict';
	var D = window.gsmVtxConvo || {};

	function translate(bar, all) {
		if (bar.getAttribute('data-busy')) return;
		bar.setAttribute('data-busy', '1');
		var act = bar.querySelector('.gsm-vtx-lang-act'), busy = bar.getAttribute('data-busy-text');
		if (all && act) act.innerHTML = '<span class="gsm-vtx-lang-busy" role="status"><i aria-hidden="true"></i></span>';
		if (all && act && busy) act.firstChild.appendChild(document.createTextNode(busy));
		var body = new FormData();
		body.append('action', 'gsm_vtx_chat_translate'); body.append('nonce', D.nonce); body.append('id', bar.getAttribute('data-id'));
		if (all) body.append('all', '1');
		fetch(D.ajax, { method: 'POST', body: body, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (res) {
			if (!res || !res.success) throw new Error('failed');
			var holder = document.createElement('div');
			holder.innerHTML = res.data.html;
			var convo = bar.nextElementSibling, parent = bar.parentNode;
			// the bar + the conversation are replaced by the translated render
			if (convo && convo.classList.contains('gsm-vtx-convo')) parent.removeChild(convo);
			while (holder.firstChild) parent.insertBefore(holder.firstChild, bar);
			parent.removeChild(bar);
		}).catch(function () {
			bar.removeAttribute('data-busy');
			if (!act) return;
			act.innerHTML = '';
			var msg = document.createElement('span'); msg.className = 'gsm-vtx-lang-failed'; msg.textContent = bar.getAttribute('data-failed');
			var again = document.createElement('button'); again.type = 'button'; again.className = 'gsm-vtx-lang-btn gsm-vtx-tr-go'; again.textContent = bar.getAttribute('data-retry');
			act.appendChild(msg); act.appendChild(again);
		});
	}

	document.addEventListener('click', function (e) {
		var go = e.target.closest('.gsm-vtx-tr-go'), toggle = e.target.closest('.gsm-vtx-tr-toggle');
		if (go) { e.preventDefault(); translate(go.closest('.gsm-vtx-lang-bar'), true); }
		if (toggle) {
			e.preventDefault();
			var convo = toggle.closest('.gsm-vtx-lang-bar').nextElementSibling;
			if (!convo) return;
			var orig = convo.classList.toggle('is-original');
			toggle.textContent = toggle.getAttribute(orig ? 'data-tr' : 'data-orig');
			toggle.setAttribute('aria-pressed', orig ? 'true' : 'false');
		}
	});
})();
