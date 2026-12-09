/**
 * GSM Vortex - "Languages" panel in the top right corner (3.1.36, includes/shop-languages.php; was the 3.1.35 settings
 * card). Plugin language buttons, language chips - add (select), remove (x), main language (star, site list only),
 * order by dragging (mouse and touch) or Alt + arrow keys - and its own Save
 * (AJAX gsm_vtx_save_languages; a new plugin language reloads the page in it). Data: window.gsmVtxLangs.
 */
(function () {
	'use strict';
	var D = window.gsmVtxLangs || {};
	var pick = document.querySelector('.gsm-vtx-langs-pick');
	if (!pick) return;
	var toggle = pick.querySelector('.gsm-vtx-langs-toggle'), panel = pick.querySelector('.gsm-vtx-langs-panel');
	var status = panel.querySelector('.gsm-vtx-langs-status'), saveBtn = panel.querySelector('.gsm-vtx-langs-save');
	var dirty = false;

	function chips(box) { return Array.prototype.slice.call(box.querySelectorAll('.gsm-vtx-lchip')); }
	function codes(box) { return chips(box).map(function (c) { return c.getAttribute('data-code'); }); }

	function sync(box, quiet) {
		var withMain = box.hasAttribute('data-main'), list = chips(box);
		if (withMain && list.length && !list.some(function (c) { return c.classList.contains('is-main'); })) list[0].classList.add('is-main');
		list.forEach(function (c) {
			var star = c.querySelector('.gsm-vtx-lchip-star');
			if (star) star.setAttribute('aria-pressed', c.classList.contains('is-main') ? 'true' : 'false');
		});
		var max = parseInt(box.getAttribute('data-max'), 10) || 5, sel = box.querySelector('.gsm-vtx-lchips-add select'), used = codes(box);
		Array.prototype.forEach.call(sel.options, function (o) { if (o.value) { var off = used.indexOf(o.value) !== -1; o.hidden = off; o.disabled = off; } });
		box.querySelector('.gsm-vtx-lchips-add').hidden = list.length >= max;
		// the last chip cannot be removed (at least one language) - 3.1.40: unless the list may be empty (data-min="0")
		var min = parseInt(box.getAttribute('data-min'), 10); if (isNaN(min)) min = 1;
		list.forEach(function (c) { c.querySelector('.gsm-vtx-lchip-x').disabled = list.length <= min; });
		if (box.getAttribute('data-name') === 'customer') {
			var warn = box.closest('.gsm-vtx-field').querySelector('.gsm-vtx-langs-warn');
			if (warn) warn.hidden = used.indexOf('en') !== -1;
		}
		if (!quiet) changed();
	}

	function changed() { dirty = true; status.textContent = D.unsaved || ''; status.className = 'gsm-vtx-langs-status is-dirty'; }
	var variantSelect = panel.querySelector('.gsm-vtx-langs-variant');
	if (variantSelect) variantSelect.addEventListener('change', changed);

	function addChip(box, opt) {
		var withMain = box.hasAttribute('data-main'), li = document.createElement('li');
		li.className = 'gsm-vtx-lchip'; li.draggable = true; li.setAttribute('data-code', opt.value);
		li.innerHTML = '<span class="gsm-vtx-lchip-grip" aria-hidden="true">⋮⋮</span><span class="gsm-vtx-lchip-flag" aria-hidden="true"></span><span class="gsm-vtx-lchip-name"></span>'
			+ (withMain ? '<button type="button" class="gsm-vtx-lchip-star" aria-pressed="false">★</button>' : '') + '<button type="button" class="gsm-vtx-lchip-x">×</button>';
		li.querySelector('.gsm-vtx-lchip-flag').textContent = opt.getAttribute('data-flag');
		li.querySelector('.gsm-vtx-lchip-name').textContent = opt.getAttribute('data-native');
		var star = li.querySelector('.gsm-vtx-lchip-star'), first = box.querySelector('.gsm-vtx-lchip-star');
		if (star && first) star.title = first.title;
		li.querySelector('.gsm-vtx-lchip-x').setAttribute('aria-label', opt.getAttribute('data-native'));
		box.querySelector('.gsm-vtx-lchips-list').appendChild(li);
	}

	panel.querySelectorAll('.gsm-vtx-lchips').forEach(function (box) {
		var list = box.querySelector('.gsm-vtx-lchips-list'), dragged = null;
		box.querySelector('.gsm-vtx-lchips-add select').addEventListener('change', function () {
			var opt = this.options[this.selectedIndex];
			if (opt && opt.value) addChip(box, opt);
			this.selectedIndex = 0;
			sync(box);
		});
		box.addEventListener('click', function (e) {
			var chip = e.target.closest('.gsm-vtx-lchip');
			if (!chip) return;
			if (e.target.closest('.gsm-vtx-lchip-x')) { chip.remove(); sync(box); }
			else if (e.target.closest('.gsm-vtx-lchip-star')) { chips(box).forEach(function (c) { c.classList.toggle('is-main', c === chip); }); list.insertBefore(chip, list.firstChild); sync(box); }
		});
		// keyboard: Alt + left / right moves the focused chip
		box.addEventListener('keydown', function (e) {
			var chip = e.target.closest('.gsm-vtx-lchip');
			if (!chip || !e.altKey || (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight')) return;
			e.preventDefault();
			if (e.key === 'ArrowLeft' && chip.previousElementSibling) list.insertBefore(chip, chip.previousElementSibling);
			if (e.key === 'ArrowRight' && chip.nextElementSibling) list.insertBefore(chip.nextElementSibling, chip);
			e.target.focus(); sync(box);
		});
		// mouse drag
		list.addEventListener('dragstart', function (e) { dragged = e.target.closest('.gsm-vtx-lchip'); if (dragged) { dragged.classList.add('is-drag'); e.dataTransfer.effectAllowed = 'move'; } });
		list.addEventListener('dragover', function (e) {
			if (!dragged) return;
			e.preventDefault();
			var over = e.target.closest('.gsm-vtx-lchip');
			if (!over || over === dragged) return;
			var r = over.getBoundingClientRect();
			list.insertBefore(dragged, e.clientX < r.left + r.width / 2 ? over : over.nextSibling);
		});
		list.addEventListener('dragend', function () { if (dragged) { dragged.classList.remove('is-drag'); dragged = null; sync(box); } });
		// touch drag (phones have no HTML5 drag): hold the grip and move
		list.addEventListener('touchstart', function (e) { if (e.target.closest('.gsm-vtx-lchip-grip')) { dragged = e.target.closest('.gsm-vtx-lchip'); dragged.classList.add('is-drag'); } }, { passive: true });
		list.addEventListener('touchmove', function (e) {
			if (!dragged) return;
			e.preventDefault();
			var t = e.touches[0], over = document.elementFromPoint(t.clientX, t.clientY);
			over = over && over.closest('.gsm-vtx-lchip');
			if (!over || over === dragged || over.parentNode !== list) return;
			var r = over.getBoundingClientRect();
			list.insertBefore(dragged, t.clientX < r.left + r.width / 2 ? over : over.nextSibling);
		}, { passive: false });
		list.addEventListener('touchend', function () { if (dragged) { dragged.classList.remove('is-drag'); dragged = null; sync(box); } });
		sync(box, true);
	});

	// plugin language: chosen here, saved with the rest (the page then reloads in it)
	panel.querySelectorAll('.gsm-vtx-langs-admin button').forEach(function (b) {
		b.addEventListener('click', function () {
			panel.querySelectorAll('.gsm-vtx-langs-admin button').forEach(function (o) { o.setAttribute('aria-pressed', o === b ? 'true' : 'false'); });
			changed();
		});
	});

	saveBtn.addEventListener('click', function () {
		var site = panel.querySelector('.gsm-vtx-lchips[data-name="site"]'), customer = panel.querySelector('.gsm-vtx-lchips[data-name="customer"]');
		var main = site.querySelector('.gsm-vtx-lchip.is-main'), lang = panel.querySelector('.gsm-vtx-langs-admin [aria-pressed="true"]');
		var body = new FormData();
		body.append('action', 'gsm_vtx_save_languages'); body.append('nonce', D.nonce);
		body.append('lang', lang ? lang.getAttribute('data-lang') : '');
		body.append('site[main]', main ? main.getAttribute('data-code') : '');
		codes(site).forEach(function (c) { body.append('site[more][]', c); });
		codes(customer).forEach(function (c) { body.append('customer[]', c); });
		var read = panel.querySelector('.gsm-vtx-lchips[data-name="read"]');
		if (read) codes(read).forEach(function (c) { body.append('read[]', c); });
		var variant = panel.querySelector('.gsm-vtx-langs-variant');
		if (variant) body.append('sr_variant', variant.value); // 3.1.59 ekavian / ijekavian
		saveBtn.disabled = true; status.textContent = D.saving || ''; status.className = 'gsm-vtx-langs-status';
		fetch(D.ajax, { method: 'POST', body: body, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (res) {
			if (!res || !res.success) throw new Error('failed');
			if (res.data && res.data.reload) { dirty = false; window.location.reload(); return; }
			dirty = false; saveBtn.disabled = false;
			status.textContent = D.saved || ''; status.className = 'gsm-vtx-langs-status is-ok';
			if (window.gsmVtxTransmit) window.gsmVtxTransmit(D.saved || '', 'ok');
		}).catch(function () {
			saveBtn.disabled = false; status.textContent = D.failed || ''; status.className = 'gsm-vtx-langs-status is-bad';
		});
	});

	// open / close: click on the button, outside, Esc; the themed wrap grows while the panel needs the room
	function fit(open) {
		var wrap = pick.closest('.gsm-vtx-space');
		if (!wrap) return;
		if (!open) { wrap.style.minHeight = ''; return; }
		var need = panel.getBoundingClientRect().bottom + 24 - wrap.getBoundingClientRect().top;
		if (need > wrap.offsetHeight) wrap.style.minHeight = Math.ceil(need) + 'px';
	}
	function show(open) {
		panel.hidden = !open; toggle.setAttribute('aria-expanded', open ? 'true' : 'false'); fit(open);
		if (open) { var other = document.getElementById('gsm-vtx-theme-panel'); if (other && !other.hidden) document.querySelector('.gsm-vtx-theme-toggle').click(); }
	}
	// 3.1.62: Settings > Languages shows the panel open in the page (no header button) - no popup behaviour there
	if (toggle) {
		toggle.addEventListener('click', function (e) { e.stopPropagation(); show(panel.hidden); });
		panel.addEventListener('click', function (e) { e.stopPropagation(); });
		document.addEventListener('click', function () { if (!panel.hidden) show(false); });
		document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !panel.hidden) { show(false); toggle.focus(); } });
	}
	window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
})();
