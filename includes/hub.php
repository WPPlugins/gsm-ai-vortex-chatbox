<?php
/**
 * GSM Vortex - connection to the GSM Vortex hub (2.91).
 *
 * Not connected = locked mode (2.92, includes/locked.php): only the connect screen. Connected:
 * - the site keys come from the hub's connect flow (no copy / paste) and the hub can verify the domain;
 * - the plan comes as a signed manifest (Ed25519, hub public key pinned when connecting), cached in an option and
 *   refreshed in the background (wp-cron) - a page load never waits for the hub;
 * - the chat runs while the cached manifest says "serving" and has not expired (72 h without the hub).
 * Options: gsmVtxHubSiteKey, gsmVtxHubSecret, gsmVtxHubPublicKey, gsmVtxHubEdgeUrl, gsmVtxHubManifest,
 * gsmVtxHubCheckedAt, gsmVtxHubError. Hub address fixed in code; GSM_VTX_HUB_URL only for local development.
 */

if (!defined('ABSPATH')) exit;

require_once GSM_VTX_DIR . '/includes/hub-fingerprint.php';

/** Fixed hub address - no admin field (2.92): a changeable address would let anyone point the plugin at a fake hub.
 *  GSM_VTX_HUB_URL (local development only, e.g. the local mu-plugin) overrides it. */
function gsmVtxHubUrl() {
	return defined('GSM_VTX_HUB_URL') ? untrailingslashit(GSM_VTX_HUB_URL) : 'https://vortex.gsmwebsolutions.com';
}

function gsmVtxHubConnected() {
	return get_option('gsmVtxHubSiteKey', '') !== '' && get_option('gsmVtxHubSecret', '') !== '';
}

function gsmVtxHubHost() {
	$host = strtolower((string)wp_parse_url(home_url(), PHP_URL_HOST));
	return strpos($host, 'www.') === 0 ? substr($host, 4) : $host;
}

/** Request to the hub API signed with the site secret (see the hub's VerifySiteSignature). */
function gsmVtxHubRequest($method, $path, $body = '', $timeout = 8) {
	$ts = time();
	$base = $ts . "\n" . strtoupper($method) . "\n" . $path . "\n" . hash('sha256', $body);
	return wp_remote_request(gsmVtxHubUrl() . $path, [
		'method' => strtoupper($method),
		'timeout' => $timeout,
		'body' => $body === '' ? null : $body,
		'headers' => [
			'Content-Type' => 'application/json',
			'Accept' => 'application/json',
			'X-Vtx-Key' => get_option('gsmVtxHubSiteKey', ''),
			'X-Vtx-Ts' => (string)$ts,
			'X-Vtx-Sig' => hash_hmac('sha256', $base, get_option('gsmVtxHubSecret', '')),
			'X-Vtx-Host' => gsmVtxHubHost(), // the hub flags a site key used from another host
		],
	]);
}

/** Checks a signed envelope {payload, sig} with the pinned hub key; returns the payload array or null. */
function gsmVtxHubOpenEnvelope($env) {
	if (!is_array($env) || !isset($env['payload'], $env['sig']) || !is_string($env['payload'])) return null;
	if (!function_exists('sodium_crypto_sign_verify_detached') && is_readable(ABSPATH . WPINC . '/sodium_compat/autoload.php')) {
		require_once ABSPATH . WPINC . '/sodium_compat/autoload.php';
	}
	$pub = base64_decode((string)get_option('gsmVtxHubPublicKey', ''), true);
	$sig = base64_decode((string)$env['sig'], true);
	if (!function_exists('sodium_crypto_sign_verify_detached') || strlen((string)$pub) !== 32 || strlen((string)$sig) !== 64) return null;
	try {
		if (!sodium_crypto_sign_verify_detached($sig, $env['payload'], $pub)) return null;
	} catch (Throwable $e) {
		return null;
	}
	$m = json_decode($env['payload'], true);
	return is_array($m) && ($m['site_key'] ?? '') === get_option('gsmVtxHubSiteKey', '') ? $m : null;
}

/** The cached manifest, checked again on every read (an edited option is ignored). $fresh: read again after a refresh. */
function gsmVtxHubManifest($fresh = false) {
	static $m = false;
	if ($m === false || $fresh) $m = gsmVtxHubOpenEnvelope(get_option('gsmVtxHubManifest', null));
	return $m;
}

