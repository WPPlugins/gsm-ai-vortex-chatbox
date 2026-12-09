<?php
/**
 * GSM Vortex - Dependency notices and the Relevanssi preset
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

/**
 * DEPENDENCIES - Relevanssi (recommended). WooCommerce is optional since 2.84 (shop parts turn on with it)
 */
add_action('admin_notices', 'gsmVtxDependencyNotices');
function gsmVtxDependencyNotices() {
	// the Relevanssi tip only on the plugin's own screens (wp.org guideline 11), dismissible
	# 3.1.55: a site admin of a multisite network (no "activate_plugins" unless the network allows the Plugins menu) also
	# sees it - with what to ask the network administrator for
	if (!gsmVtxIsPluginScreen() || !(current_user_can('activate_plugins') || (is_multisite() && current_user_can('manage_options')))) return;

	if (function_exists('relevanssi_do_query')) {
		gsmVtxRelevanssiPresetNotice();
		return;
	}
	if (get_user_meta(get_current_user_id(), 'gsmVtxRelevanssiNoticeDismissed', true)) return;

	// admin screen: wp-admin/includes/plugin.php (get_plugins) is already loaded by WordPress
	$isInstalled = array_key_exists('relevanssi/relevanssi.php', get_plugins());
	# 3.1.55: one button does everything (install, activate, recommended settings, index) - before it only opened the
	# plugin installer and nothing told the owner what happened. A site admin of a multisite network cannot install
	# plugins: then only the network administrator can, and the button appears once Relevanssi is installed.
	$canRun = current_user_can('activate_plugins') && ($isInstalled || current_user_can('install_plugins'));
	$setupUrl = wp_nonce_url(admin_url('admin-post.php?action=gsm_vtx_relevanssi_setup'), 'gsm_vtx_relevanssi_setup');
	$dismissUrl = wp_nonce_url(admin_url('admin-post.php?action=gsm_vtx_dismiss_relevanssi'), 'gsm_vtx_dismiss_relevanssi');
	$error = get_transient('gsm_vtx_relevanssi_error_' . get_current_user_id());
	?>
	<div class="notice notice-info gsm-vtx-notice">
		<p><?php /* translators: 1: plugin name, 2: Relevanssi (search plugin) */ echo wp_kses(sprintf(esc_html__('%1$s recommends %2$s for much better search results in the AI chat (partial words, typos, search in categories, tags and custom fields).', 'gsm-ai-vortex-chatbox'), '<strong>GSM Vortex</strong>', '<strong>Relevanssi</strong>'), ['strong' => []]); ?></p>
		<?php if ($error) : delete_transient('gsm_vtx_relevanssi_error_' . get_current_user_id()); ?>
			<p><strong><?php esc_html_e('Relevanssi could not be set up:', 'gsm-ai-vortex-chatbox'); ?></strong> <?php echo esc_html((string)$error); ?></p>
		<?php endif; ?>
		<?php if ($canRun) : ?>
			<p class="description"><?php echo esc_html($isInstalled
				? __('One click activates Relevanssi, applies the recommended settings and builds the search index.', 'gsm-ai-vortex-chatbox')
				: __('One click installs Relevanssi from WordPress.org, activates it, applies the recommended settings and builds the search index.', 'gsm-ai-vortex-chatbox')); ?></p>
		<?php elseif (!current_user_can('activate_plugins')) : ?>
			<p class="description"><?php echo esc_html($isInstalled
				? __('On this network only the network administrator can activate plugins: ask them to activate Relevanssi for this site (or for the whole network). The recommended settings and the search index are then offered here.', 'gsm-ai-vortex-chatbox')
				: __('On this network only the network administrator can install and activate plugins: ask them to install Relevanssi and activate it for this site (or for the whole network). The recommended settings and the search index are then offered here.', 'gsm-ai-vortex-chatbox')); ?></p>
		<?php else : ?>
			<p class="description"><?php esc_html_e('On this network only the network administrator can install plugins: ask them to install Relevanssi (Network Admin > Plugins > Add New). After that, a button here activates and sets it up for this site.', 'gsm-ai-vortex-chatbox'); ?></p>
		<?php endif; ?>
		<p>
			<?php if ($canRun) : ?><a href="<?php echo esc_url($setupUrl); ?>" class="button button-primary"><?php echo esc_html($isInstalled ? __('Activate and set up Relevanssi', 'gsm-ai-vortex-chatbox') : __('Install and set up Relevanssi', 'gsm-ai-vortex-chatbox')); ?></a><?php endif; ?>
			<a href="<?php echo esc_url($dismissUrl); ?>" class="button-link" style="margin-left:10px;"><?php esc_html_e('Dismiss', 'gsm-ai-vortex-chatbox'); ?></a>
		</p>
	</div>
	<?php
}

