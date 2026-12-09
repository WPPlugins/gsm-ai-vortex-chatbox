<?php
/**
 * GSM Vortex - Frontend chat box: template, config, loader
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

add_action('wp_enqueue_scripts', 'gsmVtxEnqueueChatLoader');
add_action('wp_footer', 'gsmVtxRenderChatbox');

/** Chat assets of this page view, or null when there is no chat (AI not set, plan not active, no edge assets). */
function gsmVtxChatPageAssets() {
	static $assets = false;
	if ($assets !== false) return $assets;
	$assets = null;
	if (!gsmVtxAiConfigured()) return null;
	if (!gsmVtxHubAllowsChat()) return null; // 2.91: connected to the hub and the plan is not active -> no chat on the site
	# 2.93: the chat script + look come from the GSM Vortex edge (uglified; the plugin has no chat code of its own), with
	# the SRI hashes from the signed manifest - a changed file is refused by the browser. No assets -> no chat.
	$assets = gsmVtxChatAssets() ?: null;
	return $assets;
}

# small loader (assets/js/chat-loader.js) + the chat config, in the footer
function gsmVtxEnqueueChatLoader() {
	$assets = gsmVtxChatPageAssets();
	if (!$assets) return;
	# store page only, not the preview: product of the page (2.75), site search with the chat (2.77)
	$config = gsmVtxChatConfig() + gsmVtxPageContextConfig() + gsmVtxSearchConfig() + gsmVtxInquiryConfig() + gsmVtxTalkConfig() + gsmVtxOrderStatusConfig() + gsmVtxConsentConfig() + gsmVtxWaitlistConfig();
	wp_enqueue_script('gsm-vtx-chat-loader', plugins_url('assets/js/chat-loader.js', GSM_VTX_FILE), [], (string)filemtime(GSM_VTX_DIR . '/assets/js/chat-loader.js'), ['in_footer' => true]);
	wp_add_inline_script('gsm-vtx-chat-loader', 'window.gsmVtxChat = ' . wp_json_encode($config) . '; window.gsmVtxLoader = ' . wp_json_encode(['assets' => $assets, 'automation' => current_user_can('manage_options')]) . ';', 'before');
}

# 3.1.46: page optimizers must not delay / defer / combine the small loader or its config - "Delay JS" would show the
# chat only after the visitor moves the mouse, Cloudflare Rocket Loader can break it. The loader already waits for the
# page load and for jQuery itself; the chat script it adds later is dynamic, optimizers do not touch it.
function gsmVtxLoaderNoOptimize($attributes) {
	$id = $attributes['id'] ?? '';
	if ($id !== 'gsm-vtx-chat-loader-js' && $id !== 'gsm-vtx-chat-loader-js-before') return $attributes;
	// data-cfasync must come before src (Cloudflare Rocket Loader); data-no-optimize / data-no-defer: LiteSpeed, Jetpack Boost...
	return ['data-cfasync' => 'false', 'data-no-optimize' => '1', 'data-no-defer' => '1', 'data-no-minify' => '1'] + $attributes;
}
add_filter('wp_script_attributes', 'gsmVtxLoaderNoOptimize');
add_filter('wp_inline_script_attributes', 'gsmVtxLoaderNoOptimize');

/** File / inline patterns of the loader for the optimizers that work with exclusion lists. */
function gsmVtxLoaderExclusions($list) {
	$list = is_array($list) ? $list : [];
	$list[] = 'gsm-ai-vortex-chatbox/assets/js/chat-loader';
	$list[] = 'gsmVtxLoader';
	$list[] = 'gsmVtxChat';
	return $list;
}
add_filter('rocket_delay_js_exclusions', 'gsmVtxLoaderExclusions');		// WP Rocket: Delay JS
add_filter('rocket_exclude_defer_js', 'gsmVtxLoaderExclusions');			// WP Rocket: defer
add_filter('rocket_exclude_js', 'gsmVtxLoaderExclusions');					// WP Rocket: minify / combine
add_filter('rocket_excluded_inline_js_content', 'gsmVtxLoaderExclusions');	// WP Rocket: combined inline scripts
add_filter('litespeed_optimize_js_excludes', 'gsmVtxLoaderExclusions');		// LiteSpeed Cache: minify / combine
add_filter('litespeed_optm_js_defer_exc', 'gsmVtxLoaderExclusions');		// LiteSpeed Cache: defer / delay
add_filter('sgo_javascript_combine_excluded_inline_content', 'gsmVtxLoaderExclusions'); // SiteGround Optimizer
add_filter('autoptimize_filter_js_exclude', function ($exclude) {			// Autoptimize: comma separated string
	return trim((string)$exclude . ', chat-loader.js, gsmVtxLoader, gsmVtxChat', ', ');
});
# SiteGround Optimizer works with script handles
function gsmVtxLoaderHandle($handles) {
	$handles = is_array($handles) ? $handles : [];
	$handles[] = 'gsm-vtx-chat-loader';
	return $handles;
}
add_filter('sgo_js_minify_exclude', 'gsmVtxLoaderHandle');
add_filter('sgo_javascript_combine_exclude', 'gsmVtxLoaderHandle');
add_filter('sgo_js_async_exclude', 'gsmVtxLoaderHandle');

