<?php
/**
 * GSM Vortex - Feature "Inquiry to the seller" (2.77), off by default (author 2026-10-26)
 * - when the customer bargains (discount, larger quantity, group offer), asks for a product that is out of stock or
 *   wants a person, the AI offers a button "Send an inquiry to the seller" and writes the inquiry for the customer
 *   (no extra AI call): [CONTACT_SELLER reason="..." message="..."] - the server keeps only a safe form of the tag
 * - the button opens a small form in the chat: the written inquiry (the customer can change it), name (optional),
 *   email OR phone (one is required), consent; the seller gets an email right away (inquiry, contact, the relevant
 *   messages - no admin link, the customer never sees the seller's address)
 * - Statistics: mark on the conversation, "Inquiries" in the chart and the cards (saved only with statistics logging on)
 * - off: everything as before - the AI offers the shop's phone / email (rule in prompt.php)
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

function gsmVtxInquiryEnabled() {
	return get_option('gsmVtxInquiry', '0') === '1';
}

add_action('admin_init', 'gsmVtxInquiryRegisterSettings');
function gsmVtxInquiryRegisterSettings() {
	register_setting('gsmVtxSettingsGroup', 'gsmVtxInquiry', ['default' => '0', 'sanitize_callback' => function ($v) { return $v ? '1' : '0'; }]);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxInquiryEmail', ['default' => '', 'sanitize_callback' => function ($v) {
		return implode(', ', array_filter(array_map('trim', preg_split('/[,;\s]+/', (string)$v)), 'is_email'));
	}]);
	# language of the email to the seller (author 2026-10-26: translated + live preview; the look comes from the theme picker)
	register_setting('gsmVtxSettingsGroup', 'gsmVtxInquiryMailTheme', ['default' => '', 'sanitize_callback' => 'gsmVtxMailThemeSanitize']);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxInquiryMailLang', ['default' => '', 'sanitize_callback' => function ($v) { return isset(gsmVtxMailLocales()[$v]) ? $v : ''; }]);
}

# texts for the chat script (store page, only when the feature is on)
function gsmVtxInquiryConfig() {
	if (!gsmVtxInquiryEnabled()) return [];
	$texts = [];
	foreach (['button' => 'ButtonText', 'intro' => 'IntroText', 'name' => 'NameText', 'contact' => 'ContactText', 'consent' => 'ConsentText', 'send' => 'SendText', 'done' => 'DoneText', 'invalid' => 'InvalidText'] as $key => $option) $texts[$key] = gsmVtxText('gsmVtxInquiry' . $option);
	return ['inquiry' => $texts];
}

# who gets the inquiries: own addresses, otherwise where WooCommerce new-order emails go (otherwise the site admin)
function gsmVtxInquiryRecipients() {
	$own = trim((string)get_option('gsmVtxInquiryEmail', ''));
	return $own !== '' ? $own : gsmVtxReportDefaultRecipient();
}

function gsmVtxInquiryReasons() {
	return [
		'discount'		=> __('Price / discount', 'gsm-ai-vortex-chatbox'),
		'bulk'			=> __('Larger quantity / group offer', 'gsm-ai-vortex-chatbox'),
		'out_of_stock'	=> __('Product not in stock', 'gsm-ai-vortex-chatbox'),
		'human'			=> __('Wants to talk to a person', 'gsm-ai-vortex-chatbox'),
	];
}

/**
 * Takes the AI's tag out of the answer and puts back a safe one for the chat script: reason + message URL-encoded
 * (no quotes / brackets that could break the markup). Returns the reason or null. Feature off -> every tag removed.
 */
function gsmVtxNormalizeContactSeller(&$text) {
	$reason = null;
	$text = preg_replace_callback('/\[CONTACT_SELLER\b([^\]]*)\]/i', function ($m) use (&$reason) {
		if ($reason !== null || !gsmVtxInquiryEnabled()) return '';
		preg_match('/reason\s*=\s*"([a-z_]+)"/i', $m[1], $r);
		preg_match('/message\s*=\s*"([^"]{0,1500})"/u', $m[1], $msg);
		$reason = isset(gsmVtxInquiryReasons()[strtolower($r[1] ?? '')]) ? strtolower($r[1]) : 'human';
		$message = trim(wp_strip_all_tags($msg[1] ?? ''));
		return '[CONTACT_SELLER reason="' . $reason . '" message="' . rawurlencode($message) . '"]';
	}, (string)$text);
	$text = rtrim($text);
	return $reason;
}

