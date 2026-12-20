/*
 * Spam Training: click a message to open it in a modal.
 * Every mail field is inserted with textContent. HTML, when present, is shown
 * only inside a sandboxed iframe. The server already strips scripts, remote
 * loads and event handlers.
 */
(function (win, doc) {
	'use strict';

	if (win.KloxoMailView) {
		return;
	}

	var open = false;
	var lastFocus = null;

	function onSpamList() {
		var c = doc.querySelector('input[name="frm_o_cname"]');
		if (c && String(c.value) === 'mailcontent') {
			return true;
		}
		return /(?:\?|&)(?:frm_o_cname|c)=mailcontent(?:&|$)/.test(String(win.location.search || ''))
			|| /mailcontent/.test(String(win.location.search || ''));
	}

	function mailboxName() {
		var inputs = doc.querySelectorAll('input[name^="frm_o_o["]');
		var found = '';
		for (var i = 0; i < inputs.length; i++) {
			var name = inputs[i].getAttribute('name') || '';
			if (/\[class\]$/.test(name) && String(inputs[i].value) === 'mailaccount') {
				var n = doc.querySelector('input[name="' + name.replace('[class]', '[nname]') + '"]');
				if (n && n.value) {
					found = String(n.value);
				}
			}
		}
		if (found) {
			return found;
		}
		var m = String(win.location.search || '').match(/mailaccount[^&]*nname(?:%5D|\])=([^&]+)/i);
		return m ? decodeURIComponent(m[1].replace(/\+/g, ' ')) : '';
	}

	function fileFromHref(href) {
		var u;
		try {
			u = new URL(String(href || ''), win.location.origin);
		} catch (e) {
			return '';
		}
		for (var i = 0; i < 8; i++) {
			var cls = u.searchParams.get('frm_o_o[' + i + '][class]');
			var nname = u.searchParams.get('frm_o_o[' + i + '][nname]');
			if (cls === 'mailcontent' && nname) {
				return nname;
			}
		}
		return '';
	}

	function isMailLink(a) {
		if (!a || a.tagName !== 'A') {
			return false;
		}
		var href = a.getAttribute('href') || '';
		return href.indexOf('mailcontent') !== -1
			&& (href.indexOf('frm_action=show') !== -1 || href.indexOf('a=show') !== -1);
	}

	function markLinks() {
		if (!onSpamList()) {
			return;
		}
		var links = doc.querySelectorAll('a[href*="mailcontent"]');
		for (var i = 0; i < links.length; i++) {
			if (isMailLink(links[i])) {
				links[i].setAttribute('data-kloxo-nobusy', '1');
				links[i].setAttribute('data-kloxo-mail', '1');
			}
		}
	}

	function el(tag, cls, text) {
		var n = doc.createElement(tag);
		if (cls) {
			n.className = cls;
		}
		if (text != null) {
			n.textContent = String(text);
		}
		return n;
	}

	function closeModal() {
		var box = doc.getElementById('kloxo-mail-modal');
		if (box && box.parentNode) {
			box.parentNode.removeChild(box);
		}
		open = false;
		if (lastFocus && typeof lastFocus.focus === 'function') {
			try { lastFocus.focus(); } catch (e) {}
		}
		lastFocus = null;
	}

	function row(label, value) {
		if (!value) {
			return null;
		}
		var wrap = el('div', 'kmv-row');
		wrap.appendChild(el('div', 'kmv-k', label));
		wrap.appendChild(el('div', 'kmv-v', value));
		return wrap;
	}

	function paint(data) {
		var box = doc.getElementById('kloxo-mail-modal');
		if (!box) {
			return;
		}
		var body = box.querySelector('.kmv-body');
		if (!body) {
			return;
		}
		body.textContent = '';
		if (!data || !data.ok) {
			body.appendChild(el('p', 'kmv-err', 'This message could not be opened.'));
			return;
		}
		var title = box.querySelector('.kmv-title');
		if (title) {
			title.textContent = data.subject || '[no subject]';
		}
		var fields = el('div', 'kmv-fields');
		[['From', data.from], ['To', data.to], ['Cc', data.cc], ['Bcc', data.bcc],
			['Reply-To', data.reply_to], ['Date', data.date], ['Return-Path', data.return_path],
			['Message-ID', data.message_id], ['Mailbox', data.mailbox]].forEach(function (pair) {
			var r = row(pair[0], pair[1]);
			if (r) {
				fields.appendChild(r);
			}
		});
		body.appendChild(fields);

		if (data.attachments && data.attachments.length) {
			var att = el('div', 'kmv-att');
			att.appendChild(el('div', 'kmv-h', 'Attachments'));
			var ul = el('ul', 'kmv-att-list');
			data.attachments.forEach(function (a) {
				var li = el('li');
				li.textContent = String(a.name || 'attachment') + ' · ' + String(a.type || '') + ' · ' + String(a.size || 0) + ' bytes';
				ul.appendChild(li);
			});
			att.appendChild(ul);
			body.appendChild(att);
		}

		body.appendChild(el('div', 'kmv-h', 'Message'));
		var pre = el('pre', 'kmv-text');
		pre.textContent = data.text || '(empty message)';
		body.appendChild(pre);

		if (data.html && !/<script/i.test(String(data.html)) && !/\son[a-z]+\s*=/i.test(String(data.html))) {
			body.appendChild(el('div', 'kmv-h', 'HTML preview (scripts and remote content blocked)'));
			var frame = doc.createElement('iframe');
			frame.className = 'kmv-html';
			frame.setAttribute('sandbox', '');
			frame.setAttribute('referrerpolicy', 'no-referrer');
			frame.setAttribute('title', 'HTML preview');
			frame.srcdoc = '<!DOCTYPE html><html><head><meta charset="utf-8">'
				+ '<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'; img-src data:;">'
				+ '</head><body>' + String(data.html) + '</body></html>';
			body.appendChild(frame);
		}

		if (data.headers && data.headers.length) {
			var det = doc.createElement('details');
			det.className = 'kmv-headers';
			var sum = doc.createElement('summary');
			sum.textContent = 'All headers';
			det.appendChild(sum);
			var hp = el('pre', 'kmv-text');
			var lines = [];
			data.headers.forEach(function (h) {
				lines.push(String(h.name || '') + ': ' + String(h.value || ''));
			});
			hp.textContent = lines.join('\n');
			det.appendChild(hp);
			body.appendChild(det);
		}
		if (data.truncated) {
			body.appendChild(el('p', 'kmv-note', 'This message was truncated for display.'));
		}
	}

	function showShell() {
		closeModal();
		lastFocus = doc.activeElement;
		var back = el('div', 'kloxo-mail-modal');
		back.id = 'kloxo-mail-modal';
		back.setAttribute('role', 'dialog');
		back.setAttribute('aria-modal', 'true');
		var card = el('div', 'kmv-card');
		var head = el('div', 'kmv-head');
		head.appendChild(el('h2', 'kmv-title', 'Message'));
		var x = el('button', 'kmv-x', 'Close');
		x.type = 'button';
		x.addEventListener('click', closeModal);
		head.appendChild(x);
		card.appendChild(head);
		var body = el('div', 'kmv-body');
		body.appendChild(el('p', 'kmv-note', 'Opening message…'));
		card.appendChild(body);
		back.appendChild(card);
		back.addEventListener('click', function (ev) {
			if (ev.target === back) {
				closeModal();
			}
		});
		doc.body.appendChild(back);
		open = true;
		x.focus();
	}

	function load(file) {
		var mailbox = mailboxName();
		if (!mailbox || !file) {
			paint({ ok: false });
			return;
		}
		var url = '/theme/lbin/mail-view.php?mailbox=' + encodeURIComponent(mailbox)
			+ '&file=' + encodeURIComponent(file);
		var token = (typeof win.kloxoCsrfToken === 'string') ? win.kloxoCsrfToken : '';
		win.fetch(url, {
			credentials: 'same-origin',
			headers: { 'X-Kloxo-Token': token, 'Accept': 'application/json' }
		}).then(function (r) {
			return r.json();
		}).then(function (data) {
			paint(data);
		}).catch(function () {
			paint({ ok: false });
		});
	}

	function onClick(ev) {
		if (!onSpamList()) {
			return;
		}
		var a = ev.target;
		while (a && a !== doc && a.tagName !== 'A') {
			a = a.parentNode;
		}
		if (!isMailLink(a)) {
			return;
		}
		var file = fileFromHref(a.getAttribute('href') || '');
		if (!file) {
			return;
		}
		ev.preventDefault();
		ev.stopPropagation();
		showShell();
		load(file);
	}

	function onKey(ev) {
		if (open && ev.key === 'Escape') {
			closeModal();
		}
	}

	function boot() {
		markLinks();
	}

	doc.addEventListener('click', onClick, true);
	doc.addEventListener('keydown', onKey);
	if (doc.readyState === 'loading') {
		doc.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}

	win.KloxoMailView = { close: closeModal, paint: paint };
})(window, document);
