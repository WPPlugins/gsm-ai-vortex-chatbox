<?php
/**
 * GSM Vortex - Statistics page, KPIs, chart, conversation modal, admin preview of AI answers
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

/**
 * STATISTICS - filters shared by the page, CSV and PDF: period, search, result (all / cart / sale), sort column + direction
 */
function gsmVtxStatsFilters($src) {
	$today = current_time('Y-m-d');
	$isDate = function($d) { return is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d); };
	# date math on Y-m-d strings: WordPress runs PHP in UTC, so gmdate() gives the same day as date() did
	$defaultStart = gmdate('Y-m-d', strtotime($today . ' -6 days'));
	$f = [
		'today'			=> $today,
		'default_start'	=> $defaultStart,
		'start'			=> (!empty($src['start_date']) && $isDate($src['start_date'])) ? $src['start_date'] : $defaultStart,
		'end'			=> (!empty($src['end_date']) && $isDate($src['end_date'])) ? $src['end_date'] : $today,
		's'				=> isset($src['s']) ? sanitize_text_field(wp_unslash($src['s'])) : '',
		# 2.80: + search (started in the site search), inquiry (sent one to the seller), missing (asked for something not available)
		'result'		=> in_array($src['result'] ?? '', ['cart', 'sale', 'search', 'inquiry', 'missing', 'whatsapp', 'viber'], true) ? $src['result'] : 'all',
		'orderby'		=> in_array($src['orderby'] ?? '', ['date', 'visitor', 'msgs', 'cart', 'sale'], true) ? $src['orderby'] : 'date',
		'order'			=> (strtolower($src['order'] ?? '') === 'asc') ? 'asc' : 'desc',
		# tab (2.76): conversations (always) / sales (only with WooCommerce that has data)
		'view'			=> (($src['view'] ?? '') === 'sales' && gsmVtxWooHasData()) ? 'sales' : 'chat',
		# 2.82: test visitors (Security > Test visitors) - out of the numbers, shown only on request
		'test'			=> (($src['test'] ?? '') === 'only') ? 'only' : '',
	];
	# without a shop there is nothing to filter by cart / sale
	if (!gsmVtxWooHasData() && in_array($f['result'], ['cart', 'sale'], true)) $f['result'] = 'all';
	if ($f['start'] > $f['end']) { $swap = $f['start']; $f['start'] = $f['end']; $f['end'] = $swap; }
	return $f;
}

# non-default filters as URL args (links keep the current view)
function gsmVtxStatsArgs($f, $extra = []) {
	$args = ['start_date' => $f['start'], 'end_date' => $f['end']];
	if ($f['s'] !== '') $args['s'] = $f['s'];
	if ($f['result'] !== 'all') $args['result'] = $f['result'];
	if ($f['orderby'] !== 'date' || $f['order'] !== 'desc') { $args['orderby'] = $f['orderby']; $args['order'] = $f['order']; }
	if (($f['view'] ?? 'chat') === 'sales') $args['view'] = 'sales';
	if (($f['test'] ?? '') === 'only') $args['test'] = 'only';
	return array_merge($args, $extra);
}

/**
 * WHERE of the sessions list / numbers (3.1.44, wp.org review): [SQL with %s / %i placeholders, values] - the caller
 * passes both to $wpdb->prepare(), nothing is escaped here.
 */
function gsmVtxStatsWhere($f) {
	global $wpdb;
	$sql = ' WHERE last_updated >= %s AND last_updated <= %s';
	$args = [$f['start'] . ' 00:00:00', $f['end'] . ' 23:59:59'];
	[$testSql, $testArgs] = gsmVtxTestIpsWhere(($f['test'] ?? '') === 'only');
	$sql .= $testSql;
	$args = array_merge($args, $testArgs);
	if ($f['s'] !== '') {
		# author 2026-10-26: text of the conversation, IP address (or a part, "87.116"), browser / system ("Firefox",
		# "iPhone"), device ID (start of the visitor fingerprint = md5 of IP + browser) and the older ID (md5 of the IP only)
		$like = '%' . $wpdb->esc_like($f['s']) . '%';
		$or = ['chat_log LIKE %s', 'ip_address LIKE %s', 'user_agent LIKE %s'];
		array_push($args, $like, $like, $like);
		if (preg_match('/^[0-9a-f]{4,32}$/i', $f['s'])) {
			$prefix = $wpdb->esc_like(strtolower($f['s'])) . '%';
			$or[] = 'session_id LIKE %s';
			$or[] = 'MD5(ip_address) LIKE %s';
			array_push($args, $prefix, $prefix);
		}
		$sql .= ' AND (' . implode(' OR ', $or) . ')';
	}
	if ($f['result'] === 'cart') $sql .= ' AND atc_hits > 0';
	if ($f['result'] === 'whatsapp') $sql .= ' AND talk_whatsapp > 0'; // 3.1.42
	if ($f['result'] === 'viber') $sql .= ' AND talk_viber > 0';
	if ($f['result'] === 'sale') $sql .= " AND order_ids <> ''";
	if ($f['result'] === 'search') { $sql .= ' AND chat_log LIKE %s'; $args[] = '%"src":"search"%'; }
	if ($f['result'] === 'missing') { $sql .= ' AND chat_log LIKE %s'; $args[] = '%"nf":{%'; }
	if ($f['result'] === 'inquiry') {
		$inq = $wpdb->prefix . 'gsm_vtx_inquiries';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table, existence check
		if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $inq)) === $inq) { $sql .= ' AND session_id IN (SELECT session_id FROM %i)'; $args[] = $inq; }
		else $sql .= ' AND 0';
	}
	return [$sql, $args];
}

function gsmVtxStatsOrderBy($f) {
	$dir = strtoupper($f['order']);
	# visitor (author 2026-10-26): IP as a number (192.168.97.6 before 192.168.97.10), IPv4 addresses first, then IPv6
	# (4 / 16 bytes), then the device ID - conversations of one device stay together
	if ($f['orderby'] === 'visitor') return " ORDER BY LENGTH(INET6_ATON(ip_address)) ASC, INET6_ATON(ip_address) $dir, ip_address $dir, session_id $dir, last_updated DESC";
	$columns = ['date' => 'last_updated', 'msgs' => 'msg_count', 'cart' => 'atc_hits', 'sale' => "(order_ids <> '')"];
	return ' ORDER BY ' . $columns[$f['orderby']] . ' ' . $dir . ', last_updated DESC';
}

function gsmVtxStatsResultLabel($result) {
	$labels = ['all' => __('All conversations', 'gsm-ai-vortex-chatbox'), 'cart' => __('With add to cart', 'gsm-ai-vortex-chatbox'), 'sale' => __('With a sale', 'gsm-ai-vortex-chatbox'),
		'search' => __('Started in the site search', 'gsm-ai-vortex-chatbox'), 'inquiry' => __('With an inquiry to the seller', 'gsm-ai-vortex-chatbox'), 'missing' => __('Asked for something not available', 'gsm-ai-vortex-chatbox'),
		'whatsapp' => __('Opened WhatsApp from the chat', 'gsm-ai-vortex-chatbox'), 'viber' => __('Opened Viber from the chat', 'gsm-ai-vortex-chatbox')];
	return $labels[$result] ?? $labels['all'];
}

# orders linked to a conversation (number, total, status, edit link)
function gsmVtxRowOrders($row) {
	$orders = [];
	if (empty($row->order_ids) || !function_exists('wc_get_order')) return $orders;
	foreach (array_filter(array_map('intval', explode(',', $row->order_ids))) as $orderId) {
		$order = wc_get_order($orderId);
		if (!$order) continue;
		$orders[] = [
			'number'	=> $order->get_order_number(),
			'total'		=> (float)$order->get_total(),
			'total_txt'	=> wp_strip_all_tags(wc_price($order->get_total(), ['decimals' => gsmVtxPriceDecimals($order->get_total())])),
			'status'	=> $order->get_status(),
			'status_txt'=> wc_get_order_status_name($order->get_status()),
			'url'		=> $order->get_edit_order_url(),
		];
	}
	return $orders;
}

# chart data for the page and the PDF - every day of the period, also days without conversations
/**
 * Pieces sold that the customer added from the chat (2.73): order lines with _gsm_vtx_chat = yes in processing /
 * completed / on-hold orders created in the period. Per local day + total + number of orders. Works with HPOS and
 * with orders stored as posts. Counted from 2.73 on (before that the chat lines were not marked).
 */
/**
 * 3.1.4 (author 2026-11-15): the sales part of Statistics only when WooCommerce is there with a set-up shop (products +
 * orders, gsmVtxWooHasData) AND logging is on (sales are tied to the recorded conversations).
 */
function gsmVtxStatsShowSales() {
	return gsmVtxWooHasData() && get_option('gsmVtxStatsEnabled') === '1';
}

function gsmVtxStatsChatItemsSold($f) {
	global $wpdb;
	$result = ['daily' => [], 'hourly' => [], 'total' => 0, 'orders' => 0, 'kinds' => array_fill_keys(gsmVtxChatCreditKinds(), 0)]; // 3.1.64 pieces per kind of credit
	if (!function_exists('wc_get_orders')) return $result;
	$hpos = class_exists('\Automattic\WooCommerce\Utilities\OrderUtil') && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	$orders = $hpos
		? 'SELECT id, status, date_created_gmt AS created, type FROM %i'
		: 'SELECT ID AS id, post_status AS status, post_date_gmt AS created, post_type AS type FROM %i';
	$meta = $wpdb->prefix . 'woocommerce_order_itemmeta';
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- WooCommerce order tables (HPOS / posts) have no API for this item meta sum; $orders holds only a %i placeholder, every table name and value goes through prepare()
	$rows = $wpdb->get_results($wpdb->prepare(
		"SELECT o.id, o.created, SUM(CAST(q.meta_value AS DECIMAL(12,3))) AS qty,
			SUM(CASE WHEN m.meta_value = 'yes' THEN CAST(q.meta_value AS DECIMAL(12,3)) ELSE 0 END) AS k_yes,
			SUM(CASE WHEN m.meta_value = 'shown' THEN CAST(q.meta_value AS DECIMAL(12,3)) ELSE 0 END) AS k_shown,
			SUM(CASE WHEN m.meta_value = 'mentioned' THEN CAST(q.meta_value AS DECIMAL(12,3)) ELSE 0 END) AS k_mentioned,
			SUM(CASE WHEN m.meta_value = 'similar' THEN CAST(q.meta_value AS DECIMAL(12,3)) ELSE 0 END) AS k_similar
		FROM %i i
		JOIN %i m ON m.order_item_id = i.order_item_id AND m.meta_key = '_gsm_vtx_chat' AND m.meta_value IN ('yes', 'shown', 'mentioned', 'similar')
		JOIN %i q ON q.order_item_id = i.order_item_id AND q.meta_key = '_qty'
		JOIN ($orders) o ON o.id = i.order_id
		WHERE o.type = 'shop_order' AND o.status IN ('wc-processing', 'wc-completed', 'wc-on-hold') AND o.created BETWEEN %s AND %s
		GROUP BY o.id, o.created",
		$wpdb->prefix . 'woocommerce_order_items', $meta, $meta, $hpos ? $wpdb->prefix . 'wc_orders' : $wpdb->posts,
		get_gmt_from_date($f['start'] . ' 00:00:00'), get_gmt_from_date($f['end'] . ' 23:59:59')
	));
	// phpcs:enable
	foreach ((array)$rows as $row) {
		$local = get_date_from_gmt($row->created);
		$day = substr($local, 0, 10);
		$qty = (int)round((float)$row->qty);
		$result['daily'][$day] = ($result['daily'][$day] ?? 0) + $qty;
		$result['hourly'][substr($local, 0, 13)] = ($result['hourly'][substr($local, 0, 13)] ?? 0) + $qty; // 3.1.16 zoom to hours
		$result['total'] += $qty;
		$result['orders']++;
		foreach (gsmVtxChatCreditKinds() as $kind) $result['kinds'][$kind] += (int)round((float)$row->{'k_' . $kind});
	}
	return $result;
}

/**
 * 3.1.9 (author: "the chart is a downer when it is always zero - the plugin's work must show, without lying"): products
 * the AI recommended per local day = product cards (PRODUCT_IMAGE with an id) in its answers, stopped answers excluded.
 * Returns [Y-m-d => count] and the period total under 'total'.
 */
