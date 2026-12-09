<?php
/**
 * GSM Vortex - Export / Import settings (3.1.61, author 2026-12-03): all settings of one site with the translations into
 * another site, as one JSON file. Card in Settings > AI Platform, under Server status.
 *
 * NEVER in the file (author: "nesigurno za json"): the hub connection / license, AI keys and service account, the AI
 * platform + model (they belong to the keys), reCAPTCHA keys, test visitor IPs, the safety canary, and all site data
 * (conversations, statistics, inquiries, waiting list, counters). Allowlist = the registered settings of the settings
 * form + the panel settings saved by AJAX, minus that list - a new secret option must be added to gsmVtxTransferDenied().
 *
 * Import: preview first (what changes), the current settings are kept as a backup (Restore button), then options go
 * through the same sanitize callbacks as the form. Translations: visitor texts into WPML / Polylang (same language codes
 * only), the plugin's own translations (wp-content/languages/plugins, e.g. made with the Translations card).
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

define('GSM_VTX_TRANSFER_FORMAT', 'gsm-vortex-settings');
define('GSM_VTX_TRANSFER_MAX', 4 * MB_IN_BYTES);

/** Options that never leave the site - secrets, the AI platform bound to its key, things of this site only. */
function gsmVtxTransferDenied($option) {
	static $deny = ['gsmVtxRecaptchaAPIkey', 'gsmVtxRecaptchaSECRETkey', 'gsmVtxServiceAccountJson', 'gsmVtxGeminiKey', 'gsmVtxOpenaiKey',
		'gsmVtxAnthropicKey', 'gsmVtxProvider', 'gsmVtxModels', 'gsmVtxTestIps', 'gsmVtxSafetyCanary', 'gsmVtxTalkDaily', 'gsmVtxImportBackup'];
	# safety net for options added later: anything that looks like a key, a secret or the hub connection stays
	return in_array($option, $deny, true) || preg_match('/hub|key|secret|token|json|canary|password|license/i', substr($option, 6));
}

/** The settings that travel: [option => default]. */
function gsmVtxTransferOptions() {
	global $wp_registered_settings;
	$out = [];
	foreach ((array)$wp_registered_settings as $name => $args) {
		if (($args['group'] ?? '') === 'gsmVtxSettingsGroup' && strpos($name, 'gsmVtx') === 0) $out[$name] = $args['default'] ?? false;
	}
	# saved by AJAX (Languages panel, Theme panel, Plugin language) - not in the form group
	foreach (['gsmVtxSiteLanguages', 'gsmVtxCustomerLanguages', 'gsmVtxReadLanguages', 'gsmVtxSerbianVariant', 'gsmVtxLanguage', 'gsmVtxMenuPlace', 'gsmVtxMailTheme'] as $name) $out[$name] = false;
	foreach (array_keys($out) as $name) if (gsmVtxTransferDenied($name)) unset($out[$name]);
	ksort($out);
	return $out;
}

/** The export: settings that are set on this site + visitor text translations + the plugin's own translation files. */
function gsmVtxTransferExport() {
	$options = [];
	foreach (array_keys(gsmVtxTransferOptions()) as $name) {
		$value = get_option($name, null);
		if ($value !== null && $value !== false) $options[$name] = $value;
	}
	$visitor = [];
	if (gsmVtxTrStringPlugin() !== '') {
		$langs = gsmVtxTrVisitorLanguages();
		foreach (gsmVtxTrVisitorTexts() as $option => $value) {
			$tr = [];
			foreach (array_keys($langs) as $code) { $t = gsmVtxTrVisitorExisting($option, $value, $code); if ($t !== '') $tr[$code] = $t; }
			if ($tr) $visitor[$option] = ['source' => $value, 'langs' => $tr];
		}
	}
	$plugin = [];
	foreach ((array)glob(WP_LANG_DIR . '/plugins/' . GSM_VTX_TEXT_DOMAIN . '-*.po') as $file) {
		$locale = gsmVtxTrLocale(substr(basename($file, '.po'), strlen(GSM_VTX_TEXT_DOMAIN) + 1));
		$text = $locale !== '' && is_readable($file) ? (string)file_get_contents($file) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file
		if ($text !== '') $plugin[$locale] = $text;
	}
	return [
		'format' => GSM_VTX_TRANSFER_FORMAT, 'version' => 1, 'plugin' => gsmVtxPluginVersion(),
		'site' => (string)wp_parse_url(home_url(), PHP_URL_HOST), 'created' => gmdate('c'),
		'options' => $options, 'visitor_translations' => $visitor, 'plugin_translations' => $plugin,
	];
}

