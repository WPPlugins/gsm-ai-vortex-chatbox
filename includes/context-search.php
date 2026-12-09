<?php
/**
 * GSM Vortex - Product / content search and the DATABASE context for the AI, context cache
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

function gsmVtxFlattenMeta($data) {
	$output = '';
	if (!is_array($data)) return (string)$data;
	foreach ($data as $key => $value) {
		if (is_array($value)) {
			$output .= " [" . $key . "]: " . gsmVtxFlattenMeta($value) . " ";
		} else if (!empty($value) && is_string($value)) {
			$output .= $key . ": " . $value . ". ";
		}
	}
	return $output;
}

/**
 * Context cache invalidation - bump generation number, all old cache keys become unused
 */
function gsmVtxBumpContextCache() {
	update_option('gsmVtxContextCacheGen', (int)get_option('gsmVtxContextCacheGen', 0) + 1, false);
}
add_action('save_post', function($postId, $post) {
	if (wp_is_post_revision($postId) || wp_is_post_autosave($postId)) return;
	if (!in_array($post->post_type, ['product', 'product_variation', 'post', 'page', 'attachment'], true)) return;
	gsmVtxBumpContextCache();
}, 10, 2);
add_action('deleted_post', 'gsmVtxBumpContextCache');
add_action('woocommerce_product_set_stock', 'gsmVtxBumpContextCache');
add_action('woocommerce_variation_set_stock', 'gsmVtxBumpContextCache');
add_action('woocommerce_product_set_stock_status', 'gsmVtxBumpContextCache');
add_action('woocommerce_variation_set_stock_status', 'gsmVtxBumpContextCache');
add_action('update_option_gsmVtxSelectedRoutes', 'gsmVtxBumpContextCache');

/**
 * Product categories, brands and attributes named in the question ("vino iz Čilea" -> category/attribute "Čile")
 * - only product_cat, product_brand and attributes (pa_*) - product tags are SEO words ("beograd", "dostava") on many products
 * - keyword matches start of term name or of a word in it ("rukavic" -> "Boks rukavice"), slug without accents
 *   and with č/ć <-> ch variants ("chile" / "čile" / "cile")
 * - keyword matching more than 5 terms is too general ("oprem") and is ignored
 * Returns [keyword => [taxonomy => [term_id, ...]]]
 */
function gsmVtxMatchProductTerms($keywords) {
	global $wpdb;
	if (empty($keywords) || !taxonomy_exists('product_cat')) return [];
	$taxonomies = ['product_cat', 'product_brand'];
	if (function_exists('wc_get_attribute_taxonomy_names')) $taxonomies = array_merge($taxonomies, wc_get_attribute_taxonomy_names());
	$taxonomies = array_values(array_filter($taxonomies, 'taxonomy_exists'));
	$taxIn = implode(',', array_fill(0, count($taxonomies), '%s'));

	$matches = [];
	foreach ($keywords as $word) {
		if (mb_strlen($word) < 3 || preg_match('/^\d+$/', $word)) continue;
		# name: DB collation ignores č/ć/š/ž ("cizme" = "Čizme"); slug: spelling variants ("chile", "cile", "sorc" from "shorc")
		$names = array_values(array_filter(array_unique([$word, gsmVtxDigraphVariant($word)]), 'strlen')); // never an empty pattern (LIKE '%')
		$where = []; $args = [];
		foreach ($names as $nv) { $where[] = 't.name LIKE %s'; $where[] = 't.name LIKE %s'; $args[] = $wpdb->esc_like($nv) . '%'; $args[] = '% ' . $wpdb->esc_like($nv) . '%'; }
		foreach (gsmVtxSpellingVariants($word) as $sv) { $where[] = 't.slug LIKE %s'; $where[] = 't.slug LIKE %s'; $args[] = $wpdb->esc_like($sv) . '%'; $args[] = '%-' . $wpdb->esc_like($sv) . '%'; }
		// $taxIn and $where hold only %s placeholders (values go through prepare); core tables, a few rows per question
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = $wpdb->get_results($wpdb->prepare(
			"SELECT tt.term_id, tt.taxonomy FROM {$wpdb->term_taxonomy} tt JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
			 WHERE tt.taxonomy IN ($taxIn) AND tt.count > 0 AND (" . implode(' OR ', $where) . ") LIMIT 6",
			array_merge($taxonomies, $args)
		));
		// phpcs:enable
		# 2.85: nothing for a short form ("crne" - too short for the stem) -> once more without the last vowel ("crn" -> Crna)
		if (empty($rows) && mb_strlen($word) >= 4 && preg_match('/[aeiou]$/u', $word)) {
			$rows = gsmVtxMatchProductTerms([mb_substr($word, 0, -1)]);
			foreach ($rows as $byTax) $matches[$word] = $byTax;
			continue;
		}
		# 3.1.34: on a multilingual site only the terms of the page language (the same category exists once per language)
		if (!empty($rows) && !is_array(reset($rows))) $rows = array_values(array_filter($rows, function ($r) { return gsmVtxInLang($r->term_id, $r->taxonomy); }));
		if (empty($rows) || count($rows) > 5) continue;
		foreach ($rows as $r) $matches[$word][$r->taxonomy][] = (int)$r->term_id;
	}
	return $matches;
}

/**
 * tax_query: product must be in a matched term of EVERY keyword group ("vino" AND "Čile")
 */
function gsmVtxTermsTaxQuery($termMatches) {
	$query = ['relation' => 'AND'];
	foreach ($termMatches as $byTax) {
		$group = ['relation' => 'OR'];
		foreach ($byTax as $tax => $ids) $group[] = ['taxonomy' => $tax, 'field' => 'term_id', 'terms' => $ids, 'include_children' => true];
		$query[] = $group;
	}
	return $query;
}

