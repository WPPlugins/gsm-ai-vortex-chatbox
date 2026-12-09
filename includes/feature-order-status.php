<?php
/**
 * GSM Vortex - Feature "Order status in the chat" (2.78), off by default (author 2026-10-26)
 * - the customer asks where their order is -> the AI offers a small form ([ORDER_STATUS]); it never sees order data
 * - the server checks: order number AND billing email must both match -> ONLY the WooCommerce status ("Processing",
 *   "Completed"...) comes back - no address, phone, items, totals or dates (author: "nothing more")
 * - wrong number, wrong email, no such order: always the SAME message (nothing reveals that an order exists)
 * - same protection as the chat (bot gate) + at most 5 checks per hour per visitor; the email is not saved anywhere
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

function gsmVtxOrderStatusEnabled() {
	return get_option('gsmVtxOrderStatus', '0') === '1' && function_exists('wc_get_order');
}

add_action('admin_init', 'gsmVtxOrderStatusRegisterSettings');
function gsmVtxOrderStatusRegisterSettings() {
	register_setting('gsmVtxSettingsGroup', 'gsmVtxOrderStatus', ['default' => '0', 'sanitize_callback' => function ($v) { return $v ? '1' : '0'; }]);
}

function gsmVtxOrderStatusConfig() {
	if (!gsmVtxOrderStatusEnabled()) return [];
	$texts = [];
	foreach (['intro' => 'IntroText', 'number' => 'NumberText', 'email' => 'EmailText', 'button' => 'ButtonText'] as $key => $option) $texts[$key] = gsmVtxText('gsmVtxOrder' . $option);
	return ['orderStatus' => $texts];
}

function gsmVtxNormalizeOrderStatus(&$text) {
	$found = false;
	$text = preg_replace_callback('/\[ORDER_STATUS[^\]]*\]/i', function () use (&$found) {
		if ($found || !gsmVtxOrderStatusEnabled()) return '';
		$found = true;
		return '[ORDER_STATUS]';
	}, (string)$text);
	$text = rtrim($text);
	return $found;
}

/**
 * Status of the order with this number + billing email, or null. Order number as the customer sees it (plugins with
 * their own numbers are supported through WooCommerce's own order-tracking filter).
 */
function gsmVtxFindOrderStatus($number, $email) {
	if (!function_exists('wc_get_order')) return null;
	$number = ltrim(trim((string)$number), '#');
	$email = strtolower(trim((string)$email));
	if ($number === '' || !is_email($email)) return null;
	$orderId = absint(apply_filters('woocommerce_shortcode_order_tracking_order_id', $number));
	$order = $orderId ? wc_get_order($orderId) : null;
	if (!$order || $order->get_type() !== 'shop_order') return null;
	if ((string)$order->get_order_number() !== $number) return null;
	if (!hash_equals(strtolower((string)$order->get_billing_email()), $email)) return null;
	return wc_get_order_status_name($order->get_status());
}

add_action('wp_ajax_gsmVtxOrderStatusCheck', 'gsmVtxOrderStatusCheck');
add_action('wp_ajax_nopriv_gsmVtxOrderStatusCheck', 'gsmVtxOrderStatusCheck');
function gsmVtxOrderStatusCheck() {
	nocache_headers();
	if (!gsmVtxOrderStatusEnabled()) wp_send_json_error(['code' => 'off']);
	$gate = gsmVtxChatGate();
	if ($gate !== '') wp_send_json_error(['code' => $gate]);
	if (!gsmVtxHasConsent()) wp_send_json_error(['code' => 'consent']);
	# guessing protection: 5 checks per hour per IP address (right or wrong). 3.1.51: IP only - with the user agent in the key a
	# changed user agent was a fresh limit (wp.org review of the click counter, same pattern)
	$limitKey = 'gsm_vtx_ord_' . md5(gsmVtxGetVisitorData()['ip']);
	$count = (int)get_transient($limitKey);
	if ($count >= 5) wp_send_json_error(['code' => 'limit', 'message' => get_option('gsmVtxHourlyRateMsg', 'Hourly limit reached. Please try again later.')]);
	set_transient($limitKey, $count + 1, HOUR_IN_SECONDS);

	# public chat endpoint without a nonce (pages are cached): gated by gsmVtxChatGate() (chat token), consent and the hourly limit above
	$number = sanitize_text_field(wp_unslash($_POST['number'] ?? '')); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- see above
	$status = gsmVtxFindOrderStatus($number, sanitize_email(wp_unslash($_POST['email'] ?? ''))); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- see above
	if ($status === null) wp_send_json_error(['code' => 'not_found', 'message' => gsmVtxText('gsmVtxOrderNotFoundText')]);
	$template = gsmVtxText('gsmVtxOrderResultText');
	if (substr_count($template, '%') < 2) $template = gsmVtxTexts()['gsmVtxOrderResultText']['default']; // own text without both places
	wp_send_json_success(['message' => sprintf($template, '#' . ltrim($number, '#'), $status)]);
}
