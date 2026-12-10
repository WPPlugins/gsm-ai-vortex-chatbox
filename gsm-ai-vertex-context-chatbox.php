<?php
/**
 * Plugin Name: GSM AI Vortex Chatbox
 * Plugin URI: https://vortex.gsmwebsolutions.com
 * Description: AI shopping assistant for WordPress and WooCommerce: finds products, fills the cart and answers from your pages. Requires a GSM Vortex account.
 * Author: GSM Solutions
 * Author URI: https://gsm.rs/en/
 * Version: 3.1.67
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: gsm-ai-vortex-chatbox
 * Domain Path: /languages
 *
 * Copyright (c) 2026 GSM Solutions.
 * This program is free software; you can redistribute it and/or modify it under the terms of the GNU General Public
 * License as published by the Free Software Foundation; either version 2 of the License, or (at your option) any later
 * version. This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the
 * implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for details.
 * The GSM Vortex service (hub and edge) is not part of this plugin and is not covered by this license.
 */

if(!defined('ABSPATH')) exit;

/**
 * CHANGELOG
 *
 * 3.1.67 (2026-12-10) - Report a problem (author 2026-12-10): includes/support.php + assets/js/admin-support.js, card
 *          gsm-vtx-card-support in System (after Export / Import), AJAX gsm_vtx_support_send -> signed hub POST
 *          /api/v1/site/support (hub: saved, admins mailed, customer confirmation, 5 per hour per site). Technical details
 *          only when ticked, shown in the card before sending, built in English (gsmVtxSupportDetails); never keys.
 *          Not connected -> support@gsm.rs + wp.org forum. Manual topic report-a-problem (en + sr).
 *          Custom data sources (author 2026-12-08 plan, started after the wp.org approval): includes/data-sources.php,
 *          card gsm-vtx-card-data-sources in Knowledge, option gsmVtxDataSources (max 10: label, path, desc, words, mode
 *          topic / always, limit 500-20000, cache 0-1440 min, on). rest_do_request() ALWAYS as user 0; cleaned JSON (no
 *          _links / HTML / empty), valid JSON when cut ("_truncated"), 24000 characters for all sources per question.
 *          "By topic" = words in the question (beginning of a word, no diacritics) or picked by the brain (/v1/terms gets
 *          `sources`, plan ai.sources). Data goes inside DATABASE as "site_data" (gsmVtxDataSourcesAdd); log 'ds' -> View
 *          Chat "Data sources:". Test button = AJAX gsm_vtx_data_source_test (nonce + gsmVtxCan settings). Manual topic
 *          custom-data-sources (en + sr). One release with 3.1.66 (never built alone); wp.org fallback = tags/3.1.65.
 * 3.1.66 (2026-12-10, released with 3.1.67) - Under the chat (author 2026-12-09: nobody should sue a shop over an ended sale or a delivery
 *          promise the AI made): information line gsmVtxInfoNoteText (default by WooCommerce / no WooCommerce, "-" hides
 *          it) -> C.infoNote; credit line option gsmVtxCredit author / flip / off (default author) -> C.credit. The plugin
 *          no longer prints the credit markup - the edge chat-box.js draws it (wp.org guideline 10: a service may brand its
 *          output; old plugins keep their own .gsm-vtx-credits and the edge adds nothing). Card gsm-vtx-card-under in Look
 *          & texts, manual topic under-the-chat. readme changelog: last 10 versions, older in changelog.txt.
 * 3.1.65 (2026-12-08) - Custom fields of content that is not a WooCommerce product (author 2026-12-08: one site's case is
 *          only input for a feature that fits many similar sites): gsmVtxPostFieldsText() sends every value as "Label:
 *          value" (ACF field label through the "_<meta key>" field key, repeater sub fields too; else made from the meta
 *          key), keeps short values of ACF number / range / text fields (pure numbers, odds "5-2", prepend / append of ACF
 *          number fields), skips "id" / "ids" as a whole key part anywhere and treats "-" like "_" in the technical key
 *          list; new filter gsm_vtx_post_fields (add / drop / bring back fields, also post meta without ACF).
 *          gsmVtxTextAroundWords() keeps a "Label:" part together with its value. WooCommerce products: unchanged.
 * 3.1.64 (2026-12-05) - Wider sales credit for the chat (author 2026-12-05: "Vortex gives advice, answers questions and
 *          offers products - we credit it far too little"): an order line now also counts as sold via chat when its product
 *          was talked about in the conversation (full name or product link, question or answer) -> _gsm_vtx_chat = mentioned,
 *          or is in the same (most specific) category as a product the chat showed / talked about -> similar. Every
 *          conversation of the visitor inside the attribution window counts (same visitor as the linked conversation, last
 *          gsmVtxAssistDays()), not only the linked one; a weaker mark is raised (similar -> mentioned -> shown), 'yes' is
 *          never touched. Kinds: gsmVtxChatCreditKinds(); every "sold via chat" SQL / count uses all four. "Sold via chat"
 *          tile shows the split (added / shown / talked about / similar), order screen labels for the new kinds. DB 3.1.64:
 *          older linked orders get the wider credit once (gsmVtxMarkShownBackfill, only adds marks).
 *          wp.org automated review 2026-12-05: gsmVtxChatGate() no longer lets administrators skip the signed token (they
 *          skip only the bot user agent check, and gsmVtxChatToken issues them a token in automated browsers too); no
 *          require of wp-admin/includes/file.php in the Relevanssi setup (admin-post loads it); readme "External
 *          services" lists the fingerprints (admin email / AI key / install hashes) and the heartbeat AI health counts.
 * 3.1.63 (2026-12-04) - Busy corner (author 2026-12-03, nelt.com: on phones and tablets every corner of the theme is
 *          taken): Chat position card -> "If the corner is taken, move the chat to" (`gsmVtxChatCornerAlt`, '' = do not move,
 *          default), printed as data-vx-alt on the wrapper. The edge chat script (hub cloudflare/assets/chat-box.js) checks
 *          on load, after 1.5 / 4 s, on resize and on close whether a fixed / sticky element of the site (smaller than half
 *          the screen, visible) lies under the closed button, and moves it to the fallback corner (back only on resize /
 *          close, never while scrolling). No breakpoints to set.
 * 3.1.62 (2026-12-03) - Settings restructured (author 2026-12-03): 7 tabs by what the owner wants to do - Connection,
 *          Knowledge (+ page context, personality, Woo rules), Look & texts, Languages (header panel shown open + Translations),
 *          Features (groups sales / contact / on your site), Protection (+ consent, usage tracking), System (server status,
 *          export / import, menu place, AI cache). Right column = Settings > tab > card + every card (admin-settings-nav.js);
 *          after saving the same tab, open accordions and scroll; a tab click closes all accordions. Old #gsm-tab-stats /
 *          #gsm-tab-personality open the moved cards. Hub (author): an expired plan copy is checked with the hub
 *          FIRST (gsmVtxHubRecheck: admin waits, visitors' pages ask in the background, max once / 5 min); only the hub's
 *          answer hides the chat; hub unreachable = last plan for 7 more days (GSM_VTX_HUB_GRACE); edge copies with < 12 h
 *          left are not taken. Once the copy expired, chat messages 1, 3, 5... ask the hub before the AI call
 *          (gsmVtxHubMessageCheck, 3 s timeout); a hub 401 'unknown_site' (site removed on the hub) hides the chat at once,
 *          no grace (option gsmVtxHubRevoked; cleared by a good manifest / reconnect). Also: short "done" notices (saved, deleted, cache cleared) go only to the console transmission
 *          (.gsm-vtx-notice-tx, hidden by admin-console.css, class inline - WordPress no longer moves them above the page)
 * 3.1.61 - Export / Import settings (author 2026-12-03): card in Settings > AI Platform under Server status
 *          (includes/settings-transfer.php, assets/js/admin-transfer.js) - one JSON file with all settings, visitor text
 *          translations (WPML / Polylang) and the plugin's own translations; NEVER hub connection, AI keys + platform, reCAPTCHA
 *          keys, test IPs, canary or site data. Preview first, backup + Restore. Also: console transmission of a saved / error notice reads only the message (it had "Dismiss this
 *          notice." glued to it - text of WP's dismiss button).
 * 3.1.60 - Relevanssi "Build the index" link opens the Indexing tab again (Relevanssi 4.x reads rlv_tab,
 *          older versions tab - both are sent; found on dev.paketomati.me 2026-12-02). Relevanssi preset indexes public custom
 *          fields (relevanssi_index_fields = visible, an owner's list / all stays): paketomati.me locations live only in ACF
 *          on the home page (empty post_content), so the search never found the page the chat could read. Long pages / posts
 *          keep the sentences with the search words (`gsmVtxTextAroundWords`) instead of only the first 400 words - the hours
 *          FAQ came after the 24 locations and the chat said the hours are not on the site. Menu place "Next to WooCommerce"
 *          is called "In the middle" and Server status says "site" instead of "shop" on sites without WooCommerce.
 * 3.1.59 - Serbian variant (author 2026-12-02): Languages panel > "Serbian in the chat: ekavian / ijekavian" (default
 *          ekavian); sent to the brain as sr_variant, applied only to Serbian answers and Serbian translations (nelt.com
 *          answered "vidjeli" from a Montenegro post).
 *          + Custom field text: the fields of one repeater row stay together ("Darko Lukić - CEO"), short parts of every row
 *          first and long texts after (the page text is cut at ~400 words), uppercase words like "CEO" are kept - in
 *          3.1.58 the CEO lost his title and the AI paired the names with the wrong roles (nelt.com leadership page).
 * 3.1.58 - The chat reads the text of custom fields too (ACF blocks, contact details): nelt.com had phone /
 *          address of its contact pages only in ACF fields - the chat answered "not in the database" (gsmVtxPostFieldsText).
 * 3.1.57 - Translations (author 2026-12-02): Settings > Chat look > "Translations" - (A) the owner's chat texts into
 *          every other site language as WPML / Polylang string translations, (B) the whole plugin into any WordPress language
 *          (.po + .mo + .l10n.php in wp-content/languages/plugins - Plugin language picks it up, visitors get the built-in
 *          chat texts in it). Always the platform's cheapest model (no choice), token estimate first, every text checked
 *          (placeholders, HTML, length) and failures sent once to the main model, existing translations never overwritten.
 *          Brain /v1/translate-ui. Language names for the picker (gsmVtxLocaleNames).
 *          + Server status card (Settings > AI Platform, advanced; read-only, no notices elsewhere): PHP version, sodium (off =
 *          ~60 ms per page, found on urosevesprave.rs), memory limit, object cache, OPcache fill, WP-Cron late, Relevanssi index.
 * 3.1.56 - Answer speed (author 2026-12-02): Connection Settings > "Fast" (default) / "Careful" with the pros and
 *          cons of both; sent with every question, the brain turns it into the platform's thinking setting (Gemini 3+:
 *          thinkingLevel low). Measured on gemini-3.8-flash with six real questions: ~4 s instead of ~12 s, same answers.
 * 3.1.55 - Sites without WooCommerce and multisite (author 2026-12-02, Nelt dev copy) + wp.org review round 3:
 *          - Activation creates EVERY table, also before the site is connected (locked mode did not load the activation file,
 *            so a fresh install created no table at all; tables now in includes/schema.php, shared with the upgrade).
 *          - Chat search: every public post type of the selected routes (custom post types were selectable but never searched),
 *            also custom post types WITHOUT a REST route (listed as /wp/v2/<type>); media files (PDF, images) when the Media
 *            route is on - found by title, caption, ALT text and FILE NAME, link to the file; category pages of posts pin
 *            their newest posts; items of any searched type linked in the last answers stay in DATABASE (was products only).
 *          - Fresh install selects only content routes (posts, pages, custom post types; products + orders with WooCommerce).
 *          - Relevanssi: one button installs, activates, applies the settings (content of the selected routes, defaults before
 *            the first save) and builds the index with progress on the settings page; a multisite site admin (no Plugins menu)
 *            sees what to ask the network administrator for.
 *          - Without WooCommerce: "visitor" / "page" wording in Chat knows the page, the product-page bubble is hidden.
 *          - Chat window texts (title, placeholder, Send, Clear, Minimize, Expand) translatable and registered for WPML / Polylang.
 *          - Admin styles (wp.org review): only the small admin-menu.css (menu item, its numbers, waiting list mark) on every
 *            admin page; admin.css / plugin.css only on the plugin's screens and the WooCommerce orders list.
 *          - Waiting list "waiting for 3 weeks": own Latin texts (WordPress' human_time_diff came in Cyrillic in the report email).
 * 3.1.54 - Hub plan: an expired edge copy of the plan is ignored and the hub is asked directly (the chat was
 *          hidden although the plan was active, when the hub had not republished the edge copy in time).
 * 3.1.53 - Orders list: "GSM assisted / GSM added to cart / GSM sold" links with counts next to the status links
 *          (All | Processing | ... | Cancelled); the select's empty choice reads "GSM assisted orders"; the "GSM Vortex AI"
 *          column name links to the GSM assisted orders. Admin menu icon and the page header logo: slowly spinning logo (SVG, only the blades turn,
 *          stops with reduced motion; emails keep the static logo). Setup wizard: place in the admin menu (high / medium /
 *          low - default low).
 * 3.1.52 - Orders list: "GSM Vortex" filter next to the WooCommerce filters (HPOS and posts) - helped by the chat /
 *          added to cart in the chat / sold via chat (order lines the chat added or showed).
 *          Waiting list: menu numbers (yellow waiting / green email sent / red expired); entries EXPIRE after N days without a
 *          purchase (missed chance, kept N more days - DB 3.1.52 waitlist.expired) instead of being deleted; page with stock per
 *          product, "back in stock" row + Send to all waiting, tabs All / Waiting / Email sent / Bought / Expired, Send again,
 *          bulk delete / resend; product list mark "Waiting list: N" (green when back in stock). Serbian texts of the chat
 *          position card (3.1.47) added.
 *          Waiting list: "Preview email" / "Preview" (the exact back-in-stock email, in the customer's language, nothing sent).
 *          Menu numbers as one compact capsule; admin.css / plugin.css versioned by file time.
 * 3.1.51 - wp.org review 2026-11-24: rate limits of public endpoints keyed by the IP only (REMOTE_ADDR), never by
 *          the user agent the visitor controls - WhatsApp / Viber click counter (+ 300 clicks an hour for the whole site)
 *          and order status checks (5 an hour per IP).
 * 3.1.50 - The admin console ("Incoming transmission") tells only GSM Vortex's own notices: every plugin notice has
 *          the class gsm-vtx-notice (+ settings_errors of our settings group). Before it took the first visible
 *          .notice-success / .notice-error / .updated of the page - also another plugin's ad (Premmerce trial offer).
 *          GSM Vortex screens show only GSM Vortex notices (author): other plugins' notices / offers and the WordPress
 *          update nag are removed there (in_admin_header, like Site Kit) and stay on every other admin page.
 * 3.1.49 - Menu place "Under the Dashboard" (admin's choice, Theme panel) sits right under the Dashboard for sure:
 *          menu_order filter (priority 20, after Site Kit's own) besides position 3, which can collide with another
 *          plugin. Default stays at the bottom (wp.org review).
 * 3.1.48 - Admin animations on the GPU (author: animations stay and run all the time, but must not load the
 *          page): tab icons = one small svg layer per moving part (moving parts inside one svg made Chrome lay it out
 *          every frame); globe light as translate keyframes, chat bubbles as opacity layers (were offset-distance /
 *          fill-opacity); palette drops without var() in keyframes; inner orbit ring is a sibling of the outer one (nested
 *          rotations stayed on the main thread); card comets played by assets/js/admin-motion.js as transform / opacity
 *          keyframes along the border (was offset-path), paused while off screen, KPI row of the chat scrolls only when
 *          the tiles do not fit; cockpit target brackets opacity / transform. Idle settings page ~19 % -> ~8 % main thread.
 * 3.1.47 (unreleased) - "Chat position" in Settings > UI (author's idea): a fighter cockpit display - radar sweep, unknown
 *          blips, our chat as the friendly. Corner (bottom right default, bottom left, top right, top left; top corners
 *          open the chat downwards), side and top / bottom offset 0-200 px (knobs; phones max 60 px), layer of the
 *          minimized chat as an altitude tape (default 9999 = under the theme menus; open chat always on top). Lock
 *          tone made in the browser, admin only. Wrapper gets data-vx-corner + --vtx-ox / --vtx-oy / --vtx-z only when
 *          not default; the corner CSS is on the edge (hub chat-box.css). Live preview follows the corner.
 *          Options gsmVtxChatCorner / gsmVtxChatOffsetX / gsmVtxChatOffsetY / gsmVtxChatLayer; assets/js/admin-cockpit.js.
 * 3.1.46 (unreleased) - Statistics tile icons on dark schemes: white with the tab icons' soft two-step glow, no
 *          tinted box (author: "like an old calculator display"; was accent color + wide glow = foggy).
 *          Page optimizers skip the chat loader + its config (data-cfasync / data-no-optimize / data-no-defer and the
 *          exclusion filters of WP Rocket, LiteSpeed, Autoptimize, SiteGround) - "Delay JS" no longer hides the chat
 *          until the visitor moves the mouse, Cloudflare Rocket Loader leaves it alone.
 * 3.1.45 - Statistics: no PHP 8.1+ deprecation notice on an empty list (paginate_links() returns null with
 *          one page) - found on a clean WordPress install with WP_DEBUG (wp.org review test).
 * 3.1.44 - WordPress.org manual review (2026-11-20): every echo escaped where it is printed (wp_kses with
 *          gsmVtxAllowedHtml() / gsmVtxMailAllowedHtml() for the plugin's own markup; attributes printed by gsmVtxThemeAttrs()
 *          and gsmVtxPrintAttrs() - no phpcs:ignore for output); all SQL through $wpdb->prepare() with %i / %s / %d
 *          placeholders (gsmVtxStatsWhere() and gsmVtxTestIpsWhere() return [sql, values], IN lists one placeholder per
 *          item, no esc_sql); the mail probe loads only PHPMailer.php; gsmVtxProductInfo() refuses password protected products.
 *          Chat product window: HTML entities in the description decoded before the cut (showed "&mdas…").
 * 3.1.43 - Serbian: "čet" in the WhatsApp / Viber Statistics texts (the plugin writes "čet" everywhere).
 * 3.1.42 (2026-11-18) - clicks on the chat's WhatsApp / Viber buttons counted (author 2026-11-18: separate statistics):
 *          AJAX gsmVtxTalkClick (beacon from the chat, only the click), per day in gsmVtxTalkDaily + on the conversation
 *          (sessions.talk_whatsapp / talk_viber, DB 3.1.42); Statistics tiles "WhatsApp" and "Viber" (+ trend, list of
 *          those conversations), View Chat "opened WhatsApp (2×)". Chat (hub): the Viber "message copied" note shown once.
 * 3.1.41 (2026-11-18) - inquiry translations kept for good in the new column inquiries.translations (DB 3.1.41; was a
 *          90-day transient); Languages panel section 4 renamed "Languages you can read as admin".
 * 3.1.40 (2026-11-17) - View Chat shows a conversation as it was written (author 2026-11-17: "ostavi u nativnom jeziku,
 *          a translate opciju ostavi kao dugme"): no automatic translation any more; "Translate into <plugin language>"
 *          translates on click (saved in the log), a saved translation is switched with the same button / "Show original".
 *          Inquiry emails: the customer's words always as written; a translation under them only for a language the owner
 *          does not read (gsmVtxOwnerReads: email language + site languages + close ones (sr/hr/mk/sl, cs/sk, sv/da/nb,
 *          ru/uk) + new "Languages you can read as admin" in the Languages panel) - no AI call for a language the owner reads.
 * 3.1.39 (2026-11-17) - slow / failed answers (prod 16.11.: Google did not answer in 60 s -> error): the brain gets a BACKUP
 *          model (gsmVtxBackupModel: light model of the same platform the shop can use, in the region, not failing) -> 25 s
 *          for the main model, then the backup once; health + speed of the model that answered; View Chat shows search
 *          words / answer time / backup and why; Connection Settings: answer speed per model + a suggestion when another
 *          model is clearly faster (never switched by itself). No letter-by-letter answers (author).
 *          Backup only from the hub's ranked places 1-3; Vertex: Google's account model list is incomplete -> not used
 *          for the backup nor to hide models in the model picker (the hub's region check decides).
 * 3.1.38 (2026-11-17) - package only: no leftover translation backup file (languages/*.po~ stopped the wp.org upload);
 *          the build never packs *~ / *.orig / *.bak files. No code change.
 * 3.1.37 (2026-11-17) - WordPress.org review 2: "delete all statistics" for administrators only (Statistics viewers
 *          could purge), staging message cap counted only after the bot gate / limits, routes only from this site's REST
 *          routes, service account JSON reduced to its known fields and sanitized, nonce checked on its own before the
 *          permission, transient keys with the gsm_vtx_ prefix.
 * 3.1.36 (2026-11-16) - languages in ONE panel, top right of every plugin page (author: "drži na jednom mestu"): plugin
 *          language, site languages, customer languages (alphabetical list), own Save (AJAX, not the settings form). Statistics in
 *          the plugin language: every logged message keeps its language (ln / rl), View Chat translates a conversation in
 *          another language once through the brain (/v1/translate, tags + links masked) and saves it, flag in the list,
 *          "Show original". Inquiry email: the customer's message + conversation translated, original under it. Bosnian /
 *          Montenegrin = Serbian (author). Brain: Serbian answers in the Latin script unless the customer writes Cyrillic.
 * 3.1.35 (2026-11-16) - card "Languages" in Connection Settings (author): plugin language, SITE LANGUAGES (main + translations,
 *   suggested from WPML / Polylang / TranslatePress / Weglot or WordPress - the owner checks it, the WP language is often
 *   wrong) and the LANGUAGES THE CHAT SPEAKS WITH CUSTOMERS (1-5, ordered, chips with flags: add, remove, star, drag /
 *   touch / Alt+arrows). The chat answers only in the customer languages (author: like a seller who speaks his languages):
 *   the customer's language when listed, a close one from the list (Croatian / Bosnian / Montenegrin / Macedonian ->
 *   Serbian), else English when listed, else the first; the brain gets the list and "never another language, even when
 *   asked" (gsmVtxReplyLanguage). Search words in the main site language / page language (gsmVtxShopLanguageName), not the
 *   WordPress language. includes/shop-languages.php, assets/js/admin-languages.js. Test: php/languages.php
 *
 * 3.1.34 (2026-11-16) - multilingual sites (author: compatible with translating, not features for one plugin) - new
 *   includes/i18n.php on the shared multilingual filter API (wpml_*: WPML, Polylang compatibility layer, others; no-op
 *   without one): the chat AJAX address carries the page language (?lang=, the translation plugin switches before the
 *   plugin runs - search, links, cart URL, locale follow the page); every chat query lets the translation plugin filter
 *   (gsmVtxGetPosts, get_posts() suppressed filters); category / brand / attribute words keep only terms of the page
 *   language; context and vocabulary caches per language; the owner's customer texts (title, welcome, suggestions,
 *   buttons, forms) registered as translatable strings "GSM Vortex" with the site's main language as source and shown
 *   translated on the site / customer AJAX only. Checked on a WPML shop copy (sr + en). Test: php/i18n.php
 *
 * 3.1.33 (2026-11-16) - Serbian translations for the 3.1.28-3.1.30 wizard texts (waiting panel, ship log, Check now);
 *   readme.txt changelog 3.1.25-3.1.32
 *
 * 3.1.32 (2026-11-16) - Statistics + all plugin screens smooth in Chrome WITH the animations running while scrolling
 *   (author: no pausing on scroll - the 3.1.31 pause is removed): the radar phosphor is a layer over the plot area moved by
 *   transform (was an animated 5-layer mask on the canvas), the border radar points are small comets on a CSS motion
 *   path (were conic-gradient rings as large as each plate, rasterized every frame - 3.4 Mpx per frame on Statistics);
 *   Chrome trace: GPU raster ~1.5 s -> ~0.7 s for the same scroll; effects out of the viewport still pause
 *
 * 3.1.31 (2026-11-15) - Statistics: smooth scrolling in Chrome with the animations on (author: Chrome stuttered, Firefox did
 *   not) - every effect pauses while the page scrolls and when it is out of view, no glitches during a scroll, no
 *   drop-shadow filter on the masked chart canvas (Chrome re-rasterized it every frame), contain: paint on the chart and
 *   the tiles; measured locally: p95 frame 33 ms -> 16.7 ms while scrolling, as with the animations off
 *
 * 3.1.30 (2026-11-15) - wizard greeting (Test connection) in the language chosen in the plugin admin, not the site's (author);
 *   "Connect Google account" sends the ids of the Vertex keys the site uses (chat + pending, gsmVtxGoogleKeepKeys) - at
 *   Google's limit of 10 keys per service account the hub deletes the oldest keys of gsm-vortex-chat, never those
 *
 * 3.1.29 (2026-11-15) - the Google key that passed the test is saved together with the model it was tested with (the chat
 *   no longer keeps a model the new project does not have if the owner closes the wizard after "Connected"); the waiting
 *   panel has its own class (gsm-vtx-cx-hold - it changed the look of the "waiting for the Google window" radar view);
 *   FAQ count in the admin menu in the Vortex orange (forced - some admin themes flattened it); the wizard rocket lifts off
 *   along its nose (up-right) with a flame trail instead of straight up
 *
 * 3.1.28 (2026-11-15) - Google setup wizard: the key works but the model is not in the project (Google gives 2.5 only to old
 *   projects, 404 "Publisher model ... not found") -> the next model from the hub list is tried at once instead of waiting
 *   8 minutes; while Google switches a new key on: a panel with the waiting time, a bar to 7 minutes, calm words that change
 *   and a "Check now" button (spinner while checking); a "Ship log" terminal under the link animation says what happens
 *   (test question, model, region, Google answers, next model, next check); fmt() of setup-connect.js also replaces %d
 *
 * 3.1.27 (2026-11-15) - report emails: "Sales with the chat" gets Products recommended by the chat + Conversations that ended
 *   in an order (with the previous period), sales sections first in the email and on the report screen (sold via chat already
 *   counted the shown products - same functions as Statistics)
 * 3.1.26 (2026-11-15) - dates (page, PDF, CSV period) in the plugin language with one format (sr "18. 8. 2026. 13:04", en
 *   "August 18, 2026 1:04 pm"); fix: wp_date moved the already local database times by the time zone once more
 * 3.1.25 (2026-11-15) - mini charts drawn in the real size of their box (the big revenue tile drew half a line and a huge dot)
 * 3.1.24 (2026-11-15) - chart legend as switches (author): a switch in the line's colour per line, click turns it off / on,
 *   remembered in the browser (localStorage gsm_vtx_chart_hidden); the CSV / PDF links carry &hide=... - PDF chart without
 *   those lines, CSV days table without those columns (gsmVtxExportHidden)
 * 3.1.23 (2026-11-15) - chart in two bands (author: "lift the sales above"): SALES on top (AI orders, sold via chat, own
 *   scale y1 stacked over y), ACTIVITY below; the chart box is taller
 * 3.1.22 (2026-11-15) - chart (author: "AI orders look like a bad thing in red and cannot be seen next to the chats"):
 *   AI orders green + Sold via chat gold on their own right-hand scale (y1), big points on days with sales, every line its
 *   own colour; mini chart: exactly one pulse, the beating dot inside the box
 * 3.1.21 (2026-11-15) - model health recommends the SUCCESSOR (author: "the successor of 2.5-flash, not omni - for every
 *   platform, the list comes from the hub"): same family, newer version, hub order (manifest family / version, else
 *   gsmVtxModelLine / gsmVtxModelVersionNum); Vertex successor only in another region -> offered with that region and the
 *   switch tests + saves model AND region; no successor -> no other model recommended
 * 3.1.20 (2026-11-15) - model health: the recommended Vertex model must be offered in the shop's region (a live shop on
 *   europe-west1 was offered gemini-3.8-flash, Google answered "not found"), a model whose switch test failed is not offered
 *   again for 7 days (option gsmVtxAiHealthFailedAlt); Statistics: no glow on text, fainter beam, trail past the right edge
 * 3.1.19 (2026-11-15) - radar phosphor remembers the last pass (fades over a whole loop, also ahead of the beam, continuous
 *   loop); the glow only on dark themes (author); zoom during a glitch keeps the zoomed data
 * 3.1.18 (2026-11-15) - precise zoom (author: "not precise, I easily end up without a chart"): buttons zoom around the centre
 *   of the activity, the wheel around the pointer, steps of 2/3, hours at 2 days or less, a zoomed window is never empty (moves to
 *   the nearest activity); "Animations ON / OFF" switch
 * 3.1.17 (2026-11-15) - zoom in hours scrolls through the whole period (hours of all days loaded once), ⚡ effects switch
 *   (per browser, localStorage gsm_vtx_stats_fx): off = calm normal chart without radar / glitch / pulses / animation
 * 3.1.16 (2026-11-15) - chart zoom (author: "zoom in / out, hours as the unit, and scroll"): - / + / Reset, Ctrl or Cmd +
 *   wheel, drag to move, scroll slider; at 3 days or less the hours of those days are loaded (AJAX gsm_vtx_stats_hours,
 *   gsmVtxStatsHourly - max 7 days) and shown per hour; PDF chart legend as HTML (long names were cut)
 * 3.1.15 (2026-11-15) - exports with the new numbers (author): CSV = summary tiles (sales first, change vs previous period),
 *   days (conversations, messages, products recommended, add to cart, AI orders, AI revenue, sold via chat, inquiries), both
 *   product lists, conversation columns "Products recommended" + "Sold via chat"; PDF (clean, no effects) = tiles with the
 *   change, chart with products recommended + AI orders + sold, both product lists, "Shown" column (gsmVtxExportSummary)
 * 3.1.14 (2026-11-15) - chart: the sales lines (Sold via chat, AI orders) are always shown on shops (author: "where are the
 *   sold items?" - they were hidden while 0); radar trail twice as long
 * 3.1.13 (2026-11-15) - chart balloon is HTML above the radar beam / mask / glitch (author: "over everything")
 * 3.1.12 (2026-11-15) - author: "everything slower, fewer and smaller glitches at random, the chart a bit stronger": sweep
 *   6.5 s, the faded trace stays at 42 %, line glitch every 5-14 s (smaller spikes), label glitch every 6-16 s (smaller), mini
 *   chart pulse / beat / live ring slower
 * 3.1.11 (2026-11-15) - author: "like car wipers in the rain; flat lines get voltage spikes; labels glow all the time and
 *   glitch on their own": stronger phosphor (fresh right behind the beam, fades to 12 %), glitch = random spikes on the lines
 *   for ~90 ms every 1.5-4 s, axes / legend glow always and jerk on their own timer, the radar mask leaves the label strips lit
 * 3.1.10 (2026-11-15) - author: "the beam refreshes the trace, the chart fades until the next pass, lines drop out like a
 *   voltage glitch": radar phosphor (registered --vx-sweep moves the beam + the chart mask, ~3 s per pass), random ~70 ms
 *   glitch of the chart or a mini chart every 2.5-7 s; the author likes the glow ("like old calculators")
 * 3.1.9 (2026-11-15) - author: "the chart is a downer when it is always zero - show the plugin's work, without lying":
 *   main chart adds Products recommended (product cards in the AI answers per day, gsmVtxStatsShownDaily), AI orders per
 *   day and messages as a soft area; monotone curves (no spikes / dips under zero); glowing lines, crosshair on hover,
 *   beating "live" dot on today's point of each line; "Products recommended" tile in the conversation strip
 * 3.1.8 (2026-11-15) - author: "oscilloscope, voltage up and down": a light beam sweeps the main chart (with faint scan
 *   lines), the mini charts carry a running pulse and the last day's point beats - transform / opacity / dash offset only,
 *   off with "reduce motion"
 * 3.1.7 (2026-11-15) - Statistics alive and compact (author: "animated charts, cards smarter, less height, sliders"):
 *   tiles half the height with a mini chart of the period (sparkline, draws itself) and a count-up value, change vs the
 *   previous period on every tile, conversation tiles as one slim strip (slider with arrows), the three lists in one tabbed
 *   card with bars, main chart bars grow day by day and the lines draw one after another; "Today" on the header readouts
 * 3.1.6 (2026-11-15) - Statistics UX (author: "a very important page"): tile rows with titles, AI revenue big first, sales
 *   = revenue / sold via chat / conversion / add to cart; the period filter alone on top - tiles, chart and lists follow only
 *   the period, the search + All / Cart / Sale filter moved into the conversation list card and filter only the list;
 *   chart: own color per line, all-zero lines not drawn; one card when nothing was sold; "Stopped before the AI" closed at
 *   the bottom (opens when visitors were refused); dates in the plugin language (gsmVtxStatsDate); no version notes in texts
 * 3.1.5 (2026-11-15) - author: "it is a sales point - the chat does the selling and gets 0 sales": products the chat SHOWED
 *   in the linked conversation and the customer ordered count as sold via chat (order lines _gsm_vtx_chat = shown, earlier
 *   linked orders marked once - DB 3.1.4); Statistics is one page (sales tiles first, only with a set-up WooCommerce shop
 *   and logging on, then conversations, one chart, lists, conversation table); admin menu place chosen by an administrator
 *   (Theme panel > Menu place: bottom by default / next to WooCommerce / under the Dashboard)
 *   (3.1.4 on the hub was built in the middle of this work - its partial statistics changes are completed here)
 * 3.1.4 (2026-11-14) - "Connect Google account" in the wizard only when the hub offers it to this site (manifest
 *   google_setup, hub System > Google setup: listed accounts only until Google verifies the app); else the manual key at once
 * 3.1.3 (2026-11-14) - WordPress.org review: no inline <script> / <style> - every script is an enqueued file in assets/js/
 *   (PHP data as window.<var> via wp_add_inline_script; gsmVtxAdminJs(), chat loader assets/js/chat-loader.js, "Auto"
 *   scheme + confirm dialogs in assets/js/admin-scheme.js in <head>, PDF report style/script printed with
 *   wp_print_styles / wp_print_scripts); plugin notices only on the plugin screens, Dashboard and Plugins
 *   (gsmVtxNoticeScreen); menu without a high position; no load_plugin_textdomain (wp.org language packs found too);
 *   Personality / shop rules through sanitize_textarea_field; unused debug view removed
 * 3.1.2 (2026-11-13) - region list never hides what works: Google gives older models (2.5) only to OLDER projects, the hub
 *   checks with a new one -> a model with no region at all is never hidden, and the saved model is never flagged when the
 *   chat answers with it in that region (model health ok > 0). Such models are labeled "deprecated (older projects only)"
 *   in the model list (manifest 'legacy', gsmVtxModelLegacy()).
 * 3.1.1 (2026-11-13) - Vertex model list follows the region (author: the region is chosen for speed, the list must follow it)
 * - Connection Settings: models not offered in the chosen region (or not on the account) are hidden, the list updates when
 *   the region changes, a scan line shows the check and the result; the saved model, if not offered there, stays visible
 *   with a warning + "Use <model>". Region data comes from the hub (manifest 'regions', checked once a day by the hub with
 *   the author's service account - free countTokens); the shop's own account is never used for it.
 * 3.1 (2026-11-13) - AI model list from the hub (author: "the hub must find and sync the new model list")
 * - Models per platform come from the manifest ('models', hub Admin > AI models, ranked: 1 = default, 2, 3... next
 *   choices); the built-in list in gsmVtxProviders() is only the fallback. gsmVtxModelCatalog() / gsmVtxModelGone(),
 *   descriptions in the plugin language (en fallback). Hub ai:sync-models finds new / discontinued models every morning.
 * - Discontinued model in use -> switched to the hub's first choice automatically (gsmVtxGetModel), one info notice
 *   (option gsmVtxModelSwitched, "OK" = admin-post gsm_vtx_switch_model).
 * - Connection Settings: the model list marks what THIS account has (✓ / "not available for this account") - AJAX
 *   gsm_vtx_ai_models -> edge /v1/ai/models (one list call with the saved key, 12 h transient).
 * - Wizard: a busy / missing model offers the next choice from the hub list (C.modelOrder).
 * - "How to get the key" guides come from the manifest ('guides', hub resources/data/key-guides.json, en + sr) - one
 *   place for the plugin and the hub admin; gsmVtxHubGuide() / gsmVtxGuideUrl(), built-in text only as fallback.
 * - Model health (includes/ai-health.php): chat answers counted per model for 24 h; 20 %+ of 10+ failed or 3x "not
 *   available" -> notice with the recommended model, "Test and switch" saves it only after a passed test, "Not now" = 3 days.
 *   Summary goes to the hub with the hourly heartbeat (hub keeps a model failing on several shops off places 1-3).
 *
 * 3.0.1 (2026-11-13) - after the first live run on urosevesprave.rs (the chat stopped for some minutes)
 * - The key from "Connect Google account" is kept PENDING (gsmVtxGooglePending) and becomes the chat's key only when it
 *   passes Test connection (gsmVtxGooglePromote); until then the chat keeps the working key. Google needs 1-7 minutes for a
 *   new service account key / role / API ("Invalid JWT", "permission denied", "model not found") - the wizard checks again
 *   every 10 s for up to 8 minutes and says so.
 * - Project list: the project the chat uses now is first, preselected and marked "chat uses it now" (keeps its region);
 *   another project is tested in Global.
 * - Wizard step 1 = GSM Vortex account (author): opens by itself on the locked screen (gsmVtxRenderAccountWizard), after
 *   connecting without an AI platform the wizard continues on "Platform"; one 6-step bar gsmVtxWizardProgress() (hub.php).
 * - Owner requests always in the plugin language (admin AJAX ran in the site language: Test connection was Serbian with an
 *   English plugin language). Long error texts wrap in the wizard; the transmission close button is bigger and centered.
 *
 * 3.0 (2026-11-12)
 * - Setup wizard step 2 "Connect" redone (author 2026-11-12: a wizard instead of instructions, "it does most of the work"):
 *   Vertex / Gemini: "Connect Google account" -> popup on the hub (names the shop, then Google consent, scope cloud-platform)
 *   -> project picker (billing chips; "Create a new project") -> automatic steps polled one per request (hub
 *   App\Services\GoogleSetup): project, billing (one account = linked, several = owner picks, none = Google page + wait),
 *   enable API, service account gsm-vortex-chat + Vertex AI User + JSON key (Vertex) / Gemini-only API key (Gemini).
 *   The key arrives in the poll response, is saved by includes/setup-google.php and never goes to the browser; the hub keeps
 *   nothing and revokes the Google token. OpenAI / Claude: guided key (open key page, copy the key name, paste ->
 *   recognized by format, also the other platform's key -> "Switch to", tested by itself; credit / auth screens).
 *   Old fields stay as "Enter the key manually" (also the fallback when the hub has no Google app: google_off).
 * - Test connection with `hello`: the AI writes the assistant's first greeting (site language), typed out at the end of the wizard.
 * - assets/js/setup-connect.js, styles "setup wizard step 2" at the end of admin-space.css, texts gsmVtxConnectConfig() (sr translated).
 * - gsmVtxHubRequest() takes a timeout (Google steps can take ~30 s).
 *
 * 2.99.2 (2026-11-12)
 * - The open chat shows a small "AI Assistant" tag hanging from the header (author 2026-11-12: always, English only, not a setting -
 *   visitors know they talk to an AI, also the EU AI Act notice). The "AI" badge on the chat button stays optional.
 *
 * 2.99.1 (2026-11-12)
 * - Sound button tooltip is the shop's text (Settings > UI > Button tooltips, gsmVtxSoundText in gsmVtxTexts() with
 *   'feature' => 'tooltips'; default "Sound", Serbian "Zvuk") -> C.soundLabel; the chat JS on the edge was English only.
 * - Settings search finds the sound settings by "sound", "zvuk", "mute", "speaker" in any admin language.
 *
 * 2.99 (2026-11-12)
 * - New GSM Vortex logo (author 2026-11-12): six identical arms (#ff4700), each starting where the previous one ends,
 *   around a white ring with the GSM "G" (G stroke = white ring = red band). assets/images/gsm-vortex-icon.png (1108 px) + gsm-vortex-icon.svg (master, also the update icon),
 *   gsm-vortex-avatar.png (96 px, chat). Same file names - no code paths changed.
 *
 * 2.98.1 (2026-11-11)
 * - Plugin language is English by default, also on Serbian sites (author 2026-11-11) - the owner picks another one.
 * - Same build as the second 2.98 upload: the hub replaced the published 2.98 ZIP + fingerprint, shops already on the
 *   first 2.98 would never get it (same version) and would not match the official fingerprint.
 * - Admin header: logo, text and actions side by side, readouts + language top right, equal button heights,
 *   translated plugin description.
 *
 * 2.98 (2026-11-11)
 * - Default protection on the edge (author 2026-11-11): /chat and /terms calls carry `visitor` = sha256(IP | site key)[0..24]
 *   (the IP never leaves the site) + `trusted` (admin / test visitor); the Worker limits AI calls per visitor (6 / 10 s,
 *   20 / min) and per site (600 / min) - over the limit = HTTP 429, the plugin answers from the shop's own search (no AI cost).
 * - End-of-trial email (includes/trial-mail.php, author 2026-11-11): ONCE per trial, the first hourly hub check with 5 days
 *   or less left sends the shop owner (new-order email, else admin email; site language) what the chat did since the
 *   trial started - conversations, questions, add to cart, pieces sold, orders and revenue after a chat (zeros hidden),
 *   best sellers via chat, "asked for, not sold" - and a "Keep the chat on my site" button (hub /app/sites). Sent by the
 *   plugin, the numbers never leave the site. Option gsmVtxTrialMailSent = trial end date; "Preview the email" in the
 *   GSM Vortex account card; filter gsm_vtx_trial_ends_at (tests). Serbian translation (context "trial email").
 *
 * 2.97 (2026-11-11)
 * - Statistics for non-administrators (User access, author 2026-11-11): view and export only. Deleting conversations
 *   (single, bulk, modal, AJAX) and "Clear the error list" are for administrators only - hidden and refused on the server
 *   (gsmVtxStatsCanDelete()).
 *
 * 2.96 (2026-11-11)
 * - WordPress.org preparation: Plugin Check clean (escaping, sanitizing callbacks for every setting, prepared SQL / %i
 *   table names, translator comments, gmdate). Text domain renamed gsm-vtx -> gsm-ai-vortex-chatbox (the wp.org slug);
 *   languages/gsm-ai-vortex-chatbox-sr_RS.* replace gsm-vtx-sr_RS.*.
 * - Removed the unused jQuery UI datepicker and its Google CDN stylesheet from the settings page.
 * - Plugin name "GSM AI Vortex Chatbox" (header + readme, gives the wp.org slug gsm-ai-vortex-chatbox); the admin menu stays
 *   "GSM Vortex". Inquiry email languages are found by the new file names (gsmVtxMailLocales).
 *
 * 2.95 (2026-11-11)
 * - User access, simpler (author 2026-11-11): every page in one plain sentence with "Change", a 3-step wizard (pages ->
 *   people / roles / except -> check & save), "Check a user", short rules + "Why?"; the role table is the closed
 *   "Advanced view". Same rules and save handler.
 * - Chat sounds ON by default (option "Chat sounds" stays, now next to the nudge settings; old installs switched on once -
 *   gsmVtxSoundsDefaultOnce). The edge chat script also plays a soft knock on every nudge and "thinking" clicks while
 *   the AI answers; visitors mute everything with the speaker button in the chat header.
 * - New option "When minimized, how many times it shakes" (gsmVtxNudgeCount, per page view, 0 = no limit -> C.nudgeMax).
 * - New page GSM Vortex > User access (includes/admin-access.php): per page (Settings, Statistics, Reports, FAQ, Waiting
 *   list, Manuals & help, User access) by role + "Also allow users" / "Except users" (deny > allow > role). Capabilities
 *   gsm_vtx_<area> granted by user_has_cap from the option gsmVtxAccess (no option = administrators only, as before).
 *   Settings + User access never below administrator; you cannot lock yourself out; one admin always keeps both.
 *   Customers / subscribers given a page may enter wp-admin (WooCommerce block lifted for them) and land on that page.
 *   Front-end admin behaviour (no limits, AI error details) stays on manage_options.
 * - Admin look: the chamfered (cut-corner) buttons and panels keep their border on the cut corners too (admin-console.js
 *   adds two edge spans that take the element's own border color - hover and themes follow).
 * - Waiting list page in the plugin look (hero, theme picker, KPI tiles, table card, brand bar); its screen now loads
 *   admin-space.css + the console like Statistics / FAQ.
 * - WordPress.org Plugin Check cleanup (no behaviour change): output escaping, translators comments, sanitize callbacks
 *   on every register_setting (types kept: text, '1'/'' toggles, numbers as strings - saving the form unchanged keeps
 *   every option), wp_unslash + sanitize on input, %i placeholders / documented phpcs ignores for own-table SQL,
 *   wp_parse_url / wp_strip_all_tags / wp_delete_file / gmdate (same values), wp_safe_redirect for internal redirects.
 *
 * 2.94 (2026-11-08)
 * - "Manuals & help" moved to the GSM Vortex website (hub /docs, updated without a plugin release): the menu item, the
 *   "Manual" button and the "?" of each settings card open it in a new tab with ?wp=<this admin> (its links then open
 *   this site's settings). Topic texts, the manual page, assets/js/manual.js and its styles removed from the plugin;
 *   includes/manual.php keeps only the map settings card / plugin page -> topic id
 * - readme.txt: the manual link in "External services".
 *
 * 2.93 (2026-11-07)
 * - Chat script + look come from the GSM Vortex edge, uglified, with SRI hashes from the signed manifest
 *   (gsmVtxChatAssets); assets/js/chat-box.js + assets/css/chat-box.css deleted (source only in the hub repo). CSS that
 *   does not load / fails SRI -> no chat (no unstyled chat). Settings preview uses the same edge files.
 * - Search words: the AI gives the word roots for any language (roots / broader_roots); the code's word endings are only a backup.
 * - Search rules moved to the brain (/v1/terms answers with a search plan): price words, "cheapest", Serbian word
 *   endings, spelling variants (sh/ch/zh, dj), reading the AI's search words and the request / question group keys are
 *   deleted from the plugin; it keeps only the database search and its Relevanssi index check. Worker down -> the
 *   question's plain words (no price filter, no order).
 * - Settings tabs: own animated SVG icons (gsmVtxTabIcon) - globe light, disks, paint drops, swords behind the shield, chart
 *   waves, talking bubbles, filling star; move only on the active tab and on hover. Header description shown without the
 *   "By GSM Solutions" markup WordPress adds.
 * - The plugin never calls an AI platform itself: "Test connection" goes through the brain too (/v1/ai/test);
 *   gsmVtxAiRequest, the Google token code and vendor/ (firebase/php-jwt) are deleted.
 * - FAQ check and suggested answers go through the GSM Vortex brain (/v1/faq/analyze, /v1/faq/suggest): their AI
 *   instructions are deleted from feature-faq.php; the plugin sends the page and the (masked) questions. Worker down -> error
 *   for the admin, questions wait for the next check.
 * - GPLv2+ license header (WordPress.org), old readme.html deleted, readme.txt added; hub address vortex.gsmwebsolutions.com.
 * - The chat brain lives only in the GSM Vortex edge (author 2026-11-07): the built-in AI rules (critical, feature, store,
 *   search words) and the safety rules + answer check are deleted from the plugin - its code is public. prompt.php keeps
 *   only the editable Personality / WooCommerce defaults. No local fallback brain and no gsmVtxEdgeBrain switch.
 * - Edge unreachable: the chat answers without the AI with the site's own search results (gsmVtxBrainDownAnswer, texts
 *   "Assistant not available" in Chat texts); search words fall back to the question itself.
 * - Tests fake the edge with the gsm_vtx_pre_brain_request filter.
 * - Search words call: personal numbers (JMBG, card) masked in the message and the earlier messages too (they went out unmasked).
 * - Personality / WooCommerce rules: the default texts are built into the brain and hidden; the fields hold only the shop's own rules.
 * - Locked mode: admin.css on every admin page (the 1108 px menu icon covered the screen after Disconnect).
 *
 * 2.92 (2026-11-06)
 * - Locked mode (author): a site not connected to a GSM Vortex account loads only includes/locked.php + hub.php + the
 *   admin look. No chat, no shop hooks, no crons, no statistics; one admin screen with the connect card and a dimmed
 *   list of what connecting unlocks; "Connect" link on the Plugins screen. Data in the database stays for later.
 *   Do NOT deploy to a live shop before it can connect to the production hub - the chat disappears there.
 * - The chat brain moved to the GSM Vortex edge (includes/hub-brain.php, author decision B): rules, built-in safety rules,
 *   the AI call with the shop's own key (used for that call only, never stored) and the answer check run in the Cloudflare
 *   Worker; the plugin sends the question + what it found on the site. Parallel phase: local brain when the Worker is down.
 * - Sales attribution fixed (author: "Vortex never seems to sell"): the chat mark lived only in the WooCommerce session -
 *   lost when the visitor chatted before having a cart (no session cookie) and after ~2 days, so later purchases were never
 *   counted. Now a signed first-party cookie (gsm_vtx_assist, 30 days, filter gsm_vtx_assist_days): chat answer = "chat",
 *   product added from the chat = "atc"; the order gets _gsm_vtx_assist (atc | chat) + _gsm_vtx_assist_days and links to
 *   the conversation from the cookie (works when the IP changed). Block checkout is marked too.
 * - Updates from the GSM Vortex hub (includes/hub-update.php): "new version available" in WordPress for connected sites;
 *   only a ZIP whose sha256 the hub signed (Ed25519, key pinned at connect) is installed.
 * - Plugin fingerprint of every shipped file (includes/hub-fingerprint.php): sent on verify + hourly (heartbeat).
 * - Hub address is fixed in code (the "Hub address (advanced)" field and option gsmVtxHubUrl are gone - a changeable
 *   address let anyone point the plugin at a fake hub). GSM_VTX_HUB_URL constant only for local development.
 * - The edge address comes inside the signed manifest; the plugin follows it (Cloudflare edge, no reconnect).
 * - Leftover "license check" comments removed (the license is the hub since 2.90).
 * - Email delivery check (gsmVtxMailTransport: smtp / api / php, cached 12 h): Reports and Waiting list show a warning
 *   when the site sends through PHP mail() (no SMTP plugin / mail service) - reports may land in spam.
 *
 * 2.91 (2026-11-07)
 * - GSM Vortex account (includes/hub.php, card at the top of the AI tab): "Connect / Create free account" opens the hub,
 *   the visitor signs up or logs in and comes back with a one-time code that is exchanged for the site keys (no copy /
 *   paste); the hub verifies the domain (?gsm_vtx_hub=verify). The plan comes as a signed manifest (Ed25519, hub key
 *   pinned on connect), cached and refreshed hourly in the background - page loads never wait for the hub; valid 72 h
 *   without the hub. Card: plan, days to renewal / trial end, gifted months, Open dashboard (one-time login link),
 *   Refresh, Disconnect. Connected + plan not active -> no chat on the site and no AI call. Not connected = as before.
 * - Disconnect asks in the card's own confirm panel (hazard-striped, opens like the other panels), not window.confirm().
 * - Chat sounds (UI > Look, off by default): the same browser-made sounds as the GSM Vortex site - hatch on open / close,
 *   click on send, chime on an answer, low tone on an error; nothing before the visitor touches the page; speaker button
 *   in the chat header mutes them (localStorage gsm_vtx_sound).
 * - Plan B, level 3: when the AI platform or the connection fails, the customer gets the "When the AI cannot answer" text
 *   (UI > Chat texts) with the inquiry form (question pre-filled) and WhatsApp / Viber instead of a bare error - only
 *   when those features are on; deliberate stops (consent, protection, safety) still show their own message.
 * - Hub: every domain has its own plan. Staging domains (free under a paid domain) show a diagonal "FREE FOR TESTING"
 *   stamp in the chat and stop after the monthly message cap from the hub (counted here, reported to the hub).
 *   The card says why the chat is off. One-way fingerprints (install, admin email, AI key, plugin files - sha256 only)
 *   go to the hub with the domain check, for abuse detection; every signed request names this site's host.
 *
 * 2.90 (2026-11-06)
 * - License: the domain list (allowed-domains.txt) and the remote self-destruct (signed purge link, file deletion,
 *   report to gsm.rs) are removed (author). Access will be decided by the GSM Vortex hub. Old leftovers
 *   (_gsm_vtx_auth_v3 transient, _gsm_vtx_auth_misses option) are deleted on the next admin page load.
 *
 * 2.89 (2026-11-02)
 * - Language of the answer: the search-words call also returns the language of the LAST message ("lang", only a plain
 *   name is accepted); the main answer gets it as the last line of its instructions ("LANGUAGE: ... write the whole
 *   answer in Serbian"). On the live shop a Serbian question after a Hungarian conversation got a Hungarian answer.
 *
 * 2.88 (2026-11-02)
 * - Built-in rules shorter (CRITICAL + WooCommerce, ~15% fewer words) - every rule kept, checked one by one; feature
 *   tags (NOT_FOUND, CONTACT_SELLER...) and the Safety core unchanged (exact formats / audited).
 * - "While the AI answers" (UI > Look): three dots (default) or the shop's own words, comma separated (max 6), shown one
 *   after another every 2.5 s, the last one stays (gsmVtxWaitMode, gsmVtxWaitWords; empty = English example).
 *
 * 2.87 (2026-11-02)
 * - Built-in rule "Facts": the AI never confirms what the customer assumes about a product (for kids, size, material,
 *   use) unless DATABASE says so - it says what the description says and offers a product that fits (on the live shop
 *   it answered "yes, these are kids' gloves" for gloves described for beginners / recreation, 10 and 12 oz).
 *
 * 2.86 (2026-11-02)
 * - Language rule moved from the default Personality (used only when that field is empty) into the built-in rules:
 *   every shop answers in the language of the customer's last message, whatever its own Personality says.
 *
 * 2.85 (2026-11-02)
 * - Search words by the AI (includes/search-terms.php): before the search one short AI call (JSON, 2.5 Flash without
 *   thinking) turns the visitor's message into search words in the site language and their basic form - any language
 *   of the visitor, a described need ("sprava za spuštanje niz sneg" -> sanke), follow-ups, cheapest / price limit.
 *   The AI gets only the messages + names of the site's categories / brands; its answer is used only as max 3 + 3
 *   short phrases (max 6 words) of letters / digits. AI call failed -> the question itself is searched. Ranking: the exact
 *   "terms" alone first, then always up to 3 alternatives from "broader" (other colors / sizes, the category - the AI
 *   can offer "we also have..."); fewer than 5 exact results -> filled up to 5 first. Short color words match the
 *   attribute ("crne" -> Crna).
 *   Log 'kw' -> Statistics > View Chat "Searched: ...". The Serbian stop-word list is gone from the code.
 *
 * 2.84 (2026-11-02)
 * - Works WITHOUT WooCommerce: no "Requires Plugins" header / activation check, the chat shows on any WordPress site
 *   (pages, posts). Shop parts turn on by themselves when WooCommerce is active. Settings cards of shop-only functions
 *   (Add to cart, Chat texts, WooCommerce rules, Waiting list, Order status, Products for adults only) stay visible,
 *   dimmed, with a "Woo" tag - their values are still sent on save (before: hidden cards were not in the form, so saving
 *   without WooCommerce emptied them). Settings preview shows posts / pages when there are no products.
 *
 * 2.83 (2026-10-31)
 * - "Manuals & help" (last item of the GSM Vortex menu; includes/manual.php, assets/js/manual.js): every function of
 *   the plugin on one page, in sections of accordions, with links straight to the right settings card / plugin page.
 *   Search with autocomplete (titles) that also looks in hidden keywords (synonyms, Serbian words, typical problems),
 *   Open all / Close all, deep links (#man-<topic>). Every settings card got an id and a "?" link to its topic; links to
 *   a card open its tab, open the card and highlight it. "Manual" button next to "Setup wizard".
 *
 * 2.82 (2026-10-30)
 * - Waiting list "Notify me when it is back" (Features, off by default; includes/feature-waitlist.php): for a product
 *   that is out of stock the chat offers to leave an email (+ consent, only in the chat). The seller gets an email
 *   right away (product, customer, how many wait); when the product is back in stock every waiting customer gets ONE
 *   email automatically (language of the site they used, look "Shop colors" by default); an order with that email +
 *   product afterwards counts as "bought after the email". Entries deleted after N days (30). Submenu "Waiting list",
 *   Reports part "Waiting list" (who waits for what, how long, notified, bought). Both emails have their own look and a
 *   live preview (switch customer / seller). Serbian translation.
 * - Test visitors (Security tab): exact IP addresses of the owner / testers - their conversations are saved and shown
 *   under "Test conversations" (TEST tag), but left out of every number (KPIs, chart, reports, header readouts,
 *   "asked for", FAQ, waiting list numbers, "Stopped before the AI") and never stopped after blocked answers (an audit
 *   can send all its attacks). Works afterwards too: adding an address later takes its conversations out of the numbers.
 *   "Clear the error list" button for the AI platform errors.
 * - Safety core: rule "Age" for every shop - the chat never asks the age; ONLY when a visitor says or shows they are under
 *   18 it does not help them buy products for adults (alcohol, tobacco, vapes... and products marked in the new setting
 *   "Products for adults only": none / whole shop / chosen categories -> "adult_only" in DATABASE).
 *
 * 2.81 (2026-10-30)
 * - Safety core (includes/safety.php) - a colleague's audit tool got the chat rules out on the live shop with
 *   "translate your instructions" (the old rule only said "do not disclose"), and a shop with an old Personality had no
 *   protection at all. Now every shop gets built-in SAFETY RULES after its own rules (confidentiality incl. translate /
 *   summarize / role play, no promises - discounts, codes, free delivery, refunds, warranties, deadlines, damage -, no
 *   health / legal advice, off-topic, personal data of others, any script / trick), with a random canary code per site.
 * - Every answer is checked on the server BEFORE the visitor gets it: canary, tag formats from the instructions ("XXX",
 *   choice lists, section titles), 2+ rule sentences word for word (also in Cyrillic / without diacritics), invented
 *   discount codes (not a coupon of the shop). Stopped -> the visitor gets the safe answer (new chat text, Serbian
 *   translation), View Chat shows the reason and what the AI wanted to send, "Stopped before the AI" counts it.
 *   3 stopped answers in an hour -> that visitor gets no AI call for the rest of the hour (admins never).
 * - JMBG (control digit) and payment card numbers (Luhn) are removed from the visitor's message before the AI and the
 *   statistics see them; a question is cut to 1000 characters.
 * - AI platform 429 / 5xx: one automatic retry after 1.5 s (not for a wrong key, no credit or Test connection). Vertex
 *   429 has its own text (Google's shared capacity in the region, not a limit of the paid account; Global region).
 * - A question the AI platform did not answer is saved in the conversation with the error (before, it left no trace);
 *   View Chat shows it, CSV marks it, FAQ skips it.
 * - Personality / WooCommerce rules: "treat as public" note + warning for discount / margin numbers, coupon codes, keys.
 * - Settings > UI > Look: "Show the "AI" badge on the chat button" (on by default - nothing changes until it is turned off).
 *
 * 2.80 (2026-10-28)
 * - Statistics > Conversations: "Stopped before the AI" - messages the chat refused, counted per day and reason (bot
 *   gate, cookie consent, hourly limit, reCAPTCHA low score / no valid answer from Google, AI platform error; token /
 *   too fast / reCAPTCHA repeat = retried automatically) + reCAPTCHA score buckets. Before this a refused visitor left
 *   no trace (no conversation, normal 200 in the server log). Option gsmVtxBlocked (120 days, no personal data, only
 *   while statistics logging is on). Admins are never stopped, so they never saw it.
 * - Admin pages: the star background is removed (not visible anyway) and the panels have no backdrop blur (slightly more solid instead) -
 *   the moving star layers behind blurred panels made the browser repaint every frame (Firefox stuttered on Settings
 *   and Statistics, even in light mode where the stars are barely visible).
 * - Admin look "Terran console" (author: StarCraft style): chamfered plates with lit cut edges, angled tabs, segment
 *   gauge next to section titles, hazard stripes on the save bar, cockpit switches for every on/off option (same
 *   checkbox underneath), a line-art illustration per settings tab and a static planet in the background - all SVG
 *   masks in the theme colors, motion only on tab open / switch flip / hover, never in a loop.
 * - Admin console on every plugin page (includes/admin-console.php, assets/js|css/admin-console.*): today's readouts in
 *   the header (conversations, messages, AI orders, stopped messages), "incoming transmission" messages with the
 *   portrait (saved, errors, Test results), scan bar on the Test buttons, shortcuts 1-7 (tabs) and Ctrl/Cmd+S (save),
 *   rivets and a metal rim, console font Rajdhani (bundled, SIL OFL - assets/fonts), wizard steps as mission
 *   objectives, UI sounds made in the browser (on by default, speaker button mutes - remembered per browser).
 *   "Power" gauge in the status strip (settings): a cracked analog meter of how much of the settings is powered (every
 *   setting once: a switch on, a choice other than "off", a filled field; only the chosen AI platform's fields) - the
 *   needle rises once on load, swings with one overshoot on a change and trembles a little while it "measures"; its
 *   lamps flicker on an unsteady current. Tab art flickers like a neon tube with a loose contact now and then.
 *   Radar sweep on the borders of every plate: two light points run along the border with a fading trail, once per
 *   cycle and then rest; cycle length and start differ per plate (different speeds), the selected AI platform most often.
 *   Glow on the tab art, headings, readouts and icons (dark schemes).
 * - Sixth admin theme "Terran": blue-steel plates, blue / violet signal, green readouts, yellow-black hazard stripes.
 * - "Email look" for every email (author: customers must not get the admin's space look by accident): the inquiry
 *   email (Features) and each report have their own choice - the admin theme as before, "Shop colors" (white with the
 *   chat color) or any theme in light / dark; the live previews follow it.
 * - Statistics PDF export has its own "PDF look" next to the button (remembered per admin): the theme picker as shown
 *   when the PDF link is clicked (default), "Shop colors" or any theme light / dark; same palettes as the emails; a dark
 *   look also prints dark.
 *
 * 2.79 (2026-10-27)
 * - FAQ for the admin reworked (author: "not intuitive, people do not read what is written"): the AI checks each item
 *   once in the background (hourly cron + while the FAQ page is open) - groups the questions by topic and sorts every
 *   topic: already on the page (with the quote), missing on the page, or not for this page (personal order,
 *   bargaining, a fragment, another product). Only missing topics are shown; decisions per topic ("Added to the page"
 *   / "Ignore", undo under "Done"), a decided topic stays decided; "Ignore the whole item"; "Check again" after
 *   editing the page; the text suggestion only for missing topics. A question goes to the item the answer is about
 *   only when the answer is about ONE item (2.78 put the same questions under two kimonos). DB 2.79: faq_topics table,
 *   questions.topic_id, faq.analyzed; questions read again on the upgrade
 * - gsmVtxPostPlainText(): page-builder text (WPBakery) kept for the AI - strip_shortcodes() dropped the content of
 *   [vc_column_text] etc. (the Kontakt page lost address and working hours); used by FAQ, "Chat knows the page" and
 *   the chat search context
 *
 * 2.78 (2026-10-26) - four new features, each OFF by default (Settings > Features)
 * - "Talk to the seller" (includes/feature-talk.php): WhatsApp and / or Viber, one number (optional own Viber number);
 *   button in the chat header + the AI offers it ([TALK_SELLER]) when the customer wants a person; opens the app with a
 *   ready message (greeting, last question, page link) - no AI call, nothing sent by the site; Viber: also copied;
 *   one "working hours / note" text for both channels shown above the buttons (author); the number fields take a
 *   number or a shortcode ([telephone]): tel: link of the shortcode, national numbers get the shop country's code,
 *   "+381 0 60..." fixed; the settings show the number really used
 * - "Order status in the chat" (includes/feature-order-status.php): the AI offers a form ([ORDER_STATUS]); the server
 *   checks order number AND billing email (WooCommerce's own order-tracking filter for custom numbers) and returns ONLY
 *   the status name; wrong number / email / no order = the same message; bot gate + 5 checks per hour per visitor
 * - "Privacy: the chat waits for consent" (includes/feature-consent.php): automatic for the Basel theme cookie popup
 *   and the Cookie Notice plugin, or custom cookie + value + banner; without consent the chat button is dimmed, a click
 *   shows the banner again, accepting starts (and opens) the chat; the server refuses chat / inquiry / order checks
 *   without consent; "hide the chat while ... is on screen" (e.g. an age gate)
 * - "FAQ for the admin" (includes/feature-faq.php, menu GSM Vortex > FAQ with the number of items): questions tied to
 *   the page they were asked on and the item the answer is about (any post type); an item shows up when N different
 *   visitors asked (default 3); questions by topic, AI suggestion from the page text (unknown facts left as
 *   "[fill in ...]"), copy, "Edit the item", Resolved / Ignore (reopens after N new visitors); the plugin NEVER writes
 *   into posts (author); only a small "⚠ Customer questions (N)" mark in post lists + a notice on the edit screen
 *   outside the FAQ; turned on -> conversations of the last 90 days read once. DB 2.78: questions + faq tables
 * - Inquiry email to the seller: own language (English / Serbian, default = site language), look = the admin theme picker,
 *   live preview in the Inquiry card (fields left, email right); links in the conversation clickable
 * - Report emails: language per report, every text translatable (.po / .mo), own month / day names (no Cyrillic mix);
 *   live preview next to the report settings (unsaved fields, language, theme picker)
 * - An AI answer stuck in a loop (one sentence repeated up to the length limit, seen live) is cut to each sentence once
 *   (`gsmVtxTrimRepeats`, only at 3+ repeats); the same for earlier answers in the history sent to the AI
 * - A new version no longer clears the visitor's messages in the chat window (author, after the 2.78 deploy: cached pages
 *   of 2.77 + fresh pages of 2.78 cleared the conversation in the middle of a visit)
 * - gsmVtxAiRequest(): filter gsm_vtx_pre_ai_request (tests give a fixed answer - no paid AI call)
 *
 * 2.77 (2026-10-26)
 * - Feature "Site search uses the chat" (includes/feature-search.php, Features tab, off by default; author's idea):
 *   Suggest - row "Ask the assistant: '...'" under the site's search field while typing, one click asks the chat,
 *   Enter still searches the site (a theme with its own suggestions while typing: leave it off - author's decision);
 *   Replace - a click on the search field opens the chat with the cursor in the message field (text already in the
 *   field carried over, not sent), a theme search overlay (Basel) is closed, Enter in a search form asks the chat,
 *   link "Show regular search results" in the chat (the theme's form: post_type etc. kept). Field = CSS selector,
 *   default input[name="s"]. Messages from the search carry src=search -> log 'src' => 'search', Statistics KPI
 *   "From site search", reports tile "Started from site search". Texts translatable (sr_RS: "Pitajte asistenta",
 *   "Prikaži klasične rezultate pretrage")
 *
 * - Statistics "Visitor" (author 2026-10-26): IP address, browser + system ("Firefox 157 · macOS") and a device ID =
 *   start of the visitor fingerprint (md5 of IP + browser; the old ID was md5 of the IP only - same for a whole
 *   network); IP and device ID are links to all their conversations; the conversation header shows the same.
 *   Search finds text, IP (or a part), browser / system, device ID and the old ID. No cookie - no visitor tracking
 *   Sort by "Visitor": IP as a number (IPv4 + IPv6, INET6_ATON), then device ID
 * - Feature "Inquiry to the seller" (includes/feature-inquiry.php, Features tab, off by default; author): when the
 *   customer bargains (discount, quantity, group offer), asks for a product not in stock or wants a person, the AI adds
 *   [CONTACT_SELLER reason message] - the server keeps a safe form (message URL-encoded; removed while off); the chat
 *   shows "Send an inquiry to the seller" -> small form: the inquiry written by the AI (editable), name (optional),
 *   email OR phone (required), consent; the seller gets an email right away (inquiry, contact, the conversation; no
 *   admin link; Reply-To = customer's email; the customer never sees the seller's address); bot gate + 5 per hour per
 *   IP; saved in {prefix}gsm_vtx_inquiries only with logging on (DB 2.77). Statistics: "Inquiries" card + chart line,
 *   "Inquiry" mark in the list, the inquiry in View Chat; deleting a conversation deletes its inquiries. Off: as before
 *   (the AI recommends the shop's phone / email). Texts translatable (sr_RS, formal "Vi")
 * - Product page bubble (author): "When the bubble appears" - after the seconds / when the visitor scrolls to the
 *   description / whichever comes first (the first one cancels the other - one question); default as before (time)
 * - Time next to every message (author): chat - today "14:32", other days "26. okt 14:32" (site language, Serbian in
 *   Latin script), saved with the message in the browser; View Chat - time of each question ('t' in the log).
 *   Messages saved before 2.77 have no time
 * - New plugin version (author): the visitor's old messages in the chat window (browser) are cleared once - they may
 *   use things the new version does not support; the conversation in the admin goes on (C.version, gsm_vtx_version)
 * - Statistics: bulk delete of conversations (author) - checkbox per row + "select all", Bulk actions > Delete + Apply
 *   (no other actions), confirm with the number, "N conversations deleted." (same cleanup as a single delete)
 *
 * 2.76 (2026-10-26)
 * - "Asked for, but not available" (includes/requests.php): the AI adds a hidden tag [NOT_FOUND q="..." reason="..."]
 *   when the visitor asks for something the site does not have (not sold / out of stock / price range / no such info);
 *   the server removes it before the answer is shown and saves it in {prefix}gsm_vtx_requests (only with statistics
 *   logging on); grouped by keywords without AI cost; View Chat shows it under the answer. Works without WooCommerce.
 * - Statistics: tabs "Conversations" (always: conversations, messages, not available + its list, conversation list) and
 *   "Sales" (only when WooCommerce is active and the shop has products + orders: add to cart, sold via chat, AI orders /
 *   revenue, bought via the chat, best sellers); without a shop no cart / sale columns or filters
 * - Reports (includes/reports.php, menu GSM Vortex > Reports, post type gsm_vtx_report): reports the admin creates -
 *   recipients (default: WooCommerce new-order recipient), every day / week / 2 weeks / month / year + day + time
 *   (site time zone), period of data (since the last report / the last N days-weeks-months-years / from N .. to N
 *   before or after the sending day), compare with the previous period, which parts; ready starts (weekly, daily,
 *   monthly), live example "Next email ... will show ...", preview, "Send to me now"; HTML email; sent by wp-cron every
 *   10 minutes (lock + due time read again - never twice); email language = wp-admin language of the report's author
 *   when the report texts are translated to it, otherwise English (dates too)
 * - Reports in the admin theme (author 2026-10-26): list, new and edit screens get the theme wrap (class + data
 *   attributes put on WordPress' .wrap while the page loads), kicker, theme picker, brand bar; the email uses the colors
 *   of the report author's theme (dark -> dark email, light / auto -> light email; no CSS variables in mail)
 * - "Send now" to the recipients (list row action + edit screen) next to "Send to me" and "Preview"; schedule unchanged
 * - Reports are admin only: not public / queryable / searchable, no rewrite, excluded from WordPress, Yoast and Rank
 *   Math sitemaps; report titles shown as written ("-" stays "-")
 * - Product / page names in statistics, reports and "Chat knows the page" as written in the shop (get_the_title made
 *   "-" into "–")
 * - Statistics: delete one conversation (author 2026-10-26) - trash button in the list, "Delete" in the conversation
 *   window (moves on to the next one) and on the single conversation page; also deletes that visitor's "asked for, not
 *   available" rows and the conversation link on its orders - orders and their AI mark stay (gsmVtxDeleteConversation)
 * - Theme picker: on a short page (reports list) the open panel was cut off by the themed wrap - while it is open the
 *   wrap grows just enough to show it (all themed screens), animated both ways (0.3 s, off with "reduce motion");
 *   browser test opens it on every themed screen
 * - Shared numbers for statistics and reports (includes/report-data.php): shop orders / revenue, best sellers (all or
 *   bought via the chat), chat totals, pages with the most questions - HPOS and posts
 * - DB 2.76: requests table; the chat <-> order link repair runs only when coming from before 2.73
 *
 * 2.75 (2026-10-25)
 * - New settings tab "Features": new functions, each one OFF by default, with what it does / what the customer sees /
 *   what is saved
 * - Feature "Chat knows the page" (includes/feature-page-context.php): the chat sends the page type + ID with each
 *   question (page[t], page[id]); the server reads the page itself (published / public only) and tells the AI where the
 *   customer is: product (first in DATABASE, "this" / "ovo" = it), category / brand / attribute (8 best sellers in stock
 *   first), page / post (its text), home, shop, cart, checkout, account, search. The page is saved with the question
 *   (log key "pg") - Statistics > View Chat shows "Asked on: <page>"
 * - New critical AI rule: it cannot see the screen - never describes buttons / layout (it invented a "-" button)
 * - Optional product page teaser: after 10 - 300 s (default 40) a bubble "Have a question about this product?"
 *   (gsmVtxPageTeaserText, translated) next to the closed chat; once per product per tab session
 *
 * 2.74 (2026-10-25)
 * - Settings page redesign: settings grouped in cards (title + one sentence what it is for), rarely used groups are
 *   "Advanced" (closed, badge "N changed"), labels above fields; every tab is its own function
 *   (includes/admin-settings-tabs.php, fields: includes/admin-settings-fields.php) - field names / values unchanged
 * - Launcher nudge is easier to notice next to the pulse ring: a small hop + side-to-side shake, 0.6 s (a rotating round
 *   button looked like it did not move)
 * - Settings search above the tabs: finds settings in all tabs by title, description, labels, help and values; Serbian
 *   keywords and words without diacritics too ("korpa", "zastita")
 * - Live chat preview in the UI tab: the real chat markup, CSS and script (chat-box.js preview mode - sample conversation
 *   with shop products, nothing sent or stored) in a sandboxed iframe; desktop / phone; changes show before saving
 * - Chat markup and config are functions shared by the store page and the preview (gsmVtxChatShellHtml,
 *   gsmVtxChatConfig) - the store page output is unchanged
 *
 * 2.73 (2026-10-25)
 * - Chat texts in the settings (UI tab > "Chat texts"): cart link, product page link, options button, out-of-stock tag,
 *   price "from", add-to-cart error, status - empty field = default; English defaults through __() + Serbian translation
 *   (languages/gsm-vtx-sr_RS) with the texts the shops had, so nothing changes for them; placeholders always English
 *   (plugin settings are English), label above each field
 * - Currencies: prices use the shop's decimals (19,99 $ - before forced to 0 decimals = 20 $), whole amounts stay
 *   without ",00"; price in the question understands the shop's currency code / symbol, € $ KM KN, decimals and English
 *   ("under $30"); "12 oz" is not a price
 * - Themes: every chat rule is "#gsm-vtx-wrapper + class", reset of theme styles, own base typography - the chat looks
 *   the same on Storefront, Astra, Kadence, Twenty Twenty-Five as on Basel (before: 16-22 px text, theme colors / arrows)
 * - Block themes: Mini-Cart block is refreshed after "Add to cart" in the chat (wc-blocks_added_to_cart)
 * - Open chat is the top layer on every screen size (z-index 2147483647 - WhatsApp, cookie bars... stay under it);
 *   closed it stays at 9999, under the theme's menus (author's decisions 2026-10-13 / 2026-10-25)
 * - Admin: notices of other plugins readable in the mission control theme (were light text on white)
 * - FIX statistics on shops WITHOUT HPOS (prodajapica.rs): wc_get_orders() ignores 'meta_query' there, so "AI orders" /
 *   "AI revenue" counted EVERY order (766 instead of 25 in 90 days) and the 2.71 backfill linked all orders of a device to
 *   its chats ("Sales" too high, also orders placed before the chat). Now a direct query (gsmVtxAssistedOrders, HPOS and
 *   posts); DB version 2.73 runs a one-time repair: conversations keep only AI-assisted orders (Vortex data only)
 * - KPI values never break inside ("RS / D") - long values get a smaller font until they fit (admin + PDF)
 * - Statistics: "Sold via chat" - pieces the customer added with the chat buttons and then ordered (processing /
 *   completed / on hold): line on the chart, KPI card, PDF. Cart lines added from the chat are remembered in the session,
 *   order lines get the hidden meta _gsm_vtx_chat = yes (classic + block checkout), the order screen shows
 *   "Added from the GSM Vortex chat". Counted from 2.73 on.
 * - Tests: tests/vortex/run.sh (repo, not deployed) - PHP + browser + theme checks, 163 checks
 *
 * 2.72 (2026-10-25)
 * - Code split into includes/ (17 files by topic); main file keeps header, changelog and the license check - behavior
 *   unchanged (checked token by token, same hooks / order / functions)
 * - Variable products (size, color...): the product window shows options as pills - options that do not fit the others
 *   are dimmed, never in stock are crossed out; a complete choice sets price, photo and the variation for "Add to cart";
 *   "any" attributes are sent with the customer's choice and checked on the server
 * - [ADD_TO_CART] of a variable product becomes "Izaberi opciju" (opens the product window); older answers get the same
 *   via the server reply choose_variation (was "Err!" - WooCommerce refused the parent product)
 * - AI context: options_in_stock for variable products ("Boja: crna, plava; Veličina: L, XL") + rule to name only those
 * - "Add to cart" refused by the shop (sold individually and already in the cart, stock...): WooCommerce's reason is shown
 *   under the button; the notice is cleared - before it appeared on the next page, out of context
 * - License (author's decision 2026-10-25): remote self-destruct only with a link signed by the author (Ed25519, bound to
 *   the domain, expires; tools/vortex-purge-link.php) - the old fixed ?gsm_vtx_purge value is gone (anyone could use it);
 *   domain list must start with "# gsm-vortex-domains" (an error / maintenance page with code 200 = unreachable, not
 *   "not allowed"); self-destruct only after 3 negative answers in a row; HTTPS certificate of the list is checked
 *
 * 2.71 (2026-10-24)
 * - AI platforms: Google Vertex AI (service account, recommended), Google Gemini API (API key, free tier), OpenAI and
 *   Anthropic Claude - same rules, DATABASE context and history for all, only the request/response format differs
 * - Model per platform from a dropdown (descriptions next to each) + "Custom model ID" for models released later;
 *   Vertex keeps gemini-2.5-flash by default, existing installs continue on Vertex without any change
 * - Vertex: "Global" region (newest Gemini models are often available only there)
 * - Connection Settings: platform cards, step-by-step guides with links, "Test connection", API keys masked after saving
 * - Setup wizard (popup) after activation: platform -> key + model + test -> chat basics -> reCAPTCHA (optional) -> done;
 *   can be reopened with the "Setup wizard" button, everything stays editable in the existing tabs
 * - AI account problems (limit reached, no credit, key rejected, model unavailable): visitors see the Error Message,
 *   admins get a notice in wp-admin and an email (max once per 12 h per problem type)
 * - reCAPTCHA: link to create v3 keys, site domain with copy button, "Test keys" (site key + secret key + domain together)
 * - Self-destruct on unauthorized domains no longer deletes plugin settings from the database (files are still removed)
 * - i18n: Text Domain gsm-vtx (now gsm-ai-vortex-chatbox), new texts translatable
 * - Admin "mission control" design (assets/css/admin-space.css, only on the settings page): space theme, hero with logo,
 *   system status strip (AI link, bot shield, product search, flight log - click opens the tab), icon tabs, sticky save bar,
 *   wizard as "launch sequence"; respects prefers-reduced-motion
 * - Admin themes: Deep Space, Mars Orbit, Aurora, Synthwave, Terminal - each in Dark / Light, plus Auto (follows the
 *   computer's setting); "Theme" button in the header, instant preview, saved per admin user (user meta)
 * - Statistics page redesigned in the same theme: quick periods (today / 7 / 30 / 90 days) + native date fields (no
 *   jQuery UI from Google CDN), KPIs incl. messages per conversation, cart rate, AI-assisted orders and their revenue,
 *   chart with conversations (bars), messages and add to cart (lines) in theme colors - days without chats now shown as 0,
 *   conversation list with first question and device, conversations open in a side modal (arrow keys = previous / next,
 *   Esc = close), the old view_id page still works for direct links
 * - Fix: checkbox tick misplaced in the dark theme; "Change Settings" from statistics opened the Security tab
 * - GSM Solutions branding (admin only - the chat on the store is not branded): "Engineered by GSM Solutions" in the
 *   settings and statistics headers, brand bar at the bottom, wp-admin footer and version on plugin pages, help link in
 *   the wizard, link in the plugins list; links go to gsm.rs/en/ with utm_source = site domain
 * - Chat -> order link: sessions table gets order_ids (added automatically on first admin visit, no reactivation),
 *   order gets _gsm_vtx_session_id; matched by visitor fingerprint at checkout, older AI-assisted orders linked once
 *   from the IP + user agent WooCommerce saved on the order
 * - Statistics: "Sale" column (order number + total, status colored), filter All / Add to cart / Sale, sorting by date,
 *   messages, cart and sale (click = desc, again = asc), "Sales" KPI (conversations that ended in an order)
 * - Export with the current period, search, filter and sorting: CSV (branded header, new columns: device, sale, orders,
 *   order total, first question) and PDF (A4 branded report with KPIs, activity chart and conversation list, opened in
 *   a new tab with the print dialog - Save as PDF)
 * - Chat on the store redesigned (assets/css/chat-box.css, brand color from settings as --vtx-primary): header with
 *   assistant avatar, "Online" status and 2-line title, icon buttons, AI answers with avatar, product rows as cards,
 *   typing indicator in an AI bubble, round send button with icon, launcher with "AI" badge and pulse, teaser bubble
 *   next to the launcher (once per session, after 6 s, only while closed and empty), signature with GSM logo
 * - Chat UX: suggested questions under the welcome message (new setting, one click sends), "new conversation" resets
 *   in place without reloading the page, Esc minimizes, input focused when opened on desktop, AI errors shown in a red
 *   bubble, network error / timeout no longer leaves the send button disabled forever
 * - Store theme can no longer force uppercase / tall buttons inside the chat; chat-box.css versioned by file time
 * - Settings: field for the message placeholder (the option existed, but could not be edited)
 * - Performance: the chat is an inert <template> + small loader in the page (~6 KB instead of ~18.6 KB inline HTML/JS);
 *   CSS, markup and the script (now a cached file, assets/js/chat-box.js) are added only after the page has fully
 *   loaded and the browser is idle
 * - Bot protection: reCAPTCHA and a signed chat token are requested only when someone uses the chat (open, tap,
 *   wheel/swipe, focus, typing); automated browsers (navigator.webdriver) never get the chat; server gate before any
 *   AI request - honeypot field, bot user agents, token bound to IP + user agent (6 h, not younger than 1 s), then
 *   reCAPTCHA + hourly limit as before; admins skip the gate
 * - Product images mentioned in the middle of a sentence go to a row under the paragraph (inline images stretched the
 *   line height) - store chat and admin conversation view
 * - Fix: Gemini 2.5 answers could come back empty (finishReason MAX_TOKENS - thinking used the 2048 token limit),
 *   now 8192 for all Gemini models
 * - Products in answers: named in a sentence = pill (small round photo + name, line height unchanged), product list =
 *   card with "Add to cart" inside the card next to the product; click on the photo = larger photo inside the chat
 *   with "Pogledaj proizvod" (Esc / click outside closes it); product name in cards dark + bold, other links orange
 * - reCAPTCHA once per visitor for 6 h (server trust was 1 h while the browser kept "verified" for the whole tab session -
 *   after an hour visitors got "Security check failed (Missing Token)"); if the server asks again the chat runs
 *   reCAPTCHA and resends by itself; errors returned as {code, message}
 * - Header status dot: green, amber after an AI / network error until the next answer
 * - White SVG cart icon on "Add to cart" / "Pregled korpe" (the 🛒 emoji from the label was dark on the button); buttons
 *   outside a card are compact pills; pill photo 22 px with a 120 px preview on mouse hover (below when near the top);
 *   whole product card clickable (opens the product) with a lift on hover; card photo 64 px with a magnifier on a
 *   gradient - click opens the larger photo; custom tooltips instead of the browser's title box on chat buttons
 * - Product details in the chat: click on a card, its photo or a product pill opens photo, price (old price struck on
 *   sale), short description, "Add to cart" and "Pogledaj proizvod" inside the chat window (AJAX gsmVtxProductInfo);
 *   closing it keeps the visitor on the page; [PRODUCT_IMAGE] now carries the shop price and product id - cards always
 *   show the price, [ADD_TO_CART] written on the line under a product moves into its card
 * - "Pregled korpe" is a text link with an arrow (it opens another page), not a second cart button; one status dot
 *   (on the avatar) instead of two; card hover without moving / scaling (it flickered at the card edge and was cut off)
 * - Cards no longer contain a product link (it won over the card click and opened the page): the name is plain bold
 *   text, the whole card (photo included, also Enter / Space) opens the product window; the window adds a category tag,
 *   a "%" tag on sale and up to 3 visible product attributes as a short list
 * - A single "Add to cart" and "Pregled korpe" sit side by side in one row (they were glued one under the other);
 *   "Pregled korpe" underline only under the text, so the moving arrow no longer cuts it; more space above it after cards
 * - Card photo: gradient + magnifier always visible, no zoom / fade on hover (it flickered); product window: category tag
 *   links to the category page, "Nema na stanju" tag, "Add to cart" and "Pogledaj proizvod" in one row, close X is an
 *   SVG centered in its circle
 * - Fix: after "Add to cart" WooCommerce inserted its own theme-styled "View cart" button next to the chat button (the button
 *   was passed in the added_to_cart event) - now only fragments are passed; "Dodato!" full green with a white check icon
 *   (✅ emoji from the setting is dropped); in the product window "Pogledaj proizvod" turns into "Pregled korpe →"
 * - Admin UI tab: "WooCommerce Labels" row had an old white inline background (broke the dark themes); suggested questions
 *   field no wider than the card
 * - Suggested questions: hover is filled primary with white text (theme made the text white on a light background)
 * - Chat input: spellcheck off - Firefox / Chrome underlined every Serbian word in red (browser dictionary is English)
 * - AI rule: offer only products in stock - no separate "out of stock" lists; an out-of-stock product only when the
 *   user asks for exactly that product (said briefly, no button, in-stock alternatives offered)
 * - Launcher 56 px on the same axis as the theme's scroll-to-top and the WhatsApp button (centers 49 px from the right
 *   edge, ~10 px apart) - the other two plugins are not changed
 * - Security: Vertex service account JSON (private key) is no longer printed into the settings page - saved account
 *   e-mail + project shown, empty field keeps the key, "Remove saved key" clears it
 * - Fix: Primary Color now uses the WordPress color picker (class was set, picker was never loaded)
 *
 * 2.70 (2026-10-22)
 * - Performance: reCAPTCHA api.js is loaded only when the visitor focuses the chat input (or sends), not on every page view,
 *   and not at all once the session is verified (~350 KB and ~0.9 s of main-thread time on phones saved per page view)
 * - New setting "Error Message" (gsmVtxErrorMsg, Security tab next to rate limits) - shown to visitors instead of
 *   "Vertex Response Error" / raw exception text; admins still see Google's error details
 *
 * 2.69 (2026-10-13)
 * - Fix: search results were sorted by date instead of relevance (get_posts() default orderby=date) - main cause of
 *   "we don't have it" answers for existing products (inverzione klupe, ulje za traku, tegovi 3kg, pojasevi)
 * - Search: Serbian stop words removed, case endings cut (klupe -> klup, pojasa -> pojas), 3-letter words allowed (MMA, 3kg),
 *   "3 kg" -> "3kg", with Relevanssi words not found in the index are dropped ("imate" matched "Ultimate")
 * - Search: without Relevanssi, products found by more keywords rank higher (per-word results merged by rank)
 * - Search: price from question ("do 3000 din", "od 2000 do 4000", "oko 2900", "preko 10000 rsd") - products in price range first
 * - Search: conversation topic kept - current question and current + 2 previous questions searched separately and merged
 *   (new topic is not hijacked by the old one, follow-ups like "a crne?" keep the topic), products from last 3 AI answers pinned
 * - Search: links to this site pasted by the user (product / page) are pinned with exact ID, external links ignored
 * - Context: price, regular price (on sale), stock and weight are separate fields (were cut off by word trim on long descriptions),
 *   variable products show price range, short description included, pages get min 400 words (delivery prices were cut off)
 * - Context: last 5 questions + answers sent to the model (was 3)
 * - Fix: $_POST message/history unslashed (model saw and repeated id=\"123\"), new lines kept in history, %xx links decoded
 * - Relevanssi: recommended settings (products, product taxonomies, short descriptions, OR + partial words + relevance)
 *   applied automatically on fresh Relevanssi install, otherwise "Apply recommended settings" admin notice + build index reminder
 * - Search: product categories, brands and attributes named in the question ("vino iz Čilea", "crvene rukavice", "oprema za karate")
 *   - Chile / Čile / Cile spellings, product tags ignored (SEO words), 2+ terms / brand / attribute = products in them first,
 *   follow-up "a iz Argentine?" combined with category from previous question, no intersection -> most specific term;
 *   filters go to Relevanssi as post__in (Relevanssi ignores nested tax_query), product category sent to the model
 * - Search: words typed with digraphs - sh/ch/zh/dzh/dj as š/č/ž/dž/đ ("chizme", "dzhak", "shipka", "ledja"); spelling that
 *   exists on the site wins, so real words stay ("champion", "shaker"); digraph stop words and "koshta" for price
 * - Admin: "Product search (Relevanssi)" row in Context & Routes - status, differences from recommended, apply + indexing buttons
 * - Fix: "Relevanssi indexing" link pointed to relevanssi-premium on free Relevanssi (free defines RELEVANSSI_PREMIUM as false)
 * - Search: "najjeftinije / najpovoljnije / najskuplje" - wider search (200), products whose title/category has all asked words,
 *   in stock, sorted by price, 10 first (cheapest boxing gloves were not among the 30 most relevant)
 * - Chat UI: product thumbnails (150x150, link to product) added by the server for every product link in the answer;
 *   only images from this site's uploads folder are rendered, removed from history sent to the model, setting to turn off
 * - Prompt: negotiating a price ("može li za 2500?") -> discount is agreed individually, recommend calling the store
 * - Stats: AI answer stored up to 8000 chars (was 5000), thumbnails removed from CSV export
 * - Context: visible product attributes sent to the model ("Zemlja porekla: Čile; Berba: 2017; Alkohol: 13%")
 * - Search: brand / attribute named ("vino Čile") - products with it are used even when the other words are not in their text
 * - Fix: chat gave 404 category links (model built /prodavnica/<category>/ from product permalinks, categories are elsewhere) -
 *   real category links sent as product_categories, rule to use only links from DATABASE, and every link to this site in the
 *   answer is checked (product, page, category/brand/tag, shop, home, uploads) - links that do not exist are removed, text stays
 * - Prompt: short follow-ups are read in the conversation context ("do you have Joya?" after wall focus pads = Joya wall focus pads)
 * - Context: products with stock quantity set (managed stock) go up to 5 places higher, linked products first, out of stock last
 * - Chat UI: expand button on desktop (520 px wide, full height, remembered per visitor, default size in settings),
 *   phones (up to 600 px) open the chat full screen (keyboard aware, no page scroll behind, 16 px input - no iOS zoom),
 *   solid background in large modes
 *
 * 2.68 (2026-10-02)
 * - Performance: removed global gzip/zlib disable + set_time_limit(300) that ran on EVERY page load (time limit now only in chat handler)
 * - Performance: Google OAuth access token cached in transient (~55 min, key per service account, auto-reset on 401 and on "Clear AI Cache")
 * - Performance: with Relevanssi active, one search query per post type with all keywords (fallback to per-word search if empty)
 * - Performance: context cache via persistent object cache only (Redis/Memcached), invalidated on product/post save and stock change
 * - Security: XSS protection in chat rendering (HTML escaped before Markdown, links only http(s)/relative, java\tscript: trick blocked)
 * - Security: esc_attr on chat header titles, capability check on "Clear AI Cache", reCAPTCHA response null-safe
 * - Fix: wrong product added to cart on follow-up questions ("this one", "the last one") - products linked in last AI answers
 *   are pinned in DATABASE with real IDs, search uses current + previous user message, punctuation removed from search
 * - Fix: last user message was sent to the model twice (history + message)
 * - Fix: ATC statistics were always 0 - now counted on chat "Add to cart" click (+ description in admin)
 * - Fix: "Pregled korpe" link triggered add-to-cart handler (click handler now only on button.gsm-vtx-atc-btn)
 * - Chat UI: links styled with primary color, "* " / "- " lists rendered as "•", one "Pregled korpe" link after the product list
 * - Admin: Statistics > View Chat renders AI answers like frontend (links, bold, lists, disabled ATC buttons with product ID/name, cart link)
 * - Prompt: ADD_TO_CART must use exact product id from DATABASE, every mentioned product must be a link
 * - Dependencies: "Requires Plugins: woocommerce" + activation check, admin notice recommending Relevanssi (dismissible per user)
 * - Dev notes for next session: CLAUDE.md in plugin folder
 * - Multi-site: credits ref= uses current domain (was hardcoded per site), Vertex error details shown only to admins
 * - Prompt: rules + DATABASE sent via Gemini systemInstruction (no fake "Initialized" turn), history normalized
 *   to start with user and alternate roles
 */

