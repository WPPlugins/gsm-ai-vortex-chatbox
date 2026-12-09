<?php
/**
 * GSM Vortex - Visitor fingerprint, chat sessions table and its upgrade
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

/**
 * Visitor fingerprint (IP + User Agent) - same key is used for chat logs and ATC statistics
 */
function gsmVtxGetVisitorData() {
	$ipRaw = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
	$ipAddress = filter_var($ipRaw, FILTER_VALIDATE_IP) ? $ipRaw : '0.0.0.0';

	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized on the next line; not unslashed on purpose: the fingerprint md5(IP + UA) must stay the same as in saved conversations
	$uaRaw = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : 'Unknown';
	$userAgent = mb_substr(sanitize_text_field($uaRaw), 0, 500);

	return [
		'ip'			=> $ipAddress,
		'user_agent'	=> $userAgent,
		'fingerprint'	=> md5($ipAddress . $userAgent)
	];
}

/**
 * CHAT <-> ORDER LINK (2.71) - sessions.order_ids lists orders placed after a conversation, order meta _gsm_vtx_session_id
 * Match = same visitor fingerprint (IP + user agent) as the chat; older AI-assisted orders are linked once on upgrade
 * from the IP and user agent WooCommerce saved on the order
 */

# replacing the plugin file does not run the activation hook - add the new column + link older orders once
add_action('admin_init', 'gsmVtxMaybeUpgradeDb');
function gsmVtxMaybeUpgradeDb() {
	$installed = (string)get_option('gsmVtxDbVersion');
	if ($installed === GSM_VTX_DB_VERSION) return;
	gsmVtxCreateTables();
	# 2.79 FAQ by topic: "resolved" items are gone (decisions are per topic now); questions read again with the new rule
	# (one item per answer - the 2.78 duplicates under two products disappear)
	if (version_compare($installed ?: '0', '2.79', '<') && $installed !== '') {
		global $wpdb;
		$wpdb->query($wpdb->prepare("UPDATE %i SET status = 'open' WHERE status = 'resolved'", $wpdb->prefix . 'gsm_vtx_faq')); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, one-time upgrade, fixed query
		if (gsmVtxFaqEnabled()) gsmVtxFaqBackfill();
	}
	# 3.1.4: earlier orders linked to a conversation - mark the lines the chat had shown (once, newest 2000)
	# 3.1.64: same pass again for the wider credit (mentioned / similar, every conversation of the visitor) - only adds marks
	if (function_exists('wc_get_orders') && version_compare($installed ?: '0', '3.1.64', '<') && $installed !== '') gsmVtxMarkShownBackfill();
	# link repair + backfill only once, when coming from before 2.73 (not again on every later table change)
	if (function_exists('wc_get_orders') && version_compare($installed ?: '0', '2.73', '<')) {
		gsmVtxRepairChatOrderLinks();
		foreach (array_slice(array_keys(gsmVtxAssistedOrders()), 0, 1000) as $orderId) gsmVtxLinkOrderToChat(wc_get_order($orderId));
	}
}

function gsmVtxMarkShownBackfill() {
	global $wpdb;
	$lists = $wpdb->get_col($wpdb->prepare("SELECT order_ids FROM %i WHERE order_ids <> '' ORDER BY id DESC LIMIT 2000", $wpdb->prefix . 'gsm_vtx_sessions')); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, one-time upgrade
	$marked = 0;
	foreach ((array)$lists as $list) {
		foreach (array_filter(array_map('intval', explode(',', (string)$list))) as $orderId) $marked += gsmVtxMarkShownOrderItems(wc_get_order($orderId));
	}
	update_option('gsmVtxShownBackfill', ['at' => time(), 'lines' => $marked], false);
	return $marked;
}

/**
 * AI-assisted orders (_gsm_vtx_assisted = yes) straight from the database: [order id => total], newest first.
 * 2.73 - wc_get_orders() with 'meta_query' is silently IGNORED when orders are stored as posts (no HPOS): it returned
 * EVERY order, so "AI orders" / "AI revenue" showed all shop orders and the 2.71 backfill linked all of them to chats.
 * $start / $end: local dates (Y-m-d) or null; $paidOnly: processing / completed / on-hold.
 */