# 3.1.62 (author 2026-12-03): "first check, then hide". An expired copy of the plan is only old, not a "no": the site asks
# the hub again; only the hub's answer (a signed manifest with serving = false) hides the chat. When the hub cannot be
# reached the chat keeps running with the last plan for 7 more days (a lifetime plan can still be changed on the hub).
const GSM_VTX_HUB_GRACE = 7 * DAY_IN_SECONDS;

/**
 * Asks the hub for the plan again, at most once in 5 minutes. $wait: now (admin pages, last moment before hiding) or in
 * the background (visitors' pages - a visitor never waits for the hub). True when a fresh manifest arrived.
 */
function gsmVtxHubRecheck($wait) {
	if (time() - (int)get_option('gsmVtxHubRecheckAt', 0) < 300) return false;
	update_option('gsmVtxHubRecheckAt', time(), false);
	if (!$wait) {
		if (!wp_next_scheduled('gsm_vtx_hub_refresh_now')) wp_schedule_single_event(time(), 'gsm_vtx_hub_refresh_now');
		return false;
	}
	return gsmVtxHubRefresh();
}
add_action('gsm_vtx_hub_refresh_now', 'gsmVtxHubRefresh');

/** Until when an expired plan copy keeps the chat running while the hub cannot be reached (timestamp), or null. */
function gsmVtxHubGraceUntil($m = null) {
	$m = $m ?: gsmVtxHubManifest();
	$exp = $m ? strtotime($m['expires_at'] ?? '') : false;
	return $exp && $exp <= time() ? $exp + GSM_VTX_HUB_GRACE : null;
}

/**
 * Chat script + look from the GSM Vortex edge (2.93): ['js', 'js_sri', 'css', 'css_sri'] from the signed manifest, or null.
 * Only https addresses with a sha384 SRI hash - the browser checks the file against it.
 */
function gsmVtxChatAssets() {
	$a = (gsmVtxHubManifest() ?: [])['assets'] ?? null;
	if (!is_array($a)) return null;
	foreach (['js', 'css'] as $k) {
		if (!is_string($a[$k] ?? null) || strpos($a[$k], 'https://') !== 0) return null;
		if (!is_string($a[$k . '_sri'] ?? null) || !preg_match('~^sha384-[A-Za-z0-9+/]{64}$~', $a[$k . '_sri'])) return null;
	}
	return ['js' => $a['js'], 'js_sri' => $a['js_sri'], 'css' => $a['css'], 'css_sri' => $a['css_sri']];
}

/**
 * Chat only on a connected site whose manifest says "serving" (not connected = locked, 2.92). 3.1.62: an expired manifest
 * is checked with the hub first (see gsmVtxHubRecheck); without an answer it still counts for GSM_VTX_HUB_GRACE.
 */
function gsmVtxHubAllowsChat() {
	if (!gsmVtxHubConnected() || get_option('gsmVtxHubRevoked')) return false;
	$m = gsmVtxHubManifest();
	if (!$m || gsmVtxHubStagingLimitReached()) return false;
	if (strtotime($m['expires_at'] ?? '') > time()) return !empty($m['serving']);
	$grace = gsmVtxHubGraceUntil($m);
	// admin pages and the last moment before hiding: wait for the hub; visitors' pages: ask in the background
	if (gsmVtxHubRecheck((is_admin() && !wp_doing_ajax()) || time() >= $grace)) {
		$m = gsmVtxHubManifest(true);
		if ($m && strtotime($m['expires_at'] ?? '') > time()) return !empty($m['serving']);
		$grace = gsmVtxHubGraceUntil($m);
	}
	return $m && !empty($m['serving']) && time() < $grace;
}

/**
 * 3.1.62 (author 2026-12-03): "the first message and every second one after the plan copy expired checks whether the
 * license is there". Chat messages go straight to the AI, not through the hub - so while the copy is fresh nothing is
 * asked; once it expired, messages 1, 3, 5... ask the hub (3 s at most per request) before the AI call.
 */
function gsmVtxHubMessageCheck() {
	if (!gsmVtxHubConnected() || get_option('gsmVtxHubRevoked')) return;
	$m = gsmVtxHubManifest();
	if ($m && strtotime($m['expires_at'] ?? '') > time()) return;
	$n = (int)get_option('gsmVtxHubExpiredMsgs', 0) + 1;
	update_option('gsmVtxHubExpiredMsgs', $n, false);
	if ($n % 2 !== 1) return;
	update_option('gsmVtxHubRecheckAt', time(), false); // gsmVtxHubAllowsChat() does not ask a second time
	gsmVtxHubRefresh(3);
	gsmVtxHubManifest(true);
}

