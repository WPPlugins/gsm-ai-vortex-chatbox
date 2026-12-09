<?php
/**
 * GSM Vortex - Feature "FAQ for the admin" (2.78, reworked in 2.79), off by default (author 2026-10-26 / 2026-10-27)
 * - visitors' questions are tied to the content they are about: the page they were asked on (any post type - product,
 *   page, post, CPT) and the ONE item the answer is about (2.79: an answer listing several items is a comparison or a
 *   search - the same questions under two kimonos were duplicates)
 * - an item is checked when at least N DIFFERENT visitors asked about it (N in the settings, default 3)
 * - 2.79 (author: "not intuitive, people do not read what is written"): the AI checks every such item once, in the
 *   background - it groups the questions by topic and sorts each topic: already on the page (with the quote), missing on
 *   the page, or not for this page (a personal order, bargaining, a fragment of a conversation, another product).
 *   Only "missing" topics are shown to be solved; the admin decides per TOPIC ("Added to the page" / "Ignore") and a
 *   decided topic stays decided when people ask it again. The item leaves the list when no missing topic is left.
 * - the plugin NEVER writes into posts / pages / products (author) - the admin copies and edits the item himself
 * - outside the FAQ page only a small mark: "⚠ Customer questions (N)" in post lists and a short notice on the edit
 *   screen, both lead to the FAQ (author: the plugin must not spread through the admin)
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

function gsmVtxFaqEnabled() {
	return get_option('gsmVtxFaq', '0') === '1';
}

function gsmVtxFaqThreshold() {
	return max(2, min(50, (int)get_option('gsmVtxFaqThreshold', 3) ?: 3));
}

add_action('admin_init', 'gsmVtxFaqRegisterSettings');
function gsmVtxFaqRegisterSettings() {
	register_setting('gsmVtxSettingsGroup', 'gsmVtxFaq', ['default' => '0', 'sanitize_callback' => function ($v) { return $v ? '1' : '0'; }]);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxFaqThreshold', ['default' => 3, 'sanitize_callback' => function ($v) { return max(2, min(50, (int)$v ?: 3)); }]);
}

/**
 * Which items a question is about: the page it was asked on (a post of any viewable type) + the item the answer links
 * when it links exactly ONE (2.79; more = a comparison or a list of search results, not a question about one item)
 */
function gsmVtxFaqPostsOf($pageRef, $answer) {
	$ids = [];
	if (is_array($pageRef) && ($pageRef['t'] ?? '') === 'post' && !empty($pageRef['id'])) $ids[] = (int)$pageRef['id'];
	if (preg_match_all('~\]\((https?://[^\s)]+)\)~i', (string)$answer, $m)) {
		$linked = [];
		foreach (array_unique($m[1]) as $url) {
			$id = gsmVtxLocalUrlToPostId($url, get_post_types(['public' => true]));
			if ($id) $linked[$id] = true;
		}
		if (count($linked) === 1) $ids = array_merge($ids, array_keys($linked));
	}
	return array_values(array_unique(array_filter($ids, function ($id) { return get_post_status($id) === 'publish'; })));
}

# called by the chat handler after an answer (only with the feature on and statistics logging on)
function gsmVtxFaqCollect($question, $answer, $pageRef, $sessionId, $created = null) {
	global $wpdb;
	$question = trim(wp_strip_all_tags((string)$question));
	if (mb_strlen($question) < 3) return 0;
	$n = 0;
	foreach (gsmVtxFaqPostsOf($pageRef, $answer) as $postId) {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); IN lists are one %d placeholder per id
		$n += (int)$wpdb->insert($wpdb->prefix . 'gsm_vtx_questions', [
			'created' => $created ?: current_time('mysql'), 'session_id' => (string)$sessionId, 'post_id' => $postId,
			'question' => mb_substr($question, 0, 1000), 'group_key' => gsmVtxRequestGroupKey($question),
		], ['%s', '%s', '%d', '%s', '%s']);
		// phpcs:enable
	}
	return $n;
}

# turned on: older conversations of the last 90 days are read once, so the FAQ has something to show right away.
# Topics and the admin's decisions are kept - the questions are sorted into them again by the next check.
add_action('update_option_gsmVtxFaq', function ($old, $new) { if ($new === '1' && $old !== '1') gsmVtxFaqBackfill(); }, 10, 2);
add_action('add_option_gsmVtxFaq', function ($name, $value) { if ($value === '1') gsmVtxFaqBackfill(); }, 10, 2);
function gsmVtxFaqBackfill($days = 90) {
	global $wpdb;
	gsmVtxCreateFaqTables();
	$table = $wpdb->prefix . 'gsm_vtx_questions';
	// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); IN lists are one %d placeholder per id
	$wpdb->query($wpdb->prepare('TRUNCATE TABLE %i', $table)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- own plugin table, rebuilt from the logs
	// phpcs:enable
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); IN lists are one %d placeholder per id
	$wpdb->query($wpdb->prepare("UPDATE %i SET analyzed = '0000-00-00 00:00:00'", $wpdb->prefix . 'gsm_vtx_faq'));
	// phpcs:enable
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); IN lists are one %d placeholder per id
	$rows = $wpdb->get_results($wpdb->prepare('SELECT session_id, ip_address, chat_log, last_updated FROM %i WHERE last_updated >= %s ORDER BY id', $wpdb->prefix . 'gsm_vtx_sessions', gmdate('Y-m-d', strtotime("-$days days"))));
	// phpcs:enable
	$n = 0;
	foreach ((array)$rows as $row) {
		foreach ((array)json_decode($row->chat_log, true) as $entry) {
			# failed (2.81 'err') and safety-blocked ('sb') questions are not shop questions to answer on a page
			if (!is_array($entry) || empty($entry['q']) || !empty($entry['err']) || !empty($entry['sb'])) continue;
			if (in_array($row->ip_address ?? '', gsmVtxTestIps(), true)) continue; // test visitors (2.82)
			$n += gsmVtxFaqCollect($entry['q'], $entry['r'] ?? '', $entry['pg'] ?? null, $row->session_id, $entry['t'] ?? $row->last_updated);
		}
	}
	update_option('gsmVtxFaqBackfill', ['at' => current_time('mysql'), 'questions' => $n], false);
	return $n;
}

