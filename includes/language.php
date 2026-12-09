<?php
/**
 * GSM Vortex - plugin language (2.98, author 2026-11-11).
 *
 * ONE choice ("Plugin language") for everything the plugin says to the shop owner: the whole admin, the wizards, every
 * email to the shop (reports, inquiry, waiting list for the seller, end of trial) and the GSM Vortex account (connect).
 * What CUSTOMERS see keeps the site language: chat texts, chat AJAX answers, the "back in stock" email to the customer.
 *
 * Languages = English + every translation in languages/ (one .po per language from gsm-ai-vortex-chatbox.pot; the
 * .mo / .l10n.php are generated) - a new language shows up in the choice by itself.
 */

if (!defined('ABSPATH')) exit;

const GSM_VTX_TEXT_DOMAIN = 'gsm-ai-vortex-chatbox';

/** 3.1.57: WordPress locales the Translations card offers: [locale => [English name, native name]]. */
function gsmVtxLocaleNames() {
	return [
		'en_US' => ['English', 'English'], 'sr_RS' => ['Serbian', 'Srpski (latinica)'], 'hr' => ['Croatian', 'Hrvatski'],
		'bs_BA' => ['Bosnian', 'Bosanski'], 'sl_SI' => ['Slovenian', 'Slovenščina'], 'mk_MK' => ['Macedonian', 'Македонски'],
		'sq' => ['Albanian', 'Shqip'], 'de_DE' => ['German', 'Deutsch'], 'de_AT' => ['German (Austria)', 'Deutsch (Österreich)'],
		'de_CH' => ['German (Switzerland)', 'Deutsch (Schweiz)'], 'fr_FR' => ['French', 'Français'], 'it_IT' => ['Italian', 'Italiano'],
		'es_ES' => ['Spanish', 'Español'], 'pt_PT' => ['Portuguese', 'Português'], 'pt_BR' => ['Portuguese (Brazil)', 'Português do Brasil'],
		'nl_NL' => ['Dutch', 'Nederlands'], 'hu_HU' => ['Hungarian', 'Magyar'], 'ro_RO' => ['Romanian', 'Română'],
		'bg_BG' => ['Bulgarian', 'Български'], 'el' => ['Greek', 'Ελληνικά'], 'pl_PL' => ['Polish', 'Polski'], 'cs_CZ' => ['Czech', 'Čeština'],
		'sk_SK' => ['Slovak', 'Slovenčina'], 'ru_RU' => ['Russian', 'Русский'], 'uk' => ['Ukrainian', 'Українська'],
		'tr_TR' => ['Turkish', 'Türkçe'], 'sv_SE' => ['Swedish', 'Svenska'], 'da_DK' => ['Danish', 'Dansk'], 'nb_NO' => ['Norwegian', 'Norsk bokmål'],
		'fi' => ['Finnish', 'Suomi'], 'et' => ['Estonian', 'Eesti'], 'lv' => ['Latvian', 'Latviešu'], 'lt_LT' => ['Lithuanian', 'Lietuvių'],
		'en_GB' => ['English (UK)', 'English (UK)'], 'ar' => ['Arabic', 'العربية'], 'he_IL' => ['Hebrew', 'עברית'],
		'ja' => ['Japanese', '日本語'], 'zh_CN' => ['Chinese (Simplified)', '简体中文'], 'ko_KR' => ['Korean', '한국어'],
	];
}

/** ['en_US' => 'English', 'sr_RS' => 'Srpski (latinica)', ...] - English + every compiled translation. */
function gsmVtxLanguages() {
	static $out = null;
	if ($out !== null) return $out;
	$names = array_map(function ($n) { return $n[1]; }, gsmVtxLocaleNames()); // 3.1.57: native names (AI translations too)
	$found = ['en_US' => 'English'];
	// bundled files + language packs from translate.wordpress.org
	foreach (array_merge((array)glob(GSM_VTX_DIR . '/languages/' . GSM_VTX_TEXT_DOMAIN . '-*.mo'), (array)glob(WP_LANG_DIR . '/plugins/' . GSM_VTX_TEXT_DOMAIN . '-*.mo')) as $file) {
		$locale = substr(basename($file, '.mo'), strlen(GSM_VTX_TEXT_DOMAIN . '-'));
		if (preg_match('/^[a-z]{2,3}(_[A-Z]{2})?$/', $locale)) $found[$locale] = $names[$locale] ?? $locale;
	}
	return $out = $found;
}

/** The plugin language: the owner's choice, else English (author 2026-11-11: English by default, also on Serbian sites). */
function gsmVtxLang() {
	$own = (string)get_option('gsmVtxLanguage', '');
	return isset(gsmVtxLanguages()[$own]) ? $own : 'en_US';
}

/** "sr" / "en" - for the GSM Vortex account (hub knows en + sr). */
function gsmVtxLangShort() {
	return strtok(gsmVtxLang(), '_') === 'sr' ? 'sr' : 'en';
}

/**
 * A request the shop owner makes: wp-admin pages, admin AJAX of this plugin (actions "gsm_vtx_*" - the customer chat
 * actions are "gsmVtx*"), cron, WP-CLI. Everything else is a customer on the site -> site language.
 */
function gsmVtxOwnerRequest() {
	if (wp_doing_cron() || (defined('WP_CLI') && WP_CLI)) return true;
	if (!is_admin()) return false;
	if (!wp_doing_ajax()) return true;
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only reads which action runs (to pick a language), nothing is changed here
	$action = isset($_REQUEST['action']) ? sanitize_text_field(wp_unslash($_REQUEST['action'])) : ''; // not sanitize_key: it lowercases (gsmVtx* vs gsm_vtx_*)
	return strpos($action, 'gsm_vtx_') === 0;
}

