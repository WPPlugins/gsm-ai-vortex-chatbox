<?php
/**
 * GSM Vortex - the chat "brain" on the GSM Vortex edge (2.92, author decision B 2026-11-08).
 * The AI rules, the built-in safety rules and the answer check run in the Cloudflare Worker, not on this server: the
 * plugin sends the question, what it found on the site (DATABASE, page) and the shop's own AI key for this one call
 * (the Worker never stores or logs it), and gets back only the checked answer.
 * Requests are signed with the site's brain key (from the hub, option gsmVtxHubBrain); the Worker answers only while
 * the site's plan serves. 2.93: the only brain - no rules in the plugin; when the Worker cannot be reached the chat
 * answers with the site's own search results (gsmVtxBrainDownAnswer in chat-handler.php).
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

/** ['url' => edge base, 'key' => brain key] from the hub (cached a day; refreshed with the plan) or null. */
function gsmVtxBrainConfig($fresh = false) {
	if (!gsmVtxHubConnected()) return null;
	$c = get_option('gsmVtxHubBrain', []);
	if ($fresh || !is_array($c) || empty($c['at']) || $c['at'] < time() - DAY_IN_SECONDS) {
		$r = gsmVtxHubRequest('GET', '/api/v1/site/brain');
		$d = !is_wp_error($r) && wp_remote_retrieve_response_code($r) === 200 ? json_decode(wp_remote_retrieve_body($r), true) : null;
		if (is_array($d)) {
			$c = ['url' => (is_string($d['url'] ?? null) && strpos($d['url'], 'https://') === 0) ? untrailingslashit($d['url']) : '',
				'key' => (is_string($d['key'] ?? null) && preg_match('/^[a-f0-9]{64}$/', $d['key'])) ? $d['key'] : '', 'at' => time()];
			update_option('gsmVtxHubBrain', $c, false);
		}
	}
	return (is_array($c) && !empty($c['url']) && !empty($c['key'])) ? $c : null;
}

/** The shop's AI platform and key for one call (never stored by the Worker). */
function gsmVtxBrainAi() {
	$provider = gsmVtxGetProvider();
	$key = (string)get_option(gsmVtxProviders()[$provider]['keyOption'] ?? '', '');
	return ['provider' => $provider, 'model' => gsmVtxGetModel($provider), 'location' => get_option('gsmVtxLocation', 'us-central1')]
		+ ($provider === 'vertex' ? ['service_account' => $key] : ['key' => trim($key)]);
}

/** Signed POST to the brain; array answer or null when the Worker could not be reached (caller falls back). */
function gsmVtxBrainRequest($path, array $body, $timeout = 75) {
	# tests fake the Worker here (no AI call, no network); null = ask the real Worker
	$pre = apply_filters('gsm_vtx_pre_brain_request', null, $path, $body);
	if (is_array($pre)) return $pre;
	$c = gsmVtxBrainConfig();
	if (!$c) return null;
	# default protection on the edge (2.98, author 2026-11-11): the Worker limits AI calls per visitor and per site, so a
	# bot cannot burn the shop's AI key. It gets an anonymous visitor id - a hash of the IP with this site's key, the IP
	# itself never leaves the site. Administrators / test visitors are not limited (they test the chat).
	if (in_array($path, ['/chat', '/terms'], true) && !isset($body['visitor'])) {
		$v = gsmVtxGetVisitorData();
		$body['visitor'] = substr(hash('sha256', $v['ip'] . '|' . get_option('gsmVtxHubSiteKey')), 0, 24);
		$body['trusted'] = current_user_can('manage_options') || gsmVtxIsTestVisitor();
	}
	$json = wp_json_encode($body, JSON_UNESCAPED_UNICODE);
	$ts = time();
	$r = wp_remote_post($c['url'] . $path, [
		'timeout' => $timeout,
		'headers' => ['Content-Type' => 'application/json', 'X-Vtx-Key' => get_option('gsmVtxHubSiteKey'), 'X-Vtx-Ts' => (string)$ts,
			'X-Vtx-Sig' => hash_hmac('sha256', $ts . "\n" . hash('sha256', $json), $c['key'])],
		'body' => $json,
	]);
	if (is_wp_error($r)) return null;
	$code = wp_remote_retrieve_response_code($r);
	$data = json_decode(wp_remote_retrieve_body($r), true);
	if ($code === 401) gsmVtxBrainConfig(true);   // key rotated on the hub - fetch it again for the next message
	if ($code === 402) return ['ok' => false, 'text' => '', 'error' => 'plan', 'kind' => 'plan', 'status' => 402, 'ms' => 0, 'safety' => ''];
	return ($code === 200 && is_array($data)) ? $data : null;
}

/**
 * One chat answer from the Worker brain: ['ok', 'text', 'error', 'kind', 'status', 'ms', 'retried'] + 'safety' / 'blocked_text'.
 * $site: woo, behavior, woo_rules, features; $database: DATABASE text; $pageText: current page text or ''.
 */
