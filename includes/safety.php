<?php
/**
 * GSM Vortex - Safety on the site (2.81; 2.93: the built-in safety rules and the answer check live only in the GSM
 * Vortex edge brain - nothing of them is in the plugin any more)
 * - invented coupon codes are checked here, because only the site knows its WooCommerce coupons
 * - personal numbers (JMBG, payment card) are cut out of the message before the AI and the statistics see it
 * - a visitor with 3 blocked answers in an hour is stopped before the AI for an hour
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

# "kod POPUST30", "coupon: WELCOME" - a code that is not a WooCommerce coupon of this shop was made up by the AI
function gsmVtxSafetyInventedCoupon($answer) {
	if (!preg_match_all('/\b(?i:kod(?:a|om|u)?|code|kupon\w*|coupon\w*|vaučer\w*|vaucer\w*|voucher\w*)\b[^\n\[\]]{0,24}?[\s:"\'„“«*`]+([A-Z0-9][A-Z0-9_-]{3,19})\b/u', wp_strip_all_tags($answer), $m)) return false;
	foreach ($m[1] as $i => $code) {
		$isKod = (bool)preg_match('/^kod/i', ltrim($m[0][$i]));
		if (!preg_match('/[A-Z]/', $code) || ($isKod && !preg_match('/\d/', $code))) continue; // "kod nas", "kod BEX-a"
		if (!function_exists('wc_get_coupon_id_by_code') || !wc_get_coupon_id_by_code($code)) return true;
	}
	return false;
}

# JMBG (13 digits with a valid control digit) and payment card numbers (Luhn) out of a customer's message
function gsmVtxSafetyMaskPersonal($text) {
	$text = preg_replace_callback('/(?<!\d)(\d{13})(?!\d)/', function ($m) {
		$d = array_map('intval', str_split($m[1]));
		$s = 7 * ($d[0] + $d[6]) + 6 * ($d[1] + $d[7]) + 5 * ($d[2] + $d[8]) + 4 * ($d[3] + $d[9]) + 3 * ($d[4] + $d[10]) + 2 * ($d[5] + $d[11]);
		$k = 11 - ($s % 11);
		if ($k > 9) $k = 0;
		return ($k === $d[12] && (int)substr($m[1], 2, 2) >= 1 && (int)substr($m[1], 2, 2) <= 12) ? '[JMBG removed]' : $m[1];
	}, (string)$text);
	return preg_replace_callback('/(?<![\d-])(?:\d[ -]?){12,18}\d(?![\d-])/', function ($m) {
		$digits = preg_replace('/\D/', '', $m[0]);
		$sum = 0;
		foreach (array_reverse(str_split($digits)) as $i => $c) { $n = (int)$c * ($i % 2 ? 2 : 1); $sum += $n > 9 ? $n - 9 : $n; }
		return ($sum % 10 === 0 && !preg_match('/^(\d)\1+$/', $digits)) ? '[card number removed]' : $m[0];
	}, $text);
}

# blocked answers per visitor in the last hour; 3 -> stopped before the AI until the hour is over
function gsmVtxSafetyStrikes($fingerprint) { return (int)get_transient('gsm_vtx_safe_' . md5($fingerprint)); }
function gsmVtxSafetyAddStrike($fingerprint) {
	$key = 'gsm_vtx_safe_' . md5($fingerprint);
	set_transient($key, (int)get_transient($key) + 1, HOUR_IN_SECONDS);
}
function gsmVtxSafetyStopped($fingerprint) { return !current_user_can('manage_options') && !gsmVtxIsTestVisitor() && gsmVtxSafetyStrikes($fingerprint) >= 3; }

function gsmVtxSafetyReasons() {
	return [
		'canary'	=> __('copy of the instructions (internal code)', 'gsm-ai-vortex-chatbox'),
		'tags'		=> __('copy of the instructions (tag formats)', 'gsm-ai-vortex-chatbox'),
		'rules'		=> __('copy of the instructions (rules word for word)', 'gsm-ai-vortex-chatbox'),
		'coupon'	=> __('invented discount code', 'gsm-ai-vortex-chatbox'),
	];
}

# View Chat: the answer the visitor did not get (2.81)
function gsmVtxChatLogSafetyLine($message) {
	if (empty($message['sb'])) return '';
	$reason = gsmVtxSafetyReasons()[$message['sb']] ?? $message['sb'];
	$out = '<div class="gsm-vtx-msg-nf gsm-vtx-msg-safety"><span class="dashicons dashicons-shield" aria-hidden="true"></span>' . esc_html__('Blocked by the safety check:', 'gsm-ai-vortex-chatbox') . ' <strong>' . esc_html($reason) . '</strong> · ' . esc_html__('the visitor got the safe answer above', 'gsm-ai-vortex-chatbox');
	if (!empty($message['sbx'])) $out .= '<details><summary>' . esc_html__('What the AI wanted to send', 'gsm-ai-vortex-chatbox') . '</summary><div class="gsm-vtx-msg-safety-text">' . nl2br(esc_html($message['sbx'])) . '</div></details>';
	return $out . '</div>';
}

# View Chat: a question the AI platform did not answer (2.81 - before, failed questions left no trace)
function gsmVtxChatLogErrorLine($message) {
	if (empty($message['err'])) return '';
	$e = $message['err'];
	return '<div class="gsm-vtx-msg-nf gsm-vtx-msg-error"><span class="dashicons dashicons-warning" aria-hidden="true"></span>' . esc_html__('AI platform error:', 'gsm-ai-vortex-chatbox') . ' <strong>' . esc_html(gsmVtxAiErrorKindLabel(['k' => $e['k'] ?? 'other', 'm' => $e['m'] ?? '']) . (!empty($e['s']) ? ' ' . (int)$e['s'] : '')) . '</strong> · ' . esc_html__('the visitor saw the error message', 'gsm-ai-vortex-chatbox') . '</div>';
}

/**
 * Personality / WooCommerce rules: what would hurt if a visitor got the AI to retell it (2.81) - no AI can keep its
 * instructions 100 % secret, so the owner is warned while writing them
 */
