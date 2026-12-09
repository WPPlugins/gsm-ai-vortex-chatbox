<?php
/**
 * GSM Vortex - languages of the site and of the customer chat (3.1.35, author 2026-11-16).
 *
 * The owner defines them; the plugin only suggests (the WordPress language is often wrong - many Serbian shops keep
 * WordPress in English; the visitor's browser / phone language is not used - Serbs on Android often run Croatian).
 * - Site languages: the main language + translations. Suggested from a translation plugin (WPML / Polylang through the
 *   shared wpml_* API, TranslatePress, Weglot), otherwise from WordPress. Used for the search words (the AI looks for
 *   "kavijar", not "caviar", when the products are in Serbian).
 * - Customer languages: 1-5, in order. The chat answers ONLY in these (author: like a seller who speaks his languages -
 *   a Croatian customer gets the answer in Serbian; asking "answer in Croatian" is a sensitive topic): the customer's
 *   language when it is on the list, a close language from the list (Croatian / Macedonian ->
 *   Serbian), otherwise English when it is on the list, otherwise the first one.
 */
if (!defined('ABSPATH')) exit;

/** code => [English name (also what the AI calls it), native name, flag] */
function gsmVtxLangCatalog() {
	static $c = null;
	if ($c !== null) return $c;
	return $c = [
		'sr' => ['Serbian', 'Srpski', '🇷🇸'], 'hr' => ['Croatian', 'Hrvatski', '🇭🇷'],
		'mk' => ['Macedonian', 'Македонски', '🇲🇰'], 'sl' => ['Slovenian', 'Slovenščina', '🇸🇮'],
		'sq' => ['Albanian', 'Shqip', '🇦🇱'], 'en' => ['English', 'English', '🇬🇧'], 'de' => ['German', 'Deutsch', '🇩🇪'],
		'fr' => ['French', 'Français', '🇫🇷'], 'it' => ['Italian', 'Italiano', '🇮🇹'], 'es' => ['Spanish', 'Español', '🇪🇸'],
		'pt' => ['Portuguese', 'Português', '🇵🇹'], 'nl' => ['Dutch', 'Nederlands', '🇳🇱'], 'ru' => ['Russian', 'Русский', '🇷🇺'],
		'uk' => ['Ukrainian', 'Українська', '🇺🇦'], 'pl' => ['Polish', 'Polski', '🇵🇱'], 'cs' => ['Czech', 'Čeština', '🇨🇿'],
		'sk' => ['Slovak', 'Slovenčina', '🇸🇰'], 'hu' => ['Hungarian', 'Magyar', '🇭🇺'], 'ro' => ['Romanian', 'Română', '🇷🇴'],
		'bg' => ['Bulgarian', 'Български', '🇧🇬'], 'el' => ['Greek', 'Ελληνικά', '🇬🇷'], 'tr' => ['Turkish', 'Türkçe', '🇹🇷'],
		'sv' => ['Swedish', 'Svenska', '🇸🇪'], 'da' => ['Danish', 'Dansk', '🇩🇰'], 'nb' => ['Norwegian', 'Norsk', '🇳🇴'],
		'fi' => ['Finnish', 'Suomi', '🇫🇮'], 'et' => ['Estonian', 'Eesti', '🇪🇪'], 'lv' => ['Latvian', 'Latviešu', '🇱🇻'],
		'lt' => ['Lithuanian', 'Lietuvių', '🇱🇹'], 'zh' => ['Chinese', '中文', '🇨🇳'], 'ja' => ['Japanese', '日本語', '🇯🇵'],
		'ko' => ['Korean', '한국어', '🇰🇷'], 'ar' => ['Arabic', 'العربية', '🇸🇦'], 'he' => ['Hebrew', 'עברית', '🇮🇱'],
		'hi' => ['Hindi', 'हिन्दी', '🇮🇳'], 'vi' => ['Vietnamese', 'Tiếng Việt', '🇻🇳'], 'id' => ['Indonesian', 'Bahasa Indonesia', '🇮🇩'],
		'th' => ['Thai', 'ไทย', '🇹🇭'], 'fa' => ['Persian', 'فارسی', '🇮🇷'],
	];
}

