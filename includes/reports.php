<?php
/**
 * GSM Vortex - Reports (2.76): reports the admin creates (own post type, menu GSM Vortex > Reports), sent by email.
 * Each report: recipients, how often + when (site time zone), which period of data, which numbers.
 * Author 2026-10-26: what people bought, what they asked for and the site did not have; shop parts only when
 * WooCommerce is active and has data; the plugin works without WooCommerce too.
 * Sending: wp-cron every 10 minutes checks which report is due (on the store server the system cron calls wp-cron).
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

const GSM_VTX_REPORT_TYPE = 'gsm_vtx_report';

add_action('init', function () {
	register_post_type(GSM_VTX_REPORT_TYPE, [
		'labels' => [
			'name' => __('Reports', 'gsm-ai-vortex-chatbox'), 'singular_name' => __('Report', 'gsm-ai-vortex-chatbox'), 'menu_name' => __('Reports', 'gsm-ai-vortex-chatbox'),
			'all_items' => __('Reports', 'gsm-ai-vortex-chatbox'), 'add_new' => __('New report', 'gsm-ai-vortex-chatbox'), 'add_new_item' => __('New report', 'gsm-ai-vortex-chatbox'),
			'edit_item' => __('Edit report', 'gsm-ai-vortex-chatbox'), 'new_item' => __('New report', 'gsm-ai-vortex-chatbox'), 'search_items' => __('Search reports', 'gsm-ai-vortex-chatbox'),
			'not_found' => __('No reports yet.', 'gsm-ai-vortex-chatbox'), 'not_found_in_trash' => __('No reports in the trash.', 'gsm-ai-vortex-chatbox'),
		],
		# own submenu item (below) - show_in_menu with the parent slug pushed "GSM Vortex" (settings) out of the submenu
		# admin only (author 2026-10-26): no page on the site, not searchable, not in any sitemap
		'public' => false, 'publicly_queryable' => false, 'exclude_from_search' => true, 'has_archive' => false, 'rewrite' => false, 'query_var' => false,
		'show_ui' => true, 'show_in_menu' => false, 'show_in_rest' => false, 'show_in_nav_menus' => false, 'show_in_admin_bar' => false,
		'supports' => ['title'], 'map_meta_cap' => false, 'capability_type' => 'post',
		'capabilities' => array_fill_keys(['edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_others_posts', 'delete_published_posts', 'edit_published_posts', 'create_posts'], 'gsm_vtx_reports'),
	]);
});

# report titles as written: WordPress would show "-" as "–" (wptexturize on the_title, priority 10)
add_filter('the_title', function ($title, $id = 0) {
	return ($id && get_post_type($id) === GSM_VTX_REPORT_TYPE) ? esc_html(get_post_field('post_title', $id, 'raw')) : $title;
}, 20, 2);

# not in sitemaps even if an SEO plugin lists every post type (WordPress, Yoast, Rank Math)
add_filter('wp_sitemaps_post_types', function ($types) { unset($types[GSM_VTX_REPORT_TYPE]); return $types; });
add_filter('wpseo_sitemap_exclude_post_type', function ($exclude, $type) { return $type === GSM_VTX_REPORT_TYPE ? true : $exclude; }, 10, 2);
add_filter('rank_math/sitemap/exclude_post_type', function ($exclude, $type) { return $type === GSM_VTX_REPORT_TYPE ? true : $exclude; }, 10, 2);

# GSM Vortex > Reports, after Statistics; the menu stays open on the list, "New report" and edit screens
add_action('admin_menu', function () {
	add_submenu_page('gsm-vertex-ai-settings', __('Reports', 'gsm-ai-vortex-chatbox'), __('Reports', 'gsm-ai-vortex-chatbox'), 'gsm_vtx_reports', 'edit.php?post_type=' . GSM_VTX_REPORT_TYPE);
}, 20);
add_filter('parent_file', function ($parent) {
	$screen = get_current_screen();
	return ($screen && $screen->post_type === GSM_VTX_REPORT_TYPE) ? 'gsm-vertex-ai-settings' : $parent;
});
add_filter('submenu_file', function ($submenu) {
	$screen = get_current_screen();
	return ($screen && $screen->post_type === GSM_VTX_REPORT_TYPE) ? 'edit.php?post_type=' . GSM_VTX_REPORT_TYPE : $submenu;
});

# ---------- settings of a report ----------

function gsmVtxReportSections() {
	$woo = gsmVtxWooHasData();
	return array_filter([
		# 3.1.27: sales first, as in the email
		'chat_sales'	=> $woo ? ['label' => __('Sales with the chat', 'gsm-ai-vortex-chatbox'), 'help' => __('Products the chat recommended, add to cart, pieces sold via chat, orders and revenue after a chat, share of all revenue, conversations that ended in an order.', 'gsm-ai-vortex-chatbox'), 'woo' => true] : null,
		'top_chat'		=> $woo ? ['label' => __('Bought via the chat', 'gsm-ai-vortex-chatbox'), 'help' => __('Products the chat showed or added to the cart, then ordered.', 'gsm-ai-vortex-chatbox'), 'woo' => true] : null,
		'shop'			=> $woo ? ['label' => __('Shop sales', 'gsm-ai-vortex-chatbox'), 'help' => __('All paid orders and revenue of the shop in the period.', 'gsm-ai-vortex-chatbox'), 'woo' => true] : null,
		'top_shop'		=> $woo ? ['label' => __('Best sellers in the shop', 'gsm-ai-vortex-chatbox'), 'help' => __('All paid orders, for comparison.', 'gsm-ai-vortex-chatbox'), 'woo' => true] : null,
		'chat'			=> ['label' => __('Chat in numbers', 'gsm-ai-vortex-chatbox'), 'help' => __('Conversations, questions, how often visitors asked for something missing.', 'gsm-ai-vortex-chatbox')],
		'not_found'		=> ['label' => __('Asked for, but not available', 'gsm-ai-vortex-chatbox'), 'help' => __('What visitors looked for and the site did not have - the list for your next purchase or new content.', 'gsm-ai-vortex-chatbox')],
		'pages'			=> ['label' => __('Pages with the most questions', 'gsm-ai-vortex-chatbox'), 'help' => __('Needs the feature "Chat knows the page".', 'gsm-ai-vortex-chatbox')],
		# 2.82 (author: who waits for what and for how long)
		'waitlist'		=> $woo ? ['label' => __('Waiting list', 'gsm-ai-vortex-chatbox'), 'help' => __('Products customers wait for, how many and since when; notified and bought after the email in the period. Needs the feature "Waiting list".', 'gsm-ai-vortex-chatbox'), 'woo' => true] : null,
	]);
}

function gsmVtxReportFrequencies() {
	return ['daily' => __('Every day', 'gsm-ai-vortex-chatbox'), 'weekly' => __('Every week', 'gsm-ai-vortex-chatbox'), 'biweekly' => __('Every 2 weeks', 'gsm-ai-vortex-chatbox'), 'monthly' => __('Every month', 'gsm-ai-vortex-chatbox'), 'yearly' => __('Every year', 'gsm-ai-vortex-chatbox')];
}

function gsmVtxReportUnits() {
	return ['day' => __('days', 'gsm-ai-vortex-chatbox'), 'week' => __('weeks', 'gsm-ai-vortex-chatbox'), 'month' => __('months', 'gsm-ai-vortex-chatbox'), 'year' => __('years', 'gsm-ai-vortex-chatbox')];
}

# where WooCommerce sends "new order" emails (author: default recipient), otherwise the site admin
function gsmVtxReportDefaultRecipient() {
	$settings = get_option('woocommerce_new_order_settings', []);
	$recipient = is_array($settings) ? trim((string)($settings['recipient'] ?? '')) : '';
	return $recipient !== '' ? $recipient : (string)get_option('admin_email');
}

function gsmVtxReportDefaults() {
	return [
		'recipients'	=> gsmVtxReportDefaultRecipient(),
		'lang'			=> '',			// email language; empty = the site language when translated, else English
		'theme'			=> '',			// email look (2.80); empty = the admin theme of the report's author
		'frequency'		=> 'weekly',
		'weekday'		=> 1,			// Monday (author: OK)
		'monthday'		=> '1',			// 1 - 28 or "last"
		'month'			=> 1,
		'time'			=> '08:00',
		'period'		=> 'auto',		// auto = matches the schedule / last / custom
		'last_n'		=> 7, 'last_unit' => 'day', 'last_end' => 'yesterday',
		'from_n'		=> 14, 'from_unit' => 'day', 'from_dir' => 'before',
		'to_n'			=> 1, 'to_unit' => 'day', 'to_dir' => 'before',
		'compare'		=> 1,
		'sections'		=> array_keys(gsmVtxReportSections()),
		'parity'		=> null,		// every 2 weeks: ISO week parity of the sending weeks (set on save)
	];
}

function gsmVtxReportConfig($postId) {
	$saved = get_post_meta($postId, '_gsm_vtx_report', true);
	return gsmVtxReportSanitize(is_array($saved) ? $saved : []);
}

function gsmVtxReportSanitize($in) {
	$d = gsmVtxReportDefaults();
	$units = array_keys(gsmVtxReportUnits());
	$num = function ($v, $min, $max, $def) { $v = (int)$v; return ($v >= $min && $v <= $max) ? $v : $def; };
	$c = [];
	$emails = array_filter(array_map('trim', preg_split('/[,;\s]+/', (string)($in['recipients'] ?? $d['recipients']))), 'is_email');
	$c['recipients'] = implode(', ', array_unique($emails));
	$c['lang'] = isset(gsmVtxMailLocales()[$in['lang'] ?? '']) ? $in['lang'] : '';
	$c['theme'] = gsmVtxMailThemeSanitize($in['theme'] ?? '');
	$c['frequency'] = isset(gsmVtxReportFrequencies()[$in['frequency'] ?? '']) ? $in['frequency'] : $d['frequency'];
	$c['weekday'] = $num($in['weekday'] ?? $d['weekday'], 1, 7, $d['weekday']);
	$c['monthday'] = (($in['monthday'] ?? '') === 'last') ? 'last' : (string)$num($in['monthday'] ?? $d['monthday'], 1, 28, 1);
	$c['month'] = $num($in['month'] ?? $d['month'], 1, 12, 1);
	$c['time'] = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string)($in['time'] ?? '')) ? $in['time'] : $d['time'];
	$c['period'] = in_array($in['period'] ?? '', ['auto', 'last', 'custom'], true) ? $in['period'] : $d['period'];
	$c['last_n'] = $num($in['last_n'] ?? $d['last_n'], 1, 999, $d['last_n']);
	$c['last_unit'] = in_array($in['last_unit'] ?? '', $units, true) ? $in['last_unit'] : $d['last_unit'];
	$c['last_end'] = (($in['last_end'] ?? '') === 'today') ? 'today' : 'yesterday';
	foreach (['from', 'to'] as $k) {
		$c[$k . '_n'] = $num($in[$k . '_n'] ?? $d[$k . '_n'], 0, 999, $d[$k . '_n']);
		$c[$k . '_unit'] = in_array($in[$k . '_unit'] ?? '', $units, true) ? $in[$k . '_unit'] : $d[$k . '_unit'];
		$c[$k . '_dir'] = (($in[$k . '_dir'] ?? '') === 'after') ? 'after' : 'before';
	}
	$c['compare'] = !empty($in['compare']) ? 1 : 0;
	$known = array_keys(gsmVtxReportSections());
	$c['sections'] = array_values(array_intersect(isset($in['sections']) ? (array)$in['sections'] : $d['sections'], $known));
	$c['parity'] = isset($in['parity']) && $in['parity'] !== null ? ((int)$in['parity'] ? 1 : 0) : null;
	return $c;
}

# ---------- schedule ----------

/**
 * Next sending time after $afterTs (unix), in the site time zone. Returns a unix timestamp.
 */
