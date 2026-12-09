<?php
/**
 * GSM Vortex - AI platforms (Vertex, Gemini, OpenAI, Claude): the list, models, keys, error hints, alerts, connection test.
 * 2.93 (author 2026-11-07): the plugin never calls an AI platform itself - every AI request (chat, search words, FAQ,
 * Test connection) goes through the GSM Vortex brain (includes/hub-brain.php), which calls the platform with the shop's
 * own key for that one request. The request code and the Google sign-in library (vendor/php-jwt) are deleted.
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

function gsmVtxProviders() {
	$providers = [
		'vertex' => [
			'label'		=> __('Google Vertex AI', 'gsm-ai-vortex-chatbox'),
			'badge'		=> __('Recommended', 'gsm-ai-vortex-chatbox'),
			'tagline'	=> __('Tested and used on live stores. Gemini via Google Cloud: the most privacy (conversations are not used for training), region choice (EU), high limits and business terms. Setup is more involved (Google Cloud project, service account, payment card), but we guide you step by step.', 'gsm-ai-vortex-chatbox'),
			'keyOption'	=> 'gsmVtxServiceAccountJson',
			'default'	=> 'gemini-2.5-flash',
			'models'	=> [
				'gemini-2.5-flash'		=> __('Proven - The model GSM Vortex was built and tested on. Fast, reliable, low cost.', 'gsm-ai-vortex-chatbox'),
				'gemini-3.8-flash'		=> __('Newer generation - Smarter answers at a similar speed. Cost: low. May require the Global region.', 'gsm-ai-vortex-chatbox'),
				'gemini-3.1-flash-lite'	=> __('Fastest & cheapest - For high traffic stores; less nuanced answers.', 'gsm-ai-vortex-chatbox'),
			],
		],
		'gemini' => [
			'label'		=> __('Google Gemini API', 'gsm-ai-vortex-chatbox'),
			'badge'		=> __('Fastest start', 'gsm-ai-vortex-chatbox'),
			'tagline'	=> __('The same Gemini models, set up in about a minute - just an API key from Google AI Studio. The free tier works without a card, but has lower limits and Google may use free-tier conversations to improve its products.', 'gsm-ai-vortex-chatbox'),
			'keyOption'	=> 'gsmVtxGeminiKey',
			'default'	=> 'gemini-3.8-flash',
			'models'	=> [
				'gemini-3.8-flash'		=> __('Recommended - Best balance of quality and speed. Available on the free tier.', 'gsm-ai-vortex-chatbox'),
				'gemini-3.1-flash-lite'	=> __('Fastest & cheapest - Higher free-tier limits, simpler answers.', 'gsm-ai-vortex-chatbox'),
				'gemini-2.5-flash'		=> __('Proven - Same model as the Vertex setup. May be unavailable for new Google projects.', 'gsm-ai-vortex-chatbox'),
			],
		],
		'openai' => [
			'label'		=> __('OpenAI (ChatGPT)', 'gsm-ai-vortex-chatbox'),
			'badge'		=> '',
			'tagline'	=> __('GPT models. Requires an OpenAI account with prepaid credit and an API key.', 'gsm-ai-vortex-chatbox'),
			'keyOption'	=> 'gsmVtxOpenaiKey',
			'default'	=> 'gpt-6-luna',
			'models'	=> [
				'gpt-6-luna'	=> __('Recommended - Fast and very affordable, good for store chat.', 'gsm-ai-vortex-chatbox'),
				'gpt-5.6-luna'	=> __('Previous small model - Stable alternative.', 'gsm-ai-vortex-chatbox'),
				'gpt-6.1-sol'	=> __('Premium - Most capable answers, slower and ~20x the cost.', 'gsm-ai-vortex-chatbox'),
			],
		],
		'anthropic' => [
			'label'		=> __('Anthropic (Claude)', 'gsm-ai-vortex-chatbox'),
			'badge'		=> '',
			'tagline'	=> __('Claude models. Requires an Anthropic account with prepaid credit and an API key.', 'gsm-ai-vortex-chatbox'),
			'keyOption'	=> 'gsmVtxAnthropicKey',
			'default'	=> 'claude-haiku-5-5',
			'models'	=> [
				'claude-haiku-5-5'	=> __('Recommended - Fast, affordable, follows instructions closely.', 'gsm-ai-vortex-chatbox'),
				'claude-sonnet-5-5'	=> __('Premium - Excellent reasoning for complex product questions.', 'gsm-ai-vortex-chatbox'),
				'claude-opus-5-5'	=> __('Maximum quality - Slowest and most expensive. Rarely needed for store chat.', 'gsm-ai-vortex-chatbox'),
			],
		],
	];
	// 3.1: the model list comes from the GSM Vortex hub (Admin > AI models, ranked: 1 = default) - the list above stays as the
	// fallback when no manifest is there yet. Changes on the hub need no new plugin release.
	foreach ($providers as $id => &$p) {
		$catalog = gsmVtxModelCatalog($id);
		if (!$catalog) continue;
		$p['models'] = $catalog;
		$p['default'] = (string)array_key_first($catalog);
	}
	unset($p);
	return $providers;
}

/** [model id => description] from the hub catalog in the plugin language, ranked first; [] = no catalog (use built-in). */
function gsmVtxManifestModels() {
	$pre = apply_filters('gsm_vtx_pre_model_catalog', null); // tests
	if (is_array($pre)) return $pre;
	$m = function_exists('gsmVtxHubManifest') ? gsmVtxHubManifest() : null;
	return is_array($m) && is_array($m['models'] ?? null) ? $m['models'] : [];
}

