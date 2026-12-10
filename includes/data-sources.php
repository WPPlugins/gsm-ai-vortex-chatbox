<?php
/**
 * Custom data sources (3.1.67): GET routes of the site's own REST API as extra data for the chat - leaderboards,
 * timetables, locations, stats, anything a theme or plugin already serves as JSON.
 *
 * - The admin adds a route path (fixed values for route parameters, optional query string) in Settings > Knowledge.
 * - The route is called inside WordPress (rest_do_request, no HTTP) and ALWAYS as a visitor (user 0): an administrator
 *   gets the same data as anyone else, and the route's own permission check decides.
 * - "Always" sources go with every question; "By topic" sources when the question has one of their words, or when the
 *   GSM Vortex brain picks them from their description (sent with the search words call - no extra AI call).
 * - The JSON is cleaned (no _links, no HTML) and cut to the source's limit with a "_truncated" note; the result is
 *   cached for the source's minutes (0 = no cache, for sites with their own cache).
 * - It goes to the AI inside DATABASE as "site_data" - the owner's own AI key pays for those tokens.
 */

if (!defined('ABSPATH')) exit;

const GSM_VTX_DS_MAX = 10; // sources per site
const GSM_VTX_DS_BUDGET = 24000; // characters of all sources in one question

add_action('admin_init', function () {
	register_setting('gsmVtxSettingsGroup', 'gsmVtxDataSources', ['type' => 'array', 'default' => [], 'sanitize_callback' => 'gsmVtxSanitizeDataSources']);
});

# a changed source must not answer from the old cache
add_action('update_option_gsmVtxDataSources', function ($old, $new) {
	foreach ([$old, $new] as $list) foreach ((array)$list as $src) if (is_array($src) && !empty($src['path'])) delete_transient(gsmVtxDataSourceCacheKey($src));
}, 10, 2);

/** Saved sources, cleaned: [{id, label, path, desc, words, mode, limit, cache, on}]. */
function gsmVtxDataSources() {
	$list = get_option('gsmVtxDataSources', []);
	return is_array($list) ? gsmVtxSanitizeDataSources($list) : [];
}

/** Sanitize callback (also used on read; options.php already unslashed the form): bad rows dropped, numbers in range, ids unique. */
function gsmVtxSanitizeDataSources($value) {
	$out = [];
	$ids = [];
	foreach (array_values((array)$value) as $row) {
		if (!is_array($row) || count($out) >= GSM_VTX_DS_MAX) continue;
		$path = gsmVtxDataSourceCleanPath((string)($row['path'] ?? ''));
		if ($path === '') continue;
		$label = sanitize_text_field((string)($row['label'] ?? ''));
		$label = mb_substr($label !== '' ? $label : $path, 0, 60);
		$id = sanitize_key((string)($row['id'] ?? ''));
		if ($id === '' || isset($ids[$id])) {
			$id = trim(substr(sanitize_key(preg_replace('/\s+/', '-', remove_accents($label))), 0, 24), '-_') ?: 'source';
			$base = $id;
			for ($n = 2; isset($ids[$id]); $n++) $id = $base . '-' . $n;
		}
		$ids[$id] = true;
		$limit = (int)($row['limit'] ?? 4000);
		$cache = (int)($row['cache'] ?? 5);
		$out[] = [
			'id' => $id,
			'label' => $label,
			'path' => $path,
			'desc' => mb_substr(sanitize_text_field((string)($row['desc'] ?? '')), 0, 200),
			'words' => mb_substr(sanitize_text_field((string)($row['words'] ?? '')), 0, 300),
			'mode' => ($row['mode'] ?? '') === 'always' ? 'always' : 'topic',
			'limit' => max(500, min(20000, $limit ?: 4000)),
			'cache' => max(0, min(1440, $cache)),
			'on' => !empty($row['on']),
		];
	}
	return $out;
}

