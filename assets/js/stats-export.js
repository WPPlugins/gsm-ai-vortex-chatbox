/* GSM Vortex - Statistics PDF / print report (3.1.3: moved from stats-export.php). Data: window.gsmVtxExport */
(function (D) {
/* chart in the colors of the chosen theme, drawn without animation and turned into an image, then the print dialog opens */
document.querySelectorAll('.toolbar button').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });
window.addEventListener('load', function() {
	/* long KPI value (revenue): smaller font until it fits its box, never broken */
	document.querySelectorAll('.kpi b').forEach(function (v) {
		var size = parseFloat(getComputedStyle(v).fontSize), room = v.parentElement.clientWidth - 20;
		while (v.scrollWidth > room && size > 8) { size -= .5; v.style.fontSize = size + 'px'; }
	});
	var canvas = document.getElementById('vtxReportChart');
	if (canvas && window.Chart) {
		var data = D.data;
		var dots = data.labels.length > 31 ? 0 : 2.5;
		Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
		Chart.defaults.font.size = 10;
		Chart.defaults.color = D.muted;
		var chart = new Chart(canvas, {
			data: {
				labels: data.labels,
				datasets: [
					{ type: 'bar', label: D.tSessions, data: data.sessions, vxKey: 'sessions', backgroundColor: D.accentSoft, borderColor: D.accent, borderWidth: 1, borderRadius: 4, maxBarThickness: 22, order: 3 },
					{ type: 'line', label: D.tMessages, data: data.messages, vxKey: 'messages', borderColor: D.accent2, backgroundColor: D.accent2, tension: .35, borderWidth: 2, pointRadius: dots, order: 1 },
					{ type: 'line', label: D.tAtc, data: data.atc, vxKey: 'atc', borderColor: D.ok, backgroundColor: D.ok, borderDash: [5, 4], tension: .35, borderWidth: 2, pointRadius: dots, order: 2 },
					{ type: 'line', label: D.tSold, data: data.sold, vxKey: 'sold', borderColor: '#f59e0b', backgroundColor: '#f59e0b', tension: .35, borderWidth: 2.5, pointStyle: 'rectRot', pointRadius: dots + 1, order: 0 },
					// 3.1.15 as on the Statistics page: products the assistant recommended + AI orders per day (clean, no effects)
					D.sales ? { type: 'line', label: D.tShown, data: data.shown || [], vxKey: 'shown', borderColor: '#8b5cf6', backgroundColor: '#8b5cf6', cubicInterpolationMode: 'monotone', borderWidth: 2.5, pointRadius: dots, order: 0 } : null,
					D.sales ? { type: 'line', label: D.tOrders, data: data.orders || [], vxKey: 'orders', borderColor: '#10b981', backgroundColor: '#10b981', cubicInterpolationMode: 'monotone', borderWidth: 2, pointRadius: dots + .5, order: 0 } : null
				].filter(function (d) { return d && (D.hide || []).indexOf(d.vxKey) < 0 && (d.type === 'bar' || (D.sales && (d.label === D.tSold || d.label === D.tOrders)) || d.data.some(Boolean)); }) // 3.1.24: lines off in the page legend stay off
			},
			options: {
				animation: false, responsive: true, maintainAspectRatio: false, devicePixelRatio: 2,
				scales: {
					x: { grid: { display: false }, ticks: { maxTicksLimit: 14, maxRotation: 0 } },
					y: { beginAtZero: true, grid: { color: D.line }, border: { display: false }, ticks: { precision: 0 } }
				},
				// 3.1.16: the legend is plain HTML above the chart - in the picture of the chart long names were cut ("Prep")
				plugins: { legend: { display: false }, tooltip: { enabled: false } }
			}
		});
		var legend = document.createElement('div');
		legend.className = 'legend';
		chart.data.datasets.forEach(function (d) {
			var item = document.createElement('span'), dot = document.createElement('i');
			dot.style.background = d.borderColor;
			item.appendChild(dot); item.appendChild(document.createTextNode(d.label));
			legend.appendChild(item);
		});
		canvas.parentNode.parentNode.insertBefore(legend, canvas.parentNode);
		var img = new Image();
		img.alt = canvas.getAttribute('aria-label');
		img.src = chart.toBase64Image('image/png', 1);
		chart.destroy();
		canvas.replaceWith(img);
	}
	setTimeout(function() { window.print(); }, 500);
});
})(window.gsmVtxExport || {});