# the chat markup: an inert <template> until the page has loaded - no DOM, images, CSS or JS work while the store page loads
function gsmVtxRenderChatbox() {
	if (!gsmVtxChatPageAssets()) return;
	$shell = gsmVtxChatShellSettings();
	?>
	<template id="gsm-vtx-tpl">
	<?php echo wp_kses(gsmVtxChatShellHtml($shell), gsmVtxAllowedHtml()); ?>
	</template>
	<?php
}

/*
 * 3.1.47: chat position (Settings > UI > "Chat position" cockpit). Corner br (default, as before) / bl / tr / tl, offsets
 * 0-200 px added to the base distance (24 px bottom, 21 px side; phones max 60 px - edge CSS), layer (z-index) of the
 * closed chat (open chat is always the top layer). Printed on the wrapper only when not default.
 */
if (!defined('GSM_VTX_LAYER_DEFAULT')) define('GSM_VTX_LAYER_DEFAULT', 9999);
if (!defined('GSM_VTX_LAYER_MAX')) define('GSM_VTX_LAYER_MAX', 2147483000); // above it: only the open chat (2147483647)

function gsmVtxSanitizeCorner($v) { return in_array($v, ['br', 'bl', 'tr', 'tl'], true) ? $v : 'br'; }
/** 3.1.63: corner used when the chosen one is covered by the site's fixed elements; '' = never move (default). */
function gsmVtxSanitizeCornerAlt($v) { return in_array($v, ['br', 'bl', 'tr', 'tl'], true) ? $v : ''; }
function gsmVtxSanitizeOffset($v) { return min(200, max(0, intval($v))); }
function gsmVtxSanitizeLayer($v) { return min(GSM_VTX_LAYER_MAX, max(1, intval($v ?: GSM_VTX_LAYER_DEFAULT))); }

function gsmVtxChatPosition() {
	return [
		'corner'	=> gsmVtxSanitizeCorner(get_option('gsmVtxChatCorner', 'br')),
		'x'			=> gsmVtxSanitizeOffset(get_option('gsmVtxChatOffsetX', 0)),
		'y'			=> gsmVtxSanitizeOffset(get_option('gsmVtxChatOffsetY', 0)),
		'layer'		=> gsmVtxSanitizeLayer(get_option('gsmVtxChatLayer', GSM_VTX_LAYER_DEFAULT)),
		'alt'		=> gsmVtxSanitizeCornerAlt(get_option('gsmVtxChatCornerAlt', '')), // 3.1.63
	];
}

/** Own text of a chat-window option, or $default (already translated) when it is empty. */
function gsmVtxShellText($option, $default) {
	$value = trim((string)get_option($option, ''));
	return $value !== '' ? $value : $default;
}

