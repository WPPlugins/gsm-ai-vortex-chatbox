<?php
/**
 * GSM Vortex - Translations (3.1.57, author 2026-12-02). One card, two parts, both through the brain's /translate-ui:
 *
 * A. Chat texts for visitors: the texts the owner wrote (gsmVtxCustomerTextOptions) into every other language of the
 *    site, saved as WPML String Translation / Polylang string translations.
 * B. The plugin itself (languages/gsm-ai-vortex-chatbox.pot, ~1,500 texts) into any WordPress language: the admin in
 *    that language (Plugin language) and the built-in chat texts (Send, Ask something...) for visitors in it. Saved as
 *    a normal WordPress translation in wp-content/languages/plugins (.po + .mo + .l10n.php) - the language then shows
 *    up in "Plugin language" by itself (gsmVtxLanguages) and survives plugin updates.
 *
 * Author's rules: the platform's CHEAPEST model, no choice (gsmVtxCheapModel); every answer is checked (placeholders,
 * HTML, links, length) and the failed texts go once more to the shop's own model; an existing translation is NEVER
 * overwritten (only missing texts are translated - fixes are made in WPML / Polylang / Loco Translate); the token
 * estimate is shown before anything runs. Only on the owner's click.
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

const GSM_VTX_TR_BATCH = 80;

/**
 * The cheapest model of the platform this account can use: lite / nano first, then mini / haiku, then flash; not
 * discontinued, not failing on this site, in the Vertex region and on the account when that list is known. Falls back
 * to the shop's own model.
 */
function gsmVtxCheapModel($provider) {
	$main = gsmVtxGetModel($provider);
	$rows = gsmVtxManifestModels()[$provider]['models'] ?? [];
	if (!is_array($rows)) return $main;
	$account = $provider === 'vertex' ? null : gsmVtxAccountModelIds($provider);
	$inRegion = $provider === 'vertex' ? gsmVtxModelsInRegion((string)get_option('gsmVtxLocation', 'us-central1')) : null;
	$best = ''; $bestRank = 9;
	foreach ($rows as $r) {
		$id = gsmVtxSanitizeModelId($r['id'] ?? '');
		if ($id === '' || !empty($r['hidden']) || gsmVtxModelGone($provider, $id) || gsmVtxModelLegacy($provider, $id)) continue;
		if ($account !== null && !in_array($id, $account, true)) continue;
		if ($inRegion !== null && !in_array($id, $inRegion, true)) continue;
		if (gsmVtxAiHealthTroubled(gsmVtxAiHealthStats($provider, $id))) continue;
		$rank = preg_match('/(?:^|[-_.])(?:lite|nano)(?:[-_.]|$)/i', $id) ? 0
			: (preg_match('/(?:^|[-_.])(?:mini|haiku)(?:[-_.]|$)/i', $id) ? 1 : (preg_match('/(?:^|[-_.])flash(?:[-_.]|$)/i', $id) ? 2 : 9));
		if ($rank < $bestRank) { $best = $id; $bestRank = $rank; }
	}
	return $best !== '' ? $best : $main;
}

/** Plural rule of a locale: from the installed WordPress translation of that language, else a table, else English. */
function gsmVtxPluralForms($locale) {
	foreach ([WP_LANG_DIR . '/' . $locale . '.l10n.php', WP_LANG_DIR . '/admin-' . $locale . '.l10n.php'] as $file) {
		if (!is_readable($file)) continue;
		$d = include $file;
		if (is_array($d) && !empty($d['plural-forms']) && is_string($d['plural-forms'])) return $d['plural-forms'];
	}
	$lang = strtok((string)$locale, '_');
	$table = [
		'nplurals=3; plural=(n%10==1 && n%100!=11 ? 0 : n%10>=2 && n%10<=4 && (n%100<10 || n%100>=20) ? 1 : 2);' => ['sr', 'hr', 'bs', 'ru', 'uk', 'be'],
		'nplurals=4; plural=(n%100==1 ? 0 : n%100==2 ? 1 : n%100==3 || n%100==4 ? 2 : 3);' => ['sl'],
		'nplurals=2; plural=(n%10==1 && n%100!=11) ? 0 : 1;' => ['mk'],
		'nplurals=3; plural=(n==1 ? 0 : n%10>=2 && n%10<=4 && (n%100<12 || n%100>14) ? 1 : 2);' => ['pl'],
		'nplurals=3; plural=(n==1) ? 0 : (n>=2 && n<=4) ? 1 : 2;' => ['cs', 'sk'],
		'nplurals=3; plural=(n==1 ? 0 : (n==0 || (n%100>0 && n%100<20)) ? 1 : 2);' => ['ro'],
		'nplurals=3; plural=(n%10==1 && n%100!=11 ? 0 : n%10>=2 && (n%100<10 || n%100>=20) ? 1 : 2);' => ['lt'],
		'nplurals=3; plural=(n%10==1 && n%100!=11 ? 0 : n != 0 ? 1 : 2);' => ['lv'],
		'nplurals=2; plural=(n > 1);' => ['fr', 'tr'],
		'nplurals=1; plural=0;' => ['ja', 'zh', 'ko', 'vi', 'th', 'id', 'ms'],
	];
	foreach ($table as $rule => $langs) if (in_array($lang, $langs, true)) return $rule;
	return $locale === 'pt_BR' ? 'nplurals=2; plural=(n > 1);' : 'nplurals=2; plural=(n != 1);';
}

