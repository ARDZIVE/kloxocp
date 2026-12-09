<?php
/**
 * KloxoLogRetention: validation, what is deleted / spared, panel log rotation, journal trim, status.
 * Runs in a throw-away directory; the journal is trimmed with a fake journalctl script.
 */
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/kloxo/httpdocs/lib/php/kloxo_logretention.php';

$pass = 0;
$fail = 0;
function check(bool $c, string $d, string $x = ''): void
{
	global $pass, $fail;
	if ($c) { $pass++; printf("  ok   %s\n", $d); } else { $fail++; printf("  FAIL %s%s\n", $d, $x !== '' ? "\n       $x" : ''); }
}

$tmp = sys_get_temp_dir() . '/kloxo-logret-' . bin2hex(random_bytes(4));
$log = $tmp . '/var/log';
$root = $tmp . '/root';
foreach (['kloxo/domains/a.com', 'kloxo/domains/b.org', 'nginx', 'exim4', 'logwatch', 'apt'] as $d) {
	mkdir($log . '/' . $d, 0755, true);
}
mkdir($root . '/log', 0755, true);
mkdir($root . '/etc/conf', 0755, true);
$P = ['log' => $log, 'root' => $root, 'journalctl' => $tmp . '/journalctl'];
$now = 1800000000;
$day = 86400;
function mk(string $f, int $ageDays, int $bytes = 10): void
{
	global $now, $day;
	file_put_contents($f, str_repeat('x', $bytes));
	touch($f, $now - $ageDays * $day);
}

// --- validation
$v = KloxoLogRetention::validate(['enabled' => 'on', 'domains_value' => '2', 'domains_unit' => 'weeks', 'mail_value' => '6', 'mail_unit' => 'months',
	'panel_value' => '', 'system_value' => '0']);
check($v['ok'] && $v['config']['groups']['domains'] === ['value' => 2, 'unit' => 'weeks'], 'valid weeks/months accepted');
check(KloxoLogRetention::keepDays($v['config'], 'domains') === 14 && KloxoLogRetention::keepDays($v['config'], 'mail') === 180, '2 weeks = 14 days, 6 months = 180 days');
check(KloxoLogRetention::keepDays($v['config'], 'panel') === 0 && KloxoLogRetention::keepDays($v['config'], 'system') === 0, 'empty and 0 mean not managed');
foreach ([['domains_value' => '-5'], ['domains_value' => '1e3'], ['domains_value' => 'abc'], ['domains_value' => '5', 'domains_unit' => 'years'],
	['domains_value' => '122', 'domains_unit' => 'months'], ['domains_value' => '99999'], ['domains_value' => "7\n; rm -rf /"]] as $bad) {
	$r = KloxoLogRetention::validate($bad);
	check(!$r['ok'] && $r['errors'] !== [], 'rejected: ' . json_encode($bad));
}
check(KloxoLogRetention::validate(['domains_value' => '3650', 'domains_unit' => 'days'])['ok'] && !KloxoLogRetention::validate(['domains_value' => '3651', 'domains_unit' => 'days'])['ok'], '3650 days is the maximum');
check(KloxoLogRetention::describe($v['config'], 'domains') === '2 weeks (14 days)' && str_contains(KloxoLogRetention::describe($v['config'], 'system'), 'system default'), 'describe()');

// --- defaults and config round trip
$d = KloxoLogRetention::loadConfig($P);
check($d['enabled'] && KloxoLogRetention::keepDays($d, 'domains') === 14 && KloxoLogRetention::keepDays($d, 'panel') === 30 && KloxoLogRetention::keepDays($d, 'mail') === 0,
	'defaults: websites 14 days (as the old logrotate), panel 30 days, everything else unmanaged');
check(KloxoLogRetention::saveConfig($v['config'], $P)['ok'] && KloxoLogRetention::loadConfig($P) === $v['config'], 'config saves and loads back');
file_put_contents(KloxoLogRetention::configPath($P), '{"enabled":true,"groups":{"domains":{"value":"x","unit":"days"},"mail":{"value":5,"unit":"parsecs"},"../../etc":{"value":1,"unit":"days"}}}');
$l = KloxoLogRetention::loadConfig($P);
check(KloxoLogRetention::keepDays($l, 'domains') === 14 && KloxoLogRetention::keepDays($l, 'mail') === 0 && !isset($l['groups']['../../etc']), 'a damaged or hand-edited config falls back; unknown groups are ignored');
file_put_contents(KloxoLogRetention::configPath($P), 'not json');
check(KloxoLogRetention::loadConfig($P) === KloxoLogRetention::defaults(), 'unreadable config -> defaults');

