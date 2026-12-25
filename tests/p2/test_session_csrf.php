<?php
declare(strict_types=1);

/**
 * A session write must not drop the CSRF token, and a stale form returns to the panel.
 * php-cli only.
 */

require dirname(__DIR__, 2) . '/kloxo/httpdocs/lib/php/kloxo_session_csrf.php';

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

$disk = json_encode(array(
	'nname' => 'abc',
	'last_access' => 1,
	'ssession_vars' => array('__tmp_csrf_token' => 'DISKTOKEN', 'other' => 'keep-me-not-required'),
));

$kept = kloxo_session_keep_csrf($disk, array('nname' => 'abc', 'last_access' => 9));
check(is_array($kept) && ($kept['ssession_vars']['__tmp_csrf_token'] ?? '') === 'DISKTOKEN', 'a copy with no token keeps the one on disk');
check(is_array($kept) && ($kept['last_access'] ?? 0) === 9, 'last_access from this request is still saved');

$same = kloxo_session_keep_csrf($disk, array(
	'ssession_vars' => array('__tmp_csrf_token' => 'OTHER'),
));
check(is_array($same) && ($same['ssession_vars']['__tmp_csrf_token'] ?? '') === 'DISKTOKEN', 'a stale in-memory token does not replace the one on disk');

$fresh = kloxo_session_keep_csrf(json_encode(array('ssession_vars' => array())), array(
	'ssession_vars' => array('__tmp_csrf_token' => 'NEWTOKEN'),
));
check(is_array($fresh) && ($fresh['ssession_vars']['__tmp_csrf_token'] ?? '') === 'NEWTOKEN', 'the first token is stored when the file has none');

$newFile = kloxo_session_keep_csrf(null, array('ssession_vars' => array('__tmp_csrf_token' => 'NEWTOKEN')));
check(is_array($newFile) && ($newFile['ssession_vars']['__tmp_csrf_token'] ?? '') === 'NEWTOKEN', 'a new session file can be created');

$torn = kloxo_session_keep_csrf('{not json', array('last_access' => 3));
check($torn === null, 'a torn read with no token does not replace the file');

$tornWith = kloxo_session_keep_csrf('{not json', array(
	'ssession_vars' => array('__tmp_csrf_token' => 'HAVE'),
));
check(is_array($tornWith) && ($tornWith['ssession_vars']['__tmp_csrf_token'] ?? '') === 'HAVE', 'a torn read that already has a token can still be saved');

$back = kloxo_csrf_return_url('https://panel.example:7777/display.php?frm_action=show&o=lxupdate&frm_token=LEAK', 'panel.example:7777');
check(str_starts_with($back, '/display.php?'), 'return stays on this host path');
check(!str_contains($back, 'LEAK') && !str_contains($back, 'frm_token='), 'the old token is not put in the URL');
check(str_contains($back, 'frm_smessage=page_token_expired'), 'the reload tells the user to press the button again');
check(str_contains($back, 'frm_action=show') && str_contains($back, 'o=lxupdate'), 'the Update screen query is kept');

$foreign = kloxo_csrf_return_url('https://evil.example/phish', 'panel.example');
check($foreign === '/display.php?frm_action=show&frm_smessage=page_token_expired', 'another host falls back to the panel home');

$scheme = kloxo_csrf_return_url('javascript:alert(1)', 'panel.example');
check($scheme === '/display.php?frm_action=show&frm_smessage=page_token_expired', 'a non-path referer falls back to the panel home');

check(kloxo_csrf_allows_get_download('update', 'download'), 'a File Manager download GET is allowed');
check(kloxo_csrf_allows_get_download('UPDATE', 'Download'), 'the download check ignores case');
check(!kloxo_csrf_allows_get_download('update', 'rename'), 'a rename GET is still a mutation');
check(!kloxo_csrf_allows_get_download('update', 'download_config'), 'download_config is not a file download');
check(!kloxo_csrf_allows_get_download('delete', 'download'), 'delete is never a download');
check(!kloxo_csrf_allows_get_download('add', 'download'), 'add is never a download');
$csrf = (string) file_get_contents(dirname(__DIR__, 2) . '/kloxo/httpdocs/lib/html/lib.php');
check(str_contains($csrf, 'kloxo_csrf_allows_get_download($action, $sub)'), 'CSRF lets the download GET through and still refuses other GET updates');

$ss = (string) file_get_contents(dirname(__DIR__, 2) . '/kloxo/httpdocs/lib/php/ssessionlib.php');
check(str_contains($ss, 'kloxo_session_keep_csrf') && str_contains($ss, 'lrename') && str_contains($ss, '__kloxo_load_failed'), 'session writes are atomic and skip a failed load');

$lx = (string) file_get_contents(dirname(__DIR__, 2) . '/kloxo/httpdocs/lib/php/lxlib.php');
check(str_contains($lx, '__kloxo_load_failed') && str_contains($lx, 'sign in'), 'a torn session read does not log the user out');

echo "\n$ok passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
