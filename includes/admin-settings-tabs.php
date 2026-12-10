<?php
/**
 * GSM Vortex - Settings page tabs (2.73): every tab is a function, settings are grouped in cards, rarely used ones are
 * "Advanced" (closed). Field names / values are the same as before - saved settings are not touched.
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

function gsmVtxSettingsTabApi($s) {
	?>
	<div id="gsm-tab-api" class="gsm-vtx-tab-content">
		<h3 class="gsm-vtx-section-title"><?php esc_html_e('Connection', 'gsm-ai-vortex-chatbox'); ?></h3>
		<?php gsmVtxHubCard(); /* 2.91 - GSM Vortex account (hub) */ ?>
		<?php gsmVtxCardStart(__('AI platform and access', 'gsm-ai-vortex-chatbox'), __('Which AI answers your customers. All platforms receive the same instructions and the same data from your site.', 'gsm-ai-vortex-chatbox'), ['id' => 'gsm-vtx-card-ai', 'search' => 'ai platforma model ključ kljuc vertex gemini openai chatgpt claude anthropic api key region brzina odgovora brzo pažljivo answer speed fast careful thinking']); ?>
			<div class="gsm-vtx-provider-cards">
				<?php foreach (gsmVtxProviders() as $gsmProviderId => $gsmProvider): ?>
					<label class="gsm-vtx-provider-card">
						<input type="radio" name="gsmVtxProvider" value="<?php echo esc_attr($gsmProviderId); ?>" <?php checked($s['provider'] === $gsmProviderId || ($s['provider'] === '' && $gsmProviderId === 'vertex')); ?>>
						<span class="gsm-vtx-provider-card-title"><?php echo esc_html($gsmProvider['label']); ?>
							<?php if ($gsmProvider['badge']): ?><em class="gsm-vtx-provider-badge"><?php echo esc_html($gsmProvider['badge']); ?></em><?php endif; ?>
						</span>
						<span class="gsm-vtx-provider-card-text"><?php echo esc_html($gsmProvider['tagline']); ?></span>
					</label>
				<?php endforeach; ?>
			</div>
			<p class="description"><?php esc_html_e('All platforms receive the same instructions and the same data from your site. The quality and consistency of answers depend on the chosen platform and model.', 'gsm-ai-vortex-chatbox'); ?></p>
			<?php foreach (array_keys(gsmVtxProviders()) as $gsmProviderId) gsmVtxRenderProviderFields($gsmProviderId, 'tab'); ?>
			<?php gsmVtxAnswerSpeedField(); /* 3.1.56 */ ?>
			<?php if (gsmVtxGetProvider() !== '') echo wp_kses(gsmVtxAiSpeedHtml(gsmVtxGetProvider()), gsmVtxAllowedHtml()); ?>
		<?php gsmVtxCardEnd(); ?>
	</div>
	<?php
}

/**
 * 3.1.62 Knowledge: what the chat knows and how it behaves - product search, the page the visitor is on, your own rules,
 * how much it reads, which data (was: Context & Routes + Personality + "Chat knows the page" from Features)
 */
function gsmVtxSettingsTabContext($s) {
	$pageContext = gsmVtxPageContextEnabled();
	$teaserText = gsmVtxTexts()['gsmVtxPageTeaserText'];
	# 2.93 (author 2026-11-07): the default behavior is built into the GSM Vortex brain and not shown; these fields hold
	# only the shop's own rules, which come after the built-in ones and may add to them or change them
	$currentPrompt = get_option('gsmVtxSystemPrompt', '');
	$currentPrompt = is_string($currentPrompt) ? $currentPrompt : '';
	$currentWoo	= get_option('gsmVtxWooRules', '');
	$currentWoo	= is_string($currentWoo) ? $currentWoo : '';
	?>
	<div id="gsm-tab-context" class="gsm-vtx-tab-content">
		<h3 class="gsm-vtx-section-title"><?php esc_html_e('Knowledge', 'gsm-ai-vortex-chatbox'); ?></h3>
		<?php gsmVtxCardStart(__('Product search (Relevanssi)', 'gsm-ai-vortex-chatbox'), __('How the chat finds products for a question. Relevanssi finds more (partial words, categories, attributes).', 'gsm-ai-vortex-chatbox'), ['id' => 'gsm-vtx-card-relevanssi', 'search' => 'pretraga proizvoda relevanssi indeks search index']); ?>
			<?php
			# links, not buttons - this card is inside the options.php settings form
			$gsmRelFile = 'relevanssi/relevanssi.php';
			if (!function_exists('relevanssi_do_query')) {
				if (array_key_exists($gsmRelFile, get_plugins())) {
					$gsmRelUrl = wp_nonce_url(admin_url('plugins.php?action=activate&plugin=' . urlencode($gsmRelFile)), 'activate-plugin_' . $gsmRelFile);
					$gsmRelLabel = __('Activate Relevanssi', 'gsm-ai-vortex-chatbox');
				} else {
					$gsmRelUrl = admin_url('plugin-install.php?s=relevanssi&tab=search&type=term');
					$gsmRelLabel = __('Install Relevanssi', 'gsm-ai-vortex-chatbox');
				}
				echo '<p>' . esc_html__('Relevanssi is not active - the chat uses the standard WordPress search (works, but finds less).', 'gsm-ai-vortex-chatbox') . '</p>';
				echo '<p><a href="' . esc_url($gsmRelUrl) . '" class="button">' . esc_html($gsmRelLabel) . '</a></p>';
			} else {
				$gsmRelDiff = gsmVtxRelevanssiPresetDiff();
				$gsmRelIndexed = (get_option('relevanssi_indexed') === 'done');
				echo '<p>' . esc_html__('Relevanssi is active.', 'gsm-ai-vortex-chatbox') . ' ' . esc_html__('Index:', 'gsm-ai-vortex-chatbox') . ' <strong>' . ($gsmRelIndexed ? esc_html__('built', 'gsm-ai-vortex-chatbox') : esc_html__('not built', 'gsm-ai-vortex-chatbox')) . '</strong>. ';
				echo empty($gsmRelDiff) ? esc_html__('Settings:', 'gsm-ai-vortex-chatbox') . ' <strong>' . esc_html__('recommended', 'gsm-ai-vortex-chatbox') . '</strong>.' : esc_html__('Differs from recommended:', 'gsm-ai-vortex-chatbox') . ' ' . esc_html(implode('; ', $gsmRelDiff)) . '.';
				echo '</p><p>';
				echo '<a href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=gsm_vtx_relevanssi_preset'), 'gsm_vtx_relevanssi_preset')) . '" class="button">' . esc_html__('Apply recommended settings', 'gsm-ai-vortex-chatbox') . '</a> ';
				echo '<a href="' . esc_url(gsmVtxRelevanssiIndexUrl()) . '" class="button" style="margin-left:6px;">' . esc_html__('Relevanssi indexing', 'gsm-ai-vortex-chatbox') . '</a>';
				echo '</p><p class="description">' . esc_html__('Recommended: index products, pages, product categories, tags, brands, attributes and short descriptions; OR search with partial words. Existing indexed post types and taxonomies are kept. Build the index after applying.', 'gsm-ai-vortex-chatbox') . '</p>';
			}
			?>
		<?php gsmVtxCardEnd(); ?>

		<?php
		# 3.1.55: a site without WooCommerce has visitors and pages, not customers and products - other texts, and the
		# product-page bubble is hidden (its fields stay in the form, so saving keeps their values)
		$isShop = class_exists('WooCommerce');
		gsmVtxCardStart(__('Chat knows the page', 'gsm-ai-vortex-chatbox'), $isShop
			? __('The chat knows on which page the customer is: on a product page "Is this good for beginners?" is about that product, on a category its products come first, on an ordinary page (delivery, contact...) questions are answered from its text.', 'gsm-ai-vortex-chatbox')
			: __('The chat knows on which page the visitor is: on a page or post "What does it say here about applying?" is answered from its text, on a category its newest posts come first.', 'gsm-ai-vortex-chatbox'),
			['id' => 'gsm-vtx-feature-page-context', 'search' => 'chat zna stranu strana proizvoda ovaj proizvod teaser balon page context product page this product visitor posetilac']); ?>
			<div class="gsm-vtx-field">
				<input type="hidden" name="gsmVtxPageContext" value="0"/>
				<label class="gsm-vtx-check"><input type="checkbox" name="gsmVtxPageContext" id="gsmVtxPageContext" value="1" <?php checked($pageContext); ?>/> <?php echo esc_html($isShop ? __('Send the page the customer is on with each question', 'gsm-ai-vortex-chatbox') : __('Send the page the visitor is on with each question', 'gsm-ai-vortex-chatbox')); ?></label>
				<p class="description"><?php echo esc_html($isShop
					? __('The customer sees nothing new - the answers just know the page. Only the page type and ID are sent; the site reads the page itself (published pages only). The AI gets a little more data per question (the product, up to 8 products of the category, or the text of the page). The page is saved with the question, so Statistics > View Chat shows where it was asked.', 'gsm-ai-vortex-chatbox')
					: __('The visitor sees nothing new - the answers just know the page. Only the page type and ID are sent; the site reads the page itself (published pages only). The AI gets a little more data per question (the text of the page, or up to 8 newest posts of the category). The page is saved with the question, so Statistics > View Chat shows where it was asked.', 'gsm-ai-vortex-chatbox')); ?></p>
			</div>
			<div class="gsm-vtx-subfields" data-requires="gsmVtxPageContext"<?php echo $isShop ? '' : ' hidden'; ?>>
				<div class="gsm-vtx-field">
					<input type="hidden" name="gsmVtxPageTeaser" value="0"/>
					<label class="gsm-vtx-check"><input type="checkbox" name="gsmVtxPageTeaser" value="1" <?php checked(get_option('gsmVtxPageTeaser', '0'), '1'); ?>/> <?php esc_html_e('Ask the customer on the product page', 'gsm-ai-vortex-chatbox'); ?></label>
					<p class="description"><?php esc_html_e('After some time on a product page a bubble appears next to the closed chat button; a click opens the chat. Once per product per visit, never while the chat is open.', 'gsm-ai-vortex-chatbox'); ?></p>
				</div>
				<div class="gsm-vtx-field-row">
					<?php gsmVtxField('gsmVtxPageTeaserTrigger', __('When the bubble appears', 'gsm-ai-vortex-chatbox'), ['type' => 'select', 'value' => gsmVtxPageTeaserTrigger(), 'options' => ['time' => __('After the seconds below', 'gsm-ai-vortex-chatbox'), 'scroll' => __('When the visitor scrolls to the description', 'gsm-ai-vortex-chatbox'), 'both' => __('Whichever comes first (recommended)', 'gsm-ai-vortex-chatbox')], 'help' => __('With both, the first one shows the bubble and cancels the other - one question, not two.', 'gsm-ai-vortex-chatbox')]); ?>
					<?php gsmVtxField('gsmVtxPageTeaserDelay', __('Seconds on the page before the bubble', 'gsm-ai-vortex-chatbox'), ['type' => 'number', 'value' => gsmVtxPageTeaserDelay(), 'attrs' => ['min' => '10', 'max' => '300', 'step' => '5'], 'help' => __('10 - 300, default 40.', 'gsm-ai-vortex-chatbox')]); ?>
					<?php gsmVtxField('gsmVtxPageTeaserText', $teaserText['label'], ['value' => get_option('gsmVtxPageTeaserText', ''), 'placeholder' => gsmVtxEnglishTextDefaults()['gsmVtxPageTeaserText'], 'help' => $teaserText['help']]); ?>
				</div>
			</div>
		<?php gsmVtxCardEnd(); ?>

		<?php gsmVtxCardStart(__('Personality', 'gsm-ai-vortex-chatbox'), __('Your own rules for the assistant (optional).', 'gsm-ai-vortex-chatbox'), ['id' => 'gsm-vtx-card-personality', 'search' => 'ličnost licnost instrukcije ponašanje ponasanje prompt personality instructions']); ?>
			<textarea name="gsmVtxSystemPrompt" rows="12" class="large-text gsm-vtx-monospace" placeholder="<?php esc_attr_e('e.g. Always address the customer formally. Mention free delivery over 5,000 RSD.', 'gsm-ai-vortex-chatbox'); ?>"><?php echo esc_textarea($currentPrompt); ?></textarea>
			<?php echo wp_kses_post(gsmVtxPersonalityWarningsHtml($currentPrompt)); // 2.81 ?>
		<?php gsmVtxCardEnd(); ?>

		<?php if (gsmVtxChatIsWoo() || !class_exists('WooCommerce')): # 2.84: dimmed without WooCommerce ?>
		<?php gsmVtxCardStart(__('WooCommerce rules', 'gsm-ai-vortex-chatbox'), __('Your own store rules (optional). Only visible because WooCommerce routes are selected.', 'gsm-ai-vortex-chatbox'), ['woo' => true, 'id' => 'gsm-vtx-card-woo-rules', 'search' => 'prodavnica pravila woocommerce shop rules']); ?>
			<textarea name="gsmVtxWooRules" rows="8" class="large-text gsm-vtx-monospace" placeholder="<?php esc_attr_e('e.g. Products from the Sale category can not be returned.', 'gsm-ai-vortex-chatbox'); ?>"><?php echo esc_textarea($currentWoo); ?></textarea>
			<?php echo wp_kses_post(gsmVtxPersonalityWarningsHtml($currentWoo)); // 2.81 ?>
		<?php gsmVtxCardEnd(); ?>
		<?php endif; ?>

		<?php gsmVtxCardStart(__('How much the AI reads', 'gsm-ai-vortex-chatbox'), __('Number of products / posts per question and how many words of each. More = better answers, but slower and more tokens.', 'gsm-ai-vortex-chatbox'), ['id' => 'gsm-vtx-card-depth', 'advanced' => true, 'search' => 'kontekst dubina broj reči reci context depth limit words']); ?>
			<div class="gsm-vtx-field-row">
				<?php gsmVtxField('gsmVtxContextLimit', __('Posts per category', 'gsm-ai-vortex-chatbox'), ['type' => 'number', 'value' => (int)$s['contextLimit'], 'default' => '12']); ?>
				<?php gsmVtxField('gsmVtxContextTrim', __('Words per post', 'gsm-ai-vortex-chatbox'), ['type' => 'number', 'value' => (int)$s['contextTrim'], 'default' => '500']); ?>
			</div>
		<?php gsmVtxCardEnd(); ?>

		<?php gsmVtxCardStart(__('Context routes', 'gsm-ai-vortex-chatbox'), __('Which data of your site (REST routes) the AI may use: products, pages, posts... Selected ones are marked with a star.', 'gsm-ai-vortex-chatbox'), ['id' => 'gsm-vtx-card-routes', 'advanced' => true, 'search' => 'rute izvori podataka routes rest api sources']); ?>
			<input type="text" id="gsm-vtx-route-search" placeholder="🔍 <?php esc_attr_e('Filter routes...', 'gsm-ai-vortex-chatbox'); ?>" class="regular-text" style="margin-bottom:10px;"><br>
			<select id="gsm-vtx-route-select" class="gsm-vtx-route-selector" name="gsmVtxSelectedRoutes[]" multiple="multiple">
				<?php foreach ($s['sortedRoutes'] as $gsmRoute): ?>
					<?php $gsmIsSelected = in_array($gsmRoute, $s['selectedRoutes']); ?>
					<option value="<?php echo esc_attr($gsmRoute); ?>" <?php echo $gsmIsSelected ? 'selected' : ''; ?>>
						<?php echo ($gsmIsSelected ? '⭐ ' : '') . esc_html($gsmRoute); ?>
					</option>
				<?php endforeach; ?>
			</select>
		<?php gsmVtxCardEnd(); ?>

		<?php gsmVtxDataSourcesCard(); // 3.1.67: the site's own REST routes as chat data (includes/data-sources.php) ?>
	</div>
	<?php
}

