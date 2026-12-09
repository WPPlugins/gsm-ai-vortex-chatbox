<?php
/**
 * GSM Vortex - WooCommerce: add to cart from chat, chat -> order link, orders column, product window data
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

add_action('wp_ajax_gsmVtxAddToCart', 'gsmVtxAddToCart');
add_action('wp_ajax_nopriv_gsmVtxAddToCart', 'gsmVtxAddToCart');
function gsmVtxAddToCart() {
	# Public cart action like WooCommerce's own wc-ajax add_to_cart (no nonce: pages are cached, guests have no stable nonce)
	$product_id = isset($_POST['product_id']) ? intval($_POST['product_id']) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- public add to cart, see above
	$quantity	 = isset($_POST['quantity']) ? intval($_POST['quantity']) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- public add to cart, see above

	if ($product_id > 0 && function_exists('WC')) {
		# variable product: a variation must be chosen in the product window, "any" attributes (empty in the variation)
		# come from the customer's choice and must be one of the product's options
		$variationId = 0; $variationAttrs = [];
		$product = wc_get_product($product_id);
		if ($product && $product->is_type('variation')) {
			$variationId = $product->get_id();
			$product_id = $product->get_parent_id();
			$product = wc_get_product($product_id);
		}
		if ($product && $product->is_type('variable')) {
			if (!$variationId) $variationId = isset($_POST['variation_id']) ? intval($_POST['variation_id']) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- public add to cart
			$variation = $variationId ? wc_get_product($variationId) : null;
			if (!$variation || !$variation->is_type('variation') || $variation->get_parent_id() !== $product->get_id()) {
				wp_send_json_error(['code' => 'choose_variation']);
			}
			$posted = isset($_POST['attributes']) && is_array($_POST['attributes']) ? wc_clean(wp_unslash($_POST['attributes'])) : []; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- public add to cart; wc_clean() sanitizes the array
			$allowed = [];
			foreach ($product->get_variation_attributes() as $name => $options) $allowed['attribute_' . sanitize_title($name)] = array_map('strval', (array)$options);
			foreach ($variation->get_variation_attributes() as $key => $value) {
				if ($value === '') {
					$value = isset($posted[$key]) ? (string)$posted[$key] : '';
					if ($value === '' || !in_array($value, $allowed[$key] ?? [], true)) wp_send_json_error(['code' => 'choose_variation']);
				}
				$variationAttrs[$key] = $value;
			}
		}

		# Ensure WooCommerce session is initialized before setting the marker
		if ( ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true );
		}

		$passed = WC()->cart->add_to_cart($product_id, $quantity, $variationId, $variationAttrs);
		
		# Mark the session as an AI-driven interaction
		WC()->session->set('gsm_vtx_active', 'yes');

		if ($passed) {
			gsmVtxRememberChatItem($passed); // this cart line came from the chat (statistics: items sold via chat)
			# ATC statistics - count products added to cart via chat buttons
			if (get_option('gsmVtxStatsEnabled')) {
				global $wpdb;
				$tableName = $wpdb->prefix . 'gsm_vtx_sessions';
				$visitor = gsmVtxGetVisitorData();
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, counter update
				$hit = $wpdb->query($wpdb->prepare(
					"UPDATE %i SET atc_hits = atc_hits + 1, last_updated = %s WHERE session_id = %s",
					$tableName,
					current_time('mysql'),
					$visitor['fingerprint']
				));
				# IP changed since the conversation started (mobile networks): count it on the conversation from the cookie
				$assist = gsmVtxAssistGet();
				if (!$hit && $assist && $assist['row']) {
					$wpdb->query($wpdb->prepare("UPDATE %i SET atc_hits = atc_hits + 1, last_updated = %s WHERE id = %d", $tableName, current_time('mysql'), $assist['row'])); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, counter update
				}
			}
			gsmVtxAssistSet('atc'); // product added from the chat = the strongest sales signal (2.92)

			ob_start();
			woocommerce_mini_cart();
			$mini_cart_html = ob_get_clean();

			wp_send_json_success([
				'fragments' => apply_filters('woocommerce_add_to_cart_fragments', [
					'div.widget_shopping_cart_content' => '<div class="widget_shopping_cart_content">' . $mini_cart_html . '</div>'
				]),
				'cart_hash' => apply_filters('woocommerce_add_to_cart_hash', WC()->cart->get_cart_for_session() ? md5(wp_json_encode(WC()->cart->get_cart_for_session())) : '', WC()->cart->get_cart_for_session())
			]);
		}
		# WooCommerce's reason ("sold individually - already in the cart", stock...) goes to the chat; without clearing
		# it the shop showed it on the next page, out of context
		$reason = '';
		foreach (wc_get_notices('error') as $notice) {
			$text = is_array($notice) ? ($notice['notice'] ?? '') : (string)$notice;
			$reason = trim(html_entity_decode(wp_strip_all_tags(preg_replace('#<a\b[^>]*>.*?</a>#is', '', $text)), ENT_QUOTES, 'UTF-8'));
			if ($reason !== '') break;
		}
		wc_clear_notices();
		if ($reason !== '') wp_send_json_error(['code' => 'cart', 'message' => mb_substr($reason, 0, 200)]);
	}
	wp_send_json_error();
}



/**
 * ITEMS ADDED FROM THE CHAT (2.73) - cart line keys added with the chat buttons are kept in the WooCommerce session;
 * at checkout (classic and block) those order lines get the hidden meta _gsm_vtx_chat = yes -> statistics count the
 * pieces sold this way. The cart line key itself is not changed (sold-individually and merging work as before).
 */