# email or phone (at least 6 digits); returns ['type' => email|phone, 'value'] or null
function gsmVtxInquiryContact($value) {
	$value = trim(sanitize_text_field((string)$value));
	if (is_email($value)) return ['type' => 'email', 'value' => $value];
	if (preg_match('/^\+?[\d\s\-\/().]{6,30}$/', $value) && preg_match_all('/\d/', $value) >= 6) return ['type' => 'phone', 'value' => $value];
	return null;
}

# the conversation for the seller: saved log of this visitor (statistics on), otherwise what the chat sent; last 10 exchanges
function gsmVtxInquiryTranscript($history) {
	global $wpdb;
	$lines = [];
	$clean = function ($text) { return trim(preg_replace(['/\[(?:PRODUCT_IMAGE|ADD_TO_CART|CONTACT_SELLER|NOT_FOUND|WAITLIST|TALK_SELLER|ORDER_STATUS)[^\]]*\]/', '/\[([^\]]+)\]\((https?:[^)]+)\)/'], ['', '$1 ($2)'], gsmVtxCleanChatText((string)$text))); };
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare()
	$row = get_option('gsmVtxStatsEnabled') ? $wpdb->get_row($wpdb->prepare('SELECT chat_log FROM %i WHERE session_id = %s ORDER BY last_updated DESC LIMIT 1', $wpdb->prefix . 'gsm_vtx_sessions', gsmVtxGetVisitorData()['fingerprint'])) : null;
	// phpcs:enable
	$log = $row ? json_decode($row->chat_log, true) : null;
	if (is_array($log) && $log) {
		foreach (array_slice($log, -10) as $entry) { $lines[] = ['customer', $clean($entry['q'] ?? '')]; $lines[] = ['chat', $clean($entry['r'] ?? '')]; }
	} elseif (is_array($history)) {
		foreach (array_slice($history, -20) as $msg) if (is_array($msg) && isset($msg['text'])) $lines[] = [($msg['sender'] ?? '') === 'user' ? 'customer' : 'chat', $clean($msg['text'])];
	}
	return array_values(array_filter($lines, function ($l) { return $l[1] !== ''; }));
}

