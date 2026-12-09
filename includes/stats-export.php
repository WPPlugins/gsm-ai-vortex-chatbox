<?php
/**
 * GSM Vortex - Statistics export: CSV and PDF (print)
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

/**
 * EXPORTS - CSV and PDF with the same period, search, result filter and sorting as the statistics page, GSM Solutions branded
 */
function gsmVtxExportRows($f, $limit = 0) {
	global $wpdb;
	$table = $wpdb->prefix . 'gsm_vtx_sessions';
	[$where, $args] = gsmVtxStatsWhere($f);
	$orderBy = gsmVtxStatsOrderBy($f); // fixed SQL from a whitelist of columns and directions
	$args = array_merge([$table], $args);
	$limitSql = '';
	if ($limit) { $limitSql = ' LIMIT %d'; $args[] = (int)$limit; }
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, live numbers; $where / $orderBy / $limitSql hold only placeholders (gsmVtxStatsWhere), every value goes through prepare()
	return $wpdb->get_results($wpdb->prepare("SELECT id, last_updated, ip_address, user_agent, msg_count, atc_hits, order_ids, chat_log FROM %i$where$orderBy$limitSql", $args));
}

/** 3.1.15: product cards the assistant showed in one conversation (stopped answers excluded). */
function gsmVtxRowShownCount($row) {
	$n = 0;
	foreach ((array)json_decode((string)$row->chat_log, true) as $e) {
		if (is_array($e) && !empty($e['r']) && empty($e['sb'])) $n += preg_match_all('/\[PRODUCT_IMAGE\b[^\]]*\bid="\d+"/', (string)$e['r']);
	}
	return $n;
}

/** 3.1.15: pieces of the conversation's orders sold via the chat (lines added with the chat or shown by it). */
function gsmVtxRowSoldPieces($row) {
	if (empty($row->order_ids) || !function_exists('wc_get_order')) return 0;
	$pcs = 0;
	foreach (array_filter(array_map('intval', explode(',', (string)$row->order_ids))) as $id) {
		$o = wc_get_order($id);
		if (!$o || !in_array($o->get_status(), ['processing', 'completed', 'on-hold'], true)) continue;
		foreach ($o->get_items() as $item) if (in_array($item->get_meta('_gsm_vtx_chat'), gsmVtxChatCreditKinds(), true)) $pcs += (int)$item->get_quantity();
	}
	return $pcs;
}

/** 3.1.15: the page's numbers for an export - tiles (sales first) with the change vs the previous period, days, product lists. */
function gsmVtxExportSummary($f) {
	$fp = array_merge($f, ['s' => '', 'result' => 'all']);
	$kpis = gsmVtxStatsKpis($fp);
	usort($kpis['items'], function ($a, $b) { return ($a['group'] === 'sales' ? 0 : 1) <=> ($b['group'] === 'sales' ? 0 : 1); });
	foreach ($kpis['items'] as &$k) $k['trend'] = $kpis['trends'][$k['icon']]['text'] ?? '';
	unset($k);
	$sales = gsmVtxStatsShowSales();
	return [
		'kpis' => $kpis,
		'chart' => gsmVtxStatsChartData($fp),
		'sales' => $sales,
		'top_chat' => $sales ? gsmVtxTopProducts($f['start'], $f['end'], true, 10) : [],
		'top_shop' => $sales ? gsmVtxTopProducts($f['start'], $f['end'], false, 10) : [],
	];
}

/** 3.1.24: chart lines turned off in the legend (&hide=shown,atc) - the export leaves them out of the chart / days table. */
function gsmVtxExportHidden() {
	$keys = ['sessions', 'messages', 'shown', 'atc', 'orders', 'sold', 'inquiries'];
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the export checked its nonce already; a read-only view choice
	$raw = isset($_GET['hide']) ? explode(',', sanitize_text_field(wp_unslash($_GET['hide']))) : [];
	return array_values(array_intersect($keys, array_map('sanitize_key', $raw)));
}

function gsmVtxExportPeriodText($f) {
	// 3.1.26: dates in the plugin language, like the Statistics page (an ATLAS PDF showed "18. August, 2026.")
	return gsmVtxStatsDate(strtotime($f['start'])) . ' – ' . gsmVtxStatsDate(strtotime($f['end']));
}

