<?php
/**
 * The Appearance (skin chooser) page is gone from admin, client and domain menus/tabs.
 * Source checks (no panel, no browser).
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

foreach (['lib/client/clientlib.php', 'lib/client/clientbaselib.php', 'lib/domain/domainlib.php', 'theme/skin/simplicity/default/menu.php'] as $f) {
	$src = (string) file_get_contents($root . '/' . $f);
	// active (non-comment) lines only
	$live = implode("\n", array_filter(explode("\n", $src), static fn (string $l): bool => !preg_match('#^\s*(//|\*|/\*)#', $l)));
	check(!preg_match('/sa=skin|frm_subaction=skin/', $live), "$f has no link to the skin page");
}
$app = (string) file_get_contents($root . '/lib/client/appearancelib.php');
check(substr_count($app, 'The Appearance page has been removed.') === 2, 'typed-in skin URL / updateSkin refuse with a plain message');
exit($fail === 0 ? 0 : 1);