# texts / color of the chat markup from the settings - store page and live preview (2.73)
function gsmVtxChatShellSettings() {
	return [
		'color'			=> sanitize_hex_color(get_option('gsmVtxPrimaryColor', '#1a73e8')) ?: '#1a73e8',
		# 3.1.55: empty = the default in the page language (they were English everywhere, and these options were not
		# registered for WPML / Polylang, so a written text could not be translated either - see gsmVtxCustomerTextOptions)
		'title'			=> gsmVtxShellText('gsmVtxChatTitle', __('AI Assistant', 'gsm-ai-vortex-chatbox')),
		'avatar'		=> plugins_url('assets/images/gsm-vortex-avatar.png', GSM_VTX_FILE),
		'online'		=> gsmVtxText('gsmVtxOnlineText'),
		'expand'		=> gsmVtxShellText('gsmVtxExpandChat', __('Expand / restore chat', 'gsm-ai-vortex-chatbox')),
		'reset'			=> gsmVtxShellText('gsmVtxClrChatText', __('Clear chat', 'gsm-ai-vortex-chatbox')),
		'minimize'		=> gsmVtxShellText('gsmVtxMinimizeChat', __('Minimize', 'gsm-ai-vortex-chatbox')),
		'placeholder'	=> gsmVtxShellText('gsmVtxInputPlaceholder', __('Ask something...', 'gsm-ai-vortex-chatbox')),
		'send'			=> gsmVtxShellText('gsmVtxSendBtnText', __('Send', 'gsm-ai-vortex-chatbox')),
		'aiBadge'		=> get_option('gsmVtxShowAiBadge', '1') === '1', // 2.81
		'position'		=> gsmVtxChatPosition(), // 3.1.47
	];
}

/**
 * Words shown one after another while the AI answers, instead of the three dots (2.88, author: an option, dots stay the
 * default). Comma separated in the settings; max 6 words / phrases of max 60 characters. Empty -> the English example.
 */
function gsmVtxWaitWordsList($text) {
	$words = [];
	foreach (explode(',', wp_strip_all_tags((string)$text)) as $word) {
		$word = trim(preg_replace('/\s+/u', ' ', $word));
		if ($word !== '') $words[] = mb_substr($word, 0, 60);
		if (count($words) >= 6) break;
	}
	return $words;
}

function gsmVtxWaitWords() {
	if (get_option('gsmVtxWaitMode', 'dots') !== 'words') return [];
	return gsmVtxWaitWordsList(get_option('gsmVtxWaitWords', '')) ?: gsmVtxWaitWordsList(gsmVtxWaitWordsExample());
}

function gsmVtxWaitWordsExample() {
	return __('Looking through the shop..., Checking what is in stock..., Writing your answer...', 'gsm-ai-vortex-chatbox');
}

/**
 * Chat markup (header, messages area, input, launcher, teaser) - used by the store page (inside <template>) and by the
 * live preview in Settings > UI (2.73). $o: color, title, avatar, online, expand, reset, minimize, placeholder, send.
 */