/** Number of plural forms in a rule. */
function gsmVtxPluralCount($rule) {
	return preg_match('/nplurals\s*=\s*(\d)/', (string)$rule, $m) ? max(1, min(6, (int)$m[1])) : 2;
}

/** The generated translation file of a locale (wp-content/languages/plugins - kept on plugin updates). */
function gsmVtxTrFile($locale, $ext) {
	return WP_LANG_DIR . '/plugins/' . GSM_VTX_TEXT_DOMAIN . '-' . $locale . '.' . $ext;
}

/** A locale the card may work with: valid format, not the source language (English). */
function gsmVtxTrLocale($locale) {
	$locale = (string)$locale;
	return (preg_match('/^[a-z]{2,3}(_[A-Z]{2})?$/', $locale) && $locale !== 'en_US') ? $locale : '';
}

/** [pot, target PO, missing entry keys] for a locale. The bundled translation (sr_RS) counts as existing. */
function gsmVtxTrPluginState($locale) {
	require_once ABSPATH . WPINC . '/pomo/po.php';
	$pot = new PO();
	$pot->import_from_file(GSM_VTX_DIR . '/languages/' . GSM_VTX_TEXT_DOMAIN . '.pot');
	$target = new PO();
	$bundled = GSM_VTX_DIR . '/languages/' . GSM_VTX_TEXT_DOMAIN . '-' . $locale . '.po';
	if (is_readable(gsmVtxTrFile($locale, 'po'))) $target->import_from_file(gsmVtxTrFile($locale, 'po'));
	elseif (is_readable($bundled)) $target->import_from_file($bundled);
	$skipped = (array)get_transient('gsm_vtx_tr_skip_' . $locale);
	$missing = [];
	foreach ($pot->entries as $key => $entry) {
		if ($entry->singular === '' || in_array($key, $skipped, true)) continue;
		$have = $target->entries[$key] ?? null;
		if (!$have || !array_filter((array)$have->translations, 'strlen')) $missing[] = $key;
	}
	return [$pot, $target, $missing];
}

/** Rough token use of translating these texts (input + answer + the instruction per batch). */
function gsmVtxTrEstimate(array $texts) {
	$chars = 0;
	foreach ($texts as $t) $chars += mb_strlen((string)$t);
	return (int)round($chars / 4 * 2.4 + ceil(max(1, count($texts)) / GSM_VTX_TR_BATCH) * 700);
}

/** Placeholders, ⟦n⟧ tokens and HTML tags of a text, sorted - a translation must keep exactly the same ones. */
function gsmVtxTrTokens($text) {
	preg_match_all('/%(?:\d+\$)?[-+ 0#\']*\d*(?:\.\d+)?[bcdeEfFgGosuxX%]|\{[a-z_]+\}|⟦\d+⟧|<\/?[a-z][a-z0-9]*\b[^>]*>/u', (string)$text, $m);
	$t = $m[0];
	sort($t);
	return $t;
}

/** A translation is usable: not empty, not absurdly long, the same placeholders / tags as one of the sources. */
function gsmVtxTrValid($translation, array $sources) {
	$translation = (string)$translation;
	if (trim($translation) === '') return false;
	$tokens = gsmVtxTrTokens($translation);
	foreach ($sources as $src) {
		if (mb_strlen($translation) <= mb_strlen((string)$src) * 4 + 40 && gsmVtxTrTokens($src) === $tokens) return true;
	}
	return false;
}

