<?php
/**
 * GSM Vortex - User access (2.95, author 2026-11-10): who may open which GSM Vortex page.
 *
 * One capability per area (gsm_vtx_<area>), granted on the fly by the user_has_cap filter from one option
 * (gsmVtxAccess: area -> {roles, allow, deny}). Nothing is written into the roles, so there is nothing to clean up.
 * Default (no option) = administrators only, i.e. what the plugin did before with manage_options.
 * Precedence: "Except users" (deny) > "Also allow users" (allow) > role. Multisite super admins always have everything.
 * Policy: "settings" and "access" only ever reach administrator-level users (manage_options in their own role / user
 * caps), whatever is saved; the current user cannot remove their own "access" and at least one administrator keeps
 * "settings" + "access" (checked on save).
 * Front-end chat behaviour of admins (no limits, AI error details, automation allowed) stays on manage_options.
 * Loaded in both modes (locked + connected); the page itself exists only when connected.
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

/**
 * Areas without translated texts (user_has_cap can run before 'init', when translations must not load yet).
 * admin = only administrator-level users can ever get it; url = the page (admin_url-relative), '' = no page to land on.
 */
function gsmVtxAccessAreaKeys() {
	return [
		'settings'   => ['admin' => true,  'url' => 'admin.php?page=gsm-vertex-ai-settings'],
		'statistics' => ['admin' => false, 'url' => 'admin.php?page=gsm-vtx-statistics'],
		'reports'    => ['admin' => false, 'url' => 'edit.php?post_type=gsm_vtx_report'],
		'faq'        => ['admin' => false, 'url' => 'admin.php?page=gsm-vtx-faq'],
		'waitlist'   => ['admin' => false, 'url' => 'admin.php?page=gsm-vtx-waitlist'],
		'manual'     => ['admin' => false, 'url' => ''],
		'access'     => ['admin' => true,  'url' => 'admin.php?page=gsm-vtx-access'],
	];
}

/** Texts of the areas for the User access page. */
function gsmVtxAccessAreas() {
	return [
		'settings' => [
			'label' => __('Settings', 'gsm-ai-vortex-chatbox'),
			'desc'  => __('Every settings tab, the setup wizard, the live preview, Test connection, connecting / disconnecting the GSM Vortex account.', 'gsm-ai-vortex-chatbox'),
			'note'  => __('Administrators only: it holds the AI keys, the GSM Vortex account connection and the reCAPTCHA keys.', 'gsm-ai-vortex-chatbox'),
		],
		'statistics' => [
			'label' => __('Statistics', 'gsm-ai-vortex-chatbox'),
			'desc'  => __('Conversations and sales, View chat, CSV / PDF export, "Stopped before the AI" - including deleting conversations and clearing the AI error list.', 'gsm-ai-vortex-chatbox'),
			'personal' => __('Customer personal data: whole conversations, IP addresses, devices.', 'gsm-ai-vortex-chatbox'),
		],
		'reports' => [
			'label' => __('Reports', 'gsm-ai-vortex-chatbox'),
			'desc'  => __('Email reports: list, create, edit, preview, "Send now" and "Send to me".', 'gsm-ai-vortex-chatbox'),
			'note'  => __('Reports carry the shop\'s numbers (sales, top products) and can be sent to any email address.', 'gsm-ai-vortex-chatbox'),
		],
		'faq' => [
			'label' => __('Customer questions (FAQ)', 'gsm-ai-vortex-chatbox'),
			'desc'  => __('Questions visitors asked about a page or product, the AI suggestions, and the ⚠ marks in the post lists.', 'gsm-ai-vortex-chatbox'),
			'off'   => function_exists('gsmVtxFaqEnabled') && !gsmVtxFaqEnabled() ? __('The FAQ feature is off - the page appears when it is on (Settings > Features).', 'gsm-ai-vortex-chatbox') : '',
		],
		'waitlist' => [
			'label' => __('Waiting list', 'gsm-ai-vortex-chatbox'),
			'desc'  => __('Who waits for which product; deleting entries.', 'gsm-ai-vortex-chatbox'),
			'personal' => __('Customer personal data: the email addresses of the waiting customers.', 'gsm-ai-vortex-chatbox'),
			'off'   => function_exists('gsmVtxWaitlistEnabled') && !gsmVtxWaitlistEnabled() ? __('The waiting list is off - the page appears when it is on (Settings > Features).', 'gsm-ai-vortex-chatbox') : '',
		],
		'manual' => [
			'label' => __('Manuals & help', 'gsm-ai-vortex-chatbox'),
			'desc'  => __('The menu link to the manual on the GSM Vortex website (public pages, no shop data).', 'gsm-ai-vortex-chatbox'),
		],
		'access' => [
			'label' => __('User access', 'gsm-ai-vortex-chatbox'),
			'desc'  => __('This page.', 'gsm-ai-vortex-chatbox'),
			'note'  => __('Administrators only, never other roles - otherwise someone could give themselves the Settings. You cannot remove yourself, and one administrator always keeps Settings + User access.', 'gsm-ai-vortex-chatbox'),
		],
	];
}

/** Roles every buyer / visitor account gets - granting them a page means every registered customer sees it. */
function gsmVtxAccessRiskyRoles() {
	return ['customer', 'subscriber'];
}

function gsmVtxAccessDefaults() {
	return array_map(function () { return ['roles' => ['administrator'], 'allow' => [], 'deny' => []]; }, gsmVtxAccessAreaKeys());
}

