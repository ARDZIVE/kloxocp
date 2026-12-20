<?php
/**
 * Live Backup / Restore job status: running while the pid is alive, interrupted
 * when the pid is gone, and the status endpoint source checks.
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
require_once $doc . '/lib/php/kloxo_backup.php';
require_once $doc . '/lib/php/kloxo_backup_job.php';

$tmp = sys_get_temp_dir() . '/kloxo-job-' . bin2hex(random_bytes(4));
mkdir($tmp, 0700, true);
KloxoBackupJob::$dirOverride = $tmp;

echo "== job file\n";
KloxoBackupJob::write('armcath', array(
	'kind' => 'restore',
	'stage' => 'doing',
	'text' => 'Restoring...',
	'pid' => getmypid(),
));
$st = KloxoBackupJob::status('armcath');
check(!empty($st['ok']) && !empty($st['running']) && ($st['kind'] ?? '') === 'restore',
	'a live pid is reported as a running restore');
check(($st['text'] ?? '') === 'Restoring...', 'the wait text comes from the job file');

KloxoBackupJob::write('armcath', array(
	'kind' => 'restore',
	'stage' => 'doing',
	'text' => 'Restoring...',
	'pid' => 999999,
));
$st = KloxoBackupJob::status('client-armcath');
check(empty($st['running']) && !empty($st['interrupted']),
	'a dead pid is interrupted, including when the account is given as client-armcath');

KloxoBackupJob::write('armcath', array(
	'kind' => 'extract',
	'stage' => 'doing',
	'text' => 'Reading backup...',
	'pid' => getmypid(),
));
$st = KloxoBackupJob::status('armcath');
check(!empty($st['running']) && ($st['text'] ?? '') === 'Reading backup...',
	'opening the archive is a running extract, not a finished restore');

KloxoBackupJob::finish('armcath', 'ready', 'Backup opened.');
$st = KloxoBackupJob::status('armcath');
check(empty($st['running']) && ($st['stage'] ?? '') === 'ready',
	'after the archive is opened the job is ready and the wait can end');

KloxoBackupJob::finish('armcath', 'done', 'done');
$st = KloxoBackupJob::status('armcath');
check(empty($st['running']) && ($st['stage'] ?? '') === 'done', 'a finished restore is not running');

check(KloxoBackupJob::status('../etc')['ok'] === false, 'a bad account name is refused');
check(KloxoBackupJob::pidAlive(getmypid()) === true, 'this process is alive');
check(KloxoBackupJob::pidAlive(999999) === false, 'a missing pid is not alive');

KloxoBackupJob::beginRestore('armcath', 'site.tgz', 80 * 1024 * 1024);
$st = KloxoBackupJob::status('armcath');
check(!empty($st['running']) && ($st['step'] ?? '') === 'extract' && (int) ($st['eta'] ?? 0) > 0,
	'a restore that has been started but has no pid yet is still running, with a remaining-time estimate');
KloxoBackupJob::progress('armcath', 'databases', 'armcath_fc', 1, 2);
KloxoBackupJob::touch('armcath', getmypid());
$st = KloxoBackupJob::status('armcath');
check(!empty($st['running']) && ($st['step'] ?? '') === 'databases'
	&& str_contains((string) ($st['text'] ?? ''), 'armcath_fc')
	&& (int) ($st['percent'] ?? 0) > 25
	&& is_array($st['steps'] ?? null) && count($st['steps']) === 8,
	'the job reports the current restore step, percent and the step list');
$doing = 0;
foreach (($st['steps'] ?? array()) as $row) {
	if (($row['state'] ?? '') === 'doing') {
		$doing++;
	}
}
check($doing === 1 && (($st['steps'][3]['id'] ?? '') === 'databases'),
	'exactly one restore step is marked as the one in progress');

echo "== endpoint and restore wiring\n";
$ep = (string) file_get_contents($doc . '/theme/lbin/backup-status.php');
check(str_contains($ep, 'initProgram()') && str_contains($ep, 'isAdmin')
	&& str_contains($ep, 'KloxoBackupJob::status'),
	'status endpoint requires a login and scopes the account');
$lib = (string) file_get_contents($doc . '/lib/html/lxbackuplib.php');
check(str_contains($lib, "KloxoBackupJob::write") && str_contains($lib, "'kind' => 'extract'")
	&& str_contains($lib, "KloxoBackupJob::finish(\$account, 'ready'"),
	'opening a backup writes and then clears the extract job');
check(str_contains($lib, "KloxoBackupJob::touch(\$name") && str_contains($lib, 'restoreAccountInProcess')
	&& str_contains($lib, 'function startRestorephp')
	&& str_contains($lib, 'KloxoBackup::launchRestoreNow'),
	'Finish starts restore in the background and the worker updates the job pid');
$js = (string) file_get_contents($doc . '/theme/js/kloxo-busy.js');
check(str_contains($js, 'backup-status.php') && str_contains($js, 'kloxo-backup-watch')
	&& str_contains($js, 'function pollJob'),
	'the busy modal polls the server job instead of trusting the overlay alone');
check(str_contains($js, "st.kind === 'restore'") && str_contains($js, 'forceClearBusy'),
	'a background restore does not keep a blocking modal over the panel');
$prog = (string) file_get_contents($doc . '/theme/js/kloxo-restore-progress.js');
check(str_contains($prog, 'backup-status.php') && str_contains($prog, 'kloxo-restore-progress')
	&& str_contains($prog, 'remaining') && str_contains($prog, 'You can leave this page'),
	'the Backup page shows the current restore step and remaining time, and lets the user leave');
$html = (string) file_get_contents($doc . '/theme/htmllib.php');
check(str_contains($html, 'kloxo-restore-progress.js'),
	'every panel page loads the restore progress script');
$cli = (string) file_get_contents($root . '/kloxo/bin/common/restore.php');
check(str_contains($cli, 'KloxoBackupJob::live') && str_contains($cli, 'KloxoBackupJob::finish'),
	'the background restore script writes each step and the final result');

foreach (glob($tmp . '/*') ?: array() as $f) {
	@unlink($f);
}
@rmdir($tmp);
KloxoBackupJob::$dirOverride = '';

printf("\n%d passed, %d failed\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
