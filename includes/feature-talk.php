<?php
/**
 * GSM Vortex - Feature "Talk to the seller" (2.78), off by default (author 2026-10-26: WhatsApp + Viber, each one switched on
 * separately, one phone number for both, optional own number for Viber)
 * - button in the chat header (always) + the AI offers it under an answer ([TALK_SELLER]) when the customer wants a person
 *   or the chat cannot answer
 * - opens WhatsApp / Viber with a ready message - a summary WITHOUT an AI call: greeting, the customer's last question,
 *   the product / page they are on (link). Viber does not fill the text reliably everywhere -> the message is also
 *   copied to the clipboard ("paste it in Viber")
 * - the existing green WhatsApp button of another plugin is not touched
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

# calling code of the shop's country (WooCommerce) - a national number "060 ..." becomes "381 60 ..."
function gsmVtxTalkCountryCode() {
	$codes = ['RS' => '381', 'ME' => '382', 'XK' => '383', 'HR' => '385', 'SI' => '386', 'BA' => '387', 'MK' => '389', 'BG' => '359', 'HU' => '36', 'RO' => '40', 'AT' => '43', 'DE' => '49', 'CH' => '41', 'IT' => '39', 'GR' => '30', 'GB' => '44', 'FR' => '33', 'NL' => '31', 'SE' => '46', 'PL' => '48', 'CZ' => '420', 'SK' => '421', 'AL' => '355', 'US' => '1', 'CA' => '1'];
	$country = strtoupper(substr((string)get_option('woocommerce_default_country', ''), 0, 2));
	return $codes[$country] ?? '';
}

/**
 * Digits of an international number (381601234567); empty when it cannot be a phone number.
 * Author 2026-10-26: the field may hold a shortcode ([telephone] on one shop) or a fixed number. From a shortcode the
 * number of its tel: link is taken (else its text); a national number gets the shop country's code; "+381 0 60..."
 * (a 0 left after the country code) loses that 0.
 */
function gsmVtxTalkDigits($phone) {
	$phone = trim((string)$phone);
	if (strpos($phone, '[') !== false) {
		$html = do_shortcode($phone);
		$phone = preg_match('/href=["\']tel:([^"\']+)["\']/i', $html, $m) ? rawurldecode($m[1]) : wp_strip_all_tags($html);
		# a shortcode with several numbers ("060/..., 011/...") -> the first one
		$phone = trim(preg_split('/[,;|]/', $phone)[0]);
	}
	$international = preg_match('/^\s*(\+|00)/', $phone);
	$digits = preg_replace('/\D/', '', $phone);
	if (strpos($digits, '00') === 0) $digits = substr($digits, 2);
	$cc = gsmVtxTalkCountryCode();
	if (!$international && $cc && strpos($digits, '0') === 0) $digits = $cc . substr($digits, 1);
	elseif ($cc && strpos($digits, $cc . '0') === 0) $digits = $cc . substr($digits, strlen($cc) + 1);
	return strlen($digits) >= 8 && strlen($digits) <= 15 ? $digits : '';
}

# "+381 60 512 9466" style text of the number really used (shown under the field in the settings)
function gsmVtxTalkReadable($digits) {
	return $digits === '' ? '' : '+' . $digits;
}

function gsmVtxTalkChannels() {
	$phone = gsmVtxTalkDigits(get_option('gsmVtxTalkPhone', ''));
	$viber = gsmVtxTalkDigits(get_option('gsmVtxTalkViberPhone', '')) ?: $phone;
	$channels = [];
	if (get_option('gsmVtxTalkWhatsApp', '0') === '1' && $phone) $channels['whatsapp'] = $phone;
	if (get_option('gsmVtxTalkViber', '0') === '1' && $viber) $channels['viber'] = $viber;
	return $channels;
}

function gsmVtxTalkEnabled() {
	return (bool)gsmVtxTalkChannels();
}

add_action('admin_init', 'gsmVtxTalkRegisterSettings');
function gsmVtxTalkRegisterSettings() {
	$flag = ['default' => '0', 'sanitize_callback' => function ($v) { return $v ? '1' : '0'; }];
	register_setting('gsmVtxSettingsGroup', 'gsmVtxTalkWhatsApp', $flag);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxTalkViber', $flag);
	# a number, or a shortcode that prints one ([telephone]) - author 2026-10-26
	$phone = ['default' => '', 'sanitize_callback' => function ($v) {
		$v = trim(wp_strip_all_tags((string)$v));
		if (preg_match('/^\[[\w\-]+(\s[^\]]*)?\]$/', $v)) return mb_substr($v, 0, 100);
		return mb_substr(preg_replace('/[^\d+\s\-\/().]/', '', $v), 0, 30);
	}];
	register_setting('gsmVtxSettingsGroup', 'gsmVtxTalkPhone', $phone);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxTalkViberPhone', $phone);
	# working hours / reply note for both channels (author 2026-10-26: one field), shown above the buttons
	register_setting('gsmVtxSettingsGroup', 'gsmVtxTalkHours', ['default' => '', 'sanitize_callback' => function ($v) { return mb_substr(sanitize_textarea_field((string)$v), 0, 300); }]);
}

