<?php
/**
 * GSM Vortex 3.1 - AI model health of THIS shop (author 2026-11-13: "it starts failing, answers now and then - can we
 * notice that and recommend another model?").
 *
 * - Every chat answer is counted per platform + model in hourly buckets, last 24 h (option gsmVtxAiHealth): ok, failed
 *   (platform busy / server / other) and "model not available". Credit / key problems are NOT counted here - changing
 *   the model does not help, the existing AI alert (gsmVtxAiAlert) covers them.
 * - Too many failures (3x "not available", or 20 %+ of at least 10 answers) -> admin notice with a recommended model
 *   (the hub's order, the next one that is not the current). "Switch" tests the new model FIRST and saves it only when
 *   the test passes; "Not now" hides the notice for 3 days. Nothing changes by itself.
 * - The hourly heartbeat sends the summary to the hub, which sees the same model failing on several shops.
 */

if (!defined('ABSPATH')) exit;

const GSM_VTX_HEALTH_MIN = 10;      // answers before a failure ratio counts
const GSM_VTX_HEALTH_RATIO = 0.2;   // 20 % failed
const GSM_VTX_HEALTH_UNAVAIL = 3;   // "model not available" this many times = recommend at once

/** Count one chat answer: $kind = null for a good answer, else the error kind from the brain. */
function gsmVtxAiHealthRecord($provider, $model, $kind = null) {
	if (in_array($kind, ['credit', 'auth'], true)) return; // account problem, not the model
	$h = get_option('gsmVtxAiHealth', []);
	$h = is_array($h) ? $h : [];
	$key = $provider . '|' . $model;
	$hour = (int)(floor(time() / HOUR_IN_SECONDS) * HOUR_IN_SECONDS);
	$b = $h[$key][$hour] ?? [0, 0, 0];
	$b[$kind === null ? 0 : ($kind === 'model' ? 2 : 1)]++;
	$h[$key][$hour] = $b;
	// keep 24 hours per model, drop models not used for 2 days
	$from = $hour - 23 * HOUR_IN_SECONDS;
	foreach ($h as $k => $buckets) {
		$h[$k] = array_filter($buckets, function ($t) use ($from) { return $t >= $from; }, ARRAY_FILTER_USE_KEY);
		if (!$h[$k]) unset($h[$k]);
	}
	update_option('gsmVtxAiHealth', $h, false);
}

/** Last 24 h of one model: ['n' => answers, 'ok', 'fail', 'unavail']. */
function gsmVtxAiHealthStats($provider, $model) {
	$h = get_option('gsmVtxAiHealth', []);
	$out = ['n' => 0, 'ok' => 0, 'fail' => 0, 'unavail' => 0];
	$from = time() - DAY_IN_SECONDS;
	foreach ((is_array($h) ? ($h[$provider . '|' . $model] ?? []) : []) as $t => $b) {
		if ($t < $from - HOUR_IN_SECONDS) continue;
		$out['ok'] += (int)$b[0];
		$out['fail'] += (int)$b[1];
		$out['unavail'] += (int)$b[2];
	}
	$out['n'] = $out['ok'] + $out['fail'] + $out['unavail'];
	return $out;
}

function gsmVtxAiHealthTroubled(array $s) {
	return $s['unavail'] >= GSM_VTX_HEALTH_UNAVAIL
		|| ($s['n'] >= GSM_VTX_HEALTH_MIN && ($s['fail'] + $s['unavail']) / $s['n'] >= GSM_VTX_HEALTH_RATIO);
}

/**
 * 3.1.21 (author 2026-11-15: "the successor of 2.5-flash must be recommended, not omni - for every AI platform; the list of
 * successors comes from the hub"): the recommendation is the SUCCESSOR - same family, newer version - in the hub's order.
 * Vertex: in the shop's region first; when the successor exists only in another region (gemini-3.8-flash only in Global) it is
 * offered WITH that region, so the owner sees it. No successor anywhere -> no other model is recommended.
 * Returns ['id' => model, 'location' => region to switch to or ''] or null. Family / version from the hub manifest (AiModel::
 * family / version), computed the same way here for older manifests.
 */
