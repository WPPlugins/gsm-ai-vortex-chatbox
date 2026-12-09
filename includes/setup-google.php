<?php
/**
 * GSM Vortex - setup wizard "Connect Google account" (Vertex AI / Gemini API), 3.0.
 * The owner allows the GSM Vortex app once in a Google popup; the hub then creates the project, the APIs and the key in
 * THEIR Google account, one step per poll (hub: App\Services\GoogleSetup). The key arrives in the poll response, is saved
 * here and never goes to the browser; the hub keeps nothing and gives the Google access up right after.
 * Loaded from gsm-ai-vertex-context-chatbox.php.
 */

if (!defined('ABSPATH')) exit;

add_action('wp_ajax_gsm_vtx_google', 'gsmVtxGoogleAjax');
function gsmVtxGoogleAjax() {
	check_ajax_referer('gsm_vtx_admin', 'nonce');
	if (!gsmVtxCan('settings')) wp_send_json_error(['code' => 'auth']);
	$op = sanitize_key(wp_unslash($_POST['op'] ?? ''));
	// ids from the hub / Google: sanitized first, then only the characters they can have are kept
	$body = ['id' => preg_replace('/[^A-Za-z0-9]/', '', sanitize_text_field(wp_unslash($_POST['id'] ?? '')))];
	if ($op === 'start') $body = ['platform' => sanitize_key(wp_unslash($_POST['platform'] ?? ''))];
	if ($op === 'choose') $body['project'] = preg_replace('/[^a-z0-9-]/', '', sanitize_text_field(wp_unslash($_POST['project'] ?? '')));
	if ($op === 'billing') $body['account'] = preg_replace('/[^A-Z0-9-]/', '', sanitize_text_field(wp_unslash($_POST['account'] ?? '')));
	if (!in_array($op, ['start', 'status', 'choose', 'billing', 'cancel'], true)) wp_send_json_error(['code' => 'op']);
	wp_send_json_success(gsmVtxGoogleRun($op, $body));
}

/**
 * 3.1.30: ids (private_key_id - not secret) of the Vertex keys this site uses now: the chat's key + a pending one. At
 * Google's limit of 10 keys per service account the hub deletes the oldest keys of gsm-vortex-chat, never these.
 */
function gsmVtxGoogleKeepKeys() {
	$pending = gsmVtxGooglePending('vertex');
	$ids = [];
	foreach ([(string)get_option('gsmVtxServiceAccountJson', ''), $pending ? (string)$pending['json'] : ''] as $json) {
		$id = (string)(json_decode($json, true)['private_key_id'] ?? '');
		if (preg_match('/^[a-f0-9]{40}$/', $id)) $ids[] = $id;
	}
	return array_values(array_unique($ids));
}

/** One wizard call to the hub; the credential is saved here and removed from what the browser gets. */
function gsmVtxGoogleRun($op, array $body) {
	if (!gsmVtxHubConnected()) return ['status' => 'error', 'error' => ['code' => 'hub']];
	if ($op === 'start') {
		$body['lang'] = gsmVtxLangShort(); // the hub popup speaks the plugin language
		$keep = gsmVtxGoogleKeepKeys();
		if ($keep) $body['keep'] = $keep;
	}
	// a step can wait on Google for up to ~30 s (two calls); the poll itself is quick otherwise
	$r = gsmVtxHubRequest('POST', '/api/v1/site/google/' . $op, wp_json_encode($body), $op === 'start' ? 10 : 40);
	if (is_wp_error($r)) return ['status' => 'error', 'error' => ['code' => 'hub']];
	$code = (int)wp_remote_retrieve_response_code($r);
	$data = json_decode((string)wp_remote_retrieve_body($r), true);
	if ($code === 503 && ($data['error'] ?? '') === 'google_off') return ['status' => 'error', 'error' => ['code' => 'google_off']];
	if ($code === 429) return ['status' => 'busy'];
	if ($code !== 200 || !is_array($data)) return ['status' => 'error', 'error' => ['code' => 'hub']];

	if (($data['status'] ?? '') === 'done') {
		$saved = gsmVtxGoogleSaveCredential($data['credential'] ?? null);
		unset($data['credential']);
		if (!$saved) return ['status' => 'error', 'error' => ['code' => 'credential']];
		$data += $saved;
	}

	return $data;
}