/** Saved access (or the defaults), per area {roles: [role keys], allow: [user ids], deny: [user ids]}. */
function gsmVtxAccessConfig() {
	$saved = get_option('gsmVtxAccess', []);
	$out = gsmVtxAccessDefaults();
	if (!is_array($saved)) return $out;
	foreach ($out as $area => $d) {
		if (!isset($saved[$area]) || !is_array($saved[$area])) continue;
		$s = $saved[$area];
		$out[$area] = [
			'roles' => array_values(array_map('strval', (array)($s['roles'] ?? []))),
			'allow' => array_values(array_map('intval', (array)($s['allow'] ?? []))),
			'deny'  => array_values(array_map('intval', (array)($s['deny'] ?? []))),
		];
	}
	return $out;
}

/** Roles of administrator level (their capabilities include manage_options). */
function gsmVtxAccessAdminRoles() {
	$out = [];
	foreach (wp_roles()->roles as $key => $role) if (!empty($role['capabilities']['manage_options'])) $out[] = $key;
	return $out;
}

/** Administrator level by the user's own roles / caps (no filters - safe inside user_has_cap) or a super admin. */
function gsmVtxAccessUserIsAdmin($user) {
	if (!$user instanceof WP_User) $user = get_userdata((int)$user);
	if (!$user || !$user->exists()) return false;
	return !empty($user->allcaps['manage_options']) || (is_multisite() && is_super_admin($user->ID));
}

/** May this user use the area? $config = a config to test (validation, tests); null = the saved one. */
function gsmVtxAccessDecide($area, $user, $config = null) {
	$keys = gsmVtxAccessAreaKeys();
	if (!isset($keys[$area])) return false;
	if (!$user instanceof WP_User) $user = get_userdata((int)$user);
	if (!$user || !$user->exists()) return false;
	if (is_multisite() && is_super_admin($user->ID)) return true;
	if ($keys[$area]['admin'] && !gsmVtxAccessUserIsAdmin($user)) return false; // settings / access: never below administrator
	$c = ($config ?? gsmVtxAccessConfig())[$area] ?? null;
	if (!$c) return false;
	if (in_array((int)$user->ID, array_map('intval', $c['deny']), true)) return false;
	if (in_array((int)$user->ID, array_map('intval', $c['allow']), true)) return true;
	return (bool)array_intersect((array)$user->roles, $c['roles']);
}

# the capabilities gsm_vtx_<area>, decided on every check (never stored in the roles)
add_filter('user_has_cap', function ($allcaps, $caps, $args, $user) {
	foreach ($caps as $cap) {
		if (strpos($cap, 'gsm_vtx_') !== 0) continue;
		$area = substr($cap, 8);
		if (isset(gsmVtxAccessAreaKeys()[$area])) $allcaps[$cap] = gsmVtxAccessDecide($area, $user);
	}
	return $allcaps;
}, 10, 4);

# saving the settings form through options.php (WordPress asks manage_options by default) - an administrator left out of
# Settings must not be able to post it either
add_filter('option_page_capability_gsmVtxSettingsGroup', function () { return 'gsm_vtx_settings'; });

/** The one check the plugin uses for its pages and handlers. */
function gsmVtxCan($area, $userId = null) {
	return $userId === null ? current_user_can('gsm_vtx_' . $area) : user_can((int)$userId, 'gsm_vtx_' . $area);
}

/** At least one GSM Vortex area (theme picker, console, wp-admin entry for customers). */
function gsmVtxCanAny($userId = null) {
	foreach (array_keys(gsmVtxAccessAreaKeys()) as $area) if (gsmVtxCan($area, $userId)) return true;
	return false;
}

/** First GSM Vortex page the user may open (menu order), '' = none. Disabled feature pages are skipped. */
function gsmVtxAccessFirstUrl($userId = null) {
	foreach (gsmVtxAccessAreaKeys() as $area => $meta) {
		if ($meta['url'] === '') continue;
		if ($area === 'faq' && !(function_exists('gsmVtxFaqEnabled') && gsmVtxFaqEnabled())) continue;
		if ($area === 'waitlist' && !(function_exists('gsmVtxWaitlistEnabled') && gsmVtxWaitlistEnabled())) continue;
		if (in_array($area, ['statistics', 'reports', 'faq', 'waitlist', 'access'], true) && defined('GSM_VTX_LOCKED') && GSM_VTX_LOCKED) continue;
		if (gsmVtxCan($area, $userId)) return admin_url($meta['url']);
	}
	return '';
}

/* ---------- wp-admin entry for users who normally have none (WooCommerce customers, subscribers) ---------- */

# WooCommerce sends customers / subscribers away from wp-admin and hides their admin bar - not when they got a GSM Vortex page
add_filter('woocommerce_prevent_admin_access', function ($prevent) { return $prevent && !gsmVtxCanAny(); });
add_filter('woocommerce_disable_admin_bar', function ($disable) { return $disable && !gsmVtxCanAny(); });

/** A user who only came to wp-admin for GSM Vortex (cannot write posts or run the shop). */
function gsmVtxAccessOnlyVortex($user = null) {
	$user = $user ?: wp_get_current_user();
	return $user instanceof WP_User && $user->exists() && !user_can($user, 'edit_posts') && !user_can($user, 'manage_woocommerce') && gsmVtxCanAny($user->ID);
}