/**
 * One batch through the brain. $items: [['t' => text] | ['t' => singular, 'p' => plural]]. Returns per item a string /
 * an array of plural forms, or null when it failed the check; the whole result is null when the brain / AI failed.
 */
function gsmVtxTrCall(array $items, $model, array $ctx) {
	$ai = gsmVtxBrainAi();
	$ai['model'] = $model;
	$r = gsmVtxBrainRequest('/translate-ui', ['ai' => $ai, 'items' => $items] + $ctx, 100);
	if (!is_array($r) || empty($r['ok']) || !is_array($r['items'] ?? null) || count($r['items']) !== count($items)) return null;
	$out = [];
	foreach ($r['items'] as $i => $answer) {
		$src = $items[$i];
		if (isset($src['p'])) {
			$forms = is_array($answer['forms'] ?? null) ? array_map('strval', $answer['forms']) : null;
			$ok = $forms && count($forms) === (int)$ctx['nplurals'];
			if ($ok) foreach ($forms as $f) $ok = $ok && gsmVtxTrValid($f, [$src['t'], $src['p']]);
			$out[] = $ok ? $forms : null;
		} else {
			$t = is_string($answer['t'] ?? null) ? trim($answer['t']) : '';
			$out[] = gsmVtxTrValid($t, [$src['t']]) ? $t : null;
		}
	}
	return $out;
}

/**
 * Translates with the cheapest model; texts that fail the check (or the whole batch, when the cheap model failed) go
 * once more to the shop's own model. Returns [results (null = failed), error message or ''].
 */
function gsmVtxTrTranslate(array $items, array $ctx) {
	$provider = gsmVtxGetProvider();
	$cheap = gsmVtxCheapModel($provider);
	$main = gsmVtxGetModel($provider);
	$ctx['sr_variant'] = gsmVtxSerbianVariant(); // 3.1.59: a Serbian translation follows the shop's ekavian / ijekavian choice
	$res = gsmVtxTrCall($items, $cheap, $ctx);
	if ($res === null && $cheap !== $main) $res = gsmVtxTrCall($items, $main, $ctx);
	if ($res === null) return [array_fill(0, count($items), null), __('The AI platform did not answer. Try again in a minute - what is translated stays saved.', 'gsm-ai-vortex-chatbox')];
	$retry = array_keys(array_filter($res, function ($v) { return $v === null; }));
	if ($retry && $cheap !== $main) {
		$again = gsmVtxTrCall(array_values(array_intersect_key($items, array_flip($retry))), $main, $ctx);
		if ($again) foreach ($retry as $n => $i) $res[$i] = $again[$n];
	}
	return [$res, ''];
}

/** Writes the .po, .mo and .l10n.php of a locale into wp-content/languages/plugins. Error message or ''. */
function gsmVtxTrSavePlugin($locale, PO $target, $rule) {
	require_once ABSPATH . WPINC . '/pomo/mo.php';
	require_once ABSPATH . 'wp-admin/includes/file.php';
	if (!WP_Filesystem() || get_filesystem_method() !== 'direct') return __('WordPress cannot write files on this server (wp-content/languages). Ask the host to allow it, or translate with Loco Translate.', 'gsm-ai-vortex-chatbox');
	global $wp_filesystem;
	$dir = WP_LANG_DIR . '/plugins';
	if (!$wp_filesystem->is_dir($dir) && !wp_mkdir_p($dir)) return __('The folder wp-content/languages/plugins could not be created.', 'gsm-ai-vortex-chatbox');
	$target->set_headers([
		'Project-Id-Version' => 'GSM AI Vortex Chatbox',
		'Language' => $locale,
		'MIME-Version' => '1.0',
		'Content-Type' => 'text/plain; charset=UTF-8',
		'Content-Transfer-Encoding' => '8bit',
		'Plural-Forms' => $rule,
		'X-Generator' => 'GSM Vortex AI translation',
	]);
	$mo = new MO();
	$mo->set_headers($target->headers);
	foreach ($target->entries as $entry) $mo->add_entry($entry);
	$ok = $wp_filesystem->put_contents(gsmVtxTrFile($locale, 'po'), $target->export(), FS_CHMOD_FILE)
		&& $mo->export_to_file(gsmVtxTrFile($locale, 'mo'));
	# WordPress 6.5+ reads the faster .l10n.php first
	if ($ok && class_exists('WP_Translation_File')) {
		$php = WP_Translation_File::transform(gsmVtxTrFile($locale, 'mo'), 'php');
		if (is_string($php) && $php !== '') $ok = $wp_filesystem->put_contents(gsmVtxTrFile($locale, 'l10n.php'), $php, FS_CHMOD_FILE);
	}
	return $ok ? '' : __('The translation file could not be written (wp-content/languages/plugins).', 'gsm-ai-vortex-chatbox');
}