/**
 * Items for the FAQ page:
 * - open: checked items with at least one MISSING topic the admin has not decided yet
 * - pending: items asked by at least N different visitors with questions the AI has not sorted yet (checked automatically)
 * - done: items with decided topics (to look back and undo)
 * - ignored: whole items the admin ignored
 */
function gsmVtxFaqItems($fresh = false) {
	static $items = null;
	if ($items !== null && !$fresh) return $items;
	global $wpdb;
	$items = ['open' => [], 'pending' => [], 'done' => [], 'ignored' => []];
	$q = $wpdb->prefix . 'gsm_vtx_questions';
	$f = $wpdb->prefix . 'gsm_vtx_faq';
	$tt = $wpdb->prefix . 'gsm_vtx_faq_topics';
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); IN lists are one %d placeholder per id
	if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tt)) !== $tt) return $items;
	// phpcs:enable
	$ignored = [];
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); IN lists are one %d placeholder per id
	foreach ((array)$wpdb->get_results($wpdb->prepare("SELECT post_id, changed FROM %i WHERE status = 'ignored' ORDER BY changed DESC", $f)) as $row) $ignored[(int)$row->post_id] = $row->changed;
	// phpcs:enable
	$threshold = gsmVtxFaqThreshold();
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); IN lists are one %d placeholder per id
	$rows = $wpdb->get_results($wpdb->prepare("SELECT post_id, COUNT(DISTINCT session_id) AS visitors, COUNT(*) AS questions, MAX(created) AS last, SUM(topic_id = 0) AS unsorted
		FROM %i GROUP BY post_id HAVING visitors >= %d ORDER BY visitors DESC, last DESC", $q, (int)$threshold));
	// phpcs:enable
	$missing = [];
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); IN lists are one %d placeholder per id
	foreach ((array)$wpdb->get_results($wpdb->prepare("SELECT t.post_id, COUNT(DISTINCT t.id) AS topics, COUNT(DISTINCT q.session_id) AS visitors
		FROM %i t JOIN %i q ON q.topic_id = t.id WHERE t.verdict = 'missing' AND t.decision = '' GROUP BY t.post_id", $tt, $q)) as $row) $missing[(int)$row->post_id] = $row;
	// phpcs:enable
	foreach ((array)$rows as $row) {
		$postId = (int)$row->post_id;
		if (isset($ignored[$postId]) || get_post_status($postId) !== 'publish') continue;
		$info = ['visitors' => (int)$row->visitors, 'questions' => (int)$row->questions, 'last' => $row->last, 'unsorted' => (int)$row->unsorted];
		if (isset($missing[$postId])) $items['open'][$postId] = $info + ['topics' => (int)$missing[$postId]->topics, 'missingVisitors' => (int)$missing[$postId]->visitors];
		elseif ($info['unsorted'] > 0) $items['pending'][$postId] = $info;
	}
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); IN lists are one %d placeholder per id
	foreach ((array)$wpdb->get_results($wpdb->prepare("SELECT post_id, MAX(decided) AS changed, COUNT(*) AS topics FROM %i WHERE decision <> '' GROUP BY post_id ORDER BY changed DESC LIMIT 200", $tt)) as $row) {
	// phpcs:enable
		if (get_post_status((int)$row->post_id) === 'publish') $items['done'][(int)$row->post_id] = ['changed' => $row->changed, 'topics' => (int)$row->topics];
	}
	foreach ($ignored as $postId => $changed) $items['ignored'][$postId] = ['changed' => $changed];
	return $items;
}

function gsmVtxFaqItemsFresh() {
	return gsmVtxFaqItems(true);
}

# number in the menu: items with something missing + items still to be checked by the AI
function gsmVtxFaqOpenCount() {
	$items = gsmVtxFaqItems();
	return count($items['open']) + count($items['pending']);
}

/**
 * Topics of an item with their questions: [id, title, verdict, note, decision, decided, visitors, questions (texts,
 * newest first, unique), last] - most asked first
 */
function gsmVtxFaqTopics($postId) {
	global $wpdb;
	$topics = [];
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); IN lists are one %d placeholder per id
	foreach ((array)$wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE post_id = %d', $wpdb->prefix . 'gsm_vtx_faq_topics', $postId)) as $t) {
	// phpcs:enable
		$topics[(int)$t->id] = ['id' => (int)$t->id, 'title' => $t->title, 'verdict' => $t->verdict, 'note' => $t->note, 'decision' => $t->decision, 'decided' => $t->decided, 'visitors' => [], 'questions' => [], 'last' => ''];
	}
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); IN lists are one %d placeholder per id
	foreach ((array)$wpdb->get_results($wpdb->prepare('SELECT topic_id, question, session_id, created FROM %i WHERE post_id = %d AND topic_id > 0 ORDER BY created DESC LIMIT 1000', $wpdb->prefix . 'gsm_vtx_questions', $postId)) as $q) {
	// phpcs:enable
		$id = (int)$q->topic_id;
		if (!isset($topics[$id])) continue;
		$topics[$id]['visitors'][$q->session_id] = true;
		if (!in_array($q->question, $topics[$id]['questions'], true)) $topics[$id]['questions'][] = $q->question;
		if ($q->created > $topics[$id]['last']) $topics[$id]['last'] = $q->created;
	}
	$topics = array_filter($topics, function ($t) { return $t['questions']; });
	foreach ($topics as &$t) $t['visitors'] = count($t['visitors']);
	unset($t);
	uasort($topics, function ($a, $b) { return [$b['visitors'], $b['last']] <=> [$a['visitors'], $a['last']]; });
	return array_values($topics);
}

