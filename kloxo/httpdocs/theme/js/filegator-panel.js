/*
 * Keep the File Manager frame on the same light or dark theme as the panel.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */
(function () {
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
})();
