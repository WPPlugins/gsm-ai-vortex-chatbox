<?php
/**
 * GSM Vortex - Feature "Waiting list - notify me when it is back" (2.82), off by default (agreed with the author
 * 2026-10-27 / 2026-10-30)
 * - a customer asks for a product that is out of stock -> the chat offers "Notify me when it is back"
 *   ([WAITLIST id="..."], the server keeps it only for a real out-of-stock product); the customer leaves ONLY an email
 *   (+ consent), only in the chat
 * - the seller gets an email right away ("a customer is waiting for X") - a real sales signal, what to order
 * - when the product is back in stock the customer gets ONE email automatically (in the language of the site they used,
 *   look "Shop colors" by default) and the entry is marked notified; an order with that email + product afterwards
 *   counts as "bought after the notice"
 * - after N days (30 by default) without a purchase an entry EXPIRES (3.1.52: a missed chance, red) - waiting ones N days
 *   after joining, notified ones N days after the email; expired ones are deleted N days later, bought ones 2 x N days after the email
 * - 3.1.52 admin: menu numbers (yellow waiting / green sent / red expired), tabs, send again, bulk delete, product list mark
 * - submenu "Waiting list" while the feature is on; a part "Waiting list" for Reports (who waits for what, how long)
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

function gsmVtxWaitlistEnabled() {
	return get_option('gsmVtxWaitlist', '0') === '1' && class_exists('WooCommerce');
}

add_action('admin_init', 'gsmVtxWaitlistRegisterSettings');
function gsmVtxWaitlistRegisterSettings() {
	register_setting('gsmVtxSettingsGroup', 'gsmVtxWaitlist', ['default' => '0', 'sanitize_callback' => function ($v) { return $v ? '1' : '0'; }]);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxWaitlistDays', ['default' => 30, 'sanitize_callback' => function ($v) { return max(1, min(365, (int)$v ?: 30)); }]);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxWaitlistEmail', ['default' => '', 'sanitize_callback' => function ($v) {
		return implode(', ', array_filter(array_map('trim', preg_split('/[,;\s]+/', (string)$v)), 'is_email'));
	}]);
	# one look for both emails, customer and seller (author 2026-10-30: two looks were confusing)
	register_setting('gsmVtxSettingsGroup', 'gsmVtxWaitlistMailTheme', ['default' => 'shop:light', 'sanitize_callback' => 'gsmVtxMailThemeSanitize']);
}

function gsmVtxWaitlistDays() { return max(1, min(365, (int)get_option('gsmVtxWaitlistDays', 30) ?: 30)); }

# who gets "a customer is waiting": own addresses, otherwise the inquiry / WooCommerce new-order recipients
function gsmVtxWaitlistRecipients() {
	$own = trim((string)get_option('gsmVtxWaitlistEmail', ''));
	return $own !== '' ? $own : gsmVtxInquiryRecipients();
}

function gsmVtxWaitlistTable() { global $wpdb; return $wpdb->prefix . 'gsm_vtx_waitlist'; }

# texts for the chat script (store page, only when the feature is on)
function gsmVtxWaitlistConfig() {
	if (!gsmVtxWaitlistEnabled()) return [];
	$texts = [];
	foreach (['button' => 'ButtonText', 'intro' => 'IntroText', 'email' => 'EmailText', 'consent' => 'ConsentText', 'send' => 'SendText', 'done' => 'DoneText', 'invalid' => 'InvalidText'] as $key => $option) $texts[$key] = gsmVtxText('gsmVtxWaitlist' . $option);
	return ['waitlist' => $texts];
}

# real out-of-stock product of this shop (published, not a variation)
function gsmVtxWaitlistProduct($id) {
	$product = function_exists('wc_get_product') ? wc_get_product((int)$id) : null;
	if (!$product || $product->is_type('variation') || $product->get_status() !== 'publish') return null;
	return $product;
}

/**
 * The AI's tag -> a safe one for the chat script, only for a real out-of-stock product while the feature is on.
 * Returns the product id or null.
 */
function gsmVtxNormalizeWaitlist(&$text) {
	$found = null;
	$text = preg_replace_callback('/\[WAITLIST\b([^\]]*)\]/i', function ($m) use (&$found) {
		if ($found !== null || !gsmVtxWaitlistEnabled() || !preg_match('/id\s*=\s*\\\\?"?(\d+)/', $m[1], $id)) return '';
		$product = gsmVtxWaitlistProduct($id[1]);
		if (!$product || $product->is_in_stock()) return '';
		$found = $product->get_id();
		return '[WAITLIST id="' . $found . '"]';
	}, (string)$text);
	$text = rtrim($text);
	return $found;
}

/**
 * One entry: 'ok' (also when this email already waits for this product), or an error code: off | product | email
 */
function gsmVtxWaitlistAdd($productId, $email, $locale = '') {
	if (!gsmVtxWaitlistEnabled()) return 'off';
	$product = gsmVtxWaitlistProduct($productId);
	if (!$product || $product->is_in_stock()) return 'product';
	$email = strtolower(trim(sanitize_email((string)$email)));
	if (!is_email($email)) return 'email';
	global $wpdb;
	$table = gsmVtxWaitlistTable();
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); gsmVtxWaitlistTable() is $wpdb->prefix + fixed name, every value through prepare() (placeholders only)
	$waiting = $wpdb->get_var($wpdb->prepare("SELECT id FROM %i WHERE product_id = %d AND email = %s AND status = 'waiting'", $table, $product->get_id(), $email));
	// phpcs:enable
	if ($waiting) return 'ok';
	$visitor = gsmVtxGetVisitorData();
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); gsmVtxWaitlistTable() is $wpdb->prefix + fixed name, every value through prepare() (placeholders only)
	$wpdb->insert($table, [
		'created' => current_time('mysql'), 'product_id' => $product->get_id(), 'email' => $email,
		'locale' => isset(gsmVtxMailLocales()[$locale]) ? $locale : (isset(gsmVtxMailLocales()[get_locale()]) ? get_locale() : 'en_US'),
		'session_id' => $visitor['fingerprint'], 'ip_address' => $visitor['ip'], 'status' => 'waiting',
	], ['%s', '%d', '%s', '%s', '%s', '%s', '%s']);
	// phpcs:enable
	gsmVtxWaitlistCountsFlush();
	gsmVtxWaitlistSellerEmail($product, $email);
	return 'ok';
}