function gsmVtxFaqRow($postId) {
	global $wpdb;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); IN lists are one %d placeholder per id
	return $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE post_id = %d', $wpdb->prefix . 'gsm_vtx_faq', $postId));
	// phpcs:enable
}

# the item row (whole item open / ignored, suggestion, when checked) - only the given fields change
function gsmVtxFaqSaveRow($postId, $fields) {
	global $wpdb;
	$row = gsmVtxFaqRow($postId);
	$data = array_merge(['post_id' => (int)$postId, 'status' => $row->status ?? 'open', 'changed' => $row->changed ?? current_time('mysql'), 'analyzed' => $row->analyzed ?? '0000-00-00 00:00:00', 'suggestion' => $row->suggestion ?? ''], $fields);
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); IN lists are one %d placeholder per id
	return (bool)$wpdb->replace($wpdb->prefix . 'gsm_vtx_faq', $data, ['%d', '%s', '%s', '%s', '%s']);
	// phpcs:enable
}

function gsmVtxFaqSetStatus($postId, $status) {
	return gsmVtxFaqSaveRow($postId, ['status' => $status === 'ignored' ? 'ignored' : 'open', 'changed' => current_time('mysql')]);
}

# the admin's decision on a topic: added / ignored / '' (undo); 'missing' = "the AI was wrong, it IS missing"
function gsmVtxFaqDecide($topicId, $decision) {
	global $wpdb;
	$table = $wpdb->prefix . 'gsm_vtx_faq_topics';
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); IN lists are one %d placeholder per id
	if ($decision === 'missing') return false !== $wpdb->update($table, ['verdict' => 'missing', 'decision' => '', 'decided' => '0000-00-00 00:00:00'], ['id' => (int)$topicId]);
	// phpcs:enable
	if (!in_array($decision, ['added', 'ignored', ''], true)) return false;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); IN lists are one %d placeholder per id
	return false !== $wpdb->update($table, ['decision' => $decision, 'decided' => $decision === '' ? '0000-00-00 00:00:00' : current_time('mysql')], ['id' => (int)$topicId]);
	// phpcs:enable
}

/**
 * What the AI reads about an item: title, type, readable text (page-builder text kept) and for products the price and
 * the attributes - they are on the product page even though they are not in the description
 */
function gsmVtxFaqPageText($post) {
	$out = wp_trim_words(gsmVtxPostPlainText($post), 1500);
	if ($post->post_type === 'product' && function_exists('wc_get_product') && ($product = wc_get_product($post->ID))) {
		$extra = [];
		$price = trim(html_entity_decode(wp_strip_all_tags($product->get_price_html()), ENT_QUOTES, 'UTF-8'));
		if ($price !== '') $extra[] = 'Price: ' . $price;
		$extra[] = 'Stock: ' . ($product->is_in_stock() ? 'in stock' : 'out of stock');
		foreach ($product->get_attributes() as $attribute) {
			$values = $attribute->is_taxonomy() ? wc_get_product_terms($post->ID, $attribute->get_name(), ['fields' => 'names']) : $attribute->get_options();
			if ($values) $extra[] = wc_attribute_label($attribute->get_name()) . ': ' . implode(', ', $values);
		}
		if ($product->get_weight()) $extra[] = 'Weight: ' . $product->get_weight() . ' ' . get_option('woocommerce_weight_unit');
		$out = implode("\n", $extra) . "\n\n" . $out;
	}
	return trim($out);
}

/**
 * The AI check of one item (2.79): new questions into topics (existing ones reused), each NEW topic sorted on_page /
 * missing / other. Existing topics keep their verdict and the admin's decision. Returns ['ok', 'error', 'topics' => n].
 */