function gsmVtxSettingsTabUi($s) {
	?>
	<div id="gsm-tab-ui" class="gsm-vtx-tab-content">
		<h3 class="gsm-vtx-section-title"><?php esc_html_e('Look & texts', 'gsm-ai-vortex-chatbox'); ?></h3>
		<div class="gsm-vtx-ui-layout">
			<div class="gsm-vtx-ui-settings">
				<?php gsmVtxCardStart(__('Look', 'gsm-ai-vortex-chatbox'), __('Color, size and how the chat waits for visitors.', 'gsm-ai-vortex-chatbox'), ['id' => 'gsm-vtx-card-look', 'search' => 'izgled boja veličina velicina otvoren zatvoren animacija sličice slicice oznaka bedž bedz dugme color size open closed nudge thumbnails ai badge button sound sounds audio mute speaker zvuk zvukovi utišaj utisaj zvučnik zvucnik']); ?>
					<div class="gsm-vtx-field">
						<label for="gsm-vtx-f-color"><?php esc_html_e('Primary color', 'gsm-ai-vortex-chatbox'); ?></label>
						<input type="text" id="gsm-vtx-f-color" name="gsmVtxPrimaryColor" value="<?php echo esc_attr($s['primaryColor']); ?>" class="gsm-vtx-color-picker" data-default-color="#1a73e8">
						<p class="description"><?php esc_html_e('In the field you can type HEX (#1a73e8), RGB (26, 115, 232) or CMYK (cmyk 89, 50, 0, 9) and press Enter.', 'gsm-ai-vortex-chatbox'); ?></p>
						<p class="description gsm-vtx-color-formats" data-vtx-color-formats aria-live="polite"></p>
					</div>
					<?php gsmVtxField('gsmVtxDesktopSize', __('Chat size on desktop', 'gsm-ai-vortex-chatbox'), ['type' => 'select', 'value' => $s['desktopSize'], 'options' => ['normal' => __('Normal (360 x 560 px)', 'gsm-ai-vortex-chatbox'), 'expanded' => __('Expanded (520 px wide, full height)', 'gsm-ai-vortex-chatbox')], 'help' => __('The visitor can switch with the expand button (the choice is remembered). On phones (up to 600 px wide) the open chat always uses the full screen.', 'gsm-ai-vortex-chatbox')]); ?>
					<?php gsmVtxField('gsmVtxDefaultState', __('Chat on the first visit', 'gsm-ai-vortex-chatbox'), ['type' => 'select', 'value' => $s['defaultState'], 'options' => ['closed' => __('Minimized by Default', 'gsm-ai-vortex-chatbox'), 'open' => __('Open by Default', 'gsm-ai-vortex-chatbox')], 'help' => __('What the visitor does with the chat later is remembered and wins over this.', 'gsm-ai-vortex-chatbox')]); ?>
					<div class="gsm-vtx-field">
						<label for="gsmVtxToggleAnimationTime"><?php esc_html_e('When minimized, seconds between animations (nudge)', 'gsm-ai-vortex-chatbox'); ?></label>
						<div style="display: flex; align-items: center; gap: 10px;">
							<input type="range" name="gsmVtxToggleAnimationTime" id="gsmVtxToggleAnimationTime" value="<?php echo esc_attr($s['nudge']); ?>" step="1" min="1" max="60" style="width: 250px;" oninput="this.nextElementSibling.value = this.value + ' s'" />
							<output style="font-weight: bold; min-width: 40px;"><?php echo $s['nudge'] && is_scalar($s['nudge']) && trim($s['nudge']) !== '' ? esc_attr($s['nudge']) . ' s' : ''; ?></output>
						</div>
						<p class="description"><?php esc_html_e('1 = frequent shakes, 60 = once per minute.', 'gsm-ai-vortex-chatbox'); ?></p>
					</div>
					<?php gsmVtxField('gsmVtxNudgeCount', __('When minimized, how many times it shakes', 'gsm-ai-vortex-chatbox'), ['type' => 'number', 'value' => (string)max(0, intval(get_option('gsmVtxNudgeCount', 0))), 'attrs' => ['min' => '0', 'max' => '99', 'step' => '1'], 'help' => __('Per page view. 0 = keeps shaking while the chat is minimized.', 'gsm-ai-vortex-chatbox')]); ?>
					<div class="gsm-vtx-field">
						<input type="hidden" name="gsmVtxChatSounds" value="0"/>
						<label class="gsm-vtx-check"><input type="checkbox" name="gsmVtxChatSounds" value="1" <?php checked(get_option('gsmVtxChatSounds', '1'), '1'); ?>/> <?php esc_html_e('Chat sounds (opening, sending, new answer, nudge)', 'gsm-ai-vortex-chatbox'); ?></label>
						<p class="description"><?php esc_html_e('The same short, quiet sounds on every GSM Vortex chat (made in the browser, no audio files). Visitors can mute them with the speaker button in the chat header; the choice is remembered. Browsers play sound only after the visitor clicks, taps or types on the page. On by default.', 'gsm-ai-vortex-chatbox'); ?></p>
					</div>
					<div class="gsm-vtx-field">
						<input type="hidden" name="gsmVtxShowThumbs" value="0"/>
						<label class="gsm-vtx-check"><input type="checkbox" name="gsmVtxShowThumbs" value="1" <?php checked(get_option('gsmVtxShowThumbs', '1'), '1'); ?>/> <?php esc_html_e('Show product photos in chat answers (cards with photo, price and "Add to cart")', 'gsm-ai-vortex-chatbox'); ?></label>
					</div>
					<div class="gsm-vtx-field">
						<input type="hidden" name="gsmVtxShowAiBadge" value="0"/>
						<label class="gsm-vtx-check"><input type="checkbox" id="gsmVtxShowAiBadge" name="gsmVtxShowAiBadge" value="1" <?php checked(get_option('gsmVtxShowAiBadge', '1'), '1'); ?>/> <?php esc_html_e('Show the "AI" badge on the chat button', 'gsm-ai-vortex-chatbox'); ?></label>
						<p class="description"><?php esc_html_e('The small "AI" label at the top right of the round chat button. Turn it off if you prefer the button without it.', 'gsm-ai-vortex-chatbox'); ?></p>
					</div>
					<?php # 2.88: words instead of the dots while the AI answers ?>
					<?php gsmVtxField('gsmVtxWaitMode', __('While the AI answers', 'gsm-ai-vortex-chatbox'), ['type' => 'select', 'id' => 'gsmVtxWaitMode', 'value' => get_option('gsmVtxWaitMode', 'dots'), 'options' => ['dots' => __('Three dots', 'gsm-ai-vortex-chatbox'), 'words' => __('Words, one after another', 'gsm-ai-vortex-chatbox')], 'help' => __('Words make the wait feel shorter: the visitor sees what is happening. The answer does not come faster.', 'gsm-ai-vortex-chatbox')]); ?>
					<div class="gsm-vtx-subfields" data-requires-select="gsmVtxWaitMode" data-requires-value="words">
						<?php gsmVtxField('gsmVtxWaitWords', __('Words (comma separated, up to 6)', 'gsm-ai-vortex-chatbox'), ['id' => 'gsmVtxWaitWords', 'value' => get_option('gsmVtxWaitWords', ''), 'placeholder' => 'Looking through the shop..., Checking what is in stock..., Writing your answer...', 'attrs' => ['spellcheck' => 'false'], 'help' => __('Used with "Words". Each one is shown for about 2.5 seconds, the last one stays until the answer arrives. Write them in your shop\'s language; empty = the example in grey.', 'gsm-ai-vortex-chatbox')]); ?>
					</div>
				<?php gsmVtxCardEnd(); ?>

				<?php gsmVtxPositionCard(); // 3.1.47 ?>

				<?php gsmVtxCardStart(__('Greeting', 'gsm-ai-vortex-chatbox'), __('What the visitor sees first when the chat opens.', 'gsm-ai-vortex-chatbox'), ['id' => 'gsm-vtx-card-greeting', 'search' => 'pozdrav naslov dobrodošlica dobrodoslica pitanja placeholder title welcome questions suggestions']); ?>
					<?php gsmVtxField('gsmVtxChatTitle', __('Chat title', 'gsm-ai-vortex-chatbox'), ['value' => get_option('gsmVtxChatTitle', 'AI Assistant')]); ?>
					<?php gsmVtxField('gsmVtxWelcomeMsg', __('Welcome message', 'gsm-ai-vortex-chatbox'), ['value' => get_option('gsmVtxWelcomeMsg', 'Hello!')]); ?>
					<?php gsmVtxField('gsmVtxSuggestions', __('Suggested questions (one per line, up to 4)', 'gsm-ai-vortex-chatbox'), ['type' => 'textarea', 'id' => 'gsmVtxSuggestions', 'class' => 'large-text gsm-vtx-suggestions', 'value' => get_option('gsmVtxSuggestions', ''), 'attrs' => ['spellcheck' => 'false'], 'placeholder' => __("e.g. Which boxing gloves do you recommend?\nDo you deliver to my city?", 'gsm-ai-vortex-chatbox'), 'help' => __('Shown as buttons under the welcome message - one click sends the question. Leave empty to hide.', 'gsm-ai-vortex-chatbox')]); ?>
					<?php gsmVtxField('gsmVtxInputPlaceholder', __('Text in the empty message field (placeholder)', 'gsm-ai-vortex-chatbox'), ['value' => get_option('gsmVtxInputPlaceholder', ''), 'placeholder' => __('e.g. Write your question...', 'gsm-ai-vortex-chatbox')]); ?>
				<?php gsmVtxCardEnd(); ?>

				<?php # 3.1.66 (author 2026-12-09): information line + credit, both under the message field ?>
				<?php gsmVtxCardStart(__('Under the chat', 'gsm-ai-vortex-chatbox'), __('The small lines under the message field: a note that your site\'s prices and terms apply, and the GSM Vortex credit.', 'gsm-ai-vortex-chatbox'), ['id' => 'gsm-vtx-card-under', 'search' => 'informativni odgovori napomena odgovornost potpis autor powered by credit disclaimer information note liability terms footer']); ?>
					<?php foreach (gsmVtxTexts() as $textOption => $text): if (($text['feature'] ?? '') !== 'under') continue; ?>
						<?php gsmVtxField($textOption, $text['label'], ['id' => $textOption, 'value' => get_option($textOption, ''), 'default' => '', 'placeholder' => gsmVtxEnglishTextDefaults()[$textOption] ?? '', 'help' => $text['help']]); ?>
					<?php endforeach; ?>
					<?php gsmVtxField('gsmVtxCredit', __('Credit line', 'gsm-ai-vortex-chatbox'), ['type' => 'select', 'id' => 'gsmVtxCredit', 'value' => gsmVtxCredit(), 'options' => gsmVtxCreditChoices(), 'default' => 'author', 'help' => __('A small link to GSM Vortex under the chat (nofollow). Thank you for keeping it - it helps other shops find us.', 'gsm-ai-vortex-chatbox')]); ?>
				<?php gsmVtxCardEnd(); ?>

				<?php gsmVtxCardStart(__('Add to cart', 'gsm-ai-vortex-chatbox'), __('The button under products in the answers and its text after adding.', 'gsm-ai-vortex-chatbox'), ['woo' => true, 'id' => 'gsm-vtx-card-atc', 'search' => 'korpa dodaj dugme cart add button']); ?>
					<?php gsmVtxField('gsmVtxAtcBtnLabel', __('"Add to cart" button', 'gsm-ai-vortex-chatbox'), ['value' => $s['atcLabel']]); ?>
					<?php gsmVtxField('gsmVtxAtcSuccessMsg', __('After adding', 'gsm-ai-vortex-chatbox'), ['value' => $s['atcSuccess']]); ?>
				<?php gsmVtxCardEnd(); ?>

				<?php gsmVtxCardStart(__('Button tooltips', 'gsm-ai-vortex-chatbox'), __('Small labels shown on mouse over the chat buttons (and read by screen readers).', 'gsm-ai-vortex-chatbox'), ['id' => 'gsm-vtx-card-tooltips', 'advanced' => true, 'search' => 'dugmad tooltip natpisi pošalji obriši umanji proširi posalji obrisi zvuk zvučnik zvucnik buttons send clear minimize expand sound speaker mute audio']); ?>
					<?php gsmVtxField('gsmVtxSendBtnText', __('Send button', 'gsm-ai-vortex-chatbox'), ['value' => $s['sendBtn'], 'default' => 'Send', 'help' => __('The send button shows an icon - this text is its tooltip and the label for screen readers.', 'gsm-ai-vortex-chatbox')]); ?>
					<?php gsmVtxField('gsmVtxClrChatText', __('New conversation (clear chat)', 'gsm-ai-vortex-chatbox'), ['value' => $s['clearChat'], 'default' => 'Clear Chat']); ?>
					<?php gsmVtxField('gsmVtxMinimizeChat', __('Minimize', 'gsm-ai-vortex-chatbox'), ['value' => $s['minimize'], 'default' => 'Minimize Chat']); ?>
					<?php gsmVtxField('gsmVtxExpandChat', __('Expand / restore (desktop only)', 'gsm-ai-vortex-chatbox'), ['value' => $s['expand'], 'default' => 'Expand / restore chat']); ?>
					<?php foreach (gsmVtxTexts() as $textOption => $text): if (($text['feature'] ?? '') !== 'tooltips') continue; ?>
						<?php gsmVtxField($textOption, $text['label'], ['id' => $textOption, 'value' => get_option($textOption, ''), 'default' => '', 'placeholder' => gsmVtxEnglishTextDefaults()[$textOption] ?? '', 'help' => $text['help']]); ?>
					<?php endforeach; ?>
				<?php gsmVtxCardEnd(); ?>

				<?php gsmVtxCardStart(__('Chat texts', 'gsm-ai-vortex-chatbox'), __('Texts the customer sees in the chat - type them in your shop\'s language. An empty field uses the default (grey in the field), translated to the site language when a translation exists.', 'gsm-ai-vortex-chatbox'), ['woo' => true, 'id' => 'gsm-vtx-card-texts', 'advanced' => true, 'search' => 'tekstovi prevod korpa pregled korpe nema na stanju izaberi opciju texts translation']); ?>
					<div class="gsm-vtx-texts">
						<?php $englishDefaults = gsmVtxEnglishTextDefaults(); ?>
						<?php foreach (gsmVtxTexts() as $textOption => $text): if (!empty($text['feature'])) continue; ?>
							<?php gsmVtxField($textOption, $text['label'], ['id' => $textOption, 'value' => get_option($textOption, ''), 'default' => '', 'placeholder' => $englishDefaults[$textOption], 'help' => $text['help']]); ?>
						<?php endforeach; ?>
					</div>
				<?php gsmVtxCardEnd(); ?>
			</div>
			<div class="gsm-vtx-ui-side"><?php # 3.1.62: on wide screens the right column (where am I) moves here, above the preview ?>
				<div class="gsm-vtx-nav-slot" data-vtx-nav-slot></div>
				<?php gsmVtxSettingsPreview(); ?>
			</div>
		</div>
	</div>
	<?php
}