# window.gsmVtxChat additions (store page, only with at least one channel on and a number)
function gsmVtxTalkConfig() {
	$channels = gsmVtxTalkChannels();
	if (!$channels) return [];
	$texts = [];
	foreach (['button' => 'ButtonText', 'greeting' => 'GreetingText', 'question' => 'QuestionText', 'page' => 'PageText', 'copied' => 'CopiedText'] as $key => $option) $texts[$key] = gsmVtxText('gsmVtxTalk' . $option);
	return ['talk' => ['channels' => $channels, 'texts' => $texts, 'hours' => trim((string)get_option('gsmVtxTalkHours', ''))]];
}

# the AI's tag is kept only while the feature is on (the chat script turns it into WhatsApp / Viber buttons)
function gsmVtxNormalizeTalkSeller(&$text) {
	$found = false;
	$text = preg_replace_callback('/\[TALK_SELLER[^\]]*\]/i', function () use (&$found) {
		if ($found || !gsmVtxTalkEnabled()) return '';
		$found = true;
		return '[TALK_SELLER]';
	}, (string)$text);
	$text = rtrim($text);
	return $found;
}

/*
 * 3.1.42 (author 2026-11-18: "klikove na viber / whatsapp, kao separatne statistike"): a click on a WhatsApp / Viber
 * button of the chat is counted - per day for the Statistics tiles (option gsmVtxTalkDaily, also clicks before any chat
 * message) and on the visitor's conversation (talk_whatsapp / talk_viber, shown in View Chat). Only the click: whether the
 * message was really sent happens in the app. Test addresses are not counted; at most 10 clicks an hour per IP address and
 * 300 an hour for the whole site (3.1.51).
 */
function gsmVtxTalkChannelsAll() { return ['whatsapp', 'viber']; }

add_action('wp_ajax_gsmVtxTalkClick', 'gsmVtxTalkClick');
add_action('wp_ajax_nopriv_gsmVtxTalkClick', 'gsmVtxTalkClick');
function gsmVtxTalkClick() {
	# public counter like the add to cart action (no nonce: pages are cached, guests have no stable nonce; it only adds 1)
	$channel = sanitize_key(wp_unslash($_POST['channel'] ?? '')); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- public click counter, see above
	if (!in_array($channel, gsmVtxTalkChannelsAll(), true) || !get_option('gsmVtxStatsEnabled') || gsmVtxIsTestVisitor()) wp_send_json_success();
	$visitor = gsmVtxGetVisitorData();
	# 3.1.51 (wp.org review): the limit is keyed by the IP only (REMOTE_ADDR - the visitor cannot change it; the user agent
	# could), plus one cap for the whole site, so even many addresses cannot make endless transients / database writes
	$siteKey = 'gsm_vtx_talk_site_' . gmdate('YmdH');
	$siteClicks = (int)get_transient($siteKey);
	if ($siteClicks >= 300) wp_send_json_success();
	$limitKey = 'gsm_vtx_talk_' . md5($visitor['ip']);
	$clicks = (int)get_transient($limitKey);
	if ($clicks >= 10) wp_send_json_success();
	set_transient($limitKey, $clicks + 1, HOUR_IN_SECONDS);
	set_transient($siteKey, $siteClicks + 1, HOUR_IN_SECONDS);

	$daily = get_option('gsmVtxTalkDaily', []);
	$daily = is_array($daily) ? $daily : [];
	$day = current_time('Y-m-d');
	$daily[$day][$channel] = (int)($daily[$day][$channel] ?? 0) + 1;
	$keep = gmdate('Y-m-d', strtotime($day) - 800 * DAY_IN_SECONDS); // about two years, enough for "previous period" trends
	foreach (array_keys($daily) as $d) if ($d < $keep) unset($daily[$d]);
	ksort($daily);
	update_option('gsmVtxTalkDaily', $daily, false);

	global $wpdb;
	$table = $wpdb->prefix . 'gsm_vtx_sessions';
	$column = 'talk_' . $channel; // whitelisted above
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, counter update; the column name comes from the fixed channel list
	$hit = $wpdb->query($wpdb->prepare('UPDATE %i SET %i = %i + 1 WHERE session_id = %s', $table, $column, $column, $visitor['fingerprint']));
	# IP changed since the conversation started (mobile networks): count it on the conversation from the cookie
	$assist = gsmVtxAssistGet();
	if (!$hit && $assist && $assist['row']) $wpdb->query($wpdb->prepare('UPDATE %i SET %i = %i + 1 WHERE id = %d', $table, $column, $column, $assist['row']));
	// phpcs:enable
	wp_send_json_success();
}

/** Clicks on WhatsApp / Viber in a period (Y-m-d, both days included): ['whatsapp' => n, 'viber' => n]. */
function gsmVtxTalkCounts($start, $end) {
	$out = array_fill_keys(gsmVtxTalkChannelsAll(), 0);
	$daily = get_option('gsmVtxTalkDaily', []);
	foreach (is_array($daily) ? $daily : [] as $day => $n) {
		if ($day < $start || $day > $end || !is_array($n)) continue;
		foreach ($out as $ch => $sum) $out[$ch] = $sum + (int)($n[$ch] ?? 0);
	}
	return $out;
}