function gsmVtxReportNextRun($c, $afterTs) {
	$tz = wp_timezone();
	$after = (new DateTimeImmutable('@' . (int)$afterTs))->setTimezone($tz);
	[$hour, $minute] = array_map('intval', explode(':', $c['time']));
	$at = function (DateTimeImmutable $day) use ($hour, $minute) { return $day->setTime($hour, $minute, 0); };
	$day = $at($after);
	switch ($c['frequency']) {
		case 'daily':
			if ($day <= $after) $day = $day->modify('+1 day');
			return $day->getTimestamp();
		case 'weekly':
		case 'biweekly':
			for ($i = 0; $i < 30; $i++, $day = $day->modify('+1 day')) {
				if ((int)$day->format('N') !== (int)$c['weekday'] || $day <= $after) continue;
				if ($c['frequency'] === 'biweekly' && $c['parity'] !== null && ((int)$day->format('W') % 2) !== (int)$c['parity']) continue;
				return $day->getTimestamp();
			}
			return $day->getTimestamp();
		case 'monthly':
			for ($i = 0; $i < 3; $i++) {
				$month = $after->modify('first day of this month')->modify('+' . $i . ' month');
				$dayNum = $c['monthday'] === 'last' ? (int)$month->format('t') : min((int)$c['monthday'], (int)$month->format('t'));
				$candidate = $at($month->setDate((int)$month->format('Y'), (int)$month->format('n'), $dayNum));
				if ($candidate > $after) return $candidate->getTimestamp();
			}
			break;
		case 'yearly':
			for ($i = 0; $i < 3; $i++) {
				$year = (int)$after->format('Y') + $i;
				$first = $after->setDate($year, (int)$c['month'], 1);
				$dayNum = $c['monthday'] === 'last' ? (int)$first->format('t') : min((int)$c['monthday'], (int)$first->format('t'));
				$candidate = $at($first->setDate($year, (int)$c['month'], $dayNum));
				if ($candidate > $after) return $candidate->getTimestamp();
			}
			break;
	}
	return $after->modify('+1 day')->getTimestamp();
}

# "Every week, Monday at 08:00"
function gsmVtxReportScheduleText($c) {
	global $wp_locale;
	$freq = gsmVtxReportFrequencies()[$c['frequency']];
	$weekday = $wp_locale->get_weekday((int)$c['weekday'] % 7);
	/* translators: %s: day of the month (number) */
	$day = $c['monthday'] === 'last' ? __('last day', 'gsm-ai-vortex-chatbox') : sprintf(__('day %s', 'gsm-ai-vortex-chatbox'), $c['monthday']);
	switch ($c['frequency']) {
		case 'daily':
			/* translators: 1: frequency (e.g. "Every day"), 2: time of day */
			return sprintf(__('%1$s at %2$s', 'gsm-ai-vortex-chatbox'), $freq, $c['time']);
		case 'weekly':
		case 'biweekly':
			/* translators: 1: frequency, 2: weekday or day of the month, 3: time of day */
			return sprintf(__('%1$s, %2$s at %3$s', 'gsm-ai-vortex-chatbox'), $freq, $weekday, $c['time']);
		case 'monthly':
			/* translators: 1: frequency, 2: weekday or day of the month, 3: time of day */
			return sprintf(__('%1$s, %2$s at %3$s', 'gsm-ai-vortex-chatbox'), $freq, $day, $c['time']);
		default:
			/* translators: 1: frequency, 2: month name, 3: day of the month, 4: time of day */
			return sprintf(__('%1$s, %2$s %3$s at %4$s', 'gsm-ai-vortex-chatbox'), $freq, $wp_locale->get_month($c['month']), $day, $c['time']);
	}
}

/**
 * Period of data for a report sent at $sendTs: ['start' => Y-m-d, 'end' => Y-m-d] (local dates, both included)
 * auto: day before / 7 or 14 days before / previous calendar month / previous calendar year
 * last: last N units ending yesterday or today; custom: N units before/after the sending day .. N units before/after
 */
function gsmVtxReportPeriod($c, $sendTs) {
	$send = (new DateTimeImmutable('@' . (int)$sendTs))->setTimezone(wp_timezone())->setTime(0, 0);
	$yesterday = $send->modify('-1 day');
	$shift = function (DateTimeImmutable $base, $n, $unit, $dir) { return $base->modify(($dir === 'after' ? '+' : '-') . (int)$n . ' ' . $unit); };
	if ($c['period'] === 'last') {
		$end = $c['last_end'] === 'today' ? $send : $yesterday;
		$start = $end->modify('-' . (int)$c['last_n'] . ' ' . $c['last_unit'])->modify('+1 day');
	} elseif ($c['period'] === 'custom') {
		$start = $shift($send, $c['from_n'], $c['from_unit'], $c['from_dir']);
		$end = $shift($send, $c['to_n'], $c['to_unit'], $c['to_dir']);
		if ($start > $end) [$start, $end] = [$end, $start];
	} else {
		switch ($c['frequency']) {
			case 'daily':		$start = $end = $yesterday; break;
			case 'weekly':		$start = $send->modify('-7 days'); $end = $yesterday; break;
			case 'biweekly':	$start = $send->modify('-14 days'); $end = $yesterday; break;
			case 'monthly':		$start = $send->modify('first day of previous month'); $end = $send->modify('last day of previous month'); break;
			default:			$start = $send->modify('first day of January last year'); $end = $send->modify('last day of December last year');
		}
	}
	return ['start' => $start->format('Y-m-d'), 'end' => $end->format('Y-m-d')];
}

# the period right before ("compared with the previous period"): previous calendar month / year for those reports,
# otherwise the same number of days (October is compared with September, not with Aug 31 - Sep 30)
function gsmVtxReportPreviousPeriod($period, $c = null) {
	$start = new DateTimeImmutable($period['start']);
	$end = new DateTimeImmutable($period['end']);
	$wholeMonth = $start->format('d') === '01' && $end->format('Y-m-d') === $end->modify('last day of this month')->format('Y-m-d');
	if ($wholeMonth && ($c === null || $c['period'] === 'auto')) {
		$months = ((int)$end->format('Y') - (int)$start->format('Y')) * 12 + (int)$end->format('n') - (int)$start->format('n') + 1;
		$prevStart = $start->modify('-' . $months . ' month');
		return ['start' => $prevStart->format('Y-m-d'), 'end' => $start->modify('-1 day')->format('Y-m-d')];
	}
	$days = (int)$start->diff(new DateTimeImmutable($period['end']))->days + 1;
	return ['start' => $start->modify('-' . $days . ' days')->format('Y-m-d'), 'end' => $start->modify('-1 day')->format('Y-m-d')];
}

function gsmVtxReportPeriodText($period) {
	$format = get_option('date_format');
	return $period['start'] === $period['end'] ? date_i18n($format, strtotime($period['start'])) : date_i18n($format, strtotime($period['start'])) . ' – ' . date_i18n($format, strtotime($period['end']));
}

# ---------- data + email ----------

/**
 * Everything one report shows: ['sections' => [key => data], 'period', 'previous']
 */