add_action('admin_post_gsm_vtx_export_csv', 'gsmVtxHandleExportCSV');
function gsmVtxHandleExportCSV() {
	if (!gsmVtxCan('statistics')) wp_die(esc_html__('Unauthorized', 'gsm-ai-vortex-chatbox'));
	check_admin_referer('gsm_vtx_export_nonce');
	if (function_exists('switch_to_user_locale')) switch_to_user_locale(get_current_user_id());

	$f = gsmVtxStatsFilters($_GET);
	$rows = gsmVtxExportRows($f);

	header('Content-Type: text/csv; charset=utf-8');
	header('Content-Disposition: attachment; filename=gsm-vortex-report-' . $f['start'] . '_' . $f['end'] . ($f['result'] !== 'all' ? '-' . $f['result'] : '') . '.csv');
	$out = fopen('php://output', 'w');
	fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF)); # BOM - Excel recognizes UTF-8 (ŠĐČĆŽ)

	# branded header block, then an empty line and the table
	fputcsv($out, ['GSM Vortex - ' . __('Conversation report', 'gsm-ai-vortex-chatbox')]);
	fputcsv($out, [__('Engineered by GSM Solutions', 'gsm-ai-vortex-chatbox') . ' · https://gsm.rs']);
	fputcsv($out, [__('Site', 'gsm-ai-vortex-chatbox'), wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES) . ' (' . wp_parse_url(home_url(), PHP_URL_HOST) . ')']);
	fputcsv($out, [__('Period', 'gsm-ai-vortex-chatbox'), gsmVtxExportPeriodText($f)]);
	fputcsv($out, [__('Filter', 'gsm-ai-vortex-chatbox'), gsmVtxStatsResultLabel($f['result']) . ($f['s'] !== '' ? ' · ' . __('search', 'gsm-ai-vortex-chatbox') . ': "' . $f['s'] . '"' : '')]);
	fputcsv($out, [__('Generated', 'gsm-ai-vortex-chatbox'), current_time('mysql')]);
	fputcsv($out, []);

	# 3.1.15 the numbers of the Statistics page (period only), sales first, with the change vs the previous period
	$sum = gsmVtxExportSummary($f);
	fputcsv($out, [__('Summary', 'gsm-ai-vortex-chatbox'), __('Value', 'gsm-ai-vortex-chatbox'), __('Details', 'gsm-ai-vortex-chatbox'), _x('Change', 'difference vs previous period', 'gsm-ai-vortex-chatbox')]);
	foreach ($sum['kpis']['items'] as $k) fputcsv($out, [$k['label'], $k['value'], $k['sub'], $k['trend']]);
	fputcsv($out, []);
	$c = $sum['chart'];
	# days table: the lines that are on in the chart legend (3.1.24)
	$cols = ['sessions' => __('Conversations', 'gsm-ai-vortex-chatbox'), 'messages' => __('Messages', 'gsm-ai-vortex-chatbox')];
	if ($sum['sales']) $cols += ['shown' => __('Products recommended', 'gsm-ai-vortex-chatbox'), 'atc' => __('Add to cart', 'gsm-ai-vortex-chatbox'), 'orders' => __('AI orders', 'gsm-ai-vortex-chatbox'), 'revenue' => __('AI revenue', 'gsm-ai-vortex-chatbox'), 'sold' => __('Sold via chat', 'gsm-ai-vortex-chatbox')];
	$cols['inquiries'] = __('Inquiries', 'gsm-ai-vortex-chatbox');
	$hide = gsmVtxExportHidden();
	if (in_array('orders', $hide, true)) $hide[] = 'revenue'; // revenue belongs to the AI orders line
	$cols = array_diff_key($cols, array_flip($hide));
	fputcsv($out, array_merge([__('Day', 'gsm-ai-vortex-chatbox')], array_values($cols)));
	$day = strtotime($f['start']);
	foreach ($c['labels'] as $i => $label) {
		$line = [gmdate('Y-m-d', $day)];
		foreach (array_keys($cols) as $k) $line[] = $c[$k][$i] ?? 0;
		fputcsv($out, $line);
		$day = strtotime('+1 day', $day);
	}
	fputcsv($out, []);
	foreach ([[__('Bought via the chat', 'gsm-ai-vortex-chatbox'), $sum['top_chat']], [__('Best sellers in the shop', 'gsm-ai-vortex-chatbox'), $sum['top_shop']]] as $list) {
		if (!$sum['sales']) break;
		fputcsv($out, [$list[0], __('Pieces', 'gsm-ai-vortex-chatbox'), __('Total', 'gsm-ai-vortex-chatbox')]);
		foreach ($list[1] as $pr) fputcsv($out, [$pr['name'], $pr['qty'], round($pr['total'], 2)]);
		if (!$list[1]) fputcsv($out, [__('Nothing sold in this period.', 'gsm-ai-vortex-chatbox')]);
		fputcsv($out, []);
	}
	fputcsv($out, [__('Conversations', 'gsm-ai-vortex-chatbox')]);

	fputcsv($out, [__('Date', 'gsm-ai-vortex-chatbox'), __('IP Address', 'gsm-ai-vortex-chatbox'), __('Device', 'gsm-ai-vortex-chatbox'), __('Messages', 'gsm-ai-vortex-chatbox'), __('Products recommended', 'gsm-ai-vortex-chatbox'), __('Add to cart clicks', 'gsm-ai-vortex-chatbox'), __('Sold via chat', 'gsm-ai-vortex-chatbox'), __('Sale', 'gsm-ai-vortex-chatbox'), __('Orders', 'gsm-ai-vortex-chatbox'), __('Order total', 'gsm-ai-vortex-chatbox'), __('First question', 'gsm-ai-vortex-chatbox'), __('Full conversation', 'gsm-ai-vortex-chatbox')]);
	foreach ($rows as $row) {
		$log = json_decode($row->chat_log, true);
		$readable = '';
		$first = '';
		if (is_array($log)) {
			$first = isset($log[0]['q']) ? $log[0]['q'] : '';
			foreach ($log as $m) {
				$readable .= "U: " . ($m['q'] ?? '') . "\nAI: " . (!empty($m['err']) ? '[' . __('AI platform error', 'gsm-ai-vortex-chatbox') . ' ' . ($m['err']['s'] ?? '') . ']' : gsmVtxStripProductImages($m['r'] ?? '')) . (!empty($m['sb']) ? ' [' . __('blocked by the safety check:', 'gsm-ai-vortex-chatbox') . ' ' . $m['sb'] . ']' : '') . "\n---\n";
			}
		}
		$orders = gsmVtxRowOrders($row);
		fputcsv($out, [
			$row->last_updated,
			$row->ip_address,
			gsmVtxDeviceInfo($row->user_agent)['label'],
			$row->msg_count,
			gsmVtxRowShownCount($row),
			$row->atc_hits,
			gsmVtxRowSoldPieces($row),
			$orders ? __('Yes', 'gsm-ai-vortex-chatbox') : __('No', 'gsm-ai-vortex-chatbox'),
			implode(', ', array_map(function($o) { return '#' . $o['number'] . ' (' . $o['status_txt'] . ')'; }, $orders)),
			$orders ? array_sum(array_column($orders, 'total')) : '',
			$first,
			$readable,
		]);
	}
	fclose($out); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- php://output stream of the CSV download, not a file
	exit;
}

