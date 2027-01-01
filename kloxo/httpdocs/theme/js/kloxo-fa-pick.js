/*
 * Searchable icon list for the Custom Button add and update forms.
 * Icon names come from the JSON island printed with the form. A bare name is a
 * Font Awesome solid icon. Other sets are stored as set:name. A click writes the
 * chosen name into the form field. Nothing is inserted as HTML.
 */
(function (win, doc) {
	'use strict';

	if (win.KloxoFaPick) {
		return;
	}

	var LIMIT = 120;
	var NAME = /^(?:(regular|brands|lucide|tabler|tablerfilled|bootstrap|ikonate):)?[a-z0-9]+(?:-[a-z0-9]+)*$/;

	function namesOf(root) {
		var node = root.querySelector('.kloxo-fa-pick-names');
		if (!node) { return []; }
		try {
			var parsed = JSON.parse(node.textContent || '[]');
			return Array.isArray(parsed) ? parsed : [];
		} catch (e) {
			return [];
		}
	}

	function srcOf(name) {
		var set = 'solid';
		var icon = name;
		var cut = name.indexOf(':');
		if (cut > 0) {
			set = name.slice(0, cut);
			icon = name.slice(cut + 1);
		}
		if (set === 'solid' || set === 'regular' || set === 'brands') {
			return '/theme/fontawesome/svgs/' + set + '/' + icon + '.svg';
		}
		return '/theme/icons/' + set + '/' + icon + '.svg';
	}

	function paint(preview, name) {
		preview.textContent = '';
		if (!name || !NAME.test(name)) { return; }
		var g = doc.createElement('span');
		g.className = 'kloxo-custom-fa';
		g.style.setProperty('--fa', 'url(' + srcOf(name) + ')');
		g.style.width = '28px';
		g.style.height = '28px';
		preview.appendChild(g);
	}

	function bind(root) {
		if (root.getAttribute('data-ready') === '1') { return; }
		root.setAttribute('data-ready', '1');
		var names = namesOf(root);
		var q = root.querySelector('.kloxo-fa-pick-q');
		var value = root.querySelector('.kloxo-fa-pick-value');
		var grid = root.querySelector('.kloxo-fa-pick-grid');
		var count = root.querySelector('.kloxo-fa-pick-count');
		var label = root.querySelector('.kloxo-fa-pick-label');
		var preview = root.querySelector('.kloxo-fa-pick-preview');
		var clear = root.querySelector('.kloxo-fa-pick-clear');
		if (!q || !value || !grid || !count || !label || !preview) { return; }

		function choose(name) {
			value.value = name;
			label.textContent = name || 'No icon';
			paint(preview, name);
			var buttons = grid.querySelectorAll('button');
			var i;
			for (i = 0; i < buttons.length; i++) {
				buttons[i].setAttribute('aria-selected', buttons[i].getAttribute('data-name') === name ? 'true' : 'false');
			}
		}

		function render() {
			var query = String(q.value || '').toLowerCase().replace(/\s+/g, '-');
			var hits = [];
			var i, name;
			for (i = 0; i < names.length; i++) {
				name = String(names[i] || '');
				if (!NAME.test(name)) { continue; }
				if (query === '' || name.indexOf(query) !== -1) { hits.push(name); }
			}
			var shown = hits.slice(0, LIMIT);
			grid.textContent = '';
			for (i = 0; i < shown.length; i++) {
				name = shown[i];
				var btn = doc.createElement('button');
				btn.type = 'button';
				btn.className = 'kloxo-fa-pick-item';
				btn.setAttribute('role', 'option');
				btn.setAttribute('data-name', name);
				btn.setAttribute('title', name);
				btn.setAttribute('aria-label', name);
				btn.setAttribute('aria-selected', name === value.value ? 'true' : 'false');
				var g = doc.createElement('span');
				g.className = 'kloxo-custom-fa';
				g.style.setProperty('--fa', 'url(' + srcOf(name) + ')');
				btn.appendChild(g);
				btn.addEventListener('click', function (ev) {
					var picked = ev.currentTarget.getAttribute('data-name') || '';
					choose(picked);
				});
				grid.appendChild(btn);
			}
			if (hits.length === 0) {
				count.textContent = 'No icons match that search.';
			} else if (hits.length > shown.length) {
				count.textContent = shown.length + ' of ' + hits.length + ' matching icons. Type more to narrow the list.';
			} else if (query === '') {
				count.textContent = names.length + ' icons. Type to search.';
			} else {
				count.textContent = hits.length + (hits.length === 1 ? ' icon.' : ' icons.');
			}
		}

		q.addEventListener('input', render);
		if (clear) {
			clear.addEventListener('click', function () { choose(''); });
		}
		choose(String(value.value || ''));
		render();
	}

	function boot() {
		var list = doc.querySelectorAll('[data-kloxo-fa-pick]');
		var i;
		for (i = 0; i < list.length; i++) { bind(list[i]); }
	}

	win.KloxoFaPick = { boot: boot };
	if (doc.readyState === 'loading') {
		doc.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
}(window, document));
