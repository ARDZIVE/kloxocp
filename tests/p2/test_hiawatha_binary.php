<?php
/**
 * Panel web server binary: where it lives (KloxoHiawatha), and the watchdog rules
 * that would have caught the 2026-12-05 outage (kloxo-web crash-looping with
 * status 203/EXEC for days because the host-built binary was gone, unnoticed
 * because the watchdog skipped `activating` units).
 * Runs the real KloxoWatchdog against a fake systemd/clock/mailer. php-cli only.
 * NOT covered: real systemd as root, a real install-hiawatha rebuild, systemd-run.
 */
declare(strict_types=1);

$pass = 0;
$fail = 0;
function ok(string $d): void { global $pass; $pass++; printf("  ok   %s\n", $d); }
function bad(string $d, string $x = ''): void
{
	global $fail;
	$fail++;
	printf("  FAIL %s\n", $d);
	if ($x !== '') {
		printf("       %s\n", $x);
	}
}
function check(bool $cond, string $d, string $x = ''): void { $cond ? ok($d) : bad($d, $x); }

$repo = dirname(__DIR__, 2);
require $repo . '/kloxo/httpdocs/lib/php/kloxo_hiawatha.php';
require $repo . '/kloxo/httpdocs/lib/php/kloxo_watchdog.php';

$tmp = sys_get_temp_dir() . '/kloxo-hiawatha-test-' . getmypid();
@mkdir($tmp, 0755, true);
putenv('KLOXO_VAR_LIB=' . $tmp);

function mkroot(string $tmp, string $name): string
{
	$r = $tmp . '/' . $name;
	foreach (['etc/conf', 'etc/slavedb', 'log', 'init', 'bin/install'] as $d) {
		@mkdir($r . '/' . $d, 0755, true);
	}
	file_put_contents($r . '/etc/conf/watchdog.json', json_encode(['max_restarts' => 3, 'window' => 1800, 'notify' => 'ops@example.com']));

	return $r;
}
function exe(string $path): void
{
	@mkdir(dirname($path), 0755, true);
	file_put_contents($path, "#!/bin/sh\nexit 0\n");
	chmod($path, 0755);
}

// ---- KloxoHiawatha: lookup rules
$lib = $tmp . '/lib';
@mkdir($lib, 0755, true);
putenv('KLOXO_HIAWATHA_LIB_DIR=' . $lib);
$r1 = mkroot($tmp, 'h1');
check(KloxoHiawatha::binaryPath() === $lib . '/kloxo-hiawatha', 'KLOXO_HIAWATHA_LIB_DIR moves the binary path');
check(KloxoHiawatha::missing($r1) && KloxoHiawatha::binary($r1) === '', 'no binary anywhere: missing');
exe($r1 . '/init/kloxo-hiawatha');
check(KloxoHiawatha::binary($r1) === $r1 . '/init/kloxo-hiawatha' && !KloxoHiawatha::missing($r1), 'old in-tree binary still counts (install-hiawatha migrates it)');
exe($lib . '/kloxo-hiawatha');
check(KloxoHiawatha::binary($r1) === $lib . '/kloxo-hiawatha', 'the lib dir wins over the in-tree file');
unlink($lib . '/kloxo-hiawatha');
unlink($r1 . '/init/kloxo-hiawatha');
symlink($lib . '/kloxo-hiawatha', $r1 . '/init/kloxo-hiawatha');
check(KloxoHiawatha::missing($r1), 'a dangling init/kloxo-hiawatha symlink is missing (that is what 203/EXEC means)');
exe($lib . '/kloxo-hiawatha');
check(!KloxoHiawatha::missing($r1) && KloxoHiawatha::binary($r1) === $lib . '/kloxo-hiawatha', 'symlink resolves once the real file exists');
chmod($lib . '/kloxo-hiawatha', 0644);
unlink($r1 . '/init/kloxo-hiawatha');
check(KloxoHiawatha::missing($r1), 'a non-executable file is missing');
chmod($lib . '/kloxo-hiawatha', 0755);
foreach (['relative/dir', '/a/../b', ''] as $bad) {
	putenv('KLOXO_HIAWATHA_LIB_DIR=' . $bad);
	check(KloxoHiawatha::libDir() === KloxoHiawatha::LIB_DIR, 'unsafe KLOXO_HIAWATHA_LIB_DIR "' . $bad . '" is ignored');
}
putenv('KLOXO_HIAWATHA_LIB_DIR=' . $lib);