function gsmVtxReportBuild($c, $sendTs) {
	$period = gsmVtxReportPeriod($c, $sendTs);
	$previous = $c['compare'] ? gsmVtxReportPreviousPeriod($period, $c) : null;
	$on = array_flip($c['sections']);
	$out = ['period' => $period, 'previous' => $previous, 'sections' => []];
	$chat = gsmVtxChatTotals($period['start'], $period['end']);
	$chatPrev = $previous ? gsmVtxChatTotals($previous['start'], $previous['end']) : null;
	$woo = gsmVtxWooHasData();

	if (isset($on['chat'])) {
		$out['sections']['chat'] = [
			['label' => _x('Conversations', 'report email', 'gsm-ai-vortex-chatbox'), 'value' => $chat['sessions'], 'prev' => $chatPrev['sessions'] ?? null],
			['label' => _x('Questions answered', 'report email', 'gsm-ai-vortex-chatbox'), 'value' => $chat['questions'], 'prev' => $chatPrev['questions'] ?? null],
			['label' => _x('Asked for, not available', 'report email', 'gsm-ai-vortex-chatbox'), 'value' => $chat['not_found'], 'prev' => $chatPrev['not_found'] ?? null],
		];
		# feature "Inquiry to the seller" (2.77) - only when it is on or used in the period
		$inq = gsmVtxInquiryCounts($period['start'], $period['end'])['total'];
		if (gsmVtxInquiryEnabled() || $inq) $out['sections']['chat'][] = ['label' => _x('Inquiries to the seller', 'report email', 'gsm-ai-vortex-chatbox'), 'value' => $inq, 'prev' => $previous ? gsmVtxInquiryCounts($previous['start'], $previous['end'])['total'] : null];
		# feature "Site search uses the chat" (2.77) - only when it is on or was used in the period
		$fromSearch = gsmVtxSearchStartedCount($period['start'], $period['end']);
		if (gsmVtxSearchMode() !== 'off' || $fromSearch) $out['sections']['chat'][] = ['label' => _x('Started from site search', 'report email', 'gsm-ai-vortex-chatbox'), 'value' => $fromSearch, 'prev' => $previous ? gsmVtxSearchStartedCount($previous['start'], $previous['end']) : null];
	}
	if (isset($on['not_found'])) $out['sections']['not_found'] = gsmVtxRequestGroups($period['start'], $period['end'], 10);
	if (isset($on['pages'])) $out['sections']['pages'] = gsmVtxTopAskedPages($period['start'], $period['end'], 8);
	if ($woo && (isset($on['shop']) || isset($on['chat_sales']))) {
		$shop = gsmVtxShopOrderTotals($period['start'], $period['end']);
		$shopPrev = $previous ? gsmVtxShopOrderTotals($previous['start'], $previous['end']) : null;
		if (isset($on['shop'])) {
			$out['sections']['shop'] = [
				['label' => _x('Orders', 'report email', 'gsm-ai-vortex-chatbox'), 'value' => $shop['orders'], 'prev' => $shopPrev['orders'] ?? null],
				['label' => _x('Revenue', 'report email', 'gsm-ai-vortex-chatbox'), 'value' => $shop['revenue'], 'prev' => $shopPrev['revenue'] ?? null, 'money' => true],
			];
		}
		if (isset($on['chat_sales'])) {
			$assisted = gsmVtxAssistedOrders($period['start'], $period['end'], true);
			$assistedPrev = $previous ? gsmVtxAssistedOrders($previous['start'], $previous['end'], true) : null;
			$f = ['start' => $period['start'], 'end' => $period['end']];
			$sold = gsmVtxStatsChatItemsSold($f);
			$soldPrev = $previous ? gsmVtxStatsChatItemsSold(['start' => $previous['start'], 'end' => $previous['end']]) : null;
			$revenue = array_sum($assisted);
			# 3.1.27 (author: the reports must carry the new sales numbers too): products the chat recommended + conversion
			$shownNow = (int)gsmVtxStatsShownDaily($f)['total'];
			$shownPrev = $previous ? (int)gsmVtxStatsShownDaily(['start' => $previous['start'], 'end' => $previous['end']])['total'] : null;
			$conv = function ($c) { return $c && $c['sessions'] ? round(100 * $c['sale_sessions'] / $c['sessions'], 1) : 0; };
			$out['sections']['chat_sales'] = [
				['label' => _x('Products recommended by the chat', 'report email', 'gsm-ai-vortex-chatbox'), 'value' => $shownNow, 'prev' => $shownPrev],
				['label' => _x('Add to cart from the chat', 'report email', 'gsm-ai-vortex-chatbox'), 'value' => $chat['atc'], 'prev' => $chatPrev['atc'] ?? null],
				['label' => _x('Pieces sold via chat', 'report email', 'gsm-ai-vortex-chatbox'), 'value' => $sold['total'], 'prev' => $soldPrev['total'] ?? null],
				['label' => _x('Orders after a chat', 'report email', 'gsm-ai-vortex-chatbox'), 'value' => count($assisted), 'prev' => $assistedPrev !== null ? count($assistedPrev) : null],
				['label' => _x('Revenue after a chat', 'report email', 'gsm-ai-vortex-chatbox'), 'value' => $revenue, 'prev' => $assistedPrev !== null ? array_sum($assistedPrev) : null, 'money' => true],
				['label' => _x('Share of all revenue', 'report email', 'gsm-ai-vortex-chatbox'), 'value' => $shop['revenue'] > 0 ? round(100 * $revenue / $shop['revenue'], 1) : 0, 'percent' => true],
				['label' => _x('Conversations that ended in an order', 'report email', 'gsm-ai-vortex-chatbox'), 'value' => $conv($chat), 'prev' => $chatPrev ? $conv($chatPrev) : null, 'percent' => true],
			];
		}
	}
	if ($woo && isset($on['top_chat'])) $out['sections']['top_chat'] = gsmVtxTopProducts($period['start'], $period['end'], true, 10);
	if ($woo && isset($on['top_shop'])) $out['sections']['top_shop'] = gsmVtxTopProducts($period['start'], $period['end'], false, 10);
	if ($woo && isset($on['waitlist'])) $out['sections']['waitlist'] = gsmVtxWaitlistSummary($period['start'], $period['end'], 10);
	# 3.1.27 sales first (author: "a sales point"), then the shop, then the chat numbers and lists
	$order = array_flip(['chat_sales', 'top_chat', 'shop', 'top_shop', 'chat', 'not_found', 'pages', 'waitlist']);
	uksort($out['sections'], function ($a, $b) use ($order) { return ($order[$a] ?? 99) <=> ($order[$b] ?? 99); });
	return $out;
}

function gsmVtxReportNumber($item) {
	if (!empty($item['money'])) return gsmVtxMoney($item['value']);
	if (!empty($item['percent'])) return number_format_i18n($item['value'], 1) . '%';
	return number_format_i18n($item['value']);
}

# "+12%" / "−3" / "new" next to a number, compared with the previous period
function gsmVtxReportChange($item) {
	if (!isset($item['prev']) || $item['prev'] === null || !empty($item['percent'])) return null;
	$now = (float)$item['value']; $before = (float)$item['prev'];
	if ($now == $before) return ['text' => '±0', 'dir' => 0];
	if ($before == 0) return ['text' => _x('new', 'report email', 'gsm-ai-vortex-chatbox'), 'dir' => 1];
	$pct = round(100 * ($now - $before) / $before);
	return ['text' => ($pct > 0 ? '+' : '−') . number_format_i18n(abs($pct)) . '%', 'dir' => $pct > 0 ? 1 : -1];
}

# ---------- language of the email (author 2026-10-26: every part translatable through the .po / .mo files) ----------
# Texts of the email have the "report email" context - their translation never changes the (English) admin.

# language of a report's email: its own, otherwise the site language when translated, otherwise English
function gsmVtxReportLocale($c) {
	$locales = gsmVtxMailLocales();
	if (isset($locales[$c['lang'] ?? ''])) return $c['lang'];
	return gsmVtxLang(); // 2.98: the plugin language
}

# "October 5, 2026" / "5. oktobar 2026." - own month names (WordPress' own may be in another script, e.g. Cyrillic)
function gsmVtxReportEmailDate($ymd) {
	$months = [1 => _x('January', 'report email', 'gsm-ai-vortex-chatbox'), _x('February', 'report email', 'gsm-ai-vortex-chatbox'), _x('March', 'report email', 'gsm-ai-vortex-chatbox'), _x('April', 'report email', 'gsm-ai-vortex-chatbox'), _x('May', 'report email', 'gsm-ai-vortex-chatbox'), _x('June', 'report email', 'gsm-ai-vortex-chatbox'), _x('July', 'report email', 'gsm-ai-vortex-chatbox'), _x('August', 'report email', 'gsm-ai-vortex-chatbox'), _x('September', 'report email', 'gsm-ai-vortex-chatbox'), _x('October', 'report email', 'gsm-ai-vortex-chatbox'), _x('November', 'report email', 'gsm-ai-vortex-chatbox'), _x('December', 'report email', 'gsm-ai-vortex-chatbox')];
	$ts = strtotime($ymd);
	/* translators: report email date: %1$s month, %2$s day, %3$s year */
	return sprintf(_x('%1$s %2$s, %3$s', 'report email date', 'gsm-ai-vortex-chatbox'), $months[(int)gmdate('n', $ts)], gmdate('j', $ts), gmdate('Y', $ts));
}

function gsmVtxReportEmailPeriod($period) {
	return $period['start'] === $period['end'] ? gsmVtxReportEmailDate($period['start']) : gsmVtxReportEmailDate($period['start']) . ' – ' . gsmVtxReportEmailDate($period['end']);
}

# "Every week, Monday at 08:00" in the email language
function gsmVtxReportEmailSchedule($c) {
	$freq = ['daily' => _x('Every day', 'report email', 'gsm-ai-vortex-chatbox'), 'weekly' => _x('Every week', 'report email', 'gsm-ai-vortex-chatbox'), 'biweekly' => _x('Every 2 weeks', 'report email', 'gsm-ai-vortex-chatbox'), 'monthly' => _x('Every month', 'report email', 'gsm-ai-vortex-chatbox'), 'yearly' => _x('Every year', 'report email', 'gsm-ai-vortex-chatbox')][$c['frequency']];
	$weekdays = [1 => _x('Monday', 'report email', 'gsm-ai-vortex-chatbox'), _x('Tuesday', 'report email', 'gsm-ai-vortex-chatbox'), _x('Wednesday', 'report email', 'gsm-ai-vortex-chatbox'), _x('Thursday', 'report email', 'gsm-ai-vortex-chatbox'), _x('Friday', 'report email', 'gsm-ai-vortex-chatbox'), _x('Saturday', 'report email', 'gsm-ai-vortex-chatbox'), _x('Sunday', 'report email', 'gsm-ai-vortex-chatbox')];
	/* translators: %s: day of the month (number) */
	$day = $c['monthday'] === 'last' ? _x('last day', 'report email', 'gsm-ai-vortex-chatbox') : sprintf(_x('day %s', 'report email', 'gsm-ai-vortex-chatbox'), $c['monthday']);
	switch ($c['frequency']) {
		case 'daily':
			/* translators: 1: frequency (e.g. "Every day"), 2: time of day */
			return sprintf(_x('%1$s at %2$s', 'report email', 'gsm-ai-vortex-chatbox'), $freq, $c['time']);
		case 'weekly':
		case 'biweekly':
			/* translators: 1: frequency, 2: weekday or day of the month, 3: time of day */
			return sprintf(_x('%1$s, %2$s at %3$s', 'report email', 'gsm-ai-vortex-chatbox'), $freq, $weekdays[(int)$c['weekday']] ?? '', $c['time']);
		case 'monthly':
			/* translators: 1: frequency, 2: weekday or day of the month, 3: time of day */
			return sprintf(_x('%1$s, %2$s at %3$s', 'report email', 'gsm-ai-vortex-chatbox'), $freq, $day, $c['time']);
		default:
			/* translators: 1: frequency, 2: month name, 3: day of the month, 4: time of day */
			return sprintf(_x('%1$s, %2$s %3$s at %4$s', 'report email', 'gsm-ai-vortex-chatbox'), $freq, gsmVtxReportEmailMonth($c['month']), $day, $c['time']);
	}
}

function gsmVtxReportEmailMonth($month) {
	return trim(preg_replace('/[\d.,]+/', '', gsmVtxReportEmailDate(sprintf('2026-%02d-01', (int)$month))));
}

function gsmVtxReportEmailTitles() {
	return [
		'chat'			=> _x('Chat in numbers', 'report email', 'gsm-ai-vortex-chatbox'),
		'not_found'		=> _x('Asked for, but not available', 'report email', 'gsm-ai-vortex-chatbox'),
		'pages'			=> _x('Pages with the most questions', 'report email', 'gsm-ai-vortex-chatbox'),
		'shop'			=> _x('Shop sales', 'report email', 'gsm-ai-vortex-chatbox'),
		'chat_sales'	=> _x('Sales with the chat', 'report email', 'gsm-ai-vortex-chatbox'),
		'top_chat'		=> _x('Bought via the chat', 'report email', 'gsm-ai-vortex-chatbox'),
		'top_shop'		=> _x('Best sellers in the shop', 'report email', 'gsm-ai-vortex-chatbox'),
		'waitlist'		=> _x('Waiting list', 'report email', 'gsm-ai-vortex-chatbox'),
	];
}