add_action('wp_ajax_gsmVtxInquirySubmit', 'gsmVtxInquirySubmit');
add_action('wp_ajax_nopriv_gsmVtxInquirySubmit', 'gsmVtxInquirySubmit');
function gsmVtxInquirySubmit() {
	nocache_headers();
	if (!gsmVtxInquiryEnabled()) wp_send_json_error(['code' => 'off']);
	# same protection as the chat: honeypot, bot user agents, signed visitor token
	$gate = gsmVtxChatGate();
	if ($gate !== '') wp_send_json_error(['code' => $gate]);
	if (!gsmVtxHasConsent()) wp_send_json_error(['code' => 'consent']);
	# at most 5 inquiries per hour from one address (a real customer sends one)
	$limitKey = 'gsm_vtx_inq_' . md5(sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'] ?? '')));
	$sentCount = (int)get_transient($limitKey);
	if ($sentCount >= 5) wp_send_json_error(['code' => 'limit', 'message' => get_option('gsmVtxHourlyRateMsg', 'Hourly limit reached. Please try again later.')]);

	// Public chat endpoint without a nonce on purpose (store pages are cached, a nonce would expire): protected by
	// gsmVtxChatGate() (honeypot, bot check, signed visitor token), the consent check and the hourly limit above.
	// phpcs:disable WordPress.Security.NonceVerification.Missing
	$message = trim(sanitize_textarea_field(wp_unslash($_POST['message'] ?? '')));
	$name = mb_substr(trim(sanitize_text_field(wp_unslash($_POST['name'] ?? ''))), 0, 100);
	$contact = gsmVtxInquiryContact(sanitize_text_field(wp_unslash($_POST['contact'] ?? '')));
	$reason = sanitize_key(wp_unslash($_POST['reason'] ?? ''));
	$reason = isset(gsmVtxInquiryReasons()[$reason]) ? $reason : 'human';
	if ($message === '' || mb_strlen($message) > 2000) wp_send_json_error(['code' => 'message']);
	if (!$contact) wp_send_json_error(['code' => 'contact', 'message' => gsmVtxText('gsmVtxInquiryInvalidText')]);
	if (empty($_POST['consent'])) wp_send_json_error(['code' => 'consent']);

	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every line is cleaned in gsmVtxInquiryTranscript()
	$history = (isset($_POST['history']) && is_array($_POST['history'])) ? wp_unslash($_POST['history']) : [];
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only type / id read and checked in gsmVtxResolvePage()
	$page = gsmVtxPageContextEnabled() && isset($_POST['vtx_page']) && is_array($_POST['vtx_page']) ? gsmVtxResolvePage(wp_unslash($_POST['vtx_page'])) : null;
	// phpcs:enable WordPress.Security.NonceVerification.Missing
	$sent = gsmVtxInquiryEmail(['message' => $message, 'name' => $name, 'contact' => $contact, 'reason' => $reason, 'page' => $page, 'transcript' => gsmVtxInquiryTranscript($history)]);
	if (!$sent) wp_send_json_error(['code' => 'mail']);

	set_transient($limitKey, $sentCount + 1, HOUR_IN_SECONDS);
	# saved for Statistics only with logging on - same rule as conversations
	if (get_option('gsmVtxStatsEnabled')) {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare()
		$wpdb->insert($wpdb->prefix . 'gsm_vtx_inquiries', [
			'created' => current_time('mysql'), 'session_id' => gsmVtxGetVisitorData()['fingerprint'], 'reason' => $reason,
			'name' => $name, 'contact' => $contact['value'], 'message' => $message,
			'page' => $page ? trim(($page['ref']['t'] ?? '') . ':' . ($page['ref']['id'] ?? ''), ':') : '',
		], ['%s', '%s', '%s', '%s', '%s', '%s', '%s']);
		// phpcs:enable
		# 3.1.40: the translation made for the email is kept with the inquiry for good (View Chat uses it, no new AI call)
		$mailTo = gsmVtxOwnerLangCode(gsmVtxInquiryMailLocale());
		$tr = gsmVtxInquiryTranslation($message, $mailTo);
		if ($tr !== null && $wpdb->insert_id) gsmVtxInquiryTrSave((int)$wpdb->insert_id, $mailTo, $tr);
	}
	wp_send_json_success(['message' => gsmVtxText('gsmVtxInquiryDoneText')]);
}

# the seller's email (site language - it goes to the shop; reply goes straight to the customer when the contact is an email)
# languages the plugin's emails can be in: English + every translation in languages/
function gsmVtxMailLocales() {
	return gsmVtxLanguages(); // 2.98: one list (includes/language.php)
}

# language of the inquiry email: chosen, otherwise the site language when there is a translation, otherwise English
function gsmVtxInquiryMailLocale() {
	$own = (string)get_option('gsmVtxInquiryMailLang', '');
	$locales = gsmVtxMailLocales();
	if (isset($locales[$own])) return $own;
	return gsmVtxLang(); // 2.98: the plugin language (Settings > Connection)
}

# [theme, mode] of the inquiry email: its own "Email look" (2.80, author changed the 2026-10-26 decision), otherwise the
# theme picker of the admin pages - the last choice made there (option gsmVtxMailTheme), before that the site
# administrator's theme. Mail clients have no "auto" -> light.
function gsmVtxInquiryMailTheme() {
	$own = gsmVtxMailThemeParse(get_option('gsmVtxInquiryMailTheme', ''));
	if ($own) return $own;
	$saved = get_option('gsmVtxMailTheme');
	if (is_array($saved) && isset(gsmVtxAdminThemes()[$saved['theme'] ?? ''])) $choice = $saved;
	else {
		$admin = get_user_by('email', get_option('admin_email'));
		if (!$admin) $admin = current(get_users(['role' => 'administrator', 'number' => 1, 'orderby' => 'ID']));
		$choice = gsmVtxAdminThemeChoice($admin ? $admin->ID : 0);
	}
	return [$choice['theme'], ($choice['mode'] ?? '') === 'dark' ? 'dark' : 'light'];
}

# runs $fn in the email language (switch_to_locale also loads the plugin translation)
function gsmVtxInquiryInLanguage($locale, callable $fn) {
	return gsmVtxInLocale($locale, $fn); // 2.98: always reloads the plugin translation (plugin language vs. site language)
}

# [subject, html] of the inquiry email; texts with the "inquiry email" context, so they never translate the admin
function gsmVtxInquiryMail($inq, $theme, $mode) {
	$site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
	$p = gsmVtxMailPalette($theme, $mode);
	$e = 'esc_html';
	$reasons = [
		'discount'		=> _x('Price / discount', 'inquiry email', 'gsm-ai-vortex-chatbox'),
		'bulk'			=> _x('Larger quantity / group offer', 'inquiry email', 'gsm-ai-vortex-chatbox'),
		'out_of_stock'	=> _x('Product not in stock', 'inquiry email', 'gsm-ai-vortex-chatbox'),
		'human'			=> _x('Wants to talk to a person', 'inquiry email', 'gsm-ai-vortex-chatbox'),
	];
	$font = 'font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;';
	$link = 'color:' . $p['accent'] . ';text-decoration:none;';
	$label = 'color:' . $p['muted'] . ';padding:4px 14px 4px 0;vertical-align:top;white-space:nowrap;';
	$h = '<div style="background:' . $p['outer'] . ';padding:24px 12px;' . $font . '"><div style="max-width:600px;margin:0 auto;background:' . $p['body'] . ';border-radius:14px;border:1px solid ' . $p['line'] . ';overflow:hidden;">';
	$h .= '<div style="background:' . $p['head'] . ';' . $p['headImage'] . 'color:' . $p['headText'] . ';padding:24px 26px;"><div style="font-size:12px;letter-spacing:.08em;text-transform:uppercase;color:' . $p['headMuted'] . ';font-weight:600;">' . $e($site) . ' · GSM Vortex</div>';
	$h .= '<div style="font-size:21px;font-weight:800;margin-top:6px;">' . $e(_x('New inquiry from the chat', 'inquiry email', 'gsm-ai-vortex-chatbox')) . '</div><div style="opacity:.85;margin-top:4px;font-size:14px;">' . $e($reasons[$inq['reason']] ?? '') . '</div></div>';
	$h .= '<div style="padding:22px 26px;font-size:15px;color:' . $p['text'] . ';line-height:1.55;">';
	$h .= '<div style="white-space:pre-wrap;padding:14px 16px;background:' . $p['tile'] . ';border-left:4px solid ' . $p['accent'] . ';border-radius:6px;">' . $e($inq['message']) . '</div>';
	# 3.1.40: the customer's words as written (above); a language the owner does not read gets the translation under them
	if (!empty($inq['message_tr'])) {
		/* translators: 1: flag + language name of the original, e.g. "🇭🇺 Magyar", 2: flag + language name of the translation */
		$h .= '<div style="margin-top:8px;font-size:12px;color:' . $p['muted'] . ';">' . $e(sprintf(_x('Written in %1$s. Translation into %2$s:', 'inquiry email', 'gsm-ai-vortex-chatbox'), gsmVtxLangLabel($inq['message_lang'] ?? ''), gsmVtxLangLabel($inq['tr_to'] ?? ''))) . '</div>';
		$h .= '<div style="white-space:pre-wrap;margin-top:4px;padding:10px 14px;border:1px dashed ' . $p['line'] . ';border-radius:6px;font-size:14px;">' . $e($inq['message_tr']) . '</div>';
	}
	$h .= '<table role="presentation" style="margin-top:16px;font-size:14px;border-collapse:collapse;color:' . $p['text'] . ';">';
	if ($inq['name'] !== '') $h .= '<tr><td style="' . $label . '">' . $e(_x('Name', 'inquiry email', 'gsm-ai-vortex-chatbox')) . '</td><td><strong>' . $e($inq['name']) . '</strong></td></tr>';
	$contactHtml = $inq['contact']['type'] === 'email' ? '<a style="' . $link . '" href="mailto:' . esc_attr($inq['contact']['value']) . '">' . $e($inq['contact']['value']) . '</a>' : '<a style="' . $link . '" href="tel:' . esc_attr(preg_replace('/[^\d+]/', '', $inq['contact']['value'])) . '">' . $e($inq['contact']['value']) . '</a>';
	$h .= '<tr><td style="' . $label . '">' . $e($inq['contact']['type'] === 'email' ? _x('Email', 'inquiry email', 'gsm-ai-vortex-chatbox') : _x('Phone', 'inquiry email', 'gsm-ai-vortex-chatbox')) . '</td><td><strong>' . $contactHtml . '</strong></td></tr>';
	if (!empty($inq['page']['url'])) $h .= '<tr><td style="' . $label . '">' . $e(_x('Asked on', 'inquiry email', 'gsm-ai-vortex-chatbox')) . '</td><td><a style="' . $link . '" href="' . esc_url($inq['page']['url']) . '">' . $e($inq['page']['name']) . '</a></td></tr>';
	$h .= '<tr><td style="' . $label . '">' . $e(_x('Consent', 'inquiry email', 'gsm-ai-vortex-chatbox')) . '</td><td>' . $e(_x('The customer agreed to be contacted about this inquiry.', 'inquiry email', 'gsm-ai-vortex-chatbox')) . '</td></tr></table>';
	if ($inq['transcript']) {
		$h .= '<div style="margin-top:22px;font-size:13px;font-weight:700;color:' . $p['muted'] . ';text-transform:uppercase;letter-spacing:.06em;">' . $e(_x('The conversation', 'inquiry email', 'gsm-ai-vortex-chatbox')) . '</div>';
		/* translators: %s: flag + language name */
		if (!empty($inq['transcript_lang'])) $h .= '<div style="margin-top:4px;font-size:12px;color:' . $p['muted'] . ';">' . $e(sprintf(_x('Written in %s - the translation is under each message.', 'inquiry email', 'gsm-ai-vortex-chatbox'), gsmVtxLangLabel($inq['transcript_lang']))) . '</div>';
		foreach ($inq['transcript'] as $line) {
			$isCustomer = $line[0] === 'customer';
			$text = $e(mb_strimwidth($line[1], 0, 1200, '…'));
			$text = preg_replace('~https?://[^\s()<>]+~', '<a style="' . $link . '" href="$0">$0</a>', $text);
			$h .= '<div style="margin-top:8px;padding:9px 12px;border-radius:8px;font-size:13px;white-space:pre-wrap;word-break:break-word;' . ($isCustomer ? 'background:' . $p['tile'] . ';border:1px solid ' . $p['line'] . ';' : 'border:1px solid ' . $p['line'] . ';color:' . $p['muted'] . ';') . '"><strong style="color:' . ($isCustomer ? $p['accent'] : $p['text']) . ';">' . $e($isCustomer ? _x('Customer', 'inquiry email', 'gsm-ai-vortex-chatbox') : _x('Chat', 'inquiry email', 'gsm-ai-vortex-chatbox')) . ':</strong> ' . $text . (!empty($line[2]) ? '<div style="margin-top:4px;padding-top:4px;border-top:1px dashed ' . $p['line'] . ';font-style:italic;">' . $e(mb_strimwidth($line[2], 0, 1200, '…')) . '</div>' : '') . '</div>';
		}
	}
	$h .= '</div></div></div>';
	/* translators: %s: start of the customer's message */
	$subject = sprintf(_x('Inquiry from the chat: %s', 'inquiry email', 'gsm-ai-vortex-chatbox'), mb_strimwidth(preg_replace('/\s+/', ' ', $inq['message']), 0, 70, '…'));
	return [$subject, $h];
}

function gsmVtxInquiryEmail($inq) {
	[$theme, $mode] = gsmVtxInquiryMailTheme();
	$inq = gsmVtxInquiryTranslate($inq, gsmVtxInquiryMailLocale()); // 3.1.36: the customer's words in the email language
	[$subject, $h] = gsmVtxInquiryInLanguage(gsmVtxInquiryMailLocale(), function () use ($inq, $theme, $mode) { return gsmVtxInquiryMail($inq, $theme, $mode); });
	$headers = ['Content-Type: text/html; charset=UTF-8'];
	if ($inq['contact']['type'] === 'email') $headers[] = 'Reply-To: ' . ($inq['name'] !== '' ? str_replace(["\r", "\n", '<', '>', ','], '', $inq['name']) . ' ' : '') . '<' . $inq['contact']['value'] . '>';
	return wp_mail(array_map('trim', explode(',', gsmVtxInquiryRecipients())), $subject, $h, $headers);
}

# live preview in the Features tab: an example inquiry in the language / theme picked in the form (not saved yet)
add_action('wp_ajax_gsm_vtx_inquiry_mail_preview', function () {
	check_ajax_referer('gsm_vtx_inquiry_mail_preview', 'nonce'); // 3.1.37 (wp.org review): the nonce on its own, then the permission
	if (!gsmVtxCan('settings')) wp_send_json_error();
	$lang = sanitize_text_field(wp_unslash($_POST['lang'] ?? ''));
	$pickTheme = sanitize_key($_POST['theme'] ?? '');
	$pickMode = sanitize_key($_POST['mode'] ?? '');
	$locale = isset(gsmVtxMailLocales()[$lang]) ? $lang : (isset(gsmVtxMailLocales()[get_locale()]) ? get_locale() : 'en_US');
	# the theme shown in the picker right now (may be newer than the saved one)
	$look = gsmVtxMailThemeParse(gsmVtxMailThemeSanitize(sanitize_text_field(wp_unslash($_POST['look'] ?? ''))));
	[$theme, $mode] = $look ?: (isset(gsmVtxAdminThemes()[$pickTheme]) ? [$pickTheme, $pickMode === 'dark' ? 'dark' : 'light'] : gsmVtxInquiryMailTheme());
	$product = function_exists('wc_get_products') ? current(wc_get_products(['status' => 'publish', 'limit' => 1, 'orderby' => 'rand'])) : null;
	$page = $product ? ['url' => get_permalink($product->get_id()), 'name' => $product->get_name()] : ['url' => home_url('/'), 'name' => get_bloginfo('name')];
	[$subject, $html] = gsmVtxInquiryInLanguage($locale, function () use ($page, $theme, $mode) {
		$inq = [
			'reason'		=> 'bulk',
			'message'		=> _x('I would like to ask about a discount for 10 pieces of this product.', 'inquiry email', 'gsm-ai-vortex-chatbox'),
			'name'			=> _x('Example customer', 'inquiry email', 'gsm-ai-vortex-chatbox'),
			'contact'		=> ['type' => 'email', 'value' => 'customer@example.com'],
			'page'			=> $page,
			'transcript'	=> [
				/* translators: %s: product page address */
				['customer', sprintf(_x('Can I get a discount if I order 10 pieces? %s', 'inquiry email', 'gsm-ai-vortex-chatbox'), $page['url'])],
				['chat', _x('The seller will answer that personally. You can send an inquiry right here in the chat.', 'inquiry email', 'gsm-ai-vortex-chatbox')],
			],
		];
		return gsmVtxInquiryMail($inq, $theme, $mode);
	});
	wp_send_json_success(['subject' => $subject, 'html' => '<!doctype html><html><head><meta charset="utf-8"><base target="_blank"></head><body style="margin:0;">' . $html . '</body></html>']);
});

# inquiries in a period (Statistics, reports, chart): per local day + total
function gsmVtxInquiryCounts($start, $end) {
	global $wpdb;
	$table = $wpdb->prefix . 'gsm_vtx_inquiries';
	$out = ['daily' => [], 'total' => 0];
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare()
	if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) return $out;
	// phpcs:enable
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare()
	foreach ((array)$wpdb->get_results($wpdb->prepare('SELECT DATE(created) AS day, COUNT(*) AS n FROM %i WHERE created >= %s AND created <= %s GROUP BY DATE(created)', $table, $start . ' 00:00:00', $end . ' 23:59:59')) as $row) {
	// phpcs:enable
		$out['daily'][$row->day] = (int)$row->n;
		$out['total'] += (int)$row->n;
	}
	return $out;
}