/** Fake systemd: kloxo-web only, with the properties the crash-loop rule reads. */
final class Fake
{
	/** @var array<string,string> */
	public array $web = ['LoadState' => 'loaded', 'ActiveState' => 'active', 'SubState' => 'running', 'UnitFileState' => 'enabled',
		'NRestarts' => '0', 'Result' => 'success', 'ExecMainStatus' => '0'];
	/** @var array<int,bool> */
	public array $ports = [7778 => true];
	/** @var list<list<string>> */
	public array $argvs = [];
	/** @var list<array{string,string,string}> */
	public array $mails = [];
	/** @var list<string> */
	public array $log = [];
	public int $now = 1800000000;
	public bool $runWorks = true;

	public function run(array $argv, int $s = 10): array
	{
		$this->argvs[] = array_map('strval', $argv);
		$cmd = $argv[1] ?? '';
		if ($cmd === 'show') {
			$out = '';
			foreach ($argv as $a) {
				if ((string) $a === 'kloxo-web.service') {
					$out = "Id=kloxo-web.service\n";
					foreach ($this->web as $k => $v) {
						$out .= "{$k}={$v}\n";
					}
				}
			}

			return ['rc' => 0, 'out' => $out, 'err' => ''];
		}
		if ($cmd === 'restart') {
			return ['rc' => 1, 'out' => '', 'err' => 'Job failed'];
		}
		if ($this->isRepair($argv)) {
			return $this->runWorks ? ['rc' => 0, 'out' => '', 'err' => ''] : ['rc' => 1, 'out' => '', 'err' => 'no systemd-run'];
		}

		return ['rc' => 0, 'out' => '', 'err' => ''];
	}

	public function isRepair(array $argv): bool
	{
		return str_contains(implode(' ', $argv), 'install-hiawatha');
	}

	/** @return list<list<string>> */
	public function repairs(): array
	{
		return array_values(array_filter($this->argvs, fn(array $a): bool => $this->isRepair($a)));
	}

	public function restarts(): int
	{
		return count(array_filter($this->argvs, static fn(array $a): bool => ($a[1] ?? '') === 'restart'));
	}

	public function wd(string $root): KloxoWatchdog
	{
		return new KloxoWatchdog(
			$root,
			fn(array $a, int $s = 10): array => $this->run($a, $s),
			fn(string $k, string $t): bool => $k === 'tcp' ? !empty($this->ports[(int) $t]) : false,
			function (string $to, string $subj, string $body): bool {
				$this->mails[] = [$to, $subj, $body];

				return true;
			},
			fn(): float => 100000.0,
			fn(): int => $this->now,
			function (int $s): void {
				$this->now += $s;
			},
			function (string $line): void {
				$this->log[] = $line;
			}
		);
	}

	public function logHas(string $needle): bool
	{
		foreach ($this->log as $l) {
			if (str_contains($l, $needle)) {
				return true;
			}
		}

		return false;
	}
}

// ---- the 2026-12-05 outage: unit sits in activating (auto-restart), binary missing
$root = mkroot($tmp, 'w1');
unlink($lib . '/kloxo-hiawatha');
exe($root . '/bin/install/install-hiawatha');
$f = new Fake();
$f->web = ['LoadState' => 'loaded', 'ActiveState' => 'activating', 'SubState' => 'auto-restart', 'UnitFileState' => 'enabled',
	'NRestarts' => '1452', 'Result' => 'exit-code', 'ExecMainStatus' => '203'];
