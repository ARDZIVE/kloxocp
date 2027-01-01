/*
 * Atlas "Notifications": All / Unread / Tickets / Accounts filters and search
 * on the board printed by KloxoNotifyInbox::printPage. Server text stays in
 * the DOM; this file only shows or hides rows.
 *
 * Copyright (C) 2026 Kloxo CP contributors. GNU Affero General Public License v3 or later.
 */
(function () {
	'use strict';
	var win = window, doc = document;
	if (win.AtlasNotify) { return; }
	win.AtlasNotify = { version: 1 };

	function clean(s) { return String(s == null ? '' : s).replace(/\s+/g, ' ').trim(); }

	function boot() {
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

	if (doc.readyState === 'loading') {
		doc.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
