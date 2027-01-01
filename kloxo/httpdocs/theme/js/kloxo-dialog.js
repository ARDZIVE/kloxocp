/*
 * Panel dialogs: replaces the browser's alert() / confirm() boxes and the native form
 * validation bubbles with one modal that shares the Atlas look (tokens from atlas.css with
 * plain fallbacks, so every page, skin and the sign-in page get the same card; the style is
 * injected here like kloxo-busy.js does). Included first on every panel page
 * (HtmlLib::print_include_jscript) and on the login page.
 *
 *   KloxoDialog.alert(message[, {title, kind}])            non-blocking notice
 *   KloxoDialog.confirm(message, callback(bool)[, {...}])   explicit async confirm
 *   alert(msg)                                              -> modal notice (queued, one at a time)
 *   confirm(msg)                                            -> see below
 *   invalid form fields                                     -> modal with the field's message
 *
 * confirm() is synchronous in the browser but a modal cannot be. The panel's handlers all run
 * from a click / submit / change, so confirm() records that event, cancels it and aborts the
 * handler (a silent throw, so no "no" branch runs early), shows the modal, and when the user answers it replays the same event with the
 * answer remembered: OK -> the handler's confirm() now returns true and the action goes ahead;
 * Cancel -> it returns false, the handler's own "no" branch runs (some, like Recursive?, still
 * submit with "off"). Chains of confirms (UpdateAll asks twice) repeat the same way. When no user
 * event can be replayed (a confirm from a timer or an ajax callback) the native box is used.
 */
