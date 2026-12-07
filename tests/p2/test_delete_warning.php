<?php
/** Delete confirmation: Atlas warning card, scoped text, no inline legacy colours. Source checks; no panel. */
declare(strict_types=1);

$fail = 0;
function check(bool $c, string $d): void
{
	global $fail;
	printf("  %s %s\n", $c ? 'ok  ' : 'FAIL', $d);
	if (!$c) {
		$fail++;
	}
}
$root = __DIR__ . '/../../kloxo/httpdocs/';
$core = (string) file_get_contents($root . 'theme/coredisplaylib.php');
$msg = (string) file_get_contents($root . 'lang/en-us/messagelib.php');
$atlas = (string) file_get_contents($root . 'theme/css/atlas.css');
$common = (string) file_get_contents($root . 'theme/css/common.css');

check(str_contains($core, 'div_mmm_warning kloxo-del-warn'), 'warning box carries the kloxo-del-warn class');
check(!str_contains($core, '#fff8e1') && !str_contains($core, '#e0c36a'), 'cascade preview has no inline legacy colours');
check(str_contains($core, "general_delete_scope"), 'text is scoped to the object being deleted');
check(!str_contains($msg, 'ATTENTION for deletion') && !str_contains($msg, 'sudomains'), 'old shouting / typo wording is gone');
check(str_contains($msg, "'subdomain' =>") && str_contains($msg, "'client' =>"), 'scope text exists for client and subdomain');
check(str_contains($atlas, 'body.atlas .div_mmm_warning.kloxo-del-warn') && str_contains($atlas, 'var(--bad)'), 'Atlas card uses theme tokens');
check(str_contains($atlas, 'body.atlas .kloxo-delete-cascade'), 'Atlas cascade preview style');
check(!str_contains($common, 'border: 3px double #ccc'), 'legacy double border removed from common.css');
check(preg_match('~body\\.atlas \\.div_mmm_inside \\{[^}]*background: var\\(--surface\\)~', $atlas) === 1, 'confirmation page content sits in a white Atlas card, not transparent');
check(str_contains($atlas, 'form:has(> input.submitbutton) { margin-top: 18px; }'), 'Confirm / Cancel have a gap above them');

exit($fail === 0 ? 0 : 1);
