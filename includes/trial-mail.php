<?php
/**
 * GSM Vortex - "Your free trial ends soon" email with this shop's own numbers (2.97, author 2026-11-11).
 *
 * Sent ONCE per trial, by the plugin itself (the numbers never leave the site): the first hourly hub check that sees a
 * trial with 5 days or less left. What the chat did since the trial started - conversations, questions, add to cart,
 * orders and revenue after a chat, best sellers via chat, what visitors asked for but the shop does not sell - and a
 * button to keep the chat (the GSM Vortex account, Sites). Same look as the report emails (the admin's mail theme).
 */

if (!defined('ABSPATH')) exit;

const GSM_VTX_TRIAL_MAIL_DAYS = 5;

add_action('gsm_vtx_hub_refresh', 'gsmVtxTrialMailMaybe', 20);

/** Trial end (timestamp) when this site is in a free trial, else null. */
function gsmVtxTrialEndsAt() {
	$m = gsmVtxHubManifest();
	$ts = null;
	if ($m && ($m['status'] ?? '') === 'trialing' && ($m['kind'] ?? '') !== 'staging' && !empty($m['until'])) $ts = strtotime((string)$m['until']) ?: null;
	return apply_filters('gsm_vtx_trial_ends_at', $ts); // tests set a trial end without a signed manifest
}

/** Sends the email when it is time and it was not sent for this trial yet. Returns true when it was sent now. */
function gsmVtxTrialMailMaybe($now = null) {
	$now = $now ?? time();
	$until = gsmVtxTrialEndsAt();
	if (!$until || $until <= $now || $until - $now > GSM_VTX_TRIAL_MAIL_DAYS * DAY_IN_SECONDS) return false;
	$key = gmdate('Y-m-d', $until);
	if (get_option('gsmVtxTrialMailSent') === $key) return false;
	// mark first: an hourly retry must never send it twice, even when wp_mail fails half way
	update_option('gsmVtxTrialMailSent', $key, false);
	return gsmVtxTrialMailSend(null, $now) === true;
}

/** Numbers since the trial started (30 days before its end, never in the future). */
function gsmVtxTrialMailData($until, $now) {
	$start = wp_date('Y-m-d', max(0, $until - 30 * DAY_IN_SECONDS));
	$end = wp_date('Y-m-d', $now);
	$chat = gsmVtxChatTotals($start, $end);
	$data = ['start' => $start, 'end' => $end, 'chat' => $chat, 'woo' => gsmVtxWooHasData(), 'orders' => 0, 'revenue' => 0, 'sold' => 0, 'top' => [], 'missing' => []];
	if ($data['woo']) {
		$assisted = gsmVtxAssistedOrders($start, $end, true);
		$data['orders'] = count($assisted);
		$data['revenue'] = array_sum($assisted);
		$data['sold'] = (int)(gsmVtxStatsChatItemsSold(['start' => $start, 'end' => $end])['total'] ?? 0);
		$data['top'] = gsmVtxTopProducts($start, $end, true, 5);
	}
	$data['missing'] = gsmVtxRequestGroups($start, $end, 5);
	return $data;
}

/** Builds and sends the email in the site language. $to = null -> the shop's order email / admin email. */
function gsmVtxTrialMailSend($to = null, $now = null) {
	$now = $now ?? time();
	$until = gsmVtxTrialEndsAt() ?? ($now + GSM_VTX_TRIAL_MAIL_DAYS * DAY_IN_SECONDS); // a preview works outside a trial too
	$to = $to ?? gsmVtxReportDefaultRecipient();
	if ($to === '') return __('No recipients.', 'gsm-ai-vortex-chatbox');
	return gsmVtxReportInLanguage(gsmVtxLang(), function () use ($to, $until, $now) {
		$data = gsmVtxTrialMailData($until, $now);
		$days = max(1, (int)ceil(($until - $now) / DAY_IN_SECONDS));
		/* translators: %d: days until the free trial ends */
		$subject = sprintf(_nx('Your GSM Vortex trial ends in %d day - here is what the chat did', 'Your GSM Vortex trial ends in %d days - here is what the chat did', $days, 'trial email', 'gsm-ai-vortex-chatbox'), $days);
		$sent = wp_mail(array_map('trim', explode(',', $to)), $subject, gsmVtxTrialMailHtml($data, $days, $until), ['Content-Type: text/html; charset=UTF-8']);
		return $sent ? true : __('The email could not be sent (wp_mail failed).', 'gsm-ai-vortex-chatbox');
	});
}

