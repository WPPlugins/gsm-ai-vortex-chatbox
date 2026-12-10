=== GSM AI Vortex Chatbox ===
Contributors: gsmwebsolutions
Tags: ai chatbot, woocommerce, product search, live chat, customer support
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 3.1.67
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI assistant for WordPress and WooCommerce: finds products in your catalog, fills the cart and answers from your pages, using your own AI key.

== Description ==

[GSM Vortex](https://vortex.gsmwebsolutions.com/) adds an AI chat to your site. On a WooCommerce shop it finds the right product and takes the customer from question to cart. On any other WordPress site it answers visitors from your posts and pages, and from any REST (wp-json) route you choose.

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
* **Your own data too** - tables, timetables, locations or results your theme or plugins already serve through the REST API (wp-json). Read as a visitor sees them, so only public data reaches the chat.

**Everywhere**

* **Safe for your brand** - never invents discounts or promises and never shares what it shouldn't.
* **Your AI account, your costs** - Gemini, Vertex AI, OpenAI or Claude with your own key, no mark-up.
* **Set up in minutes** - a setup wizard connects Google AI with one sign-in (the key is created in your own Google account and stays on your site) or guides you through pasting an OpenAI / Claude key, then tests the connection.
* **Always a working model** - the list of models comes ready and up to date; when a model is retired or keeps failing, the plugin recommends or switches to its successor.
* **Clear statistics and reports** - one Statistics page with sales first, live charts, CSV / PDF exports and scheduled report emails.
* **A settings screen you enjoy** - six admin themes in dark and light, a search that finds any setting (also without diacritics), a manual link on every card and "Report a problem" right in the plugin.
* **Privacy and access** - the chat can wait for your cookie consent; choose which user roles see statistics, reports and settings.
* **Speaks your customers' language** - answers in the customer's language from the languages you choose (or the closest one); on multilingual sites it follows the language of the page and its texts can be translated with your translation plugin.

**This plugin requires a GSM Vortex account (paid service, 30-day free trial).** See "External services" below.

== External services ==

GSM Vortex is a service. The plugin is the connection between your site and the GSM Vortex service, which does the AI work. Without a connected account the plugin shows only the connect screen; it does not contact any server until you click "Create account" or "Connect".

**What the service does**

The GSM Vortex service (operated by [GSM Solutions](https://gsmsolutions.co.rs/en/)) builds the instructions for the AI, applies the safety rules, prepares the search terms, checks your plan and calls the AI provider you chose with your own key. The plugin searches your site and shows the chat.

**When and what is sent**

* **Connecting** (after you click "Create account" / "Connect"): site address, site key, plugin version and the one-way fingerprints listed below.
* **Every chat question**: the visitor's question, the matching content the plugin found on your site (product or page texts, and the data of the site's own REST routes you add under Custom data sources, with their names and descriptions), the chat language, your AI key for that one call and an anonymous visitor ID (a hash of the visitor's IP address with your site key - the IP itself is not sent), used only to limit how many AI calls one visitor can make. The key is used only for that call and never stored by the service.
* **Hourly status check**: site key, plugin version and a checksum of the plugin files (to detect broken or tampered installs), the AI provider and model in use with counts of recent AI calls and failed AI calls (no content), plus the same one-way fingerprints.
* **One-way fingerprints** (sent when connecting and with the hourly status check): SHA-256 hashes of the site's administrator email address (Settings > General), of the AI key or service account in use, and of this install (site address with a WordPress salt). Only the hashes are sent, never the email address or the key itself; the service uses them only to detect abuse, such as one person opening many trial accounts or one AI key shared between sites.
* **Plan information**: the plugin asks the service whether the chat may run and how many days are left in the trial or billing period.
* **AI model list** (Connection Settings): the plugin asks the service which models your AI account can use; the service makes one list request to your AI platform with your key for that request only and does not store the key.
* **Setup wizard, "Connect Google account"** (Google Vertex AI / Gemini API, only when you click it): a window on the GSM Vortex website asks Google for your permission; with it the service creates the project, the API access and the key in your own Google account. The key comes back to your site in the same answer and is saved in your WordPress database; the service does not store it and gives the Google access up right after the setup. OpenAI / Claude keys are pasted by you and checked with one test call through the service.
* **Report a problem** (Settings > System, only when you click "Send the report"): the category, your message, the contact email you enter and the plugin version; with "Attach technical details" ticked also the list shown in the card before sending - WordPress, PHP, theme, WooCommerce and plugin versions, active plugins, the AI provider and model, server checks and short AI error texts of the last 7 days. Never AI keys, passwords, conversations or customer data. GSM Solutions uses it only to answer you by email.
* **Manual**: the "Manuals & help" links open the GSM Vortex manual on the service's website; the link carries your WordPress admin address and the plugin version, so the manual can link back to the right settings screen.

Conversations, products, statistics and your AI keys stay in your WordPress database. The service keeps no conversation content, only technical metadata (site, time, duration, status).

**AI providers** (the one you choose receives the question and the found content, under its own terms):

* Google Gemini / Vertex AI - [Terms](https://cloud.google.com/terms), [Privacy](https://policies.google.com/privacy)
* OpenAI - [Terms](https://openai.com/policies/terms-of-use), [Privacy](https://openai.com/policies/privacy-policy)
* Anthropic Claude - [Terms](https://www.anthropic.com/legal/commercial-terms), [Privacy](https://www.anthropic.com/legal/privacy)

**Content delivery**: the chat script and the AI requests go through the GSM Vortex edge (Cloudflare Workers) - [Cloudflare Privacy](https://www.cloudflare.com/privacypolicy/).

**Credit line**: the chat script from the service shows a small nofollow "GSM Vortex" link under the chat, to the GSM Vortex website with your site address as the referrer. You can turn it to "Powered by GSM Vortex" or hide it in Settings > Look & texts > Under the chat.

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

= 3.1.67 =
* New: Custom data sources (Settings > Knowledge). The chat can read data your theme or plugins already serve through the REST API - tables, timetables, locations, results. Each route is called inside WordPress as a visitor, so only public data reaches the chat. Send it with every question or only by topic (words, or the description), with a size limit, a short cache and a Test button.
* Statistics: View Chat shows which data sources a question used.
* New: Report a problem (Settings > System) - send a problem report to the GSM Vortex team from the plugin, with optional technical details you see before sending (never keys or conversations).

= 3.1.66 =
* New: "Under the chat" card in Look & texts. A short information line under the message field tells customers that AI answers are for information only and that the prices and terms on your site apply - your own text, the default in the site language, or hidden.
* New: credit line choice - show the author, "Powered by GSM Vortex" that turns to the author on mouse over (first tap on phones), or hide it.
* Changelog: older versions moved to changelog.txt.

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

Older versions: see changelog.txt in the plugin folder.