# inquiries of one visitor (View Chat, list mark)
/** 3.1.40: saved translation of an inquiry's message into $to (its own column; older inquiries: the 90-day transient). */
function gsmVtxInquiryTrOf($inq, $to) {
	$all = json_decode((string)($inq->translations ?? ''), true);
	if (is_array($all) && is_string($all[$to] ?? null)) return $all[$to];
	return gsmVtxInquiryTranslation((string)$inq->message, $to);
}

/** 3.1.40: keeps a translation of the inquiry $id into $to with the inquiry (merged with the other languages). */
function gsmVtxInquiryTrSave($id, $to, $text) {
	global $wpdb;
	$table = $wpdb->prefix . 'gsm_vtx_inquiries';
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table (created by this plugin, no WP API for it), read fresh before the write
	$all = json_decode((string)$wpdb->get_var($wpdb->prepare('SELECT translations FROM %i WHERE id = %d', $table, (int)$id)), true);
	$all = is_array($all) ? $all : [];
	$all[sanitize_key($to)] = mb_substr((string)$text, 0, 8000);
	$wpdb->update($table, ['translations' => wp_json_encode($all, JSON_UNESCAPED_UNICODE)], ['id' => (int)$id], ['%s'], ['%d']);
	// phpcs:enable
}

function gsmVtxInquiriesOf($sessionId) {
	global $wpdb;
	$table = $wpdb->prefix . 'gsm_vtx_inquiries';
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare()
	if ($sessionId === '' || $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) return [];
	// phpcs:enable
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare()
	return (array)$wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE session_id = %s ORDER BY created', $table, $sessionId));
	// phpcs:enable
}