/** Status of the plugin translation in a locale (no AI call): total, missing, estimate, model. */
function gsmVtxTrPluginPlan($locale) {
	[$pot, , $missing] = gsmVtxTrPluginState($locale);
	$texts = [];
	foreach ($missing as $key) { $e = $pot->entries[$key]; $texts[] = $e->singular . ($e->is_plural ? $e->plural : ''); }
	return ['total' => count($pot->entries), 'missing' => count($missing), 'tokens' => $missing ? gsmVtxTrEstimate($texts) : 0, 'model' => gsmVtxCheapModel(gsmVtxGetProvider())];
}

/** One batch of the plugin translation: translates the next missing texts and saves at once (can stop any time). */
function gsmVtxTrPluginStep($locale) {
	[$pot, $target, $missing] = gsmVtxTrPluginState($locale);
	if (!$missing) return ['done' => true, 'left' => 0, 'translated' => 0, 'failed' => 0];
	$keys = array_slice($missing, 0, GSM_VTX_TR_BATCH);
	$items = [];
	foreach ($keys as $key) {
		$e = $pot->entries[$key];
		$item = ['t' => $e->singular];
		if ($e->is_plural) $item['p'] = $e->plural;
		if ($e->context) $item['c'] = $e->context;
		$items[] = $item;
	}
	$rule = gsmVtxPluralForms($locale);
	$names = gsmVtxLocaleNames();
	[$res, $error] = gsmVtxTrTranslate($items, [
		'source' => 'English', 'target' => $names[$locale][0] ?? $locale, 'audience' => 'admin',
		'nplurals' => gsmVtxPluralCount($rule), 'plural_rule' => $rule,
	]);
	if ($error !== '') return ['error' => $error];
	$translated = 0; $failed = [];
	foreach ($keys as $n => $key) {
		if ($res[$n] === null) { $failed[] = $key; continue; }
		$e = clone $pot->entries[$key];
		$e->translations = is_array($res[$n]) ? $res[$n] : [$res[$n]];
		$target->add_entry($e);
		$translated++;
	}
	# texts that failed the check twice stay in English for this run (no endless loop); a later run tries them again
	if ($failed) set_transient('gsm_vtx_tr_skip_' . $locale, array_values(array_unique(array_merge((array)get_transient('gsm_vtx_tr_skip_' . $locale), $failed))), HOUR_IN_SECONDS);
	if ($translated) {
		$saveError = gsmVtxTrSavePlugin($locale, $target, $rule);
		if ($saveError !== '') return ['error' => $saveError];
	}
	$left = count($missing) - count($keys);
	return ['done' => $left <= 0, 'left' => max(0, $left), 'translated' => $translated, 'failed' => count($failed)];
}

/* ---------- A. chat texts for visitors (WPML / Polylang) ---------- */

/** Which translation plugin keeps the string translations: 'wpml', 'polylang' or ''. */
function gsmVtxTrStringPlugin() {
	if (function_exists('icl_add_string_translation') && function_exists('icl_get_string_id')) return 'wpml';
	if (function_exists('pll_languages_list') && class_exists('PLL_MO') && function_exists('PLL')) return 'polylang';
	return '';
}

