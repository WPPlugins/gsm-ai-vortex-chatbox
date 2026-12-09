<?php
/**
 * GSM Vortex - Feature "Chat knows the page" (2.75), off by default
 * - the chat sends with every message WHICH page the visitor is on (type + ID, never text from the page); the server
 *   reads that page itself and tells the AI: product (first in DATABASE, "this" / "ovo" = it), category (its products
 *   first), page / post (its text - "what does it say here about delivery?"), home, shop, cart, checkout, account, search
 * - optional teaser on product pages after N seconds: "Have a question about this product?" (once per product per tab session)
 * - the page is saved with the question in the conversation log - Statistics > View Chat shows where it was asked
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

function gsmVtxPageContextEnabled() {
	return get_option('gsmVtxPageContext', '0') === '1';
}

add_action('admin_init', 'gsmVtxPageContextRegisterSettings');
function gsmVtxPageContextRegisterSettings() {
	$flag = ['default' => '0', 'sanitize_callback' => function($v) { return $v ? '1' : '0'; }];
	register_setting('gsmVtxSettingsGroup', 'gsmVtxPageContext', $flag);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxPageTeaser', $flag);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxPageTeaserDelay', ['default' => 40, 'sanitize_callback' => 'gsmVtxPageTeaserDelay']);
	register_setting('gsmVtxSettingsGroup', 'gsmVtxPageTeaserTrigger', ['default' => 'time', 'sanitize_callback' => function ($v) { return in_array($v, ['time', 'scroll', 'both'], true) ? $v : 'time'; }]);
}

# when the product teaser shows (2.77, author): after the time / at scroll to the description / whichever comes first
function gsmVtxPageTeaserTrigger() {
	$trigger = get_option('gsmVtxPageTeaserTrigger', 'time');
	return in_array($trigger, ['time', 'scroll', 'both'], true) ? $trigger : 'time';
}

# seconds on the product page before the teaser, 10 - 300 (default 40)
function gsmVtxPageTeaserDelay($value = null) {
	$seconds = (int)($value ?? get_option('gsmVtxPageTeaserDelay', 40));
	return $seconds ? max(10, min(300, $seconds)) : 40;
}

# the page being rendered: ['t' => type, 'id' => post / term ID, 'q' => search words]
function gsmVtxCurrentPageRef() {
	$isWoo = function_exists('is_shop');
	if (is_front_page()) return ['t' => 'home'];
	if ($isWoo && is_shop()) return ['t' => 'shop'];
	if ($isWoo && is_cart()) return ['t' => 'cart'];
	if ($isWoo && is_checkout()) return ['t' => 'checkout'];
	if ($isWoo && is_account_page()) return ['t' => 'account'];
	if (is_search()) return ['t' => 'search', 'q' => mb_substr(get_search_query(false), 0, 100)];
	if (is_singular()) return ['t' => 'post', 'id' => (int)get_queried_object_id()];
	if (is_category() || is_tag() || is_tax()) return ['t' => 'term', 'id' => (int)get_queried_object_id()];
	return ['t' => 'other'];
}

/**
 * window.gsmVtxChat additions on the store page (only when the feature is on). Page cache is per URL, so the page in a
 * cached page is always the right one.
 */
function gsmVtxPageContextConfig() {
	if (!gsmVtxPageContextEnabled()) return [];
	$config = ['page' => gsmVtxCurrentPageRef()];
	if ($config['page']['t'] === 'post' && get_post_type($config['page']['id']) === 'product') {
		$config['pageProduct'] = $config['page']['id'];
		if (get_option('gsmVtxPageTeaser', '0') === '1') {
			$config['pageTeaser'] = ['ms' => gsmVtxPageTeaserDelay() * 1000, 'text' => gsmVtxText('gsmVtxPageTeaserText'), 'trigger' => gsmVtxPageTeaserTrigger()];
		}
	}
	return $config;
}

/**
 * The page the visitor is on, checked and read by the server. The browser sends only a type and an ID (anyone could send
 * anything): only published, public, not password protected posts / public terms are used - the worst case is a public
 * page in the context. Returns null or [
 *   'ref' => [t, id, q] (saved in the log), 'name', 'url', 'product' => WC_Product|null,
 *   'pin' => product / page IDs first in DATABASE, 'text' => instruction for the AI
 * ]
 */
