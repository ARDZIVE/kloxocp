<?php
/**
 * Panel fonts are bundled locally: Inter for text, JetBrains Mono for code.
 * Source and file checks only; the rendered face is checked in a browser.
 */
declare(strict_types=1);

$pass = 0;
$fail = 0;
function check(bool $c, string $d): void
{
	global $pass, $fail;
	if ($c) { $pass++; printf("  ok   %s\n", $d); } else { $fail++; printf("  FAIL %s\n", $d); }
}

$doc = dirname(__DIR__, 2) . '/kloxo/httpdocs';
$read = static fn (string $p): string => (string) @file_get_contents($doc . '/' . $p);

$fonts = [
	'theme/fonts/inter/InterVariable.woff2',
	'theme/fonts/inter/InterVariable-Italic.woff2',
	'theme/fonts/jetbrains-mono/JetBrainsMono-Regular.woff2',
	'theme/fonts/jetbrains-mono/JetBrainsMono-Medium.woff2',
	'theme/fonts/jetbrains-mono/JetBrainsMono-SemiBold.woff2',
	'theme/fonts/jetbrains-mono/JetBrainsMono-Bold.woff2',
	'theme/fonts/jetbrains-mono/JetBrainsMono-ExtraBold.woff2',
	'theme/fonts/jetbrains-mono/JetBrainsMono-Italic.woff2',
];
foreach ($fonts as $rel) {
	$path = $doc . '/' . $rel;
	$head = is_file($path) ? (string) file_get_contents($path, false, null, 0, 4) : '';
	check($head === 'wOF2' && filesize($path) > 20000, $rel . ' is a bundled woff2');
}

$interLic = $read('theme/fonts/inter/LICENSE.txt');
$jbLic = $read('theme/fonts/jetbrains-mono/OFL.txt');
check(str_contains($interLic, 'SIL OPEN FONT LICENSE') && str_contains($interLic, 'The Inter Project Authors'), 'Inter license is bundled');
check(str_contains($jbLic, 'SIL OPEN FONT LICENSE') && str_contains($jbLic, 'The JetBrains Mono Project Authors'), 'JetBrains Mono license is bundled');

$css = $read('theme/fonts/panel-fonts.css');
$atlas = $read('theme/css/atlas.css');
$html = $read('theme/htmllib.php');
$login = $read('login/index.php');
$rec = $read('lib/php/kloxo_recovery_page.php');
$notice = (string) @file_get_contents(dirname(__DIR__, 2) . '/NOTICE');

check(str_contains($css, 'font-family: Inter') && str_contains($css, 'font-family: "JetBrains Mono"'), 'panel-fonts.css declares Inter and JetBrains Mono');
check(str_contains($css, '/theme/fonts/inter/InterVariable.woff2') && str_contains($css, '/theme/fonts/jetbrains-mono/JetBrainsMono-Regular.woff2'), 'font files are served from the panel');
check(!str_contains($css, 'fonts.googleapis') && !str_contains($css, 'fonts.gstatic') && !str_contains($css, 'http://') && !str_contains($css, 'https://'), 'panel-fonts.css loads no remote font');
check(str_contains($atlas, '--font: Inter,') && str_contains($atlas, '--mono: "JetBrains Mono",'), 'Atlas text is Inter and code is JetBrains Mono');
check(str_contains($html, 'panel-fonts.css') && str_contains($login, '/theme/fonts/panel-fonts.css'), 'panel pages and the sign-in card load the local fonts');
check(str_contains($rec, 'font-family:Inter') && str_contains($rec, 'font-family:"JetBrains Mono"') && str_contains($rec, "font-src 'self'"), 'recovery console uses the same local fonts');
check(str_contains($notice, 'Inter 4.1') && str_contains($notice, 'JetBrains Mono 2.304') && str_contains($notice, 'SIL Open Font License'), 'NOTICE lists the bundled fonts');

printf("%d passed, %d failed\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
