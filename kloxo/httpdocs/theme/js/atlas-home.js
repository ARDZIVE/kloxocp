/*
 * Kloxo CP "Atlas" Home dashboard + Resource usage panel.
 *
 * Built on top of the legacy Home page (never replaces its data):
 *  - the left column (Find / Information / Resource) is removed from the page; its Information
 *    and Resource tables are re-presented in a right-hand "Resource usage" panel that opens from the
 *    pie-chart button in the top bar (from any page; off Home the Home page is fetched on demand);
 *  - the right column tiles are regrouped into category cards with a filter box and category chips;
 *  - an admin overview (CPU / memory / disk rings, network sparkline,
 *    uptime, last backup) and a Pinned chip row (admin metrics from theme/lbin/atlas-metrics.php).
 * If anything throws, html.at-home-on is never set and the legacy Home stays visible.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */
(function (win, doc) {
	'use strict';

	if (win.AtlasHome) {
		return;
	}

	var root = doc.documentElement;
	var METRICS_URL = '/theme/lbin/atlas-metrics.php';
	var HIST_KEY = 'kloxo-atlas-hist';
	var HIST_MAX = 48;
	var A = null;
	var inited = false;

	var TONES = ['indigo', 'sky', 'emerald', 'violet', 'rose', 'amber', 'slate', 'fuchsia'];
	var TONE_BY_TITLE = { administration: 'indigo', resource: 'sky', domain: 'emerald', server: 'violet', security: 'rose', basic: 'fuchsia', advanced: 'slate', custom: 'navy', apps: 'amber' };
	var CAT_ORDER = ['administration', 'resource', 'domain', 'server', 'security', 'basic', 'advanced'];
	function catRank(title) {
		var t = String(title || '').toLowerCase().replace(/\s+/g, ' ').trim();
		var i, name;
		for (i = 0; i < CAT_ORDER.length; i++) {
			name = CAT_ORDER[i];
			if (t === name || t.indexOf(name + ' ') === 0 || t.indexOf(name + ' \u00bb') === 0) { return i; }
		}
		if (t === 'task' || t.indexOf('task ') === 0) { return 2; }
		return 1000;
	}
	function sortCats(list) {
		return list.map(function (s, i) { return { s: s, i: i }; }).sort(function (a, b) {
			var ra = catRank(a.s.title), rb = catRank(b.s.title);
			if (ra === 1000) { ra += a.i; }
			if (rb === 1000) { rb += b.i; }
			return ra - rb;
		}).map(function (x) { return x.s; });
	}
	var CAT_ICON = { administration: 'users', resource: 'layers', domain: 'globe', server: 'server', security: 'shield', basic: 'grid', advanced: 'gear', custom: 'star', stats: 'chart', web: 'window', extra: 'spark', mail: 'mail', apps: 'download' };
	var CAT_SUB = {
		administration: 'Manage clients, plans and support.',
		resource: 'Backups, SSL certificates and who can get in.',
		domain: 'Manage your websites, their files and databases.',
		server: 'Check on services, restart things, tweak the system.',
		security: 'Keep your server safe from attacks and intruders.',
		basic: 'The tools most people use every day.',
		advanced: 'Expert settings. Change these only if you know why.',
		custom: 'Links you added with Custom Buttons.',
		mail: 'Mailboxes, forwards and spam for this account.',
		apps: 'Install an app on this site.',
		'click install': 'Install an app on this site.',
		other: 'Tools in this category.'
	};
	var APP_LOGO = { wordpress: 'wordpress', joomla: 'joomla', drupal: 'drupal', mediawiki: 'mediawiki', dokuwiki: 'dokuwiki', phpbb: 'phpbb', nextcloud: 'nextcloud', matomo: 'matomo', prestashop: 'prestashop', moodle: 'moodle', grav: 'grav' };
	var TOOL_DESC = {
		'All': 'Everything in one list',
		'Action Logs': 'History of actions taken in the panel',
		'Servers': 'Manage connected servers',
		'Clients': 'Create and manage client accounts',
		'Resource Plans': 'Limits and quotas for client plans',
		'HelpDesk': 'Support tickets from clients',
		'Messages': 'Messages to and from clients',
		'Password': 'Change your panel password',
		'Recovery Console': 'Fix problems when something breaks',
		'Custom Buttons': 'Add your own shortcut buttons',
		'Information': 'Details about your panel and server',
		'Update': 'Update the panel software',
		'Advanced PHP Configure': 'Fine-tune PHP settings',
		'Auxiliary Logins': 'Extra logins with limited access',
		'Login History': 'Who logged in, and when',
		'Shell Access': 'Allow or restrict command-line access',
		'DNS Templates': 'Reusable DNS records for new domains',
		'Backup / Restore': 'Save your data, or bring it back',
		'IP Addresses': 'Manage the server\'s IP addresses',
		'SSL Certificates': 'Secure your sites with HTTPS',
		'FTP Users': 'Create and manage FTP accounts',
		'MySQL Databases': 'Create and manage MySQL databases',
		'File Manager': 'Browse, upload and edit website files',
		'Default Domain': 'Set the domain used by default',
		'Cron Tasks': 'Schedule tasks to run automatically',
		'Traceroute': 'Trace the network path to a host',
		'Services': 'Start, stop or restart services',
		'Processes': 'See what is running right now',
		'Component Info': 'Versions of installed components',
		'Command Center': 'Run common commands from the browser',
		'Switch Program': 'Switch between web, mail or DNS programs',
		'Timezone': 'Set the server\'s time zone',
		'Hostname': 'Set the server\'s name',
		'SSH Terminal': 'Open a command line in your browser',
		'Log Manager': 'Read and manage server logs',
		'Driver Configuration': 'Choose drivers for web, mail and DNS',
		'Reboot': 'Restart the whole server',
		'Poweroff': 'Shut the server down',
		'SSH Configure': 'Settings for secure remote access',
		'Watchdog': 'Restart services if they stop',
		'UFW Firewall': 'Allow or block network connections',
		'Fail2Ban': 'Auto-ban IPs that attack your server',
		'LogWatch': 'Daily summary of server activity',
		'Blocked IP Addresses': 'IPs currently banned from the server',
		'SSH Authorized Keys': 'Keys allowed to log in over SSH',
		'Mail Server Settings': 'Choose and tune your mail server',
		'Mail Queue': 'See and clear emails waiting to be sent',
		'Mails Per Client': 'How many emails each client sends',
		'FTP Sessions': 'Who is connected over FTP right now',
		'Webserver Configure': 'Choose and tune your web server',
		'FTP Configure': 'Settings for the FTP service',
		'PHP Module Status': 'Which PHP modules are installed',
		'SQL Manager': 'Manage the SQL database server',
		'MySQL Password Reset': 'Reset a MySQL password',
		'Database Admins': 'Accounts that can manage databases',
		'Scavenge Time': 'When automatic cleanup runs',
		'Under Maintenance': 'Show a maintenance notice',
		'Self Backup Configure': 'Back up the panel\'s own data',
		'Download Configure': 'Settings for file downloads',
		'Force Delete Server': 'Remove a server record by force',
		'Directory Indexes': 'Choose default index pages',
		'Upload Logo': 'Brand the panel with your logo',
		'Control Panel Configure': 'Core settings for the panel',
		'Skeleton And Disable': 'Default site files and disabled page',
		'Blocked Logins': 'Accounts blocked from logging in',
		'Notification': 'Choose which alerts you receive',
		'Disable Policy': 'What happens to disabled accounts',
		'Login Options': 'How people sign in to the panel',
		'Secondary/Slave DNS Configures': 'Set up a backup DNS server',
		'Domains': 'Create and manage this account\'s websites',
		'Subdomains': 'Create and manage subdomains',
		'Pointer Domains': 'Point extra names at a site',
		'Mail Accounts': 'Create and manage mailboxes',
		'Mail Forwards': 'Forward mail to another address',
		'Mailing Lists': 'Create and manage mailing lists',
		'PHP Configure': 'Tune PHP settings for this site',
		'PHPinfo': 'See the PHP settings this site uses',
		'Webmail': 'Open webmail for a mailbox',
		'Limit': 'See and change this account\'s quotas',
		'Change Plan': 'Move this account to another plan',
		'Change Owner': 'Move this account to another parent',
		'Login As': 'Open this account in a new tab',
		'Disable It': 'Stop this account from working',
		'Enable It': 'Turn this account back on',
		'CP Disable': 'Block this account from the panel',
		'CP Enable': 'Allow this account into the panel again'
	};
	var CARE_TOOL = { reboot: 1, poweroff: 1, 'force delete server': 1 };

	/* ------------------------------------------------------------ small helpers */
	function $(s, r) { return (r || doc).querySelector(s); }
	function $$(s, r) { return Array.prototype.slice.call((r || doc).querySelectorAll(s)); }
	function pad(n) { return n < 10 ? '0' + n : String(n); }
	var MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

	function fmtUptime(sec) {
		var d = Math.floor(sec / 86400), h = Math.floor((sec % 86400) / 3600), m = Math.floor((sec % 3600) / 60);
		if (d > 0) { return d + ' d ' + h + ' h'; }
		if (h > 0) { return h + ' h ' + m + ' m'; }
		return m + ' m';
	}
	function sameDay(a, b) { return a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate(); }
	function fmtWhen(d) {
		var now = new Date();
		var y = new Date(now.getFullYear(), now.getMonth(), now.getDate() - 1);
		var hm = pad(d.getHours()) + ':' + pad(d.getMinutes());
		if (sameDay(d, now)) { return 'Today ' + hm; }
		if (sameDay(d, y)) { return 'Yesterday ' + hm; }
		return d.getDate() + ' ' + MONTHS[d.getMonth()].slice(0, 3) + (d.getFullYear() !== now.getFullYear() ? ' ' + d.getFullYear() : '') + ' ' + hm;
	}
	function parseLegacyTime(s) {
		var m = /(\d{4})-(\d{2})-(\d{2})[ T](\d{2})[.:](\d{2})[.:](\d{2})/.exec(s || '');
		return m ? new Date(+m[1], +m[2] - 1, +m[3], +m[4], +m[5], +m[6]) : null;
	}
	function fmtBytes(n, digits) {
		var gb = n / 1073741824;
		if (gb >= 1) { return gb.toFixed(digits == null ? 1 : digits); }
		return (n / 1048576).toFixed(0);
	}
	function unitFor(n) { return n / 1073741824 >= 1 ? 'GB' : 'MB'; }
	function fmtRate(bps) {
		if (bps >= 1048576) { return (bps / 1048576).toFixed(1) + ' MB/s'; }
		return Math.max(0, Math.round(bps / 1024)) + ' KB/s';
	}
	function toneFor(title, i) {
		return TONE_BY_TITLE[String(title).toLowerCase()] || TONES[i % TONES.length];
	}
	function hl(label, q) {
		if (!q) { return A.esc(label); }
		var i = label.toLowerCase().indexOf(q);
		if (i < 0) { return A.esc(label); }
		return A.esc(label.slice(0, i)) + '<u>' + A.esc(label.slice(i, i + q.length)) + '</u>' + A.esc(label.slice(i + q.length));
	}
	function icon(name, cls) { return A.ic(name, cls); }

	/* ------------------------------------------------------------ legacy data parsing */
	function textOf(n) { return A.clean(n ? n.textContent : ''); }

	function parseInfo(d) {
		var rows = [];
		var seen = {};
		$$('.div_resource tr[id*="information"]', d).forEach(function (tr) {
			var tds = tr.children;
			if (tds.length < 2) { return; }
			var k = textOf(tds[0]);
			if (!k || seen[k] || k.toLowerCase() === 'skin') { return; }
			var a = tds[1].querySelector('a');
			var v = textOf(tds[1]);
			seen[k] = true;
			rows.push({ k: k, v: v, href: a ? a.href : '' });
		});
		return rows;
	}

	function parseResource(d) {
		var out = [];
		$$('.div_resource tr[id*="resource_usage"]', d).forEach(function (tr) {
			var tds = tr.children;
			if (tds.length < 4) { return; }
			var name = textOf(tds[1]);
			if (!name) { return; }
			out.push({ key: name, used: textOf(tds[2]), max: textOf(tds[3]) });
		});
		return out;
	}

	var RES_GROUPS = [
		{ id: 'acc', title: 'Accounts', icon: 'users', tone: 'indigo', keys: { Clients: 'Clients', Domains: 'Domains', Subdomains: 'Subdomains', Pointer: 'Domain pointers' } },
		{ id: 'web', title: 'Web', icon: 'globe', tone: 'sky', keys: { Traffic: 'Traffic this month', TotDisk: 'Disk used by sites', PHPfcgi: 'PHP FastCGI', Rubyfcgi: 'Ruby FastCGI', Rails: 'Rails apps' } },
		{ id: 'mail', title: 'Mail', icon: 'mail', tone: 'amber', keys: { MailAccount: 'Mail accounts', Mailinglist: 'Mailing lists', MailDisk: 'Mail disk' } },
		{ id: 'db', title: 'Databases and FTP', icon: 'db', tone: 'emerald', keys: { MySQLdb: 'MySQL databases', MySQLdisk: 'MySQL disk', FTPuser: 'FTP users' } },
		{ id: 'cl', title: 'Client totals', icon: 'layers', tone: 'violet', keys: { Cdisk: 'Client disk', Ltraffic: 'Last month traffic' } }
	];

	function num(s) {
		var m = /-?\d[\d,]*(?:\.\d+)?/.exec(s || '');
		return m ? parseFloat(m[0].replace(/,/g, '')) : 0;
	}
	function unitOf(s) {
		var m = /([A-Za-z]{1,3})\s*$/.exec(s || '');
		return m ? m[1] : '';
	}

	/* ------------------------------------------------------------ Resource usage panel */
	var res = null, resScrim = null, resAll = false, resData = null, resOpener = null, resCache = null, resBusy = false;

	function buildRes() {
		var layer = A.layer();
		resScrim = A.el('div', 'at-res-scrim');
		resScrim.hidden = true;
		resScrim.addEventListener('mousedown', function () { closeRes(); });
		layer.appendChild(resScrim);
		res = A.el('aside', 'at-res at-dash');
		res.hidden = true;
		res.setAttribute('role', 'dialog');
		res.setAttribute('aria-modal', 'true');
		res.setAttribute('aria-labelledby', 'at-res-h');
		res.innerHTML = '<div class="at-res-head"><div class="at-res-ttl"><h2 id="at-res-h">Resource usage</h2><p class="at-res-sub"></p></div>' +
			'<button type="button" class="at-ib at-res-x" aria-label="Close resource usage">' + icon('x') + '</button></div>' +
			'<div class="at-res-seg" role="group" aria-label="Show"></div><div class="at-res-body"></div>';
		layer.appendChild(res);
		$('.at-res-x', res).addEventListener('click', function () { closeRes(); });
		res.addEventListener('click', function (e) {
			var b = e.target.closest ? e.target.closest('[data-resall]') : null;
			if (b) { resAll = b.getAttribute('data-resall') === 'true'; renderRes(); }
			var l = e.target.closest ? e.target.closest('a[href]') : null;
			if (l) { closeRes(true); }
		});
	}

	function resRow(label, usedTxt, maxTxt) {
		var used = num(usedTxt), unit = unitOf(usedTxt);
		var unlimited = /^[\u221e]|unlimited/i.test(maxTxt) || maxTxt === '';
		var none = maxTxt === '-';
		var hasNum = !unlimited && !none && /\d/.test(maxTxt);
		var max = hasNum ? num(maxTxt) : 0;
		var pct = hasNum && max > 0 ? Math.min(100, used / max * 100) : 0;
		var over = hasNum && max > 0 && used > max;
		var warn = hasNum && max > 0 && pct >= 80;
		var lim = unlimited ? '<span class="rs-lim" title="No limit set">Unlimited</span>'
			: none ? '<span class="rs-lim rs-na" title="Not limited">No limit</span>'
			: '<span class="rs-lim">of ' + A.esc(maxTxt) + '</span>';
		var val = unit ? used.toFixed(2) + '<small> ' + A.esc(unit) + '</small>' : String(used);
		return '<li class="rs-row' + (used ? '' : ' rs-zero') + '"><span class="rs-ok' + (over ? ' rs-bad' : warn ? ' rs-warn' : '') + '" role="img" aria-label="' + (over ? 'Over limit' : warn ? 'Near the limit' : 'Within limit') + '">' + icon(over ? 'x' : 'check') + '</span>' +
			'<span class="rs-n">' + A.esc(label) + '</span><b class="rs-v">' + val + '</b>' + lim + (hasNum && max > 0 ? '<span class="rs-bar"><i style="width:' + pct.toFixed(0) + '%"></i></span>' : '') + '</li>';
	}

	function renderRes() {
		if (!res) { return; }
		var body = $('.at-res-body', res), seg = $('.at-res-seg', res), sub = $('.at-res-sub', res);
		if (!resData) {
			sub.textContent = resBusy ? 'Loading\u2026' : '';
			seg.innerHTML = '';
			body.innerHTML = resBusy ? '<p class="at-res-msg">Loading your account and quotas\u2026</p>' : '<p class="at-res-msg">Resource usage could not be loaded. Open Home and try again.</p>';
			return;
		}
		var rows = resData.res;
		var overCount = rows.filter(function (r) { var mx = num(r.max); return /\d/.test(r.max) && mx > 0 && num(r.used) > mx; }).length;
		var inUse = rows.filter(function (r) { return num(r.used) > 0; }).length;
		var zero = rows.length - inUse;
		var who = A.model().sections.some(function (s) { return s.groups.some(function (g) { return g.items.some(function (i) { return i.label === 'Servers'; }); }); }) ? 'localhost' : (A.bodyAttr('data-at-user') || 'account');
		sub.textContent = who + ', ' + rows.length + ' resources, ' + (overCount ? overCount + ' over a limit' : 'none over a limit');
		seg.innerHTML = [[false, 'In use', inUse], [true, 'All', rows.length]].map(function (x) {
			return '<button type="button" class="at-cpill" data-resall="' + x[0] + '" aria-pressed="' + (x[0] === resAll) + '">' + x[1] + '<b>' + x[2] + '</b></button>';
		}).join('');

		var html = '';
		if (resData.info.length) {
			html += '<section class="cat tone-indigo rs-cat"><div class="cat-h"><span class="cat-ic">' + icon('users') + '</span><h3>Account</h3><span class="cat-n">' + resData.info.length + '</span></div><dl class="rs-info">' +
				resData.info.map(function (r) {
					var v = r.v === '' ? '<span class="rs-none">Not set</span>' : (r.href ? '<a href="' + A.esc(r.href) + '">' + A.esc(r.v) + '</a>' : A.esc(r.v));
					return '<div><dt>' + A.esc(r.k) + '</dt><dd>' + v + '</dd></div>';
				}).join('') + '</dl></section>';
		}
		var used = {};
		RES_GROUPS.forEach(function (g) {
			var list = [];
			rows.forEach(function (r) {
				if (g.keys[r.key] !== undefined) { used[r.key] = true; list.push({ label: g.keys[r.key], r: r }); }
			});
			list = list.filter(function (x) { return resAll || num(x.r.used) > 0; });
			if (!list.length) { return; }
			html += '<section class="cat tone-' + g.tone + ' rs-cat" aria-label="' + A.esc(g.title) + '"><div class="cat-h"><span class="cat-ic">' + icon(g.icon) + '</span><h3>' + A.esc(g.title) + '</h3><span class="cat-n">' + list.length + '</span></div><ul class="rs-list">' +
				list.map(function (x) { return resRow(x.label, x.r.used, x.r.max); }).join('') + '</ul></section>';
		});
		var other = rows.filter(function (r) { return !used[r.key] && (resAll || num(r.used) > 0); });
		if (other.length) {
			html += '<section class="cat tone-slate rs-cat"><div class="cat-h"><span class="cat-ic">' + icon('grid') + '</span><h3>Other</h3><span class="cat-n">' + other.length + '</span></div><ul class="rs-list">' +
				other.map(function (r) { return resRow(r.key, r.used, r.max); }).join('') + '</ul></section>';
		}
		if (!resAll && zero > 0) {
			html += '<button type="button" class="rs-more" data-resall="true">' + zero + ' more resources are at zero. Show all</button>';
		}
		body.innerHTML = html;
	}

	function loadRes(cb) {
		if (A.isHome()) {
			resData = { info: parseInfo(doc), res: parseResource(doc) };
			if (!resData.res.length && !resData.info.length && homeCopy) { resData = homeCopy; }
			cb();
			return;
		}
		if (resCache && (Date.now() - resCache.t) < 60000) { resData = resCache.d; cb(); return; }
		var m = A.model();
		var href = (m.sections[0] && m.sections[0].href) || '/display.php?frm_action=show';
		resBusy = true; resData = null; cb();
		fetch(href, { credentials: 'same-origin', cache: 'no-store' }).then(function (r) {
			if (!r.ok) { throw new Error('http ' + r.status); }
			return r.text();
		}).then(function (t) {
			var d = new DOMParser().parseFromString(t, 'text/html');
			resData = { info: parseInfo(d), res: parseResource(d) };
			resCache = { t: Date.now(), d: resData };
			resBusy = false; cb();
		}).catch(function () { resBusy = false; resData = null; cb(); });
	}

	function openRes() {
		if (!res) { return; }
		A.closeAll();
		resOpener = doc.activeElement;
		res.hidden = false; resScrim.hidden = false;
		res.classList.add('on'); resScrim.classList.add('on');
		root.style.overflow = 'hidden';
		loadRes(renderRes);
		var x = $('.at-res-x', res);
		if (x) { win.setTimeout(function () { x.focus(); }, 20); }
	}
	function closeRes(quiet) {
		if (!res || res.hidden) { return; }
		res.hidden = true; resScrim.hidden = true;
		res.classList.remove('on'); resScrim.classList.remove('on');
		root.style.overflow = '';
		if (!quiet && resOpener && resOpener.focus && doc.contains(resOpener)) { try { resOpener.focus(); } catch (e) { /* gone */ } }
	}
	function resOpen() { return !!(res && !res.hidden); }

	/* ------------------------------------------------------------ Home */
	var homeCopy = null;         // {info, res} captured from the legacy Home before it is hidden
	var tools = [];              // [{id, title, tone, items: [{label, a}]}]
	var homeQ = '', homeCat = 'all';
	var info = [];
	var pinNavObs = null;

	function parseSections() {
		var out = [];
		var rootEl = $('.div_home_right');
		if (!rootEl) { return out; }
		$$('div.section', rootEl).forEach(function (s, i) {
			var t = $('.handle span', s);
			var title = A.clean(t ? t.textContent : '').replace(/[\u00b1]/g, '').trim();
			if (!title) { return; }
			var list = [];
			$$('.div_container', s).forEach(function (c) {
				var a = $('a', c);
				var lab = A.clean(($('.div_icons_text', c) || c).textContent);
				var descEl = $('.div_icons_desc', c);
				var desc = descEl ? A.clean(descEl.textContent) : '';
				var g = $('.div_icons_image', c);
				if (!a) {
					// Tiles that post a form instead of linking (Disable It / Enable It, CP Disable / CP Enable on a
					// client's Home, seen by the parent only). The legacy form stays in the page, hidden; the tile submits it.
					var f = $('form[name]', c);
					if (f && lab) { list.push({ label: lab, form: f.getAttribute('name'), glyph: g ? g.innerHTML : '', desc: desc }); }
					return;
				}
				if (!lab) { return; }
				list.push({ label: lab, a: a, glyph: g ? g.innerHTML : '', desc: desc });
			});
			if (list.length) { out.push({ id: s.id || ('sec' + i), title: title, tone: toneFor(title, out.length), items: list }); }
		});
		return sortCats(out);
	}

	function appLogoSrc(label, glyph) {
		var g = String(glyph || '');
		var m = g.match(/src="(\/theme\/img\/apps\/[a-z][a-z0-9-]{1,30}\/logo\.svg)"/);
		if (m) { return m[1]; }
		var id = APP_LOGO[String(label || '').toLowerCase()];
		return id ? '/theme/img/apps/' + id + '/logo.svg' : '';
	}
	function toolIcon(label, glyph) {
		var logo = appLogoSrc(label, glyph);
		if (logo) { return '<img class="kloxo-app-logo" src="' + logo + '" alt="">'; }
		var g = String(glyph || '');
		if (g.indexOf('kloxo-custom-fa') !== -1 || g.indexOf('kloxo-custom-img') !== -1) {
			return '<span class="tool-glyph tool-glyph-custom">' + glyph + '</span>';
		}
		if (win.AtlasIcons) {
			var s = win.AtlasIcons.svg(label, 'tool-svg');
			if (s) { return s; }
		}
		return glyph ? '<span class="tool-glyph">' + glyph + '</span>' : icon('grid', 'tool-svg tool-svg-fb');
	}

	function toolEl(it, q) {
		var hit;
		if (it.form) {
			hit = '<button type="button" class="tool" data-atform="' + A.esc(it.form) + '" title="' + A.esc(it.label) + '">' +
				'<span class="tool-ic">' + toolIcon(it.label, it.glyph) + '</span><span class="tool-l">' + hl(it.label, q) + '</span></button>';
		} else {
			var a = it.a.cloneNode(false);
			a.removeAttribute('style'); a.removeAttribute('id'); a.removeAttribute('onmouseover'); a.removeAttribute('onmouseout');
			a.className = 'tool';
			a.setAttribute('title', it.label);
			a.innerHTML = '<span class="tool-ic">' + toolIcon(it.label, it.glyph) + '</span><span class="tool-l">' + hl(it.label, q) + '</span>';
			hit = a.outerHTML;
		}
		return '<div class="tool-cell">' + hit + pinBtn(it) + '</div>';
	}

	function pinKeyFor(label) {
		var list = A.items(), i;
		for (i = 0; i < list.length; i++) {
			if (list[i].label === label) { return list[i].key; }
		}
		return '';
	}
	function pinHref(a) {
		var h = A.realHref(a);
		if (!h) { return ''; }
		try {
			var u = new URL(h, win.location.href);
			if (u.origin !== win.location.origin) { return ''; }
			return u.pathname + u.search + u.hash;
		} catch (e) { return ''; }
	}
	function appsSection(title) {
		return String(title || '').toLowerCase() === 'apps';
	}
	function assignPinKeys() {
		var home = [];
		tools.forEach(function (sec) {
			sec.items.forEach(function (it) {
				if (appsSection(sec.title)) {
					it.pinKey = '';
					return;
				}
				var menu = pinKeyFor(it.label);
				it.pinKey = menu || ('home|' + sec.title + '|' + it.label);
				if (!menu) {
					var href = it.a ? pinHref(it.a) : '';
					var form = it.form || '';
					var target = (it.a && it.a.getAttribute('target') === '_blank') ? '_blank' : '';
					if (href || form) {
						home.push({ key: it.pinKey, label: it.label, href: href, form: form, target: target });
					} else {
						it.pinKey = '';
					}
				}
			});
		});
		if (A.pins.registerHome) { A.pins.registerHome(home); }
		if (A.pins.dropApps) { A.pins.dropApps(); }
	}
	function toolDesc(label) {
		return TOOL_DESC[label] || '';
	}
	function careTool(label) {
		return !!CARE_TOOL[String(label).toLowerCase()];
	}
	function pinBtn(it) {
		if (it.pinKey === '') { return ''; }
		var key = it.pinKey || pinKeyFor(it.label);
		if (!key) { return ''; }
		var on = A.pins.has(key);
		return '<button type="button" class="tool-pin' + (on ? ' on' : '') + '" data-pin-tool="' + A.esc(key) + '" aria-pressed="' + (on ? 'true' : 'false') + '" aria-label="' + (on ? 'Unpin ' : 'Pin ') + A.esc(it.label) + '">' + icon('star') + '</button>';
	}
	function toolCard(it, q) {
		var care = careTool(it.label);
		var desc = it.desc || toolDesc(it.label);
		var inner = '<span class="tool-ic">' + toolIcon(it.label, it.glyph) + '</span><span class="tool-b"><span class="tool-l">' + hl(it.label, q) + '</span>' +
			(desc ? '<span class="tool-d">' + A.esc(desc) + '</span>' : '') + '</span>';
		var cls = 'tool' + (care ? ' tool-care' : '');
		var hit;
		if (it.form) {
			hit = '<button type="button" class="' + cls + '" data-atform="' + A.esc(it.form) + '" title="' + A.esc(it.label) + '">' + inner + '</button>';
		} else {
			var a = it.a.cloneNode(false);
			a.removeAttribute('style'); a.removeAttribute('id'); a.removeAttribute('onmouseover'); a.removeAttribute('onmouseout');
			a.className = cls;
			a.setAttribute('title', it.label);
			a.innerHTML = inner;
			hit = a.outerHTML;
		}
		return '<div class="tool-cell">' + hit + pinBtn(it) + '</div>';
	}
	function catHero(title, count, iconName, sub) {
		return '<div class="cat-hero"><span class="cat-ic">' + icon(iconName) + '</span><div class="cat-hero-t"><div class="cat-hero-row"><h3>' + A.esc(title) + '</h3><span class="cat-n">' + count + ' tools</span></div>' +
			(sub ? '<p class="cat-sub">' + A.esc(sub) + '</p>' : '') + '</div><p class="cat-care">A <b>red</b> icon means: use with care.</p><span class="cat-mark" aria-hidden="true">' + icon(iconName) + '</span></div>';
	}

	function pinChip(p) {
		var href = p.href || (p.a ? A.realHref(p.a) : '');
		var target = p.target === '_blank' || (p.a && p.a.getAttribute && p.a.getAttribute('target') === '_blank') ? '_blank' : '';
		var inner = '<span class="tool-ic">' + toolIcon(p.label, '') + '</span><span class="tool-l">' + A.esc(p.label) + '</span>';
		var hit = href ? '<a class="at-pinchip" href="' + A.esc(href) + '"' + (target ? ' target="_blank" rel="noopener noreferrer"' : '') + ' data-pinkey="' + A.esc(p.key) + '" title="' + A.esc(p.label) + '">' + inner + '</a>'
			: '<button type="button" class="at-pinchip" data-pinkey="' + A.esc(p.key) + '" title="' + A.esc(p.label) + '">' + inner + '</button>';
		return '<div class="at-pinchip-wrap">' + hit +
			'<button type="button" class="tool-pin on" data-pin-tool="' + A.esc(p.key) + '" aria-pressed="true" aria-label="Unpin ' + A.esc(p.label) + '">' + icon('star') + '</button></div>';
	}

	function pinNavBtn(dir, label) {
		return '<button type="button" class="at-pin-nav" data-pin-scroll="' + dir + '" hidden aria-label="' + label + '">' +
			icon(dir < 0 ? 'chev-l' : 'chev-r') + '</button>';
	}
	function syncPinNav() {
		var box = $('#at-pinned');
		if (!box) { return; }
		var list = $('.at-pinbar-list', box);
		var prev = $('[data-pin-scroll="-1"]', box);
		var next = $('[data-pin-scroll="1"]', box);
		if (!list || !prev || !next) { return; }
		var overflow = list.scrollWidth > list.clientWidth + 2;
		prev.hidden = !overflow;
		next.hidden = !overflow;
		prev.disabled = list.scrollLeft <= 1;
		next.disabled = list.scrollLeft + list.clientWidth >= list.scrollWidth - 1;
	}
	function bindPinNav(box) {
		var list = $('.at-pinbar-list', box);
		if (!list) { return; }
		$$('[data-pin-scroll]', box).forEach(function (b) {
			b.addEventListener('click', function () {
				var dir = parseInt(b.getAttribute('data-pin-scroll'), 10) || 0;
				list.scrollBy({ left: dir * Math.max(160, Math.round(list.clientWidth * 0.75)), behavior: 'smooth' });
			});
		});
		list.addEventListener('scroll', syncPinNav);
		if (pinNavObs) { pinNavObs.disconnect(); }
		if (win.ResizeObserver) {
			pinNavObs = new win.ResizeObserver(syncPinNav);
			pinNavObs.observe(list);
		}
		syncPinNav();
		win.requestAnimationFrame(syncPinNav);
	}
	function renderPinned() {
		var box = $('#at-pinned');
		if (!box) { return; }
		var list = A.pins.items();
		box.innerHTML = '<div class="at-pinbar"><div class="at-pinbar-h"><span class="at-pinbar-ic">' + icon('star') + '</span><h3 id="at-pin-h">Pinned</h3><span class="at-pinbar-n">' + list.length + '</span></div>' +
			(list.length ? pinNavBtn(-1, 'Show previous pinned items') + '<div class="at-pinbar-list">' + list.map(pinChip).join('') + '</div>' + pinNavBtn(1, 'Show next pinned items')
				: '<p class="muted at-pin-empty">Nothing pinned yet. Star an item on Home or in a dock menu.</p>') + '</div>';
		$$('button[data-pinkey]', box).forEach(function (b) {
			b.addEventListener('click', function () {
				var key = b.getAttribute('data-pinkey');
				var it = (A.pins.get && A.pins.get(key)) || A.byKey(key);
				if (it) { A.activate(it.a); }
			});
		});
		bindPinNav(box);
	}

	function renderTools() {
		var box = $('#at-sections');
		if (!box) { return; }
		var q = homeQ.trim().toLowerCase();
		var all = tools.reduce(function (n, s) { return n + s.items.length; }, 0);
		var cats = $('#at-cats');
		cats.hidden = !!q;
		cats.innerHTML = [['all', 'All tools', all, '']].concat(tools.map(function (s) { return [s.id, s.title, s.items.length, s.tone]; })).map(function (c) {
			return '<button type="button" class="at-cpill' + (c[3] ? ' tone-' + c[3] : '') + '" data-cat="' + A.esc(c[0]) + '" aria-pressed="' + (c[0] === homeCat) + '">' + (c[3] ? '<i></i>' : '') + A.esc(c[1]) + '<b>' + c[2] + '</b></button>';
		}).join('');
		var focus = !q && homeCat !== 'all';
		var html = tools.filter(function (s) { return q || homeCat === 'all' || s.id === homeCat; }).map(function (s) {
			var list = s.items.filter(function (it) { return !q || it.label.toLowerCase().indexOf(q) >= 0 || s.title.toLowerCase().indexOf(q) >= 0; });
			if (!list.length) { return ''; }
			var ci = CAT_ICON[s.title.toLowerCase()] || 'grid';
			if (focus) {
				var sub = CAT_SUB[s.title.toLowerCase()] || CAT_SUB.other;
				return '<section class="cat tone-' + s.tone + ' at-cat-focus" aria-label="' + A.esc(s.title) + '">' + catHero(s.title, list.length, ci, sub) +
					'<div class="tgrid">' + list.map(function (it) { return toolCard(it, q); }).join('') + '</div></section>';
			}
			return '<section class="cat tone-' + s.tone + '" aria-label="' + A.esc(s.title) + '"><div class="cat-h"><span class="cat-ic">' + icon(ci) + '</span><h3>' + A.esc(s.title) + '</h3><span class="cat-n">' + list.length + '</span></div><div class="tgrid">' +
				list.map(function (it) { return toolEl(it, q); }).join('') + '</div></section>';
		}).join('');
		box.innerHTML = html || '<div class="at-nomatch">No tools match \u201c' + A.esc(homeQ) + '\u201d.</div>';
	}

	function infoVal(keys) {
		for (var i = 0; i < keys.length; i++) {
			for (var j = 0; j < info.length; j++) {
				if (info[j].k.toLowerCase() === keys[i]) { return info[j]; }
			}
		}
		return null;
	}

	function stCell(ic, label, val, sub, extra) {
		return '<div class="st"><span class="st-ic">' + icon(ic) + '</span><div class="st-b"><dt>' + A.esc(label) + '</dt><dd>' + val + '</dd>' + (sub || '') + '</div>' + (extra || '') + '</div>';
	}
	function copyBtn(v, label) {
		return '<button type="button" class="at-ib st-copy" data-copy="' + A.esc(v) + '" aria-label="' + A.esc(label) + '" title="' + A.esc(label) + '">' + icon('copy') + '</button>';
	}

	/* The server dashboard (uptime, load, backup, live cards, the admin's pins)
	   belongs to the admin's own Home only. When the admin opens a client's (or a
	   domain's) Home the URL carries that object in frm_o_o: show that account's
	   tools and login info, not this server's numbers.
	   Switch To Another submits a GET form, and the browser writes the brackets
	   as %5B / %5D. Read the query the same way either way. A page whose URL
	   has no object path still names it in the hidden form fields. */
	function homeQuery(search) {
		var q = {};
		String(search || '').replace(/^\?/, '').split('&').forEach(function (part) {
			if (!part) { return; }
			var i = part.indexOf('=');
			try {
				q[decodeURIComponent(part.slice(0, i < 0 ? part.length : i))] = i < 0 ? '' : decodeURIComponent(part.slice(i + 1).replace(/\+/g, ' '));
			} catch (e) { /* malformed escape: ignore this pair */ }
		});
		return q;
	}
	function homeObjects(q) {
		var objs = {}, n = 0;
		for (var i = 0; i < 12; i++) {
			var cls = q['frm_o_o[' + i + '][class]'];
			if (cls === undefined) { break; }
			objs[i] = { 'class': cls, nname: q['frm_o_o[' + i + '][nname]'] || '' };
			n = i + 1;
		}
		return { objs: objs, n: n };
	}
	function homeObjectsFromDom() {
		var q = {}, scope = doc.querySelector('.td_top_align') || doc;
		var forms = scope.querySelectorAll('form');
		for (var f = 0; f < forms.length; f++) {
			var found = false;
			Array.prototype.forEach.call(forms[f].querySelectorAll('input[type="hidden"]'), function (inp) {
				var name = inp.name || '';
				if (/^frm_o_o\[\d+\]\[(class|nname)\]$/.test(name)) {
					q[name] = inp.value || '';
					found = true;
				}
			});
			if (found) { return homeObjects(q); }
		}
		return { objs: {}, n: 0 };
	}
	function ownHome() {
		var got = homeObjects(homeQuery(win.location.search || ''));
		if (!got.n) { got = homeObjectsFromDom(); }
		if (!got.n) { return true; }
		var user = A.bodyAttr('data-at-user');
		return got.n === 1 && got.objs[0] && got.objs[0]['class'] === 'client' && (!user || got.objs[0].nname === user);
	}
	function serverScope() { return A.isAdmin() && ownHome(); }

	var last = null;       // latest metrics sample
	function ringHtml(id, tone) {
		return '<span class="at-ring tone-' + tone + '" aria-hidden="true"><svg viewBox="0 0 36 36"><circle class="at-ring-bg" cx="18" cy="18" r="15.5"/><circle class="at-ring-fg" id="' + id + '-r" cx="18" cy="18" r="15.5" pathLength="100" stroke-dasharray="0 100"/></svg><b id="' + id + '-p">\u2026</b></span>';
	}
	function setRing(id, pct) {
		var r = $('#' + id + '-r'), p = $('#' + id + '-p');
		var n = pct == null || !isFinite(pct) ? null : Math.max(0, Math.min(100, pct));
		if (r) { r.setAttribute('stroke-dasharray', (n == null ? 0 : n).toFixed(1) + ' 100'); }
		if (p) { p.textContent = n == null ? '\u2026' : Math.round(n) + '%'; }
	}
	function loadWord(load, cores) {
		if (load == null || !cores) { return ''; }
		var r = load / cores;
		if (r < 0.7) { return 'Low load'; }
		if (r < 1.2) { return 'Normal'; }
		return 'High load';
	}
	function useWord(pct) {
		if (pct == null) { return ''; }
		if (pct >= 90) { return 'Almost full'; }
		if (pct >= 70) { return 'Getting full'; }
		return 'Normal';
	}

	function renderStatus() {
		var box = $('#at-hello');
		if (!box) { return; }
		var m = last;
		var up = $('#up-v'), since = $('#up-s');
		if (up) { up.textContent = m && m.uptime != null ? fmtUptime(m.uptime) : '\u2026'; }
		if (since) {
			since.textContent = m && m.boot ? 'Since ' + new Date(m.boot * 1000).getDate() + ' ' + MONTHS[new Date(m.boot * 1000).getMonth()].slice(0, 3) : '';
		}
		var bk = m && m.backup;
		var bv = $('#bk-v'), bs = $('#bk-s');
		if (bv) { bv.textContent = m ? (bk ? fmtWhen(new Date(bk.ts * 1000)) : 'None yet') : '\u2026'; }
		if (bs) {
			if (bk) { bs.textContent = 'Most recent'; }
			else {
				var bkLink = null;
				A.items().forEach(function (it) { if (!bkLink && it.label === 'Backup / Restore') { bkLink = it; } });
				bs.innerHTML = bkLink ? '<a href="' + A.esc(A.realHref(bkLink.a) || '#') + '">Schedule backup</a>' : 'No backup found';
			}
		}
		paintHelloHealth();
	}
	function paintHelloHealth() {
		var pill = $('#at-hello-ok');
		if (!pill) { return; }
		var chip = A.health();
		var level = chip && chip.getAttribute('data-level') ? chip.getAttribute('data-level') : 'ok';
		var text = chip && $('.at-hchip-t', chip) ? $('.at-hchip-t', chip).textContent : 'All systems normal';
		if (!last) { text = 'Checking\u2026'; level = 'ok'; }
		pill.setAttribute('data-level', level);
		var t = $('span', pill);
		if (t) { t.textContent = text || 'All systems normal'; }
	}

	/* ------------------------------------------------------------ live metrics */
	var hist = { cpu: [], mem: [], rx: [], tx: [] };
	var prev = null, pollTimer = null, failures = 0, polling = false;

	function loadHist() {
		try {
			var h = JSON.parse(win.sessionStorage.getItem(HIST_KEY));
			if (h && Array.isArray(h.cpu)) { hist = h; }
		} catch (e) { /* none yet */ }
	}
	function saveHist() {
		try { win.sessionStorage.setItem(HIST_KEY, JSON.stringify(hist)); } catch (e) { /* storage unavailable */ }
	}
	function push(a, v) { a.push(v); while (a.length > HIST_MAX) { a.shift(); } }

	function sparkPath(arr, lo, hi) {
		if (!arr.length) { return ''; }
		var n = arr.length;
		return arr.map(function (v, i) {
			var x = n === 1 ? 0 : i * 200 / (n - 1);
			var y = 46 - (Math.min(hi, Math.max(lo, v)) - lo) / (hi - lo) * 38;
			return (i ? 'L' : 'M') + x.toFixed(1) + ' ' + y.toFixed(1);
		}).join('');
	}
	function range(arr, floor, ceil, minSpan, padPct) {
		var mn = Math.min.apply(null, arr), mx = Math.max.apply(null, arr);
		var lo = Math.max(floor, mn - (mx - mn) * padPct);
		var hi = Math.min(ceil, mx + (mx - mn) * padPct);
		if (hi - lo < minSpan) { hi = lo + minSpan; }
		return [lo, hi];
	}
	function sparkSvg(id, two) {
		return '<svg class="sp" viewBox="0 0 200 52" preserveAspectRatio="none" aria-hidden="true"><path id="' + id + '-a" fill="var(--accent)" fill-opacity=".1"/><path id="' + id + '-l" fill="none" stroke="var(--accent)" stroke-width="2" vector-effect="non-scaling-stroke" stroke-linejoin="round"/>' +
			(two ? '<path id="' + id + '-l2" fill="none" stroke="var(--muted)" stroke-width="1.5" stroke-opacity=".7" vector-effect="non-scaling-stroke" stroke-linejoin="round"/>' : '') + '</svg>';
	}

	function buildMetrics() {
		var box = $('#at-hello');
		if (!box) { return; }
		box.innerHTML =
			'<span class="at-hello-ok" id="at-hello-ok" data-level="ok"><i></i><span>Checking\u2026</span></span>' +
			'<div class="at-hm at-hm-cpu">' + ringHtml('cpu', 'cpu') + '<div class="at-hm-b"><p class="lbl">CPU</p><p class="stt" id="cpu-s">\u2026</p><p class="sub" id="cpu-x"></p></div></div>' +
			'<div class="at-hm at-hm-mem">' + ringHtml('mem', 'mem') + '<div class="at-hm-b"><p class="lbl">Memory</p><p class="stt" id="mem-s">\u2026</p><p class="sub" id="mem-v">\u2026</p></div></div>' +
			'<div class="at-hm at-hm-disk">' + ringHtml('dsk', 'disk') + '<div class="at-hm-b"><p class="lbl">Disk</p><p class="stt" id="dsk-s">\u2026</p><p class="sub" id="dsk-v">\u2026</p></div></div>' +
			'<div class="at-hm at-hm-net"><p class="lbl">Network</p>' + sparkSvg('net', true) + '<p class="stt" id="net-v">\u2026</p></div>' +
			'<div class="at-hm at-hm-up"><p class="lbl">Uptime</p><p class="stt" id="up-v">\u2026</p><p class="sub" id="up-s"></p></div>' +
			'<div class="at-hm at-hm-bk"><p class="lbl">Last backup</p><p class="stt" id="bk-v">\u2026</p><p class="sub" id="bk-s"></p></div>';
		paintMetrics();
		renderStatus();
	}

	function setSpark(id, arr, lo, hi) {
		var a = $('#' + id + '-a'), l = $('#' + id + '-l');
		if (!a || !l) { return; }
		if (!arr.length) { l.setAttribute('d', ''); a.setAttribute('d', ''); return; }
		var d = sparkPath(arr, lo, hi);
		l.setAttribute('d', d);
		var lastX = arr.length === 1 ? 0 : 200;
		a.setAttribute('d', d + ' L' + lastX + ' 52 L0 52 Z');
	}

	function paintMetrics() {
		var m = last;
		if (!$('#cpu-s')) { return; }
		var lastOf = function (a) { return a.length ? a[a.length - 1] : null; };
		var cpu = lastOf(hist.cpu);
		setRing('cpu', cpu);
		$('#cpu-s').textContent = m && m.load ? loadWord(m.load[0], m.cores) || 'CPU' : '\u2026';
		$('#cpu-x').textContent = m && m.load ? 'Load ' + m.load[0].toFixed(2) : '';

		var memp = lastOf(hist.mem);
		if (m && m.mem && m.mem.total > 0) {
			var used = m.mem.total - m.mem.avail;
			var mp = memp != null ? memp : used / m.mem.total * 100;
			setRing('mem', mp);
			$('#mem-s').textContent = useWord(mp);
			$('#mem-v').textContent = fmtBytes(used, used / 1073741824 >= 1 ? 1 : 0) + ' ' + unitFor(used) + ' of ' + fmtBytes(m.mem.total, 1) + ' ' + unitFor(m.mem.total);
		} else { setRing('mem', null); $('#mem-s').textContent = 'n/a'; $('#mem-v').textContent = ''; }

		if (m && m.disk && m.disk.total > 0) {
			var du = m.disk.total - m.disk.free;
			var pct = du / m.disk.total * 100;
			setRing('dsk', pct);
			$('#dsk-s').textContent = useWord(pct);
			$('#dsk-s').classList.toggle('warn', pct >= 70);
			$('#dsk-v').textContent = fmtBytes(du, 1) + ' of ' + fmtBytes(m.disk.total, 0) + ' ' + unitFor(m.disk.total);
		} else { setRing('dsk', null); $('#dsk-s').textContent = 'n/a'; $('#dsk-v').textContent = ''; }

		var rx = lastOf(hist.rx), tx = lastOf(hist.tx);
		$('#net-v').textContent = rx != null ? fmtRate(rx) + ' in \u00b7 ' + fmtRate(tx) + ' out' : '\u2026';
		var mxr = Math.max.apply(null, hist.rx.concat(hist.tx).concat([1024]));
		setSpark('net', hist.rx, 0, mxr * 1.25);
		var l2 = $('#net-l2');
		if (l2) { l2.setAttribute('d', sparkPath(hist.tx, 0, mxr * 1.25)); }
	}

	function paintHealth() {
		var chip = A.health();
		if (!chip || !last) { return; }
		var msgs = [];
		var level = 'ok';
		if (last.disk) {
			var p = (last.disk.total - last.disk.free) / last.disk.total * 100;
			if (p >= 95) { msgs.push('Disk ' + p.toFixed(0) + '% full'); level = 'bad'; } else if (p >= 90) { msgs.push('Disk ' + p.toFixed(0) + '% full'); level = 'warn'; }
		}
		if (last.mem && last.mem.total > 0) {
			var mp = (last.mem.total - last.mem.avail) / last.mem.total * 100;
			if (mp >= 95) { msgs.push('Memory ' + mp.toFixed(0) + '% used'); level = 'bad'; } else if (mp >= 90 && level === 'ok') { msgs.push('Memory ' + mp.toFixed(0) + '% used'); level = 'warn'; }
		}
		if (last.load && last.cores && last.load[0] / last.cores > 1.5) {
			msgs.push('High load'); if (level === 'ok') { level = 'warn'; }
		}
		chip.hidden = false;
		chip.setAttribute('data-level', level);
		var status = msgs.length ? msgs.join(', ') : 'All systems normal';
		$('.at-hchip-t', chip).textContent = status;
		chip.title = status;
		chip.setAttribute('aria-label', status);
		paintHelloHealth();
	}

	function ingest(m) {
		if (prev && prev.cpu && m.cpu && m.ts > prev.ts) {
			var dt = m.cpu.total - prev.cpu.total, db = m.cpu.busy - prev.cpu.busy;
			if (dt > 0) { push(hist.cpu, Math.max(0, Math.min(100, db / dt * 100))); }
		}
		if (prev && prev.net && m.net && m.ts > prev.ts) {
			var s = m.ts - prev.ts;
			push(hist.rx, Math.max(0, (m.net.rx - prev.net.rx) / s));
			push(hist.tx, Math.max(0, (m.net.tx - prev.net.tx) / s));
		}
		if (m.mem && m.mem.total > 0) { push(hist.mem, (m.mem.total - m.mem.avail) / m.mem.total * 100); }
		prev = m;
		last = m;
		saveHist();
	}

	function fetchMetrics() {
		return fetch(METRICS_URL, { credentials: 'same-origin', cache: 'no-store' }).then(function (r) {
			if (!r.ok) { throw new Error('http ' + r.status); }
			return r.json();
		});
	}

	function tick() {
		if (doc.hidden) { return; }
		fetchMetrics().then(function (m) {
			failures = 0;
			ingest(m);
			paintHealth();
			if (A.isHome()) { renderStatus(); paintMetrics(); }
		}).catch(function () {
			failures++;
			if (failures >= 3) { stopPolling(); }
		});
	}
	function startPolling() {
		if (polling) { return; }
		polling = true;
		tick();
		win.setTimeout(tick, 900);
		pollTimer = win.setInterval(tick, 3000);
		doc.addEventListener('visibilitychange', function () { if (!doc.hidden && polling) { tick(); } });
	}
	function stopPolling() {
		polling = false;
		if (pollTimer) { win.clearInterval(pollTimer); pollTimer = null; }
	}

	/* ------------------------------------------------------------ Home build */
	function copyToClipboard(v) {
		var ok = function () { A.toast(v + ' copied', 'success'); };
		var fail = function () { A.toast('Select the address and copy it', 'info'); };
		try { win.navigator.clipboard.writeText(v).then(ok, fail); } catch (e) { fail(); }
	}

	function buildHome() {
		var table = $('table.div_home_page');
		if (!table) { return; }
		tools = parseSections();
		info = parseInfo(doc);
		homeCopy = { info: info, res: parseResource(doc) };
		if (!tools.length) { return; }
		assignPinKeys();

		var admin = serverScope();
		var own = ownHome();
		var wrap = A.el('div', 'at-home at-dash');
		wrap.innerHTML =
			(admin ? '<section id="at-hello" class="at-hello" aria-label="Server overview"></section>' : '') +
			(own ? '<section id="at-pinned" class="at-mt4" aria-labelledby="at-pin-h"></section>' : '') +
			'<section class="at-tools-sec" aria-label="Tools">' +
			// Client / domain Home: just the category chips and the tools (no filter box).
			(admin ? '<div class="at-tools-bar"><div class="at-tools-head">' +
				'<div class="at-cats-wrap"><div id="at-cats" class="at-cats" role="group" aria-label="Filter tools by category"></div></div>' +
				'<div class="at-filter"><span class="at-filter-ic">' + icon('search') + '</span><input id="at-q" type="search" autocomplete="off" aria-label="Filter tools" placeholder="Filter tools, for example \u201cfirewall\u201d"></div></div></div>'
				: '<div class="at-cats-wrap"><div id="at-cats" class="at-cats" role="group" aria-label="Filter tools by category"></div></div>') +
			'<div id="at-sections" class="at-sections"></div></section>';
		table.parentNode.insertBefore(wrap, table);

		buildMetrics();
		renderPinned();
		renderTools();

		var qBox = $('#at-q');
		if (qBox) { qBox.addEventListener('input', function (e) { homeQ = e.target.value; renderTools(); }); }
		$('#at-cats').addEventListener('click', function (e) {
			var b = e.target.closest ? e.target.closest('[data-cat]') : null;
			if (!b) { return; }
			homeCat = b.getAttribute('data-cat');
			renderTools();
		});
		wrap.addEventListener('click', function (e) {
			var pin = e.target.closest ? e.target.closest('[data-pin-tool]') : null;
			if (pin) {
				e.preventDefault();
				e.stopPropagation();
				A.pins.toggle(pin.getAttribute('data-pin-tool'));
				return;
			}
			var fb = e.target.closest ? e.target.closest('[data-atform]') : null;
			if (fb) {
				var fm = doc.forms[fb.getAttribute('data-atform')];
				var fl = A.clean(fb.textContent);
				if (fm && (!/disable/i.test(fl) || win.confirm(fl + '?'))) {
					// Login As opens the client's real dashboard in its own tab (own cookie set; the admin session stays).
					if (/dologin/.test(fb.getAttribute('data-atform'))) { fm.target = '_blank'; }
					fm.submit();
				}
				return;
			}
			var c = e.target.closest ? e.target.closest('[data-copy]') : null;
			if (c) { copyToClipboard(c.getAttribute('data-copy')); }
		});
		A.pins.onChange(function () { renderPinned(); renderTools(); });
		win.addEventListener('resize', syncPinNav);
		if (!serverScope()) {
			root.classList.add('at-home-nav');
			// On the dashboard itself the Home tab is the current one, even when the server's
			// URL comparison (bare /display.php?frm_action=show) did not mark it.
			if (!$('.div_tab_block .verb3')) {
				$$('.div_tab_block .verb', doc).some(function (v) {
					var a = v.querySelector('a');
					var h = a ? (a.getAttribute('href') || '') : '';
					if (/frm_action=show(&|$)/.test(h) && !/frm_o_cname=|frm_subaction=/.test(h)) { v.className = 'verb3'; return true; }
					return false;
				});
			}
		}
		root.classList.add('at-home-on');
	}

	function init(api) {
		if (inited) { return; }
		inited = true;
		A = api;
		loadHist();
		buildRes();
		try { buildHome(); } catch (err) {
			root.classList.remove('at-home-on');
			var w = $('.at-home');
			if (w && w.parentNode) { w.parentNode.removeChild(w); }
			if (win.console && win.console.error) { win.console.error('Atlas home failed, legacy home kept', err); }
		}
		root.classList.add('at-home-done');
		if (serverScope()) { startPolling(); }
	}

	win.AtlasHome = { init: init, openRes: openRes, closeRes: closeRes, resOpen: resOpen, renderPinned: renderPinned };
})(window, document);
