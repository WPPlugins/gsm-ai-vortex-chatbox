/* GSM Vortex - moved from admin-access.php (wp.org: no inline scripts). Data: window.gsmVtxAccessUsers */
(function (D) {
(function () {
	var ajax = D.ajax, nonce = D.nonce;
	var T = D.T;
	var form = document.querySelector('.gsm-vtx-access-form');
	if (!form) return;
	// warning under a page while a role every customer has is ticked
	function risk(body) { body.querySelector('.is-risk').hidden = !body.querySelector('input[data-risky]:checked'); }
	form.querySelectorAll('.gsm-vtx-access-area').forEach(function (body) { risk(body); body.addEventListener('change', function () { risk(body); }); });

	function chip(picker, user) {
		var name = 'access[' + picker.dataset.area + '][' + picker.dataset.list + '][]';
		if (picker.querySelector('input[type=hidden][value="' + user.id + '"]')) return false;
		var el = document.createElement('span'); el.className = 'gsm-vtx-access-chip';
		el.appendChild(document.createTextNode(user.label + ' '));
		var small = document.createElement('small'); small.textContent = user.roles; el.appendChild(small);
		var x = document.createElement('button'); x.type = 'button'; x.className = 'gsm-vtx-access-chip-x'; x.setAttribute('aria-label', T.remove); x.innerHTML = '&times;'; el.appendChild(x);
		var input = document.createElement('input'); input.type = 'hidden'; input.name = name; input.value = user.id; el.appendChild(input);
		picker.querySelector('.gsm-vtx-access-chips').appendChild(el);
		return true;
	}
	form.addEventListener('click', function (e) {
		if (e.target.classList.contains('gsm-vtx-access-chip-x')) e.target.closest('.gsm-vtx-access-chip').remove();
	});
	form.querySelectorAll('.gsm-vtx-access-picker').forEach(function (picker) {
		var input = picker.querySelector('input[type=search]'), list = picker.querySelector('.gsm-vtx-access-results'), timer, seq = 0;
		function close() { list.hidden = true; list.innerHTML = ''; }
		function search() {
			var my = ++seq, url = ajax + '?action=gsm_vtx_access_users&nonce=' + encodeURIComponent(nonce) + '&area=' + encodeURIComponent(picker.dataset.area) + '&q=' + encodeURIComponent(input.value.trim());
			fetch(url, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
				if (my !== seq) return; // an older answer arrived late
				list.innerHTML = '';
				var users = r && r.success ? r.data : [];
				if (!users.length) { var li = document.createElement('li'); li.className = 'is-empty'; li.textContent = T.none; list.appendChild(li); }
				users.forEach(function (u) {
					var li = document.createElement('li'), b = document.createElement('button');
					b.type = 'button'; b.setAttribute('role', 'option'); b.textContent = u.label + ' · ' + u.roles;
					b.addEventListener('click', function () { if (chip(picker, u)) { input.value = ''; close(); } else b.textContent = u.label + ' · ' + T.added; });
					li.appendChild(b); list.appendChild(li);
				});
				list.hidden = false;
			});
		}
		input.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(search, 250); });
		input.addEventListener('focus', function () { if (!input.value.trim()) search(); });
		input.addEventListener('keydown', function (e) {
			if (e.key === 'Escape') close();
			if (e.key === 'Enter') { e.preventDefault(); var first = list.querySelector('button'); if (first) first.click(); } // Enter must not submit the form
			if (e.key === 'ArrowDown') { e.preventDefault(); var b = list.querySelector('button'); if (b) b.focus(); }
		});
		list.addEventListener('keydown', function (e) {
			var cur = document.activeElement.closest('li');
			if (e.key === 'ArrowDown' && cur && cur.nextElementSibling) { e.preventDefault(); cur.nextElementSibling.querySelector('button').focus(); }
			if (e.key === 'ArrowUp') { e.preventDefault(); (cur && cur.previousElementSibling ? cur.previousElementSibling.querySelector('button') : input).focus(); }
			if (e.key === 'Escape') { close(); input.focus(); }
		});
		document.addEventListener('click', function (e) { if (!picker.contains(e.target)) close(); });
	});
})();
})(window.gsmVtxAccessUsers || {});
