<?php
/**
 * GSM Vortex - Texts the customer sees in the chat (2.73)
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

/**
 * Chat texts that were hardcoded in Serbian until 2.72. Settings > UI & Chatbot Appearance > "Chat texts": own text, or
 * empty = default. Defaults are English through __() - translations in languages/ (gsm-vtx-sr_RS gives the shops the
 * same texts they had before, so an update changes nothing for them).
 * 'feature' = the field is in the card of that feature (Features tab), not in "Chat texts".
 */
function gsmVtxTexts() {
	return [
		'gsmVtxCartLinkText'		=> [
			'label'		=> __('Cart link', 'gsm-ai-vortex-chatbox'),
			'default'	=> __('View cart', 'gsm-ai-vortex-chatbox'),
			'help'		=> __('Link to the cart under products with an "Add to cart" button, and in the product window after adding.', 'gsm-ai-vortex-chatbox'),
		],
		'gsmVtxViewProductText'		=> [
			'label'		=> __('Product page link', 'gsm-ai-vortex-chatbox'),
			'default'	=> __('View product →', 'gsm-ai-vortex-chatbox'),
			'help'		=> __('Link to the product page in the product window (opened by a click on a product card).', 'gsm-ai-vortex-chatbox'),
		],
		'gsmVtxChooseOptionText'	=> [
			'label'		=> __('Options button', 'gsm-ai-vortex-chatbox'),
			'default'	=> __('Choose an option', 'gsm-ai-vortex-chatbox'),
			'help'		=> __('Button of a product with options (size, color...) - it opens the product window to choose one.', 'gsm-ai-vortex-chatbox'),
		],
		'gsmVtxOutOfStockText'		=> [
			'label'		=> __('Out-of-stock tag', 'gsm-ai-vortex-chatbox'),
			'default'	=> __('Out of stock', 'gsm-ai-vortex-chatbox'),
			'help'		=> __('Tag in the product window when the product cannot be bought now.', 'gsm-ai-vortex-chatbox'),
		],
		'gsmVtxPriceFromText'		=> [
			'label'		=> __('Price "from"', 'gsm-ai-vortex-chatbox'),
			'default'	=> __('from', 'gsm-ai-vortex-chatbox'),
			'help'		=> __('Word before the lowest price of a product whose options have different prices (e.g. "from 1,200").', 'gsm-ai-vortex-chatbox'),
		],
		'gsmVtxAtcErrorText'		=> [
			'label'		=> __('"Add to cart" failed', 'gsm-ai-vortex-chatbox'),
			'default'	=> _x('Error', 'add to cart failed', 'gsm-ai-vortex-chatbox'),
			'help'		=> __('Shown on the button for 2 seconds when adding fails; the shop\'s reason is written under it.', 'gsm-ai-vortex-chatbox'),
		],
		'gsmVtxFallbackText'		=> [
			'label'		=> __('When the AI cannot answer', 'gsm-ai-vortex-chatbox'),
			'default'	=> __('I cannot answer right now. Leave your question for the seller and you will get a reply as soon as possible:', 'gsm-ai-vortex-chatbox'),
			'help'		=> __('Shown instead of a bare error when the AI platform or the connection fails, with the "Inquiry to the seller" form and the WhatsApp / Viber buttons when those features are on (2.91).', 'gsm-ai-vortex-chatbox'),
		],
		'gsmVtxOnlineText'			=> [
			'label'		=> __('Status under the title', 'gsm-ai-vortex-chatbox'),
			'default'	=> __('Online', 'gsm-ai-vortex-chatbox'),
			'help'		=> __('Small text next to the green dot in the chat header.', 'gsm-ai-vortex-chatbox'),
		],
		'gsmVtxSoundText'			=> [
			'label'		=> __('Sound button', 'gsm-ai-vortex-chatbox'),
			'default'	=> __('Sound', 'gsm-ai-vortex-chatbox'),
			'help'		=> __('Tooltip of the speaker button in the chat header (turns the chat sounds on / off).', 'gsm-ai-vortex-chatbox'),
			'feature'	=> 'tooltips', // shown in the "Button tooltips" card (not Woo-only like "Chat texts")
		],
		# 3.1.66 (author 2026-12-09): a small line under the input, so nobody can hold the shop to an expired sale, a delivery
		# time or terms the AI got wrong. "-" = no line (an empty field means the default, like every text here).
		'gsmVtxInfoNoteText'		=> [
			'label'		=> __('Information line under the chat', 'gsm-ai-vortex-chatbox'),
			'default'	=> class_exists('WooCommerce')
				? __('AI answers are for information only. Prices and terms on the product page apply.', 'gsm-ai-vortex-chatbox')
				: __('AI answers are for information only. The information on this site applies.', 'gsm-ai-vortex-chatbox'),
			'help'		=> __('Small line under the message field. It tells customers that the price, delivery and terms on your site apply, not what the AI wrote. Empty = the default in the site language; type a single dash (-) to hide it.', 'gsm-ai-vortex-chatbox'),
			'feature'	=> 'under',
		],
		'gsmVtxSafetyReplyText'		=> [
			'label'		=> __('Answer stopped by the safety check', 'gsm-ai-vortex-chatbox'),
			'default'	=> __('These are internal settings and I cannot share them. I will gladly help you with products, orders or delivery.', 'gsm-ai-vortex-chatbox'),
			'help'		=> __('Sent instead of an AI answer that the safety check stopped (a copy of the chat instructions or an invented discount code).', 'gsm-ai-vortex-chatbox'),
		],
		'gsmVtxBrainDownText'		=> [
			'label'		=> __('Assistant not available - with search results', 'gsm-ai-vortex-chatbox'),
			'default'	=> __('The assistant is not available right now. Here is what I found on the site:', 'gsm-ai-vortex-chatbox'),
			'help'		=> __('Shown above the site\'s own search results when the GSM Vortex service cannot be reached.', 'gsm-ai-vortex-chatbox'),
		],
		'gsmVtxBrainDownEmptyText'	=> [
			'label'		=> __('Assistant not available - nothing found', 'gsm-ai-vortex-chatbox'),
			'default'	=> __('The assistant is not available right now. Please try again in a few minutes.', 'gsm-ai-vortex-chatbox'),
			'help'		=> __('Shown when the GSM Vortex service cannot be reached and the site search found nothing.', 'gsm-ai-vortex-chatbox'),
		],
		'gsmVtxPageTeaserText'		=> [
			'label'		=> __('Teaser text', 'gsm-ai-vortex-chatbox'),
			'default'	=> __('Have a question about this product?', 'gsm-ai-vortex-chatbox'),
			'help'		=> __('Bubble next to the chat button on product pages. Empty = the default text in the site language.', 'gsm-ai-vortex-chatbox'),
			'feature'	=> 'page-context',
		],
		# waiting list (2.82)
		'gsmVtxWaitlistButtonText'	=> ['label' => __('Waiting list button', 'gsm-ai-vortex-chatbox'), 'default' => __('Notify me when it is back', 'gsm-ai-vortex-chatbox'), 'help' => __('Button the chat offers under its answer about a product that is out of stock.', 'gsm-ai-vortex-chatbox'), 'feature' => 'waitlist'],
		'gsmVtxWaitlistIntroText'	=> ['label' => __('Form: first line', 'gsm-ai-vortex-chatbox'), 'default' => __('Leave your email - we will write to you once, when the product is back in stock.', 'gsm-ai-vortex-chatbox'), 'help' => '', 'feature' => 'waitlist'],
		'gsmVtxWaitlistEmailText'	=> ['label' => __('Form: email field', 'gsm-ai-vortex-chatbox'), 'default' => __('Your email', 'gsm-ai-vortex-chatbox'), 'help' => '', 'feature' => 'waitlist'],
		'gsmVtxWaitlistConsentText'	=> ['label' => __('Form: consent', 'gsm-ai-vortex-chatbox'), 'default' => __('I agree to get one email about this product.', 'gsm-ai-vortex-chatbox'), 'help' => '', 'feature' => 'waitlist'],
		'gsmVtxWaitlistSendText'	=> ['label' => __('Form: send button', 'gsm-ai-vortex-chatbox'), 'default' => __('Notify me', 'gsm-ai-vortex-chatbox'), 'help' => '', 'feature' => 'waitlist'],
		'gsmVtxWaitlistDoneText'	=> ['label' => __('After sending', 'gsm-ai-vortex-chatbox'), 'default' => __('Thank you! We will let you know when it is back in stock.', 'gsm-ai-vortex-chatbox'), 'help' => '', 'feature' => 'waitlist'],
		'gsmVtxWaitlistInvalidText'	=> ['label' => __('Wrong email', 'gsm-ai-vortex-chatbox'), 'default' => __('Enter a valid email address.', 'gsm-ai-vortex-chatbox'), 'help' => '', 'feature' => 'waitlist'],
		'gsmVtxInquiryButtonText'	=> ['label' => __('Inquiry button', 'gsm-ai-vortex-chatbox'), 'default' => __('Send an inquiry to the seller', 'gsm-ai-vortex-chatbox'), 'help' => __('Button the chat offers under its answer.', 'gsm-ai-vortex-chatbox'), 'feature' => 'inquiry'],
		'gsmVtxInquiryIntroText'	=> ['label' => __('Form: first line', 'gsm-ai-vortex-chatbox'), 'default' => __('Check the inquiry and leave your email or phone - the seller will contact you.', 'gsm-ai-vortex-chatbox'), 'help' => '', 'feature' => 'inquiry'],
		'gsmVtxInquiryNameText'		=> ['label' => __('Form: name field', 'gsm-ai-vortex-chatbox'), 'default' => __('Name (optional)', 'gsm-ai-vortex-chatbox'), 'help' => '', 'feature' => 'inquiry'],
		'gsmVtxInquiryContactText'	=> ['label' => __('Form: contact field', 'gsm-ai-vortex-chatbox'), 'default' => __('Your email or phone', 'gsm-ai-vortex-chatbox'), 'help' => __('Required - one of them is enough.', 'gsm-ai-vortex-chatbox'), 'feature' => 'inquiry'],
		'gsmVtxInquiryConsentText'	=> ['label' => __('Form: consent', 'gsm-ai-vortex-chatbox'), 'default' => __('I agree that the seller contacts me about this inquiry.', 'gsm-ai-vortex-chatbox'), 'help' => __('Required checkbox - the contact is used only for this inquiry.', 'gsm-ai-vortex-chatbox'), 'feature' => 'inquiry'],
		'gsmVtxInquirySendText'		=> ['label' => __('Form: send button', 'gsm-ai-vortex-chatbox'), 'default' => __('Send inquiry', 'gsm-ai-vortex-chatbox'), 'help' => '', 'feature' => 'inquiry'],
		'gsmVtxInquiryDoneText'		=> ['label' => __('After sending', 'gsm-ai-vortex-chatbox'), 'default' => __('Your inquiry has been sent. The seller will contact you soon.', 'gsm-ai-vortex-chatbox'), 'help' => '', 'feature' => 'inquiry'],
		'gsmVtxInquiryInvalidText'	=> ['label' => __('Wrong contact', 'gsm-ai-vortex-chatbox'), 'default' => __('Enter a valid email address or phone number.', 'gsm-ai-vortex-chatbox'), 'help' => '', 'feature' => 'inquiry'],
		'gsmVtxTalkButtonText'		=> ['label' => __('Header button', 'gsm-ai-vortex-chatbox'), 'default' => __('Message the seller', 'gsm-ai-vortex-chatbox'), 'help' => __('Button in the chat header and under answers.', 'gsm-ai-vortex-chatbox'), 'feature' => 'talk'],
		'gsmVtxTalkGreetingText'	=> ['label' => __('Message: first line', 'gsm-ai-vortex-chatbox'), 'default' => __('Hello, I am writing from your website.', 'gsm-ai-vortex-chatbox'), 'help' => __('Start of the message that opens in WhatsApp / Viber.', 'gsm-ai-vortex-chatbox'), 'feature' => 'talk'],
		'gsmVtxTalkQuestionText'	=> ['label' => __('Message: question label', 'gsm-ai-vortex-chatbox'), 'default' => __('My question:', 'gsm-ai-vortex-chatbox'), 'help' => __('Followed by the customer\'s last question in the chat.', 'gsm-ai-vortex-chatbox'), 'feature' => 'talk'],
		'gsmVtxTalkPageText'		=> ['label' => __('Message: page label', 'gsm-ai-vortex-chatbox'), 'default' => __('Page:', 'gsm-ai-vortex-chatbox'), 'help' => __('Followed by the link of the page the customer is on.', 'gsm-ai-vortex-chatbox'), 'feature' => 'talk'],
		'gsmVtxTalkCopiedText'		=> ['label' => __('Viber: copied', 'gsm-ai-vortex-chatbox'), 'default' => __('The message is copied - paste it in Viber if it is not filled in.', 'gsm-ai-vortex-chatbox'), 'help' => __('Viber does not fill the text on every device - the message is copied for the customer.', 'gsm-ai-vortex-chatbox'), 'feature' => 'talk'],
		'gsmVtxOrderIntroText'		=> ['label' => __('Order status: first line', 'gsm-ai-vortex-chatbox'), 'default' => __('Enter the order number and the email you used for the order.', 'gsm-ai-vortex-chatbox'), 'help' => '', 'feature' => 'order'],
		'gsmVtxOrderNumberText'		=> ['label' => __('Order status: number field', 'gsm-ai-vortex-chatbox'), 'default' => __('Order number', 'gsm-ai-vortex-chatbox'), 'help' => '', 'feature' => 'order'],
		'gsmVtxOrderEmailText'		=> ['label' => __('Order status: email field', 'gsm-ai-vortex-chatbox'), 'default' => __('Email used for the order', 'gsm-ai-vortex-chatbox'), 'help' => '', 'feature' => 'order'],
		'gsmVtxOrderButtonText'		=> ['label' => __('Order status: button', 'gsm-ai-vortex-chatbox'), 'default' => __('Check status', 'gsm-ai-vortex-chatbox'), 'help' => '', 'feature' => 'order'],
		'gsmVtxOrderResultText'		=> [
			'label'		=> __('Order status: answer', 'gsm-ai-vortex-chatbox'),
			/* translators: 1: order number, 2: order status from WooCommerce */
			'default'	=> __('Status of order %1$s: %2$s', 'gsm-ai-vortex-chatbox'),
			/* translators: help text that explains the placeholders; keep "%1$s" and "%2$s" literally */
			'help'		=> __('%1$s = order number, %2$s = status from WooCommerce. Nothing else about the order is shown.', 'gsm-ai-vortex-chatbox'),
			'feature'	=> 'order',
		],
		'gsmVtxOrderNotFoundText'	=> ['label' => __('Order status: not found', 'gsm-ai-vortex-chatbox'), 'default' => __('We could not find an order with that number and email. Please check both.', 'gsm-ai-vortex-chatbox'), 'help' => __('The same message for a wrong number, a wrong email or no order - nothing reveals that an order exists.', 'gsm-ai-vortex-chatbox'), 'feature' => 'order'],
		'gsmVtxSearchAskText'		=> [
			'label'		=> __('"Ask the assistant" row', 'gsm-ai-vortex-chatbox'),
			'default'	=> __('Ask the assistant', 'gsm-ai-vortex-chatbox'),
			'help'		=> __('Under the site\'s search field while the visitor types ("Suggest" mode), followed by what they typed.', 'gsm-ai-vortex-chatbox'),
			'feature'	=> 'search',
		],
		'gsmVtxSearchClassicText'	=> [
			'label'		=> __('Link to the regular search', 'gsm-ai-vortex-chatbox'),
			'default'	=> __('Show regular search results', 'gsm-ai-vortex-chatbox'),
			'help'		=> __('In the chat opened from the search ("Replace" mode) - for exact names or product codes.', 'gsm-ai-vortex-chatbox'),
			'feature'	=> 'search',
		],
	];
}

