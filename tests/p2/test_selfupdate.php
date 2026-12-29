<?php
/**
 * Panel self-update (KloxoSelfUpdate, bin/kloxo-selfupdate): version compare, repository check against a REAL
 * temporary git repo, background job state machine with a FAKE runner (no systemd-run, no kloxocp upcp run),
 * acknowledge, automatic mode (on/off, failed target is not retried), stale job detection, source invariants.
 */
declare(strict_types=1);

$repo = dirname(__DIR__, 2);
require $repo . '/kloxo/httpdocs/lib/php/kloxo_selfupdate.php';

$fail = 0;
function check(bool $c, string $d): void
{
	global $fail;
	printf("  %s %s\n", $c ? 'ok  ' : 'FAIL', $d);
	if (!$c) {
		$fail++;
	}
}

function sh(array $argv, ?string $cwd = null): void
{
	$p = proc_open($argv, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd);
	stream_get_contents($pipes[1]);
	stream_get_contents($pipes[2]);
	proc_close($p);
}

// ---- version compare
check(KloxoSelfUpdate::isNewer('10.1-2026121101', '10.1-2026121005'), 'newer stamp is newer');
check(!KloxoSelfUpdate::isNewer('10.1-2026121005', '10.1-2026121005'), 'equal is not newer');
check(!KloxoSelfUpdate::isNewer('10.1-2026121004', '10.1-2026121005'), 'older is not newer');
check(KloxoSelfUpdate::isNewer('10.2-2026010101', '10.1-2026121005'), 'higher release wins over stamp');
check(!KloxoSelfUpdate::isNewer('garbage', '10.1-2026121005'), 'garbage remote is never newer');
check(!KloxoSelfUpdate::isNewer('10.1-2026121005; rm -rf /', '10.1-2026121005'), 'injection in the version is rejected');

check(!KloxoSelfUpdate::isMajorChange('10.1-2026121005', '10.1-2026121101'), 'same release, newer stamp = minor');
check(KloxoSelfUpdate::isMajorChange('10.1-2026121005', '10.2-2026121101'), 'release 10.1 -> 10.2 = major');
check(KloxoSelfUpdate::isMajorChange('10.1-2026121005', '11.0-2027010101'), 'release 10.1 -> 11.0 = major');

// ---- sandbox: program root + a git "origin" and a clone
$tmp = sys_get_temp_dir() . '/kcp-su-' . getmypid();
@mkdir($tmp . '/prog/bin', 0755, true);
@mkdir($tmp . '/prog/httpdocs', 0755, true);
file_put_contents($tmp . '/prog/bin/kloxoversion', "10.1-2026121005\n");
$origin = $tmp . '/origin';
$clone = $tmp . '/clone';
@mkdir($origin . '/kloxo/bin', 0755, true);
file_put_contents($origin . '/kloxo/bin/kloxoversion', "10.1-2026121005\n");
file_put_contents($origin . '/kloxo/bin/kloxocp', "#!/bin/sh\n");
$g = ['git', '-c', 'user.email=t@t', '-c', 'user.name=t', '-c', 'commit.gpgsign=false'];
sh(['git', 'init', '-q', '-b', 'main'], $origin);
sh(array_merge($g, ['add', '.']), $origin);
sh(array_merge($g, ['commit', '-q', '-m', 'one']), $origin);
sh(['git', 'clone', '-q', $origin, $clone]);

KloxoSelfUpdate::$rootOverride = $tmp . '/prog';
KloxoSelfUpdate::$srcOverride = $clone;
KloxoSelfUpdate::$rootUserOverride = true;
KloxoSelfUpdate::$now = 1000000;

$r = KloxoSelfUpdate::check();
check($r['ok'] === true && $r['latest'] === '10.1-2026121005' && $r['available'] === false, 'check (real git): same version -> no update');
check(is_file($tmp . '/prog/var/update/state.json') && (fileperms($tmp . '/prog/var/update/state.json') & 0777) === 0644, 'state.json written 0644');

