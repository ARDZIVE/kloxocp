/*
 * Copy icon on the Recovery Console Address and Password fields.
 * The value is read from the field text; the password is never put in a toast.
 */
(function (win, doc) {
	'use strict';

	if (win.KloxoCopyField) {
		return;
	}

	var style = doc.createElement('style');
	style.textContent = '.kloxo-copyfield{display:flex;align-items:center;gap:8px}'
		+ '.kloxo-copyfield-text{flex:1 1 auto;min-width:0;overflow-wrap:anywhere}'
		+ '.kloxo-copyfield-btn{flex:none;display:inline-flex;align-items:center;justify-content:center;'
		+ 'width:28px;height:28px;margin:0;padding:0;border:0;background:transparent;cursor:pointer;color:inherit}';
	(doc.head || doc.documentElement).appendChild(style);

	function fieldText(btn) {
		var wrap = btn.closest ? btn.closest('.kloxo-copyfield') : null;
		var text = wrap ? wrap.querySelector('.kloxo-copyfield-text') : null;
		return text ? String(text.textContent || '').replace(/^\s+|\s+$/g, '') : '';
	}

	function fallbackCopy(s) {
		try {
			var t = doc.createElement('textarea');
			t.value = s;
			t.setAttribute('readonly', '');
			t.style.cssText = 'position:fixed;left:-999px;top:0;opacity:0';
			doc.body.appendChild(t);
			t.select();
			var ok = doc.execCommand('copy');
			doc.body.removeChild(t);
			return !!ok;
		} catch (e) {
			return false;
		}
	}

	function say(ok) {
		if (win.KloxoToast && typeof win.KloxoToast.show === 'function') {
			win.KloxoToast.show(ok ? 'Copied to the clipboard' : 'Could not copy', ok ? 'success' : 'error', 4000);
		}
	}

	function copyValue(s, done) {
		if (win.navigator && win.navigator.clipboard && win.navigator.clipboard.writeText && win.isSecureContext) {
			win.navigator.clipboard.writeText(s).then(function () { done(true); }, function () { done(fallbackCopy(s)); });
			return;
		}
		done(fallbackCopy(s));
	}

	doc.addEventListener('click', function (ev) {
		var btn = ev.target && ev.target.closest ? ev.target.closest('.kloxo-copyfield-btn') : null;
		if (!btn) {
			return;
		}
		ev.preventDefault();
		var s = fieldText(btn);
		if (s === '') {
			say(false);
			return;
		}
		copyValue(s, function (ok) {
			say(ok);
			btn.setAttribute('aria-label', ok ? 'Copied' : 'Copy to clipboard');
			win.setTimeout(function () {
				btn.setAttribute('aria-label', 'Copy to clipboard');
			}, 1500);
		});
	});

	win.KloxoCopyField = { copyValue: copyValue };
})(window, document);
