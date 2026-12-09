<?php
/**
 * GSM Vortex - customer texts in the owner's language (3.1.36, author 2026-11-16: "u statistikama mora da piše prepiska
 * na jeziku admina ... i označi gde je vođen chat na originalnom jeziku"; inquiry emails translated too).
 *
 * - Every logged question keeps the language it was written in ('ln') and the language of the answer ('rl'), as catalog
 *   codes (includes/shop-languages.php). View Chat / the list mark a conversation held in another language with its flag.
 * - A conversation in another language than the plugin language is translated once, through the brain (/translate, the
 *   shop's own AI key), and the translation is saved in the log entry ('tr' => [code => ['q', 'r']]); the original
 *   stays and is one click away.
 * - The inquiry email: the customer's message and the conversation come in the email language, the original message
 *   under the translation.
 * Tags ([ADD_TO_CART ...], [PRODUCT_IMAGE ...]) and links never go to the AI as text: they are replaced by ⟦n⟧ and put
 * back; a translation that lost one is not used.
 */
if (!defined('ABSPATH')) exit;

/** Catalog code of the plugin language (the owner's), 'en' when the catalog does not know it. */
function gsmVtxOwnerLangCode($locale = null) {
	return gsmVtxLangFromLocale($locale ?: gsmVtxLang()) ?: 'en';
}

/** Flag + native name of a catalog code ("🇭🇷 Hrvatski"), '' when unknown. */
function gsmVtxLangLabel($code) {
	$c = gsmVtxLangCatalog();
	return isset($c[$code]) ? $c[$code][2] . ' ' . $c[$code][1] : '';
}

/** Tags and links -> ⟦n⟧ placeholders: [masked text, tokens]. */
function gsmVtxTranslateMask($text) {
	$tokens = [];
	$keep = function ($m) use (&$tokens) { $tokens[] = $m[0]; return '⟦' . count($tokens) . '⟧'; };
	$text = preg_replace_callback('/\[[A-Z][A-Z_]{2,}\b[^\]]*\]/', $keep, (string)$text);       // chat tags
	$text = preg_replace_callback('/(?<=\])\([^)\s]+\)/', $keep, $text);                         // Markdown link targets
	$text = preg_replace_callback('~https?://[^\s<>()\[\]⟦]+~u', $keep, $text);                // bare links
	return [$text, $tokens];
}

/** Puts the tokens back; null when the translation lost or doubled one (then the original is shown). */
function gsmVtxTranslateUnmask($text, array $tokens) {
	foreach ($tokens as $i => $token) {
		if (substr_count($text, '⟦' . ($i + 1) . '⟧') !== 1) return null;
	}
	return preg_replace_callback('/⟦(\d+)⟧/u', function ($m) use ($tokens) { return $tokens[(int)$m[1] - 1] ?? ''; }, $text);
}

/**
 * Translates texts into the language $to (catalog code) through the brain. Returns, per text, ['lang' => code of the
 * original ('' unknown), 'text' => translation or the original when it could not be translated], or null (brain / AI
 * failed). One AI call for all texts.
 */
function gsmVtxTranslateTexts(array $texts, $to, $timeout = 60) {
	$texts = array_values(array_map('strval', $texts));
	if (!$texts) return [];
	$masked = array_map('gsmVtxTranslateMask', $texts);
	$r = gsmVtxBrainRequest('/translate', ['ai' => gsmVtxBrainAi(), 'target' => gsmVtxLangName($to) ?: 'English', 'texts' => array_column($masked, 0)], $timeout);
	if (!is_array($r) || empty($r['ok']) || !is_array($r['items'] ?? null) || count($r['items']) !== count($texts)) return null;
	$out = [];
	foreach ($r['items'] as $i => $item) {
		$lang = gsmVtxLangFromName((string)($item['lang'] ?? ''));
		$text = is_string($item['text'] ?? null) ? gsmVtxTranslateUnmask(trim($item['text']), $masked[$i][1]) : null;
		$out[] = ['lang' => $lang, 'text' => ($text === null || $text === '' || $lang === $to) ? $texts[$i] : $text];
	}
	return $out;
}