// --- rotated-name detection
foreach (['access.log.1', 'access.log.12.gz', 'syslog.3.gz', 'error.log-20261209', 'error.log-20261209.gz', 'mainlog.2', 'x.log.old', 'a.log.2026-12-09'] as $n) {
	check(KloxoLogRetention::isRotatedName($n), "rotated: $n");
}
foreach (['access.log', 'syslog', 'mainlog', 'php8.3-fpm.log', 'error.log', 'php.err', 'auth.log', 'rspamd.log'] as $n) {
	check(!KloxoLogRetention::isRotatedName($n), "active: $n");
}

// --- cleanup: what is deleted and what is spared
$cfg = KloxoLogRetention::validate(['enabled' => 'on', 'domains_value' => '2', 'domains_unit' => 'weeks', 'webserver_value' => '1', 'webserver_unit' => 'months',
	'mail_value' => '7', 'mail_unit' => 'days', 'panel_value' => '1', 'panel_unit' => 'weeks', 'system_value' => '4', 'system_unit' => 'weeks'])['config'];
mk("$log/kloxo/domains/a.com/access.log", 100, 50);           // active, very old mtime: spared
mk("$log/kloxo/domains/a.com/access.log.1", 20, 30);          // expired
mk("$log/kloxo/domains/a.com/access.log.2.gz", 5, 30);        // recent
mk("$log/kloxo/domains/b.org/error.log.3.gz", 400, 20);       // expired
mk("$log/nginx/access.log", 1);
mk("$log/nginx/access.log.4.gz", 45, 40);                     // expired (1 month = 30d)
mk("$log/nginx/error.log.1", 10, 40);                         // recent
mk("$log/exim4/mainlog", 90);
mk("$log/exim4/mainlog.2.gz", 8, 25);                         // expired (7d)
mk("$log/exim4/rejectlog.1", 6, 25);                          // recent
mk("$log/syslog", 90);
mk("$log/syslog.1", 40, 60);                                  // expired (4 weeks)
mk("$log/syslog.2.gz", 20, 60);                               // recent
mk("$log/auth.log.1", 100, 10);                               // expired
mk("$log/logwatch/logwatch-2026-01-01.txt", 200, 15);         // report: expired
mk("$log/logwatch/logwatch-latest.txt", 1, 15);               // report: recent
mk("$log/unrelated.log.1", 500, 10);                          // not in any group: spared
mk("$log/apt/history.log", 300);                              // active
mk("$log/apt/history.log.1.gz", 300, 11);                     // expired
mk("$root/log/watchdog.log", 400, 100);                       // active panel log (rotated below, never deleted)
mk("$root/log/php.err-20200101.gz", 50, 12);                  // old rotated panel log: expired
@symlink('/etc/passwd', "$log/nginx/evil.log.9");             // symlink: skipped
touch("$log/nginx/evil.log.9", $now - 999 * $day);

$dry = KloxoLogRetention::run($cfg, true, $now, $P);
check($dry['dry'] && is_file("$log/kloxo/domains/a.com/access.log.1") && is_file("$log/syslog.1"), 'dry run deletes nothing');
check($dry['groups']['domains']['expired'] === 2 && $dry['groups']['domains']['deleted'] === 0, 'dry run counts what would go', json_encode($dry['groups']['domains']));
check(!is_file($root . '/etc/conf/logretention.status.json') && !is_file($root . '/log/logclean.log'), 'dry run writes no status or log');

$r = KloxoLogRetention::run($cfg, false, $now, $P);
check($r['ok'], 'run ok', json_encode($r['errors']));
check(!is_file("$log/kloxo/domains/a.com/access.log.1") && !is_file("$log/kloxo/domains/b.org/error.log.3.gz") && is_file("$log/kloxo/domains/a.com/access.log.2.gz"), 'website logs: expired rotated deleted, recent kept');
check(is_file("$log/kloxo/domains/a.com/access.log"), 'the active website log is never deleted, whatever its mtime');
check(!is_file("$log/nginx/access.log.4.gz") && is_file("$log/nginx/error.log.1") && is_file("$log/nginx/access.log"), 'web server group: 1 month');
check(!is_file("$log/exim4/mainlog.2.gz") && is_file("$log/exim4/rejectlog.1") && is_file("$log/exim4/mainlog"), 'mail group: 7 days');
check(!is_file("$log/syslog.1") && is_file("$log/syslog.2.gz") && is_file("$log/syslog") && !is_file("$log/auth.log.1") && !is_file("$log/apt/history.log.1.gz") && is_file("$log/apt/history.log"), 'system group: 4 weeks');
check(!is_file("$log/logwatch/logwatch-2026-01-01.txt") && is_file("$log/logwatch/logwatch-latest.txt"), 'LogWatch reports are aged by date');
check(is_file("$log/unrelated.log.1"), 'files outside the catalog are never touched');
check(is_link("$log/nginx/evil.log.9") && is_file('/etc/passwd'), 'symlinks are skipped, not followed');
check(!is_file("$root/log/php.err-20200101.gz"), 'old rotated panel log deleted');
check($r['groups']['domains']['deleted'] === 2 && $r['groups']['domains']['freed'] === 50, 'freed bytes are counted', json_encode($r['groups']['domains']));