function gsmVtxFaqAnalyze($postId) {
	global $wpdb;
	$post = get_post($postId);
	if (!$post) return ['ok' => false, 'error' => __('no post', 'gsm-ai-vortex-chatbox')];
	$qt = $wpdb->prefix . 'gsm_vtx_questions';
	$tt = $wpdb->prefix . 'gsm_vtx_faq_topics';
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); IN lists are one %d placeholder per id
	$new = $wpdb->get_results($wpdb->prepare('SELECT id, question FROM %i WHERE post_id = %d AND topic_id = 0 ORDER BY created LIMIT 80', $qt, $postId));
	// phpcs:enable
	if (!$new) { gsmVtxFaqSaveRow($postId, ['analyzed' => current_time('mysql')]); return ['ok' => true, 'topics' => 0]; }
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); IN lists are one %d placeholder per id
	$existing = $wpdb->get_results($wpdb->prepare('SELECT id, title, verdict FROM %i WHERE post_id = %d ORDER BY id', $tt, $postId));
	// phpcs:enable
	# 2.93: the instruction lives in the GSM Vortex brain (Worker) - only the page and the questions are sent
	$result = gsmVtxBrainFaq('analyze', [
		'title' => $post->post_title,
		'type' => get_post_type($post),
		'page_text' => gsmVtxFaqPageText($post),
		'existing' => array_map(function ($t) { return ['id' => (int)$t->id, 'title' => $t->title]; }, $existing),
		'questions' => array_map(function ($q) { return gsmVtxSafetyMaskPersonal(mb_substr($q->question, 0, 400)); }, $new),
	]);
	if ($result === null) return ['ok' => false, 'error' => __('The GSM Vortex service could not be reached - try again in a few minutes.', 'gsm-ai-vortex-chatbox')];
	if (!$result['ok']) return ['ok' => false, 'error' => $result['error'] ?: __('The AI did not answer.', 'gsm-ai-vortex-chatbox')];
	$json = $result['text'];
	if (preg_match('/\{.*\}/s', $json, $m)) $json = $m[0];
	$data = json_decode($json, true);
	if (!is_array($data) || !isset($data['questions']) || !is_array($data['questions'])) return ['ok' => false, 'error' => __('The AI answer could not be read - try again.', 'gsm-ai-vortex-chatbox')];
	# topic keys: E<id> = existing topic of this item; A, B... = new topics, created only when a question uses them
	$keys = [];
	foreach ($existing as $t) $keys['E' . (int)$t->id] = (int)$t->id;
	$newTopics = [];
	foreach ((array)($data['topics'] ?? []) as $topic) if (is_array($topic) && isset($topic['key'])) $newTopics[(string)$topic['key']] = $topic;
	$assigned = [];
	$created = 0;
	foreach ($data['questions'] as $item) {
		if (!is_array($item)) continue;
		$question = $new[(int)($item['n'] ?? 0) - 1] ?? null;
		$key = (string)($item['topic'] ?? '');
		if (!$question || isset($assigned[(int)$question->id])) continue;
		if (!isset($keys[$key])) {
			$topic = $newTopics[$key] ?? null;
			$title = $topic ? trim(sanitize_text_field((string)($topic['title'] ?? ''))) : '';
			if ($title === '') continue;
			$verdict = in_array($topic['verdict'] ?? '', ['on_page', 'missing', 'other'], true) ? $topic['verdict'] : 'missing';
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); IN lists are one %d placeholder per id
			$wpdb->insert($tt, ['post_id' => (int)$postId, 'title' => mb_substr($title, 0, 190), 'verdict' => $verdict, 'note' => mb_substr(sanitize_textarea_field((string)($topic['note'] ?? '')), 0, 1000), 'created' => current_time('mysql')], ['%d', '%s', '%s', '%s', '%s']);
			// phpcs:enable
			$keys[$key] = (int)$wpdb->insert_id;
			$created++;
		}
		$assigned[(int)$question->id] = true;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); IN lists are one %d placeholder per id
		$wpdb->update($qt, ['topic_id' => $keys[$key]], ['id' => (int)$question->id]);
		// phpcs:enable
	}
	# questions the AI skipped go to one "not sorted" topic (so they are not sent again and again)
	$left = array_filter($new, function ($q) use ($assigned) { return !isset($assigned[(int)$q->id]); });
	if ($left) {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); IN lists are one %d placeholder per id
		$wpdb->insert($tt, ['post_id' => (int)$postId, 'title' => __('Not sorted by the AI', 'gsm-ai-vortex-chatbox'), 'verdict' => 'other', 'note' => '', 'created' => current_time('mysql')], ['%d', '%s', '%s', '%s', '%s']);
		// phpcs:enable
		$restId = (int)$wpdb->insert_id;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); IN lists are one %d placeholder per id
		foreach ($left as $q) $wpdb->update($qt, ['topic_id' => $restId], ['id' => (int)$q->id]);
		// phpcs:enable
	}
	gsmVtxFaqSaveRow($postId, ['analyzed' => current_time('mysql')]);
	return ['ok' => true, 'topics' => $created];
}

# "Check again": the AI sorts all questions of the item from scratch; the admin's decided topics stay as they are
function gsmVtxFaqReanalyze($postId) {
	global $wpdb;
	$tt = $wpdb->prefix . 'gsm_vtx_faq_topics';
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); IN lists are one %d placeholder per id
	$undecided = array_map('intval', $wpdb->get_col($wpdb->prepare("SELECT id FROM %i WHERE post_id = %d AND decision = ''", $tt, $postId)));
	// phpcs:enable
	if ($undecided) {
		$in = implode(', ', array_fill(0, count($undecided), '%d')); // one placeholder per id
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); IN lists are one %d placeholder per id
		$wpdb->query($wpdb->prepare("UPDATE %i SET topic_id = 0 WHERE topic_id IN ($in)", array_merge([$wpdb->prefix . 'gsm_vtx_questions'], $undecided)));
		// phpcs:enable
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own plugin table (created by this plugin, no WP API for it), results are not cached on purpose (live data); table names from $wpdb->prefix, values through prepare(); IN lists are one %d placeholder per id
		$wpdb->query($wpdb->prepare("DELETE FROM %i WHERE id IN ($in)", array_merge([$tt], $undecided)));
		// phpcs:enable
	}
	return gsmVtxFaqAnalyze($postId);
}

# in the background: up to 3 items an hour are checked, so the list and the menu number are ready when the admin looks
add_action('init', function () {
	if (gsmVtxFaqEnabled() && !wp_next_scheduled('gsm_vtx_faq_analyze')) wp_schedule_event(time() + 300, 'hourly', 'gsm_vtx_faq_analyze');
});
add_action('gsm_vtx_faq_analyze', 'gsmVtxFaqAnalyzeTick');
function gsmVtxFaqAnalyzeTick($limit = 3) {
	if (!gsmVtxFaqEnabled()) return 0;
	$n = 0;
	foreach (array_slice(array_keys(gsmVtxFaqItemsFresh()['pending']), 0, $limit) as $postId) {
		if (gsmVtxFaqAnalyze($postId)['ok']) $n++;
	}
	return $n;
}