function gsmVtxRememberChatItem($cartItemKey) {
	if (!is_string($cartItemKey) || !function_exists('WC') || !WC()->session) return;
	$keys = (array)WC()->session->get('gsm_vtx_chat_items', []);
	if (!in_array($cartItemKey, $keys, true)) $keys[] = $cartItemKey;
	WC()->session->set('gsm_vtx_chat_items', array_slice($keys, -100));
}

add_action('woocommerce_checkout_create_order_line_item', 'gsmVtxMarkChatOrderItem', 10, 2);
function gsmVtxMarkChatOrderItem($item, $cartItemKey) {
	if (!function_exists('WC') || !WC()->session) return;
	if (in_array($cartItemKey, (array)WC()->session->get('gsm_vtx_chat_items', []), true)) $item->add_meta_data('_gsm_vtx_chat', 'yes', true);
}

# line removed from the cart / cart emptied after the order - forget it
add_action('woocommerce_remove_cart_item', function ($cartItemKey) {
	if (!function_exists('WC') || !WC()->session) return;
	$keys = (array)WC()->session->get('gsm_vtx_chat_items', []);
	if (in_array($cartItemKey, $keys, true)) WC()->session->set('gsm_vtx_chat_items', array_values(array_diff($keys, [$cartItemKey])));
});
add_action('woocommerce_cart_emptied', function () {
	if (function_exists('WC') && WC()->session) WC()->session->set('gsm_vtx_chat_items', null);
});

# order screen in the admin: small label under a line added from the chat
add_action('woocommerce_after_order_itemmeta', function ($itemId, $item) {
	$from = is_object($item) && method_exists($item, 'get_meta') ? $item->get_meta('_gsm_vtx_chat') : '';
	$labels = [
		'yes'       => __('Added from the GSM Vortex chat', 'gsm-ai-vortex-chatbox'),
		'shown'     => __('Shown by the GSM Vortex chat before the order', 'gsm-ai-vortex-chatbox'),
		'mentioned' => __('Talked about in the GSM Vortex chat before the order', 'gsm-ai-vortex-chatbox'),
		'similar'   => __('Similar to products the GSM Vortex chat offered before the order', 'gsm-ai-vortex-chatbox'),
	];
	if (isset($labels[$from])) {
		echo '<div class="gsm-vtx-chat-item" style="margin-top:4px;color:#ff7e00;font-size:12px;font-weight:600">' . esc_html($labels[$from]) . '</div>';
	}
}, 10, 2);

/**
 * ORDER MARKING - gsmVtxMarkAiOrder, gsmVtxAddAiColumn, gsmVtxPopulateAiColumn
 * During order, order is marked as assisted via chatbox, if chatbox is used
 */
add_action('woocommerce_checkout_order_created', 'gsmVtxMarkAiOrder', 20);           // classic checkout
add_action('woocommerce_store_api_checkout_order_processed', 'gsmVtxMarkAiOrder', 20); // block checkout (2.92)
/**
 * The order counts as helped by the chat when, in the last GSM_VTX_ASSIST_DAYS days, the visitor talked to the chat or
 * added a product from it (attribution cookie, core.php) - also when they come back days later or buy something else.
 * Meta: _gsm_vtx_assisted = yes, _gsm_vtx_assist = atc | chat (how strong), _gsm_vtx_assist_days (days since the chat).
 */
function gsmVtxMarkAiOrder($order) {
	if (!$order || $order->get_meta('_gsm_vtx_assisted') === 'yes') return;
	$session = function_exists('WC') && isset(WC()->session) && WC()->session->get('gsm_vtx_active') === 'yes';
	$assist = gsmVtxAssistGet();
	if (!$session && !$assist) return;

	$fromChat = false;
	foreach ($order->get_items() as $item) if ($item->get_meta('_gsm_vtx_chat') === 'yes') $fromChat = true;
	$order->update_meta_data('_gsm_vtx_assisted', 'yes');
	$order->update_meta_data('_gsm_vtx_assist', ($fromChat || ($assist['type'] ?? '') === 'atc') ? 'atc' : 'chat');
	if ($assist) $order->update_meta_data('_gsm_vtx_assist_days', (int)floor((time() - $assist['at']) / DAY_IN_SECONDS));
	$order->set_created_via('GSM Vortex AI');
	$order->save();
	if ($session) WC()->session->set('gsm_vtx_active', null);
	# conversation of this visitor gets the order (statistics: "Sale" column and filter): the cookie's conversation
	# first (works when the IP changed), else the IP + browser fingerprint
	if (!($assist && $assist['row'] && gsmVtxLinkOrderToChatRow($order, $assist['row']))) gsmVtxLinkOrderToChat($order, gsmVtxGetVisitorData()['fingerprint']);
	gsmVtxMarkShownOrderItems($order);
}