/**
 * Keeps the key from the hub as PENDING (option gsmVtxGooglePending) - the chat keeps using the current key until the new
 * one passes Test connection (3.0.1: on urosevesprave.rs the new key went live at once, and Google needs 1-7 minutes to
 * activate a new service account key / role, so the chat stopped). Returns what the wizard needs, or null when invalid.
 */
function gsmVtxGoogleSaveCredential($cred) {
	if (!is_array($cred)) return null;
	if (($cred['type'] ?? '') === 'vertex') {
		$json = (string)($cred['json'] ?? '');
		if (!gsmVtxIsValidServiceAccount($json)) return null;
		$new = json_decode($json, true);
		# same project as the chat uses now -> its region; another project -> Global (most capacity, every model)
		$current = json_decode((string)get_option('gsmVtxServiceAccountJson', ''), true);
		$location = (string)get_option('gsmVtxLocation', '');
		if (($current['project_id'] ?? '') !== $new['project_id'] || !isset(gsmVtxVertexLocations()[$location])) $location = 'global';
		update_option('gsmVtxGooglePending', ['type' => 'vertex', 'json' => $json, 'time' => time()], false);
		return ['provider' => 'vertex', 'location' => $location, 'account' => (string)$new['client_email']];
	}
	if (($cred['type'] ?? '') === 'gemini') {
		$key = trim((string)($cred['key'] ?? ''));
		if (!preg_match('/^[A-Za-z0-9_-]{30,60}$/', $key)) return null;
		update_option('gsmVtxGooglePending', ['type' => 'gemini', 'key' => $key, 'time' => time()], false);
		return ['provider' => 'gemini', 'account' => html_entity_decode(gsmVtxMaskKey($key), ENT_QUOTES, 'UTF-8')];
	}
	return null;
}

/** The pending key from the Google setup for $provider (null = none, or older than a day). */
function gsmVtxGooglePending($provider) {
	$p = get_option('gsmVtxGooglePending', null);
	if (!is_array($p) || ($p['type'] ?? '') !== $provider || (int)($p['time'] ?? 0) < time() - DAY_IN_SECONDS) return null;
	return $p;
}

/**
 * The pending key passed the test -> it becomes the chat's key (with the region AND the model it was tested with - 3.1.28:
 * a new project has no 2.5 models, the wizard went on to the next model; the chat must not keep the old one if the owner
 * closes the wizard after "Connected").
 */
function gsmVtxGooglePromote($provider, $location = '', $model = '') {
	$p = gsmVtxGooglePending($provider);
	if (!$p) return false;
	if ($model !== '') {
		$models = get_option('gsmVtxModels', []);
		$models = is_array($models) ? $models : [];
		$models[$provider] = $model;
		update_option('gsmVtxModels', $models);
	}
	if ($provider === 'vertex') {
		$clean = gsmVtxCleanServiceAccount($p['json']); // 3.1.37: known fields only, sanitized
		if ($clean !== '') update_option('gsmVtxServiceAccountJson', $clean);
		if (isset(gsmVtxVertexLocations()[$location])) update_option('gsmVtxLocation', $location);
	} else {
		update_option('gsmVtxGeminiKey', $p['key']);
	}
	update_option('gsmVtxProvider', $provider);
	delete_option('gsmVtxGooglePending');
	delete_option('gsmVtxAiAlert');
	return true;
}

/**
 * 3.1.4: "Connect Google account" only when the hub offers it to this site (manifest google_setup - until Google verifies
 * the GSM Vortex app only listed accounts get it). Older hub without the field = offered, as before.
 */
function gsmVtxGoogleSetupOffered() {
	$m = function_exists('gsmVtxHubManifest') ? gsmVtxHubManifest() : null;
	return !is_array($m) || !array_key_exists('google_setup', $m) || (bool)$m['google_setup'];
}