function gsmVtxStatsShownDaily($f) {
	global $wpdb;
	if (!gsmVtxWooHasData()) return ['total' => 0];
	[$where, $args] = gsmVtxStatsWhere(array_merge($f, ['s' => '', 'result' => 'all']));
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, live numbers; $where holds only placeholders (gsmVtxStatsWhere), every value goes through prepare()
	$logs = $wpdb->get_col($wpdb->prepare("SELECT chat_log FROM %i$where", array_merge([$wpdb->prefix . 'gsm_vtx_sessions'], $args)));
	$out = ['total' => 0];
	foreach ((array)$logs as $log) {
		foreach ((array)json_decode((string)$log, true) as $e) {
			if (!is_array($e) || empty($e['r']) || !empty($e['sb'])) continue;
			$day = substr((string)($e['t'] ?? ''), 0, 10);
			if ($day < $f['start'] || $day > $f['end']) continue;
			$n = preg_match_all('/\[PRODUCT_IMAGE\b[^\]]*\bid="\d+"/', (string)$e['r']);
			if (!$n) continue;
			$out[$day] = ($out[$day] ?? 0) + $n;
			$out['total'] += $n;
		}
	}
	return $out;
}

function gsmVtxStatsChartData($f) {
	global $wpdb;
	$table = $wpdb->prefix . 'gsm_vtx_sessions';
	[$where, $args] = gsmVtxStatsWhere($f);
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, live numbers; $where holds only placeholders (gsmVtxStatsWhere), every value goes through prepare()
	$daily = $wpdb->get_results($wpdb->prepare("SELECT DATE(last_updated) as day, COUNT(*) as sessions, SUM(msg_count) as msgs, SUM(atc_hits) as atc FROM %i$where GROUP BY DATE(last_updated)", array_merge([$table], $args)), OBJECT_K);
	$chart = ['labels' => [], 'sessions' => [], 'messages' => [], 'atc' => [], 'sold' => [], 'inquiries' => [], 'revenue' => [], 'shown' => [], 'orders' => []];
	$shown = gsmVtxStatsShownDaily($f); // 3.1.9: products the AI recommended (cards in its answers) per day
	$orders = [];
	$sold = gsmVtxStatsChatItemsSold($f)['daily'];
	$revenue = []; // 3.1.7: AI revenue per day (sparkline of the revenue tile)
	if (function_exists('wc_get_orders') && gsmVtxStatsShowSales()) foreach (gsmVtxAssistedOrders($f['start'], $f['end'], true, null, true) as $o) { $revenue[$o[1]] = ($revenue[$o[1]] ?? 0) + $o[0]; $orders[$o[1]] = ($orders[$o[1]] ?? 0) + 1; }
	$inquiries = gsmVtxInquiryCounts($f['start'], $f['end'])['daily']; // "Inquiry to the seller" (2.77) - an interaction on the chart
	$day = strtotime($f['start']);
	for ($i = 0; $day <= strtotime($f['end']) && $i < 366; $i++, $day = strtotime('+1 day', $day)) {
		$key = gmdate('Y-m-d', $day); // $day is midnight of a Y-m-d string parsed in UTC (WordPress default)
		$chart['labels'][] = gsmVtxStatsDate($day, 'short');
		$chart['days'][] = $key; // 3.1.16 zoom: which days to load hours for
		$chart['sessions'][] = isset($daily[$key]) ? (int)$daily[$key]->sessions : 0;
		$chart['messages'][] = isset($daily[$key]) ? (int)$daily[$key]->msgs : 0;
		$chart['atc'][] = isset($daily[$key]) ? (int)$daily[$key]->atc : 0;
		$chart['sold'][] = $sold[$key] ?? 0;
		$chart['inquiries'][] = $inquiries[$key] ?? 0;
		$chart['revenue'][] = round($revenue[$key] ?? 0, 2);
		$chart['shown'][] = $shown[$key] ?? 0;
		$chart['orders'][] = $orders[$key] ?? 0;
	}
	return $chart;
}

/**
 * 3.1.7: the same numbers for the period just before (same length) - every tile shows how it changed ("+25% vs previous
 * 7 days"), so the owner sees at once whether the chat sells more or less.
 */
function gsmVtxStatsPrevious($f) {
	$days = (int)round((strtotime($f['end']) - strtotime($f['start'])) / DAY_IN_SECONDS) + 1;
	return array_merge($f, ['start' => gmdate('Y-m-d', strtotime($f['start'] . ' -' . $days . ' days')), 'end' => gmdate('Y-m-d', strtotime($f['start'] . ' -1 day')), 'days' => $days]);
}

/** Raw numbers of a period for the tiles (sessions, messages, add to cart, sales, AI orders / revenue, pieces sold). */
function gsmVtxStatsNumbers($f) {
	global $wpdb;
	$table = $wpdb->prefix . 'gsm_vtx_sessions';
	[$where, $args] = gsmVtxStatsWhere($f);
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, live numbers; $where holds only placeholders (gsmVtxStatsWhere), every value goes through prepare()
	$t = $wpdb->get_row($wpdb->prepare("SELECT SUM(msg_count) as msgs, SUM(atc_hits) as atc, COUNT(*) as sessions, SUM(atc_hits > 0) as atc_sessions, SUM(order_ids <> '') as sale_sessions FROM %i$where", array_merge([$table], $args)));
	$n = ['sessions' => (int)($t->sessions ?? 0), 'msgs' => (int)($t->msgs ?? 0), 'atc' => (int)($t->atc ?? 0), 'atc_sessions' => (int)($t->atc_sessions ?? 0), 'sale_sessions' => (int)($t->sale_sessions ?? 0), 'orders' => 0, 'revenue' => 0.0, 'sold' => 0];
	if (function_exists('wc_get_orders') && gsmVtxStatsShowSales()) {
		$assisted = gsmVtxAssistedOrders($f['start'], $f['end'], true);
		$n['orders'] = count($assisted);
		$n['revenue'] = (float)array_sum($assisted);
		$n['sold'] = (int)gsmVtxStatsChatItemsSold($f)['total'];
	}
	$n['conversion'] = $n['sessions'] ? 100 * $n['sale_sessions'] / $n['sessions'] : 0;
	return $n;
}

/** "▲ 25% vs previous 7 days" for a tile; null when both periods are 0 (nothing to compare). $points: percentage points. */
function gsmVtxStatsTrend($now, $before, $days, $points = false) {
	if (!$now && !$before) return null;
	/* translators: %d: number of days */
	$vs = sprintf(_n('vs previous %d day', 'vs previous %d days', $days, 'gsm-ai-vortex-chatbox'), $days);
	if (!$before) return ['dir' => 'up', 'text' => _x('new', 'trend', 'gsm-ai-vortex-chatbox') . ' · ' . $vs];
	$change = $points ? $now - $before : 100 * ($now - $before) / $before;
	if (abs($change) < 0.5) return ['dir' => 'same', 'text' => _x('same', 'trend', 'gsm-ai-vortex-chatbox') . ' · ' . $vs];
	$num = number_format_i18n(abs($change), abs($change) < 10 ? 1 : 0) . ($points ? ' ' . _x('pts', 'percentage points', 'gsm-ai-vortex-chatbox') : '%');
	return ['dir' => $change > 0 ? 'up' : 'down', 'text' => ($change > 0 ? '+' : '−') . $num . ' ' . $vs];
}

function gsmVtxStatsKpis($f) {
	global $wpdb;
	$table = $wpdb->prefix . 'gsm_vtx_sessions';
	[$where, $args] = gsmVtxStatsWhere($f);
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, live numbers; $where holds only placeholders (gsmVtxStatsWhere), every value goes through prepare()
	$t = $wpdb->get_row($wpdb->prepare("SELECT SUM(msg_count) as msgs, SUM(atc_hits) as atc, COUNT(*) as sessions, SUM(atc_hits > 0) as atc_sessions, SUM(order_ids <> '') as sale_sessions FROM %i$where", array_merge([$table], $args)));
	$sessions = (int)($t->sessions ?? 0);
	$msgs = (int)($t->msgs ?? 0);

	# orders marked as AI-assisted (gsmVtxMarkAiOrder) in the period
	$aiOrders = 0;
	$aiRevenue = 0.0;
	# direct query (2.73) - wc_get_orders + meta_query counted ALL orders on shops without HPOS
	if (function_exists('wc_get_orders')) {
		$assisted = gsmVtxAssistedOrders($f['start'], $f['end'], true);
		$aiOrders = count($assisted);
		$aiRevenue = array_sum($assisted);
	}
	$chatSold = gsmVtxStatsChatItemsSold($f);
	# every tile opens the conversations behind its number (2.80, author: "da može da se vidi")
	$list = function ($result) use ($f) {
		return add_query_arg(gsmVtxStatsArgs(array_merge($f, ['view' => 'chat', 'result' => $result])), admin_url('admin.php?page=gsm-vtx-statistics')) . '#gsm-vtx-bulk-form';
	};
	# 3.1.7 change against the period before (same length) - shown under the value of each tile
	$prevF = gsmVtxStatsPrevious($f);
	$prev = gsmVtxStatsNumbers($prevF);
	$conversionNow = $sessions ? 100 * (int)$t->sale_sessions / $sessions : 0;
	$trends = [
		'money-alt' => gsmVtxStatsTrend($aiRevenue, $prev['revenue'], $prevF['days']),
		'tag' => gsmVtxStatsTrend((int)$chatSold['total'], $prev['sold'], $prevF['days']),
		'chart-line' => ($sessions && $prev['sessions']) ? gsmVtxStatsTrend($conversionNow, $prev['conversion'], $prevF['days'], true) : null,
		'cart' => gsmVtxStatsTrend((int)($t->atc ?? 0), $prev['atc'], $prevF['days']),
		'format-chat' => gsmVtxStatsTrend($sessions, $prev['sessions'], $prevF['days']),
		'admin-comments' => gsmVtxStatsTrend($msgs, $prev['msgs'], $prevF['days']),
	];
	$shownTotal = (int)gsmVtxStatsShownDaily($f)['total'];
	# 3.1.42 WhatsApp / Viber clicks, each its own tile
	$talk = gsmVtxTalkCounts($f['start'], $f['end']);
	$talkPrev = gsmVtxTalkCounts($prevF['start'], $prevF['end']);
	$trends['whatsapp'] = gsmVtxStatsTrend($talk['whatsapp'], $talkPrev['whatsapp'], $prevF['days']);
	$trends['smartphone'] = gsmVtxStatsTrend($talk['viber'], $talkPrev['viber'], $prevF['days']);
	$talkOn = gsmVtxTalkEnabled() ? gsmVtxTalkChannels() : [];
	$trends['products'] = gsmVtxStatsTrend($shownTotal, (int)gsmVtxStatsShownDaily($prevF)['total'], $prevF['days']);
	# 3.1.7 raw numbers for the count-up animation of each tile (icon = tile id)
	$nums = ['products' => [$shownTotal, 0], 'money-alt' => [(float)$aiRevenue, gsmVtxPriceDecimals($aiRevenue), true], 'tag' => [(int)$chatSold['total'], 0], 'chart-line' => [round($conversionNow, 1), 1], 'cart' => [(int)($t->atc ?? 0), 0], 'format-chat' => [$sessions, 0], 'admin-comments' => [$msgs, 0], 'whatsapp' => [$talk['whatsapp'], 0], 'smartphone' => [$talk['viber'], 0]];
	return [
		'sessions' => $sessions,
		'trends' => $trends,
		'nums' => $nums,
		'items' => array_values(array_filter([
			['group' => 'chat', 'icon' => 'format-chat', 'label' => __('Conversations', 'gsm-ai-vortex-chatbox'), 'value' => number_format_i18n($sessions), 'sub' => __('chat sessions in the period', 'gsm-ai-vortex-chatbox'), 'href' => $list('all')],
			['group' => 'chat', 'icon' => 'products', 'label' => __('Products recommended', 'gsm-ai-vortex-chatbox'), 'value' => number_format_i18n($shownTotal), 'sub' => __('product cards the assistant showed in its answers', 'gsm-ai-vortex-chatbox'), 'hide' => !gsmVtxStatsShowSales(), 'href' => $list('all')],
			['group' => 'chat', 'icon' => 'admin-comments', 'label' => __('Messages', 'gsm-ai-vortex-chatbox'), 'value' => number_format_i18n($msgs), 'sub' => sprintf(/* translators: %s: average number of messages */ __('%s per conversation', 'gsm-ai-vortex-chatbox'), number_format_i18n($sessions ? $msgs / $sessions : 0, 1)), 'href' => $list('all')],
			['group' => 'chat', 'icon' => 'external', 'label' => __('From site search', 'gsm-ai-vortex-chatbox'), 'value' => number_format_i18n(gsmVtxSearchStartedCount($f['start'], $f['end'])), 'sub' => __('conversations started in the search field', 'gsm-ai-vortex-chatbox'), 'hide' => gsmVtxSearchMode() === 'off' && !gsmVtxSearchStartedCount($f['start'], $f['end']), 'href' => $list('search')],
			['group' => 'chat', 'icon' => 'email-alt', 'label' => __('Inquiries', 'gsm-ai-vortex-chatbox'), 'value' => number_format_i18n(($gsmInq = gsmVtxInquiryCounts($f['start'], $f['end'])['total'])), 'sub' => __('sent to the seller from the chat', 'gsm-ai-vortex-chatbox'), 'hide' => !gsmVtxInquiryEnabled() && !$gsmInq, 'href' => $list('inquiry')],
			['group' => 'chat', 'icon' => 'whatsapp', 'label' => 'WhatsApp', 'value' => number_format_i18n($talk['whatsapp']), 'sub' => __('times a customer opened WhatsApp from the chat', 'gsm-ai-vortex-chatbox'), 'hide' => empty($talkOn['whatsapp']) && !$talk['whatsapp'], 'href' => $list('whatsapp')],
			['group' => 'chat', 'icon' => 'smartphone', 'label' => 'Viber', 'value' => number_format_i18n($talk['viber']), 'sub' => __('times a customer opened Viber from the chat', 'gsm-ai-vortex-chatbox'), 'hide' => empty($talkOn['viber']) && !$talk['viber'], 'href' => $list('viber')],
			['group' => 'chat', 'icon' => 'search', 'label' => __('Not available', 'gsm-ai-vortex-chatbox'), 'value' => number_format_i18n(gsmVtxRequestCount($f['start'], $f['end'])), 'sub' => __('times visitors asked for something missing', 'gsm-ai-vortex-chatbox'), 'href' => '#gsm-vtx-requests'],
			# 3.1.6 sales (author: "a sales point"): the money first and big, then what the chat sold, how many chats end in an order
			['group' => 'sales', 'hero' => true, 'icon' => 'money-alt', 'label' => __('AI revenue', 'gsm-ai-vortex-chatbox'), 'value' => function_exists('wc_price') ? wp_strip_all_tags(wc_price($aiRevenue, ['decimals' => gsmVtxPriceDecimals($aiRevenue)])) : number_format_i18n($aiRevenue), 'sub' => sprintf(/* translators: %s: number of orders */ _n('%s paid order after a chat with the assistant', '%s paid orders after a chat with the assistant', $aiOrders, 'gsm-ai-vortex-chatbox'), number_format_i18n($aiOrders)), 'href' => $list('sale')],
			['group' => 'sales', 'icon' => 'tag', 'label' => __('Sold via chat', 'gsm-ai-vortex-chatbox'), 'value' => number_format_i18n($chatSold['total']), 'sub' => sprintf(/* translators: 1: pieces added from the chat, 2: pieces shown, 3: pieces talked about, 4: similar pieces, 5: number of orders */ _n('%1$s added, %2$s shown, %3$s talked about, %4$s similar - %5$s order', '%1$s added, %2$s shown, %3$s talked about, %4$s similar - %5$s orders', $chatSold['orders'], 'gsm-ai-vortex-chatbox'), number_format_i18n($chatSold['kinds']['yes']), number_format_i18n($chatSold['kinds']['shown']), number_format_i18n($chatSold['kinds']['mentioned']), number_format_i18n($chatSold['kinds']['similar']), number_format_i18n($chatSold['orders'])), 'href' => $list('sale')],
			['group' => 'sales', 'icon' => 'chart-line', 'label' => __('Conversion', 'gsm-ai-vortex-chatbox'), 'value' => number_format_i18n($sessions ? 100 * (int)$t->sale_sessions / $sessions : 0, 1) . '%', 'sub' => sprintf(/* translators: 1: conversations with an order, 2: all conversations */ __('%1$s of %2$s conversations ended in an order', 'gsm-ai-vortex-chatbox'), number_format_i18n((int)($t->sale_sessions ?? 0)), number_format_i18n($sessions)), 'href' => $list('sale')],
			['group' => 'sales', 'icon' => 'cart', 'label' => __('Add to cart', 'gsm-ai-vortex-chatbox'), 'value' => number_format_i18n((int)($t->atc ?? 0)), 'sub' => sprintf(/* translators: %s: percentage */ __('in %s%% of conversations', 'gsm-ai-vortex-chatbox'), number_format_i18n($sessions ? 100 * (int)$t->atc_sessions / $sessions : 0, 1)), 'href' => $list('cart')],
		], function ($item) { return empty($item['hide']) && ($item['group'] === 'chat' || gsmVtxStatsShowSales()); })),
	];
}

