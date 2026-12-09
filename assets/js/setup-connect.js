/**
 * GSM Vortex - setup wizard step 2 "Connect" (3.0)
 * Vertex / Gemini: "Connect Google account" -> popup on the hub -> project -> automatic steps (includes/setup-google.php,
 * hub App\Services\GoogleSetup). OpenAI / Claude: guided key - open the key page, paste, the key is recognized and tested
 * by itself. Every platform ends with the connection test, in which the AI writes the assistant's first greeting.
 * The wizard (admin-settings-page.php) calls gsmVtxConnect.enter() / leave(); the old fields stay as the manual way.
 * Texts: window.gsmVtxConnectConfig (gsmVtxConnectConfig()). Animations only on events (author 2.80: nothing runs in a loop).
 */
(function ($) {
	'use strict';
	var C = window.gsmVtxConnectConfig;
	if (!C) return;
	var t = C.t;
	var ajax = window.ajaxurl, nonce = '';
	var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	var S = null, timers = [], hooks = {};

	function $root() { return $('#gsm-vtx-wizard .gsm-vtx-cx'); }
	function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
	function fmt(s) { var a = [].slice.call(arguments, 1), i = 0; return String(s).replace(/%(\d\$)?[sd]/g, function (m, n) { return a[n ? parseInt(n, 10) - 1 : i++]; }); }
	function later(fn, ms) { timers.push(setTimeout(fn, ms)); }
	function clear() { timers.forEach(clearTimeout); timers = []; if (S) clearTimeout(S.next); }
	function label(p) { return C.labels[p] || p; }
	function transmit(text, kind) { if (window.gsmVtxTransmit) try { window.gsmVtxTransmit(text, kind); } catch (e) {} }

	function show(html) {
		clear();
		var $r = $root().html('<div class="gsm-vtx-cx-view">' + html + '</div>');
		var f = $r.find('[data-autofocus]')[0];
		if (f) f.focus({ preventScroll: true });
		$('#gsm-vtx-wizard .gsm-vtx-wizard-body').scrollTop(0);
	}
	function google(op, data) {
		return $.post(ajax, $.extend({ action: 'gsm_vtx_google', nonce: nonce, op: op, id: S && S.id || '' }, data || {}))
			.then(function (r) { return r && r.success ? r.data : { status: 'error', error: { code: 'hub' } }; }, function () { return { status: 'error', error: { code: 'hub' } }; });
	}

	/* ---------- Google: intro ---------- */
	var steps = {
		vertex: [['sEnableVertex', 'sEnableSub'], ['sAccount', 'sAccountSub'], ['sRole', 'sRoleSub'], ['sKeyVertex', 'sKeySub']],
		gemini: [['sEnableGemini', 'sEnableSub'], ['sKeyGemini', 'sKeySub']]
	};
	function gIntro(note) {
		show('<h3>' + esc(t.gTitle) + '</h3><p class="gsm-vtx-cx-lead">' + esc(fmt(t.gLead, label(S.provider))) + '</p>' +
			(note ? '<div class="gsm-vtx-cx-alert is-warn"><p>' + esc(note) + '</p></div>' : '') +
			'<div class="gsm-vtx-cx-panel"><ul class="gsm-vtx-cx-ticks">' + steps[S.provider].map(function (s) { return '<li>' + esc(t[s[0]]) + '</li>'; }).join('') + '</ul>' +
			'<p><button type="button" class="gsm-vtx-cx-btn is-glow is-big" data-cx="g-start" data-autofocus><span class="gsm-vtx-cx-g" aria-hidden="true">G</span>' + esc(t.gButton) + '</button></p>' +
			'<p class="gsm-vtx-cx-note"><span aria-hidden="true">&#128274;</span> ' + esc(t.gNote) + '</p></div>' +
			'<p class="gsm-vtx-cx-note"><button type="button" class="gsm-vtx-cx-link" data-cx="manual">' + esc(t.gManual) + '</button></p>');
	}

	function gStart() {
		// the popup must open inside the click (pop-up blockers); its address comes from the hub a moment later
		var w = window.open('', 'gsmvtxgoogle', 'width=520,height=720,menubar=no,toolbar=no');
		if (!w) return gIntro(t.gBlocked);
		try { w.document.title = 'Google'; w.document.body.innerHTML = '<p style="font:15px sans-serif;padding:40px;text-align:center">&hellip;</p>'; } catch (e) {}
		S.popup = w;
		gWaiting();
		google('start', { platform: S.provider }).then(function (d) {
			if (!d.id) { try { w.close(); } catch (e) {} return failure(d.error || { code: 'hub' }); }
			S.id = d.id;
			try { w.location.href = d.auth_url; } catch (e) {}
			pollConsent();
		});
	}
	function gWaiting() {
		show('<div class="gsm-vtx-cx-wait"><span class="gsm-vtx-cx-radar" aria-hidden="true"></span><div><h3>' + esc(t.gWaiting) + '</h3>' +
			'<p class="gsm-vtx-cx-lead">' + esc(t.gWaitingHint) + '</p>' +
			'<p class="gsm-vtx-cx-row"><button type="button" class="gsm-vtx-cx-btn" data-cx="g-reopen">' + esc(t.gReopen) + '</button>' +
			'<button type="button" class="gsm-vtx-cx-link" data-cx="g-cancel">' + esc(t.gCancel) + '</button></p></div></div>');
	}
	function pollConsent() {
		google('status').then(function (d) {
			if (!S || !S.id) return;
			if (d.status === 'consent' || d.status === 'busy') {
				// window closed without "Allow" -> back to the start (the hub setup simply expires)
				if (S.popup && S.popup.closed && d.status === 'consent') { if (!S.closedOnce) { S.closedOnce = true; return later(pollConsent, 1500); } return gIntro(t.gClosed); }
				return later(pollConsent, 2000);
			}
			handle(d);
		});
	}
	window.addEventListener('message', function (e) {
		if (!S || !S.id || !e.data || typeof e.data.gsmVtxGoogle === 'undefined') return;
		if (C.hub.indexOf(e.origin) !== 0) return;
		clear();
		pollConsent();
	});

	/* ---------- Google: states from the hub ---------- */
	function handle(d) {
		if (!S) return;
		if (d.status === 'projects') return gProjects(d);
		if (d.status === 'working' || d.status === 'billing') return gWorking(d);
		if (d.status === 'done') return gDone(d);
		if (d.status === 'expired') return failure({ code: 'expired' });
		if (d.status === 'busy') return later(poll, 3000);
		failure(d.error || { code: 'hub' });
	}
	function poll() { google('status').then(handle); }

	function gProjects(d) {
		S.email = d.email;
		var list = d.projects || [], vertex = S.provider === 'vertex';
		var hasCard = list.some(function (p) { return p.billing === true; });
		S.project = vertex ? (hasCard ? list[0].id : '') : (list.length ? list[0].id : '');
		// 3.0.1: the project the chat uses now goes first and is preselected (a live shop keeps its billing and region)
		var inUse = list.filter(function (p) { return p.id === C.currentProject; })[0];
		if (inUse) { list = [inUse].concat(list.filter(function (p) { return p !== inUse; })); S.project = inUse.id; }
		var row = function (id, name, code, chip) {
			var on = S.project === id;
			return '<button type="button" role="radio" aria-checked="' + on + '" class="gsm-vtx-cx-proj' + (on ? ' is-on' : '') + '" data-cx="g-proj" data-id="' + esc(id) + '">' +
				'<span class="gsm-vtx-cx-dot"></span><span><strong>' + esc(name) + '</strong>' + (code ? '<br><code>' + esc(code) + '</code>' : '') + '</span>' + chip + '</button>';
		};
		var chip = function (p) {
			if (p.id === C.currentProject) return '<span class="gsm-vtx-cx-chip is-ok">' + esc(t.gInUse) + '</span>';
			if (!vertex || p.billing === null) return '';
			return p.billing ? '<span class="gsm-vtx-cx-chip is-ok">' + esc(t.gCardOk) + '</span>' : '<span class="gsm-vtx-cx-chip is-warn">' + esc(t.gNoCard) + '</span>';
		};
		show('<h3>' + esc(t.gProjects) + '</h3><p class="gsm-vtx-cx-lead">' + esc(fmt(t.gProjectsLead, d.email || 'Google')) + '</p>' +
			'<div class="gsm-vtx-cx-projs" role="radiogroup">' + list.map(function (p) { return row(p.id, p.name, p.id !== p.name ? p.id : '', chip(p)); }).join('') +
			row('', t.gNewProject, '', '<span class="gsm-vtx-cx-chip is-new">' + esc(t.gNew) + '</span>') + '</div>' +
			'<p class="gsm-vtx-cx-row"><button type="button" class="gsm-vtx-cx-btn is-glow" data-cx="g-go" data-autofocus>' + esc(t.gGo) + '</button>' +
			'<button type="button" class="gsm-vtx-cx-link" data-cx="g-cancel">' + esc(t.gCancel) + '</button></p>');
	}

	function stepText(key) {
		var v = S.provider === 'vertex';
		var map = {
			project: ['sProject', 'sProjectSub'], billing: ['sBilling', 'sBillingSub'],
			enable: [v ? 'sEnableVertex' : 'sEnableGemini', 'sEnableSub'], account: ['sAccount', 'sAccountSub'],
			role: ['sRole', 'sRoleSub'], key: [v ? 'sKeyVertex' : 'sKeyGemini', 'sKeySub'], revoke: ['sRevoke', 'sRevokeSub']
		}[key] || [key, ''];
		return [t[map[0]] || map[0], t[map[1]] || ''];
	}
	function timeline(list) {
		return '<ol class="gsm-vtx-cx-timeline">' + list.map(function (s) {
			var x = stepText(s.key);
			return '<li class="is-' + s.state + '"><span class="gsm-vtx-cx-node">' + (s.state === 'done' ? '&#10003;' : s.state === 'stop' ? '!' : '') + '</span><span>' + esc(x[0]) +
				(s.key === 'project' && S.projectName ? ' <code>' + esc(S.projectName) + '</code>' : '') + '<small>' + esc(x[1]) + '</small></span></li>';
		}).join('') + '</ol>';
	}
	function gWorking(d) {
		S.projectName = d.project;
		var list = (d.steps || []).concat([{ key: 'revoke', state: 'wait' }]);
		var $tl = $root().find('.gsm-vtx-cx-timeline');
		var html = timeline(list);
		if ($tl.length && !d.billing) {
			$tl.replaceWith(html); // same view: only the step states change (each finished step pops)
			$root().find('.gsm-vtx-cx-billing').remove();
		} else {
			show('<h3>' + esc(fmt(t.gWorking, label(S.provider))) + '</h3><p class="gsm-vtx-cx-lead">' + esc(t.gWorkingLead) + '</p>' + html + '<div class="gsm-vtx-cx-extra"></div>' +
				'<p class="gsm-vtx-cx-row"><button type="button" class="gsm-vtx-cx-link" data-cx="g-cancel">' + esc(t.gCancel) + '</button></p>');
		}
		if (d.billing) {
			var b = d.billing;
			$root().find('.gsm-vtx-cx-extra').html('<div class="gsm-vtx-cx-alert is-warn gsm-vtx-cx-billing"><h4>' + esc(t.bTitle) + '</h4><p>' + esc(t.bText) + '</p>' +
				(b.error ? '<p class="gsm-vtx-cx-small">' + esc(b.error) + '</p>' : '') +
				'<p class="gsm-vtx-cx-row">' + (b.accounts || []).map(function (a) { return '<button type="button" class="gsm-vtx-cx-btn is-glow" data-cx="g-bill" data-id="' + esc(a.id) + '">' + esc(fmt(t.bUse, a.name)) + '</button>'; }).join('') +
				'<a class="gsm-vtx-cx-btn' + ((b.accounts || []).length ? '' : ' is-glow') + '" href="' + esc(b.link) + '" target="_blank" rel="noopener">' + esc(t.bLink) + ' &#8599;</a>' +
				'<span class="gsm-vtx-cx-polling">' + esc(t.bPolling) + '</span></p></div>');
			return later(poll, 5000);
		}
		later(poll, 900);
	}

	function gDone(d) {
		S.id = '';
		S.pending = true; // the new key is kept aside on the site; the test makes it the chat's key only when it works
		S.fresh = Date.now();
		S.tries = 0;
		if (d.location) hooks.panel().find('.gsm-vtx-field-location').val(d.location);
		hooks.panel().find('.gsm-vtx-field-json, .gsm-vtx-field-key').val(''); // the key is saved on the server - the test uses it
		var $tl = $root().find('.gsm-vtx-cx-timeline');
		if ($tl.length) $tl.replaceWith(timeline((d.steps || []).concat([{ key: 'revoke', state: 'done' }])));
		later(test, reduced ? 0 : 900);
	}

	/* ---------- OpenAI / Claude: guided key ---------- */
	var formats = {
		anthropic: /^sk-ant-[A-Za-z0-9_\-]{20,}$/,
		openai: /^sk-(?!ant-)[A-Za-z0-9_\-]{20,}$/,
		gemini: /^AIza[0-9A-Za-z_\-]{30,}$/
	};
	function keyFlow() {
		var k = C.keys[S.provider];
		var model = hooks.panel().find('.gsm-vtx-field-model option:selected').text().replace(' ★', '');
		show('<h3>' + esc(fmt(t.kTitle, label(S.provider))) + '</h3><p class="gsm-vtx-cx-lead">' + esc(fmt(t.kLead, k.company)) + '</p>' +
			'<div class="gsm-vtx-cx-keysteps">' +
			'<div class="gsm-vtx-cx-kstep is-active" data-k="1"><span class="gsm-vtx-cx-num">1</span><div><h4>' + esc(t.k1Title) + '</h4><p>' + esc(t.k1Text) + '</p>' +
			'<p class="gsm-vtx-cx-row"><a class="gsm-vtx-cx-btn is-glow" href="' + esc(k.url) + '" target="_blank" rel="noopener" data-cx="k-open">' + esc(t.k1Button) + ' &#8599;</a>' +
			'<span class="gsm-vtx-cx-copy"><span>' + esc(t.k1Name) + '</span><button type="button" data-cx="copy" data-text="' + esc(t.k1Name) + '">' + esc(t.copy) + '</button></span></p>' +
			'<p class="gsm-vtx-cx-small">' + esc(t.k1Tip) + '</p></div></div>' +
			'<div class="gsm-vtx-cx-kstep" data-k="2"><span class="gsm-vtx-cx-num">2</span><div><h4>' + esc(t.k2Title) + '</h4><p>' + esc(t.k2Text) + '</p>' +
			'<div class="gsm-vtx-cx-keyfield"><input type="text" id="gsm-vtx-cx-key" spellcheck="false" autocomplete="off" placeholder="' + esc(k.sample) + '" aria-label="' + esc(t.kField) + '"></div>' +
			'<p class="gsm-vtx-cx-detect" aria-live="polite"></p><p class="gsm-vtx-cx-small">' + esc(fmt(t.kModel, model)) + '</p></div></div></div>' +
			'<p class="gsm-vtx-cx-note"><button type="button" class="gsm-vtx-cx-link" data-cx="manual">' + esc(t.eManual) + '</button></p>');
		$('#gsm-vtx-cx-key').on('input paste', function () { var el = this; setTimeout(function () { checkKey($.trim(el.value)); }, 0); });
	}
	function checkKey(v) {
		var $f = $root().find('.gsm-vtx-cx-keyfield'), $d = $root().find('.gsm-vtx-cx-detect');
		$f.removeClass('is-ok is-bad is-wait');
		$d.removeClass('is-ok is-bad is-info').empty();
		if (!v) return;
		var other = S.provider === 'openai' ? 'anthropic' : 'openai';
		if (formats[other].test(v)) {
			$f.addClass('is-bad');
			return $d.addClass('is-info').html(esc(fmt(t.kOther, label(other))) + ' <button type="button" class="gsm-vtx-cx-link" data-cx="switch" data-p="' + other + '">' + esc(fmt(t.kSwitch, label(other))) + '</button>');
		}
		if (formats.gemini.test(v)) { $f.addClass('is-bad'); return $d.addClass('is-info').text(t.kGemini); }
		if (!formats[S.provider].test(v)) {
			if (v.length > 12) { $f.addClass('is-bad'); $d.addClass('is-bad').text(fmt(t.kBad, label(S.provider), C.keys[S.provider].sample.replace('...', ''))); }
			return;
		}
		$f.addClass('is-ok');
		$d.addClass('is-ok').text('✓ ' + fmt(t.kOk, label(S.provider)));
		$root().find('[data-k="1"]').addClass('is-done').removeClass('is-active');
		hooks.panel().find('.gsm-vtx-field-key').val(v);
		S.key = v;
		later(test, reduced ? 0 : 800);
	}

	/* ---------- connection test (all platforms) ---------- */
	function test() {
		var p = S.provider, google = p === 'vertex' || p === 'gemini';
		if (S.tries && $root().find('.gsm-vtx-cx-svg').length) { $root().find('.gsm-vtx-cx-extra').empty(); return testCall(p, google); } // waiting for Google: same view
		show('<h3>' + esc(t.tTitle) + '</h3><p class="gsm-vtx-cx-lead">' + esc(t.tLead) + '</p>' +
			'<div class="gsm-vtx-cx-link-wrap"><svg class="gsm-vtx-cx-svg" viewBox="0 0 560 150" role="img" aria-label="' + esc(t.tTitle) + '">' +
			'<path class="gsm-vtx-cx-beam" d="M150 64 C 240 30, 320 30, 410 64"/><path class="gsm-vtx-cx-beam is-back" d="M150 86 C 240 120, 320 120, 410 86"/>' +
			'<rect class="gsm-vtx-cx-nodebox" x="10" y="35" width="140" height="80" rx="16"/><text x="80" y="70" text-anchor="middle">' + esc(t.tShop) + '</text><text class="is-sub" x="80" y="90" text-anchor="middle">' + esc(C.host) + '</text>' +
			'<rect class="gsm-vtx-cx-nodebox" x="410" y="35" width="140" height="80" rx="16"/><text x="480" y="70" text-anchor="middle">' + esc(label(p).replace(/ \(.*\)/, '')) + '</text><text class="is-sub" x="480" y="90" text-anchor="middle">' + esc(google ? t.tYourProject : t.tYourKey) + '</text>' +
			'<rect class="gsm-vtx-cx-ring" x="410" y="35" width="140" height="80" rx="16"/></svg></div>' +
			'<div class="gsm-vtx-cx-term" role="log" aria-live="polite"><div class="gsm-vtx-cx-term-head"><i></i><i></i><i></i><span>' + esc(t.lTitle) + '</span></div><ol></ol></div><p class="gsm-vtx-cx-status">' + esc(t.tSending) + '</p><div class="gsm-vtx-cx-extra"></div>');
		if (S.tries) waiting();
		else later(function () { $root().find('.gsm-vtx-cx-status').text(t.tWaiting); }, 1100);
		testCall(p, google);
	}
	function testCall(p, google) {
		var $panel = hooks.panel(), model = hooks.model($panel);
		var loc = google && p === 'vertex' ? ($panel.find('.gsm-vtx-field-location').val() || 'global') : '';
		term(fmt(loc ? t.lSendLoc : t.lSend, label(p).replace(/ \(.*\)/, ''), model, loc), 'run');
		var started = Date.now();
		S.busy = true;
		$.post(ajax, {
			action: 'gsm_vtx_test_connection', nonce: nonce, provider: p, model: model, hello: 1, pending: S.pending ? 1 : '',
			key: google ? '' : (S.key || ''), json: '', location: $panel.find('.gsm-vtx-field-location').val() || ''
		}).always(function () { if (S) S.busy = false; }).then(function (r) {
			// at least ~1.6 s of the "signal" so the moment can be seen
			later(function () { r && r.success ? connected(r.data) : testFailed(r && r.data || {}); }, Math.max(0, (reduced ? 0 : 1600) - (Date.now() - started)));
		}, function () { testFailed({ message: t.e_hub }); });
	}
	// waiting for Google to switch the new key on (1-7 min): elapsed time, a bar and a calm word that changes now and then,
	// so the owner sees it is not stuck and stays on the page
	function waiting() {
		var $r = $root(), $w = $r.find('.gsm-vtx-cx-hold');
		$r.find('.gsm-vtx-cx-status').empty();
		if (!$w.length) {
			$w = $('<div class="gsm-vtx-cx-hold" aria-live="polite"><h4></h4><p class="gsm-vtx-cx-hold-text"></p>' +
				'<div class="gsm-vtx-cx-hold-bar"><i></i></div><p class="gsm-vtx-cx-hold-meta"></p><p class="gsm-vtx-cx-hold-tip"></p>' +
				'<p class="gsm-vtx-cx-row is-center"><button type="button" class="gsm-vtx-cx-btn" data-cx="wait-check"></button></p></div>');
			$w.find('h4').text(t.wTitle); $w.find('.gsm-vtx-cx-hold-text').text(t.wText);
			$r.find('.gsm-vtx-cx-status').after($w);
			(function tick() {
				var $x = $root().find('.gsm-vtx-cx-hold');
				if (!S || !$x.length) return;
				var sec = Math.floor((Date.now() - S.fresh) / 1000), tips = [t.wTip1, t.wTip2, t.wTip3, t.wTip4];
				$x.find('.gsm-vtx-cx-hold-bar i').css('width', Math.min(96, sec / 420 * 100) + '%');
				$x.find('.gsm-vtx-cx-hold-meta').text(fmt(t.wMeta, Math.floor(sec / 60) + ':' + ('0' + sec % 60).slice(-2), S.tries));
				$x.find('[data-cx="wait-check"]').prop('disabled', !!S.busy).toggleClass('is-busy', !!S.busy).text(S.busy ? t.wChecking : t.wCheck);
				$x.find('.gsm-vtx-cx-hold-tip').text(sec >= 420 ? t.wLong : tips[Math.floor(sec / 20) % tips.length]);
				later(tick, 1000);
			})();
		}
	}
	// ship's log under the link animation: what the wizard does right now, with the time (kept in S.log, so a retry in the
	// same view or a redraw keeps the lines)
	function term(text, kind) {
		if (!S) return;
		var d = new Date(), time = ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2) + ':' + ('0' + d.getSeconds()).slice(-2);
		S.log = (S.log || []).concat([[time, String(text), kind || '']]).slice(-40);
		var $ol = $root().find('.gsm-vtx-cx-term ol');
		if (!$ol.length) return;
		$ol.html(S.log.map(function (l) { return '<li class="is-' + esc(l[2]) + '"><time>' + esc(l[0]) + '</time><span>' + esc(l[1]) + '</span></li>'; }).join(''));
		$ol[0].scrollTop = $ol[0].scrollHeight;
	}
	function short(s) { s = String(s).replace(/\s+/g, ' ').replace(/projects\/[^/ ]+\/locations\/[^/ ]+\/publishers\/google\/models\//, ''); return s.length > 140 ? s.slice(0, 137) + '...' : s; }
	function connected(data) {
		term(data.message || t.lOk, 'ok');
		$root().find('.gsm-vtx-cx-hold').remove();
		var $w = $root().find('.gsm-vtx-cx-link-wrap').addClass('is-connected');
		$root().find('.gsm-vtx-cx-status').text(data.message || '');
		transmit(data.message || label(S.provider), 'ok');
		hooks.connected();
		later(function () { done(data.text || ''); }, reduced || !$w.length ? 0 : 1400);
	}
	function done(text) {
		var sparks = '';
		for (var i = 0; i < 14 && !reduced; i++) {
			var a = i / 14 * Math.PI * 2;
			sparks += '<i class="gsm-vtx-cx-spark" style="--x:' + Math.round(Math.cos(a) * 120) + 'px;--y:' + Math.round(Math.sin(a) * 90) + 'px;animation-delay:' + (i % 3) * 60 + 'ms"></i>';
		}
		show('<div class="gsm-vtx-cx-done"><div class="gsm-vtx-cx-burst" aria-hidden="true">&#10003;</div>' + sparks + '<h3>' + esc(fmt(t.dTitle, label(S.provider))) + '</h3>' +
			(text ? '<p class="gsm-vtx-cx-lead">' + esc(t.dLead) + '</p>' : '') + '</div>' +
			(text ? '<div class="gsm-vtx-cx-chat"><header>' + esc(C.shop) + ' <span>' + esc(t.dAi) + '</span></header><div class="gsm-vtx-cx-bubble"></div></div>' : '') +
			'<p class="gsm-vtx-cx-row is-center"><button type="button" class="gsm-vtx-cx-link" data-cx="change">' + esc(t.dChange) + '</button>' +
			'<button type="button" class="gsm-vtx-cx-btn is-glow" data-cx="next" data-autofocus>' + esc(t.dNext) + '</button></p>');
		if (!text) return;
		var el = $root().find('.gsm-vtx-cx-bubble')[0], n = reduced ? text.length : 0;
		(function type() {
			el.innerHTML = esc(text.slice(0, n)) + (n < text.length ? '<span class="gsm-vtx-cx-caret"></span>' : '');
			if (n++ < text.length) later(type, 14 + Math.random() * 26);
		})();
	}
	function testFailed(data) {
		var p = S.provider, kind = data.kind || '', keyed = !!C.keys[p];
		// 3.1.28: the key works, but this model is not in the project (Google gives old models such as 2.5 only to OLD projects;
		// a new project -> 404 "Publisher model ... not found") - go on with the next model from the hub list at once
		// instead of waiting 8 minutes for a key that is already on; the wait below stays for when no model is left
		if (S.pending && kind === 'model') {
			var $ms = hooks.panel().find('.gsm-vtx-field-model'), was = $ms.val();
			S.modelTried = S.modelTried || {}; S.modelTried[was] = 1;
			var nextModel = (C.modelOrder[p] || []).filter(function (id) { return !S.modelTried[id] && $ms.find('option[value="' + id + '"]').length; })[0];
			if (nextModel) {
				term(fmt(t.lNoModel, was), 'warn'); term(fmt(t.lNextModel, nextModel), 'run');
				$ms.val(nextModel);
				$root().find('.gsm-vtx-cx-hold').remove();
				$root().find('.gsm-vtx-cx-status').text(fmt(t.wModel, was, nextModel));
				return later(test, 1500);
			}
		}
		// a key Google created a moment ago: "Invalid JWT", "permission denied" or "model not found" for 1-7 minutes while
		// Google switches the key / role / API on - keep checking every 10 s (the chat still runs on the current key)
		if (S.pending && Date.now() - S.fresh < 8 * 60000 && (kind === 'auth' || kind === 'model' || /JWT|permission|denied|not found|PERMISSION_DENIED/i.test(data.detail || ''))) {
			S.tries++;
			term(fmt(t.lNotYet, short(data.detail || data.message || kind)), 'warn');
			term(t.lRetry, 'dim');
			waiting();
			S.next = setTimeout(test, 10000); // own handle: "Check now" can run it at once
			return;
		}
		// busy platform (overloaded model, 5xx): one quiet retry before showing anything
		// (not after a timeout: the platform already had 45 s - the lighter model is offered at once)
		if ((kind === 'server' || kind === 'quota') && !S.retried && !(keyed && kind === 'quota') && !/timed? ?out/i.test(data.detail || '')) {
			S.retried = true;
			term(fmt(t.lBusy, short(data.detail || data.message || kind)), 'warn');
			$root().find('.gsm-vtx-cx-status').text(t.xBusy);
			return later(test, 4000);
		}
		var $sel = hooks.panel().find('.gsm-vtx-field-model');
		var alt = (C.modelOrder[p] || []).filter(function (id) { return id !== $sel.val(); })[0]; // the next choice from the hub list
		var offerAlt = (kind === 'server' || kind === 'quota' || kind === 'model') && alt && $sel.val() !== alt && $sel.find('option[value="' + alt + '"]').length;
		$root().find('.gsm-vtx-cx-hold').remove();
		term(data.message || t.xOther, 'bad');
		if (data.detail) term(short(data.detail), 'dim');
		transmit(data.message || t.xOther, 'bad');
		$root().find('.gsm-vtx-cx-beam.is-back').remove();
		$root().find('.gsm-vtx-cx-link-wrap').addClass('is-failed');
		$root().find('.gsm-vtx-cx-status').empty();
		var box;
		if (keyed && (kind === 'credit' || kind === 'quota')) {
			box = '<div class="gsm-vtx-cx-alert is-warn"><h4>' + esc(fmt(t.xCredit, label(p))) + '</h4><p>' + esc(t.xCreditText) + '</p>' +
				'<p class="gsm-vtx-cx-row"><a class="gsm-vtx-cx-btn is-glow" href="' + esc(C.keys[p].billing) + '" target="_blank" rel="noopener" data-cx="credit">' + esc(t.xCreditBtn) + ' &#8599;</a>' +
				'<button type="button" class="gsm-vtx-cx-btn" data-cx="retest">' + esc(t.eRetry) + '</button><span class="gsm-vtx-cx-polling">' + esc(t.xCreditWait) + '</span></p></div>';
			S.waitCredit = true;
		} else if (keyed && kind === 'auth') {
			box = '<div class="gsm-vtx-cx-alert is-bad"><h4>' + esc(fmt(t.xAuth, label(p))) + '</h4><p>' + esc(t.xAuthText) + '</p>' +
				'<p class="gsm-vtx-cx-row"><button type="button" class="gsm-vtx-cx-btn is-glow" data-cx="rekey">' + esc(t.xAuthBtn) + '</button>' +
				'<a class="gsm-vtx-cx-btn" href="' + esc(C.keys[p].url) + '" target="_blank" rel="noopener">' + esc(t.k1Button) + ' &#8599;</a></p></div>';
		} else {
			box = '<div class="gsm-vtx-cx-alert is-bad"><h4>' + esc(t.xOther) + '</h4><p>' + esc(data.message || t.e_hub) + '</p>' +
				(data.detail ? '<p class="gsm-vtx-cx-small">' + esc(data.detail) + '</p>' : '') +
				'<p class="gsm-vtx-cx-row">' + (offerAlt ? '<button type="button" class="gsm-vtx-cx-btn is-glow" data-cx="altmodel" data-m="' + esc(alt) + '">' + esc(fmt(t.xOtherModel, alt)) + '</button>' : '') +
				'<button type="button" class="gsm-vtx-cx-btn' + (offerAlt ? '' : ' is-glow') + '" data-cx="retest">' + esc(t.eRetry) + '</button>' +
				'<button type="button" class="gsm-vtx-cx-btn" data-cx="manual">' + esc(t.eManual) + '</button></p></div>';
		}
		$root().find('.gsm-vtx-cx-extra').html(box);
	}

	/* ---------- errors of the Google setup ---------- */
	function failure(err) {
		if (S) S.id = '';
		var code = err.code || 'google';
		transmit(t['e_' + code] || t.e_google, 'bad');
		if (code === 'google_off') return manual();
		show('<div class="gsm-vtx-cx-alert is-bad"><h4>' + esc(t.eTitle) + '</h4><p>' + esc(t['e_' + code] || t.e_google) + '</p>' +
			(err.message ? '<p class="gsm-vtx-cx-small">' + esc(err.message) + '</p>' : '') +
			'<p class="gsm-vtx-cx-row"><button type="button" class="gsm-vtx-cx-btn is-glow" data-cx="g-intro" data-autofocus>' + esc(t.eRetry) + '</button>' +
			(err.link ? '<a class="gsm-vtx-cx-btn" href="' + esc(err.link) + '" target="_blank" rel="noopener">' + esc(t.eOpen) + ' &#8599;</a>' : '') +
			'<button type="button" class="gsm-vtx-cx-btn" data-cx="manual">' + esc(t.eManual) + '</button></p></div>');
	}

	function manual() {
		clear();
		$root().empty();
		hooks.manual();
	}
	function cancelHub() {
		if (S && S.id) { google('cancel'); S.id = ''; }
		if (S && S.popup && !S.popup.closed) try { S.popup.close(); } catch (e) {}
	}

	/* ---------- clicks ---------- */
	$(document).on('click', '#gsm-vtx-wizard [data-cx]', function (e) {
		if (!S) return;
		var $b = $(this), a = $b.data('cx');
		if (a === 'k-open' || a === 'credit') {
			// back from the other tab: the field is waiting / the credit is checked again
			S.awayFor = a;
			if (a === 'k-open') later(function () { $root().find('[data-k="2"]').addClass('is-active'); $root().find('.gsm-vtx-cx-keyfield').addClass('is-wait'); }, 300);
			return;
		}
		e.preventDefault();
		if (a === 'g-start') gStart();
		else if (a === 'g-reopen') { cancelHub(); gStart(); }
		else if (a === 'g-cancel') { cancelHub(); gIntro(); }
		else if (a === 'g-intro') gIntro();
		else if (a === 'g-proj') { S.project = String($b.data('id')); $root().find('.gsm-vtx-cx-proj').removeClass('is-on').attr('aria-checked', 'false'); $b.addClass('is-on').attr('aria-checked', 'true'); }
		else if (a === 'g-go') { $b.prop('disabled', true); google('choose', { project: S.project }).then(handle); }
		else if (a === 'g-bill') { $b.prop('disabled', true); clear(); google('billing', { account: String($b.data('id')) }).then(handle); }
		else if (a === 'manual') manual();
		else if (a === 'switch') hooks.switchTo(String($b.data('p')), $.trim($('#gsm-vtx-cx-key').val()));
		else if (a === 'wait-check') { if (S.busy) return; clearTimeout(S.next); term(t.lCheckNow, 'dim'); $(this).prop('disabled', true).addClass('is-busy').text(t.wChecking); test(); }
		else if (a === 'retest') { S.waitCredit = false; S.retried = true; test(); }
		else if (a === 'altmodel') { hooks.panel().find('.gsm-vtx-field-model').val(String($b.data('m'))).trigger('change'); S.retried = false; test(); }
		else if (a === 'rekey') { S.key = ''; hooks.panel().find('.gsm-vtx-field-key').val(''); keyFlow(); $('#gsm-vtx-cx-key').focus(); }
		else if (a === 'next') hooks.next();
		else if (a === 'change') hooks.back();
		else if (a === 'copy') {
			var txt = String($b.data('text')), old = $b.text(), ok = function () { $b.text(t.copied); setTimeout(function () { $b.text(old); }, 1400); };
			if (navigator.clipboard) navigator.clipboard.writeText(txt).then(ok, ok); else ok();
		}
	});
	$(window).on('focus', function () {
		if (!S || !S.awayFor) return;
		var away = S.awayFor;
		S.awayFor = '';
		if (away === 'k-open') { var f = document.getElementById('gsm-vtx-cx-key'); if (f && !f.value) f.focus(); }
		if (away === 'credit' && S.waitCredit) { S.waitCredit = false; test(); }
	});

	window.gsmVtxConnect = {
		/** Wizard step 2 opened for a platform. h: panel(), model($panel), connected(), manual(), next(), back(), switchTo(p, key) */
		enter: function (provider, h, prefilledKey) {
			hooks = h;
			nonce = h.nonce;
			ajax = h.ajax || ajax;
			cancelHub();
			S = { provider: provider };
			$root().prop('hidden', false);
			if (C.keys[provider]) {
				keyFlow();
				if (prefilledKey) { $('#gsm-vtx-cx-key').val(prefilledKey); checkKey(prefilledKey); }
			} else if (C.google === false) {
				manual(); // 3.1.4: the hub does not offer "Connect Google account" to this site yet -> the guided manual key
			} else {
				gIntro();
			}
		},
		leave: function () { cancelHub(); clear(); S = null; }
	};
})(jQuery);