function gsmVtxReportEmailReason($group) {
	arsort($group['reasons']);
	$reasons = ['not_sold' => _x('Not in the offer', 'report email', 'gsm-ai-vortex-chatbox'), 'out_of_stock' => _x('Out of stock', 'report email', 'gsm-ai-vortex-chatbox'), 'price' => _x('Nothing in that price range', 'report email', 'gsm-ai-vortex-chatbox'), 'no_info' => _x('No such information on the site', 'report email', 'gsm-ai-vortex-chatbox')];
	return $reasons[array_key_first($group['reasons'])] ?? '';
}

/**
 * Email colors from the admin theme (author 2026-10-26: the chosen theme also in the email). Mail clients do not
 * understand CSS variables, so every theme has its colors here (same values as assets/css/admin-space.css).
 * Mode: dark -> dark email; light and auto -> light email (a mail client cannot tell the reader's setting).
 */
function gsmVtxReportPalette($userId) {
	$choice = gsmVtxAdminThemeChoice($userId);
	return gsmVtxMailPalette($choice['theme'], $choice['mode']);
}

# look of one email (2.80, author: a theme per email - customers must not get the admin's space look by accident)
# '' = follow the admin theme (as before), 'shop:light' = white with the chat color, '<theme>:<light|dark>'
function gsmVtxMailThemeChoices() {
	$out = ['' => __('Same as the admin theme (Theme button)', 'gsm-ai-vortex-chatbox'), 'shop:light' => __('Shop colors - white with the chat color', 'gsm-ai-vortex-chatbox')];
	foreach (gsmVtxAdminThemes() as $id => $theme) {
		/* translators: %s: admin theme name */
		$out[$id . ':light'] = sprintf(__('%s - light', 'gsm-ai-vortex-chatbox'), $theme['label']);
		/* translators: %s: admin theme name */
		$out[$id . ':dark'] = sprintf(__('%s - dark', 'gsm-ai-vortex-chatbox'), $theme['label']);
	}
	return $out;
}
function gsmVtxMailThemeSanitize($value) {
	$value = sanitize_text_field((string)$value);
	return isset(gsmVtxMailThemeChoices()[$value]) ? $value : '';
}
# [theme, mode] of a saved choice; null = follow the admin theme
function gsmVtxMailThemeParse($value) {
	if ((string)$value === '' || !isset(gsmVtxMailThemeChoices()[$value])) return null;
	return explode(':', $value, 2);
}

# email colors of an admin theme ($mode dark / light; auto = light) - also the inquiry email (2.78); 'shop' = chat color
function gsmVtxMailPalette($theme, $mode) {
	if ($theme === 'shop') {
		$color = sanitize_hex_color(get_option('gsmVtxPrimaryColor', '#1a73e8')) ?: '#1a73e8';
		if (strlen($color) === 4) $color = '#' . $color[1] . $color[1] . $color[2] . $color[2] . $color[3] . $color[3]; // #abc -> #aabbcc
		return gsmVtxMailPaletteLight(strtolower($color), null, '#f6f7f9', '#eceef2');
	}
	$choice = ['theme' => isset(gsmVtxAdminThemes()[$theme]) ? $theme : 'space', 'mode' => $mode];
	$dark = [ // a1, a2, bg top, bg bottom, panel, text, muted
		'space'		=> ['#4fd1ff', '#9b7bff', '#0a1024', '#060914', '#0f1730', '#e8eefc', '#9aa8c7'],
		'mars'		=> ['#ff8a3d', '#ff4d6d', '#1c0c07', '#0c0504', '#2a120c', '#fdeee6', '#d2a99a'],
		'aurora'	=> ['#34d399', '#c084fc', '#04161a', '#020a0d', '#0a2428', '#e6fbf5', '#9cc7bd'],
		'synthwave'	=> ['#ff4fd8', '#ffc83d', '#1a0b30', '#0b0519', '#26103d', '#fbeaff', '#c8a6d8'],
		'terminal'	=> ['#4ade80', '#a3e635', '#03110a', '#000502', '#06200f', '#d7ffe4', '#8ccba2'],
		'terran'	=> ['#60a5ff', '#a884ff', '#1d2433', '#0d111a', '#262e40', '#eef2fa', '#a7b2c8'],
	];
	$light = [ // a1, a2, bg top, bg bottom (light accents are darker - readable on white)
		'space'		=> ['#0284c7', '#6d28d9', '#f7f9ff', '#e9eefb'],
		'mars'		=> ['#c2410c', '#be123c', '#fff8f3', '#fde9dc'],
		'aurora'	=> ['#047857', '#7e22ce', '#f3fcf8', '#e3f4ee'],
		'synthwave'	=> ['#be188d', '#b45309', '#fdf4ff', '#f6e3fb'],
		'terminal'	=> ['#15803d', '#4d7c0f', '#f4fbf6', '#e4f3e8'],
		'terran'	=> ['#2563eb', '#6d28d9', '#eef2f8', '#dde4f0'],
	];
	# solid mix of two hex colors (mail clients: no rgba on borders / backgrounds everywhere)
	$mix = function ($hex, $over, $amount) {
		$a = sscanf($hex, '#%02x%02x%02x'); $b = sscanf($over, '#%02x%02x%02x');
		return sprintf('#%02x%02x%02x', ...array_map(function ($x, $y) use ($amount) { return (int)round($y + ($x - $y) * $amount); }, $a, $b));
	};
	if ($choice['mode'] === 'dark') {
		[$a1, $a2, $top, $bottom, $panel, $text, $muted] = $dark[$choice['theme']];
		return [
			'outer' => $bottom, 'body' => $panel, 'head' => $top, 'headImage' => 'background-image:linear-gradient(135deg,' . $top . ',' . $mix($a2, $top, .28) . ');',
			'headText' => $text, 'headMuted' => $a1, 'text' => $text, 'muted' => $muted, 'faint' => $mix($muted, $panel, .7),
			'tile' => $mix($a1, $panel, .07), 'line' => $mix($a1, $panel, .22), 'accent' => $a1, 'accent2' => $a2, 'onAccent' => $bottom,
			'ok' => '#34d399', 'bad' => '#f87171',
		];
	}
	[$a1, $a2, $top, $bottom] = $light[$choice['theme']];
	return gsmVtxMailPaletteLight($a1, $a2, $top, $bottom);
}

function gsmVtxMailPaletteLight($a1, $a2, $top, $bottom) {
	$mix = function ($hex, $over, $amount) {
		$a = sscanf($hex, '#%02x%02x%02x'); $b = sscanf($over, '#%02x%02x%02x');
		return sprintf('#%02x%02x%02x', ...array_map(function ($x, $y) use ($amount) { return (int)round($y + ($x - $y) * $amount); }, $a, $b));
	};
	if ($a2 === null) $a2 = $mix($a1, '#000000', .72); // one shop color -> a darker second one
	return [
		'outer' => $bottom, 'body' => '#ffffff', 'head' => $a1, 'headImage' => 'background-image:linear-gradient(135deg,' . $a1 . ',' . $a2 . ');',
		'headText' => '#ffffff', 'headMuted' => $mix('#ffffff', $a1, .75), 'text' => '#0f172a', 'muted' => '#475569', 'faint' => '#94a3b8',
		'tile' => $mix($a1, '#ffffff', .05), 'line' => $mix($a1, '#ffffff', .2), 'accent' => $a1, 'accent2' => $a2, 'onAccent' => '#ffffff',
		'ok' => '#059669', 'bad' => '#dc2626',
	];
}

/**
 * The email (HTML for mail clients: tables, inline styles, light colors). $report = WP_Post, $data = gsmVtxReportBuild()
 */