function gsmVtxAiHealthSuccessor($provider, $model) {
	$rows = gsmVtxManifestModels()[$provider]['models'] ?? [];
	if (!is_array($rows) || !$rows) $rows = array_map(function ($id) { return ['id' => $id]; }, array_keys(gsmVtxProviders()[$provider]['models'] ?? []));
	$famOf = function ($r) { return isset($r['family']) ? (string)$r['family'] : gsmVtxModelLine($r['id'] ?? ''); };
	$verOf = function ($r) { return isset($r['version']) ? (float)$r['version'] : gsmVtxModelVersionNum($r['id'] ?? ''); };
	$mine = null;
	foreach ($rows as $r) if (($r['id'] ?? '') === $model) $mine = $r;
	$myFam = $mine ? $famOf($mine) : gsmVtxModelLine($model);
	$myVer = $mine ? $verOf($mine) : gsmVtxModelVersionNum($model);
	$failed = get_option('gsmVtxAiHealthFailedAlt', []);
	$failed = is_array($failed) ? $failed : [];
	$here = (string)get_option('gsmVtxLocation', 'us-central1');
	$other = null;
	foreach ($rows as $r) { // the hub's order: ranked places first
		$id = gsmVtxSanitizeModelId($r['id'] ?? '');
		if ($id === '' || $id === $model || $famOf($r) !== $myFam || !$verOf($r) || $verOf($r) <= (float)$myVer) continue;
		if (gsmVtxModelGone($provider, $id) || gsmVtxAiHealthTroubled(gsmVtxAiHealthStats($provider, $id))) continue;
		$regions = $provider === 'vertex' && isset($r['regions']) && is_array($r['regions']) && $r['regions'] ? $r['regions'] : null;
		if ($regions === null || in_array($here, $regions, true)) {
			if (($failed[$provider . '|' . $id] ?? 0) <= time()) return ['id' => $id, 'location' => ''];
			continue;
		}
		$loc = in_array('global', $regions, true) ? 'global' : (string)$regions[0];
		if (!$other && ($failed[$provider . '|' . $id . '@' . $loc] ?? 0) <= time()) $other = ['id' => $id, 'location' => $loc];
	}
	return $other;
}

/** Kept for older callers: the successor's model ID ('' = none). */
function gsmVtxAiHealthAlternative($provider, $model) {
	$s = gsmVtxAiHealthSuccessor($provider, $model);
	return $s ? $s['id'] : '';
}

/** Family of a model ID - the same rule as the hub's AiModel::family() (ID without versions, dates, preview words). */
function gsmVtxModelLine($id) {
	$parts = array_filter(preg_split('/[-_]/', strtolower((string)$id)), function ($p) { return $p !== '' && !preg_match('/^(\d+(\.\d+)*[a-z]?|\d{6,8}|latest|preview|exp|experimental)$/', $p); });
	return implode('-', $parts);
}

/** Version number of a model ID - the same rule as the hub's AiModel::version(); 0 = unknown. */
function gsmVtxModelVersionNum($id) {
	$id = (string)$id;
	if (preg_match('/^claude-[a-z]+-(\d+)(?:-(\d))?(?:-|$)/', $id, $m)) return (float)($m[1] . '.' . ($m[2] ?? '0'));
	if (preg_match('/^(?:gemini|gpt)-(\d+(?:\.\d+)?)/', $id, $m)) return (float)$m[1];
	if (preg_match('/^o(\d+)/', $id, $m)) return (float)$m[1];
	return 0.0;
}

/** Summary for the hub heartbeat: the model the chat uses now. */
function gsmVtxAiHealthSummary() {
	if (!gsmVtxAiConfigured()) return null;
	$p = gsmVtxGetProvider();
	$m = gsmVtxGetModel($p);
	$s = gsmVtxAiHealthStats($p, $m);
	return ['provider' => $p, 'model' => $m, 'n' => $s['n'], 'fail' => $s['fail'], 'unavail' => $s['unavail']];
}