/**
 * Route path as typed by the admin -> "/namespace/v1/route?key=value" or '' (not a path we call). Full site URLs of the
 * REST API are accepted and cut to the route (".../wp-json/ns/v1/x" -> "/ns/v1/x").
 */
function gsmVtxDataSourceCleanPath($path) {
	$path = trim((string)$path);
	if ($path === '') return '';
	$restBase = untrailingslashit(rest_url());
	if (stripos($path, $restBase) === 0) $path = substr($path, strlen($restBase));
	elseif (preg_match('~/wp-json(/.*)$~i', $path, $m)) $path = $m[1];
	elseif (preg_match('~[?&]rest_route=([^&]+)~', $path, $m)) $path = rawurldecode($m[1]);
	$path = '/' . ltrim($path, '/');
	if (strlen($path) > 300 || strpos($path, '..') !== false || !preg_match('#^/[A-Za-z0-9/_\-.~%]+(\?[A-Za-z0-9_\-.~%=&\[\]+,:]*)?$#', $path)) return '';
	return $path;
}

/** [route path, query params] of a cleaned path. */
function gsmVtxDataSourceSplit($path) {
	$parts = explode('?', $path, 2);
	$query = [];
	if (isset($parts[1])) wp_parse_str($parts[1], $query);
	return [untrailingslashit($parts[0]) ?: '/', $query];
}

/**
 * Is $route a registered route that answers GET, and not one we never call (the root index, batch requests, this
 * plugin's own routes)? Returns the matched route pattern or ''.
 */
function gsmVtxDataSourceRoute($route) {
	if ($route === '/' || preg_match('~^/(batch/|gsm-vtx)~i', $route)) return '';
	foreach (rest_get_server()->get_routes() as $pattern => $handlers) {
		if (!preg_match('@^' . $pattern . '$@i', $route)) continue;
		foreach ((array)$handlers as $h) {
			if (!empty($h['methods']['GET'])) return (string)$pattern;
		}
	}
	return '';
}

/**
 * GET routes the admin can pick from without typing parameters (no "(?P<id>...)" in the pattern), WordPress core and
 * WooCommerce left out - their content is in "Context routes" already. Sorted, max 200.
 */
function gsmVtxDataSourceSuggestions() {
	$list = [];
	foreach (rest_get_server()->get_routes() as $pattern => $handlers) {
		if (strpos($pattern, '(') !== false || substr_count($pattern, '/') < 2) continue;
		if (preg_match('~^/(wp/|wp-|oembed/|wc/|wc-|wc-analytics|batch/|gsm-vtx|wordfence|yoast/|wpml|regenerate-thumbnails)~i', $pattern)) continue;
		foreach ((array)$handlers as $h) {
			if (!empty($h['methods']['GET'])) { $list[] = $pattern; break; }
		}
	}
	sort($list);
	return array_slice(array_values(array_unique($list)), 0, 200);
}

function gsmVtxDataSourceCacheKey(array $src) {
	return 'gsm_vtx_ds_' . md5((string)($src['path'] ?? '') . '|' . (int)($src['limit'] ?? 0));
}

/**
 * Data of one source: ['ok' => true, 'data' => mixed, 'chars' => n, 'truncated' => bool] or ['ok' => false,
 * 'status' => n, 'error' => text]. $useCache false = always ask the route (the admin's Test button).
 */