/** Codes of the languages a log was held in (questions and answers), in order of first use. */
function gsmVtxChatLogLanguages(array $log) {
	$out = [];
	foreach ($log as $e) foreach (['ln', 'rl'] as $k) {
		if (!empty($e[$k]) && is_string($e[$k]) && !in_array($e[$k], $out, true)) $out[] = $e[$k];
	}
	return $out;
}

/** What View Chat should do: 'none' (all in the owner's language / no language known), 'done' (translated), 'needed'. */
function gsmVtxChatTranslateState(array $log, $to) {
	$need = false;
	foreach ($log as $e) {
		foreach (['q' => 'ln', 'r' => 'rl'] as $field => $langKey) {
			if (empty($e[$langKey]) || $e[$langKey] === $to || trim((string)($e[$field] ?? '')) === '') continue;
			if (!isset($e['tr'][$to][$field])) return 'needed';
			$need = true;
		}
	}
	return $need ? 'done' : 'none';
}

/** Translation of an inquiry message for 90 days (3.1.36; since 3.1.40 only the bridge from the email to the inquiry row
 *  and the fallback for older inquiries - gsmVtxInquiryTrOf / gsmVtxInquiryTrSave keep it with the inquiry for good). */
function gsmVtxInquiryTranslation($message, $to, $set = null) {
	$key = 'gsm_vtx_tr_' . md5($to . '|' . $message);
	if ($set !== null) { set_transient($key, $set, 90 * DAY_IN_SECONDS); return $set; }
	$v = get_transient($key);
	return is_string($v) ? $v : null;
}

/**
 * Translates one conversation into $to and saves the translation in its log. $all = also the messages whose language
 * is not known (conversations logged before 3.1.36; the owner pressed "Translate"). Returns true / false (AI failed).
 */
