/* GSM Vortex - moved from admin-access.php (wp.org: no inline scripts). Data: window.gsmVtxAccessWizard */
(function (D) {
(function () {
	var D = D.view, T = D.T;
	var ajax = D.ajax, nonce = D.nonce;
	var $ = function (s, r) { return (r || document).querySelector(s); }, $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
	var fmt = function (s) { var a = arguments, i = 1; return s.replace(/%(\d\$)?s/g, function (m, n) { return a[n ? parseInt(n, 10) : i++]; }); };
	var areaOf = {}; D.areas.forEach(function (a) { areaOf[a.key] = a; });
	var roleOf = {}; D.roles.forEach(function (r) { roleOf[r.key] = r; });
	var userName = function (id) { var u = D.users[id]; return u ? u.label.replace(/ \(.*\)$/, '') : '#' + id; };
	var list = function (items) { return items.length < 2 ? items.join('') : items.slice(0, -1).join(', ') + ' ' + T.and + ' ' + items[items.length - 1]; };
	var isAdminsOnly = function (c) { return !c.allow.length && !c.deny.length && c.roles.slice().sort().join() === D.adminRoles.slice().sort().join(); };

	// one plain sentence per page
	function describe(c) {
		if (isAdminsOnly(c)) return T.adminsOnly;
		var who = [], adminsIn = D.adminRoles.length && D.adminRoles.every(function (r) { return c.roles.indexOf(r) >= 0; });
		if (adminsIn) who.push(T.admins);
		c.roles.forEach(function (r) { if (D.adminRoles.indexOf(r) < 0 && roleOf[r]) who.push(fmt(T.role, roleOf[r].name)); });
		c.allow.forEach(function (id) { who.push(userName(id)); });
		var s = who.length ? list(who) : T.nobody;
		if (c.deny.length) s += ' · ' + fmt(T.except, list(c.deny.map(userName)));
		return s;
	}
	function renderList() {
		var ul = $('[data-access-list]'); ul.innerHTML = '';
		D.areas.forEach(function (a) {
			var li = document.createElement('li'); li.className = 'gsm-vtx-access-row' + (isAdminsOnly(D.config[a.key]) ? '' : ' is-custom');
			var tags = (a.admin ? '<span class="gsm-vtx-access-tag is-lock"></span>' : '') + (a.personal ? '<span class="gsm-vtx-access-tag is-data"></span>' : '') + (a.off ? '<span class="gsm-vtx-access-tag is-off"></span>' : '');
			li.innerHTML = '<div class="gsm-vtx-access-row-main"><strong></strong>' + tags + '<span class="gsm-vtx-access-who"></span></div>';
			li.querySelector('strong').textContent = a.label;
			li.querySelector('.gsm-vtx-access-who').textContent = describe(D.config[a.key]);
			var tl = { 'is-lock': D.tLock, 'is-data': D.tData, 'is-off': D.tOff };
			$$('.gsm-vtx-access-tag', li).forEach(function (t) { t.textContent = tl[t.classList[1]]; });
			if (a.key !== 'access') {
				var b = document.createElement('button'); b.type = 'button'; b.className = 'button'; b.textContent = T.edit; b.setAttribute('data-access-wizard', a.key);
				li.appendChild(b);
			}
			ul.appendChild(li);
		});
	}

	/* ---------- user search (shared) ---------- */
	function finder(box, areaParam, onPick) {
		var input = $('input', box), out = $('.gsm-vtx-access-results', box), timer, seq = 0;
		function close() { out.hidden = true; out.innerHTML = ''; }
		function search() {
			var my = ++seq;
			fetch(ajax + '?action=gsm_vtx_access_users&nonce=' + encodeURIComponent(nonce) + '&area=' + encodeURIComponent(areaParam()) + '&q=' + encodeURIComponent(input.value.trim()), { credentials: 'same-origin' })
				.then(function (r) { return r.json(); }).then(function (r) {
					if (my !== seq) return;
					out.innerHTML = '';
					var users = r && r.success ? r.data : [];
					if (!users.length) { var li = document.createElement('li'); li.className = 'is-empty'; li.textContent = T.none; out.appendChild(li); }
					users.forEach(function (u) {
						var li = document.createElement('li'), b = document.createElement('button');
						b.type = 'button'; b.setAttribute('role', 'option'); b.textContent = u.label + ' · ' + u.roles;
						b.addEventListener('click', function () { D.users[u.id] = u; onPick(u); input.value = ''; close(); });
						li.appendChild(b); out.appendChild(li);
					});
					out.hidden = false;
				});
		}
		input.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(search, 250); });
		input.addEventListener('focus', function () { if (!input.value.trim()) search(); });
		input.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); if (e.key === 'Enter') { e.preventDefault(); var f = $('button', out); if (f) f.click(); } });
		document.addEventListener('click', function (e) { if (!box.contains(e.target)) close(); });
	}

	/* ---------- check a user ---------- */
	var checkBox = $('[data-access-check]');
	finder(checkBox, function () { return ''; }, function (u) {
		fetch(ajax + '?action=gsm_vtx_access_check&nonce=' + encodeURIComponent(nonce) + '&user=' + u.id, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
			var box = $('[data-access-check-out]'); box.innerHTML = '';
			if (!r || !r.success) return;
			var ok = r.data.areas.filter(function (a) { return a.ok; }), p = document.createElement('p');
			p.textContent = ok.length ? fmt(T.sees, r.data.user.label) : fmt(T.seesNothing, r.data.user.label);
			box.appendChild(p);
			var ul = document.createElement('ul'); ul.className = 'gsm-vtx-access-check-list';
			r.data.areas.forEach(function (a) { var li = document.createElement('li'); li.className = a.ok ? 'is-yes' : 'is-no'; li.textContent = a.label; ul.appendChild(li); });
			box.appendChild(ul);
		});
	});

	/* ---------- wizard ---------- */
	var dlg = $('[data-access-dialog]'), step = 1, W = null;
	function chipList(el, ids, kind) {
		el.innerHTML = '';
		ids.forEach(function (id) {
			var c = document.createElement('span'); c.className = 'gsm-vtx-access-chip'; c.textContent = userName(id) + ' ';
			var x = document.createElement('button'); x.type = 'button'; x.className = 'gsm-vtx-access-chip-x'; x.setAttribute('aria-label', T.remove); x.innerHTML = '&times;';
			x.addEventListener('click', function () { W[kind] = W[kind].filter(function (v) { return v !== id; }); chipList(el, W[kind], kind); });
			c.appendChild(x); el.appendChild(c);
		});
	}
	function adminPicked() { return W.areas.some(function (k) { return areaOf[k].admin; }); }
	function renderStep2() {
		var adminOnly = adminPicked();
		$('[data-aw-admin-note]', dlg).hidden = !adminOnly; $('[data-aw-admin-note]', dlg).textContent = T.adminNote;
		var normal = $('[data-aw-roles]', dlg), risky = $('[data-aw-roles-risky]', dlg); normal.innerHTML = ''; risky.innerHTML = '';
		// administrators = one switch for all administrator-level roles
		var adm = document.createElement('label'); adm.className = 'gsm-vtx-aw-role';
		adm.innerHTML = '<input type="checkbox" data-role-admins> <span></span>'; adm.querySelector('span').textContent = T.admins;
		adm.querySelector('input').checked = D.adminRoles.every(function (r) { return W.roles.indexOf(r) >= 0; });
		normal.appendChild(adm);
		D.roles.forEach(function (r) {
			if (r.admin || (adminOnly && !r.admin)) return;
			var l = document.createElement('label'); l.className = 'gsm-vtx-aw-role' + (r.risky ? ' is-risky' : '');
			l.innerHTML = '<input type="checkbox"> <span></span> <small></small>';
			l.querySelector('input').value = r.key; l.querySelector('input').checked = W.roles.indexOf(r.key) >= 0;
			l.querySelector('span').textContent = r.name; l.querySelector('small').textContent = '· ' + r.count;
			(r.risky ? risky : normal).appendChild(l);
		});
		$('[data-aw-more-roles]', dlg).hidden = adminOnly || !risky.children.length;
		if (W.roles.some(function (k) { return roleOf[k] && roleOf[k].risky; })) $('[data-aw-more-roles]', dlg).open = true;
		chipList($('[data-aw-allow]', dlg), W.allow, 'allow'); chipList($('[data-aw-deny]', dlg), W.deny, 'deny');
		$('[data-aw-except]', dlg).open = W.deny.length > 0;
	}
	function readStep2() {
		var roles = [];
		if ($('[data-role-admins]', dlg).checked) roles = roles.concat(D.adminRoles);
		$$('.gsm-vtx-aw-role input:not([data-role-admins])', dlg).forEach(function (i) { if (i.checked) roles.push(i.value); });
		W.roles = roles;
	}
	function renderReview() {
		var ul = $('[data-aw-review]', dlg); ul.innerHTML = '';
		W.areas.forEach(function (k) {
			var li = document.createElement('li'); li.textContent = fmt(T.will, areaOf[k].label, describe({ roles: W.roles, allow: W.allow, deny: W.deny })); ul.appendChild(li);
		});
		var warn = $('[data-aw-warn]', dlg); warn.innerHTML = '';
		W.roles.forEach(function (k) { if (roleOf[k] && roleOf[k].risky) { var p = document.createElement('p'); p.className = 'gsm-vtx-access-note is-risk'; p.textContent = fmt(T.riskWarn, roleOf[k].name); warn.appendChild(p); } });
		if (W.areas.some(function (k) { return areaOf[k].personal; }) && (W.allow.length || W.roles.some(function (k) { return D.adminRoles.indexOf(k) < 0; }))) {
			var p2 = document.createElement('p'); p2.className = 'gsm-vtx-access-note is-personal'; p2.textContent = T.dataWarn; warn.appendChild(p2);
		}
	}
	function show(n) {
		step = n;
		$$('section[data-step]', dlg).forEach(function (s) { s.hidden = +s.getAttribute('data-step') !== n; });
		$$('[data-step-dot]', dlg).forEach(function (d) { var k = +d.getAttribute('data-step-dot'); d.className = k === n ? 'is-on' : (k < n ? 'is-done' : ''); });
		$('[data-aw-back]', dlg).hidden = n === 1; $('[data-aw-next]', dlg).hidden = n === 3; $('[data-aw-save]', dlg).hidden = n !== 3;
		$('[data-aw-error]', dlg).hidden = true;
		if (n === 2) renderStep2();
		if (n === 3) renderReview();
	}
	function open(areaKey) {
		// editing one page starts from what it has now; "+ Give someone access" starts empty (administrators stay)
		var base = areaKey ? D.config[areaKey] : { roles: D.adminRoles.slice(), allow: [], deny: [] };
		W = { areas: areaKey ? [areaKey] : [], roles: base.roles.slice(), allow: base.allow.slice(), deny: base.deny.slice() };
		var box = $('[data-aw-pages]', dlg); box.innerHTML = '';
		D.areas.forEach(function (a) {
			if (a.key === 'access') return; // this page: administrators only, changed in the advanced view if ever
			var l = document.createElement('label'); l.className = 'gsm-vtx-aw-page';
			l.innerHTML = '<input type="checkbox"> <span><strong></strong><small></small></span>';
			l.querySelector('input').value = a.key; l.querySelector('input').checked = W.areas.indexOf(a.key) >= 0;
			l.querySelector('strong').textContent = a.label + (a.personal ? ' · ' + D.tPersonal : '') + (a.admin ? ' · ' + D.tAdmin : '');
			l.querySelector('small').textContent = a.desc;
			box.appendChild(l);
		});
		show(areaKey ? 2 : 1);
		if (areaKey) W.areas = [areaKey];
		dlg.showModal();
	}
	finder($('[data-aw-find="allow"]', dlg), function () { return adminPicked() ? 'settings' : ''; }, function (u) { if (W.allow.indexOf(u.id) < 0) W.allow.push(u.id); W.deny = W.deny.filter(function (v) { return v !== u.id; }); renderStep2(); });
	finder($('[data-aw-find="deny"]', dlg), function () { return ''; }, function (u) { if (W.deny.indexOf(u.id) < 0) W.deny.push(u.id); W.allow = W.allow.filter(function (v) { return v !== u.id; }); renderStep2(); });
	$('[data-aw-next]', dlg).addEventListener('click', function () {
		if (step === 1) {
			W.areas = $$('[data-aw-pages] input:checked', dlg).map(function (i) { return i.value; });
			if (!W.areas.length) { $('[data-aw-error]', dlg).textContent = T.pickPage; $('[data-aw-error]', dlg).hidden = false; return; }
			if (adminPicked()) { W.roles = W.roles.filter(function (r) { return D.adminRoles.indexOf(r) >= 0; }); }
			show(2);
		} else if (step === 2) { readStep2(); show(3); }
	});
	$('[data-aw-back]', dlg).addEventListener('click', function () { if (step === 2) readStep2(); show(step - 1); });
	$('[data-aw-save]', dlg).addEventListener('click', function () {
		// the whole config goes to the same save handler as the advanced view (same checks, same lock-out protection)
		W.areas.forEach(function (k) { D.config[k] = { roles: W.roles.slice(), allow: W.allow.slice(), deny: W.deny.slice() }; });
		var box = $('[data-access-save-fields]'); box.innerHTML = '';
		Object.keys(D.config).forEach(function (k) {
			var c = D.config[k];
			['roles', 'allow', 'deny'].forEach(function (list) {
				(c[list].length ? c[list] : ['']).forEach(function (v) { var i = document.createElement('input'); i.type = 'hidden'; i.name = 'access[' + k + '][' + list + '][]'; i.value = v; box.appendChild(i); });
			});
		});
		$('[data-access-save]').submit();
	});
	document.addEventListener('click', function (e) { var b = e.target.closest('[data-access-wizard]'); if (b) open(b.getAttribute('data-access-wizard')); });
	renderList();
})();
})(window.gsmVtxAccessWizard || {});
