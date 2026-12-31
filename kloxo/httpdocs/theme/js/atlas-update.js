/*
 * Atlas "Update": status-first page with Check / Update now in the hero (top right).
 *
 * The legacy form stays in the DOM (hidden). The REAL Check For Update, Update Now, Nightly
 * switch and hidden fields are moved into the new layout, so the posted names are unchanged.
 * Update now is hidden until a newer version is waiting. The Nightly switch saves on
 * its own (hidden saveauto) and does not check the repository. If anything throws, the legacy
 * form stays as it was and the error is written to html[data-at-error-up].
 *
 * Data: JSON island #kloxo-up-board printed by Lxupdate::printShowExtra (JSON_HEX_*), then
 * live polls of /theme/lbin/update-status.php so Check / a running upcp / the finished
 * version show without a manual reload. Server text is inserted with textContent.
 *
 * Copyright (C) 2026 Kloxo CP contributors. GNU Affero General Public License v3 or later.
 */
(function () {
	'use strict';
	var win = window, doc = document;
	if (win.AtlasUpdate && win.AtlasUpdate.ready && doc.querySelector('form[data-up]')) { return; }
	win.AtlasUpdate = { version: 3 };

	function el(tag, cls, html) {
		var n = doc.createElement(tag);
		if (cls) { n.className = cls; }
		if (html != null) { n.innerHTML = html; }   // static markup from this file only
		return n;
	}
	function txt(tag, cls, text) { var n = el(tag, cls); n.textContent = text == null ? '' : String(text); return n; }

	var IC = {
		check: '<path d="m5 12 4 4 10-10"/>',
		refresh: '<path d="M20 12a8 8 0 1 1-2.3-5.7M20 4v4h-4"/>',
		download: '<path d="M12 4v12M7 11l5 5 5-5"/><path d="M4 20h16"/>',
		shield: '<path d="M12 3 5 6v5c0 4.5 3 8 7 10 4-2 7-5.5 7-10V6z"/><path d="m9 12 2.2 2.2L15.5 10"/>',
		alert: '<path d="M12 3 2 20h20z"/><path d="M12 10v4M12 17.5v.5"/>',
		info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 7.5v.5"/>',
		moon: '<path d="M18 14.5A7 7 0 1 1 9.5 6 6 6 0 0 0 18 14.5z"/>',
		spark: '<path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8z"/>'
	};
	function svg(name, cls) {
		return '<svg class="' + (cls || 'up-ic') + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (IC[name] || IC.info) + '</svg>';
	}

	var URL = '/theme/lbin/update-status.php';
	var POLL_RUNNING = 2500;
	var POLL_IDLE = 8000;
	var FETCH_MS = 10000;
	var ui = null;
	var data = null;
	var timer = null;
	var inflight = false;
	var stopped = false;
	var ctrl = null;
	var sawRunning = false;
	var failN = 0;
	var liveForm = null;

	function tokenOk(v) {
		return typeof v === 'string' && /^[A-Za-z0-9]{32,128}$/.test(v);
	}
	function applyToken(j) {
		if (!liveForm || !j || !tokenOk(j.token)) { return; }
		var inp = liveForm.querySelector('input[name="frm_token"]');
		if (inp && inp.value !== j.token) { inp.value = j.token; }
	}
	function pullToken() {
		return win.fetch(URL, { credentials: 'same-origin', cache: 'no-store' }).then(function (r) {
			var ct = (r.headers && r.headers.get('content-type')) || '';
			if (ct.indexOf('json') === -1) { return null; }
			return r.json();
		}).then(function (j) {
			applyToken(j);
			return j;
		}).catch(function () { return null; });
	}
	// The form token is from when the page was rendered. After a long idle the
	// session token can be a newer one; posting the old one used to blank the
	// page. Fetch the current token, then submit.
	function submitFresh(submitter, busy) {
		if (!liveForm) { return; }
		liveForm.setAttribute('data-kloxo-busy', busy);
		pullToken().then(function () {
			if (submitter) { submitter.setAttribute('data-up-go', '1'); }
			try {
				if (liveForm.requestSubmit) {
					if (submitter) { liveForm.requestSubmit(submitter); }
					else { liveForm.requestSubmit(); }
				} else {
					liveForm.submit();
				}
			} catch (e) {
				liveForm.submit();
			}
		});
	}

	function ago(ts) {
		ts = Number(ts) || 0;
		if (ts <= 0) { return 'Never checked'; }
		var s = Math.floor(Date.now() / 1000 - ts);
		if (s < 20) { return 'Just now'; }
		if (s < 60) { return s + ' seconds ago'; }
		if (s < 3600) { var m = Math.floor(s / 60); return m + (m === 1 ? ' minute ago' : ' minutes ago'); }
		if (s < 86400) { var h = Math.floor(s / 3600); return h + (h === 1 ? ' hour ago' : ' hours ago'); }
		var d = Math.floor(s / 86400);
		return d === 1 ? 'Yesterday' : d + ' days ago';
	}

	function viewOf(d) {
		var running = !!d.running;
		var available = !!d.available;
		var never = !(Number(d.checked_at) > 0) && !d.check_error;
		var failed = !running && d.job_state === 'done' && d.job_ok === false;
		var tone = running ? 'run' : (d.check_error || failed ? 'bad' : (available ? 'ready' : (never ? 'info' : 'ok')));
		var icon = running ? 'refresh' : (d.check_error || failed ? 'alert' : (available ? 'download' : (never ? 'info' : 'shield')));
		var title = 'You\'re up to date';
		var sub = d.installed ? ('Installed version ' + d.installed + '.') : 'No version is recorded yet.';
		if (running) {
			title = d.trigger === 'rollback' ? 'Rolling back…' : 'Updating…';
			sub = (d.from && d.to) ? (d.from + ' → ' + d.to + '. The panel may restart for a minute.') : 'The panel is updating in the background.';
		} else if (failed) {
			title = d.rolled_back ? 'Update rolled back' : 'Update failed';
			sub = d.job_error || 'The update did not finish. Check /var/log/kloxo-update.log.';
		} else if (d.check_error) {
			title = 'Could not check';
			sub = d.check_error;
		} else if (never) {
			title = 'Panel updates';
			sub = 'Check the repository for a newer version. Nothing is installed until you press Update now.';
		} else if (available && d.major) {
			title = 'Major update ready';
			sub = d.latest + ' is waiting. Major versions are never installed at night — press Update now.';
		} else if (available) {
			title = 'Update ready';
			sub = d.auto
				? (d.latest + ' will install around 03:30, or press Update now.')
				: (d.latest + ' is waiting. Press Update now, or turn on nightly updates.');
		}
		return { running: running, available: available, never: never, tone: tone, icon: icon, title: title, sub: sub };
	}

	function paint() {
		if (!ui || !data) { return; }
		var v = viewOf(data);
		ui.sec.className = 'up up-' + v.tone;
		ui.hero.className = 'bk-hero up-hero up-hero-' + v.tone;
		if (ui.badge) { ui.badge.innerHTML = svg(v.icon, 'bk-ic'); }
		ui.h2.textContent = v.title;
		ui.p.textContent = v.sub;
		if (ui.checkBtn) {
			ui.checkBtn.hidden = !!v.running;
			ui.checkBtn.value = v.available || v.running ? 'Check again' : 'Check for updates';
		}
		if (ui.nowBtn) {
			ui.nowBtn.hidden = !v.available || !!v.running;
		}
		if (ui.spin) { ui.spin.hidden = !v.running; }
		if (ui.runLbl) { ui.runLbl.hidden = !v.running; }
		if (ui.factInst) { ui.factInst.textContent = data.installed || data.detected || '—'; }
		if (ui.factLatest) { ui.factLatest.textContent = data.latest ? data.latest : (v.never ? 'Not checked yet' : '—'); }
		if (ui.factLast) { ui.factLast.textContent = ago(data.checked_at); }
		if (ui.factLastSmall) {
			if (Number(data.checked_at) > 0) {
				ui.factLastSmall.hidden = false;
				ui.factLastSmall.textContent = new Date(data.checked_at * 1000).toLocaleString();
			} else {
				ui.factLastSmall.hidden = true;
			}
		}
		if (ui.autoSw && typeof data.auto === 'boolean' && ui.autoSw.checked !== !!data.auto) {
			ui.autoSw.checked = !!data.auto;
		}
		paintRollback(v.running);
	}

	function snapshotsOf(d) {
		return d && Array.isArray(d.snapshots) ? d.snapshots : [];
	}

	function selectedStamp() {
		if (!ui || !ui.rbList) { return ''; }
		var on = ui.rbList.querySelector('input[name="up-rb-pick"]:checked');
		return on ? String(on.value || '') : '';
	}

	function paintRollback(running) {
		if (!ui || !ui.rbCard) { return; }
		var rows = snapshotsOf(data);
		var keep = selectedStamp();
		ui.rbList.textContent = '';
		if (rows.length === 0) {
			ui.rbEmpty.hidden = false;
			ui.rbList.hidden = true;
		} else {
			ui.rbEmpty.hidden = true;
			ui.rbList.hidden = false;
			rows.forEach(function (row, i) {
				if (!row || typeof row.stamp !== 'string') { return; }
				var lab = el('label', 'up-rb-row');
				var inp = doc.createElement('input');
				inp.type = 'radio';
				inp.name = 'up-rb-pick';
				inp.value = row.stamp;
				if ((keep && keep === row.stamp) || (!keep && i === 0)) { inp.checked = true; }
				inp.disabled = !!running;
				lab.appendChild(inp);
				var txtWrap = el('span', 'up-rb-txt');
				txtWrap.appendChild(txt('b', 'up-mono', row.version || row.stamp));
				var meta = (row.created || '') + (row.kind === 'major' ? ' · major' : ' · minor');
				txtWrap.appendChild(txt('small', null, meta));
				lab.appendChild(txtWrap);
				ui.rbList.appendChild(lab);
			});
		}
		if (ui.rbBtn) {
			ui.rbBtn.hidden = rows.length === 0 || !!running;
			ui.rbBtn.disabled = !!running;
		}
		if (ui.rbStamp) {
			ui.rbStamp.value = selectedStamp();
		}
	}

	function mergePoll(j) {
		if (!data) { data = {}; }
		var job = j.job && typeof j.job === 'object' ? j.job : {};
		if (typeof j.installed === 'string') { data.installed = j.installed; }
		if (typeof j.latest === 'string') { data.latest = j.latest; }
		data.available = !!j.available;
		data.major = !!j.major;
		if (j.auto !== undefined) { data.auto = !!j.auto; }
		if (typeof j.check_error === 'string') { data.check_error = j.check_error; }
		if (typeof j.checked_at === 'number') { data.checked_at = j.checked_at; }
		if (Array.isArray(j.snapshots)) { data.snapshots = j.snapshots; }
		data.running = job.state === 'running';
		data.from = typeof job.from === 'string' ? job.from : '';
		data.to = typeof job.to === 'string' ? job.to : '';
		data.trigger = typeof job.trigger === 'string' ? job.trigger : '';
		data.job_state = typeof job.state === 'string' ? job.state : '';
		data.job_ok = !!job.ok;
		data.rolled_back = !!job.rolled_back;
		data.job_error = typeof job.error === 'string' ? job.error : '';
	}

	function assetOk(path) {
		return win.fetch(path + '?ready=' + Date.now(), { credentials: 'same-origin', cache: 'no-store' }).then(function (r) {
			return !!(r && r.ok);
		}).catch(function () { return false; });
	}

	function goReload() {
		try {
			var u = new URL(win.location.href);
			u.searchParams.delete('frm_smessage');
			u.searchParams.delete('frm_emessage');
			u.searchParams.delete('frm_m_smessage_data');
			u.searchParams.delete('frm_m_emessage_data');
			win.location.replace(u.pathname + u.search + u.hash);
		} catch (e) {
			try { win.location.reload(); } catch (e2) { win.location.href = win.location.href; }
		}
	}

	// Do not reload onto a panel that is still restarting: Atlas CSS/JS and the
	// File Manager assets must answer first, otherwise the next page can paint
	// the old header or a blank File Manager until a manual refresh.
	function reloadWhenSettled() {
		var tries = 0;
		function attempt() {
			tries++;
			Promise.all([
				assetOk('/theme/css/atlas.css'),
				assetOk('/theme/js/atlas.js'),
				assetOk('/theme/css/atlas-files.css'),
				assetOk('/theme/js/atlas-files.js')
			]).then(function (ok) {
				if (ok[0] && ok[1] && ok[2] && ok[3]) { goReload(); return; }
				if (tries < 30) { win.setTimeout(attempt, 1000); return; }
				goReload();
			});
		}
		attempt();
	}

	function schedule(ms) {
		if (timer) { win.clearTimeout(timer); }
		timer = win.setTimeout(poll, ms);
	}

	function poll() {
		if (stopped || inflight || !win.fetch) { return; }
		if (doc.hidden && !(data && data.running) && !sawRunning) {
			schedule(POLL_IDLE);
			return;
		}
		inflight = true;
		if (ctrl) { try { ctrl.abort(); } catch (e) {} }
		ctrl = (typeof AbortController === 'function') ? new AbortController() : null;
		var abortTimer = null;
		if (ctrl) { abortTimer = win.setTimeout(function () { try { ctrl.abort(); } catch (e) {} }, FETCH_MS); }
		win.fetch(URL, { credentials: 'same-origin', cache: 'no-store', signal: ctrl ? ctrl.signal : undefined }).then(function (r) {
			if (abortTimer) { win.clearTimeout(abortTimer); }
			if (r.status === 403) {
				if (sawRunning || (data && data.running)) {
					failN++;
					return null;
				}
				stopped = true;
				return null;
			}
			var ct = (r.headers && r.headers.get('content-type')) || '';
			if (ct.indexOf('json') === -1) {
				failN++;
				return null;
			}
			return r.json();
		}).then(function (j) {
			inflight = false;
			if (stopped) { return; }
			if (!j || !j.ok) {
				// A restart drops these polls. Keep waiting: a reload now would open the old header.
				schedule(POLL_RUNNING);
				return;
			}
			failN = 0;
			applyToken(j);
			var was = !!(data && data.running) || sawRunning;
			mergePoll(j);
			if (data.running) { sawRunning = true; }
			if (was && !data.running) {
				reloadWhenSettled();
				return;
			}
			paint();
			schedule(data.running ? POLL_RUNNING : POLL_IDLE);
		}).catch(function () {
			inflight = false;
			if (abortTimer) { win.clearTimeout(abortTimer); }
			failN++;
			if (data && data.running) { paint(); }
			schedule(POLL_RUNNING);
		});
	}

	function startPoll() {
		if (stopped) { return; }
		poll();
	}

	function build() {
		var dataEl = doc.getElementById('kloxo-up-board');
		if (!dataEl) { return; }
		try { data = JSON.parse(dataEl.textContent || '{}'); } catch (e) { return; }
		if (data && data.running) { sawRunning = true; }

		var form = null;
		var saveAuto = doc.querySelector('input[name="frm_lxupdate_c_saveauto"]');
		if (saveAuto) { form = saveAuto.form; }
		if (!form) { form = doc.querySelector('form[id*="lxupdateinfo"]'); }
		if (!form) { return; }
		liveForm = form;

		if (form.getAttribute('data-up') && ui) {
			paint();
			return;
		}

		var checkBtn = form.querySelector('input.submitbutton[name="frm_submit"]');
		var nowBtn = form.querySelector('input[name="frm_lxupdate_c_installnow"]');
		var rbBtn = form.querySelector('input[name="frm_lxupdate_c_rollbacknow"]');
		var rbStamp = form.querySelector('input[name="frm_lxupdate_c_rollbackstamp"]');
		var autoSw = form.querySelector('input.kloxo-switch[name*="autoupdate"]');
		var autoRow = autoSw ? autoSw.closest('div[align="left"]') : null;

		var v = viewOf(data);

		var sec = el('section', 'up up-' + v.tone);
		var hero = el('div', 'bk-hero up-hero up-hero-' + v.tone,
			'<div class="bk-hero-top"><div class="bk-hero-badge">' + svg(v.icon, 'bk-ic') + '</div>' +
			'<div class="bk-hero-txt"><h2></h2><p></p></div><div class="up-hero-act"></div></div>');
		var h2 = hero.querySelector('h2');
		var p = hero.querySelector('p');
		h2.textContent = v.title;
		p.textContent = v.sub;
		var acts = hero.querySelector('.up-hero-act');
		var badge = hero.querySelector('.bk-hero-badge');

		if (checkBtn) {
			checkBtn.classList.add('up-btn', 'up-btn-check');
			checkBtn.removeAttribute('style');
			checkBtn.hidden = !!v.running;
			checkBtn.value = v.available || v.running ? 'Check again' : 'Check for updates';
			checkBtn.addEventListener('click', function (ev) {
				if (checkBtn.getAttribute('data-up-go') === '1') {
					checkBtn.removeAttribute('data-up-go');
					form.setAttribute('data-kloxo-busy', 'Checking for updates…');
					return;
				}
				ev.preventDefault();
				submitFresh(checkBtn, 'Checking for updates…');
			});
			acts.appendChild(checkBtn);
		}
		if (nowBtn) {
			nowBtn.classList.add('up-btn', 'up-btn-now');
			nowBtn.value = 'Update now';
			nowBtn.removeAttribute('style');
			nowBtn.hidden = !v.available || !!v.running;
			nowBtn.addEventListener('click', function (ev) {
				if (nowBtn.getAttribute('data-up-go') === '1') {
					nowBtn.removeAttribute('data-up-go');
					form.setAttribute('data-kloxo-busy', 'Starting the update…');
					data.running = true;
					data.from = data.installed || '';
					data.to = data.latest || '';
					data.job_state = 'running';
					sawRunning = true;
					paint();
					schedule(POLL_RUNNING);
					return;
				}
				var msg = 'Install ' + (data.latest || 'the new version') + ' now? The panel updates in the background and may restart for a minute.';
				if (!win.confirm(msg)) { ev.preventDefault(); return; }
				ev.preventDefault();
				submitFresh(nowBtn, 'Starting the update…');
				data.running = true;
				data.from = data.installed || '';
				data.to = data.latest || '';
				data.job_state = 'running';
				sawRunning = true;
				paint();
				schedule(POLL_RUNNING);
			});
			acts.appendChild(nowBtn);
		}
		var spin = el('span', 'up-spin', svg('refresh'));
		var runLbl = txt('span', 'up-run-l', 'Updating in the background');
		spin.hidden = !v.running;
		runLbl.hidden = !v.running;
		acts.appendChild(spin);
		acts.appendChild(runLbl);
		sec.appendChild(hero);

		var facts = el('div', 'up-facts');
		function fact(k, vtxt, extra) {
			var d = el('div', 'up-fact');
			d.appendChild(txt('em', null, k));
			var b = txt('b', extra ? 'up-mono' : null, vtxt);
			d.appendChild(b);
			facts.appendChild(d);
			return { wrap: d, b: b };
		}
		var inst = fact('Installed', data.installed || data.detected || '—', true);
		var lat = fact('Latest in repository', data.latest ? data.latest : (v.never ? 'Not checked yet' : '—'), true);
		var last = fact('Last checked', ago(data.checked_at));
		var lastSmall = txt('small', null, '');
		last.wrap.appendChild(lastSmall);
		if (data.name || data.note) {
			fact('Release', ((data.name || 'Kloxo CP') + (data.note ? ' · ' + data.note : '')));
		}
		sec.appendChild(facts);

		var autoCard = el('div', 'up-auto');
		autoCard.appendChild(el('span', 'up-auto-ico', svg('moon')));
		var autoTxt = el('div', 'up-auto-txt');
		autoTxt.appendChild(txt('b', null, 'Nightly automatic updates'));
		autoTxt.appendChild(txt('small', null, 'Minor versions install around 03:30. A major version always waits for Update now.'));
		autoCard.appendChild(autoTxt);
		if (autoSw) {
			autoSw.removeAttribute('style');
			autoCard.appendChild(autoSw);
		}
		sec.appendChild(autoCard);

		var rbCard = el('div', 'up-rb');
		rbCard.appendChild(txt('b', 'up-rb-title', 'Available rollback versions'));
		rbCard.appendChild(txt('small', 'up-rb-help', 'Restores the panel software only. Sites, mail, domains, and accounts stay as they are.'));
		var rbEmpty = txt('p', 'up-rb-empty', 'No rollback versions yet. A snapshot is saved before each update.');
		var rbList = el('div', 'up-rb-list');
		rbCard.appendChild(rbEmpty);
		rbCard.appendChild(rbList);
		if (rbBtn) {
			rbBtn.classList.add('up-btn', 'up-btn-rb');
			rbBtn.value = 'Roll back';
			rbBtn.removeAttribute('style');
			rbBtn.addEventListener('click', function (ev) {
				if (rbBtn.getAttribute('data-up-go') === '1') {
					rbBtn.removeAttribute('data-up-go');
					form.setAttribute('data-kloxo-busy', 'Starting the rollback…');
					return;
				}
				var stamp = selectedStamp();
				if (!stamp) {
					ev.preventDefault();
					win.alert('Select a rollback version first.');
					return;
				}
				if (rbStamp) { rbStamp.value = stamp; }
				var pick = null;
				snapshotsOf(data).forEach(function (row) { if (row && row.stamp === stamp) { pick = row; } });
				var label = pick && pick.version ? pick.version : stamp;
				var when = pick && pick.created ? (' (' + pick.created + ')') : '';
				var msg = 'Roll the panel back to ' + label + when + '? Sites, mail, domains, and accounts stay as they are. The panel may restart for a minute.';
				if (!win.confirm(msg)) { ev.preventDefault(); return; }
				ev.preventDefault();
				submitFresh(rbBtn, 'Starting the rollback…');
				data.running = true;
				data.from = data.installed || '';
				data.to = label;
				data.job_state = 'running';
				sawRunning = true;
				paint();
				schedule(POLL_RUNNING);
			});
			rbCard.appendChild(rbBtn);
		}
		rbList.addEventListener('change', function () {
			if (rbStamp) { rbStamp.value = selectedStamp(); }
		});
		sec.appendChild(rbCard);

		if (autoSw && saveAuto && !autoSw.getAttribute('data-up-bound')) {
			autoSw.setAttribute('data-up-bound', '1');
			autoSw.addEventListener('change', function () {
				if (autoSw.getAttribute('data-up-go') === '1') {
					autoSw.removeAttribute('data-up-go');
					return;
				}
				saveAuto.value = '1';
				submitFresh(null, 'Saving…');
			});
		}

		var inner = form.querySelector('div[align="left"][style*="600px"], div[align="left"][style*="border"]');
		form.insertBefore(sec, form.firstChild);
		Array.prototype.forEach.call(form.querySelectorAll('div[align="left"]'), function (row) {
			if (row === autoRow) { row.classList.add('up-hide'); return; }
			if (row.querySelector('input.submitbutton, input.kloxo-extra-btn')) { row.classList.add('up-hide'); return; }
			if (row.querySelector('input[type="hidden"]') && !row.querySelector('input:not([type="hidden"]), select, textarea, label')) { return; }
			row.classList.add('up-hide');
		});
		Array.prototype.forEach.call(form.querySelectorAll('div[style*="width: 400px"]'), function (t) { t.classList.add('up-hide'); });
		if (inner) { inner.classList.add('up-skin'); }
		var help = doc.querySelector('.kloxo-help-box');
		if (help) { help.classList.add('up-hide'); }

		form.setAttribute('data-up', '1');
		doc.documentElement.classList.add('at-up');

		ui = {
			sec: sec, hero: hero, h2: h2, p: p, badge: badge, acts: acts,
			checkBtn: checkBtn, nowBtn: nowBtn, spin: spin, runLbl: runLbl,
			factInst: inst.b, factLatest: lat.b, factLast: last.b, factLastSmall: lastSmall,
			autoSw: autoSw, rbCard: rbCard, rbList: rbList, rbEmpty: rbEmpty, rbBtn: rbBtn, rbStamp: rbStamp
		};
		paint();
		win.AtlasUpdate.ready = true;
		win.AtlasUpdate.paint = paint;
		win.AtlasUpdate.poll = poll;
	}

	function run() {
		if (!doc.body || !doc.body.classList.contains('atlas')) { return; }
		try {
			build();
			if (win.AtlasUpdate.ready) { startPoll(); }
		} catch (e) { doc.documentElement.setAttribute('data-at-error-up', String(e && e.message)); }
	}
	if (doc.readyState === 'loading') { doc.addEventListener('DOMContentLoaded', function () { win.setTimeout(run, 0); }); }
	else { win.setTimeout(run, 0); }
	win.addEventListener('pageshow', function (e) {
		if (e.persisted && win.AtlasUpdate && win.AtlasUpdate.ready) { poll(); }
	});
})();