function gsmVtxChatTranslateRow($row, $to, $all = false) {
	global $wpdb;
	$log = json_decode((string)$row->chat_log, true);
	if (!is_array($log)) return false;
	$jobs = []; $texts = [];
	foreach ($log as $i => $e) {
		foreach (['q' => 'ln', 'r' => 'rl'] as $field => $langKey) {
			$text = trim((string)($e[$field] ?? ''));
			if ($text === '' || isset($e['tr'][$to][$field])) continue;
			$lang = (string)($e[$langKey] ?? '');
			if ($lang === $to || ($lang === '' && !$all)) continue;
			$jobs[] = [$i, $field, $langKey]; $texts[] = $text;
		}
	}
	$inquiries = [];
	foreach (gsmVtxInquiriesOf((string)($row->session_id ?? '')) as $inq) {
		if (gsmVtxInquiryTrOf($inq, $to) === null) { $inquiries[] = $inq; $texts[] = $inq->message; }
	}
	if (!$texts) return true;
	$res = gsmVtxTranslateTexts(array_map(function ($t) { return mb_substr($t, 0, 4000); }, $texts), $to);
	if ($res === null) return false;
	$tr = []; // [index => [field => text]] + detected languages
	foreach ($jobs as $n => [$i, $field, $langKey]) {
		$tr[$i]['lang'][$langKey] = $res[$n]['lang'];
		if ($res[$n]['lang'] !== $to) $tr[$i][$field] = $res[$n]['text'];
	}
	foreach ($inquiries as $n => $inq) gsmVtxInquiryTrSave((int)$inq->id, $to, $res[count($jobs) + $n]['text']); // 3.1.40: kept with the inquiry

	# written onto the log as it is NOW - the visitor may have asked something meanwhile
	$table = $wpdb->prefix . 'gsm_vtx_sessions';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, must be read fresh before the write
	$fresh = $wpdb->get_var($wpdb->prepare('SELECT chat_log FROM %i WHERE id = %d', $table, (int)$row->id));
	$now = json_decode((string)$fresh, true);
	if (!is_array($now)) return false;
	foreach ($tr as $i => $t) {
		if (!isset($now[$i]) || ($now[$i]['q'] ?? null) !== ($log[$i]['q'] ?? null)) continue;
		foreach ($t['lang'] as $langKey => $lang) if (empty($now[$i][$langKey]) && $lang !== '') $now[$i][$langKey] = $lang;
		foreach (['q', 'r'] as $field) if (isset($t[$field])) $now[$i]['tr'][$to][$field] = mb_substr($t[$field], 0, 8000);
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, write
	$wpdb->update($table, ['chat_log' => wp_json_encode($now, JSON_UNESCAPED_UNICODE)], ['id' => (int)$row->id], ['%s'], ['%d']);
	return true;
}

/** Bar above a conversation in View Chat: languages it was held in + translation state / buttons. */
function gsmVtxChatLangBar($row, array $log, $to, $translated = false) {
	$langs = gsmVtxChatLogLanguages($log);
	$state = gsmVtxChatTranslateState($log, $to);
	$foreign = array_values(array_diff($langs, [$to]));
	$toName = gsmVtxLangLabel($to);
	$id = (int)$row->id;
	$held = $langs ? '<span class="gsm-vtx-lang-held">' . esc_html__('Conversation in:', 'gsm-ai-vortex-chatbox') . ' ' . implode(' ', array_map(function ($c) use ($to) {
		return '<span class="gsm-vtx-lang-tag' . ($c !== $to ? ' is-foreign' : '') . '">' . esc_html(gsmVtxLangLabel($c)) . '</span>';
	}, $langs)) . '</span>' : '';
	/* translators: %s: flag + language name, e.g. "🇷🇸 Srpski" */
	$translate = '<button type="button" class="gsm-vtx-lang-btn gsm-vtx-tr-go">' . esc_html(sprintf(__('Translate into %s', 'gsm-ai-vortex-chatbox'), $toName)) . '</button>';
	# 3.1.40 (author 2026-11-17: "ostavi u nativnom jeziku, a translate opciju ostavi kao dugme"): never translated by
	# itself - the conversation is shown as written; a saved translation is one click away, a new one is made on click
	if ($state === 'done') {
		/* translators: %s: flag + language name */
		$trLabel = sprintf(__('Translate into %s', 'gsm-ai-vortex-chatbox'), $toName);
		$right = '<button type="button" class="gsm-vtx-lang-btn gsm-vtx-tr-toggle" aria-pressed="' . ($translated ? 'false' : 'true') . '" data-orig="' . esc_attr__('Show original', 'gsm-ai-vortex-chatbox') . '" data-tr="' . esc_attr($trLabel) . '">'
			. esc_html($translated ? __('Show original', 'gsm-ai-vortex-chatbox') : $trLabel) . '</button>';
	} elseif ($state === 'needed') {
		$right = $translate;
	} else {
		# no language known (logged before 3.1.36) or all in the owner's language: translating only on request
		$right = $foreign || !$langs ? $translate : '';
	}
	if ($held === '' && $right === '') return '';
	return '<div class="gsm-vtx-lang-bar" data-id="' . $id . '" data-state="' . esc_attr($state) . '"'
		. ' data-failed="' . esc_attr__('The translation did not work. Try again in a moment.', 'gsm-ai-vortex-chatbox') . '"'
		. ' data-retry="' . esc_attr__('Try again', 'gsm-ai-vortex-chatbox') . '"'
		/* translators: %s: flag + language name */
		. ' data-busy-text="' . esc_attr(sprintf(__('Translating into %s...', 'gsm-ai-vortex-chatbox'), $toName)) . '">' . $held . '<span class="gsm-vtx-lang-act">' . $right . '</span></div>';
}

/**
 * One text of View Chat with its translation: the translation shown, the original kept for "Show original".
 * $html_tr / $html_orig are already escaped HTML. $lang = code of the original.
 */
function gsmVtxChatTrPair($htmlTr, $htmlOrig, $lang) {
	if ($htmlTr === null) return $htmlOrig;
	return '<span class="gsm-vtx-tr">' . $htmlTr . '</span><span class="gsm-vtx-og">' . $htmlOrig . '</span>';
}

/** Small mark under a message written in another language: "🇭🇷 Hrvatski · original" / "translated from". */
function gsmVtxChatLangMark($lang, $to, $translated) {
	if ($lang === '' || $lang === $to) return '';
	$label = gsmVtxLangLabel($lang);
	return '<span class="gsm-vtx-msg-lang' . ($translated ? ' is-tr' : '') . '">'
		/* translators: %s: flag + language name of the original message */
		. '<span class="gsm-vtx-tr">' . esc_html($translated ? sprintf(__('translated from %s', 'gsm-ai-vortex-chatbox'), $label) : $label) . '</span>'
		. ($translated ? '<span class="gsm-vtx-og">' . esc_html($label) . ' · ' . esc_html__('original', 'gsm-ai-vortex-chatbox') . '</span>' : '')
		. '</span>';
}

# View Chat: translate a conversation now (the owner's "Translate into ..." button; 3.1.40: never automatic)
add_action('wp_ajax_gsm_vtx_chat_translate', function () {
	check_ajax_referer('gsm_vtx_admin', 'nonce');
	if (!gsmVtxCan('statistics')) wp_send_json_error();
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table, read fresh
	$row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', $wpdb->prefix . 'gsm_vtx_sessions', absint(wp_unslash($_POST['id'] ?? 0))));
	if (!$row) wp_send_json_error();
	$to = gsmVtxOwnerLangCode();
	if (!gsmVtxChatTranslateRow($row, $to, !empty($_POST['all']))) wp_send_json_error();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table, read fresh after the write
	$row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', $wpdb->prefix . 'gsm_vtx_sessions', (int)$row->id));
	switch_to_locale(gsmVtxLang());
	wp_send_json_success(['html' => gsmVtxRenderChatLog($row, true)]); // the owner asked for it: shown translated
});

/**
 * The inquiry for the seller (3.1.40, author 2026-11-17): the customer's words always as written; a translation into the
 * email language only for a language the owner does not read (gsmVtxOwnerReads: the email language, the site languages,
 * close languages, "Languages you can read as admin"). Adds 'message_tr' + 'message_lang' and, per conversation line, [2] = the
 * translation + 'transcript_lang'. Kept as it is when the AI cannot translate (the email must go anyway).
 */
function gsmVtxInquiryTranslate(array $inq, $locale) {
	$to = gsmVtxOwnerLangCode($locale);
	$reads = gsmVtxOwnerReads($to);
	# the visitor's language from the conversation log: one the owner reads -> no AI call
	$known = (string)($inq['lang'] ?? gsmVtxVisitorLastLang());
	if ($known !== '' && in_array($known, $reads, true)) return $inq;
	$texts = array_merge([$inq['message']], array_map(function ($l) { return mb_substr($l[1], 0, 1200); }, $inq['transcript']));
	$res = gsmVtxTranslateTexts($texts, $to, 20); // the customer waits for the form - short
	if ($res === null) return $inq;
	$foreign = function ($lang) use ($reads) { return $lang !== '' && !in_array($lang, $reads, true); };
	if ($foreign($res[0]['lang']) && $res[0]['text'] !== $inq['message']) {
		$inq['message_lang'] = $res[0]['lang'];
		$inq['message_tr'] = $res[0]['text'];
		$inq['tr_to'] = $to;
		gsmVtxInquiryTranslation($inq['message'], $to, $res[0]['text']);
	}
	foreach ($inq['transcript'] as $i => $line) {
		$r = $res[$i + 1] ?? null;
		if ($r && $foreign($r['lang']) && $r['text'] !== $line[1]) { $inq['transcript'][$i][2] = $r['text']; $inq['transcript_lang'] = $r['lang']; }
	}
	return $inq;
}

/** View Chat script (modal + single conversation page). */
function gsmVtxConvoJs() {
	gsmVtxAdminJs('admin-convo.js', 'gsmVtxConvo', ['ajax' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('gsm_vtx_admin')], []);
}

/** Language code of this visitor's last logged question ('' = not known / statistics off). */
function gsmVtxVisitorLastLang() {
	global $wpdb;
	if (!get_option('gsmVtxStatsEnabled')) return '';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table, read fresh
	$log = $wpdb->get_var($wpdb->prepare('SELECT chat_log FROM %i WHERE session_id = %s ORDER BY last_updated DESC LIMIT 1', $wpdb->prefix . 'gsm_vtx_sessions', gsmVtxGetVisitorData()['fingerprint']));
	$log = json_decode((string)$log, true);
	$last = is_array($log) ? end($log) : null;
	return is_array($last) && is_string($last['ln'] ?? null) ? $last['ln'] : '';
}
