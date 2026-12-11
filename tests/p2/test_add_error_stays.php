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

exit($fail === 0 ? 0 : 1);
