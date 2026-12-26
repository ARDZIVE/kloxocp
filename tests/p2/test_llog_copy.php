<?php
/** Log Manager: Copy button next to Refresh copies the shown log text. Source checks. */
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
$root = __DIR__ . '/../../kloxo/httpdocs/theme/';
$src = (string) file_get_contents($root . 'coredisplaylib.php');
$atlas = (string) file_get_contents($root . 'css/atlas.css');
$common = (string) file_get_contents($root . 'css/common.css');

check(strpos($src, 'id="kloxo-llog-copy"') !== false, 'Copy button is printed in the log header');
check(strpos($src, 'kloxo-llog-download') !== false && strpos($src, 'llog-download.php') !== false, 'Download button is printed beside Copy');
check(strpos($src, '$canCopy = ($err === \'\' && !$missing && !$binary && $content !== \'\');') !== false, 'no Copy button for an error, a compressed file, or an empty/missing log');
check(strpos($common, 'overflow-y: scroll') !== false && strpos($atlas, 'overflow-y: scroll') !== false, 'the black log view scrolls vertically');
check(strpos($src, 'navigator.clipboard.writeText(txt)') !== false && strpos($src, 'document.execCommand("copy")') !== false, 'Clipboard API with execCommand fallback');
check(strpos($src, 'p.textContent') !== false, 'copies the text shown in the log view (not HTML)');
check(strpos($src, 'data-kloxo-nobusy') !== false, 'Copy does not raise the busy modal');
check(strpos($atlas, 'body.atlas button.kloxo-llog-refresh') !== false && strpos($common, 'button.kloxo-llog-refresh') !== false, 'button styled for Atlas and the plain skins');

exit($fail === 0 ? 0 : 1);
