<?php
/** List toolbar + row icons are Font Awesome SVGs, not font glyphs; inactive buttons keep the layout. Source/unit checks. */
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
$src = (string) file_get_contents($root . 'theme/htmllib.php');
$css = (string) file_get_contents($root . 'theme/css/atlas.css');

// pull the pure helpers out of the class and run them
foreach (['toolbarFaName', 'rowIconStatus', 'rowIconAction'] as $fn) {
	check(preg_match('~static function ' . $fn . '\(~', $src) === 1, "HtmlLib::$fn exists");
}
$grab = static function (string $fn) use ($src): string {
	$p = strpos($src, 'static function ' . $fn . '(');
	$e = strpos($src, "\n\t}\n", (int) $p);
	return substr($src, (int) $p, (int) $e - (int) $p + 4);
};
eval('final class T { ' . $grab('toolbarFaName') . $grab('rowIconStatus') . $grab('rowIconAction') . ' }');
$svgDir = $root . 'theme/fontawesome/svgs/solid/';

$toolbar = ['ffile_update_toggle_dot' => 'eye', 'ffile_updateform_newdir' => 'folder-plus', 'ffile_updateform_newfile' => 'file-circle-plus',
	'ffile_update_copy' => 'copy', 'ffile_update_cut' => 'scissors', 'ffile_update_paste_inactive' => 'paste',
	'ffile_update_filedelete' => 'trash-can', 'ffile_update_filerealdelete' => 'file-circle-xmark', 'ffile_update_zip_file' => 'file-zipper',
	'refresh' => 'arrows-rotate', 'delete' => 'trash'];
foreach ($toolbar as $var => $fa) {
	check(T::toolbarFaName($var) === $fa, "toolbar $var -> $fa");
}
$all = array_values($toolbar);
foreach (['on', 'off', 'dull', 'exceed', ''] as $st) {
	$all[] = T::rowIconStatus('status_v_' . $st, $st)[0];
}
foreach (['maindomain', 'subdomain', 'ostype_v_debian', 'ttype_v_directory', 'ttype_v_zip', 'ttype_v_brokenlink', 'ttype_v_back', 'ttype_v_trash', 'ttype_v_filelink'] as $p) {
	$all[] = T::rowIconStatus($p, '')[0];
}
foreach (['pvrename', 'pvdownload', 'pvview', 'webmail', 'stats', 'phpinfo', 'dns_start', 'x_stop', 'x_restart', 'x_enable', 'x_disable', 'whatever'] as $n) {
	$all[] = T::rowIconAction($n)[0];
}
$missing = [];
foreach (array_unique($all) as $fa) {
	if (!is_file($svgDir . $fa . '.svg') || !str_contains((string) file_get_contents($svgDir . $fa . '.svg'), '<path')) {
		$missing[] = $fa;
	}
}
check($missing === [], 'every mapped icon has an SVG file' . ($missing ? ' (missing: ' . implode(', ', $missing) . ')' : ''));
check(T::rowIconStatus('status_v_on', 'on') === ['circle-check', 'on', ''] && T::rowIconStatus('status_v_off', 'off')[1] === 'off', 'status icons carry their tone');
check(T::rowIconStatus('cpstatus_v_off', 'off') === ['shield-halved', 'off', ''] && T::rowIconStatus('cpstatus_v_on', 'on') === ['shield-halved', '', ''], 'CPS shield is red (off tone) only when the login is disabled');
check(T::rowIconAction('x_start')[1] === 'on' && T::rowIconAction('x_stop')[1] === 'off', 'start/stop actions are green/red');

check(str_contains($src, 'kloxo-tb-off') && str_contains($src, 'aria-disabled="true"'), 'inactive toolbar buttons (Paste) are a dimmed .button, not bare text');
check(str_contains($src, "'currentColor'"), 'icons use currentColor');
check(!str_contains($src, '$spanchar') && !str_contains($src, '$tico'), 'legacy glyph maps are gone from the row renderer');
check(str_contains($css, 'body.atlas .kloxo-tbi svg') && str_contains($css, 'body.atlas .kloxo-ri-on { color: var(--ok); }'), 'Atlas styles for toolbar and row icons');
check(str_contains($css, '.lightandthin { white-space: nowrap'), 'toolbar labels do not wrap');
check(str_contains($css, 'body.atlas td.collist a.insidelist:has(> .kloxo-ri) { display: flex;') && str_contains($css, 'margin: -6px -10px;'), 'row icon links fill the whole cell (not a 16px target)');
check(str_contains($css, 'a.insidelist:has(> .kloxo-ri):hover') && str_contains($css, 'a.insidelist:has(> .kloxo-ri):focus-visible'), 'row icon links have hover and keyboard focus feedback');
$hl = (string) file_get_contents($root . 'theme/htmllib.php');
check(str_contains($hl, "preg_match('/^a=update&sa=(toggle_[a-z_]+)\$/', \$descr[\$name][3], \$tm)") && str_contains($hl, "'?frm_action=update&frm_subaction=' . \$tm[1]"), 'All ... lists: CPS/S/FR/AR icon links toggle the real object (were show links)');

exit($fail === 0 ? 0 : 1);