$f->ports = [];
$wd = $f->wd($root);
$ev = $wd->cycle();
check($f->restarts() === 1 && ($ev[0]['event'] ?? '') === 'restart_failed', 'crash-looping kloxo-web is no longer skipped as "activating"', json_encode($ev));
check($f->logHas('crash loop') && $f->logHas('203/EXEC'), 'the reason names the crash loop and 203/EXEC', implode(' | ', $f->log));
check(count($f->repairs()) === 1, 'missing binary: one background rebuild is started', (string) count($f->repairs()));
$rep = $f->repairs()[0] ?? [];
$joined = implode(' ', $rep);
$viaSystemd = ($rep[0] ?? '') === '/usr/bin/systemd-run';
if ($viaSystemd) {
	check(in_array($root . '/bin/install/install-hiawatha', $rep, true) && in_array('--root=' . $root, $rep, true) && in_array('--no-start', $rep, true)
		&& in_array('--unit=kloxo-hiawatha-repair', $rep, true) && in_array('--collect', $rep, true),
		'rebuild runs systemd-run ... install-hiawatha --root=<root> --no-start (argument array)', $joined);
} else {
	// no systemd-run on this machine (e.g. macOS): detached sh with the paths as positional args, never interpolated
	check(($rep[0] ?? '') === '/bin/sh' && ($rep[1] ?? '') === '-c' && str_contains((string) ($rep[2] ?? ''), '--no-start')
		&& !str_contains((string) ($rep[2] ?? ''), $root) && ($rep[3] ?? '') === $root . '/bin/install/install-hiawatha' && ($rep[4] ?? '') === $root,
		'fallback rebuild is a detached sh with the paths as arguments, not interpolated', $joined);
}
$subjects = array_map(static fn(array $m): string => $m[1], $f->mails);
check((bool) array_filter($subjects, static fn(string $s): bool => str_contains($s, 'BINARY MISSING')) && $f->mails[0][0] === 'ops@example.com',
	'BINARY MISSING mail goes to the notify address', json_encode($subjects));

// throttle: the next minute must not start a second rebuild; 15 min later it may retry
$f->now += 60;
$wd->cycle();
check(count($f->repairs()) === 1, 'rebuild is throttled (a rebuild may still be running)');
$f->now += 900;
$wd->cycle();
check(count($f->repairs()) === 2, 'rebuild is retried after 15 minutes if the binary is still missing');
$st = KloxoWatchdog::readState($root);
check((int) ($st['repair']['hiawatha']['tries'] ?? 0) === 2, 'attempts are counted in the watchdog state', json_encode($st['repair'] ?? null));

// the binary comes back: logged, state cleared, no more rebuilds
exe($lib . '/kloxo-hiawatha');
$f->now += 60;
$f->web = ['LoadState' => 'loaded', 'ActiveState' => 'active', 'SubState' => 'running', 'UnitFileState' => 'enabled',
	'NRestarts' => '0', 'Result' => 'success', 'ExecMainStatus' => '0'];
$f->ports = [7778 => true];
$before = count($f->repairs());
$wd->cycle();
check(count($f->repairs()) === $before && $f->logHas('kloxo-hiawatha is back'), 'binary back: logged, no further rebuild');
check(!isset(KloxoWatchdog::readState($root)['repair']['hiawatha']), 'binary back: repair state cleared');

// ---- a healthy running unit with the binary present: nothing runs
$root2 = mkroot($tmp, 'w2');
exe($root2 . '/bin/install/install-hiawatha');
$f2 = new Fake();
$f2->wd($root2)->cycle();
check($f2->repairs() === [] && $f2->restarts() === 0 && $f2->mails === [], 'binary present, unit healthy: no repair, restart or mail');