function gsmVtxReportHtml($report, $c, $data, $palette = null) {
	$site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
	# the report's own look (2.80), else the admin theme of the report's author
	$own = gsmVtxMailThemeParse($c['theme'] ?? '');
	$p = $palette ?: ($own ? gsmVtxMailPalette($own[0], $own[1]) : gsmVtxReportPalette((int)$report->post_author));
	$e = 'esc_html';
	$titles = gsmVtxReportEmailTitles();
	$cell = 'font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;';
	$h = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>' . $e($report->post_title) . '</title></head>';
	$h .= '<body style="margin:0;padding:0;background:' . $p['outer'] . ';"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:' . $p['outer'] . ';"><tr><td align="center" style="padding:24px 12px;">';
	$h .= '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background:' . $p['body'] . ';border:1px solid ' . $p['line'] . ';border-radius:14px;overflow:hidden;' . $cell . '">';
	# header
	$h .= '<tr><td style="background:' . $p['head'] . ';' . $p['headImage'] . 'padding:26px 28px;color:' . $p['headText'] . ';' . $cell . '">';
	$h .= '<div style="font-size:12px;letter-spacing:.08em;text-transform:uppercase;color:' . $p['headMuted'] . ';font-weight:600;">' . $e($site) . ' · GSM Vortex</div>';
	$h .= '<div style="font-size:22px;font-weight:800;margin-top:6px;line-height:1.25;">' . $e($report->post_title) . '</div>';
	$h .= '<div style="font-size:14px;color:' . $p['headText'] . ';opacity:.85;margin-top:6px;">' . $e(gsmVtxReportEmailPeriod($data['period']));
	/* translators: %s: previous period (dates) */
	if ($data['previous']) $h .= ' <span style="color:' . $p['headMuted'] . ';">· ' . $e(sprintf(_x('compared with %s', 'report email', 'gsm-ai-vortex-chatbox'), gsmVtxReportEmailPeriod($data['previous']))) . '</span>';
	$h .= '</div></td></tr>';

	$tiles = function ($items) use ($e, $cell, $p) {
		$out = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>';
		foreach (array_values($items) as $i => $item) {
			if ($i && $i % 3 === 0) $out .= '</tr><tr>';
			$change = gsmVtxReportChange($item);
			$color = $change ? ($change['dir'] > 0 ? $p['ok'] : ($change['dir'] < 0 ? $p['bad'] : $p['muted'])) : $p['muted'];
			$out .= '<td width="33%" valign="top" style="padding:6px;"><div style="background:' . $p['tile'] . ';border:1px solid ' . $p['line'] . ';border-radius:10px;padding:12px 14px;' . $cell . '">';
			$out .= '<div style="font-size:12px;color:' . $p['muted'] . ';font-weight:600;">' . $e($item['label']) . '</div>';
			$out .= '<div style="font-size:22px;font-weight:800;color:' . $p['text'] . ';margin-top:4px;white-space:nowrap;">' . $e(gsmVtxReportNumber($item)) . '</div>';
			if ($change) $out .= '<div style="font-size:12px;font-weight:700;color:' . $color . ';margin-top:2px;">' . $e($change['text']) . '</div>';
			$out .= '</div></td>';
		}
		return $out . '</tr></table>';
	};
	$list = function ($rows) use ($e, $cell, $p) {
		if (!$rows) return '<p style="margin:4px 0 0;color:' . $p['muted'] . ';font-size:14px;' . $cell . '">' . $e(_x('Nothing in this period.', 'report email', 'gsm-ai-vortex-chatbox')) . '</p>';
		$out = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;' . $cell . '">';
		foreach ($rows as $i => $row) {
			$out .= '<tr><td style="padding:9px 0;border-top:' . ($i ? '1px solid ' . $p['line'] . '' : '0') . ';color:' . $p['faint'] . ';width:24px;font-size:12px;" valign="top">' . ($i + 1) . '</td>';
			$out .= '<td style="padding:9px 8px 9px 0;border-top:' . ($i ? '1px solid ' . $p['line'] . '' : '0') . ';color:' . $p['text'] . ';">' . $row['main'] . '</td>';
			$out .= '<td align="right" style="padding:9px 0;border-top:' . ($i ? '1px solid ' . $p['line'] . '' : '0') . ';color:' . $p['muted'] . ';white-space:nowrap;font-size:13px;" valign="top">' . $e($row['side']) . '</td></tr>';
		}
		return $out . '</table>';
	};
	$link = function ($name, $url) use ($e, $p) { return $url ? '<a href="' . esc_url($url) . '" style="color:' . $p['text'] . ';font-weight:600;text-decoration:none;">' . $e($name) . '</a>' : '<strong>' . $e($name) . '</strong>'; };

	foreach ($data['sections'] as $key => $section) {
		$h .= '<tr><td style="padding:22px 22px 4px;"><div style="font-size:16px;font-weight:800;color:' . $p['text'] . ';padding:0 6px;' . $cell . '"><span style="display:inline-block;width:4px;height:16px;background:' . $p['accent2'] . ';border-radius:2px;vertical-align:-2px;margin-right:8px;"></span>' . $e($titles[$key] ?? $key) . '</div></td></tr>';
		$h .= '<tr><td style="padding:8px 22px 4px;">';
		if (in_array($key, ['chat', 'shop', 'chat_sales'], true)) {
			$h .= $tiles($section);
		} elseif ($key === 'not_found') {
			$h .= '<div style="padding:0 6px;">' . $list(array_map(function ($g) use ($e, $p) {
				$more = count($g['examples']) > 1 ? ' <span style="color:' . $p['muted'] . ';">· ' . $e(implode(' · ', array_slice($g['examples'], 1))) . '</span>' : '';
				/* translators: %s: how many times it was asked */
				return ['main' => '<strong>' . $e($g['example']) . '</strong>' . $more . '<div style="font-size:12px;color:' . $p['muted'] . ';">' . $e(gsmVtxReportEmailReason($g)) . '</div>', 'side' => sprintf(_nx('%s time', '%s times', $g['count'], 'report email', 'gsm-ai-vortex-chatbox'), number_format_i18n($g['count']))];
			}, $section)) . '</div>';
		} elseif ($key === 'waitlist') {
			$h .= '<div style="padding:0 6px;">' . $list(array_map(function ($w) use ($link, $e, $p) {
				$meta = [];
				/* translators: %s: how long the oldest customer has been waiting */
				if ($w['waiting']) $meta[] = sprintf(_x('waiting for %s', 'report email', 'gsm-ai-vortex-chatbox'), gsmVtxWaitlistAge($w['oldest']));
				/* translators: %s: number of notified customers */
				if ($w['notified']) $meta[] = sprintf(_nx('%s notified', '%s notified', $w['notified'], 'report email', 'gsm-ai-vortex-chatbox'), number_format_i18n($w['notified']));
				/* translators: %s: number of customers who bought after the email */
				if ($w['bought']) $meta[] = sprintf(_nx('%s bought after the email', '%s bought after the email', $w['bought'], 'report email', 'gsm-ai-vortex-chatbox'), number_format_i18n($w['bought']));
				/* translators: %s: number of waiting customers */
				return ['main' => $link($w['name'], $w['url']) . ($meta ? '<div style="font-size:12px;color:' . $p['muted'] . ';">' . $e(implode(' · ', $meta)) . '</div>' : ''), 'side' => sprintf(_nx('%s waiting', '%s waiting', $w['waiting'], 'report email', 'gsm-ai-vortex-chatbox'), number_format_i18n($w['waiting']))];
			}, $section)) . '</div>';
		} elseif ($key === 'pages') {
			$h .= '<div style="padding:0 6px;">' . $list(array_map(function ($p) use ($link) {
				/* translators: %s: number of questions */
				return ['main' => $link($p['name'], $p['url']), 'side' => sprintf(_nx('%s question', '%s questions', $p['count'], 'report email', 'gsm-ai-vortex-chatbox'), number_format_i18n($p['count']))];
			}, $section)) . '</div>';
		} else {
			$h .= '<div style="padding:0 6px;">' . $list(array_map(function ($p) use ($link) {
				/* translators: %s: number of pieces sold */
				return ['main' => $link($p['name'], $p['url']), 'side' => sprintf(_nx('%s pc', '%s pcs', $p['qty'], 'report email', 'gsm-ai-vortex-chatbox'), number_format_i18n($p['qty'])) . ' · ' . gsmVtxMoney($p['total'])];
			}, $section)) . '</div>';
		}
		$h .= '</td></tr>';
	}
	if (!$data['sections']) $h .= '<tr><td style="padding:24px 28px;color:' . $p['muted'] . ';font-size:14px;' . $cell . '">' . $e(_x('No parts are chosen for this report.', 'report email', 'gsm-ai-vortex-chatbox')) . '</td></tr>';

	# footer
	$h .= '<tr><td style="padding:22px 28px 26px;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>';
	$h .= '<td style="' . $cell . '"><a href="' . esc_url(admin_url('admin.php?page=gsm-vtx-statistics&start_date=' . $data['period']['start'] . '&end_date=' . $data['period']['end'])) . '" style="display:inline-block;background:' . $p['accent'] . ';color:' . $p['onAccent'] . ';text-decoration:none;font-weight:700;font-size:14px;padding:11px 18px;border-radius:9px;">' . $e(_x('Open statistics', 'report email', 'gsm-ai-vortex-chatbox')) . '</a></td>';
	$h .= '</tr></table>';
	/* translators: %s: report schedule (e.g. "Every week, Monday at 08:00") */
	$h .= '<p style="margin:18px 0 0;font-size:12px;color:' . $p['faint'] . ';line-height:1.5;' . $cell . '">' . $e(sprintf(_x('%1$s · sent by GSM Vortex.', 'report email', 'gsm-ai-vortex-chatbox'), gsmVtxReportEmailSchedule($c)))
		. ' <a href="' . esc_url(admin_url('post.php?post=' . (int)$report->ID . '&action=edit')) . '" style="color:' . $p['muted'] . ';">' . $e(_x('Change or stop this report', 'report email', 'gsm-ai-vortex-chatbox')) . '</a></p>';
	$h .= '</td></tr></table></td></tr></table></body></html>';
	return $h;
}

# runs $fn in the email language (switch_to_locale also loads the plugin translation)
function gsmVtxReportInLanguage($locale, callable $fn) {
	return gsmVtxInLocale($locale, $fn); // 2.98: always reloads the plugin translation (plugin language vs. site language)
}

/**
 * Builds and sends one report in its email language. $to = null -> its recipients. Returns true / error text.
 */
function gsmVtxReportSend($report, $to = null, $sendTs = null) {
	$report = get_post($report);
	if (!$report || $report->post_type !== GSM_VTX_REPORT_TYPE) return __('no report', 'gsm-ai-vortex-chatbox');
	$c = gsmVtxReportConfig($report->ID);
	$to = $to ?? $c['recipients'];
	if ($to === '') return __('No recipients.', 'gsm-ai-vortex-chatbox');
	return gsmVtxReportInLanguage(gsmVtxReportLocale($c), function () use ($report, $c, $to, $sendTs) {
		$data = gsmVtxReportBuild($c, $sendTs ?? time());
		$subject = sprintf('%s · %s', $report->post_title, gsmVtxReportEmailPeriod($data['period']));
		$sent = wp_mail(array_map('trim', explode(',', $to)), wp_specialchars_decode($subject, ENT_QUOTES), gsmVtxReportHtml($report, $c, $data), ['Content-Type: text/html; charset=UTF-8']);
		return $sent ? true : __('The email could not be sent (wp_mail failed).', 'gsm-ai-vortex-chatbox');
	});
}

# ---------- sending on schedule ----------

add_filter('cron_schedules', function ($schedules) {
	$schedules['gsm_vtx_10min'] = ['interval' => 600, 'display' => __('Every 10 minutes (GSM Vortex reports)', 'gsm-ai-vortex-chatbox')];
	return $schedules;
});

add_action('init', function () {
	if (!wp_next_scheduled('gsm_vtx_reports_tick')) wp_schedule_event(time() + 60, 'gsm_vtx_10min', 'gsm_vtx_reports_tick');
});

add_action('gsm_vtx_reports_tick', 'gsmVtxReportsTick');
# $onlyIds: only these reports (tests - the shop's own reports are never touched)
function gsmVtxReportsTick($now = null, $onlyIds = null) {
	$now = $now ?? time();
	$due = get_posts([
		# no query cache: a meta change does not invalidate it, the same second would return an already sent report
		# suppress_filters: the cron must see every due report, whatever other plugins add to queries
		'post_type' => GSM_VTX_REPORT_TYPE, 'post_status' => 'publish', 'numberposts' => 20, 'fields' => 'ids', 'cache_results' => false, 'suppress_filters' => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- see above
		'post__in' => $onlyIds ? array_map('intval', (array)$onlyIds) : [],
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- only the few report posts of this plugin, every 10 minutes
		'meta_query' => [['key' => '_gsm_vtx_next_run', 'value' => $now, 'compare' => '<=', 'type' => 'NUMERIC']],
	]);
	$done = [];
	foreach ($due as $id) {
		# one sender at a time (two cron runs at once must not send twice); due time read again right before sending
		if (get_transient('gsm_vtx_report_lock_' . $id)) continue;
		$slot = (int)get_post_meta($id, '_gsm_vtx_next_run', true);
		if (!$slot || $slot > $now) continue;
		set_transient('gsm_vtx_report_lock_' . $id, 1, 5 * MINUTE_IN_SECONDS);
		$c = gsmVtxReportConfig($id);
		$result = gsmVtxReportSend($id, null, $slot);
		update_post_meta($id, '_gsm_vtx_last_sent', $now);
		update_post_meta($id, '_gsm_vtx_last_result', $result === true ? 'ok' : (string)$result);
		update_post_meta($id, '_gsm_vtx_next_run', gsmVtxReportNextRun($c, max($now, $slot)));
		delete_transient('gsm_vtx_report_lock_' . $id);
		$done[$id] = $result;
	}
	return $done;
}

# ---------- edit screen ----------