// --- panel log rotation (copytruncate, gz)
$gz = glob("$root/log/watchdog.log-*.gz") ?: [];
check(count($gz) === 1 && filesize("$root/log/watchdog.log") === 0 && $r['groups']['panel']['rotated'] === 1, 'panel log rotated weekly: gz copy made, original truncated', json_encode($gz));
check($gz !== [] && strlen((string) gzdecode((string) file_get_contents($gz[0]))) === 100, 'the rotated copy holds the old content');
file_put_contents("$root/log/watchdog.log", "new\n");
$r2 = KloxoLogRetention::run($cfg, false, $now + 3600, $P);
check(count(glob("$root/log/watchdog.log-*.gz") ?: []) === 1 && filesize("$root/log/watchdog.log") === 4, 'not rotated again within a week');
$r3 = KloxoLogRetention::run($cfg, false, $now + 8 * $day, $P);
check(is_file("$root/log/watchdog.log-" . date('Ymd', $now + 8 * $day) . '.gz') && filesize("$root/log/watchdog.log") === 0, 'rotated again after a week');
check(!is_file("$root/log/watchdog.log-" . date('Ymd', $now) . '.gz'), 'and the first copy, now older than the 1 week kept, is deleted');
file_put_contents("$root/log/php.err", str_repeat('e', 10));
$cfgNoPanel = $cfg;
$cfgNoPanel['groups']['panel']['value'] = 0;
KloxoLogRetention::run($cfgNoPanel, false, $now + 30 * $day, $P);
check(filesize("$root/log/php.err") === 10 && !glob("$root/log/php.err-*.gz"), 'an unmanaged panel group does not rotate');

// --- status and cleanup log
$st = KloxoLogRetention::lastRun($P);
check(is_array($st) && $st['ok'] === true && isset($st['groups']['domains']['deleted']), 'status file written', json_encode($st));
check(str_contains((string) @file_get_contents("$root/log/logclean.log"), 'logclean: deleted'), 'cleanup log line written');

// --- master switch off
mk("$log/syslog.7", 999, 10);
$off = $cfg;
$off['enabled'] = false;
$ro = KloxoLogRetention::run($off, false, $now, $P);
check(!$ro['enabled'] && is_file("$log/syslog.7") && array_sum(array_column($ro['groups'], 'deleted')) === 0, 'master switch off: nothing deleted or rotated');

// --- journal
file_put_contents($tmp . '/journalctl', "#!/bin/sh\necho \"\$@\" > " . escapeshellarg($tmp . '/jargs') . "\necho Vacuuming done\n");
chmod($tmp . '/journalctl', 0755);
$jc = $cfg;
$jc['groups']['journal'] = ['value' => 2, 'unit' => 'weeks'];
$rj = KloxoLogRetention::run($jc, false, $now, $P);
check(trim((string) @file_get_contents($tmp . '/jargs')) === '--vacuum-time=14d' && ($rj['groups']['journal']['journal']['ran'] ?? false) === true, 'journal trimmed with --vacuum-time=14d');
@unlink($tmp . '/jargs');
KloxoLogRetention::run($jc, true, $now, $P);
check(!is_file($tmp . '/jargs'), 'journal untouched in a dry run');
KloxoLogRetention::run($cfg, false, $now, $P);
check(!is_file($tmp . '/jargs'), 'journal untouched when not managed');
file_put_contents($tmp . '/journalctl', "#!/bin/sh\necho boom >&2\nexit 1\n");
$rf = KloxoLogRetention::run($jc, false, $now, $P);
check(!$rf['ok'] && str_contains(implode(' ', $rf['errors']), 'journalctl failed'), 'a failing journalctl is reported');