/** Background refresh: edge first (no hub database), hub API as a second try. Keeps the last good manifest on failure. */
function gsmVtxHubRefresh($timeout = 8) {
	if (!gsmVtxHubConnected()) return false;
	$timeout = max(1, (int)$timeout); // cron passes nothing; a chat message waits at most 3 s per request (3.1.62)
	$env = null;
	$edge = get_option('gsmVtxHubEdgeUrl', '');
	if ($edge !== '') {
		$r = wp_remote_get(trailingslashit($edge) . 'site/' . rawurlencode(get_option('gsmVtxHubSiteKey')) . '/manifest', ['timeout' => min(6, $timeout)]);
		if (!is_wp_error($r) && wp_remote_retrieve_response_code($r) === 200) $env = json_decode(wp_remote_retrieve_body($r), true);
	}
	# 3.1.54: an expired edge copy (the hub did not republish it) is no answer - ask the hub itself (local hub without a
	# scheduler hid the chat on 2026-11-26 although the plan was fine)
	$edgeManifest = gsmVtxHubOpenEnvelope($env);
	# 3.1.62: also an edge copy that is about to expire (the live hub republishes twice a day, its copies have 60 h+ left)
	if ($edgeManifest && strtotime($edgeManifest['expires_at'] ?? '') <= time() + 12 * HOUR_IN_SECONDS) $env = null;
	if (!gsmVtxHubOpenEnvelope($env)) {
		$r = gsmVtxHubRequest('GET', '/api/v1/site/manifest', '', $timeout);
		$env = !is_wp_error($r) && wp_remote_retrieve_response_code($r) === 200 ? json_decode(wp_remote_retrieve_body($r), true) : null;
		# 3.1.62: the hub itself says the site key is unknown (site removed on the hub) -> the chat hides at once, no grace;
		# a wrong clock or signature ('clock', 'bad_signature') is not a "no" and keeps the normal grace
		if (!is_wp_error($r) && wp_remote_retrieve_response_code($r) === 401 && (json_decode(wp_remote_retrieve_body($r), true)['error'] ?? '') === 'unknown_site') {
			update_option('gsmVtxHubRevoked', time(), false);
		}
	}
	update_option('gsmVtxHubCheckedAt', time(), false);
	if (!gsmVtxHubOpenEnvelope($env)) {
		update_option('gsmVtxHubError', __('The hub could not be reached - the last saved plan is used.', 'gsm-ai-vortex-chatbox'), false);
		return false;
	}
	update_option('gsmVtxHubManifest', $env, false);
	delete_option('gsmVtxHubError');
	delete_option('gsmVtxHubRevoked');
	delete_option('gsmVtxHubExpiredMsgs');
	// the edge address comes inside the signed manifest, so the hub can move the edge without a reconnect
	$m = gsmVtxHubOpenEnvelope($env);
	$edgeUrl = is_string($m['edge_url'] ?? null) ? esc_url_raw($m['edge_url']) : '';
	if ($edgeUrl !== '' && strpos($edgeUrl, 'https://') === 0 && $edgeUrl !== get_option('gsmVtxHubEdgeUrl', '')) update_option('gsmVtxHubEdgeUrl', $edgeUrl, false);
	return true;
}

add_action('gsm_vtx_hub_refresh', 'gsmVtxHubRefresh');
# every hour the hub also gets the plugin fingerprint (version, files hash, size, count) - a changed plugin is a risk signal
add_action('gsm_vtx_hub_refresh', function () {
	if (gsmVtxHubConnected()) gsmVtxHubRequest('POST', '/api/v1/site/heartbeat', wp_json_encode(['fp' => gsmVtxHubFingerprints(), 'version' => gsmVtxPluginVersion(), 'ai' => function_exists('gsmVtxAiHealthSummary') ? gsmVtxAiHealthSummary() : null]));
}, 20);
add_action('init', function () {
	if (gsmVtxHubConnected() && !wp_next_scheduled('gsm_vtx_hub_refresh')) wp_schedule_event(time() + 300, 'hourly', 'gsm_vtx_hub_refresh');
});