# after logging in to wp-admin: straight to their first GSM Vortex page instead of an empty dashboard
add_filter('login_redirect', function ($redirect, $requested, $user) {
	if (!$user instanceof WP_User || !gsmVtxAccessOnlyVortex($user)) return $redirect;
	if ($requested !== '' && untrailingslashit($requested) !== untrailingslashit(admin_url())) return $redirect;
	return gsmVtxAccessFirstUrl($user->ID) ?: $redirect;
}, 10, 3);
add_action('load-index.php', function () {
	if (!gsmVtxAccessOnlyVortex()) return;
	$url = gsmVtxAccessFirstUrl();
	if ($url) { wp_safe_redirect($url); exit; }
});
# a GSM Vortex page the user may not open (e.g. "GSM Vortex" = Settings from an old link) -> their first allowed page
add_action('admin_page_access_denied', function () {
	$page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view parameter
	if (strpos($page, 'gsm-vtx-') !== 0 && $page !== 'gsm-vertex-ai-settings') return;
	$url = gsmVtxAccessFirstUrl();
	if ($url && strpos($url, 'page=' . $page) === false) { wp_safe_redirect($url); exit; }
});

/* ---------- saving ---------- */

/** User ids that exist (and are administrators when $adminsOnly). */
function gsmVtxAccessUserIds($ids, $adminsOnly) {
	$out = [];
	foreach (array_slice((array)$ids, 0, 200) as $id) {
		$id = (int)$id;
		if ($id <= 0 || in_array($id, $out, true)) continue;
		$u = get_userdata($id);
		if (!$u || ($adminsOnly && !gsmVtxAccessUserIsAdmin($u))) continue;
		$out[] = $id;
	}
	sort($out);
	return $out;
}

/** Form -> config: only existing roles / users; settings + access only administrators; a user in both lists = denied. */
function gsmVtxAccessSanitize($input) {
	$input = is_array($input) ? $input : [];
	$roles = array_keys(wp_roles()->roles);
	$adminRoles = gsmVtxAccessAdminRoles();
	$out = [];
	foreach (gsmVtxAccessAreaKeys() as $area => $meta) {
		$a = isset($input[$area]) && is_array($input[$area]) ? $input[$area] : [];
		$r = array_values(array_intersect($meta['admin'] ? $adminRoles : $roles, array_map('strval', (array)($a['roles'] ?? []))));
		$deny = gsmVtxAccessUserIds($a['deny'] ?? [], false);
		$allow = array_values(array_diff(gsmVtxAccessUserIds($a['allow'] ?? [], $meta['admin']), $deny));
		$out[$area] = ['roles' => $r, 'allow' => $allow, 'deny' => $deny];
	}
	return $out;
}

/** Administrator-level users (+ super admins on multisite). */
function gsmVtxAccessAdminUsers() {
	$roles = gsmVtxAccessAdminRoles();
	$users = $roles ? get_users(['role__in' => $roles, 'number' => 500]) : [];
	if (is_multisite()) foreach (get_super_admins() as $login) { $u = get_user_by('login', $login); if ($u) $users[] = $u; }
	return $users;
}

/** Lock-out rules; returns the error texts ([] = OK to save). */
function gsmVtxAccessValidate($config, $currentUserId) {
	$errors = [];
	$me = get_userdata((int)$currentUserId);
	if ($me && !gsmVtxAccessDecide('access', $me, $config)) {
		$errors[] = __('You cannot remove your own access to "User access" - ask another administrator to do it.', 'gsm-ai-vortex-chatbox');
	}
	$keeper = false;
	foreach (gsmVtxAccessAdminUsers() as $u) {
		if (gsmVtxAccessDecide('access', $u, $config) && gsmVtxAccessDecide('settings', $u, $config)) { $keeper = true; break; }
	}
	if (!$keeper) $errors[] = __('At least one administrator must keep both Settings and User access - otherwise nobody could change the settings or undo this.', 'gsm-ai-vortex-chatbox');
	return $errors;
}

/** Saves the config; the defaults remove the option (= nothing changed, administrators only). */
function gsmVtxAccessStore($config) {
	if ($config == gsmVtxAccessSanitize(gsmVtxAccessDefaults())) { delete_option('gsmVtxAccess'); return; }
	update_option('gsmVtxAccess', $config, true);
}

add_action('admin_post_gsm_vtx_access_save', function () {
	if (!gsmVtxCan('access')) wp_die(esc_html__('Sorry, you are not allowed to change who can use GSM Vortex.', 'gsm-ai-vortex-chatbox'), '', ['response' => 403]);
	check_admin_referer('gsm_vtx_access_save');
	$uid = get_current_user_id();
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- gsmVtxAccessSanitize() whitelists area keys, role names and user IDs
	$config = !empty($_POST['gsm_vtx_access_reset']) ? gsmVtxAccessSanitize(gsmVtxAccessDefaults()) : gsmVtxAccessSanitize(wp_unslash($_POST['access'] ?? []));
	$errors = gsmVtxAccessValidate($config, $uid);
	if ($errors) {
		set_transient('gsm_vtx_access_msg_' . $uid, ['type' => 'error', 'errors' => $errors, 'config' => $config], 10 * MINUTE_IN_SECONDS);
	} else {
		gsmVtxAccessStore($config);
		set_transient('gsm_vtx_access_msg_' . $uid, ['type' => 'saved'], 10 * MINUTE_IN_SECONDS);
	}
	wp_safe_redirect(admin_url('admin.php?page=gsm-vtx-access'));
	exit;
});

/** Role name as WordPress translates it, always in Latin script (author 2026-11-11: the sr_RS WordPress translation is
    Cyrillic - "Управник" - next to WooCommerce's Latin "Kupac"; the plugin admin uses Latin). */
