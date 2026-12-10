<?php
/**
 * GSM Vortex - Admin menu, assets, registered settings, routes, action links, clear cache
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

/**
 * REGISTERING MENU
 *
 */
add_action('admin_menu', 'gsmVtxRegisterAdminPage');
function gsmVtxRegisterAdminPage(){
	if ( ! function_exists( 'get_plugin_data' ) ) {
		require_once( ABSPATH . 'wp-admin/includes/plugin.php' );
	}
	$gsmPluginData = get_plugin_data( GSM_VTX_FILE );
	$gsmPluginName = 'GSM Vortex'; // short menu name (the plugin header says "GSM AI Vortex Chatbox" for the wp.org slug)
	add_menu_page($gsmPluginName, $gsmPluginName, 'gsm_vtx_settings', 'gsm-vertex-ai-settings', 'gsmVtxAdminScreenHtml', plugins_url('assets/images/gsm-vortex-icon-spin.svg', GSM_VTX_FILE), gsmVtxMenuPosition()); // 3.1.53: slowly spinning logo (SVG with its own CSS, stops on reduced motion); 3.1.4: bottom by default, an admin may raise it (Theme > Menu place)
	add_submenu_page('gsm-vertex-ai-settings', __('AI Statistics', 'gsm-ai-vortex-chatbox'), __('Statistics', 'gsm-ai-vortex-chatbox'), 'gsm_vtx_statistics', 'gsm-vtx-statistics', 'gsmVtxStatsPageHtml');
}

add_action('admin_enqueue_scripts', 'gsmVtxEnqueueAdminAssets');
function gsmVtxEnqueueAdminAssets($hook_suffix) {
	$isSettings = ('toplevel_page_gsm-vertex-ai-settings' === $hook_suffix);
	$isStats = (strpos($hook_suffix, '_page_gsm-vtx-statistics') !== false || strpos($hook_suffix, '_page_gsm-vtx-faq') !== false || strpos($hook_suffix, '_page_gsm-vtx-waitlist') !== false); // FAQ (2.78), Waiting list (2.95): same look
	$isAccess = strpos($hook_suffix, '_page_gsm-vtx-access') !== false; // User access (2.95): same look, no chart
	if (!$isSettings && !$isStats && !$isAccess) return;

	# "mission control" theme (settings + statistics) - file time as version, so a new deploy is never served from browser cache
	$spaceCss = GSM_VTX_DIR . '/assets/css/admin-space.css';
	wp_enqueue_style('gsmVtxSpaceCSS', plugins_url('assets/css/admin-space.css', GSM_VTX_FILE), ['dashicons'], file_exists($spaceCss) ? filemtime($spaceCss) : null);
	gsmVtxEnqueueMotion(); // 3.1.48: card comets on the GPU
	if ($isAccess) return;
	if ($isStats) {
		wp_enqueue_script('gsmVtxChartJS', plugins_url('assets/js/chart.js', GSM_VTX_FILE), [], '4.5.1', true);
		return;
	}
	# Primary Color field had the picker class but the picker was never loaded
	wp_enqueue_style('wp-color-picker');
	wp_enqueue_script('wp-color-picker');
	# 3.1.62: the picker's own texts (WordPress core, "default" text domain) follow the plugin language, not the WP one
	wp_add_inline_script('wp-color-picker', 'window.wp && wp.i18n && wp.i18n.setLocaleData(' . wp_json_encode([
		'Select Color'			=> [__('Select Color', 'gsm-ai-vortex-chatbox')],
		'Color value'			=> [__('Color value', 'gsm-ai-vortex-chatbox')],
		'Default'				=> [__('Default', 'gsm-ai-vortex-chatbox')],
		'Select default color'	=> [__('Select default color', 'gsm-ai-vortex-chatbox')],
		'Clear'					=> [__('Clear', 'gsm-ai-vortex-chatbox')],
		'Clear color'			=> [__('Clear color', 'gsm-ai-vortex-chatbox')],
	]) . ', "default");', 'before');
	# settings search, "changed" badges, live chat preview (2.73)
	$settingsJs = GSM_VTX_DIR . '/assets/js/admin-settings.js';
	wp_enqueue_script('gsmVtxSettingsJS', plugins_url('assets/js/admin-settings.js', GSM_VTX_FILE), ['jquery', 'wp-color-picker'], file_exists($settingsJs) ? filemtime($settingsJs) : null, true);
	# setup wizard step 2 "Connect" (3.0): Google login (Vertex / Gemini), guided key (OpenAI / Claude)
	$connectJs = GSM_VTX_DIR . '/assets/js/setup-connect.js';
	wp_enqueue_script('gsmVtxSetupConnectJS', plugins_url('assets/js/setup-connect.js', GSM_VTX_FILE), ['jquery'], file_exists($connectJs) ? filemtime($connectJs) : null, true);
	wp_localize_script('gsmVtxSettingsJS', 'gsmVtxSettingsI18n', [
		/* translators: %d: number of changed settings */
		'changed'	=> __('%d changed', 'gsm-ai-vortex-chatbox'),
		'foundOne'	=> __('1 group of settings found', 'gsm-ai-vortex-chatbox'),
		/* translators: %d: number of settings groups found by the search */
		'found'		=> __('%d groups of settings found', 'gsm-ai-vortex-chatbox'),
		'none'		=> __('No settings match - try another word.', 'gsm-ai-vortex-chatbox'),
		'previewOff'	=> __('Preview is not available - the chat files come from the GSM Vortex service, which could not be reached yet.', 'gsm-ai-vortex-chatbox'),
	]);

	$inline_js = "
	jQuery(document).ready(function($){
		if (window.history.replaceState) {
			// the hash stays: a tab or a settings card to open (links from Manuals & help, 2.83)
			var cleanUrl = window.location.protocol + '//' + window.location.host + window.location.pathname + '?page=gsm-vertex-ai-settings' + window.location.hash;
			window.history.replaceState({path: cleanUrl}, '', cleanUrl);
		}

		// 2. Auto-fade for notifications - fades after 3s
		setTimeout(function() {
			$('.notice-warning, .notice-success').fadeOut('slow');
		}, 3000);

		// 3. Search logic for routes
		$('#gsm-vtx-route-search').on('keyup', function(){
			var term = $(this).val().toLowerCase();
			$('#gsm-vtx-route-select option').each(function(){
				var text = $(this).text().toLowerCase();
				$(this).toggle(text.indexOf(term) > -1);
			});
		});
	});";

	wp_add_inline_script('jquery', $inline_js);
}