/** The site's other languages: [code => ['locale' => .., 'name' => English name]] (the main language left out). */
function gsmVtxTrVisitorLanguages() {
	$out = [];
	$table = gsmVtxLocaleNames();
	# English name: our table by locale, else the language catalog by the language part (sq_AL -> Albanian)
	$names = function ($locale, $fallback) use ($table) {
		if (isset($table[$locale])) return $table[$locale][0];
		$byLang = function_exists('gsmVtxLangFromLocale') ? gsmVtxLangName(gsmVtxLangFromLocale($locale)) : '';
		return $byLang !== '' ? $byLang : $fallback;
	};
	$plugin = gsmVtxTrStringPlugin();
	if ($plugin === 'wpml') {
		$main = (string)apply_filters('wpml_default_language', '');
		foreach ((array)apply_filters('wpml_active_languages', null, ['skip_missing' => 0]) as $code => $l) {
			if ($code === $main || !is_array($l)) continue;
			$locale = (string)($l['default_locale'] ?? $code);
			$out[$code] = ['locale' => $locale, 'name' => $names($locale, (string)($l['translated_name'] ?? $code))];
		}
	} elseif ($plugin === 'polylang') {
		$main = (string)pll_default_language('slug');
		foreach ((array)pll_languages_list(['fields' => '']) as $l) {
			if (!is_object($l) || $l->slug === $main) continue;
			$out[$l->slug] = ['locale' => (string)$l->locale, 'name' => $names((string)$l->locale, (string)$l->name)];
		}
	}
	return $out;
}

/** The owner's chat texts: [option => text] (filled ones only). */
function gsmVtxTrVisitorTexts() {
	$texts = [];
	foreach (gsmVtxCustomerTextOptions() as $option) {
		// raw value - not the translated one the option filter gives on a customer request
		$value = get_option($option, '');
		if (is_string($value) && trim($value) !== '') $texts[$option] = $value;
	}
	return $texts;
}

/** Translation of one chat text in a language, or '' when there is none yet. */
function gsmVtxTrVisitorExisting($option, $value, $code) {
	if (gsmVtxTrStringPlugin() === 'wpml') {
		$id = (int)icl_get_string_id($value, GSM_VTX_STRING_DOMAIN, $option);
		if (!$id || !function_exists('icl_get_string_translations_by_id')) return '';
		$all = (array)icl_get_string_translations_by_id($id);
		return isset($all[$code]['value']) && trim((string)$all[$code]['value']) !== '' ? (string)$all[$code]['value'] : '';
	}
	$lang = PLL()->model->get_language($code);
	if (!$lang) return '';
	$mo = new PLL_MO();
	$mo->import_from_db($lang);
	$tr = $mo->translate($value);
	return $tr !== $value ? $tr : '';
}

/** Saves one chat text translation (only when there is none - never overwrites; 3.1.61 $replace: settings import). */
function gsmVtxTrVisitorSave($option, $value, $code, $translation, $replace = false) {
	if (!$replace && gsmVtxTrVisitorExisting($option, $value, $code) !== '') return false;
	if (gsmVtxTrStringPlugin() === 'wpml') {
		$id = (int)icl_get_string_id($value, GSM_VTX_STRING_DOMAIN, $option);
		if (!$id) { gsmVtxRegisterText($option, $value); $id = (int)icl_get_string_id($value, GSM_VTX_STRING_DOMAIN, $option); }
		if (!$id) return false;
		icl_add_string_translation($id, $code, $translation, defined('ICL_TM_COMPLETE') ? ICL_TM_COMPLETE : 10);
		# WPML keeps "no translation" for this request in its own cache - forget it, so the next check sees the new one
		if (class_exists('WPML_Non_Persistent_Cache') && method_exists('WPML_Non_Persistent_Cache', 'flush_group')) WPML_Non_Persistent_Cache::flush_group('icl_get_string_translations_by_id');
		return true;
	}
	$lang = PLL()->model->get_language($code);
	if (!$lang) return false;
	$mo = new PLL_MO();
	$mo->import_from_db($lang);
	$mo->add_entry($mo->make_entry($value, $translation));
	$mo->export_to_db($lang);
	return true;
}

/** Per language: how many chat texts have no translation yet + the estimate. */
function gsmVtxTrVisitorPlan() {
	$texts = gsmVtxTrVisitorTexts();
	$out = [];
	foreach (gsmVtxTrVisitorLanguages() as $code => $l) {
		$missing = [];
		foreach ($texts as $option => $value) if (gsmVtxTrVisitorExisting($option, $value, $code) === '') $missing[] = $value;
		$out[$code] = $l + ['total' => count($texts), 'missing' => count($missing), 'tokens' => $missing ? gsmVtxTrEstimate($missing) : 0];
	}
	return $out;
}