add_action('add_meta_boxes_' . GSM_VTX_REPORT_TYPE, function () {
	add_meta_box('gsm-vtx-report-settings', __('Report settings', 'gsm-ai-vortex-chatbox'), 'gsmVtxReportSettingsBox', GSM_VTX_REPORT_TYPE, 'normal', 'high');
	add_meta_box('gsm-vtx-report-send', __('Sending', 'gsm-ai-vortex-chatbox'), 'gsmVtxReportSendBox', GSM_VTX_REPORT_TYPE, 'side', 'high');
});

function gsmVtxReportSettingsBox($post) {
	global $wp_locale;
	$isNew = ($post->post_status === 'auto-draft');
	$c = gsmVtxReportConfig($post->ID);
	$f = function ($name) { return 'gsm_vtx_report[' . $name . ']'; };
	$units = gsmVtxReportUnits();
	$unitSelect = function ($name, $value) use ($f, $units) {
		$out = '<select name="' . esc_attr($f($name)) . '">';
		foreach ($units as $k => $label) $out .= '<option value="' . esc_attr($k) . '"' . selected($value, $k, false) . '>' . esc_html($label) . '</option>';
		return $out . '</select>';
	};
	$dirSelect = function ($name, $value) use ($f) {
		return '<select name="' . esc_attr($f($name)) . '"><option value="before"' . selected($value, 'before', false) . '>' . esc_html__('before', 'gsm-ai-vortex-chatbox') . '</option><option value="after"' . selected($value, 'after', false) . '>' . esc_html__('after', 'gsm-ai-vortex-chatbox') . '</option></select>';
	};
	# tags the two select builders above output
	$selectKses = ['select' => ['name' => true], 'option' => ['value' => true, 'selected' => true]];
	wp_nonce_field('gsm_vtx_report_save', 'gsm_vtx_report_nonce');
	?>
	<div class="gsm-vtx-report-layout">
	<div class="gsm-vtx-report-form" data-new="<?php echo esc_attr($isNew ? '1' : '0'); ?>">
		<?php if ($isNew): ?>
			<div class="gsm-vtx-rf-presets">
				<p><strong><?php esc_html_e('Start from a ready report', 'gsm-ai-vortex-chatbox'); ?></strong> <?php esc_html_e('(you can change everything below):', 'gsm-ai-vortex-chatbox'); ?></p>
				<button type="button" class="button" data-preset="weekly"><?php esc_html_e('Weekly summary', 'gsm-ai-vortex-chatbox'); ?></button>
				<button type="button" class="button" data-preset="daily"><?php esc_html_e('Short daily report', 'gsm-ai-vortex-chatbox'); ?></button>
				<button type="button" class="button" data-preset="monthly"><?php esc_html_e('Monthly overview', 'gsm-ai-vortex-chatbox'); ?></button>
			</div>
		<?php endif; ?>

		<fieldset class="gsm-vtx-rf-group">
			<legend><span>1</span><?php esc_html_e('Who gets it', 'gsm-ai-vortex-chatbox'); ?></legend>
			<label for="gsm-vtx-rf-recipients"><?php esc_html_e('Email addresses (comma between them)', 'gsm-ai-vortex-chatbox'); ?></label>
			<input type="text" id="gsm-vtx-rf-recipients" class="large-text" name="<?php echo esc_attr($f('recipients')); ?>" value="<?php echo esc_attr($c['recipients']); ?>">
			<p class="description"><?php echo esc_html(sprintf(/* translators: %s: default recipient email address */ __('Default: %s (where the shop\'s new-order emails go).', 'gsm-ai-vortex-chatbox'), gsmVtxReportDefaultRecipient())); ?></p>
			<label for="gsm-vtx-rf-lang"><?php esc_html_e('Email language', 'gsm-ai-vortex-chatbox'); ?></label>
			<select id="gsm-vtx-rf-lang" name="<?php echo esc_attr($f('lang')); ?>">
				<?php foreach (gsmVtxMailLocales() as $locale => $name): ?>
					<option value="<?php echo esc_attr($locale); ?>" <?php selected(gsmVtxReportLocale($c), $locale); ?>><?php echo esc_html($name); ?></option>
				<?php endforeach; ?>
			</select>
			<p class="description"><?php esc_html_e('Every text of the email, dates included. Translations are in the plugin\'s languages folder (.po / .mo, e.g. with Loco Translate) - a new translation shows up here by itself.', 'gsm-ai-vortex-chatbox'); ?></p>
			<label for="gsm-vtx-rf-theme"><?php esc_html_e('Email look', 'gsm-ai-vortex-chatbox'); ?></label>
			<select id="gsm-vtx-rf-theme" name="<?php echo esc_attr($f('theme')); ?>">
				<?php foreach (gsmVtxMailThemeChoices() as $value => $label): ?>
					<option value="<?php echo esc_attr($value); ?>" <?php selected($c['theme'] ?? '', $value); ?>><?php echo esc_html($label); ?></option>
				<?php endforeach; ?>
			</select>
		</fieldset>

		<fieldset class="gsm-vtx-rf-group">
			<legend><span>2</span><?php esc_html_e('When it is sent', 'gsm-ai-vortex-chatbox'); ?></legend>
			<div class="gsm-vtx-rf-row">
				<select name="<?php echo esc_attr($f('frequency')); ?>" class="gsm-vtx-rf-frequency">
					<?php foreach (gsmVtxReportFrequencies() as $k => $label): ?><option value="<?php echo esc_attr($k); ?>" <?php selected($c['frequency'], $k); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?>
				</select>
				<span class="gsm-vtx-rf-when" data-for="weekly biweekly"><?php esc_html_e('on', 'gsm-ai-vortex-chatbox'); ?>
					<select name="<?php echo esc_attr($f('weekday')); ?>"><?php for ($d = 1; $d <= 7; $d++): ?><option value="<?php echo (int)$d; ?>" <?php selected($c['weekday'], $d); ?>><?php echo esc_html($wp_locale->get_weekday($d % 7)); ?></option><?php endfor; ?></select>
				</span>
				<span class="gsm-vtx-rf-when" data-for="yearly"><?php esc_html_e('in', 'gsm-ai-vortex-chatbox'); ?>
					<select name="<?php echo esc_attr($f('month')); ?>"><?php for ($m = 1; $m <= 12; $m++): ?><option value="<?php echo (int)$m; ?>" <?php selected($c['month'], $m); ?>><?php echo esc_html($wp_locale->get_month($m)); ?></option><?php endfor; ?></select>
				</span>
				<span class="gsm-vtx-rf-when" data-for="monthly yearly"><?php esc_html_e('on day', 'gsm-ai-vortex-chatbox'); ?>
					<select name="<?php echo esc_attr($f('monthday')); ?>"><?php for ($d = 1; $d <= 28; $d++): ?><option value="<?php echo (int)$d; ?>" <?php selected($c['monthday'], (string)$d); ?>><?php echo (int)$d; ?>.</option><?php endfor; ?><option value="last" <?php selected($c['monthday'], 'last'); ?>><?php esc_html_e('last day', 'gsm-ai-vortex-chatbox'); ?></option></select>
				</span>
				<span><?php esc_html_e('at', 'gsm-ai-vortex-chatbox'); ?> <input type="time" name="<?php echo esc_attr($f('time')); ?>" value="<?php echo esc_attr($c['time']); ?>" step="300"></span>
			</div>
			<p class="description"><?php echo esc_html(sprintf(/* translators: %s: site time zone */ __('Site time (%s). The email leaves within about 10 minutes of this time.', 'gsm-ai-vortex-chatbox'), wp_timezone_string())); ?></p>
		</fieldset>

		<fieldset class="gsm-vtx-rf-group">
			<legend><span>3</span><?php esc_html_e('Which period of data', 'gsm-ai-vortex-chatbox'); ?></legend>
			<label class="gsm-vtx-rf-choice"><input type="radio" name="<?php echo esc_attr($f('period')); ?>" value="auto" <?php checked($c['period'], 'auto'); ?>>
				<span><strong><?php esc_html_e('Since the last report', 'gsm-ai-vortex-chatbox'); ?></strong> <em><?php esc_html_e('recommended', 'gsm-ai-vortex-chatbox'); ?></em><br><small><?php esc_html_e('Every day = yesterday · every week = the last 7 days · every 2 weeks = the last 14 days · every month = the previous month · every year = the previous year.', 'gsm-ai-vortex-chatbox'); ?></small></span></label>
			<label class="gsm-vtx-rf-choice"><input type="radio" name="<?php echo esc_attr($f('period')); ?>" value="last" <?php checked($c['period'], 'last'); ?>>
				<span><strong><?php esc_html_e('The last', 'gsm-ai-vortex-chatbox'); ?></strong>
					<input type="number" min="1" max="999" name="<?php echo esc_attr($f('last_n')); ?>" value="<?php echo (int)$c['last_n']; ?>" class="small-text"> <?php echo wp_kses($unitSelect('last_unit', $c['last_unit']), $selectKses); ?>
					<?php esc_html_e('ending', 'gsm-ai-vortex-chatbox'); ?> <select name="<?php echo esc_attr($f('last_end')); ?>"><option value="yesterday" <?php selected($c['last_end'], 'yesterday'); ?>><?php esc_html_e('yesterday (full days)', 'gsm-ai-vortex-chatbox'); ?></option><option value="today" <?php selected($c['last_end'], 'today'); ?>><?php esc_html_e('today, up to sending', 'gsm-ai-vortex-chatbox'); ?></option></select></span></label>
			<label class="gsm-vtx-rf-choice"><input type="radio" name="<?php echo esc_attr($f('period')); ?>" value="custom" <?php checked($c['period'], 'custom'); ?>>
				<span><strong><?php esc_html_e('From', 'gsm-ai-vortex-chatbox'); ?></strong>
					<input type="number" min="0" max="999" name="<?php echo esc_attr($f('from_n')); ?>" value="<?php echo (int)$c['from_n']; ?>" class="small-text"> <?php echo wp_kses($unitSelect('from_unit', $c['from_unit']), $selectKses); ?> <?php echo wp_kses($dirSelect('from_dir', $c['from_dir']), $selectKses); ?>
					<strong><?php esc_html_e('to', 'gsm-ai-vortex-chatbox'); ?></strong>
					<input type="number" min="0" max="999" name="<?php echo esc_attr($f('to_n')); ?>" value="<?php echo (int)$c['to_n']; ?>" class="small-text"> <?php echo wp_kses($unitSelect('to_unit', $c['to_unit']), $selectKses); ?> <?php echo wp_kses($dirSelect('to_dir', $c['to_dir']), $selectKses); ?>
					<?php esc_html_e('the sending day', 'gsm-ai-vortex-chatbox'); ?></span></label>
			<label class="gsm-vtx-rf-compare"><input type="checkbox" name="<?php echo esc_attr($f('compare')); ?>" value="1" <?php checked($c['compare'], 1); ?>> <?php esc_html_e('Compare with the previous period of the same length (+12%, −3%...)', 'gsm-ai-vortex-chatbox'); ?></label>
			<p class="gsm-vtx-rf-example" aria-live="polite"></p>
		</fieldset>

		<fieldset class="gsm-vtx-rf-group">
			<legend><span>4</span><?php esc_html_e('What it shows', 'gsm-ai-vortex-chatbox'); ?></legend>
			<div class="gsm-vtx-rf-sections">
				<?php foreach (gsmVtxReportSections() as $k => $section): ?>
					<label><input type="checkbox" name="<?php echo esc_attr($f('sections')); ?>[]" value="<?php echo esc_attr($k); ?>" <?php checked(in_array($k, $c['sections'], true)); ?>>
						<span><strong><?php echo esc_html($section['label']); ?></strong><?php if (!empty($section['woo'])): ?> <em>WooCommerce</em><?php endif; ?><br><small><?php echo esc_html($section['help']); ?></small></span></label>
				<?php endforeach; ?>
			</div>
			<?php if (!gsmVtxWooHasData()): ?><p class="description"><?php esc_html_e('Shop parts (sales, best sellers) appear here when WooCommerce is active and the shop has products and orders.', 'gsm-ai-vortex-chatbox'); ?></p><?php endif; ?>
		</fieldset>
	</div>
	<?php # live preview of the email (author 2026-10-26: settings left, email right) ?>
	<div class="gsm-vtx-mail-preview gsm-vtx-report-preview" data-post="<?php echo (int)$post->ID; ?>">
		<div class="gsm-vtx-mail-preview-subject"><span><?php esc_html_e('Subject', 'gsm-ai-vortex-chatbox'); ?>:</span> <strong></strong></div>
		<iframe title="<?php esc_attr_e('Email preview', 'gsm-ai-vortex-chatbox'); ?>" sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox"></iframe>
		<p class="description"><?php esc_html_e('Live preview with the data as if sent now - follows the fields (not saved yet), the language and the "Theme" button. Save to keep the changes.', 'gsm-ai-vortex-chatbox'); ?></p>
	</div>
	</div>
	<?php
}