add_action('admin_init', 'gsmVtxRegisterSettings');
function gsmVtxRegisterSettings(){
	# sanitize callbacks by value type; a field missing from the form (null) is saved as '' - the same as before they existed
	$text = function ($v) { return sanitize_text_field((string)$v); };
	$int = function ($v) { return ($v === null || $v === '') ? '' : (string)absint($v); }; // numbers are kept as strings ('10')
	$toggle = function ($v) { return $v ? '1' : ''; }; // checkbox: '1' or '' (unchecked = not posted)
	# JSON is not printed back into the form (2.71) - empty field keeps the saved key, "Remove saved key" clears it
	# ($_POST read inside a sanitize callback: options.php has already checked the settings nonce)
	register_setting('gsmVtxSettingsGroup', 'gsmVtxServiceAccountJson', ['sanitize_callback' => function($v) {
		if (!empty($_POST['gsmVtxKeyRemove']['vertex'])) return ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by options.php
		$v = is_string($v) ? gsmVtxCleanServiceAccount($v) : ''; // 3.1.37: known fields only, sanitized ('' = keep the saved key)
		return $v !== '' ? $v : (string)get_option('gsmVtxServiceAccountJson', '');
	}]);
	# REST route keys (may hold regex like "(?P<id>[\d]+)"): 3.1.37 (wp.org review) only routes this site really has -
	# compared as they are, so the regex syntax stays; anything else is dropped
	register_setting('gsmVtxSettingsGroup', 'gsmVtxSelectedRoutes', ['type' => 'array', 'sanitize_callback' => function($v) {
		if (!is_array($v)) return [];
		$known = gsmVtxAllRouteKeys(); // 3.1.55: + public post types without a REST route
		return array_values(array_intersect(array_map('strval', $v), $known));
	}]);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxLocation', ['sanitize_callback' => 'sanitize_key']);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxChatTitle', ['sanitize_callback' => $text]);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxWelcomeMsg', ['sanitize_callback' => $text]);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxInputPlaceholder', ['sanitize_callback' => $text]);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxSendBtnText', ['sanitize_callback' => $text]);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxClrChatText', ['sanitize_callback' => $text]);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxPrimaryColor', ['sanitize_callback' => function($v) { return (string)sanitize_hex_color((string)$v); }]);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxDefaultState', ['sanitize_callback' => function($v) { return in_array($v, ['open', 'closed'], true) ? $v : ''; }]);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxResetChat', ['sanitize_callback' => $text]);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxMinimizeChat', ['sanitize_callback' => $text]);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxExpandChat', ['sanitize_callback' => $text]);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxDesktopSize', ['sanitize_callback' => 'sanitize_key']);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxShowThumbs', ['default' => '1', 'sanitize_callback' => function($v) { return $v ? '1' : '0'; }]);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxTestIps', ['default' => '', 'sanitize_callback' => 'gsmVtxSanitizeTestIps']); // 2.82
	register_setting('gsmVtxSettingsGroup', 'gsmVtxChatSounds', ['default' => '1', 'sanitize_callback' => function($v) { return $v ? '1' : '0'; }]); // 2.91, on by default since 2.95
	register_setting('gsmVtxSettingsGroup', 'gsmVtxNudgeCount', ['default' => 0, 'sanitize_callback' => function($v) { return min(99, max(0, intval($v))); }]); // 2.95
	register_setting('gsmVtxSettingsGroup', 'gsmVtxShowAiBadge', ['default' => '1', 'sanitize_callback' => function($v) { return $v ? '1' : '0'; }]); // 2.81
	# 3.1.66: credit line under the chat - drawn by the GSM Vortex service (edge chat-box.js), the plugin only passes the choice
	register_setting('gsmVtxSettingsGroup', 'gsmVtxCredit', ['default' => 'author', 'sanitize_callback' => 'gsmVtxSanitizeCredit']);
	# 3.1.47: chat position ("Chat position" cockpit) - corner, offsets 0-200 px, layer of the closed chat
	register_setting('gsmVtxSettingsGroup', 'gsmVtxChatCorner', ['default' => 'br', 'sanitize_callback' => 'gsmVtxSanitizeCorner']);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxChatCornerAlt', ['default' => '', 'sanitize_callback' => 'gsmVtxSanitizeCornerAlt']); // 3.1.63
	register_setting('gsmVtxSettingsGroup', 'gsmVtxChatOffsetX', ['default' => 0, 'sanitize_callback' => 'gsmVtxSanitizeOffset']);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxChatOffsetY', ['default' => 0, 'sanitize_callback' => 'gsmVtxSanitizeOffset']);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxChatLayer', ['default' => GSM_VTX_LAYER_DEFAULT, 'sanitize_callback' => 'gsmVtxSanitizeLayer']);
	# 2.88: what the visitor sees while the AI answers - dots (default) or the shop's own words, one after another
	register_setting('gsmVtxSettingsGroup', 'gsmVtxWaitMode', ['default' => 'dots', 'sanitize_callback' => function($v) { return $v === 'words' ? 'words' : 'dots'; }]);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxWaitWords', ['default' => '', 'sanitize_callback' => function($v) { return implode(', ', gsmVtxWaitWordsList((string)$v)); }]);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxToggleAnimationTime', ['sanitize_callback' => $int]);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxRecaptchaAPIkey', ['sanitize_callback' => $text]);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxRecaptchaSECRETkey', ['sanitize_callback' => $text]);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxHourlyRate', ['sanitize_callback' => $int]);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxHourlyRateMsg', ['sanitize_callback' => $text]);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxErrorMsg', ['sanitize_callback' => $text]);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxAtcBtnLabel', ['sanitize_callback' => $text]);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxAtcSuccessMsg', ['sanitize_callback' => $text]);
	# chat texts (2.73) - empty = default (translated)
	foreach (array_keys(gsmVtxTexts()) as $textOption) register_setting('gsmVtxSettingsGroup', $textOption, ['sanitize_callback' => 'sanitize_text_field']);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxContextLimit', ['sanitize_callback' => $int]); // number of posts
	register_setting('gsmVtxSettingsGroup', 'gsmVtxContextTrim', ['sanitize_callback' => $int]);	// number of words
	register_setting('gsmVtxSettingsGroup', 'gsmVtxStatsEnabled', ['sanitize_callback' => $toggle]);

	# the shop's own rules: line endings as LF (browsers post a textarea with CRLF - saving without changes changed the option)
	$gsmVtxLf = function ($v) { return is_string($v) ? sanitize_textarea_field(str_replace("\r\n", "\n", $v)) : ''; }; // plain text, line breaks kept
	register_setting('gsmVtxSettingsGroup', 'gsmVtxSystemPrompt', ['sanitize_callback' => $gsmVtxLf]);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxWooRules', ['sanitize_callback' => $gsmVtxLf]);

	register_setting('gsmVtxSettingsGroup', 'gsmVtxSuggestions', ['sanitize_callback' => 'sanitize_textarea_field']);

	# AI platform (2.71)
	# 3.1.56 answer speed: fast (default) / careful - the brain turns it into the platform's thinking setting
	register_setting('gsmVtxSettingsGroup', 'gsmVtxAnswerSpeed', ['default' => 'fast', 'sanitize_callback' => function ($v) { return $v === 'careful' ? 'careful' : 'fast'; }]);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxProvider', ['sanitize_callback' => function($v) {
		return (is_string($v) && isset(gsmVtxProviders()[$v])) ? $v : gsmVtxGetProvider();
	}]);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxModels', ['sanitize_callback' => function($v) {
		if (!is_array($v)) return get_option('gsmVtxModels', []);
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked by options.php; each value goes through gsmVtxSanitizeModelId() below
		$custom = (isset($_POST['gsmVtxModelsCustom']) && is_array($_POST['gsmVtxModelsCustom'])) ? wp_unslash($_POST['gsmVtxModelsCustom']) : [];
		$out = [];
		foreach (gsmVtxProviders() as $provider => $p) {
			$model = $v[$provider] ?? '';
			if ($model === '__custom') $model = $custom[$provider] ?? '';
			$model = gsmVtxSanitizeModelId($model);
			$out[$provider] = $model !== '' ? $model : $p['default'];
		}
		return $out;
	}]);
	# keys are not printed back into the form - empty field keeps the saved key, "Remove saved key" clears it
	foreach (['gemini' => 'gsmVtxGeminiKey', 'openai' => 'gsmVtxOpenaiKey', 'anthropic' => 'gsmVtxAnthropicKey'] as $provider => $option) {
		register_setting('gsmVtxSettingsGroup', $option, ['sanitize_callback' => function($v) use ($provider, $option) {
			if (!empty($_POST['gsmVtxKeyRemove'][$provider])) return ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by options.php
			$v = is_string($v) ? trim(sanitize_text_field($v)) : '';
			return $v !== '' ? $v : (string)get_option($option, '');
		}]);
	}
}


