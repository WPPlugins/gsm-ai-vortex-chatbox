<?php
/**
 * GSM Vortex - Chat text helpers: keywords, links to this site, product images, price text
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

/**
 * Chat text from POST: slashes removed (WordPress adds them to $_POST), percent-encoded URLs decoded
 * (sanitize_*_field strips %xx and would break links with č/ć/š in slug), tags stripped, new lines kept
 */
function gsmVtxCleanChatText($text) {
	if (!is_scalar($text)) return '';
	$text = preg_replace_callback('~https?://[^\s<>"]+~i', function($m) { return rawurldecode($m[0]); }, (string)$text);
	return sanitize_textarea_field($text);
}

/**
 * Host without "www." - links with and without www are the same site
 */
function gsmVtxNormalizeHost($host) {
	return preg_replace('/^www\./i', '', strtolower((string)$host));
}

/**
 * Post ID from a link to this site (product or page), 0 for external / unknown link
 */
function gsmVtxLocalUrlToPostId($url, $postTypes = ['product']) {
	$url = esc_url_raw($url);
	if (!$url || gsmVtxNormalizeHost(wp_parse_url($url, PHP_URL_HOST)) !== gsmVtxNormalizeHost(wp_parse_url(home_url(), PHP_URL_HOST))) return 0;
	$postId = url_to_postid($url);
	if (!$postId) {
		# fallback: product slug is the last part of the permalink
		$slug = basename(untrailingslashit((string)wp_parse_url($url, PHP_URL_PATH)));
		$product = $slug ? get_page_by_path(rawurldecode($slug), OBJECT, 'product') : null;
		$postId = $product ? $product->ID : 0;
	}
	return ($postId && in_array(get_post_type($postId), $postTypes, true)) ? (int)$postId : 0;
}

/**
 * Links pasted by user: link to this site (product / page) -> pinned with exact ID, link text replaced by its slug words
 * for search ("/prodavnica/fitness-sprave/" -> "fitness sprave", so category links also help); external links removed
 */
function gsmVtxExtractUserLinks($text, &$pinned) {
	$homeHost = gsmVtxNormalizeHost(wp_parse_url(home_url(), PHP_URL_HOST));
	return preg_replace_callback('~https?://[^\s<>"\'()\[\]]+~i', function($m) use (&$pinned, $homeHost) {
		$url = rtrim($m[0], '.,;:!?');
		if (gsmVtxNormalizeHost(wp_parse_url($url, PHP_URL_HOST)) !== $homeHost) return ' ';
		$postId = gsmVtxLocalUrlToPostId($url, ['product', 'page']);
		if ($postId && count($pinned) < 5) $pinned[] = $postId;
		$slug = basename(untrailingslashit((string)wp_parse_url($url, PHP_URL_PATH)));
		return ' ' . str_replace('-', ' ', rawurldecode($slug)) . ' ';
	}, $text);
}

/**
 * PRODUCT THUMBNAILS - added by the server after the AI answer (not by the model): for every product link in the answer
 * [PRODUCT_IMAGE src="<150x150 thumbnail>" href="<product link>"] goes before the link, rendered as small image linking
 * to the product. Only images from this site's uploads folder are rendered (frontend + admin), tags are removed from
 * history sent back to the model.
 */
function gsmVtxAddProductImages($text) {
	if (!get_option('gsmVtxShowThumbs', '1')) return $text;
	$seen = [];
	return preg_replace_callback('~(\[PRODUCT_IMAGE[^\]]*\])?\[([^\]]+)\]\((https?://[^\s)]+)\)~i', function($m) use (&$seen) {
		if (!empty($m[1]) || count($seen) >= 10) return $m[0];
		$postId = gsmVtxLocalUrlToPostId($m[3], ['product']);
		if (!$postId || isset($seen[$postId])) return $m[0];
		$src = get_the_post_thumbnail_url($postId, 'thumbnail');
		if (!$src) return $m[0];
		$seen[$postId] = true;
		# current price from the shop + product id (2.71): the card always shows the price, a click opens product details
		return '[PRODUCT_IMAGE src="' . esc_url_raw($src) . '" href="' . esc_url_raw($m[3]) . '" price="' . gsmVtxProductPriceText($postId) . '" id="' . (int)$postId . '"]' . $m[0];
	}, (string)$text);
}

/**
 * Is a link to this site a real page? (product, page, post, category/brand/tag archive, home, uploaded file)
 * Model sometimes builds URLs that do not exist (category path made from a product permalink) - those are 404 for the customer
 */