# the hub's guide for this platform in the plugin language (en when there is no translation), null = use built-in
function gsmVtxHubGuide($provider) {
	$pre = apply_filters('gsm_vtx_pre_key_guides', null); // tests
	if (is_array($pre)) {
		$all = $pre;
	} else {
		$m = function_exists('gsmVtxHubManifest') ? gsmVtxHubManifest() : null;
		$all = is_array($m) && is_array($m['guides'] ?? null) ? $m['guides'] : [];
	}
	$g = $all[$provider][gsmVtxLangShort()] ?? $all[$provider]['en'] ?? null;
	if (!is_array($g) || empty($g['steps']) || !is_array($g['steps'])) return null;
	$steps = [];
	foreach ($g['steps'] as $s) {
		$text = (string)($s['text'] ?? '');
		if ($text === '') continue;
		$url = esc_url_raw((string)($s['url'] ?? ''), ['https']);
		$steps[] = $url !== '' ? [$text, $url, (string)($s['label'] ?? $url)] : [$text];
	}
	if (!$steps) return null;
	return ['before' => (string)($g['before'] ?? ''), 'steps' => $steps, 'note' => (string)($g['note'] ?? '')];
}

# Vertex models offered in $location (hub manifest 'regions' per model); a model without region data counts as offered,
# and so does one with an EMPTY list (Google gives it only to older projects - the hub's own project is new).
# null = the hub sent no region data at all
function gsmVtxModelsInRegion($location) {
	$rows = gsmVtxManifestModels()['vertex']['models'] ?? [];
	if (!is_array($rows) || !array_filter($rows, function ($r) { return isset($r['regions']); })) return null;
	$out = [];
	foreach ($rows as $r) {
		$id = gsmVtxSanitizeModelId($r['id'] ?? '');
		// no region at all = Google keeps it only for OLDER projects (the hub checks with a new one) -> never hidden
		if ($id !== '' && (!isset($r['regions']) || !is_array($r['regions']) || !$r['regions'] || in_array($location, $r['regions'], true))) $out[] = $id;
	}
	return $out;
}

# a link from the platform guide: 'billing' = the step that links to billing, 'key' = the last link that is not billing
function gsmVtxGuideUrl($provider, $kind, $fallback) {
	$found = '';
	foreach ((gsmVtxProviderGuide($provider)['steps'] ?? []) as $s) {
		if (empty($s[1])) continue;
		$isBilling = stripos($s[1], 'billing') !== false;
		if ($kind === 'billing' ? $isBilling : !$isBilling) $found = $s[1];
	}
	return $found !== '' ? $found : $fallback;
}

function gsmVtxModelCatalog($provider) {
	$list = gsmVtxManifestModels()[$provider]['models'] ?? null;
	if (!is_array($list) || !$list) return [];
	$lang = gsmVtxLangShort();
	$out = [];
	foreach ($list as $row) {
		$id = gsmVtxSanitizeModelId($row['id'] ?? '');
		if ($id === '') continue;
		$out[$id] = (string)($row[$lang] ?? $row['en'] ?? '');
	}
	return $out;
}

/** Deprecated by the platform: Google no longer gives it to NEW projects (older ones keep it) - hub catalog 'legacy'. */
function gsmVtxModelLegacy($provider, $model) {
	foreach ((gsmVtxManifestModels()[$provider]['models'] ?? []) as $r) {
		if (($r['id'] ?? '') === $model) return !empty($r['legacy']);
	}
	return false;
}

/** Model IDs the platform discontinued recently (hub catalog) - a shop still using one gets a notice. */
function gsmVtxModelGone($provider, $model) {
	$gone = gsmVtxManifestModels()[$provider]['gone'] ?? [];
	return is_array($gone) && in_array($model, $gone, true);
}

function gsmVtxVertexLocations() {
	return [
		'us-central1'		=> __('US Central (Iowa)', 'gsm-ai-vortex-chatbox'),
		'europe-west1'		=> __('Europe West (Belgium)', 'gsm-ai-vortex-chatbox'),
		'europe-west3'		=> __('Europe West (Frankfurt)', 'gsm-ai-vortex-chatbox'),
		'asia-northeast1'	=> __('Asia Northeast (Tokyo)', 'gsm-ai-vortex-chatbox'),
		'global'			=> __('Global (newest models)', 'gsm-ai-vortex-chatbox'),
	];
}

