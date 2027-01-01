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
 * Menu actions click the original anchor, so permissions, CSRF forms and post-links
 * behave exactly as before. Pinned items are the exception: they are saved for this
 * account in the panel database (theme/lbin/atlas-pins.php).
 *
 * Loaded in <head> (theme + at-js flag apply before first paint). AtlasChrome.boot() is
 * called right after the header markup; AtlasChrome.enhance() runs at DOMContentLoaded.
 * The legacy header is never shown again: a failed build keeps at-js and reloads once.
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
		sun: '<circle cx="12" cy="12" r="3.4"/><path d="M12 2.2v3.2M12 18.6v3.2M2.2 12h3.2M18.6 12h3.2M4.4 4.4l2.3 2.3M17.3 17.3l2.3 2.3M4.4 19.6l2.3-2.3M17.3 6.7l2.3-2.3"/>',
		moon: '<path d="M20 14.5A8 8 0 0 1 9.5 4 8 8 0 1 0 20 14.5Z"/>',
		help: '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.2a2.7 2.7 0 0 1 5.2 1c0 1.8-2.7 2.3-2.7 4"/><path d="M12 17.5h.01"/>',
		logout: '<path fill="currentColor" d="M288 0c0-17.7-14.3-32-32-32S224-17.7 224 0l0 256c0 17.7 14.3 32 32 32s32-14.3 32-32L288 0zM146.3 98.4c14.5-10.1 18-30.1 7.9-44.6s-30.1-18-44.6-7.9C43.4 92.1 0 169 0 256 0 397.4 114.6 512 256 512S512 397.4 512 256c0-87-43.4-163.9-109.7-210.1-14.5-10.1-34.4-6.6-44.6 7.9s-6.6 34.4 7.9 44.6c49.8 34.8 82.3 92.4 82.3 157.6 0 106-86 192-192 192S64 362 64 256c0-65.2 32.5-122.9 82.3-157.6z"/>',
		grid: '<rect x="4" y="4" width="6.5" height="6.5" rx="1.5"/><rect x="13.5" y="4" width="6.5" height="6.5" rx="1.5"/><rect x="4" y="13.5" width="6.5" height="6.5" rx="1.5"/><rect x="13.5" y="13.5" width="6.5" height="6.5" rx="1.5"/>',
		mail: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3.5 7 8.5 6 8.5-6"/>',
		ticket: '<path d="M3 9a2 2 0 0 0 0 6v3h18v-3a2 2 0 0 1 0-6V6H3v3Z"/><path d="M13 6v12"/>',
		bell: '<path d="M6 9a6 6 0 0 1 12 0c0 7 3 7 3 9H3c0-2 3-2 3-9"/><path d="M10 21a2 2 0 0 0 4 0"/>',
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
		chev: '<path d="m6 9 6 6 6-6"/>',
		'chev-l': '<path d="m15 6-6 6 6 6"/>',
		'chev-r': '<path d="m9 6 6 6-6 6"/>',
		chart: '<path d="M4 19V5"/><path d="M4 19h16"/><path d="M8 15v-4"/><path d="M12 15V8"/><path d="M16 15v-6"/>',
		window: '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18"/><path d="M7 6.5h.01M10 6.5h.01"/>',
		spark: '<path d="M12 3v4M12 17v4M3 12h4M17 12h4"/><path d="m6.2 6.2 2.4 2.4M15.4 15.4l2.4 2.4M17.8 6.2l-2.4 2.4M8.6 15.4l-2.4 2.4"/>',
		download: '<path d="M12 4v11"/><path d="m7.5 11 4.5 4.5 4.5-4.5"/><path d="M5 19h14"/>'
	};
	function ic(name, cls) {
		var box = name === 'logout' ? '0 0 512 512' : '0 0 24 24';
		var klass = name === 'logout' ? ('at-fa' + (cls ? ' ' + cls : '')) : cls;
		return '<svg viewBox="' + box + '" aria-hidden="true"' + (klass ? ' class="' + klass + '"' : '') + '>' + (P[name] || P.link) + '</svg>';
	}
	var SECTION_ICON = {
		home: 'home', administration: 'users', resource: 'layers', advanced: 'sliders',
		server: 'server', security: 'shield', basic: 'db', task: 'tasks'
	};
	// Home stays first. The rest follow the owner's section order; unknown keys keep their place at the end.
	var SECTION_ORDER = ['home', 'administration', 'resource', 'task', 'server', 'security', 'basic', 'advanced'];
	function sortSections(list) {
		var rank = {};
		SECTION_ORDER.forEach(function (k, i) { rank[k] = i; });
		return list.map(function (sec, i) { return { sec: sec, i: i }; }).sort(function (a, b) {
			var ra = Object.prototype.hasOwnProperty.call(rank, a.sec.key) ? rank[a.sec.key] : 1000 + a.i;
			var rb = Object.prototype.hasOwnProperty.call(rank, b.sec.key) ? rank[b.sec.key] : 1000 + b.i;
			return ra - rb;
		}).map(function (x) { return x.sec; });
	}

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
			// The legacy menu prints one link per target (the logged-in account, the client being viewed, the
			// local server, the synced server). When those are the same name (own Home: "admin admin";
			// single server: "localhost localhost") the chips are duplicates, so keep one per label and drop
			// the chip altogether when nothing is left to choose between (the item itself opens the first link).
			var seen = {};
			var scopes = [];
			links.forEach(function (a) {
				var lab = clean(a.textContent);
				if (lab === '' || seen[lab]) { return; }
				seen[lab] = true;
				scopes.push({ label: lab, a: a });
			});
			group.items.push({ label: loose, a: links[0], scopes: scopes.length > 1 ? scopes : [] });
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
			m.sections = sortSections(m.sections);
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

	/* ------------------------------------------------------------ pins (this account, in the panel database) */
	var DEFAULT_PINS = ['Webserver Configure', 'Services', 'UFW Firewall', 'Fail2Ban', 'Mail Server Settings'];
	var PINS_URL = '/theme/lbin/atlas-pins.php';
	var pins = [];
	var pinMeta = {};     // home|<section>|<label> -> {key, label, href, form, _item}
	var homeCatalog = {}; // live Home tiles that are not in the menu
	var pinListeners = [];
	var pinChain = (win.Promise && win.Promise.resolve) ? win.Promise.resolve() : null;
	function pinIsland() {
		var node = doc.getElementById('kloxo-pins');
		if (!node) { return null; }
		try { return JSON.parse(node.textContent || ''); } catch (e) { return null; }
	}
	function pinTokenOk(v) {
		return typeof v === 'string' && /^[A-Za-z0-9]{32,128}$/.test(v);
	}
	function loadPins() {
		var island = pinIsland();
		var raw = null;
		var fromBrowser = false;
		if (island && island.saved === true && Array.isArray(island.pins)) {
			raw = island.pins;
			try { win.localStorage.removeItem(PINS_KEY); } catch (e) { /* already gone */ }
		} else {
			try { raw = JSON.parse(win.localStorage.getItem(PINS_KEY)); } catch (e) { raw = null; }
			if (Array.isArray(raw)) { fromBrowser = true; }
		}
		if (!Array.isArray(raw)) {
			raw = [];
			DEFAULT_PINS.forEach(function (label) {
				for (var i = 0; i < items.length; i++) {
					if (items[i].label === label) { raw.push(items[i].key); break; }
				}
			});
		}
		pins = [];
		pinMeta = {};
		raw.forEach(function (p) {
			var k = pinKeyOf(p);
			if (!k || pins.indexOf(k) >= 0) { return; }
			if (byKey[k]) { pins.push(k); return; }
			var meta = homeMetaOf(p);
			if (!meta) { return; }
			pinMeta[k] = meta;
			pins.push(k);
		});
		// A list left in this browser from before pins were stored on the account.
		if (fromBrowser && island && pinTokenOk(island.token)) {
			postPins(serializePins(), island.token, true);
		}
	}
	function pinKeyOf(p) {
		if (typeof p === 'string') { return p; }
		if (p && typeof p === 'object' && typeof p.k === 'string') { return p.k; }
		return '';
	}
	function homeMetaOf(p) {
		if (!p || typeof p !== 'object' || typeof p.k !== 'string' || p.k.indexOf('home|') !== 0) { return null; }
		if (typeof p.label !== 'string' || !p.label) { return null; }
		var href = typeof p.href === 'string' ? p.href : '';
		var form = typeof p.form === 'string' ? p.form : '';
		var target = p.target === '_blank' ? '_blank' : '';
		if (!href && !form) { return null; }
		return { key: p.k, label: p.label, href: href, form: form, target: target };
	}
	function serializePins() {
		return pins.map(function (k) {
			if (byKey[k]) { return k; }
			var m = pinMeta[k] || homeCatalog[k];
			return m ? { k: k, label: m.label, href: m.href || '', form: m.form || '', target: m.target === '_blank' ? '_blank' : '' } : null;
		}).filter(Boolean);
	}
	function homeItem(key) {
		var m = pinMeta[key] || homeCatalog[key];
		if (!m) { return null; }
		if (m._item) { return m._item; }
		var node;
		if (m.form) {
			node = el('button', '');
			node.type = 'button';
			node.addEventListener('click', function () {
				var fm = doc.forms[m.form];
				if (fm) { fm.submit(); return; }
				win.location.href = '/display.php?frm_action=show';
			});
		} else {
			node = el('a', '');
			node.href = m.href || '#';
			if (m.target === '_blank') {
				node.target = '_blank';
				node.rel = 'noopener noreferrer';
			}
		}
		m._item = { key: key, label: m.label, a: node, href: m.href || '', form: m.form || '', target: m.target === '_blank' ? '_blank' : '' };
		return m._item;
	}
	function pinItem(key) { return byKey[key] || homeItem(key); }
	function registerHome(list) {
		if (!Array.isArray(list)) { return; }
		list.forEach(function (m) {
			if (!m || typeof m.key !== 'string' || m.key.indexOf('home|') !== 0 || !m.label) { return; }
			homeCatalog[m.key] = { key: m.key, label: m.label, href: m.href || '', form: m.form || '', target: m.target === '_blank' ? '_blank' : '' };
			if (pinMeta[m.key]) {
				pinMeta[m.key].label = m.label;
				pinMeta[m.key].href = m.href || pinMeta[m.key].href;
				pinMeta[m.key].form = m.form || pinMeta[m.key].form;
				pinMeta[m.key].target = m.target === '_blank' ? '_blank' : (pinMeta[m.key].target || '');
				pinMeta[m.key]._item = null;
			}
		});
	}
	function postPins(list, token, migrate) {
		if (!win.fetch || !pinTokenOk(token)) { return; }
		var body = 'frm_token=' + encodeURIComponent(token) + '&pins=' + encodeURIComponent(JSON.stringify(list));
		function send() {
			return win.fetch(PINS_URL, {
				method: 'POST',
				credentials: 'same-origin',
				cache: 'no-store',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: body
			}).then(function (r) {
				var ct = (r.headers && r.headers.get('content-type')) || '';
				if (ct.indexOf('json') === -1) { return null; }
				return r.json();
			}).then(function (j) {
				if (j && j.ok && migrate) {
					try { win.localStorage.removeItem(PINS_KEY); } catch (e) { /* storage unavailable */ }
				}
				if ((!j || !j.ok) && !migrate) {
					toast('Could not save pinned items', 'error');
				}
			}).catch(function () {
				if (!migrate) { toast('Could not save pinned items', 'error'); }
			});
		}
		if (pinChain && pinChain.then) {
			pinChain = pinChain.then(send).catch(function () { /* keep the queue alive */ });
		} else {
			send();
		}
	}
	function savePins() {
		var island = pinIsland();
		if (!island || !pinTokenOk(island.token)) { return; }
		postPins(serializePins(), island.token, false);
	}
	function pinned(key) { return pins.indexOf(key) >= 0; }
	function pinItems() { return pins.map(pinItem).filter(Boolean); }
	function appsPin(key) {
		return typeof key === 'string' && key.indexOf('home|Apps|') === 0;
	}
	function dropApps() {
		var next = pins.filter(function (k) { return !appsPin(k); });
		if (next.length === pins.length) { return; }
		pins.forEach(function (k) { if (appsPin(k)) { delete pinMeta[k]; } });
		pins = next;
		savePins();
		refreshStars();
		if (openSec === 'pins') { renderFly('pins'); }
		pinListeners.forEach(function (fn) { try { fn(); } catch (e) { /* listener failed */ } });
	}
	function togglePin(key) {
		var it = pinItem(key);
		if (!it) { return; }
		var on = !pinned(key);
		pins = on ? pins.concat([key]) : pins.filter(function (k) { return k !== key; });
		if (on && !byKey[key]) {
			var m = homeCatalog[key] || pinMeta[key];
			if (m) { pinMeta[key] = { key: key, label: m.label, href: m.href || '', form: m.form || '', target: m.target === '_blank' ? '_blank' : '' }; }
		}
		if (!on) { delete pinMeta[key]; }
		savePins();
		refreshStars();
		if (openSec === 'pins') { renderFly('pins'); }
		pinListeners.forEach(function (fn) { try { fn(); } catch (e) { /* listener failed */ } });
		toast(on ? 'Pinned \u201c' + it.label + '\u201d' : 'Unpinned \u201c' + it.label + '\u201d', 'info');
	}
	function refreshStars() {
		Array.prototype.forEach.call(doc.querySelectorAll('.at-pin'), function (b) {
			var key = b.getAttribute('data-pin');
			var it = pinItem(key);
			var on = pinned(key);
			b.setAttribute('aria-pressed', String(on));
			b.setAttribute('aria-label', (on ? 'Unpin ' : 'Pin ') + (it ? it.label : ''));
			b.classList.toggle('on', on);
		});
	}

	/* ------------------------------------------------------------ layers */
	var layer = null, scrim = null, fly = null, pal = null, dlg = null, dock = null, bnav = null;
	var notifyPop = null, notifyBtn = null;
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
	function closeNotify() {
		if (notifyPop) { notifyPop.classList.remove('on'); }
		if (notifyBtn) { notifyBtn.setAttribute('aria-expanded', 'false'); }
	}
	win.AtlasNotifyCloseDrop = closeNotify;
	function closeAll() {
		closeFly();
		closeNotify();
		[pal, dlg].forEach(function (m) { if (m) { m.classList.remove('on'); } });
		if (AtlasHome() && AtlasHome().closeRes) { AtlasHome().closeRes(true); }
	}
	function notifyCsrf() {
		return (typeof win.kloxoCsrfToken === 'string' && win.kloxoCsrfToken) ? win.kloxoCsrfToken : '';
	}
	function paintNotifyDot(unread) {
		if (!notifyBtn) { return; }
		var dot = notifyBtn.querySelector('.at-badge-dot');
		if (unread > 0) {
			if (!dot) { notifyBtn.appendChild(el('span', 'at-badge at-badge-dot', '')); }
			notifyBtn.setAttribute('aria-label', 'Notifications (' + unread + ' unread)');
		} else {
			if (dot) { dot.remove(); }
			notifyBtn.setAttribute('aria-label', 'Notifications');
		}
		notifyBtn.setAttribute('data-at-tip', notifyBtn.getAttribute('aria-label'));
		notifyBtn.removeAttribute('title');
		var chip = doc.getElementById('div_notify');
		if (chip) { chip.classList.toggle('kloxo-has-unread', unread > 0); }
	}
	function renderNotify(pack) {
		if (!notifyPop) { return; }
		var list = notifyPop.querySelector('.at-notify-drop-list');
		var empty = notifyPop.querySelector('.at-notify-drop-empty');
		var mark = notifyPop.querySelector('.at-notify-drop-read');
		var unread = pack && pack.unread ? pack.unread : 0;
		var items = pack && pack.items ? pack.items : [];
		paintNotifyDot(unread);
		if (mark) { mark.hidden = unread < 1; }
		if (!list || !empty) { return; }
		list.textContent = '';
		if (!items.length) {
			empty.hidden = false;
			list.hidden = true;
			return;
		}
		empty.hidden = true;
		list.hidden = false;
		items.forEach(function (item) {
			var kind = item.kind || 'ticketadd';
			var group = item.group || 'ticket';
			var liCls = (item.unread ? 'is-unread' : 'is-read') + ' at-notify-li at-notify-g-' + group;
			var li = el('li', liCls);
			var rowCls = 'at-notify-row at-notify-k-' + kind + ' at-notify-g-' + group + (item.unread ? ' is-unread' : ' is-read');
			var a = el('a', rowCls);
			a.href = '#';
			a.setAttribute('data-notify-id', String(item.id || 0));
			a.setAttribute('data-kloxo-nobusy', '1');
			if (item.unread) { a.appendChild(el('span', 'at-notify-dot', '')); }
			var mid = el('span', 'at-notify-mid');
			var top = el('span', 'at-notify-top');
			top.appendChild(el('span', 'at-notify-kind', esc(item.kind_label || '')));
			top.appendChild(el('span', 'at-notify-src at-notify-src-' + group, esc(item.source_label || '')));
			top.appendChild(el('span', 'at-notify-when', esc(item.when || '')));
			mid.appendChild(top);
			mid.appendChild(el('span', 'at-notify-summary', esc(item.summary || item.title || '')));
			a.appendChild(mid);
			li.appendChild(a);
			list.appendChild(li);
		});
	}
	function notifyConsumed() {
		return /(?:\?|&)frm_consumedlogin=true(?:&|$)/.test(win.location.search || '');
	}
	function notifyUrl(path) {
		if (!notifyConsumed()) { return path; }
		return path + (path.indexOf('?') >= 0 ? '&' : '?') + 'frm_consumedlogin=true';
	}
	function loadNotify() {
		return win.fetch(notifyUrl('/theme/lbin/notify-inbox.php?format=json'), {
			credentials: 'same-origin',
			headers: { Accept: 'application/json' }
		}).then(function (res) { return res.json(); }).then(function (pack) {
			renderNotify(pack || {});
			return pack;
		}).catch(function () {
			renderNotify({ unread: 0, items: [] });
		});
	}
	win.loadNotify = loadNotify;
	function openNotify() {
		if (!notifyPop || !notifyBtn) { return; }
		closeFly();
		if (pal && pal.classList.contains('on')) { closeModal(pal); }
		if (dlg && dlg.classList.contains('on')) { closeModal(dlg); }
		notifyPop.classList.add('on');
		notifyBtn.setAttribute('aria-expanded', 'true');
		loadNotify();
	}
	function toggleNotify() {
		if (notifyPop && notifyPop.classList.contains('on')) { closeNotify(); }
		else { openNotify(); }
	}
	function buildNotifyPop() {
		if (!layer || notifyPop) { return; }
		notifyPop = el('div', 'at-notify-drop');
		notifyPop.setAttribute('role', 'dialog');
		notifyPop.setAttribute('aria-label', 'Notifications');
		notifyPop.innerHTML = '<div class="at-notify-drop-bar"><strong>Notifications</strong>'
			+ '<button type="button" class="at-notify-drop-read" hidden>Mark all read</button></div>'
			+ '<p class="at-notify-drop-empty">No notifications</p>'
			+ '<ul class="at-notify-drop-list" hidden></ul>'
			+ '<a class="at-notify-drop-all" href="' + notifyUrl('/display.php?frm_action=show&frm_subaction=notifyinbox').replace(/&/g, '&amp;') + '">See all</a>';
		notifyPop.querySelector('.at-notify-drop-read').addEventListener('click', function () {
			var body = new URLSearchParams();
			body.set('frm_token', notifyCsrf());
			body.set('act', 'readall');
			body.set('format', 'json');
			if (notifyConsumed()) { body.set('frm_consumedlogin', 'true'); }
			win.fetch(notifyUrl('/theme/lbin/notify-inbox.php'), {
				method: 'POST',
				credentials: 'same-origin',
				headers: { Accept: 'application/json', 'Content-Type': 'application/x-www-form-urlencoded' },
				body: body.toString()
			}).then(function (res) { return res.json(); }).then(renderNotify).catch(function () { loadNotify(); });
		});
		layer.appendChild(notifyPop);
		doc.addEventListener('mousedown', function (e) {
			if (!notifyPop || !notifyPop.classList.contains('on')) { return; }
			if (notifyPop.contains(e.target) || (notifyBtn && notifyBtn.contains(e.target))) { return; }
			closeNotify();
		});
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
				var found = false;
				for (var i = 0; i < palIndex.length; i++) {
					if (palIndex[i].key === p.key) { rows.push(palIndex[i]); found = true; break; }
				}
				if (!found) {
					rows.push({ title: p.label, sub: 'Pinned', icon: 'star', a: p.a, hay: String(p.label).toLowerCase(), key: p.key });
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
		card.classList.remove('at-logout-dlg');
		card.style.width = wide ? 'min(42rem, 100%)' : 'min(30rem, 100%)';
		card.innerHTML = '<div class="at-dlg-h"><h2 id="at-dlg-title">' + esc(title) + '</h2><button type="button" class="at-ib" data-close aria-label="Close">' + ic('x') + '</button></div>' +
			'<div class="at-dlg-b">' + bodyHtml + '</div><div class="at-dlg-f"></div>';
		dlg.setAttribute('aria-labelledby', 'at-dlg-title');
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
		showLogoutDialog();
	}
	function showLogoutDialog() {
		var card = dlg.firstChild;
		var who = bodyAttr('data-at-user');
		card.classList.add('at-logout-dlg');
		card.style.width = 'min(24.5rem, 100%)';
		card.innerHTML = '<div class="at-logout-hero">' +
			'<button type="button" class="at-ib at-logout-x" data-close aria-label="Close">' + ic('x') + '</button>' +
			'<div class="at-logout-mark" aria-hidden="true">' + ic('logout') + '</div>' +
			'<h2 id="at-logout-title">Leaving already?</h2>' +
			'<p>Sign out of this Vahanak session. You can sign back in whenever you need the panel.</p>' +
			(who ? '<span class="at-logout-who">Signed in as <b>' + esc(who) + '</b></span>' : '') +
			'</div><div class="at-dlg-f at-logout-f">' +
			'<button type="button" class="at-x at-primary at-logout-stay">Stay signed in</button>' +
			'<button type="button" class="at-x at-logout-go">Log out</button>' +
			'</div>';
		dlg.setAttribute('aria-labelledby', 'at-logout-title');
		card.querySelector('[data-close]').addEventListener('click', function () { closeModal(dlg); });
		card.querySelector('.at-logout-stay').addEventListener('click', function () { closeModal(dlg); });
		card.querySelector('.at-logout-go').addEventListener('click', function () {
			win.location = '/lib/php/logout.php';
		});
		openModal(dlg, '.at-logout-stay');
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

		var brand = el('a', 'at-brand', '<span class="at-brand-mark"><img src="/theme/img/vahanak-logo.png" width="134" height="34" alt="Vahanak Secure Hosting Panel" decoding="async"></span>');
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
			var b = el('a', spec[0] === 'div_ticket' ? 'at-ib at-hide-sm at-ticket' : 'at-ib at-hide-sm', ic(spec[1]));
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

		try {
			var nsrc = doc.getElementById('div_notify');
			var na = nsrc && nsrc.closest('a');
			if (nsrc && na) {
				var nb = el('button', 'at-ib at-notify', ic('bell'));
				nb.type = 'button';
				nb.title = nsrc.getAttribute('title') || 'Notifications';
				nb.setAttribute('aria-label', nb.title);
				nb.setAttribute('aria-expanded', 'false');
				nb.setAttribute('aria-haspopup', 'dialog');
				if (nsrc.classList.contains('kloxo-has-unread')) {
					nb.appendChild(el('span', 'at-badge at-badge-dot', ''));
				}
				nb.addEventListener('click', function (e) {
					e.preventDefault();
					toggleNotify();
				});
				notifyBtn = nb;
				tools.appendChild(nb);
			}
		} catch (e) { /* the rest of the bar still builds */ }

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
			var lb = mkIconBtn('logout', model.logout.label, 'at-logout at-hide-sm');
			lb.addEventListener('click', askLogout);
			tools.appendChild(lb);
		}
		top.appendChild(tools);
		watchHeaderFit();
		var mark = brand.querySelector('img');
		if (mark && !mark.complete) { mark.addEventListener('load', fitHeader); }
	}

	/* Keep the centred search clear of the logo and the tool cluster.
	   The health chip is hidden until metrics arrive, so the first fit is too wide:
	   watch the tool cluster and fit again when that chip (or the logo) changes width. */
	function watchHeaderFit() {
		fitHeader();
		var top = doc.querySelector('.div_fixed_top');
		var tools = top && top.querySelector('.at-tools');
		var brand = top && top.querySelector('.at-brand');
		if (tools && typeof ResizeObserver === 'function') {
			var ro = new ResizeObserver(function () { fitHeader(); });
			ro.observe(tools);
			if (brand) { ro.observe(brand); }
		}
		if (doc.fonts && doc.fonts.ready) {
			doc.fonts.ready.then(function () { fitHeader(); });
		}
	}

	/* Keep the centred search clear of the logo and the tool cluster. */
	function fitHeader() {
		var top = doc.querySelector('.div_fixed_top');
		var brand = top && top.querySelector('.at-brand');
		var cmd = top && top.querySelector('.at-cmd');
		var tools = top && top.querySelector('.at-tools');
		if (!top || !brand || !cmd || !tools) { return; }
		var cs = win.getComputedStyle(top);
		var pad = (parseFloat(cs.paddingLeft) || 0) + (parseFloat(cs.paddingRight) || 0);
		var gap = parseFloat(cs.columnGap || cs.gap) || 10;
		var side = Math.max(brand.getBoundingClientRect().width, tools.getBoundingClientRect().width);
		var avail = top.clientWidth - pad - (side * 2) - (gap * 2);
		var width = Math.min(544, Math.floor(avail));
		if (avail >= 104) { width = Math.max(104, width); }
		if (width < 0) { width = 0; }
		top.style.setProperty('--at-cmd-w', width + 'px');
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
		['div_smessage:mail', 'div_ticket:ticket', 'div_notify:bell'].forEach(function (spec) {
			var id = spec.split(':')[0], icn = spec.split(':')[1];
			var src = doc.getElementById(id);
			var a = src && src.closest('a');
			if (!a) { return; }
			var c = el(id === 'div_notify' ? 'button' : 'a', 'at-chip', ic(icn) + esc(clean(src.textContent)));
			if (id === 'div_notify') {
				c.type = 'button';
				c.addEventListener('click', function () { closeFly(); openNotify(); });
			} else {
				c.href = a.href;
			}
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
			var l = el('button', 'at-chip at-logout', ic('logout') + esc(model.logout.label));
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
	function bootRecover() {
		root.classList.add('at-js');
		root.setAttribute('data-at-error', (root.getAttribute('data-at-error') ? root.getAttribute('data-at-error') + ' | ' : '') + 'header: Atlas chrome did not start');
		try {
			if (win.sessionStorage.getItem('kloxo-atlas-reload') === '1') { return; }
			win.sessionStorage.setItem('kloxo-atlas-reload', '1');
		} catch (e) { /* private mode: still reload once */ }
		win.location.reload();
	}
	function boot() {
		if (booted) { return; }
		booted = true;
		if (EMBED) { return; }   // chooser list inside the modal iframe: content only, no chrome
		if (!bootStep('menu', function () { model = parseMenu(); })) {
			model = { sections: [], help: null, logout: null, logoutMsg: '' };
		}
		bootStep('index', function () { indexItems(); });
		bootStep('pins', function () { loadPins(); });
		bootStep('layer', function () {
			layer = el('div', 'at-layer');
			(doc.body || root).appendChild(layer);
		});
		if (!bootStep('header', buildHeader)) {
			bootRecover();
			return;
		}
		// Mail-account logins have no menu: the Atlas header stays, the dock is skipped.
		if (model.sections.length && layer) {
			bootStep('dock', buildDock);
			bootStep('flyout', buildFly);
			bootStep('bottom-nav', buildBnav);
			bootStep('palette', buildPalette);
			bootStep('stars', refreshStars);
		}
		bootStep('dialog', buildDialog);
		bootStep('notify', buildNotifyPop);
		root.classList.add('at-ready');
		try { win.dispatchEvent(new Event('resize')); } catch (e) { /* fit the bar now that it is visible */ }
		try { win.sessionStorage.removeItem('kloxo-atlas-reload'); } catch (e) { /* private mode */ }
		try { tipAdopt(doc); } catch (e) { /* cosmetic */ }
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
		/* A strip with a single tab only repeats the last breadcrumb part: hide it. */
		var strips = doc.querySelectorAll('.div_tab_block');
		Array.prototype.forEach.call(strips, function (t) {
			if (t.querySelectorAll(':scope > .verb, :scope > .verb3').length <= 1) { t.classList.add('at-tab-single'); }
		});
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

	/* Backup / Restore page. The legacy page printed the forms for Schedule Backup, Restore From File, Restore From FTP,
	   Schedule Configuration and FTP Configuration one under the other (plus separate File Manager / Upload tabs).
	   This rebuilds it as one page with two views:
	     Backup & Restore: a Schedule Backup card, and "Your backups": the archives on this server (restore, download, delete),
	                        drag-and-drop upload, and Restore From FTP when an FTP server is set;
	     Settings:          automatic backups (schedule) and the FTP copy.
	   The legacy forms are moved, not rewritten (same fields, tokens and handlers); Restore fills the hidden Restore From
	   File form and submits it, so the confirm step and the server-side restore are unchanged. Archives, download and
	   delete come from theme/lbin/backup-archives.php, uploads go to theme/lbin/backup-upload.php. */
	var BK_ICON = {
		shield: '<path d="M12 3l7 3v5c0 4.5-3 8.2-7 10-4-1.8-7-5.5-7-10V6l7-3z"/><path d="M9 12l2 2 4-4"/>',
		backup: '<path d="M12 16V4"/><path d="M8 8l4-4 4 4"/><path d="M4 15v3a2 2 0 002 2h12a2 2 0 002-2v-3"/>',
		box: '<path d="M21 8l-9-5-9 5v8l9 5 9-5V8z"/><path d="M3 8l9 5 9-5"/><path d="M12 13v8"/>',
		ftp: '<rect x="4" y="4" width="16" height="6" rx="2"/><rect x="4" y="14" width="16" height="6" rx="2"/><path d="M8 7h.01M8 17h.01"/><path d="M12 10v4"/>',
		clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
		info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>',
		file: '<path d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8l-5-5z"/><path d="M14 3v5h5"/>',
		down: '<path d="M12 4v11"/><path d="M8 11l4 4 4-4"/><path d="M5 20h14"/>',
		trash: '<path d="M4 7h16"/><path d="M9 7V4h6v3"/><path d="M6 7l1 13h10l1-13"/><path d="M10 11v6M14 11v6"/>',
		undo: '<path d="M9 14L4 9l5-5"/><path d="M4 9h10a6 6 0 010 12h-3"/>',
		gear: '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 00.3 1.8l.1.1a2 2 0 11-2.8 2.8l-.1-.1a1.7 1.7 0 00-1.8-.3 1.7 1.7 0 00-1 1.5V21a2 2 0 11-4 0v-.1a1.7 1.7 0 00-1.1-1.5 1.7 1.7 0 00-1.8.3l-.1.1a2 2 0 11-2.8-2.8l.1-.1a1.7 1.7 0 00.3-1.8 1.7 1.7 0 00-1.5-1H3a2 2 0 110-4h.1a1.7 1.7 0 001.5-1.1 1.7 1.7 0 00-.3-1.8l-.1-.1a2 2 0 112.8-2.8l.1.1a1.7 1.7 0 001.8.3H9a1.7 1.7 0 001-1.5V3a2 2 0 114 0v.1a1.7 1.7 0 001 1.5 1.7 1.7 0 001.8-.3l.1-.1a2 2 0 112.8 2.8l-.1.1a1.7 1.7 0 00-.3 1.8V9a1.7 1.7 0 001.5 1H21a2 2 0 110 4h-.1a1.7 1.7 0 00-1.5 1z"/>',
		arrow: '<path d="M5 12h14M13 6l6 6-6 6"/>',
		shield: '<path d="M12 3l8 3v6c0 4.5-3.4 8-8 9-4.6-1-8-4.5-8-9V6l8-3z"/><path d="M9 12l2 2 4-4"/>',
		user: '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0116 0"/>',
		eye: '<path d="M2 12s3.6-6.5 10-6.5S22 12 22 12s-3.6 6.5-10 6.5S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
		cloud: '<path d="M7 18a4 4 0 01-.5-8A6 6 0 0118 9.5 4.3 4.3 0 0117 18H7z"/><path d="M12 12v5M9.5 14.5L12 12l2.5 2.5"/>'
	};
	function bkSvg(name, cls) {
		return '<svg class="' + (cls || 'bk-ic') + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + BK_ICON[name] + '</svg>';
	}
	function bkLabelOf(row) {
		var n = row.firstChild;
		while (n) { if (n.nodeType === 3 && clean(n.nodeValue)) { return n; } n = n.nextSibling; }
		return null;
	}
	function bkRows(form) {
		var out = {};
		if (!form) { return out; }
		Array.prototype.forEach.call(form.querySelectorAll('div[align="left"][style*="padding:10px"]'), function (row) {
			var t = bkLabelOf(row);
			if (t) { out[clean(t.nodeValue)] = row; }
		});
		return out;
	}
	function bkValue(row) {
		var box = row ? row.querySelector(':scope > div') : null;
		return box ? clean(box.textContent) : '';
	}
	function bkRelabel(rows, from, to) {
		var r = rows[from];
		var t = r ? bkLabelOf(r) : null;
		if (t) { t.nodeValue = to + ' '; }
	}
	function bkSize(n) {
		if (!(n > 0)) { return '0 B'; }
		var u = ['B', 'KB', 'MB', 'GB', 'TB'], i = Math.min(u.length - 1, Math.floor(Math.log(n) / Math.log(1024)));
		var v = n / Math.pow(1024, i);
		return (v >= 100 || i === 0 ? Math.round(v) : v.toFixed(1)) + ' ' + u[i];
	}
	function bkAgo(ts, now) {
		var d = Math.max(0, (now || Math.floor(Date.now() / 1000)) - ts);
		if (d < 60) { return 'just now'; }
		if (d < 3600) { return Math.floor(d / 60) + ' min ago'; }
		if (d < 86400) { var h = Math.floor(d / 3600); return h + (h === 1 ? ' hour ago' : ' hours ago'); }
		if (d < 86400 * 30) { var dd = Math.floor(d / 86400); return dd + (dd === 1 ? ' day ago' : ' days ago'); }
		return new Date(ts * 1000).toISOString().slice(0, 10);
	}
	function bkTitleOf(form) {
		var t = form.querySelector(':scope > div[style*="width: 400px"], :scope > div[style*="width:400px"]');
		if (t && t.parentNode) { t.parentNode.removeChild(t); }
		return t;
	}
	function bkCard(cls, icon, title, hint, extra) {
		var card = el('div', 'bk-card ' + cls);
		card.appendChild(el('div', 'bk-head',
			'<div class="bk-badge">' + bkSvg(icon, 'bk-ic') + '</div>' +
			'<div class="bk-htxt"><h3>' + esc(title) + '</h3><span>' + esc(hint) + '</span></div>' + (extra || '')));
		return card;
	}
	/* Fold the long note row of a legacy form into a details box. */
	function bkFoldNote(form) {
		var rows = bkRows(form), key = rows['Before You Backup'] ? 'Before You Backup' : 'After You Restore', row = rows[key];
		if (!row) { return null; }
		var box = row.querySelector(':scope > div');
		var d = el('details', 'bk-note');
		d.appendChild(el('summary', null, bkSvg('info', 'bk-ic') + '<span>' + esc(key === 'Before You Backup' ? 'Before you back up' : 'After you restore') + '</span>'));
		var body = el('div', 'bk-note-body');
		body.textContent = box ? box.textContent.replace(/\s+/g, ' ').trim() : '';
		d.appendChild(body);
		row.parentNode.removeChild(row);
		return d;
	}
	function bkPlainRows(form) {
		Array.prototype.forEach.call(form.querySelectorAll('div[align="left"][style*="padding:10px"]'), function (row) {
			if (row.querySelector('input, select, textarea')) { return; }
			var box = row.querySelector(':scope > div');
			if (box && !clean(box.textContent)) { box.textContent = 'Nothing yet'; box.classList.add('bk-none'); }
			row.classList.add('bk-status');
		});
		form.classList.add('bk-form');
	}
	/* The Schedule select as a row of pills (the select stays, hidden, and is what is posted). */
	function bkPills(select) {
		if (!select || select.dataset.bkPills) { return; }
		select.dataset.bkPills = '1';
		var wrap = el('div', 'bk-pills');
		Array.prototype.forEach.call(select.options, function (o) {
			var b = el('button', 'bk-pill');
			b.type = 'button';
			b.textContent = o.value === 'disabled' ? 'Off' : o.text.charAt(0).toUpperCase() + o.text.slice(1);
			b.setAttribute('data-v', o.value);
			b.addEventListener('click', function () {
				select.value = o.value;
				sync();
				select.dispatchEvent(new win.Event('change', { bubbles: true }));
			});
			wrap.appendChild(b);
		});
		function sync() {
			Array.prototype.forEach.call(wrap.children, function (b) {
				var on = b.getAttribute('data-v') === select.value;
				b.classList.toggle('bk-pill-on', on);
				b.setAttribute('aria-pressed', on ? 'true' : 'false');
			});
			var row = select.closest('div[align="left"]');
			if (row) { row.classList.toggle('bk-sched-off', select.value === 'disabled'); }
		}
		select.style.display = 'none';
		select.parentNode.insertBefore(wrap, select);
		sync();
	}

	/* Advanced PHP Configure (phpini): the old PHP Configure and Advanced PHP Configure forms are one legacy form now;
	   this groups its rows into sections, adds search, presets and an edited-fields counter. Rows are moved, not rewritten. */
	function buildPhpPage() {
		if (doc.querySelector('.bk')) { return; }
		var f = doc.querySelector('.div_content form[name*="php_configure"]');
		if (!f || !f.parentNode || !f.querySelector('[name$="phpini_flag_b-memory_limit_flag"]')) { return; }
		var host = f.parentNode;
		var wrap = f.querySelector(':scope > div[align="center"]');
		var submit = f.querySelector('input[type="submit"]');
		if (!wrap || !submit) { return; }
		host.classList.add('bk-host');
		var page = el('section', 'bk bk-php');

		var SECTIONS = [
			{ id: 'runtime', icon: 'gear', title: 'Runtime', hint: 'How PHP runs for this account', keys: ['Timezone', 'PHP-fpm Type', 'PHP-fpm Limit Extensions', 'Session Save Path'] },
			{ id: 'output', icon: 'info', title: 'Errors and output', hint: 'What visitors and logs see', keys: ['Display Errors', 'Log Errors', 'Output Compression', 'Output Buffering'] },
			{ id: 'limits', icon: 'clock', title: 'Resource limits', hint: 'Memory and time a script may use', keys: ['Memory Limit', 'Max Execution Time', 'Max Input Time', 'Max Input Vars'] },
			{ id: 'uploads', icon: 'cloud', title: 'Uploads and mail', hint: 'File uploads and the sender address', keys: ['File Uploads', 'Upload File Max Size', 'Post Max Size', 'Sendmail From'] },
			{ id: 'security', icon: 'shield', title: 'Security and compatibility', hint: 'Turn these on only when a site needs them', keys: [] }
		];
		var items = [];
		Array.prototype.forEach.call(wrap.querySelectorAll('div[align="left"][style*="padding:10px"]'), function (row) {
			if (row.querySelector('input[type="submit"]')) { return; }
			var st = row.querySelector('.kloxo-switch-text');
			var t = bkLabelOf(row);
			var label = clean(st ? st.textContent : (t ? t.nodeValue : ''));
			if (!label) { return; }
			var inp = row.querySelector('input:not([type="hidden"]), select, textarea');
			items.push({ row: row, label: label, input: inp, flag: !!st });
		});
		function sectionOf(label) {
			var i, j;
			for (i = 0; i < SECTIONS.length; i++) {
				for (j = 0; j < SECTIONS[i].keys.length; j++) { if (label.indexOf(SECTIONS[i].keys[j]) === 0) { return SECTIONS[i]; } }
			}
			return SECTIONS[SECTIONS.length - 1];
		}
		function nameOf(it) { return it.input ? it.input.name.replace(/^.*phpini_flag_b-/, '').replace(/_aaa_checked$/, '') : ''; }
		function byName(n) { var k; for (k = 0; k < items.length; k++) { if (nameOf(items[k]) === n) { return items[k]; } } return null; }
		function val(n) { var it = byName(n); if (!it || !it.input) { return ''; } return it.input.type === 'checkbox' ? (it.input.checked ? 'on' : 'off') : String(it.input.value || '').trim(); }

		/* hero */
		var scope = clean((f.querySelector('span') || {}).textContent || '').replace(/^.*\sfor\s+/, '').replace(/^client-/, '');
		var hero = el('div', 'bk-hero',
			'<div class="bk-hero-top"><div class="bk-hero-badge">' + bkSvg('gear', 'bk-ic') + '</div>' +
			'<div class="bk-hero-txt"><h2>Advanced PHP Configure</h2>' +
			'<p>Every PHP setting for ' + (scope ? '<b>' + esc(scope) + '</b>' : 'this account') + ' on one page: runtime, limits, uploads and security.</p></div>' +
			'<button type="button" class="bk-btn bk-btn-main bk-save"><span>Save changes</span></button></div>' +
			'<div class="bk-chips"></div>');
		page.appendChild(hero);
		var chipBox = hero.querySelector('.bk-chips');
		function chip(id, label, value, on, warn) {
			var c = chipBox.querySelector('[data-chip="' + id + '"]');
			if (!c) { c = el('div', 'bk-chip'); c.setAttribute('data-chip', id); c.appendChild(el('em')); c.appendChild(el('b')); chipBox.appendChild(c); }
			c.firstChild.textContent = label;
			c.lastChild.textContent = value;
			c.classList.toggle('bk-on', !!on);
			c.classList.toggle('bk-warn', !!warn);
		}
		function chips() {
			chip('mem', 'Memory limit', val('memory_limit_flag') || '\u2014');
			chip('exec', 'Max execution', val('max_execution_time_flag') ? val('max_execution_time_flag') + ' s' : '\u2014');
			chip('up', 'Upload / POST', (val('upload_max_filesize') || '\u2014') + ' / ' + (val('post_max_size_flag') || '\u2014'));
			chip('fpm', 'PHP-FPM', val('phpfpm_type_flag') || '\u2014');
			var de = val('display_error_flag');
			chip('err', 'Errors on screen', de === 'on' ? 'Shown' : 'Hidden', de !== 'on', de === 'on');
		}

		/* toolbar: search + presets */
		var bar = el('div', 'bk-phpbar');
		var search = el('label', 'bk-search', bkSvg('arrow', 'bk-ic') + '<input type="search" placeholder="Find a setting\u2026" autocomplete="off" spellcheck="false" aria-label="Find a setting">');
		var presets = el('div', 'bk-presets', '<span>Fill with</span>');
		var PRESETS = [
			{ name: 'Standard', hint: '256M memory, 64M uploads', v: { memory_limit_flag: '256M', max_execution_time_flag: '60', max_input_time_flag: '60', post_max_size_flag: '64M', upload_max_filesize: '64M', max_input_vars_flag: '3000' } },
			{ name: 'Heavy apps', hint: '512M memory, 256M uploads, long scripts', v: { memory_limit_flag: '512M', max_execution_time_flag: '300', max_input_time_flag: '300', post_max_size_flag: '256M', upload_max_filesize: '256M', max_input_vars_flag: '5000' } },
			{ name: 'Strict', hint: '128M memory, 16M uploads, remote includes off', v: { memory_limit_flag: '128M', max_execution_time_flag: '30', max_input_time_flag: '30', post_max_size_flag: '16M', upload_max_filesize: '16M', max_input_vars_flag: '1000', allow_url_include_flag: 'off', allow_url_fopen_flag: 'off', enable_dl_flag: 'off' } }
		];
		PRESETS.forEach(function (pr) {
			var b = el('button', 'bk-chipbtn');
			b.type = 'button'; b.textContent = pr.name; b.title = pr.hint + ' \u2014 fills the fields, nothing is saved until you press Save';
			b.addEventListener('click', function () {
				Object.keys(pr.v).forEach(function (n) {
					var it = byName(n);
					if (!it || !it.input || it.input.disabled || it.input.readOnly) { return; }
					if (it.input.type === 'checkbox') { it.input.checked = pr.v[n] === 'on'; } else { it.input.value = pr.v[n]; }
					it.input.dispatchEvent(new win.Event('input', { bubbles: true }));
					it.input.dispatchEvent(new win.Event('change', { bubbles: true }));
				});
				toast(pr.name + ' values filled in. Review them, then press Save changes.', 'info');
			});
			presets.appendChild(b);
		});
		bar.appendChild(search); bar.appendChild(presets);
		page.appendChild(bar);

		/* sections */
		bkTitleOf(f);
		var cards = {};
		var holder = el('div', 'bk-phpgrid');
		SECTIONS.forEach(function (sc) {
			var card = bkCard('bk-php-card', sc.icon, sc.title, sc.hint);
			var body = el('div', 'bk-phpbody');
			card.appendChild(body);
			card.__body = body;
			cards[sc.id] = card;
		});
		items.forEach(function (it) {
			var sc = sectionOf(it.label);
			it.row.classList.add('sb-row');
			if (it.input && it.input.tagName === 'TEXTAREA') { it.row.classList.add('bk-span'); }
			if (it.flag) { it.row.classList.add('bk-flagrow'); }
			if (!it.input) { it.row.classList.add('bk-ro'); }
			it.section = sc;
			cards[sc.id].__body.appendChild(it.row);
		});
		var hints = { 'Allow URL Include': 'Lets scripts include code from other servers. Keep it off unless you trust the source.', 'Disable Functions': 'Comma-separated PHP functions that scripts may not call.', 'Memory Limit': 'For example 256M', 'Upload File Max Size': 'Should not be larger than Post Max Size' };
		items.forEach(function (it) {
			Object.keys(hints).forEach(function (k) { if (it.label.indexOf(k) === 0) { it.row.appendChild(el('small', 'sb-hint', esc(hints[k]))); } });
			if (it.row.classList.contains('bk-ro')) {
				var box = it.row.querySelector(':scope > div');
				if (box) { box.classList.add('bk-rovalue'); }
				it.row.appendChild(el('small', 'sb-hint', 'Set by the server administrator'));
			}
		});
		SECTIONS.forEach(function (sc) {
			/* wide rows (textarea) last, so the two-column rows above stay paired */
			Array.prototype.slice.call(cards[sc.id].__body.children).forEach(function (r) { if (r.classList.contains('bk-span')) { cards[sc.id].__body.appendChild(r); } });
			if (cards[sc.id].__body.children.length) { holder.appendChild(cards[sc.id]); }
		});
		f.classList.add('bk-form', 'bk-phpform');
		wrap.classList.add('bk-legacy-wrap');
		wrap.hidden = true;
		f.insertBefore(holder, wrap);
		var footer = f.querySelector('div[style*="background:#eee"]') || (submit.parentNode !== f ? submit.parentNode : null);
		if (footer) { footer.classList.add('bk-phpfoot'); f.appendChild(footer); }
		submit.value = 'Save changes';
		page.appendChild(f);

		/* edited counter, chips, search */
		var saveBtn = hero.querySelector('.bk-save');
		var initial = {};
		items.forEach(function (it) { if (it.input) { initial[it.input.name] = it.input.type === 'checkbox' ? it.input.checked : it.input.value; } });
		function dirty() {
			var n = 0;
			items.forEach(function (it) {
				if (!it.input) { return; }
				var now = it.input.type === 'checkbox' ? it.input.checked : it.input.value;
				var d = now !== initial[it.input.name];
				it.row.classList.toggle('bk-dirty', d);
				if (d) { n++; }
			});
			saveBtn.firstChild.textContent = n ? 'Save changes (' + n + ')' : 'Save changes';
			saveBtn.classList.toggle('bk-pending', n > 0);
			chips();
		}
		f.addEventListener('input', dirty);
		f.addEventListener('change', dirty);
		saveBtn.addEventListener('click', function () { submit.click(); });
		var q = search.querySelector('input');
		q.addEventListener('input', function () {
			var term = q.value.trim().toLowerCase();
			items.forEach(function (it) { it.row.hidden = !!term && it.label.toLowerCase().indexOf(term) < 0; });
			SECTIONS.forEach(function (sc) {
				var c = cards[sc.id];
				if (!c.parentNode) { return; }
				var any = Array.prototype.some.call(c.__body.children, function (r) { return !r.hidden; });
				c.hidden = !any;
			});
		});
		dirty();
		host.insertBefore(page, host.firstChild);
		var t = doc.querySelector('.div_tab_block');
		if (t) { t.classList.add('bk-notabs'); }
	}

	/* Information (client, sa=information): profile hero + contact card; the legacy form is moved, not rewritten. */
	function buildProfilePage() {
		if (doc.querySelector('.bk')) { return; }
		var f = doc.querySelector('.div_content form[name^="information"]');
		if (!f || !f.parentNode) { return; }
		var rows = bkRows(f);
		var rowKeys = Object.keys(rows);
		if (!rows['Client Name']) { return; }
		var sw = f.querySelector('input.kloxo-switch');
		var submit = f.querySelector('input[type="submit"]');
		var mail = f.querySelector('input[name$="_contactemail"]');
		var real = f.querySelector('input[name$="_realname"]');
		if (!submit || !mail) { return; }

		var host = f.parentNode;
		host.classList.add('bk-host');
		var page = el('section', 'bk bk-single bk-profile');
		var nameVal = bkValue(rows['Client Name']);
		var typeSel = rows['Client Type'] ? rows['Client Type'].querySelector('select') : null;
		var typeVal = typeSel ? clean(typeSel.options[typeSel.selectedIndex] ? typeSel.options[typeSel.selectedIndex].text : '') : bkValue(rows['Client Type']);
		var sinceVal = bkValue(rows['Date Of Registration']);
		var hero = el('div', 'bk-hero',
			'<div class="bk-hero-top"><div class="bk-avatar" aria-hidden="true"></div>' +
			'<div class="bk-hero-txt"><h2></h2><p></p></div></div><div class="bk-chips"></div>');
		page.appendChild(hero);
		var av = hero.querySelector('.bk-avatar'), h2 = hero.querySelector('h2'), sub = hero.querySelector('p');
		var chipBox = hero.querySelector('.bk-chips');
		function chip(id, label, value, on, warn) {
			var c = chipBox.querySelector('[data-chip="' + id + '"]');
			if (!c) { c = el('div', 'bk-chip'); c.setAttribute('data-chip', id); c.appendChild(el('em')); c.appendChild(el('b')); chipBox.appendChild(c); }
			c.firstChild.textContent = label;
			c.lastChild.textContent = value;
			c.classList.toggle('bk-on', !!on);
			c.classList.toggle('bk-warn', !!warn);
		}
		function initials(t) {
			var w = clean(t).split(/[\s._-]+/).filter(Boolean);
			if (!w.length) { return '?'; }
			return (w.length > 1 ? w[0].charAt(0) + w[1].charAt(0) : w[0].slice(0, 2)).toUpperCase();
		}
		function hue(t) { var h = 0, i; for (i = 0; i < t.length; i++) { h = (h * 31 + t.charCodeAt(i)) % 360; } return h; }
		function refresh() {
			var rn = real ? real.value.trim() : '';
			var shown = rn || nameVal;
			av.textContent = initials(shown);
			av.style.setProperty('--av-h', String(hue(nameVal)));
			h2.textContent = shown;
			sub.textContent = (typeVal ? typeVal.charAt(0).toUpperCase() + typeVal.slice(1) + ' account' : 'Account') + (rn ? ' \u00b7 sign-in name ' + nameVal : '') + (sinceVal ? ' \u00b7 member since ' + sinceVal : '');
			chip('type', 'Account type', typeVal || 'client');
			if (sw) { chip('login', 'Sign-in', sw.checked ? 'Disabled' : 'Allowed', !sw.checked, sw.checked); }
			chip('mail', 'Email', mail.value.trim() || 'Not set', !!mail.value.trim(), !mail.value.trim());
		}

		bkTitleOf(f);
		// read-only rows live in the hero now
		rowKeys.forEach(function (k) {
			var r = rows[k];
			if (!r.querySelector('input:not([type="hidden"]), select, textarea') && r.querySelector(':scope > div')) { r.classList.add('bk-hide'); }
		});
		var hints = { 'Email Address': 'Notifications and alerts from the panel are sent here' };
		rowKeys.forEach(function (k) {
			var r = rows[k];
			if (r.classList.contains('bk-hide') || r.contains(sw)) { return; }
			var fld = r.querySelector('input[type="text"], input[type="password"], textarea, select');
			if (!fld) { return; }
			r.classList.add('sb-row');
			if (hints[k]) { r.appendChild(el('small', 'sb-hint', esc(hints[k]))); }
			if (fld.tagName === 'TEXTAREA' || fld.tagName === 'SELECT' || k === 'Address' || k === 'Comments' || /comment/i.test(k)) { r.classList.add('bk-span'); }
			if (k === 'Email Address') { fld.placeholder = 'you@example.com'; fld.setAttribute('autocomplete', 'email'); fld.setAttribute('inputmode', 'email'); }
			if (k === 'Real Name') { fld.setAttribute('autocomplete', 'name'); }
			if (k === 'Telephone No' || k === 'Fax') { fld.setAttribute('autocomplete', 'tel'); fld.setAttribute('inputmode', 'tel'); }
		});
		if (rows['Real Name'] && rows['Email Address'] && rows['Email Address'].parentNode) { rows['Email Address'].parentNode.insertBefore(rows['Real Name'], rows['Email Address']); }
		var footer = f.querySelector('div[style*="background:#eee"]');
		if (sw) {
			var swRow = sw.closest('div[align="left"]');
			if (swRow) {
				swRow.classList.add('sb-switchrow', 'bk-danger-row');
				var st = f.querySelector('.kloxo-switch-text');
				if (st) { st.textContent = 'Disable this admin login'; }
				var auxN = rows['Auxiliary Logins'] ? parseInt(bkValue(rows['Auxiliary Logins']), 10) : NaN;
				var acct = (f.querySelector('input[name="frm_o_o[0][nname]"]') || {}).value || 'admin';
				var auxUrl = '/display.php?frm_action=list&frm_o_o[0][class]=client&frm_o_o[0][nname]=' + encodeURIComponent(acct) + '&frm_o_cname=auxiliary';
				var hint = el('small', 'sb-hint');
				swRow.appendChild(hint);
				var link = el('a', 'bk-auxlink');
				link.href = auxUrl;
				function auxSync() {
					var none = auxN === 0;
					sw.disabled = none && !sw.checked;      // an already-on switch can always be turned off
					swRow.classList.toggle('bk-locked', sw.disabled);
					hint.textContent = '';
					if (none) {
						hint.appendChild(doc.createTextNode('Needs at least one Auxiliary Login, so you can still sign in once the admin login is off. '));
						link.textContent = 'Add an Auxiliary Login \u2192';
					} else {
						hint.appendChild(doc.createTextNode('Blocks sign-in for the admin account. ' + (isNaN(auxN) ? '' : auxN + (auxN === 1 ? ' Auxiliary Login is' : ' Auxiliary Logins are') + ' available to sign in instead. ')));
						link.textContent = 'Manage Auxiliary Logins \u2192';
					}
					hint.appendChild(link);
				}
				auxSync();
				sw.addEventListener('change', auxSync);
				if (footer && footer.parentNode) { footer.parentNode.insertBefore(swRow, footer); }
			}
		}
		submit.value = 'Save changes';
		bkPlainRows(f);
		var card = bkCard('bk-profile-card', 'user', 'Contact details', 'Shown to you and to your hosting provider');
		card.appendChild(f);
		page.appendChild(card);
		[mail, real, sw, typeSel].forEach(function (i) { if (i) { i.addEventListener('input', refresh); i.addEventListener('change', refresh); } });
		refresh();
		host.insertBefore(page, host.firstChild);
		markInfoTab('information');
	}

	/* The Personal / Business Information tabs: the server's URL comparison misses the bare form URL, so the
	   current tab is marked here from the page being built. */
	function markInfoTab(sa) {
		var strip = doc.querySelector('.div_tab_block');
		if (!strip) { return; }
		var re = new RegExp('[?&]frm_subaction=' + sa + '(&|$)');
		Array.prototype.forEach.call(strip.querySelectorAll(':scope > .verb, :scope > .verb3'), function (v) {
			var a = v.querySelector('a');
			var on = !!(a && re.test(a.getAttribute('href') || ''));
			v.className = on ? 'verb3' : 'verb';
		});
	}

	/* Business Information (client, sa=business): legal details for professional use, all optional. */
	function buildBusinessPage() {
		if (doc.querySelector('.bk')) { return; }
		var f = doc.querySelector('.div_content form[name^="business"]');
		if (!f || !f.parentNode) { return; }
		var rows = bkRows(f);
		var submit = f.querySelector('input[type="submit"]');
		var company = f.querySelector('input[name$="_biz_company"]');
		if (!submit || !company) { return; }

		var host = f.parentNode;
		host.classList.add('bk-host');
		var page = el('section', 'bk bk-single bk-profile bk-business');
		var hero = el('div', 'bk-hero',
			'<div class="bk-hero-top"><div class="bk-avatar" aria-hidden="true"></div>' +
			'<div class="bk-hero-txt"><h2></h2><p>Legal details of your company, for professional use. Every field is optional.</p></div></div><div class="bk-chips"></div>');
		page.appendChild(hero);
		var av = hero.querySelector('.bk-avatar'), h2 = hero.querySelector('h2');
		var chipBox = hero.querySelector('.bk-chips');
		function chip(id, label, value, on) {
			var c = chipBox.querySelector('[data-chip="' + id + '"]');
			if (!c) { c = el('div', 'bk-chip'); c.setAttribute('data-chip', id); c.appendChild(el('em')); c.appendChild(el('b')); chipBox.appendChild(c); }
			c.firstChild.textContent = label;
			c.lastChild.textContent = value;
			c.classList.toggle('bk-on', !!on);
		}
		var inputs = Array.prototype.slice.call(f.querySelectorAll('input[name*="_biz_"]'));
		function val(suffix) {
			var i = f.querySelector('input[name$="_' + suffix + '"]');
			return i ? i.value.trim() : '';
		}
		function initials(t) {
			var w = clean(t).split(/[\s._-]+/).filter(Boolean);
			if (!w.length) { return 'B'; }
			return (w.length > 1 ? w[0].charAt(0) + w[1].charAt(0) : w[0].slice(0, 2)).toUpperCase();
		}
		function hue(t) { var h = 0, i; for (i = 0; i < t.length; i++) { h = (h * 31 + t.charCodeAt(i)) % 360; } return h; }
		function refresh() {
			var name = val('biz_company');
			av.textContent = initials(name);
			av.style.setProperty('--av-h', String(hue(name || 'business')));
			h2.textContent = name || 'Business information';
			var filled = inputs.filter(function (i) { return i.value.trim() !== ''; }).length;
			chip('company', 'Company', name || 'Not set', !!name);
			chip('reg', 'Registration no.', val('biz_reg_number') || 'Not set', !!val('biz_reg_number'));
			chip('vat', 'VAT / Tax no.', val('biz_vat_number') || 'Not set', !!val('biz_vat_number'));
			chip('done', 'Completed', filled + ' of ' + inputs.length, filled === inputs.length);
		}

		bkTitleOf(f);
		Object.keys(rows).forEach(function (k) {
			var r = rows[k];
			var fld = r.querySelector('input[type="text"], textarea, select');
			if (!fld) { r.classList.add('bk-hide'); return; }   // read-only Client Name
			r.classList.add('sb-row');
		});
		var spec = {
			biz_company: ['organization', 'Registered company name', 'text'],
			biz_legal_form: ['', 'SARL, LLC, GmbH, Ltd, sole trader ...', 'text'],
			biz_reg_number: ['', 'SIRET, company number, trade register no.', 'text'],
			biz_vat_number: ['', 'For example FR12345678901', 'text'],
			biz_capital: ['', 'For example 10 000 EUR', 'text'],
			biz_representative: ['name', 'Person legally responsible', 'text'],
			biz_address: ['street-address', 'Street and number', 'text'],
			biz_postcode: ['postal-code', '', 'text'],
			biz_city: ['address-level2', '', 'text'],
			biz_country: ['country-name', '', 'text'],
			biz_telephone: ['tel', '', 'tel'],
			biz_email: ['email', 'billing@company.com', 'email']
		};
		Object.keys(spec).forEach(function (k) {
			var i = f.querySelector('input[name$="_' + k + '"]');
			if (!i) { return; }
			if (spec[k][0]) { i.setAttribute('autocomplete', spec[k][0]); }
			if (spec[k][1]) { i.placeholder = spec[k][1]; }
			if (spec[k][2] === 'tel') { i.setAttribute('inputmode', 'tel'); }
			if (spec[k][2] === 'email') { i.setAttribute('inputmode', 'email'); }
			i.setAttribute('maxlength', '255');
		});
		['biz_address', 'biz_email'].forEach(function (k) {
			var i = f.querySelector('input[name$="_' + k + '"]');
			var r = i ? i.closest('div[align="left"]') : null;
			if (r) { r.classList.add('bk-span'); }
		});
		submit.value = 'Save changes';
		bkPlainRows(f);
		var card = bkCard('bk-profile-card', 'file', 'Company details', 'Optional. Used for invoices and legal notices');
		card.appendChild(f);
		page.appendChild(card);
		inputs.forEach(function (i) { i.addEventListener('input', refresh); });
		refresh();
		host.insertBefore(page, host.firstChild);
		markInfoTab('business');
	}

	/* Self Backup Configure (general, sa=selfbackupconfig): the panel's own data copied to a remote FTP server. */
	function buildSelfBackupPage() {
		if (doc.querySelector('.bk')) { return; }
		var f = doc.querySelector('.div_content form[name^="self_backup_configure"]');
		if (!f || !f.parentNode) { return; }
		var rows = bkRows(f);
		var sw = f.querySelector('input.kloxo-switch');
		var srv = f.querySelector('input[name$="selfbackupparam_b-ftp_server"]');
		var dir = f.querySelector('input[name$="selfbackupparam_b-rm_directory"]');
		var usr = f.querySelector('input[name$="selfbackupparam_b-rm_username"]');
		var pwd = f.querySelector('input[name$="selfbackupparam_b-rm_password"]');
		var submit = f.querySelector('input[type="submit"]');
		if (!sw || !srv || !usr || !pwd || !submit) { return; }

		var host = f.parentNode;
		host.classList.add('bk-host');
		var page = el('section', 'bk bk-single');
		var hero = el('div', 'bk-hero',
			'<div class="bk-hero-top"><div class="bk-hero-badge">' + bkSvg('cloud', 'bk-ic') + '</div>' +
			'<div class="bk-hero-txt"><h2>Self Backup</h2>' +
			'<p>Keep a copy of the <b>panel\u2019s own data</b> on another server, sent over FTP.</p></div></div>' +
			'<div class="bk-chips"></div>');
		page.appendChild(hero);
		var chipBox = hero.querySelector('.bk-chips');
		function chip(id, label, value, on) {
			var c = chipBox.querySelector('[data-chip="' + id + '"]');
			if (!c) { c = el('div', 'bk-chip'); c.setAttribute('data-chip', id); c.appendChild(el('em')); c.appendChild(el('b')); chipBox.appendChild(c); }
			c.firstChild.textContent = label;
			c.lastChild.textContent = value;
			c.classList.toggle('bk-on', !!on);
		}

		bkTitleOf(f);
		bkRelabel(rows, 'FTP Server', 'FTP server');
		bkRelabel(rows, 'Directory', 'Folder on that server (optional)');
		var hints = {
			'FTP server': ['Host name or IP address, for example ftp.example.com', srv, 'ftp.example.com'],
			'Folder on that server (optional)': ['Leave empty to use the folder you land in after logging in', dir, '/backups/panel'],
			'Username': ['', usr, ''],
			'Password': ['', pwd, '']
		};
		Object.keys(hints).forEach(function (k) {
			var row = rows[k] || rows[k === 'FTP server' ? 'FTP Server' : k === 'Folder on that server (optional)' ? 'Directory' : k];
			var h = hints[k];
			if (!row) { return; }
			row.classList.add('sb-row');
			if (h[2]) { h[1].placeholder = h[2]; }
			if (h[0]) { row.appendChild(el('small', 'sb-hint', esc(h[0]))); }
		});
		[srv, dir, usr].forEach(function (i) { if (i) { i.setAttribute('autocomplete', 'off'); i.setAttribute('spellcheck', 'false'); } });
		srv.setAttribute('autocapitalize', 'off');
		pwd.type = 'password';
		pwd.setAttribute('autocomplete', 'new-password');
		var eye = el('button', 'sb-eye', bkSvg('eye', 'bk-ic'));
		eye.type = 'button'; eye.title = 'Show password'; eye.setAttribute('aria-label', 'Show password'); eye.setAttribute('data-kloxo-nobusy', '1');
		eye.addEventListener('click', function () {
			var show = pwd.type === 'password';
			pwd.type = show ? 'text' : 'password';
			eye.title = show ? 'Hide password' : 'Show password';
			eye.setAttribute('aria-label', eye.title);
			eye.setAttribute('data-at-tip', eye.title);
			eye.classList.toggle('sb-eye-on', show);
		});
		if (rows.Password) { rows.Password.appendChild(eye); }
		submit.value = 'Save settings';

		// Saving "off" must not demand a server, user and password.
		var need = {};
		var needAll = win.global_need_list || null;
		if (needAll) {
			[srv, usr, pwd].forEach(function (i) { if (typeof needAll[i.name] !== 'undefined') { need[i.name] = needAll[i.name]; } });
		}

		var card = bkCard('bk-ftp', 'ftp', 'Remote FTP copy', 'Where the panel\u2019s backup is sent');
		var swRow = sw.closest('div[align="left"]');
		if (swRow) { swRow.classList.add('sb-switchrow'); }
		var swText = f.querySelector('.kloxo-switch-text');
		if (swText) { swText.textContent = 'Send the panel backup to this FTP server'; }
		bkPlainRows(f);
		card.appendChild(f);
		page.appendChild(card);

		function sync() {
			var on = !!sw.checked;
			card.classList.toggle('sb-off', !on);
			if (needAll) {
				Object.keys(need).forEach(function (k) {
					if (on) { needAll[k] = need[k]; } else { delete needAll[k]; }
				});
			}
			chip('state', 'Remote copy', on ? 'On' : 'Off', on);
			chip('server', 'FTP server', srv.value.trim() || 'Not set', !!srv.value.trim());
			chip('dir', 'Folder', dir && dir.value.trim() ? dir.value.trim() : 'Login folder');
			chip('user', 'Username', usr.value.trim() || 'Not set', !!usr.value.trim());
		}
		[sw, srv, dir, usr].forEach(function (i) {
			if (!i) { return; }
			i.addEventListener('input', sync);
			i.addEventListener('change', sync);
		});
		sync();

		host.insertBefore(page, host.firstChild);
		var t = doc.querySelector('.div_content .td_top_align > .div_tab_block, .div_tab_block');
		if (t) { t.classList.add('bk-notabs'); }
	}

	function buildBackupPage() {
		if (doc.querySelector('.bk')) { return; }
		var C = '.div_content ';
		var fb = doc.querySelector(C + 'form[name^="schedule_backup"], ' + C + 'form[name^="backup_now"]');
		if (!fb || !fb.parentNode) { return; }
		var fr = doc.querySelector(C + 'form[name^="restore_from_file"]');
		var fp = doc.querySelector(C + 'form[name^="restore_from_ftp"]');
		var fs = doc.querySelector(C + 'form[name^="schedule_configuration"]');
		var ff = doc.querySelector(C + 'form[name^="ftp_configuration"]');
		if (!fr) { return; }

		var tokIn = fb.querySelector('input[name="frm_token"]');
		var token = tokIn ? tokIn.value : '';
		// The viewed account is the last client in the object path. frm_o_o[0]
		// is the logged-in admin when the path is admin → client → lxbackup.
		var segs = [];
		for (var si = 0; si < 8; si++) {
			var sc = fb.querySelector('input[name="frm_o_o[' + si + '][class]"]');
			if (!sc) { break; }
			var sn = fb.querySelector('input[name="frm_o_o[' + si + '][nname]"]');
			segs.push({ cls: String(sc.value || ''), nname: sn ? String(sn.value || '') : '' });
		}
		var account = '';
		var lxName = '';
		segs.forEach(function (seg) {
			if (seg.cls === 'client' && seg.nname) { account = seg.nname; }
			if (seg.cls === 'lxbackup' && seg.nname) { lxName = seg.nname; }
		});
		if (!account && lxName.indexOf('client-') === 0) { account = lxName.slice(7); }
		if (!account && lxName) { account = lxName; }
		if (!account) { account = 'admin'; }
		if (account.indexOf('client-') === 0) { account = account.slice(7); }
		var ooParts = [];
		if (segs.length) {
			segs.forEach(function (seg, idx) {
				ooParts.push('frm_o_o[' + idx + '][class]=' + encodeURIComponent(seg.cls));
				if (seg.nname) { ooParts.push('frm_o_o[' + idx + '][nname]=' + encodeURIComponent(seg.nname)); }
			});
		} else {
			ooParts.push('frm_o_o[0][class]=client', 'frm_o_o[0][nname]=' + encodeURIComponent(account), 'frm_o_o[1][class]=lxbackup');
		}
		var oo = ooParts.join('&');
		var ooNext = segs.length ? segs.length : 2;
		var rb = bkRows(fb), rr = bkRows(fr), rs = bkRows(fs), rp = bkRows(fp);
		var scope = clean((fb.querySelector('span') || {}).textContent || '').replace(/^.*\sfor\s+/, '');
		var ftpSet = !!ff && !/not set/i.test(bkValue(rb['Upload Files To Remote Server'])) && bkValue(rb['Upload Files To Remote Server']) !== '';
		var ftpForRestore = fp && !/not set/i.test(bkValue(rp['FTP Server']));
		var lastB = bkValue(rb['Last Backup Status']);
		var lastR = bkValue(rr['Last Restore Status']);

		var host = fb.parentNode;
		host.classList.add('bk-host');
		var page = el('section', 'bk');
		var legacy = el('div', 'bk-legacy');         // forms kept in the page but not shown
		legacy.hidden = true;

		/* ---- hero */
		var hero = el('div', 'bk-hero',
			'<div class="bk-hero-top"><div class="bk-hero-badge">' + bkSvg('shield', 'bk-ic') + '</div>' +
			'<div class="bk-hero-txt"><h2>Backup &amp; Restore</h2>' +
			'<p>Keep a safe copy of ' + (scope ? '<b>' + esc(scope) + '</b>' : 'this account') + ': panel records, websites, mail, databases and certificates.</p></div>' +
			'<div class="bk-seg" role="tablist"><button type="button" role="tab" data-view="main">' + bkSvg('box', 'bk-ic') + 'Backups</button>' +
			(fs || ff ? '<button type="button" role="tab" data-view="settings">' + bkSvg('gear', 'bk-ic') + 'Settings</button>' : '') + '</div></div>' +
			'<div class="bk-chips"></div>');
		page.appendChild(hero);
		var progressMount = el('div');
		progressMount.id = 'kloxo-restore-progress-slot';
		page.appendChild(progressMount);
		var chipBox = hero.querySelector('.bk-chips');
		function chip(id, label, value, on) {
			var c = chipBox.querySelector('[data-chip="' + id + '"]');
			if (!c) { c = el('div', 'bk-chip'); c.setAttribute('data-chip', id); c.appendChild(el('em')); c.appendChild(el('b')); chipBox.appendChild(c); }
			c.firstChild.textContent = label;
			c.lastChild.textContent = value;
			c.classList.toggle('bk-on', !!on);
		}
		var schedSel = fs ? fs.querySelector('select[name$="backupschedule_type"]') : null;
		var timeSel = fs ? fs.querySelector('select[name$="backupschedule_time"]') : null;
		function schedText() {
			if (!schedSel) { return ''; }
			var v = schedSel.value || 'disabled';
			if (v === 'disabled') { return 'Off'; }
			var t = timeSel ? timeSel.value : '';
			return v.charAt(0).toUpperCase() + v.slice(1) + (t !== '' ? ' at ' + ('0' + t).slice(-2) + ':00' : '');
		}
		function chips() {
			chip('archives', 'On this server', 'Counting\u2026');
			if (schedSel) { chip('sched', 'Automatic backups', schedText(), schedSel.value && schedSel.value !== 'disabled'); }
			chip('ftp', 'FTP copy', ftpSet ? 'On' : 'Off', ftpSet);
			chip('lastb', 'Last backup', lastB || 'None yet');
			chip('lastr', 'Last restore', lastR || 'None yet');
		}
		chips();

		/* ---- view 1: backups */
		var main = el('div', 'bk-view bk-view-main');
		var mgrid = el('div', 'bk-main');
		main.appendChild(mgrid);

		// Schedule Backup
		bkTitleOf(fb);
		var cB = bkCard('bk-backup', 'backup', 'Schedule backup', 'Queue a new archive of this account');
		var noteB = bkFoldNote(fb);
		['Last Backup Status', 'Upload Files To Remote Server'].forEach(function (k) { if (rb[k] && rb[k].parentNode) { rb[k].classList.add('bk-hide'); } });
		bkRelabel(rb, 'Backup File Initial String', 'Name for this backup');
		var nameIn = fb.querySelector('input[name$="backup_to_file_f"]');
		if (nameIn && !nameIn.value) { nameIn.value = 'kloxo-' + (account || 'backup'); }
		if (nameIn) { nameIn.setAttribute('autocomplete', 'off'); nameIn.placeholder = 'kloxo-' + (account || 'backup'); }
		bkPlainRows(fb);
		if (noteB) { fb.insertBefore(noteB, fb.querySelector(':scope > div[align="center"]')); }
		var waitText = 'A scheduled backup will be done shortly during the day, depending on the server load, so other requests stay responsive.';
		function paintSchedule(st) {
			var btn = fb.querySelector('input[type="submit"], button[type="submit"]');
			if (!btn) { return; }
			var busy = !!(st && (st.scheduled || (st.running && st.kind === 'backup')));
			var label = (st && st.text) ? String(st.text) : waitText;
			if (!busy && /scheduled backup will be done shortly/i.test(String(btn.value || btn.textContent || ''))) {
				busy = true;
				label = String(btn.value || btn.textContent || waitText);
			}
			if (!busy && /scheduled/i.test(String(lastB || ''))) {
				busy = true;
				label = waitText;
			}
			btn.disabled = busy;
			if (busy) {
				if ('value' in btn) { btn.value = label; }
				else { btn.textContent = label; }
				btn.title = label;
			} else if (!btn.dataset.bkLabel) {
				btn.dataset.bkLabel = '1';
				if ('value' in btn) { btn.value = 'Schedule Backup'; }
			}
		}
		paintSchedule(null);
		function pollSchedule() {
			if (!win.fetch) { return; }
			win.fetch('/theme/lbin/backup-status.php?account=' + encodeURIComponent(account), { credentials: 'same-origin', cache: 'no-store' })
				.then(function (r) { return r.json(); })
				.then(function (st) { if (st && st.ok) { paintSchedule(st); } })
				.catch(function () {});
		}
		pollSchedule();
		win.setInterval(pollSchedule, 5000);
		cB.appendChild(fb);
		mgrid.appendChild(cB);

		// Your backups
		var noteR = bkFoldNote(fr);
		bkTitleOf(fr);
		legacy.appendChild(fr);
		var upUrl = '/display.php?frm_action=updateform&frm_subaction=upload&' + oo + '&frm_o_o[' + ooNext + '][class]=ffile&frm_o_o[' + ooNext + '][nname]=%2F';
		var fmUrl = '/display.php?frm_action=show&' + oo + '&frm_o_o[' + ooNext + '][class]=ffile&frm_o_o[' + ooNext + '][nname]=%2F';
		var cA = bkCard('bk-archives', 'box', 'Your backups', 'Saved on this server \u2014 restore, download or delete');
		var body = el('div', 'bk-abody');
		if (noteR) { body.appendChild(noteR); }
		var drop = el('label', 'bk-drop',
			bkSvg('cloud', 'bk-ic') + '<span class="bk-drop-t"><b>Drop a backup file here</b> or <u>browse</u></span>' +
			'<span class="bk-drop-s">Bring in an archive from another server, then restore it below</span>' +
			'<input type="file" multiple hidden>');
		body.appendChild(drop);
		var list = el('ul', 'bk-files');
		body.appendChild(list);
		var empty = el('div', 'bk-empty', bkSvg('box', 'bk-ic') + '<b>No backups yet</b><span>Press Schedule Backup, or drop an archive above.</span>');
		body.appendChild(empty);
		body.appendChild(el('div', 'bk-more',
			'<a href="' + esc(upUrl) + '">Add from a link or FTP</a><span>\u00b7</span><a href="' + esc(fmUrl) + '">Open file manager</a>'));
		cA.appendChild(body);
		mgrid.appendChild(cA);

		// Restore From FTP
		var cP = null;
		if (fp) {
			bkTitleOf(fp);
			if (ftpForRestore) {
				cP = bkCard('bk-ftp', 'ftp', 'Restore from FTP', 'Fetch an archive from your FTP server');
				var noteP = bkFoldNote(fp);
				bkPlainRows(fp);
				if (noteP) { fp.insertBefore(noteP, fp.querySelector(':scope > div[align="center"]')); }
				cP.appendChild(fp);
			} else {
				legacy.appendChild(fp);
				cP = bkCard('bk-ftp bk-ftp-off', 'ftp', 'Restore from FTP', 'Not set up yet');
				var go = el('div', 'bk-abody', '<p class="bk-p">Keep your archives on a remote FTP server and fetch them back here in one step.</p>');
				var gb = el('button', 'bk-btn');
				gb.type = 'button';
				gb.textContent = 'Set up FTP';
				gb.addEventListener('click', function () { show('settings'); });
				go.appendChild(gb);
				cP.appendChild(go);
			}
			mgrid.appendChild(cP);
		}
		page.appendChild(main);

		/* ---- view 2: settings */
		var set = el('div', 'bk-view bk-view-settings');
		set.hidden = true;
		var sgrid = el('div', 'bk-grid');
		if (fs) {
			bkTitleOf(fs);
			var cS = bkCard('bk-sched', 'clock', 'Automatic backups', 'Let the panel back this account up for you');
			bkRelabel(rs, 'Schedule Backup', 'How often');
			bkRelabel(rs, 'Time To Backup', 'Time of day (server time)');
			bkRelabel(rs, 'Keep This Many Backups On The Server', 'Keep this many backups');
			bkPlainRows(fs);
			bkPills(schedSel);
			cS.appendChild(fs);
			sgrid.appendChild(cS);
			if (schedSel) { schedSel.addEventListener('change', function () { chip('sched', 'Automatic backups', schedText(), schedSel.value !== 'disabled'); }); }
			if (timeSel) { timeSel.addEventListener('change', function () { chip('sched', 'Automatic backups', schedText(), schedSel.value !== 'disabled'); }); }
		}
		if (ff) {
			bkTitleOf(ff);
			var cF = bkCard('bk-ftpset', 'ftp', 'Copy backups to FTP', 'Send every new backup to another server');
			var rf2 = bkRows(ff);
			if (rf2['Upload Type']) { rf2['Upload Type'].classList.add('bk-hide'); }
			bkPlainRows(ff);
			cF.appendChild(ff);
			sgrid.appendChild(cF);
		}
		set.appendChild(sgrid);
		page.appendChild(set);

		host.insertBefore(page, host.firstChild);
		page.appendChild(legacy);
		root.classList.add('at-bk');

		/* ---- views */
		var segBtns = hero.querySelectorAll('.bk-seg button');
		function show(v) {
			if (v === 'settings' && !(fs || ff)) { v = 'main'; }
			main.hidden = v !== 'main';
			set.hidden = v !== 'settings';
			Array.prototype.forEach.call(segBtns, function (b) {
				var on = b.getAttribute('data-view') === v;
				b.classList.toggle('bk-seg-on', on);
				b.setAttribute('aria-selected', on ? 'true' : 'false');
			});
			try { win.history.replaceState(null, '', v === 'settings' ? '#settings' : win.location.pathname + win.location.search); } catch (e) { /* ignore */ }
		}
		Array.prototype.forEach.call(segBtns, function (b) { b.addEventListener('click', function () { show(b.getAttribute('data-view')); }); });
		var start = 'main';
		try { if (win.sessionStorage.getItem('bk-view') === 'settings') { start = 'settings'; } win.sessionStorage.removeItem('bk-view'); } catch (e) { /* ignore */ }
		if (win.location.hash === '#settings') { start = 'settings'; }
		show(start);
		[fs, ff].forEach(function (f) {
			if (f) { f.addEventListener('submit', function () { try { win.sessionStorage.setItem('bk-view', 'settings'); } catch (e) { /* ignore */ } }); }
		});

		/* ---- archives */
		var api2 = '/theme/lbin/backup-archives.php?account=' + encodeURIComponent(account);
		function setCount(n, total) {
			chip('archives', 'On this server', n ? n + (n === 1 ? ' backup \u00b7 ' : ' backups \u00b7 ') + bkSize(total) : 'No backups yet', n > 0);
			empty.hidden = n > 0;
			list.hidden = n === 0;
		}
		function restore(name) {
			var inp = fr.querySelector('input[name$="backup_from_file_f"]');
			var btn = fr.querySelector('input[type="submit"]');
			if (!inp || !btn) { toast('Restore is not available on this page.', 'error'); return; }
			inp.value = name;
			btn.click();
		}
		function render(data) {
			list.textContent = '';
			var now = data.now || 0;
			data.items.forEach(function (it) {
				var li = el('li', 'bk-file');
				li.setAttribute('data-name', it.name);
				li.appendChild(el('span', 'bk-fi', bkSvg('file', 'bk-ic')));
				var fn = el('div', 'bk-fn');
				var nm = el('b'); nm.textContent = it.name; nm.title = it.name;
				var sm = el('small'); sm.textContent = bkSize(it.size) + ' \u00b7 ' + bkAgo(it.mtime, now);
				fn.appendChild(nm); fn.appendChild(sm);
				li.appendChild(fn);
				var act = el('div', 'bk-fa');
				var rb2 = el('button', 'bk-btn bk-btn-main', bkSvg('undo', 'bk-ic') + '<span>Restore</span>');
				rb2.type = 'button';
				var rArmed = 0;
				rb2.addEventListener('click', function () {
					if (!rArmed) {
						rArmed = win.setTimeout(function () { rArmed = 0; rb2.classList.remove('bk-armed'); rb2.innerHTML = bkSvg('undo', 'bk-ic') + '<span>Restore</span>'; }, 4000);
						rb2.classList.add('bk-armed');
						rb2.innerHTML = bkSvg('undo', 'bk-ic') + '<span>Overwrite data?</span>';
						return;
					}
					win.clearTimeout(rArmed); rArmed = 0;
					restore(it.name);
				});
				var dl = el('a', 'bk-ib', bkSvg('down', 'bk-ic'));
				dl.href = api2 + '&download=' + encodeURIComponent(it.name);
				dl.title = 'Download';
				dl.setAttribute('aria-label', 'Download ' + it.name);
				dl.setAttribute('data-kloxo-nobusy', '1');
				var del = el('button', 'bk-ib bk-danger', bkSvg('trash', 'bk-ic'));
				del.type = 'button'; del.title = 'Delete'; del.setAttribute('aria-label', 'Delete ' + it.name);
				var armed = 0;
				del.addEventListener('click', function () {
					if (!armed) {
						armed = win.setTimeout(function () { armed = 0; del.classList.remove('bk-armed'); del.innerHTML = bkSvg('trash', 'bk-ic'); }, 3500);
						del.classList.add('bk-armed');
						del.innerHTML = bkSvg('trash', 'bk-ic') + '<span>Delete?</span>';
						return;
					}
					win.clearTimeout(armed); armed = 0;
					del.disabled = true;
					function readDelete(r) {
						return r.json().catch(function () { return { ok: false, error: 'HTTP ' + r.status, retry: r.status >= 500 }; });
					}
					function sendDelete(fallback) {
						if (!fallback) {
							var fd = new win.FormData();
							fd.append('action', 'delete'); fd.append('account', account); fd.append('name', it.name); fd.append('frm_token', token);
							return win.fetch('/theme/lbin/backup-archives.php', { method: 'POST', body: fd, credentials: 'same-origin' }).then(readDelete);
						}
						// A body POST can be answered with Hiawatha's 500 page. An empty
						// POST still reaches PHP; the token stays out of the query string.
						var q = '/theme/lbin/backup-archives.php?action=delete&account=' + encodeURIComponent(account) + '&name=' + encodeURIComponent(it.name);
						return win.fetch(q, { method: 'POST', credentials: 'same-origin', headers: { 'X-Kloxo-Token': token } }).then(readDelete);
					}
					sendDelete(false)
						.then(function (j) {
							if (j && j.retry) { return sendDelete(true); }
							return j;
						})
						.then(function (j) {
							if (j && j.ok) { toast('Deleted ' + it.name, 'success'); load(); }
							else { del.disabled = false; toast('Could not delete ' + it.name + (j && j.error ? ' (' + j.error + ')' : ''), 'error'); }
						})
						.catch(function () { del.disabled = false; toast('Could not delete ' + it.name, 'error'); });
				});
				act.appendChild(rb2); act.appendChild(dl); act.appendChild(del);
				li.appendChild(act);
				list.appendChild(li);
			});
			setCount(data.items.length, data.total || 0);
		}
		function load() {
			win.fetch(api2, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
				.then(function (r) { return r.json(); })
				.then(function (j) {
					if (!j || !j.ok) { throw new Error((j && j.error) || 'failed'); }
					render(j);
				})
				.catch(function () { chip('archives', 'On this server', 'Could not read', false); empty.hidden = true; });
		}
		load();

		/* ---- upload (drag and drop or browse) */
		// 64 GiB. Same ceiling as backup-upload.php, PHP post_max_size and Hiawatha MaxUploadSize.
		var maxUpload = 68719476736;
		// 8 MiB. One dropped connection retries this piece instead of the whole archive.
		var chunkBytes = 8 * 1024 * 1024;
		var queue = [], busy = false;
		var fileIn = drop.querySelector('input[type="file"]');
		function upNext() {
			if (busy || !queue.length) { return; }
			busy = true;
			var f = queue.shift();
			var li = el('li', 'bk-file bk-up');
			li.appendChild(el('span', 'bk-fi', bkSvg('file', 'bk-ic')));
			var fn = el('div', 'bk-fn');
			var nm = el('b'); nm.textContent = f.name;
			var sm = el('small'); sm.textContent = 'Uploading\u2026 0%';
			var bar = el('div', 'bk-bar', '<i></i>');
			fn.appendChild(nm); fn.appendChild(sm); fn.appendChild(bar);
			li.appendChild(fn);
			list.hidden = false; empty.hidden = true;
			list.insertBefore(li, list.firstChild);
			function done(ok, msg) {
				busy = false;
				if (ok) { toast('Uploaded ' + f.name, 'success'); load(); }
				else { sm.textContent = msg; li.classList.add('bk-up-err'); toast(msg, 'error'); win.setTimeout(function () { if (li.parentNode) { li.parentNode.removeChild(li); } if (!list.children.length) { load(); } }, 8000); }
				upNext();
			}
			function paint(sent) {
				var p = f.size ? Math.min(100, Math.round(sent * 100 / f.size)) : 0;
				bar.firstChild.style.width = p + '%';
				sm.textContent = p < 100
					? 'Uploading\u2026 ' + p + '% \u00b7 ' + bkSize(sent) + ' of ' + bkSize(f.size)
					: 'Saving on the server\u2026';
			}
			var base = '/theme/lbin/backup-upload.php?account=' + encodeURIComponent(account) + '&file=' + encodeURIComponent(f.name) +
				'&bytes=' + encodeURIComponent(String(f.size)) + '&token=' + encodeURIComponent(token);
			function probe(cb) {
				win.fetch(base + '&check=1', { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
					.then(function (r) { return r.json(); })
					.then(function (j) { cb(j && typeof j.size === 'number' ? j.size : 0, !!(j && j.ready && !j.partial)); })
					.catch(function () { cb(0, false); });
			}
			function sendFrom(offset, tries) {
				if (offset >= f.size) {
					probe(function (size, ready) { done(!!ready, ready ? '' : 'Upload failed while saving the file. Drop the same file again to continue.'); });
					return;
				}
				var end = Math.min(offset + chunkBytes, f.size);
				var x = new win.XMLHttpRequest();
				x.open('POST', base + '&offset=' + encodeURIComponent(String(offset)));
				x.setRequestHeader('Content-Type', 'application/octet-stream');
				x.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
				x.upload.addEventListener('progress', function (e) {
					if (!e.lengthComputable) { return; }
					paint(offset + e.loaded);
				});
				function failOrRetry(why) {
					if (tries >= 7) {
						done(false, why === 'drop'
							? 'Upload failed: the connection dropped. Drop the same file again to continue from where it stopped.'
							: why);
						return;
					}
					sm.textContent = 'Connection dropped — retrying\u2026';
					win.setTimeout(function () {
						probe(function (size, ready) {
							if (ready) { done(true, ''); return; }
							var next = (size > offset && size <= f.size) ? size : offset;
							sendFrom(next, tries + 1);
						});
					}, 700 * (tries + 1));
				}
				x.addEventListener('load', function () {
					var j = null;
					try { j = JSON.parse(x.responseText || '{}'); } catch (e) { j = null; }
					if (j && j.error === 'resume' && typeof j.size === 'number') {
						sendFrom(j.size > 0 ? j.size : 0, 0);
						return;
					}
					if (j && j.complete) { done(true, ''); return; }
					if (j && x.status >= 200 && x.status < 300 && j.ok && typeof j.size === 'number' && j.size > offset) {
						sendFrom(j.size, 0);
						return;
					}
					failOrRetry((j && j.message) || ('Upload failed (' + x.status + ').'));
				});
				x.addEventListener('error', function () { failOrRetry('drop'); });
				x.addEventListener('timeout', function () { failOrRetry('drop'); });
				x.timeout = 180000;
				x.send(f.slice(offset, end));
			}
			probe(function (size, ready) {
				if (ready && size === f.size) { done(true, ''); return; }
				sendFrom(size > 0 && size < f.size ? size : 0, 0);
			});
		}
		function addFiles(files) {
			Array.prototype.forEach.call(files || [], function (f) {
				if (!f || f.size < 1) { return; }
				if (f.size > maxUpload) {
					toast('File over 64 GB. Use scp/SFTP into __backup or Upload (ftp), then Restore From File.', 'warning');
					return;
				}
				queue.push(f);
			});
			upNext();
		}
		fileIn.addEventListener('change', function () { addFiles(fileIn.files); fileIn.value = ''; });
		['dragenter', 'dragover'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('bk-drop-on'); }); });
		['dragleave', 'drop'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('bk-drop-on'); }); });
		drop.addEventListener('drop', function (e) { if (e.dataTransfer) { addFiles(e.dataTransfer.files); } });

		/* the single-tab strip adds nothing on this page */
		var strip = doc.querySelector('.div_mmm_simplicity .div_tab_block');
		if (strip) { strip.classList.add('bk-notabs'); }
	}

	function api() {
		return {
			doc: doc, win: win, layer: function () { return layer; }, model: function () { return model; },
			items: function () { return items; }, byKey: function (k) { return byKey[k]; },
			el: el, esc: esc, ic: ic, clean: clean, toast: toast, isAdmin: isAdmin, bodyAttr: bodyAttr,
			pins: { items: pinItems, has: pinned, toggle: togglePin, get: pinItem, registerHome: registerHome, dropApps: dropApps, onChange: function (fn) { pinListeners.push(fn); } },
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

	/* Atlas popover for every native `title` (list-row icons, top-bar buttons, service
	   icons, toolbar labels, File Manager controls). The panel labels these with title,
	   not alt. The title is moved to data-at-tip so the slow native bubble does not show.
	   A list-row icon with an empty title still gets a name from its link action. */
	var tipEl = null, tipFor = null, tipTimer = 0, tipsOn = false, tipWatchOn = false;
	function tipModalClose(n) {
		if (!n || !n.closest) { return false; }
		return !!n.closest('.kloxo-modal-close, .kp-x, .at-logout-x, .at-fclose, .at-res-x, .ka-m-x, .kloxo-search-close, .fm-info-x, .fm-modal-x, .kmv-x, .knf-x, .at-dlg-h > .at-ib[data-close], .at-dlg-h > button.at-ib[aria-label="Close"]');
	}
	function tipModalCloseStrip(n) {
		if (!n || !n.closest) { return; }
		var el = n.closest('.kloxo-modal-close, .kp-x, .at-logout-x, .at-fclose, .at-res-x, .ka-m-x, .kloxo-search-close, .fm-info-x, .fm-modal-x, .kmv-x, .knf-x, .at-dlg-h > .at-ib[data-close], .at-dlg-h > button.at-ib[aria-label="Close"]');
		if (!el) { return; }
		if (el.hasAttribute('title')) { el.removeAttribute('title'); }
		if (el.hasAttribute('data-at-tip')) { el.removeAttribute('data-at-tip'); }
	}
	function tipSkip(n) {
		if (!n || n.nodeType !== 1) { return true; }
		if (tipModalClose(n)) { return true; }
		var tag = n.tagName;
		if (tag === 'OPTION' || tag === 'OPTGROUP' || tag === 'HTML' || tag === 'BODY' || tag === 'SCRIPT' || tag === 'STYLE' || tag === 'IFRAME') { return true; }
		if (n.closest && n.closest('.at-dk')) { return true; }
		return !!(n.closest && n.closest('.at-brand, .at-cmd, .at-notify-drop, .at-dash .tool, .at-pinchip, .div_container_icons, .verb4, .div_tab_block'));
	}
	function tipListItem(n) {
		if (!n || !n.closest) { return false; }
		if (n.closest('.file-table tbody tr') || n.closest('.fm-row') || n.closest('#tree-panel .tree-node') || n.closest('.tree-dialog .tree-node') || n.closest('.fm-tree-r')) { return true; }
		if (n.closest('td.collist') || n.closest('.tableheadtext') || n.closest('a.tableheadtext')) { return true; }
		if (n.querySelector && n.querySelector('.tableheadtext')) { return true; }
		if (root.classList.contains('at-fm') || n.closest('.fm')) { return false; }
		return !!n.closest('.div_showhide');
	}
	function tipAdoptNode(n) {
		if (!n || n.nodeType !== 1) { return; }
		if (tipModalClose(n)) { tipModalCloseStrip(n); return; }
		if (tipListItem(n) || n.tagName === 'IFRAME') {
			if (n.hasAttribute('title')) { n.removeAttribute('title'); }
			if (n.hasAttribute('data-at-tip')) { n.removeAttribute('data-at-tip'); }
			return;
		}
		if (tipSkip(n) || !n.hasAttribute('title')) { return; }
		var v = (n.getAttribute('title') || '').replace(/\s+/g, ' ').trim();
		n.removeAttribute('title');
		if (v) { n.setAttribute('data-at-tip', v); }
	}
	function tipAdoptAriaNode(n) {
		if (tipModalClose(n)) { tipModalCloseStrip(n); return; }
		if (tipListItem(n) || tipSkip(n) || n.getAttribute('data-at-tip')) { return; }
		if (!n.matches || !n.matches('button[aria-label], a[aria-label], [role="button"][aria-label]')) { return; }
		var v = (n.getAttribute('aria-label') || '').replace(/\s+/g, ' ').trim();
		if (v) { n.setAttribute('data-at-tip', v); }
	}
	function tipAdopt(scope) {
		if (!scope) { return; }
		if (scope.nodeType === 1) { tipAdoptNode(scope); tipAdoptAriaNode(scope); }
		var rootNode = scope.querySelectorAll ? scope : doc;
		Array.prototype.forEach.call(rootNode.querySelectorAll('[title]'), tipAdoptNode);
		Array.prototype.forEach.call(rootNode.querySelectorAll('button[aria-label], a[aria-label], [role="button"][aria-label]'), tipAdoptAriaNode);
	}
	function tipWatch(scopeDoc) {
		var d = scopeDoc || doc;
		if (tipWatchOn && d === doc) { return; }
		if (!win.MutationObserver || !d.documentElement) { return; }
		if (d === doc) { tipWatchOn = true; }
		var mo = new MutationObserver(function (recs) {
			recs.forEach(function (r) {
				if (r.type === 'attributes' && r.attributeName === 'title') { tipAdoptNode(r.target); }
				if (r.type === 'attributes' && r.attributeName === 'aria-label') { tipAdoptAriaNode(r.target); }
				if (r.addedNodes) {
					Array.prototype.forEach.call(r.addedNodes, function (n) {
						if (n.nodeType === 1) { tipAdopt(n); }
					});
				}
			});
		});
		mo.observe(d.documentElement, { subtree: true, childList: true, attributes: true, attributeFilter: ['title', 'aria-label'] });
	}
	function tipText(a) {
		tipAdoptNode(a);
		var t = a.getAttribute('data-at-tip');
		if (t) { return t; }
		var child = a.querySelector && a.querySelector('[data-at-tip], [title]');
		if (child) {
			tipAdoptNode(child);
			t = child.getAttribute('data-at-tip');
			if (t) { a.setAttribute('data-at-tip', t); return t; }
		}
		if (t !== null && t === '') { return ''; }
		var names = [];
		var wrap = a.parentNode && a.parentNode.tagName === 'SPAN' ? a.parentNode : null;
		[wrap].concat(Array.prototype.slice.call(a.querySelectorAll('[title], [data-at-tip]'))).concat([a]).forEach(function (n) {
			if (!n || !n.getAttribute) { return; }
			tipAdoptNode(n);
			var v = (n.getAttribute('data-at-tip') || '').replace(/\s+/g, ' ').trim();
			if (v && names.indexOf(v) < 0) { names.push(v); }
		});
		t = names[0] || '';
		if (!t) {
			t = (a.getAttribute('aria-label') || '').replace(/\s+/g, ' ').trim();
		}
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
	function tipAnchor(a) {
		var nodes = a.querySelectorAll ? a.querySelectorAll('.kloxo-ri, img, svg') : [];
		var view = (a.ownerDocument && a.ownerDocument.defaultView) || win;
		for (var i = 0; i < nodes.length; i++) {
			var n = nodes[i];
			var st = view.getComputedStyle(n);
			if (st.display === 'none' || st.visibility === 'hidden') { continue; }
			var box = n.getBoundingClientRect();
			if (box.width >= 4 && box.height >= 4) { return n; }
		}
		return a;
	}
	function tipShow(a, frame) {
		var text = tipText(a);
		if (!text) { return; }
		if (!tipEl) {
			tipEl = el('div', 'at-tip');
			tipEl.setAttribute('role', 'tooltip');
			var rim = el('i', 'at-tip-rim');
			rim.setAttribute('aria-hidden', 'true');
			tipEl.appendChild(rim);
			tipEl.appendChild(el('span', 'at-tip-txt'));
			(doc.body || root).appendChild(tipEl);
		}
		var tipTxt = tipEl.querySelector('.at-tip-txt');
		if (tipTxt) { tipTxt.textContent = text; }
		else { tipEl.textContent = text; }
		tipEl.style.left = '0px';
		tipEl.style.top = '0px';
		var box = tipAnchor(a).getBoundingClientRect();
		var shift = frame ? frame.getBoundingClientRect() : { left: 0, top: 0 };
		var r = { left: box.left + shift.left, top: box.top + shift.top, width: box.width, height: box.height, bottom: box.bottom + shift.top };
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
		if (!n || !n.closest) { return null; }
		if (n.closest('.at-dk') || tipListItem(n)) { return null; }
		var hit = n.closest('[data-at-tip], [title], button[aria-label], a[aria-label], [role="button"][aria-label]');
		if (hit && !tipSkip(hit) && !tipListItem(hit)) { return hit; }
		var ib = n.closest('.at-ib');
		if (ib && tipSkip(ib)) { return null; }
		return n.closest('td.collist a.insidelist') || n.closest('.fm-tool-wrap') || n.closest('.fm-menu [data-at-tip]') || ib;
	}
	function tipFrameTarget(n) {
		if (!n || !n.closest) { return null; }
		if (tipListItem(n)) { return null; }
		var hit = n.closest('[data-at-tip], [title], button[aria-label], a[aria-label]');
		return (hit && !tipSkip(hit) && !tipListItem(hit)) ? hit : null;
	}
	function bindFrameTips(frame) {
		var frameDoc = null;
		try { frameDoc = frame && frame.contentDocument; } catch (e) { frameDoc = null; }
		if (!frameDoc || !frameDoc.documentElement || frameDoc.documentElement.getAttribute('data-kloxo-tips') === '1') { return; }
		frameDoc.documentElement.setAttribute('data-kloxo-tips', '1');
		tipAdopt(frameDoc);
		tipWatch(frameDoc);
		frameDoc.addEventListener('mouseover', function (e) {
			var a = tipFrameTarget(e.target);
			if (!a) { return; }
			if (a === tipFor) { return; }
			tipHide();
			tipFor = a;
			tipTimer = win.setTimeout(function () { if (tipFor === a) { tipShow(a, frame); } }, 90);
		}, true);
		frameDoc.addEventListener('mouseout', function (e) {
			var a = tipFrameTarget(e.target);
			if (a && (!e.relatedTarget || !a.contains(e.relatedTarget))) { tipHide(); }
		}, true);
		frameDoc.addEventListener('focusin', function (e) {
			var a = tipFrameTarget(e.target);
			if (a) { tipFor = a; tipShow(a, frame); }
		}, true);
		frameDoc.addEventListener('focusout', tipHide, true);
		frameDoc.addEventListener('click', tipHide, true);
		frameDoc.addEventListener('scroll', tipHide, true);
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
		win.addEventListener('resize', fitHeader);
		tipAdopt(doc);
		tipWatch(doc);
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
		try { buildPhpPage(); } catch (e) { root.setAttribute('data-at-error-php', String(e && e.message)); }
		try { buildProfilePage(); } catch (e) { root.setAttribute('data-at-error-pf', String(e && e.message)); }
		try { buildBusinessPage(); } catch (e) { root.setAttribute('data-at-error-biz', String(e && e.message)); }
		try { buildSelfBackupPage(); } catch (e) { root.setAttribute('data-at-error-sb', String(e && e.message)); }
		try { setTitle(); } catch (e) { /* cosmetic */ }
		if (layer && win.AtlasHome && win.AtlasHome.init) {
			try { win.AtlasHome.init(api()); } catch (err) {
				if (win.console && win.console.error) { win.console.error('Atlas home failed, legacy home kept', err); }
			}
		}
		try { tipAdopt(doc); } catch (e) { /* cosmetic */ }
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
			if (notifyPop && notifyPop.classList.contains('on')) { closeNotify(); return; }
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

	win.AtlasChrome = { boot: boot, enhance: enhance, toggleTheme: toggleTheme, openPalette: openPalette, openHelp: openHelp, markActive: markActiveSection, bindFrameTips: bindFrameTips, api: api };
})(window, document);