function gsmVtxDataSourceFetch(array $src, $useCache = true) {
	$key = gsmVtxDataSourceCacheKey($src);
	$minutes = (int)($src['cache'] ?? 0);
	if ($useCache && $minutes > 0) {
		$cached = get_transient($key);
		if (is_array($cached)) return $cached;
	}
	[$route, $query] = gsmVtxDataSourceSplit((string)($src['path'] ?? ''));
	if (gsmVtxDataSourceRoute($route) === '') return ['ok' => false, 'status' => 404, 'error' => __('No GET route with this path on the site.', 'gsm-ai-vortex-chatbox')];

	# always as a visitor - the admin (Test button, admin chat) gets exactly what a customer would get
	$userBefore = get_current_user_id();
	wp_set_current_user(0);
	try {
		$request = new WP_REST_Request('GET', $route);
		$request->set_query_params($query);
		$response = rest_do_request($request);
	} finally {
		wp_set_current_user($userBefore);
	}
	$status = (int)$response->get_status();
	if ($response->is_error() || $status >= 400) {
		$error = $response->as_error();
		$message = is_wp_error($error) ? $error->get_error_message() : '';
		return ['ok' => false, 'status' => $status, 'error' => mb_substr(wp_strip_all_tags((string)$message), 0, 200)];
	}
	$data = gsmVtxDataSourceClean(rest_get_server()->response_to_data($response, false));
	[$data, $truncated] = gsmVtxDataSourceTrim($data, (int)($src['limit'] ?? 4000));
	$out = ['ok' => true, 'status' => $status, 'data' => $data, 'chars' => strlen(gsmVtxDataSourceJson($data)), 'truncated' => $truncated];
	if ($minutes > 0) set_transient($key, $out, $minutes * MINUTE_IN_SECONDS);
	return $out;
}

