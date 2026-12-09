<?php
/**
 * GSM Vortex - Admin "mission control" themes and GSM Solutions branding
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

/**
 * ADMIN THEMES - look of the settings page and wizard (assets/css/admin-space.css), chosen per admin user
 * swatch: accent 1, accent 2, background (preview in the theme picker)
 */
function gsmVtxAdminThemes() {
	return [
		'space'		=> ['label' => __('Deep Space', 'gsm-ai-vortex-chatbox'), 'text' => __('Cyan & violet nebula', 'gsm-ai-vortex-chatbox'), 'swatch' => ['#4fd1ff', '#9b7bff', '#0a1024']],
		'mars'		=> ['label' => __('Mars Orbit', 'gsm-ai-vortex-chatbox'), 'text' => __('Solar orange & crimson', 'gsm-ai-vortex-chatbox'), 'swatch' => ['#ff8a3d', '#ff4d6d', '#1c0c07']],
		'aurora'	=> ['label' => __('Aurora', 'gsm-ai-vortex-chatbox'), 'text' => __('Northern lights green & purple', 'gsm-ai-vortex-chatbox'), 'swatch' => ['#34d399', '#c084fc', '#04161a']],
		'synthwave'	=> ['label' => __('Synthwave', 'gsm-ai-vortex-chatbox'), 'text' => __('Retro neon pink & gold', 'gsm-ai-vortex-chatbox'), 'swatch' => ['#ff4fd8', '#ffc83d', '#1a0b30']],
		'terminal'	=> ['label' => __('Terminal', 'gsm-ai-vortex-chatbox'), 'text' => __('Green phosphor console', 'gsm-ai-vortex-chatbox'), 'swatch' => ['#4ade80', '#a3e635', '#03110a']],
		'terran'	=> ['label' => __('Terran', 'gsm-ai-vortex-chatbox'), 'text' => __('Blue-steel command console, violet & green', 'gsm-ai-vortex-chatbox'), 'swatch' => ['#60a5ff', '#a884ff', '#1d2433']],
	];
}

function gsmVtxAdminThemeChoice($userId = null) {
	$userId = $userId ?: get_current_user_id();
	$theme = get_user_meta($userId, 'gsm_vtx_admin_theme', true);
	$mode = get_user_meta($userId, 'gsm_vtx_admin_mode', true);
	return [
		'theme'	=> isset(gsmVtxAdminThemes()[$theme]) ? $theme : 'space',
		'mode'	=> in_array($mode, ['dark', 'light', 'auto'], true) ? $mode : 'dark',
	];
}

# data attributes for the settings wrap and the wizard; "auto" starts dark and is resolved in the browser (prefers-color-scheme)
# 3.1.44 (wp.org review): printed here, every attribute escaped where it is echoed (was a returned string)
function gsmVtxThemeAttrs() {
	$choice = gsmVtxAdminThemeChoice();
	echo ' data-vx-theme="' . esc_attr($choice['theme']) . '"';
	echo ' data-vx-mode="' . esc_attr($choice['mode']) . '"';
	echo ' data-vx-scheme="' . esc_attr($choice['mode'] === 'light' ? 'light' : 'dark') . '"';
}

/**
 * GSM SOLUTIONS BRANDING - admin only (plugin pages, wizard, plugins list); the chat on the store stays in the store's brand
 * Links carry UTM tags, so visits from the plugin (and from which site) show up in gsm.rs analytics
 */
function gsmVtxBrandUrl($placement) {
	return add_query_arg([
		'utm_source'	=> rawurlencode((string)wp_parse_url(home_url(), PHP_URL_HOST)),
		'utm_medium'	=> 'plugin',
		'utm_campaign'	=> 'gsm-vortex',
		'utm_content'	=> $placement,
	], 'https://gsm.rs/en/');
}

function gsmVtxVersion() {
	static $version = null;
	if ($version === null) $version = get_file_data(GSM_VTX_FILE, ['Version' => 'Version'])['Version'];
	return $version;
}