/**
 * Search posts by keywords, best first
 * - Relevanssi: one query with all keywords (Relevanssi ranks across all words, rare words count more)
 * - without Relevanssi: one WP search per keyword, posts found by more keywords rank higher
 */
/**
 * Post type behind a selected REST route (3.1.55): /wc/v3/products -> product, /wp/v2/<rest base> -> the public post
 * type with that base (posts, pages, media = attachment, custom post types); '' = not content the chat can search.
 */
function gsmVtxRoutePostType($route) {
	static $byBase = null, $typeCount = 0;
	$route = '/' . trim((string)$route, '/');
	if ($route === '/wc/v3/products') return post_type_exists('product') ? 'product' : '';
	if (!preg_match('~^/wp/v2/([a-z0-9_-]+)$~', $route, $m)) return '';
	# built again when a post type was registered after the first call (late register_post_type)
	if ($byBase === null || $typeCount !== count($GLOBALS['wp_post_types'])) {
		$typeCount = count($GLOBALS['wp_post_types']);
		$byBase = [];
		foreach (get_post_types([], 'objects') as $type) {
			if ($type->name === 'attachment' ? !$type->show_in_rest : !$type->public) continue;
			# a public type without a REST route (show_in_rest off) is found by its name - see gsmVtxNoRestRoutes()
			$byBase[$type->show_in_rest ? ($type->rest_base ?: $type->name) : $type->name] = $type->name;
		}
	}
	return $byBase[$m[1]] ?? '';
}

/**
 * Public post types WITHOUT a REST route (registered with show_in_rest off - common in older custom themes, e.g. Nelt
 * "articles"). The chat searches them directly in the database (WP_Query), so they get a route-like key /wp/v2/<type>
 * in the route list and can be selected like any other content (3.1.55).
 */
function gsmVtxNoRestRoutes() {
	$routes = [];
	foreach (get_post_types(['public' => true, 'show_in_rest' => false]) as $type) {
		if ($type !== 'attachment') $routes[] = '/wp/v2/' . $type;
	}
	return $routes;
}

/** Every route key the settings can list and save: the site's REST routes + gsmVtxNoRestRoutes(). */
function gsmVtxAllRouteKeys() {
	return array_values(array_unique(array_merge(array_keys(rest_get_server()->get_routes()), gsmVtxNoRestRoutes())));
}

/** Status of searchable items: media files are "inherit" (3.1.55), everything else published. */
function gsmVtxSearchStatus($postType) {
	return $postType === 'attachment' ? 'inherit' : 'publish';
}

/**
 * Media files (3.1.55): found by title, caption, description, ALT text and FILE NAME (e.g. "katalog-2026.pdf"), one
 * ranked list per word - not through Relevanssi, which does not index alt texts and file names.
 */
function gsmVtxSearchMedia($keywords, $limit, $extraArgs = []) {
	global $wpdb;
	$lists = [];
	foreach ($keywords as $word) {
		$like = '%' . $wpdb->esc_like((string)$word) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- alt text + file name are post meta, WP_Query search cannot match them; live chat search, not cached
		$ids = $wpdb->get_col($wpdb->prepare(
			"SELECT p.ID FROM %i p LEFT JOIN %i m ON m.post_id = p.ID AND m.meta_key IN ('_wp_attachment_image_alt', '_wp_attached_file')
			WHERE p.post_type = 'attachment' AND p.post_status = 'inherit'
			AND (p.post_title LIKE %s OR p.post_excerpt LIKE %s OR p.post_content LIKE %s OR m.meta_value LIKE %s)
			GROUP BY p.ID ORDER BY MAX(p.post_title LIKE %s) DESC, MAX(p.post_date) DESC LIMIT %d",
			$wpdb->posts, $wpdb->postmeta, $like, $like, $like, $like, $like, (int)$limit
		));
		if (!$ids) continue;
		$lists[] = gsmVtxGetPosts(array_merge($extraArgs, ['post_type' => 'attachment', 'post_status' => 'inherit', 'post__in' => array_map('intval', $ids), 'orderby' => 'post__in', 'posts_per_page' => (int)$limit]));
	}
	return array_slice(gsmVtxFuseRankings($lists), 0, $limit);
}

function gsmVtxSearchPosts($postType, $keywords, $limit, $extraArgs = []) {
	if (empty($keywords)) return [];
	if ($postType === 'attachment') return gsmVtxSearchMedia($keywords, $limit, array_diff_key($extraArgs, array_flip(['orderby', 'order', 'relevanssi'])));
	$base = array_merge([
		'post_type'		=> $postType,
		'post_status'	=> gsmVtxSearchStatus($postType),
		'relevanssi'	 => true,
		'orderby'		=> 'relevance', // gsmVtxGetPosts() default is 'date' - Relevanssi would sort found products by date, not by relevance
		'order'			=> 'DESC',
	], $extraArgs);

	if (function_exists('relevanssi_do_query')) {
		# Relevanssi does not apply nested tax_query (AND of OR groups) reliably - filter with a normal WP query first
		# and give Relevanssi only the allowed IDs (post__in works in Relevanssi)
		if (!empty($base['tax_query']) || !empty($base['meta_query'])) {
			$filterArgs = ['post_type' => $postType, 'post_status' => gsmVtxSearchStatus($postType), 'posts_per_page' => 2000, 'fields' => 'ids', 'no_found_rows' => true];
			foreach (['tax_query', 'meta_query'] as $key) { if (!empty($base[$key])) $filterArgs[$key] = $base[$key]; }
			$allowedIds = gsmVtxGetPosts($filterArgs);
			if (empty($allowedIds)) return [];
			unset($base['tax_query'], $base['meta_query']);
			$base['post__in'] = $allowedIds;
		}
		return gsmVtxGetPosts(array_merge($base, ['posts_per_page' => $limit, 's' => implode(' ', $keywords)]));
	}

	$lists = [];
	foreach ($keywords as $word) {
		$lists[] = gsmVtxGetPosts(array_merge($base, ['posts_per_page' => $limit, 's' => $word]));
	}
	return array_slice(gsmVtxFuseRankings($lists), 0, $limit);
}

