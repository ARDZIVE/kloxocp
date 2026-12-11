/*
 * Password rules checklist + strength bar for the forms whose server side calls validate_password()
 * (Add Client, Add FTP User, Add Database). The rules are checked while the user types; the form's
 * submit buttons stay disabled until every rule is met and both password fields match.
 * The server repeats the same checks (lib/html/lib.php validate_password): this is only feedback.
 *
 * Rules: 8 to 64 characters, only letters, digits and ! @ # $ % & * ? _ - . , at least one letter
 * and one digit, both fields equal. Strength (bar) also rewards 12+ characters, upper + lower case
 * and a symbol.
 */
(function (win, doc) {
	'use strict';

	if (win.KloxoPwRules) {
		return;
	}

	var FIELD = /^frm_(client|ftpuser|mysqldb)_c_(password|dbpassword)$/;
	var ALLOWED = /^[a-zA-Z0-9!@#$%&*?_.\-]*$/;

	function injectStyle() {
		if (doc.getElementById('kloxo-pwrules-style')) { return; }
		var st = doc.createElement('style');
		st.id = 'kloxo-pwrules-style';
		st.textContent =
			'.kloxo-pw{box-sizing:border-box;margin:14px 14px 16px;padding:14px 16px;border:1px solid var(--line,#dde2ec);border-radius:12px;background:var(--surface-2,#f6f8fc);color:var(--ink,#1a2233);font-size:13px;line-height:1.45;text-align:left}' +
			'.kloxo-pw-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:0 0 8px;font-weight:600}' +
			'.kloxo-pw-label{font-weight:600;font-size:12.5px;color:var(--muted,#667085)}' +
			'.kloxo-pw-bar{height:8px;border-radius:99px;background:var(--line,#dde2ec);overflow:hidden}' +
			'.kloxo-pw-fill{height:100%;width:0;border-radius:99px;background:var(--bad,#f04438);transition:width .25s ease,background-color .25s ease}' +
			'.kloxo-pw ul{list-style:none;margin:12px 0 0;padding:0;display:grid;gap:6px}' +
			'.kloxo-pw li{display:flex;align-items:flex-start;gap:9px;color:var(--muted,#667085);transition:color .15s}' +
			'.kloxo-pw li::before{content:"";flex:none;width:16px;height:16px;margin-top:1px;box-sizing:border-box;border-radius:50%;border:2px solid var(--idle,#9aa5ba);background:transparent;transition:all .15s}' +
			'.kloxo-pw li.ok{color:var(--ink,#1a2233)}' +
			'.kloxo-pw li.ok::before{border-color:var(--ok,#17b26a);background:var(--ok,#17b26a) url("data:image/svg+xml;utf8,<svg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'0 0 16 16\'><path d=\'M4 8.4l2.6 2.6L12 5.6\' fill=\'none\' stroke=\'white\' stroke-width=\'2\' stroke-linecap=\'round\' stroke-linejoin=\'round\'/></svg>") center/100% no-repeat}' +
			'.kloxo-pw li.bad{color:var(--bad,#f04438)}' +
			'.kloxo-pw li.bad::before{border-color:var(--bad,#f04438)}' +
			'.kloxo-pw li code{padding:0 4px;border-radius:4px;background:var(--line,#dde2ec);font-size:12px;color:inherit}' +
			'html body .kloxo-pw-relrow{position:relative!important}' +
						'html body button.kloxo-pw-eye[type=button]{border-width:0!important;border-style:none!important;} html body.atlas form button.kloxo-pw-eye[type=button]{border-width:0!important;border-style:none!important;} html body button.kloxo-pw-eye{position:absolute;z-index:2;box-sizing:border-box;width:30px!important;height:30px!important;min-width:0!important;min-height:0!important;padding:0!important;margin:0!important;display:inline-flex!important;align-items:center;justify-content:center;border:0!important;border-radius:7px!important;background:transparent!important;color:var(--muted,#667085)!important;cursor:pointer;box-shadow:none!important;font-size:0!important}' +
			'html body button.kloxo-pw-eye:hover{color:var(--ink,#1a2233)!important;background:var(--line,#dde2ec)!important}' +
			'html body button.kloxo-pw-eye:focus-visible{outline:2px solid var(--btn-primary,#5b5fa8);outline-offset:1px}' +
			'html body button.kloxo-pw-eye svg{flex:none;width:18px!important;height:18px!important;display:block;pointer-events:none}' +
			'html body button.kloxo-pw-eye[aria-pressed=true]{color:var(--btn-primary,#5b5fa8)!important}' +
			'input.kloxo-pw-hasEye{padding-right:38px!important}' +
			'form input[type=submit][data-kloxo-pwlock][disabled],form button[data-kloxo-pwlock][disabled]{opacity:.45;cursor:not-allowed}';
		(doc.head || doc.documentElement).appendChild(st);
	}

	function evaluate(pw, confirm) {
		var hasLetter = /[A-Za-z]/.test(pw);
		var hasDigit = /[0-9]/.test(pw);
		var r = {
			len: pw.length >= 8 && pw.length <= 64,
			chars: pw.length > 0 && ALLOWED.test(pw),
			mix: hasLetter && hasDigit,
			match: pw.length > 0 && pw === confirm
		};
		var score = 0;
		if (pw.length >= 8) { score++; }
		if (pw.length >= 12) { score++; }
		if (/[a-z]/.test(pw) && /[A-Z]/.test(pw)) { score++; }
		if (hasDigit) { score++; }
		if (/[!@#$%&*?_.\-]/.test(pw)) { score++; }
		r.score = score;
		r.valid = r.len && r.chars && r.mix && r.match;
		r.required = r.len && r.chars && r.mix;
		return r;
	}

	var EYE = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-6.5 10-6.5S22 12 22 12s-3.6 6.5-10 6.5S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>';
	var EYE_OFF = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3l18 18"/><path d="M10.6 6.2A9.8 9.8 0 0112 6c6.4 0 10 6 10 6a17 17 0 01-3.2 3.9M6.5 7.6C3.9 9.3 2 12 2 12s3.6 6 10 6c1.6 0 3-.4 4.3-1"/><path d="M9.9 9.9a3 3 0 004.2 4.2"/></svg>';

	/* Eye button inside the right edge of a password input (the input keeps its place and style). */
	function addEye(input) {
		if (input.getAttribute('data-kloxo-eye') === '1' || !input.parentNode) { return null; }
		input.setAttribute('data-kloxo-eye', '1');
		var row = input.parentNode;
		// A class, not row.style: touching .style rewrites the style attribute, and the Atlas rules that match
		// the legacy row markup ([style*="padding:10px"]) then stop matching (light row in dark mode).
		row.classList.add('kloxo-pw-relrow');
		input.classList.add('kloxo-pw-hasEye');
		var btn = doc.createElement('button');
		btn.type = 'button';
		btn.className = 'kloxo-pw-eye';
		btn.setAttribute('aria-pressed', 'false');
		btn.setAttribute('aria-label', 'Show password');
		btn.title = 'Show password';
		btn.innerHTML = EYE;
		btn.addEventListener('mousedown', function (e) { e.preventDefault(); });
		btn.addEventListener('click', function (e) {
			e.preventDefault();
			var show = input.type === 'password';
			input.type = show ? 'text' : 'password';
			btn.setAttribute('aria-pressed', show ? 'true' : 'false');
			var t = show ? 'Hide password' : 'Show password';
			btn.setAttribute('aria-label', t);
			btn.title = t;
			btn.innerHTML = show ? EYE_OFF : EYE;
			input.focus();
		});
		input.parentNode.insertBefore(btn, input.nextSibling);
		function place() {
			if (!input.offsetWidth) { btn.style.display = 'none'; return; }
			btn.style.display = '';
			btn.style.left = (input.offsetLeft + input.offsetWidth - btn.offsetWidth - 4) + 'px';
			btn.style.top = (input.offsetTop + Math.round((input.offsetHeight - btn.offsetHeight) / 2)) + 'px';
		}
		place();
		return place;
	}

	function build(pwInput) {
		var form = pwInput.form;
		if (!form || form.getAttribute('data-kloxo-pw') === '1') { return; }
		var confirmInput = form.querySelector('input[name="frm_confirm_password"]');
		if (!confirmInput) { return; }
		form.setAttribute('data-kloxo-pw', '1');

		var anchorRow = confirmInput.parentNode;
		while (anchorRow && anchorRow !== form && !(anchorRow.getAttribute && anchorRow.getAttribute('align') === 'left')) {
			anchorRow = anchorRow.parentNode;
		}
		if (!anchorRow || anchorRow === form) { anchorRow = confirmInput.parentNode; }

		var box = doc.createElement('div');
		box.className = 'kloxo-pw';
		box.setAttribute('aria-live', 'polite');
		box.innerHTML =
			'<div class="kloxo-pw-head"><span>Password rules</span><span class="kloxo-pw-label">Strength: <b data-pw-label>Empty</b></span></div>' +
			'<div class="kloxo-pw-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><div class="kloxo-pw-fill"></div></div>' +
			'<ul>' +
			'<li data-pw-rule="len">8 to 64 characters</li>' +
			'<li data-pw-rule="chars">Only letters, digits and <code>! @ # $ % &amp; * ? _ - .</code></li>' +
			'<li data-pw-rule="mix">At least one letter and one digit</li>' +
			'<li data-pw-rule="match">Both password fields are identical</li>' +
			'</ul>';
		anchorRow.parentNode.insertBefore(box, anchorRow.nextSibling);

		var fill = box.querySelector('.kloxo-pw-fill');
		var bar = box.querySelector('.kloxo-pw-bar');
		var label = box.querySelector('[data-pw-label]');
		var items = {};
		Array.prototype.forEach.call(box.querySelectorAll('li'), function (li) { items[li.getAttribute('data-pw-rule')] = li; });
		var locks = form.querySelectorAll('input[type="submit"], button[type="submit"], button:not([type])');
		Array.prototype.forEach.call(locks, function (b) { b.setAttribute('data-kloxo-pwlock', '1'); });

		var places = [addEye(pwInput), addEye(confirmInput)].filter(Boolean);
		function place() { places.forEach(function (f) { f(); }); }
		win.addEventListener('resize', place);
		win.addEventListener('load', place);

		var last = null;
		function update() {
			place();
			var pw = pwInput.value, cf = confirmInput.value;
			var key = pw + '\u0000' + cf;
			if (key === last) { return; }
			last = key;
			var r = evaluate(pw, cf);
			var touched = pw.length > 0 || cf.length > 0;
			Object.keys(items).forEach(function (k) {
				items[k].className = r[k] ? 'ok' : (touched && (k !== 'match' || cf.length > 0) ? 'bad' : '');
			});
			var pct = pw.length ? Math.round(r.score / 5 * 100) : 0;
			var name = 'Empty', color = 'var(--bad,#f04438)';
			if (pw.length) {
				if (!r.required) { name = 'Too weak'; pct = Math.min(pct, 30); }
				else if (r.score <= 2) { name = 'Weak'; color = 'var(--warn,#f5a524)'; }
				else if (r.score === 3) { name = 'Fair'; color = 'var(--warn,#f5a524)'; }
				else if (r.score === 4) { name = 'Good'; color = 'var(--ok,#17b26a)'; }
				else { name = 'Strong'; color = 'var(--ok,#17b26a)'; }
			}
			fill.style.width = pct + '%';
			fill.style.background = color;
			bar.setAttribute('aria-valuenow', String(pct));
			label.textContent = name;
			Array.prototype.forEach.call(locks, function (b) {
				b.disabled = !r.valid;
				b.title = r.valid ? '' : 'Meet every password rule first';
			});
			form.__kloxoPwValid = r.valid;
		}

		['input', 'change', 'keyup', 'paste'].forEach(function (ev) {
			pwInput.addEventListener(ev, update);
			confirmInput.addEventListener(ev, update);
		});
		// Enter key / scripted submit: refuse while a rule is broken.
		form.addEventListener('submit', function (e) {
			update();
			if (!form.__kloxoPwValid) {
				e.preventDefault();
				e.stopImmediatePropagation();
				pwInput.focus();
			}
		}, true);
		// Generate Password / autofill set the values without an input event.
		win.setInterval(update, 400);
		update();
	}

	function scan() {
		Array.prototype.forEach.call(doc.querySelectorAll('input[type="password"]'), function (inp) {
			if (FIELD.test(inp.name || '')) { build(inp); }
		});
	}

	win.KloxoPwRules = { evaluate: evaluate, scan: scan };

	injectStyle();
	if (doc.readyState === 'loading') {
		doc.addEventListener('DOMContentLoaded', scan);
	} else {
		scan();
	}
})(window, document);