/**
 * 3.1.4 (author 2026-11-14: "the customer talks to the AI, gets the data, orders - and it counts 0 sales"): products the
 * chat SHOWED in the linked conversation (product card / add to cart / waiting list tag with the product ID) and the
 * customer then ordered - added on the product page or anywhere else - count as sold via chat too. Their order lines get
 * _gsm_vtx_chat = shown (lines added with the chat buttons keep 'yes'). Statistics, PDF and reports count both.
 *
 * 3.1.64 (author 2026-12-05: "Vortex gives advice, answers and offers products - we credit it far too little"): an order
 * line also gets chat credit when its product was MENTIONED in the conversation (name or product link, in the question or
 * the answer) -> 'mentioned', or is from the same category as a product the chat showed / mentioned -> 'similar'. Every
 * conversation of the visitor inside the attribution window counts, not only the linked one.
 * Values of _gsm_vtx_chat, strongest first: yes (added from the chat) > shown > mentioned > similar.
 */
function gsmVtxChatCreditKinds() {
	return ['yes', 'shown', 'mentioned', 'similar'];
}

/** Conversation logs that count for an order: the linked one + the same visitor's others inside the attribution window. */
function gsmVtxChatCreditLogs($order) {
	global $wpdb;
	$rowId = $order ? (int)$order->get_meta('_gsm_vtx_session_id') : 0;
	if (!$rowId) return [];
	$table = $wpdb->prefix . 'gsm_vtx_sessions';
	$visitor = $wpdb->get_var($wpdb->prepare('SELECT session_id FROM %i WHERE id = %d', $table, $rowId)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, read once per order
	$created = $order->get_date_created();
	$ts = $created ? $created->getTimestamp() : time();
	$logs = $wpdb->get_col($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, read once per order
		'SELECT chat_log FROM %i WHERE id = %d OR (session_id = %s AND last_updated BETWEEN %s AND %s) ORDER BY id DESC LIMIT 20',
		$table, $rowId, (string)$visitor, wp_date('Y-m-d H:i:s', $ts - gsmVtxAssistDays() * DAY_IN_SECONDS), wp_date('Y-m-d H:i:s', $ts + DAY_IN_SECONDS)
	));
	$out = [];
	foreach ((array)$logs as $log) {
		foreach ((array)json_decode((string)$log, true) as $entry) if (is_array($entry)) $out[] = $entry;
	}
	return $out;
}

/** Lowercase text without accents, tags and punctuation, words separated by one space (for name matching). */
function gsmVtxCreditText($text) {
	$text = remove_accents(mb_strtolower(wp_strip_all_tags((string)$text)));
	return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text));
}

/** Most specific product categories of a product (the default "Uncategorized" never counts). */
function gsmVtxLeafProductCats($productId) {
	$terms = get_the_terms((int)$productId, 'product_cat');
	if (!is_array($terms)) return [];
	$parents = [];
	foreach ($terms as $term) $parents[(int)$term->parent] = true;
	$skip = (int)get_option('default_product_cat');
	$leaf = [];
	foreach ($terms as $term) if (empty($parents[(int)$term->term_id]) && (int)$term->term_id !== $skip) $leaf[] = (int)$term->term_id;
	return $leaf;
}

/** What the chat did with products in these logs: ['shown' => [id => true], 'text' => normalized words, 'raw' => answers]. */
function gsmVtxChatCreditData($entries) {
	$shown = [];
	$text = [];
	$raw = [];
	foreach ($entries as $entry) {
		if (!empty($entry['q'])) $text[] = (string)$entry['q'];
		if (empty($entry['r']) || !empty($entry['sb'])) continue; // stopped answers were never shown
		$answer = (string)$entry['r'];
		$raw[] = $answer;
		$text[] = preg_replace('/\[[A-Z_]+\b[^\]]*\]/', ' ', $answer);
		preg_match_all('/\[(?:PRODUCT_IMAGE|ADD_TO_CART|WAITLIST)\b[^\]]*\bid="(\d+)"/', $answer, $m);
		foreach ($m[1] as $id) $shown[(int)$id] = true;
	}
	# a shown variation counts for its product, a shown product for each of its variations (the line has both IDs)
	foreach (array_keys($shown) as $id) { $parent = (int)wp_get_post_parent_id($id); if ($parent && get_post_type($id) === 'product_variation') $shown[$parent] = true; }
	return ['shown' => $shown, 'text' => ' ' . gsmVtxCreditText(implode(' ', $text)) . ' ', 'raw' => implode("\n", $raw)];
}