/** Translates the missing chat texts of one language (one batch - they are few) and saves them. */
function gsmVtxTrVisitorRun($code) {
	$langs = gsmVtxTrVisitorLanguages();
	if (!isset($langs[$code])) return ['error' => __('Unknown language.', 'gsm-ai-vortex-chatbox')];
	$todo = [];
	foreach (gsmVtxTrVisitorTexts() as $option => $value) if (gsmVtxTrVisitorExisting($option, $value, $code) === '') $todo[$option] = $value;
	if (!$todo) return ['done' => true, 'translated' => 0, 'failed' => 0];
	$masked = [];
	foreach ($todo as $option => $value) $masked[$option] = gsmVtxTranslateMask($value); // chat tags and links stay as they are
	$items = array_map(function ($m) { return ['t' => $m[0]]; }, array_values($masked));
	$site = gsmVtxSiteLanguages();
	[$res, $error] = gsmVtxTrTranslate($items, ['source' => gsmVtxLangName($site['main']) ?: 'English', 'target' => $langs[$code]['name'], 'audience' => 'visitor', 'nplurals' => 2]);
	if ($error !== '') return ['error' => $error];
	$translated = 0; $failed = 0; $n = 0;
	foreach ($masked as $option => $m) {
		$text = is_string($res[$n] ?? null) ? gsmVtxTranslateUnmask($res[$n], $m[1]) : null;
		$n++;
		if ($text === null || $text === '') { $failed++; continue; }
		if (gsmVtxTrVisitorSave($option, $todo[$option], $code, $text)) $translated++;
	}
	return ['done' => true, 'translated' => $translated, 'failed' => $failed];
}

/* ---------- AJAX ---------- */

add_action('wp_ajax_gsm_vtx_translations', function () {
	check_ajax_referer('gsm_vtx_translations', 'nonce');
	if (!current_user_can('manage_options')) wp_send_json_error(['error' => __('Unauthorized', 'gsm-ai-vortex-chatbox')], 403);
	$do = sanitize_key(wp_unslash($_POST['do'] ?? ''));
	if ($do === 'visitor_plan') wp_send_json_success(gsmVtxTrVisitorPlan());
	if ($do === 'visitor_run') {
		$r = gsmVtxTrVisitorRun(sanitize_key(wp_unslash($_POST['lang'] ?? '')));
		isset($r['error']) ? wp_send_json_error($r) : wp_send_json_success($r);
	}
	$locale = gsmVtxTrLocale(sanitize_text_field(wp_unslash($_POST['locale'] ?? '')));
	if ($locale === '') wp_send_json_error(['error' => __('Unknown language.', 'gsm-ai-vortex-chatbox')]);
	if ($do === 'plugin_plan') wp_send_json_success(gsmVtxTrPluginPlan($locale));
	if ($do === 'plugin_step') {
		if (function_exists('set_time_limit')) set_time_limit(180); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- one AI batch can take up to ~100 s
		$r = gsmVtxTrPluginStep($locale);
		isset($r['error']) ? wp_send_json_error($r) : wp_send_json_success($r);
	}
	wp_send_json_error(['error' => 'unknown action']);
});

/* ---------- the card (Settings > Chat look) ---------- */