function gsmVtxIsValidLocalUrl($url) {
	static $cache = [];
	$normalize = function($u) { return untrailingslashit(preg_replace('~^https?://(www\.)?~i', '', (string)$u)); };
	$clean = preg_replace('/[?#].*$/', '', (string)$url);
	$key = $normalize($clean);
	if (isset($cache[$key])) return $cache[$key];

	if ($key === $normalize(home_url('/'))) return $cache[$key] = true;
	$path = (string)wp_parse_url($clean, PHP_URL_PATH);
	if (strpos($path, '/wp-content/') === 0) return $cache[$key] = true;
	if (url_to_postid($clean) || gsmVtxLocalUrlToPostId($clean, ['product', 'page', 'post'])) return $cache[$key] = true;

	# archives: shop page (/prodavnica/ is the product archive, not a page for url_to_postid), other post type archives
	foreach (get_post_types(['public' => true, 'has_archive' => true]) as $postType) {
		$archive = get_post_type_archive_link($postType);
		if ($archive && $normalize($archive) === $key) return $cache[$key] = true;
	}
	if (function_exists('wc_get_page_permalink') && $normalize(wc_get_page_permalink('shop')) === $key) return $cache[$key] = true;

	# term archive: slug = last part of the path, its real link must be the same URL
	$slug = basename(untrailingslashit($path));
	if ($slug !== '') {
		foreach (get_taxonomies(['public' => true]) as $taxonomy) {
			$term = get_term_by('slug', rawurldecode($slug), $taxonomy);
			if (!$term) continue;
			$link = get_term_link($term);
			if (!is_wp_error($link) && $normalize($link) === $key) return $cache[$key] = true;
		}
	}
	return $cache[$key] = false;
}

/**
 * Links to this site that do not exist are removed from the AI answer (text stays): [Trake za trčanje](/prodavnica/...404) -> Trake za trčanje
 * External links are not touched (prompt already forbids them)
 */
function gsmVtxFixLocalLinks($text) {
	$homeHost = gsmVtxNormalizeHost(wp_parse_url(home_url(), PHP_URL_HOST));
	return preg_replace_callback('~\[([^\]]+)\]\(((?:https?://[^\s)]+)|(?:/[^\s)]*))\)~i', function($m) use ($homeHost) {
		$url = $m[2];
		if ($url[0] === '/') $url = home_url($url);
		if (gsmVtxNormalizeHost(wp_parse_url($url, PHP_URL_HOST)) !== $homeHost) return $m[0];
		return gsmVtxIsValidLocalUrl($url) ? $m[0] : $m[1];
	}, (string)$text);
}

function gsmVtxStripProductImages($text) {
	return preg_replace('/\[PRODUCT_IMAGE[^\]]*\]/', '', (string)$text);
}

/**
 * An answer stuck in a loop (2.78, seen on the live shop: one sentence repeated until the length limit) -> each repeated
 * sentence only once. Only when one sentence comes 3+ times (a normal answer is never touched); a cut-off last piece that
 * is the start of a sentence already there goes too. Model-independent; also used on the history sent back to the AI.
 */