/**
 * 3.1.62 Languages (was the "Languages" panel in the page header + the Translations card of the UI tab)
 */
function gsmVtxSettingsTabLanguages() {
	?>
	<div id="gsm-tab-languages" class="gsm-vtx-tab-content">
		<h3 class="gsm-vtx-section-title"><?php esc_html_e('Languages', 'gsm-ai-vortex-chatbox'); ?></h3>
		<?php if (current_user_can('manage_options') && function_exists('gsmVtxLanguagesPanelHtml')): ?>
			<?php gsmVtxCardStart(__('Languages', 'gsm-ai-vortex-chatbox'), __('The plugin language, the languages of your site and the languages the chat speaks with customers. Saved with its own button.', 'gsm-ai-vortex-chatbox'), ['id' => 'gsm-vtx-card-languages', 'search' => 'jezik jezici sajta kupaca ekavica ijekavica language languages site customer serbian variant']); ?>
				<?php echo wp_kses(gsmVtxLanguagesPanelHtml(true), gsmVtxAllowedHtml()); ?>
			<?php gsmVtxCardEnd(); ?>
		<?php endif; ?>
		<?php gsmVtxTranslationsCard(); /* 3.1.57 */ ?>
	</div>
	<?php
}

/**
 * Features (2.75): new functions of the plugin - each one is OFF by default (author's rule) and its card says what it does,
 * what the customer sees and what is saved. 3.1.62: in groups (sales / contact / on your site); "Chat knows the page"
 * moved to Knowledge, the consent card to Protection
 */
