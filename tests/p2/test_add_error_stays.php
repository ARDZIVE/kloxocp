<?php
/**
 * A failed Add (for example Add Client with a weak password) returns to the add form with the error
 * toast instead of the Backup/Restore show URL / admin Home. Source checks; the round trip was run
 * in a sandbox panel in headless Chrome.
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
$lib = (string) file_get_contents($root . '/lib/html/lib.php');
$lang = (string) file_get_contents($root . '/lang/en-us/langkeywordlib.php');

check(preg_match('/function print_redirect_back\(.*?__kloxo_defer_chrome\)\s*&& function_exists\(\'kloxo_is_long_backend_update\'\) && kloxo_is_long_backend_update\(\)\s*&& function_exists\(\'kloxo_backup_panel_redirect\'\)/s', $html) === 1,
	'the Backup/Restore error redirect needs the long backup update, not just a deferred add/update POST');
check(preg_match('/function validate_password\(.*?getThrow\(\'invalid_password\'\), \'\', \'\'\)/s', $lib) === 1,
	'a rejected password is never passed as the message value (it would be echoed into the redirect URL)');
check(str_contains($lang, '$__throw["invalid_password"] = "Password must be 8 to 64 characters'),
	'the weak password message states the rule');

$js = (string) file_get_contents($root . '/theme/js/kloxo-pwrules.js');
check(str_contains($js, 'frm_(client|ftpuser|mysqldb)_c_(password|dbpassword)') && str_contains($js, 'data-pw-rule="len"')
	&& str_contains($js, 'b.disabled = !r.valid') && str_contains($js, "addEventListener('submit'") && str_contains($js, 'setInterval(update'),
	'live password rules: checklist + strength bar, submit buttons disabled until every rule and the confirm field are met, Enter blocked too');
check(str_contains($js, 'function addEye(') && str_contains($js, 'kloxo-pw-eye') && str_contains($js, "input.type = show ? 'text' : 'password'")
	&& str_contains($js, 'addEye(pwInput), addEye(confirmInput)'),
	'both password fields get an eye button that toggles password/text and keeps the value');
check(str_contains($js, "row.classList.add('kloxo-pw-relrow')") && !str_contains($js, 'row.style.'),
	'the eye never touches row.style (it rewrote the style attribute and the Atlas row rules, dark mode and all, stopped matching)');
$atlasCss = (string) file_get_contents($root . '/theme/css/atlas.css');
check(str_contains($atlasCss, 'body.atlas a > img[alt="Select Folder"]') && str_contains($atlasCss, 'fontawesome/svgs/solid/folder-open.svg'),
	'the folder chooser icon is the Font Awesome glyph in the theme ink colour');
check(str_contains($html, 'kloxo-pwrules.js'), 'the rules script is included on every panel page');
check(preg_match('/function validate_password\(.*?\[A-Za-z\].*?\[0-9\]/s', $lib) === 1,
	'the server requires at least one letter and one digit, matching the browser rules');

exit($fail === 0 ? 0 : 1);
