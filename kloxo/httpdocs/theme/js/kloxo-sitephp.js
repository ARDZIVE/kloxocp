/*
 * Per-version progress bars on Webserver Configure (Multiple PHP Install
 * and Multiple PHP Remove). The apt job runs as root in the background;
 * this page stays put and polls /theme/lbin/sitephp-progress.php.
 *
 * When a job finishes, the install and remove dual-listboxes are refreshed
 * from the server so a removed phpX.Y reappears under Install, and the
 * reverse. Forms post into a hidden iframe (data-kloxo-nobusy).
 */
(function (win, doc) {
	'use strict';

	if (win.KloxoSitephp) {
		return;
	}

	var POLL_BUSY_MS = 800;
	var POLL_IDLE_MS = 2500;
	var URL = '/theme/lbin/sitephp-progress.php';
	var timer = null;
	var hideTimer = null;
	var wired = false;
	var sessionJobs = false;
	var shownPct = {};

	function $(id) {
		return doc.getElementById(id);
	}

	function findForm(sa) {
		var inputs = doc.querySelectorAll('input[name="frm_subaction"]');
		var i;
		for (i = 0; i < inputs.length; i++) {
			if (inputs[i].value === sa && inputs[i].form) {
				return inputs[i].form;
			}
		}
		return null;
	}

	function dual(kind) {
		var hid = doc.querySelector('input[type="hidden"][name$="multiple_php_' + kind + '"]');
		var name;
		if (!hid) {
			return null;
		}
		name = hid.id || hid.name;
		return {
			hidden: hid,
			avail: $('ts_' + name + '1'),
			sel: $('ts_' + name + '2')
		};
	}

	var phpLabels = {};

	function labelFor(id) {
		return (phpLabels && phpLabels[id]) ? phpLabels[id] : id;
	}

	function fillSelect(sel, ids, skip, pruneOnly) {
		var have = {};
		var i;
		var id;
		if (!sel) {
			return;
		}
		skip = skip || {};
		for (i = 0; i < ids.length; i++) {
			have[ids[i]] = true;
		}
		for (i = sel.options.length - 1; i >= 0; i--) {
			id = sel.options[i].value;
			if (!have[id] || skip[id]) {
				sel.remove(i);
			} else if (phpLabels[id]) {
				sel.options[i].text = phpLabels[id];
			}
		}
		if (pruneOnly) {
			return;
		}
		for (i = 0; i < ids.length; i++) {
			id = ids[i];
			if (skip[id]) {
				continue;
			}
			if (selectHas(sel, id)) {
				continue;
			}
			sel.add(new Option(labelFor(id), id));
		}
	}

	function selectHas(sel, id) {
		var i;
		for (i = 0; i < sel.options.length; i++) {
			if (sel.options[i].value === id) {
				return true;
			}
		}
		return false;
	}

	function selectedMap(sel) {
		var out = {};
		var i;
		if (!sel) {
			return out;
		}
		for (i = 0; i < sel.options.length; i++) {
			out[sel.options[i].value] = true;
		}
		return out;
	}

	function syncLists(installIds, removeIds) {
		var inst = dual('install');
		var rem = dual('remove');
		if (!Array.isArray(installIds)) {
			installIds = [];
		}
		if (!Array.isArray(removeIds)) {
			removeIds = [];
		}
		if (inst) {
			fillSelect(inst.sel, installIds, {}, true);
			fillSelect(inst.avail, installIds, selectedMap(inst.sel), false);
			if (typeof createFormVariable === 'function' && inst.hidden && inst.sel) {
				createFormVariable(inst.hidden.form && inst.hidden.form.name, inst.hidden.name, inst.sel);
			}
		}
		if (rem) {
			fillSelect(rem.sel, removeIds, {}, true);
			fillSelect(rem.avail, removeIds, selectedMap(rem.sel), false);
			if (typeof createFormVariable === 'function' && rem.hidden && rem.sel) {
				createFormVariable(rem.hidden.form && rem.hidden.form.name, rem.hidden.name, rem.sel);
			}
		}
	}

	function ensureStyle() {
		var s;
		if ($('kloxo-sitephp-style')) {
			return;
		}
		s = doc.createElement('style');
		s.id = 'kloxo-sitephp-style';
		s.appendChild(doc.createTextNode(
			'@keyframes kloxo-sitephp-stripe{from{background-position:0 0}to{background-position:28px 0}}' +
			'@keyframes kloxo-sitephp-shine{from{left:-40%}to{left:100%}}' +
			'.kloxo-sitephp-track{position:relative;height:18px;border:1px solid #888;background:#eee;overflow:hidden}' +
			'.kloxo-sitephp-fill{height:100%;background:#66cc00}' +
			'.kloxo-sitephp-fill.is-failed{background:#c44}' +
			'.kloxo-sitephp-fill.is-busy{min-width:28%;background-image:repeating-linear-gradient(-45deg,#58b800 0 10px,#7ad000 10px 20px);background-size:28px 18px;animation:kloxo-sitephp-stripe .6s linear infinite}' +
			'.kloxo-sitephp-track.is-busy:after{content:"";position:absolute;top:0;left:-40%;width:40%;height:100%;background:linear-gradient(90deg,transparent,rgba(255,255,255,.45),transparent);animation:kloxo-sitephp-shine 1.1s ease-in-out infinite}'
		));
		(doc.head || doc.documentElement).appendChild(s);
	}

	function ensureBox() {
		var box = $('kloxo-sitephp-box');
		var installForm;
		var host;
		var title;
		var rows;
		ensureStyle();
		if (box) {
			return box;
		}
		installForm = findForm('multiple_php_install') || findForm('multiple_php_remove');
		host = installForm;
		if (!host || !host.parentNode) {
			return null;
		}
		box = doc.createElement('div');
		box.id = 'kloxo-sitephp-box';
		box.className = 'kloxo-sitephp-box';
		box.setAttribute('data-kloxo-nobusy', '1');
		box.style.cssText = 'display:none;width:600px;margin:0 auto 16px auto;border:1px solid #aaa;background:#fff;padding:0;box-sizing:content-box;';
		title = doc.createElement('div');
		title.style.cssText = 'font-weight:bold;background:#dfe;padding:8px 10px;border-bottom:1px solid #aaa;';
		title.appendChild(doc.createTextNode('PHP progress'));
		rows = doc.createElement('div');
		rows.id = 'kloxo-sitephp-rows';
		rows.style.cssText = 'padding:10px;';
		box.appendChild(title);
		box.appendChild(rows);
		host.parentNode.insertBefore(box, host);
		return box;
	}

	function displayPct(j, busy) {
		var id = j.id || 'php';
		var real = Math.max(0, Math.min(100, parseInt(j.pct, 10) || 0));
		var prev;
		var next;
		if (!busy || j.state === 'ok' || j.state === 'failed') {
			shownPct[id] = real;
			return real;
		}
		prev = typeof shownPct[id] === 'number' ? shownPct[id] : real;
		next = Math.max(real, Math.min(92, prev + 3));
		shownPct[id] = next;
		return next;
	}

	function upsertRow(rows, j, busy) {
		var id = j.id || 'php';
		var pct = displayPct(j, busy);
		var running = busy && j.state !== 'ok' && j.state !== 'failed';
		var row = rows.querySelector('[data-php="' + id + '"]');
		var cap;
		var track;
		var fill;
		var txt;
		var fillClass;
		var trackClass;
		if (!row) {
			row = doc.createElement('div');
			row.setAttribute('data-php', id);
			row.style.cssText = 'margin:0 0 10px 0;';
			cap = doc.createElement('div');
			cap.className = 'kloxo-sitephp-cap';
			cap.style.cssText = 'font-size:12px;margin:0 0 3px 0;';
			track = doc.createElement('div');
			track.className = 'kloxo-sitephp-track';
			fill = doc.createElement('div');
			fill.className = 'kloxo-sitephp-fill';
			txt = doc.createElement('div');
			txt.className = 'kloxo-sitephp-txt';
			txt.style.cssText = 'position:absolute;left:8px;top:0;z-index:1;line-height:18px;font-size:11px;color:#222;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;right:8px;';
			track.appendChild(fill);
			track.appendChild(txt);
			row.appendChild(cap);
			row.appendChild(track);
			rows.appendChild(row);
		} else {
			cap = row.querySelector('.kloxo-sitephp-cap');
			track = row.querySelector('.kloxo-sitephp-track');
			fill = row.querySelector('.kloxo-sitephp-fill');
			txt = row.querySelector('.kloxo-sitephp-txt');
		}
		cap.textContent = id + '  ' + pct + '%';
		if (fill.style.width !== pct + '%') {
			fill.style.width = pct + '%';
		}
		fillClass = 'kloxo-sitephp-fill' + (j.state === 'failed' ? ' is-failed' : '') + (running ? ' is-busy' : '');
		trackClass = 'kloxo-sitephp-track' + (running ? ' is-busy' : '');
		if (fill.className !== fillClass) {
			fill.className = fillClass;
		}
		if (track.className !== trackClass) {
			track.className = trackClass;
		}
		if (txt.textContent !== (j.action || '')) {
			txt.textContent = j.action || '';
		}
	}

	function renderJobs(jobs, busy) {
		var box = ensureBox();
		var rows = $('kloxo-sitephp-rows');
		var i;
		var id;
		var keep = {};
		var kids;
		if (!box || !rows) {
			return;
		}
		if (!jobs || jobs.length === 0) {
			box.style.display = 'none';
			rows.textContent = '';
			shownPct = {};
			return;
		}
		box.style.display = 'block';
		for (i = 0; i < jobs.length; i++) {
			id = jobs[i].id || 'php';
			keep[id] = true;
			upsertRow(rows, jobs[i], !!busy);
		}
		kids = rows.querySelectorAll('[data-php]');
		for (i = 0; i < kids.length; i++) {
			if (!keep[kids[i].getAttribute('data-php')]) {
				rows.removeChild(kids[i]);
			}
		}
	}

	function hasFailed(jobs) {
		var i;
		for (i = 0; i < (jobs || []).length; i++) {
			if (jobs[i].state === 'failed') {
				return true;
			}
		}
		return false;
	}

	function hideWhenDone(jobs, busy, install, remove) {
		if (hideTimer) {
			win.clearTimeout(hideTimer);
			hideTimer = null;
		}
		if (busy || !sessionJobs) {
			return;
		}
		syncLists(install, remove);
		if (hasFailed(jobs)) {
			renderJobs(jobs, false);
			hideTimer = win.setTimeout(function () {
				renderJobs([]);
				sessionJobs = false;
			}, 4000);
			return;
		}
		renderJobs([]);
		sessionJobs = false;
	}

	function poll() {
		var req = new XMLHttpRequest();
		req.open('GET', URL + '?t=' + Date.now(), true);
		req.onreadystatechange = function () {
			var data;
			var busy;
			if (req.readyState !== 4) {
				return;
			}
			if (req.status !== 200) {
				return;
			}
			try {
				data = JSON.parse(req.responseText);
			} catch (e) {
				return;
			}
			if (!data || data.ok === false) {
				return;
			}
			if (data.labels && typeof data.labels === 'object') {
				phpLabels = data.labels;
			}
			busy = !!data.busy;
			if (busy) {
				sessionJobs = true;
				if ((data.jobs || []).length > 0) {
					renderJobs(data.jobs, true);
				} else {
					renderJobs([{id: 'php', state: 'running', pct: 20, action: data.message || 'working'}], true);
				}
			} else {
				hideWhenDone(data.jobs || [], busy, data.install, data.remove);
			}
			schedule(busy);
		};
		req.send();
	}

	function schedule(busy) {
		if (timer) {
			win.clearTimeout(timer);
		}
		timer = win.setTimeout(poll, busy ? POLL_BUSY_MS : POLL_IDLE_MS);
	}

	function selectedFromForm(form) {
		var box;
		var i;
		var ids = [];
		if (!form) {
			return ids;
		}
		box = form.querySelector('select[id$="2"]');
		if (box && box.options) {
			for (i = 0; i < box.options.length; i++) {
				if (box.options[i].value) {
					ids.push(box.options[i].value);
				}
			}
		}
		return ids;
	}

	function startNow(kind, ids) {
		var jobs = [];
		var i;
		var action = kind === 'remove' ? 'Waiting to start removal' : 'Waiting to start install';
		sessionJobs = true;
		ensureBox();
		for (i = 0; i < ids.length; i++) {
			jobs.push({id: ids[i], state: 'queued', pct: 5, action: action});
		}
		if (jobs.length === 0) {
			jobs.push({id: 'php', state: 'queued', pct: 5, action: action});
		}
		renderJobs(jobs, true);
		if (timer) {
			win.clearTimeout(timer);
		}
		poll();
	}

	function iframe() {
		var f = $('kloxo-sitephp-frame');
		if (f) {
			return f;
		}
		f = doc.createElement('iframe');
		f.name = 'kloxo-sitephp-frame';
		f.id = 'kloxo-sitephp-frame';
		f.setAttribute('aria-hidden', 'true');
		f.style.display = 'none';
		doc.body.appendChild(f);
		f.addEventListener('load', function () {
			var href = '';
			var m;
			var key;
			try {
				href = f.contentWindow && f.contentWindow.location
					? String(f.contentWindow.location.href)
					: '';
			} catch (e) {
				href = '';
			}
			if (/frm_smessage=/.test(href) || /running_in_background/.test(href)) {
				poll();
				return;
			}
			if (/frm_emessage=/.test(href)) {
				m = href.match(/frm_emessage=([^&]+)/);
				key = m ? decodeURIComponent(m[1].replace(/\+/g, ' ')) : 'request failed';
				sessionJobs = true;
				hideWhenDone([{id: 'php', state: 'failed', pct: 100, action: key.replace(/_/g, ' ')}], false, null, null);
			}
		});
		return f;
	}

	function wireForm(form, kind) {
		if (!form || form.getAttribute('data-kloxo-sitephp') === '1') {
			return;
		}
		form.setAttribute('data-kloxo-sitephp', '1');
		form.setAttribute('data-kloxo-nobusy', '1');
		form.target = 'kloxo-sitephp-frame';
		iframe();
		form.addEventListener('submit', function () {
			if (typeof check_for_needed_variables === 'function' && form.id) {
				if (!check_for_needed_variables(form.id)) {
					return;
				}
			}
			startNow(kind, selectedFromForm(form));
		});
	}

	var DISCOVER_URL = '/theme/lbin/sitephp-discover.php';

	function csrfToken() {
		if (typeof win.kloxoCsrfToken === 'string' && win.kloxoCsrfToken !== '') {
			return win.kloxoCsrfToken;
		}
		var inp = doc.querySelector('input[name="frm_token"]');
		return inp ? String(inp.value || '') : '';
	}

	function ensureDiscoverStyle() {
		var s;
		if ($('kloxo-sitephp-discover-style')) {
			return;
		}
		s = doc.createElement('style');
		s.id = 'kloxo-sitephp-discover-style';
		s.appendChild(doc.createTextNode(
			'.kloxo-sitephp-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:0 0 8px}' +
			'.kloxo-sitephp-title{font-weight:600}' +
			'.kloxo-sitephp-check{display:inline-flex;align-items:center;justify-content:center;min-height:32px;margin:0 0 0 auto;padding:0 14px;' +
			'border:1px solid var(--btn-border,#cbd5e1);border-radius:6px;background:var(--btn-primary,#5b5f97);color:var(--btn-primary-ink,#fff);' +
			'font:500 13px/1 var(--font,system-ui,sans-serif);cursor:pointer;flex:none}' +
			'.kloxo-sitephp-check:hover{background:var(--btn-primary-hover,#4a4d7d)}' +
			'.kloxo-phpnew-back{position:fixed;inset:0;z-index:2147482900;display:flex;align-items:center;justify-content:center;padding:16px;' +
			'background:rgb(8 12 20 / .5)}' +
			'.kloxo-phpnew-card{box-sizing:border-box;width:min(28rem,100%);max-height:calc(100vh - 32px);overflow:hidden;padding:0;' +
			'border:1px solid var(--line,rgb(13 22 38 / .09));border-radius:10px;background:var(--surface,#fff);color:var(--ink,#0d1626);' +
			'box-shadow:0 18px 40px rgb(0 0 0 / .28);font:400 13px/1.45 var(--font,system-ui,sans-serif)}' +
			'.kloxo-phpnew-card h2{margin:0;padding:8px 12px;background:#2b2b2b;color:#fff;text-align:center;font-size:13px;font-weight:700}' +
			'.kloxo-phpnew-card p{margin:0 0 12px;color:var(--muted,#5b6578)}' +
			'.kloxo-phpnew-list{display:flex;flex-direction:column;gap:8px;margin:0 0 14px}' +
			'.kloxo-phpnew-list label{display:flex;align-items:center;gap:8px}' +
			'.kloxo-phpnew-foot{display:flex;justify-content:flex-end;gap:6px;padding:8px 12px;background:var(--surface-2,#f4f6fa);border-top:1px solid var(--line,rgb(13 22 38 / .09))}' +
			'.kloxo-phpnew-foot button{min-height:28px;padding:0 12px;border-radius:6px;cursor:pointer;font-size:12px;font-weight:650}' +
			'.kloxo-phpnew-add{border:1px solid var(--btn-primary,#5b5f97);background:var(--btn-primary,#5b5f97);color:#fff}' +
			'.kloxo-phpnew-close{border:1px solid var(--btn-border,#cbd5e1);background:transparent;color:var(--btn-text,#334155)}'
		));
		(doc.head || doc.documentElement).appendChild(s);
	}

	function closeDiscover() {
		var back = $('kloxo-phpnew-back');
		if (back && back.parentNode) {
			back.parentNode.removeChild(back);
		}
	}

	function addAvailable(ids, labels) {
		var inst = dual('install');
		var i;
		if (labels && typeof labels === 'object') {
			phpLabels = labels;
		}
		if (!inst || !inst.avail || !Array.isArray(ids)) {
			return;
		}
		for (i = 0; i < ids.length; i++) {
			if (!ids[i] || selectHas(inst.avail, ids[i]) || (inst.sel && selectHas(inst.sel, ids[i]))) {
				continue;
			}
			inst.avail.add(new Option(labelFor(ids[i]), ids[i]));
		}
	}

	function showDiscover(data) {
		var back;
		var card;
		var title;
		var note;
		var list;
		var foot;
		var closeBtn;
		var addBtn;
		var versions;
		var i;
		var row;
		var box;
		var lab;
		closeDiscover();
		ensureDiscoverStyle();
		back = doc.createElement('div');
		back.id = 'kloxo-phpnew-back';
		back.className = 'kloxo-phpnew-back';
		back.setAttribute('data-kloxo-nobusy', '1');
		card = doc.createElement('div');
		card.className = 'kloxo-phpnew-card';
		card.setAttribute('role', 'dialog');
		card.setAttribute('aria-modal', 'true');
		title = doc.createElement('h2');
		title.textContent = 'New PHP versions';
		note = doc.createElement('p');
		list = doc.createElement('div');
		list.className = 'kloxo-phpnew-list';
		foot = doc.createElement('div');
		foot.className = 'kloxo-phpnew-foot';
		closeBtn = doc.createElement('button');
		closeBtn.type = 'button';
		closeBtn.className = 'kloxo-phpnew-close';
		closeBtn.textContent = 'Close';
		closeBtn.addEventListener('click', closeDiscover);
		addBtn = doc.createElement('button');
		addBtn.type = 'button';
		addBtn.className = 'kloxo-phpnew-add';
		addBtn.textContent = 'Add to available';
		versions = data && Array.isArray(data.versions) ? data.versions : [];
		if (data && data.checking) {
			note.textContent = 'Checking the PHP package list…';
			addBtn.disabled = true;
		} else if (!data || data.ok === false) {
			note.textContent = (data && data.error) ? String(data.error) : 'Could not check for new PHP versions.';
			addBtn.disabled = true;
		} else if (versions.length === 0) {
			note.textContent = 'No new stable PHP versions were found. The Available list already has every stable version this server can install.';
			addBtn.disabled = true;
		} else {
			note.textContent = 'Select stable versions to add to Available. They are not installed until you choose them and press Update.';
			for (i = 0; i < versions.length; i++) {
				if (!versions[i] || typeof versions[i].id !== 'string') {
					continue;
				}
				row = doc.createElement('label');
				box = doc.createElement('input');
				box.type = 'checkbox';
				box.value = versions[i].id;
				box.name = 'kloxo-phpnew';
				lab = doc.createElement('span');
				lab.textContent = versions[i].label || versions[i].id;
				row.appendChild(box);
				row.appendChild(lab);
				list.appendChild(row);
			}
		}
		addBtn.addEventListener('click', function () {
			var picked = [];
			var boxes = list.querySelectorAll('input[name="kloxo-phpnew"]:checked');
			var j;
			var body;
			for (j = 0; j < boxes.length; j++) {
				picked.push(boxes[j].value);
			}
			if (picked.length === 0) {
				note.textContent = 'Select at least one PHP version.';
				return;
			}
			addBtn.disabled = true;
			body = 'frm_token=' + encodeURIComponent(csrfToken()) + '&ids=' + encodeURIComponent(picked.join(','));
			win.fetch(DISCOVER_URL, {
				method: 'POST',
				credentials: 'same-origin',
				cache: 'no-store',
				headers: {'Content-Type': 'application/x-www-form-urlencoded'},
				body: body
			}).then(function (r) { return r.json(); }).then(function (got) {
				if (!got || got.ok === false) {
					note.textContent = (got && got.error) ? String(got.error) : 'Could not add those PHP versions.';
					addBtn.disabled = false;
					return;
				}
				addAvailable(got.available || picked, got.labels);
				closeDiscover();
			}).catch(function () {
				note.textContent = 'Could not add those PHP versions.';
				addBtn.disabled = false;
			});
		});
		foot.appendChild(closeBtn);
		foot.appendChild(addBtn);
		card.appendChild(title);
		card.appendChild(note);
		card.appendChild(list);
		card.appendChild(foot);
		back.appendChild(card);
		back.addEventListener('click', function (ev) {
			if (ev.target === back) {
				closeDiscover();
			}
		});
		doc.body.appendChild(back);
		doc.addEventListener('keydown', function esc(ev) {
			if (ev.key === 'Escape') {
				closeDiscover();
				doc.removeEventListener('keydown', esc);
			}
		});
	}

	function checkNewPhp() {
		showDiscover({ok: true, checking: true, versions: [], error: ''});
		win.fetch(DISCOVER_URL + '?t=' + Date.now(), {credentials: 'same-origin', cache: 'no-store'})
			.then(function (r) { return r.json(); })
			.then(function (data) { showDiscover(data); })
			.catch(function () { showDiscover({ok: false, error: 'Could not check for new PHP versions.'}); });
	}

	function installHead(form) {
		var divs = form ? form.querySelectorAll('div') : [];
		var i;
		var d;
		var n;
		var own;
		for (i = 0; i < divs.length; i++) {
			d = divs[i];
			if (!d.querySelector(':scope > table')) {
				continue;
			}
			own = '';
			for (n = d.firstChild; n; n = n.nextSibling) {
				if (n.nodeType === 3) {
					own += n.nodeValue || '';
				} else if (n.nodeType === 1 && n.tagName === 'TABLE') {
					break;
				}
			}
			if (/Multiple PHP Install/.test(own)) {
				return d;
			}
		}
		return null;
	}

	function placeDiscoverButton(form, btn) {
		var head = installHead(form);
		var row;
		var title;
		var n;
		var next;
		if (!head) {
			if (form && form.parentNode) {
				form.parentNode.insertBefore(btn, form);
			}
			return;
		}
		row = doc.createElement('div');
		row.className = 'kloxo-sitephp-head';
		title = doc.createElement('span');
		title.className = 'kloxo-sitephp-title';
		title.textContent = 'Multiple PHP Install';
		n = head.firstChild;
		while (n) {
			next = n.nextSibling;
			if (n.nodeType === 3) {
				head.removeChild(n);
				n = next;
				continue;
			}
			break;
		}
		row.appendChild(title);
		row.appendChild(btn);
		head.insertBefore(row, head.firstChild);
	}

	function wireDiscover(form) {
		var btn;
		if (!form || !form.parentNode || $('kloxo-sitephp-check')) {
			return;
		}
		ensureDiscoverStyle();
		btn = doc.createElement('button');
		btn.type = 'button';
		btn.id = 'kloxo-sitephp-check';
		btn.className = 'kloxo-sitephp-check';
		btn.textContent = 'Check for new PHP versions';
		btn.setAttribute('data-kloxo-nobusy', '1');
		btn.addEventListener('click', checkNewPhp);
		placeDiscoverButton(form, btn);
	}

	function boot() {
		var installForm = findForm('multiple_php_install');
		var removeForm = findForm('multiple_php_remove');
		if (!installForm && !removeForm) {
			return;
		}
		if (wired) {
			return;
		}
		wired = true;
		wireForm(installForm, 'install');
		wireForm(removeForm, 'remove');
		wireDiscover(installForm);
		poll();
	}

	win.KloxoSitephp = {poll: poll, start: startNow};
	if (doc.readyState === 'loading') {
		doc.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
}(window, document));