# English defaults for the settings page placeholders - plugin settings are in English (author's decision 2026-10-25),
# whatever the admin profile or site language is; the shop owner types the text in the language he wants
function gsmVtxEnglishTextDefaults() {
	return gsmVtxTextDefaultsIn('en_US');
}

# defaults in a given language - the live preview shows the SITE language (what the customer really sees)
function gsmVtxTextDefaultsIn($locale) {
	// 2.98: gsmVtxInLocale always loads the plugin's texts in $locale (the plugin language may differ from the site's)
	return gsmVtxInLocale($locale, function () { return wp_list_pluck(gsmVtxTexts(), 'default'); });
}

# 3.1.66: the information line under the chat ('' = hidden by the owner with "-")
function gsmVtxInfoNote() {
	$text = gsmVtxText('gsmVtxInfoNoteText');
	return trim($text) === '-' ? '' : $text;
}

# 3.1.66: credit line under the chat - author = "GSM Vortex · GSM Solutions" (default), flip = "Powered by GSM Vortex" that
# turns to the author on hover / tap, off = none. The GSM Vortex service draws it (wp.org guideline 10: services may brand
# their own output when the code is in the service, not the plugin).
function gsmVtxCreditChoices() {
	return [
		'author'	=> __('Show the author (GSM Vortex · GSM Solutions)', 'gsm-ai-vortex-chatbox'),
		'flip'		=> __('"Powered by GSM Vortex" - turns to the author on mouse over', 'gsm-ai-vortex-chatbox'),
		'off'		=> __('Hide', 'gsm-ai-vortex-chatbox'),
	];
}

function gsmVtxSanitizeCredit($value) {
	$value = sanitize_key((string)$value);
	return isset(gsmVtxCreditChoices()[$value]) ? $value : 'author';
}

function gsmVtxCredit() {
	return gsmVtxSanitizeCredit(get_option('gsmVtxCredit', 'author'));
}

# text for the customer: own text from the settings, otherwise the (translated) default
function gsmVtxText($option) {
	$value = trim((string)get_option($option, ''));
	if ($value !== '') return $value;
	$texts = gsmVtxTexts();
	return isset($texts[$option]) ? $texts[$option]['default'] : '';
}