/**
 * 3.1.55 "Install and set up Relevanssi": install from WordPress.org (only when it is missing and the user may install
 * plugins), activate for this site, recommended settings, then back to the settings page, which builds the index.
 * Only on the owner's click - nothing is downloaded on activation of GSM Vortex.
 */
add_action('admin_post_gsm_vtx_relevanssi_setup', 'gsmVtxHandleRelevanssiSetup');
function gsmVtxHandleRelevanssiSetup() {
	check_admin_referer('gsm_vtx_relevanssi_setup');
	if (!current_user_can('activate_plugins')) wp_die(esc_html__('Unauthorized', 'gsm-ai-vortex-chatbox'));
	$file = 'relevanssi/relevanssi.php';
	$back = admin_url('admin.php?page=gsm-vertex-ai-settings');
	$fail = function ($message) use ($back) {
		set_transient('gsm_vtx_relevanssi_error_' . get_current_user_id(), $message, 300);
		wp_safe_redirect($back);
		exit;
	};

	if (!array_key_exists($file, get_plugins())) {
		if (!current_user_can('install_plugins')) $fail(__('only the network administrator can install plugins on this site.', 'gsm-ai-vortex-chatbox'));
		# FTP / SSH credentials would need a form - then the WordPress installer, which asks for them
		if (get_filesystem_method() !== 'direct') {
			wp_safe_redirect(is_multisite() ? network_admin_url('plugin-install.php?s=relevanssi&tab=search&type=term') : admin_url('plugin-install.php?s=relevanssi&tab=search&type=term'));
			exit;
		}
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		$api = plugins_api('plugin_information', ['slug' => 'relevanssi', 'fields' => ['sections' => false]]);
		if (is_wp_error($api)) $fail($api->get_error_message());
		$skin = new WP_Ajax_Upgrader_Skin();
		$result = (new Plugin_Upgrader($skin))->install($api->download_link);
		if (is_wp_error($result)) $fail($result->get_error_message());
		if (!$result) $fail($skin->get_errors()->get_error_message() ?: __('the download failed.', 'gsm-ai-vortex-chatbox'));
		wp_clean_plugins_cache();
	}

	if (!is_plugin_active($file)) {
		$activated = activate_plugin($file); // this site only - also on a multisite network
		if (is_wp_error($activated)) $fail($activated->get_error_message());
	}
	if (!gsmVtxApplyRelevanssiPreset()) $fail(__('Relevanssi is not active.', 'gsm-ai-vortex-chatbox'));
	wp_safe_redirect(add_query_arg('gsm_vtx_rlv', 'index', $back));
	exit;
}

/**
 * RELEVANSSI PRESET - recommended settings for the chat search
 * Relevanssi defaults already use OR + partial words + relevance; after install it indexes only posts and pages.
 * 3.1.55: indexed = the post types of the routes the chat searches (posts, pages, custom post types, products)
 * + their public taxonomies; products, product categories / tags / brands / attributes only with WooCommerce.
 * Existing post types / taxonomies are kept (merge). Index must be (re)built after this.
 */
