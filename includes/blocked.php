<?php
/**
 * GSM Vortex - Messages stopped before the AI (2.80): how many chat messages were refused and why
 * - the bot gate, reCAPTCHA, hourly limit and AI errors used to answer silently (no conversation is saved, the server
 *   log shows a normal 200) - a drop in conversations could not be told apart from people not writing
 * - daily counters per reason in one option (no personal data, no IP), kept 120 days, only while statistics
 *   logging is on - same rule as conversations
 * - reCAPTCHA scores of every check are counted in buckets (0.0 - 0.9), so a too strict threshold shows up
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

# reason => [label, help, final] - final = the visitor saw the error message, otherwise the chat script retried by itself
function gsmVtxBlockedReasons() {
	return [
		'bot_score'	=> [__('Low reCAPTCHA score', 'gsm-ai-vortex-chatbox'), __('Google rated the visitor as a likely bot (score under 0.5). People on a shared mobile IP can land here too.', 'gsm-ai-vortex-chatbox'), true],
		'google'	=> [__('reCAPTCHA check failed', 'gsm-ai-vortex-chatbox'), __('No valid answer from Google (network, wrong secret key or domain not on the key).', 'gsm-ai-vortex-chatbox'), true],
		'limit'		=> [__('Hourly limit', 'gsm-ai-vortex-chatbox'), __('The visitor reached the hourly message limit.', 'gsm-ai-vortex-chatbox'), true],
		'ai_error'	=> [__('AI platform error', 'gsm-ai-vortex-chatbox'), __('The question passed all checks, but the AI platform returned an error.', 'gsm-ai-vortex-chatbox'), true],
		'safety'	=> [__('Safety check', 'gsm-ai-vortex-chatbox'), __('The AI answered, but the answer was stopped (a copy of the chat instructions or an invented discount code) - the visitor got the safe answer.', 'gsm-ai-vortex-chatbox'), true],
		'safety_stop' => [__('Stopped after blocked answers', 'gsm-ai-vortex-chatbox'), __('3 answers of this visitor were stopped by the safety check within an hour - no AI call for them until the hour is over.', 'gsm-ai-vortex-chatbox'), true],
		'consent'	=> [__('No cookie consent', 'gsm-ai-vortex-chatbox'), __('The site\'s cookie / GDPR consent was not given.', 'gsm-ai-vortex-chatbox'), true],
		'bot'		=> [__('Bot user agent', 'gsm-ai-vortex-chatbox'), __('A script or crawler, not a browser.', 'gsm-ai-vortex-chatbox'), true],
		'honeypot'	=> [__('Hidden field filled', 'gsm-ai-vortex-chatbox'), __('A form-filling bot.', 'gsm-ai-vortex-chatbox'), true],
		'token'		=> [__('Chat token renewed', 'gsm-ai-vortex-chatbox'), __('Expired or missing token - the chat fetched a new one and sent again.', 'gsm-ai-vortex-chatbox'), false],
		'fast'		=> [__('Sent too fast', 'gsm-ai-vortex-chatbox'), __('Under 1 second after opening - the chat waited and sent again.', 'gsm-ai-vortex-chatbox'), false],
		'recaptcha'	=> [__('reCAPTCHA repeated', 'gsm-ai-vortex-chatbox'), __('No reCAPTCHA token - the chat ran reCAPTCHA again and sent again.', 'gsm-ai-vortex-chatbox'), false],
	];
}

function gsmVtxCountBlocked($key) {
	if (!get_option('gsmVtxStatsEnabled') || gsmVtxIsTestVisitor()) return; // 2.82: test visitors are not counted
	$data = get_option('gsmVtxBlocked', []);
	if (!is_array($data)) $data = [];
	$day = current_time('Y-m-d');
	$data[$day][$key] = (int)($data[$day][$key] ?? 0) + 1;
	if (count($data) > 120) {
		ksort($data);
		$data = array_slice($data, -120, null, true);
	}
	update_option('gsmVtxBlocked', $data, false);
}

# every reCAPTCHA answer: score bucket s0 .. s9 (0.73 -> s7)
function gsmVtxCountRecaptchaScore($score) {
	gsmVtxCountBlocked('s' . max(0, min(9, (int)floor((float)$score * 10))));
}

# AI platform errors with the platform's own text, so "AI platform error" shows WHY (last 100; no question, no IP).
# Admins too (marked) - an error met while testing is still worth seeing; only the counter above skips admins.
function gsmVtxLogAiError($kind, $status, $message, $provider) {
	if (!get_option('gsmVtxStatsEnabled')) return;
	$list = get_option('gsmVtxAiErrors', []);
	if (!is_array($list)) $list = [];
	$list[] = [
		't' => current_time('mysql'),
		'k' => (string)$kind,
		's' => (int)$status,
		'm' => mb_substr(trim(preg_replace('/\s+/', ' ', wp_strip_all_tags((string)$message))), 0, 300),
		'p' => (gsmVtxProviders()[$provider]['label'] ?? $provider) . ' (' . gsmVtxGetModel($provider) . ')',
		'a' => (current_user_can('manage_options') || gsmVtxIsTestVisitor()) ? 1 : 0, // admin or test visitor (2.82)
	];
	update_option('gsmVtxAiErrors', array_slice($list, -100), false);
}

# the same error once: kind + status + text -> [k, s, m, p, n, admin, last], newest first
function gsmVtxAiErrorGroups($start, $end) {
	$groups = [];
	foreach ((array)get_option('gsmVtxAiErrors', []) as $i => $e) {
		$day = substr((string)($e['t'] ?? ''), 0, 10);
		if ($day < $start || $day > $end) continue;
		$key = ($e['k'] ?? '') . '|' . ($e['s'] ?? 0) . '|' . ($e['m'] ?? '');
		if (!isset($groups[$key])) $groups[$key] = ['k' => $e['k'] ?? 'other', 's' => (int)($e['s'] ?? 0), 'm' => $e['m'] ?? '', 'p' => $e['p'] ?? '', 'n' => 0, 'admin' => 0, 'last' => '', 'i' => 0];
		$groups[$key]['n']++;
		$groups[$key]['admin'] += (int)!empty($e['a']);
		if ($e['t'] >= $groups[$key]['last']) { $groups[$key]['last'] = $e['t']; $groups[$key]['p'] = $e['p'] ?? ''; $groups[$key]['i'] = $i; }
	}
	# same second -> the one written later is newer
	usort($groups, function ($a, $b) { return strcmp($b['last'], $a['last']) ?: $b['i'] - $a['i']; });
	return $groups;
}

# short label of an error kind (cURL timeouts come back as "other")
function gsmVtxAiErrorKindLabel($group) {
	if (preg_match('/timed out|curl error 28/i', $group['m'])) return __('timeout', 'gsm-ai-vortex-chatbox');
	$labels = ['server' => __('server', 'gsm-ai-vortex-chatbox'), 'quota' => __('limit', 'gsm-ai-vortex-chatbox'), 'credit' => __('credit', 'gsm-ai-vortex-chatbox'), 'auth' => __('key', 'gsm-ai-vortex-chatbox'), 'model' => __('model', 'gsm-ai-vortex-chatbox')];
	return $labels[$group['k']] ?? __('other', 'gsm-ai-vortex-chatbox');
}

# totals in the period: ['reasons' => [key => n], 'scores' => [0..9 => n]]
function gsmVtxBlockedTotals($start, $end) {
	$out = ['reasons' => [], 'scores' => array_fill(0, 10, 0)];
	foreach ((array)get_option('gsmVtxBlocked', []) as $day => $counts) {
		if ($day < $start || $day > $end || !is_array($counts)) continue;
		foreach ($counts as $key => $n) {
			if (preg_match('/^s(\d)$/', $key, $m)) $out['scores'][(int)$m[1]] += (int)$n;
			else $out['reasons'][$key] = (int)($out['reasons'][$key] ?? 0) + (int)$n;
		}
	}
	return $out;
}

# card on Statistics > Conversations
function gsmVtxBlockedCardHtml($start, $end) {
	$totals = gsmVtxBlockedTotals($start, $end);
	$reasons = gsmVtxBlockedReasons();
	$scored = array_sum($totals['scores']);
	$aiErrors = gsmVtxAiErrorGroups($start, $end);
	if ($aiErrors && !isset($totals['reasons']['ai_error'])) $totals['reasons']['ai_error'] = 0; // only admins met them
	# 3.1.6: technical card at the bottom, closed - open by itself only when visitors really saw an error message
	$seen = 0;
	foreach ($totals['reasons'] as $key => $n) if (($reasons[$key][2] ?? true) && $n) $seen += $n;
	ob_start(); ?>
	<details class="gsm-vtx-card gsm-vtx-requests-card gsm-vtx-blocked-card" id="gsm-vtx-blocked"<?php echo $seen ? ' open' : ''; ?>>
		<summary class="gsm-vtx-card-head">
			<h2 class="gsm-vtx-section-title"><?php esc_html_e('Stopped before the AI', 'gsm-ai-vortex-chatbox'); ?>
				<span class="gsm-vtx-blocked-count<?php echo $seen ? ' is-bad' : ''; ?>"><?php echo esc_html($seen ? sprintf(/* translators: %s: number of messages */ _n('%s visitor message refused', '%s visitor messages refused', $seen, 'gsm-ai-vortex-chatbox'), number_format_i18n($seen)) : __('nothing refused', 'gsm-ai-vortex-chatbox')); ?></span></h2>
			<span class="gsm-vtx-card-note"><?php esc_html_e('Technical: messages the chat refused, by reason - not saved as conversations. Admins are never stopped.', 'gsm-ai-vortex-chatbox'); ?></span>
		</summary>
		<?php if ($totals['reasons'] || $scored): ?>
			<?php if ($totals['reasons']): arsort($totals['reasons']); ?>
				<ol class="gsm-vtx-top-list">
					<?php foreach ($totals['reasons'] as $key => $n): $r = $reasons[$key] ?? [$key, '', true]; ?>
						<li><strong><?php echo esc_html($r[0]); ?></strong> <em><?php echo esc_html($r[1]); ?></em>
							<span><?php echo esc_html($n ? sprintf(/* translators: %s: number of times */ _n('%s time', '%s times', $n, 'gsm-ai-vortex-chatbox'), number_format_i18n($n)) . ' · ' . ($r[2] ? __('visitor saw the error message', 'gsm-ai-vortex-chatbox') : __('retried automatically', 'gsm-ai-vortex-chatbox')) : __('only while an admin was testing', 'gsm-ai-vortex-chatbox')); ?></span>
							<?php if ($key === 'ai_error' && ($aiErrors || $n)):
								# the 3 newest always visible, the rest in an accordion; visitor errors from before the log existed = no text
								$aiLogged = array_sum(array_map(function ($g) { return $g['n'] - $g['admin']; }, $aiErrors));
								$aiRow = function ($g) { ?>
									<li><b><?php echo esc_html(($g['s'] ? $g['s'] . ' · ' : '') . gsmVtxAiErrorKindLabel($g)); ?></b>
										<code><?php echo esc_html($g['m'] !== '' ? $g['m'] : __('(no text from the platform)', 'gsm-ai-vortex-chatbox')); ?></code>
										<small><?php echo esc_html(number_format_i18n($g['n']) . '× · ' . __('last', 'gsm-ai-vortex-chatbox') . ' ' . date_i18n(get_option('date_format') . ' H:i', strtotime($g['last'])) . ' · ' . $g['p'] . ($g['admin'] ? ' · ' . sprintf(/* translators: %s: number of errors */ __('%s by an admin / test visitor', 'gsm-ai-vortex-chatbox'), number_format_i18n($g['admin'])) : '')); ?></small></li>
								<?php }; ?>
								<div class="gsm-vtx-ai-errors">
									<?php if ($aiErrors): ?>
										<ul><?php foreach (array_slice($aiErrors, 0, 3) as $g) $aiRow($g); ?></ul>
										<?php if (count($aiErrors) > 3): ?>
											<details><summary><?php echo esc_html(sprintf(/* translators: %s: number of errors */ _n('%s older error', '%s older errors', count($aiErrors) - 3, 'gsm-ai-vortex-chatbox'), number_format_i18n(count($aiErrors) - 3))); ?></summary>
												<ul><?php foreach (array_slice($aiErrors, 3) as $g) $aiRow($g); ?></ul></details>
										<?php endif; ?>
									<?php endif; ?>
									<?php if ($aiErrors && gsmVtxCan('statistics') && gsmVtxStatsCanDelete()): # 2.82; clearing: administrators only (2.96) ?>
										<p><a class="button button-small" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=gsm_vtx_clear_ai_errors'), 'gsm_vtx_clear_ai_errors')); ?>" data-vtx-confirm="<?php echo esc_attr(__('Clear the list of AI platform errors? The counter above stays.', 'gsm-ai-vortex-chatbox')); ?>"><?php esc_html_e('Clear the error list', 'gsm-ai-vortex-chatbox'); ?></a></p>
									<?php endif; ?>
									<?php if ($n > $aiLogged): ?>
										<p><?php echo esc_html(sprintf(/* translators: %s: number of errors */ _n('%s error without details - it happened before the platform\'s answer was saved.', '%s errors without details - they happened before the platform\'s answer was saved.', $n - $aiLogged, 'gsm-ai-vortex-chatbox'), number_format_i18n($n - $aiLogged))); ?></p>
									<?php endif; ?>
								</div>
							<?php endif; ?></li>
					<?php endforeach; ?>
				</ol>
			<?php endif; ?>
			<?php if ($scored): ?>
				<p class="gsm-vtx-card-note"><?php echo esc_html(sprintf(/* translators: %s: number of reCAPTCHA checks */ __('reCAPTCHA scores (%s checks, under 0.5 is refused):', 'gsm-ai-vortex-chatbox'), number_format_i18n($scored))); ?>
					<?php foreach ($totals['scores'] as $bucket => $n): if (!$n) continue; ?>
						<span class="gsm-vtx-score<?php echo $bucket < 5 ? ' is-low' : ''; ?>"><?php echo esc_html(number_format_i18n($bucket / 10, 1) . ': ' . number_format_i18n($n)); ?></span>
					<?php endforeach; ?>
				</p>
			<?php endif; ?>
		<?php else: ?><p class="gsm-vtx-empty"><?php esc_html_e('Nothing stopped in this period.', 'gsm-ai-vortex-chatbox'); ?></p><?php endif; ?>
	</details>
	<?php
	return ob_get_clean();
}

# Statistics: "Clear the error list" (2.82, author: can these be deleted?) - the daily counters stay (they go after 120 days)
add_action('admin_post_gsm_vtx_clear_ai_errors', function () {
	if (!gsmVtxCan('statistics') || !current_user_can('manage_options')) wp_die(esc_html__('Unauthorized', 'gsm-ai-vortex-chatbox'));
	check_admin_referer('gsm_vtx_clear_ai_errors');
	delete_option('gsmVtxAiErrors');
	wp_safe_redirect((wp_get_referer() ?: admin_url('admin.php?page=gsm-vtx-statistics')) . '#gsm-vtx-blocked');
	exit;
});