/** Languages a speaker of the other one understands (the chat answers in the one on the list). */
function gsmVtxLangCloseGroups() {
	return [['sr', 'hr', 'mk'], ['cs', 'sk'], ['sv', 'da', 'nb'], ['ru', 'uk']];
}

/**
 * 3.1.40: languages a READER of one of them understands without a translation (the owner reading a customer's message;
 * wider than the chat's close languages: a Serbian owner reads Slovenian too - author 2026-11-17).
 */
function gsmVtxLangReadGroups() {
	return [['sr', 'hr', 'mk', 'sl'], ['cs', 'sk'], ['sv', 'da', 'nb'], ['ru', 'uk']];
}

/** Extra languages the owner reads (panel "Languages you can read as admin"), catalog codes. */
function gsmVtxReadLanguages() {
	return gsmVtxLangCodes(get_option('gsmVtxReadLanguages', []), 8);
}

/** Languages counted by themselves for $to (the email language): it, the site languages, the close ones. */
function gsmVtxOwnerReadsAuto($to) {
	$site = gsmVtxSiteLanguages();
	$base = array_values(array_unique(array_filter(array_merge([$to, $site['main']], $site['more']))));
	$out = $base;
	foreach (gsmVtxLangReadGroups() as $g) if (array_intersect($g, $base)) $out = array_merge($out, $g);
	return array_values(array_unique($out));
}

/**
 * 3.1.40 (author 2026-11-17, "razmišljaj generalnije" - more admin / email languages will come): every language the
 * owner reads when the email is in $to - a customer's message in one of them needs no translation (and no AI call).
 */
function gsmVtxOwnerReads($to) {
	$extra = gsmVtxReadLanguages();
	$out = array_merge(gsmVtxOwnerReadsAuto($to), $extra);
	foreach (gsmVtxLangReadGroups() as $g) if (array_intersect($g, $extra)) $out = array_merge($out, $g);
	return array_values(array_unique($out));
}

/** "sr_RS" / "sr-Latn" / "pt_BR" / "no" -> catalog code, '' when unknown. */
function gsmVtxLangFromLocale($locale) {
	$locale = strtolower(trim((string)$locale));
	if ($locale === '') return '';
	$code = preg_split('/[_-]/', $locale)[0];
	# author 2026-11-16: no Bosnian / Montenegrin in this plugin - the same language as Serbian (like US / UK English)
	if ($code === 'bs' || $code === 'cnr') $code = 'sr';
	if ($code === 'no' || $code === 'nn') $code = 'nb';
	return isset(gsmVtxLangCatalog()[$code]) ? $code : '';
}

/** English language name (what the AI reports, e.g. "Serbian", "Serbo-Croatian") -> catalog code, '' when unknown. */
function gsmVtxLangFromName($name) {
	$name = strtolower(trim((string)$name));
	if ($name === '') return '';
	if (strpos($name, 'serbo') === 0 || strpos($name, 'bosnian') === 0 || strpos($name, 'montenegrin') === 0) return 'sr'; // author: Serbian
	foreach (gsmVtxLangCatalog() as $code => $l) if (strpos($name, strtolower($l[0])) === 0) return $code;
	return '';
}

function gsmVtxLangName($code) { $c = gsmVtxLangCatalog(); return isset($c[$code]) ? $c[$code][0] : ''; }

/** Valid, unique catalog codes, at most $max. */
function gsmVtxLangCodes($codes, $max = 8) {
	$out = [];
	foreach ((array)$codes as $code) {
		$code = sanitize_key((string)$code);
		if (isset(gsmVtxLangCatalog()[$code]) && !in_array($code, $out, true)) $out[] = $code;
	}
	return array_slice($out, 0, $max);
}

