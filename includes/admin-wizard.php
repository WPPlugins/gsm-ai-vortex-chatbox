<?php
/**
 * GSM Vortex - Setup wizard and AI platform fields
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

/**
 * SETUP WIZARD - popup on the settings page after activation (and with the "Setup wizard" button)
 * Saves through its own AJAX handler: options.php would empty every setting that is not in the posted form
 */
register_activation_hook(GSM_VTX_FILE, 'gsmVtxWizardActivation');
function gsmVtxWizardActivation() {
	set_transient('_gsm_vtx_activation_redirect', 1, 60);
}

add_action('admin_init', 'gsmVtxWizardRedirect');
function gsmVtxWizardRedirect() {
	if (!get_transient('_gsm_vtx_activation_redirect')) return;
	delete_transient('_gsm_vtx_activation_redirect');
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only core flag (bulk activation)
	if (wp_doing_ajax() || isset($_GET['activate-multi']) || !gsmVtxCan('settings') || gsmVtxAiConfigured()) return;
	wp_safe_redirect(admin_url('admin.php?page=gsm-vertex-ai-settings&gsm_vtx_wizard=1'));
	exit;
}

add_action('wp_ajax_gsm_vtx_wizard_save', 'gsmVtxWizardSave');
function gsmVtxWizardSave() {
	check_ajax_referer('gsm_vtx_admin', 'nonce');
	if (!gsmVtxCan('settings')) wp_send_json_error(['message' => __('Unauthorized', 'gsm-ai-vortex-chatbox')]);

	$providers = gsmVtxProviders();
	$provider = sanitize_key($_POST['provider'] ?? '');
	if (!isset($providers[$provider])) wp_send_json_error(['message' => __('Choose a platform first.', 'gsm-ai-vortex-chatbox')]);

	if ($provider === 'vertex') {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized field by field in gsmVtxCleanServiceAccount() (PEM newlines kept)
		$raw = trim(wp_unslash($_POST['json'] ?? ''));
		$json = gsmVtxCleanServiceAccount($raw);
		if ($raw !== '') {
			if (!gsmVtxIsValidServiceAccount($json)) wp_send_json_error(['message' => __('The service account JSON is not valid. Copy the whole content of the downloaded file.', 'gsm-ai-vortex-chatbox')]);
			update_option('gsmVtxServiceAccountJson', $json);
		}
		$location = sanitize_key($_POST['location'] ?? '');
		if (isset(gsmVtxVertexLocations()[$location])) update_option('gsmVtxLocation', $location);
	} else {
		$key = trim(sanitize_text_field(wp_unslash($_POST['key'] ?? '')));
		if ($key !== '') update_option($providers[$provider]['keyOption'], $key);
	}

	$models = get_option('gsmVtxModels', []);
	$models = is_array($models) ? $models : [];
	$model = gsmVtxSanitizeModelId(wp_unslash($_POST['model'] ?? '')); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by gsmVtxSanitizeModelId()
	$models[$provider] = $model !== '' ? $model : $providers[$provider]['default'];
	update_option('gsmVtxModels', $models);
	update_option('gsmVtxProvider', $provider);

	foreach (['gsmVtxChatTitle' => 'title', 'gsmVtxWelcomeMsg' => 'welcome'] as $option => $field) {
		$value = isset($_POST[$field]) ? sanitize_text_field(wp_unslash($_POST[$field])) : '';
		if (trim($value) !== '') update_option($option, $value);
	}
	$color = sanitize_hex_color(wp_unslash($_POST['color'] ?? ''));
	if ($color) update_option('gsmVtxPrimaryColor', $color);
	$state = sanitize_text_field(wp_unslash($_POST['state'] ?? ''));
	if (in_array($state, ['open', 'closed'], true)) update_option('gsmVtxDefaultState', $state);
	$menu = sanitize_key(wp_unslash($_POST['menu'] ?? ''));
	if ($menu !== '' && current_user_can('manage_options') && isset(gsmVtxMenuPlaces()[$menu])) update_option('gsmVtxMenuPlace', $menu, false);

	foreach (['gsmVtxRecaptchaAPIkey' => 'site_key', 'gsmVtxRecaptchaSECRETkey' => 'secret_key'] as $option => $field) {
		$value = trim(sanitize_text_field(wp_unslash($_POST[$field] ?? '')));
		if ($value !== '') update_option($option, $value);
	}

	# fresh install: without saved routes the WooCommerce rules are not used - save the same defaults the settings form shows
	if (get_option('gsmVtxSelectedRoutes', null) === null) update_option('gsmVtxSelectedRoutes', array_values(gsmVtxGetDefaultRoutes()));

	update_option('gsmVtxWizard', 'done');
	delete_option('gsmVtxAiAlert');
	wp_send_json_success(['redirect' => admin_url('admin.php?page=gsm-vertex-ai-settings&settings-updated=true')]);
}

