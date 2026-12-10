<?php
/**
 * GSM Vortex - Chat request handler (AJAX)
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

add_action('wp_ajax_gsmVtxChatSubmit', 'gsmVtxHandleChat');
add_action('wp_ajax_nopriv_gsmVtxChatSubmit', 'gsmVtxHandleChat');
function gsmVtxHandleChat() {
	@set_time_limit(120); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- the AI answer can take longer than the default limit; silenced where hosts disable it

	// 1. Otvaramo baferovanje na samom početku obrade
	// Svi <link rel="stylesheet"> i HTML tagovi koje tema/Elementor generišu skupljaće se ovde
	ob_start();

	# WordPress adds slashes to $_POST ("" -> \") - removed, otherwise the model sees and repeats id=\"123\"
	// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- public chat endpoint, signed visitor token checked in gsmVtxChatGate() below; free text cleaned by gsmVtxCleanChatText() (sanitize_text_field would drop '<' from questions like '<50 EUR')
	$userMessage = isset($_POST['message']) ? gsmVtxCleanChatText(wp_unslash($_POST['message'])) : '';
	# 2.81: JMBG / card numbers never reach the AI or the statistics; a question is at most 1000 characters (essays cost)
	$userMessage = mb_substr(gsmVtxSafetyMaskPersonal($userMessage), 0, 1000);

	# 2.91: connected to the GSM Vortex hub and the plan is not active -> no AI call
	gsmVtxHubMessageCheck(); // 3.1.62: an expired plan copy -> messages 1, 3, 5... ask the hub first
	if (!gsmVtxHubAllowsChat()) {
		while (ob_get_level()) { ob_end_clean(); }
		wp_send_json_error(['code' => 'plan', 'message' => get_option('gsmVtxErrorMsg', 'Communication problem, please try again.')]);
	}

	# SECURITY
	# bot gate first - blocked requests do not use the visitor's hourly limit, reCAPTCHA or the AI
	$gate = gsmVtxChatGate();
	if ($gate !== '') {
		gsmVtxCountBlocked($gate);
		while (ob_get_level()) { ob_end_clean(); }
		wp_send_json_error(['code' => $gate, 'message' => get_option('gsmVtxErrorMsg', 'Communication problem, please try again.')]);
	}

	# 2.81: 3 answers stopped by the safety check within an hour -> no AI call for this visitor until the hour is over
	if (gsmVtxSafetyStopped(gsmVtxGetVisitorData()['fingerprint'])) {
		gsmVtxCountBlocked('safety_stop');
		while (ob_get_level()) { ob_end_clean(); }
		wp_send_json_error(['code' => 'safety', 'message' => get_option('gsmVtxErrorMsg', 'Communication problem, please try again.')]);
	}

	# privacy (2.78): without the site's cookie / GDPR consent nothing is asked or saved
	if (!gsmVtxHasConsent()) {
		gsmVtxCountBlocked('consent');
		while (ob_get_level()) { ob_end_clean(); }
		wp_send_json_error(['code' => 'consent', 'message' => get_option('gsmVtxErrorMsg', 'Communication problem, please try again.')]);
	}

	# hourly limit check
	$hourlyLimit = (int)get_option('gsmVtxHourlyRate', 100);
	$hourlyLimitMsg = get_option('gsmVtxHourlyRateMsg', 'Hourly limit reached. Please try again later.');
	$ipHash = md5(sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'] ?? '')));
	$transientLimitKey = 'gsm_vtx_limit_' . $ipHash;
	$transientTrustKey = 'gsm_vtx_trusted_' . $ipHash;
	$currentCount = (int)get_transient($transientLimitKey);

	if ($currentCount >= $hourlyLimit) {
		gsmVtxCountBlocked('limit');
		while (ob_get_level()) { ob_end_clean(); }
		wp_send_json_error($hourlyLimitMsg);
	}

	# Recaptcha check
	$recaptchaSecret = get_option('gsmVtxRecaptchaSECRETkey');
	$isTrusted = get_transient($transientTrustKey);

	if (!empty($recaptchaSecret) && !$isTrusted) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- public chat endpoint (works on cached pages, so no WP nonce): the signed visitor token is checked in gsmVtxChatGate() before any AI call
		$token = isset($_POST['recaptcha_token']) ? sanitize_text_field(wp_unslash($_POST['recaptcha_token'])) : '';

		# code 'recaptcha' - the chat script runs reCAPTCHA again and resends (its "verified" mark outlived the server trust)
		if (empty($token) && !current_user_can('manage_options')) {
			gsmVtxCountBlocked('recaptcha');
			while (ob_get_level()) { ob_end_clean(); }
			wp_send_json_error(['code' => 'recaptcha', 'message' => get_option('gsmVtxErrorMsg', 'Communication problem, please try again.')]);
		}

		if (!empty($token)) {
			$verifyResponse = wp_remote_post('https://www.google.com/recaptcha/api/siteverify', [
				'body' => [
					'secret'	 => $recaptchaSecret,
					'response' => $token,
					'remoteip' => sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'] ?? ''))
				]
			]);

			$verifyData = json_decode(wp_remote_retrieve_body($verifyResponse));
			if (is_object($verifyData) && isset($verifyData->score)) gsmVtxCountRecaptchaScore($verifyData->score);
			# a person passed once - no reCAPTCHA for this visitor for 6 h (was 1 h; the chat script keeps the same window)
			if (is_object($verifyData) && !empty($verifyData->success) && isset($verifyData->score) && $verifyData->score >= 0.5) {
				set_transient($transientTrustKey, 'true', 6 * HOUR_IN_SECONDS);
			} else {
				if (!current_user_can('manage_options')) {
					# 2.80: a real low score vs. no valid answer from Google (network, key, domain)
					gsmVtxCountBlocked((is_object($verifyData) && !empty($verifyData->success) && isset($verifyData->score)) ? 'bot_score' : 'google');
					while (ob_get_level()) { ob_end_clean(); }
					wp_send_json_error(['code' => 'bot_score', 'message' => get_option('gsmVtxErrorMsg', 'Communication problem, please try again.')]);
				}
			}
		}
	}
	set_transient($transientLimitKey, $currentCount + 1, HOUR_IN_SECONDS);
	# 2.91: staging domains count their messages (monthly cap from the hub) - 3.1.37 (wp.org review): only after every
	# check above, so blocked requests cannot use up the cap and switch the chat off
	gsmVtxHubCountMessage();

	// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- token checked in gsmVtxChatGate() above; history is a list of earlier chat messages, each text is cleaned where it is used (gsmVtxCleanChatText)
	$history = (isset($_POST['history']) && is_array($_POST['history'])) ? wp_unslash($_POST['history']) : [];
	if (empty($userMessage)) {
		while (ob_get_level()) { ob_end_clean(); }
		wp_send_json_error('Empty message');
	}

	$provider = gsmVtxGetProvider();
	if (!gsmVtxAiConfigured()) {
		while (ob_get_level()) { ob_end_clean(); }
		wp_send_json_error('Configuration missing.');
	}

	try {
		// Poziv funkcije koja prikuplja podatke sa sajta (i gde Basel tema ubacuje svoj CSS)
		$searchContext = gsmVtxBuildSearchContext($userMessage, $history);
		# feature "Chat knows the page" (2.75): product / page / category products of the page first in DATABASE
		$currentPage = gsmVtxCurrentPage();
		# 2.85: search words by the AI - any language, a described need, follow-ups; price / cheapest in any language too
		$tWords = microtime(true); // 3.1.39: how long the visitor waits, part by part (View Chat, model speed)
		$aiWords = $searchContext['term'] !== '' ? gsmVtxAiSearchTerms($searchContext['term'], $searchContext['prev_messages'], $currentPage['name'] ?? '', $searchContext['prev_term']) : null;
		$msWords = $searchContext['term'] !== '' ? (int)round((microtime(true) - $tWords) * 1000) : 0;
		# 2.93: price and "cheapest" from the question come with the Worker's search plan (no price words in the plugin)
		$plan = gsmVtxSearchPlan();
		if ($plan) {
			if (is_array($plan['price'] ?? null)) $searchContext['price'] = ['min' => max(0, (int)($plan['price']['min'] ?? 0)), 'max' => max(0, (int)($plan['price']['max'] ?? 0))];
			if (in_array($plan['sort'] ?? null, ['asc', 'desc'], true)) $searchContext['sort'] = $plan['sort'];
		}
		if ($aiWords) {
			if ($aiWords['sort']) $searchContext['sort'] = $aiWords['sort'];
			if ($aiWords['price'] && !$searchContext['price']) $searchContext['price'] = $aiWords['price'];
		}
		$searchedWords = $aiWords ? implode(', ', array_merge($aiWords['terms'], $aiWords['broader'])) : '';
		# message that came from the site search (feature "Site search uses the chat", 2.77) - marked in the log
		$fromSearch = (sanitize_text_field(wp_unslash($_POST['src'] ?? '')) === 'search' && gsmVtxSearchMode() !== 'off'); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- token checked in gsmVtxChatGate() above
		if ($currentPage) $searchContext['pinned'] = array_values(array_unique(array_merge($currentPage['pin'], $searchContext['pinned'])));
		$databaseData = gsmVtxGetContextData($searchContext['term'], $searchContext['pinned'], [
			'prev_term' => $searchContext['prev_term'],
			'price'	 => $searchContext['price'],
			'sort'		=> $searchContext['sort'],
			'ai'		=> $aiWords
		]);
		# 3.1.67: the site's own REST routes (Settings > Knowledge > Custom data sources) as DATABASE "site_data"
		$brainSources = array_values(array_filter((array)($plan['ai']['sources'] ?? []), 'is_string'));
		[$databaseData, $dataSourcesUsed] = gsmVtxDataSourcesAdd($databaseData, $userMessage, $searchContext['prev_term'] ?? '', $brainSources);

		$contents = [];

		if (is_array($history)) {
			# Frontend pushes current message into history before sending - remove it, it is appended below as $userMessage
			$lastMsg = end($history);
			if (is_array($lastMsg) && ($lastMsg['sender'] ?? '') === 'user' && gsmVtxCleanChatText($lastMsg['text'] ?? '') === $userMessage) {
				array_pop($history);
			}

			# last 5 questions + answers (was 3) - the model keeps the topic longer
			foreach (array_slice($history, -10) as $msg) {
				if (!is_array($msg) || !isset($msg['text'])) continue;
				$role = (($msg['sender'] ?? '') === 'user') ? 'user' : 'model';
				$contents[] = [
					'role' => $role,
					// new lines kept - model sees its previous answers as written; an earlier answer stuck in a loop goes
					// once-only (a long repeated answer in the history makes the next one loop too)
					'parts' => [['text' => gsmVtxTrimRepeats(gsmVtxStripProductImages(gsmVtxSafetyMaskPersonal(gsmVtxCleanChatText($msg['text']))))]]
				];
			}
		}

		$contents[] = [
			'role' => 'user',
			'parts' => [['text' => $userMessage]]
		];

		# Gemini expects conversation to start with user and roles to alternate:
		# drop leading model messages, merge consecutive messages with the same role (e.g. after a failed answer)
		while (!empty($contents) && $contents[0]['role'] !== 'user') array_shift($contents);
		$normalized = [];
		foreach ($contents as $c) {
			$lastIndex = count($normalized) - 1;
			if ($lastIndex >= 0 && $normalized[$lastIndex]['role'] === $c['role']) {
				$normalized[$lastIndex]['parts'][0]['text'] .= "\n\n" . $c['parts'][0]['text'];
			} else {
				$normalized[] = $c;
			}
		}
		$contents = $normalized;

		# 2.93: the only brain is the GSM Vortex edge (includes/hub-brain.php) - rules, the AI call with the shop's key and
		# the answer check; no rules in the plugin. Edge unreachable -> the site's own search results (no AI)
		$replyLang = gsmVtxReplyLanguage($aiWords['lang'] ?? ''); // 3.1.35: only the owner's customer languages
		# 3.1.36: languages of the question and of the answer, for View Chat (flag + translation into the plugin language)
		$msgLangs = array_filter(['ln' => gsmVtxLangFromName($aiWords['lang'] ?? ''), 'rl' => gsmVtxLangFromName($replyLang)]);
		$tAnswer = microtime(true);
		$brain = gsmVtxBrainChat($contents, $databaseData, $currentPage['text'] ?? '', $replyLang, $userMessage);
		$msAnswer = (int)round((microtime(true) - $tAnswer) * 1000);
		if (is_array($brain['keys'] ?? null)) gsmVtxBrainKeys($brain['keys']);
		if ($brain === null) $brain = ['ok' => true, 'text' => gsmVtxBrainDownAnswer($databaseData), 'safety' => '', 'down' => true];
		# 3.1.39: health + speed of the model that answered (the backup when the main one failed); timing for the log
		$timing = empty($brain['down']) ? ['w' => $msWords] + gsmVtxAiAfterAnswer($provider, $brain, $msAnswer) : [];
		$result = $brain;
		$safety = '';
		if (($brain['safety'] ?? '') !== '') {
			# the Worker stopped the answer (canary / tags / rules) - it sends what the AI wanted to say for View Chat
			$result['ok'] = true;
			$result['text'] = (string)($brain['blocked_text'] ?? '');
		}
		if ($result['ok']) {
			# 2.81: checked before anything else - a copy of the instructions or an invented discount code never leaves the
			# server; the visitor gets the safe answer, the admin sees in View Chat what the AI wanted to send
			$safety = (string)($brain['safety'] ?? '');
			if ($safety === '' && empty($brain['down']) && gsmVtxSafetyInventedCoupon($result['text'])) $safety = 'coupon'; // needs the shop's coupons
			if ($safety !== '') {
				$blockedText = mb_substr($result['text'], 0, 4000);
				$result['text'] = gsmVtxText('gsmVtxSafetyReplyText');
				if (!current_user_can('manage_options') && !gsmVtxIsTestVisitor()) {
					gsmVtxSafetyAddStrike(gsmVtxGetVisitorData()['fingerprint']);
					gsmVtxCountBlocked('safety');
				}
			}
			# "asked for, but not available" tag (2.76) - out of the answer before anything else, the visitor never sees it
			# an answer stuck in a loop (one sentence over and over) -> each sentence once (2.78)
			$answerText = gsmVtxTrimRepeats($result['text']);
			$notFound = gsmVtxExtractNotFound($answerText);
			# "Inquiry to the seller" button (2.77): safe form of the AI's tag for the chat script; removed while the feature is off
			gsmVtxNormalizeContactSeller($answerText);
			gsmVtxNormalizeTalkSeller($answerText); // "Talk to the seller" buttons (2.78)
			gsmVtxNormalizeOrderStatus($answerText); // order status form (2.78)
			gsmVtxNormalizeWaitlist($answerText); // "Notify me when it is back" (2.82)
			$aiResponse = gsmVtxMarkVariableAtc(gsmVtxAddProductImages(gsmVtxFixLocalLinks($answerText)));

			# chat answers again - problem notice in wp-admin is no longer valid
			if (get_option('gsmVtxAiAlert')) delete_option('gsmVtxAiAlert');
			// 3.1 model health: counted in gsmVtxAiAfterAnswer() above (3.1.39: the model that really answered)

			if (function_exists('WC') && isset(WC()->session)) {
				WC()->session->set('gsm_vtx_active', 'yes');
			}
			$gsmVtxAssistRow = 0; // conversation row for the sales attribution cookie (set below when statistics are on)

			if (get_option('gsmVtxStatsEnabled')) {
				global $wpdb;
				$tableName = $wpdb->prefix . 'gsm_vtx_sessions';

				# 1. IP, User Agent and Fingerprint
				$visitor = gsmVtxGetVisitorData();
				$ipAddress = $visitor['ip'];
				$userAgent = $visitor['user_agent'];
				$fingerprint = $visitor['fingerprint'];
				if ($notFound && !gsmVtxIsTestVisitor()) gsmVtxLogRequest($notFound, $fingerprint, $currentPage['ref'] ?? null);
				# FAQ for the admin (2.78): the question tied to the item it is about
				if (gsmVtxFaqEnabled() && $safety === '' && empty($brain['down']) && !gsmVtxIsTestVisitor()) gsmVtxFaqCollect($userMessage, $aiResponse, $currentPage['ref'] ?? null, $fingerprint);

				# 2. Secure Lookup using Prepare
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, the current conversation row must be read fresh
				$existing = $wpdb->get_row($wpdb->prepare(
					'SELECT id, chat_log FROM %i WHERE session_id = %s LIMIT 1',
					$tableName, $fingerprint
				));

				if ($existing) {
					$currentLog = json_decode($existing->chat_log, true);
					if (!is_array($currentLog)) $currentLog = [];
					
					$currentLog[] = [
						'q' => mb_substr($userMessage, 0, 1000),
						'r' => mb_substr($aiResponse, 0, 8000) 
					] + ($currentPage ? ['pg' => $currentPage['ref']] : []) + ($notFound ? ['nf' => ['q' => $notFound['q'], 'r' => $notFound['reason']]] : []) + ($fromSearch ? ['src' => 'search'] : []) + ($searchedWords !== '' ? ['kw' => $searchedWords] : []) + ($dataSourcesUsed ? ['ds' => implode(', ', $dataSourcesUsed)] : []) + ($safety !== '' ? ['sb' => $safety, 'sbx' => $blockedText] : []) + $msgLangs + ($timing ? ['tm' => $timing] : []) + ['t' => current_time('mysql')];

					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, write
					$wpdb->update(
						$tableName,
						[
							'chat_log'	 => wp_json_encode($currentLog, JSON_UNESCAPED_UNICODE),
							'msg_count'	=> count($currentLog),
							'last_updated' => current_time('mysql'),
							'ip_address'	 => $ipAddress
						],
						['id' => $existing->id],
						['%s', '%d', '%s', '%s'],
						['%d']
					);
					$gsmVtxAssistRow = (int)$existing->id;
				} else {
					$newLog = [[
						'q' => mb_substr($userMessage, 0, 1000),
						'r' => mb_substr($aiResponse, 0, 8000)
					] + ($currentPage ? ['pg' => $currentPage['ref']] : []) + ($notFound ? ['nf' => ['q' => $notFound['q'], 'r' => $notFound['reason']]] : []) + ($fromSearch ? ['src' => 'search'] : []) + ($searchedWords !== '' ? ['kw' => $searchedWords] : []) + ($dataSourcesUsed ? ['ds' => implode(', ', $dataSourcesUsed)] : []) + ($safety !== '' ? ['sb' => $safety, 'sbx' => $blockedText] : []) + $msgLangs + ($timing ? ['tm' => $timing] : []) + ['t' => current_time('mysql')]];

					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- own table, write
					$wpdb->insert(
						$tableName,
						[
							'session_id'	 => $fingerprint,
							'ip_address'	 => $ipAddress,
							'user_agent'	 => $userAgent,
							'chat_log'	 => wp_json_encode($newLog, JSON_UNESCAPED_UNICODE),
							'msg_count'	=> 1,
							'atc_hits'	 => 0,
							'last_updated' => current_time('mysql')
						],	
						['%s', '%s', '%s', '%s', '%d', '%d', '%s']
					);
					$gsmVtxAssistRow = (int)$wpdb->insert_id;
				}
			}
			# the visitor talked to the chat: remember it for the sales attribution (core.php, 2.92)
			if (function_exists('WC')) gsmVtxAssistSet('chat', $gsmVtxAssistRow);

			// 2. Brišemo kompletan bafer (uklanjamo sav naknadno ubačeni CSS/HTML) pre slanja odgovora
			while (ob_get_level()) {
				ob_end_clean();
			}

			wp_send_json_success($aiResponse);
		} else {
			$error_info = $result['error'];
			gsmVtxAiReportProblem($result, $provider);
			// 3.1 model health: counted in gsmVtxAiAfterAnswer() above
			gsmVtxLogAiError($result['kind'], $result['status'], $error_info, $provider);
			if (!current_user_can('manage_options')) gsmVtxCountBlocked('ai_error');
			# 2.81: the question is saved with the error - View Chat shows what the visitor asked and that it failed
			gsmVtxSaveFailedQuestion($userMessage, $result['kind'], $result['status'], $error_info, $currentPage);

			while (ob_get_level()) {
				ob_end_clean();
			}

			# platform error details only for admins - visitors see generic message
			if (!empty($error_info) && current_user_can('manage_options')) {
				wp_send_json_error((gsmVtxProviders()[$provider]['label'] ?? 'AI') . ' error: ' . $error_info);
			} else {
				wp_send_json_error(get_option('gsmVtxErrorMsg', 'Communication problem, please try again.'));
			}
		}

	} catch (Exception $e) {
		gsmVtxLogAiError('other', 0, $e->getMessage(), $provider);
		if (!current_user_can('manage_options')) gsmVtxCountBlocked('ai_error');
		gsmVtxSaveFailedQuestion($userMessage, 'other', 0, $e->getMessage(), $currentPage ?? null);
		while (ob_get_level()) {
			ob_end_clean();
		}
		# exception text (OAuth, network...) only for admins
		wp_send_json_error(current_user_can('manage_options') ? $e->getMessage() : get_option('gsmVtxErrorMsg', 'Communication problem, please try again.'));
	}
}

# a question the AI platform did not answer (2.81): same conversation row as the answered ones, empty answer + 'err'
function gsmVtxSaveFailedQuestion($question, $kind, $status, $message, $page = null) {
	if (!get_option('gsmVtxStatsEnabled') || $question === '') return;
	global $wpdb;
	$table = $wpdb->prefix . 'gsm_vtx_sessions';
	$visitor = gsmVtxGetVisitorData();
	$entry = ['q' => mb_substr($question, 0, 1000), 'r' => '', 'err' => ['k' => (string)$kind, 's' => (int)$status, 'm' => mb_substr(wp_strip_all_tags((string)$message), 0, 160)]]
		+ ($page ? ['pg' => $page['ref']] : []) + ['t' => current_time('mysql')];
	$existing = $wpdb->get_row($wpdb->prepare('SELECT id, chat_log FROM %i WHERE session_id = %s LIMIT 1', $table, $visitor['fingerprint'])); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, row must be read fresh
	if ($existing) {
		$log = json_decode($existing->chat_log, true);
		if (!is_array($log)) $log = [];
		$log[] = $entry;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, write
		$wpdb->update($table, ['chat_log' => wp_json_encode($log, JSON_UNESCAPED_UNICODE), 'msg_count' => count($log), 'last_updated' => current_time('mysql'), 'ip_address' => $visitor['ip']], ['id' => $existing->id], ['%s', '%d', '%s', '%s'], ['%d']);
	} else {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- own table, write
		$wpdb->insert($table, ['session_id' => $visitor['fingerprint'], 'ip_address' => $visitor['ip'], 'user_agent' => $visitor['user_agent'], 'chat_log' => wp_json_encode([$entry], JSON_UNESCAPED_UNICODE), 'msg_count' => 1, 'atc_hits' => 0, 'last_updated' => current_time('mysql')], ['%s', '%s', '%s', '%s', '%d', '%d', '%s']);
	}
}

/**
 * 2.93: answer without the AI when the GSM Vortex edge cannot be reached - the site's own search results (in-stock
 * products first, then posts / pages) as Markdown links; the normal answer steps add the product cards.
 */
function gsmVtxBrainDownAnswer($databaseData) {
	$data = json_decode(preg_replace('/^DATABASE:\s*/', '', (string)$databaseData), true);
	$products = $other = [];
	foreach (is_array($data) ? $data : [] as $group => $items) {
		if ($group === 'product_categories' || !is_array($items)) continue;
		foreach ($items as $item) {
			if (!is_array($item) || empty($item['title']) || empty($item['link'])) continue;
			if (isset($item['stock'])) {
				if ($item['stock'] === 'In Stock') $products[] = '- [' . html_entity_decode($item['title']) . '](' . $item['link'] . ')' . (!empty($item['price']) ? ' - ' . $item['price'] : '');
			} else {
				$other[] = '- [' . html_entity_decode($item['title']) . '](' . $item['link'] . ')';
			}
		}
	}
	$lines = array_slice(array_merge($products, $other), 0, 5);
	if (!$lines) return gsmVtxText('gsmVtxBrainDownEmptyText');
	return gsmVtxText('gsmVtxBrainDownText') . "\n\n" . implode("\n", $lines);
}
