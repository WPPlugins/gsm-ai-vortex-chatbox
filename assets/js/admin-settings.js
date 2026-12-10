/* GSM Vortex - settings page (2.73): settings search, "N changed" badges of the Advanced cards, live chat preview */
jQuery(function ($) {
	var L = window.gsmVtxSettingsI18n || {};
	var $wrap = $('.gsm-vtx-admin-container');

	/* ---------- Advanced cards: how many fields differ from the default ---------- */
	function badge($card) {
		var n = 0;
		$card.find('[data-default]').each(function () { if ($.trim($(this).val()) !== $.trim($(this).attr('data-default'))) n++; });
		$card.find('.gsm-vtx-sc-badge').prop('hidden', !n).text(n ? (L.changed || '%d changed').replace('%d', n) : '');
	}
	$('.gsm-vtx-setting-card.is-advanced').each(function () { badge($(this)); });
	$(document).on('input change', '.gsm-vtx-setting-card.is-advanced :input', function () { badge($(this).closest('.gsm-vtx-setting-card')); });

	/* ---------- search: every card of every tab, by title, description, labels, help, values; Serbian words without diacritics too ---------- */
	var norm = function (t) { return String(t || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/đ/g, 'dj'); };
	var $search = $('#gsm-vtx-settings-search'), $info = $('.gsm-vtx-search-info');
	function haystack($card) {
		var parts = [$card.attr('data-search')];
		$card.find('h3, .gsm-vtx-sc-desc, label, .description, option, .gsm-vtx-provider-card-title, .gsm-vtx-provider-card-text').each(function () { parts.push($(this).text()); });
		// typed values too (not passwords / keys)
		$card.find('input[type=text]:not(.gsm-vtx-field-site-key), input[type=number], textarea:not(.gsm-vtx-field-json)').each(function () { parts.push(this.value, this.placeholder); });
		return norm(parts.join(' '));
	}
	function runSearch() {
		var q = norm($.trim($search.val()));
		if (q.length < 2) {
			// cards opened by the search are closed again
			if ($wrap.hasClass('is-searching')) $('details.gsm-vtx-setting-card').each(function () { this.open = $(this).data('wasOpen') === true; });
			$wrap.removeClass('is-searching');
			$('.gsm-vtx-setting-card, .gsm-vtx-tab-content').removeClass('is-hit is-miss');
			$info.text('');
			return;
		}
		var words = q.split(/\s+/), hits = 0;
		if (!$wrap.hasClass('is-searching')) $('details.gsm-vtx-setting-card').each(function () { $(this).data('wasOpen', this.open); });
		$wrap.addClass('is-searching');
		$('.gsm-vtx-setting-card').each(function () {
			var h = haystack($(this)), ok = words.every(function (w) { return h.indexOf(w) > -1; });
			$(this).toggleClass('is-hit', ok).toggleClass('is-miss', !ok);
			if (ok) { hits++; if (this.tagName === 'DETAILS') this.open = true; }
		});
		$('.gsm-vtx-tab-content').each(function () { $(this).toggleClass('is-miss', !$(this).find('.gsm-vtx-setting-card.is-hit').length); });
		$info.text(hits ? (hits === 1 ? (L.foundOne || '1 group found') : (L.found || '%d found').replace('%d', hits)) : (L.none || 'No settings match.'));
	}
	$search.on('input', runSearch).on('keydown', function (e) { if (e.key === 'Escape') { $search.val(''); runSearch(); } });
	$('.nav-tab').on('click', function () { if ($search.val()) { $search.val(''); runSearch(); } });

	/* ---------- Features: sub-options are usable only while their main switch is on (values are still saved) ---------- */
	// ...or while a radio choice is not "off" (site search: off / suggest / replace)
	$('.gsm-vtx-subfields[data-requires-radio]').each(function () {
		var $sub = $(this), $radios = $('[name="' + $sub.attr('data-requires-radio') + '"]');
		var sync = function () { var off = $radios.filter(':checked').val() === 'off'; $sub.toggleClass('is-off', off).attr('aria-disabled', off); };
		$radios.on('change', sync); sync();
	});
	// ...or while a select has one value ("While the AI answers" = Words, 2.88); fields readonly, not disabled - still saved
	$('.gsm-vtx-subfields[data-requires-select]').each(function () {
		var $sub = $(this), $select = $('#' + $sub.attr('data-requires-select')), want = $sub.attr('data-requires-value');
		var sync = function () { var off = $select.val() !== want; $sub.toggleClass('is-off', off).attr('aria-disabled', off).find('input, textarea').prop('readOnly', off); };
		$select.on('change', sync); sync();
	});
	$('.gsm-vtx-subfields[data-requires]').each(function () {
		var $sub = $(this), $main = $('#' + $sub.attr('data-requires'));
		var sync = function () { $sub.toggleClass('is-off', !$main.prop('checked')).attr('aria-disabled', !$main.prop('checked')); };
		$main.on('change', sync); sync();
	});

	/* ---------- live preview: the real chat (markup, CSS, script in preview mode) in a sandboxed iframe ---------- */
	var $frame = $('.gsm-vtx-preview-frame'), P = window.gsmVtxPreviewData;
	if (!$frame.length || !P) return;
	var device = 'desktop', timer = null;
	// [frame width, height, visible width]: the chat CSS treats windows up to 600 px as phones, so the desktop "screen" is
	// wider and only its right part (where the chat sits) is shown - text keeps its real size
	var SIZES = { desktop: [640, 640, 420], expanded: [800, 720, 580], phone: [390, 720, 390] };
	var field = function (name) { var $f = $('#gsm-tab-ui [name="' + name + '"]').last(); return $f.length ? String($f.val()) : null; };
	var pick = function (name, fallback) { var v = field(name); return v === null ? fallback : v; };
	// "Chat texts": empty field = default in the site language (what the customer sees)
	var text = function (name) { var v = $.trim(field(name) || ''); return v || P.siteDefaults[name] || ''; };

	function build() {
		var cfg = $.extend(true, {}, P.config);
		cfg.welcome = pick('gsmVtxWelcomeMsg', cfg.welcome);
		cfg.suggestions = $.grep(String(pick('gsmVtxSuggestions', (cfg.suggestions || []).join('\n'))).split('\n').map($.trim), Boolean).slice(0, 4);
		cfg.atcLabel = pick('gsmVtxAtcBtnLabel', cfg.atcLabel);
		cfg.atcSuccess = pick('gsmVtxAtcSuccessMsg', cfg.atcSuccess);
		cfg.desktopSize = pick('gsmVtxDesktopSize', cfg.desktopSize);
		cfg.cartLabel = text('gsmVtxCartLinkText');
		cfg.viewProduct = text('gsmVtxViewProductText');
		cfg.outOfStock = text('gsmVtxOutOfStockText');
		cfg.chooseOption = text('gsmVtxChooseOptionText');
		cfg.atcError = text('gsmVtxAtcErrorText');
		// 3.1.66: information line ("-" = hidden) and credit line under the chat
		cfg.infoNote = text('gsmVtxInfoNoteText') === '-' ? '' : text('gsmVtxInfoNoteText');
		cfg.credit = pick('gsmVtxCredit', cfg.credit);

		var box = document.createElement('div');
		box.innerHTML = P.shell;
		var q = function (s) { return box.querySelector(s); };
		var color = pick('gsmVtxPrimaryColor', '');
		if (/^#[0-9a-f]{3,8}$/i.test(color)) q('#gsm-vtx-wrapper').style.setProperty('--vtx-primary', color);
		// 3.1.47: position from the "Chat position" cockpit (corner, offsets 0-200 px)
		var corner = pick('gsmVtxChatCorner', 'br'), wrap = q('#gsm-vtx-wrapper');
		if (corner === 'br') wrap.removeAttribute('data-vx-corner'); else wrap.setAttribute('data-vx-corner', corner);
		[['--vtx-ox', 'gsmVtxChatOffsetX'], ['--vtx-oy', 'gsmVtxChatOffsetY']].forEach(function (o) {
			var v = Math.min(200, Math.max(0, parseInt(pick(o[1], '0'), 10) || 0));
			if (v) wrap.style.setProperty(o[0], v + 'px'); else wrap.style.removeProperty(o[0]);
		});
		corner = corner.charAt(1) === 'l' ? 'left' : 'right';
		var title = pick('gsmVtxChatTitle', q('.gsm-vtx-head-title').textContent);
		q('.gsm-vtx-head-title').textContent = title;
		q('#gsm-vtx-chat-container').setAttribute('aria-label', title);
		q('.gsm-vtx-head-status').textContent = text('gsmVtxOnlineText');
		[['#gsm-vtx-expand', 'gsmVtxExpandChat'], ['#gsm-vtx-reset', 'gsmVtxClrChatText'], ['#gsm-vtx-minimize', 'gsmVtxMinimizeChat'], ['#gsm-vtx-send', 'gsmVtxSendBtnText']].forEach(function (b) {
			var el = q(b[0]), v = pick(b[1], el.getAttribute('data-tip'));
			el.setAttribute('data-tip', v);
			if (b[0] !== '#gsm-vtx-send') el.setAttribute('aria-label', v);
		});
		q('#gsm-vtx-send .gsm-vtx-sr').textContent = pick('gsmVtxSendBtnText', '');
		var placeholder = pick('gsmVtxInputPlaceholder', q('#gsm-vtx-input').getAttribute('placeholder'));
		q('#gsm-vtx-input').setAttribute('placeholder', placeholder);
		var badge = document.getElementById('gsmVtxShowAiBadge'), ai = q('.gsm-vtx-toggle-ai');
		if (badge && ai && !badge.checked) ai.parentNode.removeChild(ai); // 2.81

		var json = JSON.stringify(cfg).replace(/</g, '\\u003c');
		// 2.93: the chat files come from the GSM Vortex edge (signed manifest) - none yet -> a note instead of a broken chat
		if (!P.js || !P.css) { $frame.attr('srcdoc', $('<p style="font:14px/1.5 sans-serif;padding:24px;color:#475569">').text(L.previewOff || 'Preview is not available - the chat files come from the GSM Vortex service, which could not be reached yet.')[0].outerHTML); return; }
		$frame.attr('srcdoc', '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
			+ '<link rel="stylesheet" href="' + P.css + '" integrity="' + P.cssSri + '" crossorigin="anonymous"><style>html,body{margin:0;height:100%;background:#eef1f6}</style></head><body>'
			+ box.innerHTML + '<script>window.gsmVtxChat=' + json + ';<\/script>'
			+ '<script src="' + P.jquery + '"><\/script><script src="' + P.js + '" integrity="' + P.jsSri + '" crossorigin="anonymous"><\/script></body></html>');
		size(cfg.desktopSize, corner);
	}

	// natural size of the "screen" in the frame, scaled down to the column
	function size(desktopSize, side) {
		var s = SIZES[device === 'phone' ? 'phone' : (desktopSize === 'expanded' ? 'expanded' : 'desktop')];
		var $stage = $frame.parent(), scale = Math.min(1, ($stage.width() || s[2]) / s[2]);
		side = side || (String(pick('gsmVtxChatCorner', 'br')).charAt(1) === 'l' ? 'left' : 'right');
		// the part of the "screen" where the chat sits: right part, or the left part for the left corners (3.1.47)
		$frame.css({ width: s[0], height: s[1], transform: 'scale(' + scale + ') translateX(' + (side === 'left' ? 0 : s[2] - s[0]) + 'px)' });
		$stage.css('height', Math.round(s[1] * scale));
	}

	var schedule = function () { clearTimeout(timer); timer = setTimeout(build, 350); };
	$(document).on('input change gsmvtx-preview', '#gsm-tab-ui :input', schedule);
	$('.gsm-vtx-preview-devices button').on('click', function () {
		device = $(this).attr('data-device');
		$(this).addClass('is-on').siblings().removeClass('is-on');
		build();
	});
	$(window).on('resize', function () { size(pick('gsmVtxDesktopSize', P.config.desktopSize)); });
	// the UI tab may be hidden at load (no width) - size again when it is opened
	$('.nav-tab[href="#gsm-tab-ui"]').on('click', function () { setTimeout(function () { size(pick('gsmVtxDesktopSize', P.config.desktopSize)); }, 0); });
	build();
});

// live preview of the email the seller gets for an inquiry (2.78, author: translated, look = the theme picker)
jQuery(function ($) {
	// only the inquiry box - the waiting list preview (2.82) has the same base class and must keep its own email
	var $box = $('.gsm-vtx-mail-preview').not('.gsm-vtx-waitlist-preview');
	if (!$box.length || !window.ajaxurl) return;
	var $frame = $box.find('iframe'), timer, seq = 0;
	function load() {
		var mine = ++seq;
		$box.addClass('is-loading');
		$.post(window.ajaxurl, { action: 'gsm_vtx_inquiry_mail_preview', nonce: $box.data('nonce'), lang: $('#gsmVtxInquiryMailLang').val(), look: $('#gsmVtxInquiryMailTheme').val() || '', theme: $('.gsm-vtx-space').attr('data-vx-theme'), mode: $('.gsm-vtx-space').attr('data-vx-scheme') }).done(function (r) {
			if (mine !== seq || !r || !r.success) return;
			$box.find('.gsm-vtx-mail-preview-subject strong').text(r.data.subject);
			$frame.attr('srcdoc', r.data.html);
		}).always(function () { if (mine === seq) $box.removeClass('is-loading'); });
	}
	// the email is as tall as its content (no inner scroll); a hidden tab measures 0 -> measured again when it is opened
	function fit() {
		try { var h = $frame[0].contentDocument.documentElement.scrollHeight; if (h > 100) $frame.height(h); } catch (e) {}
	}
	$frame.on('load', fit);
	$('.nav-tab[href="#gsm-tab-features"]').on('click', function () { setTimeout(fit, 50); });
	var later = function () { clearTimeout(timer); timer = setTimeout(load, 150); };
	$(document).on('change', '#gsmVtxInquiryMailLang, #gsmVtxInquiryMailTheme', later);
	$(document).on('gsmvtx:theme', later); // the theme picker = the look of the email
	load();
});

// live preview of the waiting list emails (2.82): to the customer / to the seller, each with its own look
jQuery(function ($) {
	var $box = $('.gsm-vtx-waitlist-preview');
	if (!$box.length || !window.ajaxurl) return;
	var $frame = $box.find('iframe'), which = 'customer', timer, seq = 0;
	function load() {
		var mine = ++seq;
		$box.addClass('is-loading');
		$.post(window.ajaxurl, { action: 'gsm_vtx_waitlist_mail_preview', nonce: $box.data('nonce'), which: which, look: $('#gsmVtxWaitlistMailTheme').val() || '' }).done(function (r) {
			if (mine !== seq || !r || !r.success) return;
			$box.find('.gsm-vtx-mail-preview-subject strong').text(r.data.subject);
			$frame.attr('srcdoc', r.data.html);
		}).always(function () { if (mine === seq) $box.removeClass('is-loading'); });
	}
	function fit() { try { var h = $frame[0].contentDocument.documentElement.scrollHeight; if (h > 100) $frame.height(h); } catch (e) {} }
	$frame.on('load', fit);
	$('.nav-tab[href="#gsm-tab-features"]').on('click', function () { setTimeout(fit, 50); });
	$box.on('click', '[data-which]', function () { which = $(this).attr('data-which'); $(this).addClass('is-on').siblings().removeClass('is-on'); load(); });
	$(document).on('change', '#gsmVtxWaitlistMailTheme', function () { clearTimeout(timer); timer = setTimeout(load, 150); });
	$(document).on('gsmvtx:theme', function () { if (!$('#gsmVtxWaitlistMailTheme').val()) load(); }); // "same as the admin theme"
	load();
});