add_action('admin_notices', function () {
	if (!gsmVtxNoticeScreen() || !gsmVtxCan('settings') || !gsmVtxAiConfigured()) return;
	// result of a "Switch" click
	$done = get_transient('gsm_vtx_health_result_' . get_current_user_id());
	if (is_array($done)) {
		delete_transient('gsm_vtx_health_result_' . get_current_user_id());
		$cls = $done['ok'] ? 'notice-success' : 'notice-error';
		/* translators: 1: new model ID, 2: answer time in seconds */
		$msg = $done['ok'] ? sprintf(__('Switched to %1$s - the test answered in %2$s s. The chat uses it now.', 'gsm-ai-vortex-chatbox'), $done['to'], $done['sec'])
			/* translators: 1: tried model ID, 2: kept model ID, 3: platform message */
			: sprintf(__('%1$s did not pass the test, so the chat stays on %2$s. Platform message: %3$s', 'gsm-ai-vortex-chatbox'), $done['to'], $done['from'], $done['msg']);
		echo '<div class="notice ' . esc_attr($cls) . ' is-dismissible"><p><strong>GSM Vortex:</strong> ' . esc_html($msg) . '</p></div>';
	}
	$p = gsmVtxGetProvider();
	$m = gsmVtxGetModel($p);
	$s = gsmVtxAiHealthStats($p, $m);
	if (!gsmVtxAiHealthTroubled($s)) return;
	$snooze = get_option('gsmVtxAiHealthSnooze', []);
	if (is_array($snooze) && ($snooze[$p . '|' . $m] ?? 0) > time()) return;
	$succ = gsmVtxAiHealthSuccessor($p, $m);
	$alt = $succ ? $succ['id'] : '';
	$altLoc = $succ ? $succ['location'] : '';
	$label = gsmVtxProviders()[$p]['label'] ?? $p;
	$bad = $s['fail'] + $s['unavail'];
	/* translators: 1: model ID, 2: AI platform, 3: failed answers, 4: all answers */
	$text = sprintf(__('The model %1$s (%2$s) did not answer %3$d of the last %4$d chat questions in 24 hours.', 'gsm-ai-vortex-chatbox'), $m, $label, $bad, $s['n']);
	$text .= ' ' . ($s['unavail'] >= GSM_VTX_HEALTH_UNAVAIL ? __('The platform says the model is not available for your account or region.', 'gsm-ai-vortex-chatbox') : __('The platform was busy or did not respond.', 'gsm-ai-vortex-chatbox'));
	echo '<div class="notice notice-warning gsm-vtx-notice"><p><strong>GSM Vortex:</strong> ' . esc_html($text);
	if ($alt !== '') {
		/* translators: %s: recommended model ID */
		$regionName = $altLoc !== '' ? (gsmVtxVertexLocations()[$altLoc] ?? $altLoc) : '';
		echo ' ' . esc_html($altLoc === ''
			/* translators: %s: recommended model ID (the newer model of the same family) */
			? sprintf(__('Recommended: %s (the newer model of the same family).', 'gsm-ai-vortex-chatbox'), $alt)
			/* translators: 1: recommended model ID, 2: region name */
			: sprintf(__('Recommended: %1$s - the newer model of the same family is offered only in the region %2$s, so the region changes with it.', 'gsm-ai-vortex-chatbox'), $alt, $regionName)) . '</p><p>';
		$url = wp_nonce_url(admin_url('admin-post.php?action=gsm_vtx_health_switch&to=' . rawurlencode($alt) . ($altLoc !== '' ? '&loc=' . rawurlencode($altLoc) : '')), 'gsm_vtx_health_switch');
		echo '<a class="button button-primary" href="' . esc_url($url) . '">' . esc_html($altLoc === ''
			/* translators: %s: model ID */
			? sprintf(__('Test and switch to %s', 'gsm-ai-vortex-chatbox'), $alt)
			/* translators: 1: model ID, 2: region name */
			: sprintf(__('Test and switch to %1$s in %2$s', 'gsm-ai-vortex-chatbox'), $alt, $regionName)) . '</a> ';
	} else {
		echo '</p><p><a class="button button-primary" href="' . esc_url(admin_url('admin.php?page=gsm-vertex-ai-settings')) . '">' . esc_html__('Open the Connection tab', 'gsm-ai-vortex-chatbox') . '</a> ';
	}
	echo '<a class="button" href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=gsm_vtx_health_snooze'), 'gsm_vtx_health_snooze')) . '">' . esc_html__('Not now', 'gsm-ai-vortex-chatbox') . '</a></p></div>';
});

