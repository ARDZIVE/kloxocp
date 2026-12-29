<?php
/**
 * Command Center (Fix - ALL etc.) gets a long kloxo-backend read window.
 * Evaluates the real timeout functions from lxlib.php with stubs. php-cli only.
 * NOT covered: a real kloxo-backend, a real /script/fix-all run.
 */
declare(strict_types=1);

$pass = 0;
$fail = 0;
function check(bool $c, string $d): void
{
	global $pass, $fail;
	if ($c) { $pass++; printf("  ok   %s\n", $d); } else { $fail++; printf("  FAIL %s\n", $d); }
}

$src = file_get_contents(dirname(__DIR__, 2) . '/kloxo/httpdocs/lib/php/lxlib.php');
foreach (array('kloxo_request_object_class', 'kloxo_is_long_backend_update', 'kloxo_is_switchprogram_update',
	'kloxo_is_commandcenter_update', 'kloxo_is_fail2ban_request', 'kloxo_is_spam_training_request',
	'kloxo_is_apps_start_request',
	'kloxo_backup_job_is_running',
	'kloxo_backend_io_timeouts') as $fn) {
	if (!preg_match('/^function ' . $fn . '\(.*?^\}$/ms', $src, $m)) {
		check(false, "found $fn in lxlib.php");
		continue;
	}
	eval($m[0]);
}

$gbl = null;
$_SERVER['REQUEST_METHOD'] = 'POST';
$ghtml = new stdClass();
$ghtml->frm_action = 'update';
$ghtml->frm_subaction = 'commandcenter';
check(kloxo_is_commandcenter_update(), 'POST update + commandcenter is recognised');
check(kloxo_backend_io_timeouts('localhost') === array(10, 540), 'Command Center local read window is 540s (under the 600s FPM limit)');
check(kloxo_backend_io_timeouts('203.0.113.9')[1] === 540, 'Command Center remote read window is 540s');

$ghtml->frm_subaction = 'switchprogram';
check(!kloxo_is_commandcenter_update(), 'switchprogram is not Command Center');
check(kloxo_backend_io_timeouts('localhost') === array(10, 300), 'Switch Program window unchanged');

$ghtml->frm_action = 'updateform';
$ghtml->frm_subaction = 'commandcenter';
check(kloxo_is_commandcenter_update(), 'Execute posts frm_action=updateform: recognised (the real browser POST, seen in the sandbox)');
$_SERVER['REQUEST_METHOD'] = 'GET';
check(!kloxo_is_commandcenter_update(), 'opening the form (GET) keeps the short window');
check(kloxo_backend_io_timeouts('localhost') === array(2, 5), 'ordinary page read window stays 5s');

$ghtml->frm_o_o = array(array('class' => 'fail2ban', 'nname' => 'localhost'));
check(kloxo_is_fail2ban_request(), 'Fail2Ban page is recognised from frm_o_o');
check(kloxo_backend_io_timeouts('localhost') === array(10, 90), 'Fail2Ban local window covers jail overview and Reload');
check(kloxo_backend_io_timeouts('203.0.113.9') === array(30, 120), 'Fail2Ban remote window is 120s');
$ghtml->frm_o_o = array();
check(!kloxo_is_fail2ban_request(), 'a page that is not Fail2Ban is not treated as Fail2Ban');
$ghtml->frm_o_cname = 'mailcontent';
$ghtml->frm_o_o = array(array('class' => 'mailaccount', 'nname' => 'annonce@example.test'), array('class' => 'mailcontent', 'nname' => 'x'));
check(kloxo_is_spam_training_request(), 'Spam Training list is recognised');
check(kloxo_backend_io_timeouts('localhost') === array(10, 90), 'Spam Training local window covers a mailbox scan');
$ghtml->frm_o_cname = '';
$ghtml->frm_o_o = array();
check(!kloxo_is_spam_training_request(), 'a page that is not Spam Training keeps the short window');
check(kloxo_backend_io_timeouts('localhost') === array(2, 5), 'ordinary page read window stays 5s after Spam Training');

$ghtml->frm_action = 'show';
$ghtml->frm_subaction = '';
$_SERVER['SCRIPT_NAME'] = '/theme/lbin/click-install.php';
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST['act'] = 'start';
check(kloxo_is_apps_start_request(), 'Apps install start is recognised');
check(kloxo_backend_io_timeouts('localhost') === array(10, 540), 'Apps install local read window covers package install and the archive download');
$_POST['act'] = 'backup';
check(kloxo_is_apps_start_request(), 'Apps backup is recognised');
check(kloxo_backend_io_timeouts('localhost') === array(10, 540), 'Apps backup local read window covers the file copy and database dump');
$_POST['act'] = 'status';
check(!kloxo_is_apps_start_request(), 'Apps status keeps the short window');
check(kloxo_backend_io_timeouts('localhost') === array(2, 5), 'ordinary page read window stays 5s after Apps status');
$_SERVER['SCRIPT_NAME'] = '';
$_POST = array();

$cc = file_get_contents(dirname(__DIR__, 2) . '/kloxo/httpdocs/lib/php/lxclass.php');
check(substr_count($cc, "array('find', '/script/', '-maxdepth'") === 3 && !str_contains($cc, "array('find', '/script', "),
	"List presets use find /script/ (trailing slash: /script is a symlink, find skips it without)");
$t = sys_get_temp_dir() . '/kcc-' . getmypid();
mkdir($t . '/real', 0700, true);
touch($t . '/real/fixdns');
symlink($t . '/real', $t . '/script');
$with = trim((string) shell_exec('find ' . escapeshellarg($t . '/script/') . " -maxdepth 1 -type f -name 'fix*'"));
$without = trim((string) shell_exec('find ' . escapeshellarg($t . '/script') . " -maxdepth 1 -type f -name 'fix*'"));
check($with !== '' && $without === '', 'find on a symlinked dir: empty without the slash, lists with it');
unlink($t . '/script'); unlink($t . '/real/fixdns'); rmdir($t . '/real'); rmdir($t);

printf("\n%d passed, %d failed\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
