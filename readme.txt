=== GSM AI Vortex Chatbox ===
Contributors: gsmwebsolutions
Tags: ai chatbot, woocommerce, product search, live chat, customer support
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 3.1.65
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI assistant for WordPress and WooCommerce: finds products in your catalog, fills the cart and answers from your pages, using your own AI key.

== Description ==

GSM Vortex adds an AI chat to your site. On a WooCommerce shop it finds the right product and takes the customer from question to cart. On any other WordPress site it answers visitors from your posts and pages.

**For online shops (WooCommerce)**

* **Finds the right product** - customers describe what they need in their own words, even when they don't know the product's name.
* **From question to cart** - photos, prices, sizes and colors right in the conversation. One click and it is in the cart.
* **No sale lost to "out of stock"** - interested customers leave their email and hear from you the moment it is back.
* **Sales the chat brought in** - revenue after a chat, products sold via the chat (also the ones the chat showed and the customer then ordered), conversion and add to cart, compared with the previous period.
* **Know what to stock** - what customers asked for that you don't sell yet, and which products the chat recommends most.
* **Order status and questions to the seller** - customers check their order or send you a question right from the chat.

**For any WordPress site**

* **Answers from your pages** - with a link to read more.
* **Finds the right article** - the post, page or service the visitor was looking for.
* **Hands over when it matters** - when a question needs a human, you get the whole story by email, Viber or WhatsApp.
* **Know what visitors ask** - every question in one place, including what your site does not answer yet, with FAQ suggestions for the pages people ask about.
* **Knows the page** - answers about the page the visitor is on, and can replace or support your site search.

**Everywhere**

* **Safe for your brand** - never invents discounts or promises and never shares what it shouldn't.
* **Your AI account, your costs** - Gemini, Vertex AI, OpenAI or Claude with your own key, no mark-up.
* **Set up in minutes** - a setup wizard connects Google AI with one sign-in (the key is created in your own Google account and stays on your site) or guides you through pasting an OpenAI / Claude key, then tests the connection.
* **Always a working model** - the list of models comes ready and up to date; when a model is retired or keeps failing, the plugin recommends or switches to its successor.
* **Clear statistics and reports** - one Statistics page with sales first, live charts, CSV / PDF exports and scheduled report emails.
* **Privacy and access** - the chat can wait for your cookie consent; choose which user roles see statistics, reports and settings.
* **Speaks your customers' language** - answers in the customer's language from the languages you choose (or the closest one); on multilingual sites it follows the language of the page and its texts can be translated with your translation plugin.

**This plugin requires a GSM Vortex account (paid service, 30-day free trial).** See "External services" below.

== External services ==

GSM Vortex is a service. The plugin is the connection between your site and the GSM Vortex service, which does the AI work. Without a connected account the plugin shows only the connect screen; it does not contact any server until you click "Create account" or "Connect".

**What the service does**

The GSM Vortex service (operated by GSM Solutions) builds the instructions for the AI, applies the safety rules, prepares the search terms, checks your plan and calls the AI provider you chose with your own key. The plugin searches your site and shows the chat.

**When and what is sent**

* **Connecting** (after you click "Create account" / "Connect"): site address, site key, plugin version and the one-way fingerprints listed below.
* **Every chat question**: the visitor's question, the matching content the plugin found on your site (product or page texts), the chat language, your AI key for that one call and an anonymous visitor ID (a hash of the visitor's IP address with your site key - the IP itself is not sent), used only to limit how many AI calls one visitor can make. The key is used only for that call and never stored by the service.
* **Hourly status check**: site key, plugin version and a checksum of the plugin files (to detect broken or tampered installs), the AI provider and model in use with counts of recent AI calls and failed AI calls (no content), plus the same one-way fingerprints.
* **One-way fingerprints** (sent when connecting and with the hourly status check): SHA-256 hashes of the site's administrator email address (Settings > General), of the AI key or service account in use, and of this install (site address with a WordPress salt). Only the hashes are sent, never the email address or the key itself; the service uses them only to detect abuse, such as one person opening many trial accounts or one AI key shared between sites.
* **Plan information**: the plugin asks the service whether the chat may run and how many days are left in the trial or billing period.
* **AI model list** (Connection Settings): the plugin asks the service which models your AI account can use; the service makes one list request to your AI platform with your key for that request only and does not store the key.
* **Setup wizard, "Connect Google account"** (Google Vertex AI / Gemini API, only when you click it): a window on the GSM Vortex website asks Google for your permission; with it the service creates the project, the API access and the key in your own Google account. The key comes back to your site in the same answer and is saved in your WordPress database; the service does not store it and gives the Google access up right after the setup. OpenAI / Claude keys are pasted by you and checked with one test call through the service.
* **Manual**: the "Manuals & help" links open the GSM Vortex manual on the service's website; the link carries your WordPress admin address and the plugin version, so the manual can link back to the right settings screen.