# step-by-step guide shown in Connection Settings and in the setup wizard. 3.1: the hub keeps the one copy
# (resources/data/key-guides.json, sent with the manifest) - the built-in text below is only the fallback before the
# first manifest. Same shape: ['before' => html, 'steps' => [[html, url?, label?], ...], 'note' => html]
function gsmVtxProviderGuide($provider) {
	$hub = gsmVtxHubGuide($provider);
	if ($hub) return $hub;
	$guides = [
		'vertex' => [
			'before' => __('<strong>Before you start:</strong> a Google account and a payment card (Google Cloud requires billing; new accounts usually get free trial credit).', 'gsm-ai-vortex-chatbox'),
			'steps' => [
				[__('<strong>Create a project</strong>: in Google Cloud Console choose <em>Select a project &rarr; New project</em> and give it a name (e.g. "my-store-ai").', 'gsm-ai-vortex-chatbox'), 'https://console.cloud.google.com/projectcreate', __('Open Google Cloud Console', 'gsm-ai-vortex-chatbox')],
				[__('<strong>Enable billing</strong>: <em>Billing</em> &rarr; link a billing account to the project.', 'gsm-ai-vortex-chatbox'), 'https://console.cloud.google.com/billing', __('Open Billing', 'gsm-ai-vortex-chatbox')],
				[__('<strong>Enable the Vertex AI API</strong>: click <em>Enable</em> (make sure your new project is selected at the top).', 'gsm-ai-vortex-chatbox'), 'https://console.cloud.google.com/apis/library/aiplatform.googleapis.com', __('Open Vertex AI API', 'gsm-ai-vortex-chatbox')],
				[__('<strong>Create a service account</strong>: <em>IAM &amp; Admin &rarr; Service Accounts &rarr; Create service account</em>. Name it (e.g. "vortex-chat") and grant it the role <strong>Vertex AI User</strong>.', 'gsm-ai-vortex-chatbox'), 'https://console.cloud.google.com/iam-admin/serviceaccounts', __('Open Service Accounts', 'gsm-ai-vortex-chatbox')],
				[__('<strong>Create a JSON key</strong>: open the service account &rarr; <em>Keys &rarr; Add key &rarr; Create new key &rarr; JSON</em>. A file downloads to your computer.', 'gsm-ai-vortex-chatbox')],
				[__('<strong>Paste the key</strong>: open the downloaded file in a text editor, copy <strong>all</strong> of its contents and paste them below.', 'gsm-ai-vortex-chatbox')],
				[__('<strong>Choose a region</strong>: the one closest to your customers (e.g. Europe West). The newest models may require <em>Global</em>.', 'gsm-ai-vortex-chatbox')],
			],
			'note' => __('&#128274; Keep the JSON file private - it works like a password for your Google Cloud project.', 'gsm-ai-vortex-chatbox'),
		],
		'gemini' => [
			'before' => __('<strong>Before you start:</strong> just a Google account. No card is required for the free tier.', 'gsm-ai-vortex-chatbox'),
			'steps' => [
				[__('<strong>Open Google AI Studio</strong> and sign in with your Google account. Accept the terms of service if asked.', 'gsm-ai-vortex-chatbox'), 'https://aistudio.google.com/apikey', __('Get a free API key', 'gsm-ai-vortex-chatbox')],
				[__('Click <strong>Create API key</strong>. If asked, let it create a new project for you.', 'gsm-ai-vortex-chatbox')],
				[__('<strong>Copy the key</strong> and paste it below.', 'gsm-ai-vortex-chatbox')],
			],
			'note' => __('&#8505;&#65039; <strong>Free tier:</strong> lower limits, and Google may use conversations to improve its products. For a busy store, or to keep conversations private, set up billing in AI Studio (<em>Set up billing</em> next to your key) - your key stays the same.', 'gsm-ai-vortex-chatbox'),
		],
		'openai' => [
			'before' => __('<strong>Before you start:</strong> an OpenAI account and a payment card. A ChatGPT Plus subscription does <strong>not</strong> include API access - API usage is billed separately.', 'gsm-ai-vortex-chatbox'),
			'steps' => [
				[__('<strong>Sign in</strong> to the OpenAI Platform (the same login as ChatGPT works).', 'gsm-ai-vortex-chatbox'), 'https://platform.openai.com/', __('Open OpenAI Platform', 'gsm-ai-vortex-chatbox')],
				[__('<strong>Add credit</strong>: <em>Settings &rarr; Billing &rarr; Add payment details</em>, then add credit (e.g. $5-10 is enough to start).', 'gsm-ai-vortex-chatbox'), 'https://platform.openai.com/settings/organization/billing/overview', __('Open Billing', 'gsm-ai-vortex-chatbox')],
				[__('<strong>Create a key</strong>: <em>API keys &rarr; Create new secret key</em> and give it a name (e.g. "My store chat").', 'gsm-ai-vortex-chatbox'), 'https://platform.openai.com/api-keys', __('Open API keys', 'gsm-ai-vortex-chatbox')],
				[__('<strong>Copy the key right away</strong> - OpenAI shows it only once. Paste it below.', 'gsm-ai-vortex-chatbox')],
			],
			'note' => __('&#128161; Set a monthly spending limit in <em>Settings &rarr; Limits</em> to avoid surprises.', 'gsm-ai-vortex-chatbox'),
		],
		'anthropic' => [
			'before' => __('<strong>Before you start:</strong> an Anthropic account and a payment card.', 'gsm-ai-vortex-chatbox'),
			'steps' => [
				[__('<strong>Sign in</strong> to the Claude Console (a separate account from the Claude.ai chat app).', 'gsm-ai-vortex-chatbox'), 'https://platform.claude.com/', __('Open Claude Console', 'gsm-ai-vortex-chatbox')],
				[__('<strong>Add credit</strong>: <em>Billing &rarr; Buy credits</em> (e.g. $5-10 is enough to start).', 'gsm-ai-vortex-chatbox'), 'https://platform.claude.com/settings/billing', __('Open Billing', 'gsm-ai-vortex-chatbox')],
				[__('<strong>Create a key</strong>: <em>API Keys &rarr; Create Key</em> and give it a name.', 'gsm-ai-vortex-chatbox'), 'https://platform.claude.com/settings/keys', __('Open API keys', 'gsm-ai-vortex-chatbox')],
				[__('<strong>Copy the key right away</strong> - it is shown only once. Paste it below.', 'gsm-ai-vortex-chatbox')],
			],
			'note' => __('&#128161; You can set a monthly spend limit in the Console under <em>Limits</em>.', 'gsm-ai-vortex-chatbox'),
		],
	];
	return $guides[$provider] ?? null;
}

