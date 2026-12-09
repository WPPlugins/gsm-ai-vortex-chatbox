<?php
/**
 * GSM Vortex - Server status card (3.1.57, author 2026-12-02): what on the server makes the shop / the chat slower,
 * quietly - only this card, no admin notices. Found on urosevesprave.rs: PHP without the sodium extension made every
 * page ~60 ms slower (the plan signature check ran in pure PHP). Read-only checks, nothing is changed.
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

/** [['label', 'state' => ok|warn|info, 'value', 'hint']] */
function gsmVtxServerChecks() {
	$out = [];
	$add = function ($label, $state, $value, $hint = '') use (&$out) { $out[] = compact('label', 'state', 'value', 'hint'); };

	$add(__('PHP version', 'gsm-ai-vortex-chatbox'), version_compare(PHP_VERSION, '8.1', '>=') ? 'ok' : 'warn', PHP_VERSION,
		version_compare(PHP_VERSION, '8.1', '>=') ? '' : __('PHP 8.1 or newer is faster and still gets security fixes - ask the host to switch.', 'gsm-ai-vortex-chatbox'));

	$sodium = extension_loaded('sodium');
	$add(__('PHP sodium', 'gsm-ai-vortex-chatbox'), $sodium ? 'ok' : 'warn', $sodium ? _x('enabled', 'server status', 'gsm-ai-vortex-chatbox') : _x('disabled', 'server status', 'gsm-ai-vortex-chatbox'),
		$sodium ? '' : __('Without it every page is slower (signatures are checked in plain PHP, about 60 ms). Ask the host to enable the PHP "sodium" extension - it is usually already installed.', 'gsm-ai-vortex-chatbox'));

	$limit = wp_convert_hr_to_bytes((string)ini_get('memory_limit'));
	$okMem = $limit < 0 || $limit >= 256 * MB_IN_BYTES;
	$add(__('PHP memory limit', 'gsm-ai-vortex-chatbox'), $okMem ? 'ok' : 'warn', $limit < 0 ? __('unlimited', 'gsm-ai-vortex-chatbox') : size_format($limit),
		$okMem ? '' : __('WooCommerce shops work best with 256 MB or more - ask the host to raise memory_limit.', 'gsm-ai-vortex-chatbox'));

	$cache = wp_using_ext_object_cache();
	$add(__('Object cache', 'gsm-ai-vortex-chatbox'), $cache ? 'ok' : 'info', $cache ? _x('enabled (Redis / Memcached)', 'server status', 'gsm-ai-vortex-chatbox') : _x('disabled', 'server status', 'gsm-ai-vortex-chatbox'),
		$cache ? '' : __('Redis or Memcached keeps WordPress data in memory and makes pages that are not cached faster. Many hosts offer it.', 'gsm-ai-vortex-chatbox'));

	$op = function_exists('opcache_get_status') ? @opcache_get_status(false) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- restricted by the host (opcache.restrict_api) = a warning, not an error
	if (is_array($op) && !empty($op['opcache_enabled'])) {
		$mem = $op['memory_usage'] ?? [];
		$total = (float)($mem['used_memory'] ?? 0) + (float)($mem['free_memory'] ?? 0) + (float)($mem['wasted_memory'] ?? 0);
		$used = $total > 0 ? (int)round(((float)($mem['used_memory'] ?? 0) + (float)($mem['wasted_memory'] ?? 0)) / $total * 100) : 0;
		$full = !empty($op['cache_full']) || $used >= 95;
		/* translators: %d: percent of OPcache memory in use */
		$add(__('PHP OPcache', 'gsm-ai-vortex-chatbox'), $full ? 'warn' : 'ok', sprintf(_x('enabled, %d%% full', 'server status', 'gsm-ai-vortex-chatbox'), $used),
			$full ? __('OPcache is full - PHP compiles code again on every page. Ask the host to raise opcache.memory_consumption.', 'gsm-ai-vortex-chatbox') : '');
	} elseif ($op === false && function_exists('opcache_get_status')) {
		$add(__('PHP OPcache', 'gsm-ai-vortex-chatbox'), 'info', __('not visible to plugins', 'gsm-ai-vortex-chatbox'), '');
	} else {
		$add(__('PHP OPcache', 'gsm-ai-vortex-chatbox'), 'warn', _x('disabled', 'server status', 'gsm-ai-vortex-chatbox'), __('Without OPcache PHP compiles the code on every page. Ask the host to enable it.', 'gsm-ai-vortex-chatbox'));
	}

	# scheduled tasks: the hourly plan refresh is overdue by more than an hour = WP-Cron does not run
	$next = wp_next_scheduled('gsm_vtx_hub_refresh');
	$late = $next && $next < time() - HOUR_IN_SECONDS;
	$add(__('Scheduled tasks (WP-Cron)', 'gsm-ai-vortex-chatbox'), $late ? 'warn' : 'ok', $late ? __('late', 'gsm-ai-vortex-chatbox') : __('running', 'gsm-ai-vortex-chatbox'),
		$late ? __('Reports, the waiting list emails and the plan refresh run late. With DISABLE_WP_CRON the host must call wp-cron.php regularly (every 5 minutes).', 'gsm-ai-vortex-chatbox') : '');

	if (function_exists('relevanssi_do_query')) {
		$indexed = get_option('relevanssi_indexed') === 'done';
		$add('Relevanssi', $indexed ? 'ok' : 'warn', $indexed ? __('index built', 'gsm-ai-vortex-chatbox') : __('index not built', 'gsm-ai-vortex-chatbox'),
			$indexed ? '' : __('Build the index (Settings > Knowledge Sources) - the chat search then finds much more.', 'gsm-ai-vortex-chatbox'));
	} else {
		$add('Relevanssi', 'info', __('not active', 'gsm-ai-vortex-chatbox'), __('Recommended for better search results in the chat (Settings > Knowledge Sources).', 'gsm-ai-vortex-chatbox'));
	}
	return $out;
}

function gsmVtxServerStatusCard() {
	gsmVtxCardStart(__('Server status', 'gsm-ai-vortex-chatbox'), class_exists('WooCommerce') ? __('What on this server makes the shop and the chat faster or slower. Only shown here - a yellow line says what to ask the host for.', 'gsm-ai-vortex-chatbox') : __('What on this server makes the site and the chat faster or slower. Only shown here - a yellow line says what to ask the host for.', 'gsm-ai-vortex-chatbox'), // 3.1.60: "site" without WooCommerce
		 ['id' => 'gsm-vtx-card-server', 'advanced' => true, 'search' => 'server status stanje servera brzina sporo php sodium opcache memory object cache redis memcached cron relevanssi hosting']);
	echo '<ul class="gsm-vtx-server-checks" style="margin:0;padding:0;list-style:none">';
	foreach (gsmVtxServerChecks() as $c) {
		$class = $c['state'] === 'ok' ? 'is-ok' : ($c['state'] === 'warn' ? 'is-warn' : '');
		echo '<li class="' . esc_attr($class) . '" style="display:flex;gap:10px;align-items:baseline;margin:0 0 8px">'
			. '<span class="gsm-vtx-dot" aria-hidden="true"></span><span><strong>' . esc_html($c['label']) . '</strong>: ' . esc_html($c['value'])
			. ($c['hint'] !== '' ? '<br><span class="description">' . esc_html($c['hint']) . '</span>' : '') . '</span></li>';
	}
	echo '</ul>';
	gsmVtxCardEnd();
}
