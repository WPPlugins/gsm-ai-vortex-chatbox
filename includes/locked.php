<?php
/**
 * GSM Vortex - locked mode (2.92): the site is not connected to a GSM Vortex account.
 * Only this file, hub.php and the admin look are loaded: no chat, no shop hooks, no crons, no statistics - the
 * features do not exist until the site is connected (author 2026-11-06). One admin screen: connect + what you get.
 * Data already in the database (statistics, inquiries, waiting list) stays untouched and comes back after connecting.
 * Loaded from gsm-ai-vertex-context-chatbox.php instead of the full include list.
 */

if (!defined('ABSPATH')) exit;

add_action('admin_menu', function () {
	add_menu_page('GSM Vortex', 'GSM Vortex', 'gsm_vtx_settings', 'gsm-vertex-ai-settings', 'gsmVtxLockedScreenHtml', plugins_url('assets/images/gsm-vortex-icon-spin.svg', GSM_VTX_FILE), gsmVtxMenuPosition());
});

add_action('admin_enqueue_scripts', function ($hook) {
	// every admin page: admin-menu.css sizes the 1108 px menu icon (without it the icon covers the whole screen); 3.1.55:
	// only that small file everywhere - admin.css only on the plugin's screen (wp.org review)
	$menuCss = GSM_VTX_DIR . '/assets/css/admin-menu.css';
	wp_enqueue_style('gsmVtxAdminMenuCSS', plugins_url('assets/css/admin-menu.css', GSM_VTX_FILE), [], file_exists($menuCss) ? filemtime($menuCss) : null);
	if ($hook !== 'toplevel_page_gsm-vertex-ai-settings') return;
	$adminCss = GSM_VTX_DIR . '/assets/css/admin.css';
	wp_enqueue_style('gsmVtxAdminCSS', plugins_url('assets/css/admin.css', GSM_VTX_FILE), [], file_exists($adminCss) ? filemtime($adminCss) : null);
	$css = GSM_VTX_DIR . '/assets/css/admin-space.css';
	wp_enqueue_style('gsmVtxSpaceCSS', plugins_url('assets/css/admin-space.css', GSM_VTX_FILE), ['dashicons'], file_exists($css) ? filemtime($css) : null);
	$motion = GSM_VTX_DIR . '/assets/js/admin-motion.js'; // 3.1.48: card comets on the GPU (locked mode has no admin-theme.php)
	wp_enqueue_script('gsm-vtx-admin-motion', plugins_url('assets/js/admin-motion.js', GSM_VTX_FILE), [], file_exists($motion) ? (string)filemtime($motion) : null, false);
});

add_filter('plugin_action_links_' . plugin_basename(GSM_VTX_FILE), function ($links) {
	array_unshift($links, '<a href="' . esc_url(admin_url('admin.php?page=gsm-vertex-ai-settings')) . '"><strong>' . esc_html__('Connect', 'gsm-ai-vortex-chatbox') . '</strong></a>');
	return $links;
});

/** Plugins screen: one quiet reminder until the site is connected. */
add_action('admin_notices', function () {
	$screen = function_exists('get_current_screen') ? get_current_screen() : null;
	if (!$screen || $screen->id !== 'plugins' || !gsmVtxCan('settings')) return;
	echo '<div class="notice notice-info gsm-vtx-notice"><p><strong>GSM Vortex</strong> - ' . esc_html__('connect this site to your GSM Vortex account to switch the AI assistant on.', 'gsm-ai-vortex-chatbox')
		. ' <a href="' . esc_url(admin_url('admin.php?page=gsm-vertex-ai-settings')) . '">' . esc_html__('Connect', 'gsm-ai-vortex-chatbox') . '</a></p></div>';
});

/** What connecting unlocks: shown dimmed, short - a promise, not a settings wall. */
function gsmVtxLockedFeatures() {
	return [
		['format-chat', __('AI shop assistant', 'gsm-ai-vortex-chatbox'), __('Answers customers 24/7 in their language, knows your products, pages and prices.', 'gsm-ai-vortex-chatbox')],
		['cart', __('Search and add to cart', 'gsm-ai-vortex-chatbox'), __('Finds the right product, shows variations and puts it in the cart from the chat.', 'gsm-ai-vortex-chatbox')],
		['chart-area', __('Statistics and reports', 'gsm-ai-vortex-chatbox'), __('What customers ask, what they did not find, orders helped by the chat - PDF and CSV.', 'gsm-ai-vortex-chatbox')],
		['editor-help', __('Customer questions (FAQ)', 'gsm-ai-vortex-chatbox'), __('Frequent questions grouped by topic, ready to answer once.', 'gsm-ai-vortex-chatbox')],
		['email-alt', __('Inquiries and waiting list', 'gsm-ai-vortex-chatbox'), __('Customers leave a question or ask to be told when a product is back.', 'gsm-ai-vortex-chatbox')],
		['clipboard', __('Order status', 'gsm-ai-vortex-chatbox'), __('Customers check their order in the chat, without calling you.', 'gsm-ai-vortex-chatbox')],
	];
}