// --- catalog covers the Log Manager
$llog = (string) file_get_contents(dirname(__DIR__, 2) . '/kloxo/httpdocs/driver/pserver/lloglib.php');
preg_match_all("#'(/(?:var/log|opt/kloxo/log)/[^']+)'#", $llog, $m);
$cat = [];
foreach (KloxoLogRetention::groups() as $g) {
	foreach ($g['patterns'] as $pt) {
		$cat[] = str_replace(['{LOG}', '{ROOT}'], ['/var/log', '/opt/kloxo'], ltrim($pt, '+'));
	}
}
$missing = [];
foreach (array_unique($m[1]) as $lp) {
	$ok = false;
	foreach ($cat as $cp) {
		// the Log Manager pattern must be matched by a catalog glob (fnmatch handles the * parts)
		if (fnmatch($cp, rtrim($lp, '*')) || fnmatch($cp, $lp) || fnmatch($cp, rtrim($lp, '*') . '.1')) {
			$ok = true;
			break;
		}
	}
	if (!$ok) {
		$missing[] = $lp;
	}
}
check($missing === [], 'every Log Manager log file pattern belongs to a retention group', implode(', ', $missing));

// --- per-age data for the page's live preview (dry run only)
check(isset($dry['groups']['domains']['ages']) && !isset($r['groups']['domains']['ages']), 'dry run reports file counts and bytes per day of age; a real run does not');
$ag = $dry['groups']['system']['ages'] ?? [];
check(($ag['40'][0] ?? 0) === 1 && ($ag['40'][1] ?? 0) === 60 && ($ag['20'][0] ?? 0) === 1, 'ages are whole days with count and bytes', json_encode($ag));
$sumFiles = array_sum(array_column($dry['groups']['system']['ages'], 0));
check($sumFiles === $dry['groups']['system']['files'], 'age buckets add up to the group file count');

// --- wiring (source checks)
$kr = dirname(__DIR__, 2) . '/kloxo';
check(str_contains((string) file_get_contents("$kr/httpdocs/lib/html/include.php"), 'kloxo_logretention.php'), 'include.php loads KloxoLogRetention');
check(str_contains((string) file_get_contents("$kr/file/cron/kloxo-storage"), 'bin/storage/kloxo-logclean'), 'cron runs kloxo-logclean daily');
check(str_contains((string) file_get_contents(dirname(__DIR__, 2) . '/install.sh'), 'bin/storage/kloxo-logclean'), 'install.sh makes kloxo-logclean executable');
check(!preg_match('/rotate 14\b/', (string) file_get_contents("$kr/file/logrotate/kloxo-domains")), 'website logrotate no longer caps at 14 files (the age setting decides)');

$ll = (string) file_get_contents("$kr/httpdocs/driver/pserver/lloglib.php");
check(str_contains($ll, "'a=updateform&sa=retention'") && str_contains($ll, 'function updateRetention'), 'Log Manager has the Log Retention tab and update handler');
check(preg_match('/function updateRetention.*?assertAdmin\(\).*?validate\(/s', $ll) === 1, 'saving is admin-only and validates before saving');
check(str_contains($ll, "array('KloxoLogRetention', \$method), \$args, false"), 'root work goes through kloxo-backend with no local fallback');
foreach (array_keys(KloxoLogRetention::groups()) as $g) {
	check(str_contains($ll, '__desc_lr_' . $g . '_value') && str_contains($ll, '__desc_lr_' . $g . '_unit'), "form fields exist for group $g");
}
$js = (string) file_get_contents("$kr/httpdocs/theme/js/kloxo-logretention.js");
check(str_contains((string) file_get_contents("$kr/httpdocs/theme/htmllib.php"), 'kloxo-logretention.js') && str_contains($ll, "'LRJSON:'"), 'the dashboard script is loaded and the data row is emitted');
check(str_contains($js, 'LRJSON:') && substr_count($js, 'innerHTML') === 0, 'dashboard script reads the data row and never uses innerHTML');
check(str_contains($js, "b.type = 'button'") && str_contains($js, "sw.type = 'button'"), 'preset chips and the switch are type=button (never submit the form)');
check(str_contains($js, 'appendChild(inp.v)') && str_contains($js, 'appendChild(inp.u)') && str_contains($js, 'hiddenSel.appendChild(enabled)'), 'real form fields are moved into the cards, not copied');
$ml = (string) file_get_contents("$kr/httpdocs/lang/en-us/messagelib.php");
check(str_contains($ml, "__emessage['log_retention_saved']") && str_contains($ml, "__emessage['log_retention_cleaned']"), 'toast messages defined');
check(is_executable("$kr/bin/storage/kloxo-logclean") && str_contains((string) file_get_contents("$kr/bin/storage/kloxo-logclean"), 'strict_types=1'), 'kloxo-logclean is an executable strict_types script');
$cli = shell_exec('php ' . escapeshellarg("$kr/bin/storage/kloxo-logclean") . ' --dry-run --json 2>&1');
$j = json_decode((string) $cli, true);
check(is_array($j) && ($j['dry'] ?? null) === true && isset($j['groups']['domains']), 'kloxo-logclean --dry-run --json runs and prints the groups');

// cleanup
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
foreach ($it as $f) {
	$f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
}
@rmdir($tmp);

echo "$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
