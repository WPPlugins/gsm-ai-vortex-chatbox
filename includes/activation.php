<?php
/**
 * GSM Vortex - Debug output and plugin activation check
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

register_activation_hook(GSM_VTX_FILE, 'gsmVtxPluginActivation');
function gsmVtxPluginActivation() {
	# 2.84: WooCommerce is optional - shop parts turn on by themselves when it is active
	# 3.1.55: the tables are created by includes/schema.php (its own activation hook, also in locked mode)

	# Relevanssi already active but never indexed - apply recommended settings
	gsmVtxMaybeAutoRelevanssiPreset();
}