/**
 * 3.1.6: dates of the Statistics page in the PLUGIN language (an English WordPress profile with a Serbian plugin showed
 * "November 10, 2026"): Serbian = numbers only (15. 11. 2026., 14:05) - no month names to translate; else the WP formats.
 */
function gsmVtxStatsDate($ts, $part = 'date') {
	// 3.1.26: date_i18n (the times in the database are already local - wp_date moved them by the time zone once more) and a
	// format of the PLUGIN language (an English plugin on a Serbian site format showed "18. August, 2026.")
	$sr = gsmVtxLangShort() === 'sr';
	$formats = $sr ? ['date' => 'j. n. Y.', 'time' => 'H:i', 'short' => 'j. n.'] : ['date' => 'F j, Y', 'time' => 'g:i a', 'short' => 'j M'];
	return date_i18n($formats[$part] ?? $formats['date'], $ts);
}

/**
 * 3.1.16 (author: "zoom in / out on the days, hours as the unit, and scroll"): the chart's numbers per HOUR for a few days
 * (max 7) - loaded when the chart is zoomed to 3 days or less. Conversations / add to cart by the hour of the conversation's
 * last message, messages and recommended products by the time of each answer, orders / revenue / sold by the order time.
 */
function gsmVtxStatsHourly($f) {
	global $wpdb;
	$hours = [];
	for ($d = strtotime($f['start']); $d <= strtotime($f['end']); $d = strtotime('+1 day', $d)) {
		for ($h = 0; $h < 24; $h++) $hours[gmdate('Y-m-d', $d) . ' ' . sprintf('%02d', $h)] = gmdate('Y-m-d', $d);
	}
	$z = array_fill_keys(array_keys($hours), 0);
	$c = ['sessions' => $z, 'messages' => $z, 'atc' => $z, 'shown' => $z, 'orders' => $z, 'revenue' => $z, 'sold' => $z, 'inquiries' => $z];
	[$where, $args] = gsmVtxStatsWhere(array_merge($f, ['s' => '', 'result' => 'all']));
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, live numbers; $where holds only placeholders (gsmVtxStatsWhere), every value goes through prepare()
	$rows = $wpdb->get_results($wpdb->prepare("SELECT last_updated, atc_hits, chat_log FROM %i$where", array_merge([$wpdb->prefix . 'gsm_vtx_sessions'], $args)));
	foreach ((array)$rows as $r) {
		$k = substr($r->last_updated, 0, 13);
		if (isset($c['sessions'][$k])) { $c['sessions'][$k]++; $c['atc'][$k] += (int)$r->atc_hits; }
		foreach ((array)json_decode((string)$r->chat_log, true) as $e) {
			if (!is_array($e)) continue;
			$ek = substr((string)($e['t'] ?? ''), 0, 13);
			if (!isset($c['messages'][$ek])) continue;
			$c['messages'][$ek]++;
			if (!empty($e['r']) && empty($e['sb'])) $c['shown'][$ek] += preg_match_all('/\[PRODUCT_IMAGE\b[^\]]*\bid="\d+"/', (string)$e['r']);
		}
	}
	if (function_exists('wc_get_orders') && gsmVtxStatsShowSales()) {
		foreach (gsmVtxAssistedOrders($f['start'], $f['end'], true, null, true) as $o) if (isset($c['orders'][$o[2]])) { $c['orders'][$o[2]]++; $c['revenue'][$o[2]] = round($c['revenue'][$o[2]] + $o[0], 2); }
		foreach (gsmVtxStatsChatItemsSold($f)['hourly'] as $k => $n) if (isset($c['sold'][$k])) $c['sold'][$k] += $n;
	}
	$inq = $wpdb->prefix . 'gsm_vtx_inquiries';
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table, live data; values through prepare()
	if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $inq)) === $inq) {
		foreach ((array)$wpdb->get_col($wpdb->prepare('SELECT created FROM %i WHERE created >= %s AND created <= %s', $inq, $f['start'] . ' 00:00:00', $f['end'] . ' 23:59:59')) as $t) { $k = substr($t, 0, 13); if (isset($c['inquiries'][$k])) $c['inquiries'][$k]++; }
	}
	// phpcs:enable
	$out = ['labels' => []];
	foreach ($hours as $k => $day) $out['labels'][] = gsmVtxStatsDate(strtotime($day), 'short') . ' ' . substr($k, 11, 2) . 'h';
	foreach ($c as $key => $vals) $out[$key] = array_values($vals);
	return $out;
}

add_action('wp_ajax_gsm_vtx_stats_hours', function () {
	check_ajax_referer('gsm_vtx_admin', 'nonce');
	if (!gsmVtxCan('statistics')) wp_send_json_error();
	$f = gsmVtxStatsFilters(['start_date' => sanitize_text_field(wp_unslash($_POST['start'] ?? '')), 'end_date' => sanitize_text_field(wp_unslash($_POST['end'] ?? '')), 'test' => sanitize_key(wp_unslash($_POST['test'] ?? ''))]);
	if ((strtotime($f['end']) - strtotime($f['start'])) / DAY_IN_SECONDS > 92) wp_send_json_error(['code' => 'range']); // 3.1.17: the whole period (up to 90 days), so hours scroll through every day
	wp_send_json_success(gsmVtxStatsHourly($f));
});

/** Delete conversations / clear lists: administrators only. Others with Statistics access view and export (author 2026-11-11). */
function gsmVtxStatsCanDelete() {
	return current_user_can('manage_options');
}

