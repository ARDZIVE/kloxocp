/*
 * Atlas "Update": status-first page with Check / Update now in the hero (top right).
 *
 * The legacy form stays in the DOM (hidden). The REAL Check For Update, Update Now, Nightly
 * switch and hidden fields are moved into the new layout, so the posted names are unchanged.
 * Update now is only in the form when a newer version is waiting. The Nightly switch saves on
 * its own (hidden saveauto) and does not check the repository. If anything throws, the legacy
 * form stays as it was and the error is written to html[data-at-error-up].
 *
 * Data: JSON island #kloxo-up-board printed by Lxupdate::printShowExtra (JSON_HEX_*).
 * Server text is inserted with textContent.
 *
 * Copyright (C) 2026 Kloxo CP contributors. GNU Affero General Public License v3 or later.
 */
(function () {
	'use strict';
	var win = window, doc = document;
	if (win.AtlasUpdate) { return; }
	win.AtlasUpdate = { version: 1 };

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

	function build() {
		var dataEl = doc.getElementById('kloxo-up-board');
		if (!dataEl) { return; }
		var data;
		try { data = JSON.parse(dataEl.textContent || '{}'); } catch (e) { return; }

		var form = null;
		var saveAuto = doc.querySelector('input[name="frm_lxupdate_c_saveauto"]');
		if (saveAuto) { form = saveAuto.form; }
		if (!form) { form = doc.querySelector('form[id*="lxupdateinfo"]'); }
		if (!form || form.getAttribute('data-up')) { return; }

		var checkBtn = form.querySelector('input.submitbutton[name="frm_submit"]');
		var nowBtn = form.querySelector('input[name="frm_lxupdate_c_installnow"]');
		var autoSw = form.querySelector('input.kloxo-switch[name*="autoupdate"]');
		var autoRow = autoSw ? autoSw.closest('div[align="left"]') : null;

		var running = !!data.running;
		var available = !!data.available;
		var never = !(Number(data.checked_at) > 0) && !data.check_error;
		var tone = running ? 'run' : (data.check_error ? 'bad' : (available ? 'ready' : (never ? 'info' : 'ok')));
		var icon = running ? 'refresh' : (data.check_error ? 'alert' : (available ? 'download' : (never ? 'info' : 'shield')));

		var title = 'You\'re up to date';
		var sub = data.installed ? ('Installed version ' + data.installed + '.') : 'No version is recorded yet.';
		if (running) {
			title = 'Updating…';
			sub = (data.from && data.to) ? (data.from + ' → ' + data.to + '. The panel may restart for a minute.') : 'The panel is updating in the background.';
		} else if (data.check_error) {
			title = 'Could not check';
			sub = data.check_error;
		} else if (never) {
			title = 'Panel updates';
			sub = 'Check the repository for a newer version. Nothing is installed until you press Update now.';
		} else if (available && data.major) {
			title = 'Major update ready';
			sub = data.latest + ' is waiting. Major versions are never installed at night — press Update now.';
		} else if (available) {
			title = 'Update ready';
			sub = data.auto
				? (data.latest + ' will install around 03:30, or press Update now.')
				: (data.latest + ' is waiting. Press Update now, or turn on nightly updates.');
		}

		var sec = el('section', 'up up-' + tone);
		var hero = el('div', 'bk-hero up-hero up-hero-' + tone,
			'<div class="bk-hero-top"><div class="bk-hero-badge">' + svg(icon, 'bk-ic') + '</div>' +
			'<div class="bk-hero-txt"><h2></h2><p></p></div><div class="up-hero-act"></div></div>');
		hero.querySelector('h2').textContent = title;
		hero.querySelector('p').textContent = sub;
		var acts = hero.querySelector('.up-hero-act');

		if (checkBtn) {
			checkBtn.classList.add('up-btn', 'up-btn-check');
			checkBtn.value = available || running ? 'Check again' : 'Check for updates';
			checkBtn.removeAttribute('style');
			if (running) { checkBtn.hidden = true; }
			checkBtn.addEventListener('click', function () { form.setAttribute('data-kloxo-busy', 'Checking for updates…'); });
			acts.appendChild(checkBtn);
		}
		if (nowBtn) {
			nowBtn.classList.add('up-btn', 'up-btn-now');
			nowBtn.value = 'Update now';
			nowBtn.removeAttribute('style');
			if (running) { nowBtn.hidden = true; }
			nowBtn.addEventListener('click', function (ev) {
				var msg = 'Install ' + (data.latest || 'the new version') + ' now? The panel updates in the background and may restart for a minute.';
				if (!win.confirm(msg)) { ev.preventDefault(); return; }
				form.setAttribute('data-kloxo-busy', 'Starting the update…');
			});
			acts.appendChild(nowBtn);
		}
		if (running) {
			acts.appendChild(el('span', 'up-spin', svg('refresh')));
			var runLbl = txt('span', 'up-run-l', 'Updating in the background');
			acts.appendChild(runLbl);
		}
		sec.appendChild(hero);

		var facts = el('div', 'up-facts');
		function fact(k, v, extra) {
			var d = el('div', 'up-fact');
			d.appendChild(txt('em', null, k));
			var b = txt('b', extra ? 'up-mono' : null, v);
			d.appendChild(b);
			facts.appendChild(d);
			return d;
		}
		var inst = data.installed || data.detected || '—';
		fact('Installed', inst, true);
		fact('Latest in repository', data.latest ? data.latest : (never ? 'Not checked yet' : '—'), true);
		var last = fact('Last checked', ago(data.checked_at));
		if (Number(data.checked_at) > 0) {
			last.appendChild(txt('small', null, new Date(data.checked_at * 1000).toLocaleString()));
		}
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

		if (autoSw && saveAuto && !running) {
			autoSw.addEventListener('change', function () {
				saveAuto.value = '1';
				form.setAttribute('data-kloxo-busy', 'Saving…');
				try {
					if (form.requestSubmit) { form.requestSubmit(); } else { form.submit(); }
				} catch (e) { form.submit(); }
			});
		}

		/* ---------- mount: hide the old stacked fields, keep the real form ---------- */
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
		win.AtlasUpdate.ready = true;
	}

	function run() {
		if (!doc.body || !doc.body.classList.contains('atlas')) { return; }
		try { build(); } catch (e) { doc.documentElement.setAttribute('data-at-error-up', String(e && e.message)); }
	}
	if (doc.readyState === 'loading') { doc.addEventListener('DOMContentLoaded', function () { win.setTimeout(run, 0); }); }
	else { win.setTimeout(run, 0); }
})();