Conversations, products, statistics and your AI keys stay in your WordPress database. The service keeps no conversation content, only technical metadata (site, time, duration, status).

**AI providers** (the one you choose receives the question and the found content, under its own terms):

* Google Gemini / Vertex AI - [Terms](https://cloud.google.com/terms), [Privacy](https://policies.google.com/privacy)
* OpenAI - [Terms](https://openai.com/policies/terms-of-use), [Privacy](https://openai.com/policies/privacy-policy)
* Anthropic Claude - [Terms](https://www.anthropic.com/legal/commercial-terms), [Privacy](https://www.anthropic.com/legal/privacy)

**Content delivery**: the chat script and the AI requests go through the GSM Vortex edge (Cloudflare Workers) - [Cloudflare Privacy](https://www.cloudflare.com/privacypolicy/).

**GSM Vortex**: [Terms of Service](https://vortex.gsmwebsolutions.com/terms) - [Privacy Policy](https://vortex.gsmwebsolutions.com/privacy) - [Refund Policy](https://vortex.gsmwebsolutions.com/refunds)

== Installation ==

1. Install GSM Vortex from Plugins > Add New, or upload the ZIP.
2. Activate the plugin.
3. Open the GSM Vortex screen and click "Create account". Sign up with your email; your site connects by itself and the 30-day free trial starts. No card needed.
4. The setup wizard opens: choose your AI platform and connect it (Google with one sign-in, OpenAI or Claude by pasting a key), then pick the chat's look and protection. The chat is live when the wizard ends.

== Frequently Asked Questions ==

= Is GSM Vortex free? =

The plugin is free; the GSM Vortex service is paid (monthly or yearly), with a 30-day free trial and no card needed. Nothing is charged after the trial unless you choose a plan; a chosen plan renews until you cancel it.

= What happens after the free trial? =

Choose a monthly or yearly plan to keep the chat running; otherwise the chat simply disappears from your site. Your data stays in your database.

= Do I need WooCommerce? =

No. With WooCommerce the chat sells products; without it, it helps visitors find information on any WordPress site.

= Who pays for the AI? =

You connect your own AI account and pay the provider directly. A typical shop spends a few dollars per month.

= What if a payment fails? =

We send reminders and everything keeps working for 7 days. After that the chat is hidden from visitors until the payment goes through; your GSM Vortex account is kept for 90 days.

= Can I cancel anytime? =

Yes. The plan stays active until the end of the paid period.

= Does it work if the GSM Vortex service is unreachable? =

Partly. The AI answers need the service; while it cannot be reached, the chat shows matching products and pages from your site search instead, and your site works normally.

== Screenshots ==

1. The chat on a WooCommerce shop: product cards with photo, price and "Add to cart".
2. Product window inside the chat: every color or size click changes the photo and the price at once.
3. Statistics: AI revenue, products sold via the chat, conversion and add to cart first, with the change against the previous period (Deep Space theme, light).
4. Statistics: the live chart with sales on top and conversations below, legend switches and zoom (Synthwave theme).
5. Settings with the live chat preview: colors, size, texts and behaviour.

== Changelog ==

= 3.1.65 =
* Improved: on pages, posts and custom post types the chat reads custom fields with their names ("Trainer: ...", "Total points: 3"), including numbers, prices and odds from ACF Number, Range and Text fields. WooCommerce products are unchanged.
* New: filter gsm_vtx_post_fields - developers can add, hide or bring back custom fields the chat reads.

= 3.1.64 =
* Improved: "Sold via chat" now also counts products the chat talked about, and products from the same category as the ones it offered, when the customer orders them later - from any of their conversations in the last 30 days. The tile shows the split: added, shown, talked about, similar.
* Security: chat, inquiry, waitlist and order status requests from administrators now need the same signed request token as visitors.
* Docs: "External services" lists the one-way fingerprints and the AI health counts sent with the hourly status check.

= 3.1.63 =
* New: "If the corner is taken, move the chat to" - when a button, logo or bar of your site sits under the chat on some screen (phone, tablet), the chat moves to the corner you choose by itself. No screen sizes to set; off by default.

= 3.1.62 =
* Fix: the chat is no longer hidden when the saved copy of the plan gets old - the site asks the GSM Vortex hub first; if the hub cannot be reached, the chat keeps running for 7 more days.
* Improved: once the saved plan is old, every second chat message checks the plan with the hub first; a site removed from the GSM Vortex account hides the chat at once.
* Improved: Settings in 7 tabs grouped by task (Connection, Knowledge, Look & texts, Languages, Features, Protection, System), with a right column that shows where you are and every card of the tab.
* Improved: after saving, the same tab, open sections and place on the page; a click on a tab closes all sections.
* Improved: "saved" / "deleted" messages appear only in the console message, without jumping above the page.

= 3.1.61 =
* New: Export / Import settings - move all settings and translations to another site in one file (keys, the account connection and site data stay out).
* Fix: the console message after saving no longer ends with "Dismiss this notice."

= 3.1.60 =
* Fix: the link to build the Relevanssi index opens the Indexing tab again.
* Relevanssi setup also indexes public custom fields (e.g. ACF contact details, locations), so the chat finds them.
* Long pages: the chat gets the parts that match the question, not only the beginning of the page.
* Sites without WooCommerce: the middle menu place is called "In the middle".

= 3.1.59 =
* Languages: choose ekavian or ijekavian for Serbian answers of the chat.
* Fix: texts of repeating custom fields (e.g. a team list) keep each name together with its title.

= 3.1.58 =
* The chat also reads text from custom fields of pages and posts (e.g. ACF blocks with contact details).

= 3.1.57 =
* Translations: translate your chat texts into every language of the site (WPML / Polylang) and GSM Vortex itself into any WordPress language, with the cheapest model of your AI platform. Existing translations are never overwritten.
* Server status: a quiet card that shows what on the server makes the shop slower (PHP sodium, memory, object cache, OPcache, scheduled tasks, Relevanssi index).

= 3.1.56 =
* Answer speed in Connection Settings: Fast (default, about three times faster answers on Google Gemini 3 models) or Careful (the model thinks longer before every answer).

= 3.1.55 =
* Fix: activation creates every database table of the plugin, also before the site is connected to a GSM Vortex account.
* Sites without WooCommerce: the chat searches custom post types (also those without a REST route) and, when the Media route is selected, media files (PDF, images) by title, caption, alt text and file name; category pages show their newest posts first.
* A fresh install selects only content routes (posts, pages, custom post types; products with WooCommerce).
* Relevanssi: one button installs, activates and sets it up and builds the search index with a progress bar; on a multisite network a site admin sees what to ask the network administrator for.
* Texts of the chat window can be translated with WPML / Polylang and follow the page language by default.

= 3.1.54 =
* Fix: the chat no longer hides when the saved copy of the plan expires - the plugin asks the GSM Vortex hub directly.

= 3.1.53 =
* Orders list: GSM assisted / added to cart / sold links with counts next to the order status links; the GSM Vortex column name opens the assisted orders.
* Setup wizard: choose the place of GSM Vortex in the admin menu (high, medium or low).
* Admin menu: the GSM Vortex logo turns slowly (stops when the system asks for reduced motion).

= 3.1.52 =
* Orders list: filter orders by GSM Vortex help - helped by the chat, added to cart in the chat, or sold via chat.
* Waiting list: colored numbers in the menu (waiting / email sent / expired), expired entries kept as missed chances, tabs by status, Send again, bulk delete.
* Waiting list: "back in stock" row with Send to all waiting; products with waiting customers are marked in the Products list.
* Waiting list: preview the customer's email before sending.

= 3.1.51 =
* Security: hourly limits of the WhatsApp / Viber click counter and the order status check are per IP address (plus a site-wide cap for clicks).

= 3.1.50 =
* Admin console shows only GSM Vortex messages (not notices or offers of other plugins).
* GSM Vortex pages show only GSM Vortex notices; notices of other plugins stay on the other admin pages.

= 3.1.49 =
* Admin menu: "Under the Dashboard" (when chosen in the Theme panel) now always sits right under the Dashboard.

= 3.1.48 =
* Admin pages: animations run on the graphics card - much lower CPU use, same look.

= 3.1.47 =
* New: Chat position - choose the corner (also top left / top right), move the chat button up to 200 px from the edge and set its layer (z-index), on a radar-style screen with live preview.

= 3.1.46 =
* Statistics: clearer tile icons on dark admin themes.
* Compatibility: page optimizers (WP Rocket, LiteSpeed Cache, Autoptimize, SiteGround Optimizer, Cloudflare Rocket Loader) no longer delay the chat loader.

= 3.1.45 =
* Fix: PHP deprecation notice on the Statistics page before the first conversation.

= 3.1.44 =
* Security hardening: all output escaped, all database queries prepared, password protected products are never shown in the chat's product window.
* Fix: special characters (dashes, quotes) in the product window description were shown as codes.

= 3.1.43 =
* Serbian translation: consistent wording in the WhatsApp / Viber statistics.

= 3.1.42 =
* Statistics: separate tiles for WhatsApp and Viber - how many times customers opened them from the chat; View Chat shows it per conversation.

= 3.1.41 =
* Translations of inquiry messages are kept for good with the inquiry (no new AI call later).
* Languages panel: "Languages you can read as admin".

= 3.1.40 =
* Statistics: conversations are shown in the language they were written in; the "Translate into" button translates them when you want.
* Inquiry emails: the customer's message always as written, with a translation under it only for languages you do not read. New in the Languages panel: "Languages you read".

= 3.1.39 =
* Faster recovery: when the AI model does not answer in time or is busy, a backup model answers instead of an error.
* Statistics shows how long each answer took; Connection Settings shows the answer speed of each model on your site and suggests a faster one.
* Vertex AI: the model list no longer hides models your project can use.

= 3.1.38 =
* Cleaner package (no leftover backup file).

= 3.1.37 =
* Security: only administrators can delete all statistics; stricter checks of saved settings and AI keys.

= 3.1.36 =
* All language settings in one "Languages" panel in the top right corner.
* Statistics in your language: conversations in another language are marked with a flag and translated for you (once), with "Show original".
* Inquiry emails in another language arrive translated, with the original message.

= 3.1.35 =
* New "Languages" settings: the languages of your site and the languages the chat speaks with customers (up to 5, in your order). The chat answers only in these - in the closest one to the customer's language, otherwise in English when it is on the list.

= 3.1.34 =
* Multilingual sites: the chat searches, links and answers in the language of the page the customer is on, and the chat texts can be translated with your translation plugin's string translation (WPML, Polylang and others that support the common multilingual API).

= 3.1.33 =
* Serbian translations for the new setup wizard texts.

= 3.1.32 =
* Statistics and all plugin screens scroll smoothly in Chrome while the animations keep running; effects out of view pause.

= 3.1.30 =
* Setup wizard: the assistant's first greeting is written in the language you chose for the plugin.
* Google setup: when a Google service account reaches Google's limit of keys, the oldest keys are removed - never the one your site uses.

= 3.1.29 =
* Setup wizard: the model that passed the test is saved together with the new Google key.
* FAQ count in the admin menu is always visible.

= 3.1.28 =
* Setup wizard: when the chosen model is not available in your Google project, the next model is tried at once.
* While Google switches on a new key: waiting time, progress, a "Check now" button and a ship log that shows each step.

= 3.1.27 =
* Report emails: products recommended by the chat and conversations that ended in an order; sales sections first.

= 3.1.26 =
* Dates on the Statistics page and in the CSV / PDF exports are shown in the plugin language.

= 3.1.25 =
* Statistics: mini charts drawn sharply at any tile size.

= 3.1.24 =
* Statistics chart: sales on top, activity below; every line has an on / off switch in the legend, remembered and used by the CSV and PDF exports.

= 3.1.21 =
* When the chat keeps failing, the recommendation is the newer model of the same family; on Google Vertex AI with its region when it is offered only in another one.

= 3.1.20 =
* Google Vertex AI: when the chat keeps failing, only models offered in your region are recommended, and a model that failed the switch test is not offered again for a week.

= 3.1.16 =
* Statistics chart: zoom in and out, hours when zoomed to a few days, drag or slide to scroll. PDF: chart legend fixed.

= 3.1.15 =
* CSV and PDF exports include the new sales numbers: summary with the change against the previous period, numbers per day, products sold via the chat and best sellers, products recommended per conversation.

= 3.1.10 =
* Statistics: radar-style chart (the sweep refreshes the trace, which fades until the next pass).

= 3.1.9 =
* Statistics: the chart also shows the products the assistant recommended and the AI orders per day, with smoother, livelier lines.

= 3.1.8 =
* Statistics: "live" look - a scanning beam over the chart and a running pulse in the mini charts (off when the system asks for less motion).

= 3.1.7 =
* Statistics: compact animated tiles with mini charts and the change against the previous period, a slim conversation strip, the lists in one card with tabs, an animated main chart.

= 3.1.6 =
* Statistics: AI revenue first, clearer sales numbers (revenue, sold via chat, conversion, add to cart), the period filter on top and the search in the conversation list, a cleaner chart; technical details closed at the bottom.

= 3.1.5 =
* "Sold via chat" also counts the products the chat showed in the conversation and the customer then ordered, not only the ones added with the chat buttons (earlier orders included).
* Statistics on one page: sales first, then the conversations.
* The admin menu place can be chosen in Theme > Menu place (bottom by default).

= 3.1.4 =
* Setup wizard: the automatic Google setup is offered only when the GSM Vortex service has it available for your account; otherwise the wizard goes straight to the guided key entry.

= 3.1.3 =
* Admin scripts and styles are loaded as files (WordPress enqueue), notices show only on the plugin screens, the Dashboard and the Plugins list, and the menu item sits after the WordPress items.

= 3.1.2 =
* Google Vertex AI: models that Google keeps only for older projects are no longer hidden, and the model your chat already uses is never flagged.

= 3.1.1 =
* Google Vertex AI: the model list shows only the models offered in your chosen region and updates when you change the region.

= 3.1 =
* The AI model list is kept up to date by the GSM Vortex service: new models appear without a plugin update, and when a model your chat uses is discontinued, the chat switches to the recommended one by itself and keeps answering.
* Connection Settings show which models your AI account can use.
* The step-by-step guides for getting an AI key are kept up to date by the GSM Vortex service.
* When your AI model keeps failing, a notice recommends another one; it is tested before the chat switches to it.

= 3.0.1 =
* Setup wizard: a new Google key replaces the working one only after it passes the connection test, and the wizard waits while Google switches it on.
* Setup wizard starts with your GSM Vortex account and goes straight on to the AI platform after connecting.
* Setup wizard: the Google project your chat already uses is offered first.
* Test messages follow the plugin language; long error messages wrap.

= 3.0 =
* Setup wizard: connect Google Vertex AI or Google Gemini API with one click on "Connect Google account" - the project, API and key are set up for you in your own Google account.
* Setup wizard: OpenAI and Claude keys are recognized and tested as soon as you paste them, with a clear next step when credit is missing or the key is wrong.
* At the end of the setup your assistant writes its first message.

= 2.99.2 =
* The open chat shows a small "AI Assistant" tag, so visitors always know they are talking to an AI assistant.

= 2.99.1 =
* The sound button in the chat is translated and its text can be changed (Settings > UI > Button tooltips).
* The settings search finds the chat sound settings.

= 2.99 =
* New GSM Vortex logo in the plugin and the chat.

= 2.98.1 =
* The plugin admin is in English by default; choose your language with the language picker in the header.
* Tidier header: buttons in one row, language and counters top right.

= 2.98 =
* Built-in protection: the GSM Vortex service limits AI calls per visitor and per site, so bots cannot spend your AI credit. Nothing to set up.
* A few days before the free trial ends you get one email with what the chat did for your shop (sent from your site, the numbers never leave it).

= 2.97 =
* User access: people who are not administrators can view and export Statistics, but only administrators can delete conversations.

= 2.96 =
* Code review for WordPress.org: stricter escaping and sanitizing, new text domain (gsm-ai-vortex-chatbox).
* Settings page no longer loads a stylesheet from an external CDN.

= 2.95 =
* User access: choose which roles or single users may open each GSM Vortex page (default: administrators only).
* Chat sounds on by default, a soft knock when the minimized chat shakes and quiet clicks while the AI is thinking; new setting for how many times the chat shakes.
* Waiting list page in the GSM Vortex look.

= 2.94 =
* The manual moved to the GSM Vortex website - always up to date, with links back to your settings.

= 2.93 =
* All AI work runs in the GSM Vortex service; the chat script and look are served from the GSM Vortex edge.
* Faster, smarter product search in any language; FAQ check and suggestions through the service.
* New animated settings tabs.

= 2.92 =
* First public release.