# the AI suggestion: answers for the MISSING topics only, from the page text; unknown facts stay "[fill in: ...]"
function gsmVtxFaqGenerate($postId) {
	$post = get_post($postId);
	if (!$post) return ['ok' => false, 'error' => __('no post', 'gsm-ai-vortex-chatbox')];
	$topics = [];
	foreach (gsmVtxFaqTopics($postId) as $t) {
		if ($t['verdict'] !== 'missing' || $t['decision'] !== '') continue;
		$topics[] = ['title' => $t['title'], 'note' => $t['note'], 'questions' => array_map('gsmVtxSafetyMaskPersonal', array_slice($t['questions'], 0, 3))];
	}
	if (!$topics) return ['ok' => false, 'error' => __('Nothing is missing on this page.', 'gsm-ai-vortex-chatbox')];
	$result = gsmVtxBrainFaq('suggest', ['title' => $post->post_title, 'type' => get_post_type($post), 'page_text' => gsmVtxFaqPageText($post), 'topics' => $topics]);
	if ($result === null) return ['ok' => false, 'error' => __('The GSM Vortex service could not be reached - try again in a few minutes.', 'gsm-ai-vortex-chatbox')];
	if (!$result['ok']) return ['ok' => false, 'error' => $result['error'] ?: __('The AI did not answer.', 'gsm-ai-vortex-chatbox')];
	$suggestion = trim($result['text']);
	gsmVtxFaqSaveRow($postId, ['suggestion' => $suggestion]);
	return ['ok' => true, 'text' => $suggestion];
}

# ---------- admin: menu (with the number of items to check), page, marks in post lists and on edit screens ----------

add_action('admin_menu', function () {
	if (!gsmVtxFaqEnabled()) return;
	$open = gsmVtxFaqOpenCount();
	$label = __('FAQ', 'gsm-ai-vortex-chatbox') . ($open ? ' <span class="awaiting-mod count-' . (int)$open . ' gsm-vtx-menu-count"><span class="pending-count">' . (int)$open . '</span></span>' : '');
	add_submenu_page('gsm-vertex-ai-settings', __('Customer questions (FAQ)', 'gsm-ai-vortex-chatbox'), $label, 'gsm_vtx_faq', 'gsm-vtx-faq', 'gsmVtxFaqPageHtml');
}, 21);

function gsmVtxFaqUrl($postId = 0, $view = '') {
	return add_query_arg(array_filter(['page' => 'gsm-vtx-faq', 'item' => $postId ?: null, 'view' => $view ?: null]), admin_url('admin.php'));
}

# post lists: "⚠ Customer questions (N)" next to the title -> the item in the FAQ (only something really missing)
add_filter('display_post_states', function ($states, $post) {
	if (!gsmVtxFaqEnabled() || !gsmVtxCan('faq')) return $states;
	$open = gsmVtxFaqItems()['open'][$post->ID] ?? null;
	if ($open) $states['gsm_vtx_faq'] = '<a class="gsm-vtx-faq-mark" href="' . esc_url(gsmVtxFaqUrl($post->ID)) . '" style="color:#b45309;font-weight:600;text-decoration:none;">⚠ ' . esc_html(sprintf(/* translators: %d: number of open topics */ __('Customer questions (%d)', 'gsm-ai-vortex-chatbox'), $open['topics'])) . '</a>';
	return $states;
}, 10, 2);

# edit screen: one short notice -> the FAQ (nothing else on the edit screen)
add_action('admin_notices', function () {
	if (!gsmVtxFaqEnabled() || !gsmVtxCan('faq')) return;
	$screen = get_current_screen();
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view parameter (the post being edited)
	if (!$screen || $screen->base !== 'post' || empty($_GET['post'])) return;
	$editId = absint(wp_unslash($_GET['post']));
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	$open = gsmVtxFaqItems()['open'][$editId] ?? null;
	if (!$open) return;
	/* translators: %d: number of topics */
	echo '<div class="notice notice-warning gsm-vtx-notice"><p>⚠ ' . esc_html(sprintf(_n('Visitors asked the chat about %d thing that is not on this page.', 'Visitors asked the chat about %d things that are not on this page.', $open['topics'], 'gsm-ai-vortex-chatbox'), $open['topics']))
		. ' <a href="' . esc_url(gsmVtxFaqUrl($editId)) . '"><strong>' . esc_html__('See the questions in GSM Vortex FAQ →', 'gsm-ai-vortex-chatbox') . '</strong></a></p></div>';
});

# AJAX (admin only): analyze / reanalyze / topic decision / whole item ignore + back / generate / save the suggestion
add_action('wp_ajax_gsm_vtx_faq', function () {
	check_ajax_referer('gsm_vtx_faq', 'nonce');
	if (!gsmVtxCan('faq')) wp_send_json_error();
	$postId = absint(wp_unslash($_POST['post'] ?? 0));
	if (!$postId || !get_post($postId)) wp_send_json_error(['message' => __('no post', 'gsm-ai-vortex-chatbox')]);
	$count = function () { gsmVtxFaqItemsFresh(); return gsmVtxFaqOpenCount(); };
	switch ($_POST['do'] ?? '') {
		case 'analyze':
		case 'reanalyze':
			$r = $_POST['do'] === 'reanalyze' ? gsmVtxFaqReanalyze($postId) : gsmVtxFaqAnalyze($postId);
			if (!$r['ok']) wp_send_json_error(['message' => $r['error']]);
			$open = $count();
			wp_send_json_success(['html' => gsmVtxFaqItemHtml($postId), 'open' => $open]);
		case 'topic':
			$topicId = absint(wp_unslash($_POST['topic'] ?? 0));
			$owner = (int)$GLOBALS['wpdb']->get_var($GLOBALS['wpdb']->prepare("SELECT post_id FROM {$GLOBALS['wpdb']->prefix}gsm_vtx_faq_topics WHERE id = %d", $topicId));
			if ($owner !== $postId || !gsmVtxFaqDecide($topicId, sanitize_key($_POST['decision'] ?? ''))) wp_send_json_error();
			$open = $count();
			wp_send_json_success(['html' => gsmVtxFaqItemHtml($postId, sanitize_key($_POST['view'] ?? '')), 'open' => $open]);
		case 'ignore':
		case 'unignore':
			gsmVtxFaqSetStatus($postId, $_POST['do'] === 'ignore' ? 'ignored' : 'open');
			wp_send_json_success(['open' => $count()]);
		case 'generate':
			$r = gsmVtxFaqGenerate($postId);
			$r['ok'] ? wp_send_json_success(['text' => $r['text']]) : wp_send_json_error(['message' => $r['error']]);
		case 'save':
			gsmVtxFaqSaveRow($postId, ['suggestion' => sanitize_textarea_field(wp_unslash($_POST['text'] ?? ''))]);
			wp_send_json_success();
	}
	wp_send_json_error();
});

