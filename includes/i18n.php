<?php
/**
 * GSM Vortex - multilingual sites (3.1.34, author: "compatible with translating, not features for one plugin").
 *
 * Works with any translation plugin that speaks the shared multilingual filter API of WordPress (the wpml_* filters:
 * WPML, Polylang through its compatibility layer, and others). Without such a plugin every function here is a no-op
 * and the plugin behaves exactly as before.
 * - The chat's AJAX address carries the language of the page (?lang=xx): translation plugins switch to it before the
 *   plugin runs, so the search, the links, the prices and the texts follow the page the customer is on.
 * - Vortex queries let the translation plugin filter by language (get_posts() suppresses filters by default).
 * - The customer texts the owner writes (chat title, welcome, suggestions, button and form texts...) are registered as
 *   translatable strings (domain "GSM Vortex") and shown translated on the site and in the customer's chat AJAX; the
 *   admin always sees and edits the original.
 */
if (!defined('ABSPATH')) exit;

define('GSM_VTX_STRING_DOMAIN', 'GSM Vortex');

/** Language code of the current request from the translation plugin ("en", "sr", "pt-br"), '' = not a multilingual site. */
function gsmVtxLangCode() {
	$lang = apply_filters('wpml_current_language', null);
	// 'all' = WPML's "all languages" mode, not a language
	return (is_string($lang) && strtolower($lang) !== 'all' && preg_match('/^[a-z]{2,3}(?:[-_][a-z0-9]{2,8})?$/i', $lang)) ? $lang : '';
}

/** get_posts() arguments that let the translation plugin keep only the current language. */
function gsmVtxLangArgs(array $args) {
	if (gsmVtxLangCode() !== '') $args['suppress_filters'] = false;
	return $args;
}

/** get_posts() for everything the chat searches - the current language only on a multilingual site. */
function gsmVtxGetPosts(array $args) {
	return get_posts(gsmVtxLangArgs($args));
}

/**
 * A post / term the chat may use in the current language: it is in this language, or it has no version in this
 * language (then the original is better than nothing), or the site is not multilingual.
 * $type: post type ("product", "page") or taxonomy ("product_cat").
 */
function gsmVtxInLang($id, $type) {
	$lang = gsmVtxLangCode();
	if ($lang === '') return true;
	$inLang = apply_filters('wpml_object_id', (int)$id, (string)$type, false, $lang);
	return !$inLang || (int)$inLang === (int)$id;
}

/** AJAX address of the customer chat - with the page language on a multilingual site. */
function gsmVtxFrontAjaxUrl() {
	$url = admin_url('admin-ajax.php');
	$lang = gsmVtxLangCode();
	return $lang !== '' ? add_query_arg('lang', rawurlencode($lang), $url) : $url;
}

/** Options with texts the customer sees (written by the owner) - translatable strings. */
function gsmVtxCustomerTextOptions() {
	$own = ['gsmVtxChatTitle', 'gsmVtxWelcomeMsg', 'gsmVtxAtcBtnLabel', 'gsmVtxAtcSuccessMsg', 'gsmVtxSuggestions', 'gsmVtxErrorMsg', 'gsmVtxWaitWords',
		// 3.1.55: the chat window's own texts and the visitor-facing notes (they were missing - WPML never saw them)
		'gsmVtxInputPlaceholder', 'gsmVtxSendBtnText', 'gsmVtxClrChatText', 'gsmVtxMinimizeChat', 'gsmVtxExpandChat', 'gsmVtxHourlyRateMsg', 'gsmVtxTalkHours'];
	return array_values(array_unique(array_merge($own, function_exists('gsmVtxTexts') ? array_keys(gsmVtxTexts()) : [])));
}

/** A request the customer makes: a site page, or the chat's own AJAX (actions "gsmVtx*"; the admin ones are "gsm_vtx_*"). */
function gsmVtxIsCustomerRequest() {
	if (!is_admin()) return true;
	if (!wp_doing_ajax()) return false;
	$action = isset($_REQUEST['action']) ? sanitize_key(wp_unslash($_REQUEST['action'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only reads which action runs
	return strpos($action, 'gsmvtx') === 0 && strpos($action, 'gsm_vtx_') !== 0;
}

# translated texts for the customer: one filter per option, so every place that reads them gets the translation
add_action('init', 'gsmVtxAddTextFilters', 20);
function gsmVtxAddTextFilters() {
	if (gsmVtxLangCode() === '' || !gsmVtxIsCustomerRequest()) return;
	foreach (gsmVtxCustomerTextOptions() as $option) {
		add_filter('option_' . $option, function ($value) use ($option) {
			if (!is_string($value) || trim($value) === '') return $value;
			return (string)apply_filters('wpml_translate_single_string', $value, GSM_VTX_STRING_DOMAIN, $option);
		});
	}
}

/** Registers one text as a translatable string (no-op without a translation plugin). */
function gsmVtxRegisterText($option, $value) {
	if (!is_string($value) || trim($value) === '' || !in_array($option, gsmVtxCustomerTextOptions(), true)) return;
	# the owner writes in the site's main language: say so, or the translation plugin may take its own default (WPML: English)
	$source = apply_filters('wpml_default_language', null);
	do_action('wpml_register_single_string', GSM_VTX_STRING_DOMAIN, $option, $value, false, is_string($source) ? $source : '');
}
add_action('added_option', function ($option, $value) { gsmVtxRegisterText($option, $value); }, 10, 2);
add_action('updated_option', function ($option, $old, $value) { gsmVtxRegisterText($option, $value); }, 10, 3);

# the texts written before the translation plugin (or before 3.1.34): registered once, again only when they change
add_action('admin_init', function () {
	if (gsmVtxLangCode() === '') return;
	$texts = [];
	foreach (gsmVtxCustomerTextOptions() as $option) {
		$value = get_option($option, '');
		if (is_string($value) && trim($value) !== '') $texts[$option] = $value;
	}
	$hash = md5('3|' . wp_json_encode($texts)); // 2: registered with the source language; 3: 3.1.55 more texts
	if (get_option('gsmVtxStringsRegistered', '') === $hash) return;
	foreach ($texts as $option => $value) gsmVtxRegisterText($option, $value);
	update_option('gsmVtxStringsRegistered', $hash, false);
});