add_action('wp_ajax_gsmVtxWaitlistSubmit', 'gsmVtxWaitlistSubmit');
add_action('wp_ajax_nopriv_gsmVtxWaitlistSubmit', 'gsmVtxWaitlistSubmit');
function gsmVtxWaitlistSubmit() {
	nocache_headers();
	if (!gsmVtxWaitlistEnabled()) wp_send_json_error(['code' => 'off']);
	# same protection as the chat: honeypot, bot user agents, signed visitor token, the site's consent
	$gate = gsmVtxChatGate();
	if ($gate !== '') wp_send_json_error(['code' => $gate]);
	if (!gsmVtxHasConsent()) wp_send_json_error(['code' => 'consent']);
	$limitKey = 'gsm_vtx_wait_' . md5(sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'] ?? '')));
	$count = (int)get_transient($limitKey);
	if ($count >= 5) wp_send_json_error(['code' => 'limit', 'message' => get_option('gsmVtxHourlyRateMsg', 'Hourly limit reached. Please try again later.')]);
	// Public chat endpoint without a nonce on purpose (store pages are cached, a nonce would expire): protected by
	// gsmVtxChatGate() (honeypot, bot check, signed visitor token), the consent check and the hourly limit above.
	// phpcs:disable WordPress.Security.NonceVerification.Missing
	if (empty($_POST['consent'])) wp_send_json_error(['code' => 'consent', 'message' => gsmVtxText('gsmVtxWaitlistConsentText')]);
	$result = gsmVtxWaitlistAdd(absint(wp_unslash($_POST['product'] ?? 0)), sanitize_email(wp_unslash($_POST['email'] ?? '')), get_locale());
	// phpcs:enable WordPress.Security.NonceVerification.Missing
	if ($result === 'email') wp_send_json_error(['code' => 'email', 'message' => gsmVtxText('gsmVtxWaitlistInvalidText')]);
	if ($result !== 'ok') wp_send_json_error(['code' => $result]);
	set_transient($limitKey, $count + 1, HOUR_IN_SECONDS);
	wp_send_json_success(['message' => gsmVtxText('gsmVtxWaitlistDoneText')]);
}

# ---------- emails ----------

# '' ("Same as the admin theme") = the same rule as the inquiry email (theme picker / admin theme)
function gsmVtxWaitlistMailTheme() {
	$own = (string)get_option('gsmVtxWaitlistMailTheme', 'shop:light');
	return $own === '' ? gsmVtxInquiryMailTheme() : (gsmVtxMailThemeParse($own) ?: ['shop', 'light']);
}

# the seller's email has the same look as the customer's (one "Email look" for the feature)
function gsmVtxWaitlistSellerMailTheme() {
	return gsmVtxWaitlistMailTheme();
}

# [subject, html] of the email to the customer (texts with the "waitlist email" context)
function gsmVtxWaitlistCustomerMail($product, $theme, $mode) {
	$site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
	$p = gsmVtxMailPalette($theme, $mode);
	$e = 'esc_html';
	$font = 'font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;';
	$url = get_permalink($product->get_id());
	$img = wp_get_attachment_image_url($product->get_image_id(), 'woocommerce_thumbnail');
	$h = '<div style="background:' . $p['outer'] . ';padding:24px 12px;' . $font . '"><div style="max-width:560px;margin:0 auto;background:' . $p['body'] . ';border-radius:14px;border:1px solid ' . $p['line'] . ';overflow:hidden;">';
	$h .= '<div style="background:' . $p['head'] . ';' . $p['headImage'] . 'color:' . $p['headText'] . ';padding:22px 26px;"><div style="font-size:12px;letter-spacing:.08em;text-transform:uppercase;color:' . $p['headMuted'] . ';font-weight:600;">' . $e($site) . '</div>';
	$h .= '<div style="font-size:21px;font-weight:800;margin-top:6px;">' . $e(_x('Good news - it is back in stock!', 'waitlist email', 'gsm-ai-vortex-chatbox')) . '</div></div>';
	$h .= '<div style="padding:22px 26px;font-size:15px;color:' . $p['text'] . ';line-height:1.55;">';
	/* translators: %s: site name */
	$h .= '<p style="margin:0 0 16px;">' . $e(sprintf(_x('The product you were waiting for is available again at %s:', 'waitlist email', 'gsm-ai-vortex-chatbox'), $site)) . '</p>';
	$h .= '<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;background:' . $p['tile'] . ';border:1px solid ' . $p['line'] . ';border-radius:10px;"><tr>';
	if ($img) $h .= '<td style="padding:12px;width:96px;" valign="top"><img src="' . esc_url($img) . '" width="96" alt="" style="display:block;border-radius:8px;max-width:96px;height:auto;"></td>';
	$h .= '<td style="padding:12px 14px;" valign="middle"><a href="' . esc_url($url) . '" style="color:' . $p['text'] . ';font-weight:700;font-size:16px;text-decoration:none;">' . $e($product->get_name()) . '</a>';
	$price = wp_strip_all_tags(html_entity_decode($product->get_price_html(), ENT_QUOTES, 'UTF-8'));
	if ($price !== '') $h .= '<div style="margin-top:4px;color:' . $p['muted'] . ';font-size:14px;">' . $e($price) . '</div>';
	$h .= '</td></tr></table>';
	$h .= '<p style="margin:20px 0 0;"><a href="' . esc_url($url) . '" style="display:inline-block;background:' . $p['accent'] . ';color:' . $p['onAccent'] . ';text-decoration:none;font-weight:700;font-size:15px;padding:12px 20px;border-radius:9px;">' . $e(_x('View the product', 'waitlist email', 'gsm-ai-vortex-chatbox')) . '</a></p>';
	/* translators: %s: site address */
	$h .= '<p style="margin:22px 0 0;font-size:12px;color:' . $p['faint'] . ';">' . $e(sprintf(_x('You get this email once, because you asked for it in the chat on %s. Stock may run out again.', 'waitlist email', 'gsm-ai-vortex-chatbox'), home_url('/'))) . '</p>';
	$h .= '</div></div></div>';
	/* translators: %s: product name */
	return [sprintf(_x('%s is back in stock', 'waitlist email', 'gsm-ai-vortex-chatbox'), $product->get_name()), $h];
}

# [subject, html] of the email to the seller
function gsmVtxWaitlistSellerMail($product, $email, $waitingCount, $theme, $mode) {
	$site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
	$p = gsmVtxMailPalette($theme, $mode);
	$e = 'esc_html';
	$font = 'font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;';
	$link = 'color:' . $p['accent'] . ';text-decoration:none;';
	$label = 'color:' . $p['muted'] . ';padding:4px 14px 4px 0;vertical-align:top;white-space:nowrap;';
	$h = '<div style="background:' . $p['outer'] . ';padding:24px 12px;' . $font . '"><div style="max-width:600px;margin:0 auto;background:' . $p['body'] . ';border-radius:14px;border:1px solid ' . $p['line'] . ';overflow:hidden;">';
	$h .= '<div style="background:' . $p['head'] . ';' . $p['headImage'] . 'color:' . $p['headText'] . ';padding:22px 26px;"><div style="font-size:12px;letter-spacing:.08em;text-transform:uppercase;color:' . $p['headMuted'] . ';font-weight:600;">' . $e($site) . ' · GSM Vortex</div>';
	$h .= '<div style="font-size:21px;font-weight:800;margin-top:6px;">' . $e(_x('A customer is waiting for a product', 'waitlist email', 'gsm-ai-vortex-chatbox')) . '</div></div>';
	$h .= '<div style="padding:22px 26px;font-size:15px;color:' . $p['text'] . ';line-height:1.55;"><table role="presentation" style="font-size:14px;border-collapse:collapse;color:' . $p['text'] . ';">';
	$h .= '<tr><td style="' . $label . '">' . $e(_x('Product', 'waitlist email', 'gsm-ai-vortex-chatbox')) . '</td><td><a style="' . $link . 'font-weight:700;" href="' . esc_url(get_permalink($product->get_id())) . '">' . $e($product->get_name()) . '</a></td></tr>';
	$h .= '<tr><td style="' . $label . '">' . $e(_x('Customer email', 'waitlist email', 'gsm-ai-vortex-chatbox')) . '</td><td><a style="' . $link . '" href="mailto:' . esc_attr($email) . '">' . $e($email) . '</a></td></tr>';
	$h .= '<tr><td style="' . $label . '">' . $e(_x('Waiting for it now', 'waitlist email', 'gsm-ai-vortex-chatbox')) . '</td><td><strong>' . $e(number_format_i18n($waitingCount)) . '</strong></td></tr></table>';
	$h .= '<p style="margin:16px 0 0;font-size:14px;color:' . $p['muted'] . ';">' . $e(_x('When the product is back in stock, the customer gets an email automatically.', 'waitlist email', 'gsm-ai-vortex-chatbox')) . '</p>';
	$h .= '</div></div></div>';
	/* translators: %s: product name */
	return [sprintf(_x('Waiting list: %s', 'waitlist email', 'gsm-ai-vortex-chatbox'), $product->get_name()), $h];
}

function gsmVtxWaitlistWaitingCount($productId) {
	global $wpdb;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); gsmVtxWaitlistTable() is $wpdb->prefix + fixed name, every value through prepare() (placeholders only)
	return (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE product_id = %d AND status = 'waiting'", gsmVtxWaitlistTable(), (int)$productId));
	// phpcs:enable
}

function gsmVtxWaitlistSellerEmail($product, $email) {
	[$theme, $mode] = gsmVtxWaitlistSellerMailTheme();
	$count = gsmVtxWaitlistWaitingCount($product->get_id());
	[$subject, $h] = gsmVtxInquiryInLanguage(gsmVtxInquiryMailLocale(), function () use ($product, $email, $count, $theme, $mode) { return gsmVtxWaitlistSellerMail($product, $email, $count, $theme, $mode); });
	return wp_mail(array_map('trim', explode(',', gsmVtxWaitlistRecipients())), $subject, $h, ['Content-Type: text/html; charset=UTF-8', 'Reply-To: <' . $email . '>']);
}

# ---------- back in stock -> one email per waiting customer (a minute later, not while the admin saves the product) ----------

add_action('woocommerce_product_set_stock_status', 'gsmVtxWaitlistStockChanged', 10, 3);
add_action('woocommerce_variation_set_stock_status', 'gsmVtxWaitlistStockChanged', 10, 3);
function gsmVtxWaitlistStockChanged($id, $status, $product = null) {
	if ($status !== 'instock' || !get_option('gsmVtxWaitlist')) return;
	$product = $product ?: wc_get_product($id);
	$parentId = ($product && $product->is_type('variation')) ? $product->get_parent_id() : (int)$id;
	if (!gsmVtxWaitlistWaitingCount($parentId)) return;
	if (!wp_next_scheduled('gsm_vtx_waitlist_send', [$parentId])) wp_schedule_single_event(time() + 60, 'gsm_vtx_waitlist_send', [$parentId]);
}

add_action('gsm_vtx_waitlist_send', 'gsmVtxWaitlistSend');
function gsmVtxWaitlistSend($productId) {
	$product = gsmVtxWaitlistProduct($productId);
	if (!$product || !$product->is_in_stock()) return 0;
	global $wpdb;
	$sent = 0;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); gsmVtxWaitlistTable() is $wpdb->prefix + fixed name, every value through prepare() (placeholders only)
	$rows = $wpdb->get_results($wpdb->prepare("SELECT id, email, locale FROM %i WHERE product_id = %d AND status = 'waiting' ORDER BY id LIMIT 200", gsmVtxWaitlistTable(), $product->get_id()));
	// phpcs:enable
	foreach ((array)$rows as $row) if (gsmVtxWaitlistMailRow($row, $product)) $sent++;
	return $sent;
}

