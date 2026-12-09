/* GSM Vortex - moved from feature-faq.php (wp.org: no inline scripts). Data: window.gsmVtxFaqPage */
(function (D) {
jQuery(function ($) {
	var ajax = D.ajax, nonce = D.nonce, focus = D.focus;
	var T = D.T;
	function call(data) { return $.post(ajax, $.extend({ action: 'gsm_vtx_faq', nonce: nonce }, data)); }
	function badge(open) {
		$('.gsm-vtx-stats-tab').first().find('.gsm-vtx-faq-count').text(open);
		$('#toplevel_page_gsm-vertex-ai-settings a[href*="gsm-vtx-faq"] .awaiting-mod').text(open).toggle(open > 0);
	}
	// a card replaced by the server (after a check or a decision). Nothing missing any more ("to check") or nothing
	// decided any more ("done"): the card says so for a moment, then leaves the list
	function replace($item, html) {
		var $new = $(html);
		$item.replaceWith($new);
		if ($new.data('view') ? !$new.find('.gsm-vtx-faq-topic').length : $new.find('.gsm-vtx-faq-none').length) setTimeout(function () { $new.slideUp(300, function () { $(this).remove(); }); }, 2500);
	}
	function fail($item, r) { $item.find('.gsm-vtx-faq-checking, .gsm-vtx-faq-status').first().append(' <span class="gsm-vtx-faq-error">' + T.failed + ' ' + $('<i>').text((r && r.data && r.data.message) || '').html() + '</span>'); }
	// items not checked yet: the AI checks them one after another while the page is open
	var queue = $('.gsm-vtx-faq-item.is-pending').get();
	(function next() {
		var el = queue.shift(); if (!el) return;
		var $item = $(el);
		call({ do: 'analyze', post: $item.data('post') }).then(function (r) {
			if (r && r.success) { replace($item, r.data.html); badge(r.data.open); } else fail($item, r);
			next();
		}, function () { fail($item); next(); });
	})();
	$(document).on('click', '.gsm-vtx-faq-analyze, .gsm-vtx-faq-reanalyze', function () {
		var $item = $(this).closest('.gsm-vtx-faq-item'), $btn = $(this).prop('disabled', true);
		$item.addClass('is-busy');
		call({ do: $(this).hasClass('gsm-vtx-faq-reanalyze') ? 'reanalyze' : 'analyze', post: $item.data('post') }).then(function (r) {
			$item.removeClass('is-busy'); $btn.prop('disabled', false);
			if (r && r.success) { replace($item, r.data.html); badge(r.data.open); } else fail($item, r);
		});
	});
	$(document).on('click', '.gsm-vtx-faq-decide', function () {
		var $item = $(this).closest('.gsm-vtx-faq-item'), $topic = $(this).closest('.gsm-vtx-faq-topic');
		$topic.addClass('is-busy');
		call({ do: 'topic', post: $item.data('post'), topic: $topic.data('topic'), decision: $(this).data('decision'), view: $item.data('view') || '' }).then(function (r) {
			if (r && r.success) { replace($item, r.data.html); badge(r.data.open); } else $topic.removeClass('is-busy');
		});
	});
	$(document).on('click', '.gsm-vtx-faq-ignore-item', function () {
		if (!window.confirm(T.confirmIgnore)) return;
		var $item = $(this).closest('.gsm-vtx-faq-item');
		call({ do: 'ignore', post: $item.data('post') }).then(function (r) { if (r && r.success) { $item.slideUp(200, function () { $(this).remove(); }); badge(r.data.open); } });
	});
	$(document).on('click', '.gsm-vtx-faq-unignore', function () {
		var $item = $(this).closest('.gsm-vtx-faq-item');
		call({ do: 'unignore', post: $item.data('post') }).then(function (r) { if (r && r.success) { $item.slideUp(200, function () { $(this).remove(); }); badge(r.data.open); } });
	});
	$(document).on('click', '.gsm-vtx-faq-generate', function () {
		var $item = $(this).closest('.gsm-vtx-faq-item'), $btn = $(this).prop('disabled', true), $status = $item.find('.gsm-vtx-faq-status').text(T.working);
		call({ do: 'generate', post: $item.data('post') }).then(function (r) {
			$btn.prop('disabled', false);
			if (r && r.success) { $item.find('.gsm-vtx-faq-text').val(r.data.text).attr('rows', 10).trigger('focus'); $status.text(''); $btn.contents().last()[0].textContent = ' ' + T.again; }
			else $status.text(T.failed + ' ' + ((r && r.data && r.data.message) || ''));
		}, function () { $btn.prop('disabled', false); $status.text(T.failed); });
	});
	$(document).on('click', '.gsm-vtx-faq-copy', function () {
		var $item = $(this).closest('.gsm-vtx-faq-item'), text = $item.find('.gsm-vtx-faq-text').val();
		if (!text) return;
		(navigator.clipboard ? navigator.clipboard.writeText(text) : $.Deferred().reject()).then(function () { $item.find('.gsm-vtx-faq-status').text(T.copied); }, function () { $item.find('.gsm-vtx-faq-text').trigger('select'); document.execCommand('copy'); $item.find('.gsm-vtx-faq-status').text(T.copied); });
	});
	// own notes / edits are kept (saved when the field loses focus)
	$(document).on('change', '.gsm-vtx-faq-text', function () { var $item = $(this).closest('.gsm-vtx-faq-item'); call({ do: 'save', post: $item.data('post'), text: $(this).val() }).then(function () { $item.find('.gsm-vtx-faq-status').text(T.saved); }); });
	var $focus = focus ? $('#gsm-vtx-faq-' + focus) : $();
	if ($focus.length) { $focus.addClass('is-focus'); $('html, body').animate({ scrollTop: $focus.offset().top - 60 }, 300); }
});
})(window.gsmVtxFaqPage || {});