/** Domain check by the hub: ?gsm_vtx_hub=verify&key=..&challenge=.. -> HMAC of the challenge with this site's secret. */
add_action('init', function () {
	// Public server-to-server endpoint: no nonce, authenticated by the site key (hash_equals) and answered with an HMAC.
	// key / challenge are only compared and hashed - never stored or printed.
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	if (sanitize_key(wp_unslash($_GET['gsm_vtx_hub'] ?? '')) !== 'verify' || !gsmVtxHubConnected()) return;
	$key = sanitize_text_field(wp_unslash($_GET['key'] ?? ''));
	$challenge = sanitize_text_field(wp_unslash($_GET['challenge'] ?? ''));
	// phpcs:enable
	if (!hash_equals((string)get_option('gsmVtxHubSiteKey'), $key) || strlen($challenge) < 20 || strlen($challenge) > 100) {
		wp_send_json(['error' => 'unknown'], 404);
	}
	wp_send_json(['signature' => hash_hmac('sha256', $challenge, get_option('gsmVtxHubSecret')), 'version' => gsmVtxPluginVersion()]);
}, 1);

/**
 * One-way fingerprints for abuse checks on the hub (same person behind several trial accounts, shared AI keys,
 * modified plugin). Only sha256 hashes leave the site - never the key, email or files themselves.
 */
function gsmVtxHubFingerprints() {
	$h = function ($v) { return $v === '' ? null : hash('sha256', 'vtx|' . $v); };
	$aiKey = '';
	foreach (['gsmVtxGeminiKey', 'gsmVtxOpenaiKey', 'gsmVtxAnthropicKey'] as $o) { if (($v = (string)get_option($o, '')) !== '') { $aiKey = $v; break; } }
	if ($aiKey === '' && ($json = json_decode((string)get_option('gsmVtxServiceAccountJson', ''), true))) $aiKey = (string)($json['client_email'] ?? '');
	$plugin = gsmVtxPluginFingerprint(GSM_VTX_DIR); // every shipped file: hash + total size + count (hub-fingerprint.php)
	return [
		'fp_install' => $h(wp_salt('auth') . '|' . get_option('siteurl')),
		'fp_admin_email' => $h(strtolower((string)get_option('admin_email'))),
		'fp_ai_key' => $h($aiKey),
		'fp_plugin_files' => $plugin['hash'],
		'plugin_size' => $plugin['size'],
		'plugin_files' => $plugin['files'],
	];
}

/* ---------- staging domains (hub manifest kind = staging): diagonal "FREE FOR TESTING" stamp + monthly message cap ---------- */

function gsmVtxHubStaging() {
	$m = gsmVtxHubConnected() ? gsmVtxHubManifest() : null;
	return $m && ($m['kind'] ?? '') === 'staging' ? $m : null;
}

/** Messages this month on a staging domain (option, reset every month); reported to the hub in the background. */
function gsmVtxHubCountMessage() {
	if (!gsmVtxHubStaging()) return;
	$c = get_option('gsmVtxHubMsgCount', ['p' => '', 'n' => 0]);
	$period = gmdate('Y-m');
	$c = (is_array($c) && ($c['p'] ?? '') === $period) ? $c : ['p' => $period, 'n' => 0];
	$c['n']++;
	update_option('gsmVtxHubMsgCount', $c, false);
	if ($c['n'] % 10 === 0 && !wp_next_scheduled('gsm_vtx_hub_usage')) wp_schedule_single_event(time() + 5, 'gsm_vtx_hub_usage');
}

function gsmVtxHubStagingLimitReached() {
	$m = gsmVtxHubStaging();
	if (!$m || empty($m['message_limit'])) return false;
	$c = get_option('gsmVtxHubMsgCount', ['p' => '', 'n' => 0]);
	return is_array($c) && ($c['p'] ?? '') === gmdate('Y-m') && (int)$c['n'] >= (int)$m['message_limit'];
}

add_action('gsm_vtx_hub_usage', function () {
	$c = get_option('gsmVtxHubMsgCount', ['n' => 0]);
	gsmVtxHubRequest('POST', '/api/v1/site/usage', wp_json_encode(['messages_month' => (int)($c['n'] ?? 0)]));
});

function gsmVtxPluginVersion() {
	if (!function_exists('get_plugin_data')) require_once ABSPATH . 'wp-admin/includes/plugin.php';
	return (string)(get_plugin_data(GSM_VTX_FILE, false, false)['Version'] ?? '');
}

/**
 * Setup wizard progress (3.0.1): step 1 = GSM Vortex account (locked screen), then the wizard in admin-wizard.php.
 * $current = index of the current step; the account step is always done once the site is connected.
 */
