<?php
/**
 * GSM Vortex - Bot gate: bot user agents, chat token, honeypot / reCAPTCHA check
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

/**
 * CHAT BOT GATE (2.71) - the chat is for people, every answer costs an AI request
 * Layers before the AI is called: automated browsers do not get the chat at all (navigator.webdriver, loader),
 * honeypot field, bot user agents, signed visitor token (issued only after someone touches the chat, valid 6 h,
 * bound to IP + user agent, not younger than 1 s), then the existing reCAPTCHA v3 + hourly limit. Admins skip only the
 * bot user agent check (tests run in automated browsers) - the signed token is required from everyone (3.1.64, wp.org review).
 */
function gsmVtxIsBotUserAgent($userAgent) {
	$ua = trim((string)$userAgent);
	return $ua === '' || (bool)preg_match('/bot|crawl|spider|slurp|curl|wget|python|httpclient|okhttp|headless|phantom|selenium|puppeteer|playwright|scrapy|go-http|java\/|libwww|axios|node-fetch/i', $ua);
}

function gsmVtxChatTokenHash($issued) {
	return substr(hash_hmac('sha256', $issued . '|' . gsmVtxGetVisitorData()['fingerprint'], wp_salt('nonce')), 0, 32);
}

add_action('wp_ajax_gsmVtxChatToken', 'gsmVtxChatToken');
add_action('wp_ajax_nopriv_gsmVtxChatToken', 'gsmVtxChatToken');
function gsmVtxChatToken() {
	nocache_headers();
	if (!current_user_can('manage_options') && gsmVtxIsBotUserAgent(sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'] ?? '')))) wp_send_json_error();
	$issued = time();
	wp_send_json_success($issued . '.' . gsmVtxChatTokenHash($issued));
}

# '' = let the message through, otherwise the reason (code for the chat script: token -> fetch a new one, fast -> retry)
function gsmVtxChatGate() {
	# public endpoints work on cached pages (no WP nonce): this signed visitor token (HMAC with the nonce salt) is the check,
	# for administrators too (3.1.64: no bypass, so their requests keep the same request-forgery protection)
	if (!empty($_POST['hp'])) return 'honeypot'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- honeypot field, only tested for being filled
	if (!current_user_can('manage_options') && gsmVtxIsBotUserAgent(sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'] ?? '')))) return 'bot';
	if (!preg_match('/^(\d{10})\.([a-f0-9]{32})$/', sanitize_text_field(wp_unslash($_POST['chat_token'] ?? '')), $m)) return 'token'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- this IS the token check (format validated by the regex)
	$age = time() - (int)$m[1];
	if ($age > 6 * HOUR_IN_SECONDS || !hash_equals(gsmVtxChatTokenHash((int)$m[1]), $m[2])) return 'token';
	if ($age < 1) return 'fast';
	return '';
}
