<?php
declare(strict_types=1);

/**
 * Limit form (Resource Plan / client limits) as an Atlas plan builder: source checks only.
 * The browser behaviour was checked separately in headless Chrome against a sandbox panel.
 */

$root = dirname(__DIR__, 2) . '/kloxo/httpdocs/';
$fail = 0;
$ok = 0;

function check(bool $cond, string $msg): void
{
	global $fail, $ok;
	if ($cond) {
		echo "  ok   $msg\n";
		$ok++;
	} else {
		echo "  FAIL $msg\n";
		$fail++;
	}
}

$js = (string) file_get_contents($root . 'theme/js/atlas-limits.js');
$css = (string) file_get_contents($root . 'theme/css/atlas-limits.css');
$html = (string) file_get_contents($root . 'theme/htmllib.php');
$busy = (string) file_get_contents($root . 'theme/js/kloxo-busy.js');
$desc = (string) file_get_contents($root . 'lang/en-us/desclib.php');

echo "== assets\n";
check(str_contains($html, 'atlas-limits.css') && str_contains($html, 'atlas-limits.js'), 'assets are loaded in the Atlas block');
$node = trim((string) @shell_exec('command -v node 2>/dev/null'));
if ($node !== '') {
	exec(escapeshellarg($node) . ' --check ' . escapeshellarg($root . 'theme/js/atlas-limits.js') . ' 2>&1', $out, $rc);
	check($rc === 0, 'atlas-limits.js passes node --check');
}
check(!preg_match('/\beval\s*\(|new Function|document\.write/', $js), 'no eval / Function / document.write');
check(str_contains($js, 'data-at-error-lm') && str_contains($js, "classList.contains('atlas')"), 'Atlas-only, failures are recorded on <html>');

echo "== real inputs are moved, not copied\n";
check(!str_contains($js, 'cloneNode'), 'no cloned form fields');
check(str_contains($js, 'card.appendChild(q.u)') && str_contains($js, 'wrap.appendChild(q.t)') && str_contains($js, 'card.appendChild(f.c)'), 'Unlimited box, text box and switch are appended into the cards');
check(str_contains($js, "q.u.removeAttribute('onclick')"), 'the legacy inline handler is dropped from the moved check box');
check(str_contains($js, "submit.classList.add('lm-submit')") && str_contains($js, 'saveBar.appendChild(submit)'), 'the real submit button is the Update button');
check(str_contains($js, "addEventListener('submit'") && str_contains($js, 'stopImmediatePropagation'), 'an invalid limited value blocks the submit');
check(str_contains($js, 'd.querySelectorAll(\'input[name$="_aaa_unlimited"], input[name$="_aaa_checked"]\').length === 1'), 'a row is a div with exactly one quota or switch');
check(str_contains($js, 'leftover'), 'rows that are not recognised stay visible');

echo "== text reaches the page as text\n";
check(preg_match_all('/\.innerHTML\s*=/', $js) === 1 && str_contains($js, 'if (html != null) { n.innerHTML = html; }'), 'a single innerHTML assignment, in the static-markup helper');
check(str_contains($js, "txt('b', null, q.label)") && str_contains($js, "txt('b', null, f.label)"), 'labels come through textContent');

echo "== CSS\n";
check(preg_match('/^(?!body\.atlas|html body\.atlas|@|\}|\s|\/|:root|\*)/m', $css) !== 1, 'rules are scoped to body.atlas');
check(str_contains($css, 'prefers-reduced-motion') && str_contains($css, '@media (max-width: 760px)'), 'reduced motion and phone layout');
check(str_contains($css, 'position: sticky'), 'sticky save bar');

echo "== legacy form fixes\n";
check(str_contains($html, '$cbValJs = htmlspecialchars($cbValJs') && str_contains($html, '$textValJs = htmlspecialchars($textValJs'), 'checkbox-with-text onclick: json values are attribute-escaped (the raw quotes cut the handler off)');
check(str_contains($html, "checkBoxTextToggle('<?= \$formJs ?>'"), 'the handler call itself is unchanged (JJJ2)');
check(str_contains($busy, 'if (ev.defaultPrevented)') && str_contains($busy, 'clearBusyNow();'), 'busy modal is cleared when a later handler cancels the submit');
check(!str_contains($desc, 'ChildrenNumber Of FastCGI') && str_contains($desc, 'PHPfcgi:Number Of FastCGI Children (Unlimited=4)'), 'FastCGI label is not doubled');
check(!str_contains($js, 'mailinglist_num:') && !str_contains($js, 'php_flag:') && !str_contains($js, 'cgi_flag:'), 'leftover mailing-list, PHP and CGI fields are not in the plan builder metadata');

echo "\n$ok passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