# one topic row: title, how many asked, the questions, the AI note, the buttons for this view
function gsmVtxFaqTopicHtml($t, $buttons) {
	$more = count($t['questions']) - 3;
	$h = '<li class="gsm-vtx-faq-topic is-' . esc_attr($t['verdict']) . '" data-topic="' . (int)$t['id'] . '">';
	$h .= '<div class="gsm-vtx-faq-topic-main"><strong>' . esc_html($t['title']) . '</strong>';
	$h .= ' <span class="gsm-vtx-faq-visitors">' . esc_html(sprintf(/* translators: %d: number of visitors */ _n('%d visitor', '%d visitors', $t['visitors'], 'gsm-ai-vortex-chatbox'), $t['visitors'])) . '</span>';
	$h .= '<div class="gsm-vtx-faq-asked">' . esc_html('„' . implode('“ · „', array_slice($t['questions'], 0, 3)) . '“') . ($more > 0 ? ' <em>' . esc_html(sprintf(/* translators: %d: number of more questions */ __('+%d more', 'gsm-ai-vortex-chatbox'), $more)) . '</em>' : '') . '</div>';
	if ($t['note'] !== '') $h .= '<div class="gsm-vtx-faq-note">' . esc_html($t['verdict'] === 'on_page' ? '„' . $t['note'] . '“' : $t['note']) . '</div>';
	$h .= '</div><div class="gsm-vtx-faq-topic-actions">';
	foreach ($buttons as $decision => $b) $h .= '<button type="button" class="' . esc_attr($b[1]) . ' gsm-vtx-faq-decide" data-decision="' . esc_attr($decision) . '">' . esc_html($b[0]) . '</button>';
	return $h . '</div></li>';
}

/**
 * The card of one item. $view: '' (to check) or 'done'. To check: missing topics with their buttons, the suggestion,
 * then (closed) what the AI found already on the page / not for this page. Done: decided topics with "Undo".
 */