function gsmVtxBrainChat(array $contents, $database, $pageText, $lang, $question = '') {
	$isWoo = gsmVtxChatIsWoo();
	$behavior = get_option('gsmVtxSystemPrompt', '');
	$wooRules = $isWoo ? get_option('gsmVtxWooRules', '') : '';
	return gsmVtxBrainRequest('/chat', [
		'ai' => gsmVtxBrainAi(),
		'site' => [
			'woo' => $isWoo,
			'behavior' => is_string($behavior) ? trim($behavior) : '',
			'woo_rules' => is_string($wooRules) ? trim($wooRules) : '',
			'features' => ['inquiry' => gsmVtxInquiryEnabled(), 'talk' => gsmVtxTalkEnabled(), 'order_status' => gsmVtxOrderStatusEnabled(),
				'waitlist' => $isWoo && gsmVtxWaitlistEnabled()],
		],
		'database' => (string)$database,
		'page_text' => (string)$pageText,
		'lang' => (string)$lang,
		'langs' => gsmVtxCustomerLanguageNames(), // 3.1.35: the chat answers only in these (includes/shop-languages.php)
		'speed' => gsmVtxAnswerSpeed(), // 3.1.56: fast / careful - the brain sets the platform's thinking (cloudflare/brain/providers.js)
		'sr_variant' => gsmVtxSerbianVariant(), // 3.1.59: ekavian / ijekavian, only for Serbian answers
		# 3.1.39: a backup model - the brain waits less for the main one and asks this one when it times out / is busy
		'fallback' => gsmVtxBackupModel(gsmVtxGetProvider(), gsmVtxGetModel(gsmVtxGetProvider())),
		'contents' => $contents,
		# 2.93: the Worker answers with group keys for this question and for the "asked for" requests (gsmVtxBrainKeys)
		'question' => (string)$question,
		'locale' => get_locale(),
	]);
}

/**
 * Search words + search plan from the Worker brain (2.93): ['ok', 'text', 'plan' => [price, sort, kw, ai]] or null to fall
 * back. $prevTerm = the earlier questions without their site links (the plugin resolves links itself).
 */
function gsmVtxBrainTerms($message, $prevMessages, $pageName, $prevTerm = '') {
	return gsmVtxBrainRequest('/terms', [
		'ai' => gsmVtxBrainAi(),
		# personal numbers (JMBG, card) never leave the site - earlier messages come unmasked from the search context
		'message' => gsmVtxSafetyMaskPersonal((string)$message),
		'prev' => array_values(array_map(function ($m) { return gsmVtxSafetyMaskPersonal((string)$m); }, (array)$prevMessages)),
		'page_name' => (string)$pageName,
		'site_lang' => gsmVtxShopLanguageName(), // 3.1.35: the language the products are written in (owner's setting / page language)
		'vocabulary' => gsmVtxSearchVocabulary(),
		'prev_term' => gsmVtxSafetyMaskPersonal((string)$prevTerm),
		# 3.1.67: "by topic" data sources (name + description) - the brain answers with the ids that fit the question
		'sources' => gsmVtxDataSourcesForBrain(),
		'locale' => get_locale(),
		'currency' => [
			'code' => function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : '',
			'symbol' => function_exists('get_woocommerce_currency_symbol') ? html_entity_decode(get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8') : '',
		],
	], 20);
}

/**
 * FAQ for the site admin (2.93): the Worker brain holds the instructions; the plugin sends the page and the questions
 * ($kind 'analyze' | 'suggest') and parses the answer itself. ['ok', 'text', 'error', 'kind', 'status', 'ms']; null = unreachable.
 */
function gsmVtxBrainFaq($kind, array $data) {
	return gsmVtxBrainRequest('/faq/' . ($kind === 'analyze' ? 'analyze' : 'suggest'), [
		'ai' => gsmVtxBrainAi(),
		'language' => function_exists('locale_get_display_language') ? locale_get_display_language(get_locale(), 'en') : get_locale(),
		'locale' => get_locale(),
	] + $data, 90);
}

/**
 * The search plan of the current message (2.93, from /terms): keyword candidates by text, price, order, the AI's words.
 * The rules that make it (stems, spelling variants, price words) live in the Worker; without a plan (Worker down) the
 * search uses the question's plain words (gsmVtxPlainWordCandidates).
 */
function gsmVtxSearchPlan($set = null) {
	static $plan = null;
	if ($set !== null) {
		$plan = is_array($set) ? $set : null;
		$GLOBALS['gsmVtxWordVariants'] = [];
		foreach ((array)($plan['kw'] ?? []) as $cands) foreach ((array)$cands as $c) {
			if (is_array($c) && isset($c['w'], $c['v']) && is_string($c['w'])) $GLOBALS['gsmVtxWordVariants'][$c['w']] = $c;
		}
	}
	return $plan;
}

/** Group keys for questions / requests from the Worker (2.93): text => key; gsmVtxRequestGroupKey reads them. */
function gsmVtxBrainKeys($set = null) {
	static $keys = [];
	if (is_array($set)) foreach ($set as $text => $key) if (is_string($key)) $keys[(string)$text] = mb_substr($key, 0, 191);
	return $keys;
}
