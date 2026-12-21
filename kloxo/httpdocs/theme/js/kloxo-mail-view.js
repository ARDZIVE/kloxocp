/*
 * Spam Training: click a message to open it in a modal with four tabs.
 * Details (From, To, Date, Return-Path, Message-ID, Mailbox), the header
 * text, the message in plain text, and the HTML body. Every mail field is
 * inserted with textContent. HTML is shown only inside a sandboxed iframe.
 * The server already strips scripts, images, remote loads and event handlers.
 */
(function (win, doc) {
	'use strict';

	if (win.KloxoMailView) {
		return;
	}

	var open = false;
	var lastFocus = null;
	var TABS = [
		{ id: 'details', label: 'Details' },
		{ id: 'headers', label: 'Headers' },
		{ id: 'text', label: 'Text' },
		{ id: 'html', label: 'HTML' }
	];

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
		var wrap = el('div', 'kmv-row');
		wrap.appendChild(el('div', 'kmv-k', label));
		wrap.appendChild(el('div', 'kmv-v', value ? String(value) : '—'));
		return wrap;
	}

	function headerText(data) {
		if (data && data.header_text) {
			return String(data.header_text);
		}
		if (!data || !data.headers || !data.headers.length) {
			return '';
		}
		var lines = [];
		data.headers.forEach(function (h) {
			lines.push(String(h.name || '') + ': ' + String(h.value || ''));
		});
		return lines.join('\n');
	}

	function htmlSafe(html) {
		var s = String(html || '');
		return s !== '' && !/<script/i.test(s) && !/\son[a-z]+\s*=/i.test(s)
			&& !/<img\b/i.test(s) && !/\s(?:href|src)\s*=/i.test(s);
	}

	function showTab(box, id) {
		var tabs = box.querySelectorAll('.kmv-tab');
		var panels = box.querySelectorAll('.kmv-panel');
		for (var i = 0; i < tabs.length; i++) {
			var on = tabs[i].getAttribute('data-tab') === id;
			tabs[i].setAttribute('aria-selected', on ? 'true' : 'false');
			tabs[i].tabIndex = on ? 0 : -1;
			if (on) {
				tabs[i].classList.add('is-on');
			} else {
				tabs[i].classList.remove('is-on');
			}
		}
		for (var j = 0; j < panels.length; j++) {
			panels[j].hidden = panels[j].getAttribute('data-tab') !== id;
		}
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

		var tablist = el('div', 'kmv-tabs');
		tablist.setAttribute('role', 'tablist');
		TABS.forEach(function (tab, idx) {
			var btn = el('button', 'kmv-tab' + (idx === 0 ? ' is-on' : ''), tab.label);
			btn.type = 'button';
			btn.setAttribute('role', 'tab');
			btn.setAttribute('data-tab', tab.id);
			btn.setAttribute('aria-selected', idx === 0 ? 'true' : 'false');
			btn.tabIndex = idx === 0 ? 0 : -1;
			btn.addEventListener('click', function () {
				showTab(box, tab.id);
			});
			tablist.appendChild(btn);
		});
		body.appendChild(tablist);

		var details = el('div', 'kmv-panel');
		details.setAttribute('role', 'tabpanel');
		details.setAttribute('data-tab', 'details');
		var fields = el('div', 'kmv-fields');
		[['From', data.from], ['To', data.to], ['Date', data.date],
			['Return-Path', data.return_path], ['Message-ID', data.message_id],
			['Mailbox', data.mailbox]].forEach(function (pair) {
			fields.appendChild(row(pair[0], pair[1]));
		});
		details.appendChild(fields);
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
			details.appendChild(att);
		}
		body.appendChild(details);

		var headers = el('div', 'kmv-panel');
		headers.setAttribute('role', 'tabpanel');
		headers.setAttribute('data-tab', 'headers');
		headers.hidden = true;
		var hp = el('pre', 'kmv-text');
		hp.textContent = headerText(data) || '(no headers)';
		headers.appendChild(hp);
		body.appendChild(headers);

		var textPanel = el('div', 'kmv-panel');
		textPanel.setAttribute('role', 'tabpanel');
		textPanel.setAttribute('data-tab', 'text');
		textPanel.hidden = true;
		var tp = el('pre', 'kmv-text');
		tp.textContent = data.text || '(empty message)';
		textPanel.appendChild(tp);
		body.appendChild(textPanel);

		var htmlPanel = el('div', 'kmv-panel');
		htmlPanel.setAttribute('role', 'tabpanel');
		htmlPanel.setAttribute('data-tab', 'html');
		htmlPanel.hidden = true;
		if (htmlSafe(data.html)) {
			var frame = doc.createElement('iframe');
			frame.className = 'kmv-html';
			frame.setAttribute('sandbox', '');
			frame.setAttribute('referrerpolicy', 'no-referrer');
			frame.setAttribute('title', 'HTML');
			frame.srcdoc = '<!DOCTYPE html><html><head><meta charset="utf-8">'
				+ '<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'">'
				+ '</head><body>' + String(data.html) + '</body></html>';
			htmlPanel.appendChild(frame);
		} else {
			htmlPanel.appendChild(el('p', 'kmv-note', 'This message has no HTML body.'));
		}
		body.appendChild(htmlPanel);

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
		if (!open) {
			return;
		}
		if (ev.key === 'Escape') {
			closeModal();
			return;
		}
		if (ev.key !== 'ArrowLeft' && ev.key !== 'ArrowRight') {
			return;
		}
		var box = doc.getElementById('kloxo-mail-modal');
		if (!box) {
			return;
		}
		var tabs = box.querySelectorAll('.kmv-tab');
		if (!tabs.length) {
			return;
		}
		var cur = 0;
		for (var i = 0; i < tabs.length; i++) {
			if (tabs[i].getAttribute('aria-selected') === 'true') {
				cur = i;
			}
		}
		var next = ev.key === 'ArrowRight' ? (cur + 1) % tabs.length : (cur + tabs.length - 1) % tabs.length;
		showTab(box, tabs[next].getAttribute('data-tab'));
		tabs[next].focus();
		ev.preventDefault();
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
