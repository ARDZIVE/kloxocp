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
 * Undo the last File Manager change. Delete keeps the items in a hidden
 * folder so Undo can put them back.
 */
(function () {
	var STORE = 'kloxo.fm.undo';
	var UNDO_DIR = '/.kloxo-undo';
	var nativeFetch = window.fetch.bind(window);
	var busy = false;
	var stack = loadStack();

	function loadStack() {
		try {
			var raw = sessionStorage.getItem(STORE);
			var parsed = raw ? JSON.parse(raw) : [];
			return Array.isArray(parsed) ? parsed.slice(-20) : [];
		} catch (e) {
			return [];
		}
	}

	function saveStack() {
		try {
			sessionStorage.setItem(STORE, JSON.stringify(stack.slice(-20)));
		} catch (e) {}
		syncButton();
	}

	function safePath(path) {
		return typeof path === 'string' && path.charAt(0) === '/' && path.indexOf('..') === -1 && path.indexOf('\\') === -1 && path.indexOf('\0') === -1;
	}

	function baseName(path) {
		var parts = String(path || '').split('/');
		return parts[parts.length - 1] || '';
	}

	function parentOf(path) {
		var at = String(path || '').lastIndexOf('/');
		return at <= 0 ? '/' : path.slice(0, at);
	}

	function joinPath(parent, name) {
		return (parent === '/' ? '' : parent) + '/' + name;
	}

	function csrf() {
		var parts = document.cookie.split(';');
		for (var i = 0; i < parts.length; i++) {
			var bit = parts[i].trim();
			if (bit.indexOf('filegator_csrf=') === 0) {
				return decodeURIComponent(bit.slice('filegator_csrf='.length));
			}
		}
		return '';
	}

	function apiUrl(path) {
		return document.baseURI.replace(/\/$/, '') + path;
	}

	function readJson(res) {
		return res.text().then(function (text) {
			var payload = null;
			if (text) {
				try { payload = JSON.parse(text); } catch (e) { payload = null; }
			}
			if (!res.ok) {
				var msg = payload && payload.error && payload.error.message ? payload.error.message : 'Request failed';
				throw new Error(msg);
			}
			return payload ? payload.data : null;
		});
	}

	function apiPost(path, body) {
		var headers = { Accept: 'application/json', 'Content-Type': 'application/json' };
		var token = csrf();
		if (token) {
			headers['X-CSRF-Token'] = token;
		}
		return nativeFetch(apiUrl(path), {
			method: 'POST',
			credentials: 'same-origin',
			headers: headers,
			body: JSON.stringify(body)
		}).then(readJson);
	}

	function apiGet(path) {
		return nativeFetch(apiUrl(path), {
			method: 'GET',
			credentials: 'same-origin',
			headers: { Accept: 'application/json' }
		}).then(readJson);
	}

	function okResponse() {
		return new Response(JSON.stringify({ data: true }), {
			status: 200,
			headers: { 'Content-Type': 'application/json' }
		});
	}

	function failResponse(err) {
		return new Response(JSON.stringify({ error: { message: String(err && err.message ? err.message : err), code: 'undo' } }), {
			status: 500,
			headers: { 'Content-Type': 'application/json' }
		});
	}

	function requestUrl(input) {
		if (typeof input === 'string') {
			return input;
		}
		if (input && typeof input.url === 'string') {
			return input.url;
		}
		return '';
	}

	function requestBody(init) {
		if (!init || typeof init.body !== 'string') {
			return null;
		}
		try {
			return JSON.parse(init.body);
		} catch (e) {
			return null;
		}
	}

	function isApi(url, suffix) {
		return url.indexOf(suffix) !== -1;
	}

	var toastTimer = null;

	function note(text) {
		var toast = document.getElementById('file-toast');
		if (!toast) {
			return;
		}
		toast.textContent = text;
		toast.classList.add('is-info');
		toast.classList.remove('hidden');
		clearTimeout(toastTimer);
		toastTimer = setTimeout(function () {
			toast.classList.add('hidden');
		}, 4000);
	}

	function refreshList() {
		var btn = document.getElementById('btn-refresh');
		if (btn) {
			btn.click();
		}
	}

	function mkdirOnce(parent, name) {
		return apiPost('/api/files/mkdir', { parent: parent, name: name, on_collision: 'refuse' }).catch(function (err) {
			var msg = String(err && err.message ? err.message : err);
			if (msg.indexOf('already exists') !== -1) {
				return null;
			}
			throw err;
		});
	}

	function ensureUndoRoot() {
		return mkdirOnce('/', '.kloxo-undo');
	}

	function stashDelete(paths) {
		var kept = [];
		var token = String(Date.now());
		return ensureUndoRoot().then(function () {
			var chain = Promise.resolve();
			paths.forEach(function (path, index) {
				chain = chain.then(function () {
					if (!safePath(path) || path === UNDO_DIR || path.indexOf(UNDO_DIR + '/') === 0) {
						throw new Error('That item cannot be deleted.');
					}
					var hold = token + '-' + index;
					return mkdirOnce(UNDO_DIR, hold).then(function () {
						return apiPost('/api/files/move', {
							paths: [path],
							target: UNDO_DIR + '/' + hold,
							on_collision: 'upcount'
						});
					}).then(function () {
						kept.push({ from: path, stash: UNDO_DIR + '/' + hold + '/' + baseName(path) });
					});
				});
			});
			return chain;
		}).then(function () {
			stack.push({ kind: 'delete', items: kept });
			saveStack();
		}).catch(function (err) {
			var restore = Promise.resolve();
			kept.forEach(function (item) {
				restore = restore.then(function () {
					return apiPost('/api/files/move', {
						paths: [item.stash],
						target: parentOf(item.from),
						on_collision: 'upcount'
					}).catch(function () { return null; });
				});
			});
			return restore.then(function () { throw err; });
		});
	}

	function namesIn(listing) {
		var files = listing && (listing.entries || listing.files) ? (listing.entries || listing.files) : listing;
		var names = {};
		if (!Array.isArray(files)) {
			return names;
		}
		files.forEach(function (entry) {
			if (entry && entry.name) {
				names[entry.name] = true;
			}
		});
		return names;
	}

	function recordCopy(body) {
		var target = body && body.target;
		var paths = body && Array.isArray(body.paths) ? body.paths : [];
		if (!safePath(target) || !paths.length) {
			return Promise.resolve();
		}
		return apiGet('/api/files?path=' + encodeURIComponent(target)).then(function (listing) {
			var before = namesIn(listing);
			return { target: target, paths: paths, before: before };
		});
	}

	function finishCopy(info) {
		if (!info) {
			return Promise.resolve();
		}
		return apiGet('/api/files?path=' + encodeURIComponent(info.target)).then(function (listing) {
			var after = namesIn(listing);
			var created = [];
			Object.keys(after).forEach(function (name) {
				if (!info.before[name] && name !== '.kloxo-undo') {
					created.push(joinPath(info.target, name));
				}
			});
			if (created.length) {
				stack.push({ kind: 'copy', paths: created });
				saveStack();
			}
		});
	}

	function remember(url, body) {
		if (!body || document.documentElement.getAttribute('data-kloxo-folder-upload') === '1') {
			return;
		}
		if (isApi(url, '/api/files/rename') && safePath(body.from) && safePath(body.to)) {
			stack.push({ kind: 'rename', from: body.from, to: body.to });
			saveStack();
		} else if (isApi(url, '/api/files/move') && safePath(body.target) && Array.isArray(body.paths)) {
			var items = [];
			body.paths.forEach(function (path) {
				if (safePath(path) && path.indexOf(UNDO_DIR) !== 0) {
					items.push({ from: path, now: joinPath(body.target, baseName(path)) });
				}
			});
			if (items.length) {
				stack.push({ kind: 'move', items: items });
				saveStack();
			}
		} else if (isApi(url, '/api/files/mkdir') && safePath(body.parent) && body.name && body.name !== '.kloxo-undo') {
			stack.push({ kind: 'create', path: joinPath(body.parent, body.name) });
			saveStack();
		} else if (isApi(url, '/api/files/create') && safePath(body.parent) && body.name) {
			stack.push({ kind: 'create', path: joinPath(body.parent, body.name) });
			saveStack();
		}
	}

	function undoDelete(entry) {
		var chain = Promise.resolve();
		entry.items.forEach(function (item) {
			chain = chain.then(function () {
				return apiPost('/api/files/move', {
					paths: [item.stash],
					target: parentOf(item.from),
					on_collision: 'upcount'
				});
			});
		});
		return chain;
	}

	function undoLast() {
		if (busy || !stack.length) {
			return;
		}
		var entry = stack[stack.length - 1];
		busy = true;
		syncButton();
		var work = Promise.resolve();
		if (entry.kind === 'delete') {
			work = undoDelete(entry);
		} else if (entry.kind === 'rename') {
			work = apiPost('/api/files/rename', { from: entry.to, to: entry.from, on_collision: 'upcount' });
		} else if (entry.kind === 'move') {
			entry.items.forEach(function (item) {
				work = work.then(function () {
					return apiPost('/api/files/move', {
						paths: [item.now],
						target: parentOf(item.from),
						on_collision: 'upcount'
					});
				});
			});
		} else if (entry.kind === 'copy' || entry.kind === 'create') {
			var paths = entry.kind === 'copy' ? entry.paths : [entry.path];
			work = apiPost('/api/files/delete', { paths: paths });
		}
		work.then(function () {
			stack.pop();
			saveStack();
			note('Undone');
			refreshList();
		}).catch(function (err) {
			note(err && err.message ? err.message : 'Could not undo');
		}).then(function () {
			busy = false;
			syncButton();
		});
	}

	function syncButton() {
		var btn = document.getElementById('kloxo-fg-undo');
		if (!btn) {
			return;
		}
		btn.disabled = busy || stack.length === 0;
	}

	function ensureButton() {
		var bar = document.querySelector('.pathbar-actions');
		if (!bar || document.getElementById('kloxo-fg-undo')) {
			syncButton();
			return;
		}
		var btn = document.createElement('button');
		btn.type = 'button';
		btn.id = 'kloxo-fg-undo';
		btn.className = 'button button-ghost';
		btn.textContent = 'Undo';
		btn.title = 'Undo the last change';
		btn.addEventListener('click', undoLast);
		bar.insertBefore(btn, bar.firstChild);
		syncButton();
	}

	window.fetch = function (input, init) {
		var url = requestUrl(input);
		var method = String((init && init.method) || (input && input.method) || 'GET').toUpperCase();
		var body = requestBody(init);
		if (!busy && method === 'POST' && isApi(url, '/api/files/delete') && body && Array.isArray(body.paths)) {
			var ours = body.paths.some(function (path) {
				return String(path).indexOf(UNDO_DIR) === 0;
			});
			if (!ours) {
				return stashDelete(body.paths).then(okResponse, failResponse);
			}
		}
		var copyPrep = (!busy && method === 'POST' && isApi(url, '/api/files/copy')) ? recordCopy(body) : Promise.resolve(null);
		return copyPrep.then(function (copyInfo) {
			return nativeFetch(input, init).then(function (res) {
				if (!busy && res.ok && method === 'POST') {
					if (copyInfo) {
						finishCopy(copyInfo).catch(function () {});
					} else {
						remember(url, body);
					}
				}
				return res;
			});
		});
	};

	document.addEventListener('keydown', function (ev) {
		if (!(ev.ctrlKey || ev.metaKey) || ev.key !== 'z' || ev.shiftKey) {
			return;
		}
		var tag = ev.target && ev.target.tagName;
		if (tag === 'INPUT' || tag === 'TEXTAREA' || (ev.target && ev.target.isContentEditable)) {
			return;
		}
		ev.preventDefault();
		undoLast();
	});

	function startUndo() {
		ensureButton();
		var watch = new MutationObserver(ensureButton);
		watch.observe(document.documentElement, { childList: true, subtree: true });
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', startUndo);
	} else {
		startUndo();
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
 * The row Actions menu replaces Mode with Ownership. The modal shows the
 * owner and group of that file or folder. New uses the same menu class, so
 * Folder and File stay on their own.
 */
(function () {
	var lastPath = '';

	function keepPath(path) {
		path = String(path || '');
		if (path.charAt(0) === '/' && path.indexOf('..') === -1) {
			lastPath = path;
		}
	}

	function pathFromEvent(ev) {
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
		return !!(menu && !isCreateMenu(menu) && menu.querySelector('[data-action="delete"], [data-action="chmod"], [data-action="download"], [data-action="rename"], [data-action="copy"]'));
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

	function addOwnership(menu) {
		if (isCreateMenu(menu)) {
			dropOwnership(menu);
			return;
		}
		if (!isActionMenu(menu) || !lastPath) {
			return;
		}
		var chmod = menu.querySelector('[data-action="chmod"]');
		var owned = menu.querySelector('[data-action="ownership"]');
		if (owned && chmod && chmod.parentNode) {
			chmod.parentNode.removeChild(chmod);
			return;
		}
		if (owned) {
			return;
		}
		var item = ownershipItem(menu);
		if (chmod && chmod.parentNode) {
			chmod.parentNode.replaceChild(item, chmod);
			return;
		}
		var del = menu.querySelector('[data-action="delete"]');
		if (del) {
			menu.insertBefore(item, del);
		} else {
			menu.appendChild(item);
		}
	}

	document.addEventListener('click', pathFromEvent, true);
	document.addEventListener('contextmenu', pathFromEvent, true);

	function watch() {
		var menus = document.querySelectorAll('.row-menu');
		for (var i = 0; i < menus.length; i++) {
			addOwnership(menus[i]);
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
			return { ok: res.ok, status: res.status, data: payload ? payload.data : null, message: message };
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
					return send(chunk + 1);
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

	function ensureBar() {
		var search = document.getElementById('header-search');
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
		search.insertAdjacentElement('afterend', bar);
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

	function gatorFileInput() {
		var inputs = document.querySelectorAll('input[type="file"]');
		for (var i = 0; i < inputs.length; i++) {
			var input = inputs[i];
			if (input.id === 'kloxo-upload-folder' || input.id === 'kloxo-upload-files') {
				continue;
			}
			if (input.multiple && !input.webkitdirectory) {
				return input;
			}
		}
		return null;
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
			var input = gatorFileInput();
			if (input) {
				input.click();
			}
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
		if (!btn || btn.classList.contains('hidden')) {
			return;
		}
		ev.preventDefault();
		ev.stopPropagation();
		ev.stopImmediatePropagation();
		openChoice();
	}

	function onDrop(ev) {
		if (!document.getElementById('btn-upload') || !ev.dataTransfer || !ev.dataTransfer.items) {
			return;
		}
		var entries = [];
		var hasDir = false;
		for (var i = 0; i < ev.dataTransfer.items.length; i++) {
			var item = ev.dataTransfer.items[i];
			var entry = item.webkitGetAsEntry ? item.webkitGetAsEntry() : null;
			if (!entry) {
				continue;
			}
			entries.push(entry);
			if (entry.isDirectory) {
				hasDir = true;
			}
		}
		if (!hasDir) {
			return;
		}
		ev.preventDefault();
		ev.stopPropagation();
		ev.stopImmediatePropagation();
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
		document.addEventListener('click', onUploadClick, true);
		window.addEventListener('drop', onDrop, true);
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
		rename: ['0 0 512 512', 'M471.6 21.7c-21.9-21.9-57.3-21.9-79.2 0L368 46.1 465.9 144 490.3 119.6c21.9-21.9 21.9-57.3 0-79.2L471.6 21.7zm-299.2 220c-6.1 6.1-10.8 13.6-13.5 21.9l-29.6 88.8c-2.9 8.6-.6 18.1 5.8 24.6s15.9 8.7 24.6 5.8l88.8-29.6c8.2-2.7 15.7-7.4 21.9-13.5L432 177.9 334.1 80 172.4 241.7zM96 64C43 64 0 107 0 160L0 416c0 53 43 96 96 96l256 0c53 0 96-43 96-96l0-96c0-17.7-14.3-32-32-32s-32 14.3-32 32l0 96c0 17.7-14.3 32-32 32L96 448c-17.7 0-32-14.3-32-32l0-256c0-17.7 14.3-32 32-32l96 0c17.7 0 32-14.3 32-32s-14.3-32-32-32L96 64z'],
		delete: ['0 0 448 512', 'M136.7 5.9C141.1-7.2 153.3-16 167.1-16l113.9 0c13.8 0 26 8.8 30.4 21.9L320 32 416 32c17.7 0 32 14.3 32 32s-14.3 32-32 32L32 96C14.3 96 0 81.7 0 64S14.3 32 32 32l96 0 8.7-26.1zM32 144l384 0 0 304c0 35.3-28.7 64-64 64L96 512c-35.3 0-64-28.7-64-64l0-304zm88 64c-13.3 0-24 10.7-24 24l0 192c0 13.3 10.7 24 24 24s24-10.7 24-24l0-192c0-13.3-10.7-24-24-24zm104 0c-13.3 0-24 10.7-24 24l0 192c0 13.3 10.7 24 24 24s24-10.7 24-24l0-192c0-13.3-10.7-24-24-24zm104 0c-13.3 0-24 10.7-24 24l0 192c0 13.3 10.7 24 24 24s24-10.7 24-24l0-192c0-13.3-10.7-24-24-24z'],
		ownership: ['0 0 448 512', 'M224 248a120 120 0 1 0 0-240 120 120 0 1 0 0 240zm-29.7 56C95.8 304 16 383.8 16 482.3 16 498.7 29.3 512 45.7 512l356.6 0c16.4 0 29.7-13.3 29.7-29.7 0-98.5-79.8-178.3-178.3-178.3l-59.4 0z'],
		folder: ['0 0 512 512', 'M64 448l384 0c35.3 0 64-28.7 64-64l0-240c0-35.3-28.7-64-64-64L298.7 80c-6.9 0-13.7-2.2-19.2-6.4L241.1 44.8C230 36.5 216.5 32 202.7 32L64 32C28.7 32 0 60.7 0 96L0 384c0 35.3 28.7 64 64 64z'],
		folderOpen: ['0 0 576 512', 'M56 225.6L32.4 296.2 32.4 96c0-35.3 28.7-64 64-64l138.7 0c13.8 0 27.3 4.5 38.4 12.8l38.4 28.8c5.5 4.2 12.3 6.4 19.2 6.4l117.3 0c35.3 0 64 28.7 64 64l0 16-365.4 0c-41.3 0-78 26.4-91.1 65.6zM477.8 448L99 448c-32.8 0-55.9-32.1-45.5-63.2l48-144C108 221.2 126.4 208 147 208l378.8 0c32.8 0 55.9 32.1 45.5 63.2l-48 144c-6.5 19.6-24.9 32.8-45.5 32.8z'],
		file: ['0 0 384 512', 'M64 0C28.7 0 0 28.7 0 64L0 448c0 35.3 28.7 64 64 64l256 0c35.3 0 64-28.7 64-64l0-277.5c0-17-6.7-33.3-18.7-45.3L258.7 18.7C246.7 6.7 230.5 0 213.5 0L64 0zM325.5 176L232 176c-13.3 0-24-10.7-24-24L208 58.5 325.5 176z'],
		zip: ['0 0 384 512', 'M0 64C0 28.7 28.7 0 64 0L213.5 0c17 0 33.3 6.7 45.3 18.7L365.3 125.3c12 12 18.7 28.3 18.7 45.3L384 448c0 35.3-28.7 64-64 64L64 512c-35.3 0-64-28.7-64-64L0 64zm208-5.5l0 93.5c0 13.3 10.7 24 24 24L325.5 176 208 58.5zM64 72c0 13.3 10.7 24 24 24l48 0c13.3 0 24-10.7 24-24s-10.7-24-24-24L88 48C74.7 48 64 58.7 64 72zm0 96c0 13.3 10.7 24 24 24l48 0c13.3 0 24-10.7 24-24s-10.7-24-24-24l-48 0c-13.3 0-24 10.7-24 24zm64 72l-32 0c-17.7 0-32 14.3-32 32l0 48c0 26.5 21.5 48 48 48s48-21.5 48-48l0-48c0-17.7-14.3-32-32-32zm-16 64a16 16 0 1 1 0 32 16 16 0 1 1 0-32z'],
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

	function menuSvg(action) {
		var name = action === 'edit' ? 'rename' : (action === 'unzip' ? 'zip' : action);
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
		painting = false;
	}

	function start() {
		var observer = new MutationObserver(paintAll);
		observer.observe(document.documentElement, { childList: true, subtree: true });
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
 * The size is the same total the Calculate size action reports.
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
			var next = date ? text + ' · ' + date : text;
			if (meta.textContent !== next) {
				meta.textContent = next;
			}
		}
		row.setAttribute('data-kloxo-size', text);
	}

	function pump() {
		while (inflight < 2 && queue.length) {
			var path = queue.shift();
			delete queued[path];
			inflight += 1;
			fetchSize(path, generation);
		}
	}

	function fetchSize(path, gen) {
		fetch(apiUrl('/api/files/size?path=' + encodeURIComponent(path)), {
			credentials: 'same-origin',
			headers: { Accept: 'application/json' }
		}).then(function (res) {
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
			cache[path] = '—';
			paintCached(path);
		}).then(function () {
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
		window.addEventListener('hashchange', schedule);
		paint();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})();
