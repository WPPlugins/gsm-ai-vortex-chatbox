<?php
/**
 * GSM Vortex - Numbers shared by Statistics (tabs) and Reports (2.76). Dates are local Y-m-d.
 * Shop numbers count paid orders (processing / completed / on-hold) and work with HPOS and with orders stored as posts.
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

/**
 * Shop parts (sales tab, sales sections of reports) only when WooCommerce is active AND the shop has something to show:
 * published products and at least one order. Author 2026-10-26: "what is the point of Woo reports with nothing to show".
 */
function gsmVtxWooHasData() {
	static $has = null;
	if ($has !== null) return $has;
	if (!class_exists('WooCommerce') || !function_exists('wc_get_orders')) return $has = false;
	$cached = get_transient('gsm_vtx_woo_has_data');
	if ($cached !== false) return $has = ($cached === 'yes');
	global $wpdb;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- report numbers over WooCommerce / own tables (no WC API for these sums); table names from $wpdb, $orders / $chatJoin hold only %i placeholders (gsmVtxOrdersSource), every table name and value goes through prepare()
	$products = (int)$wpdb->get_var($wpdb->prepare("SELECT 1 FROM %i WHERE post_type = 'product' AND post_status = 'publish' LIMIT 1", $wpdb->posts));
	// phpcs:enable
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- report numbers over WooCommerce / own tables (no WC API for these sums); table names from $wpdb, $orders / $chatJoin hold only %i placeholders (gsmVtxOrdersSource), every table name and value goes through prepare()
	$orders = (int)$wpdb->get_var(gsmVtxOrdersHpos()
		? $wpdb->prepare("SELECT 1 FROM %i WHERE type = 'shop_order' LIMIT 1", $wpdb->prefix . 'wc_orders')
		: $wpdb->prepare("SELECT 1 FROM %i WHERE post_type = 'shop_order' LIMIT 1", $wpdb->posts));
	// phpcs:enable
	$has = ($products && $orders);
	set_transient('gsm_vtx_woo_has_data', $has ? 'yes' : 'no', 12 * HOUR_IN_SECONDS);
	return $has;
}

function gsmVtxOrdersHpos() {
	return class_exists('\Automattic\WooCommerce\Utilities\OrderUtil') && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
}