function gsmVtxCurrentPage() {
	// Called from the public chat handler (no nonce by design - cached pages; gated by the chat token). gsmVtxResolvePage()
	// reads only the type / id / query and checks them against published public content.
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- see above
	if (!gsmVtxPageContextEnabled() || !isset($_POST['vtx_page']) || !is_array($_POST['vtx_page'])) return null;
	// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- see above, validated in gsmVtxResolvePage()
	return gsmVtxResolvePage(wp_unslash($_POST['vtx_page']));
}

# [t, id, q] -> the page as above (also for the log in Statistics, where the feature may be off by now)
function gsmVtxResolvePage($ref) {
	$type = sanitize_key($ref['t'] ?? '');
	$id = absint($ref['id'] ?? 0);
	$page = ['ref' => ['t' => $type], 'name' => '', 'url' => '', 'product' => null, 'pin' => [], 'text' => ''];

	if ($type === 'post') {
		$post = $id ? get_post($id) : null;
		if (!$post || $post->post_status !== 'publish' || $post->post_password !== '' || !is_post_type_viewable($post->post_type)) return null;
		$page['ref']['id'] = $post->ID;
		$page['name'] = wp_strip_all_tags($post->post_title); // as written - get_the_title would turn "-" into "–" 
		$page['url'] = get_permalink($post);
		if ($post->post_type === 'product') {
			$page['product'] = function_exists('wc_get_product') ? wc_get_product($post->ID) : null;
			if (!$page['product']) return null;
			$page['pin'] = [$post->ID];
			$page['text'] = 'the page of the product "' . $page['name'] . '" (id ' . $post->ID . ', ' . $page['url'] . '). It is the first product in DATABASE.'
				. ' When the customer says "this", "this one", "it" (in any language, e.g. "ovo", "ovaj") or asks without naming a product,'
				. ' they mean this product - answer about it directly, without asking which product.';
		} else {
			# a page / post: its text, so "what does it say here about delivery?" is answered from the page itself
			$words = max(400, (int)get_option('gsmVtxContextTrim', 50));
			$content = wp_trim_words(sanitize_text_field(gsmVtxPostPlainText($post)), $words); // 2.79: page-builder text kept
			$page['pin'] = [$post->ID];
			$page['text'] = 'the page "' . $page['name'] . '" (' . $page['url'] . ').'
				. ($content !== '' ? ' Text of this page: """' . $content . '""". Questions about "this page" or about something written on it are answered from this text.' : '');
		}
	} elseif ($type === 'term') {
		$term = $id ? get_term($id) : null;
		$taxonomy = ($term && !is_wp_error($term)) ? get_taxonomy($term->taxonomy) : null;
		if (!$taxonomy || !$taxonomy->public) return null;
		$link = get_term_link($term);
		if (is_wp_error($link)) return null;
		$page['ref']['id'] = $term->term_id;
		$page['name'] = html_entity_decode(wp_strip_all_tags($term->name), ENT_QUOTES, 'UTF-8'); // WP stores "&amp;" in term names
		$page['url'] = $link;
		$isProductTerm = in_array($term->taxonomy, get_object_taxonomies('product'), true);
		if ($isProductTerm) {
			# best sellers of the category in stock - first in DATABASE, so "what do you have here?" lists them
			$page['pin'] = gsmVtxGetPosts([
				'post_type' => 'product', 'post_status' => 'publish', 'posts_per_page' => 8, 'fields' => 'ids', 'no_found_rows' => true,
				// phpcs:disable WordPress.DB.SlowDBQuery -- 8 IDs of one category, only when the chat asks about that category page
				'tax_query' => [['taxonomy' => $term->taxonomy, 'field' => 'term_id', 'terms' => $term->term_id, 'include_children' => true]],
				'meta_query' => [['key' => '_stock_status', 'value' => 'instock']],
				'meta_key' => 'total_sales', 'orderby' => 'meta_value_num', 'order' => 'DESC',
				// phpcs:enable
			]);
		} else {
			# 3.1.55 category / tag / custom taxonomy of posts (non-shop sites): its newest items first in DATABASE
			$page['pin'] = gsmVtxGetPosts([
				'post_type' => array_values(array_diff((array)$taxonomy->object_type, ['attachment'])), 'post_status' => 'publish',
				'posts_per_page' => 8, 'fields' => 'ids', 'no_found_rows' => true, 'orderby' => 'date', 'order' => 'DESC',
				'tax_query' => [['taxonomy' => $term->taxonomy, 'field' => 'term_id', 'terms' => $term->term_id, 'include_children' => true]], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- 8 IDs of one term, only when the chat asks on that term page
			]);
		}
		$description = wp_trim_words(sanitize_text_field($term->description), 120);
		$page['text'] = 'the ' . strtolower($taxonomy->labels->singular_name) . ' page "' . $page['name'] . '" (' . $page['url'] . ').'
			. ($description !== '' ? ' Its description: """' . $description . '""".' : '')
			. ($page['pin'] ? ($isProductTerm ? ' Its best-selling products in stock are first in DATABASE' : ' Its newest items are first in DATABASE') . '; "here" / "these" (e.g. "ovde", "ovo") mean this ' . strtolower($taxonomy->labels->singular_name) . '.' : '');
	} else {
		# the shop's own page titles (as on the site), otherwise translated names
		$wcTitle = function ($key) { $id = function_exists('wc_get_page_id') ? (int)wc_get_page_id($key) : 0; return $id > 0 ? (string)get_post_field('post_title', $id) : ''; };
		$special = [
			'home'		=> [_x('Home page', 'page name', 'gsm-ai-vortex-chatbox'), home_url('/'), 'the home page of the site'],
			'shop'		=> [$wcTitle('shop') ?: _x('Shop', 'page name', 'gsm-ai-vortex-chatbox'), function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : '', 'the main shop page (all products)'],
			'cart'		=> [$wcTitle('cart') ?: _x('Cart', 'page name', 'gsm-ai-vortex-chatbox'), function_exists('wc_get_cart_url') ? wc_get_cart_url() : '', 'the cart page. What is in the cart is in DATABASE (current_cart_content) when it is not empty'],
			'checkout'	=> [$wcTitle('checkout') ?: _x('Checkout', 'page name', 'gsm-ai-vortex-chatbox'), function_exists('wc_get_checkout_url') ? wc_get_checkout_url() : '', 'the checkout page - the customer is placing the order now; help briefly, do not send them away'],
			'account'	=> [$wcTitle('myaccount') ?: _x('My account', 'page name', 'gsm-ai-vortex-chatbox'), function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : '', 'their account page (orders, addresses)'],
			'search'	=> [_x('Search results', 'page name', 'gsm-ai-vortex-chatbox'), '', 'the search results page'],
		];
		if (!isset($special[$type])) return null;
		[$page['name'], $page['url'], $text] = $special[$type];
		if ($type === 'search') {
			$query = mb_substr(sanitize_text_field($ref['q'] ?? ''), 0, 100);
			if ($query !== '') { $page['ref']['q'] = $query; $page['name'] .= ': ' . $query; $text .= ' for "' . $query . '"'; }
		}
		$page['text'] = $text . ($page['url'] ? ' (' . $page['url'] . ')' : '') . '.';
	}
	$page['pin'] = array_map('intval', $page['pin']);
	return $page;
}

# line above the question in Statistics > View Chat: "Asked on: <page>"; 'p' = product ID of the first 2.75 builds
function gsmVtxChatLogPageLine($message) {
	$ref = $message['pg'] ?? (!empty($message['p']) ? ['t' => 'post', 'id' => (int)$message['p']] : null);
	if (!is_array($ref) || empty($ref['t'])) return '';
	# same name / link the AI got; a page deleted or unpublished since then - its type / ID only
	$page = gsmVtxResolvePage($ref);
	$name = $page ? $page['name'] : $ref['t'] . (!empty($ref['id']) ? ' #' . (int)$ref['id'] : '');
	$url = $page ? $page['url'] : '';
	$label = $url ? '<a href="' . esc_url($url) . '" target="_blank" rel="noopener">' . esc_html($name) . '</a>' : esc_html($name);
	return '<div class="gsm-vtx-msg-page"><span class="dashicons dashicons-location" aria-hidden="true"></span>' . esc_html__('Asked on:', 'gsm-ai-vortex-chatbox') . ' ' . $label . '</div>';
}