/** Was this product named in the conversation (full product name, at least 6 letters) or linked (its product URL slug)? */
function gsmVtxProductMentioned($productId, $data) {
	$name = gsmVtxCreditText(get_the_title((int)$productId));
	if (mb_strlen($name) >= 6 && strpos($data['text'], ' ' . $name . ' ') !== false) return true;
	$slug = (string)get_post_field('post_name', (int)$productId);
	return $slug !== '' && strlen($slug) >= 6 && strpos($data['raw'], '/' . $slug) !== false;
}

function gsmVtxMarkShownOrderItems($order) {
	if (!$order) return 0;
	$entries = gsmVtxChatCreditLogs($order);
	if (!$entries) return 0;
	$data = gsmVtxChatCreditData($entries);

	# first pass: shown / mentioned lines; their categories (and those of every shown product) make "similar"
	$kinds = [];
	$cats = [];
	foreach (array_keys($data['shown']) as $id) {
		if (get_post_type($id) === 'product') foreach (gsmVtxLeafProductCats($id) as $c) $cats[$c] = true;
	}
	foreach ($order->get_items() as $itemId => $item) {
		if (!is_a($item, 'WC_Order_Item_Product')) continue;
		$pid = (int)$item->get_product_id();
		$vid = (int)$item->get_variation_id();
		$current = (string)$item->get_meta('_gsm_vtx_chat');
		if ($current === 'yes' || $current === 'shown') {
			foreach (gsmVtxLeafProductCats($pid) as $c) $cats[$c] = true;
			continue;
		}
		if (!empty($data['shown'][$pid]) || ($vid && !empty($data['shown'][$vid]))) {
			$kinds[$itemId] = 'shown';
		} elseif (gsmVtxProductMentioned($pid, $data)) {
			$kinds[$itemId] = 'mentioned';
		} else {
			continue;
		}
		foreach (gsmVtxLeafProductCats($pid) as $c) $cats[$c] = true;
	}
	if ($cats) {
		foreach ($order->get_items() as $itemId => $item) {
			if (!is_a($item, 'WC_Order_Item_Product') || isset($kinds[$itemId]) || $item->get_meta('_gsm_vtx_chat') !== '') continue;
			if (array_intersect_key(array_flip(gsmVtxLeafProductCats((int)$item->get_product_id())), $cats)) $kinds[$itemId] = 'similar';
		}
	}

	# write: an empty line gets its kind, a weaker mark is raised (similar -> mentioned -> shown), 'yes' is never touched
	$rank = array_flip(array_reverse(gsmVtxChatCreditKinds()));
	$marked = 0;
	foreach ($order->get_items() as $itemId => $item) {
		if (!isset($kinds[$itemId])) continue;
		$current = (string)$item->get_meta('_gsm_vtx_chat');
		if ($current !== '' && isset($rank[$current]) && $rank[$current] >= $rank[$kinds[$itemId]]) continue;
		$item->update_meta_data('_gsm_vtx_chat', $kinds[$itemId]);
		$item->save_meta_data();
		$marked++;
	}
	return $marked;
}