add_action('wp_ajax_gsm_vtx_wizard_skip', function() {
	check_ajax_referer('gsm_vtx_admin', 'nonce');
	if (!gsmVtxCan('settings')) wp_send_json_error();
	update_option('gsmVtxWizard', 'skipped');
	wp_send_json_success();
});

/**
 * Platform guide + key/JSON + model + "Test connection" - used in Connection Settings ($context 'tab', fields are
 * part of the options.php form) and in the wizard ($context 'wizard', no name attributes - collected by JS)
 */
function gsmVtxRenderProviderFields($provider, $context = 'tab') {
	$providers = gsmVtxProviders();
	$p = $providers[$provider];
	$guide = gsmVtxProviderGuide($provider);
	$isTab = ($context === 'tab');
	$currentModel = gsmVtxGetModel($provider);
	$isCustom = !isset($p['models'][$currentModel]);
	$isConfigured = ($provider === 'vertex') ? gsmVtxIsValidServiceAccount(get_option('gsmVtxServiceAccountJson', '')) : (trim((string)get_option($p['keyOption'], '')) !== '');
	# ' name="..."' attribute (escaped here) - only when the fields are posted by the settings form
	$name = function($field) use ($isTab) { if ($isTab) echo ' name="' . esc_attr($field) . '"'; }; // 3.1.44: prints, escaped where echoed
	?>
	<div class="gsm-vtx-provider-panel" data-provider="<?php echo esc_attr($provider); ?>">
		<details class="gsm-vtx-howto" <?php echo $isConfigured ? '' : 'open'; ?>>
			<summary><?php esc_html_e('How to get access - step by step', 'gsm-ai-vortex-chatbox'); ?></summary>
			<p><?php echo wp_kses_post($guide['before']); ?></p>
			<ol class="gsm-vtx-steps">
				<?php foreach ($guide['steps'] as $step): ?>
					<li><?php echo wp_kses_post($step[0]); ?>
						<?php if (!empty($step[1])): ?>
							<a href="<?php echo esc_url($step[1]); ?>" target="_blank" rel="noopener" class="button button-small"><?php echo esc_html($step[2]); ?> &#8599;</a>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ol>
			<p class="gsm-vtx-howto-note"><?php echo wp_kses_post($guide['note']); ?></p>
		</details>

		<table class="form-table">
			<?php if ($provider === 'vertex'): ?>
			<tr>
				<th><?php esc_html_e('Service Account JSON', 'gsm-ai-vortex-chatbox'); ?></th>
				<td>
					<?php if ($isTab): ?>
						<?php # the private key is never printed back into the page - only which account is saved
						if ($isConfigured):
							$savedJson = json_decode(get_option('gsmVtxServiceAccountJson'), true); ?>
							<p class="gsm-vtx-saved-key">&#128274; <?php esc_html_e('Saved service account:', 'gsm-ai-vortex-chatbox'); ?>
								<code><?php echo esc_html($savedJson['client_email']); ?></code>
								<span class="description">(<?php echo esc_html__('project', 'gsm-ai-vortex-chatbox') . ' ' . esc_html($savedJson['project_id']); ?>)</span></p>
						<?php endif; ?>
						<textarea name="gsmVtxServiceAccountJson" rows="<?php echo $isConfigured ? 4 : 8; ?>" class="large-text gsm-vtx-monospace gsm-vtx-field-json"
							placeholder="<?php echo esc_attr($isConfigured ? __('Paste a new JSON key only to replace the saved one - leave empty to keep it', 'gsm-ai-vortex-chatbox') : '{ "type": "service_account", ... }'); ?>"></textarea>
						<?php if ($isConfigured): ?>
							<label class="gsm-vtx-remove-key"><input type="checkbox" name="gsmVtxKeyRemove[vertex]" value="1"> <?php esc_html_e('Remove saved key', 'gsm-ai-vortex-chatbox'); ?></label>
						<?php endif; ?>
					<?php else: ?>
						<textarea rows="6" class="large-text gsm-vtx-monospace gsm-vtx-field-json" placeholder="<?php echo esc_attr($isConfigured ? __('Saved - leave empty to keep the current key', 'gsm-ai-vortex-chatbox') : '{ "type": "service_account", ... }'); ?>"></textarea>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th><?php esc_html_e('API Location', 'gsm-ai-vortex-chatbox'); ?></th>
				<td>
					<select<?php $name('gsmVtxLocation'); ?> class="gsm-vtx-field-location">
						<?php foreach (gsmVtxVertexLocations() as $val => $label): ?>
							<option value="<?php echo esc_attr($val); ?>" <?php selected(get_option('gsmVtxLocation', 'us-central1'), $val); ?>><?php echo esc_html($label); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<?php else: ?>
			<tr>
				<th><?php esc_html_e('API Key', 'gsm-ai-vortex-chatbox'); ?></th>
				<td>
					<input type="password"<?php $name($p['keyOption']); ?> value="" class="regular-text gsm-vtx-field-key" autocomplete="new-password"
						placeholder="<?php echo esc_attr($isConfigured ? html_entity_decode(gsmVtxMaskKey(get_option($p['keyOption'])), ENT_QUOTES, 'UTF-8') . ' - ' . __('saved, leave empty to keep', 'gsm-ai-vortex-chatbox') : __('Paste your API key', 'gsm-ai-vortex-chatbox')); ?>">
					<?php if ($isTab && $isConfigured): ?>
						<label class="gsm-vtx-remove-key"><input type="checkbox" name="gsmVtxKeyRemove[<?php echo esc_attr($provider); ?>]" value="1"> <?php esc_html_e('Remove saved key', 'gsm-ai-vortex-chatbox'); ?></label>
					<?php endif; ?>
				</td>
			</tr>
			<?php endif; ?>
			<tr>
				<th><?php esc_html_e('Model', 'gsm-ai-vortex-chatbox'); ?></th>
				<td>
					<select<?php $name('gsmVtxModels[' . $provider . ']'); ?> class="gsm-vtx-field-model">
						<?php foreach ($p['models'] as $modelId => $desc): ?>
							<option value="<?php echo esc_attr($modelId); ?>" data-desc="<?php echo esc_attr($desc); ?>" <?php selected(!$isCustom && $currentModel === $modelId); ?>><?php echo esc_html($modelId . ($modelId === $p['default'] ? ' ★' : '') . (gsmVtxModelLegacy($provider, $modelId) ? ' – ' . __('deprecated (older projects only)', 'gsm-ai-vortex-chatbox') : '')); ?></option>
						<?php endforeach; ?>
						<option value="__custom" data-desc="<?php esc_attr_e('Any model ID the platform offers, e.g. a model released after this plugin version.', 'gsm-ai-vortex-chatbox'); ?>" <?php selected($isCustom); ?>><?php esc_html_e('Custom model ID...', 'gsm-ai-vortex-chatbox'); ?></option>
					</select>
					<input type="text"<?php $name('gsmVtxModelsCustom[' . $provider . ']'); ?> value="<?php echo esc_attr($isCustom ? $currentModel : ''); ?>" class="regular-text gsm-vtx-field-custom" placeholder="<?php esc_attr_e('model ID', 'gsm-ai-vortex-chatbox'); ?>" <?php echo $isCustom ? '' : 'style="display:none"'; ?>>
					<p class="description gsm-vtx-model-desc"></p>
				</td>
			</tr>
			<tr>
				<th></th>
				<td>
					<button type="button" class="button gsm-vtx-test-connection"><?php esc_html_e('Test connection', 'gsm-ai-vortex-chatbox'); ?></button>
					<span class="gsm-vtx-test-result" aria-live="polite"></span>
				</td>
			</tr>
		</table>
	</div>
	<?php
}

