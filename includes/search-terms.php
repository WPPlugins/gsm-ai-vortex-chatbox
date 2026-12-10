<?php
/**
 * GSM Vortex - search words from the visitor's question, by the AI (2.85)
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 *
 * One short AI call per message (through the GSM Vortex edge brain, 2.93), before the search: what the visitor looks for, as words in the language of the site
 * and in their basic form - also when the visitor writes in another language or only describes a need
 * ("Mom detetu treba sprava za spuštanje niz sneg" -> "sanke"). No word lists per language in the plugin.
 *
 * Safety: the AI gets only the visitor's messages and the names of the site's categories / brands - never DATABASE,
 * orders, users or settings, so there is nothing to give away. Its answer is used ONLY as a short list of words
 * (cleaned in the Worker, 2.93); anything else is thrown away and the search uses the question itself. The search
 * finds only published content of the selected types (gsmVtxSearchPosts), whatever the words are.
 */

if (!defined('ABSPATH')) exit;

# name of the site language for the AI ("Serbian", "Hungarian"...), the locale code when PHP has no intl
function gsmVtxSiteLanguageName($locale = null) {
	$locale = $locale ?: get_locale();
	$name = class_exists('Locale') ? (string)Locale::getDisplayLanguage($locale, 'en') : '';
	return ($name !== '' && $name !== $locale) ? $name . ' (' . $locale . ')' : $locale;
}

/**
 * Names the site uses for its things - the AI picks words that exist on the site ("sprava za sneg" -> category "Sanke")
 * Shop: product categories + brands with the most products; site without WooCommerce: post categories + page titles.
 * Cached until the content changes (same generation as the context cache).
 */
function gsmVtxSearchVocabulary() {
	$key = 'gsm_vtx_search_vocab_' . (int)get_option('gsmVtxContextCacheGen', 0) . '_' . get_locale() . '_' . gsmVtxLangCode();
	$cached = get_transient($key);
	if (is_string($cached)) return $cached;

	$names = [];
	$add = function ($taxonomy, $limit) use (&$names) {
		if (!taxonomy_exists($taxonomy)) return;
		$terms = get_terms(['taxonomy' => $taxonomy, 'hide_empty' => true, 'orderby' => 'count', 'order' => 'DESC', 'number' => $limit]);
		if (is_array($terms)) foreach ($terms as $term) if ($term->slug !== 'uncategorized') $names[] = html_entity_decode($term->name, ENT_QUOTES, 'UTF-8');
	};
	if (class_exists('WooCommerce')) {
		$add('product_cat', 120);
		$add('product_brand', 40);
	} else {
		$add('category', 60);
		foreach (gsmVtxGetPosts(['post_type' => 'page', 'post_status' => 'publish', 'numberposts' => 40, 'orderby' => 'menu_order', 'order' => 'ASC']) as $page) $names[] = get_the_title($page);
	}
	$names = array_values(array_unique(array_filter(array_map('trim', $names))));
	$text = mb_substr(implode(', ', $names), 0, 3000);
	set_transient($key, $text, DAY_IN_SECONDS);
	return $text;
}

/**
 * Search words for the visitor's message - ['terms' => [], 'broader' => [], 'sort' => null|'asc'|'desc',
 * 'price' => null|['min' => int, 'max' => int], 'lang' => 'Serbian'|''], or null when the AI did not answer with a usable list
 * (the search then uses the question itself, as before 2.85). $prevMessages: up to 2 earlier questions, newest first;
 * $pageName: name of the page the visitor is on (feature "Chat knows the page").
 */
function gsmVtxAiSearchTerms($message, $prevMessages = [], $pageName = '', $prevTerm = '') {
	gsmVtxSearchPlan(false);
	$message = trim((string)$message);
	if ($message === '') return null;
	# 2.93: the instruction, the reading of the AI answer and the search rules live in the GSM Vortex edge brain
	# (includes/hub-brain.php); edge unreachable -> null and the search uses the question's plain words
	$result = gsmVtxBrainTerms($message, $prevMessages, $pageName, $prevTerm);
	if (!is_array($result) || !is_array($result['plan'] ?? null)) return null;
	gsmVtxSearchPlan($result['plan'] + ['_texts' => ['term' => $message, 'prev' => (string)$prevTerm]]);
	$ai = $result['plan']['ai'] ?? null;
	if (empty($result['ok']) || !is_array($ai)) return null;
	# the Worker already cleaned them; still only lists of short strings reach the search
	$list = function ($v) { return array_values(array_filter((array)$v, function ($p) { return is_string($p) && $p !== '' && mb_strlen($p) <= 60; })); };
	$price = is_array($ai['price'] ?? null) ? ['min' => max(0, (int)($ai['price']['min'] ?? 0)), 'max' => max(0, (int)($ai['price']['max'] ?? 0))] : null;
	return [
		'terms'		=> array_slice($list($ai['terms'] ?? []), 0, 3),
		'broader'	=> array_slice($list($ai['broader'] ?? []), 0, 3),
		'sort'		=> in_array($ai['sort'] ?? null, ['asc', 'desc'], true) ? $ai['sort'] : null,
		'price'		=> ($price && ($price['min'] || $price['max'])) ? $price : null,
		'lang'		=> (is_string($ai['lang'] ?? null) && preg_match('/^[A-Za-z][A-Za-z \-]{1,24}$/', $ai['lang'])) ? $ai['lang'] : '',
	];
}

# words for the search from the AI's phrases: no stop words needed (the AI left them out), stemmed and checked
# against the Relevanssi index like the visitor's own words
function gsmVtxAiSearchKeywords($phrases, $max = 8) {
	return $phrases ? gsmVtxSearchKeywords(implode(' ', $phrases), $max) : [];
}

# line under the question in Statistics > View Chat: "Searched: metalne sanke, sanke"
function gsmVtxChatLogSearchLine($message) {
	$html = '';
	if (!empty($message['kw']) && is_string($message['kw'])) {
		$html .= '<div class="gsm-vtx-msg-page gsm-vtx-msg-kw"><span class="dashicons dashicons-search" aria-hidden="true"></span>' . esc_html__('Searched:', 'gsm-ai-vortex-chatbox') . ' ' . esc_html($message['kw']) . '</div>';
	}
	# 3.1.67: custom data sources sent with this question
	if (!empty($message['ds']) && is_string($message['ds'])) {
		$html .= '<div class="gsm-vtx-msg-page gsm-vtx-msg-kw"><span class="dashicons dashicons-database" aria-hidden="true"></span>' . esc_html__('Data sources:', 'gsm-ai-vortex-chatbox') . ' ' . esc_html($message['ds']) . '</div>';
	}
	return $html;
}