function gsmVtxAssistedOrders($start = null, $end = null, $paidOnly = false, $hpos = null, $withDate = false) { // 3.1.7 $withDate: [id => [total, local Y-m-d]]
	global $wpdb;
	if ($hpos === null) $hpos = class_exists('\\Automattic\\WooCommerce\\Utilities\\OrderUtil') && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	$where = ''; $params = [];
	$dateCol = $hpos ? 'o.date_created_gmt' : 'o.post_date_gmt';
	if ($start) { $where .= " AND $dateCol >= %s"; $params[] = get_gmt_from_date($start . ' 00:00:00'); }
	if ($end) { $where .= " AND $dateCol <= %s"; $params[] = get_gmt_from_date($end . ' 23:59:59'); }
	$statuses = $paidOnly ? " AND o.%i IN ('wc-processing', 'wc-completed', 'wc-on-hold')" : '';
	if ($hpos) {
		$sql = "SELECT o.id, o.total_amount AS total, $dateCol AS created FROM %i o
			JOIN %i m ON m.order_id = o.id AND m.meta_key = '_gsm_vtx_assisted' AND m.meta_value = 'yes'
			WHERE o.type = 'shop_order'$statuses$where ORDER BY $dateCol DESC";
		$tables = [$wpdb->prefix . 'wc_orders', $wpdb->prefix . 'wc_orders_meta'];
		if ($paidOnly) $tables[] = 'status';
	} else {
		$sql = "SELECT o.ID AS id, t.meta_value AS total, $dateCol AS created FROM %i o
			JOIN %i m ON m.post_id = o.ID AND m.meta_key = '_gsm_vtx_assisted' AND m.meta_value = 'yes'
			LEFT JOIN %i t ON t.post_id = o.ID AND t.meta_key = '_order_total'
			WHERE o.post_type = 'shop_order'$statuses$where ORDER BY $dateCol DESC";
		$tables = [$wpdb->posts, $wpdb->postmeta, $wpdb->postmeta];
		if ($paidOnly) $tables[] = 'post_status';
	}
	// $dateCol is one of two fixed column names; $statuses / $where hold only placeholders, every value goes through prepare()
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- WooCommerce order tables (HPOS / posts) have no API for this meta filter (see above)
	$rows = $wpdb->get_results($wpdb->prepare($sql, array_merge($tables, $params)));
	$out = [];
	foreach ((array)$rows as $row) $out[(int)$row->id] = $withDate ? [(float)$row->total, substr(get_date_from_gmt($row->created), 0, 10), substr(get_date_from_gmt($row->created), 0, 13)] : (float)$row->total; // [total, Y-m-d, Y-m-d H]
	return $out;
}

/**
 * One-time repair (2.73): a conversation keeps only orders that really are AI-assisted - the 2.71 backfill linked every
 * order of the same device on shops without HPOS (also orders placed BEFORE the chat). Only Vortex data is changed
 * (sessions.order_ids + the order's _gsm_vtx_session_id meta), the orders themselves stay as they are.
 */
function gsmVtxRepairChatOrderLinks() {
	global $wpdb;
	$table = $wpdb->prefix . 'gsm_vtx_sessions';
	$assisted = gsmVtxAssistedOrders();
	$removed = 0;
	foreach ((array)$wpdb->get_results($wpdb->prepare("SELECT id, order_ids FROM %i WHERE order_ids <> ''", $table)) as $row) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, one-time repair
		$ids = array_filter(array_map('intval', explode(',', (string)$row->order_ids)));
		$keep = array_values(array_filter($ids, function ($id) use ($assisted) { return isset($assisted[$id]); }));
		if (count($keep) === count($ids)) continue;
		foreach (array_diff($ids, $keep) as $orderId) {
			$order = wc_get_order($orderId);
			if ($order && (int)$order->get_meta('_gsm_vtx_session_id') === (int)$row->id) { $order->delete_meta_data('_gsm_vtx_session_id'); $order->save_meta_data(); }
			$removed++;
		}
		$wpdb->update($table, ['order_ids' => implode(',', $keep)], ['id' => $row->id], ['%s'], ['%d']); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, write
	}
	update_option('gsmVtxLinkRepair', ['time' => current_time('mysql'), 'removed' => $removed], false);
	return $removed;
}