# reCAPTCHA v3 keys can only be created in Google's reCAPTCHA admin (no API for classic keys) - link + domain to copy
function gsmVtxRenderRecaptchaHelp() {
	$domain = (string)wp_parse_url(home_url(), PHP_URL_HOST);
	?>
	<details class="gsm-vtx-howto">
		<summary><?php esc_html_e('How to get reCAPTCHA v3 keys (free)', 'gsm-ai-vortex-chatbox'); ?></summary>
		<ol class="gsm-vtx-steps">
			<li><?php esc_html_e('Open the reCAPTCHA admin and sign in with a Google account.', 'gsm-ai-vortex-chatbox'); ?>
				<a href="https://www.google.com/recaptcha/admin/create" target="_blank" rel="noopener" class="button button-small"><?php esc_html_e('Create reCAPTCHA keys', 'gsm-ai-vortex-chatbox'); ?> &#8599;</a></li>
			<li><?php echo wp_kses_post(__('Choose <strong>Score based (v3)</strong> and enter any label (e.g. your store name).', 'gsm-ai-vortex-chatbox')); ?></li>
			<li><?php esc_html_e('Under Domains add:', 'gsm-ai-vortex-chatbox'); ?> <code class="gsm-vtx-domain"><?php echo esc_html($domain); ?></code>
				<button type="button" class="button button-small gsm-vtx-copy" data-copy="<?php echo esc_attr($domain); ?>"><?php esc_html_e('Copy', 'gsm-ai-vortex-chatbox'); ?></button></li>
			<li><?php echo wp_kses_post(__('Submit, then copy the <strong>site key</strong> and the <strong>secret key</strong> into the fields below and click <em>Test keys</em>.', 'gsm-ai-vortex-chatbox')); ?></li>
		</ol>
		<p class="gsm-vtx-howto-note"><?php esc_html_e('Without reCAPTCHA the chat is protected only by the hourly limit per visitor.', 'gsm-ai-vortex-chatbox'); ?></p>
	</details>
	<?php
}