function gsmVtxBrandSignature($placement) {
	return '<a class="gsm-vtx-by" href="' . esc_url(gsmVtxBrandUrl($placement)) . '" target="_blank" rel="noopener">'
		. '<img src="' . esc_url(plugins_url('assets/images/gsm.svg', GSM_VTX_FILE)) . '" alt="" width="16" height="16">'
		. esc_html__('Engineered by', 'gsm-ai-vortex-chatbox') . ' <strong>GSM Solutions</strong> <span aria-hidden="true">&#8599;</span></a>';
}

# Tags allowed in gsmVtxBrandSignature() output (for wp_kses when it is echoed)
function gsmVtxBrandAllowedHtml() {
	return [
		'a' => ['class' => true, 'href' => true, 'target' => true, 'rel' => true],
		'img' => ['src' => true, 'alt' => true, 'width' => true, 'height' => true],
		'strong' => [],
		'span' => ['aria-hidden' => true],
	];
}

/**
 * Tags and attributes for wp_kses() when the plugin echoes markup it built itself (3.1.44, wp.org review: escape late,
 * no phpcs:ignore): the post set + the plugin's admin / chat markup - inline SVG icons, form fields, details, dialog,
 * template - with data-* and aria-* attributes. Anything else (script, on* handlers, javascript: links) is removed.
 */
function gsmVtxAllowedHtml() {
	static $allowed = null;
	if ($allowed !== null) return $allowed;
	$global = array_fill_keys(['class', 'id', 'style', 'title', 'role', 'hidden', 'tabindex', 'lang', 'dir', 'data-*', 'inert', 'translate', 'draggable',
		'aria-label', 'aria-labelledby', 'aria-describedby', 'aria-hidden', 'aria-expanded', 'aria-controls', 'aria-modal', 'aria-live',
		'aria-pressed', 'aria-selected', 'aria-current', 'aria-haspopup', 'aria-checked', 'aria-disabled', 'aria-busy', 'aria-atomic',
		'aria-valuemin', 'aria-valuemax', 'aria-valuenow', 'aria-valuetext', 'aria-orientation', 'aria-autocomplete', 'aria-activedescendant',
		'aria-owns', 'aria-sort', 'aria-roledescription', 'aria-required', 'aria-invalid', 'aria-keyshortcuts'], true);
	$field = array_fill_keys(['name', 'value', 'type', 'checked', 'selected', 'disabled', 'readonly', 'required', 'placeholder', 'min', 'max',
		'step', 'maxlength', 'minlength', 'size', 'rows', 'cols', 'multiple', 'autocomplete', 'spellcheck', 'pattern', 'inputmode', 'list',
		'for', 'form', 'label', 'accept', 'autofocus', 'wrap', 'enterkeyhint', 'action', 'method', 'enctype', 'novalidate', 'target', 'open',
		'datetime', 'width', 'height', 'src', 'alt', 'href', 'rel', 'loading', 'decoding', 'srcset', 'sizes', 'download', 'colspan', 'rowspan',
		'scope', 'headers', 'start', 'reversed', 'cellpadding', 'cellspacing', 'border', 'align', 'valign', 'bgcolor', 'crossorigin'], true);
	$svg = array_fill_keys(['xmlns', 'xmlns:xlink', 'viewbox', 'width', 'height', 'fill', 'fill-rule', 'fill-opacity', 'clip-rule', 'stroke',
		'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-dasharray', 'stroke-dashoffset', 'stroke-opacity', 'stroke-miterlimit',
		'opacity', 'transform', 'transform-origin', 'd', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'cx', 'cy', 'r', 'rx', 'ry', 'points', 'offset',
		'stop-color', 'stop-opacity', 'gradientunits', 'gradienttransform', 'preserveaspectratio', 'focusable', 'href', 'xlink:href',
		'mask', 'clip-path', 'filter', 'vector-effect', 'pathlength', 'text-anchor', 'dominant-baseline', 'font-size', 'font-weight',
		'font-family', 'letter-spacing', 'attributename', 'from', 'to', 'dur', 'repeatcount', 'begin', 'values', 'keytimes', 'calcmode',
		'type', 'additive', 'fill-opacity', 'stddeviation', 'in', 'result', 'maskunits', 'patternunits', 'shape-rendering', 'overflow'], true);
	$allowed = wp_kses_allowed_html('post');
	$tags = ['form', 'input', 'select', 'option', 'optgroup', 'textarea', 'button', 'label', 'fieldset', 'legend', 'output', 'datalist',
		'dialog', 'details', 'summary', 'template', 'progress', 'meter', 'time', 'kbd', 'mark', 'small', 'sup', 'sub', 'nav', 'section',
		'header', 'footer', 'main', 'aside', 'article', 'figure', 'figcaption', 'picture', 'source', 'canvas'];
	foreach ($tags as $tag) $allowed[$tag] = [];
	foreach ($allowed as $tag => $attrs) $allowed[$tag] = array_merge(is_array($attrs) ? $attrs : [], $global, $field);
	foreach (['svg', 'g', 'path', 'circle', 'ellipse', 'rect', 'line', 'polyline', 'polygon', 'defs', 'lineargradient', 'radialgradient',
		'stop', 'use', 'symbol', 'title', 'text', 'tspan', 'mask', 'clippath', 'pattern', 'animate', 'animatetransform', 'filter',
		'fegaussianblur', 'femerge', 'femergenode', 'desc'] as $tag) {
		$allowed[$tag] = array_merge($allowed[$tag] ?? [], $global, $svg);
	}
	return $allowed;
}

