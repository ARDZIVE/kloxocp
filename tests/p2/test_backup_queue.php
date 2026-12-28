<?php
/**
 * Schedule Backup queue: one job per account, load gate, second schedule refused.
 * Fake load and backup runner. NOT covered: a live backup.php, cron, watchdog,
 * kloxo-backend, or the email actually leaving the server.
 * php-cli only.
 */
declare(strict_types=1);

$pass = 0;
$fail = 0;
function check(bool $cond, string $d, string $x = ''): void
{
	global $pass, $fail;
	if ($cond) {
		$pass++;
		printf("  ok   %s\n", $d);
		return;
	}
	$fail++;
	printf("  FAIL %s\n", $d);
	if ($x !== '') {
		printf("       %s\n", $x);
	}
}

$repo = dirname(__DIR__, 2);
$doc = $repo . '/kloxo/httpdocs';
require $doc . '/lib/php/kloxo_backup.php';
require $doc . '/lib/php/kloxo_backup_job.php';
require $doc . '/lib/php/kloxo_backup_queue.php';

$tmp = sys_get_temp_dir() . '/kloxo-bakq-' . getmypid();
@mkdir($tmp, 0750, true);
KloxoBackupQueue::$dirOverride = $tmp;
KloxoBackupJob::$dirOverride = $tmp . '/jobs';
@mkdir(KloxoBackupJob::$dirOverride, 0750, true);

$now = 1_700_000_000;
KloxoBackupQueue::$nowProbe = static function () use (&$now): int {
	return $now;
};
KloxoBackupQueue::$cpuProbe = static function (): int {
	return 2;
};
$load = 0.2;
KloxoBackupQueue::$loadProbe = static function () use (&$load): float {
	return $load;
};
$ran = array();
KloxoBackupQueue::$runBackup = static function (array $job) use (&$ran): string {
	$ran[] = (string) ($job['account'] ?? '');
	return 'done';
};
$kicked = 0;
KloxoBackupQueue::$kickProbe = static function () use (&$kicked): void {
	$kicked++;
};

echo "== schedule and refuse a second job\n";
KloxoBackupQueue::schedule('client', 'admin', 'kloxo-admin', array('backup_to_file_f' => 'kloxo-admin'));
check(KloxoBackupQueue::isPending('admin'), 'admin schedule is pending');
check(str_contains(KloxoBackupQueue::pendingMessage('admin'), 'scheduled backup will be done shortly'),
	'pending message says the backup will run shortly during the day');
$again = false;
try {
	KloxoBackupQueue::schedule('client', 'admin', 'kloxo-admin-2');
} catch (Throwable $e) {
	$again = str_contains($e->getMessage(), 'scheduled backup');
}
check($again, 'a second schedule for the same account is refused');
KloxoBackupQueue::schedule('client', 'alice', 'kloxo-alice');
check(KloxoBackupQueue::isPending('alice'), 'a client schedule is pending');

echo "== load gate\n";
$load = 9.0;
check(!KloxoBackupQueue::loadAllows(60), 'high load waits');
check(KloxoBackupQueue::processDue() === '', 'high load does not start the backup');
check(KloxoBackupQueue::isPending('admin') && $ran === array(), 'queued jobs stay queued while the load is high');
$load = 1.0;
check(KloxoBackupQueue::loadAllows(60), 'load below the CPU count may start');
$now += 5 * 3600;
$load = 2.5;
check(KloxoBackupQueue::loadAllows(5 * 3600), 'after four hours a moderate load may start');
$now = 1_700_000_000 + 9 * 3600;
$load = 40.0;
check(KloxoBackupQueue::loadAllows(9 * 3600), 'after eight hours the backup starts even if the load is high');

echo "== worker runs one job and clears it\n";
$now = 1_700_000_000;
$load = 0.4;
$first = KloxoBackupQueue::processDue();
check($first === 'admin' && $ran === array('admin'), 'oldest job runs first', $first);
check(!KloxoBackupQueue::isPending('admin'), 'finished job is cleared so the button can be used again');
check(KloxoBackupQueue::isPending('alice'), 'the other account stays queued');
$second = KloxoBackupQueue::processDue();
check($second === 'alice' && $ran === array('admin', 'alice'), 'the next pass runs the other account');

echo "== status and sources\n";
KloxoBackupQueue::schedule('client', 'bob', 'kloxo-bob');
$st = KloxoBackupJob::status('bob');
check(!empty($st['scheduled']) && empty($st['running']) && str_contains((string) ($st['text'] ?? ''), 'shortly'),
	'status reports a scheduled backup without calling it running');
$src = (string) file_get_contents($doc . '/lib/html/lxbackuplib.php');
$ui = (string) file_get_contents($doc . '/theme/js/atlas.js');
$css = (string) file_get_contents($doc . '/theme/css/atlas.css');
$cron = (string) file_get_contents($repo . '/kloxo/file/cron/kloxo-backup-queue');
$worker = (string) file_get_contents($repo . '/kloxo/bin/common/backup-queue.php');
$mail = (string) file_get_contents($repo . '/kloxo/bin/common/backup.php');
check(str_contains($src, "'Schedule Backup'")
	&& str_contains($src, 'KloxoBackupQueue::schedule')
	&& !str_contains($src, "'Backup Now'"),
	'Backup / Restore form says Schedule Backup');
check(str_contains($ui, 'Schedule backup') && str_contains($ui, 'btn.disabled = busy'),
	'Atlas disables the button while a backup is scheduled');
check(str_contains($css, '.bk-backup .bk-form div[style*="background:#eee" i] > input[type="submit"]:disabled')
	&& str_contains($css, 'max-width: 100%') && str_contains($css, 'white-space: normal'),
	'the disabled Schedule Backup label stays inside the card and wraps');
check(str_contains($cron, 'backup-queue.php') && str_contains($worker, 'processDue'),
	'cron worker drains the queue');
check(str_contains($src, 'lx_mail') && str_contains($src, 'contactemail')
	&& str_contains($mail, 'contactemail'),
	'a finished backup emails the account address');
check(str_contains((string) file_get_contents($repo . '/install.sh'), 'kloxo-backup-queue'),
	'install writes the backup queue cron');
$wd = (string) file_get_contents($doc . '/lib/php/kloxo_watchdog.php');
check(str_contains($wd, 'runBackupQueue') && str_contains($wd, 'systemd-run')
	&& str_contains($wd, '--no-block') && str_contains($wd, 'backup-queue.php'),
	'watchdog starts the backup queue worker without waiting for the backup');

foreach (glob($tmp . '/*') ?: array() as $f) {
	if (is_file($f)) {
		@unlink($f);
	}
}
foreach (glob($tmp . '/jobs/*') ?: array() as $f) {
	@unlink($f);
}
@rmdir($tmp . '/jobs');
@rmdir($tmp);

printf("\n%d ok, %d fail\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
