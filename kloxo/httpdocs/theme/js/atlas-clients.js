/*
 * Atlas "Clients": the admin/reseller Clients list as a board of client cards.
 *
 * Rebuilds the legacy Clients list (client / all_client under a client) without replacing it: the old
 * table, toolbar, pager and the CSRF-protected row links stay in the DOM (hidden, or moved: the pager)
 * and are what actually acts, so Message, Delete, the status switches and every row action keep working.
 * Cards are built only for the rows the legacy page lists (so its paging and per-page choice still apply);
 * the data island adds the numbers the table does not show (quotas with limits). If anything here throws,
 * the legacy list stays as it was and the error is written to html[data-at-error-cl].
 *
 * Data: JSON island #kloxo-client-board printed by Client::printListExtra (plain data, JSON_HEX_*).
 * All server text is inserted with textContent; never as HTML.
 *
 * Copyright (C) 2026 Kloxo CP contributors. GNU Affero General Public License v3 or later.
 */
(function () {
	'use strict';
	var win = window, doc = document;
	if (win.AtlasClients) { return; }
	win.AtlasClients = { version: 1 };

	function el(tag, cls, html) {
		var n = doc.createElement(tag);
		if (cls) { n.className = cls; }
		if (html != null) { n.innerHTML = html; }   // only ever static markup from this file
		return n;
	}
	function txt(tag, cls, text) { var n = el(tag, cls); n.textContent = text == null ? '' : String(text); return n; }
	function clean(s) { return String(s == null ? '' : s).replace(/\s+/g, ' ').trim(); }

	var IC = {
		users: '<circle cx="9" cy="8" r="3.3"/><path d="M3 20c.5-3.6 3-5.5 6-5.5s5.5 1.9 6 5.5"/><path d="M16 5.2a3.2 3.2 0 0 1 0 5.6M18.5 14.8c1.5.7 2.3 2.4 2.5 5.2"/>',
		user: '<circle cx="12" cy="8" r="3.5"/><path d="M5 20c.6-4 3.2-6 7-6s6.4 2 7 6"/>',
		brief: '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2M3 13h18"/>',
		plus: '<path d="M12 5v14M5 12h14"/>',
		search: '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>',
		check: '<path d="m5 12 4 4 10-10"/>',
		send: '<path d="M22 2 11 13"/><path d="M22 2l-7 20-4-9-9-4z"/>',
		trash: '<path d="M3 6h18M8 6V4h8v2"/><path d="M6 6l1 14h10l1-14"/>',
		globe: '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.6 2.8 3.9 5.8 3.9 9s-1.3 6.2-3.9 9c-2.6-2.8-3.9-5.8-3.9-9S9.4 5.8 12 3z"/>',
		key: '<circle cx="8" cy="15" r="4"/><path d="m11 12 9-9M16 7l3 3M14 9l2 2"/>',
		info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 7.5v.5"/>',
		sliders: '<path d="M4 7h10M18 7h2M4 17h2M10 17h10"/><circle cx="16" cy="7" r="2"/><circle cx="8" cy="17" r="2"/>',
		lifebuoy: '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="3.6"/><path d="m5.6 5.6 3.9 3.9M14.5 14.5l3.9 3.9M18.4 5.6l-3.9 3.9M9.5 14.5l-3.9 3.9"/>',
		clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
		open: '<path d="M14 4h6v6M20 4l-9 9"/><path d="M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>',
		power: '<path d="M12 3v8M6.3 6.8a8 8 0 1 0 11.4 0"/>',
		shield: '<path d="M12 3 5 6v5c0 4.5 3 8 7 10 4-2 7-5.5 7-10V6z"/>',
		alert: '<path d="M12 3 2 20h20z"/><path d="M12 10v4M12 17.5v.5"/>',
		x: '<path d="M6 6l12 12M18 6 6 18"/>',
		refresh: '<path d="M21 12a9 9 0 1 1-2.6-6.3"/><path d="M21 3v6h-6"/>',
		chart: '<path d="M4 19V5M4 19h16"/><path d="M8 15v-4M12 15V8M16 15v-7"/>',
		list: '<path d="M8 6h13M8 12h13M8 18h13"/><path d="M3 6h.01M3 12h.01M3 18h.01"/>',
		mail: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
		layers: '<path d="m12 3 9 5-9 5-9-5z"/><path d="m3 13 9 5 9-5"/>'
	};
	function svg(name, cls) {
		return '<svg class="' + (cls || 'cl-ic') + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (IC[name] || IC.user) + '</svg>';
	}
	function plural(n, one, many) { return n + ' ' + (n === 1 ? one : many); }
	function hue(s) { var h = 0; for (var i = 0; i < s.length; i++) { h = (h * 31 + s.charCodeAt(i)) % 360; } return h; }
	function initials(s) {
		var p = String(s).split(/[^A-Za-z0-9]+/).filter(Boolean);
		if (!p.length) { return '?'; }
		return ((p[0][0] || '') + (p.length > 1 ? (p[1][0] || '') : (p[0][1] || ''))).toUpperCase();
	}
	function fmtMb(mb) {
		if (mb >= 1048576) { return (mb / 1048576).toFixed(2).replace(/\.?0+$/, '') + ' TB'; }
		if (mb >= 1024) { return (mb / 1024).toFixed(2).replace(/\.?0+$/, '') + ' GB'; }
		return (Math.round(mb * 100) / 100).toString().replace(/\.0+$/, '') + ' MB';
	}
	function fmtDate(ts) {
		if (!ts) { return ''; }
		var d = new Date(ts * 1000);
		var m = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
		var p = function (n) { return (n < 10 ? '0' : '') + n; };
		return d.getFullYear() + '/' + p(d.getMonth() + 1) + '/' + p(d.getDate()) + ' ' + p(d.getHours()) + ':' + p(d.getMinutes());
	}
	var TYPE = { customer: ['Customer', 'user', 'cl-t-cust'], reseller: ['Reseller', 'brief', 'cl-t-res'], wholesale: ['Wholesale', 'layers', 'cl-t-res'] };

	function hideSiblings(host, keep) {
		Array.prototype.forEach.call(host.children, function (c) {
			if (keep.indexOf(c) < 0 && c.tagName !== 'SCRIPT' && c.tagName !== 'STYLE') { c.classList.add('cl-hide'); }
		});
	}

	function build() {
		var dataEl = doc.getElementById('kloxo-client-board');
		if (!dataEl) { return; }
		var content = doc.querySelector('.div_content');
		if (!content || content.querySelector('.cl')) { return; }
		if (content.querySelector('.div_mmm_warning, .kloxo-del-warn')) { return; }   // delete confirmation shows the same list
		var data;
		try { data = JSON.parse(dataEl.textContent); } catch (e) { return; }
		var all = data.items || [];
		var byId = {};
		all.forEach(function (c) { byId[c.id] = c; });

		/* ---------- legacy parts that keep working ---------- */
		var rowsById = {};
		var order = [];
		Array.prototype.forEach.call(content.querySelectorAll('tr[id^="tr"]'), function (tr) {
			var cb = tr.querySelector('input[type="checkbox"]');
			if (!cb || !cb.value) { return; }
			var links = {};
			Array.prototype.forEach.call(tr.querySelectorAll('a.insidelist[href]'), function (a) {
				var h = a.getAttribute('href') || '';
				var sub = /[?&]frm_subaction=([a-z_]+)/.exec(h);
				var cn = /[?&]frm_o_cname=([a-z_]+)/.exec(h);
				var act = /[?&]frm_action=([a-z]+)/.exec(h);
				var key = '';
				if (sub) { key = sub[1]; }
				else if (cn) { key = 'l_' + cn[1]; }
				else if (act && act[1] === 'show') { key = 'home'; }
				if (key && !links[key]) { links[key] = a; }
			});
			rowsById[cb.value] = { cb: cb, links: links, tr: tr };
			order.push(cb.value);
		});
		if (!order.length && all.length) { return; }   // nothing the legacy page lists: leave it alone
		var tabs = content.querySelector('.div_tab_block') || doc.querySelector('.div_tab_block');
		function tabLink(re) {
			var f = null;
			if (tabs) {
				Array.prototype.forEach.call(tabs.querySelectorAll('a[href]'), function (a) { if (!f && re.test(a.getAttribute('href') || '')) { f = a; } });
			}
			return f;
		}
		var addCust = tabLink(/frm_dttype\[val\]=customer/);
		var addRes = tabLink(/frm_dttype\[val\]=reseller/);
		var allTab = tabLink(/frm_o_cname=all_client/);
		var listTab = tabLink(/frm_o_cname=client(&|$)/);

		function formLink(name) {
			var f = content.querySelector('form[name="' + name + '"] a.button');
			return f || null;
		}
		var msgLink = formLink('formclient_update_clientsendmessage');
		var delLink = formLink('formclient_delete');
		var refreshLink = null;
		Array.prototype.forEach.call(content.querySelectorAll('a[href*="frm_list_refresh"]'), function (a) {
			if (!refreshLink) { refreshLink = a; }
		});
		var searchForm = content.querySelector('form[name="lpform_search"]');
		var searchInput = searchForm ? searchForm.querySelector('input[type="text"]') : null;
		var legend = content.querySelector('.div_showhide legend');
		var mTotal = legend ? /of\s+(\d+)\s*\)/.exec(legend.textContent) : null;
		var total = mTotal ? parseInt(mTotal[1], 10) : all.length;

		var sec = el('section', 'cl');

		/* ---------- hero ---------- */
		var nOn = all.filter(function (c) { return c.on && c.cp; }).length;
		var nLock = all.filter(function (c) { return c.on && !c.cp; }).length;
		var nRes = all.filter(function (c) { return c.type !== 'customer'; }).length;
		var nDom = all.reduce(function (s, c) { return s + (c.domains.used || 0); }, 0);
		var nMail = all.reduce(function (s, c) { return s + ((c.mails && c.mails.accounts && c.mails.accounts.used) || 0); }, 0);
		function pct(q) { return (q && q.limit && q.limit > 0) ? (q.used / q.limit) * 100 : null; }
		function worst(c) {
			var w = 0;
			['domains', 'traffic', 'disk', 'mysql', 'clients'].forEach(function (k) { var p = pct(c[k]); if (p !== null && p > w) { w = p; } });
			if (c.mails) {
				var pa = pct(c.mails.accounts), ps = pct(c.mails.space);
				if (pa !== null && pa > w) { w = pa; }
				if (ps !== null && ps > w) { w = ps; }
			}
			return w;
		}
		var nOver = all.filter(function (c) { return worst(c) >= 90; }).length;

		var hero = el('div', 'bk-hero cl-hero',
			'<div class="bk-hero-top"><div class="bk-hero-badge">' + svg('users', 'bk-ic') + '</div>' +
			'<div class="bk-hero-txt"><h2></h2><p></p></div><div class="cl-hero-act"></div></div><div class="bk-chips"></div>');
		hero.querySelector('h2').textContent = data.all ? 'All Clients' : 'Clients';
		hero.querySelector('p').textContent = data.all
			? 'Every client under your account, resellers\u2019 customers included.'
			: 'The customers and resellers you host. Open one to manage their sites, or act right from the card.';
		var chips = hero.querySelector('.bk-chips');
		[['Clients', total, total > 0], ['Active', nOn, nOn > 0], ['Login blocked', nLock, false], ['Disabled', all.filter(function (c) { return !c.on; }).length, false], ['Resellers', nRes, false], ['Domains', nDom, false], ['Mails', nMail, nMail > 0], ['Near limit', nOver, nOver > 0]].forEach(function (c) {
			if (c[0] === 'Login blocked' && !nLock) { return; }
			if (c[0] === 'Resellers' && !nRes) { return; }
			var d = el('div', 'bk-chip' + (c[2] ? ' bk-on' : ''));
			d.appendChild(txt('em', null, c[0]));
			d.appendChild(txt('b', null, String(c[1])));
			chips.appendChild(d);
		});
		var act = hero.querySelector('.cl-hero-act');
		function heroLink(a, label, cls, icon) {
			if (!a) { return; }
			var l = el('a', 'cl-btn ' + cls, svg(icon) + '<span></span>');
			l.querySelector('span').textContent = label;
			l.setAttribute('href', a.getAttribute('href'));
			act.appendChild(l);
		}
		heroLink(addCust, 'Add customer', 'cl-btn-hero', 'plus');
		heroLink(addRes, 'Add reseller', 'cl-btn-ghost', 'brief');
		if (allTab || listTab) {
			var sw = el('div', 'cl-switch');
			if (allTab && !data.all) {
				var a1 = el('a', null, svg('layers') + '<span>Show all clients, resellers\u2019 customers included</span>');
				a1.setAttribute('href', allTab.getAttribute('href'));
				sw.appendChild(a1);
			} else if (data.all && listTab) {
				var a2 = el('a', null, svg('users') + '<span>Back to my clients</span>');
				a2.setAttribute('href', listTab.getAttribute('href'));
				sw.appendChild(a2);
			}
			if (sw.firstChild) { hero.querySelector('.bk-hero-txt').appendChild(sw); }
		}
		sec.appendChild(hero);

		var view = 'normal';
		try {
			if (win.localStorage && win.localStorage.getItem('kloxo-cl-view') === 'quota') { view = 'quota'; }
		} catch (eView) {}
		sec.classList.add(view === 'quota' ? 'cl-view-quota' : 'cl-view-normal');

		var actbar = el('div', 'cl-actbar');
		function actBtn(label, icon, cls) {
			var b = el('button', 'cl-tool' + (cls ? ' ' + cls : ''), svg(icon) + '<span></span>');
			b.type = 'button';
			b.querySelector('span').textContent = label;
			b.setAttribute('data-kloxo-nobusy', '');
			actbar.appendChild(b);
			return b;
		}
		function anySelected() {
			var n = 0;
			Object.keys(rowsById).forEach(function (id) { if (rowsById[id].cb.checked) { n++; } });
			return n;
		}
		if (msgLink) {
			actBtn('Message', 'send').addEventListener('click', function () {
				if (!anySelected()) { win.alert('Select a client first.'); return; }
				msgLink.click();
			});
		}
		if (delLink) {
			actBtn('Delete', 'trash', 'cl-danger').addEventListener('click', function () {
				if (!anySelected()) { win.alert('Select a client first.'); return; }
				delLink.click();
			});
		}
		var bQuota = actBtn('Quota View', 'chart');
		var bNormal = actBtn('Normal View', 'list');
		actBtn('Refresh', 'refresh').addEventListener('click', function () {
			if (refreshLink) { refreshLink.click(); return; }
			win.location.reload();
		});
		sec.appendChild(actbar);

		/* ---------- toolbar ---------- */
		var shown = order.filter(function (id) { return byId[id]; });
		var cur = 'all', sortBy = 'recent';
		var tools = el('div', 'cl-tools');
		var slot = el('div', 'cl-slot');
		var bar = el('div', 'cl-bar');
		var seg = el('div', 'cl-seg');
		var segCnt = {};
		function segDefs() {
			var cs = shown.map(function (id) { return byId[id]; });
			segCnt = {
				all: cs.length,
				on: cs.filter(function (c) { return c.on && c.cp; }).length,
				lock: cs.filter(function (c) { return c.on && !c.cp; }).length,
				off: cs.filter(function (c) { return !c.on; }).length,
				near: cs.filter(function (c) { return worst(c) >= 90; }).length
			};
			var list = [['all', 'All', segCnt.all], ['on', 'Active', segCnt.on], ['off', 'Disabled', segCnt.off]];
			if (segCnt.lock) { list.push(['lock', 'Login blocked', segCnt.lock]); }
			if (nRes) {
				list.push(['res', 'Resellers', cs.filter(function (c) { return c.type !== 'customer'; }).length]);
				list.push(['cust', 'Customers', cs.filter(function (c) { return c.type === 'customer'; }).length]);
			}
			list.push(['near', 'Near limit', segCnt.near]);
			return list;
		}
		segDefs().forEach(function (f) {
			var b = el('button', 'cl-seg-b' + (f[0] === cur ? ' cl-seg-on' : ''));
			b.type = 'button';
			b.setAttribute('data-f', f[0]);
			b.appendChild(txt('span', null, f[1]));
			b.appendChild(txt('i', null, f[2]));
			seg.appendChild(b);
		});
		bar.appendChild(seg);
		var sel = el('select', 'cl-sort');
		sel.setAttribute('aria-label', 'Sort clients');
		[['recent', 'Newest first'], ['name', 'Name A\u2013Z'], ['domains', 'Most domains'], ['traffic', 'Most traffic'], ['disk', 'Most disk']].forEach(function (o) {
			var op = el('option');
			op.value = o[0];
			op.textContent = o[1];
			sel.appendChild(op);
		});
		bar.appendChild(sel);
		var sbox = el('label', 'cl-search', svg('search'));
		var sin = el('input');
		sin.type = 'search';
		sin.placeholder = 'Search clients';
		sin.title = searchInput ? 'Enter searches every client' : 'Search clients';
		sin.setAttribute('aria-label', 'Search clients');
		sbox.appendChild(sin);
		bar.appendChild(sbox);
		var advForm = content.querySelector('form[name="lpfform_rsearch"]');
		var advBtn = null, advPanel = null;
		if (advForm) {
			advBtn = el('button', 'cl-tool', svg('sliders') + '<span>Filters</span>');
			advBtn.type = 'button';
			advBtn.setAttribute('aria-expanded', 'false');
			advBtn.setAttribute('data-kloxo-nobusy', '');
			bar.appendChild(advBtn);
			advPanel = el('div', 'cl-adv');
			advPanel.hidden = true;
			advPanel.appendChild(advForm);
			advBtn.addEventListener('click', function () {
				advPanel.hidden = !advPanel.hidden;
				advBtn.setAttribute('aria-expanded', advPanel.hidden ? 'false' : 'true');
				advBtn.classList.toggle('cl-tool-on', !advPanel.hidden);
			});
		}
		if (shown.length || advForm) { slot.appendChild(bar); tools.appendChild(slot); }

		/* selection bar */
		var selbar = el('div', 'cl-selbar');
		selbar.hidden = true;
		var selN = txt('span', 'cl-sel-n', '');
		selbar.appendChild(selN);
		var ba = el('button', 'cl-tool', svg('check') + '<span>Select all</span>');
		ba.type = 'button';
		selbar.appendChild(ba);
		var bc = el('button', 'cl-tool', svg('x') + '<span>Clear</span>');
		bc.type = 'button';
		selbar.appendChild(bc);
		if (shown.length) { slot.appendChild(selbar); }
		if (advPanel) { tools.appendChild(advPanel); }
		if (tools.childNodes.length) { sec.appendChild(tools); }

		/* ---------- cards ---------- */
		var showClients = shown.some(function (id) { return byId[id].type !== 'customer'; });
		if (showClients) { sec.classList.add('cl-has-clients'); }
		if (data.all) { sec.classList.add('cl-all'); }
		var meterCols = ['Domains'];
		if (showClients) { meterCols.push('Clients'); }
		meterCols.push('Traffic', 'Disk', 'Mailboxes', 'Mail space', 'Databases');
		var rows = el('div', 'cl-rows');
		var cols = null;
		function fillCols() {
			if (!cols) { return; }
			cols.textContent = '';
			cols.appendChild(txt('span', 'cl-cols-id', 'Client'));
			if (view === 'quota') {
				var qh = el('span', 'cl-cols-ms');
				if (showClients) { qh.appendChild(txt('span', 'cl-col', 'Clients')); }
				qh.appendChild(txt('span', 'cl-col', 'Domains'));
				qh.appendChild(txt('span', 'cl-col', 'Traffic'));
				qh.appendChild(txt('span', 'cl-col', 'Disk'));
				qh.appendChild(txt('span', 'cl-col', 'Inodes'));
				qh.appendChild(txt('span', 'cl-col', 'MySQL'));
				qh.appendChild(txt('span', 'cl-col', 'Mailboxes'));
				qh.appendChild(txt('span', 'cl-col', 'Mail MB'));
				cols.appendChild(qh);
			} else {
				cols.appendChild(txt('span', 'cl-col cl-col-email', 'Email'));
				cols.appendChild(txt('span', 'cl-col cl-col-plan', 'Plan'));
				if (data.all) { cols.appendChild(txt('span', 'cl-col cl-col-parent', 'Parent')); }
				if (showClients) { cols.appendChild(txt('span', 'cl-col', 'Clients')); }
				cols.appendChild(txt('span', 'cl-col', 'Domains'));
				cols.appendChild(txt('span', 'cl-col cl-col-date', 'Date'));
				cols.appendChild(txt('span', 'cl-col', 'Traffic'));
			}
			var swHead = txt('span', 'cl-cols-sw', 'On');
			swHead.title = 'Account and panel login';
			cols.appendChild(swHead);
			cols.appendChild(el('span', 'cl-cols-acts'));
		}
		function setView(next) {
			view = next === 'quota' ? 'quota' : 'normal';
			sec.classList.toggle('cl-view-quota', view === 'quota');
			sec.classList.toggle('cl-view-normal', view !== 'quota');
			bQuota.classList.toggle('cl-tool-on', view === 'quota');
			bNormal.classList.toggle('cl-tool-on', view !== 'quota');
			try { if (win.localStorage) { win.localStorage.setItem('kloxo-cl-view', view); } } catch (eSet) {}
			fillCols();
		}
		bQuota.addEventListener('click', function () { setView('quota'); });
		bNormal.addEventListener('click', function () { setView('normal'); });
		if (shown.length) {
			cols = el('div', 'cl-cols');
			cols.setAttribute('aria-hidden', 'true');
			fillCols();
			rows.appendChild(cols);
		}
		setView(view);
		var grid = el('div', 'cl-grid');
		rows.appendChild(grid);
		sec.appendChild(rows);
		var empty = el('div', 'cl-empty');
		empty.hidden = true;
		sec.appendChild(empty);

		function qty(n, fmt) {
			var f = fmt || function (x) { return String(Math.round(x * 100) / 100).replace(/\.0+$/, ''); };
			return f(n || 0);
		}
		function quotaText(q, fmt) {
			var used = qty(q && q.used, fmt);
			if (!q || q.limit === null || q.limit === undefined) { return used; }
			var lim = qty(q.limit, fmt);
			var um = /^(.*)\s(TB|GB|MB)$/.exec(used);
			var lm = /^(.*)\s(TB|GB|MB)$/.exec(lim);
			if (um && lm && um[2] === lm[2]) { return um[1] + ' / ' + lm[1] + ' ' + um[2]; }
			return used + ' / ' + lim;
		}
		function meter(label, icon, q, fmt) {
			q = q || { used: 0, limit: null };
			var m = el('div', 'cl-m');
			var top = el('div', 'cl-m-top');
			top.appendChild(el('span', 'cl-m-k', svg(icon) + '<em></em>'));
			top.querySelector('em').textContent = label;
			var v = el('span', 'cl-m-v');
			v.textContent = quotaText(q, fmt);
			var full = label + ': ' + qty(q.used, fmt) + (q.limit === null || q.limit === undefined ? ' (unlimited)' : ' of ' + qty(q.limit, fmt));
			m.title = full;
			v.title = full;
			top.appendChild(v);
			m.appendChild(top);
			var bar = el('div', 'cl-m-bar');
			var fill = el('b');
			var p = pct(q);
			if (p === null) {
				m.classList.add('cl-m-open');
				bar.classList.add('cl-m-free');
				fill.style.width = '0%';
			} else {
				fill.style.width = Math.min(100, Math.max(p > 0 ? 3 : 0, p)) + '%';
				if (p >= 100) { m.classList.add('cl-m-bad'); }
				else if (p >= 90) { m.classList.add('cl-m-warn'); }
			}
			bar.appendChild(fill);
			m.appendChild(bar);
			return m;
		}
		function meterBlank(label, icon) {
			var m = el('div', 'cl-m cl-m-na');
			var top = el('div', 'cl-m-top');
			top.appendChild(el('span', 'cl-m-k', svg(icon) + '<em></em>'));
			top.querySelector('em').textContent = label;
			var v = el('span', 'cl-m-v');
			v.textContent = '\u2014';
			top.appendChild(v);
			m.appendChild(top);
			m.appendChild(el('div', 'cl-m-bar cl-m-free'));
			m.title = label + ': not used by this account';
			return m;
		}

		function switchBtn(label, on, link, confirmText, icon) {
			var b = el('button', 'cl-sw' + (on ? ' cl-sw-on' : ''), '<i></i>' + svg(icon));
			b.type = 'button';
			b.setAttribute('role', 'switch');
			b.setAttribute('aria-checked', on ? 'true' : 'false');
			b.title = label;
			b.appendChild(txt('span', null, label));
			if (!link) { b.disabled = true; return b; }
			b.addEventListener('click', function () {
				if (confirmText && on && !win.confirm(confirmText)) { return; }
				link.click();
			});
			return b;
		}

		var cardEls = [];
		var lastPick = null;
		function interactive(t) {
			return !!(t && t.closest && t.closest('a, button, input, select, textarea, label, [role="switch"]'));
		}
		function setChecked(cd, on) {
			cd._cb.checked = on;
			cd.classList.toggle('cl-checked', on);
			rowsById[cd._id].cb.checked = on;
		}
		function card(id) {
			var c = byId[id];
			var row = rowsById[id];
			var L = row.links;
			var t = TYPE[c.type] || [c.type || 'Client', 'user', 'cl-t-cust'];
			var w = worst(c);
			var el0 = el('article', 'cl-card' + (c.on ? '' : ' cl-off') + (c.on && !c.cp ? ' cl-lock' : '') + (w >= 100 ? ' cl-over' : (w >= 90 ? ' cl-near' : '')));
			el0.setAttribute('data-id', id);

			var head = el('div', 'cl-head');
			var lab = el('label', 'cl-sel');
			var cb = el('input');
			cb.type = 'checkbox';
			cb.setAttribute('aria-label', 'Select ' + id);
			lab.appendChild(cb);
			lab.appendChild(el('span', 'cl-tick', svg('check')));
			cb.addEventListener('change', function () { setChecked(el0, cb.checked); updateSel(); lastPick = el0; });
			head.appendChild(lab);
			var av = txt('span', 'cl-av', initials(id));
			av.style.setProperty('--av-h', String(hue(id)));
			head.appendChild(av);
			var who = el('div', 'cl-who');
			var nm;
			if (L.home) {
				nm = el('a', 'cl-name');
				nm.setAttribute('href', L.home.getAttribute('href'));
			} else { nm = el('span', 'cl-name'); }
			nm.textContent = id;
			var nameRow = el('div', 'cl-name-row');
			nameRow.appendChild(nm);
			if (c.domain) {
				var site = txt('span', 'cl-site', c.domain);
				site.title = 'Hosts ' + c.domain;
				nameRow.appendChild(site);
			}
			who.appendChild(nameRow);
			var state = !c.on ? 'Disabled' : (!c.cp ? 'Login blocked' : 'Active');
			var bits = [];
			if (c.realname && c.realname !== id) { bits.push(c.realname); }
			if (c.type && c.type !== 'customer') { bits.push(t[0]); }
			if (!bits.length) { bits.push(t[0]); }
			var fact = el('span', 'cl-facts' + (!c.on ? ' cl-facts-off' : (!c.cp ? ' cl-facts-lock' : '')));
			if (!(c.on && c.cp)) { fact.appendChild(txt('span', 'cl-flag', state)); }
			if (w >= 100) { fact.appendChild(txt('span', 'cl-flag cl-flag-bad', 'Over limit')); }
			else if (w >= 90) { fact.appendChild(txt('span', 'cl-flag cl-flag-warn', 'Near limit')); }
			fact.appendChild(txt('span', 'cl-facts-rest', bits.join(' \u00b7 ')));
			var tip = [state].concat(bits);
			if (c.email) { tip.push(c.email); }
			if (c.plan) { tip.push(c.plan); }
			if (c.parent) { tip.push('Parent ' + c.parent); }
			if (c.created) { tip.push(fmtDate(c.created)); }
			fact.title = tip.join(' \u00b7 ');
			who.appendChild(fact);
			el0.title = tip.join(' \u00b7 ');
			head.appendChild(who);
			el0.appendChild(head);

			function scanCell(cls, label, value) {
				var box = el('div', cls);
				box.appendChild(txt('span', 'cl-k', label));
				var v = txt('span', 'cl-v', value || '\u2014');
				if (!value) { v.classList.add('cl-dim'); }
				v.title = value || '';
				box.appendChild(v);
				return box;
			}
			el0.appendChild(scanCell('cl-email', 'Email', c.email || ''));
			el0.appendChild(scanCell('cl-plan', 'Plan', c.plan || ''));
			if (data.all) { el0.appendChild(scanCell('cl-parent', 'Parent', c.parent || '')); }

			function usedText(q, fmt) {
				return qty(q && q.used, fmt);
			}
			if (showClients) {
				el0.appendChild(scanCell('cl-n-clients', 'Clients', c.type === 'customer' ? '' : usedText(c.clients)));
			}
			el0.appendChild(scanCell('cl-n-domains', 'Domains', usedText(c.domains)));
			el0.appendChild(scanCell('cl-date', 'Date', c.created ? fmtDate(c.created) : ''));
			el0.appendChild(scanCell('cl-n-traffic', 'Traffic', usedText(c.traffic, fmtMb)));

			var ms = el('div', 'cl-ms');
			if (showClients) {
				if (c.type !== 'customer') { ms.appendChild(meter('Clients', 'users', c.clients)); }
				else { ms.appendChild(meterBlank('Clients', 'users')); }
			}
			ms.appendChild(meter('Domains', 'globe', c.domains));
			ms.appendChild(meter('Traffic', 'clock', c.traffic, fmtMb));
			ms.appendChild(meter('Disk', 'layers', c.disk, fmtMb));
			ms.appendChild(meter('Inodes', 'layers', c.inode));
			ms.appendChild(meter('MySQL', 'layers', c.mysql));
			var acc = (c.mails && c.mails.accounts) ? c.mails.accounts : { used: 0, limit: null };
			var sp = (c.mails && c.mails.space) ? c.mails.space : { used: 0, limit: null };
			ms.appendChild(meter('Mailboxes', 'mail', acc));
			ms.appendChild(meter('Mail space', 'mail', sp, fmtMb));
			el0.appendChild(ms);

			var foot = el('div', 'cl-foot');
			var sws = el('div', 'cl-sws');
			sws.appendChild(switchBtn('Account', c.on, L.toggle_status, 'Disable ' + id + '? Their sites stop being served.', 'power'));
			sws.appendChild(switchBtn('Panel login', c.cp, L.toggle_cpstatus, 'Block ' + id + ' from logging in to the panel?', 'shield'));
			foot.appendChild(sws);
			var acts = el('div', 'cl-acts');
			[['home', 'open', 'Open'], ['l_domain', 'globe', 'Domains'], ['information', 'info', 'Information'], ['password', 'key', 'Password'], ['limit', 'sliders', 'Limits'], ['l_ticket', 'lifebuoy', 'HelpDesk'], ['l_utmp', 'clock', 'Login history']].forEach(function (d) {
				var src = L[d[0]];
				if (!src) { return; }
				var a = el('a', 'cl-act', svg(d[1]));
				a.setAttribute('href', src.getAttribute('href'));
				a.title = d[2] + ' \u2014 ' + id;
				a.setAttribute('aria-label', d[2] + ' ' + id);
				acts.appendChild(a);
			});
			foot.appendChild(acts);
			el0.appendChild(foot);

			/* The whole row is the click target: a click on empty space toggles the selection,
			   Shift+click selects every visible row between this one and the last one picked.
			   Links, buttons, switches and fields keep doing their own job. */
			el0.addEventListener('mousedown', function (ev) {
				if (ev.shiftKey && !interactive(ev.target)) { ev.preventDefault(); }
			});
			el0.addEventListener('click', function (ev) {
				if (ev.defaultPrevented || ev.button !== 0 || interactive(ev.target)) { return; }
				var s = win.getSelection && win.getSelection();
				if (s && !s.isCollapsed && String(s).length > 0) { return; }
				var want = !cb.checked;
				if (ev.shiftKey && lastPick && lastPick !== el0 && !lastPick.hidden) {
					var vis = Array.prototype.filter.call(grid.children, function (n) { return n._cb && !n.hidden; });
					var a = vis.indexOf(lastPick), b = vis.indexOf(el0);
					if (a >= 0 && b >= 0) {
						vis.slice(Math.min(a, b), Math.max(a, b) + 1).forEach(function (n) { setChecked(n, lastPick._cb.checked); });
						updateSel();
						return;
					}
				}
				setChecked(el0, want);
				lastPick = el0;
				updateSel();
			});

			el0._id = id;
			el0._cb = cb;
			el0._hay = [id, c.realname, c.domain, c.owner, c.parent, c.email, c.plan, c.type].join(' ').toLowerCase();
			return el0;
		}
		shown.forEach(function (id) { var cd = card(id); cardEls.push(cd); grid.appendChild(cd); });
		var maxActs = 1;
		cardEls.forEach(function (cd) { maxActs = Math.max(maxActs, cd.querySelectorAll('.cl-act').length); });
		rows.style.setProperty('--cl-acts', (maxActs * 24 + 8) + 'px');

		function visible(cd) {
			var c = byId[cd._id];
			if (cur === 'on' && !(c.on && c.cp)) { return false; }
			if (cur === 'lock' && !(c.on && !c.cp)) { return false; }
			if (cur === 'off' && c.on) { return false; }
			if (cur === 'res' && c.type === 'customer') { return false; }
			if (cur === 'cust' && c.type !== 'customer') { return false; }
			if (cur === 'near' && worst(c) < 90) { return false; }
			var q = sin.value.trim().toLowerCase();
			return !q || cd._hay.indexOf(q) >= 0;
		}
		function keyOf(id) {
			var c = byId[id];
			if (sortBy === 'name') { return id.toLowerCase(); }
			if (sortBy === 'domains') { return -c.domains.used; }
			if (sortBy === 'traffic') { return -c.traffic.used; }
			if (sortBy === 'disk') { return -c.disk.used; }
			return -c.created;
		}
		function apply() {
			var sorted = cardEls.slice().sort(function (a, b) {
				var x = keyOf(a._id), y = keyOf(b._id);
				return x < y ? -1 : (x > y ? 1 : 0);
			});
			var n = 0;
			sorted.forEach(function (cd) { grid.appendChild(cd); var v = visible(cd); cd.hidden = !v; if (v) { n++; } });
			empty.hidden = n !== 0 || !shown.length;
			if (!empty.hidden) {
				empty.textContent = '';
				empty.appendChild(el('div', 'cl-empty-ico', svg('search')));
				empty.appendChild(txt('h3', null, 'No client matches'));
				empty.appendChild(txt('p', null, 'Try another filter, or press Enter in the search box to search every page.'));
			}
		}
		seg.addEventListener('click', function (ev) {
			var b = ev.target.closest ? ev.target.closest('.cl-seg-b') : null;
			if (!b) { return; }
			cur = b.getAttribute('data-f');
			Array.prototype.forEach.call(seg.children, function (x) { x.classList.toggle('cl-seg-on', x === b); });
			apply();
		});
		sel.addEventListener('change', function () { sortBy = sel.value; apply(); });
		sin.addEventListener('input', apply);
		sin.addEventListener('keydown', function (ev) {
			if (ev.key === 'Enter' && searchForm && searchInput) {
				ev.preventDefault();
				searchInput.value = sin.value;
				if (searchForm.requestSubmit) { searchForm.requestSubmit(); } else { searchForm.submit(); }
			}
		});

		function updateSel() {
			var n = cardEls.filter(function (cd) { return cd._cb.checked; }).length;
			selbar.hidden = n === 0;
			sec.classList.toggle('cl-picking', n > 0);
			selN.textContent = plural(n, 'client', 'clients') + ' selected';
		}
		bc.addEventListener('click', function () {
			cardEls.forEach(function (cd) { setChecked(cd, false); });
			lastPick = null;
			updateSel();
		});
		ba.addEventListener('click', function () {
			cardEls.forEach(function (cd) { if (!cd.hidden) { setChecked(cd, true); } });
			updateSel();
		});

		/* ---------- empty list / paging ---------- */
		if (!shown.length) {
			var e0 = el('div', 'cl-empty');
			e0.appendChild(el('div', 'cl-empty-ico', svg('users')));
			e0.appendChild(txt('h3', null, 'No clients to show'));
			e0.appendChild(txt('p', null, 'Add a customer to give someone their own space, or a reseller to let them host customers of their own.'));
			sec.appendChild(e0);
		}
		if (total > shown.length) {
			sec.appendChild(txt('p', 'cl-note', 'Showing ' + shown.length + ' of ' + total + ' clients on this page. Use the pager to see the rest.'));
		}
		var pagerTbl = null;
		Array.prototype.forEach.call(content.querySelectorAll('form[name^="perpage_"]'), function (f) { if (!pagerTbl) { pagerTbl = f.closest('table'); } });
		if (pagerTbl) {
			var pager = el('div', 'cl-pager');
			pager.appendChild(pagerTbl);
			sec.appendChild(pager);
		}

		/* ---------- mount: legacy page parts are hidden, not removed ---------- */
		var tbl = content.querySelector(':scope > table.tbl_content_content');
		var host = tbl ? (tbl.querySelector('td.td_top_align') || tbl) : content;
		host.insertBefore(sec, host.firstChild);
		hideSiblings(host, [sec]);
		if (tabs) { tabs.classList.add('cl-hide'); }
		content.classList.add('at-cl');
		doc.documentElement.classList.add('at-clk');
		apply();
		win.AtlasClients.ready = true;
	}

	function run() {
		if (!doc.body || !doc.body.classList.contains('atlas')) { return; }
		try { build(); } catch (e) { doc.documentElement.setAttribute('data-at-error-cl', String(e && e.message)); }
		var wait = doc.querySelector('.cl-wait');
		if (wait && wait.parentNode) { wait.parentNode.removeChild(wait); }
		doc.documentElement.classList.add('at-clk');
	}
	if (doc.readyState === 'loading') { doc.addEventListener('DOMContentLoaded', function () { win.setTimeout(run, 0); }); }
	else { win.setTimeout(run, 0); }
})();
