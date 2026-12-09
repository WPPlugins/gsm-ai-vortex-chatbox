/**
 * GSM Vortex 3.1.62 - settings page, right column (author: "an advanced breadcrumb - you know what you look at and in
 * which tab"): Settings > tab > the card on screen, then every card of the tab (group titles too). A click scrolls to the
 * card (an accordion opens); the card on screen is marked while scrolling. On wide screens the UI tab has the chat preview
 * on the right - there the column sits above the preview (cards as a short list of chips).
 * Built from the page itself: tab = .gsm-vtx-tab-content.gsm-active, cards = .gsm-vtx-setting-card, groups = .gsm-vtx-group-title.
 * The tab script (admin-settings-tabs.js) fires "gsmvtx:tab" with the tab selector.
 */
(function ($) {
	'use strict';
	const D = window.gsmVtxNav || {};
	const $nav = $('[data-vtx-nav]');
	if (!$nav.length) return;
	const $layout = $nav.closest('.gsm-vtx-settings-layout');
	const $home = $nav.parent();
	const $crumb = $nav.find('[data-vtx-nav-crumb]');
	const $list = $nav.find('[data-vtx-nav-list]');
	const wide = window.matchMedia ? window.matchMedia('(min-width: 1281px)') : { matches: true };
	let $tab = $(), cards = [], current = null, ticking = false;

	// the title of a card without its "Advanced" tag, badge, "?" and "Woo" tag
	function cardTitle(card) {
		const $t = $(card).find('.gsm-vtx-sc-title').first().clone();
		$t.find('.gsm-vtx-sc-more, .gsm-vtx-sc-badge, .gsm-vtx-sc-help, .gsm-vtx-woo-tag').remove();
		return $.trim($t.text().replace(/\s+/g, ' '));
	}
	function crumb(cardName) {
		// only the tab's own text: the search / status count badges inside the tab link stay out ("Povezivanje1")
		const tabName = $.trim($('.nav-tab[href="#' + $tab.attr('id') + '"]').contents().filter(function () { return this.nodeType === 3; }).text().replace(/\s+/g, ' '));
		$crumb.empty();
		[D.settings || 'Settings', tabName, cardName].filter(Boolean).forEach(function (part, i, all) {
			$('<span>').addClass(i === all.length - 1 ? 'is-here' : '').text(part).appendTo($crumb);
		});
	}
	function build(selector) {
		$tab = $(selector).closest('.gsm-vtx-tab-content');
		if (!$tab.length) $tab = $('.gsm-vtx-tab-content.gsm-active');
		$list.empty(); cards = []; current = null;
		$tab.find('.gsm-vtx-group-title, .gsm-vtx-setting-card').each(function () {
			if ($(this).hasClass('gsm-vtx-group-title')) { $('<li class="gsm-vtx-nav-group">').text($.trim($(this).text())).appendTo($list); return; }
			const card = this, name = cardTitle(card);
			if (!name) return;
			const $b = $('<button type="button" class="gsm-vtx-nav-item">').text(name);
			$b.on('click', function () { go(card); });
			const $li = $('<li class="gsm-vtx-nav-row">').append($b).appendTo($list);
			let $fold = $();
			if (card.tagName === 'DETAILS') {
				// the arrow opens / closes the accordion without leaving the place on the page (author 3.1.62)
				$fold = $('<button type="button" class="gsm-vtx-nav-fold">').attr({ 'aria-label': name, 'aria-expanded': card.open ? 'true' : 'false' });
				$fold.on('click', function () { card.open = !card.open; if (card.open) go(card); else spy(); });
				$li.addClass('is-fold').append($fold);
			}
			cards.push({ el: card, btn: $b, fold: $fold });
		});
		place();
		spy();
	}
	function go(card) {
		if (card.tagName === 'DETAILS') card.open = true;
		$('html, body').stop().animate({ scrollTop: $(card).offset().top - 90 }, 250);
		$(card).addClass('is-flash');
		setTimeout(function () { $(card).removeClass('is-flash'); }, 2000);
	}
	// the card whose top passed 140 px from the top of the window (or the first one)
	function spy() {
		ticking = false;
		let pick = cards[0] || null;
		cards.forEach(function (c) { if (c.el.getBoundingClientRect().top < 140) pick = c; });
		// at the bottom of the page the last card counts
		if (cards.length && window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 4) pick = cards[cards.length - 1];
		cards.forEach(function (c) {
			c.btn.toggleClass('is-here', c === pick);
			c.fold.toggleClass('is-open', !!c.el.open).attr('aria-expanded', c.el.open ? 'true' : 'false');
		});
		if (pick !== current || !current) { current = pick; crumb(pick ? pick.btn.text() : ''); }
	}
	// UI tab on a wide screen: above the preview; everywhere else: the right column
	function place() {
		const $slot = $tab.find('[data-vtx-nav-slot]');
		const inSlot = $slot.length > 0 && wide.matches;
		$layout.toggleClass('is-nav-in-tab', inSlot);
		$nav.toggleClass('is-compact', inSlot);
		if (inSlot) { if (!$nav.parent().is($slot)) $nav.appendTo($slot); }
		else if (!$nav.parent().is($home)) $nav.appendTo($home);
	}

	$(document).on('gsmvtx:tab', function (e, selector) { build(selector); });
	$(window).on('scroll resize', function () { if (!ticking) { ticking = true; window.requestAnimationFrame(spy); } });
	if (wide.addEventListener) wide.addEventListener('change', place);
	// accordions opened / closed by hand: the marks follow (the "toggle" event does not bubble - capture phase)
	document.addEventListener('toggle', function (e) { if (e.target.tagName === 'DETAILS' && e.target.classList.contains('gsm-vtx-setting-card')) spy(); }, true);
	if ($('.gsm-vtx-tab-content.gsm-active').length) build('.gsm-vtx-tab-content.gsm-active');
})(jQuery);