function gsmVtxSettingsTabFeatures() {
	?>
	<div id="gsm-tab-features" class="gsm-vtx-tab-content">
		<h3 class="gsm-vtx-section-title"><?php esc_html_e('Features', 'gsm-ai-vortex-chatbox'); ?></h3>
		<p class="description"><?php esc_html_e('Extra functions of the chat. Every feature is off until you turn it on.', 'gsm-ai-vortex-chatbox'); ?></p>

		<h4 class="gsm-vtx-group-title"><?php esc_html_e('Sales', 'gsm-ai-vortex-chatbox'); ?></h4>
		<?php gsmVtxCardStart(__('Inquiry to the seller', 'gsm-ai-vortex-chatbox'), __('When the customer bargains (discount, larger quantity, group offer), asks for a product that is not in stock or wants a person, the chat offers to send an inquiry - it writes the inquiry for the customer, who can change it.', 'gsm-ai-vortex-chatbox'), ['id' => 'gsm-vtx-feature-inquiry', 'search' => 'upit prodavcu kontakt popust cenkanje grupna ponuda nema na stanju inquiry seller contact discount bulk']); ?>
			<div class="gsm-vtx-field">
				<input type="hidden" name="gsmVtxInquiry" value="0"/>
				<label class="gsm-vtx-check"><input type="checkbox" name="gsmVtxInquiry" id="gsmVtxInquiry" value="1" <?php checked(gsmVtxInquiryEnabled()); ?>/> <?php esc_html_e('Offer an inquiry to the seller in the chat', 'gsm-ai-vortex-chatbox'); ?></label>
				<p class="description"><?php esc_html_e('The customer sees a button under the answer and a small form: the inquiry, name (optional), email or phone (one is required) and consent. The seller gets an email right away with the inquiry, the contact and the relevant messages; the customer never sees the seller\'s address. Saved for Statistics only with logging on. Off: the chat recommends the shop\'s phone / email as before.', 'gsm-ai-vortex-chatbox'); ?></p>
			</div>
			<div class="gsm-vtx-subfields" data-requires="gsmVtxInquiry">
				<div class="gsm-vtx-mail-layout">
					<div class="gsm-vtx-mail-fields">
						<?php gsmVtxField('gsmVtxInquiryEmail', __('Send inquiries to', 'gsm-ai-vortex-chatbox'), ['value' => get_option('gsmVtxInquiryEmail', ''), 'placeholder' => gsmVtxReportDefaultRecipient(), 'help' => __('Empty: where the shop\'s new-order emails go. More addresses: comma between them.', 'gsm-ai-vortex-chatbox')]); ?>
						<?php gsmVtxField('gsmVtxInquiryMailLang', __('Email language', 'gsm-ai-vortex-chatbox'), ['id' => 'gsmVtxInquiryMailLang', 'type' => 'select', 'value' => gsmVtxInquiryMailLocale(), 'options' => gsmVtxMailLocales(), 'help' => __('Language of the email the seller gets (the customer\'s inquiry stays as they wrote it). Translations are in the plugin\'s languages folder (.po / .mo) - a new one shows up here by itself.', 'gsm-ai-vortex-chatbox')]); ?>
						<?php gsmVtxField('gsmVtxInquiryMailTheme', __('Email look', 'gsm-ai-vortex-chatbox'), ['id' => 'gsmVtxInquiryMailTheme', 'type' => 'select', 'value' => get_option('gsmVtxInquiryMailTheme', ''), 'options' => gsmVtxMailThemeChoices(), 'help' => __('"Same as the admin theme" follows the Theme button at the top (dark mode = dark email; light and auto = light email).', 'gsm-ai-vortex-chatbox')]); ?>
					</div>
					<div class="gsm-vtx-mail-preview" data-nonce="<?php echo esc_attr(wp_create_nonce('gsm_vtx_inquiry_mail_preview')); ?>">
						<div class="gsm-vtx-mail-preview-subject"><span><?php esc_html_e('Subject', 'gsm-ai-vortex-chatbox'); ?>:</span> <strong></strong></div>
						<iframe title="<?php esc_attr_e('Email preview', 'gsm-ai-vortex-chatbox'); ?>" sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox"></iframe>
						<p class="description"><?php esc_html_e('Live preview with an example inquiry. The language is saved with "Save Changes".', 'gsm-ai-vortex-chatbox'); ?></p>
					</div>
				</div>
				<details class="gsm-vtx-inquiry-texts"><summary><?php esc_html_e('Texts the customer sees', 'gsm-ai-vortex-chatbox'); ?></summary>
					<div class="gsm-vtx-texts">
						<?php foreach (gsmVtxTexts() as $textOption => $text): if (($text['feature'] ?? '') !== 'inquiry') continue; ?>
							<?php gsmVtxField($textOption, $text['label'], ['id' => $textOption, 'value' => get_option($textOption, ''), 'placeholder' => gsmVtxEnglishTextDefaults()[$textOption], 'help' => $text['help']]); ?>
						<?php endforeach; ?>
					</div>
				</details>
			</div>
		<?php gsmVtxCardEnd(); ?>

		<?php gsmVtxCardStart(__('Waiting list - notify me when it is back', 'gsm-ai-vortex-chatbox'), __('When a customer asks for a product that is out of stock, the chat offers to leave an email. The seller is told right away who waits for what; the customer gets one email automatically when the product is back in stock.', 'gsm-ai-vortex-chatbox'), ['woo' => true, 'id' => 'gsm-vtx-feature-waitlist', 'search' => 'lista čekanja lista cekanja javi mi kad stigne nema na stanju obaveštenje obavestenje waiting list waitlist back in stock notify']); ?>
			<div class="gsm-vtx-field">
				<input type="hidden" name="gsmVtxWaitlist" value="0"/>
				<label class="gsm-vtx-check"><input type="checkbox" name="gsmVtxWaitlist" id="gsmVtxWaitlist" value="1" <?php checked(get_option('gsmVtxWaitlist', '0'), '1'); ?>/> <?php esc_html_e('Offer "Notify me when it is back" for products that are out of stock', 'gsm-ai-vortex-chatbox'); ?></label>
				<p class="description"><?php esc_html_e('The customer leaves only an email (and agrees to it) - only in the chat. Saved: product, email, date, language of the site. Menu "Waiting list" shows who waits for what and since when; Reports can include it. Entries are deleted after the days below.', 'gsm-ai-vortex-chatbox'); ?></p>
			</div>
			<div class="gsm-vtx-subfields" data-requires="gsmVtxWaitlist">
				<div class="gsm-vtx-mail-layout">
					<div class="gsm-vtx-mail-fields">
						<?php gsmVtxField('gsmVtxWaitlistDays', __('Keep entries for (days)', 'gsm-ai-vortex-chatbox'), ['type' => 'number', 'value' => gsmVtxWaitlistDays(), 'attrs' => ['min' => '1', 'max' => '365'], 'help' => __('Waiting: deleted this many days after joining. Notified: this many days after the email (so "bought after the email" can be counted).', 'gsm-ai-vortex-chatbox')]); ?>
						<?php gsmVtxField('gsmVtxWaitlistEmail', __('Tell the seller at', 'gsm-ai-vortex-chatbox'), ['value' => get_option('gsmVtxWaitlistEmail', ''), 'placeholder' => gsmVtxInquiryRecipients(), 'help' => __('Empty: the same addresses as the inquiries (or where new-order emails go). More addresses: comma between them.', 'gsm-ai-vortex-chatbox')]); ?>
						<?php gsmVtxField('gsmVtxWaitlistMailTheme', __('Email look', 'gsm-ai-vortex-chatbox'), ['id' => 'gsmVtxWaitlistMailTheme', 'type' => 'select', 'value' => get_option('gsmVtxWaitlistMailTheme', 'shop:light'), 'options' => gsmVtxMailThemeChoices(), 'help' => __('For both emails - to the customer and to the seller (the switch above the preview shows each). The customer\'s email is in the language of the site they used.', 'gsm-ai-vortex-chatbox')]); ?>
					</div>
					<div class="gsm-vtx-mail-preview gsm-vtx-waitlist-preview" data-nonce="<?php echo esc_attr(wp_create_nonce('gsm_vtx_waitlist_mail_preview')); ?>">
						<div class="gsm-vtx-preview-head"><span class="gsm-vtx-preview-devices" role="group" aria-label="<?php esc_attr_e('Email', 'gsm-ai-vortex-chatbox'); ?>">
							<button type="button" class="is-on" data-which="customer"><?php esc_html_e('To the customer', 'gsm-ai-vortex-chatbox'); ?></button>
							<button type="button" data-which="seller"><?php esc_html_e('To the seller', 'gsm-ai-vortex-chatbox'); ?></button>
						</span></div>
						<div class="gsm-vtx-mail-preview-subject"><span><?php esc_html_e('Subject', 'gsm-ai-vortex-chatbox'); ?>:</span> <strong></strong></div>
						<iframe title="<?php esc_attr_e('Email preview', 'gsm-ai-vortex-chatbox'); ?>" sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox"></iframe>
						<p class="description"><?php esc_html_e('Live preview with a product of the shop.', 'gsm-ai-vortex-chatbox'); ?></p>
					</div>
				</div>
				<details class="gsm-vtx-inquiry-texts"><summary><?php esc_html_e('Texts the customer sees', 'gsm-ai-vortex-chatbox'); ?></summary>
					<div class="gsm-vtx-texts">
						<?php foreach (gsmVtxTexts() as $textOption => $text): if (($text['feature'] ?? '') !== 'waitlist') continue; ?>
							<?php gsmVtxField($textOption, $text['label'], ['id' => $textOption, 'value' => get_option($textOption, ''), 'placeholder' => gsmVtxEnglishTextDefaults()[$textOption], 'help' => $text['help']]); ?>
						<?php endforeach; ?>
					</div>
				</details>
			</div>
		<?php gsmVtxCardEnd(); ?>

		<?php gsmVtxCardStart(__('Order status in the chat', 'gsm-ai-vortex-chatbox'), __('The customer enters the order number and the email used for the order and gets the order status from WooCommerce - nothing else.', 'gsm-ai-vortex-chatbox'), ['woo' => true, 'id' => 'gsm-vtx-feature-order', 'search' => 'status porudžbine porudzbine narudžbina gde je moja porudžbina order status tracking']); ?>
			<div class="gsm-vtx-field">
				<input type="hidden" name="gsmVtxOrderStatus" value="0"/>
				<label class="gsm-vtx-check"><input type="checkbox" name="gsmVtxOrderStatus" id="gsmVtxOrderStatus" value="1" <?php checked(get_option('gsmVtxOrderStatus', '0'), '1'); ?>/> <?php esc_html_e('Let customers check the status of their order in the chat', 'gsm-ai-vortex-chatbox'); ?></label>
				<p class="description"><?php esc_html_e('The check is done by the site, not by the AI: the number AND the email must match. Only the status is shown (e.g. "Processing") - no address, items, totals or dates. A wrong number, a wrong email or no order give the same message. At most 5 checks per hour per visitor; the email is not saved.', 'gsm-ai-vortex-chatbox'); ?></p>
			</div>
			<div class="gsm-vtx-subfields" data-requires="gsmVtxOrderStatus">
				<details class="gsm-vtx-inquiry-texts"><summary><?php esc_html_e('Texts the customer sees', 'gsm-ai-vortex-chatbox'); ?></summary>
					<div class="gsm-vtx-texts">
						<?php foreach (gsmVtxTexts() as $textOption => $text): if (($text['feature'] ?? '') !== 'order') continue; ?>
							<?php gsmVtxField($textOption, $text['label'], ['id' => $textOption, 'value' => get_option($textOption, ''), 'placeholder' => gsmVtxEnglishTextDefaults()[$textOption], 'help' => $text['help']]); ?>
						<?php endforeach; ?>
					</div>
				</details>
			</div>
		<?php gsmVtxCardEnd(); ?>

		<h4 class="gsm-vtx-group-title"><?php esc_html_e('Contact', 'gsm-ai-vortex-chatbox'); ?></h4>
		<?php gsmVtxCardStart(__('Talk to the seller', 'gsm-ai-vortex-chatbox'), __('The customer opens WhatsApp or Viber with a ready message - their last question and the page they are on. Button in the chat header; the chat also offers it when the customer wants a person.', 'gsm-ai-vortex-chatbox'), ['id' => 'gsm-vtx-feature-talk', 'search' => 'pričaj sa prodavcem whatsapp viber telefon kontakt talk seller phone']); ?>
			<div class="gsm-vtx-field-row">
				<div class="gsm-vtx-field">
					<input type="hidden" name="gsmVtxTalkWhatsApp" value="0"/>
					<label class="gsm-vtx-check"><input type="checkbox" name="gsmVtxTalkWhatsApp" value="1" <?php checked(get_option('gsmVtxTalkWhatsApp', '0'), '1'); ?>/> WhatsApp</label>
				</div>
				<div class="gsm-vtx-field">
					<input type="hidden" name="gsmVtxTalkViber" value="0"/>
					<label class="gsm-vtx-check"><input type="checkbox" name="gsmVtxTalkViber" value="1" <?php checked(get_option('gsmVtxTalkViber', '0'), '1'); ?>/> Viber</label>
				</div>
			</div>
			<p class="description"><?php esc_html_e('Nothing is sent by the site - the customer\'s own app opens with the message, the customer sends it. No AI call. Viber does not fill the text on every device, so the message is also copied for pasting.', 'gsm-ai-vortex-chatbox'); ?></p>
			<div class="gsm-vtx-field-row">
				<?php
				# the number really used (also from a shortcode) under each field
				$used = function ($option) { $v = (string)get_option($option, ''); if ($v === '') return ''; $d = gsmVtxTalkDigits($v); return $d ? ' ' . sprintf(/* translators: %s: phone number as it will be used */ __('Used: %s', 'gsm-ai-vortex-chatbox'), gsmVtxTalkReadable($d)) : ' ' . __('Not a valid number - check it.', 'gsm-ai-vortex-chatbox'); };
				gsmVtxField('gsmVtxTalkPhone', __('Phone number (WhatsApp and Viber)', 'gsm-ai-vortex-chatbox'), ['value' => get_option('gsmVtxTalkPhone', ''), 'placeholder' => '+381 60 123 4567', 'attrs' => ['spellcheck' => 'false'], 'help' => __('A number (a local one gets the shop country\'s code) or a shortcode that prints it, e.g. [telephone].', 'gsm-ai-vortex-chatbox') . $used('gsmVtxTalkPhone')]);
				gsmVtxField('gsmVtxTalkViberPhone', __('Other number for Viber (optional)', 'gsm-ai-vortex-chatbox'), ['value' => get_option('gsmVtxTalkViberPhone', ''), 'placeholder' => __('same as above', 'gsm-ai-vortex-chatbox'), 'attrs' => ['spellcheck' => 'false'], 'help' => __('Only if Viber uses a different number. A number or a shortcode.', 'gsm-ai-vortex-chatbox') . $used('gsmVtxTalkViberPhone')]);
				?>
			</div>
			<?php gsmVtxField('gsmVtxTalkHours', __('Working hours / note (WhatsApp and Viber)', 'gsm-ai-vortex-chatbox'), ['type' => 'textarea', 'rows' => 2, 'value' => get_option('gsmVtxTalkHours', ''), 'placeholder' => __('e.g. Weekdays 9-17h, Saturday 9-14h. We usually reply within a few minutes.', 'gsm-ai-vortex-chatbox'), 'help' => __('Shown above the WhatsApp / Viber buttons, in your words. Empty = not shown.', 'gsm-ai-vortex-chatbox')]); ?>
			<details class="gsm-vtx-inquiry-texts"><summary><?php esc_html_e('Texts the customer sees', 'gsm-ai-vortex-chatbox'); ?></summary>
				<div class="gsm-vtx-texts">
					<?php foreach (gsmVtxTexts() as $textOption => $text): if (($text['feature'] ?? '') !== 'talk') continue; ?>
						<?php gsmVtxField($textOption, $text['label'], ['id' => $textOption, 'value' => get_option($textOption, ''), 'placeholder' => gsmVtxEnglishTextDefaults()[$textOption], 'help' => $text['help']]); ?>
					<?php endforeach; ?>
				</div>
			</details>
		<?php gsmVtxCardEnd(); ?>

		<h4 class="gsm-vtx-group-title"><?php esc_html_e('On your site', 'gsm-ai-vortex-chatbox'); ?></h4>
		<?php $searchMode = gsmVtxSearchMode(); $texts = gsmVtxTexts(); $english = gsmVtxEnglishTextDefaults(); ?>
		<?php gsmVtxCardStart(__('Site search uses the chat', 'gsm-ai-vortex-chatbox'), __('The search field of your site leads visitors to the chat, which understands whole questions ("gloves for beginners up to 3000"), word endings and typing without diacritics.', 'gsm-ai-vortex-chatbox'), ['id' => 'gsm-vtx-feature-search', 'search' => 'pretraga sajta polje za pretragu chat umesto pretrage site search field replace suggest']); ?>
			<div class="gsm-vtx-field">
				<?php foreach (['off' => [__('Off', 'gsm-ai-vortex-chatbox'), __('The site search works as before.', 'gsm-ai-vortex-chatbox')],
					'suggest' => [__('Suggest the chat', 'gsm-ai-vortex-chatbox') . ' (' . __('recommended', 'gsm-ai-vortex-chatbox') . ')', __('While the visitor types in the search field, a row "Ask the assistant: ..." appears under it; one click asks the chat. Enter still searches the site. If your theme already shows its own suggestions while typing and you want to keep them, leave this feature off.', 'gsm-ai-vortex-chatbox')],
					'replace' => [__('Replace the search with the chat', 'gsm-ai-vortex-chatbox'), __('A click on the search field opens the chat with the cursor ready - the visitor types the question there. The chat shows a link "Show regular search results" for exact names or product codes.', 'gsm-ai-vortex-chatbox')]] as $mode => $info): ?>
					<label class="gsm-vtx-check gsm-vtx-radio-block"><input type="radio" name="gsmVtxSearchMode" value="<?php echo esc_attr($mode); ?>" <?php checked($searchMode, $mode); ?>> <span><strong><?php echo esc_html($info[0]); ?></strong><br><span class="description"><?php echo esc_html($info[1]); ?></span></span></label>
				<?php endforeach; ?>
				<p class="description"><?php esc_html_e('Every question sent to the chat is an AI request (uses your AI account) - with "Replace" every search becomes one. Bots still cannot use the chat. Conversations started from the search are counted in Statistics.', 'gsm-ai-vortex-chatbox'); ?></p>
			</div>
			<div class="gsm-vtx-subfields" data-requires-radio="gsmVtxSearchMode">
				<div class="gsm-vtx-field-row">
					<?php gsmVtxField('gsmVtxSearchAskText', $texts['gsmVtxSearchAskText']['label'], ['value' => get_option('gsmVtxSearchAskText', ''), 'placeholder' => $english['gsmVtxSearchAskText'], 'help' => $texts['gsmVtxSearchAskText']['help']]); ?>
					<?php gsmVtxField('gsmVtxSearchClassicText', $texts['gsmVtxSearchClassicText']['label'], ['value' => get_option('gsmVtxSearchClassicText', ''), 'placeholder' => $english['gsmVtxSearchClassicText'], 'help' => $texts['gsmVtxSearchClassicText']['help']]); ?>
				</div>
				<?php gsmVtxField('gsmVtxSearchSelector', __('Search field (CSS selector)', 'gsm-ai-vortex-chatbox'), ['value' => get_option('gsmVtxSearchSelector', ''), 'placeholder' => gsmVtxSearchSelectorDefault(), 'help' => __('Leave empty: every search field named "s" (WordPress, WooCommerce and most themes). Change only if your theme\'s search field is not found.', 'gsm-ai-vortex-chatbox'), 'attrs' => ['spellcheck' => 'false']]); ?>
			</div>
		<?php gsmVtxCardEnd(); ?>

		<?php gsmVtxCardStart(__('FAQ for the admin', 'gsm-ai-vortex-chatbox'), __('Pages and products visitors keep asking the chat about are listed in GSM Vortex > FAQ, with their questions by topic and an AI suggestion of the missing answers - you add them to the page yourself.', 'gsm-ai-vortex-chatbox'), ['id' => 'gsm-vtx-feature-faq', 'search' => 'faq pitanja kupaca česta pitanja cesta pitanja nedostaje informacija customer questions missing information']); ?>
			<div class="gsm-vtx-field">
				<input type="hidden" name="gsmVtxFaq" value="0"/>
				<label class="gsm-vtx-check"><input type="checkbox" name="gsmVtxFaq" id="gsmVtxFaq" value="1" <?php checked(gsmVtxFaqEnabled()); ?>/> <?php esc_html_e('Collect the questions per page / product and show the FAQ', 'gsm-ai-vortex-chatbox'); ?></label>
				<p class="description"><?php esc_html_e('A question belongs to the page it was asked on and to the item the answer is about (any post type). When enough visitors asked about an item, the AI reads the page once and sorts the questions: already on the page, missing, or not for this page - you only see what is missing (one short AI call per item). Saved only with statistics logging on; the plugin never changes your pages. When turned on, conversations of the last 90 days are read once. Works best with "Chat knows the page".', 'gsm-ai-vortex-chatbox'); ?></p>
			</div>
			<div class="gsm-vtx-subfields" data-requires="gsmVtxFaq">
				<?php gsmVtxField('gsmVtxFaqThreshold', __('Show an item when this many different visitors asked', 'gsm-ai-vortex-chatbox'), ['type' => 'number', 'value' => gsmVtxFaqThreshold(), 'attrs' => ['min' => '2', 'max' => '50'], 'help' => __('2 - 50, default 3. One visitor asking five times counts once.', 'gsm-ai-vortex-chatbox')]); ?>
			</div>
		<?php gsmVtxCardEnd(); ?>
	</div>
	<?php
}

