<?php
/**
 * Custom Button icon: only a bundled Font Awesome solid name is stored, the add
 * form prints a searchable picker, and the Home tile prefers that glyph.
 */
declare(strict_types=1);

$pass = 0;
$fail = 0;
function check(bool $c, string $d): void
{
	global $pass, $fail;
	if ($c) {
		$pass++;
		printf("  ok   %s\n", $d);
	} else {
		$fail++;
		printf("  FAIL %s\n", $d);
	}
}

$root = dirname(__DIR__, 2);
$doc = $root . '/kloxo/httpdocs';
if (!class_exists('lxException', false)) {
	class lxException extends Exception
	{
	}
}
require_once $doc . '/lib/php/kloxo_customicon.php';

check(KloxoCustomIcon::clean('heart') === 'heart', 'heart is a bundled icon');
check(KloxoCustomIcon::clean('Heart') === 'heart', 'icon names are stored lowercase');
check(KloxoCustomIcon::clean('rocket') === 'rocket', 'rocket is a bundled icon');
check(KloxoCustomIcon::clean('') === '', 'an empty icon is allowed');
check(KloxoCustomIcon::clean('../heart') === '', 'a path is refused');
check(KloxoCustomIcon::clean('heart.svg') === '', 'a file name is refused');
check(KloxoCustomIcon::clean('not-a-real-icon-zz') === '', 'an unknown name is refused');
check(KloxoCustomIcon::clean(['heart']) === '', 'a non-string is refused');
check(count(KloxoCustomIcon::names()) >= 12000, 'the picker lists the bundled free SVG sets');
check(is_file(KloxoCustomIcon::dir() . '/heart.svg'), 'heart.svg is on disk');
check(KloxoCustomIcon::clean('lucide:house') === 'lucide:house', 'a Lucide icon is accepted');
check(KloxoCustomIcon::clean('tabler:home') === 'tabler:home', 'a Tabler icon is accepted');
check(KloxoCustomIcon::clean('bootstrap:house') === 'bootstrap:house', 'a Bootstrap icon is accepted');
check(KloxoCustomIcon::clean('brands:wordpress') === 'brands:wordpress', 'a Font Awesome brand icon is accepted');
check(str_contains(KloxoCustomIcon::src('lucide:house'), '/theme/icons/lucide/house.svg'), 'a prefixed icon points at its own folder');
check(KloxoCustomIcon::clean('other:house') === '', 'an unknown icon set is refused');

$kept = KloxoCustomIcon::applyParam(['icon' => 'heart', 'url' => 'http://example.test']);
check(($kept['icon'] ?? '') === 'heart', 'a chosen icon is kept');
$blank = KloxoCustomIcon::applyParam(['icon' => '  ']);
check(($blank['icon'] ?? 'x') === '', 'a blank icon stays empty');
$refused = false;
try {
	KloxoCustomIcon::applyParam(['icon' => '../heart']);
} catch (Throwable $e) {
	$refused = str_contains($e->getMessage(), 'Choose an icon from the list');
}
check($refused, 'an invalid icon is refused');

$html = KloxoCustomIcon::pickerHtml('frm_custombutton_c_icon', 'heart');
check(str_contains($html, 'data-kloxo-fa-pick'), 'the picker markup is printed');
check(str_contains($html, 'name="frm_custombutton_c_icon"'), 'the form field keeps the panel name');
check(str_contains($html, 'value="heart"'), 'the current icon is preselected');
check(str_contains($html, 'kloxo-fa-pick-q'), 'the picker has a search box');
check(str_contains($html, '"heart"'), 'the name list includes heart');
check(KloxoCustomIcon::pickerHtml('frm_custombutton_c_icon"><script>', 'heart') === '', 'a bad field name prints nothing');
$glyph = KloxoCustomIcon::glyphHtml('heart');
check(str_contains($glyph, 'kloxo-custom-fa') && str_contains($glyph, '/theme/fontawesome/svgs/solid/heart.svg'), 'the tile glyph points at the bundled SVG');