// ---- running unit, binary deleted underneath it (the state before the outage): repaired while it still works
$root3 = mkroot($tmp, 'w3');
exe($root3 . '/bin/install/install-hiawatha');
unlink($lib . '/kloxo-hiawatha');
$f3 = new Fake();
$f3->wd($root3)->cycle();
check(count($f3->repairs()) === 1 && $f3->restarts() === 0, 'running Hiawatha with a deleted binary: rebuild before the next restart, no needless restart');

// ---- activating but not a crash loop (a normal slow start): left alone
$root4 = mkroot($tmp, 'w4');
exe($root4 . '/bin/install/install-hiawatha');
exe($lib . '/kloxo-hiawatha');
$f4 = new Fake();
$f4->web['ActiveState'] = 'activating';
$f4->web['SubState'] = 'start';
$f4->web['NRestarts'] = '0';
$f4->ports = [];
$f4->wd($root4)->cycle();
check($f4->restarts() === 0, 'a normal start in progress is not restarted');
$f4->web['SubState'] = 'auto-restart';
$f4->web['NRestarts'] = '2';
$f4->wd($root4)->cycle();
check($f4->restarts() === 0, 'auto-restart with fewer than 3 restarts is not yet a crash loop');
$f4->web['NRestarts'] = '3';
$f4->wd($root4)->cycle();
check($f4->restarts() === 1, 'auto-restart with 3+ restarts is a crash loop and gets restarted');

// ---- crash loop gives up after max_restarts and mails once
$root5 = mkroot($tmp, 'w5');
exe($root5 . '/bin/install/install-hiawatha');
$f5 = new Fake();
$f5->web = ['LoadState' => 'loaded', 'ActiveState' => 'activating', 'SubState' => 'auto-restart', 'UnitFileState' => 'enabled',
	'NRestarts' => '40', 'Result' => 'exit-code', 'ExecMainStatus' => '1'];
$f5->ports = [];
$w5 = $f5->wd($root5);
for ($i = 0; $i < 5; $i++) {
	$f5->now += 60;
	$w5->cycle();
}
check($f5->restarts() === 3, 'crash loop: 3 restarts then it stops', (string) $f5->restarts());
$gave = array_filter($f5->mails, static fn(array $m): bool => str_contains($m[1], 'GAVE UP'));
check(count($gave) <= 1 && $f5->logHas('giving up'), 'crash loop: gives up (at most one GAVE UP mail)');
check($f5->logHas('keeps exiting') || $f5->logHas('exit status 1'), 'crash reason without 203 shows the exit status');

// ---- binary missing and the rebuild script missing: say so, do not run anything
$root6 = mkroot($tmp, 'w6');
unlink($lib . '/kloxo-hiawatha');
$f6 = new Fake();
$f6->wd($root6)->cycle();
check($f6->repairs() === [] && $f6->logHas('cannot rebuild') && (bool) array_filter($f6->mails, static fn(array $m): bool => str_contains($m[1], 'BINARY MISSING')),
	'no install-hiawatha script: logged and mailed, nothing run');

// ---- systemd-run fails: reported, retried later
$root7 = mkroot($tmp, 'w7');
exe($root7 . '/bin/install/install-hiawatha');
$f7 = new Fake();
$f7->runWorks = false;
$f7->wd($root7)->cycle();
check($f7->logHas('could not start install-hiawatha') && ($f7->mails[0][2] ?? '') !== '' && str_contains($f7->mails[0][2], 'could not start the rebuild'),
	'a rebuild that cannot be started is reported');

// ---- not watched: disabled unit, or not installed
$root8 = mkroot($tmp, 'w8');
exe($root8 . '/bin/install/install-hiawatha');
$f8 = new Fake();
$f8->web['UnitFileState'] = 'disabled';
$f8->wd($root8)->cycle();
check($f8->repairs() === [], 'kloxo-web not enabled: no rebuild');
$f8b = new Fake();
$f8b->web['LoadState'] = 'not-found';
$f8b->wd($root8)->cycle();
check($f8b->repairs() === [], 'kloxo-web not installed: no rebuild');
file_put_contents($root8 . '/etc/conf/watchdog.json', json_encode(['disabled' => ['kloxo-web']]));
$f8c = new Fake();
$f8c->wd($root8)->cycle();
check($f8c->repairs() === [], 'kloxo-web switched off in watchdog.json: no rebuild');