/** wp_kses() tags for a whole email document shown as a preview in the browser: the plugin set + html / head / body. */
function gsmVtxMailAllowedHtml() {
	return gsmVtxAllowedHtml() + [
		'html' => ['lang' => true, 'dir' => true],
		'head' => [],
		'meta' => ['charset' => true, 'name' => true, 'content' => true],
		'title' => [],
		'base' => ['target' => true],
		'body' => ['style' => true, 'class' => true],
	];
}

/** An email document without its doctype (wp_kses() would print it as text; the preview prints it itself). */
function gsmVtxMailDocumentBody($html) {
	return (string)preg_replace('/^\s*<!doctype[^>]*>/i', '', (string)$html);
}

function gsmVtxRenderBrandBar() {
	?>
	<div class="gsm-vtx-brandbar">
		<span class="gsm-vtx-brandbar-product">GSM Vortex <span class="gsm-vtx-brandbar-ver">v<?php echo esc_html(gsmVtxVersion()); ?> PRO</span></span>
		<?php echo wp_kses(gsmVtxBrandSignature('footer'), gsmVtxBrandAllowedHtml()); ?>
		<a class="gsm-vtx-brandbar-site" href="<?php echo esc_url(gsmVtxBrandUrl('footer-site')); ?>" target="_blank" rel="noopener">gsm.rs</a>
	</div>
	<?php
}

function gsmVtxIsPluginScreen() {
	$screen = function_exists('get_current_screen') ? get_current_screen() : null;
	return $screen && (strpos($screen->id, 'gsm-vertex-ai-settings') !== false || strpos($screen->id, 'gsm-vtx-statistics') !== false || strpos($screen->id, 'gsm-vtx-faq') !== false || strpos($screen->id, 'gsm-vtx-waitlist') !== false || strpos($screen->id, 'gsm-vtx-access') !== false || $screen->post_type === 'gsm_vtx_report');
}

/**
 * 3.1.50 (author): on GSM Vortex's own screens only GSM Vortex notices - notices / offers of other plugins (and the WordPress
 * update nag) stay on every other admin page. Same as Site Kit does on its screens. Runs on in_admin_header, just before
 * WordPress prints the notices; callbacks defined in this plugin (gsmVtx* functions, closures in our files) stay.
 */
add_action('in_admin_header', function () {
	if (!gsmVtxIsPluginScreen()) return;
	global $wp_filter;
	foreach (['admin_notices', 'all_admin_notices', 'network_admin_notices', 'user_admin_notices'] as $hook) {
		if (empty($wp_filter[$hook]) || !is_object($wp_filter[$hook])) continue;
		foreach ($wp_filter[$hook]->callbacks as $priority => $callbacks) {
			foreach ($callbacks as $cb) {
				if (!gsmVtxIsOwnCallback($cb['function'])) remove_action($hook, $cb['function'], $priority);
			}
		}
	}
}, 1000);