function gsmVtxFaqItemHtml($postId, $view = '') {
	$post = get_post($postId);
	if (!$post) return '';
	$items = gsmVtxFaqItems();
	$row = gsmVtxFaqRow($postId);
	$info = $items['open'][$postId] ?? $items['pending'][$postId] ?? null;
	$topics = gsmVtxFaqTopics($postId);
	$typeObj = get_post_type_object($post->post_type);
	$fmt = get_option('date_format');
	$isPending = $view === '' && isset($items['pending'][$postId]);
	ob_start(); ?>
	<section class="gsm-vtx-card gsm-vtx-faq-item<?php echo $isPending ? ' is-pending' : ''; ?>" id="gsm-vtx-faq-<?php echo (int)$postId; ?>" data-post="<?php echo (int)$postId; ?>" data-view="<?php echo esc_attr($view); ?>">
		<header class="gsm-vtx-faq-head">
			<div>
				<span class="gsm-vtx-faq-type"><?php echo esc_html($typeObj ? $typeObj->labels->singular_name : $post->post_type); ?></span>
				<h2><a href="<?php echo esc_url(get_permalink($post)); ?>" target="_blank" rel="noopener"><?php echo esc_html($post->post_title); ?></a></h2>
				<p class="gsm-vtx-faq-meta"><?php
					/* translators: 1: visitors, 2: questions, 3: date of the last question */
					if ($info) echo esc_html(sprintf(_n('%1$d visitor asked · %2$d questions · last %3$s', '%1$d visitors asked · %2$d questions · last %3$s', $info['visitors'], 'gsm-ai-vortex-chatbox'), $info['visitors'], $info['questions'], date_i18n($fmt, strtotime($info['last']))));
					if ($row && $row->analyzed > '0000-00-00 00:00:00' && !$isPending) echo ' · ' . esc_html(sprintf(/* translators: %s: date */ __('checked by the AI %s', 'gsm-ai-vortex-chatbox'), date_i18n($fmt, strtotime($row->analyzed))));
				?></p>
			</div>
			<div class="gsm-vtx-faq-actions">
				<a class="button" href="<?php echo esc_url(get_edit_post_link($postId, 'raw')); ?>" target="_blank" rel="noopener"><span class="dashicons dashicons-edit" aria-hidden="true"></span> <?php esc_html_e('Edit the item', 'gsm-ai-vortex-chatbox'); ?></a>
				<?php if ($view === ''): ?><button type="button" class="button-link gsm-vtx-faq-ignore-item"><?php esc_html_e('Ignore the whole item', 'gsm-ai-vortex-chatbox'); ?></button><?php endif; ?>
			</div>
		</header>
		<?php if ($isPending): ?>
			<p class="gsm-vtx-faq-checking"><span class="spinner is-active" aria-hidden="true"></span> <?php esc_html_e('The AI is reading the page and sorting the questions...', 'gsm-ai-vortex-chatbox'); ?> <button type="button" class="button-link gsm-vtx-faq-analyze"><?php esc_html_e('Check now', 'gsm-ai-vortex-chatbox'); ?></button></p>
		<?php elseif ($view === 'done'):
			$decided = array_filter($topics, function ($t) { return $t['decision'] !== ''; }); ?>
			<ul class="gsm-vtx-faq-topics">
				<?php
				foreach ($decided as $t) echo wp_kses(gsmVtxFaqTopicHtml(array_merge($t, ['note' => '']), ['' => [($t['decision'] === 'added' ? '✓ ' . __('Added', 'gsm-ai-vortex-chatbox') : __('Ignored', 'gsm-ai-vortex-chatbox')) . ' · ' . __('Undo', 'gsm-ai-vortex-chatbox'), 'button-link']]), gsmVtxAllowedHtml()); ?>
			</ul>
		<?php else:
			$missing = array_filter($topics, function ($t) { return $t['verdict'] === 'missing' && $t['decision'] === ''; });
			$onPage = array_filter($topics, function ($t) { return $t['verdict'] === 'on_page' && $t['decision'] === ''; });
			$other = array_filter($topics, function ($t) { return $t['verdict'] === 'other' && $t['decision'] === ''; }); ?>
			<h3 class="gsm-vtx-faq-h"><span class="gsm-vtx-faq-dot is-missing" aria-hidden="true"></span><?php /* translators: %d: number of topics */ echo esc_html(sprintf(__('Missing on the page (%d)', 'gsm-ai-vortex-chatbox'), count($missing))); ?></h3>
			<?php if ($missing): ?>
				<ul class="gsm-vtx-faq-topics">
					<?php
					foreach ($missing as $t) echo wp_kses(gsmVtxFaqTopicHtml($t, ['added' => ['✓ ' . __('Added to the page', 'gsm-ai-vortex-chatbox'), 'button button-primary'], 'ignored' => [__('Ignore', 'gsm-ai-vortex-chatbox'), 'button']]), gsmVtxAllowedHtml()); ?>
				</ul>
				<div class="gsm-vtx-faq-fix">
					<div class="gsm-vtx-faq-fix-head">
						<strong><?php esc_html_e('Text to add to the page', 'gsm-ai-vortex-chatbox'); ?></strong>
						<span class="description"><?php esc_html_e('The AI writes answers for the missing topics from the page text - fill in what is in [brackets], copy it into the page yourself, then click "Added to the page". Nothing is changed on your site.', 'gsm-ai-vortex-chatbox'); ?></span>
					</div>
					<textarea rows="<?php echo !empty($row->suggestion) ? 8 : 3; ?>" class="large-text gsm-vtx-faq-text" placeholder="<?php esc_attr_e('Click "Write the text" - or write your own notes here.', 'gsm-ai-vortex-chatbox'); ?>"><?php echo esc_textarea($row->suggestion ?? ''); ?></textarea>
					<p class="gsm-vtx-faq-fix-actions">
						<button type="button" class="button gsm-vtx-faq-generate"><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span> <?php echo esc_html(!empty($row->suggestion) ? __('Write again', 'gsm-ai-vortex-chatbox') : __('Write the text', 'gsm-ai-vortex-chatbox')); ?></button>
						<button type="button" class="button gsm-vtx-faq-copy"><span class="dashicons dashicons-clipboard" aria-hidden="true"></span> <?php esc_html_e('Copy', 'gsm-ai-vortex-chatbox'); ?></button>
						<span class="gsm-vtx-faq-status" aria-live="polite"></span>
					</p>
				</div>
			<?php else: ?>
				<p class="gsm-vtx-faq-none"><?php esc_html_e('Nothing is missing - everything visitors asked is already on the page or is not for this page.', 'gsm-ai-vortex-chatbox'); ?></p>
			<?php endif; ?>
			<?php foreach (['on_page' => [$onPage, /* translators: %d: number of topics */ __('Already on the page (%d) - visitors did not read it', 'gsm-ai-vortex-chatbox')], 'other' => [$other, /* translators: %d: number of topics */ __('Not for this page (%d) - personal orders, bargaining, other products', 'gsm-ai-vortex-chatbox')]] as $verdict => [$list, $label]): if (!$list) continue; ?>
				<details class="gsm-vtx-faq-more">
					<summary><span class="gsm-vtx-faq-dot is-<?php echo esc_attr($verdict); ?>" aria-hidden="true"></span><?php echo esc_html(sprintf($label, count($list))); ?></summary>
					<ul class="gsm-vtx-faq-topics">
						<?php
						foreach ($list as $t) echo wp_kses(gsmVtxFaqTopicHtml($t, ['missing' => [__('It is missing', 'gsm-ai-vortex-chatbox'), 'button-link']]), gsmVtxAllowedHtml()); ?>
					</ul>
				</details>
			<?php endforeach; ?>
			<p class="gsm-vtx-faq-recheck"><button type="button" class="button-link gsm-vtx-faq-reanalyze"><?php esc_html_e('Check again', 'gsm-ai-vortex-chatbox'); ?></button> <span class="description"><?php esc_html_e('after you changed the page - your decisions stay', 'gsm-ai-vortex-chatbox'); ?></span></p>
		<?php endif; ?>
	</section>
	<?php
	return ob_get_clean();
}

