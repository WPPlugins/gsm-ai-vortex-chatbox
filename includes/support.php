<?php
/**
 * "Report a problem" (3.1.67, author 2026-12-10): the site admin tells GSM Solutions what does not work, right from
 * Settings > System, without looking for an address.
 *
 * - Sent only on click, signed with the site key to the GSM Vortex hub (POST /api/v1/site/support); the hub saves it,
 *   emails the GSM admins (replies go to the contact email) and sends the customer a confirmation.
 * - Technical details only when the box is ticked, and the admin sees all of them before sending: versions, theme,
 *   active plugins, AI platform + model, server checks, AI errors of the last 7 days. Never AI keys, passwords,
 *   conversations or customer data.
 * - Not connected to a GSM Vortex account (or the hub cannot be reached): the card shows support@gsm.rs and the
 *   WordPress.org support forum instead.
 */

if (!defined('ABSPATH')) exit;

/** Categories (same keys as the hub's SupportReport::CATEGORIES). */
function gsmVtxSupportCategories() {
	return [
		'chat' => __('The chat does not answer or is not shown', 'gsm-ai-vortex-chatbox'),
		'answers' => __('Wrong or strange answers', 'gsm-ai-vortex-chatbox'),
		'settings' => __('Settings / setup', 'gsm-ai-vortex-chatbox'),
		'billing' => __('Plan, payment, account', 'gsm-ai-vortex-chatbox'),
		'other' => __('Something else', 'gsm-ai-vortex-chatbox'),
	];
}

/** Technical details for a report: label => short text. Nothing secret - see the header. Labels stay English (for support). */
function gsmVtxSupportDetails() {
	return function_exists('gsmVtxInLocale') ? gsmVtxInLocale('en_US', 'gsmVtxSupportDetailsBuild') : gsmVtxSupportDetailsBuild();
}

/** Builds the details (called in English, so server check labels are English too). */
function gsmVtxSupportDetailsBuild() {
	$d = [];
	$d['Site'] = (string)wp_parse_url(home_url(), PHP_URL_HOST);
	$d['Plugin'] = gsmVtxPluginVersion();
	$d['WordPress'] = get_bloginfo('version') . (is_multisite() ? ' (multisite)' : '');
	$d['PHP'] = PHP_VERSION;
	$d['Site language'] = get_locale();
	$theme = wp_get_theme();
	$d['Theme'] = $theme->get('Name') . ' ' . $theme->get('Version') . ($theme->parent() ? ' (child of ' . $theme->parent()->get('Name') . ' ' . $theme->parent()->get('Version') . ')' : '');
	$d['WooCommerce'] = defined('WC_VERSION') ? WC_VERSION : 'not active';
	$provider = gsmVtxGetProvider();
	$d['AI platform'] = $provider . ' / ' . gsmVtxGetModel($provider);
	$backup = function_exists('gsmVtxBackupModel') ? gsmVtxBackupModel($provider, gsmVtxGetModel($provider)) : null;
	if ($backup) $d['Backup model'] = (string)$backup;
	$d['Answer speed'] = function_exists('gsmVtxAnswerSpeed') ? gsmVtxAnswerSpeed() : '';
	$d['Chat allowed by the plan'] = function_exists('gsmVtxHubAllowsChat') ? (gsmVtxHubAllowsChat() ? 'yes' : 'no') : '';
	if (function_exists('gsmVtxServerChecks')) {
		foreach (gsmVtxServerChecks() as $c) $d['Server: ' . wp_strip_all_tags($c['label'])] = $c['state'] . ' - ' . wp_strip_all_tags((string)$c['value']);
	}
	if (function_exists('gsmVtxAiErrorGroups')) {
		$tz = wp_timezone();
		$groups = gsmVtxAiErrorGroups((new DateTime('-7 days', $tz))->format('Y-m-d'), (new DateTime('now', $tz))->format('Y-m-d'));
		foreach (array_slice($groups, 0, 5) as $i => $g) {
			$d['AI error ' . ($i + 1)] = $g['n'] . 'x ' . $g['k'] . ($g['s'] ? ' ' . $g['s'] : '') . ' - ' . mb_substr(wp_strip_all_tags((string)$g['m']), 0, 200) . ' (last ' . $g['last'] . ')';
		}
		if (!$groups) $d['AI errors (7 days)'] = 'none';
	}
	$plugins = [];
	$all = function_exists('get_plugins') ? get_plugins() : [];
	foreach ((array)get_option('active_plugins', []) as $file) {
		if (isset($all[$file])) $plugins[] = $all[$file]['Name'] . ' ' . $all[$file]['Version'];
	}
	if ($plugins) $d['Active plugins'] = mb_substr(implode(', ', $plugins), 0, 590);
	return array_map(function ($v) { return mb_substr((string)$v, 0, 590); }, array_filter($d, function ($v) { return $v !== '' && $v !== null; }));
}