/**
 * Merge ranked lists (reciprocal rank fusion): post high in one list stays high, post found in more lists goes up
 */
function gsmVtxFuseRankings($lists, $weights = []) {
	$scores = []; $posts = [];
	foreach ($lists as $i => $list) {
		$w = isset($weights[$i]) ? $weights[$i] : 1;
		foreach (array_values((array)$list) as $rank => $p) {
			$scores[$p->ID] = ($scores[$p->ID] ?? 0) + $w / (10 + $rank);
			$posts[$p->ID] = $p;
		}
	}
	arsort($scores);
	$out = [];
	foreach (array_keys($scores) as $id) $out[] = $posts[$id];
	return $out;
}

function gsmVtxGetContextData($searchTerm = '', $pinnedIds = [], $context = []) {
	// Fetch selected API routes from options
	$routes = get_option('gsmVtxSelectedRoutes', []);
	if (empty($routes)) return "No data.";

	// Define limits and sanitize the search term
	$contextLimit = (int)get_option('gsmVtxContextLimit', 40);
	$contextTrim	= (int)get_option('gsmVtxContextTrim', 50);
	$searchTerm	 = sanitize_text_field($searchTerm); // already unslashed in gsmVtxHandleChat
	// Remove punctuation so "vijača?" or "rukavice," are searched as clean words
	$searchTerm	 = trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\p{L}\p{N}\s\-]+/u', ' ', $searchTerm)));
	// Products already mentioned in the conversation - always included with their real IDs
	$pinnedIds	 = array_values(array_unique(array_filter(array_map('intval', (array)$pinnedIds))));
	// Previous user messages (topic of the conversation) and price range from the question
	$prevTerm	 = isset($context['prev_term']) ? trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\p{L}\p{N}\s\-]+/u', ' ', sanitize_text_field($context['prev_term'])))) : '';
	$price		 = (isset($context['price']) && is_array($context['price'])) ? $context['price'] : null;
	$sortByPrice = (isset($context['sort']) && in_array($context['sort'], ['asc', 'desc'], true)) ? $context['sort'] : null;
	$currency	 = function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : 'RSD';

	$groupedContext = [];

	foreach ($routes as $route) {
		$postType = '';
		# 2.84: WooCommerce turned off - its routes stay selected in the settings, but products without a shop are not offered
		if (strpos($route, '/wc/') !== false && !class_exists('WooCommerce')) continue;

		// --- 1. SHOPPING CART LOGIC ---
		// Check if the route is related to cart or orders to provide real-time cart data
		if (strpos($route, '/orders') !== false || strpos($route, '/cart') !== false) {
			if (function_exists('WC') && WC()->cart) {
				$cart_items = WC()->cart->get_cart();
				if (!empty($cart_items)) {
					$groupedContext['current_cart_content'] = [];
					foreach ($cart_items as $cart_item_key => $cart_item) {
						$_product = apply_filters('woocommerce_cart_item_product', $cart_item['data'], $cart_item, $cart_item_key);
						if ($_product && $_product->exists() && $cart_item['quantity'] > 0) {
							$groupedContext['current_cart_content'][] = [
								'name'		 => $_product->get_name(),
								'quantity'	 => $cart_item['quantity'],
								'price'		=> wp_strip_all_tags(WC()->cart->get_product_price($_product)),
								'line_total' => wp_strip_all_tags(WC()->cart->get_product_subtotal($_product, $cart_item['quantity'])),
							];
						}
					}
					$groupedContext['cart_totals'] = [
						'total' => wp_strip_all_tags(WC()->cart->get_cart_total()),
						'currency' => get_woocommerce_currency()
					];
				}
			}
			continue; // Skip the rest of the loop for technical/cart routes
		}

		// --- 2. POST TYPE MAPPING ---
		// 3.1.55: every public post type of the site by its REST route (custom post types of non-shop sites were
		// selectable but never searched - only posts, pages, media and products were mapped)
		$postType = gsmVtxRoutePostType($route);
		if ($postType === '') continue;

		// Clean the key for JSON output
		$cleanKey = trim(str_replace(['/wp-json', '/wp/v2/', '/wc/v3/'], '', $route), '/');

		// --- CACHE: same question + same settings => no DB queries for 10 min ---
		// Only with persistent object cache (Redis/Memcached) - without it, transients are DB writes and chat questions are mostly unique
		// Generation number is bumped on product/post save and stock change, so prices/stock are never stale
		$useCache = wp_using_ext_object_cache();
		$cacheKey = 'ctx_' . md5(implode('|', [
			(int)get_option('gsmVtxContextCacheGen', 0),
			$postType,
			mb_strtolower($searchTerm),
			$contextLimit,
			$contextTrim,
			implode(',', $pinnedIds),
			mb_strtolower($prevTerm),
			$price ? $price['min'] . '-' . $price['max'] : '',
			(string)$sortByPrice,
			gsmVtxLangCode() // 3.1.34: one cache per language on a multilingual site
		]));
		$cachedItems = $useCache ? wp_cache_get($cacheKey, 'gsm_vtx') : false;
		if (is_array($cachedItems)) {
			if (!empty($cachedItems)) $groupedContext[$cleanKey] = $cachedItems;
			continue;
		}

		// --- 3. SEARCH LOGIC ---
		// 3 ranked lists merged into one order:
		//  - current question (new topic: "da li imate joya" after "zidni fokuser" -> Joya products first)
		//  - current + previous questions (follow-up: "a crne?" after "rukavice za boks" -> black boxing gloves)
		//  - price range from the question ("do 3000 din", "oko 2900") - products in range first
		$posts = [];
		# 2.85: words from the AI (any language -> site language, follow-ups already resolved): exact words first, then
		# together with the broader ones; without them (AI did not answer) the visitor's own words as before
		# the AI answered with empty lists = nothing on the site to search for (off-topic, or only about the page) - no
		# search with the question's own words then (they found junk: Hungarian words -> random products)
		$aiAnswered = isset($context['ai']) && is_array($context['ai']);
		$aiWords = ($aiAnswered && !empty($context['ai']['terms'])) ? $context['ai'] : null;
		if ($aiAnswered && !$aiWords) { $searchTerm = ''; $prevTerm = ''; }
		$prevKeywords = $aiWords ? gsmVtxAiSearchKeywords($aiWords['broader'], 8) : ($prevTerm !== '' ? gsmVtxSearchKeywords($prevTerm, 8) : []);
		if (!empty($searchTerm) || !empty($prevKeywords) || ($price && $postType === 'product')) {
			// Max 8 keywords, stemmed
			$keywords = $aiWords ? gsmVtxAiSearchKeywords($aiWords['terms'], 8) : (!empty($searchTerm) ? gsmVtxSearchKeywords($searchTerm, 8) : []);
			// Only stop words (e.g. "da li imate?") - fallback to the full search term
			if (empty($keywords) && !empty($searchTerm) && empty($prevKeywords) && !$price) $keywords = [mb_strtolower($searchTerm)];

			$topicKeywords = array_slice(array_values(array_unique(array_merge($keywords, $prevKeywords))), 0, 8);

			$lists = []; $weights = [];
			$broaderFound = [];
			if ($aiWords) {
				# 2.85 (author): the exact words rank alone; the broader ones are added after them (see below)
				if (!empty($keywords)) { $lists[] = gsmVtxSearchPosts($postType, $keywords, $contextLimit); $weights[] = 1; }
				if (!empty($prevKeywords)) $broaderFound = gsmVtxSearchPosts($postType, $prevKeywords, $contextLimit);
			} else {
				if (!empty($keywords)) { $lists[] = gsmVtxSearchPosts($postType, $keywords, $contextLimit); $weights[] = 1; }
				if (!empty($prevKeywords) && $topicKeywords !== $keywords) { $lists[] = gsmVtxSearchPosts($postType, $topicKeywords, $contextLimit); $weights[] = 1; }
			}

			// Categories / brands / attributes named in the question ("vino iz Čilea", "crvene rukavice", "Joya fokuseri")
			// 2+ named (category AND country/brand/color), or a brand / attribute (color, country, size) -> exactly what
			// was asked, these products go first; 1 category only -> without Relevanssi one more ranked list (WP search
			// does not see categories), with Relevanssi nothing (category names are in its index)
			// phpcs:disable WordPress.DB.SlowDBQuery -- product search for one chat question: category / brand / price filters are the point, small result sets
			$termFound = []; $termTaxQuery = null; $forceList = false;
			if ($postType === 'product') {
				$termMatches = gsmVtxMatchProductTerms($keywords);
				# follow-up: "a iz Argentine?" after "crno vino" - combine with category from previous questions
				if (count($termMatches) === 1 && !empty($prevKeywords)) {
					$prevMatches = array_diff_key(gsmVtxMatchProductTerms($prevKeywords), $termMatches);
					if (!empty($prevMatches)) {
						$combined = $termMatches + $prevMatches;
						$check = gsmVtxGetPosts(['post_type' => 'product', 'post_status' => 'publish', 'posts_per_page' => 1, 'fields' => 'ids', 'tax_query' => gsmVtxTermsTaxQuery($combined)]);
						if (!empty($check)) $termMatches = $combined;
					}
				}
				if (!empty($termMatches)) {
					$termTaxQuery = gsmVtxTermsTaxQuery($termMatches);
					# no product is in all named terms ("tegovi" category AND "Čile"): the most specific term (fewest products)
					# as filter, its other words searched in text ("Tegovi za ruke..." in Čile); nothing found - any of the terms
					if (count($termMatches) > 1) {
						$any = gsmVtxGetPosts(['post_type' => 'product', 'post_status' => 'publish', 'posts_per_page' => 1, 'fields' => 'ids', 'tax_query' => $termTaxQuery]);
						if (empty($any)) {
							$groupSize = [];
							foreach ($termMatches as $word => $byTax) {
								$groupSize[$word] = 0;
								foreach ($byTax as $ids) foreach ($ids as $id) { $term = get_term($id); $groupSize[$word] += ($term && !is_wp_error($term)) ? (int)$term->count : 0; }
							}
							asort($groupSize);
							$narrowed = false;
							foreach (array_keys($groupSize) as $word) {
								$single = [$word => $termMatches[$word]];
								$found = gsmVtxSearchPosts('product', array_values(array_diff($topicKeywords, [$word])), $contextLimit, ['tax_query' => gsmVtxTermsTaxQuery($single)]);
								if (!empty($found)) { $termMatches = $single; $termTaxQuery = gsmVtxTermsTaxQuery($single); $narrowed = true; break; }
							}
							if (!$narrowed) { $termTaxQuery = gsmVtxTermsTaxQuery([array_merge_recursive(...array_values($termMatches))]); $forceList = true; }
							else $forceList = 'narrowed';
						}
					}
					$isStrict = (count($termMatches) >= 2 && empty($forceList)) || $forceList === 'narrowed';
					if ($forceList !== true) foreach ($termMatches as $byTax) { foreach (array_keys($byTax) as $tax) { if ($tax === 'product_brand' || strpos($tax, 'pa_') === 0) $isStrict = true; } }

					$otherKeywords = array_values(array_diff($topicKeywords, array_keys($termMatches)));
					$termArgs = ['tax_query' => $termTaxQuery];
					if (!empty($otherKeywords)) $termFound = gsmVtxSearchPosts('product', $otherKeywords, $contextLimit, $termArgs);
					# best sellers: pure category question ("oprema za karate"), or brand / attribute / 2+ terms named ("vino Čile" -
					# "vino" may not be in the text of Chilean wines); one broad category with other words not found in it
					# ("šipka za zgibove") is a wrong guess - no best sellers
					if (empty($termFound) && (empty($otherKeywords) || $isStrict)) {
						// best sellers of the named category first (NOT EXISTS - imported products without total_sales stay in the list)
						$termFound = gsmVtxGetPosts(array_merge($termArgs, [
							'post_type'		=> 'product',
							'post_status'	=> 'publish',
							'posts_per_page' => $contextLimit,
							'meta_query'	 => ['relation' => 'OR', 'sales' => ['key' => 'total_sales', 'type' => 'NUMERIC', 'compare' => 'EXISTS'], ['key' => 'total_sales', 'compare' => 'NOT EXISTS']],
							'orderby'		=> ['sales' => 'DESC', 'date' => 'DESC'],
						]));
					}
					if (!$isStrict) {
						# only without Relevanssi - Relevanssi already indexes category names in products, and a guessed
						# category with the same weight pushed wrong products up ("pojas" -> "Pojasevi za teretanu")
						if (!function_exists('relevanssi_do_query')) { $lists[] = $termFound; $weights[] = 0.5; }
						elseif (empty(array_filter($lists))) { $lists[] = $termFound; $weights[] = 1; } // search found nothing - products of the named category
						$termFound = []; $termTaxQuery = null; // one category is not strict enough for price filter / priority
					}
				}
			}
			$fused = gsmVtxFuseRankings($lists, $weights);
			# 2.85 (author, "option 3"): exact results first, then always up to 3 alternatives from the broader words (other
			# colors, sizes, the category) - the AI can offer "we also have..."; fewer than 5 exact -> filled up to 5 first
			if ($broaderFound) {
				$head = array_slice($fused, 0, max(5, $contextLimit - 3));
				$headIds = wp_list_pluck($head, 'ID');
				$extra = array_slice(array_values(array_filter($broaderFound, function ($p) use ($headIds) { return !in_array($p->ID, $headIds, true); })), 0, max(0, 5 - count($head)) + 3);
				$extraIds = wp_list_pluck($extra, 'ID');
				$rest = array_values(array_filter(array_slice($fused, count($head)), function ($p) use ($extraIds) { return !in_array($p->ID, $extraIds, true); }));
				$fused = array_merge($head, $extra, $rest);
			}

			$priceFound = []; unset($priceArgs);
			if ($price && $postType === 'product') {
				$priceQuery = ['key' => '_price', 'type' => 'NUMERIC'];
				if ($price['min'] > 0 && $price['max'] > 0) { $priceQuery['value'] = [$price['min'], $price['max']]; $priceQuery['compare'] = 'BETWEEN'; }
				elseif ($price['max'] > 0) { $priceQuery['value'] = $price['max']; $priceQuery['compare'] = '<='; }
				else { $priceQuery['value'] = $price['min']; $priceQuery['compare'] = '>='; }
				$priceArgs = ['meta_query' => [$priceQuery]];
				if ($termTaxQuery) $priceArgs['tax_query'] = $termTaxQuery; // "vino iz Čilea do 2000 din"

				if (!empty($topicKeywords)) {
					// products of the asked type in the price range
					$priceFound = gsmVtxSearchPosts($postType, $topicKeywords, $contextLimit, $priceArgs);
				} else {
					// only price ("nešto do 3000 din") - products closest to the limit first
					$priceFound = gsmVtxGetPosts(array_merge($priceArgs, [
						'post_type'		=> 'product',
						'post_status'	=> 'publish',
						'posts_per_page' => $contextLimit,
						'meta_key'		=> '_price',
						'orderby'		=> 'meta_value_num',
						'order'			=> ($price['max'] > 0) ? 'DESC' : 'ASC',
					]));
				}
			}

			// "najjeftinije rukavice za boks": cheapest are often not among the most relevant 30 - wider search (200),
			// only products whose title / category contains all asked words, in stock, sorted by price
			$sortedFound = [];
			$sortKeywords = !empty($keywords) ? $keywords : $topicKeywords;
			if ($sortByPrice && $postType === 'product' && !empty($sortKeywords)) {
				$poolArgs = [];
				if (isset($priceArgs)) $poolArgs = $priceArgs;
				elseif ($termTaxQuery) $poolArgs = ['tax_query' => $termTaxQuery];
				// phpcs:enable WordPress.DB.SlowDBQuery
				$pool = gsmVtxSearchPosts('product', $sortKeywords, 200, $poolArgs);
				$withPrice = [];
				foreach ($pool as $p) {
					$product = wc_get_product($p->ID);
					if (!$product || !$product->is_in_stock() || $product->get_price() === '') continue;
					$cats = get_the_terms($p->ID, 'product_cat');
					$hay = ' ' . strtolower(remove_accents($p->post_title . ' ' . (is_array($cats) ? implode(' ', wp_list_pluck($cats, 'name')) : ''))) . ' ';
					$hasAll = true;
					foreach ($sortKeywords as $word) {
						$hit = false;
						foreach (gsmVtxSpellingVariants($word) as $variant) { if (preg_match('/[\s\-\(\/]' . preg_quote($variant, '/') . '/u', $hay)) { $hit = true; break; } }
						if (!$hit) { $hasAll = false; break; }
					}
					if ($hasAll) $withPrice[] = ['post' => $p, 'price' => (float)$product->get_price()];
				}
				usort($withPrice, function($a, $b) use ($sortByPrice) { return $sortByPrice === 'asc' ? $a['price'] <=> $b['price'] : $b['price'] <=> $a['price']; });
				$sortedFound = array_map(function($x) { return $x['post']; }, array_slice($withPrice, 0, 10));
			}

			// Remove duplicates based on Post ID (sorted by price, price range, named categories, then the rest)
			$unique_posts = [];
			foreach (array_merge($sortedFound, $priceFound, $termFound, $fused) as $p) { $unique_posts[$p->ID] = $p; }
			$posts = array_slice(array_values($unique_posts), 0, $contextLimit);

		} else {
			// Default logic: Fetch the latest items if no search term is provided
			$posts = gsmVtxGetPosts([
				'post_type'		=> $postType,
				'posts_per_page' => $contextLimit,
				'post_status'	=> gsmVtxSearchStatus($postType),
				'orderby'		=> 'date',
				'order'			=> 'DESC'
			]);
		}

		// --- PINNED: products/pages linked by user + products from previous AI answers, so follow-ups ("this one", "the last one") get the correct ID ---
		// post_type filter keeps only pinned IDs of the current type (product IDs in products, page IDs in pages)
		if ($postType !== 'attachment' && !empty($pinnedIds)) { // 3.1.55: every post type (posts, custom post types of non-shop sites)
			$pinned = gsmVtxGetPosts([
				'post_type'		=> $postType,
				'post__in'		=> $pinnedIds,
				'orderby'		=> 'post__in',
				'posts_per_page' => count($pinnedIds),
				'post_status'	=> 'publish',
			]);
			if (!empty($pinned)) {
				$merged = [];
				foreach (array_merge($pinned, $posts) as $p) { $merged[$p->ID] = $p; }
				$posts = array_slice(array_values($merged), 0, $contextLimit + count($pinned));
			}
		}

		// --- 4. DATA FORMATTING AND STOCK SORTING ---
		// Price, stock and weight are separate fields - in text they were cut off by wp_trim_words on long descriptions
		// Pages (delivery prices, payment, warranty...) get min 400 words - info at the end of the page was cut off
		$trimWords = ($postType === 'page') ? max($contextTrim, 400) : $contextTrim;
		// Order: pinned (linked) first, out of stock last; product with stock quantity set (managed stock > 0, confirmed
		// availability) goes up to 5 places higher than products without stock tracking - relevance still decides the rest
		$items = [];
		if (!empty($posts)) {
			$sortKeys = [];
			foreach ($posts as $index => $post) {
				$is_in_stock = true; $hasConfirmedStock = false;

				// Prepare the item array
				$item = [
					'id'	=> $post->ID,
					'title' => esc_html($post->post_title),
					'link'	=> get_permalink($post->ID),
				];
				# 3.1.55 media: the file itself (PDF, image) - the attachment page is usually off or empty
				if ($postType === 'attachment') {
					$item['link'] = (string)wp_get_attachment_url($post->ID);
					$item['file_type'] = (string)$post->post_mime_type;
					$alt = trim((string)get_post_meta($post->ID, '_wp_attachment_image_alt', true));
					if ($alt !== '') $item['alt'] = $alt;
					if ($item['link'] === '') continue;
				}

				// Handle WooCommerce specific data (Price, Stock Status, Weight)
				if ($postType === 'product' && function_exists('wc_get_product')) {
					$product = wc_get_product($post->ID);
					if ($product) {
						if ($product->is_type('variable')) {
							$min = $product->get_variation_price('min');
							$max = $product->get_variation_price('max');
							$item['price'] = ($min !== '' && $min != $max) ? $min . ' - ' . $max . ' ' . $currency : ($min !== '' ? $min . ' ' . $currency : '');
						} else {
							$item['price'] = $product->get_price() !== '' ? $product->get_price() . ' ' . $currency : '';
							if ($product->is_on_sale() && $product->get_regular_price() !== '') $item['regular_price'] = $product->get_regular_price() . ' ' . $currency;
						}
						$is_in_stock = $product->is_in_stock();
						$hasConfirmedStock = $is_in_stock && $product->managing_stock() && (int)$product->get_stock_quantity() > 0;
						$item['stock'] = $is_in_stock ? 'In Stock' : 'Out of Stock';
						if (gsmVtxIsAdultProduct($post->ID)) $item['adult_only'] = true; // 2.82 - safety rule "Age"
						if ($product->get_weight() !== '') $item['weight'] = $product->get_weight() . ' ' . get_option('woocommerce_weight_unit', 'kg');
						$cats = get_the_terms($post->ID, 'product_cat');
						if (is_array($cats) && !empty($cats)) $item['category'] = implode(', ', array_slice(wp_list_pluck($cats, 'name'), 0, 3));
						# visible product attributes ("Zemlja porekla: Čile; Berba: 2017; Alkohol: 13%") - model can answer about them
						$attrs = [];
						foreach ($product->get_attributes() as $attribute) {
							if (count($attrs) >= 10 || !is_object($attribute) || !$attribute->get_visible()) continue;
							$values = $attribute->is_taxonomy()
								? wc_get_product_terms($post->ID, $attribute->get_name(), ['fields' => 'names'])
								: $attribute->get_options();
							$values = array_slice(array_filter(array_map('trim', (array)$values), 'strlen'), 0, 6);
							if (!empty($values)) $attrs[] = wc_attribute_label($attribute->get_name(), $product) . ': ' . implode(', ', $values);
						}
						if (!empty($attrs)) $item['attributes'] = mb_substr(implode('; ', $attrs), 0, 400);
						# variable product: options that can be bought now - the model names them, the customer picks one in the chat
						if ($product->is_type('variable')) {
							$optionsText = gsmVtxVariationOptionsText($product);
							if ($optionsText !== '') $item['options_in_stock'] = mb_substr($optionsText, 0, 300);
						}
					}
				}

				// Short description (excerpt) first - it usually holds the main specs
				$plain = gsmVtxPostPlainText($post);
				# 3.1.60: long pages / posts keep the sentences with the search words, not only the first words (products: excerpt first, as before)
				if ($postType !== 'product') $plain = gsmVtxTextAroundWords($plain, $topicKeywords ?? ($keywords ?? []), $trimWords);
				$item['text'] = wp_trim_words(sanitize_text_field($plain), $trimWords); // 2.79: page-builder text kept

				$items[] = $item;
				$sortKeys[] = [
					in_array($post->ID, $pinnedIds, true) ? 0 : 1,
					$is_in_stock ? 0 : 1,
					$index - ($hasConfirmedStock ? 5 : 0),
					$index
				];
			}
			array_multisort($sortKeys, $items);
			$groupedContext[$cleanKey] = $items;

			// Categories with their real links (the model used to build category URLs from product permalinks -> 404)
			if ($postType === 'product') {
				$categories = [];
				foreach ($posts as $post) {
					$terms = get_the_terms($post->ID, 'product_cat');
					if (!is_array($terms)) continue;
					foreach ($terms as $term) {
						if (count($categories) >= 15) break 2;
						if (isset($categories[$term->term_id])) continue;
						$link = get_term_link($term);
						if (!is_wp_error($link)) $categories[$term->term_id] = ['name' => $term->name, 'link' => $link];
					}
				}
				if (!empty($categories)) $groupedContext['product_categories'] = array_values($categories);
			}
		}

		if ($useCache) wp_cache_set($cacheKey, $items, 'gsm_vtx', 10 * MINUTE_IN_SECONDS);
	}

	// Return the final result as a JSON encoded string for AI processing
	return "DATABASE:\n" . wp_json_encode($groupedContext, JSON_UNESCAPED_UNICODE);
}

