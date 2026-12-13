/*
 * Atlas "Messages" pages: inbox, composer and reader.
 *
 * Rebuilds the legacy Messages list (a.k.a. smessage) as an inbox of cards, restyles the
 * Add Message form as a composer with a recipient chip picker, and turns a message's show
 * page into a reader with read receipts. It never replaces the legacy elements: the old table,
 * toolbar, pager and forms stay in the DOM (hidden or moved) and are what actually post, so
 * Delete, Refresh, search, paging and the CSRF-protected Add form keep working, and if anything
 * here throws the legacy page is left exactly as it was.
 *
 * Data for the inbox comes from <script type="application/json" id="kloxo-inbox-data"> printed
 * by Smessage::printListExtra (plain data, JSON_HEX_* encoded). Everything is inserted with
 * textContent / DOM nodes; no server text is ever written as HTML.
 *
 * Copyright (C) 2026 Kloxo CP contributors. GNU Affero General Public License v3 or later.
 */
(function () {
	'use strict';
	var win = window, doc = document;
	if (win.AtlasMessages) { return; }
	win.AtlasMessages = { version: 1 };

	function el(tag, cls, html) {
		var n = doc.createElement(tag);
		if (cls) { n.className = cls; }
		if (html != null) { n.innerHTML = html; }   // only ever static markup from this file
		return n;
	}
	function txt(tag, cls, text) {
		var n = el(tag, cls);
		n.textContent = text == null ? '' : String(text);
		return n;
	}
	function clean(s) { return String(s == null ? '' : s).replace(/\s+/g, ' ').trim(); }

	var IC = {
		mail: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
		send: '<path d="M22 2 11 13"/><path d="M22 2l-7 20-4-9-9-4z"/>',
		search: '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>',
		trash: '<path d="M3 6h18M8 6V4h8v2"/><path d="M6 6l1 14h10l1-14"/>',
		plus: '<path d="M12 5v14M5 12h14"/>',
		refresh: '<path d="M20 12a8 8 0 1 1-2.3-5.7M20 4v4h-4"/>',
		inbox: '<path d="M3 13l3-8h12l3 8v6H3z"/><path d="M3 13h5l1 3h6l1-3h5"/>',
		check: '<path d="m5 12 4 4 10-10"/>',
		checks: '<path d="m2 12 4 4 9-9M11 15l1 1 9-9"/>',
		left: '<path d="M15 6l-6 6 6 6"/>',
		right: '<path d="M9 6l6 6-6 6"/>',
		back: '<path d="M10 6l-6 6 6 6M4 12h16"/>',
		edit: '<path d="M4 20h4L19 9l-4-4L4 16z"/>',
		users: '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.5-4 3-6 6.5-6s6 2 6.5 6"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M18 14c2.2.6 3.5 2.5 3.8 6"/>',
		x: '<path d="M6 6l12 12M18 6 6 18"/>'
	};
	function svg(name, cls) {
		return '<svg class="' + (cls || 'ms-ic') + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + IC[name] + '</svg>';
	}

	/* --------------------------------------------------------------- helpers */
	function hue(t) { var h = 0, i; t = String(t); for (i = 0; i < t.length; i++) { h = (h * 31 + t.charCodeAt(i)) % 360; } return h; }
	function initials(t) {
		var w = clean(t).split(/[\s._-]+/).filter(Boolean);
		if (!w.length) { return '?'; }
		return (w.length > 1 ? w[0].charAt(0) + w[1].charAt(0) : w[0].slice(0, 2)).toUpperCase();
	}
	function avatar(name, cls) {
		var a = el('span', 'ms-av' + (cls ? ' ' + cls : ''));
		a.textContent = initials(name);
		a.style.setProperty('--av-h', String(hue(name)));
		a.setAttribute('aria-hidden', 'true');
		return a;
	}
	function ago(ts, now) {
		var d = Math.max(0, (now || Math.floor(Date.now() / 1000)) - ts);
		if (d < 60) { return 'just now'; }
		if (d < 3600) { return Math.floor(d / 60) + ' min ago'; }
		if (d < 86400) { var h = Math.floor(d / 3600); return h + (h === 1 ? ' hour ago' : ' hours ago'); }
		if (d < 86400 * 30) { var dd = Math.floor(d / 86400); return dd + (dd === 1 ? ' day ago' : ' days ago'); }
		if (d < 86400 * 365) { var mm = Math.floor(d / (86400 * 30)); return mm + (mm === 1 ? ' month ago' : ' months ago'); }
		var yy = Math.floor(d / (86400 * 365)); return yy + (yy === 1 ? ' year ago' : ' years ago');
	}
	function bucket(ts, now) {
		var d = Math.max(0, now - ts);
		if (d < 86400) { return 'Today'; }
		if (d < 86400 * 2) { return 'Yesterday'; }
		if (d < 86400 * 7) { return 'This week'; }
		if (d < 86400 * 31) { return 'This month'; }
		return 'Earlier';
	}
	function who(name) { return name === 'localhost' ? 'Vahanak' : name; }
	function joinNames(list) {
		list = list.map(who);
		if (list.length <= 2) { return list.join(', '); }
		return list.slice(0, 2).join(', ') + ' +' + (list.length - 2);
	}
	function toastMsg(text) {
		if (win.KloxoToast && win.KloxoToast.show) { try { win.KloxoToast.show(text, 'error'); return; } catch (e) { /* fall through */ } }
		if (win.KloxoDialog && win.KloxoDialog.alert) { try { win.KloxoDialog.alert(text); } catch (e) { /* ignore */ } }
	}

	/* ====================================================================== INBOX */
	function buildInbox() {
		var dataEl = doc.getElementById('kloxo-inbox-data');
		if (!dataEl) { return; }
		var content = doc.querySelector('.div_content');
		if (!content || content.querySelector('.ms')) { return; }
		var data;
		try { data = JSON.parse(dataEl.textContent); } catch (e) { return; }
		var byId = {};
		(data.items || []).forEach(function (m) { byId[m.id] = m; });

		/* legacy pieces (found by content, not by position) */
		var table = null;
		Array.prototype.forEach.call(content.querySelectorAll('input[type="checkbox"][id^="ckbox"]'), function (c) { if (!table) { table = c.closest('.div_standard'); } });
		var blocks = Array.prototype.slice.call(content.querySelectorAll('.div_showhide'));
		var titleBlock = blocks.filter(function (b) { return b.querySelector('fieldset'); })[0] || null;
		var toolBlock = blocks.filter(function (b) { return b.querySelector('form[name="formsmessage_delete"]'); })[0] || null;
		var delLink = toolBlock ? toolBlock.querySelector('form[name="formsmessage_delete"] a.button') : null;
		var refLink = toolBlock ? toolBlock.querySelector('form[name="form_refresh"] a.button') : null;
		var searchInput = toolBlock ? toolBlock.querySelector('input[name$="[searchstring]"]') : null;
		var searchForm = searchInput ? searchInput.form : null;
		var toggleWrap = content.querySelector('.kloxo-addtoggle');
		var addWrap = content.querySelector('.kloxo-addform-wrap');
		var toggleBtn = toggleWrap ? toggleWrap.querySelector('.kloxo-addtoggle-btn') : null;

		/* rows the legacy list printed on this page, joined with the data island */
		var rows = [];
		if (table) {
			Array.prototype.forEach.call(table.querySelectorAll('tr[id^="tr"]'), function (tr) {
				var cb = tr.querySelector('input[type="checkbox"]');
				var a = tr.querySelector('a.insidelist[href]');
				if (!cb || !a) { return; }
				var id = cb.value;
				var abs = '';
				Array.prototype.forEach.call(tr.querySelectorAll('td'), function (td) {
					var t = clean(td.textContent);
					if (/^\d{4}\/\d{2}\/\d{2} \d{2}:\d{2}:\d{2}$/.test(t)) { abs = t; }
				});
				var m = byId[id];
				if (!m) {
					var cells = Array.prototype.map.call(tr.querySelectorAll('td'), function (td) { return clean(td.textContent); });
					m = { id: id, subject: clean(a.textContent) === id ? 'Message ' + id : clean(a.textContent), snippet: '', from: '', mine: false, to: [], ts: 0, unread: false, read: 0, _cells: cells };
				}
				rows.push({ m: m, cb: cb, href: a.getAttribute('href'), abs: abs, tr: tr });
			});
		}

		rows = rows.map(function (r, i) { r.i = i; return r; }).sort(function (a, b) { return (b.m.ts - a.m.ts) || (a.i - b.i); });

		var me = data.me || '';
		var total = rows.length;
		var all = data.items || [];
		var unreadN = all.filter(function (m) { return m.unread; }).length;
		var sentN = all.filter(function (m) { return m.mine; }).length;
		var recvN = all.length - sentN;

		var sec = el('section', 'ms');
		/* hero */
		var hero = el('div', 'bk-hero ms-hero',
			'<div class="bk-hero-top"><div class="bk-hero-badge">' + svg('mail', 'bk-ic') + '</div>' +
			'<div class="bk-hero-txt"><h2>Messages</h2><p></p></div><div class="ms-hero-act"></div></div><div class="bk-chips"></div>');
		hero.querySelector('p').textContent = addWrap
			? 'Announcements and notes between you and your clients. Compose one, see who has read it.'
			: 'Messages sent to you by your hosting provider.';
		var chips = hero.querySelector('.bk-chips');
		function chip(label, value, on) {
			var c = el('div', 'bk-chip' + (on ? ' bk-on' : ''));
			c.appendChild(txt('em', null, label));
			c.appendChild(txt('b', null, value));
			chips.appendChild(c);
		}
		chip('Total', String(all.length), false);
		chip('Unread', String(unreadN), unreadN > 0);
		chip('Sent', String(sentN), false);
		chip('Received', String(recvN), false);
		var act = hero.querySelector('.ms-hero-act');
		var newBtn = null;
		if (addWrap && toggleBtn) {
			newBtn = el('button', 'ms-new', svg('plus') + '<span>New message</span>');
			newBtn.type = 'button';
			newBtn.setAttribute('data-kloxo-nobusy', '');
			newBtn.setAttribute('aria-expanded', 'false');
			act.appendChild(newBtn);
		}
		sec.appendChild(hero);

		/* composer slot: the legacy add form is moved here, under the hero */
		if (addWrap) {
			sec.appendChild(addWrap);
			addWrap.classList.add('ms-compose-wrap');
			if (toggleWrap) { toggleWrap.classList.add('ms-hide'); }
			try { buildComposer(addWrap, me); } catch (e) { doc.documentElement.setAttribute('data-at-error-msc', String(e && e.message)); }
			newBtn.addEventListener('click', function () {
				var open = addWrap.hidden;
				addWrap.hidden = !open;
				newBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
				newBtn.classList.toggle('ms-new-on', open);
				newBtn.querySelector('span').textContent = open ? 'Close' : 'New message';
				if (open) {
					var s = addWrap.querySelector('input[name$="_subject"]');
					if (addWrap.scrollIntoView) { addWrap.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); }
					win.setTimeout(function () { var first = addWrap.querySelector('.ms-chip, input[name$="_subject"]'); if (s && addWrap.querySelector('.ms-chip.ms-on')) { s.focus(); } else if (first) { first.focus(); } }, 120);
				}
			});
		}

		/* toolbar */
		var bar = el('div', 'ms-bar');
		var seg = el('div', 'ms-seg');
		seg.setAttribute('role', 'tablist');
		var filters = [['all', 'All', all.length], ['unread', 'Unread', unreadN], ['recv', 'Received', recvN], ['sent', 'Sent', sentN]];
		var cur = 'all';
		filters.forEach(function (f) {
			var b = el('button', 'ms-seg-b' + (f[0] === 'all' ? ' ms-seg-on' : ''));
			b.type = 'button';
			b.setAttribute('data-f', f[0]);
			b.appendChild(txt('span', null, f[1]));
			b.appendChild(txt('i', null, f[2]));
			seg.appendChild(b);
		});
		bar.appendChild(seg);
		var sbox = el('label', 'ms-search', svg('search'));
		var sin = el('input');
		sin.type = 'search';
		sin.placeholder = 'Search messages';
		sin.setAttribute('aria-label', 'Search messages');
		sin.autocomplete = 'off';
		sbox.appendChild(sin);
		bar.appendChild(sbox);
		var tools = el('div', 'ms-tools');
		if (refLink) {
			var rb = el('button', 'ms-tool', svg('refresh') + '<span>Refresh</span>');
			rb.type = 'button';
			rb.addEventListener('click', function () { refLink.click(); });
			tools.appendChild(rb);
		}
		bar.appendChild(tools);
		sec.appendChild(bar);

		/* selection bar (only when something is ticked) */
		var selbar = el('div', 'ms-selbar');
		selbar.hidden = true;
		var selTxt = el('span', 'ms-sel-n');
		var selAll = el('button', 'ms-tool', '<span>Select all</span>');
		selAll.type = 'button';
		var selNone = el('button', 'ms-tool', svg('x') + '<span>Clear</span>');
		selNone.type = 'button';
		var selDel = el('button', 'ms-tool ms-danger', svg('trash') + '<span>Delete</span>');
		selDel.type = 'button';
		selbar.appendChild(selTxt);
		selbar.appendChild(selAll);
		selbar.appendChild(selNone);
		selbar.appendChild(selDel);
		sec.appendChild(selbar);

		/* list */
		var list = el('div', 'ms-list');
		list.setAttribute('role', 'list');
		var now = Math.floor(Date.now() / 1000);
		var items = [];
		var lastBucket = '';
		rows.forEach(function (r) {
			var m = r.m;
			var b = m.ts ? bucket(m.ts, now) : '';
			if (b && b !== lastBucket) {
				var gh = txt('div', 'ms-group', b);
				gh.setAttribute('data-group', b);
				list.appendChild(gh);
				lastBucket = b;
			}
			var li = el('div', 'ms-item' + (m.unread ? ' ms-unread' : '') + (m.mine ? ' ms-sent' : ' ms-recv'));
			li.setAttribute('role', 'listitem');
			li.setAttribute('data-id', m.id);
			li.setAttribute('data-group', b);

			var sel = el('label', 'ms-sel');
			var cb = el('input');
			cb.type = 'checkbox';
			cb.setAttribute('aria-label', 'Select message ' + m.id);
			sel.appendChild(cb);
			sel.appendChild(el('span', 'ms-tick', svg('check')));
			li.appendChild(sel);

			var link = el('a', 'ms-main');
			link.href = r.href;
			var av = el('span', 'ms-avs');
			if (m.mine && m.to.length) {
				m.to.slice(0, 3).forEach(function (n, i) { var a = avatar(n); a.style.zIndex = String(5 - i); av.appendChild(a); });
				if (m.to.length > 3) { av.appendChild(txt('span', 'ms-av ms-av-more', '+' + (m.to.length - 3))); }
			} else {
				av.appendChild(avatar(who(m.from || '?')));
			}
			link.appendChild(av);
			var body = el('span', 'ms-body');
			var top = el('span', 'ms-top');
			top.appendChild(txt('b', 'ms-from', m.mine ? 'To ' + (m.to.length ? joinNames(m.to) : '—') : who(m.from || 'Unknown')));
			if (m.unread) { top.appendChild(txt('span', 'ms-new-pill', 'New')); }
			var tm = txt('time', 'ms-time', m.ts ? ago(m.ts, now) : (r.abs || ''));
			if (r.abs) { tm.title = r.abs; }
			top.appendChild(tm);
			body.appendChild(top);
			body.appendChild(txt('span', 'ms-subj', m.subject || '(no subject)'));
			if (m.snippet) { body.appendChild(txt('span', 'ms-snip', m.snippet)); }
			var meta = el('span', 'ms-meta');
			meta.appendChild(txt('span', 'ms-pill ' + (m.mine ? 'ms-pill-sent' : 'ms-pill-recv'), m.mine ? 'Sent' : 'Received'));
			if (m.mine && m.to.length) {
				var full = m.read >= m.to.length;
				var rd = el('span', 'ms-read' + (full ? ' ms-read-all' : (m.read ? ' ms-read-some' : '')), svg(full ? 'checks' : 'check'));
				rd.appendChild(txt('span', null, m.read + ' of ' + m.to.length + ' read'));
				meta.appendChild(rd);
			}
			if (!m.mine && m.from && m.from !== me) { meta.appendChild(txt('span', 'ms-by', 'from ' + who(m.from))); }
			meta.appendChild(txt('span', 'ms-id', '#' + m.id));
			body.appendChild(meta);
			link.appendChild(body);
			li.appendChild(link);
			list.appendChild(li);

			var rec = { li: li, cb: cb, m: m, r: r, hay: (m.subject + ' ' + m.snippet + ' ' + m.from + ' ' + m.to.join(' ')).toLowerCase() };
			items.push(rec);
			cb.addEventListener('change', function () {
				r.cb.checked = cb.checked;
				li.classList.toggle('ms-checked', cb.checked);
				syncSel();
			});
		});

		var empty = el('div', 'ms-empty');
		empty.hidden = true;
		sec.appendChild(list);
		sec.appendChild(empty);

		function visible() { return items.filter(function (i) { return !i.li.hidden; }); }
		function selected() { return items.filter(function (i) { return i.cb.checked; }); }
		function syncSel() {
			var n = selected().length;
			selbar.hidden = n === 0;
			selTxt.textContent = n + (n === 1 ? ' message selected' : ' messages selected');
		}
		function showEmpty(kind) {
			empty.innerHTML = '';
			var ic = el('div', 'ms-empty-ic', svg(kind === 'none' ? 'mail' : 'inbox'));
			empty.appendChild(ic);
			if (kind === 'none') {
				empty.appendChild(txt('h3', null, 'No messages yet'));
				empty.appendChild(txt('p', null, addWrap ? 'Write your first message and it lands in your clients\u2019 inbox.' : 'Nothing has been sent to you yet.'));
				if (newBtn) {
					var again = el('button', 'ms-new', svg('plus') + '<span>New message</span>');
					again.type = 'button';
					again.addEventListener('click', function () { newBtn.click(); });
					empty.appendChild(again);
				}
			} else {
				empty.appendChild(txt('h3', null, 'Nothing matches'));
				empty.appendChild(txt('p', null, 'Try another filter or a different search.'));
			}
			empty.hidden = false;
		}
		function apply() {
			var q = clean(sin.value).toLowerCase();
			var shown = 0;
			items.forEach(function (i) {
				var ok = true;
				if (cur === 'unread') { ok = i.m.unread; }
				else if (cur === 'recv') { ok = !i.m.mine; }
				else if (cur === 'sent') { ok = i.m.mine; }
				if (ok && q) { ok = i.hay.indexOf(q) >= 0; }
				i.li.hidden = !ok;
				if (ok) { shown++; }
			});
			Array.prototype.forEach.call(list.querySelectorAll('.ms-group'), function (g) {
				var g2 = g.getAttribute('data-group');
				g.hidden = !items.some(function (i) { return !i.li.hidden && i.li.getAttribute('data-group') === g2; });
			});
			if (!items.length) { showEmpty('none'); } else if (!shown) { showEmpty('filter'); } else { empty.hidden = true; }
		}
		seg.addEventListener('click', function (ev) {
			var b = ev.target.closest ? ev.target.closest('.ms-seg-b') : null;
			if (!b) { return; }
			cur = b.getAttribute('data-f');
			Array.prototype.forEach.call(seg.children, function (x) { x.classList.toggle('ms-seg-on', x === b); });
			apply();
		});
		sin.addEventListener('input', apply);
		sin.addEventListener('keydown', function (ev) {
			if (ev.key === 'Enter' && searchInput && searchForm) {
				ev.preventDefault();
				searchInput.value = sin.value;
				searchForm.submit();
			}
		});
		selAll.addEventListener('click', function () {
			visible().forEach(function (i) { i.cb.checked = true; i.r.cb.checked = true; i.li.classList.add('ms-checked'); });
			syncSel();
		});
		selNone.addEventListener('click', function () {
			items.forEach(function (i) { i.cb.checked = false; i.r.cb.checked = false; i.li.classList.remove('ms-checked'); });
			syncSel();
		});
		selDel.addEventListener('click', function () {
			if (!selected().length) { return; }
			if (delLink) { delLink.click(); }   // legacy Delete: reads the ticked legacy checkboxes, asks to confirm
		});
		if (searchInput && searchInput.value) { sin.value = searchInput.value; }
		apply();

		/* the legacy pager (only printed when there is more than one page) stays usable below the list */
		var pageTxt = content.querySelector('span.pagetext');
		var pagerTbl = pageTxt ? pageTxt.closest('table') : null;
		if (pagerTbl) {
			var pager = el('div', 'ms-pager');
			pager.appendChild(pagerTbl);
			sec.appendChild(pager);
		}

		/* hide the legacy list chrome, keep it in the DOM */
		[titleBlock, toolBlock, table].forEach(function (n) { if (n) { n.classList.add('ms-hide'); } });
		var anchor = titleBlock || toolBlock || table;
		var host = anchor ? anchor.parentNode : content;
		host.insertBefore(sec, anchor || host.firstChild);
		content.classList.add('at-msgs');
		doc.documentElement.classList.add('at-ms');
	}

	/* =================================================================== COMPOSER */
	function buildComposer(wrap, me) {
		var form = wrap.querySelector('form');
		if (!form || form.getAttribute('data-ms')) { return; }
		var left = form.querySelector('select[id^="ts_frm_smessage_c_text_sent_to_cmlist"][id$="1"]');
		var right = form.querySelector('select[id^="ts_frm_smessage_c_text_sent_to_cmlist"][id$="2"]');
		var hid = form.querySelector('input[type="hidden"][name="frm_smessage_c_text_sent_to_cmlist"]');
		var subj = form.querySelector('input[name="frm_smessage_c_subject"]');
		var area = form.querySelector('textarea[name="frm_smessage_c_text_description"]');
		var submit = form.querySelector('input[type="submit"]');
		if (!left || !right || !hid || !subj || !area || !submit) { return; }
		form.setAttribute('data-ms', '1');
		form.classList.add('ms-form');

		var rows = Array.prototype.slice.call(form.querySelectorAll('div[align="left"][style*="padding:10px"]'));
		var rowOf = function (node) { return node ? node.closest('div[align="left"][style*="padding:10px"]') : null; };
		var rTo = rowOf(left), rSubj = rowOf(subj), rBody = rowOf(area);
		var sw = form.querySelector('input.kloxo-switch');
		var rMail = rowOf(sw);
		rows.forEach(function (r) { if (r !== rTo && r !== rSubj && r !== rBody && r !== rMail) { r.classList.add('ms-hide'); } });   // Created By etc.
		wrap.classList.add('ms-composer');

		/* card header */
		var head = el('div', 'ms-c-head');
		head.appendChild(avatar(me || 'admin'));
		var ht = el('div', 'ms-c-ht');
		ht.appendChild(txt('b', null, 'New message'));
		ht.appendChild(txt('span', null, 'From ' + (me || 'you')));
		head.appendChild(ht);
		var host = rTo ? rTo.parentNode : form;
		host.insertBefore(head, rTo || host.firstChild);

		/* recipients as chips */
		var chipsBox = el('div', 'ms-chips');
		var toLabel = el('div', 'ms-c-label');
		toLabel.appendChild(txt('span', null, 'To'));
		var count = txt('em', null, 'Nobody yet');
		toLabel.appendChild(count);
		var filter = el('input', 'ms-c-filter');
		filter.type = 'search';
		filter.placeholder = 'Find a client';
		filter.autocomplete = 'off';
		var opts = Array.prototype.map.call(left.options, function (o) { return { v: o.value, t: o.text }; });
		var chipEls = [];
		var everyone = null;
		opts.forEach(function (o) {
			var isAll = o.v === '--all-children--';
			var label = isAll ? 'Everyone' : o.t.replace(/\s*\([^)]*\)\s*$/, '');
			var c = el('button', 'ms-chip' + (isAll ? ' ms-chip-all' : ''));
			c.type = 'button';
			c.setAttribute('aria-pressed', 'false');
			c.setAttribute('data-v', o.v);
			if (isAll) { c.insertAdjacentHTML('beforeend', svg('users')); } else { c.appendChild(avatar(label, 'ms-av-sm')); }
			c.appendChild(txt('span', null, label));
			c.insertAdjacentHTML('beforeend', '<i class="ms-chip-x">' + svg('check') + '</i>');
			chipsBox.appendChild(c);
			chipEls.push({ c: c, v: o.v, label: label, all: isAll });
			if (isAll) { everyone = c; }
		});
		function writeBack() {
			// Rebuild the legacy "Selected" list and the hidden value the server reads.
			while (right.options.length) { right.remove(0); }
			chipEls.forEach(function (x) {
				if (x.c.classList.contains('ms-on')) { right.options[right.options.length] = new Option(x.v, x.v); }
			});
			if (typeof win.createFormVariable === 'function') { win.createFormVariable(form.id || form.name, hid.id, right); }
			else { hid.value = Array.prototype.map.call(right.options, function (o) { return o.value; }).join(','); }
			var n = chipEls.filter(function (x) { return x.c.classList.contains('ms-on'); });
			if (!n.length) { count.textContent = 'Nobody yet'; }
			else if (n[0].all) { count.textContent = 'All clients'; }
			else { count.textContent = n.length + (n.length === 1 ? ' client' : ' clients'); }
			toLabel.classList.toggle('ms-bad', false);
		}
		chipsBox.addEventListener('click', function (ev) {
			var c = ev.target.closest ? ev.target.closest('.ms-chip') : null;
			if (!c) { return; }
			var on = !c.classList.contains('ms-on');
			if (c === everyone && on) { chipEls.forEach(function (x) { x.c.classList.remove('ms-on'); x.c.setAttribute('aria-pressed', 'false'); }); }
			else if (on && everyone) { everyone.classList.remove('ms-on'); everyone.setAttribute('aria-pressed', 'false'); }
			c.classList.toggle('ms-on', on);
			c.setAttribute('aria-pressed', on ? 'true' : 'false');
			writeBack();
		});
		filter.addEventListener('input', function () {
			var q = clean(filter.value).toLowerCase();
			chipEls.forEach(function (x) { x.c.hidden = !!q && !x.all && x.label.toLowerCase().indexOf(q) < 0; });
		});
		var toWrap = el('div', 'ms-c-to');
		toWrap.appendChild(toLabel);
		if (opts.length > 9) { toWrap.appendChild(filter); }
		toWrap.appendChild(chipsBox);
		if (rTo) {
			Array.prototype.forEach.call(rTo.children, function (ch) { ch.classList.add('ms-hide'); });
			rTo.classList.add('ms-c-row');
			rTo.appendChild(toWrap);
			// the first text node ("Send To") would still print
			Array.prototype.forEach.call(rTo.childNodes, function (n) { if (n.nodeType === 3) { n.nodeValue = ''; } });
		}
		if (opts.length <= 1) {
			chipsBox.appendChild(txt('p', 'ms-none', 'You have no clients to write to yet.'));
		}

		/* subject / body */
		subj.placeholder = 'Subject';
		subj.setAttribute('maxlength', '255');
		subj.removeAttribute('style');
		subj.classList.add('ms-c-subject');
		area.removeAttribute('style');
		area.removeAttribute('cols');
		area.setAttribute('rows', '9');
		area.placeholder = 'Write your message\u2026';
		area.classList.add('ms-c-body');
		[rSubj, rBody].forEach(function (r) {
			if (!r) { return; }
			Array.prototype.forEach.call(r.childNodes, function (n) { if (n.nodeType === 3) { n.nodeValue = ''; } });
			Array.prototype.forEach.call(r.querySelectorAll('br, sup, style'), function (n) { n.parentNode.removeChild(n); });
			r.classList.add('ms-c-row');
		});
		var counter = txt('span', 'ms-c-count', '0 characters');
		area.addEventListener('input', function () { counter.textContent = area.value.length + ' characters'; });

		/* footer: email toggle + send */
		var foot = el('div', 'ms-c-foot');
		if (rMail) {
			rMail.classList.remove('ms-hide');
			rMail.classList.add('ms-c-mail');
			var lab = rMail.querySelector('label');
			if (lab) {
				Array.prototype.forEach.call(lab.querySelectorAll('span'), function (s) { if (/send mail/i.test(s.textContent)) { s.textContent = 'Also send by email'; } });
			}
			foot.appendChild(rMail);
		}
		foot.appendChild(counter);
		var send = el('button', 'ms-send', svg('send') + '<span>Send message</span>');
		send.type = 'button';
		foot.appendChild(send);
		var subRow = submit.closest('div[align="left"]');
		if (subRow) { subRow.classList.add('ms-hide'); }
		(rBody ? rBody.parentNode : form).appendChild(foot);

		function submitNow() {
			if (!chipEls.some(function (x) { return x.c.classList.contains('ms-on'); })) {
				toLabel.classList.add('ms-bad');
				toastMsg('Choose at least one recipient.');
				if (chipEls[0]) { chipEls[0].c.focus(); }
				return;
			}
			if (typeof form.requestSubmit === 'function') { form.requestSubmit(submit); } else { submit.click(); }
		}
		send.addEventListener('click', submitNow);
		area.addEventListener('keydown', function (ev) { if ((ev.metaKey || ev.ctrlKey) && ev.key === 'Enter') { ev.preventDefault(); submitNow(); } });
		form.addEventListener('submit', function (ev) {
			if (!chipEls.some(function (x) { return x.c.classList.contains('ms-on'); })) {
				ev.preventDefault();
				ev.stopImmediatePropagation();
				toLabel.classList.add('ms-bad');
				toastMsg('Choose at least one recipient.');
			}
		}, true);
		writeBack();
	}

	/* ===================================================================== READER */
	function buildReader() {
		var content = doc.querySelector('.div_content');
		if (!content || content.querySelector('.ms') || doc.getElementById('kloxo-inbox-data')) { return; }
		var form = null;
		Array.prototype.forEach.call(content.querySelectorAll('form[name^="message"]'), function (f) {
			if (!form && f.querySelector('textarea[name="frm_smessage_c_text_description"]')) { form = f; }
		});
		if (!form || !form.parentNode) { return; }
		var area = form.querySelector('textarea[name="frm_smessage_c_text_description"]');
		var rows = {};
		Array.prototype.forEach.call(form.querySelectorAll('div[align="left"][style*="padding:10px"]'), function (r) {
			var n = r.firstChild;
			while (n && !(n.nodeType === 3 && clean(n.nodeValue))) { n = n.nextSibling; }
			if (n) { rows[clean(n.nodeValue)] = r; }
		});
		function val(label) {
			var r = rows[label];
			var b = r ? r.querySelector(':scope > div') : null;
			return b ? clean(b.textContent) : '';
		}
		var subject = val('Subject') || '(no subject)';
		var from = val('Created By');
		var dateTxt = val('Date');
		var toList = val('Send To');
		var readTxt = val('Read By');
		var canEdit = !!form.querySelector('input[type="submit"]');
		var body = area.value;

		var sec = el('section', 'ms ms-reader');
		var card = el('article', 'ms-card');
		var head = el('header', 'ms-r-head');
		head.appendChild(avatar(who(from || '?'), 'ms-av-lg'));
		var meta = el('div', 'ms-r-meta');
		var line = el('div', 'ms-r-line');
		line.appendChild(txt('b', null, who(from || 'Unknown')));
		if (toList) {
			line.appendChild(el('span', 'ms-r-arrow', svg('right')));
			line.appendChild(txt('span', 'ms-r-to', toList));
		}
		meta.appendChild(line);
		var when = txt('time', 'ms-r-time', dateTxt);
		meta.appendChild(when);
		head.appendChild(meta);

		var nav = el('div', 'ms-r-nav');
		var back = Array.prototype.slice.call(doc.querySelectorAll('.verb4 a[href*="frm_o_cname=smessage"]'))[0];
		if (back) {
			var bl = el('a', 'ms-tool', svg('back') + '<span>All messages</span>');
			bl.href = back.getAttribute('href');
			nav.appendChild(bl);
		}
		var sel = doc.querySelector('select.select_switch[name$="[nname]"]');
		if (sel) {
			var ids = Array.prototype.map.call(sel.options, function (o) { return o.value; }).sort(function (a, b) { return Number(a) - Number(b); });
			var curId = sel.value;
			var i = ids.indexOf(curId);
			var nameAttr = sel.name;
			var mk = function (id, icon, label) {
				var a = el('a', 'ms-tool ms-nav', svg(icon));
				a.title = label;
				a.setAttribute('aria-label', label);
				if (id == null) { a.classList.add('ms-off'); a.setAttribute('aria-disabled', 'true'); return a; }
				var u = win.location.href.replace(/([?&])frm_o_o\[1\]\[nname\]=[^&]*/, '$1' + encodeURIComponent(nameAttr).replace(/%5B/g, '[').replace(/%5D/g, ']') + '=' + encodeURIComponent(id));
				a.href = u;
				return a;
			};
			nav.appendChild(mk(i >= 0 && i + 1 < ids.length ? ids[i + 1] : null, 'left', 'Newer message'));
			nav.appendChild(mk(i > 0 ? ids[i - 1] : null, 'right', 'Older message'));
		}
		head.appendChild(nav);
		card.appendChild(head);

		card.appendChild(txt('h1', 'ms-r-subj', subject));
		var bodyEl = txt('div', 'ms-r-body', body || '(empty message)');
		card.appendChild(bodyEl);

		/* read receipts (author only): "bob (read), jo_e (not read yet)" */
		if (readTxt) {
			var rec = el('div', 'ms-r-recips');
			rec.appendChild(txt('h4', null, 'Read receipts'));
			var wrapR = el('div', 'ms-r-chips');
			readTxt.split(/,\s*/).forEach(function (p) {
				var m = /^(.+?) \((read|not read yet)\)$/.exec(p);
				if (!m) { return; }
				var ok = m[2] === 'read';
				var c = el('span', 'ms-rc ' + (ok ? 'ms-rc-ok' : 'ms-rc-no'));
				c.appendChild(avatar(m[1], 'ms-av-sm'));
				c.appendChild(txt('span', null, m[1]));
				c.insertAdjacentHTML('beforeend', '<i>' + svg(ok ? 'checks' : 'check') + '<em>' + (ok ? 'Read' : 'Not read yet') + '</em></i>');
				wrapR.appendChild(c);
			});
			rec.appendChild(wrapR);
			card.appendChild(rec);
		}

		/* edit (author): the legacy form, folded away until asked for */
		if (canEdit) {
			var foot = el('footer', 'ms-r-foot');
			var eb = el('button', 'ms-tool', svg('edit') + '<span>Edit message</span>');
			eb.type = 'button';
			eb.setAttribute('aria-expanded', 'false');
			foot.appendChild(eb);
			card.appendChild(foot);
			var editBox = el('div', 'ms-r-edit');
			editBox.hidden = true;
			card.appendChild(editBox);
			Object.keys(rows).forEach(function (k) { if (rows[k].querySelector('textarea') === null) { rows[k].classList.add('ms-hide'); } });
			area.removeAttribute('style');
			area.classList.add('ms-c-body');
			form.classList.add('ms-form');
			editBox.appendChild(form);
			eb.addEventListener('click', function () {
				var open = editBox.hidden;
				editBox.hidden = !open;
				eb.setAttribute('aria-expanded', open ? 'true' : 'false');
				if (open) { area.focus(); }
			});
		} else {
			form.classList.add('ms-hide');
		}
		sec.appendChild(card);

		var host = form.closest('td') || content;
		var firstChild = host.firstElementChild;
		if (host === content) {
			/* keep the breadcrumb and tab strip above the message */
			var mainTbl = content.querySelector(':scope > table.tbl_content_content');
			firstChild = mainTbl || null;
		}
		host.insertBefore(sec, firstChild);
		// the heading "Message for N" and the leftover empty Home table add nothing
		Array.prototype.forEach.call(content.querySelectorAll('.div_home_page'), function (t) { t.classList.add('ms-hide'); });
		Array.prototype.forEach.call(content.querySelectorAll('div[style*="width: 400px"], div[style*="width:400px"]'), function (t) { if (/^Message for /.test(clean(t.textContent))) { t.classList.add('ms-hide'); } });
		content.classList.add('at-msgs');
		doc.documentElement.classList.add('at-ms');
	}

	function run() {
		if (!doc.body || !doc.body.classList.contains('atlas')) { return; }
		try { buildInbox(); } catch (e) { doc.documentElement.setAttribute('data-at-error-ms', String(e && e.message)); }
		try { buildReader(); } catch (e) { doc.documentElement.setAttribute('data-at-error-msr', String(e && e.message)); }
	}
	if (doc.readyState === 'loading') { doc.addEventListener('DOMContentLoaded', function () { win.setTimeout(run, 0); }); }
	else { win.setTimeout(run, 0); }
})();