# active platform: saved choice, or Vertex for installs from before 2.71 (service account JSON already saved)
function gsmVtxGetProvider() {
	$provider = get_option('gsmVtxProvider', '');
	if (is_string($provider) && isset(gsmVtxProviders()[$provider])) return $provider;
	return trim((string)get_option('gsmVtxServiceAccountJson', '')) !== '' ? 'vertex' : '';
}

function gsmVtxGetModel($provider) {
	$providers = gsmVtxProviders();
	$models = get_option('gsmVtxModels', []);
	$model = (is_array($models) && !empty($models[$provider])) ? trim($models[$provider]) : '';
	if ($model === '') return $providers[$provider]['default'] ?? '';
	// 3.1: the platform discontinued this model -> switch to the hub's first choice right away (the chat must keep
	// answering without waiting for the owner); the owner gets a notice once. Only for the saved model of this platform.
	$next = $providers[$provider]['default'] ?? '';
	if ($next !== '' && $next !== $model && gsmVtxModelGone($provider, $model) && !gsmVtxModelGone($provider, $next)) {
		$models[$provider] = $next;
		update_option('gsmVtxModels', $models);
		update_option('gsmVtxModelSwitched', ['provider' => $provider, 'from' => $model, 'to' => $next, 'time' => time()], false);
		return $next;
	}
	return $model;
}

function gsmVtxSanitizeModelId($model) {
	return preg_replace('/[^A-Za-z0-9._:\/@-]/', '', trim((string)$model));
}

/**
 * 3.1.37 (wp.org review): a Google service account key reduced to its known fields, each one sanitized; extra fields
 * are dropped. Returns the clean JSON or '' when it is not a usable key. The private key keeps its PEM lines.
 */
function gsmVtxCleanServiceAccount($json) {
	$data = is_array($json) ? $json : json_decode(trim((string)$json), true);
	if (!is_array($data)) return '';
	$out = [];
	foreach (['type', 'project_id', 'private_key_id', 'client_id', 'universe_domain'] as $k) {
		if (isset($data[$k]) && is_scalar($data[$k])) $out[$k] = sanitize_text_field((string)$data[$k]);
	}
	if (isset($data['client_email']) && is_string($data['client_email'])) $out['client_email'] = sanitize_email($data['client_email']);
	foreach (['auth_uri', 'token_uri', 'auth_provider_x509_cert_url', 'client_x509_cert_url'] as $k) {
		if (isset($data[$k]) && is_string($data[$k])) $out[$k] = esc_url_raw($data[$k], ['https']);
	}
	$pem = isset($data['private_key']) && is_string($data['private_key']) ? str_replace("\r", '', $data['private_key']) : '';
	if (preg_match('/^-----BEGIN PRIVATE KEY-----\n[A-Za-z0-9+\/=\n]+\n-----END PRIVATE KEY-----\n?$/', $pem)) $out['private_key'] = $pem;
	if (empty($out['project_id']) || empty($out['client_email']) || empty($out['private_key'])) return '';
	# in the order of Google's file - an already clean key is saved byte for byte the same
	$ordered = [];
	foreach (array_keys($data) as $k) if (isset($out[$k])) $ordered[$k] = $out[$k];
	return (string)wp_json_encode($ordered, JSON_UNESCAPED_SLASHES);
}