/** The site languages a translation plugin (or WordPress) reports: ['main' => 'sr', 'more' => ['en'], 'source' => 'WPML']. */
function gsmVtxSiteLanguagesDetected() {
	$main = ''; $all = []; $source = 'WordPress';
	$active = apply_filters('wpml_active_languages', null, ['skip_missing' => 0]);
	if (is_array($active) && $active) {
		foreach ($active as $code => $l) $all[] = gsmVtxLangFromLocale(is_array($l) ? ($l['default_locale'] ?? $l['code'] ?? $code) : $code);
		$main = gsmVtxLangFromLocale((string)apply_filters('wpml_default_language', ''));
		$source = defined('ICL_SITEPRESS_VERSION') ? 'WPML' : (function_exists('pll_languages_list') ? 'Polylang' : __('translation plugin', 'gsm-ai-vortex-chatbox'));
	} elseif (function_exists('pll_languages_list')) {
		foreach ((array)pll_languages_list(['fields' => 'locale']) as $l) $all[] = gsmVtxLangFromLocale($l);
		$main = function_exists('pll_default_language') ? gsmVtxLangFromLocale((string)pll_default_language('locale')) : '';
		$source = 'Polylang';
	} elseif (is_array($trp = get_option('trp_settings')) && !empty($trp['translation-languages'])) {
		foreach ((array)$trp['translation-languages'] as $l) $all[] = gsmVtxLangFromLocale($l);
		$main = gsmVtxLangFromLocale((string)($trp['default-language'] ?? ''));
		$source = 'TranslatePress';
	} elseif (function_exists('weglot_get_original_language')) {
		$main = gsmVtxLangFromLocale((string)weglot_get_original_language());
		$all[] = $main;
		if (function_exists('weglot_get_destination_languages')) foreach ((array)weglot_get_destination_languages() as $l) $all[] = gsmVtxLangFromLocale(is_array($l) ? ($l['language_to'] ?? '') : $l);
		$source = 'Weglot';
	}
	if ($main === '') $main = gsmVtxLangFromLocale(get_locale()) ?: 'en';
	$all = gsmVtxLangCodes(array_merge([$main], $all));
	return ['main' => $main, 'more' => array_values(array_diff($all, [$main])), 'source' => $source];
}

/** The site languages: what the owner saved, else the suggestion. */
function gsmVtxSiteLanguages() {
	$saved = get_option('gsmVtxSiteLanguages', null);
	if (is_array($saved) && !empty($saved['main']) && isset(gsmVtxLangCatalog()[$saved['main']])) {
		return ['main' => $saved['main'], 'more' => array_values(array_diff(gsmVtxLangCodes($saved['more'] ?? []), [$saved['main']])), 'source' => 'saved'];
	}
	return gsmVtxSiteLanguagesDetected();
}

/** 3.1.59 (author 2026-12-02): Serbian answers in ekavian (default) or ijekavian - the brain applies it to Serbian only. */
function gsmVtxSerbianVariant() {
	return get_option('gsmVtxSerbianVariant', 'ekavian') === 'ijekavian' ? 'ijekavian' : 'ekavian';
}

/** The languages the chat speaks with customers, in order: what the owner saved, else the site languages + English. */
function gsmVtxCustomerLanguages() {
	$saved = gsmVtxLangCodes(get_option('gsmVtxCustomerLanguages', []), 5);
	if ($saved) return $saved;
	$site = gsmVtxSiteLanguages();
	return gsmVtxLangCodes(array_merge([$site['main']], $site['more'], ['en']), 5);
}

/**
 * The language the chat answers in, from the language of the customer's last message (English name from the AI):
 * on the list -> that one; a close language on the list -> that one; otherwise English when listed, else the first.
 * '' when the AI did not tell the language (the brain then gets only the list).
 */
function gsmVtxReplyLanguage($detected) {
	$list = gsmVtxCustomerLanguages();
	$code = gsmVtxLangFromName($detected);
	if ($code === '') return '';
	if (in_array($code, $list, true)) return gsmVtxLangName($code);
	foreach (gsmVtxLangCloseGroups() as $group) {
		if (!in_array($code, $group, true)) continue;
		foreach ($list as $l) if (in_array($l, $group, true)) return gsmVtxLangName($l);
	}
	return gsmVtxLangName(in_array('en', $list, true) ? 'en' : $list[0]);
}