/** True when a hook callback comes from this plugin (function name gsmVtx* or code in the plugin folder). */
function gsmVtxIsOwnCallback($fn) {
	if (is_string($fn)) return stripos($fn, 'gsmVtx') === 0;
	try {
		$ref = is_array($fn) ? new ReflectionMethod($fn[0], $fn[1]) : new ReflectionFunction($fn);
		$file = (string)$ref->getFileName();
	} catch (Throwable $e) {
		return false;
	}
	return $file !== '' && strpos(wp_normalize_path($file), wp_normalize_path(GSM_VTX_DIR) . '/') === 0;
}

/**
 * 3.1.3 (wp.org guideline 11): plugin notices only where they belong - the plugin's own screens, the Dashboard and the
 * Plugins list - never on every admin page.
 */
function gsmVtxNoticeScreen() {
	if (gsmVtxIsPluginScreen()) return true;
	$screen = function_exists('get_current_screen') ? get_current_screen() : null;
	return $screen && in_array($screen->id, ['dashboard', 'plugins'], true);
}

# wp-admin footer on the plugin pages
add_filter('admin_footer_text', function($text) {
	if (!gsmVtxIsPluginScreen()) return $text;
	return sprintf(
		/* translators: %s: link to GSM Solutions */
		esc_html__('Thank you for flying with GSM Vortex · engineered by %s', 'gsm-ai-vortex-chatbox'),
		'<a href="' . esc_url(gsmVtxBrandUrl('wp-footer')) . '" target="_blank" rel="noopener"><strong>GSM Solutions</strong></a>'
	);
}, 20);
add_filter('update_footer', function($text) {
	return gsmVtxIsPluginScreen() ? 'GSM Vortex ' . esc_html(gsmVtxVersion()) : $text;
}, 20);

# Plugins list: link next to "Version | By GSM Solutions"
add_filter('plugin_row_meta', function($links, $file) {
	if ($file === plugin_basename(GSM_VTX_FILE)) {
		$links[] = '<a href="' . esc_url(gsmVtxBrandUrl('plugins-list')) . '" target="_blank" rel="noopener">GSM Solutions &#8599;</a>';
	}
	return $links;
}, 10, 2);

/**
 * 3.1.3 (wp.org review): no inline <script> in the pages. Enqueues assets/js/<file> in the footer, with its PHP data as
 * window.<var> just before it. Safe to call while a screen is printed (footer scripts are printed after it).
 */
function gsmVtxAdminJs($file, $var = '', $data = null, $deps = ['jquery']) {
	$handle = 'gsm-vtx-' . basename($file, '.js');
	wp_enqueue_script($handle, plugins_url('assets/js/' . $file, GSM_VTX_FILE), $deps, (string)filemtime(GSM_VTX_DIR . '/assets/js/' . $file), true);
	if ($var !== '') wp_add_inline_script($handle, 'window.' . $var . ' = ' . wp_json_encode($data) . ';', 'before');
}

/** 3.1.48: assets/js/admin-motion.js - the comet along the card borders as transform keyframes (GPU), with admin-space.css. */
function gsmVtxEnqueueMotion() {
	// in <head>: marks <html> before the first paint, so the CSS comet never starts (it waits for DOMContentLoaded itself)
	wp_enqueue_script('gsm-vtx-admin-motion', plugins_url('assets/js/admin-motion.js', GSM_VTX_FILE), [], (string)filemtime(GSM_VTX_DIR . '/assets/js/admin-motion.js'), false);
}

# "Auto" mode follows the computer's light/dark setting before the page is painted (assets/js/admin-scheme.js, in <head>)
add_action('admin_enqueue_scripts', function () {
	if (!gsmVtxIsPluginScreen()) return;
	wp_enqueue_script('gsm-vtx-admin-scheme', plugins_url('assets/js/admin-scheme.js', GSM_VTX_FILE), [], (string)filemtime(GSM_VTX_DIR . '/assets/js/admin-scheme.js'), false);
	if (function_exists('gsmVtxIsReportScreen') && gsmVtxIsReportScreen()) {
		$choice = gsmVtxAdminThemeChoice();
		wp_add_inline_script('gsm-vtx-admin-scheme', 'window.gsmVtxReportsTheme = ' . wp_json_encode(['theme' => $choice['theme'], 'mode' => $choice['mode']]) . ';', 'before');
	}
});

