/*
 * Backup / Restore live progress. Restore runs on the server after Finish;
 * this card polls the job file and shows the current step and remaining time.
 * Leaving the page does not stop the restore. Coming back shows the latest step.
 */
(function (win, doc) {
	'use strict';

	if (win.KloxoRestoreProgress) {
		return;
	}

	var timer = null;
	var account = '';
	var lastStage = '';
	var sawRunning = false;

	function onBackupPage() {
		return !!(doc.querySelector('form[name^="restore_from_file"]')
			|| doc.querySelector('form[name^="schedule_backup"]')
			|| doc.querySelector('form[name^="backup_now"]')
			|| doc.querySelector('.bk'));
	}

	function accountFromDom() {
		var found = '';
		var lxName = '';
		try {
			for (var i = 0; i < 8; i++) {
				var c = doc.querySelector('input[name="frm_o_o[' + i + '][class]"]');
				if (!c) {
					break;
				}
				var n = doc.querySelector('input[name="frm_o_o[' + i + '][nname]"]');
				var cls = String(c.value || '');
				var nname = n ? String(n.value || '') : '';
				if (cls === 'client' && nname) {
					found = nname;
				}
				if (cls === 'lxbackup' && nname) {
					lxName = nname;
				}
			}
		} catch (e) {
			return '';
		}
		if (!found && lxName.indexOf('client-') === 0) {
			found = lxName.slice(7);
		}
		if (found.indexOf('client-') === 0) {
			found = found.slice(7);
		}
		if (!found) {
			var form = doc.querySelector('form[name^="restore_from_file"]');
			var fname = form ? String(form.getAttribute('name') || '') : '';
			if (fname.indexOf('restore_from_file') === 0 && fname.length > 17) {
				found = fname.slice(17);
			}
		}
		if (!found && onBackupPage()) {
			found = 'admin';
		}
		if (found.indexOf('client-') === 0) {
			found = found.slice(7);
		}
		return found;
	}

	function etaText(sec) {
		sec = Math.max(0, parseInt(sec, 10) || 0);
		if (sec < 1) {
			return 'Estimating time remaining...';
		}
		if (sec < 60) {
			return 'About ' + sec + ' s remaining';
		}
		var m = Math.round(sec / 60);
		if (m < 60) {
			return 'About ' + m + ' min remaining';
		}
		var h = Math.floor(m / 60);
		var rm = m % 60;
		return 'About ' + h + ' h' + (rm ? (' ' + rm + ' min') : '') + ' remaining';
	}

	function placeCard(card) {
		var slot = doc.getElementById('kloxo-restore-progress-slot');
		if (slot && card.parentNode !== slot) {
			slot.appendChild(card);
			return;
		}
		if (card.parentNode) {
			return;
		}
		var host = doc.querySelector('.bk') || doc.querySelector('.div_content') || doc.body;
		if (host.firstChild) {
			host.insertBefore(card, host.firstChild);
		} else {
			host.appendChild(card);
		}
	}

	function ensureCard() {
		var card = doc.getElementById('kloxo-restore-progress');
		if (card) {
			placeCard(card);
			return card;
		}
		card = doc.createElement('section');
		card.id = 'kloxo-restore-progress';
		card.className = 'kloxo-restore-progress';
		card.hidden = true;
		card.setAttribute('aria-live', 'polite');
		card.innerHTML = '<div class="krp-head"><b class="krp-title">Restore in progress</b>'
			+ '<span class="krp-eta"></span></div>'
			+ '<p class="krp-now"></p>'
			+ '<div class="krp-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">'
			+ '<i></i></div>'
			+ '<ol class="krp-steps"></ol>'
			+ '<p class="krp-note">You can leave this page. Restore continues on the server, and this page shows the latest step when you come back.</p>';
		placeCard(card);
		return card;
	}

	function paint(st) {
		var card = ensureCard();
		var running = !!(st && st.running && st.kind === 'restore');
		var done = !!(st && !st.running && st.kind === 'restore'
			&& /^(done|failed|program_interrupted)/.test(String(st.stage || '')));
		if (!running && !done) {
			card.hidden = true;
			return;
		}
		card.hidden = false;
		card.classList.toggle('krp-done', !running && !st.interrupted && String(st.stage || '').indexOf('done') === 0);
		card.classList.toggle('krp-fail', !running && (st.interrupted || String(st.stage || '').indexOf('fail') === 0
			|| String(st.stage || '') === 'program_interrupted'));
		var title = card.querySelector('.krp-title');
		var eta = card.querySelector('.krp-eta');
		var now = card.querySelector('.krp-now');
		var bar = card.querySelector('.krp-bar');
		var fill = bar ? bar.querySelector('i') : null;
		var list = card.querySelector('.krp-steps');
		var pct = Math.max(0, Math.min(100, parseInt(st.percent, 10) || 0));
		if (title) {
			title.textContent = running ? 'Restore in progress'
				: (card.classList.contains('krp-fail') ? 'Restore stopped' : 'Restore finished');
		}
		if (eta) {
			eta.textContent = running ? etaText(st.eta) : '';
		}
		if (now) {
			var stepNo = st.step_index ? ('Step ' + st.step_index + ' of ' + (st.step_total || 8) + ': ') : '';
			now.textContent = running ? (stepNo + (st.text || 'Restoring...')) : (st.text || st.restorestage || '');
		}
		if (bar) {
			bar.setAttribute('aria-valuenow', String(pct));
		}
		if (fill) {
			fill.style.width = pct + '%';
		}
		if (list) {
			list.textContent = '';
			var steps = st.steps || [];
			for (var i = 0; i < steps.length; i++) {
				var li = doc.createElement('li');
				li.className = 'krp-' + String(steps[i].state || 'pending');
				li.textContent = String(steps[i].label || '');
				list.appendChild(li);
			}
		}
	}

	function poll() {
		if (!account || !win.fetch || !onBackupPage()) {
			return;
		}
		win.fetch('/theme/lbin/backup-status.php?account=' + encodeURIComponent(account), {
			credentials: 'same-origin',
			cache: 'no-store'
		}).then(function (res) {
			return res.json();
		}).then(function (st) {
			if (!st || !st.ok) {
				return;
			}
			if (st.running && st.kind === 'restore') {
				sawRunning = true;
				paint(st);
				return;
			}
			if (sawRunning && st.kind === 'restore') {
				paint(st);
				var stage = String(st.stage || '');
				if (stage !== lastStage && /^(done|failed|program_interrupted)/.test(stage)) {
					lastStage = stage;
					win.setTimeout(function () {
						try {
							win.location.reload();
						} catch (e) {
							// ignore
						}
					}, 1200);
				}
				return;
			}
			if (!st.running && String(st.restorestage || '') === 'doing' && st.kind === 'restore') {
				paint(st);
			}
		}).catch(function () {
			// Keep the last painted step if the status poll is briefly busy.
		});
	}

	function start() {
		if (!onBackupPage()) {
			return;
		}
		account = accountFromDom();
		if (!account) {
			return;
		}
		ensureCard();
		poll();
		if (timer === null) {
			timer = win.setInterval(poll, 2000);
		}
	}

	win.KloxoRestoreProgress = { start: start, paint: paint };

	if (doc.readyState === 'loading') {
		doc.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
	// Atlas rebuilds the Backup page after DOMContentLoaded.
	win.setTimeout(start, 400);
	win.setTimeout(start, 1200);
})(window, document);
