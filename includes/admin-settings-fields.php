<?php
/**
 * GSM Vortex - building blocks of the settings page (2.73): cards and fields
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

/**
 * Card around a group of settings: title + one sentence what it is for, then the fields.
 * $args: advanced (closed until opened, with an "N changed" badge - for settings that are rarely touched),
 *        search (extra words for the settings search, e.g. Serbian ones), id
 */
function gsmVtxCardStart($title, $desc = '', $args = []) {
	$advanced = !empty($args['advanced']);
	# 'woo' => true: shop-only card - without WooCommerce it stays visible, dimmed, with a "Woo" tag (2.84). Fields are
	# only inert, not disabled: they are still sent on save, so saving without WooCommerce keeps their values
	$wooOff = !empty($args['woo']) && !class_exists('WooCommerce');
	echo $advanced ? '<details' : '<section';
	echo ' class="' . esc_attr('gsm-vtx-setting-card' . ($advanced ? ' is-advanced' : '') . ($wooOff ? ' is-woo-off' : '')) . '" data-search="' . esc_attr($args['search'] ?? '') . '"';
	if (!empty($args['id'])) echo ' id="' . esc_attr($args['id']) . '"';
	echo $advanced ? '><summary class="gsm-vtx-sc-head">' : '><div class="gsm-vtx-sc-head">';
	echo '<h3 class="gsm-vtx-sc-title">' . esc_html($title);
	if ($wooOff) echo ' ' . wp_kses(gsmVtxWooTag(), ['span' => ['class' => true, 'title' => true]]);
	if ($advanced) echo ' <span class="gsm-vtx-sc-more">' . esc_html__('Advanced', 'gsm-ai-vortex-chatbox') . '</span><span class="gsm-vtx-sc-badge" hidden></span>';
	# "?" -> the topic of this card in the manual on the GSM Vortex website (2.83; 2.93: hub /docs, new tab)
	$manualItem = !empty($args['id']) && function_exists('gsmVtxManualItemForCard') ? gsmVtxManualItemForCard($args['id']) : ''; // exists check: files uploaded one by one
	if ($manualItem !== '') echo ' <a class="gsm-vtx-sc-help" href="' . esc_url(gsmVtxManualUrl($manualItem)) . '" target="_blank" rel="noopener" title="' . esc_attr__('Open this topic in Manuals & help', 'gsm-ai-vortex-chatbox') . '" aria-label="' . esc_attr__('Help', 'gsm-ai-vortex-chatbox') . '">?</a>';
	echo '</h3>';
	if ($desc !== '') echo '<p class="gsm-vtx-sc-desc">' . esc_html($desc) . '</p>';
	echo $advanced ? '</summary>' : '</div>';
	echo '<div class="gsm-vtx-sc-body"' . ($wooOff ? ' inert' : '') . '>';
	$GLOBALS['gsmVtxCardStack'][] = $advanced ? 'details' : 'section';
}

# "Woo" tag of a setting that needs WooCommerce (shown only while WooCommerce is not active)
function gsmVtxWooTag() {
	return '<span class="gsm-vtx-woo-tag" title="' . esc_attr__('Requires WooCommerce', 'gsm-ai-vortex-chatbox') . '">Woo</span>';
}

function gsmVtxCardEnd() {
	$tag = array_pop($GLOBALS['gsmVtxCardStack']);
	echo '</div></' . esc_html($tag ?: 'section') . '>';
}

/**
 * One setting: label above the field, help under it.
 * $args: type (text, password, number, textarea, select), value, placeholder, help, default (for the "changed" badge of
 *        advanced cards), options ([value => label], select), class, id, rows, attrs (extra raw attributes, escaped by caller)
 */
function gsmVtxField($name, $label, $args = []) {
	$type = $args['type'] ?? 'text';
	$id = $args['id'] ?? 'gsm-vtx-f-' . sanitize_html_class($name);
	$value = (string)($args['value'] ?? '');
	# 3.1.44 (wp.org review): attributes as [name => value], each escaped where it is echoed
	$common = ['id' => $id, 'name' => $name];
	if (isset($args['default'])) $common['data-default'] = $args['default'];
	if (isset($args['placeholder'])) $common['placeholder'] = $args['placeholder'];
	$common += (array)($args['attrs'] ?? []);
	echo '<div class="gsm-vtx-field">';
	echo '<label for="' . esc_attr($id) . '">' . esc_html($label) . '</label>';
	if ($type === 'textarea') {
		echo '<textarea';
		gsmVtxPrintAttrs($common + ['rows' => (int)($args['rows'] ?? 4), 'class' => $args['class'] ?? 'large-text']);
		echo '>' . esc_textarea($value) . '</textarea>';
	} elseif ($type === 'select') {
		echo '<select';
		gsmVtxPrintAttrs($common);
		echo '>';
		foreach ($args['options'] as $optionValue => $optionLabel) {
			echo '<option value="' . esc_attr($optionValue) . '"' . selected($value, (string)$optionValue, false) . '>' . esc_html($optionLabel) . '</option>';
		}
		echo '</select>';
	} else {
		echo '<input';
		gsmVtxPrintAttrs(['type' => $type] + $common + ['value' => $value, 'class' => $args['class'] ?? ($type === 'number' ? 'small-text' : 'regular-text')]);
		echo '>';
	}
	if (!empty($args['help'])) echo '<p class="description">' . esc_html($args['help']) . '</p>';
	echo '</div>';
}

# 3.1.44: prints attributes [name => value], each name and value escaped where it is echoed
function gsmVtxPrintAttrs($attrs) {
	foreach ($attrs as $attr => $val) echo ' ' . esc_attr($attr) . '="' . esc_attr((string)$val) . '"';
}