/** English names of the customer languages, in order (for the brain). */
function gsmVtxCustomerLanguageNames() {
	return array_values(array_map('gsmVtxLangName', gsmVtxCustomerLanguages()));
}

/** The language the products / pages are written in, for the search words: the page language on a multilingual site, else the main one. */
function gsmVtxShopLanguageName() {
	$page = function_exists('gsmVtxLangCode') ? gsmVtxLangFromLocale(gsmVtxLangCode()) : '';
	$site = gsmVtxSiteLanguages();
	return gsmVtxLangName($page !== '' && ($page === $site['main'] || in_array($page, $site['more'], true)) ? $page : $site['main']);
}

/** Saved form of the site languages: ['main' => code, 'more' => [codes]] or null (nothing valid). */
function gsmVtxSanitizeSiteLanguages($v) {
	$v = is_array($v) ? $v : [];
	$main = gsmVtxLangCodes([$v['main'] ?? ''], 1)[0] ?? '';
	return $main === '' ? null : ['main' => $main, 'more' => array_values(array_diff(gsmVtxLangCodes($v['more'] ?? []), [$main]))];
}

/*
 * 3.1.36 (author: "sva podešavanja za jezike drži na jednom mestu, gore desno gde je jezik admina"): the languages are
 * saved by the panel's own button (AJAX), not in the settings form any more (the form saved the suggestion as soon as
 * the owner pressed Save anywhere - "saving without changes keeps every option" failed).
 */
add_action('wp_ajax_gsm_vtx_save_languages', function () {
	check_ajax_referer('gsm_vtx_languages', 'nonce');
	if (!current_user_can('manage_options')) wp_send_json_error();
	// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every code goes through gsmVtxLangCodes() (catalog keys only)
	$site = gsmVtxSanitizeSiteLanguages(isset($_POST['site']) ? wp_unslash($_POST['site']) : []);
	$customer = gsmVtxLangCodes(isset($_POST['customer']) ? (array)wp_unslash($_POST['customer']) : [], 5);
	// phpcs:enable
	$lang = sanitize_text_field(wp_unslash($_POST['lang'] ?? ''));
	if (!$site || !$customer) wp_send_json_error();
	update_option('gsmVtxSiteLanguages', $site, false);
	update_option('gsmVtxCustomerLanguages', $customer, false);
	update_option('gsmVtxSerbianVariant', sanitize_key(wp_unslash($_POST['sr_variant'] ?? '')) === 'ijekavian' ? 'ijekavian' : 'ekavian', false); // 3.1.59
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every code goes through gsmVtxLangCodes() (catalog keys only)
	update_option('gsmVtxReadLanguages', gsmVtxLangCodes(isset($_POST['read']) ? (array)wp_unslash($_POST['read']) : [], 8), false); // 3.1.40, may be empty
	$reload = false;
	if ($lang !== '' && isset(gsmVtxLanguages()[$lang]) && $lang !== gsmVtxLang()) { update_option('gsmVtxLanguage', $lang, false); $reload = true; }
	wp_send_json_success(['reload' => $reload]);
});

/** Sort key of a language name in Latin letters: "Български" -> "bulgarski", "Ελληνικά" -> "ellenika". */
function gsmVtxLangSortKey($name) {
	$name = (string)$name;
	if (function_exists('transliterator_transliterate')) {
		$latin = transliterator_transliterate('Any-Latin; Latin-ASCII', $name);
		if (is_string($latin) && $latin !== '') $name = $latin;
	} else {
		# no intl extension (some shared hosting): Cyrillic by hand, the rest as it is
		$name = strtr($name, ['А'=>'A','Б'=>'B','В'=>'V','Г'=>'G','Д'=>'D','Ђ'=>'Dj','Е'=>'E','Ж'=>'Z','З'=>'Z','И'=>'I','Ј'=>'J','К'=>'K','Л'=>'L','Љ'=>'Lj','М'=>'M','Н'=>'N','Њ'=>'Nj','О'=>'O','П'=>'P','Р'=>'R','С'=>'S','Т'=>'T','Ћ'=>'C','У'=>'U','Ф'=>'F','Х'=>'H','Ц'=>'C','Ч'=>'C','Џ'=>'Dz','Ш'=>'S','Ѓ'=>'G','Ќ'=>'K','Ѕ'=>'Dz','Й'=>'J','Щ'=>'S','Ъ'=>'A','Ь'=>'','Ю'=>'Ju','Я'=>'Ja','Ы'=>'Y','Э'=>'E','Ё'=>'E','Є'=>'Je','І'=>'I','Ї'=>'Ji','Ґ'=>'G']);
		$name = remove_accents($name);
	}
	return strtolower(preg_replace('/[^A-Za-z]/', '', $name));
}

