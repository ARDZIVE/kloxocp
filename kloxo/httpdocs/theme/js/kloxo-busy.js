/*
 * Busy modal: one centred card with a CSS two-ring comet spinner, pulsing core and an
 * indeterminate bar along the card's bottom edge (no image, no
 * per-skin CSS: the style is injected here so every page, skin and the sign-in page
 * share it) while the panel is working on a request. Included on every panel page
 * (HtmlLib::print_include_jscript).
 *
 * KloxoBusy.show(text) / KloxoBusy.hide()
 *
 * Every in-panel navigation can show it: link click, form submit, a script
 * that sets location or calls form.submit(). Quick pages wait DELAY (300ms)
 * so they never flash. Heavy work (Switch Program, Backup/Restore, Services
 * icons, Fail2Ban, Multiple PHP, fixweb/dns/mail, …) shows the modal
 * immediately. Once shown it stays until the destination page has finished
 * its main content (or DOMContentLoaded), with a MAX_WAIT failsafe. Long
 * actions rotate the wait text.
 *
 * The busy state is kept in sessionStorage so a streamed response or
 * redirect stub does not drop the modal. A destination with frm_smessage /
 * frm_emessage (toast) clears it: the action is finished.
 *
 * A page that is still loading 600 ms after it started (typed URL, reload,
 * back/forward, slow streamed response) shows it as "Loading page..." until
 * DOMContentLoaded, even without a preceding click.
 *
 * Not shown for downloads, mailto:, target=_blank, file uploads, or
 * data-kloxo-nobusy. Service icons use fetch then follow the redirect.
 */