/**
 * 3.1.4 admin menu place (wp.org review: no high position by default; author: "let whoever wants raise it"): bottom of the
 * menu by default; an administrator may move it next to WooCommerce or right under the Dashboard (Theme panel > Menu).
 */
function gsmVtxMenuPlaces() {
	return [
		'bottom' => [null, __('At the bottom', 'gsm-ai-vortex-chatbox')],
		'shop'   => [56, class_exists('WooCommerce') ? __('Next to WooCommerce', 'gsm-ai-vortex-chatbox') : __('In the middle', 'gsm-ai-vortex-chatbox')], // 3.1.60: same place, a site without WooCommerce gets a name that fits
		'top'    => [3, __('Under the Dashboard', 'gsm-ai-vortex-chatbox')],
	];
}
/** Wizard labels: high / medium / low (3.1.53) */
function gsmVtxMenuLevels() {
	return [
		'top'    => __('High - under the Dashboard', 'gsm-ai-vortex-chatbox'),
		'shop'   => class_exists('WooCommerce') ? __('Medium - next to WooCommerce', 'gsm-ai-vortex-chatbox') : __('Medium - in the middle', 'gsm-ai-vortex-chatbox'),
		'bottom' => __('Low - at the bottom (default)', 'gsm-ai-vortex-chatbox'),
	];
}
function gsmVtxMenuPlace() {
	$place = (string)get_option('gsmVtxMenuPlace', 'bottom');
	return isset(gsmVtxMenuPlaces()[$place]) ? $place : 'bottom';
}
function gsmVtxMenuPosition() {
	return gsmVtxMenuPlaces()[gsmVtxMenuPlace()][0];
}

/*
 * 3.1.49: "Under the Dashboard" really right under it - position 3 alone can collide with another plugin that asks for the
 * same number (then the load order decides). Priority 20: runs after plugins that move themselves under the Dashboard by
 * default (Site Kit), so the admin's own choice wins. Only when chosen; the default stays at the bottom (wp.org review).
 */
add_filter('custom_menu_order', function ($custom) { return gsmVtxMenuPlace() === 'top' ? true : $custom; });
add_filter('menu_order', function ($order) {
	if (gsmVtxMenuPlace() !== 'top' || !is_array($order)) return $order;
	$dashboard = array_search('index.php', $order, true);
	$ours = array_search('gsm-vertex-ai-settings', $order, true);
	if ($dashboard === false || $ours === false) return $order;
	unset($order[$ours]);
	$order = array_values($order);
	array_splice($order, (int)array_search('index.php', $order, true) + 1, 0, 'gsm-vertex-ai-settings');
	return $order;
}, 20);

add_action('wp_ajax_gsm_vtx_menu_place', function () {
	check_ajax_referer('gsm_vtx_admin', 'nonce');
	if (!current_user_can('manage_options')) wp_send_json_error();
	$place = sanitize_key(wp_unslash($_POST['place'] ?? ''));
	if (!isset(gsmVtxMenuPlaces()[$place])) wp_send_json_error();
	update_option('gsmVtxMenuPlace', $place, false);
	wp_send_json_success();
});

add_action('wp_ajax_gsm_vtx_admin_theme', function() {
	check_ajax_referer('gsm_vtx_admin', 'nonce');
	if (!gsmVtxCanAny()) wp_send_json_error();
	$theme = sanitize_key($_POST['theme'] ?? '');
	$mode = sanitize_key($_POST['mode'] ?? '');
	if (isset(gsmVtxAdminThemes()[$theme])) update_user_meta(get_current_user_id(), 'gsm_vtx_admin_theme', $theme);
	if (in_array($mode, ['dark', 'light', 'auto'], true)) update_user_meta(get_current_user_id(), 'gsm_vtx_admin_mode', $mode);
	# the shop's emails (inquiry to the seller) follow the last choice made here (author 2026-10-26)
	update_option('gsmVtxMailTheme', gsmVtxAdminThemeChoice(get_current_user_id()), false);
	wp_send_json_success();
});