function gsmVtxDataSourceJson($data) {
	return (string)wp_json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/** Fewer tokens, same facts: no _links / _embedded, no HTML, no empty values, very long texts shortened. */
function gsmVtxDataSourceClean($data, $depth = 0) {
	if (is_object($data)) $data = (array)$data;
	if (is_array($data)) {
		if ($depth > 12) return null;
		$isList = $data && array_keys($data) === range(0, count($data) - 1);
		$out = [];
		foreach ($data as $k => $v) {
			if ($k === '_links' || $k === '_embedded') continue;
			$v = gsmVtxDataSourceClean($v, $depth + 1);
			if ($v === null || $v === '' || $v === []) continue;
			$out[$k] = $v;
		}
		return $isList ? array_values($out) : $out;
	}
	if (is_string($data)) {
		if (strpos($data, '<') !== false || strpos($data, '&') !== false) $data = html_entity_decode(wp_strip_all_tags($data), ENT_QUOTES, 'UTF-8');
		$data = trim(preg_replace('/\s+/u', ' ', $data));
		return mb_strlen($data) > 1500 ? mb_substr($data, 0, 1500) . ' …' : $data;
	}
	return $data;
}

/**
 * Cut the data to $limit characters of JSON and keep it valid JSON: a list keeps its first items, an object keeps its
 * fields and shortens its biggest list; anything else becomes the first $limit characters as text. [data, truncated].
 */
function gsmVtxDataSourceTrim($data, $limit) {
	if (strlen(gsmVtxDataSourceJson($data)) <= $limit) return [$data, false];
	$fitList = function (array $list, $budget) {
		$kept = [];
		$used = 2;
		foreach ($list as $item) {
			$size = strlen(gsmVtxDataSourceJson($item)) + 1;
			if ($used + $size > $budget) break;
			$kept[] = $item;
			$used += $size;
		}
		return $kept;
	};
	if (is_array($data) && $data && array_keys($data) === range(0, count($data) - 1)) {
		$kept = $fitList($data, $limit - 60);
		if ($kept) return [['items' => $kept, '_truncated' => sprintf('first %d of %d items', count($kept), count($data))], true];
	} elseif (is_array($data)) {
		$biggest = null;
		$biggestSize = 0;
		foreach ($data as $k => $v) {
			if (!is_array($v) || !$v || array_keys($v) !== range(0, count($v) - 1)) continue;
			$size = strlen(gsmVtxDataSourceJson($v));
			if ($size > $biggestSize) { $biggest = $k; $biggestSize = $size; }
		}
		if ($biggest !== null) {
			$rest = $data;
			$rest[$biggest] = [];
			$budget = $limit - strlen(gsmVtxDataSourceJson($rest)) - 80;
			if ($budget > 200) {
				$kept = $fitList($data[$biggest], $budget);
				if ($kept) {
					$rest[$biggest] = $kept;
					$rest['_truncated'] = sprintf('"%s": first %d of %d items', $biggest, count($kept), count($data[$biggest]));
					return [$rest, true];
				}
			}
		}
	}
	return [mb_strcut(gsmVtxDataSourceJson($data), 0, $limit) . ' ...truncated', true];
}

/** "By topic" sources for the GSM Vortex brain: [{id, desc}] - it answers with the ids that fit the question. */
function gsmVtxDataSourcesForBrain() {
	$out = [];
	foreach (gsmVtxDataSources() as $src) {
		if (!$src['on'] || $src['mode'] !== 'topic') continue;
		$out[] = ['id' => $src['id'], 'desc' => mb_substr($src['label'] . ($src['desc'] !== '' ? ' - ' . $src['desc'] : ''), 0, 240)];
	}
	return $out;
}

/** Lowercase, no diacritics - "Tabela" matches "tabeli", "rezultati" matches "Rezultate". */
function gsmVtxDataSourceNorm($text) {
	return mb_strtolower(remove_accents((string)$text));
}

/** Does the text have one of the source's words (a word may be a beginning: "tabel" = tabela / tabeli / tabelu)? */
function gsmVtxDataSourceWordsMatch($words, $text) {
	$text = gsmVtxDataSourceNorm($text);
	if ($text === '') return false;
	foreach (preg_split('/\s*,\s*/u', gsmVtxDataSourceNorm($words), -1, PREG_SPLIT_NO_EMPTY) as $w) {
		if (mb_strlen($w) >= 2 && preg_match('/(?<![\p{L}\p{N}])' . preg_quote($w, '/') . '/u', $text)) return true;
	}
	return false;
}

/**
 * Sources for this question: "always" ones, plus "by topic" ones the brain picked ($brainIds) or whose words are in the
 * question / the earlier questions. Returns [[source, data] ...] within the budget, in the admin's order.
 */
function gsmVtxDataSourcesForQuestion($question, $prevTerm = '', array $brainIds = []) {
	$out = [];
	$used = 0;
	foreach (gsmVtxDataSources() as $src) {
		if (!$src['on']) continue;
		$wanted = $src['mode'] === 'always'
			|| in_array($src['id'], $brainIds, true)
			|| ($src['words'] !== '' && gsmVtxDataSourceWordsMatch($src['words'], $question . ' ' . $prevTerm));
		if (!$wanted) continue;
		$res = gsmVtxDataSourceFetch($src);
		if (empty($res['ok']) || $used + (int)$res['chars'] > GSM_VTX_DS_BUDGET) continue;
		$used += (int)$res['chars'];
		$out[] = [$src, $res['data']];
	}
	return $out;
}

/**
 * DATABASE text + the sources of this question as "site_data" (inside DATABASE: it is the only source the rules allow).
 * Returns [database text, labels used] - the labels go to the conversation log ("Data sources:" in View Chat).
 */
function gsmVtxDataSourcesAdd($databaseData, $question, $prevTerm = '', array $brainIds = []) {
	$found = gsmVtxDataSourcesForQuestion($question, $prevTerm, $brainIds);
	if (!$found) return [$databaseData, []];
	$db = strpos((string)$databaseData, 'DATABASE:') === 0 ? json_decode(trim(substr($databaseData, 9)), true) : null;
	if (!is_array($db)) $db = [];
	$db['site_data'] = [];
	$labels = [];
	foreach ($found as [$src, $data]) {
		$db['site_data'][] = ['source' => $src['label'], 'data' => $data];
		$labels[] = $src['label'];
	}
	return ["DATABASE:\n" . wp_json_encode($db, JSON_UNESCAPED_UNICODE), $labels];
}

/* ---------- admin: Test button ---------- */

add_action('wp_ajax_gsm_vtx_data_source_test', function () {
	check_ajax_referer('gsm_vtx_data_sources', 'nonce');
	if (!gsmVtxCan('settings')) wp_send_json_error(['message' => __('Not allowed.', 'gsm-ai-vortex-chatbox')], 403);
	$path = gsmVtxDataSourceCleanPath(sanitize_text_field(wp_unslash($_POST['path'] ?? '')));
	if ($path === '') wp_send_json_error(['message' => __('Type a route path, e.g. /my-plugin/v1/items', 'gsm-ai-vortex-chatbox')]);
	$res = gsmVtxDataSourceFetch(['path' => $path, 'limit' => max(500, min(20000, absint(wp_unslash($_POST['limit'] ?? 4000)))), 'cache' => 0], false);
	if (empty($res['ok'])) {
		/* translators: 1: HTTP status code, 2: error message of the route */
		wp_send_json_error(['message' => sprintf(__('The route answered %1$d for a visitor: %2$s', 'gsm-ai-vortex-chatbox'), (int)$res['status'], $res['error'] ?: '-')]);
	}
	$json = gsmVtxDataSourceJson($res['data']);
	wp_send_json_success([
		/* translators: %s: number of characters */
		'message' => sprintf(__('OK - %s characters go to the AI with a question.', 'gsm-ai-vortex-chatbox'), number_format_i18n($res['chars']))
			. ($res['truncated'] ? ' ' . __('Cut to the limit - raise the limit or add a query that returns less.', 'gsm-ai-vortex-chatbox') : ''),
		'preview' => mb_substr($json, 0, 1200) . (mb_strlen($json) > 1200 ? ' …' : ''),
	]);
});

/** Card "Custom data sources" (Settings > Knowledge). */
function gsmVtxDataSourcesCard() {
	$sources = gsmVtxDataSources();
	gsmVtxCardStart(__('Custom data sources', 'gsm-ai-vortex-chatbox'), __('Data that your theme or plugins already serve as JSON (REST routes) - tables, timetables, locations, results. The chat reads it like your pages.', 'gsm-ai-vortex-chatbox'), ['id' => 'gsm-vtx-card-data-sources', 'advanced' => true, 'search' => 'custom data sources rest route json api endpoint wp-json izvori podataka ruta tabela rezultati raspored lokacije']);
	?>
	<p class="description"><?php esc_html_e('Each route is called inside WordPress as a visitor (never as you), so only public data can reach the chat. "Always" sends the data with every question - keep those small; "By topic" only when the question has one of the words, or the description fits it.', 'gsm-ai-vortex-chatbox'); ?></p>
	<datalist id="gsm-vtx-ds-routes"><?php foreach (gsmVtxDataSourceSuggestions() as $route) echo '<option value="' . esc_attr($route) . '"></option>'; ?></datalist>
	<div class="gsm-vtx-ds-list" data-max="<?php echo (int)GSM_VTX_DS_MAX; ?>">
		<?php foreach ($sources as $i => $src) gsmVtxDataSourceRow((string)$i, $src); ?>
	</div>
	<template id="gsm-vtx-ds-template"><?php gsmVtxDataSourceRow('__i__', []); ?></template>
	<p><button type="button" class="button gsm-vtx-ds-add"><?php esc_html_e('Add a data source', 'gsm-ai-vortex-chatbox'); ?></button></p>
	<?php
	gsmVtxCardEnd();
	gsmVtxAdminJs('admin-data-sources.js', 'gsmVtxDataSourcesCfg', [
		'ajax' => admin_url('admin-ajax.php'),
		'nonce' => wp_create_nonce('gsm_vtx_data_sources'),
		'T' => ['testing' => __('Testing ...', 'gsm-ai-vortex-chatbox'), 'failed' => __('The test did not answer.', 'gsm-ai-vortex-chatbox')],
	]);
}

/** One source row; $i = '__i__' in the template (the script gives it the next free number). */
function gsmVtxDataSourceRow($i, array $src) {
	$src += ['id' => '', 'label' => '', 'path' => '', 'desc' => '', 'words' => '', 'mode' => 'topic', 'limit' => 4000, 'cache' => 5, 'on' => true];
	$name = function ($field) use ($i) { return 'gsmVtxDataSources[' . $i . '][' . $field . ']'; };
	$fid = function ($field) use ($i) { return 'gsm-vtx-ds-' . $i . '-' . $field; };
	?>
	<fieldset class="gsm-vtx-ds-row">
		<input type="hidden" name="<?php echo esc_attr($name('id')); ?>" value="<?php echo esc_attr($src['id']); ?>">
		<div class="gsm-vtx-field-row">
			<?php gsmVtxField($name('label'), __('Name', 'gsm-ai-vortex-chatbox'), ['id' => $fid('label'), 'value' => $src['label'], 'placeholder' => __('e.g. League table', 'gsm-ai-vortex-chatbox')]); ?>
			<?php gsmVtxField($name('path'), __('Route path', 'gsm-ai-vortex-chatbox'), ['id' => $fid('path'), 'value' => $src['path'], 'placeholder' => '/my-plugin/v1/items?per_page=50', 'attrs' => ['list' => 'gsm-vtx-ds-routes', 'spellcheck' => 'false']]); ?>
		</div>
		<?php gsmVtxField($name('desc'), __('What is in it (for the AI)', 'gsm-ai-vortex-chatbox'), ['id' => $fid('desc'), 'value' => $src['desc'], 'class' => 'large-text', 'placeholder' => __('e.g. current standings: team, points, wins, losses', 'gsm-ai-vortex-chatbox')]); ?>
		<div class="gsm-vtx-field-row">
			<?php gsmVtxField($name('mode'), __('Send to the AI', 'gsm-ai-vortex-chatbox'), ['id' => $fid('mode'), 'type' => 'select', 'value' => $src['mode'], 'options' => ['topic' => __('By topic', 'gsm-ai-vortex-chatbox'), 'always' => __('Always', 'gsm-ai-vortex-chatbox')]]); ?>
			<?php gsmVtxField($name('words'), __('Words (comma separated)', 'gsm-ai-vortex-chatbox'), ['id' => $fid('words'), 'value' => $src['words'], 'placeholder' => __('table, standings, points', 'gsm-ai-vortex-chatbox'), 'help' => __('A word may be the beginning of a word: "tabel" also finds "tabela" and "tabeli".', 'gsm-ai-vortex-chatbox')]); ?>
		</div>
		<div class="gsm-vtx-field-row">
			<?php gsmVtxField($name('limit'), __('Max characters', 'gsm-ai-vortex-chatbox'), ['id' => $fid('limit'), 'type' => 'number', 'value' => (int)$src['limit'], 'default' => '4000', 'attrs' => ['min' => 500, 'max' => 20000, 'step' => 500]]); ?>
			<?php gsmVtxField($name('cache'), __('Keep for (minutes)', 'gsm-ai-vortex-chatbox'), ['id' => $fid('cache'), 'type' => 'number', 'value' => (int)$src['cache'], 'default' => '5', 'attrs' => ['min' => 0, 'max' => 1440], 'help' => __('0 = ask the route every time (when the site has its own cache).', 'gsm-ai-vortex-chatbox')]); ?>
		</div>
		<p class="gsm-vtx-ds-actions">
			<label class="gsm-vtx-check"><input type="checkbox" name="<?php echo esc_attr($name('on')); ?>" value="1" <?php checked(!empty($src['on'])); ?>> <?php esc_html_e('On', 'gsm-ai-vortex-chatbox'); ?></label>
			<button type="button" class="button gsm-vtx-ds-test"><?php esc_html_e('Test', 'gsm-ai-vortex-chatbox'); ?></button>
			<button type="button" class="button-link gsm-vtx-ds-remove"><?php esc_html_e('Remove', 'gsm-ai-vortex-chatbox'); ?></button>
		</p>
		<div class="gsm-vtx-ds-result" hidden><p class="gsm-vtx-ds-msg"></p><pre class="gsm-vtx-ds-preview"></pre></div>
	</fieldset>
	<?php
}