function gsmVtxIsValidServiceAccount($json) {
	$data = is_array($json) ? $json : json_decode((string)$json, true);
	return is_array($data) && !empty($data['project_id']) && !empty($data['private_key']) && !empty($data['client_email']);
}

function gsmVtxAiConfigured() {
	$provider = gsmVtxGetProvider();
	if ($provider === '') return false;
	if ($provider === 'vertex') return gsmVtxIsValidServiceAccount(get_option('gsmVtxServiceAccountJson', ''));
	return trim((string)get_option(gsmVtxProviders()[$provider]['keyOption'], '')) !== '';
}

# "sk-...a91f" - saved keys are never printed back into the page
function gsmVtxMaskKey($key) {
	$key = trim((string)$key);
	if ($key === '') return '';
	return (strlen($key) > 10 ? substr($key, 0, 4) : '') . '&hellip;' . substr($key, -4);
}

function gsmVtxAiErrorHint($kind, $provider = '') {
	# Vertex pay-as-you-go has no fixed limit for Gemini: a 429 = Google's shared capacity in the region ran out (2.81)
	if ($kind === 'quota' && $provider === 'vertex') return __('Google Cloud had no free capacity for this model in the selected region for a moment (error 429 - this is not a limit of your paid account). The chat already tries once more by itself. If it repeats, select the Global region under API Location - it has the most capacity.', 'gsm-ai-vortex-chatbox');
	$hints = [
		'quota'		=> __('Your AI account reached its usage limit. On a free plan, upgrade to a paid plan or wait until the limit resets.', 'gsm-ai-vortex-chatbox'),
		'credit'	=> __('Your AI account has no credit left or billing is not set up. Add credit or a payment method in the platform console.', 'gsm-ai-vortex-chatbox'),
		'auth'		=> __('The API key or service account was rejected. Check that it was copied completely and is still active.', 'gsm-ai-vortex-chatbox'),
		'model'		=> __('The selected model is not available for this account or region. Choose another model in the Connection tab.', 'gsm-ai-vortex-chatbox'),
		'server'	=> __('The AI platform did not respond. This is usually temporary.', 'gsm-ai-vortex-chatbox'),
		'other'		=> __('The AI platform returned an error.', 'gsm-ai-vortex-chatbox'),
	];
	return $hints[$kind] ?? $hints['other'];
}

/**
 * AI account problem (limit, credit, key, model) - admin notice in wp-admin + email, max once per 12 h per problem type
 * Visitors only see the Error Message; temporary server errors are not reported
 */
function gsmVtxAiReportProblem($result, $provider) {
	if (!in_array($result['kind'], ['quota', 'credit', 'auth', 'model'], true)) return;

	$alert = [
		'kind'		=> $result['kind'],
		'provider'	=> $provider,
		'model'		=> gsmVtxGetModel($provider),
		'message'	=> mb_substr(wp_strip_all_tags($result['error']), 0, 300),
		'time'		=> current_time('mysql'),
	];
	update_option('gsmVtxAiAlert', $alert);

	$mailKey = '_gsm_vtx_ai_alert_mail_' . $result['kind'];
	if (get_transient($mailKey)) return;
	set_transient($mailKey, 1, 12 * HOUR_IN_SECONDS);

	$label = gsmVtxProviders()[$provider]['label'] ?? $provider;
	$site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
	/* translators: 1: site name */
	$subject = sprintf(__('[%s] AI chat is not answering visitors', 'gsm-ai-vortex-chatbox'), $site);
	$body = gsmVtxAiErrorHint($result['kind'], $provider) . "\n\n"
		. __('Platform', 'gsm-ai-vortex-chatbox') . ': ' . $label . ' (' . $alert['model'] . ")\n"
		. __('Message from the platform', 'gsm-ai-vortex-chatbox') . ': ' . $alert['message'] . "\n"
		. __('Time', 'gsm-ai-vortex-chatbox') . ': ' . $alert['time'] . "\n\n"
		. __('Settings > Connection', 'gsm-ai-vortex-chatbox') . ': ' . admin_url('admin.php?page=gsm-vertex-ai-settings') . "\n";
	wp_mail(get_option('admin_email'), $subject, $body);
}

