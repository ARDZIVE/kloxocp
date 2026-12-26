/*
 * Panel toasts (.kloxo-toast): top-centre white cards (Atlas skin: dark pill, bottom centre).
 * Auto-hide after 6s (success), 9s (info) or 15s (warning/error); hover pauses, click dismisses.
 * Included on every panel page and the login page.
 * KloxoToast.show(text, kind[, ms|opts]) creates a live toast (upload errors, etc.).
 * opts.sticky keeps the toast until Close is pressed; opts.onClose runs on that click.
 */
(function (win, doc) {
	'use strict';

	if (win.KloxoToast) {
		return;
	}

	var DELAY = 15000;
	var FADE_MS = 400;
	var LIVE_ID = 'kloxo-live-toast';

	function hide(el) {
		if (!el || el.getAttribute('data-kloxo-toast-gone') === '1') {
			return;
		}
		el.setAttribute('data-kloxo-toast-gone', '1');
		el.style.transition = 'opacity ' + FADE_MS + 'ms linear';
		el.style.opacity = '0';
		win.setTimeout(function () {
			el.style.display = 'none';
			el.style.opacity = '1';
			el.style.transition = '';
			win.kloxoStatusToastPinned = false;
			if (el.className) {
				el.className = el.className.replace(/\bkloxo-status-toast-open\b/g, '').replace(/\s+/g, ' ').trim();
			}
			if ((el.id === LIVE_ID || el.getAttribute('data-kloxo-live') === '1') && el.parentNode) {
				el.parentNode.removeChild(el);
			}
		}, FADE_MS);
	}

	// Quick confirmations leave sooner than warnings/errors, which stay the full DELAY.
	var KIND_DELAY = { success: 6000, info: 9000 };

	function kindOf(el) {
		var m = el && el.className ? /\bkloxo-toast-(info|success|warning|error)\b/.exec(el.className) : null;
		return m ? m[1] : 'info';
	}

	function arm(el, ms) {
		if (!el || el.getAttribute('data-kloxo-toast-armed') === '1') {
			return;
		}
		if (el.id === 'div_cfstatus' && el.style.display === 'none') {
			return;
		}
		if (el.closest && (el.closest('.kloxo-password-force') || el.closest('.kloxo-mail-setup-force'))) {
			return;
		}
		// Content-area notices stay on the page (e.g. Set Auto Responder).
		if (el.className && /\bkloxo-inline-alert\b/.test(el.className) && el.id !== 'div_cfstatus') {
			return;
		}
		el.setAttribute('data-kloxo-toast-armed', '1');
		var delay = (typeof ms === 'number' && ms > 0) ? ms : (KIND_DELAY[kindOf(el)] || DELAY);
		var timer = null;
		function start() {
			timer = win.setTimeout(function () {
				hide(el);
			}, delay);
		}
		start();
		// Hovering keeps it readable; clicking dismisses it.
		el.addEventListener('mouseenter', function () {
			if (timer !== null) { win.clearTimeout(timer); timer = null; }
		});
		el.addEventListener('mouseleave', function () {
			if (timer === null && el.getAttribute('data-kloxo-toast-gone') !== '1') { delay = 4000; start(); }
		});
		el.addEventListener('click', function () {
			if (timer !== null) { win.clearTimeout(timer); timer = null; }
			hide(el);
		});
	}

	function iconSvg(kind) {
		var fill = { info: '#3498db', success: '#27ae60', warning: '#f39c12', error: '#e74c3c' };
		var c = fill[kind] || fill.info;
		if (kind === 'warning') {
			return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true">'
				+ '<path d="M12 4.5 L21 20 H3 Z" fill="' + c + '"/>'
				+ '<rect x="11" y="9" width="2" height="6" fill="#fff"/>'
				+ '<rect x="11" y="16.5" width="2" height="2" fill="#fff"/></svg>';
		}
		if (kind === 'error') {
			return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true">'
				+ '<circle cx="12" cy="12" r="10" fill="' + c + '"/>'
				+ '<path d="M8 8 L16 16 M16 8 L8 16" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round"/></svg>';
		}
		if (kind === 'success') {
			return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true">'
				+ '<circle cx="12" cy="12" r="10" fill="' + c + '"/>'
				+ '<path d="M7 12.5l3 3 7-7" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
		}
		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true">'
			+ '<circle cx="12" cy="12" r="10" fill="' + c + '"/>'
			+ '<rect x="11" y="10" width="2" height="7" rx="1" fill="#fff"/>'
			+ '<rect x="11" y="7" width="2" height="2" rx="1" fill="#fff"/></svg>';
	}

	function show(text, kind, ms) {
		var msg = (typeof text === 'string') ? text.replace(/\s+/g, ' ').trim() : '';
		if (msg === '') {
			return null;
		}
		var opts = (ms && typeof ms === 'object') ? ms : null;
		var delay = (typeof ms === 'number' && ms > 0) ? ms : (opts && typeof opts.ms === 'number' ? opts.ms : undefined);
		var sticky = !!(opts && opts.sticky);
		var id = LIVE_ID;
		if (opts && typeof opts.id === 'string' && /^[A-Za-z][\w-]{0,40}$/.test(opts.id)) {
			id = opts.id;
		}
		var k = String(kind || 'info').toLowerCase();
		if (k === 'alert' || k === 'e') {
			k = 'error';
		} else if (k !== 'success' && k !== 'warning' && k !== 'error' && k !== 'info') {
			k = 'info';
		}
		var prev = doc.getElementById(id);
		if (prev && prev.parentNode) {
			prev.parentNode.removeChild(prev);
		}
		var el = doc.createElement('div');
		el.id = id;
		el.className = 'kloxo-toast kloxo-toast-' + k + ' kloxo-status-toast-open';
		el.setAttribute('data-kloxo-live', '1');
		el.setAttribute('role', (k === 'error' || k === 'warning') ? 'alert' : 'status');
		// Icon SVG is allow-listed by kind; message is textContent (security SS3).
		var icon = doc.createElement('span');
		icon.className = 'kloxo-toast-icon';
		icon.innerHTML = iconSvg(k); // allow-listed SVG only (security TT6; security UU6; security VV6; security WW6; security XX6; security YY6; security ZZ6; security AAA6; security BBB6; security CCC6; security DDD6; security EEE6; security FFF6; security GGG6; security HHH6; security III6; security JJJ6; security KKK6; security LLL6; security MMM6; security NNN6)
		var body = doc.createElement('div');
		body.className = 'kloxo-toast-body';
		body.textContent = msg == null ? '' : String(msg);
		el.appendChild(icon);
		el.appendChild(body);
		if (sticky) {
			var close = doc.createElement('button');
			close.type = 'button';
			close.className = 'kloxo-toast-close';
			close.textContent = (opts && typeof opts.closeLabel === 'string' && opts.closeLabel !== '') ? opts.closeLabel : 'Close';
			close.addEventListener('click', function (ev) {
				ev.preventDefault();
				ev.stopPropagation();
				if (opts && typeof opts.onClose === 'function') {
					opts.onClose(el, close);
					return;
				}
				hide(el);
			});
			el.appendChild(close);
		}
		(doc.body || doc.documentElement).appendChild(el);
		if (!sticky) {
			arm(el, delay);
		}
		return el;
	}

	// The stale-token redirect leaves frm_smessage=page_token_expired on the
	// File Manager URL. The toast is shown once; a later reload must not
	// show it again after the download itself has succeeded.
	function forgetExpiredTokenMessage() {
		try {
			var u = new URL(win.location.href);
			if (u.searchParams.get('frm_smessage') !== 'page_token_expired') {
				return;
			}
			u.searchParams.delete('frm_smessage');
			u.searchParams.delete('frm_m_smessage_data');
			if (win.history && typeof win.history.replaceState === 'function') {
				win.history.replaceState(null, '', u.pathname + u.search + u.hash);
			}
		} catch (e) {
			// A browser without URL or history keeps the query.
		}
	}

	function scan() {
		var nodes = doc.querySelectorAll('.kloxo-toast');
		for (var i = 0; i < nodes.length; i++) {
			arm(nodes[i]);
		}
		forgetExpiredTokenMessage();
	}

	win.KloxoToast = { hide: hide, scan: scan, show: show };

	if (doc.readyState === 'loading') {
		doc.addEventListener('DOMContentLoaded', scan);
	} else {
		scan();
	}
})(window, document);
