/*
 * "Test Connection" button on every FTP form (Backup FTP Configuration, Self Backup Configure,
 * File Manager Upload (ftp), Restore From FTP). The page stays put: the form values are POSTed to
 * /theme/lbin/ftp-test.php and the answer (success / warning / error, the type of error, the
 * steps that ran) is shown under the button. Result text is set with textContent only.
 *
 * Forms are found by their field names (…ftp_server / …download_ftp_f, …rm_username,
 * …rm_password, …rm_directory). Forms that show the saved server as plain text (Restore From
 * FTP, Upload (ftp) under Backup / Restore) test the saved Backup FTP Configuration.
 */
(function (win, doc) {
	'use strict';

	if (win.KloxoFtpTest) {
		return;
	}

	var URL = '/theme/lbin/ftp-test.php';
	var CSS = '' +
		'.kloxo-ftptest-btn{margin-left:8px;padding:6px 14px;border-radius:8px;border:1px solid var(--btn-primary,#5b5f97);' +
		'background:var(--surface,#fff);color:var(--btn-primary,#5b5f97);font:inherit;font-size:13px;font-weight:600;cursor:pointer}' +
		'.kloxo-ftptest-btn:hover:not([disabled]){background:var(--btn-primary-tint,#ecedf5)}' +
		'.kloxo-ftptest-btn[disabled]{opacity:.6;cursor:progress}' +
		'.kloxo-ftptest-opt{margin-left:12px;font-size:13px;color:var(--muted,#5b6578);white-space:nowrap}' +
		'.kloxo-ftptest-opt input{vertical-align:middle;margin:0 4px 0 0}' +
		'.kloxo-ftptest-box{margin:12px 0 4px;padding:12px 14px;border-radius:10px;border:1px solid var(--line,#d9dfe9);' +
		'border-left:4px solid var(--info,#3a4bff);background:var(--surface-2,#f4f6fa);color:var(--ink,#0d1626);font-size:13px;line-height:1.5;' +
		'text-align:left;max-width:640px}' +
		'.kloxo-ftptest-box.is-success{border-left-color:var(--ok,#17b26a)}' +
		'.kloxo-ftptest-box.is-warning{border-left-color:var(--warn,#f5a524)}' +
		'.kloxo-ftptest-box.is-error{border-left-color:var(--bad,#f04438)}' +
		'.kloxo-ftptest-title{font-weight:700;font-size:14px;margin-bottom:4px}' +
		'.kloxo-ftptest-box.is-success .kloxo-ftptest-title{color:var(--ok,#17b26a)}' +
		'.kloxo-ftptest-box.is-warning .kloxo-ftptest-title{color:var(--warn,#b7791f)}' +
		'.kloxo-ftptest-box.is-error .kloxo-ftptest-title{color:var(--bad,#f04438)}' +
		'.kloxo-ftptest-type{display:inline-block;margin-left:8px;padding:1px 8px;border-radius:999px;font:600 11px/18px ui-monospace,Menlo,Consolas,monospace;' +
		'background:var(--surface,#fff);border:1px solid var(--line,#d9dfe9);color:var(--muted,#5b6578);vertical-align:middle}' +
		'.kloxo-ftptest-steps{margin:8px 0 0;padding:0;list-style:none}' +
		'.kloxo-ftptest-steps li{padding:1px 0;color:var(--muted,#5b6578)}' +
		'.kloxo-ftptest-steps li b{display:inline-block;width:16px;font-weight:700}' +
		'.kloxo-ftptest-steps li.ok b{color:var(--ok,#17b26a)}' +
		'.kloxo-ftptest-steps li.bad b{color:var(--bad,#f04438)}' +
		'.kloxo-ftptest-notes{margin:8px 0 0;padding-left:18px;color:var(--muted,#5b6578)}';

	var TYPE_LABEL = {
		ok: 'success',
		ok_directory_missing: 'directory missing',
		invalid_input: 'invalid input',
		invalid_server: 'invalid server address',
		ftp_extension_missing: 'PHP ftp missing',
		rate_limited: 'too many tests',
		not_configured: 'not configured',
		forbidden: 'not allowed',
		dns: 'name not found',
		blocked_host: 'address not allowed',
		connect_refused: 'connection refused',
		connect_timeout: 'timed out',
		network_unreachable: 'network unreachable',
		connect_failed: 'not an FTP server',
		tls_failed: 'TLS failed',
		tls_required: 'TLS required',
		login_failed: 'login failed',
		server_busy: 'server busy',
		directory_denied: 'directory denied',
		listing_failed: 'listing failed',
		write_denied: 'write denied',
		network_error: 'panel unreachable'
	};

	function addStyle() {
		var s;
		if (doc.getElementById('kloxo-ftptest-style')) {
			return;
		}
		s = doc.createElement('style');
		s.id = 'kloxo-ftptest-style';
		s.textContent = CSS;
		(doc.head || doc.documentElement).appendChild(s);
	}

	function field(form, re) {
		var els = form.elements;
		var i;
		for (i = 0; i < els.length; i++) {
			if (els[i].name && re.test(els[i].name) && els[i].type !== 'submit') {
				return els[i];
			}
		}
		return null;
	}

	function hiddenValue(form, name) {
		var el = form.querySelector('input[name="' + name + '"]');
		return el ? String(el.value || '') : '';
	}

	function el(tag, cls, text) {
		var e = doc.createElement(tag);
		if (cls) {
			e.className = cls;
		}
		if (text !== undefined) {
			e.textContent = text;
		}
		return e;
	}

	function render(box, r) {
		var level = r && (r.level === 'success' || r.level === 'warning') ? r.level : 'error';
		var title;
		var ul;
		var i;
		var st;
		var li;
		box.className = 'kloxo-ftptest-box is-' + level;
		box.textContent = '';
		title = el('div', 'kloxo-ftptest-title', (level === 'success' ? '\u2713 ' : level === 'warning' ? '! ' : '\u2717 ') + String(r.title || (level === 'success' ? 'Connection OK' : 'Connection test failed')));
		if (r.type) {
			title.appendChild(el('span', 'kloxo-ftptest-type', String(TYPE_LABEL[r.type] || r.type)));
		}
		box.appendChild(title);
		box.appendChild(el('div', '', String(r.message || '')));
		if (r.steps && r.steps.length) {
			ul = el('ul', 'kloxo-ftptest-steps');
			for (i = 0; i < r.steps.length; i++) {
				st = r.steps[i];
				li = el('li', st.ok ? 'ok' : 'bad');
				li.appendChild(el('b', '', st.ok ? '\u2713' : '\u2717'));
				li.appendChild(doc.createTextNode(String(st.step) + (st.detail ? ': ' + String(st.detail) : '')));
				ul.appendChild(li);
			}
			box.appendChild(ul);
		}
		if (r.notes && r.notes.length) {
			ul = el('ul', 'kloxo-ftptest-notes');
			for (i = 0; i < r.notes.length; i++) {
				ul.appendChild(el('li', '', String(r.notes[i])));
			}
			box.appendChild(ul);
		}
		box.hidden = false;
	}

	function wire(form) {
		var server = field(form, /(^|[_-])(ftp_server|download_ftp_f)$/);
		var user = field(form, /(rm_username|download_username_f)$/);
		var pass = field(form, /(rm_password|download_password_f)$/);
		var dir = field(form, /rm_directory$/);
		var sub = hiddenValue(form, 'frm_subaction');
		var source = '';
		var submit;
		var btn;
		var box;
		var optLabel = null;
		var optBox = null;

		if (form.getAttribute('data-kloxo-ftptest') === '1') {
			return;
		}
		if (server && /selfbackupparam_b/.test(server.name)) {
			source = 'selfbackup';
		}
		if (!server && (sub === 'restore_from_ftp' || sub === 'backupftpupload')) {
			// the saved server is only shown as text: test the saved Backup FTP Configuration
			source = 'lxbackup';
		}
		if (!server && !source) {
			return;
		}
		submit = form.querySelector('input[type="submit"], button[type="submit"]');
		if (!submit) {
			return;
		}
		form.setAttribute('data-kloxo-ftptest', '1');

		btn = el('button', 'kloxo-ftptest-btn', 'Test Connection');
		btn.type = 'button';
		btn.setAttribute('data-kloxo-nobusy', '1');
		btn.title = 'Check the FTP server, login and directory without saving';

		// Write test only where files are uploaded to the server (Backup FTP / Self Backup).
		if (dir) {
			optLabel = el('label', 'kloxo-ftptest-opt');
			optBox = doc.createElement('input');
			optBox.type = 'checkbox';
			optBox.checked = true;
			optLabel.appendChild(optBox);
			optLabel.appendChild(doc.createTextNode('Also test writing a file'));
		}

		box = el('div', 'kloxo-ftptest-box');
		box.hidden = true;
		box.setAttribute('role', 'status');
		box.setAttribute('aria-live', 'polite');

		submit.parentNode.insertBefore(btn, submit.nextSibling);
		if (optLabel) {
			btn.parentNode.insertBefore(optLabel, btn.nextSibling);
		}
		(optLabel || btn).parentNode.insertBefore(box, (optLabel || btn).nextSibling);

		btn.addEventListener('click', function () {
			var body = new win.URLSearchParams();
			if (btn.disabled) {
				return;
			}
			body.append('frm_token', String(win.kloxoCsrfToken || ''));
			body.append('source', source);
			body.append('server', server ? server.value.trim() : '');
			body.append('username', user ? user.value : '');
			body.append('password', pass ? pass.value : '');
			body.append('directory', dir ? dir.value : '');
			body.append('write', optBox && optBox.checked ? '1' : '0');
			btn.disabled = true;
			btn.textContent = 'Testing\u2026';
			box.className = 'kloxo-ftptest-box';
			box.textContent = 'Connecting to the FTP server\u2026';
			box.hidden = false;
			win.fetch(URL, {
				method: 'POST',
				credentials: 'same-origin',
				cache: 'no-store',
				headers: {'Content-Type': 'application/x-www-form-urlencoded'},
				body: body.toString()
			}).then(function (resp) {
				return resp.text().then(function (t) {
					var j = null;
					try {
						j = JSON.parse(t);
					} catch (e) {
						j = null;
					}
					if (!j || typeof j !== 'object') {
						j = {
							ok: false, level: 'error', type: 'network_error', title: 'No answer from the panel',
							message: 'The panel did not return a test result (HTTP ' + resp.status + '). Reload the page and try again.'
						};
					}
					return j;
				});
			}).catch(function () {
				return {
					ok: false, level: 'error', type: 'network_error', title: 'Panel unreachable',
					message: 'The browser could not reach the panel to run the test. Check your own connection and try again.'
				};
			}).then(function (j) {
				render(box, j);
				btn.disabled = false;
				btn.textContent = 'Test Connection';
			});
		});
	}

	function init() {
		var forms = doc.forms;
		var i;
		addStyle();
		for (i = 0; i < forms.length; i++) {
			try {
				wire(forms[i]);
			} catch (e) {
				if (win.console) {
					win.console.error('kloxo-ftptest', e);
				}
			}
		}
	}

	win.KloxoFtpTest = {init: init};

	if (doc.readyState === 'loading') {
		doc.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
}(window, document));
