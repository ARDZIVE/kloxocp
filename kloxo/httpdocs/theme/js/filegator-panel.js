/*
 * Keep the File Manager frame on the same light or dark theme as the panel,
 * and page a long folder listing.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */
(function () {
	var PAGE_SIZES = [10, 20, 40, 80];
	var DEFAULT_SIZE = 20;
	var STORE_KEY = 'kloxo.fm.pagesize';
	var page = 1;
	var pageSize = DEFAULT_SIZE;
	var folder = '';
	var applying = false;
	var scheduled = false;
	var trimming = false;

	function syncTheme() {
		var theme = null;
		try {
			if (window.parent && window.parent !== window) {
				theme = window.parent.document.documentElement.getAttribute('data-theme');
			}
		} catch (e) {
			theme = null;
		}
		var root = document.documentElement;
		if (theme === 'light' || theme === 'dark') {
			root.setAttribute('data-theme', theme);
		} else {
			root.removeAttribute('data-theme');
		}
	}

	function readSize() {
		var raw = '';
		try {
			raw = sessionStorage.getItem(STORE_KEY) || '';
		} catch (e) {
			raw = '';
		}
		if (raw === 'all') {
			return 0;
		}
		var n = parseInt(raw, 10);
		if (PAGE_SIZES.indexOf(n) !== -1) {
			return n;
		}
		return DEFAULT_SIZE;
	}

	function saveSize(size) {
		try {
			sessionStorage.setItem(STORE_KEY, size === 0 ? 'all' : String(size));
		} catch (e) {}
	}

	function folderKey() {
		return window.location.hash || '/';
	}

	function hideUndoRows() {
		var body = document.querySelector('.file-table tbody');
		if (!body) {
			return;
		}
		Array.prototype.forEach.call(body.querySelectorAll('tr'), function (row) {
			var box = row.querySelector('.row-check');
			var path = box ? (box.getAttribute('data-path') || '') : '';
			var name = row.querySelector('.file-name');
			var label = name ? String(name.textContent || '').replace(/\s+/g, ' ').trim() : '';
			var undo = path === '/.kloxo-undo' || path.indexOf('/.kloxo-undo/') === 0 || label === '.kloxo-undo';
			row.classList.toggle('kloxo-undo-row', undo);
			if (undo) {
				row.hidden = true;
			}
		});
		syncListingCount();
		hideUndoTree();
	}

	function hideUndoTree() {
		Array.prototype.forEach.call(document.querySelectorAll('.tree-name[data-path]'), function (el) {
			var path = el.getAttribute('data-path') || '';
			var node = el.closest('.tree-node');
			if (!node) {
				return;
			}
			var undo = path === '/.kloxo-undo' || path.indexOf('/.kloxo-undo/') === 0;
			node.classList.toggle('kloxo-undo-node', undo);
			node.hidden = undo;
		});
	}

	function syncListingCount() {
		var el = document.getElementById('listing-count');
		if (!el || !document.querySelector('.file-table tbody tr.kloxo-undo-row')) {
			return;
		}
		var text = String(el.textContent || '');
		var match = text.match(/^(.*\D)(\d+)\s*$/);
		var shown = itemRows().length;
		if (match && parseInt(match[2], 10) !== shown) {
			el.textContent = match[1] + String(shown);
		}
	}

	function table() {
		return document.querySelector('.file-table');
	}

	function itemRows() {
		var body = document.querySelector('.file-table tbody');
		if (!body) {
			return [];
		}
		return Array.prototype.filter.call(body.querySelectorAll('tr'), function (row) {
			return !row.classList.contains('is-back') && !row.classList.contains('kloxo-undo-row');
		});
	}

	function visibleChecks() {
		return itemRows().filter(function (row) {
			return !row.classList.contains('kloxo-page-off');
		}).map(function (row) {
			return row.querySelector('.row-check');
		}).filter(Boolean);
	}

	function pageCount(total) {
		if (pageSize === 0 || total <= pageSize) {
			return 1;
		}
		return Math.ceil(total / pageSize);
	}

	function clearSelection() {
		var boxes = document.querySelectorAll('.file-table .row-check');
		for (var i = 0; i < boxes.length; i++) {
			if (boxes[i].checked) {
				boxes[i].checked = false;
				boxes[i].dispatchEvent(new Event('change', { bubbles: true }));
			}
		}
		var all = document.getElementById('select-all');
		if (all) {
			all.checked = false;
			all.indeterminate = false;
		}
	}

	function syncPageSelectAll() {
		var box = document.getElementById('select-all');
		if (!box) {
			return;
		}
		var rows = visibleChecks();
		var n = 0;
		for (var i = 0; i < rows.length; i++) {
			if (rows[i].checked) {
				n++;
			}
		}
		box.checked = rows.length > 0 && n === rows.length;
		box.indeterminate = n > 0 && n < rows.length;
	}

	function trimHiddenSelection() {
		if (trimming) {
			return;
		}
		trimming = true;
		var rows = itemRows();
		for (var i = 0; i < rows.length; i++) {
			if (!rows[i].classList.contains('kloxo-page-off')) {
				continue;
			}
			var box = rows[i].querySelector('.row-check');
			if (box && box.checked) {
				box.checked = false;
				box.dispatchEvent(new Event('change', { bubbles: true }));
			}
		}
		trimming = false;
		syncPageSelectAll();
	}

	function button(label, disabled, onClick) {
		var btn = document.createElement('button');
		btn.type = 'button';
		btn.className = 'button kloxo-fg-pager-btn';
		btn.textContent = label;
		btn.disabled = !!disabled;
		btn.addEventListener('click', onClick);
		return btn;
	}

	function ensurePager() {
		var host = table();
		if (!host || !host.parentNode) {
			return null;
		}
		var pager = document.getElementById('kloxo-fg-pager');
		if (pager) {
			return pager;
		}
		pager = document.createElement('div');
		pager.id = 'kloxo-fg-pager';
		pager.className = 'kloxo-fg-pager';
		pager.hidden = true;

		var sizeLabel = document.createElement('label');
		sizeLabel.className = 'kloxo-fg-pager-size';
		sizeLabel.appendChild(document.createTextNode('Show '));
		var select = document.createElement('select');
		select.id = 'kloxo-fg-pagesize';
		select.setAttribute('aria-label', 'Items per page');
		PAGE_SIZES.forEach(function (n) {
			var opt = document.createElement('option');
			opt.value = String(n);
			opt.textContent = String(n);
			select.appendChild(opt);
		});
		var all = document.createElement('option');
		all.value = 'all';
		all.textContent = 'All';
		select.appendChild(all);
		select.addEventListener('change', function () {
			pageSize = select.value === 'all' ? 0 : parseInt(select.value, 10);
			if (PAGE_SIZES.indexOf(pageSize) === -1 && pageSize !== 0) {
				pageSize = DEFAULT_SIZE;
			}
			saveSize(pageSize);
			page = 1;
			clearSelection();
			applyPage();
		});
		sizeLabel.appendChild(select);
		pager.appendChild(sizeLabel);

		var range = document.createElement('span');
		range.className = 'kloxo-fg-pager-range';
		pager.appendChild(range);

		var nav = document.createElement('div');
		nav.className = 'kloxo-fg-pager-nav';
		pager.appendChild(nav);

		if (host.nextSibling) {
			host.parentNode.insertBefore(pager, host.nextSibling);
		} else {
			host.parentNode.appendChild(pager);
		}
		return pager;
	}

	function paintPager(total, pages) {
		var pager = ensurePager();
		if (!pager) {
			return;
		}
		if (total < 1) {
			pager.hidden = true;
			return;
		}
		pager.hidden = false;
		var select = document.getElementById('kloxo-fg-pagesize');
		if (select) {
			select.value = pageSize === 0 ? 'all' : String(pageSize);
		}
		var start = pageSize === 0 ? 1 : ((page - 1) * pageSize) + 1;
		var end = pageSize === 0 ? total : Math.min(total, page * pageSize);
		var range = pager.querySelector('.kloxo-fg-pager-range');
		if (range) {
			range.textContent = start + '\u2013' + end + ' of ' + total;
		}
		var nav = pager.querySelector('.kloxo-fg-pager-nav');
		if (!nav) {
			return;
		}
		while (nav.firstChild) {
			nav.removeChild(nav.firstChild);
		}
		if (pages < 2) {
			return;
		}
		nav.appendChild(button('Previous', page <= 1, function () {
			goPage(page - 1);
		}));
		var label = document.createElement('span');
		label.className = 'kloxo-fg-pager-page';
		label.textContent = 'Page ' + page + ' of ' + pages;
		nav.appendChild(label);
		nav.appendChild(button('Next', page >= pages, function () {
			goPage(page + 1);
		}));
	}

	function goPage(next) {
		var total = itemRows().length;
		var pages = pageCount(total);
		if (next < 1 || next > pages || next === page) {
			return;
		}
		page = next;
		clearSelection();
		applyPage();
	}

	function applyPage() {
		if (applying) {
			return;
		}
		var host = table();
		if (!host) {
			return;
		}
		applying = true;
		var key = folderKey();
		if (key !== folder) {
			folder = key;
			page = 1;
		}
		hideUndoRows();
		var rows = itemRows();
		var total = rows.length;
		var pages = pageCount(total);
		if (page > pages) {
			page = pages;
		}
		if (page < 1) {
			page = 1;
		}
		var start = pageSize === 0 ? 0 : (page - 1) * pageSize;
		var end = pageSize === 0 ? total : start + pageSize;
		for (var i = 0; i < rows.length; i++) {
			var off = i < start || i >= end;
			rows[i].classList.toggle('kloxo-page-off', off);
			rows[i].hidden = off;
		}
		paintPager(total, pages);
		trimHiddenSelection();
		syncPageSelectAll();
		applying = false;
	}

	function scheduleApply(records) {
		if (scheduled || applying) {
			return;
		}
		if (Object.prototype.toString.call(records) === '[object Array]' && records.length) {
			var useful = false;
			for (var i = 0; i < records.length; i++) {
				var node = records[i] && records[i].target;
				if (node && node.nodeType === 1 && node.closest && node.closest('#kloxo-fg-pager')) {
					continue;
				}
				if (node && node.id === 'kloxo-fg-pager') {
					continue;
				}
				useful = true;
				break;
			}
			if (!useful) {
				return;
			}
		}
		scheduled = true;
		window.requestAnimationFrame(function () {
			scheduled = false;
			applyPage();
		});
	}

	function onSelectAll(ev) {
		var target = ev.target;
		if (!target || target.id !== 'select-all') {
			return;
		}
		ev.stopImmediatePropagation();
		var want = !!target.checked;
		var rows = visibleChecks();
		for (var i = 0; i < rows.length; i++) {
			if (rows[i].checked !== want) {
				rows[i].checked = want;
				rows[i].dispatchEvent(new Event('change', { bubbles: true }));
			}
		}
		window.setTimeout(syncPageSelectAll, 0);
	}

	function onRowChange(ev) {
		var target = ev.target;
		if (!target || !target.classList || !target.classList.contains('row-check')) {
			return;
		}
		window.setTimeout(function () {
			trimHiddenSelection();
			syncPageSelectAll();
		}, 0);
	}

	pageSize = readSize();
	syncTheme();
	try {
		if (window.parent && window.parent !== window) {
			var watch = new MutationObserver(syncTheme);
			watch.observe(window.parent.document.documentElement, {
				attributes: true,
				attributeFilter: ['data-theme']
			});
		}
	} catch (e) {}

	document.addEventListener('change', onSelectAll, true);
	document.addEventListener('change', onRowChange);
	window.addEventListener('hashchange', function () { scheduleApply(); });
	window.addEventListener('popstate', function () { scheduleApply(); });
	['pushState', 'replaceState'].forEach(function (name) {
		var orig = history[name];
		if (typeof orig !== 'function') {
			return;
		}
		history[name] = function () {
			var ret = orig.apply(this, arguments);
			scheduleApply();
			return ret;
		};
	});

	function startPager() {
		applyPage();
		var root = document.body || document.documentElement;
		var listWatch = new MutationObserver(scheduleApply);
		listWatch.observe(root, { childList: true, subtree: true, characterData: true });
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', startPager);
	} else {
		startPager();
	}
})();

/*
 * Move asks for a destination and waits for Confirm. A click on a folder
 * only selects it, so a mis-click does not move the files.
 */