/** Reads an uploaded export: [data, error]. Only the known parts, every value checked again on import. */
function gsmVtxTransferRead($json) {
	if (!is_string($json) || $json === '' || strlen($json) > GSM_VTX_TRANSFER_MAX) return [null, __('The file is empty or too big.', 'gsm-ai-vortex-chatbox')];
	$data = json_decode($json, true);
	if (!is_array($data) || ($data['format'] ?? '') !== GSM_VTX_TRANSFER_FORMAT || (int)($data['version'] ?? 0) !== 1) return [null, __('This is not a GSM Vortex settings file.', 'gsm-ai-vortex-chatbox')];
	$allowed = gsmVtxTransferOptions();
	$options = array_intersect_key(is_array($data['options'] ?? null) ? $data['options'] : [], $allowed);
	$visitor = [];
	foreach ((array)($data['visitor_translations'] ?? []) as $option => $row) {
		if (!in_array($option, gsmVtxCustomerTextOptions(), true) || !is_array($row) || !is_string($row['source'] ?? null) || !is_array($row['langs'] ?? null)) continue;
		$langs = [];
		foreach ($row['langs'] as $code => $t) if (is_string($t) && trim($t) !== '' && preg_match('/^[a-z]{2,3}([_-][a-zA-Z]{2,4})?$/', (string)$code)) $langs[(string)$code] = $t;
		if ($langs) $visitor[$option] = ['source' => $row['source'], 'langs' => $langs];
	}
	$plugin = [];
	foreach ((array)($data['plugin_translations'] ?? []) as $locale => $text) {
		if (gsmVtxTrLocale((string)$locale) !== '' && is_string($text) && strpos($text, 'msgid') !== false) $plugin[(string)$locale] = $text;
	}
	return [['site' => sanitize_text_field((string)($data['site'] ?? '')), 'plugin' => sanitize_text_field((string)($data['plugin'] ?? '')),
		'created' => sanitize_text_field((string)($data['created'] ?? '')), 'options' => $options, 'visitor' => $visitor, 'pluginTr' => $plugin], ''];
}

/** A value from the file, cleaned the way the settings form cleans it (AJAX-saved ones: own checks). */
function gsmVtxTransferClean($name, $value) {
	if ($name === 'gsmVtxMenuPlace') return isset(gsmVtxMenuPlaces()[(string)$value]) ? (string)$value : null;
	if ($name === 'gsmVtxSerbianVariant') return (string)$value === 'ijekavian' ? 'ijekavian' : 'ekavian';
	if ($name === 'gsmVtxLanguage') return is_string($value) && isset(gsmVtxLanguages()[$value]) ? $value : null;
	if (in_array($name, ['gsmVtxSiteLanguages', 'gsmVtxCustomerLanguages', 'gsmVtxReadLanguages', 'gsmVtxMailTheme'], true)) {
		return is_array($value) || is_string($value) ? map_deep($value, 'sanitize_text_field') : null;
	}
	# the form's own sanitize callbacks (register_setting) - the same checks as saving the settings page
	return sanitize_option($name, map_deep($value, function ($v) { return is_string($v) ? $v : (is_scalar($v) ? (string)$v : ''); }));
}