file_put_contents($origin . '/kloxo/bin/kloxoversion', "10.1-2026121101\n");
sh(array_merge($g, ['commit', '-q', '-am', 'two']), $origin);
$r = KloxoSelfUpdate::check();
check($r['ok'] === true && $r['latest'] === '10.1-2026121101' && $r['available'] === true, 'check (real git): newer version on origin/main is found');
check(trim((string) file_get_contents($tmp . '/prog/bin/kloxoversion')) === '10.1-2026121005', 'check does not change the installed tree');

KloxoSelfUpdate::$srcOverride = $tmp . '/nope';
$r = KloxoSelfUpdate::check();
check($r['ok'] === false && $r['check_error'] !== '', 'no checkout -> clear error reported');
KloxoSelfUpdate::$srcOverride = $clone;

// ---- start / job with a fake runner
$calls = [];
$mode = 'ok';
KloxoSelfUpdate::$runner = static function (array $argv, int $t) use (&$calls, &$mode, $tmp): array {
	$calls[] = $argv;
	if (str_ends_with($argv[0], 'systemd-run')) {
		return ['code' => 0, 'out' => 'Running as unit: x', 'err' => ''];
	}
	if (str_contains(implode(' ', $argv), 'kloxocp') && in_array('rollback', $argv, true)) {
		return ['code' => 0, 'out' => json_encode(['stamp' => 'x']), 'err' => ''];
	}
	if (str_contains(implode(' ', $argv), 'kloxocp') && in_array('upcp', $argv, true)) {
		if ($mode === 'ok') {
			file_put_contents($tmp . '/prog/bin/kloxoversion', "10.1-2026121101\n");
			return ['code' => 0, 'out' => json_encode(['ok' => true, 'rolled_back' => false, 'from_version' => '10.1-2026121005', 'to_version' => '10.1-2026121101']), 'err' => ''];
		}
		if ($mode === 'rollback') {
			return ['code' => 1, 'out' => json_encode(['ok' => false, 'rolled_back' => true, 'error' => 'kloxo-web is not active after the restart']), 'err' => ''];
		}
		return ['code' => 1, 'out' => '', 'err' => "error: update failed: disk full\n"];
	}
	// git: use the real thing
	$p = proc_open($argv, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
	$o = stream_get_contents($pipes[1]);
	$e = stream_get_contents($pipes[2]);
	return ['code' => proc_close($p), 'out' => (string) $o, 'err' => (string) $e];
};

$r = KloxoSelfUpdate::start('manual');
check($r['ok'] === true && $r['from'] === '10.1-2026121005' && $r['to'] === '10.1-2026121101', 'start returns from/to');
$sd = null;
foreach ($calls as $c) {
	if (str_ends_with($c[0], 'systemd-run')) {
		$sd = $c;
	}
}
check($sd !== null && in_array('--no-block', $sd, true) && in_array('--collect', $sd, true) && in_array('run', $sd, true)
	&& in_array($tmp . '/prog/bin/kloxo-selfupdate', $sd, true), 'job is launched detached through systemd-run (argv array)');
$s = KloxoSelfUpdate::status();
check($s['job']['state'] === 'running' && $s['job']['acked'] === false, 'state is running right after start');
check(KloxoSelfUpdate::start()['ok'] === false, 'a second start while running is refused');

// The detached job itself
file_put_contents($tmp . '/prog/var/update/job.lock', '');
$h = fopen($tmp . '/prog/var/update/job.lock', 'c');
flock($h, LOCK_EX | LOCK_NB);
$s = KloxoSelfUpdate::status();
check($s['job']['state'] === 'running' && $s['needs_ack'] === false, 'lock held -> still running, nothing to acknowledge');
file_put_contents($tmp . '/prog/bin/kloxoversion', "10.1-2026121101\n");
$s = KloxoSelfUpdate::status();
check($s['job']['state'] === 'running' && $s['installed'] === '10.1-2026121101', 'version file written while the lock is held stays running (restart is not finished)');
flock($h, LOCK_UN);
fclose($h);
KloxoSelfUpdate::$now = 1000000 + 200; // lock free, past the spawn grace
$s = KloxoSelfUpdate::status();
check($s['job']['state'] === 'done' && $s['job']['ok'] === true && $s['installed'] === '10.1-2026121101', 'lock free and installed at job.to is finished even if the job could not save done');
file_put_contents($tmp . '/prog/bin/kloxoversion', "10.1-2026121005\n");
KloxoSelfUpdate::$now = 1000000 + 5000; // lock free and old -> the process died
$s = KloxoSelfUpdate::status();
check($s['job']['state'] === 'done' && $s['job']['ok'] === false && $s['needs_ack'] === true, 'dead job (no lock, old) is reported as failed, needs ack');
KloxoSelfUpdate::$now = 1000000;

$code = KloxoSelfUpdate::runJob();
$s = KloxoSelfUpdate::status();
check($code === 0 && $s['job']['state'] === 'done' && $s['job']['ok'] === true, 'runJob success -> done/ok');
check($s['job']['from'] === '10.1-2026121005' && $s['job']['to'] === '10.1-2026121101' && $s['installed'] === '10.1-2026121101', 'from/to recorded, installed version updated');
check($s['needs_ack'] === true && $s['available'] === false, 'result waits for acknowledgement; no longer "available"');
$upcp = null;
foreach ($calls as $c) {
	if (in_array('upcp', $c, true)) {
		$upcp = $c;
	}
}
check($upcp !== null && in_array('--yes', $upcp, true) && in_array('--json', $upcp, true), 'runs kloxocp upcp --yes --json');

$r = KloxoSelfUpdate::ack();
$s = KloxoSelfUpdate::status();
check($r['ok'] === true && $s['needs_ack'] === false && $s['job']['acked'] === true && $s['job']['to'] === '10.1-2026121101', 'ack clears the notice, keeps the result');
KloxoSelfUpdate::$rootUserOverride = false;
check(KloxoSelfUpdate::ack()['ok'] === false && KloxoSelfUpdate::start()['ok'] === false && KloxoSelfUpdate::check()['ok'] === false, 'non-root cannot ack/start/check');
KloxoSelfUpdate::$rootUserOverride = true;

// ---- failure with rollback; automatic mode
file_put_contents($tmp . '/prog/bin/kloxoversion', "10.1-2026121005\n");
file_put_contents($origin . '/kloxo/bin/kloxoversion', "10.1-2026121201\n");
sh(array_merge($g, ['commit', '-q', '-am', 'three']), $origin);
$mode = 'rollback';
KloxoSelfUpdate::setAuto(true);
$r = KloxoSelfUpdate::auto();
check(($r['action'] ?? '') === 'started', 'auto: update available + auto on -> started');
KloxoSelfUpdate::runJob();
$s = KloxoSelfUpdate::status();
check($s['job']['ok'] === false && $s['job']['rolled_back'] === true && $s['job']['to'] === '10.1-2026121201'
	&& str_contains($s['job']['error'], 'kloxo-web'), 'rollback recorded with the error and the version that was tried');
check(trim((string) file_get_contents($tmp . '/prog/bin/kloxoversion')) === '10.1-2026121005' && $s['installed'] === '10.1-2026121005', 'installed version stays the old one');
KloxoSelfUpdate::ack();
$n = count($calls);
$r = KloxoSelfUpdate::auto();
check(str_contains((string) ($r['action'] ?? ''), 'already failed'), 'auto does not retry a target that failed');
$started = 0;
foreach (array_slice($calls, $n) as $c) {
	if (str_ends_with($c[0], 'systemd-run')) {
		$started++;
	}
}
check($started === 0, 'no job was started by that auto run');
file_put_contents($origin . '/kloxo/bin/kloxoversion', "10.1-2026121202\n");
sh(array_merge($g, ['commit', '-q', '-am', 'four']), $origin);
$mode = 'fail';
$r = KloxoSelfUpdate::auto();
check(($r['action'] ?? '') === 'started', 'a newer target than the failed one is tried');
KloxoSelfUpdate::runJob();
$s = KloxoSelfUpdate::status();
check($s['job']['ok'] === false && $s['job']['rolled_back'] === false && str_contains($s['job']['error'], 'disk full'), 'failure without rollback keeps the stderr text');
check(($r = KloxoSelfUpdate::auto()) && str_starts_with((string) $r['action'], 'skipped'), 'auto skips while that failure is unacknowledged / failed');
KloxoSelfUpdate::ack();

KloxoSelfUpdate::setAuto(false);
file_put_contents($origin . '/kloxo/bin/kloxoversion', "10.1-2026121203\n");
sh(array_merge($g, ['commit', '-q', '-am', 'five']), $origin);
$r = KloxoSelfUpdate::auto();
check(str_contains((string) ($r['action'] ?? ''), 'check only') && $r['available'] === true && $r['job']['state'] !== 'running', 'auto off: checks, never starts');
check(KloxoSelfUpdate::status()['auto'] === false, 'status reports automatic updates off');

// major update: never started by the nightly run, still allowed by hand
KloxoSelfUpdate::setAuto(true);
file_put_contents($tmp . '/prog/bin/kloxoversion', "10.1-2026121203\n");
file_put_contents($origin . '/kloxo/bin/kloxoversion', "10.2-2027010101\n");
sh(array_merge($g, ['commit', '-q', '-am', 'six']), $origin);
$n = count($calls);
$r = KloxoSelfUpdate::auto();
check(str_contains((string) ($r['action'] ?? ''), 'major update') && $r['available'] === true && $r['major'] === true, 'auto on + major update: reported as major, not started');
$started = 0;
foreach (array_slice($calls, $n) as $c) {
	if (str_ends_with($c[0], 'systemd-run')) {
		$started++;
	}
}
check($started === 0 && KloxoSelfUpdate::status()['job']['state'] !== 'running', 'no job for a major update');
check(KloxoSelfUpdate::status()['major'] === true, 'status carries major=true for the Update page');
$mode = 'ok';
$r = KloxoSelfUpdate::start('manual');
check($r['ok'] === true && $r['to'] === '10.2-2027010101', 'Update Now (manual) does start the major update');
KloxoSelfUpdate::runJob();
KloxoSelfUpdate::ack();

// up to date -> start refuses
file_put_contents($tmp . '/prog/bin/kloxoversion', "10.2-2027010101\n");
$r = KloxoSelfUpdate::start();
check($r['ok'] === false && !empty($r['uptodate']), 'start when up to date says so');

// ---- source invariants
$src = file_get_contents($repo . '/kloxo/httpdocs/lib/php/kloxo_selfupdate.php');
check(!preg_match('/\b(shell_exec|exec|system|passthru|popen)\s*\(/', $src), 'no shell string helpers in KloxoSelfUpdate');
check(str_contains($src, "'--no-block'") && str_contains($src, "'--collect'"), 'job is detached (systemd-run --no-block --collect)');
$ep = file_get_contents($repo . '/kloxo/httpdocs/theme/lbin/update-status.php');
check(str_contains($ep, 'isAdmin()') && str_contains($ep, 'isCSRFTokenMatch()') && str_contains($ep, "[KloxoSelfUpdate', 'ack']") || str_contains($ep, "'KloxoSelfUpdate', 'ack'"), 'endpoint: admin only, CSRF on ack, ack goes through the backend');
check(str_contains($ep, ', false)'), 'endpoint: no local fallback for the backend call');
$js = file_get_contents($repo . '/kloxo/httpdocs/theme/js/kloxo-update-notice.js');
check(!str_contains($js, 'innerHTML') && str_contains($js, 'KloxoToast.show') && str_contains($js, 'sticky: true')
	&& str_contains($js, "closeLabel: 'Close'") && !str_contains($js, 'Acknowledge') && !str_contains($js, 'kloxo-un-back'),
	'JS: result is a sticky toast with Close, no acknowledge modal');
check(str_contains($js, 'function hideProgressStatus') && str_contains($js, 'hideProgressStatus();'),
	'JS: the Close toast hides the leftover Updating status toast');
check(str_contains($js, 'function onUpdatePage') && str_contains($js, 'if (onUpdatePage())') && str_contains($js, 'removeBanner();'),
	'JS: the Update page does not repeat the running update in a second banner');
check(str_contains(file_get_contents($repo . '/kloxo/httpdocs/theme/htmllib.php'), "\$cgi_frm_smessage === 'update_started'")
	&& str_contains(file_get_contents($repo . '/kloxo/httpdocs/theme/htmllib.php'), "\$ust['job']['state'] === 'running'"),
	'a finished update does not reprint the Updating status toast from the leftover URL');
$toastJs = file_get_contents($repo . '/kloxo/httpdocs/theme/js/kloxo-toast.js');
check(str_contains($toastJs, 'opts.sticky') && str_contains($toastJs, 'kloxo-toast-close') && str_contains($toastJs, 'if (!sticky)'),
	'toast helper can stay until Close is pressed');
check(str_contains($ep, "\$view['token'] = ") && str_contains($ep, 'getCSRFToken()'), 'endpoint: GET hands the admin the current CSRF token');
check(str_contains($ep, "'checked_at'") && str_contains($ep, "'check_error'") && str_contains($ep, "'major'") && str_contains($ep, "'auto'"), 'endpoint: Update page poll fields (checked_at, error, major, auto)');
check(str_contains($ep, 'Lxupdate::rollbackSnapshots') && str_contains($ep, 'lxupdatelib.php'), 'endpoint: poll lists rollback snapshots the same way as the Update page');
check(str_contains($src, 'clearstatcache(true, $f)') && str_contains($src, 'clearstatcache(true, $lock)'), 'status() drops the PHP stat cache so a Check redirect reads the file the backend just wrote');
check(str_contains($js, 'freshToken = j.token') && str_contains($js, "res.j.error !== 'refused'") && str_contains($js, 'postAck(freshToken)'), 'JS: ack uses the polled token and retries once on a refused token');
check(str_contains($js, 'function backendMiss') && str_contains($js, 'tries < 5') && str_contains($ep, "fsockopen('127.0.0.1', 7776") && str_contains($ep, 'for ($try = 0; $try < 8; $try++)'), 'Close retries while kloxo-backend is still starting after the update');
check(str_contains(file_get_contents($repo . '/kloxo/bin/kloxocp'), 'function waitBackendReady') && str_contains(file_get_contents($repo . '/kloxo/bin/kloxocp'), "fsockopen('127.0.0.1', 7776"), 'upcp waits until kloxo-backend is listening before the update is marked done');
check(str_contains(file_get_contents($repo . '/kloxo/httpdocs/theme/htmllib.php'), 'kloxo-update-notice.js'), 'JS is printed on panel pages');
check(str_contains(file_get_contents($repo . '/kloxo/init/kloxo-selfupdate.service'), 'kloxo-selfupdate auto')
	&& str_contains(file_get_contents($repo . '/kloxo/init/kloxo-selfupdate.timer'), 'OnCalendar=*-*-* 03:30:00'), 'systemd service + nightly timer shipped');
check(str_contains(file_get_contents($repo . '/install.sh'), 'install_selfupdate_timer'), 'install.sh installs the timer');

$ul = file_get_contents($repo . '/kloxo/httpdocs/driver/pserver/lxupdatelib.php');
check(str_contains($ul, '"Check For Update"') && !str_contains($ul, 'Check Now') && str_contains($ul, "'label' => 'Update Now'") && str_contains($ul, '__v_extra_buttons'), 'Update page: Check For Update + Update Now in the form (Atlas shows Update Now when a version is waiting)');
check(str_contains($ul, '$__desc_installnow') && str_contains(file_get_contents($repo . '/kloxo/httpdocs/theme/coredisplaylib.php'), '__v_extra_buttons'), 'Update Now is a declared form variable (security_check allows it)');
check(str_contains($ul, "selfUpdateCall('check')") && str_contains($ul, "selfUpdateCall('start', array('manual'))") && str_contains($ul, "redirectBack('update_autosaved'"), 'Check only checks; Update Now starts; Nightly saves on its own');
check(str_contains($ul, "selfUpdateCall('startRollback'") && str_contains($ul, '$__desc_rollbackstamp') && str_contains($ul, 'frm_lxupdate_c_rollbacknow'), 'Update page can post a selected rollback stamp through the backend');

// ---- rollback list + start
KloxoSelfUpdate::$rootOverride = $tmp . '/prog';
KloxoSelfUpdate::$rootUserOverride = true;
$snapRoot = $tmp . '/prog/var/backups/kloxocp';
foreach ([
	['20261201010101000', '10.1-2026120101', '2026-12-01T01:01:01+00:00'],
	['20261202020202000', '10.1-2026120201', '2026-12-02T02:02:02+00:00'],
	['20261203030303000', '10.1-2026120301', '2026-12-03T03:03:03+00:00'],
	['20261204040404000', '10.1-2026120401', '2026-12-04T04:04:04+00:00'],
	['20261205050505000', '10.2-2026120501', '2026-12-05T05:05:05+00:00'],
] as $row) {
	@mkdir($snapRoot . '/' . $row[0], 0755, true);
	file_put_contents($snapRoot . '/' . $row[0] . '/MANIFEST.json', json_encode([
		'stamp' => $row[0], 'version' => $row[1], 'release' => explode('-', $row[1], 2)[0], 'created_utc' => $row[2],
	]));
}
file_put_contents($tmp . '/prog/bin/kloxoversion', "10.2-2026120501\n");
$list = KloxoSelfUpdate::snapshots();
check(count($list) === 2, 'rollback list keeps 1 minor of 10.2 and 1 major 10.1');
check(($list[0]['version'] ?? '') === '10.2-2026120501' && ($list[0]['kind'] ?? '') === 'minor', 'newest rollback row is the current-release snapshot');
check(($list[1]['version'] ?? '') === '10.1-2026120401' && ($list[1]['kind'] ?? '') === 'major', 'major rollback row is the newest previous release');
check(($list[0]['created'] ?? '') !== '' && ($list[1]['created'] ?? '') !== '', 'each rollback row has a date');
$bad = KloxoSelfUpdate::startRollback('../etc');
check($bad['ok'] === false, 'rollback refuses a bad stamp');
$miss = KloxoSelfUpdate::startRollback('20261201010101000');
check($miss['ok'] === false, 'rollback refuses a snapshot that is no longer kept');
$n = count($calls);
$go = KloxoSelfUpdate::startRollback('20261204040404000');
check($go['ok'] === true && $go['to'] === '10.1-2026120401', 'startRollback accepts a kept stamp');
$rb = null;
foreach (array_slice($calls, $n) as $c) {
	if (str_ends_with($c[0], 'systemd-run')) {
		$rb = $c;
	}
}
check(is_array($rb) && in_array('rollback-run', $rb, true) && in_array('--stamp=20261204040404000', $rb, true), 'rollback job is detached with the chosen stamp');
KloxoSelfUpdate::$runner = static function (array $argv, int $t) use ($tmp): array {
	if (str_contains(implode(' ', $argv), 'kloxocp') && in_array('rollback', $argv, true)) {
		file_put_contents($tmp . '/prog/bin/kloxoversion', "10.1-2026120401\n");
		return ['code' => 0, 'out' => json_encode(['stamp' => '20261204040404000']), 'err' => ''];
	}
	return ['code' => 0, 'out' => '', 'err' => ''];
};
check(KloxoSelfUpdate::runRollback('20261204040404000') === 0, 'runRollback restores the chosen panel version');
$s = KloxoSelfUpdate::status();
check($s['job']['ok'] === true && $s['job']['trigger'] === 'rollback' && $s['installed'] === '10.1-2026120401', 'rollback job is recorded as done');

// cleanup
sh(['rm', '-rf', $tmp]);
echo $fail === 0 ? "PASS\n" : "FAILED: $fail\n";
exit($fail === 0 ? 0 : 1);