(function () {
	var pending = false;
	var committing = false;
	var chosen = '';

	function dialog() {
		return document.querySelector('.tree-dialog');
	}

	function markMove(ev) {
		var btn = ev.target && ev.target.closest ? ev.target.closest('button') : null;
		if (!btn) {
			return;
		}
		if (btn.id === 'btn-batch-move' || btn.getAttribute('data-action') === 'move') {
			pending = true;
			committing = false;
			chosen = '';
		} else if (btn.id === 'btn-batch-copy' || btn.getAttribute('data-action') === 'copy') {
			pending = false;
		}
	}

	function paintChoice(box) {
		Array.prototype.forEach.call(box.querySelectorAll('.tree-name'), function (name) {
			name.classList.toggle('kloxo-move-pick', name.getAttribute('data-path') === chosen);
		});
		var hint = box.querySelector('.kloxo-move-hint');
		var go = box.querySelector('#kloxo-move-confirm');
		if (hint) {
			hint.textContent = chosen ? ('Move to ' + chosen) : 'Select a folder, then confirm.';
		}
		if (go) {
			go.disabled = !chosen;
		}
	}

	function arm(box) {
		if (!box || box.getAttribute('data-kloxo-move') === '1') {
			return;
		}
		box.setAttribute('data-kloxo-move', '1');
		var title = box.querySelector('.dialog-title');
		if (title) {
			title.textContent = 'Move';
		}
		var hint = document.createElement('p');
		hint.className = 'kloxo-move-hint';
		hint.textContent = 'Select a folder, then confirm.';
		var body = box.querySelector('.tree-body') || box.querySelector('.tree-list');
		if (body && body.parentNode) {
			body.parentNode.insertBefore(hint, body);
		} else {
			box.appendChild(hint);
		}
		var actions = box.querySelector('.dialog-actions');
		if (actions && !box.querySelector('#kloxo-move-confirm')) {
			var go = document.createElement('button');
			go.type = 'button';
			go.id = 'kloxo-move-confirm';
			go.className = 'button button-primary';
			go.textContent = 'Confirm';
			go.disabled = true;
			go.addEventListener('click', function () {
				if (!chosen) {
					return;
				}
				var target = null;
				Array.prototype.forEach.call(box.querySelectorAll('.tree-name'), function (name) {
					if (!target && name.getAttribute('data-path') === chosen) {
						target = name;
					}
				});
				if (!target) {
					return;
				}
				committing = true;
				pending = false;
				target.click();
			});
			actions.insertBefore(go, actions.firstChild);
		}
		paintChoice(box);
	}

	function disarm() {
		pending = false;
		committing = false;
		chosen = '';
	}

	document.addEventListener('click', function (ev) {
		markMove(ev);
		var box = dialog();
		if (!box || !pending || committing) {
			return;
		}
		var name = ev.target && ev.target.closest ? ev.target.closest('.tree-dialog .tree-name') : null;
		if (!name || !box.contains(name)) {
			return;
		}
		ev.preventDefault();
		ev.stopImmediatePropagation();
		chosen = name.getAttribute('data-path') || '';
		paintChoice(box);
	}, true);

	function watch() {
		var box = dialog();
		if (box && pending) {
			arm(box);
		} else if (!box && !committing) {
			disarm();
		}
	}

	function start() {
		var observer = new MutationObserver(watch);
		observer.observe(document.documentElement, { childList: true, subtree: true });
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})();

/*
 * The row Actions menu has Permissions and Ownership. Permissions opens a
 * modal for the mode of that file or folder. Ownership shows the owner and
 * group. Calculate size is left off the menu: the folder size is already
 * on the row. New uses the same menu class, so Folder and File stay on their own.
 */
(function () {
	var lastPath = '';
	var lastPointer = null;

	function keepPath(path) {
		path = String(path || '');
		if (path.charAt(0) === '/' && path.indexOf('..') === -1) {
			lastPath = path;
		}
	}

	function pathFromEvent(ev) {
		if (ev && ev.type === 'contextmenu' && typeof ev.clientX === 'number' && typeof ev.clientY === 'number') {
			lastPointer = { x: ev.clientX, y: ev.clientY };
		}
		var target = ev.target && ev.target.closest ? ev.target : null;
		if (!target) {
			return;
		}
		var row = target.closest('tr');
		var box = row ? row.querySelector('.row-check') : null;
		if (box) {
			keepPath(box.getAttribute('data-path') || '');
			return;
		}
		var node = target.closest('[data-path]');
		if (node) {
			keepPath(node.getAttribute('data-path') || '');
		}
	}

	function row(label, value) {
		var line = document.createElement('div');
		line.className = 'kloxo-owner-row';
		var key = document.createElement('span');
		key.className = 'kloxo-owner-key';
		key.textContent = label;
		var val = document.createElement('span');
		val.className = 'kloxo-owner-val';
		val.textContent = value;
		line.appendChild(key);
		line.appendChild(val);
		return line;
	}

	function closeOwner() {
		var root = document.getElementById('kloxo-owner-modal');
		if (root && root.parentNode) {
			root.parentNode.removeChild(root);
		}
		document.removeEventListener('keydown', onOwnerKey, true);
	}

	function onOwnerKey(ev) {
		if (ev.key === 'Escape') {
			ev.preventDefault();
			closeOwner();
		}
	}

	function ownerSelect(names, selected) {
		var select = document.createElement('select');
		select.className = 'kloxo-owner-select';
		(names || []).forEach(function (name) {
			var opt = document.createElement('option');
			opt.value = String(name);
			opt.textContent = String(name);
			if (String(name) === String(selected)) {
				opt.selected = true;
			}
			select.appendChild(opt);
		});
		return select;
	}

	function fieldRow(label, control) {
		var line = document.createElement('label');
		line.className = 'kloxo-owner-row kloxo-owner-field';
		var key = document.createElement('span');
		key.className = 'kloxo-owner-key';
		key.textContent = label;
		line.appendChild(key);
		line.appendChild(control);
		return line;
	}

	function showOwner(info) {
		closeOwner();
		var root = document.createElement('div');
		root.id = 'kloxo-owner-modal';
		root.className = 'dialog-root';
		root.setAttribute('role', 'dialog');
		root.setAttribute('aria-modal', 'true');
		root.setAttribute('aria-labelledby', 'kloxo-owner-title');
		var dialog = document.createElement('div');
		dialog.className = 'dialog';
		var head = document.createElement('div');
		head.className = 'dialog-header';
		var title = document.createElement('h2');
		title.id = 'kloxo-owner-title';
		title.className = 'dialog-title';
		title.textContent = info && info.can_change ? 'Change Ownership' : 'Ownership';
		var close = document.createElement('button');
		close.type = 'button';
		close.className = 'dialog-close';
		close.setAttribute('aria-label', 'Close');
		close.textContent = '×';
		close.addEventListener('click', closeOwner);
		head.appendChild(title);
		head.appendChild(close);
		var body = document.createElement('div');
		body.className = 'kloxo-owner-body';
		var userSel = null;
		var groupSel = null;
		var recurse = null;
		var status = null;
		if (!info || !info.ok) {
			var err = document.createElement('p');
			err.textContent = info && info.error ? String(info.error) : 'Ownership is not available.';
			body.appendChild(err);
		} else {
			body.appendChild(row('Name', String(info.name || '')));
			body.appendChild(row('Path', String(info.path || '')));
			body.appendChild(row('Current', String(info.owner || '') + ':' + String(info.group || '')));
			if (info.can_change) {
				userSel = ownerSelect(info.users, info.owner || info.account || '');
				groupSel = ownerSelect(info.groups, info.group || info.account || '');
				body.appendChild(fieldRow('User', userSel));
				body.appendChild(fieldRow('Group', groupSel));
				if (info.type === 'dir') {
					recurse = document.createElement('input');
					recurse.type = 'checkbox';
					var recLabel = document.createElement('label');
					recLabel.className = 'kloxo-owner-recurse';
					recLabel.appendChild(recurse);
					recLabel.appendChild(document.createTextNode(' Change Ownership Recursively'));
					body.appendChild(recLabel);
				}
				status = document.createElement('p');
				status.className = 'kloxo-owner-status';
				status.hidden = true;
				body.appendChild(status);
			} else {
				body.appendChild(row('Owner', String(info.owner || '') + ' (' + String(info.uid) + ')'));
				body.appendChild(row('Group', String(info.group || '') + ' (' + String(info.gid) + ')'));
			}
		}
		var actions = document.createElement('div');
		actions.className = 'dialog-actions';
		if (userSel && groupSel) {
			var change = document.createElement('button');
			change.type = 'button';
			change.className = 'button';
			change.id = 'kloxo-owner-change';
			change.textContent = 'Change';
			change.addEventListener('click', function () {
				var recursive = Boolean(recurse && recurse.checked);
				if (recursive && !window.confirm('Do You Really want to set this ownership Recursively?')) {
					return;
				}
				change.disabled = true;
				fetch('/theme/lbin/file-owner.php', {
					method: 'POST',
					credentials: 'same-origin',
					headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
					body: JSON.stringify({
						path: String(info.path || ''),
						user: userSel.value,
						group: groupSel.value,
						recursive: recursive
					})
				}).then(function (res) {
					return res.json();
				}).then(function (next) {
					if (!next || !next.ok) {
						change.disabled = false;
						if (status) {
							status.hidden = false;
							status.textContent = next && next.error ? String(next.error) : 'Ownership could not be changed.';
						}
						return;
					}
					showOwner(next);
				}).catch(function () {
					change.disabled = false;
					if (status) {
						status.hidden = false;
						status.textContent = 'Ownership could not be changed.';
					}
				});
			});
			actions.appendChild(change);
		}
		var done = document.createElement('button');
		done.type = 'button';
		done.className = 'button';
		done.textContent = 'Close';
		done.addEventListener('click', closeOwner);
		actions.appendChild(done);
		dialog.appendChild(head);
		dialog.appendChild(body);
		dialog.appendChild(actions);
		root.appendChild(dialog);
		root.addEventListener('click', function (ev) {
			if (ev.target === root) {
				closeOwner();
			}
		});
		document.body.appendChild(root);
		document.addEventListener('keydown', onOwnerKey, true);
		(userSel || done).focus();
	}

	function openOwner(path) {
		fetch('/theme/lbin/file-owner.php?path=' + encodeURIComponent(path), {
			credentials: 'same-origin',
			headers: { Accept: 'application/json' }
		}).then(function (res) {
			return res.json();
		}).then(showOwner).catch(function () {
			showOwner({ ok: false, error: 'Ownership is not available.' });
		});
	}

	function isCreateMenu(menu) {
		return !!(menu && menu.querySelector('[data-action="folder"]') && menu.querySelector('[data-action="file"]'));
	}

	function isActionMenu(menu) {
		return !!(menu && !isCreateMenu(menu) && menu.querySelector('[data-action="delete"], [data-action="chmod"], [data-action="permissions"], [data-action="download"], [data-action="rename"], [data-action="copy"], [data-action="view"]'));
	}

	function fgUrl(path) {
		var base = String(document.baseURI || '');
		try {
			return new URL(String(path || '').replace(/^\//, ''), base).href;
		} catch (e) {
			return path;
		}
	}

	function fgCsrf() {
		var parts = String(document.cookie || '').split(';');
		for (var i = 0; i < parts.length; i++) {
			var bit = parts[i].trim();
			if (bit.indexOf('filegator_csrf=') === 0) {
				return decodeURIComponent(bit.slice('filegator_csrf='.length));
			}
		}
		return '';
	}

	function octalMode(raw) {
		raw = String(raw || '').trim();
		if (/^0[0-7]{3}$/.test(raw)) {
			raw = raw.slice(1);
		}
		return /^[0-7]{3}$/.test(raw) ? raw : '';
	}

	function parentPath(path) {
		var at = String(path || '').lastIndexOf('/');
		return at <= 0 ? '/' : path.slice(0, at);
	}

	function closePerm() {
		var root = document.getElementById('kloxo-perm-modal');
		if (root && root.parentNode) {
			root.parentNode.removeChild(root);
		}
		document.removeEventListener('keydown', onPermKey, true);
	}

	function onPermKey(ev) {
		if (ev.key === 'Escape') {
			ev.preventDefault();
			closePerm();
		}
	}

	function refreshList() {
		var btn = document.getElementById('btn-refresh');
		if (btn) {
			btn.click();
		}
	}

	function modeFromBoxes(boxes) {
		var digits = '';
		['u', 'g', 'o'].forEach(function (who) {
			var n = 0;
			if (boxes['r' + who].checked) {
				n += 4;
			}
			if (boxes['w' + who].checked) {
				n += 2;
			}
			if (boxes['e' + who].checked) {
				n += 1;
			}
			digits += String(n);
		});
		return digits;
	}

	function applyMode(mode, boxes, total) {
		mode = octalMode(mode) || '000';
		['u', 'g', 'o'].forEach(function (who, i) {
			var n = parseInt(mode.charAt(i), 10) || 0;
			boxes['r' + who].checked = (n & 4) !== 0;
			boxes['w' + who].checked = (n & 2) !== 0;
			boxes['e' + who].checked = (n & 1) !== 0;
		});
		if (total) {
			total.textContent = mode;
		}
	}

	function showPerm(info) {
		closePerm();
		var root = document.createElement('div');
		root.id = 'kloxo-perm-modal';
		root.className = 'dialog-root';
		root.setAttribute('role', 'dialog');
		root.setAttribute('aria-modal', 'true');
		root.setAttribute('aria-labelledby', 'kloxo-perm-title');
		var dialog = document.createElement('div');
		dialog.className = 'dialog';
		var head = document.createElement('div');
		head.className = 'dialog-header';
		var title = document.createElement('h2');
		title.id = 'kloxo-perm-title';
		title.className = 'dialog-title';
		title.textContent = 'Change Permissions';
		var close = document.createElement('button');
		close.type = 'button';
		close.className = 'dialog-close';
		close.setAttribute('aria-label', 'Close');
		close.textContent = '×';
		close.addEventListener('click', closePerm);
		head.appendChild(title);
		head.appendChild(close);
		var body = document.createElement('div');
		body.className = 'kloxo-perm-body';
		var boxes = {};
		var total = null;
		var recurse = null;
		var status = null;
		var change = null;
		if (!info || !info.ok) {
			var err = document.createElement('p');
			err.textContent = info && info.error ? String(info.error) : 'Permissions are not available.';
			body.appendChild(err);
		} else {
			body.appendChild(row('Name', String(info.name || '')));
			body.appendChild(row('Path', String(info.path || '')));
			var grid = document.createElement('div');
			grid.className = 'kloxo-perm-grid';
			[['u', 'Owner'], ['g', 'Group'], ['o', 'Everyone else']].forEach(function (role) {
				var card = document.createElement('div');
				card.className = 'kloxo-perm-role';
				var heading = document.createElement('h3');
				heading.textContent = role[1];
				card.appendChild(heading);
				[['r', 'Read'], ['w', 'Write'], ['e', 'Execute']].forEach(function (bit) {
					var label = document.createElement('label');
					var box = document.createElement('input');
					box.type = 'checkbox';
					box.id = 'kloxo-perm-' + bit[0] + role[0];
					boxes[bit[0] + role[0]] = box;
					box.addEventListener('change', function () {
						if (total) {
							total.textContent = modeFromBoxes(boxes);
						}
					});
					label.appendChild(box);
					label.appendChild(document.createTextNode(' ' + bit[1]));
					card.appendChild(label);
				});
				grid.appendChild(card);
			});
			body.appendChild(grid);
			var totals = document.createElement('div');
			totals.className = 'kloxo-owner-row';
			var totalsKey = document.createElement('span');
			totalsKey.className = 'kloxo-owner-key';
			totalsKey.textContent = 'Totals';
			total = document.createElement('span');
			total.className = 'kloxo-owner-val';
			total.id = 'kloxo-perm-total';
			totals.appendChild(totalsKey);
			totals.appendChild(total);
			body.appendChild(totals);
			var presets = document.createElement('div');
			presets.className = 'kloxo-perm-presets';
			[['755', 'Folders'], ['644', 'Files'], ['775', 'Shared folder'], ['700', 'Private'], ['600', 'Private file']].forEach(function (preset) {
				var btn = document.createElement('button');
				btn.type = 'button';
				btn.className = 'button';
				btn.textContent = preset[0] + ' ' + preset[1];
				btn.addEventListener('click', function () {
					applyMode(preset[0], boxes, total);
				});
				presets.appendChild(btn);
			});
			body.appendChild(presets);
			if (info.type === 'dir') {
				recurse = document.createElement('input');
				recurse.type = 'checkbox';
				var recLabel = document.createElement('label');
				recLabel.className = 'kloxo-owner-recurse';
				recLabel.appendChild(recurse);
				recLabel.appendChild(document.createTextNode(' Change Permissions Recursively'));
				body.appendChild(recLabel);
			}
			status = document.createElement('p');
			status.className = 'kloxo-owner-status';
			status.hidden = true;
			body.appendChild(status);
			applyMode(info.mode, boxes, total);
		}
		var actions = document.createElement('div');
		actions.className = 'dialog-actions';
		if (info && info.ok) {
			change = document.createElement('button');
			change.type = 'button';
			change.className = 'button';
			change.id = 'kloxo-perm-change';
			change.textContent = 'Change';
			change.addEventListener('click', function () {
				var mode = modeFromBoxes(boxes);
				var recursive = Boolean(recurse && recurse.checked);
				if (recursive && !window.confirm('Do You Really want to set this permission Recursively?')) {
					return;
				}
				change.disabled = true;
				fetch(fgUrl('/api/files/chmod'), {
					method: 'POST',
					credentials: 'same-origin',
					headers: {
						Accept: 'application/json',
						'Content-Type': 'application/json',
						'X-CSRF-Token': fgCsrf()
					},
					body: JSON.stringify({
						paths: [String(info.path || '')],
						mode: mode,
						recursive: recursive ? 'all' : ''
					})
				}).then(function (res) {
					if (!res.ok) {
						return res.json().catch(function () { return null; }).then(function (payload) {
							throw new Error(payload && payload.error && payload.error.message ? payload.error.message : 'Permissions could not be changed.');
						});
					}
					info.mode = mode;
					refreshList();
					showPerm(info);
				}).catch(function (err) {
					change.disabled = false;
					if (status) {
						status.hidden = false;
						status.textContent = err && err.message ? err.message : 'Permissions could not be changed.';
					}
				});
			});
			actions.appendChild(change);
		}
		var done = document.createElement('button');
		done.type = 'button';
		done.className = 'button';
		done.textContent = 'Close';
		done.addEventListener('click', closePerm);
		actions.appendChild(done);
		dialog.appendChild(head);
		dialog.appendChild(body);
		dialog.appendChild(actions);
		root.appendChild(dialog);
		root.addEventListener('click', function (ev) {
			if (ev.target === root) {
				closePerm();
			}
		});
		document.body.appendChild(root);
		document.addEventListener('keydown', onPermKey, true);
		(change || done).focus();
	}

	function openPerm(path) {
		var name = String(path || '').slice(String(path || '').lastIndexOf('/') + 1);
		fetch(fgUrl('/api/files?path=' + encodeURIComponent(parentPath(path))), {
			credentials: 'same-origin',
			headers: { Accept: 'application/json' }
		}).then(function (res) {
			return res.json();
		}).then(function (payload) {
			var entries = payload && payload.data && payload.data.entries ? payload.data.entries : [];
			for (var i = 0; i < entries.length; i++) {
				if (entries[i].name === name) {
					var mode = octalMode(entries[i].mode);
					if (!mode) {
						showPerm({ ok: false, error: 'Permissions are not available.' });
						return;
					}
					showPerm({
						ok: true,
						name: name,
						path: path,
						type: entries[i].type === 'dir' ? 'dir' : 'file',
						mode: mode
					});
					return;
				}
			}
			showPerm({ ok: false, error: 'Permissions are not available.' });
		}).catch(function () {
			showPerm({ ok: false, error: 'Permissions are not available.' });
		});
	}

	function dropOwnership(menu) {
		var item = menu ? menu.querySelector('[data-action="ownership"]') : null;
		if (item && item.parentNode) {
			item.parentNode.removeChild(item);
		}
	}

	function ownershipItem(menu) {
		var item = document.createElement('button');
		item.type = 'button';
		item.className = 'row-menu-item';
		item.setAttribute('role', 'menuitem');
		item.setAttribute('data-action', 'ownership');
		var icon = document.createElement('span');
		icon.className = 'row-menu-icon';
		icon.textContent = '👤';
		var label = document.createElement('span');
		label.textContent = 'Ownership';
		item.appendChild(icon);
		item.appendChild(label);
		item.addEventListener('click', function (ev) {
			ev.preventDefault();
			ev.stopPropagation();
			var path = lastPath;
			if (menu.parentNode) {
				menu.parentNode.removeChild(menu);
			}
			if (path) {
				openOwner(path);
			}
		});
		return item;
	}

	function dropAction(menu, action) {
		var item = menu ? menu.querySelector('[data-action="' + action + '"]') : null;
		if (item && item.parentNode) {
			item.parentNode.removeChild(item);
		}
	}

	function permissionsItem(menu) {
		var item = document.createElement('button');
		item.type = 'button';
		item.className = 'row-menu-item';
		item.setAttribute('role', 'menuitem');
		item.setAttribute('data-action', 'permissions');
		var icon = document.createElement('span');
		icon.className = 'row-menu-icon';
		icon.textContent = '🔒';
		var label = document.createElement('span');
		label.textContent = 'Permissions';
		item.appendChild(icon);
		item.appendChild(label);
		item.addEventListener('click', function (ev) {
			ev.preventDefault();
			ev.stopPropagation();
			var path = lastPath;
			if (menu.parentNode) {
				menu.parentNode.removeChild(menu);
			}
			if (path) {
				openPerm(path);
			}
		});
		return item;
	}

	function addPermissions(menu) {
		if (isCreateMenu(menu)) {
			dropAction(menu, 'permissions');
			return;
		}
		if (!isActionMenu(menu) || !lastPath) {
			return;
		}
		var chmod = menu.querySelector('[data-action="chmod"]');
		var perm = menu.querySelector('[data-action="permissions"]');
		if (perm && chmod && chmod.parentNode) {
			chmod.parentNode.removeChild(chmod);
			return;
		}
		if (perm) {
			return;
		}
		var item = permissionsItem(menu);
		if (chmod && chmod.parentNode) {
			chmod.parentNode.replaceChild(item, chmod);
			return;
		}
		var owned = menu.querySelector('[data-action="ownership"]');
		var del = menu.querySelector('[data-action="delete"]');
		if (owned) {
			menu.insertBefore(item, owned);
		} else if (del) {
			menu.insertBefore(item, del);
		} else {
			menu.appendChild(item);
		}
	}

	function addOwnership(menu) {
		if (isCreateMenu(menu)) {
			dropOwnership(menu);
			return;
		}
		if (!isActionMenu(menu) || !lastPath) {
			return;
		}
		var owned = menu.querySelector('[data-action="ownership"]');
		if (owned) {
			return;
		}
		var item = ownershipItem(menu);
		var del = menu.querySelector('[data-action="delete"]');
		if (del) {
			menu.insertBefore(item, del);
		} else {
			menu.appendChild(item);
		}
	}

	var editableExt = ['.txt', '.css', '.js', '.ts', '.html', '.htm', '.json', '.md', '.php', '.xml', '.yml', '.yaml', '.conf', '.ini', '.cfg', '.sh', '.bash', '.py', '.pl', '.cgi', '.sql', '.log', '.csv', '.env', '.htaccess', '.cnf', '.service'];
	var imageExt = ['.png', '.jpg', '.jpeg', '.gif', '.webp', '.bmp', '.avif', '.svg', '.ico', '.heic', '.tif', '.tiff'];
	var editableLoaded = false;

	function fileExt(path) {
		var name = String(path || '').split('/').pop() || '';
		var dot = name.lastIndexOf('.');
		if (dot < 0) {
			return '';
		}
		return name.slice(dot).toLowerCase();
	}

	function isImagePath(path) {
		return imageExt.indexOf(fileExt(path)) !== -1;
	}

	function isTextPath(path) {
		var ext = fileExt(path);
		return ext !== '' && !isImagePath(path) && editableExt.indexOf(ext) !== -1;
	}

	function rowForPath(path) {
		var boxes = document.querySelectorAll('.file-table .row-check');
		var i;
		for (i = 0; i < boxes.length; i++) {
			if ((boxes[i].getAttribute('data-path') || '') === path) {
				return boxes[i].closest('tr');
			}
		}
		return null;
	}

	function rowIsDir(path) {
		var row = rowForPath(path);
		var link = row ? row.querySelector('.file-name') : null;
		return !!(link && link.classList.contains('is-dir'));
	}

	function closeActionMenu(menu) {
		if (menu && menu.parentNode) {
			menu.parentNode.removeChild(menu);
		}
	}

	function openDownload(path) {
		var href = rowIsDir(path)
			? fgUrl('/api/files/batch?path=' + encodeURIComponent(path))
			: fgUrl('/api/files/download?path=' + encodeURIComponent(path));
		var tab = window.open(href, 'filegator-download');
		if (tab) {
			tab.focus();
		}
	}

	function closeEditor() {
		var root = document.getElementById('kloxo-edit');
		if (root && root.parentNode) {
			root.parentNode.removeChild(root);
		}
		document.removeEventListener('keydown', onEditorKey, true);
	}

	function onEditorKey(ev) {
		if (ev.key !== 'Escape') {
			return;
		}
		var root = document.getElementById('kloxo-edit');
		var area = root ? root.querySelector('textarea') : null;
		if (area && area.value !== area.getAttribute('data-saved') && !window.confirm('Discard unsaved changes?')) {
			return;
		}
		ev.preventDefault();
		closeEditor();
	}

	function showEditor(path, name, content) {
		closeEditor();
		var root = document.createElement('div');
		root.id = 'kloxo-edit';
		root.className = 'kloxo-edit';
		root.setAttribute('role', 'dialog');
		root.setAttribute('aria-modal', 'true');
		root.setAttribute('aria-label', 'Edit ' + name);
		var head = document.createElement('div');
		head.className = 'kloxo-edit-head';
		var title = document.createElement('strong');
		title.textContent = name;
		var status = document.createElement('span');
		status.className = 'kloxo-edit-status';
		var save = document.createElement('button');
		save.type = 'button';
		save.className = 'kloxo-edit-save';
		save.textContent = 'Save';
		var close = document.createElement('button');
		close.type = 'button';
		close.className = 'kloxo-edit-close';
		close.setAttribute('aria-label', 'Close');
		close.textContent = '×';
		head.appendChild(title);
		head.appendChild(status);
		head.appendChild(save);
		head.appendChild(close);
		var area = document.createElement('textarea');
		area.className = 'kloxo-edit-text';
		area.setAttribute('spellcheck', 'false');
		area.value = content;
		area.setAttribute('data-saved', content);
		root.appendChild(head);
		root.appendChild(area);
		document.body.appendChild(root);
		area.focus();
		function askClose() {
			if (area.value !== area.getAttribute('data-saved') && !window.confirm('Discard unsaved changes?')) {
				return;
			}
			closeEditor();
		}
		close.addEventListener('click', askClose);
		save.addEventListener('click', function () {
			save.disabled = true;
			status.textContent = 'Saving';
			fetch(fgUrl('/api/files/save'), {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					Accept: 'application/json',
					'Content-Type': 'application/json',
					'X-CSRF-Token': fgCsrf()
				},
				body: JSON.stringify({ path: path, content: area.value })
			}).then(function (res) {
				return res.json().then(function (payload) {
					if (!res.ok || (payload && payload.error)) {
						throw new Error('save');
					}
					area.setAttribute('data-saved', area.value);
					status.textContent = 'Saved';
				});
			}).catch(function () {
				status.textContent = 'Could not save';
			}).then(function () {
				save.disabled = false;
			});
		});
		document.addEventListener('keydown', onEditorKey, true);
	}

	function openEditor(path) {
		if (!isTextPath(path) || isImagePath(path) || rowIsDir(path)) {
			return;
		}
		var name = String(path || '').split('/').pop() || path;
		fetch(fgUrl('/api/files/content?path=' + encodeURIComponent(path)), {
			credentials: 'same-origin',
			headers: { Accept: 'application/json' }
		}).then(function (res) {
			return res.json().then(function (payload) {
				var data = payload && payload.data ? payload.data : payload;
				if (!res.ok || !data || typeof data.content !== 'string') {
					throw new Error('content');
				}
				showEditor(path, data.name || name, data.content);
			});
		}).catch(function () {
			var row = rowForPath(path);
			var link = row ? row.querySelector('.file-name') : null;
			if (link) {
				link.click();
			}
		});
	}

	function actionItem(action, label, onPick) {
		var item = document.createElement('button');
		item.type = 'button';
		item.className = 'row-menu-item';
		item.setAttribute('role', 'menuitem');
		item.setAttribute('data-action', action);
		var icon = document.createElement('span');
		icon.className = 'row-menu-icon';
		var text = document.createElement('span');
		text.textContent = label;
		item.appendChild(icon);
		item.appendChild(text);
		item.addEventListener('click', function (ev) {
			ev.preventDefault();
			ev.stopPropagation();
			var path = lastPath;
			closeActionMenu(item.parentNode);
			if (path) {
				onPick(path);
			}
		});
		return item;
	}

	function addView(menu) {
		if (!isActionMenu(menu) || !lastPath || lastPath === '/') {
			return null;
		}
		var item = menu.querySelector('[data-action="view"]');
		if (!item) {
			item = actionItem('view', 'View', function (path) {
				document.dispatchEvent(new CustomEvent('kloxo-fm-view', { detail: { path: path } }));
			});
			menu.appendChild(item);
		}
		return item;
	}

	function addDownload(menu) {
		if (!isActionMenu(menu) || !lastPath || lastPath === '/') {
			return;
		}
		var item = menu.querySelector('[data-action="download"]');
		if (!item) {
			item = actionItem('download', 'Download', openDownload);
			menu.appendChild(item);
		}
		return item;
	}

	function addEdit(menu) {
		if (!isActionMenu(menu) || !lastPath || rowIsDir(lastPath) || isImagePath(lastPath) || !isTextPath(lastPath)) {
			dropAction(menu, 'edit');
			return null;
		}
		var item = menu.querySelector('[data-action="edit"]');
		if (!item) {
			item = actionItem('edit', 'Edit', openEditor);
			menu.appendChild(item);
		}
		return item;
	}

	function visibleBand() {
		var frame = window.frameElement;
		if (!frame || !window.parent) {
			return { top: 0, height: window.innerHeight || 800 };
		}
		try {
			var rect = frame.getBoundingClientRect();
			var parentH = window.parent.innerHeight || 0;
			var top = Math.max(0, -rect.top);
			var bottom = Math.min(rect.height, parentH - rect.top);
			if (bottom - top < 120) {
				return { top: 0, height: window.innerHeight || rect.height || 800 };
			}
			return { top: top, height: bottom - top };
		} catch (e) {
			return { top: 0, height: window.innerHeight || 800 };
		}
	}

	function placeActionMenu(menu) {
		if (!menu) {
			return;
		}
		var band = visibleBand();
		var height = menu.offsetHeight || 0;
		var width = menu.offsetWidth || 200;
		var margin = 8;
		var viewTop = band.top;
		var viewBottom = band.top + band.height;
		var left;
		var top;
		if (lastPointer) {
			left = lastPointer.x;
			top = lastPointer.y;
			if (left + width > (window.innerWidth || width) - margin) {
				left = lastPointer.x - width;
			}
			if (top + height > viewBottom - margin) {
				top = lastPointer.y - height;
			}
		} else {
			var row = lastPath ? rowForPath(lastPath) : null;
			if (!row) {
				return;
			}
			var box = row.getBoundingClientRect();
			left = box.right - width;
			top = box.top - height - 4;
		}
		if (top < viewTop + margin) {
			top = viewTop + margin;
		}
		if (top + height > viewBottom - margin) {
			top = Math.max(viewTop + margin, viewBottom - height - margin);
		}
		var maxLeft = Math.max(margin, (window.innerWidth || width) - width - margin);
		menu.style.position = 'fixed';
		menu.style.zIndex = '120';
		menu.style.left = Math.round(Math.min(Math.max(margin, left), maxLeft)) + 'px';
		menu.style.top = Math.round(top) + 'px';
	}

	function loadEditable() {
		if (editableLoaded) {
			return;
		}
		editableLoaded = true;
		fetch(fgUrl('/api/config'), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
			.then(function (res) { return res.json(); })
			.then(function (payload) {
				var list = payload && payload.data && payload.data.editable ? payload.data.editable : (payload && payload.editable);
				if (!list || !list.length) {
					return;
				}
				var next = [];
				var i;
				for (i = 0; i < list.length; i++) {
					var ext = String(list[i] || '').toLowerCase();
					if (ext && ext.charAt(0) !== '.') {
						ext = '.' + ext;
					}
					if (ext && imageExt.indexOf(ext) === -1 && next.indexOf(ext) === -1) {
						next.push(ext);
					}
				}
				if (next.length) {
					var merged = editableExt.slice();
					for (i = 0; i < next.length; i++) {
						if (merged.indexOf(next[i]) === -1) {
							merged.push(next[i]);
						}
					}
					editableExt = merged;
				}
			}).catch(function () {});
	}

	function tidyActionMenu(menu) {
		if (!isActionMenu(menu) || !lastPath) {
			return;
		}
		loadEditable();
		var view = addView(menu);
		var download = addDownload(menu);
		var edit = addEdit(menu);
		var want = [];
		if (view) {
			want.push(view);
		}
		if (edit) {
			want.push(edit);
		}
		if (download) {
			want.push(download);
		}
		var ordered = true;
		var w;
		for (w = 0; w < want.length; w++) {
			if (menu.children[w] !== want[w]) {
				ordered = false;
				break;
			}
		}
		if (!ordered) {
			for (w = want.length - 1; w >= 0; w--) {
				menu.insertBefore(want[w], menu.firstChild);
			}
		}
		placeActionMenu(menu);
		window.requestAnimationFrame(function () {
			if (menu.parentNode) {
				placeActionMenu(menu);
			}
		});
	}

	document.addEventListener('click', pathFromEvent, true);
	document.addEventListener('contextmenu', pathFromEvent, true);

	function watch() {
		var menus = document.querySelectorAll('.row-menu');
		for (var i = 0; i < menus.length; i++) {
			dropAction(menus[i], 'size');
			addPermissions(menus[i]);
			addOwnership(menus[i]);
			tidyActionMenu(menus[i]);
		}
	}

	function start() {
		var observer = new MutationObserver(watch);
		observer.observe(document.documentElement, { childList: true, subtree: true });
	}

	document.addEventListener('kloxo-fm-run', function (ev) {
		var action = ev.detail && ev.detail.action ? String(ev.detail.action) : '';
		var path = ev.detail && ev.detail.path ? String(ev.detail.path) : '';
		if (!path) {
			return;
		}
		keepPath(path);
		if (action === 'permissions') {
			openPerm(path);
		} else if (action === 'ownership') {
			openOwner(path);
		} else if (action === 'edit') {
			openEditor(path);
		} else if (action === 'download') {
			openDownload(path);
		} else if (action === 'rename') {
			openNativeRename(path);
		}
	});

	function openNativeRename(path) {
		var row = rowForPath(path);
		if (!row) {
			return;
		}
		var box = row.getBoundingClientRect();
		lastPointer = { x: Math.round(box.left + 24), y: Math.round(box.top + 8) };
		row.dispatchEvent(new MouseEvent('contextmenu', {
			bubbles: true,
			cancelable: true,
			clientX: lastPointer.x,
			clientY: lastPointer.y,
			view: window
		}));
		var tries = 0;
		function pick() {
			var item = document.querySelector('.row-menu [data-action="rename"]');
			if (item) {
				item.click();
				return;
			}
			if (++tries < 10) {
				window.setTimeout(pick, 30);
			}
		}
		window.setTimeout(pick, 0);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})();

/*
 * The folder column is open on a wide screen until the user closes it.
 * Its width is dragged from the edge and remembered.
 */
(function () {
	var TREE_KEY = 'kloxo.fm.folders';
	var WIDTH_KEY = 'kloxo.fm.treewidth';
	var MIN = 140;
	var MAX = 480;
	var DEFAULT = 224;
	var opened = false;
	var dragging = false;

	function narrow() {
		return Boolean(window.matchMedia && window.matchMedia('(max-width: 720px)').matches);
	}

	function stored(key) {
		try {
			return localStorage.getItem(key) || '';
		} catch (e) {
			return '';
		}
	}

	function save(key, value) {
		try {
			localStorage.setItem(key, value);
		} catch (e) {}
	}

	function clamp(width) {
		var body = document.querySelector('.browser-body');
		var cap = MAX;
		if (body && body.clientWidth > 0) {
			cap = Math.min(MAX, Math.max(MIN, Math.floor(body.clientWidth * 0.6)));
		}
		if (width < MIN) {
			return MIN;
		}
		if (width > cap) {
			return cap;
		}
		return width;
	}

	function readWidth() {
		var n = parseInt(stored(WIDTH_KEY), 10);
		if (!n) {
			return DEFAULT;
		}
		return clamp(n);
	}

	function liveWidth() {
		var panel = document.getElementById('tree-panel');
		var n = panel ? parseInt(panel.style.width, 10) : 0;
		if (!n) {
			return readWidth();
		}
		return clamp(n);
	}

	function applyWidth(width) {
		var panel = document.getElementById('tree-panel');
		var split = document.getElementById('kloxo-tree-split');
		var next = clamp(width);
		document.documentElement.style.setProperty('--kloxo-tree-width', next + 'px');
		if (panel) {
			panel.style.flexBasis = next + 'px';
			panel.style.width = next + 'px';
		}
		if (split) {
			split.setAttribute('aria-valuenow', String(next));
			split.setAttribute('aria-valuemin', String(MIN));
			split.setAttribute('aria-valuemax', String(clamp(MAX)));
		}
		return next;
	}

	function ensureSplit() {
		var panel = document.getElementById('tree-panel');
		if (!panel || document.getElementById('kloxo-tree-split')) {
			return;
		}
		var split = document.createElement('div');
		split.id = 'kloxo-tree-split';
		split.className = 'kloxo-tree-split';
		split.setAttribute('role', 'separator');
		split.setAttribute('aria-orientation', 'vertical');
		split.setAttribute('aria-label', 'Folder column width');
		split.tabIndex = 0;
		split.addEventListener('pointerdown', function (ev) {
			if (narrow() || ev.button !== 0) {
				return;
			}
			ev.preventDefault();
			dragging = true;
			split.setPointerCapture(ev.pointerId);
			document.documentElement.classList.add('kloxo-tree-dragging');
		});
		split.addEventListener('pointermove', function (ev) {
			if (!dragging) {
				return;
			}
			var panelBox = panel.getBoundingClientRect();
			applyWidth(Math.round(ev.clientX - panelBox.left));
		});
		function endDrag(ev) {
			if (!dragging) {
				return;
			}
			dragging = false;
			document.documentElement.classList.remove('kloxo-tree-dragging');
			save(WIDTH_KEY, String(applyWidth(liveWidth())));
			if (ev && split.hasPointerCapture && split.hasPointerCapture(ev.pointerId)) {
				split.releasePointerCapture(ev.pointerId);
			}
		}
		split.addEventListener('pointerup', endDrag);
		split.addEventListener('pointercancel', endDrag);
		split.addEventListener('dblclick', function () {
			save(WIDTH_KEY, String(applyWidth(DEFAULT)));
		});
		split.addEventListener('keydown', function (ev) {
			var width = readWidth();
			if (ev.key === 'ArrowLeft') {
				width -= 16;
			} else if (ev.key === 'ArrowRight') {
				width += 16;
			} else if (ev.key === 'Home') {
				width = DEFAULT;
			} else {
				return;
			}
			ev.preventDefault();
			save(WIDTH_KEY, String(applyWidth(width)));
		});
		panel.appendChild(split);
	}

	function browserReady() {
		var view = document.querySelector('.browser-view');
		var btn = document.getElementById('btn-tree');
		if (!view || view.classList.contains('hidden') || !btn || btn.classList.contains('hidden')) {
			return false;
		}
		return true;
	}

	function openDefault() {
		if (opened || narrow() || stored(TREE_KEY) === 'closed' || !browserReady()) {
			return;
		}
		var panel = document.getElementById('tree-panel');
		var btn = document.getElementById('btn-tree');
		if (!panel || !btn) {
			return;
		}
		opened = true;
		if (panel.classList.contains('hidden')) {
			btn.click();
		}
		applyWidth(readWidth());
	}

	function syncTreeButton() {
		var btn = document.getElementById('btn-tree');
		var panel = document.getElementById('tree-panel');
		if (!btn || !panel) {
			return;
		}
		var open = !panel.classList.contains('hidden');
		btn.classList.toggle('is-active', open);
		btn.setAttribute('aria-pressed', open ? 'true' : 'false');
	}

	function rememberToggle() {
		var btn = document.getElementById('btn-tree');
		if (!btn || btn.getAttribute('data-kloxo-folders') === '1') {
			return;
		}
		btn.setAttribute('data-kloxo-folders', '1');
		btn.addEventListener('click', function () {
			window.setTimeout(function () {
				var panel = document.getElementById('tree-panel');
				var open = panel && !panel.classList.contains('hidden') && !narrow();
				save(TREE_KEY, open ? 'open' : 'closed');
				if (open) {
					applyWidth(readWidth());
				}
				syncTreeButton();
			}, 0);
		});
	}

	function start() {
		ensureSplit();
		applyWidth(readWidth());
		rememberToggle();
		openDefault();
		syncTreeButton();
		var observer = new MutationObserver(function () {
			ensureSplit();
			rememberToggle();
			openDefault();
			syncTreeButton();
		});
		observer.observe(document.documentElement, { childList: true, subtree: true, attributes: true, attributeFilter: ['class'] });
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})();

/*
 * Upload asks for files or a folder. A folder keeps its subfolders under
 * the folder that is open. FileGator's own picker sends only the file name.
 */
(function () {
	var busy = false;
	var collisionPolicy = '';
	var csrfCache = '';

	function apiRoot() {
		var base = String(document.baseURI || '');
		if (base.indexOf('/filegator') !== -1 || document.getElementById('btn-upload') || document.querySelector('.browser-view')) {
			return base.replace(/\/$/, '');
		}
		return '/filegator';
	}

	function apiUrl(path) {
		return apiRoot() + path;
	}

	function cookieToken(raw) {
		var parts = String(raw || '').split(';');
		for (var i = 0; i < parts.length; i++) {
			var bit = parts[i].trim();
			if (bit.indexOf('filegator_csrf=') === 0) {
				return decodeURIComponent(bit.slice('filegator_csrf='.length));
			}
		}
		return '';
	}

	function csrf() {
		return cookieToken(document.cookie) || csrfCache;
	}

	function ensureCsrf() {
		var token = csrf();
		if (token) {
			return Promise.resolve(token);
		}
		return new Promise(function (resolve) {
			var frame = document.createElement('iframe');
			frame.hidden = true;
			frame.src = apiRoot() + '/';
			var done = false;
			function finish(value) {
				if (done) {
					return;
				}
				done = true;
				csrfCache = value || '';
				if (frame.parentNode) {
					frame.parentNode.removeChild(frame);
				}
				resolve(csrfCache);
			}
			frame.onload = function () {
				var value = '';
				try {
					value = cookieToken(frame.contentDocument.cookie);
				} catch (e) {
					value = '';
				}
				finish(value);
			};
			document.body.appendChild(frame);
			window.setTimeout(function () { finish(''); }, 8000);
		});
	}

	function safeFolder(path) {
		path = String(path || '');
		if (path.charAt(0) !== '/' || path.length > 1024 || path.indexOf('..') !== -1 || path.indexOf('\\') !== -1 || path.indexOf('\0') !== -1) {
			return '';
		}
		return path.replace(/\/+$/, '') || '/';
	}

	function safeRelative(rel) {
		rel = String(rel || '').replace(/\\/g, '/');
		if (!rel || rel.charAt(0) === '/' || rel.indexOf('..') !== -1 || rel.indexOf('\0') !== -1) {
			return '';
		}
		var parts = rel.split('/');
		var kept = [];
		for (var i = 0; i < parts.length; i++) {
			var part = parts[i];
			if (!part || part === '.') {
				continue;
			}
			if (part === '..' || part === '.kloxo-undo' || part.length > 255) {
				return '';
			}
			kept.push(part);
		}
		return kept.join('/');
	}

	function parentRel(rel) {
		var at = rel.lastIndexOf('/');
		return at === -1 ? '' : rel.slice(0, at);
	}

	function joinPath(parent, name) {
		if (!name) {
			return parent;
		}
		return (parent === '/' ? '' : parent) + '/' + name;
	}

	function currentFolder() {
		var hash = '';
		try {
			hash = decodeURIComponent(String(window.location.hash || '').replace(/^#/, ''));
		} catch (e) {
			hash = '';
		}
		return safeFolder(hash || '/') || '/';
	}

	function readPayload(res) {
		return res.text().then(function (text) {
			var payload = null;
			if (text) {
				try { payload = JSON.parse(text); } catch (e) { payload = null; }
			}
			var message = payload && payload.error && payload.error.message ? payload.error.message : '';
			var failed = !res.ok || !!(payload && payload.error);
			return { ok: !failed, status: res.status, data: payload && !failed ? payload.data : null, message: message };
		});
	}

	function request(method, path, body, form) {
		var headers = { Accept: 'application/json' };
		var token = csrf();
		if (method !== 'GET' && token) {
			headers['X-CSRF-Token'] = token;
		}
		var init = { method: method, credentials: 'same-origin', headers: headers };
		if (form) {
			init.body = body;
		} else if (body) {
			headers['Content-Type'] = 'application/json';
			init.body = JSON.stringify(body);
		}
		return fetch(apiUrl(path), init).then(readPayload).then(function (res) {
			if (res.status === 403 && method !== 'GET') {
				return fetch(apiUrl('/api/auth/me'), { credentials: 'same-origin' }).then(function () {
					var again = csrf();
					if (again) {
						headers['X-CSRF-Token'] = again;
					}
					return fetch(apiUrl(path), init).then(readPayload);
				});
			}
			return res;
		});
	}

	function listDir(path) {
		return request('GET', '/api/files?path=' + encodeURIComponent(path)).then(function (res) {
			if (!res.ok || !res.data) {
				throw new Error(res.message || 'Could not read the folder');
			}
			return res.data;
		});
	}

	function mkdir(parent, name) {
		return request('POST', '/api/files/mkdir', { parent: parent, name: name, on_collision: 'refuse' }).then(function (res) {
			if (res.ok) {
				return;
			}
			if (res.status !== 409) {
				throw new Error(res.message || 'Could not create ' + name);
			}
			return listDir(parent).then(function (listing) {
				var entries = listing.entries || [];
				for (var i = 0; i < entries.length; i++) {
					if (entries[i].name === name && entries[i].type === 'dir') {
						return;
					}
				}
				throw new Error(name + ' already exists as a file');
			});
		});
	}

	function ensureDir(path) {
		path = safeFolder(path);
		if (!path || path === '/') {
			return Promise.resolve();
		}
		var parts = path.split('/').filter(Boolean);
		var parent = '/';
		var chain = Promise.resolve();
		parts.forEach(function (name) {
			chain = chain.then(function () {
				return mkdir(parent, name).then(function () {
					parent = joinPath(parent, name);
				});
			});
		});
		return chain;
	}

	function identifierFor(file, dest) {
		var raw = dest + '/' + file.name + '/' + file.size + '/' + file.lastModified;
		var hash = 0;
		for (var i = 0; i < raw.length; i++) {
			hash = ((hash * 31) + raw.charCodeAt(i)) | 0;
		}
		return 'up' + Math.abs(hash).toString(36) + file.size.toString(36);
	}

	function askCollision(name) {
		if (collisionPolicy) {
			return Promise.resolve(collisionPolicy);
		}
		return new Promise(function (resolve) {
			var root = document.createElement('div');
			root.id = 'kloxo-upload-collision';
			root.className = 'dialog-root';
			root.setAttribute('role', 'dialog');
			root.setAttribute('aria-modal', 'true');
			var dialog = document.createElement('div');
			dialog.className = 'dialog';
			var title = document.createElement('h2');
			title.className = 'dialog-title';
			title.textContent = 'File exists';
			var message = document.createElement('p');
			message.className = 'dialog-message';
			message.textContent = 'A file with this name already exists: ' + name;
			var apply = document.createElement('label');
			apply.className = 'kloxo-upload-apply';
			var box = document.createElement('input');
			box.type = 'checkbox';
			var applyText = document.createElement('span');
			applyText.textContent = 'Apply to the remaining files';
			apply.appendChild(box);
			apply.appendChild(applyText);
			var actions = document.createElement('div');
			actions.className = 'dialog-actions';
			function finish(choice) {
				if (choice && box.checked) {
					collisionPolicy = choice;
				}
				if (root.parentNode) {
					root.parentNode.removeChild(root);
				}
				resolve(choice);
			}
			function button(label, choice, cls) {
				var btn = document.createElement('button');
				btn.type = 'button';
				btn.className = cls || 'button';
				btn.textContent = label;
				btn.addEventListener('click', function () { finish(choice); });
				actions.appendChild(btn);
			}
			button('Skip', 'skip');
			button('Keep both', 'upcount', 'button button-primary');
			button('Replace', 'replace', 'button button-danger');
			dialog.appendChild(title);
			dialog.appendChild(message);
			dialog.appendChild(apply);
			dialog.appendChild(actions);
			root.appendChild(dialog);
			root.addEventListener('click', function (ev) {
				if (ev.target === root) {
					finish('skip');
				}
			});
			document.body.appendChild(root);
		});
	}

	function uploadOne(file, dest, chunkSize, maxSize, onBytes) {
		if (maxSize > 0 && file.size > maxSize) {
			return Promise.reject(new Error(file.name + ' is larger than the upload limit'));
		}
		var step = chunkSize > 0 ? chunkSize : 1048576;
		var total = Math.max(1, Math.ceil(file.size / step));
		var ident = identifierFor(file, dest);
		var policy = '';
		function send(chunk) {
			var start = (chunk - 1) * step;
			var end = Math.min(start + step, file.size);
			var form = new FormData();
			form.append('resumableFilename', file.name);
			form.append('resumableRelativePath', dest);
			form.append('resumableIdentifier', ident);
			form.append('resumableChunkNumber', String(chunk));
			form.append('resumableTotalChunks', String(total));
			form.append('resumableTotalSize', String(file.size));
			form.append('file', file.slice(start, end), file.name);
			if (policy) {
				form.append('resumableOnCollision', policy);
			}
			return request('POST', '/api/files/upload', form, true).then(function (res) {
				if (res.status === 409 && !policy) {
					return askCollision(file.name).then(function (choice) {
						if (!choice || choice === 'skip') {
							return 'skipped';
						}
						policy = choice;
						return send(chunk);
					});
				}
				if (!res.ok) {
					throw new Error(res.message || 'Upload failed');
				}
				if (onBytes) {
					onBytes(end);
				}
				if (chunk < total) {
					if (!res.data || res.data.status !== 'uploaded') {
						throw new Error(res.message || 'Upload failed');
					}
					return send(chunk + 1);
				}
				if (!res.data || res.data.status !== 'stored') {
					throw new Error(res.message || 'Upload failed');
				}
				return 'stored';
			});
		}
		return send(1);
	}

	function relativeOf(file) {
		return safeRelative(file._kloxoRelative || file.webkitRelativePath || file.name || '');
	}

	function uploadSelection(fileList, dest, onProgress) {
		dest = safeFolder(dest || currentFolder());
		if (!dest) {
			return Promise.reject(new Error('That folder cannot receive an upload.'));
		}
		var files = [];
		Array.prototype.forEach.call(fileList || [], function (file) {
			var rel = relativeOf(file);
			if (rel) {
				files.push({ file: file, rel: rel });
			}
		});
		if (!files.length) {
			return Promise.resolve({ stored: 0, skipped: 0, failed: 0 });
		}
		var dirs = {};
		files.forEach(function (item) {
			var dir = parentRel(item.rel);
			while (dir) {
				dirs[dir] = true;
				dir = parentRel(dir);
			}
		});
		var ordered = Object.keys(dirs).sort(function (a, b) {
			return a.split('/').length - b.split('/').length || (a < b ? -1 : 1);
		});
		var result = { stored: 0, skipped: 0, failed: 0 };
		var totalBytes = 0;
		var sentBytes = 0;
		files.forEach(function (item) {
			totalBytes += item.file.size || 0;
		});
		collisionPolicy = '';
		document.documentElement.setAttribute('data-kloxo-folder-upload', '1');
		var chain = ensureCsrf().then(function () {
			return request('GET', '/api/config');
		}).then(function (res) {
			var cfg = res.ok && res.data ? res.data : {};
			return { chunk: cfg.upload_chunk_size || 1048576, max: cfg.upload_max_size || 0 };
		}).catch(function () {
			return { chunk: 1048576, max: 0 };
		});
		ordered.forEach(function (dir) {
			chain = chain.then(function (cfg) {
				return ensureDir(joinPath(dest, dir)).then(function () { return cfg; });
			});
		});
		files.forEach(function (item, index) {
			chain = chain.then(function (cfg) {
				var folder = parentRel(item.rel);
				var target = folder ? joinPath(dest, folder) : dest;
				var fileStart = sentBytes;
				if (onProgress) {
					onProgress(index + 1, files.length, item.rel, totalBytes ? Math.round((sentBytes / totalBytes) * 100) : 0);
				}
				return uploadOne(item.file, target, cfg.chunk, cfg.max, function (sent) {
					sentBytes = fileStart + sent;
					if (onProgress) {
						var pct = totalBytes ? Math.round((sentBytes / totalBytes) * 100) : 100;
						onProgress(index + 1, files.length, item.rel, Math.min(100, pct));
					}
				}).then(function (state) {
					sentBytes = fileStart + (item.file.size || 0);
					if (state === 'skipped') {
						result.skipped += 1;
					} else {
						result.stored += 1;
					}
					return cfg;
				}).catch(function () {
					sentBytes = fileStart + (item.file.size || 0);
					result.failed += 1;
					return cfg;
				});
			});
		});
		return chain.then(function () {
			document.documentElement.removeAttribute('data-kloxo-folder-upload');
			return result;
		}, function (err) {
			document.documentElement.removeAttribute('data-kloxo-folder-upload');
			throw err;
		});
	}

	function refreshList() {
		var btn = document.getElementById('btn-refresh');
		if (btn) {
			btn.click();
		}
	}

	var barTimer = null;
	var panelWatch = null;

	function placeSearch() {
		var search = document.getElementById('header-search');
		var pathbar = document.querySelector('.browser-view .pathbar');
		var header = document.querySelector('.browser-view .app-header');
		if (!search || !pathbar) {
			return search;
		}
		if (search.parentNode !== pathbar) {
			pathbar.appendChild(search);
		}
		if (header) {
			header.classList.add('kloxo-search-moved');
		}
		return search;
	}

	function ensureBar() {
		var search = placeSearch();
		var bar = document.getElementById('kloxo-upload-bar');
		if (bar || !search || !search.parentNode) {
			return bar;
		}
		bar = document.createElement('div');
		bar.id = 'kloxo-upload-bar';
		bar.hidden = true;
		bar.setAttribute('role', 'status');
		bar.setAttribute('aria-live', 'polite');
		var label = document.createElement('span');
		label.className = 'kloxo-upload-label';
		var track = document.createElement('span');
		track.className = 'kloxo-upload-track';
		var fill = document.createElement('span');
		fill.className = 'kloxo-upload-fill';
		track.appendChild(fill);
		var pct = document.createElement('span');
		pct.className = 'kloxo-upload-pct';
		bar.appendChild(label);
		bar.appendChild(track);
		bar.appendChild(pct);
		search.parentNode.insertBefore(bar, search);
		return bar;
	}

	function paintBar(pct, text, state) {
		var bar = ensureBar();
		if (!bar) {
			return;
		}
		var value = Math.max(0, Math.min(100, Math.round(pct || 0)));
		bar.hidden = false;
		bar.classList.toggle('is-done', state === 'done');
		bar.classList.toggle('is-failed', state === 'failed');
		bar.querySelector('.kloxo-upload-label').textContent = text || '';
		bar.querySelector('.kloxo-upload-fill').style.width = value + '%';
		bar.querySelector('.kloxo-upload-pct').textContent = value + '%';
		bar.setAttribute('aria-valuenow', String(value));
	}

	function hideBar() {
		var bar = document.getElementById('kloxo-upload-bar');
		if (bar) {
			bar.hidden = true;
			bar.classList.remove('is-done', 'is-failed');
		}
	}

	function hideBarSoon() {
		window.clearTimeout(barTimer);
		barTimer = window.setTimeout(hideBar, 4000);
	}

	function showStatus(text, pct, state) {
		if (!text) {
			hideBar();
			return;
		}
		paintBar(pct == null ? 0 : pct, text, state || '');
	}

	function finishUpload(result) {
		var parts = [];
		if (result.stored) {
			parts.push(result.stored + (result.stored === 1 ? ' file uploaded' : ' files uploaded'));
		}
		if (result.skipped) {
			parts.push(result.skipped + ' skipped');
		}
		if (result.failed) {
			parts.push(result.failed + ' failed');
		}
		var failed = result.failed > 0 && result.stored === 0;
		paintBar(failed ? 0 : 100, parts.join(', ') || 'Nothing uploaded', failed ? 'failed' : 'done');
		clearDropShadow();
		refreshList();
		hideBarSoon();
	}

	function runUpload(files, dest) {
		if (busy || !files || !files.length) {
			return Promise.resolve();
		}
		busy = true;
		window.clearTimeout(barTimer);
		paintBar(0, 'Uploading', '');
		return uploadSelection(files, dest, function (n, total, name, pct) {
			paintBar(pct || 0, 'Uploading ' + name, '');
		}).then(finishUpload).catch(function (err) {
			paintBar(0, err && err.message ? err.message : 'Upload failed', 'failed');
			hideBarSoon();
		}).then(function () {
			busy = false;
		});
	}

	function panelActive() {
		var pause = document.getElementById('upload-pause');
		return !!(pause && !pause.hidden);
	}

	var clearingPanel = false;

	function syncPanelBar() {
		if (busy || clearingPanel) {
			return;
		}
		var panel = document.getElementById('upload-panel');
		if (!panel || panel.classList.contains('hidden')) {
			return;
		}
		var fill = document.getElementById('upload-overall-fill');
		var pct = fill ? parseFloat(fill.style.width) || 0 : 0;
		var failed = panel.querySelector('.upload-row[data-state="failed"]');
		if (panelActive()) {
			window.clearTimeout(barTimer);
			paintBar(pct, 'Uploading', '');
			return;
		}
		if (failed) {
			paintBar(pct, 'Upload failed', 'failed');
		} else {
			paintBar(100, 'Upload complete', 'done');
		}
		hideBarSoon();
		var close = document.getElementById('upload-close');
		if (close) {
			clearingPanel = true;
			close.click();
			clearingPanel = false;
		}
	}

	function watchPanel() {
		var panel = document.getElementById('upload-panel');
		if (!panel || panelWatch) {
			ensureBar();
			return;
		}
		panelWatch = new MutationObserver(syncPanelBar);
		panelWatch.observe(panel, { attributes: true, childList: true, subtree: true, attributeFilter: ['class', 'style', 'hidden'] });
		ensureBar();
	}

	function filesInput() {
		var input = document.getElementById('kloxo-upload-files');
		if (input) {
			return input;
		}
		input = document.createElement('input');
		input.type = 'file';
		input.id = 'kloxo-upload-files';
		input.multiple = true;
		input.hidden = true;
		input.addEventListener('change', function () {
			var files = Array.prototype.slice.call(input.files || []);
			input.value = '';
			runUpload(files, currentFolder());
		});
		document.body.appendChild(input);
		return input;
	}

	function folderInput() {
		var input = document.getElementById('kloxo-upload-folder');
		if (input) {
			return input;
		}
		input = document.createElement('input');
		input.type = 'file';
		input.id = 'kloxo-upload-folder';
		input.multiple = true;
		input.webkitdirectory = true;
		input.setAttribute('webkitdirectory', '');
		input.hidden = true;
		input.addEventListener('change', function () {
			var files = Array.prototype.slice.call(input.files || []);
			input.value = '';
			runUpload(files, currentFolder());
		});
		document.body.appendChild(input);
		return input;
	}

	function closeChoice() {
		var root = document.getElementById('kloxo-upload-choice');
		if (root && root.parentNode) {
			root.parentNode.removeChild(root);
		}
		document.removeEventListener('keydown', onChoiceKey, true);
	}

	function onChoiceKey(ev) {
		if (ev.key === 'Escape') {
			ev.preventDefault();
			closeChoice();
		}
	}

	function openChoice() {
		closeChoice();
		var root = document.createElement('div');
		root.id = 'kloxo-upload-choice';
		root.className = 'dialog-root';
		root.setAttribute('role', 'dialog');
		root.setAttribute('aria-modal', 'true');
		root.setAttribute('aria-labelledby', 'kloxo-upload-title');
		var dialog = document.createElement('div');
		dialog.className = 'dialog';
		var head = document.createElement('div');
		head.className = 'dialog-header';
		var title = document.createElement('h2');
		title.id = 'kloxo-upload-title';
		title.className = 'dialog-title';
		title.textContent = 'Upload';
		var close = document.createElement('button');
		close.type = 'button';
		close.className = 'dialog-close';
		close.setAttribute('aria-label', 'Close');
		close.textContent = '×';
		close.addEventListener('click', closeChoice);
		head.appendChild(title);
		head.appendChild(close);
		var hint = document.createElement('p');
		hint.className = 'dialog-message';
		hint.textContent = 'Choose files, or a folder to keep its subfolders.';
		var choices = document.createElement('div');
		choices.className = 'kloxo-upload-choices';
		function choice(label, detail, run) {
			var btn = document.createElement('button');
			btn.type = 'button';
			btn.className = 'button kloxo-upload-choice';
			var strong = document.createElement('strong');
			strong.textContent = label;
			var span = document.createElement('span');
			span.textContent = detail;
			btn.appendChild(strong);
			btn.appendChild(span);
			btn.addEventListener('click', function () {
				closeChoice();
				run();
			});
			choices.appendChild(btn);
		}
		choice('Files', 'Pick one or more files', function () {
			filesInput().click();
		});
		choice('Folder', 'Pick a folder and its subfolders', function () {
			folderInput().click();
		});
		dialog.appendChild(head);
		dialog.appendChild(hint);
		dialog.appendChild(choices);
		root.appendChild(dialog);
		root.addEventListener('click', function (ev) {
			if (ev.target === root) {
				closeChoice();
			}
		});
		document.body.appendChild(root);
		document.addEventListener('keydown', onChoiceKey, true);
		choices.querySelector('button').focus();
	}

	function readEntry(entry, prefix) {
		return new Promise(function (resolve) {
			if (!entry) {
				resolve([]);
				return;
			}
			if (entry.isFile) {
				entry.file(function (file) {
					try {
						file._kloxoRelative = prefix + file.name;
					} catch (e) {}
					resolve([file]);
				}, function () { resolve([]); });
				return;
			}
			if (!entry.isDirectory) {
				resolve([]);
				return;
			}
			var reader = entry.createReader();
			var all = [];
			function batch() {
				reader.readEntries(function (children) {
					if (!children.length) {
						resolve(all);
						return;
					}
					var chain = Promise.resolve();
					Array.prototype.forEach.call(children, function (child) {
						chain = chain.then(function () {
							return readEntry(child, prefix + entry.name + '/').then(function (files) {
								all = all.concat(files);
							});
						});
					});
					chain.then(batch);
				}, function () { resolve(all); });
			}
			batch();
		});
	}

	function onUploadClick(ev) {
		var btn = ev.target && ev.target.closest ? ev.target.closest('#btn-upload') : null;
		if (!btn || btn.disabled) {
			return;
		}
		ev.preventDefault();
		ev.stopPropagation();
		ev.stopImmediatePropagation();
		openChoice();
	}

	function clearDropShadow() {
		document.body.classList.remove('is-dragging');
	}

	function onDrop(ev) {
		if (!document.getElementById('btn-upload') || !ev.dataTransfer || !ev.dataTransfer.items) {
			return;
		}
		var entries = [];
		for (var i = 0; i < ev.dataTransfer.items.length; i++) {
			var item = ev.dataTransfer.items[i];
			var entry = item.webkitGetAsEntry ? item.webkitGetAsEntry() : null;
			if (!entry) {
				continue;
			}
			entries.push(entry);
		}
		if (!entries.length) {
			return;
		}
		ev.preventDefault();
		ev.stopPropagation();
		ev.stopImmediatePropagation();
		clearDropShadow();
		var dest = currentFolder();
		var chain = Promise.resolve([]);
		entries.forEach(function (entry) {
			chain = chain.then(function (files) {
				return readEntry(entry, '').then(function (more) {
					if (!entry.isDirectory) {
						more.forEach(function (file) {
							try { file._kloxoRelative = file.name; } catch (e) {}
						});
					}
					return files.concat(more);
				});
			});
		});
		chain.then(function (files) {
			runUpload(files, dest);
		});
	}

	function startUpload() {
		placeSearch();
		document.addEventListener('click', onUploadClick, true);
		window.addEventListener('drop', onDrop, true);
		filesInput();
		folderInput();
		watchPanel();
		var ready = new MutationObserver(watchPanel);
		ready.observe(document.documentElement, { childList: true, subtree: true });
	}

	window.KloxoFileUpload = {
		uploadSelection: uploadSelection,
		currentFolder: currentFolder
	};

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', startUpload);
	} else {
		startUpload();
	}
})();

/*
 * A dialog is centred in the part of the File Manager that is on screen.
 * The frame grows with the listing, so the middle of the frame can be below the window.
 */
(function () {
	function visibleBand() {
		var frame = window.frameElement;
		if (!frame || !window.parent) {
			return null;
		}
		var rect = frame.getBoundingClientRect();
		var parentH = window.parent.innerHeight || 0;
		var top = Math.max(0, -rect.top);
		var bottom = Math.min(rect.height, parentH - rect.top);
		if (bottom - top < 160) {
			return null;
		}
		return { top: top, height: bottom - top };
	}

	function place(root) {
		var band = visibleBand();
		if (!band || !root) {
			return;
		}
		root.style.top = band.top + 'px';
		root.style.height = band.height + 'px';
		root.style.bottom = 'auto';
		root.style.left = '0';
		root.style.right = '0';
	}

	function placeAll() {
		var roots = document.querySelectorAll('.dialog-root');
		for (var i = 0; i < roots.length; i++) {
			place(roots[i]);
		}
	}

	function start() {
		var observer = new MutationObserver(placeAll);
		observer.observe(document.documentElement, { childList: true, subtree: true });
		window.addEventListener('resize', placeAll);
		try {
			window.parent.addEventListener('scroll', placeAll, true);
			window.parent.addEventListener('resize', placeAll);
		} catch (e) {}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})();

/*
 * File Manager icons are the panel file icons. FileGator draws emoji, and the
 * panel typeface leaves those glyphs cramped or showing the wrong mark.
 */
(function () {
	var EXT = {
		doc: ['word', 'DOC'], docx: ['word', 'DOCX'], odt: ['word', 'ODT'], rtf: ['word', 'RTF'],
		xls: ['excel', 'XLS'], xlsx: ['excel', 'XLSX'], xlsm: ['excel', 'XLSM'], ods: ['excel', 'ODS'], csv: ['excel', 'CSV'],
		ppt: ['slide', 'PPT'], pptx: ['slide', 'PPTX'], odp: ['slide', 'ODP'],
		txt: ['text', 'TXT'], text: ['text', 'TXT'], md: ['text', 'MD'], markdown: ['text', 'MD'], log: ['text', 'LOG'],
		php: ['php', 'PHP'], phtml: ['php', 'PHP'],
		c: ['c', 'C'], h: ['c', 'H'],
		cc: ['cpp', 'C++'], cpp: ['cpp', 'C++'], cxx: ['cpp', 'C++'], hpp: ['cpp', 'H++'],
		html: ['html', 'HTML'], htm: ['html', 'HTM'], xhtml: ['html', 'HTML'],
		css: ['css', 'CSS'], scss: ['css', 'SCSS'], sass: ['css', 'SASS'], less: ['css', 'LESS'],
		js: ['js', 'JS'], mjs: ['js', 'JS'], cjs: ['js', 'JS'], jsx: ['js', 'JSX'],
		ts: ['ts', 'TS'], tsx: ['ts', 'TSX'],
		json: ['json', 'JSON'], xml: ['xml', 'XML'], sql: ['sql', 'SQL'],
		py: ['py', 'PY'], rb: ['code', 'RB'], pl: ['code', 'PL'],
		sh: ['sh', 'SH'], bash: ['sh', 'SH'], zsh: ['sh', 'SH'],
		java: ['code', 'JAVA'], go: ['code', 'GO'], rs: ['code', 'RS'],
		yml: ['conf', 'YAML'], yaml: ['conf', 'YAML'], ini: ['conf', 'INI'], conf: ['conf', 'CONF'],
		cfg: ['conf', 'CFG'], cnf: ['conf', 'CNF'], env: ['conf', 'ENV'], htaccess: ['conf', 'CONF'],
		zip: ['zip', 'ZIP'], jar: ['zip', 'JAR'], gz: ['gz', 'GZ'], tgz: ['zip', 'TGZ'], tar: ['zip', 'TAR'],
		bz2: ['zip', 'BZ2'], xz: ['zip', 'XZ'], '7z': ['zip', '7Z'], rar: ['rar', 'RAR'],
		png: ['image', 'PNG'], jpg: ['image', 'JPG'], jpeg: ['image', 'JPG'], gif: ['image', 'GIF'],
		webp: ['image', 'WEBP'], svg: ['image', 'SVG'], ico: ['image', 'ICO'], bmp: ['image', 'BMP'],
		mp3: ['audio', 'MP3'], wav: ['audio', 'WAV'], ogg: ['audio', 'OGG'], flac: ['audio', 'FLAC'],
		mp4: ['video', 'MP4'], webm: ['video', 'WEBM'], mov: ['video', 'MOV'], avi: ['video', 'AVI'], mkv: ['video', 'MKV'],
		ttf: ['font', 'TTF'], otf: ['font', 'OTF'], woff: ['font', 'WOFF'], woff2: ['font', 'WOFF2'],
		pdf: ['pdf', 'PDF']
	};
	var LOOK = {
		word: ['#2b579a', '#ffffff', 'W'],
		excel: ['#217346', '#ffffff', 'X'],
		slide: ['#c43e1c', '#ffffff', 'P'],
		pdf: ['#d32f2f', '#ffffff', 'PDF'],
		text: ['#5f6b7a', '#ffffff', 'TXT'],
		php: ['#777bb4', '#ffffff', 'PHP'],
		c: ['#5c6bc0', '#ffffff', 'C'],
		cpp: ['#00599c', '#ffffff', 'C++'],
		html: ['#e34f26', '#ffffff', 'HTML'],
		css: ['#1572b6', '#ffffff', 'CSS'],
		js: ['#f7df1e', '#1c1c1c', 'JS'],
		ts: ['#3178c6', '#ffffff', 'TS'],
		json: ['#5b8c2a', '#ffffff', '{}'],
		xml: ['#0e7490', '#ffffff', 'XML'],
		sql: ['#0f766e', '#ffffff', 'SQL'],
		py: ['#3776ab', '#ffffff', 'PY'],
		sh: ['#3f3f46', '#ffffff', 'SH'],
		code: ['#4338ca', '#ffffff', '</>'],
		conf: ['#667085', '#ffffff', 'CFG'],
		image: ['#15803d', '#ffffff', 'IMG'],
		audio: ['#7e22ce', '#ffffff', 'AUD'],
		video: ['#be185d', '#ffffff', 'VID'],
		font: ['#9f1239', '#ffffff', 'Aa'],
		zip: ['#c2410c', '#ffffff', 'ZIP'],
		rar: ['#6d28d9', '#ffffff', 'RAR'],
		gz: ['#1d4ed8', '#ffffff', 'GZ'],
		file: ['#667085', '#ffffff', '']
	};
	var painting = false;

	function fileExt(name) {
		var base = String(name || '').toLowerCase();
		if (base === '.htaccess' || base === 'htaccess') {
			return 'htaccess';
		}
		if (base.charAt(0) === '.' && base.indexOf('.', 1) < 0) {
			return base.slice(1);
		}
		var dot = base.lastIndexOf('.');
		if (dot <= 0 || dot === base.length - 1) {
			return '';
		}
		return base.slice(dot + 1);
	}

	function fileInfo(name) {
		var ext = fileExt(name);
		if (ext && EXT[ext]) {
			return EXT[ext];
		}
		if (ext && /^[a-z0-9]{1,5}$/.test(ext)) {
			return ['file', ext.toUpperCase()];
		}
		return ['file', ''];
	}

	function xmlText(value) {
		return String(value == null ? '' : value).replace(/[&<>"']/g, function (ch) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch];
		});
	}

	function markSvg(kind) {
		var path = kind === 'up'
			? '<path d="M12 19V5M6 11l6-6 6 6"/>'
			: '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>';
		return '<svg class="kloxo-fic kloxo-fic-mark" viewBox="0 0 24 24" aria-hidden="true">' + path + '</svg>';
	}

	function fileSvg(kind, label) {
		var look = LOOK[kind] || LOOK.file;
		var text = label || look[2] || '';
		var size = text.length > 4 ? 6.2 : (text.length > 3 ? 6.8 : (text.length > 2 ? 7.4 : 8.2));
		var archive = kind === 'zip' || kind === 'rar' || kind === 'gz';
		var body = archive
			? '<rect x="6" y="2" width="20" height="40" rx="3" fill="#fff" stroke="#d0d5dd"/>'
				+ '<rect x="13.2" y="6" width="5.6" height="3.2" rx=".6" fill="' + look[0] + '"/>'
				+ '<rect x="13.2" y="10.4" width="5.6" height="3.2" rx=".6" fill="#fff" stroke="' + look[0] + '"/>'
				+ '<rect x="13.2" y="14.8" width="5.6" height="3.2" rx=".6" fill="' + look[0] + '"/>'
				+ '<rect x="13.2" y="19.2" width="5.6" height="3.2" rx=".6" fill="#fff" stroke="' + look[0] + '"/>'
			: '<path d="M7 2h13.2L29 10.2V40a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2z" fill="#fff" stroke="#d0d5dd"/>'
				+ '<path d="M20.2 2v6.4A1.8 1.8 0 0 0 22 10.2H29" fill="#eef2f6" stroke="#d0d5dd"/>';
		return '<svg class="kloxo-fic" viewBox="0 0 32 44" aria-hidden="true">' + body
			+ '<rect x="5" y="30.5" width="22" height="10" rx="1.5" fill="' + look[0] + '"/>'
			+ '<text x="16" y="38" text-anchor="middle" fill="' + look[1] + '" font-size="' + size + '" font-weight="700" font-family="Inter, sans-serif">' + xmlText(text) + '</text>'
			+ '</svg>';
	}

	function rowName(row) {
		var name = row.querySelector('.file-name span:last-child');
		return name ? name.textContent.trim() : '';
	}

	function paintIcon(icon) {
		var row = icon.closest('tr');
		var link = icon.closest('.file-name');
		if (!row || !link) {
			return;
		}
		var name = rowName(row);
		var key = name + '|' + (link.classList.contains('is-dir') ? 'dir' : 'file') + '|' + (link.classList.contains('is-back') ? 'back' : '') + '|fa';
		if (icon.getAttribute('data-kloxo-icon') === key && icon.querySelector('svg')) {
			return;
		}
		var html;
		if (link.classList.contains('is-back') || name === '..') {
			html = markSvg('up');
		} else if (link.classList.contains('is-dir')) {
			html = faSvg('folder');
		} else {
			var info = fileInfo(name);
			html = fileSvg(info[0], info[1]);
		}
		icon.setAttribute('data-kloxo-icon', key);
		icon.innerHTML = html;
	}

	var FA = {
		download: ['0 0 448 512', 'M256 32c0-17.7-14.3-32-32-32s-32 14.3-32 32l0 210.7-41.4-41.4c-12.5-12.5-32.8-12.5-45.3 0s-12.5 32.8 0 45.3l96 96c12.5 12.5 32.8 12.5 45.3 0l96-96c12.5-12.5 12.5-32.8 0-45.3s-32.8-12.5-45.3 0L256 242.7 256 32zM64 320c-35.3 0-64 28.7-64 64l0 32c0 35.3 28.7 64 64 64l320 0c35.3 0 64-28.7 64-64l0-32c0-35.3-28.7-64-64-64l-46.9 0-56.6 56.6c-31.2 31.2-81.9 31.2-113.1 0L110.9 320 64 320zm304 56a24 24 0 1 1 0 48 24 24 0 1 1 0-48z'],
		copy: ['0 0 448 512', 'M192 0c-35.3 0-64 28.7-64 64l0 256c0 35.3 28.7 64 64 64l192 0c35.3 0 64-28.7 64-64l0-200.6c0-17.4-7.1-34.1-19.7-46.2L370.6 17.8C358.7 6.4 342.8 0 326.3 0L192 0zM64 128c-35.3 0-64 28.7-64 64L0 448c0 35.3 28.7 64 64 64l192 0c35.3 0 64-28.7 64-64l0-16-64 0 0 16-192 0 0-256 16 0 0-64-16 0z'],
		edit: ['0 0 640 512', 'M128.1 0c-35.3 0-64 28.7-64 64l0 384c0 35.3 28.7 64 64 64l146.2 0 10.9-54.5c4.3-21.7 15-41.6 30.6-57.2l132.2-132.2 0-97.5c0-17-6.7-33.3-18.7-45.3L322.8 18.7C310.8 6.7 294.5 0 277.6 0L128.1 0zM389.6 176l-93.5 0c-13.3 0-24-10.7-24-24l0-93.5 117.5 117.5zM332.3 466.9l-11.9 59.6c-.2 .9-.3 1.9-.3 2.9 0 8 6.5 14.6 14.6 14.6 1 0 1.9-.1 2.9-.3l59.6-11.9c12.4-2.5 23.8-8.6 32.7-17.5l118.9-118.9-80-80-118.9 118.9c-8.9 8.9-15 20.3-17.5 32.7zm267.8-123c22.1-22.1 22.1-57.9 0-80s-57.9-22.1-80 0l-28.8 28.8 80 80 28.8-28.8z'],
		rename: ['0 0 256 512', 'M.1 29.3C-1.4 47 11.7 62.4 29.3 63.9l8 .7C70.5 67.3 96 95 96 128.3l0 95.7-32 0c-17.7 0-32 14.3-32 32s14.3 32 32 32l32 0 0 95.7c0 33.3-25.5 61-58.7 63.8l-8 .7C11.7 449.6-1.4 465 .1 482.7S17 513.4 34.7 511.9l8-.7c34.1-2.8 64.2-18.9 85.4-42.9 21.2 24 51.2 40 85.4 42.9l8 .7c17.6 1.5 33.1-11.6 34.5-29.2s-11.6-33.1-29.2-34.5l-8-.7C185.5 444.7 160 417 160 383.7l0-95.7 32 0c17.7 0 32-14.3 32-32s-14.3-32-32-32l-32 0 0-95.7c0-33.3 25.5-61 58.7-63.8l8-.7c17.6-1.5 30.7-16.9 29.2-34.5S239-1.4 221.3 .1l-8 .7c-34.1 2.8-64.2 18.9-85.4 42.9-21.2-24-51.2-40-85.4-42.9l-8-.7C17-1.4 1.6 11.7 .1 29.3z'],
		delete: ['0 0 448 512', 'M136.7 5.9C141.1-7.2 153.3-16 167.1-16l113.9 0c13.8 0 26 8.8 30.4 21.9L320 32 416 32c17.7 0 32 14.3 32 32s-14.3 32-32 32L32 96C14.3 96 0 81.7 0 64S14.3 32 32 32l96 0 8.7-26.1zM32 144l384 0 0 304c0 35.3-28.7 64-64 64L96 512c-35.3 0-64-28.7-64-64l0-304zm88 64c-13.3 0-24 10.7-24 24l0 192c0 13.3 10.7 24 24 24s24-10.7 24-24l0-192c0-13.3-10.7-24-24-24zm104 0c-13.3 0-24 10.7-24 24l0 192c0 13.3 10.7 24 24 24s24-10.7 24-24l0-192c0-13.3-10.7-24-24-24zm104 0c-13.3 0-24 10.7-24 24l0 192c0 13.3 10.7 24 24 24s24-10.7 24-24l0-192c0-13.3-10.7-24-24-24z'],
		ownership: ['0 0 448 512', 'M224 248a120 120 0 1 0 0-240 120 120 0 1 0 0 240zm-29.7 56C95.8 304 16 383.8 16 482.3 16 498.7 29.3 512 45.7 512l356.6 0c16.4 0 29.7-13.3 29.7-29.7 0-98.5-79.8-178.3-178.3-178.3l-59.4 0z'],
		permissions: ['0 0 448 512', 'M144 144l0 48 160 0 0-48c0-44.2-35.8-80-80-80s-80 35.8-80 80zM80 192l0-48C80 64.5 144.5 0 224 0s144 64.5 144 144l0 48 16 0c35.3 0 64 28.7 64 64l0 192c0 35.3-28.7 64-64 64L64 512c-35.3 0-64-28.7-64-64L0 256c0-35.3 28.7-64 64-64l16 0z'],
		chmod: ['0 0 448 512', 'M144 144l0 48 160 0 0-48c0-44.2-35.8-80-80-80s-80 35.8-80 80zM80 192l0-48C80 64.5 144.5 0 224 0s144 64.5 144 144l0 48 16 0c35.3 0 64 28.7 64 64l0 192c0 35.3-28.7 64-64 64L64 512c-35.3 0-64-28.7-64-64L0 256c0-35.3 28.7-64 64-64l16 0z'],
		folder: ['0 0 512 512', 'M64 448l384 0c35.3 0 64-28.7 64-64l0-240c0-35.3-28.7-64-64-64L298.7 80c-6.9 0-13.7-2.2-19.2-6.4L241.1 44.8C230 36.5 216.5 32 202.7 32L64 32C28.7 32 0 60.7 0 96L0 384c0 35.3 28.7 64 64 64z'],
		folderOpen: ['0 0 576 512', 'M56 225.6L32.4 296.2 32.4 96c0-35.3 28.7-64 64-64l138.7 0c13.8 0 27.3 4.5 38.4 12.8l38.4 28.8c5.5 4.2 12.3 6.4 19.2 6.4l117.3 0c35.3 0 64 28.7 64 64l0 16-365.4 0c-41.3 0-78 26.4-91.1 65.6zM477.8 448L99 448c-32.8 0-55.9-32.1-45.5-63.2l48-144C108 221.2 126.4 208 147 208l378.8 0c32.8 0 55.9 32.1 45.5 63.2l-48 144c-6.5 19.6-24.9 32.8-45.5 32.8z'],
		file: ['0 0 384 512', 'M64 0C28.7 0 0 28.7 0 64L0 448c0 35.3 28.7 64 64 64l256 0c35.3 0 64-28.7 64-64l0-277.5c0-17-6.7-33.3-18.7-45.3L258.7 18.7C246.7 6.7 230.5 0 213.5 0L64 0zM325.5 176L232 176c-13.3 0-24-10.7-24-24L208 58.5 325.5 176z'],
		zip: ['0 0 448 512', 'M64 32C28.7 32 0 60.7 0 96L0 416c0 35.3 28.7 64 64 64l320 0c35.3 0 64-28.7 64-64l0-320c0-35.3-28.7-64-64-64L64 32zM96 96l256 0 0 64-256 0 0-64zm0 128l256 0 0 160-256 0 0-160zm80 32c-8.8 0-16 7.2-16 16l0 64c0 8.8 7.2 16 16 16l96 0c8.8 0 16-7.2 16-16l0-64c0-8.8-7.2-16-16-16l-96 0z'],
		view: ['0 0 576 512', 'M288 32c-80.8 0-145.5 36.8-192.6 80.6-46.8 43.5-78.1 95.4-93 131.1-3.3 7.9-3.3 16.7 0 24.6 14.9 35.7 46.2 87.7 93 131.1 47.1 43.7 111.8 80.6 192.6 80.6s145.5-36.8 192.6-80.6c46.8-43.5 78.1-95.4 93-131.1 3.3-7.9 3.3-16.7 0-24.6-14.9-35.7-46.2-87.7-93-131.1-47.1-43.7-111.8-80.6-192.6-80.6zM144 256a144 144 0 1 1 288 0 144 144 0 1 1 -288 0zm144-64c0 35.3-28.7 64-64 64-11.5 0-22.3-3-31.7-8.4-1 10.9-.1 22.1 2.9 33.2 13.7 51.2 66.4 81.6 117.6 67.9s81.6-66.4 67.9-117.6c-12.2-45.7-55.5-74.8-101.1-70.8 5.3 9.3 8.4 20.1 8.4 31.7z'],
		share: ['0 0 576 512', 'M419.5 96c-16.6 0-32.7 4.5-46.8 12.7-15.8-16-34.2-29.4-54.5-39.5 28.2-24 64.1-37.2 101.3-37.2 86.4 0 156.5 70 156.5 156.5 0 41.5-16.5 81.3-45.8 110.6l-71.1 71.1c-29.3 29.3-69.1 45.8-110.6 45.8-86.4 0-156.5-70-156.5-156.5 0-1.5 0-3 .1-4.5 .5-17.7 15.2-31.6 32.9-31.1s31.6 15.2 31.1 32.9c0 .9 0 1.8 0 2.6 0 51.1 41.4 92.5 92.5 92.5 24.5 0 48-9.7 65.4-27.1l71.1-71.1c17.3-17.3 27.1-40.9 27.1-65.4 0-51.1-41.4-92.5-92.5-92.5zM275.2 173.3c-1.9-.8-3.8-1.9-5.5-3.1-12.6-6.5-27-10.2-42.1-10.2-24.5 0-48 9.7-65.4 27.1L91.1 258.2c-17.3 17.3-27.1 40.9-27.1 65.4 0 51.1 41.4 92.5 92.5 92.5 16.5 0 32.6-4.4 46.7-12.6 15.8 16 34.2 29.4 54.6 39.5-28.2 23.9-64 37.2-101.3 37.2-86.4 0-156.5-70-156.5-156.5 0-41.5 16.5-81.3 45.8-110.6l71.1-71.1c29.3-29.3 69.1-45.8 110.6-45.8 86.6 0 156.5 70.6 156.5 156.9 0 1.3 0 2.6 0 3.9-.4 17.7-15.1 31.6-32.8 31.2s-31.6-15.1-31.2-32.8c0-.8 0-1.5 0-2.3 0-33.7-18-63.3-44.8-79.6z'],
		size: ['0 0 512 512', 'M32 32c17.7 0 32 14.3 32 32l0 336c0 8.8 7.2 16 16 16l400 0c17.7 0 32 14.3 32 32s-14.3 32-32 32L80 480c-44.2 0-80-35.8-80-80L0 64C0 46.3 14.3 32 32 32zM144 224c17.7 0 32 14.3 32 32l0 64c0 17.7-14.3 32-32 32s-32-14.3-32-32l0-64c0-17.7 14.3-32 32-32zm144-64l0 160c0 17.7-14.3 32-32 32s-32-14.3-32-32l0-160c0-17.7 14.3-32 32-32s32 14.3 32 32zm80 32c17.7 0 32 14.3 32 32l0 96c0 17.7-14.3 32-32 32s-32-14.3-32-32l0-96c0-17.7 14.3-32 32-32zM512 96l0 224c0 17.7-14.3 32-32 32s-32-14.3-32-32l0-224c0-17.7 14.3-32 32-32s32 14.3 32 32z'],
		move: ['0 0 448 512', 'M438.6 278.6c12.5-12.5 12.5-32.8 0-45.3l-160-160c-12.5-12.5-32.8-12.5-45.3 0s-12.5 32.8 0 45.3L338.7 224 32 224c-17.7 0-32 14.3-32 32s14.3 32 32 32l306.7 0L233.4 393.4c-12.5 12.5-12.5 32.8 0 45.3s32.8 12.5 45.3 0l160-160z'],
	};

	function faSvg(name) {
		var icon = FA[name] || FA.file;
		var folder = name === 'folder' || name === 'folderOpen' ? ' kloxo-fa-folder' : '';
		return '<svg class="kloxo-fa' + folder + '" viewBox="' + icon[0] + '" aria-hidden="true"><path fill="currentColor" d="' + icon[1] + '"/></svg>';
	}

	var STROKE = {
		upload: '<path d="M12 16V5"/><path d="m8 9 4-4 4 4"/><path d="M5 19h14"/>',
		plus: '<path d="M12 5v14M5 12h14"/>',
		folder: '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
		tree: '<path d="M4 3v18"/><path d="M4 8h6"/><path d="M4 16h6"/><rect x="11" y="5" width="9" height="6" rx="1.2"/><rect x="11" y="13" width="9" height="6" rx="1.2"/>',
		folderPlus: '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M12 11v6M9 14h6"/>',
		filePlus: '<path d="M7 3h7l5 5v13H7z"/><path d="M14 3v5h5M12 12v6M9 15h6"/>',
		refresh: '<path d="M20 12a8 8 0 1 1-2.3-5.7M20 4v4h-4"/>',
		view: '<path d="M2 12C4.2 7.2 7.8 5 12 5s7.8 2.2 10 7c-2.2 4.8-5.8 7-10 7s-7.8-2.2-10-7z"/><circle cx="12" cy="12" r="2.2"/>',
		edit: '<path d="M6 3h7l4 4v6"/><path d="M6 3v18h7"/><path d="m13.2 19.2 6.3-6.3 2 2-6.3 6.3H13.2z"/>',
		rename: '<path d="M8 5h8M8 19h8M12 5v14"/>',
		copy: '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V6a2 2 0 0 1 2-2h9"/>',
		move: '<path d="M5 12h14M13 6l6 6-6 6"/>',
		download: '<path d="M12 4v12M7 11l5 5 5-5"/><path d="M5 20h14"/>',
		zip: '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M4 8h16M10 8v3h4V8M9 15h6"/>',
		unzip: '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M4 8h16M10 8v3h4V8M9 15h6"/>',
		permissions: '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
		ownership: '<circle cx="12" cy="8" r="3.5"/><path d="M5 20c.6-4 3.2-6 7-6s6.4 2 7 6"/>',
		delete: '<path d="M4 7h16M9 7V5h6v2M7 7l1 13h8l1-13"/>',
		file: '<path d="M7 3h7l5 5v13H7z"/><path d="M14 3v5h5"/>'
	};

	function strokeSvg(name) {
		return '<svg class="kloxo-stroke" viewBox="0 0 24 24" aria-hidden="true">' + (STROKE[name] || STROKE.file) + '</svg>';
	}

	function toolbarKind(btn) {
		var id = btn.id || '';
		if (id === 'btn-upload') { return 'upload'; }
		if (id === 'btn-new') { return 'plus'; }
		if (id === 'btn-tree') { return 'tree'; }
		if (id === 'btn-refresh') { return 'refresh'; }
		if (id === 'btn-kloxo-newfolder') { return 'folderPlus'; }
		if (id === 'btn-kloxo-newfile') { return 'filePlus'; }
		if (id.indexOf('btn-kloxo-') === 0) { return id.slice(10); }
		var label = (btn.getAttribute('data-kloxo-tip') || btn.getAttribute('aria-label') || '').toLowerCase();
		if (label.indexOf('upload') !== -1) { return 'upload'; }
		if (label.indexOf('new folder') !== -1) { return 'folderPlus'; }
		if (label.indexOf('new file') !== -1) { return 'filePlus'; }
		if (label.indexOf('new') !== -1) { return 'plus'; }
		if (label.indexOf('tree') !== -1) { return 'tree'; }
		if (label.indexOf('folder') !== -1) { return 'folder'; }
		if (label.indexOf('refresh') !== -1) { return 'refresh'; }
		return '';
	}

	function menuSvg(action) {
		var name = action === 'unzip' ? 'zip' : action;
		return faSvg(FA[name] ? name : 'file');
	}

	function paintMark(host, key, html) {
		if (!host) {
			return;
		}
		if (host.getAttribute('data-kloxo-icon') === key && host.querySelector('svg')) {
			return;
		}
		host.setAttribute('data-kloxo-icon', key);
		host.innerHTML = html;
	}

	function paintTree(icon) {
		var row = icon.closest('.tree-row');
		var toggle = row ? row.querySelector('.tree-toggle') : null;
		var open = !!(toggle && toggle.getAttribute('aria-expanded') === 'true');
		paintMark(icon, open ? 'fa-folder-open' : 'fa-folder', faSvg(open ? 'folderOpen' : 'folder'));
	}

	function paintMenu(icon) {
		var item = icon.closest('[data-action]');
		var action = item ? (item.getAttribute('data-action') || '') : '';
		if (!action) {
			return;
		}
		paintMark(icon, 'fa:' + action, menuSvg(action));
		var label = '';
		var spans = item.querySelectorAll('span');
		var s;
		for (s = 0; s < spans.length; s++) {
			if (!spans[s].classList.contains('row-menu-icon')) {
				label = (spans[s].textContent || '').replace(/\s+/g, ' ').trim();
				if (label) {
					break;
				}
			}
		}
		if (!label) {
			label = action.charAt(0).toUpperCase() + action.slice(1);
		}
		item.setAttribute('data-kloxo-tip', label);
		item.setAttribute('aria-label', label);
		item.removeAttribute('title');
	}

	function tipLabel(btn) {
		var named = btn.getAttribute('data-kloxo-tip') || btn.getAttribute('aria-label') || btn.getAttribute('title') || '';
		if (named) {
			return named.replace(/\s+/g, ' ').trim();
		}
		var sr = btn.querySelector('.sr-only, #btn-upload-label, #btn-new-label');
		if (sr) {
			return (sr.textContent || '').replace(/\s+/g, ' ').trim();
		}
		return (btn.textContent || '').replace(/\s+/g, ' ').trim();
	}

	function keepToolbarLabels(btn) {
		var keep = [];
		var nodes = btn.querySelectorAll('.sr-only, #btn-new-label, #btn-upload-label');
		var i;
		for (i = 0; i < nodes.length; i++) {
			keep.push(nodes[i]);
			if (nodes[i].parentNode) {
				nodes[i].parentNode.removeChild(nodes[i]);
			}
		}
		return keep;
	}

	function restoreToolbarLabels(btn, keep, label) {
		var i;
		for (i = 0; i < keep.length; i++) {
			btn.appendChild(keep[i]);
		}
		if (!btn.querySelector('.sr-only') && !btn.querySelector('#btn-new-label, #btn-upload-label')) {
			var sr = document.createElement('span');
			sr.className = 'sr-only';
			sr.textContent = label || '';
			btn.appendChild(sr);
		}
	}

	function toolbarPainted(btn, kind) {
		return btn.getAttribute('data-kloxo-stroke') === kind
			&& btn.querySelector('.kloxo-stroke')
			&& (btn.querySelector('.sr-only') || btn.querySelector('#btn-new-label, #btn-upload-label'));
	}

	function paintToolbar() {
		var buttons = document.querySelectorAll('.pathbar-actions .button, #kloxo-item-actions .button');
		var i;
		for (i = 0; i < buttons.length; i++) {
			var btn = buttons[i];
			if (btn.closest('.selection-actions:not(#kloxo-item-actions)') || btn.id === 'btn-selection-clear' || btn.id === 'btn-new') {
				continue;
			}
			var label = tipLabel(btn);
			if (label) {
				btn.setAttribute('data-kloxo-tip', label);
				btn.setAttribute('aria-label', label);
				btn.removeAttribute('title');
			}
			var kind = toolbarKind(btn);
			if (!kind) {
				continue;
			}
			if (toolbarPainted(btn, kind)) {
				continue;
			}
			var keep = keepToolbarLabels(btn);
			var lab = document.createElement('span');
			lab.className = 'kloxo-tip-lab';
			lab.textContent = label || kind;
			btn.setAttribute('data-kloxo-stroke', kind);
			btn.textContent = '';
			btn.insertAdjacentHTML('afterbegin', strokeSvg(kind));
			btn.appendChild(lab);
			restoreToolbarLabels(btn, keep, label || kind);
		}
	}

	var tipEl = null;
	var tipFor = null;

	function hideTip() {
		tipFor = null;
		if (tipEl) {
			tipEl.classList.remove('on');
		}
	}

	function showTip(btn) {
		var text = btn.getAttribute('data-kloxo-tip') || '';
		if (!text) {
			return;
		}
		if (!tipEl) {
			tipEl = document.createElement('div');
			tipEl.id = 'kloxo-tip';
			tipEl.setAttribute('role', 'tooltip');
			document.body.appendChild(tipEl);
		}
		tipEl.textContent = text;
		tipEl.classList.add('on');
		var box = btn.getBoundingClientRect();
		var left = box.left + box.width / 2 - tipEl.offsetWidth / 2;
		var top = box.top - tipEl.offsetHeight - 6;
		if (top < 6) {
			top = box.bottom + 6;
		}
		tipEl.style.left = Math.round(Math.max(6, Math.min(left, (window.innerWidth || 800) - tipEl.offsetWidth - 6))) + 'px';
		tipEl.style.top = Math.round(top) + 'px';
	}

	function tipButton(node) {
		if (!node || !node.closest) {
			return null;
		}
		return node.closest('.pathbar-actions .button, #kloxo-item-actions .button, .row-menu .row-menu-item');
	}

	function paintChoice(btn) {
		var label = btn.querySelector('strong');
		var kind = label && label.textContent.trim() === 'Folder' ? 'folder' : 'file';
		var icon = btn.querySelector('.kloxo-upload-icon');
		if (!icon) {
			icon = document.createElement('span');
			icon.className = 'kloxo-upload-icon';
			btn.insertBefore(icon, btn.firstChild);
		}
		if (kind === 'folder') {
			paintMark(icon, 'fa-folder', faSvg('folder'));
		} else {
			paintMark(icon, 'fa-file', faSvg('file'));
		}
		if (!btn.querySelector('.kloxo-upload-copy')) {
			var copy = document.createElement('span');
			copy.className = 'kloxo-upload-copy';
			while (btn.childNodes.length > 1) {
				copy.appendChild(btn.childNodes[1]);
			}
			btn.appendChild(copy);
		}
	}

	function paintAll() {
		if (painting) {
			return;
		}
		painting = true;
		var icons = document.querySelectorAll('.file-table .file-icon');
		var i;
		for (i = 0; i < icons.length; i++) {
			paintIcon(icons[i]);
		}
		var trees = document.querySelectorAll('.tree-icon');
		for (i = 0; i < trees.length; i++) {
			paintTree(trees[i]);
		}
		var menus = document.querySelectorAll('.row-menu .row-menu-icon');
		for (i = 0; i < menus.length; i++) {
			paintMenu(menus[i]);
		}
		var choices = document.querySelectorAll('#kloxo-upload-choice .kloxo-upload-choice');
		for (i = 0; i < choices.length; i++) {
			paintChoice(choices[i]);
		}
		paintToolbar();
		painting = false;
	}

	function start() {
		var observer = new MutationObserver(paintAll);
		observer.observe(document.documentElement, { childList: true, subtree: true });
		document.addEventListener('mouseover', function (ev) {
			var btn = tipButton(ev.target);
			if (!btn || btn === tipFor) {
				return;
			}
			tipFor = btn;
			showTip(btn);
		});
		document.addEventListener('mouseout', function (ev) {
			var btn = tipButton(ev.target);
			if (!btn || (ev.relatedTarget && btn.contains(ev.relatedTarget))) {
				return;
			}
			hideTip();
		});
		document.addEventListener('focusin', function (ev) {
			var btn = tipButton(ev.target);
			if (btn) {
				tipFor = btn;
				showTip(btn);
			}
		});
		document.addEventListener('focusout', hideTip);
		paintAll();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})();

/*
 * A folder row shows its size in the Size column, in place of the word Folder.
 * The Actions menu leaves Calculate size out, because the size is already there.
 */
(function () {
	var cache = {};
	var queue = [];
	var queued = {};
	var inflight = 0;
	var generation = 0;
	var folder = '';
	var scheduled = false;
	var painting = false;
	var sizeAbort = null;
	var sizePath = '';
	var sizePaused = false;

	function formatSize(bytes) {
		bytes = Number(bytes);
		if (bytes === 0) {
			return '0 B';
		}
		if (!isFinite(bytes) || bytes < 0) {
			return '—';
		}
		var units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
		var exp = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), units.length - 1);
		var value = bytes / Math.pow(1024, exp);
		var digits = exp === 0 || value >= 100 ? 0 : 1;
		return value.toFixed(digits) + ' ' + units[exp];
	}

	function apiUrl(path) {
		return document.baseURI.replace(/\/$/, '') + path;
	}

	function cleanPath(path) {
		path = String(path || '');
		if (!path || path.charAt(0) !== '/' || path.indexOf('..') !== -1 || path.indexOf('\\') !== -1 || path.length > 1024) {
			return '';
		}
		return path.replace(/\/+$/, '') || '/';
	}

	function rowPath(row) {
		var box = row.querySelector('.row-check');
		var path = box ? (box.getAttribute('data-path') || '') : '';
		if (!path) {
			var link = row.querySelector('.file-name');
			var href = link ? (link.getAttribute('href') || '') : '';
			if (href.charAt(0) === '#') {
				try {
					path = decodeURIComponent(href.slice(1));
				} catch (e) {
					path = '';
				}
			}
		}
		return cleanPath(path);
	}

	function folderRows() {
		var body = document.querySelector('.file-table tbody');
		if (!body) {
			return [];
		}
		return Array.prototype.filter.call(body.querySelectorAll('tr'), function (row) {
			var link = row.querySelector('.file-name');
			if (!link || !link.classList.contains('is-dir')) {
				return false;
			}
			if (row.hidden || row.classList.contains('kloxo-page-off') || row.classList.contains('kloxo-undo-row')) {
				return false;
			}
			return rowPath(row) !== '';
		});
	}

	function paintRow(row, text) {
		var size = row.querySelector('.col-size');
		var meta = row.querySelector('.col-meta');
		var time = row.querySelector('.col-time');
		if (size && size.textContent !== text) {
			size.textContent = text;
		}
		if (meta) {
			var date = time ? String(time.textContent || '').trim() : '';
			var owner = row.getAttribute('data-kloxo-owner') || '';
			var perm = row.getAttribute('data-kloxo-perm') || '';
			var parts = [text];
			if (owner) {
				parts.push(owner);
			}
			if (perm) {
				parts.push(perm);
			}
			if (date) {
				parts.push(date);
			}
			var next = parts.join(' · ');
			if (meta.textContent !== next) {
				meta.textContent = next;
			}
		}
		row.setAttribute('data-kloxo-size', text);
	}

	function pump() {
		if (document.documentElement.getAttribute('data-kloxo-info') === '1') {
			return;
		}
		while (inflight < 1 && queue.length) {
			var path = queue.shift();
			delete queued[path];
			inflight += 1;
			fetchSize(path, generation);
		}
	}

	function fetchSize(path, gen) {
		var ac = typeof AbortController === 'function' ? new AbortController() : null;
		var timedOut = false;
		sizeAbort = ac;
		sizePath = path;
		var timer = window.setTimeout(function () {
			timedOut = true;
			if (ac) {
				ac.abort();
			}
		}, 8000);
		var opts = {
			credentials: 'same-origin',
			headers: { Accept: 'application/json' }
		};
		if (ac) {
			opts.signal = ac.signal;
		}
		fetch(apiUrl('/api/files/size?path=' + encodeURIComponent(path)), opts).then(function (res) {
			return res.text().then(function (text) {
				var payload = null;
				if (text) {
					try { payload = JSON.parse(text); } catch (e) { payload = null; }
				}
				if (!res.ok || !payload || !payload.data || typeof payload.data.size === 'undefined') {
					throw new Error('size');
				}
				return payload.data.size;
			});
		}).then(function (bytes) {
			if (gen !== generation) {
				return;
			}
			cache[path] = formatSize(bytes);
			paintCached(path);
		}).catch(function () {
			if (gen !== generation) {
				return;
			}
			if (sizePaused && !timedOut) {
				if (!queued[path]) {
					queued[path] = true;
					queue.unshift(path);
				}
				return;
			}
			cache[path] = '—';
			paintCached(path);
		}).then(function () {
			window.clearTimeout(timer);
			if (sizeAbort === ac) {
				sizeAbort = null;
				sizePath = '';
			}
			inflight -= 1;
			pump();
		});
	}

	function paintCached(path) {
		var rows = folderRows();
		var i;
		for (i = 0; i < rows.length; i++) {
			if (rowPath(rows[i]) === path && cache[path]) {
				paintRow(rows[i], cache[path]);
			}
		}
	}

	function paint() {
		if (painting) {
			return;
		}
		painting = true;
		var key = '';
		try {
			key = decodeURIComponent(String(window.location.hash || '').replace(/^#/, '')) || '/';
		} catch (e) {
			key = '/';
		}
		if (key !== folder) {
			folder = key;
			generation += 1;
			cache = {};
			queue = [];
			queued = {};
		}
		var rows = folderRows();
		var i;
		for (i = 0; i < rows.length; i++) {
			var path = rowPath(rows[i]);
			if (cache[path]) {
				paintRow(rows[i], cache[path]);
				continue;
			}
			paintRow(rows[i], '…');
			if (!queued[path]) {
				queued[path] = true;
				queue.push(path);
			}
		}
		painting = false;
		pump();
	}

	function schedule() {
		if (scheduled || painting) {
			return;
		}
		scheduled = true;
		window.requestAnimationFrame(function () {
			scheduled = false;
			paint();
		});
	}

	function start() {
		var root = document.body || document.documentElement;
		var watch = new MutationObserver(schedule);
		watch.observe(root, { childList: true, subtree: true, attributes: true, attributeFilter: ['class', 'hidden'] });
		window.addEventListener('hashchange', function () {
			if (sizeAbort) {
				sizeAbort.abort();
			}
			schedule();
		});
		document.addEventListener('kloxo-info-open', function () {
			sizePaused = true;
			if (sizeAbort) {
				sizeAbort.abort();
			}
		});
		document.addEventListener('kloxo-info-closed', function () {
			sizePaused = false;
			pump();
		});
		paint();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})();

/*
 * The items list has Owner and Permission columns. Both are read inside
 * the open File Manager root, for the rows on the current page.
 */
(function () {
	var cache = {};
	var modes = {};
	var folder = '';
	var generation = 0;
	var scheduled = false;
	var painting = false;
	var loading = false;

	function cleanPath(path) {
		path = String(path || '');
		if (!path || path.charAt(0) !== '/' || path.indexOf('..') !== -1 || path.indexOf('\\') !== -1 || path.length > 1024) {
			return '';
		}
		return path.replace(/\/+$/, '') || '/';
	}

	function currentDir() {
		var hash = '';
		try {
			hash = decodeURIComponent(String(window.location.hash || '').replace(/^#/, ''));
		} catch (e) {
			hash = '';
		}
		return cleanPath(hash || '/') || '/';
	}

	function rowPath(row) {
		var box = row.querySelector('.row-check');
		var path = box ? (box.getAttribute('data-path') || '') : '';
		if (!path) {
			var link = row.querySelector('.file-name');
			var href = link ? (link.getAttribute('href') || '') : '';
			if (href.charAt(0) === '#') {
				try {
					path = decodeURIComponent(href.slice(1));
				} catch (e) {
					path = '';
				}
			}
		}
		return cleanPath(path);
	}

	function baseName(path) {
		if (!path || path === '/') {
			return '';
		}
		var at = path.lastIndexOf('/');
		return at === -1 ? path : path.slice(at + 1);
	}

	function listRows() {
		var body = document.querySelector('.file-table tbody');
		if (!body) {
			return [];
		}
		return Array.prototype.filter.call(body.querySelectorAll('tr'), function (row) {
			return !row.classList.contains('kloxo-undo-row');
		});
	}

	function visible(row) {
		return !row.hidden && !row.classList.contains('kloxo-page-off');
	}

	function ensureHead() {
		var head = document.querySelector('.file-table thead tr');
		if (!head) {
			return;
		}
		var actions = head.querySelector('.col-actions');
		if (!head.querySelector('.col-owner')) {
			var ownerHead = document.createElement('th');
			ownerHead.className = 'col-owner';
			ownerHead.textContent = 'Owner';
			if (actions) {
				head.insertBefore(ownerHead, actions);
			} else {
				head.appendChild(ownerHead);
			}
		}
		if (!head.querySelector('.col-perm')) {
			var permHead = document.createElement('th');
			permHead.className = 'col-perm';
			permHead.textContent = 'Perms';
			var ownerCol = head.querySelector('.col-owner');
			if (ownerCol && ownerCol.nextSibling) {
				head.insertBefore(permHead, ownerCol.nextSibling);
			} else if (actions) {
				head.insertBefore(permHead, actions);
			} else {
				head.appendChild(permHead);
			}
		}
	}

	function ensureCell(row, className) {
		var cell = row.querySelector('.' + className);
		if (cell) {
			return cell;
		}
		cell = document.createElement('td');
		cell.className = className;
		cell.textContent = '…';
		var actions = row.querySelector('.col-actions');
		var meta = row.querySelector('.col-meta');
		var owner = row.querySelector('.col-owner');
		if (className === 'col-perm' && owner && owner.nextSibling) {
			row.insertBefore(cell, owner.nextSibling);
		} else if (actions) {
			row.insertBefore(cell, actions);
		} else if (meta) {
			row.insertBefore(cell, meta);
		} else {
			row.appendChild(cell);
		}
		return cell;
	}

	function paintMeta(row, owner, perm) {
		var meta = row.querySelector('.col-meta');
		var size = row.querySelector('.col-size');
		var time = row.querySelector('.col-time');
		if (!meta) {
			return;
		}
		var sizeText = size ? String(size.textContent || '').trim() : '';
		var date = time ? String(time.textContent || '').trim() : '';
		var parts = [];
		if (sizeText) {
			parts.push(sizeText);
		}
		if (owner) {
			parts.push(owner);
		}
		if (perm) {
			parts.push(perm);
		}
		if (date) {
			parts.push(date);
		}
		var next = parts.join(' · ');
		if (meta.textContent !== next) {
			meta.textContent = next;
		}
	}

	function shown(value) {
		return value && value !== '…' && value !== '—' ? value : '';
	}

	function paintOwner(row, owner, perm) {
		var cell = ensureCell(row, 'col-owner');
		if (cell.textContent !== owner) {
			cell.textContent = owner;
		}
		if (shown(owner)) {
			row.setAttribute('data-kloxo-owner', owner);
		}
		var permCell = ensureCell(row, 'col-perm');
		if (permCell.textContent !== perm) {
			permCell.textContent = perm;
		}
		if (shown(perm)) {
			row.setAttribute('data-kloxo-perm', perm);
		}
		paintMeta(row, shown(owner), shown(perm));
	}

	function request(url) {
		return fetch(url, {
			credentials: 'same-origin',
			headers: { Accept: 'application/json' }
		}).then(function (res) {
			return res.json();
		});
	}

	function load(gen) {
		if (loading) {
			return;
		}
		var dir = currentDir();
		var rows = listRows();
		var names = [];
		var seen = {};
		var back = null;
		var i;
		for (i = 0; i < rows.length; i++) {
			if (!visible(rows[i])) {
				continue;
			}
			var path = rowPath(rows[i]);
			if (!path || (cache[path] && modes[path])) {
				continue;
			}
			if (rows[i].classList.contains('is-back') || (rows[i].querySelector('.file-name') && rows[i].querySelector('.file-name').classList.contains('is-back'))) {
				back = path;
				continue;
			}
			var name = baseName(path);
			if (name && !seen[name]) {
				seen[name] = true;
				names.push(name);
			}
		}
		if (!names.length && !back) {
			return;
		}
		loading = true;
		var jobs = [];
		var startAt = 0;
		while (startAt < names.length) {
			(function (chunk) {
				var query = '/theme/lbin/file-owner.php?dir=' + encodeURIComponent(dir);
				var c;
				for (c = 0; c < chunk.length; c++) {
					query += '&name[]=' + encodeURIComponent(chunk[c]);
				}
				jobs.push(request(query).then(function (info) {
					if (gen !== generation || !info || !info.ok || !info.owners) {
						throw new Error('owner');
					}
					var list = listRows();
					var n;
					for (n = 0; n < list.length; n++) {
						var itemPath = rowPath(list[n]);
						var itemName = baseName(itemPath);
						if (itemName && info.owners[itemName]) {
							cache[itemPath] = String(info.owners[itemName]);
						} else if (itemName && chunk.indexOf(itemName) !== -1 && !cache[itemPath]) {
							cache[itemPath] = '—';
						}
						if (itemName && info.modes && info.modes[itemName]) {
							modes[itemPath] = String(info.modes[itemName]);
						} else if (itemName && chunk.indexOf(itemName) !== -1 && !modes[itemPath]) {
							modes[itemPath] = '—';
						}
						if (itemName && info.links && info.links[itemName]) {
							list[n].setAttribute('data-kloxo-link-dir', String(info.links[itemName]));
						}
					}
				}));
			})(names.slice(startAt, startAt + 80));
			startAt += 80;
		}
		if (back) {
			jobs.push(request('/theme/lbin/file-owner.php?path=' + encodeURIComponent(back)).then(function (info) {
				if (gen !== generation || !info || !info.ok) {
					return;
				}
				if (info.owner) {
					cache[back] = String(info.owner);
				}
				if (info.mode && /^[0-7]{3,4}$/.test(String(info.mode))) {
					modes[back] = String(info.mode);
				}
			}));
		}
		Promise.all(jobs).then(function () {
			loading = false;
			if (gen !== generation) {
				schedule();
				return;
			}
			paint();
		}).catch(function () {
			loading = false;
			if (gen !== generation) {
				return;
			}
			var list = listRows();
			var n;
			for (n = 0; n < list.length; n++) {
				var path = rowPath(list[n]);
				if (path && visible(list[n])) {
					if (!cache[path]) {
						cache[path] = '—';
					}
					if (!modes[path]) {
						modes[path] = '—';
					}
				}
			}
			paint();
		});
	}

	function paint() {
		if (painting) {
			return;
		}
		painting = true;
		var dir = currentDir();
		if (dir !== folder) {
			folder = dir;
			generation += 1;
			cache = {};
			modes = {};
			loading = false;
		}
		ensureHead();
		var rows = listRows();
		var i;
		for (i = 0; i < rows.length; i++) {
			var path = rowPath(rows[i]);
			var owner = path && cache[path] ? cache[path] : '…';
			var perm = path && modes[path] ? modes[path] : '…';
			paintOwner(rows[i], owner, perm);
		}
		painting = false;
		load(generation);
	}

	function schedule() {
		if (scheduled || painting) {
			return;
		}
		scheduled = true;
		window.requestAnimationFrame(function () {
			scheduled = false;
			paint();
		});
	}

	function start() {
		var root = document.body || document.documentElement;
		var watch = new MutationObserver(schedule);
		watch.observe(root, { childList: true, subtree: true, attributes: true, attributeFilter: ['class', 'hidden'] });
		window.addEventListener('hashchange', schedule);
		paint();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})();


/*
 * The folder sidebar can be dragged, so the list columns share the width
 * that is left. Name, Size, Modified, Owner and Perms can each be dragged,
 * and the chosen widths are remembered. Name takes the leftover space.
 */
(function () {
	var STORE = 'kloxo.fm.colwidths';
	var KEYS = ['name', 'size', 'time', 'owner', 'perm'];
	var CLASS = {
		name: 'col-name',
		size: 'col-size',
		time: 'col-time',
		owner: 'col-owner',
		perm: 'col-perm'
	};
	var LABEL = {
		name: 'Name column width',
		size: 'Size column width',
		time: 'Modified column width',
		owner: 'Owner column width',
		perm: 'Perms column width'
	};
	var DEFAULTS = { size: 72, time: 176, owner: 76, perm: 64 };
	var MIN = { name: 124, size: 52, time: 120, owner: 52, perm: 48 };
	var MAX = { name: 720, size: 180, time: 260, owner: 220, perm: 140 };
	var widths = readStored();
	var fitting = false;
	var drag = null;

	function narrow() {
		return Boolean(window.matchMedia && window.matchMedia('(max-width: 560px)').matches);
	}

	function readStored() {
		var out = {};
		try {
			var raw = localStorage.getItem(STORE);
			var parsed = raw ? JSON.parse(raw) : null;
			if (parsed && typeof parsed === 'object') {
				KEYS.forEach(function (key) {
					var n = parseInt(parsed[key], 10);
					if (n > 0) {
						out[key] = n;
					}
				});
			}
		} catch (e) {}
		return out;
	}

	function save() {
		try {
			localStorage.setItem(STORE, JSON.stringify(widths));
		} catch (e) {}
	}

	function clamp(key, width) {
		var n = Math.round(width);
		if (n < MIN[key]) {
			return MIN[key];
		}
		if (n > MAX[key]) {
			return MAX[key];
		}
		return n;
	}

	function headCell(key) {
		return document.querySelector('.file-table thead .' + CLASS[key]);
	}

	function preferred(key) {
		if (widths[key]) {
			return clamp(key, widths[key]);
		}
		if (key === 'name') {
			return 0;
		}
		return DEFAULTS[key];
	}

	function cellWidth(selector, fallback) {
		var cell = document.querySelector('.file-table thead ' + selector);
		if (!cell || cell.offsetWidth < 1) {
			return fallback;
		}
		return cell.offsetWidth;
	}

	function setWidthStyle(el, value) {
		if (el && el.style.width !== value) {
			el.style.width = value;
		}
	}

	function setAttr(el, name, value) {
		if (el && el.getAttribute(name) !== value) {
			el.setAttribute(name, value);
		}
	}

	function lockEdge(selector, fallback) {
		var cell = document.querySelector('.file-table thead ' + selector);
		if (!cell) {
			return fallback;
		}
		var locked = parseInt(cell.getAttribute('data-kloxo-edge') || '', 10);
		if (locked > 0) {
			setWidthStyle(cell, locked + 'px');
			return locked;
		}
		var width = cell.offsetWidth > 0 ? cell.offsetWidth : fallback;
		setAttr(cell, 'data-kloxo-edge', String(width));
		setWidthStyle(cell, width + 'px');
		return width;
	}

	function shrink(keys, chosen, overflow) {
		keys.forEach(function (key) {
			if (overflow <= 0) {
				return;
			}
			var room = chosen[key] - MIN[key];
			if (room <= 0) {
				return;
			}
			var cut = Math.min(room, overflow);
			chosen[key] -= cut;
			overflow -= cut;
		});
		return overflow;
	}

	function fit() {
		var table = document.querySelector('.file-table');
		if (!table || fitting) {
			return;
		}
		if (narrow()) {
			setWidthStyle(table, '');
			KEYS.forEach(function (key) {
				var head = headCell(key);
				if (head) {
					setWidthStyle(head, '');
				}
			});
			return;
		}
		fitting = true;
		var body = document.querySelector('.browser-body');
		var tree = document.getElementById('tree-panel');
		var treeW = tree && !tree.classList.contains('hidden') ? Math.round(tree.getBoundingClientRect().width) : 0;
		var avail = body ? Math.max(0, body.clientWidth - treeW) : table.clientWidth;
		setWidthStyle(table, avail + 'px');
		var selectW = 0;
		var actionsW = 0;
		var budget = Math.max(0, avail - selectW - actionsW);
		var keys = ['size', 'time', 'owner', 'perm'];
		var chosen = {};
		var used = 0;
		keys.forEach(function (key) {
			chosen[key] = preferred(key);
			used += chosen[key];
		});
		var nameMin = MIN.name;
		if (used + nameMin > budget) {
			shrink(keys, chosen, used + nameMin - budget);
			used = 0;
			keys.forEach(function (key) {
				used += chosen[key];
			});
		}
		chosen.name = Math.max(nameMin, budget - used);
		KEYS.forEach(function (key) {
			var head = headCell(key);
			if (!head) {
				return;
			}
			setWidthStyle(head, chosen[key] + 'px');
			var split = head.querySelector('.kloxo-col-split');
			if (split) {
				setAttr(split, 'aria-valuenow', String(chosen[key]));
				setAttr(split, 'aria-valuemin', String(MIN[key]));
				setAttr(split, 'aria-valuemax', String(MAX[key]));
			}
		});
		fitting = false;
	}

	function setWidth(key, width) {
		widths[key] = clamp(key, width);
		fit();
	}

	function reset(key) {
		delete widths[key];
		save();
		fit();
	}

	function endDrag(ev) {
		if (!drag) {
			return;
		}
		var split = drag.split;
		drag = null;
		document.documentElement.classList.remove('kloxo-col-dragging');
		if (split) {
			split.classList.remove('is-dragging');
			if (ev && split.hasPointerCapture && ev.pointerId != null && split.hasPointerCapture(ev.pointerId)) {
				split.releasePointerCapture(ev.pointerId);
			}
		}
		save();
		fit();
	}

	function bindSplit(split, key) {
		if (split.getAttribute('data-kloxo-bound') === '1') {
			return;
		}
		split.setAttribute('data-kloxo-bound', '1');
		split.addEventListener('pointerdown', function (ev) {
			if (narrow() || ev.button !== 0) {
				return;
			}
			ev.preventDefault();
			ev.stopPropagation();
			var head = headCell(key);
			var sizeHead = headCell('size');
			drag = {
				key: key,
				split: split,
				startX: ev.clientX,
				startW: head ? head.offsetWidth : preferred(key) || MIN[key],
				sizeStart: sizeHead ? sizeHead.offsetWidth : preferred('size')
			};
			split.setPointerCapture(ev.pointerId);
			split.classList.add('is-dragging');
			document.documentElement.classList.add('kloxo-col-dragging');
		});
		split.addEventListener('pointermove', function (ev) {
			if (!drag || drag.key !== key) {
				return;
			}
			var delta = ev.clientX - drag.startX;
			if (key === 'name') {
				setWidth('size', drag.sizeStart - delta);
			} else {
				setWidth(key, drag.startW + delta);
			}
		});
		split.addEventListener('pointerup', endDrag);
		split.addEventListener('pointercancel', endDrag);
		split.addEventListener('click', function (ev) {
			ev.preventDefault();
			ev.stopPropagation();
		});
		split.addEventListener('dblclick', function (ev) {
			ev.preventDefault();
			ev.stopPropagation();
			if (key === 'name') {
				reset('size');
				return;
			}
			reset(key);
		});
		split.addEventListener('keydown', function (ev) {
			var head = headCell(key === 'name' ? 'size' : key);
			var width = head ? head.offsetWidth : preferred(key === 'name' ? 'size' : key);
			if (ev.key === 'ArrowLeft') {
				width += key === 'name' ? 16 : -16;
			} else if (ev.key === 'ArrowRight') {
				width += key === 'name' ? -16 : 16;
			} else if (ev.key === 'Home') {
				ev.preventDefault();
				reset(key === 'name' ? 'size' : key);
				return;
			} else {
				return;
			}
			ev.preventDefault();
			setWidth(key === 'name' ? 'size' : key, width);
			save();
		});
	}

	function ensureSplits() {
		if (narrow()) {
			return;
		}
		KEYS.forEach(function (key) {
			var head = headCell(key);
			if (!head || head.querySelector('.kloxo-col-split')) {
				return;
			}
			var split = document.createElement('span');
			split.className = 'kloxo-col-split';
			split.setAttribute('role', 'separator');
			split.setAttribute('aria-orientation', 'vertical');
			split.setAttribute('aria-label', LABEL[key]);
			split.tabIndex = 0;
			head.appendChild(split);
			bindSplit(split, key);
		});
	}

	function sync() {
		ensureSplits();
		fit();
	}

	var syncQueued = false;
	function scheduleSync() {
		if (syncQueued || fitting || drag) {
			return;
		}
		syncQueued = true;
		window.requestAnimationFrame(function () {
			syncQueued = false;
			if (!drag) {
				sync();
			}
		});
	}

	function start() {
		var root = document.body || document.documentElement;
		var watch = new MutationObserver(function () {
			scheduleSync();
		});
		watch.observe(root, { childList: true, subtree: true });
		if (window.ResizeObserver) {
			var lastArea = '';
			var sizeWatch = new ResizeObserver(function (entries) {
				if (drag || fitting) {
					return;
				}
				var stamp = '';
				for (var i = 0; i < entries.length; i++) {
					var box = entries[i].contentRect;
					stamp += Math.round(box.width) + 'x' + Math.round(box.height) + ';';
				}
				if (stamp === lastArea) {
					return;
				}
				lastArea = stamp;
				scheduleSync();
			});
			var watched = null;
			var watchedTree = null;
			function watchSize() {
				var area = document.querySelector('.browser-body') || document.querySelector('.file-area');
				if (area && area !== watched) {
					if (watched) {
						sizeWatch.unobserve(watched);
					}
					watched = area;
					sizeWatch.observe(area);
				}
				var tree = document.getElementById('tree-panel');
				if (tree && tree !== watchedTree) {
					if (watchedTree) {
						sizeWatch.unobserve(watchedTree);
					}
					watchedTree = tree;
					sizeWatch.observe(tree);
				}
			}
			watchSize();
			var areaWatch = new MutationObserver(watchSize);
			areaWatch.observe(root, { childList: true, subtree: true });
		}
		window.addEventListener('resize', function () {
			scheduleSync();
		});
		sync();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})();

/*
 * The Modified column shows the date and the time to the minute.
 * The full stamp, with seconds, stays on the cell title.
 */
(function () {
	var painting = false;

	function shortStamp(value) {
		var raw = String(value || '').trim();
		var hit = raw.match(/^(\d{4}[\/-]\d{1,2}[\/-]\d{1,2}[ T]\d{1,2}:\d{2}):\d{2}$/);
		return hit ? hit[1].replace('T', ' ') : raw;
	}

	function paintCell(cell) {
		var shown = String(cell.textContent || '').trim();
		if (!shown) {
			return;
		}
		var full = cell.getAttribute('data-kloxo-time') || '';
		if (/^\d{4}[\/-]\d{1,2}[\/-]\d{1,2}/.test(shown) && shown !== shortStamp(shown)) {
			full = shown;
			cell.setAttribute('data-kloxo-time', full);
		} else if (!full) {
			full = shown;
		}
		var short = shortStamp(full);
		if (cell.textContent !== short) {
			cell.textContent = short;
		}
		if (full && cell.getAttribute('title') !== full) {
			cell.setAttribute('title', full);
		}
		var row = cell.parentNode;
		var meta = row && row.querySelector ? row.querySelector('.col-meta') : null;
		if (meta && full && short !== full && meta.textContent.indexOf(full) !== -1) {
			meta.textContent = meta.textContent.split(full).join(short);
		}
	}

	function paintAll() {
		if (painting) {
			return;
		}
		painting = true;
		var cells = document.querySelectorAll('.file-table td.col-time');
		var i;
		for (i = 0; i < cells.length; i++) {
			paintCell(cells[i]);
		}
		painting = false;
	}

	function start() {
		var observer = new MutationObserver(paintAll);
		observer.observe(document.documentElement, { childList: true, subtree: true, characterData: true });
		paintAll();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})();

/*
 * The File Manager list sits in a frame. A click on the panel around that
 * frame closes the open Actions menu, the same way a click inside the list does.
 */
(function () {
	if (window.parent === window) {
		return;
	}

	function closeMenu() {
		if (!document.querySelector('.row-menu')) {
			return;
		}
		document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
	}

	try {
		window.parent.document.addEventListener('pointerdown', closeMenu, true);
	} catch (e) {
		return;
	}
})();

/*
 * Right-click on a file or folder row opens the Actions menu.
 * A click anywhere hides that menu. The click that hides it does not
 * open the details panel.
 */
(function () {
	function hideMenu() {
		if (!document.querySelector('.row-menu')) {
			return;
		}
		document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
	}

	document.addEventListener('contextmenu', function (ev) {
		var target = ev.target && ev.target.closest ? ev.target : null;
		if (!target) {
			return;
		}
		var row = target.closest('.file-table tbody tr');
		if (!row || row.classList.contains('is-back') || row.classList.contains('kloxo-undo-row') || row.hidden) {
			return;
		}
		ev.preventDefault();
		window.setTimeout(function () {
			if (document.querySelector('.row-menu')) {
				return;
			}
			var btn = row.querySelector('.row-menu-button, .col-actions button');
			if (btn) {
				btn.click();
			}
		}, 0);
	}, true);

	document.addEventListener('click', function (ev) {
		if (ev.button !== 0 || !document.querySelector('.row-menu')) {
			return;
		}
		var target = ev.target && ev.target.closest ? ev.target : null;
		if (target && target.closest('.row-menu, .row-menu-button, .col-actions')) {
			return;
		}
		ev.preventDefault();
		ev.stopPropagation();
		hideMenu();
	}, true);
})();

/*
 * View opens the file or folder details for the selected row.
 * A double-click opens a folder. A double-click on a file does not download it.
 * Open in that panel does the same. The Actions button and .. keep their own clicks.
 */
(function () {
	var gen = 0;

	function cleanPath(path) {
		path = String(path || '');
		if (!path || path.charAt(0) !== '/' || path.indexOf('..') !== -1 || path.indexOf('\\') !== -1 || path.length > 1024) {
			return '';
		}
		return path.replace(/\/+$/, '') || '/';
	}

	function rowPath(row) {
		var box = row.querySelector('.row-check');
		var path = box ? (box.getAttribute('data-path') || '') : '';
		if (!path) {
			var link = row.querySelector('.file-name');
			var href = link ? (link.getAttribute('href') || '') : '';
			if (href.charAt(0) === '#') {
				try {
					path = decodeURIComponent(href.slice(1));
				} catch (e) {
					path = '';
				}
			}
		}
		return cleanPath(path);
	}

	function cellText(row, sel) {
		var cell = row.querySelector(sel);
		return cell ? String(cell.textContent || '').replace(/\s+/g, ' ').trim() : '';
	}

	function isImageName(name) {
		var dot = String(name || '').lastIndexOf('.');
		if (dot < 1) {
			return false;
		}
		var ext = name.slice(dot + 1).toLowerCase();
		return ext === 'png' || ext === 'jpg' || ext === 'jpeg' || ext === 'gif' || ext === 'webp' || ext === 'bmp' || ext === 'avif' || ext === 'svg' || ext === 'ico' || ext === 'icns' || ext === 'heic' || ext === 'heif' || ext === 'tif' || ext === 'tiff';
	}

	function kindOf(row, name) {
		var link = row.querySelector('.file-name');
		if (link && link.classList.contains('is-dir')) {
			return 'Folder';
		}
		if (isImageName(name)) {
			return 'Image';
		}
		var dot = name.lastIndexOf('.');
		if (dot > 0 && dot < name.length - 1) {
			return name.slice(dot + 1).toUpperCase() + ' file';
		}
		return 'File';
	}

	function linkKind(targetType) {
		if (targetType === 'dir') {
			return 'Link to folder';
		}
		if (targetType === 'file') {
			return 'Link to file';
		}
		if (targetType === 'missing') {
			return 'Broken link';
		}
		if (targetType === 'outside') {
			return 'Link outside this folder';
		}
		return 'Link';
	}

	function formatBytes(bytes) {
		bytes = Number(bytes);
		if (!isFinite(bytes) || bytes < 0) {
			return '';
		}
		if (bytes === 0) {
			return '0 B';
		}
		var units = ['B', 'KB', 'MB', 'GB', 'TB'];
		var exp = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), units.length - 1);
		var value = bytes / Math.pow(1024, exp);
		var digits = exp === 0 || value >= 100 ? 0 : 1;
		return value.toFixed(digits) + ' ' + units[exp];
	}

	function symbolic(mode) {
		mode = String(mode || '');
		if (!/^[0-7]{3,4}$/.test(mode)) {
			return '';
		}
		var bits = mode.slice(-3);
		var out = '';
		var i;
		for (i = 0; i < 3; i++) {
			var n = parseInt(bits.charAt(i), 10);
			out += (n & 4 ? 'r' : '-') + (n & 2 ? 'w' : '-') + (n & 1 ? 'x' : '-');
		}
		return out;
	}

	var infoAbort = null;
	var infoTimer = 0;
	var infoRow = null;

	function cancelPendingInfo() {
		if (infoTimer) {
			window.clearTimeout(infoTimer);
			infoTimer = 0;
		}
		infoRow = null;
	}

	function closeInfo() {
		cancelPendingInfo();
		var root = document.getElementById('kloxo-info');
		if (root && root.parentNode) {
			root.parentNode.removeChild(root);
		}
		document.removeEventListener('keydown', onInfoKey, true);
		document.documentElement.removeAttribute('data-kloxo-info');
		if (infoAbort) {
			infoAbort.abort();
			infoAbort = null;
		}
		document.dispatchEvent(new Event('kloxo-info-closed'));
	}

	function onInfoKey(ev) {
		if (ev.key === 'Escape') {
			ev.preventDefault();
			closeInfo();
		}
	}

	function fact(list, label, value) {
		var row = document.createElement('div');
		row.className = 'kloxo-info-row';
		var key = document.createElement('dt');
		key.textContent = label;
		var val = document.createElement('dd');
		val.textContent = value || '—';
		row.appendChild(key);
		row.appendChild(val);
		list.appendChild(row);
		return val;
	}

	function openInfo(row) {
		var nameEl = row.querySelector('.file-name span:last-child');
		var name = nameEl ? String(nameEl.textContent || '').replace(/\s+/g, ' ').trim() : '';
		var path = rowPath(row);
		if (!name || !path) {
			return;
		}
		closeInfo();
		var mine = ++gen;
		var root = document.createElement('div');
		root.id = 'kloxo-info';
		root.className = 'kloxo-info';
		root.setAttribute('role', 'dialog');
		root.setAttribute('aria-modal', 'true');
		root.setAttribute('aria-labelledby', 'kloxo-info-title');
		var back = document.createElement('button');
		back.type = 'button';
		back.className = 'kloxo-info-back';
		back.setAttribute('aria-label', 'Close');
		back.addEventListener('click', closeInfo);
		var panel = document.createElement('aside');
		panel.className = 'kloxo-info-panel';
		var head = document.createElement('header');
		head.className = 'kloxo-info-head';
		var kind = document.createElement('p');
		kind.className = 'kloxo-info-kind';
		kind.textContent = kindOf(row, name);
		var title = document.createElement('h2');
		title.id = 'kloxo-info-title';
		title.textContent = name;
		var close = document.createElement('button');
		close.type = 'button';
		close.className = 'kloxo-info-x';
		close.setAttribute('aria-label', 'Close');
		close.textContent = '\u00d7';
		close.addEventListener('click', closeInfo);
		head.appendChild(kind);
		head.appendChild(title);
		head.appendChild(close);
		var list = document.createElement('dl');
		list.className = 'kloxo-info-list';
		var time = row.querySelector('.col-time');
		var modified = time && time.getAttribute('title') ? time.getAttribute('title') : cellText(row, '.col-time');
		var owner = row.getAttribute('data-kloxo-owner') || cellText(row, '.col-owner');
		var perm = row.getAttribute('data-kloxo-perm') || cellText(row, '.col-perm');
		fact(list, 'Name', name);
		var typeVal = fact(list, 'Type', kind.textContent);
		fact(list, 'Path', path);
		var targetVal = fact(list, 'Target', '');
		targetVal.parentNode.hidden = true;
		var sizeVal = fact(list, 'Size', cellText(row, '.col-size'));
		fact(list, 'Modified', modified);
		var ownerVal = fact(list, 'Owner', owner);
		var groupVal = fact(list, 'Group', '\u2026');
		var permVal = fact(list, 'Permissions', perm && symbolic(perm) ? (perm + '  ' + symbolic(perm)) : perm);
		function setKind(text) {
			kind.textContent = text;
			typeVal.textContent = text;
		}
		var ticks = 0;
		var follow = window.setInterval(function () {
			ticks += 1;
			if (mine !== gen || !document.getElementById('kloxo-info') || ticks > 20) {
				window.clearInterval(follow);
				return;
			}
			var sizeNow = cellText(row, '.col-size');
			if (sizeNow && sizeNow !== '\u2026') {
				sizeVal.textContent = sizeNow;
			}
			var ownerNow = row.getAttribute('data-kloxo-owner') || cellText(row, '.col-owner');
			if (ownerNow && ownerNow !== '\u2026' && ownerVal.textContent.indexOf('(') === -1) {
				ownerVal.textContent = ownerNow;
			}
			var permNow = row.getAttribute('data-kloxo-perm') || cellText(row, '.col-perm');
			if (permNow && permNow !== '\u2026' && permVal.textContent.indexOf(' ') === -1) {
				permVal.textContent = symbolic(permNow) ? (permNow + '  ' + symbolic(permNow)) : permNow;
			}
		}, 400);
		var open = document.createElement('button');
		open.type = 'button';
		open.className = 'kloxo-info-open';
		open.textContent = 'Open';
		open.addEventListener('click', function () {
			openItem(row);
		});
		panel.appendChild(head);
		panel.appendChild(list);
		panel.appendChild(open);
		root.appendChild(back);
		root.appendChild(panel);
		document.body.appendChild(root);
		document.documentElement.setAttribute('data-kloxo-info', '1');
		document.dispatchEvent(new Event('kloxo-info-open'));
		document.addEventListener('keydown', onInfoKey, true);
		close.focus();
		infoAbort = typeof AbortController === 'function' ? new AbortController() : null;
		var opts = {
			credentials: 'same-origin',
			headers: { Accept: 'application/json' }
		};
		if (infoAbort) {
			opts.signal = infoAbort.signal;
		}
		fetch('/theme/lbin/file-owner.php?path=' + encodeURIComponent(path), opts).then(function (res) {
			return res.json();
		}).then(function (info) {
			if (mine !== gen || !info || !info.ok) {
				if (mine === gen && groupVal.textContent === '\u2026') {
					groupVal.textContent = '\u2014';
				}
				return;
			}
			if (info.type === 'dir') {
				setKind('Folder');
			} else if (info.type === 'link') {
				setKind(linkKind(info.target_type));
				if (info.target) {
					targetVal.textContent = String(info.target);
					targetVal.parentNode.hidden = false;
				}
				if (info.target_type === 'dir') {
					var dir = resolveTarget(path, info.target);
					if (dir) {
						row.setAttribute('data-kloxo-link-dir', dir);
					}
				}
			} else if (info.type === 'file') {
				setKind(kindOf(row, name));
			}
			if (typeof info.size !== 'undefined' && (info.type === 'file' || info.type === 'link')) {
				var sized = formatBytes(info.size);
				if (sized) {
					sizeVal.textContent = sized;
				}
			}
			if (info.owner) {
				ownerVal.textContent = String(info.owner) + (info.uid != null ? ' (' + String(info.uid) + ')' : '');
			}
			if (info.group) {
				groupVal.textContent = String(info.group) + (info.gid != null ? ' (' + String(info.gid) + ')' : '');
			} else if (groupVal.textContent === '\u2026') {
				groupVal.textContent = '\u2014';
			}
			if (info.mode) {
				var mode = String(info.mode);
				var sym = symbolic(mode);
				permVal.textContent = sym ? (mode + '  ' + sym) : mode;
			}
		}).catch(function () {
			if (mine === gen && groupVal.textContent === '\u2026') {
				groupVal.textContent = '\u2014';
			}
		});
	}

	function resolveTarget(path, target) {
		target = String(target || '');
		if (!target || target.indexOf('\0') !== -1 || target.length > 1024) {
			return '';
		}
		var parts = target.charAt(0) === '/' ? [] : String(path || '').split('/');
		if (parts.length) {
			parts.pop();
		}
		target.split('/').forEach(function (part) {
			if (!part || part === '.') {
				return;
			}
			if (part === '..') {
				parts.pop();
				return;
			}
			parts.push(part);
		});
		return cleanPath('/' + parts.filter(Boolean).join('/'));
	}

	function openItem(row) {
		var link = row.querySelector('.file-name');
		if (!link) {
			return;
		}
		var path = rowPath(row);
		var known = row.getAttribute('data-kloxo-link-dir') || '';
		closeInfo();
		if (link.classList.contains('is-dir')) {
			var href = link.getAttribute('href') || '';
			if (href.charAt(0) === '#') {
				window.location.hash = href;
			}
			return;
		}
		if (known) {
			window.location.hash = '#' + known;
			return;
		}
		fetch('/theme/lbin/file-owner.php?path=' + encodeURIComponent(path), {
			credentials: 'same-origin',
			headers: { Accept: 'application/json' }
		}).then(function (res) {
			return res.json();
		}).then(function (info) {
			var dir = '';
			if (info && info.ok && info.type === 'link' && info.target_type === 'dir') {
				dir = resolveTarget(path, info.target);
			}
			if (dir) {
				row.setAttribute('data-kloxo-link-dir', dir);
				window.location.hash = '#' + dir;
			}
		}).catch(function () {});
	}

	document.addEventListener('kloxo-fm-view', function (ev) {
		cancelPendingInfo();
		var path = ev.detail && ev.detail.path ? String(ev.detail.path) : '';
		var row = null;
		if (path) {
			var boxes = document.querySelectorAll('.file-table .row-check');
			var i;
			for (i = 0; i < boxes.length; i++) {
				if ((boxes[i].getAttribute('data-path') || '') === path) {
					row = boxes[i].closest('tr');
					break;
				}
			}
		}
		if (!row) {
			var on = document.querySelectorAll('.file-table tbody tr.kloxo-row-on');
			if (on.length === 1) {
				row = on[0];
			}
		}
		if (row && row.classList.contains('kloxo-row-on')) {
			openInfo(row);
		}
	});

	document.addEventListener('dblclick', function (ev) {
		cancelPendingInfo();
		if (ev.button !== 0) {
			return;
		}
		var target = ev.target && ev.target.closest ? ev.target : null;
		if (!target) {
			return;
		}
		var row = target.closest('.file-table tbody tr');
		if (!row || row.classList.contains('is-back') || row.classList.contains('kloxo-undo-row') || row.hidden) {
			return;
		}
		if (target.closest('.row-check, .col-select, .col-actions, .row-menu, button, input')) {
			return;
		}
		ev.preventDefault();
		ev.stopPropagation();
		openItem(row);
	}, true);

	window.addEventListener('hashchange', function () {
		if (document.getElementById('kloxo-info')) {
			closeInfo();
		}
	});

	try {
		if (window.parent !== window) {
			window.parent.document.addEventListener('pointerdown', function () {
				if (document.getElementById('kloxo-info')) {
					closeInfo();
				}
			}, true);
		}
	} catch (e) {}
})();

/*
 * A click selects the row. Holding the button and moving across rows selects
 * that range. Shift-click selects every row between the first selected row
 * and the clicked row. The first column has no checkbox. Toolbar actions
 * follow the selection. View opens the details panel for one selected row.
 */
(function () {
	var drag = null;
	var dragged = false;
	var painting = false;
	var selectAnchor = null;
	var textExt = ['.txt', '.css', '.js', '.ts', '.html', '.htm', '.json', '.md', '.php', '.xml', '.yml', '.yaml', '.conf', '.ini', '.cfg', '.sh', '.bash', '.py', '.pl', '.cgi', '.sql', '.log', '.csv', '.env', '.htaccess', '.cnf', '.service'];
	var imageExt = ['.png', '.jpg', '.jpeg', '.gif', '.webp', '.bmp', '.avif', '.svg', '.ico', '.heic', '.tif', '.tiff'];

	function itemRows() {
		var body = document.querySelector('.file-table tbody');
		if (!body) {
			return [];
		}
		return Array.prototype.filter.call(body.querySelectorAll('tr'), function (row) {
			return !row.classList.contains('is-back') && !row.classList.contains('kloxo-undo-row') && !row.hidden && !row.classList.contains('kloxo-page-off');
		});
	}

	function rowBox(row) {
		return row ? row.querySelector('.row-check') : null;
	}

	function rowPath(row) {
		var box = rowBox(row);
		return box ? (box.getAttribute('data-path') || '') : '';
	}

	function setBox(box, on) {
		if (!box || box.disabled || box.checked === !!on) {
			return;
		}
		box.checked = !!on;
		box.dispatchEvent(new Event('input', { bubbles: true }));
		box.dispatchEvent(new Event('change', { bubbles: true }));
	}

	function paintRows() {
		var rows = document.querySelectorAll('.file-table tbody tr');
		var i;
		for (i = 0; i < rows.length; i++) {
			var box = rowBox(rows[i]);
			rows[i].classList.toggle('kloxo-row-on', !!(box && box.checked));
		}
	}

	function selectedRows() {
		return itemRows().filter(function (row) {
			var box = rowBox(row);
			return !!(box && box.checked);
		});
	}

	function selectOnly(row) {
		itemRows().forEach(function (item) {
			setBox(rowBox(item), item === row);
		});
		selectAnchor = row;
		paintRows();
		syncActions();
	}

	function rangeAnchor(row) {
		var rows = itemRows();
		if (selectAnchor && rows.indexOf(selectAnchor) >= 0) {
			return selectAnchor;
		}
		var picked = selectedRows();
		if (picked.length) {
			return picked[0];
		}
		return row;
	}

	function selectRange(from, to) {
		var rows = itemRows();
		var a = rows.indexOf(from);
		var b = rows.indexOf(to);
		if (a < 0 || b < 0) {
			return;
		}
		var start = Math.min(a, b);
		var end = Math.max(a, b);
		rows.forEach(function (row, i) {
			setBox(rowBox(row), i >= start && i <= end);
		});
		paintRows();
		syncActions();
	}

	function clearRows() {
		itemRows().forEach(function (row) {
			setBox(rowBox(row), false);
		});
		paintRows();
		syncActions();
	}

	function fileName(row) {
		var name = row.querySelector('.file-name span:last-child');
		return name ? String(name.textContent || '').replace(/\s+/g, ' ').trim() : '';
	}

	function isDir(row) {
		var link = row.querySelector('.file-name');
		return !!(link && link.classList.contains('is-dir'));
	}

	function extOf(name) {
		var dot = String(name || '').lastIndexOf('.');
		return dot < 0 ? '' : name.slice(dot).toLowerCase();
	}

	function isTextRow(row) {
		if (!row || isDir(row)) {
			return false;
		}
		var ext = extOf(fileName(row));
		return ext !== '' && imageExt.indexOf(ext) === -1 && textExt.indexOf(ext) !== -1;
	}

	function isZipRow(row) {
		var ext = extOf(fileName(row));
		return ext === '.zip';
	}

	function clickNative(id) {
		window.setTimeout(function () {
			var btn = document.getElementById(id);
			if (btn) {
				btn.click();
			}
		}, 0);
	}

	function run(action) {
		var rows = selectedRows();
		if (!rows.length) {
			return;
		}
		if (action === 'view') {
			if (rows.length === 1) {
				document.dispatchEvent(new CustomEvent('kloxo-fm-view', { detail: { path: rowPath(rows[0]) } }));
			}
			return;
		}
		if (rows.length !== 1 && (action === 'rename' || action === 'permissions' || action === 'ownership' || action === 'edit')) {
			return;
		}
		if (action === 'rename' || action === 'permissions' || action === 'ownership' || action === 'edit' || (action === 'download' && rows.length === 1)) {
			document.dispatchEvent(new CustomEvent('kloxo-fm-run', { detail: { action: action, path: rowPath(rows[0]) } }));
			return;
		}
		if (action === 'copy') {
			clickNative('btn-batch-copy');
		} else if (action === 'move') {
			clickNative('btn-batch-move');
		} else if (action === 'delete') {
			clickNative('btn-batch-delete');
		} else if (action === 'zip') {
			clickNative('btn-zip');
		} else if (action === 'unzip') {
			clickNative('btn-unzip');
		} else if (action === 'download') {
			clickNative('btn-batch-download');
		}
	}

	function actionButton(action, label) {
		var btn = document.createElement('button');
		btn.type = 'button';
		btn.className = 'button';
		btn.id = 'btn-kloxo-' + action;
		btn.setAttribute('data-kloxo-tip', label);
		btn.setAttribute('aria-label', label);
		btn.disabled = true;
		btn.addEventListener('click', function (ev) {
			ev.preventDefault();
			ev.stopPropagation();
			if (!btn.disabled) {
				run(action);
			}
		});
		return btn;
	}

	function ensureActions() {
		var host = document.querySelector('.pathbar-actions');
		if (!host || document.getElementById('kloxo-item-actions')) {
			return;
		}
		var wrap = document.createElement('div');
		wrap.id = 'kloxo-item-actions';
		wrap.className = 'selection-actions';
		[
			['view', 'View'],
			['edit', 'Edit'],
			['rename', 'Rename'],
			['download', 'Download'],
			['copy', 'Copy'],
			['move', 'Move'],
			['zip', 'Zip'],
			['unzip', 'Unzip'],
			['permissions', 'Permissions'],
			['ownership', 'Ownership'],
			['delete', 'Delete']
		].forEach(function (pair) {
			wrap.appendChild(actionButton(pair[0], pair[1]));
		});
		host.appendChild(wrap);
	}

	function setOff(action, off) {
		var btn = document.getElementById('btn-kloxo-' + action);
		if (btn) {
			btn.disabled = !!off;
		}
	}

	function createItem(kind) {
		var native = document.getElementById('btn-new');
		if (!native || native.disabled || native.dataset.allowed === 'false') {
			return;
		}
		native.click();
		var tries = 0;
		(function wait() {
			var item = document.querySelector('.row-menu [data-action="' + kind + '"]');
			if (item) {
				item.click();
				return;
			}
			tries += 1;
			if (tries < 20) {
				window.setTimeout(wait, 20);
			}
		})();
	}

	function ensureCreateButtons() {
		var native = document.getElementById('btn-new');
		if (!native || !native.parentNode) {
			return;
		}
		native.classList.add('kloxo-new-native');
		native.setAttribute('aria-hidden', 'true');
		native.tabIndex = -1;
		if (document.getElementById('btn-kloxo-newfolder')) {
			return;
		}
		function make(id, label, kind) {
			var btn = document.createElement('button');
			btn.type = 'button';
			btn.className = 'button';
			btn.id = id;
			btn.setAttribute('data-kloxo-tip', label);
			btn.setAttribute('aria-label', label);
			btn.addEventListener('click', function (ev) {
				ev.preventDefault();
				ev.stopPropagation();
				createItem(kind);
			});
			return btn;
		}
		native.parentNode.insertBefore(make('btn-kloxo-newfolder', 'New folder', 'folder'), native);
		native.parentNode.insertBefore(make('btn-kloxo-newfile', 'New file', 'file'), native);
	}

	function keepBrowseActions() {
		ensureCreateButtons();
		['btn-upload', 'btn-tree', 'btn-refresh', 'btn-kloxo-newfolder', 'btn-kloxo-newfile'].forEach(function (id) {
			var btn = document.getElementById(id);
			if (!btn) {
				return;
			}
			if (btn.classList.contains('hidden')) {
				btn.classList.remove('hidden');
			}
			if (btn.hidden) {
				btn.hidden = false;
			}
			var native = document.getElementById('btn-new');
			var off = id.indexOf('btn-kloxo-new') === 0
				? !native || native.disabled || native.dataset.allowed === 'false'
				: btn.dataset.allowed === 'false';
			if (btn.disabled !== off) {
				btn.disabled = off;
			}
		});
	}

	function syncActions() {
		ensureActions();
		keepBrowseActions();
		var rows = selectedRows();
		var one = rows.length === 1 ? rows[0] : null;
		var many = rows.length > 0;
		setOff('view', !one);
		setOff('edit', !(one && isTextRow(one)));
		setOff('rename', !one);
		setOff('download', !many);
		setOff('copy', !many);
		setOff('move', !many);
		setOff('zip', !many);
		setOff('unzip', !(one && isZipRow(one)));
		setOff('permissions', !one);
		setOff('ownership', !one);
		setOff('delete', !many);
		paintRows();
	}

	function rowFromEvent(ev) {
		var target = ev.target && ev.target.closest ? ev.target : null;
		if (!target) {
			return null;
		}
		var row = target.closest('.file-table tbody tr');
		if (!row || row.classList.contains('is-back') || row.classList.contains('kloxo-undo-row') || row.hidden || row.classList.contains('kloxo-page-off')) {
			return null;
		}
		if (target.closest('.row-menu, button, input, .col-actions')) {
			return null;
		}
		return row;
	}

	document.addEventListener('mousedown', function (ev) {
		if (ev.button !== 0 || ev.metaKey || ev.ctrlKey || ev.altKey) {
			return;
		}
		var row = rowFromEvent(ev);
		if (!row) {
			drag = null;
			return;
		}
		if (ev.shiftKey) {
			ev.preventDefault();
			return;
		}
		dragged = false;
		drag = { anchor: row, last: row };
		ev.preventDefault();
	}, true);

	document.addEventListener('mousemove', function (ev) {
		if (!drag || !(ev.buttons & 1)) {
			return;
		}
		var node = document.elementFromPoint(ev.clientX, ev.clientY);
		var row = node && node.closest ? node.closest('.file-table tbody tr') : null;
		if (!row || row === drag.last || row.classList.contains('is-back') || row.classList.contains('kloxo-undo-row') || row.hidden || row.classList.contains('kloxo-page-off')) {
			return;
		}
		dragged = true;
		drag.last = row;
		selectRange(drag.anchor, row);
		selectAnchor = drag.anchor;
	}, true);

	document.addEventListener('mouseup', function () {
		drag = null;
	}, true);

	document.addEventListener('click', function (ev) {
		if (ev.button !== 0) {
			return;
		}
		var target = ev.target && ev.target.closest ? ev.target : null;
		if (!target) {
			return;
		}
		if (dragged) {
			dragged = false;
			ev.preventDefault();
			ev.stopPropagation();
			return;
		}
		var row = rowFromEvent(ev);
		if (!row) {
			if (target.closest('.file-table, .file-area') && !target.closest('.row-menu, button, input, a, .kloxo-fg-pager')) {
				clearRows();
			}
			return;
		}
		if (target.closest('a') && !target.closest('.file-name')) {
			return;
		}
		ev.preventDefault();
		ev.stopPropagation();
		if (ev.shiftKey) {
			selectRange(rangeAnchor(row), row);
			return;
		}
		if (ev.metaKey || ev.ctrlKey) {
			var box = rowBox(row);
			setBox(box, !(box && box.checked));
			selectAnchor = row;
			paintRows();
			syncActions();
			return;
		}
		selectOnly(row);
	}, true);

	document.addEventListener('contextmenu', function (ev) {
		var row = rowFromEvent(ev);
		if (!row) {
			return;
		}
		var box = rowBox(row);
		if (!(box && box.checked)) {
			selectOnly(row);
		}
	}, true);

	document.addEventListener('change', function (ev) {
		if (ev.target && ev.target.classList && ev.target.classList.contains('row-check')) {
			window.setTimeout(syncActions, 0);
		}
	});

	function watch() {
		if (painting) {
			return;
		}
		painting = true;
		ensureActions();
		syncActions();
		painting = false;
	}

	var observer = new MutationObserver(watch);
	observer.observe(document.documentElement, { childList: true, subtree: true, attributes: true, attributeFilter: ['class', 'hidden', 'data-allowed'] });
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', watch);
	} else {
		watch();
	}
})();