function gsmVtxRenderThemePicker($onSettings = false) {
	$choice = gsmVtxAdminThemeChoice();
	# 3.1.36: every language setting in one panel (includes/shop-languages.php); the locked screen keeps the plain picker
	# 3.1.62: on the settings page the languages are their own tab and the menu place a card in System
	if (!$onSettings && current_user_can('manage_options')) {
		if (function_exists('gsmVtxLanguagesPanelHtml')) echo wp_kses(gsmVtxLanguagesPanelHtml(), gsmVtxAllowedHtml());
		elseif (function_exists('gsmVtxLanguagePickerHtml')) echo wp_kses(gsmVtxLanguagePickerHtml(), gsmVtxAllowedHtml());
	}
	?>
	<span class="gsm-vtx-theme-pick">
	<button type="button" class="gsm-vtx-theme-toggle" aria-expanded="false" aria-controls="gsm-vtx-theme-panel">
		<span class="dashicons dashicons-admin-appearance" aria-hidden="true"></span><?php esc_html_e('Theme', 'gsm-ai-vortex-chatbox'); ?>
	</button>
	<div id="gsm-vtx-theme-panel" class="gsm-vtx-theme-panel" role="dialog" aria-label="<?php esc_attr_e('Admin theme', 'gsm-ai-vortex-chatbox'); ?>" hidden>
		<p class="gsm-vtx-theme-title"><?php esc_html_e('Theme', 'gsm-ai-vortex-chatbox'); ?></p>
		<div class="gsm-vtx-theme-list">
			<?php foreach (gsmVtxAdminThemes() as $themeId => $theme): ?>
				<button type="button" class="gsm-vtx-theme-opt" data-theme="<?php echo esc_attr($themeId); ?>" aria-pressed="<?php echo $choice['theme'] === $themeId ? 'true' : 'false'; ?>">
					<span class="gsm-vtx-swatch" style="--s1:<?php echo esc_attr($theme['swatch'][0]); ?>;--s2:<?php echo esc_attr($theme['swatch'][1]); ?>;--s3:<?php echo esc_attr($theme['swatch'][2]); ?>"></span>
					<strong><?php echo esc_html($theme['label']); ?></strong>
					<small><?php echo esc_html($theme['text']); ?></small>
				</button>
			<?php endforeach; ?>
		</div>
		<p class="gsm-vtx-theme-title"><?php esc_html_e('Mode', 'gsm-ai-vortex-chatbox'); ?></p>
		<div class="gsm-vtx-mode-seg" role="group">
			<?php foreach (['dark' => '&#127769; ' . __('Dark', 'gsm-ai-vortex-chatbox'), 'light' => '&#9728;&#65039; ' . __('Light', 'gsm-ai-vortex-chatbox'), 'auto' => '&#128421;&#65039; ' . __('Auto', 'gsm-ai-vortex-chatbox')] as $mode => $label): ?>
				<button type="button" data-mode="<?php echo esc_attr($mode); ?>" aria-pressed="<?php echo $choice['mode'] === $mode ? 'true' : 'false'; ?>"><?php echo wp_kses_post($label); ?></button>
			<?php endforeach; ?>
		</div>
		<?php if (!$onSettings && current_user_can('manage_options')): ?>
			<p class="gsm-vtx-theme-title"><?php esc_html_e('Menu place (all users)', 'gsm-ai-vortex-chatbox'); ?></p>
			<div class="gsm-vtx-mode-seg gsm-vtx-menu-seg" role="group">
				<?php foreach (gsmVtxMenuPlaces() as $place => $info): ?>
					<button type="button" data-menu="<?php echo esc_attr($place); ?>" aria-pressed="<?php echo gsmVtxMenuPlace() === $place ? 'true' : 'false'; ?>"><?php echo esc_html($info[1]); ?></button>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
		<p class="gsm-vtx-theme-saved" aria-live="polite"></p>
	</div>
	</span>
	<?php
}

