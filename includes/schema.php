<?php
/**
 * GSM Vortex - database tables (3.1.55). Loaded in BOTH modes (locked and connected): a fresh install is always activated
 * while locked (not connected to the hub yet), and before 3.1.55 the activation hook lived in a file locked mode did not
 * load - so activation created no tables at all (wp.org review). Activation creates every table here; later table
 * changes are applied by gsmVtxMaybeUpgradeDb() (includes/core.php) when the stored version differs.
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

define('GSM_VTX_DB_VERSION', '3.1.64'); // 3.1.64: no table change - older orders get the wider chat credit once (mentioned / similar); 3.1.52: waitlist.expired (expired entries stay visible as missed chances); 3.1.42: sessions.talk_whatsapp / talk_viber (clicks on the chat's WhatsApp / Viber buttons); 3.1.41: inquiries.translations (saved translations of the customer's message); 3.1.4: order lines the chat showed (gsmVtxMarkShownOrderItems, once for linked orders); 2.82: waiting list table; 2.73: repair of chat <-> order links (gsmVtxRepairChatOrderLinks); 2.76: requests table; 2.77: inquiries table; 2.78: FAQ tables; 2.79: FAQ topics

register_activation_hook(GSM_VTX_FILE, 'gsmVtxCreateTables');

/**
 * Every Vortex table (3.1.55, wp.org review: activation marked the schema current WITHOUT the waitlist table, and the
 * upgrade check then skipped it). One list for activation and upgrade, so a new table can never be missing from one of them.
 */
function gsmVtxCreateTables() {
	gsmVtxCreateSessionsTable();
	gsmVtxCreateRequestsTable();
	gsmVtxCreateInquiriesTable();
	gsmVtxCreateWaitlistTable(); // 2.82
	gsmVtxCreateFaqTables();
	update_option('gsmVtxDbVersion', GSM_VTX_DB_VERSION);
}

function gsmVtxCreateSessionsTable() {
	global $wpdb;
	$tableName = $wpdb->prefix . 'gsm_vtx_sessions';
	$charset_collate = $wpdb->get_charset_collate();
	$sql = "CREATE TABLE $tableName (
		id bigint(20) NOT NULL AUTO_INCREMENT,
		session_id varchar(32) NOT NULL,
		ip_address varchar(100) NOT NULL,
		user_agent text NOT NULL,
		chat_log longtext NOT NULL,
		msg_count int(11) DEFAULT 0,
		atc_hits int(11) DEFAULT 0,
		talk_whatsapp int(11) DEFAULT 0,
		talk_viber int(11) DEFAULT 0,
		order_ids varchar(255) DEFAULT '' NOT NULL,
		last_updated datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
		PRIMARY KEY  (id),
		KEY session_id (session_id)
	) $charset_collate;";
	require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
	dbDelta($sql);
}

function gsmVtxCreateRequestsTable() {
	global $wpdb;
	$table = $wpdb->prefix . 'gsm_vtx_requests';
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta("CREATE TABLE $table (
		id bigint(20) NOT NULL AUTO_INCREMENT,
		created datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
		session_id varchar(32) DEFAULT '' NOT NULL,
		query varchar(255) DEFAULT '' NOT NULL,
		reason varchar(20) DEFAULT '' NOT NULL,
		group_key varchar(191) DEFAULT '' NOT NULL,
		page varchar(64) DEFAULT '' NOT NULL,
		PRIMARY KEY  (id),
		KEY created (created),
		KEY group_key (group_key)
	) " . $wpdb->get_charset_collate() . ";");
}

function gsmVtxCreateInquiriesTable() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta("CREATE TABLE {$wpdb->prefix}gsm_vtx_inquiries (
		id bigint(20) NOT NULL AUTO_INCREMENT,
		created datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
		session_id varchar(32) DEFAULT '' NOT NULL,
		reason varchar(20) DEFAULT '' NOT NULL,
		name varchar(100) DEFAULT '' NOT NULL,
		contact varchar(190) DEFAULT '' NOT NULL,
		message text NOT NULL,
		page varchar(64) DEFAULT '' NOT NULL,
		translations text NULL,
		PRIMARY KEY  (id),
		KEY created (created),
		KEY session_id (session_id)
	) " . $wpdb->get_charset_collate() . ";");
}

function gsmVtxCreateWaitlistTable() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta("CREATE TABLE {$wpdb->prefix}gsm_vtx_waitlist (
		id bigint(20) NOT NULL AUTO_INCREMENT,
		created datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
		product_id bigint(20) DEFAULT 0 NOT NULL,
		email varchar(190) DEFAULT '' NOT NULL,
		locale varchar(20) DEFAULT '' NOT NULL,
		session_id varchar(32) DEFAULT '' NOT NULL,
		ip_address varchar(100) DEFAULT '' NOT NULL,
		status varchar(12) DEFAULT 'waiting' NOT NULL,
		notified datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
		expired datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
		order_id bigint(20) DEFAULT 0 NOT NULL,
		PRIMARY KEY  (id),
		KEY product_status (product_id, status),
		KEY email (email),
		KEY created (created)
	) " . $wpdb->get_charset_collate() . ";");
}

function gsmVtxCreateFaqTables() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$c = $wpdb->get_charset_collate();
	dbDelta("CREATE TABLE {$wpdb->prefix}gsm_vtx_questions (
		id bigint(20) NOT NULL AUTO_INCREMENT,
		created datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
		session_id varchar(32) DEFAULT '' NOT NULL,
		post_id bigint(20) DEFAULT 0 NOT NULL,
		question text NOT NULL,
		group_key varchar(191) DEFAULT '' NOT NULL,
		topic_id bigint(20) DEFAULT 0 NOT NULL,
		PRIMARY KEY  (id),
		KEY post_id (post_id),
		KEY created (created),
		KEY session_id (session_id),
		KEY topic_id (topic_id)
	) $c;");
	# one row per item: status open / ignored (the whole item), when the AI last checked it, the admin's suggestion text
	dbDelta("CREATE TABLE {$wpdb->prefix}gsm_vtx_faq (
		post_id bigint(20) NOT NULL,
		status varchar(10) DEFAULT 'open' NOT NULL,
		changed datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
		analyzed datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
		suggestion longtext NOT NULL,
		PRIMARY KEY  (post_id)
	) $c;");
	# topics of an item (2.79): verdict on_page / missing / other (by the AI or the admin), decision added / ignored
	dbDelta("CREATE TABLE {$wpdb->prefix}gsm_vtx_faq_topics (
		id bigint(20) NOT NULL AUTO_INCREMENT,
		post_id bigint(20) NOT NULL,
		title varchar(191) DEFAULT '' NOT NULL,
		verdict varchar(10) DEFAULT '' NOT NULL,
		note text NOT NULL,
		decision varchar(10) DEFAULT '' NOT NULL,
		decided datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
		created datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
		PRIMARY KEY  (id),
		KEY post_id (post_id)
	) $c;");
}
