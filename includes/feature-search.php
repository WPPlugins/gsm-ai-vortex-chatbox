<?php
/**
 * GSM Vortex - Feature "Site search uses the chat" (2.77), off by default (author 2026-10-26)
 * - suggest: while the visitor types in the site's search field, a row "Ask the assistant: '...'" appears under it;
 *   Enter still searches the site. A theme with its own suggestions while typing: the shop that wants to keep them
 *   leaves the feature off (author 2026-10-26) - nothing is done to work around them
 * - replace: a click / focus on the search field opens the chat with the cursor in the message field (the visitor never
 *   types into the search); text already in the field goes into the chat; the chat offers a link "Show regular search
 *   results" - exact names / codes can still be searched the classic way
 * The search field is found by a CSS selector (default input[name="s"] - WordPress, WooCommerce and most themes).
 * Conversations started from the search are marked ('src' => 'search' in the log) - Statistics counts them.
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

function gsmVtxSearchMode() {
	$mode = get_option('gsmVtxSearchMode', 'off');
	return in_array($mode, ['off', 'suggest', 'replace'], true) ? $mode : 'off';
}

function gsmVtxSearchSelectorDefault() {
	return 'input[name="s"]';
}

add_action('admin_init', 'gsmVtxSearchRegisterSettings');
function gsmVtxSearchRegisterSettings() {
	register_setting('gsmVtxSettingsGroup', 'gsmVtxSearchMode', ['default' => 'off', 'sanitize_callback' => function ($v) { return in_array($v, ['off', 'suggest', 'replace'], true) ? $v : 'off'; }]);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxSearchSelector', ['default' => '', 'sanitize_callback' => 'gsmVtxSanitizeSearchSelector']);
}

# a CSS selector only (no HTML / script) - empty = default
function gsmVtxSanitizeSearchSelector($value) {
	$value = trim((string)$value);
	if (strpos($value, '<') !== false) return ''; // HTML, not a selector (">" alone is fine - child combinator)
	return preg_match('/^[\w\s\-\[\]="\'#.:,>*~+()^$|]{1,200}$/u', $value) ? $value : '';
}

# window.gsmVtxChat additions on the store page (only when the feature is on)
function gsmVtxSearchConfig() {
	$mode = gsmVtxSearchMode();
	if ($mode === 'off') return [];
	$selector = trim((string)get_option('gsmVtxSearchSelector', ''));
	return ['search' => [
		'mode'		=> $mode,
		'selector'	=> $selector !== '' ? $selector : gsmVtxSearchSelectorDefault(),
		'ask'		=> gsmVtxText('gsmVtxSearchAskText'),
		'classic'	=> gsmVtxText('gsmVtxSearchClassicText'),
	]];
}

# conversations started from the site search in a period (Statistics, reports)
function gsmVtxSearchStartedCount($start, $end) {
	global $wpdb;
	[$testSql, $testArgs] = gsmVtxTestIpsWhere();
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, live numbers; $testSql holds only %s placeholders (gsmVtxTestIpsWhere), every value goes through prepare()
	return (int)$wpdb->get_var($wpdb->prepare(
		"SELECT COUNT(*) FROM %i WHERE last_updated >= %s AND last_updated <= %s AND chat_log LIKE %s$testSql",
		array_merge([$wpdb->prefix . 'gsm_vtx_sessions', $start . ' 00:00:00', $end . ' 23:59:59', '%"src":"search"%'], $testArgs)
	));
	// phpcs:enable
}