(function (win, doc) {
	'use strict';

	if (win.KloxoDialog) {
		return;
	}

	var nativeConfirm = win.confirm;
	var queue = [];
	var current = null;
	var styled = false;

	var ICONS = {
		info: '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5"/><path d="M12 7.6v.1"/></svg>',
		warning: '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.3 3.9 2.4 18a2 2 0 0 0 1.7 3h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9.5v4.5"/><path d="M12 17.4v.1"/></svg>',
		question: '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M9.5 9.4a2.6 2.6 0 0 1 5 .9c0 1.7-2.5 2.2-2.5 3.7"/><path d="M12 17.2v.1"/></svg>',
		danger: '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3.5 6.5h17"/><path d="M9 6.5V4.2c0-.4.3-.7.7-.7h4.6c.4 0 .7.3.7.7v2.3"/><path d="M6 6.5l.9 13c.1.6.6 1 1.2 1h7.8c.6 0 1.1-.4 1.2-1l.9-13"/><path d="M10 11v5.5M14 11v5.5"/></svg>'
	};

	var CSS = [
		'.kd-back{position:fixed;inset:0;z-index:2147483000;display:flex;align-items:center;justify-content:center;padding:16px;',
		'background:rgb(8 12 20 / .5);-webkit-backdrop-filter:blur(3px);backdrop-filter:blur(3px);animation:kd-fade .14s ease-out both}',
		'.kd-card{box-sizing:border-box;width:min(26rem,100%);max-height:calc(100vh - 32px);display:flex;flex-direction:column;overflow:hidden;',
		'border:1px solid var(--line,rgb(13 22 38 / .09));border-radius:var(--modal-radius,10px);background:var(--surface,#fff);color:var(--ink,#0d1626);',
		'box-shadow:var(--modal-shadow,0 18px 40px rgb(0 0 0 / .28));font:400 13px/1.45 var(--font,ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif);',
		'animation:kd-rise .16s ease-out both;text-align:left}',
		'.kd-bar{flex:none;padding:8px 12px;background:var(--modal-head-bg,#2b2b2b);color:var(--modal-head-ink,#fff);text-align:center}',
		'.kd-bar-title{margin:0;font-size:13px;font-weight:700;line-height:1.3;color:var(--modal-head-ink,#fff)}',
		'.kd-body{display:flex;align-items:flex-start;gap:12px;padding:16px 16px 10px;overflow-y:auto;overscroll-behavior:contain;word-break:break-word}',
		'.kd-ico{display:grid;place-items:center;flex:none;width:38px;height:38px;border-radius:12px;color:var(--info,#3a4bff);background:var(--accent-soft,rgb(58 75 255 / .1))}',
		'.kd-ico.kd-warning{color:var(--warn,#f5a524);background:var(--warn-soft,rgb(245 165 36 / .16))}',
		'.kd-ico.kd-danger{color:var(--bad,#f04438);background:var(--bad-soft,rgb(240 68 56 / .12))}',
		'.kd-msg{flex:1 1 auto;min-width:0}',
		'.kd-msg p{margin:0 0 8px;color:var(--ink,#0d1626)}',
		'.kd-msg p:last-child{margin-bottom:0}',
		'.kd-foot{flex:none;display:flex;justify-content:flex-end;gap:6px;padding:8px 12px;background:var(--surface-2,#f4f6fa);border-top:1px solid var(--line,rgb(13 22 38 / .09))}',
		'html body .kd-back .kd-card button.kd-btn{box-sizing:border-box;display:inline-flex;align-items:center;justify-content:center;min-width:72px;min-height:28px;margin:0;padding:0 12px;',
		'border:1px solid var(--line-2,#cbd5e1) !important;border-radius:6px;background:var(--surface,#fff) !important;color:var(--btn-text,#334155) !important;font:650 12px/1 var(--font,system-ui,sans-serif) !important;',
		'cursor:pointer;box-shadow:none;transition:background-color .15s ease,box-shadow .15s ease}',
		'html body .kd-back .kd-card button.kd-btn:hover{background:var(--btn-ghost-hover,#f1f5f9) !important}',
		'html body .kd-back .kd-card button.kd-btn:focus-visible{outline:0;box-shadow:var(--focus-ring,0 0 0 3px rgb(91 95 151 / .28))}',
		'html body .kd-back .kd-card button.kd-btn.kd-primary{background:var(--btn-primary,#5b5f97) !important;border-color:var(--btn-primary,#5b5f97) !important;color:var(--btn-primary-ink,#fff) !important}',
		'html body .kd-back .kd-card button.kd-btn.kd-primary:hover{background:var(--btn-primary-hover,#4a4d7d) !important;border-color:var(--btn-primary-hover,#4a4d7d) !important}',
		'html body .kd-back .kd-card button.kd-btn.kd-danger{background:var(--btn-danger,#b04a4a) !important;border-color:var(--btn-danger,#b04a4a) !important;color:#fff !important}',
		'html body .kd-back .kd-card button.kd-btn.kd-danger:hover{background:var(--btn-danger-hover,#933b3b) !important;border-color:var(--btn-danger-hover,#933b3b) !important}',
		'@keyframes kd-fade{from{opacity:0}to{opacity:1}}',
		'@keyframes kd-rise{from{opacity:0;transform:translateY(8px) scale(.985)}to{opacity:1;transform:none}}',
		'@media (max-width:480px){.kd-foot{flex-direction:column-reverse}html body .kd-back .kd-card button.kd-btn{width:100%;min-height:36px}}',
		'@media (prefers-reduced-motion:reduce){.kd-back,.kd-card{animation:none}}'
	].join('');

	function ensureStyle() {
		if (styled || !doc.head) {
			return;
		}
		var s = doc.createElement('style');
		s.setAttribute('data-kloxo-dialog', '1');
		s.appendChild(doc.createTextNode(CSS));
		doc.head.appendChild(s);
		styled = true;
	}

	function mk(tag, cls, text) {
		var e = doc.createElement(tag);
		if (cls) {
			e.className = cls;
		}
		if (text !== undefined) {
			e.textContent = text;
		}
		return e;
	}

	var uid = 0;

	function render(o) {
		var id = 'kd' + (++uid);
		var back = mk('div', 'kd-back');
		var card = mk('div', 'kd-card');
		card.setAttribute('role', o.type === 'confirm' ? 'dialog' : 'alertdialog');
		card.setAttribute('aria-modal', 'true');
		card.setAttribute('aria-labelledby', id + 't');
		card.setAttribute('aria-describedby', id + 'b');

		var bar = mk('div', 'kd-bar');
		var h = mk('h2', 'kd-bar-title', o.title);
		h.id = id + 't';
		bar.appendChild(h);

		var body = mk('div', 'kd-body');
		body.id = id + 'b';
		var ico = mk('span', 'kd-ico kd-' + o.kind);
		ico.innerHTML = ICONS[o.kind] || ICONS.info;
		var msg = mk('div', 'kd-msg');
		String(o.message).split(/\r?\n/).forEach(function (line) {
			line = line.replace(/^\s+|\s+$/g, '');
			if (line !== '') {
				msg.appendChild(mk('p', '', line));
			}
		});
		body.appendChild(ico);
		body.appendChild(msg);

		var foot = mk('div', 'kd-foot');
		var cancel = null;
		if (o.type === 'confirm') {
			cancel = mk('button', 'kd-btn', o.cancelText);
			cancel.type = 'button';
			foot.appendChild(cancel);
		}
		var ok = mk('button', 'kd-btn ' + (o.danger ? 'kd-danger' : 'kd-primary'), o.okText);
		ok.type = 'button';
		foot.appendChild(ok);

		card.appendChild(bar);
		card.appendChild(body);
		card.appendChild(foot);
		back.appendChild(card);
		return { back: back, card: card, ok: ok, cancel: cancel };
	}

	function close(result) {
		var c = current;
		if (!c) {
			return;
		}
		current = null;
		doc.removeEventListener('keydown', c.onKey, true);
		if (c.back.parentNode) {
			c.back.parentNode.removeChild(c.back);
		}
		try {
			if (c.prev && c.prev.focus && doc.contains(c.prev)) {
				c.prev.focus();
			}
		} catch (e) { /* ignore */ }
		try {
			if (typeof c.opts.onClose === 'function') {
				c.opts.onClose(result);
			}
		} catch (e2) {
			if (win.console) {
				win.console.error(e2);
			}
		}
		next();
	}

	function next() {
		if (current || !queue.length) {
			return;
		}
		if (!doc.body) {
			doc.addEventListener('DOMContentLoaded', next, { once: true });
			return;
		}
		ensureStyle();
		var o = queue.shift();
		var r = render(o);
		var c = { opts: o, back: r.back, prev: doc.activeElement };
		c.onKey = function (e) {
			if (e.key === 'Escape') {
				e.preventDefault();
				e.stopPropagation();
				close(false);
			} else if (e.key === 'Tab') {
				var els = r.cancel ? [r.cancel, r.ok] : [r.ok];
				var i = els.indexOf(doc.activeElement);
				e.preventDefault();
				els[(i + (e.shiftKey ? els.length - 1 : 1) + els.length) % els.length].focus();
			}
		};
		r.ok.addEventListener('click', function () { close(true); });
		if (r.cancel) {
			r.cancel.addEventListener('click', function () { close(false); });
		}
		r.back.addEventListener('mousedown', function (e) {
			if (e.target === r.back) {
				close(false);
			}
		});
		doc.addEventListener('keydown', c.onKey, true);
		current = c;
		doc.body.appendChild(r.back);
		(o.danger && r.cancel ? r.cancel : r.ok).focus();
	}

	var WARN = /\b(not|invalid|please|need|needed|must|select|enter|fail|failed|error|cannot|can't|unable|required|match)\b/i;
	var DANGER = /\b(delete|remove|purge|wipe|erase|drop|really sure|impress|overwrite|logout|log out)\b/i;

	function open(o) {
		o.message = o.message === undefined || o.message === null ? '' : String(o.message);
		if (o.type === 'confirm') {
			o.danger = o.danger === undefined ? DANGER.test(o.message) : !!o.danger;
			o.kind = o.kind || (o.danger ? 'danger' : 'question');
			o.title = o.title || (o.danger ? 'Are you sure?' : 'Please confirm');
			o.okText = o.okText || (o.danger ? 'Yes, continue' : 'OK');
			o.cancelText = o.cancelText || 'Cancel';
		} else {
			o.kind = o.kind || (WARN.test(o.message) ? 'warning' : 'info');
			o.title = o.title || (o.kind === 'warning' ? 'Please check' : 'Notice');
			o.okText = o.okText || 'OK';
		}
		queue.push(o);
		next();
	}

	// ---- confirm(): replay the user's click / submit / change with the remembered answer ----
	var lastEv = null;
	var answers = null;
	var needed = false;
	var gen = 0;
	var replaying = false;
	var ABORT = { kloxoDialogAbort: true };
	// the thrown stop signal is not an error: keep it out of the console / window.onerror
	win.addEventListener('error', function (ev) {
		if (ev && ev.error === ABORT) {
			ev.preventDefault();
			ev.stopImmediatePropagation();
		}
	}, true);

	function record(type) {
		return function (e) {
			var t = e.target;
			if (t && t.closest && t.closest('.kd-back')) {
				return;
			}
			if (!replaying) {
				answers = null; // a fresh user action never inherits an old answer
			}
			lastEv = { type: type, target: t, submitter: e.submitter || null, t: Date.now() };
		};
	}
	['click', 'submit', 'change'].forEach(function (t) {
		doc.addEventListener(t, record(t), true);
	});

	function clickable(el) {
		while (el && typeof el.click !== 'function') {
			el = el.parentNode;
		}
		return el;
	}

	function replay(e) {
		var my = ++gen;
		needed = false;
		replaying = true;
		try {
			if (e.type === 'submit') {
				var f = e.target;
				if (f && typeof f.requestSubmit === 'function') {
					f.requestSubmit(e.submitter || undefined);
				} else if (f) {
					f.submit();
				}
			} else if (e.type === 'change') {
				e.target.dispatchEvent(new win.Event('change', { bubbles: true }));
			} else {
				var c = clickable(e.target);
				if (c) {
					c.click();
				}
			}
		} finally {
			replaying = false;
			// javascript: links run their code a moment after click(); keep the answers a little
			win.setTimeout(function () {
				if (gen === my && !needed) {
					answers = null;
				}
			}, 800);
		}
	}

	function dialogConfirm(msg) {
		msg = msg === undefined || msg === null ? '' : String(msg);
		if (answers && Object.prototype.hasOwnProperty.call(answers, msg)) {
			return answers[msg];
		}
		var e = lastEv;
		if (!doc.body || !e || !e.target || !e.target.isConnected || Date.now() - e.t > 4000) {
			return nativeConfirm.call(win, msg);
		}
		needed = true;
		open({
			type: 'confirm',
			message: msg,
			onClose: function (res) {
				answers = answers || {};
				answers[msg] = !!res;
				replay(e);
			}
		});
		// Stop the handler here: returning false would run its "no" branch (some submit with
		// "off") before the user has answered. preventDefault keeps links/submits from going on.
		try {
			if (win.event && typeof win.event.preventDefault === 'function') {
				win.event.preventDefault();
			}
		} catch (x) { /* ignore */ }
		throw ABORT;
	}

	win.alert = function (msg) {
		open({ type: 'alert', message: msg });
	};
	win.confirm = dialogConfirm;

	// ---- native validation bubbles ("Please fill out this field") ----
	var invalidBusy = false;
	doc.addEventListener('invalid', function (e) {
		var f = e.target;
		e.preventDefault();
		if (invalidBusy || !f) {
			return;
		}
		invalidBusy = true;
		win.setTimeout(function () { invalidBusy = false; }, 400);
		var label = '';
		try {
			label = (f.labels && f.labels[0] && f.labels[0].textContent) || f.getAttribute('title') || f.getAttribute('placeholder') || f.name || '';
		} catch (x) { /* ignore */ }
		label = String(label).replace(/\s+/g, ' ').replace(/[*:]+\s*$/, '').trim();
		open({
			type: 'alert',
			kind: 'warning',
			title: 'Check this field',
			message: (label ? label + '\n' : '') + (f.validationMessage || 'This value is not valid.'),
			onClose: function () {
				try { f.focus(); } catch (y) { /* ignore */ }
			}
		});
	}, true);

	win.KloxoDialog = {
		alert: function (message, opts) {
			var o = opts || {};
			o.type = 'alert';
			o.message = message;
			open(o);
		},
		confirm: function (message, callback, opts) {
			var o = opts || {};
			o.type = 'confirm';
			o.message = message;
			o.onClose = function (r) {
				if (typeof callback === 'function') {
					callback(!!r);
				}
			};
			open(o);
		}
	};
}(window, document));
