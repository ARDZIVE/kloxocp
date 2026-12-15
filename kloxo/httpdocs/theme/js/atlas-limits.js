/*
 * Atlas "Limits": the Limit form of a Resource Plan (and of a client) as a plan builder.
 *
 * The legacy form is a 600px stack of rows: a text box plus an "Unlimited" check box for each quota,
 * and a switch for each permission. This rebuilds it as grouped cards (limits with a Limited/Unlimited
 * switch, size presets and a human-readable size; permissions as toggle cards with a one-line help),
 * a filter box, live summary chips and a sticky save bar that counts unsaved changes.
 *
 * Nothing posts differently: the REAL inputs (text box, Unlimited check box, switch, hidden fields,
 * submit button) are moved into the cards, not copied, so the form submits exactly the same field names
 * and values. Rows this script does not recognise stay where they were. If anything throws, the legacy
 * form is left as it was and the error is written to html[data-at-error-lm].
 *
 * Copyright (C) 2026 Kloxo CP contributors. GNU Affero General Public License v3 or later.
 */
(function () {
	'use strict';
	var win = window, doc = document;
	if (win.AtlasLimits) { return; }
	win.AtlasLimits = { version: 1 };

	function el(tag, cls, html) {
		var n = doc.createElement(tag);
		if (cls) { n.className = cls; }
		if (html != null) { n.innerHTML = html; }   // static markup from this file only
		return n;
	}
	function txt(tag, cls, text) { var n = el(tag, cls); n.textContent = text == null ? '' : String(text); return n; }

	var IC = {
		users: '<circle cx="9" cy="8" r="3.2"/><path d="M3 20c.5-3.6 3-5.5 6-5.5s5.5 1.9 6 5.5"/><path d="M16 5.2a3 3 0 0 1 0 5.6M18 14.8c1.9.6 3.1 2.3 3.4 5.2"/>',
		globe: '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.6 2.8 3.9 5.8 3.9 9s-1.3 6.2-3.9 9c-2.6-2.8-3.9-5.8-3.9-9S9.4 5.8 12 3z"/>',
		layers: '<path d="m12 3 9 5-9 5-9-5z"/><path d="m3 13 9 5 9-5"/>',
		globeplus: '<circle cx="11" cy="12" r="8"/><path d="M3 12h16M11 4c2.3 2.5 3.4 5.2 3.4 8S13.300 17.500 11 20c-2.300-2.500-3.400-5.200-3.400-8S8.700 6.500 11 4z"/><path d="M19 3v5M16.500 5.500h5"/>',
		activity: '<path d="M3 12h4l3-8 4 16 3-8h4"/>',
		disk: '<rect x="3" y="4" width="18" height="7" rx="2"/><rect x="3" y="13" width="18" height="7" rx="2"/><path d="M7 7.500h.01M7 16.500h.01"/>',
		upload: '<path d="M12 16V4M7 9l5-5 5 5"/><path d="M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/>',
		cpu: '<rect x="6" y="6" width="12" height="12" rx="2"/><rect x="9.500" y="9.500" width="5" height="5" rx="1"/><path d="M9 3v3M15 3v3M9 18v3M15 18v3M3 9h3M3 15h3M18 9h3M18 15h3"/>',
		mail: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3.500 7 8.500 6 8.500-6"/>',
		inbox: '<path d="M3 13h5l1.500 3h5L16 13h5"/><path d="M5 5h14l2 8v5a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1v-5z"/>',
		list: '<path d="M9 6h12M9 12h12M9 18h12"/><path d="M4 6h.01M4 12h.01M4 18h.01"/>',
		db: '<ellipse cx="12" cy="6" rx="8" ry="3"/><path d="M4 6v6c0 1.700 3.600 3 8 3s8-1.300 8-3V6"/><path d="M4 12v6c0 1.700 3.600 3 8 3s8-1.300 8-3v-6"/>',
		shield: '<path d="M12 3 5 6v5c0 4.500 3 8 7 10 4-2 7-5.500 7-10V6z"/><path d="m9 12 2.200 2.200L15.500 10"/>',
		code: '<path d="m8 8-4 4 4 4M16 8l4 4-4 4M14 5l-4 14"/>',
		term: '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="m7 10 3 2-3 2M12 15h5"/>',
		chart: '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
		clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
		timer: '<circle cx="12" cy="13" r="8"/><path d="M12 9v4l2.500 1.500M9 2h6"/>',
		archive: '<rect x="3" y="4" width="18" height="5" rx="1.500"/><path d="M5 9v9a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V9M10 13h4"/>',
		calendar: '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
		dns: '<circle cx="12" cy="12" r="3"/><path d="M12 3v3M12 18v3M3 12h3M18 12h3M5.600 5.600l2.100 2.100M16.300 16.300l2.100 2.100M18.400 5.600l-2.100 2.100M7.700 16.300l-2.100 2.100"/>',
		lock: '<rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
		image: '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="1.800"/><path d="m21 16-5-5-9 9"/>',
		folder: '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
		link: '<path d="M10 14a4 4 0 0 0 5.700 0l3-3a4 4 0 0 0-5.700-5.700l-1 1"/><path d="M14 10a4 4 0 0 0-5.700 0l-3 3a4 4 0 0 0 5.700 5.700l1-1"/>',
		sliders: '<path d="M4 7h10M18 7h2M4 17h2M10 17h10"/><circle cx="16" cy="7" r="2"/><circle cx="8" cy="17" r="2"/>',
		plus: '<circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/>',
		power: '<path d="M12 3v8"/><path d="M6.300 6.800a8 8 0 1 0 11.400 0"/>',
		search: '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.300-4.300"/>',
		sparkle: '<path d="M12 3l1.800 5.200L19 10l-5.200 1.800L12 17l-1.800-5.200L5 10l5.200-1.800z"/><path d="M19 17v4M17 19h4"/>',
		undo: '<path d="M9 14 4 9l5-5"/><path d="M4 9h10a6 6 0 0 1 0 12h-3"/>',
		check: '<path d="m5 12 4 4 10-10"/>',
		sliderbig: '<path d="M4 6h16M4 12h16M4 18h16"/><circle cx="9" cy="6" r="2"/><circle cx="15" cy="12" r="2"/><circle cx="7" cy="18" r="2"/>'
	};
	function svg(name, cls) {
		return '<svg class="' + (cls || 'lm-ic') + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (IC[name] || IC.sliders) + '</svg>';
	}

	/* what each known field is, where it goes and a one-line help (unknown keys fall back to Other) */
	var QMETA = {
		client_num:         { icon: 'users',     g: 'accounts', help: 'Customer accounts this account may create.' },
		maindomain_num:     { icon: 'globe',     g: 'accounts', help: 'Domains that can be added.' },
		subdomain_num:      { icon: 'layers',    g: 'accounts', help: 'Subdomains across all domains.' },
		addondomain_num:    { icon: 'globeplus', g: 'accounts', help: 'Pointer (addon) domains.' },
		traffic_usage:      { icon: 'activity',  g: 'hosting',  help: 'Data served per month.', size: 'traffic' },
		totaldisk_usage:    { icon: 'disk',      g: 'hosting',  help: 'Disk space for sites, mail and databases.', size: 'disk' },
		ftpuser_num:        { icon: 'upload',    g: 'hosting',  help: 'FTP accounts.' },
		phpfcgiprocess_num: { icon: 'cpu',       g: 'hosting',  help: 'PHP worker processes per site.' },
		mysqldb_num:        { icon: 'db',        g: 'hosting',  help: 'MariaDB databases.' },
		maildisk_usage:     { icon: 'inbox',     g: 'mail',     help: 'Disk space for mailboxes.', size: 'disk' },
		mailaccount_num:    { icon: 'mail',      g: 'mail',     help: 'Mailboxes.' },
		mailinglist_num:    { icon: 'list',      g: 'mail',     help: 'Mailing lists.' }
	};
	var FMETA = {
		webhosting_flag:          { icon: 'power',    g: 'hosting', help: 'Client can host websites.' },
		php_flag:                 { icon: 'code',     g: 'hosting', help: 'PHP on the client\'s sites.' },
		cgi_flag:                 { icon: 'term',     g: 'hosting', help: 'CGI scripts on the client\'s sites.' },
		ssl_flag:                 { icon: 'shield',   g: 'hosting', help: 'SSL certificates and Let\'s Encrypt.' },
		awstats_flag:             { icon: 'chart',    g: 'hosting', help: 'Visitor statistics for the client\'s domains.' },
		runstats_flag:            { icon: 'chart',    g: 'hosting', help: 'Client can run the statistics program by hand.' },
		dns_manage_flag:          { icon: 'dns',      g: 'hosting', help: 'Client can edit its DNS records.' },
		cron_manage_flag:         { icon: 'clock',    g: 'auto',    help: 'Client gets Cron Tasks. Off hides the Cron tile and pages.' },
		cron_minute_flag:         { icon: 'timer',    g: 'auto',    help: 'Client can set the minutes of a Cron Task.' },
		backup_flag:              { icon: 'archive',  g: 'auto',    help: 'Client can back up and restore its account.' },
		backupschedule_flag:      { icon: 'calendar', g: 'auto',    help: 'Client can schedule automatic backups.' },
		domain_add_flag:          { icon: 'plus',     g: 'account', help: 'Client can create new domains.' },
		can_change_limit_flag:    { icon: 'sliders',  g: 'account', help: 'Client can edit the limits of accounts under it.' },
		can_set_disabled_flag:    { icon: 'link',     g: 'account', help: 'Client can set the page shown for a disabled site.' },
		can_change_password_flag: { icon: 'lock',     g: 'account', help: 'Client can change its own password.' },
		document_root_flag:       { icon: 'folder',   g: 'account', help: 'Client can choose a domain\'s document root.' },
		logo_manage_flag:         { icon: 'image',    g: 'account', help: 'Client can upload its own panel logo.' }
	};
	var QGROUPS = [['accounts', 'Accounts & domains', 'users'], ['hosting', 'Hosting resources', 'disk'], ['mail', 'Mail', 'mail'], ['other', 'Other limits', 'sliders']];
	var FGROUPS = [['hosting', 'Websites & DNS', 'globe'], ['auto', 'Automation & backup', 'clock'], ['account', 'Account controls', 'lock'], ['other', 'Other permissions', 'sliders']];

	var PRESETS = {
		count: [1, 5, 10, 25, 100],
		disk: [512, 1024, 5120, 10240, 51200],
		traffic: [10240, 51200, 102400, 512000, 1048576]
	};

	function humanMB(v) {
		var n = Number(v);
		if (!isFinite(n) || n < 0) { return ''; }
		function f(x) { return String(Math.round(x * 100) / 100); }
		if (n >= 1048576) { return f(n / 1048576) + ' TB'; }
		if (n >= 1024) { return f(n / 1024) + ' GB'; }
		return f(n) + ' MB';
	}
	function shortMB(v) { return humanMB(v).replace(/\.0+ /, ' '); }

	function keyOf(name) { var m = /_priv_s_(.+?)_aaa_/.exec(name || ''); return m ? m[1] : (name || ''); }

	function firstText(row) {
		for (var i = 0; i < row.childNodes.length; i++) {
			var n = row.childNodes[i];
			if (n.nodeType === 3 && n.nodeValue.replace(/\s+/g, ' ').trim()) { return n.nodeValue.replace(/\s+/g, ' ').trim(); }
		}
		return '';
	}

	function findForm() {
		var forms = doc.forms;
		for (var i = 0; i < forms.length; i++) {
			var f = forms[i];
			if (!f.querySelector('input[type="checkbox"][name$="_aaa_unlimited"], input.kloxo-switch[name$="_aaa_checked"]')) { continue; }
			var sub = f.elements.frm_subaction;
			if ((sub && sub.value === 'limit') || /^limit/.test(f.id || '')) { return f; }
		}
		return null;
	}

	function build() {
		var form = findForm();
		if (!form || form.getAttribute('data-lm')) { return; }

		/* ---------- read the legacy rows ---------- */
		// a row holds exactly one quota or one switch (the 600px wrapper holds all of them)
		var rowEls = Array.prototype.filter.call(form.querySelectorAll('div[align="left"]'), function (d) {
			return d.querySelectorAll('input[name$="_aaa_unlimited"], input[name$="_aaa_checked"]').length === 1;
		});
		var quotas = [], feats = [];
		rowEls.forEach(function (row) {
			var u = row.querySelector('input[type="checkbox"][name$="_aaa_unlimited"]');
			var t = row.querySelector('input[type="text"][name$="_aaa_quotaname"]');
			var s = row.querySelector('input.kloxo-switch[type="checkbox"][name$="_aaa_checked"]');
			if (u && t && /\bckbox1\b/.test(u.className || '')) {
				var label = firstText(row), unit = '', note = '';
				var m = /\s*\(([^)]*)\)\s*$/.exec(label);
				if (m) {
					label = label.slice(0, m.index).trim();
					var inner = m[1].trim();
					if (/^in\s+/i.test(inner)) { unit = inner.replace(/^in\s+/i, ''); } else { note = inner.replace(/\s*=\s*/g, ' = '); }
				}
				var key = keyOf(u.name);
				quotas.push({ row: row, u: u, t: t, key: key, label: label || key, unit: unit, note: note, meta: QMETA[key] || {} });
			} else if (s) {
				var lab = row.querySelector('.kloxo-switch-text');
				var k2 = keyOf(s.name);
				feats.push({ row: row, c: s, key: k2, label: lab ? lab.textContent.trim() : k2, meta: FMETA[k2] || {} });
			}
		});
		if (!quotas.length && !feats.length) { return; }

		var first = (quotas[0] || feats[0]).row;
		var inner = first.parentNode;                     // the 600px bordered stack
		var outer = inner.parentNode;                     // the centred full-width box
		var titleBox = outer.previousElementSibling;
		var titleText = titleBox ? titleBox.textContent.replace(/\s+/g, ' ').trim() : '';
		if (!/^limit/i.test(titleText)) { titleBox = null; titleText = ''; }
		var submitRow = form.querySelector('input.submitbutton[type="submit"]');
		var submit = submitRow;

		var sec = el('section', 'lm');
		var items = [];       // every control, for summary / dirty / filter
		var ready = false;

		/* ---------- hero ---------- */
		var hero = el('div', 'bk-hero lm-hero',
			'<div class="bk-hero-top"><div class="bk-hero-badge">' + svg('sliderbig', 'bk-ic') + '</div>' +
			'<div class="bk-hero-txt"><h2></h2><p></p></div></div><div class="bk-chips"></div>');
		hero.querySelector('h2').textContent = titleText || 'Limits';
		hero.querySelector('p').textContent = 'Set how much this account can use and what it may do. Nothing is saved until you press Update.';
		var chipsEl = hero.querySelector('.bk-chips');
		var chipRefs = {};
		[['limits', 'Limits set'], ['unl', 'Unlimited'], ['feat', 'Permissions on'], ['dirty', 'Unsaved']].forEach(function (c) {
			var d = el('div', 'bk-chip');
			d.appendChild(txt('em', null, c[1]));
			var b = txt('b', null, '-');
			d.appendChild(b);
			chipsEl.appendChild(d);
			chipRefs[c[0]] = { box: d, val: b };
		});
		sec.appendChild(hero);

		/* ---------- toolbar ---------- */
		var bar = el('div', 'lm-bar');
		var sw = el('label', 'lm-search', svg('search'));
		var sin = el('input');
		sin.type = 'search';
		sin.placeholder = 'Filter limits and permissions';
		sin.setAttribute('aria-label', 'Filter limits and permissions');
		sin.autocomplete = 'off';
		sw.appendChild(sin);
		bar.appendChild(sw);
		var allUnl = null;
		if (quotas.length) {
			allUnl = el('button', 'lm-tool', svg('sparkle') + '<span>Make every limit unlimited</span>');
			allUnl.type = 'button';
			bar.appendChild(allUnl);
		}
		sec.appendChild(bar);

		var groupsWrap = el('div', 'lm-groups');
		sec.appendChild(groupsWrap);
		var empty = el('div', 'lm-empty', '<div class="lm-empty-ico">' + svg('search') + '</div>');
		empty.appendChild(txt('h3', null, 'Nothing matches'));
		empty.appendChild(txt('p', null, 'Try another word, or clear the filter.'));
		empty.hidden = true;
		sec.appendChild(empty);

		function groupShell(id, title, icon, kind) {
			var g = el('section', 'lm-group lm-g-' + kind);
			var head = el('div', 'lm-ghead', '<span class="lm-gico">' + svg(icon) + '</span>');
			head.appendChild(txt('h3', null, title));
			var cnt = txt('span', 'lm-gcount', '');
			head.appendChild(cnt);
			g.appendChild(head);
			var body = el('div', 'lm-gbody lm-gbody-' + kind);
			g.appendChild(body);
			return { id: id, el: g, head: head, count: cnt, body: body, cards: [] };
		}

		/* ---------- limit cards ---------- */
		var qgroups = {};
		QGROUPS.forEach(function (g) { qgroups[g[0]] = groupShell(g[0], g[1], g[2], 'q'); });

		function setUnl(q, unl, quiet) {
			q.u.checked = unl;
			q.t.disabled = unl;
			if (unl) {
				if (q.t.value !== '' && q.t.value !== '-') { q.last = q.t.value; }
				q.t.value = '';
			} else if (q.t.value === '' || q.t.value === '-') {
				q.t.value = q.last != null ? q.last : '';
			}
			q.card.classList.toggle('lm-unl', unl);
			q.bLim.setAttribute('aria-pressed', unl ? 'false' : 'true');
			q.bUnl.setAttribute('aria-pressed', unl ? 'true' : 'false');
			q.card.classList.remove('lm-bad');
			q.err.textContent = '';
			if (!unl && !quiet) { try { q.t.focus(); } catch (e) { /* ignore */ } }
			paintQ(q);
			if (ready) { refresh(); }
		}
		function paintQ(q) {
			var v = q.t.value.trim();
			var hint = '';
			if (!q.u.checked && v !== '' && /^\d+(\.\d+)?$/.test(v) && q.meta.size) { hint = '= ' + humanMB(v) + (q.meta.size === 'traffic' ? ' per month' : ''); }
			q.hint.textContent = hint;
			var cur = Number(v);
			Array.prototype.forEach.call(q.chips.children, function (b) { b.classList.toggle('lm-on', !q.u.checked && v !== '' && cur === Number(b.getAttribute('data-v'))); });
		}

		quotas.forEach(function (q) {
			var meta = q.meta;
			q.kind = meta.size ? meta.size : 'count';
			q.unit = q.unit || (q.kind === 'count' ? '' : 'MB');
			var gid = meta.g && qgroups[meta.g] ? meta.g : 'other';
			var card = el('div', 'lm-card lm-q');
			q.card = card;
			var head = el('div', 'lm-chead');
			head.appendChild(el('span', 'lm-cico', svg(meta.icon || 'sliders')));
			var tt = el('div', 'lm-ctitle');
			tt.appendChild(txt('b', null, q.label));
			var sub = (meta.help || '') + (q.note ? (meta.help ? ' ' : '') + q.note + '.' : '');
			if (sub) { tt.appendChild(txt('small', null, sub)); }
			head.appendChild(tt);
			var seg = el('div', 'lm-seg');
			seg.setAttribute('role', 'group');
			seg.setAttribute('aria-label', q.label + ' limit');
			q.bLim = txt('button', 'lm-b', 'Limited');
			q.bUnl = txt('button', 'lm-b', 'Unlimited');
			q.bLim.type = q.bUnl.type = 'button';
			seg.appendChild(q.bLim);
			seg.appendChild(q.bUnl);
			head.appendChild(seg);
			card.appendChild(head);

			var body = el('div', 'lm-cbody');
			var inf = el('div', 'lm-inf', '<span class="lm-infty" aria-hidden="true">&#8734;</span>');
			inf.appendChild(txt('span', 'lm-inf-t', 'No limit'));
			body.appendChild(inf);
			var fld = el('div', 'lm-fld');
			var wrap = el('div', 'lm-num');
			q.t.className = 'lm-input';
			q.t.removeAttribute('size');
			q.t.type = 'number';
			q.t.min = '0';
			q.t.step = '1';
			q.t.setAttribute('inputmode', 'numeric');
			q.t.placeholder = 'e.g. ' + (q.kind === 'count' ? '10' : (q.kind === 'traffic' ? '102400' : '5120'));
			q.t.setAttribute('aria-label', q.label);
			wrap.appendChild(q.t);
			if (q.unit) {
				var ut = txt('span', 'lm-unit', q.unit.replace(/\/month$/i, '/mo'));
				if (ut.textContent !== q.unit) { ut.title = q.unit; }
				wrap.appendChild(ut);
			}
			fld.appendChild(wrap);
			q.hint = txt('span', 'lm-hint', '');
			fld.appendChild(q.hint);
			body.appendChild(fld);
			card.appendChild(body);

			q.chips = el('div', 'lm-chips');
			PRESETS[q.kind].forEach(function (p) {
				var b = txt('button', 'lm-chip', q.kind === 'count' ? String(p) : shortMB(p));
				b.type = 'button';
				b.setAttribute('data-v', String(p));
				b.addEventListener('click', function () {
					if (q.u.checked) { setUnl(q, false, true); }
					q.t.value = String(p);
					q.card.classList.remove('lm-bad');
					q.err.textContent = '';
					paintQ(q);
					refresh();
				});
				q.chips.appendChild(b);
			});
			card.appendChild(q.chips);
			q.err = txt('div', 'lm-err', '');
			q.err.setAttribute('role', 'alert');
			card.appendChild(q.err);

			// the real Unlimited check box rides along, hidden (its own broken inline handler is dropped)
			q.u.removeAttribute('onclick');
			q.u.className = 'lm-vh';
			q.u.tabIndex = -1;
			card.appendChild(q.u);

			q.bLim.addEventListener('click', function () { if (q.u.checked) { setUnl(q, false); } });
			q.bUnl.addEventListener('click', function () { if (!q.u.checked) { setUnl(q, true); } });
			q.t.addEventListener('input', function () { q.card.classList.remove('lm-bad'); q.err.textContent = ''; paintQ(q); refresh(); });
			q.t.addEventListener('blur', function () { checkQ(q, false); });

			q.init = { unl: q.u.checked, val: q.u.checked ? '' : q.t.value };
			q.last = q.init.val !== '' ? q.init.val : null;
			q.text = (q.label + ' ' + (meta.help || '') + ' ' + q.note).toLowerCase();
			qgroups[gid].body.appendChild(card);
			qgroups[gid].cards.push(card);
			card._lm = q;
			q.type = 'q';
			items.push(q);
			setUnl(q, q.u.checked, true);
		});

		function checkQ(q, focus) {
			if (q.u.checked) { return true; }
			var v = q.t.value.trim();
			var ok = v !== '' && /^\d+(\.\d+)?$/.test(v) && Number(v) >= 0;
			q.card.classList.toggle('lm-bad', !ok);
			q.err.textContent = ok ? '' : (v === '' ? 'Enter a number, or switch to Unlimited.' : 'Use a whole number of 0 or more.');
			if (!ok && focus) { try { q.t.focus(); q.card.scrollIntoView({ block: 'center', behavior: 'smooth' }); } catch (e) { /* ignore */ } }
			return ok;
		}

		/* ---------- permission cards ---------- */
		var fgroups = {};
		FGROUPS.forEach(function (g) { fgroups[g[0]] = groupShell(g[0], g[1], g[2], 'f'); });
		feats.forEach(function (f) {
			var meta = f.meta;
			var gid = meta.g && fgroups[meta.g] ? meta.g : 'other';
			var card = el('label', 'lm-card lm-f');
			f.card = card;
			card.appendChild(el('span', 'lm-cico', svg(meta.icon || 'sliders')));
			var tt = el('span', 'lm-ctitle');
			tt.appendChild(txt('b', null, f.label));
			if (meta.help) { tt.appendChild(txt('small', null, meta.help)); }
			card.appendChild(tt);
			f.c.style.border = '';
			f.c.removeAttribute('style');
			card.appendChild(f.c);
			f.c.addEventListener('change', function () { f.card.classList.toggle('lm-on', f.c.checked); refresh(); });
			f.init = { on: f.c.checked };
			f.card.classList.toggle('lm-on', f.c.checked);
			f.text = (f.label + ' ' + (meta.help || '')).toLowerCase();
			fgroups[gid].body.appendChild(card);
			fgroups[gid].cards.push(card);
			card._lm = f;
			f.type = 'f';
			f.gid = gid;
			items.push(f);
		});
		function bulk(gid, on) {
			feats.forEach(function (f) { if (f.gid === gid && !f.card.hidden && f.c.checked !== on) { f.c.checked = on; f.card.classList.toggle('lm-on', on); } });
			refresh();
		}
		FGROUPS.forEach(function (g) {
			var gs = fgroups[g[0]];
			if (!gs.cards.length) { return; }
			var acts = el('span', 'lm-gact');
			var on = txt('button', 'lm-link', 'All on');
			var off = txt('button', 'lm-link', 'All off');
			on.type = off.type = 'button';
			on.addEventListener('click', function () { bulk(g[0], true); });
			off.addEventListener('click', function () { bulk(g[0], false); });
			acts.appendChild(on);
			acts.appendChild(off);
			gs.head.appendChild(acts);
		});

		function mountGroups(list, map, title) {
			var any = false;
			list.forEach(function (g) { if (map[g[0]].cards.length) { any = true; } });
			if (!any) { return; }
			var blk = el('div', 'lm-block');
			if (title) { blk.appendChild(txt('h2', 'lm-btitle', title)); }
			list.forEach(function (g) { if (map[g[0]].cards.length) { blk.appendChild(map[g[0]].el); } });
			groupsWrap.appendChild(blk);
		}
		mountGroups(QGROUPS, qgroups, quotas.length ? 'Limits' : '');
		mountGroups(FGROUPS, fgroups, feats.length ? 'Permissions' : '');

		/* ---------- summary, dirty count, filter ---------- */
		var saveBar = el('div', 'lm-save');
		var saveMsg = el('div', 'lm-save-msg', '<span class="lm-dot"></span>');
		var saveTxt = txt('span', null, 'No changes yet');
		saveMsg.appendChild(saveTxt);
		saveBar.appendChild(saveMsg);
		var discard = el('button', 'lm-tool lm-discard', svg('undo') + '<span>Discard</span>');
		discard.type = 'button';
		discard.disabled = true;
		saveBar.appendChild(discard);
		if (submit) {
			submit.classList.add('lm-submit');
			submit.value = 'Update';
			saveBar.appendChild(submit);
		}
		sec.appendChild(saveBar);

		function dirtyCount() {
			var n = 0;
			items.forEach(function (it) {
				if (it.type === 'q') {
					var unl = it.u.checked, v = unl ? '' : it.t.value.trim();
					if (unl !== it.init.unl || (!unl && v !== String(it.init.val).trim())) { n++; }
				} else if (it.c.checked !== it.init.on) { n++; }
			});
			return n;
		}
		function plural(n, a, b) { return n + ' ' + (n === 1 ? a : b); }
		function refresh() {
			var nq = quotas.length, unl = 0, fOn = 0;
			quotas.forEach(function (q) { if (q.u.checked) { unl++; } });
			feats.forEach(function (f) { if (f.c.checked) { fOn++; } });
			chipRefs.limits.val.textContent = nq ? (nq - unl) + ' of ' + nq : 'none';
			chipRefs.unl.val.textContent = nq ? String(unl) : 'none';
			chipRefs.feat.val.textContent = feats.length ? fOn + ' of ' + feats.length : 'none';
			var d = dirtyCount();
			chipRefs.dirty.val.textContent = d ? plural(d, 'change', 'changes') : 'None';
			chipRefs.dirty.box.classList.toggle('bk-warn', d > 0);
			chipRefs.limits.box.classList.toggle('bk-on', nq - unl > 0);
			chipRefs.feat.box.classList.toggle('bk-on', fOn > 0);
			saveBar.classList.toggle('lm-dirty', d > 0);
			saveTxt.textContent = d ? plural(d, 'unsaved change', 'unsaved changes') : 'No changes yet';
			discard.disabled = d === 0;
			Object.keys(fgroups).forEach(function (k) {
				var g = fgroups[k];
				if (!g.cards.length) { return; }
				var on = 0;
				g.cards.forEach(function (c) { if (c._lm.c.checked) { on++; } });
				g.count.textContent = on + ' of ' + g.cards.length + ' on';
			});
			Object.keys(qgroups).forEach(function (k) {
				var g = qgroups[k];
				if (!g.cards.length) { return; }
				var lim = 0;
				g.cards.forEach(function (c) { if (!c._lm.u.checked) { lim++; } });
				g.count.textContent = lim ? lim + ' limited' : 'all unlimited';
			});
		}

		function applyFilter() {
			var q = sin.value.trim().toLowerCase();
			var shown = 0;
			items.forEach(function (it) { var hit = !q || it.text.indexOf(q) >= 0; it.card.hidden = !hit; if (hit) { shown++; } });
			[qgroups, fgroups].forEach(function (map) {
				Object.keys(map).forEach(function (k) {
					var g = map[k];
					var vis = g.cards.some(function (c) { return !c.hidden; });
					g.el.hidden = !g.cards.length || !vis;
				});
			});
			Array.prototype.forEach.call(groupsWrap.children, function (blk) { blk.hidden = !blk.querySelector('.lm-group:not([hidden])'); });
			empty.hidden = shown !== 0;
		}
		sin.addEventListener('input', applyFilter);
		sin.addEventListener('keydown', function (ev) { if (ev.key === 'Enter') { ev.preventDefault(); } });

		if (allUnl) {
			allUnl.addEventListener('click', function () {
				quotas.forEach(function (q) { if (!q.u.checked) { setUnl(q, true, true); } });
			});
		}
		discard.addEventListener('click', function () {
			items.forEach(function (it) {
				if (it.type === 'q') {
					it.last = it.init.val !== '' ? it.init.val : it.last;
					setUnl(it, it.init.unl, true);
					if (!it.init.unl) { it.t.value = it.init.val; }
					paintQ(it);
				} else { it.c.checked = it.init.on; it.card.classList.toggle('lm-on', it.init.on); }
			});
			refresh();
		});

		/* ---------- validation on submit (before the legacy handlers) ---------- */
		form.addEventListener('submit', function (ev) {
			var bad = null;
			quotas.forEach(function (q) { if (!checkQ(q, false) && !bad) { bad = q; } });
			if (bad) {
				ev.preventDefault();
				ev.stopImmediatePropagation();
				checkQ(bad, true);
			}
		}, true);

		/* ---------- mount: legacy rows leave, the rest of the page stays ---------- */
		outer.parentNode.insertBefore(sec, titleBox || outer);
		if (titleBox) { titleBox.classList.add('lm-hide'); }
		quotas.forEach(function (q) { q.row.classList.add('lm-hide'); });
		feats.forEach(function (f) { f.row.classList.add('lm-hide'); });
		// Rows that were not recognised stay visible in the old box; if only hidden fields are left, hide it.
		var leftover = Array.prototype.filter.call(inner.children, function (c) {
			if (c.tagName !== 'DIV' || c.classList.contains('lm-hide')) { return false; }
			return c.textContent.trim() !== '' || !!c.querySelector('input:not([type="hidden"]), select, textarea, button');
		});
		outer.classList.add(leftover.length ? 'lm-leftover' : 'lm-hide');
		Array.prototype.forEach.call(inner.children, function (c) {
			if (c.tagName === 'DIV' && !c.classList.contains('lm-hide') && !leftover.length) { c.classList.add('lm-hide'); }
		});

		form.setAttribute('data-lm', '1');
		doc.documentElement.classList.add('at-lm');
		ready = true;
		refresh();
		applyFilter();
		win.AtlasLimits.ready = true;
	}

	function run() {
		if (!doc.body || !doc.body.classList.contains('atlas')) { return; }
		try { build(); } catch (e) { doc.documentElement.setAttribute('data-at-error-lm', String(e && e.message)); }
	}
	if (doc.readyState === 'loading') { doc.addEventListener('DOMContentLoaded', function () { win.setTimeout(run, 0); }); }
	else { win.setTimeout(run, 0); }
})();
