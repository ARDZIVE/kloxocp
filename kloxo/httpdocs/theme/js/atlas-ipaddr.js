/*
 * Atlas "IP Addresses": one page for the address list and the Re Read IPaddress action.
 *
 * Rebuilds the legacy IP Addresses list (Ipaddress list under a server) as a hero, a sync strip and
 * address cards grouped by network interface. The legacy table and toolbar stay in the DOM (hidden)
 * and the Re Read IPaddress POST form printed next to it (CSRF token) is what the button submits, so
 * nothing posts differently. If anything here throws, the legacy list stays as it was and the error is
 * written to html[data-at-error-ip].
 *
 * Data: JSON island #kloxo-ip-board printed by Ipaddress::printListExtra (plain data, JSON_HEX_*).
 * All server text is inserted with textContent; never as HTML.
 *
 * Copyright (C) 2026 Kloxo CP contributors. GNU Affero General Public License v3 or later.
 */
(function () {
	'use strict';
	var win = window, doc = document;
	if (win.AtlasIpaddr) { return; }
	win.AtlasIpaddr = { version: 1 };

	function el(tag, cls, html) {
		var n = doc.createElement(tag);
		if (cls) { n.className = cls; }
		if (html != null) { n.innerHTML = html; }   // only ever static markup from this file
		return n;
	}
	function txt(tag, cls, text) { var n = el(tag, cls); n.textContent = text == null ? '' : String(text); return n; }

	var IC = {
		globe: '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.6 2.8 3.9 5.8 3.9 9s-1.3 6.2-3.9 9c-2.6-2.8-3.9-5.8-3.9-9S9.4 5.8 12 3z"/>',
		refresh: '<path d="M20 12a8 8 0 1 1-2.3-5.7M20 4v4h-4"/>',
		copy: '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V6a2 2 0 0 1 2-2h9"/>',
		check: '<path d="m5 12 4 4 10-10"/>',
		search: '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>',
		pen: '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13.5 6.5 4 4"/>',
		trash: '<path d="M3 6h18M8 6V4h8v2"/><path d="M6 6l1 14h10l1-14"/>',
		plug: '<path d="M9 3v5M15 3v5M6 8h12v3a6 6 0 0 1-12 0zM12 17v4"/>',
		route: '<circle cx="6" cy="18" r="2.2"/><circle cx="18" cy="6" r="2.2"/><path d="M8 18h7a3 3 0 0 0 0-6H9a3 3 0 0 1 0-6h7"/>',
		layers: '<path d="m12 3 9 5-9 5-9-5z"/><path d="m3 13 9 5 9-5"/>',
		user: '<circle cx="12" cy="8" r="3.5"/><path d="M5 20c.6-4 3.2-6 7-6s6.4 2 7 6"/>',
		shield: '<path d="M12 3 5 6v5c0 4.5 3 8 7 10 4-2 7-5.5 7-10V6z"/><path d="m9 12 2.2 2.2L15.5 10"/>',
		alert: '<path d="M12 3 2 20h20z"/><path d="M12 10v4M12 17.5v.5"/>',
		plus: '<path d="M12 5v14M5 12h14"/>',
		minus: '<path d="M5 12h14"/>',
		info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 7.5v.5"/>'
	};
	function svg(name, cls) {
		return '<svg class="' + (cls || 'ip-ic') + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (IC[name] || IC.globe) + '</svg>';
	}
	function plural(n, one, many) { return n + ' ' + (n === 1 ? one : many); }

	function hideSiblings(host, keep) {
		Array.prototype.forEach.call(host.children, function (c) {
			if (keep.indexOf(c) < 0 && c.tagName !== 'SCRIPT' && c.tagName !== 'STYLE') { c.classList.add('ip-hide'); }
		});
	}

	function copyText(s, done) {
		function fallback() {
			try {
				var t = el('textarea');
				t.value = s;
				t.setAttribute('readonly', '');
				t.style.cssText = 'position:fixed;left:-999px;top:0;opacity:0';
				doc.body.appendChild(t);
				t.select();
				var ok = doc.execCommand('copy');
				doc.body.removeChild(t);
				done(!!ok);
			} catch (e) { done(false); }
		}
		if (win.navigator && win.navigator.clipboard && win.isSecureContext) {
			win.navigator.clipboard.writeText(s).then(function () { done(true); }, fallback);
		} else { fallback(); }
	}

	function build() {
		var dataEl = doc.getElementById('kloxo-ip-board');
		if (!dataEl) { return; }
		var content = doc.querySelector('.div_content');
		if (!content || content.querySelector('.ip')) { return; }
		var data;
		try { data = JSON.parse(dataEl.textContent); } catch (e) { return; }
		var items = data.items || [];
		var drift = data.drift || { checked: false, 'new': [], gone: [] };
		var server = data.server || '';

		/* legacy bits that keep working: Re Read form, row links, row checkboxes, delete link */
		var reread = doc.getElementById('kloxo-ip-reread');
		var canReread = !!(data.canReread && reread);
		var toolBlock = Array.prototype.slice.call(content.querySelectorAll('.div_showhide')).filter(function (b) { return b.querySelector('form[name="formipaddress_delete"]'); })[0] || null;
		var delLink = toolBlock ? toolBlock.querySelector('form[name="formipaddress_delete"] a.button') : null;
		var legacy = {};
		Array.prototype.forEach.call(content.querySelectorAll('tr[id^="tr"]'), function (tr) {
			var cb = tr.querySelector('input[type="checkbox"]');
			var a = tr.querySelector('a.insidelist[href]');
			if (cb) { legacy[cb.value] = { cb: cb, href: a ? a.getAttribute('href') : '' }; }
		});
		var canDelete = data.admin === true && !!delLink && Object.keys(legacy).some(function (k) { return !legacy[k].cb.disabled; });

		var sec = el('section', 'ip');
		var drifted = drift.checked && (drift['new'].length || drift.gone.length);

		/* ---------- hero ---------- */
		var ifaces = {};
		var allDevs = {};
		items.forEach(function (i) { allDevs[i.dev] = true; });
		items.forEach(function (i) {
			var m = /^(.+)-\d+$/.exec(i.dev);
			ifaces[(m && allDevs[m[1]]) ? m[1] : i.dev] = true;
		});
		var nIf = Object.keys(ifaces).length;
		var nUsed = items.filter(function (i) { return i.sites > 0; }).length;
		var nExcl = items.filter(function (i) { return i.client; }).length;

		var hero = el('div', 'bk-hero ip-hero',
			'<div class="bk-hero-top"><div class="bk-hero-badge">' + svg('globe', 'bk-ic') + '</div>' +
			'<div class="bk-hero-txt"><h2>IP Addresses</h2><p></p></div><div class="ip-hero-act"></div></div><div class="bk-chips"></div>');
		var heroP = hero.querySelector('p');
		heroP.textContent = canReread
			? 'The addresses ' + (server || 'this server') + ' answers on. Sites, DNS and mail pick from this list; re-read it after the network changes.'
			: 'The addresses assigned to you. Sites, DNS and mail use these.';
		var chips = hero.querySelector('.bk-chips');
		var cl = [['Addresses', items.length, items.length > 0], ['Interfaces', nIf, false], ['Used by sites', nUsed, nUsed > 0]];
		if (data.admin) { cl.push(['Exclusive', nExcl, false]); }
		cl.forEach(function (c) {
			var d = el('div', 'bk-chip' + (c[2] ? ' bk-on' : ''));
			d.appendChild(txt('em', null, c[0]));
			d.appendChild(txt('b', null, String(c[1])));
			chips.appendChild(d);
		});

		var rrBtn = null;
		function makeReread(extraCls) {
			var b = el('button', 'ip-btn ' + (extraCls || ''), svg('refresh') + '<span>Re-read from server</span>');
			b.type = 'button';
			b.setAttribute('data-kloxo-nobusy', '');
			b.addEventListener('click', function () {
				if (b.disabled) { return; }
				var all = sec.querySelectorAll('.ip-reread-btn');
				Array.prototype.forEach.call(all, function (x) { x.disabled = true; x.classList.add('ip-spin'); var s = x.querySelector('span'); if (s) { s.textContent = 'Reading…'; } });
				try {
					var sub = reread.querySelector('button[type="submit"]');
					if (reread.requestSubmit) { reread.requestSubmit(sub || undefined); } else { reread.submit(); }
				} catch (e) { reread.submit(); }
			});
			b.classList.add('ip-reread-btn');
			return b;
		}
		if (canReread) {
			rrBtn = makeReread('ip-btn-hero');
			hero.querySelector('.ip-hero-act').appendChild(rrBtn);
		}
		sec.appendChild(hero);

		/* ---------- sync strip ---------- */
		if (canReread) {
			var strip = el('div', 'ip-strip ' + (drifted ? 'ip-strip-warn' : (drift.checked ? 'ip-strip-ok' : 'ip-strip-info')));
			strip.appendChild(el('span', 'ip-strip-ico', svg(drifted ? 'alert' : (drift.checked ? 'shield' : 'info'))));
			var body = el('div', 'ip-strip-body');
			if (drifted) {
				body.appendChild(txt('b', null, plural(drift['new'].length + drift.gone.length, 'change', 'changes') + ' on the server'));
				body.appendChild(txt('span', null, ' since the panel last read the network interfaces.'));
				var lst = el('div', 'ip-strip-list');
				drift['new'].forEach(function (n) {
					var c = el('span', 'ip-tag ip-tag-new', svg('plus'));
					c.appendChild(txt('code', null, n.ip));
					c.appendChild(txt('small', null, n.dev));
					lst.appendChild(c);
				});
				drift.gone.forEach(function (n) {
					var c = el('span', 'ip-tag ip-tag-gone', svg('minus'));
					c.appendChild(txt('code', null, n.ip));
					c.appendChild(txt('small', null, n.dev));
					lst.appendChild(c);
				});
				body.appendChild(lst);
			} else if (drift.checked) {
				body.appendChild(txt('b', null, 'In sync'));
				body.appendChild(txt('span', null, ' — the list matches the addresses the server has right now.'));
			} else {
				body.appendChild(txt('b', null, 'Read from the server'));
				body.appendChild(txt('span', null, ' — use Re-read to pull the current interfaces and addresses into the panel.'));
			}
			strip.appendChild(body);
			sec.appendChild(strip);
		}

		/* ---------- toolbar ---------- */
		var cur = 'all';
		var bar = el('div', 'ip-bar');
		var seg = el('div', 'ip-seg');
		var segDefs = [['all', 'All', items.length], ['used', 'In use', nUsed], ['free', 'Free', items.length - nUsed]];
		if (data.admin && nExcl > 0) { segDefs.push(['excl', 'Exclusive', nExcl]); }
		segDefs.forEach(function (f) {
			var b = el('button', 'ip-seg-b' + (f[0] === cur ? ' ip-seg-on' : ''));
			b.type = 'button';
			b.setAttribute('data-f', f[0]);
			b.appendChild(txt('span', null, f[1]));
			b.appendChild(txt('i', null, f[2]));
			seg.appendChild(b);
		});
		bar.appendChild(seg);
		var sbox = el('label', 'ip-search', svg('search'));
		var sin = el('input');
		sin.type = 'search';
		sin.placeholder = 'Search address, interface, gateway…';
		sin.setAttribute('aria-label', 'Search addresses');
		sbox.appendChild(sin);
		bar.appendChild(sbox);
		var delBtn = null;
		if (canDelete) {
			delBtn = el('button', 'ip-tool ip-danger', svg('trash') + '<span>Delete selected</span>');
			delBtn.type = 'button';
			delBtn.hidden = true;
			delBtn.addEventListener('click', function () { delLink.click(); });
			bar.appendChild(delBtn);
		}
		if (items.length) { sec.appendChild(bar); }

		/* ---------- groups ---------- */
		var listWrap = el('div', 'ip-groups');
		sec.appendChild(listWrap);
		var empty = el('div', 'ip-empty');
		empty.hidden = true;
		sec.appendChild(empty);

		function field(label, icon, valueNode) {
			var f = el('div', 'ip-f');
			f.appendChild(el('span', 'ip-f-k', svg(icon) + '<em></em>'));
			f.querySelector('em').textContent = label;
			var v = el('div', 'ip-f-v');
			v.appendChild(valueNode);
			f.appendChild(v);
			return f;
		}
		function pill(cls, text, icon) {
			var p = el('span', 'ip-pill ' + cls, icon ? svg(icon) : '');
			p.appendChild(doc.createTextNode(text));
			return p;
		}
		function dim(s) { return txt('span', 'ip-dim', s); }

		function card(i) {
			var c = el('div', 'ip-card');
			c.setAttribute('data-ip', i.ip);
			var lg = legacy[i.id];
			if (data.admin === true && lg && !lg.cb.disabled) {
				var lab = el('label', 'ip-sel');
				var cb = el('input');
				cb.type = 'checkbox';
				cb.setAttribute('aria-label', 'Select ' + i.ip);
				lab.appendChild(cb);
				lab.appendChild(el('span', 'ip-tick', svg('check')));
				cb.addEventListener('change', function () { lg.cb.checked = cb.checked; c.classList.toggle('ip-checked', cb.checked); updateSel(); });
				c.appendChild(lab);
				c.classList.add('ip-selectable');
			}
			var main = el('div', 'ip-main');
			var addr = el('div', 'ip-addr');
			addr.appendChild(txt('code', 'ip-code', i.ip));
			var cp = el('button', 'ip-copy', svg('copy'));
			cp.type = 'button';
			cp.title = 'Copy ' + i.ip;
			cp.setAttribute('aria-label', 'Copy ' + i.ip);
			cp.setAttribute('data-kloxo-nobusy', '');
			cp.addEventListener('click', function () {
				copyText(i.ip, function (ok) {
					cp.innerHTML = svg(ok ? 'check' : 'alert');
					cp.classList.toggle('ip-copied', ok);
					win.setTimeout(function () { cp.innerHTML = svg('copy'); cp.classList.remove('ip-copied'); }, 1400);
				});
			});
			addr.appendChild(cp);
			var badges = el('div', 'ip-badges');
			badges.appendChild(i.status === 'on' ? pill('ip-p-ok', 'Active', null) : pill('ip-p-off', 'Disabled', null));
			if (i.sites > 0) { badges.appendChild(pill('ip-p-acc', plural(i.sites, 'site', 'sites'), 'layers')); }
			else { badges.appendChild(pill('ip-p-mute', 'Free', null)); }
			if (data.admin) { badges.appendChild(i.client ? pill('ip-p-warn', i.client, 'user') : pill('ip-p-mute', 'Shared', null)); }
			addr.appendChild(badges);
			main.appendChild(addr);

			var grid = el('div', 'ip-grid');
			grid.appendChild(field('Netmask', 'plug', i.mask ? (function () {
				var s = el('span', 'ip-mono');
				s.textContent = i.mask;
				if (i.cidr !== null && i.cidr !== undefined) { s.appendChild(txt('small', 'ip-cidr', '/' + i.cidr)); }
				return s;
			})() : dim('—')));
			grid.appendChild(field('Gateway', 'route', i.gw ? txt('span', 'ip-mono', i.gw) : dim('—')));
			grid.appendChild(field('Type', 'globe', txt('span', null, [i.itype, i.bproto].filter(Boolean).join(' · ') || '—')));
			if (i.sync && i.sync !== server) { grid.appendChild(field('Server', 'layers', txt('span', null, i.sync))); }
			main.appendChild(grid);
			c.appendChild(main);

			if (data.admin === true && lg && lg.href) {
				var ed = el('a', 'ip-edit', svg('pen') + '<span>Edit</span>');
				ed.setAttribute('href', lg.href);
				ed.title = 'Edit ' + i.ip;
				c.appendChild(ed);
			}
			return c;
		}

		/* aliases are stored as ens160-1, ens160-2: they group under ens160 when that interface is listed */
		var devs = {};
		items.forEach(function (i) { devs[i.dev] = true; });
		function groupOf(dev) {
			var m = /^(.+)-\d+$/.exec(dev);
			return (m && devs[m[1]]) ? m[1] : dev;
		}
		var groups = {};
		var order = [];
		items.forEach(function (i) {
			var g = groupOf(i.dev);
			if (!groups[g]) { groups[g] = []; order.push(g); }
			groups[g].push(i);
		});

		var groupEls = [];
		function addGroup(name, list, opts) {
			var g = el('section', 'ip-group' + (opts && opts.cls ? ' ' + opts.cls : ''));
			var head = el('div', 'ip-ghead');
			head.appendChild(el('span', 'ip-gico', svg(opts && opts.icon ? opts.icon : 'plug')));
			head.appendChild(txt('h3', null, name));
			var cnt = txt('span', 'ip-gcount', '');
			head.appendChild(cnt);
			if (opts && opts.note) { head.appendChild(txt('span', 'ip-gnote', opts.note)); }
			g.appendChild(head);
			var body = el('div', 'ip-gbody');
			g.appendChild(body);
			var cards = [];
			list.forEach(function (i) {
				var c = opts && opts.make ? opts.make(i) : card(i);
				c._item = i;
				body.appendChild(c);
				cards.push(c);
			});
			listWrap.appendChild(g);
			groupEls.push({ el: g, cards: cards, count: cnt, total: list.length });
		}

		if (drift.checked && drift['new'].length) {
			addGroup('Found on the server', drift['new'].map(function (n) { return { ip: n.ip, dev: n.dev, mask: n.mask }; }), {
				cls: 'ip-group-new', icon: 'plus', note: 'Not in the panel yet — Re-read to add them.',
				make: function (n) {
					var c = el('div', 'ip-card ip-card-new');
					c.setAttribute('data-ip', n.ip);
					var main = el('div', 'ip-main');
					var addr = el('div', 'ip-addr');
					addr.appendChild(txt('code', 'ip-code', n.ip));
					addr.appendChild(el('div', 'ip-badges')).appendChild(pill('ip-p-acc', 'New · ' + n.dev, 'plus'));
					main.appendChild(addr);
					c.appendChild(main);
					return c;
				}
			});
		}
		order.forEach(function (d) {
			addGroup(d, groups[d], { icon: 'plug' });
		});
		if (drift.checked && drift.gone.length) {
			var goneSet = {};
			drift.gone.forEach(function (g) { goneSet[g.ip] = true; });
			Array.prototype.forEach.call(listWrap.querySelectorAll('.ip-card[data-ip]'), function (c) {
				if (goneSet[c.getAttribute('data-ip')] && !c.classList.contains('ip-card-new')) {
					c.classList.add('ip-card-gone');
					var b = c.querySelector('.ip-badges');
					if (b) { b.appendChild(pill('ip-p-bad', 'Not on server', 'minus')); }
				}
			});
		}

		/* ---------- filtering ---------- */
		function visible(i) {
			if (cur === 'used' && !(i.sites > 0)) { return false; }
			if (cur === 'free' && i.sites > 0) { return false; }
			if (cur === 'excl' && !i.client) { return false; }
			var q = sin.value.trim().toLowerCase();
			if (q) {
				var hay = [i.ip, i.dev, i.mask, i.gw, i.itype, i.client, i.bproto].join(' ').toLowerCase();
				if (hay.indexOf(q) < 0) { return false; }
			}
			return true;
		}
		function apply() {
			var shown = 0;
			groupEls.forEach(function (g) {
				var n = 0;
				g.cards.forEach(function (c) {
					var show = g.el.classList.contains('ip-group-new') ? (!sin.value.trim() || c._item.ip.indexOf(sin.value.trim()) >= 0) && cur === 'all' : visible(c._item);
					c.hidden = !show;
					if (show) { n++; }
				});
				g.el.hidden = n === 0;
				g.count.textContent = plural(n, 'address', 'addresses');
				shown += n;
			});
			empty.hidden = shown !== 0;
			if (!empty.hidden) {
				empty.textContent = '';
				if (!items.length) {
					empty.appendChild(el('div', 'ip-empty-ico', svg('globe')));
					empty.appendChild(txt('h3', null, 'No addresses yet'));
					empty.appendChild(txt('p', null, canReread ? 'Read the network interfaces of this server to fill the list.' : 'No address has been assigned to you.'));
					if (canReread) { empty.appendChild(makeReread('ip-btn-soft')); }
				} else {
					empty.appendChild(el('div', 'ip-empty-ico', svg('search')));
					empty.appendChild(txt('h3', null, 'Nothing matches'));
					empty.appendChild(txt('p', null, 'Try another filter or clear the search.'));
				}
			}
		}
		seg.addEventListener('click', function (ev) {
			var b = ev.target.closest ? ev.target.closest('.ip-seg-b') : null;
			if (!b) { return; }
			cur = b.getAttribute('data-f');
			Array.prototype.forEach.call(seg.children, function (x) { x.classList.toggle('ip-seg-on', x === b); });
			apply();
		});
		sin.addEventListener('input', apply);

		function updateSel() {
			if (!delBtn) { return; }
			var n = listWrap.querySelectorAll('.ip-card.ip-checked').length;
			delBtn.hidden = n === 0;
			delBtn.querySelector('span').textContent = 'Delete selected (' + n + ')';
		}

		/* ---------- mount: legacy page parts are hidden, not removed ---------- */
		var tbl = content.querySelector(':scope > table.tbl_content_content');
		var host = tbl ? (tbl.querySelector('td.td_top_align') || tbl) : content;
		host.insertBefore(sec, host.firstChild);
		hideSiblings(host, [sec]);
		if (reread) { reread.classList.add('ip-hide'); }
		apply();
		content.classList.add('at-ip');
		doc.documentElement.classList.add('at-ipk');
		win.AtlasIpaddr.ready = true;
	}

	function run() {
		if (!doc.body || !doc.body.classList.contains('atlas')) { return; }
		try { build(); } catch (e) { doc.documentElement.setAttribute('data-at-error-ip', String(e && e.message)); }
	}
	if (doc.readyState === 'loading') { doc.addEventListener('DOMContentLoaded', function () { win.setTimeout(run, 0); }); }
	else { win.setTimeout(run, 0); }
})();