/** "Test and switch": the new model must answer the test first - only then the chat uses it. */
function gsmVtxAiHealthSwitch($to, $loc = '') {
	$p = gsmVtxGetProvider();
	$from = gsmVtxGetModel($p);
	$to = gsmVtxSanitizeModelId($to);
	$loc = $p === 'vertex' ? sanitize_key($loc) : ''; // 3.1.21: the successor offered with another Vertex region
	if ($to === '' || $to === $from) return ['ok' => false, 'from' => $from, 'to' => $to, 'msg' => 'same model'];
	$r = gsmVtxTestConnectionRun(['provider' => $p, 'model' => $to, 'key' => '', 'json' => '', 'location' => $loc !== '' ? $loc : get_option('gsmVtxLocation', 'us-central1')]);
	if (empty($r['ok'])) {
		// 3.1.20: not recommended again for 7 days (the notice offers the next model instead)
		$failed = get_option('gsmVtxAiHealthFailedAlt', []);
		$failed = is_array($failed) ? array_filter($failed, function ($t) { return $t > time(); }) : [];
		$failed[$p . '|' . $to . ($loc !== '' ? '@' . $loc : '')] = time() + 7 * DAY_IN_SECONDS;
		update_option('gsmVtxAiHealthFailedAlt', $failed, false);
		return ['ok' => false, 'from' => $from, 'to' => $to, 'msg' => wp_strip_all_tags((string)($r['detail'] ?? '') ?: (string)($r['message'] ?? ''))];
	}
	$models = get_option('gsmVtxModels', []);
	$models = is_array($models) ? $models : [];
	$models[$p] = $to;
	update_option('gsmVtxModels', $models);
	if ($loc !== '') update_option('gsmVtxLocation', $loc);
	preg_match('/(\d+[.,]\d) s\b/', (string)($r['message'] ?? ''), $sec);
	return ['ok' => true, 'from' => $from, 'to' => $to, 'sec' => $sec[1] ?? '?'];
}

add_action('admin_post_gsm_vtx_health_switch', function () {
	if (!gsmVtxCan('settings')) wp_die(esc_html__('Unauthorized', 'gsm-ai-vortex-chatbox'));
	check_admin_referer('gsm_vtx_health_switch');
	$r = gsmVtxAiHealthSwitch(sanitize_text_field(wp_unslash($_GET['to'] ?? '')), sanitize_key(wp_unslash($_GET['loc'] ?? '')));
	set_transient('gsm_vtx_health_result_' . get_current_user_id(), $r, 300);
	wp_safe_redirect(wp_get_referer() ?: admin_url('admin.php?page=gsm-vertex-ai-settings'));
	exit;
});

add_action('admin_post_gsm_vtx_health_snooze', function () {
	if (!gsmVtxCan('settings')) wp_die(esc_html__('Unauthorized', 'gsm-ai-vortex-chatbox'));
	check_admin_referer('gsm_vtx_health_snooze');
	$p = gsmVtxGetProvider();
	$snooze = get_option('gsmVtxAiHealthSnooze', []);
	$snooze = is_array($snooze) ? array_filter($snooze, function ($t) { return $t > time(); }) : [];
	$snooze[$p . '|' . gsmVtxGetModel($p)] = time() + 3 * DAY_IN_SECONDS;
	update_option('gsmVtxAiHealthSnooze', $snooze, false);
	wp_safe_redirect(wp_get_referer() ?: admin_url());
	exit;
});

/*
 * 3.1.39 (author 2026-11-17: an answer took 60 s and ended in an error - "speed it up; and watch how fast each model is
 * and suggest the faster one"): a BACKUP model for the chat, the speed of every model on this site, and a calm
 * suggestion in Connection Settings. Nothing is switched by itself.
 */

/** Model IDs this shop's key / service account can use (the Connection Settings list, 12 h cache); null = not known. */
function gsmVtxAccountModelIds($provider) {
	$cred = $provider === 'vertex' ? (string)get_option('gsmVtxServiceAccountJson', '') : trim((string)get_option(gsmVtxProviders()[$provider]['keyOption'] ?? '', ''));
	if ($cred === '') return null;
	$hit = get_transient('_gsm_vtx_models_' . md5($provider . '|' . $cred));
	# tests replace the account list (the real saved key is never touched)
	return apply_filters('gsm_vtx_account_models', is_array($hit) && isset($hit['models']) && is_array($hit['models']) ? $hit['models'] : null, $provider);
}

/**
 * The backup model for a chat answer: another RANKED model (places 1-3 the author sets in the hub admin, author
 * 2026-11-17 - never a preview / experimental / old-projects-only model from below them) of the same platform that is not
 * discontinued, not failing on this site, offered in the saved Vertex region and (when the account's list is known) on the
 * account. Lighter / faster models first (lite, mini, nano, haiku, flash) - the backup must answer quickly. '' = none.
 */
