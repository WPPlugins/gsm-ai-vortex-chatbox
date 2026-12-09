/* GSM Vortex - moved from admin-settings-page.php (wp.org: no inline scripts) */
jQuery(document).ready(function($) {
	function activateTab(selector) {
		if (!selector || selector === '#') selector = '#gsm-tab-api';
		// 3.1.62: tabs merged - old addresses open the card that moved
		selector = { '#gsm-tab-stats': '#gsm-vtx-card-tracking', '#gsm-tab-personality': '#gsm-vtx-card-personality' }[selector] || selector;
		// a settings card instead of a tab (links from Manuals & help, 2.83): its tab opens, then the card is shown
		var $card = /^#[\w-]+$/.test(selector) ? $(selector).filter('.gsm-vtx-setting-card') : $();
		if ($card.length) selector = '#' + $card.closest('.gsm-vtx-tab-content').attr('id');

		$('.nav-tab').removeClass('nav-tab-active');
		$('.nav-tab[href="' + selector + '"]').addClass('nav-tab-active');

		$('.gsm-vtx-tab-content').removeClass('gsm-active').hide();
		$(selector).addClass('gsm-active').show();
		$(document).trigger('gsmvtx:tab', [selector]); // right column (admin-settings-nav.js)

		var currentUrl = window.location.href.split('#')[0].split('&settings-updated')[0].split('&cache_cleared')[0].split('&last_tab')[0];
		$('#gsm_active_tab_referer').val(currentUrl + selector);

		if (!$card.length) return;
		if ($card.is('details')) $card.prop('open', true);
		$('html, body').animate({ scrollTop: $card.offset().top - 90 }, 250);
		$card.addClass('is-flash');
		setTimeout(function () { $card.removeClass('is-flash'); }, 2600);
	}

	$('.nav-tab').on('click', function(e) {
		e.preventDefault();
		var targetHash = $(this).attr('href');
		// 3.1.62 (author): a click on a tab closes every accordion, the tab starts from the top
		$('.gsm-vtx-tab-content details[open]').prop('open', false);
		var $tabs = $('.gsm-nav-tab-wrapper');
		if ($tabs.length && $(window).scrollTop() > $tabs.offset().top) window.scrollTo(0, $tabs.offset().top - 40);
		window.location.hash = targetHash;
		activateTab(targetHash);
	});
	var urlParams = new URLSearchParams(window.location.search);
	var lastTab = urlParams.get('last_tab');
	var hash = window.location.hash;

	// a link to another card / tab while the page is open (e.g. the same address with a new #)
	$(window).on('hashchange', function () { if (window.location.hash) activateTab(window.location.hash); });

	// 3.1.62 (author): after "Save Settings" the same tab, the same open accordions and the same place on the page
	var KEY = 'gsmVtxSettingsState', saved = null;
	try { saved = JSON.parse(window.sessionStorage.getItem(KEY) || 'null'); window.sessionStorage.removeItem(KEY); } catch (e) { saved = null; }
	if (saved && (!saved.time || Date.now() - saved.time > 120000)) saved = null;
	$('.gsm-vtx-footer').closest('form').on('submit', function () {
		var $all = $(this).find('details'), open = [];
		$all.each(function (i) { if (this.open) open.push(i); });
		try { window.sessionStorage.setItem(KEY, JSON.stringify({ time: Date.now(), tab: '#' + ($('.gsm-vtx-tab-content.gsm-active').attr('id') || 'gsm-tab-api'), open: open, y: Math.round($(window).scrollTop()) })); } catch (e) {}
	});

	if (lastTab) {
		activateTab('#' + lastTab);
	} else if (saved && saved.tab && $(saved.tab).length && (!hash || $(hash).closest('.gsm-vtx-tab-content').attr('id') === saved.tab.slice(1) || hash === saved.tab)) {
		activateTab(saved.tab);
	} else if (hash) {
		activateTab(hash);
	} else {
		activateTab('#gsm-tab-api');
	}
	if (saved && !lastTab) {
		var $details = $('.gsm-vtx-footer').closest('form').find('details');
		(saved.open || []).forEach(function (i) { if ($details[i]) $details[i].open = true; });
		if (saved.y) window.scrollTo(0, saved.y);
	}
	$('.gsm-clear-cache-btn').on('click', function() {
		var currentHash = window.location.hash || '#gsm-tab-api';
		var originalHref = $(this).attr('href');
		$(this).attr('href', originalHref + '&last_tab=' + currentHash.replace('#', ''));
	});

	setTimeout(function() {
		$('.notice.is-dismissible').fadeOut('slow');
	}, 5000);

	$('#gsm-vtx-route-search').on('keyup', function() {
		var term = $(this).val().toLowerCase();
		$('#gsm-vtx-route-select option').each(function() {
			$(this).toggle($(this).text().toLowerCase().indexOf(term) > -1);
		});
	});
});

/* Security tab > Test visitors: "Add my address" (moved from admin-settings-tabs.php) */
document.addEventListener('click', function (e) {
	var b = e.target.closest('.gsm-vtx-add-my-ip');
	if (!b) return;
	var f = document.getElementById('gsmVtxTestIps'), list = f.value.split(/\s+/).filter(Boolean);
	if (list.indexOf(b.dataset.ip) < 0) { list.push(b.dataset.ip); f.value = list.join('\n'); f.dispatchEvent(new Event('input', { bubbles: true })); }
});
