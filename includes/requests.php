<?php
/**
 * GSM Vortex - "Asked for, but not available" (2.76): what visitors looked for and the site did not have
 * - the AI adds a hidden tag at the end of such an answer: [NOT_FOUND q="kimono za decu" reason="not_sold"]
 * - the server removes it before the visitor sees the answer and saves it in {prefix}gsm_vtx_requests (only while
 *   statistics logging is on - same rule as conversations)
 * - grouped by keywords (no AI cost): "kimono za decu" and "dečiji kimono" -> one group
 * Works without WooCommerce too: on any site "no_info" = the site has no such information.
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

function gsmVtxRequestReasons() {
	return [
		'not_sold'		=> __('Not in the offer', 'gsm-ai-vortex-chatbox'),
		'out_of_stock'	=> __('Out of stock', 'gsm-ai-vortex-chatbox'),
		'price'			=> __('Nothing in that price range', 'gsm-ai-vortex-chatbox'),
		'no_info'		=> __('No such information on the site', 'gsm-ai-vortex-chatbox'),
	];
}

/**
 * Takes the tag(s) out of the AI answer. Returns ['q', 'reason'] of the first valid tag or null; $text is changed
 * (every tag removed, also a broken one - the visitor must never see it).
 */
function gsmVtxExtractNotFound(&$text) {
	$found = null;
	$text = preg_replace_callback('/\[NOT_FOUND\b([^\]]*)\]/i', function ($m) use (&$found) {
		# the format copied from the instructions (2.81, seen in a leaked answer: q="what they looked for, 2-6 words...",
		# reason="not_sold|out_of_stock|...") is not a visitor's request - removed, not saved
		if ($found === null && preg_match('/q\s*=\s*"([^"]{2,200})"/u', $m[1], $q) && !preg_match('/2-6 words|\|/i', $m[1])) {
			preg_match('/reason\s*=\s*"([a-z_]+)"/i', $m[1], $r);
			$reason = strtolower($r[1] ?? '');
			$found = ['q' => trim(wp_strip_all_tags($q[1])), 'reason' => isset(gsmVtxRequestReasons()[$reason]) ? $reason : 'not_sold'];
		}
		return '';
	}, (string)$text);
	$text = rtrim($text);
	return ($found && $found['q'] !== '') ? $found : null;
}

/** Group key of a request / question: the same thing written differently -> one key (rules in the Worker, 2.93). */
function gsmVtxRequestGroupKey($query) {
	# 2.93: the key (word endings, small words, order) comes from the Worker with the chat answer (gsmVtxBrainKeys);
	# without it: the plain words, sorted (same request in another word order / case / diacritics still matches)
	$keys = gsmVtxBrainKeys();
	if (isset($keys[(string)$query])) return $keys[(string)$query];
	$words = array_values(array_unique(array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower(remove_accents((string)$query)), -1, PREG_SPLIT_NO_EMPTY), function ($w) { return mb_strlen($w) >= 2; })));
	sort($words);
	return mb_substr(implode(' ', $words), 0, 191);
}

# saves one request (called from the chat handler when the answer had a tag and logging is on)
function gsmVtxLogRequest($found, $sessionId, $pageRef = null) {
	global $wpdb;
	$page = is_array($pageRef) ? trim(($pageRef['t'] ?? '') . ':' . ($pageRef['id'] ?? ''), ':') : '';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- own table, plain insert
	return (bool)$wpdb->insert($wpdb->prefix . 'gsm_vtx_requests', [
		'created'		=> current_time('mysql'),
		'session_id'	=> (string)$sessionId,
		'query'			=> mb_substr($found['q'], 0, 255),
		'reason'		=> $found['reason'],
		'group_key'		=> gsmVtxRequestGroupKey($found['q']),
		'page'			=> mb_substr($page, 0, 64),
	], ['%s', '%s', '%s', '%s', '%s', '%s']);
}

/**
 * Groups in a period (local dates Y-m-d): [['key', 'count', 'example', 'examples' => [..], 'reasons' => [reason => n], 'last', 'session' (of the latest)], ...]
 * most asked first. $reasons: only these (e.g. ['out_of_stock']).
 */
