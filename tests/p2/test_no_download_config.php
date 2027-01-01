<?php
/**
 * Download Configure (Download Via Master) is gone: the flag was never read and
 * downloads stream through the authenticated panel request (F4).
 * Source checks (php-cli).
 */
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$h = $root . '/kloxo/httpdocs';
$fail = 0;

function check(bool $c, string $d): void
{
	global $fail;
	printf("  %s %s\n", $c ? 'ok  ' : 'FAIL', $d);
	if (!$c) {
		$fail++;
	}
}

$gen = (string) file_get_contents($h . '/lib/php/generallib.php');
check(str_contains($gen, "if (\$subaction === 'download_config')") && str_contains($gen, 'has been removed'),
	'a typed-in download_config URL refuses with a plain message');
check(!preg_match('/case "download_config":/', $gen), 'no download_config form case');

foreach (['lib/client/clientlib.php', 'lib/client/clientbaselib.php'] as $f) {
	$src = (string) file_get_contents($h . '/' . $f);
	$live = implode("\n", array_filter(explode("\n", $src), static fn (string $l): bool => !preg_match('#^\s*(//|\*|/\*)#', $l)));
	check(!str_contains($live, 'download_config') && !str_contains($live, '__v_dialog_download'),
		"$f has no Download Configure link or tile");
}

$home = (string) file_get_contents($h . '/theme/js/atlas-home.js');
check(!str_contains($home, 'Download Configure'), 'atlas-home has no Download Configure blurb');

$icons = (string) file_get_contents($h . '/theme/js/atlas-icons.js');
check(!str_contains($icons, 'Download Configure'), 'atlas-icons has no Download Configure entry');

// generalmisc_b->masterdownload stays in the blob for schema compatibility.
check(str_contains($gen, '__desc_masterdownload'), 'masterdownload column descriptor kept');

exit($fail === 0 ? 0 : 1);