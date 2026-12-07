<?php
/**
 * List pages: the inline add form starts collapsed behind an Add button (source checks;
 * the click behaviour was checked in a headless browser against a sandbox panel).
 */
declare(strict_types=1);

$root = dirname(__DIR__, 2) . '/kloxo/httpdocs';
$fail = 0;
function check(bool $c, string $d): void
{
	global $fail;
	printf("  %s %s\n", $c ? 'ok  ' : 'FAIL', $d);
	if (!$c) {
		$fail++;
	}
}

$html = (string) file_get_contents($root . '/theme/htmllib.php');
$core = (string) file_get_contents($root . '/theme/coredisplaylib.php');
$css = (string) file_get_contents($root . '/theme/css/atlas.css');
$common = (string) file_get_contents($root . '/theme/css/common.css');

check(str_contains($html, 'function printCollapsedAddForm(') && str_contains($html, 'class="kloxo-addform-wrap" hidden'), 'helper renders the form wrapper with the hidden attribute');
check(str_contains($html, 'aria-expanded="false"') && str_contains($html, "w.hidden=!o"), 'Add button toggles the wrapper and aria-expanded');
check(preg_match('/function printListAddForm\(.*?printCollapsedAddForm\(/s', $html) === 1 && !str_contains($html, 'close_add_form'), 'addListForm path (printListAddForm) is collapsed too; no per-user open-by-default switch left');
check(preg_match('/createListAddForm", \$object, \$cname\)\) \{\s*\/\/[^\n]*\n\s*\$ghtml->printCollapsedAddForm\(/', $core) === 1, 'createListAddForm path in __ac_desc_list is collapsed');
check(str_contains($css, '.kloxo-addform-wrap[hidden]') && str_contains($css, 'kloxo-addtoggle-btn'), 'Atlas styles the Add button and keeps the wrapper hidden');
check(str_contains($common, '.kloxo-addform-wrap[hidden]'), 'other skins hide the wrapper too');
exit($fail === 0 ? 0 : 1);