/**
 * The "back in stock" email to one entry -> notified now (3.1.52: also "Send again" from the admin page - for a notified
 * or expired entry the customer gets the email once more; an order already matched stays).
 */
function gsmVtxWaitlistMailRow($row, $product) {
	[$theme, $mode] = gsmVtxWaitlistMailTheme();
	[$subject, $h] = gsmVtxInquiryInLanguage($row->locale ?: 'en_US', function () use ($product, $theme, $mode) { return gsmVtxWaitlistCustomerMail($product, $theme, $mode); });
	if (!wp_mail($row->email, $subject, $h, ['Content-Type: text/html; charset=UTF-8'])) return false;
	global $wpdb;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); gsmVtxWaitlistTable() is $wpdb->prefix + fixed name, every value through prepare() (placeholders only)
	$wpdb->update(gsmVtxWaitlistTable(), ['status' => 'notified', 'notified' => current_time('mysql'), 'expired' => '0000-00-00 00:00:00'], ['id' => (int)$row->id], ['%s', '%s', '%s'], ['%d']);
	// phpcs:enable
	gsmVtxWaitlistCountsFlush();
	return true;
}

# ---------- an order after the email = "bought after the notice" ----------

add_action('woocommerce_checkout_order_processed', function ($orderId) { gsmVtxWaitlistMatchOrder(wc_get_order($orderId)); }, 20);
add_action('woocommerce_store_api_checkout_order_processed', 'gsmVtxWaitlistMatchOrder', 20);
function gsmVtxWaitlistMatchOrder($order) {
	if (!$order || !is_object($order) || !get_option('gsmVtxWaitlist')) return 0;
	$email = strtolower(trim((string)$order->get_billing_email()));
	if (!is_email($email)) return 0;
	$ids = [];
	foreach ($order->get_items() as $item) if (is_callable([$item, 'get_product_id'])) $ids[] = (int)$item->get_product_id();
	if (!$ids) return 0;
	global $wpdb;
	$ids = array_values(array_map('intval', $ids));
	$in = implode(', ', array_fill(0, count($ids), '%d'));
	# 3.1.52: an expired entry (email sent, no order within N days) that buys later still counts - it becomes notified + bought
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own plugin table; $in is one %d placeholder per product id
	$matched = (int)$wpdb->query($wpdb->prepare("UPDATE %i SET order_id = %d, status = 'notified', expired = '0000-00-00 00:00:00' WHERE email = %s AND order_id = 0 AND (status = 'notified' OR (status = 'expired' AND notified > '0000-00-00 00:00:00')) AND product_id IN ($in)", array_merge([gsmVtxWaitlistTable(), $order->get_id(), $email], $ids)));
	if ($matched) gsmVtxWaitlistCountsFlush();
	return $matched;
}

# ---------- after N days: expired (missed chance), after N more days deleted ----------

add_action('init', function () {
	if (get_option('gsmVtxWaitlist') && !wp_next_scheduled('gsm_vtx_waitlist_cleanup')) wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'gsm_vtx_waitlist_cleanup');
});
add_action('gsm_vtx_waitlist_cleanup', 'gsmVtxWaitlistCleanup');
/**
 * 3.1.52 (author 2026-11-25): entries are no longer simply deleted - a missed chance must be visible.
 * waiting N days (never back in stock) or notified N days without an order -> expired (red);
 * expired -> deleted N days after expiring; bought (notified + order) -> deleted 2 x N days after the email.
 * Returns ['expired' => n, 'deleted' => n].
 */
function gsmVtxWaitlistCleanup() {
	global $wpdb;
	$table = gsmVtxWaitlistTable();
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); gsmVtxWaitlistTable() is $wpdb->prefix + fixed name, every value through prepare() (placeholders only)
	if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) return ['expired' => 0, 'deleted' => 0];
	# site-local time minus N days: strtotime() and gmdate() both run in UTC (WordPress sets PHP to UTC), so the local
	# wall-clock value from current_time('mysql') is kept as is - same result as date() had
	$now = current_time('mysql');
	$days = gsmVtxWaitlistDays() * DAY_IN_SECONDS;
	$before = gmdate('Y-m-d H:i:s', strtotime($now) - $days);
	$beforeTwice = gmdate('Y-m-d H:i:s', strtotime($now) - 2 * $days);
	$deleted = (int)$wpdb->query($wpdb->prepare("DELETE FROM %i WHERE (status = 'expired' AND expired < %s) OR (status = 'notified' AND order_id > 0 AND notified < %s)", $table, $before, $beforeTwice));
	$expired = (int)$wpdb->query($wpdb->prepare("UPDATE %i SET status = 'expired', expired = %s WHERE (status = 'waiting' AND created < %s) OR (status = 'notified' AND order_id = 0 AND notified < %s)", $table, $now, $before, $before));
	// phpcs:enable
	if ($deleted || $expired) gsmVtxWaitlistCounts(true);
	return ['expired' => $expired, 'deleted' => $deleted];
}

