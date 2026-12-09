/**
 * GSM Vortex - admin "console" (2.80): readouts, transmissions, shortcuts, scan bar, optional UI sounds, rivets
 * Presentation only. Config in window.gsmVtxConsole (includes/admin-console.php). Sounds are on by default (author) - the
 * speaker button mutes them, remembered in this browser; nothing loops - every effect runs once on an event.
 */
jQuery(function ($) {
	var C = window.gsmVtxConsole || {}, t = C.i18n || {};
	var $wrap = $('.gsm-vtx-space.wrap').first();
	if (!$wrap.length) return;
	var store = function (key, value) {
		try { if (value === undefined) return localStorage.getItem(key); localStorage.setItem(key, value); } catch (e) { return null; }
	};

	/* tab art: a masked <i> in a wrapper, so the glow is not cut off by the mask (CSS --vx-art per tab) */
	$wrap.find('.gsm-vtx-tab-content').each(function () {
		if ($(this).children('.gsm-vtx-art').length) return;
		// 3.1.62: the Languages dish sends a signal - its own layers (admin-space.css "Languages tab art")
		const beam = this.id === 'gsm-tab-languages' ? '<b class="gsm-vtx-beam-halo"></b><b class="gsm-vtx-beam"></b><b class="gsm-vtx-beam-ping"></b>' : '';
		// 3.1.62: moving parts of every tab art (admin-space.css "moving tab art"); unused layers stay display: none
		const layers = '<b class="gsm-vtx-l gsm-vtx-l1"></b><b class="gsm-vtx-l gsm-vtx-l2"></b><b class="gsm-vtx-l gsm-vtx-l3"></b><b class="gsm-vtx-l gsm-vtx-l4"></b>';
		$(this).append('<span class="gsm-vtx-art" aria-hidden="true"><i></i>' + layers + beam + '</span>');
	});

	/* rivets on the frame */
	$('.gsm-vtx-space.wrap').each(function () { if (!$(this).children('.gsm-vtx-rivets').length) $(this).prepend('<span class="gsm-vtx-rivets" aria-hidden="true"><i></i><i></i><i></i><i></i></span>'); });

	/* ---------- sounds: tiny tones made in the browser (no audio files), on until muted ---------- */
	var audio = null, soundOn = store('gsm_vtx_sound') !== '0';
	function tone(freq, ms, type, vol, slide) {
		if (!soundOn) return;
		try {
			audio = audio || new (window.AudioContext || window.webkitAudioContext)();
			var o = audio.createOscillator(), g = audio.createGain(), now = audio.currentTime;
			o.type = type || 'square'; o.frequency.setValueAtTime(freq, now);
			if (slide) o.frequency.exponentialRampToValueAtTime(slide, now + ms / 1000);
			g.gain.setValueAtTime(vol || 0.035, now); g.gain.exponentialRampToValueAtTime(0.0001, now + ms / 1000);
			o.connect(g); g.connect(audio.destination); o.start(now); o.stop(now + ms / 1000 + 0.02);
		} catch (e) {}
	}
	// accordion = hydraulic spaceship door (author: "zzzzuzuup psst" and the opposite): opening = wobbling motor sliding up,
	// with the door scraping along its rail, then a short hiss; closing = the hiss (rising, pressure in), then motor + rail down.
	// Unlock (chunk, click-click) before opening, lock (click-click, chunk) after closing
	function hatch(opening) {
		if (!soundOn) return;
		try {
			audio = audio || new (window.AudioContext || window.webkitAudioContext)();
			var now = audio.currentTime;
			var noise = function (at, len, type, f0, f1, vol, attack) {
				var buf = audio.createBuffer(1, Math.ceil(audio.sampleRate * len), audio.sampleRate), d = buf.getChannelData(0);
				for (var i = 0; i < d.length; i++) d[i] = Math.random() * 2 - 1;
				var src = audio.createBufferSource(), f = audio.createBiquadFilter(), g = audio.createGain();
				src.buffer = buf; f.type = type; f.Q.value = 0.9;
				f.frequency.setValueAtTime(f0, at); f.frequency.exponentialRampToValueAtTime(f1, at + len);
				g.gain.setValueAtTime(0.0001, at); g.gain.exponentialRampToValueAtTime(vol, at + attack); g.gain.exponentialRampToValueAtTime(0.0001, at + len);
				src.connect(f); f.connect(g); g.connect(audio.destination); src.start(at); src.stop(at + len + 0.02);
			};
			var motor = function (at, len, f0, f1) {
				var o = audio.createOscillator(), o2 = audio.createOscillator(), lp = audio.createBiquadFilter(), g = audio.createGain();
				o.type = 'sawtooth'; o2.type = 'square';
				o.frequency.setValueAtTime(f0, at); o.frequency.exponentialRampToValueAtTime(f1, at + len);
				o2.frequency.setValueAtTime(f0 * 1.51, at); o2.frequency.exponentialRampToValueAtTime(f1 * 1.51, at + len); // a little alien detune
				lp.type = 'lowpass'; lp.Q.value = 6;
				lp.frequency.setValueAtTime(f0 < f1 ? 300 : 900, at); lp.frequency.exponentialRampToValueAtTime(f0 < f1 ? 900 : 300, at + len);
				g.gain.setValueAtTime(0.0001, at); g.gain.exponentialRampToValueAtTime(0.034, at + 0.05); g.gain.setValueAtTime(0.034, at + len - 0.07); g.gain.exponentialRampToValueAtTime(0.0001, at + len);
				var wob = audio.createOscillator(), wobAmp = audio.createGain(), vca = audio.createGain(); // the "zu-zu": tremolo that speeds up / slows down
				wob.frequency.setValueAtTime(f0 < f1 ? 9 : 22, at); wob.frequency.linearRampToValueAtTime(f0 < f1 ? 22 : 9, at + len);
				wobAmp.gain.value = 0.45; vca.gain.value = 0.55;
				wob.connect(wobAmp); wobAmp.connect(vca.gain);
				o.connect(lp); o2.connect(lp); lp.connect(vca); vca.connect(g); g.connect(audio.destination);
				[o, o2, wob].forEach(function (x) { x.start(at); x.stop(at + len + 0.02); });
			};
			var slide = function (at, len, up) { // metal sliding along a rail: grainy noise under the motor
				var buf = audio.createBuffer(1, Math.ceil(audio.sampleRate * len), audio.sampleRate), d = buf.getChannelData(0), grain = 0;
				for (var i = 0; i < d.length; i++) { if (i % 160 === 0) grain = 0.35 + Math.random() * 0.65; d[i] = (Math.random() * 2 - 1) * grain; }
				var src = audio.createBufferSource(), f = audio.createBiquadFilter(), g = audio.createGain();
				src.buffer = buf; f.type = 'bandpass'; f.Q.value = 2.5;
				f.frequency.setValueAtTime(up ? 900 : 2100, at); f.frequency.exponentialRampToValueAtTime(up ? 2100 : 900, at + len);
				g.gain.setValueAtTime(0.0001, at); g.gain.exponentialRampToValueAtTime(0.028, at + 0.08); g.gain.setValueAtTime(0.028, at + len - 0.1); g.gain.exponentialRampToValueAtTime(0.0001, at + len);
				src.connect(f); f.connect(g); g.connect(audio.destination); src.start(at); src.stop(at + len + 0.02);
			};
			var latch = function (at, locking) { // the bolt: two metal clicks + a low "chunk" (unlock: chunk first, lock: chunk last)
				var click = function (t, f, vol) {
					noise(t, 0.035, 'bandpass', f, f * 0.7, vol, 0.002);
					var o = audio.createOscillator(), g = audio.createGain();
					o.type = 'square'; o.frequency.setValueAtTime(f * 0.5, t);
					g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(vol * 0.4, t + 0.002); g.gain.exponentialRampToValueAtTime(0.0001, t + 0.03);
					o.connect(g); g.connect(audio.destination); o.start(t); o.stop(t + 0.04);
				};
				var chunk = function (t) {
					var o = audio.createOscillator(), g = audio.createGain();
					o.type = 'sine'; o.frequency.setValueAtTime(locking ? 150 : 95, t); o.frequency.exponentialRampToValueAtTime(locking ? 45 : 70, t + 0.12);
					g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(0.13, t + 0.006); g.gain.exponentialRampToValueAtTime(0.0001, t + 0.14);
					o.connect(g); g.connect(audio.destination); o.start(t); o.stop(t + 0.16);
					noise(t, 0.07, 'lowpass', 1100, 250, 0.06, 0.003);
				};
				if (locking) { click(at, 3200, 0.07); click(at + 0.05, 2400, 0.08); chunk(at + 0.09); }
				else { chunk(at); click(at + 0.09, 2400, 0.08); click(at + 0.13, 3200, 0.07); }
			};
			if (opening) {
				latch(now, false);											// unlock
				now += 0.2;
				slide(now + 0.03, 0.39, true);
				motor(now, 0.42, 58, 175);									// zzzzuzuup
				noise(now + 0.4, 0.2, 'highpass', 5600, 3000, 0.04, 0.008);	// psst
			} else {
				noise(now, 0.2, 'highpass', 3000, 5600, 0.035, 0.12);		// tssp (pressure in)
				motor(now + 0.16, 0.42, 175, 58);
				slide(now + 0.19, 0.39, false);							// puuzuzzzz
				latch(now + 0.6, true);										// lock
			}
		} catch (e) {}
	}
	var sfx = {
		click: function () { tone(1400, 45, 'square', 0.02); },
		on: function () { tone(520, 70, 'square', 0.03, 880); },
		off: function () { tone(700, 70, 'square', 0.03, 380); },
		open: function () { hatch(true); },
		close: function () { hatch(false); },
		tab: function () { tone(980, 35, 'triangle', 0.04); setTimeout(function () { tone(1320, 35, 'triangle', 0.035); }, 45); },
		incoming: function () { [0, 90, 180].forEach(function (d, i) { setTimeout(function () { tone(660 + i * 220, 60, 'sine', 0.05); }, d); }); },
		bad: function () { tone(220, 160, 'sawtooth', 0.04, 140); },
	};

	/* ---------- header: readouts + sound switch ---------- */
	var $actions = $wrap.find('.gsm-vtx-hero-actions').first();
	if (C.resources && C.resources.length) {
		var $res = $('<div class="gsm-vtx-resources" role="group"></div>').attr('aria-label', t.readouts || '');
		if (t.readouts) $('<span class="gsm-vtx-res-label" aria-hidden="true"></span>').text(t.readouts).appendTo($res); // 3.1.7: "Today" - the numbers were a riddle
		C.resources.forEach(function (r) {
			$(r.url ? '<a class="gsm-vtx-res"></a>' : '<span class="gsm-vtx-res"></span>').attr('href', r.url || null).toggleClass('is-warn', !!r.warn).attr('title', r.label)
				.append($('<span class="dashicons" aria-hidden="true"></span>').addClass('dashicons-' + r.icon))
				.append($('<b></b>').text(Number(r.value).toLocaleString()))
				.append($('<span class="screen-reader-text"></span>').text(r.label))
				.appendTo($res);
		});
		// with the plugin language picker: readouts + language together in the top right corner, the buttons below
		var $lang = $actions.children('.gsm-vtx-lang').first();
		if ($lang.length) $('<div class="gsm-vtx-hero-top"></div>').append($res, $lang).insertBefore($actions);
		else if ($actions.length) $actions.prepend($res); else $wrap.find('.gsm-vtx-hero').first().append($res);
	}
	var $sound = $('<button type="button" class="gsm-vtx-sound"><span class="dashicons" aria-hidden="true"></span></button>');
	function paintSound() {
		$sound.attr({ 'aria-pressed': soundOn ? 'true' : 'false', title: soundOn ? t.soundOn : t.soundOff, 'aria-label': soundOn ? t.soundOn : t.soundOff })
			.find('.dashicons').attr('class', 'dashicons ' + (soundOn ? 'dashicons-controls-volumeon' : 'dashicons-controls-volumeoff'));
	}
	$sound.on('click', function () { soundOn = !soundOn; store('gsm_vtx_sound', soundOn ? '1' : '0'); paintSound(); sfx.on(); });
	paintSound();
	if ($actions.length) $actions.append($sound); else $wrap.find('.gsm-vtx-hero').first().append($sound);

	/* ---------- POWER gauge (settings page): how much of the console is powered - every setting counts once (switch on,
	   a choice other than "off", a filled field); a cracked analog meter in the status strip. The needle rises once on load,
	   swings (one overshoot) on every change and trembles a little while it "measures" ---------- */
	var $form = $wrap.find('form[action="options.php"]').first();
	var OFF = { '': 1, off: 1, '0': 1, none: 1, disabled: 1, no: 1 };
	var settings = function () {
		var groups = {}, active = $('input[name="gsmVtxProvider"]:checked').val();
		$form.find(':input[name]').each(function () {
			var el = this, type = (el.type || '').toLowerCase(), name = el.name;
			if (/^(_|option_page$|action$)/.test(name) || /^(hidden|submit|button|reset|file|search)$/.test(type)) return;
			var $panel = $(el).closest('.gsm-vtx-provider-panel');
			if ($panel.length && $panel.data('provider') !== active) return; // only the chosen platform's fields
			var key = name; // a radio group or a list of checkboxes (name[]) is one setting
			if (!groups[key]) groups[key] = false;
			var on;
			if (type === 'checkbox') on = el.checked;
			else if (type === 'radio') on = el.checked && !OFF[el.value];
			else if (el.multiple) on = $(el).val() && $(el).val().length > 0;
			else if (type === 'password') on = !!el.value || !!el.placeholder;
			else on = !OFF[$.trim(el.value)];
			if (on) groups[key] = true;
		});
		var all = 0, on = 0;
		$.each(groups, function (k, v) { all++; if (v) on++; });
		return { on: on, all: all };
	};
	var $status = $wrap.find('.gsm-vtx-status').first();
	if ($form.length && $status.length) {
		var ticks = '';
		for (var k = 0; k <= 10; k++) {
			var a = Math.PI * (1 - k / 10), r1 = k % 5 ? 41 : 38;
			ticks += '<line x1="' + (60 + r1 * Math.cos(a)).toFixed(1) + '" y1="' + (58 - r1 * Math.sin(a)).toFixed(1) + '" x2="' + (60 + 45 * Math.cos(a)).toFixed(1) + '" y2="' + (58 - 45 * Math.sin(a)).toFixed(1) + '"/>';
		}
		var $gauge = $('<div class="gsm-vtx-gauge" role="meter" aria-valuemin="0"></div>').html(
			'<svg viewBox="0 0 120 66" aria-hidden="true">' +
				'<path class="g-track" d="M12 58 A48 48 0 0 1 108 58"/>' +
				'<path class="g-zone g-low" d="M12 58 A48 48 0 0 1 25.1 25.1"/>' +
				'<path class="g-zone g-mid" d="M25.1 25.1 A48 48 0 0 1 60 10"/>' +
				'<path class="g-zone g-high" d="M60 10 A48 48 0 0 1 108 58"/>' +
				'<g class="g-ticks">' + ticks + '</g>' +
				'<g class="g-needle"><g class="g-jitter"><line x1="60" y1="58" x2="60" y2="17"/></g><circle cx="60" cy="58" r="4.5"/></g>' +
				'<path class="g-crack" d="M84 13 l-6 9 l5 3 l-9 11 M78 22 l-8 -2 M83 25 l7 6"/>' +
			'</svg>' +
			'<span class="gsm-vtx-gauge-text"><span class="gsm-vtx-status-label"><span class="gsm-vtx-dot"></span></span><b></b></span>');
		$gauge.find('.gsm-vtx-status-label').append(document.createTextNode(t.power || 'Power'));
		$status.append($gauge);
		var $needle = $gauge.find('.g-needle'), last = -1;
		var paint = function (initial) {
			var count = settings(), on = count.on, all = count.all, share = all ? on / all : 0;
			$gauge.attr({ 'aria-valuenow': on, 'aria-valuemax': all, 'aria-label': (t.power || 'Power') + ': ' + on + ' / ' + all }).find('b').text(on + ' / ' + all);
			$gauge.toggleClass('is-low', share < .25).toggleClass('is-high', share >= .5);
			$needle.css('transform', 'rotate(' + (-90 + 180 * share).toFixed(1) + 'deg)');
			if (!initial && on !== last) tone(on > last ? 300 : 260, 90, 'sawtooth', 0.025, on > last ? 520 : 160);
			last = on;
		};
		$needle.css('transform', 'rotate(-90deg)');
		setTimeout(function () { $gauge.addClass('is-live'); paint(true); }, 250);
		var later = null;
		$form.on('change input', ':input', function () { clearTimeout(later); later = setTimeout(function () { paint(false); }, 250); });
	}

	/* ---------- transmissions: a framed message with the portrait, typed once, then gone ---------- */
	var $tx = null, txTimer = null;
	function transmit(text, kind) {
		text = $.trim(String(text || '').replace(/^[✔✓✅❌⚠️\s]+/, ''));
		if (!text) return;
		if (!$tx) {
			$tx = $('<div class="gsm-vtx-tx" role="status" aria-live="polite"><div class="gsm-vtx-tx-portrait"><img alt=""></div><div class="gsm-vtx-tx-body"><p class="gsm-vtx-tx-head"></p><p class="gsm-vtx-tx-text"></p></div><button type="button" class="gsm-vtx-tx-close">&times;</button></div>');
			$tx.find('img').attr('src', C.portrait || '');
			$tx.find('.gsm-vtx-tx-head').text(t.incoming || '');
			$tx.find('.gsm-vtx-tx-close').attr('aria-label', t.close || 'Close').on('click', function () { $tx.removeClass('is-on'); });
			$tx.attr({ 'data-vx-theme': $wrap.attr('data-vx-theme'), 'data-vx-scheme': $wrap.attr('data-vx-scheme') });
			$('body').append($tx);
			$(document).on('gsmvtx:theme', function () { $tx.attr({ 'data-vx-theme': $wrap.attr('data-vx-theme'), 'data-vx-scheme': $wrap.attr('data-vx-scheme') }); });
		}
		var $text = $tx.find('.gsm-vtx-tx-text').text('');
		$tx.toggleClass('is-bad', kind === 'bad').removeClass('is-on');
		void $tx[0].offsetWidth;
		$tx.addClass('is-on');
		(kind === 'bad' ? sfx.bad : sfx.incoming)();
		// typed once (reduced motion: at once)
		var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches, i = 0;
		clearInterval(txTimer); clearTimeout($tx.data('hide'));
		if (reduce) $text.text(text);
		else txTimer = setInterval(function () { i += 2; $text.text(text.slice(0, i)); if (i >= text.length) clearInterval(txTimer); }, 18);
		$tx.data('hide', setTimeout(function () { $tx.removeClass('is-on'); }, 4500 + text.length * 25));
	}
	window.gsmVtxTransmit = transmit;
	// GSM Vortex's own notices (saved, cache cleared, errors - class gsm-vtx-notice) are also told as a transmission; the
	// notice stays. 3.1.50: only ours - other plugins' notices / ads (e.g. a ".updated" trial offer) never get the console
	setTimeout(function () {
		// .settings-error: settings_errors('gsmVtxSettingsGroup') on the settings page prints only errors of our own settings
		// 3.1.62: short "done" notices (.gsm-vtx-notice-tx, hidden by admin-console.css from the first paint, class "inline" so
		// WordPress does not move them above the page) go ONLY to the transmission; errors stay on the page and are told too
		var $done = $('.gsm-vtx-notice-tx').first();
		($done.length ? $done : $wrap.find('.gsm-vtx-notice, .settings-error').filter('.notice-success, .notice-error, .updated, .error').filter(':visible').first()).each(function () {
			// 3.1.61: only the message - WP's dismiss button adds the hidden "Dismiss this notice." text to the notice
			const msg = $(this).clone().find('.notice-dismiss, .screen-reader-text, button').remove().end().text().replace(/\s+/g, ' ').trim();
			if (msg) transmit(msg, $(this).is('.notice-error, .error') ? 'bad' : 'ok');
		});
	}, 150);

	/* ---------- "Test" buttons: segment scan bar until the result arrives, then a transmission ---------- */
	$(document).on('click', '.gsm-vtx-test-connection, .gsm-vtx-test-recaptcha', function () {
		var $btn = $(this), $box = $btn.closest('.gsm-vtx-provider-panel, .gsm-vtx-recaptcha-box, td');
		var $result = $box.find('.gsm-vtx-test-result').first();
		$btn.addClass('is-scanning').attr('data-scan', t.scanning || '');
		sfx.click();
		if (!$result.length || !window.MutationObserver) return setTimeout(function () { $btn.removeClass('is-scanning'); }, 3000);
		var done = function () {
			if (!$result.hasClass('is-ok') && !$result.hasClass('is-error')) return false;
			obs.disconnect(); clearTimeout(stop); $btn.removeClass('is-scanning');
			transmit($result.text(), $result.hasClass('is-error') ? 'bad' : 'ok');
			return true;
		};
		var obs = new MutationObserver(done), stop = setTimeout(function () { obs.disconnect(); $btn.removeClass('is-scanning'); }, 45000);
		obs.observe($result[0], { attributes: true, attributeFilter: ['class'], childList: true, characterData: true, subtree: true });
	});

	/* ---------- switches, tabs, accordions: sound only ---------- */
	// <details> "toggle" does not bubble - listened to in the capture phase
	var settled = false; setTimeout(function () { settled = true; }, 800); // <details open> fires toggle while the page loads
	document.addEventListener('toggle', function (e) {
		var d = e.target;
		if (settled && d && d.tagName === 'DETAILS' && d.closest && d.closest('.gsm-vtx-space, .gsm-vtx-wizard')) (d.open ? sfx.open : sfx.close)();
	}, true);
	$(document).on('change', '.gsm-vtx-space .gsm-vtx-check > input[type="checkbox"]', function () { (this.checked ? sfx.on : sfx.off)(); });
	$(document).on('click', '.gsm-vtx-space .gsm-nav-tab-wrapper .nav-tab, .gsm-vtx-space a.gsm-vtx-stats-tab', function () { sfx.tab(); });

	/* ---------- shortcuts: 1-7 = settings tabs (control groups), Ctrl/Cmd+S = save the settings form ---------- */
	var $tabs = $wrap.find('.gsm-nav-tab-wrapper .nav-tab');
	$tabs.each(function (i) { if (i < 9) $(this).append($('<kbd class="gsm-vtx-key" aria-hidden="true"></kbd>').text(i + 1)); });
	if ($tabs.length) $wrap.find('.gsm-nav-tab-wrapper').attr('title', t.hotkeys || '');
	var $form = $wrap.find('form[action="options.php"]').first();
	$(document).on('keydown', function (e) {
		if ((e.ctrlKey || e.metaKey) && !e.altKey && (e.key === 's' || e.key === 'S') && $form.length) {
			e.preventDefault(); sfx.click();
			var $submit = $form.find('[type="submit"]').first();
			if ($submit.length) $submit.trigger('click'); else $form.trigger('submit');
			return;
		}
		if (e.ctrlKey || e.metaKey || e.altKey || !$tabs.length) return;
		var tag = (e.target.tagName || '').toLowerCase();
		if (tag === 'input' || tag === 'textarea' || tag === 'select' || e.target.isContentEditable) return;
		if ($('#gsm-vtx-wizard:not([hidden]), .gsm-vtx-modal:not([hidden])').length) return;
		var n = parseInt(e.key, 10);
		if (n >= 1 && n <= $tabs.length) { e.preventDefault(); $tabs.eq(n - 1).trigger('click'); }
	});

	/* ---------- chamfer edges (2.95, author 2026-11-10): clip-path cuts the border off at the two cut corners. Two small
	   spans per element redraw exactly the missing diagonal strip (no overlap with the straight borders); their color is
	   the element's own border color (inherit), so hover / theme changes follow without any animation of their own.
	   <details> (hidden children when closed) and form fields (no children) are skipped. ---------- */
	var EDGE_SEL = '.gsm-vtx-space a.gsm-vtx-status-item, .gsm-vtx-space div.gsm-vtx-card, .gsm-vtx-space section.gsm-vtx-card, .gsm-vtx-space form.gsm-vtx-card, .gsm-vtx-space .gsm-vtx-kpi, '
		+ '.gsm-vtx-theme-toggle, .gsm-vtx-btn-glow, .gsm-vtx-provider-card, .gsm-vtx-filter, .gsm-vtx-howto, .gsm-vtx-space a.gsm-vtx-pill, '
		+ ':is(.gsm-vtx-space, .gsm-vtx-wizard) :is(a, button).button, .gsm-vtx-sound, .gsm-vtx-gauge, .gsm-vtx-resources, .gsm-vtx-hub-confirm, .gsm-vtx-tx';
	function chamferEdges() {
		document.querySelectorAll(EDGE_SEL).forEach(function (el) {
			if (el.tagName === 'DETAILS') return;
			var cs = getComputedStyle(el), m = /^polygon\(\s*([\d.]+)px 0px/.exec(cs.clipPath || ''), bw = parseFloat(cs.borderTopWidth) || 0;
			var has = el.querySelector(':scope > .gsm-vtx-edge');
			// only the 6-point chamfer (top-left + bottom-right cut) with a visible border
			if (!m || (cs.clipPath.match(/,/g) || []).length < 5 || !bw || cs.borderTopStyle === 'none') { if (has) $(el).children('.gsm-vtx-edge').remove(); return; }
			el.style.setProperty('--gsm-cut', m[1] + 'px');
			el.style.setProperty('--gsm-bw', bw + 'px');
			if (has) return;
			if (cs.position === 'static') el.style.position = 'relative';
			el.insertAdjacentHTML('beforeend', '<span class="gsm-vtx-edge is-tl" aria-hidden="true"></span><span class="gsm-vtx-edge is-br" aria-hidden="true"></span>');
		});
	}
	chamferEdges();
	setTimeout(chamferEdges, 1200); // cards / buttons added by the page scripts after load
	$(document).on('gsmvtx:theme', function () { setTimeout(chamferEdges, 50); }); // border width differs per theme
});
