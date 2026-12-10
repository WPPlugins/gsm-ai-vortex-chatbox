/*
 * GSM Vortex - Settings > System > Report a problem (3.1.67): sends the report through the site (AJAX
 * gsm_vtx_support_send), which signs it and passes it to the GSM Vortex hub. The fields are not part of the settings form.
 */
jQuery(function ($) {
	'use strict';
	const C = window.gsmVtxSupportCfg || {};
	const $box = $('.gsm-vtx-support');
	if (!$box.length) return;
	const $msg = $box.find('.gsm-vtx-support-msg');
	const $btn = $box.find('.gsm-vtx-support-send');

	// Enter in the email field must not submit the settings form around the card
	$box.on('keydown', 'input', (e) => { if (e.key === 'Enter') e.preventDefault(); });

	$btn.on('click', function () {
		$btn.prop('disabled', true);
		$msg.removeClass('is-ok is-bad').text(C.T.sending);
		$.post(C.ajax, {
			action: 'gsm_vtx_support_send',
			nonce: $box.attr('data-nonce'),
			category: $('#gsm-vtx-support-category').val(),
			email: $('#gsm-vtx-support-email').val(),
			message: $('#gsm-vtx-support-message').val(),
			details: $('#gsm-vtx-support-details').is(':checked') ? 1 : '',
		}).done((r) => {
			const ok = !!(r && r.success);
			$msg.addClass(ok ? 'is-ok' : 'is-bad').text((r && r.data && r.data.message) || C.T.failed);
			if (ok) {
				$('#gsm-vtx-support-message').val('');
				if (typeof window.gsmVtxTransmit === 'function') window.gsmVtxTransmit($msg.text(), 'ok');
			} else {
				$btn.prop('disabled', false);
			}
		}).fail(() => {
			$msg.addClass('is-bad').text(C.T.failed);
			$btn.prop('disabled', false);
		});
	});
});
