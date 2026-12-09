/* GSM Vortex - moved from stats.php (wp.org: no inline scripts). Data: window.gsmVtxStatsPage */
(function (D) {
jQuery(function($) {
	var chartData = D.chart, view = D.view;
	var i18n = D.i18n;
	var ajax = D.ajax, nonce = D.nonce;

	/* chart in the colors of the active theme - rebuilt when the theme changes */
	var chart, canvas = document.getElementById('vtxMainChart');
	function themeColor(name) { return getComputedStyle(document.querySelector('.gsm-vtx-stats')).getPropertyValue(name).trim(); }
	function rgba(triplet, alpha) { return 'rgba(' + triplet.split(/\s+/).join(',') + ',' + alpha + ')'; } // comma syntax - Chart.js color parser
	/* KPI value wider than its card (revenue): smaller font, one line - also when the window is resized */
	function fitKpis() {
		document.querySelectorAll('.gsm-vtx-kpi-value').forEach(function (v) {
			v.style.fontSize = '';
			var size = parseFloat(getComputedStyle(v).fontSize), room = v.parentElement.clientWidth - parseFloat(getComputedStyle(v.parentElement).paddingLeft) - parseFloat(getComputedStyle(v.parentElement).paddingRight);
			while (v.scrollWidth > room && size > 12) { size -= 1; v.style.fontSize = size + 'px'; }
		});
	}
	fitKpis(); $(window).on('resize', fitKpis);
	// header shield / a link to the technical card: open it and show it
	function openBlocked() {
		var b = document.getElementById('gsm-vtx-blocked');
		if (b && location.hash === '#gsm-vtx-blocked') { b.open = true; b.scrollIntoView({ block: 'start' }); }
	}
	openBlocked(); $(window).on('hashchange', openBlocked);

	/* ---------- 3.1.7 motion: values count up, mini charts draw themselves (nothing when the visitor asked for less motion) ---------- */
	var still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	function fmt(n, dec, th, dp) {
		var p = Math.abs(n).toFixed(dec).split('.');
		p[0] = p[0].replace(/\B(?=(\d{3})+(?!\d))/g, th);
		return (n < 0 ? '-' : '') + p.join(dp);
	}
	document.querySelectorAll('.gsm-vtx-kpi-value[data-num]').forEach(function (v) {
		var to = parseFloat(v.dataset.num), dec = +v.dataset.dec || 0, tpl = v.dataset.tpl, start = null, ms = 900;
		if (still || !to || !tpl) return;
		function step(ts) {
			if (start === null) start = ts;
			var k = Math.min(1, (ts - start) / ms), e = 1 - Math.pow(1 - k, 3); // ease-out
			v.textContent = tpl.replace('{n}', fmt(to * e, dec, v.dataset.th, v.dataset.dp));
			if (k < 1) requestAnimationFrame(step);
		}
		requestAnimationFrame(step);
	});
	// sparkline: the series of the period as a soft area + line in the lower right corner of the tile
	document.querySelectorAll('.gsm-vtx-kpi[data-spark]').forEach(function (tile, ti) {
		var d; try { d = JSON.parse(tile.dataset.spark); } catch (e) { return; }
		if (!d || d.length < 2) return;
		// 3.1.25: drawn in the REAL size of the box (the big revenue tile stretched a 120 x 34 drawing: the line animation
		// stopped half way and the beating dot became a big ellipse)
		var id = 'vxsp' + ti, ns = 'http://www.w3.org/2000/svg';
		var svg = document.createElementNS(ns, 'svg');
		svg.setAttribute('class', 'gsm-vtx-spark'); svg.setAttribute('aria-hidden', 'true');
		tile.appendChild(svg);
		var box = svg.getBoundingClientRect(), w = Math.max(40, Math.round(box.width) || 120), h = Math.max(16, Math.round(box.height) || 34);
		var max = Math.max.apply(null, d) || 1, step = (w - 8) / (d.length - 1);
		var pts = d.map(function (v, i) { return [4 + i * step, h - 4 - (v / max) * (h - 9)]; });
		var line = pts.map(function (p, i) { return (i ? 'L' : 'M') + p[0].toFixed(1) + ' ' + p[1].toFixed(1); }).join(' ');
		svg.setAttribute('viewBox', '0 0 ' + w + ' ' + h);
		svg.innerHTML = '<defs><linearGradient id="' + id + '" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="currentColor" stop-opacity=".28"/><stop offset="1" stop-color="currentColor" stop-opacity="0"/></linearGradient></defs>' +
			'<path class="a" d="' + line + ' L' + (w - 4) + ' ' + h + ' L4 ' + h + ' Z" fill="url(#' + id + ')"/><path class="l" d="' + line + '" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/>';
		if (still) return;
		var l = svg.querySelector('.l'), len = l.getTotalLength ? l.getTotalLength() : 300;
		l.style.strokeDasharray = len; l.style.strokeDashoffset = len;
		svg.querySelector('.a').style.opacity = 0;
		setTimeout(function () { svg.classList.add('is-drawn'); l.style.strokeDashoffset = 0; svg.querySelector('.a').style.opacity = 1; }, 150 + ti * 90);
		// 3.1.8 "under voltage": once drawn, a glowing pulse runs along the line and the last day's point beats
		setTimeout(function () {
			var last = pts[pts.length - 1];
			svg.insertAdjacentHTML('beforeend', '<path class="f" d="' + line + '" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/>' +
				'<circle class="p" cx="' + last[0].toFixed(1) + '" cy="' + last[1].toFixed(1) + '" r="2.6" fill="currentColor"/>');
			var f = svg.querySelector('.f'), fl = f.getTotalLength ? f.getTotalLength() : 300;
			// 3.1.22: ONE pulse - the gap is longer than the line, it runs from before the start to past the end (two showed at once)
			var seg = fl * .16;
			f.style.strokeDasharray = seg.toFixed(1) + ' ' + (fl * 3).toFixed(1);
			f.style.setProperty('--vx-from', seg.toFixed(1));
			f.style.setProperty('--vx-to', (-fl).toFixed(1));
			svg.classList.add('is-live');
		}, 1400 + ti * 90);
	});

	/* ---------- 3.1.17 effects switch (author: "a button to turn the animation off and show the charts normally") ----------
	   remembered in this browser; off = no radar, glitch, pulse, live dots or chart animation */
	var calm = false;
	try { calm = window.localStorage.getItem('gsm_vtx_stats_fx') === 'off'; } catch (e) {}
	function paintFx() {
		$('.gsm-vtx-stats').toggleClass('vx-calm', calm);
		$('.gsm-vtx-fx').attr('aria-checked', calm ? 'false' : 'true').find('.gsm-vtx-fx-state').text(calm ? 'OFF' : 'ON');
		$('.gsm-vtx-live-dot').toggle(!calm);
	}
	paintFx();
	$(document).on('click', '.gsm-vtx-fx', function () {
		calm = !calm;
		try { window.localStorage.setItem('gsm_vtx_stats_fx', calm ? 'off' : 'on'); } catch (e) {}
		paintFx();
		if (chart) { chart.vxDots = null; chart.draw(); }
	});

	/* ---------- 3.1.32 smooth in Chrome WITH the animations running (author: "I want it animated while I scroll"):
	   the radar is a layer moved by transform (the GPU moves it, nothing is painted again per frame); effects out of the
	   viewport pause (nobody sees them). ---------- */
	if (window.IntersectionObserver) {
		var io = new IntersectionObserver(function (list) { list.forEach(function (e) { e.target.classList.toggle('vx-off', !e.isIntersecting); }); });
		$('.gsm-vtx-chart-box, .gsm-vtx-kpis-sales, .gsm-vtx-kpis-chat, .gsm-vtx-spark').each(function () { io.observe(this); });
	}

	/* ---------- 3.1.10 radar phosphor + voltage glitch (author: "the beam refreshes the trace, the chart fades until the
	   next pass; lines drop out for a millisecond like a voltage glitch") ---------- */
	if (!still) {
		// 3.1.32: the phosphor is a layer over the plot area (two passes side by side, moved by transform = drawn once, the
		// GPU only moves it): fresh right behind the beam, fading until the next pass. Before it was an animated mask on
		// the canvas (registered --vx-sweep), repainted every frame - Chrome dropped scroll frames.
		$('.gsm-vtx-chart-box').addClass('vx-phosphor').append('<div class="gsm-vtx-phos" aria-hidden="true"><i></i></div>');
		// glitch (3.1.11, author: "flat lines get spikes, like a voltage glitch"): every 1.5-4 s the main chart's lines get
		// sharp random spikes for ~90 ms (sometimes twice), the screen jerks; now and then a mini chart drops out too
		function spike() {
			if (!chart || !chart.vxReady || calm || canvas.parentNode.classList.contains('vx-off')) return;
			var keep = [];
			chart.data.datasets.forEach(function (d, i) {
				if (d.type !== 'line' || !chart.isDatasetVisible(i)) return;
				var max = Math.max.apply(null, d.data) || 1;
				keep.push([d, d.data]);
				d.data = d.data.map(function (v) { return Math.random() < .07 ? v + max * (.15 + Math.random() * .3) : v; });
			});
			if (!keep.length) return;
			var box = canvas.parentNode;
			box.classList.add('is-glitch');
			chart.update('none');
			setTimeout(function () {
				keep.forEach(function (k) { k[0].data = (k[0].vxKey && Z.src[k[0].vxKey]) || k[1]; }); // a zoom during the spike wins
				chart.update('none');
				box.classList.remove('is-glitch');
			}, 60 + Math.random() * 40);
		}
		(function labelGlitch() {
			setTimeout(function () {
				if (!document.hidden && chart && chart.vxReady && !calm) {
					chart.vxLabelGlitch = [(Math.random() - .5) * 3, (Math.random() - .5) * 1.5, .45 + Math.random() * .3];
					chart.render();
					setTimeout(function () { chart.vxLabelGlitch = null; chart.render(); }, 50 + Math.random() * 40);
				}
				labelGlitch();
			}, 6000 + Math.random() * 10000);
		})();
		(function glitch() {
			setTimeout(function () {
				if (!document.hidden) {
					spike(); if (Math.random() < .15) setTimeout(spike, 220);
					if (Math.random() < .2) {
						var sp = $('.gsm-vtx-spark.is-live'), el = sp.eq(Math.floor(Math.random() * sp.length));
						el.addClass('is-glitch'); setTimeout(function () { el.removeClass('is-glitch'); }, 80);
					}
				}
				glitch();
			}, 5000 + Math.random() * 9000); // 3.1.12: rarer, at random
		})();
	}

	/* ---------- the conversation strip: a slider with arrows when it does not fit ---------- */
	$('.gsm-vtx-kpis-chat').each(function () {
		var strip = this, $wrap = $(strip).wrap('<div class="gsm-vtx-strip"></div>').parent();
		var $prev = $('<button type="button" class="gsm-vtx-strip-arrow is-prev" aria-label="&larr;">&lsaquo;</button>'), $next = $('<button type="button" class="gsm-vtx-strip-arrow is-next" aria-label="&rarr;">&rsaquo;</button>');
		$wrap.append($prev, $next);
		function arrows() {
			var more = strip.scrollWidth > strip.clientWidth + 2;
			$prev.prop('hidden', !more || strip.scrollLeft < 4);
			$next.prop('hidden', !more || strip.scrollLeft + strip.clientWidth >= strip.scrollWidth - 4);
		}
		$prev.on('click', function () { strip.scrollBy({ left: -strip.clientWidth * .8, behavior: still ? 'auto' : 'smooth' }); });
		$next.on('click', function () { strip.scrollBy({ left: strip.clientWidth * .8, behavior: still ? 'auto' : 'smooth' }); });
		$(strip).on('scroll', arrows); $(window).on('resize', arrows); arrows();
	});

	/* ---------- lists card: tabs (Bought via the chat / Best sellers / Asked for) ---------- */
	function showPanel(key) {
		var $tab = $('.gsm-vtx-lists-tab[data-panel="' + key + '"]');
		if (!$tab.length) return false;
		$('.gsm-vtx-lists-tab').removeClass('is-current').attr('aria-selected', 'false');
		$tab.addClass('is-current').attr('aria-selected', 'true');
		$('.gsm-vtx-lists-panel').prop('hidden', true).filter('#gsm-vtx-panel-' + key).prop('hidden', false);
		return true;
	}
	$(document).on('click', '.gsm-vtx-lists-tab', function () { showPanel($(this).data('panel')); });
	// the "Not available" tile links to #gsm-vtx-requests: open that tab
	function requestsHash() { if (location.hash === '#gsm-vtx-requests' && (showPanel('requests') || true)) { var c = document.getElementById('gsm-vtx-lists'); if (c) c.scrollIntoView({ block: 'start' }); } }
	requestsHash(); $(window).on('hashchange', requestsHash);
	if (document.fonts && document.fonts.ready) document.fonts.ready.then(fitKpis);

	function drawChart() {
		if (!canvas || !window.Chart) return;
		if (chart) chart.destroy();
		var a1 = themeColor('--vx-a1'), a2 = themeColor('--vx-a2'), ok = themeColor('--vx-ok'), warn = themeColor('--vx-warn'), muted = themeColor('--vx-muted'), text = themeColor('--vx-text');
		var line = themeColor('--vx-line'), panel = themeColor('--vx-panel-solid'), font = themeColor('--vx-font');
		var ctx = canvas.getContext('2d'), h = canvas.parentNode.clientHeight || 300;
		var barFill = ctx.createLinearGradient(0, 0, 0, h); barFill.addColorStop(0, rgba(a1, .55)); barFill.addColorStop(1, rgba(a1, .08));
		var lineFill = ctx.createLinearGradient(0, 0, 0, h); lineFill.addColorStop(0, rgba(a2, .28)); lineFill.addColorStop(1, rgba(a2, 0));
		Chart.defaults.font.family = font;
		Chart.defaults.color = muted;
		// 3.1.19 (author): the glow only on dark themes (on a light page it only blurs the lines); never with animations off
		function vxGlowOn() { var $s = $('.gsm-vtx-stats').first(); return $s.attr('data-vx-scheme') === 'dark' && !$s.hasClass('vx-calm'); }
		// 3.1.9 life: glowing lines, a crosshair that follows the mouse, a beating dot on today's point of every line
		var vxGlow = { id: 'vxGlow',
			beforeDatasetDraw: function (c, a) { var d = c.data.datasets[a.index]; if (!d.vxGlow || !vxGlowOn()) return; c.ctx.save(); c.ctx.shadowColor = d.borderColor; c.ctx.shadowBlur = 10; },
			afterDatasetDraw: function (c, a) { if (c.data.datasets[a.index].vxGlow && vxGlowOn()) c.ctx.restore(); } };
		// 3.1.11 labels (axes, legend) glow all the time and glitch on their own - the radar fades only the plot area
		var vxLabels = { id: 'vxLabels',
			beforeDraw: function (c) {
				var g = c.ctx, j = c.vxLabelGlitch;
				g.save(); g.shadowBlur = 0; // 3.1.20 (author): no glow on the text (axes, legend) - lines only
				if (j) { g.translate(j[0], j[1]); g.globalAlpha = j[2]; }
			},
			beforeDatasetsDraw: function (c) { c.ctx.restore(); },
			afterDraw: function (c) {
				var a = c.chartArea, box = canvas.parentNode, r = canvas.getBoundingClientRect();
				// radar mask leaves the label strips (left, top, bottom, right of the plot) at full light
				box.style.setProperty('--vx-pl', a.left + 'px'); box.style.setProperty('--vx-pt', a.top + 'px');
				box.style.setProperty('--vx-pb', Math.max(0, r.height - a.bottom) + 'px'); box.style.setProperty('--vx-pr', Math.max(0, r.width - a.right) + 'px');
			} };
		var vxCross = { id: 'vxCross', afterDatasetsDraw: function (c) {
			var act = c.tooltip && c.tooltip.getActiveElements ? c.tooltip.getActiveElements() : [];
			if (!act.length) return;
			var x = act[0].element.x, y = c.chartArea, g = c.ctx;
			g.save(); g.strokeStyle = rgba(a1, .45); g.setLineDash([4, 4]); g.lineWidth = 1; g.beginPath(); g.moveTo(x, y.top); g.lineTo(x, y.bottom); g.stroke(); g.restore();
		} };
		var vxLive = { id: 'vxLive', afterRender: function (c) {
			var box = canvas.parentNode, still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
			if (still || !c.vxReady || $('.gsm-vtx-stats').hasClass('vx-calm')) { $(box).find('.gsm-vtx-live-dot').remove(); c.vxDots = null; return; } // after the first animation; not with effects off
			// only when the points moved (first draw done, resize, legend click) - hover redraws keep the beating dots
			var dots = [];
			c.data.datasets.forEach(function (d, i) {
				if (d.type !== 'line' || d.vxSoft || !c.isDatasetVisible(i) || !d.data.some(Boolean)) return;
				var meta = c.getDatasetMeta(i), pt = meta.data[meta.data.length - 1];
				if (pt && pt.x >= c.chartArea.left - 1 && pt.x <= c.chartArea.right + 1) dots.push([Math.round(pt.x), Math.round(pt.y), d.borderColor]);
			});
			var key = JSON.stringify(dots);
			if (c.vxDots === key) return;
			c.vxDots = key;
			$(box).find('.gsm-vtx-live-dot').remove();
			dots.forEach(function (p) { $('<span class="gsm-vtx-live-dot" aria-hidden="true"></span>').css({ left: p[0], top: p[1], color: p[2] }).appendTo(box); });
		} };
		function vxTip(ctxT) {
			var box = canvas.parentNode, t = ctxT.tooltip, $tip = $(box).children('.gsm-vtx-tip');
			if (!$tip.length) $tip = $('<div class="gsm-vtx-tip" role="status" aria-live="polite"></div>').appendTo(box);
			if (!t || t.opacity === 0) { $tip.removeClass('is-on'); return; }
			var html = '<strong>' + $('<i>').text((t.title || []).join(' ')).html() + '</strong>';
			(t.dataPoints || []).forEach(function (p) {
				var col = p.dataset.borderColor || p.dataset.backgroundColor;
				html += '<span><i style="background:' + col + ';box-shadow:0 0 6px ' + col + '"></i>' + $('<b>').text(p.dataset.label).html() + ': <em>' + $('<b>').text(p.formattedValue).html() + '</em></span>';
			});
			$tip.html(html).addClass('is-on');
			var w = $tip.outerWidth(), bw = box.clientWidth, x = t.caretX + 14;
			if (x + w > bw - 6) x = t.caretX - w - 14;
			$tip.css({ left: Math.max(4, x), top: Math.max(4, t.caretY - $tip.outerHeight() / 2) });
		}
		chart = new Chart(ctx, {
			plugins: [vxLabels, vxGlow, vxCross, vxLive],
			data: {
				labels: chartData.labels,
				// tab "Conversations": conversations + messages; tab "Sales": conversations + add to cart + sold via chat
				// 3.1.9 (author: "it looks like a downer when it is always zero"): the work of the assistant shows - products it
				// recommended, AI orders, messages as a soft area; monotone curves (no dips below zero / spikes between points)
				datasets: [
					{ type: 'bar', label: i18n.sessions, data: chartData.sessions, vxKey: 'sessions', backgroundColor: barFill, borderColor: rgba(a1, .9), borderWidth: 1, borderRadius: 6, maxBarThickness: 28, order: 5 },
					{ type: 'line', label: i18n.messages, data: chartData.messages, vxKey: 'messages', borderColor: rgba(a2, .55), backgroundColor: lineFill, fill: true, cubicInterpolationMode: 'monotone', borderWidth: 1.5, pointRadius: 0, pointHoverRadius: 5, order: 6, vxSoft: true },
					view === 'chat' ? null : { type: 'line', label: i18n.shown, data: chartData.shown || [], vxKey: 'shown', borderColor: '#a78bfa', backgroundColor: '#a78bfa', cubicInterpolationMode: 'monotone', borderWidth: 3, pointRadius: chartData.labels.length > 31 ? 0 : 3, pointHoverRadius: 7, order: 1, vxGlow: true },
					view === 'chat' ? null : { type: 'line', label: i18n.atc, data: chartData.atc, vxKey: 'atc', borderColor: '#60a5fa', backgroundColor: '#60a5fa', borderDash: [6, 4], cubicInterpolationMode: 'monotone', borderWidth: 2, pointRadius: chartData.labels.length > 31 ? 0 : 3, pointHoverRadius: 6, order: 2 },
					view === 'chat' ? null : { type: 'line', label: i18n.orders, data: chartData.orders || [], vxKey: 'orders', borderColor: '#10b981', backgroundColor: '#10b981', yAxisID: 'y1', pointBorderColor: '#fff', pointBorderWidth: 1.5, cubicInterpolationMode: 'monotone', borderWidth: 2.5, pointStyle: 'circle', pointRadius: function (c) { return c.raw ? 6 : 0; }, pointHoverRadius: 9, order: 0, vxGlow: true, vxKeep: true },
					// inquiries to the seller (2.77) - shown when the feature is on or there were some
					(!chartData.inquiries.some(Boolean) && !D.inquiries) ? null : { type: 'line', label: i18n.inquiries, data: chartData.inquiries, vxKey: 'inquiries', borderColor: '#22d3ee', backgroundColor: '#22d3ee', cubicInterpolationMode: 'monotone', borderWidth: 2.5, pointStyle: 'triangle', pointRadius: chartData.labels.length > 31 ? 0 : 4, pointHoverRadius: 7, order: 0 },
					view === 'chat' ? null : { type: 'line', label: i18n.sold, data: chartData.sold, vxKey: 'sold', borderColor: '#f59e0b', backgroundColor: '#f59e0b', yAxisID: 'y1', cubicInterpolationMode: 'monotone', borderWidth: 2.5, pointStyle: 'rectRot', pointRadius: function (c) { return c.raw ? 6 : 0; }, pointHoverRadius: 9, order: 0, vxGlow: true, vxKeep: true }
				].filter(function (d) { return d && (d.type === 'bar' || d.vxKeep || d.data.some(Boolean)); }) // 3.1.14: sales lines (sold via chat, AI orders) always shown
				 .map(function (d) { d.hidden = hidden.indexOf(d.vxKey) >= 0; return d; }) // 3.1.24: lines turned off in the legend
			},
			options: {
				responsive: true, maintainAspectRatio: false,
				interaction: { mode: 'index', intersect: false },
				// 3.1.7: bars grow day by day, then the lines draw one after another
				animation: (window.matchMedia('(prefers-reduced-motion: reduce)').matches || $('.gsm-vtx-stats').hasClass('vx-calm')) ? false : {
					duration: 650, easing: 'easeOutQuart',
					onComplete: function (a) { if (!a.chart.vxReady) { a.chart.vxReady = true; a.chart.draw(); } },
					delay: function (c) { return c.type === 'data' && c.mode === 'default' ? c.dataIndex * Math.min(45, 900 / chartData.labels.length) + c.datasetIndex * 220 : 0; }
				},
				scales: {
					x: { grid: { display: false }, border: { color: line }, ticks: { maxTicksLimit: 12, maxRotation: 0 } },
					// 3.1.23 (author: "lift the sales above"): two bands in one chart, the same days - SALES on top (AI orders, sold via
					// chat, own scale), ACTIVITY below (conversations, messages, recommended, cart, inquiries); without a shop one band
					y: { stack: 'vx', stackWeight: view === 'chat' ? 1 : 1.7, beginAtZero: true, grid: { color: line }, border: { display: false }, ticks: { precision: 0 },
						title: { display: view !== 'chat', text: i18n.activity, color: muted, font: { size: 10, weight: '700' } } },
					y1: { stack: 'vx', stackWeight: 1, offset: true, display: view !== 'chat', beginAtZero: true, grid: { color: rgba('16 185 129', .18) }, border: { color: rgba('16 185 129', .5) }, ticks: { precision: 0, color: '#10b981', maxTicksLimit: 4 },
						title: { display: true, text: i18n.sales, color: '#10b981', font: { size: 10, weight: '700' } },
						suggestedMax: Math.max(2, Math.max.apply(null, (chartData.orders || [0]).concat(chartData.sold || [0]))) }
				},
				plugins: {
					vxGlow: {}, vxCross: {}, vxLive: {},
					legend: { display: false }, // 3.1.24: HTML legend with a switch per line (above the chart)
					// 3.1.13 (author: "the balloon over everything, not touched by the radar"): an HTML balloon above the beam / mask
					tooltip: { enabled: false, external: vxTip }
				}
			}
		});
		legendBuild();
		// keep the zoom over a rebuild (theme change) - and do not cut the first animation when nothing is zoomed
		if (Z.mode === 'hour' || Z.to - Z.from + 1 < chartData.labels.length) applyZoom(false); else zoomUi();
	}

	/* ---------- 3.1.24 legend switches (author: "click a label to turn that line off, a toggle instead of the dot, remembered
	   also in the CSV / PDF export"): remembered in this browser; the export links carry &hide=... ---------- */
	var hidden = [];
	try { hidden = JSON.parse(window.localStorage.getItem('gsm_vtx_chart_hidden') || '[]') || []; } catch (e) { hidden = []; }
	function exportLinks() {
		$('a[href*="gsm_vtx_export_csv"], a[href*="gsm_vtx_export_pdf"]').each(function () {
			var u = new window.URL(this.href);
			if (hidden.length) u.searchParams.set('hide', hidden.join(',')); else u.searchParams.delete('hide');
			this.href = u.toString();
		});
	}
	function legendBuild() {
		var $l = $('.gsm-vtx-chart-legend').empty();
		if (!chart) return;
		chart.data.datasets.forEach(function (d, i) {
			var off = !chart.isDatasetVisible(i);
			$('<button type="button" class="gsm-vtx-legend-item" role="switch"></button>').attr('aria-checked', off ? 'false' : 'true').css('--vx-c', d.borderColor && typeof d.borderColor === 'string' ? d.borderColor : rgba(themeColor('--vx-a1'), 1))
				.append('<span class="gsm-vtx-legend-switch" aria-hidden="true"><span></span></span>').append($('<span></span>').text(d.label))
				.on('click', function () {
					var nowOff = chart.isDatasetVisible(i);
					chart.setDatasetVisibility(i, !nowOff);
					$(this).attr('aria-checked', nowOff ? 'false' : 'true');
					hidden = hidden.filter(function (k) { return k !== d.vxKey; });
					if (nowOff && d.vxKey) hidden.push(d.vxKey);
					try { window.localStorage.setItem('gsm_vtx_chart_hidden', JSON.stringify(hidden)); } catch (e) {}
					chart.vxDots = null; chart.update(); exportLinks();
				}).appendTo($l);
		});
		exportLinks();
	}

	/* ---------- 3.1.16 zoom (author: "zoom in / out on the days, hours as the unit, and scroll") ----------
	   - / + buttons, Ctrl or Cmd + wheel over the chart (a plain wheel still scrolls the page), drag to move, the slider under
	   the chart scrolls. At 3 days or less the chart loads the hours of those days and shows hours; zooming out goes back. */
	var Z = { mode: 'day', src: chartData, from: 0, to: chartData.labels.length - 1 };
	var hourCache = {};
	function total() { return Z.src.labels.length; }
	function applyZoom(animate) {
		if (!chart) return;
		chart.data.labels = Z.src.labels;
		chart.data.datasets.forEach(function (d) { if (d.vxKey && Z.src[d.vxKey]) d.data = Z.src[d.vxKey]; });
		chart.options.scales.x.min = Z.from;
		chart.options.scales.x.max = Z.to;
		chart.vxDots = null;
		chart.update(animate ? undefined : 'none');
		zoomUi();
	}
	function zoomUi() {
		var len = Z.to - Z.from + 1, zoomed = Z.mode === 'hour' || len < total();
		$('.gsm-vtx-zoom-unit').text(Z.mode === 'hour' ? D.tHours : D.tDays);
		$('.gsm-vtx-zoom-reset').prop('hidden', !zoomed);
		$('.gsm-vtx-zoom-out').prop('disabled', !zoomed);
		$('.gsm-vtx-zoom-in').prop('disabled', Z.mode === 'hour' && len <= 6);
		$('.gsm-vtx-chart-scroll').prop('hidden', len >= total()).attr('max', Math.max(0, total() - len)).val(Z.from);
	}
	function setWindow(from, len) {
		len = Math.max(1, Math.min(total(), len));
		from = Math.max(0, Math.min(total() - len, Math.round(from)));
		Z.from = from; Z.to = from + len - 1;
	}
	// 3.1.17: the hours of the WHOLE period are loaded once - scrolling in hours reaches every day
	function toHours(dFrom, dTo) {
		var days = chartData.days, key = days[0] + '|' + days[days.length - 1];
		var go = function (h) { Z.mode = 'hour'; Z.src = h; setWindow(dFrom * 24, (dTo - dFrom + 1) * 24); keepData(); applyZoom(true); };
		if (hourCache[key]) return go(hourCache[key]);
		$('.gsm-vtx-chart-zoom').addClass('is-busy');
		$.post(ajax, { action: 'gsm_vtx_stats_hours', nonce: nonce, start: days[0], end: days[days.length - 1], test: D.test || '' }).then(function (r) {
			$('.gsm-vtx-chart-zoom').removeClass('is-busy');
			if (r && r.success) { hourCache[key] = r.data; go(r.data); }
		}, function () { $('.gsm-vtx-chart-zoom').removeClass('is-busy'); });
	}
	// 3.1.18 (author: "the zoom is not precise, I easily end up without a chart"): activity of a point, the centre of the
	// activity in a range, and a window never left empty
	function act(i) { var a = 0; ['sessions', 'messages', 'shown', 'atc', 'orders', 'sold', 'inquiries'].forEach(function (k) { a += (Z.src[k] && Z.src[k][i]) || 0; }); return a; }
	function massCenter(from, to) {
		var sum = 0, w = 0;
		for (var i = from; i <= to; i++) { var a = act(i); sum += a * i; w += a; }
		return w ? sum / w : (from + to) / 2;
	}
	function keepData() {
		var len = Z.to - Z.from + 1;
		for (var i = Z.from; i <= Z.to; i++) if (act(i)) return;
		// empty window: move to the nearest activity (left or right), keep the size
		var best = -1, dist = Infinity;
		for (var j = 0; j < total(); j++) if (act(j) && Math.abs(j - (Z.from + Z.to) / 2) < dist) { dist = Math.abs(j - (Z.from + Z.to) / 2); best = j; }
		if (best >= 0) setWindow(best - len / 2 + .5, len);
	}
	function zoom(dir, at) {
		var len = Z.to - Z.from + 1, center = at === undefined ? massCenter(Z.from, Z.to) : at;
		if (dir > 0) {
			var nl = Math.max(Z.mode === 'hour' ? 6 : 1, Math.round(len * .66));
			if (nl === len) nl = len - 1;
			if (Z.mode === 'day' && nl <= 2) { var a = Math.max(0, Math.min(total() - nl, Math.round(center - nl / 2 + .5))); return toHours(a, a + nl - 1); }
			setWindow(center - nl / 2 + .5, nl);
			keepData();
		} else {
			var wide = Math.min(total(), len * 2);
			if (Z.mode === 'hour' && wide > 72) {
				// back to days around the same moment
				var dl = Math.min(chartData.labels.length, Math.ceil(wide / 24) + 1), mid = center / 24;
				Z.mode = 'day'; Z.src = chartData; setWindow(mid - dl / 2, dl); return applyZoom(true);
			}
			setWindow(center - wide / 2 + .5, Math.max(wide, len + 1));
		}
		applyZoom(true);
	}
	$('.gsm-vtx-zoom-in').on('click', function () { zoom(1); });
	$('.gsm-vtx-zoom-out').on('click', function () { zoom(-1); });
	$('.gsm-vtx-zoom-reset').on('click', function () { Z.mode = 'day'; Z.src = chartData; setWindow(0, chartData.labels.length); applyZoom(true); });
	$('.gsm-vtx-chart-scroll').on('input', function () { setWindow(+this.value, Z.to - Z.from + 1); applyZoom(false); });
	if (canvas) {
		canvas.addEventListener('wheel', function (e) {
			if (!e.ctrlKey && !e.metaKey) return; // a plain wheel scrolls the page
			e.preventDefault();
			var a = chart.chartArea, rel = Math.max(0, Math.min(1, (e.offsetX - a.left) / (a.right - a.left)));
			zoom(e.deltaY < 0 ? 1 : -1, Z.from + rel * (Z.to - Z.from));
		}, { passive: false });
		var drag = null;
		canvas.addEventListener('pointerdown', function (e) { if (Z.to - Z.from + 1 < total()) { drag = { x: e.clientX, from: Z.from }; canvas.setPointerCapture(e.pointerId); canvas.classList.add('is-dragging'); } });
		canvas.addEventListener('pointermove', function (e) {
			if (!drag) return;
			var a = chart.chartArea, per = (a.right - a.left) / (Z.to - Z.from + 1);
			var nf = Math.round(drag.from - (e.clientX - drag.x) / per);
			if (nf !== Z.from) { setWindow(nf, Z.to - Z.from + 1); applyZoom(false); }
		});
		var end = function () { drag = null; canvas.classList.remove('is-dragging'); };
		canvas.addEventListener('pointerup', end); canvas.addEventListener('pointercancel', end);
	}

	drawChart();
	$(document).on('gsmvtx:theme', drawChart);

	/* conversations open in a modal; ← → move between conversations of this page, Esc closes */
	var ids = $('.gsm-vtx-row').map(function() { return $(this).data('id'); }).get(), current = -1, lastFocus = null;
	var $modal = $('.gsm-vtx-modal'), $body = $modal.find('.gsm-vtx-modal-body');
	function openChat(index) {
		if (index < 0 || index >= ids.length) return;
		current = index;
		$('.gsm-vtx-row').removeClass('is-active').eq(index).addClass('is-active');
		$modal.prop('hidden', false); $('body').addClass('gsm-vtx-wizard-is-open');
		$modal.find('.gsm-vtx-modal-pos').text('· ' + (index + 1) + ' ' + i18n.of + ' ' + ids.length);
		$modal.find('.gsm-vtx-modal-prev').prop('disabled', index === 0);
		$modal.find('.gsm-vtx-modal-next').prop('disabled', index === ids.length - 1);
		$modal.find('.gsm-vtx-modal-title').text('');
		$modal.find('.gsm-vtx-convo-meta').text('');
		$body.html('<p class="gsm-vtx-modal-loading">' + i18n.loading + '</p>');
		$.post(ajax, { action: 'gsm_vtx_chat_view', nonce: nonce, id: ids[index] }).then(function(res) {
			if (index !== current) return;
			if (!res || !res.success) { $body.html('<p class="gsm-vtx-modal-loading">' + i18n.failed + '</p>'); return; }
			$modal.find('.gsm-vtx-modal-title').text(res.data.title);
			$modal.find('.gsm-vtx-convo-meta').html(res.data.meta);
			$body.html(res.data.html).scrollTop(0).trigger('focus');
		}, function() { $body.html('<p class="gsm-vtx-modal-loading">' + i18n.failed + '</p>'); });
	}
	function closeChat() {
		$modal.prop('hidden', true); $('body').removeClass('gsm-vtx-wizard-is-open');
		$('.gsm-vtx-row').removeClass('is-active');
		if (lastFocus) lastFocus.focus();
	}
	/* a conversation that may not be on this page of the list ("Asked for, but not available" -> View chat) */
	$(document).on('click', '.gsm-vtx-open-chat-id', function(e) {
		e.preventDefault(); lastFocus = this;
		var id = $(this).data('chat-id'), at = ids.indexOf(id);
		if (at < 0) { ids.push(id); $('.gsm-vtx-row').removeClass('is-active'); at = ids.length - 1; }
		openChat(at);
	});
	$('.gsm-vtx-row').on('click', function(e) {
		if ($(e.target).closest('a:not(.gsm-vtx-open-chat), code, td.check').length) return;
		e.preventDefault(); lastFocus = this; openChat(ids.indexOf($(this).data('id')));
	}).on('keydown', function(e) { if (e.key === 'Enter') { lastFocus = this; openChat(ids.indexOf($(this).data('id'))); } });
	/* delete one conversation (list button or the modal) - row removed, the modal moves on to the next one */
	function deleteChat(id) {
		if (!window.confirm(i18n.confirmDelete)) return $.Deferred().reject();
		return $.post(ajax, { action: 'gsm_vtx_chat_delete', nonce: nonce, id: id }).then(function(res) {
			if (!res || !res.success) { window.alert(i18n.deleteFailed); return $.Deferred().reject(); }
			var index = ids.indexOf(id);
			$('.gsm-vtx-row[data-id="' + id + '"]').fadeOut(200, function() { $(this).remove(); });
			if (index > -1) ids.splice(index, 1);
			return index;
		});
	}
	/* bulk delete: select all on the page, count, confirm with the number */
	var $checks = function() { return $('.gsm-vtx-row td.check input'); };
	function bulkCount() {
		var n = $checks().filter(':checked').length;
		$('.gsm-vtx-bulk-count').text(n ? i18n.selected.replace('%d', n) : '');
		$('.gsm-vtx-check-all').prop('checked', n > 0 && n === $checks().length).prop('indeterminate', n > 0 && n < $checks().length);
	}
	$('.gsm-vtx-check-all').on('change', function() { $checks().prop('checked', this.checked); bulkCount(); });
	$(document).on('change', '.gsm-vtx-row td.check input', bulkCount);
	$('#gsm-vtx-bulk-form').on('submit', function(e) {
		var n = $checks().filter(':checked').length;
		if ($('#gsm-vtx-bulk-action').val() !== 'delete') { e.preventDefault(); window.alert(i18n.bulkAction); return; }
		if (!n) { e.preventDefault(); window.alert(i18n.bulkNone); return; }
		if (!window.confirm(i18n.bulkConfirm.replace('%d', n))) e.preventDefault();
	});
	$('.gsm-vtx-delete-chat').on('click', function(e) {
		e.stopPropagation();
		deleteChat($(this).closest('.gsm-vtx-row').data('id'));
	});
	$modal.find('.gsm-vtx-modal-delete').on('click', function() {
		deleteChat(ids[current]).then(function(index) {
			if (!ids.length) closeChat(); else openChat(Math.min(index, ids.length - 1));
		});
	});
	$modal.find('.gsm-vtx-modal-prev').on('click', function() { openChat(current - 1); });
	$modal.find('.gsm-vtx-modal-next').on('click', function() { openChat(current + 1); });
	$modal.find('.gsm-vtx-modal-close').on('click', closeChat);
	$modal.on('click', function(e) { if (e.target === this) closeChat(); });
	$(document).on('keydown', function(e) {
		if ($modal.prop('hidden')) return;
		if (e.key === 'Escape') closeChat();
		if (e.key === 'ArrowLeft') openChat(current - 1);
		if (e.key === 'ArrowRight') openChat(current + 1);
	});
});
})(window.gsmVtxStatsPage || {});

/* PDF button: the chosen "PDF look" (or the current admin theme) goes with the link (moved from an onclick attribute) */
document.addEventListener('click', function (e) {
	var a = e.target.closest('.gsm-vtx-export-pdf');
	if (!a) return;
	var w = a.closest('.gsm-vtx-space'), sel = document.getElementById('gsm-vtx-pdf-look'), look = sel ? sel.value : '', u = new window.URL(a.href);
	var pick = look ? look.split(':') : [w ? w.getAttribute('data-vx-theme') : '', w ? w.getAttribute('data-vx-scheme') : ''];
	u.searchParams.set('vx_look', look); u.searchParams.set('vx_theme', pick[0] || ''); u.searchParams.set('vx_scheme', pick[1] || '');
	a.href = u.toString();
});
