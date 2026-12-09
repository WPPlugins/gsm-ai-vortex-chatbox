<?php
/**
 * GSM Vortex - the shop's own AI rules (Personality / WooCommerce rules fields).
 * 2.93 (author 2026-11-07): every built-in AI rule - critical, feature, store, safety and the default behavior that used
 * to be the editable default of these fields - lives only in the GSM Vortex edge brain and is not shown to the shop.
 * The fields hold only the shop's own rules, sent with each question (includes/hub-brain.php); they come after the
 * built-in ones and win where they differ.
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

/** The chat works as a shop: WooCommerce active and its REST routes selected as context. */
function gsmVtxChatIsWoo() {
	if (!class_exists('WooCommerce')) return false;
	foreach ((array)get_option('gsmVtxSelectedRoutes', []) as $r) {
		if (strpos((string)$r, '/wc/') !== false) return true;
	}
	return false;
}

/**
 * Once: a field that still holds exactly the old default text (saved by the settings form before 2.93) is emptied -
 * the brain has that behavior built in now. Compared by hash, so the old text is not in the plugin. Own texts stay.
 */
add_action('admin_init', 'gsmVtxClearOldPersonalityDefaults');
function gsmVtxClearOldPersonalityDefaults() {
	if (get_option('gsmVtxOldDefaultsCleared')) return;
	$old = ['gsmVtxSystemPrompt' => '3bd0fa831158e780887f840a93eb4322', 'gsmVtxWooRules' => '3f4feb8b3ac171c5e07c206896b2a306'];
	foreach ($old as $option => $hash) {
		$value = get_option($option, '');
		if (is_string($value) && md5(trim(str_replace("\r\n", "\n", $value))) === $hash) update_option($option, '');
	}
	update_option('gsmVtxOldDefaultsCleared', '1', false);
}
