/*
 * Atlas "Notifications": list filters on the board, modal message view,
 * and deep-link open via #kloxo-notify-open.
 *
 * Copyright (C) 2026 Kloxo CP contributors. GNU Affero General Public License v3 or later.
 */
(function () {
	'use strict';
	var win = window, doc = document;
	if (win.AtlasNotify) { return; }

	function clean(s) { return String(s == null ? '' : s).replace(/\s+/g, ' ').trim(); }

	function consumedOn() {
		return /(?:\?|&)frm_consumedlogin=true(?:&|$)/.test(win.location.search || '');
	}
	function notifyUrl(path) {
		if (!consumedOn()) { return path; }
		return path + (path.indexOf('?') >= 0 ? '&' : '?') + 'frm_consumedlogin=true';
	}

	function el(tag, cls, text) {
		var n = doc.createElement(tag);
		if (cls) { n.className = cls; }
		if (text != null && text !== '') { n.textContent = text; }
		return n;
	}

	var modal = null;
	var modalBusy = false;
	var lastFocus = null;

	function closeModal() {
		if (!modal) { return; }
		modal.classList.remove('on');
		if (lastFocus && lastFocus.focus) {
			try { lastFocus.focus(); } catch (e) { /* gone */ }
		}
	}

	function ensureModal() {
		if (modal) { return modal; }
		modal = el('div', 'at-modal at-center kloxo-notify-modal');
		modal.setAttribute('role', 'dialog');
		modal.setAttribute('aria-modal', 'true');
		modal.setAttribute('aria-label', 'Notification');
		modal.innerHTML = ''
			+ '<div class="knf-card" role="document">'
			+ '<header class="knf-head">'
			+ '<h2 class="knf-title">Notification</h2>'
			+ '<button type="button" class="knf-x" aria-label="Close">&times;</button>'
			+ '</header>'
			+ '<div class="knf-body">'
			+ '<div class="knf-badges"></div>'
			+ '<h3 class="knf-subj"></h3>'
			+ '<time class="knf-when"></time>'
			+ '<div class="knf-text"></div>'
			+ '<div class="knf-links">'
			+ '<a class="knf-kind-all" href="#"></a>'
			+ '<a class="knf-go" href="#"></a>'
			+ '</div>'
			+ '</div>'
			+ '<p class="knf-wait" hidden>Loading…</p>'
			+ '</div>';
		modal.querySelector('.knf-x').addEventListener('click', closeModal);
		modal.addEventListener('mousedown', function (e) {
			if (e.target === modal) { closeModal(); }
		});
		doc.body.appendChild(modal);
		doc.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && modal && modal.classList.contains('on')) {
				closeModal();
			}
		});
		return modal;
	}

	function setBusy(on) {
		var m = ensureModal();
		var body = m.querySelector('.knf-body');
		var wait = m.querySelector('.knf-wait');
		if (body) { body.hidden = !!on; }
		if (wait) { wait.hidden = !on; }
	}

	function paintModal(data) {
		var m = ensureModal();
		var card = m.querySelector('.knf-card');
		var kind = data.kind || 'ticketadd';
		var group = data.group || 'ticket';
		if (card) {
			card.className = 'knf-card nf-k-' + kind + ' nf-g-' + group;
		}
		var badges = m.querySelector('.knf-badges');
		if (badges) {
			badges.textContent = '';
			badges.appendChild(el('span', 'nf-pill nf-pill-' + kind, data.kind_label || ''));
			badges.appendChild(el('span', 'nf-pill nf-pill-src nf-pill-src-' + group, data.source_label || ''));
		}
		var subj = m.querySelector('.knf-subj');
		if (subj) { subj.textContent = data.title || ''; }
		var when = m.querySelector('.knf-when');
		if (when) {
			when.textContent = data.when || '';
			when.hidden = !data.when;
		}
		var text = m.querySelector('.knf-text');
		if (text) {
			text.textContent = '';
			var body = clean(data.body || '');
			if (body !== '') {
				body.split('\n').forEach(function (line) {
					text.appendChild(el('p', '', line));
				});
			} else {
				text.appendChild(el('p', 'knf-empty', 'No extra details.'));
			}
		}
		var kindAll = m.querySelector('.knf-kind-all');
		if (kindAll) {
			kindAll.textContent = data.kind_all_label || '';
			kindAll.href = data.kind_all_href || '#';
			kindAll.hidden = !data.kind_all_href;
		}
		var go = m.querySelector('.knf-go');
		if (go) {
			go.textContent = data.related_label || '';
			go.href = data.related_href || '#';
			go.hidden = !data.related_href;
		}
		setBusy(false);
	}

	function refreshRowRead(id) {
		var row = doc.querySelector('.nf-item[data-unread="1"] a[data-notify-id="' + id + '"]');
		if (row) {
			var art = row.closest('.nf-item');
			if (art) {
				art.setAttribute('data-unread', '0');
				art.classList.remove('nf-unread');
				var pill = art.querySelector('.nf-new-pill');
				if (pill) { pill.remove(); }
			}
		}
	}

	function openById(id, options) {
		id = parseInt(String(id), 10);
		if (id < 1 || modalBusy) { return; }
		options = options || {};
		modalBusy = true;
		lastFocus = doc.activeElement;
		var m = ensureModal();
		m.classList.add('on');
		setBusy(true);
		if (options.closeDrop && typeof win.AtlasNotifyCloseDrop === 'function') {
			win.AtlasNotifyCloseDrop();
		} else {
			var drop = doc.querySelector('.at-notify-drop.on');
			if (drop) { drop.classList.remove('on'); }
		}
		win.fetch(notifyUrl('/theme/lbin/notify-view.php?id=' + encodeURIComponent(String(id))), {
			credentials: 'same-origin',
			headers: { Accept: 'application/json' }
		}).then(function (res) { return res.json(); }).then(function (data) {
			modalBusy = false;
			if (!data || !data.ok) {
				closeModal();
				return;
			}
			paintModal(data);
			refreshRowRead(id);
			if (typeof win.loadNotify === 'function') {
				win.loadNotify();
			}
			var x = m.querySelector('.knf-x');
			if (x) { x.focus(); }
		}).catch(function () {
			modalBusy = false;
			closeModal();
		});
	}

	function onNotifyClick(e) {
		var t = e.target.closest('[data-notify-id]');
		if (!t) { return; }
		e.preventDefault();
		openById(t.getAttribute('data-notify-id'), { closeDrop: true });
	}

	function bootBoard() {
		var board = doc.getElementById('kloxo-notify-board');
		if (!board || board.getAttribute('data-nf-ready') === '1') { return; }
		board.setAttribute('data-nf-ready', '1');
		var segs = board.querySelectorAll('.nf-seg-b');
		var search = board.querySelector('.nf-search input');
		var items = board.querySelectorAll('.nf-item');
		var groups = board.querySelectorAll('.nf-group');
		var miss = board.querySelector('.nf-empty-filter');
		var cur = 'all';

		function apply() {
			var q = search ? clean(search.value).toLowerCase() : '';
			var shown = 0;
			var seen = {};
			Array.prototype.forEach.call(items, function (row) {
				var unread = row.getAttribute('data-unread') === '1';
				var group = row.getAttribute('data-group') || '';
				var hay = (row.getAttribute('data-hay') || '').toLowerCase();
				var ok = (cur === 'all')
					|| (cur === 'unread' && unread)
					|| (cur === 'ticket' && group === 'ticket')
					|| (cur === 'account' && group === 'account');
				if (ok && q !== '' && hay.indexOf(q) < 0) { ok = false; }
				row.hidden = !ok;
				if (ok) {
					shown++;
					seen[row.getAttribute('data-bucket') || ''] = true;
				}
			});
			Array.prototype.forEach.call(groups, function (g) {
				g.hidden = !seen[g.getAttribute('data-group') || ''];
			});
			if (miss) { miss.hidden = shown !== 0 || items.length === 0; }
		}

		Array.prototype.forEach.call(segs, function (btn) {
			btn.addEventListener('click', function () {
				cur = btn.getAttribute('data-f') || 'all';
				Array.prototype.forEach.call(segs, function (b) {
					b.classList.toggle('nf-seg-on', b === btn);
				});
				apply();
			});
		});
		if (search) {
			search.addEventListener('input', apply);
		}
	}

	function bootOpen() {
		var node = doc.getElementById('kloxo-notify-open');
		if (!node) { return; }
		var id = parseInt(clean(node.textContent), 10);
		if (id > 0) {
			win.setTimeout(function () { openById(id); }, 120);
		}
	}

	function boot() {
		doc.addEventListener('click', onNotifyClick);
		bootBoard();
		bootOpen();
	}

	win.AtlasNotify = {
		version: 2,
		open: openById,
		close: closeModal
	};

	if (doc.readyState === 'loading') {
		doc.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();