function gsmVtxStatsPageHtml() {
	global $wpdb;
	$gsmTableName = $wpdb->prefix . 'gsm_vtx_sessions';
	$gsmIsTracking = get_option('gsmVtxStatsEnabled') === '1';
	$gsmWpDateFormat = get_option('date_format');
	$gsmWpTimeFormat = get_option('time_format');

	# 1. DATA PURGE LOGIC
	$gsmPurged = false;
	if (isset($_GET['action']) && $_GET['action'] === 'gsm_vtx_purge_sql') {
		check_admin_referer('gsm_vtx_purge_nonce');
		# 3.1.37 (wp.org review): deleting is for administrators only - Statistics viewers never purge
		if (!gsmVtxStatsCanDelete()) wp_die(esc_html__('Sorry, you are not allowed to delete conversations.', 'gsm-ai-vortex-chatbox'), 403);
		$wpdb->query($wpdb->prepare('TRUNCATE TABLE %i', $gsmTableName)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- own plugin table, admin purge
		$gsmPurged = true;
	}

	# delete one conversation - link on the single view (works without JavaScript); the list deletes with AJAX
	$gsmDeleted = false;
	if (isset($_GET['action'], $_GET['delete_id']) && $_GET['action'] === 'gsm_vtx_delete_chat' && gsmVtxStatsCanDelete()) {
		check_admin_referer('gsm_vtx_delete_chat_' . (int)$_GET['delete_id']);
		$gsmDeleted = gsmVtxDeleteConversation((int)$_GET['delete_id']);
		unset($_GET['view_id']);
	}
	# bulk delete (author 2026-10-26): checked rows + "Bulk actions > Delete" + Apply, like posts - no other actions
	$gsmBulkDeleted = null;
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is checked right below, before anything is deleted
	if (gsmVtxStatsCanDelete() && sanitize_key(wp_unslash($_POST['gsm_vtx_bulk_action'] ?? '')) === 'delete' && !empty($_POST['gsm_vtx_ids']) && is_array($_POST['gsm_vtx_ids'])) {
		check_admin_referer('gsm_vtx_bulk_chats');
		$gsmBulkDeleted = 0;
		foreach (array_unique(array_filter(array_map('intval', wp_unslash($_POST['gsm_vtx_ids'])))) as $gsmDeleteId) $gsmBulkDeleted += gsmVtxDeleteConversation($gsmDeleteId) ? 1 : 0;
	}

	# VIEW SINGLE CHAT LOG - direct link (or no JS); the list opens conversations in a modal
	if (isset($_GET['view_id'])) {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); WHERE / ORDER BY from gsmVtxStatsWhere() (prepare) / gsmVtxStatsOrderBy() (whitelist), orders source is fixed SQL
		$gsmRow = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', $gsmTableName, intval($_GET['view_id'])));
		// phpcs:enable
		if ($gsmRow) {
			?>
			<div class="wrap gsm-vtx-space gsm-vtx-stats"<?php gsmVtxThemeAttrs(); ?>>
				<div class="gsm-vtx-hero">
					<div class="gsm-vtx-hero-text">
						<p class="gsm-vtx-kicker"><?php esc_html_e('Flight log · Conversation', 'gsm-ai-vortex-chatbox'); ?></p>
						<h1><?php esc_html_e('Conversation details', 'gsm-ai-vortex-chatbox'); ?></h1>
					</div>
					<div class="gsm-vtx-hero-actions">
						<?php if (gsmVtxStatsCanDelete()): ?>
						<a href="<?php echo esc_url(wp_nonce_url(add_query_arg(['action' => 'gsm_vtx_delete_chat', 'delete_id' => (int)$gsmRow->id], remove_query_arg('view_id')), 'gsm_vtx_delete_chat_' . (int)$gsmRow->id)); ?>" class="gsm-vtx-danger"
							data-vtx-confirm="<?php echo esc_attr(__('Delete this conversation permanently? This cannot be undone.', 'gsm-ai-vortex-chatbox')); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span> <?php esc_html_e('Delete conversation', 'gsm-ai-vortex-chatbox'); ?></a>
						<?php endif; ?>
						<a href="<?php echo esc_url(remove_query_arg('view_id')); ?>" class="button">&larr; <?php esc_html_e('Back to list', 'gsm-ai-vortex-chatbox'); ?></a>
					</div>
				</div>
				<hr class="wp-header-end">
				<div class="gsm-vtx-card gsm-vtx-convo-page">
					<p class="gsm-vtx-convo-meta"><?php echo wp_kses_post(gsmVtxChatMetaLine($gsmRow)); ?></p>
					<?php echo wp_kses(gsmVtxRenderChatLog($gsmRow), gsmVtxAllowedHtml()); ?>
				</div>
				<?php gsmVtxRenderBrandBar(); ?>
			</div>
			<?php
			gsmVtxRenderThemeScript();
			gsmVtxConvoJs(); // 3.1.36: translation into the plugin language
			return;
		}
	}

	# 2. FILTERS, KPIs, PAGE OF ROWS
	$f = gsmVtxStatsFilters($_GET);
	[$gsmWhere, $gsmWhereArgs] = gsmVtxStatsWhere($f);
	# 3.1.6: tiles, chart and lists follow only the period (+ test visitors switch); the search and All / Add to cart /
	# Sale filter belong to the conversation list - typing an IP no longer changes the shop's revenue
	$fPeriod = array_merge($f, ['s' => '', 'result' => 'all']);
	$gsmKpis = gsmVtxStatsKpis($fPeriod);
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, live numbers; $gsmWhere holds only placeholders (gsmVtxStatsWhere), every value goes through prepare()
	$gsmDisplaySessions = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i$gsmWhere", array_merge([$gsmTableName], $gsmWhereArgs)));

	$gsmPerPage = 20;
	$gsmCurrentPage = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
	$gsmOffset = ($gsmCurrentPage - 1) * $gsmPerPage;
	$gsmTotalPages = (int)ceil($gsmDisplaySessions / $gsmPerPage);
	$gsmOrderBy = gsmVtxStatsOrderBy($f); // fixed SQL from a whitelist of columns and directions
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, live numbers; $gsmWhere / $gsmOrderBy hold only placeholders (gsmVtxStatsWhere), every value goes through prepare()
	$gsmRows = $wpdb->get_results($wpdb->prepare("SELECT id, session_id, ip_address, user_agent, chat_log, msg_count, atc_hits, order_ids, last_updated FROM %i$gsmWhere$gsmOrderBy LIMIT %d, %d", array_merge([$gsmTableName], $gsmWhereArgs, [$gsmOffset, $gsmPerPage])));

	# 3. CHART
	$gsmChart = gsmVtxStatsChartData($fPeriod);
	$gsmIsWoo = gsmVtxStatsShowSales();
	$gsmView = $gsmIsWoo ? 'all' : 'chat'; // 3.1.4 (author 2026-11-14: "it is a sales point"): one page - sales first, then the conversations

	$gsmBaseUrl = admin_url('admin.php?page=gsm-vtx-statistics');
	$gsmRangeLinks = [
		__('Today', 'gsm-ai-vortex-chatbox')		=> [$f['today'], $f['today']],
		__('7 days', 'gsm-ai-vortex-chatbox')		=> [gmdate('Y-m-d', strtotime($f['today'] . ' -6 days')), $f['today']], // UTC date math on a local Y-m-d, as before
		__('30 days', 'gsm-ai-vortex-chatbox')	=> [gmdate('Y-m-d', strtotime($f['today'] . ' -29 days')), $f['today']],
		__('90 days', 'gsm-ai-vortex-chatbox')	=> [gmdate('Y-m-d', strtotime($f['today'] . ' -89 days')), $f['today']],
	];
	$gsmExportArgs = gsmVtxStatsArgs($f);
	$gsmCsvUrl = wp_nonce_url(add_query_arg(array_merge(['action' => 'gsm_vtx_export_csv'], $gsmExportArgs), admin_url('admin-post.php')), 'gsm_vtx_export_nonce');
	$gsmPdfUrl = wp_nonce_url(add_query_arg(array_merge(['action' => 'gsm_vtx_export_pdf'], $gsmExportArgs), admin_url('admin-post.php')), 'gsm_vtx_export_nonce');

	# sortable header: first click = descending (most messages first), second click = ascending
	# 3.1.44 (wp.org review): prints the <th>, every value escaped where it is echoed
	$gsmSortLink = function($column, $label, $class = '') use ($f, $gsmBaseUrl) {
		$isCurrent = ($f['orderby'] === $column);
		$next = ($isCurrent && $f['order'] === 'desc') ? 'asc' : 'desc';
		$url = add_query_arg(gsmVtxStatsArgs(array_merge($f, ['orderby' => $column, 'order' => $next])), $gsmBaseUrl);
		$arrow = $isCurrent ? ($f['order'] === 'desc' ? "\u{2193}" : "\u{2191}") : "\u{2195}";
		$aria = $isCurrent ? ($f['order'] === 'desc' ? 'descending' : 'ascending') : 'none';
		echo '<th class="' . esc_attr($class) . '" aria-sort="' . esc_attr($aria) . '"><a href="' . esc_url($url) . '" class="' . esc_attr('gsm-vtx-sort' . ($isCurrent ? ' is-current' : '')) . '">'
			. esc_html($label) . ' <span aria-hidden="true">' . esc_html($arrow) . '</span></a></th>';
	};
	?>
	<div class="wrap gsm-vtx-space gsm-vtx-stats"<?php gsmVtxThemeAttrs(); ?>>
		<div class="gsm-vtx-hero">
			<div class="gsm-vtx-hero-logo" aria-hidden="true"><span class="gsm-vtx-orbit"></span><img src="<?php echo esc_url(plugins_url('assets/images/gsm-vortex-icon-spin.svg', GSM_VTX_FILE)); ?>" alt=""></div>
			<div class="gsm-vtx-hero-text">
				<p class="gsm-vtx-kicker"><?php esc_html_e('Flight log · Conversation analytics', 'gsm-ai-vortex-chatbox'); ?></p>
				<h1><?php esc_html_e('Statistics', 'gsm-ai-vortex-chatbox'); ?></h1>
				<p class="gsm-vtx-hero-desc"><?php esc_html_e('What visitors ask, how the chat answers and what it brings to the store.', 'gsm-ai-vortex-chatbox'); ?></p>
				<?php echo wp_kses(gsmVtxBrandSignature('stats-header'), gsmVtxBrandAllowedHtml()); ?>
			</div>
			<div class="gsm-vtx-hero-actions">
				<a href="<?php echo esc_url(admin_url('admin.php?page=gsm-vertex-ai-settings#gsm-vtx-card-tracking')); ?>" class="gsm-vtx-pill <?php echo $gsmIsTracking ? 'is-ok' : 'is-off'; ?>">
					<span class="gsm-vtx-dot"></span><?php echo $gsmIsTracking ? esc_html__('Logging active', 'gsm-ai-vortex-chatbox') : esc_html__('Logging off', 'gsm-ai-vortex-chatbox'); ?>
				</a>
				<?php gsmVtxRenderThemePicker(); ?>
			</div>
		</div>
		<hr class="wp-header-end">

		<?php if ($gsmBulkDeleted !== null): ?>
			<div class="notice notice-success gsm-vtx-notice gsm-vtx-notice-tx inline is-dismissible"><p><?php /* translators: %s: number of conversations */ echo esc_html(sprintf(_n('%s conversation deleted.', '%s conversations deleted.', $gsmBulkDeleted, 'gsm-ai-vortex-chatbox'), number_format_i18n($gsmBulkDeleted))); ?></p></div>
		<?php endif; ?>
		<?php if ($gsmDeleted): ?>
			<div class="notice notice-success gsm-vtx-notice gsm-vtx-notice-tx inline is-dismissible"><p><?php esc_html_e('The conversation has been deleted.', 'gsm-ai-vortex-chatbox'); ?></p></div>
		<?php endif; ?>
		<?php if ($gsmPurged): ?>
			<div class="notice notice-success gsm-vtx-notice gsm-vtx-notice-tx inline"><p><?php esc_html_e('All statistics have been cleared.', 'gsm-ai-vortex-chatbox'); ?></p></div>
		<?php endif; ?>
		<?php if (!$gsmIsTracking): ?>
			<div class="notice notice-warning gsm-vtx-notice"><p><?php esc_html_e('Logging is off - new conversations are not recorded. Turn it on in Settings > Statistics.', 'gsm-ai-vortex-chatbox'); ?></p></div>
		<?php endif; ?>

		<form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" class="gsm-vtx-filter">
			<input type="hidden" name="page" value="gsm-vtx-statistics">
			<?php foreach (array_diff_key(gsmVtxStatsArgs($f), ['start_date' => 1, 'end_date' => 1]) as $gsmKey => $gsmVal): # the list's search / filter / sort stay ?>
				<input type="hidden" name="<?php echo esc_attr($gsmKey); ?>" value="<?php echo esc_attr($gsmVal); ?>">
			<?php endforeach; ?>
			<span class="gsm-vtx-filter-label"><?php esc_html_e('Period', 'gsm-ai-vortex-chatbox'); ?></span>
			<div class="gsm-vtx-ranges" role="group" aria-label="<?php esc_attr_e('Quick period', 'gsm-ai-vortex-chatbox'); ?>">
				<?php foreach ($gsmRangeLinks as $gsmLabel => $gsmRange):
					$gsmIsCurrent = ($gsmRange[0] === $f['start'] && $gsmRange[1] === $f['end']); ?>
					<a href="<?php echo esc_url(add_query_arg(gsmVtxStatsArgs(array_merge($f, ['start' => $gsmRange[0], 'end' => $gsmRange[1]])), $gsmBaseUrl)); ?>"
						class="gsm-vtx-range<?php echo $gsmIsCurrent ? ' is-current' : ''; ?>" <?php echo $gsmIsCurrent ? 'aria-current="true"' : ''; ?>><?php echo esc_html($gsmLabel); ?></a>
				<?php endforeach; ?>
			</div>
			<label class="gsm-vtx-date"><span><?php esc_html_e('From', 'gsm-ai-vortex-chatbox'); ?></span><input type="date" name="start_date" value="<?php echo esc_attr($f['start']); ?>" max="<?php echo esc_attr($f['today']); ?>"></label>
			<label class="gsm-vtx-date"><span><?php esc_html_e('To', 'gsm-ai-vortex-chatbox'); ?></span><input type="date" name="end_date" value="<?php echo esc_attr($f['end']); ?>" max="<?php echo esc_attr($f['today']); ?>"></label>
			<button type="submit" class="button button-primary"><?php esc_html_e('Apply', 'gsm-ai-vortex-chatbox'); ?></button>
			<?php if ($f['start'] !== $f['default_start'] || $f['end'] !== $f['today']): ?>
				<a href="<?php echo esc_url(add_query_arg(gsmVtxStatsArgs(array_merge($f, ['start' => $f['default_start'], 'end' => $f['today']])), $gsmBaseUrl)); ?>" class="gsm-vtx-reset"><?php esc_html_e('Reset', 'gsm-ai-vortex-chatbox'); ?></a>
			<?php endif; ?>
		</form>

		<?php foreach (['sales', 'chat'] as $gsmGroup): # sales tiles first (the shop's money), then the conversation tiles
			if (!array_filter($gsmKpis['items'], function ($k) use ($gsmGroup) { return $k['group'] === $gsmGroup; })) continue; ?>
		<h2 class="gsm-vtx-kpis-title"><span class="dashicons dashicons-<?php echo $gsmGroup === 'sales' ? 'cart' : 'format-chat'; ?>" aria-hidden="true"></span><?php echo esc_html($gsmGroup === 'sales' ? __('Sales', 'gsm-ai-vortex-chatbox') : __('Conversations', 'gsm-ai-vortex-chatbox')); ?></h2>
		<div class="gsm-vtx-kpis gsm-vtx-kpis-<?php echo esc_attr($gsmGroup); ?>">
			<?php foreach ($gsmKpis['items'] as $gsmKpi): if ($gsmKpi['group'] !== $gsmGroup) continue; ?>
				<?php
				# 3.1.7: mini chart of the period in the tile + the value counts up to its number
				$gsmSpark = ['products' => 'shown', 'money-alt' => 'revenue', 'tag' => 'sold', 'cart' => 'atc', 'format-chat' => 'sessions', 'admin-comments' => 'messages', 'email-alt' => 'inquiries'][$gsmKpi['icon']] ?? '';
				$gsmSparkData = ($gsmSpark && !empty($gsmChart[$gsmSpark]) && array_filter($gsmChart[$gsmSpark])) ? $gsmChart[$gsmSpark] : [];
				$gsmCount = [];
				if (isset($gsmKpis['nums'][$gsmKpi['icon']])) {
					$gsmN = $gsmKpis['nums'][$gsmKpi['icon']];
					$gsmSep = !empty($gsmN[2]) && function_exists('wc_get_price_thousand_separator') ? [wc_get_price_thousand_separator(), wc_get_price_decimal_separator()] : [$GLOBALS['wp_locale']->number_format['thousands_sep'] ?? ',', $GLOBALS['wp_locale']->number_format['decimal_point'] ?? '.'];
					$gsmFormatted = number_format((float)$gsmN[0], (int)$gsmN[1], $gsmSep[1], $gsmSep[0]);
					if (strpos($gsmKpi['value'], $gsmFormatted) !== false) $gsmCount = ['data-num' => $gsmN[0], 'data-dec' => (int)$gsmN[1], 'data-th' => $gsmSep[0], 'data-dp' => $gsmSep[1], 'data-tpl' => str_replace($gsmFormatted, '{n}', $gsmKpi['value'])];
				} ?>
				<<?php echo empty($gsmKpi['href']) ? 'div' : 'a href="' . esc_url($gsmKpi['href']) . '"'; ?> class="gsm-vtx-kpi<?php echo empty($gsmKpi['hero']) ? '' : ' is-hero'; ?>"<?php echo $gsmSparkData ? ' data-spark="' . esc_attr(wp_json_encode(array_values($gsmSparkData))) . '"' : ''; ?> title="<?php echo esc_attr($gsmKpi['sub']); ?>">
					<span class="gsm-vtx-kpi-icon dashicons dashicons-<?php echo esc_attr($gsmKpi['icon']); ?>" aria-hidden="true"></span>
					<span class="gsm-vtx-kpi-label"><?php echo esc_html($gsmKpi['label']); ?></span>
					<strong class="gsm-vtx-kpi-value<?php echo mb_strlen($gsmKpi['value']) > 9 ? ' is-long' : ''; ?>"<?php gsmVtxPrintAttrs($gsmCount); ?>><?php echo esc_html($gsmKpi['value']); ?></strong>
					<?php if (!empty($gsmKpis['trends'][$gsmKpi['icon']])): $gsmTrend = $gsmKpis['trends'][$gsmKpi['icon']]; ?>
						<span class="gsm-vtx-kpi-trend is-<?php echo esc_attr($gsmTrend['dir']); ?>"><span aria-hidden="true"><?php echo $gsmTrend['dir'] === 'up' ? '&#9650;' : ($gsmTrend['dir'] === 'down' ? '&#9660;' : '&#9679;'); ?></span> <?php echo esc_html($gsmTrend['text']); ?></span>
					<?php endif; ?>
					<span class="gsm-vtx-kpi-sub"><?php echo esc_html($gsmKpi['sub']); ?></span>
				</<?php echo empty($gsmKpi['href']) ? 'div' : 'a'; ?>>
			<?php endforeach; ?>
		</div>
		<?php endforeach; ?>

		<div class="gsm-vtx-card gsm-vtx-chart-card">
			<div class="gsm-vtx-card-head">
				<h2 class="gsm-vtx-section-title"><?php esc_html_e('Activity', 'gsm-ai-vortex-chatbox'); ?></h2>
				<span class="gsm-vtx-chart-zoom" role="group" aria-label="<?php esc_attr_e('Zoom', 'gsm-ai-vortex-chatbox'); ?>">
					<button type="button" class="gsm-vtx-zoom-out" title="<?php esc_attr_e('Zoom out', 'gsm-ai-vortex-chatbox'); ?>" aria-label="<?php esc_attr_e('Zoom out', 'gsm-ai-vortex-chatbox'); ?>">&minus;</button>
					<span class="gsm-vtx-zoom-unit" aria-live="polite"><?php esc_html_e('Days', 'gsm-ai-vortex-chatbox'); ?></span>
					<button type="button" class="gsm-vtx-zoom-in" title="<?php esc_attr_e('Zoom in (Ctrl / ⌘ + wheel)', 'gsm-ai-vortex-chatbox'); ?>" aria-label="<?php esc_attr_e('Zoom in', 'gsm-ai-vortex-chatbox'); ?>">+</button>
					<button type="button" class="gsm-vtx-zoom-reset" hidden><?php esc_html_e('Reset', 'gsm-ai-vortex-chatbox'); ?></button>
					<button type="button" class="gsm-vtx-fx" role="switch" aria-checked="true" title="<?php esc_attr_e('Effects on / off (radar, glitch, animations)', 'gsm-ai-vortex-chatbox'); ?>">
						<span class="gsm-vtx-fx-label"><?php esc_html_e('Animations', 'gsm-ai-vortex-chatbox'); ?></span>
						<span class="gsm-vtx-fx-track" aria-hidden="true"><span class="gsm-vtx-fx-knob"></span></span>
						<span class="gsm-vtx-fx-state" aria-hidden="true">ON</span>
					</button>
				</span>
				<span class="gsm-vtx-card-note"><?php echo esc_html(gsmVtxStatsDate(strtotime($f['start'])) . ' – ' . gsmVtxStatsDate(strtotime($f['end']))); ?></span>
			</div>
			<div class="gsm-vtx-chart-legend" role="group" aria-label="<?php esc_attr_e('Lines on the chart', 'gsm-ai-vortex-chatbox'); ?>"></div>
			<div class="gsm-vtx-chart-box">
				<canvas id="vtxMainChart" aria-label="<?php echo esc_attr($gsmIsWoo ? __('Conversations, add to cart and pieces sold via chat per day', 'gsm-ai-vortex-chatbox') : __('Conversations and messages per day', 'gsm-ai-vortex-chatbox')); ?>" role="img"></canvas>
				<?php if (!$gsmKpis['sessions']): ?><p class="gsm-vtx-chart-empty"><?php esc_html_e('No conversations in this period.', 'gsm-ai-vortex-chatbox'); ?></p><?php endif; ?>
			</div>
			<input type="range" class="gsm-vtx-chart-scroll" min="0" max="0" value="0" step="1" aria-label="<?php esc_attr_e('Scroll the chart', 'gsm-ai-vortex-chatbox'); ?>" hidden>
		</div>

		<?php
		# 3.1.7 (author: "the cards take so much height"): the three lists in ONE card with tabs - what the chat sold, the
		# shop's best sellers, what visitors asked for and the site did not have
		$gsmRequests = gsmVtxRequestGroups($f['start'], $f['end'], 12);
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table, live data; values through prepare()
		foreach ($gsmRequests as &$gsmG) $gsmG['chat'] = $gsmG['session'] !== '' ? (int)$wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE session_id = %s LIMIT 1', $wpdb->prefix . 'gsm_vtx_sessions', $gsmG['session'])) : 0;
		// phpcs:enable
		unset($gsmG);
		$gsmPanels = [];
		if ($gsmIsWoo) {
			$gsmPanels['chat'] = [__('Bought via the chat', 'gsm-ai-vortex-chatbox'), __('Pieces the chat showed or added to the cart, then ordered.', 'gsm-ai-vortex-chatbox'), gsmVtxTopProducts($f['start'], $f['end'], true, 10)];
			$gsmPanels['shop'] = [__('Best sellers in the shop', 'gsm-ai-vortex-chatbox'), __('All paid orders in the period, for comparison.', 'gsm-ai-vortex-chatbox'), gsmVtxTopProducts($f['start'], $f['end'], false, 10)];
		}
		$gsmPanels['requests'] = [__('Asked for, but not available', 'gsm-ai-vortex-chatbox'), __('What visitors looked for and the site did not have - grouped by keywords.', 'gsm-ai-vortex-chatbox'), $gsmRequests];
		$gsmSaleList = add_query_arg(gsmVtxStatsArgs(array_merge($f, ['s' => '', 'result' => 'sale'])), $gsmBaseUrl) . '#gsm-vtx-bulk-form'; ?>
		<div class="gsm-vtx-card gsm-vtx-lists-card" id="gsm-vtx-lists">
			<?php if (count($gsmPanels) > 1): ?>
			<div class="gsm-vtx-lists-tabs" role="tablist">
				<?php $gsmFirst = true; foreach ($gsmPanels as $gsmKey => $gsmPanel): ?>
					<button type="button" role="tab" class="gsm-vtx-lists-tab<?php echo $gsmFirst ? ' is-current' : ''; ?>" aria-selected="<?php echo $gsmFirst ? 'true' : 'false'; ?>" aria-controls="gsm-vtx-panel-<?php echo esc_attr($gsmKey); ?>" data-panel="<?php echo esc_attr($gsmKey); ?>">
						<?php echo esc_html($gsmPanel[0]); ?> <span class="gsm-vtx-lists-n"><?php echo (int)count($gsmPanel[2]); ?></span>
					</button>
				<?php $gsmFirst = false; endforeach; ?>
			</div>
			<?php endif; ?>
			<?php $gsmFirst = true; foreach ($gsmPanels as $gsmKey => $gsmPanel): ?>
				<div class="gsm-vtx-lists-panel" role="tabpanel" id="gsm-vtx-panel-<?php echo esc_attr($gsmKey); ?>"<?php echo $gsmKey === 'requests' ? ' data-anchor="gsm-vtx-requests"' : ''; ?><?php echo $gsmFirst ? '' : ' hidden'; ?>>
					<?php if (count($gsmPanels) === 1): ?><h2 class="gsm-vtx-section-title"><?php echo esc_html($gsmPanel[0]); ?></h2><?php endif; ?>
					<p class="gsm-vtx-card-note"><?php echo esc_html($gsmPanel[1]); ?></p>
					<?php if ($gsmPanel[2] && $gsmKey === 'requests'): ?>
						<ol class="gsm-vtx-top-list">
							<?php foreach ($gsmPanel[2] as $gsmG): ?>
								<li><strong><?php echo esc_html($gsmG['example']); ?></strong><?php if (count($gsmG['examples']) > 1): ?> <em><?php echo esc_html(implode(' · ', array_slice($gsmG['examples'], 1))); ?></em><?php endif; ?>
									<span><?php /* translators: %s: how many times it was asked */ echo esc_html(sprintf(_n('%s time', '%s times', $gsmG['count'], 'gsm-ai-vortex-chatbox'), number_format_i18n($gsmG['count']))); ?> · <?php echo esc_html(gsmVtxRequestMainReason($gsmG)); ?>
										<?php if (!empty($gsmG['chat'])): ?> · <a href="#" class="gsm-vtx-open-chat-id" data-chat-id="<?php echo (int)$gsmG['chat']; ?>"><?php echo esc_html($gsmG['count'] > 1 ? __('View the latest chat', 'gsm-ai-vortex-chatbox') : __('View chat', 'gsm-ai-vortex-chatbox')); ?></a><?php endif; ?></span></li>
							<?php endforeach; ?>
						</ol>
					<?php elseif ($gsmPanel[2]): $gsmMax = max(array_column($gsmPanel[2], 'qty')) ?: 1; ?>
						<ol class="gsm-vtx-top-list gsm-vtx-bars">
							<?php foreach ($gsmPanel[2] as $gsmP): ?>
								<li style="--vx-bar: <?php echo esc_attr(round(100 * $gsmP['qty'] / $gsmMax)); ?>%"><a href="<?php echo esc_url($gsmP['url']); ?>" target="_blank" rel="noopener"><?php echo esc_html($gsmP['name']); ?></a><span><?php /* translators: %s: quantity */ echo esc_html(sprintf(_n('%s pc', '%s pcs', $gsmP['qty'], 'gsm-ai-vortex-chatbox'), number_format_i18n($gsmP['qty']))); ?> · <?php echo esc_html(gsmVtxMoney($gsmP['total'])); ?></span></li>
							<?php endforeach; ?>
						</ol>
					<?php else: ?>
						<p class="gsm-vtx-empty"><?php echo esc_html($gsmKey === 'requests' ? __('Nothing recorded in this period.', 'gsm-ai-vortex-chatbox') : __('Nothing sold in this period.', 'gsm-ai-vortex-chatbox')); ?></p>
					<?php endif; ?>
					<?php if ($gsmKey === 'chat'): ?><p class="gsm-vtx-stats-more"><a href="<?php echo esc_url($gsmSaleList); ?>"><?php esc_html_e('Conversations that ended in an order', 'gsm-ai-vortex-chatbox'); ?> &rarr;</a></p><?php endif; ?>
				</div>
			<?php $gsmFirst = false; endforeach; ?>
		</div>
		<?php # the conversations list (its own tab until 3.1.4); 3.1.6: its search lives here, it filters only this list ?>
		<form method="get" action="<?php echo esc_url(admin_url('admin.php') . '#gsm-vtx-bulk-form'); ?>" id="gsm-vtx-list-search" hidden>
			<input type="hidden" name="page" value="gsm-vtx-statistics">
			<?php foreach (array_diff_key(gsmVtxStatsArgs($f), ['s' => 1, 'paged' => 1]) as $gsmKey => $gsmVal): ?>
				<input type="hidden" name="<?php echo esc_attr($gsmKey); ?>" value="<?php echo esc_attr($gsmVal); ?>">
			<?php endforeach; ?>
		</form>
		<form method="post" class="gsm-vtx-card gsm-vtx-table-card" id="gsm-vtx-bulk-form">
			<?php wp_nonce_field('gsm_vtx_bulk_chats'); ?>
			<div class="gsm-vtx-card-head">
				<div class="gsm-vtx-card-head-left">
					<h2 class="gsm-vtx-section-title"><?php esc_html_e('Conversations', 'gsm-ai-vortex-chatbox'); ?></h2>
					<label class="gsm-vtx-search gsm-vtx-list-search"><span class="dashicons dashicons-search" aria-hidden="true"></span><input type="search" name="s" form="gsm-vtx-list-search" value="<?php echo esc_attr($f['s']); ?>" placeholder="<?php esc_attr_e('Search text, IP, browser or device ID...', 'gsm-ai-vortex-chatbox'); ?>"></label>
					<button type="submit" class="button" form="gsm-vtx-list-search"><?php esc_html_e('Search', 'gsm-ai-vortex-chatbox'); ?></button>
					<?php if ($f['s'] !== '' || $f['result'] !== 'all'): ?><a class="gsm-vtx-reset" href="<?php echo esc_url(add_query_arg(gsmVtxStatsArgs(array_merge($f, ['s' => '', 'result' => 'all'])), $gsmBaseUrl) . '#gsm-vtx-bulk-form'); ?>"><?php esc_html_e('Show all', 'gsm-ai-vortex-chatbox'); ?></a><?php endif; ?>
					<?php if ($gsmRows && gsmVtxStatsCanDelete()): ?>
					<div class="gsm-vtx-bulk">
						<label for="gsm-vtx-bulk-action" class="screen-reader-text"><?php esc_html_e('Bulk actions', 'gsm-ai-vortex-chatbox'); ?></label>
						<select name="gsm_vtx_bulk_action" id="gsm-vtx-bulk-action">
							<option value=""><?php esc_html_e('Bulk actions', 'gsm-ai-vortex-chatbox'); ?></option>
							<option value="delete"><?php esc_html_e('Delete', 'gsm-ai-vortex-chatbox'); ?></option>
						</select>
						<button type="submit" class="button gsm-vtx-bulk-apply"><?php esc_html_e('Apply', 'gsm-ai-vortex-chatbox'); ?></button>
						<span class="gsm-vtx-bulk-count" aria-live="polite"></span>
					</div>
					<?php endif; ?>
					<?php if (gsmVtxTestIps()): # 2.82 ?>
					<div class="gsm-vtx-ranges gsm-vtx-test-switch" role="group" aria-label="<?php esc_attr_e('Real or test conversations', 'gsm-ai-vortex-chatbox'); ?>">
						<?php foreach (['' => __('Visitors', 'gsm-ai-vortex-chatbox'), 'only' => '&#129514; ' . __('Test conversations', 'gsm-ai-vortex-chatbox')] as $gsmTest => $gsmLabel): $gsmIsCurrent = ($f['test'] === $gsmTest); ?>
							<a href="<?php echo esc_url(add_query_arg(gsmVtxStatsArgs(array_merge($f, ['test' => $gsmTest])), remove_query_arg('test', $gsmBaseUrl))); ?>" class="gsm-vtx-range<?php echo $gsmIsCurrent ? ' is-current' : ''; ?>" <?php echo $gsmIsCurrent ? 'aria-current="true"' : ''; ?> title="<?php esc_attr_e('Test conversations come from the addresses in Settings > Security > Test visitors - they are not in any number.', 'gsm-ai-vortex-chatbox'); ?>"><?php echo wp_kses_post($gsmLabel); ?></a>
						<?php endforeach; ?>
					</div>
					<?php endif; ?>
					<?php if ($gsmIsWoo): ?>
					<div class="gsm-vtx-ranges gsm-vtx-results" role="group" aria-label="<?php esc_attr_e('Show conversations', 'gsm-ai-vortex-chatbox'); ?>">
						<?php foreach (['all' => __('All', 'gsm-ai-vortex-chatbox'), 'cart' => '&#128722; ' . __('Add to cart', 'gsm-ai-vortex-chatbox'), 'sale' => '&#9989; ' . __('Sale', 'gsm-ai-vortex-chatbox')] as $gsmResult => $gsmLabel):
							$gsmIsCurrent = ($f['result'] === $gsmResult); ?>
							<a href="<?php echo esc_url(add_query_arg(gsmVtxStatsArgs(array_merge($f, ['result' => $gsmResult])), $gsmBaseUrl) . '#gsm-vtx-bulk-form'); ?>"
								class="gsm-vtx-range<?php echo $gsmIsCurrent ? ' is-current' : ''; ?>" <?php echo $gsmIsCurrent ? 'aria-current="true"' : ''; ?>><?php echo wp_kses_post($gsmLabel); ?></a>
						<?php endforeach; ?>
					</div>
					<?php endif; ?>
				</div>
				<div class="gsm-vtx-pages"><?php echo wp_kses_post((string)paginate_links([ // null when there is only one page (3.1.44)
					'base' => add_query_arg('paged', '%#%'),
					'total' => $gsmTotalPages,
					'current' => $gsmCurrentPage,
					'add_args' => gsmVtxStatsArgs($f),
					'prev_text' => '&larr;', 'next_text' => '&rarr;',
				])); ?></div>
			</div>
			<div class="gsm-vtx-table-scroll">
				<table class="gsm-vtx-table">
					<thead>
						<tr>
							<?php if (gsmVtxStatsCanDelete()): ?><td class="check"><input type="checkbox" class="gsm-vtx-check-all" aria-label="<?php esc_attr_e('Select all conversations on this page', 'gsm-ai-vortex-chatbox'); ?>"></td><?php endif; ?>
							<?php $gsmSortLink('date', __('When', 'gsm-ai-vortex-chatbox')); ?>
							<?php $gsmSortLink('visitor', __('Visitor', 'gsm-ai-vortex-chatbox')); ?>
							<th><?php esc_html_e('First question', 'gsm-ai-vortex-chatbox'); ?></th>
							<?php $gsmSortLink('msgs', __('Msgs', 'gsm-ai-vortex-chatbox'), 'num'); ?>
							<?php if ($gsmIsWoo): ?>
							<?php $gsmSortLink('cart', __('Cart', 'gsm-ai-vortex-chatbox'), 'num'); ?>
							<?php $gsmSortLink('sale', __('Sale', 'gsm-ai-vortex-chatbox')); ?>
							<?php endif; ?>
							<th><span class="screen-reader-text"><?php esc_html_e('Open', 'gsm-ai-vortex-chatbox'); ?></span></th>
						</tr>
					</thead>
					<tbody>
					<?php if ($gsmRows): foreach ($gsmRows as $gsmR):
						$gsmLog = json_decode($gsmR->chat_log, true);
						$gsmTo = gsmVtxOwnerLangCode();
						$gsmFirst = (is_array($gsmLog) && isset($gsmLog[0]['q'])) ? wp_strip_all_tags($gsmLog[0]['tr'][$gsmTo]['q'] ?? $gsmLog[0]['q']) : '';
						$gsmForeign = is_array($gsmLog) ? array_values(array_diff(gsmVtxChatLogLanguages($gsmLog), [$gsmTo])) : []; // 3.1.36
						$gsmDevice = gsmVtxDeviceInfo($gsmR->user_agent);
						$gsmOrders = gsmVtxRowOrders($gsmR);
						$gsmViewUrl = add_query_arg('view_id', (int)$gsmR->id, $gsmBaseUrl); ?>
						<tr class="gsm-vtx-row" data-id="<?php echo (int)$gsmR->id; ?>" tabindex="0">
							<?php if (gsmVtxStatsCanDelete()): ?><td class="check"><input type="checkbox" name="gsm_vtx_ids[]" value="<?php echo (int)$gsmR->id; ?>" aria-label="<?php echo esc_attr(sprintf(/* translators: %s: date of the conversation */ __('Select conversation from %s', 'gsm-ai-vortex-chatbox'), date_i18n($gsmWpDateFormat . ' ' . $gsmWpTimeFormat, strtotime($gsmR->last_updated)))); ?>"></td><?php endif; ?>
							<td class="when"><strong><?php echo esc_html(gsmVtxStatsDate(strtotime($gsmR->last_updated))); ?></strong><span><?php echo esc_html(gsmVtxStatsDate(strtotime($gsmR->last_updated), 'time')); ?></span></td>
							<td class="visitor">
								<span class="gsm-vtx-visitor-ip"><span class="gsm-vtx-device" title="<?php echo esc_attr($gsmDevice['label']); ?>"><?php echo wp_kses_post($gsmDevice['icon']); ?></span><a href="<?php echo esc_url(add_query_arg(gsmVtxStatsArgs(array_merge($f, ['s' => $gsmR->ip_address])), $gsmBaseUrl)); ?>" title="<?php esc_attr_e('All conversations from this IP address', 'gsm-ai-vortex-chatbox'); ?>"><?php echo esc_html($gsmR->ip_address); ?></a><?php if (in_array($gsmR->ip_address, gsmVtxTestIps(), true)): ?> <span class="gsm-vtx-test-tag"><?php echo esc_html_x('TEST', 'test visitor tag', 'gsm-ai-vortex-chatbox'); ?></span><?php endif; ?></span>
								<span class="gsm-vtx-visitor-ua" title="<?php echo esc_attr($gsmR->user_agent); ?>"><?php echo esc_html(gsmVtxBrowserLabel($gsmR->user_agent)); ?>
									<a href="<?php echo esc_url(add_query_arg(gsmVtxStatsArgs(array_merge($f, ['s' => gsmVtxDeviceId($gsmR)])), $gsmBaseUrl)); ?>" title="<?php esc_attr_e('Device ID (same browser on the same IP address) - all its conversations', 'gsm-ai-vortex-chatbox'); ?>"><code><?php echo esc_html(gsmVtxDeviceId($gsmR)); ?></code></a></span>
							</td>
							<td class="first"><?php foreach ($gsmForeign as $gsmL): ?><span class="gsm-vtx-lang-flag" title="<?php echo esc_attr(sprintf(/* translators: %s: language name */ __('Conversation in %s', 'gsm-ai-vortex-chatbox'), gsmVtxLangLabel($gsmL))); ?>"><?php echo esc_html(gsmVtxLangCatalog()[$gsmL][2] ?? ''); ?></span><?php endforeach; ?><?php echo esc_html(mb_strimwidth($gsmFirst, 0, 110, '…')); ?><?php if (gsmVtxInquiriesOf((string)$gsmR->session_id)): ?> <span class="gsm-vtx-inq-mark" title="<?php esc_attr_e('The customer sent an inquiry to the seller', 'gsm-ai-vortex-chatbox'); ?>"><span class="dashicons dashicons-email-alt" aria-hidden="true"></span><?php esc_html_e('Inquiry', 'gsm-ai-vortex-chatbox'); ?></span><?php endif; ?></td>
							<td class="num"><span class="gsm-vtx-count"><?php echo (int)$gsmR->msg_count; ?></span></td>
							<?php if ($gsmIsWoo): ?>
							<td class="num"><?php echo (int)$gsmR->atc_hits ? '<span class="gsm-vtx-count is-atc">' . (int)$gsmR->atc_hits . '</span>' : '<span class="gsm-vtx-zero">–</span>'; ?></td>
							<td class="sale">
								<?php if ($gsmOrders): foreach ($gsmOrders as $gsmO): ?>
									<a href="<?php echo esc_url($gsmO['url']); ?>" class="gsm-vtx-order is-<?php echo esc_attr($gsmO['status']); ?>" title="<?php echo esc_attr($gsmO['status_txt']); ?>">#<?php echo esc_html($gsmO['number']); ?> <span><?php echo esc_html($gsmO['total_txt']); ?></span></a>
								<?php endforeach; else: ?><span class="gsm-vtx-zero">–</span><?php endif; ?>
							</td>
							<?php endif; ?>
							<td class="open"><a href="<?php echo esc_url($gsmViewUrl); ?>" class="button button-small gsm-vtx-open-chat"><?php esc_html_e('Open', 'gsm-ai-vortex-chatbox'); ?></a>
								<?php if (gsmVtxStatsCanDelete()): ?><button type="button" class="gsm-vtx-delete-chat" aria-label="<?php esc_attr_e('Delete conversation', 'gsm-ai-vortex-chatbox'); ?>" data-tip="<?php esc_attr_e('Delete', 'gsm-ai-vortex-chatbox'); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button><?php endif; ?></td>
						</tr>
					<?php endforeach; else: ?>
						<tr><td colspan="<?php echo ($gsmIsWoo ? 8 : 6) - (gsmVtxStatsCanDelete() ? 0 : 1); ?>" class="gsm-vtx-empty"><?php esc_html_e('No conversations found for the selected period and filters.', 'gsm-ai-vortex-chatbox'); ?></td></tr>
					<?php endif; ?>
					</tbody>
				</table>
			</div>
		</form>

		<?php echo wp_kses(gsmVtxBlockedCardHtml($f['start'], $f['end']), gsmVtxAllowedHtml()); ?>

		<div class="gsm-vtx-stats-actions">
			<div class="gsm-vtx-export">
				<span class="gsm-vtx-export-label"><?php esc_html_e('Export with current period & filters', 'gsm-ai-vortex-chatbox'); ?></span>
				<a href="<?php echo esc_url($gsmCsvUrl); ?>" class="button button-primary"><span class="dashicons dashicons-media-spreadsheet" aria-hidden="true"></span> CSV</a>
				<?php # PDF look (2.80, author): its own choice, remembered per admin; empty = the theme picker as shown now ?>
				<label class="screen-reader-text" for="gsm-vtx-pdf-look"><?php esc_html_e('PDF look', 'gsm-ai-vortex-chatbox'); ?></label>
				<select id="gsm-vtx-pdf-look" class="gsm-vtx-pdf-look">
					<?php foreach (gsmVtxMailThemeChoices() as $gsmLook => $gsmLookLabel): ?>
						<option value="<?php echo esc_attr($gsmLook); ?>" <?php selected((string)get_user_meta(get_current_user_id(), 'gsm_vtx_pdf_look', true), $gsmLook); ?>><?php echo esc_html($gsmLook === '' ? __('PDF: same as the admin theme', 'gsm-ai-vortex-chatbox') : 'PDF: ' . $gsmLookLabel); ?></option>
					<?php endforeach; ?>
				</select>
				<a href="<?php echo esc_url($gsmPdfUrl); ?>" class="button button-primary gsm-vtx-export-pdf" target="_blank" rel="noopener"><span class="dashicons dashicons-pdf" aria-hidden="true"></span> PDF</a>
			</div>
			<?php if (gsmVtxStatsCanDelete()): ?>
			<a href="<?php echo esc_url(wp_nonce_url(add_query_arg('action', 'gsm_vtx_purge_sql', $gsmBaseUrl), 'gsm_vtx_purge_nonce')); ?>" class="gsm-vtx-danger"
				data-vtx-confirm="<?php echo esc_attr(__('Delete ALL recorded conversations permanently? This cannot be undone.', 'gsm-ai-vortex-chatbox')); ?>">
				<span class="dashicons dashicons-trash" aria-hidden="true"></span> <?php esc_html_e('Delete all statistical records', 'gsm-ai-vortex-chatbox'); ?>
			</a>
			<?php endif; ?>
		</div>
		<?php gsmVtxRenderBrandBar(); ?>
	</div>

	<div class="gsm-vtx-modal"<?php gsmVtxThemeAttrs(); ?> role="dialog" aria-modal="true" aria-labelledby="gsm-vtx-modal-title" hidden>
		<div class="gsm-vtx-modal-dialog">
			<div class="gsm-vtx-modal-head">
				<div>
					<p class="gsm-vtx-kicker"><?php esc_html_e('Conversation', 'gsm-ai-vortex-chatbox'); ?> <span class="gsm-vtx-modal-pos"></span></p>
					<h2 id="gsm-vtx-modal-title" class="gsm-vtx-modal-title"></h2>
					<p class="gsm-vtx-convo-meta"></p>
				</div>
				<div class="gsm-vtx-modal-nav">
					<?php if (gsmVtxStatsCanDelete()): ?><button type="button" class="gsm-vtx-modal-delete" aria-label="<?php esc_attr_e('Delete conversation', 'gsm-ai-vortex-chatbox'); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span> <?php esc_html_e('Delete', 'gsm-ai-vortex-chatbox'); ?></button><?php endif; ?>
					<button type="button" class="button gsm-vtx-modal-prev" aria-label="<?php esc_attr_e('Previous conversation', 'gsm-ai-vortex-chatbox'); ?>">&larr;</button>
					<button type="button" class="button gsm-vtx-modal-next" aria-label="<?php esc_attr_e('Next conversation', 'gsm-ai-vortex-chatbox'); ?>">&rarr;</button>
					<button type="button" class="gsm-vtx-modal-close" aria-label="<?php esc_attr_e('Close', 'gsm-ai-vortex-chatbox'); ?>">&times;</button>
				</div>
			</div>
			<div class="gsm-vtx-modal-body" tabindex="-1"></div>
		</div>
	</div>

	<?php gsmVtxConvoJs(); // 3.1.36: View Chat in the plugin language ?>
	<?php gsmVtxAdminJs('admin-stats.js', 'gsmVtxStatsPage', ['chart' => $gsmChart, 'view' => $gsmView, 'i18n' => [
			'sessions' => __('Conversations', 'gsm-ai-vortex-chatbox'),
			'messages' => __('Messages', 'gsm-ai-vortex-chatbox'),
			'atc' => __('Add to cart', 'gsm-ai-vortex-chatbox'),
			'sold' => __('Sold via chat', 'gsm-ai-vortex-chatbox'),
			'shown' => __('Products recommended', 'gsm-ai-vortex-chatbox'),
			'orders' => __('AI orders', 'gsm-ai-vortex-chatbox'),
			'sales' => __('Sales', 'gsm-ai-vortex-chatbox'),
			'activity' => __('Activity', 'gsm-ai-vortex-chatbox'),
			'inquiries' => __('Inquiries to the seller', 'gsm-ai-vortex-chatbox'),
			'loading' => __('Loading conversation...', 'gsm-ai-vortex-chatbox'),
			'failed' => __('The conversation could not be loaded.', 'gsm-ai-vortex-chatbox'),
			'of' => __('of', 'gsm-ai-vortex-chatbox'),
			'confirmDelete' => __('Delete this conversation permanently? This cannot be undone.', 'gsm-ai-vortex-chatbox'),
			'deleteFailed' => __('The conversation could not be deleted.', 'gsm-ai-vortex-chatbox'),
			'bulkNone' => __('Select the conversations to delete first.', 'gsm-ai-vortex-chatbox'),
			'bulkAction' => __('Choose "Delete" in Bulk actions first.', 'gsm-ai-vortex-chatbox'),
			/* translators: %d: number of conversations */
			'bulkConfirm' => __('Delete %d conversations permanently? This cannot be undone.', 'gsm-ai-vortex-chatbox'),
			/* translators: %d: number of selected conversations */
			'selected' => __('%d selected', 'gsm-ai-vortex-chatbox'),
		], 'ajax' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('gsm_vtx_admin'), 'inquiries' => gsmVtxInquiryEnabled(), 'test' => $f['test'], 'tDays' => __('Days', 'gsm-ai-vortex-chatbox'), 'tHours' => __('Hours', 'gsm-ai-vortex-chatbox')]); ?>
	<?php
	gsmVtxRenderThemeScript();
}

