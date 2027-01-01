/*
 * Atlas "Help Desk": ticket board, new-ticket composer and conversation view.
 *
 * Rebuilds the legacy HelpDesk pages (Ticket / TicketHistory lists and forms) without replacing
 * them: the old tables, toolbars and CSRF-protected forms stay in the DOM (hidden, or with their
 * fields moved into the new layout) and are what actually post, so Add Ticket, Add Reply, Delete
 * and Refresh keep working. If anything here throws, the legacy page stays as it was and the error
 * is written to html[data-at-error-hd*].
 *
 * Data comes from two JSON islands printed next to the legacy lists (plain data, JSON_HEX_*):
 *   #kloxo-ticket-board   Ticket::printListExtra         (all tickets of the list parent)
 *   #kloxo-ticket-thread  TicketHistory::printListExtra  (one ticket and its messages)
 * All server text is inserted with textContent / DOM nodes; never as HTML.
 *
 * Copyright (C) 2026 Kloxo CP contributors. GNU Affero General Public License v3 or later.
 */
(function () {
	'use strict';
	var win = window, doc = document;
	if (win.AtlasHelpdesk) { return; }
	win.AtlasHelpdesk = { version: 1 };

	function el(tag, cls, html) {
		var n = doc.createElement(tag);
		if (cls) { n.className = cls; }
		if (html != null) { n.innerHTML = html; }   // only ever static markup from this file
		return n;
	}
	function txt(tag, cls, text) { var n = el(tag, cls); n.textContent = text == null ? '' : String(text); return n; }
	function clean(s) { return String(s == null ? '' : s).replace(/\s+/g, ' ').trim(); }

	var IC = {
		lifebuoy: '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="3.6"/><path d="m5.6 5.6 3.9 3.9M14.5 14.5l3.9 3.9M18.4 5.6l-3.9 3.9M9.5 14.5l-3.9 3.9"/>',
		plus: '<path d="M12 5v14M5 12h14"/>',
		search: '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>',
		refresh: '<path d="M20 12a8 8 0 1 1-2.3-5.7M20 4v4h-4"/>',
		trash: '<path d="M3 6h18M8 6V4h8v2"/><path d="M6 6l1 14h10l1-14"/>',
		send: '<path d="M22 2 11 13"/><path d="M22 2l-7 20-4-9-9-4z"/>',
		check: '<path d="m5 12 4 4 10-10"/>',
		checks: '<path d="m2 12 4 4 9-9M11 15l1 1 9-9"/>',
		x: '<path d="M6 6l12 12M18 6 6 18"/>',
		back: '<path d="M10 6l-6 6 6 6M4 12h16"/>',
		arrow: '<path d="M5 12h14M13 6l6 6-6 6"/>',
		chat: '<path d="M4 5h16v11H9l-5 4z"/>',
		flame: '<path d="M12 3c1 4 5 5 5 10a5 5 0 0 1-10 0c0-2 1-3 2-4 0 2 1 3 2 3 0-3-1-5 1-9z"/>',
		clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
		tag: '<path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.5" cy="8.5" r="1.2"/>',
		bold: '<path d="M7 5h6a3.5 3.5 0 0 1 0 7H7zM7 12h7a3.5 3.5 0 0 1 0 7H7z"/>',
		code: '<path d="m8 8-4 4 4 4M16 8l4 4-4 4"/>',
		quote: '<path d="M10 7H6a1 1 0 0 0-1 1v4a1 1 0 0 0 1 1h3v1a3 3 0 0 1-3 3M19 7h-4a1 1 0 0 0-1 1v4a1 1 0 0 0 1 1h3v1a3 3 0 0 1-3 3"/>',
		alert: '<path d="M12 3 2 20h20z"/><path d="M12 10v4M12 17.5v.5"/>',
		card: '<rect x="3" y="6" width="18" height="12" rx="2"/><path d="M3 10h18"/>',
		wrench: '<path d="M14.5 6.5a4 4 0 0 0 5 5L10 21a2.1 2.1 0 0 1-3-3z"/><path d="M14 7l3-3"/>',
		spark: '<path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8z"/>',
		user: '<circle cx="12" cy="8" r="3.5"/><path d="M5 20c.6-4 3.2-6 7-6s6.4 2 7 6"/>',
		inbox: '<path d="M3 13l3-8h12l3 8v6H3z"/><path d="M3 13h5l1 3h6l1-3h5"/>',
		flag: '<path d="M5 21V4M5 4h11l-2 4 2 4H5"/>'
	};
	function svg(name, cls) {
		return '<svg class="' + (cls || 'hd-ic') + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (IC[name] || IC.tag) + '</svg>';
	}

	/* ------------------------------------------------------------------ helpers */
	function hue(t) { var h = 0, i; t = String(t); for (i = 0; i < t.length; i++) { h = (h * 31 + t.charCodeAt(i)) % 360; } return h; }
	function initials(t) {
		var w = clean(t).split(/[\s._-]+/).filter(Boolean);
		if (!w.length) { return '?'; }
		return (w.length > 1 ? w[0].charAt(0) + w[1].charAt(0) : w[0].slice(0, 2)).toUpperCase();
	}
	function who(name) { return (name === 'localhost' || name === 'Kloxo') ? 'Vahanak' : name; }
	function avatar(name, cls) {
		var a = el('span', 'hd-av' + (cls ? ' ' + cls : ''));
		a.textContent = initials(who(name));
		a.style.setProperty('--av-h', String(hue(who(name))));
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
	function absTime(ts) {
		try { return new Date(ts * 1000).toLocaleString([], { year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' }); }
		catch (e) { return ''; }
	}
	function toastMsg(text) {
		if (win.KloxoToast && win.KloxoToast.show) { try { win.KloxoToast.show(text, 'error'); return; } catch (e) { /* fall through */ } }
		if (win.KloxoDialog && win.KloxoDialog.alert) { try { win.KloxoDialog.alert(text); } catch (e) { /* ignore */ } }
	}

	var STATES = {
		open: { label: 'Open', tone: 'open', hint: 'Waiting for a reply' },
		analyzed: { label: 'Analyzing', tone: 'warn', hint: 'Being looked into' },
		fixed: { label: 'Fixed', tone: 'ok', hint: 'Solved, can be reopened' },
		closed: { label: 'Closed', tone: 'off', hint: 'Finished' }
	};
	var STATE_ORDER = ['open', 'analyzed', 'fixed', 'closed'];
	function stateInfo(s) { return STATES[s] || { label: s ? s.charAt(0).toUpperCase() + s.slice(1) : 'Open', tone: 'off', hint: '' }; }
	var PRIO = {
		urgent: { label: 'Urgent', tone: 'bad', rank: 4, hint: 'Business is stopped' },
		high: { label: 'High', tone: 'warn', rank: 3, hint: 'Seriously affects work' },
		medium: { label: 'Medium', tone: 'accent', rank: 2, hint: 'Normal request' },
		low: { label: 'Low', tone: 'off', rank: 1, hint: 'No rush' }
	};
	function barsHtml(rank) { return '<i class="hd-bars hd-b' + rank + '"><b></b><b></b><b></b><b></b></i>'; }
	function prioInfo(p) { return PRIO[p] || null; }
	function catIcon(c) {
		c = String(c || '').toLowerCase();
		if (/bill|invoice|pay/.test(c)) { return 'card'; }
		if (/complain|abuse/.test(c)) { return 'alert'; }
		if (/tech|support|server/.test(c)) { return 'wrench'; }
		if (/welcome/.test(c)) { return 'spark'; }
		return 'tag';
	}
	function pill(cls, icon, text) {
		var p = el('span', 'hd-pill ' + cls, icon ? svg(icon) : '');
		p.appendChild(txt('span', null, text));
		return p;
	}
	function statePill(s) {
		var i = stateInfo(s);
		var p = el('span', 'hd-pill hd-st hd-st-' + i.tone, '<i class="hd-dot"></i>');
		p.appendChild(txt('span', null, i.label));
		return p;
	}
	function prioPill(p) {
		var i = prioInfo(p);
		if (!i) { return null; }
		var e = el('span', 'hd-pill hd-pr hd-pr-' + i.tone, barsHtml(i.rank));
		e.appendChild(txt('span', null, i.label));
		return e;
	}

	/* o_o path of the page the legacy server built, to link to other tickets */
	function showUrl(id) {
		var q = new URLSearchParams(win.location.search), parts = [], max = -1;
		q.forEach(function (v, k) {
			var m = /^frm_o_o\[(\d+)\]\[(class|nname)\]$/.exec(k);
			if (m) {
				// the ticket itself (on its own page) is replaced below
				if (m[1] > max) { max = +m[1]; }
			}
		});
		var keep = [];
		q.forEach(function (v, k) {
			var m = /^frm_o_o\[(\d+)\]\[(class|nname)\]$/.exec(k);
			if (m && !(q.get('frm_o_o[' + m[1] + '][class]') === 'ticket')) { keep.push([k, v]); }
		});
		var next = 0;
		keep.forEach(function (kv) { var m = /^frm_o_o\[(\d+)\]/.exec(kv[0]); if (+m[1] >= next) { next = +m[1] + 1; } });
		parts.push('frm_action=show');
		keep.forEach(function (kv) { parts.push(encodeURIComponent(kv[0]) + '=' + encodeURIComponent(kv[1])); });
		parts.push(encodeURIComponent('frm_o_o[' + next + '][class]') + '=ticket');
		parts.push(encodeURIComponent('frm_o_o[' + next + '][nname]') + '=' + encodeURIComponent(id));
		return '/display.php?' + parts.join('&');
	}

	/* minimal BBCode ([b] [code] [quote]) into DOM nodes: the legacy hint text promises these */
	function renderBody(text) {
		var root = el('div', 'hd-body'), stack = [root], re = /\[(\/?)(b|code|quote)\]/gi, last = 0, m;
		function cur() { return stack[stack.length - 1]; }
		function add(s) { if (s) { cur().appendChild(doc.createTextNode(s)); } }
		text = String(text == null ? '' : text);
		while ((m = re.exec(text)) !== null) {
			add(text.slice(last, m.index));
			last = m.index + m[0].length;
			var tag = m[2].toLowerCase();
			if (m[1] === '') {
				if (stack.length > 6) { add(m[0]); continue; }
				var n = tag === 'b' ? el('strong') : tag === 'code' ? el('pre', 'hd-code') : el('blockquote', 'hd-quote');
				n.setAttribute('data-bb', tag);
				cur().appendChild(n);
				stack.push(n);
			} else {
				var i = stack.length - 1;
				while (i > 0 && stack[i].getAttribute('data-bb') !== tag) { i--; }
				if (i > 0) { stack.length = i; } else { add(m[0]); }
			}
		}
		add(text.slice(last));
		Array.prototype.forEach.call(root.querySelectorAll('blockquote, pre'), function (n) {
			// trim the line break that usually follows/precedes the block tag
			var f = n.firstChild, l = n.lastChild;
			if (f && f.nodeType === 3) { f.nodeValue = f.nodeValue.replace(/^\n+/, ''); }
			if (l && l.nodeType === 3) { l.nodeValue = l.nodeValue.replace(/\n+$/, ''); }
			var nx = n.nextSibling;
			if (nx && nx.nodeType === 3) { nx.nodeValue = nx.nodeValue.replace(/^\n/, ''); }
		});
		return root;
	}

	function hideSiblings(host, keep) {
		Array.prototype.forEach.call(host.children, function (c) {
			if (keep.indexOf(c) < 0 && c.tagName !== 'SCRIPT' && c.tagName !== 'STYLE') { c.classList.add('hd-hide'); }
		});
	}

	/* ====================================================================== BOARD */
	function buildBoard() {
		var dataEl = doc.getElementById('kloxo-ticket-board');
		if (!dataEl) { return; }
		var content = doc.querySelector('.div_content');
		if (!content || content.querySelector('.hd')) { return; }
		var data;
		try { data = JSON.parse(dataEl.textContent); } catch (e) { return; }
		var all = data.items || [];

		var table = null;
		Array.prototype.forEach.call(content.querySelectorAll('input[type="checkbox"][id^="ckbox"]'), function (c) { if (!table) { table = c.closest('.div_standard'); } });
		var toolBlock = Array.prototype.slice.call(content.querySelectorAll('.div_showhide')).filter(function (b) { return b.querySelector('form[name="formticket_delete"]'); })[0] || null;
		var delLink = toolBlock ? toolBlock.querySelector('form[name="formticket_delete"] a.button') : null;
		var refLink = toolBlock ? toolBlock.querySelector('form[name="form_refresh"] a.button') : null;
		var toggleWrap = content.querySelector('.kloxo-addtoggle');
		var addWrap = content.querySelector('.kloxo-addform-wrap');

		/* legacy rows by ticket id: link + checkbox */
		var legacy = {};
		if (table) {
			Array.prototype.forEach.call(table.querySelectorAll('tr[id^="tr"]'), function (tr) {
				var cb = tr.querySelector('input[type="checkbox"]');
				var a = tr.querySelector('a.insidelist[href]');
				if (cb) { legacy[cb.value] = { cb: cb, href: a ? a.getAttribute('href') : '' }; }
			});
		}

		var sec = el('section', 'hd');
		var now = Math.floor(Date.now() / 1000);
		var n = function (f) { return all.filter(f).length; };
		var cOpen = n(function (t) { return t.state === 'open'; });
		var cUnread = n(function (t) { return t.unread; });
		var cEsc = n(function (t) { return t.escalated && t.state !== 'closed'; });
		var cDone = n(function (t) { return t.state === 'fixed' || t.state === 'closed'; });
		var cActive = all.length - cDone;
		var isStaff = !!delLink && data.admin === true;

		/* hero */
		var hero = el('div', 'bk-hero hd-hero',
			'<div class="bk-hero-top"><div class="bk-hero-badge">' + svg('lifebuoy', 'bk-ic') + '</div>' +
			'<div class="bk-hero-txt"><h2>Help Desk</h2><p></p></div><div class="hd-hero-act"></div></div><div class="bk-chips"></div>');
		hero.querySelector('p').textContent = isStaff
			? 'Support requests from your clients. Triage them, reply, and see what is still waiting.'
			: 'Ask for help and follow your requests. Replies show up here.';
		var chips = hero.querySelector('.bk-chips');
		[['Open', cOpen, cOpen > 0], ['Unread', cUnread, cUnread > 0], ['Escalated', cEsc, cEsc > 0, true], ['Resolved', cDone, false], ['Total', all.length, false]].forEach(function (c) {
			if (c[3] && !isStaff) { return; }
			var d = el('div', 'bk-chip' + (c[2] ? ' bk-on' : ''));
			d.appendChild(txt('em', null, c[0]));
			d.appendChild(txt('b', null, String(c[1])));
			chips.appendChild(d);
		});
		var act = hero.querySelector('.hd-hero-act');
		var newBtn = null;
		if (addWrap) {
			newBtn = el('button', 'hd-new', svg('plus') + '<span>New ticket</span>');
			newBtn.type = 'button';
			newBtn.setAttribute('data-kloxo-nobusy', '');
			newBtn.setAttribute('aria-expanded', 'false');
			act.appendChild(newBtn);
		}
		sec.appendChild(hero);

		if (addWrap) {
			sec.appendChild(addWrap);
			addWrap.classList.add('hd-compose-wrap');
			try { buildTicketComposer(addWrap); } catch (e) { doc.documentElement.setAttribute('data-at-error-hdc', String(e && e.message)); }
			newBtn.addEventListener('click', function () {
				var open = addWrap.hidden;
				addWrap.hidden = !open;
				newBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
				newBtn.classList.toggle('hd-new-on', open);
				newBtn.querySelector('span').textContent = open ? 'Close' : 'New ticket';
				if (open) {
					if (addWrap.scrollIntoView) { addWrap.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); }
					win.setTimeout(function () { var f = addWrap.querySelector('.hd-cat-on, .hd-cat, input[name$="_subject"]'); if (f) { f.focus(); } }, 120);
				}
			});
		}

		/* toolbar: state segments, search, sort, refresh */
		var cur = cActive > 0 ? 'active' : 'all', sort = 'recent', cat = '';
		var bar = el('div', 'hd-bar');
		var seg = el('div', 'hd-seg');
		seg.setAttribute('role', 'tablist');
		[['active', 'Active', cActive], ['unread', 'Unread', cUnread], ['done', 'Resolved', cDone], ['all', 'All', all.length]].forEach(function (f) {
			var b = el('button', 'hd-seg-b' + (f[0] === cur ? ' hd-seg-on' : ''));
			b.type = 'button';
			b.setAttribute('data-f', f[0]);
			b.appendChild(txt('span', null, f[1]));
			b.appendChild(txt('i', null, f[2]));
			seg.appendChild(b);
		});
		bar.appendChild(seg);
		var sbox = el('label', 'hd-search', svg('search'));
		var sin = el('input');
		sin.type = 'search';
		sin.placeholder = 'Search tickets';
		sin.setAttribute('aria-label', 'Search tickets');
		sin.autocomplete = 'off';
		sbox.appendChild(sin);
		bar.appendChild(sbox);
		var tools = el('div', 'hd-tools');
		var sortBtn = el('button', 'hd-tool', svg('flag') + '<span>Latest first</span>');
		sortBtn.type = 'button';
		sortBtn.title = 'Change the order';
		tools.appendChild(sortBtn);
		if (refLink) {
			var rb = el('button', 'hd-tool', svg('refresh') + '<span>Refresh</span>');
			rb.type = 'button';
			rb.addEventListener('click', function () { refLink.click(); });
			tools.appendChild(rb);
		}
		bar.appendChild(tools);
		sec.appendChild(bar);

		/* category filter chips (only with 2+ categories in use) */
		var cats = [];
		all.forEach(function (t) { if (t.category && cats.indexOf(t.category) < 0) { cats.push(t.category); } });
		var catBar = el('div', 'hd-cats');
		if (cats.length > 1) {
			var mk = function (label, val) {
				var b = el('button', 'hd-catchip' + (val === '' ? ' hd-on' : ''), val ? svg(catIcon(val)) : '');
				b.type = 'button';
				b.setAttribute('data-c', val);
				b.appendChild(txt('span', null, label));
				catBar.appendChild(b);
			};
			mk('All categories', '');
			cats.forEach(function (c) { mk(c, c); });
			sec.appendChild(catBar);
		}

		/* selection bar (staff only: the legacy Delete is admin-only) */
		var selbar = el('div', 'hd-selbar');
		selbar.hidden = true;
		var selTxt = el('span', 'hd-sel-n');
		var selNone = el('button', 'hd-tool', svg('x') + '<span>Clear</span>');
		selNone.type = 'button';
		var selDel = el('button', 'hd-tool hd-danger', svg('trash') + '<span>Delete</span>');
		selDel.type = 'button';
		selbar.appendChild(selTxt);
		selbar.appendChild(selNone);
		selbar.appendChild(selDel);
		sec.appendChild(selbar);

		/* cards */
		var list = el('div', 'hd-list');
		list.setAttribute('role', 'list');
		var items = [];
		all.forEach(function (t) {
			var lg = legacy[t.id];
			var href = (lg && lg.href) || showUrl(t.id);
			var li = el('div', 'hd-item hd-p-' + (prioInfo(t.priority) ? prioInfo(t.priority).tone : 'none') + (t.unread ? ' hd-unread' : '') + (t.state === 'closed' ? ' hd-closed' : ''));
			li.setAttribute('role', 'listitem');
			li.setAttribute('data-id', t.id);
			var cb = null;
			if (isStaff && lg && lg.cb) {
				var lab = el('label', 'hd-sel');
				cb = el('input');
				cb.type = 'checkbox';
				cb.setAttribute('aria-label', 'Select ticket ' + t.id);
				lab.appendChild(cb);
				lab.appendChild(el('span', 'hd-tick', svg('check')));
				li.appendChild(lab);
			}
			var link = el('a', 'hd-main');
			link.setAttribute('href', href);
			var av = el('span', 'hd-avs');
			av.appendChild(avatar(t.from));
			link.appendChild(av);
			var body = el('span', 'hd-cbody');
			var top = el('span', 'hd-top');
			top.appendChild(txt('span', 'hd-from', who(t.from) + (t.to ? ' \u2192 ' + who(t.to) : '')));
			if (t.unread) { top.appendChild(txt('span', 'hd-new-pill', 'New')); }
			var tm = txt('time', 'hd-time', ago(t.ts, now));
			tm.title = absTime(t.ts);
			top.appendChild(tm);
			body.appendChild(top);
			body.appendChild(txt('span', 'hd-subj', t.subject || '(no subject)'));
			if (t.snippet) { body.appendChild(txt('span', 'hd-snip', t.snippet)); }
			var meta = el('span', 'hd-meta');
			meta.appendChild(statePill(t.state));
			var pp = prioPill(t.priority);
			if (pp) { meta.appendChild(pp); }
			if (t.category) { meta.appendChild(pill('hd-cat-pill', catIcon(t.category), t.category)); }
			if (t.escalated) { meta.appendChild(pill('hd-esc', 'flame', 'Escalated')); }
			var rp = el('span', 'hd-replies', svg('chat'));
			rp.appendChild(txt('span', null, String(t.replies)));
			rp.title = t.replies + (t.replies === 1 ? ' reply' : ' replies');
			meta.appendChild(rp);
			meta.appendChild(txt('span', 'hd-id', '#' + t.id));
			body.appendChild(meta);
			link.appendChild(body);
			li.appendChild(link);
			list.appendChild(li);
			var rec = { li: li, cb: cb, t: t, lg: lg, hay: [t.subject, t.snippet, t.from, t.to, t.category, t.state, t.priority, '#' + t.id].join(' ').toLowerCase() };
			items.push(rec);
			if (cb) {
				cb.addEventListener('change', function () {
					lg.cb.checked = cb.checked;
					li.classList.toggle('hd-checked', cb.checked);
					syncSel();
				});
			}
		});
		var empty = el('div', 'hd-empty');
		empty.hidden = true;
		sec.appendChild(list);
		sec.appendChild(empty);

		function selected() { return items.filter(function (i) { return i.cb && i.cb.checked; }); }
		function syncSel() {
			var c = selected().length;
			selbar.hidden = c === 0;
			selTxt.textContent = c + (c === 1 ? ' ticket selected' : ' tickets selected');
		}
		function showEmpty(kind) {
			empty.innerHTML = '';
			empty.appendChild(el('div', 'hd-empty-ic', svg(kind === 'none' ? 'lifebuoy' : 'inbox')));
			if (kind === 'none') {
				empty.appendChild(txt('h3', null, 'No tickets yet'));
				empty.appendChild(txt('p', null, addWrap ? 'When a client asks for help, the request lands here. You can also open a ticket yourself.' : 'Need a hand? Open a ticket and your hosting provider will reply here.'));
				if (newBtn) {
					var again = el('button', 'hd-new', svg('plus') + '<span>New ticket</span>');
					again.type = 'button';
					again.addEventListener('click', function () { newBtn.click(); });
					empty.appendChild(again);
				}
			} else {
				empty.appendChild(txt('h3', null, 'Nothing matches'));
				empty.appendChild(txt('p', null, 'Try another filter, category or search.'));
			}
			empty.hidden = false;
		}
		function apply() {
			var q = clean(sin.value).toLowerCase(), shown = 0;
			var order = items.slice().sort(function (a, b) {
				if (sort === 'prio') {
					var ra = prioInfo(a.t.priority) ? prioInfo(a.t.priority).rank : 0, rb2 = prioInfo(b.t.priority) ? prioInfo(b.t.priority).rank : 0;
					var da = a.t.state === 'closed' || a.t.state === 'fixed' ? 1 : 0, db = b.t.state === 'closed' || b.t.state === 'fixed' ? 1 : 0;
					return (da - db) || (rb2 - ra) || (b.t.ts - a.t.ts);
				}
				return (b.t.ts - a.t.ts) || (Number(b.t.id) - Number(a.t.id));
			});
			order.forEach(function (i) { list.appendChild(i.li); });
			items.forEach(function (i) {
				var t = i.t, ok = true;
				if (cur === 'active') { ok = t.state !== 'closed' && t.state !== 'fixed'; }
				else if (cur === 'unread') { ok = t.unread; }
				else if (cur === 'done') { ok = t.state === 'closed' || t.state === 'fixed'; }
				if (ok && cat) { ok = t.category === cat; }
				if (ok && q) { ok = i.hay.indexOf(q) >= 0; }
				i.li.hidden = !ok;
				if (ok) { shown++; }
			});
			if (!items.length) { showEmpty('none'); } else if (!shown) { showEmpty('filter'); } else { empty.hidden = true; }
		}
		seg.addEventListener('click', function (ev) {
			var b = ev.target.closest ? ev.target.closest('.hd-seg-b') : null;
			if (!b) { return; }
			cur = b.getAttribute('data-f');
			Array.prototype.forEach.call(seg.children, function (x) { x.classList.toggle('hd-seg-on', x === b); });
			apply();
		});
		catBar.addEventListener('click', function (ev) {
			var b = ev.target.closest ? ev.target.closest('.hd-catchip') : null;
			if (!b) { return; }
			cat = b.getAttribute('data-c');
			Array.prototype.forEach.call(catBar.children, function (x) { x.classList.toggle('hd-on', x === b); });
			apply();
		});
		sin.addEventListener('input', apply);
		sortBtn.addEventListener('click', function () {
			sort = sort === 'recent' ? 'prio' : 'recent';
			sortBtn.querySelector('span').textContent = sort === 'recent' ? 'Latest first' : 'Priority first';
			apply();
		});
		selNone.addEventListener('click', function () {
			items.forEach(function (i) { if (i.cb) { i.cb.checked = false; i.lg.cb.checked = false; i.li.classList.remove('hd-checked'); } });
			syncSel();
		});
		selDel.addEventListener('click', function () { if (selected().length && delLink) { delLink.click(); } });
		apply();

		/* hide the legacy list chrome (it stays in the DOM) and insert the board */
		var anchor = table ? table.parentNode : content;
		var host = (addWrap || toggleWrap || table) ? (toggleWrap || table).parentNode : content;
		host.insertBefore(sec, host.firstChild);
		hideSiblings(host, [sec]);
		content.classList.add('at-hd');
		doc.documentElement.classList.add('at-hdk');
		void anchor;
	}

	/* ============================================================ NEW TICKET FORM */
	function buildTicketComposer(wrap) {
		var form = wrap.querySelector('form');
		if (!form || form.getAttribute('data-hd')) { return; }
		form.setAttribute('data-hd', '1');
		var selTo = form.querySelector('select[name$="_sent_to"]');
		var selCat = form.querySelector('select[name$="_category"]');
		var selPri = form.querySelector('select[name$="_priority"]');
		var subj = form.querySelector('input[name$="_subject"]');
		var area = form.querySelector('textarea[name$="_descr_f"]');
		var submit = form.querySelector('input[type="submit"]');
		if (!subj || !area || !submit) { return; }

		function rowOf(n) { return n ? n.closest('div[align="left"]') : null; }
		var rows = Array.prototype.slice.call(form.querySelectorAll('div[align="left"][style*="padding:10px"]'));
		rows.forEach(function (r) { r.classList.add('hd-hide'); });

		var card = el('div', 'hd-composer');
		var me = (function () {
			var m = form.querySelector('div[align="left"] div[style*="background-color: #dfe"], div[align="left"] div[style*="background-color:#dfe"]');
			return m ? clean(m.textContent) : '';
		})();
		var head = el('div', 'hd-c-head');
		head.appendChild(avatar(me || 'me', 'hd-av-lg'));
		var ht = el('div', 'hd-c-ht');
		ht.appendChild(txt('b', null, 'New ticket'));
		ht.appendChild(txt('span', null, me ? 'Opened by ' + me : 'Describe what you need help with'));
		head.appendChild(ht);
		card.appendChild(head);

		var sync = function (select, value) {
			select.value = value;
			select.dispatchEvent(new Event('change', { bubbles: true }));
		};

		/* recipient (staff only: a select that lists clients; "children" cannot be used for a ticket) */
		var toLabel = null, toChips = [];
		if (selTo) {
			var real = Array.prototype.filter.call(selTo.options, function (o) { return o.value.indexOf('--') !== 0; });
			var sec1 = el('div', 'hd-c-row');
			toLabel = el('div', 'hd-c-label');
			toLabel.appendChild(txt('span', null, 'For'));
			var toVal = txt('em', null, 'Choose a client');
			toLabel.appendChild(toVal);
			sec1.appendChild(toLabel);
			var cbox = el('div', 'hd-chips');
			real.forEach(function (o) {
				var nm = clean(o.textContent).replace(/\s*\(client\)\s*$/, '');
				var c = el('button', 'hd-chip');
				c.type = 'button';
				c.appendChild(avatar(nm, 'hd-av-sm'));
				c.appendChild(txt('span', null, nm));
				c.addEventListener('click', function () {
					toChips.forEach(function (x) { x.c.classList.remove('hd-on'); });
					c.classList.add('hd-on');
					sync(selTo, o.value);
					toVal.textContent = nm;
					toLabel.classList.remove('hd-bad');
				});
				toChips.push({ c: c, v: o.value });
				cbox.appendChild(c);
			});
			if (!real.length) { cbox.appendChild(txt('p', 'hd-none', 'You have no clients to open a ticket for yet.')); }
			sec1.appendChild(cbox);
			card.appendChild(sec1);
			selTo.value = '';   // no default: "children" would be refused by the server
			if (real.length === 1 && toChips[0]) { toChips[0].c.click(); }   // one possible recipient (a client writing to its provider)
		}

		/* category tiles */
		if (selCat) {
			var secC = el('div', 'hd-c-row');
			var lc = el('div', 'hd-c-label');
			lc.appendChild(txt('span', null, 'Category'));
			secC.appendChild(lc);
			var tiles = el('div', 'hd-cats-pick');
			var catEls = [];
			Array.prototype.forEach.call(selCat.options, function (o) {
				var t = el('button', 'hd-cat', svg(catIcon(o.value)));
				t.type = 'button';
				t.appendChild(txt('span', null, clean(o.textContent)));
				t.addEventListener('click', function () {
					catEls.forEach(function (x) { x.classList.remove('hd-cat-on'); });
					t.classList.add('hd-cat-on');
					sync(selCat, o.value);
				});
				if (o.selected) { t.classList.add('hd-cat-on'); }
				catEls.push(t);
				tiles.appendChild(t);
			});
			secC.appendChild(tiles);
			card.appendChild(secC);
		}

		/* priority */
		if (selPri) {
			var secP = el('div', 'hd-c-row');
			var lp = el('div', 'hd-c-label');
			lp.appendChild(txt('span', null, 'Priority'));
			var pHint = txt('em', null, '');
			lp.appendChild(pHint);
			secP.appendChild(lp);
			var pseg = el('div', 'hd-prio-pick');
			var pEls = [];
			Array.prototype.forEach.call(selPri.options, function (o) {
				var info = prioInfo(o.value) || { label: o.value, tone: 'off', rank: 0, hint: '' };
				var b = el('button', 'hd-prio hd-pr-' + info.tone, barsHtml(info.rank));
				b.type = 'button';
				b.appendChild(txt('span', null, info.label));
				b.addEventListener('click', function () {
					pEls.forEach(function (x) { x.classList.remove('hd-prio-on'); });
					b.classList.add('hd-prio-on');
					sync(selPri, o.value);
					pHint.textContent = info.hint;
				});
				if (o.selected) { b.classList.add('hd-prio-on'); pHint.textContent = info.hint; }
				pEls.push(b);
				pseg.appendChild(b);
			});
			secP.appendChild(pseg);
			card.appendChild(secP);
		}

		/* subject + description (the legacy inputs themselves, so the form posts them as before) */
		var secS = el('div', 'hd-c-row');
		subj.removeAttribute('style');
		subj.setAttribute('placeholder', 'What do you need help with?');
		subj.setAttribute('maxlength', '255');
		subj.classList.add('hd-c-subject');
		secS.appendChild(subj);
		card.appendChild(secS);
		var secD = el('div', 'hd-c-row');
		area.removeAttribute('style');
		area.removeAttribute('cols');
		area.setAttribute('rows', '8');
		area.setAttribute('placeholder', 'Describe the problem: what you did, what you expected, what happened instead\u2026');
		area.classList.add('hd-c-body');
		secD.appendChild(area);
		card.appendChild(secD);

		var foot = el('div', 'hd-c-foot');
		foot.appendChild(txt('span', 'hd-c-tip', 'Tip: [b]bold[/b], [code]code[/code] and [quote]quotes[/quote] work in messages.'));
		var counter = txt('span', 'hd-c-count', '0 characters');
		area.addEventListener('input', function () { counter.textContent = area.value.length + ' characters'; });
		foot.appendChild(counter);
		var send = el('button', 'hd-send', svg('send') + '<span>Open ticket</span>');
		send.type = 'button';
		foot.appendChild(send);
		card.appendChild(foot);
		form.appendChild(card);

		function submitNow() {
			if (selTo && !toChips.some(function (x) { return x.c.classList.contains('hd-on'); })) {
				toLabel.classList.add('hd-bad');
				toastMsg('Choose who the ticket is for.');
				if (toChips[0]) { toChips[0].c.focus(); }
				return;
			}
			if (!clean(subj.value)) { subj.focus(); toastMsg('Add a subject.'); return; }
			if (typeof form.requestSubmit === 'function') { form.requestSubmit(submit); } else { submit.click(); }
		}
		send.addEventListener('click', submitNow);
		area.addEventListener('keydown', function (ev) { if ((ev.metaKey || ev.ctrlKey) && ev.key === 'Enter') { ev.preventDefault(); submitNow(); } });
		form.addEventListener('submit', function (ev) {
			if (selTo && !toChips.some(function (x) { return x.c.classList.contains('hd-on'); })) { ev.preventDefault(); ev.stopImmediatePropagation(); toLabel.classList.add('hd-bad'); toastMsg('Choose who the ticket is for.'); }
		}, true);
		void rowOf;
	}

	/* ================================================================ CONVERSATION */
	function buildThread() {
		var dataEl = doc.getElementById('kloxo-ticket-thread');
		if (!dataEl) { return; }
		var content = doc.querySelector('.div_content');
		if (!content || content.querySelector('.hd')) { return; }
		var data;
		try { data = JSON.parse(dataEl.textContent); } catch (e) { return; }
		var t = data.ticket || {}, msgs = data.msgs || [];
		var form = content.querySelector('form[name^="add_reply"]');
		var now = Math.floor(Date.now() / 1000);

		/* legacy bits to reuse */
		var tabLinks = Array.prototype.slice.call(content.querySelectorAll('.div_tab_block a'));
		var escLink = tabLinks.filter(function (a) { return /sa=escalate|frm_subaction=escalate/.test(a.getAttribute('href') || ''); })[0] || null;
		var crumbList = Array.prototype.slice.call(doc.querySelectorAll('.verb4 a')).filter(function (a) { return /frm_o_cname=ticket(&|$)/.test(a.getAttribute('href') || '') && !/frm_o_o\[1\]/.test(a.getAttribute('href') || ''); })[0];
		var listHref = crumbList ? crumbList.getAttribute('href') : '';
		if (!listHref) {
			var parts = [];
			new URLSearchParams(win.location.search).forEach(function (v, k) { if (/^frm_o_o\[0\]/.test(k)) { parts.push(encodeURIComponent(k) + '=' + encodeURIComponent(v)); } });
			listHref = '/display.php?frm_action=list&' + parts.join('&') + '&frm_o_cname=ticket';
		}

		var sec = el('section', 'hd hd-conv');

		/* header */
		var head = el('div', 'hd-th-head');
		var back = el('a', 'hd-tool hd-back', svg('back') + '<span>All tickets</span>');
		back.setAttribute('href', listHref);
		head.appendChild(back);
		var idTxt = txt('span', 'hd-th-id', 'Ticket #' + t.id);
		head.appendChild(idTxt);
		sec.appendChild(head);
		sec.appendChild(txt('h1', 'hd-th-subj', t.subject || '(no subject)'));
		var pills = el('div', 'hd-th-pills');
		pills.appendChild(statePill(t.state));
		var pp = prioPill(t.priority);
		if (pp) { pills.appendChild(pp); }
		if (t.category) { pills.appendChild(pill('hd-cat-pill', catIcon(t.category), t.category)); }
		if (t.escalated) { pills.appendChild(pill('hd-esc', 'flame', 'Escalated')); }
		sec.appendChild(pills);

		var grid = el('div', 'hd-grid');
		var main = el('div', 'hd-main-col');
		var aside = el('aside', 'hd-aside');
		grid.appendChild(main);
		grid.appendChild(aside);
		sec.appendChild(grid);

		/* timeline */
		var tl = el('ol', 'hd-tl');
		var prev = '';
		msgs.forEach(function (m, i) {
			if (i > 0 && m.state && prev && m.state !== prev) {
				var ev = el('li', 'hd-ev');
				ev.appendChild(statePill(m.state));
				ev.insertBefore(txt('span', null, 'Status changed to'), ev.firstChild);
				var evt = txt('time', 'hd-ev-t', ago(m.ts, now));
				evt.title = absTime(m.ts);
				ev.appendChild(evt);
				tl.appendChild(ev);
			}
			prev = m.state || prev;
			var li = el('li', 'hd-msg' + (m.mine ? ' hd-mine' : ''));
			li.appendChild(avatar(m.from, 'hd-av-md'));
			var bub = el('div', 'hd-bubble');
			var bh = el('div', 'hd-bh');
			bh.appendChild(txt('b', null, who(m.from)));
			if (i === 0) { bh.appendChild(txt('span', 'hd-tag', 'Opened the ticket')); }
			else if (m.mine) { bh.appendChild(txt('span', 'hd-tag', 'You')); }
			var tm = txt('time', 'hd-bt', absTime(m.ts) + ' \u00b7 ' + ago(m.ts, now));
			tm.setAttribute('datetime', new Date(m.ts * 1000).toISOString());
			bh.appendChild(tm);
			bub.appendChild(bh);
			bub.appendChild(renderBody(m.text));
			li.appendChild(bub);
			tl.appendChild(li);
		});
		if (!msgs.length) { tl.appendChild(txt('li', 'hd-none', 'No messages in this ticket yet.')); }
		main.appendChild(tl);

		/* reply composer: the legacy form's own fields */
		var replyCard = null, areaR = null;
		if (form) {
			var selSt = form.querySelector('select[name$="_state"]');
			areaR = form.querySelector('textarea[name$="_text_reason"]');
			var submit = form.querySelector('input[type="submit"]');
			if (areaR && submit) {
				Array.prototype.forEach.call(form.querySelectorAll('div[align="left"][style*="padding:10px"], div[style*="Add Reply for"]'), function (r) { r.classList.add('hd-hide'); });
				Array.prototype.forEach.call(form.children, function (c) {
					if (c.tagName === 'DIV' && ((c.querySelector('span') && /^\s*Add Reply for/.test(c.textContent)) || c.getAttribute('align') === 'center')) { c.classList.add('hd-hide'); }
				});
				replyCard = el('div', 'hd-reply');
				var rh = el('div', 'hd-r-head');
				rh.appendChild(txt('b', null, t.state === 'closed' ? 'Reply or reopen' : 'Reply'));
				var tb = el('div', 'hd-r-tools');
				[['bold', 'Bold', '[b]', '[/b]'], ['code', 'Code', '[code]', '[/code]'], ['quote', 'Quote', '[quote]', '[/quote]']].forEach(function (d) {
					var b = el('button', 'hd-fmt', svg(d[0]));
					b.type = 'button';
					b.title = d[1];
					b.setAttribute('aria-label', d[1]);
					b.addEventListener('click', function () {
						var s = areaR.selectionStart, e = areaR.selectionEnd, v = areaR.value;
						areaR.value = v.slice(0, s) + d[2] + v.slice(s, e) + d[3] + v.slice(e);
						areaR.focus();
						areaR.selectionStart = s + d[2].length;
						areaR.selectionEnd = e + d[2].length;
						areaR.dispatchEvent(new Event('input', { bubbles: true }));
					});
					tb.appendChild(b);
				});
				rh.appendChild(tb);
				replyCard.appendChild(rh);
				areaR.removeAttribute('style');
				areaR.removeAttribute('cols');
				areaR.setAttribute('rows', '6');
				areaR.setAttribute('placeholder', 'Write your reply\u2026');
				areaR.classList.add('hd-c-body');
				replyCard.appendChild(areaR);

				/* status after sending: keep (empty value = server keeps the current state) or move */
				var stSeg = null, stEls = [];
				if (selSt) {
					var keep = doc.createElement('option');
					keep.value = '';
					keep.textContent = 'Keep ' + stateInfo(t.state).label.toLowerCase();
					selSt.insertBefore(keep, selSt.firstChild);
					selSt.value = '';
					var lab = el('div', 'hd-c-label');
					lab.appendChild(txt('span', null, 'Status after sending'));
					var stHint = txt('em', null, 'stays ' + stateInfo(t.state).label.toLowerCase());
					lab.appendChild(stHint);
					replyCard.appendChild(lab);
					stSeg = el('div', 'hd-st-pick');
					var opts = Array.prototype.slice.call(selSt.options).sort(function (a, b) {
						var ia = a.value === '' ? -1 : STATE_ORDER.indexOf(a.value), ib = b.value === '' ? -1 : STATE_ORDER.indexOf(b.value);
						return ia - ib;
					});
					opts.forEach(function (o) {
						var info = o.value === '' ? { label: o.textContent, tone: stateInfo(t.state).tone, hint: 'stays ' + stateInfo(t.state).label.toLowerCase() } : stateInfo(o.value);
						var b = el('button', 'hd-stb hd-st-' + info.tone + (o.value === '' ? ' hd-stb-on' : ''), '<i class="hd-dot"></i>');
						b.type = 'button';
						b.setAttribute('data-v', o.value);
						b.appendChild(txt('span', null, o.value === '' ? o.textContent : info.label));
						b.addEventListener('click', function () {
							stEls.forEach(function (x) { x.classList.remove('hd-stb-on'); });
							b.classList.add('hd-stb-on');
							selSt.value = o.value;
							selSt.dispatchEvent(new Event('change', { bubbles: true }));
							stHint.textContent = o.value === '' ? info.hint : 'becomes ' + info.label.toLowerCase();
						});
						stEls.push(b);
						stSeg.appendChild(b);
					});
					replyCard.appendChild(stSeg);
				}
				var rf = el('div', 'hd-c-foot');
				var cnt = txt('span', 'hd-c-count', '0 characters');
				areaR.addEventListener('input', function () { cnt.textContent = areaR.value.length + ' characters'; });
				rf.appendChild(txt('span', 'hd-c-tip', 'Ctrl/Cmd + Enter sends'));
				rf.appendChild(cnt);
				var send = el('button', 'hd-send', svg('send') + '<span>Send reply</span>');
				send.type = 'button';
				rf.appendChild(send);
				replyCard.appendChild(rf);
				form.appendChild(replyCard);
				var sending = false;
				var go = function () {
					if (sending) { return; }
					if (!clean(areaR.value)) { areaR.focus(); toastMsg('Write a reply first.'); return; }
					sending = true;
					send.disabled = true;
					if (typeof form.requestSubmit === 'function') { form.requestSubmit(submit); } else { submit.click(); }
				};
				send.addEventListener('click', go);
				areaR.addEventListener('keydown', function (ev) { if ((ev.metaKey || ev.ctrlKey) && ev.key === 'Enter') { ev.preventDefault(); go(); } });
				form.addEventListener('submit', function (ev) {
					if (form.getAttribute('data-hd-sent') === '1') { ev.preventDefault(); ev.stopImmediatePropagation(); return; }
					form.setAttribute('data-hd-sent', '1');
					sending = true;
					send.disabled = true;
				}, true);
				var wrapF = el('div', 'hd-reply-wrap');
				form.parentNode.insertBefore(wrapF, form);
				wrapF.appendChild(form);
				main.appendChild(wrapF);
				form.classList.add('hd-form');
				win.AtlasHelpdesk.pickState = function (v) {
					stEls.forEach(function (x) { if (x.getAttribute('data-v') === v) { x.click(); } });
				};
			}
		}

		/* details sidebar */
		var card = el('div', 'hd-side-card');
		card.appendChild(txt('h4', null, 'Details'));
		var dl = el('dl', 'hd-dl');
		function row(k, v, node) {
			dl.appendChild(txt('dt', null, k));
			var dd = el('dd');
			if (node) { dd.appendChild(node); } else { dd.textContent = v; }
			dl.appendChild(dd);
		}
		function person(name) {
			var s = el('span', 'hd-who');
			s.appendChild(avatar(name, 'hd-av-sm'));
			s.appendChild(txt('span', null, who(name)));
			return s;
		}
		row('Status', '', statePill(t.state));
		var ppr = prioPill(t.priority);
		row('Priority', ppr ? '' : 'Not set', ppr);
		row('Category', t.category || 'None');
		row('Opened by', '', person(t.from));
		row('Assigned to', '', person(t.to));
		row('Opened', absTime(t.created));
		row('Last activity', ago(t.ts, now));
		row('Replies', String(Math.max(0, msgs.length - 1)));
		if (t.escalated) { row('Escalated', 'Yes'); }
		card.appendChild(dl);
		aside.appendChild(card);

		var acts = el('div', 'hd-side-card hd-acts');
		acts.appendChild(txt('h4', null, 'Actions'));
		if (areaR) {
			var rep = el('button', 'hd-tool', svg('chat') + '<span>Write a reply</span>');
			rep.type = 'button';
			rep.addEventListener('click', function () { areaR.focus(); if (areaR.scrollIntoView) { areaR.scrollIntoView({ block: 'center', behavior: 'smooth' }); } });
			acts.appendChild(rep);
			if (t.state !== 'fixed' && t.state !== 'closed' && win.AtlasHelpdesk.pickState) {
				var fix = el('button', 'hd-tool hd-ok', svg('check') + '<span>Reply &amp; mark fixed</span>');
				fix.type = 'button';
				fix.addEventListener('click', function () { win.AtlasHelpdesk.pickState('fixed'); areaR.focus(); if (areaR.scrollIntoView) { areaR.scrollIntoView({ block: 'center', behavior: 'smooth' }); } });
				acts.appendChild(fix);
			} else if ((t.state === 'closed' || t.state === 'fixed') && win.AtlasHelpdesk.pickState) {
				var reo = el('button', 'hd-tool', svg('refresh') + '<span>Reopen with a reply</span>');
				reo.type = 'button';
				reo.addEventListener('click', function () { win.AtlasHelpdesk.pickState('open'); areaR.focus(); if (areaR.scrollIntoView) { areaR.scrollIntoView({ block: 'center', behavior: 'smooth' }); } });
				acts.appendChild(reo);
			}
		}
		if (escLink) {
			var esc = el('a', 'hd-tool hd-warn', svg('flame') + '<span>Escalate</span>');
			esc.setAttribute('href', escLink.getAttribute('href'));
			acts.appendChild(esc);
		}
		aside.appendChild(acts);

		/* insert after the crumb/tabs; hide the legacy page parts (kept in the DOM) */
		var tbl = content.querySelector(':scope > table.tbl_content_content');
		var host = tbl ? tbl.querySelector('td.td_top_align') || tbl : content;
		var keepEls = [sec];
		host.insertBefore(sec, host.firstChild);
		hideSiblings(host, keepEls);
		var tabs = content.querySelector(':scope > .div_tab_block');
		if (tabs) { tabs.classList.add('hd-hide'); }
		content.classList.add('at-hd');
		doc.documentElement.classList.add('at-hdk');
	}

	/* the Add Reply / New ticket forms on their own pages (no data island): light restyle only */
	function run() {
		if (!doc.body || !doc.body.classList.contains('atlas')) { return; }
		try { buildBoard(); } catch (e) { doc.documentElement.setAttribute('data-at-error-hd', String(e && e.message)); }
		try { buildThread(); } catch (e) { doc.documentElement.setAttribute('data-at-error-hdt', String(e && e.message)); }
	}
	if (doc.readyState === 'loading') { doc.addEventListener('DOMContentLoaded', function () { win.setTimeout(run, 0); }); }
	else { win.setTimeout(run, 0); }
})();