/**
 * Spelling variants of a search word, in index form (2.93: made by the Worker with the search plan - stems, digraphs
 * sh / ch / zh / dzh, č/ć -> ch, dj -> d; the rules are not in the plugin). A word without a plan: its plain form only.
 */
function gsmVtxSpellingVariants($word) {
	$c = $GLOBALS['gsmVtxWordVariants'][(string)$word] ?? null;
	$v = is_array($c) ? array_values(array_filter((array)$c['v'], 'is_string')) : [];
	return $v ?: [strtolower(remove_accents((string)$word))];
}

function gsmVtxDigraphVariant($word) {
	$c = $GLOBALS['gsmVtxWordVariants'][(string)$word] ?? null;
	return (is_array($c) && is_string($c['digraph'] ?? null) && $c['digraph'] !== '') ? $c['digraph'] : strtolower(remove_accents((string)$word));
}

/** Without a search plan (Worker unreachable): the plain words of the question, 3+ letters (or with digits). */
function gsmVtxPlainWordCandidates($text) {
	$out = [];
	foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower((string)$text), -1, PREG_SPLIT_NO_EMPTY) as $w) {
		if (mb_strlen($w) < 3 && !preg_match('/\d/', $w)) continue;
		$plain = strtolower(remove_accents($w));
		$out[$plain] = ['w' => $w, 'plain' => $plain, 'digraph' => $plain, 'v' => [$plain]];
	}
	return array_values($out);
}