# ---------- numbers: menu, product list, admin page, reports ----------

/**
 * Status numbers for the menu badges, the tabs and the product list (test visitors left out), cached 10 minutes.
 * ['waiting', 'sent', 'bought', 'expired', 'products' => [product id => waiting]] - sent = every email sent (bought too).
 */
function gsmVtxWaitlistCounts($fresh = false) {
	$cached = $fresh ? false : get_transient('gsm_vtx_waitlist_counts');
	if (is_array($cached)) return $cached;
	global $wpdb;
	$table = gsmVtxWaitlistTable();
	$out = ['waiting' => 0, 'sent' => 0, 'bought' => 0, 'expired' => 0, 'products' => []];
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own plugin table, cached in a transient; $test holds only %s placeholders, every value goes through prepare()
	if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table) {
		[$test, $args] = gsmVtxTestIpsWhere();
		$row = $wpdb->get_row($wpdb->prepare("SELECT SUM(status = 'waiting') AS waiting, SUM(status = 'notified') AS sent, SUM(status = 'notified' AND order_id > 0) AS bought, SUM(status = 'expired') AS expired FROM %i WHERE 1$test", array_merge([$table], $args)));
		foreach (['waiting', 'sent', 'bought', 'expired'] as $k) $out[$k] = (int)($row->$k ?? 0);
		foreach ((array)$wpdb->get_results($wpdb->prepare("SELECT product_id, COUNT(*) AS n FROM %i WHERE status = 'waiting'$test GROUP BY product_id", array_merge([$table], $args))) as $r) $out['products'][(int)$r->product_id] = (int)$r->n;
	}
	// phpcs:enable
	set_transient('gsm_vtx_waitlist_counts', $out, 10 * MINUTE_IN_SECONDS);
	return $out;
}
function gsmVtxWaitlistCountsFlush() { delete_transient('gsm_vtx_waitlist_counts'); }

/**
 * Per product: waiting now (+ since when), notified and bought in the period, expired now, stock. Test visitors left out.
 * [['id', 'name', 'url', 'waiting', 'oldest', 'notified', 'bought', 'expired', 'in_stock'], ...] - most waiting first
 */
