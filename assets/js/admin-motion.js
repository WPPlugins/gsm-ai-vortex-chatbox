/*
 * GSM Vortex 3.1.48 - the comet that travels along the border of the cards / plates / KPI tiles, on the GPU.
 * Before: CSS offset-path + offset-distance (admin-space.css, vx-sweep) - Chrome cannot run offset-distance on the
 * compositor, so every frame was computed on the main thread (~7 % CPU on an idle settings page). Now the same path (the
 * rounded border box) is sampled here and played as transform + opacity keyframes (Web Animations API on the pseudo
 * element) - the GPU moves it, the main thread does nothing. Same look, speed, delay and colours as the CSS version;
 * the CSS animation stays the fallback (browser without pseudo-element animations, or this file missing).
 * Loaded on every plugin page with admin-space.css. Nothing moves with reduced motion (the CSS sets animation: none).
 */
(function () {
	'use strict';
	if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
	if (!document.documentElement.animate) return;
	try { document.documentElement.animate([{ opacity: 1 }, { opacity: 1 }], { duration: 1, pseudoElement: '::after' }).cancel(); } catch (e) { return; }

	// [selector, pseudo element] - the same list as the CSS rule of vx-sweep
	var TARGETS = [
		['.gsm-vtx-provider-card', '::after'],
		['.gsm-vtx-space .gsm-vtx-setting-card', '::after'],
		['.gsm-vtx-space a.gsm-vtx-status-item', '::after'],
		['.gsm-vtx-space .gsm-vtx-card', '::after'],
		['.gsm-vtx-space .gsm-vtx-gauge', '::after'],
		['.gsm-vtx-kpi', '::before']
	];
	var STEP = 8; // px of border between two keyframes - smooth on straight edges and on the rounded corners
	var live = new Map(); // element -> {anim, w, h}

	function seconds(v, fallback) { var n = parseFloat(v); return isNaN(n) ? fallback : n * (/ms\s*$/.test(v) ? 0.001 : 1); }

	// points of the border box path, clockwise from the top left (where offset-path: border-box starts), with direction
	function borderPoints(w, h, r) {
		r = Math.max(0, Math.min(r, w / 2, h / 2));
		var segs = [], pts = [];
		var line = function (x1, y1, x2, y2) { segs.push({ len: Math.hypot(x2 - x1, y2 - y1), at: function (t) { return [x1 + (x2 - x1) * t, y1 + (y2 - y1) * t]; } }); };
		var arc = function (cx, cy, a0) { segs.push({ len: Math.PI * r / 2, at: function (t) { var a = a0 + t * Math.PI / 2; return [cx + r * Math.cos(a), cy + r * Math.sin(a)]; } }); };
		line(r, 0, w - r, 0); if (r) arc(w - r, r, -Math.PI / 2);
		line(w, r, w, h - r); if (r) arc(w - r, h - r, 0);
		line(w - r, h, r, h); if (r) arc(r, h - r, Math.PI / 2);
		line(0, h - r, 0, r); if (r) arc(r, r, Math.PI);
		var total = segs.reduce(function (s, g) { return s + g.len; }, 0), n = Math.max(16, Math.round(total / STEP));
		for (var i = 0; i <= n; i++) {
			var d = total * i / n, k = 0;
			while (k < segs.length - 1 && d > segs[k].len) { d -= segs[k].len; k++; }
			pts.push(segs[k].at(segs[k].len ? Math.min(1, d / segs[k].len) : 0));
		}
		return pts;
	}

	function build(el, pseudo) {
		var w = el.offsetWidth, h = el.offsetHeight, old = live.get(el);
		if (old && old.w === w && old.h === h) return;
		if (old) old.anim.cancel();
		live.delete(el);
		if (!w || !h) return; // hidden tab: built when it is shown (ResizeObserver)
		var cs = getComputedStyle(el), ps = getComputedStyle(el, pseudo);
		var L = parseFloat(ps.width) || 90, T = parseFloat(ps.height) || 3;
		var dur = seconds(cs.getPropertyValue('--vx-sweep-time'), 11), delay = seconds(cs.getPropertyValue('--vx-sweep-delay'), 0);
		var pts = borderPoints(w, h, parseFloat(cs.borderTopLeftRadius) || 0);
		// the CSS cycle: travels the whole border in the first 36 %, fades in over 3 %, out from 28 % to 36 %
		var END = 0.36, opacity = function (o) { return o < 0.03 ? o / 0.03 : o <= 0.28 ? 1 : o < END ? (END - o) / (END - 0.28) : 0; };
		var kf = [], angle = 0, prev = null;
		for (var i = 0; i < pts.length; i++) {
			var p = pts[i], q = pts[Math.min(pts.length - 1, i + 1)], base = i === pts.length - 1 ? pts[i - 1] : p;
			var a = Math.atan2((i === pts.length - 1 ? p[1] - base[1] : q[1] - p[1]), (i === pts.length - 1 ? p[0] - base[0] : q[0] - p[0])) * 180 / Math.PI;
			if (prev !== null) { while (a - prev > 180) a -= 360; while (a - prev < -180) a += 360; } // no spin when the angle wraps
			prev = angle = a;
			var o = i / (pts.length - 1) * END;
			// head of the comet (right middle, like offset-anchor: 100% 50%) on the border point, tail behind it
			kf.push({ offset: o, transform: 'translate(' + (p[0] - L).toFixed(1) + 'px,' + (p[1] - T / 2).toFixed(1) + 'px) rotate(' + angle.toFixed(1) + 'deg)', opacity: +opacity(o).toFixed(3) });
		}
		kf.push({ offset: 1, transform: kf[kf.length - 1].transform, opacity: 0 });
		var anim = el.animate(kf, { pseudoElement: pseudo, duration: dur * 1000, iterations: Infinity, easing: 'linear' });
		// same phase as the CSS version: negative delay = already that far into the cycle at page start
		anim.currentTime = ((document.timeline.currentTime || 0) - delay * 1000) % (dur * 1000);
		live.set(el, { anim: anim, w: w, h: h });
		if (io) { anim.pause(); io.unobserve(el); io.observe(el); } // the observer plays it when it is on screen
	}

	// Chrome gives an animation to the GPU only if its element has been painted when the animation starts - a comet that
	// starts below the fold (or in a scrolled-away KPI row) stays on the main thread for good. So comets play only while
	// their plate is on screen and start again (on the GPU) when it scrolls into view. Nobody sees the paused ones.
	var io = window.IntersectionObserver ? new IntersectionObserver(function (entries) {
		entries.forEach(function (e) {
			var st = live.get(e.target);
			if (!st) return;
			if (e.isIntersecting) st.anim.play(); else st.anim.pause();
		});
	}, { rootMargin: '40px' }) : null;

	document.documentElement.classList.add('gsm-vtx-js-sweep'); // CSS: no vx-sweep animation, no offset-path (before the first paint)
	// a scrolling row (KPI tiles of the chat on Statistics: overflow-x for narrow screens) keeps the comets of its tiles on
	// the main thread on 1x screens. When all tiles fit anyway, the row gets .gsm-vtx-fits (CSS: no scroll) and its comets
	// start again on the GPU; when it gets narrow, the scroll comes back.
	function fitRows() {
		document.querySelectorAll('.gsm-vtx-kpis-chat').forEach(function (row) {
			var had = row.classList.contains('gsm-vtx-fits');
			row.classList.remove('gsm-vtx-fits');
			var fits = row.scrollWidth <= row.clientWidth + 1;
			row.classList.toggle('gsm-vtx-fits', fits);
			if (fits !== had) live.forEach(function (st, el) { if (row.contains(el) && st.anim.playState === 'running') { st.anim.pause(); st.anim.play(); } });
		});
	}

	function init() {
		var ro = window.ResizeObserver ? new ResizeObserver(function (entries) {
			entries.forEach(function (e) { build(e.target, e.target.gsmVtxPseudo); });
		}) : null;
		TARGETS.forEach(function (t) {
			document.querySelectorAll(t[0]).forEach(function (el) {
				if (el.gsmVtxPseudo) return;
				el.gsmVtxPseudo = t[1];
				build(el, t[1]);
				if (ro) ro.observe(el);
			});
		});
	}
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { fitRows(); init(); }); else { fitRows(); init(); }
	var fitTimer = null;
	window.addEventListener('resize', function () { clearTimeout(fitTimer); fitTimer = setTimeout(fitRows, 200); });
	// cards added later (wizard steps, provider cards after a refresh): pick them up once the page is complete
	window.addEventListener('load', function () { setTimeout(init, 500); });
})();
