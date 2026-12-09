/* GSM Vortex - moved from admin-theme.php (wp.org: no inline scripts). Data: window.gsmVtxThemePicker */
(function (D) {
jQuery(function($) {
	var ajax = D.ajax, nonce = D.nonce;
	var savedText = D.saved;
	var $themed = $('.gsm-vtx-space, #gsm-vtx-wizard, .gsm-vtx-modal'), schemeQuery = window.matchMedia('(prefers-color-scheme: light)');

	function applyTheme(theme, mode) {
		var scheme = mode === 'auto' ? (schemeQuery.matches ? 'light' : 'dark') : mode;
		$themed.attr({ 'data-vx-theme': theme, 'data-vx-mode': mode, 'data-vx-scheme': scheme });
		$('.gsm-vtx-theme-opt').each(function() { $(this).attr('aria-pressed', $(this).data('theme') === theme ? 'true' : 'false'); });
		$('.gsm-vtx-mode-seg:not(.gsm-vtx-menu-seg) button').each(function() { $(this).attr('aria-pressed', $(this).data('mode') === mode ? 'true' : 'false'); });
		$(document).trigger('gsmvtx:theme');
	}
	function currentTheme() { return { theme: $('.gsm-vtx-space').attr('data-vx-theme'), mode: $('.gsm-vtx-space').attr('data-vx-mode') }; }

	var saveTimer;
	function saveTheme(theme, mode) {
		applyTheme(theme, mode);
		// quick clicks (theme, then mode) - only the last choice is sent, so requests can't arrive in the wrong order
		clearTimeout(saveTimer);
		saveTimer = setTimeout(function() {
			$.post(ajax, { action: 'gsm_vtx_admin_theme', nonce: nonce, theme: theme, mode: mode }).then(function(res) {
				$('.gsm-vtx-theme-saved').text(res && res.success ? savedText : '');
			});
		}, 300);
	}
	applyTheme(currentTheme().theme, currentTheme().mode);
	if (schemeQuery.addEventListener) schemeQuery.addEventListener('change', function() { var c = currentTheme(); if (c.mode === 'auto') applyTheme(c.theme, c.mode); });

	var $toggle = $('.gsm-vtx-theme-toggle'), $panel = $('#gsm-vtx-theme-panel');
	// the themed wrap clips what sticks out (stars, sticky save bar) - on a short page (2 reports) the open panel was cut
	// off: while it is open the wrap grows just enough to show all of it, then goes back
	// min-height animates (CSS transition) from the real current height, both ways; cleared when the wrap is back
	function fitWrap(open) {
		var $wrap = $panel.closest('.gsm-vtx-space'), wrap = $wrap[0];
		if (!wrap) return;
		var padding = $wrap.innerHeight() - $wrap.height(); // min-height is for the content box
		$wrap.off('transitionend.vxfit');
		if (open) {
			var need = Math.ceil($panel.offset().top + $panel.outerHeight() + 24 - $wrap.offset().top - padding);
			if (need <= $wrap.height()) return;
			wrap.style.minHeight = $wrap.height() + 'px';
			void wrap.offsetHeight; // start from the current height, not from 0
			wrap.style.minHeight = need + 'px';
			return;
		}
		if (!wrap.style.minHeight) return;
		var from = $wrap.height();
		wrap.style.transition = 'none'; wrap.style.minHeight = '';
		var natural = $wrap.height();
		wrap.style.minHeight = from + 'px'; void wrap.offsetHeight; wrap.style.transition = '';
		if (natural >= from) { wrap.style.minHeight = ''; return; }
		wrap.style.minHeight = natural + 'px';
		var clear = function () { $wrap.off('transitionend.vxfit'); if (!$panel.prop('hidden')) return; wrap.style.minHeight = ''; };
		$wrap.on('transitionend.vxfit', function (e) { if (e.target === wrap && e.originalEvent.propertyName === 'min-height') clear(); });
		setTimeout(clear, 600); // no transition (reduced motion) -> no transitionend
	}
	function togglePanel(open) { $panel.prop('hidden', !open); $toggle.attr('aria-expanded', open ? 'true' : 'false'); fitWrap(open); }
	$toggle.on('click', function(e) { e.stopPropagation(); togglePanel($panel.prop('hidden')); });
	$panel.on('click', function(e) { e.stopPropagation(); });
	$(document).on('click', function() { togglePanel(false); });
	$(document).on('keydown', function(e) { if (e.key === 'Escape' && !$panel.prop('hidden')) { togglePanel(false); $toggle.trigger('focus'); } });
	$('.gsm-vtx-theme-opt').on('click', function() { saveTheme($(this).data('theme'), currentTheme().mode); });
	$('.gsm-vtx-mode-seg:not(.gsm-vtx-menu-seg) button').on('click', function() { saveTheme(currentTheme().theme, $(this).data('mode')); });
	// menu place (administrators, all users): saved, then the page reloads so the menu is in its new place
	$('.gsm-vtx-menu-seg button').on('click', function() {
		var $b = $(this);
		$b.siblings().attr('aria-pressed', 'false'); $b.attr('aria-pressed', 'true');
		$.post(ajax, { action: 'gsm_vtx_menu_place', nonce: nonce, place: $b.data('menu') }).always(function () { window.location.reload(); });
	});
});
})(window.gsmVtxThemePicker || {});