# theme picker behaviour - shared by the settings and statistics pages; fires "gsmvtx:theme" so the chart can recolor
function gsmVtxRenderThemeScript() {
	?>
	<?php gsmVtxAdminJs('admin-theme-picker.js', 'gsmVtxThemePicker', ['ajax' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('gsm_vtx_admin'), 'saved' => __('Saved for your account', 'gsm-ai-vortex-chatbox')]); ?>
	<?php
}

/**
 * Animated tab icons (author 2026-11-07): own SVGs instead of dashicons, so their parts can move - a light travels the
 * globe's lines, the disks light up one by one, the palette sprays drops, swords cross behind the shield, chart waves,
 * two chat bubbles talk, the star fills and empties. They move only on the active tab and on hover
 * (assets/css/admin-space.css "Animated tab icons"); nothing moves with reduced motion.
 */
function gsmVtxTabIcon($name) {
	# 3.1.48 (author: animations stay, but cheap): every moving part is its own small <svg> layer and the WHOLE layer moves
	# (transform / opacity on an element = GPU). Moving parts INSIDE one svg made Chrome lay the svg out again every frame
	# (~60 layouts per second on an idle settings page). Layers are painted in this order; static parts are layers too where
	# they must stay on top (axis of the chart, outline of the star / chat bubbles). Clipped layers sit in a span.t-clip.
	$star = 'M9 1.8L10.94 6.93 16.42 7.19 12.14 10.62 13.58 15.91 9 12.9 4.42 15.91 5.86 10.62 1.58 7.19 7.06 6.93Z';
	$bubble1 = 'M3 2.5H10.5A1.5 1.5 0 0 1 12 4V8A1.5 1.5 0 0 1 10.5 9.5H6L3.5 11.5V9.5H3A1.5 1.5 0 0 1 1.5 8V4A1.5 1.5 0 0 1 3 2.5Z';
	$bubble2 = 'M8 8.3H15A1.5 1.5 0 0 1 16.5 9.8V13.4A1.5 1.5 0 0 1 15 14.9H14.6V16.9L12.1 14.9H8A1.5 1.5 0 0 1 6.5 13.4V9.8A1.5 1.5 0 0 1 8 8.3Z';
	$disk = ['M3 3.6V7.4A6 2.2 0 0 0 15 7.4V3.6A6 2.2 0 0 1 3 3.6Z', 'M3 7.4V11.2A6 2.2 0 0 0 15 11.2V7.4A6 2.2 0 0 1 3 7.4Z', 'M3 11.2V14.6A6 2.2 0 0 0 15 14.6V11.2A6 2.2 0 0 1 3 11.2Z'];
	# [layer classes, svg content, clip ('' / 'rect' / 'star')]
	$icons = [
		'globe' => [['t-static', '<circle cx="9" cy="9" r="7.2"/><ellipse cx="9" cy="9" rx="3.2" ry="7.2"/><path d="M1.8 9H16.2"/><path d="M2.9 5.4H15.1M2.9 12.6H15.1" opacity=".55"/>', '']],
		'database' => [
			['t-disk t-k1', '<path class="t-fill" d="' . $disk[0] . '"/>', ''],
			['t-disk t-k2', '<path class="t-fill" d="' . $disk[1] . '"/>', ''],
			['t-disk t-k3', '<path class="t-fill" d="' . $disk[2] . '"/>', ''],
			['t-static', '<ellipse cx="9" cy="3.6" rx="6" ry="2.2"/><path d="M3 3.6V14.6A6 2.2 0 0 0 15 14.6V3.6M3 7.4A6 2.2 0 0 0 15 7.4M3 11.2A6 2.2 0 0 0 15 11.2"/>', ''],
		],
		'palette' => [
			['t-static', '<path d="M9 1.8C4.6 1.8 1.8 5 1.8 8.8 1.8 12.8 5 16.2 9 16.2 10.3 16.2 10.8 15.4 10.4 14.4 10 13.4 10.6 12.4 11.8 12.4H13.4C15.2 12.4 16.2 11.2 16.2 9.2 16.2 5 13 1.8 9 1.8Z"/>'
				. '<g class="t-fill"><circle cx="5.6" cy="8.8" r="1.1"/><circle cx="7.4" cy="5.3" r="1.1"/><circle cx="11" cy="4.9" r="1.1"/><circle cx="13.4" cy="8" r="1.1"/></g>', ''],
			['t-drop t-d1', '<circle class="t-fill" cx="13.4" cy="8" r="1.3"/>', ''],
			['t-drop t-d2', '<circle class="t-fill" cx="11" cy="4.9" r="1.15"/>', ''],
			['t-drop t-d3', '<circle class="t-fill" cx="7.4" cy="5.3" r="1.2"/>', ''],
			['t-drop t-d4', '<circle class="t-fill" cx="13.4" cy="8" r="1"/>', ''],
		],
		'shield' => [
			['t-swords', '<defs><mask id="gsm-vtx-tico-shield-mask"><rect x="-4" y="-4" width="26" height="26" fill="#fff"/><path d="M9 1.4L15.3 3.9V8.6C15.3 12.7 12.6 15.5 9 17 5.4 15.5 2.7 12.7 2.7 8.6V3.9Z" fill="#000"/></mask></defs>'
				. '<g mask="url(#gsm-vtx-tico-shield-mask)"><path d="M0.5 0.5L17.5 17.5M17.5 0.5L0.5 17.5"/><path d="M13.6 17.6L17.6 13.6M0.4 13.6L4.4 17.6" stroke-width="2"/></g>', ''],
			['t-shield', '<path d="M9 2.2L14.6 4.4V8.6C14.6 12.3 12.2 14.8 9 16.2 5.8 14.8 3.4 12.3 3.4 8.6V4.4Z"/><path d="M6.4 8.9L8.3 10.8L11.8 7.2"/>', ''],
		],
		'chart' => [
			['t-wave t-w1', '<path class="t-fill" d="M-13.2 10.4Q-9.9 6.4-6.6 10.4T0 10.4 6.6 10.4 13.2 10.4 19.8 10.4 26.4 10.4V16H-13.2Z" opacity=".4"/>', 'rect'],
			['t-wave t-w2', '<path d="M-13.2 8.4Q-9.9 4.8-6.6 8.4T0 8.4 6.6 8.4 13.2 8.4 19.8 8.4 26.4 8.4"/>', 'rect'],
			['t-static', '<path d="M2 2V16H16.4"/>', ''],
		],
		'chat' => [
			['t-bubble t-b1', '<path class="t-fill" d="' . $bubble1 . '"/>', ''],
			['t-bubble t-b2', '<path class="t-fill" d="' . $bubble2 . '"/>', ''],
			['t-static', '<path d="' . $bubble1 . '"/><path d="' . $bubble2 . '"/>', ''],
		],
		'star' => [
			['t-gold', '<path class="t-fill" d="M-6 1.6Q-3 0.6 0 1.6T6 1.6 12 1.6 18 1.6 24 1.6 30 1.6 36 1.6V18H-6Z"/>', 'star'],
			['t-static', '<path d="' . $star . '"/>', ''],
		],
	];
	if (!isset($icons[$name])) return '';
	$out = '';
	$open = '';
	foreach ($icons[$name] as $layer) {
		$svg = '<svg class="t-layer ' . $layer[0] . '" viewBox="0 0 18 18" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" focusable="false">' . $layer[1] . '</svg>';
		# layers with the same clip share one span
		if ($layer[2] !== $open) { if ($open !== '') $out .= '</span>'; if ($layer[2] !== '') $out .= '<span class="t-clip t-clip-' . $layer[2] . '">'; $open = $layer[2]; }
		$out .= $svg;
	}
	if ($open !== '') $out .= '</span>';
	if ($name === 'globe') $out .= '<i class="t-dot"></i>';
	return '<span class="gsm-vtx-tico gsm-vtx-tico-' . $name . '" aria-hidden="true">' . $out . '</span>';
}
