/* GSM Vortex - moved from admin-settings-page.php (wp.org: no inline scripts). Data: window.gsmVtxSettingsPage */
(function (D) {
jQuery(function($) {
	var cfg = D.cfg;
	var t = cfg.i18n;

	function showResult($el, ok, message, detail) {
		$el.removeClass('is-ok is-error').addClass(ok ? 'is-ok' : 'is-error').text((ok ? '✅ ' : '❌ ') + message + (detail ? ' (' + detail + ')' : ''));
	}

	/* platform fields: model description, custom model ID, test connection */
	function modelOf($panel) {
		var value = $panel.find('.gsm-vtx-field-model').val();
		return value === '__custom' ? $.trim($panel.find('.gsm-vtx-field-custom').val()) : value;
	}
	function updateModel($panel) {
		var $option = $panel.find('.gsm-vtx-field-model option:selected');
		$panel.find('.gsm-vtx-model-desc').text($option.data('desc') || '');
		$panel.find('.gsm-vtx-field-custom').toggle($option.val() === '__custom');
	}
	$('.gsm-vtx-provider-panel').each(function() { updateModel($(this)); });
	$(document).on('change', '.gsm-vtx-field-model', function() { updateModel($(this).closest('.gsm-vtx-provider-panel')); });

	function testConnection($panel) {
		var $result = $panel.find('.gsm-vtx-test-result').removeClass('is-ok is-error').text(t.testing);
		return $.post(cfg.ajax, {
			action: 'gsm_vtx_test_connection', nonce: cfg.nonce, provider: $panel.data('provider'), model: modelOf($panel),
			key: $panel.find('.gsm-vtx-field-key').val() || '', json: $panel.find('.gsm-vtx-field-json').val() || '',
			location: $panel.find('.gsm-vtx-field-location').val() || ''
		}).then(function(res) {
			var ok = !!(res && res.success);
			showResult($result, ok, (res && res.data && res.data.message) || t.failed, !ok && res && res.data ? res.data.detail : '');
			return ok;
		}, function() {
			showResult($result, false, t.failed);
			return false;
		});
	}
	$(document).on('click', '.gsm-vtx-test-connection', function() { testConnection($(this).closest('.gsm-vtx-provider-panel')); });

	/* 3.1: mark which models this account really has (edge list call with the saved key, cached 12 h on the server);
	   3.1.39: Vertex sends no list (models: null - Google lists only a few), the region check decides */
	// 3.1: ✓ = the account has the model; 3.1.1 Vertex: the list follows the chosen region (the owner picks the region
	// for speed) - models not offered there are hidden; a "scan" line shows the check and its result
	function checkModels($panel) {
		var $loc = $panel.find('.gsm-vtx-field-location'), loc = $loc.length ? $loc.val() : '';
		if ($panel.data('models-checked') === (loc || '-')) return;
		$panel.data('models-checked', loc || '-');
		var $sel = $panel.find('.gsm-vtx-field-model'), regionName = loc ? $loc.find('option:selected').text() : '';
		var $scan = $panel.find('.gsm-vtx-model-scan');
		if (!$scan.length) $scan = $('<div class="gsm-vtx-model-scan" aria-live="polite"><span class="gsm-vtx-scan-icon"></span><span class="gsm-vtx-scan-text"></span></div>').insertAfter($sel);
		$scan.attr('class', 'gsm-vtx-model-scan is-scanning').find('.gsm-vtx-scan-text').text(loc ? t.scanRegion.replace('%s', regionName) : t.scanAccount);
		$sel.addClass('is-checking');
		$.post(cfg.ajax, { action: 'gsm_vtx_ai_models', nonce: cfg.nonce, provider: $panel.data('provider'), location: loc }).then(function(res) {
			$sel.removeClass('is-checking');
			if (!res || !res.success) { $scan.attr('class', 'gsm-vtx-model-scan is-error').find('.gsm-vtx-scan-text').text(t.scanFailed); return; }
			var have = res.data.models, region = res.data.inRegion, current = $sel.val(), firstOk = '', ok = 0, hidden = 0;
			$sel.find('option').each(function() {
				var $o = $(this), id = $o.val();
				if (id === '__custom') return;
				if (!$o.data('label')) $o.data('label', $o.text());
				var onAccount = !have || have.indexOf(id) > -1, inRegion = !region || region.indexOf(id) > -1;
				$o.text($o.data('label') + (!onAccount ? ' – ' + t.notOnAccount : (!inRegion ? ' – ' + t.notInRegion : ' ✓')));
				// not on the account / not offered in this region: hidden, unless it is the saved one (the owner must see it)
				var hide = id !== current && (!onAccount || (!!region && !inRegion));
				$o.prop('hidden', hide).prop('disabled', hide);
				if (hide) hidden++;
				if (onAccount && inRegion) { ok++; if (!firstOk) firstOk = id; }
			});
			var text = region ? t.scanRegionDone.replace('%1$d', ok).replace('%2$s', regionName) : t.scanAccountDone.replace('%d', ok);
			if (hidden) text += ' · ' + (region ? t.scanHidden : t.scanHiddenAccount).replace('%d', hidden);
			$scan.attr('class', 'gsm-vtx-model-scan is-done').find('.gsm-vtx-scan-text').text(text);
			// the saved model is not offered in this region -> warning with a one-click fix
			var $warn = $panel.find('.gsm-vtx-region-warn');
			if (region && current && current !== '__custom' && (!have || have.indexOf(current) > -1) && region.indexOf(current) < 0) {
				if (!$warn.length) $warn = $('<div class="gsm-vtx-region-warn"><p></p></div>').insertAfter($scan);
				$warn.find('p').text(t.modelNotInRegion.replace('%1$s', current).replace('%2$s', regionName));
				$warn.find('button').remove();
				if (firstOk) $('<button type="button" class="button button-small"></button>').text(t.useModel.replace('%s', firstOk)).on('click', function() {
					$sel.val(firstOk).trigger('change');
				}).appendTo($warn);
				$scan.addClass('is-warn');
			} else {
				$warn.remove();
			}
		}, function() {
			$sel.removeClass('is-checking');
			$scan.attr('class', 'gsm-vtx-model-scan is-error').find('.gsm-vtx-scan-text').text(t.scanFailed);
		});
	}
	$(document).on('change', '#gsm-tab-api .gsm-vtx-field-location', function() {
		checkModels($(this).closest('.gsm-vtx-provider-panel'));
	});
	$(document).on('change', '#gsm-tab-api .gsm-vtx-field-model', function() {
		var $p = $(this).closest('.gsm-vtx-provider-panel');
		if (!$p.find('.gsm-vtx-model-scan').length) return;
		$p.removeData('models-checked');
		checkModels($p);
	});

	/* Connection Settings tab: show the selected platform */
	function showTabPanel() {
		var provider = $('input[name="gsmVtxProvider"]:checked').val();
		var $shown = $('#gsm-tab-api .gsm-vtx-provider-panel').hide().filter('[data-provider="' + provider + '"]').show();
		var saved = $shown.find('.gsm-vtx-saved-key').length > 0 || ($shown.find('.gsm-vtx-field-key').attr('placeholder') || '').indexOf('…') > -1;
		if ($shown.length && saved) checkModels($shown);
	}
	$(document).on('change', 'input[name="gsmVtxProvider"]', showTabPanel);
	showTabPanel();

	// color picker drag does not fire "change" on the input - the live preview listens to gsmvtx-preview
	if ($.fn.wpColorPicker) $('.gsm-vtx-color-picker').wpColorPicker({
		change: function (e, ui) { $(e.target).val(ui.color.toString()).trigger('gsmvtx-preview'); formats(ui.color.toString()); },
		clear: function () { $('.gsm-vtx-color-picker').trigger('gsmvtx-preview'); formats(''); }
	});

	/* 3.1.62: the color field also takes RGB ("26, 115, 232" / rgb(...)) and CMYK ("cmyk 89, 50, 0, 9", percent) - turned
	   into HEX on Enter / leaving the field; under it the color in all three */
	function toHex(text) {
		var v = $.trim(String(text || '')).toLowerCase(), m;
		if ((m = v.match(/^#?([0-9a-f]{3}|[0-9a-f]{6})$/))) {
			var h = m[1].length === 3 ? m[1].replace(/(.)/g, '$1$1') : m[1];
			return '#' + h;
		}
		var nums = (v.match(/[\d.]+/g) || []).map(Number), hex2 = function (n) { return ('0' + Math.round(Math.min(255, Math.max(0, n))).toString(16)).slice(-2); };
		if (/^cmyk/.test(v) || (nums.length === 4 && !/^rgba/.test(v))) {
			if (nums.length !== 4 || nums.some(function (n) { return n > 100; })) return '';
			var f = nums.every(function (n) { return n <= 1; }) && nums.some(function (n) { return n > 0 && n < 1; }) ? 1 : 100; // 0.89 or 89 %
			var c = nums[0] / f, mg = nums[1] / f, y = nums[2] / f, k = nums[3] / f;
			return '#' + hex2(255 * (1 - c) * (1 - k)) + hex2(255 * (1 - mg) * (1 - k)) + hex2(255 * (1 - y) * (1 - k));
		}
		if ((nums.length === 3 || (nums.length === 4 && /^rgba/.test(v))) && nums.slice(0, 3).every(function (n) { return n <= 255; })) return '#' + hex2(nums[0]) + hex2(nums[1]) + hex2(nums[2]);
		return '';
	}
	function formats(hex) {
		var $out = $('[data-vtx-color-formats]'), h = toHex(hex);
		if (!h) { $out.text(''); return; }
		var r = parseInt(h.substr(1, 2), 16), g = parseInt(h.substr(3, 2), 16), b = parseInt(h.substr(5, 2), 16);
		var k = 1 - Math.max(r, g, b) / 255, cmyk = k >= 1 ? [0, 0, 0, 100] : [r, g, b].map(function (x) { return Math.round((1 - x / 255 - k) / (1 - k) * 100); }).concat(Math.round(k * 100));
		$out.text('HEX ' + h + '  ·  RGB ' + [r, g, b].join(', ') + '  ·  CMYK ' + cmyk.join(', '));
	}
	$('.gsm-vtx-color-picker').on('keydown', function (e) {
		if (e.key !== 'Enter') return;
		e.preventDefault(); // Enter must not save the whole form
		$(this).trigger('blur');
	}).on('blur', function () {
		var hex = toHex(this.value);
		if (hex && hex !== this.value.toLowerCase() && $.fn.wpColorPicker) $(this).wpColorPicker('color', hex);
		formats(hex || this.value);
	});
	formats($('.gsm-vtx-color-picker').val());

	/* status strip: open the matching tab */
	$('.gsm-vtx-status-item').on('click', function(e) {
		e.preventDefault();
		$('.nav-tab[href="' + $(this).attr('href') + '"]').trigger('click');
		$('html, body').animate({ scrollTop: $('.gsm-nav-tab-wrapper').offset().top - 50 }, 250);
	});

	/* copy domain */
	$(document).on('click', '.gsm-vtx-copy', function() {
		var $btn = $(this), text = $btn.data('copy');
		if (navigator.clipboard) navigator.clipboard.writeText(text).then(function() { $btn.text(t.copied); });
	});

	/* reCAPTCHA: token from the site key in this browser, verified on the server with the secret key */
	var recaptchaKey = '';
	$(document).on('click', '.gsm-vtx-test-recaptcha', function() {
		var $box = $(this).closest('.gsm-vtx-recaptcha-box'), $result = $box.find('.gsm-vtx-test-result');
		var siteKey = $.trim($box.find('.gsm-vtx-field-site-key').val()), secret = $.trim($box.find('.gsm-vtx-field-secret-key').val());
		if (!siteKey) return showResult($result, false, t.noSiteKey);
		if (recaptchaKey && recaptchaKey !== siteKey) return showResult($result, false, t.reloadKey);
		$result.removeClass('is-ok is-error').text(t.testing);

		var done = false;
		var timer = setTimeout(function() { if (!done) { done = true; showResult($result, false, t.siteKeyFailed); } }, 12000);
		function run() {
			grecaptcha.ready(function() {
				grecaptcha.execute(siteKey, { action: 'gsm_vtx_test' }).then(function(token) {
					$.post(cfg.ajax, { action: 'gsm_vtx_test_recaptcha', nonce: cfg.nonce, token: token, secret: secret }).then(function(res) {
						if (done) return;
						done = true; clearTimeout(timer);
						showResult($result, !!(res && res.success), (res && res.data && res.data.message) || t.failed, res && !res.success && res.data ? res.data.detail : '');
					});
				});
			});
		}
		if (recaptchaKey) return run();
		recaptchaKey = siteKey;
		var script = document.createElement('script');
		script.src = 'https://www.google.com/recaptcha/api.js?render=' + encodeURIComponent(siteKey);
		script.onload = run;
		script.onerror = function() { done = true; clearTimeout(timer); showResult($result, false, t.siteKeyFailed); };
		document.head.appendChild(script);
	});

	/* setup wizard */
	var $wiz = $('#gsm-vtx-wizard');
	if (!$wiz.length) return;
	var step = 1, tested = false;

	function provider() { return $wiz.find('input[name="gsm_vtx_wiz_provider"]:checked').val(); }
	function panel() { return $wiz.find('.gsm-vtx-provider-panel[data-provider="' + provider() + '"]'); }

	/* step 2 (3.0): guided connection (assets/js/setup-connect.js); the old fields are the manual way */
	var manualMode = false;
	function showManual() {
		manualMode = true;
		$wiz.find('.gsm-vtx-cx').prop('hidden', true);
		$wiz.find('.gsm-vtx-cx-manual').prop('hidden', false);
		$wiz.find('.gsm-vtx-wizard-next').show().text(tested ? t.next : t.testNext);
	}
	function enterConnect(prefilledKey) {
		manualMode = false;
		$wiz.find('.gsm-vtx-cx-manual').prop('hidden', true);
		if (!window.gsmVtxConnect) return showManual();
		$wiz.find('.gsm-vtx-wizard-next').toggle(tested);
		window.gsmVtxConnect.enter(provider(), {
			ajax: cfg.ajax, nonce: cfg.nonce, panel: panel, model: modelOf,
			connected: function() { tested = true; }, // the done view has its own "Next" button
			manual: showManual,
			next: function() { go(3); },
			back: function() { go(1); },
			switchTo: function(p, key) {
				$wiz.find('input[name="gsm_vtx_wiz_provider"][value="' + p + '"]').prop('checked', true);
				tested = false;
				go(2, key);
			}
		}, prefilledKey);
	}

	function go(n, prefilledKey) {
		if (step === 2 && n !== 2 && window.gsmVtxConnect) window.gsmVtxConnect.leave();
		step = n;
		$wiz.find('[data-step]').prop('hidden', true).filter('[data-step="' + n + '"]').prop('hidden', false);
		$wiz.find('.gsm-vtx-wizard-progress li:not(.is-account)').each(function(i) {
			$(this).toggleClass('is-done', i + 1 < n).toggleClass('is-current', i + 1 === n);
		});
		if (n === 2) {
			$wiz.find('.gsm-vtx-provider-panel').hide();
			panel().show();
			$wiz.find('.gsm-vtx-wizard-anyway').prop('hidden', true);
		}
		if (n === 5) summary();
		$wiz.find('.gsm-vtx-wizard-back').toggle(n > 1);
		$wiz.find('.gsm-vtx-wizard-next').show().prop('disabled', false).text(n === 2 && !tested ? t.testNext : (n === 5 ? t.finish : t.next));
		if (n === 2) enterConnect(prefilledKey);
		$wiz.find('.gsm-vtx-wizard-body').scrollTop(0);
	}

	function summary() {
		var $panel = panel(), items = [
			[t.platform, cfg.providers[provider()]],
			[t.model, modelOf($panel)],
			[t.chatTitle, $('#gsm-vtx-wiz-title').val()],
			[t.recaptcha, $wiz.find('.gsm-vtx-recaptcha-box .gsm-vtx-field-site-key').val() ? t.recaptchaOn : t.recaptchaOff]
		];
		var $list = $wiz.find('.gsm-vtx-wizard-summary').empty();
		$.each(items, function(i, item) { $list.append($('<li>').append($('<strong>').text(item[0] + ': ')).append(document.createTextNode(item[1] || '-'))); });
	}

	function open() { $wiz.prop('hidden', false); $('body').addClass('gsm-vtx-wizard-is-open'); go(1); }
	function close() { if (window.gsmVtxConnect) window.gsmVtxConnect.leave(); $wiz.prop('hidden', true); $('body').removeClass('gsm-vtx-wizard-is-open'); }

	$('.gsm-vtx-wizard-open').on('click', open);
	$wiz.find('.gsm-vtx-wizard-close').on('click', close);
	$(document).on('keydown', function(e) { if (e.key === 'Escape' && !$wiz.prop('hidden')) close(); });

	/* a new platform or changed credentials need a new test */
	$wiz.on('change', 'input[name="gsm_vtx_wiz_provider"]', function() { tested = false; });
	$wiz.on('input change', '.gsm-vtx-provider-panel :input', function() {
		tested = false;
		if (step === 2 && manualMode) $wiz.find('.gsm-vtx-wizard-next').text(t.testNext);
	});

	$wiz.find('.gsm-vtx-wizard-back').on('click', function() { if (step > 1) go(step - 1); });
	$wiz.find('.gsm-vtx-wizard-anyway a').on('click', function(e) { e.preventDefault(); go(3); });

	$wiz.find('.gsm-vtx-wizard-next').on('click', function() {
		var $btn = $(this);
		if (step === 2 && !tested) {
			$btn.prop('disabled', true);
			testConnection(panel()).then(function(ok) {
				$btn.prop('disabled', false);
				if (ok) { tested = true; go(3); } else { $wiz.find('.gsm-vtx-wizard-anyway').prop('hidden', false); }
			});
			return;
		}
		if (step < 5) return go(step + 1);

		var $panel = panel(), $result = $wiz.find('.gsm-vtx-wizard-save-result').removeClass('is-ok is-error').text(t.saving);
		$btn.prop('disabled', true);
		$.post(cfg.ajax, {
			action: 'gsm_vtx_wizard_save', nonce: cfg.nonce, provider: provider(), model: modelOf($panel),
			key: $panel.find('.gsm-vtx-field-key').val() || '', json: $panel.find('.gsm-vtx-field-json').val() || '',
			location: $panel.find('.gsm-vtx-field-location').val() || '',
			title: $('#gsm-vtx-wiz-title').val(), welcome: $('#gsm-vtx-wiz-welcome').val(),
			color: $('#gsm-vtx-wiz-color').val(), state: $('#gsm-vtx-wiz-state').val(), menu: $('#gsm-vtx-wiz-menu').val() || '',
			site_key: $wiz.find('.gsm-vtx-recaptcha-box .gsm-vtx-field-site-key').val() || '',
			secret_key: $wiz.find('.gsm-vtx-recaptcha-box .gsm-vtx-field-secret-key').val() || ''
		}).then(function(res) {
			if (res && res.success) {
				$wiz.addClass('is-launching');
				setTimeout(function() { window.location.href = res.data.redirect; }, window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : 1050); // 3.1.28: the whole lift-off (1 s) is seen
				return;
			}
			$btn.prop('disabled', false);
			showResult($result, false, (res && res.data && res.data.message) || t.failed);
		}, function() {
			$btn.prop('disabled', false);
			showResult($result, false, t.failed);
		});
	});

	$wiz.find('.gsm-vtx-wizard-skip').on('click', function() {
		$.post(cfg.ajax, { action: 'gsm_vtx_wizard_skip', nonce: cfg.nonce });
		close();
	});

	if ($wiz.data('autoshow') == 1) open();
});
})(window.gsmVtxSettingsPage || {});
