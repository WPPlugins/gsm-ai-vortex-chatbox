/* GSM Vortex - "Plugin language" picker: saved at once, the page reloads in that language (moved from language.php) */
jQuery(function ($) {
	$(document).on('change', '.gsm-vtx-lang-pick', function () {
		var $s = $(this).prop('disabled', true);
		$.post(ajaxurl, { action: 'gsm_vtx_set_language', nonce: $s.data('nonce'), lang: $s.val() }).always(function () {
			var u = new URL(window.location.href);
			if ($s.closest('.gsm-vtx-wizard').length) u.searchParams.set('gsm_vtx_wizard', '1'); // the wizard opens again, now in that language
			window.location.href = u.toString();
		});
	});
});
