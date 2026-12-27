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
		if (!body) {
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
