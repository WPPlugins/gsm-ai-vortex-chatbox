/* GSM Vortex - Reports screens: kicker + theme picker at the top of the wrap, brand bar at the bottom (moved from reports.php) */
jQuery(function ($) {
	var $wrap = $('#wpbody-content > .wrap.gsm-vtx-space'), $chrome = $('#gsm-vtx-reports-chrome');
	$wrap.prepend($chrome.find('.gsm-vtx-reports-actions')).prepend($chrome.find('.gsm-vtx-kicker'));
	$wrap.append($chrome.find('.gsm-vtx-reports-brand').children());
	$chrome.remove();
});