function gsmVtxChatShellHtml($o) {
	$pos = $o['position'] ?? ['corner' => 'br', 'x' => 0, 'y' => 0, 'layer' => GSM_VTX_LAYER_DEFAULT];
	$style = '--vtx-primary: ' . $o['color'];
	if ($pos['x']) $style .= '; --vtx-ox: ' . (int)$pos['x'] . 'px';
	if ($pos['y']) $style .= '; --vtx-oy: ' . (int)$pos['y'] . 'px';
	if ((int)$pos['layer'] !== GSM_VTX_LAYER_DEFAULT) $style .= '; --vtx-z: ' . (int)$pos['layer'];
	ob_start();
	?>
	<div id="gsm-vtx-wrapper"<?php if ($pos['corner'] !== 'br') echo ' data-vx-corner="' . esc_attr($pos['corner']) . '"'; ?><?php if (!empty($pos['alt']) && $pos['alt'] !== $pos['corner']) echo ' data-vx-alt="' . esc_attr($pos['alt']) . '"'; ?> style="<?php echo esc_attr($style); ?>">
		<div id="gsm-vtx-chat-container" role="dialog" aria-label="<?php echo esc_attr($o['title']); ?>">
			<div id="gsm-vtx-header">
				<?php # 2.99.2 (author 2026-11-12): the open chat always says it is an AI (EU AI Act notice), English only on purpose ?>
				<span class="gsm-vtx-ai-tag" aria-hidden="true">AI Assistant</span>
				<div class="gsm-vtx-head-id">
					<span class="gsm-vtx-head-avatar"><img src="<?php echo esc_url($o['avatar']); ?>" width="32" height="32" alt=""></span>
					<span class="gsm-vtx-head-text">
						<span class="gsm-vtx-head-title"><?php echo esc_html($o['title']); ?></span>
						<span class="gsm-vtx-head-status"><?php echo esc_html($o['online']); ?></span>
					</span>
				</div>
				<div id="gsm-vtx-action-buttons">
					<button type="button" id="gsm-vtx-expand" data-tip="<?php echo esc_attr($o['expand']); ?>" aria-label="<?php echo esc_attr($o['expand']); ?>">
						<svg class="gsm-vtx-icon-expand" width="15" height="15" viewBox="0 0 14 14" fill="none" aria-hidden="true">
							<path d="M8.5 1H13V5.5M5.5 13H1V8.5M13 1L8 6M1 13L6 8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
						</svg>
						<svg class="gsm-vtx-icon-restore" width="15" height="15" viewBox="0 0 14 14" fill="none" aria-hidden="true">
							<path d="M12.5 6H8V1.5M1.5 8H6V12.5M8 6L13 1M6 8L1 13" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
						</svg>
					</button>
					<button type="button" id="gsm-vtx-reset" data-tip="<?php echo esc_attr($o['reset']); ?>" aria-label="<?php echo esc_attr($o['reset']); ?>">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true">
							<path d="M3 12a9 9 0 1 0 3-6.7M3 4v5h5" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
						</svg>
					</button>
					<button type="button" id="gsm-vtx-minimize" data-tip="<?php echo esc_attr($o['minimize']); ?>" aria-label="<?php echo esc_attr($o['minimize']); ?>">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true">
							<path d="M6 9l6 6 6-6" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/>
						</svg>
					</button>
				</div>
			</div>
			<div id="gsm-vtx-messages" role="log" aria-live="polite"></div>
			<div class="gsm-vtx-footer">
				<div class="gsm-vtx-input-wrap">
					<textarea id="gsm-vtx-input" rows="1" spellcheck="false" autocomplete="off" placeholder="<?php echo esc_attr($o['placeholder']); ?>" aria-label="<?php echo esc_attr($o['placeholder'] ?: $o['send']); ?>"></textarea>
					<button type="button" id="gsm-vtx-send" data-tip="<?php echo esc_attr($o['send']); ?>">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
							<path d="M4 12l16-8-6 16-2.5-6.5L4 12z" fill="currentColor"/>
						</svg>
						<span class="gsm-vtx-sr"><?php echo esc_html($o['send']); ?></span>
					</button>
				</div>
				<?php # honeypot - people never see or fill it, form-filling bots do ?>
				<input type="text" id="gsm-vtx-hp" class="gsm-vtx-hp" name="gsm_vtx_contact_url" value="" tabindex="-1" autocomplete="off" aria-hidden="true">
			</div>
			<div class="gsm-vtx-credits">
				<a href="<?php echo esc_url('https://gsm.rs/en/?ref=' . rawurlencode(preg_replace('/^www\./i', '', (string)wp_parse_url(home_url(), PHP_URL_HOST))) . '&plugin=vortex'); ?>" target="_blank" rel="nofollow noopener">
					<img src="<?php echo esc_url(plugins_url('assets/images/gsm.svg', GSM_VTX_FILE)); ?>" width="12" height="12" alt="">GSM Vortex · <strong>GSM Solutions</strong>
				</a>
			</div>
		</div>
		<button type="button" id="gsm-vtx-toggle" style="display:none;" aria-label="<?php echo esc_attr($o['title']); ?>">
			<svg width="28" height="28" viewBox="0 0 24 24" fill="none" aria-hidden="true">
				<path d="M12 3C6.9 3 3 6.6 3 11c0 2.3 1.1 4.4 2.9 5.9L5 21l4.3-2.2c.9.2 1.8.3 2.7.3 5.1 0 9-3.6 9-8.1S17.1 3 12 3z" fill="currentColor"/>
				<circle cx="8.3" cy="11" r="1.3" fill="var(--vtx-primary)"/><circle cx="12" cy="11" r="1.3" fill="var(--vtx-primary)"/><circle cx="15.7" cy="11" r="1.3" fill="var(--vtx-primary)"/>
			</svg>
			<?php if (!isset($o['aiBadge']) || $o['aiBadge']): ?><span class="gsm-vtx-toggle-ai">AI</span><?php endif; ?>
		</button>
		<div class="gsm-vtx-teaser" role="button" tabindex="0" hidden>
			<span><?php echo esc_html($o['title']); ?></span>
			<button type="button" class="gsm-vtx-teaser-close" aria-label="<?php echo esc_attr($o['minimize']); ?>">&times;</button>
		</div>
	</div>
	<?php
	return ob_get_clean();
}