function gsmVtxLockedScreenHtml() {
	?>
	<div class="wrap gsm-vtx-admin-container gsm-vtx-space gsm-vtx-locked"<?php gsmVtxThemeAttrs(); ?>>
		<div class="gsm-vtx-hero">
			<div class="gsm-vtx-hero-logo" aria-hidden="true"><span class="gsm-vtx-orbit"></span><img src="<?php echo esc_url(plugins_url('assets/images/gsm-vortex-icon-spin.svg', GSM_VTX_FILE)); ?>" alt=""></div>
			<div class="gsm-vtx-hero-text">
				<p class="gsm-vtx-kicker"><?php esc_html_e('AI commerce assistant · Standing by', 'gsm-ai-vortex-chatbox'); ?></p>
				<h1>GSM Vortex <span class="gsm-vtx-badge">v<?php echo esc_html(gsmVtxVersion()); ?></span></h1>
				<p class="gsm-vtx-hero-desc"><?php esc_html_e('Connect this site to your GSM Vortex account to switch everything on. The first domain gets a 30-day free trial, no card needed.', 'gsm-ai-vortex-chatbox'); ?></p>
				<?php echo wp_kses(gsmVtxBrandSignature('settings-header'), gsmVtxBrandAllowedHtml()); ?>
			</div>
			<div class="gsm-vtx-hero-actions"><?php echo wp_kses(gsmVtxLanguagePickerHtml(), gsmVtxAllowedHtml()); ?></div>
		</div>
		<hr class="wp-header-end">

		<div class="gsm-vtx-locked-connect"><?php gsmVtxHubCard(); ?></div>

		<h2 class="gsm-vtx-locked-title"><?php esc_html_e('Unlocks after connecting', 'gsm-ai-vortex-chatbox'); ?></h2>
		<ul class="gsm-vtx-locked-grid" aria-label="<?php esc_attr_e('Unlocks after connecting', 'gsm-ai-vortex-chatbox'); ?>">
			<?php foreach (gsmVtxLockedFeatures() as [$icon, $title, $desc]): ?>
				<li class="gsm-vtx-locked-item">
					<span class="dashicons dashicons-<?php echo esc_attr($icon); ?>" aria-hidden="true"></span>
					<strong><?php echo esc_html($title); ?></strong>
					<span><?php echo esc_html($desc); ?></span>
					<span class="gsm-vtx-locked-lock dashicons dashicons-lock" title="<?php esc_attr_e('Unlocks after connecting', 'gsm-ai-vortex-chatbox'); ?>"></span>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php gsmVtxRenderBrandBar(); ?>
	</div>
	<?php gsmVtxRenderAccountWizard();
}

/**
 * 3.0.1 (author): the setup wizard starts here - step 1 is the GSM Vortex account, then platform, AI connection, chat,
 * protection (the rest of the wizard opens by itself after connecting, admin-wizard.php). Opens on its own; X shows the
 * locked screen behind it.
 */
function gsmVtxRenderAccountWizard() {
	$connect = wp_nonce_url(admin_url('admin-post.php?action=gsm_vtx_hub_connect'), 'gsm_vtx_hub_connect');
	?>
	<div id="gsm-vtx-wizard" class="gsm-vtx-wizard gsm-vtx-wizard-account"<?php gsmVtxThemeAttrs(); ?>>
		<div class="gsm-vtx-wizard-dialog" role="dialog" aria-modal="true" aria-labelledby="gsm-vtx-wizard-title">
			<div class="gsm-vtx-wizard-head">
				<p class="gsm-vtx-kicker"><?php esc_html_e('Launch sequence', 'gsm-ai-vortex-chatbox'); ?></p>
				<h2 id="gsm-vtx-wizard-title"><?php esc_html_e('GSM Vortex setup', 'gsm-ai-vortex-chatbox'); ?></h2>
				<?php echo wp_kses(gsmVtxLanguagePickerHtml(), gsmVtxAllowedHtml()); ?>
				<button type="button" class="gsm-vtx-wizard-close" aria-label="<?php esc_attr_e('Close', 'gsm-ai-vortex-chatbox'); ?>">&times;</button>
				<?php gsmVtxWizardProgress(0); ?>
			</div>
			<div class="gsm-vtx-wizard-body">
				<section class="gsm-vtx-cx-view">
					<h3><?php esc_html_e('First: your GSM Vortex account', 'gsm-ai-vortex-chatbox'); ?></h3>
					<p class="gsm-vtx-cx-lead"><?php esc_html_e('One click: create a free account or log in, and this site connects by itself. Then the wizard connects your AI platform and the chat goes live.', 'gsm-ai-vortex-chatbox'); ?></p>
					<div class="gsm-vtx-cx-panel">
						<ul class="gsm-vtx-cx-ticks">
							<li><?php esc_html_e('30-day free trial for the first domain, no card needed', 'gsm-ai-vortex-chatbox'); ?></li>
							<li><?php esc_html_e('Your products, conversations and AI keys stay on your site', 'gsm-ai-vortex-chatbox'); ?></li>
							<li><?php esc_html_e('Already have an account? The same button logs you in', 'gsm-ai-vortex-chatbox'); ?></li>
						</ul>
						<p><a class="gsm-vtx-cx-btn is-glow is-big" href="<?php echo esc_url($connect); ?>"><?php esc_html_e('Connect / Create free account', 'gsm-ai-vortex-chatbox'); ?></a></p>
					</div>
				</section>
			</div>
			<div class="gsm-vtx-wizard-foot">
				<button type="button" class="button-link gsm-vtx-wizard-later"><?php esc_html_e('Later', 'gsm-ai-vortex-chatbox'); ?></button>
				<span class="gsm-vtx-wizard-spacer"></span>
			</div>
		</div>
	</div>
	<?php
	gsmVtxAdminJs('admin-locked.js', '', null, []);
}