# which translation of THIS plugin is loaded: forced (an email in its language) > a switched locale > owner > site
add_filter('plugin_locale', function ($locale, $domain) {
	if ($domain !== GSM_VTX_TEXT_DOMAIN) return $locale;
	if (!empty($GLOBALS['gsmVtxForcedLocale'])) return $GLOBALS['gsmVtxForcedLocale'];
	// 3.0.1: the owner always gets the plugin language. Admin AJAX runs switched to the SITE language (seen on
	// urosevesprave.rs: Test connection answered in Serbian with an English plugin language); our own switches for
	// customer emails go through gsmVtxInLocale() = the forced locale above.
	if (gsmVtxOwnerRequest()) return gsmVtxLang();
	return $locale;
}, 10, 2);

/**
 * Loads this plugin's translation in the language picked above, right now. Since WordPress 6.7 load_plugin_textdomain()
 * only registers the folder and the texts load "just in time" in the USER's profile language (determine_locale()) -
 * without the plugin_locale filter - so the plugin language would be ignored for an admin whose profile is English.
 */
function gsmVtxLoadTextdomain() {
	$locale = apply_filters('plugin_locale', determine_locale(), GSM_VTX_TEXT_DOMAIN);
	if ($locale === 'en_US') {
		// English = the texts in the code. Not "reloadable": WordPress would otherwise load the site language just in time
		unload_textdomain(GSM_VTX_TEXT_DOMAIN, false);
		return;
	}
	unload_textdomain(GSM_VTX_TEXT_DOMAIN, true);
	// WordPress 6.5+ keeps translations per locale and looks them up under the CURRENT one (the user's) - so the file of
	// the plugin language is loaded under that locale, otherwise an English admin profile would never see it
	// bundled file first, else the language pack from translate.wordpress.org (wp-content/languages/plugins)
	$file = GSM_VTX_DIR . '/languages/' . GSM_VTX_TEXT_DOMAIN . '-' . $locale . '.mo';
	if (!file_exists($file) && !file_exists(substr($file, 0, -3) . '.l10n.php')) $file = WP_LANG_DIR . '/plugins/' . GSM_VTX_TEXT_DOMAIN . '-' . $locale . '.mo';
	load_textdomain(GSM_VTX_TEXT_DOMAIN, $file, determine_locale());
}
add_action('init', 'gsmVtxLoadTextdomain', 11); // 3.1.3: no load_plugin_textdomain() (wp.org review) - WordPress loads translations just in time
# switch_to_locale() / restore_previous_locale() (e.g. the chat texts preview in the site language) unload every
# translation and WordPress loads it again in the USER's language - load ours again in the right one each time
add_action('change_locale', 'gsmVtxLoadTextdomain', 99);

/**
 * Runs $fn with this plugin's texts (and WordPress dates) in $locale, then puts everything back. Always reloads the
 * plugin translation: switch_to_locale() does nothing when the site is already in $locale, but the plugin may be in the
 * owner's language at that moment (cron sending a customer email, an English site with a Serbian plugin language).
 */
function gsmVtxInLocale($locale, callable $fn) {
	$prev = $GLOBALS['gsmVtxForcedLocale'] ?? null;
	$GLOBALS['gsmVtxForcedLocale'] = $locale;
	$switched = switch_to_locale($locale);
	gsmVtxLoadTextdomain();
	try {
		return $fn();
	} finally {
		if ($switched) restore_previous_locale();
		$GLOBALS['gsmVtxForcedLocale'] = $prev;
		gsmVtxLoadTextdomain();
	}
}

# the choice is saved at once by the language picker (AJAX below) - NOT in the settings form group: options.php empties
# every option of the group that is missing from the form

# language picker in a wizard / the connect screen: saved at once, then the page reloads in that language
add_action('wp_ajax_gsm_vtx_set_language', function () {
	check_ajax_referer('gsm_vtx_set_language', 'nonce');
	if (!current_user_can('manage_options')) wp_send_json_error();
	$lang = sanitize_text_field(wp_unslash($_POST['lang'] ?? ''));
	if (!isset(gsmVtxLanguages()[$lang])) wp_send_json_error();
	update_option('gsmVtxLanguage', $lang, false);
	wp_send_json_success();
});

/** <select> with the plugin languages; class gsm-vtx-lang-pick = saved at once by AJAX + reload (wizards, connect). */
function gsmVtxLanguagePickerHtml($instant = true) {
	$h = '<label class="gsm-vtx-lang"><span class="dashicons dashicons-translation" aria-hidden="true"></span>'
		. '<span class="screen-reader-text">' . esc_html__('Plugin language', 'gsm-ai-vortex-chatbox') . '</span>'
		. '<select ' . ($instant ? 'class="gsm-vtx-lang-pick" data-nonce="' . esc_attr(wp_create_nonce('gsm_vtx_set_language')) . '"' : 'name="gsmVtxLanguage"') . '>';
	foreach (gsmVtxLanguages() as $code => $name) $h .= '<option value="' . esc_attr($code) . '"' . selected($code, gsmVtxLang(), false) . '>' . esc_html($name) . '</option>';
	return $h . '</select></label>';
}

add_action('admin_footer', function () {
	if (!function_exists('gsmVtxIsPluginScreen') || !gsmVtxIsPluginScreen()) return;
	gsmVtxAdminJs('admin-language.js');
});