# orders table as (id, status, created GMT, type, total) - the same columns for HPOS and posts.
# 3.1.44: [subquery with %i placeholders, table names] - the caller puts both into $wpdb->prepare()
function gsmVtxOrdersSource() {
	global $wpdb;
	return gsmVtxOrdersHpos()
		? ['SELECT id, status, date_created_gmt AS created, type, total_amount AS total FROM %i', [$wpdb->prefix . 'wc_orders']]
		: ["SELECT p.ID AS id, p.post_status AS status, p.post_date_gmt AS created, p.post_type AS type, CAST(pm.meta_value AS DECIMAL(14,4)) AS total
			FROM %i p LEFT JOIN %i pm ON pm.post_id = p.ID AND pm.meta_key = '_order_total'", [$wpdb->posts, $wpdb->postmeta]];
}

/**
 * All paid orders of the shop in the period: ['orders' => n, 'revenue' => sum]
 */
function gsmVtxShopOrderTotals($start, $end) {
	global $wpdb;
	if (!function_exists('wc_get_orders')) return ['orders' => 0, 'revenue' => 0.0];
	[$orders, $orderTables] = gsmVtxOrdersSource(); // subquery with %i placeholders + its tables
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- report numbers over WooCommerce / own tables (no WC API for these sums); table names from $wpdb, $orders / $chatJoin hold only %i placeholders (gsmVtxOrdersSource), every table name and value goes through prepare()
	$row = $wpdb->get_row($wpdb->prepare(
		"SELECT COUNT(*) AS orders, SUM(o.total) AS revenue FROM ($orders) o
		WHERE o.type = 'shop_order' AND o.status IN ('wc-processing', 'wc-completed', 'wc-on-hold') AND o.created BETWEEN %s AND %s",
		array_merge($orderTables, [get_gmt_from_date($start . ' 00:00:00'), get_gmt_from_date($end . ' 23:59:59')])
	));
	// phpcs:enable
	return ['orders' => (int)($row->orders ?? 0), 'revenue' => (float)($row->revenue ?? 0)];
}

/**
 * Best selling products in the period: [['id', 'name', 'qty', 'total', 'url'], ...]
 * $chatOnly: only order lines the customer added with the chat buttons (2.73+, meta _gsm_vtx_chat)
 */
function gsmVtxTopProducts($start, $end, $chatOnly = false, $limit = 10) {
	global $wpdb;
	if (!function_exists('wc_get_orders')) return [];
	$meta = $wpdb->prefix . 'woocommerce_order_itemmeta';
	[$orders, $orderTables] = gsmVtxOrdersSource(); // subquery with %i placeholders + its tables
	$chatJoin = $chatOnly ? "JOIN %i c ON c.order_item_id = i.order_item_id AND c.meta_key = '_gsm_vtx_chat' AND c.meta_value IN ('yes', 'shown', 'mentioned', 'similar')" : '';
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- report numbers over WooCommerce / own tables (no WC API for these sums); table names from $wpdb, $orders / $chatJoin hold only %i placeholders (gsmVtxOrdersSource), every table name and value goes through prepare()
	$rows = $wpdb->get_results($wpdb->prepare(
		"SELECT CAST(p.meta_value AS UNSIGNED) AS product_id, MAX(i.order_item_name) AS name,
			SUM(CAST(q.meta_value AS DECIMAL(12,3))) AS qty, SUM(CAST(t.meta_value AS DECIMAL(14,4))) AS total
		FROM %i i
		$chatJoin
		JOIN %i p ON p.order_item_id = i.order_item_id AND p.meta_key = '_product_id'
		JOIN %i q ON q.order_item_id = i.order_item_id AND q.meta_key = '_qty'
		LEFT JOIN %i t ON t.order_item_id = i.order_item_id AND t.meta_key = '_line_total'
		JOIN ($orders) o ON o.id = i.order_id
		WHERE i.order_item_type = 'line_item' AND o.type = 'shop_order' AND o.status IN ('wc-processing', 'wc-completed', 'wc-on-hold') AND o.created BETWEEN %s AND %s
		GROUP BY product_id ORDER BY qty DESC, total DESC LIMIT %d",
		array_merge([$wpdb->prefix . 'woocommerce_order_items'], $chatOnly ? [$meta] : [], [$meta, $meta, $meta], $orderTables, [get_gmt_from_date($start . ' 00:00:00'), get_gmt_from_date($end . ' 23:59:59'), $limit])
	));
	// phpcs:enable
	$out = [];
	foreach ((array)$rows as $row) {
		# title as written in the shop (get_the_title would turn "-" into "–")
		$name = (string)get_post_field('post_title', (int)$row->product_id);
		$out[] = [
			'id'	=> (int)$row->product_id,
			'name'	=> wp_strip_all_tags($name !== '' ? $name : $row->name),
			'qty'	=> (int)round((float)$row->qty),
			'total'	=> (float)$row->total,
			'url'	=> get_permalink((int)$row->product_id) ?: '',
		];
	}
	return $out;
}

/**
 * Chat numbers of a period (works without WooCommerce): conversations, questions (= answers), conversations with
 * add to cart / with an order, "asked for, not available"
 */
function gsmVtxChatTotals($start, $end) {
	global $wpdb;
	$table = $wpdb->prefix . 'gsm_vtx_sessions';
	[$testSql, $testArgs] = gsmVtxTestIpsWhere();
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, live numbers; $testSql holds only %s placeholders (gsmVtxTestIpsWhere), every value goes through prepare()
	$t = $wpdb->get_row($wpdb->prepare(
		"SELECT COUNT(*) AS sessions, SUM(msg_count) AS msgs, SUM(atc_hits) AS atc, SUM(atc_hits > 0) AS atc_sessions, SUM(order_ids <> '') AS sale_sessions
		FROM %i WHERE last_updated >= %s AND last_updated <= %s$testSql", array_merge([$table, $start . ' 00:00:00', $end . ' 23:59:59'], $testArgs)
	));
	// phpcs:enable
	return [
		'sessions'		=> (int)($t->sessions ?? 0),
		'questions'		=> (int)($t->msgs ?? 0),
		'atc'			=> (int)($t->atc ?? 0),
		'atc_sessions'	=> (int)($t->atc_sessions ?? 0),
		'sale_sessions'	=> (int)($t->sale_sessions ?? 0),
		'not_found'		=> gsmVtxRequestCount($start, $end),
	];
}

/**
 * Pages the questions were asked on (feature "Chat knows the page"): [['name', 'url', 'count'], ...]
 */
function gsmVtxTopAskedPages($start, $end, $limit = 8) {
	global $wpdb;
	[$testSql, $testArgs] = gsmVtxTestIpsWhere();
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, live numbers; $testSql holds only %s placeholders (gsmVtxTestIpsWhere), every value goes through prepare()
	$rows = $wpdb->get_col($wpdb->prepare(
		"SELECT chat_log FROM %i WHERE last_updated >= %s AND last_updated <= %s AND chat_log LIKE %s$testSql LIMIT 3000",
		array_merge([$wpdb->prefix . 'gsm_vtx_sessions', $start . ' 00:00:00', $end . ' 23:59:59', '%"pg"%'], $testArgs)
	));
	// phpcs:enable
	$count = [];
	foreach ((array)$rows as $json) {
		foreach ((array)json_decode($json, true) as $message) {
			if (empty($message['pg']['t'])) continue;
			$key = $message['pg']['t'] . ':' . ($message['pg']['id'] ?? '') . ':' . ($message['pg']['q'] ?? '');
			if (!isset($count[$key])) $count[$key] = ['ref' => $message['pg'], 'count' => 0];
			$count[$key]['count']++;
		}
	}
	uasort($count, function ($a, $b) { return $b['count'] <=> $a['count']; });
	$out = [];
	foreach (array_slice($count, 0, $limit) as $item) {
		$page = function_exists('gsmVtxResolvePage') ? gsmVtxResolvePage($item['ref']) : null;
		$out[] = ['name' => $page ? $page['name'] : $item['ref']['t'], 'url' => $page ? $page['url'] : '', 'count' => $item['count']];
	}
	return $out;
}

# money as the shop shows it (no ",00" on whole amounts); without WooCommerce a plain number
function gsmVtxMoney($amount) {
	return function_exists('wc_price') ? wp_strip_all_tags(wc_price($amount, ['decimals' => gsmVtxPriceDecimals($amount)])) : number_format_i18n($amount, 2);
}
