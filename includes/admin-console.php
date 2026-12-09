<?php
/**
 * GSM Vortex - Admin "console" (2.80, author: StarCraft look on every plugin page): resource readouts in the header,
 * transmissions (messages with a portrait), keyboard shortcuts, scan bar on "Test", optional UI sounds, rivets.
 * Pure presentation - assets/js/admin-console.js + assets/css/admin-console.css on the plugin screens; nothing here
 * changes a setting. Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

# header readouts: real numbers of today (site time); AI orders only with WooCommerce data
function gsmVtxConsoleResources() {
	if (!gsmVtxCan('statistics')) return []; // 2.95: the numbers are Statistics - only for who may open it
	global $wpdb;
	$today = current_time('Y-m-d');
	$table = $wpdb->prefix . 'gsm_vtx_sessions';
	[$testSql, $testArgs] = gsmVtxTestIpsWhere();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, live numbers; $testSql holds only %s placeholders (gsmVtxTestIpsWhere), every value goes through prepare()
	$t = $wpdb->get_row($wpdb->prepare("SELECT COUNT(*) AS sessions, COALESCE(SUM(msg_count), 0) AS msgs FROM %i WHERE last_updated >= %s$testSql", array_merge([$table, $today . ' 00:00:00'], $testArgs)));
	$blocked = gsmVtxBlockedTotals($today, $today)['reasons'];
	$final = 0;
	foreach (gsmVtxBlockedReasons() as $key => $reason) if ($reason[2]) $final += (int)($blocked[$key] ?? 0);
	# every readout opens Statistics for today; the shield goes straight to the "Stopped before the AI" card
	$stats = admin_url('admin.php?page=gsm-vtx-statistics&start_date=' . $today . '&end_date=' . $today);
	$out = [
		['icon' => 'format-chat', 'value' => (int)($t->sessions ?? 0), 'label' => __('Conversations today', 'gsm-ai-vortex-chatbox'), 'url' => $stats],
		['icon' => 'admin-comments', 'value' => (int)($t->msgs ?? 0), 'label' => __('Messages today', 'gsm-ai-vortex-chatbox'), 'url' => $stats],
	];
	if (function_exists('wc_get_orders') && gsmVtxWooHasData()) {
		$out[] = ['icon' => 'cart', 'value' => count(gsmVtxAssistedOrders($today, $today, true)), 'label' => __('AI orders today', 'gsm-ai-vortex-chatbox'), 'url' => $stats . '&view=sales'];
	}
	$out[] = ['icon' => 'shield', 'value' => $final, 'label' => __('Messages stopped today', 'gsm-ai-vortex-chatbox'), 'warn' => $final > 0, 'url' => $stats . '#gsm-vtx-blocked'];
	return $out;
}

add_action('admin_enqueue_scripts', 'gsmVtxConsoleAssets', 20);
function gsmVtxConsoleAssets() {
	if (!gsmVtxIsPluginScreen() || !gsmVtxCanAny()) return;
	$css = GSM_VTX_DIR . '/assets/css/admin-console.css';
	$js = GSM_VTX_DIR . '/assets/js/admin-console.js';
	wp_enqueue_style('gsmVtxConsoleCSS', plugins_url('assets/css/admin-console.css', GSM_VTX_FILE), [], file_exists($css) ? filemtime($css) : null);
	wp_enqueue_script('gsmVtxConsoleJS', plugins_url('assets/js/admin-console.js', GSM_VTX_FILE), ['jquery'], file_exists($js) ? filemtime($js) : null, true);
	wp_localize_script('gsmVtxConsoleJS', 'gsmVtxConsole', [
		'resources'	=> gsmVtxConsoleResources(),
		'portrait'	=> plugins_url('assets/images/gsm-vortex-avatar.png', GSM_VTX_FILE),
		'i18n'		=> [
			'readouts'		=> __('Today', 'gsm-ai-vortex-chatbox'),
			'incoming'		=> __('Incoming transmission', 'gsm-ai-vortex-chatbox'),
			'soundOn'		=> __('UI sounds on - click to mute', 'gsm-ai-vortex-chatbox'),
			'soundOff'		=> __('UI sounds off - click to turn on', 'gsm-ai-vortex-chatbox'),
			'scanning'		=> __('Scanning...', 'gsm-ai-vortex-chatbox'),
			'hotkeys'		=> __('Shortcuts: 1-7 open the tabs, Ctrl+S (Cmd+S) saves', 'gsm-ai-vortex-chatbox'),
			'close'			=> __('Close', 'gsm-ai-vortex-chatbox'),
			'power'			=> __('Power', 'gsm-ai-vortex-chatbox'),
		],
	]);
}