/** Keyword candidates of a text from the current search plan (2.93), or its plain words. */
function gsmVtxPlanCandidates($text) {
	$plan = gsmVtxSearchPlan();
	$text = (string)$text;
	if ($plan) {
		$texts = (array)($plan['_texts'] ?? []);
		$ai = (array)($plan['ai'] ?? []);
		$kind = null;
		if ($text === (string)($texts['term'] ?? null)) $kind = 'term';
		elseif ($text !== '' && $text === (string)($texts['prev'] ?? null)) $kind = 'prev';
		elseif (!empty($ai['terms']) && $text === implode(' ', (array)$ai['terms'])) $kind = 'ai_terms';
		elseif (!empty($ai['broader']) && $text === implode(' ', (array)$ai['broader'])) $kind = 'ai_broader';
		$list = ($kind && is_array($plan['kw'][$kind] ?? null)) ? array_values(array_filter($plan['kw'][$kind], function ($c) { return is_array($c) && is_string($c['w'] ?? null) && $c['w'] !== ''; })) : [];
		if ($list) return $list;
	}
	return gsmVtxPlainWordCandidates($text);
}

/**
 * Search keywords of a question or of the AI's search words: candidates from the Worker's plan (2.93), then the check
 * against the site's own Relevanssi index - the first spelling variant the index has is searched; words no indexed word
 * starts with are dropped (unless a category / brand / attribute has the name).
 */
