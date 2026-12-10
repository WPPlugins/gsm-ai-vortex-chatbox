/*
 * GSM Vortex - Settings > Knowledge > Custom data sources (3.1.67): add / remove source rows and test a route.
 * Rows are plain form fields (gsmVtxDataSources[n][...]) saved with the settings form; the Test button asks the site
 * itself (AJAX gsm_vtx_data_source_test), which calls the route as a visitor.
 */
jQuery(function ($) {
	'use strict';
	const C = window.gsmVtxDataSourcesCfg || {};
	const $list = $('.gsm-vtx-ds-list');
	const tpl = document.getElementById('gsm-vtx-ds-template');
	if (!$list.length || !tpl) return;
	const max = parseInt($list.attr('data-max'), 10) || 10;

	const nextIndex = () => {
		let n = 0;
		$list.find('[name^="gsmVtxDataSources["]').each(function () {
			const m = this.name.match(/^gsmVtxDataSources\[(\d+)\]/);
			if (m) n = Math.max(n, parseInt(m[1], 10) + 1);
		});
		return n;
	};
	const refresh = () => $('.gsm-vtx-ds-add').prop('disabled', $list.children('.gsm-vtx-ds-row').length >= max);

	$('.gsm-vtx-ds-add').on('click', function () {
		const i = String(nextIndex());
		const html = tpl.innerHTML.replace(/__i__/g, i);
		const $row = $(html).appendTo($list);
		$row.find('input[type="text"]').first().trigger('focus');
		refresh();
		$list.closest('form').trigger('change');
	});

	$list.on('click', '.gsm-vtx-ds-remove', function () {
		$(this).closest('.gsm-vtx-ds-row').remove();
		refresh();
		$list.closest('form').trigger('change');
	});

	$list.on('click', '.gsm-vtx-ds-test', function () {
		const $row = $(this).closest('.gsm-vtx-ds-row');
		const $btn = $(this).prop('disabled', true);
		const $box = $row.find('.gsm-vtx-ds-result').prop('hidden', false).removeClass('is-ok is-bad');
		$box.find('.gsm-vtx-ds-msg').text(C.T.testing);
		$box.find('.gsm-vtx-ds-preview').text('');
		$.post(C.ajax, {
			action: 'gsm_vtx_data_source_test', nonce: C.nonce,
			path: $row.find('[name$="[path]"]').val(), limit: $row.find('[name$="[limit]"]').val(),
		}).done((r) => {
			const d = (r && r.data) || {};
			$box.addClass(r && r.success ? 'is-ok' : 'is-bad');
			$box.find('.gsm-vtx-ds-msg').text(d.message || C.T.failed);
			$box.find('.gsm-vtx-ds-preview').text(d.preview || '').prop('hidden', !d.preview);
		}).fail(() => {
			$box.addClass('is-bad').find('.gsm-vtx-ds-msg').text(C.T.failed);
		}).always(() => $btn.prop('disabled', false));
	});

	refresh();
});