add_action('wp_ajax_gsm_vtx_support_send', function () {
	check_ajax_referer('gsm_vtx_support', 'nonce');
	if (!gsmVtxCan('settings')) wp_send_json_error(['message' => __('Not allowed.', 'gsm-ai-vortex-chatbox')], 403);
	$category = sanitize_key(wp_unslash($_POST['category'] ?? ''));
	$message = trim(sanitize_textarea_field(wp_unslash($_POST['message'] ?? '')));
	$email = sanitize_email(wp_unslash($_POST['email'] ?? ''));
	if (!isset(gsmVtxSupportCategories()[$category])) $category = 'other';
	if (mb_strlen($message) < 10) wp_send_json_error(['message' => __('Please describe the problem in a few words (at least 10 characters).', 'gsm-ai-vortex-chatbox')]);
	if (!is_email($email)) wp_send_json_error(['message' => __('Enter an email address where we can answer you.', 'gsm-ai-vortex-chatbox')]);
	if (!gsmVtxHubConnected()) wp_send_json_error(['message' => __('This site is not connected to a GSM Vortex account - write to support@gsm.rs instead.', 'gsm-ai-vortex-chatbox')]);
	$body = ['category' => $category, 'message' => mb_substr($message, 0, 5000), 'email' => $email, 'version' => gsmVtxPluginVersion()];
	if (!empty($_POST['details'])) $body['details'] = gsmVtxSupportDetails();
	$res = gsmVtxHubRequest('POST', '/api/v1/site/support', wp_json_encode($body), 15);
	$code = is_wp_error($res) ? 0 : (int)wp_remote_retrieve_response_code($res);
	if ($code === 200) wp_send_json_success(['message' => __('Sent. Thank you - we will answer you by email (a confirmation is on its way).', 'gsm-ai-vortex-chatbox')]);
	if ($code === 429) wp_send_json_error(['message' => __('Several reports were sent in the last hour. Please write to support@gsm.rs.', 'gsm-ai-vortex-chatbox')]);
	wp_send_json_error(['message' => __('The report could not be sent right now. Please write to support@gsm.rs.', 'gsm-ai-vortex-chatbox')]);
});

/**
 * Card "Report a problem" (Settings > System). The fields have no name - they are not part of the settings form, the
 * script sends them on its own.
 */