function gsmVtxBackupModel($provider, $model) {
	$pre = apply_filters('gsm_vtx_pre_backup_model', null, $provider, $model); // tests
	if (is_string($pre)) return $pre;
	$rows = gsmVtxManifestModels()[$provider]['models'] ?? [];
	if (!is_array($rows) || !$rows) return '';
	# Vertex: Google's model list for a project is incomplete (atlas 2026-11-17: 2 models, the project uses more) - the
	# hub's daily region check (a real call per model) decides there; the other platforms list everything the key can use
	$account = $provider === 'vertex' ? null : gsmVtxAccountModelIds($provider);
	$inRegion = $provider === 'vertex' ? gsmVtxModelsInRegion((string)get_option('gsmVtxLocation', 'us-central1')) : null;
	$fast = []; $other = [];
	foreach ($rows as $r) {
		$id = gsmVtxSanitizeModelId($r['id'] ?? '');
		if ($id === '' || $id === $model || empty($r['rank']) || !empty($r['hidden']) || gsmVtxModelGone($provider, $id) || gsmVtxModelLegacy($provider, $id)) continue;
		if ($account !== null && !in_array($id, $account, true)) continue;
		if ($inRegion !== null && !in_array($id, $inRegion, true)) continue;
		if (gsmVtxAiHealthTroubled(gsmVtxAiHealthStats($provider, $id))) continue;
		# whole words of the ID only ("gemini" contains "mini")
		if (preg_match('/(?:^|[-_.])(?:lite|mini|nano|haiku|flash)(?:[-_.]|$)/i', $id)) $fast[] = $id; else $other[] = $id;
	}
	return $fast[0] ?? ($other[0] ?? '');
}

/** One answer time of a model on this site (last 50 kept, option gsmVtxAiSpeed). */
function gsmVtxAiSpeedRecord($provider, $model, $ms) {
	$ms = (int)$ms;
	if ($model === '' || $ms <= 0) return;
	$s = get_option('gsmVtxAiSpeed', []);
	$s = is_array($s) ? $s : [];
	$key = $provider . '|' . $model;
	$list = isset($s[$key]) && is_array($s[$key]) ? $s[$key] : [];
	$list[] = $ms;
	$s[$key] = array_slice($list, -50);
	update_option('gsmVtxAiSpeed', $s, false);
}

/** ['n' => answers measured, 'ms' => median answer time] of a model on this site. */
function gsmVtxAiSpeedStats($provider, $model) {
	$s = get_option('gsmVtxAiSpeed', []);
	$list = is_array($s) && isset($s[$provider . '|' . $model]) && is_array($s[$provider . '|' . $model]) ? array_map('intval', $s[$provider . '|' . $model]) : [];
	if (!$list) return ['n' => 0, 'ms' => 0];
	sort($list);
	$mid = intdiv(count($list), 2);
	return ['n' => count($list), 'ms' => count($list) % 2 ? $list[$mid] : (int)(($list[$mid - 1] + $list[$mid]) / 2)];
}

/**
 * After a chat answer from the brain: health + speed of the model that answered; when the backup answered, the main model
 * is counted as failed (timeout / busy / not found). $ms = how long the visitor waited for the answer (plugin side).
 * Returns the timing for the conversation log: ['a' => ms, 'm' => model] + ['fb' => why the main model failed].
 */
function gsmVtxAiAfterAnswer($provider, array $brain, $ms) {
	$main = gsmVtxGetModel($provider);
	$used = gsmVtxSanitizeModelId($brain['model'] ?? '') ?: $main;
	$backup = !empty($brain['fallback']);
	if ($backup) gsmVtxAiHealthRecord($provider, $main, (string)($brain['first_kind'] ?? 'other') === 'model' ? 'model' : 'server');
	if (!empty($brain['ok'])) {
		gsmVtxAiHealthRecord($provider, $used);
		# the backup's own time = the whole wait minus the main model's try
		gsmVtxAiSpeedRecord($provider, $used, $backup ? $ms - (int)($brain['first_ms'] ?? 0) : $ms);
	} else {
		gsmVtxAiHealthRecord($provider, $used, (string)($brain['kind'] ?? 'other'));
	}
	return ['a' => (int)$ms, 'm' => $used] + ($backup ? ['fb' => (string)($brain['first_kind'] ?? '')] : []);
}