/** Texts and links for the guided connection in the wizard (assets/js/setup-connect.js). */
function gsmVtxConnectConfig() {
	$providers = gsmVtxProviders();
	return [
		'hub' => untrailingslashit(gsmVtxHubUrl()),
		'shop' => wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES),
		'host' => gsmVtxHubHost(),
		// project of the service account the chat uses now - marked "in use" and offered first in the project list
		'currentProject' => (string)(json_decode((string)get_option('gsmVtxServiceAccountJson', ''), true)['project_id'] ?? ''),
		'labels' => array_map(function ($p) { return $p['label']; }, $providers),
		'google' => gsmVtxGoogleSetupOffered(),
		'keys' => [
			// links come from the platform guide (hub copy when there is one) - one place to change them
			'openai' => ['url' => gsmVtxGuideUrl('openai', 'key', 'https://platform.openai.com/api-keys'), 'billing' => gsmVtxGuideUrl('openai', 'billing', 'https://platform.openai.com/settings/organization/billing/overview'), 'sample' => 'sk-proj-...', 'company' => 'OpenAI'],
			'anthropic' => ['url' => gsmVtxGuideUrl('anthropic', 'key', 'https://platform.claude.com/settings/keys'), 'billing' => gsmVtxGuideUrl('anthropic', 'billing', 'https://platform.claude.com/settings/billing'), 'sample' => 'sk-ant-...', 'company' => 'Anthropic'],
		],
		# 3.1: model order from the hub catalog (rank 1 first) - when the chosen model is busy / missing the wizard offers the next one
		'modelOrder' => array_map(function ($p) { return array_keys($p['models']); }, $providers),
		't' => [
			// Google login (Vertex / Gemini)
			'gTitle'		=> __('Connect your Google account - we do the rest', 'gsm-ai-vortex-chatbox'),
			/* translators: %s: AI platform name */
			'gLead'			=> __('One click on "Allow" and GSM Vortex sets up everything %s needs in your Google account.', 'gsm-ai-vortex-chatbox'),
			'gButton'		=> __('Connect Google account', 'gsm-ai-vortex-chatbox'),
			'gNote'			=> __('We use the Google access only for this setup and give it up as soon as the key is on your site. Nothing is stored on our side.', 'gsm-ai-vortex-chatbox'),
			'gManual'		=> __('Already have a key? Enter it manually', 'gsm-ai-vortex-chatbox'),
			'gWaiting'		=> __('Waiting for the Google window...', 'gsm-ai-vortex-chatbox'),
			'gWaitingHint'	=> __('Choose your Google account and click "Allow". The setup continues here by itself.', 'gsm-ai-vortex-chatbox'),
			'gReopen'		=> __('Open the window again', 'gsm-ai-vortex-chatbox'),
			'gClosed'		=> __('The Google window was closed before access was allowed.', 'gsm-ai-vortex-chatbox'),
			'gBlocked'		=> __('The browser blocked the Google window. Allow pop-ups for this site and try again.', 'gsm-ai-vortex-chatbox'),
			'gProjects'		=> __('Where should we set up the chat?', 'gsm-ai-vortex-chatbox'),
			/* translators: %s: Google account email */
			'gProjectsLead'	=> __('Google Cloud projects on %s. Not sure? Create a new one.', 'gsm-ai-vortex-chatbox'),
			'gNewProject'	=> __('Create a new project', 'gsm-ai-vortex-chatbox'),
			'gNew'			=> __('new', 'gsm-ai-vortex-chatbox'),
			'gCardOk'		=> __('card linked', 'gsm-ai-vortex-chatbox'),
			'gInUse'		=> __('chat uses it now', 'gsm-ai-vortex-chatbox'),
			'gNoCard'		=> __('no card', 'gsm-ai-vortex-chatbox'),
			'gGo'			=> __('Set up automatically', 'gsm-ai-vortex-chatbox'),
			/* translators: %s: AI platform name */
			'gWorking'		=> __('Setting up %s...', 'gsm-ai-vortex-chatbox'),
			'gWorkingLead'	=> __('Watch or grab a coffee - it takes about a minute.', 'gsm-ai-vortex-chatbox'),
			'gCancel'		=> __('Cancel', 'gsm-ai-vortex-chatbox'),
			'sProject'		=> __('Creating the project', 'gsm-ai-vortex-chatbox'),
			'sProjectSub'	=> __('in your Google account', 'gsm-ai-vortex-chatbox'),
			'sBilling'		=> __('Checking the payment card on the project', 'gsm-ai-vortex-chatbox'),
			'sBillingSub'	=> __('Google bills the AI directly to you', 'gsm-ai-vortex-chatbox'),
			'sEnableVertex'	=> __('Enabling the Vertex AI API', 'gsm-ai-vortex-chatbox'),
			'sEnableGemini'	=> __('Enabling the Gemini API', 'gsm-ai-vortex-chatbox'),
			'sEnableSub'	=> __('in the project you chose', 'gsm-ai-vortex-chatbox'),
			'sAccount'		=> __('Creating the service account "gsm-vortex-chat"', 'gsm-ai-vortex-chatbox'),
			'sAccountSub'	=> __('a separate account only for the chat', 'gsm-ai-vortex-chatbox'),
			'sRole'			=> __('Granting the Vertex AI User role', 'gsm-ai-vortex-chatbox'),
			'sRoleSub'		=> __('only what the chat needs, nothing more', 'gsm-ai-vortex-chatbox'),
			'sKeyVertex'	=> __('Creating the key and sending it to your site', 'gsm-ai-vortex-chatbox'),
			'sKeyGemini'	=> __('Creating an API key only for Gemini and sending it to your site', 'gsm-ai-vortex-chatbox'),
			'sKeySub'		=> __('directly - it is not stored on our side', 'gsm-ai-vortex-chatbox'),
			'sRevoke'		=> __('Giving up the Google access', 'gsm-ai-vortex-chatbox'),
			'sRevokeSub'	=> __('GSM Vortex can no longer enter your account', 'gsm-ai-vortex-chatbox'),
			'bTitle'		=> __('This project has no payment card', 'gsm-ai-vortex-chatbox'),
			'bText'			=> __('Google bills Vertex AI directly to you, so the project needs a card. This is the only step you do yourself - we wait here.', 'gsm-ai-vortex-chatbox'),
			/* translators: %s: billing account name */
			'bUse'			=> __('Use "%s"', 'gsm-ai-vortex-chatbox'),
			'bLink'			=> __('Link a card', 'gsm-ai-vortex-chatbox'),
			'bPolling'		=> __('Checking again every few seconds', 'gsm-ai-vortex-chatbox'),
			// guided key (OpenAI / Claude)
			/* translators: %s: AI platform name */
			'kTitle'		=> __('Your %s key in two steps', 'gsm-ai-vortex-chatbox'),
			/* translators: %s: company name (OpenAI, Anthropic) */
			'kLead'			=> __('%s does not let anyone create a key for you, but we do the rest: we recognize the key, test it and tell you exactly what is missing.', 'gsm-ai-vortex-chatbox'),
			'k1Title'		=> __('Create a key', 'gsm-ai-vortex-chatbox'),
			'k1Text'		=> __('Open the key page, click "Create new secret key" and give it this name:', 'gsm-ai-vortex-chatbox'),
			'k1Button'		=> __('Open the key page', 'gsm-ai-vortex-chatbox'),
			'k1Name'		=> __('GSM Vortex chat', 'gsm-ai-vortex-chatbox'),
			'k1Tip'			=> __('Tip: set a monthly spending limit on the same account, so the bill never surprises you.', 'gsm-ai-vortex-chatbox'),
			'k2Title'		=> __('Paste it here', 'gsm-ai-vortex-chatbox'),
			'k2Text'		=> __('When you come back to this tab, the field is waiting. We start the test ourselves.', 'gsm-ai-vortex-chatbox'),
			'kField'		=> __('API key', 'gsm-ai-vortex-chatbox'),
			/* translators: %s: AI platform name */
			'kOk'			=> __('%s key recognized, testing...', 'gsm-ai-vortex-chatbox'),
			/* translators: %s: AI platform name */
			'kOther'		=> __('This key belongs to %s.', 'gsm-ai-vortex-chatbox'),
			/* translators: %s: AI platform name */
			'kSwitch'		=> __('Switch to %s', 'gsm-ai-vortex-chatbox'),
			/* translators: 1: AI platform name, 2: how the key starts */
			'kBad'			=> __('This does not look like a %1$s key (it starts with %2$s).', 'gsm-ai-vortex-chatbox'),
			'kGemini'		=> __('This is a Google Gemini key - choose Google Gemini API as the platform.', 'gsm-ai-vortex-chatbox'),
			/* translators: %s: model ID */
			'kModel'		=> __('Model: %s - you can change it later in the Connection tab.', 'gsm-ai-vortex-chatbox'),
			'copy'			=> __('Copy', 'gsm-ai-vortex-chatbox'),
			'copied'		=> __('Copied', 'gsm-ai-vortex-chatbox'),
			// test + done (all platforms)
			'tTitle'		=> __('Checking the connection', 'gsm-ai-vortex-chatbox'),
			'tLead'			=> __('We send one test question, as if a customer asked it.', 'gsm-ai-vortex-chatbox'),
			'tShop'			=> __('Your store', 'gsm-ai-vortex-chatbox'),
			'tSending'		=> __('Sending a test question...', 'gsm-ai-vortex-chatbox'),
			'tWaiting'		=> __('Waiting for the answer...', 'gsm-ai-vortex-chatbox'),
			'tYourProject'	=> __('your Google project', 'gsm-ai-vortex-chatbox'),
			'tYourKey'		=> __('your key', 'gsm-ai-vortex-chatbox'),
			/* translators: %s: AI platform name */
			'dTitle'		=> __('%s is connected', 'gsm-ai-vortex-chatbox'),
			'dLead'			=> __('Your assistant just wrote its first message:', 'gsm-ai-vortex-chatbox'),
			'dAi'			=> __('AI assistant', 'gsm-ai-vortex-chatbox'),
			'dNext'			=> __('Next: how the chat looks', 'gsm-ai-vortex-chatbox'),
			'dChange'		=> __('Change platform', 'gsm-ai-vortex-chatbox'),
			// errors
			'eRetry'		=> __('Try again', 'gsm-ai-vortex-chatbox'),
			'eManual'		=> __('Enter the key manually', 'gsm-ai-vortex-chatbox'),
			'eOpen'			=> __('Open', 'gsm-ai-vortex-chatbox'),
			'eTitle'		=> __('The setup stopped', 'gsm-ai-vortex-chatbox'),
			'e_denied'		=> __('Access was not allowed in the Google window. Without it we cannot set anything up - try again, or enter a key manually.', 'gsm-ai-vortex-chatbox'),
			'e_scope'		=> __('Google did not grant access to Google Cloud. Try again and leave the Google Cloud permission checked.', 'gsm-ai-vortex-chatbox'),
			'e_tos'			=> __('This Google account has not accepted the Google Cloud terms yet. Open Google Cloud once, accept the terms and try again.', 'gsm-ai-vortex-chatbox'),
			'e_key_policy'	=> __('Your organization blocks service account keys (policy iam.disableServiceAccountKeyCreation). Ask your Google Workspace admin to allow it for this project, or choose Google Gemini API.', 'gsm-ai-vortex-chatbox'),
			'e_project_quota' => __('Your Google account cannot create more projects. Choose an existing project, or delete an old one.', 'gsm-ai-vortex-chatbox'),
			'e_permission'	=> __('Your Google account does not have the right to change this project. Choose a project you own, or create a new one.', 'gsm-ai-vortex-chatbox'),
			'e_expired'		=> __('The setup took too long and expired. Start again - it takes a minute.', 'gsm-ai-vortex-chatbox'),
			'e_timeout'		=> __('Google did not finish a step in time. Try again - it is safe to repeat.', 'gsm-ai-vortex-chatbox'),
			'e_google'		=> __('Google refused a step.', 'gsm-ai-vortex-chatbox'),
			'e_hub'			=> __('The GSM Vortex service could not be reached - try again in a few minutes.', 'gsm-ai-vortex-chatbox'),
			'e_google_off'	=> __('Automatic Google setup is not available right now - enter the key manually.', 'gsm-ai-vortex-chatbox'),
			'e_credential'	=> __('The key from Google was not valid. Try again.', 'gsm-ai-vortex-chatbox'),
			/* translators: %s: AI platform name */
			'xCredit'		=> __('The key works, but the %s account has no credit', 'gsm-ai-vortex-chatbox'),
			'xCreditText'	=> __('The platform works only with prepaid credit. Add credit and come back - we check again by ourselves.', 'gsm-ai-vortex-chatbox'),
			'xCreditBtn'	=> __('Add credit', 'gsm-ai-vortex-chatbox'),
			'xCreditWait'	=> __('Checking again when you come back', 'gsm-ai-vortex-chatbox'),
			/* translators: %s: AI platform name */
			'xAuth'			=> __('%s does not accept this key', 'gsm-ai-vortex-chatbox'),
			'xAuthText'		=> __('Usually the key was deleted or not copied to the end. Create a new one and paste it again.', 'gsm-ai-vortex-chatbox'),
			'xAuthBtn'		=> __('Paste another key', 'gsm-ai-vortex-chatbox'),
			'xOther'		=> __('The test did not pass', 'gsm-ai-vortex-chatbox'),
			'xBusy'			=> __('The AI platform is busy right now - trying once more...', 'gsm-ai-vortex-chatbox'),
			'wTitle'		=> __('Google is switching on your new key', 'gsm-ai-vortex-chatbox'),
			'wText'			=> __('This usually takes 1 to 7 minutes. Nothing is stuck: we check every 10 seconds and go on by ourselves as soon as Google is ready. Your chat keeps working with the current key in the meantime.', 'gsm-ai-vortex-chatbox'),
			/* translators: 1: waiting time (m:ss), 2: check number */
			'wMeta'			=> __('Waiting %1$s - check %2$d', 'gsm-ai-vortex-chatbox'),
			'wTip1'			=> __('Please keep this window open - the key becomes the chat key the moment Google says yes.', 'gsm-ai-vortex-chatbox'),
			'wTip2'			=> __('Still normal: a brand new Google key often needs 3 to 5 minutes.', 'gsm-ai-vortex-chatbox'),
			'wTip3'			=> __('Google is turning on the key, the role and the Vertex AI API in its data centers right now.', 'gsm-ai-vortex-chatbox'),
			'wTip4'			=> __('You can make a coffee - we will finish on our own.', 'gsm-ai-vortex-chatbox'),
			'wCheck'		=> __('Check now', 'gsm-ai-vortex-chatbox'),
			'wChecking'		=> __('Checking with Google...', 'gsm-ai-vortex-chatbox'),
			/* translators: 1: model ID that is not available, 2: model ID tried next */
			'wModel'		=> __('The key works, but %1$s is not available in this Google project - trying %2$s...', 'gsm-ai-vortex-chatbox'),
			'lTitle'		=> __('Ship log', 'gsm-ai-vortex-chatbox'),
			/* translators: 1: AI platform, 2: model ID */
			'lSend'			=> __('Sending a test question to %1$s - model %2$s', 'gsm-ai-vortex-chatbox'),
			/* translators: 1: AI platform, 2: model ID, 3: region */
			'lSendLoc'		=> __('Sending a test question to %1$s - model %2$s, region %3$s', 'gsm-ai-vortex-chatbox'),
			'lOk'			=> __('Connected', 'gsm-ai-vortex-chatbox'),
			/* translators: %s: short answer from Google */
			'lNotYet'		=> __('Google: the new key is not switched on yet (%s)', 'gsm-ai-vortex-chatbox'),
			'lRetry'		=> __('Next check in 10 seconds - the chat keeps using the current key', 'gsm-ai-vortex-chatbox'),
			/* translators: %s: model ID */
			'lNoModel'		=> __('The key works - %s is not available in this Google project', 'gsm-ai-vortex-chatbox'),
			/* translators: %s: model ID */
			'lNextModel'	=> __('Switching to the next model from the list: %s', 'gsm-ai-vortex-chatbox'),
			/* translators: %s: short answer from the AI platform */
			'lBusy'			=> __('The AI platform is busy (%s) - one more try in 4 seconds', 'gsm-ai-vortex-chatbox'),
			'lCheckNow'		=> __('Checking now, on request', 'gsm-ai-vortex-chatbox'),
			'wLong'			=> __('Taking a bit longer than usual - we keep checking for one more minute.', 'gsm-ai-vortex-chatbox'),
			/* translators: %s: model ID */
			'xOtherModel'	=> __('Try with %s', 'gsm-ai-vortex-chatbox'),
		],
	];
}
