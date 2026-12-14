/*
 * Update notice (admin pages only; the script tag is printed for the admin).
 *
 * The repository check and `kloxocp upcp` run in the background as root (kloxo-selfupdate).
 * This script polls /theme/lbin/update-status.php:
 *   - while an update is running: a slim banner "Updating Kloxo CP from X to Y ...". The panel
 *     restarts during an update, so failed polls are ignored and retried;
 *   - when it has finished and nobody has acknowledged it: a modal with the from/to versions and
 *     the result (updated / failed and rolled back / failed). It cannot be closed except with the
 *     Acknowledge button (Esc and the backdrop do nothing); it comes back on every page until then.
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
	var timer = null;
	var modal = null;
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
			'@keyframes kloxo-un-rot{to{transform:rotate(360deg)}}' +
			'.kloxo-un-back{position:fixed;inset:0;z-index:2147483001;background:rgba(10,14,24,.55);display:flex;align-items:center;' +
			'justify-content:center;padding:16px;backdrop-filter:blur(3px)}' +
			'.kloxo-un-card{width:min(94vw,460px);background:var(--surface,#fff);color:var(--ink,#1c2330);border:1px solid var(--line,#dfe3ea);' +
			'border-radius:16px;box-shadow:var(--shadow,0 20px 60px rgba(0,0,0,.35));padding:24px 24px 20px;font:400 14px/1.5 system-ui,sans-serif}' +
			'.kloxo-un-ico{width:44px;height:44px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:24px;' +
			'font-weight:700;margin-bottom:12px;color:#fff;background:var(--ok,#1f9d55)}' +
			'.kloxo-un-card.is-bad .kloxo-un-ico{background:var(--bad,#d64545)}' +
			'.kloxo-un-card.is-warn .kloxo-un-ico{background:var(--warn,#d98a00)}' +
			'.kloxo-un-title{margin:0 0 6px;font-size:18px;font-weight:700}' +
			'.kloxo-un-msg{margin:0 0 14px;color:var(--muted,#5b6577)}' +
			'.kloxo-un-ver{display:flex;align-items:center;gap:10px;padding:12px 14px;border-radius:12px;background:var(--surface-2,#f4f6fa);' +
			'border:1px solid var(--line,#dfe3ea);margin:0 0 14px;font:600 14px/1.3 ui-monospace,SFMono-Regular,Menlo,monospace;flex-wrap:wrap}' +
			'.kloxo-un-ver small{display:block;font:500 11px/1.2 system-ui,sans-serif;color:var(--muted,#5b6577);text-transform:uppercase;letter-spacing:.04em}' +
			'.kloxo-un-arrow{color:var(--muted,#5b6577);font-size:18px}' +
			'.kloxo-un-err{margin:0 0 14px;padding:10px 12px;border-radius:10px;background:var(--surface-2,#f4f6fa);' +
			'border-left:3px solid var(--bad,#d64545);font-size:13px;word-break:break-word;max-height:140px;overflow:auto}' +
			'.kloxo-un-actions{display:flex;justify-content:flex-end}' +
			'.kloxo-un-btn{appearance:none;border:0;border-radius:10px;padding:9px 20px;font:600 14px system-ui,sans-serif;cursor:pointer;' +
			'background:var(--btn-primary,#4f5bd5);color:var(--btn-primary-ink,#fff)}' +
			'.kloxo-un-btn:hover{background:var(--btn-primary-hover,#434ec0)}' +
			'.kloxo-un-btn:focus-visible{outline:none;box-shadow:var(--focus-ring,0 0 0 3px rgba(79,91,213,.4))}' +
			'.kloxo-un-btn[disabled]{opacity:.6;cursor:default}';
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

	function showBanner(job) {
		css();
		var text = 'Updating Kloxo CP' + (job.from ? ' from ' + job.from : '') + (job.to ? ' to ' + job.to : '') +
			' in the background. The panel may restart for a moment.';
		if (!banner) {
			banner = el('div', 'kloxo-un-banner');
			banner.setAttribute('role', 'status');
			banner.appendChild(el('span', 'kloxo-un-spin'));
			banner.appendChild(el('span', 'kloxo-un-text'));
			(doc.body || doc.documentElement).appendChild(banner);
		}
		banner.lastChild.textContent = text;
	}

	function closeModal() {
		if (modal && modal.parentNode) {
			modal.parentNode.removeChild(modal);
		}
		modal = null;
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

	function ack(btn, errBox) {
		if (ackBusy) {
			return;
		}
		ackBusy = true;
		btn.disabled = true;
		postAck(freshToken || win.kloxoCsrfToken || '').then(function (res) {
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
		}).then(function (res) {
			ackBusy = false;
			if (res.ok && res.j && res.j.ok) {
				closeModal();
				schedule(POLL_IDLE);
				return;
			}
			btn.disabled = false;
			errBox.textContent = 'Could not save the acknowledgement' + (res.j && res.j.error ? ': ' + res.j.error : '') + '. Try again.';
			errBox.style.display = 'block';
		}).catch(function () {
			ackBusy = false;
			btn.disabled = false;
			errBox.textContent = 'The panel did not answer (it may be restarting). Try again in a moment.';
			errBox.style.display = 'block';
		});
	}

	function showResult(job) {
		var key = [job.state, job.from, job.to, job.finished_at, job.ok, job.rolled_back].join('|');
		if (modal && key === lastKey) {
			return;
		}
		closeModal();
		css();
		lastKey = key;

		var kind = job.ok ? 'ok' : (job.rolled_back ? 'warn' : 'bad');
		var title = job.ok ? 'Update complete' : (job.rolled_back ? 'Update failed and was rolled back' : 'Update failed');
		var msg;
		if (job.ok) {
			msg = 'Kloxo CP was updated' + (job.trigger === 'auto' ? ' automatically' : '') + '. The panel services were restarted.';
		} else if (job.rolled_back) {
			msg = 'The new version did not pass its health check, so the previous version was restored. Nothing was lost.';
		} else {
			msg = 'The update did not finish. Check /var/log/kloxo-update.log on the server; a snapshot is kept for kloxocp rollback.';
		}

		var back = el('div', 'kloxo-un-back');
		var card = el('div', 'kloxo-un-card' + (kind === 'ok' ? '' : (kind === 'warn' ? ' is-warn' : ' is-bad')));
		card.setAttribute('role', 'alertdialog');
		card.setAttribute('aria-modal', 'true');
		card.setAttribute('aria-labelledby', 'kloxo-un-title');
		card.appendChild(el('div', 'kloxo-un-ico', job.ok ? '\u2713' : '!'));
		var h = el('h2', 'kloxo-un-title', title);
		h.id = 'kloxo-un-title';
		card.appendChild(h);
		card.appendChild(el('p', 'kloxo-un-msg', msg));

		var ver = el('div', 'kloxo-un-ver');
		var a = el('div');
		a.appendChild(el('small', '', 'From'));
		a.appendChild(doc.createTextNode(job.from || 'unknown'));
		var arrow = el('span', 'kloxo-un-arrow', '\u2192');
		var b = el('div');
		b.appendChild(el('small', '', job.ok ? 'To' : 'Tried'));
		b.appendChild(doc.createTextNode(job.to || 'unknown'));
		ver.appendChild(a);
		ver.appendChild(arrow);
		ver.appendChild(b);
		card.appendChild(ver);

		if (!job.ok && job.error) {
			card.appendChild(el('div', 'kloxo-un-err', job.error));
		}
		var errBox = el('div', 'kloxo-un-err');
		errBox.style.display = 'none';
		card.appendChild(errBox);

		var actions = el('div', 'kloxo-un-actions');
		var btn = el('button', 'kloxo-un-btn', 'Acknowledge');
		btn.type = 'button';
		btn.addEventListener('click', function () {
			ack(btn, errBox);
		});
		actions.appendChild(btn);
		card.appendChild(actions);
		back.appendChild(card);
		// No Esc / backdrop close: only Acknowledge.
		back.addEventListener('keydown', function (e) {
			if (e.key === 'Tab') {
				e.preventDefault();
				btn.focus();
			}
		});
		(doc.body || doc.documentElement).appendChild(back);
		modal = back;
		btn.focus();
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
			showBanner(job);
			schedule(POLL_RUNNING);
			return;
		}
		removeBanner();
		if (j.needs_ack && !blockedByOtherModal()) {
			showResult(job);
			schedule(POLL_IDLE);
			return;
		}
		schedule(j.needs_ack ? 5000 : POLL_IDLE);
	}

	function poll() {
		if (doc.hidden && !banner && !modal) {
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