function gsmVtxWaitlistSummary($start = null, $end = null, $limit = 50) {
	global $wpdb;
	$table = gsmVtxWaitlistTable();
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); gsmVtxWaitlistTable() is $wpdb->prefix + fixed name, every value through prepare() (placeholders only)
	if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) return [];
	// phpcs:enable
	[$test, $args] = gsmVtxTestIpsWhere();
	$period = '';
	$periodArgs = [];
	if ($start) { $period = ' AND notified >= %s AND notified <= %s'; $periodArgs = [$start . ' 00:00:00', $end . ' 23:59:59']; }
	// $period / $test hold only %s placeholders, every value goes through prepare()
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own plugin table, live data; dynamic placeholder lists, see above
	$rows = $wpdb->get_results($wpdb->prepare("SELECT product_id, SUM(status = 'waiting') AS waiting, MIN(IF(status = 'waiting', created, NULL)) AS oldest,
		SUM(status = 'notified'$period) AS notified, SUM(status = 'notified' AND order_id > 0$period) AS bought, SUM(status = 'expired') AS expired
		FROM %i WHERE 1$test GROUP BY product_id ORDER BY waiting DESC, notified DESC, expired DESC LIMIT %d", array_merge($periodArgs, $periodArgs, [$table], $args, [(int)$limit])));
	// phpcs:enable
	$out = [];
	foreach ((array)$rows as $r) {
		if (!(int)$r->waiting && !(int)$r->notified && !(int)$r->expired) continue;
		$product = wc_get_product((int)$r->product_id);
		$out[] = ['id' => (int)$r->product_id, 'name' => $product ? $product->get_name() : '#' . (int)$r->product_id, 'url' => $product ? get_permalink($product->get_id()) : '',
			'waiting' => (int)$r->waiting, 'oldest' => $r->oldest, 'notified' => (int)$r->notified, 'bought' => (int)$r->bought, 'expired' => (int)$r->expired,
			'in_stock' => $product ? $product->is_in_stock() : false];
	}
	return $out;
}

# "12 days" since the oldest waiting customer joined. 3.1.55: own plural texts (plugin .po) - WordPress' human_time_diff()
# came in Cyrillic from the Serbian core translation ("3 седмице") in the Latin report email and the admin page
function gsmVtxWaitlistAge($since) {
	if (!$since) return '';
	$s = max(60, strtotime(current_time('mysql')) - strtotime($since));
	if ($s < HOUR_IN_SECONDS) { $n = (int)round($s / MINUTE_IN_SECONDS); /* translators: %s: number of minutes */ return sprintf(_n('%s minute', '%s minutes', $n, 'gsm-ai-vortex-chatbox'), $n); }
	if ($s < DAY_IN_SECONDS) { $n = (int)round($s / HOUR_IN_SECONDS); /* translators: %s: number of hours */ return sprintf(_n('%s hour', '%s hours', $n, 'gsm-ai-vortex-chatbox'), $n); }
	if ($s < 14 * DAY_IN_SECONDS) { $n = (int)round($s / DAY_IN_SECONDS); /* translators: %s: number of days */ return sprintf(_n('%s day', '%s days', $n, 'gsm-ai-vortex-chatbox'), $n); }
	if ($s < 60 * DAY_IN_SECONDS) { $n = (int)round($s / WEEK_IN_SECONDS); /* translators: %s: number of weeks */ return sprintf(_n('%s week', '%s weeks', $n, 'gsm-ai-vortex-chatbox'), $n); }
	$n = (int)round($s / MONTH_IN_SECONDS); /* translators: %s: number of months */ return sprintf(_n('%s month', '%s months', $n, 'gsm-ai-vortex-chatbox'), $n);
}

# menu: "Waiting list" + ONE small capsule with yellow (waiting) / green (emails sent) / red (expired) parts, only the
# parts above zero - one piece, never wraps apart (author 2026-11-25: three separate badges broke the menu line)
function gsmVtxWaitlistMenuBadges($c) {
	$out = '';
	$titles = ['waiting' => __('waiting', 'gsm-ai-vortex-chatbox'), 'sent' => __('email sent', 'gsm-ai-vortex-chatbox'), 'expired' => __('expired', 'gsm-ai-vortex-chatbox')];
	foreach ($titles as $k => $title) {
		if (empty($c[$k])) continue;
		$out .= '<span class="gsm-vtx-wl-count is-' . esc_attr($k) . '" title="' . esc_attr(number_format_i18n($c[$k]) . ' ' . $title) . '">' . esc_html(number_format_i18n($c[$k])) . '</span>';
	}
	return $out === '' ? '' : ' <span class="gsm-vtx-wl-counts">' . $out . '</span>';
}

add_action('admin_menu', function () {
	if (!gsmVtxWaitlistEnabled()) return;
	$label = __('Waiting list', 'gsm-ai-vortex-chatbox') . (current_user_can('gsm_vtx_waitlist') ? gsmVtxWaitlistMenuBadges(gsmVtxWaitlistCounts()) : '');
	add_submenu_page('gsm-vertex-ai-settings', __('Waiting list', 'gsm-ai-vortex-chatbox'), $label, 'gsm_vtx_waitlist', 'gsm-vtx-waitlist', 'gsmVtxWaitlistPageHtml');
}, 20);

# product list: "⏳ N waiting" next to the title; green when the product is back in stock and they still wait for the email
add_filter('display_post_states', function ($states, $post) {
	if ($post->post_type !== 'product' || !gsmVtxWaitlistEnabled() || !gsmVtxCan('waitlist')) return $states;
	$waiting = gsmVtxWaitlistCounts()['products'][$post->ID] ?? 0;
	if (!$waiting) return $states;
	$product = wc_get_product($post->ID);
	$back = $product && $product->is_in_stock();
	/* translators: %s: number of customers */
	$text = $back ? sprintf(_n('Back in stock - %s customer waits for the email', 'Back in stock - %s customers wait for the email', $waiting, 'gsm-ai-vortex-chatbox'), number_format_i18n($waiting))
		/* translators: %s: number of customers */
		: sprintf(_n('Waiting list: %s customer', 'Waiting list: %s customers', $waiting, 'gsm-ai-vortex-chatbox'), number_format_i18n($waiting));
	$states['gsm_vtx_waitlist'] = '<a class="gsm-vtx-wl-mark' . ($back ? ' is-back' : '') . '" href="' . esc_url(gsmVtxWaitlistUrl(['product' => $post->ID])) . '">' . ($back ? '✓ ' : '⏳ ') . esc_html($text) . '</a>';
	return $states;
}, 10, 2);

function gsmVtxWaitlistUrl($args = []) {
	return add_query_arg(array_merge(['page' => 'gsm-vtx-waitlist'], $args), admin_url('admin.php'));
}

# ---------- admin actions: delete / send again (one entry, selected ones, all waiting for a product) ----------

function gsmVtxWaitlistRowsById($ids) {
	$ids = array_values(array_filter(array_map('absint', (array)$ids)));
	if (!$ids) return [];
	global $wpdb;
	$in = implode(', ', array_fill(0, count($ids), '%d'));
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own plugin table; $in is one %d placeholder per id
	return (array)$wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE id IN ($in)", array_merge([gsmVtxWaitlistTable()], $ids)));
}

/** "Send again" for these entries - only products in stock. Returns [sent, skipped (not in stock / mail failed)]. */
function gsmVtxWaitlistResend($ids) {
	$sent = 0; $skipped = 0;
	foreach (gsmVtxWaitlistRowsById($ids) as $row) {
		$product = gsmVtxWaitlistProduct((int)$row->product_id);
		if ($product && $product->is_in_stock() && gsmVtxWaitlistMailRow($row, $product)) $sent++; else $skipped++;
	}
	return [$sent, $skipped];
}

function gsmVtxWaitlistDelete($ids) {
	$ids = array_values(array_filter(array_map('absint', (array)$ids)));
	if (!$ids) return 0;
	global $wpdb;
	$in = implode(', ', array_fill(0, count($ids), '%d'));
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own plugin table; $in is one %d placeholder per id
	$n = (int)$wpdb->query($wpdb->prepare("DELETE FROM %i WHERE id IN ($in)", array_merge([gsmVtxWaitlistTable()], $ids)));
	gsmVtxWaitlistCountsFlush();
	return $n;
}

# back to the page with the same tab / product, the result in the address (notice)
function gsmVtxWaitlistBack($result) {
	$keep = [];
	// phpcs:disable WordPress.Security.NonceVerification -- the nonce of the action was checked before this call
	foreach (['status', 'product'] as $k) if (!empty($_REQUEST[$k])) $keep[$k] = sanitize_key(wp_unslash($_REQUEST[$k]));
	// phpcs:enable
	wp_safe_redirect(gsmVtxWaitlistUrl(array_merge($keep, $result)));
	exit;
}

add_action('admin_post_gsm_vtx_waitlist_delete', function () {
	if (!gsmVtxCan('waitlist')) wp_die(esc_html__('Unauthorized', 'gsm-ai-vortex-chatbox'));
	$id = absint(wp_unslash($_GET['id'] ?? 0)); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce is checked on the next line (its action includes the ID)
	check_admin_referer('gsm_vtx_waitlist_delete_' . $id);
	gsmVtxWaitlistBack(['deleted' => gsmVtxWaitlistDelete([$id])]);
});

add_action('admin_post_gsm_vtx_waitlist_resend', function () {
	if (!gsmVtxCan('waitlist')) wp_die(esc_html__('Unauthorized', 'gsm-ai-vortex-chatbox'));
	$id = absint(wp_unslash($_GET['id'] ?? 0)); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce is checked on the next line (its action includes the ID)
	check_admin_referer('gsm_vtx_waitlist_resend_' . $id);
	[$sent, $skipped] = gsmVtxWaitlistResend([$id]);
	gsmVtxWaitlistBack(['sent' => $sent, 'skipped' => $skipped]);
});

add_action('admin_post_gsm_vtx_waitlist_send_product', function () {
	if (!gsmVtxCan('waitlist')) wp_die(esc_html__('Unauthorized', 'gsm-ai-vortex-chatbox'));
	$id = absint(wp_unslash($_GET['product_id'] ?? 0)); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce is checked on the next line (its action includes the ID)
	check_admin_referer('gsm_vtx_waitlist_send_product_' . $id);
	gsmVtxWaitlistBack(['sent' => gsmVtxWaitlistSend($id)]);
});

add_action('admin_post_gsm_vtx_waitlist_bulk', function () {
	if (!gsmVtxCan('waitlist')) wp_die(esc_html__('Unauthorized', 'gsm-ai-vortex-chatbox'));
	check_admin_referer('gsm_vtx_waitlist_bulk');
	$ids = array_map('absint', (array)wp_unslash($_POST['ids'] ?? []));
	$do = sanitize_key(wp_unslash($_POST['do'] ?? ''));
	if ($do === 'delete') gsmVtxWaitlistBack(['deleted' => gsmVtxWaitlistDelete($ids)]);
	if ($do === 'resend') { [$sent, $skipped] = gsmVtxWaitlistResend($ids); gsmVtxWaitlistBack(['sent' => $sent, 'skipped' => $skipped]); }
	gsmVtxWaitlistBack([]);
});

# "Preview email" (3.1.52, author 2026-11-25): the exact "back in stock" email before it is sent - one entry (in that
# customer's language) or a product (site language), in a new tab with To / Subject on top. Nothing is sent.
add_action('admin_post_gsm_vtx_waitlist_preview', function () {
	if (!gsmVtxCan('waitlist')) wp_die(esc_html__('Unauthorized', 'gsm-ai-vortex-chatbox'));
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the nonce is checked right below (its action includes the IDs)
	$entryId = absint(wp_unslash($_GET['id'] ?? 0));
	$productId = absint(wp_unslash($_GET['product_id'] ?? 0));
	// phpcs:enable
	check_admin_referer('gsm_vtx_waitlist_preview_' . $entryId . '_' . $productId);
	$row = $entryId ? (gsmVtxWaitlistRowsById([$entryId])[0] ?? null) : null;
	$product = gsmVtxWaitlistProduct($row ? (int)$row->product_id : $productId);
	if (!$product) wp_die(esc_html__('No product.', 'gsm-ai-vortex-chatbox'));
	$locale = $row && $row->locale ? $row->locale : (isset(gsmVtxMailLocales()[get_locale()]) ? get_locale() : 'en_US');
	[$theme, $mode] = gsmVtxWaitlistMailTheme();
	[$subject, $html] = gsmVtxInquiryInLanguage($locale, function () use ($product, $theme, $mode) { return gsmVtxWaitlistCustomerMail($product, $theme, $mode); });
	$to = $row ? $row->email : sprintf(/* translators: %s: number of customers */ _n('%s waiting customer', '%s waiting customers', gsmVtxWaitlistWaitingCount($product->get_id()), 'gsm-ai-vortex-chatbox'), number_format_i18n(gsmVtxWaitlistWaitingCount($product->get_id())));
	$bar = '<div style="font:13px/1.5 -apple-system,Segoe UI,Roboto,sans-serif;background:#1d2327;color:#f0f0f1;padding:12px 18px;">'
		. '<strong>' . esc_html__('Preview - nothing is sent', 'gsm-ai-vortex-chatbox') . '</strong><br>'
		. esc_html__('To:', 'gsm-ai-vortex-chatbox') . ' ' . esc_html($to) . ' · ' . esc_html__('Language:', 'gsm-ai-vortex-chatbox') . ' ' . esc_html(gsmVtxMailLocales()[$locale] ?? $locale) . '<br>'
		. esc_html__('Subject:', 'gsm-ai-vortex-chatbox') . ' <strong>' . esc_html($subject) . '</strong>'
		. ($product->is_in_stock() ? '' : '<br><span style="color:#fbbf24;">' . esc_html__('The product is not in stock - this email can be sent only when it is back.', 'gsm-ai-vortex-chatbox') . '</span>') . '</div>';
	header('Content-Type: text/html; charset=UTF-8');
	echo '<!doctype html>' . wp_kses('<html><head><meta charset="utf-8"><title>' . esc_html($subject) . '</title><base target="_blank"></head><body style="margin:0;">' . $bar . $html . '</body></html>', gsmVtxMailAllowedHtml());
	exit;
});

function gsmVtxWaitlistPreviewUrl($entryId, $productId = 0) {
	return wp_nonce_url(admin_url('admin-post.php?action=gsm_vtx_waitlist_preview&id=' . (int)$entryId . '&product_id=' . (int)$productId), 'gsm_vtx_waitlist_preview_' . (int)$entryId . '_' . (int)$productId);
}

# ---------- admin page ----------

/** Status of one entry for the page: [key, label, detail] - waiting (yellow), sent / bought (green), expired (red). */
function gsmVtxWaitlistRowStatus($row, $format) {
	if ($row->status === 'expired') return ['expired', __('expired', 'gsm-ai-vortex-chatbox'), $row->notified > '0000-00-00 00:00:00' ? __('email sent, not bought', 'gsm-ai-vortex-chatbox') : __('never back in stock', 'gsm-ai-vortex-chatbox')];
	if ($row->status === 'notified' && $row->order_id) {
		$order = wc_get_order((int)$row->order_id);
		/* translators: %s: order number */
		return ['bought', __('bought', 'gsm-ai-vortex-chatbox'), sprintf(__('order #%s', 'gsm-ai-vortex-chatbox'), $order ? $order->get_order_number() : (int)$row->order_id), $order ? $order->get_edit_order_url() : ''];
	}
	/* translators: %s: date and time */
	if ($row->status === 'notified') return ['sent', __('email sent', 'gsm-ai-vortex-chatbox'), sprintf(__('on %s', 'gsm-ai-vortex-chatbox'), date_i18n($format, strtotime($row->notified)))];
	return ['waiting', __('waiting', 'gsm-ai-vortex-chatbox'), gsmVtxWaitlistAge($row->created)];
}

function gsmVtxWaitlistPageHtml() {
	if (!gsmVtxCan('waitlist')) return;
	global $wpdb;
	$table = gsmVtxWaitlistTable();
	$summary = gsmVtxWaitlistSummary();
	$counts = gsmVtxWaitlistCounts(true);
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view parameters (tab, product, result of an action)
	$tab = sanitize_key(wp_unslash($_GET['status'] ?? 'all'));
	$productFilter = absint(wp_unslash($_GET['product'] ?? 0));
	$done = ['deleted' => isset($_GET['deleted']) ? absint(wp_unslash($_GET['deleted'])) : null, 'sent' => isset($_GET['sent']) ? absint(wp_unslash($_GET['sent'])) : null, 'skipped' => absint(wp_unslash($_GET['skipped'] ?? 0))];
	// phpcs:enable
	$tabs = [
		'all' => [__('All', 'gsm-ai-vortex-chatbox'), $counts['waiting'] + $counts['sent'] + $counts['expired'], ''],
		'waiting' => [__('Waiting', 'gsm-ai-vortex-chatbox'), $counts['waiting'], "status = 'waiting'"],
		'sent' => [__('Email sent', 'gsm-ai-vortex-chatbox'), $counts['sent'] - $counts['bought'], "status = 'notified' AND order_id = 0"],
		'bought' => [__('Bought', 'gsm-ai-vortex-chatbox'), $counts['bought'], "status = 'notified' AND order_id > 0"],
		'expired' => [__('Expired', 'gsm-ai-vortex-chatbox'), $counts['expired'], "status = 'expired'"],
	];
	if (!isset($tabs[$tab])) $tab = 'all';
	$where = $tabs[$tab][2] !== '' ? ' AND ' . $tabs[$tab][2] : '';
	$args = [$table];
	if ($productFilter) { $where .= ' AND product_id = %d'; $args[] = $productFilter; }
	// $where holds fixed conditions and %d placeholders only, every value goes through prepare()
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- own plugin table (created by this plugin, no WP API for it), live data; see above
	$entries = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table ? $wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE 1$where ORDER BY created DESC LIMIT 500", $args)) : [];
	// phpcs:enable
	$format = get_option('date_format') . ' ' . get_option('time_format');
	$names = [];
	foreach ((array)$summary as $s) $names[$s['id']] = $s;
	$testIps = gsmVtxTestIps();
	$kpis = [
		['icon' => 'clock', 'tone' => 'waiting', 'label' => __('Waiting now', 'gsm-ai-vortex-chatbox'), 'value' => $counts['waiting'], 'sub' => __('customers', 'gsm-ai-vortex-chatbox')],
		['icon' => 'email-alt', 'tone' => 'sent', 'label' => __('Email sent', 'gsm-ai-vortex-chatbox'), 'value' => $counts['sent'], 'sub' => __('back in stock, customer told', 'gsm-ai-vortex-chatbox')],
		['icon' => 'cart', 'tone' => 'sent', 'label' => __('Bought after the email', 'gsm-ai-vortex-chatbox'), 'value' => $counts['bought'], 'sub' => __('orders', 'gsm-ai-vortex-chatbox')],
		['icon' => 'dismiss', 'tone' => 'expired', 'label' => __('Expired', 'gsm-ai-vortex-chatbox'), 'value' => $counts['expired'], 'sub' => __('missed chances', 'gsm-ai-vortex-chatbox')],
	];
	?>
	<div class="wrap gsm-vtx-space gsm-vtx-stats gsm-vtx-waitlist-page"<?php gsmVtxThemeAttrs(); ?>>
		<div class="gsm-vtx-hero">
			<div class="gsm-vtx-hero-logo" aria-hidden="true"><span class="gsm-vtx-orbit"></span><img src="<?php echo esc_url(plugins_url('assets/images/gsm-vortex-icon-spin.svg', GSM_VTX_FILE)); ?>" alt=""></div>
			<div class="gsm-vtx-hero-text">
				<p class="gsm-vtx-kicker"><?php esc_html_e('Cargo bay · Back in stock', 'gsm-ai-vortex-chatbox'); ?></p>
				<h1><?php esc_html_e('Waiting list', 'gsm-ai-vortex-chatbox'); ?></h1>
				<p class="gsm-vtx-hero-desc"><?php
					/* translators: %1$s: number of days */
					echo esc_html(sprintf(__('Customers who asked in the chat to be told when a product is back in stock. They get one email automatically when it is. After %1$s days without a purchase an entry expires (a missed chance) and is deleted %1$s days later. Test visitors are not counted.', 'gsm-ai-vortex-chatbox'), number_format_i18n(gsmVtxWaitlistDays()))); ?></p>
			</div>
			<div class="gsm-vtx-hero-actions"><?php gsmVtxRenderThemePicker(); ?></div>
		</div>
		<hr class="wp-header-end">
		<?php echo wp_kses(gsmVtxMailWarningHtml(), gsmVtxAllowedHtml()); ?>
		<?php if ($done['deleted'] !== null): ?><div class="notice notice-success gsm-vtx-notice gsm-vtx-notice-tx inline is-dismissible"><p><?php /* translators: %s: number of entries */ echo esc_html(sprintf(_n('%s entry deleted.', '%s entries deleted.', $done['deleted'], 'gsm-ai-vortex-chatbox'), number_format_i18n($done['deleted']))); ?></p></div><?php endif; ?>
		<?php if ($done['sent'] !== null): ?><div class="notice notice-<?php echo $done['skipped'] ? 'warning' : 'success'; ?> gsm-vtx-notice is-dismissible"><p><?php
			/* translators: %s: number of emails */
			echo esc_html(sprintf(_n('%s email sent.', '%s emails sent.', $done['sent'], 'gsm-ai-vortex-chatbox'), number_format_i18n($done['sent'])));
			/* translators: %s: number of entries */
			if ($done['skipped']) echo ' ' . esc_html(sprintf(__('Not sent: %s (the product is not in stock or the email failed).', 'gsm-ai-vortex-chatbox'), number_format_i18n($done['skipped']))); ?></p></div><?php endif; ?>
		<?php if (!gsmVtxWaitlistEnabled()): ?>
			<div class="notice notice-warning gsm-vtx-notice"><p><?php esc_html_e('The waiting list is off - turn it on in Settings > Features.', 'gsm-ai-vortex-chatbox'); ?></p></div>
		<?php endif; ?>

		<div class="gsm-vtx-kpis">
			<?php foreach ($kpis as $k): ?>
				<div class="gsm-vtx-kpi gsm-vtx-wl-kpi is-<?php echo esc_attr($k['tone']); ?>">
					<span class="gsm-vtx-kpi-icon dashicons dashicons-<?php echo esc_attr($k['icon']); ?>" aria-hidden="true"></span>
					<span class="gsm-vtx-kpi-label"><?php echo esc_html($k['label']); ?></span>
					<strong class="gsm-vtx-kpi-value"><?php echo esc_html(number_format_i18n($k['value'])); ?></strong>
					<span class="gsm-vtx-kpi-sub"><?php echo esc_html($k['sub']); ?></span>
				</div>
			<?php endforeach; ?>
		</div>

		<?php if (!$summary): ?>
			<div class="gsm-vtx-card gsm-vtx-faq-empty"><p><?php esc_html_e('Nobody is waiting for a product yet.', 'gsm-ai-vortex-chatbox'); ?></p>
				<p><?php esc_html_e('When the chat says a product is out of stock, the customer can leave an email here - you will see who waits for what.', 'gsm-ai-vortex-chatbox'); ?></p></div>
		<?php else: ?>
		<div class="gsm-vtx-card gsm-vtx-table-card">
			<div class="gsm-vtx-card-head"><div class="gsm-vtx-card-head-left"><h2 class="gsm-vtx-section-title"><?php esc_html_e('Products customers wait for', 'gsm-ai-vortex-chatbox'); ?></h2></div></div>
			<div class="gsm-vtx-table-scroll">
			<table class="gsm-vtx-table gsm-vtx-waitlist-table">
				<thead><tr><th><?php esc_html_e('Product', 'gsm-ai-vortex-chatbox'); ?></th><th><?php esc_html_e('Stock', 'gsm-ai-vortex-chatbox'); ?></th><th class="num"><?php esc_html_e('Waiting now', 'gsm-ai-vortex-chatbox'); ?></th><th><?php esc_html_e('Waiting for', 'gsm-ai-vortex-chatbox'); ?></th><th class="num"><?php esc_html_e('Email sent', 'gsm-ai-vortex-chatbox'); ?></th><th class="num"><?php esc_html_e('Bought after the email', 'gsm-ai-vortex-chatbox'); ?></th><th class="num"><?php esc_html_e('Expired', 'gsm-ai-vortex-chatbox'); ?></th></tr></thead>
				<tbody>
				<?php foreach ($summary as $s): $back = $s['in_stock'] && $s['waiting']; ?>
					<tr class="<?php echo $back ? 'is-back' : ''; ?>">
						<td><strong><?php echo $s['url'] ? '<a href="' . esc_url($s['url']) . '" target="_blank">' . esc_html($s['name']) . '</a>' : esc_html($s['name']); ?></strong>
							<div class="gsm-vtx-waitlist-meta"><a href="<?php echo esc_url(gsmVtxWaitlistUrl(['product' => $s['id']]) . '#gsm-vtx-wl-entries'); ?>"><?php esc_html_e('Show entries', 'gsm-ai-vortex-chatbox'); ?></a> · <a href="<?php echo esc_url(gsmVtxWaitlistPreviewUrl(0, $s['id'])); ?>" target="_blank" rel="noopener"><?php esc_html_e('Preview email', 'gsm-ai-vortex-chatbox'); ?></a></div></td>
						<td><?php if ($s['in_stock']): ?><span class="gsm-vtx-waitlist-status is-sent"><?php esc_html_e('in stock', 'gsm-ai-vortex-chatbox'); ?></span>
							<?php if ($back): ?><div class="gsm-vtx-wl-back"><?php esc_html_e('Back in stock - these customers have not got the email yet.', 'gsm-ai-vortex-chatbox'); ?>
								<a class="button button-primary button-small" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=gsm_vtx_waitlist_send_product&product_id=' . (int)$s['id']), 'gsm_vtx_waitlist_send_product_' . (int)$s['id'])); ?>" data-vtx-confirm="<?php echo esc_attr(__('Send the "back in stock" email to everyone waiting for this product?', 'gsm-ai-vortex-chatbox')); ?>"><?php esc_html_e('Send to all waiting', 'gsm-ai-vortex-chatbox'); ?></a></div><?php endif; ?>
						<?php else: ?><span class="gsm-vtx-waitlist-status is-out"><?php esc_html_e('out of stock', 'gsm-ai-vortex-chatbox'); ?></span><?php endif; ?></td>
						<td class="num"><?php echo $s['waiting'] ? '<span class="gsm-vtx-wl-num is-waiting">' . esc_html(number_format_i18n($s['waiting'])) . '</span>' : '0'; ?></td>
						<td><?php echo esc_html(gsmVtxWaitlistAge($s['oldest'])); ?></td>
						<td class="num"><?php echo $s['notified'] ? '<span class="gsm-vtx-wl-num is-sent">' . esc_html(number_format_i18n($s['notified'])) . '</span>' : '0'; ?></td>
						<td class="num"><?php echo esc_html(number_format_i18n($s['bought'])); ?></td>
						<td class="num"><?php echo $s['expired'] ? '<span class="gsm-vtx-wl-num is-expired">' . esc_html(number_format_i18n($s['expired'])) . '</span>' : '0'; ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			</div>
		</div>

		<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="gsm-vtx-card gsm-vtx-table-card" id="gsm-vtx-wl-entries">
			<input type="hidden" name="action" value="gsm_vtx_waitlist_bulk">
			<input type="hidden" name="status" value="<?php echo esc_attr($tab); ?>">
			<?php if ($productFilter): ?><input type="hidden" name="product" value="<?php echo esc_attr($productFilter); ?>"><?php endif; ?>
			<?php wp_nonce_field('gsm_vtx_waitlist_bulk'); ?>
			<div class="gsm-vtx-card-head">
				<div class="gsm-vtx-card-head-left">
					<h2 class="gsm-vtx-section-title"><?php esc_html_e('Entries', 'gsm-ai-vortex-chatbox'); ?></h2>
					<?php if ($productFilter): ?><span class="gsm-vtx-waitlist-meta"><?php echo esc_html($names[$productFilter]['name'] ?? '#' . $productFilter); ?> · <a href="<?php echo esc_url(gsmVtxWaitlistUrl(['status' => $tab]) . '#gsm-vtx-wl-entries'); ?>"><?php esc_html_e('all products', 'gsm-ai-vortex-chatbox'); ?></a></span><?php endif; ?>
				</div>
				<div class="gsm-vtx-ranges gsm-vtx-wl-tabs" role="group" aria-label="<?php esc_attr_e('Show entries', 'gsm-ai-vortex-chatbox'); ?>">
					<?php foreach ($tabs as $key => [$label, $n]): ?>
						<a href="<?php echo esc_url(gsmVtxWaitlistUrl(array_filter(['status' => $key, 'product' => $productFilter ?: null])) . '#gsm-vtx-wl-entries'); ?>" class="gsm-vtx-range is-<?php echo esc_attr($key); ?><?php echo $tab === $key ? ' is-current' : ''; ?>"<?php echo $tab === $key ? ' aria-current="true"' : ''; ?>><?php echo esc_html($label); ?> <span class="gsm-vtx-wl-tab-n"><?php echo esc_html(number_format_i18n($n)); ?></span></a>
					<?php endforeach; ?>
				</div>
			</div>
			<?php if (!$entries): ?>
				<p class="gsm-vtx-waitlist-meta gsm-vtx-wl-none"><?php esc_html_e('No entries here.', 'gsm-ai-vortex-chatbox'); ?></p>
			<?php else: ?>
			<div class="gsm-vtx-wl-bulk">
				<button type="submit" name="do" value="resend" class="button" data-vtx-confirm="<?php echo esc_attr(__('Send the "back in stock" email again to the selected customers? Only products in stock are sent.', 'gsm-ai-vortex-chatbox')); ?>"><?php esc_html_e('Send again to selected', 'gsm-ai-vortex-chatbox'); ?></button>
				<button type="submit" name="do" value="delete" class="button gsm-vtx-danger" data-vtx-confirm="<?php echo esc_attr(__('Delete the selected entries?', 'gsm-ai-vortex-chatbox')); ?>"><?php esc_html_e('Delete selected', 'gsm-ai-vortex-chatbox'); ?></button>
			</div>
			<div class="gsm-vtx-table-scroll">
			<table class="gsm-vtx-table gsm-vtx-waitlist-table gsm-vtx-wl-entries-table">
				<thead><tr><th class="gsm-vtx-wl-check"><input type="checkbox" class="gsm-vtx-wl-all" data-vtx-check-all aria-label="<?php esc_attr_e('Select all', 'gsm-ai-vortex-chatbox'); ?>"></th><th><?php esc_html_e('Customer', 'gsm-ai-vortex-chatbox'); ?></th><th><?php esc_html_e('Product', 'gsm-ai-vortex-chatbox'); ?></th><th><?php esc_html_e('Joined', 'gsm-ai-vortex-chatbox'); ?></th><th><?php esc_html_e('Status', 'gsm-ai-vortex-chatbox'); ?></th><th></th></tr></thead>
				<tbody>
				<?php foreach ($entries as $row):
					$st = gsmVtxWaitlistRowStatus($row, $format);
					$inStock = !empty($names[(int)$row->product_id]['in_stock']); ?>
					<tr class="is-<?php echo esc_attr($st[0]); ?>">
						<td class="gsm-vtx-wl-check"><input type="checkbox" name="ids[]" value="<?php echo esc_attr((int)$row->id); ?>" aria-label="<?php echo esc_attr($row->email); ?>"></td>
						<td><a href="mailto:<?php echo esc_attr($row->email); ?>"><?php echo esc_html($row->email); ?></a><?php echo in_array($row->ip_address, $testIps, true) ? ' <span class="gsm-vtx-waitlist-status is-test">TEST</span>' : ''; ?></td>
						<td><?php echo esc_html($names[(int)$row->product_id]['name'] ?? '#' . (int)$row->product_id); ?></td>
						<td class="gsm-vtx-waitlist-meta"><?php echo esc_html(date_i18n($format, strtotime($row->created))); ?></td>
						<td><span class="gsm-vtx-waitlist-status is-<?php echo esc_attr($st[0]); ?>"><?php echo esc_html($st[1]); ?></span>
							<span class="gsm-vtx-waitlist-meta"><?php echo !empty($st[3]) ? '<a href="' . esc_url($st[3]) . '">' . esc_html($st[2]) . '</a>' : esc_html($st[2]); ?></span></td>
						<td class="gsm-vtx-wl-actions">
							<a href="<?php echo esc_url(gsmVtxWaitlistPreviewUrl((int)$row->id)); ?>" target="_blank" rel="noopener"><?php esc_html_e('Preview', 'gsm-ai-vortex-chatbox'); ?></a>
							<?php if ($inStock): ?><a href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=gsm_vtx_waitlist_resend&id=' . (int)$row->id . '&status=' . $tab . ($productFilter ? '&product=' . $productFilter : '')), 'gsm_vtx_waitlist_resend_' . (int)$row->id)); ?>"><?php echo esc_html($row->status === 'waiting' ? __('Send now', 'gsm-ai-vortex-chatbox') : __('Send again', 'gsm-ai-vortex-chatbox')); ?></a>
							<?php else: ?><span class="gsm-vtx-waitlist-meta" title="<?php esc_attr_e('The email can be sent when the product is back in stock.', 'gsm-ai-vortex-chatbox'); ?>"><?php esc_html_e('not in stock', 'gsm-ai-vortex-chatbox'); ?></span><?php endif; ?>
							<a class="gsm-vtx-danger" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=gsm_vtx_waitlist_delete&id=' . (int)$row->id . '&status=' . $tab . ($productFilter ? '&product=' . $productFilter : '')), 'gsm_vtx_waitlist_delete_' . (int)$row->id)); ?>" data-vtx-confirm="<?php echo esc_attr(__('Delete this entry? The customer will not get the email.', 'gsm-ai-vortex-chatbox')); ?>"><?php esc_html_e('Delete', 'gsm-ai-vortex-chatbox'); ?></a>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			</div>
			<?php endif; ?>
		</form>
		<?php endif; ?>
		<?php gsmVtxRenderBrandBar(); ?>
	</div>
	<?php
}

# live preview of the customer's email in the Features tab (look picked in the form, not saved yet)
add_action('wp_ajax_gsm_vtx_waitlist_mail_preview', function () {
	check_ajax_referer('gsm_vtx_waitlist_mail_preview', 'nonce'); // 3.1.37 (wp.org review): the nonce on its own, then the permission
	if (!gsmVtxCan('settings')) wp_send_json_error();
	$seller = sanitize_key(wp_unslash($_POST['which'] ?? '')) === 'seller';
	[$theme, $mode] = gsmVtxMailThemeParse(gsmVtxMailThemeSanitize(sanitize_text_field(wp_unslash($_POST['look'] ?? '')))) ?: gsmVtxWaitlistMailTheme();
	$product = function_exists('wc_get_products') ? current(wc_get_products(['status' => 'publish', 'limit' => 1, 'orderby' => 'rand'])) : null;
	if (!$product) wp_send_json_error();
	$locale = $seller ? gsmVtxInquiryMailLocale() : (isset(gsmVtxMailLocales()[get_locale()]) ? get_locale() : 'en_US');
	[$subject, $html] = gsmVtxInquiryInLanguage($locale, function () use ($product, $theme, $mode, $seller) {
		return $seller ? gsmVtxWaitlistSellerMail($product, 'customer@example.com', 3, $theme, $mode) : gsmVtxWaitlistCustomerMail($product, $theme, $mode);
	});
	wp_send_json_success(['subject' => $subject, 'html' => '<!doctype html><html><head><meta charset="utf-8"><base target="_blank"></head><body style="margin:0;">' . $html . '</body></html>']);
});