$file = tempnam(sys_get_temp_dir(), 'kcbi');
$pdo = new PDO('sqlite:' . $file);
$pdo->exec('CREATE TABLE custombutton (nname TEXT PRIMARY KEY, description TEXT)');
$cols = [];
foreach ($pdo->query('PRAGMA table_info(custombutton)') as $row) {
	$cols[] = $row['name'];
}
check(!in_array('icon', $cols, true), 'a fresh throw-away table starts without icon');
$pdo->exec('ALTER TABLE custombutton ADD COLUMN icon TEXT');
$pdo->prepare('INSERT INTO custombutton (nname, description, icon) VALUES (?, ?, ?)')->execute(['probe', 'Probe', 'heart']);
$got = $pdo->query("SELECT icon FROM custombutton WHERE nname = 'probe'")->fetchColumn();
check($got === 'heart', 'the icon column stores the chosen name');
unlink($file);

$lib = (string) file_get_contents($doc . '/lib/html/custombuttonlib.php');
$htmlLib = (string) file_get_contents($doc . '/theme/htmllib.php');
$core = (string) file_get_contents($doc . '/theme/coredisplaylib.php');
$home = (string) file_get_contents($doc . '/theme/js/atlas-home.js');
$lx = (string) file_get_contents($doc . '/lib/php/lxclass.php');
$sql = (string) file_get_contents($root . '/kloxo/file/sql/db-structure-update.sql');
check(str_contains($lib, "\$vlist['icon'] = array('icon'") && str_contains($lib, 'KloxoCustomIcon::applyParam'), 'add and update save a validated icon');
check(str_contains($lib, "\$nlist['icon']") && str_contains($lib, 'function iconListCell') && str_contains($lib, "'_lxfa:'"), 'the Custom Buttons list shows the chosen icon');
check(str_contains($lib, "\$nlist['url']") && str_contains($lib, 'function urlListCell') && str_contains($lib, "'_lxhref:'"), 'the Custom Buttons list shows the URL');
check(str_contains($htmlLib, "_lxhref:") && str_contains($htmlLib, 'KloxoCustomIcon::safeListHref'), 'the list renderer turns a safe URL into a link');
check(KloxoCustomIcon::safeListHref('https://example.com/partners') === 'https://example.com/partners', 'an https URL can be a list link');
check(KloxoCustomIcon::safeListHref('http://example.com/%nname%') === 'http://example.com/%nname%', 'a URL with a client placeholder can be a list link');
check(KloxoCustomIcon::safeListHref('/display.php') === '/display.php', 'a panel path can be a list link');
check(KloxoCustomIcon::safeListHref('javascript:alert(1)') === '', 'a javascript URL is not a list link');
check(KloxoCustomIcon::safeListHref('https://user:pass@example.com/') === '', 'a URL with credentials is not a list link');
check(KloxoCustomIcon::safeListHref('https://example.com/<x>') === '', 'a URL with markup is not a list link');
check(str_contains($htmlLib, "_lxfa:") && str_contains($htmlLib, 'KloxoCustomIcon::glyphHtml($icon, 28)'), 'the list renderer turns a validated icon marker into the glyph');
check(str_contains($htmlLib, 'kloxo-custom-img') && str_contains($htmlLib, '$customImg !== \'\''), 'a custom button image is shown on the Home tile and marked so it can fit');
check(str_contains($home, 'tool-glyph-custom'), 'Home fits the custom icon and image in the tile');
check(KloxoCustomIcon::cleanShort('Partner site') === 'Partner site', 'plain short text is kept');
check(KloxoCustomIcon::cleanShort('  ') === '', 'blank short text stays empty');
check(KloxoCustomIcon::cleanShort('<b>x</b>') === '', 'short text with markup is refused');
check(KloxoCustomIcon::cleanShort(str_repeat('a', 121)) === '', 'short text longer than 120 characters is refused');
check(KloxoCustomIcon::cleanShort(str_repeat('a', 120)) === str_repeat('a', 120), 'short text of 120 characters is kept');
$shortKept = KloxoCustomIcon::applyParam(['shorttext' => 'Partner site', 'icon' => '']);
check(($shortKept['shorttext'] ?? '') === 'Partner site', 'a short text value is kept on save');
$shortRefused = false;
try {
	KloxoCustomIcon::applyParam(['shorttext' => '<script>']);
} catch (Throwable $e) {
	$shortRefused = str_contains($e->getMessage(), 'Short text');
}
check($shortRefused, 'markup in short text is refused on save');
check(str_contains($lib, "\$vlist['shorttext']") && str_contains($lib, "\$nlist['shorttext']"), 'the add form, update form, and list include short text');
check(str_contains($lib, 'function redirectToList') && str_contains($lib, 'array_pop($path)') && str_contains($lib, 'a=list&c=custombutton') && str_contains($lib, 'function postAdd') && str_contains($lib, 'function postUpdate'), 'saving or updating a custom button returns to the Custom Buttons list');
check(str_contains($lx, "\$btn['appdesc'] = \$short"), 'Home custom buttons carry the short text');
check(str_contains($sql, 'ALTER TABLE `custombutton` ADD COLUMN IF NOT EXISTS `shorttext`'), 'the upgrade script adds the short text column');
$dash = (string) file_get_contents($doc . '/theme/css/atlas-dash.css');
check(str_contains($dash, '.tool-glyph-custom img.kloxo-custom-img') && str_contains($dash, 'object-fit: contain'), 'the Home tile fits a custom image with object-fit');
check(str_contains($dash, '.at-cat-focus .tool-glyph-custom .kloxo-custom-fa { width: 20px !important; height: 20px !important;'), 'the category tile sizes the custom icon to fit the icon well');
check(str_contains($dash, 'html.at-home-nav body.atlas .at-dash .tool-glyph.tool-glyph-custom { width: 100%; height: 100%; }'), 'the client Home custom icon well fills the tile icon');
check(str_contains($dash, 'html.at-home-nav body.atlas .at-dash .tool-glyph-custom .kloxo-custom-fa { width: 26px !important; height: 26px !important;'), 'the client Home custom icon matches the other tool icons');
check(str_contains($dash, '.tool-glyph .kloxo-custom-fa { width: 18px !important; height: 18px !important; color: var(--ic-line); background-color: var(--ic-line); }') && str_contains($dash, '.at-cat-focus .tool-glyph-custom .kloxo-custom-fa { width: 20px !important; height: 20px !important; max-width: 100%; max-height: 100%; color: var(--t); background-color: var(--t); }') && !str_contains($dash, '.tool-glyph .kloxo-custom-fa { width: 18px !important; height: 18px !important; color: var(--ic-acc);'), 'Home custom button icons use the same line color as the other section tools');
check(str_contains($core, "\$v[0] === 'icon'") && str_contains($htmlLib, 'function print_icon_pick'), 'the form renderer prints the icon picker');
check(str_contains($htmlLib, 'kloxo-fa-pick.js') && str_contains($htmlLib, 'customicon'), 'the page loads the picker and the tile can show the icon');
check(str_contains($home, "g.indexOf('kloxo-custom-fa')") && strpos($home, "g.indexOf('kloxo-custom-fa')") < strpos($home, 'win.AtlasIcons.svg(label'), 'Home prefers the custom icon over the label icon');
check(str_contains($lx, "'icon' => \$icon"), 'Home custom buttons carry the stored icon');
check(str_contains($sql, 'ALTER TABLE `custombutton` ADD COLUMN IF NOT EXISTS `icon`'), 'the upgrade script adds the icon column');

$js = $doc . '/theme/js/kloxo-fa-pick.js';
$out = [];
$rc = 0;
exec('node --check ' . escapeshellarg($js) . ' 2>&1', $out, $rc);
check($rc === 0, 'kloxo-fa-pick.js parses (node --check)');

printf("%d passed, %d failed\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