function gsmVtxWizardProgress($current) {
	$steps = [__('Account', 'gsm-ai-vortex-chatbox'), __('Platform', 'gsm-ai-vortex-chatbox'), __('Connect', 'gsm-ai-vortex-chatbox'), __('Chat', 'gsm-ai-vortex-chatbox'), __('Protection', 'gsm-ai-vortex-chatbox'), __('Done', 'gsm-ai-vortex-chatbox')];
	echo '<ol class="gsm-vtx-wizard-progress">';
	foreach ($steps as $i => $label) {
		$cls = $i === 0 ? 'is-account' . ($current > 0 ? ' is-done' : ' is-current') : ($i === $current ? 'is-current' : '');
		echo '<li class="' . esc_attr(trim($cls)) . '">' . esc_html($label) . '</li>';
	}
	echo '</ol>';
}

function gsmVtxHubSettingsUrl($args = []) {
	return add_query_arg($args, admin_url('admin.php?page=gsm-vertex-ai-settings')) . '#gsm-vtx-card-hub';
}

/* ---------- admin actions (links, not forms - the card sits inside the settings form) ---------- */

add_action('admin_post_gsm_vtx_hub_connect', function () {
	if (!gsmVtxCan('settings')) wp_die('', 403);
	check_admin_referer('gsm_vtx_hub_connect');
	$state = wp_generate_password(32, false, false);
	set_transient('gsm_vtx_hub_state_' . get_current_user_id(), $state, 30 * MINUTE_IN_SECONDS);
	// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- to the fixed GSM Vortex hub address (gsmVtxHubUrl())
	wp_redirect(gsmVtxHubUrl() . '/connect?' . http_build_query([
		'lang' => gsmVtxLangShort(), // 2.98: the account opens in the plugin language
		'site' => gsmVtxHubHost(),
		'return' => admin_url('admin.php?page=gsm-vertex-ai-settings'),
		'state' => $state,
	]));
	exit;
});

/** Back from the hub with a one-time code: exchange it for the keys, ask the hub to verify the domain, load the plan. */
add_action('admin_init', function () {
	// The one-time "state" value (saved before the redirect to the hub, compared with hash_equals) is this flow's CSRF check.
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	if (!isset($_GET['gsm_vtx_hub_code'], $_GET['state']) || sanitize_key(wp_unslash($_GET['page'] ?? '')) !== 'gsm-vertex-ai-settings' || !gsmVtxCan('settings')) return;
	$state = get_transient('gsm_vtx_hub_state_' . get_current_user_id());
	delete_transient('gsm_vtx_hub_state_' . get_current_user_id());
	if (!$state || !hash_equals($state, sanitize_text_field(wp_unslash($_GET['state'])))) {
		wp_safe_redirect(gsmVtxHubSettingsUrl(['gsm_vtx_hub_msg' => 'state'])); exit;
	}
	$r = wp_remote_post(gsmVtxHubUrl() . '/api/v1/connect/exchange', [
		'timeout' => 10,
		'headers' => ['Accept' => 'application/json'],
		'body' => ['code' => sanitize_text_field(wp_unslash($_GET['gsm_vtx_hub_code'])), 'host' => gsmVtxHubHost()],
	]);
	// phpcs:enable
	$keys = !is_wp_error($r) && wp_remote_retrieve_response_code($r) === 200 ? json_decode(wp_remote_retrieve_body($r), true) : null;
	if (!is_array($keys) || empty($keys['site_key']) || empty($keys['secret']) || empty($keys['public_key'])) {
		wp_safe_redirect(gsmVtxHubSettingsUrl(['gsm_vtx_hub_msg' => 'exchange'])); exit;
	}
	update_option('gsmVtxHubSiteKey', sanitize_text_field($keys['site_key']), false);
	delete_option('gsmVtxHubRevoked'); // new keys: an old "unknown site" answer no longer counts
	update_option('gsmVtxHubSecret', (string)$keys['secret'], false);
	update_option('gsmVtxHubPublicKey', sanitize_text_field($keys['public_key']), false);
	update_option('gsmVtxHubEdgeUrl', esc_url_raw($keys['edge_url'] ?? ''), false);
	gsmVtxHubRequest('POST', '/api/v1/site/verify', wp_json_encode(['fp' => gsmVtxHubFingerprints()]));
	gsmVtxHubRefresh();
	// 3.0.1: account done -> the wizard goes on with the AI platform (not when a platform is already set up, e.g. reconnect).
	// Plain option check: in locked mode ai-providers.php is not loaded.
	$aiReady = false;
	foreach (['gsmVtxServiceAccountJson', 'gsmVtxGeminiKey', 'gsmVtxOpenaiKey', 'gsmVtxAnthropicKey'] as $o) $aiReady = $aiReady || trim((string)get_option($o, '')) !== '';
	if (!$aiReady) { wp_safe_redirect(admin_url('admin.php?page=gsm-vertex-ai-settings&gsm_vtx_wizard=1&gsm_vtx_hub_msg=connected')); exit; }
	wp_safe_redirect(gsmVtxHubSettingsUrl(['gsm_vtx_hub_msg' => 'connected'])); exit;
});