// 3.1: a discontinued model was replaced automatically (gsmVtxGetModel) - tell the owner once
add_action('admin_notices', function () {
	if (!gsmVtxNoticeScreen() || !gsmVtxCan('settings') || !gsmVtxAiConfigured()) return;
	gsmVtxGetModel(gsmVtxGetProvider()); // makes the switch if the hub has just marked the model as gone
	$sw = get_option('gsmVtxModelSwitched');
	if (!is_array($sw) || empty($sw['to'])) return;
	$label = gsmVtxProviders()[$sw['provider']]['label'] ?? $sw['provider'];
	$url = wp_nonce_url(admin_url('admin-post.php?action=gsm_vtx_switch_model'), 'gsm_vtx_switch_model');
	/* translators: 1: AI platform, 2: discontinued model ID, 3: new model ID */
	echo '<div class="notice notice-info gsm-vtx-notice"><p><strong>GSM Vortex:</strong> ' . esc_html(sprintf(__('%1$s no longer offers the model %2$s, so your chat was switched to %3$s automatically and keeps answering. You can choose another model in the Connection tab.', 'gsm-ai-vortex-chatbox'), $label, (string)$sw['from'], (string)$sw['to']))
		. ' <a class="button" href="' . esc_url($url) . '">' . esc_html__('OK', 'gsm-ai-vortex-chatbox') . '</a></p></div>';
});

// "OK" on that notice (the action name stays from 3.1 drafts)
add_action('admin_post_gsm_vtx_switch_model', function () {
	if (!gsmVtxCan('settings')) wp_die(esc_html__('Unauthorized', 'gsm-ai-vortex-chatbox'));
	check_admin_referer('gsm_vtx_switch_model');
	delete_option('gsmVtxModelSwitched');
	wp_safe_redirect(wp_get_referer() ?: admin_url('admin.php?page=gsm-vertex-ai-settings'));
	exit;
});

add_action('admin_notices', 'gsmVtxAiAlertNotice');
function gsmVtxAiAlertNotice() {
	if (!gsmVtxNoticeScreen() || !gsmVtxCan('settings')) return;
	$alert = get_option('gsmVtxAiAlert');
	if (!is_array($alert) || empty($alert['kind'])) return;
	$label = gsmVtxProviders()[$alert['provider']]['label'] ?? $alert['provider'];
	$dismissUrl = wp_nonce_url(admin_url('admin-post.php?action=gsm_vtx_dismiss_ai_alert'), 'gsm_vtx_dismiss_ai_alert');
	echo '<div class="notice notice-error gsm-vtx-notice"><p><strong>GSM Vortex:</strong> ' . esc_html__('the AI chat is not answering visitors.', 'gsm-ai-vortex-chatbox') . ' ' . esc_html(gsmVtxAiErrorHint($alert['kind'], $alert['provider'] ?? '')) . '</p>';
	echo '<p><small>' . esc_html($label . ' (' . $alert['model'] . '), ' . $alert['time'] . ': ' . $alert['message']) . '</small></p>';
	echo '<p><a href="' . esc_url(admin_url('admin.php?page=gsm-vertex-ai-settings')) . '" class="button button-primary">' . esc_html__('Open the Connection tab', 'gsm-ai-vortex-chatbox') . '</a> ';
	echo '<a href="' . esc_url($dismissUrl) . '" class="button">' . esc_html__('Dismiss', 'gsm-ai-vortex-chatbox') . '</a></p></div>';
}

add_action('admin_post_gsm_vtx_dismiss_ai_alert', function() {
	if (!gsmVtxCan('settings')) wp_die(esc_html__('Unauthorized', 'gsm-ai-vortex-chatbox'));
	check_admin_referer('gsm_vtx_dismiss_ai_alert');
	delete_option('gsmVtxAiAlert');
	wp_safe_redirect(wp_get_referer() ?: admin_url('admin.php?page=gsm-vertex-ai-settings'));
	exit;
});

# "Test connection" - values from the form (not saved yet); empty key field = saved key. 2.93: through the brain (Worker)
add_action('wp_ajax_gsm_vtx_test_connection', 'gsmVtxTestConnection');
function gsmVtxTestConnection() {
	check_ajax_referer('gsm_vtx_admin', 'nonce');
	if (!gsmVtxCan('settings')) wp_send_json_error(['message' => __('Unauthorized', 'gsm-ai-vortex-chatbox')]);
	# 3.1.37 (wp.org review): only the fields the test uses, each sanitized here (the JSON key in gsmVtxCleanServiceAccount)
	$r = gsmVtxTestConnectionRun([
		'provider' => sanitize_key(wp_unslash($_POST['provider'] ?? '')),
		'model' => gsmVtxSanitizeModelId(sanitize_text_field(wp_unslash($_POST['model'] ?? ''))),
		'location' => sanitize_key(wp_unslash($_POST['location'] ?? '')),
		'key' => sanitize_text_field(wp_unslash($_POST['key'] ?? '')),
		'json' => gsmVtxCleanServiceAccount(wp_unslash($_POST['json'] ?? '')), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized field by field in gsmVtxCleanServiceAccount()
		'pending' => !empty($_POST['pending']),
		'hello' => !empty($_POST['hello']),
	]);
	$r['ok'] ? wp_send_json_success(['message' => $r['message'], 'text' => $r['text'] ?? '']) : wp_send_json_error(['message' => $r['message'], 'detail' => $r['detail'] ?? '', 'kind' => $r['kind'] ?? '']);
}