function gsmVtxFilterRelevantRoutes($route) {
	# 1. Explicitly allow the most important core collection roots
	$priority_roots = ['/wp/v2/posts', '/wp/v2/pages', '/wp/v2/media', '/wp/v2/comments'];
	if (in_array($route, $priority_roots)) {
		return true;
	}
	# public post types without a REST route (3.1.55) - content by definition, the keyword filter below does not apply
	if (in_array($route, gsmVtxNoRestRoutes(), true)) return true;

	# 2. Keywords to strictly exclude (internal technical noise)
	$denied_keywords = [
		'reports', 'totals', 'count', 'statistics', 'marketplace', 
		'sync', 'status', 'mapping', 'abilities', 'blueprint', 
		'custom-fields', 'schema', 'callback', 'check', 'autosaves', 
		'revisions', 'block-patterns', 'slug-suggestion', 'rendered',
		'suggested-products', 'search', 'types', 'taxonomies', 'settings'
	];

	# 3. Base filter: Allow standard WP Core and WooCommerce collections
	$is_wp_v2 = (strpos($route, '/wp/v2') === 0); // Starts with /wp/v2
	$is_woo_v3 = (strpos($route, '/wc/v3') === 0); // Starts with /wc/v3

	if (!$is_wp_v2 && !$is_woo_v3) return false;

	# 4. Version filter: Prune legacy WC versions
	if (strpos($route, '/wc/v1/') !== false || strpos($route, '/wc/v2/') !== false) {
		return false; 
	}

	# 5. Noise check: Apply the denied keywords list
	foreach ($denied_keywords as $denied) {
		if (strpos($route, $denied) !== false) {
			return false;
		}
	}

	# 6. Structural check: Block routes with regex patterns (single item endpoints)
	# We want collections (/posts), not single items (/posts/123)
	if (strpos($route, '(?P<') !== false) {
		return false;
	}

	# 7. Sensitive Area check
	$sensitive_areas = ['/batch', '/checkout', '/cart', '/me', '/users', '/settings'];
	foreach ($sensitive_areas as $area) {
		if (strpos($route, $area) !== false) {
			return false;
		}
	}

	# 8. Depth filter: Logic to catch CPTs while avoiding deep technical nested routes
	# /wp/v2/portfolio -> Depth 3 (Good)
	# /wp/v2/posts -> Depth 3 (Good)
	# /wp/v2/posts/some/nested/thing -> Depth 5 (Bad)
	$depth = substr_count(trim($route, '/'), '/');
	if ($depth > 3) return false;

	return true;
}

