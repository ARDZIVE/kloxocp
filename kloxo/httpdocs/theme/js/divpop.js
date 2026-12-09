/******************************************
* Popup Box- By Jim Silver @ jimsilver47@yahoo.com
* Visit http://www.dynamicdrive.com/ for full source code
* This notice must stay intact for use
******************************************/

var kloxoDrag = { el: null, dx: 0, dy: 0 };

function kloxoPopupDrag(e, id) {
	if (!e) {
		return;
	}
	if (e.preventDefault) {
		e.preventDefault();
	}
	var el = document.getElementById(id || 'showimage');
	if (!el) {
		return;
	}
	var r = el.getBoundingClientRect();
	el.style.left = r.left + 'px';
	el.style.top = r.top + 'px';
	el.style.right = 'auto';
	el.style.margin = '0';
	el.style.transform = 'none';
	kloxoDrag.el = el;
	kloxoDrag.dx = e.clientX - r.left;
	kloxoDrag.dy = e.clientY - r.top;
	document.onmousemove = function (ev) {
		if (!kloxoDrag.el || !ev) {
			return false;
		}
		kloxoDrag.el.style.left = (ev.clientX - kloxoDrag.dx) + 'px';
		kloxoDrag.el.style.top = (ev.clientY - kloxoDrag.dy) + 'px';
		return false;
	};
}

function password_initializedrag(e) {
	kloxoPopupDrag(e, 'showimage');
}

document.onmouseup = function () {
	kloxoDrag.el = null;
	document.onmousemove = null;
};

function password_hidebox(nameid) {
	if (typeof kloxoHidePopup === 'function') {
		kloxoHidePopup(nameid);
		return;
	}
	var crossobj = document.getElementById(nameid);
	if (!crossobj) {
		return;
	}
	crossobj.style.visibility = 'hidden';
	crossobj.style.display = 'none';
}

// Rough strength of a generated password: bits = length * log2(pool size).
function kloxoPasswordStrength(pw) {
	var pool = 0;
	if (/[a-z]/.test(pw)) { pool += 26; }
	if (/[A-Z]/.test(pw)) { pool += 26; }
	if (/[0-9]/.test(pw)) { pool += 10; }
	if (/[^A-Za-z0-9]/.test(pw)) { pool += 32; }
	var bits = Math.round(pw.length * Math.log(pool || 1) / Math.LN2);
	var level = bits < 40 ? 1 : (bits < 60 ? 2 : (bits < 80 ? 3 : 4));
	return { bits: bits, level: level, label: ['', 'Weak', 'Fair', 'Good', 'Strong'][level] };
}

function kloxoCopyText(text, done) {
	function fallback() {
		var ta = document.createElement('textarea');
		ta.value = text;
		ta.setAttribute('readonly', '');
		ta.style.cssText = 'position:fixed;top:-1000px;opacity:0';
		document.body.appendChild(ta);
		ta.select();
		var ok = false;
		try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
		document.body.removeChild(ta);
		done(ok);
	}
	if (navigator.clipboard && navigator.clipboard.writeText && window.isSecureContext) {
		navigator.clipboard.writeText(text).then(function () { done(true); }, fallback);
	} else {
		fallback();
	}
}

function kloxoPwEl(tag, cls, text) {
	var e = document.createElement(tag);
	if (cls) { e.className = cls; }
	if (text !== undefined) { e.textContent = text; }
	return e;
}

function password_showbox(fulltext) {
	var box = document.getElementById('showimage');
	var container = document.getElementById('password_container');
	if (container) {
		var pw = String(fulltext);
		var st = kloxoPasswordStrength(pw);
		var i;
		container.textContent = '';

		var root = kloxoPwEl('div', 'kpw');
		root.appendChild(kloxoPwEl('div', 'kpw-label', 'New password'));

		var show = kloxoPwEl('div', 'kpw-pass');
		show.setAttribute('role', 'button');
		show.tabIndex = 0;
		show.title = 'Click to copy';
		show.setAttribute('aria-label', 'Generated password ' + pw + '. Click to copy.');
		for (i = 0; i < pw.length; i++) {
			var ch = pw.charAt(i);
			var kind = /[0-9]/.test(ch) ? 'kpw-d' : (/[A-Z]/.test(ch) ? 'kpw-u' : (/[a-z]/.test(ch) ? 'kpw-l' : 'kpw-s'));
			show.appendChild(kloxoPwEl('span', kind, ch));
		}
		root.appendChild(show);

		var meter = kloxoPwEl('div', 'kpw-meter kpw-lv' + st.level);
		meter.setAttribute('role', 'img');
		meter.setAttribute('aria-label', st.label + ' password');
		for (i = 1; i <= 4; i++) {
			meter.appendChild(kloxoPwEl('i', i <= st.level ? 'on' : ''));
		}
		root.appendChild(meter);

		var meta = kloxoPwEl('div', 'kpw-meta');
		meta.appendChild(kloxoPwEl('b', '', st.label));
		meta.appendChild(document.createTextNode(' \u00b7 ' + pw.length + ' characters \u00b7 about ' + st.bits + '-bit'));
		root.appendChild(meta);

		var actions = kloxoPwEl('div', 'kpw-actions');
		var copy = kloxoPwEl('button', 'kpw-btn kpw-copy', 'Copy');
		copy.type = 'button';
		var regen = kloxoPwEl('button', 'kpw-btn kpw-regen', 'Regenerate');
		regen.type = 'button';
		actions.appendChild(copy);
		actions.appendChild(regen);
		root.appendChild(actions);

		root.appendChild(kloxoPwEl('div', 'kpw-note', 'Filled into Password and Confirm Password. Copy it before you save.'));
		container.appendChild(root);

		var timer = null;
		var doCopy = function () {
			kloxoCopyText(pw, function (ok) {
				copy.textContent = ok ? 'Copied' : 'Press Ctrl+C';
				copy.className = 'kpw-btn kpw-copy' + (ok ? ' kpw-done' : '');
				if (!ok) {
					var r = document.createRange();
					r.selectNodeContents(show);
					var sel = window.getSelection();
					sel.removeAllRanges();
					sel.addRange(r);
				}
				clearTimeout(timer);
				timer = setTimeout(function () {
					copy.textContent = 'Copy';
					copy.className = 'kpw-btn kpw-copy';
				}, 1800);
			});
		};
		copy.onclick = doCopy;
		show.onclick = doCopy;
		show.onkeydown = function (ev) {
			var k = ev && (ev.key || ev.keyCode);
			if (k === 'Enter' || k === ' ' || k === 13 || k === 32) {
				if (ev.preventDefault) { ev.preventDefault(); }
				doCopy();
			}
		};
		regen.onclick = function () {
			var g = window.kloxoGenPass;
			if (g && typeof generatePass === 'function') {
				generatePass(g.form, g.variable);
			}
		};
	}
	if (typeof kloxoShowPopup === 'function') {
		kloxoShowPopup('showimage');
		return;
	}
	if (box) {
		box.style.visibility = 'visible';
		box.style.display = 'block';
	}
}
