/*
 * GSM Vortex 3.1.47 - "Chat position" cockpit (Settings > UI). Data: window.gsmVtxCockpit {layerDefault, layerMax, corners}.
 * Real form fields: #gsmVtxChatCorner (hidden), #gsmVtxChatOffsetX / Y and #gsmVtxChatLayer (numbers). The radar screen,
 * the knobs and the altitude tape only drive them; every change fires "gsmvtx-preview" for the live chat preview.
 */
jQuery(function ($) {
	var $ck = $('.gsm-vtx-cockpit');
	if (!$ck.length) return;
	var D = window.gsmVtxCockpit || {}, LAYER_DEF = D.layerDefault || 9999, LAYER_MAX = D.layerMax || 2147483000;
	var $corner = $('#gsmVtxChatCorner'), $x = $('#gsmVtxChatOffsetX'), $y = $('#gsmVtxChatOffsetY'), $z = $('#gsmVtxChatLayer');
	var $mfd = $ck.find('.vx-ck-mfd'), $friendly = $ck.find('.vx-ck-friendly'), $win = $ck.find('.vx-ck-window');
	var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	// "screen" the radar stands for (px) - the friendly and the window outline move in real proportion
	var VIEW = { w: 1280, h: 800 }, BASE = { x: 21, y: 24 }, BTN = 56, WIN = { w: 360, h: 560 };
	// altitude tape: logarithmic steps; the number field takes any value in between
	var STEPS = [1, 10, 100, 1000, LAYER_DEF, 99999, 999999, LAYER_MAX];

	// corner switch: clockwise order and pointer angle of each position
	var ORDER = ['tl', 'tr', 'br', 'bl'], ANGLE = { tl: -45, tr: 45, br: 135, bl: 225 };
	var clamp = function (v, a, b) { v = parseInt(v, 10); return isNaN(v) ? a : Math.min(b, Math.max(a, v)); };
	var pad = function (n, len) { var s = String(Math.abs(n)); while (s.length < len) s = '0' + s; return s; };
	var changed = function ($f) { $f.trigger('gsmvtx-preview'); };

	/* ---------- lock tone: two short beeps made in the browser (no audio file), only after a click ---------- */
	var audio = null;
	function lockTone() {
		try {
			audio = audio || new (window.AudioContext || window.webkitAudioContext)();
			[[0, 1760], [0.11, 2350]].forEach(function (b) {
				var o = audio.createOscillator(), g = audio.createGain(), t = audio.currentTime + b[0];
				o.type = 'square'; o.frequency.value = b[1];
				g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(0.035, t + 0.008); g.gain.exponentialRampToValueAtTime(0.0001, t + 0.08);
				o.connect(g); g.connect(audio.destination); o.start(t); o.stop(t + 0.09);
			});
		} catch (e) { /* no sound - nothing else depends on it */ }
	}

	/* ---------- radar picture ---------- */
	function draw() {
		var c = $corner.val() || 'br', ox = clamp($x.val(), 0, 200), oy = clamp($y.val(), 0, 200), z = clamp($z.val(), 1, LAYER_MAX);
		var w = $mfd.width(), h = $mfd.height(), sx = w / VIEW.w, sy = h / VIEW.h;
		var left = c.charAt(1) === 'l', top = c.charAt(0) === 't';
		var bx = (BASE.x + ox) * sx, by = (BASE.y + oy) * sy, size = Math.max(14, BTN * sx);
		var fx = left ? bx : w - bx - size, fy = top ? by : h - by - size;
		$friendly.css({ width: size, height: size, transform: 'translate(' + fx + 'px,' + fy + 'px)' });
		// open chat outline grows from the same corner (top corners: downwards)
		var ww = WIN.w * sx, wh = Math.min(WIN.h * sy, h - by - 6 * sy);
		$win.css({ width: ww, height: wh, transform: 'translate(' + (left ? bx : w - bx - ww) + 'px,' + (top ? by : h - by - wh) + 'px)' });
		$ck.attr('data-corner', c);
		$ck.find('.vx-ck-reset').prop('disabled', c === 'br' && !ox && !oy && z === LAYER_DEF);
		$ck.find('.vx-ck-corner').each(function () { $(this).attr('aria-pressed', $(this).data('corner') === c ? 'true' : 'false'); });
		$ck.find('[data-ck-out="corner"]').text((D.corners && D.corners[c]) || c);
		$ck.find('[data-ck-out="x"]').text('+' + pad(ox, 3));
		$ck.find('[data-ck-out="y"]').text('+' + pad(oy, 3));
		$ck.find('[data-ck-out="z"]').text(z === LAYER_DEF ? z + ' MENU' : z >= LAYER_MAX ? 'MAX' : String(z));
		// corner switch: pointer towards the chosen corner (diagonals)
		$ck.find('.vx-ck-selector').attr('aria-valuenow', ORDER.indexOf(c)).attr('aria-valuetext', (D.corners && D.corners[c]) || c)
			.find('.vx-ck-sel-cap').css('transform', 'rotate(' + ANGLE[c] + 'deg)');
		$ck.find('.vx-ck-sel-stop').each(function () { $(this).toggleClass('is-on', $(this).data('corner') === c); });
		// knobs: 0-200 px = -135 .. +135 degrees
		$ck.find('.vx-ck-knob').each(function () {
			var v = clamp($('#' + $(this).data('for')).val(), 0, 200);
			$(this).attr('aria-valuenow', v).attr('aria-valuetext', v + ' px').find('.vx-ck-knob-cap').css('transform', 'rotate(' + (v / 200 * 270 - 135) + 'deg)');
		});
		// tape: position between the two nearest steps (log scale)
		var i = 0; while (i < STEPS.length - 2 && z > STEPS[i + 1]) i++;
		var a = Math.log(STEPS[i]), b = Math.log(STEPS[i + 1]), f = b > a ? (Math.log(z) - a) / (b - a) : 0;
		var pos = Math.min(1, Math.max(0, (i + Math.min(1, Math.max(0, f))) / (STEPS.length - 1)));
		$ck.find('.vx-ck-tape').attr('aria-valuenow', z).attr('aria-valuetext', z === LAYER_DEF ? z + ' (default, under the menus)' : String(z)).css('--ck-alt', pos);
	}

	// blips light up when the sweep passes them (sweep = 4 s per turn, starts at 12 o'clock, clockwise)
	function placeBlips() {
		$ck.find('.vx-ck-blip').each(function () {
			var l = parseFloat(this.style.left) / 100 - 0.5, t = parseFloat(this.style.top) / 100 - 0.5;
			var deg = (Math.atan2(l * 1.6, -t) * 180 / Math.PI + 360) % 360; // screen is 16:10
			this.style.animationDelay = (deg / 360 * 4 - 4).toFixed(2) + 's';
		});
	}

	/* ---------- corners ---------- */
	function setCorner(c) {
		if (!c || c === $corner.val()) return;
		$corner.val(c); changed($corner); draw();
		if (!reduced) { $friendly.removeClass('is-locking'); void $friendly[0].offsetWidth; $friendly.addClass('is-locking'); }
		lockTone();
	}
	$ck.on('click', '.vx-ck-corner, .vx-ck-sel-stop', function () { setCorner($(this).data('corner')); });

	/* ---------- the whole screen: hover a quarter = ghost of the chat in that corner, click = move there ---------- */
	var $ghost = $ck.find('.vx-ck-ghost'), $quad = $ck.find('.vx-ck-quad');
	var quarter = function (e) { var r = $mfd[0].getBoundingClientRect(); return (e.clientY - r.top < r.height / 2 ? 't' : 'b') + (e.clientX - r.left < r.width / 2 ? 'l' : 'r'); };
	function ghostAt(c) {
		if (!c || c === $corner.val()) { $ck.removeAttr('data-hover'); return; }
		var w = $mfd.width(), h = $mfd.height(), sx = w / VIEW.w, sy = h / VIEW.h, size = Math.max(14, BTN * sx);
		var bx = (BASE.x + clamp($x.val(), 0, 200)) * sx, by = (BASE.y + clamp($y.val(), 0, 200)) * sy;
		$ghost.css({ width: size, height: size, transform: 'translate(' + (c.charAt(1) === 'l' ? bx : w - bx - size) + 'px,' + (c.charAt(0) === 't' ? by : h - by - size) + 'px)' });
		$ck.attr('data-hover', c);
	}
	$mfd.on('mousemove', function (e) { ghostAt(quarter(e)); })
		.on('mouseleave', function () { $ck.removeAttr('data-hover'); })
		.on('click', function (e) { if ($(e.target).closest('.vx-ck-corner').length) return; setCorner(quarter(e)); $ck.removeAttr('data-hover'); });

	/* ---------- corner switch: turn (snaps to the nearest corner), wheel, arrow keys ---------- */
	var $sel = $ck.find('.vx-ck-selector');
	var stepCorner = function (d) { var i = ORDER.indexOf($corner.val() || 'br'); setCorner(ORDER[(i + d + 4) % 4]); };
	$sel.on('pointerdown', function (e) {
		if ($(e.target).is('.vx-ck-sel-stop')) return; // a click on a label selects it (handler above)
		var el = this, r = el.getBoundingClientRect(), cx = r.left + r.width / 2, cy = r.top + r.height / 2;
		var pick = function (ev) {
			var deg = (Math.atan2(ev.clientX - cx, cy - ev.clientY) * 180 / Math.PI + 360) % 360; // 0 = up, clockwise
			setCorner(deg < 90 ? 'tr' : deg < 180 ? 'br' : deg < 270 ? 'bl' : 'tl');
		};
		el.setPointerCapture && el.setPointerCapture(e.pointerId);
		el.focus();
		$sel.on('pointermove.ck', pick).one('pointerup pointercancel', function () { $sel.off('pointermove.ck'); });
		e.preventDefault();
	});
	$sel.on('wheel', function (e) { stepCorner(e.originalEvent.deltaY < 0 ? 1 : -1); e.preventDefault(); });
	$sel.on('keydown', function (e) {
		var k = e.key;
		if (k === 'ArrowUp' || k === 'ArrowRight') stepCorner(1);
		else if (k === 'ArrowDown' || k === 'ArrowLeft') stepCorner(-1);
		else return;
		e.preventDefault();
	});

	/* ---------- reset: bottom right, no offsets, default layer (as before 3.1.47) ---------- */
	var $reset = $ck.find('.vx-ck-reset');
	$reset.on('click', function () {
		var moved = $corner.val() !== 'br';
		[[$corner, 'br'], [$x, '0'], [$y, '0'], [$z, String(LAYER_DEF)]].forEach(function (f) { if (f[0].val() !== f[1]) { f[0].val(f[1]); changed(f[0]); } });
		draw();
		if (!reduced) { $friendly.removeClass('is-locking'); void $friendly[0].offsetWidth; $friendly.addClass('is-locking'); }
		if (moved) lockTone();
	});

	/* ---------- number fields ---------- */
	$x.add($y).on('input change', function () { draw(); });
	$z.on('input change', function () { draw(); });
	$x.add($y).add($z).on('blur', function () {
		var max = this === $z[0] ? LAYER_MAX : 200, min = this === $z[0] ? 1 : 0, v = clamp(this.value, min, max);
		if (String(v) !== this.value) { this.value = v; changed($(this)); draw(); }
	});

	/* ---------- knobs: drag around, wheel, keyboard ---------- */
	function setKnob($knob, v) {
		var $f = $('#' + $knob.data('for')), nv = clamp(v, 0, 200);
		if (String(nv) === $f.val()) return;
		$f.val(nv); changed($f); draw();
	}
	$ck.on('pointerdown', '.vx-ck-knob', function (e) {
		var $k = $(this), r = this.getBoundingClientRect(), cx = r.left + r.width / 2, cy = r.top + r.height / 2;
		this.setPointerCapture && this.setPointerCapture(e.pointerId);
		this.focus();
		var move = function (ev) {
			var deg = Math.atan2(ev.clientX - cx, cy - ev.clientY) * 180 / Math.PI; // 0 = up, clockwise
			deg = Math.max(-135, Math.min(135, deg));
			setKnob($k, Math.round((deg + 135) / 270 * 200));
		};
		move(e);
		$k.on('pointermove.ck', move).one('pointerup pointercancel', function () { $k.off('pointermove.ck'); });
		e.preventDefault();
	});
	$ck.on('wheel', '.vx-ck-knob', function (e) {
		var d = e.originalEvent.deltaY < 0 ? 1 : -1, step = e.shiftKey ? 1 : 5;
		setKnob($(this), clamp($('#' + $(this).data('for')).val(), 0, 200) + d * step);
		e.preventDefault();
	});
	$ck.on('keydown', '.vx-ck-knob', function (e) {
		var v = clamp($('#' + $(this).data('for')).val(), 0, 200), k = e.key;
		var nv = k === 'ArrowUp' || k === 'ArrowRight' ? v + 1 : k === 'ArrowDown' || k === 'ArrowLeft' ? v - 1 : k === 'PageUp' ? v + 10 : k === 'PageDown' ? v - 10 : k === 'Home' ? 0 : k === 'End' ? 200 : null;
		if (nv === null) return;
		setKnob($(this), nv); e.preventDefault();
	});

	/* ---------- altitude tape: drag up / down, wheel, keyboard = one step ---------- */
	function stepIndex(z) { var i = 0; while (i < STEPS.length - 1 && z >= STEPS[i + 1]) i++; return i; }
	function setLayer(v) {
		var nv = clamp(v, 1, LAYER_MAX);
		if (String(nv) === $z.val()) return;
		$z.val(nv); changed($z); draw();
	}
	function stepLayer(d) {
		var z = clamp($z.val(), 1, LAYER_MAX), i = stepIndex(z);
		if (d < 0 && STEPS[i] < z) setLayer(STEPS[i]); // between two steps: first down to the lower one
		else setLayer(STEPS[Math.max(0, Math.min(STEPS.length - 1, i + d))]);
	}
	var $tape = $ck.find('.vx-ck-tape');
	$tape.on('pointerdown', function (e) {
		var el = this, pick = function (ev) {
			var r = el.getBoundingClientRect(), f = 1 - (ev.clientY - r.top) / r.height;
			setLayer(STEPS[Math.round(Math.max(0, Math.min(1, f)) * (STEPS.length - 1))]);
		};
		el.setPointerCapture && el.setPointerCapture(e.pointerId);
		el.focus(); pick(e);
		$tape.on('pointermove.ck', pick).one('pointerup pointercancel', function () { $tape.off('pointermove.ck'); });
		e.preventDefault();
	});
	$tape.on('wheel', function (e) { stepLayer(e.originalEvent.deltaY < 0 ? 1 : -1); e.preventDefault(); });
	$tape.on('keydown', function (e) {
		var k = e.key;
		if (k === 'ArrowUp' || k === 'ArrowRight' || k === 'PageUp') stepLayer(1);
		else if (k === 'ArrowDown' || k === 'ArrowLeft' || k === 'PageDown') stepLayer(-1);
		else if (k === 'Home') setLayer(1);
		else if (k === 'End') setLayer(LAYER_MAX);
		else return;
		e.preventDefault();
	});
	// scale labels of the tape
	var $scale = $ck.find('.vx-ck-tape-scale');
	STEPS.forEach(function (s, i) {
		$('<span>').text(s === LAYER_DEF ? 'MENU' : s === LAYER_MAX ? 'MAX' : s >= 1e6 ? Math.round(s / 1e6) + 'M' : s >= 1000 ? Math.round(s / 1000) + 'k' : String(s))
			.toggleClass('is-def', s === LAYER_DEF).css('bottom', (i / (STEPS.length - 1) * 100) + '%').appendTo($scale);
	});

	placeBlips();
	draw();
	$(window).on('resize', draw);
	// the UI tab may be hidden at load (no size) - draw again when it is opened
	$('.nav-tab[href="#gsm-tab-ui"]').on('click', function () { setTimeout(draw, 0); });
	if (window.ResizeObserver) new ResizeObserver(draw).observe($mfd[0]);
});
