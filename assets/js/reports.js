/* GSM Vortex - report edit screen (2.76): ready-made starts, fields shown for the chosen schedule, live example of the period */
jQuery(function ($) {
	var R = window.gsmVtxReports || {};
	var $form = $('.gsm-vtx-report-form');
	if (!$form.length) return;
	var field = function (name) { return $form.find('[name="gsm_vtx_report[' + name + ']"]'); };

	// weekday only for weekly reports, month only for yearly...
	function showWhen() {
		var freq = field('frequency').val();
		$form.find('.gsm-vtx-rf-when').each(function () { $(this).toggle((' ' + $(this).data('for') + ' ').indexOf(' ' + freq + ' ') > -1); });
	}

	// "Next email ... will show ..." - computed by the site (same code that sends)
	var timer = null;
	function example() {
		clearTimeout(timer);
		timer = setTimeout(function () {
			var data = { action: 'gsm_vtx_report_example', nonce: $('#gsm_vtx_report_nonce').val() };
			$form.find(':input[name^="gsm_vtx_report["]').each(function () {
				if ((this.type === 'radio' || this.type === 'checkbox') && !this.checked) return;
				var key = this.name.replace(/^gsm_vtx_report\[/, 'report[');
				if (/\[\]$/.test(key)) { (data[key] = data[key] || []).push(this.value); } else data[key] = this.value;
			});
			$.post(R.ajax, data).then(function (r) { $form.find('.gsm-vtx-rf-example').text(r && r.success ? r.data : ''); });
		}, 300);
	}

	var PRESETS = {
		weekly:  { frequency: 'weekly', weekday: '1', time: '08:00', period: 'auto', compare: true, sections: R.sections },
		daily:   { frequency: 'daily', time: '08:00', period: 'auto', compare: false, sections: ['chat', 'not_found', 'shop', 'chat_sales'] },
		monthly: { frequency: 'monthly', monthday: '1', time: '08:00', period: 'auto', compare: true, sections: R.sections }
	};
	$form.on('click', '[data-preset]', function () {
		var p = PRESETS[$(this).data('preset')];
		$.each(p, function (k, v) {
			if (k === 'period') field('period').filter('[value="' + v + '"]').prop('checked', true);
			else if (k === 'compare') field('compare').prop('checked', v);
			else if (k === 'sections') $form.find('[name="gsm_vtx_report[sections][]"]').each(function () { this.checked = v.indexOf(this.value) > -1; });
			else field(k).val(v);
		});
		var $title = $('#title');
		if (!$.trim($title.val())) { $title.val(R.titles[$(this).data('preset')] || '').trigger('input'); $('#title-prompt-text').addClass('screen-reader-text'); }
		$(this).addClass('button-primary').siblings('[data-preset]').removeClass('button-primary');
		showWhen(); example();
	});

	// live preview of the email (2.78): the form as it is now, the language, the theme picker
	var $preview = $('.gsm-vtx-report-preview'), $frame = $preview.find('iframe'), ptimer = null, pseq = 0;
	function preview() {
		if (!$preview.length) return;
		clearTimeout(ptimer);
		ptimer = setTimeout(function () {
			var data = { action: 'gsm_vtx_report_mail_preview', nonce: $('#gsm_vtx_report_nonce').val(), post: $preview.data('post'), title: $('#title').val() || '',
				theme: $('.gsm-vtx-space').attr('data-vx-theme'), mode: $('.gsm-vtx-space').attr('data-vx-scheme') };
			$form.find(':input[name^="gsm_vtx_report["]').each(function () {
				if ((this.type === 'radio' || this.type === 'checkbox') && !this.checked) return;
				var key = this.name.replace(/^gsm_vtx_report\[/, 'report[');
				if (/\[\]$/.test(key)) { (data[key] = data[key] || []).push(this.value); } else data[key] = this.value;
			});
			var mine = ++pseq;
			$preview.addClass('is-loading');
			$.post(R.ajax, data).done(function (r) {
				if (mine !== pseq || !r || !r.success) return;
				$preview.find('.gsm-vtx-mail-preview-subject strong').text(r.data.subject);
				$frame.attr('srcdoc', r.data.html);
			}).always(function () { if (mine === pseq) $preview.removeClass('is-loading'); });
		}, 400);
	}
	// as tall as the email (no inner scroll)
	$frame.on('load', function () { try { var h = this.contentDocument.documentElement.scrollHeight; if (h > 100) $frame.height(h); } catch (e) {} });
	$('#title').on('input', preview);
	$(document).on('gsmvtx:theme', preview);

	$form.on('change input', ':input', function () { showWhen(); example(); preview(); });
	$form.on('click', '[data-preset]', preview);
	showWhen(); example(); preview();
});