# PDF = print-ready A4 report; opens in a new tab with the print dialog ("Save as PDF") - no PDF library needed on the server
add_action('admin_post_gsm_vtx_export_pdf', 'gsmVtxHandleExportPDF');
function gsmVtxHandleExportPDF() {
	if (!gsmVtxCan('statistics')) wp_die(esc_html__('Unauthorized', 'gsm-ai-vortex-chatbox'));
	check_admin_referer('gsm_vtx_export_nonce');
	if (function_exists('switch_to_user_locale')) switch_to_user_locale(get_current_user_id());

	$f = gsmVtxStatsFilters($_GET);
	$maxRows = 1000;
	$rows = gsmVtxExportRows($f, $maxRows + 1);
	$truncated = count($rows) > $maxRows;
	$rows = array_slice($rows, 0, $maxRows);
	$sum = gsmVtxExportSummary($f); // 3.1.15: the page's numbers (period only), sales first, with the change; a clean report - no effects
	$kpis = $sum['kpis'];
	$site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
	$title = 'GSM Vortex - ' . __('Conversation report', 'gsm-ai-vortex-chatbox') . ' - ' . $site . ' - ' . $f['start'] . '_' . $f['end'];
	$dateFormat = get_option('date_format') . ' ' . get_option('time_format');
	# colors (2.80, author): the "PDF look" next to the button (remembered per admin), empty = the theme picker as shown on
	# the page when the link was clicked (auto mode resolved there), otherwise the saved choice; same palettes as the emails
	if (isset($_GET['vx_look'])) update_user_meta(get_current_user_id(), 'gsm_vtx_pdf_look', gsmVtxMailThemeSanitize(sanitize_text_field(wp_unslash($_GET['vx_look']))));
	$choice = gsmVtxAdminThemeChoice();
	$pickTheme = sanitize_key(wp_unslash($_GET['vx_theme'] ?? ''));
	$pickScheme = sanitize_key(wp_unslash($_GET['vx_scheme'] ?? ''));
	$theme = (isset(gsmVtxAdminThemes()[$pickTheme]) || $pickTheme === 'shop') ? $pickTheme : $choice['theme'];
	$dark = in_array($pickScheme, ['dark', 'light'], true) ? $pickScheme === 'dark' : $choice['mode'] === 'dark';
	$p = gsmVtxMailPalette($theme, $dark ? 'dark' : 'light');
	$rgba = function ($hex, $alpha) { $c = sscanf($hex, '#%02x%02x%02x'); return sprintf('rgba(%d,%d,%d,%s)', $c[0], $c[1], $c[2], $alpha); };
	nocache_headers();
	header('Content-Type: text/html; charset=utf-8');
	?><!doctype html>
<html lang="<?php echo esc_attr(get_user_locale()); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?php echo esc_html($title); ?></title>
<?php
	// standalone printable page (admin-post, no wp_head / wp_footer): the registered style and scripts are printed here
	wp_register_style('gsm-vtx-stats-export', plugins_url('assets/css/stats-export.css', GSM_VTX_FILE), [], (string)filemtime(GSM_VTX_DIR . '/assets/css/stats-export.css'));
	$cssVars = '';
	foreach (['outer' => $p['outer'], 'sheet' => $p['body'], 'text' => $p['text'], 'muted' => $p['muted'], 'faint' => $p['faint'], 'tile' => $p['tile'], 'line' => $p['line'], 'accent' => $p['accent'], 'accent2' => $p['accent2'], 'on-accent' => $p['onAccent'], 'head' => $p['head'], 'head-text' => $p['headText'], 'ok' => $p['ok']] as $cssVar => $cssValue) $cssVars .= '--' . $cssVar . ': ' . $cssValue . '; ';
	wp_add_inline_style('gsm-vtx-stats-export', wp_strip_all_tags(':root { ' . $cssVars . '} th { ' . $p['headImage'] . ' }'));
	wp_print_styles('gsm-vtx-stats-export');
	?>
</head>
<body>
	<div class="toolbar"><button type="button"><?php esc_html_e('Save as PDF / Print', 'gsm-ai-vortex-chatbox'); ?></button></div>
	<div class="sheet">
		<header>
			<div class="brand">
				<img src="<?php echo esc_url(gsmVtxGetDefaultAssets()['logo']['src']); ?>" alt="">
				<div>
					<h1>GSM Vortex · <?php esc_html_e('Conversation report', 'gsm-ai-vortex-chatbox'); ?></h1>
					<p><?php echo esc_html($site . ' · ' . wp_parse_url(home_url(), PHP_URL_HOST)); ?></p>
				</div>
			</div>
			<div class="by">
				<div><?php esc_html_e('Engineered by', 'gsm-ai-vortex-chatbox'); ?><strong>GSM Solutions</strong>gsm.rs</div>
				<img src="<?php echo esc_url(plugins_url('assets/images/gsm.svg', GSM_VTX_FILE)); ?>" alt="GSM Solutions">
			</div>
		</header>

		<div class="meta">
			<div><span><?php esc_html_e('Period', 'gsm-ai-vortex-chatbox'); ?></span><b><?php echo esc_html(gsmVtxExportPeriodText($f)); ?></b></div>
			<div><span><?php esc_html_e('Filter', 'gsm-ai-vortex-chatbox'); ?></span><b><?php echo esc_html(gsmVtxStatsResultLabel($f['result'])); ?></b></div>
			<div><span><?php esc_html_e('Search', 'gsm-ai-vortex-chatbox'); ?></span><b><?php echo esc_html($f['s'] !== '' ? $f['s'] : '–'); ?></b></div>
			<div><span><?php esc_html_e('Generated', 'gsm-ai-vortex-chatbox'); ?></span><b><?php echo esc_html(gsmVtxStatsDate(current_time('timestamp')) . ' ' . gsmVtxStatsDate(current_time('timestamp'), 'time')); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- local wall time for the date helper ?></b></div>
		</div>

		<div class="kpis">
			<?php foreach ($kpis['items'] as $kpi): ?>
				<div class="kpi"><span><?php echo esc_html($kpi['label']); ?></span><b<?php echo mb_strlen($kpi['value']) > 9 ? ' class="is-long"' : ''; ?>><?php echo esc_html($kpi['value']); ?></b><small><?php echo esc_html($kpi['sub']); ?></small><?php if ($kpi['trend'] !== ''): ?><em><?php echo esc_html($kpi['trend']); ?></em><?php endif; ?></div>
			<?php endforeach; ?>
		</div>

		<?php if ($kpis['sessions']): ?>
			<h2><?php esc_html_e('Activity', 'gsm-ai-vortex-chatbox'); ?></h2>
			<div class="chart"><canvas id="vtxReportChart" role="img" aria-label="<?php esc_attr_e('Conversations, messages and add to cart per day', 'gsm-ai-vortex-chatbox'); ?>"></canvas></div>
		<?php endif; ?>

		<?php if ($sum['sales']): ?>
			<div class="tops">
				<?php foreach ([[__('Bought via the chat', 'gsm-ai-vortex-chatbox'), $sum['top_chat']], [__('Best sellers in the shop', 'gsm-ai-vortex-chatbox'), $sum['top_shop']]] as $list): ?>
					<div>
						<h2><?php echo esc_html($list[0]); ?></h2>
						<?php if ($list[1]): ?>
							<table><tbody>
								<?php foreach ($list[1] as $pr): ?><tr><td><?php echo esc_html($pr['name']); ?></td><td class="num"><?php echo esc_html(number_format_i18n($pr['qty'])); ?></td><td class="num"><?php echo esc_html(gsmVtxMoney($pr['total'])); ?></td></tr><?php endforeach; ?>
							</tbody></table>
						<?php else: ?><p class="muted"><?php esc_html_e('Nothing sold in this period.', 'gsm-ai-vortex-chatbox'); ?></p><?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

		<h2><?php esc_html_e('Conversations', 'gsm-ai-vortex-chatbox'); ?></h2>
		<table>
			<thead>
				<tr>
					<th><?php esc_html_e('When', 'gsm-ai-vortex-chatbox'); ?></th>
					<th><?php esc_html_e('Device', 'gsm-ai-vortex-chatbox'); ?></th>
					<th><?php esc_html_e('First question', 'gsm-ai-vortex-chatbox'); ?></th>
					<th class="num"><?php esc_html_e('Msgs', 'gsm-ai-vortex-chatbox'); ?></th>
					<th class="num"><?php esc_html_e('Shown', 'gsm-ai-vortex-chatbox'); ?></th>
					<th class="num"><?php esc_html_e('Cart', 'gsm-ai-vortex-chatbox'); ?></th>
					<th><?php esc_html_e('Sale', 'gsm-ai-vortex-chatbox'); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php if ($rows): foreach ($rows as $row):
				$log = json_decode($row->chat_log, true);
				$first = (is_array($log) && isset($log[0]['q'])) ? wp_strip_all_tags($log[0]['q']) : '';
				$orders = gsmVtxRowOrders($row); ?>
				<tr>
					<td class="when"><?php echo esc_html(gsmVtxStatsDate(strtotime($row->last_updated)) . ' ' . gsmVtxStatsDate(strtotime($row->last_updated), 'time')); ?></td>
					<td><?php echo esc_html(gsmVtxDeviceInfo($row->user_agent)['label']); ?></td>
					<td><?php echo esc_html(mb_strimwidth($first, 0, 140, '…')); ?></td>
					<td class="num"><?php echo (int)$row->msg_count; ?></td>
					<td class="num"><?php echo ($gsmShown = gsmVtxRowShownCount($row)) ? (int)$gsmShown : '<span class="muted">–</span>'; ?></td>
					<td class="num"><?php echo (int)$row->atc_hits ?: '<span class="muted">–</span>'; ?></td>
					<td class="sale"><?php
						echo wp_kses($orders
							? implode('<br>', array_map(function($o) { return '<b>#' . esc_html($o['number']) . '</b> ' . esc_html($o['total_txt']); }, $orders))
							: '<span class="muted">–</span>', ['br' => [], 'b' => [], 'span' => ['class' => []]]);
					?></td>
				</tr>
			<?php endforeach; else: ?>
				<tr><td colspan="7" class="muted"><?php esc_html_e('No conversations found for the selected period and filters.', 'gsm-ai-vortex-chatbox'); ?></td></tr>
			<?php endif; ?>
			</tbody>
		</table>
		<?php if ($truncated): ?>
			<p class="note"><?php
				/* translators: %d: number of conversations in the PDF */
				echo esc_html(sprintf(__('Only the first %d conversations are included - use CSV for the complete list.', 'gsm-ai-vortex-chatbox'), $maxRows)); ?></p>
		<?php endif; ?>

		<footer>
			<span>GSM Vortex <?php echo esc_html(gsmVtxVersion()); ?> · <?php echo esc_html(sprintf(/* translators: %s: site domain */ __('Report for %s', 'gsm-ai-vortex-chatbox'), wp_parse_url(home_url(), PHP_URL_HOST))); ?></span>
			<span><?php esc_html_e('Engineered by', 'gsm-ai-vortex-chatbox'); ?> <a href="<?php echo esc_url(gsmVtxBrandUrl('pdf-report')); ?>">GSM Solutions · gsm.rs</a></span>
		</footer>
	</div>
	<?php
	// standalone printable page (admin-post, no wp_head / wp_footer): the bundled Chart.js and the report script are printed here
	wp_register_script('gsmVtxChartJS', plugins_url('assets/js/chart.js', GSM_VTX_FILE), [], '4.5.1', true);
	wp_register_script('gsm-vtx-stats-export', plugins_url('assets/js/stats-export.js', GSM_VTX_FILE), ['gsmVtxChartJS'], (string)filemtime(GSM_VTX_DIR . '/assets/js/stats-export.js'), true);
	wp_add_inline_script('gsm-vtx-stats-export', 'window.gsmVtxExport = ' . wp_json_encode(['data' => $sum['chart'], 'hide' => gsmVtxExportHidden(), 'tShown' => __('Products recommended', 'gsm-ai-vortex-chatbox'), 'tOrders' => __('AI orders', 'gsm-ai-vortex-chatbox'), 'sales' => $sum['sales'], 'muted' => $p['muted'], 'tSessions' => __('Conversations', 'gsm-ai-vortex-chatbox'), 'accentSoft' => $rgba($p['accent'], '.35'), 'accent' => $p['accent'], 'tMessages' => __('Messages', 'gsm-ai-vortex-chatbox'), 'accent2' => $p['accent2'], 'tAtc' => __('Add to cart', 'gsm-ai-vortex-chatbox'), 'ok' => $p['ok'], 'tSold' => __('Sold via chat', 'gsm-ai-vortex-chatbox'), 'line' => $p['line']]) . ';', 'before');
	wp_print_scripts('gsm-vtx-stats-export');
	?>
</body>
</html><?php
	exit;
}