function gsmVtxAccessRoleName($name) {
	static $map = ['Љ' => 'Lj', 'Њ' => 'Nj', 'Џ' => 'Dž', 'љ' => 'lj', 'њ' => 'nj', 'џ' => 'dž', 'А' => 'A', 'Б' => 'B', 'В' => 'V', 'Г' => 'G', 'Д' => 'D',
		'Ђ' => 'Đ', 'Е' => 'E', 'Ж' => 'Ž', 'З' => 'Z', 'И' => 'I', 'Ј' => 'J', 'К' => 'K', 'Л' => 'L', 'М' => 'M', 'Н' => 'N', 'О' => 'O', 'П' => 'P',
		'Р' => 'R', 'С' => 'S', 'Т' => 'T', 'Ћ' => 'Ć', 'У' => 'U', 'Ф' => 'F', 'Х' => 'H', 'Ц' => 'C', 'Ч' => 'Č', 'Ш' => 'Š', 'а' => 'a', 'б' => 'b',
		'в' => 'v', 'г' => 'g', 'д' => 'd', 'ђ' => 'đ', 'е' => 'e', 'ж' => 'ž', 'з' => 'z', 'и' => 'i', 'ј' => 'j', 'к' => 'k', 'л' => 'l', 'м' => 'm',
		'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'ћ' => 'ć', 'у' => 'u', 'ф' => 'f', 'х' => 'h', 'ц' => 'c', 'ч' => 'č', 'ш' => 'š'];
	return strtr(translate_user_role($name), $map);
}

/** One user in a picker: name (login) - roles. */
function gsmVtxAccessUserLabel($u) {
	$names = wp_roles()->get_names();
	$roles = array_map(function ($r) use ($names) { return isset($names[$r]) ? gsmVtxAccessRoleName($names[$r]) : $r; }, (array)$u->roles);
	return ['id' => (int)$u->ID, 'label' => $u->display_name . ' (' . $u->user_login . ')', 'roles' => implode(', ', $roles)];
}

# user search for the pickers: name, login or email; administrator-only areas offer only administrators
add_action('wp_ajax_gsm_vtx_access_users', function () {
	check_ajax_referer('gsm_vtx_access', 'nonce');
	if (!gsmVtxCan('access')) wp_send_json_error();
	$q = trim(sanitize_text_field(wp_unslash($_GET['q'] ?? '')));
	$area = sanitize_key($_GET['area'] ?? '');
	$args = ['number' => 20, 'orderby' => 'display_name'];
	if ($q !== '') { $args['search'] = '*' . $q . '*'; $args['search_columns'] = ['user_login', 'user_email', 'display_name', 'user_nicename']; }
	if (!empty(gsmVtxAccessAreaKeys()[$area]['admin'])) {
		$adminRoles = gsmVtxAccessAdminRoles();
		if (!$adminRoles) wp_send_json_success([]);
		$args['role__in'] = $adminRoles;
	}
	wp_send_json_success(array_map('gsmVtxAccessUserLabel', get_users($args)));
});

/* ---------- the page ---------- */

add_action('admin_menu', function () {
	if (defined('GSM_VTX_LOCKED') && GSM_VTX_LOCKED) return; // locked mode: only the connect screen
	add_submenu_page('gsm-vertex-ai-settings', __('User access', 'gsm-ai-vortex-chatbox'), __('User access', 'gsm-ai-vortex-chatbox'), 'gsm_vtx_access', 'gsm-vtx-access', 'gsmVtxAccessPageHtml');
}, 98);

function gsmVtxAccessPicker($area, $list, $ids, $adminOnly) {
	$label = $list === 'allow' ? __('Also allow users', 'gsm-ai-vortex-chatbox') : __('Except users', 'gsm-ai-vortex-chatbox');
	$help = $list === 'allow'
		? ($adminOnly ? __('Only administrators can be added here.', 'gsm-ai-vortex-chatbox') : __('Get this page whatever their role.', 'gsm-ai-vortex-chatbox'))
		: __('Never get this page, even with a ticked role or in "Also allow".', 'gsm-ai-vortex-chatbox');
	?>
	<div class="gsm-vtx-access-picker is-<?php echo esc_attr($list); ?>" data-area="<?php echo esc_attr($area); ?>" data-list="<?php echo esc_attr($list); ?>">
		<p class="gsm-vtx-access-picker-label"><strong><?php echo esc_html($label); ?></strong> <span><?php echo esc_html($help); ?></span></p>
		<div class="gsm-vtx-access-chips">
			<?php foreach ($ids as $id): $u = get_userdata($id); if (!$u) continue; $l = gsmVtxAccessUserLabel($u); ?>
				<span class="gsm-vtx-access-chip"><?php echo esc_html($l['label']); ?> <small><?php echo esc_html($l['roles']); ?></small>
					<button type="button" class="gsm-vtx-access-chip-x" aria-label="<?php esc_attr_e('Remove', 'gsm-ai-vortex-chatbox'); ?>">&times;</button>
					<input type="hidden" name="access[<?php echo esc_attr($area); ?>][<?php echo esc_attr($list); ?>][]" value="<?php echo (int)$id; ?>"></span>
			<?php endforeach; ?>
		</div>
		<div class="gsm-vtx-access-find">
			<input type="search" autocomplete="off" placeholder="<?php esc_attr_e('Search users by name, login or email', 'gsm-ai-vortex-chatbox'); ?>" aria-label="<?php echo esc_attr($label); ?>">
			<ul class="gsm-vtx-access-results" role="listbox" hidden></ul>
		</div>
	</div>
	<?php
}

function gsmVtxAccessPageHtml() {
	if (!gsmVtxCan('access')) return;
	$uid = get_current_user_id();
	$msg = get_transient('gsm_vtx_access_msg_' . $uid);
	if ($msg) delete_transient('gsm_vtx_access_msg_' . $uid);
	$config = is_array($msg) && !empty($msg['config']) ? $msg['config'] : gsmVtxAccessConfig(); // a refused save keeps what was ticked
	$keys = gsmVtxAccessAreaKeys();
	$areas = gsmVtxAccessAreas();
	$roleNames = wp_roles()->get_names();
	$adminRoles = gsmVtxAccessAdminRoles();
	$risky = gsmVtxAccessRiskyRoles();
	$changed = get_option('gsmVtxAccess', null) !== null;
	?>
	<div class="wrap gsm-vtx-space gsm-vtx-stats gsm-vtx-access"<?php gsmVtxThemeAttrs(); ?>>
		<div class="gsm-vtx-hero">
			<div class="gsm-vtx-hero-logo" aria-hidden="true"><span class="gsm-vtx-orbit"></span><img src="<?php echo esc_url(plugins_url('assets/images/gsm-vortex-icon-spin.svg', GSM_VTX_FILE)); ?>" alt=""></div>
			<div class="gsm-vtx-hero-text">
				<p class="gsm-vtx-kicker"><?php esc_html_e('Mission control · Crew access', 'gsm-ai-vortex-chatbox'); ?></p>
				<h1><?php esc_html_e('User access', 'gsm-ai-vortex-chatbox'); ?></h1>
				<p class="gsm-vtx-hero-desc"><?php esc_html_e('Who may open which GSM Vortex page - by role, plus single users you allow or keep out.', 'gsm-ai-vortex-chatbox'); ?></p>
			</div>
			<div class="gsm-vtx-hero-actions"><?php gsmVtxRenderThemePicker(); ?></div>
		</div>
		<hr class="wp-header-end">
		<?php if (is_array($msg) && $msg['type'] === 'error'): ?>
			<div class="notice notice-error gsm-vtx-notice"><p><strong><?php esc_html_e('Not saved:', 'gsm-ai-vortex-chatbox'); ?></strong></p><ul><?php foreach ($msg['errors'] as $e) echo '<li>' . esc_html($e) . '</li>'; ?></ul><p><?php esc_html_e('The page shows what you ticked - fix it and save again.', 'gsm-ai-vortex-chatbox'); ?></p></div>
		<?php elseif (is_array($msg) && $msg['type'] === 'saved'): ?>
			<div class="notice notice-success gsm-vtx-notice gsm-vtx-notice-tx inline is-dismissible"><p><?php esc_html_e('User access saved.', 'gsm-ai-vortex-chatbox'); ?></p></div>
		<?php endif; ?>

		<?php gsmVtxAccessSimpleHtml($config, $changed); ?>

		<details class="gsm-vtx-access-advanced"<?php echo is_array($msg) && $msg['type'] === 'error' ? ' open' : ''; ?>><summary><?php esc_html_e('Advanced view (table of all roles)', 'gsm-ai-vortex-chatbox'); ?></summary>
		<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="gsm-vtx-access-form">
			<input type="hidden" name="action" value="gsm_vtx_access_save">
			<?php wp_nonce_field('gsm_vtx_access_save'); ?>
			<div class="gsm-vtx-card">
				<div class="gsm-vtx-card-head"><h2 class="gsm-vtx-section-title"><?php esc_html_e('Who can open what', 'gsm-ai-vortex-chatbox'); ?></h2>
					<span class="gsm-vtx-card-note"><?php esc_html_e('Rows = pages, columns = roles', 'gsm-ai-vortex-chatbox'); ?></span></div>
				<div class="gsm-vtx-table-scroll">
				<table class="gsm-vtx-table gsm-vtx-access-table">
					<thead><tr>
						<th><?php esc_html_e('Page', 'gsm-ai-vortex-chatbox'); ?></th>
						<?php foreach ($roleNames as $role => $name): ?>
							<th class="num<?php echo in_array($role, $risky, true) ? ' is-risky' : ''; ?>" title="<?php echo esc_attr(in_array($role, $risky, true) ? __('Every registered customer has this role', 'gsm-ai-vortex-chatbox') : (in_array($role, $adminRoles, true) ? __('Administrator level', 'gsm-ai-vortex-chatbox') : '')); ?>"><?php echo esc_html(gsmVtxAccessRoleName($name)); ?><?php echo in_array($role, $risky, true) ? ' ⚠' : ''; ?></th>
						<?php endforeach; ?>
					</tr></thead>
					<?php foreach ($areas as $area => $a):
						$adminOnly = $keys[$area]['admin'];
						$c = $config[$area]; ?>
					<tbody class="gsm-vtx-access-area" data-area="<?php echo esc_attr($area); ?>">
						<tr>
							<td class="gsm-vtx-access-name"><strong><?php echo esc_html($a['label']); ?></strong>
								<?php if ($adminOnly): ?><span class="gsm-vtx-access-tag is-lock"><?php esc_html_e('Administrators only', 'gsm-ai-vortex-chatbox'); ?></span><?php endif; ?>
								<?php if (!empty($a['personal'])): ?><span class="gsm-vtx-access-tag is-data"><?php esc_html_e('Personal data', 'gsm-ai-vortex-chatbox'); ?></span><?php endif; ?>
								<?php if (!empty($a['off'])): ?><span class="gsm-vtx-access-tag"><?php esc_html_e('Feature off', 'gsm-ai-vortex-chatbox'); ?></span><?php endif; ?>
								<small><?php echo esc_html($a['desc']); ?></small></td>
							<?php foreach ($roleNames as $role => $name):
								$locked = $adminOnly && !in_array($role, $adminRoles, true); ?>
								<td class="num">
									<?php if ($locked): ?>
										<span class="gsm-vtx-access-locked" title="<?php echo esc_attr($area === 'settings' ? __('Not for this role: Settings hold the AI keys, the account connection and the reCAPTCHA keys.', 'gsm-ai-vortex-chatbox') : __('Not for this role: only administrators can change who has access.', 'gsm-ai-vortex-chatbox')); ?>"><span class="dashicons dashicons-lock" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e('Administrators only', 'gsm-ai-vortex-chatbox'); ?></span></span>
									<?php else: ?>
										<input type="checkbox" name="access[<?php echo esc_attr($area); ?>][roles][]" value="<?php echo esc_attr($role); ?>"<?php checked(in_array($role, $c['roles'], true)); ?><?php echo in_array($role, $risky, true) ? ' data-risky="1"' : ''; ?> aria-label="<?php echo esc_attr($a['label'] . ': ' . gsmVtxAccessRoleName($name)); ?>">
									<?php endif; ?>
								</td>
							<?php endforeach; ?>
						</tr>
						<tr class="gsm-vtx-access-more">
							<td colspan="<?php echo count($roleNames) + 1; ?>">
								<?php foreach (['note', 'personal', 'off'] as $k): if (empty($a[$k])) continue; ?>
									<p class="gsm-vtx-access-note is-<?php echo esc_attr($k); ?>"><?php echo esc_html($a[$k]); ?></p>
								<?php endforeach; ?>
								<p class="gsm-vtx-access-note is-risk" hidden><?php echo esc_html(sprintf(/* translators: %s: name of a GSM Vortex page */ __('⚠ Every registered customer has a ticked role (Customer / Subscriber) - all of them would see %s. Use "Also allow users" for single people instead.', 'gsm-ai-vortex-chatbox'), $a['label'])); ?></p>
								<div class="gsm-vtx-access-pickers">
									<?php gsmVtxAccessPicker($area, 'allow', $c['allow'], $adminOnly); ?>
									<?php gsmVtxAccessPicker($area, 'deny', $c['deny'], $adminOnly); ?>
								</div>
							</td>
						</tr>
					</tbody>
					<?php endforeach; ?>
				</table>
				</div>
				<p class="gsm-vtx-access-actions">
					<button type="submit" class="button button-primary"><?php esc_html_e('Save user access', 'gsm-ai-vortex-chatbox'); ?></button>
					<button type="submit" name="gsm_vtx_access_reset" value="1" class="button" data-vtx-confirm="<?php echo esc_attr(__('Back to defaults: only administrators see GSM Vortex. Continue?', 'gsm-ai-vortex-chatbox')); ?>"><?php esc_html_e('Back to defaults', 'gsm-ai-vortex-chatbox'); ?></button>
				</p>
			</div>
		</form>
		</details>
		<?php gsmVtxRenderBrandBar(); ?>
	</div>
	<?php gsmVtxAdminJs('admin-access-users.js', 'gsmVtxAccessUsers', ['ajax' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('gsm_vtx_access'), 'T' => ['none' => __('No user found', 'gsm-ai-vortex-chatbox'), 'remove' => __('Remove', 'gsm-ai-vortex-chatbox'), 'added' => __('Already in the list', 'gsm-ai-vortex-chatbox')]]); ?>
	<?php
	gsmVtxRenderThemeScript();
}

# what a chosen user may open (saved access) - "Check a user" on the User access page
add_action('wp_ajax_gsm_vtx_access_check', function () {
	check_ajax_referer('gsm_vtx_access', 'nonce');
	if (!gsmVtxCan('access')) wp_send_json_error();
	$u = get_userdata(isset($_GET['user']) ? absint(wp_unslash($_GET['user'])) : 0);
	if (!$u) wp_send_json_error();
	$out = [];
	foreach (gsmVtxAccessAreas() as $area => $a) $out[] = ['area' => $area, 'label' => $a['label'], 'ok' => gsmVtxAccessDecide($area, $u)];
	wp_send_json_success(['user' => gsmVtxAccessUserLabel($u), 'areas' => $out]);
});

/** Data for the simple view + wizard (areas, roles with user counts, saved config, names of the users in it). */
function gsmVtxAccessViewData($config) {
	$keys = gsmVtxAccessAreaKeys();
	$adminRoles = gsmVtxAccessAdminRoles();
	$risky = gsmVtxAccessRiskyRoles();
	$counts = count_users();
	$areas = [];
	foreach (gsmVtxAccessAreas() as $area => $a) {
		$areas[] = ['key' => $area, 'label' => $a['label'], 'desc' => $a['desc'], 'admin' => $keys[$area]['admin'], 'personal' => !empty($a['personal']), 'off' => !empty($a['off'])];
	}
	$roles = [];
	foreach (wp_roles()->get_names() as $role => $name) {
		$roles[] = ['key' => $role, 'name' => gsmVtxAccessRoleName($name), 'count' => (int)($counts['avail_roles'][$role] ?? 0),
			'admin' => in_array($role, $adminRoles, true), 'risky' => in_array($role, $risky, true)];
	}
	$users = [];
	foreach ($config as $c) foreach (array_merge($c['allow'], $c['deny']) as $id) {
		if (isset($users[$id])) continue;
		$u = get_userdata($id); if ($u) $users[$id] = gsmVtxAccessUserLabel($u);
	}
	return ['areas' => $areas, 'roles' => $roles, 'adminRoles' => $adminRoles, 'config' => $config, 'users' => (object)$users];
}

/** Simple view (2.95 v2, author 2026-11-11: the table was "crowded and complicated"): plain sentences per page, a 3-step
    wizard for changes, "Check a user", short rules - the table stays as the closed "Advanced view". */
function gsmVtxAccessSimpleHtml($config, $changed) {
	$T = [
		'adminsOnly' => __('Administrators only', 'gsm-ai-vortex-chatbox'),
		'admins' => __('Administrators', 'gsm-ai-vortex-chatbox'),
		/* translators: %s: role name */
		'role' => __('everyone with the role %s', 'gsm-ai-vortex-chatbox'),
		/* translators: %s: list of user names */
		'except' => __('except %s', 'gsm-ai-vortex-chatbox'),
		'nobody' => __('Nobody (only network super admins)', 'gsm-ai-vortex-chatbox'),
		'edit' => __('Change', 'gsm-ai-vortex-chatbox'),
		'none' => __('No user found', 'gsm-ai-vortex-chatbox'),
		'remove' => __('Remove', 'gsm-ai-vortex-chatbox'),
		'pickPage' => __('Choose at least one page.', 'gsm-ai-vortex-chatbox'),
		/* translators: 1: page name, 2: who gets access (roles and users) */
		'will' => __('%1$s: %2$s', 'gsm-ai-vortex-chatbox'),
		/* translators: %s: role name */
		'riskWarn' => __('Every registered customer has the role %s - all of them would get these pages. Prefer single people.', 'gsm-ai-vortex-chatbox'),
		'dataWarn' => __('These pages show customer personal data (conversations, IP addresses, emails) - give them only to people who may see it.', 'gsm-ai-vortex-chatbox'),
		'adminNote' => __('Settings and User access: only administrators can be chosen.', 'gsm-ai-vortex-chatbox'),
		/* translators: %s: user name */
		'sees' => __('%s can open:', 'gsm-ai-vortex-chatbox'),
		/* translators: %s: user name */
		'seesNothing' => __('%s cannot open any GSM Vortex page.', 'gsm-ai-vortex-chatbox'),
		'and' => __('and', 'gsm-ai-vortex-chatbox'),
	];
	?>
	<div class="gsm-vtx-card gsm-vtx-access-simple">
		<div class="gsm-vtx-card-head">
			<h2 class="gsm-vtx-section-title"><?php esc_html_e('Who can open what', 'gsm-ai-vortex-chatbox'); ?></h2>
			<div class="gsm-vtx-access-simple-actions">
				<button type="button" class="button button-primary" data-access-wizard=""><?php esc_html_e('+ Give someone access', 'gsm-ai-vortex-chatbox'); ?></button>
				<?php if ($changed): ?>
				<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="gsm-vtx-access-inline">
					<input type="hidden" name="action" value="gsm_vtx_access_save"><input type="hidden" name="gsm_vtx_access_reset" value="1"><?php wp_nonce_field('gsm_vtx_access_save'); ?>
					<button type="submit" class="button" data-vtx-confirm="<?php echo esc_attr(__('Back to defaults: only administrators see GSM Vortex. Continue?', 'gsm-ai-vortex-chatbox')); ?>"><?php esc_html_e('Back to defaults', 'gsm-ai-vortex-chatbox'); ?></button>
				</form>
				<?php endif; ?>
			</div>
		</div>
		<p class="gsm-vtx-access-rule"><?php esc_html_e('By default only administrators see GSM Vortex. Settings and this page are always for administrators only.', 'gsm-ai-vortex-chatbox'); ?>
			<details class="gsm-vtx-access-why"><summary><?php esc_html_e('Why?', 'gsm-ai-vortex-chatbox'); ?></summary><ul>
				<li><?php esc_html_e('Settings hold the AI keys, the GSM Vortex account connection and the reCAPTCHA keys.', 'gsm-ai-vortex-chatbox'); ?></li>
				<li><?php esc_html_e('Only administrators decide who has access - so nobody can give themselves the Settings. You cannot remove yourself, and one administrator always keeps Settings + User access.', 'gsm-ai-vortex-chatbox'); ?></li>
				<li><?php esc_html_e('"Except" beats everything else: "all administrators except Ana" works.', 'gsm-ai-vortex-chatbox'); ?></li>
				<li><?php esc_html_e('People who normally cannot enter wp-admin (e.g. shop customers) can, once they get a page - and land right on it.', 'gsm-ai-vortex-chatbox'); ?></li>
				<li><?php esc_html_e('Not changed here: on the site, administrators still skip the chat limits and see AI error details. Network super admins always have everything.', 'gsm-ai-vortex-chatbox'); ?></li>
			</ul></details></p>
		<ul class="gsm-vtx-access-list" data-access-list></ul>
	</div>

	<div class="gsm-vtx-card gsm-vtx-access-check">
		<div class="gsm-vtx-card-head"><h2 class="gsm-vtx-section-title"><?php esc_html_e('Check a user', 'gsm-ai-vortex-chatbox'); ?></h2>
			<span class="gsm-vtx-card-note"><?php esc_html_e('See what someone gets in the GSM Vortex menu (saved access)', 'gsm-ai-vortex-chatbox'); ?></span></div>
		<div class="gsm-vtx-access-find" data-access-check>
			<input type="search" autocomplete="off" placeholder="<?php esc_attr_e('Search users by name, login or email', 'gsm-ai-vortex-chatbox'); ?>" aria-label="<?php esc_attr_e('Check a user', 'gsm-ai-vortex-chatbox'); ?>">
			<ul class="gsm-vtx-access-results" role="listbox" hidden></ul>
		</div>
		<div class="gsm-vtx-access-check-out" data-access-check-out aria-live="polite"></div>
	</div>

	<dialog class="gsm-vtx-access-wizard gsm-vtx-space" data-access-dialog aria-labelledby="gsm-vtx-aw-title"<?php gsmVtxThemeAttrs(); ?>>
		<form method="dialog" class="gsm-vtx-aw-inner">
			<header class="gsm-vtx-aw-head"><h2 id="gsm-vtx-aw-title"><?php esc_html_e('Give access', 'gsm-ai-vortex-chatbox'); ?></h2>
				<ol class="gsm-vtx-aw-steps"><li data-step-dot="1"><?php esc_html_e('Pages', 'gsm-ai-vortex-chatbox'); ?></li><li data-step-dot="2"><?php esc_html_e('People', 'gsm-ai-vortex-chatbox'); ?></li><li data-step-dot="3"><?php esc_html_e('Check & save', 'gsm-ai-vortex-chatbox'); ?></li></ol>
				<button type="submit" class="gsm-vtx-aw-close" value="cancel" aria-label="<?php esc_attr_e('Close', 'gsm-ai-vortex-chatbox'); ?>">&times;</button></header>

			<section data-step="1">
				<p class="gsm-vtx-aw-q"><?php esc_html_e('Which pages?', 'gsm-ai-vortex-chatbox'); ?></p>
				<div class="gsm-vtx-aw-pages" data-aw-pages></div>
			</section>

			<section data-step="2" hidden>
				<p class="gsm-vtx-aw-q"><?php esc_html_e('Who may open them?', 'gsm-ai-vortex-chatbox'); ?></p>
				<p class="gsm-vtx-aw-admin-note" data-aw-admin-note hidden></p>
				<div class="gsm-vtx-aw-block">
					<p class="gsm-vtx-aw-label"><?php esc_html_e('Specific people', 'gsm-ai-vortex-chatbox'); ?></p>
					<div class="gsm-vtx-access-chips" data-aw-allow></div>
					<div class="gsm-vtx-access-find" data-aw-find="allow"><input type="search" autocomplete="off" placeholder="<?php esc_attr_e('Search users by name, login or email', 'gsm-ai-vortex-chatbox'); ?>"><ul class="gsm-vtx-access-results" role="listbox" hidden></ul></div>
				</div>
				<div class="gsm-vtx-aw-block">
					<p class="gsm-vtx-aw-label"><?php esc_html_e('Everyone with a role', 'gsm-ai-vortex-chatbox'); ?></p>
					<div class="gsm-vtx-aw-roles" data-aw-roles></div>
					<details class="gsm-vtx-aw-more" data-aw-more-roles><summary><?php esc_html_e('Other roles (every registered customer)', 'gsm-ai-vortex-chatbox'); ?></summary><div class="gsm-vtx-aw-roles" data-aw-roles-risky></div></details>
				</div>
				<details class="gsm-vtx-aw-block gsm-vtx-aw-except" data-aw-except><summary><?php esc_html_e('Keep someone out (except…)', 'gsm-ai-vortex-chatbox'); ?></summary>
					<div class="gsm-vtx-access-chips" data-aw-deny></div>
					<div class="gsm-vtx-access-find" data-aw-find="deny"><input type="search" autocomplete="off" placeholder="<?php esc_attr_e('Search users by name, login or email', 'gsm-ai-vortex-chatbox'); ?>"><ul class="gsm-vtx-access-results" role="listbox" hidden></ul></div>
				</details>
			</section>

			<section data-step="3" hidden>
				<p class="gsm-vtx-aw-q"><?php esc_html_e('After saving:', 'gsm-ai-vortex-chatbox'); ?></p>
				<ul class="gsm-vtx-aw-review" data-aw-review></ul>
				<div data-aw-warn></div>
			</section>

			<p class="gsm-vtx-aw-error" data-aw-error hidden></p>
			<footer class="gsm-vtx-aw-foot">
				<button type="button" class="button" data-aw-back><?php esc_html_e('Back', 'gsm-ai-vortex-chatbox'); ?></button>
				<button type="button" class="button button-primary" data-aw-next><?php esc_html_e('Next', 'gsm-ai-vortex-chatbox'); ?></button>
				<button type="button" class="button button-primary" data-aw-save hidden><?php esc_html_e('Save', 'gsm-ai-vortex-chatbox'); ?></button>
			</footer>
		</form>
	</dialog>
	<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-access-save hidden>
		<input type="hidden" name="action" value="gsm_vtx_access_save"><?php wp_nonce_field('gsm_vtx_access_save'); ?><div data-access-save-fields></div>
	</form>
	<?php gsmVtxAdminJs('admin-access-wizard.js', 'gsmVtxAccessWizard', ['view' => gsmVtxAccessViewData($config), 'T' => $T, 'ajax' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('gsm_vtx_access'), 'tLock' => __('Administrators only', 'gsm-ai-vortex-chatbox'), 'tData' => __('Personal data', 'gsm-ai-vortex-chatbox'), 'tOff' => __('Feature off', 'gsm-ai-vortex-chatbox'), 'tPersonal' => __('personal data', 'gsm-ai-vortex-chatbox'), 'tAdmin' => __('administrators only', 'gsm-ai-vortex-chatbox')]); ?>
	<?php
}