function gsmVtxSearchKeywords($searchTerm, $max = 8) {
	$cands = gsmVtxPlanCandidates($searchTerm);
	foreach ($cands as $c) $GLOBALS['gsmVtxWordVariants'][$c['w']] = $GLOBALS['gsmVtxWordVariants'][$c['w']] ?? $c;
	$keywords = array_map(function ($c) { return $c['w']; }, $cands);

	if (!empty($keywords) && function_exists('relevanssi_do_query')) {
		global $wpdb;
		$indexTable = $wpdb->prefix . 'relevanssi';
		$known = [];
		foreach ($cands as $c) {
			if (count($known) >= $max) break;
			$found = null;
			foreach (array_values((array)$c['v']) as $variant) {
				if (!is_string($variant) || $variant === '') continue;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Relevanssi index lookup (no API for it), one row
				if ($wpdb->get_var($wpdb->prepare('SELECT 1 FROM %i WHERE term LIKE %s LIMIT 1', $indexTable, $wpdb->esc_like($variant) . '%'))) { $found = ($variant === $c['plain']) ? $c['w'] : $variant; break; }
			}
			if ($found === null && !empty(gsmVtxMatchProductTerms([$c['w']]))) $found = $c['w'];
			if ($found !== null && !in_array($found, $known, true)) $known[] = $found;
		}
		# query error or nothing found in index - keep words as they are
		if (!empty($known)) $keywords = $known;
	}

	# without Relevanssi index: the digraph form as an extra word (DB collation matches "cizme" with "čizme")
	if (!function_exists('relevanssi_do_query')) {
		$withVariants = [];
		foreach ($cands as $c) {
			$withVariants[] = $c['w'];
			if (is_string($c['digraph'] ?? null) && $c['digraph'] !== $c['plain']) $withVariants[] = $c['digraph'];
		}
		$keywords = array_values(array_unique($withVariants));
	}

	return array_slice($keywords, 0, $max);
}