(function (win, doc) {
	'use strict';

	if (win.KloxoBusy) {
		return;
	}

	var KEY = 'kloxo-busy';
	var SUPPRESS_KEY = 'kloxo-busy-suppress';
	// Flag must outlive long Switch Program / apt / sync work (was 8s → spinner vanished).
	var MAX_AGE = 3 * 60 * 1000;
	// Absolute failsafe for a hung request; hide so the UI is not stuck forever.
	var MAX_WAIT = 3 * 60 * 1000;
	// Restore can take many minutes. Schedule Backup returns at once.
	var LONG_WAIT = 90 * 60 * 1000;
	var DEFAULT_TEXT = 'Please wait...';
	// Quick pages: short delay so light navigations never flash the modal.
	// Heavy actions use delay 0 (see isHeavy / heavyText).
	var DELAY = 300;
	// Fresh page load (no click): show the modal only if the page is still streaming after this.
	var LOAD_DELAY = 600;
	var LOAD_TEXT = 'Loading page...';
	var ROTATE_MS = 4000;
	var WAIT_TEXTS = [
		'Please wait...',
		'Still working...',
		'This may take a little longer...',
		'Working on the server...',
		'Hang on — almost ready...',
		'Please keep this window open...'
	];

	var overlay = null;
	var label = null;
	var suppressUntil = 0;
	var pending = null;
	var maxWaitTimer = null;
	var rotateTimer = null;
	var rotateIndex = 0;
	var rotateBase = DEFAULT_TEXT;
	var settled = false;
	var navToken = 0;
	// Start of the current navigation and how long the failsafe may keep the modal up.
	var navStart = Date.now();
	var navLimit = MAX_WAIT;
	var longNav = false;
	var jobWatch = false;
	var jobTimer = null;
	var jobAccount = '';
	var WATCH_KEY = 'kloxo-backup-watch';

	function store() {
		try {
			return win.sessionStorage;
		} catch (e) {
			return null;
		}
	}

	function isLongText(text) {
		return /(?:^|\s)(?:Restoring|Running backup|Reading backup)\b/i.test(String(text || ''));
	}

	function isLongSrc(src) {
		return /(?:frm_subaction|frm_action|sa)=(restore(?:_confirm(?:_confirm)?)?)/i.test(String(src || ''))
			|| /restore_confirm/i.test(String(src || ''));
	}

	function flagAgeLimit(f) {
		return (f && (f.long || isLongText(f.text))) ? LONG_WAIT : MAX_AGE;
	}

	function flagSet(text, shown) {
		var s = store();
		if (s) {
			try {
				s.setItem(KEY, JSON.stringify({
					t: Date.now(),
					text: text,
					shown: !!shown,
					long: isLongText(text) || longNav
				}));
			} catch (e) {
				// storage full or disabled
			}
		}
	}

	function flagTouch(text, shown) {
		var s = store();
		if (!s) {
			return;
		}
		try {
			var f = flagGet();
			var msg = text || (f && f.text) || DEFAULT_TEXT;
			var isShown = (typeof shown === 'boolean') ? shown : !!(f && f.shown);
			s.setItem(KEY, JSON.stringify({
				t: Date.now(),
				text: msg,
				shown: isShown,
				long: !!(f && f.long) || isLongText(msg) || longNav
			}));
		} catch (e) {
			// ignore
		}
	}

	function flagGet() {
		var s = store();
		if (!s) {
			return null;
		}
		try {
			var raw = s.getItem(KEY);
			var f = raw ? JSON.parse(raw) : null;
			if (f && typeof f.t === 'number' && Date.now() - f.t < flagAgeLimit(f)) {
				return f;
			}
			if (raw) {
				s.removeItem(KEY);
			}
		} catch (e) {
			// unreadable flag
		}
		return null;
	}

	function flagClear() {
		var s = store();
		if (s) {
			try {
				s.removeItem(KEY);
			} catch (e) {
				// ignore
			}
		}
	}

	/** Frame refresh after Add Domain sets this so reloads do not re-arm Please wait... */
	function isSuppressed() {
		var s = store();
		if (!s) {
			return false;
		}
		try {
			var until = parseInt(s.getItem(SUPPRESS_KEY) || '0', 10);
			if (until > Date.now()) {
				return true;
			}
			if (until) {
				s.removeItem(SUPPRESS_KEY);
			}
		} catch (e) {
			// ignore
		}
		return false;
	}

	/** User clicks/submits must always show busy; suppress is only for auto frame reloads. */
	function clearSuppress() {
		var s = store();
		if (!s) {
			return;
		}
		try {
			s.removeItem(SUPPRESS_KEY);
		} catch (e) {
			// ignore
		}
		suppressUntil = 0;
	}

	function refreshTarget() {
		var metas = doc.getElementsByTagName('meta');
		for (var i = 0; i < metas.length; i++) {
			var he = (metas[i].getAttribute('http-equiv') || '').toLowerCase();
			var c = metas[i].getAttribute('content') || '';
			if (he === 'refresh' && /^\s*[01]?\s*(?:;|$)/.test(c) && /url\s*=/i.test(c)) {
				var m = /url\s*=\s*([^;\s]+)/i.exec(c);
				if (m && m[1]) {
					return m[1].replace(/&amp;/g, '&').replace(/^['"]|['"]$/g, '');
				}
			}
		}
		var body = doc.body;
		if (body && body.getAttribute) {
			var d = body.getAttribute('data-kloxo-redirect');
			if (d) {
				return d;
			}
		}
		return '';
	}

	function isImmediateRefresh() {
		return refreshTarget() !== '';
	}

	/** Destination pages with a Status toast are already finished work. */
	function hasToastQuery() {
		try {
			var q = win.location.search || '';
			return /[?&]frm_smessage=/.test(q) || /[?&]frm_emessage=/.test(q);
		} catch (e) {
			return false;
		}
	}

	/**
	 * Meta-refresh / Continue stubs: keep busy across the hop so the spinner
	 * does not vanish between "action done on server" and the next page.
	 */
	function followRedirectStub() {
		var u = refreshTarget();
		if (!u) {
			return false;
		}
		settled = false;
		flagTouch(DEFAULT_TEXT, true);
		cancelPending();
		cancelMaxWait();
		cancelRotate();
		try {
			if (win.parent && win.parent !== win && win.parent.frames && win.parent.frames.mainframe) {
				win.parent.frames.mainframe.location.replace(u);
			} else {
				win.location.replace(u);
			}
		} catch (e) {
			try {
				win.location.replace(u);
			} catch (e2) {
				win.location.href = u;
			}
		}
		return true;
	}

	function build() {
		if (overlay && overlay.parentNode) {
			return;
		}
		var host = doc.body || doc.documentElement;
		if (!host) {
			return;
		}
		if (!doc.getElementById('kloxo-busy-style')) {
			var css = doc.createElement('style');
			css.id = 'kloxo-busy-style';
			css.type = 'text/css';
			css.appendChild(doc.createTextNode(
				'#kloxo-busy{display:none !important;position:fixed !important;left:0;top:0;right:0;bottom:0;z-index:2147483646 !important;align-items:center;justify-content:center;padding:16px;box-sizing:border-box;background:rgba(10,14,28,.40) !important;-webkit-backdrop-filter:blur(6px) saturate(1.15);backdrop-filter:blur(6px) saturate(1.15);animation:kb-fade .18s ease-out both}' +
				'#kloxo-busy.on{display:flex !important}' +
				'#kloxo-busy .kb-box{position:relative;display:flex;flex-direction:column;align-items:center;gap:18px;width:min(300px,100%);box-sizing:border-box;overflow:hidden;padding:30px 28px 28px;border:1px solid var(--line,rgba(13,22,38,.08));border-radius:20px;text-align:center;color:var(--ink,#0d1626);background:var(--kb-card,rgba(255,255,255,.97));-webkit-backdrop-filter:blur(20px);backdrop-filter:blur(20px);font:500 14px/1.4 var(--font,ui-sans-serif,system-ui,-apple-system,\'Segoe UI\',Roboto,\'Helvetica Neue\',Arial,sans-serif);letter-spacing:-.005em;box-shadow:0 1px 0 rgba(255,255,255,.4) inset,0 0 0 1px rgba(15,23,42,.04),0 40px 80px -24px rgba(10,14,28,.6),0 14px 28px -14px rgba(10,14,28,.3);animation:kb-pop .3s cubic-bezier(.16,1,.3,1) both}' +
				'#kloxo-busy .kb-box *{box-sizing:border-box}' +
				'#kloxo-busy .kb-spin{position:relative;flex:none;width:64px;height:64px}' +
				'#kloxo-busy .kb-spin:before{content:\'\';position:absolute;inset:0;border-radius:50%;border:5px solid color-mix(in srgb,var(--kb-a,#5b5f97) 13%,transparent)}' +
				'#kloxo-busy .kb-spin i{position:absolute;border-radius:50%;display:block;-webkit-mask:radial-gradient(farthest-side,transparent calc(100% - 5px),#000 calc(100% - 4px));mask:radial-gradient(farthest-side,transparent calc(100% - 5px),#000 calc(100% - 4px))}' +
				'#kloxo-busy .kb-spin i:nth-child(1){inset:0;background:conic-gradient(from 0deg,transparent 0,var(--kb-a,#5b5f97) 100%);animation:kb-spin 1s cubic-bezier(.5,.15,.5,.85) infinite}' +
				'#kloxo-busy .kb-spin i:nth-child(1):after{content:\'\';position:absolute;left:50%;top:0;width:5px;height:5px;margin-left:-2.5px;border-radius:50%;background:var(--kb-a,#5b5f97)}' +
				'#kloxo-busy .kb-spin i:nth-child(2){inset:12px;-webkit-mask:radial-gradient(farthest-side,transparent calc(100% - 3px),#000 calc(100% - 2px));mask:radial-gradient(farthest-side,transparent calc(100% - 3px),#000 calc(100% - 2px));background:conic-gradient(from 0deg,transparent 0,var(--kb-b,#3a4bff) 100%);opacity:.75;animation:kb-spin-r 1.5s linear infinite}' +
				'#kloxo-busy .kb-spin b{position:absolute;left:50%;top:50%;width:10px;height:10px;margin:-5px 0 0 -5px;border-radius:50%;background:radial-gradient(circle at 35% 30%,color-mix(in srgb,var(--kb-b,#3a4bff) 55%,#fff),var(--kb-a,#5b5f97) 75%);animation:kb-core 1.4s ease-in-out infinite}' +
				'#kloxo-busy .kb-label{color:var(--ink,#0d1626);font-weight:600;font-size:14px;line-height:1.4;min-height:20px;margin:0;padding:0;background:none;border:0}' +
				'#kloxo-busy .kb-bar{position:absolute;left:0;right:0;bottom:0;height:3px;overflow:hidden;background:color-mix(in srgb,var(--kb-a,#5b5f97) 12%,transparent)}' +
				'#kloxo-busy .kb-bar:before{content:\'\';position:absolute;top:0;bottom:0;left:0;width:38%;border-radius:3px;background:linear-gradient(90deg,transparent,var(--kb-a,#5b5f97),var(--kb-b,#3a4bff),transparent);animation:kb-slide 1.35s cubic-bezier(.45,0,.55,1) infinite}' +
				'@keyframes kb-spin{to{transform:rotate(360deg)}}' +
				'@keyframes kb-spin-r{to{transform:rotate(-360deg)}}' +
				'@keyframes kb-fade{from{opacity:0}to{opacity:1}}' +
				'@keyframes kb-pop{from{opacity:0;transform:translateY(12px) scale(.95)}to{opacity:1;transform:none}}' +
				'@keyframes kb-core{0%,100%{transform:scale(.7);opacity:.75}50%{transform:scale(1.05);opacity:1}}' +
				'@keyframes kb-slide{from{transform:translateX(-100%)}to{transform:translateX(265%)}}' +
				'@media (prefers-reduced-motion:reduce){#kloxo-busy,#kloxo-busy .kb-box{animation:none}#kloxo-busy .kb-spin i:nth-child(1){animation-duration:2.4s}#kloxo-busy .kb-spin i:nth-child(2),#kloxo-busy .kb-spin b,#kloxo-busy .kb-bar:before{animation:none}#kloxo-busy .kb-bar:before{width:100%;opacity:.5}}'
			));
			(doc.head || doc.getElementsByTagName('head')[0] || host).appendChild(css);
		}

		overlay = doc.getElementById('kloxo-busy');
		if (!overlay) {
			overlay = doc.createElement('div');
			overlay.id = 'kloxo-busy';
			overlay.setAttribute('role', 'alertdialog');
			overlay.setAttribute('aria-busy', 'true');
			overlay.setAttribute('aria-live', 'assertive');
			var box = doc.createElement('div');
			box.className = 'kb-box';
			var spin = doc.createElement('div');
			spin.className = 'kb-spin';
			spin.appendChild(doc.createElement('i'));
			spin.appendChild(doc.createElement('i'));
			spin.appendChild(doc.createElement('b'));
			box.appendChild(spin);
			label = doc.createElement('div');
			label.className = 'kb-label';
			box.appendChild(label);
			var bar = doc.createElement('div');
			bar.className = 'kb-bar';
			box.appendChild(bar);
			overlay.appendChild(box);
			host.appendChild(overlay);
		} else if (!label) {
			label = overlay.querySelector('.kb-label');
		}
	}

	function cancelPending() {
		if (pending !== null) {
			win.clearTimeout(pending);
			pending = null;
		}
	}

	function cancelMaxWait() {
		if (maxWaitTimer !== null) {
			win.clearTimeout(maxWaitTimer);
			maxWaitTimer = null;
		}
	}

	function cancelRotate() {
		if (rotateTimer !== null) {
			win.clearInterval(rotateTimer);
			rotateTimer = null;
		}
	}

	function setLabel(text) {
		if (label) {
			label.textContent = text || DEFAULT_TEXT;
		}
	}

	function startRotate(baseText) {
		cancelRotate();
		rotateBase = baseText || DEFAULT_TEXT;
		rotateIndex = 0;
		setLabel((longNav || jobWatch) ? longLabel(rotateBase) : rotateBase);
		rotateTimer = win.setInterval(function () {
			if (settled || !overlayOn()) {
				cancelRotate();
				return;
			}
			rotateIndex += 1;
			// Restore / backup keep the real action text plus elapsed time so a
			// refresh or a long wait still says the job is running.
			if (longNav || jobWatch) {
				setLabel(longLabel(rotateBase));
				flagTouch(rotateBase, true);
				return;
			}
			// Keep a custom action text for the first tick, then cycle formulations.
			if (rotateIndex === 1 && rotateBase !== DEFAULT_TEXT
				&& WAIT_TEXTS.indexOf(rotateBase) === -1) {
				setLabel(WAIT_TEXTS[1]);
				flagTouch(WAIT_TEXTS[1], true);
				return;
			}
			var idx = rotateIndex % WAIT_TEXTS.length;
			var msg = WAIT_TEXTS[idx];
			setLabel(msg);
			flagTouch(msg, true);
		}, ROTATE_MS);
	}

	function armMaxWait() {
		cancelMaxWait();
		var token = navToken;
		maxWaitTimer = win.setTimeout(function () {
			maxWaitTimer = null;
			if (token !== navToken || settled) {
				return;
			}
			clearBusyNow();
		}, navLimit);
	}

	function overlayOn() {
		return !!overlay && (overlay.className === 'on' || overlay.style.display === 'flex');
	}

	/**
	 * User click/submit: always arm busy. Domain Home / frame-refresh may set
	 * kloxo-busy-suppress so auto reloads do not flash Please wait — that must
	 * never block a deliberate Start/Stop/Update (it left settled=true and the
	 * modal never appeared).
	 */
	function beginNavigation(text, shown, src) {
		clearSuppress();
		settled = false;
		navToken += 1;
		navStart = Date.now();
		longNav = isLongText(text) || isLongSrc(src);
		navLimit = longNav ? LONG_WAIT : MAX_WAIT;
		flagSet(text || DEFAULT_TEXT, !!shown);
		if (longNav) {
			armJobWatch();
		}
	}

	function longLabel(base) {
		var started = navStart;
		try {
			var w = watchGet();
			if (w && w.started) {
				started = w.started;
			}
		} catch (e) {
			// ignore
		}
		var sec = Math.max(0, Math.round((Date.now() - started) / 1000));
		var min = Math.floor(sec / 60);
		var elapsed = min > 0 ? (min + ' min ' + (sec % 60) + ' s') : (sec + ' s');
		return (base || DEFAULT_TEXT) + ' ' + elapsed;
	}

	function present(text) {
		// Force visible even if a prior DCL left settled=true.
		settled = false;
		api.show(text);
		startRotate(text || DEFAULT_TEXT);
		armMaxWait();
		flagTouch(text || DEFAULT_TEXT, true);
	}

	/**
	 * Heavy panel work: show the modal now (no DELAY). Matches Services icons,
	 * Switch Program, Backup/Restore, Fail2Ban, SSH Terminal, Multiple PHP,
	 * fixweb/dns/mail, reboot, and similar slow pages/actions.
	 */
	var heavyRe = /(?:^|[?&#]|frm_)(?:subaction|action)=(?:switchprogram|backup|restore(?:_confirm(?:_confirm)?)?|start|stop|restart|toggle_state|toggle_boot_state|reboot|poweroff|installphp|phpbranch|multi(?:ple)?_?php|sitephp|fixweb|fixdns|fixmail|updateall|optimize|mysqlconvert|chown|hostname)|frm_o_cname=(?:service|traceroute)|(?:\[class\]|%5Bclass%5D)=(?:fail2ban|sshclient|lxbackup|service|serverweb|ufwfirewall|logwatch)|(?:^|[?&])o=(?:fail2ban|sshclient|lxbackup|service|serverweb)|sa=(?:switchprogram|backup|restore)/i;

	function isHeavy(src) {
		return !!(src && heavyRe.test(String(src)));
	}

	function heavyText(src) {
		var s = String(src || '');
		if (/switchprogram/i.test(s)) {
			return 'Switching program...';
		}
		if (/restore/i.test(s)) {
			return 'Restoring...';
		}
		if (/sa=backup|subaction=backup/i.test(s)) {
			return 'Scheduling backup...';
		}
		if (/backup/i.test(s)) {
			return 'Running backup...';
		}
		if (/fail2ban/i.test(s)) {
			return 'Loading Fail2Ban...';
		}
		if (/sshclient/i.test(s)) {
			return 'Opening SSH Terminal...';
		}
		if (/lxbackup/i.test(s)) {
			return 'Loading Backup / Restore...';
		}
		if (/serverweb|installphp|phpbranch|multi(?:ple)?_?php|sitephp/i.test(s)) {
			return 'Working on PHP / webserver...';
		}
		if (/fix(?:web|dns|mail)/i.test(s)) {
			return 'Applying server changes...';
		}
		if (/reboot|poweroff/i.test(s)) {
			return 'Sending power command...';
		}
		if (/frm_o_cname=traceroute|traceroute/i.test(s)) {
			return 'Tracing route...';
		}
		if (/frm_o_cname=service|\[class\]=service|%5Bclass%5D=service/i.test(s)) {
			return 'Working on service...';
		}
		return DEFAULT_TEXT;
	}

	function formSrc(f) {
		var parts = [];
		try {
			if (f.getAttribute) {
				parts.push(f.getAttribute('action') || '');
			}
			var els = f.elements;
			if (els) {
				for (var i = 0; i < els.length; i++) {
					var el = els[i];
					if (!el || !el.name) {
						continue;
					}
					var n = String(el.name);
					if (n === 'frm_subaction' || n === 'frm_action' || n.indexOf('frm_o_') === 0
						|| n.indexOf('frm_o_cname') === 0 || n === 'frm_o_cname') {
						parts.push(n + '=' + String(el.value || ''));
					}
				}
			}
		} catch (e) {
			// ignore
		}
		return parts.join('&');
	}

	function showSoon(text, since, shown) {
		cancelPending();
		if (settled) {
			return;
		}
		var token = navToken;
		var wait = shown ? 0 : DELAY - (Date.now() - since);
		if (wait <= 0) {
			present(text);
			return;
		}
		pending = win.setTimeout(function () {
			pending = null;
			if (token !== navToken || settled) {
				return;
			}
			present(text);
		}, wait);
	}

	/** Arm busy for a user navigation; heavy hints show the modal immediately. */
	function armNav(text, src) {
		var heavy = isHeavy(src) || isHeavy(text);
		var msg = text || (heavy ? heavyText(src) : DEFAULT_TEXT);
		if (msg === DEFAULT_TEXT && heavy) {
			msg = heavyText(src);
		}
		beginNavigation(msg, heavy, src);
		showSoon(msg, Date.now(), heavy);
	}

	var api = {
		/** @param {string=} text */
		show: function (text) {
			build();
			if (!overlay) {
				return;
			}
			setLabel(text || DEFAULT_TEXT);
			overlay.className = 'on';
			// Inline styles so a theme CSS rule cannot keep display:none.
			overlay.style.display = 'flex';
			overlay.style.visibility = 'visible';
			overlay.style.opacity = '1';
			overlay.style.pointerEvents = 'auto';
			overlay.style.zIndex = '2147483646';
		},
		hide: function () {
			cancelPending();
			cancelMaxWait();
			cancelRotate();
			if (overlay) {
				overlay.className = '';
				overlay.style.display = 'none';
				overlay.style.visibility = 'hidden';
			}
		}
	};
	win.KloxoBusy = api;

	function arrivedFully() {
		if (followRedirectStub()) {
			return;
		}
		if (jobWatch) {
			pollJob(true);
			return;
		}
		settled = true;
		navToken += 1;
		flagClear();
		api.hide();
	}

	function clearBusyNow() {
		if (jobWatch) {
			pollJob(true);
			return;
		}
		settled = true;
		cancelPending();
		cancelMaxWait();
		cancelRotate();
		flagClear();
		api.hide();
		stopJobPoll();
	}

	function forceClearBusy() {
		jobWatch = false;
		longNav = false;
		watchClear();
		settled = true;
		cancelPending();
		cancelMaxWait();
		cancelRotate();
		flagClear();
		api.hide();
		stopJobPoll();
	}

	// Toast on the URL (Domain added / errors) means the action finished.
	if (hasToastQuery()) {
		jobWatch = false;
		watchClear();
		clearBusyNow();
	}

	if (isSuppressed()) {
		clearBusyNow();
	}

	var arrived = flagGet();
	if (arrived && (arrived.long || isLongText(arrived.text))) {
		longNav = true;
		navLimit = LONG_WAIT;
	}
	if (watchGet()) {
		jobWatch = true;
		longNav = true;
		navLimit = LONG_WAIT;
	}
	if (arrived && !hasToastQuery() && !isSuppressed()) {
		if (isImmediateRefresh()) {
			followRedirectStub();
		} else {
			// Continue spinner across the redirect hop / slow response.
			settled = false;
			navToken += 1;
			showSoon(arrived.text, arrived.t, !!arrived.shown);
		}
	} else if (isImmediateRefresh()) {
		followRedirectStub();
	} else if (jobWatch && !hasToastQuery() && !isSuppressed()) {
		settled = false;
		present(watchGet() && watchGet().text ? watchGet().text : 'Restoring...');
	}

	/**
	 * Heavy page load with no preceding in-panel click (typed URL, reload, bookmark,
	 * back/forward): the head script runs while the response is still streaming, so if
	 * the document is not parsed after LOAD_DELAY show the modal; DOMContentLoaded hides
	 * it (arrivedFully). Waits for <body> so the Atlas styling applies to the overlay.
	 */
	if (!arrived && doc.readyState === 'loading' && !hasToastQuery() && !isSuppressed() && !isImmediateRefresh()) {
		var loadStart = Date.now();
		var loadTick = function () {
			if (settled || (doc.readyState !== 'loading')) {
				return;
			}
			if (Date.now() - loadStart < LOAD_DELAY || !doc.body) {
				win.setTimeout(loadTick, 60);
				return;
			}
			present(LOAD_TEXT);
		};
		win.setTimeout(loadTick, LOAD_DELAY);
	}

	if (doc.readyState === 'loading') {
		doc.addEventListener('DOMContentLoaded', arrivedFully);
	} else if (!arrived || hasToastQuery() || isSuppressed()) {
		arrivedFully();
	} else if (!isImmediateRefresh()) {
		// Carried-over busy on an already-parsed document: wait for load, not
		// wipe immediately (that made long actions look finished early).
		win.addEventListener('load', function () {
			if (!isImmediateRefresh()) {
				arrivedFully();
			}
		});
	}

	win.addEventListener('load', function () {
		if (doc.readyState === 'complete' && !flagGet() && !isImmediateRefresh()) {
			if (overlayOn()) {
				arrivedFully();
			}
		}
	});

	// bfcache restore only — do not kill an in-flight busy carry-over.
	win.addEventListener('pageshow', function (ev) {
		if (isImmediateRefresh()) {
			return;
		}
		if (ev.persisted) {
			clearBusyNow();
			navToken += 1;
		}
	});

	// Leftover stuck overlay with no fresh flag (Refresh / race), not in-flight work.
	win.setTimeout(function () {
		if (isImmediateRefresh() || hasToastQuery() || isSuppressed()) {
			return;
		}
		if (doc.readyState !== 'interactive' && doc.readyState !== 'complete') {
			return;
		}
		var f = flagGet();
		if (!f && overlayOn() && !jobWatch) {
			clearBusyNow();
		}
	}, DELAY + 250);

	// Absolute failsafe for hung/streaming responses, counted from the start of the
	// current navigation (not from page load) and longer for Backup / Restore.
	win.setInterval(function () {
		if (isImmediateRefresh()) {
			return;
		}
		if (!overlayOn() && !flagGet() && settled) {
			return;
		}
		if (jobWatch) {
			pollJob(false);
			return;
		}
		if (Date.now() - navStart >= navLimit) {
			clearBusyNow();
		}
	}, 5000);

	// Esc dismisses a stuck overlay so the user can keep working.
	// A live restore/backup stays up: the server job is the source of truth.
	doc.addEventListener('keydown', function (ev) {
		if (!ev || ev.key !== 'Escape') {
			return;
		}
		if (jobWatch || longNav) {
			return;
		}
		if (overlayOn() || flagGet()) {
			clearBusyNow();
		}
	}, true);

	// ---- Services icons ---------------------------------------------------------------

	var serviceAct = /[?&]frm_subaction=(start|stop|restart|toggle_state|toggle_boot_state)(?:&|$)/;
	var serviceObj = /[?&]frm_o_o(?:\[|%5B)\d+(?:\]|%5D)(?:\[|%5B)class(?:\]|%5D)=service(?:&|$)/i;
	var serviceListPage = /[?&]frm_o_cname=service(?:&|$)/i;
	// CSRF rejects GET update/add/delete; convert leftover GET links to POST + frm_token.
	var mutateAct = /[?&]frm_action=(update|add|delete)(?:&|$)/;
	var texts = {
		start: 'Starting service...',
		stop: 'Stopping service...',
		restart: 'Restarting service...',
		toggle_state: 'Changing service state...',
		toggle_boot_state: 'Changing boot state...'
	};

	function onServiceListPage() {
		try {
			return serviceListPage.test(win.location.search || '');
		} catch (e) {
			return false;
		}
	}

	function serviceText(href) {
		var m = serviceAct.exec(href);
		if (!m) {
			return '';
		}
		// Icon links use frm_o_o[…][class]=service; also accept the Services list page.
		if (serviceObj.test(href) || onServiceListPage()) {
			return texts[m[1]] || DEFAULT_TEXT;
		}
		return '';
	}

	var refreshRe = /http-equiv\s*=\s*["']?refresh["']?\s+content\s*=\s*["']?\s*\d+\s*;\s*url\s*=\s*([^"'>\s]+)/i;

	function csrfToken() {
		if (typeof win.kloxoCsrfToken === 'string' && win.kloxoCsrfToken) {
			return win.kloxoCsrfToken;
		}
		if (typeof win.uploadCsrfToken === 'string' && win.uploadCsrfToken) {
			return win.uploadCsrfToken;
		}
		var el = doc.querySelector('input[name="frm_token"]');
		return el && el.value ? el.value : '';
	}

	function run(href, text) {
		// Services always take noticeable time (systemctl): show the modal now.
		beginNavigation(text, true, href);
		present(text);
		var tok = csrfToken();
		var postUrl = href;
		var postBody = '';
		try {
			var u = new URL(href, win.location.href);
			postUrl = u.pathname;
			postBody = u.searchParams.toString();
			if (tok && postBody.indexOf('frm_token=') === -1) {
				postBody += (postBody ? '&' : '') + 'frm_token=' + encodeURIComponent(tok);
			}
		} catch (e) {
			if (tok && href.indexOf('frm_token=') === -1) {
				href += (href.indexOf('?') >= 0 ? '&' : '?') + 'frm_token=' + encodeURIComponent(tok);
			}
			postUrl = href;
		}
		if (!win.fetch) {
			win.location.href = tok && href.indexOf('frm_token=') === -1
				? (href + (href.indexOf('?') >= 0 ? '&' : '?') + 'frm_token=' + encodeURIComponent(tok))
				: href;
			return;
		}
		var fetchOpts = postBody
			? {
				method: 'POST',
				credentials: 'same-origin',
				cache: 'no-store',
				headers: {'Content-Type': 'application/x-www-form-urlencoded'},
				body: postBody
			}
			: {credentials: 'same-origin', cache: 'no-store'};
		win.fetch(postUrl, fetchOpts).then(function (res) {
			return res.text().then(function (body) {
				return {url: res.url, body: body};
			});
		}).then(function (r) {
			var m = refreshRe.exec(r.body);
			var target = m ? m[1].replace(/&amp;/g, '&') : '';
			if (target && target.charAt(0) === '/' && target.charAt(1) !== '/') {
				flagTouch(text, true);
				win.location.assign(target);
				return;
			}
			flagClear();
			settled = true;
			cancelRotate();
			// document.open() keeps this window, so the singletons the old page's scripts
			// registered are still set and every panel script of the rewritten page would
			// return at its "already loaded" guard: no Atlas header/dock (the old green
			// strip came back), no dialogs, no busy modal, no toasts. Forget them so the
			// new document boots from scratch.
			['KloxoBusy', 'KloxoDialog', 'KloxoToast', 'KloxoSitephp', 'KloxoRestoreProgress', 'KloxoMailView', 'AtlasHome', 'AtlasChrome', 'AtlasMessages', 'AtlasHelpdesk', 'AtlasIpaddr', 'AtlasClients', 'AtlasLimits', 'AtlasUpdate', 'AtlasFiles'].forEach(function (k) {
				try {
					delete win[k];
				} catch (e) {
					win[k] = undefined;
				}
			});
			doc.open();
			doc.write(r.body);
			doc.close();
		}).catch(function () {
			win.location.reload();
		});
	}

	var noNavigate = /^(?:mailto:|tel:|sms:|blob:|data:|javascript:|#)/i;
	// File Manager download, and MySQL Database Backup Now (streams a dump).
	var downloadUrl = /[?&]frm_subaction=download(?:&|$)|[?&]frm_subaction=backup(?:&|$)|\/filedownload\.php|\/llog-download\.php/i;

	function suppress() {
		suppressUntil = Date.now() + 2000;
	}

	function hasChosenFile(f) {
		var inputs = f.querySelectorAll ? f.querySelectorAll('input[type="file"]') : [];
		for (var i = 0; i < inputs.length; i++) {
			if (inputs[i].value) {
				return true;
			}
		}
		return false;
	}

	function opensElsewhere(el) {
		var t = (el.getAttribute('target') || '').toLowerCase();
		// Panel frames use target=mainframe — that is still in-panel work and
		// must show the busy modal (was wrongly treated as a new window).
		if (!t || t === '_self' || t === 'mainframe') {
			return false;
		}
		return true;
	}

	doc.addEventListener('click', function (ev) {
		if (ev.defaultPrevented || ev.button > 0 || ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.altKey) {
			return;
		}
		var n = ev.target;
		while (n && n !== doc && !(n.tagName && n.tagName.toLowerCase() === 'a')) {
			n = n.parentNode;
		}
		if (!n || n === doc) {
			return;
		}
		var href = n.getAttribute('href') || '';
		if (n.hasAttribute('data-kloxo-nobusy') || n.hasAttribute('download') || opensElsewhere(n)
			|| noNavigate.test(href) || downloadUrl.test(href)) {
			suppress();
			return;
		}
		var svc = serviceText(href);
		if (svc) {
			ev.preventDefault();
			run(href, n.getAttribute('data-kloxo-busy') || svc);
			return;
		}
		if (mutateAct.test(href) && href.indexOf('#') !== 0) {
			ev.preventDefault();
			run(href, n.getAttribute('data-kloxo-busy') || DEFAULT_TEXT);
			return;
		}
		var own = n.getAttribute('data-kloxo-busy');
		armNav(own || '', href);
	}, true);

	function formNav(f) {
		if (!f || !f.getAttribute) {
			return;
		}
		if (f.hasAttribute('data-kloxo-nobusy') || opensElsewhere(f) || hasChosenFile(f)) {
			suppress();
			return;
		}
		var src = formSrc(f);
		var own = f.getAttribute('data-kloxo-busy');
		armNav(own || '', src);
	}

	doc.addEventListener('submit', function (ev) {
		formNav(ev.target);
		// A later handler (field validation, a confirm that replays the submit) may cancel it:
		// then nothing is loading, so the modal must not stay up.
		win.setTimeout(function () {
			if (ev.defaultPrevented) {
				clearBusyNow();
			}
		}, 0);
	}, true);

	// form.submit() fires no submit event (the Restore / tree "Next" and "Finish" buttons, many
	// legacy onclick handlers): arm the modal there too so Restore shows "Restoring..." at once.
	// document.open() (see run()) keeps the window but re-runs this script, so the wrapper is
	// installed once and always calls the newest instance through win.__kloxoBusyFormNav.
	win.__kloxoBusyFormNav = formNav;
	(function () {
		var proto = win.HTMLFormElement && win.HTMLFormElement.prototype;
		var native = proto && proto.submit;
		if (!native || native.kloxoBusy) {
			return;
		}
		var wrapped = function () {
			try {
				if (typeof win.__kloxoBusyFormNav === 'function') {
					win.__kloxoBusyFormNav(this);
				}
			} catch (e) {
				// never block the submit
			}
			return native.apply(this, arguments);
		};
		wrapped.kloxoBusy = true;
		proto.submit = wrapped;
	})();

	win.addEventListener('beforeunload', function () {
		if (Date.now() < suppressUntil || isSuppressed()) {
			flagClear();
			return;
		}
		if (settled) {
			flagClear();
			return;
		}
		var f = flagGet();
		var text = f ? f.text : DEFAULT_TEXT;
		var shown = overlayOn() || !!(f && f.shown);
		if (!f && !overlayOn()) {
			beginNavigation(text, false);
		} else {
			settled = false;
			flagSet(text, shown);
		}
		showSoon(text, Date.now(), shown);
	});

	function watchGet() {
		var s = store();
		if (!s) {
			return null;
		}
		try {
			var raw = s.getItem(WATCH_KEY);
			var w = raw ? JSON.parse(raw) : null;
			if (w && w.account && typeof w.started === 'number' && Date.now() - w.started < LONG_WAIT) {
				return w;
			}
			if (raw) {
				s.removeItem(WATCH_KEY);
			}
		} catch (e) {
			// ignore
		}
		return null;
	}

	function watchSet(account, text, startedMs) {
		var s = store();
		if (!s || !account) {
			return;
		}
		try {
			var prev = watchGet();
			var started = Date.now();
			if (typeof startedMs === 'number' && startedMs > 0) {
				started = startedMs;
			} else if (prev && prev.account === account && prev.started) {
				started = prev.started;
			}
			s.setItem(WATCH_KEY, JSON.stringify({
				account: account,
				text: text || 'Restoring...',
				started: started
			}));
		} catch (e) {
			// ignore
		}
	}

	function watchClear() {
		var s = store();
		if (!s) {
			return;
		}
		try {
			s.removeItem(WATCH_KEY);
		} catch (e) {
			// ignore
		}
	}

	function accountFromDom() {
		var account = '';
		var lxName = '';
		try {
			for (var i = 0; i < 8; i++) {
				var c = doc.querySelector('input[name="frm_o_o[' + i + '][class]"]');
				if (!c) {
					break;
				}
				var n = doc.querySelector('input[name="frm_o_o[' + i + '][nname]"]');
				var cls = String(c.value || '');
				var nname = n ? String(n.value || '') : '';
				if (cls === 'client' && nname) {
					account = nname;
				}
				if (cls === 'lxbackup' && nname) {
					lxName = nname;
				}
			}
		} catch (e) {
			return '';
		}
		if (!account && lxName.indexOf('client-') === 0) {
			account = lxName.slice(7);
		}
		if (account.indexOf('client-') === 0) {
			account = account.slice(7);
		}
		return account;
	}

	function armJobWatch() {
		var account = accountFromDom();
		var w = watchGet();
		if (!account && w) {
			account = w.account;
		}
		if (!account) {
			return;
		}
		jobAccount = account;
		jobWatch = true;
		watchSet(account, rotateBase || 'Restoring...');
		startJobPoll();
	}

	function startJobPoll() {
		if (jobTimer !== null) {
			return;
		}
		jobTimer = win.setInterval(function () {
			pollJob(false);
		}, 3000);
		pollJob(false);
	}

	function stopJobPoll() {
		if (jobTimer !== null) {
			win.clearInterval(jobTimer);
			jobTimer = null;
		}
	}

	function pollJob(fromArrive) {
		var w = watchGet();
		var account = jobAccount || (w && w.account) || accountFromDom();
		if (!account || !win.fetch) {
			if (fromArrive && !jobWatch) {
				forceClearBusy();
			}
			return;
		}
		jobAccount = account;
		win.fetch('/theme/lbin/backup-status.php?account=' + encodeURIComponent(account), {
			credentials: 'same-origin',
			cache: 'no-store'
		}).then(function (res) {
			return res.json();
		}).then(function (st) {
			if (!st || !st.ok) {
				return;
			}
			if (st.running) {
				// Restore runs in the background. The Backup page card shows the
				// step; other pages stay free. Extract / Backup Now still wait.
				if (st.kind === 'restore') {
					watchSet(account, st.text || 'Restoring...', st.started ? (st.started * 1000) : 0);
					if (overlayOn()) {
						forceClearBusy();
					}
					jobWatch = false;
					return;
				}
				jobWatch = true;
				longNav = true;
				navLimit = LONG_WAIT;
				settled = false;
				watchSet(account, st.text || 'Restoring...', st.started ? (st.started * 1000) : 0);
				if (!overlayOn()) {
					present(st.text || 'Restoring...');
				} else {
					setLabel(longLabel(st.text || rotateBase || 'Restoring...'));
					flagTouch(st.text || 'Restoring...', true);
				}
				startJobPoll();
				return;
			}
			if (!jobWatch && !fromArrive) {
				return;
			}
			var wasWatching = jobWatch || !!(w && w.account);
			var stage = String(st.stage || '');
			forceClearBusy();
			watchClear();
			// Restore progress lives on the Backup page card, not a blocking modal.
			if (st.kind === 'restore') {
				return;
			}
			// "ready" means the archive was opened and the tree page should stay.
			if (wasWatching && stage !== 'ready'
				&& (st.interrupted || /^(done|failed|program_interrupted)/.test(stage))) {
				try {
					win.location.reload();
				} catch (e) {
					// ignore
				}
			}
		}).catch(function () {
			// Keep the modal if the status endpoint is briefly busy.
		});
	}

	if (doc.readyState === 'loading') {
		doc.addEventListener('DOMContentLoaded', function () {
			if (!jobWatch && (accountFromDom() || watchGet())) {
				pollJob(false);
			}
		});
	} else if (!jobWatch && (accountFromDom() || watchGet())) {
		pollJob(false);
	}
})(window, document);