function gsmVtxRelevanssiWanted() {
	$types = ['page'];
	# routes not saved yet (fresh install) = the defaults the settings form shows
	$routes = get_option('gsmVtxSelectedRoutes', null);
	if ($routes === null && function_exists('gsmVtxGetDefaultRoutes')) $routes = gsmVtxGetDefaultRoutes();
	foreach ((array)$routes as $route) {
		$type = function_exists('gsmVtxRoutePostType') ? gsmVtxRoutePostType($route) : '';
		# media files are searched by gsmVtxSearchMedia() (alt text, file name) - not through the Relevanssi index
		if ($type !== '' && $type !== 'attachment') $types[] = $type;
	}
	if (class_exists('WooCommerce')) $types[] = 'product';
	$types = array_values(array_unique(array_filter($types, 'post_type_exists')));
	$taxonomies = [];
	foreach ($types as $type) {
		foreach (get_object_taxonomies($type, 'objects') as $tax) { if ($tax->public) $taxonomies[] = $tax->name; }
	}
	return ['types' => $types, 'taxonomies' => array_values(array_unique($taxonomies))];
}

function gsmVtxApplyRelevanssiPreset() {
	if (!function_exists('relevanssi_do_query')) return false;

	update_option('relevanssi_implicit_operator', 'OR');		// any word can match, best matches first
	update_option('relevanssi_fuzzy', 'always');				// partial words: "klup" finds "klupa", "klupe"
	update_option('relevanssi_default_orderby', 'relevance');
	update_option('relevanssi_exact_match_bonus', 'on');
	update_option('relevanssi_index_excerpt', 'on');			// short description / excerpt
	# 3.1.60: public custom fields (ACF: contact details, locations) - the chat reads them (gsmVtxPostFieldsText), so the search must find them too;
	# a field list or "all" chosen by the owner stays
	if ((string)get_option('relevanssi_index_fields', '') === '') update_option('relevanssi_index_fields', 'visible');

	$wanted = gsmVtxRelevanssiWanted();
	$postTypes = array_filter((array)get_option('relevanssi_index_post_types', []), 'is_string');
	update_option('relevanssi_index_post_types', array_values(array_unique(array_merge($postTypes, $wanted['types']))));
	$taxonomies = array_filter((array)get_option('relevanssi_index_taxonomies_list', []), 'is_string');
	update_option('relevanssi_index_taxonomies_list', array_values(array_unique(array_merge($taxonomies, $wanted['taxonomies']))));

	update_option('gsmVtxRelevanssiPreset', 'applied', false);
	return true;
}

/**
 * What differs from recommended Relevanssi settings (empty array = all recommended settings are set)
 */
function gsmVtxRelevanssiPresetDiff() {
	if (!function_exists('relevanssi_do_query')) return [];
	$diff = [];
	if (get_option('relevanssi_implicit_operator') !== 'OR') $diff[] = __('search operator is not OR', 'gsm-ai-vortex-chatbox');
	if (!in_array(get_option('relevanssi_fuzzy'), ['always', 'sometimes'], true)) $diff[] = __('partial words are off', 'gsm-ai-vortex-chatbox');
	if (get_option('relevanssi_index_excerpt') !== 'on') $diff[] = __('short descriptions (excerpts) are not indexed', 'gsm-ai-vortex-chatbox');
	if ((string)get_option('relevanssi_index_fields', '') === '') $diff[] = __('custom fields (e.g. contact details or locations) are not indexed', 'gsm-ai-vortex-chatbox');
	$wanted = gsmVtxRelevanssiWanted();
	$missingTypes = array_diff($wanted['types'], (array)get_option('relevanssi_index_post_types', []));
	/* translators: %s: comma-separated post type names */
	if ($missingTypes) $diff[] = sprintf(__('content not indexed: %s', 'gsm-ai-vortex-chatbox'), implode(', ', $missingTypes));
	$missingTax = array_diff($wanted['taxonomies'], (array)get_option('relevanssi_index_taxonomies_list', []));
	if (!empty($missingTax)) $diff[] = sprintf(/* translators: %s: comma-separated taxonomy names */ __('not indexed: %s', 'gsm-ai-vortex-chatbox'), implode(', ', $missingTax));
	return $diff;
}

