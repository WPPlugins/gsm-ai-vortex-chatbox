<?php
/**
 * GSM Vortex - "Manuals & help" (2.83; 2.93: the manual moved to the GSM Vortex website, so it can be updated without a
 * plugin release). The texts live in the hub repo (resources/data/manual.json, page /docs); here only the menu item,
 * the links and the map "settings card / plugin page -> topic id".
 * RULE: every new feature / setting / admin page gets a topic on the hub AND an entry in the map below in the same
 * release (tests/vortex/php/manual.php fails when a settings card or a plugin page has no topic, or a topic id is
 * missing in the hub's manual.json).
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

# last item of the GSM Vortex menu: the manual on the hub, in a new tab (a URL as the slug = an external menu link)
add_action('admin_menu', function () {
	add_submenu_page('gsm-vertex-ai-settings', __('Manuals & help', 'gsm-ai-vortex-chatbox'), __('Manuals & help', 'gsm-ai-vortex-chatbox'), 'gsm_vtx_manual', gsmVtxManualUrl());
}, 99);

add_action('admin_footer', function () {
	if (!gsmVtxCan('manual')) return;
	gsmVtxAdminJs('admin-manual-link.js', 'gsmVtxManualLink', ['docs' => gsmVtxHubUrl() . '/docs'], []);
});

/**
 * The manual on the hub: /docs?wp=<this admin>&v=<plugin version>[#man-<topic>]. ?wp= lets the docs page turn its
 * admin links ("Open the settings") into links to this site's admin; without it they are plain text.
 */
function gsmVtxManualUrl($topic = '') {
	static $version = null;
	if ($version === null) {
		if (!function_exists('get_plugin_data')) require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$version = (string)(get_plugin_data(GSM_VTX_FILE, false, false)['Version'] ?? '');
	}
	return gsmVtxHubUrl() . '/docs?' . http_build_query(['wp' => admin_url(), 'v' => $version]) . ($topic !== '' ? '#man-' . $topic : '');
}

/**
 * Settings card id (gsmVtxCardStart 'id') / plugin page slug -> topic id in the hub's manual.json.
 * Cards: their "?" opens the topic. Pages: checked by the test (every page is described).
 */
function gsmVtxManualMap() {
	return [
		'cards' => [
			'gsm-vtx-card-hub' => 'vortex-account',
			'gsm-vtx-card-ai' => 'ai-platform',
			'gsm-vtx-card-relevanssi' => 'product-search',
			'gsm-vtx-card-depth' => 'context-depth',
			'gsm-vtx-card-routes' => 'context-routes',
			'gsm-vtx-card-data-sources' => 'custom-data-sources', // 3.1.67
			'gsm-vtx-card-support' => 'report-a-problem', // 3.1.67
			'gsm-vtx-card-look' => 'chat-look',
			'gsm-vtx-card-position' => 'chat-position', // 3.1.47
			'gsm-vtx-card-greeting' => 'greeting',
			'gsm-vtx-card-under' => 'under-the-chat', // 3.1.66
			'gsm-vtx-card-atc' => 'add-to-cart',
			'gsm-vtx-card-tooltips' => 'chat-texts',
			'gsm-vtx-card-texts' => 'chat-texts',
			'gsm-vtx-card-translations' => 'translations', // 3.1.57
			'gsm-vtx-card-server' => 'server-status', // 3.1.57
			'gsm-vtx-card-transfer' => 'settings-transfer', // 3.1.61
			'gsm-vtx-card-languages' => 'multilingual', // 3.1.62 Languages tab
			'gsm-vtx-card-menu-cache' => 'ai-cache', // 3.1.62 System tab
			'gsm-vtx-card-recaptcha' => 'recaptcha',
			'gsm-vtx-card-hourly' => 'hourly-limit',
			'gsm-vtx-card-test-visitors' => 'test-visitors',
			'gsm-vtx-card-error' => 'error-message',
			'gsm-vtx-card-tracking' => 'data-privacy',
			'gsm-vtx-card-personality' => 'personality',
			'gsm-vtx-card-woo-rules' => 'woo-rules',
			'gsm-vtx-feature-page-context' => 'page-context',
			'gsm-vtx-feature-search' => 'site-search',
			'gsm-vtx-feature-inquiry' => 'inquiry',
			'gsm-vtx-feature-waitlist' => 'waitlist',
			'gsm-vtx-feature-talk' => 'talk',
			'gsm-vtx-feature-order' => 'order-status',
			'gsm-vtx-feature-consent' => 'consent',
			'gsm-vtx-feature-faq' => 'faq',
		],
		'pages' => [
			'gsm-vertex-ai-settings' => 'admin-map',
			'gsm-vtx-statistics' => 'statistics',
			'reports' => 'reports',
			'gsm-vtx-faq' => 'faq',
			'gsm-vtx-waitlist' => 'waitlist-page',
			'gsm-vtx-access' => 'user-access',
		],
	];
}

# "?" next to a settings card title -> its topic on the hub
function gsmVtxManualItemForCard($cardId) {
	return gsmVtxManualMap()['cards'][$cardId] ?? '';
}
