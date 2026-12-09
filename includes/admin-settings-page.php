<?php
/**
 * GSM Vortex - Settings page (tabs) HTML
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

function gsmVtxAdminScreenHtml() {
	# 1. Data Prep
	$gsmAllRoutes = gsmVtxAllRouteKeys();
	$gsmAllRoutes = array_filter($gsmAllRoutes, 'gsmVtxFilterRelevantRoutes');
	$gsmSelectedRoutes = get_option('gsmVtxSelectedRoutes', gsmVtxGetDefaultRoutes());
	
	$gsmTopPart = array_intersect($gsmAllRoutes, $gsmSelectedRoutes);
	$gsmBottomPart = array_diff($gsmAllRoutes, $gsmSelectedRoutes);
	$gsmSortedRoutes = array_merge($gsmTopPart, $gsmBottomPart);

	$gsmJsonInput = get_option('gsmVtxServiceAccountJson');
	$gsmCurrentLocation = get_option('gsmVtxLocation', 'us-central1');
	$gsmPrimaryColor = get_option('gsmVtxPrimaryColor', '#1a73e8');
	$gsmDefaultState = get_option('gsmVtxDefaultState', 'closed');
	$gsmRecaptchaApiKey = get_option('gsmVtxRecaptchaAPIkey', '');
	$gsmRecaptchaSecretKey = get_option('gsmVtxRecaptchaSECRETkey', '');
	$gsmHourlyRate = get_option('gsmVtxHourlyRate', '100');
	$gsmHourlyRateMsg = get_option('gsmVtxHourlyRateMsg', 'Hourly limit reached.');
	$gsmErrorMsg = get_option('gsmVtxErrorMsg', 'Communication problem, please try again.');

	$gsmSendBtnText = get_option('gsmVtxSendBtnText', 'Send');
	$gsmClearChatText = get_option('gsmVtxClrChatText', 'Clear Chat');
	$gsmVtxMinimizeChat = get_option('gsmVtxMinimizeChat', 'Minimize Chat');
	$gsmVtxExpandChat = get_option('gsmVtxExpandChat', 'Expand / restore chat');
	$gsmVtxDesktopSize = get_option('gsmVtxDesktopSize', 'normal');
	$gsmVtxToggleAnimationTime = get_option('gsmVtxToggleAnimationTime', '20');
	$gsmDefaultState = get_option('gsmVtxDefaultState', 'closed');

	$gsmContextLimit = get_option('gsmVtxContextLimit', '12'); 
	$gsmContextTrim = get_option('gsmVtxContextTrim', '500');

	$gsmDecodedJson = json_decode($gsmJsonInput, true);
	$gsmIsValidJson = ($gsmDecodedJson && isset($gsmDecodedJson['project_id'], $gsmDecodedJson['private_key']));

	$gsmIsWooActive = class_exists('WooCommerce');
	$gsmAtcBtnLabel = get_option('gsmVtxAtcBtnLabel', '🛒 Add to Cart');
	$gsmAtcSuccessMsg = get_option('gsmVtxAtcSuccessMsg', '✅ Added!');

	$gsmWpDateFormat = get_option('date_format');
	$gsmJsDateFormat = str_replace(['d', 'j', 'm', 'n', 'Y', 'y'], ['dd', 'd', 'mm', 'm', 'yy', 'y'], $gsmWpDateFormat);

	$gsmActiveProvider = gsmVtxGetProvider();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view parameter
	$gsmShowWizard = isset($_GET['gsm_vtx_wizard']) || (!gsmVtxAiConfigured() && get_option('gsmVtxWizard', '') === '');

	if ( ! function_exists( 'get_plugin_data' ) ) {
		require_once( ABSPATH . 'wp-admin/includes/plugin.php' );
	}
	# plain header data (no markup): with markup WordPress appends "<cite>By ...</cite>" to the description;
	# translated (2.98) - the description follows the plugin language
	$gsmPluginData = get_plugin_data( GSM_VTX_FILE, false, true );
	$gsmVersion	= $gsmPluginData['Version'];
	$gsmDesc	= trim((string)($gsmPluginData['Description'] ?? '')) ?: false;

	// (2.96: the unused jQuery UI datepicker + its Google CDN theme removed - WordPress.org allows no offloaded assets)
	?>

	<?php
	# system status strip - what works at a glance, each item opens its tab
	$gsmAlert = get_option('gsmVtxAiAlert');
	$gsmRelActive = function_exists('relevanssi_do_query');
	$gsmStatus = [
		[
			'tab' => 'gsm-tab-api', 'label' => __('AI link', 'gsm-ai-vortex-chatbox'),
			'state' => !gsmVtxAiConfigured() ? 'off' : ((is_array($gsmAlert) && !empty($gsmAlert['kind'])) ? 'bad' : 'ok'),
			'value' => gsmVtxAiConfigured() ? gsmVtxProviders()[$gsmActiveProvider]['label'] . ' · ' . gsmVtxGetModel($gsmActiveProvider) : __('Not connected', 'gsm-ai-vortex-chatbox'),
		],
		[
			'tab' => 'gsm-tab-security', 'label' => __('Bot shield', 'gsm-ai-vortex-chatbox'),
			'state' => ($gsmRecaptchaApiKey !== '' && $gsmRecaptchaSecretKey !== '') ? 'ok' : 'warn',
			'value' => ($gsmRecaptchaApiKey !== '' && $gsmRecaptchaSecretKey !== '') ? __('reCAPTCHA v3 + hourly limit', 'gsm-ai-vortex-chatbox') : __('Hourly limit only', 'gsm-ai-vortex-chatbox'),
		],
		[
			'tab' => 'gsm-tab-context', 'label' => __('Product search', 'gsm-ai-vortex-chatbox'),
			'state' => !$gsmRelActive ? 'off' : (get_option('relevanssi_indexed') === 'done' ? 'ok' : 'warn'),
			'value' => !$gsmRelActive ? __('Standard WordPress search', 'gsm-ai-vortex-chatbox') : (get_option('relevanssi_indexed') === 'done' ? __('Relevanssi · index built', 'gsm-ai-vortex-chatbox') : __('Relevanssi · index not built', 'gsm-ai-vortex-chatbox')),
		],
		[
			'tab' => 'gsm-vtx-card-tracking', 'label' => __('Flight log', 'gsm-ai-vortex-chatbox'),
			'state' => get_option('gsmVtxStatsEnabled') ? 'ok' : 'off',
			'value' => get_option('gsmVtxStatsEnabled') ? __('Conversations recorded', 'gsm-ai-vortex-chatbox') : __('Off', 'gsm-ai-vortex-chatbox'),
		],
	];
	?>
	<div class="wrap gsm-vtx-admin-container gsm-vtx-space"<?php gsmVtxThemeAttrs(); ?>>
		<div class="gsm-vtx-hero">
			<div class="gsm-vtx-hero-logo" aria-hidden="true"><span class="gsm-vtx-orbit"></span><img src="<?php echo esc_url(plugins_url('assets/images/gsm-vortex-icon-spin.svg', GSM_VTX_FILE)); ?>" alt=""></div>
			<div class="gsm-vtx-hero-text">
				<p class="gsm-vtx-kicker"><?php esc_html_e('AI commerce assistant · Mission control', 'gsm-ai-vortex-chatbox'); ?></p>
				<h1>GSM Vortex <span class="gsm-vtx-badge">v<?php echo esc_html($gsmVersion); ?> PRO</span></h1>
				<?php if ($gsmDesc): ?><p class="gsm-vtx-hero-desc"><?php echo esc_html($gsmDesc); ?></p><?php endif; ?>
				<?php echo wp_kses(gsmVtxBrandSignature('settings-header'), gsmVtxBrandAllowedHtml()); ?>
			</div>
			<div class="gsm-vtx-hero-actions">
				<?php gsmVtxRenderThemePicker(true); /* 3.1.62: languages + menu place are tabs / cards here */ ?>
				<button type="button" class="gsm-vtx-btn-glow gsm-vtx-wizard-open">&#128640; <?php esc_html_e('Setup wizard', 'gsm-ai-vortex-chatbox'); ?></button>
				<?php if (function_exists('gsmVtxManualUrl')): ?><a class="button gsm-vtx-manual-link" href="<?php echo esc_url(gsmVtxManualUrl()); ?>" target="_blank" rel="noopener">&#128214; <?php esc_html_e('Manual', 'gsm-ai-vortex-chatbox'); ?></a><?php endif; ?>
			</div>
		</div>

		<nav class="gsm-vtx-status" aria-label="<?php esc_attr_e('System status', 'gsm-ai-vortex-chatbox'); ?>">
			<?php foreach ($gsmStatus as $gsmItem): ?>
				<a href="#<?php echo esc_attr($gsmItem['tab']); ?>" class="gsm-vtx-status-item is-<?php echo esc_attr($gsmItem['state']); ?>">
					<span class="gsm-vtx-status-label"><span class="gsm-vtx-dot"></span><?php echo esc_html($gsmItem['label']); ?></span>
					<span class="gsm-vtx-status-value" title="<?php echo esc_attr($gsmItem['value']); ?>"><?php echo esc_html($gsmItem['value']); ?></span>
				</a>
			<?php endforeach; ?>
		</nav>
		<hr class="wp-header-end">

		<?php if (!gsmVtxAiConfigured()): ?>
			<div class="notice notice-info gsm-vtx-notice"><p><?php esc_html_e('The chat is not visible on your site yet - connect an AI platform first (Setup wizard or the Connection tab).', 'gsm-ai-vortex-chatbox'); ?></p></div>
		<?php endif; ?>

		<?php 
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view parameter
		if (isset($_GET['settings-updated']) && sanitize_key(wp_unslash($_GET['settings-updated'])) === 'true'): ?>
			<div class="notice notice-success gsm-vtx-notice gsm-vtx-notice-tx inline is-dismissible"><p>✔ <?php esc_html_e('Settings saved successfully!', 'gsm-ai-vortex-chatbox'); ?></p></div>
		<?php endif; ?>

		<?php 
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view parameter
		if (isset($_GET['cache_cleared']) && absint(wp_unslash($_GET['cache_cleared'])) === 1): ?>
			<div class="notice notice-warning gsm-vtx-notice gsm-vtx-notice-tx inline is-dismissible"><p>✔ <?php esc_html_e('Cache cleared successfully!', 'gsm-ai-vortex-chatbox'); ?></p></div>
		<?php endif; ?>

		<?php 
		settings_errors('gsmVtxSettingsGroup'); 
		?>

		<?php
		# json error
		if ($gsmActiveProvider === 'vertex' && !empty($gsmJsonInput) && !$gsmIsValidJson): ?>
			<div class="notice notice-error gsm-vtx-notice"><p><strong><?php esc_html_e('Error:', 'gsm-ai-vortex-chatbox'); ?></strong> <?php esc_html_e('Invalid JSON key format.', 'gsm-ai-vortex-chatbox'); ?></p></div>
		<?php endif; ?>

		<?php # settings search (2.73) - outside the form, Enter must not save ?>
		<div class="gsm-vtx-settings-search" role="search">
			<span class="dashicons dashicons-search" aria-hidden="true"></span>
			<input type="search" id="gsm-vtx-settings-search" autocomplete="off" placeholder="<?php esc_attr_e('Search settings... (e.g. cart, reCAPTCHA, color, welcome)', 'gsm-ai-vortex-chatbox'); ?>" aria-label="<?php esc_attr_e('Search settings', 'gsm-ai-vortex-chatbox'); ?>">
			<span class="gsm-vtx-search-info" aria-live="polite"></span>
		</div>

		<h2 class="nav-tab-wrapper gsm-nav-tab-wrapper">
			<a href="#gsm-tab-api" class="nav-tab"><?php echo wp_kses(gsmVtxTabIcon('globe'), gsmVtxAllowedHtml()); ?><?php esc_html_e('Connection', 'gsm-ai-vortex-chatbox'); ?></a>
			<a href="#gsm-tab-context" class="nav-tab"><?php echo wp_kses(gsmVtxTabIcon('database'), gsmVtxAllowedHtml()); ?><?php esc_html_e('Knowledge', 'gsm-ai-vortex-chatbox'); ?></a>
			<a href="#gsm-tab-ui" class="nav-tab"><?php echo wp_kses(gsmVtxTabIcon('palette'), gsmVtxAllowedHtml()); ?><?php esc_html_e('Look & texts', 'gsm-ai-vortex-chatbox'); ?></a>
			<a href="#gsm-tab-languages" class="nav-tab"><?php echo wp_kses(gsmVtxTabIcon('chat'), gsmVtxAllowedHtml()); ?><?php esc_html_e('Languages', 'gsm-ai-vortex-chatbox'); ?></a>
			<a href="#gsm-tab-features" class="nav-tab"><?php echo wp_kses(gsmVtxTabIcon('star'), gsmVtxAllowedHtml()); ?><?php esc_html_e('Features', 'gsm-ai-vortex-chatbox'); ?></a>
			<a href="#gsm-tab-security" class="nav-tab"><?php echo wp_kses(gsmVtxTabIcon('shield'), gsmVtxAllowedHtml()); ?><?php esc_html_e('Protection', 'gsm-ai-vortex-chatbox'); ?></a>
			<a href="#gsm-tab-system" class="nav-tab"><?php echo wp_kses(gsmVtxTabIcon('chart'), gsmVtxAllowedHtml()); ?><?php esc_html_e('System', 'gsm-ai-vortex-chatbox'); ?></a>
		</h2>

		<form method="post" action="options.php">
			<?php settings_fields('gsmVtxSettingsGroup'); ?>
			
			<input type="hidden" id="gsm_active_tab_referer" name="_wp_http_referer" value="<?php echo esc_attr(isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : ''); ?>" />

			<?php
			# every tab is a function in includes/admin-settings-tabs.php (2.73), settings grouped in cards
			$gsmTabData = [
				'provider' => $gsmActiveProvider, 'isWoo' => $gsmIsWooActive,
				'sortedRoutes' => $gsmSortedRoutes, 'selectedRoutes' => $gsmSelectedRoutes,
				'contextLimit' => $gsmContextLimit, 'contextTrim' => $gsmContextTrim,
				'primaryColor' => $gsmPrimaryColor, 'defaultState' => $gsmDefaultState, 'desktopSize' => $gsmVtxDesktopSize, 'nudge' => $gsmVtxToggleAnimationTime,
				'sendBtn' => $gsmSendBtnText, 'clearChat' => $gsmClearChatText, 'minimize' => $gsmVtxMinimizeChat, 'expand' => $gsmVtxExpandChat,
				'atcLabel' => $gsmAtcBtnLabel, 'atcSuccess' => $gsmAtcSuccessMsg,
				'recaptchaKey' => $gsmRecaptchaApiKey, 'recaptchaSecret' => $gsmRecaptchaSecretKey,
				'hourlyRate' => $gsmHourlyRate, 'hourlyRateMsg' => $gsmHourlyRateMsg, 'errorMsg' => $gsmErrorMsg,
			];
			# 3.1.62: tabs grouped by what the owner wants to do; right column = where am I + every card of the tab
			# (assets/js/admin-settings-nav.js)
			?>
			<div class="gsm-vtx-settings-layout">
				<div class="gsm-vtx-settings-main">
			<?php
			gsmVtxSettingsTabApi($gsmTabData);
			gsmVtxSettingsTabContext($gsmTabData);
			gsmVtxSettingsTabUi($gsmTabData);
			gsmVtxSettingsTabLanguages();
			gsmVtxSettingsTabFeatures();
			gsmVtxSettingsTabSecurity($gsmTabData);
			gsmVtxSettingsTabSystem();
			?>
				</div>
				<aside class="gsm-vtx-settings-side" aria-label="<?php esc_attr_e('On this tab', 'gsm-ai-vortex-chatbox'); ?>">
					<nav class="gsm-vtx-nav" data-vtx-nav>
						<p class="gsm-vtx-nav-crumb" data-vtx-nav-crumb></p>
						<ol class="gsm-vtx-nav-list" data-vtx-nav-list></ol>
					</nav>
				</aside>
			</div>

			<div class="gsm-vtx-footer">
				<?php submit_button(__('Save Settings', 'gsm-ai-vortex-chatbox'), 'primary', 'submit', false); /* 3.1.62: Clear AI Cache moved to System */ ?>
			</div>
		</form>
		<?php gsmVtxRenderBrandBar(); ?>
	</div>

	<?php gsmVtxRenderWizard($gsmShowWizard); ?>

	<?php gsmVtxAdminJs('admin-wizard.js', 'gsmVtxSettingsPage', ['cfg' => [
			'ajax'	=> admin_url('admin-ajax.php'),
			'nonce'	=> wp_create_nonce('gsm_vtx_admin'),
			'providers' => array_map(function($p) { return $p['label']; }, gsmVtxProviders()),
			'i18n'	=> [
				'testing'		=> __('Testing...', 'gsm-ai-vortex-chatbox'),
				'failed'		=> __('Test failed - the server did not answer.', 'gsm-ai-vortex-chatbox'),
				'next'			=> __('Next', 'gsm-ai-vortex-chatbox'),
				'testNext'		=> __('Test & continue', 'gsm-ai-vortex-chatbox'),
				'finish'		=> __('Launch the chat', 'gsm-ai-vortex-chatbox') . ' 🚀',
				'saving'		=> __('Saving...', 'gsm-ai-vortex-chatbox'),
				'copied'		=> __('Copied', 'gsm-ai-vortex-chatbox'),
				'noSiteKey'		=> __('Paste the site key first.', 'gsm-ai-vortex-chatbox'),
				'siteKeyFailed'	=> __('The site key did not work - check the key and that this domain is added to it.', 'gsm-ai-vortex-chatbox'),
				'reloadKey'		=> __('Save the settings and reload the page to test a different site key.', 'gsm-ai-vortex-chatbox'),
				'platform'		=> __('AI platform', 'gsm-ai-vortex-chatbox'),
				'model'			=> __('Model', 'gsm-ai-vortex-chatbox'),
				'chatTitle'		=> __('Chat title', 'gsm-ai-vortex-chatbox'),
				'recaptcha'		=> __('reCAPTCHA', 'gsm-ai-vortex-chatbox'),
				'recaptchaOn'	=> __('keys entered', 'gsm-ai-vortex-chatbox'),
				'recaptchaOff'	=> __('not set - hourly limit only', 'gsm-ai-vortex-chatbox'),
				'notOnAccount'	=> __('not available for this account', 'gsm-ai-vortex-chatbox'),
				'notInRegion'	=> __('not offered in this region', 'gsm-ai-vortex-chatbox'),
				/* translators: %s: region name */
				'scanRegion'	=> __('Checking which models work in %s...', 'gsm-ai-vortex-chatbox'),
				'scanAccount'	=> __('Checking which models your account has...', 'gsm-ai-vortex-chatbox'),
				/* translators: 1: number of models, 2: region name */
				'scanRegionDone' => __('Models that work in %2$s: %1$d', 'gsm-ai-vortex-chatbox'),
				/* translators: %d: number of models */
				'scanAccountDone' => __('Models on your account: %d', 'gsm-ai-vortex-chatbox'),
				/* translators: %d: number of models */
				'scanHidden'	=> __('hidden: %d (other regions or not on your account)', 'gsm-ai-vortex-chatbox'),
				/* translators: %d: number of models */
				'scanHiddenAccount' => __('hidden: %d (not on your account)', 'gsm-ai-vortex-chatbox'),
				'scanFailed'	=> __('Could not check the models right now - the list shows all of them.', 'gsm-ai-vortex-chatbox'),
				/* translators: 1: model ID, 2: region name */
				'modelNotInRegion' => __('%1$s is not offered in %2$s - the chat cannot answer with it there.', 'gsm-ai-vortex-chatbox'),
				/* translators: %s: model ID */
				'useModel'	=> __('Use %s', 'gsm-ai-vortex-chatbox'),
			]
		]]); ?>

	<?php gsmVtxAdminJs('admin-settings-nav.js', 'gsmVtxNav', ['settings' => __('Settings', 'gsm-ai-vortex-chatbox')]); /* 3.1.62 right column */ ?>
	<?php gsmVtxAdminJs('admin-settings-tabs.js'); ?>
	<?php
	gsmVtxRenderThemeScript();
}