function gsmVtxReportSendBox($post) {
	$c = gsmVtxReportConfig($post->ID);
	$next = (int)get_post_meta($post->ID, '_gsm_vtx_next_run', true);
	$last = (int)get_post_meta($post->ID, '_gsm_vtx_last_sent', true);
	$lastResult = (string)get_post_meta($post->ID, '_gsm_vtx_last_result', true);
	$format = get_option('date_format') . ' ' . get_option('time_format');
	echo '<p class="gsm-vtx-rs-schedule"><strong>' . esc_html(gsmVtxReportScheduleText($c)) . '</strong></p>';
	if ($post->post_status === 'publish' && $next) {
		echo '<p>' . esc_html__('Next email:', 'gsm-ai-vortex-chatbox') . '<br><strong>' . esc_html(wp_date($format, $next)) . '</strong><br><small>' . esc_html(sprintf(/* translators: %s: period of data in the next email */ __('data: %s', 'gsm-ai-vortex-chatbox'), gsmVtxReportPeriodText(gsmVtxReportPeriod($c, $next)))) . '</small></p>';
	} elseif ($post->post_status !== 'auto-draft') {
		echo '<p class="description">' . esc_html__('Not sent automatically while it is a draft - click "Publish" to start sending.', 'gsm-ai-vortex-chatbox') . '</p>';
	} else {
		echo '<p class="description">' . esc_html__('"Publish" starts sending on the chosen schedule. "Save Draft" keeps it without sending.', 'gsm-ai-vortex-chatbox') . '</p>';
	}
	if ($last) echo '<p>' . esc_html__('Last sent:', 'gsm-ai-vortex-chatbox') . ' ' . esc_html(wp_date($format, $last)) . ($lastResult !== '' && $lastResult !== 'ok' ? '<br><span style="color:#b32d2e">' . esc_html($lastResult) . '</span>' : ' ✓') . '</p>';
	if ($post->post_status !== 'auto-draft') {
		$preview = wp_nonce_url(admin_url('admin-post.php?action=gsm_vtx_report_preview&report=' . $post->ID), 'gsm_vtx_report_' . $post->ID);
		$test = wp_nonce_url(admin_url('admin-post.php?action=gsm_vtx_report_test&report=' . $post->ID), 'gsm_vtx_report_' . $post->ID);
		echo '<p class="gsm-vtx-rs-actions"><a href="' . esc_url(gsmVtxReportSendNowUrl($post->ID)) . '" class="button button-primary" data-vtx-confirm="' . esc_attr(sprintf(/* translators: %s: recipient email addresses */ __('Send this report now to %s?', 'gsm-ai-vortex-chatbox'), $c['recipients'])) . '">' . esc_html__('Send now', 'gsm-ai-vortex-chatbox') . '</a> ';
		echo '<a href="' . esc_url($test) . '" class="button">' . esc_html__('Send to me', 'gsm-ai-vortex-chatbox') . '</a> ';
		echo '<a href="' . esc_url($preview) . '" class="button" target="_blank" rel="noopener">' . esc_html__('Preview', 'gsm-ai-vortex-chatbox') . '</a></p>';
		echo '<p class="description">' . esc_html(sprintf(/* translators: %s: email address of the current user */ __('"Send now" goes to the recipients, "Send to me" only to %s - both with the data as if sent now; the schedule does not change. Save changes first.', 'gsm-ai-vortex-chatbox'), wp_get_current_user()->user_email)) . '</p>';
	}
}