/**
 * 3.1.62 Protection: bots, limits, privacy, test visitors, what visitors see on errors, what is saved
 */
function gsmVtxSettingsTabSecurity($s) {
	?>
	<div id="gsm-tab-security" class="gsm-vtx-tab-content">
		<h3 class="gsm-vtx-section-title"><?php esc_html_e('Protection', 'gsm-ai-vortex-chatbox'); ?></h3>
		<?php gsmVtxCardStart(__('reCAPTCHA v3', 'gsm-ai-vortex-chatbox'), __('Invisible check that the visitor is a person - bots do not spend your AI credit.', 'gsm-ai-vortex-chatbox'), ['id' => 'gsm-vtx-card-recaptcha', 'search' => 'zaštita zastita botovi recaptcha ključ kljuc bots protection keys']); ?>
			<?php gsmVtxRenderRecaptchaHelp(); ?>
			<div class="gsm-vtx-recaptcha-box">
				<label><?php esc_html_e('API Key:', 'gsm-ai-vortex-chatbox'); ?></label><br>
				<input type="text" name="gsmVtxRecaptchaAPIkey" value="<?php echo esc_attr($s['recaptchaKey']); ?>" class="regular-text gsm-vtx-field-site-key"><br><br>
				<label><?php esc_html_e('Secret Key:', 'gsm-ai-vortex-chatbox'); ?></label><br>
				<input type="password" name="gsmVtxRecaptchaSECRETkey" value="<?php echo esc_attr($s['recaptchaSecret']); ?>" class="regular-text gsm-vtx-field-secret-key"><br><br>
				<button type="button" class="button gsm-vtx-test-recaptcha"><?php esc_html_e('Test keys', 'gsm-ai-vortex-chatbox'); ?></button>
				<span class="gsm-vtx-test-result" aria-live="polite"></span>
			</div>
		<?php gsmVtxCardEnd(); ?>

		<?php gsmVtxCardStart(__('Hourly limit', 'gsm-ai-vortex-chatbox'), __('How many questions one visitor may ask per hour, and what the visitor sees after that.', 'gsm-ai-vortex-chatbox'), ['id' => 'gsm-vtx-card-hourly', 'search' => 'limit broj pitanja sat rate limit hourly']); ?>
			<?php gsmVtxField('gsmVtxHourlyRate', __('Requests per hour', 'gsm-ai-vortex-chatbox'), ['type' => 'number', 'value' => (int)$s['hourlyRate']]); ?>
			<?php gsmVtxField('gsmVtxHourlyRateMsg', __('Message when the limit is reached', 'gsm-ai-vortex-chatbox'), ['value' => $s['hourlyRateMsg']]); ?>
		<?php gsmVtxCardEnd(); ?>

		<?php
		$consentMode = get_option('gsmVtxConsentMode', 'off');
		# which banner "Automatic" finds on this site (shown even while the feature is off)
		add_filter('pre_option_gsmVtxConsentMode', $forceAuto = function () { return 'auto'; });
		$autoRule = gsmVtxConsentRule(); remove_filter('pre_option_gsmVtxConsentMode', $forceAuto);
		?>
		<?php gsmVtxCardStart(__('Privacy: the chat waits for consent', 'gsm-ai-vortex-chatbox'), __('Nothing is asked or saved until the visitor accepts your site\'s cookie / privacy banner. Until then the chat button is dimmed and a click shows the banner again.', 'gsm-ai-vortex-chatbox'), ['id' => 'gsm-vtx-feature-consent', 'search' => 'privatnost gdpr kolačići kolacici saglasnost baner age gate privacy consent cookies banner']); ?>
			<div class="gsm-vtx-field">
				<?php foreach (['off' => [__('Off', 'gsm-ai-vortex-chatbox'), __('The chat works without waiting for a banner (as before).', 'gsm-ai-vortex-chatbox')],
					'auto' => [__('Automatic', 'gsm-ai-vortex-chatbox') . ' (' . __('recommended', 'gsm-ai-vortex-chatbox') . ')', $autoRule ? sprintf(/* translators: %s: cookie banner name */ __('Found on this site: %s banner.', 'gsm-ai-vortex-chatbox'), $autoRule['name']) : __('No known banner found on this site (Basel theme popup, Cookie Notice) - use "Custom" or leave it off.', 'gsm-ai-vortex-chatbox')],
					'custom' => [__('Custom banner', 'gsm-ai-vortex-chatbox'), __('For another banner: the cookie it saves when the visitor accepts.', 'gsm-ai-vortex-chatbox')]] as $mode => $info): ?>
					<label class="gsm-vtx-check gsm-vtx-radio-block"><input type="radio" name="gsmVtxConsentMode" value="<?php echo esc_attr($mode); ?>" <?php checked($consentMode, $mode); ?>> <span><strong><?php echo esc_html($info[0]); ?></strong><br><span class="description"><?php echo esc_html($info[1]); ?></span></span></label>
				<?php endforeach; ?>
				<p class="description"><?php esc_html_e('With consent required the site also refuses chat messages, inquiries and order checks sent without it.', 'gsm-ai-vortex-chatbox'); ?></p>
			</div>
			<div class="gsm-vtx-field-row">
				<?php gsmVtxField('gsmVtxConsentCookie', __('Custom: cookie name', 'gsm-ai-vortex-chatbox'), ['value' => get_option('gsmVtxConsentCookie', ''), 'placeholder' => 'cookie_consent', 'help' => __('A * at the end = any ending (e.g. my_consent_*).', 'gsm-ai-vortex-chatbox'), 'attrs' => ['spellcheck' => 'false']]); ?>
				<?php gsmVtxField('gsmVtxConsentValue', __('Custom: value when accepted', 'gsm-ai-vortex-chatbox'), ['value' => get_option('gsmVtxConsentValue', ''), 'placeholder' => 'accepted', 'help' => __('Empty = the cookie exists.', 'gsm-ai-vortex-chatbox')]); ?>
				<?php gsmVtxField('gsmVtxConsentBanner', __('Custom: banner (CSS selector)', 'gsm-ai-vortex-chatbox'), ['value' => get_option('gsmVtxConsentBanner', ''), 'placeholder' => '#cookie-banner', 'help' => __('Shown again when the visitor clicks the dimmed chat.', 'gsm-ai-vortex-chatbox'), 'attrs' => ['spellcheck' => 'false']]); ?>
			</div>
			<?php gsmVtxField('gsmVtxHideWhile', __('Hide the chat while this is on screen (CSS selector)', 'gsm-ai-vortex-chatbox'), ['value' => get_option('gsmVtxHideWhile', ''), 'placeholder' => '.age-gate', 'help' => __('E.g. an age check that must stay on top: the chat is hidden while it is visible. Empty = never hidden.', 'gsm-ai-vortex-chatbox'), 'attrs' => ['spellcheck' => 'false']]); ?>
			<?php $adultMode = get_option('gsmVtxAdultOnly', 'none'); $adultCats = array_map('intval', (array)get_option('gsmVtxAdultCats', [])); $adultWooOff = !taxonomy_exists('product_cat'); # 2.84: dimmed without WooCommerce ?>
			<div class="gsm-vtx-woo-part<?php echo $adultWooOff ? ' is-woo-off' : ''; ?>"<?php echo $adultWooOff ? ' inert' : ''; ?>>
			<?php if ($adultWooOff) echo wp_kses(gsmVtxWooTag(), ['span' => ['class' => true, 'title' => true]]); ?>
			<?php gsmVtxField('gsmVtxAdultOnly', __('Products for adults only (18+)', 'gsm-ai-vortex-chatbox'), ['type' => 'select', 'value' => $adultMode, 'options' => ['none' => __('None', 'gsm-ai-vortex-chatbox'), 'all' => __('The whole shop', 'gsm-ai-vortex-chatbox'), 'cats' => __('Chosen categories (and their subcategories)', 'gsm-ai-vortex-chatbox')], 'help' => __('The chat never asks for the age. Only when a visitor says or shows they are under 18, it does not help them buy these products. Alcohol, tobacco and vapes are recognized even without this setting.', 'gsm-ai-vortex-chatbox')]); ?>
			<div class="gsm-vtx-field gsm-vtx-adult-cats">
				<label for="gsmVtxAdultCats"><?php esc_html_e('Categories for adults only', 'gsm-ai-vortex-chatbox'); ?></label>
				<select name="gsmVtxAdultCats[]" id="gsmVtxAdultCats" multiple size="6" class="gsm-vtx-multiselect">
					<?php foreach ($adultWooOff ? [] : get_terms(['taxonomy' => 'product_cat', 'hide_empty' => false, 'parent' => 0]) as $term): ?>
						<option value="<?php echo (int)$term->term_id; ?>" <?php selected(in_array((int)$term->term_id, $adultCats, true)); ?>><?php echo esc_html($term->name); ?></option>
					<?php endforeach; ?>
				</select>
				<input type="hidden" name="gsmVtxAdultCats[]" value="0"/>
				<p class="description"><?php esc_html_e('Used with "Chosen categories". Ctrl / Cmd + click selects more than one.', 'gsm-ai-vortex-chatbox'); ?></p>
			</div>
			</div>
		<?php gsmVtxCardEnd(); ?>

		<?php gsmVtxCardStart(__('Test visitors', 'gsm-ai-vortex-chatbox'), __('Your own and your testers\' IP addresses: their conversations are saved and can be viewed (Statistics > Test conversations), but they are not in any number, report or "Stopped before the AI" counter, and they are never stopped after blocked answers - a security audit can send all its attacks.', 'gsm-ai-vortex-chatbox'), ['id' => 'gsm-vtx-card-test-visitors', 'search' => 'test testiranje ip adresa kolega audit tester test visitors ip address']); ?>
			<?php $myIp = sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'] ?? '')); ?>
			<?php gsmVtxField('gsmVtxTestIps', __('IP addresses (one per line)', 'gsm-ai-vortex-chatbox'), ['type' => 'textarea', 'id' => 'gsmVtxTestIps', 'class' => 'large-text', 'value' => (string)get_option('gsmVtxTestIps', ''), 'placeholder' => "188.120.106.66\n87.116.133.70", 'attrs' => ['spellcheck' => 'false'], 'rows' => 4, 'help' => __('Exact addresses only - not ranges: a range would also hide real customers of the same mobile operator. Mobile and home addresses change from time to time; add the new one when it does.', 'gsm-ai-vortex-chatbox')]); ?>
			<?php if (filter_var($myIp, FILTER_VALIDATE_IP)): ?>
				<p><button type="button" class="button gsm-vtx-add-my-ip" data-ip="<?php echo esc_attr($myIp); ?>"><?php
					/* translators: %s: the visitor's IP address */
					echo esc_html(sprintf(__('Add my address (%s)', 'gsm-ai-vortex-chatbox'), $myIp)); ?></button></p>
			<?php endif; ?>
		<?php gsmVtxCardEnd(); ?>

		<?php gsmVtxCardStart(__('Error message', 'gsm-ai-vortex-chatbox'), __('Shown to visitors when the AI does not respond (platform error, limit reached, timeout). Admins see the platform\'s error details.', 'gsm-ai-vortex-chatbox'), ['id' => 'gsm-vtx-card-error', 'search' => 'greška greska poruka error message']); ?>
			<?php gsmVtxField('gsmVtxErrorMsg', __('Message', 'gsm-ai-vortex-chatbox'), ['value' => $s['errorMsg']]); ?>
		<?php gsmVtxCardEnd(); ?>

		<?php gsmVtxCardStart(__('Usage tracking', 'gsm-ai-vortex-chatbox'), __('Conversations, devices and "Add to cart" clicks are saved for the Statistics page.', 'gsm-ai-vortex-chatbox'), ['id' => 'gsm-vtx-card-tracking', 'search' => 'statistika logovanje praćenje pracenje tracking logging']); ?>
			<div class="gsm-vtx-field">
				<label class="gsm-vtx-check">
					<input type="checkbox" name="gsmVtxStatsEnabled" value="1" <?php checked(get_option('gsmVtxStatsEnabled'), '1'); ?> />
					<?php esc_html_e('Enable database logging (Conversations, IP, ATC hits)', 'gsm-ai-vortex-chatbox'); ?>
				</label>
				<p class="description"><?php echo wp_kses(__('<strong>ATC hits</strong> = how many times a visitor clicked the "Add to Cart" button inside the AI chat (per conversation).', 'gsm-ai-vortex-chatbox'), ['strong' => []]); ?></p>
			</div>
		<?php gsmVtxCardEnd(); ?>
	</div>
	<?php
}

