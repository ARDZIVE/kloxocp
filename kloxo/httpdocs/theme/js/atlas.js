/*
 * Kloxo CP "Atlas" chrome.
 *
 * The server still prints the legacy menu, status chips and pages. This script reads that
 * menu DOM and builds the Atlas navigation from it (floating dock + popover menu, phone
 * bottom bar, command palette, help and logout dialogs, theme switch) and adds small
 * responsive helpers. Nothing here talks to the server; every action just clicks the
 * original anchor, so permissions, CSRF forms and post-links behave exactly as before.
 *
 * Loaded in <head> (theme + at-js flag apply before first paint). AtlasChrome.boot() is
 * called right after the header markup; AtlasChrome.enhance() runs at DOMContentLoaded.
 * If anything throws while building, the at-js flag is removed and the legacy menu stays.
 */
(function (win, doc) {
	'use strict';

	if (win.AtlasChrome) {
		return;
	}

	var root = doc.documentElement;
	var THEME_KEY = 'kloxo-theme';
	var PINS_KEY = 'kloxo-atlas-recent';

	root.classList.add('at-js');

	/* ------------------------------------------------------------ theme */
	function storedTheme() {
		try { return win.localStorage.getItem(THEME_KEY); } catch (e) { return null; }
	}
	function applyTheme(t) {
		if (t === 'light' || t === 'dark') {
			root.setAttribute('data-theme', t);
		} else {
			root.removeAttribute('data-theme');
		}
	}
	function isDark() {
		var t = root.getAttribute('data-theme');
		if (t) { return t === 'dark'; }
		return !!(win.matchMedia && win.matchMedia('(prefers-color-scheme: dark)').matches);
	}
	function toggleTheme() {
		var next = isDark() ? 'light' : 'dark';
		try { win.localStorage.setItem(THEME_KEY, next); } catch (e) { /* private mode */ }
		applyTheme(next);
	}
	applyTheme(storedTheme());

	/* ------------------------------------------------------------ icons */
	var P = {
		home: '<path d="M3 11.5 12 4l9 7.5"/><path d="M5 10v10h14V10"/><path d="M10 20v-6h4v6"/>',
		users: '<circle cx="9" cy="8" r="3.2"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6"/><circle cx="17" cy="9" r="2.4"/><path d="M17 14.5c2.4 0 4 1.8 4 4.5"/>',
		layers: '<path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="m3 13 9 5 9-5"/>',
		sliders: '<path d="M4 7h10M18 7h2M4 17h2M10 17h10"/><circle cx="16" cy="7" r="2"/><circle cx="8" cy="17" r="2"/>',
		server: '<rect x="3" y="4" width="18" height="7" rx="2"/><rect x="3" y="13" width="18" height="7" rx="2"/><path d="M7 7.5h.01M7 16.5h.01"/>',
		shield: '<path d="M12 3 4.5 6v5.5c0 4.6 3.1 8.2 7.5 9.5 4.4-1.3 7.5-4.9 7.5-9.5V6L12 3Z"/><path d="m9 12 2 2 4-4"/>',
		db: '<ellipse cx="12" cy="6" rx="8" ry="3"/><path d="M4 6v6c0 1.7 3.6 3 8 3s8-1.3 8-3V6"/><path d="M4 12v6c0 1.7 3.6 3 8 3s8-1.3 8-3v-6"/>',
		tasks: '<path d="M9 6h11M9 12h11M9 18h11"/><path d="m3.5 6 1 1 2-2M3.5 12l1 1 2-2M3.5 18l1 1 2-2"/>',
		search: '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
		sun: '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
		moon: '<path d="M20 14.5A8 8 0 0 1 9.5 4 8 8 0 1 0 20 14.5Z"/>',
		help: '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.2a2.7 2.7 0 0 1 5.2 1c0 1.8-2.7 2.3-2.7 4"/><path d="M12 17.5h.01"/>',
		logout: '<path d="M9 4H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h4"/><path d="m16 8 4 4-4 4M20 12H9"/>',
		grid: '<rect x="4" y="4" width="6.5" height="6.5" rx="1.5"/><rect x="13.5" y="4" width="6.5" height="6.5" rx="1.5"/><rect x="4" y="13.5" width="6.5" height="6.5" rx="1.5"/><rect x="13.5" y="13.5" width="6.5" height="6.5" rx="1.5"/>',
		mail: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3.5 7 8.5 6 8.5-6"/>',
		ticket: '<path d="M3 9a2 2 0 0 0 0 6v3h18v-3a2 2 0 0 1 0-6V6H3v3Z"/><path d="M13 6v12"/>',
		arrow: '<path d="M5 12h14M13 6l6 6-6 6"/>',
		brand: '<path d="M12 3 20 7.5v9L12 21l-8-4.5v-9L12 3Z"/><path d="M4.5 7.7 12 12l7.5-4.3M12 12v8.5"/>',
		link: '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>'
	};
	function ic(name, cls) {
		return '<svg viewBox="0 0 24 24" aria-hidden="true"' + (cls ? ' class="' + cls + '"' : '') + '>' + (P[name] || P.link) + '</svg>';
	}
	var SECTION_ICON = {
		home: 'home', administration: 'users', resource: 'layers', advanced: 'sliders',
		server: 'server', security: 'shield', basic: 'db', task: 'tasks'
	};

	/* ------------------------------------------------------------ small dom helpers */
	function el(tag, cls, html) {
		var n = doc.createElement(tag);
		if (cls) { n.className = cls; }
		if (html != null) { n.innerHTML = html; }
		return n;
	}
	function clean(s) {
		return String(s == null ? '' : s).replace(/[\u00bb\u00a0]/g, ' ').replace(/\s+/g, ' ').trim();
	}
	function esc(s) {
		return String(s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}
	function realHref(a) {
		var h = a ? (a.getAttribute('href') || '') : '';
		if (h === '' || h === '#' || /^javascript/i.test(h)) { return ''; }
		return a.href;
	}

	/* ------------------------------------------------------------ menu model */
	var model = { sections: [], help: null, logout: null, logoutMsg: '' };

	function collectEntries(container, group) {
		var cur = { loose: '', links: [] };
		function flush() {
			var loose = clean(cur.loose);
			var links = cur.links;
			cur = { loose: '', links: [] };
			if (!links.length) { return; }
			if (loose === '') {
				links.forEach(function (a) {
					var t = clean(a.textContent);
					if (t) { group.items.push({ label: t, a: a, scopes: [] }); }
				});
				return;
			}
			group.items.push({ label: loose, a: links[0], scopes: links.map(function (a) { return { label: clean(a.textContent), a: a }; }) });
		}
		function walk(parent) {
			Array.prototype.forEach.call(parent.childNodes, function (n) {
				if (n.nodeType === 3) {
					cur.loose += n.nodeValue;
				} else if (n.nodeType === 1) {
					var tg = n.tagName;
					if (tg === 'BR') {
						flush();
					} else if (tg === 'A') {
						cur.links.push(n);
					} else if (tg === 'FORM') {
						Array.prototype.forEach.call(n.querySelectorAll('a'), function (a) { cur.links.push(a); });
					} else if (tg !== 'SCRIPT' && tg !== 'STYLE') {
						walk(n);
					}
				}
			});
		}
		walk(container);
		flush();
	}

	function parseLeft(left, sec) {
		var group = null;
		var nodes = Array.prototype.slice.call(left.childNodes);
		nodes.forEach(function (n) {
			if (n.nodeType !== 1) {
				if (n.nodeType === 3 && clean(n.nodeValue)) {
					if (!group) { group = { title: '', items: [] }; sec.groups.push(group); }
					// loose text outside .dropmenu: gather with following links in one pass below
				}
				return;
			}
			if (n.tagName === 'B') {
				group = { title: clean(n.textContent), items: [] };
				sec.groups.push(group);
			} else if (n.classList.contains('dropmenu')) {
				if (!group) { group = { title: '', items: [] }; sec.groups.push(group); }
				collectEntries(n, group);
			}
		});
		if (!sec.groups.length || sec.groups.every(function (g) { return !g.items.length; })) {
			// no <b>/.dropmenu structure (e.g. non-admin Home crumb): treat the whole block as one group
			var g = { title: '', items: [] };
			collectEntries(left, g);
			if (g.items.length) {
				sec.groups = [g];
			}
		}
	}

	function parseMenu() {
		var list = doc.querySelector('#menu_div .div_menu_left > ul');
		var m = { sections: [], help: null, logout: null, logoutMsg: '' };
		if (list) {
			Array.prototype.forEach.call(list.children, function (li) {
				if (li.tagName !== 'LI' || li.classList.contains('separator')) { return; }
				var a = null;
				Array.prototype.forEach.call(li.children, function (c) { if (!a && c.tagName === 'A') { a = c; } });
				if (!a) { return; }
				var key = li.getAttribute('data-at') || '';
				var sec = { key: key, label: clean(a.textContent), href: realHref(a), a: a, groups: [] };
				Array.prototype.forEach.call(li.children, function (c) {
					if (c.classList && (c.classList.contains('drop') || c.classList.contains('drop2'))) {
						Array.prototype.forEach.call(c.children, function (l) {
							if (l.classList.contains('left')) { parseLeft(l, sec); }
						});
					}
				});
				sec.groups = sec.groups.filter(function (g) { return g.items.length; });
				m.sections.push(sec);
			});
		}
		var right = doc.querySelectorAll('#menu_div .div_menu_right a');
		if (right.length) {
			m.help = { label: clean(right[0].textContent) || 'Help', a: right[0] };
		}
		if (right.length > 1) {
			var lg = right[1];
			var mm = /confirm\('([^']*)'\)/.exec(lg.getAttribute('href') || '');
			m.logout = { label: clean(lg.textContent) || 'Logout', a: lg };
			m.logoutMsg = mm ? mm[1] : '';
		}
		return m;
	}

	/* ------------------------------------------------------------ layers */
	var layer = null, scrim = null, fly = null, pal = null, dlg = null, dock = null, bnav = null;
	var openSec = -1;
	var lastFocus = null;

	function activate(a) {
		if (!a) { return; }
		closeAll();
		// click() runs the original handler (post-link forms, javascript: links) or follows href
		a.click();
	}

	function itemNode(item) {
		var href = item.a ? realHref(item.a) : '';
		var node = el(href ? 'a' : 'button', 'at-fitem');
		if (href) { node.href = href; } else { node.type = 'button'; }
		node.innerHTML = '<span class="at-fitem-l">' + esc(item.label) + '</span>';
		node.addEventListener('click', function (e) {
			if (e.metaKey || e.ctrlKey || e.shiftKey || e.button === 1) { return; }
			e.preventDefault();
			activate(item.a);
		});
		if (item.scopes && item.scopes.length) {
			var sw = el('span', '', '');
			sw.style.display = 'contents';
			item.scopes.forEach(function (s) {
				if (!s.label) { return; }
				var c = el('span', 'at-fscope', esc(s.label));
				c.addEventListener('click', function (e) {
					e.preventDefault(); e.stopPropagation();
					activate(s.a);
				});
				sw.appendChild(c);
			});
			node.appendChild(sw);
		}
		return node;
	}

	function renderFly(idx) {
		var sec = model.sections[idx];
		var tabs = fly.querySelector('.at-ftabs');
		var body = fly.querySelector('.at-fbody');
		Array.prototype.forEach.call(tabs.children, function (t) {
			t.setAttribute('aria-pressed', String(Number(t.getAttribute('data-i')) === idx));
		});
		body.innerHTML = '';
		var cols = el('div', 'at-fcols');
		sec.groups.forEach(function (g) {
			var gr = el('div', 'at-fgroup');
			if (g.title) { gr.appendChild(el('div', 'at-fgroup-h', esc(g.title))); }
			g.items.forEach(function (it) { gr.appendChild(itemNode(it)); });
			cols.appendChild(gr);
		});
		body.appendChild(cols);
		body.scrollTop = 0;
	}

	function openFly(idx) {
		if (idx < 0 || !model.sections[idx] || !model.sections[idx].groups.length) { return; }
		openSec = idx;
		renderFly(idx);
		fly.classList.add('on');
		scrim.classList.add('on');
		Array.prototype.forEach.call(dock.querySelectorAll('.at-dk'), function (b) {
			b.setAttribute('aria-expanded', String(Number(b.getAttribute('data-i')) === idx));
		});
		var bm = bnav && bnav.querySelector('[data-act="menu"]');
		if (bm) { bm.setAttribute('aria-expanded', 'true'); }
	}
	function closeFly() {
		openSec = -1;
		if (fly) { fly.classList.remove('on'); }
		if (scrim) { scrim.classList.remove('on'); }
		if (dock) {
			Array.prototype.forEach.call(dock.querySelectorAll('.at-dk'), function (b) { b.setAttribute('aria-expanded', 'false'); });
		}
		var bm = bnav && bnav.querySelector('[data-act="menu"]');
		if (bm) { bm.setAttribute('aria-expanded', 'false'); }
	}

	/* --- generic modal ------------------------------------------------ */
	function modal(cls) {
		var m = el('div', 'at-modal ' + (cls || ''));
		m.setAttribute('role', 'dialog');
		m.setAttribute('aria-modal', 'true');
		m.addEventListener('mousedown', function (e) { if (e.target === m) { closeModal(m); } });
		layer.appendChild(m);
		return m;
	}
	function openModal(m, focusSel) {
		closeFly();
		lastFocus = doc.activeElement;
		m.classList.add('on');
		var f = focusSel ? m.querySelector(focusSel) : m.querySelector('button, [href], input');
		if (f) { win.setTimeout(function () { f.focus(); }, 20); }
	}
	function closeModal(m) {
		if (!m) { return; }
		m.classList.remove('on');
		if (lastFocus && lastFocus.focus) { try { lastFocus.focus(); } catch (e) { /* gone */ } }
	}
	function closeAll() {
		closeFly();
		[pal, dlg].forEach(function (m) { if (m) { m.classList.remove('on'); } });
	}

	/* --- command palette ---------------------------------------------- */
	var palIndex = [];
	var palSel = 0;
	var palRows = [];

	function buildIndex() {
		palIndex = [];
		model.sections.forEach(function (sec, si) {
			if (!sec.groups.length && sec.a) {
				palIndex.push({ title: sec.label, sub: '', icon: SECTION_ICON[sec.key] || 'home', a: sec.a, hay: sec.label.toLowerCase() });
			}
			sec.groups.forEach(function (g) {
				g.items.forEach(function (it) {
					var sub = sec.label + (g.title ? ' \u203a ' + g.title : '');
					if (it.scopes && it.scopes.length) {
						it.scopes.forEach(function (s) {
							palIndex.push({ title: it.label, sub: sub + ' \u203a ' + s.label, icon: SECTION_ICON[sec.key] || 'link', a: s.a, hay: (it.label + ' ' + s.label + ' ' + sub).toLowerCase() });
						});
					} else {
						palIndex.push({ title: it.label, sub: sub, icon: SECTION_ICON[sec.key] || 'link', a: it.a, hay: (it.label + ' ' + sub).toLowerCase() });
					}
				});
			});
		});
		palIndex.push({ title: isDark() ? 'Switch to light theme' : 'Switch to dark theme', sub: 'Appearance', icon: isDark() ? 'sun' : 'moon', fn: toggleTheme, hay: 'theme dark light appearance mode' });
		if (model.help) { palIndex.push({ title: model.help.label, sub: 'Page help and keyboard shortcuts', icon: 'help', fn: openHelp, hay: 'help shortcuts keyboard' }); }
		if (model.logout) { palIndex.push({ title: model.logout.label, sub: 'End this session', icon: 'logout', fn: askLogout, hay: 'logout log out sign out exit' }); }
	}

	function recentGet() {
		try { return JSON.parse(win.localStorage.getItem(PINS_KEY) || '[]'); } catch (e) { return []; }
	}
	function recentAdd(title) {
		try {
			var r = recentGet().filter(function (t) { return t !== title; });
			r.unshift(title);
			win.localStorage.setItem(PINS_KEY, JSON.stringify(r.slice(0, 6)));
		} catch (e) { /* ignore */ }
	}

	function renderPal(q) {
		var list = pal.querySelector('.at-pal-list');
		var terms = q.toLowerCase().split(/\s+/).filter(Boolean);
		var rows;
		if (!terms.length) {
			var rec = recentGet();
			rows = [];
			rec.forEach(function (t) {
				palIndex.forEach(function (it) { if (it.title === t && rows.indexOf(it) < 0 && !it.fn) { rows.push(it); } });
			});
			if (!rows.length) { rows = palIndex.slice(0, 8); }
		} else {
			rows = palIndex.filter(function (it) {
				return terms.every(function (t) { return it.hay.indexOf(t) >= 0; });
			}).sort(function (a, b) {
				var as = a.title.toLowerCase().indexOf(terms[0]) === 0 ? 0 : 1;
				var bs = b.title.toLowerCase().indexOf(terms[0]) === 0 ? 0 : 1;
				return as - bs;
			});
		}
		rows = rows.slice(0, 40);
		palRows = rows;
		palSel = 0;
		list.innerHTML = '';
		if (!rows.length) {
			list.appendChild(el('div', 'at-pal-empty', 'Nothing matches \u201c' + esc(q) + '\u201d'));
			return;
		}
		if (!terms.length) {
			var h = el('div', 'at-fgroup-h', recentGet().length ? 'Recent' : 'Suggestions');
			list.appendChild(h);
		}
		rows.forEach(function (it, i) {
			var r = el('button', 'at-pal-row');
			r.type = 'button';
			r.setAttribute('role', 'option');
			r.setAttribute('aria-selected', String(i === 0));
			r.innerHTML = '<span class="at-pal-ico">' + ic(it.icon) + '</span><span class="at-pal-t"><b>' + esc(it.title) + '</b>' + (it.sub ? '<small>' + esc(it.sub) + '</small>' : '') + '</span>';
			r.addEventListener('mousemove', function () { selectPal(i); });
			r.addEventListener('click', function () { runPal(it); });
			list.appendChild(r);
		});
	}
	function selectPal(i) {
		var rows = pal.querySelectorAll('.at-pal-row');
		if (!rows.length) { return; }
		palSel = (i + rows.length) % rows.length;
		Array.prototype.forEach.call(rows, function (r, k) { r.setAttribute('aria-selected', String(k === palSel)); });
		rows[palSel].scrollIntoView({ block: 'nearest' });
	}
	function runPal(it) {
		if (!it) { return; }
		recentAdd(it.title);
		closeModal(pal);
		if (it.fn) { it.fn(); } else { activate(it.a); }
	}
	function openPalette() {
		if (!pal) { return; }
		buildIndex();
		var inp = pal.querySelector('input');
		inp.value = '';
		renderPal('');
		openModal(pal, 'input');
	}
	function buildPalette() {
		pal = modal('at-pal');
		pal.setAttribute('aria-label', 'Search');
		var card = el('div', 'at-card');
		card.innerHTML = '<div class="at-pal-in">' + ic('search') + '<input type="text" autocomplete="off" spellcheck="false" placeholder="Search pages and actions" aria-label="Search pages and actions"><span class="at-kbd">Esc</span></div>' +
			'<div class="at-pal-list" role="listbox"></div>' +
			'<div class="at-pal-foot"><span><span class="at-kbd">\u2191</span><span class="at-kbd">\u2193</span> move</span><span><span class="at-kbd">\u21b5</span> open</span></div>';
		pal.appendChild(card);
		var inp = card.querySelector('input');
		inp.addEventListener('input', function () { renderPal(inp.value); });
		inp.addEventListener('keydown', function (e) {
			if (e.key === 'ArrowDown') { e.preventDefault(); selectPal(palSel + 1); }
			else if (e.key === 'ArrowUp') { e.preventDefault(); selectPal(palSel - 1); }
			else if (e.key === 'Enter') { e.preventDefault(); runPal(palRows[palSel]); }
		});
	}

	/* --- help / logout dialogs ---------------------------------------- */
	function buildDialog() {
		dlg = modal('at-center');
		dlg.appendChild(el('div', 'at-card'));
	}
	function showDialog(title, bodyHtml, buttons) {
		var card = dlg.firstChild;
		card.style.width = 'min(34rem, 100%)';
		card.innerHTML = '<div class="at-dlg-h"><h2>' + esc(title) + '</h2><button type="button" class="at-ib" data-close aria-label="Close">' +
			'<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button></div>' +
			'<div class="at-dlg-b">' + bodyHtml + '</div><div class="at-dlg-f"></div>';
		var foot = card.querySelector('.at-dlg-f');
		(buttons || []).forEach(function (b) {
			var x = el('button', 'at-x' + (b.cls ? ' ' + b.cls : ''), esc(b.label));
			x.type = 'button';
			x.addEventListener('click', function () { closeModal(dlg); if (b.fn) { b.fn(); } });
			foot.appendChild(x);
		});
		if (!buttons || !buttons.length) { foot.style.display = 'none'; }
		card.querySelector('[data-close]').addEventListener('click', function () { closeModal(dlg); });
		openModal(dlg, '.at-x.at-primary, .at-x, [data-close]');
	}
	function openHelp() {
		var legacy = doc.getElementById('infomsg');
		var html = '';
		if (legacy) {
			var parts = legacy.children;
			var title = parts[0] ? clean(parts[0].textContent) : '';
			var inner = parts[1] ? parts[1].innerHTML : '';
			if (inner.replace(/<[^>]*>/g, '').trim()) {
				html += '<div class="at-helpbox">' + (title ? '<p><b>' + esc(title) + '</b></p>' : '') + inner + '</div>';
			}
		}
		html += '<p><b>Keyboard</b></p><dl class="at-keys">' +
			'<dt>Search pages and actions</dt><dd><span class="at-kbd">\u2318 K</span><span class="at-kbd">Ctrl K</span><span class="at-kbd">/</span></dd>' +
			'<dt>Close menus and dialogs</dt><dd><span class="at-kbd">Esc</span></dd>' +
			'<dt>Switch light / dark</dt><dd><span class="at-kbd">T</span></dd></dl>';
		showDialog(model.help ? model.help.label : 'Help', html, [{ label: 'Close', cls: 'at-primary' }]);
	}
	function askLogout() {
		var msg = model.logoutMsg || 'Do you really want to log out?';
		showDialog(model.logout ? model.logout.label : 'Logout', '<p>' + esc(msg) + '</p>', [
			{ label: 'Cancel' },
			{ label: model.logout ? model.logout.label : 'Logout', cls: 'at-danger', fn: function () { win.location = '/lib/php/logout.php'; } }
		]);
	}

	/* --- build chrome ------------------------------------------------- */
	function buildHeader() {
		var top = doc.querySelector('.div_fixed_top');
		if (!top || top.querySelector('.at-brand')) { return; }
		var brand = el('a', 'at-brand', '<span class="at-brand-mark">' + ic('brand') + '</span><span class="at-brand-name">Kloxo CP</span>');
		var home = model.sections.length ? model.sections[0] : null;
		brand.href = (home && home.href) || '/display.php?frm_action=show';
		brand.setAttribute('aria-label', 'Kloxo CP home');
		top.insertBefore(brand, top.firstChild);

		var cmd = el('button', 'at-cmd', ic('search') + '<span>Search pages and actions</span><span class="at-kbd">' + (/Mac|iPhone|iPad/.test(win.navigator.platform || '') ? '\u2318 K' : 'Ctrl K') + '</span>');
		cmd.type = 'button';
		cmd.setAttribute('aria-label', 'Search pages and actions');
		cmd.addEventListener('click', openPalette);
		top.insertBefore(cmd, brand.nextSibling);

		var tools = el('div', 'at-tools');
		var th = el('button', 'at-ib', '<span class="at-moon">' + ic('moon') + '</span><span class="at-sun">' + ic('sun') + '</span>');
		th.type = 'button'; th.title = 'Light / dark'; th.setAttribute('aria-label', 'Switch light or dark theme');
		th.addEventListener('click', toggleTheme);
		tools.appendChild(th);
		if (model.help) {
			var hb = el('button', 'at-ib at-hide-sm', ic('help'));
			hb.type = 'button'; hb.title = model.help.label; hb.setAttribute('aria-label', model.help.label);
			hb.addEventListener('click', openHelp);
			tools.appendChild(hb);
		}
		if (model.logout) {
			var lb = el('button', 'at-ib at-logout', ic('logout'));
			lb.type = 'button'; lb.title = model.logout.label; lb.setAttribute('aria-label', model.logout.label);
			lb.addEventListener('click', askLogout);
			tools.appendChild(lb);
		}
		top.appendChild(tools);

		// Status chip: hover works through the legacy handlers; make it work on touch too
		var st = doc.getElementById('div_status');
		var cf = doc.getElementById('div_cfstatus');
		if (st && cf) {
			st.addEventListener('click', function () {
				var shown = cf.style.display === 'flex';
				cf.style.display = shown ? 'none' : 'flex';
				win.kloxoStatusToastPinned = !shown;
			});
		}
	}

	function buildDock() {
		var wrap = el('div', 'at-dockwrap');
		dock = el('nav', 'at-dock');
		dock.setAttribute('aria-label', 'Sections');
		model.sections.forEach(function (sec, i) {
			var hasMenu = sec.groups.length > 0;
			var b = el(hasMenu ? 'button' : 'a', 'at-dk', ic(SECTION_ICON[sec.key] || 'grid'));
			b.setAttribute('data-label', sec.label);
			b.setAttribute('data-i', String(i));
			b.setAttribute('aria-label', sec.label);
			if (hasMenu) {
				b.type = 'button';
				b.setAttribute('aria-haspopup', 'true');
				b.setAttribute('aria-expanded', 'false');
				b.addEventListener('click', function () {
					if (openSec === i) { closeFly(); } else { openFly(i); }
				});
			} else {
				b.href = sec.href || '/display.php?frm_action=show';
				if (sec.key === 'home') { b.setAttribute('data-active', String(isHomePage())); }
			}
			dock.appendChild(b);
			if (i === 0 && model.sections.length > 1) { dock.appendChild(el('span', 'at-dk-sep')); }
		});
		var sep = el('span', 'at-dk-sep');
		dock.appendChild(sep);
		var s = el('button', 'at-dk', ic('search'));
		s.type = 'button'; s.setAttribute('data-label', 'Search'); s.setAttribute('aria-label', 'Search');
		s.addEventListener('click', openPalette);
		dock.appendChild(s);
		wrap.appendChild(dock);
		layer.appendChild(wrap);
	}

	function buildFly() {
		scrim = el('div', 'at-scrim');
		scrim.addEventListener('mousedown', closeFly);
		layer.appendChild(scrim);
		fly = el('div', 'at-fly');
		fly.setAttribute('role', 'dialog');
		fly.setAttribute('aria-label', 'Menu');
		fly.innerHTML = '<div class="at-fly-grip"></div><div class="at-ftabs" role="tablist"></div><div class="at-fbody"></div><div class="at-ffoot"></div>';
		var tabs = fly.querySelector('.at-ftabs');
		model.sections.forEach(function (sec, i) {
			if (!sec.groups.length) { return; }
			var t = el('button', 'at-ftab', ic(SECTION_ICON[sec.key] || 'grid') + esc(sec.label));
			t.type = 'button';
			t.setAttribute('data-i', String(i));
			t.setAttribute('aria-pressed', 'false');
			t.addEventListener('click', function () { openSec = i; renderFly(i); Array.prototype.forEach.call(dock.querySelectorAll('.at-dk'), function (b) { b.setAttribute('aria-expanded', String(Number(b.getAttribute('data-i')) === i)); }); });
			tabs.appendChild(t);
		});
		var foot = fly.querySelector('.at-ffoot');
		['div_smessage:mail', 'div_ticket:ticket'].forEach(function (spec) {
			var id = spec.split(':')[0], icn = spec.split(':')[1];
			var src = doc.getElementById(id);
			var a = src && src.closest('a');
			if (!a) { return; }
			var c = el('a', 'at-chip', ic(icn) + esc(clean(src.textContent)));
			c.href = a.href;
			foot.appendChild(c);
		});
		var tt = el('button', 'at-chip', ic(isDark() ? 'sun' : 'moon') + 'Theme');
		tt.type = 'button';
		tt.addEventListener('click', function () { toggleTheme(); closeFly(); });
		foot.appendChild(tt);
		if (model.help) {
			var h = el('button', 'at-chip', ic('help') + esc(model.help.label));
			h.type = 'button'; h.addEventListener('click', openHelp); foot.appendChild(h);
		}
		if (model.logout) {
			var l = el('button', 'at-chip', ic('logout') + esc(model.logout.label));
			l.type = 'button'; l.addEventListener('click', askLogout); foot.appendChild(l);
		}
		layer.appendChild(fly);
	}

	function firstMenuIndex() {
		for (var i = 0; i < model.sections.length; i++) {
			if (model.sections[i].groups.length) { return i; }
		}
		return -1;
	}

	function buildBnav() {
		bnav = el('nav', 'at-bnav');
		bnav.setAttribute('aria-label', 'Quick navigation');
		var home = model.sections[0];
		var items = [
			{ act: 'home', icon: 'home', label: (home && home.label) || 'Home', href: (home && home.href) || '/display.php?frm_action=show' },
			{ act: 'menu', icon: 'grid', label: 'Menu' },
			{ act: 'search', icon: 'search', label: 'Search' }
		];
		if (model.help) { items.push({ act: 'help', icon: 'help', label: model.help.label }); }
		items.push({ act: 'theme', icon: isDark() ? 'sun' : 'moon', label: 'Theme' });
		items.forEach(function (it) {
			var n = el(it.href ? 'a' : 'button', 'at-bn', ic(it.icon) + '<span>' + esc(it.label) + '</span>');
			n.setAttribute('data-act', it.act);
			if (it.href) { n.href = it.href; } else { n.type = 'button'; }
			n.addEventListener('click', function () {
				if (it.act === 'menu') {
					if (openSec >= 0) { closeFly(); } else { openFly(firstMenuIndex()); }
				} else if (it.act === 'search') { openPalette(); }
				else if (it.act === 'help') { openHelp(); }
				else if (it.act === 'theme') { toggleTheme(); var s = n.querySelector('svg'); if (s) { s.outerHTML = ic(isDark() ? 'sun' : 'moon'); } }
			});
			bnav.appendChild(n);
		});
		layer.appendChild(bnav);
	}

	function isHomePage() {
		return !!doc.querySelector('.div_home_page');
	}

	var booted = false;
	function boot() {
		if (booted) { return; }
		booted = true;
		try {
			model = parseMenu();
			if (!model.sections.length) {
				// mail-account logins have no menu: keep header, skip dock
				root.classList.remove('at-js');
				return;
			}
			layer = el('div', 'at-layer');
			(doc.body || root).appendChild(layer);
			buildHeader();
			buildDock();
			buildFly();
			buildBnav();
			buildPalette();
			buildDialog();
			root.classList.add('at-ready');
		} catch (err) {
			root.classList.remove('at-js');
			if (layer && layer.parentNode) { layer.parentNode.removeChild(layer); }
			if (win.console && win.console.error) { win.console.error('Atlas chrome failed, legacy menu kept', err); }
		}
	}

	/* ------------------------------------------------------------ page enhancements */
	function wrapTables() {
		var tables = doc.querySelectorAll('.td_top_align table');
		Array.prototype.forEach.call(tables, function (t) {
			if (t.closest('.at-scroll') || t.closest('.div_home_page') || t.closest('.kloxo-modal')) { return; }
			var isData = t.querySelector('td.collist, .tableheadtext') || (t.parentElement && t.parentElement.classList.contains('div_showhide'));
			if (!isData) { return; }
			var up = t.parentElement && t.parentElement.closest('table');
			if (up && !up.closest('.td_top_align')) { up = null; }
			if (up && (up.querySelector('td.collist, .tableheadtext') || (up.parentElement && up.parentElement.classList.contains('div_showhide')))) { return; }
			var w = el('div', 'at-scroll');
			t.parentNode.insertBefore(w, t);
			w.appendChild(t);
		});
	}

	function setTitle() {
		var c = doc.querySelector('.verb4 .tbl_navigation td');
		if (!c) { return; }
		var t = clean(c.textContent).replace(/[{}]/g, '').trim();
		if (t) { doc.title = t + ' \u2014 Kloxo CP'; }
	}

	function tidyCrumb() {
		var c = doc.querySelector('.verb4 .tbl_navigation td');
		if (!c) { return; }
		var w = doc.createTreeWalker(c, 4, null, false);
		var n;
		while ((n = w.nextNode())) {
			var v = n.nodeValue;
			var t = v.replace(/[{}]/g, '').replace(/\s*\u2014\s*/g, ' \u203a ');
			if (t !== v) { n.nodeValue = t; }
		}
	}

	function tidyBanners() {
		var bs = doc.querySelectorAll('.td_top_align > div[style*="margin: 0 25px"]');
		Array.prototype.forEach.call(bs, function (d) {
			var w = doc.createTreeWalker(d, 4, null, false);
			var n;
			while ((n = w.nextNode())) {
				var v = n.nodeValue;
				var t = v.replace(/[<>]{4}/g, '').replace(/\u00a0/g, ' ');
				if (t !== v) { n.nodeValue = t; }
			}
		});
	}

	function enhance() {
		boot();
		try { tidyBanners(); } catch (e) { /* cosmetic */ }
		try { tidyCrumb(); } catch (e) { /* cosmetic */ }
		try { wrapTables(); } catch (e) { /* cosmetic */ }
		try { setTitle(); } catch (e) { /* cosmetic */ }
		var sel = doc.querySelector('.div_tab_block .verb3');
		if (sel && sel.scrollIntoView) {
			try { sel.scrollIntoView({ inline: 'center', block: 'nearest' }); } catch (e) { /* old browsers */ }
		}
		var forced = doc.querySelector('.kloxo-modal-required input:not([type=hidden]):not([type=button])');
		if (forced) { win.setTimeout(function () { try { forced.focus(); } catch (e) { /* ignore */ } }, 50); }
	}

	/* ------------------------------------------------------------ keyboard */
	function typing(t) {
		if (!t) { return false; }
		var tg = (t.tagName || '').toLowerCase();
		return tg === 'input' || tg === 'textarea' || tg === 'select' || t.isContentEditable;
	}
	doc.addEventListener('keydown', function (e) {
		if (!layer) { return; }
		if ((e.key === 'k' || e.key === 'K') && (e.metaKey || e.ctrlKey)) {
			e.preventDefault();
			if (pal && pal.classList.contains('on')) { closeModal(pal); } else { openPalette(); }
			return;
		}
		if (e.key === 'Escape') {
			if (pal && pal.classList.contains('on')) { closeModal(pal); return; }
			if (dlg && dlg.classList.contains('on')) { closeModal(dlg); return; }
			if (fly && fly.classList.contains('on')) { closeFly(); }
			return;
		}
		if (e.metaKey || e.ctrlKey || e.altKey || typing(e.target)) { return; }
		if (doc.querySelector('.kloxo-modal-required')) { return; }
		if (e.key === '/') { e.preventDefault(); openPalette(); }
		else if (e.key === 't' || e.key === 'T') { toggleTheme(); }
	});

	if (doc.readyState === 'loading') {
		doc.addEventListener('DOMContentLoaded', enhance);
	} else {
		enhance();
	}

	win.AtlasChrome = { boot: boot, enhance: enhance, toggleTheme: toggleTheme, openPalette: openPalette, openHelp: openHelp };
})(window, document);