/**
 * Routes selected on a fresh install (3.1.55): only CONTENT the chat can search - posts, pages, public custom post
 * types and, with WooCommerce, products + orders (the visitor's cart). Media, comments, menus, templates and other
 * technical routes stay in the list but unselected (before: every listed route, e.g. 40+ on a multisite non-shop site).
 */
function gsmVtxGetDefaultRoutes(){
	$routes = array_filter(gsmVtxAllRouteKeys(), 'gsmVtxFilterRelevantRoutes');
	$defaults = array_filter($routes, function ($route) {
		if ($route === '/wc/v3/orders') return class_exists('WooCommerce');
		$type = gsmVtxRoutePostType($route);
		return $type !== '' && $type !== 'attachment';
	});
	return array_values(array_unique($defaults));
}

function gsmVtxGetDefaultAssets() {
	return array(
		'logo' => array(
			'src' => plugin_dir_url(GSM_VTX_FILE ) . 'assets/images/gsm-vortex-icon.png',
			'width' => 1108,
			'height' => 1108,
			'alt' => 'GSM Vortex icon'
		)
	);
}

function gsmVtxAdminCSSs() {
	# version + file time: a changed stylesheet reaches the browser even before the plugin version changes (3.1.52)
	$enqueue = function ($handle, $file) {
		$path = GSM_VTX_DIR . '/assets/css/' . $file;
		wp_enqueue_style($handle, plugins_url('assets/css/' . $file, GSM_VTX_FILE), [], gsmVtxVersion() . (file_exists($path) ? '.' . filemtime($path) : ''));
	};
	# 3.1.55 (wp.org review): on every admin page only the small menu stylesheet (the plugin's menu item, its numbers, the
	# waiting list mark in the product list); the rest only on the plugin's own screens and the WooCommerce orders list
	$enqueue('gsmVtxAdminMenuCSS', 'admin-menu.css');
	$screen = function_exists('get_current_screen') ? get_current_screen() : null;
	if (!gsmVtxIsPluginScreen() && !($screen && in_array($screen->id, ['edit-shop_order', 'woocommerce_page_wc-orders'], true))) return;
	$enqueue('gsmVtxAdminCSS', 'admin.css');
	$enqueue('gsmVtxPluginCSS', 'plugin.css');
}