/**
 * Test visitors (2.82, after a colleague's audit tool and the author's own tests filled the numbers with 429 errors and a
 * fake "asked for" row): conversations from these IP addresses are still saved and shown (filter "Test conversations"),
 * but stay out of every number - KPIs, chart, reports, header readouts, "Stopped before the AI", "asked for", FAQ - and
 * are never stopped after blocked answers (an audit must be able to send all its attacks). Exact addresses only: a
 * range would also hide real customers of the same mobile operator.
 */
function gsmVtxTestIps() {
	static $cache = [];
	$raw = (string)get_option('gsmVtxTestIps', '');
	if (!isset($cache[$raw])) {
		$ips = [];
		foreach (preg_split('/[\s,;]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) as $ip) if (filter_var($ip, FILTER_VALIDATE_IP)) $ips[] = $ip;
		$cache[$raw] = array_values(array_unique($ips));
	}
	return $cache[$raw];
}

function gsmVtxIsTestVisitor() {
	$ip = sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'] ?? ''));
	return $ip !== '' && in_array($ip, gsmVtxTestIps(), true);
}

/**
 * Test-visitor filter for the sessions table (3.1.44, wp.org review: placeholders, not esc_sql) as [SQL, values] for
 * $wpdb->prepare(): ['', []] without test addresses, " AND ip_address NOT IN (%s, ...)" or, $only, " AND ip_address IN (%s, ...)".
 */
function gsmVtxTestIpsWhere($only = false) {
	$ips = gsmVtxTestIps();
	if (!$ips) return [$only ? ' AND 0' : '', []];
	return [' AND ip_address ' . ($only ? 'IN' : 'NOT IN') . ' (' . implode(', ', array_fill(0, count($ips), '%s')) . ')', $ips];
}

function gsmVtxSanitizeTestIps($v) {
	$out = [];
	foreach (preg_split('/[\s,;]+/', (string)$v, -1, PREG_SPLIT_NO_EMPTY) as $ip) if (filter_var($ip, FILTER_VALIDATE_IP)) $out[] = $ip;
	return implode("\n", array_unique($out));
}

/**
 * How this site sends email (2.92): 'smtp' (an SMTP plugin / phpmailer_init sets SMTP), 'api' (a plugin replaces
 * wp_mail or sends through a provider API) or 'php' (PHP mail() / sendmail - often lands in spam or is not delivered).
 * Reports, inquiries and the waiting list send through wp_mail, so 'php' gets a warning in the admin.
 * The phpmailer_init hooks run on a throwaway PHPMailer that never sends; the answer is cached for 12 hours.
 */
function gsmVtxMailTransport($fresh = false) {
	$cached = $fresh ? false : get_transient('gsm_vtx_mail_transport');
	if (is_string($cached)) return $cached;
	$transport = 'php';
	$fn = new ReflectionFunction('wp_mail');
	if (has_filter('pre_wp_mail') || wp_normalize_path((string)$fn->getFileName()) !== wp_normalize_path(ABSPATH . WPINC . '/pluggable.php')) {
		$transport = 'api';
	} elseif (has_action('phpmailer_init')) {
		if (!class_exists('PHPMailer\PHPMailer\PHPMailer')) {
			require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php'; // used right below; the probe never sends, so no SMTP / Exception class (3.1.44)
		}
		$probe = new PHPMailer\PHPMailer\PHPMailer(false);
		$probe->isMail();
		try {
			do_action_ref_array('phpmailer_init', [&$probe]);
		} catch (Throwable $e) {
			// a mailer plugin that fails on a probe still counts as configured
		}
		$mailer = strtolower((string)$probe->Mailer);
		$transport = $mailer === 'smtp' ? 'smtp' : (in_array($mailer, ['mail', 'sendmail', 'qmail'], true) ? 'php' : 'api');
	}
	set_transient('gsm_vtx_mail_transport', $transport, 12 * HOUR_IN_SECONDS);
	return $transport;
}

/** Warning box for screens whose feature sends email (reports, inquiries, waiting list). Empty when delivery is set up. */
function gsmVtxMailWarningHtml() {
	if (gsmVtxMailTransport() !== 'php') return '';
	return '<div class="notice notice-warning gsm-vtx-notice"><p><strong>' . esc_html__('Email delivery is not secured on this site.', 'gsm-ai-vortex-chatbox') . '</strong> '
		. esc_html__('WordPress sends through the server\'s PHP mail(), so reports and notifications may land in spam or never arrive. Install and set up an SMTP plugin (e.g. WP Mail SMTP or FluentSMTP) with your domain\'s mailbox.', 'gsm-ai-vortex-chatbox')
		. ' <a href="' . esc_url(admin_url('plugin-install.php?s=smtp&tab=search&type=term')) . '">' . esc_html__('Find an SMTP plugin', 'gsm-ai-vortex-chatbox') . '</a></p></div>';
}

/**
 * SALES ATTRIBUTION (2.92, author: "Vortex never seems to sell"). Before, the "chat helped" mark lived only in the
 * WooCommerce session: it was lost when the visitor had no cart yet while chatting (WooCommerce does not save a session
 * without its cookie) and after ~2 days (session expiry), so later purchases were never counted. Now a first-party
 * cookie remembers the chat for GSM_VTX_ASSIST_DAYS (filter gsm_vtx_assist_days): "chat" after an answer, "atc" after
 * adding a product from the chat (strongest signal - never downgraded to "chat"), with the id of the conversation row
 * so the order links to the right conversation even when the visitor's IP changed. Signed (HMAC with the site salt).
 */
const GSM_VTX_ASSIST_COOKIE = 'gsm_vtx_assist';

function gsmVtxAssistDays() {
	return max(1, (int)apply_filters('gsm_vtx_assist_days', 30));
}

function gsmVtxAssistSet($type, $rowId = null) {
	if (headers_sent()) return;
	$prev = gsmVtxAssistGet();
	if ($prev && $prev['type'] === 'atc') $type = 'atc';
	$rowId = (int)($rowId ?: ($prev['row'] ?? 0));
	$body = $type . '.' . $rowId . '.' . time();
	$value = $body . '.' . substr(hash_hmac('sha256', $body, wp_salt('auth')), 0, 16);
	$_COOKIE[GSM_VTX_ASSIST_COOKIE] = $value; // visible to the rest of this request too
	setcookie(GSM_VTX_ASSIST_COOKIE, $value, ['expires' => time() + gsmVtxAssistDays() * DAY_IN_SECONDS, 'path' => COOKIEPATH ?: '/', 'domain' => COOKIE_DOMAIN ?: '', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax']);
}

/** ['type' => chat|atc, 'row' => conversation id or 0, 'at' => timestamp] or null (none, forged or older than the window). */
function gsmVtxAssistGet() {
	$v = sanitize_text_field(wp_unslash($_COOKIE[GSM_VTX_ASSIST_COOKIE] ?? '')); // signed value, format checked by the regex below
	if (!preg_match('/^(chat|atc)\.(\d+)\.(\d+)\.([a-f0-9]{16})$/', $v, $m)) return null;
	if (!hash_equals(substr(hash_hmac('sha256', $m[1] . '.' . $m[2] . '.' . $m[3], wp_salt('auth')), 0, 16), $m[4])) return null;
	if ((int)$m[3] < time() - gsmVtxAssistDays() * DAY_IN_SECONDS) return null;
	return ['type' => $m[1], 'row' => (int)$m[2], 'at' => (int)$m[3]];
}
