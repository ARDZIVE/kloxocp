/*
 * Atlas File Manager: every tab (list, Upload, Permissions, Ownership, Disk Usage,
 * Thumbnail, New dir/file, Rename) rebuilt over the legacy page.
 *
 * The legacy table, toolbar, chmod/chown forms and upload POST stay in the DOM
 * (hidden or moved). Real inputs are moved, never cloned. If anything throws,
 * the old page stays and the error is written to html[data-at-error-fm].
 *
 * Copyright (C) 2026 Kloxo CP contributors. GNU Affero General Public License v3 or later.
 */
(function () {
	'use strict';
	var win = window, doc = document;
	if (win.AtlasFiles) { return; }
	win.AtlasFiles = { version: 1 };

	function el(tag, cls, html) {
		var n = doc.createElement(tag);
		if (cls) { n.className = cls; }
		if (html != null) { n.innerHTML = html; }
		return n;
	}
	function txt(tag, cls, text) { var n = el(tag, cls); n.textContent = text == null ? '' : String(text); return n; }
	function clean(s) { return String(s == null ? '' : s).replace(/\s+/g, ' ').trim(); }

	var IC = {
		folder: '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
		folderOpen: '<path d="M3 8V7a2 2 0 0 1 2-2h4l2 2h6a2 2 0 0 1 2 2v1"/><path d="M3 10h18l-2 8H5z"/>',
		file: '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6"/>',
		zip: '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M4 8h16M10 8v3h4V8M9 15h6"/>',
		archive: '<rect x="3" y="4" width="18" height="5" rx="1"/><path d="M5 9h14v10a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2z"/><path d="M9 13h6"/>',
		gz: '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6"/><rect x="9" y="8.2" width="2.2" height="2.2" rx=".4"/><rect x="9" y="11.4" width="2.2" height="2.2" rx=".4"/><rect x="9" y="14.6" width="2.2" height="2.2" rx=".4"/><path d="M8 18.6h8"/>',
		pdf: '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6"/><circle cx="12" cy="15.2" r="3"/>',
		word: '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6M8 12v7M11 13h5M11 16h5"/>',
		excel: '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6M8 12h8v7H8zM8 15.5h8M12 12v7"/>',
		slide: '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6"/><rect x="8" y="12" width="8" height="6" rx="1"/>',
		text: '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6M8 13h8M8 16h6"/>',
		php: '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6"/><path d="M8.3 18.6V12.2h2.7a2.1 2.1 0 1 1 0 4.2H8.3"/>',
		c: '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6M14.5 13.2c-2.4-.8-4.2.4-4.2 2.6s1.8 3.4 4.2 2.6"/>',
		cpp: '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6M12.2 13.2c-1.8-.6-3.1.3-3.1 2s1.3 2.6 3.1 2M14.2 13.4v4.2M12.2 15.5h4"/>',
		html: '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6M9.2 12 6.4 15.4 9.2 18.8M14.8 12 17.6 15.4 14.8 18.8"/>',
		css: '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6M10 12.5v6M14 12.5v6M8.5 14.5h7M8.5 16.8h7"/>',
		js: '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6M9.2 12.2c-1.8 1.6-1.8 5.2 0 6.8M14.8 12.2c1.8 1.6 1.8 5.2 0 6.8"/>',
		ts: '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6M9 13h6M12 13v5"/>',
		json: '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6M10 12.8c-1 .4-1 1.4 0 1.8-.9.4-.9 1.5 0 2M14 12.8c1 .4 1 1.4 0 1.8.9.4.9 1.5 0 2"/>',
		xml: '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6M9.5 13.5 8 15.5l1.5 2M14.5 13.5 16 15.5l-1.5 2M12.6 13l-1.2 5"/>',
		sql: '<ellipse cx="12" cy="6" rx="7" ry="2.6"/><path d="M5 6v12c0 1.4 3.1 2.6 7 2.6s7-1.2 7-2.6V6"/><path d="M5 12c0 1.4 3.1 2.6 7 2.6s7-1.2 7-2.6"/>',
		py: '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6"/><circle cx="10" cy="14" r="1.3"/><circle cx="14" cy="17" r="1.3"/><path d="M11.2 14.6 12.8 16.2"/>',
		sh: '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6M8.5 13.5 11 16l-2.5 2.5M12.5 18.5H16"/>',
		code: '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6M10 13l-2 2.2 2 2.2M14 13l2 2.2-2 2.2"/>',
		conf: '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6M8 13h8M8 16h8M10.5 13v0M14 16v0"/><circle cx="10.5" cy="13" r="1.2"/><circle cx="13.5" cy="16" r="1.2"/>',
		image: '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="10" r="1.6"/><path d="m21 15-5-5-9 9"/>',
		audio: '<path d="M9 18V7l10-2v11"/><circle cx="7" cy="18" r="2.2"/><circle cx="17" cy="16" r="2.2"/>',
		video: '<rect x="3" y="6" width="13" height="12" rx="2"/><path d="m16 10 5-3v10l-5-3z"/>',
		font: '<path d="M5 19 12 5l7 14M8.2 14h7.6"/>',
		db: '<ellipse cx="12" cy="6" rx="7" ry="2.6"/><path d="M5 6v12c0 1.4 3.1 2.6 7 2.6s7-1.2 7-2.6V6"/>',
		cert: '<path d="M12 3 5 6v6c0 4.2 2.8 7.2 7 9 4.2-1.8 7-4.8 7-9V6z"/><path d="m9 12 2 2 4-4"/>',
		link: '<path d="M10 13a5 5 0 0 0 7.5.5l2-2a5 5 0 0 0-7.1-7.1l-1.2 1.2"/><path d="M14 11a5 5 0 0 0-7.5-.5l-2 2a5 5 0 0 0 7.1 7.1l1.2-1.2"/>',
		up: '<path d="M12 19V5M6 11l6-6 6 6"/>',
		trash: '<path d="M3 6h18M8 6V4h8v2"/><path d="M6 6l1 14h10l1-14"/>',
		cloud: '<path d="M7 18h11a4 4 0 0 0 0-8 6 6 0 0 0-11.2-1.6A4 4 0 0 0 7 18z"/><path d="M12 14v-6M9.5 10.5 12 8l2.5 2.5"/>',
		search: '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>',
		plus: '<path d="M12 5v14M5 12h14"/>',
		folderPlus: '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M12 11v6M9 14h6"/>',
		filePlus: '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6M12 13v6M9 16h6"/>',
		copy: '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V6a2 2 0 0 1 2-2h9"/>',
		cut: '<circle cx="7" cy="17" r="2.5"/><circle cx="17" cy="17" r="2.5"/><path d="M9.2 15.4 20 4M14.8 15.4 4 4"/>',
		clipboard: '<rect x="7" y="4" width="10" height="16" rx="2"/><path d="M9 4V3h6v1M9 12h6"/>',
		eye: '<path d="M2 12C4.2 7.2 7.8 5 12 5s7.8 2.2 10 7c-2.2 4.8-5.8 7-10 7s-7.8-2.2-10-7z"/><circle cx="12" cy="12" r="1.7" fill="currentColor" stroke="none"/>',
		view: '<path d="M2 12C4.2 7.2 7.8 5 12 5s7.8 2.2 10 7c-2.2 4.8-5.8 7-10 7s-7.8-2.2-10-7z"/><circle cx="12" cy="12" r="2.2"/>',
		move: '<path d="M4 12h9M10 8l4 4-4 4"/><path d="M16 5h4v14h-4"/>',
		refresh: '<path d="M20 12a8 8 0 1 1-2.3-5.7M20 4v4h-4"/>',
		download: '<path d="M12 4v12M7 11l5 5 5-5"/><path d="M5 20h14"/>',
		pen: '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13.5 6.5 4 4"/>',
		edit: '<path d="M6 3h7l4 4v6"/><path d="M6 3v18h7"/><path d="m13.2 19.2 6.3-6.3 2 2-6.3 6.3H13.2z"/>',
		rename: '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h5"/><path d="M14 3v6h6v3"/><path d="m12.5 20.5 7-7 2 2-7 7H12.5z"/>',
		lock: '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
		user: '<circle cx="12" cy="8" r="3.5"/><path d="M5 20c.6-4 3.2-6 7-6s6.4 2 7 6"/>',
		check: '<path d="m5 12 4 4 10-10"/>',
		globe: '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.6 2.8 3.9 5.8 3.9 9s-1.3 6.2-3.9 9c-2.6-2.8-3.9-5.8-3.9-9S9.4 5.8 12 3z"/>',
		ftp: '<rect x="3" y="4" width="18" height="14" rx="2"/><path d="M3 10h18M8 16h8"/>',
		imageSize: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M8 14h8M12 10v8"/>',
		x: '<path d="M6 6l12 12M18 6 6 18"/>',
		home: '<path d="M4 12 12 4l8 8"/><path d="M6 11v9h12v-9"/>',
		warn: '<path d="M12 3 2.5 20h19L12 3z"/><path d="M12 9v6M12 17.5h.01"/>'
	};
	function svg(name, cls) {
		if (name === 'fm-delete' || name === 'fm-trash') {
			return '<img class="' + (cls || 'fm-ic') + '" src="/theme/img/' + name + '.svg" alt="" aria-hidden="true">';
		}
		if (name === 'fm-refresh') {
			return '<svg class="' + (cls || 'fm-ic') + '" viewBox="0 0 256 256" aria-hidden="true" focusable="false"><path fill="currentColor" fill-rule="evenodd" d="M 115.00 4.00 L 139.00 4.00 L 140.00 5.00 L 152.00 6.00 L 172.00 12.00 L 187.00 19.00 L 198.00 26.00 L 206.00 32.00 L 214.00 40.00 L 251.00 4.00 L 251.00 111.00 L 250.00 112.00 L 144.00 112.00 L 193.00 62.00 L 187.00 56.00 L 173.00 46.00 L 158.00 39.00 L 144.00 35.00 L 138.00 35.00 L 137.00 34.00 L 117.00 34.00 L 116.00 35.00 L 110.00 35.00 L 93.00 40.00 L 84.00 44.00 L 69.00 54.00 L 58.00 64.00 L 48.00 77.00 L 41.00 90.00 L 36.00 104.00 L 36.00 108.00 L 34.00 114.00 L 34.00 125.00 L 33.00 126.00 L 33.00 129.00 L 34.00 130.00 L 34.00 141.00 L 35.00 142.00 L 36.00 151.00 L 40.00 163.00 L 50.00 181.00 L 63.00 196.00 L 79.00 208.00 L 93.00 215.00 L 106.00 219.00 L 116.00 220.00 L 117.00 221.00 L 137.00 221.00 L 138.00 220.00 L 148.00 219.00 L 161.00 215.00 L 175.00 208.00 L 185.00 201.00 L 194.00 193.00 L 206.00 178.00 L 213.00 165.00 L 215.00 159.00 L 246.00 159.00 L 246.00 162.00 L 240.00 176.00 L 240.00 178.00 L 232.00 193.00 L 222.00 207.00 L 206.00 223.00 L 192.00 233.00 L 177.00 241.00 L 175.00 241.00 L 164.00 246.00 L 161.00 246.00 L 152.00 249.00 L 140.00 250.00 L 139.00 251.00 L 115.00 251.00 L 114.00 250.00 L 108.00 250.00 L 107.00 249.00 L 102.00 249.00 L 101.00 248.00 L 90.00 246.00 L 67.00 236.00 L 48.00 223.00 L 31.00 206.00 L 20.00 190.00 L 11.00 171.00 L 6.00 154.00 L 5.00 143.00 L 4.00 142.00 L 4.00 113.00 L 5.00 112.00 L 5.00 106.00 L 6.00 105.00 L 8.00 93.00 L 13.00 79.00 L 20.00 65.00 L 31.00 49.00 L 48.00 32.00 L 67.00 19.00 L 90.00 9.00 L 97.00 8.00 L 102.00 6.00 L 114.00 5.00 Z "/></svg>';
		}
		if (name === 'fm-copy' || name === 'fm-cut' || name === 'fm-paste' || name === 'fm-rename') {
			return '<span class="' + (cls || 'fm-ic') + ' fm-mask" data-fm-mask="' + name + '" aria-hidden="true"></span>';
		}
		return '<svg class="' + (cls || 'fm-ic') + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (IC[name] || IC.file) + '</svg>';
	}
	function shortStamp(value) {
		var raw = String(value || '').trim();
		var hit = raw.match(/^(\d{4})[\/-](\d{1,2})[\/-](\d{1,2})[ T](\d{1,2}):(\d{2})(?::\d{2})?$/);
		if (!hit) { return raw; }
		var month = parseInt(hit[2], 10);
		var day = parseInt(hit[3], 10);
		var hour = parseInt(hit[4], 10);
		if (month < 1 || month > 12 || day < 1 || day > 31 || hour > 23) { return raw; }
		function pad(n) { return (n < 10 ? '0' : '') + n; }
		return hit[1] + '-' + pad(month) + '-' + pad(day) + ', ' + pad(hour) + ':' + hit[5];
	}
	function hideSiblings(host, keep) {
		Array.prototype.forEach.call(host.children, function (c) {
			if (keep.indexOf(c) < 0 && c.tagName !== 'SCRIPT' && c.tagName !== 'STYLE') { c.classList.add('fm-hide'); }
		});
	}
	function data() {
		var n = doc.getElementById('kloxo-fm-data');
		if (!n) { return {}; }
		try { return JSON.parse(n.textContent) || {}; } catch (e) { return {}; }
	}
	function contentEl() { return doc.querySelector('.div_content'); }
	function hostOf(content) {
		var tbl = content.querySelector(':scope > table.tbl_content_content');
		return tbl ? (tbl.querySelector('td.td_top_align') || tbl) : content;
	}
	function mount(content, sec) {
		var host = hostOf(content);
		host.insertBefore(sec, host.firstChild);
		hideSiblings(host, [sec]);
		content.classList.add('at-fm');
		doc.documentElement.classList.add('at-fm');
	}
	function isListingPage() {
		if (doc.querySelector('.div_showhide a[href*="zip_file"], .div_showhide a[href*="sa=newdir"]')) { return true; }
		if (doc.querySelector('table.table_list, table.table_list_content')) { return true; }
		var help = doc.querySelector('.kloxo-help-box');
		if (help && /file manager/i.test(help.textContent || '')) { return true; }
		return false;
	}
	function kind() {
		var d = data();
		var v = String(d.view || '').toLowerCase();
		if (v === 'thumbnail') { v = 'thumb'; }
		if (v === 'upload_s') { v = 'upload'; }
		if (v === 'diskspace') { return 'diskspace'; }
		if (v === 'perm' || v === 'own' || v === 'upload' || v === 'thumb'
			|| v === 'newdir' || v === 'newfile' || v === 'rename') {
			return v;
		}
		if (doc.querySelector('form[name="chmod"]')) { return 'perm'; }
		if (doc.querySelector('form[name="chown"]')) { return 'own'; }
		if (doc.querySelector('input[name$="copy_old_image_flag_f"], img[src*="tmp/"]')) { return 'image'; }
		if (doc.querySelector('input[name$="image_width"]')) { return 'thumb'; }
		if (doc.querySelector('input[name$="newfolder_f"]')) { return 'newdir'; }
		if (doc.querySelector('input[name$="newfile_f"]')) { return 'newfile'; }
		if (doc.querySelector('input[name$="new_name_f"]')) { return 'rename'; }
		// Directory show prints a local-upload form for the drop zone. That is still
		// the listing (including an empty folder with no checkboxes).
		if (v === 'list' || v === 'show' || isListingPage()) { return 'list'; }
		if (doc.querySelector('input.filebox[type="file"]')
			&& doc.querySelector('input[name$="download_url_f"], input[name$="download_ftp_f"]')) {
			return 'upload';
		}
		return v || '';
	}
	function tabLinks() {
		return Array.prototype.slice.call(doc.querySelectorAll('.div_tab_block a, .div_tab_block .verb, .div_tab_block .verb3')).filter(function (a) {
			return a.tagName === 'A' && a.getAttribute('href');
		});
	}
	function addTabs(sec) {
		var tabs = tabLinks();
		if (tabs.length < 2) { return; }
		var seg = el('div', 'fm-seg');
		tabs.forEach(function (a) {
			var on = /verb3|\bcurrent\b/.test(a.className) || !!a.getAttribute('aria-current');
			var b = el('a', 'fm-seg-b' + (on ? ' fm-seg-on' : ''));
			b.href = a.getAttribute('href');
			b.textContent = clean(a.textContent);
			seg.appendChild(b);
		});
		sec.appendChild(seg);
	}
	function hideTabs() {
		var tabBlock = doc.querySelector('.div_tab_block');
		if (tabBlock) { tabBlock.classList.add('fm-hide'); }
	}
	function keepInForm(f, node) {
		if (!f || !node) { return; }
		if (!f.id) { f.id = 'kloxo-fm-' + (f.getAttribute('name') || 'form'); }
		if (node.setAttribute) { node.setAttribute('form', f.id); }
	}

	/* ---------- list ---------- */
	function treeUrl(d, dir) {
		var base = String((d && d.tree) || '/theme/lbin/file-tree.php');
		var q = [];
		var oo = (d && d.oo) || [];
		oo.forEach(function (step, i) {
			if (!step) { return; }
			q.push('frm_o_o[' + i + '][class]=' + encodeURIComponent(step.class || ''));
			if (step.nname) {
				q.push('frm_o_o[' + i + '][nname]=' + encodeURIComponent(step.nname));
			}
		});
		q.push('dir=' + encodeURIComponent(dir || '/'));
		return base + (base.indexOf('?') >= 0 ? '&' : '?') + q.join('&');
	}
	function applyHtProps(node, props) {
		if (!node || !props) { return; }
		Object.keys(props).forEach(function (k) {
			var v = props[k];
			if (k === 'ref') {
				if (typeof v === 'function') { v(node); }
				else if (v && typeof v === 'object') { v.current = node; }
				return;
			}
			if (k === 'children' || k === 'key' || typeof v === 'function') {
				if (typeof v === 'function' && k.indexOf('on') === 0) {
					node.addEventListener(k.slice(2).toLowerCase(), v);
				}
				return;
			}
			if (k === 'className') { node.className = String(v || ''); return; }
			if (v == null) { return; }
			var attr = k === 'tabIndex' ? 'tabindex' : k;
			if (v === true || v === false) { node.setAttribute(attr, v ? 'true' : 'false'); return; }
			node.setAttribute(attr, String(v));
		});
	}
	function expandPath(path) {
		var out = [];
		var parts = String(path || '/').split('/').filter(Boolean);
		var acc = '';
		parts.forEach(function (part) {
			acc += '/' + part;
			out.push(acc);
		});
		return out;
	}
	function parentPath(path) {
		var p = String(path || '/');
		if (p === '/' || p === '') { return '/'; }
		var i = p.lastIndexOf('/');
		return i <= 0 ? '/' : p.slice(0, i);
	}
	var liveTree = null;
	var treeReload = false;
	function treeKey(d) {
		var oo = (d && d.oo) || [];
		var parts = [];
		oo.forEach(function (step) {
			if (!step) { return; }
			var name = step.class === 'ffile' ? '' : String(step.nname || '');
			parts.push(String(step.class || '') + ':' + name);
		});
		parts.push('dot:' + (d && d.showDot ? '1' : '0'));
		parts.push('tree:' + String((d && d.tree) || ''));
		return parts.join('|');
	}
	function folderPathFromHref(href) {
		try {
			var u = new URL(absUrl(href));
			var found = '';
			u.searchParams.forEach(function (v, k) {
				if (/\[nname\]$/.test(k)) { found = v; }
			});
			return found;
		} catch (e) { return ''; }
	}
	function holdTree() {
		if (liveTree && liveTree.el && liveTree.el.parentNode) {
			liveTree.el.parentNode.removeChild(liveTree.el);
		}
	}
	function dropTree() {
		if (!liveTree) { return; }
		try { liveTree.destroy(); } catch (e) {}
		liveTree = null;
	}
	function buildTree(d) {
		var side = el('aside', 'fm-tree');
		side.setAttribute('aria-label', 'Folders');
		var jump = makeTreeJump(doc, function () {
			if (homeHref) { openFolder(homeHref, true); }
		}, function (path) {
			var href = hrefOf({ path: path, href: known[path] && known[path].href });
			if (href) { openFolder(href, true); }
		}, function () {
			if (liveTree && typeof liveTree.collapse === 'function') { liveTree.collapse(); }
		});
		side.appendChild(jump);
		fillTreeJump(jump, String((d && d.path) || '/'));
		var key = treeKey(d);
		if (liveTree && liveTree.key === key && liveTree.el) {
			liveTree.sync(d);
			return liveTree.el;
		}
		dropTree();
		var current = String((d && d.path) || '/');
		if (current === '') { current = '/'; }
		var crumbs = (d && d.crumbs) || [];
		var homeHref = (crumbs.length && crumbs[0].href) ? crumbs[0].href : '';
		var home = el('div', 'fm-tree-r fm-tree-home');
		home.setAttribute('data-fm-path', '/');
		var homeTwist = el('span', 'fm-tree-x');
		homeTwist.setAttribute('aria-hidden', 'true');
		var homeA = el('a', 'fm-tree-a');
		if (homeHref) {
			homeA.href = homeHref;
			homeA.setAttribute('data-kloxo-nobusy', '');
			homeA.addEventListener('click', function (e) {
				if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) { return; }
				e.preventDefault();
				openFolder(homeHref, true);
			});
		}
		homeA.textContent = 'Home';
		if (current === '/') {
			home.classList.add('fm-tree-on');
			homeA.setAttribute('aria-current', 'page');
		}
		home.appendChild(homeTwist);
		home.appendChild(el('span', 'fm-tree-f', svg('folder', 'fm-ic fm-ic-shut') + svg('folderOpen', 'fm-ic fm-ic-open')));
		home.classList.add('fm-tree-open');
		home.appendChild(homeA);
		side.appendChild(home);

		var HT = win.HeadlessTree;
		if (!HT || typeof HT.createTree !== 'function' || !HT.asyncDataLoaderFeature) {
			side.appendChild(txt('p', 'fm-tree-empty', 'Folders unavailable'));
			return side;
		}

		var list = el('div', 'fm-tree-l');
		side.appendChild(list);
		var cache = {};
		var known = { '/': { name: 'Home', path: '/', href: homeHref, isFolder: true } };
		var emptyKids = {};
		var rootFailed = false;
		var rootReady = false;

		function hrefOf(folder) {
			if (folder && folder.href) { return folder.href; }
			if (homeHref && folder && folder.path) {
				return homeHref.replace(/([?&](?:frm_o_o\[[^\]]+\]|l)\[nname\]=)[^&]*/, '$1' + encodeURIComponent(folder.path));
			}
			return '';
		}
		function load(dir) {
			if (cache[dir]) { return cache[dir]; }
			cache[dir] = win.fetch(treeUrl(d, dir), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
				.then(function (res) { return res.json(); })
				.then(function (body) {
					if (!body || !body.ok || !Array.isArray(body.folders)) {
						throw new Error('tree');
					}
					return body.folders.filter(function (f) { return f && f.name && f.path; }).map(function (f) {
						var row = { name: f.name, path: f.path, href: hrefOf(f), isFolder: true };
						known[f.path] = row;
						return row;
					});
				});
			return cache[dir];
		}

		var tree = null;
		var painting = false;
		var queued = false;
		var rowsById = {};
		function twistMark() {
			return '<svg viewBox="0 0 16 16" aria-hidden="true"><path d="M5.4 3.2 11.2 8 5.4 12.8" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';
		}
		function folderMarks() {
			return svg('folder', 'fm-ic fm-ic-shut') + svg('folderOpen', 'fm-ic fm-ic-open');
		}
		function clearEmpty() {
			Array.prototype.forEach.call(side.querySelectorAll('.fm-tree-empty, .fm-tree-skel'), function (n) {
				if (n.parentNode) { n.parentNode.removeChild(n); }
			});
		}
		function showNote(text) {
			clearEmpty();
			list.textContent = '';
			rowsById = {};
			list.appendChild(txt('p', 'fm-tree-empty', text));
		}
		function showWait() {
			if (list.querySelector('.fm-tree-skel')) { return; }
			clearEmpty();
			for (var i = 0; i < 5; i++) {
				list.appendChild(el('div', 'fm-tree-skel'));
			}
		}
		function point(path) {
			var want = String(path || '');
			home.classList.toggle('fm-tree-on', want === '/');
			if (want === '/') { homeA.setAttribute('aria-current', 'page'); }
			else { homeA.removeAttribute('aria-current'); }
			Object.keys(rowsById).forEach(function (id) {
				var row = rowsById[id];
				var on = row.getAttribute('data-fm-path') === want;
				row.classList.toggle('fm-tree-on', on);
				var link = row.querySelector('.fm-tree-a');
				if (!link) { return; }
				if (on) { link.setAttribute('aria-current', 'page'); }
				else { link.removeAttribute('aria-current'); }
			});
		}
		function fillRow(row, item) {
			var data = item.getItemData() || {};
			var path = data.path || '';
			var id = item.getId();
			row.setAttribute('data-fm-tree-id', id);
			row.setAttribute('data-fm-path', path);
			var level = item.getItemMeta().level;
			row.style.paddingLeft = (2 + level * 14) + 'px';
			row.style.setProperty('--fm-depth', String(level));
			row.classList.toggle('fm-tree-on', !!path && path === current);
			row.classList.toggle('fm-tree-wait', !path || item.getItemName() === 'Loading…');
			var twist = row.querySelector('.fm-tree-x');
			var link = row.querySelector('.fm-tree-a');
			var open = !!(item.isFolder() && path && item.isExpanded());
			row.classList.toggle('fm-tree-open', open);
			if (item.isFolder() && path) {
				twist.hidden = false;
				twist.setAttribute('aria-label', (open ? 'Hide' : 'Show') + ' folders in ' + item.getItemName());
				twist.setAttribute('aria-expanded', open ? 'true' : 'false');
			} else {
				twist.hidden = true;
				twist.removeAttribute('aria-expanded');
			}
			var href = hrefOf(data);
			if (href) {
				link.href = href;
				link.setAttribute('data-kloxo-nobusy', '');
			} else {
				link.removeAttribute('href');
			}
			link.textContent = (!path || item.getItemName() === 'Loading…') ? '' : item.getItemName();
			if (path && path === current) { link.setAttribute('aria-current', 'page'); }
			else { link.removeAttribute('aria-current'); }
		}
		function makeRow(item) {
			var row = el('div', 'fm-tree-r');
			var twist = el('button', 'fm-tree-x');
			twist.type = 'button';
			twist.tabIndex = -1;
			twist.appendChild(el('span', null, twistMark()));
			twist.addEventListener('click', function (e) {
				e.preventDefault();
				e.stopPropagation();
				var id = row.getAttribute('data-fm-tree-id');
				var inst = id ? tree.getItemInstance(id) : null;
				if (!inst) { return; }
				inst.setFocused();
				if (inst.isExpanded()) { inst.collapse(); }
				else { inst.expand(); }
			});
			var link = el('a', 'fm-tree-a');
			link.addEventListener('click', function (e) {
				e.stopPropagation();
				if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) { return; }
				var href = link.getAttribute('href') || '';
				if (!href) { return; }
				e.preventDefault();
				openFolder(href, true);
			});
			row.appendChild(twist);
			row.appendChild(el('span', 'fm-tree-f', folderMarks()));
			row.appendChild(link);
			fillRow(row, item);
			var props = item.getProps();
			var click = props.onClick;
			props.onClick = function (e) {
				if (e.target && e.target.closest && e.target.closest('.fm-tree-x')) { return; }
				if (click) { click(e); }
			};
			applyHtProps(row, props);
			return row;
		}
		function paint() {
			if (!tree) { return; }
			if (painting) { queued = true; return; }
			painting = true;
			try {
				var items = tree.getItems();
				var loading = (tree.getState().loadingItemChildrens || []).indexOf('/') >= 0;
				if (rootFailed) {
					showNote('Folders unavailable');
					return;
				}
				if (!items.length && (loading || !rootReady)) {
					showWait();
					return;
				}
				if (!items.length) {
					showNote('No folders');
					return;
				}
				clearEmpty();
				var seen = {};
				var order = [];
				items.forEach(function (item) {
					var id = item.getId();
					seen[id] = true;
					var row = rowsById[id];
					if (!row) {
						row = makeRow(item);
						rowsById[id] = row;
					} else {
						fillRow(row, item);
					}
					order.push(row);
				});
				Object.keys(rowsById).forEach(function (id) {
					if (seen[id]) { return; }
					var gone = rowsById[id];
					if (gone && gone.parentNode) { gone.parentNode.removeChild(gone); }
					delete rowsById[id];
				});
				order.forEach(function (row, i) {
					if (list.children[i] !== row) { list.insertBefore(row, list.children[i] || null); }
				});
				point(current);
				var on = side.querySelector('.fm-tree-on');
				if (on && typeof on.scrollIntoView === 'function') {
					on.scrollIntoView({ block: 'nearest' });
				}
			} finally {
				painting = false;
				if (queued) { queued = false; paint(); }
			}
		}
		function reveal(path) {
			expandPath(path).forEach(function (id) {
				try {
					var item = tree.getItemInstance(id);
					if (item && item.isFolder() && !item.isExpanded()) { item.expand(); }
				} catch (e) {}
			});
		}
		function reloadDir(dir) {
			delete cache[dir];
			try {
				var item = tree.getItemInstance(dir);
				if (item && typeof item.invalidateChildrenIds === 'function') {
					item.invalidateChildrenIds();
				}
			} catch (e) {}
		}

		var features = [HT.asyncDataLoaderFeature];
		if (HT.hotkeysCoreFeature) { features.push(HT.hotkeysCoreFeature); }
		tree = HT.createTree({
			rootItemId: '/',
			features: features,
			initialState: { expandedItems: expandPath(current) },
			setState: function () { paint(); },
			getItemName: function (item) {
				var data = item.getItemData() || {};
				var name = data.name || item.getId();
				return name === '__zip' ? 'Zipped files' : String(name);
			},
			isItemFolder: function (item) {
				return !emptyKids[item.getId()];
			},
			createLoadingItemData: function () {
				return { name: 'Loading…', path: '', href: '', isFolder: true };
			},
			onPrimaryAction: function (item) {
				var data = item.getItemData() || {};
				var href = hrefOf(data);
				if (href) { openFolder(href, true); }
			},
			dataLoader: {
				getItem: function (itemId) {
					if (known[itemId]) { return Promise.resolve(known[itemId]); }
					return load(parentPath(itemId)).then(function (folders) {
						var hit = folders.filter(function (f) { return f.path === itemId; })[0];
						if (!hit) {
							hit = { name: itemId.split('/').pop() || itemId, path: itemId, href: '', isFolder: true };
						}
						known[itemId] = hit;
						return hit;
					});
				},
				getChildrenWithData: function (itemId) {
					return load(itemId).then(function (folders) {
						if (itemId === '/') { rootReady = true; rootFailed = false; }
						emptyKids[itemId] = folders.length === 0;
						return folders.map(function (f) { return { id: f.path, data: f }; });
					}).catch(function () {
						if (itemId === '/') { rootFailed = true; rootReady = true; }
						emptyKids[itemId] = true;
						return [];
					});
				}
			},
			onLoadedChildren: function (itemId, ids) {
				emptyKids[itemId] = !ids || !ids.length;
				if (itemId === '/') { rootReady = true; }
			}
		});
		applyHtProps(list, tree.getContainerProps('Folders'));
		tree.setMounted(true);
		tree.rebuildTree();
		paint();
		liveTree = {
			key: key,
			el: side,
			point: point,
			sync: function (next) {
				d = next || d;
				var path = String((d && d.path) || '/');
				if (path === '') { path = '/'; }
				current = path;
				crumbs = (d && d.crumbs) || [];
				homeHref = (crumbs.length && crumbs[0].href) ? crumbs[0].href : homeHref;
				if (homeHref) { homeA.href = homeHref; }
				known['/'] = { name: 'Home', path: '/', href: homeHref, isFolder: true };
				reveal(current);
				fillTreeJump(side.querySelector('.fm-tree-jump'), current);
				// The listing just changed. Reload this folder so a new,
				// renamed, moved or deleted folder shows in the tree.
				treeReload = false;
				reloadDir(current);
				paint();
			},
			collapse: function () {
				if (!tree) { return; }
				tree.getItems().slice().reverse().forEach(function (item) {
					if (item.isFolder() && item.isExpanded() && item.getId() !== '/') {
						try { item.collapse(); } catch (e) {}
					}
				});
				paint();
			},
			destroy: function () {
				try { tree.setMounted(false); } catch (e) {}
				if (side.parentNode) { side.parentNode.removeChild(side); }
			}
		};
		return side;
	}
	var navGen = 0;
	var dropBound = false;
	function absUrl(href) {
		try { return new URL(href, win.location.href).href; } catch (e) { return ''; }
	}
	function refreshStub(html) {
		var m = String(html || '').match(/http-equiv=["']?Refresh["']?[^>]*URL=([^"'>\s]+)/i);
		return m ? m[1].replace(/&amp;/g, '&') : '';
	}
	function readListing(html) {
		var parsed = new DOMParser().parseFromString(html, 'text/html');
		var island = parsed.getElementById('kloxo-fm-data');
		var content = parsed.querySelector('.div_content');
		if (!island || !content) { return null; }
		var payload;
		try { payload = JSON.parse(island.textContent) || {}; } catch (e) { return null; }
		if (payload.panel === false) { return null; }
		var view = String(payload.view || '').toLowerCase();
		if (view && view !== 'list' && view !== 'show' && view !== 'diskspace') { return null; }
		return { parsed: parsed, island: island, content: content };
	}
	function applyListing(pack) {
		var content = contentEl();
		var host = content ? hostOf(content) : null;
		var nextHost = hostOf(pack.content);
		if (!host || !nextHost) { throw new Error('host'); }
		holdTree();
		host.textContent = '';
		Array.prototype.forEach.call(nextHost.childNodes, function (n) {
			host.appendChild(doc.importNode(n, true));
		});
		Array.prototype.forEach.call(doc.querySelectorAll('#kloxo-fm-data'), function (n) {
			if (n.parentNode) { n.parentNode.removeChild(n); }
		});
		doc.body.appendChild(doc.importNode(pack.island, true));
		var tabs = doc.querySelector('.div_tab_block');
		var nextTabs = pack.parsed.querySelector('.div_tab_block');
		if (tabs && nextTabs) {
			tabs.textContent = '';
			Array.prototype.forEach.call(nextTabs.childNodes, function (n) {
				tabs.appendChild(doc.importNode(n, true));
			});
		}
		content.classList.remove('at-fm');
		doc.documentElement.classList.remove('at-fm');
		doc.documentElement.classList.add('at-fm-page');
		run();
		if (win.AtlasChrome && typeof win.AtlasChrome.markActive === 'function') {
			try { win.AtlasChrome.markActive(); } catch (e) {}
		}
	}
	function waitSoon() {
		var main = doc.querySelector('.fm .fm-main');
		var timer = win.setTimeout(function () {
			if (main) { main.classList.add('fm-wait'); }
		}, 180);
		return function () {
			win.clearTimeout(timer);
			if (main) { main.classList.remove('fm-wait'); }
			var next = doc.querySelector('.fm .fm-main');
			if (next) { next.classList.remove('fm-wait'); }
		};
	}
	function listingUrl(gotUrl, requested) {
		var candidates = [gotUrl, requested];
		for (var i = 0; i < candidates.length; i++) {
			var href = absUrl(candidates[i] || '');
			if (!href) { continue; }
			try {
				var u = new URL(href);
				if (u.origin !== win.location.origin) { continue; }
				if (u.pathname.indexOf('display.php') < 0) { continue; }
				if (u.search.indexOf('frm_o_o') < 0) { continue; }
				return u.href;
			} catch (e) {}
		}
		var landed = data();
		var crumbs = (landed && landed.crumbs) || [];
		var last = crumbs.length ? crumbs[crumbs.length - 1] : null;
		if (last && last.href) { return absUrl(last.href); }
		return absUrl(requested || gotUrl || '');
	}
	function fetchListing(url, init) {
		var gen = ++navGen;
		var done = waitSoon();
		var opts = init || {};
		opts.credentials = 'same-origin';
		opts.headers = { Accept: 'text/html' };
		return win.fetch(url, opts).then(function (res) {
			return res.text().then(function (html) {
				return { url: res.url || url, html: html };
			});
		}).then(function (got) {
			var stub = refreshStub(got.html);
			if (stub && stub.charAt(0) === '/' && stub.charAt(1) !== '/') {
				return win.fetch(absUrl(stub), { credentials: 'same-origin', headers: { Accept: 'text/html' } }).then(function (res) {
					return res.text().then(function (html) { return { url: res.url || stub, html: html }; });
				});
			}
			return got;
		}).then(function (got) {
			if (gen !== navGen) { return; }
			var pack = readListing(got.html);
			if (!pack) {
				win.location.assign(got.url || url);
				return;
			}
			applyListing(pack);
			return listingUrl(got.url, url);
		}).catch(function () {
			if (gen === navGen) { win.location.assign(url); }
		}).then(function (finalUrl) {
			done();
			return finalUrl;
		});
	}
	function openFolder(href, push) {
		var url = absUrl(href);
		if (!url) { return; }
		var path = folderPathFromHref(url);
		if (path && liveTree && typeof liveTree.point === 'function') { liveTree.point(path); }
		fetchListing(url).then(function (finalUrl) {
			if (!finalUrl || push === false) { return; }
			try { win.history.pushState({ kloxoFm: 1 }, '', finalUrl); } catch (e) {}
		});
	}
	function pagerForm(a) {
		var form = a.closest('form');
		if (form) { return form; }
		var m = String(a.getAttribute('href') || '').match(/^javascript:([A-Za-z0-9_]+)\.submit\(\)$/);
		return (m && doc.forms[m[1]]) ? doc.forms[m[1]] : null;
	}
	function submitListingForm(form, push) {
		if (!form) { return; }
		var action = absUrl(form.getAttribute('action') || win.location.href);
		var method = String(form.getAttribute('method') || 'get').toLowerCase();
		var req;
		if (method === 'post') {
			req = fetchListing(action, { method: 'POST', body: new FormData(form) });
		} else {
			var q = new URLSearchParams(new FormData(form)).toString();
			var url = action + (action.indexOf('?') >= 0 ? '&' : '?') + q;
			req = fetchListing(url);
		}
		req.then(function (finalUrl) {
			if (!finalUrl || push === false) { return; }
			try { win.history.pushState({ kloxoFm: 1 }, '', finalUrl); } catch (e) {}
		});
	}
	function parentUp(d) {
		var path = String((d && d.path) || '');
		if (path === '' || path === '/') { return null; }
		var crumbs = (d && d.crumbs) || [];
		if (crumbs.length < 2) { return null; }
		var prev = crumbs[crumbs.length - 2];
		if (!prev || !prev.href) { return null; }
		return prev;
	}
	/* Icon help is "directory ->  dbbackup". The path after the arrow is the
	   file name, so "dbbackup" and "backup.sql.gz" must not match "up"/"back". */
	function typeWord(title) {
		var t = String(title || '').toLowerCase().replace(/\s+/g, ' ').trim();
		var arrow = t.indexOf('->');
		if (arrow >= 0) { t = t.slice(0, arrow).trim(); }
		return t;
	}
	/* extension -> [kind, label]. Labels are the short marks drawn on the icon. */
	var EXT = {
		pdf: ['pdf', 'PDF'],
		doc: ['word', 'DOC'], docx: ['word', 'DOCX'], odt: ['word', 'ODT'], rtf: ['word', 'RTF'],
		xls: ['excel', 'XLS'], xlsx: ['excel', 'XLSX'], xlsm: ['excel', 'XLSM'], ods: ['excel', 'ODS'], csv: ['excel', 'CSV'],
		ppt: ['slide', 'PPT'], pptx: ['slide', 'PPTX'], odp: ['slide', 'ODP'],
		txt: ['text', 'TXT'], text: ['text', 'TXT'], md: ['text', 'MD'], markdown: ['text', 'MD'], log: ['text', 'LOG'],
		php: ['php', 'PHP'], php3: ['php', 'PHP'], php4: ['php', 'PHP'], php5: ['php', 'PHP'], phtml: ['php', 'PHP'],
		c: ['c', 'C'], h: ['c', 'H'],
		cc: ['cpp', 'C++'], cpp: ['cpp', 'C++'], cxx: ['cpp', 'C++'], 'c++': ['cpp', 'C++'], hpp: ['cpp', 'H++'], hh: ['cpp', 'H++'], hxx: ['cpp', 'H++'],
		html: ['html', 'HTML'], htm: ['html', 'HTM'], xhtml: ['html', 'HTML'],
		css: ['css', 'CSS'], scss: ['css', 'SCSS'], sass: ['css', 'SASS'], less: ['css', 'LESS'],
		js: ['js', 'JS'], mjs: ['js', 'JS'], cjs: ['js', 'JS'], jsx: ['js', 'JSX'],
		ts: ['ts', 'TS'], tsx: ['ts', 'TSX'],
		json: ['json', 'JSON'],
		xml: ['xml', 'XML'], xsl: ['xml', 'XSL'], xslt: ['xml', 'XSL'],
		sql: ['sql', 'SQL'],
		py: ['py', 'PY'], rb: ['code', 'RB'], pl: ['code', 'PL'], pm: ['code', 'PL'],
		sh: ['sh', 'SH'], bash: ['sh', 'SH'], zsh: ['sh', 'SH'],
		java: ['code', 'JAVA'], go: ['code', 'GO'], rs: ['code', 'RS'],
		yml: ['conf', 'YAML'], yaml: ['conf', 'YAML'], ini: ['conf', 'INI'], conf: ['conf', 'CONF'],
		cfg: ['conf', 'CFG'], cnf: ['conf', 'CNF'], env: ['conf', 'ENV'], htaccess: ['conf', 'CONF'],
		zip: ['zip', 'ZIP'], jar: ['zip', 'JAR'],
		gz: ['gz', 'GZ'],
		tgz: ['zip', 'TGZ'], tar: ['zip', 'TAR'],
		bz2: ['zip', 'BZ2'], tbz: ['zip', 'TBZ'], tbz2: ['zip', 'TBZ'],
		xz: ['zip', 'XZ'], txz: ['zip', 'TXZ'],
		'7z': ['zip', '7Z'], rar: ['rar', 'RAR'],
		iso: ['zip', 'ISO'], deb: ['pkg', 'DEB'], rpm: ['pkg', 'RPM'],
		exe: ['pkg', 'EXE'], msi: ['pkg', 'MSI'], dmg: ['pkg', 'DMG'], apk: ['pkg', 'APK'],
		psd: ['image', 'PSD'], ai: ['image', 'AI'], eps: ['image', 'EPS'],
		eml: ['text', 'EML'], torrent: ['zip', 'TOR'], bat: ['sh', 'BAT'], cmd: ['sh', 'CMD'],
		png: ['image', 'PNG'], jpg: ['image', 'JPG'], jpeg: ['image', 'JPG'], gif: ['image', 'GIF'],
		webp: ['image', 'WEBP'], svg: ['image', 'SVG'], ico: ['image', 'ICO'], bmp: ['image', 'BMP'],
		tif: ['image', 'TIF'], tiff: ['image', 'TIF'], avif: ['image', 'AVIF'],
		mp3: ['audio', 'MP3'], wav: ['audio', 'WAV'], ogg: ['audio', 'OGG'], flac: ['audio', 'FLAC'], m4a: ['audio', 'M4A'], aac: ['audio', 'AAC'],
		mp4: ['video', 'MP4'], webm: ['video', 'WEBM'], mov: ['video', 'MOV'], avi: ['video', 'AVI'], mkv: ['video', 'MKV'],
		ttf: ['font', 'TTF'], otf: ['font', 'OTF'], woff: ['font', 'WOFF'], woff2: ['font', 'WOFF2'],
		sqlite: ['db', 'DB'], sqlite3: ['db', 'DB'], db: ['db', 'DB'],
		pem: ['cert', 'PEM'], crt: ['cert', 'CRT'], cer: ['cert', 'CER'], key: ['cert', 'KEY'], csr: ['cert', 'CSR']
	};
	var BARE = { readme: ['text', 'TXT'], license: ['text', 'TXT'], makefile: ['conf', 'MAKE'], dockerfile: ['conf', 'DOCK'], changelog: ['text', 'TXT'] };
	function fileExt(name) {
		var base = String(name || '').toLowerCase().split('/').pop();
		if (base === '.htaccess' || base === 'htaccess') { return 'htaccess'; }
		if (base.charAt(0) === '.' && base.indexOf('.', 1) < 0) { return base.slice(1); }
		var dot = base.lastIndexOf('.');
		if (dot <= 0 || dot === base.length - 1) { return ''; }
		return base.slice(dot + 1);
	}
	function extInfo(name) {
		var ext = fileExt(name);
		if (ext && EXT[ext]) { return EXT[ext]; }
		var bare = BARE[String(name || '').toLowerCase().split('/').pop()];
		if (bare) { return bare; }
		if (ext && /^[a-z0-9]{1,5}$/.test(ext)) { return ['file', ext.toUpperCase()]; }
		return null;
	}
	function fileLabel(kind, name) {
		if (kind === 'folder' || kind === 'up' || kind === 'trash' || kind === 'link') { return ''; }
		var info = extInfo(name);
		return info ? info[1] : '';
	}
	function xmlText(s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}
	/* Conventional colors and marks. The extension label is drawn on the icon. */
	var LOOK = {
		word: { band: '#2b579a', ink: '#2b579a', mark: 'W' },
		excel: { band: '#217346', ink: '#217346', mark: 'X' },
		slide: { band: '#c43e1c', ink: '#c43e1c', mark: 'P' },
		pdf: { band: '#d32f2f', ink: '#d32f2f', mark: 'PDF' },
		text: { band: '#5f6b7a', ink: '#5f6b7a', mark: 'TXT' },
		php: { band: '#777bb4', ink: '#4f5b93', mark: 'PHP' },
		c: { band: '#5c6bc0', ink: '#3949ab', mark: 'C' },
		cpp: { band: '#00599c', ink: '#00599c', mark: 'C++' },
		html: { band: '#e34f26', ink: '#e34f26', mark: 'HTML' },
		css: { band: '#1572b6', ink: '#1572b6', mark: 'CSS' },
		js: { band: '#f7df1e', ink: '#1c1c1c', mark: 'JS', bandInk: '#1c1c1c' },
		ts: { band: '#3178c6', ink: '#3178c6', mark: 'TS' },
		json: { band: '#5b8c2a', ink: '#3f6212', mark: '{}' },
		xml: { band: '#0e7490', ink: '#0e7490', mark: 'XML' },
		sql: { band: '#0f766e', ink: '#0f766e', mark: 'SQL' },
		py: { band: '#3776ab', ink: '#3776ab', mark: 'PY' },
		sh: { band: '#3f3f46', ink: '#3f3f46', mark: 'SH' },
		code: { band: '#4338ca', ink: '#4338ca', mark: '</>' },
		conf: { band: '#667085', ink: '#475467', mark: 'CFG' },
		image: { band: '#15803d', ink: '#15803d', mark: 'IMG' },
		audio: { band: '#7e22ce', ink: '#7e22ce', mark: 'AUD' },
		video: { band: '#be185d', ink: '#be185d', mark: 'VID' },
		font: { band: '#9f1239', ink: '#9f1239', mark: 'Aa' },
		db: { band: '#0369a1', ink: '#0369a1', mark: 'DB' },
		cert: { band: '#a16207', ink: '#a16207', mark: 'KEY' },
		pkg: { band: '#9a3412', ink: '#9a3412', mark: 'PKG' },
		zip: { band: '#c2410c', ink: '#c2410c', mark: 'ZIP' },
		rar: { band: '#6d28d9', ink: '#6d28d9', mark: 'RAR' },
		gz: { band: '#1d4ed8', ink: '#1d4ed8', mark: 'GZ' },
		file: { band: '#667085', ink: '#667085', mark: '' }
	};
	function fileIcon(kind, name) {
		var look = LOOK[kind] || LOOK.file;
		var label = fileLabel(kind, name) || look.mark || '';
		var bandInk = look.bandInk || '#ffffff';
		var size = label.length > 4 ? 6.2 : (label.length > 3 ? 6.8 : (label.length > 2 ? 7.4 : 8.2));
		var archive = kind === 'zip' || kind === 'rar' || kind === 'gz';
		var glyph = (!archive && look.mark && look.mark.length <= 2)
			? '<text x="16" y="20.5" text-anchor="middle" fill="' + look.ink + '" font-size="12" font-weight="700" font-family="Inter, sans-serif">' + xmlText(look.mark) + '</text>'
			: '';
		var body = archive
			? '<rect x="6" y="2" width="20" height="40" rx="3" fill="#fff" stroke="#d0d5dd"/>'
				+ '<rect x="13.2" y="6" width="5.6" height="3.2" rx=".6" fill="' + look.ink + '"/>'
				+ '<rect x="13.2" y="10.4" width="5.6" height="3.2" rx=".6" fill="#fff" stroke="' + look.ink + '"/>'
				+ '<rect x="13.2" y="14.8" width="5.6" height="3.2" rx=".6" fill="' + look.ink + '"/>'
				+ '<rect x="13.2" y="19.2" width="5.6" height="3.2" rx=".6" fill="#fff" stroke="' + look.ink + '"/>'
			: '<path d="M7 2h13.2L29 10.2V40a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2z" fill="#fff" stroke="#d0d5dd"/>'
				+ '<path d="M20.2 2v6.4A1.8 1.8 0 0 0 22 10.2H29" fill="#eef2f6" stroke="#d0d5dd"/>'
				+ glyph;
		return '<svg class="fm-ic fm-fic" viewBox="0 0 32 44" aria-hidden="true">'
			+ body
			+ '<rect x="5" y="30.5" width="22" height="10" rx="1.5" fill="' + look.band + '"/>'
			+ '<text x="16" y="38" text-anchor="middle" fill="' + bandInk + '" font-size="' + size + '" font-weight="700" font-family="Inter, sans-serif">' + xmlText(label) + '</text>'
			+ '</svg>';
	}
	function fileKind(title, name) {
		var t = typeWord(title);
		var n = (name || '').toLowerCase();
		if (t === 'previous' || t === 'back' || n === '..') { return 'up'; }
		if (t === 'trash' || n === '.trash') { return 'trash'; }
		if (/dir|folder/.test(t)) { return 'folder'; }
		if (/link/.test(t)) { return 'link'; }
		var info = extInfo(name);
		if (info) { return info[0]; }
		if (t === 'gz' || /\.gz$/.test(n)) { return 'gz'; }
		if (t === 'rar' || /\.rar$/.test(n)) { return 'rar'; }
		if (/^(zip|tgz|tbz2|tbz|tar|bz2|xz|txz|p7z)$/.test(t)) { return 'zip'; }
		if (t === 'file_(html)' || t.indexOf('html') >= 0) { return 'html'; }
		if (/image/.test(t)) { return 'image'; }
		return 'file';
	}
	function scrapeRows() {
		var out = [];
		Array.prototype.forEach.call(doc.querySelectorAll('tr[id^="tr"]'), function (tr) {
			var cb = tr.querySelector('input[type="checkbox"]');
			if (!cb) { return; }
			var tds = tr.querySelectorAll('td.collist');
			var nameA = null, permA = null, ownA = null, renA = null, dnA = null;
			Array.prototype.forEach.call(tr.querySelectorAll('a.insidelist[href]'), function (a) {
				var h = a.getAttribute('href') || '';
				var lab = clean(a.textContent);
				if (/frm_subaction=perm|sa=perm/.test(h)) { permA = a; }
				else if (/frm_subaction=own|sa=own/.test(h)) { ownA = a; }
				else if (/frm_subaction=rename|sa=rename/.test(h)) { renA = a; }
				else if (/frm_subaction=download|sa=download/.test(h)) { dnA = a; }
				else if (lab && !nameA) { nameA = a; }
			});
			var title = '';
			var ico = tr.querySelector('.kloxo-ri[title]') || tr.querySelector('[title]');
			if (ico) { title = ico.getAttribute('title') || ''; }
			var size = '', mtime = '', owner = '', mode = '', pct = '';
			var cells = Array.prototype.slice.call(tds);
			var ni = -1;
			if (nameA) {
				var after = nameA.closest('td');
				ni = after ? cells.indexOf(after) : -1;
			}
			if (ni >= 2) {
				var before = clean((cells[ni - 1] || {}).textContent || '');
				var before2 = ni >= 3 ? clean((cells[ni - 2] || {}).textContent || '') : '';
				if (/%/.test(before) && /[0-9]/.test(before)) {
					pct = before;
					size = before2;
				} else {
					size = before;
					if (!/[0-9]/.test(size) && /[0-9]/.test(before2)) { size = before2; }
				}
			}
			cells.forEach(function (td) {
				var s = clean(td.textContent);
				if (/%/.test(s) && /[0-9]/.test(s) && !pct) { pct = s; }
				if (/\d{4}[\/-]\d{1,2}[\/-]\d{1,2}/.test(s) && !mtime) { mtime = s; }
				if (/^[A-Za-z0-9._-]+:[A-Za-z0-9._-]+$/.test(s) && !owner) { owner = s; }
				if ((/^[r-][w-][xsStT-]{7,9}$/.test(s) || /^[0-7]{3,4}$/.test(s)) && !mode) { mode = s; }
			});
			if (!mode && permA) { mode = clean(permA.textContent); }
			var name = nameA ? clean(nameA.textContent) : (cb.value || '').split('/').pop();
			out.push({
				id: cb.value,
				cb: cb,
				tr: tr,
				name: name,
				href: nameA ? nameA.getAttribute('href') : '',
				kind: fileKind(title, name),
				title: title,
				size: size,
				mtime: mtime,
				owner: owner,
				mode: mode,
				pct: pct,
				permHref: permA ? permA.getAttribute('href') : '',
				ownHref: ownA ? ownA.getAttribute('href') : (permA ? String(permA.getAttribute('href') || '').replace(/sa=perm/, 'sa=own').replace(/subaction=perm/, 'subaction=own') : ''),
				renameHref: renA ? renA.getAttribute('href') : '',
				downloadHref: dnA ? dnA.getAttribute('href') : '',
				disabled: !!cb.disabled
			});
		});
		return out;
	}
	function toolBlob(node) {
		var form = node.closest ? node.closest('form') : null;
		var title = node.getAttribute('title') || '';
		if (!title && node.parentNode && node.parentNode.getAttribute) {
			title = node.parentNode.getAttribute('title') || '';
		}
		return {
			h: ((node.getAttribute('href') || '') + ' ' + (form ? (form.getAttribute('action') || '') : '')).toLowerCase(),
			t: (title || clean(node.textContent) || '').toLowerCase()
		};
	}
	function toolMap() {
		var map = {};
		function take(node) {
			var b = toolBlob(node);
			var h = b.h;
			var t = b.t;
			if (/toggle_dot/.test(h) || /hidden/.test(t)) { map.dot = map.dot || node; }
			else if (/newdir/.test(h) || t === 'new dir') { map.newdir = map.newdir || node; }
			else if (/newfile/.test(h) || t === 'new file') { map.newfile = map.newfile || node; }
			else if ((/subaction=copy(?:&|$)/.test(h) || /sa=copy(?:&|$)/.test(h) || t === 'copy') && !/cut/.test(h)) { map.copy = map.copy || node; }
			else if (/subaction=cut(?:&|$)/.test(h) || /sa=cut(?:&|$)/.test(h) || t === 'cut') { map.cut = map.cut || node; }
			else if (/paste/.test(h) || t === 'paste') {
				if (node.tagName === 'A' || !map.paste) { map.paste = node.tagName === 'A' ? node : (map.paste || node); }
			}
			else if (/filedelete/.test(h) && !/filerealdelete/.test(h)) { map.trash = map.trash || node; }
			else if (/filerealdelete/.test(h) || /remove/.test(t) || t === 'delete') { map.remove = map.remove || node; }
			else if (/zip_file/.test(h) || t === 'zip') { map.zip = map.zip || node; }
			else if (/refresh|hardrefresh/.test(h) || t === 'refresh') { map.refresh = map.refresh || node; }
		}
		Array.prototype.forEach.call(doc.querySelectorAll('.div_showhide a.button, .div_showhide a[href], form[name^="formffile_"] a.button'), take);
		Array.prototype.forEach.call(doc.querySelectorAll('.div_showhide span.button, form[name^="formffile_"] span.button'), function (node) {
			if (!map.paste && /paste/i.test(node.textContent || '')) { take(node); }
		});
		Array.prototype.forEach.call(doc.querySelectorAll('a.button'), function (a) {
			if (/refresh/i.test(a.getAttribute('title') || a.textContent || '')) { map.refresh = map.refresh || a; }
		});
		return map;
	}
	function clickLegacy(a) { if (a) { a.click(); } }

	var rowMenu = null;
	var menuClickGuard = false;
	doc.addEventListener('click', function () {
		menuClickGuard = false;
	}, false);
	function closeRowMenu() {
		if (!rowMenu) { return; }
		if (rowMenu.row) { rowMenu.row.classList.remove('fm-menu-open'); }
		if (rowMenu.more && rowMenu.more !== rowMenu.row) { rowMenu.more.setAttribute('aria-expanded', 'false'); }
		if (rowMenu.acts && rowMenu.items) {
			rowMenu.items.forEach(function (a) {
				if (a && rowMenu.acts) { rowMenu.acts.appendChild(a); }
			});
		}
		if (rowMenu.el && rowMenu.el.parentNode) { rowMenu.el.parentNode.removeChild(rowMenu.el); }
		if (rowMenu.onDoc) { doc.removeEventListener('pointerdown', rowMenu.onDoc, true); }
		if (rowMenu.onKey) { doc.removeEventListener('keydown', rowMenu.onKey, true); }
		if (rowMenu.onWin) { win.removeEventListener('resize', rowMenu.onWin); }
		rowMenu = null;
	}
	function placeRowMenu(menu, anchor, at) {
		var box = anchor.getBoundingClientRect();
		var x = at ? at.x : box.right - menu.offsetWidth;
		var y = at ? at.y : box.top - menu.offsetHeight - 4;
		if (!at) { y = Math.max(8, y); }
		if (at && x + menu.offsetWidth > win.innerWidth - 8) { x = at.x - menu.offsetWidth; }
		if (at && y + menu.offsetHeight > win.innerHeight - 8) { y = at.y - menu.offsetHeight; }
		var maxX = Math.max(8, win.innerWidth - menu.offsetWidth - 8);
		var maxY = Math.max(8, win.innerHeight - menu.offsetHeight - 8);
		menu.style.left = Math.min(Math.max(8, x), maxX) + 'px';
		menu.style.top = Math.min(Math.max(8, y), maxY) + 'px';
	}
	function openRowMenu(anchor, row, acts, items, at) {
		closeRowMenu();
		if (!items || !items.length) { return; }
		var menu = el('div', 'fm-menu');
		menu.setAttribute('role', 'menu');
		menu.setAttribute('aria-label', 'Actions for ' + ((row._row && row._row.name) || 'item'));
		items.forEach(function (a) {
			a.setAttribute('role', 'menuitem');
			var tip = (a.getAttribute('title') || a.textContent || '').replace(/\s+/g, ' ').trim();
			if (tip) {
				a.setAttribute('data-at-tip', tip);
				a.setAttribute('aria-label', tip);
				a.removeAttribute('title');
			}
			menu.appendChild(a);
		});
		doc.body.appendChild(menu);
		placeRowMenu(menu, anchor, at);
		row.classList.add('fm-menu-open');
		if (anchor && anchor !== row) { anchor.setAttribute('aria-expanded', 'true'); }
		var onDoc = function (ev) {
			if (menu.contains(ev.target)) { return; }
			closeRowMenu();
			menuClickGuard = true;
		};
		if (doc.documentElement.getAttribute('data-kloxo-atlas-menu-dismiss') !== '1') {
			doc.documentElement.setAttribute('data-kloxo-atlas-menu-dismiss', '1');
			doc.addEventListener('pointerdown', function (ev) {
				if (!rowMenu || !rowMenu.el) { return; }
				if (rowMenu.el.contains(ev.target)) { return; }
				closeRowMenu();
				menuClickGuard = true;
			}, true);
		}
		var onKey = function (ev) {
			if (ev.key !== 'Escape') { return; }
			closeRowMenu();
			if (anchor && typeof anchor.focus === 'function') { anchor.focus(); }
		};
		var onWin = function () { closeRowMenu(); };
		rowMenu = { el: menu, row: row, acts: acts, items: items, more: anchor, onDoc: onDoc, onKey: onKey, onWin: onWin };
		doc.addEventListener('pointerdown', onDoc, true);
		doc.addEventListener('keydown', onKey, true);
		win.addEventListener('resize', onWin);
		var first = menu.querySelector('a');
		if (first) { first.focus(); }
	}

	function crumbLabel(name) {
		if (name === '/' || name === '' || name === 'Home') { return 'Home'; }
		if (name === '__zip') { return 'Zipped files'; }
		return name;
	}
	function formatUsage(bytes) {
		bytes = Number(bytes);
		if (!isFinite(bytes) || bytes < 0) { return '—'; }
		if (bytes < 1024) { return Math.round(bytes) + ' B'; }
		var units = ['KB', 'MB', 'GB', 'TB'];
		var n = bytes / 1024;
		var i = 0;
		while (n >= 1024 && i < units.length - 1) {
			n /= 1024;
			i += 1;
		}
		return n.toFixed(1) + ' ' + units[i];
	}
	function folderUsagePath(crumbs, d) {
		if (crumbs && crumbs.length) {
			return cleanFolderPath(crumbs[crumbs.length - 1].path || '/') || '/';
		}
		return cleanFolderPath(d && d.path ? d.path : '/') || '/';
	}
	function paintFolderUsage(hero, text) {
		if (!hero) { return; }
		var chip = hero.querySelector('.fm-chip-size b');
		if (chip) { chip.textContent = text; }
	}
	function requestFolderUsage(hero, path, count) {
		path = cleanFolderPath(path) || '/';
		var key = path + ':' + String(count == null ? '' : count);
		if (requestFolderUsage.key === key && requestFolderUsage.text) {
			paintFolderUsage(hero, requestFolderUsage.text);
			return;
		}
		var seq = (requestFolderUsage.seq || 0) + 1;
		requestFolderUsage.seq = seq;
		requestFolderUsage.key = key;
		paintFolderUsage(hero, requestFolderUsage.path === path && requestFolderUsage.text ? requestFolderUsage.text : '…');
		fetch('/theme/lbin/file-usage.php?path=' + encodeURIComponent(path), {
			credentials: 'same-origin',
			headers: { Accept: 'application/json' }
		}).then(function (res) {
			return res.json();
		}).then(function (info) {
			if (seq !== requestFolderUsage.seq) { return; }
			requestFolderUsage.path = path;
			requestFolderUsage.text = info && info.ok ? formatUsage(info.bytes) : '—';
			paintFolderUsage(doc.querySelector('.fm-hero') || hero, requestFolderUsage.text);
		}).catch(function () {
			if (seq !== requestFolderUsage.seq) { return; }
			requestFolderUsage.text = '—';
			paintFolderUsage(doc.querySelector('.fm-hero') || hero, '—');
		});
	}
	function folderCard(d, crumbs, count, gator) {
		var hero = el('div', 'fm-hero fm-hero-list');
		hero.appendChild(el('div', 'fm-badge fm-badge-folder', svg('folder', 'fm-ic')));
		var ht = el('div', 'fm-hero-txt');
		var title = crumbs.length ? crumbs[crumbs.length - 1].name : (d.path || 'Files');
		if (title === '/' || title === '' || (crumbs.length < 2 && (title === 'Home' || title === '/'))) {
			title = d.parent ? d.parent : 'Home';
		}
		if (title === '__zip') { title = 'Zipped files'; }
		ht.appendChild(txt('h2', null, title));
		var crumb = el('nav', 'fm-crumbs');
		crumb.setAttribute('aria-label', 'Path');
		if (crumbs.length) {
			crumbs.forEach(function (c, i) {
				if (i) { crumb.appendChild(txt('span', 'fm-cr-s', '/')); }
				var lab = crumbLabel(c.name);
				if (i < crumbs.length - 1 && (c.href || gator)) {
					var a = el('a', gator ? 'fm-cr fm-cr-gator' : 'fm-cr');
					a.href = gator ? '#' : c.href;
					a.setAttribute('data-kloxo-nobusy', '');
					if (gator) { a.setAttribute('data-fm-path', c.path || '/'); }
					a.textContent = lab;
					crumb.appendChild(a);
				} else {
					crumb.appendChild(txt('span', 'fm-cr fm-cr-now', lab));
				}
			});
		} else {
			crumb.appendChild(txt('span', 'fm-cr fm-cr-now', title || d.path || '/'));
		}
		ht.appendChild(crumb);
		hero.appendChild(ht);
		var chips = el('div', 'fm-chips');
		function chip(lab, val, on) {
			var c = el('div', 'fm-chip' + (on ? ' fm-on' : ''));
			c.appendChild(txt('em', null, lab));
			c.appendChild(txt('b', null, String(val)));
			chips.appendChild(c);
		}
		chip('Items', count, count > 0);
		if (!gator) {
			var sizeChip = el('div', 'fm-chip fm-chip-size');
			sizeChip.appendChild(txt('em', null, 'Size'));
			sizeChip.appendChild(txt('b', null, '…'));
			chips.appendChild(sizeChip);
		}
		if (!gator && (d.base === '__zip' || /\/__zip$/.test(String(d.path || '')))) {
			chip('Folder', '__zip', true);
		}
		if (!gator && d.clip && d.clip.names && d.clip.names.length) {
			chip(d.clip.action === 'cut' ? 'Cut' : 'Copied', d.clip.names.length, true);
		}
		hero.appendChild(chips);
		return hero;
	}
	function gatorCrumbs(frameDoc) {
		var links = frameDoc.querySelectorAll('#breadcrumb a, .breadcrumb a');
		var crumbs = [];
		Array.prototype.forEach.call(links, function (a) {
			var path = a.getAttribute('data-path') || '/';
			var name = clean(a.textContent) || 'Home';
			crumbs.push({ name: name, path: path, href: '#' });
		});
		if (!crumbs.length) {
			crumbs.push({ name: 'Home', path: '/', href: '#' });
		}
		return crumbs;
	}
	function gatorVisibleRows(frameDoc) {
		return Array.prototype.filter.call(frameDoc.querySelectorAll('.file-table tbody tr'), function (row) {
			if (row.hidden || row.classList.contains('is-back') || row.classList.contains('kloxo-undo-row')) { return false; }
			return gatorEntryName(row) !== '.trash';
		});
	}
	function gatorCount(frameDoc) {
		return gatorVisibleRows(frameDoc).length;
	}
	function paintGatorListingCount(frameDoc) {
		var el = frameDoc.querySelector('.listing-count');
		if (!el) { return; }
		var rows = gatorVisibleRows(frameDoc);
		var picked = rows.filter(function (row) {
			var box = row.querySelector('input[type="checkbox"]');
			return !!(box && box.checked);
		}).length;
		var text = 'Selected: ' + picked + ' of ' + rows.length;
		if (el.textContent !== text) { el.textContent = text; }
	}
	function cleanFolderPath(path) {
		path = String(path || '');
		if (path.charAt(0) !== '/' || path.length > 1024 || path.indexOf('..') !== -1 || path.indexOf('\\') !== -1 || path.indexOf('\0') !== -1) {
			return '';
		}
		return path;
	}
	function activeGatorPath() {
		var frame = doc.querySelector('iframe.fm-gator-frame');
		if (!frame) { return ''; }
		var frameDoc = null;
		try { frameDoc = frame.contentDocument; } catch (e) { frameDoc = null; }
		if (!frameDoc) { return ''; }
		var crumbs = gatorCrumbs(frameDoc);
		var path = crumbs.length ? cleanFolderPath(crumbs[crumbs.length - 1].path || '/') : '';
		if (path) { return path; }
		try {
			var hash = String(frame.contentWindow.location.hash || '').replace(/^#/, '');
			return cleanFolderPath(hash ? decodeURIComponent(hash) : '/');
		} catch (e2) {
			return '';
		}
	}
	function withFolderPath(href, path) {
		path = cleanFolderPath(path);
		if (!href || !path) { return href; }
		var url;
		try { url = new URL(href, win.location.href); } catch (e) { return href; }
		var last = -1;
		url.searchParams.forEach(function (value, key) {
			var match = /^frm_o_o\[(\d+)\]\[class\]$/.exec(key);
			if (match && value === 'ffile') { last = parseInt(match[1], 10); }
		});
		if (last >= 0) {
			url.searchParams.set('frm_o_o[' + last + '][nname]', path);
		} else if (url.searchParams.get('l[class]') === 'ffile' || url.searchParams.has('l[nname]')) {
			url.searchParams.set('l[class]', 'ffile');
			url.searchParams.set('l[nname]', path);
		} else {
			return href;
		}
		return url.pathname + url.search + url.hash;
	}
	function isUploadHref(href) {
		return /(?:^|[?&])(?:frm_subaction|sa)=upload(?:_s)?(?:&|$)/.test(String(href || ''));
	}
	function syncUploadTab(path) {
		path = cleanFolderPath(path);
		if (!path) { return; }
		Array.prototype.forEach.call(doc.querySelectorAll('.fm-seg a'), function (a) {
			var href = a.getAttribute('href') || '';
			if (!isUploadHref(href) && !a.getAttribute('data-fm-upload-base')) { return; }
			if (!a.getAttribute('data-fm-upload-base')) {
				a.setAttribute('data-fm-upload-base', href);
			}
			a.setAttribute('href', withFolderPath(a.getAttribute('data-fm-upload-base'), path));
		});
	}
	function openListedFolder(frame, d) {
		var path = cleanFolderPath(d && d.path ? d.path : '/');
		if (!path || path === '/') { return; }
		var tries = 0;
		function go() {
			tries += 1;
			var frameDoc = null;
			try { frameDoc = frame.contentDocument; } catch (e) { frameDoc = null; }
			if (frameDoc && frameDoc.querySelector('.file-table')) {
				try {
					var hash = String(frame.contentWindow.location.hash || '').replace(/^#/, '');
					if (hash !== path) { frame.contentWindow.location.hash = path; }
				} catch (e2) {}
				return;
			}
			if (tries < 40) { win.setTimeout(go, 100); }
		}
		go();
	}
	function openGatorPath(path) {
		var frame = doc.querySelector('iframe.fm-gator-frame');
		if (!frame) { return; }
		var frameDoc = null;
		try { frameDoc = frame.contentDocument; } catch (e) { frameDoc = null; }
		if (!frameDoc) { return; }
		var link = frameDoc.querySelector('#breadcrumb a[data-path="' + String(path).replace(/"/g, '') + '"]');
		if (link) { link.click(); return; }
		try {
			frame.contentWindow.location.hash = path === '/' ? '' : path;
		} catch (e2) {}
	}
	function gatorShown(node) {
		if (!node || node.hidden || (node.classList && node.classList.contains('hidden'))) { return false; }
		var style = node.ownerDocument.defaultView.getComputedStyle(node);
		return style.display !== 'none' && style.visibility !== 'hidden';
	}
	function gatorBlock(node) {
		if (!gatorShown(node)) { return 0; }
		var box = Math.ceil(node.getBoundingClientRect().height);
		var clip = node.ownerDocument.defaultView.getComputedStyle(node).overflowY;
		// A clipped list can be shorter than its rows, so scrollHeight is the
		// full listing. A visible overflow is the search results hanging
		// under the path bar; counting that height stretches the frame.
		if (clip === 'auto' || clip === 'scroll' || clip === 'hidden' || clip === 'clip') {
			return Math.max(node.scrollHeight || 0, box);
		}
		return box > 0 ? box : (node.scrollHeight || 0);
	}
	function gatorListFloor(frameDoc) {
		var table = frameDoc.querySelector('.file-table');
		var head = table ? table.querySelector('thead') : null;
		var row = null;
		var rows = frameDoc.querySelectorAll('.file-table tbody tr');
		for (var i = 0; i < rows.length; i++) {
			if (gatorShown(rows[i])) { row = rows[i]; break; }
		}
		var headH = head ? head.getBoundingClientRect().height : 0;
		var rowH = row ? row.getBoundingClientRect().height : 28;
		if (!(rowH > 0)) { rowH = 28; }
		return Math.ceil(headH + (10 * rowH));
	}
	function fitListFloor(frameDoc) {
		var area = frameDoc.querySelector('.file-area');
		var table = frameDoc.querySelector('.file-table');
		if (!area || !table) { return; }
		// Measure the natural row height before the floor is applied.
		table.style.minHeight = '';
		area.style.removeProperty('min-height');
		var floor = gatorListFloor(frameDoc);
		var pager = frameDoc.querySelector('.kloxo-fg-pager');
		if (pager && area.contains(pager) && gatorShown(pager)) {
			floor += Math.ceil(pager.getBoundingClientRect().height);
		}
		// The panel stylesheet sets min-height: 0 !important so the old
		// locked frame could shrink. The floor has to win over that rule.
		if (area.style.getPropertyValue('min-height') !== floor + 'px') {
			area.style.setProperty('min-height', floor + 'px', 'important');
		}
	}
	function gatorListingHeight(frameDoc) {
		var card = frameDoc.querySelector('.browser-card');
		var area = frameDoc.querySelector('.file-area');
		var height = 0;
		if (card) {
			Array.prototype.forEach.call(card.children, function (child) {
				if (child.classList && child.classList.contains('browser-body')) { return; }
				height += gatorBlock(child);
			});
		}
		var list = area ? gatorBlock(area) : 0;
		var table = frameDoc.querySelector('.file-table');
		if (table) { list = Math.max(list, gatorBlock(table)); }
		var pager = frameDoc.querySelector('.kloxo-fg-pager');
		if (pager && area && !area.contains(pager)) { list += gatorBlock(pager); }
		height += list;
		return height;
	}
	function treeColumnOpen(frameDoc) {
		var tree = frameDoc.querySelector('#tree-panel');
		var narrow = frameDoc.defaultView.matchMedia && frameDoc.defaultView.matchMedia('(max-width: 720px)').matches;
		return tree && !narrow && gatorShown(tree) ? tree : null;
	}
	function fitTreeColumn(frameDoc, height) {
		var tree = frameDoc.querySelector('#tree-panel');
		if (!tree) { return; }
		if (!treeColumnOpen(frameDoc)) {
			tree.style.height = '';
			return;
		}
		if (height > 0 && tree.style.height !== height + 'px') {
			tree.style.height = height + 'px';
		}
	}
	function gatorFrameChrome(frame) {
		var style = win.getComputedStyle(frame);
		// The frame is border-box, so the height has to include the border.
		// Without those pixels the listing is a couple of pixels taller than
		// the frame and a vertical scrollbar appears beside the rows.
		if (!style || style.boxSizing !== 'border-box') { return 0; }
		return Math.ceil((parseFloat(style.borderTopWidth) || 0) + (parseFloat(style.borderBottomWidth) || 0) + (parseFloat(style.paddingTop) || 0) + (parseFloat(style.paddingBottom) || 0));
	}
	function filePaneBottom() {
		var dock = doc.querySelector('.at-dock');
		if (dock) {
			var top = dock.getBoundingClientRect().top;
			if (top > 80) { return top - 16; }
		}
		return win.innerHeight - 24;
	}
	function fitFilePane(node) {
		if (!node) { return; }
		var top = node.getBoundingClientRect().top;
		if (top < 1) { return; }
		var next = Math.max(280, Math.floor(filePaneBottom() - top));
		var want = next + 'px';
		if (node.style.height !== want) { node.style.height = want; }
		if (node.style.minHeight !== want) { node.style.minHeight = want; }
	}
	function fitGatorFrame(frame) {
		// Size the frame to the page container. FileGator then fills that
		// viewport with 100dvh, and the folder tree scrolls inside it.
		// Do not measure the listing: that used to resize the iframe on
		// every paint and keep the layout moving.
		fitFilePane(frame);
	}
	function treeJumpPath(raw) {
		var path = String(raw || '').trim().replace(/\\/g, '/');
		if (!path || path === '/') { return '/'; }
		if (path.charAt(0) !== '/') { path = '/' + path; }
		path = path.replace(/\/+/g, '/');
		if (path.length > 1) { path = path.replace(/\/$/, ''); }
		if (path.length > 1024 || path.indexOf('..') !== -1 || path.indexOf('\0') !== -1) { return ''; }
		return path;
	}
	function treeJumpLabel(path) {
		path = String(path || '/');
		return path === '/' ? '/' : path.replace(/^\//, '');
	}
	function fillTreeJump(bar, path) {
		var input = bar ? bar.querySelector('.fm-tree-path, .kloxo-tree-path') : null;
		if (!input || (input.ownerDocument && input.ownerDocument.activeElement === input)) { return; }
		input.value = treeJumpLabel(path);
	}
	function makeTreeJump(hostDoc, onHome, onGo, onCollapse) {
		var bar = hostDoc.createElement('div');
		bar.className = hostDoc === doc ? 'fm-tree-jump' : 'kloxo-tree-jump';
		var row = hostDoc.createElement('div');
		row.className = hostDoc === doc ? 'fm-tree-jump-row' : 'kloxo-tree-jump-row';
		var home = hostDoc.createElement('button');
		home.type = 'button';
		home.className = hostDoc === doc ? 'fm-tree-homebtn' : 'kloxo-tree-homebtn';
		home.setAttribute('aria-label', 'Home');
		home.title = 'Home';
		var input = hostDoc.createElement('input');
		input.type = 'text';
		input.className = hostDoc === doc ? 'fm-tree-path' : 'kloxo-tree-path';
		input.setAttribute('aria-label', 'Folder path');
		input.spellcheck = false;
		var go = hostDoc.createElement('button');
		go.type = 'button';
		go.className = hostDoc === doc ? 'fm-tree-go' : 'kloxo-tree-go';
		go.textContent = 'Go';
		var collapse = hostDoc.createElement('button');
		collapse.type = 'button';
		collapse.className = hostDoc === doc ? 'fm-tree-collapse' : 'kloxo-tree-collapse';
		collapse.textContent = 'Collapse All';
		function jump() {
			var path = treeJumpPath(input.value);
			if (!path) { return; }
			onGo(path);
		}
		home.addEventListener('click', function () { onHome(); });
		go.addEventListener('click', jump);
		input.addEventListener('keydown', function (ev) {
			if (ev.key === 'Enter') { ev.preventDefault(); jump(); }
		});
		collapse.addEventListener('click', function () { onCollapse(); });
		row.appendChild(home);
		row.appendChild(input);
		row.appendChild(go);
		bar.appendChild(row);
		bar.appendChild(collapse);
		return bar;
	}
	function gatorCollapseAll(frameDoc) {
		var toggles = Array.prototype.slice.call(frameDoc.querySelectorAll('#tree-panel .tree-toggle[aria-expanded="true"]'));
		for (var i = toggles.length - 1; i >= 0; i--) {
			var row = toggles[i].parentNode;
			var name = row && row.querySelector ? row.querySelector('.tree-name') : null;
			if (name && name.getAttribute('data-path') === '/') { continue; }
			toggles[i].click();
		}
	}
	function gatorGoPath(frameDoc, path) {
		var winFrame = frameDoc.defaultView;
		if (!winFrame) { return; }
		winFrame.location.hash = '#' + path;
	}
	function paintGatorTreeJump(frameDoc) {
		var panel = frameDoc.querySelector('#tree-panel');
		if (!panel) { return; }
		var bar = panel.querySelector('#kloxo-tree-jump');
		if (!bar) {
			bar = makeTreeJump(frameDoc, function () {
				gatorGoPath(frameDoc, '/');
			}, function (path) {
				gatorGoPath(frameDoc, path);
			}, function () {
				gatorCollapseAll(frameDoc);
			});
			bar.id = 'kloxo-tree-jump';
			var body = panel.querySelector('.tree-panel-body');
			if (body) { panel.insertBefore(bar, body); }
			else { panel.insertBefore(bar, panel.firstChild); }
		}
		var crumbs = gatorCrumbs(frameDoc);
		fillTreeJump(bar, crumbs.length ? crumbs[crumbs.length - 1].path : '/');
	}
	var TREE_W_KEY = 'kloxo-fm-tree-w';
	var TREE_W_MIN = 140;
	var TREE_W_MAX = 520;
	var treeResizeDrag = false;
	function readTreeWidth() {
		try {
			var n = parseInt(win.localStorage.getItem(TREE_W_KEY), 10);
			if (n >= TREE_W_MIN && n <= TREE_W_MAX) { return n; }
		} catch (e) {}
		return 0;
	}
	function saveTreeWidth(n) {
		try { win.localStorage.setItem(TREE_W_KEY, String(n)); } catch (e) {}
	}
	function clampTreeWidth(n, room) {
		var hi = Math.max(TREE_W_MIN, Math.min(TREE_W_MAX, (room || TREE_W_MAX) - 240));
		return Math.max(TREE_W_MIN, Math.min(hi, Math.round(n)));
	}
	function gatorTreeNarrow(frameDoc) {
		return !!(frameDoc && frameDoc.defaultView && frameDoc.defaultView.matchMedia && frameDoc.defaultView.matchMedia('(max-width: 720px)').matches);
	}
	function gatorTreePref() {
		try { return win.localStorage.getItem('filegator.tree'); } catch (e) { return null; }
	}
	function ensureGatorTreePref() {
		// FileGator 8.2.0 keeps the folder tree closed until filegator.tree is
		// "open". A first visit never builds the tree, and the embed used to
		// keep the empty sidebar on screen.
		try {
			if (win.localStorage.getItem('filegator.tree') == null) {
				win.localStorage.setItem('filegator.tree', 'open');
			}
		} catch (e) {}
	}
	function ensureGatorTreeBuilt(frameDoc) {
		if (!frameDoc || gatorTreeNarrow(frameDoc) || gatorTreePref() === 'closed') { return; }
		var panel = frameDoc.querySelector('#tree-panel');
		var body = frameDoc.querySelector('#tree-panel-body');
		var btn = frameDoc.querySelector('#btn-tree');
		if (!panel || !body || !btn || btn.classList.contains('hidden')) { return; }
		if (body.childElementCount > 0 || !panel.classList.contains('hidden')) { return; }
		if (panel.getAttribute('data-kloxo-tree-open') === '1') { return; }
		panel.setAttribute('data-kloxo-tree-open', '1');
		btn.click();
	}
	function applyGatorTreeWidth(frameDoc) {
		var tree = frameDoc ? frameDoc.querySelector('#tree-panel') : null;
		var width = readTreeWidth();
		if (!tree || treeResizeDrag) { return; }
		if (gatorTreeNarrow(frameDoc)) {
			tree.style.flex = '';
			tree.style.width = '';
			tree.style.maxWidth = '';
			return;
		}
		if (!width) { return; }
		var room = frameDoc.documentElement.clientWidth || 0;
		width = clampTreeWidth(width, room);
		tree.style.flex = '0 0 ' + width + 'px';
		tree.style.width = width + 'px';
		tree.style.maxWidth = 'none';
	}
	function applyAtlasTreeWidth(body) {
		var width = readTreeWidth();
		if (!body || !width || treeResizeDrag) { return; }
		width = clampTreeWidth(width, body.clientWidth || 0);
		body.style.setProperty('--fm-tree-w', width + 'px');
	}
	function bindTreeResize(hostDoc, tree, body, isGator) {
		if (!hostDoc || !tree || tree.getAttribute('data-kloxo-tree-resize') === '1') { return; }
		tree.setAttribute('data-kloxo-tree-resize', '1');
		var handle = hostDoc.createElement('div');
		handle.className = isGator ? 'kloxo-tree-resize' : 'fm-tree-resize';
		handle.setAttribute('role', 'separator');
		handle.setAttribute('aria-orientation', 'vertical');
		handle.setAttribute('aria-label', 'Resize folders');
		handle.tabIndex = 0;
		tree.appendChild(handle);
		function room() {
			if (isGator) { return hostDoc.documentElement.clientWidth || 0; }
			return body ? body.clientWidth : 0;
		}
		function setWidth(next, persist) {
			var width = clampTreeWidth(next, room());
			if (isGator) {
				tree.style.flex = '0 0 ' + width + 'px';
				tree.style.width = width + 'px';
				tree.style.maxWidth = 'none';
			} else if (body) {
				body.style.setProperty('--fm-tree-w', width + 'px');
			}
			handle.setAttribute('aria-valuenow', String(width));
			if (persist) { saveTreeWidth(width); }
			return width;
		}
		function startWidth() {
			return Math.round(tree.getBoundingClientRect().width) || readTreeWidth() || (isGator ? 224 : 190);
		}
		handle.addEventListener('pointerdown', function (ev) {
			if (ev.button != null && ev.button !== 0) { return; }
			if (isGator && gatorTreeNarrow(hostDoc)) { return; }
			ev.preventDefault();
			treeResizeDrag = true;
			handle.classList.add('is-drag');
			var startX = ev.clientX;
			var startW = startWidth();
			function move(e) {
				setWidth(startW + (e.clientX - startX), false);
			}
			function stop(e) {
				hostDoc.removeEventListener('pointermove', move, true);
				hostDoc.removeEventListener('pointerup', stop, true);
				hostDoc.removeEventListener('pointercancel', stop, true);
				setWidth(startW + ((e && e.clientX != null ? e.clientX : startX) - startX), true);
				handle.classList.remove('is-drag');
				treeResizeDrag = false;
			}
			hostDoc.addEventListener('pointermove', move, true);
			hostDoc.addEventListener('pointerup', stop, true);
			hostDoc.addEventListener('pointercancel', stop, true);
			if (handle.setPointerCapture && ev.pointerId != null) {
				try { handle.setPointerCapture(ev.pointerId); } catch (eCap) {}
			}
		});
		handle.addEventListener('keydown', function (ev) {
			var step = ev.key === 'ArrowRight' ? 16 : (ev.key === 'ArrowLeft' ? -16 : 0);
			if (!step) { return; }
			ev.preventDefault();
			setWidth(startWidth() + step, true);
		});
		if (isGator) { applyGatorTreeWidth(hostDoc); }
		else { applyAtlasTreeWidth(body); }
	}
	function paintGatorTreeWidth(frameDoc) {
		bindTreeResize(frameDoc, frameDoc.querySelector('#tree-panel'), null, true);
		applyGatorTreeWidth(frameDoc);
	}
	function gatorKind(name, isDir) {
		if (isDir) { return 'folder'; }
		var ext = String(name || '').split('.').pop().toLowerCase();
		if (ext === 'pdf') { return 'pdf'; }
		if (/^(png|jpe?g|gif|webp|svg|ico|bmp)$/.test(ext)) { return 'image'; }
		if (/^(zip|rar|gz|tgz|bz2|xz|7z)$/.test(ext)) { return 'archive'; }
		if (/^(php|js|css|html?|json|xml|sql)$/.test(ext)) { return 'code'; }
		if (/^(docx?|odt|rtf)$/.test(ext)) { return 'word'; }
		if (/^(xlsx?|csv|ods)$/.test(ext)) { return 'excel'; }
		if (/^(pptx?|odp)$/.test(ext)) { return 'powerpoint'; }
		if (/^(txt|md|log|ini|conf)$/.test(ext)) { return 'text'; }
		if (/^(mp3|wav|ogg|flac|m4a)$/.test(ext)) { return 'audio'; }
		if (/^(mp4|mov|webm|mkv|avi)$/.test(ext)) { return 'video'; }
		return 'file';
	}
	function paintGatorKinds(frameDoc) {
		Array.prototype.forEach.call(frameDoc.querySelectorAll('a.file-name'), function (a) {
			var label = a.querySelector('span:last-child');
			var name = label ? label.textContent : a.textContent;
			a.setAttribute('data-kloxo-kind', gatorKind(name, a.classList.contains('is-dir')));
		});
	}
	function gatorEntryName(row) {
		var a = row ? row.querySelector('a.file-name') : null;
		if (!a) { return ''; }
		var label = a.querySelector('span:last-child');
		return clean(label ? label.textContent : a.textContent);
	}
	var gatorPerms = { dir: '', modes: {}, pending: '' };
	function fillGatorPerms(frameDoc) {
		Array.prototype.forEach.call(frameDoc.querySelectorAll('.file-table tbody tr'), function (row) {
			var cell = row.querySelector('.col-perms');
			if (!cell) { return; }
			if (row.classList.contains('is-back')) {
				cell.textContent = '';
				cell.removeAttribute('title');
				return;
			}
			var name = gatorEntryName(row);
			var mode = name && gatorPerms.modes[name] ? String(gatorPerms.modes[name]) : '';
			cell.textContent = mode;
			var sym = symbolicMode(mode);
			if (sym) { cell.title = mode + '  ' + sym; }
			else { cell.removeAttribute('title'); }
		});
	}
	function ensureGatorPermsColumn(frameDoc) {
		var table = frameDoc.querySelector('.file-table');
		if (!table) { return; }
		var headRow = table.querySelector('thead tr');
		if (headRow && !headRow.querySelector('.col-perms')) {
			var th = frameDoc.createElement('th');
			th.className = 'col-perms';
			th.textContent = 'Perms';
			var actions = headRow.querySelector('.col-actions');
			if (actions) { headRow.insertBefore(th, actions); }
			else { headRow.appendChild(th); }
		}
		Array.prototype.forEach.call(table.querySelectorAll('tbody tr'), function (row) {
			if (row.querySelector('.col-perms')) { return; }
			var td = frameDoc.createElement('td');
			td.className = 'col-perms';
			var actions = row.querySelector('.col-actions');
			if (actions) { row.insertBefore(td, actions); }
			else { row.appendChild(td); }
		});
	}
	function loadGatorPerms(frameDoc, dir) {
		var names = [];
		Array.prototype.forEach.call(frameDoc.querySelectorAll('.file-table tbody tr'), function (row) {
			if (row.classList.contains('is-back')) { return; }
			var name = gatorEntryName(row);
			if (name && names.indexOf(name) === -1) { names.push(name); }
		});
		var key = dir + '\n' + names.join('\n');
		if (gatorPerms.dir === dir && gatorPerms.pending === '') {
			var missing = names.some(function (name) { return !Object.prototype.hasOwnProperty.call(gatorPerms.modes, name); });
			if (!missing) {
				fillGatorPerms(frameDoc);
				return;
			}
		}
		if (gatorPerms.pending === key) { return; }
		if (gatorPerms.dir !== dir) {
			gatorPerms.dir = dir;
			gatorPerms.modes = {};
		}
		gatorPerms.pending = key;
		var batches = [];
		for (var i = 0; i < names.length; i += 80) {
			batches.push(names.slice(i, i + 80));
		}
		if (!batches.length) {
			gatorPerms.pending = '';
			fillGatorPerms(frameDoc);
			return;
		}
		var left = batches.length;
		batches.forEach(function (batch) {
			var q = '/theme/lbin/file-owner.php?dir=' + encodeURIComponent(dir);
			batch.forEach(function (name) {
				q += '&name[]=' + encodeURIComponent(name);
			});
			fetch(q, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
				.then(function (res) { return res.json(); })
				.then(function (info) {
					if (gatorPerms.pending !== key) { return; }
					batch.forEach(function (name) {
						var mode = info && info.ok && info.modes && info.modes[name] ? String(info.modes[name]) : '';
						gatorPerms.modes[name] = mode;
					});
				})
				.catch(function () {})
				.then(function () {
					left -= 1;
					if (left > 0 || gatorPerms.pending !== key) { return; }
					gatorPerms.pending = '';
					fillGatorPerms(frameDoc);
				});
		});
	}
	function paintGatorPerms(frameDoc, dir) {
		ensureGatorPermsColumn(frameDoc);
		fillGatorPerms(frameDoc);
		loadGatorPerms(frameDoc, dir || '/');
	}
	var gatorCaps = {
		ready: false,
		write: true,
		download: true,
		zip: true,
		chmod: true,
		editable: ['.txt', '.css', '.js', '.ts', '.html', '.htm', '.json', '.md', '.php', '.xml', '.yml', '.yaml', '.conf', '.ini']
	};
	var gatorCmds = [
		{ id: 'edit', label: 'Edit', menu: 'Edit' },
		{ id: 'view', label: 'View', menu: 'View' },
		{ id: 'download', label: 'Download', batch: 'btn-batch-download' },
		{ id: 'copy', label: 'Copy' },
		{ id: 'cut', label: 'Cut' },
		{ id: 'paste', label: 'Paste' },
		{ id: 'move', label: 'Move', batch: 'btn-batch-move' },
		{ id: 'rename', label: 'Rename', menu: 'Rename' },
		{ id: 'zip', label: 'Zip', batch: 'btn-zip' },
		{ id: 'unzip', label: 'Unzip', batch: 'btn-unzip' },
		{ id: 'chmod', label: 'Permissions', menu: 'Mode' },
		{ id: 'own', label: 'Ownership' },
		{ id: 'size', label: 'Calculate size', menu: 'Calculate size' },
		{ id: 'delete', label: 'Delete', batch: 'btn-batch-delete', danger: true }
	];
	function gatorFetchJson(frameDoc, path) {
		var win = frameDoc.defaultView;
		return win.fetch(path, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
			.then(function (res) { return res.json(); })
			.then(function (body) { return body && body.data ? body.data : body; });
	}
	function loadGatorCaps(frameDoc) {
		if (gatorCaps.ready || gatorCaps.pending) { return; }
		gatorCaps.pending = true;
		Promise.all([
			gatorFetchJson(frameDoc, '/filegator/api/auth/me'),
			gatorFetchJson(frameDoc, '/filegator/api/config')
		]).then(function (parts) {
			var me = parts[0] || {};
			var cfg = parts[1] || {};
			var perms = me.permissions || [];
			gatorCaps.write = perms.indexOf('write') !== -1;
			gatorCaps.download = perms.indexOf('download') !== -1 || perms.indexOf('batchdownload') !== -1;
			gatorCaps.zip = perms.indexOf('zip') !== -1;
			gatorCaps.chmod = perms.indexOf('chmod') !== -1;
			if (cfg.editable && cfg.editable.length) { gatorCaps.editable = cfg.editable; }
			gatorCaps.ready = true;
			gatorCaps.pending = false;
		}).catch(function () {
			gatorCaps.ready = true;
			gatorCaps.pending = false;
		});
	}
	function gatorSelectedRows(frameDoc) {
		return Array.prototype.filter.call(frameDoc.querySelectorAll('.file-table tbody tr'), function (row) {
			if (row.classList.contains('is-back')) { return false; }
			var box = row.querySelector('input[type="checkbox"]');
			return !!(box && box.checked);
		});
	}
	function gatorRowIsDir(row) {
		var a = row ? row.querySelector('a.file-name') : null;
		return !!(a && a.classList.contains('is-dir'));
	}
	function gatorNameEnds(name, list) {
		var lower = String(name || '').toLowerCase();
		for (var i = 0; i < list.length; i++) {
			var ext = String(list[i] || '').toLowerCase();
			if (ext && lower.slice(-ext.length) === ext) { return true; }
		}
		return false;
	}
	function gatorNoExt(name) {
		var base = String(name || '');
		var slash = Math.max(base.lastIndexOf('/'), base.lastIndexOf('\\'));
		if (slash >= 0) { base = base.slice(slash + 1); }
		return base !== '' && base.indexOf('.') < 0;
	}
	var gatorViewExts = ['.ico', '.gif', '.png', '.jpg', '.jpeg', '.webp', '.svg', '.bmp', '.avif'];
	var gatorClip = { action: '', paths: [] };
	function gatorRowPath(row) {
		var box = row ? row.querySelector('.row-check') : null;
		return box ? (box.getAttribute('data-path') || '') : '';
	}
	function gatorStoreClip(frameDoc, rows, action) {
		var paths = [];
		(rows || []).forEach(function (row) {
			var path = gatorRowPath(row);
			if (path) { paths.push(path); }
		});
		gatorClip = { action: action, paths: paths };
		paintGatorTools(frameDoc);
	}
	function gatorCopySelection(frameDoc, rows) {
		gatorStoreClip(frameDoc, rows, 'copy');
	}
	function gatorCutSelection(frameDoc, rows) {
		gatorStoreClip(frameDoc, rows, 'cut');
	}
	function gatorPasteClip(frameDoc) {
		if (!gatorClip.paths.length || !gatorCaps.write) { return; }
		var target = gatorCurrentPath(frameDoc);
		var blocked = gatorClip.paths.some(function (path) {
			return path === target || target.indexOf(path.replace(/\/+$/, '') + '/') === 0;
		});
		if (blocked) { return; }
		var winFrame = frameDoc.defaultView;
		var headers = { Accept: 'application/json', 'Content-Type': 'application/json' };
		var token = gatorCsrfToken(frameDoc) || gatorCsrf(frameDoc);
		if (token) { headers['X-CSRF-Token'] = token; }
		var url = gatorClip.action === 'copy' ? '/filegator/api/files/copy' : '/filegator/api/files/move';
		winFrame.fetch(url, {
			method: 'POST',
			credentials: 'same-origin',
			headers: headers,
			body: JSON.stringify({ paths: gatorClip.paths, target: target, on_collision: 'upcount' })
		}).then(function (res) {
			return res.json().catch(function () { return {}; }).then(function (body) {
				if (!res.ok) {
					throw new Error((body && (body.error || body.message)) || 'Paste failed');
				}
				if (gatorClip.action === 'cut') { gatorClip = { action: '', paths: [] }; }
				gatorRefreshListing(frameDoc);
			});
		}).catch(function () {});
	}
	function gatorCmdOn(id, rows) {
		var one = rows.length === 1 ? rows[0] : null;
		var name = one ? gatorEntryName(one) : '';
		var dir = one ? gatorRowIsDir(one) : false;
		if (id === 'edit') { return !!(one && !dir && gatorCaps.write && (gatorNameEnds(name, gatorCaps.editable) || gatorNoExt(name))); }
		if (id === 'view') { return !!(one && !dir && gatorNameEnds(name, gatorViewExts) && gatorCaps.download); }
		if (id === 'download') { return rows.length > 0 && gatorCaps.download; }
		if (id === 'copy' || id === 'cut' || id === 'move' || id === 'delete') { return rows.length > 0 && gatorCaps.write; }
		if (id === 'paste') { return gatorClip.paths.length > 0 && gatorCaps.write; }
		if (id === 'rename') { return !!(one && gatorCaps.write); }
		if (id === 'zip') { return rows.length > 0 && gatorCaps.write && gatorCaps.zip && !(one && gatorNameEnds(name, ['.zip', '.tar', '.gz', '.tgz'])); }
		if (id === 'unzip') { return !!(one && !dir && gatorNameEnds(name, ['.zip', '.tar', '.gz', '.tgz']) && gatorCaps.write && gatorCaps.zip); }
		if (id === 'chmod') { return !!(one && gatorCaps.write && gatorCaps.chmod); }
		if (id === 'own') { return !!one; }
		if (id === 'size') { return !!(one && dir); }
		return false;
	}
	function gatorCloseMenus(frameDoc) {
		Array.prototype.forEach.call(frameDoc.querySelectorAll('.row-menu-button[aria-expanded="true"]'), function (btn) {
			btn.click();
		});
	}
	function gatorMenuOpen(frameDoc) {
		return !!(frameDoc && frameDoc.querySelector('.row-menu'));
	}
	function gatorMenuKeep(target) {
		return !!(target && target.closest && target.closest('.row-menu, .row-menu-button'));
	}
	function gatorDismissMenu(frameDoc) {
		if (!gatorMenuOpen(frameDoc)) { return; }
		var view = frameDoc.defaultView || win;
		var ev;
		try {
			ev = new view.KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true });
		} catch (e) {
			ev = frameDoc.createEvent('Event');
			ev.initEvent('keydown', true, true);
			ev.key = 'Escape';
		}
		frameDoc.dispatchEvent(ev);
	}
	function bindGatorMenuDismiss(frameDoc) {
		if (!frameDoc || !frameDoc.documentElement) { return; }
		if (frameDoc.documentElement.getAttribute('data-kloxo-menu-dismiss') === '1') { return; }
		frameDoc.documentElement.setAttribute('data-kloxo-menu-dismiss', '1');
		frameDoc.addEventListener('pointerdown', function (ev) {
			if (!gatorMenuOpen(frameDoc) || gatorMenuKeep(ev.target)) { return; }
			gatorDismissMenu(frameDoc);
		}, true);
	}
	function bindGatorMenuDismissParent() {
		if (doc.documentElement.getAttribute('data-kloxo-gator-menu-dismiss') === '1') { return; }
		doc.documentElement.setAttribute('data-kloxo-gator-menu-dismiss', '1');
		doc.addEventListener('pointerdown', function (ev) {
			var frame = doc.querySelector('iframe.fm-gator-frame');
			if (!frame) { return; }
			if (ev.target === frame || (ev.target && ev.target.closest && ev.target.closest('iframe.fm-gator-frame'))) { return; }
			var frameDoc = null;
			try { frameDoc = frame.contentDocument; } catch (e) { return; }
			if (gatorMenuOpen(frameDoc)) { gatorDismissMenu(frameDoc); }
		}, true);
	}
	function gatorRunMenu(frameDoc, row, label) {
		if (!row || !frameDoc) { return; }
		gatorCloseMenus(frameDoc);
		var box = row.getBoundingClientRect();
		var view = frameDoc.defaultView;
		row.dispatchEvent(new MouseEvent('contextmenu', {
			bubbles: true,
			cancelable: true,
			view: view,
			clientX: Math.round(box.left + 24),
			clientY: Math.round(box.top + 8)
		}));
		var items = frameDoc.querySelectorAll('.row-menu-item');
		for (var i = 0; i < items.length; i++) {
			if (String(items[i].textContent || '').indexOf(label) !== -1) {
				items[i].click();
				return;
			}
		}
	}
	function gatorRunCmd(frameDoc, cmd) {
		var rows = gatorSelectedRows(frameDoc);
		if (!gatorCmdOn(cmd.id, rows)) { return; }
		if (cmd.batch) {
			var btn = frameDoc.getElementById(cmd.batch);
			if (btn) { btn.click(); }
			return;
		}
		if (cmd.id === 'copy') {
			gatorCopySelection(frameDoc, rows);
			return;
		}
		if (cmd.id === 'cut') {
			gatorCutSelection(frameDoc, rows);
			return;
		}
		if (cmd.id === 'paste') {
			gatorPasteClip(frameDoc);
			return;
		}
		if (cmd.id === 'own' && rows.length === 1) {
			var box = rows[0].querySelector('.row-check');
			var path = box ? (box.getAttribute('data-path') || '') : '';
			if (path) { openOwnModal(path, gatorRowIsDir(rows[0])); }
			return;
		}
		if (cmd.id === 'view' && rows.length === 1) {
			var viewBox = rows[0].querySelector('.row-check');
			var viewPath = viewBox ? (viewBox.getAttribute('data-path') || '') : '';
			if (viewPath) { openImageViewer(viewPath, gatorEntryName(rows[0])); }
			return;
		}
		if (cmd.id === 'edit' && rows.length === 1 && gatorNoExt(gatorEntryName(rows[0]))) {
			var editBox = rows[0].querySelector('.row-check');
			var editPath = editBox ? (editBox.getAttribute('data-path') || '') : '';
			if (editPath) { openPlainEditor(editPath, gatorEntryName(rows[0])); }
			return;
		}
		if (rows.length === 1) { gatorRunMenu(frameDoc, rows[0], cmd.menu); }
	}
	function ensureGatorTools(frameDoc) {
		var bar = frameDoc.querySelector('.pathbar-actions');
		if (!bar || bar.querySelector('.kloxo-gator-cmd')) { return; }
		var anchor = frameDoc.getElementById('selection-actions') || null;
		gatorCmds.forEach(function (cmd) {
			var btn = frameDoc.createElement('button');
			btn.type = 'button';
			btn.className = 'kloxo-gator-cmd' + (cmd.danger ? ' is-danger' : '');
			btn.setAttribute('data-cmd', cmd.id);
			btn.setAttribute('aria-label', cmd.label);
			btn.title = cmd.label;
			btn.addEventListener('click', function () {
				if (!btn.disabled) { gatorRunCmd(frameDoc, cmd); }
			});
			if (anchor) { bar.insertBefore(btn, anchor); }
			else { bar.appendChild(btn); }
		});
	}
	function gatorChooseNew(frameDoc, kind) {
		var neu = frameDoc.getElementById('btn-new');
		if (!neu || neu.disabled || neu.getAttribute('data-allowed') === 'false') { return; }
		gatorCloseMenus(frameDoc);
		neu.click();
		var item = frameDoc.querySelector('.row-menu-item[data-action="' + kind + '"]');
		if (item) { item.click(); }
	}
	function ensureGatorNewButtons(frameDoc) {
		var bar = frameDoc.querySelector('.pathbar-actions');
		var neu = frameDoc.getElementById('btn-new');
		if (!bar || !neu || bar.querySelector('#kloxo-gator-new-folder')) { return; }
		var after = neu;
		['folder', 'file'].forEach(function (kind) {
			var btn = frameDoc.createElement('button');
			btn.type = 'button';
			btn.id = kind === 'folder' ? 'kloxo-gator-new-folder' : 'kloxo-gator-new-file';
			btn.className = 'kloxo-gator-new';
			btn.setAttribute('data-new', kind);
			btn.setAttribute('aria-label', kind === 'folder' ? 'New folder' : 'New file');
			btn.title = btn.getAttribute('aria-label');
			btn.addEventListener('click', function () {
				if (!btn.disabled && !btn.classList.contains('hidden')) { gatorChooseNew(frameDoc, kind); }
			});
			bar.insertBefore(btn, after.nextSibling);
			after = btn;
		});
	}
	function gatorControlAllowed(btn) {
		return !!(btn && btn.getAttribute('data-allowed') !== 'false');
	}
	function gatorBrowseSvg(kind) {
		if (kind === 'upload') {
			return '<svg class="kloxo-gator-svg is-stroke" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 15.5V5"/><path d="m7.5 9.5 4.5-4.5 4.5 4.5"/><path d="M5 19h14"/></svg>';
		}
		return '<svg class="kloxo-gator-svg" viewBox="0 0 256 256" aria-hidden="true" focusable="false"><path fill="currentColor" fill-rule="evenodd" d="M 115.00 4.00 L 139.00 4.00 L 140.00 5.00 L 152.00 6.00 L 172.00 12.00 L 187.00 19.00 L 198.00 26.00 L 206.00 32.00 L 214.00 40.00 L 251.00 4.00 L 251.00 111.00 L 250.00 112.00 L 144.00 112.00 L 193.00 62.00 L 187.00 56.00 L 173.00 46.00 L 158.00 39.00 L 144.00 35.00 L 138.00 35.00 L 137.00 34.00 L 117.00 34.00 L 116.00 35.00 L 110.00 35.00 L 93.00 40.00 L 84.00 44.00 L 69.00 54.00 L 58.00 64.00 L 48.00 77.00 L 41.00 90.00 L 36.00 104.00 L 36.00 108.00 L 34.00 114.00 L 34.00 125.00 L 33.00 126.00 L 33.00 129.00 L 34.00 130.00 L 34.00 141.00 L 35.00 142.00 L 36.00 151.00 L 40.00 163.00 L 50.00 181.00 L 63.00 196.00 L 79.00 208.00 L 93.00 215.00 L 106.00 219.00 L 116.00 220.00 L 117.00 221.00 L 137.00 221.00 L 138.00 220.00 L 148.00 219.00 L 161.00 215.00 L 175.00 208.00 L 185.00 201.00 L 194.00 193.00 L 206.00 178.00 L 213.00 165.00 L 215.00 159.00 L 246.00 159.00 L 246.00 162.00 L 240.00 176.00 L 240.00 178.00 L 232.00 193.00 L 222.00 207.00 L 206.00 223.00 L 192.00 233.00 L 177.00 241.00 L 175.00 241.00 L 164.00 246.00 L 161.00 246.00 L 152.00 249.00 L 140.00 250.00 L 139.00 251.00 L 115.00 251.00 L 114.00 250.00 L 108.00 250.00 L 107.00 249.00 L 102.00 249.00 L 101.00 248.00 L 90.00 246.00 L 67.00 236.00 L 48.00 223.00 L 31.00 206.00 L 20.00 190.00 L 11.00 171.00 L 6.00 154.00 L 5.00 143.00 L 4.00 142.00 L 4.00 113.00 L 5.00 112.00 L 5.00 106.00 L 6.00 105.00 L 8.00 93.00 L 13.00 79.00 L 20.00 65.00 L 31.00 49.00 L 48.00 32.00 L 67.00 19.00 L 90.00 9.00 L 97.00 8.00 L 102.00 6.00 L 114.00 5.00 Z "/></svg>';
	}
	function paintGatorBrowseIcons(frameDoc) {
		[['btn-upload', 'upload', 'Upload'], ['btn-refresh', 'refresh', 'Refresh'], ['btn-tree', 'tree', 'Folder tree']].forEach(function (row) {
			var btn = frameDoc.getElementById(row[0]);
			if (!btn) { return; }
			btn.setAttribute('aria-label', row[2]);
			btn.setAttribute('data-at-tip', row[2]);
			if (row[1] === 'tree') { return; }
			if (!btn.querySelector('.kloxo-gator-svg')) {
				btn.insertAdjacentHTML('beforeend', gatorBrowseSvg(row[1]));
			}
			btn.classList.add('kloxo-gator-drawn');
		});
	}
	function paintGatorBrowseButtons(frameDoc) {
		['btn-upload', 'btn-tree', 'btn-refresh'].forEach(function (id) {
			var btn = frameDoc.getElementById(id);
			if (!btn) { return; }
			btn.classList.remove('hidden');
			var off = id === 'btn-upload' && !gatorControlAllowed(btn);
			btn.disabled = off;
			btn.setAttribute('aria-disabled', off ? 'true' : 'false');
		});
		paintGatorBrowseIcons(frameDoc);
	}
	function paintGatorNewButtons(frameDoc) {
		ensureGatorNewButtons(frameDoc);
		var neu = frameDoc.getElementById('btn-new');
		var off = !gatorControlAllowed(neu) || (gatorCaps.ready && !gatorCaps.write);
		Array.prototype.forEach.call(frameDoc.querySelectorAll('.kloxo-gator-new'), function (btn) {
			btn.classList.remove('hidden');
			btn.disabled = off;
			btn.setAttribute('aria-disabled', off ? 'true' : 'false');
		});
	}
	function paintGatorToolbarOrder(frameDoc) {
		var bar = frameDoc.querySelector('.pathbar-actions');
		if (!bar) { return; }
		var tree = frameDoc.getElementById('btn-tree');
		var upload = frameDoc.getElementById('btn-upload');
		var download = bar.querySelector('.kloxo-gator-cmd[data-cmd="download"]');
		var refresh = frameDoc.getElementById('btn-refresh');
		if (tree && bar.firstElementChild !== tree) {
			bar.insertBefore(tree, bar.firstElementChild);
		}
		if (upload && download && download.previousElementSibling !== upload) {
			bar.insertBefore(download, upload.nextSibling);
		}
		if (refresh && bar.lastElementChild !== refresh) {
			bar.appendChild(refresh);
		}
	}
	function paintGatorTools(frameDoc) {
		loadGatorCaps(frameDoc);
		ensureGatorTools(frameDoc);
		paintGatorBrowseButtons(frameDoc);
		paintGatorNewButtons(frameDoc);
		var rows = gatorSelectedRows(frameDoc);
		Array.prototype.forEach.call(frameDoc.querySelectorAll('.kloxo-gator-cmd'), function (btn) {
			var on = gatorCmdOn(btn.getAttribute('data-cmd'), rows);
			btn.disabled = !on;
			btn.setAttribute('aria-disabled', on ? 'false' : 'true');
		});
		paintGatorToolbarOrder(frameDoc);
		paintGatorMoveConfirm(frameDoc);
	}
	var gatorMovePick = false;
	var gatorMoveBypass = false;
	var gatorMovePath = '';
	function gatorMoveDialog(frameDoc) {
		return frameDoc ? frameDoc.querySelector('.tree-dialog') : null;
	}
	function gatorClosest(node, sel) {
		return node && node.closest ? node.closest(sel) : null;
	}
	function gatorIsMoveStart(node) {
		return !!(gatorClosest(node, '.kloxo-gator-cmd[data-cmd="move"]') || gatorClosest(node, '#btn-batch-move') || gatorClosest(node, '.row-menu-item[data-action="move"]'));
	}
	function gatorIsCopyStart(node) {
		return !!(gatorClosest(node, '.kloxo-gator-cmd[data-cmd="copy"]') || gatorClosest(node, '#btn-batch-copy') || gatorClosest(node, '.row-menu-item[data-action="copy"]'));
	}
	function gatorMoveNameByPath(dlg, path) {
		var hit = null;
		if (!dlg || !path) { return null; }
		Array.prototype.forEach.call(dlg.querySelectorAll('.tree-name'), function (btn) {
			if (!hit && btn.getAttribute('data-path') === path) { hit = btn; }
		});
		return hit;
	}
	function gatorMarkMovePick(frameDoc, path) {
		gatorMovePath = path || '';
		var dlg = gatorMoveDialog(frameDoc);
		if (!dlg) { return; }
		Array.prototype.forEach.call(dlg.querySelectorAll('.tree-name'), function (btn) {
			btn.classList.toggle('is-kloxo-move-pick', !!(gatorMovePath && btn.getAttribute('data-path') === gatorMovePath));
		});
		var confirm = dlg.querySelector('.kloxo-move-confirm');
		if (confirm) {
			confirm.disabled = !gatorMovePath;
			confirm.setAttribute('aria-disabled', gatorMovePath ? 'false' : 'true');
		}
	}
	function paintGatorMoveConfirm(frameDoc) {
		bindGatorMoveGuard(frameDoc);
		var dlg = gatorMoveDialog(frameDoc);
		if (!dlg) {
			if (!gatorMoveBypass) {
				gatorMovePick = false;
				gatorMovePath = '';
			}
			return;
		}
		if (!gatorMovePick) { return; }
		dlg.classList.add('kloxo-move-dialog');
		var actions = dlg.querySelector('.dialog-actions');
		if (actions && !actions.querySelector('.kloxo-move-confirm')) {
			var confirm = frameDoc.createElement('button');
			confirm.type = 'button';
			confirm.className = 'button kloxo-move-confirm';
			confirm.textContent = 'Confirm';
			confirm.disabled = !gatorMovePath;
			confirm.setAttribute('aria-disabled', gatorMovePath ? 'false' : 'true');
			actions.appendChild(confirm);
		}
		gatorMarkMovePick(frameDoc, gatorMovePath);
	}
	function bindGatorMoveGuard(frameDoc) {
		if (!frameDoc || !frameDoc.documentElement) { return; }
		if (frameDoc.documentElement.getAttribute('data-kloxo-move-guard') === '1') { return; }
		frameDoc.documentElement.setAttribute('data-kloxo-move-guard', '1');
		frameDoc.addEventListener('click', function (ev) {
			var t = ev.target;
			if (gatorIsMoveStart(t)) {
				gatorMovePick = true;
				gatorMovePath = '';
				return;
			}
			if (gatorIsCopyStart(t)) {
				gatorMovePick = false;
				gatorMovePath = '';
				if (gatorClosest(t, '.kloxo-gator-cmd[data-cmd="copy"]')) { return; }
				ev.preventDefault();
				ev.stopImmediatePropagation();
				var copyRows = gatorSelectedRows(frameDoc);
				if (gatorCmdOn('copy', copyRows)) { gatorCopySelection(frameDoc, copyRows); }
				return;
			}
			if (!gatorMovePick || gatorMoveBypass) { return; }
			var dlg = gatorMoveDialog(frameDoc);
			if (!dlg) { return; }
			if (gatorClosest(t, '.kloxo-move-confirm')) {
				ev.preventDefault();
				ev.stopPropagation();
				if (!gatorMovePath) { return; }
				var pick = gatorMoveNameByPath(dlg, gatorMovePath);
				if (!pick) { return; }
				gatorMoveBypass = true;
				pick.click();
				gatorMoveBypass = false;
				gatorMovePick = false;
				gatorMovePath = '';
				return;
			}
			var name = gatorClosest(t, '.tree-dialog .tree-name');
			if (name && dlg.contains(name)) {
				ev.preventDefault();
				ev.stopImmediatePropagation();
				gatorMarkMovePick(frameDoc, name.getAttribute('data-path') || '');
			}
		}, true);
		frameDoc.addEventListener('keydown', function (ev) {
			if (!gatorMovePick || gatorMoveBypass) { return; }
			if (ev.key !== 'Enter' && ev.key !== ' ') { return; }
			var dlg = gatorMoveDialog(frameDoc);
			var name = gatorClosest(ev.target, '.tree-dialog .tree-name');
			if (!dlg || !name || !dlg.contains(name)) { return; }
			ev.preventDefault();
			ev.stopImmediatePropagation();
			gatorMarkMovePick(frameDoc, name.getAttribute('data-path') || '');
		}, true);
	}
	var gatorSearchPick = null;
	function gatorSearchResults(frameDoc) {
		return frameDoc ? frameDoc.getElementById('header-search-results') : null;
	}
	function gatorSearchHome(frameDoc) {
		var box = frameDoc.querySelector('.header-search');
		return box || frameDoc.body;
	}
	function gatorSearchBox(frameDoc) {
		return frameDoc ? frameDoc.querySelector('.header-search-box') : null;
	}
	function restoreGatorSearchBox(frameDoc) {
		var box = gatorSearchBox(frameDoc);
		var home = gatorSearchHome(frameDoc);
		var results = gatorSearchResults(frameDoc);
		if (!box || !home || box.parentNode === home) { return; }
		if (results && results.parentNode === home) { home.insertBefore(box, results); }
		else { home.appendChild(box); }
	}
	function gatorReadSearchResult(btn) {
		if (!btn) { return null; }
		var name = clean((btn.querySelector('.search-result-name') || {}).textContent || '');
		var path = clean((btn.querySelector('.search-result-path') || {}).textContent || '');
		if (!name || !path) { return null; }
		var parent = path;
		var cut = path.lastIndexOf('/');
		if (cut > 0) { parent = path.slice(0, cut); }
		else if (cut === 0) { parent = '/'; }
		var meta = clean((btn.querySelector('.search-result-meta') || {}).textContent || '');
		return { name: name, path: path, parent: parent || '/', dir: meta === '' };
	}
	function gatorRememberSearchPick(frameDoc, btn) {
		var pick = gatorReadSearchResult(btn);
		if (pick) {
			pick.at = Date.now();
			gatorSearchPick = pick;
		}
	}
	function gatorApplySearchPick(frameDoc) {
		if (!gatorSearchPick) { return; }
		if (gatorSearchPick.at && (Date.now() - gatorSearchPick.at) > 8000) {
			gatorSearchPick = null;
			return;
		}
		var crumbs = gatorCrumbs(frameDoc);
		var here = crumbs.length ? crumbs[crumbs.length - 1].path : '/';
		var want = gatorSearchPick.dir ? gatorSearchPick.path : gatorSearchPick.parent;
		if (here !== want) { return; }
		if (gatorSearchPick.dir) {
			gatorSearchPick = null;
			return;
		}
		var rows = frameDoc.querySelectorAll('.file-table tbody tr');
		for (var i = 0; i < rows.length; i++) {
			if (gatorEntryName(rows[i]) !== gatorSearchPick.name) { continue; }
			rows[i].classList.add('is-kloxo-search-hit');
			var box = rows[i].querySelector('input[type="checkbox"]');
			if (box && !box.checked) { box.click(); }
			if (rows[i].scrollIntoView) { rows[i].scrollIntoView({ block: 'nearest' }); }
			gatorSearchPick = null;
			return;
		}
	}
	function paintGatorSearchIcons(frameDoc) {
		Array.prototype.forEach.call(frameDoc.querySelectorAll('.search-result'), function (row) {
			var nameEl = row.querySelector('.search-result-name');
			var icon = row.querySelector('.search-result-icon');
			if (!nameEl || !icon) { return; }
			var meta = row.querySelector('.search-result-meta');
			var isDir = !(meta && clean(meta.textContent));
			icon.setAttribute('data-kloxo-kind', gatorKind(nameEl.textContent, isDir));
		});
	}
	function ensureGatorSearchModal(frameDoc) {
		var modal = frameDoc.getElementById('kloxo-search-modal');
		if (modal) {
			var readyHead = modal.querySelector('.kloxo-search-head');
			if (readyHead && !readyHead.querySelector('.kloxo-search-field')) {
				var readyTitle = readyHead.querySelector('h2');
				if (readyTitle) { readyTitle.remove(); }
				var readyField = frameDoc.createElement('div');
				readyField.className = 'kloxo-search-field';
				readyHead.insertBefore(readyField, readyHead.firstChild);
			}
			return modal;
		}
		modal = frameDoc.createElement('div');
		modal.id = 'kloxo-search-modal';
		modal.className = 'kloxo-search-modal';
		modal.setAttribute('role', 'dialog');
		modal.setAttribute('aria-modal', 'true');
		modal.setAttribute('aria-label', 'Search');
		var card = frameDoc.createElement('div');
		card.className = 'kloxo-search-card';
		var head = frameDoc.createElement('div');
		head.className = 'kloxo-search-head';
		var field = frameDoc.createElement('div');
		field.className = 'kloxo-search-field';
		var close = frameDoc.createElement('button');
		close.type = 'button';
		close.className = 'kloxo-search-close';
		close.setAttribute('aria-label', 'Close');
		close.textContent = '×';
		head.appendChild(field);
		head.appendChild(close);
		var body = frameDoc.createElement('div');
		body.className = 'kloxo-search-body';
		card.appendChild(head);
		card.appendChild(body);
		modal.appendChild(card);
		frameDoc.body.appendChild(modal);
		return modal;
	}
	function closeGatorSearchModal(frameDoc) {
		var clear = frameDoc.getElementById('header-search-clear');
		var field = frameDoc.getElementById('header-search-input');
		if (clear && field && field.value) {
			clear.click();
			field.dispatchEvent(new frameDoc.defaultView.Event('input', { bubbles: true }));
		} else if (field) {
			field.dispatchEvent(new frameDoc.defaultView.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
		}
		var results = gatorSearchResults(frameDoc);
		if (results) { results.classList.add('hidden'); }
		paintGatorSearchModal(frameDoc);
	}
	function paintGatorSearchModal(frameDoc) {
		bindGatorSearchModal(frameDoc);
		var results = gatorSearchResults(frameDoc);
		if (!results) { return; }
		var modal = ensureGatorSearchModal(frameDoc);
		var body = modal.querySelector('.kloxo-search-body');
		var slot = modal.querySelector('.kloxo-search-field');
		var box = gatorSearchBox(frameDoc);
		var open = !results.classList.contains('hidden');
		var wasOpen = modal.classList.contains('is-open');
		if (open) {
			if (box && slot && box.parentNode !== slot) { slot.appendChild(box); }
			if (results.parentNode !== body) { body.appendChild(results); }
			modal.classList.add('is-open');
			paintGatorSearchIcons(frameDoc);
			if (!wasOpen) {
				var input = frameDoc.getElementById('header-search-input');
				if (input) { input.focus(); }
			}
			return;
		}
		modal.classList.remove('is-open');
		restoreGatorSearchBox(frameDoc);
		var home = gatorSearchHome(frameDoc);
		if (results.parentNode !== home) { home.appendChild(results); }
		gatorApplySearchPick(frameDoc);
	}
	function bindGatorSearchModal(frameDoc) {
		if (!frameDoc || !frameDoc.documentElement) { return; }
		if (frameDoc.documentElement.getAttribute('data-kloxo-search-modal') === '1') { return; }
		frameDoc.documentElement.setAttribute('data-kloxo-search-modal', '1');
		frameDoc.addEventListener('click', function (ev) {
			var t = ev.target;
			if (gatorClosest(t, '.kloxo-search-close') || (t.id === 'kloxo-search-modal')) {
				ev.preventDefault();
				closeGatorSearchModal(frameDoc);
				return;
			}
			var btn = gatorClosest(t, '.search-result-button');
			if (btn) { gatorRememberSearchPick(frameDoc, btn); }
		}, true);
		frameDoc.addEventListener('keydown', function (ev) {
			if (ev.key !== 'Enter') { return; }
			var field = frameDoc.getElementById('header-search-input');
			if (!field || ev.target !== field) { return; }
			var active = frameDoc.querySelector('.search-result-button.is-active');
			if (active) { gatorRememberSearchPick(frameDoc, active); }
		}, true);
	}
	function paintGatorTimes(frameDoc) {
		Array.prototype.forEach.call(frameDoc.querySelectorAll('.file-table tbody tr'), function (row) {
			var cell = row.querySelector('.col-time');
			if (cell) {
				var shown = String(cell.textContent || '').trim();
				if (/^\d{4}[\/-]\d{1,2}[\/-]\d{1,2}[ T]\d{1,2}:\d{2}/.test(shown)) { cell.setAttribute('data-kloxo-mtime', shown); }
				var raw = cell.getAttribute('data-kloxo-mtime') || shown;
				var stamp = shortStamp(raw);
				if (cell.textContent !== stamp) { cell.textContent = stamp; }
				if (stamp && stamp !== raw) { cell.title = raw; }
				else { cell.removeAttribute('title'); }
			}
			var meta = row.querySelector('.col-meta');
			if (!meta) { return; }
			var metaShown = String(meta.textContent || '');
			if (/\d{4}[\/-]\d{1,2}[\/-]\d{1,2}[ T]\d{1,2}:\d{2}/.test(metaShown)) {
				meta.setAttribute('data-kloxo-meta', metaShown);
			}
			var metaRaw = meta.getAttribute('data-kloxo-meta') || metaShown;
			var next = metaRaw.replace(/\d{4}[\/-]\d{1,2}[\/-]\d{1,2}[ T]\d{1,2}:\d{2}(?::\d{2})?/, function (hit) {
				return shortStamp(hit);
			});
			if (meta.textContent !== next) { meta.textContent = next; }
		});
	}
	function gatorCurrentPath(frameDoc) {
		var hash = '';
		try { hash = String(frameDoc.defaultView.location.hash || ''); } catch (e) { hash = ''; }
		if (hash.charAt(0) === '#') { hash = hash.slice(1); }
		return hash || '/';
	}
	function folderSafeRel(rel) {
		rel = String(rel || '').replace(/\\/g, '/').replace(/^\/+/, '');
		if (!rel || rel.indexOf('..') !== -1 || rel.indexOf('\0') !== -1) { return ''; }
		var parts = rel.split('/').filter(function (part) { return part && part !== '.'; });
		if (!parts.length) { return ''; }
		for (var i = 0; i < parts.length; i++) {
			if (parts[i] === '..') { return ''; }
		}
		return parts.join('/');
	}
	function folderJoin(dir, rel) {
		dir = cleanFolderPath(dir) || '/';
		rel = folderSafeRel(rel);
		if (!rel) { return dir; }
		return dir === '/' ? '/' + rel : dir + '/' + rel;
	}
	function folderParent(path) {
		path = String(path || '/');
		if (path === '/' || path.indexOf('/') === -1) { return '/'; }
		var cut = path.replace(/\/+$/, '').replace(/\/[^\/]+$/, '');
		return cut || '/';
	}
	function folderReadEntries(reader) {
		return new Promise(function (resolve, reject) {
			var all = [];
			function next() {
				reader.readEntries(function (batch) {
					if (!batch || !batch.length) { resolve(all); return; }
					all = all.concat(Array.prototype.slice.call(batch));
					next();
				}, reject);
			}
			next();
		});
	}
	function folderWalkEntry(entry, prefix, pack) {
		if (!entry) { return Promise.resolve(); }
		var name = folderSafeRel(entry.name || '');
		if (!name) { return Promise.resolve(); }
		var rel = prefix ? prefix + '/' + name : name;
		if (entry.isDirectory) {
			pack.dirs.push(rel);
			var reader = entry.createReader ? entry.createReader() : null;
			if (!reader) { return Promise.resolve(); }
			return folderReadEntries(reader).then(function (kids) {
				var chain = Promise.resolve();
				kids.forEach(function (kid) {
					chain = chain.then(function () { return folderWalkEntry(kid, rel, pack); });
				});
				return chain;
			});
		}
		if (!entry.isFile || !entry.file) { return Promise.resolve(); }
		return new Promise(function (resolve) {
			entry.file(function (file) {
				pack.files.push({ file: file, rel: rel });
				resolve();
			}, function () { resolve(); });
		});
	}
	function folderPackFromList(list) {
		var pack = { dirs: [], files: [] };
		Array.prototype.forEach.call(list || [], function (file) {
			var rel = folderSafeRel(file.webkitRelativePath || file.name || '');
			if (!rel) { return; }
			var parent = rel.indexOf('/') === -1 ? '' : rel.replace(/\/[^\/]+$/, '');
			if (parent && pack.dirs.indexOf(parent) === -1) { pack.dirs.push(parent); }
			pack.files.push({ file: file, rel: rel });
		});
		return pack;
	}
	function folderDropHasDir(dt) {
		if (!dt || !dt.items) { return false; }
		for (var i = 0; i < dt.items.length; i++) {
			var item = dt.items[i];
			var entry = item && item.webkitGetAsEntry ? item.webkitGetAsEntry() : null;
			if (entry && entry.isDirectory) { return true; }
		}
		return false;
	}
	function folderPackFromDrop(dt) {
		var pack = { dirs: [], files: [] };
		if (!dt) { return Promise.resolve(pack); }
		var items = dt.items ? Array.prototype.slice.call(dt.items) : [];
		if (!items.length) {
			return Promise.resolve(folderPackFromList(dt.files));
		}
		var chain = Promise.resolve();
		items.forEach(function (item) {
			chain = chain.then(function () {
				var entry = item.webkitGetAsEntry ? item.webkitGetAsEntry() : null;
				if (entry) { return folderWalkEntry(entry, '', pack); }
				var file = item.getAsFile ? item.getAsFile() : null;
				if (file) { pack.files.push({ file: file, rel: folderSafeRel(file.name) }); }
			});
		});
		return chain.then(function () { return pack; });
	}
	function folderPackHasTree(pack) {
		if (!pack) { return false; }
		if (pack.dirs && pack.dirs.length) { return true; }
		return (pack.files || []).some(function (row) { return String(row.rel || '').indexOf('/') !== -1; });
	}
	function gatorCsrf(frameDoc) {
		var cookie = '';
		try { cookie = String((frameDoc && frameDoc.cookie) || doc.cookie || ''); } catch (e) { cookie = String(doc.cookie || ''); }
		var parts = cookie.split(';');
		for (var i = 0; i < parts.length; i++) {
			var bit = parts[i].trim();
			if (bit.indexOf('filegator_csrf=') === 0) {
				return decodeURIComponent(bit.slice('filegator_csrf='.length));
			}
		}
		return '';
	}
	function gatorFolderNote(frameDoc, text, ratio) {
		var panel = frameDoc.getElementById('upload-panel');
		var summary = frameDoc.getElementById('upload-summary');
		var fill = frameDoc.getElementById('upload-overall-fill');
		if (panel) { panel.classList.remove('hidden'); }
		if (summary) { summary.textContent = text; }
		if (fill && ratio != null) {
			fill.style.width = Math.max(0, Math.min(100, Math.round(ratio * 100))) + '%';
		}
	}
	function clearGatorDrop(frameDoc) {
		if (!frameDoc) { return; }
		if (frameDoc.body) { frameDoc.body.classList.remove('is-dragging'); }
		var view = frameDoc.defaultView;
		if (!view) { return; }
		// FileGator resets its drag depth only in its own drop handler. A folder
		// drop stops that handler, so send dragleave until the depth is back to 0.
		for (var i = 0; i < 24; i++) {
			try { view.dispatchEvent(new view.Event('dragleave', { bubbles: true })); } catch (e) { break; }
		}
		if (frameDoc.body) { frameDoc.body.classList.remove('is-dragging'); }
	}
	function gatorMkdirPath(frameDoc, path) {
		path = cleanFolderPath(path);
		if (!path || path === '/') { return Promise.resolve(true); }
		var parent = folderParent(path);
		var name = path.split('/').pop();
		return gatorMkdirPath(frameDoc, parent).then(function () {
			return frameDoc.defaultView.fetch('/filegator/api/files/mkdir', {
				method: 'POST',
				credentials: 'same-origin',
				headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-Token': gatorCsrf(frameDoc) },
				body: JSON.stringify({ parent: parent, name: name, on_collision: 'refuse' })
			}).then(function (res) {
				if (res.ok || res.status === 409) { return true; }
				return false;
			});
		});
	}
	function gatorUploadOne(frameDoc, file, destDir) {
		var chunkSize = 1024 * 1024;
		var total = Math.max(1, Math.ceil((file.size || 0) / chunkSize));
		var ident = 'up' + String(file.size || 0) + 'x' + String(file.lastModified || 0) + 'x' + String(Date.now());
		var chain = Promise.resolve();
		for (var n = 1; n <= total; n++) {
			(function (chunk) {
				chain = chain.then(function () {
					var start = (chunk - 1) * chunkSize;
					var blob = file.slice(start, Math.min(start + chunkSize, file.size || 0));
					var form = new FormData();
					form.append('resumableFilename', file.name);
					form.append('resumableRelativePath', destDir);
					form.append('resumableIdentifier', ident);
					form.append('resumableChunkNumber', String(chunk));
					form.append('resumableTotalChunks', String(total));
					form.append('resumableTotalSize', String(file.size || 0));
					form.append('file', blob, file.name);
					form.append('resumableOnCollision', 'replace');
					return frameDoc.defaultView.fetch('/filegator/api/files/upload', {
						method: 'POST',
						credentials: 'same-origin',
						headers: { 'X-CSRF-Token': gatorCsrf(frameDoc) },
						body: form
					}).then(function (res) {
						if (!res.ok) { throw new Error('upload'); }
					});
				});
			})(n);
		}
		return chain;
	}
	function gatorUploadFolderPack(frameDoc, pack) {
		var dest = gatorCurrentPath(frameDoc);
		var dirs = (pack.dirs || []).slice().sort(function (a, b) { return a.split('/').length - b.split('/').length; });
		var files = pack.files || [];
		var done = 0;
		var total = files.length;
		gatorFolderNote(frameDoc, total ? 'Uploading folder: 0 of ' + total : 'Creating folder…', 0);
		var chain = Promise.resolve();
		dirs.forEach(function (rel) {
			chain = chain.then(function () { return gatorMkdirPath(frameDoc, folderJoin(dest, rel)); });
		});
		files.forEach(function (row) {
			chain = chain.then(function () {
				var parentRel = String(row.rel || '').replace(/\/[^\/]+$/, '');
				var destDir = parentRel && parentRel !== row.rel ? folderJoin(dest, parentRel) : dest;
				return gatorMkdirPath(frameDoc, destDir).then(function () {
					return gatorUploadOne(frameDoc, row.file, destDir);
				}).then(function () {
					done += 1;
					gatorFolderNote(frameDoc, 'Uploading folder: ' + done + ' of ' + total, total ? done / total : 1);
				});
			});
		});
		return chain.then(function () {
			gatorFolderNote(frameDoc, total ? 'Folder uploaded: ' + total + ' file' + (total === 1 ? '' : 's') : 'Folder created', 1);
			var refresh = frameDoc.getElementById('btn-refresh');
			if (refresh) { refresh.click(); }
		}).catch(function () {
			gatorFolderNote(frameDoc, 'The folder could not be uploaded.');
		});
	}
	function closeUploadChoice() {
		var modal = doc.getElementById('kloxo-upload-modal');
		if (modal && modal.parentNode) { modal.parentNode.removeChild(modal); }
		doc.removeEventListener('keydown', onUploadKey, true);
	}
	function onUploadKey(ev) {
		if (ev.key === 'Escape') { ev.preventDefault(); closeUploadChoice(); }
	}
	function openUploadChoice(onFile, onFolder) {
		closeUploadChoice();
		var modal = doc.createElement('div');
		modal.id = 'kloxo-upload-modal';
		modal.className = 'kloxo-upload-modal';
		modal.setAttribute('role', 'dialog');
		modal.setAttribute('aria-modal', 'true');
		modal.setAttribute('aria-label', 'Upload');
		var card = doc.createElement('div');
		card.className = 'kloxo-upload-card';
		var head = doc.createElement('div');
		head.className = 'kloxo-upload-head';
		head.textContent = 'Upload';
		var body = doc.createElement('div');
		body.className = 'kloxo-upload-body';
		var hint = doc.createElement('p');
		hint.className = 'kloxo-upload-hint';
		hint.textContent = 'Choose a file or an entire folder.';
		var picks = doc.createElement('div');
		picks.className = 'kloxo-upload-picks';
		function pick(kind, label) {
			var btn = doc.createElement('button');
			btn.type = 'button';
			btn.className = 'kloxo-upload-pick';
			btn.setAttribute('data-upload', kind);
			btn.textContent = label;
			return btn;
		}
		var fileBtn = pick('file', 'File');
		var folderBtn = pick('folder', 'Folder');
		picks.appendChild(fileBtn);
		picks.appendChild(folderBtn);
		body.appendChild(hint);
		body.appendChild(picks);
		var foot = doc.createElement('div');
		foot.className = 'kloxo-upload-foot';
		var close = doc.createElement('button');
		close.type = 'button';
		close.className = 'kloxo-upload-close';
		close.textContent = 'Close';
		foot.appendChild(close);
		card.appendChild(head);
		card.appendChild(body);
		card.appendChild(foot);
		modal.appendChild(card);
		fileBtn.addEventListener('click', function () {
			closeUploadChoice();
			if (typeof onFile === 'function') { onFile(); }
		});
		folderBtn.addEventListener('click', function () {
			closeUploadChoice();
			if (typeof onFolder === 'function') { onFolder(); }
		});
		close.addEventListener('click', closeUploadChoice);
		modal.addEventListener('click', function (ev) { if (ev.target === modal) { closeUploadChoice(); } });
		doc.addEventListener('keydown', onUploadKey, true);
		doc.body.appendChild(modal);
		fileBtn.focus();
	}
	function ensureGatorFolderUpload(frameDoc) {
		var upload = frameDoc.getElementById('btn-upload');
		if (!upload) { return; }
		var old = frameDoc.getElementById('kloxo-gator-upload-folder');
		if (old && old.parentNode) { old.parentNode.removeChild(old); }
		var input = frameDoc.getElementById('kloxo-gator-folder-input');
		if (!input) {
			input = frameDoc.createElement('input');
			input.type = 'file';
			input.id = 'kloxo-gator-folder-input';
			input.multiple = true;
			input.setAttribute('webkitdirectory', '');
			input.setAttribute('directory', '');
			input.hidden = true;
			input.addEventListener('change', function () {
				var pack = folderPackFromList(input.files);
				input.value = '';
				if (folderPackHasTree(pack) || pack.files.length) { gatorUploadFolderPack(frameDoc, pack); }
			});
			frameDoc.body.appendChild(input);
		}
		if (upload.getAttribute('data-kloxo-upload-modal') === '1') { return; }
		upload.setAttribute('data-kloxo-upload-modal', '1');
		upload.addEventListener('click', function (ev) {
			if (upload.getAttribute('data-kloxo-upload-go') === '1') {
				upload.removeAttribute('data-kloxo-upload-go');
				return;
			}
			if (upload.disabled || upload.getAttribute('data-allowed') === 'false') { return; }
			ev.preventDefault();
			ev.stopImmediatePropagation();
			openUploadChoice(function () {
				upload.setAttribute('data-kloxo-upload-go', '1');
				upload.click();
			}, function () {
				var folderIn = frameDoc.getElementById('kloxo-gator-folder-input');
				if (folderIn) { folderIn.click(); }
			});
		}, true);
	}
	function paintGatorFolderUpload(frameDoc) {
		ensureGatorFolderUpload(frameDoc);
	}
	function bindGatorFolderUpload(frameDoc) {
		if (!frameDoc || !frameDoc.documentElement) { return; }
		paintGatorFolderUpload(frameDoc);
		if (frameDoc.documentElement.getAttribute('data-kloxo-folder-upload') === '1') { return; }
		frameDoc.documentElement.setAttribute('data-kloxo-folder-upload', '1');
		var view = frameDoc.defaultView;
		if (!view) { return; }
		view.addEventListener('drop', function (ev) {
			clearGatorDrop(frameDoc);
			if (!folderDropHasDir(ev.dataTransfer)) { return; }
			ev.preventDefault();
			ev.stopImmediatePropagation();
			folderPackFromDrop(ev.dataTransfer).then(function (pack) {
				if (folderPackHasTree(pack) || pack.files.length) { gatorUploadFolderPack(frameDoc, pack); }
			});
		}, true);
		view.addEventListener('dragend', function () { clearGatorDrop(frameDoc); }, true);
	}
	function atlasFolderUploadOne(dir, rel, file, directory) {
		var body = new FormData();
		body.append('dir', dir);
		body.append('relative', rel);
		if (directory) { body.append('directory', '1'); }
		else { body.append('file', file, file.name); }
		return fetch('/theme/lbin/file-folder-upload.php', {
			method: 'POST',
			credentials: 'same-origin',
			body: body
		}).then(function (res) { return res.json(); });
	}
	function atlasUploadFolderPack(pack, dir, prog) {
		dir = cleanFolderPath(dir) || '/';
		var dirs = (pack.dirs || []).slice().sort(function (a, b) { return a.split('/').length - b.split('/').length; });
		var files = pack.files || [];
		var done = 0;
		if (prog) {
			prog.hidden = false;
			var lab = prog.querySelector('.fm-prog-lab');
			if (lab) { lab.textContent = files.length ? 'Uploading folder: 0 of ' + files.length : 'Creating folder…'; }
		}
		var chain = Promise.resolve();
		dirs.forEach(function (rel) {
			chain = chain.then(function () { return atlasFolderUploadOne(dir, rel, null, true); });
		});
		files.forEach(function (row) {
			chain = chain.then(function () {
				return atlasFolderUploadOne(dir, row.rel, row.file, false).then(function (info) {
					if (!info || !info.ok) { throw new Error((info && info.error) || 'upload'); }
					done += 1;
					if (prog) {
						var lab = prog.querySelector('.fm-prog-lab');
						if (lab) { lab.textContent = 'Uploading folder: ' + done + ' of ' + files.length; }
					}
				});
			});
		});
		return chain.then(function () {
			if (prog) {
				var lab = prog.querySelector('.fm-prog-lab');
				if (lab) { lab.textContent = 'Folder uploaded'; }
			}
			win.location.reload();
		}).catch(function () {
			if (prog) {
				var lab = prog.querySelector('.fm-prog-lab');
				if (lab) { lab.textContent = 'The folder could not be uploaded.'; }
			}
		});
	}
	function gatorCsrfToken(frameDoc) {
		var cookie = '';
		try { cookie = String(frameDoc.cookie || ''); } catch (e) { cookie = ''; }
		var parts = cookie.split(';');
		for (var i = 0; i < parts.length; i++) {
			var part = parts[i].trim();
			if (part.indexOf('filegator_csrf=') === 0) {
				try { return decodeURIComponent(part.slice(15)); } catch (e2) { return part.slice(15); }
			}
		}
		return '';
	}
	function gatorRefreshListing(frameDoc) {
		var refresh = frameDoc.getElementById('btn-refresh');
		if (refresh) { refresh.click(); return; }
		try { frameDoc.defaultView.location.hash = '#' + gatorCurrentPath(frameDoc); } catch (e) {}
	}
	function gatorListRow(target) {
		var row = target && target.closest ? target.closest('.file-table tbody tr') : null;
		if (!row || row.classList.contains('is-back')) { return null; }
		return row;
	}
	function gatorSelectSkip(target) {
		return !!(target && target.closest && target.closest('button, input, label, .row-menu'));
	}
	function gatorListRows(frameDoc) {
		return Array.prototype.filter.call(frameDoc.querySelectorAll('.file-table tbody tr'), function (row) {
			return !row.classList.contains('is-back') && row.querySelector('.row-check');
		});
	}
	function gatorSetChecked(row, on) {
		var box = row ? row.querySelector('.row-check') : null;
		if (!box || box.checked === !!on) { return; }
		box.checked = !!on;
		box.dispatchEvent(new Event('change', { bubbles: true }));
	}
	function gatorSelectOnly(frameDoc, row) {
		gatorListRows(frameDoc).forEach(function (item) { gatorSetChecked(item, item === row); });
		paintGatorTools(frameDoc);
	}
	function gatorSelectRange(frameDoc, from, to) {
		var rows = gatorListRows(frameDoc);
		var a = rows.indexOf(from);
		var b = rows.indexOf(to);
		if (a < 0 || b < 0) { return; }
		var start = Math.min(a, b);
		var end = Math.max(a, b);
		rows.forEach(function (item, i) { gatorSetChecked(item, i >= start && i <= end); });
		paintGatorTools(frameDoc);
	}
	function gatorOpenFolderRow(frameDoc, row) {
		var link = row ? row.querySelector('a.file-name.is-dir') : null;
		var href = link ? (link.getAttribute('href') || '') : '';
		if (href.charAt(0) === '#') {
			frameDoc.defaultView.location.hash = href;
		}
	}
	function bindGatorRowSelect(frameDoc) {
		if (!frameDoc || !frameDoc.documentElement) { return; }
		if (frameDoc.documentElement.getAttribute('data-kloxo-row-select') === '1') { return; }
		frameDoc.documentElement.setAttribute('data-kloxo-row-select', '1');
		var drag = null;
		var anchor = null;
		frameDoc.addEventListener('mousedown', function (ev) {
			if (ev.button !== 0 || ev.metaKey || ev.ctrlKey || ev.altKey) { return; }
			if (gatorSelectSkip(ev.target)) { return; }
			var row = gatorListRow(ev.target);
			if (!row) { return; }
			if (ev.shiftKey) { ev.preventDefault(); return; }
			ev.preventDefault();
			drag = { anchor: row, last: row, dragged: false };
		}, true);
		frameDoc.addEventListener('mousemove', function (ev) {
			if (!drag || !(ev.buttons & 1)) { return; }
			var row = gatorListRow(ev.target);
			if (!row || row === drag.last) { return; }
			drag.dragged = true;
			drag.last = row;
			gatorSelectRange(frameDoc, drag.anchor, row);
			anchor = drag.anchor;
		}, true);
		frameDoc.addEventListener('mouseup', function () {
			if (drag && drag.dragged) { frameDoc.documentElement.setAttribute('data-kloxo-row-dragged', '1'); }
			drag = null;
		}, true);
		frameDoc.addEventListener('click', function (ev) {
			if (ev.button !== 0) { return; }
			if (gatorSelectSkip(ev.target)) { return; }
			var row = gatorListRow(ev.target);
			if (!row) { return; }
			ev.preventDefault();
			ev.stopImmediatePropagation();
			if (frameDoc.documentElement.getAttribute('data-kloxo-row-dragged') === '1') {
				frameDoc.documentElement.removeAttribute('data-kloxo-row-dragged');
				return;
			}
			if (ev.shiftKey) {
				gatorSelectRange(frameDoc, anchor && gatorListRows(frameDoc).indexOf(anchor) >= 0 ? anchor : row, row);
				return;
			}
			if (ev.metaKey || ev.ctrlKey) {
				var box = row.querySelector('.row-check');
				gatorSetChecked(row, !(box && box.checked));
				anchor = row;
				paintGatorTools(frameDoc);
				return;
			}
			gatorSelectOnly(frameDoc, row);
			anchor = row;
		}, true);
		frameDoc.addEventListener('change', function (ev) {
			var box = ev.target;
			if (!box || !box.matches || !box.matches('.file-table input[type="checkbox"]')) { return; }
			paintGatorTools(frameDoc);
		}, true);
		frameDoc.addEventListener('dblclick', function (ev) {
			if (gatorSelectSkip(ev.target)) { return; }
			var row = gatorListRow(ev.target);
			if (!row || !gatorRowIsDir(row)) { return; }
			ev.preventDefault();
			ev.stopImmediatePropagation();
			gatorOpenFolderRow(frameDoc, row);
		}, true);
	}
	function closeImageViewer() {
		var modal = doc.getElementById('kloxo-image-modal');
		if (modal && modal.parentNode) { modal.parentNode.removeChild(modal); }
		doc.removeEventListener('keydown', onImageKey, true);
	}
	function onImageKey(ev) {
		if (ev.key === 'Escape') { ev.preventDefault(); closeImageViewer(); }
	}
	function openImageViewer(path, name) {
		if (!path) { return; }
		closeImageViewer();
		var modal = doc.createElement('div');
		modal.id = 'kloxo-image-modal';
		modal.className = 'kloxo-image-modal';
		modal.setAttribute('role', 'dialog');
		modal.setAttribute('aria-modal', 'true');
		modal.setAttribute('aria-label', name ? ('View ' + name) : 'View');
		var card = doc.createElement('div');
		card.className = 'kloxo-image-card';
		var head = doc.createElement('div');
		head.className = 'kloxo-image-head';
		head.textContent = name || 'View';
		var body = doc.createElement('div');
		body.className = 'kloxo-image-body';
		var img = doc.createElement('img');
		img.alt = name || '';
		img.src = '/theme/lbin/file-preview.php?path=' + encodeURIComponent(path);
		var fail = doc.createElement('p');
		fail.className = 'kloxo-image-fail';
		fail.hidden = true;
		fail.textContent = 'This image could not be previewed.';
		img.addEventListener('error', function () {
			img.hidden = true;
			fail.hidden = false;
		});
		body.appendChild(img);
		body.appendChild(fail);
		var foot = doc.createElement('div');
		foot.className = 'kloxo-image-foot';
		var close = doc.createElement('button');
		close.type = 'button';
		close.className = 'kloxo-image-close';
		close.textContent = 'Close';
		foot.appendChild(close);
		card.appendChild(head);
		card.appendChild(body);
		card.appendChild(foot);
		modal.appendChild(card);
		close.addEventListener('click', closeImageViewer);
		modal.addEventListener('click', function (ev) { if (ev.target === modal) { closeImageViewer(); } });
		doc.addEventListener('keydown', onImageKey, true);
		doc.body.appendChild(modal);
		close.focus();
	}
	function closePlainEditor() {
		var modal = doc.getElementById('kloxo-edit-modal');
		if (modal && modal.parentNode) { modal.parentNode.removeChild(modal); }
		doc.removeEventListener('keydown', onPlainEditKey, true);
	}
	function onPlainEditKey(ev) {
		if (ev.key === 'Escape') { ev.preventDefault(); closePlainEditor(); }
	}
	function openPlainEditor(path, name) {
		if (!path) { return; }
		closePlainEditor();
		var modal = doc.createElement('div');
		modal.id = 'kloxo-edit-modal';
		modal.className = 'kloxo-edit-modal';
		modal.setAttribute('role', 'dialog');
		modal.setAttribute('aria-modal', 'true');
		modal.setAttribute('aria-label', name ? ('Edit ' + name) : 'Edit');
		var card = doc.createElement('div');
		card.className = 'kloxo-edit-card';
		var head = doc.createElement('div');
		head.className = 'kloxo-edit-head';
		head.textContent = name || 'Edit';
		var body = doc.createElement('div');
		body.className = 'kloxo-edit-body';
		var area = doc.createElement('textarea');
		area.className = 'kloxo-edit-text';
		area.setAttribute('spellcheck', 'false');
		area.disabled = true;
		var fail = doc.createElement('p');
		fail.className = 'kloxo-edit-fail';
		fail.hidden = true;
		body.appendChild(area);
		body.appendChild(fail);
		var foot = doc.createElement('div');
		foot.className = 'kloxo-edit-foot';
		var close = doc.createElement('button');
		close.type = 'button';
		close.className = 'kloxo-edit-close';
		close.textContent = 'Close';
		var save = doc.createElement('button');
		save.type = 'button';
		save.className = 'kloxo-edit-save';
		save.textContent = 'Save';
		save.disabled = true;
		foot.appendChild(close);
		foot.appendChild(save);
		card.appendChild(head);
		card.appendChild(body);
		card.appendChild(foot);
		modal.appendChild(card);
		close.addEventListener('click', closePlainEditor);
		modal.addEventListener('click', function (ev) { if (ev.target === modal) { closePlainEditor(); } });
		save.addEventListener('click', function () {
			save.disabled = true;
			fetch('/theme/lbin/file-edit.php', {
				method: 'POST',
				credentials: 'same-origin',
				headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
				body: JSON.stringify({ path: path, content: area.value })
			}).then(function (res) {
				return res.json().catch(function () { return { ok: false, error: 'The file could not be saved.' }; });
			}).then(function (info) {
				if (!info || !info.ok) {
					fail.hidden = false;
					fail.textContent = (info && info.error) || 'The file could not be saved.';
					save.disabled = false;
					return;
				}
				closePlainEditor();
				var frame = doc.querySelector('iframe.fm-gator-frame');
				var frameDoc = null;
				try { frameDoc = frame && frame.contentDocument; } catch (e) { frameDoc = null; }
				if (frameDoc) { gatorRefreshListing(frameDoc); }
			}).catch(function () {
				fail.hidden = false;
				fail.textContent = 'The file could not be saved.';
				save.disabled = false;
			});
		});
		doc.addEventListener('keydown', onPlainEditKey, true);
		doc.body.appendChild(modal);
		fetch('/theme/lbin/file-edit.php?path=' + encodeURIComponent(path), {
			credentials: 'same-origin',
			headers: { Accept: 'application/json' }
		}).then(function (res) {
			return res.json().catch(function () { return { ok: false, error: 'That file could not be opened.' }; });
		}).then(function (info) {
			if (!info || !info.ok) {
				area.hidden = true;
				fail.hidden = false;
				fail.textContent = (info && info.error) || 'That file could not be opened.';
				return;
			}
			area.disabled = false;
			area.value = info.content == null ? '' : String(info.content);
			save.disabled = false;
			area.focus();
		}).catch(function () {
			area.hidden = true;
			fail.hidden = false;
			fail.textContent = 'That file could not be opened.';
		});
	}
	function bindGatorPlainEdit(frameDoc) {
		if (!frameDoc || !frameDoc.documentElement) { return; }
		if (frameDoc.documentElement.getAttribute('data-kloxo-plain-edit') === '1') { return; }
		frameDoc.documentElement.setAttribute('data-kloxo-plain-edit', '1');
		frameDoc.addEventListener('contextmenu', function (ev) {
			var row = gatorListRow(ev.target);
			if (!row || gatorRowIsDir(row) || !gatorNoExt(gatorEntryName(row))) { return; }
			frameDoc.defaultView.setTimeout(function () {
				var menu = frameDoc.querySelector('.row-menu');
				if (!menu || menu.querySelector('.row-menu-item[data-action="edit"]')) { return; }
				var box = row.querySelector('.row-check');
				var path = box ? (box.getAttribute('data-path') || '') : '';
				if (!path) { return; }
				var item = frameDoc.createElement('button');
				item.type = 'button';
				item.className = 'row-menu-item';
				item.setAttribute('role', 'menuitem');
				item.setAttribute('data-action', 'edit');
				var icon = frameDoc.createElement('span');
				icon.className = 'row-menu-icon';
				var label = frameDoc.createElement('span');
				label.textContent = 'Edit';
				item.appendChild(icon);
				item.appendChild(label);
				item.addEventListener('click', function (clickEv) {
					clickEv.preventDefault();
					clickEv.stopPropagation();
					if (menu.parentNode) { menu.parentNode.removeChild(menu); }
					openPlainEditor(path, gatorEntryName(row));
				});
				menu.insertBefore(item, menu.firstChild);
			}, 0);
		}, true);
	}
	function closeOwnModal() {
		var modal = doc.getElementById('kloxo-own-modal');
		if (modal && modal.parentNode) { modal.parentNode.removeChild(modal); }
		doc.removeEventListener('keydown', onOwnKey, true);
	}
	function onOwnKey(ev) {
		if (ev.key === 'Escape') { ev.preventDefault(); closeOwnModal(); }
	}
	function fileOwnerRequest(method, path, body) {
		var init = { method: method, credentials: 'same-origin', headers: { Accept: 'application/json' } };
		var url = '/theme/lbin/file-owner.php';
		if (method === 'GET') { url += '?path=' + encodeURIComponent(path); }
		if (body) {
			init.headers['Content-Type'] = 'application/json';
			init.body = JSON.stringify(body);
		}
		return fetch(url, init).then(function (res) {
			return res.json().catch(function () { return { ok: false, error: 'Ownership is not available.' }; });
		});
	}
	function openOwnModal(path, isDir) {
		if (!path) { return; }
		closeOwnModal();
		var modal = doc.createElement('div');
		modal.id = 'kloxo-own-modal';
		modal.className = 'kloxo-own-modal';
		modal.setAttribute('role', 'dialog');
		modal.setAttribute('aria-modal', 'true');
		modal.setAttribute('aria-label', 'Ownership');
		var card = doc.createElement('div');
		card.className = 'kloxo-own-card';
		var head = doc.createElement('div');
		head.className = 'kloxo-own-head';
		head.textContent = 'Ownership';
		var body = doc.createElement('div');
		body.className = 'kloxo-own-body';
		body.textContent = 'Loading…';
		var foot = doc.createElement('div');
		foot.className = 'kloxo-own-foot';
		var apply = doc.createElement('button');
		apply.type = 'button';
		apply.className = 'kloxo-own-apply';
		apply.textContent = 'Apply';
		apply.disabled = true;
		var close = doc.createElement('button');
		close.type = 'button';
		close.className = 'kloxo-own-close';
		close.textContent = 'Close';
		foot.appendChild(apply);
		foot.appendChild(close);
		card.appendChild(head);
		card.appendChild(body);
		card.appendChild(foot);
		modal.appendChild(card);
		close.addEventListener('click', closeOwnModal);
		modal.addEventListener('click', function (ev) { if (ev.target === modal) { closeOwnModal(); } });
		doc.addEventListener('keydown', onOwnKey, true);
		doc.body.appendChild(modal);
		fileOwnerRequest('GET', path).then(function (info) {
			if (!modal.parentNode) { return; }
			body.textContent = '';
			if (!info || !info.ok) {
				body.textContent = (info && info.error) ? info.error : 'Ownership is not available.';
				return;
			}
			var name = doc.createElement('p');
			name.className = 'kloxo-own-path';
			name.textContent = info.path || path;
			body.appendChild(name);
			var now = doc.createElement('p');
			now.className = 'kloxo-own-now';
			now.textContent = 'Currently ' + (info.owner || '—') + ' : ' + (info.group || '—');
			body.appendChild(now);
			function field(label, values, current) {
				var lab = doc.createElement('label');
				lab.className = 'kloxo-own-field';
				var span = doc.createElement('span');
				span.textContent = label;
				var sel = doc.createElement('select');
				(values || []).forEach(function (value) {
					var opt = doc.createElement('option');
					opt.value = value;
					opt.textContent = value;
					if (value === current) { opt.selected = true; }
					sel.appendChild(opt);
				});
				lab.appendChild(span);
				lab.appendChild(sel);
				body.appendChild(lab);
				return sel;
			}
			var userSel = field('User', info.users, info.owner);
			var groupSel = field('Group', info.groups, info.group);
			var rec = null;
			if (isDir || info.type === 'dir') {
				var recLab = doc.createElement('label');
				recLab.className = 'kloxo-own-rec';
				rec = doc.createElement('input');
				rec.type = 'checkbox';
				recLab.appendChild(rec);
				recLab.appendChild(doc.createTextNode(' Also change everything inside this folder'));
				body.appendChild(recLab);
			}
			if (!info.can_change) {
				userSel.disabled = true;
				groupSel.disabled = true;
				if (rec) { rec.disabled = true; }
				apply.hidden = true;
				return;
			}
			apply.disabled = false;
			apply.addEventListener('click', function () {
				apply.disabled = true;
				fileOwnerRequest('POST', path, {
					path: path,
					user: userSel.value,
					group: groupSel.value,
					recursive: !!(rec && rec.checked)
				}).then(function (saved) {
					if (!saved || !saved.ok) {
						apply.disabled = false;
						now.textContent = (saved && saved.error) ? saved.error : 'Ownership could not be changed.';
						return;
					}
					closeOwnModal();
				}).catch(function () {
					apply.disabled = false;
					now.textContent = 'Ownership could not be changed.';
				});
			});
			userSel.focus();
		}).catch(function () {
			if (modal.parentNode) { body.textContent = 'Ownership is not available.'; }
		});
	}
	function fileTrashRequest(method, body) {
		var init = { method: method, credentials: 'same-origin', headers: { Accept: 'application/json' } };
		if (body) {
			init.headers['Content-Type'] = 'application/json';
			init.body = JSON.stringify(body);
		}
		return fetch('/theme/lbin/file-trash.php', init).then(function (res) {
			return res.json().catch(function () { return { ok: false, error: 'Trash is not available.' }; });
		});
	}
	function gatorSelectedPaths(frameDoc) {
		return Array.prototype.map.call(frameDoc.querySelectorAll('.row-check:checked'), function (box) {
			return box.getAttribute('data-path') || '';
		}).filter(Boolean);
	}
	function gatorDeleteHit(target) {
		return !!(gatorClosest(target, '#btn-batch-delete')
			|| gatorClosest(target, '.kloxo-gator-cmd[data-cmd="delete"]')
			|| gatorClosest(target, '.row-menu-item[data-action="delete"]'));
	}
	function gatorMenuDeletePath(frameDoc, target) {
		var menu = gatorClosest(target, '.row-menu') || (frameDoc ? frameDoc.querySelector('.row-menu') : null);
		var label = menu ? String(menu.getAttribute('aria-label') || '') : '';
		var name = label.replace(/^Actions for\s+/i, '');
		var path = '';
		if (!frameDoc || !name) { return ''; }
		Array.prototype.forEach.call(frameDoc.querySelectorAll('.search-result'), function (row) {
			var n = row.querySelector('.search-result-name');
			var p = row.querySelector('.search-result-path');
			if (!path && n && p && clean(n.textContent) === name) { path = clean(p.textContent); }
		});
		if (path) { return path; }
		Array.prototype.forEach.call(frameDoc.querySelectorAll('.file-table tbody tr'), function (row) {
			var box = row.querySelector('.row-check');
			if (!path && gatorEntryName(row) === name && box && box.getAttribute('data-path')) {
				path = box.getAttribute('data-path');
			}
		});
		return path;
	}
	function closeTrashModal(hostDoc) {
		var modal = hostDoc.getElementById('kloxo-trash-modal');
		if (modal && modal.parentNode) { modal.parentNode.removeChild(modal); }
	}
	function openTrashConfirm(hostDoc, paths, onDone, permanent, ids) {
		closeTrashModal(hostDoc);
		var modal = hostDoc.createElement('div');
		modal.id = 'kloxo-trash-modal';
		modal.className = 'kloxo-trash-modal';
		modal.setAttribute('role', 'dialog');
		modal.setAttribute('aria-modal', 'true');
		modal.setAttribute('aria-label', 'Trash');
		var card = hostDoc.createElement('div');
		card.className = 'kloxo-trash-card';
		var head = hostDoc.createElement('div');
		head.className = 'kloxo-trash-head';
		head.textContent = 'Trash';
		var body = hostDoc.createElement('div');
		body.className = 'kloxo-trash-body';
		var ask = hostDoc.createElement('p');
		ask.textContent = permanent
			? 'Are you sure you want to permanently delete the following files?'
			: 'Are you sure you want to move the following files to the trash?';
		body.appendChild(ask);
		paths.forEach(function (path) {
			var line = hostDoc.createElement('div');
			line.className = 'kloxo-trash-path';
			line.textContent = path;
			body.appendChild(line);
		});
		var skip = null;
		if (!permanent) {
			var skipLab = hostDoc.createElement('label');
			skipLab.className = 'kloxo-trash-skip';
			skip = hostDoc.createElement('input');
			skip.type = 'checkbox';
			skipLab.appendChild(skip);
			skipLab.appendChild(hostDoc.createTextNode(' Skip the trash and permanently delete the files'));
			body.appendChild(skipLab);
		}
		var foot = hostDoc.createElement('div');
		foot.className = 'kloxo-trash-foot';
		var confirm = hostDoc.createElement('button');
		confirm.type = 'button';
		confirm.className = 'kloxo-trash-confirm';
		confirm.textContent = 'Confirm';
		var cancel = hostDoc.createElement('button');
		cancel.type = 'button';
		cancel.className = 'kloxo-trash-cancel';
		cancel.textContent = 'Cancel';
		foot.appendChild(confirm);
		foot.appendChild(cancel);
		card.appendChild(head);
		card.appendChild(body);
		card.appendChild(foot);
		modal.appendChild(card);
		function shut() { closeTrashModal(hostDoc); }
		cancel.addEventListener('click', shut);
		modal.addEventListener('click', function (ev) { if (ev.target === modal) { shut(); } });
		confirm.addEventListener('click', function () {
			confirm.disabled = true;
			var action = permanent ? 'empty' : ((skip && skip.checked) ? 'purge' : 'move');
			var payload = permanent ? { action: 'empty', ids: ids || paths } : { action: action, paths: paths };
			fileTrashRequest('POST', payload).then(function (info) {
				if (!info || !info.ok) {
					confirm.disabled = false;
					ask.textContent = (info && info.error) ? info.error : 'The files could not be deleted.';
					return;
				}
				shut();
				if (onDone) { onDone(); }
			}).catch(function () {
				confirm.disabled = false;
				ask.textContent = 'The files could not be deleted.';
			});
		});
		hostDoc.body.appendChild(modal);
		confirm.focus();
	}
	function openTrashViewer(hostDoc, onDone) {
		closeTrashModal(hostDoc);
		var modal = hostDoc.createElement('div');
		modal.id = 'kloxo-trash-modal';
		modal.className = 'kloxo-trash-modal';
		modal.setAttribute('role', 'dialog');
		modal.setAttribute('aria-modal', 'true');
		modal.setAttribute('aria-label', 'Trash');
		var card = hostDoc.createElement('div');
		card.className = 'kloxo-trash-card kloxo-trash-view';
		var head = hostDoc.createElement('div');
		head.className = 'kloxo-trash-head';
		head.textContent = 'Trash';
		var body = hostDoc.createElement('div');
		body.className = 'kloxo-trash-body';
		body.textContent = 'Loading…';
		var foot = hostDoc.createElement('div');
		foot.className = 'kloxo-trash-foot';
		var restore = hostDoc.createElement('button');
		restore.type = 'button';
		restore.textContent = 'Restore';
		var purge = hostDoc.createElement('button');
		purge.type = 'button';
		purge.className = 'kloxo-trash-confirm';
		purge.textContent = 'Delete permanently';
		var close = hostDoc.createElement('button');
		close.type = 'button';
		close.className = 'kloxo-trash-cancel';
		close.textContent = 'Close';
		foot.appendChild(restore);
		foot.appendChild(purge);
		foot.appendChild(close);
		card.appendChild(head);
		card.appendChild(body);
		card.appendChild(foot);
		modal.appendChild(card);
		function shut() { closeTrashModal(hostDoc); }
		close.addEventListener('click', shut);
		modal.addEventListener('click', function (ev) { if (ev.target === modal) { shut(); } });
		function chosen() {
			return Array.prototype.map.call(body.querySelectorAll('input[type="checkbox"]:checked'), function (box) {
				return box.value;
			});
		}
		function paint(info) {
			body.textContent = '';
			var items = info && info.items ? info.items : [];
			if (!items.length) {
				body.textContent = 'The trash is empty.';
				return;
			}
			items.forEach(function (item) {
				var row = hostDoc.createElement('label');
				row.className = 'kloxo-trash-item';
				var box = hostDoc.createElement('input');
				box.type = 'checkbox';
				box.value = item.id;
				row.appendChild(box);
				var text = hostDoc.createElement('span');
				text.textContent = (item.path || item.name || '') + (item.name && item.path && item.path.indexOf(item.name) < 0 ? ' (' + item.name + ')' : '');
				row.appendChild(text);
				body.appendChild(row);
			});
		}
		fileTrashRequest('GET').then(paint).catch(function () { body.textContent = 'The trash could not be opened.'; });
		restore.addEventListener('click', function () {
			var ids = chosen();
			if (!ids.length) { return; }
			restore.disabled = true;
			fileTrashRequest('POST', { action: 'restore', ids: ids }).then(function (info) {
				if (!info || !info.ok) {
					restore.disabled = false;
					body.textContent = (info && info.error) ? info.error : 'The items could not be restored.';
					return;
				}
				shut();
				if (onDone) { onDone(); }
			}).catch(function () {
				restore.disabled = false;
				body.textContent = 'The items could not be restored.';
			});
		});
		purge.addEventListener('click', function () {
			var ids = chosen();
			if (!ids.length) { return; }
			var labels = Array.prototype.map.call(body.querySelectorAll('input[type="checkbox"]:checked'), function (box) {
				return box.parentNode && box.parentNode.textContent ? box.parentNode.textContent.trim() : box.value;
			});
			openTrashConfirm(hostDoc, labels, function () {
				if (onDone) { onDone(); }
			}, true, ids);
		});
		hostDoc.body.appendChild(modal);
	}
	function hideGatorTrashFolder(frameDoc) {
		Array.prototype.forEach.call(frameDoc.querySelectorAll('.file-table tbody tr'), function (row) {
			var name = gatorEntryName(row);
			row.hidden = name === '.trash';
		});
	}
	function gatorIsTrashPath(path) {
		path = String(path || '');
		return path === '/.trash' || path.indexOf('/.trash/') === 0;
	}
	function hideGatorTrashTree(frameDoc) {
		Array.prototype.forEach.call(frameDoc.querySelectorAll('#tree-panel .tree-name[data-path]'), function (btn) {
			var path = btn.getAttribute('data-path') || '';
			var node = btn.closest ? btn.closest('.tree-node') : btn.parentNode;
			if (node) { node.hidden = gatorIsTrashPath(path); }
		});
	}
	function leaveGatorTrashPath(frameDoc) {
		var crumbs = gatorCrumbs(frameDoc);
		var path = crumbs.length ? String(crumbs[crumbs.length - 1].path || '') : '';
		if (!gatorIsTrashPath(path)) { return false; }
		if (frameDoc.documentElement.getAttribute('data-kloxo-trash-leave') === '1') { return true; }
		frameDoc.documentElement.setAttribute('data-kloxo-trash-leave', '1');
		try { frameDoc.defaultView.location.hash = '#/'; } catch (e) {}
		openTrashViewer(doc, function () {
			var refresh = frameDoc.getElementById('btn-refresh');
			if (refresh) { refresh.click(); }
		});
		win.setTimeout(function () {
			frameDoc.documentElement.removeAttribute('data-kloxo-trash-leave');
		}, 800);
		return true;
	}
	function ensureGatorTrashButton(frameDoc) {
		var bar = frameDoc.querySelector('.pathbar-actions');
		if (!bar || bar.querySelector('#kloxo-gator-trash')) { return; }
		var btn = frameDoc.createElement('button');
		btn.type = 'button';
		btn.id = 'kloxo-gator-trash';
		btn.className = 'kloxo-gator-trash';
		btn.setAttribute('aria-label', 'Trash');
		btn.title = 'Trash';
		btn.addEventListener('click', function () {
			openTrashViewer(doc, function () {
				var refresh = frameDoc.getElementById('btn-refresh');
				if (refresh) { refresh.click(); }
			});
		});
		var del = bar.querySelector('.kloxo-gator-cmd[data-cmd="delete"]');
		if (del && del.nextSibling) { bar.insertBefore(btn, del.nextSibling); }
		else { bar.appendChild(btn); }
	}
	function bindGatorTrash(frameDoc) {
		if (!frameDoc || !frameDoc.documentElement) { return; }
		ensureGatorTrashButton(frameDoc);
		hideGatorTrashFolder(frameDoc);
		hideGatorTrashTree(frameDoc);
		if (leaveGatorTrashPath(frameDoc)) { return; }
		if (frameDoc.documentElement.getAttribute('data-kloxo-trash') === '1') { return; }
		frameDoc.documentElement.setAttribute('data-kloxo-trash', '1');
		frameDoc.addEventListener('click', function (ev) {
			if (!gatorDeleteHit(ev.target)) { return; }
			ev.preventDefault();
			ev.stopImmediatePropagation();
			var paths = gatorSelectedPaths(frameDoc);
			var menuPath = gatorMenuDeletePath(frameDoc, ev.target);
			if (menuPath) { paths = [menuPath]; }
			var menuRow = gatorClosest(ev.target, 'tr');
			if (!paths.length && menuRow) {
				var box = menuRow.querySelector('.row-check');
				if (box && box.getAttribute('data-path')) { paths = [box.getAttribute('data-path')]; }
			}
			var openMenu = frameDoc.querySelector('.row-menu');
			if (openMenu && openMenu.parentNode) { openMenu.parentNode.removeChild(openMenu); }
			if (!paths.length) { return; }
			openTrashConfirm(doc, paths, function () {
				var refresh = frameDoc.getElementById('btn-refresh');
				if (refresh) { refresh.click(); }
			});
		}, true);
	}
	function gatorResume(frame) {
		if (!frame || win.__kloxoFmResume) { return; }
		var open = frame.getAttribute('data-kloxo-open') || '';
		if (open === '') { return; }
		win.__kloxoFmResume = true;
		frame.src = open;
		win.setTimeout(function () { win.__kloxoFmResume = false; }, 2500);
	}
	function gatorFrameLostSession(frameDoc) {
		if (!frameDoc) { return false; }
		var login = frameDoc.getElementById('login-view');
		return !!(login && !login.classList.contains('hidden') && !login.hasAttribute('hidden'));
	}
	function gatorFrameOnApp(frameDoc) {
		try {
			var path = String(frameDoc.location.pathname || '');
			return path.indexOf('/filegator') === 0 && path.indexOf('/filegator/auth/') !== 0;
		} catch (e) {
			return false;
		}
	}
	function checkGatorSession(frame) {
		var frameDoc = null;
		var frameWin = null;
		try { frameDoc = frame.contentDocument; } catch (e) { frameDoc = null; }
		try { frameWin = frame.contentWindow; } catch (e) { frameWin = null; }
		if (gatorFrameLostSession(frameDoc)) { gatorResume(frame); return; }
		if (!frameDoc || !gatorFrameOnApp(frameDoc) || !frameWin || typeof frameWin.fetch !== 'function') { return; }
		frameWin.fetch('/filegator/api/auth/me', {
			credentials: 'same-origin',
			headers: { Accept: 'application/json' }
		}).then(function (res) {
			if (res.status === 401) { gatorResume(frame); return null; }
			var type = String(res.headers.get('content-type') || '');
			if (type.indexOf('text/html') === -1) { return null; }
			return res.text().then(function (html) {
				if (String(html).indexOf('top.location') !== -1 && String(html).indexOf('/login/') !== -1) {
					try { (win.top || win).location.href = '/login/'; } catch (e) { win.location.href = '/login/'; }
				}
			});
		}).catch(function () {});
	}
	function watchGatorCard(frame, hero, d) {
		var timer = 0;
		var sessionTimer = 0;
		function paint() {
			var frameDoc = null;
			try { frameDoc = frame.contentDocument; } catch (e) { frameDoc = null; }
			if (gatorFrameLostSession(frameDoc)) { gatorResume(frame); return; }
			if (!frameDoc || !frameDoc.querySelector('.file-table')) { return; }
			var theme = doc.documentElement.getAttribute('data-theme');
			if (theme) { frameDoc.documentElement.setAttribute('data-theme', theme); }
			else { frameDoc.documentElement.removeAttribute('data-theme'); }
			paintGatorKinds(frameDoc);
			paintGatorTimes(frameDoc);
			paintGatorTools(frameDoc);
			if (win.AtlasChrome && typeof win.AtlasChrome.bindFrameTips === 'function') {
				try { win.AtlasChrome.bindFrameTips(frame); } catch (eTip) {}
			}
			paintGatorMoveConfirm(frameDoc);
			paintGatorSearchModal(frameDoc);
			bindGatorRowSelect(frameDoc);
			bindGatorMenuDismiss(frameDoc);
			bindGatorTrash(frameDoc);
			paintGatorListingCount(frameDoc);
			bindGatorPlainEdit(frameDoc);
			paintGatorToolbarOrder(frameDoc);
			bindGatorFolderUpload(frameDoc);
			paintGatorTreeJump(frameDoc);
			paintGatorTreeWidth(frameDoc);
			ensureGatorTreeBuilt(frameDoc);
			var crumbs = gatorCrumbs(frameDoc);
			paintGatorPerms(frameDoc, crumbs.length ? crumbs[crumbs.length - 1].path : '/');
			var next = folderCard(d, crumbs, gatorCount(frameDoc), true);
			if (hero.parentNode) { hero.parentNode.replaceChild(next, hero); }
			hero = next;
			var openPath = crumbs.length ? crumbs[crumbs.length - 1].path : '/';
			syncUploadTab(openPath);
			fitGatorFrame(frame);
		}
		function schedule() {
			if (timer) { return; }
			timer = win.setTimeout(function () {
				timer = 0;
				paint();
			}, 40);
		}
		frame.addEventListener('load', function () {
			checkGatorSession(frame);
			openListedFolder(frame, d);
			try { bindGatorMoveGuard(frame.contentDocument); } catch (e) {}
			try { bindGatorSearchModal(frame.contentDocument); } catch (e) {}
			try { bindGatorRowSelect(frame.contentDocument); } catch (e) {}
			try { bindGatorMenuDismiss(frame.contentDocument); } catch (e) {}
			try { bindGatorTrash(frame.contentDocument); } catch (e) {}
			try { bindGatorPlainEdit(frame.contentDocument); } catch (e) {}
			try { bindGatorFolderUpload(frame.contentDocument); } catch (e) {}
			try { paintGatorTreeJump(frame.contentDocument); } catch (e) {}
			try { paintGatorTreeWidth(frame.contentDocument); } catch (e) {}
			try { ensureGatorTreeBuilt(frame.contentDocument); } catch (e) {}
			paint();
			try {
				var watch = new MutationObserver(schedule);
				watch.observe(frame.contentDocument.documentElement, { childList: true, subtree: true });
			} catch (e) {}
		});
		win.addEventListener('resize', function () {
			fitGatorFrame(frame);
			try { paintGatorTreeWidth(frame.contentDocument); } catch (e) {}
		});
		fitGatorFrame(frame);
		openListedFolder(frame, d);
		checkGatorSession(frame);
		sessionTimer = win.setInterval(function () { checkGatorSession(frame); }, 4000);
		win.addEventListener('pagehide', function () {
			if (sessionTimer) { win.clearInterval(sessionTimer); sessionTimer = 0; }
		});
	}
	function buildFilegator(url) {
		var content = contentEl();
		if (!content || content.querySelector('.fm')) { return; }
		var d = data();
		var sec = el('section', 'fm fm-gator');
		var hero = folderCard(d, [{ name: 'Home', path: '/', href: '#' }], 0, true);
		sec.appendChild(hero);
		var frame = el('iframe', 'fm-gator-frame');
		ensureGatorTreePref();
		frame.src = url;
		frame.setAttribute('data-kloxo-open', url);
		frame.setAttribute('aria-label', 'File Manager');
		frame.setAttribute('referrerpolicy', 'no-referrer');
		sec.appendChild(frame);
		mount(content, sec);
		hideTabs();
		watchGatorCard(frame, hero, d);
		bindGatorMenuDismissParent();
	}
	var infoGen = 0;
	function closeInfo() {
		var root = doc.getElementById('kloxo-info');
		if (root && root.parentNode) { root.parentNode.removeChild(root); }
		doc.removeEventListener('keydown', onInfoKey, true);
	}
	function onInfoKey(ev) {
		if (ev.key === 'Escape') { ev.preventDefault(); closeInfo(); }
	}
	function infoFact(list, label, value) {
		var row = el('div', 'fm-info-row');
		row.appendChild(txt('dt', null, label));
		var val = txt('dd', null, value || '—');
		row.appendChild(val);
		list.appendChild(row);
		return val;
	}
	function infoKind(r) {
		if (r.kind === 'folder' || r.kind === 'up' || r.kind === 'trash') { return 'Folder'; }
		if (r.kind === 'link') { return 'Link'; }
		if (r.kind === 'image') { return 'Image'; }
		var label = fileLabel(r.kind, r.name);
		return label ? (label + ' file') : 'File';
	}
	function linkKind(targetType) {
		if (targetType === 'dir') { return 'Link to folder'; }
		if (targetType === 'file') { return 'Link to file'; }
		if (targetType === 'missing') { return 'Broken link'; }
		if (targetType === 'outside') { return 'Link outside this folder'; }
		return 'Link';
	}
	function downloadFile(r) {
		var href = r && r.downloadHref ? String(r.downloadHref) : '';
		if (!href) { return; }
		var a = doc.createElement('a');
		a.href = href;
		a.setAttribute('download', r.name || '');
		a.setAttribute('data-kloxo-nobusy', '');
		doc.body.appendChild(a);
		a.click();
		doc.body.removeChild(a);
	}
	function openItem(r) {
		if (!r || r.kind === 'up') { return; }
		closeInfo();
		if ((r.kind === 'folder' || r.kind === 'link') && r.href) {
			openFolder(r.href, true);
		}
	}
	var atlasNameOpenTimer = 0;
	function infoPath(r) {
		var raw = String(r.id || '');
		if (raw.charAt(0) === '/' && raw.indexOf('..') === -1) { return raw; }
		return r.name || '';
	}
	function symbolicMode(mode) {
		mode = String(mode || '');
		if (!/^[0-7]{3,4}$/.test(mode)) { return ''; }
		var bits = mode.slice(-3);
		var out = '';
		for (var i = 0; i < 3; i++) {
			var n = parseInt(bits.charAt(i), 10);
			out += (n & 4 ? 'r' : '-') + (n & 2 ? 'w' : '-') + (n & 1 ? 'x' : '-');
		}
		return out;
	}
	function openInfo(r) {
		if (!r || !r.name || r.kind === 'up') { return; }
		closeInfo();
		var mine = ++infoGen;
		var root = el('div', 'fm-info');
		root.id = 'kloxo-info';
		root.setAttribute('role', 'dialog');
		root.setAttribute('aria-modal', 'true');
		root.setAttribute('aria-labelledby', 'kloxo-info-title');
		var back = el('button', 'fm-info-back');
		back.type = 'button';
		back.setAttribute('aria-label', 'Close');
		back.addEventListener('click', closeInfo);
		var panel = el('aside', 'fm-info-panel');
		var head = el('header', 'fm-info-head');
		var kind = txt('p', 'fm-info-kind', infoKind(r));
		var title = txt('h2', null, r.name === '__zip' && r.kind === 'folder' ? 'Zipped files' : r.name);
		title.id = 'kloxo-info-title';
		var close = el('button', 'fm-info-x');
		close.type = 'button';
		close.setAttribute('aria-label', 'Close');
		close.textContent = '\u00d7';
		close.addEventListener('click', closeInfo);
		head.appendChild(kind);
		head.appendChild(title);
		head.appendChild(close);
		var list = el('dl', 'fm-info-list');
		var path = infoPath(r);
		var owner = String(r.owner || '');
		var group = '';
		if (owner.indexOf(':') > 0) {
			group = owner.slice(owner.indexOf(':') + 1);
			owner = owner.slice(0, owner.indexOf(':'));
		}
		var mode = String(r.mode || '');
		var sym = symbolicMode(mode);
		infoFact(list, 'Name', title.textContent);
		var typeVal = infoFact(list, 'Type', kind.textContent);
		infoFact(list, 'Path', path);
		var targetVal = infoFact(list, 'Target', '');
		targetVal.parentNode.hidden = true;
		var sizeVal = infoFact(list, 'Size', r.size || '');
		infoFact(list, 'Modified', shortStamp(r.mtime || ''));
		var ownerVal = infoFact(list, 'Owner', owner);
		var groupVal = infoFact(list, 'Group', group || (path.charAt(0) === '/' ? '\u2026' : ''));
		var permVal = infoFact(list, 'Permissions', sym ? (mode + '  ' + sym) : mode);
		if (r.pct) { infoFact(list, 'Share', r.pct); }
		function setKind(text) {
			kind.textContent = text;
			typeVal.textContent = text;
		}
		var open = el('button', 'fm-info-open');
		open.type = 'button';
		open.textContent = 'Open';
		open.addEventListener('click', function () { openItem(r); });
		panel.appendChild(head);
		panel.appendChild(list);
		panel.appendChild(open);
		root.appendChild(back);
		root.appendChild(panel);
		doc.body.appendChild(root);
		doc.addEventListener('keydown', onInfoKey, true);
		close.focus();
		if (path.charAt(0) !== '/') {
			if (groupVal.textContent === '\u2026') { groupVal.textContent = '\u2014'; }
			return;
		}
		fetch('/theme/lbin/file-owner.php?path=' + encodeURIComponent(path), {
			credentials: 'same-origin',
			headers: { Accept: 'application/json' }
		}).then(function (res) { return res.json(); }).then(function (info) {
			if (mine !== infoGen || !info || !info.ok) {
				if (mine === infoGen && groupVal.textContent === '\u2026') { groupVal.textContent = '\u2014'; }
				return;
			}
			if (info.type === 'dir') { setKind('Folder'); }
			else if (info.type === 'link') {
				setKind(linkKind(info.target_type));
				if (info.target) {
					targetVal.textContent = String(info.target);
					targetVal.parentNode.hidden = false;
				}
			} else if (info.type === 'file') {
				setKind(infoKind(r) === 'Folder' ? 'File' : infoKind(r));
			}
			if (info.owner) { ownerVal.textContent = String(info.owner) + (info.uid != null ? ' (' + String(info.uid) + ')' : ''); }
			if (info.group) { groupVal.textContent = String(info.group) + (info.gid != null ? ' (' + String(info.gid) + ')' : ''); }
			else if (groupVal.textContent === '\u2026') { groupVal.textContent = '\u2014'; }
			if (info.mode) {
				var next = String(info.mode);
				var nextSym = symbolicMode(next);
				permVal.textContent = nextSym ? (next + '  ' + nextSym) : next;
			}
			if (sizeVal && (info.type === 'file' || info.type === 'link') && typeof info.size === 'number' && (!r.size || r.size === '—')) {
				sizeVal.textContent = String(info.size) + ' B';
			}
		}).catch(function () {
			if (mine === infoGen && groupVal.textContent === '\u2026') { groupVal.textContent = '\u2014'; }
		});
	}
	function buildList() {
		closeRowMenu();
		closeInfo();
		var content = contentEl();
		if (!content || content.querySelector('.fm')) { return; }
		var d = data();
		if (d.filegator) {
			buildFilegator(String(d.filegator));
			return;
		}
		var rows = scrapeRows();
		var tools = toolMap();
		var disk = !!d.disk || rows.some(function (r) { return r.pct; });
		var canWrite = d.canWrite !== false && !d.readonly;
		var uploadForm = content.querySelector('form input.filebox[type="file"]')
			? content.querySelector('form input.filebox[type="file"]').form : null;

		var sec = el('section', 'fm');
		var hero = folderCard(d, d.crumbs || [], rows.length, false);
		requestFolderUsage(hero, folderUsagePath(d.crumbs || [], d), rows.length);
		if (disk) {
			var chips = hero.querySelector('.fm-chips');
			if (chips) {
				var diskChip = el('div', 'fm-chip fm-on');
				diskChip.appendChild(txt('em', null, 'Disk usage'));
				diskChip.appendChild(txt('b', null, 'On'));
				chips.appendChild(diskChip);
			}
		}
		sec.appendChild(hero);
		addTabs(sec);
		var body = el('div', 'fm-body');
		var main = el('div', 'fm-main');
		body.appendChild(buildTree(d));
		body.appendChild(main);
		sec.appendChild(body);
		bindTreeResize(doc, body.querySelector('.fm-tree'), body, false);
		win.addEventListener('resize', function () { fitFilePane(body); applyAtlasTreeWidth(body); });
		win.setTimeout(function () { fitFilePane(body); applyAtlasTreeWidth(body); }, 0);

		if (canWrite) {
			var drop = el('div', 'fm-drop');
			drop.setAttribute('role', 'button');
			drop.tabIndex = 0;
			drop.appendChild(el('div', 'fm-drop-ic', svg('cloud')));
			var dt = el('div', 'fm-drop-t');
			dt.appendChild(txt('b', null, 'Drop files or a folder here to upload'));
			dt.appendChild(txt('span', null, 'or click to choose a file or a folder'));
			drop.appendChild(dt);
			var fileIn = el('input');
			fileIn.type = 'file';
			fileIn.multiple = true;
			fileIn.hidden = true;
			drop.appendChild(fileIn);
			var folderIn = el('input');
			folderIn.type = 'file';
			folderIn.multiple = true;
			folderIn.hidden = true;
			folderIn.setAttribute('webkitdirectory', '');
			folderIn.setAttribute('directory', '');
			drop.appendChild(folderIn);
			function openDropUpload() {
				openUploadChoice(function () { fileIn.click(); }, function () { folderIn.click(); });
			}
			drop.addEventListener('click', function (ev) {
				if (ev.target.closest('input')) { return; }
				openDropUpload();
			});
			drop.addEventListener('keydown', function (ev) {
				if (ev.key === 'Enter' || ev.key === ' ') {
					ev.preventDefault();
					openDropUpload();
				}
			});
			var prog = el('div', 'fm-prog');
			prog.hidden = true;
			var bar = el('div', 'fm-prog-bar'); bar.appendChild(el('i'));
			prog.appendChild(bar);
			prog.appendChild(txt('span', 'fm-prog-lab', ''));
			drop.appendChild(prog);
			main.appendChild(drop);

			function sendFile(file) {
				if (!uploadForm) {
					if (fileIn.files && fileIn.files.length) { fileIn.form && fileIn.form.requestSubmit && fileIn.form.requestSubmit(); }
					return;
				}
				var real = uploadForm.querySelector('input.filebox[type="file"]');
				if (!real) { return; }
				try {
					var dtb = new DataTransfer();
					dtb.items.add(file);
					real.files = dtb.files;
				} catch (e) { return; }
				prog.hidden = false;
				prog.querySelector('.fm-prog-lab').textContent = 'Uploading ' + file.name + '…';
				drop.classList.add('fm-drop-busy');
				try {
					if (typeof win.startUploading === 'function' && uploadForm.id) {
						win.startUploading({ form: uploadForm });
					} else if (uploadForm.requestSubmit) {
						var btn = uploadForm.querySelector('[onclick*="startUploading"], input[type="submit"], button[type="submit"]');
						uploadForm.requestSubmit(btn || undefined);
					} else { uploadForm.submit(); }
				} catch (err) {
					if (uploadForm.requestSubmit) { uploadForm.requestSubmit(); }
					else { uploadForm.submit(); }
				}
			}
			function take(files) {
				var list = Array.prototype.slice.call(files || []);
				if (!list.length) { return; }
				sendFile(list[0]);
			}
			function takeDrop(dt) {
				if (folderDropHasDir(dt)) {
					folderPackFromDrop(dt).then(function (pack) {
						atlasUploadFolderPack(pack, String((d && d.path) || '/'), prog);
					});
					return;
				}
				take(dt && dt.files);
			}
			drop.addEventListener('dragover', function (ev) { ev.preventDefault(); drop.classList.add('fm-drop-over'); });
			drop.addEventListener('dragleave', function () { drop.classList.remove('fm-drop-over'); });
			drop.addEventListener('drop', function (ev) {
				ev.preventDefault();
				drop.classList.remove('fm-drop-over');
				takeDrop(ev.dataTransfer);
			});
			fileIn.addEventListener('change', function () { take(fileIn.files); });
			folderIn.addEventListener('change', function () {
				var pack = folderPackFromList(folderIn.files);
				folderIn.value = '';
				if (folderPackHasTree(pack) || pack.files.length) {
					atlasUploadFolderPack(pack, String((d && d.path) || '/'), prog);
				}
			});
			drop._take = take;
			drop._takeDrop = takeDrop;
			if (!dropBound) {
				dropBound = true;
				doc.addEventListener('dragover', function (ev) {
					var zone = doc.querySelector('.fm .fm-drop');
					if (!zone) { return; }
					if (ev.dataTransfer && Array.prototype.slice.call(ev.dataTransfer.types || []).indexOf('Files') >= 0) {
						ev.preventDefault();
						zone.classList.add('fm-drop-over');
					}
				});
				doc.addEventListener('drop', function (ev) {
					var zone = doc.querySelector('.fm .fm-drop');
					if (!zone) { return; }
					if (ev.dataTransfer && ev.dataTransfer.files && ev.dataTransfer.files.length) {
						ev.preventDefault();
						zone.classList.remove('fm-drop-over');
						if (!ev.target.closest('.fm-drop') && typeof zone._takeDrop === 'function') { zone._takeDrop(ev.dataTransfer); }
						else if (!ev.target.closest('.fm-drop') && typeof zone._take === 'function') { zone._take(ev.dataTransfer.files); }
					}
				});
			}
		}

		var toolsBox = el('div', 'fm-tools');
		var bar = el('div', 'fm-bar');
		function tbtn(key, icon, label, danger) {
			var src = tools[key];
			var off = !src || /kloxo-tb-off|_inactive/.test((src.className || '') + ' ' + (src.getAttribute('href') || '') + ' ' + toolBlob(src).h);
			var wrap = el('span', 'fm-tool-wrap');
			wrap.setAttribute('data-at-tip', label);
			var b = el('button', 'fm-tool' + (danger ? ' fm-danger' : '') + (off ? ' fm-off' : ''));
			b.type = 'button';
			b.setAttribute('aria-label', label);
			b.appendChild(el('span', null, svg(icon)));
			if (off) { b.disabled = true; b.setAttribute('data-fm-locked', '1'); }
			else if (key === 'refresh' || key === 'dot') {
				b.addEventListener('click', function () {
					var form = key === 'refresh' ? doc.forms.form_refresh : doc.forms.formffile_update_toggle_dot;
					if (key === 'refresh') { treeReload = true; }
					if (form) { submitListingForm(form, key !== 'refresh'); }
					else { clickLegacy(src); }
				});
			} else {
				b.addEventListener('click', function () { clickLegacy(src); });
			}
			wrap.appendChild(b);
			bar.appendChild(wrap);
			return b;
		}
		if (canWrite) {
			tbtn('newdir', 'folder', 'New folder');
			tbtn('newfile', 'file', 'New file');
		}
		bar.appendChild(el('span', 'fm-tool-split'));
		var viewBtn = null;
		var editBtn = null;
		var renameBtn = null;
		var downBtn = null;
		var permBtn = null;
		var ownBtn = null;
		var copyBtn = null;
		var cutBtn = null;
		var zipBtn = null;
		var trashBtn = null;
		var removeBtn = null;
		function ibtn(icon, label, danger, fn) {
			var wrap = el('span', 'fm-tool-wrap');
			wrap.setAttribute('data-at-tip', label);
			var b = el('button', 'fm-tool' + (danger ? ' fm-danger' : '') + ' fm-off');
			b.type = 'button';
			b.disabled = true;
			b.setAttribute('aria-label', label);
			b.appendChild(el('span', null, svg(icon)));
			b.addEventListener('click', function () {
				if (!b.disabled) { fn(); }
			});
			wrap.appendChild(b);
			bar.appendChild(wrap);
			return b;
		}
		viewBtn = ibtn('view', 'View', false, function () {
			var one = oneSelected();
			if (!one) { return; }
			var ext = '';
			var name = String(one.name || '').toLowerCase();
			var dot = name.lastIndexOf('.');
			if (dot >= 0) { ext = name.slice(dot); }
			var path = infoPath(one);
			if (path.charAt(0) === '/' && gatorViewExts.indexOf(ext) >= 0) {
				openImageViewer(path, one.name);
				return;
			}
			openInfo(one);
		});
		editBtn = ibtn('edit', 'Edit', false, function () {
			var row = oneSelectedRow();
			var item = row && row._menuItems ? row._menuItems.filter(function (a) { return (a.getAttribute('aria-label') || a.title || '').indexOf('Edit') === 0; })[0] : null;
			if (item) { item.click(); }
		});
		renameBtn = ibtn('fm-rename', 'Rename', false, function () {
			var one = oneSelected();
			if (one && one.renameHref) { openFmModal('rename', one.renameHref, one.name); }
		});
		downBtn = ibtn('download', 'Download', false, function () {
			selectedRows().forEach(function (r) { downloadFile(r); });
		});
		if (canWrite) {
			copyBtn = tbtn('copy', 'fm-copy', 'Copy');
			cutBtn = tbtn('cut', 'fm-cut', 'Cut');
			tbtn('paste', 'fm-paste', 'Paste');
			zipBtn = tbtn('zip', 'archive', 'Zip');
			permBtn = ibtn('lock', 'Permissions', false, function () {
				var one = oneSelected();
				if (one && one.permHref) { openFmModal('perm', one.permHref, one.name); }
			});
			ownBtn = ibtn('user', 'Ownership', false, function () {
				var one = oneSelected();
				if (!one) { return; }
				if (one.ownHref) { openFmModal('own', one.ownHref, one.name); return; }
				var path = infoPath(one);
				if (path.charAt(0) !== '/') {
					var base = String((data().path || '/'));
					path = (base === '/' ? '' : base) + '/' + (one.name || '');
				}
				if (path) { openOwnModal(path, one.kind === 'folder'); }
			});
			trashBtn = ibtn('fm-trash', 'Trash', true, function () {
				openTrashViewer(doc, function () {
					var form = doc.forms.form_refresh;
					if (form) { submitListingForm(form, false); }
				});
			});
			setTool(trashBtn, true);
			removeBtn = ibtn('fm-delete', 'Delete', true, function () {
				var paths = selectedRows().map(function (r) {
					var id = String(r.id || '');
					if (id.charAt(0) === '/') { return id; }
					var base = String((data().path || '/'));
					return (base === '/' ? '' : base) + '/' + (r.name || id);
				}).filter(Boolean);
				if (!paths.length) { return; }
				openTrashConfirm(doc, paths, function () {
					var form = doc.forms.form_refresh;
					if (form) { submitListingForm(form, false); }
				});
			});
		} else {
			permBtn = ibtn('lock', 'Permissions', false, function () {
				var one = oneSelected();
				if (one && one.permHref) { openFmModal('perm', one.permHref, one.name); }
			});
			ownBtn = ibtn('user', 'Ownership', false, function () {
				var one = oneSelected();
				if (!one) { return; }
				if (one.ownHref) { openFmModal('own', one.ownHref, one.name); return; }
				var path = infoPath(one);
				if (path.charAt(0) !== '/') {
					var base = String((data().path || '/'));
					path = (base === '/' ? '' : base) + '/' + (one.name || '');
				}
				if (path) { openOwnModal(path, one.kind === 'folder'); }
			});
		}
		tbtn('dot', 'eye', 'Hidden');
		tbtn('refresh', 'fm-refresh', 'Refresh');
		var search = el('label', 'fm-search', svg('search'));
		var sin = el('input');
		sin.type = 'search';
		sin.placeholder = 'Filter this folder';
		search.appendChild(sin);
		bar.appendChild(search);
		toolsBox.appendChild(bar);
		main.appendChild(toolsBox);

		function zippedName() {
			var z = String((d.zipped || '')).trim();
			if (z) { return z; }
			try {
				var q = new URLSearchParams(win.location.search);
				if (q.get('frm_smessage') === 'file_zipped') {
					return String(q.get('frm_m_smessage_data') || '').trim();
				}
			} catch (e0) { }
			return '';
		}
		function isZippedRow(r, z) {
			return !!z && (r.name === z || String(r.id).split('/').pop() === z);
		}
		var zname = zippedName();
		if (zname) {
			var ready = el('div', 'fm-zip-ready');
			ready.appendChild(el('span', 'fm-zip-ic', svg('zip')));
			var zt = el('div', 'fm-zip-txt');
			zt.appendChild(txt('strong', null, zname));
			zt.appendChild(txt('span', null, 'Every Zip is saved in the __zip folder. Download it here, or open __zip any time from File Manager.'));
			ready.appendChild(zt);
			var zhit = rows.filter(function (r) { return isZippedRow(r, zname); })[0];
			var zdl = (zhit && zhit.downloadHref) ? zhit.downloadHref : String(d.zippedDownload || '');
			if (zdl) {
				var za = el('a', 'fm-zip-dl');
				za.href = zdl;
				za.setAttribute('download', zname);
				za.setAttribute('data-kloxo-nobusy', '');
				za.textContent = 'Download';
				ready.appendChild(za);
			}
			main.appendChild(ready);
		}

		var head = el('div', 'fm-head' + (disk ? ' fm-head-du' : ''));
		head.appendChild(txt('span', null, ''));
		function sortBtn(key, label) {
			var b = el('button', 'fm-sort');
			b.type = 'button';
			b.setAttribute('data-sort', key);
			b.setAttribute('aria-sort', 'none');
			b.appendChild(txt('span', 'fm-sort-l', label));
			b.appendChild(el('span', 'fm-sort-a'));
			head.appendChild(b);
			return b;
		}
		sortBtn('name', 'Name');
		sortBtn('size', 'Size');
		if (disk) { head.appendChild(txt('span', null, 'Of total')); }
		sortBtn('time', 'Modified');
		head.appendChild(txt('span', 'fm-head-plain', 'Owner'));
		var permsHead = el('button', 'fm-sort');
		permsHead.type = 'button';
		permsHead.appendChild(txt('span', 'fm-sort-l', 'Perms'));
		head.appendChild(permsHead);
		main.appendChild(head);

		var up = parentUp(d);
		var upRow = null;
		if (up) {
			upRow = el('div', 'fm-row fm-k-up' + (disk ? ' fm-row-du' : ''));
			upRow.appendChild(el('span', 'fm-type', svg('up')));
			var upA = el('a', 'fm-name');
			upA.href = up.href;
			upA.setAttribute('data-kloxo-nobusy', '');
			upA.textContent = '..';
			upA.title = 'Up';
			upRow.appendChild(upA);
			upRow.appendChild(txt('span', 'fm-size', ''));
			if (disk) { upRow.appendChild(el('span', 'fm-du')); }
			upRow.appendChild(txt('span', 'fm-time', ''));
			upRow.appendChild(txt('span', 'fm-own', ''));
			upRow.appendChild(txt('span', 'fm-mode', ''));
			upRow.addEventListener('click', function (ev) {
				if (ev.defaultPrevented || ev.button !== 0 || ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.altKey) { return; }
				if (ev.target.closest && ev.target.closest('a')) { return; }
				openFolder(up.href, true);
			});
		}

		var list = el('div', 'fm-list');
		var empty = el('div', 'fm-empty', svg('folder') + '<b>This folder is empty</b><span>Drop files here, or create a folder.</span>');
		empty.hidden = rows.length > 0;

		function hasSelection() {
			return rows.some(function (r) { return r.cb && r.cb.checked && !r.disabled; });
		}
		function selectedRows() {
			return rows.filter(function (r) { return r.cb && r.cb.checked && !r.disabled; });
		}
		function oneSelected() {
			var hit = selectedRows();
			return hit.length === 1 ? hit[0] : null;
		}
		function oneSelectedRow() {
			var hit = rowEls.filter(function (row) { return row._cb && row._cb.checked && !row.hidden; });
			return hit.length === 1 ? hit[0] : null;
		}
		function setTool(b, on) {
			if (!b || b.getAttribute('data-fm-locked') === '1') { return; }
			b.disabled = !on;
			b.classList.toggle('fm-off', !on);
		}
		function textEditableRow(r) {
			if (!r || r.kind === 'folder' || r.kind === 'up' || r.kind === 'image' || r.kind === 'link') { return false; }
			var name = String(r.name || '').toLowerCase();
			var dot = name.lastIndexOf('.');
			if (dot < 0) { return true; }
			var ext = name.slice(dot);
			var images = ['.png', '.jpg', '.jpeg', '.gif', '.webp', '.bmp', '.avif', '.svg', '.ico', '.heic', '.tif', '.tiff'];
			var text = ['.txt', '.css', '.js', '.ts', '.html', '.htm', '.json', '.md', '.php', '.xml', '.yml', '.yaml', '.conf', '.ini', '.cfg', '.sh', '.bash', '.py', '.pl', '.cgi', '.sql', '.log', '.csv', '.env', '.htaccess', '.cnf', '.service'];
			return images.indexOf(ext) < 0 && text.indexOf(ext) >= 0;
		}
		function syncSelTools() {
			var on = hasSelection();
			var one = oneSelected();
			[copyBtn, cutBtn, removeBtn, zipBtn, downBtn].forEach(function (b) { setTool(b, on); });
			setTool(trashBtn, true);
			setTool(viewBtn, !!one);
			setTool(renameBtn, !!(one && one.renameHref));
			setTool(permBtn, !!(one && one.permHref));
			setTool(ownBtn, !!one);
			setTool(editBtn, !!(one && textEditableRow(one)));
		}
		var count = el('p', 'fm-count');
		function paintCount() {
			var vis = rowEls.filter(function (row) { return !row.hidden; });
			var picked = vis.filter(function (row) { return row._cb && row._cb.checked; }).length;
			count.textContent = 'Selected: ' + picked + ' of ' + vis.length;
		}
		function updateSel() {
			rowEls.forEach(function (n0) { n0.classList.toggle('fm-checked', n0._row.cb.checked); });
			syncSelTools();
			paintCount();
		}
		function setRowOn(row, on) {
			if (!row || !row._row || row._row.disabled) { return; }
			row._row.cb.checked = !!on;
			if (row._cb) { row._cb.checked = !!on; }
		}
		var selectAnchor = null;
		function selectOnlyRow(row) {
			rowEls.forEach(function (n0) { setRowOn(n0, n0 === row); });
			selectAnchor = row;
			updateSel();
		}
		function rangeAnchor(row) {
			var vis = rowEls.filter(function (n0) { return !n0.hidden && n0._row && !n0._row.disabled; });
			if (selectAnchor && vis.indexOf(selectAnchor) >= 0) {
				return selectAnchor;
			}
			var picked = vis.filter(function (n0) { return n0._cb && n0._cb.checked; });
			return picked.length ? picked[0] : row;
		}
		function selectRangeRows(from, to) {
			var vis = rowEls.filter(function (row) { return !row.hidden && row._row && !row._row.disabled; });
			var a = vis.indexOf(from);
			var b = vis.indexOf(to);
			if (a < 0 || b < 0) { return; }
			var start = Math.min(a, b);
			var end = Math.max(a, b);
			rowEls.forEach(function (n0) { setRowOn(n0, false); });
			vis.forEach(function (n0, i) { if (i >= start && i <= end) { setRowOn(n0, true); } });
			updateSel();
		}
		function clearRows() {
			rowEls.forEach(function (n0) { setRowOn(n0, false); });
			updateSel();
		}

		var rowEls = [];
		var dragPick = null;
		function interactive(t) { return !!(t && t.closest && t.closest('a, button, input, label')); }
		rows.forEach(function (r) {
			var row = el('div', 'fm-row fm-k-' + r.kind + (disk ? ' fm-row-du' : '') + (r.disabled ? ' fm-row-off' : ''));
			row._row = r;
			row._hay = [r.name, r.name === '__zip' ? 'zipped files zip' : '', r.owner, r.mode, r.kind].join(' ').toLowerCase();
			var cb = el('input');
			cb.type = 'checkbox';
			cb.disabled = r.disabled;
			cb.hidden = true;
			cb.setAttribute('aria-label', 'Select ' + r.name);
			cb.addEventListener('change', function () { r.cb.checked = cb.checked; updateSel(); });
			row.appendChild(cb);
			var iconHtml = (r.kind === 'folder' || r.kind === 'up' || r.kind === 'trash' || r.kind === 'link')
				? svg(r.kind === 'folder' ? 'folder' : r.kind)
				: fileIcon(r.kind, r.name);
			var mark = el('span', 'fm-type', iconHtml);
			var tip = fileLabel(r.kind, r.name);
			if (tip) { mark.title = tip; }
			row.appendChild(mark);
			var nm;
			if (r.href) {
				nm = el('a', 'fm-name');
				nm.href = r.href;
				if (r.kind === 'folder' || r.kind === 'up' || r.kind === 'link') {
					nm.setAttribute('data-kloxo-nobusy', '');
				}
			} else { nm = el('span', 'fm-name'); }
			nm.textContent = (r.name === '__zip' && r.kind === 'folder') ? 'Zipped files' : (r.name || r.id);
			row.appendChild(nm);
			row.appendChild(txt('span', 'fm-size', r.size || '—'));
			if (disk) {
				var du = el('span', 'fm-du');
				var p = parseFloat(String(r.pct).replace(/[^0-9.]/g, '')) || 0;
				var fill = el('i');
				fill.style.width = Math.min(100, p) + '%';
				du.appendChild(el('span', 'fm-du-bar')).appendChild(fill);
				du.appendChild(txt('em', null, r.pct || ''));
				row.appendChild(du);
			}
			var stamp = shortStamp(r.mtime || '');
			var timeCell = txt('span', 'fm-time', stamp);
			if (r.mtime && stamp !== r.mtime) { timeCell.title = r.mtime; }
			row.appendChild(timeCell);
			row.appendChild(txt('span', 'fm-own', r.owner || ''));
			var md;
			if (r.permHref) {
				md = el('a', 'fm-mode');
				md.title = 'Permissions';
				bindFileModal(md, 'perm', r.permHref, r.name);
			} else { md = el('span', 'fm-mode'); }
			md.textContent = r.mode || '';
			row.appendChild(md);
			var acts = el('span', 'fm-acts');
			var menuItems = [];
			function actLabel(a, label) {
				a.appendChild(txt('span', 'fm-act-lab', label));
				a.setAttribute('aria-label', label + ' ' + r.name);
			}
			function actionHref(frmAction, sub) {
				var src = r.downloadHref || r.renameHref || r.permHref || r.href || '';
				if (!src) { return ''; }
				try {
					var u = new URL(src, win.location.href);
					u.searchParams.set('frm_action', frmAction);
					u.searchParams.set('frm_subaction', sub);
					return u.pathname + u.search;
				} catch (e) {
					return '';
				}
			}
			function textEditable() {
				if (r.kind === 'folder' || r.kind === 'up' || r.kind === 'image' || r.kind === 'link') { return false; }
				var name = String(r.name || '').toLowerCase();
				var dot = name.lastIndexOf('.');
				if (dot < 0) { return true; }
				var ext = name.slice(dot);
				var images = ['.png', '.jpg', '.jpeg', '.gif', '.webp', '.bmp', '.avif', '.svg', '.ico', '.heic', '.tif', '.tiff'];
				var text = ['.txt', '.css', '.js', '.ts', '.html', '.htm', '.json', '.md', '.php', '.xml', '.yml', '.yaml', '.conf', '.ini', '.cfg', '.sh', '.bash', '.py', '.pl', '.cgi', '.sql', '.log', '.csv', '.env', '.htaccess', '.cnf', '.service'];
				return images.indexOf(ext) < 0 && text.indexOf(ext) >= 0;
			}
			var viewBtnRow = el('button', 'fm-act', svg('view'));
			viewBtnRow.type = 'button';
			viewBtnRow.title = 'View';
			actLabel(viewBtnRow, 'View');
			viewBtnRow.addEventListener('click', function (ev) {
				ev.preventDefault();
				closeRowMenu();
				if (r.cb && r.cb.checked) { openInfo(r); }
			});
			acts.appendChild(viewBtnRow);
			menuItems.push(viewBtnRow);
			if (textEditable()) {
				var editHref = actionHref('updateform', 'edit');
				if (editHref) {
					var ed = el('a', 'fm-act', svg('edit'));
					ed.href = editHref;
					ed.title = 'Edit';
					actLabel(ed, 'Edit');
					acts.appendChild(ed);
					menuItems.push(ed);
				}
			}
			if (!r.downloadHref && r.kind !== 'up') {
				r.downloadHref = actionHref('update', 'download');
			}
			if (r.downloadHref) {
				var dn = el('a', 'fm-act', svg('download'));
				dn.href = r.downloadHref;
				dn.title = 'Download';
				dn.setAttribute('download', r.name || '');
				if (r.kind === 'folder') {
					dn.setAttribute('download', (r.name || 'folder') + '.zip');
				}
				dn.setAttribute('aria-label', 'Download ' + r.name);
				dn.setAttribute('data-kloxo-nobusy', '');
				dn.addEventListener('click', function () { closeRowMenu(); });
				actLabel(dn, 'Download');
				acts.appendChild(dn);
				menuItems.push(dn);
			}
			if (r.renameHref) {
				var rn = el('a', 'fm-act', svg('rename'));
				rn.title = 'Rename';
				bindFileModal(rn, 'rename', r.renameHref, r.name);
				actLabel(rn, 'Rename');
				acts.appendChild(rn);
				menuItems.push(rn);
			}
			if (r.permHref) {
				var pm = el('a', 'fm-act', svg('lock'));
				pm.title = 'Permissions';
				bindFileModal(pm, 'perm', r.permHref, r.name);
				actLabel(pm, 'Permissions');
				acts.appendChild(pm);
				menuItems.push(pm);
			}
			if (menuItems.length) {
				acts.hidden = true;
				row.setAttribute('tabindex', '-1');
				row.addEventListener('contextmenu', function (ev) {
					if (r.disabled) { return; }
					ev.preventDefault();
					if (!r.cb.checked) { selectOnlyRow(row); }
					openRowMenu(row, row, acts, menuItems, { x: ev.clientX, y: ev.clientY });
				});
			}
			row._menuItems = menuItems;
			row.appendChild(acts);
			/* A click selects the row. A double-click does not rename. A double-click on a folder row opens it. A double-click on a file does not download it. View opens the details. */
			row.addEventListener('click', function (ev) {
				if (menuClickGuard || rowMenu) {
					menuClickGuard = false;
					if (rowMenu) { closeRowMenu(); }
					ev.preventDefault();
					return;
				}
				if (row._dragged) {
					row._dragged = false;
					ev.preventDefault();
					return;
				}
				if (ev.defaultPrevented || ev.button !== 0 || r.disabled || r.kind === 'up') { return; }
				var t = ev.target;
				if (t && t.closest && t.closest('button, input, label, .fm-acts, .fm-mode')) { return; }
				ev.preventDefault();
				if (ev.shiftKey) {
					selectRangeRows(rangeAnchor(row), row);
					return;
				}
				if (ev.metaKey || ev.ctrlKey) {
					setRowOn(row, !r.cb.checked);
					selectAnchor = row;
					updateSel();
					return;
				}
				selectOnlyRow(row);
			});
			row.addEventListener('mousedown', function (ev) {
				if (ev.button !== 0 || r.disabled || r.kind === 'up' || ev.metaKey || ev.ctrlKey || ev.altKey) { return; }
				var t = ev.target;
				if (t && t.closest && t.closest('button, input, label, .fm-acts, .fm-mode')) { return; }
				if (ev.shiftKey) {
					ev.preventDefault();
					return;
				}
				dragPick = { anchor: row, last: row };
				row._dragged = false;
			});
			row.addEventListener('dblclick', function (ev) {
				if (ev.button !== 0 || r.disabled || r.kind === 'up') { return; }
				var t = ev.target;
				if (t && t.closest && t.closest('button, input, label, .fm-acts, .fm-mode')) { return; }
				ev.preventDefault();
				if (atlasNameOpenTimer) { win.clearTimeout(atlasNameOpenTimer); atlasNameOpenTimer = 0; }
				openItem(r);
			});
			row._cb = cb;
			rowEls.push(row);
			list.appendChild(row);
		});
		if (zname) {
			for (var zi = 0; zi < rows.length; zi++) {
				if (!isZippedRow(rows[zi], zname)) { continue; }
				var hit = rowEls[zi];
				hit.classList.add('fm-new');
				list.insertBefore(hit, list.firstChild);
				hit._cb.checked = true;
				rows[zi].cb.checked = true;
				updateSel();
				break;
			}
		}
		updateSel();
		if (upRow) { list.insertBefore(upRow, list.firstChild); }
		function stripeRows() {
			var n = 0;
			Array.prototype.forEach.call(list.children, function (row) {
				if (!row.classList || !row.classList.contains('fm-row') || row.hidden) { return; }
				row.classList.toggle('fm-alt', (n % 2) === 1);
				n++;
			});
		}
		var sortKey = 'name';
		var sortDesc = false;
		function folderish(r) { return r.kind === 'folder' || r.kind === 'link' || r.kind === 'trash'; }
		function sizeValue(r) {
			var s = String(r.size || '').replace(/,/g, '');
			var m = s.match(/([0-9]*\.?[0-9]+)\s*([KMGTPE]?i?B)?/i);
			if (!m) { return folderish(r) ? -1 : 0; }
			var unit = String(m[2] || 'B').toUpperCase().replace('IB', 'B');
			var mul = { B: 1, KB: 1024, MB: 1048576, GB: 1073741824, TB: 1099511627776 };
			return parseFloat(m[1]) * (mul[unit] || 1);
		}
		function timeValue(r) {
			var t = Date.parse(String(r.mtime || '').replace(/\//g, '-'));
			return isNaN(t) ? 0 : t;
		}
		function applySort() {
			var dir = sortDesc ? -1 : 1;
			rowEls.slice().sort(function (a, b) {
				var ra = a._row, rb = b._row;
				if (folderish(ra) !== folderish(rb)) { return folderish(ra) ? -1 : 1; }
				var cmp = 0;
				if (sortKey === 'size') { cmp = sizeValue(ra) - sizeValue(rb); }
				else if (sortKey === 'time') { cmp = timeValue(ra) - timeValue(rb); }
				else { cmp = String(ra.name).localeCompare(String(rb.name), undefined, { numeric: true, sensitivity: 'base' }); }
				if (!cmp) { cmp = String(ra.name).localeCompare(String(rb.name), undefined, { numeric: true, sensitivity: 'base' }); }
				return cmp * dir;
			}).forEach(function (row) { list.appendChild(row); });
			if (zname) {
				rowEls.forEach(function (row) {
					if (row.classList.contains('fm-new')) { list.insertBefore(row, list.firstChild); }
				});
			}
			if (upRow) { list.insertBefore(upRow, list.firstChild); }
			Array.prototype.forEach.call(head.querySelectorAll('.fm-sort'), function (b) {
				var on = b.getAttribute('data-sort') === sortKey;
				b.classList.toggle('fm-sort-on', on);
				b.setAttribute('aria-sort', on ? (sortDesc ? 'descending' : 'ascending') : 'none');
				var mark = b.querySelector('.fm-sort-a');
				if (mark) { mark.textContent = on ? (sortDesc ? '▾' : '▴') : ''; }
			});
			stripeRows();
		}
		Array.prototype.forEach.call(head.querySelectorAll('.fm-sort'), function (b) {
			b.addEventListener('click', function () {
				var key = b.getAttribute('data-sort');
				if (!key) { return; }
				if (sortKey === key) { sortDesc = !sortDesc; }
				else { sortKey = key; sortDesc = false; }
				applySort();
			});
		});
		list.addEventListener('mousemove', function (ev) {
			if (!dragPick || !(ev.buttons & 1)) { return; }
			var node = ev.target && ev.target.closest ? ev.target.closest('.fm-row') : null;
			if (!node || node === dragPick.last || node.classList.contains('fm-k-up') || node.hidden) { return; }
			dragPick.anchor._dragged = true;
			dragPick.last = node;
			selectRangeRows(dragPick.anchor, node);
			selectAnchor = dragPick.anchor;
		});
		doc.addEventListener('mouseup', function () { dragPick = null; });
		list.addEventListener('click', function (ev) {
			if (ev.target === list) { clearRows(); }
		});
		applySort();
		main.appendChild(list);
		main.appendChild(empty);
		main.appendChild(count);
		sin.addEventListener('input', function () {
			var q = sin.value.trim().toLowerCase();
			var n = 0;
			rowEls.forEach(function (row) {
				var v = !q || row._hay.indexOf(q) >= 0;
				row.hidden = !v;
				if (!v) { setRowOn(row, false); }
				if (v) { n++; }
			});
			stripeRows();
			updateSel();
			empty.hidden = n > 0;
			if (!n && rows.length) {
				empty.querySelector('b').textContent = 'No files match';
				empty.querySelector('span').textContent = 'Try another name.';
			}
		});

		var pagerTbl = null;
		Array.prototype.forEach.call(content.querySelectorAll('form[name^="perpage_"]'), function (f) {
			if (!pagerTbl) { pagerTbl = f.closest('table'); }
		});
		if (pagerTbl) {
			var pager = el('div', 'fm-pager');
			pager.appendChild(pagerTbl);
			main.appendChild(pager);
		}

		mount(content, sec);
		hideTabs();
		win.AtlasFiles.ready = true;
	}

	/* ---------- rename / permissions modal ---------- */
	var fmModalGen = 0;
	function bindFileModal(a, kind, href, label) {
		if (!a || !href) { return; }
		a.href = href;
		a.setAttribute('data-kloxo-nobusy', '');
		a.addEventListener('click', function (ev) {
			if (ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.altKey || ev.button !== 0) { return; }
			ev.preventDefault();
			ev.stopPropagation();
			closeRowMenu();
			openFmModal(kind, href, label);
		});
	}
	function closeFmModal() {
		fmModalGen++;
		var cur = doc.querySelector('.fm-modal');
		if (!cur) { return; }
		if (cur._key) { doc.removeEventListener('keydown', cur._key); }
		if (cur.parentNode) { cur.parentNode.removeChild(cur); }
	}
	function chmodQuestion(html) {
		var m = String(html || '').match(/function sendchmod[\s\S]{0,900}?confirm\(("(?:\\.|[^"\\])*")\)/);
		if (!m) { return 'Apply these permissions to everything inside this folder?'; }
		try { return JSON.parse(m[1]); } catch (e) { return 'Apply these permissions to everything inside this folder?'; }
	}
	function ensureSendChmod(question) {
		if (typeof win.sendchmod === 'function') { return; }
		var ask = question || 'Apply these permissions to everything inside this folder?';
		win.sendchmod = function (a, b) {
			if (!a || !b || !b.frm_ffile_c_file_permission_f) { return; }
			b.frm_ffile_c_file_permission_f.value = String(a.user.value || '0') + String(a.group.value || '0') + String(a.other.value || '0');
			if (b.frm_ffile_c_target_f) {
				if (typeof a.frm_ffile_c_target_f != 'undefined') {
					b.frm_ffile_c_target_f.value = a.frm_ffile_c_target_f.value;
				} else {
					b.frm_ffile_c_target_f.value = null;
				}
			}
			if (b.frm_ffile_c_recursive_f) {
				if (typeof a.frm_ffile_c_recursive_f != 'undefined') {
					b.frm_ffile_c_recursive_f.value = win.confirm(ask) ? 'on' : 'off';
				} else {
					b.frm_ffile_c_recursive_f.value = 'off';
				}
			}
			b.submit();
		};
	}
	function primeChmod(f) {
		if (!f) { return; }
		['user', 'group', 'other'].forEach(function (k) {
			var inp = f[k];
			if (!inp) { return; }
			var n = parseInt(inp.value, 10);
			if (isNaN(n)) { n = 0; }
			if (typeof win.setpermission === 'function') { win.setpermission(f, k, n); }
			inp.disabled = true;
		});
	}
	function modalFail(body, href) {
		body.textContent = '';
		body.appendChild(txt('p', 'fm-modal-wait', 'This could not be opened here.'));
		var a = el('a', 'fm-modal-fallback');
		a.href = href;
		a.textContent = 'Open the page';
		body.appendChild(a);
	}
	function openFmModal(kind, href, label) {
		if (!href) { return; }
		closeFmModal();
		var gen = ++fmModalGen;
		var back = el('div', 'fm-modal');
		back.setAttribute('role', 'dialog');
		back.setAttribute('aria-modal', 'true');
		var title = kind === 'perm' ? 'Permissions' : (kind === 'own' ? 'Ownership' : 'Rename');
		back.setAttribute('aria-label', label ? (title + ' ' + label) : title);
		var box = el('div', 'fm-modal-box');
		var head = el('div', 'fm-modal-h');
		head.appendChild(txt('h2', null, title));
		var x = el('button', 'fm-modal-x');
		x.type = 'button';
		x.setAttribute('aria-label', 'Close');
		x.textContent = '\u00d7';
		x.addEventListener('click', closeFmModal);
		head.appendChild(x);
		var body = el('div', 'fm-modal-b');
		if (label) { body.setAttribute('data-fm-item', label); }
		body.appendChild(txt('p', 'fm-modal-wait', 'Loading\u2026'));
		box.appendChild(head);
		box.appendChild(body);
		back.appendChild(box);
		back.addEventListener('click', function (ev) {
			if (ev.target === back) { closeFmModal(); }
		});
		function onKey(ev) {
			if (ev.key === 'Escape') { ev.preventDefault(); closeFmModal(); }
		}
		back._key = onKey;
		doc.addEventListener('keydown', onKey);
		doc.body.appendChild(back);

		fetch(href, { credentials: 'same-origin', headers: { Accept: 'text/html' } })
			.then(function (res) {
				if (!res.ok) { throw new Error('load'); }
				return res.text();
			})
			.then(function (html) {
				if (gen !== fmModalGen || !back.parentNode) { return; }
				var parsed = new DOMParser().parseFromString(html, 'text/html');
				body.textContent = '';
				if (kind === 'perm') {
					var chmod = parsed.querySelector('form[name="chmod"]');
					var send = parsed.querySelector('form[name="frmsend"]');
					if (!chmod || !send) { throw new Error('form'); }
					var host = el('div', 'fm-modal-src');
					host.appendChild(doc.importNode(send, true));
					host.appendChild(doc.importNode(chmod, true));
					body.appendChild(host);
					ensureSendChmod(chmodQuestion(html));
					primeChmod(doc.forms.chmod);
					buildPerm(body);
				} else if (kind === 'own') {
					var chown = parsed.querySelector('form[name="chown"]');
					var sendOwn = parsed.querySelector('form[name="frmsend"]');
					if (!chown || !sendOwn) { throw new Error('form'); }
					var ownHost = el('div', 'fm-modal-src');
					ownHost.appendChild(doc.importNode(sendOwn, true));
					ownHost.appendChild(doc.importNode(chown, true));
					body.appendChild(ownHost);
					buildOwn(body);
				} else {
					var inp = parsed.querySelector('input[name$="new_name_f"], textarea[name$="new_name_f"]');
					var form = inp && inp.form;
					if (!form) { throw new Error('form'); }
					body.appendChild(doc.importNode(form, true));
					buildSimple('rename', body);
					var field = body.querySelector('input[name$="new_name_f"], textarea[name$="new_name_f"]');
					if (field && field.focus) { field.focus(); if (field.select) { field.select(); } }
				}
				if (!body.querySelector('section.fm')) { throw new Error('form'); }
			})
			.catch(function () {
				if (gen !== fmModalGen || !back.parentNode) { return; }
				modalFail(body, href);
			});
	}

	/* ---------- permissions ---------- */
	function digit() {
		var f = doc.forms.chmod;
		if (!f) { return '000'; }
		return String(f.user.value || '0') + String(f.group.value || '0') + String(f.other.value || '0');
	}
	function buildPerm(root) {
		var modal = !!root;
		var content = root || contentEl();
		var f = doc.forms.chmod;
		var send = doc.forms.frmsend;
		if (!content || !f || !send || (!modal && content.querySelector('.fm'))) { return; }
		var d = data();
		var named = content.getAttribute ? (content.getAttribute('data-fm-item') || '') : '';
		var sec = el('section', 'fm fm-form');
		var hero = el('div', 'fm-hero');
		hero.appendChild(el('div', 'fm-badge', svg('lock', 'fm-ic')));
		var ht = el('div', 'fm-hero-txt');
		ht.appendChild(txt('h2', null, 'Permissions'));
		ht.appendChild(txt('p', null, 'Who can read, write or run ' + (named || d.path || 'this item') + '.'));
		hero.appendChild(ht);
		var oct = el('div', 'fm-octal');
		oct.appendChild(txt('em', null, 'Mode'));
		var octB = txt('b', null, digit());
		oct.appendChild(octB);
		hero.appendChild(oct);
		sec.appendChild(hero);
		if (!modal) { addTabs(sec); }

		var grid = el('div', 'fm-perm');
		function role(key, label) {
			var card = el('div', 'fm-role');
			card.appendChild(txt('h3', null, label));
			var bits = [['r', 4, 'Read'], ['w', 2, 'Write'], ['e', 1, 'Execute']];
			bits.forEach(function (b) {
				var box = f.querySelector('input[name="' + b[0] + key.charAt(0) + '"]') || f['' + b[0] + key.charAt(0)];
				if (key === 'user') { box = f[b[0] + 'u']; }
				if (key === 'group') { box = f[b[0] + 'g']; }
				if (key === 'other') { box = f[b[0] + 'o']; }
				var t = el('button', 'fm-bit');
				t.type = 'button';
				t.appendChild(txt('strong', null, b[2]));
				t.appendChild(txt('span', null, b[0].toUpperCase()));
				function sync() {
					t.classList.toggle('fm-bit-on', !!(box && box.checked));
					octB.textContent = digit();
				}
				t.addEventListener('click', function () {
					if (!box) { return; }
					box.checked = !box.checked;
					if (typeof win.changerights === 'function') { win.changerights(f, box, key, b[1]); }
					sync();
				});
				if (box) { box.addEventListener('change', sync); }
				sync();
				card.appendChild(t);
			});
			grid.appendChild(card);
		}
		role('user', 'Owner');
		role('group', 'Group');
		role('other', 'Everyone else');
		sec.appendChild(grid);

		var presets = el('div', 'fm-presets');
		presets.appendChild(txt('span', null, 'Common'));
		[['755', 'Folders'], ['644', 'Files'], ['775', 'Shared folder'], ['700', 'Private'], ['600', 'Private file']].forEach(function (p) {
			var b = el('button', 'fm-pre');
			b.type = 'button';
			b.appendChild(txt('b', null, p[0]));
			b.appendChild(txt('span', null, p[1]));
			b.addEventListener('click', function () {
				['ru', 'wu', 'eu', 'rg', 'wg', 'eg', 'ro', 'wo', 'eo'].forEach(function (n) { if (f[n]) { f[n].checked = false; } });
				if (typeof win.setpermission === 'function') {
					win.setpermission(f, 'user', parseInt(p[0][0], 10));
					win.setpermission(f, 'group', parseInt(p[0][1], 10));
					win.setpermission(f, 'other', parseInt(p[0][2], 10));
				}
				f.user.value = p[0][0];
				f.group.value = p[0][1];
				f.other.value = p[0][2];
				Array.prototype.forEach.call(grid.querySelectorAll('.fm-role'), function (card, i) {
					var keys = ['u', 'g', 'o'][i];
					var bits = card.querySelectorAll('.fm-bit');
					['r', 'w', 'e'].forEach(function (bit, j) {
						var inp = f[bit + keys];
						if (bits[j]) { bits[j].classList.toggle('fm-bit-on', !!(inp && inp.checked)); }
					});
				});
				octB.textContent = p[0];
			});
			presets.appendChild(b);
		});
		sec.appendChild(presets);

		var extra = el('div', 'fm-extra');
		var tgt = f.querySelector('select[name="frm_ffile_c_target_f"]');
		if (tgt) {
			keepInForm(f, tgt);
			var tw = el('label', 'fm-field');
			tw.appendChild(txt('span', null, 'Apply to'));
			tw.appendChild(tgt);
			extra.appendChild(tw);
		}
		var rec = f.querySelector('input[name="frm_ffile_c_recursive_f"]');
		if (rec) {
			keepInForm(f, rec);
			var rw = el('label', 'fm-switch');
			rw.appendChild(rec);
			rw.appendChild(txt('span', null, 'Also apply to everything inside this folder'));
			extra.appendChild(rw);
		}
		sec.appendChild(extra);

		var go = f.querySelector('input[name="change"], input.submitbutton, input[type="button"]');
		var act = el('div', 'fm-actions');
		if (go) {
			var btn = el('button', 'fm-save');
			btn.type = 'button';
			btn.textContent = 'Apply permissions';
			btn.addEventListener('click', function () {
				if (typeof win.sendchmod === 'function') { win.sendchmod(f, send); }
				else { go.click(); }
			});
			act.appendChild(btn);
		}
		sec.appendChild(act);
		f.classList.add('fm-hide');
		var wrap = f.closest('div[style]') || f.parentNode;
		if (wrap && wrap !== content) { wrap.classList.add('fm-hide'); }
		if (modal) {
			content.insertBefore(sec, content.firstChild);
			return;
		}
		mount(content, sec);
		hideTabs();
	}

	/* ---------- ownership ---------- */
	function buildOwn(root) {
		var modal = !!root;
		var content = root || contentEl();
		var f = doc.forms.chown;
		var send = doc.forms.frmsend;
		if (!content || !f || !send || (!modal && content.querySelector('.fm'))) { return; }
		var d = data();
		var named = content.getAttribute ? (content.getAttribute('data-fm-item') || '') : '';
		var sec = el('section', 'fm fm-form');
		var hero = el('div', 'fm-hero');
		hero.appendChild(el('div', 'fm-badge', svg('user', 'fm-ic')));
		var ht = el('div', 'fm-hero-txt');
		ht.appendChild(txt('h2', null, 'Ownership'));
		ht.appendChild(txt('p', null, 'Who owns ' + (named || d.path || 'this item') + (d.owner ? ' — currently ' + d.owner : '') + '.'));
		hero.appendChild(ht);
		sec.appendChild(hero);
		if (!modal) { addTabs(sec); }
		var card = el('div', 'fm-card');
		Array.prototype.forEach.call(f.querySelectorAll('select'), function (sel) {
			keepInForm(f, sel);
			var lab = el('label', 'fm-field');
			var name = /user/.test(sel.name) ? 'User' : 'Group';
			lab.appendChild(txt('span', null, name));
			lab.appendChild(sel);
			card.appendChild(lab);
		});
		var rec = f.querySelector('input[name="frm_ffile_c_recursive_f"]');
		if (rec) {
			keepInForm(f, rec);
			var rw = el('label', 'fm-switch');
			rw.appendChild(rec);
			rw.appendChild(txt('span', null, 'Also change everything inside this folder'));
			card.appendChild(rw);
		}
		sec.appendChild(card);
		var go = f.querySelector('input[name="change"], input[type="button"]');
		var act = el('div', 'fm-actions');
		var btn = el('button', 'fm-save');
		btn.type = 'button';
		btn.textContent = 'Apply ownership';
		btn.addEventListener('click', function () {
			if (typeof win.sendchown === 'function') { win.sendchown(f, send); }
			else if (go) { go.click(); }
		});
		act.appendChild(btn);
		sec.appendChild(act);
		f.classList.add('fm-hide');
		var wrap = f.closest('div[style]') || f.parentNode;
		if (wrap && wrap !== content) { wrap.classList.add('fm-hide'); }
		if (modal) {
			content.insertBefore(sec, content.firstChild);
			return;
		}
		mount(content, sec);
		hideTabs();
	}

	/* ---------- upload ---------- */
	function formOf(sel) {
		var n = doc.querySelector(sel);
		return n ? n.form : null;
	}
	function buildUpload() {
		var content = contentEl();
		if (!content || content.querySelector('.fm')) { return; }
		var local = formOf('input.filebox[type="file"]');
		var http = formOf('input[name$="download_url_f"]');
		var ftp = formOf('input[name$="download_ftp_f"]');
		if (!local && !http && !ftp) { return; }
		var d = data();
		var sec = el('section', 'fm fm-form');
		var hero = el('div', 'fm-hero');
		hero.appendChild(el('div', 'fm-badge', svg('cloud', 'fm-ic')));
		var ht = el('div', 'fm-hero-txt');
		ht.appendChild(txt('h2', null, 'Upload'));
		ht.appendChild(txt('p', null, 'Drop a file into this folder, fetch one from a URL, or pull from FTP.'));
		hero.appendChild(ht);
		sec.appendChild(hero);
		addTabs(sec);
		var grid = el('div', 'fm-up');
		function dressForm(form) {
			Array.prototype.forEach.call(form.querySelectorAll('div[style*="width: 400px"], div[style*="width:400px"]'), function (n) {
				n.classList.add('fm-hide');
			});
			var warnBox = form.querySelector('div[style*="#fdd"], div[style*="background-color: #fdd"], div[style*="background-color:#fdd"]');
			var warnLab = form.querySelector('span[style*="#f22"]');
			if (warnBox && !form.querySelector('.fm-alert')) {
				var alert = el('div', 'fm-alert');
				alert.setAttribute('role', 'status');
				alert.appendChild(el('span', 'fm-alert-ic', svg('warn')));
				var body = el('div');
				var title = warnLab ? clean(warnLab.textContent) : 'Overwrite';
				body.appendChild(txt('strong', null, title));
				body.appendChild(txt('p', null, clean(warnBox.textContent).replace(/^WARNING:\s*/i, '')));
				alert.appendChild(body);
				warnBox.parentNode.insertBefore(alert, warnLab || warnBox);
				if (warnLab) { warnLab.classList.add('fm-hide'); }
				warnBox.classList.add('fm-hide');
			}
		}
		function card(icon, title, sub, form) {
			if (!form) { return; }
			dressForm(form);
			var c = el('div', 'fm-card fm-up-card');
			c.appendChild(el('div', 'fm-card-h', svg(icon) + '<div><h3></h3><p></p></div>'));
			c.querySelector('h3').textContent = title;
			c.querySelector('p').textContent = sub;
			c.appendChild(form);
			grid.appendChild(c);
		}
		card('cloud', 'From this computer', 'A file, or a folder with its subfolders and files.', local);
		card('globe', 'From a URL', 'The server downloads the file into this folder.', http);
		card('ftp', 'From FTP', 'Log in to another server and fetch a file. Test the connection first.', ftp);
		sec.appendChild(grid);
		if (local) {
			var dropHint = el('div', 'fm-drop fm-drop-mini');
			dropHint.setAttribute('role', 'button');
			dropHint.tabIndex = 0;
			dropHint.appendChild(el('div', 'fm-drop-ic', svg('cloud')));
			dropHint.appendChild(txt('b', null, 'Click to choose a file or a folder, or drop one here'));
			var folderIn = el('input');
			folderIn.type = 'file';
			folderIn.multiple = true;
			folderIn.hidden = true;
			folderIn.setAttribute('webkitdirectory', '');
			folderIn.setAttribute('directory', '');
			dropHint.appendChild(folderIn);
			function openHintUpload() {
				openUploadChoice(function () {
					var real = local.querySelector('input.filebox[type="file"]');
					if (real) { real.click(); }
				}, function () { folderIn.click(); });
			}
			dropHint.addEventListener('click', function (ev) {
				if (ev.target.closest('input')) { return; }
				openHintUpload();
			});
			dropHint.addEventListener('keydown', function (ev) {
				if (ev.key === 'Enter' || ev.key === ' ') {
					ev.preventDefault();
					openHintUpload();
				}
			});
			folderIn.addEventListener('change', function () {
				var pack = folderPackFromList(folderIn.files);
				folderIn.value = '';
				if (folderPackHasTree(pack) || pack.files.length) {
					atlasUploadFolderPack(pack, String((d && d.path) || '/'), null);
				}
			});
			sec.insertBefore(dropHint, grid);
			doc.addEventListener('dragover', function (ev) {
				if (ev.dataTransfer && Array.prototype.slice.call(ev.dataTransfer.types || []).indexOf('Files') >= 0) {
					ev.preventDefault();
					dropHint.classList.add('fm-drop-over');
				}
			});
			doc.addEventListener('drop', function (ev) {
				dropHint.classList.remove('fm-drop-over');
				if (sec.getAttribute('data-fm-gator-upload') === '1') { return; }
				if (folderDropHasDir(ev.dataTransfer)) {
					ev.preventDefault();
					folderPackFromDrop(ev.dataTransfer).then(function (pack) {
						atlasUploadFolderPack(pack, String((d && d.path) || '/'), null);
					});
					return;
				}
				var files = ev.dataTransfer && ev.dataTransfer.files;
				if (!files || !files.length) { return; }
				ev.preventDefault();
				var real = local.querySelector('input.filebox[type="file"]');
				if (!real) { return; }
				try {
					var dtb = new DataTransfer();
					dtb.items.add(files[0]);
					real.files = dtb.files;
				} catch (e) { return; }
				if (typeof win.fileSelected === 'function') { win.fileSelected(real); }
				if (typeof win.startUploading === 'function' && local.id) { win.startUploading({ form: local }); }
			});
		}
		mount(content, sec);
		hideTabs();
		enhanceGatorUpload(sec, local, d);
	}
	function enhanceGatorUpload(sec, local, d) {
		// FileGator's own upload stays on the listing. The panel Upload tab
		// keeps its file field.
		if (!local || !sec || !d) { return; }
	}

	/* ---------- thumbnail / new dir / new file / rename ---------- */
	function isSwitchForm(f) {
		return !!(f && (f.getAttribute('name') === 'topjumpselect' || (f.closest && f.closest('.div_select_switch'))));
	}
	function formWith(sel) {
		var nodes = doc.querySelectorAll(sel);
		for (var i = 0; i < nodes.length; i++) {
			var f = nodes[i].form;
			if (f && !isSwitchForm(f)) { return f; }
		}
		return null;
	}
	function buildSimple(view, root) {
		var modal = !!root;
		var content = root || contentEl();
		if (!content || (!modal && content.querySelector('.fm'))) { return; }
		var need = {
			thumb: 'input[name$="image_width"]',
			newdir: 'input[name$="newfolder_f"]',
			newfile: 'input[name$="newfile_f"]',
			rename: 'input[name$="new_name_f"], textarea[name$="new_name_f"]'
		}[view];
		var form = need ? formWith(need) : null;
		if (!form) {
			var cand = content.querySelectorAll('form[method], form[action]');
			for (var ci = 0; ci < cand.length; ci++) {
				if (!isSwitchForm(cand[ci])) { form = cand[ci]; break; }
			}
		}
		if (!form || isSwitchForm(form)) { return; }
		var d = data();
		var named = modal && content.getAttribute ? (content.getAttribute('data-fm-item') || '') : '';
		var cur = named || String(d.path || d.base || '').replace(/^.*\//, '');
		var meta = {
			thumb: ['imageSize', 'Thumbnails', 'How wide and tall the small previews should be (pixels).'],
			newdir: ['folderPlus', 'New folder', 'A new folder in this directory.'],
			newfile: ['filePlus', 'New file', 'An empty file in this directory.'],
			rename: ['rename', 'Rename', cur ? ('Rename “' + cur + '” in this folder.') : 'The new name, in this same folder.']
		}[view] || ['file', 'File Manager', ''];
		var sec = el('section', 'fm fm-form' + (view === 'thumb' ? ' fm-thumb' : ''));
		var hero = el('div', 'fm-hero');
		hero.appendChild(el('div', 'fm-badge', svg(meta[0], 'fm-ic')));
		var ht = el('div', 'fm-hero-txt');
		ht.appendChild(txt('h2', null, meta[1]));
		ht.appendChild(txt('p', null, meta[2]));
		hero.appendChild(ht);
		sec.appendChild(hero);
		if (!modal) { addTabs(sec); }
		var card = el('div', 'fm-card');
		if (view === 'thumb') {
			card.appendChild(thumbShots(d));
			var presets = el('div', 'fm-presets');
			[['20', 'Tiny'], ['50', 'Small'], ['100', 'Medium'], ['150', 'Large']].forEach(function (p) {
				var b = el('button', 'fm-pre');
				b.type = 'button';
				b.appendChild(txt('b', null, p[0] + '×' + p[0]));
				b.appendChild(txt('span', null, p[1]));
				b.addEventListener('click', function () {
					var w = form.querySelector('input[name$="image_width"]');
					var h = form.querySelector('input[name$="image_height"]');
					if (w) { w.value = p[0]; }
					if (h) { h.value = p[0]; }
				});
				presets.appendChild(b);
			});
			card.appendChild(presets);
		}
		Array.prototype.forEach.call(form.querySelectorAll('div[style*="width: 400px"], div[style*="width:400px"]'), function (n) {
			n.classList.add('fm-hide');
		});
		var nameMap = { rename: ['New Name', 'new_name_f'], newdir: ['Folder name', 'newfolder_f'], newfile: ['File name', 'newfile_f'] };
		var nm = nameMap[view];
		if (nm) {
			var nameInp = form.querySelector('input[name$="' + nm[1] + '"], textarea[name$="' + nm[1] + '"]');
			if (nameInp && !nameInp.closest('.fm-field')) {
				var caption = nm[0];
				var row = nameInp.closest('div[align="left"]') || nameInp.parentNode;
				Array.prototype.slice.call(row.childNodes).forEach(function (n) {
					if (n === nameInp || (n.nodeType === 1 && n.contains && n.contains(nameInp))) { return; }
					if (n.nodeType === 1 && n.querySelector && n.querySelector('input, select, textarea, button')) { return; }
					if (n.nodeType === 3) {
						var t = clean(n.textContent);
						if (t) { caption = t; }
						n.parentNode.removeChild(n);
						return;
					}
					if (n.nodeType === 1) {
						var t2 = clean(n.textContent);
						if (n.tagName === 'BR' || (t2 && t2.length < 48)) {
							if (t2) { caption = t2; }
							n.classList.add('fm-hide');
						}
					}
				});
				var lab = el('label', 'fm-field');
				lab.appendChild(txt('span', null, caption));
				nameInp.parentNode.insertBefore(lab, nameInp);
				lab.appendChild(nameInp);
			}
		}
		card.appendChild(form);
		sec.appendChild(card);
		if (modal) {
			content.insertBefore(sec, content.firstChild);
			return;
		}
		mount(content, sec);
		hideTabs();
	}

	function thumbShots(d) {
		var box = el('div', 'fm-shots');
		var images = (d && d.images && d.images.length) ? d.images : [];
		if (!images.length) {
			box.appendChild(txt('p', 'fm-shots-empty', 'No images in this folder.'));
			return box;
		}
		images.forEach(function (im) {
			if (!im || !im.src) { return; }
			var a = el(im.href ? 'a' : 'span', 'fm-shot');
			if (im.href) { a.href = im.href; }
			var img = el('img');
			img.src = im.src;
			img.alt = im.name || '';
			img.loading = 'lazy';
			a.appendChild(img);
			a.appendChild(txt('span', null, im.name || ''));
			box.appendChild(a);
		});
		return box;
	}
	function buildImage() {
		var content = contentEl();
		if (!content || content.querySelector('.fm')) { return; }
		var form = null;
		var forms = content.querySelectorAll('form[method], form[action]');
		for (var i = 0; i < forms.length; i++) {
			if (!isSwitchForm(forms[i]) && forms[i].querySelector('input[name$="image_width"]')) { form = forms[i]; break; }
		}
		if (!form) { return; }
		var d = data();
		var name = String(d.base || d.path || '').replace(/^.*\//, '') || 'Image';
		var sec = el('section', 'fm fm-form fm-image');
		var hero = el('div', 'fm-hero');
		hero.appendChild(el('div', 'fm-badge', svg('image', 'fm-ic')));
		var ht = el('div', 'fm-hero-txt');
		ht.appendChild(txt('h2', null, name));
		ht.appendChild(txt('p', null, 'Image preview. Width and height resize this file.'));
		hero.appendChild(ht);
		sec.appendChild(hero);
		addTabs(sec);
		var card = el('div', 'fm-card');
		var shot = el('div', 'fm-preview');
		var legacy = form.querySelector('img');
		var img = el('img');
		img.alt = name;
		if (legacy && legacy.getAttribute('src')) {
			img.src = legacy.getAttribute('src');
			legacy.classList.add('fm-hide');
		}
		shot.appendChild(img);
		card.appendChild(shot);
		Array.prototype.forEach.call(content.querySelectorAll('div, span, b, p, h3'), function (n) {
			if (n.querySelector && n.querySelector('input, select, textarea, img, form')) { return; }
			var t = clean(n.textContent);
			if (t === 'Image' || t.indexOf('Contents for ') === 0) { n.classList.add('fm-hide'); }
		});
		card.appendChild(form);
		sec.appendChild(card);
		mount(content, sec);
		hideTabs();
	}

	function showLegacy() {
		doc.documentElement.classList.remove('at-fm-page');
		if (liveTree && liveTree.el && !liveTree.el.parentNode) { dropTree(); }
	}
	function onListingClick(ev) {
		if (ev.defaultPrevented || ev.button !== 0 || ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.altKey) { return; }
		var a = ev.target && ev.target.closest ? ev.target.closest('a[href]') : null;
		if (!a || !a.closest('.fm')) { return; }
		if (a.closest('.fm-seg') && isUploadHref(a.getAttribute('href') || a.getAttribute('data-fm-upload-base') || '')) {
			var uploadPath = activeGatorPath();
			if (uploadPath) {
				a.setAttribute('href', withFolderPath(a.getAttribute('data-fm-upload-base') || a.getAttribute('href') || '', uploadPath));
			}
			return;
		}
		if (a.closest('.fm-pager')) {
			var form = pagerForm(a);
			if (!form) { return; }
			ev.preventDefault();
			submitListingForm(form, true);
			return;
		}
		if (a.classList.contains('fm-cr-gator')) {
			ev.preventDefault();
			openGatorPath(a.getAttribute('data-fm-path') || '/');
			return;
		}
		if (a.classList.contains('fm-cr') || a.classList.contains('fm-name') && a.closest('.fm-k-folder, .fm-k-up, .fm-k-link')) {
			var href = a.getAttribute('href') || '';
			if (!href || href.indexOf('javascript:') === 0) { return; }
			ev.preventDefault();
			if (a.classList.contains('fm-name') && a.closest('.fm-k-folder')) {
				if (atlasNameOpenTimer) { win.clearTimeout(atlasNameOpenTimer); }
				atlasNameOpenTimer = win.setTimeout(function () {
					atlasNameOpenTimer = 0;
					openFolder(href, true);
				}, 280);
				return;
			}
			openFolder(href, true);
		}
	}
	function run() {
		if (!doc.body || !doc.body.classList.contains('atlas')) { showLegacy(); return; }
		if (doc.documentElement.classList.contains('at-embed')) { showLegacy(); return; }
		var d0 = data();
		if (d0.panel === false) { showLegacy(); return; }
		try {
			var k = kind();
			if (k === 'list' || k === 'diskspace' || k === 'show') { buildList(); }
			else if (k === 'perm') { buildPerm(); }
			else if (k === 'own') { buildOwn(); }
			else if (k === 'upload' || k === 'upload_s') { buildUpload(); }
			else if (k === 'thumb' || k === 'thumbnail') { buildSimple('thumb'); }
			else if (k === 'image') { buildImage(); }
			else if (k === 'newdir') { buildSimple('newdir'); }
			else if (k === 'newfile') { buildSimple('newfile'); }
			else if (k === 'rename') { buildSimple('rename'); }
			if (!doc.documentElement.classList.contains('at-fm')) { showLegacy(); }
		} catch (e) {
			doc.documentElement.setAttribute('data-at-error-fm', String(e && e.message));
			showLegacy();
		}
	}
	doc.addEventListener('click', onListingClick, true);
	win.addEventListener('popstate', function () {
		if (!doc.documentElement.classList.contains('at-fm') && !doc.querySelector('.fm')) { return; }
		openFolder(win.location.href, false);
	});
	try { win.history.replaceState({ kloxoFm: 1 }, '', win.location.href); } catch (e) {}
	win.AtlasFiles.openFolder = openFolder;
	if (doc.readyState === 'loading') { doc.addEventListener('DOMContentLoaded', run); }
	else { run(); }
})();