# device ID shown to the admin: start of the visitor fingerprint (md5 of IP + browser) - the same for the same browser
# on the same IP address; a new IP (mobile network) gives a new ID. No cookie on purpose (no tracking of visitors).
function gsmVtxDeviceId($row) {
	return substr((string)$row->session_id !== '' ? (string)$row->session_id : md5((string)$row->ip_address), 0, 8);
}

# "Firefox 157 · macOS" from the user agent
function gsmVtxBrowserLabel($userAgent) {
	$ua = (string)$userAgent;
	$browser = '';
	foreach (['Edg' => 'Edge', 'OPR' => 'Opera', 'SamsungBrowser' => 'Samsung Internet', 'Firefox' => 'Firefox', 'FxiOS' => 'Firefox', 'CriOS' => 'Chrome', 'Chrome' => 'Chrome', 'Version' => 'Safari'] as $token => $name) {
		if (preg_match('~' . $token . '/(\d+)~', $ua, $m)) { $browser = $name . ' ' . $m[1]; break; }
	}
	$system = '';
	foreach (['iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows', 'Mac OS X' => 'macOS', 'Linux' => 'Linux'] as $token => $name) {
		if (stripos($ua, $token) !== false) { $system = $name; break; }
	}
	$label = trim($browser . ($browser && $system ? ' · ' : '') . $system);
	return $label !== '' ? $label : mb_strimwidth($ua, 0, 40, '…');
}