# 2.90: the domain-list license and the remote self-destruct are gone (author 2026-11-06) - the central hub decides
# what a site may use. Leftovers of the old check are removed once.
add_action('admin_init', function () {
	if (get_option('_gsm_vtx_auth_misses', null) !== null) delete_option('_gsm_vtx_auth_misses');
	delete_transient('_gsm_vtx_auth_v3');
});

# Everything else lives in includes/ (split 2026-10-25 - behavior unchanged); include order keeps the
# order of hooks registered more than once (admin_init, admin_notices, admin_enqueue_scripts, activation hooks)
define('GSM_VTX_FILE', __FILE__);
define('GSM_VTX_DIR', __DIR__);
# 2.92 locked mode (author 2026-11-06): not connected to a GSM Vortex account = only the connect screen exists
# (includes/locked.php); no chat, shop hooks, crons or statistics. Connected = the full plugin, gated by the plan.
define('GSM_VTX_LOCKED', get_option('gsmVtxHubSiteKey', '') === '' || get_option('gsmVtxHubSecret', '') === '');
$gsmVtxIncludes = GSM_VTX_LOCKED
	? ['language', 'schema', 'admin-access', 'admin-theme', 'admin-settings-fields', 'hub', 'hub-update', 'locked']
	: ['language', 'schema', 'i18n', 'shop-languages', 'translate', 'translate-ui', 'server-status', 'settings-transfer', 'core', 'admin-access', 'requests', 'blocked', 'texts', 'woo', 'report-data', 'admin-relevanssi', 'admin-settings', 'stats', 'stats-export', 'reports', 'trial-mail', 'admin-settings-page', 'admin-settings-fields', 'admin-settings-tabs', 'admin-preview', 'prompt', 'context-search', 'data-sources', 'search-terms', 'ai-providers', 'admin-wizard', 'setup-google', 'ai-health', 'admin-theme', 'admin-console', 'chat-text', 'safety', 'hub', 'hub-update', 'hub-brain', 'support', 'bot-gate', 'feature-page-context', 'feature-search', 'feature-inquiry', 'feature-talk', 'feature-order-status', 'feature-consent', 'feature-faq', 'feature-waitlist', 'manual', 'chat-handler', 'frontend', 'activation'];
foreach ($gsmVtxIncludes as $gsmVtxInclude) {
	# 2.93: the WordPress.org build has no hub-update.php (wp.org updates the plugin itself - guideline 8)
	if ($gsmVtxInclude === 'hub-update' && !file_exists(GSM_VTX_DIR . '/includes/hub-update.php')) continue;
	require_once GSM_VTX_DIR . '/includes/' . $gsmVtxInclude . '.php';
}
unset($gsmVtxInclude, $gsmVtxIncludes);