/** View Chat line under an answer (admin): how long the search words and the answer took, backup model used. */
function gsmVtxChatLogTimingLine($message) {
	$t = $message['tm'] ?? null;
	if (!is_array($t) || empty($t['a'])) return '';
	$sec = function ($ms) { return number_format_i18n(max(0, (int)$ms) / 1000, 1) . ' s'; };
	$parts = [];
	/* translators: %s: seconds, e.g. "1.2 s" */
	if (!empty($t['w'])) $parts[] = sprintf(__('search words %s', 'gsm-ai-vortex-chatbox'), $sec($t['w']));
	/* translators: %s: seconds, e.g. "14.8 s" */
	$parts[] = sprintf(__('answer %s', 'gsm-ai-vortex-chatbox'), $sec($t['a']));
	if (!empty($t['m'])) $parts[] = (string)$t['m'];
	if (isset($t['fb'])) {
		$why = $t['fb'] === 'timeout' ? __('the main model did not answer in time', 'gsm-ai-vortex-chatbox') : ($t['fb'] === 'model' ? __('the main model is not available', 'gsm-ai-vortex-chatbox') : __('the main model was busy', 'gsm-ai-vortex-chatbox'));
		/* translators: %s: why the backup model answered */
		$parts[] = sprintf(__('backup model (%s)', 'gsm-ai-vortex-chatbox'), $why);
	}
	$slow = (int)$t['a'] >= 20000 ? ' is-slow' : '';
	return '<div class="gsm-vtx-msg-page gsm-vtx-msg-time-line' . $slow . '"><span class="dashicons dashicons-clock" aria-hidden="true"></span>' . esc_html(implode(' · ', $parts)) . '</div>';
}

/**
 * Connection Settings: the answer speed of the models measured on this site, and a suggestion when another model of the
 * platform answered clearly faster (at least 40 % less, 10+ answers each, not failing). Only a suggestion - a faster
 * model may answer less well; the owner decides.
 */
function gsmVtxAiSpeedHtml($provider) {
	$s = get_option('gsmVtxAiSpeed', []);
	if (!is_array($s) || !$s) return '';
	$main = gsmVtxGetModel($provider);
	$rows = [];
	foreach (array_keys($s) as $key) {
		[$p, $m] = array_pad(explode('|', $key, 2), 2, '');
		if ($p !== $provider || $m === '') continue;
		$st = gsmVtxAiSpeedStats($p, $m);
		if ($st['n']) $rows[$m] = $st;
	}
	if (!$rows) return '';
	uasort($rows, function ($a, $b) { return $a['ms'] <=> $b['ms']; });
	$sec = function ($ms) { return number_format_i18n($ms / 1000, 1) . ' s'; };
	$items = [];
	foreach ($rows as $m => $st) {
		/* translators: 1: model ID, 2: typical answer time, 3: number of answers measured */
		$items[] = '<li' . ($m === $main ? ' class="is-main"' : '') . '>' . esc_html(sprintf(_n('%1$s: about %2$s (%3$d answer)', '%1$s: about %2$s (%3$d answers)', $st['n'], 'gsm-ai-vortex-chatbox'), $m, $sec($st['ms']), $st['n'])) . '</li>';
	}
	$hint = '';
	$mainSt = $rows[$main] ?? null;
	if ($mainSt && $mainSt['n'] >= 10) {
		foreach ($rows as $m => $st) {
			if ($m === $main || $st['n'] < 10 || $st['ms'] > $mainSt['ms'] * 0.6 || gsmVtxModelGone($provider, $m) || gsmVtxAiHealthTroubled(gsmVtxAiHealthStats($provider, $m))) continue;
			/* translators: 1: faster model, 2: its answer time, 3: chosen model, 4: its answer time */
			$hint = '<p class="gsm-vtx-speed-hint">' . esc_html(sprintf(__('%1$s answered faster on your site (about %2$s, %3$s about %4$s). Consider choosing it as the main model - a faster model may answer a little less thoroughly, so check a few answers after the change.', 'gsm-ai-vortex-chatbox'), $m, $sec($st['ms']), $main, $sec($mainSt['ms']))) . '</p>';
			break;
		}
	}
	return '<div class="gsm-vtx-speed"><p class="gsm-vtx-speed-title">' . esc_html__('Answer speed on your site', 'gsm-ai-vortex-chatbox') . '</p><ul>' . implode('', $items) . '</ul>' . $hint . '</div>';
}