function gsmVtxLinkOrderToChatRow($order, $rowId) {
	global $wpdb;
	$table = $wpdb->prefix . 'gsm_vtx_sessions';
	$row = $wpdb->get_row($wpdb->prepare("SELECT id, order_ids FROM %i WHERE id = %d", $table, $rowId)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, read right before the update
	if (!$row || $order->get_meta('_gsm_vtx_session_id')) return (bool)$row;
	$ids = array_filter(array_map('intval', explode(',', (string)$row->order_ids)));
	if (!in_array($order->get_id(), $ids, true)) $ids[] = $order->get_id();
	$wpdb->update($table, ['order_ids' => implode(',', $ids)], ['id' => $row->id], ['%s'], ['%d']); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table
	$order->update_meta_data('_gsm_vtx_session_id', (int)$row->id);
	$order->save_meta_data();
	return true;
}

function gsmVtxLinkOrderToChat($order, $fingerprint = null) {
	global $wpdb;
	if (!$order || $order->get_meta('_gsm_vtx_session_id')) return;
	if ($fingerprint === null) {
		# same formula as gsmVtxGetVisitorData(), from the IP and user agent saved on the order
		$ip = filter_var($order->get_customer_ip_address(), FILTER_VALIDATE_IP) ? $order->get_customer_ip_address() : '0.0.0.0';
		$ua = $order->get_customer_user_agent() !== '' ? mb_substr(sanitize_text_field($order->get_customer_user_agent()), 0, 500) : 'Unknown';
		$fingerprint = md5($ip . $ua);
	}
	$table = $wpdb->prefix . 'gsm_vtx_sessions';
	$row = $wpdb->get_row($wpdb->prepare("SELECT id, order_ids FROM %i WHERE session_id = %s ORDER BY last_updated DESC LIMIT 1", $table, $fingerprint)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, read right before the update
	if (!$row) return;
	$ids = array_filter(array_map('intval', explode(',', (string)$row->order_ids)));
	if (!in_array($order->get_id(), $ids, true)) $ids[] = $order->get_id();
	$wpdb->update($table, ['order_ids' => implode(',', $ids)], ['id' => $row->id], ['%s'], ['%d']); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table
	$order->update_meta_data('_gsm_vtx_session_id', (int)$row->id);
	$order->save_meta_data();
}

add_filter( 'manage_edit-shop_order_columns', 'gsmVtxAddAiColumn', 20 ); // Za klasičan sistem
add_filter( 'manage_woocommerce_page_wc-orders_columns', 'gsmVtxAddAiColumn', 20 ); // Za HPOS sistem
function gsmVtxAddAiColumn( $columns ) {
	$assetsData = gsmVtxGetDefaultAssets();
	$logoSrc = $assetsData['logo']['src'];
	$logoWidth = $assetsData['logo']['width'];
	$logoHeight = $assetsData['logo']['height'];
	$logoAlt = $assetsData['logo']['alt'];
	$img = '<img src="'.esc_url($logoSrc).'" width="'.esc_attr($logoWidth).'" height="'.esc_attr($logoHeight).'" alt="'.esc_attr($logoAlt).'" class="gsm-vtx-assisted--header-icon"/>';
	# 3.1.53: the column name is a link to the "GSM assisted" orders (author 2026-11-25)
	$head = '<a class="gsm-vtx-assisted--flex" href="' . esc_url(gsmVtxOrderFilterUrl('helped')) . '" title="' . esc_attr__('Show GSM assisted orders', 'gsm-ai-vortex-chatbox') . '">GSM Vortex AI ' . $img . '</a>';
	$newColumns = array();
	foreach ( $columns as $key => $column ) {
		$newColumns[$key] = $column;
		if ( $key === 'origin' ) {
			$newColumns['gsm_vtx_assisted'] = $head;
		}
	}

	if ( ! isset( $newColumns['gsm_vtx_assisted'] ) ) {
		$newColumns['gsm_vtx_assisted'] = $head;
	}
	
	return $newColumns;
}

add_action( 'manage_shop_order_posts_custom_column', 'gsmVtxPopulateAiColumn', 20, 2 ); // Klasičan sistem
add_action( 'manage_woocommerce_page_wc-orders_custom_column', 'gsmVtxPopulateAiColumn', 20, 2 ); // HPOS sistem
function gsmVtxPopulateAiColumn( $column, $order_id ) {
	$assetsData = gsmVtxGetDefaultAssets();
	$logoSrc = $assetsData['logo']['src'];
	$logoWidth = $assetsData['logo']['width'];
	$logoHeight = $assetsData['logo']['height'];
	$logoAlt = $assetsData['logo']['alt'];
	

	if ( $column === 'gsm_vtx_assisted' ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) return;
		$isAssisted = $order->get_meta('_gsm_vtx_assisted');
		if ( $isAssisted === 'yes' ) {
			echo '<mark class="gsm-vtx-assisted--true"><img src="'.esc_url($logoSrc).'" width="'.esc_attr($logoWidth).'" height="'.esc_attr($logoHeight).'" alt="'.esc_attr($logoAlt).'" class="gsm-vtx-assisted--icon"/><span>YES</span> </mark>';
		} else {
			echo '<span class="gsm-vtx-assisted--false">—</span>';
		}
	}
}

/**
 * ORDER LIST FILTER (3.1.52, author 2026-11-25) - "GSM Vortex" select next to the WooCommerce filters (HPOS and posts):
 * helped = _gsm_vtx_assisted (any chat contact), atc = a product was added to the cart in the chat,
 * sold = an order line the chat added or showed (_gsm_vtx_chat yes | shown - the "Sold via chat" of Statistics).
 * Order ids come straight from the database for both storages (wc_get_orders meta_query is ignored without HPOS).
 */
function gsmVtxOrderFilterChoices() {
	return [
		'helped'	=> __('Helped by the chat', 'gsm-ai-vortex-chatbox'),
		'atc'		=> __('Added to cart in the chat', 'gsm-ai-vortex-chatbox'),
		'sold'		=> __('Sold via chat (product added or shown)', 'gsm-ai-vortex-chatbox'),
	];
}

function gsmVtxOrderFilterValue() {
	$value = isset($_GET['gsm_vtx_assist']) ? sanitize_key(wp_unslash($_GET['gsm_vtx_assist'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter
	return isset(gsmVtxOrderFilterChoices()[$value]) ? $value : '';
}

/** Order ids for one filter choice (HPOS or posts storage). */
function gsmVtxOrderFilterIds($choice) {
	global $wpdb;
	$hpos = class_exists('\\Automattic\\WooCommerce\\Utilities\\OrderUtil') && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	$metaTable = $hpos ? $wpdb->prefix . 'wc_orders_meta' : $wpdb->postmeta;
	$idCol = $hpos ? 'order_id' : 'post_id';
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WooCommerce order tables (HPOS / posts) have no API for these meta filters (see gsmVtxAssistedOrders)
	if ($choice === 'sold') {
		$ids = $wpdb->get_col($wpdb->prepare(
			"SELECT DISTINCT i.order_id FROM %i i
			JOIN %i m ON m.order_item_id = i.order_item_id AND m.meta_key = '_gsm_vtx_chat' AND m.meta_value IN ('yes', 'shown', 'mentioned', 'similar')",
			$wpdb->prefix . 'woocommerce_order_items', $wpdb->prefix . 'woocommerce_order_itemmeta'
		));
	} else {
		$key = $choice === 'atc' ? '_gsm_vtx_assist' : '_gsm_vtx_assisted';
		$value = $choice === 'atc' ? 'atc' : 'yes';
		$ids = $wpdb->get_col($wpdb->prepare('SELECT DISTINCT %i FROM %i WHERE meta_key = %s AND meta_value = %s', $idCol, $metaTable, $key, $value));
	}
	// phpcs:enable
	return array_map('intval', (array)$ids);
}

/** Markup of the select (echoed through wp_kses). */
function gsmVtxOrderFilterSelect() {
	$current = gsmVtxOrderFilterValue();
	$html = '<label class="screen-reader-text" for="gsm-vtx-assist-filter">' . esc_html__('Filter by GSM Vortex', 'gsm-ai-vortex-chatbox') . '</label>';
	$html .= '<select name="gsm_vtx_assist" id="gsm-vtx-assist-filter"><option value="">' . esc_html__('GSM assisted orders', 'gsm-ai-vortex-chatbox') . '</option>';
	foreach (gsmVtxOrderFilterChoices() as $value => $label) {
		$html .= '<option value="' . esc_attr($value) . '"' . selected($current, $value, false) . '>' . esc_html($label) . '</option>';
	}
	return $html . '</select>';
}

/** Orders list URL with one filter choice (HPOS or posts screen). */
function gsmVtxOrderFilterUrl($choice) {
	$hpos = class_exists('\\Automattic\\WooCommerce\\Utilities\\OrderUtil') && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	$base = $hpos ? admin_url('admin.php?page=wc-orders') : admin_url('edit.php?post_type=shop_order');
	return add_query_arg('gsm_vtx_assist', $choice, $base);
}

/** Real orders (no trash / drafts) per filter choice, for the status links. */
function gsmVtxOrderFilterCounts() {
	global $wpdb;
	$hpos = class_exists('\\Automattic\\WooCommerce\\Utilities\\OrderUtil') && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	$counts = [];
	foreach (array_keys(gsmVtxOrderFilterChoices()) as $choice) {
		$ids = gsmVtxOrderFilterIds($choice);
		if (!$ids) { $counts[$choice] = 0; continue; }
		$in = implode(',', array_fill(0, count($ids), '%d'));
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- WooCommerce order tables; $in holds only %d placeholders
		$counts[$choice] = (int)($hpos
			? $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE type = 'shop_order' AND status NOT IN ('trash', 'auto-draft', 'wc-checkout-draft') AND id IN ($in)", array_merge([$wpdb->prefix . 'wc_orders'], $ids)))
			: $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE post_type = 'shop_order' AND post_status NOT IN ('trash', 'auto-draft', 'wc-checkout-draft') AND ID IN ($in)", array_merge([$wpdb->posts], $ids))));
		// phpcs:enable
	}
	return $counts;
}

/* 3.1.53: links next to All | Processing | ... | Cancelled (author 2026-11-25) */
function gsmVtxOrderFilterViews($views) {
	$current = gsmVtxOrderFilterValue();
	if ($current !== '') $views = array_map(function ($v) { return str_replace(['class="current"', "class='current'", 'aria-current="page"'], '', $v); }, (array)$views);
	$labels = [
		'helped'	=> __('GSM assisted', 'gsm-ai-vortex-chatbox'),
		'atc'		=> __('GSM added to cart', 'gsm-ai-vortex-chatbox'),
		'sold'		=> __('GSM sold', 'gsm-ai-vortex-chatbox'),
	];
	foreach (gsmVtxOrderFilterCounts() as $choice => $count) {
		$views['gsm_vtx_' . $choice] = '<a href="' . esc_url(gsmVtxOrderFilterUrl($choice)) . '"' . ($current === $choice ? ' class="current" aria-current="page"' : '') . '>'
			. esc_html($labels[$choice]) . ' <span class="count">(' . esc_html(number_format_i18n($count)) . ')</span></a>';
	}
	return $views;
}
add_filter('views_woocommerce_page_wc-orders', 'gsmVtxOrderFilterViews'); // HPOS
add_filter('views_edit-shop_order', 'gsmVtxOrderFilterViews'); // orders stored as posts

add_action('woocommerce_order_list_table_restrict_manage_orders', function ($orderType) { // HPOS
	if ($orderType === 'shop_order') echo wp_kses(gsmVtxOrderFilterSelect(), gsmVtxAllowedHtml());
});
add_action('restrict_manage_posts', function ($postType) { // orders stored as posts
	if ($postType === 'shop_order') echo wp_kses(gsmVtxOrderFilterSelect(), gsmVtxAllowedHtml());
});

add_filter('woocommerce_shop_order_list_table_prepare_items_query_args', function ($args) { // HPOS
	$choice = gsmVtxOrderFilterValue();
	if ($choice === '') return $args;
	$ids = gsmVtxOrderFilterIds($choice);
	if (!empty($args['id'])) $ids = array_values(array_intersect($ids, array_map('intval', (array)$args['id'])));
	$args['id'] = $ids ?: [0]; // nothing matches -> empty list, never "all orders"
	return $args;
});
add_action('pre_get_posts', function ($query) { // orders stored as posts
	if (!is_admin() || !$query->is_main_query() || $query->get('post_type') !== 'shop_order') return;
	$choice = gsmVtxOrderFilterValue();
	if ($choice === '') return;
	$ids = gsmVtxOrderFilterIds($choice);
	$in = array_map('intval', (array)$query->get('post__in'));
	if ($in) $ids = array_values(array_intersect($ids, $in));
	$query->set('post__in', $ids ?: [0]);
});

# decimals as set in WooCommerce (19,99 $), but whole amounts without ",00" (2.900 rsd, not 2.900,00 rsd) - 2.73, before
# every price was forced to 0 decimals (19,99 $ showed as 20 $)
function gsmVtxPriceDecimals($amount) {
	$decimals = function_exists('wc_get_price_decimals') ? wc_get_price_decimals() : 0;
	return ($decimals > 0 && abs((float)$amount - round((float)$amount)) < 0.005) ? 0 : $decimals;
}

# "2.400 rsd" / "od 1.200 rsd" (variable products) - plain text, safe inside the [PRODUCT_IMAGE ...] tag
function gsmVtxProductPriceText($productId) {
	$product = function_exists('wc_get_product') ? wc_get_product($productId) : null;
	if (!$product) return '';
	$price = $product->is_type('variable') ? $product->get_variation_price('min', true) : wc_get_price_to_display($product);
	if ($price === '' || $price === null) return '';
	$text = html_entity_decode(wp_strip_all_tags(wc_price($price, ['decimals' => gsmVtxPriceDecimals($price)])), ENT_QUOTES, 'UTF-8');
	$text = trim(str_replace(["\xC2\xA0", '"', ']', '['], [' ', '', '', ''], $text));
	return $product->is_type('variable') && $product->get_variation_price('min') !== $product->get_variation_price('max') ? gsmVtxText('gsmVtxPriceFromText') . ' ' . $text : $text;
}

# one price as plain text ("2.900 rsd") for the product window
function gsmVtxFormatPrice($amount) {
	if ($amount === '' || $amount === null) return '';
	return trim(str_replace("\xC2\xA0", ' ', html_entity_decode(wp_strip_all_tags(wc_price($amount, ['decimals' => gsmVtxPriceDecimals($amount)])), ENT_QUOTES, 'UTF-8')));
}

/**
 * Variable product data for the chat (2.72): options per attribute (in shop order, with names), variations with
 * price / photo / stock, default choice. An empty value in a variation means "any" - the customer picks it.
 */
function gsmVtxVariationData($product) {
	$attributes = [];
	foreach ($product->get_variation_attributes() as $name => $options) {
		$options = array_map('strval', (array)$options);
		$list = [];
		if (taxonomy_exists($name)) {
			foreach (wc_get_product_terms($product->get_id(), $name, ['fields' => 'all']) as $term) {
				if (in_array($term->slug, $options, true)) $list[] = [$term->slug, html_entity_decode($term->name, ENT_QUOTES, 'UTF-8')];
			}
		} else {
			foreach ($options as $option) $list[] = [$option, html_entity_decode($option, ENT_QUOTES, 'UTF-8')];
		}
		$attributes[] = ['key' => 'attribute_' . sanitize_title($name), 'label' => html_entity_decode(wc_attribute_label($name, $product), ENT_QUOTES, 'UTF-8'), 'options' => $list];
	}
	$variations = [];
	foreach (array_slice($product->get_children(), 0, 150) as $variationId) {
		$variation = wc_get_product($variationId);
		if (!$variation || $variation->get_status() !== 'publish' || !$variation->is_purchasable()) continue;
		$variations[] = [
			'id'		=> $variation->get_id(),
			'attrs'		=> $variation->get_variation_attributes(),
			'price'		=> gsmVtxFormatPrice(wc_get_price_to_display($variation)),
			'regular'	=> $variation->is_on_sale() ? gsmVtxFormatPrice(wc_get_price_to_display($variation, ['price' => $variation->get_regular_price()])) : '',
			'inStock'	=> $variation->is_in_stock(),
			'image'		=> $variation->get_image_id() ? (string)wp_get_attachment_image_url($variation->get_image_id(), 'woocommerce_single') : '',
		];
	}
	$defaults = [];
	foreach ($product->get_default_attributes() as $name => $value) $defaults['attribute_' . sanitize_title($name)] = (string)$value;
	return ['attributes' => $attributes, 'variations' => $variations, 'defaults' => $defaults];
}

# "Boja: crvena, plava; Veličina: L, XL" - options that can be bought now (for the AI context)
function gsmVtxVariationOptionsText($product) {
	$data = gsmVtxVariationData($product);
	$parts = [];
	foreach ($data['attributes'] as $attribute) {
		$names = [];
		foreach ($attribute['options'] as $option) {
			foreach ($data['variations'] as $variation) {
				$value = $variation['attrs'][$attribute['key']] ?? '';
				if ($variation['inStock'] && ($value === '' || $value === $option[0])) { $names[] = $option[1]; break; }
			}
		}
		if ($names) $parts[] = $attribute['label'] . ': ' . implode(', ', $names);
	}
	return implode('; ', $parts);
}

# [ADD_TO_CART id="X"] of a variable product gets options="1" - the chat shows "choose an option" (opens the product window)
function gsmVtxMarkVariableAtc($text) {
	return preg_replace_callback('/\[ADD_TO_CART\s+([^\]]*?)id=["\\\\]*?(\d+)["\\\\]*([^\]]*)\]/', function ($m) {
		$product = wc_get_product((int)$m[2]);
		if (!$product || !$product->is_type('variable') || strpos($m[0], 'options=') !== false) return $m[0];
		return '[ADD_TO_CART ' . $m[1] . 'id="' . $m[2] . '"' . rtrim($m[3]) . ' options="1"]';
	}, $text);
}

/**
 * Product details for the chat (2.71) - click on a product card, photo or name opens them in the chat window
 * Public shop data only (name, price, photo, short description), bot user agents get nothing
 */
add_action('wp_ajax_gsmVtxProductInfo', 'gsmVtxProductInfo');
add_action('wp_ajax_nopriv_gsmVtxProductInfo', 'gsmVtxProductInfo');
function gsmVtxProductInfo() {
	if (gsmVtxIsBotUserAgent(sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'] ?? ''))) && !current_user_can('manage_options')) wp_send_json_error();
	# Public read-only product data (same as the product page), no nonce: pages are cached
	$product = function_exists('wc_get_product') ? wc_get_product(absint(wp_unslash($_POST['id'] ?? 0))) : null; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- public read-only product data
	# 3.1.44 (wp.org review): password protected products stay closed, like their product page
	if (!$product || $product->get_status() !== 'publish' || !$product->is_visible() || post_password_required($product->get_id())) wp_send_json_error();

	$image = wp_get_attachment_image_url($product->get_image_id(), 'woocommerce_single') ?: wp_get_attachment_image_url($product->get_image_id(), 'large');
	$short = $product->get_short_description() ?: $product->get_description();
	# 3.1.44: entities (&mdash; &nbsp; ...) decoded BEFORE the 220-char cut - the chat shows the text as text, so "&mdas…" appeared
	$short = trim(preg_replace('/\s+/u', ' ', html_entity_decode(wp_strip_all_tags(strip_shortcodes($short)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
	# a few useful details without crowding the card: main category + up to 3 visible attributes (Brend, Težina...)
	$category = $categoryUrl = '';
	$terms = get_the_terms($product->get_id(), 'product_cat');
	if ($terms && !is_wp_error($terms)) {
		$category = html_entity_decode($terms[0]->name, ENT_QUOTES, 'UTF-8');
		$link = get_term_link($terms[0]);
		if (!is_wp_error($link)) $categoryUrl = $link;
	}
	$isVariable = $product->is_type('variable');
	$details = [];
	foreach ($product->get_attributes() as $attribute) {
		# variation attributes (size, color) are chosen in the window - not repeated as details
		if (count($details) >= 3 || !$attribute->get_visible() || ($isVariable && $attribute->get_variation())) continue;
		$values = $attribute->is_taxonomy()
			? wp_list_pluck((array)wc_get_product_terms($product->get_id(), $attribute->get_name(), ['fields' => 'all']), 'name')
			: $attribute->get_options();
		$values = array_filter(array_map('trim', (array)$values));
		if (!$values) continue;
		$details[] = [html_entity_decode(wc_attribute_label($attribute->get_name(), $product), ENT_QUOTES, 'UTF-8'), html_entity_decode(implode(', ', array_slice($values, 0, 3)), ENT_QUOTES, 'UTF-8')];
	}
	$regular = $product->is_on_sale() && !$product->is_type('variable')
		? gsmVtxFormatPrice(wc_get_price_to_display($product, ['price' => $product->get_regular_price()]))
		: '';
	wp_send_json_success([
		'id'			=> $product->get_id(),
		'name'			=> html_entity_decode($product->get_name(), ENT_QUOTES, 'UTF-8'),
		'price'			=> gsmVtxProductPriceText($product->get_id()),
		'regular'		=> str_replace("\xC2\xA0", ' ', $regular),
		'image'			=> $image ?: '',
		'text'			=> mb_strimwidth($short, 0, 220, '…'),
		'category'		=> $category,
		'categoryUrl'	=> $categoryUrl,
		'inStock'		=> $product->is_in_stock(),
		'details'		=> $details,
		'sale'			=> $product->is_on_sale(),
		'url'			=> $product->get_permalink(),
		'purchasable'	=> $product->is_purchasable() && $product->is_in_stock() && ($product->is_type('simple') || $isVariable),
		'variable'		=> $isVariable ? gsmVtxVariationData($product) : null,
	]);
}