function gsmVtxTranslationsCard() {
	$names = gsmVtxLocaleNames();
	$current = gsmVtxLang();
	$siteLocales = array_values(array_filter(array_unique(array_merge([get_locale()], array_column(gsmVtxTrVisitorLanguages(), 'locale'))), 'gsmVtxTrLocale'));
	$suggest = $siteLocales[0] ?? (gsmVtxTrLocale($current) ?: 'de_DE');
	gsmVtxCardStart(__('Translations', 'gsm-ai-vortex-chatbox'), __('Translate GSM Vortex and your chat texts into other languages with your AI platform - once, with its cheapest model. Existing translations are never overwritten; fix any text later in WPML String Translation, Polylang or Loco Translate.', 'gsm-ai-vortex-chatbox'), ['id' => 'gsm-vtx-card-translations', 'search' => 'prevod prevodi jezik jezici wpml polylang loco translate translation language plugin admin']);
	$plugin = gsmVtxTrStringPlugin();
	?>
	<div class="gsm-vtx-tr" data-vtx-tr>
		<p><strong><?php esc_html_e('Your chat texts for visitors', 'gsm-ai-vortex-chatbox'); ?></strong></p>
		<?php if ($plugin === ''): ?>
			<p class="description"><?php esc_html_e('No WPML or Polylang on this site - the chat shows your texts as you wrote them.', 'gsm-ai-vortex-chatbox'); ?></p>
		<?php elseif (!gsmVtxTrVisitorLanguages()): ?>
			<p class="description"><?php esc_html_e('The site has only one language - nothing to translate.', 'gsm-ai-vortex-chatbox'); ?></p>
		<?php else: ?>
			<p class="description"><?php /* translators: %s: WPML or Polylang */ echo esc_html(sprintf(__('The texts you wrote in Chat texts and in the features, saved as string translations of %s.', 'gsm-ai-vortex-chatbox'), $plugin === 'wpml' ? 'WPML' : 'Polylang')); ?></p>
			<div data-vtx-tr-visitor><p class="description"><?php esc_html_e('Checking...', 'gsm-ai-vortex-chatbox'); ?></p></div>
		<?php endif; ?>

		<p style="margin-top:18px"><strong><?php esc_html_e('GSM Vortex in another language', 'gsm-ai-vortex-chatbox'); ?></strong></p>
		<p class="description"><?php esc_html_e('GSM Vortex comes in English and Serbian. Translate it into another language: the admin in that language (choose it in Plugin language) and the built-in chat texts (Send, Ask something...) for visitors in that language.', 'gsm-ai-vortex-chatbox'); ?></p>
		<p>
			<select data-vtx-tr-locale>
				<?php foreach ($names as $locale => $n): if ($locale === 'en_US') continue; ?>
					<option value="<?php echo esc_attr($locale); ?>" <?php selected($locale, $suggest); ?>><?php echo esc_html($n[1] . ($n[1] !== $n[0] ? ' - ' . $n[0] : '')); ?></option>
				<?php endforeach; ?>
			</select>
			<button type="button" class="button button-primary" data-vtx-tr-plugin disabled><?php esc_html_e('Translate', 'gsm-ai-vortex-chatbox'); ?></button>
		</p>
		<p class="description" data-vtx-tr-plugin-status></p>
		<progress data-vtx-tr-bar max="100" value="0" hidden style="width:100%;max-width:520px"></progress>
	</div>
	<?php
	gsmVtxCardEnd();
	gsmVtxAdminJs('admin-translations.js', 'gsmVtxTr', [
		'ajax' => admin_url('admin-ajax.php'),
		'nonce' => wp_create_nonce('gsm_vtx_translations'),
		'texts' => [
			'checking' => __('Checking...', 'gsm-ai-vortex-chatbox'),
			/* translators: 1: translated texts, 2: all texts */
			'complete' => __('Complete: %1$d of %2$d texts translated.', 'gsm-ai-vortex-chatbox'),
			/* translators: 1: texts without a translation, 2: all texts, 3: estimated tokens, 4: AI model */
			'missing' => __('%1$d of %2$d texts not translated yet. About %3$s tokens, once, with %4$s.', 'gsm-ai-vortex-chatbox'),
			/* translators: 1: texts done so far, 2: texts left */
			'progress' => __('Translating... %1$d done, %2$d left. You can leave this page - what is done stays saved.', 'gsm-ai-vortex-chatbox'),
			/* translators: %d: texts that stayed in English */
			'done' => __('Done. Choose the language in Plugin language (top right). %d texts stayed in English - a later run tries them again.', 'gsm-ai-vortex-chatbox'),
			'doneAll' => __('Done. Choose the language in Plugin language (top right).', 'gsm-ai-vortex-chatbox'),
			/* translators: 1: language, 2: texts without a translation, 3: all texts, 4: estimated tokens */
			'visitorRow' => __('%1$s: %2$d of %3$d texts not translated (about %4$s tokens)', 'gsm-ai-vortex-chatbox'),
			/* translators: %s: language */
			'visitorDone' => __('%s: all texts translated', 'gsm-ai-vortex-chatbox'),
			'translate' => __('Translate', 'gsm-ai-vortex-chatbox'),
			/* translators: 1: translated texts, 2: texts that failed the check */
			'visitorResult' => __('Saved %1$d translations. %2$d failed the check and stayed as they were.', 'gsm-ai-vortex-chatbox'),
			'error' => __('Something went wrong. Try again - what is translated stays saved.', 'gsm-ai-vortex-chatbox'),
		],
	]);
}