// ---- source invariants: where the unit starts it from, and the hazards that are gone
$unit = (string) file_get_contents($repo . '/kloxo/init/kloxo-web.service');
check(str_contains($unit, 'ExecStart=/usr/local/lib/kloxo/kloxo-hiawatha -d -c /opt/kloxo/init'), 'kloxo-web.service starts the binary from /usr/local/lib/kloxo');
$restart = (string) file_get_contents($repo . '/kloxo/pscript/restart');
check(!preg_match('/^\s*ln\s+-sf\s+\/usr\/sbin\/hiawatha/m', $restart), 'pscript/restart no longer re-points kloxo-hiawatha at /usr/sbin/hiawatha');
$inst = (string) file_get_contents($repo . '/kloxo/bin/install/install-hiawatha');
check(str_contains($inst, '/usr/local/lib/kloxo') && str_contains($inst, 'HIA_BIN.new') && str_contains($inst, 'ln -sfn "$HIA_BIN" "$LEGACY_BIN"')
	&& str_contains($inst, 'systemctl daemon-reload'), 'install-hiawatha installs to the lib dir atomically, links the old path, reloads systemd');
$fresh = (string) file_get_contents($repo . '/install.sh');
check(str_contains($fresh, '/usr/local/lib/kloxo/kloxo-hiawatha'), 'install.sh --fresh removes the relocated binary');

// ---- install-hiawatha: one-time migration of an in-tree binary (extracted block, sandbox dirs)
if (preg_match('/^# One-time move[^\n]*\n(.*?)^need_build=0/ms', $inst, $m) === 1) {
	$sb = $tmp . '/mig';
	@mkdir($sb . '/init', 0755, true);
	@mkdir($sb . '/lib', 0755, true);
	exe($sb . '/init/kloxo-hiawatha');
	file_put_contents($sb . '/init/.kloxo-hiawatha-patch', "12.4-large-upload-v2\n");
	$script = "set -e\nlog() { :; }\nBIN_DIR=" . escapeshellarg($sb . '/lib') . "\nROOT=" . escapeshellarg($sb)
		. "\nHIA_BIN=" . escapeshellarg($sb . '/lib/kloxo-hiawatha') . "\nLEGACY_BIN=" . escapeshellarg($sb . '/init/kloxo-hiawatha')
		. "\nPATCH_STAMP=" . escapeshellarg($sb . '/lib/.kloxo-hiawatha-patch') . "\nLEGACY_STAMP=" . escapeshellarg($sb . '/init/.kloxo-hiawatha-patch')
		. "\n" . $m[1] . "\n"
		. 'if [[ "$BIN_DIR" != "$ROOT/init" ]]; then ln -sfn "$HIA_BIN" "$LEGACY_BIN"; fi' . "\n";
	exec('bash -c ' . escapeshellarg($script) . ' 2>&1', $o, $rc);
	check($rc === 0 && is_file($sb . '/lib/kloxo-hiawatha') && is_executable($sb . '/lib/kloxo-hiawatha') && !is_link($sb . '/lib/kloxo-hiawatha'),
		'migration copies the in-tree binary to the lib dir', implode("\n", $o));
	check(is_link($sb . '/init/kloxo-hiawatha') && readlink($sb . '/init/kloxo-hiawatha') === $sb . '/lib/kloxo-hiawatha',
		'old path becomes a symlink to the new file');
	check(is_file($sb . '/lib/.kloxo-hiawatha-patch'), 'the patch stamp moves with the binary');
} else {
	bad('could not find the one-time migration block in install-hiawatha');
}

exec('rm -rf ' . escapeshellarg($tmp));
printf("\n%d passed, %d failed\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