/** What the import would change: [changed option count, visitor translations (count), plugin languages]. */
function gsmVtxTransferPreview(array $d) {
	$changed = 0;
	foreach ($d['options'] as $name => $value) if (wp_json_encode(get_option($name, null)) !== wp_json_encode($value)) $changed++;
	$here = gsmVtxTrStringPlugin() !== '' ? array_keys(gsmVtxTrVisitorLanguages()) : [];
	$visitor = 0; $skipped = [];
	foreach ($d['visitor'] as $row) foreach (array_keys($row['langs']) as $code) { if (in_array($code, $here, true)) $visitor++; else $skipped[$code] = true; }
	$names = gsmVtxLocaleNames();
	$plugin = array_map(function ($l) use ($names) { return $names[$l][0] ?? $l; }, array_keys($d['pluginTr']));
	return ['site' => $d['site'], 'version' => $d['plugin'], 'created' => $d['created'], 'options' => count($d['options']), 'changed' => $changed,
		'visitor' => $visitor, 'visitorSkipped' => array_keys($skipped), 'plugin' => $plugin];
}

/** Writes the import. The settings it replaces are kept in gsmVtxImportBackup (one step back). */
function gsmVtxTransferImport(array $d) {
	$backup = [];
	foreach (array_keys(gsmVtxTransferOptions()) as $name) { $v = get_option($name, null); if ($v !== null) $backup[$name] = $v; }
	update_option('gsmVtxImportBackup', ['time' => time(), 'options' => $backup], false);

	$saved = 0;
	foreach ($d['options'] as $name => $value) {
		$clean = gsmVtxTransferClean($name, $value);
		if ($clean === null) continue;
		update_option($name, $clean, in_array($name, ['gsmVtxSiteLanguages', 'gsmVtxCustomerLanguages', 'gsmVtxReadLanguages', 'gsmVtxSerbianVariant', 'gsmVtxLanguage', 'gsmVtxMenuPlace', 'gsmVtxMailTheme'], true) ? false : null);
		$saved++;
	}
	if (function_exists('gsmVtxBumpContextCache')) gsmVtxBumpContextCache();

	# visitor texts: the translation belongs to the text as it is now (imported a moment ago) - an older translation is replaced
	$visitor = 0;
	if (gsmVtxTrStringPlugin() !== '') {
		$here = array_keys(gsmVtxTrVisitorLanguages());
		foreach ($d['visitor'] as $option => $row) {
			$value = get_option($option, '');
			if (!is_string($value) || $value === '' || $value !== $row['source']) continue; // the text was changed on this site - its translation does not fit
			foreach ($row['langs'] as $code => $t) {
				if (in_array($code, $here, true) && gsmVtxTrVisitorSave($option, $value, $code, wp_kses_post($t), true)) $visitor++;
			}
		}
	}

	# the plugin in other languages: the file's translations are added to the ones here (same text = the file wins)
	$plugin = 0; $errors = [];
	if ($d['pluginTr']) {
		require_once ABSPATH . WPINC . '/pomo/po.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		foreach ($d['pluginTr'] as $locale => $text) {
			$tmp = wp_tempnam('gsm-vtx-' . $locale . '.po');
			if (!$tmp || !WP_Filesystem() || !$GLOBALS['wp_filesystem']->put_contents($tmp, $text)) { $errors[] = $locale; continue; }
			$in = new PO();
			$in->import_from_file($tmp);
			wp_delete_file($tmp);
			[$pot, $target] = gsmVtxTrPluginState($locale);
			$added = 0;
			foreach ($in->entries as $key => $entry) {
				if (!isset($pot->entries[$key]) || !array_filter((array)$entry->translations, 'strlen')) continue; // only texts of this version
				$src = $pot->entries[$key];
				$ok = true;
				foreach ((array)$entry->translations as $t) if (!gsmVtxTrValid($t, array_filter([$src->singular, $src->plural]))) { $ok = false; break; }
				if (!$ok) continue; // a broken placeholder would break the admin screen
				$e = clone $src; $e->translations = (array)$entry->translations;
				$target->add_entry($e); $added++;
			}
			if (!$added) continue;
			$err = gsmVtxTrSavePlugin($locale, $target, (string)($in->headers['Plural-Forms'] ?? '') ?: gsmVtxPluralForms($locale));
			if ($err !== '') $errors[] = $locale; else $plugin++;
		}
	}
	return ['options' => $saved, 'visitor' => $visitor, 'plugin' => $plugin, 'errors' => $errors];
}

