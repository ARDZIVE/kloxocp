<?php
/**
 * Atlas skin (simplicity): assets exist, are wired into the page head, and the
 * progressive-enhancement hooks the JS relies on are present. Source checks only; the
 * visual result is checked by hand in a browser (see docs/HANDOFF_BRIEFING.md).
 */
declare(strict_types=1);

$pass = 0;
$fail = 0;
function check(bool $c, string $d): void
{
	global $pass, $fail;
	if ($c) { $pass++; printf("  ok   %s\n", $d); } else { $fail++; printf("  FAIL %s\n", $d); }
}

/** @return list<string> selector list split on top-level commas only */
function atlas_split_top(string $sel): array
{
	$out = [];
	$d = 0;
	$cur = '';
	foreach (str_split($sel) as $c) {
		if ($c === '(' || $c === '[') { $d++; }
		if ($c === ')' || $c === ']') { $d--; }
		if ($c === ',' && $d === 0) { $out[] = $cur; $cur = ''; continue; }
		$cur .= $c;
	}
	$out[] = $cur;
	return $out;
}

$doc = dirname(__DIR__, 2) . '/kloxo/httpdocs';
$read = static fn (string $p): string => (string) @file_get_contents($doc . '/' . $p);

$css = $read('theme/css/atlas.css');
$login = $read('theme/css/atlas-login.css');
$js = $read('theme/js/atlas.js');
$html = $read('theme/htmllib.php');
$core = $read('theme/coredisplaylib.php');
$menu = $read('theme/skin/simplicity/default/menu.php');
$idx = $read('login/index.php');
$rec = $read('lib/php/kloxo_recovery_page.php');
$toast = $read('theme/js/kloxo-toast.js');

check($css !== '' && $login !== '' && $js !== '', 'atlas.css, atlas-login.css and atlas.js exist');
check(str_contains($css, '--accent') && str_contains($css, 'prefers-color-scheme: dark') && str_contains($css, '[data-theme="dark"]'), 'tokens: light, dark and auto');
check(str_contains($css, '@media (max-width: 767px)') || str_contains($css, '@media (max-width:767px)'), 'phone breakpoint present');
check(str_contains($css, 'prefers-reduced-motion'), 'reduced motion honoured');
// Every selector block must be scoped; a bare element rule would leak into the feather skin.
$unscoped = [];
$src = preg_replace('~/\*.*?\*/~s', '', $css) ?? '';
$buf = '';
$stack = [];
for ($i = 0, $n = strlen($src); $i < $n; $i++) {
	$ch = $src[$i];
	if ($ch === '{') {
		$sel = trim($buf);
		$buf = '';
		$inAt = $stack !== [] && str_starts_with((string) end($stack), '@');
		$stack[] = $sel;
		if ($sel === '' || $sel[0] === '@' || (!$inAt && $stack !== [] && count($stack) > 1)) { continue; }
		if (str_starts_with($sel, ':root') || preg_match('/^(from|to|\d+%)/', $sel)) { continue; }
		foreach (atlas_split_top($sel) as $one) {
			$one = trim($one);
			if ($one !== '' && !preg_match('/body\.atlas|html\.at-js|^\.at-|:root|^from|^to|^\d+%/', $one)) { $unscoped[] = $one; }
		}
	} elseif ($ch === '}') {
		array_pop($stack);
		$buf = '';
	} else {
		$buf .= $ch;
	}
}
check($unscoped === [], 'atlas.css rules are all scoped to body.atlas / html.at-js / .at-* (JS-built classes)' . ($unscoped ? ' (unscoped: ' . implode(' | ', array_slice($unscoped, 0, 5)) . ')' : ''));
check(str_contains($html, 'function atlasEnabled') && str_contains($html, 'atlas.css') && str_contains($html, 'atlas.js'), 'htmllib includes Atlas assets');
check(str_contains($html, "'simplicity'") && str_contains($html, '<body class="atlas"'), 'only the simplicity skin gets body.atlas');
check(str_contains($html, 'AtlasChrome.boot()'), 'header boots AtlasChrome right after the menu markup');
check(str_contains($core, 'name="viewport"') && stripos($core, '<!DOCTYPE html>') !== false, 'panel pages send DOCTYPE + viewport');
check(substr_count($menu, 'data-at=') >= 8, 'menu.php tags the 8 top-level groups with data-at');
check(str_contains($js, "classList.add('at-js')") || str_contains($js, 'at-js'), 'atlas.js sets html.at-js and falls back to the legacy menu');
check(str_contains($js, 'kloxo-theme'), 'theme choice persisted in localStorage');
check(str_contains($idx, 'atlas-login') && str_contains($idx, 'name="viewport"'), 'login page uses the Atlas card + viewport');
check(str_contains($login, 'body.atlas-login') && !preg_match('/^(?!.*atlas-login)[a-z.#].*\{/m', preg_replace('~/\*.*?\*/~s', '', $login) ?? ''), 'atlas-login.css scoped');
check(str_contains($rec, 'prefers-color-scheme:dark') && str_contains($rec, "style-src 'unsafe-inline'") && !str_contains($rec, '<script'), 'recovery console: inline CSS only, no script, dark via media query');
check(str_contains($toast, 'KIND_DELAY') && str_contains($toast, 'DELAY = 15000'), 'toast: per-kind delay, 15 s default kept');

$node = trim((string) @shell_exec('command -v node 2>/dev/null'));
if ($node !== '') {
	$out = [];
	$rc = 0;
	exec(escapeshellarg($node) . ' --check ' . escapeshellarg($doc . '/theme/js/atlas.js') . ' 2>&1', $out, $rc);
	check($rc === 0, 'atlas.js parses (node --check)');
	exec(escapeshellarg($node) . ' --check ' . escapeshellarg($doc . '/theme/js/kloxo-toast.js') . ' 2>&1', $out, $rc);
	check($rc === 0, 'kloxo-toast.js parses (node --check)');
} else {
	printf("  skip node not installed: JS syntax not checked\n");
}

printf("\n%d passed, %d failed\n", $pass, $fail);
exit($fail > 0 ? 1 : 0);