/** One chip list: $name = form field, $codes in order, $main = code with the star (site list) or null. */
function gsmVtxLangChipsHtml($name, $codes, $main, $max, $label, $min = 1) {
	$cat = gsmVtxLangCatalog();
	$h = '<div class="gsm-vtx-lchips" data-name="' . esc_attr($name) . '" data-max="' . (int)$max . '" data-min="' . (int)$min . '"' . ($main !== null ? ' data-main="1"' : '') . ' role="group" aria-label="' . esc_attr($label) . '"><ul class="gsm-vtx-lchips-list">';
	foreach ($codes as $code) {
		$isMain = $main !== null && $code === $main;
		$h .= '<li class="gsm-vtx-lchip' . ($isMain ? ' is-main' : '') . '" draggable="true" data-code="' . esc_attr($code) . '">'
			. '<span class="gsm-vtx-lchip-grip" aria-hidden="true">⋮⋮</span><span class="gsm-vtx-lchip-flag" aria-hidden="true">' . esc_html($cat[$code][2]) . '</span>'
			. '<span class="gsm-vtx-lchip-name">' . esc_html($cat[$code][1]) . '</span>'
			. ($main !== null ? '<button type="button" class="gsm-vtx-lchip-star" aria-pressed="' . ($isMain ? 'true' : 'false') . '" title="' . esc_attr__('Main language of the site', 'gsm-ai-vortex-chatbox') . '">★</button>' : '')
			. '<button type="button" class="gsm-vtx-lchip-x" aria-label="' . esc_attr(sprintf(/* translators: %s: language name */ __('Remove %s', 'gsm-ai-vortex-chatbox'), $cat[$code][1])) . '">×</button>'
			. ($main !== null && $isMain ? '<input type="hidden" name="' . esc_attr($name) . '[main]" value="' . esc_attr($code) . '">' : '')
			. '<input type="hidden" name="' . esc_attr($name) . ($main !== null ? '[more][]' : '[]') . '" value="' . esc_attr($code) . '"></li>';
	}
	$h .= '</ul><label class="gsm-vtx-lchips-add"><span class="screen-reader-text">' . esc_html__('Add a language', 'gsm-ai-vortex-chatbox') . '</span><select><option value="">+ ' . esc_html__('Add a language', 'gsm-ai-vortex-chatbox') . '</option>';
	# alphabetical (author 2026-11-16): Latin, Cyrillic and Greek names read in Latin letters (Български under B, not
	# after Z); other scripts (中文, 日本語, العربية...) by the English name shown next to them (Chinese under C)
	$sorted = $cat;
	$key = function ($l) { return preg_match('/[\p{Latin}\p{Cyrillic}\p{Greek}]/u', $l[1]) ? gsmVtxLangSortKey($l[1]) : gsmVtxLangSortKey($l[0]); };
	uasort($sorted, function ($a, $b) use ($key) { return strcmp($key($a), $key($b)); });
	foreach ($sorted as $code => $l) $h .= '<option value="' . esc_attr($code) . '" data-flag="' . esc_attr($l[2]) . '" data-native="' . esc_attr($l[1]) . '"' . (in_array($code, $codes, true) ? ' hidden disabled' : '') . '>' . esc_html($l[2] . ' ' . $l[1] . ($l[1] !== $l[0] ? ' - ' . $l[0] : '')) . '</option>';
	return $h . '</select></label></div>';
}

