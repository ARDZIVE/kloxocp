/*
 * Kloxo CP "Atlas" chrome.
 *
 * The server still prints the legacy menu, status chips and pages. This script reads that
 * menu DOM and builds the Atlas navigation from it: top bar (brand,
 * search, health, clock, icon tools, logout), floating dock + popover menu with pinnable
 * items (bottom sheet on phones), phone bottom bar, command palette, help and logout
 * dialogs, theme switch, keyboard shortcuts. The Home dashboard and the right-hand
 * Resource usage panel live in atlas-home.js (AtlasHome), which gets this file's helpers
 * through AtlasChrome.api.
 *
 * Nothing here talks to the server; every action just clicks the original anchor, so
 * permissions, CSRF forms and post-links behave exactly as before.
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
	var PINS_KEY = 'kloxo-atlas-pins';

	root.classList.add('at-js');

	// The folder/file chooser (lxa.js selectFolder) shows the selectshow list in an iframe
	// inside a modal; there the page is content only (no top bar, dock or bottom bar).
	var EMBED = false;
	try {
		EMBED = win.self !== win.top && /[?&]frm_action=selectshow(&|$)/.test(win.location.search);
	} catch (e) { EMBED = false; }
	if (EMBED) { root.classList.add('at-embed'); }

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
		syncThemeIcons();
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
		brand: '<rect x="3" y="4" width="18" height="7" rx="2"/><rect x="3" y="13" width="18" height="7" rx="2"/><path d="M7 7.5h.01M7 16.5h.01"/>',
		link: '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
		star: '<path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9z"/>',
		x: '<path d="M6 6l12 12M18 6 6 18"/>',
		gauge: '<path d="M4 17a8 8 0 1 1 16 0"/><path d="M12 17l4-5"/><circle cx="12" cy="17" r="1"/>',
		pie: '<path d="M20.5 14.5A8.5 8.5 0 1 1 9.5 3.5"/><path d="M13 3.2A8.5 8.5 0 0 1 20.8 11H13Z"/>',
		check: '<path d="m5 12.5 4.5 4.5L19 7.5"/>',
		copy: '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V6a2 2 0 0 1 2-2h8"/>',
		globe: '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/>',
		gear: '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9l2.1 2.1M17 17l2.1 2.1M4.9 19.1 7 17M17 7l2.1-2.1"/>',
		clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
		cpu: '<rect x="6" y="6" width="12" height="12" rx="2"/><path d="M9 2v4M15 2v4M9 18v4M15 18v4M2 9h4M2 15h4M18 9h4M18 15h4"/>',
		archive: '<rect x="3" y="4" width="18" height="5" rx="1"/><path d="M5 9v10h14V9M10 13h4"/>',
		key: '<circle cx="8" cy="15" r="4"/><path d="m11 12 9-9M16 7l3 3"/>',
		history: '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/><path d="M12 8v4l3 2"/>',
		restart: '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/>',
		chev: '<path d="m6 9 6 6 6-6"/>'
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
	function toast(msg, kind) {
		if (win.KloxoToast && win.KloxoToast.show) { win.KloxoToast.show(msg, kind || 'success'); }
	}
	var IS_MAC = /Mac|iPhone|iPad/.test(win.navigator.platform || '');
	var CTRL = IS_MAC ? '\u2318' : 'Ctrl';

	/* ------------------------------------------------------------ menu model */
	var model = { sections: [], help: null, logout: null, logoutMsg: '' };
	var items = [];       // flat list of every menu item (pins, palette)
	var byKey = {};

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
			if (n.nodeType !== 1) { return; }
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

	function indexItems() {
		items = [];
		byKey = {};
		model.sections.forEach(function (sec) {
			sec.groups.forEach(function (g) {
				g.items.forEach(function (it) {
					it.key = sec.key + '|' + g.title + '|' + it.label;
					it.sec = sec;
					it.group = g;
					if (!byKey[it.key]) { byKey[it.key] = it; items.push(it); }
				});
			});
		});
	}

	/* ------------------------------------------------------------ pins (kept in this browser) */
	var DEFAULT_PINS = ['Webserver Configure', 'Services', 'UFW Firewall', 'Fail2Ban', 'Mail Server Settings'];
	var pins = [];
	var pinListeners = [];
	function loadPins() {
		var raw = null;
		try { raw = JSON.parse(win.localStorage.getItem(PINS_KEY)); } catch (e) { raw = null; }
		if (!Array.isArray(raw)) {
			raw = [];
			DEFAULT_PINS.forEach(function (label) {
				for (var i = 0; i < items.length; i++) {
					if (items[i].label === label) { raw.push(items[i].key); break; }
				}
			});
		}
		pins = raw.filter(function (k) { return typeof k === 'string' && byKey[k]; });
	}
	function savePins() {
		try { win.localStorage.setItem(PINS_KEY, JSON.stringify(pins)); } catch (e) { /* storage unavailable */ }
	}
	function pinned(key) { return pins.indexOf(key) >= 0; }
	function pinItems() { return pins.map(function (k) { return byKey[k]; }).filter(Boolean); }
	function togglePin(key) {
		var it = byKey[key];
		if (!it) { return; }
		var on = !pinned(key);
		pins = on ? pins.concat([key]) : pins.filter(function (k) { return k !== key; });
		savePins();
		refreshStars();
		if (openSec === 'pins') { renderFly('pins'); }
		pinListeners.forEach(function (fn) { try { fn(); } catch (e) { /* listener failed */ } });
		toast(on ? 'Pinned \u201c' + it.label + '\u201d' : 'Unpinned \u201c' + it.label + '\u201d', 'info');
	}
	function refreshStars() {
		Array.prototype.forEach.call(doc.querySelectorAll('.at-pin'), function (b) {
			var key = b.getAttribute('data-pin');
			var it = byKey[key];
			var on = pinned(key);
			b.setAttribute('aria-pressed', String(on));
			b.setAttribute('aria-label', (on ? 'Unpin ' : 'Pin ') + (it ? it.label : ''));
			b.classList.toggle('on', on);
		});
	}

	/* ------------------------------------------------------------ layers */
	var layer = null, scrim = null, fly = null, pal = null, dlg = null, dock = null, bnav = null;
	var openSec = -1;           // section index, 'pins' or -1
	var lastFocus = null;
	var health = null;          // header chip, filled by AtlasHome

	function activate(a) {
		if (!a) { return; }
		closeAll();
		// click() runs the original handler (post-link forms, javascript: links) or follows href
		a.click();
	}

	function itemNode(item) {
		var row = el('div', 'at-frow');
		row.setAttribute('data-key', item.key);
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
		row.appendChild(node);
		var pin = el('button', 'at-pin', ic('star'));
		pin.type = 'button';
		pin.setAttribute('data-pin', item.key);
		pin.setAttribute('aria-pressed', 'false');
		pin.tabIndex = -1;
		pin.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); togglePin(item.key); });
		row.appendChild(pin);
		return row;
	}

	function renderFly(idx) {
		var tabs = fly.querySelector('.at-ftabs');
		var body = fly.querySelector('.at-fbody');
		Array.prototype.forEach.call(tabs.children, function (t) {
			t.setAttribute('aria-pressed', String(t.getAttribute('data-i') === String(idx)));
		});
		body.innerHTML = '';
		if (idx === 'pins') {
			var list = pinItems();
			if (!list.length) {
				body.appendChild(el('p', 'at-empty', 'Nothing is pinned yet. Open a section and press the star next to an item to keep it here.'));
			} else {
				var col = el('div', 'at-fcol');
				list.forEach(function (it) { col.appendChild(itemNode(it)); });
				body.appendChild(col);
			}
		} else {
			var sec = model.sections[idx];
			var cols = el('div', 'at-fcols');
			sec.groups.forEach(function (g) {
				var gr = el('div', 'at-fgroup');
				if (g.title) { gr.appendChild(el('div', 'at-fgroup-h', esc(g.title))); }
				g.items.forEach(function (it) { gr.appendChild(itemNode(it)); });
				cols.appendChild(gr);
			});
			body.appendChild(cols);
		}
		body.scrollTop = 0;
		refreshStars();
		var cur = tabs.querySelector('[aria-pressed="true"]');
		if (cur && cur.scrollIntoView && win.matchMedia && !win.matchMedia('(min-width: 1024px)').matches) {
			try { cur.scrollIntoView({ inline: 'center', block: 'nearest' }); } catch (e) { /* old browsers */ }
		}
	}

	function openFly(idx, focusFirst) {
		if (idx !== 'pins' && (idx < 0 || !model.sections[idx] || !model.sections[idx].groups.length)) { return; }
		openSec = idx;
		renderFly(idx);
		fly.classList.add('on');
		scrim.classList.add('on');
		Array.prototype.forEach.call(dock.querySelectorAll('.at-dk[data-i]'), function (b) {
			b.setAttribute('aria-expanded', String(b.getAttribute('data-i') === String(idx)));
		});
		var bm = bnav && bnav.querySelector('[data-act="menu"]');
		if (bm) { bm.setAttribute('aria-expanded', 'true'); }
		if (AtlasHome() && AtlasHome().closeRes) { AtlasHome().closeRes(true); }
		if (focusFirst) {
			var f = fly.querySelector('.at-fitem') || fly.querySelector('.at-fclose');
			if (f) { f.focus(); }
		}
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
		if (AtlasHome() && AtlasHome().closeRes) { AtlasHome().closeRes(true); }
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
		if (AtlasHome() && AtlasHome().closeRes) { AtlasHome().closeRes(true); }
	}
	function AtlasHome() { return win.AtlasHome || null; }

	/* --- command palette ---------------------------------------------- */
	var palIndex = [];
	var palSel = 0;
	var palRows = [];

	function actions() {
		var a = [];
		if (AtlasHome() && AtlasHome().openRes) {
			a.push({ title: 'Show resource usage', sub: 'Account details, clients, domains, mail, databases and disk', icon: 'pie', fn: function () { AtlasHome().openRes(); }, hay: 'resource usage quota limits clients domains disk traffic account information' });
		}
		a.push({ title: isDark() ? 'Switch to light theme' : 'Switch to dark theme', sub: 'Appearance', icon: isDark() ? 'sun' : 'moon', fn: toggleTheme, hay: 'theme dark light appearance mode switch' });
		if (model.help) { a.push({ title: model.help.label, sub: 'Page help and keyboard shortcuts', icon: 'help', fn: openHelp, hay: 'help shortcuts keyboard open' }); }
		if (model.logout) { a.push({ title: model.logout.label, sub: 'End this session', icon: 'logout', fn: askLogout, hay: 'logout log out sign out exit' }); }
		return a;
	}

	function buildIndex() {
		palIndex = [];
		model.sections.forEach(function (sec) {
			if (!sec.groups.length && sec.a) {
				palIndex.push({ title: sec.label, sub: '', icon: SECTION_ICON[sec.key] || 'home', a: sec.a, hay: sec.label.toLowerCase() });
			}
			sec.groups.forEach(function (g) {
				g.items.forEach(function (it) {
					var sub = sec.label + (g.title ? ' \u203a ' + g.title : '');
					if (it.scopes && it.scopes.length) {
						it.scopes.forEach(function (s) {
							palIndex.push({ title: it.label, sub: sub + ' \u203a ' + s.label, icon: SECTION_ICON[sec.key] || 'link', a: s.a, hay: (it.label + ' ' + s.label + ' ' + sub).toLowerCase(), key: it.key });
						});
					} else {
						palIndex.push({ title: it.label, sub: sub, icon: SECTION_ICON[sec.key] || 'link', a: it.a, hay: (it.label + ' ' + sub).toLowerCase(), key: it.key });
					}
				});
			});
		});
		actions().forEach(function (x) { palIndex.push(x); });
	}

	function renderPal(q) {
		var list = pal.querySelector('.at-pal-list');
		var terms = q.toLowerCase().split(/\s+/).filter(Boolean);
		var rows;
		var head = '';
		if (!terms.length) {
			rows = [];
			pinItems().forEach(function (p) {
				for (var i = 0; i < palIndex.length; i++) {
					if (palIndex[i].key === p.key) { rows.push(palIndex[i]); break; }
				}
			});
			head = rows.length ? 'Pinned' : 'Suggestions';
			if (!rows.length) { rows = palIndex.filter(function (x) { return !x.fn; }).slice(0, 6); }
			rows = rows.concat(palIndex.filter(function (x) { return x.fn; }).slice(0, 3));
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
			list.appendChild(el('div', 'at-pal-empty', 'Nothing matches \u201c' + esc(q) + '\u201d. Try a page name.'));
			pal.querySelector('.at-pal-count').textContent = '0 results';
			return;
		}
		if (head) { list.appendChild(el('div', 'at-fgroup-h', head)); }
		rows.forEach(function (it, i) {
			var r = el('button', 'at-pal-row');
			r.type = 'button';
			r.setAttribute('role', 'option');
			r.setAttribute('aria-selected', String(i === 0));
			r.innerHTML = '<span class="at-pal-ico">' + ic(it.icon) + '</span><span class="at-pal-t"><b>' + esc(it.title) + '</b>' + (it.sub ? '<small>' + esc(it.sub) + '</small>' : '') + '</span>' +
				'<span class="at-tag ' + (it.fn ? 'at-tag-run' : 'at-tag-open') + '">' + (it.fn ? 'Run' : 'Open') + '</span>';
			r.addEventListener('mousemove', function () { selectPal(i); });
			r.addEventListener('click', function () { runPal(it); });
			list.appendChild(r);
		});
		pal.querySelector('.at-pal-count').textContent = rows.length + ' result' + (rows.length === 1 ? '' : 's');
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
		pal.setAttribute('aria-label', 'Search or run a command');
		var card = el('div', 'at-card');
		card.innerHTML = '<div class="at-pal-in">' + ic('search') + '<input type="text" autocomplete="off" spellcheck="false" placeholder="Go to a page, or type \u201cresource usage\u201d" aria-label="Search or run a command"><span class="at-kbd">Esc</span></div>' +
			'<div class="at-pal-list" role="listbox"></div>' +
			'<div class="at-pal-foot"><span><span class="at-kbd">\u2191</span><span class="at-kbd">\u2193</span> to move, <span class="at-kbd">\u21b5</span> to run.</span><span class="at-pal-count"></span></div>';
		pal.appendChild(card);
		var inp = card.querySelector('input');
		inp.addEventListener('input', function () { renderPal(inp.value); });
		inp.addEventListener('keydown', function (e) {
			if (e.key === 'ArrowDown') { e.preventDefault(); selectPal(palSel + 1); }
			else if (e.key === 'ArrowUp') { e.preventDefault(); selectPal(palSel - 1); }
			else if (e.key === 'Enter') { e.preventDefault(); runPal(palRows[palSel]); }
			else if (e.key === 'Tab') { e.preventDefault(); }
		});
	}

	/* --- help / logout dialogs ---------------------------------------- */
	function buildDialog() {
		dlg = modal('at-center');
		dlg.appendChild(el('div', 'at-card'));
	}
	function showDialog(title, bodyHtml, buttons, wide) {
		var card = dlg.firstChild;
		card.style.width = wide ? 'min(42rem, 100%)' : 'min(30rem, 100%)';
		card.innerHTML = '<div class="at-dlg-h"><h2>' + esc(title) + '</h2><button type="button" class="at-ib" data-close aria-label="Close">' + ic('x') + '</button></div>' +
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
	var HOME_HELP = {
		title: 'Home',
		text: 'Your starting point for the whole panel.',
		tips: [
			'The top strip shows uptime, server load, last backup and your login IP. Press the copy button to copy an address.',
			'Pick a category above the tools to narrow them, or type in the filter box.',
			'Open Resource usage (the pie chart in the top bar) for your account details and every quota.',
			'Star an item in any menu to pin it. Pinned items appear on Home and under the star in the dock.'
		]
	};
	function kbd(k) { return '<span class="at-kbd">' + esc(k) + '</span>'; }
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
		if (!html && isHomePage()) {
			html += '<div class="at-helpbox"><p><b>' + esc(HOME_HELP.title) + '</b></p><p>' + esc(HOME_HELP.text) + '</p><ul class="at-tips">' +
				HOME_HELP.tips.map(function (t) { return '<li>' + esc(t) + '</li>'; }).join('') + '</ul></div>';
		}
		html += '<p><b>Getting around</b></p><ul class="at-tips">' +
			'<li>Star any menu item to pin it. Pinned items appear on Home and under Pinned in the dock.</li>' +
			'<li>On phones the bottom bar opens Home, the menu, search and help.</li></ul>';
		var keys = [
			['Search or run a command', [CTRL, 'K']], ['Quick search', ['/']], ['Open a section', ['1', '8']], ['Open pinned items', ['9']],
			['Move inside a menu', ['\u2191', '\u2193']], ['Switch section', ['\u2190', '\u2192']], ['Pin the focused menu item', ['P']],
			['Switch light / dark', ['T']], ['Open this help', ['?']], ['Close menus and dialogs', ['Esc']]
		];
		html += '<p><b>Keyboard shortcuts</b></p><dl class="at-keys">' + keys.map(function (k) {
			return '<dt>' + esc(k[0]) + '</dt><dd>' + k[1].map(kbd).join('') + '</dd>';
		}).join('') + '</dl>';
		showDialog(model.help ? model.help.label : 'Help', html, [{ label: 'Search the menu', fn: openPalette }, { label: 'Close', cls: 'at-primary' }], true);
	}
	function askLogout() {
		var msg = model.logoutMsg || 'Do you really want to log out?';
		showDialog(model.logout ? model.logout.label : 'Logout', '<p>' + esc(msg) + '</p>', [
			{ label: 'Cancel' },
			{ label: model.logout ? model.logout.label : 'Logout', cls: 'at-danger', fn: function () { win.location = '/lib/php/logout.php'; } }
		]);
	}

	/* --- build chrome ------------------------------------------------- */
	function bodyAttr(n) { return doc.body ? (doc.body.getAttribute(n) || '') : ''; }
	function isAdmin() { return bodyAttr('data-at-admin') === '1'; }

	function mkIconBtn(icon, label, cls) {
		var b = el('button', 'at-ib ' + (cls || ''), ic(icon));
		b.type = 'button'; b.title = label; b.setAttribute('aria-label', label);
		return b;
	}

	function chipCount(node) {
		var m = /(\d+)\s*\/\s*(\d+)/.exec(node ? node.textContent : '');
		return m ? { a: parseInt(m[1], 10), b: parseInt(m[2], 10) } : { a: 0, b: 0 };
	}

	function buildHeader() {
		var top = doc.querySelector('.div_fixed_top');
		if (!top || top.querySelector('.at-brand')) { return; }
		var home = model.sections.length ? model.sections[0] : null;
		var homeHref = (home && home.href) || '/display.php?frm_action=show';

		var brand = el('a', 'at-brand', '<span class="at-brand-mark"><img src="/theme/img/vahanak.svg" width="32" height="32" alt="" decoding="async"></span><span class="at-brand-name">Vahanak</span>');
		brand.href = homeHref;
		brand.setAttribute('aria-label', 'Vahanak home');
		top.insertBefore(brand, top.firstChild);

		// No server / page crumb in the top bar: the page's own breadcrumb is under it.

		var cmd = el('button', 'at-cmd', ic('search') + '<span>Search or run a command</span><span class="at-kbd">' + CTRL + (IS_MAC ? 'K' : ' K') + '</span>');
		cmd.type = 'button';
		cmd.setAttribute('aria-label', 'Search or run a command');
		cmd.addEventListener('click', openPalette);
		top.insertBefore(cmd, brand.nextSibling);

		var tools = el('div', 'at-tools');

		health = el('span', 'at-hchip', '<span class="at-dot"></span><span class="at-hchip-t"></span>');
		health.hidden = true;
		tools.appendChild(health);

		var clock = doc.getElementById('clock_div');
		if (clock) { tools.appendChild(clock); }

		// Message / Ticket: icon buttons with a count; the legacy chips stay in the DOM (hidden)
		[['div_smessage', 'mail', 'Message'], ['div_ticket', 'ticket', 'Ticket']].forEach(function (spec) {
			try {
			var src = doc.getElementById(spec[0]);
			var a = src && src.closest('a');
			if (!src || !a) { return; }
			var c = chipCount(src);
			var b = el('a', 'at-ib at-hide-sm', ic(spec[1]));
			b.href = a.href;
			var label = (src.getAttribute('title') || spec[2]) + ' ' + c.a + '/' + c.b;
			b.title = clean(src.textContent) || label;
			b.setAttribute('aria-label', b.title);
			// Attention marker is a red dot, never a number: Ticket = an unread ticket, Message = an unread message
			var needsAttention = spec[0] === 'div_ticket' ? src.classList.contains('kloxo-has-unread') : c.a > 0;
			if (needsAttention) {
				b.appendChild(el('span', 'at-badge at-badge-dot', ''));
			}
			tools.appendChild(b);
			} catch (e) { /* a chip we cannot read is left out; the rest of the bar still builds */ }
		});

		// The Status toast opens by itself for alerts/info (kloxo-toast.js); the header has no Status icon

		var res = mkIconBtn('pie', 'Resource usage', 'at-res-btn');
		res.setAttribute('data-res', '');
		res.addEventListener('click', function () { if (AtlasHome() && AtlasHome().openRes) { AtlasHome().openRes(); } });
		tools.appendChild(res);

		if (model.help) {
			var hb = mkIconBtn('help', model.help.label, 'at-hide-sm');
			hb.addEventListener('click', openHelp);
			tools.appendChild(hb);
		}
		var th = el('button', 'at-ib at-theme', '<span class="at-moon">' + ic('moon') + '</span><span class="at-sun">' + ic('sun') + '</span>');
		th.type = 'button'; th.title = 'Light / dark'; th.setAttribute('aria-label', 'Switch light or dark theme');
		th.addEventListener('click', toggleTheme);
		tools.appendChild(th);
		if (model.logout) {
			var lb = el('button', 'at-btn at-logout at-hide-sm', esc(model.logout.label));
			lb.type = 'button'; lb.setAttribute('aria-label', model.logout.label);
			lb.addEventListener('click', askLogout);
			tools.appendChild(lb);
		}
		top.appendChild(tools);
	}

	function syncThemeIcons() {
		if (!bnav) { return; }
		var t = bnav.querySelector('[data-act="theme"] svg');
		if (t) { t.outerHTML = ic(isDark() ? 'sun' : 'moon'); }
	}

	function buildDock() {
		var wrap = el('div', 'at-dockwrap');
		dock = el('nav', 'at-dock');
		dock.setAttribute('aria-label', 'Sections');
		model.sections.forEach(function (sec, i) {
			var hasMenu = sec.groups.length > 0;
			var b = el(hasMenu ? 'button' : 'a', 'at-dk', '<i aria-hidden="true">' + (i + 1) + '</i>' + ic(SECTION_ICON[sec.key] || 'grid'));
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
			}
			dock.appendChild(b);
			if (i === 0 && model.sections.length > 1) { dock.appendChild(el('span', 'at-dk-sep')); }
		});
		dock.appendChild(el('span', 'at-dk-sep'));
		var s = el('button', 'at-dk', '<i aria-hidden="true">9</i>' + ic('star'));
		s.type = 'button'; s.setAttribute('data-label', 'Pinned'); s.setAttribute('data-i', 'pins'); s.setAttribute('aria-label', 'Pinned');
		s.setAttribute('aria-haspopup', 'true'); s.setAttribute('aria-expanded', 'false');
		s.addEventListener('click', function () { if (openSec === 'pins') { closeFly(); } else { openFly('pins'); } });
		dock.appendChild(s);
		// moving over another section while a menu is open switches to it (mouse only)
		dock.addEventListener('mouseover', function (e) {
			if (openSec === -1 || !win.matchMedia || !win.matchMedia('(hover: hover)').matches) { return; }
			var b = e.target.closest ? e.target.closest('.at-dk[data-i]') : null;
			if (!b || b.tagName !== 'BUTTON') { return; }
			var v = b.getAttribute('data-i');
			if (v !== String(openSec)) { openFly(v === 'pins' ? 'pins' : parseInt(v, 10)); }
		});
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
		fly.innerHTML = '<div class="at-fly-grip"></div><div class="at-fhead"><div class="at-ftabs" role="tablist"></div></div>' +
			'<p class="at-fhint">Arrow keys move. P pins the highlighted item. Esc closes.</p><div class="at-fbody"></div><div class="at-ffoot"></div>';
		var close = el('button', 'at-ib at-fclose', ic('x'));
		close.type = 'button'; close.setAttribute('aria-label', 'Close menu');
		close.addEventListener('click', closeFly);
		fly.querySelector('.at-fhead').appendChild(close);
		var tabs = fly.querySelector('.at-ftabs');
		model.sections.forEach(function (sec, i) {
			if (!sec.groups.length) { return; }
			var t = el('button', 'at-ftab', ic(SECTION_ICON[sec.key] || 'grid') + esc(sec.label));
			t.type = 'button';
			t.setAttribute('data-i', String(i));
			t.setAttribute('aria-pressed', 'false');
			t.addEventListener('click', function () { openFly(i); });
			tabs.appendChild(t);
		});
		var pt = el('button', 'at-ftab', ic('star') + 'Pinned');
		pt.type = 'button'; pt.setAttribute('data-i', 'pins'); pt.setAttribute('aria-pressed', 'false');
		pt.addEventListener('click', function () { openFly('pins'); });
		tabs.appendChild(pt);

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
		var rb = el('button', 'at-chip', ic('pie') + 'Resources');
		rb.type = 'button';
		rb.addEventListener('click', function () { closeFly(); if (AtlasHome() && AtlasHome().openRes) { AtlasHome().openRes(); } });
		foot.appendChild(rb);
		if (model.help) {
			var h = el('button', 'at-chip', ic('help') + esc(model.help.label));
			h.type = 'button'; h.addEventListener('click', openHelp); foot.appendChild(h);
		}
		var tt = el('button', 'at-chip', ic(isDark() ? 'sun' : 'moon') + 'Theme');
		tt.type = 'button';
		tt.addEventListener('click', function () { toggleTheme(); closeFly(); });
		foot.appendChild(tt);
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
		var list = [
			{ act: 'home', icon: 'home', label: (home && home.label) || 'Home', href: (home && home.href) || '/display.php?frm_action=show' },
			{ act: 'menu', icon: 'grid', label: 'Menu' },
			{ act: 'search', icon: 'search', label: 'Search' }
		];
		if (model.help) { list.push({ act: 'help', icon: 'help', label: model.help.label }); }
		list.push({ act: 'theme', icon: isDark() ? 'sun' : 'moon', label: 'Theme' });
		list.forEach(function (it) {
			var n = el(it.href ? 'a' : 'button', 'at-bn', ic(it.icon) + '<span>' + esc(it.label) + '</span>');
			n.setAttribute('data-act', it.act);
			if (it.href) { n.href = it.href; } else { n.type = 'button'; }
			n.addEventListener('click', function () {
				if (it.act === 'menu') {
					if (openSec !== -1) { closeFly(); } else { openFly(firstMenuIndex()); }
				} else if (it.act === 'search') { openPalette(); }
				else if (it.act === 'help') { openHelp(); }
				else if (it.act === 'theme') { toggleTheme(); }
			});
			bnav.appendChild(n);
		});
		layer.appendChild(bnav);
	}

	function isHomePage() {
		return !!doc.querySelector('.div_home_page');
	}

	/* ------------------------------------------------------------ which dock section the page belongs to */
	function pageSig(search) {
		var q = {};
		String(search || '').replace(/^\?/, '').split('&').forEach(function (part) {
			if (!part) { return; }
			var i = part.indexOf('=');
			try {
				q[decodeURIComponent(part.slice(0, i < 0 ? part.length : i))] = i < 0 ? '' : decodeURIComponent(part.slice(i + 1).replace(/\+/g, ' '));
			} catch (e) { /* malformed escape: ignore this pair */ }
		});
		var cls = [];
		for (var n = 0; n < 8; n++) {
			var c = q['frm_o_o[' + n + '][class]'];
			if (c === undefined) { break; }
			cls.push(c);
		}
		return { cls: cls, cname: q.frm_o_cname || '', sub: q.frm_subaction || '', act: q.frm_action || '' };
	}
	function sameList(a, b) {
		return a.length === b.length && a.every(function (v, i) { return v === b[i]; });
	}
	// how well a menu item's link describes the current page (0 = unrelated)
	function scoreItem(cur, it) {
		if (it.cname === '' && it.cls.length === 0) { return it.sub !== '' && it.sub === cur.sub && cur.cls.length === 0 && cur.cname === '' ? 30 : 0; }
		if (sameList(it.cls, cur.cls)) {
			if (it.cname === cur.cname) { return 20 + (it.sub === cur.sub ? 5 : 0); }
			return it.cname === '' ? 9 : 8;
		}
		if (it.cls.length && cur.cls.length > it.cls.length && sameList(it.cls, cur.cls.slice(0, it.cls.length))) {
			// a menu entry that lists this kind of object under the same parent (Task > Mail Accounts for one account's pages)
			if (it.cname !== '' && cur.cls.length === it.cls.length + 1 && cur.cls[cur.cls.length - 1] === it.cname) { return 19; }
			// the plain "show the parent object" link is the Home entry: pages below it are not Home
			if (it.cname === '' && it.sub === '') { return 0; }
		}
		return 0;
	}
	var TASK_CLASS = { client: 1, domain: 1, web: 1, mmail: 1, mailaccount: 1, mailforward: 1, mailinglist: 1, mysqldb: 1, ftpuser: 1, cron: 1, addondomain: 1, subdomain: 1, dns: 1 };
	// A form post (tab, Search, Show All, pager) lands on a bare /display.php with no query string; the page still
	// carries its object path in hidden inputs and in the beige tab links, so read it from there.
	function pageSigFromDom() {
		var cur = { cls: [], cname: '', sub: '', act: '' };
		var scope = doc.querySelector('.td_top_align');
		if (!scope) { return cur; }
		var forms = scope.querySelectorAll('form');
		for (var f = 0; f < forms.length && !cur.cls.length; f++) {
			var cls = [], cname = '';
			Array.prototype.forEach.call(forms[f].querySelectorAll('input[type="hidden"]'), function (inp) {
				var m = /^frm_o_o\[(\d+)\]\[class\]$/.exec(inp.name || '');
				if (m) { cls[parseInt(m[1], 10)] = inp.value; }
				if (inp.name === 'frm_o_cname') { cname = inp.value; }
			});
			cls = cls.filter(function (v) { return v !== undefined; });
			if (cls.length || cname) { cur.cls = cls; cur.cname = cname; }
		}
		if (!cur.cls.length && !cur.cname) {
			var links = doc.querySelectorAll('.div_tab_block a[href*="frm_o_o"], .div_tab_block a[href*="frm_o_cname"]');
			if (links.length) {
				var h = links[0].getAttribute('href') || '';
				var t = pageSig(h.indexOf('?') < 0 ? '' : h.slice(h.indexOf('?')));
				cur.cls = t.cls; cur.cname = t.cname;
			}
		}
		return cur;
	}
	function dashboardShown() {
		if (doc.querySelector('.at-home')) { return true; }
		var t = doc.querySelector('table.div_home_page');
		return !!(t && win.getComputedStyle(t).display !== 'none');
	}
	function activeSectionIndex() {
		var cur = pageSig(win.location.search);
		if (!cur.cls.length && !cur.cname && !cur.sub) {
			if (dashboardShown() && (cur.act === '' || cur.act === 'show')) { return 0; }   // the dashboard itself
			cur = pageSigFromDom();
			if (!cur.cls.length && !cur.cname) { return -1; }
		}
		var best = 0, bestIdx = -1;
		model.sections.forEach(function (sec, i) {
			sec.groups.forEach(function (g) {
				g.items.forEach(function (it) {
					var h = it.a ? (it.a.getAttribute('href') || '') : '';
					if (!h || h.charAt(0) === '#' || /^javascript/i.test(h)) { return; }
					var sig = pageSig(h.indexOf('?') < 0 ? '' : h.slice(h.indexOf('?')));
					var sc = scoreItem(cur, sig);
					if (sc > best) { best = sc; bestIdx = i; }
				});
			});
		});
		if (bestIdx < 0) {
			var want = '';
			if (cur.cname.indexOf('all_') === 0) { want = 'administration'; }
			else if (cur.cls.length && cur.cls[0] === 'pserver') { want = 'server'; }
			else if (cur.cls.length && TASK_CLASS[cur.cls[0]]) { want = 'task'; }
			else if (!cur.cls.length && TASK_CLASS[cur.cname]) { want = 'task'; }
			model.sections.forEach(function (sec, i) { if (want && sec.key === want && bestIdx < 0) { bestIdx = i; } });
		}
		return bestIdx;
	}
	function markActiveSection() {
		if (!dock) { return; }
		var idx = -1;
		try { idx = activeSectionIndex(); } catch (e) { idx = isHomePage() ? 0 : -1; }
		Array.prototype.forEach.call(dock.querySelectorAll('.at-dk[data-i]'), function (b) {
			var on = String(idx) === b.getAttribute('data-i');
			b.setAttribute('data-active', String(on));
			if (on) { b.setAttribute('aria-current', 'page'); } else { b.removeAttribute('aria-current'); }
		});
	}

	var booted = false;
	// One broken piece (an odd menu entry, a missing legacy chip) must not throw the whole Atlas chrome away and
	// bring the old header back: every step after the header runs on its own, and the failure is recorded in
	// html[data-at-error] (read it in the browser console: document.documentElement.dataset.atError).
	function bootStep(name, fn) {
		try { fn(); return true; } catch (err) {
			var prev = root.getAttribute('data-at-error');
			root.setAttribute('data-at-error', (prev ? prev + ' | ' : '') + name + ': ' + (err && err.message ? err.message : String(err)));
			if (win.console && win.console.error) { win.console.error('Atlas chrome step failed: ' + name, err); }
			return false;
		}
	}
	function bootFallback() {
		root.classList.remove('at-js');
		// undo a half-built header so the legacy bar is not shown next to Atlas leftovers
		var top = doc.querySelector('.div_fixed_top');
		if (top) {
			var clock = doc.getElementById('clock_div');
			Array.prototype.forEach.call(top.querySelectorAll(':scope > .at-brand, :scope > .at-cmd, :scope > .at-tools'), function (n) {
				if (clock && n.contains(clock)) { top.appendChild(clock); }
				n.parentNode.removeChild(n);
			});
		}
		if (layer && layer.parentNode) { layer.parentNode.removeChild(layer); }
	}
	function boot() {
		if (booted) { return; }
		booted = true;
		if (EMBED) { return; }   // chooser list inside the modal iframe: content only, no chrome
		if (!bootStep('menu', function () { model = parseMenu(); })) {
			model = { sections: [], help: null, logout: null, logoutMsg: '' };
		}
		if (!model.sections.length) {
			// mail-account logins have no menu: keep header, skip dock
			bootFallback();
			return;
		}
		bootStep('index', function () { indexItems(); });
		bootStep('pins', function () { loadPins(); });
		bootStep('layer', function () {
			layer = el('div', 'at-layer');
			(doc.body || root).appendChild(layer);
		});
		if (!layer) { bootFallback(); return; }
		if (!bootStep('header', buildHeader)) {
			// no Atlas header: the legacy one is the only usable chrome
			bootFallback();
			return;
		}
		bootStep('dock', buildDock);
		bootStep('flyout', buildFly);
		bootStep('bottom-nav', buildBnav);
		bootStep('palette', buildPalette);
		bootStep('dialog', buildDialog);
		bootStep('stars', refreshStars);
		root.classList.add('at-ready');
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

	/* "Switch To Another [select]" bar: move it into the title band (between the title and the login hint)
	   instead of a full-width bar above the content. If anything is missing the bar stays where it was. */
	function moveSwitch() {
		var sw = doc.querySelector('.td_top_align > .div_select_switch:not(.kloxo-llog-toolbar)');
		if (!sw || sw.closest('.tbl_navigation')) { return; }
		var row = doc.querySelector('.verb4 .tbl_navigation > tbody > tr');
		var cells = row ? row.children : null;
		if (!cells || cells.length < 2) { sw.classList.add('at-switch-keep'); return; }
		var td = doc.createElement('td');
		td.className = 'at-switch-td';
		td.appendChild(sw);
		row.insertBefore(td, cells[cells.length - 1]);
	}

	/* Breadcrumb first, tabs below it. The legacy page prints the tab strip above the content card (which holds the
	   breadcrumb as its header); move the strip into the card right after the breadcrumb. Pages without both stay as
	   they are. */
	function moveTabs() {
		var tabs = doc.querySelector('.div_mmm_simplicity > .div_tab_block');
		var crumb = doc.querySelector('.div_content > .verb4');
		if (tabs && crumb && crumb.parentNode) {
			crumb.parentNode.insertBefore(tabs, crumb.nextSibling);
		}
		root.classList.add('at-tabs-ready');
	}

	function pageTitle() {
		var c = doc.querySelector('.verb4 .tbl_navigation td');
		return c ? clean(c.textContent).replace(/[{}]/g, '').trim() : '';
	}
	function setTitle() {
		// The browser tab always shows just the product name (with the favicon); the page
		// name lives in the breadcrumb. Legacy page titles also carry icon-font glyphs that
		// render as an empty box in a tab.
		if (doc.title !== 'Vahanak') { doc.title = 'Vahanak'; }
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

	/* Backup / Restore show page: the legacy page prints three stacked forms (Backup Now, Restore From File, Restore From
	   FTP). Rebuild the page around them: a hero with the state of the account's backups and a three-step ribbon, then
	   the forms as cards in a grid (own icon/colour, the long note folded into a details box, status rows as pills).
	   The forms themselves (fields, names, handlers, tokens) are moved, not rewritten, so posting is unchanged. */
	var BK_ICON = {
		shield: '<path d="M12 3l7 3v5c0 4.5-3 8.2-7 10-4-1.8-7-5.5-7-10V6l7-3z"/><path d="M9 12l2 2 4-4"/>',
		backup: '<path d="M12 16V4"/><path d="M8 8l4-4 4 4"/><path d="M4 15v3a2 2 0 002 2h12a2 2 0 002-2v-3"/>',
		file: '<path d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8l-5-5z"/><path d="M14 3v5h5"/><path d="M12 11v6"/><path d="M9.5 14.5L12 17l2.5-2.5"/>',
		ftp: '<rect x="4" y="4" width="16" height="6" rx="2"/><rect x="4" y="14" width="16" height="6" rx="2"/><path d="M8 7h.01M8 17h.01"/><path d="M12 10v4"/>',
		info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>',
		arrow: '<path d="M5 12h14M13 6l6 6-6 6"/>'
	};
	function bkSvg(name, cls) {
		return '<svg class="' + (cls || 'bk-ic') + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + BK_ICON[name] + '</svg>';
	}
	function bkRows(form) {
		var out = {};
		Array.prototype.forEach.call(form.querySelectorAll('div[align="left"][style*="padding:10px"]'), function (row) {
			var n = row.firstChild, label = '';
			while (n && !label) { if (n.nodeType === 3) { label = clean(n.nodeValue); } n = n.nextSibling; }
			if (label) { out[label] = row; }
		});
		return out;
	}
	function bkValue(row) {
		var box = row ? row.querySelector(':scope > div') : null;
		return box ? clean(box.textContent) : '';
	}
	function buildBackupPage() {
		if (doc.querySelector('.bk')) { return; }
		var fb = doc.querySelector('.div_content form[name^="backup_now"]');
		if (!fb || !fb.parentNode) { return; }
		var ff = doc.querySelector('.div_content form[name^="restore_from_file"]');
		var fp = doc.querySelector('.div_content form[name^="restore_from_ftp"]');
		var specs = [
			{ f: fb, cls: 'bk-backup', icon: 'backup', hint: 'Make an archive of this account now' },
			{ f: ff, cls: 'bk-file', icon: 'file', hint: 'Put a saved archive back' },
			{ f: fp, cls: 'bk-ftp', icon: 'ftp', hint: 'Fetch the archive from your FTP server' }
		].filter(function (s) { return s.f; });

		var rb = bkRows(fb), rf = ff ? bkRows(ff) : {};
		var ftp = bkValue(rb['Upload Files To Remote Server']);
		var lastB = bkValue(rb['Last Backup Status']);
		var lastR = bkValue(rf['Last Restore Status']);
		var scope = clean((fb.querySelector('span') || {}).textContent || '').replace(/^.*\sfor\s+/, '');

		var host = fb.parentNode;
		host.classList.add('bk-host');
		var page = el('section', 'bk');
		var chips = [];
		chips.push(['bk-chip' + (/not set/i.test(ftp) || !ftp ? '' : ' bk-on'), 'Remote copy', /not set/i.test(ftp) || !ftp ? 'This server only' : 'FTP upload on']);
		chips.push(['bk-chip', 'Last backup', lastB || 'None yet']);
		chips.push(['bk-chip', 'Last restore', lastR || 'None yet']);
		var hero = el('div', 'bk-hero',
			'<div class="bk-hero-top"><div class="bk-hero-badge">' + bkSvg('shield', 'bk-ic') + '</div>' +
			'<div class="bk-hero-txt"><h2>Backup &amp; Restore</h2>' +
			'<p>Keep a safe copy of ' + (scope ? '<b>' + esc(scope) + '</b>' : 'this account') + ': panel records, websites, mail, databases and certificates.</p></div></div>' +
			'<ol class="bk-flow"><li><span>1</span>Back up</li><li class="bk-sep">' + bkSvg('arrow', 'bk-ic') + '</li>' +
			'<li><span>2</span>Keep the archive</li><li class="bk-sep">' + bkSvg('arrow', 'bk-ic') + '</li>' +
			'<li><span>3</span>Restore anywhere</li></ol>' +
			'<div class="bk-chips">' + chips.map(function (c) {
				return '<div class="' + c[0] + '"><em>' + esc(c[1]) + '</em><b>' + esc(c[2]) + '</b></div>';
			}).join('') + '</div>');
		page.appendChild(hero);

		var grid = el('div', 'bk-grid');
		page.appendChild(grid);
		host.insertBefore(page, specs[0].f);

		specs.forEach(function (s) {
			var f = s.f, title = f.querySelector(':scope > div[style*="width: 400px"], :scope > div[style*="width:400px"]');
			var t = title ? clean(title.textContent) : '';
			var m = /^(.*?)\s+for\s+(.+)$/.exec(t);
			var name = m ? m[1] : (t || 'Backup');
			var card = el('div', 'bk-card ' + s.cls);
			var head = el('div', 'bk-head',
				'<div class="bk-badge">' + bkSvg(s.icon, 'bk-ic') + '</div>' +
				'<div class="bk-htxt"><h3>' + esc(name) + '</h3><span>' + esc(s.hint) + '</span></div>');
			if (title && title.parentNode) { title.parentNode.removeChild(title); }
			f.insertBefore(head, f.firstChild);
			Array.prototype.forEach.call(f.querySelectorAll('div[align="left"][style*="padding:10px"]'), function (row) {
				var n = row.firstChild, label = '';
				while (n && !label) { if (n.nodeType === 3) { label = clean(n.nodeValue); } n = n.nextSibling; }
				var box = row.querySelector(':scope > div');
				if (/^(Before You Backup|After You Restore)$/i.test(label) && box) {
					var d = el('details', 'bk-note');
					var sm = el('summary', null, bkSvg('info', 'bk-ic') + '<span>' + esc(label) + '</span>');
					d.appendChild(sm);
					var body = el('div', 'bk-note-body');
					body.textContent = box.textContent.replace(/\s+/g, ' ').trim();
					d.appendChild(body);
					row.parentNode.replaceChild(d, row);
				} else if (/Status$/i.test(label) && box) {
					row.classList.add('bk-status');
					if (!clean(box.textContent)) { box.textContent = 'Nothing yet'; box.classList.add('bk-none'); }
				} else if (box && !row.querySelector('input, select, textarea')) {
					row.classList.add('bk-status');
				}
			});
			f.classList.add('bk-form');
			f.parentNode.insertBefore(card, f);
			card.appendChild(f);
			grid.appendChild(card);
		});
		root.classList.add('at-bk');
	}

	function api() {
		return {
			doc: doc, win: win, layer: function () { return layer; }, model: function () { return model; },
			items: function () { return items; }, byKey: function (k) { return byKey[k]; },
			el: el, esc: esc, ic: ic, clean: clean, toast: toast, isAdmin: isAdmin, bodyAttr: bodyAttr,
			pins: { items: pinItems, has: pinned, toggle: togglePin, onChange: function (fn) { pinListeners.push(fn); } },
			activate: activate, realHref: realHref, health: function () { return health; },
			openPalette: openPalette, openHelp: openHelp, closeAll: closeAll, refreshStars: refreshStars,
			isHome: isHomePage, pageTitle: pageTitle, addIcon: function (name, svg) { P[name] = svg; }
		};
	}

	// The Status toast is printed inside the fixed top bar. The Atlas bar has a backdrop-filter, which turns it into the
	// containing block of every fixed descendant: the toast was laid out relative to the bar and ended up above the screen
	// (top -80px), so no toast was ever visible. Hang it on <body> instead.
	function portalToasts() {
		var body = doc.body;
		if (!body) { return; }
		Array.prototype.forEach.call(doc.querySelectorAll('.div_fixed_top #div_cfstatus, .div_fixed_top #kloxo-live-toast'), function (t) {
			body.appendChild(t);
		});
	}

	/* Action-name popover for the small icons in list rows (status, type, DNS, stats, webmail, rename, ...).
	   The rows already carry the name as a native `title`, which shows after ~1s, only on the icon's few
	   pixels, and not at all on some browsers/screens. Here the name pops up at once above the icon. The
	   title is moved to data-at-tip on the link (so the native bubble does not show twice) and, when a
	   row icon has no title, the name is built from the link's own action (a=... / sa=... / c=...). */
	var tipEl = null, tipFor = null, tipTimer = 0, tipsOn = false;
	function tipText(a) {
		var t = a.getAttribute('data-at-tip');
		if (t !== null) { return t; }
		var names = [];
		var wrap = a.parentNode && a.parentNode.tagName === 'SPAN' ? a.parentNode : null;
		[wrap].concat(Array.prototype.slice.call(a.querySelectorAll('[title]'))).concat([a]).forEach(function (n) {
			if (n && n.getAttribute && n.hasAttribute('title')) {
				var v = (n.getAttribute('title') || '').replace(/\s+/g, ' ').trim();
				if (v && names.indexOf(v) < 0) { names.push(v); }
				n.removeAttribute('title');   // keep the Atlas popover the only one
			}
		});
		t = names[0] || '';
		if (!t) {
			var href = a.getAttribute('href') || '';
			var m = /[?&](?:frm_subaction|sa)=([A-Za-z0-9_]+)/.exec(href) || /[?&](?:frm_o_cname|c)=([A-Za-z0-9_]+)/.exec(href) || /[?&](?:frm_action|a)=([A-Za-z0-9_]+)/.exec(href);
			if (m) { t = m[1].replace(/_+/g, ' ').replace(/^\w/, function (c) { return c.toUpperCase(); }); }
		}
		a.setAttribute('data-at-tip', t);
		return t;
	}
	function tipHide() {
		win.clearTimeout(tipTimer);
		tipFor = null;
		if (tipEl) { tipEl.classList.remove('on'); }
	}
	function tipShow(a) {
		var text = tipText(a);
		if (!text) { return; }
		if (!tipEl) {
			tipEl = el('div', 'at-tip');
			tipEl.setAttribute('role', 'tooltip');
			(doc.body || root).appendChild(tipEl);
		}
		tipEl.textContent = text;
		tipEl.style.left = '0px';
		tipEl.style.top = '0px';
		var r = (a.querySelector('.kloxo-ri, img, svg') || a).getBoundingClientRect();
		var w = tipEl.offsetWidth, h = tipEl.offsetHeight;
		var left = Math.max(6, Math.min(r.left + r.width / 2 - w / 2, root.clientWidth - w - 6));
		var top = r.top - h - 8;
		var below = top < 6;
		if (below) { top = r.bottom + 8; }
		tipEl.classList.toggle('below', below);
		tipEl.style.left = Math.round(left) + 'px';
		tipEl.style.top = Math.round(top) + 'px';
		tipEl.style.setProperty('--at-tip-x', Math.round(r.left + r.width / 2 - left) + 'px');
		tipEl.classList.add('on');
	}
	function tipTarget(n) {
		return n && n.closest ? n.closest('td.collist a.insidelist') : null;
	}
	function initTips() {
		if (tipsOn) { return; }
		tipsOn = true;
		doc.addEventListener('mouseover', function (e) {
			var a = tipTarget(e.target);
			if (!a) { return; }
			if (a === tipFor) { return; }
			tipHide();
			tipFor = a;
			tipTimer = win.setTimeout(function () { if (tipFor === a) { tipShow(a); } }, 90);
		}, true);
		doc.addEventListener('mouseout', function (e) {
			var a = tipTarget(e.target);
			if (a && (!e.relatedTarget || !a.contains(e.relatedTarget))) { tipHide(); }
		}, true);
		doc.addEventListener('focusin', function (e) {
			var a = tipTarget(e.target);
			if (a) { tipFor = a; tipShow(a); }
		}, true);
		doc.addEventListener('focusout', tipHide, true);
		doc.addEventListener('click', tipHide, true);
		doc.addEventListener('scroll', tipHide, true);
		win.addEventListener('resize', tipHide);
	}

	function enhance() {
		try { initTips(); } catch (e) { /* cosmetic */ }
		boot();
		try { portalToasts(); } catch (e) { /* cosmetic */ }
		try { tidyBanners(); } catch (e) { /* cosmetic */ }
		try { tidyCrumb(); } catch (e) { /* cosmetic */ }
		try { wrapTables(); } catch (e) { /* cosmetic */ }
		try { moveTabs(); } catch (e) { root.classList.add('at-tabs-ready'); }
		try { moveSwitch(); } catch (e) { var sw0 = doc.querySelector('.div_select_switch'); if (sw0) { sw0.classList.add('at-switch-keep'); } }
		try { buildBackupPage(); } catch (e) { root.setAttribute('data-at-error-bk', String(e && e.message)); }
		try { setTitle(); } catch (e) { /* cosmetic */ }
		if (layer && win.AtlasHome && win.AtlasHome.init) {
			try { win.AtlasHome.init(api()); } catch (err) {
				if (win.console && win.console.error) { win.console.error('Atlas home failed, legacy home kept', err); }
			}
		}
		markActiveSection();   // after AtlasHome: the rebuilt dashboard is what marks the real Home page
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
	function focusRow(delta) {
		var rows = Array.prototype.slice.call(fly.querySelectorAll('.at-fitem'));
		if (!rows.length) { return; }
		var i = rows.indexOf(doc.activeElement);
		var n = i < 0 ? (delta > 0 ? 0 : rows.length - 1) : Math.max(0, Math.min(rows.length - 1, i + delta));
		rows[n].focus();
		rows[n].scrollIntoView({ block: 'nearest' });
	}
	function tabOrder() {
		var ids = [];
		model.sections.forEach(function (s, i) { if (s.groups.length) { ids.push(i); } });
		ids.push('pins');
		return ids;
	}
	function stepTab(d) {
		var ids = tabOrder();
		var i = ids.indexOf(openSec);
		var n = ids[(i + d + ids.length) % ids.length];
		openFly(n, true);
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
			if (AtlasHome() && AtlasHome().resOpen && AtlasHome().resOpen()) { AtlasHome().closeRes(); return; }
			if (fly && fly.classList.contains('on')) { closeFly(); }
			return;
		}
		if (e.metaKey || e.ctrlKey || e.altKey) { return; }
		if (fly && fly.classList.contains('on') && !typing(e.target)) {
			if (e.key === 'ArrowDown') { e.preventDefault(); focusRow(1); return; }
			if (e.key === 'ArrowUp') { e.preventDefault(); focusRow(-1); return; }
			if (e.key === 'ArrowRight') { e.preventDefault(); stepTab(1); return; }
			if (e.key === 'ArrowLeft') { e.preventDefault(); stepTab(-1); return; }
			if (e.key === 'p' || e.key === 'P') {
				var row = doc.activeElement && doc.activeElement.closest ? doc.activeElement.closest('.at-frow') : null;
				if (row) { e.preventDefault(); togglePin(row.getAttribute('data-key')); return; }
			}
		}
		if (typing(e.target)) { return; }
		if (doc.querySelector('.kloxo-modal-required')) { return; }
		if (pal && pal.classList.contains('on')) { return; }
		if (dlg && dlg.classList.contains('on')) { return; }
		if (e.key === '/') { e.preventDefault(); openPalette(); }
		else if (e.key === '?') { e.preventDefault(); openHelp(); }
		else if (e.key === 't' || e.key === 'T') { toggleTheme(); }
		else if (/^[1-9]$/.test(e.key)) {
			var n = parseInt(e.key, 10);
			if (n === 9) { e.preventDefault(); openFly('pins', true); return; }
			var sec = model.sections[n - 1];
			if (!sec) { return; }
			e.preventDefault();
			if (sec.groups.length) { openFly(n - 1, true); } else if (sec.a) { activate(sec.a); }
		}
	});

	if (doc.readyState === 'loading') {
		doc.addEventListener('DOMContentLoaded', enhance);
	} else {
		enhance();
	}

	win.AtlasChrome = { boot: boot, enhance: enhance, toggleTheme: toggleTheme, openPalette: openPalette, openHelp: openHelp, markActive: markActiveSection, api: api };
})(window, document);