/**
 * 3.1.62 System: server, export / import, menu place, AI cache (was in AI Platform, the Theme panel and the save bar)
 */
function gsmVtxSettingsTabSystem() {
	?>
	<div id="gsm-tab-system" class="gsm-vtx-tab-content">
		<h3 class="gsm-vtx-section-title"><?php esc_html_e('System', 'gsm-ai-vortex-chatbox'); ?></h3>
		<?php gsmVtxServerStatusCard(); /* 3.1.57 */ ?>
		<?php gsmVtxTransferCard(); /* 3.1.61 */ ?>
		<?php gsmVtxSupportCard(); /* 3.1.67 */ ?>
		<?php gsmVtxCardStart(__('Menu and cache', 'gsm-ai-vortex-chatbox'), __('Where GSM Vortex sits in the WordPress menu (for all users) and the saved AI answers.', 'gsm-ai-vortex-chatbox'), ['id' => 'gsm-vtx-card-menu-cache', 'search' => 'meni mesto keš kes cache menu place clear']); ?>
			<?php if (current_user_can('manage_options')): ?>
				<div class="gsm-vtx-field">
					<label><?php esc_html_e('Menu place (all users)', 'gsm-ai-vortex-chatbox'); ?></label>
					<div class="gsm-vtx-mode-seg gsm-vtx-menu-seg" role="group">
						<?php foreach (gsmVtxMenuPlaces() as $place => $info): ?>
							<button type="button" data-menu="<?php echo esc_attr($place); ?>" aria-pressed="<?php echo gsmVtxMenuPlace() === $place ? 'true' : 'false'; ?>"><?php echo esc_html($info[1]); ?></button>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endif; ?>
			<div class="gsm-vtx-field">
				<a href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=gsm_vtx_clear_cache'), 'gsm_vtx_clear_cache_nonce')); ?>" class="button button-secondary gsm-clear-cache-btn"><?php esc_html_e('Clear AI Cache', 'gsm-ai-vortex-chatbox'); ?></a>
			</div>
		<?php gsmVtxCardEnd(); ?>
	</div>
	<?php
}