function gsmVtxTrialMailHtml($data, $days, $until) {
	$site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
	$theme = get_option('gsmVtxMailTheme');
	$p = gsmVtxMailPalette(is_array($theme) ? ($theme['theme'] ?? 'space') : 'space', is_array($theme) ? ($theme['mode'] ?? 'dark') : 'dark');
	$e = 'esc_html';
	$cell = 'font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;';
	$c = $data['chat'];
	$keepUrl = gsmVtxHubUrl() . '/app/sites';
	$money = function ($v) { return wp_specialchars_decode(wp_strip_all_tags(gsmVtxMoney($v)), ENT_QUOTES); };
	/* translators: %d: days until the free trial ends */
	$title = sprintf(_nx('Your free trial ends in %d day', 'Your free trial ends in %d days', $days, 'trial email', 'gsm-ai-vortex-chatbox'), $days);

	$h = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>' . $e($title) . '</title></head>';
	$h .= '<body style="margin:0;padding:0;background:' . $p['outer'] . ';"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:' . $p['outer'] . ';"><tr><td align="center" style="padding:24px 12px;">';
	$h .= '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background:' . $p['body'] . ';border:1px solid ' . $p['line'] . ';border-radius:14px;overflow:hidden;' . $cell . '">';
	# header
	$h .= '<tr><td style="background:' . $p['head'] . ';' . $p['headImage'] . 'padding:26px 28px;color:' . $p['headText'] . ';' . $cell . '">';
	$h .= '<div style="font-size:12px;letter-spacing:.08em;text-transform:uppercase;color:' . $p['headMuted'] . ';font-weight:600;">' . $e($site) . ' · GSM Vortex</div>';
	$h .= '<div style="font-size:24px;font-weight:800;margin-top:6px;line-height:1.25;">' . $e($title) . '</div>';
	/* translators: 1: start date, 2: trial end date */
	$h .= '<div style="font-size:14px;opacity:.85;margin-top:6px;">' . $e(sprintf(_x('What the chat did for your shop since %1$s. On %2$s the chat disappears from your site unless you choose a plan.', 'trial email', 'gsm-ai-vortex-chatbox'), gsmVtxReportEmailDate($data['start']), gsmVtxReportEmailDate(wp_date('Y-m-d', $until)))) . '</div>';
	$h .= '</td></tr>';

	# the one sentence that sells: money first, then the work the chat did
	if ($data['revenue'] > 0) {
		/* translators: 1: revenue, 2: number of orders */
		$lead = sprintf(_nx('Customers who talked to the chat ordered for %1$s (%2$s order).', 'Customers who talked to the chat ordered for %1$s (%2$s orders).', $data['orders'], 'trial email', 'gsm-ai-vortex-chatbox'), $money($data['revenue']), number_format_i18n($data['orders']));
	} elseif ($c['sessions'] > 0) {
		/* translators: 1: conversations, 2: questions */
		$lead = sprintf(_x('The chat talked to %1$s visitors and answered %2$s questions - day and night, without you.', 'trial email', 'gsm-ai-vortex-chatbox'), number_format_i18n($c['sessions']), number_format_i18n($c['questions']));
	} else {
		$lead = _x('The chat has had no conversations yet. Check that it is visible on your site (Settings > Knowledge) - visitors only use what they see.', 'trial email', 'gsm-ai-vortex-chatbox');
	}
	$h .= '<tr><td style="padding:24px 28px 6px;font-size:18px;font-weight:700;line-height:1.4;color:' . $p['text'] . ';' . $cell . '">' . $e($lead) . '</td></tr>';

	# tiles
	$items = [[_x('Conversations', 'report email', 'gsm-ai-vortex-chatbox'), number_format_i18n($c['sessions'])], [_x('Questions answered', 'report email', 'gsm-ai-vortex-chatbox'), number_format_i18n($c['questions'])]];
	// shop tiles only when there is something to show - a "0" in a sales email works against it
	if ($data['woo']) {
		if ($c['atc']) $items[] = [_x('Add to cart from the chat', 'report email', 'gsm-ai-vortex-chatbox'), number_format_i18n($c['atc'])];
		if ($data['sold']) $items[] = [_x('Pieces sold via chat', 'report email', 'gsm-ai-vortex-chatbox'), number_format_i18n($data['sold'])];
		if ($data['orders']) $items[] = [_x('Orders after a chat', 'report email', 'gsm-ai-vortex-chatbox'), number_format_i18n($data['orders'])];
		if ($data['revenue'] > 0) $items[] = [_x('Revenue after a chat', 'report email', 'gsm-ai-vortex-chatbox'), $money($data['revenue'])];
	}
	if (!$c['sessions']) $items = [];
	if ($items) $h .= '<tr><td style="padding:10px 22px 4px;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>';
	foreach ($items as $i => $it) {
		if ($i && $i % 3 === 0) $h .= '</tr><tr>';
		$h .= '<td width="33%" valign="top" style="padding:6px;"><div style="background:' . $p['tile'] . ';border:1px solid ' . $p['line'] . ';border-radius:10px;padding:12px 14px;' . $cell . '">';
		$h .= '<div style="font-size:12px;color:' . $p['muted'] . ';font-weight:600;">' . $e($it[0]) . '</div>';
		$h .= '<div style="font-size:22px;font-weight:800;color:' . $p['text'] . ';margin-top:4px;white-space:nowrap;">' . $e($it[1]) . '</div></div></td>';
	}
	if ($items) $h .= '</tr></table></td></tr>';

	$section = function ($title, $rows) use ($e, $p, $cell) {
		if (!$rows) return '';
		$out = '<tr><td style="padding:18px 28px 0;"><div style="font-size:15px;font-weight:800;color:' . $p['text'] . ';' . $cell . '"><span style="display:inline-block;width:4px;height:15px;background:' . $p['accent2'] . ';border-radius:2px;vertical-align:-2px;margin-right:8px;"></span>' . $e($title) . '</div>';
		$out .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:6px;font-size:14px;' . $cell . '">';
		foreach ($rows as $i => $r) {
			$b = $i ? '1px solid ' . $p['line'] : '0';
			$out .= '<tr><td style="padding:8px 8px 8px 0;border-top:' . $b . ';color:' . $p['text'] . ';">' . $e($r[0]) . '</td><td align="right" style="padding:8px 0;border-top:' . $b . ';color:' . $p['muted'] . ';white-space:nowrap;font-size:13px;">' . $e($r[1]) . '</td></tr>';
		}
		return $out . '</table></td></tr>';
	};
	$h .= $section(_x('Sold via the chat', 'trial email', 'gsm-ai-vortex-chatbox'), array_map(function ($t) use ($money) {
		/* translators: %s: number of pieces sold */
		return [$t['name'], sprintf(_nx('%s pc', '%s pcs', $t['qty'], 'report email', 'gsm-ai-vortex-chatbox'), number_format_i18n($t['qty'])) . ' · ' . $money($t['total'])];
	}, $data['top']));
	$h .= $section(_x('Asked for, but you do not sell it (yet)', 'trial email', 'gsm-ai-vortex-chatbox'), array_map(function ($g) {
		/* translators: %s: how many times it was asked */
		return [$g['example'], sprintf(_nx('%s time', '%s times', $g['count'], 'report email', 'gsm-ai-vortex-chatbox'), number_format_i18n($g['count']))];
	}, $data['missing']));

	# call to action
	$h .= '<tr><td style="padding:26px 28px 8px;' . $cell . '">';
	$h .= '<a href="' . esc_url($keepUrl) . '" style="display:inline-block;background:#ff5a24;background-image:linear-gradient(135deg,#ff8a3d,#e5251c);color:#ffffff;text-decoration:none;font-weight:800;font-size:16px;padding:14px 22px;border-radius:10px;">' . $e(_x('Keep the chat on my site', 'trial email', 'gsm-ai-vortex-chatbox')) . '</a>';
	$h .= ' &nbsp; <a href="' . esc_url(admin_url('admin.php?page=gsm-vtx-statistics&start_date=' . $data['start'] . '&end_date=' . $data['end'])) . '" style="color:' . $p['muted'] . ';font-size:14px;font-weight:600;">' . $e(_x('Open statistics', 'report email', 'gsm-ai-vortex-chatbox')) . '</a>';
	$h .= '<p style="margin:14px 0 0;font-size:13px;color:' . $p['muted'] . ';line-height:1.5;">' . $e(_x('Monthly or yearly, cancel any time. Your statistics, settings and data stay in your WordPress either way.', 'trial email', 'gsm-ai-vortex-chatbox')) . '</p>';
	$h .= '</td></tr>';
	# footer
	$h .= '<tr><td style="padding:14px 28px 26px;"><p style="margin:0;font-size:12px;color:' . $p['faint'] . ';line-height:1.5;' . $cell . '">' . $e(_x('You get this email once, a few days before the free trial ends. Sent by the GSM Vortex plugin from your own site - the numbers never leave it.', 'trial email', 'gsm-ai-vortex-chatbox')) . '</p></td></tr>';
	$h .= '</table></td></tr></table></body></html>';
	return $h;
}

# "Preview the email" in the GSM Vortex account card (administrators): the email with today's numbers, in the browser
add_action('admin_post_gsm_vtx_trial_mail_preview', function () {
	if (!gsmVtxCan('settings')) wp_die(esc_html__('Unauthorized', 'gsm-ai-vortex-chatbox'));
	check_admin_referer('gsm_vtx_trial_mail_preview');
	$now = time();
	$until = gsmVtxTrialEndsAt() ?? ($now + GSM_VTX_TRIAL_MAIL_DAYS * DAY_IN_SECONDS);
	header('Content-Type: text/html; charset=UTF-8');
	$html = gsmVtxReportInLanguage(gsmVtxLang(), function () use ($until, $now) {
		return gsmVtxTrialMailHtml(gsmVtxTrialMailData($until, $now), max(1, (int)ceil(($until - $now) / DAY_IN_SECONDS)), $until);
	});
	echo '<!doctype html>' . wp_kses(gsmVtxMailDocumentBody($html), gsmVtxMailAllowedHtml());
	exit;
});

function gsmVtxTrialMailPreviewUrl() {
	return wp_nonce_url(admin_url('admin-post.php?action=gsm_vtx_trial_mail_preview'), 'gsm_vtx_trial_mail_preview');
}