/**
 * Everything the chat script needs (window.gsmVtxChat) - store page and live preview in the settings (2.73)
 */
function gsmVtxChatConfig() {
	$welcomeMsg	 	= get_option('gsmVtxWelcomeMsg', 'Hello!');
	$defaultState 	= get_option('gsmVtxDefaultState', 'closed');
	$desktopSize		= (get_option('gsmVtxDesktopSize', 'normal') === 'expanded') ? 'expanded' : 'normal';
	$recaptchaKey 	= get_option('gsmVtxRecaptchaAPIkey');
	$atcLabel			= get_option('gsmVtxAtcBtnLabel', '🛒 Add in the cart');
	$atcSuccess	 	= get_option('gsmVtxAtcSuccessMsg', '✅ Added!');
	$suggestions = array_slice(array_values(array_filter(array_map('trim', explode("\n", (string)get_option('gsmVtxSuggestions', ''))))), 0, 4);
	$avatarUrl = plugins_url('assets/images/gsm-vortex-avatar.png', GSM_VTX_FILE);
	$animationMS = intval(get_option('gsmVtxToggleAnimationTime', 20)) * 1000;
	# everything the chat script needs - the script itself comes from the GSM Vortex edge (2.93), cached, not in every page
	return [
		'ajax'			=> gsmVtxFrontAjaxUrl(), // 3.1.34: ?lang= of the page on a multilingual site (includes/i18n.php)
		'recaptchaKey'	=> (string)$recaptchaKey,
		'defaultState'	=> $defaultState === 'open' ? 'open' : 'closed',
		'desktopSize'	=> $desktopSize,
		'nudgeMs'		=> $animationMS > 0 ? $animationMS : 20000,
		'nudgeMax'		=> max(0, intval(get_option('gsmVtxNudgeCount', 0))), // 2.95: shakes per page view, 0 = no limit
		'sounds'		=> get_option('gsmVtxChatSounds', '1') === '1', // 2.91, on by default since 2.95
		'soundLabel'	=> gsmVtxText('gsmVtxSoundText'), // 2.99.1: tooltip / aria-label of the sound button (was English only)
		'uploadsRe'		=> '^https?://' . preg_quote(preg_replace('~^https?://~i', '', wp_upload_dir()['baseurl']) . '/', '/'),
		'atcLabel'		=> $atcLabel,
		'atcSuccess'	=> $atcSuccess,
		'cartUrl'		=> function_exists('wc_get_cart_url') ? esc_url(wc_get_cart_url()) : '', // 2.84: site without WooCommerce
		'cartLabel'		=> gsmVtxText('gsmVtxCartLinkText'),
		'viewProduct'	=> gsmVtxText('gsmVtxViewProductText'),
		'outOfStock'	=> gsmVtxText('gsmVtxOutOfStockText'),
		'chooseOption'	=> gsmVtxText('gsmVtxChooseOptionText'),
		'atcError'		=> gsmVtxText('gsmVtxAtcErrorText'),
		'waitWords'		=> gsmVtxWaitWords(), // 2.88: [] = the three dots
		'fallbackText'	=> gsmVtxText('gsmVtxFallbackText'), // 2.91 plan B: offered when the AI cannot answer
		'stamp'			=> (gsmVtxHubStaging()['stamp'] ?? '') ?: null, // 2.91: staging domain -> diagonal stamp in the chat
		# store currency (code + symbol) - the chat recognizes a price already written in the answer
		'currency'		=> function_exists('get_woocommerce_currency') ? [strtolower(get_woocommerce_currency()), html_entity_decode(get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8')] : [],
		'welcome'		=> $welcomeMsg,
		'avatar'		=> esc_url($avatarUrl),
		'suggestions'	=> $suggestions,
		'errorMsg'		=> get_option('gsmVtxErrorMsg', 'Communication problem, please try again.'),
		# 2.77: a new version clears the visitor's old messages in the browser; dates of messages in the site language
		'version'		=> gsmVtxVersion(),
		'locale'		=> str_replace('_', '-', get_locale()),
	];
}