function gsmVtxRenderWizard($autoShow) {
	$providers = gsmVtxProviders();
	$active = gsmVtxGetProvider() ?: 'vertex';
	?>
	<div id="gsm-vtx-wizard" class="gsm-vtx-wizard" data-autoshow="<?php echo $autoShow ? '1' : '0'; ?>"<?php gsmVtxThemeAttrs(); ?> hidden>
		<div class="gsm-vtx-wizard-dialog" role="dialog" aria-modal="true" aria-labelledby="gsm-vtx-wizard-title">
			<div class="gsm-vtx-wizard-head">
				<p class="gsm-vtx-kicker"><?php esc_html_e('Launch sequence', 'gsm-ai-vortex-chatbox'); ?></p>
				<h2 id="gsm-vtx-wizard-title"><?php esc_html_e('GSM Vortex setup', 'gsm-ai-vortex-chatbox'); ?></h2>
				<?php echo wp_kses(gsmVtxLanguagePickerHtml(), gsmVtxAllowedHtml()); ?>
				<button type="button" class="gsm-vtx-wizard-close" aria-label="<?php esc_attr_e('Close', 'gsm-ai-vortex-chatbox'); ?>">&times;</button>
				<?php gsmVtxWizardProgress(1); // 3.0.1: step 1 "Account" is done (the wizard exists only on a connected site) ?>
			</div>

			<div class="gsm-vtx-wizard-body">
				<section data-step="1">
					<h3><?php esc_html_e('Which AI platform should answer your customers?', 'gsm-ai-vortex-chatbox'); ?></h3>
					<div class="gsm-vtx-provider-cards">
						<?php foreach ($providers as $providerId => $provider): ?>
							<label class="gsm-vtx-provider-card">
								<input type="radio" name="gsm_vtx_wiz_provider" value="<?php echo esc_attr($providerId); ?>" <?php checked($active, $providerId); ?>>
								<span class="gsm-vtx-provider-card-title"><?php echo esc_html($provider['label']); ?>
									<?php if ($provider['badge']): ?><em class="gsm-vtx-provider-badge"><?php echo esc_html($provider['badge']); ?></em><?php endif; ?>
								</span>
								<span class="gsm-vtx-provider-card-text"><?php echo esc_html($provider['tagline']); ?></span>
							</label>
						<?php endforeach; ?>
					</div>
					<p class="description"><?php esc_html_e('All platforms receive the same instructions and the same data from your site. The quality and consistency of answers depend on the chosen platform and model. You can switch later in the Connection tab.', 'gsm-ai-vortex-chatbox'); ?></p>
				</section>

				<section data-step="2" hidden>
					<?php # 3.0: guided connection (assets/js/setup-connect.js) - Google login for Vertex / Gemini, guided key for OpenAI / Claude ?>
					<div class="gsm-vtx-cx" aria-live="polite"></div>
					<div class="gsm-vtx-cx-manual" hidden>
						<?php foreach (array_keys($providers) as $providerId) gsmVtxRenderProviderFields($providerId, 'wizard'); ?>
						<p class="gsm-vtx-wizard-anyway" hidden><a href="#"><?php esc_html_e('Continue without a successful test', 'gsm-ai-vortex-chatbox'); ?></a></p>
					</div>
					<?php wp_add_inline_script('gsmVtxSetupConnectJS', 'window.gsmVtxConnectConfig = ' . wp_json_encode(gsmVtxConnectConfig()) . ';', 'before'); ?>
				</section>

				<section data-step="3" hidden>
					<h3><?php esc_html_e('How the chat looks', 'gsm-ai-vortex-chatbox'); ?></h3>
					<table class="form-table">
						<tr><th><label for="gsm-vtx-wiz-title"><?php esc_html_e('Chat title', 'gsm-ai-vortex-chatbox'); ?></label></th>
							<td><input type="text" id="gsm-vtx-wiz-title" class="regular-text" value="<?php echo esc_attr(get_option('gsmVtxChatTitle', 'AI Assistant')); ?>"></td></tr>
						<tr><th><label for="gsm-vtx-wiz-welcome"><?php esc_html_e('Welcome message', 'gsm-ai-vortex-chatbox'); ?></label></th>
							<td><input type="text" id="gsm-vtx-wiz-welcome" class="large-text" value="<?php echo esc_attr(get_option('gsmVtxWelcomeMsg', 'Hello!')); ?>"></td></tr>
						<tr><th><label for="gsm-vtx-wiz-color"><?php esc_html_e('Primary color', 'gsm-ai-vortex-chatbox'); ?></label></th>
							<td><input type="color" id="gsm-vtx-wiz-color" value="<?php echo esc_attr(sanitize_hex_color(get_option('gsmVtxPrimaryColor', '#1a73e8')) ?: '#1a73e8'); ?>"></td></tr>
						<tr><th><label for="gsm-vtx-wiz-state"><?php esc_html_e('When a page opens', 'gsm-ai-vortex-chatbox'); ?></label></th>
							<td><select id="gsm-vtx-wiz-state">
								<option value="closed" <?php selected(get_option('gsmVtxDefaultState', 'closed'), 'closed'); ?>><?php esc_html_e('Chat is minimized', 'gsm-ai-vortex-chatbox'); ?></option>
								<option value="open" <?php selected(get_option('gsmVtxDefaultState', 'closed'), 'open'); ?>><?php esc_html_e('Chat is open', 'gsm-ai-vortex-chatbox'); ?></option>
							</select></td></tr>
						<?php if (current_user_can('manage_options')): # 3.1.53: menu place in the wizard too (author 2026-11-25); default stays low (wp.org review) ?>
						<tr><th><label for="gsm-vtx-wiz-menu"><?php esc_html_e('Place in the admin menu', 'gsm-ai-vortex-chatbox'); ?></label></th>
							<td><select id="gsm-vtx-wiz-menu">
								<?php foreach (gsmVtxMenuLevels() as $place => $label): ?>
									<option value="<?php echo esc_attr($place); ?>" <?php selected(gsmVtxMenuPlace(), $place); ?>><?php echo esc_html($label); ?></option>
								<?php endforeach; ?>
							</select></td></tr>
						<?php endif; ?>
					</table>
					<p class="description"><?php esc_html_e('Buttons, labels, personality and store rules can be changed later in the settings tabs.', 'gsm-ai-vortex-chatbox'); ?></p>
				</section>

				<section data-step="4" hidden>
					<h3><?php esc_html_e('Protection from bots (optional)', 'gsm-ai-vortex-chatbox'); ?></h3>
					<?php gsmVtxRenderRecaptchaHelp(); ?>
					<div class="gsm-vtx-recaptcha-box">
						<table class="form-table">
							<tr><th><?php esc_html_e('Site key', 'gsm-ai-vortex-chatbox'); ?></th><td><input type="text" class="regular-text gsm-vtx-field-site-key" value="<?php echo esc_attr(get_option('gsmVtxRecaptchaAPIkey', '')); ?>"></td></tr>
							<tr><th><?php esc_html_e('Secret key', 'gsm-ai-vortex-chatbox'); ?></th><td><input type="password" class="regular-text gsm-vtx-field-secret-key" autocomplete="new-password" placeholder="<?php echo esc_attr(get_option('gsmVtxRecaptchaSECRETkey', '') !== '' ? __('saved, leave empty to keep', 'gsm-ai-vortex-chatbox') : ''); ?>"></td></tr>
							<tr><th></th><td><button type="button" class="button gsm-vtx-test-recaptcha"><?php esc_html_e('Test keys', 'gsm-ai-vortex-chatbox'); ?></button> <span class="gsm-vtx-test-result" aria-live="polite"></span></td></tr>
						</table>
					</div>
					<p class="description"><?php esc_html_e('You can skip this step and add the keys later in the Protection tab.', 'gsm-ai-vortex-chatbox'); ?></p>
				</section>

				<section data-step="5" hidden>
					<div class="gsm-vtx-launchpad">
						<span class="gsm-vtx-rocket" aria-hidden="true">&#128640;</span>
						<h3><?php esc_html_e('All systems go', 'gsm-ai-vortex-chatbox'); ?></h3>
					</div>
					<ul class="gsm-vtx-wizard-summary"></ul>
					<p><?php esc_html_e('After saving, the chat appears on your site. Ask it something about your products to try it out.', 'gsm-ai-vortex-chatbox'); ?></p>
					<p class="gsm-vtx-test-result gsm-vtx-wizard-save-result" aria-live="polite"></p>
					<p class="gsm-vtx-wizard-help">
						<?php printf(
							/* translators: %s: link to GSM Solutions */
							esc_html__('Need a hand? The GSM Solutions team is here: %s', 'gsm-ai-vortex-chatbox'),
							'<a href="' . esc_url(gsmVtxBrandUrl('wizard')) . '" target="_blank" rel="noopener">gsm.rs &#8599;</a>'
						); ?>
					</p>
				</section>
			</div>

			<div class="gsm-vtx-wizard-foot">
				<button type="button" class="button-link gsm-vtx-wizard-skip"><?php esc_html_e("Skip - I'll set it up myself", 'gsm-ai-vortex-chatbox'); ?></button>
				<span class="gsm-vtx-wizard-spacer"></span>
				<button type="button" class="button gsm-vtx-wizard-back"><?php esc_html_e('Back', 'gsm-ai-vortex-chatbox'); ?></button>
				<button type="button" class="button button-primary gsm-vtx-wizard-next"><?php esc_html_e('Next', 'gsm-ai-vortex-chatbox'); ?></button>
			</div>
		</div>
	</div>
	<?php
}