function gsmVtxTrimRepeats($text) {
	$text = (string)$text;
	# sentence ends: . ! ? followed by space / new line / a capital ("drugim?Možete") - not inside links ("site.rs/...")
	$parts = preg_split('/((?<=[.!?…])(?=\s|\p{Lu})|\n+)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
	if (!is_array($parts) || count($parts) < 6) return $text;
	$key = function ($s) { return mb_strtolower(preg_replace('/\s+/u', ' ', trim($s))); };
	$counts = [];
	for ($i = 0; $i < count($parts); $i += 2) { $k = $key($parts[$i]); if (mb_strlen($k) >= 15) $counts[$k] = ($counts[$k] ?? 0) + 1; }
	if (!$counts || max($counts) < 3) return $text;
	$seen = [];
	$out = '';
	$last = count($parts) - 1;
	for ($i = 0; $i <= $last; $i += 2) {
		$k = $key($parts[$i]);
		$drop = mb_strlen($k) >= 15 && isset($seen[$k]);
		# the last piece cut off by the length limit: start of a sentence that is already there
		if (!$drop && $i >= $last - 1 && mb_strlen($k) >= 8) foreach ($seen as $s => $_) { if (mb_strpos($s, $k) === 0) { $drop = true; break; } }
		if ($drop) continue;
		if ($k !== '') $seen[$k] = true;
		$out .= $parts[$i] . ($parts[$i + 1] ?? '');
	}
	return trim(preg_replace("/\n{3,}/", "\n\n", $out));
}


/**
 * Readable text of a post for the AI (2.79). strip_shortcodes() drops the CONTENT of enclosing shortcodes once a page
 * builder has registered them (WPBakery [vc_column_text]...[/vc_column_text] - the Kontakt page lost its address and
 * working hours); here only the tags go, the text inside stays, visible attributes (title="...") are kept, and small
 * self-closing shortcodes that print a value (e.g. [telephone]) are rendered. Layout / form / map shortcodes give nothing.
 */
function gsmVtxPostPlainText($post) {
	$post = get_post($post);
	if (!$post) return '';
	$text = trim($post->post_excerpt . "\n" . $post->post_content);
	$skip = '/^(vc_|basel_google|basel_button|contact-form|social_|rev_slider|gallery|embed|video|audio|caption|products?|product_)/i';
	$text = preg_replace_callback('/\[(\/?)([a-zA-Z0-9_\-]+)([^\]]*)\]/', function ($m) use ($skip) {
		if ($m[1] === '/') return ' ';
		$out = ' ';
		if (preg_match_all('/\b(?:title|subtitle|text|heading|label)\s*=\s*"([^"]*)"/i', $m[3], $attrs)) $out .= implode(' ', $attrs[1]) . ' ';
		if (!preg_match($skip, $m[2]) && shortcode_exists($m[2]) && trim($m[3]) === '') $out .= wp_strip_all_tags(do_shortcode('[' . $m[2] . ']')) . ' ';
		return $out;
	}, $text);
	$text = wp_strip_all_tags(html_entity_decode((string)$text, ENT_QUOTES, 'UTF-8'));
	# 3.1.57: what the theme shows from custom fields (ACF blocks, contact details...) - on nelt.com the phone and the
	# address of a contact page are only there, so the chat said "not in the database" while the visitor saw them
	$fields = gsmVtxPostFieldsText($post->ID);
	if ($fields !== '') $text .= "\n" . $fields;
	return trim(preg_replace('/[ \t]+/', ' ', preg_replace("/\s*\n\s*/", "\n", $text)));
}

/**
 * 3.1.60 (dev.paketomati.me 2026-12-02): a long page cut to its first N words lost the answer - the FAQ "Koje je radno
 * vrijeme paketomata?" was in custom fields after the 24 locations, so the chat said the hours are not on the site.
 * Short text = unchanged. Long text = the first words, then the sentences with a search word (and the sentence before
 * each one - the FAQ question), then the rest in page order, all within $limit words. Order of the page is kept.
 */
function gsmVtxTextAroundWords($text, $words, $limit) {
	$text = (string)$text;
	if ($limit <= 0 || count(preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY)) <= $limit) return $text;
	$parts = preg_split('/(?<=[.!?:])\s+|\R+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
	$needles = [];
	foreach ((array)$words as $w) { $w = mb_strtolower(remove_accents(trim((string)$w))); if (mb_strlen($w) >= 3) $needles[] = $w; }
	$count = []; $keep = []; $used = 0;
	foreach ($parts as $i => $part) $count[$i] = max(1, count(preg_split('/\s+/u', trim($part), -1, PREG_SPLIT_NO_EMPTY)));
	# 3.1.65: a part that ends with ":" ("Points:") is split from its value ("3") by the sentence split above - both are
	# kept or dropped together, so a custom field label never reaches the AI without its value
	$take = function ($i) use (&$keep, &$used, $count, $limit, $parts) {
		if (isset($keep[$i]) || !isset($count[$i])) return;
		$group = [$i];
		while (isset($parts[end($group) + 1]) && substr(rtrim($parts[end($group)]), -1) === ':') $group[] = end($group) + 1;
		if ($i > 0 && isset($parts[$i - 1]) && substr(rtrim($parts[$i - 1]), -1) === ':' && !isset($keep[$i - 1])) array_unshift($group, $i - 1);
		$cost = 0;
		foreach ($group as $g) if (!isset($keep[$g])) $cost += $count[$g];
		if ($used + $cost > $limit) return;
		foreach ($group as $g) $keep[$g] = true;
		$used += $cost;
	};
	# 1. the start of the page (what it is about), about a third of the budget
	foreach ($parts as $i => $part) { if ($used >= $limit / 3) break; $take($i); }
	# 2. sentences with a search word + the sentence before (question / heading)
	if ($needles) {
		foreach ($parts as $i => $part) {
			$hay = mb_strtolower(remove_accents($part));
			foreach ($needles as $n) { if (strpos($hay, $n) !== false) { $take($i - 1); $take($i); break; } }
		}
	}
	# 3. the rest in page order while there is room
	foreach ($parts as $i => $part) $take($i);
	ksort($keep);
	return implode(' ', array_map(function ($i) use ($parts) { return trim($parts[$i]); }, array_keys($keep)));
}

/**
 * Readable text of a post's public custom fields (no "_" keys): ACF text / textarea / WYSIWYG values and the like.
 * Skipped: serialized data, IDs, paths, URLs, ACF field keys, lowercase identifiers ("left", "full_width").
 * The fields of one repeater row (modules_0_people_3_name, ..._job_title) stay together on one line - "Name - Title" -
 * so the AI never pairs a name with the next person's title (nelt.com 2026-12-02: the CEO came out as the CFO).
 * At most ~8000 characters.
 *
 * 3.1.65 - content that is not a WooCommerce product (any post type: pages, people, events, listings, stats...):
 * - every value goes as "Label: value", the label from the ACF field definition (repeater sub fields too, through the
 *   "_<meta key>" field key), else made from the meta key - the AI knows which name is the trainer and which the owner;
 * - ACF fields of type number / range / text keep any short value (up to 120 characters), also pure numbers ("3",
 *   "60000") and odds / scores ("5-2", "3/1"); ACF number fields keep their prepend / append ("$", "%");
 * - "id" / "ids" as a whole part of the key anywhere (bris-id, horse-id_external) and the other technical endings
 *   ("-" or "_" before them) are skipped;
 * - filter "gsm_vtx_post_fields" lets a site add fields (also plain post meta without ACF), drop fields, or bring back
 *   a skipped one.
 * WooCommerce products keep the text they had before 3.1.65 - prices, stock and attributes come from WooCommerce.
 */
function gsmVtxPostFieldsText($postId) {
	$postId = (int)$postId;
	$meta = (array)get_post_meta($postId);
	$labeled = !in_array(get_post_type($postId), ['product', 'product_variation'], true);
	$keys = array_keys($meta);
	natsort($keys); // people_2 before people_10, the row's fields next to each other
	$fields = []; $skipped = [];
	foreach ($keys as $key) {
		$key = (string)$key;
		if ($key === '' || $key[0] === '_') continue;
		# repeater row prefix ("..._3_name"); 3.1.65 non-product sub field names may hold "-" (products as before)
		$row = preg_match($labeled ? '/^(.+_\d+)_[a-z][a-z0-9_\-]*$/i' : '/^(.+_\d+)_[a-z][a-z0-9_]*$/i', $key, $m) ? $m[1] : $key;
		$sub = $row === $key ? '' : substr($key, strlen($row) + 1);
		$acf = $labeled ? gsmVtxAcfFieldOf($key, $meta) : null;
		$type = $acf ? (string)($acf['type'] ?? '') : '';
		$label = '';
		if ($labeled) $label = $acf && trim((string)($acf['label'] ?? '')) !== '' ? trim(wp_strip_all_tags((string)$acf['label'])) : gsmVtxFieldLabelFromKey($sub !== '' ? $sub : $key);
		$denied = $labeled ? gsmVtxFieldKeyDenied($key) : (bool)preg_match('/(?:^|_)(?:ids?|image|img|icon|photo|gallery|video|file|url|link_target|class|color|colour|style|layout|template|lat|lng|map|zoom|count|order|position|width|height|seo|yoast|rank_math|schema|json|css|js)$/i', $key);
		foreach ((array)$meta[$key] as $v) {
			if (!is_string($v) || $v === '' || is_serialized($v)) continue;
			$t = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags(html_entity_decode($v, ENT_QUOTES, 'UTF-8'))));
			if ($t === '') continue;
			$ok = !$denied && gsmVtxFieldValueOk($t, $labeled ? $type : '');
			if ($ok && $type === 'number') $t = trim((string)($acf['prepend'] ?? '')) . $t . trim((string)($acf['append'] ?? ''));
			$field = ['key' => $key, 'label' => $label, 'value' => $t, 'row' => $row, 'sub' => $sub, 'acf_type' => $type];
			if ($ok) $fields[] = $field; elseif ($labeled) $skipped[] = $field;
		}
	}
	if ($labeled) {
		/**
		 * Filters the custom fields the chat reads from a post (3.1.65, not for WooCommerce products).
		 *
		 * @param array $fields  Each field: ['key' => meta key, 'label' => text label, 'value' => text value,
		 *                       'row' => fields with the same row go on one line (repeater row), 'acf_type' => ACF type or ''].
		 *                       Add an item to send a field (also post meta without ACF), remove one to hide it.
		 * @param int   $postId  The post.
		 * @param array $skipped Fields skipped by the built-in rules (same shape) - move one to $fields to send it.
		 */
		$fields = apply_filters('gsm_vtx_post_fields', $fields, $postId, $skipped);
	}
	$rows = []; $len = 0;
	foreach ((array)$fields as $f) {
		if (!is_array($f) || !isset($f['value']) || !is_scalar($f['value'])) continue;
		$t = trim(wp_strip_all_tags((string)$f['value']));
		if ($t === '') continue;
		$row = isset($f['row']) && (string)$f['row'] !== '' ? (string)$f['row'] : (string)($f['key'] ?? $t);
		$sub = (string)($f['sub'] ?? '');
		if ($labeled && trim((string)($f['label'] ?? '')) !== '') $t = trim(wp_strip_all_tags((string)$f['label'])) . ': ' . $t;
		if (isset($rows[$row]) && in_array($t, array_column($rows[$row], 1), true)) continue;
		# name first, then the title / role, then the rest of the row
		$rank = preg_match('/(?:^|[-_])(?:name|ime)$/i', $sub) ? 0 : (preg_match('/title|position|role|funkcija|pozicija/i', $sub) ? 1 : 2);
		$rows[$row][] = [$rank, $t, count($rows[$row] ?? [])];
		$len += mb_strlen($t);
		if ($len > 8000) break;
	}
	# short parts of every row first ("Name - Title"), the long texts (bios, descriptions) after them: the chat gets the
	# first ~400 words of a page, so a long bio must not push the next people out
	$lines = []; $long = [];
	foreach ($rows as $parts) {
		usort($parts, function ($a, $b) { return [$a[0], $a[2]] <=> [$b[0], $b[2]]; });
		$short = [];
		foreach ($parts as $p) {
			if (mb_strlen($p[1]) <= 120) $short[] = $p[1]; else $long[] = $p[1];
		}
		$head = implode(' - ', $short);
		if ($head !== '' && !in_array($head, $lines, true)) $lines[] = $head;
	}
	foreach ($long as $t) if (!in_array($t, $lines, true)) $lines[] = $t;
	return implode("\n", $lines);
}