/**
 * Fresh Relevanssi install (never indexed) - nothing to overwrite, preset is applied automatically
 */
function gsmVtxMaybeAutoRelevanssiPreset() {
	if (function_exists('relevanssi_do_query') && get_option('relevanssi_indexed') !== 'done' && !get_option('gsmVtxRelevanssiPreset')) {
		gsmVtxApplyRelevanssiPreset();
	}
}
add_action('activated_plugin', function($plugin) {
	if ($plugin === 'relevanssi/relevanssi.php' || $plugin === 'relevanssi-premium/relevanssi.php') gsmVtxMaybeAutoRelevanssiPreset();
});

function gsmVtxRelevanssiIndexUrl() {
	# same slug Relevanssi uses for its menu (free defines RELEVANSSI_PREMIUM as false, so defined() can't tell them apart)
	global $relevanssi_variables;
	$page = !empty($relevanssi_variables['file']) ? plugin_basename($relevanssi_variables['file']) : 'relevanssi/relevanssi.php';
	# 3.1.60: Relevanssi 4.x reads rlv_tab (older versions read tab) - send both so the Indexing tab always opens
	return admin_url('admin.php?page=' . $page . '&rlv_tab=indexing&tab=indexing');
}

function gsmVtxRelevanssiPresetNotice() {
	if (!current_user_can('manage_options')) return;
	$preset = get_option('gsmVtxRelevanssiPreset');

	# preset applied, index not built yet (or just set up by the one-click button): build it here, with progress (3.1.55)
	$justSetUp = isset($_GET['gsm_vtx_rlv']) && sanitize_key(wp_unslash($_GET['gsm_vtx_rlv'])) === 'index'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows a notice, the indexing AJAX checks its own nonce
	if ($justSetUp || ($preset === 'applied' && get_option('relevanssi_indexed') !== 'done')) {
		gsmVtxAdminJs('admin-relevanssi.js', 'gsmVtxRelevanssi', [
			'ajax' => admin_url('admin-ajax.php'),
			'nonce' => wp_create_nonce('gsm_vtx_relevanssi_index'),
			'auto' => $justSetUp,
			'texts' => [
				'running' => __('Building the search index...', 'gsm-ai-vortex-chatbox'),
				/* translators: 1: items indexed so far, 2: all items */
				'progress' => __('Indexed %1$d of %2$d', 'gsm-ai-vortex-chatbox'),
				/* translators: %d: number of indexed items */
				'done' => __('Done: Relevanssi indexed %d items. The chat search uses it now.', 'gsm-ai-vortex-chatbox'),
				'error' => __('Indexing stopped. Try again, or build the index in Relevanssi > Indexing.', 'gsm-ai-vortex-chatbox'),
			],
		], []);
		echo '<div class="notice notice-warning gsm-vtx-notice" id="gsm-vtx-rlv-index"><p><strong>GSM Vortex:</strong> '
			. esc_html($justSetUp ? __('Relevanssi is active and the recommended settings are applied.', 'gsm-ai-vortex-chatbox') : __('recommended Relevanssi settings are applied.', 'gsm-ai-vortex-chatbox')) . ' '
			. esc_html__('The search index is built next - keep this page open for a moment.', 'gsm-ai-vortex-chatbox') . '</p>'
			. '<p><button type="button" class="button button-primary" data-vtx-rlv-start>' . esc_html__('Build the search index now', 'gsm-ai-vortex-chatbox') . '</button> '
			. '<progress max="100" value="0" hidden data-vtx-rlv-bar style="vertical-align:middle;width:220px"></progress> '
			. '<span data-vtx-rlv-status></span></p></div>';
		return;
	}
	if ($preset) return; // applied or dismissed

	$applyUrl = wp_nonce_url(admin_url('admin-post.php?action=gsm_vtx_relevanssi_preset'), 'gsm_vtx_relevanssi_preset');
	$dismissUrl = wp_nonce_url(admin_url('admin-post.php?action=gsm_vtx_relevanssi_preset&dismiss=1'), 'gsm_vtx_relevanssi_preset');
	?>
	<div class="notice notice-info gsm-vtx-notice">
		<p><?php /* translators: 1: plugin name, 2: Relevanssi (search plugin) */ echo wp_kses(sprintf(esc_html__('%1$s can apply recommended %2$s settings for the AI chat: index the content the chat searches (pages, posts, products...) with their categories, tags and short descriptions; OR search with partial words, sorted by relevance. Existing indexed post types and taxonomies are kept.', 'gsm-ai-vortex-chatbox'), '<strong>GSM Vortex</strong>', '<strong>Relevanssi</strong>'), ['strong' => []]); ?></p>
		<p>
			<a href="<?php echo esc_url($applyUrl); ?>" class="button button-primary"><?php esc_html_e('Apply recommended settings', 'gsm-ai-vortex-chatbox'); ?></a>
			<a href="<?php echo esc_url($dismissUrl); ?>" class="button-link" style="margin-left:10px;"><?php esc_html_e('Dismiss', 'gsm-ai-vortex-chatbox'); ?></a>
		</p>
	</div>
	<?php
}