add_action('admin_post_gsm_vtx_hub_refresh', function () {
	if (!gsmVtxCan('settings')) wp_die('', 403);
	check_admin_referer('gsm_vtx_hub_refresh');
	wp_safe_redirect(gsmVtxHubSettingsUrl(['gsm_vtx_hub_msg' => gsmVtxHubRefresh() ? 'refreshed' : 'offline'])); exit;
});

add_action('admin_post_gsm_vtx_hub_dashboard', function () {
	if (!gsmVtxCan('settings')) wp_die('', 403);
	check_admin_referer('gsm_vtx_hub_dashboard');
	$r = gsmVtxHubRequest('POST', '/api/v1/site/login-link');
	$url = !is_wp_error($r) && wp_remote_retrieve_response_code($r) === 200 ? (string)(json_decode(wp_remote_retrieve_body($r), true)['url'] ?? '') : '';
	if (strpos($url, gsmVtxHubUrl() . '/') !== 0) { wp_safe_redirect(gsmVtxHubSettingsUrl(['gsm_vtx_hub_msg' => 'offline'])); exit; }
	// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- login link checked above to start with the fixed hub address
	wp_redirect($url); exit;
});

add_action('admin_post_gsm_vtx_hub_disconnect', function () {
	if (!gsmVtxCan('settings')) wp_die('', 403);
	check_admin_referer('gsm_vtx_hub_disconnect');
	foreach (['gsmVtxHubSiteKey', 'gsmVtxHubSecret', 'gsmVtxHubPublicKey', 'gsmVtxHubEdgeUrl', 'gsmVtxHubManifest', 'gsmVtxHubCheckedAt', 'gsmVtxHubError', 'gsmVtxHubRecheckAt', 'gsmVtxHubRevoked', 'gsmVtxHubExpiredMsgs'] as $o) delete_option($o);
	wp_clear_scheduled_hook('gsm_vtx_hub_refresh');
	wp_clear_scheduled_hook('gsm_vtx_hub_refresh_now');
	wp_safe_redirect(gsmVtxHubSettingsUrl(['gsm_vtx_hub_msg' => 'disconnected'])); exit;
});

# 2.92: the hub address is no longer an option - remove the old value once
add_action('admin_init', function () {
	if (get_option('gsmVtxHubUrl', null) !== null) delete_option('gsmVtxHubUrl');
});

/* ---------- the "GSM Vortex account" card (AI platform tab) ---------- */

