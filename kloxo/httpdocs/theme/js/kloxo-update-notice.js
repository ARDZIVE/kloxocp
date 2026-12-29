/*
 * Update notice (admin pages only; the script tag is printed for the admin).
 *
 * The repository check and `kloxocp upcp` run in the background as root (kloxo-selfupdate).
 * This script polls /theme/lbin/update-status.php:
 *   - while an update is running: a slim banner "Updating Kloxo CP from X to Y ...", except on
 *     the Update page, which already shows the same progress. The panel
 *     restarts during an update, so failed polls are ignored and retried;
 *   - when it has finished and nobody has closed the notice: a toast with the from/to versions
 *     and the result (updated / failed and rolled back / failed). It stays until Close is pressed.
 *     Close records the acknowledgement; the toast comes back on every page until that succeeds.
 * Text is always set with textContent. Colours follow the Atlas tokens with plain fallbacks.
 */
(function (win, doc) {
	'use strict';

	if (win.KloxoUpdateNotice || win.self !== win.top) {
		return;
	}

	var URL = '/theme/lbin/update-status.php';
	var POLL_RUNNING = 3000;
	var POLL_IDLE = 120000;
	var TOAST_ID = 'kloxo-update-toast';
	var timer = null;
	var banner = null;
	var ackBusy = false;
	var lastKey = '';

	function css() {
		if (doc.getElementById('kloxo-un-style')) {
			return;
		}
		var st = doc.createElement('style');
		st.id = 'kloxo-un-style';
		st.textContent =
			'.kloxo-un-banner{position:fixed;left:50%;top:64px;transform:translateX(-50%);z-index:2147483000;' +
			'max-width:min(92vw,720px);padding:10px 16px;border-radius:14px;background:var(--surface,#fff);color:var(--ink,#1c2330);' +
			'border:1px solid var(--line,#dfe3ea);box-shadow:var(--shadow,0 8px 30px rgba(0,0,0,.18));font:500 13.5px/1.4 system-ui,sans-serif;' +
			'display:flex;align-items:center;gap:10px}' +
			'.kloxo-un-spin{width:14px;height:14px;border-radius:50%;border:2px solid var(--line,#dfe3ea);border-top-color:var(--btn-primary,#4f5bd5);' +
			'animation:kloxo-un-rot .8s linear infinite;flex:none}' +
			'@keyframes kloxo-un-rot{to{transform:rotate(360deg)}}';
		(doc.head || doc.documentElement).appendChild(st);
	}

	function el(tag, cls, text) {
		var n = doc.createElement(tag);
		if (cls) {
			n.className = cls;
		}
		if (text !== undefined) {
			n.textContent = text;
		}
		return n;
	}

	function removeBanner() {
		if (banner && banner.parentNode) {
			banner.parentNode.removeChild(banner);
		}
		banner = null;
	}

	// The Update page already shows Updating… with the from/to versions.
	function onUpdatePage() {
		if (doc.querySelector('section.up, .up-hero, form[data-up], input[name="frm_lxupdate_c_saveauto"]')) {
			return true;
		}
		var href = String(win.location.href || '');
		return /lxupdate/i.test(href) && !/releasenote/i.test(href);
	}

	function showBanner(job) {
		hideProgressStatus();
		css();
		var text = (job.trigger === 'rollback' ? 'Rolling Kloxo CP back' : 'Updating Kloxo CP')
			+ (job.from ? ' from ' + job.from : '') + (job.to ? ' to ' + job.to : '')
			+ ' in the background. The panel may restart for a moment.';
		if (!banner) {
			banner = el('div', 'kloxo-un-banner');
			banner.setAttribute('role', 'status');
			banner.appendChild(el('span', 'kloxo-un-spin'));
			banner.appendChild(el('span', 'kloxo-un-text'));
			(doc.body || doc.documentElement).appendChild(banner);
		}
		banner.lastChild.textContent = text;
	}

	function toastEl() {
		return doc.getElementById(TOAST_ID);
	}

	// The Update Now redirect prints "Updating..." on #div_cfstatus. The banner
	// and the Close toast already say that, so hide the leftover status toast.
	function hideProgressStatus() {
		var t = doc.getElementById('div_cfstatus');
		if (!t) {
			return;
		}
		var text = String(t.textContent || '').replace(/\s+/g, ' ').trim();
		if (!/^(Updating Kloxo CP|Rolling the panel back|Rolling Kloxo CP back)\b/.test(text)) {
			return;
		}
		if (win.KloxoToast && typeof win.KloxoToast.hide === 'function') {
			win.KloxoToast.hide(t);
		} else {
			t.style.display = 'none';
		}
	}

	function closeToast() {
		var t = toastEl();
		if (t && win.KloxoToast && typeof win.KloxoToast.hide === 'function') {
			win.KloxoToast.hide(t);
		} else if (t && t.parentNode) {
			t.parentNode.removeChild(t);
		}
		lastKey = '';
	}

	// Newest token the server gave us on a status poll (the page's own may be stale).
	var freshToken = '';

	function postAck(token) {
		return win.fetch(URL, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: 'action=ack&frm_token=' + encodeURIComponent(token)
		}).then(function (r) {
			return r.json().then(function (j) {
				return { ok: r.ok, status: r.status, j: j };
			});
		});
	}

	function setToastNote(text) {
		var t = toastEl();
		var body = t && t.querySelector('.kloxo-toast-body');
		if (!body) {
			return;
		}
		var note = t.querySelector('.kloxo-un-note');
		if (!note) {
			note = el('div', 'kloxo-un-note');
			body.appendChild(note);
		}
		note.textContent = text;
	}

	function backendMiss(res) {
		var err = res && res.j && res.j.error ? String(res.j.error) : '';
		return !res || res.status === 502 || /kloxo-backend did not answer|no_socket|could_not_connect/i.test(err);
	}

	function ackOnce() {
		return postAck(freshToken || win.kloxoCsrfToken || '').then(function (res) {
			if (res.ok || res.status !== 403 || !res.j || res.j.error !== 'refused') {
				return res;
			}
			// Token mismatch: ask for the session's current token once and try again.
			return win.fetch(URL, { credentials: 'same-origin', cache: 'no-store' }).then(function (r) {
				return r.json();
			}).then(function (j) {
				if (j && typeof j.token === 'string' && j.token !== '') {
					freshToken = j.token;
					return postAck(freshToken);
				}
				return res;
			});
		});
	}

	function ack(btn) {
		if (ackBusy) {
			return;
		}
		ackBusy = true;
		if (btn) {
			btn.disabled = true;
		}
		var tries = 0;
		function fail(text) {
			ackBusy = false;
			if (btn) {
				btn.disabled = false;
			}
			setToastNote(text);
		}
		function attempt() {
			tries += 1;
			ackOnce().then(function (res) {
				if (res.ok && res.j && res.j.ok) {
					ackBusy = false;
					closeToast();
					schedule(POLL_IDLE);
					return;
				}
				if (tries < 5 && backendMiss(res)) {
					win.setTimeout(attempt, 1200);
					return;
				}
				fail('Could not save that this notice was closed' + (res.j && res.j.error ? ': ' + res.j.error : '') + '. Try again.');
			}).catch(function () {
				if (tries < 5) {
					win.setTimeout(attempt, 1200);
					return;
				}
				fail('The panel did not answer (it may be restarting). Try again in a moment.');
			});
		}
		attempt();
	}

	function resultText(job) {
		var title = job.trigger === 'rollback'
			? (job.ok ? 'Rollback complete' : 'Rollback failed')
			: (job.ok ? 'Update complete' : (job.rolled_back ? 'Update failed and was rolled back' : 'Update failed'));
		var msg;
		if (job.ok && job.trigger === 'rollback') {
			msg = 'The panel was restored from ' + (job.from || 'unknown') + ' to ' + (job.to || 'unknown') +
				'. Sites, mail, and accounts were left as they are.';
		} else if (job.ok) {
			msg = 'Kloxo CP was updated' + (job.trigger === 'auto' ? ' automatically' : '') +
				' from ' + (job.from || 'unknown') + ' to ' + (job.to || 'unknown') +
				'. The panel services were restarted.';
		} else if (job.rolled_back) {
			msg = 'The new version did not pass its health check, so the previous version was restored. Tried ' +
				(job.to || 'unknown') + '.';
		} else {
			msg = 'The update did not finish. Check /var/log/kloxo-update.log on the server; a snapshot is kept for kloxocp rollback.';
		}
		if (!job.ok && job.error) {
			msg += ' ' + String(job.error);
		}
		return title + '. ' + msg;
	}

	function showResult(job) {
		hideProgressStatus();
		var key = [job.state, job.from, job.to, job.finished_at, job.ok, job.rolled_back].join('|');
		if (toastEl() && key === lastKey) {
			return;
		}
		closeToast();
		lastKey = key;
		var kind = job.ok ? 'success' : (job.rolled_back ? 'warning' : 'error');
		if (!win.KloxoToast || typeof win.KloxoToast.show !== 'function') {
			return;
		}
		win.KloxoToast.show(resultText(job), kind, {
			id: TOAST_ID,
			sticky: true,
			closeLabel: 'Close',
			onClose: function (toast, btn) {
				ack(btn);
			}
		});
	}

	function blockedByOtherModal() {
		return !!doc.querySelector('.kloxo-password-force, .kloxo-mail-setup-force');
	}

	function schedule(ms) {
		if (timer) {
			win.clearTimeout(timer);
		}
		timer = win.setTimeout(poll, ms);
	}

	function apply(j) {
		var job = j.job || {};
		if (job.state === 'running') {
			closeToast();
			hideProgressStatus();
			if (onUpdatePage()) {
				removeBanner();
			} else {
				showBanner(job);
			}
			schedule(POLL_RUNNING);
			return;
		}
		removeBanner();
		if (j.needs_ack && !blockedByOtherModal()) {
			showResult(job);
			schedule(POLL_IDLE);
			return;
		}
		if (!j.needs_ack) {
			closeToast();
		}
		schedule(j.needs_ack ? 5000 : POLL_IDLE);
	}

	function poll() {
		if (doc.hidden && !banner && !toastEl()) {
			schedule(POLL_IDLE);
			return;
		}
		win.fetch(URL, { credentials: 'same-origin', cache: 'no-store' }).then(function (r) {
			if (r.status === 403) {
				return null; // not an admin / logged out: stop
			}
			return r.json();
		}).then(function (j) {
			if (j === null) {
				return;
			}
			if (j && j.ok) {
				if (typeof j.token === 'string' && j.token !== '') {
					freshToken = j.token;
				}
				apply(j);
			} else {
				schedule(POLL_RUNNING * 2);
			}
		}).catch(function () {
			// The panel restarts while it updates: keep trying.
			schedule(banner ? POLL_RUNNING : POLL_IDLE);
		});
	}

	win.KloxoUpdateNotice = { poll: poll };

	function start() {
		if (!win.fetch || doc.documentElement.classList.contains('at-embed')) {
			return;
		}
		poll();
	}
	if (doc.readyState === 'loading') {
		doc.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})(window, document);
