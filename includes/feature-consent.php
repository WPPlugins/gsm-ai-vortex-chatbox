<?php
/**
 * GSM Vortex - Feature "Privacy: the chat waits for consent" (2.78), off by default (author 2026-10-26: nothing is
 * saved without permission - the site's cookie / GDPR banner decides)
 * - consent given -> the chat works as always
 * - no consent -> the chat button is dimmed; a click shows the site's banner again (nothing opens, nothing is sent);
 *   when the visitor accepts, the chat starts working right away (and opens, if they clicked it)
 * - the server refuses chat messages without consent too (no AI call, nothing saved)
 * - banners: Basel theme cookie popup, Cookie Notice plugin (dFactory) - found automatically; any other banner: cookie
 *   name + accepted value + banner selector in the settings
 * - separate: "hide the chat while ... is on screen" (e.g. an age gate) - the chat must not cover such a window
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

add_action('admin_init', 'gsmVtxConsentRegisterSettings');
function gsmVtxConsentRegisterSettings() {
	register_setting('gsmVtxSettingsGroup', 'gsmVtxConsentMode', ['default' => 'off', 'sanitize_callback' => function ($v) { return in_array($v, ['off', 'auto', 'custom'], true) ? $v : 'off'; }]);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxConsentCookie', ['default' => '', 'sanitize_callback' => function ($v) { return preg_replace('/[^\w\-.*]/', '', (string)$v); }]);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxConsentValue', ['default' => '', 'sanitize_callback' => function ($v) { return mb_substr(trim(wp_strip_all_tags((string)$v)), 0, 100); }]);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxConsentBanner', ['default' => '', 'sanitize_callback' => 'gsmVtxSanitizeSearchSelector']);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxHideWhile', ['default' => '', 'sanitize_callback' => 'gsmVtxSanitizeSearchSelector']);
	# 2.82: products for adults only - marked for the AI ("adult_only" in DATABASE), the safety rule does the rest
	register_setting('gsmVtxSettingsGroup', 'gsmVtxAdultOnly', ['default' => 'none', 'sanitize_callback' => function ($v) { return in_array($v, ['none', 'all', 'cats'], true) ? $v : 'none'; }]);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxAdultCats', ['default' => [], 'sanitize_callback' => function ($v) { return array_values(array_unique(array_filter(array_map('intval', (array)$v)))); }]);
}

/**
 * Products for adults only (2.82, author: the chat never asks the age - the site's age gate did; ONLY when the visitor
 * says or shows they are under 18 the chat does not help them buy such a product). none | all (whole shop) | cats
 * (chosen product categories and their subcategories). Obvious ones (alcohol, tobacco, vapes) the AI knows by itself.
 */
function gsmVtxIsAdultProduct($productId) {
	$mode = get_option('gsmVtxAdultOnly', 'none');
	if ($mode === 'all') return true;
	if ($mode !== 'cats') return false;
	static $cats = null;
	if ($cats === null) {
		$cats = [];
		foreach ((array)get_option('gsmVtxAdultCats', []) as $id) {
			$cats[] = (int)$id;
			foreach ((array)get_term_children((int)$id, 'product_cat') as $child) if (is_int($child)) $cats[] = $child;
		}
	}
	return $cats && has_term($cats, 'product_cat', $productId);
}

/**
 * The consent rule in use: ['name' => 'Basel theme', 'cookie' => name (a trailing * = any ending), 'value' => accepted
 * value ('' = any), 'banner' => CSS selector, 'kind' => basel|cookie-notice|custom] or null (no consent needed)
 */
function gsmVtxConsentRule() {
	$mode = get_option('gsmVtxConsentMode', 'off');
	if ($mode === 'custom') {
		$cookie = (string)get_option('gsmVtxConsentCookie', '');
		return $cookie === '' ? null : ['name' => __('Custom banner', 'gsm-ai-vortex-chatbox'), 'cookie' => $cookie, 'value' => (string)get_option('gsmVtxConsentValue', ''), 'banner' => (string)get_option('gsmVtxConsentBanner', ''), 'kind' => 'custom'];
	}
	if ($mode !== 'auto') return null;
	# Cookie Notice & Compliance (dFactory) - "cookie_notice_accepted" = true / false
	if (class_exists('Cookie_Notice') || function_exists('cn_cookies_accepted')) {
		return ['name' => 'Cookie Notice', 'cookie' => 'cookie_notice_accepted', 'value' => 'true', 'banner' => '#cookie-notice', 'kind' => 'cookie-notice'];
	}
	# Basel theme cookie popup - "basel_cookies_<version>" = accepted (a new version asks again)
	if (function_exists('basel_get_opt') && basel_get_opt('cookies_info')) {
		return ['name' => 'Basel', 'cookie' => 'basel_cookies_' . sanitize_key((string)basel_get_opt('cookies_version')), 'value' => 'accepted', 'banner' => '.basel-cookies-popup', 'kind' => 'basel'];
	}
	return null;
}

# the visitor agreed (server side - the same rule the chat script uses)
function gsmVtxHasConsent($cookies = null) {
	$rule = gsmVtxConsentRule();
	if (!$rule) return true;
	foreach ((array)($cookies ?? $_COOKIE) as $name => $value) {
		$nameOk = substr($rule['cookie'], -1) === '*' ? strpos((string)$name, rtrim($rule['cookie'], '*')) === 0 : (string)$name === $rule['cookie'];
		if ($nameOk && ($rule['value'] === '' || stripos(rawurldecode((string)$value), $rule['value']) !== false)) return true;
	}
	return false;
}

function gsmVtxConsentConfig() {
	$out = [];
	$rule = gsmVtxConsentRule();
	if ($rule) $out['consent'] = ['cookie' => $rule['cookie'], 'value' => $rule['value'], 'banner' => $rule['banner'], 'kind' => $rule['kind']];
	$hide = trim((string)get_option('gsmVtxHideWhile', ''));
	if ($hide !== '') $out['hideWhile'] = $hide;
	return $out;
}