/**
 * Search context for follow-up questions
 * - term: current message, prev_term: 2 previous user messages (topic, e.g. "vijače" before "da, ovaj poslednji od 600 dinara")
 * - pinned: products/pages linked by the user (current + previous messages) and items linked in the last 3 AI answers
 * - price / sort: null here - the Worker's search plan brings them (2.93)
 * $userMessage and $history are already unslashed (gsmVtxHandleChat)
 */
function gsmVtxBuildSearchContext($userMessage, $history) {
	$prevUserMessages = [];
	$aiMessages = [];

	if (is_array($history)) {
		$skippedCurrent = false;
		foreach (array_reverse($history) as $msg) {
			if (!is_array($msg) || !isset($msg['text'])) continue;
			$text = gsmVtxCleanChatText($msg['text']);
			$isUser = (($msg['sender'] ?? '') === 'user');

			# frontend already pushed the current message into history
			if ($isUser && !$skippedCurrent && $text === $userMessage) { $skippedCurrent = true; continue; }

			if ($isUser && count($prevUserMessages) < 2) $prevUserMessages[] = $text;
			if (!$isUser && count($aiMessages) < 3) $aiMessages[] = (string)$msg['text']; // raw - sanitize strips %xx from URLs
			if (count($prevUserMessages) >= 2 && count($aiMessages) >= 3) break;
		}
	}

	# user links first - user asked about exactly that product/page
	$pinned = [];
	$term = gsmVtxExtractUserLinks($userMessage, $pinned);
	$prevTerm = '';
	foreach ($prevUserMessages as $prevText) $prevTerm .= ' ' . gsmVtxExtractUserLinks($prevText, $pinned);

	# 2.93: price and "cheapest / most expensive" come with the Worker's search plan (chat-handler.php)
	$price = null;
	$sort = null;

	# 3.1.55: items of every searched content type, not only products - on a blog the article the chat linked a moment
	# ago stays in DATABASE when the visitor answers "yes" or moves to another page
	$linkTypes = ['product'];
	foreach ((array)get_option('gsmVtxSelectedRoutes', []) as $route) {
		$type = gsmVtxRoutePostType($route);
		if ($type !== '' && $type !== 'attachment') $linkTypes[] = $type;
	}
	$linkTypes = array_values(array_unique($linkTypes));
	$aiPinned = 0;
	foreach ($aiMessages as $aiText) {
		if (!preg_match_all('~\]\((https?://[^\s)]+)\)~i', $aiText, $m)) continue;
		foreach ($m[1] as $url) {
			if ($aiPinned >= 10) break 2;
			$postId = gsmVtxLocalUrlToPostId($url, $linkTypes);
			if ($postId) { $pinned[] = $postId; $aiPinned++; }
		}
	}

	return [
		'term'		=> trim(preg_replace('/\s+/u', ' ', $term)),
		'prev_term' => trim(preg_replace('/\s+/u', ' ', $prevTerm)),
		'pinned'	=> array_values(array_unique($pinned)),
		'price'	 => $price,
		'sort'		=> $sort,
		'prev_messages' => $prevUserMessages // newest first - context for the AI search words (2.85)
	];
}