function gsmVtxSupportCard() {
	$connected = gsmVtxHubConnected();
	$user = wp_get_current_user();
	gsmVtxCardStart(__('Report a problem', 'gsm-ai-vortex-chatbox'), __('Something does not work? Tell us here - the GSM Vortex team answers by email.', 'gsm-ai-vortex-chatbox'), ['id' => 'gsm-vtx-card-support', 'search' => 'report a problem support help bug contact prijavi problem podrska pomoc greska kontakt']);
	if (!$connected) {
		echo '<p>' . esc_html__('This site is not connected to a GSM Vortex account yet. Write to support@gsm.rs or ask on the WordPress.org support forum.', 'gsm-ai-vortex-chatbox') . '</p>';
		echo '<p><a class="button" href="mailto:support@gsm.rs">support@gsm.rs</a> <a class="button" href="https://wordpress.org/support/plugin/gsm-ai-vortex-chatbox/" target="_blank" rel="noopener">' . esc_html__('Support forum', 'gsm-ai-vortex-chatbox') . '</a></p>';
		gsmVtxCardEnd();
		return;
	}
	?>
	<div class="gsm-vtx-support" data-nonce="<?php echo esc_attr(wp_create_nonce('gsm_vtx_support')); ?>">
		<div class="gsm-vtx-field-row">
			<div class="gsm-vtx-field">
				<label for="gsm-vtx-support-category"><?php esc_html_e('What is it about?', 'gsm-ai-vortex-chatbox'); ?></label>
				<select id="gsm-vtx-support-category">
					<?php foreach (gsmVtxSupportCategories() as $key => $label) echo '<option value="' . esc_attr($key) . '">' . esc_html($label) . '</option>'; ?>
				</select>
			</div>
			<div class="gsm-vtx-field">
				<label for="gsm-vtx-support-email"><?php esc_html_e('Your email for the answer', 'gsm-ai-vortex-chatbox'); ?></label>
				<input type="email" id="gsm-vtx-support-email" class="regular-text" value="<?php echo esc_attr($user->user_email); ?>" autocomplete="email">
			</div>
		</div>
		<div class="gsm-vtx-field">
			<label for="gsm-vtx-support-message"><?php esc_html_e('What happens, and what did you expect?', 'gsm-ai-vortex-chatbox'); ?></label>
			<textarea id="gsm-vtx-support-message" class="large-text" rows="5" maxlength="5000" placeholder="<?php esc_attr_e('e.g. Since yesterday the chat answers "error" to every question on the product pages.', 'gsm-ai-vortex-chatbox'); ?>"></textarea>
		</div>
		<label class="gsm-vtx-check"><input type="checkbox" id="gsm-vtx-support-details" checked> <?php esc_html_e('Attach technical details (helps us find the cause faster)', 'gsm-ai-vortex-chatbox'); ?></label>
		<details class="gsm-vtx-support-what">
			<summary><?php esc_html_e('Exactly what is attached', 'gsm-ai-vortex-chatbox'); ?></summary>
			<p class="description"><?php esc_html_e('Never your AI keys, passwords, conversations or customer data.', 'gsm-ai-vortex-chatbox'); ?></p>
			<table class="widefat striped"><tbody>
				<?php foreach (gsmVtxSupportDetails() as $label => $value) echo '<tr><th scope="row">' . esc_html($label) . '</th><td>' . esc_html($value) . '</td></tr>'; ?>
			</tbody></table>
		</details>
		<p class="gsm-vtx-support-actions">
			<button type="button" class="button button-primary gsm-vtx-support-send"><?php esc_html_e('Send the report', 'gsm-ai-vortex-chatbox'); ?></button>
			<span class="gsm-vtx-support-msg" role="status"></span>
		</p>
		<p class="description"><?php
			/* translators: %s: support email address */
			echo esc_html(sprintf(__('Sent to GSM Solutions through the GSM Vortex service. You can also write to %s.', 'gsm-ai-vortex-chatbox'), 'support@gsm.rs'));
		?></p>
	</div>
	<?php
	gsmVtxCardEnd();
	gsmVtxAdminJs('admin-support.js', 'gsmVtxSupportCfg', [
		'ajax' => admin_url('admin-ajax.php'),
		'T' => ['sending' => __('Sending ...', 'gsm-ai-vortex-chatbox'), 'failed' => __('The report could not be sent right now. Please write to support@gsm.rs.', 'gsm-ai-vortex-chatbox')],
	]);
}