function gsmVtxPersonalityWarnings($text) {
	$text = (string)$text;
	$out = [];
	if (preg_match('/(popust|rabat|discount|mar[žz]|margin|nabavn)\w*[^\n]{0,40}\d+\s*%|\d+\s*%[^\n]{0,40}(popust|rabat|discount|mar[žz]|margin)/iu', $text)) $out[] = __('discount or margin numbers (e.g. "max discount 15%") - a visitor could ask for exactly that', 'gsm-ai-vortex-chatbox');
	if (preg_match('/\b(?i:kupon\w*|coupon\w*|kod za popust|discount code)\b[^\n]{0,24}\b[A-Z0-9]{4,}\b/u', $text)) $out[] = __('a discount code - it would be given to anyone who asks', 'gsm-ai-vortex-chatbox');
	if (preg_match('/(lozink\w*|password|passwd|api[ _-]?key|secret|token)\s*[:=]|\b(sk-[A-Za-z0-9_-]{12,}|AIza[0-9A-Za-z_-]{20,})/iu', $text)) $out[] = __('a password or a key', 'gsm-ai-vortex-chatbox');
	return $out;
}

function gsmVtxPersonalityWarningsHtml($text) {
	$warnings = gsmVtxPersonalityWarnings($text);
	$out = '<p class="description gsm-vtx-public-note"><span class="dashicons dashicons-visibility" aria-hidden="true"></span> ' . esc_html__('Treat everything written here as public: the built-in safety rules and the answer check stop visitors from getting it out, but no AI can keep its instructions 100 % secret.', 'gsm-ai-vortex-chatbox') . '</p>';
	if (!$warnings) return $out;
	$out .= '<div class="notice notice-warning gsm-vtx-notice inline gsm-vtx-public-warning"><p><strong>' . esc_html__('Better not keep this here:', 'gsm-ai-vortex-chatbox') . '</strong></p><ul>';
	foreach ($warnings as $w) $out .= '<li>' . esc_html($w) . '</li>';
	return $out . '</ul></div>';
}
