/*
 * GSM Vortex - chat loader on the store pages (3.1.3: moved from an inline script in frontend.php).
 * The chat stays an inert <template> until the page has loaded; then its CSS (edge, SRI) is added, the markup after
 * the CSS, and the chat script (edge, SRI) after jQuery. Data: window.gsmVtxLoader {assets, automation}, window.gsmVtxChat.
 */
(function () {
	var L = window.gsmVtxLoader || {}, A = L.assets || {}, allowAutomation = !!L.automation;
	function mount() {
		// automated browsers (Selenium, Puppeteer, Playwright) never get the chat - admins may test with them
		if (navigator.webdriver && !allowAutomation) return;
		if (document.getElementById('gsm-vtx-wrapper')) return;
		var link = document.createElement('link');
		link.rel = 'stylesheet';
		link.href = A.css;
		link.integrity = A.css_sri;
		link.crossOrigin = 'anonymous';
		// markup only after its CSS - no flash of an unstyled chat; CSS missing / changed (SRI) -> no chat at all
		link.onload = function () {
			var tpl = document.getElementById('gsm-vtx-tpl');
			if (!tpl || document.getElementById('gsm-vtx-wrapper')) return;
			document.body.appendChild(tpl.content.cloneNode(true));
			var wait = setInterval(function () {
				if (!window.jQuery) return;
				clearInterval(wait);
				var s = document.createElement('script');
				s.src = A.js;
				s.integrity = A.js_sri;
				s.crossOrigin = 'anonymous';
				document.body.appendChild(s);
			}, 100);
		};
		document.head.appendChild(link);
	}
	// after the page has fully loaded and the browser is idle - the chat never competes with the store page
	function whenIdle() { if ('requestIdleCallback' in window) requestIdleCallback(mount, { timeout: 3000 }); else setTimeout(mount, 300); }
	if (document.readyState === 'complete') whenIdle(); else window.addEventListener('load', whenIdle, { once: true });
})();