/**
 * ACF field definition behind a post meta key (3.1.65): ACF saves the field key next to every value as "_<meta key>"
 * (field_...), also for repeater / group sub fields. null without ACF or for plain post meta.
 */
function gsmVtxAcfFieldOf($key, $meta) {
	if (!function_exists('acf_get_field')) return null;
	$ref = $meta['_' . $key][0] ?? '';
	if (!is_string($ref) || strpos($ref, 'field_') !== 0) return null;
	$field = acf_get_field($ref);
	return is_array($field) ? $field : null;
}

/**
 * Label made from a meta key when the field has no ACF label (3.1.65): "lifetime-earnings" -> "Lifetime earnings".
 */
function gsmVtxFieldLabelFromKey($key) {
	$label = trim(preg_replace('/[\s_\-]+/', ' ', (string)$key));
	return $label === '' ? '' : ucfirst(mb_strtolower($label));
}

/**
 * Technical meta keys the chat never reads (3.1.65, content that is not a WooCommerce product): "id" / "ids" as a whole
 * part of the key anywhere (bris-id, horse-id_external), the other words only at the end; "-" and "_" both separate.
 */
function gsmVtxFieldKeyDenied($key) {
	return (bool)(preg_match('/(?:^|[-_])ids?(?:[-_]|$)/i', $key)
		|| preg_match('/(?:^|[-_])(?:image|img|icon|photo|gallery|video|file|url|link_target|class|color|colour|style|layout|template|lat|lng|map|zoom|count|order|position|width|height|seo|yoast|rank_math|schema|json|css|js)$/i', $key));
}

/**
 * Is a custom field value readable text for the chat (3.1.65)? Never: URLs, paths, anchors, ACF field keys.
 * ACF number / range / text fields: any value up to 120 characters except snake_case identifiers - numbers, odds and
 * scores pass ("3", "60000", "5-2", "3/1"). Other fields: at least two letters in a row and not a lowercase identifier.
 */
function gsmVtxFieldValueOk($value, $acfType = '') {
	$value = (string)$value;
	if (preg_match('~^(?:https?://|/|#|field_)~i', $value) || ($acfType !== '' && stripos($value, 'www.') === 0)) return false;
	if (in_array($acfType, ['number', 'range', 'text'], true)) {
		return mb_strlen($value) <= 120 && !preg_match('~^[a-z][a-z0-9]*(?:_[a-z0-9]+)+$~', $value);
	}
	return mb_strlen($value) >= 2 && preg_match('/\p{L}{2}/u', $value) && !preg_match('~^[a-z0-9_\-]+$~', $value);
}
