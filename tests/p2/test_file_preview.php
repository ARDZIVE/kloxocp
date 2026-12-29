<?php
declare(strict_types=1);

/**
 * File Manager image preview path and type checks.
 */

$root = dirname(__DIR__, 2);
require $root . '/kloxo/httpdocs/lib/php/kloxo_filepreview.php';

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

echo "== path\n";
check(KloxoFilePreview::safePanelPath('/photo.png') === '/photo.png', 'a root image path is accepted');
check(KloxoFilePreview::safePanelPath('/docs/a.JPG') === '/docs/a.JPG', 'a nested jpeg path is accepted');
check(KloxoFilePreview::safePanelPath('/../etc/passwd') === null, 'dot-dot is rejected');
check(KloxoFilePreview::safePanelPath('/docs/../photo.png') === null, 'dot-dot inside the path is rejected');
check(KloxoFilePreview::safePanelPath('photo.png') === null, 'a relative path is rejected');
check(KloxoFilePreview::safePanelPath('/notes.txt') === null, 'a non-image is rejected');
check(KloxoFilePreview::safePanelPath('/x.svg') === null, 'svg is not previewed');
check(KloxoFilePreview::isPreviewName('shot.webp'), 'webp is a preview name');

echo "== bytes\n";
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', true);
check(is_string($png) && KloxoFilePreview::mimeOf($png) === 'image/png', 'png bytes are image/png');
check(KloxoFilePreview::mimeOf("\xFF\xD8\xFF\xE0rest") === 'image/jpeg', 'jpeg bytes are image/jpeg');
check(KloxoFilePreview::mimeOf('GIF89a....') === 'image/gif', 'gif bytes are image/gif');
check(KloxoFilePreview::mimeOf('not an image') === null, 'plain text is not an image');
check(KloxoFilePreview::mimeOf('<svg xmlns="http://www.w3.org/2000/svg"></svg>') === null, 'svg markup is not served as an image');

$php = (string) file_get_contents($root . '/kloxo/httpdocs/theme/lbin/file-preview.php');
check(str_contains($php, 'declare(strict_types=1)') && str_contains($php, 'isPanelFileManager') && str_contains($php, 'KloxoFileTree::childObject'), 'preview endpoint loads the File Manager object');
check(str_contains($php, 'Content-Disposition: inline') && str_contains($php, 'nosniff'), 'preview is inline and nosniff');

echo "\n$ok passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