# visitor device from the user agent (icon in the list, label in the conversation header)
function gsmVtxDeviceInfo($userAgent) {
	$ua = (string)$userAgent;
	if (preg_match('/bot|crawl|spider|slurp|curl|wget|python|headless/i', $ua)) return ['icon' => '&#129302;', 'label' => __('Bot', 'gsm-ai-vortex-chatbox')];
	if (preg_match('/iPad|Tablet/i', $ua)) return ['icon' => '&#128241;', 'label' => __('Tablet', 'gsm-ai-vortex-chatbox')];
	if (preg_match('/Mobile|Android|iPhone/i', $ua)) return ['icon' => '&#128241;', 'label' => __('Phone', 'gsm-ai-vortex-chatbox')];
	return ['icon' => '&#128187;', 'label' => __('Computer', 'gsm-ai-vortex-chatbox')];
}

function gsmVtxChatMetaLine($row) {
	$device = gsmVtxDeviceInfo($row->user_agent);
	$parts = [
		esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($row->last_updated))),
		$device['icon'] . ' ' . esc_html($device['label']),
		esc_html($row->ip_address),
		esc_html(gsmVtxBrowserLabel($row->user_agent)),
		'<code title="' . esc_attr__('Device ID', 'gsm-ai-vortex-chatbox') . '">' . esc_html(gsmVtxDeviceId($row)) . '</code>',
		/* translators: %d: number of messages */
		esc_html(sprintf(_n('%d message', '%d messages', (int)$row->msg_count, 'gsm-ai-vortex-chatbox'), (int)$row->msg_count)),
		/* translators: %d: add to cart clicks */
		esc_html(sprintf(__('%d add to cart', 'gsm-ai-vortex-chatbox'), (int)$row->atc_hits)),
	];
	# 3.1.42: the customer went on in WhatsApp / Viber from this conversation
	foreach (['whatsapp' => 'WhatsApp', 'viber' => 'Viber'] as $ch => $name) {
		/* translators: 1: WhatsApp or Viber, 2: how many times */
		if (!empty($row->{'talk_' . $ch})) $parts[] = esc_html(sprintf(__('opened %1$s (%2$d×)', 'gsm-ai-vortex-chatbox'), $name, (int)$row->{'talk_' . $ch}));
	}
	foreach (gsmVtxRowOrders($row) as $order) {
		$parts[] = '&#9989; <a href="' . esc_url($order['url']) . '" target="_blank">' . esc_html(sprintf(/* translators: %s: order number */ __('Order #%s', 'gsm-ai-vortex-chatbox'), $order['number'])) . '</a> ' . esc_html($order['total_txt']);
	}
	return implode(' <span class="gsm-vtx-sep">·</span> ', $parts);
}