/** Back to the settings before the last import (translations stay). */
function gsmVtxTransferRestore() {
	$b = get_option('gsmVtxImportBackup', []);
	if (empty($b['options']) || !is_array($b['options'])) return false;
	foreach (array_keys(gsmVtxTransferOptions()) as $name) {
		if (array_key_exists($name, $b['options'])) update_option($name, $b['options'][$name]);
		else delete_option($name); // was not set before the import
	}
	delete_option('gsmVtxImportBackup');
	if (function_exists('gsmVtxBumpContextCache')) gsmVtxBumpContextCache();
	return true;
}

/* ---------- download (admin-post) and import (AJAX) ---------- */

add_action('admin_post_gsm_vtx_export_settings', function () {
	check_admin_referer('gsm_vtx_export_settings');
	if (!current_user_can('manage_options')) wp_die(esc_html__('Unauthorized', 'gsm-ai-vortex-chatbox'), 403);
	$host = preg_replace('/[^a-z0-9.-]/i', '', (string)wp_parse_url(home_url(), PHP_URL_HOST));
	nocache_headers();
	header('Content-Type: application/json; charset=utf-8');
	header('Content-Disposition: attachment; filename="gsm-vortex-settings-' . $host . '-' . gmdate('Y-m-d') . '.json"');
	echo wp_json_encode(gsmVtxTransferExport(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	exit;
});

add_action('wp_ajax_gsm_vtx_import_settings', function () {
	check_ajax_referer('gsm_vtx_import_settings', 'nonce');
	if (!current_user_can('manage_options')) wp_send_json_error(['error' => __('Unauthorized', 'gsm-ai-vortex-chatbox')], 403);
	$do = sanitize_key(wp_unslash($_POST['do'] ?? ''));
	if ($do === 'restore') gsmVtxTransferRestore() ? wp_send_json_success([]) : wp_send_json_error(['error' => __('There is no backup.', 'gsm-ai-vortex-chatbox')]);
	// the JSON file as text - every part is checked in gsmVtxTransferRead() / gsmVtxTransferClean(), never used as is
	$json = isset($_POST['file']) ? (string)wp_unslash($_POST['file']) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, decoded and sanitized per field
	[$data, $error] = gsmVtxTransferRead($json);
	if ($error !== '') wp_send_json_error(['error' => $error]);
	if ($do === 'preview') wp_send_json_success(gsmVtxTransferPreview($data));
	if ($do === 'import') wp_send_json_success(gsmVtxTransferImport($data));
	wp_send_json_error(['error' => 'unknown action']);
});

/* ---------- the card ---------- */

function gsmVtxTransferCard() {
	gsmVtxCardStart(__('Export / Import settings', 'gsm-ai-vortex-chatbox'), __('Move all GSM Vortex settings with the translations to another site, as one file. Keys, the account connection and the site\'s data (conversations, statistics, inquiries, waiting list) are never in the file.', 'gsm-ai-vortex-chatbox'), ['id' => 'gsm-vtx-card-transfer', 'advanced' => true, 'search' => 'export import izvoz uvoz prenos prenesi kopiraj podešavanja settings backup bekap json drugi sajt another site migrate']);
	$backup = get_option('gsmVtxImportBackup', []);
	?>
	<div data-vtx-transfer>
		<p><strong><?php esc_html_e('Export', 'gsm-ai-vortex-chatbox'); ?></strong></p>
		<p class="description"><?php esc_html_e('Downloads a JSON file with: the chat look and texts, Personality, features, languages, knowledge sources, the visitor text translations (WPML / Polylang) and GSM Vortex translated into other languages.', 'gsm-ai-vortex-chatbox'); ?></p>
		<p class="description"><?php esc_html_e('Not in the file: the GSM Vortex account connection, AI keys and the AI platform, reCAPTCHA keys, test visitors, conversations, statistics, inquiries and the waiting list. On the new site connect the account and the AI platform yourself.', 'gsm-ai-vortex-chatbox'); ?></p>
		<p><a class="button" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=gsm_vtx_export_settings'), 'gsm_vtx_export_settings')); ?>"><?php esc_html_e('Download settings', 'gsm-ai-vortex-chatbox'); ?></a></p>

		<p style="margin-top:18px"><strong><?php esc_html_e('Import', 'gsm-ai-vortex-chatbox'); ?></strong></p>
		<p class="description"><?php esc_html_e('Choose a file exported from another site. You first see what changes; the current settings are kept, so you can go back.', 'gsm-ai-vortex-chatbox'); ?></p>
		<p><input type="file" accept=".json,application/json" data-vtx-transfer-file></p>
		<div data-vtx-transfer-preview class="description"></div>
		<p><button type="button" class="button button-primary" data-vtx-transfer-import hidden><?php esc_html_e('Import these settings', 'gsm-ai-vortex-chatbox'); ?></button></p>
		<?php if (!empty($backup['time'])): ?>
			<p class="description" data-vtx-transfer-backup>
				<?php /* translators: %s: date and time of the import */ echo esc_html(sprintf(__('Settings before the import of %s are kept.', 'gsm-ai-vortex-chatbox'), wp_date(get_option('date_format') . ' ' . get_option('time_format'), (int)$backup['time']))); ?>
				<button type="button" class="button button-small" data-vtx-transfer-restore><?php esc_html_e('Restore', 'gsm-ai-vortex-chatbox'); ?></button>
			</p>
		<?php endif; ?>
	</div>
	<?php
	gsmVtxCardEnd();
	gsmVtxAdminJs('admin-transfer.js', 'gsmVtxTransfer', [
		'ajax' => admin_url('admin-ajax.php'),
		'nonce' => wp_create_nonce('gsm_vtx_import_settings'),
		'max' => GSM_VTX_TRANSFER_MAX,
		'texts' => [
			'checking' => __('Checking the file...', 'gsm-ai-vortex-chatbox'),
			'error' => __('Something went wrong - try again.', 'gsm-ai-vortex-chatbox'),
			'tooBig' => __('The file is empty or too big.', 'gsm-ai-vortex-chatbox'),
			/* translators: 1: site the file comes from, 2: GSM Vortex version, 3: date */
			'from' => __('From %1$s (GSM Vortex %2$s), %3$s.', 'gsm-ai-vortex-chatbox'),
			/* translators: 1: settings that change, 2: settings in the file */
			'options' => __('Settings: %1$d of %2$d change.', 'gsm-ai-vortex-chatbox'),
			/* translators: %d: number of translations */
			'visitor' => __('Chat text translations for visitors: %d.', 'gsm-ai-vortex-chatbox'),
			/* translators: %s: language codes */
			'skipped' => __('Not on this site, skipped: %s.', 'gsm-ai-vortex-chatbox'),
			/* translators: %s: language names */
			'plugin' => __('GSM Vortex in: %s.', 'gsm-ai-vortex-chatbox'),
			'importing' => __('Importing...', 'gsm-ai-vortex-chatbox'),
			/* translators: 1: settings, 2: visitor translations, 3: plugin languages */
			'done' => __('Imported: %1$d settings, %2$d chat text translations, %3$d plugin languages. The page reloads...', 'gsm-ai-vortex-chatbox'),
			'restoreAsk' => __('Go back to the settings before the import?', 'gsm-ai-vortex-chatbox'),
			'restored' => __('The settings before the import are back. The page reloads...', 'gsm-ai-vortex-chatbox'),
		],
	]);
}