/** The test itself (tests call it with a fake brain): ['ok', 'message', 'detail']. $form = unslashed POST. */
function gsmVtxTestConnectionRun(array $form) {
	$providers = gsmVtxProviders();
	$provider = sanitize_key($form['provider'] ?? '');
	if (!isset($providers[$provider])) return ['ok' => false, 'message' => __('Choose a platform first.', 'gsm-ai-vortex-chatbox')];
	$model = gsmVtxSanitizeModelId($form['model'] ?? '');
	if ($model === '') $model = $providers[$provider]['default'];
	$ai = ['provider' => $provider, 'model' => $model];
	if ($provider === 'vertex') {
		$json = gsmVtxCleanServiceAccount($form['json'] ?? ''); // 3.1.37: known fields only, sanitized
		$pending = !empty($form['pending']) ? gsmVtxGooglePending('vertex') : null; // 3.0.1: the new key from the Google setup
		$json = $json !== '' ? $json : ($pending ? $pending['json'] : (string)get_option('gsmVtxServiceAccountJson', ''));
		if (!gsmVtxIsValidServiceAccount($json)) return ['ok' => false, 'message' => __('The service account JSON is not valid. Copy the whole content of the downloaded file.', 'gsm-ai-vortex-chatbox')];
		$location = sanitize_key($form['location'] ?? 'us-central1');
		$ai += ['service_account' => $json, 'location' => isset(gsmVtxVertexLocations()[$location]) ? $location : 'us-central1'];
	} else {
		$key = trim(sanitize_text_field((string)($form['key'] ?? '')));
		$pending = ($key === '' && !empty($form['pending'])) ? gsmVtxGooglePending($provider) : null;
		$key = $key !== '' ? $key : ($pending ? $pending['key'] : (string)get_option($providers[$provider]['keyOption'], ''));
		if ($key === '') return ['ok' => false, 'message' => __('Paste the API key first.', 'gsm-ai-vortex-chatbox')];
		$ai['key'] = $key;
	}
	$payload = ['ai' => $ai];
	# setup wizard (3.0): the model writes the assistant's first greeting - 3.1.30 (author): in the language chosen in the
	# plugin's admin (the language switcher), like the rest of the wizard; only shown there, never saved for customers
	if (!empty($form['hello'])) $payload['hello'] = ['shop' => wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES), 'lang' => gsmVtxSiteLanguageName(gsmVtxLang())];
	$result = gsmVtxBrainRequest('/ai/test', $payload, 60);
	if ($result === null) return ['ok' => false, 'message' => __('The GSM Vortex service could not be reached - try again in a few minutes.', 'gsm-ai-vortex-chatbox')];
	if (!empty($result['ok'])) {
		if (!empty($form['pending'])) gsmVtxGooglePromote($provider, $ai['location'] ?? '', $model); // the new key works -> now the chat uses it
		/* translators: 1: model ID, 2: seconds */
		return ['ok' => true, 'message' => sprintf(__('Connected. %1$s answered in %2$s s.', 'gsm-ai-vortex-chatbox'), $model, number_format((int)($result['ms'] ?? 0) / 1000, 1)),
			'text' => isset($result['text']) ? sanitize_textarea_field(mb_substr((string)$result['text'], 0, 400)) : '', 'kind' => ''];
	}
	$kind = (string)($result['kind'] ?? 'other');
	$message = gsmVtxAiErrorHint($kind, $provider);
	if ($provider === 'vertex' && $kind === 'model' && ($ai['location'] ?? '') !== 'global') {
		$message .= ' ' . __('Newest Gemini models are often available only in the Global region - select it under API Location.', 'gsm-ai-vortex-chatbox');
	}
	return ['ok' => false, 'message' => $message, 'detail' => (string)($result['error'] ?? ''), 'kind' => $kind];
}

