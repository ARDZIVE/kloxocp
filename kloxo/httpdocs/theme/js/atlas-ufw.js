/*
 * UFW Firewall: Add Rule and Edit Rule in an Atlas modal on the Port Rules list.
 * Fetches the legacy updateform HTML, shows it in a dialog, POSTs via fetch, then
 * follows the panel redirect stub back to the list (toast + refreshed rules).
 *
 * Copyright (C) 2026 Kloxo CP contributors. GNU Affero General Public License v3 or later.
 */
(function () {
	'use strict';
	var win = window, doc = document;
	if (win.AtlasUfw) { return; }
	win.AtlasUfw = { version: 1 };

	function el(tag, cls) {
		var n = doc.createElement(tag);
		if (cls) { n.className = cls; }
		return n;
	}

	function isFormPage() {
		try {
			var q = new URLSearchParams(win.location.search || '');
			if (q.get('frm_action') !== 'updateform') { return false; }
			var sa = (q.get('frm_subaction') || '').toLowerCase();
			return sa === 'addrule' || sa === 'editrule';
		} catch (e) { return false; }
	}

	function listUrlFromPage() {
		var a = doc.querySelector('.kloxo-ufw a.kloxo-ufw-tool[title="Refresh"]');
		if (a && a.href) { return a.href; }
		return '';
	}

	function redirectFromHtml(html, headers) {
		if (headers && headers.get) {
			var hx = headers.get('X-Kloxo-Redirect');
			if (hx) { return hx.replace(/&amp;/g, '&'); }
		}
		var d = new DOMParser().parseFromString(html, 'text/html');
		var body = d.body;
		if (body) {
			var attr = body.getAttribute('data-kloxo-redirect');
			if (attr) { return attr.replace(/&amp;/g, '&'); }
		}
		var j = d.getElementById('kloxo-redirect-json');
		if (j && j.textContent) {
			try {
				var v = JSON.parse(j.textContent);
				if (typeof v === 'string' && v) { return v; }
			} catch (e) { /* ignore */ }
		}
		var m = html.match(/content="0;URL=([^"]+)"/i);
		if (m) { return m[1].replace(/&amp;/g, '&'); }
		return '';
	}

	function extractFormHost(html) {
		var d = new DOMParser().parseFromString(html, 'text/html');
		var box = d.querySelector('.div_content');
		if (!box) { return null; }
		var host = el('div', 'kloxo-ufw-form-host');
		var skip = 'SCRIPT,STYLE,.verb4,.div_tab_block,.tbl_navigation';
		Array.prototype.forEach.call(box.children, function (ch) {
			if (!ch || ch.nodeType !== 1) { return; }
			if (ch.matches && ch.matches(skip)) { return; }
			host.appendChild(ch.cloneNode(true));
		});
		var form = host.querySelector('form');
		if (!form) { return null; }
		return host;
	}

	function titleForUrl(url) {
		if (/frm_subaction=editrule/i.test(url) || /sa=editrule/.test(url)) { return 'Edit Rule'; }
		return 'Add Rule';
	}

	var modal = null, backdrop = null, lastFocus = null;

	function closeModal() {
		if (modal && modal.parentNode) { modal.parentNode.removeChild(modal); }
		if (backdrop && backdrop.parentNode) { backdrop.parentNode.removeChild(backdrop); }
		modal = null;
		backdrop = null;
		doc.documentElement.classList.remove('at-ufw-modal-on');
		if (lastFocus && lastFocus.focus) {
			try { lastFocus.focus(); } catch (e) { /* gone */ }
		}
	}

	function openModalShell(title) {
		closeModal();
		lastFocus = doc.activeElement;
		backdrop = el('div', 'kloxo-ufw-modal-backdrop');
		backdrop.addEventListener('mousedown', function (e) {
			if (e.target === backdrop) { closeModal(); }
		});
		modal = el('div', 'kloxo-ufw-modal at-modal at-center on');
		modal.setAttribute('role', 'dialog');
		modal.setAttribute('aria-modal', 'true');
		var card = el('div', 'at-card kloxo-ufw-modal-card');
		var head = el('div', 'at-dlg-h');
		var h2 = el('h2', '');
		h2.id = 'kloxo-ufw-modal-title';
		h2.textContent = title;
		var x = el('button', 'at-ib');
		x.type = 'button';
		x.setAttribute('aria-label', 'Close');
		x.textContent = '\u00d7';
		x.addEventListener('click', closeModal);
		head.appendChild(h2);
		head.appendChild(x);
		var body = el('div', 'at-dlg-b kloxo-ufw-modal-body');
		card.appendChild(head);
		card.appendChild(body);
		modal.appendChild(card);
		modal.setAttribute('aria-labelledby', 'kloxo-ufw-modal-title');
		doc.body.appendChild(backdrop);
		doc.body.appendChild(modal);
		doc.documentElement.classList.add('at-ufw-modal-on');
		return body;
	}

	function wireForm(form) {
		form.addEventListener('submit', function (ev) {
			ev.preventDefault();
			var busy = win.KloxoBusy;
			if (busy && busy.show) { busy.show('Saving rule\u2026'); }
			var action = form.getAttribute('action') || '/display.php';
			fetch(action, { method: 'POST', body: new FormData(form), credentials: 'same-origin' })
				.then(function (res) {
					return res.text().then(function (html) {
						return redirectFromHtml(html, res.headers);
					});
				})
				.then(function (url) {
					closeModal();
					if (url) {
						win.location.replace(url);
					} else {
						win.location.reload();
					}
				})
				.catch(function () {
					if (win.KloxoToast && win.KloxoToast.show) {
						win.KloxoToast.show('Could not save the rule. Try again.', 'error');
					} else if (win.alert) {
						win.alert('Could not save the rule. Try again.');
					}
				})
				.finally(function () {
					if (busy && busy.hide) { busy.hide(); }
				});
		});
	}

	function openRuleForm(url) {
		if (!url || !doc.body.classList.contains('atlas')) { return; }
		var body = openModalShell(titleForUrl(url));
		body.textContent = 'Loading\u2026';
		fetch(url, { credentials: 'same-origin', headers: { Accept: 'text/html' } })
			.then(function (res) {
				if (!res.ok) { throw new Error('http'); }
				return res.text();
			})
			.then(function (html) {
				var host = extractFormHost(html);
				if (!host) { throw new Error('form'); }
				body.textContent = '';
				body.appendChild(host);
				var form = body.querySelector('form');
				if (!form) { throw new Error('form'); }
				wireForm(form);
				var first = form.querySelector('select, input:not([type="hidden"]):not([type="submit"]), textarea');
				if (first && first.focus) { win.setTimeout(function () { try { first.focus(); } catch (e) { /* ignore */ } }, 30); }
			})
			.catch(function () {
				body.textContent = '';
				var p = el('p', 'kloxo-ufw-modal-err');
				p.textContent = 'Could not load the form. Open the list page and try again.';
				body.appendChild(p);
				var retry = el('a', 'at-x at-primary');
				retry.href = url;
				retry.textContent = 'Open form page';
				retry.addEventListener('click', function () { closeModal(); });
				var foot = el('div', 'at-dlg-f');
				foot.appendChild(retry);
				body.appendChild(foot);
			});
	}

	function onListClick(ev) {
		var t = ev.target && ev.target.closest
			? ev.target.closest('a.kloxo-ufw-open-add, a.kloxo-ufw-open-edit') : null;
		if (!t || !doc.querySelector('.kloxo-ufw #ufw_rules_table')) { return; }
		if (!doc.body.classList.contains('atlas')) { return; }
		ev.preventDefault();
		openRuleForm(t.href);
	}

	function leaveStandaloneFormPage() {
		if (!doc.body.classList.contains('atlas') || !isFormPage()) { return false; }
		var list = listUrlFromPage();
		if (!list) {
			try {
				var q = new URLSearchParams(win.location.search || '');
				var parts = [];
				var i = 0;
				while (q.get('frm_o_o[' + i + '][class]')) {
					parts.push('frm_o_o[' + i + '][class]=' + encodeURIComponent(q.get('frm_o_o[' + i + '][class]') || ''));
					parts.push('frm_o_o[' + i + '][nname]=' + encodeURIComponent(q.get('frm_o_o[' + i + '][nname]') || ''));
					i++;
				}
				list = '/display.php?frm_action=show&' + parts.join('&');
			} catch (e) { return false; }
		}
		try {
			win.sessionStorage.setItem('kloxo-ufw-pending', JSON.stringify({
				url: win.location.pathname + win.location.search
			}));
		} catch (e) { /* ignore */ }
		win.location.replace(list);
		return true;
	}

	function consumePending() {
		var raw;
		try { raw = win.sessionStorage.getItem('kloxo-ufw-pending'); } catch (e) { raw = null; }
		if (!raw) { return; }
		try { win.sessionStorage.removeItem('kloxo-ufw-pending'); } catch (e) { /* ignore */ }
		var p;
		try { p = JSON.parse(raw); } catch (e) { return; }
		if (p && p.url) { win.setTimeout(function () { openRuleForm(p.url); }, 120); }
	}

	function init() {
		if (!doc.body || !doc.body.classList.contains('atlas')) { return; }
		if (leaveStandaloneFormPage()) { return; }
		var root = doc.querySelector('.kloxo-ufw');
		if (!root) { return; }
		root.addEventListener('click', onListClick);
		consumePending();
	}

	doc.addEventListener('keydown', function (e) {
		if (e.key === 'Escape' && modal) {
			e.preventDefault();
			closeModal();
		}
	});

	if (doc.readyState === 'loading') {
		doc.addEventListener('DOMContentLoaded', function () { win.setTimeout(init, 0); });
	} else {
		win.setTimeout(init, 0);
	}
})();