add_action( 'admin_enqueue_scripts', 'gsmVtxAdminCSSs' );

add_filter('plugin_action_links_' . plugin_basename(GSM_VTX_FILE), 'gsmVtxAddActionLinks');
function gsmVtxAddActionLinks($links) {
	$settingsLink = '<a href="admin.php?page=gsm-vertex-ai-settings">' . __('Settings', 'gsm-ai-vortex-chatbox') . '</a>';
	array_unshift($links, $settingsLink);
	return $links;
}

add_action('admin_post_gsm_vtx_clear_cache', 'gsmVtxHandleClearCache');
function gsmVtxHandleClearCache(){
	if (!gsmVtxCan('settings')) wp_die(esc_html__('Unauthorized', 'gsm-ai-vortex-chatbox'));
	if (!isset($_GET['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'gsm_vtx_clear_cache_nonce')) wp_die(esc_html__('Security check failed.', 'gsm-ai-vortex-chatbox'));
	delete_transient('gsm_vtx_context_cache');
	gsmVtxBumpContextCache();
	wp_safe_redirect(admin_url('admin.php?page=gsm-vertex-ai-settings&cache_cleared=1'));
	exit;
}

# 2.95: chat sounds are on by default now - older installs saved '0' only because the checkbox used to start unchecked,
# so switch them on once; afterwards the owner's own choice is kept.
add_action('admin_init', 'gsmVtxSoundsDefaultOnce');
function gsmVtxSoundsDefaultOnce() {
	if (get_option('gsmVtxSoundsDefault295')) return;
	update_option('gsmVtxChatSounds', '1');
	update_option('gsmVtxSoundsDefault295', '1', false);
}

/** 3.1.56: answer speed of the chat (sent with every question - includes/hub-brain.php). */
function gsmVtxAnswerSpeed() {
	return get_option('gsmVtxAnswerSpeed', 'fast') === 'careful' ? 'careful' : 'fast';
}

/**
 * 3.1.56 (author 2026-12-02): "Answer speed" with the pros and cons of both choices. Measured on gemini-3.8-flash with six
 * real questions of a shop: ~4 s instead of ~12 s per answer, the same answers (rules, links, Add to cart). Only Google
 * Gemini 3 and newer models have the setting (Vertex AI and Gemini API); other platforms answer the same either way.
 */
function gsmVtxAnswerSpeedField() {
	$speed = gsmVtxAnswerSpeed();
	$options = [
		'fast' => [
			'title' => __('Fast (recommended)', 'gsm-ai-vortex-chatbox'),
			'text'  => __('The AI thinks briefly before each answer. Visitors usually get the answer in 3-5 seconds.', 'gsm-ai-vortex-chatbox'),
			'pros'  => [__('About three times faster (measured: about 4 s instead of about 12 s per answer)', 'gsm-ai-vortex-chatbox'), __('Fewer tokens - every answer costs less', 'gsm-ai-vortex-chatbox')],
			'cons'  => [__('On rare, complicated questions (many conditions at once) an answer can be a little less thorough', 'gsm-ai-vortex-chatbox')],
		],
		'careful' => [
			'title' => __('Careful', 'gsm-ai-vortex-chatbox'),
			'text'  => __('The AI thinks as long as the model decides before each answer.', 'gsm-ai-vortex-chatbox'),
			'pros'  => [__('The most thorough answers to complicated questions', 'gsm-ai-vortex-chatbox')],
			'cons'  => [__('Visitors wait about three times longer (often 10-17 seconds)', 'gsm-ai-vortex-chatbox'), __('Thinking uses more tokens - every answer costs more', 'gsm-ai-vortex-chatbox')],
		],
	];
	?>
	<p id="gsm-vtx-answer-speed" style="margin:18px 0 8px"><strong><?php esc_html_e('Answer speed', 'gsm-ai-vortex-chatbox'); ?></strong></p>
	<div class="gsm-vtx-provider-cards">
		<?php foreach ($options as $value => $o): ?>
			<label class="gsm-vtx-provider-card">
				<input type="radio" name="gsmVtxAnswerSpeed" value="<?php echo esc_attr($value); ?>" <?php checked($speed, $value); ?>>
				<span class="gsm-vtx-provider-card-title"><?php echo esc_html($o['title']); ?></span>
				<span class="gsm-vtx-provider-card-text"><?php echo esc_html($o['text']); ?></span>
				<?php foreach ($o['pros'] as $line): ?><span class="gsm-vtx-provider-card-text">+ <?php echo esc_html($line); ?></span><?php endforeach; ?>
				<?php foreach ($o['cons'] as $line): ?><span class="gsm-vtx-provider-card-text">&minus; <?php echo esc_html($line); ?></span><?php endforeach; ?>
			</label>
		<?php endforeach; ?>
	</div>
	<p class="description"><?php esc_html_e('Applies to Google Gemini 3 and newer models (Vertex AI and Gemini API). With other platforms and models the answers are the same with both choices.', 'gsm-ai-vortex-chatbox'); ?></p>
	<?php
}