# 3.1: models this account can use - one list call through the brain, 12 h cache per platform + key; nothing is saved besides IDs
add_action('wp_ajax_gsm_vtx_ai_models', function () {
	check_ajax_referer('gsm_vtx_admin', 'nonce');
	if (!gsmVtxCan('settings')) wp_send_json_error();
	# 3.1.37 (wp.org review): only the fields used here, each sanitized (the JSON key in gsmVtxCleanServiceAccount)
	$form = [
		'provider' => sanitize_key(wp_unslash($_POST['provider'] ?? '')),
		'location' => sanitize_key(wp_unslash($_POST['location'] ?? '')),
		'key' => sanitize_text_field(wp_unslash($_POST['key'] ?? '')),
		'json' => gsmVtxCleanServiceAccount(wp_unslash($_POST['json'] ?? '')), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized field by field in gsmVtxCleanServiceAccount()
	];
	$provider = $form['provider'];
	if (!isset(gsmVtxProviders()[$provider])) wp_send_json_error();
	$ai = ['provider' => $provider];
	if ($provider === 'vertex') {
		$json = $form['json'] ?: (string)get_option('gsmVtxServiceAccountJson', '');
		if (!gsmVtxIsValidServiceAccount($json)) wp_send_json_error();
		$ai['service_account'] = $json;
		$cred = $json;
	} else {
		$key = trim(sanitize_text_field((string)($form['key'] ?? ''))) ?: (string)get_option(gsmVtxProviders()[$provider]['keyOption'], '');
		if ($key === '') wp_send_json_error();
		$ai['key'] = $cred = $key;
	}
	$cacheKey = '_gsm_vtx_models_' . md5($provider . '|' . $cred);
	$hit = get_transient($cacheKey);
	if (!is_array($hit) || !isset($hit['models'])) {
		$r = gsmVtxBrainRequest('/ai/models', ['ai' => $ai], 20);
		if (!is_array($r) || empty($r['ok'])) wp_send_json_error(['kind' => $r['kind'] ?? '']);
		$hit = ['models' => array_values(array_filter(array_map('gsmVtxSanitizeModelId', (array)($r['models'] ?? []))))];
		set_transient($cacheKey, $hit, 12 * HOUR_IN_SECONDS);
	}
	// 3.1.1 Vertex: models offered in the chosen region - from the hub (it checks every region once a day for all shops;
	// the shop's account is never used for it). null = not known yet -> nothing is hidden
	$inRegion = null;
	$loc = sanitize_key($form['location'] ?? '');
	if ($provider === 'vertex' && isset(gsmVtxVertexLocations()[$loc])) $inRegion = gsmVtxModelsInRegion($loc);
	// the saved model answers the chat in the saved region right now -> it works for THIS project, never warn about it
	$saved = gsmVtxGetModel($provider);
	if (is_array($inRegion) && $loc === get_option('gsmVtxLocation', '') && gsmVtxAiHealthStats($provider, $saved)['ok'] > 0 && !in_array($saved, $inRegion, true)) $inRegion[] = $saved;
	// 3.1.39 Vertex: Google's list shows only some of the models the project can use (atlas: 2) -> not used to hide
	// models (null); the call still checks the service account, the hub's daily region check decides what is offered
	wp_send_json_success(['models' => $provider === 'vertex' ? null : $hit['models'], 'inRegion' => $inRegion]);
});

# reCAPTCHA "Test keys" - token made in the browser with the site key, verified here with the secret key
add_action('wp_ajax_gsm_vtx_test_recaptcha', 'gsmVtxTestRecaptcha');
function gsmVtxTestRecaptcha() {
	check_ajax_referer('gsm_vtx_admin', 'nonce');
	if (!gsmVtxCan('settings')) wp_send_json_error(['message' => __('Unauthorized', 'gsm-ai-vortex-chatbox')]);

	$secret = trim(sanitize_text_field(wp_unslash($_POST['secret'] ?? '')));
	$secret = $secret !== '' ? $secret : (string)get_option('gsmVtxRecaptchaSECRETkey', '');
	$token = sanitize_text_field(wp_unslash($_POST['token'] ?? ''));
	if ($secret === '') wp_send_json_error(['message' => __('Paste the secret key first.', 'gsm-ai-vortex-chatbox')]);

	$verify = wp_remote_post('https://www.google.com/recaptcha/api/siteverify', ['body' => ['secret' => $secret, 'response' => $token]]);
	$data = json_decode(wp_remote_retrieve_body($verify), true);
	$codes = is_array($data['error-codes'] ?? null) ? $data['error-codes'] : [];

	if (!empty($data['success'])) {
		/* translators: 1: reCAPTCHA score */
		wp_send_json_success(['message' => sprintf(__('Keys work together on this domain (score %s).', 'gsm-ai-vortex-chatbox'), $data['score'] ?? '-')]);
	}
	if (in_array('invalid-input-secret', $codes, true)) wp_send_json_error(['message' => __('The secret key is wrong.', 'gsm-ai-vortex-chatbox')]);
	wp_send_json_error(['message' => __('The secret key is valid, but it does not belong to this site key, or this domain is not added to the key.', 'gsm-ai-vortex-chatbox'), 'detail' => implode(', ', $codes)]);
}