# conversation as chat bubbles - used by the modal (AJAX) and the direct view_id page
function gsmVtxRenderChatLog($row, $translated = false) {
	$log = json_decode($row->chat_log, true);
	if (empty($log) || !is_array($log)) return '<p class="gsm-vtx-modal-loading">' . esc_html__('No messages recorded for this conversation.', 'gsm-ai-vortex-chatbox') . '</p>';
	$logo = esc_url(gsmVtxGetDefaultAssets()['logo']['src']);
	$to = gsmVtxOwnerLangCode(); // 3.1.36: the plugin language is the translation target
	// 3.1.40 (author 2026-11-17): shown as written (original); the translation only after "Translate into ..." ($translated)
	$out = gsmVtxChatLangBar($row, $log, $to, $translated) . '<div class="gsm-vtx-convo' . ($translated ? '' : ' is-original') . '">';
	foreach ($log as $message) {
		$tr = is_array($message['tr'][$to] ?? null) ? $message['tr'][$to] : [];
		$out .= gsmVtxChatLogPageLine($message); // product page the question was asked on (feature "Chat knows the page", 2.75)
		$searchLine = gsmVtxChatLogSearchLine($message); // what the search looked for (AI search words, 2.85)
		# time of the question (2.77; older entries have none)
		$time = !empty($message['t']) ? '<time class="gsm-vtx-msg-time">' . esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($message['t']))) . '</time>' : '';
		$q = gsmVtxChatTrPair(isset($tr['q']) ? nl2br(esc_html($tr['q'])) : null, nl2br(esc_html($message['q'] ?? '')), $message['ln'] ?? '');
		$out .= '<div class="gsm-vtx-msg is-user"><div class="gsm-vtx-bubble">' . $q . '</div>' . gsmVtxChatLangMark((string)($message['ln'] ?? ''), $to, isset($tr['q'])) . $time . '</div>';
		$out .= $searchLine;
		# a question the AI platform did not answer has no answer bubble, only the error line (2.81)
		if (empty($message['err'])) {
			$r = gsmVtxChatTrPair(isset($tr['r']) ? gsmVtxFormatChatMessageAdmin($tr['r']) : null, gsmVtxFormatChatMessageAdmin($message['r'] ?? ''), $message['rl'] ?? '');
			$out .= '<div class="gsm-vtx-msg is-ai"><img class="gsm-vtx-avatar" src="' . $logo . '" alt="" width="28" height="28"><div class="gsm-vtx-bubble gsm-bubble-ai">' . $r . gsmVtxChatLangMark((string)($message['rl'] ?? ''), $to, isset($tr['r'])) . '</div></div>';
		}
		$out .= gsmVtxChatLogTimingLine($message); // 3.1.39: how long it took, backup model
		$out .= gsmVtxChatLogNotFoundLine($message); // "asked for, but not available" (2.76)
		$out .= gsmVtxChatLogSafetyLine($message) . gsmVtxChatLogErrorLine($message); // safety check / platform error (2.81)
	}
	# inquiries this visitor sent to the seller (2.77)
	foreach (gsmVtxInquiriesOf((string)($row->session_id ?? '')) as $inq) {
		$out .= '<div class="gsm-vtx-inq-block"><div class="gsm-vtx-inq-head"><span class="dashicons dashicons-email-alt" aria-hidden="true"></span>' . esc_html__('Inquiry to the seller', 'gsm-ai-vortex-chatbox')
			. ' · ' . esc_html(gsmVtxInquiryReasons()[$inq->reason] ?? '') . ' · ' . esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($inq->created))) . '</div>'
			. '<div class="gsm-vtx-inq-msg">' . (function ($inq) use ($to) { $m = (string)$inq->message; $t = gsmVtxInquiryTrOf($inq, $to); return gsmVtxChatTrPair($t !== null && $t !== $m ? nl2br(esc_html($t)) : null, nl2br(esc_html($m)), ''); })($inq) . '</div>'
			. '<div class="gsm-vtx-inq-contact">' . esc_html(trim($inq->name . ' · ' . $inq->contact, ' ·')) . '</div></div>';
	}
	return $out . '</div>';
}

