<?php
/**
 * GSM Vortex - live chat preview in Settings > UI (2.73)
 * The real chat markup (gsmVtxChatShellHtml), CSS and script (chat-box.js in preview mode: sample conversation from the
 * config, nothing is sent or stored) inside a sandboxed iframe - changes in the form show up before saving.
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

function gsmVtxSettingsPreview() {
	$assets = gsmVtxChatAssets(); // 2.93: the same edge files as on the store (SRI checked in the preview frame too)
	$config = gsmVtxChatConfig();
	$config['preview'] = true;
	$config['defaultState'] = 'open';
	$config['recaptchaKey'] = '';
	$config['previewHistory'] = gsmVtxPreviewConversation();
	$data = [
		'css'			=> $assets['css'] ?? '',
		'cssSri'		=> $assets['css_sri'] ?? '',
		'js'			=> $assets['js'] ?? '',
		'jsSri'			=> $assets['js_sri'] ?? '',
		'jquery'		=> includes_url('js/jquery/jquery.min.js'),
		'shell'			=> gsmVtxChatShellHtml(['aiBadge' => true] + gsmVtxChatShellSettings()), // badge shown or not by the form
		'config'		=> $config,
		'siteDefaults'	=> gsmVtxTextDefaultsIn(get_locale()), // empty "Chat texts" field = what the customer sees
	];
	?>
	<aside class="gsm-vtx-preview" aria-label="<?php esc_attr_e('Live preview', 'gsm-ai-vortex-chatbox'); ?>">
		<div class="gsm-vtx-preview-head">
			<strong><?php esc_html_e('Live preview', 'gsm-ai-vortex-chatbox'); ?></strong>
			<span class="gsm-vtx-preview-devices" role="group" aria-label="<?php esc_attr_e('Device', 'gsm-ai-vortex-chatbox'); ?>">
				<button type="button" class="is-on" data-device="desktop"><?php esc_html_e('Desktop', 'gsm-ai-vortex-chatbox'); ?></button>
				<button type="button" data-device="phone"><?php esc_html_e('Phone', 'gsm-ai-vortex-chatbox'); ?></button>
			</span>
		</div>
		<div class="gsm-vtx-preview-stage"><iframe class="gsm-vtx-preview-frame" title="<?php esc_attr_e('Chat preview', 'gsm-ai-vortex-chatbox'); ?>" sandbox="allow-scripts" loading="lazy"></iframe></div>
		<p class="description"><?php esc_html_e('Your settings before saving - the conversation and products are an example. Buttons only show their look here.', 'gsm-ai-vortex-chatbox'); ?></p>
		<?php wp_add_inline_script('gsmVtxSettingsJS', 'window.gsmVtxPreviewData = ' . wp_json_encode($data) . ';', 'before'); // footer script, printed after this ?>
	</aside>
	<?php
}

# sample conversation for the preview: the first suggested question and an answer with real products of the shop
function gsmVtxPreviewConversation() {
	$suggestions = array_values(array_filter(array_map('trim', explode("\n", (string)get_option('gsmVtxSuggestions', '')))));
	$question = ['sender' => 'user', 'text' => $suggestions[0] ?? __('What do you recommend?', 'gsm-ai-vortex-chatbox')];
	# 2.84: site without WooCommerce - an answer with links to the latest posts / pages
	if (!function_exists('wc_get_products')) {
		$links = array_map(function ($post) { return '* [' . str_replace(['[', ']'], '', get_the_title($post)) . '](' . esc_url_raw(get_permalink($post)) . ')'; },
			get_posts(['post_type' => ['post', 'page'], 'post_status' => 'publish', 'numberposts' => 3]));
		return $links ? [$question, ['sender' => 'ai', 'text' => implode("\n", $links)]] : [];
	}
	$tag = function ($product) {
		$url = get_permalink($product->get_id());
		$img = wp_get_attachment_image_url($product->get_image_id(), 'thumbnail');
		return '[PRODUCT_IMAGE src="' . esc_url_raw($img) . '" href="' . esc_url_raw($url) . '" price="' . gsmVtxProductPriceText($product->get_id()) . '" id="' . $product->get_id() . '"]['
			. str_replace(['[', ']'], '', $product->get_name()) . '](' . esc_url_raw($url) . ')';
	};
	$lines = [];
	foreach ([['type' => 'simple'], ['type' => 'variable']] as $query) {
		foreach (wc_get_products($query + ['status' => 'publish', 'stock_status' => 'instock', 'limit' => 10]) as $product) {
			if (!$product->get_image_id()) continue;
			$lines[] = '* ' . $tag($product) . "\n" . '[ADD_TO_CART id="' . $product->get_id() . '"' . ($product->is_type('variable') ? ' options="1"' : '') . ']';
			break;
		}
	}
	if (!$lines) return [];
	return [
		$question,
		['sender' => 'ai', 'text' => implode("\n", $lines)],
	];
}