add_action('save_post_' . GSM_VTX_REPORT_TYPE, function ($postId, $post) {
	if (!isset($_POST['gsm_vtx_report_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['gsm_vtx_report_nonce'])), 'gsm_vtx_report_save')) return;
	if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
	if (!gsmVtxCan('reports')) return;
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every field is sanitized by gsmVtxReportSanitize()
	$c = gsmVtxReportSanitize(isset($_POST['gsm_vtx_report']) && is_array($_POST['gsm_vtx_report']) ? wp_unslash($_POST['gsm_vtx_report']) : []);
	if (!isset($_POST['gsm_vtx_report']['sections'])) $c['sections'] = []; // every box unticked
	if (!isset($_POST['gsm_vtx_report']['compare'])) $c['compare'] = 0;
	# every 2 weeks: the first sending week sets which weeks (odd / even) it is sent in
	$c['parity'] = null;
	if ($c['frequency'] === 'biweekly') $c['parity'] = (int)wp_date('W', gsmVtxReportNextRun($c, time())) % 2;
	update_post_meta($postId, '_gsm_vtx_report', $c);
	if ($post->post_status === 'publish') update_post_meta($postId, '_gsm_vtx_next_run', gsmVtxReportNextRun($c, time()));
	else delete_post_meta($postId, '_gsm_vtx_next_run');
}, 10, 2);

# published another way (quick edit, list) - it still needs its first sending time; draft / trash = paused
add_action('transition_post_status', function ($new, $old, $post) {
	if ($post->post_type !== GSM_VTX_REPORT_TYPE) return;
	if ($new === 'publish' && !get_post_meta($post->ID, '_gsm_vtx_next_run', true)) update_post_meta($post->ID, '_gsm_vtx_next_run', gsmVtxReportNextRun(gsmVtxReportConfig($post->ID), time()));
	if ($new !== 'publish') delete_post_meta($post->ID, '_gsm_vtx_next_run');
}, 10, 3);

# title from the preset when the admin leaves it empty
add_filter('wp_insert_post_data', function ($data) {
	if ($data['post_type'] === GSM_VTX_REPORT_TYPE && trim($data['post_title']) === '' && $data['post_status'] !== 'auto-draft') $data['post_title'] = __('Chat report', 'gsm-ai-vortex-chatbox');
	return $data;
});

# preview in the browser and test email to the current admin
add_action('admin_post_gsm_vtx_report_preview', function () {
	$id = isset($_GET['report']) ? absint(wp_unslash($_GET['report'])) : 0;
	check_admin_referer('gsm_vtx_report_' . $id);
	if (!gsmVtxCan('reports') || get_post_type($id) !== GSM_VTX_REPORT_TYPE) wp_die(esc_html__('No report.', 'gsm-ai-vortex-chatbox'));
	$c = gsmVtxReportConfig($id);
	# the preview is in the language of the email
	$html = gsmVtxReportInLanguage(gsmVtxReportLocale($c), function () use ($id, $c) { return gsmVtxReportHtml(get_post($id), $c, gsmVtxReportBuild($c, time())); });
	echo '<!doctype html>' . wp_kses(gsmVtxMailDocumentBody($html), gsmVtxMailAllowedHtml());
	exit;
});
add_action('admin_post_gsm_vtx_report_test', function () {
	$id = isset($_GET['report']) ? absint(wp_unslash($_GET['report'])) : 0;
	check_admin_referer('gsm_vtx_report_' . $id);
	if (!gsmVtxCan('reports') || get_post_type($id) !== GSM_VTX_REPORT_TYPE) wp_die(esc_html__('No report.', 'gsm-ai-vortex-chatbox'));
	$result = gsmVtxReportSend($id, wp_get_current_user()->user_email);
	wp_safe_redirect(add_query_arg(['post' => $id, 'action' => 'edit', 'gsm_vtx_test' => $result === true ? 'ok' : 'fail'], admin_url('post.php')));
	exit;
});
# "Send now" (list + edit screen): to the report's recipients, data as if sent now, schedule unchanged
function gsmVtxReportSendNowUrl($id) {
	return wp_nonce_url(admin_url('admin-post.php?action=gsm_vtx_report_send_now&report=' . (int)$id), 'gsm_vtx_report_' . (int)$id);
}
add_action('admin_post_gsm_vtx_report_send_now', function () {
	$id = isset($_GET['report']) ? absint(wp_unslash($_GET['report'])) : 0;
	check_admin_referer('gsm_vtx_report_' . $id);
	if (!gsmVtxCan('reports') || get_post_type($id) !== GSM_VTX_REPORT_TYPE) wp_die(esc_html__('No report.', 'gsm-ai-vortex-chatbox'));
	$result = gsmVtxReportSend($id);
	if ($result === true) { update_post_meta($id, '_gsm_vtx_last_sent', time()); update_post_meta($id, '_gsm_vtx_last_result', 'ok'); }
	$back = wp_get_referer() ?: admin_url('edit.php?post_type=' . GSM_VTX_REPORT_TYPE);
	wp_safe_redirect(add_query_arg(['gsm_vtx_sent' => $result === true ? 'ok' : 'fail', 'gsm_vtx_report' => $id], remove_query_arg(['gsm_vtx_sent', 'gsm_vtx_report', 'gsm_vtx_test'], $back)));
	exit;
});
add_filter('post_row_actions', function ($actions, $post) {
	if ($post->post_type !== GSM_VTX_REPORT_TYPE) return $actions;
	unset($actions['view'], $actions['inline hide-if-no-js']);
	$c = gsmVtxReportConfig($post->ID);
	$actions['gsm_send'] = '<a href="' . esc_url(gsmVtxReportSendNowUrl($post->ID)) . '" data-vtx-confirm="' . esc_attr(sprintf(/* translators: %s: recipient email addresses */ __('Send this report now to %s?', 'gsm-ai-vortex-chatbox'), $c['recipients'])) . '">' . esc_html__('Send now', 'gsm-ai-vortex-chatbox') . '</a>';
	$actions['gsm_preview'] = '<a href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=gsm_vtx_report_preview&report=' . $post->ID), 'gsm_vtx_report_' . $post->ID)) . '" target="_blank" rel="noopener">' . esc_html__('Preview', 'gsm-ai-vortex-chatbox') . '</a>';
	return $actions;
}, 10, 2);
add_action('admin_notices', function () {
	$screen = get_current_screen();
	if (!$screen || $screen->post_type !== GSM_VTX_REPORT_TYPE) return;
	echo wp_kses_post(gsmVtxMailWarningHtml()); // 2.92: reports go by email - warn when the site has no SMTP / mail service
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only result flags after a nonce-checked redirect
	if (!empty($_GET['gsm_vtx_test'])) {
		$ok = sanitize_key(wp_unslash($_GET['gsm_vtx_test'])) === 'ok';
		echo '<div class="notice notice-' . ($ok ? 'success' : 'error') . ' is-dismissible gsm-vtx-notice"><p>' . esc_html($ok ? sprintf(/* translators: %s: email address of the current user */ __('Test report sent to %s.', 'gsm-ai-vortex-chatbox'), wp_get_current_user()->user_email) : __('The test report could not be sent - check the site\'s email settings (e.g. an SMTP plugin).', 'gsm-ai-vortex-chatbox')) . '</p></div>';
	}
	if (!empty($_GET['gsm_vtx_sent'])) {
		$ok = sanitize_key(wp_unslash($_GET['gsm_vtx_sent'])) === 'ok';
		$reportId = isset($_GET['gsm_vtx_report']) ? absint(wp_unslash($_GET['gsm_vtx_report'])) : 0;
		$c = gsmVtxReportConfig($reportId);
		echo '<div class="notice notice-' . ($ok ? 'success' : 'error') . ' is-dismissible gsm-vtx-notice"><p>' . esc_html($ok ? sprintf(/* translators: 1: report title, 2: recipient email addresses */ __('Report "%1$s" sent to %2$s.', 'gsm-ai-vortex-chatbox'), get_the_title($reportId), $c['recipients']) : __('The report could not be sent - check the recipients and the site\'s email settings (e.g. an SMTP plugin).', 'gsm-ai-vortex-chatbox')) . '</p></div>';
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
});

# example of the period while the admin changes the fields
add_action('wp_ajax_gsm_vtx_report_example', function () {
	check_ajax_referer('gsm_vtx_report_save', 'nonce');
	if (!gsmVtxCan('reports')) wp_send_json_error();
	# admin-ajax runs in the site language - dates in the admin's language, like the rest of the screen
	if (function_exists('switch_to_user_locale')) switch_to_user_locale(get_current_user_id());
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every field is sanitized by gsmVtxReportSanitize()
	$c = gsmVtxReportSanitize(isset($_POST['report']) && is_array($_POST['report']) ? wp_unslash($_POST['report']) : []);
	if ($c['frequency'] === 'biweekly') $c['parity'] = (int)wp_date('W', gsmVtxReportNextRun($c, time())) % 2;
	$next = gsmVtxReportNextRun($c, time());
	$period = gsmVtxReportPeriod($c, $next);
	/* translators: 1: date and time of the next email, 2: period of data */
	$text = sprintf(__('Next email %1$s will show %2$s.', 'gsm-ai-vortex-chatbox'), wp_date(get_option('date_format') . ' ' . get_option('time_format'), $next), gsmVtxReportPeriodText($period));
	if ($c['compare']) $text .= ' ' . sprintf(/* translators: %s: previous period */ __('Compared with %s.', 'gsm-ai-vortex-chatbox'), gsmVtxReportPeriodText(gsmVtxReportPreviousPeriod($period, $c)));
	if ($period['end'] > wp_date('Y-m-d', $next)) $text .= ' ' . __('Part of this period is after the sending day - there is no data for it yet.', 'gsm-ai-vortex-chatbox');
	wp_send_json_success($text);
});

# live preview of the email on the edit screen: the form as it is now (not saved), its language, the theme in the picker
add_action('wp_ajax_gsm_vtx_report_mail_preview', function () {
	check_ajax_referer('gsm_vtx_report_save', 'nonce');
	$id = absint(wp_unslash($_POST['post'] ?? 0));
	if (!gsmVtxCan('reports') || get_post_type($id) !== GSM_VTX_REPORT_TYPE) wp_send_json_error();
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every field is sanitized by gsmVtxReportSanitize()
	$c = gsmVtxReportSanitize(isset($_POST['report']) && is_array($_POST['report']) ? wp_unslash($_POST['report']) : []);
	if (!isset($_POST['report']['sections'])) $c['sections'] = [];
	if (!isset($_POST['report']['compare'])) $c['compare'] = 0;
	$report = get_post($id);
	$title = trim(sanitize_text_field(wp_unslash($_POST['title'] ?? '')));
	$report->post_title = $title !== '' ? $title : __('Chat report', 'gsm-ai-vortex-chatbox');
	# the email has the theme of the report's author - their picker, as shown now, when they look at it
	$theme = sanitize_key(wp_unslash($_POST['theme'] ?? ''));
	$palette = $c['theme'] === '' && (get_current_user_id() === (int)$report->post_author || !$report->post_author) && isset(gsmVtxAdminThemes()[$theme]) ? gsmVtxMailPalette($theme, sanitize_key(wp_unslash($_POST['mode'] ?? '')) === 'dark' ? 'dark' : 'light') : null;
	[$subject, $html] = gsmVtxReportInLanguage(gsmVtxReportLocale($c), function () use ($report, $c, $palette) {
		$data = gsmVtxReportBuild($c, time());
		return [sprintf('%s · %s', $report->post_title, gsmVtxReportEmailPeriod($data['period'])), gsmVtxReportHtml($report, $c, $data, $palette)];
	});
	wp_send_json_success(['subject' => $subject, 'html' => str_replace('<head>', '<head><base target="_blank">', $html)]);
});

# ---------- list of reports ----------

add_filter('manage_' . GSM_VTX_REPORT_TYPE . '_posts_columns', function ($columns) {
	return ['cb' => $columns['cb'], 'title' => __('Report', 'gsm-ai-vortex-chatbox'), 'gsm_schedule' => __('When', 'gsm-ai-vortex-chatbox'), 'gsm_recipients' => __('To', 'gsm-ai-vortex-chatbox'), 'gsm_next' => __('Next email', 'gsm-ai-vortex-chatbox'), 'gsm_last' => __('Last sent', 'gsm-ai-vortex-chatbox')];
});
add_action('manage_' . GSM_VTX_REPORT_TYPE . '_posts_custom_column', function ($column, $postId) {
	$c = gsmVtxReportConfig($postId);
	$format = get_option('date_format') . ' ' . get_option('time_format');
	if ($column === 'gsm_schedule') echo esc_html(gsmVtxReportScheduleText($c));
	if ($column === 'gsm_recipients') echo esc_html($c['recipients']);
	if ($column === 'gsm_next') { $next = (int)get_post_meta($postId, '_gsm_vtx_next_run', true); echo $next && get_post_status($postId) === 'publish' ? esc_html(wp_date($format, $next)) : '<span class="description">' . esc_html__('paused (draft)', 'gsm-ai-vortex-chatbox') . '</span>'; }
	if ($column === 'gsm_last') { $last = (int)get_post_meta($postId, '_gsm_vtx_last_sent', true); echo $last ? esc_html(wp_date($format, $last)) : '–'; }
}, 10, 2);

# ---------- the admin theme on the report screens (list, new, edit) ----------

function gsmVtxIsReportScreen() {
	$screen = function_exists('get_current_screen') ? get_current_screen() : null;
	return $screen && $screen->post_type === GSM_VTX_REPORT_TYPE && in_array($screen->base, ['edit', 'post'], true);
}

add_action('admin_enqueue_scripts', function () {
	if (!gsmVtxIsReportScreen()) return;
	$screen = get_current_screen();
	wp_enqueue_style('gsmVtxSpaceCSS', plugins_url('assets/css/admin-space.css', GSM_VTX_FILE), ['dashicons'], filemtime(GSM_VTX_DIR . '/assets/css/admin-space.css'));
	gsmVtxEnqueueMotion();
	wp_enqueue_style('gsm-vtx-reports', plugins_url('assets/css/reports.css', GSM_VTX_FILE), ['gsmVtxSpaceCSS'], filemtime(GSM_VTX_DIR . '/assets/css/reports.css'));
	if ($screen->base !== 'post') return;
	wp_enqueue_script('gsm-vtx-reports', plugins_url('assets/js/reports.js', GSM_VTX_FILE), ['jquery'], filemtime(GSM_VTX_DIR . '/assets/js/reports.js'), true);
	wp_localize_script('gsm-vtx-reports', 'gsmVtxReports', [
		'ajax' => admin_url('admin-ajax.php'),
		'titles' => ['weekly' => __('Weekly summary', 'gsm-ai-vortex-chatbox'), 'daily' => __('Daily report', 'gsm-ai-vortex-chatbox'), 'monthly' => __('Monthly overview', 'gsm-ai-vortex-chatbox')],
		'sections' => array_keys(gsmVtxReportSections()),
	]);
});

# WordPress draws these screens itself - the theme wrap (class + data attributes, as on Settings / Statistics) is put on its
# .wrap the moment the browser reads it (assets/js/admin-scheme.js, window.gsmVtxReportsTheme - see admin-theme.php)

# kicker + theme picker at the top of the wrap, brand bar at the bottom, picker behaviour
add_action('admin_footer', function () {
	if (!gsmVtxIsReportScreen()) return;
	?>
	<div id="gsm-vtx-reports-chrome" hidden>
		<p class="gsm-vtx-kicker"><?php esc_html_e('Flight log · Reports', 'gsm-ai-vortex-chatbox'); ?></p>
		<div class="gsm-vtx-hero-actions gsm-vtx-reports-actions"><?php gsmVtxRenderThemePicker(); ?></div>
		<div class="gsm-vtx-reports-brand"><?php gsmVtxRenderBrandBar(); ?></div>
	</div>
	<?php
	gsmVtxAdminJs('reports-chrome.js');
	gsmVtxRenderThemeScript();
});