/**
 * Deletes one conversation (2.76, author: delete single conversations - e.g. a visitor asks by email): the conversation,
 * that visitor's "asked for, not available" rows and the conversation link on its orders. The orders themselves and
 * their "GSM Vortex AI" mark stay (sales numbers do not change).
 */
function gsmVtxDeleteConversation($id) {
	global $wpdb;
	$table = $wpdb->prefix . 'gsm_vtx_sessions';
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); WHERE / ORDER BY from gsmVtxStatsWhere() (prepare) / gsmVtxStatsOrderBy() (whitelist), orders source is fixed SQL
	$row = $wpdb->get_row($wpdb->prepare('SELECT id, session_id, order_ids FROM %i WHERE id = %d', $table, (int)$id));
	// phpcs:enable
	if (!$row) return false;
	if ($row->session_id !== '') {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); WHERE / ORDER BY from gsmVtxStatsWhere() (prepare) / gsmVtxStatsOrderBy() (whitelist), orders source is fixed SQL
		$wpdb->delete($wpdb->prefix . 'gsm_vtx_requests', ['session_id' => $row->session_id], ['%s']);
		// phpcs:enable
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); WHERE / ORDER BY from gsmVtxStatsWhere() (prepare) / gsmVtxStatsOrderBy() (whitelist), orders source is fixed SQL
		$wpdb->delete($wpdb->prefix . 'gsm_vtx_inquiries', ['session_id' => $row->session_id], ['%s']); // contact details too
		// phpcs:enable
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); WHERE / ORDER BY from gsmVtxStatsWhere() (prepare) / gsmVtxStatsOrderBy() (whitelist), orders source is fixed SQL
		$wpdb->delete($wpdb->prefix . 'gsm_vtx_questions', ['session_id' => $row->session_id], ['%s']); // FAQ questions (2.78)
		// phpcs:enable
	}
	if (function_exists('wc_get_order')) {
		foreach (array_filter(array_map('intval', explode(',', (string)$row->order_ids))) as $orderId) {
			$order = wc_get_order($orderId);
			if ($order && (int)$order->get_meta('_gsm_vtx_session_id') === (int)$row->id) { $order->delete_meta_data('_gsm_vtx_session_id'); $order->save_meta_data(); }
		}
	}
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); WHERE / ORDER BY from gsmVtxStatsWhere() (prepare) / gsmVtxStatsOrderBy() (whitelist), orders source is fixed SQL
	return (bool)$wpdb->delete($table, ['id' => (int)$row->id], ['%d']);
	// phpcs:enable
}

add_action('wp_ajax_gsm_vtx_chat_delete', function() {
	check_ajax_referer('gsm_vtx_admin', 'nonce');
	if (!gsmVtxCan('statistics') || !gsmVtxStatsCanDelete()) wp_send_json_error();
	gsmVtxDeleteConversation(absint(wp_unslash($_POST['id'] ?? 0))) ? wp_send_json_success() : wp_send_json_error();
});

add_action('wp_ajax_gsm_vtx_chat_view', function() {
	check_ajax_referer('gsm_vtx_admin', 'nonce');
	if (!gsmVtxCan('statistics')) wp_send_json_error();
	global $wpdb;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); WHERE / ORDER BY from gsmVtxStatsWhere() (prepare) / gsmVtxStatsOrderBy() (whitelist), orders source is fixed SQL
	$row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', $wpdb->prefix . 'gsm_vtx_sessions', absint(wp_unslash($_POST['id'] ?? 0))));
	// phpcs:enable
	if (!$row) wp_send_json_error();
	# 2.98: admin AJAX of the plugin runs in the plugin language (includes/language.php) - dates follow it too
	switch_to_locale(gsmVtxLang());
	$log = json_decode($row->chat_log, true);
	$title = (is_array($log) && isset($log[0]['q'])) ? mb_strimwidth(wp_strip_all_tags($log[0]['q']), 0, 90, '…') : __('Conversation', 'gsm-ai-vortex-chatbox');
	wp_send_json_success(['title' => $title, 'meta' => gsmVtxChatMetaLine($row), 'html' => gsmVtxRenderChatLog($row)]);
});

/**
 * Admin preview of AI answer - same formatting as chat on frontend (links, bold, lists, ATC buttons)
 * "Add to cart" buttons are disabled (preview only), "Pregled korpe" link works
 */
function gsmVtxFormatChatMessageAdmin($text) {
	$text = str_replace(['\\"', "\\'"], ['"', "'"], (string)$text);
	# escape HTML (quotes stay - needed for [ADD_TO_CART id="..."])
	$h = htmlspecialchars($text, ENT_NOQUOTES, 'UTF-8');
	# "Inquiry to the seller" button offered by the chat (2.77)
	$h = preg_replace('/\[WAITLIST[^\]]*\]/', '<span class="gsm-vtx-inq-offer"><span class="dashicons dashicons-clock" aria-hidden="true"></span>' . esc_html__('Offered: waiting list', 'gsm-ai-vortex-chatbox') . '</span>', $h); // 2.82
	$h = preg_replace('/\[CONTACT_SELLER[^\]]*\]/', '<span class="gsm-vtx-inq-offer"><span class="dashicons dashicons-email-alt" aria-hidden="true"></span>' . esc_html__('Offered: inquiry to the seller', 'gsm-ai-vortex-chatbox') . '</span>', $h);

	# links - only http(s) and relative
	$h = preg_replace_callback('/\[([^\]]+)\]\(([^)]+)\)/', function($m) {
		$url = preg_replace('/[\x00-\x20\x7F]+/', '', html_entity_decode($m[2], ENT_QUOTES, 'UTF-8'));
		$url = esc_url($url, ['http', 'https']);
		if (!$url) return $m[1];
		return '<a href="' . $url . '" target="_blank" rel="noopener">' . $m[1] . '</a>';
	}, $h);

	$h = preg_replace('/^[ \t]*[\*\-][ \t]+/m', '• ', $h);
	$h = preg_replace('/\*\*(.*?)\*\*/', '<strong>$1</strong>', $h);
	$h = str_replace(["\r\n", "\n"], '<br/>', $h);

	# product thumbnails - only images from this site's uploads folder
	$uploadsUrl = wp_upload_dir()['baseurl'];
	$h = preg_replace_callback('/\[PRODUCT_IMAGE src="([^"\s\]]+)" href="([^"\s\]]+)"[^\]]*\]/', function($m) use ($uploadsUrl) {
		$src = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'); $href = html_entity_decode($m[2], ENT_QUOTES, 'UTF-8');
		if (strpos(set_url_scheme($src, 'https'), set_url_scheme($uploadsUrl, 'https') . '/') !== 0 || !preg_match('/\.(jpe?g|png|webp|gif)$/i', $src)) return '';
		$href = esc_url($href, ['http', 'https']);
		return '<a href="' . $href . '" target="_blank" rel="noopener" class="gsm-vtx-thumb"><img src="' . esc_url($src) . '" width="56" height="56" alt="" loading="lazy"></a>';
	}, $h);

	# ATC buttons - disabled, with product ID and name so you can check what the AI offered
	$atcLabel = get_option('gsmVtxAtcBtnLabel', '🛒 Add to Cart');
	$hasAtc = false;
	$h = preg_replace_callback('/\[ADD_TO_CART\s+[^\]]*id=["\\\\]*?(\d+)["\\\\]*?[^\]]*\]/', function($m) use ($atcLabel, &$hasAtc) {
		$hasAtc = true;
		$productId = (int)$m[1];
		$product = function_exists('wc_get_product') ? wc_get_product($productId) : null;
		$productInfo = $product
			? 'ID ' . $productId . ': <a href="' . esc_url(get_edit_post_link($productId)) . '" target="_blank">' . esc_html($product->get_name()) . '</a>'
			: 'ID ' . $productId . ': <em>' . esc_html__('product not found', 'gsm-ai-vortex-chatbox') . '</em>';
		return '<button type="button" class="gsm-vtx-atc-btn" disabled title="' . esc_attr__('Preview only - disabled in admin', 'gsm-ai-vortex-chatbox') . '">' . esc_html($atcLabel) . '</button>'
			. '<small class="gsm-vtx-atc-product">' . $productInfo . '</small>';
	}, $h);

	# one "Pregled korpe" link after the last line with ATC button
	if ($hasAtc && function_exists('wc_get_cart_url')) {
		$cartLink = '<a href="' . esc_url(wc_get_cart_url()) . '" class="gsm-vtx-atc-btn gsm-vtx-cart-link" target="_blank" rel="noopener">' . esc_html(gsmVtxText('gsmVtxCartLinkText')) . '</a>';
		$lines = explode('<br/>', $h);
		$lastAtcLine = -1;
		foreach ($lines as $i => $line) {
			if (strpos($line, 'class="gsm-vtx-atc-btn" disabled') !== false) $lastAtcLine = $i;
		}
		array_splice($lines, $lastAtcLine + 1, 0, [$cartLink]);
		$h = implode('<br/>', $lines);
	}

	# product line with thumbnail: image left, title + price right, ATC button below (same as frontend)
	if (strpos($h, 'class="gsm-vtx-thumb"') !== false) {
		$lines = explode('<br/>', $h);
		$out = '';
		$thumbRe = '~<a [^>]*class="gsm-vtx-thumb"[^>]*>.*?</a>\s*~u';
		foreach ($lines as $i => $line) {
			if (!preg_match('~^\s*(?:•\s*)?((?:\d+\.\s*)?)(<a [^>]*class="gsm-vtx-thumb"[^>]*>.*?</a>)(.*)$~u', $line, $m)) {
				# product named in the middle of a sentence - pill (small photo + name), photos without a link - row under the text
				$line = preg_replace('~<a [^>]*class="gsm-vtx-thumb"[^>]*><img src="([^"]+)"[^>]*></a>\s*<a href="([^"]+)"[^>]*>(.*?)</a>~u', '<a href="$2" class="gsm-vtx-pill" target="_blank" rel="noopener"><img src="$1" width="18" height="18" alt="">$3</a>', $line);
				if (preg_match_all($thumbRe, $line, $thumbs)) {
					$line = preg_replace($thumbRe, '', $line) . '<span class="gsm-vtx-thumbs">' . implode('', $thumbs[0]) . '</span>';
				}
				$out .= $line . ($i < count($lines) - 1 ? '<br/>' : '');
				continue;
			}
			$btnAt = strpos($m[3], '<button type="button" class="gsm-vtx-atc-btn"');
			$text = $btnAt !== false ? substr($m[3], 0, $btnAt) : $m[3];
			$btn = $btnAt !== false ? substr($m[3], $btnAt) : '';
			$out .= '<div class="gsm-vtx-prod">' . $m[2] . '<div class="gsm-vtx-prod-text">' . $m[1] . $text . '</div></div>' . $btn;
		}
		$h = $out;
	}

	return $h;
}