# the FAQ page
function gsmVtxFaqPageHtml() {
	$items = gsmVtxFaqItems();
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view parameters
	$view = sanitize_key(wp_unslash($_GET['view'] ?? ''));
	$view = in_array($view, ['done', 'ignored'], true) ? $view : '';
	$focus = absint(wp_unslash($_GET['item'] ?? 0));
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	$fmt = get_option('date_format');
	$backfill = get_option('gsmVtxFaqBackfill');
	$tabs = ['' => [__('To check', 'gsm-ai-vortex-chatbox'), count($items['open']) + count($items['pending'])], 'done' => [__('Done', 'gsm-ai-vortex-chatbox'), count($items['done'])], 'ignored' => [__('Ignored items', 'gsm-ai-vortex-chatbox'), count($items['ignored'])]];
	?>
	<div class="wrap gsm-vtx-space gsm-vtx-stats gsm-vtx-faq"<?php gsmVtxThemeAttrs(); ?>>
		<div class="gsm-vtx-hero">
			<div class="gsm-vtx-hero-logo" aria-hidden="true"><span class="gsm-vtx-orbit"></span><img src="<?php echo esc_url(plugins_url('assets/images/gsm-vortex-icon-spin.svg', GSM_VTX_FILE)); ?>" alt=""></div>
			<div class="gsm-vtx-hero-text">
				<p class="gsm-vtx-kicker"><?php esc_html_e('Flight log · Customer questions', 'gsm-ai-vortex-chatbox'); ?></p>
				<h1><?php esc_html_e('FAQ', 'gsm-ai-vortex-chatbox'); ?></h1>
				<p class="gsm-vtx-hero-desc"><?php
					/* translators: %d: minimum number of different visitors */
					echo esc_html(sprintf(__('What visitors asked the chat about a page or product and could not find there (at least %d different visitors). The AI sorts the questions - you only decide about what is really missing.', 'gsm-ai-vortex-chatbox'), gsmVtxFaqThreshold())); ?></p>
			</div>
			<div class="gsm-vtx-hero-actions"><?php gsmVtxRenderThemePicker(); ?></div>
		</div>
		<hr class="wp-header-end">
		<?php if (!gsmVtxFaqEnabled()): ?>
			<div class="notice notice-warning gsm-vtx-notice"><p><?php esc_html_e('The FAQ feature is off - turn it on in Settings > Features.', 'gsm-ai-vortex-chatbox'); ?></p></div>
		<?php endif; ?>
		<nav class="gsm-vtx-stats-tabs">
			<?php foreach ($tabs as $key => [$label, $n]): ?>
				<a href="<?php echo esc_url(gsmVtxFaqUrl(0, $key)); ?>" class="gsm-vtx-stats-tab<?php echo $view === $key ? ' is-current' : ''; ?>"><?php echo esc_html($label); ?> <span class="gsm-vtx-faq-count"><?php echo (int)$n; ?></span></a>
			<?php endforeach; ?>
		</nav>

		<?php
		$list = $view === '' ? array_keys($items['open'] + $items['pending']) : array_keys($items[$view]);
		if (!$list): ?>
			<div class="gsm-vtx-card gsm-vtx-faq-empty"><p><?php echo esc_html($view === '' ? __('Nothing to check - nothing is missing on your pages, or not enough visitors asked yet.', 'gsm-ai-vortex-chatbox') : __('Nothing here yet.', 'gsm-ai-vortex-chatbox')); ?></p>
				<?php if ($backfill && $view === ''): ?><p class="description"><?php /* translators: %d: number of questions */ echo esc_html(sprintf(__('Older conversations read when the feature was turned on: %d questions about specific pages.', 'gsm-ai-vortex-chatbox'), (int)$backfill['questions'])); ?></p><?php endif; ?></div>
		<?php endif; ?>

		<div class="gsm-vtx-faq-list">
			<?php foreach ($list as $postId):
				if ($view === 'ignored'):
					$post = get_post($postId); if (!$post) continue; ?>
					<section class="gsm-vtx-card gsm-vtx-faq-item is-ignored" id="gsm-vtx-faq-<?php echo (int)$postId; ?>" data-post="<?php echo (int)$postId; ?>">
						<header class="gsm-vtx-faq-head"><div><h2><a href="<?php echo esc_url(get_permalink($post)); ?>" target="_blank" rel="noopener"><?php echo esc_html($post->post_title); ?></a></h2>
							<p class="gsm-vtx-faq-meta"><?php /* translators: %s: date */ echo esc_html(sprintf(__('Ignored on %s', 'gsm-ai-vortex-chatbox'), date_i18n($fmt, strtotime($items['ignored'][$postId]['changed'])))); ?></p></div>
							<div class="gsm-vtx-faq-actions"><button type="button" class="button gsm-vtx-faq-unignore"><?php esc_html_e('Show again', 'gsm-ai-vortex-chatbox'); ?></button></div></header>
					</section>
				<?php else: echo wp_kses(gsmVtxFaqItemHtml($postId, $view), gsmVtxAllowedHtml()); endif;
			endforeach; ?>
		</div>
		<?php gsmVtxRenderBrandBar(); ?>
	</div>
	<?php gsmVtxAdminJs('admin-faq.js', 'gsmVtxFaqPage', ['ajax' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('gsm_vtx_faq'), 'focus' => (int)$focus, 'T' => ['working' => __('The AI is writing...', 'gsm-ai-vortex-chatbox'), 'failed' => __('Could not do it:', 'gsm-ai-vortex-chatbox'), 'copied' => __('Copied - paste it into the page.', 'gsm-ai-vortex-chatbox'), 'saved' => __('Saved.', 'gsm-ai-vortex-chatbox'), 'again' => __('Write again', 'gsm-ai-vortex-chatbox'), 'confirmIgnore' => __('Ignore everything visitors ask about this item, now and later? You can show it again under "Ignored items".', 'gsm-ai-vortex-chatbox')]]); ?>
	<?php
	gsmVtxRenderThemeScript();
}