/**
 * "Languages" panel in the top right corner of every plugin page (3.1.36, replaces the 3.1.35 settings card): the plugin
 * language, the site languages and the customer languages in one place,.
 */
function gsmVtxLanguagesPanelHtml($inline = false) {
	$site = gsmVtxSiteLanguages();
	$detected = gsmVtxSiteLanguagesDetected();
	$customer = gsmVtxCustomerLanguages();
	$cat = gsmVtxLangCatalog();
	$own = gsmVtxOwnerLangCode();
	ob_start();
	?>
	<?php # 3.1.62 $inline: shown open in Settings > Languages (no header button); assets/js/admin-languages.js handles both ?>
	<<?php echo $inline ? 'div' : 'span'; ?> class="gsm-vtx-lang gsm-vtx-langs-pick<?php echo $inline ? ' is-inline' : ''; ?>">
		<?php if (!$inline): ?>
		<button type="button" class="gsm-vtx-langs-toggle" aria-expanded="false" aria-controls="gsm-vtx-langs-panel">
			<span class="dashicons dashicons-translation" aria-hidden="true"></span><span><?php esc_html_e('Languages', 'gsm-ai-vortex-chatbox'); ?></span>
			<span class="gsm-vtx-langs-now" aria-hidden="true"><?php echo esc_html(($cat[$own][2] ?? '') . ' ' . strtoupper($own)); ?></span>
		</button>
		<?php endif; ?>
		<div id="gsm-vtx-langs-panel" class="gsm-vtx-theme-panel gsm-vtx-langs-panel" <?php echo $inline ? 'role="region"' : 'role="dialog"'; ?> aria-label="<?php esc_attr_e('Languages', 'gsm-ai-vortex-chatbox'); ?>"<?php echo $inline ? '' : ' hidden'; ?>>
			<section class="gsm-vtx-langs-sec">
				<p class="gsm-vtx-theme-title"><span class="gsm-vtx-langs-step">1</span><?php esc_html_e('Plugin language', 'gsm-ai-vortex-chatbox'); ?></p>
				<p class="gsm-vtx-langs-help"><?php esc_html_e('For you: the admin pages, the emails to you, and the "Translate into" button in Statistics.', 'gsm-ai-vortex-chatbox'); ?></p>
				<div class="gsm-vtx-langs-admin" role="group" aria-label="<?php esc_attr_e('Plugin language', 'gsm-ai-vortex-chatbox'); ?>">
					<?php foreach (gsmVtxLanguages() as $code => $name): ?>
						<button type="button" data-lang="<?php echo esc_attr($code); ?>" aria-pressed="<?php echo $code === gsmVtxLang() ? 'true' : 'false'; ?>"><?php echo esc_html(trim(($cat[gsmVtxLangFromLocale($code)][2] ?? '') . ' ' . $name)); ?></button>
					<?php endforeach; ?>
				</div>
			</section>
			<section class="gsm-vtx-langs-sec gsm-vtx-field">
				<p class="gsm-vtx-theme-title"><span class="gsm-vtx-langs-step">2</span><?php esc_html_e('Site languages', 'gsm-ai-vortex-chatbox'); ?></p>
				<?php echo wp_kses(gsmVtxLangChipsHtml('site', array_merge([$site['main']], $site['more']), $site['main'], 8, __('Site languages', 'gsm-ai-vortex-chatbox')), gsmVtxAllowedHtml()); ?>
				<p class="gsm-vtx-langs-help"><?php
					/* translators: %s: where the suggestion comes from, e.g. WPML, WordPress */
					echo esc_html(sprintf(__('★ = the main language, the one your products and pages are written in. Suggested from: %s - it can happen that the language in the WordPress settings does not match the language of the site.', 'gsm-ai-vortex-chatbox'), $detected['source']));
				?></p>
			</section>
			<section class="gsm-vtx-langs-sec gsm-vtx-field">
				<p class="gsm-vtx-theme-title"><span class="gsm-vtx-langs-step">3</span><?php esc_html_e('The chat talks with customers in', 'gsm-ai-vortex-chatbox'); ?></p>
				<?php echo wp_kses(gsmVtxLangChipsHtml('customer', $customer, null, 5, __('Languages the chat speaks with customers', 'gsm-ai-vortex-chatbox')), gsmVtxAllowedHtml()); ?>
				<p class="gsm-vtx-langs-help"><?php esc_html_e('Up to 5, in order - drag to change it. Only these: the customer\'s language when it is on the list, else a close one from the list, else English, else the first one.', 'gsm-ai-vortex-chatbox'); ?></p>
				<p class="gsm-vtx-langs-help gsm-vtx-langs-warn"<?php echo in_array('en', $customer, true) ? ' hidden' : ''; ?>><?php esc_html_e('Without English, customers who speak none of these languages get the first one on the list.', 'gsm-ai-vortex-chatbox'); ?></p>
				<?php $variant = gsmVtxSerbianVariant(); ?>
				<p class="gsm-vtx-langs-help"><label><?php esc_html_e('Serbian in the chat:', 'gsm-ai-vortex-chatbox'); ?>
					<select class="gsm-vtx-langs-variant">
						<option value="ekavian" <?php selected($variant, 'ekavian'); ?>><?php esc_html_e('ekavian (mleko, lepo)', 'gsm-ai-vortex-chatbox'); ?></option>
						<option value="ijekavian" <?php selected($variant, 'ijekavian'); ?>><?php esc_html_e('ijekavian (mlijeko, lijepo)', 'gsm-ai-vortex-chatbox'); ?></option>
					</select></label></p>
			</section>
			<section class="gsm-vtx-langs-sec gsm-vtx-field">
				<p class="gsm-vtx-theme-title"><span class="gsm-vtx-langs-step">4</span><?php esc_html_e('Languages you can read as admin', 'gsm-ai-vortex-chatbox'); ?></p>
				<?php echo wp_kses(gsmVtxLangChipsHtml('read', gsmVtxReadLanguages(), null, 8, __('Languages you can read as admin', 'gsm-ai-vortex-chatbox'), 0), gsmVtxAllowedHtml()); ?>
				<p class="gsm-vtx-langs-help"><?php
					$auto = gsmVtxOwnerReadsAuto(gsmVtxOwnerLangCode(gsmVtxInquiryMailLocale()));
					/* translators: %s: list of languages with flags, e.g. "🇷🇸 Srpski, 🇭🇷 Hrvatski" */
					echo esc_html(sprintf(__('Customer messages in a language you read reach your emails as written; any other language also gets a translation under the original. Counted by themselves (the email language, the site languages and languages close to them): %s.', 'gsm-ai-vortex-chatbox'), implode(', ', array_filter(array_map('gsmVtxLangLabel', $auto)))));
				?></p>
			</section>
			<div class="gsm-vtx-langs-foot">
				<span class="gsm-vtx-langs-status" role="status"></span>
				<button type="button" class="gsm-vtx-langs-save"><?php esc_html_e('Save languages', 'gsm-ai-vortex-chatbox'); ?></button>
			</div>
		</div>
	</<?php echo $inline ? 'div' : 'span'; ?>>
	<?php
	return ob_get_clean();
}

add_action('admin_footer', function () {
	if (!function_exists('gsmVtxIsPluginScreen') || !gsmVtxIsPluginScreen() || !current_user_can('manage_options')) return;
	gsmVtxAdminJs('admin-languages.js', 'gsmVtxLangs', [
		'ajax' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('gsm_vtx_languages'),
		'saving' => __('Saving...', 'gsm-ai-vortex-chatbox'), 'saved' => __('Saved ✓', 'gsm-ai-vortex-chatbox'),
		'failed' => __('Not saved - try again.', 'gsm-ai-vortex-chatbox'), 'unsaved' => __('Not saved yet', 'gsm-ai-vortex-chatbox'),
	], []);
});