function gsmVtxRequestGroups($start, $end, $limit = 20, $reasons = null) {
	global $wpdb;
	$table = $wpdb->prefix . 'gsm_vtx_requests';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, existence check before the first use
	if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) return [];
	$reasons = $reasons ? array_values(array_map('strval', (array)$reasons)) : [];
	$in = $reasons ? ' AND reason IN (' . implode(', ', array_fill(0, count($reasons), '%s')) . ')' : '';
	[$testSql, $testArgs] = gsmVtxRequestsTestWhere();
	// $in and $testSql hold only %i / %s placeholders, every value goes through prepare()
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- dynamic placeholder lists, see above
	$rows = $wpdb->get_results($wpdb->prepare("SELECT group_key, query, reason, created, session_id FROM %i WHERE created >= %s AND created <= %s$in$testSql ORDER BY created DESC LIMIT 5000", array_merge([$table, $start . ' 00:00:00', $end . ' 23:59:59'], $reasons, $testArgs)));
	$groups = [];
	foreach ((array)$rows as $row) {
		$key = $row->group_key !== '' ? $row->group_key : mb_strtolower($row->query);
		if (!isset($groups[$key])) $groups[$key] = ['key' => $key, 'count' => 0, 'example' => $row->query, 'examples' => [], 'reasons' => [], 'last' => $row->created, 'session' => (string)$row->session_id];
		$g = &$groups[$key];
		$g['count']++;
		$g['reasons'][$row->reason] = ($g['reasons'][$row->reason] ?? 0) + 1;
		if (count($g['examples']) < 3 && !in_array(mb_strtolower($row->query), array_map('mb_strtolower', $g['examples']), true)) $g['examples'][] = $row->query;
		unset($g);
	}
	usort($groups, function ($a, $b) { return [$b['count'], $b['last']] <=> [$a['count'], $a['last']]; });
	return array_slice($groups, 0, $limit);
}

# number of requests in a period
function gsmVtxRequestCount($start, $end) {
	global $wpdb;
	$table = $wpdb->prefix . 'gsm_vtx_requests';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, existence check before the first use
	if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) return 0;
	[$testSql, $testArgs] = gsmVtxRequestsTestWhere();
	// $testSql holds only %i / %s placeholders, every value goes through prepare()
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- dynamic placeholder list, see above
	return (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE created >= %s AND created <= %s$testSql", array_merge([$table, $start . ' 00:00:00', $end . ' 23:59:59'], $testArgs)));
}

/**
 * 2.82: requests of test visitors - also those saved BEFORE the address was added (through their conversation's IP).
 * 3.1.44: [SQL with placeholders, values] for $wpdb->prepare().
 */
function gsmVtxRequestsTestWhere() {
	global $wpdb;
	if (!gsmVtxTestIps()) return ['', []];
	[$ipSql, $ipArgs] = gsmVtxTestIpsWhere(true);
	return [" AND session_id NOT IN (SELECT session_id FROM %i WHERE 1$ipSql)", array_merge([$wpdb->prefix . 'gsm_vtx_sessions'], $ipArgs)];
}

# the main reason of a group as text ("Out of stock"), for lists
function gsmVtxRequestMainReason($group) {
	arsort($group['reasons']);
	return gsmVtxRequestReasons()[array_key_first($group['reasons'])] ?? '';
}

# line under an answer in Statistics > View Chat: "Not available: kimono za decu (Not in the offer)"
function gsmVtxChatLogNotFoundLine($message) {
	if (empty($message['nf']['q'])) return '';
	$reason = gsmVtxRequestReasons()[$message['nf']['r'] ?? ''] ?? '';
	return '<div class="gsm-vtx-msg-nf"><span class="dashicons dashicons-search" aria-hidden="true"></span>' . esc_html__('Asked for, not available:', 'gsm-ai-vortex-chatbox') . ' <strong>' . esc_html($message['nf']['q']) . '</strong>' . ($reason ? ' · ' . esc_html($reason) : '') . '</div>';
}