function gsmVtxHubCard() {
	$link = function ($action) { return wp_nonce_url(admin_url('admin-post.php?action=' . $action), $action); };
	$msgs = [
		'connected' => [__('Connected. Your plan is loaded below.', 'gsm-ai-vortex-chatbox'), 'success'],
		'refreshed' => [__('Plan refreshed.', 'gsm-ai-vortex-chatbox'), 'success'],
		'disconnected' => [__('Disconnected - GSM Vortex is off on this site until you connect again.', 'gsm-ai-vortex-chatbox'), 'success'],
		'offline' => [__('The hub could not be reached. Try again in a minute.', 'gsm-ai-vortex-chatbox'), 'error'],
		'exchange' => [__('The connection was not completed (the code expired or the domain does not match). Start again.', 'gsm-ai-vortex-chatbox'), 'error'],
		'state' => [__('The connection was not started from this admin. Start again.', 'gsm-ai-vortex-chatbox'), 'error'],
	];
	$msg = $msgs[sanitize_key(wp_unslash($_GET['gsm_vtx_hub_msg'] ?? ''))] ?? null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view parameter

	gsmVtxCardStart(__('GSM Vortex account', 'gsm-ai-vortex-chatbox'), __('Connect this site to your GSM Vortex account: plan, renewal and the customer dashboard. Without a connection GSM Vortex stays off.', 'gsm-ai-vortex-chatbox'), ['id' => 'gsm-vtx-card-hub', 'search' => 'nalog hub pretplata paket obnova račun povezivanje account subscription plan renewal connect dashboard trial license']);
	if ($msg) echo '<div class="notice notice-' . esc_attr($msg[1]) . ' inline gsm-vtx-notice"><p>' . esc_html($msg[0]) . '</p></div>';

	if (!gsmVtxHubConnected()) {
		echo '<p>' . esc_html__('One click: create a free account (or log in) and this site connects by itself. The first domain gets a 30-day free trial, no card needed.', 'gsm-ai-vortex-chatbox') . '</p>';
		echo '<p><a class="button button-primary" href="' . esc_url($link('gsm_vtx_hub_connect')) . '">' . esc_html__('Connect / Create free account', 'gsm-ai-vortex-chatbox') . '</a></p>';
	} else {
		$serving = gsmVtxHubAllowsChat(); // first: it may ask the hub for a fresh plan (3.1.62)
		$m = gsmVtxHubManifest();
		$until = $m && !empty($m['until']) ? strtotime($m['until']) : null;
		$days = $until ? max(0, (int)ceil(($until - time()) / DAY_IN_SECONDS)) : null;
		$status = $m['status'] ?? '';
		$when = $status === 'trialing' ? __('Free trial ends', 'gsm-ai-vortex-chatbox') : ($status === 'canceled' ? __('Active until', 'gsm-ai-vortex-chatbox') : __('Next renewal', 'gsm-ai-vortex-chatbox'));
		echo '<table class="form-table gsm-vtx-hub-table" role="presentation"><tbody>';
		echo '<tr><th>' . esc_html__('Domain', 'gsm-ai-vortex-chatbox') . '</th><td><code>' . esc_html($m['host'] ?? gsmVtxHubHost()) . '</code></td></tr>';
		echo '<tr><th>' . esc_html__('Plan', 'gsm-ai-vortex-chatbox') . '</th><td><strong>' . esc_html($m['plan_name'] ?? '-') . '</strong> &nbsp; '
			. ($serving ? '<span class="gsm-vtx-hub-pill is-ok">' . esc_html__('Chat active', 'gsm-ai-vortex-chatbox') . '</span>' : '<span class="gsm-vtx-hub-pill is-bad">' . esc_html__('Chat hidden - plan not active', 'gsm-ai-vortex-chatbox') . '</span>') . '</td></tr>';
		$grace = $m && !empty($m['serving']) && !get_option('gsmVtxHubRevoked') ? gsmVtxHubGraceUntil($m) : null;
		if ($grace) {
			echo '<tr><th>' . esc_html__('Hub', 'gsm-ai-vortex-chatbox') . '</th><td><em>' . esc_html($serving
				/* translators: %s: date */
				? sprintf(__('The hub could not be reached - the chat keeps running with the last plan until %s.', 'gsm-ai-vortex-chatbox'), wp_date(get_option('date_format') . ' ' . get_option('time_format'), $grace))
				: __('The hub could not be reached for more than 7 days - the chat is hidden until it answers again.', 'gsm-ai-vortex-chatbox')) . '</em></td></tr>';
		}
		if (get_option('gsmVtxHubRevoked')) {
			echo '<tr><th>' . esc_html__('Why', 'gsm-ai-vortex-chatbox') . '</th><td>' . esc_html__('The hub does not know this site (it was removed from the account). Disconnect and connect again.', 'gsm-ai-vortex-chatbox') . '</td></tr>';
		} elseif (!$serving && !empty($m['reason'])) {
			echo '<tr><th>' . esc_html__('Why', 'gsm-ai-vortex-chatbox') . '</th><td>' . esc_html(ucfirst((string)$m['reason'])) . '</td></tr>';
		}
		if (($m['kind'] ?? '') === 'staging') {
			$c = get_option('gsmVtxHubMsgCount', ['p' => '', 'n' => 0]);
			$n = is_array($c) && ($c['p'] ?? '') === gmdate('Y-m') ? (int)$c['n'] : 0;
			/* translators: 1: messages used, 2: monthly limit */
			echo '<tr><th>' . esc_html__('Staging', 'gsm-ai-vortex-chatbox') . '</th><td>' . esc_html(sprintf(__('Free for testing: %1$d / %2$d chat messages this month. The site must stay hidden from search engines (noindex).', 'gsm-ai-vortex-chatbox'), $n, (int)($m['message_limit'] ?? 0))) . '</td></tr>';
		}
		if ($days !== null) {
			echo '<tr><th>' . esc_html($when) . '</th><td>' . esc_html(wp_date(get_option('date_format'), $until)) . ' &nbsp; <strong>'
				/* translators: %d: number of days */
				. esc_html(sprintf(_n('%d day left', '%d days left', $days, 'gsm-ai-vortex-chatbox'), $days)) . '</strong></td></tr>';
		} elseif ($m && in_array($status, ['lifetime'], true)) {
			echo '<tr><th>' . esc_html__('Renewal', 'gsm-ai-vortex-chatbox') . '</th><td>' . esc_html__('Never - lifetime plan', 'gsm-ai-vortex-chatbox') . '</td></tr>';
		}
		if ($status === 'trialing' && function_exists('gsmVtxTrialMailPreviewUrl')) {
			$sentFor = get_option('gsmVtxTrialMailSent');
			echo '<tr><th>' . esc_html__('Trial email', 'gsm-ai-vortex-chatbox') . '</th><td>'
				/* translators: %d: days before the end of the free trial */
				. esc_html(sprintf(__('%d days before the trial ends you get one email with what the chat did for your shop.', 'gsm-ai-vortex-chatbox'), GSM_VTX_TRIAL_MAIL_DAYS))
				. ($sentFor ? ' <strong>' . esc_html__('Sent.', 'gsm-ai-vortex-chatbox') . '</strong>' : '')
				. ' <a href="' . esc_url(gsmVtxTrialMailPreviewUrl()) . '" target="_blank" rel="noopener">' . esc_html__('Preview the email', 'gsm-ai-vortex-chatbox') . '</a></td></tr>';
		}
		if (!empty($m['gifted_months'])) {
			/* translators: %d: months */
			echo '<tr><th>' . esc_html__('Gifted', 'gsm-ai-vortex-chatbox') . '</th><td>' . esc_html(sprintf(_n('%d free month', '%d free months', (int)$m['gifted_months'], 'gsm-ai-vortex-chatbox'), (int)$m['gifted_months'])) . '</td></tr>';
		}
		$checked = (int)get_option('gsmVtxHubCheckedAt', 0);
		echo '<tr><th>' . esc_html__('Last check', 'gsm-ai-vortex-chatbox') . '</th><td>' . ($checked ? esc_html(wp_date(get_option('date_format') . ' ' . get_option('time_format'), $checked)) : '-')
			. (get_option('gsmVtxHubError') ? ' &nbsp; <em>' . esc_html(get_option('gsmVtxHubError')) . '</em>' : '') . '</td></tr>';
		echo '</tbody></table>';
		echo '<p class="gsm-vtx-hub-actions">'
			. '<a class="button button-primary" href="' . esc_url($link('gsm_vtx_hub_dashboard')) . '" target="_blank" rel="noopener">' . esc_html__('Open dashboard', 'gsm-ai-vortex-chatbox') . '</a> '
			. '<a class="button" href="' . esc_url($link('gsm_vtx_hub_refresh')) . '">' . esc_html__('Refresh', 'gsm-ai-vortex-chatbox') . '</a> '
			. '</p>';
		// disconnect: the console's own confirm panel (opens like a hatch), not the browser's confirm() box
		echo '<details class="gsm-vtx-hub-disconnect"><summary class="button">' . esc_html__('Disconnect', 'gsm-ai-vortex-chatbox') . '</summary>'
			. '<div class="gsm-vtx-hub-confirm" role="alertdialog" aria-label="' . esc_attr__('Disconnect this site?', 'gsm-ai-vortex-chatbox') . '">'
			. '<p class="gsm-vtx-hub-confirm-head">' . esc_html__('Disconnect this site?', 'gsm-ai-vortex-chatbox') . '</p>'
			. '<p>' . esc_html__('The chat and all GSM Vortex features switch off on this site until you connect again. Settings and statistics stay saved, and your account and the domain stay in your dashboard.', 'gsm-ai-vortex-chatbox') . '</p>'
			. '<p><a class="button gsm-vtx-hub-danger" href="' . esc_url($link('gsm_vtx_hub_disconnect')) . '">' . esc_html__('Yes, disconnect', 'gsm-ai-vortex-chatbox') . '</a> '
			. '<button type="button" class="button" data-vtx-close-details="1">' . esc_html__('Cancel', 'gsm-ai-vortex-chatbox') . '</button></p>'
			. '</div></details>';
	}
	gsmVtxCardEnd();
}
