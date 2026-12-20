<?php
/** alert()/confirm()/validation bubbles become one Atlas-styled modal (theme/js/kloxo-dialog.js). Source checks; no browser. */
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
$js = (string) file_get_contents($root . 'theme/js/kloxo-dialog.js');

check($js !== '', 'kloxo-dialog.js exists');
exec('node --check ' . escapeshellarg($root . 'theme/js/kloxo-dialog.js') . ' 2>&1', $out, $rc);
check($rc === 0, 'kloxo-dialog.js parses (node --check)');
check(str_contains($js, 'win.alert = function') && str_contains($js, 'win.confirm = dialogConfirm'), 'alert and confirm are replaced');
check(str_contains($js, "'invalid'") && str_contains($js, 'preventDefault'), 'native validation bubbles are replaced');
check(str_contains($js, 'var(--surface') && str_contains($js, 'var(--btn-primary') && str_contains($js, 'var(--bad'), 'style uses the Atlas tokens (with fallbacks)');
check(str_contains($js, 'role') && str_contains($js, 'aria-modal') && str_contains($js, "'Escape'"), 'dialog has ARIA roles and closes on Escape');
check(str_contains($js, 'throw ABORT') && str_contains($js, 'requestSubmit'), 'confirm aborts the handler and replays click/submit with the answer');
check(str_contains($js, 'nativeConfirm.call'), 'confirm falls back to the native box when no user event can be replayed');

$html = (string) file_get_contents($root . 'theme/htmllib.php');
check(preg_match('~kloxo-dialog\.js.*?\$lxa_path~s', $html) === 1 || preg_match('~"kloxo-dialog\.js"\)\)\);\s*\$this->print_jscript_source\(\$lxa_path\)~', $html) === 1, 'panel pages load the dialog before lxa.js');
check(str_contains((string) file_get_contents($root . 'login/index.php'), '/theme/js/kloxo-dialog.js'), 'sign-in page loads it');
check(str_contains((string) file_get_contents($root . 'login/inc2.php'), '/theme/js/kloxo-dialog.js'), 'legacy sign-in include loads it');
check(str_contains((string) file_get_contents($root . 'theme/frame_bottom.php'), 'Location: /display.php'), 'old bottom frame redirects to the panel');

exit($fail === 0 ? 0 : 1);
