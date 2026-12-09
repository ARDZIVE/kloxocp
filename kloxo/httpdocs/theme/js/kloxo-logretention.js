/*
 * Log Retention page (Server > Log Manager > Log Retention). The server prints a plain form plus
 * one data row ("LRJSON:{...}": size and age of the old log files per group). This script lays the
 * real form fields out as a dashboard: totals on top, one card per group of logs with a usage bar,
 * one-click presets, a custom value and a live "Update will delete N files (X MB)" preview.
 *
 * The inputs themselves are MOVED into the cards, never copied, so the form posts exactly what the
 * plain form would. Without this script (or if it fails before moving anything) the plain form works.
 * All dynamic text is set with textContent.
 */
(function (win, doc) {
	'use strict';

	if (win.KloxoLogRetention) {
		return;
	}

	var UNIT_DAYS = { days: 1, weeks: 7, months: 30 };
	var ICON = { domains: 'globe', webserver: 'server', mail: 'envelope', panel: 'shield-halved', system: 'gears', journal: 'list' };
	var PRESETS = [
		{ t: 'System default', v: '', u: 'days', days: 0 },
		{ t: '7 days', v: '7', u: 'days', days: 7 },
		{ t: '14 days', v: '14', u: 'days', days: 14 },
		{ t: '30 days', v: '30', u: 'days', days: 30 },
		{ t: '3 months', v: '3', u: 'months', days: 90 },
		{ t: '6 months', v: '6', u: 'months', days: 180 },
		{ t: '1 year', v: '365', u: 'days', days: 365 }
	];
	var FA = '/theme/fontawesome/svgs/solid/';

	var CSS = '' +
		'.kloxo-lr{--lr-ink:var(--ink,#0d1626);--lr-muted:var(--muted,#5b6578);--lr-line:var(--line,rgba(13,22,38,.12));' +
		'--lr-surface:var(--surface,#fff);--lr-soft:var(--surface-2,#f4f6fa);--lr-accent:var(--btn-primary,#5b5f97);' +
		'--lr-accent-soft:var(--btn-primary-tint,#ecedf5);--lr-bad:var(--bad,#f04438);--lr-ok:var(--ok,#17b26a);' +
		'color:var(--lr-ink);margin:6px 0 90px;text-align:left}' +
		'.kloxo-lr-box{max-width:none!important;width:auto!important;overflow:visible!important;margin:0 0 12px!important;background:transparent!important;border:0!important;box-shadow:none!important;padding:0!important}' +
		'.kloxo-lr *{box-sizing:border-box}' +
		'.kloxo-lr-lead{margin:0 0 16px;font-size:14px;line-height:1.55;color:var(--lr-muted);max-width:860px}' +
		'.kloxo-lr-tiles{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;margin-bottom:16px}' +
		'.kloxo-lr-tile{position:relative;overflow:hidden;padding:16px 16px 14px 18px;border:1px solid var(--lr-line);border-radius:14px;background:var(--lr-surface)}' +
		'.kloxo-lr-tile:before{content:"";position:absolute;left:0;top:0;bottom:0;width:4px;background:var(--lr-accent)}' +
		'.kloxo-lr-tile.is-hot:before{background:var(--lr-bad)}.kloxo-lr-tile.is-ok:before{background:var(--lr-ok)}' +
		'body.atlas .kloxo-lr .kloxo-lr-cap{display:block;font-size:11.5px;font-weight:600;letter-spacing:.04em;text-transform:uppercase;color:var(--lr-muted)}' +
		'body.atlas .kloxo-lr .kloxo-lr-big{display:block;margin:4px 0 2px;font-size:26px;line-height:1.15;font-weight:750;letter-spacing:-.01em;color:var(--lr-ink)}' +
		'body.atlas .kloxo-lr .kloxo-lr-sub{display:block;font-size:12.5px;color:var(--lr-muted)}' +
		'.kloxo-lr-master{display:flex;align-items:center;gap:14px;margin-bottom:16px;padding:14px 16px;border:1px solid var(--lr-line);border-radius:14px;background:var(--lr-surface)}' +
		'.kloxo-lr-master b{display:block;font-size:15px}.kloxo-lr-master span{display:block;font-size:12.5px;color:var(--lr-muted);margin-top:2px}' +
		'.kloxo-lr-sw:focus-visible{outline:none;box-shadow:var(--focus-ring,0 0 0 3px rgba(91,95,151,.3))}' +
		'.kloxo-lr-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(360px,1fr));gap:14px;transition:opacity .15s}' +
		'.kloxo-lr.is-off .kloxo-lr-grid{opacity:.5}' +
		'.kloxo-lr-card{display:flex;flex-direction:column;gap:12px;padding:16px;border:1px solid var(--lr-line);border-radius:16px;background:var(--lr-surface);box-shadow:var(--shadow,none)}' +
		'.kloxo-lr-card.is-hot{border-color:color-mix(in srgb,var(--lr-bad) 45%,var(--lr-line))}' +
		'.kloxo-lr-head{display:flex;align-items:flex-start;gap:12px}' +
		'.kloxo-lr-ico{flex:none;width:40px;height:40px;border-radius:12px;background:var(--lr-accent-soft);display:grid;place-items:center}' +
		'.kloxo-lr-ico i{display:block;width:20px;height:20px;background:var(--lr-accent);-webkit-mask:var(--m) center/contain no-repeat;mask:var(--m) center/contain no-repeat}' +
		'.kloxo-lr-head>div:nth-child(2){flex:1 1 0;min-width:0}' +
		'.kloxo-lr-head h3{margin:0;font-size:15.5px;font-weight:700;line-height:1.25}' +
		'.kloxo-lr-head p{margin:2px 0 0;font-size:12.5px;line-height:1.4;color:var(--lr-muted)}' +
		'.kloxo-lr-badge{margin-left:auto;flex:none;padding:3px 10px;border-radius:999px;font-size:12px;font-weight:650;white-space:nowrap;background:var(--lr-soft);color:var(--lr-muted);border:1px solid var(--lr-line)}' +
		'.kloxo-lr-badge.is-on{background:var(--lr-accent-soft);color:var(--lr-accent);border-color:transparent}' +
		'.kloxo-lr-bar{height:10px;border-radius:999px;background:var(--lr-soft);overflow:hidden;display:flex;border:1px solid var(--lr-line)}' +
		'.kloxo-lr-bar b{display:block;height:100%;background:color-mix(in srgb,var(--lr-accent) 70%,#fff);transition:width .25s}' +
		'.kloxo-lr-bar u{display:block;height:100%;background:var(--lr-bad);text-decoration:none;transition:width .25s}' +
		'.kloxo-lr-use{font-size:12.5px;color:var(--lr-muted);margin-top:6px}' +
		'body.atlas .kloxo-lr button.kloxo-lr-chip.kloxo-lr-chip{display:inline-flex!important;min-height:0!important;padding:5px 11px!important;border-radius:999px!important;border:1px solid var(--lr-line)!important;background:var(--lr-surface)!important;color:var(--lr-ink)!important;font-size:12.5px!important;font-weight:600!important;line-height:1.2!important;font-family:inherit!important;cursor:pointer;transition:background .12s,border-color .12s}' +
		'body.atlas .kloxo-lr button.kloxo-lr-chip.kloxo-lr-chip:hover{background:var(--lr-accent-soft)!important;border-color:var(--lr-accent)!important}' +
		'body.atlas .kloxo-lr button.kloxo-lr-chip.kloxo-lr-chip.is-active{background:var(--lr-accent)!important;border-color:var(--lr-accent)!important;color:var(--btn-primary-ink,#fff)!important}' +
		'body.atlas .kloxo-lr button.kloxo-lr-sw.kloxo-lr-sw{flex:none;position:relative;display:block!important;width:46px;min-width:46px;height:26px;min-height:26px!important;padding:0!important;margin:0;border:0!important;border-radius:999px!important;background:#b8c0cf!important;cursor:pointer;box-shadow:none;transition:background .15s}' +
		'body.atlas .kloxo-lr button.kloxo-lr-sw.kloxo-lr-sw:after{content:"";position:absolute;top:3px;left:3px;width:20px;height:20px;border-radius:50%;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,.3);transition:transform .15s}' +
		'body.atlas .kloxo-lr button.kloxo-lr-sw.kloxo-lr-sw[aria-checked=true]{background:var(--lr-accent)!important}' +
		'body.atlas .kloxo-lr button.kloxo-lr-sw.kloxo-lr-sw[aria-checked=true]:after{transform:translateX(20px)}' +
		'.kloxo-lr-custom{display:flex;align-items:center;gap:8px;font-size:12.5px;color:var(--lr-muted)}' +
		'.kloxo-lr-custom input[type=text],.kloxo-lr-custom input:not([type]){width:84px!important;min-width:0}' +
		'.kloxo-lr-custom select{width:auto!important;min-width:0}' +
		'.kloxo-lr-custom input.is-bad{border-color:var(--lr-bad)!important;box-shadow:0 0 0 3px rgba(240,68,56,.18)}' +
		'.kloxo-lr-preview{display:flex;align-items:center;gap:8px;padding:9px 12px;border-radius:10px;background:var(--lr-soft);font-size:12.5px;line-height:1.35;color:var(--lr-muted)}' +
		'.kloxo-lr-preview i{flex:none;width:15px;height:15px;background:currentColor;-webkit-mask:var(--m) center/contain no-repeat;mask:var(--m) center/contain no-repeat}' +
		'.kloxo-lr-preview.is-del{background:rgba(240,68,56,.1);color:var(--lr-bad);font-weight:650}' +
		'.kloxo-lr-preview.is-ok{color:var(--lr-ok)}' +
		'.kloxo-lr-bottom{position:sticky;bottom:78px;z-index:5;display:flex;align-items:center;gap:14px;margin-top:18px;padding:12px 16px;border:1px solid var(--lr-line);border-radius:14px;' +
		'background:var(--glass,rgba(255,255,255,.88));-webkit-backdrop-filter:blur(10px);backdrop-filter:blur(10px);box-shadow:var(--shadow,0 6px 24px rgba(0,0,0,.12))}' +
		'.kloxo-lr-bottom p{margin:0;flex:1;font-size:13px;color:var(--lr-muted)}.kloxo-lr-bottom p b{color:var(--lr-ink)}' +
		'@media (max-width:520px){.kloxo-lr-tiles{grid-template-columns:1fr 1fr}.kloxo-lr-big{font-size:20px!important}.kloxo-lr-bottom{bottom:100px}.kloxo-lr-grid{grid-template-columns:1fr}.kloxo-lr-head{flex-wrap:wrap}.kloxo-lr-badge{margin-left:52px}.kloxo-lr-bottom{flex-direction:column;align-items:stretch}}';

	function el(tag, cls, text) {
		var n = doc.createElement(tag);
		if (cls) {
			n.className = cls;
		}
		if (text !== undefined && text !== null) {
			n.textContent = String(text);
		}
		return n;
	}

	function icon(name) {
		var i = el('i');
		i.style.setProperty('--m', 'url(' + FA + name + '.svg)');
		return i;
	}

	function bytes(n) {
		n = Math.max(0, Number(n) || 0);
		var u = ['B', 'KB', 'MB', 'GB', 'TB'], i = 0;
		while (n >= 1024 && i < u.length - 1) {
			n /= 1024;
			i++;
		}
		return (i === 0 ? String(Math.round(n)) : n.toFixed(n >= 100 ? 0 : 1)) + ' ' + u[i];
	}

	function plural(n, w) {
		return n + ' ' + w + (n === 1 ? '' : 's');
	}

	function field(form, name) {
		return form.querySelector('[name$="' + name + '"]');
	}

	function findData(form) {
		var w = doc.createTreeWalker(form, NodeFilter.SHOW_TEXT, null), n;
		while ((n = w.nextNode())) {
			if (n.nodeValue.replace(/^\s+/, '').indexOf('LRJSON:') === 0) {
				return n;
			}
		}
		return null;
	}

	function parseData(node) {
		try {
			return JSON.parse(node.nodeValue.replace(/^\s+/, '').slice(7));
		} catch (e) {
			return null;
		}
	}

	function keepDays(valueInput, unitSelect) {
		var v = String(valueInput.value).trim();
		if (v === '' || v === '0') {
			return 0;
		}
		if (!/^\d{1,5}$/.test(v)) {
			return -1;
		}
		return parseInt(v, 10) * (UNIT_DAYS[unitSelect.value] || 1);
	}

	function wouldDelete(g, days) {
		var files = 0, size = 0;
		if (days <= 0 || !g.ages) {
			return { files: 0, bytes: 0 };
		}
		Object.keys(g.ages).forEach(function (d) {
			if (parseInt(d, 10) >= days) {
				files += g.ages[d][0];
				size += g.ages[d][1];
			}
		});
		return { files: files, bytes: size };
	}

	function build(form, data, node) {
		var ids = Object.keys(data.groups);
		var enabled = field(form, 'lr_enabled');
		var inputs = {};
		for (var k = 0; k < ids.length; k++) {
			var v = field(form, 'lr_' + ids[k] + '_value'), u = field(form, 'lr_' + ids[k] + '_unit');
			if (!v || !u || !enabled) {
				return false;
			}
			inputs[ids[k]] = { v: v, u: u };
		}
		var submit = form.querySelector('input[type=submit],button[type=submit],input.submitbutton');

		// Container of the plain form's rows (a table or a stack of divs): the closest common ancestor of
		// the info/data text, the fields and the submit button. Its row children are hidden once the
		// fields have moved into the cards.
		var box = node.parentNode;
		[enabled, submit].forEach(function (x) {
			while (box && x && !box.contains(x)) {
				box = box.parentNode;
			}
		});
		for (k = 0; k < ids.length; k++) {
			while (box && !box.contains(inputs[ids[k]].v)) {
				box = box.parentNode;
			}
		}
		if (!box || box === form || box === doc.body) {
			return false;
		}

		var root = el('div', 'kloxo-lr');
		var style = el('style');
		style.textContent = CSS;
		root.appendChild(style);

		root.appendChild(el('p', 'kloxo-lr-lead',
			'Old log files are deleted automatically every night once they are older than the time you set. ' +
			'Only rotated copies (access.log.1, error.log-20261201.gz) and dated reports go; the log a service is writing now is never touched. ' +
			'Pick a preset or type your own, and see what would be deleted before you save.'));

		// ---- tiles
		var tiles = el('div', 'kloxo-lr-tiles');
		function tile(label) {
			var t = el('div', 'kloxo-lr-tile');
			var s = el('div', 'kloxo-lr-cap', label), b = el('div', 'kloxo-lr-big'), x = el('div', 'kloxo-lr-sub');
			t.appendChild(s); t.appendChild(b); t.appendChild(x);
			tiles.appendChild(t);
			return { box: t, big: b, sub: x };
		}
		var totalBytes = 0, totalFiles = 0;
		ids.forEach(function (id) {
			totalBytes += data.groups[id].bytes;
			totalFiles += data.groups[id].files;
		});
		var tDisk = tile('Old logs on disk');
		tDisk.big.textContent = data.available ? bytes(totalBytes) : 'n/a';
		tDisk.sub.textContent = data.available ? plural(totalFiles, 'rotated file') : 'The panel back end did not answer';
		var tDel = tile('Deleted on Update');
		var tLast = tile('Last cleanup');
		if (data.last) {
			var dt = new Date(data.last.time * 1000);
			tLast.big.textContent = dt.toLocaleDateString(undefined, { day: 'numeric', month: 'short' }) + ' ' +
				dt.toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' });
			tLast.sub.textContent = 'Freed ' + bytes(data.last.freed) + ' (' + plural(data.last.deleted, 'file') + ')' + (data.last.ok ? '' : ' - with errors');
			tLast.box.classList.add(data.last.ok ? 'is-ok' : 'is-hot');
		} else {
			tLast.big.textContent = 'Never';
			tLast.sub.textContent = 'No cleanup has run yet';
		}
		var tNext = tile('Next automatic run');
		tNext.big.textContent = 'Every night';
		tNext.sub.textContent = 'at 03:27 server time';
		root.appendChild(tiles);

		// ---- master switch
		var master = el('div', 'kloxo-lr-master');
		var sw = el('button', 'kloxo-lr-sw');
		sw.type = 'button';
		sw.setAttribute('role', 'switch');
		var mt = el('div');
		mt.appendChild(el('b', '', 'Automatic cleanup'));
		var mtext = el('span');
		mt.appendChild(mtext);
		master.appendChild(sw);
		master.appendChild(mt);
		var hiddenSel = el('span');
		hiddenSel.style.display = 'none';
		hiddenSel.appendChild(enabled); // stays in the form
		master.appendChild(hiddenSel);
		root.appendChild(master);

		// ---- cards
		var grid = el('div', 'kloxo-lr-grid');
		var cards = {};
		ids.forEach(function (id) {
			var g = data.groups[id], inp = inputs[id];
			var c = el('section', 'kloxo-lr-card');

			var head = el('div', 'kloxo-lr-head');
			var ic = el('div', 'kloxo-lr-ico');
			ic.appendChild(icon(ICON[id] || 'gear'));
			head.appendChild(ic);
			var ht = el('div');
			ht.appendChild(el('h3', '', g.label));
			ht.appendChild(el('p', '', g.hint));
			head.appendChild(ht);
			var badge = el('span', 'kloxo-lr-badge');
			head.appendChild(badge);
			c.appendChild(head);

			var bar = null, barKeep = null, barDel = null, use = null;
			if (id !== 'journal') {
				var wrap = el('div');
				bar = el('div', 'kloxo-lr-bar');
				barKeep = el('b');
				barDel = el('u');
				bar.appendChild(barKeep);
				bar.appendChild(barDel);
				wrap.appendChild(bar);
				use = el('div', 'kloxo-lr-use');
				wrap.appendChild(use);
				c.appendChild(wrap);
			}

			var chips = el('div', 'kloxo-lr-chips');
			var chipEls = PRESETS.map(function (p) {
				var b = el('button', 'kloxo-lr-chip', p.t);
				b.type = 'button';
				b.addEventListener('click', function () {
					inp.v.value = p.v;
					inp.u.value = p.u;
					refresh();
				});
				chips.appendChild(b);
				return b;
			});
			c.appendChild(chips);

			var custom = el('div', 'kloxo-lr-custom');
			custom.appendChild(el('span', '', 'Custom: keep for'));
			custom.appendChild(inp.v);
			custom.appendChild(inp.u);
			c.appendChild(custom);

			var prev = el('div', 'kloxo-lr-preview');
			var pi = el('i');
			var pt = el('span');
			prev.appendChild(pi);
			prev.appendChild(pt);
			c.appendChild(prev);

			inp.v.addEventListener('input', refresh);
			inp.u.addEventListener('change', refresh);
			grid.appendChild(c);
			cards[id] = { box: c, badge: badge, barKeep: barKeep, barDel: barDel, use: use, chips: chipEls, prev: prev, pi: pi, pt: pt };
		});
		root.appendChild(grid);

		// ---- bottom bar with the real submit button
		var bottom = el('div', 'kloxo-lr-bottom');
		var bp = el('p');
		bottom.appendChild(bp);
		if (submit) {
			bottom.appendChild(submit);
		}
		root.appendChild(bottom);

		function refresh() {
			var on = enabled.value === 'on';
			sw.setAttribute('aria-checked', on ? 'true' : 'false');
			sw.setAttribute('aria-label', 'Automatic cleanup');
			root.classList.toggle('is-off', !on);
			mtext.textContent = on ? 'On: the limits below are applied every night and right after you press Update.'
				: 'Off: nothing is deleted or rotated by Kloxo. Your limits are kept for when you switch it back on.';

			var sumFiles = 0, sumBytes = 0, groupsHit = 0, bad = false;
			ids.forEach(function (id) {
				var g = data.groups[id], inp = inputs[id], c = cards[id];
				var days = keepDays(inp.v, inp.u);
				var invalid = days < 0;
				bad = bad || invalid;
				inp.v.classList.toggle('is-bad', invalid);
				var del = (on && !invalid) ? wouldDelete(g, days) : { files: 0, bytes: 0 };
				sumFiles += del.files;
				sumBytes += del.bytes;
				if (del.files > 0) {
					groupsHit++;
				}

				// badge
				if (invalid) {
					c.badge.textContent = 'Invalid value';
					c.badge.className = 'kloxo-lr-badge';
				} else if (days === 0) {
					c.badge.textContent = 'System default';
					c.badge.className = 'kloxo-lr-badge';
				} else {
					var vv = parseInt(inp.v.value, 10);
					c.badge.textContent = 'Keep ' + vv + ' ' + (vv === 1 ? inp.u.value.replace(/s$/, '') : inp.u.value);
					c.badge.className = 'kloxo-lr-badge is-on';
				}

				// presets
				PRESETS.forEach(function (p, i) {
					c.chips[i].classList.toggle('is-active', !invalid && p.days === days);
				});

				// bar
				if (c.barKeep) {
					var total = g.bytes;
					var pctDel = total > 0 ? Math.min(100, del.bytes * 100 / total) : 0;
					c.barDel.style.width = pctDel + '%';
					c.barKeep.style.width = (total > 0 ? 100 - pctDel : 0) + '%';
					c.use.textContent = g.files > 0
						? plural(g.files, 'rotated file') + ' - ' + bytes(total) + ' on disk'
						: 'No rotated logs on disk';
				}

				// preview
				var cls = 'kloxo-lr-preview', msg, ico = 'circle-info';
				if (id === 'journal') {
					msg = days > 0 ? 'journald will be trimmed to the last ' + days + ' days.' : 'journald keeps its own size limit.';
					ico = 'list';
				} else if (invalid) {
					msg = 'Enter a whole number, or leave it empty for the system default.';
					ico = 'circle-exclamation';
				} else if (days === 0) {
					msg = 'Kloxo will not delete anything here; the system log rotation decides.';
				} else if (del.files > 0) {
					cls += ' is-del';
					msg = 'Update will delete ' + plural(del.files, 'file') + ' (' + bytes(del.bytes) + ').';
					ico = 'trash-can';
				} else {
					cls += ' is-ok';
					msg = 'Nothing is older than this right now.';
					ico = 'circle-check';
				}
				c.prev.className = cls;
				c.pt.textContent = msg;
				c.pi.style.setProperty('--m', 'url(' + FA + ico + '.svg)');
				c.box.classList.toggle('is-hot', del.files > 0);
			});

			tDel.big.textContent = sumFiles > 0 ? bytes(sumBytes) : 'Nothing';
			tDel.sub.textContent = sumFiles > 0 ? plural(sumFiles, 'file') + ' in ' + plural(groupsHit, 'group')
				: (on ? 'No file is older than your limits' : 'Automatic cleanup is off');
			tDel.box.classList.toggle('is-hot', sumFiles > 0);
			bp.textContent = '';
			var b1 = el('b', '', sumFiles > 0 ? 'Update deletes ' + plural(sumFiles, 'file') + ' (' + bytes(sumBytes) + ')' : 'Update deletes nothing right now');
			bp.appendChild(b1);
			bp.appendChild(doc.createTextNode(' - the settings are saved and applied at once.'));
			if (bad && submit) {
				bp.appendChild(doc.createTextNode(' Fix the highlighted value first.'));
			}
		}

		sw.addEventListener('click', function () {
			enabled.value = enabled.value === 'on' ? 'off' : 'on';
			refresh();
		});

		// ---- swap the plain form for the dashboard
		var rows = [].slice.call(box.children);
		box.classList.add('kloxo-lr-box');
		box.insertBefore(root, box.firstChild);
		rows.forEach(function (r) {
			if (r.tagName !== 'INPUT' && r.tagName !== 'SCRIPT' && r !== root) {
				r.style.display = 'none';
			}
		});
		refresh();
		return true;
	}

	function init() {
		var probe = doc.querySelector('[name$="lr_domains_value"]');
		if (!probe || !probe.form) {
			return;
		}
		var form = probe.form;
		var node = findData(form);
		var data = node ? parseData(node) : null;
		if (!data || !data.groups) {
			return;
		}
		try {
			if (build(form, data, node)) {
				doc.documentElement.setAttribute('data-lr', '1');
			}
		} catch (e) {
			doc.documentElement.setAttribute('data-lr-error', String(e && e.message || e));
		}
	}

	win.KloxoLogRetention = { init: init };
	if (doc.readyState === 'loading') {
		doc.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})(window, document);