add_action('admin_post_gsm_vtx_relevanssi_preset', 'gsmVtxHandleRelevanssiPreset');
function gsmVtxHandleRelevanssiPreset() {
	check_admin_referer('gsm_vtx_relevanssi_preset');
	if (!current_user_can('manage_options')) wp_die(esc_html__('Not allowed.', 'gsm-ai-vortex-chatbox'));

	if (!empty($_GET['dismiss'])) {
		update_option('gsmVtxRelevanssiPreset', 'dismissed', false);
		wp_safe_redirect(wp_get_referer() ?: admin_url());
		exit;
	}
	gsmVtxApplyRelevanssiPreset();
	wp_safe_redirect(add_query_arg('gsm_vtx_rlv', 'index', admin_url('admin.php?page=gsm-vertex-ai-settings'))); // 3.1.55: index built here, with progress
	exit;
}

add_action('admin_post_gsm_vtx_dismiss_relevanssi', 'gsmVtxDismissRelevanssiNotice');
function gsmVtxDismissRelevanssiNotice() {
	check_admin_referer('gsm_vtx_dismiss_relevanssi');
	if (!current_user_can('activate_plugins') && !(is_multisite() && current_user_can('manage_options'))) wp_die(esc_html__('Unauthorized', 'gsm-ai-vortex-chatbox'));
	update_user_meta(get_current_user_id(), 'gsmVtxRelevanssiNoticeDismissed', 1);
	wp_safe_redirect(wp_get_referer() ?: admin_url());
	exit;
}

/**
 * 3.1.55: builds the Relevanssi index in batches for the notice above (assets/js/admin-relevanssi.js) - the same calls
 * Relevanssi's own Indexing tab makes. offset 0 empties the index first.
 */
add_action('wp_ajax_gsm_vtx_relevanssi_index', 'gsmVtxRelevanssiIndexStep');
function gsmVtxRelevanssiIndexStep() {
	check_ajax_referer('gsm_vtx_relevanssi_index', 'nonce');
	if (!current_user_can('manage_options')) wp_send_json_error('forbidden', 403);
	if (!function_exists('relevanssi_build_index') || !function_exists('relevanssi_count_total_posts')) wp_send_json_error('relevanssi', 400);
	$offset = isset($_POST['offset']) ? absint(wp_unslash($_POST['offset'])) : 0;
	$limit = 100;
	if ($offset === 0 && function_exists('relevanssi_truncate_index')) relevanssi_truncate_index();
	$result = relevanssi_build_index($offset, false, $limit, true);
	wp_send_json_success([
		'done' => !empty($result['indexing_complete']),
		'indexed' => (int)($result['indexed'] ?? 0),
		'offset' => $offset + $limit,
		'total' => (int)relevanssi_count_total_posts(),
	]);
}