/**
 * 3.1.47 "Chat position" - a fighter cockpit display (author's idea): radar sweep, unknown blips (other buttons on a
 * shop), our chat = the friendly. Corner buttons, X / Y knobs (0-200 px), layer as an altitude tape. The real fields are
 * the hidden corner + the number inputs; the knobs / tape only drive them (keyboard: arrows, PageUp/Down, Home/End).
 * assets/js/admin-cockpit.js, styles in assets/css/admin-space.css ("Chat position cockpit").
 */
function gsmVtxPositionCard() {
	$pos = gsmVtxChatPosition();
	$corners = [
		'tl' => __('Top left', 'gsm-ai-vortex-chatbox'),
		'tr' => __('Top right', 'gsm-ai-vortex-chatbox'),
		'bl' => __('Bottom left', 'gsm-ai-vortex-chatbox'),
		'br' => __('Bottom right', 'gsm-ai-vortex-chatbox'),
	];
	gsmVtxCardStart(__('Chat position', 'gsm-ai-vortex-chatbox'), __('Where the chat button sits and where the open chat appears. Move it away from other buttons (WhatsApp, cookie bar, scroll to top).', 'gsm-ai-vortex-chatbox'), ['id' => 'gsm-vtx-card-position', 'search' => 'pozicija položaj polozaj ugao levo desno gore dole pomeraj odmak sloj z-index radar kokpit position corner left right top bottom offset layer cockpit']);
	?>
	<div class="gsm-vtx-cockpit" data-corner="<?php echo esc_attr($pos['corner']); ?>">
		<input type="hidden" name="gsmVtxChatCorner" id="gsmVtxChatCorner" value="<?php echo esc_attr($pos['corner']); ?>">
		<div class="vx-ck-bezel">
			<i class="vx-ck-screw" aria-hidden="true"></i><i class="vx-ck-screw" aria-hidden="true"></i><i class="vx-ck-screw" aria-hidden="true"></i><i class="vx-ck-screw" aria-hidden="true"></i>
			<div class="vx-ck-mfd" role="group" aria-label="<?php esc_attr_e('Corner of the chat', 'gsm-ai-vortex-chatbox'); ?>">
				<div class="vx-ck-grid" aria-hidden="true"></div>
				<div class="vx-ck-rings" aria-hidden="true"></div>
				<div class="vx-ck-sweep" aria-hidden="true"></div>
				<div class="vx-ck-blips" aria-hidden="true">
					<span class="vx-ck-blip" style="left:91%;top:63%">WA</span>
					<span class="vx-ck-blip" style="left:9%;top:88%">COOKIE</span>
					<span class="vx-ck-blip" style="left:93%;top:79%">TOP</span>
					<span class="vx-ck-blip" style="left:58%;top:12%">MENU</span>
					<span class="vx-ck-blip is-far" style="left:30%;top:42%"></span>
					<span class="vx-ck-blip is-far" style="left:70%;top:46%"></span>
				</div>
				<div class="vx-ck-window" aria-hidden="true"></div>
				<div class="vx-ck-quad" aria-hidden="true"></div>
				<div class="vx-ck-ghost" aria-hidden="true"><i></i><b><?php esc_html_e('Click: move here', 'gsm-ai-vortex-chatbox'); ?></b></div>
				<div class="vx-ck-friendly" aria-hidden="true"><i></i><b>VORTEX</b><small>FRIENDLY</small></div>
				<span class="vx-ck-hud vx-ck-hud-tl" aria-hidden="true">NAV · IFF <em>●</em></span>
				<span class="vx-ck-hud vx-ck-hud-tr" aria-hidden="true">RADAR <em>ON</em></span>
				<span class="vx-ck-hud vx-ck-hint" aria-hidden="true">&#9670; <?php esc_html_e('Click a corner of the screen to move the chat', 'gsm-ai-vortex-chatbox'); ?> &#9670;</span>
				<span class="vx-ck-hud vx-ck-hud-b" aria-hidden="true"><span data-ck-out="corner"></span> · X <span data-ck-out="x"></span> · Y <span data-ck-out="y"></span> · Z <span data-ck-out="z"></span></span>
				<?php foreach ($corners as $c => $label): ?>
					<button type="button" class="vx-ck-corner vx-ck-corner-<?php echo esc_attr($c); ?>" data-corner="<?php echo esc_attr($c); ?>" aria-pressed="<?php echo $pos['corner'] === $c ? 'true' : 'false'; ?>" title="<?php echo esc_attr($label); ?>"><span class="screen-reader-text"><?php echo esc_html($label); ?></span></button>
				<?php endforeach; ?>
			</div>
			<div class="vx-ck-panel">
				<div class="vx-ck-ctl vx-ck-ctl-pos">
					<?php # 4-position rotary switch: the pointer locks on the corner it points to (same as the corner buttons on the screen) ?>
					<div class="vx-ck-selector" role="slider" tabindex="0" aria-label="<?php esc_attr_e('Corner of the chat', 'gsm-ai-vortex-chatbox'); ?>" aria-valuemin="0" aria-valuemax="3" aria-valuenow="0" aria-valuetext="<?php echo esc_attr($corners[$pos['corner']]); ?>">
						<?php foreach ($corners as $c => $label): ?>
							<span class="vx-ck-sel-stop vx-ck-sel-<?php echo esc_attr($c); ?>" data-corner="<?php echo esc_attr($c); ?>" title="<?php echo esc_attr($label); ?>" aria-hidden="true"><?php echo esc_html(strtoupper($c)); ?></span>
						<?php endforeach; ?>
						<i class="vx-ck-knob-cap vx-ck-sel-cap"><b></b></i>
					</div>
					<label><?php esc_html_e('POS · Corner', 'gsm-ai-vortex-chatbox'); ?></label>
					<span class="vx-ck-digits vx-ck-sel-name" data-ck-out="corner"></span>
				</div>
				<?php foreach (['x' => ['gsmVtxChatOffsetX', __('Side offset', 'gsm-ai-vortex-chatbox')], 'y' => ['gsmVtxChatOffsetY', __('Top / bottom offset', 'gsm-ai-vortex-chatbox')]] as $axis => $f): ?>
					<div class="vx-ck-ctl">
						<div class="vx-ck-knob" role="slider" tabindex="0" data-axis="<?php echo esc_attr($axis); ?>" data-for="<?php echo esc_attr($f[0]); ?>" aria-label="<?php echo esc_attr($f[1]); ?>" aria-valuemin="0" aria-valuemax="200" aria-valuenow="<?php echo esc_attr((string)$pos[$axis]); ?>"><i class="vx-ck-knob-cap"><b></b></i></div>
						<label for="<?php echo esc_attr($f[0]); ?>"><?php echo esc_html(strtoupper($axis)) . ' · ' . esc_html($f[1]); ?></label>
						<span class="vx-ck-digits"><input type="number" id="<?php echo esc_attr($f[0]); ?>" name="<?php echo esc_attr($f[0]); ?>" value="<?php echo esc_attr((string)$pos[$axis]); ?>" min="0" max="200" step="1"> px</span>
					</div>
				<?php endforeach; ?>
				<div class="vx-ck-ctl vx-ck-ctl-alt">
					<div class="vx-ck-tape" role="slider" tabindex="0" aria-label="<?php esc_attr_e('Layer of the minimized chat (z-index)', 'gsm-ai-vortex-chatbox'); ?>" aria-valuemin="1" aria-valuemax="<?php echo esc_attr((string)GSM_VTX_LAYER_MAX); ?>" aria-valuenow="<?php echo esc_attr((string)$pos['layer']); ?>">
						<div class="vx-ck-tape-scale" aria-hidden="true"></div><i class="vx-ck-tape-mark" aria-hidden="true"></i>
					</div>
					<label for="gsmVtxChatLayer"><?php esc_html_e('ALT · Layer (z-index)', 'gsm-ai-vortex-chatbox'); ?></label>
					<span class="vx-ck-digits"><input type="number" id="gsmVtxChatLayer" name="gsmVtxChatLayer" value="<?php echo esc_attr((string)$pos['layer']); ?>" min="1" max="<?php echo esc_attr((string)GSM_VTX_LAYER_MAX); ?>" step="1"></span>
				</div>
				<button type="button" class="vx-ck-reset" title="<?php esc_attr_e('Bottom right, no offset, layer 9999 - as before', 'gsm-ai-vortex-chatbox'); ?>"><i aria-hidden="true"></i><?php esc_html_e('Reset', 'gsm-ai-vortex-chatbox'); ?></button>
			</div>
		</div>
		<?php
		# 3.1.63 (author, Nelt: every corner of the theme is taken on some screen): fallback corner, chosen by the chat itself
		gsmVtxField('gsmVtxChatCornerAlt', __('If the corner is taken, move the chat to', 'gsm-ai-vortex-chatbox'), ['type' => 'select', 'value' => $pos['alt'], 'options' => ['' => __('Do not move (as before)', 'gsm-ai-vortex-chatbox')] + $corners, 'help' => __('On every screen (phone, tablet, computer) the chat checks whether a button, logo or bar of your site that stays in place while scrolling lies under it. If so, it moves to this corner; if that one is taken too, it stays where you put it. Page content and full-screen backgrounds do not count. No screen sizes to set.', 'gsm-ai-vortex-chatbox')]);
		?>
		<p class="description"><?php esc_html_e('Corner: click anywhere on the screen near the corner you want, or turn the POS switch. Offsets: turn the X / Y knobs (mouse, wheel or arrow keys) or type the numbers - they are added to the usual distance from the edge (0 = as before). Reset puts everything back: bottom right, 0 / 0, layer 9999. In the top corners the open chat opens downwards. On phones the button keeps the corner, offsets up to 60 px; the open chat always fills the screen.', 'gsm-ai-vortex-chatbox'); ?></p>
		<p class="description"><?php esc_html_e('Layer: only for the minimized button - 9999 (default) keeps it under the menus of your theme, a higher number puts it above other buttons and bars. The open chat is always on top of everything.', 'gsm-ai-vortex-chatbox'); ?></p>
	</div>
	<?php
	gsmVtxCardEnd();
	gsmVtxAdminJs('admin-cockpit.js', 'gsmVtxCockpit', ['layerDefault' => GSM_VTX_LAYER_DEFAULT, 'layerMax' => GSM_VTX_LAYER_MAX, 'corners' => $corners]);
}
